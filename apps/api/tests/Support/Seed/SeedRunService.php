<?php

namespace Tests\Support\Seed;

use App\Support\Tenancy\Tenant;
use App\Support\Tenancy\TenantStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\Support\Seed\Blocks\BlockContext;
use Tests\Support\Seed\Blocks\BlockRegistry;
use Tests\Support\Seed\Blocks\DatedSeedBlock;
use Throwable;

/**
 * REQ-SEED §3.1, §3.3, `RN-SEED-38`: crear, ampliar, reanudar y abandonar ejecuciones. Toda entrada pública empieza por
 * las guardas (`RN-SEED-07`) y valida antes de escribir. Los métodos que ejecutan devuelven el `public_id`.
 */
final class SeedRunService
{
    private ?SeedPassword $password = null;

    public function __construct(
        private readonly BlockRegistry $registry,
        private readonly BatchRunner $runner,
        private readonly SeedRunStore $store,
    ) {}

    /** La contraseña de las cuentas de esta invocación, para que el comando la muestre si la generó (`RN-SEED-30`). */
    public function password(): ?SeedPassword
    {
        return $this->password;
    }

    /**
     * @param  list<string>  $profiles  claves; vacía: los tres
     * @param  list<string>  $blocks  códigos; vacía: todos
     */
    public function create(array $profiles, ?string $seed, ?string $volume, ?string $academicYear, array $blocks, bool $sync): string
    {
        (new SeedGuards)->assertCanRun();

        $password = SeedPassword::resolve();
        $selected = $this->profiles($profiles);
        $seedValue = $this->seed($seed);
        $volume ??= 'reduced';

        if (! array_key_exists($volume, DemoProfile::VOLUMES)) {
            $this->reject('seed.error.volume', ['volume' => $volume, 'allowed' => implode(', ', array_keys(DemoProfile::VOLUMES))]);
        }

        // `OPEN-SEED-21`: por defecto, el último curso cuyo primer trimestre ha terminado.
        $academicYear ??= $this->latestEndedYear();

        if (preg_match('/^20[0-9]{2}$/', $academicYear) !== 1) {
            $this->reject('seed.error.academic_year', ['year' => $academicYear]);
        }

        $codes = $this->blockCodes($blocks === [] ? $this->registry->codes() : $blocks);
        $this->assertDependencies($codes, $codes);
        $this->assertTermFinished($codes, $academicYear);

        $taken = Tenant::query()->withTrashed()->whereIn('slug', array_map(fn (DemoProfile $p): string => $p->value, $selected))->orderBy('slug')->pluck('slug');

        if ($taken->isNotEmpty()) {
            $this->reject('seed.error.slug_taken', ['slugs' => $taken->implode(', ')]);
        }

        $this->password = $password;
        $publicId = (string) Str::ulid();
        $runId = $this->locking(fn (): int => (int) $this->store->table('seed_runs')->insertGetId([
            'public_id' => $publicId, 'seed' => $seedValue, 'volume' => $volume, 'reference_academic_year' => $academicYear,
            'generator_version' => GeneratorVersion::CURRENT, 'environment' => (string) app()->environment(),
            'status' => 'pendiente', 'started_at' => now(),
        ]));

        return $this->exclusively($runId, $publicId, fn (): string => $this->guarded($runId, function () use ($runId, $publicId, $selected, $seedValue, $volume, $codes, $sync): string {
            Artisan::call('platform:sync-registry');
            $counts = DemoProfile::studentCounts($seedValue, $volume);

            // Centros, su fila de ejecución y sus bloques: todo o nada (`datos.md §1.4`).
            DB::connection('pgsql_platform')->transaction(function () use ($runId, $selected, $counts, $codes): void {
                foreach ($selected as $profile) {
                    // `RN-SEED-09`/`-44`: la marca va en el propio INSERT (después es inmutable) y no es `$fillable`.
                    $tenant = Tenant::query()->forceCreate([
                        'slug' => $profile->value, 'name' => $profile->centerName(), 'status' => TenantStatus::Activo, 'is_synthetic' => true,
                    ]);

                    $runTenantId = (int) $this->store->table('seed_run_tenants')->insertGetId([
                        'seed_run_id' => $runId, 'affected_tenant_id' => $tenant->id, 'tenant_slug' => $profile->value,
                        'profile_key' => $profile->value, 'student_count' => $counts[$profile->value], 'status' => 'en_curso',
                    ]);

                    $this->insertBlocks($runId, $runTenantId, (int) $tenant->id, $profile, $codes);
                }
            });

            $this->execute($runId, $sync);

            return $publicId;
        }));
    }

    /**
     * Amplía una ejecución `completada` con bloques nuevos (`funcional.md §3.3`), con sus mismos parámetros.
     *
     * @param  list<string>  $blocks
     */
    public function extend(string $publicId, array $blocks, bool $sync): string
    {
        (new SeedGuards)->assertCanRun();

        $password = SeedPassword::resolve();
        $run = $this->existing($publicId, ['completada']);
        $codes = $this->blockCodes($blocks === [] ? $this->registry->codes() : $blocks);

        return $this->exclusively((int) $run->id, $publicId, function () use ($run, $publicId, $codes, $password, $sync): string {
            $tenants = $this->store->table('seed_run_tenants')->where('seed_run_id', $run->id)->where('status', '<>', 'purgado')->orderBy('id')->get();
            $missing = [];

            foreach ($tenants as $tenant) {
                $present = $this->store->table('seed_run_blocks')->where('seed_run_tenant_id', $tenant->id)->pluck('block_code')->all();
                $new = array_values(array_diff($codes, $present));
                $this->assertDependencies($new, [...$present, ...$new]);

                if ($new !== []) {
                    $missing[] = [$tenant, $new];
                }
            }

            if ($missing === []) {
                $this->reject('seed.error.nothing_to_add', ['run' => $publicId]);
            }

            $this->assertTermFinished(array_values(array_unique(array_merge(...array_column($missing, 1)))), $run->reference_academic_year);
            $this->password = $password;
            $this->reopen($run, $publicId, []);

            return $this->guarded((int) $run->id, function () use ($run, $publicId, $missing, $sync): string {
                DB::connection('pgsql_platform')->transaction(function () use ($run, $missing): void {
                    foreach ($missing as [$tenant, $new]) {
                        $this->insertBlocks((int) $run->id, (int) $tenant->id, (int) $tenant->affected_tenant_id, DemoProfile::from($tenant->profile_key), $new);
                    }
                });

                $this->execute((int) $run->id, $sync);

                return $publicId;
            });
        });
    }

    /**
     * `RN-SEED-38`: reejecuta solo los lotes no hechos, con las mismas subsemillas. Sirve también para una ejecución
     * colgada (`pendiente`/`en_curso` cuyo trabajador ya no está): los lotes hechos no se repiten.
     */
    public function resume(string $publicId, bool $sync): string
    {
        (new SeedGuards)->assertCanRun();

        $password = SeedPassword::resolve();
        $run = $this->existing($publicId, ['pendiente', 'en_curso', 'fallida']);

        if (! $this->store->table('seed_run_tenants')->where('seed_run_id', $run->id)->exists()) {
            $this->reject('seed.error.nothing_to_resume', ['run' => $publicId]);
        }

        return $this->exclusively((int) $run->id, $publicId, function () use ($run, $publicId, $password, $sync): string {
            $this->password = $password;
            $this->reopen($run, $publicId, ['error_summary' => null]);

            return $this->guarded((int) $run->id, function () use ($run, $publicId, $sync): string {
                Artisan::call('platform:sync-registry');

                $tenants = $this->store->table('seed_run_tenants')->where('seed_run_id', $run->id)->pluck('id');
                $this->store->table('seed_run_blocks')->whereIn('seed_run_tenant_id', $tenants)->where('status', 'fallido')
                    ->update(['status' => 'pendiente', 'updated_at' => now()]);
                $this->store->table('seed_run_tenants')->where('seed_run_id', $run->id)->where('status', 'fallido')
                    ->update(['status' => 'en_curso', 'updated_at' => now()]);

                $this->execute((int) $run->id, $sync);

                return $publicId;
            });
        });
    }

    /** Salida para una ejecución colgada: la marca `fallida` y libera el cerrojo. No borra nada. */
    public function abandon(string $publicId): void
    {
        (new SeedGuards)->assertCanRun();

        // Sin exigir la versión del generador: abandonar es la salida también para una ejecución de otra versión.
        $run = $this->existing($publicId, ['pendiente', 'en_curso'], sameVersion: false);
        $this->store->markFailed((int) $run->id, null, __('seed.error.abandoned'));
    }

    private function execute(int $runId, bool $sync): void
    {
        $run = $this->store->table('seed_runs')->where('id', $runId)->first();
        $tenants = $this->store->table('seed_run_tenants')->where('seed_run_id', $runId)->where('status', '<>', 'purgado')->orderBy('id')->get();
        $chains = [];
        // Un solo hash por invocación: bcrypt por cuenta multiplicaría el tiempo de los lotes.
        $hash = $this->password === null ? null : Hash::make($this->password->plain);

        foreach ($tenants as $tenant) {
            $rows = $this->store->table('seed_run_blocks')->where('seed_run_tenant_id', $tenant->id)
                ->whereNotIn('status', ['completado', 'omitido'])->get()->keyBy('block_code');

            foreach ($this->registry->ordered($rows->keys()->all()) as $block) {
                $row = $rows[$block->code()];
                $context = BlockContext::fromRows($run, $tenant, $block->code(), (int) $row->id, $hash);
                $done = json_decode($row->done_batches, true);

                for ($batch = 0; $batch < $row->batches_total; $batch++) {
                    if (in_array($batch, $done, true)) {
                        continue;
                    }

                    if (! $sync && ! $block->runsInline()) {
                        $chains[$tenant->id][] = new SeedBatchJob($context, $batch);

                        continue;
                    }

                    $this->store->markRunning($runId);

                    try {
                        $this->runner->run($context, $batch);
                    } catch (Throwable $exception) {
                        $this->store->markFailed($runId, $context->tenantId, BatchRunner::describe($exception));

                        throw $exception;
                    }
                }
            }
        }

        if ($chains === []) {
            $this->store->finalize($runId);

            return;
        }

        // Encolada: `pendiente` hasta que un trabajador tome el primer lote.
        $this->store->table('seed_runs')->where('id', $runId)->where('status', 'en_curso')
            ->update(['status' => 'pendiente', 'updated_at' => now()]);

        // Una cadena por centro: los bloques respetan sus dependencias.
        foreach ($chains as $jobs) {
            Bus::chain($jobs)->onConnection('database')->onQueue('default')->dispatch();
        }
    }

    /**
     * @param  list<string>  $codes
     */
    private function insertBlocks(int $runId, int $runTenantId, int $tenantId, DemoProfile $profile, array $codes): void
    {
        $run = $this->store->table('seed_runs')->where('id', $runId)->first();
        $tenant = $this->store->table('seed_run_tenants')->where('id', $runTenantId)->first();

        foreach ($this->registry->ordered($codes) as $block) {
            $omitted = $this->registry->isOmitted($block, $profile);

            $this->store->table('seed_run_blocks')->insert([
                'tenant_id' => $tenantId, 'seed_run_tenant_id' => $runTenantId, 'block_code' => $block->code(),
                'status' => $omitted ? 'omitido' : 'pendiente',
                'batches_total' => $omitted ? 0 : $block->batches(BlockContext::fromRows($run, $tenant, $block->code(), 0)),
            ]);
        }
    }

    /** `CA-SEED-038`: el índice único parcial de `seed_runs` es el cerrojo entre ejecuciones. */
    private function locking(\Closure $callback): mixed
    {
        try {
            return $callback();
        } catch (UniqueConstraintViolationException) {
            $active = $this->store->table('seed_runs')->whereIn('status', ['pendiente', 'en_curso'])->value('public_id');

            $this->reject('seed.error.already_running', ['run' => (string) $active]);
        }
    }

    /**
     * Cerrojo consultivo de sesión por ejecución: mientras un proceso la crea, amplía o reanuda, ningún otro puede
     * tocarla (dos `--resume` no escriben a la vez).
     */
    private function exclusively(int $runId, string $publicId, \Closure $callback): mixed
    {
        $platform = DB::connection('pgsql_platform');
        $key = ["seed-run:{$runId}"];

        if ($platform->selectOne('select pg_try_advisory_lock(hashtextextended(?, 0)) as locked', $key)->locked !== true) {
            $this->reject('seed.error.run_busy', ['run' => $publicId]);
        }

        try {
            return $callback();
        } finally {
            $platform->select('select pg_advisory_unlock(hashtextextended(?, 0))', $key);
        }
    }

    /**
     * Vuelve a `pendiente` solo si el estado sigue siendo el leído, y abre una generación nueva: los trabajos que
     * quedaran encolados de la anterior (con su hash de contraseña) ya no escriben.
     *
     * @param  array<string, mixed>  $values
     */
    private function reopen(object $run, string $publicId, array $values): void
    {
        $updated = $this->locking(fn (): int => $this->store->table('seed_runs')->where('id', $run->id)->where('status', $run->status)
            ->increment('generation', 1, ['status' => 'pendiente', 'finished_at' => null, 'updated_at' => now(), ...$values]));

        if ($updated === 0) {
            $this->reject('seed.error.run_busy', ['run' => $publicId]);
        }
    }

    /** Cualquier fallo después de tomar el cerrojo deja la ejecución `fallida`, nunca colgada. */
    private function guarded(int $runId, \Closure $callback): mixed
    {
        try {
            return $callback();
        } catch (Throwable $exception) {
            $this->store->markFailed($runId, null, BatchRunner::describe($exception));

            throw new SeedRunFailed(BatchRunner::describe($exception), previous: $exception);
        }
    }

    /**
     * @param  list<string>  $statuses
     */
    private function existing(string $publicId, array $statuses, bool $sameVersion = true): object
    {
        $run = $this->store->find($publicId) ?? $this->reject('seed.error.unknown_run', ['run' => $publicId]);

        if (! in_array($run->status, $statuses, true)) {
            $this->reject('seed.error.run_status', ['run' => $publicId, 'status' => $run->status, 'allowed' => implode(', ', $statuses)]);
        }

        if ($sameVersion && $run->generator_version !== GeneratorVersion::CURRENT) {
            $this->reject('seed.error.version', ['run' => $run->generator_version, 'current' => GeneratorVersion::CURRENT]);
        }

        return $run;
    }

    /**
     * @param  list<string>  $keys
     * @return list<DemoProfile>
     */
    private function profiles(array $keys): array
    {
        $unknown = array_filter($keys, fn (string $key): bool => DemoProfile::tryFrom($key) === null);

        if ($unknown !== []) {
            $this->reject('seed.error.profile', [
                'profiles' => implode(', ', $unknown),
                'allowed' => implode(', ', array_column(DemoProfile::cases(), 'value')),
            ]);
        }

        return array_values(array_filter(DemoProfile::cases(), fn (DemoProfile $p): bool => $keys === [] || in_array($p->value, $keys, true)));
    }

    private function seed(?string $seed): int
    {
        if ($seed === null) {
            return random_int(1, 999_999_999);
        }

        if (preg_match('/^-?[0-9]{1,18}$/', $seed) !== 1) {
            $this->reject('seed.error.seed', ['seed' => $seed]);
        }

        return (int) $seed;
    }

    /**
     * @param  list<string>  $codes
     * @return list<string>
     */
    private function blockCodes(array $codes): array
    {
        $unknown = array_diff($codes, $this->registry->codes());

        if ($unknown !== []) {
            $this->reject('seed.error.block', ['blocks' => implode(', ', $unknown), 'allowed' => implode(', ', $this->registry->codes())]);
        }

        return array_values(array_unique($codes));
    }

    /**
     * @param  list<string>  $requested
     * @param  list<string>  $available
     */
    private function assertDependencies(array $requested, array $available): void
    {
        foreach ($this->registry->ordered($requested) as $block) {
            $missing = array_diff($block->previousBlocks(), $available);

            if ($missing !== []) {
                $this->reject('seed.error.dependency', ['block' => $block->code(), 'missing' => implode(', ', $missing)]);
            }
        }
    }

    /** La fecha de hoy en la zona horaria con la que nacen los centros generados. */
    private function today(): string
    {
        return CarbonImmutable::now('Europe/Madrid')->toDateString();
    }

    private function latestEndedYear(): string
    {
        $year = (int) substr($this->today(), 0, 4);

        return (string) ($this->today() > AcademicCatalog::firstTermEndsOn($year) ? $year : $year - 1);
    }

    /**
     * `RN-SEED-46`, `CA-SEED-051`: un bloque con hechos fechados se rechaza, antes de escribir, si el primer trimestre del
     * curso de referencia no ha terminado. Nunca se genera a medias.
     *
     * @param  list<string>  $codes
     */
    private function assertTermFinished(array $codes, string $academicYear): void
    {
        $ends = AcademicCatalog::firstTermEndsOn((int) $academicYear);
        $dated = array_filter($codes, fn (string $code): bool => $this->registry->get($code) instanceof DatedSeedBlock);

        if ($dated !== [] && $this->today() <= $ends) {
            $this->reject('seed.error.term_not_finished', [
                'blocks' => implode(', ', $dated), 'year' => $academicYear.'-'.((int) $academicYear + 1), 'date' => $ends,
            ]);
        }
    }

    /**
     * @param  array<string, string>  $replace
     */
    private function reject(string $key, array $replace = []): never
    {
        throw new SeedRejected(__($key, $replace));
    }
}

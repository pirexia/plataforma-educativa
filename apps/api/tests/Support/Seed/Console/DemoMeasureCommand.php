<?php

namespace Tests\Support\Seed\Console;

use App\Models\User;
use App\Modules\FamUnit\Application\ImageConsentService;
use App\Support\Authorization\PermissionResolver;
use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Console\Command;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Support\Seed\DemoProfile;
use Tests\Support\Seed\EnvironmentGuard;
use Tests\Support\Seed\SeedGuardViolation;
use Tests\Support\Seed\SeedRunStore;

/**
 * REQ-SEED `funcional.md §10`: medición con volumen sobre un centro ya generado. No modifica datos de negocio (`ANALYZE` de
 * las tablas y, en la parte HTTP, la sesión y el registro de acceso del administrador).
 * Dos clases de cifra: las consultas de `STATE_SQL`, llamando al servicio dentro del contexto del centro (rol de tenant,
 * RLS activa) con su plan, y los *endpoints* por HTTP contra la API en marcha. No optimiza nada ni cambia datos.
 *
 * La contraseña del administrador se toma de `DEMO_SEED_PASSWORD`; sin ella se omiten las mediciones HTTP.
 */
final class DemoMeasureCommand extends Command
{
    protected $signature = 'demo:measure {--tenant=} {--runs=30} {--api=http://127.0.0.1:8000}';

    /** Las tablas cuyas filas se anotan junto a los tiempos. */
    private const COUNTED_TABLES = [
        'users', 'students', 'enrollments', 'family_unit_students', 'guardian_student_links',
        'image_consent_decisions', 'student_movements', 'audit_logs',
    ];

    private const NO_FILTERS = ['family_unit' => [], 'student_person' => null, 'level' => [], 'state' => []];

    public function __construct()
    {
        parent::__construct();

        $this->setDescription(__('seed.command.measure'));
    }

    public function handle(SeedRunStore $store, TenantContext $context, PermissionResolver $permissions): int
    {
        try {
            (new EnvironmentGuard)->assert();
        } catch (SeedGuardViolation $violation) {
            $this->error($violation->getMessage());

            return self::INVALID;
        }

        $runs = max(1, (int) $this->option('runs'));
        // El rastro de una ejecución sobrevive al centro (`RN-SEED-47`): solo valen los que siguen existiendo.
        $query = $store->table('seed_run_tenants')->where('status', 'completado')->orderByDesc('student_count')
            ->whereExists(fn (Builder $exists) => $exists->from('tenants')
                ->whereColumn('tenants.id', 'seed_run_tenants.affected_tenant_id'));
        $slug = $this->option('tenant');
        $target = ($slug === null ? $query : $query->where('tenant_slug', (string) $slug))->first();
        $profile = $target === null ? null : DemoProfile::tryFrom($target->profile_key);

        if ($target === null || $profile === null) {
            $this->error(__('seed.error.nothing_to_measure'));

            return self::INVALID;
        }

        DB::connection('pgsql_owner')->statement('ANALYZE');

        $tenantId = (int) $target->affected_tenant_id;
        $this->line(__('seed.output.measuring', ['tenant' => $target->tenant_slug, 'students' => $target->student_count, 'runs' => $runs]));

        $context->runFor($tenantId, function () use ($tenantId, $profile, $permissions, $runs): void {
            $this->rows($tenantId);
            $this->consentQueries($tenantId, $profile, $permissions, $runs);
        });

        return $this->endpoints($profile, $target->tenant_slug, $runs);
    }

    private function rows(int $tenantId): void
    {
        $this->table(
            [__('seed.column.entity'), __('seed.column.rows')],
            array_map(fn (string $table): array => [$table, DB::table($table)->where('tenant_id', $tenantId)->count()], self::COUNTED_TABLES),
        );
    }

    /** `funcional.md §10.1`: los cuatro usos de `STATE_SQL`. */
    private function consentQueries(int $tenantId, DemoProfile $profile, PermissionResolver $permissions, int $runs): void
    {
        $admin = User::query()->where('email', $profile->adminEmail())->firstOrFail();
        $decision = $permissions->decide($admin, 'consentimiento_imagen.leer');
        $service = app(ImageConsentService::class);
        $students = DB::table('family_unit_students')->where('tenant_id', $tenantId)->whereNull('deleted_at')
            ->distinct()->pluck('student_person_id')->map(fn (mixed $id): int => (int) $id)->all();
        $lastPage = max(1, (int) ceil($service->page($decision, $admin, self::NO_FILTERS, ImageConsentService::DEFAULT_SORT, 1, 25)['total'] / 25));
        $page = fn (string $sort, int $number, array $filters = self::NO_FILTERS): Closure => fn () => $service->page($decision, $admin, $filters, $sort, $number, 25);

        $cases = [
            'page 1 (last_decision_at)' => $page('last_decision_at', 1),
            'page 1 (-last_decision_at)' => $page('-last_decision_at', 1),
            'page 1 (state)' => $page('state', 1),
            'page 1 (-state)' => $page('-state', 1),
            'page 1 state=pendiente' => $page(ImageConsentService::DEFAULT_SORT, 1, ['state' => ['pendiente']] + self::NO_FILTERS),
            "page {$lastPage} (last)" => $page(ImageConsentService::DEFAULT_SORT, $lastPage),
            'exportRows, all' => fn () => iterator_count($service->exportRows($decision, $admin, self::NO_FILTERS)),
            'authorizedAmong (all)' => fn () => $service->authorizedAmong('web', $students),
            'statesOf (all)' => fn () => $service->statesOf($students, false),
        ];

        $timings = [];
        $plans = [];

        foreach ($cases as $name => $case) {
            $captured = null;
            DB::listen(function (QueryExecuted $query) use (&$captured): void {
                if ($captured === null && str_contains($query->sql, 'WITH students AS')) {
                    $captured = [$query->sql, $query->bindings, $query->connectionName];
                }
            });
            $case();
            // El oyente de este caso ya tiene su consulta; `$captured !== null` impide que la cambien los siguientes.
            $plans[$name] = $captured;
            $timings[] = [$name, ...$this->stats($case, $runs)];
        }

        $this->table([__('seed.column.case'), __('seed.column.median'), __('seed.column.p95')], $timings);

        foreach ($plans as $name => $plan) {
            if ($plan === null) {
                continue;
            }

            [$sql, $bindings, $connection] = $plan;
            $this->line("--- {$name} ({$connection})");

            foreach (DB::connection($connection)->select('EXPLAIN (ANALYZE, BUFFERS) '.$sql, $bindings) as $row) {
                $this->line($row->{'QUERY PLAN'});
            }
        }
    }

    /** `funcional.md §10.2`: `GET /image-consents`, `/users`, `/me` y `/student-movements` por HTTP real. */
    private function endpoints(DemoProfile $profile, string $slug, int $runs): int
    {
        $password = (string) env('DEMO_SEED_PASSWORD', '');

        if ($password === '') {
            $this->warn(__('seed.output.measure_no_password'));

            return self::SUCCESS;
        }

        // La contraseña solo sale hacia la propia máquina, y sin seguir redirecciones.
        if (! in_array(parse_url((string) $this->option('api'), PHP_URL_HOST), ['127.0.0.1', 'localhost'], true)) {
            $this->error(__('seed.error.measure_host'));

            return self::INVALID;
        }

        $base = rtrim((string) $this->option('api'), '/').'/api/v1';
        $headers = ['Host' => $slug.'.'.config('tenancy.base_domain'), 'Accept' => 'application/json'];
        $jar = [];
        $send = function (string $method, string $path, array $data = []) use ($base, $headers, &$jar) {
            $request = Http::withHeaders($headers + [
                'Cookie' => implode('; ', array_map(fn (string $name): string => "{$name}={$jar[$name]}", array_keys($jar))),
                'X-XSRF-TOKEN' => urldecode($jar['XSRF-TOKEN'] ?? ''),
            ])->withoutRedirecting()->timeout(120);
            $response = $method === 'GET' ? $request->get($base.$path) : $request->post($base.$path, $data);

            foreach ($response->headers()['Set-Cookie'] ?? [] as $cookie) {
                [$name, $value] = explode('=', explode(';', $cookie, 2)[0], 2);
                $jar[$name] = $value;
            }

            return $response;
        };

        $send('GET', '/auth/csrf-cookie');
        $login = $send('POST', '/auth/session', ['email' => $profile->adminEmail(), 'password' => $password]);

        if (! $login->successful()) {
            $this->error(__('seed.error.measure_login', ['status' => $login->status()]));

            return self::FAILURE;
        }

        $paths = ['/me', '/users?per_page=25', '/users?per_page=25&q=garcia', '/image-consents?per_page=25', '/image-consents?per_page=25&state=pendiente'];

        if (in_array('prl', $profile->modules(), true)) {
            $paths[] = '/student-movements?per_page=25';
        }

        $timings = [];

        foreach ($paths as $path) {
            $status = 0;
            $stats = $this->stats(function () use ($send, $path, &$status): void {
                $status = $send('GET', $path)->status();
            }, $runs);
            $timings[] = ["GET {$path}", ...$stats, $status];
        }

        $this->table([__('seed.column.case'), __('seed.column.median'), __('seed.column.p95'), __('seed.column.status')], $timings);

        // Una cifra de una respuesta de error no mide nada.
        return array_filter($timings, fn (array $row): bool => $row[3] !== 200) === [] ? self::SUCCESS : self::FAILURE;
    }

    /**
     * Una ejecución de calentamiento y `$runs` medidas.
     *
     * @return array{0: string, 1: string} mediana y percentil 95 (rango más próximo), en milisegundos
     */
    private function stats(Closure $case, int $runs): array
    {
        $case();
        $times = [];

        for ($i = 0; $i < $runs; $i++) {
            $start = hrtime(true);
            $case();
            $times[] = (hrtime(true) - $start) / 1e6;
        }

        sort($times);
        $median = ($times[(int) floor(($runs - 1) / 2)] + $times[(int) ceil(($runs - 1) / 2)]) / 2;

        return [number_format($median, 1, '.', ''), number_format($times[(int) ceil(0.95 * $runs) - 1], 1, '.', '')];
    }
}

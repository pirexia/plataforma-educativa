<?php

namespace App\Modules\Calif\Application;

use App\Models\User;
use App\Modules\Acad\Domain\TeachingMembership;
use App\Modules\Alum\Domain\EnrollmentRoster;
use App\Modules\Alum\Domain\RosterEntry;
use App\Modules\Calif\Domain\Models\GroupEvaluation;
use App\Modules\Calif\Domain\Models\ReportCard;
use App\Modules\Calif\Domain\Models\ReportCardRun;
use App\Modules\Calif\Domain\Models\ReportCardSettings;
use App\Modules\Calif\Infrastructure\Jobs\GenerateReportCard;
use App\Modules\Core\Domain\PersonDirectory;
use App\Modules\Core\Domain\TenantSettingsReader;
use App\Modules\Curso\Domain\AcademicYearReadOnlyException;
use App\Modules\Curso\Domain\AcademicYearSharedLock;
use App\Modules\FamUnit\Domain\FamilyMembership;
use App\Support\Api\ApiException;
use App\Support\Authorization\PermissionDecision;
use App\Support\Authorization\Scope;
use App\Support\Authorization\ScopedQuery;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Batch;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * REQ-CALIF/funcional.md §4.7, `RN-CALIF-09`, `-50` a `-52`, P6 a P8 (1.17-a, `REQ-CALIF-002`): emisiones de boletines.
 * La petición solo valida, crea la emisión y sus boletines en `pendiente` y encola un trabajo por boletín (`INV-012`).
 * Fichero sancionado de `AR-10` (recurso `boletin`).
 *
 * Bloqueos, en este orden: curso (`FOR SHARE`) → evaluaciones de grupo (`FOR UPDATE`, por id). La fila de la emisión se
 * bloquea `FOR UPDATE` para cambiar su estado.
 */
final class ReportCardRunService
{
    public const OPEN_STATUSES = ['pendiente', 'en_curso'];

    public function __construct(
        private readonly CalifYears $years,
        private readonly GroupEvaluationService $evaluations,
        private readonly EnrollmentRoster $roster,
        private readonly FamilyMembership $family,
        private readonly PersonDirectory $people,
        private readonly TeachingMembership $membership,
        private readonly TenantSettingsReader $settings,
        private readonly AcademicYearSharedLock $sharedLock,
        private readonly ScopedQuery $scopedQuery,
        private readonly TenantContext $tenant,
    ) {}

    /**
     * api.md §4, `POST /report-card-runs`: de una evaluación de grupo **o** de todas las cerradas de un período (este solo
     * con `todos`).
     *
     * @return list<ReportCardRun>
     */
    public function request(?string $evaluationPublicId, ?string $periodPublicId, User $actor, PermissionDecision $decision): array
    {
        [$yearId, $ids, $single] = $evaluationPublicId !== null
            ? $this->targetOfEvaluation($evaluationPublicId, $actor, $decision)
            : $this->targetsOfPeriod((string) $periodPublicId, $actor, $decision);

        /** @var list<array{run: ReportCardRun, cards: list<int>}> $planned */
        $planned = DB::transaction(function () use ($yearId, $ids, $single, $actor): array {
            $year = $this->sharedLock->lockForShareById($yearId) ?? throw ApiException::notFound();

            if ($year->isReadOnly()) {
                throw new AcademicYearReadOnlyException($year);
            }

            $evaluations = $this->evaluations->lockForEmission($ids);
            $closed = array_values(array_filter($evaluations, static fn (GroupEvaluation $e): bool => $e->status === 'cerrada'));

            if ($closed === [] || ($single && count($closed) !== count($evaluations))) {
                throw CalifErrors::conflict('calif.conflict.not_closed');
            }

            if (ReportCardRun::query()->whereIn('group_evaluation_id', array_map(static fn (GroupEvaluation $e): int => (int) $e->id, $closed))
                ->whereIn('status', self::OPEN_STATUSES)->exists()) {
                throw CalifErrors::conflict('calif.conflict.run_in_progress');
            }

            $today = CarbonImmutable::parse(CarbonImmutable::now($this->settings->timezone())->toDateString());
            $planned = [];

            foreach ($closed as $evaluation) {
                $entries = $this->roster->activeEnrollmentsOfGroup((int) $evaluation->group_id, $today);

                if ($entries === []) {
                    continue;
                }

                $planned[] = $this->plan($evaluation, $entries, $actor);
            }

            // P8: sin matrículas activas no se crea emisión.
            if ($planned === []) {
                throw CalifErrors::conflict('calif.conflict.no_enrollments');
            }

            return $planned;
        });

        // Tras confirmar: el trabajo lee las filas. Si el encolado falla, las emisiones sin encolar quedan `fallida` para
        // no bloquear el grupo (#1061).
        foreach ($planned as $index => $item) {
            try {
                $this->dispatch($item['run'], $item['cards']);
            } catch (Throwable $e) {
                $this->abortUnqueued(array_column(array_slice($planned, $index), 'run'));

                throw $e;
            }
        }

        return array_column($planned, 'run');
    }

    /** @return array{0: int, 1: list<int>, 2: bool} curso, evaluaciones y si es una sola */
    private function targetOfEvaluation(string $publicId, User $actor, PermissionDecision $decision): array
    {
        $evaluation = $this->evaluations->findForEmission($publicId);

        if ($evaluation === null || ! $this->years->isReadable((int) $evaluation->academic_year_id, $actor)) {
            // Con solo `grupo`, inexistente y ajeno son indistinguibles (`RN-CALIF-05`, `-09`).
            throw $decision->isUnrestricted() ? CalifErrors::invalid('group_evaluation', 'calif.validation.parent_not_found') : ApiException::notFound();
        }

        $tutored = $decision->isUnrestricted() || ($decision->hasScope(Scope::Grupo) && in_array(
            (int) $evaluation->group_id,
            $this->membership->tutoredGroupIdsFor((int) $actor->id, (int) $evaluation->academic_year_id),
            true,
        ));

        if (! $tutored) {
            throw ApiException::notFound();
        }

        return [(int) $evaluation->academic_year_id, [(int) $evaluation->id], true];
    }

    /** @return array{0: int, 1: list<int>, 2: bool} */
    private function targetsOfPeriod(string $publicId, User $actor, PermissionDecision $decision): array
    {
        if (! $decision->isUnrestricted()) {
            throw ApiException::notFound();
        }

        $period = $this->evaluations->periodForEmission($publicId);

        if ($period === null || ! $this->years->isReadable((int) $period->academic_year_id, $actor)) {
            throw CalifErrors::invalid('evaluation_period', 'calif.validation.parent_not_found');
        }

        return [(int) $period->academic_year_id, $this->evaluations->idsOfPeriod((int) $period->id), false];
    }

    /**
     * `RN-CALIF-52`, P6: un boletín por matrícula y por cada idioma distinto de sus tutores legales con vínculo activo,
     * más el del centro. Solo idiomas activos del centro.
     *
     * @param  list<RosterEntry>  $entries
     * @return array{run: ReportCardRun, cards: list<int>}
     */
    private function plan(GroupEvaluation $evaluation, array $entries, User $actor): array
    {
        $guardians = [];

        foreach ($entries as $entry) {
            $guardians[$entry->enrollmentId] = [];

            foreach ($this->family->activeGuardiansOf($entry->studentPersonId) as $guardian) {
                if ($guardian->isLegalGuardian) {
                    $guardians[$entry->enrollmentId][] = $guardian->guardianPersonId;
                }
            }
        }

        $locales = $this->people->localesByPersonIds(array_values(array_unique(array_merge([], ...array_values($guardians)))));
        $default = $this->settings->defaultLocale();
        $active = array_values(array_unique([...$this->settings->activeLocales(), $default]));

        // P2: instantánea; cambiar el ajuste solo afecta a emisiones posteriores.
        $validationRequired = (bool) ReportCardSettings::query()->first()?->tutor_validation_required;

        $run = ReportCardRun::create([
            'academic_year_id' => $evaluation->academic_year_id,
            'group_evaluation_id' => $evaluation->id,
            'status' => 'pendiente',
            'requested_by' => $actor->id,
        ]);
        $cards = [];

        foreach ($entries as $entry) {
            $wanted = [$default => true];

            foreach ($guardians[$entry->enrollmentId] as $personId) {
                $locale = $locales[$personId] ?? null;

                if ($locale !== null && in_array($locale, $active, true)) {
                    $wanted[$locale] = true;
                }
            }

            foreach (array_keys($wanted) as $locale) {
                $cards[] = (int) ReportCard::create([
                    'academic_year_id' => $evaluation->academic_year_id,
                    'report_card_run_id' => $run->id,
                    'group_evaluation_id' => $evaluation->id,
                    'enrollment_id' => $entry->enrollmentId,
                    'locale' => $locale,
                    'status' => 'pendiente',
                    'validation_required' => $validationRequired,
                ])->id;
            }
        }

        $run->fill(['total' => count($cards)])->save();

        return ['run' => $run, 'cards' => $cards];
    }

    /** @param  list<int>  $cardIds */
    private function dispatch(ReportCardRun $run, array $cardIds): void
    {
        $tenantId = $this->tenant->tenantId();
        $runId = (int) $run->id;

        // `onQueue` en el lote: el `bulk` del driver `database` ignora la cola de cada trabajo (P3: un fallo no lo cancela).
        $batch = Bus::batch(array_map(static fn (int $id): GenerateReportCard => new GenerateReportCard($tenantId, $id), $cardIds))
            ->name('calif.report_cards')
            ->onQueue(GenerateReportCard::QUEUE)
            ->allowFailures()
            ->finally(static function (Batch $batch) use ($runId): void {
                app(ReportCardRunService::class)->refresh($runId);
            })
            ->dispatch();

        $run->batch_id = $batch->id;
        $run->save();
    }

    /** @param  list<ReportCardRun>  $runs  Si esto también falla, quedan para el comando de huérfanas. */
    private function abortUnqueued(array $runs): void
    {
        try {
            foreach ($runs as $run) {
                DB::transaction(function () use ($run): void {
                    if (! $this->isRunWritable((int) $run->id)) {
                        return;
                    }

                    $locked = ReportCardRun::query()->whereKey($run->getKey())->lockForUpdate()->firstOrFail();

                    // #1155: si el lote llegó a encolarse y ya terminó, se respeta su resultado.
                    if (in_array($locked->status, self::OPEN_STATUSES, true)) {
                        $this->fail($locked, 'enqueue_failed');
                    }
                });
            }
        } catch (Throwable $e) {
            report($e);
        }
    }

    /** Boletines `pendiente` a `fallido` y emisión `fallida`. Dentro de una transacción, con la emisión bloqueada. */
    private function fail(ReportCardRun $run, string $code): void
    {
        foreach (ReportCard::query()->where('report_card_run_id', $run->id)->where('status', 'pendiente')->lockForUpdate()->get() as $card) {
            $card->fill(['status' => 'fallido', 'failure_code' => $code])->save();
        }

        $this->recount($run);
        $run->fill(['status' => 'fallida', 'finished_at' => now()])->save();
    }

    /** Con la cola `database`: si queda algún trabajo del lote, la emisión espera turno, no está huérfana (#1061). */
    private function hasQueuedJobs(?string $batchId): bool
    {
        if ($batchId === null || $batchId === '' || config('queue.default') !== 'database') {
            return false;
        }

        return DB::connection(config('queue.connections.database.connection'))
            ->table((string) config('queue.connections.database.table', 'jobs'))
            ->where('queue', GenerateReportCard::QUEUE)
            ->where('payload', 'like', "%{$batchId}%")
            ->exists();
    }

    /** La primera vez que un trabajo de la emisión empieza. */
    public function markStarted(int $runId): void
    {
        DB::transaction(function () use ($runId): void {
            if (! $this->isRunWritable($runId)) {
                return;
            }

            $run = ReportCardRun::query()->whereKey($runId)->lockForUpdate()->first();

            if ($run !== null && $run->status === 'pendiente') {
                $run->fill(['status' => 'en_curso'])->save();
            }
        });
    }

    /**
     * Recuenta los boletines de la emisión y, sin ninguno pendiente, la cierra. Una emisión ya terminada no se toca.
     */
    public function refresh(int $runId): void
    {
        DB::transaction(function () use ($runId): void {
            if (! $this->isRunWritable($runId)) {
                return;
            }

            $run = ReportCardRun::query()->whereKey($runId)->lockForUpdate()->first();

            if ($run === null || ! in_array($run->status, self::OPEN_STATUSES, true)) {
                return;
            }

            $this->recount($run);

            if (! ReportCard::query()->where('report_card_run_id', $run->id)->where('status', 'pendiente')->exists()) {
                $run->status = match (true) {
                    $run->failed === 0 => 'completada',
                    $run->generated === 0 => 'fallida',
                    default => 'completada_con_errores',
                };
                $run->finished_at = now();
            }

            if ($run->isDirty()) {
                $run->save();
            }
        });
    }

    /** Un curso de solo lectura rechaza toda escritura (`YC001`): la emisión queda como esté. Dentro de una transacción. */
    private function isRunWritable(int $runId): bool
    {
        $yearId = ReportCardRun::query()->whereKey($runId)->value('academic_year_id');
        $year = $yearId === null ? null : $this->sharedLock->lockForShareById((int) $yearId);

        return $year !== null && ! $year->isReadOnly();
    }

    private function recount(ReportCardRun $run): void
    {
        $count = static fn (array $statuses): int => ReportCard::query()->where('report_card_run_id', $run->id)->whereIn('status', $statuses)->count();

        $run->generated = $count(['generado', 'sustituido']);
        $run->failed = $count(['fallido']);
    }

    /**
     * P7, operacion.md §4: anula las emisiones sin progreso desde antes de `$before`; sus boletines `pendiente` quedan
     * `fallido` y los trabajos que lleguen tarde no generan nada. No se anula la que aún tiene trabajos en la cola, y la
     * que ya no tiene boletines pendientes se cierra con su resultado. Un curso de solo lectura no se toca.
     *
     * @return int emisiones anuladas
     */
    public function cancelStale(CarbonImmutable $before): int
    {
        $cancelled = 0;

        foreach (ReportCardRun::query()->whereIn('status', self::OPEN_STATUSES)->where('updated_at', '<', $before)->orderBy('id')->get() as $stale) {
            if (! ReportCard::query()->where('report_card_run_id', $stale->id)->where('status', 'pendiente')->exists()) {
                $this->refresh((int) $stale->id);

                continue;
            }

            if ($this->hasQueuedJobs($stale->batch_id)) {
                continue;
            }

            $batchId = DB::transaction(function () use ($stale, $before): ?string {
                $year = $this->sharedLock->lockForShareById((int) $stale->academic_year_id);

                if ($year === null || $year->isReadOnly()) {
                    return null;
                }

                $run = ReportCardRun::query()->whereKey($stale->getKey())->lockForUpdate()->first();

                if ($run === null || ! in_array($run->status, self::OPEN_STATUSES, true) || $run->updated_at >= $before) {
                    return null;
                }

                $this->fail($run, 'run_stale');

                return (string) $run->batch_id;
            });

            if ($batchId !== null) {
                $cancelled++;

                if ($batchId !== '') {
                    Bus::findBatch($batchId)?->cancel();
                }
            }
        }

        return $cancelled;
    }

    /**
     * @param  array{group_evaluation: list<string>, status: list<string>, sort: string, per_page: int}  $filters
     * @return LengthAwarePaginator<int, ReportCardRun>
     */
    public function list(?string $academicYear, array $filters, User $actor, PermissionDecision $decision): LengthAwarePaginator
    {
        $year = $this->years->forListing($academicYear, $actor);
        $query = $this->scopedQuery->constrain(ReportCardRun::query(), 'boletin', $decision, $actor)
            ->where('academic_year_id', $year->id);

        if ($filters['group_evaluation'] !== []) {
            $query->whereIn('group_evaluation_id', $this->evaluationIds($filters['group_evaluation']));
        }

        if ($filters['status'] !== []) {
            $query->whereIn('status', $filters['status']);
        }

        return $query->orderBy('created_at', str_starts_with($filters['sort'], '-') ? 'desc' : 'asc')
            ->orderBy('id')
            ->paginate($filters['per_page']);
    }

    public function find(string $publicId, User $actor, PermissionDecision $decision): ReportCardRun
    {
        $run = $this->scopedQuery->constrain(ReportCardRun::query(), 'boletin', $decision, $actor)
            ->where('public_id', $publicId)
            ->firstOrFail();
        $this->years->forRow((int) $run->academic_year_id, $actor);

        return $run;
    }

    /**
     * @param  list<string>  $publicIds
     * @return list<int>
     */
    private function evaluationIds(array $publicIds): array
    {
        return array_values(array_filter(array_map(fn (string $p): ?int => $this->evaluations->findForEmission($p)?->id, $publicIds)));
    }
}

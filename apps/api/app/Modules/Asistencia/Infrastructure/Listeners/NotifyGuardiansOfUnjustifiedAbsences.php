<?php

namespace App\Modules\Asistencia\Infrastructure\Listeners;

use App\Modules\Alum\Domain\EnrollmentRoster;
use App\Modules\Asistencia\Domain\Events\UnjustifiedAbsenceThresholdReached;
use App\Modules\Core\Domain\Notifier;
use App\Modules\Core\Domain\PersonDirectory;
use App\Modules\FamUnit\Domain\FamilyMembership;
use App\Modules\FamUnit\Domain\GuardianOfStudent;
use App\Support\Modules\ModuleAvailability;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use RuntimeException;
use Throwable;

/**
 * REQ-ACAD-003 punto 3, `asistencia.md §8.4`: avisa a los **tutores legales con vínculo activo** del alumno (`RN-FAM-UNIT-35`:
 * un vínculo revocado no recibe nada). El tutor de grupo no se avisa (sin decidir): ve la alerta en la bandeja.
 *
 * Encolado (`INV-012`): el centro lo restaura `Queue::createPayloadUsing()` (`ADR-033 §8`). El trabajo solo lleva
 * identificadores. Repetirlo no duplica: la clave de idempotencia es la alerta (`RN-COM-11`).
 */
class NotifyGuardiansOfUnjustifiedAbsences implements ShouldQueue
{
    use InteractsWithQueue;

    public const TYPE = 'asistencia.faltas_sin_justificar';

    public string $queue = 'notify';

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 300];

    /** Por debajo del `retry_after` más corto de la conexión (90 s). */
    public int $timeout = 60;

    public function __construct(
        private readonly EnrollmentRoster $roster,
        private readonly FamilyMembership $families,
        private readonly PersonDirectory $people,
        private readonly Notifier $notifier,
        private readonly ModuleAvailability $modules,
    ) {}

    public function handle(UnjustifiedAbsenceThresholdReached $event): void
    {
        if (! $this->modules->isEnabled('asistencia')) {
            return;
        }

        $entry = $this->roster->entriesByIds([$event->enrollmentId])[$event->enrollmentId] ?? null;

        if ($entry === null) {
            return;
        }

        $guardians = array_values(array_map(
            static fn (GuardianOfStudent $g): int => $g->guardianPersonId,
            array_filter($this->families->activeGuardiansOf($entry->studentPersonId), static fn (GuardianOfStudent $g): bool => $g->isLegalGuardian),
        ));
        $name = $this->people->givenNamesByIds([$entry->studentPersonId])[$entry->studentPersonId] ?? '';

        if ($guardians === [] || $name === '') {
            return;
        }

        $userIds = [];

        foreach ($this->people->usersByPersonIds($guardians) as $user) {
            if (! $user->removed) {
                $userIds[] = $user->userId;
            }
        }

        if ($userIds === []) {
            return;
        }

        try {
            $this->notifier->notify(
                self::TYPE,
                $userIds,
                ['alumno' => $name, 'faltas' => $event->absenceCount],
                originKey: $event->alertPublicId,
                idempotencyKey: $event->alertPublicId,
            );
        } catch (Throwable $e) {
            // #1040: el mensaje de una `QueryException` lleva los parámetros (el nombre del menor) y acabaría en
            // `failed_jobs` y en el registro. Se relanza sin la excepción original.
            throw new RuntimeException(sprintf('Aviso de faltas de la alerta %s: %s.', $event->alertPublicId, $e::class));
        }
    }
}

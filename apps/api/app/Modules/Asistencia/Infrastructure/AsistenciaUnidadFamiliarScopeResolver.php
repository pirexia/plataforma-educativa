<?php

namespace App\Modules\Asistencia\Infrastructure;

use App\Models\User;
use App\Modules\Alum\Domain\PersonEnrollmentDirectory;
use App\Modules\Alum\Domain\RosterEntry;
use App\Modules\Asistencia\Domain\Models\AttendanceMark;
use App\Modules\Core\Domain\PersonDirectory;
use App\Modules\FamUnit\Domain\FamilyMembership;
use App\Support\Authorization\Contracts\ScopeResolver;
use App\Support\Authorization\Scope;
use Illuminate\Database\Eloquent\Builder;

/**
 * REQ-ACAD/asistencia.md §3.3, §7.2 (1.13-b T1, `RN-ACAD-182`, `REQ-FAM-UNIT-002`, `ADR-044 §3.4`, `ADR-063 §5.2`):
 * `unidad_familiar` sobre el recurso `asistencia`, **solo `asistencia.leer`** (el catálogo no admite el ámbito en las demás
 * acciones). Alcanza únicamente las **marcas** de las matrículas de los alumnos que la persona del sujeto alcanza por un
 * vínculo **activo** (contrato público `FamilyMembership::studentPersonIdsReachedBy()`; un tutor con el acceso revocado no
 * ve nada) y de ahí a matrículas por `PersonEnrollmentDirectory` (`alum`, §8.2.1; de cualquier estado y curso: la marca de
 * una matrícula dada de baja sigue siendo de su familia).
 *
 * Sobre un **pase** y una **alerta** resuelve a conjunto vacío, de forma explícita y no como efecto del «modelo inesperado»
 * (`RN-ACAD-182`: la familia no ve quién pasó lista ni otros alumnos; `RN-ACAD-192`: las alertas son una herramienta de
 * tutoría): listado vacío y detalle `404`. Sujeto sin persona, sin faceta de tutor o sin vínculos activos ⇒ ninguna fila.
 * Sin caché entre peticiones (`RN-ACAD-183`, `ADR-044 §4.7`). Un modelo inesperado también falla en cerrado.
 *
 * No consulta los modelos (`AR-10`): solo acota el constructor con ids que le dan las interfaces públicas de `fam_unit`,
 * `alum` y `Core` (`INV-007`), resueltas de forma perezosa (el resolutor se registra en el arranque, `CA-PERM-030`).
 */
final class AsistenciaUnidadFamiliarScopeResolver implements ScopeResolver
{
    public function scope(): Scope
    {
        return Scope::UnidadFamiliar;
    }

    public function resource(): string
    {
        return 'asistencia';
    }

    /**
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public function constrain(Builder $query, User $subject): Builder
    {
        $model = $query->getModel();

        // `RN-ACAD-182`, `-192`: pases y alertas no se alcanzan por `unidad_familiar` (y cualquier otro modelo, tampoco).
        if (! $model instanceof AttendanceMark) {
            return $query->whereRaw('1 = 0');
        }

        $personId = app(PersonDirectory::class)->personIdForUser((int) $subject->id);

        if ($personId === null) {
            return $query->whereRaw('1 = 0');
        }

        $reached = app(FamilyMembership::class)->studentPersonIdsReachedBy($personId);

        if ($reached === []) {
            return $query->whereRaw('1 = 0');
        }

        $enrollmentIds = [];

        foreach (app(PersonEnrollmentDirectory::class)->enrollmentsOfPersons($reached) as $entries) {
            foreach ($entries as $entry) {
                /** @var RosterEntry $entry */
                $enrollmentIds[] = $entry->enrollmentId;
            }
        }

        return $enrollmentIds === []
            ? $query->whereRaw('1 = 0')
            : $query->whereIn($model->qualifyColumn('enrollment_id'), $enrollmentIds);
    }
}

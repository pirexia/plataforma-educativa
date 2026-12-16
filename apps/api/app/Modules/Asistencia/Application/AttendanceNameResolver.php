<?php

namespace App\Modules\Asistencia\Application;

use App\Modules\Alum\Domain\RosterEntry;
use App\Modules\Core\Domain\PersonDirectory;

/**
 * REQ-ACAD/asistencia.md `RN-ACAD-162` (1.13-b T2): nombre visible de los alumnos de una lista de entradas, en una consulta, y
 * nada más de la persona. Lo comparten el servicio de pases, el de alertas y el de informes (sin dependencia circular entre ellos).
 */
final class AttendanceNameResolver
{
    public function __construct(private readonly PersonDirectory $people) {}

    /**
     * Nombre visible por id de persona. Un alumno borrado o ilegible da cadena vacía, nunca otro dato.
     *
     * @param  array<int|string, RosterEntry>  $entries
     * @return array<int, string>
     */
    public function namesOf(array $entries): array
    {
        $personIds = array_values(array_unique(array_map(static fn (RosterEntry $e): int => $e->studentPersonId, array_values($entries))));

        if ($personIds === []) {
            return [];
        }

        $names = [];

        foreach ($this->people->refsByIds($personIds) as $id => $ref) {
            $names[(int) $id] = $ref->removed ? '' : $ref->displayName;
        }

        return $names;
    }

    /**
     * Nombre en el idioma del usuario con respaldo a es-ES y, si no hay, al primero o al código.
     *
     * @param  array<string, string>  $translations
     */
    public function localized(array $translations, string $fallback): string
    {
        $locale = app()->getLocale();

        foreach ([$locale, str_contains($locale, '-') ? substr($locale, 0, 2) : $locale.'-'.strtoupper($locale), 'es-ES'] as $candidate) {
            if (isset($translations[$candidate]) && $translations[$candidate] !== '') {
                return $translations[$candidate];
            }
        }

        $first = reset($translations);

        return $first !== false && $first !== '' ? $first : $fallback;
    }
}

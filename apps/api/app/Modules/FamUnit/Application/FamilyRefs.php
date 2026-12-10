<?php

namespace App\Modules\FamUnit\Application;

use App\Modules\Core\Domain\PersonDirectory;
use App\Modules\Core\Domain\PersonRef;
use App\Modules\Core\Domain\UserDirectory;
use App\Modules\Core\Domain\UserPersonRef;

/**
 * REQ-FAM-UNIT/api.md §1.2 a §1.4: resolución de nombres y `public_id` de personas y usuarios por la interfaz de
 * `Core\Domain` (`INV-007`), nunca leyendo `people` ni `users`. Memoizada **solo dentro de la petición** (se registra
 * con `scoped`, `RN-FAM-UNIT-34`): las representaciones piden el nombre de cada fila sin una consulta por fila.
 */
final class FamilyRefs
{
    /** @var array<int, PersonRef> */
    private array $persons = [];

    /** @var array<int, UserPersonRef> */
    private array $users = [];

    /** @var array<int, string> id interno de usuario => `public_id` */
    private array $actors = [];

    /** @var array<int, string> id interno de usuario => nombre visible (vacío si el usuario está borrado) */
    private array $actorNames = [];

    /** `revocacion_tutor.leer` del sujeto de la petición: si ve el campo `revocation` de los vínculos (`api.md §1.4`). */
    private bool $withRevocation = false;

    /** @var array<int, string> id interno de tutor => `public_id` */
    private array $guardians = [];

    public function __construct(
        private readonly PersonDirectory $people,
        private readonly UserDirectory $userDirectory,
        private readonly GuardianService $guardianService,
    ) {}

    /**
     * @param  list<int>  $personIds
     */
    public function preloadPersons(array $personIds): void
    {
        $missing = array_values(array_diff(array_unique($personIds), array_keys($this->persons)));

        foreach ($this->people->refsByIds($missing) as $id => $ref) {
            $this->persons[$id] = $ref;
        }
    }

    /**
     * @param  list<int>  $personIds  ids de persona de los tutores
     */
    public function preloadUsers(array $personIds): void
    {
        $missing = array_values(array_diff(array_unique($personIds), array_keys($this->users)));

        foreach ($this->people->usersByPersonIds($missing) as $personId => $ref) {
            $this->users[$personId] = $ref;
        }
    }

    /**
     * `public_id` de los usuarios que verificaron o revocaron un vínculo.
     *
     * @param  list<int>  $userIds
     */
    public function preloadActors(array $userIds): void
    {
        $missing = array_values(array_diff(array_unique($userIds), array_keys($this->actorNames)));

        if ($missing === []) {
            return;
        }

        foreach ($this->userDirectory->refsByIds($missing) as $id => $ref) {
            $this->actors[$id] = $ref->publicId;
            $this->actorNames[$id] = $ref->displayName;
        }

        // Los no resueltos (usuario borrado o de otro centro) también se memorizan: no se repite la consulta por fila.
        foreach ($missing as $id) {
            $this->actorNames[$id] ??= '';
        }
    }

    /**
     * `public_id` de los tutores que decidieron (también los dados de baja: la decisión se conserva como evidencia).
     *
     * @param  list<int>  $guardianIds
     */
    public function preloadGuardians(array $guardianIds): void
    {
        $missing = array_values(array_diff(array_unique($guardianIds), array_keys($this->guardians)));

        foreach ($this->guardianService->publicIdsByIds($missing) as $id => $publicId) {
            $this->guardians[$id] = $publicId;
        }
    }

    public function guardianPublicId(int $guardianId): ?string
    {
        $this->preloadGuardians([$guardianId]);

        return $this->guardians[$guardianId] ?? null;
    }

    public function actorPublicId(int $userId): ?string
    {
        $this->preloadActors([$userId]);

        return $this->actors[$userId] ?? null;
    }

    /** Nombre visible del usuario que registró o retiró (REQ-PRL-004, 1.14c-b): vacío si el usuario está borrado. */
    public function actorDisplayName(int $userId): string
    {
        $this->preloadActors([$userId]);

        return $this->actorNames[$userId] ?? '';
    }

    public function showRevocation(bool $show): void
    {
        $this->withRevocation = $show;
    }

    public function showsRevocation(): bool
    {
        return $this->withRevocation;
    }

    public function person(int $personId): ?PersonRef
    {
        $this->preloadPersons([$personId]);

        return $this->persons[$personId] ?? null;
    }

    public function user(int $personId): ?UserPersonRef
    {
        $this->preloadUsers([$personId]);

        return $this->users[$personId] ?? null;
    }
}

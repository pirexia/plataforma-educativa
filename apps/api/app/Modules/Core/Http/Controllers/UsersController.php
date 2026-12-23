<?php

namespace App\Modules\Core\Http\Controllers;

use App\Models\User;
use App\Models\UserStatus;
use App\Modules\Core\Application\AdministrationCapacityGuard;
use App\Modules\Core\Application\CreateUser;
use App\Modules\Core\Application\ExportRateLimit;
use App\Modules\Core\Application\SchoolAdministratorGuard;
use App\Modules\Core\Application\UpdateUser;
use App\Modules\Core\Domain\Events\UserDeactivated;
use App\Modules\Core\Domain\Events\UserRestored;
use App\Modules\Core\Domain\ExportRequestService;
use App\Modules\Core\Http\Requests\IndexUsersRequest;
use App\Modules\Core\Http\Requests\StoreUserExportRequest;
use App\Modules\Core\Http\Requests\StoreUserRequest;
use App\Modules\Core\Http\Requests\UpdateUserRequest;
use App\Modules\Core\Http\Resources\UserResource;
use App\Modules\Core\Infrastructure\UserListFilter;
use App\Support\Api\ApiException;
use App\Support\Api\PagePaginatedResponse;
use App\Support\Api\Rules\QueryBoolean;
use App\Support\Authorization\PermissionResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;

/**
 * api.md §3 (`REQ-CORE-003`). `RN-CORE-06`: nadie se da de baja ni se
 * cambia el estado a sí mismo por esta API. `RN-CORE-07`: siempre al
 * menos un `administrador_centro` vivo/activo.
 */
class UsersController extends Controller
{
    public function __construct(
        private readonly SchoolAdministratorGuard $adminGuard,
        private readonly PermissionResolver $permissions,
        private readonly AdministrationCapacityGuard $capacityGuard,
    ) {}

    public function index(IndexUsersRequest $request): JsonResponse
    {
        $includeDeleted = $request->boolean('include_deleted');
        $actor = Auth::user();

        // permisos.md §2: include_deleted=true exige además usuario.eliminar,
        // no solo usuario.leer (ya exigido por la ruta).
        if ($includeDeleted && (! $actor instanceof User || ! $this->permissions->can($actor, 'usuario.eliminar'))) {
            throw ApiException::forbidden();
        }

        // Los mismos filtros, con el mismo código, que la exportación
        // (ADR-054 §8.2, RN-CORE-85): UserListFilter es la única fuente.
        $query = UserListFilter::apply(User::query()->with(['person', 'roles']), [
            'include_deleted' => $includeDeleted,
            'q' => $request->filled('q') ? $request->string('q')->value() : null,
            'status' => $request->filled('status') ? explode(',', (string) $request->string('status')) : null,
            'role' => $request->filled('role') ? explode(',', (string) $request->string('role')) : null,
            'locale' => $request->filled('locale') ? explode(',', (string) $request->string('locale')) : null,
        ]);

        $sort = (string) $request->string('sort', 'family_name_1');
        $direction = str_starts_with($sort, '-') ? 'desc' : 'asc';
        $column = ltrim($sort, '-');

        if ($column === 'email') {
            $query->orderBy('email', $direction);
        } elseif ($column === 'created_at') {
            $query->orderBy('created_at', $direction);
        } else {
            $query->join('people', 'people.id', '=', 'users.person_id')
                ->orderBy('people.family_name_1', $direction)
                ->select('users.*');
        }

        $paginator = $query->paginate($request->integer('per_page', 25))->withQueryString();

        return PagePaginatedResponse::make($paginator, UserResource::class);
    }

    public function store(StoreUserRequest $request, CreateUser $createUser): JsonResponse
    {
        $result = $createUser->create($request->validated(), $request->user());

        $body = (new UserResource($result['user']))->resolve();

        if ($result['invitation'] !== null) {
            $body['invitation'] = [
                'public_id' => $result['invitation']->public_id,
                'expires_at' => $result['invitation']->expires_at,
            ];
        }

        return response()->json($body, 201);
    }

    /**
     * api.md §14.3 (S6, `CA-CORE-014`): `include_deleted=true` devuelve
     * también a un usuario dado de baja, y exige además `usuario.eliminar`
     * (permisos.md §2). Sin el parámetro, un usuario eliminado es `404`.
     */
    public function show(Request $request, string $publicId): UserResource
    {
        $request->validate(['include_deleted' => ['sometimes', new QueryBoolean]]);

        if (! $request->boolean('include_deleted')) {
            return new UserResource($this->findOrFail($publicId));
        }

        $actor = Auth::user();

        if (! $actor instanceof User || ! $this->permissions->can($actor, 'usuario.eliminar')) {
            throw ApiException::forbidden();
        }

        return new UserResource(User::withTrashed()->with(['person', 'roles'])->where('public_id', $publicId)->firstOrFail());
    }

    /**
     * api.md §14.1, `POST /users/exports` (S1, RN-CORE-85). La generación
     * ocurre en cola (INV-012); el permiso `usuario.exportar` lo exige la
     * ruta, y `include_deleted` exige además `usuario.eliminar`, igual que
     * el listado.
     */
    public function storeExport(StoreUserExportRequest $request, ExportRequestService $exports, ExportRateLimit $rateLimit): JsonResponse
    {
        $actor = Auth::user();

        if (! $actor instanceof User) {
            throw ApiException::unauthenticated();
        }

        $rateLimit->hit('users', $actor);

        $filters = Arr::except($request->validated(), ['format']);

        if (($filters['include_deleted'] ?? false) === true && ! $this->permissions->can($actor, 'usuario.eliminar')) {
            throw ApiException::forbidden();
        }

        $export = $exports->request('users', 'csv', $filters, $actor);

        return response()->json(['public_id' => $export->public_id, 'status' => $export->status], 202);
    }

    public function update(UpdateUserRequest $request, string $publicId, UpdateUser $updateUser): UserResource
    {
        $user = $this->findOrFail($publicId);

        return new UserResource($updateUser->update($user, $request->validated()));
    }

    public function destroy(string $publicId): JsonResponse
    {
        $user = $this->findOrFail($publicId);
        $actor = Auth::user();

        if ($actor instanceof User && $actor->is($user)) {
            throw ApiException::conflict('core.validation.cannot_modify_self');
        }

        if ($this->adminGuard->wouldLeaveNoLivingAdministrator($user) && $user->roles->contains('code', 'administrador_centro')) {
            throw ApiException::conflict('core.validation.last_school_administrator');
        }

        // RN-PERM-47 (1.5b, §20.2.1): después de RN-CORE-06/-07, antes de
        // guardar. Dar de baja al único usuario con el conjunto completo de
        // administración se rechaza aunque RN-CORE-07 lo permitiera.
        // Issue #349: RN-CORE-07 se vuelve a comprobar dentro, con el bloqueo
        // por tenant tomado y sobre lecturas frescas; lo de arriba es solo
        // el rechazo temprano que conserva el orden de errores.
        $this->capacityGuard->protect(function () use ($user): void {
            $this->adminGuard->assertNotLastLivingAdministrator($user);

            $user->status = UserStatus::Inactivo;
            $user->save();
            $user->delete();
        });

        event(new UserDeactivated($user->tenant_id, $user->public_id));

        return response()->json(null, 204);
    }

    public function restore(string $publicId): UserResource
    {
        $user = User::withTrashed()->where('public_id', $publicId)->firstOrFail();

        if ($user->deleted_at === null) {
            throw ApiException::notFound();
        }

        if (User::query()->where('email', $user->email)->exists()) {
            throw ApiException::conflict('core.validation.email_duplicate');
        }

        $user->restore();
        $user->status = UserStatus::Inactivo;
        $user->save();

        event(new UserRestored($user->tenant_id, $user->public_id));

        return new UserResource($user->fresh(['person', 'roles']));
    }

    public function updateStatus(Request $request, string $publicId): UserResource
    {
        $request->validate(['status' => ['required', 'in:activo,inactivo']]);

        $user = $this->findOrFail($publicId);
        $actor = Auth::user();

        if ($actor instanceof User && $actor->is($user)) {
            throw ApiException::conflict('core.validation.cannot_modify_self');
        }

        $newStatus = UserStatus::from($request->string('status')->value());

        if ($user->status === UserStatus::Pendiente) {
            throw ApiException::conflict('core.validation.invitation_requires_pending_user');
        }

        if ($newStatus === UserStatus::Inactivo
            && $this->adminGuard->wouldLeaveNoActiveAdministrator($user)
            && $user->roles->contains('code', 'administrador_centro')) {
            throw ApiException::conflict('core.validation.last_school_administrator');
        }

        // RN-PERM-47 (1.5b, §20.2.1): solo el paso a `inactivo` puede
        // quitar a alguien del conjunto de candidatos; después de RN-CORE-07.
        if ($newStatus === UserStatus::Inactivo) {
            $this->capacityGuard->protect(function () use ($user, $newStatus): void {
                // Issue #349: RN-CORE-07 releída con el bloqueo tomado.
                $this->adminGuard->assertNotLastActiveAdministrator($user);

                $user->status = $newStatus;
                $user->save();
            });
        } else {
            $user->status = $newStatus;
            $user->save();
        }

        return new UserResource($user->fresh(['person', 'roles']));
    }

    private function findOrFail(string $publicId): User
    {
        return User::with(['person', 'roles'])->where('public_id', $publicId)->firstOrFail();
    }
}

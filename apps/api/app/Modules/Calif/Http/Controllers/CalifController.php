<?php

namespace App\Modules\Calif\Http\Controllers;

use App\Models\User;
use App\Modules\Acad\Domain\GroupDirectory;
use App\Modules\Calif\Domain\Models\GroupEvaluation;
use App\Modules\Curso\Domain\AcademicYearDirectory;
use App\Support\Authorization\PermissionDecision;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\UnauthorizedException;

/**
 * Base de los controladores de `calif`. Las rutas ya llevan `permission:` (que responde `401` sin sesión), así que el
 * usuario y la `PermissionDecision` existen.
 */
abstract class CalifController extends Controller
{
    protected function actor(Request $request): User
    {
        $user = $request->user();

        if (! $user instanceof User) {
            throw new UnauthorizedException;
        }

        return $user;
    }

    /** La decisión del permiso de la ruta; sin ella no se opera (denegar por defecto, `ADR-044 §4.2`). */
    protected function decision(Request $request): PermissionDecision
    {
        $decision = $request->attributes->get('permission_decision');

        if (! $decision instanceof PermissionDecision) {
            throw new \LogicException('Falta la decisión de permiso de la ruta.');
        }

        return $decision;
    }

    /** @return array{group_evaluation: string, academic_year: string|null, group: string|null, evaluation_status: string} */
    protected function evaluationKeys(GroupEvaluation $evaluation): array
    {
        return [
            'group_evaluation' => (string) $evaluation->public_id,
            'academic_year' => app(AcademicYearDirectory::class)->findById((int) $evaluation->academic_year_id)?->publicId,
            'group' => app(GroupDirectory::class)->findById((int) $evaluation->group_id)?->publicId,
            'evaluation_status' => (string) $evaluation->status,
        ];
    }
}

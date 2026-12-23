<?php

namespace App\Modules\Backoffice\Application;

use App\Modules\Backoffice\Domain\AdminActionLogAction;
use App\Modules\Backoffice\Domain\Models\AdminActionLog;
use App\Modules\Backoffice\Domain\Models\DualAuthorization;
use App\Modules\Backoffice\Domain\Models\PlatformAdmin;
use App\Support\Api\ApiException;

/**
 * REQ-BO-007, RN-BO-112 y RN-BO-113 (issue #971). `RN-BO-19` exige dos
 * cuentas distintas; esto exige además que no las controle la misma
 * persona. Quien crea una cuenta o restablece su segundo factor puede
 * hacerse con ella, así que no cuenta como segunda persona respecto a
 * ella, ni directamente ni a través de una cadena (A crea B, B crea C).
 * El dato sale de `admin_action_logs`, que es de solo anexar. Las
 * cuentas creadas o restablecidas desde la consola del servidor no
 * tienen actor y no atan a nadie.
 */
final class ApproverIndependence
{
    public function guard(DualAuthorization $authorization, PlatformAdmin $approver): void
    {
        $controllers = $this->controllers();

        if ($this->controls($controllers, $authorization->requested_by, $approver->id)
            || $this->controls($controllers, $approver->id, $authorization->requested_by)) {
            throw ApiException::conflict('bo.dual_auth.related_actor');
        }

        $this->guardWaitingPeriod($approver);
    }

    /** Cuentas dadas de alta por otro administrador: esperan antes de poder aprobar. */
    private function guardWaitingPeriod(PlatformAdmin $approver): void
    {
        $hours = (int) config('backoffice.dual_authorization_new_approver_wait_hours');

        if ($hours <= 0 || $approver->created_at === null || $approver->created_at->lte(now()->subHours($hours))) {
            return;
        }

        $createdByAdmin = AdminActionLog::query()
            ->where('action', AdminActionLogAction::AdminCreado->value)
            ->where('subject_public_id', $approver->public_id)
            ->whereNotNull('actor_platform_admin_id')
            ->exists();

        if ($createdByAdmin) {
            throw ApiException::conflict('bo.dual_auth.approver_too_new');
        }
    }

    /**
     * @return array<int, list<int>> id de cuenta => ids de quienes la crearon o restablecieron
     */
    private function controllers(): array
    {
        $rows = AdminActionLog::query()
            ->join('platform_admins', 'platform_admins.public_id', '=', 'admin_action_logs.subject_public_id')
            ->whereIn('admin_action_logs.action', [
                AdminActionLogAction::AdminCreado->value,
                AdminActionLogAction::AdminMfaRestablecido->value,
            ])
            ->whereNotNull('admin_action_logs.actor_platform_admin_id')
            ->toBase()
            ->get(['platform_admins.id as subject_id', 'admin_action_logs.actor_platform_admin_id as actor_id']);

        $controllers = [];

        foreach ($rows as $row) {
            $controllers[(int) $row->subject_id][] = (int) $row->actor_id;
        }

        return $controllers;
    }

    /**
     * @param  array<int, list<int>>  $controllers
     */
    private function controls(array $controllers, int $actorId, int $subjectId): bool
    {
        $pending = [$subjectId];
        $seen = [];

        while ($pending !== []) {
            $current = array_pop($pending);

            foreach ($controllers[$current] ?? [] as $controller) {
                if ($controller === $actorId) {
                    return true;
                }

                if (! isset($seen[$controller])) {
                    $seen[$controller] = true;
                    $pending[] = $controller;
                }
            }
        }

        return false;
    }
}

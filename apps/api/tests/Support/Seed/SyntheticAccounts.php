<?php

namespace Tests\Support\Seed;

use App\Models\User;
use App\Models\UserStatus;
use App\Modules\Auth\Domain\Models\UserMfaExemption;
use RuntimeException;

/**
 * REQ-SEED `RN-SEED-33`: activa una cuenta sintética con la contraseña de la invocación y, solo en `local`/`testing`, le
 * da una exención temporal de MFA si alguno de sus roles lo exige (`OPEN-SEED-09`).
 */
final class SyntheticAccounts
{
    private const EXEMPTION_DAYS = 30;

    public static function activate(User $user, ?string $passwordHash, User $grantedBy): void
    {
        if ($passwordHash === null) {
            throw new RuntimeException('Seed accounts need a password hash.');
        }

        $user->forceFill(['password' => $passwordHash, 'status' => UserStatus::Activo, 'email_verified_at' => now()])->save();

        // `RN-SEED-33`: en cualquier otro entorno permitido, ninguna exención.
        if (! app()->environment('local', 'testing') || ! $user->roles()->where('mfa_required', true)->exists()) {
            return;
        }

        UserMfaExemption::query()->create([
            'user_id' => $user->id,
            'reason' => __('seed.mfa_reason', [], 'es'),
            'expires_at' => now()->addDays(self::EXEMPTION_DAYS),
            'granted_by' => $grantedBy->id,
        ]);
    }
}

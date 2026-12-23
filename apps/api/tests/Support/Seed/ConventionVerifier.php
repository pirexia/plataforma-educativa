<?php

namespace Tests\Support\Seed;

use Illuminate\Support\Facades\DB;

/**
 * REQ-SEED `RN-SEED-19`, `funcional.md §4.3`: la convención sintética sobre TODO lo que hay en un centro generado (porta
 * `seed/verificar.py`). Lee dentro del contexto del centro, también las filas borradas lógicamente. Devuelve códigos y
 * recuentos, nunca valores.
 */
final class ConventionVerifier
{
    private const EMAIL_DOMAINS = '/@example\.(com|org)$/';

    /**
     * @return list<string>
     */
    public function violations(int $tenantId, DemoProfile $profile): array
    {
        $tenant = DB::connection('pgsql_platform')->table('tenants')->where('id', $tenantId)->first(['slug', 'name', 'is_synthetic']);
        $counts = [];

        if ($tenant === null || $tenant->slug !== $profile->value || $tenant->name !== $profile->centerName() || $tenant->is_synthetic !== true) {
            $counts['tenant.not_in_list'] = 1;
        }

        $fail = function (string $code) use (&$counts): void {
            $counts[$code] = ($counts[$code] ?? 0) + 1;
        };

        foreach (DB::table('people')->where('tenant_id', $tenantId)->orderBy('id')->get() as $person) {
            if (! in_array($person->given_name, SeedCatalog::GIVEN_NAMES, true)
                || array_diff(array_filter([$person->family_name_1, $person->family_name_2]), SeedCatalog::FAMILY_NAMES) !== []) {
                $fail('people.name_outside_catalog');
            }

            if ($person->contact_email !== null && preg_match(self::EMAIL_DOMAINS, $person->contact_email) !== 1) {
                $fail('people.email_domain');
            }

            // Sin rango de teléfonos ficticios verificado con fuente primaria, el generador no escribe ninguno.
            if ($person->contact_phone !== null) {
                $fail('people.phone');
            }

            if (in_array($person->document_type, ['dni', 'nie'], true) && SyntheticDocuments::hasValidCheckLetter($person->document_number)) {
                $fail('people.document_valid_check_digit');
            }

            if ($person->document_type === 'pasaporte' && ! str_starts_with($person->document_number, SyntheticDocuments::PASSPORT_PREFIX)) {
                $fail('people.passport_without_prefix');
            }
        }

        foreach (DB::table('users')->where('tenant_id', $tenantId)->pluck('email') as $email) {
            if (preg_match(self::EMAIL_DOMAINS, $email) !== 1) {
                $fail('users.email_domain');
            }
        }

        // `CA-SEED-044`: ninguna cuenta sintética recibe un permiso de categoría especial.
        $special = DB::table('role_user')
            ->join('permission_role', 'permission_role.role_id', '=', 'role_user.role_id')
            ->join('permissions', 'permissions.code', '=', 'permission_role.permission_code')
            ->where('role_user.tenant_id', $tenantId)->where('permission_role.effect', 'allow')
            ->where('permissions.is_special_category', true)->count();

        if ($special > 0) {
            $counts['roles.special_category'] = $special;
        }

        return array_map(fn (string $code, int $count): string => "{$code}({$count})", array_keys($counts), $counts);
    }
}

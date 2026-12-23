<?php

namespace Tests\Support\Seed\Blocks;

use App\Models\Person;
use App\Models\Role;
use App\Models\User;
use App\Models\UserStatus;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Random\Randomizer;
use Tests\Support\Seed\SeedCatalog;
use Tests\Support\Seed\SyntheticAccounts;
use Tests\Support\Seed\SyntheticDocuments;

/**
 * REQ-SEED bloque `personal` (`REQ-SEED-003`, `RN-SEED-34`, `OPEN-SEED-06`): personal con cuenta y rol predefinido
 * (`permisos.md §3`), activo. Escribe por los modelos (auditados) y no por `CreateUser`: el grupo de `dni`/`nie` con letra
 * incorrecta no pasaría su validación y aquel exige un actor con permisos. Fija todos los campos (`RN-SEED-45`).
 */
final class PersonalBlock implements SeedBlock
{
    private const LOCALES = ['es-ES', 'en', 'de', 'fr'];

    /** Grupo fijo por centro con documento de letra incorrecta (`OPEN-SEED-03`): las dos cuentas de conserjería. */
    private const INVALID_DOCUMENT_GROUP = 2;

    public function code(): string
    {
        return 'personal';
    }

    public function moduleCode(): ?string
    {
        return null;
    }

    public function previousBlocks(): array
    {
        return ['centros'];
    }

    public function runsInline(): bool
    {
        return false;
    }

    public function writesPlatformRows(): bool
    {
        return false;
    }

    public function batches(BlockContext $context): int
    {
        return 1;
    }

    /**
     * Cuentas por rol: el claustro crece con el alumnado previsto.
     *
     * @return array<string, int>
     */
    public static function staff(int $students): array
    {
        return ['direccion' => 2, 'secretaria' => 2, 'conserjeria_pas' => 2, 'docente' => max(10, intdiv($students, 20))];
    }

    public static function email(string $role, int $number, string $profile): string
    {
        return Str::before($role, '_').$number.".{$profile}@example.com";
    }

    public function generate(BlockContext $context, int $batch, Randomizer $random): array
    {
        $admin = User::query()->where('email', $context->profile()->adminEmail())->firstOrFail();
        $sequence = 0;

        foreach (self::staff($context->studentCount) as $role => $count) {
            $roleId = Role::query()->where('code', $role)->firstOrFail()->id;

            for ($number = 1; $number <= $count; $number++, $sequence++) {
                $email = self::email($role, $number, $context->profileKey);
                [$givenName, $familyName] = SeedCatalog::personName($random);
                $document = match (true) {
                    $role === 'conserjeria_pas' && $number === 1 => ['dni', SyntheticDocuments::invalidDni($random)],
                    $role === 'conserjeria_pas' && $number === 2 => ['nie', SyntheticDocuments::invalidNie($random)],
                    default => ['pasaporte', SyntheticDocuments::passport('P', $sequence + 1)],
                };

                $person = Person::query()->create([
                    'given_name' => $givenName,
                    'family_name_1' => $familyName,
                    'family_name_2' => SeedCatalog::familyName($random),
                    // Entre 25 y 62 años al empezar el curso de referencia.
                    'birth_date' => sprintf('%04d-%02d-%02d', (int) $context->referenceYear - $random->getInt(25, 62), $random->getInt(1, 12), $random->getInt(1, 28)),
                    'document_type' => $document[0],
                    'document_number' => $document[1],
                    'contact_email' => Str::replaceEnd('.com', '.org', $email),
                    // `CA-SEED-018`: los cuatro idiomas están siempre; el resto, con peso.
                    'locale' => self::LOCALES[$sequence] ?? SeedCatalog::locale($random),
                ]);

                $user = User::query()->create([
                    'person_id' => $person->id, 'email' => $email, 'password' => $context->passwordHash, 'status' => UserStatus::Pendiente,
                ]);
                $user->roles()->attach($roleId);
                SyntheticAccounts::activate($user, $context->passwordHash, $admin);
            }
        }

        return ['people' => $sequence, 'users' => $sequence];
    }

    public function afterBatch(BlockContext $context): void {}

    public function export(BlockContext $context): array
    {
        return ['staff' => $this->staffRows($context)
            ->orderBy('users.email')
            ->get(['users.email', 'users.status', 'roles.code', 'people.given_name', 'people.family_name_1', 'people.family_name_2',
                'people.birth_date', 'people.document_type', 'people.document_number', 'people.contact_email', 'people.locale'])
            ->map(fn (object $row): array => (array) $row)->all()];
    }

    public function verify(BlockContext $context): array
    {
        $rows = $this->staffRows($context)->get(['roles.code', 'people.locale', 'people.document_type', 'users.status']);
        $found = [];

        if (array_diff(array_keys(self::staff($context->studentCount)), $rows->pluck('code')->all()) !== []) {
            $found[] = 'personal.role_missing';
        }

        if (array_diff(self::LOCALES, $rows->pluck('locale')->all()) !== []) {
            $found[] = 'personal.locale_missing';
        }

        if ($rows->whereIn('document_type', ['dni', 'nie'])->count() !== self::INVALID_DOCUMENT_GROUP) {
            $found[] = 'personal.invalid_document_group';
        }

        if ($rows->where('status', '!=', 'activo')->isNotEmpty()) {
            $found[] = 'personal.account_not_active';
        }

        return $found;
    }

    private function staffRows(BlockContext $context): Builder
    {
        return DB::table('users')
            ->join('people', 'people.id', '=', 'users.person_id')
            ->join('role_user', 'role_user.user_id', '=', 'users.id')
            ->join('roles', 'roles.id', '=', 'role_user.role_id')
            ->where('users.tenant_id', $context->tenantId)
            ->whereIn('roles.code', array_keys(self::staff($context->studentCount)));
    }
}

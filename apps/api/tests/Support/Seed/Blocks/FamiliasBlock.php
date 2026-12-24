<?php

namespace Tests\Support\Seed\Blocks;

use App\Models\Person;
use App\Models\Role;
use App\Models\User;
use App\Models\UserStatus;
use App\Modules\Core\Domain\PersonRegistration;
use App\Modules\FamUnit\Application\FamilyUnitService;
use App\Modules\FamUnit\Application\FamilyUnitStudentService;
use App\Modules\FamUnit\Application\GuardianLinkService;
use App\Modules\FamUnit\Application\GuardianService;
use App\Modules\FamUnit\Application\ImageConsentService;
use App\Modules\FamUnit\Application\PickupAuthorizationService;
use App\Modules\FamUnit\Application\PickupPersonService;
use App\Modules\FamUnit\Application\TermsVersionService;
use App\Support\Authorization\PermissionResolver;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Random\Randomizer;
use Tests\Support\Seed\FamilyPlan;
use Tests\Support\Seed\FamilyTexts;
use Tests\Support\Seed\SeedCatalog;
use Tests\Support\Seed\StudentPlan;
use Tests\Support\Seed\SyntheticAccounts;
use Tests\Support\Seed\SyntheticDocuments;

/**
 * REQ-SEED bloque `familias` (`funcional.md §6.3`, `RN-SEED-20`, `-29`): textos de demostración, unidades familiares,
 * tutores, vínculos, restricción judicial, decisiones de imagen y autorizados de recogida, por los servicios de
 * `fam_unit` con el administrador del centro como actor (`RN-SEED-14`). Persona y cuenta de cada tutor se escriben por
 * los modelos, como en `personal`: solo parte queda activa con rol `tutor_legal`; el resto, pendiente y con una contraseña que nadie conoce.
 * Sin fotografías, teléfonos, salida autónoma, eventos ni correos.
 */
final class FamiliasBlock implements SeedBlock
{
    private const UNITS_PER_BATCH = 50;

    public function __construct(
        private readonly FamilyUnitService $units,
        private readonly FamilyUnitStudentService $members,
        private readonly GuardianService $guardians,
        private readonly GuardianLinkService $links,
        private readonly TermsVersionService $terms,
        private readonly ImageConsentService $consents,
        private readonly PickupPersonService $pickupPersons,
        private readonly PickupAuthorizationService $pickups,
        private readonly PermissionResolver $permissions,
    ) {}

    public function code(): string
    {
        return 'familias';
    }

    public function moduleCode(): string
    {
        return 'fam_unit';
    }

    public function previousBlocks(): array
    {
        return ['alumnado'];
    }

    public function runsInline(): bool
    {
        return false;
    }

    public function prepare(BlockContext $context): void {}

    public function batches(BlockContext $context): int
    {
        return (int) ceil(count($this->plan($context)) / self::UNITS_PER_BATCH);
    }

    public function generate(BlockContext $context, int $batch, Randomizer $random): array
    {
        $admin = User::query()->where('email', $context->profile()->adminEmail())->firstOrFail();
        $start = (int) $context->referenceYear;
        $versions = $this->publishTexts();
        $roleId = Role::query()->where('code', 'tutor_legal')->firstOrFail()->id;
        $decision = $this->permissions->decide($admin, 'consentimiento_imagen.actualizar');
        $plan = array_slice($this->plan($context), $batch * self::UNITS_PER_BATCH, self::UNITS_PER_BATCH, true);
        $students = $this->studentsOf($context, $plan);
        // Las cuentas sin activar llevan una contraseña aleatoria que nadie conoce (un solo hash por lote, por coste).
        $unusable = Hash::make(Str::random(48));
        $counts = ['family_units' => 0, 'guardians' => 0, 'guardian_accounts' => 0, 'links' => 0, 'revoked_links' => 0, 'consent_decisions' => 0, 'pickup_authorizations' => 0];

        foreach ($plan as $index => $planned) {
            $unit = $this->units->create(sprintf('DEMO-UF-%05d', $index + 1));
            $counts['family_units']++;

            foreach ($planned['students'] as $student) {
                $this->members->add($unit->public_id, $students[$student]->id);
            }

            $guardians = [];

            foreach ($planned['guardians'] as $position => $tutor) {
                $email = PersonalBlock::email('tutor_legal', $tutor['number'], $context->profileKey);
                $first = $students[$planned['students'][0]];
                [$givenName] = SeedCatalog::personName($random);
                $person = Person::query()->create([
                    'given_name' => $givenName,
                    'family_name_1' => $tutor['relationship'] === 'madre' ? $first->family_name_2 : $first->family_name_1,
                    'family_name_2' => SeedCatalog::familyName($random),
                    // Entre 26 y 55 años al empezar el curso.
                    'birth_date' => sprintf('%04d-%02d-%02d', $start - $random->getInt(26, 55), $random->getInt(1, 12), $random->getInt(1, 28)),
                    'document_type' => 'pasaporte',
                    'document_number' => SyntheticDocuments::passport('T', $tutor['number']),
                    'contact_email' => Str::replaceEnd('.com', '.org', $email),
                    'locale' => SeedCatalog::locale($random),
                ]);
                $user = User::query()->create(['person_id' => $person->id, 'email' => $email, 'password' => $unusable, 'status' => UserStatus::Pendiente]);

                if ($tutor['active']) {
                    $user->roles()->attach($roleId);
                    SyntheticAccounts::activate($user, $context->passwordHash, $admin);
                    $counts['guardian_accounts']++;
                }

                $guardians[$position] = $this->guardians->create($user->public_id, $unit->public_id)->public_id;
                $counts['guardians']++;
            }

            // El principal y contacto de emergencia es el primer tutor, que nunca es el revocado.
            $this->units->update($unit->public_id, ['principal_guardian' => $guardians[0]]);
            $revokedLinks = [];

            foreach ($planned['students'] as $student) {
                foreach ($planned['guardians'] as $position => $tutor) {
                    $link = $this->links->create([
                        'guardian' => $guardians[$position],
                        'student_person' => $students[$student]->public_id,
                        'relationship' => $tutor['relationship'],
                        'is_legal_guardian' => true,
                        'access_level' => 'lectura_escritura',
                        'restricted_categories' => [],
                        'is_emergency_contact' => $position === 0,
                    ], $admin);
                    $counts['links']++;

                    if ($position === $planned['revoked']) {
                        $revokedLinks[] = $link->public_id;
                    }
                }

                foreach ($planned['consents'][$student] as $level => $state) {
                    // `autorizo` exige a todos los que deciden; para `no_autorizo` basta uno. El revocado no decide.
                    $deciding = match ($state) {
                        'autorizo' => array_keys($planned['guardians']),
                        'no_autorizo' => [0],
                        default => [],
                    };

                    foreach (array_diff($deciding, [$planned['revoked']]) as $position) {
                        $this->consents->record([
                            'student_person' => $students[$student]->public_id,
                            'level' => $level,
                            'decision' => $state,
                            'on_behalf_of' => $guardians[$position],
                            'channel' => null,
                            'consent_text_version' => $versions[ImageConsentService::kindOf($level)],
                        ], $admin, $decision, ['ip' => null, 'user_agent' => null]);
                        $counts['consent_decisions']++;
                    }
                }
            }

            foreach ($revokedLinks as $link) {
                $this->links->revoke($link, 'resolucion_judicial', $admin);
                $counts['revoked_links']++;
            }

            if ($planned['pickup']) {
                [$givenName, $familyName] = SeedCatalog::personName($random);
                $person = $this->pickupPersons->register(new PersonRegistration(
                    $givenName, $familyName, SeedCatalog::familyName($random), 'pasaporte', SyntheticDocuments::passport('R', $index + 1),
                ));
                $this->pickups->create([
                    'student_person' => $students[$planned['students'][0]]->public_id,
                    'person' => $person->person->publicId,
                    'relationship' => $random->getInt(0, 1) === 0 ? 'abuelo' : 'otro',
                    'kind' => 'permanente',
                    'valid_from' => "{$start}-09-01",
                    'valid_until' => ($start + 1).'-08-31',
                    'reason' => null,
                    'authorized_by' => $guardians[0],
                    'terms_version' => $versions['autorizacion_recogida'],
                    'channel' => 'presencial',
                    'authorized_at' => null,
                ], $admin, ['ip' => null, 'user_agent' => null]);
                $counts['pickup_authorizations']++;
            }
        }

        return $counts;
    }

    public function afterBatch(BlockContext $context): void {}

    public function export(BlockContext $context): array
    {
        $rows = fn (Builder $query): array => $query->get()->map(fn (object $row): array => (array) $row)->all();

        return [
            'terms' => $rows($this->of($context, 'terms_versions')->orderBy('kind')
                ->select(['kind', 'version_number', 'status', 'title_translations', 'body_translations'])),
            'links' => $rows($this->linkRows($context)->orderBy('u.email')->orderBy('sp.document_number')
                ->select(['f.code', 'u.email', 'u.status as account', 'p.given_name', 'p.family_name_1', 'p.family_name_2', 'p.birth_date',
                    'p.document_number', 'p.locale', 'sp.document_number as student', 'l.relationship', 'l.is_legal_guardian',
                    'l.is_emergency_contact', 'l.status', 'l.revocation_reason'])
                ->selectRaw('coalesce(f.principal_guardian_id = g.id, false) as principal')),
            'consents' => $rows($this->of($context, 'image_consent_decisions', softDeletes: false)
                ->join('people as sp', 'sp.id', '=', 'image_consent_decisions.student_person_id')
                ->join('guardians as g', 'g.id', '=', 'image_consent_decisions.guardian_id')
                ->join('people as p', 'p.id', '=', 'g.person_id')
                ->orderBy('sp.document_number')->orderBy('level')->orderBy('p.document_number')
                ->select(['sp.document_number as student', 'p.document_number as guardian', 'level', 'decision', 'channel'])),
            'pickups' => $rows($this->of($context, 'pickup_authorizations', softDeletes: false)
                ->join('people as sp', 'sp.id', '=', 'pickup_authorizations.student_person_id')
                ->join('people as p', 'p.id', '=', 'pickup_authorizations.person_id')
                ->orderBy('sp.document_number')->orderBy('p.document_number')
                ->select(['sp.document_number as student', 'p.document_number as person', 'p.given_name', 'p.family_name_1', 'p.family_name_2',
                    'relationship', 'kind', 'valid_from', 'valid_until', 'channel'])),
        ];
    }

    public function verify(BlockContext $context): array
    {
        $plan = $this->plan($context);
        $found = [];
        $members = $this->of($context, 'family_unit_students')->pluck('family_unit_id', 'student_person_id');

        if ($members->count() !== $context->studentCount) {
            $found[] = 'familias.student_without_unit';
        }

        $links = $this->linkRows($context)->get(['l.student_person_id', 'l.status', 'l.revocation_reason', 'g.id as guardian_id', 'g.family_unit_id', 'u.status as account']);
        $sizes = $links->groupBy('family_unit_id')->map(fn ($unit): int => $unit->pluck('guardian_id')->unique()->count());

        // Biparentales y compartidas tienen dos tutores; monoparentales, uno.
        $expected = array_count_values(array_map(fn (array $u): int => count($u['guardians']), $plan));

        if ($sizes->count() !== count($plan) || $sizes->countBy()->all() != $expected) {
            $found[] = 'familias.unit_shapes';
        }

        if ($members->countBy()->filter(fn (int $n): bool => $n > 1)->isEmpty()) {
            $found[] = 'familias.no_siblings';
        }

        $revoked = $links->where('status', 'revocado')->where('revocation_reason', 'resolucion_judicial');

        if ($revoked->isEmpty() || $revoked->where('account', 'activo')->isEmpty()) {
            $found[] = 'familias.no_judicial_restriction';
        }

        $published = $this->of($context, 'terms_versions')->where('status', 'publicada')->pluck('title_translations', 'kind');

        foreach (FamilyTexts::kinds() as $kind) {
            $titles = json_decode($published[$kind] ?? '{}', true);

            foreach (FamilyTexts::MARKERS as $locale => $marker) {
                if (! str_starts_with($titles[$locale] ?? '', $marker)) {
                    $found[] = 'familias.demo_text_missing';

                    break 2;
                }
            }
        }

        // `CA-SEED-017`: los tres estados en los dos niveles, con el mismo cálculo que sirve la API.
        $states = array_unique(array_map(fn (array $s): string => "{$s['level']}.{$s['state']}", $this->consents->statesOf($members->keys()->map(fn ($id): int => (int) $id)->all(), false)));

        if (count($states) !== 6) {
            $found[] = 'familias.consent_states';
        }

        if ($this->of($context, 'pickup_authorizations', softDeletes: false)->count() !== count(array_filter($plan, fn (array $u): bool => $u['pickup']))) {
            $found[] = 'familias.pickups';
        }

        return $found;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function plan(BlockContext $context): array
    {
        return FamilyPlan::units($context->profile(), $context->studentCount, $context->seed);
    }

    /**
     * Publica los textos de demostración que falten (borrador y después publicada).
     *
     * @return array<string, string> tipo => `public_id` de la versión publicada
     */
    private function publishTexts(): array
    {
        $versions = [];

        foreach (FamilyTexts::kinds() as $kind) {
            $version = $this->terms->published($kind);

            if ($version === null) {
                $text = FamilyTexts::for($kind);
                $version = $this->terms->publish($this->terms->create($kind, $text['title'], $text['body'])->public_id, false);
            }

            $versions[$kind] = $version->public_id;
        }

        return $versions;
    }

    /**
     * La persona de cada alumno de esas unidades, por su posición en `StudentPlan` (el documento la codifica).
     *
     * @param  array<int, array<string, mixed>>  $plan
     * @return array<int, object>
     */
    private function studentsOf(BlockContext $context, array $plan): array
    {
        $documents = [];

        foreach (array_merge(...array_values(array_column($plan, 'students'))) as $index) {
            $documents[SyntheticDocuments::passport('S', $index + 1)] = $index;
        }

        $students = [];

        foreach (DB::table('people')->where('tenant_id', $context->tenantId)->whereIn('document_number', array_keys($documents))
            ->get(['id', 'public_id', 'document_number', 'family_name_1', 'family_name_2']) as $person) {
            $students[$documents[$person->document_number]] = $person;
        }

        return $students;
    }

    private function linkRows(BlockContext $context): Builder
    {
        return DB::table('guardian_student_links as l')
            ->join('guardians as g', 'g.id', '=', 'l.guardian_id')
            ->join('family_units as f', 'f.id', '=', 'g.family_unit_id')
            ->join('people as p', 'p.id', '=', 'g.person_id')
            ->join('users as u', 'u.person_id', '=', 'p.id')
            ->join('people as sp', 'sp.id', '=', 'l.student_person_id')
            ->where('l.tenant_id', $context->tenantId)
            ->whereNull('l.deleted_at');
    }

    private function of(BlockContext $context, string $table, bool $softDeletes = true): Builder
    {
        $query = DB::table($table)->where("{$table}.tenant_id", $context->tenantId);

        return $softDeletes ? $query->whereNull("{$table}.deleted_at") : $query;
    }
}

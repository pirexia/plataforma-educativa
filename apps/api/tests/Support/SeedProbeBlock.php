<?php

namespace Tests\Support;

use App\Models\Person;
use Illuminate\Support\Facades\DB;
use Random\Randomizer;
use RuntimeException;
use Tests\Support\Seed\Blocks\BlockContext;
use Tests\Support\Seed\Blocks\SeedBlock;
use Tests\Support\Seed\SeedCatalog;

/**
 * Bloque de prueba del generador (REQ-SEED §6.2): escribe personas sintéticas en varios lotes, puede fallar a mitad de
 * un lote (`CA-SEED-036`) o intentar escribir en otro centro (`CA-SEED-032`).
 */
final class SeedProbeBlock implements SeedBlock
{
    /** @var list<array{connection: ?string, user: string}> */
    public array $writes = [];

    public ?int $failOnBatch = null;

    public ?int $foreignTenantId = null;

    public string $failMessage = 'probe failure';

    /** @var list<?string> hash de contraseña con el que llegó cada lote */
    public array $hashes = [];

    /** @var list<string> */
    public array $violations = [];

    public function __construct(private readonly ?string $module = null, private readonly string $code = 'sonda') {}

    public function code(): string
    {
        return $this->code;
    }

    public function moduleCode(): ?string
    {
        return $this->module;
    }

    public function previousBlocks(): array
    {
        return ['centros'];
    }

    public function runsInline(): bool
    {
        return false;
    }

    public function prepare(BlockContext $context): void {}

    public function batches(BlockContext $context): int
    {
        return 3;
    }

    public function generate(BlockContext $context, int $batch, Randomizer $random): array
    {
        $this->hashes[] = $context->passwordHash;

        for ($i = 0; $i < 2; $i++) {
            [$given, $family] = SeedCatalog::personName($random);
            $person = Person::query()->create([
                'given_name' => $given, 'family_name_1' => $family, 'contact_email' => "{$this->code}-{$batch}-{$i}@example.com",
            ]);
            $this->writes[] = [
                'connection' => $person->getConnectionName(),
                'user' => DB::connection($person->getConnectionName())->selectOne('select current_user as u')->u,
            ];
        }

        if ($this->foreignTenantId !== null) {
            DB::table('people')->insert([
                'tenant_id' => $this->foreignTenantId, 'public_id' => str_repeat('0', 26), 'given_name' => 'Ana', 'family_name_1' => 'Arias',
            ]);
        }

        if ($this->failOnBatch === $batch) {
            $this->failOnBatch = null;

            throw new RuntimeException($this->failMessage);
        }

        return ['people' => 2];
    }

    public function afterBatch(BlockContext $context): void {}

    public function verify(BlockContext $context): array
    {
        return $this->violations;
    }

    public function export(BlockContext $context): array
    {
        return ['people' => DB::table('people')->where('tenant_id', $context->tenantId)->where('contact_email', 'like', "{$this->code}-%")
            ->orderBy('contact_email')->get(['contact_email', 'given_name', 'family_name_1'])
            ->map(fn (object $row): array => (array) $row)->all()];
    }
}

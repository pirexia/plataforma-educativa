<?php

namespace Tests\Support\Seed\Console;

use Illuminate\Console\Command;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Tests\Support\Seed\SeedGuardViolation;
use Tests\Support\Seed\SeedRejected;
use Tests\Support\Seed\SeedRunFailed;
use Tests\Support\Seed\SeedRunService;
use Tests\Support\Seed\SeedRunStore;

/**
 * REQ-SEED `api.md §2`. Ninguna opción afecta a las guardas (`RN-SEED-02`). Salida: 0 creada/encolada o completada;
 * 1 fallo durante la ejecución; 2 rechazo previo sin escrituras.
 */
final class DemoSeedCommand extends Command
{
    protected $name = 'demo:seed';

    public function __construct()
    {
        parent::__construct();

        $this->setDescription(__('seed.command.seed'));
    }

    /**
     * @return list<array{0: string, 1: null, 2: int, 3: string}>
     */
    protected function getOptions(): array
    {
        $options = [];

        foreach (['profiles', 'seed', 'volume', 'academic-year', 'blocks', 'run', 'resume', 'abandon', 'sync'] as $name) {
            $options[] = [
                $name, null, $name === 'sync' ? InputOption::VALUE_NONE : InputOption::VALUE_REQUIRED,
                __('seed.option.'.str_replace('-', '_', $name)),
            ];
        }

        return $options;
    }

    public function handle(SeedRunService $service, SeedRunStore $store): int
    {
        $sync = (bool) $this->option('sync');

        try {
            $others = $this->given(['profiles', 'seed', 'volume', 'academic-year']);
            $modes = $this->given(['run', 'resume', 'abandon']);

            if (count($modes) > 1 || ($modes !== [] && $others !== []) || ($this->option('blocks') !== null && array_intersect($modes, ['resume', 'abandon']) !== [])) {
                throw new SeedRejected(__('seed.error.incompatible_options'));
            }

            if (($abandon = $this->option('abandon')) !== null) {
                $service->abandon($abandon);
                $this->line(__('seed.output.abandoned', ['run' => $abandon]));

                return self::SUCCESS;
            }

            $publicId = match (true) {
                $this->option('resume') !== null => $service->resume($this->option('resume'), $sync),
                $this->option('run') !== null => $service->extend($this->option('run'), $this->csv('blocks'), $sync),
                default => $service->create($this->csv('profiles'), $this->option('seed'), $this->option('volume'), $this->option('academic-year'), $this->csv('blocks'), $sync),
            };
        } catch (SeedGuardViolation|SeedRejected $exception) {
            $this->error($exception->getMessage());

            return self::INVALID;
        } catch (SeedRunFailed $exception) {
            $this->error(__('seed.output.failed', ['error' => $exception->getMessage()]));
            // Puede haber cuentas ya creadas con esta contraseña.
            $this->showPassword($service);

            return self::FAILURE;
        }

        $run = $store->find($publicId);
        $this->line(__('seed.output.run', ['run' => $publicId]));
        $this->line(__('seed.output.seed', ['seed' => (string) $run->seed, 'year' => $run->reference_academic_year, 'volume' => $run->volume]));

        foreach ($store->table('seed_run_tenants')->where('seed_run_id', $run->id)->orderBy('id')->get() as $tenant) {
            $this->line(__('seed.output.tenant', ['slug' => $tenant->tenant_slug, 'students' => (string) $tenant->student_count]));
        }

        $this->showPassword($service);

        if ($run->status === 'fallida') {
            $this->error(__('seed.output.failed', ['error' => (string) $run->error_summary]));

            return self::FAILURE;
        }

        $this->line(__($run->status === 'completada' ? 'seed.output.completed' : 'seed.output.queued'));

        return self::SUCCESS;
    }

    /** `RN-SEED-30`/`-32`: solo se imprime la contraseña que generó el propio comando, nunca la de la variable. */
    private function showPassword(SeedRunService $service): void
    {
        $password = $service->password();

        if ($password?->generated === true) {
            $this->line(__('seed.output.password', ['password' => $password->plain]), verbosity: OutputInterface::VERBOSITY_QUIET);
        }
    }

    /**
     * @param  list<string>  $names
     * @return list<string>
     */
    private function given(array $names): array
    {
        return array_values(array_filter($names, fn (string $name): bool => $this->option($name) !== null));
    }

    /**
     * @return list<string>
     */
    private function csv(string $option): array
    {
        return array_values(array_filter(array_map(trim(...), explode(',', (string) $this->option($option))), fn (string $v): bool => $v !== ''));
    }
}

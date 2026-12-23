<?php

namespace Tests\Support\Seed;

use App\Modules\Core\Domain\ModuleCatalog;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;
use Tests\Support\Seed\Blocks\BlockRegistry;
use Tests\Support\Seed\Blocks\CentrosBlock;
use Tests\Support\Seed\Console\DemoSeedCommand;
use Tests\Support\Seed\Console\DemoStatusCommand;

/**
 * REQ-SEED `RN-SEED-04`, `CA-SEED-007`: registro del generador. Vive en `tests/Support`, fuera de la imagen de
 * producción; `bootstrap/providers.php` solo lo carga si la clase existe, y aun así no registra los comandos en
 * `production` (`staging` se ejecuta con `APP_ENV=production`). Las guardas en ejecución son independientes de esto.
 */
final class SeedServiceProvider extends ServiceProvider
{
    public static function shouldRegister(Application $app): bool
    {
        return $app->runningInConsole() && ! $app->environment('production');
    }

    public function register(): void
    {
        // Punto de extensión: `curso` y `personal` (T3) y los bloques posteriores se añaden aquí.
        $this->app->singleton(BlockRegistry::class, fn (Application $app): BlockRegistry => new BlockRegistry(
            $app->make(ModuleCatalog::class),
            [$app->make(CentrosBlock::class)],
        ));
    }

    public function boot(): void
    {
        if (self::shouldRegister($this->app)) {
            $this->commands([DemoSeedCommand::class, DemoStatusCommand::class]);
        }
    }
}

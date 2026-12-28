<?php

namespace Tests\Support\Seed;

use App\Modules\Core\Domain\ModuleCatalog;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;
use Tests\Support\Seed\Blocks\AdaptacionInfantilBlock;
use Tests\Support\Seed\Blocks\AgendaInfantilBlock;
use Tests\Support\Seed\Blocks\AlumnadoBlock;
use Tests\Support\Seed\Blocks\AsistenciaBlock;
use Tests\Support\Seed\Blocks\BlockRegistry;
use Tests\Support\Seed\Blocks\CalifBlock;
use Tests\Support\Seed\Blocks\CentrosBlock;
use Tests\Support\Seed\Blocks\CursoBlock;
use Tests\Support\Seed\Blocks\EstructuraBlock;
use Tests\Support\Seed\Blocks\FamiliasBlock;
use Tests\Support\Seed\Blocks\InfBlock;
use Tests\Support\Seed\Blocks\InformesInfantilBlock;
use Tests\Support\Seed\Blocks\PersonalBlock;
use Tests\Support\Seed\Blocks\PuertaBlock;
use Tests\Support\Seed\Console\DemoMeasureCommand;
use Tests\Support\Seed\Console\DemoPurgeCommand;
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
        // Punto de extensión: los bloques posteriores se añaden aquí.
        $this->app->singleton(BlockRegistry::class, fn (Application $app): BlockRegistry => new BlockRegistry(
            $app->make(ModuleCatalog::class),
            [
                $app->make(CentrosBlock::class), $app->make(CursoBlock::class), $app->make(PersonalBlock::class),
                $app->make(EstructuraBlock::class), $app->make(InfBlock::class), $app->make(AlumnadoBlock::class),
                $app->make(FamiliasBlock::class), $app->make(AsistenciaBlock::class),
                $app->make(CalifBlock::class), $app->make(PuertaBlock::class),
                $app->make(AgendaInfantilBlock::class), $app->make(AdaptacionInfantilBlock::class),
                $app->make(InformesInfantilBlock::class),
            ],
        ));
    }

    public function boot(): void
    {
        if (self::shouldRegister($this->app)) {
            $this->commands([DemoSeedCommand::class, DemoStatusCommand::class, DemoMeasureCommand::class, DemoPurgeCommand::class]);
        }
    }
}

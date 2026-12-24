<?php

namespace App\Modules\Alum\Infrastructure\Console;

use App\Modules\Alum\Infrastructure\Jobs\PurgeOrphanStudentPhotos;
use App\Support\Tenancy\RunsPerTenant;
use App\Support\Tenancy\Tenant;
use Illuminate\Console\Command;

/** #606: despacha el barrido de fotografías de alumno huérfanas de cada centro activo. Diario (`routes/console.php`). */
class PurgeOrphanStudentPhotosCommand extends Command
{
    use RunsPerTenant;

    protected $signature = 'alum:purge-orphan-photos';

    protected $description = 'Despacha el barrido de fotografías de alumno huérfanas (REQ-ALUM-001) para cada centro activo';

    public function handle(): int
    {
        $this->eachTenant(function (Tenant $tenant): void {
            PurgeOrphanStudentPhotos::dispatch($tenant->id);
        });

        return self::SUCCESS;
    }
}

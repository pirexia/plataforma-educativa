<?php

namespace Tests\Support\Notifications;

use App\Modules\Core\Domain\NotificationTypeCatalog;
use Illuminate\Support\ServiceProvider;

/**
 * Emisor de prueba de `REQ-COM` `funcional.md §12.7`: añade los tipos del módulo
 * ficticio `prueba` y sus textos. Solo lo registra `CoreServiceProvider` en
 * `local` y `testing`; no declara módulo ni permisos.
 */
final class TestNotificationsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->extend(NotificationTypeCatalog::class, static fn (NotificationTypeCatalog $catalog): NotificationTypeCatalog => new TestNotificationTypeCatalog($catalog));
    }

    public function boot(): void
    {
        $this->app->make('translation.loader')->addPath(__DIR__.'/lang');
    }
}

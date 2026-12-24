<?php

/**
 * Emisor de prueba para los E2E contra la API real (`REQ-COM` `funcional.md §12.7`). No es un test ni código de aplicación.
 *
 * Uso (dentro del contenedor de la API):
 *   E2E_ALLOW_DESTRUCTIVE=1 php tests/Support/e2e-real-notify.php <slug> <email> [tipo] [clave_idempotencia] [enlace]
 *
 * Emite por el contrato `Notifier` un aviso de un tipo de prueba al usuario activo con ese correo (solo `@example.com`) y escribe
 * una línea JSON. El correo lo envía el `worker` real.
 */
if (PHP_SAPI !== 'cli') {
    exit(1);
}

use App\Models\User;
use App\Modules\Core\Domain\Notifier;
use App\Support\Tenancy\Tenant;
use App\Support\Tenancy\TenantContext;
use Illuminate\Contracts\Console\Kernel;

$slug = $argv[1] ?? '';
$email = $argv[2] ?? '';
$type = $argv[3] ?? 'prueba.aviso';
$key = ($argv[4] ?? '') === '' ? null : $argv[4];
$link = $argv[5] ?? '/avisos';

if (preg_match('/^[a-z0-9][a-z0-9-]{0,39}$/', $slug) !== 1 || ! str_ends_with($email, '@example.com') || ! str_starts_with($type, 'prueba.') || preg_match('#^/[a-z0-9/-]*$#', $link) !== 1) {
    fwrite(STDERR, "Uso: php tests/Support/e2e-real-notify.php <slug> <email@example.com> [prueba.<tipo>] [clave] [/enlace]\n");
    exit(2);
}

if (getenv('E2E_ALLOW_DESTRUCTIVE') !== '1') {
    fwrite(STDERR, "e2e-real-notify aborta: falta E2E_ALLOW_DESTRUCTIVE=1.\n");
    exit(2);
}

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (! $app->environment(['local', 'testing'])) {
    fwrite(STDERR, "e2e-real-notify aborta: entorno «{$app->environment()}», se esperaba local/testing.\n");
    exit(2);
}

$tenant = Tenant::findBySlug($slug);

if ($tenant === null) {
    fwrite(STDERR, "e2e-real-notify aborta: no existe el centro «{$slug}».\n");
    exit(2);
}

$result = app(TenantContext::class)->runFor($tenant->id, function () use ($email, $type, $key, $link) {
    $user = User::query()->where('email', $email)->firstOrFail();

    return app(Notifier::class)->notify(
        $type,
        [(int) $user->id],
        $type === 'prueba.aviso' ? ['referencia' => 'E2E', 'alumno' => 'Lucía'] : [],
        in_array($type, ['prueba.aviso', 'prueba.urgente'], true) ? $link : null,
        originKey: 'prueba.e2e',
        idempotencyKey: $key,
    );
});

echo json_encode([
    'notifications' => array_values($result->notificationIds),
    'discarded' => count($result->discarded),
]), "\n";

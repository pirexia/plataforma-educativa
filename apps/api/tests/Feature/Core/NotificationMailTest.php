<?php

use App\Modules\Core\Application\NotificationTextComposer;
use App\Modules\Core\Application\SenderName;
use App\Modules\Core\Domain\Models\NotificationDelivery;
use App\Modules\Core\Domain\Models\TenantSetting;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Mime\Email;

/**
 * REQ-CORE-007 (1.19a-1): el correo de un aviso (`RN-COM-07`, `-08`, `-09`,
 * `CA-COM-010`). La cola de la suite es `sync`: emitir envía al transporte
 * `array`.
 */
afterEach(function (): void {
    DB::connection('pgsql_platform')->table('tenants')->delete();
});

/** @return list<Email> */
function notifEmails(): array
{
    return app('mail.manager')->mailer()->getSymfonyTransport()->messages()
        ->map(fn ($m) => $m->getOriginalMessage())
        ->filter(fn (Email $email) => $email->getHeaders()->has('X-Notification-Ref'))->values()->all();
}

test('CA-COM-010 RN-COM-09: HTML y texto plano, sin adjuntos ni Reply-To, nombre del centro y en el idioma del destinatario', function (): void {
    [$tenant, [$user]] = notifTenant('notif-mail', ['de']);
    DB::connection('pgsql_platform')->table('tenants')->where('id', $tenant->id)->update(['name' => 'Colegio Ficticio Azul']);

    notifSend($tenant, [$user->id]);

    $email = notifEmails()[0];
    $url = 'https://notif-mail.'.config('tenancy.base_domain').'/avisos';

    expect(notifEmails())->toHaveCount(1)
        ->and($email->getFrom()[0]->getName())->toBe('Colegio Ficticio Azul')
        ->and($email->getFrom()[0]->getAddress())->toBe(config('mail.from.address'))
        ->and($email->getTo()[0]->getAddress())->toBe($user->email)
        ->and($email->getReplyTo())->toBe([])
        ->and($email->getAttachments())->toBe([])
        ->and($email->getSubject())->toBe('Testmitteilung R-1')->not->toContain('Lucía')
        ->and($email->getTextBody())->toContain('Guten Tag, Marta.')->toContain('Lucía')->toContain($url)
        ->and($email->getHtmlBody())->toContain('In der Plattform öffnen')->toContain($url)
        ->and($email->getTextBody().$email->getHtmlBody())->not->toContain('X-Amz-')->not->toContain('<img')
        ->and($email->getHeaders()->get('X-Notification-Ref')->getBodyAsString())
        ->toBe(notifInTenant($tenant, fn () => NotificationDelivery::query()->sole()->opaque_ref));
});

test('CA-COM-010: un nombre de centro con inyección de cabeceras no llega al remitente', function (): void {
    [$tenant, [$user]] = notifTenant('notif-inject');
    DB::connection('pgsql_platform')->table('tenants')->where('id', $tenant->id)->update(['name' => "Centro\r\nBcc: x@example.com"]);

    notifSend($tenant, [$user->id]);

    $email = notifEmails()[0];

    expect($email->getFrom()[0]->getName())->toBe((string) config('mail.from.name'))
        ->and($email->getBcc())->toBe([]);
});

test('CA-COM-010: el validador del nombre visible rechaza saltos, controles, direcciones y dominios', function (string $name, bool $safe): void {
    expect(SenderName::isSafe($name))->toBe($safe);
})->with([
    ['Colegio Ficticio Azul', true],
    ['CEIP Ficticio Nº 2, S. L.', true],
    ["Centro\nBcc: a", false],
    ["Centro\u{2028}x", false],
    ["Centro\x00", false],
    ['soporte@example.com', false],
    ['Centro <x>', false],
    ['www.banco.es', false],
    ['https://example', false],
    ['   ', false],
    ['C.E.I.P. San José', true],
    ['Col. Sta. Ana', true],
    ['I.E.S. Nº 1 «La Paz», S.L.', true],
    ['soporte＠banco', false],
    ['banco．es', false],
    ['banco。es', false],
    ['ｂａｎｃｏ．ｃｏｍ', false],
    ['Avisos banco.example', false],
    ['banco.online', false],
    ['seguro.москва', false],
]);

test('RN-COM-09 OPEN-COM-35: con los ajustes del centro salen su nombre y su Reply-To, y el pie cambia en los cuatro idiomas', function (string $locale): void {
    [$tenant, [$user]] = notifTenant('notif-reply', [$locale]);
    notifInTenant($tenant, static fn () => TenantSetting::query()->sole()->fill([
        'active_locales' => ['es-ES', 'en', 'de', 'fr'],
        'notification_sender_name' => 'Secretaría Ficticia',
        'notification_reply_to' => 'secretaria@example.com',
    ])->save());

    notifSend($tenant, [$user->id]);

    $email = notifEmails()[0];
    $language = NotificationTextComposer::languageFor($locale);
    $footer = trans('core.mail.notification.footer_reply', ['tenant' => 'Secretaría Ficticia'], $language);
    $noReply = trans('core.mail.notification.footer', ['tenant' => 'Secretaría Ficticia'], $language);

    expect($email->getFrom()[0]->getName())->toBe('Secretaría Ficticia')
        ->and($email->getReplyTo()[0]->getAddress())->toBe('secretaria@example.com')
        ->and($email->getTextBody())->toContain($footer)->not->toContain($noReply);
})->with(['es-ES', 'en', 'de', 'fr']);

test('RN-COM-09: sin Reply-To el pie pide no responder, y un valor guardado no admisible no llega a las cabeceras', function (): void {
    [$tenant, [$user]] = notifTenant('notif-noreply');
    DB::connection('pgsql_platform')->table('tenants')->where('id', $tenant->id)->update(['name' => 'Colegio Ficticio Azul']);
    notifInTenant($tenant, static fn () => TenantSetting::query()->sole()->fill([
        'notification_sender_name' => 'soporte@example.com',
        'notification_reply_to' => 'no-es-una-direccion',
    ])->save());

    notifSend($tenant, [$user->id]);

    $email = notifEmails()[0];

    expect($email->getFrom()[0]->getName())->toBe('Colegio Ficticio Azul')
        ->and($email->getReplyTo())->toBe([])
        ->and($email->getTextBody())->toContain(trans('core.mail.notification.footer', ['tenant' => 'Colegio Ficticio Azul'], 'es'));
});

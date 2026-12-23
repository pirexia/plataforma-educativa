{{-- REQ-CORE-007, RN-COM-09: avisar y enlazar; sin adjuntos ni imágenes remotas. --}}
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<body>
    <p>{{ __('core.mail.notification.greeting', ['name' => $givenName]) }}</p>
    <h1 style="font-size: 1.2rem;">{{ $heading }}</h1>
    <p>{{ $body }}</p>
    @if ($url !== null)
        <p><a href="{{ $url }}">{{ __('core.mail.notification.cta') }}</a></p>
    @endif
    <p>{{ __('core.mail.notification.footer', ['tenant' => $senderName]) }}</p>
</body>
</html>

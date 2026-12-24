{!! __('core.mail.notification.greeting', ['name' => $givenName]) !!}

{!! $heading !!}

{!! $body !!}
@if ($url !== null)

{!! __('core.mail.notification.cta') !!}: {!! $url !!}
@endif

{!! __($footerKey, ['tenant' => $senderName]) !!}

{{--
    Layout base de todo PDF (ADR-078 §3.3; docs/modulos/REQ-CORE/servicio-pdf.md §3.3). Variables: `$locale`
    (es-ES, en, de o fr: el del destinatario) y `$title`. La plantilla del módulo hace `@extends('pdf.layout')`, rellena
    la sección `content` y, si lo necesita, `styles` (CSS). Sin JavaScript ni recursos externos: las imágenes viajan en
    `PdfDocument::$assets` y se citan por su nombre.
--}}
<!DOCTYPE html>
<html lang="{{ $locale }}">
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
    @include('pdf.partials.base-style')
    <style>
        @yield('styles')
    </style>
</head>
<body>
    {{-- Antes del contenido: un elemento «running» solo se ve desde la página en la que aparece. --}}
    @include('pdf.partials.page-number')
    <main>
        @yield('content')
    </main>
</body>
</html>

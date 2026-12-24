{{--
    Paginación traducida (INV-009). La frase entera es una sola clave (el orden cambia entre idiomas); los dos números
    los pone el motor, así que se parte por sus huecos. El idioma es el del documento, no el de la petición.
--}}
@php
    $pageParts = preg_split(
        '/(\x01|\x02)/',
        __('pdf.page_of', ['current' => "\x01", 'total' => "\x02"], substr($locale, 0, 2)),
        -1,
        PREG_SPLIT_DELIM_CAPTURE,
    );
@endphp
<div class="pdf-footer">
    @foreach ($pageParts as $pagePart)
        @if ($pagePart === "\x01")<span class="pdf-page-current"></span>@elseif ($pagePart === "\x02")<span class="pdf-page-total"></span>@else{{ $pagePart }}@endif
    @endforeach
</div>

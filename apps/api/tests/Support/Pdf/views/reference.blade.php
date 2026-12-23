{{-- Plantilla de referencia de la conformidad (CA-PDF-001 y -002): sintética, sin datos personales. --}}
@extends('pdf.layout')

@section('styles')
    .logo { width: 24mm; }
@endsection

@section('content')
    <img class="logo" src="logo.svg" alt="{{ $text['logo'] }}">
    <h1>{{ $title }}</h1>
    <p>{{ $text['intro'] }}</p>
    <p>{{ $characters }}</p>

    <h2>{{ $text['table_heading'] }}</h2>
    <table>
        <caption>{{ $text['caption'] }}</caption>
        <thead>
            <tr>
                <th scope="col">{{ $text['column_item'] }}</th>
                <th scope="col">{{ $text['column_note'] }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach (range(1, $rows) as $row)
                <tr>
                    <th scope="row">{{ $text['item'] }} {{ $row }}</th>
                    <td>{{ $text['note'] }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <h2>{{ $text['list_heading'] }}</h2>
    <ul>
        <li>{{ $text['first'] }}</li>
        <li>{{ $text['second'] }}</li>
    </ul>
@endsection

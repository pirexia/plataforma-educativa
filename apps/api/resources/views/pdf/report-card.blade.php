{{-- REQ-CALIF `RN-CALIF-53`, `-54` (1.17-a T2): plantilla mínima del boletín; la definitiva llega en T3. --}}
@extends('pdf.layout')

@section('content')
    <h1>{{ $title }}</h1>
    <p>{{ $centre }}</p>
    <p>{{ __('calif.report_card.student') }}: {{ $student }}</p>
    <p>{{ __('calif.report_card.group') }}: {{ $group }}</p>
    <p>{{ __('calif.report_card.evaluation') }}: {{ $evaluation }}</p>
    <table>
        <thead>
            <tr>
                <th scope="col">{{ __('calif.report_card.subject') }}</th>
                <th scope="col">{{ __('calif.report_card.grade') }}</th>
                <th scope="col">{{ __('calif.report_card.comment') }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($rows as $row)
                <tr>
                    <th scope="row">{{ $row['subject'] }}</th>
                    <td>{{ $row['value'] }}</td>
                    <td>{{ $row['comment'] }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
@endsection

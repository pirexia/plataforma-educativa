{{--
    REQ-CALIF `RN-CALIF-53`, `-54`, `OPEN-CALIF-33`, `-35` (1.17-a): boletín de calificaciones. El aviso de no oficialidad
    va en todos. Sin JavaScript ni recursos externos; el logotipo se cita por su nombre de recurso.
--}}
@extends('pdf.layout')

@section('styles')
    .report-logo { display: block; max-height: 22mm; max-width: 60mm; margin-bottom: 3mm; }
    .report-centre { font-size: 12pt; }
    .report-text { white-space: pre-line; }
    .report-footer { margin-top: 6mm; }
    .report-notice { margin-top: 6mm; font-size: 8.5pt; color: #404040; }
@endsection

@section('content')
    @if ($logo !== null)
        <img class="report-logo" src="{{ $logo }}" alt="{{ __('calif.report_card.logo_alt') }}">
    @endif
    <p class="report-centre">{{ $centre }}</p>
    <h1>{{ $title }}</h1>
    <p>{{ __('calif.report_card.student') }}: {{ $student }}</p>
    <p>{{ __('calif.report_card.course') }}: {{ $course }}</p>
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
                    <td class="report-text">{{ $row['comment'] }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
    @if ($tutors !== [])
        <p class="report-footer">{{ __('calif.report_card.tutors') }}: {{ implode(', ', $tutors) }}</p>
    @endif
    @if ($footer !== '')
        <p class="report-footer report-text">{{ $footer }}</p>
    @endif
    <p class="report-notice">{{ __('calif.report_card.unofficial_notice') }}</p>
@endsection

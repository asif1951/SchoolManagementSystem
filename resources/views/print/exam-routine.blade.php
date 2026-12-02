@extends('print.layout')

@section('title', 'Exam routine · ' . $exam->name)
@section('doc', 'Exam routine')
@section('runleft', $school['name'])
@section('runright', $exam->name . ' ' . $exam->academic_year)
@section('controls') <span class="note">{{ $exam->name }} · {{ $exam->academic_year }} · {{ $sheets->count() }} {{ $sheets->count() === 1 ? 'class' : 'classes' }}, one page each</span> @endsection

@section('css')
    @font-face { font-family: "Noto Sans Bengali"; font-weight: 400; src: url("{{ asset('fonts/NotoSansBengali-400.ttf') }}") format("truetype"); }
    @font-face { font-family: "Noto Sans Bengali"; font-weight: 700; src: url("{{ asset('fonts/NotoSansBengali-700.ttf') }}") format("truetype"); }
    body { font-family: "Liberation Sans", Arial, "Noto Sans Bengali", sans-serif; }
    table.tab td { padding: 1.6mm 1.8mm; }
@endsection

@section('body')
@foreach ($sheets as $s)
<div class="sheet">
    @include('print._head', ['title' => 'Exam routine'])
    <table class="meta"><tr>
        <td><b>Examination:</b> {{ $exam->name }} {{ $exam->academic_year }}</td>
        <td><b>Class:</b> {{ $s['class'] }}</td>
        <td>@if ($s['shift'])<b>Shift:</b> {{ $s['shift'] }}@endif</td>
        <td><b>Printed on:</b> {{ now('Asia/Dhaka')->format('d M Y') }}</td>
    </tr></table>

    <table class="tab">
        <thead><tr><th style="width:8mm">#</th><th class="left">Date</th><th class="left">Day</th><th>Time</th><th class="left">Subject</th></tr></thead>
        <tbody>
            @forelse ($s['rows'] as $i => $r)
                <tr>
                    <td>{{ $i + 1 }}</td>
                    <td class="left" style="white-space:nowrap">{{ $r['date'] }}</td>
                    <td class="left">{{ $r['weekday'] }}</td>
                    <td style="white-space:nowrap">{{ $r['time'] }}</td>
                    <td class="left"><b>{{ $r['subject'] }}</b>@if ($r['off']) <i>(off day: {{ $r['off'] }})</i>@endif</td>
                </tr>
            @empty
                <tr><td colspan="5">No paper of this class has a date yet.</td></tr>
            @endforelse
        </tbody>
    </table>
    @if ($s['missing'])
        <p class="notes"><b>Date to be announced:</b> {{ implode(', ', $s['missing']) }}</p>
    @endif
    @if ($exam->instructions)
        <p class="notes"><b>Instructions:</b> {{ $exam->instructions }}</p>
    @endif
    <div class="signs"><div>Class teacher</div><div>Exam controller</div><div>Head of institution</div></div>
</div>
@endforeach
@endsection

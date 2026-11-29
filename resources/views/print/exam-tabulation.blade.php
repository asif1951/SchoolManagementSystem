@extends('print.layout')

@section('title', 'Tabulation Sheet' . ' · ' . $exam->name)
@section('doc', 'Tabulation Sheet')
@section('runleft', $school['name'])
@section('runright', $class)
@section('controls') <span class="note">{{ $exam->name }} · {{ $exam->academic_year }}</span> @endsection

@section('css')
    @font-face { font-family: "Noto Sans Bengali"; font-weight: 400; src: url("{{ asset('fonts/NotoSansBengali-400.ttf') }}") format("truetype"); }
    @font-face { font-family: "Noto Sans Bengali"; font-weight: 700; src: url("{{ asset('fonts/NotoSansBengali-700.ttf') }}") format("truetype"); }
    body { font-family: "Liberation Sans", Arial, "Noto Sans Bengali", sans-serif; }
    table.tight { font-size: 7.4pt; }
    table.tight th, table.tight td { padding: .5mm .7mm; }
@endsection

@section('body')
@php $subjects = collect($r['subjects'])->keyBy('id'); @endphp
@foreach ($sheets as $n => $group)
    <div class="sheet">
        @include('print._head', ['title' => 'Tabulation Sheet'])
        <table class="meta"><tr><td><b>Examination:</b> {{ $exam->name }} {{ $exam->academic_year }}</td><td><b>Class:</b> {{ $class }}@if ($shift) · <b>Shift:</b> {{ $shift }}@endif @if ($medium) · <b>Medium:</b> {{ $medium }}@endif</td><td><b>Working days:</b> {{ $r['working_days'] ?: '—' }}</td><td><b>Sheet:</b> {{ $n + 1 }} of {{ count($sheets) }}</td></tr></table>
        <table class="tab tight">
            <thead><tr><th>Roll</th><th class="left">Name</th>
                @foreach ($group as $x) <th>{{ $x['short'] }}<br><small>{{ (float) $x['full'] }}</small></th> @endforeach
                @if ($loop->last) <th>Total</th><th>GPA</th><th>Grade</th><th>Result</th><th>Position</th><th>Present</th> @endif</tr></thead>
            <tbody>
                @foreach ($r['rows'] as $s)
                    <tr><td>{{ $s['roll'] }}</td><td class="left">{{ $s['name'] }}</td>
                        @foreach ($group as $x)
                            @php $c = $s['cells'][$x['id']] ?? null; @endphp
                            <td @class(['fail' => $c && $c['fail']])>@if (! $c) — @elseif ($c['mark'] === null) @elseif ($c['absent']) AB @else {{ (float) $c['mark'] }}<br><small>{{ $c['grade'] }}</small>@endif</td>
                        @endforeach
                        @if ($loop->parent->last)
                            <td>{{ (float) $s['total'] }}</td><td>{{ $s['gpa'] === null ? '' : number_format($s['gpa'], 2) }}</td><td>{{ $s['grade'] }}</td><td>{{ $s['status'] }}</td><td>{{ $s['position'] }}</td><td>{{ $r['working_days'] ? $s['present'] : '' }}</td>
                        @endif
                    </tr>
                @endforeach
                <tr class="foot"><td></td><td class="left">Highest</td>@foreach ($group as $x) <td>{{ $r['highest'][$x['id']] === null ? '' : (float) $r['highest'][$x['id']] }}</td> @endforeach @if ($loop->last) <td colspan="6"></td> @endif</tr>
            </tbody>
        </table>
        <div class="notes">Students: {{ $r['summary']['students'] }} · Passed: {{ $r['summary']['passed'] }} · Failed: {{ $r['summary']['failed'] }} · Incomplete: {{ $r['summary']['incomplete'] }}@if ($r['attendance_marks']) · The total includes up to {{ $r['attendance_marks'] }} attendance marks.@endif</div>
        <div class="signs"><div>Class teacher</div><div>Exam controller</div><div>Head of institution</div></div>
    </div>
@endforeach
@endsection

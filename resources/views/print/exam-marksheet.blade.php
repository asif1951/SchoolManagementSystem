@extends('print.layout')

@section('title', 'Marksheet' . ' · ' . $exam->name)
@section('doc', 'Marksheet')
@section('runleft', $school['name'])
@section('runright', $class)
@section('controls') <span class="note">{{ $exam->name }} · {{ $exam->academic_year }}</span> @endsection

@section('css')
    @font-face { font-family: "Noto Sans Bengali"; font-weight: 400; src: url("{{ asset('fonts/NotoSansBengali-400.ttf') }}") format("truetype"); }
    @font-face { font-family: "Noto Sans Bengali"; font-weight: 700; src: url("{{ asset('fonts/NotoSansBengali-700.ttf') }}") format("truetype"); }
    body { font-family: "Liberation Sans", Arial, "Noto Sans Bengali", sans-serif; }
    table.grading { width: 80mm; }
@endsection

@section('body')
@foreach ($rows as $row)
    @php $s = $students[$row['id']]; $split = collect($row['cells'])->contains(fn ($c) => count($c['parts']) > 1 || $c['papers']); @endphp
    <div class="sheet">
        @include('print._head', ['title' => 'Academic Transcript', 'withPhoto' => true, 'photo' => $s->student_photo])
        <table class="meta">
            <tr><td><b>Name:</b> {{ $row['name'] }}</td><td><b>Student ID:</b> {{ $row['uid'] }}</td><td><b>Roll:</b> {{ $row['roll'] ?: '—' }}</td><td><b>Class:</b> {{ $class }}@if ($shift) · <b>Shift:</b> {{ $shift }}@endif @if ($medium) · <b>Medium:</b> {{ $medium }}@endif</td></tr>
            <tr><td><b>Examination:</b> {{ $exam->name }} {{ $exam->academic_year }}</td><td><b>Date of birth:</b> {{ $s->date_of_birth ? \Illuminate\Support\Carbon::parse($s->date_of_birth)->format('d M Y') : '—' }}</td><td><b>Father:</b> {{ $s->father_name ?: '—' }}</td><td><b>Mother:</b> {{ $s->mother_name ?: '—' }}</td></tr>
        </table>
        <table class="tab">
            <thead><tr><th class="left">Subject</th><th>Full marks</th>@if ($split) <th class="left">Parts</th> @endif<th>Obtained</th><th>Highest</th><th>Grade</th><th>Grade point</th></tr></thead>
            <tbody>
                @foreach ($row['cells'] as $id => $c)
                    <tr><td class="left">{{ $c['subject'] }}@if ($c['optional']) <small>(optional)</small>@endif</td><td>{{ (float) $c['full'] }}</td>
                        @if ($split) <td class="left">@if ($c['papers']) {{ collect($c['papers'])->map(fn ($p) => $p['name'] . ': ' . ($p['absent'] ? 'Absent' : ($p['mark'] ?? '—')))->implode(', ') }}@if (count($c['parts']) > 1)<br>@endif @endif @if (count($c['parts']) > 1) {{ collect($c['parts'])->map(fn ($p) => $p['code'] . ' ' . ($p['mark'] ?? '—'))->implode(', ') }} @endif</td> @endif
                        <td @class(['fail' => $c['fail']])>{{ $c['absent'] ? 'Absent' : ($c['mark'] === null ? '—' : (float) $c['mark']) }}</td><td>{{ $r['highest'][$id] === null ? '—' : (float) $r['highest'][$id] }}</td>
                        <td>{{ $c['grade'] ?? '—' }}</td><td>{{ $c['point'] === null ? '—' : number_format($c['point'], 2) }}</td></tr>
                @endforeach
                @if ($r['attendance_marks']) <tr><td class="left">Attendance marks</td><td>{{ (float) $r['attendance_marks'] }}</td>@if ($split) <td></td> @endif<td>{{ (float) $row['att_marks'] }}</td><td></td><td></td><td></td></tr> @endif
                <tr class="grand"><td class="left">Total</td><td>{{ (float) $row['full'] }}</td>@if ($split) <td></td> @endif<td>{{ (float) $row['total'] }}</td><td colspan="3"></td></tr>
            </tbody>
        </table>
        @if ($r['shares'])
            <div class="notes">Marks of each subject are combined: {{ collect($r['shares'])->map(fn ($x) => $x['name'] . ' ' . $x['percent'] . '%')->implode(' + ') }}. Parts and papers show the marks of {{ $exam->name }}.</div>
            <table class="tab">
                <thead><tr><th class="left">Subject</th><th class="left">Percentage obtained in each</th></tr></thead>
                <tbody>@foreach ($row['cells'] as $c) @if ($c['shares']) <tr><td class="left">{{ $c['subject'] }}</td><td class="left">{{ collect($c['shares'])->map(fn ($x) => $x['name'] . ': ' . $x['got'] . '%')->implode('  ·  ') }}</td></tr> @endif @endforeach</tbody>
            </table>
        @endif
        <h2 class="sec">Result</h2>
        <table class="tab"><thead><tr><th>GPA</th><th>Grade</th><th>Position in class</th><th>Result</th><th>Working days</th><th>Days present</th><th>Attendance</th></tr></thead>
            <tbody><tr><td>{{ $row['gpa'] === null ? '—' : number_format($row['gpa'], 2) }}</td><td>{{ $row['grade'] ?? '—' }}</td><td>{{ $row['position'] ?? '—' }}</td><td>{{ $row['status'] }}</td>
                <td>{{ $r['working_days'] ?: '—' }}</td><td>{{ $r['working_days'] ? $row['present'] : '—' }}</td><td>{{ $row['att_percent'] === null ? '—' : $row['att_percent'] . '%' }}</td></tr></tbody></table>
        <div class="gradehead">Grading</div>
        <table class="grading tab">@foreach ($r['grading'] as $g) <tr><td>{{ $g['grade'] }}</td><td>from {{ $g['min'] }}%</td><td>{{ number_format($g['point'], 2) }}</td></tr> @endforeach</table>
        <div class="signs"><div>Guardian</div><div>Class teacher</div><div>Head of institution</div></div>
    </div>
@endforeach
@endsection

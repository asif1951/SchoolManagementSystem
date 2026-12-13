@extends('print.layout')

@php
    $day = fn ($d) => \Illuminate\Support\Carbon::parse($d)->format('d M Y');
    $title = $list ? 'Class Performance' : 'Student Performance';
    $n = fn ($v) => $v === null ? '—' : (float) $v;
@endphp

@section('title', $title . ' · ' . $class)
@section('doc', $title)
@section('runleft', $school['name'])
@section('runright', $class)
@section('controls') <span class="note">{{ $class }} · {{ $year }} · {{ $day($from) }} to {{ $day($to) }}</span> @endsection

@section('css')
    @font-face { font-family: "Noto Sans Bengali"; font-weight: 400; src: url("{{ asset('fonts/NotoSansBengali-400.ttf') }}") format("truetype"); }
    @font-face { font-family: "Noto Sans Bengali"; font-weight: 700; src: url("{{ asset('fonts/NotoSansBengali-700.ttf') }}") format("truetype"); }
    body { font-family: "Liberation Sans", Arial, "Noto Sans Bengali", sans-serif; }
@endsection

@section('body')
@if ($list)
    @include('print._head', ['title' => $title])
    <table class="meta"><tr><td><b>Class:</b> {{ $class }}</td><td><b>Session:</b> {{ $year }}</td><td><b>From:</b> {{ $day($from) }}</td><td><b>To:</b> {{ $day($to) }}</td></tr></table>
    <table class="tab">
        <thead><tr><th>Roll</th><th class="left">Name</th><th>Class days</th><th>Present</th><th>Attendance</th>
            @foreach ($exams as $e) <th>{{ $e->name }}</th> @endforeach
            <th>Overall</th></tr></thead>
        <tbody>
            @foreach ($cards as $c)
                @php $tests = collect($c['tests'])->keyBy('id'); $a = $c['attendance']; @endphp
                <tr><td>{{ $c['roll'] ?: '—' }}</td><td class="left">{{ $c['name'] }}</td>
                    <td>{{ $a ? $a['days'] : '—' }}</td><td>{{ $a ? $a['present'] : '—' }}</td><td>{{ $a && $a['percent'] !== null ? $a['percent'] . '%' : '—' }}</td>
                    @foreach ($exams as $e) <td>{{ isset($tests[$e->id]) ? (float) $tests[$e->id]['total'] . '/' . (float) $tests[$e->id]['full'] : '—' }}</td> @endforeach
                    <td>{{ $c['percent'] === null ? '—' : $c['percent'] . '%' }}</td></tr>
            @endforeach
        </tbody>
    </table>
    <div class="signs"><div>Class teacher</div><div>Head of institution</div></div>
@else
    @foreach ($cards as $c)
        @php $a = $c['attendance']; @endphp
        <div class="sheet">
            @include('print._head', ['title' => $title, 'withPhoto' => true, 'photo' => $c['photo']])
            <table class="meta">
                <tr><td><b>Name:</b> {{ $c['name'] }}</td><td><b>Student ID:</b> {{ $c['uid'] }}</td><td><b>Roll:</b> {{ $c['roll'] ?: '—' }}</td><td><b>Class:</b> {{ $class }}</td></tr>
                <tr><td><b>Session:</b> {{ $year }}</td><td><b>Period:</b> {{ $day($from) }} to {{ $day($to) }}</td><td><b>Father:</b> {{ $c['father'] ?: '—' }}</td><td><b>Mother:</b> {{ $c['mother'] ?: '—' }}</td></tr>
            </table>

            <h2 class="sec">Attendance</h2>
            @if ($a)
                <table class="tab"><thead><tr><th>Class days</th><th>Present</th><th>Absent</th><th>Late</th><th>Leave</th><th>Attendance</th></tr></thead>
                    <tbody><tr><td>{{ $a['days'] }}</td><td>{{ $a['present'] }}</td><td>{{ $a['absent'] }}</td><td>{{ $a['late'] }}</td><td>{{ $a['leave'] }}</td><td><b>{{ $a['percent'] === null ? '—' : $a['percent'] . '%' }}</b></td></tr></tbody></table>
            @else
                <p>No attendance has been taken in this period.</p>
            @endif

            @forelse ($c['tests'] as $t)
                <h2 class="sec">{{ $t['name'] }}</h2>
                <table class="tab">
                    <thead><tr><th class="left">Subject</th><th>Full marks</th><th>Obtained</th><th>Highest in class</th><th>Grade</th></tr></thead>
                    <tbody>
                        @foreach ($t['subjects'] as $s)
                            <tr><td class="left">{{ $s['name'] }}</td><td>{{ (float) $s['full'] }}</td><td @class(['fail' => $s['fail']])>{{ $s['absent'] ? 'Absent' : $n($s['mark']) }}</td>
                                <td>{{ $n($s['highest']) }}</td><td>{{ $s['grade'] ?? '—' }}</td></tr>
                        @endforeach
                        <tr class="grand"><td class="left">Total ({{ $t['percent'] }}%)</td><td>{{ (float) $t['full'] }}</td><td>{{ (float) $t['total'] }}</td><td colspan="2"></td></tr>
                    </tbody>
                </table>
            @empty
                <h2 class="sec">Class tests</h2>
                <p>No marks have been entered yet.</p>
            @endforelse

            @if ($c['percent'] !== null)
                <h2 class="sec">Overall: {{ (float) $c['total'] }} out of {{ (float) $c['full'] }} ({{ $c['percent'] }}%)</h2>
            @endif
            <div class="signs"><div>Guardian</div><div>Class teacher</div><div>Head of institution</div></div>
        </div>
    @endforeach
@endif
@endsection

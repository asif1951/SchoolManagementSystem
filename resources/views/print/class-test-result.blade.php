@extends('print.layout')

@section('title', 'Class Test Result · ' . $test->title)
@section('doc', 'Class Test Result')
@section('runleft', $school['name'])
@section('runright', $class)
@section('controls') <span class="note">{{ $test->title }}</span> @endsection

@section('css')
    @font-face { font-family: "Noto Sans Bengali"; font-weight: 400; src: url("{{ asset('fonts/NotoSansBengali-400.ttf') }}") format("truetype"); }
    @font-face { font-family: "Noto Sans Bengali"; font-weight: 700; src: url("{{ asset('fonts/NotoSansBengali-700.ttf') }}") format("truetype"); }
    body { font-family: "Liberation Sans", Arial, "Noto Sans Bengali", sans-serif; }
@endsection

@section('body')
    @include('print._head', ['title' => 'Class Test Result'])
    <table class="meta"><tr><td><b>Test:</b> {{ $test->title }}</td><td><b>Class:</b> {{ $class }}</td><td><b>Subject:</b> {{ $subject }}</td><td><b>Date:</b> {{ $test->date->format('d M Y') }} · <b>Full marks:</b> {{ $test->full_marks }}</td></tr></table>
    <table class="tab">
        <thead><tr><th style="width:20mm">Position</th><th style="width:16mm">Roll</th><th class="left">Name</th><th style="width:30mm">Student ID</th><th style="width:26mm">Marks</th></tr></thead>
        <tbody>
            @forelse ($rows as $r)
                <tr><td>{{ $r['position'] ?? '—' }}</td><td>{{ $r['roll'] }}</td><td class="left">{{ $r['name'] }}</td><td class="id">{{ $r['code'] }}</td><td>{{ $r['absent'] ? 'Absent' : $r['mark'] }}</td></tr>
            @empty
                <tr><td colspan="5">No marks have been entered for this test yet.</td></tr>
            @endforelse
        </tbody>
    </table>
    <div class="signs"><div>Subject teacher</div><div>Head of institution</div></div>
@endsection

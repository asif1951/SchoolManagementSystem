@extends('print.layout')

@section('title', 'Mark Entry Sheet' . ' · ' . $exam->name)
@section('doc', 'Mark Entry Sheet')
@section('runleft', $school['name'])
@section('runright', $class)
@section('controls') <span class="note">{{ $exam->name }} · {{ $exam->academic_year }}</span> @endsection

@section('css')
    @font-face { font-family: "Noto Sans Bengali"; font-weight: 400; src: url("{{ asset('fonts/NotoSansBengali-400.ttf') }}") format("truetype"); }
    @font-face { font-family: "Noto Sans Bengali"; font-weight: 700; src: url("{{ asset('fonts/NotoSansBengali-700.ttf') }}") format("truetype"); }
    body { font-family: "Liberation Sans", Arial, "Noto Sans Bengali", sans-serif; }
    table.blank td { height: 7mm; }
@endsection

@section('body')
@foreach ($subjects as $x)
    <div class="sheet">
        @include('print._head', ['title' => 'Mark Entry Sheet'])
        <table class="meta"><tr><td><b>Examination:</b> {{ $exam->name }} {{ $exam->academic_year }}</td><td><b>Class:</b> {{ $class }}@if ($shift) · <b>Shift:</b> {{ $shift }}@endif @if ($medium) · <b>Medium:</b> {{ $medium }}@endif</td><td><b>Subject:</b> {{ $x['name'] }}</td><td><b>Full marks:</b> {{ (float) $x['full'] }}</td></tr></table>
        <table class="tab blank">
            <thead><tr><th style="width:12mm">Roll</th><th class="left">Name</th><th style="width:26mm">Student ID</th>
                @foreach ($x['parts'] as $p) <th style="width:18mm">{{ $p['code'] }}<br><small>{{ (float) $p['full'] }} (pass {{ (float) $p['pass'] }})</small></th> @endforeach
                @if (count($x['parts']) > 1) <th style="width:16mm">Total</th> @endif <th style="width:24mm">Remarks</th></tr></thead>
            <tbody>
                @foreach ($students->whereIn('id', $x['takers']) as $s)
                    <tr><td>{{ $s['roll'] }}</td><td class="left">{{ $s['name'] }}</td><td class="id">{{ $s['code'] }}</td>
                        @foreach ($x['parts'] as $p) <td></td> @endforeach @if (count($x['parts']) > 1) <td></td> @endif <td></td></tr>
                @endforeach
            </tbody>
        </table>
        <div class="notes">Total students: {{ count($x['takers']) }}. Write AB for an absent student.</div>
        <div class="signs"><div>Examiner</div><div>Scrutinizer</div><div>Head of institution</div></div>
    </div>
@endforeach
@endsection

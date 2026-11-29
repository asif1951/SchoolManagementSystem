@extends('print.layout')

@section('title', $t['title'] . ' · ' . $exam->name)
@section('doc', $t['title'])
@section('runleft', $school['name'])
@section('runright', $exam->name)
@section('controls') <span class="note">{{ $exam->name }} · {{ $exam->academic_year }}</span> @endsection

@section('css')
    @font-face { font-family: "Noto Sans Bengali"; font-weight: 400; src: url("{{ asset('fonts/NotoSansBengali-400.ttf') }}") format("truetype"); }
    @font-face { font-family: "Noto Sans Bengali"; font-weight: 700; src: url("{{ asset('fonts/NotoSansBengali-700.ttf') }}") format("truetype"); }
    body { font-family: "Liberation Sans", Arial, "Noto Sans Bengali", sans-serif; }
@endsection

@section('body')
@include('print._head', ['title' => $t['title']])
<table class="meta"><tr><td><b>Examination:</b> {{ $exam->name }} {{ $exam->academic_year }}</td><td><b>Generated on:</b> {{ now('Asia/Dhaka')->format('d M Y') }}</td></tr></table>
<table class="tab">
    <thead><tr>@foreach ($t['columns'] as $i => $c) <th @class(['left' => in_array($i, $t['left'], true)])>{{ $c }}</th> @endforeach</tr></thead>
    <tbody>
        @forelse ($t['rows'] as $row)
            <tr>@foreach ($row as $i => $v) <td @class(['left' => in_array($i, $t['left'], true)])>{{ $v }}</td> @endforeach</tr>
        @empty
            <tr><td colspan="{{ count($t['columns']) }}">Nothing to show.</td></tr>
        @endforelse
    </tbody>
</table>
<div class="signs"><div>Prepared by</div><div>Exam controller</div><div>Head of institution</div></div>
@endsection

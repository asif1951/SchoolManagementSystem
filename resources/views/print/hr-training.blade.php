@extends('print.layout')

@section('title', 'Training report · ' . $r['training'])
@section('doc', 'Training report')
@section('runleft', $school['name'])
@section('runright', $r['training'])
@section('controls') <span class="note">{{ $r['training'] }} · {{ $who }}</span> @endsection

@section('css')
    @font-face { font-family: "Noto Sans Bengali"; font-weight: 400; src: url("{{ asset('fonts/NotoSansBengali-400.ttf') }}") format("truetype"); }
    @font-face { font-family: "Noto Sans Bengali"; font-weight: 700; src: url("{{ asset('fonts/NotoSansBengali-700.ttf') }}") format("truetype"); }
    body { font-family: "Liberation Sans", Arial, "Noto Sans Bengali", sans-serif; }
@endsection

@section('body')
@include('print._head', ['title' => 'Training report: ' . $who])
<table class="meta"><tr><td><b>Training:</b> {{ $r['training'] }}</td><td><b>Received:</b> {{ count($r['received']) }}</td><td><b>Not received:</b> {{ count($r['missing']) }}</td><td><b>Date:</b> {{ now('Asia/Dhaka')->format('d M Y') }}</td></tr></table>

<h2 class="sec">Received</h2>
<table class="tab"><thead><tr><th>#</th><th>ID</th><th class="left">Name</th><th class="left">Designation</th><th>Organizer</th><th>Completed</th><th>Master trainer</th></tr></thead>
    <tbody>@forelse ($r['received'] as $i => $p)<tr><td>{{ $i + 1 }}</td><td class="id">{{ $p['uid'] }}</td><td class="left">{{ $p['name'] }}</td><td class="left">{{ $p['designation'] }}</td><td>{{ $p['organizer'] }}</td><td>{{ \Illuminate\Support\Carbon::parse($p['ends_on'])->format('d M Y') }}</td><td>{{ $p['master'] ? 'Yes' : '' }}</td></tr>@empty<tr><td colspan="7">Nobody yet.</td></tr>@endforelse</tbody></table>

<h2 class="sec">Not received</h2>
<table class="tab"><thead><tr><th>#</th><th>ID</th><th class="left">Name</th><th class="left">Designation</th><th>Mobile</th></tr></thead>
    <tbody>@forelse ($r['missing'] as $i => $p)<tr><td>{{ $i + 1 }}</td><td class="id">{{ $p['uid'] }}</td><td class="left">{{ $p['name'] }}</td><td class="left">{{ $p['designation'] }}</td><td>{{ $p['phone'] }}</td></tr>@empty<tr><td colspan="5">Everyone has received it.</td></tr>@endforelse</tbody></table>
<div class="signs"><div>Prepared by</div><div>Head of institution</div></div>
@endsection

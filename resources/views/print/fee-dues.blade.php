@extends('print.layout')

@section('title', 'Due list · ' . $who)
@section('doc', 'Student due list')
@section('runleft', $school['name'])
@section('runright', $who . ' · ' . $session)
@section('controls') <span class="note">{{ $who }} · {{ $session }}</span> @endsection

@section('css')
    @font-face { font-family: "Noto Sans Bengali"; font-weight: 400; src: url("{{ asset('fonts/NotoSansBengali-400.ttf') }}") format("truetype"); }
    @font-face { font-family: "Noto Sans Bengali"; font-weight: 700; src: url("{{ asset('fonts/NotoSansBengali-700.ttf') }}") format("truetype"); }
    body { font-family: "Liberation Sans", Arial, "Noto Sans Bengali", sans-serif; }
    .tab td.num { text-align: right; }
@endsection

@section('body')
@include('print._head', ['title' => 'Student due list' . ($overdue ? ' (overdue)' : '')])
<table class="meta"><tr><td><b>Class:</b> {{ $who }}</td><td><b>Session:</b> {{ $session }}</td><td><b>Students:</b> {{ count($rows) }}</td><td><b>Date:</b> {{ now('Asia/Dhaka')->format('d M Y') }}</td></tr></table>
<table class="tab"><thead><tr><th>#</th><th>Class</th><th>Roll</th><th>ID</th><th class="left">Name</th><th>Mobile</th><th>Items</th><th>Overdue</th><th>Total due</th><th>Late fee today</th><th>Advance</th></tr></thead>
    <tbody>@forelse ($rows as $i => $r)<tr><td>{{ $i + 1 }}</td><td>{{ $r['class'] }}</td><td>{{ $r['roll'] }}</td><td class="id">{{ $r['code'] }}</td><td class="left">{{ $r['name'] }}</td><td>{{ $r['phone'] }}</td><td>{{ $r['items'] }}</td><td class="num">{{ $r['overdue'] }}</td><td class="num"><b>{{ $r['due'] }}</b></td><td class="num">{{ $r['late'] }}</td><td class="num">{{ $r['advance'] }}</td></tr>@empty<tr><td colspan="11">Nothing is due.</td></tr>@endforelse
    @if (count($rows))<tr><td colspan="7"><b>Total</b></td><td class="num"><b>{{ $totals['overdue'] }}</b></td><td class="num"><b>{{ $totals['due'] }}</b></td><td class="num"><b>{{ $totals['late'] }}</b></td><td class="num"><b>{{ $totals['advance'] }}</b></td></tr>@endif</tbody></table>
<div class="signs"><div>Prepared by</div><div>Accountant</div><div>Head of institution</div></div>
@endsection

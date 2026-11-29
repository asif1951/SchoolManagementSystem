@extends('print.layout')

@section('title', 'Student ledger · ' . $s['name'])
@section('doc', 'Student ledger')
@section('runleft', $school['name'])
@section('runright', $s['name'] . ' · ' . $s['code'])
@section('controls') <span class="note">{{ $s['name'] }} · {{ $s['code'] }}</span> @endsection

@section('css')
    @font-face { font-family: "Noto Sans Bengali"; font-weight: 400; src: url("{{ asset('fonts/NotoSansBengali-400.ttf') }}") format("truetype"); }
    @font-face { font-family: "Noto Sans Bengali"; font-weight: 700; src: url("{{ asset('fonts/NotoSansBengali-700.ttf') }}") format("truetype"); }
    body { font-family: "Liberation Sans", Arial, "Noto Sans Bengali", sans-serif; }
    .tab td.num { text-align: right; }
    .tab tr.void td { text-decoration: line-through; color: #777; }
@endsection

@section('body')
@include('print._head', ['title' => 'Student fee statement'])
<table class="meta"><tr><td><b>Name:</b> {{ $s['name'] }}</td><td><b>ID:</b> {{ $s['code'] }}</td><td><b>Class:</b> {{ $s['class'] }}, roll {{ $s['roll'] }}</td><td><b>Date:</b> {{ now('Asia/Dhaka')->format('d M Y') }}</td></tr></table>
<table class="tab"><thead><tr><th>Date</th><th class="left">Particulars</th><th>Reference</th><th>Charged</th><th>Paid / reduced</th><th>Balance</th></tr></thead>
    <tbody>@forelse ($statement['rows'] as $r)<tr class="{{ $r['void'] ? 'void' : '' }}"><td>{{ \Illuminate\Support\Carbon::parse($r['date'])->format('d M Y') }}</td><td class="left">{{ $r['text'] }}</td><td class="id">{{ $r['ref'] }}</td><td class="num">{{ $r['charge'] }}</td><td class="num">{{ $r['credit'] }}</td><td class="num">{{ $r['balance'] }}</td></tr>@empty<tr><td colspan="6">Nothing yet.</td></tr>@endforelse
    <tr><td colspan="3"><b>Total</b></td><td class="num"><b>{{ $statement['charge'] }}</b></td><td class="num"><b>{{ $statement['credit'] }}</b></td><td class="num"><b>{{ $statement['balance'] }}</b></td></tr></tbody></table>
<p><small>A negative balance is advance money held for the student.</small></p>
<div class="signs"><div>Accountant</div><div>Head of institution</div></div>
@endsection

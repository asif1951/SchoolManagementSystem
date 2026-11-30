@extends('print.layout')

@section('title', 'Final settlement · ' . $e->name_en)
@section('doc', 'Final settlement')
@section('runleft', $school['name'])
@section('runright', $e->name_en)
@section('controls') <span class="note">{{ $e->name_en }} · {{ $e->uid }}</span> @endsection

@section('css')
    @font-face { font-family: "Noto Sans Bengali"; font-weight: 400; src: url("{{ asset('fonts/NotoSansBengali-400.ttf') }}") format("truetype"); }
    @font-face { font-family: "Noto Sans Bengali"; font-weight: 700; src: url("{{ asset('fonts/NotoSansBengali-700.ttf') }}") format("truetype"); }
    body { font-family: "Liberation Sans", Arial, "Noto Sans Bengali", sans-serif; }
    .tab td.num { text-align: right; }
@endsection

@section('body')
@include('print._head', ['title' => 'Final settlement'])
<table class="meta"><tr><td><b>Name:</b> {{ $e->name_en }}</td><td><b>ID:</b> {{ $e->uid }}</td><td><b>Designation:</b> {{ $e->designation?->name }}</td></tr>
    <tr><td><b>Status:</b> {{ ucfirst($e->status) }}</td><td><b>Left on:</b> {{ $e->left_on?->format('d M Y') }}</td><td><b>Date:</b> {{ now('Asia/Dhaka')->format('d M Y') }}</td></tr></table>

<h2 class="sec">Salary approved and not yet paid</h2>
<table class="tab"><thead><tr><th class="left">Salary sheet</th><th>Net</th><th>Paid</th><th>Due</th></tr></thead>
    <tbody>@forelse ($s['salary'] as $r)<tr><td class="left">{{ $r['title'] }}</td><td class="num">{{ $r['net'] }}</td><td class="num">{{ $r['paid'] }}</td><td class="num">{{ $r['due'] }}</td></tr>@empty<tr><td colspan="4">None.</td></tr>@endforelse
    <tr><td class="left" colspan="3"><b>Total owed by the school</b></td><td class="num"><b>{{ $s['salary_due'] }}</b></td></tr></tbody></table>

<h2 class="sec">Advances and loans not yet repaid</h2>
<table class="tab"><thead><tr><th class="left">Advance or loan</th><th>Given</th><th>Amount</th><th>Balance</th></tr></thead>
    <tbody>@forelse ($s['loans'] as $l)<tr><td class="left">{{ ucfirst($l['type']) }}: {{ $l['reason'] }}</td><td>{{ $l['date'] }}</td><td class="num">{{ $l['amount'] }}</td><td class="num">{{ $l['balance'] }}</td></tr>@empty<tr><td colspan="4">None.</td></tr>@endforelse
    <tr><td class="left" colspan="3"><b>Total owed to the school</b></td><td class="num"><b>{{ $s['loan_due'] }}</b></td></tr></tbody></table>

<table class="meta"><tr><td><b>{{ str_starts_with($s['net'], '-') ? 'Net payable by the employee to the school' : 'Net payable by the school to the employee' }}:</b> Tk {{ ltrim($s['net'], '-') }}</td></tr><tr><td>{{ $words }}</td></tr></table>
@if (count($s['waiting']))<p><small>Not yet approved and not counted: {{ collect($s['waiting'])->implode('; ') }}.</small></p>@endif
<div class="signs"><div>Employee</div><div>Accountant</div><div>Head of institution</div></div>
@endsection

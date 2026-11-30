@extends('print.layout')

@section('title', 'Bank advice · ' . $month)
@section('doc', 'Bank advice')
@section('runleft', $school['name'])
@section('runright', 'Salary ' . $month)
@section('controls') <span class="note">{{ $sheet->title }} · {{ $rows->count() }} account(s){{ $without->count() ? ' · no bank account: ' . $without->implode(', ') : '' }}</span> @endsection

@section('css')
    @font-face { font-family: "Noto Sans Bengali"; font-weight: 400; src: url("{{ asset('fonts/NotoSansBengali-400.ttf') }}") format("truetype"); }
    @font-face { font-family: "Noto Sans Bengali"; font-weight: 700; src: url("{{ asset('fonts/NotoSansBengali-700.ttf') }}") format("truetype"); }
    body { font-family: "Liberation Sans", Arial, "Noto Sans Bengali", sans-serif; }
    .tab td.num { text-align: right; }
@endsection

@section('body')
@include('print._head', ['title' => 'Salary bank advice for ' . $month])
<p>To: The Manager,<br><br>Please debit our account and credit the accounts below with the salary for {{ $month }}.</p>
<table class="tab"><thead><tr><th>#</th><th class="left">Account name</th><th class="left">Bank and branch</th><th>Account number</th><th>Taka</th></tr></thead>
    <tbody>@forelse ($rows as $n => $i)<tr><td>{{ $n + 1 }}</td><td class="left">{{ $i->bank_account_name ?: $i->name }}</td><td class="left">{{ $i->bank_name }} {{ $i->bank_branch }}</td><td class="id">{{ $i->bank_account_no }}</td><td class="num">{{ $i->send }}</td></tr>@empty<tr><td colspan="5">Nobody on this sheet has a bank account to be credited.</td></tr>@endforelse
    <tr><td colspan="4"><b>Total</b></td><td class="num"><b>{{ $total }}</b></td></tr></tbody></table>
<p>{{ $words }}</p>
<div class="signs"><div>Accountant</div><div>Head of institution</div><div>President</div></div>
@endsection

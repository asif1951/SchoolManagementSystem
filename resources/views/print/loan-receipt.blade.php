@extends('print.layout')

@section('title', 'Receipt · ' . $r->receipt_no)
@section('doc', 'Repayment receipt')
@section('runleft', $school['name'])
@section('runright', $r->receipt_no)
@section('controls') <span class="note">{{ $r->receipt_no }} · {{ $e->name_en }}</span> @endsection

@section('css')
    @font-face { font-family: "Noto Sans Bengali"; font-weight: 400; src: url("{{ asset('fonts/NotoSansBengali-400.ttf') }}") format("truetype"); }
    @font-face { font-family: "Noto Sans Bengali"; font-weight: 700; src: url("{{ asset('fonts/NotoSansBengali-700.ttf') }}") format("truetype"); }
    body { font-family: "Liberation Sans", Arial, "Noto Sans Bengali", sans-serif; }
    .tab td.num { text-align: right; }
    .void { text-align: center; color: #b00; font-weight: 700; letter-spacing: 3px; }
@endsection

@section('body')
@include('print._head', ['title' => ucfirst($loan->type) . ' repayment receipt'])
@if ($r->reversed_at)<p class="void">CANCELLED</p>@endif
<table class="meta"><tr><td><b>Receipt:</b> {{ $r->receipt_no }}</td><td><b>Date:</b> {{ \Illuminate\Support\Carbon::parse($r->date)->format('d M Y') }}</td></tr>
    <tr><td><b>Received from:</b> {{ $e->name_en }} ({{ $e->uid }})</td><td><b>Designation:</b> {{ $e->designation?->name }}</td></tr></table>
<table class="tab"><tbody>
    <tr><td class="left">{{ ucfirst($loan->type) }} of {{ $loan->approved_on }}: {{ $loan->reason }}</td><td class="num">{{ $loan->amount }}</td></tr>
    <tr><td class="left"><b>Received now</b> by {{ $method }} {{ $r->reference }}</td><td class="num"><b>{{ $r->amount }}</b></td></tr>
    <tr><td class="left">Balance after this payment</td><td class="num">{{ $r->balance_after }}</td></tr>
</tbody></table>
<p>{{ $words }}</p>
<div class="signs"><div>Paid by</div><div>Received by ({{ $by }})</div></div>
@endsection

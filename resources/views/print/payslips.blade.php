@extends('print.layout')

@section('title', 'Payslips · ' . $month)
@section('doc', 'Payslip')
@section('runleft', $school['name'])
@section('runright', $month)
@section('controls') <span class="note">{{ $sheet->title }} · {{ $items->count() }} payslip(s){{ $sheet->status === 'approved' ? '' : ' · NOT APPROVED' }}</span> @endsection

@section('css')
    @font-face { font-family: "Noto Sans Bengali"; font-weight: 400; src: url("{{ asset('fonts/NotoSansBengali-400.ttf') }}") format("truetype"); }
    @font-face { font-family: "Noto Sans Bengali"; font-weight: 700; src: url("{{ asset('fonts/NotoSansBengali-700.ttf') }}") format("truetype"); }
    body { font-family: "Liberation Sans", Arial, "Noto Sans Bengali", sans-serif; }
    .tab td.num { text-align: right; }
    .slip + .slip { break-before: page; margin-top: 24px; }
    .pair { display: flex; gap: 10px; align-items: flex-start; } .pair > table { flex: 1; }
    .draft { text-align: center; color: #b00; font-weight: 700; letter-spacing: 3px; }
@endsection

@section('body')
@foreach ($items as $i)
<div class="slip">
    @include('print._head', ['title' => 'Payslip for ' . $month])
    @if ($sheet->status !== 'approved')<p class="draft">NOT APPROVED</p>@endif
    <table class="meta"><tr><td><b>Name:</b> {{ $i->name }}</td><td><b>ID:</b> {{ $i->uid }}</td><td><b>Designation:</b> {{ $i->designation }}</td></tr>
        <tr><td><b>Bank:</b> {{ $i->bank_name }} {{ $i->bank_branch }}</td><td><b>Account:</b> {{ $i->bank_account_no }}</td><td><b>MPO index:</b> {{ $i->mpo_index }}</td></tr></table>
    <div class="pair">
        <table class="tab"><thead><tr><th class="left">Earnings</th><th>Taka</th></tr></thead><tbody>
            <tr><td class="left">Basic salary</td><td class="num">{{ $i->basic }}</td></tr>
            @foreach ($i->detail['allowances'] as $a)<tr><td class="left">{{ $a['name'] }}</td><td class="num">{{ $a['amount'] }}</td></tr>@endforeach
            <tr><td class="left"><b>Total</b></td><td class="num"><b>{{ number_format($i->basic + $i->allowances, 2, '.', '') }}</b></td></tr></tbody></table>
        <table class="tab"><thead><tr><th class="left">Deductions</th><th>Taka</th></tr></thead><tbody>
            @if ($i->leave_deduction > 0)<tr><td class="left">Unpaid leave ({{ $i->unpaid_days + 0 }} day(s))</td><td class="num">{{ $i->leave_deduction }}</td></tr>@endif
            @foreach ($i->detail['deductions'] as $d)<tr><td class="left">{{ $d['name'] }}</td><td class="num">{{ $d['amount'] }}</td></tr>@endforeach
            @foreach ($i->detail['loans'] as $l)<tr><td class="left">{{ ucfirst($l['type']) }} installment</td><td class="num">{{ $l['amount'] }}</td></tr>@endforeach
            <tr><td class="left"><b>Total</b></td><td class="num"><b>{{ number_format($i->leave_deduction + $i->deductions + $i->advance_deduction, 2, '.', '') }}</b></td></tr></tbody></table>
    </div>
    <table class="meta"><tr><td><b>Net payable by the school:</b> Tk {{ $i->net }}</td><td><b>Paid:</b> Tk {{ $i->paid }}</td></tr><tr><td colspan="2">{{ $words[$i->id] }}</td></tr></table>
    @if ($i->mpo_amount > 0)<p><small>Government (MPO) portion, for information only and not paid by the school: Tk {{ $i->mpo_amount }}</small></p>@endif
    <div class="signs"><div>Received by</div><div>Accountant</div><div>Head of institution</div></div>
</div>
@endforeach
@endsection

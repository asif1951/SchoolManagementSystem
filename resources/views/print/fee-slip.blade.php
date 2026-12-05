@php
    $money = fn (int $paisa) => number_format($paisa / 100, 2);
    $day = fn (string $d) => \Illuminate\Support\Carbon::parse($d)->format('d M Y');
@endphp
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Due fee slip — {{ $title }}</title>
<style>
    /* one student on one A4 landscape page, the chosen copies side by side to be cut apart */
    @page { size: A4 landscape; margin: 7mm; }
    * { box-sizing: border-box; }
    html, body { margin: 0; padding: 0; }
    body { font-family: "Liberation Sans", Arial, Helvetica, sans-serif; font-size: 8.5pt; line-height: 1.3; color: #000; background: #dcdcdc; }
    .toolbar { position: sticky; top: 0; z-index: 5; display: flex; flex-wrap: wrap; gap: 12px; align-items: center; padding: 8px 14px; background: #f4f4f4; border-bottom: 1px solid #999; font-size: 13px; }
    .toolbar select, .toolbar button { font: inherit; padding: 4px 10px; border: 1px solid #555; background: #fff; }
    .toolbar button { cursor: pointer; }
    .toolbar .spacer { flex: 1; }
    .empty { margin: 30px auto; max-width: 500px; padding: 20px; background: #fff; text-align: center; font-size: 11pt; }
    .page { display: flex; width: 297mm; min-height: 208mm; margin: 14px auto; padding: 7mm; background: #fff; box-shadow: 0 0 5px rgba(0,0,0,.35); }
    .copy { flex: 0 0 {{ count($copies) > 2 ? '33.333%' : '50%' }}; min-width: 0; display: flex; flex-direction: column; padding: 0 3.5mm; }
    @if (count($copies) === 1) .page { justify-content: center; } @endif
    @if (count($copies) < 3) .copy { font-size: 10pt; padding: 0 6mm; } .copy .school b { font-size: 13pt; } .copy .school span, .copy .words, .copy .bank, .copy .note, .copy .signs { font-size: 8.5pt; } @endif
    .copy + .copy { border-left: .6pt dashed #555; }
    .school { display: flex; align-items: center; justify-content: center; gap: 2mm; text-align: center; }
    .school img { max-height: 13mm; max-width: 13mm; }
    .school b { display: block; font-size: 10.5pt; text-transform: uppercase; }
    .school span { display: block; font-size: 7pt; }
    .title { display: flex; justify-content: space-between; margin: 2mm 0; padding: 1mm 1.5mm; border: .6pt solid #000; background: #ececec; font-weight: 700; text-transform: uppercase; }
    table { width: 100%; border-collapse: collapse; }
    td, th { border: .4pt solid #000; padding: .9mm 1.4mm; vertical-align: top; text-align: left; }
    td.k { width: 24mm; font-weight: 700; }
    .fees { margin-top: 2mm; }
    .fees th { background: #ececec; }
    .num { text-align: right; white-space: nowrap; }
    .total td { font-weight: 700; font-size: 10pt; background: #ececec; }
    .words { margin: 1.5mm 0 0; font-size: 7.5pt; }
    .bank { margin-top: 2mm; padding: 1.5mm; border: .4pt solid #000; font-size: 7.5pt; }
    .note { margin: 1.5mm 0 0; font-size: 7pt; }
    .signs { display: flex; gap: 5mm; margin-top: auto; padding-top: 12mm; font-size: 7.5pt; }
    .signs div { flex: 1; border-top: .5pt solid #000; padding-top: 1mm; text-align: center; }
    .signs small { display: block; }
    table.id td.k { width: 22mm; }
    @media screen and (max-width: 800px) { .page { zoom: .45; } }
    @media print {
        body { background: #fff; }
        .toolbar, .empty-hide { display: none; }
        .page { width: auto; min-height: 194mm; margin: 0; padding: 0; box-shadow: none; break-after: page; page-break-after: always; }
        .page:last-of-type { break-after: auto; page-break-after: auto; }
    }
</style>
</head>
<body>

<form class="toolbar" method="get">
    <strong>Due fee slip — {{ $title }} ({{ $slips->count() }})</strong>
    @foreach ($keep as $name => $value)
        @foreach ((array) $value as $item)
            <input type="hidden" name="{{ is_array($value) ? $name . '[]' : $name }}" value="{{ $item }}">
        @endforeach
    @endforeach
    @foreach ($labels as $key => $label)
        <label><input type="checkbox" name="copies[]" value="{{ $key }}" @checked(in_array($key, $copies)) onchange="this.form.submit()"> {{ $label }}</label>
    @endforeach
    <label>Show
        <select name="view" onchange="this.form.submit()">
            <option value="head" @selected($byHead)>Total of each fee head</option>
            <option value="month" @selected(! $byHead)>Month by month</option>
        </select>
    </label>
    @if ($banks->isNotEmpty())
        <label>Bank account
            <select name="bank" onchange="this.form.submit()">
                @foreach ($banks as $b)
                    <option value="{{ $b->id }}" @selected($bank?->id === $b->id)>{{ $b->name }}</option>
                @endforeach
            </select>
        </label>
    @else
        <span>No bank account yet: add it under Accounts to print it on the slip.</span>
    @endif
    <span class="spacer"></span>
    <button type="button" onclick="window.print()">Print / Save as PDF</button>
</form>

@forelse ($slips as $s)
    <div class="page">
        @foreach ($copies as $copy)
            <section class="copy">
                <div class="school">
                    @if ($school['logo'])<img src="{{ asset('storage/' . ltrim($school['logo'], '/')) }}" alt="">@endif
                    <div>
                        <b>{{ $school['name'] }}</b>
                        @if ($school['address'])<span>{{ $school['address'] }}</span>@endif
                        @if ($school['phone'] || $school['email'])<span>@if ($school['phone'])Phone: {{ $school['phone'] }}@endif @if ($school['email']) · {{ $school['email'] }}@endif</span>@endif
                    </div>
                </div>
                <div class="title"><span>Due Fee Slip · বকেয়া রশিদ</span><span>{{ $labels[$copy] }}</span></div>
                <table class="id">
                    <tr><td class="k">Slip no.</td><td colspan="3">{{ $s['number'] }}</td></tr>
                    <tr><td class="k">Date</td><td colspan="3">{{ $date }}</td></tr>
                    <tr><td class="k">Name</td><td colspan="3"><b>{{ $s['name'] }}</b></td></tr>
                    <tr><td class="k">Student ID</td><td colspan="3">{{ $s['code'] }}</td></tr>
                    <tr><td class="k">Class</td><td>{{ $s['class'] }}</td><td class="k">Section</td><td>{{ $s['section'] ?: '—' }}</td></tr>
                    <tr><td class="k">Roll</td><td>{{ $s['roll'] }}</td><td class="k">Session</td><td>{{ $s['session'] }}</td></tr>
                    @if ($s['guardian'])<tr><td class="k">Guardian</td><td colspan="3">{{ $s['guardian'] }}</td></tr>@endif
                </table>
                <table class="fees">
                    <tr><th>Due under</th><th>Period</th><th class="num">Taka</th></tr>
                    @foreach ($s['lines'] as $line)
                        <tr><td>{{ $line['label'] }}</td><td>{{ $line['period'] }}</td><td class="num">{{ $money($line['amount']) }}</td></tr>
                    @endforeach
                    @if ($s['late'])<tr><td colspan="2">Late fee (as of {{ $date }})</td><td class="num">{{ $money($s['late']) }}</td></tr>@endif
                    <tr class="total"><td colspan="2">Total due · মোট বকেয়া</td><td class="num">{{ $money($s['total']) }}</td></tr>
                </table>
                <p class="words">In words: <b>{{ $s['words'] }}</b></p>
                <p class="words">Last date: <b>{{ $s['due_date'] ? $day($s['due_date']) : 'Payable immediately' }}</b>@if ($s['overdue'] && $s['due_date']) (includes overdue fees)@endif</p>
                @if ($bank)
                    <div class="bank">
                        <b>Deposit to:</b> {{ $bank->bank_name ?: $bank->name }}@if ($bank->branch), {{ $bank->branch }}@endif<br>
                        @if ($bank->account_name)A/C name: {{ $bank->account_name }}<br>@endif
                        @if ($bank->account_number)A/C no: <b>{{ $bank->account_number }}</b>@endif
                        @if ($bank->routing_number) · Routing: {{ $bank->routing_number }}@endif
                    </div>
                @endif
                <p class="note">This slip shows what is due; it is not proof of payment. A late fee may be added after the last date.</p>
                <div class="signs">
                    <div>Depositor</div>
                    @if ($copy === 'bank')<div>Bank officer &amp; seal</div>@endif
                    <div>Collector's signature · আদায়কারী<small>{{ $collector }}</small></div>
                </div>
            </section>
        @endforeach
    </div>
@empty
    <div class="empty">Nothing is due, so there is no slip to print. If this month's fee is missing, raise it under Fee Generation or switch on automatic entry there.</div>
@endforelse

</body>
</html>

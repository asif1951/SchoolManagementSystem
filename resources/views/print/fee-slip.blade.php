@php
    // whole taka as "300", anything with paisa as "300.50"
    $money = fn (int $paisa) => number_format($paisa / 100, $paisa % 100 ? 2 : 0);
    $day = fn (string $d) => \Illuminate\Support\Carbon::parse($d)->format('d/m/Y');
    // "January 2027" reads "January, 2027"
    $month = function (array $periods) {
        $list = array_map(fn ($p) => preg_replace('/^([A-Za-z]+) (\d{4})$/', '$1, $2', $p), $periods);

        return count($list) > 3 ? $list[0] . ' – ' . end($list) : implode('; ', $list);
    };
    $shown = array_values(array_intersect(array_keys($labels), $copies));
@endphp
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Due fee slip — {{ $title }}</title>
<style>
    /* the same memo as the money receipt: A4 lying down, one student to a page, the copies side by side */
    @page { size: A4 landscape; margin: 7mm; }
    * { box-sizing: border-box; }
    html, body { margin: 0; padding: 0; }
    body { font: 13px/1.3 Arial, Helvetica, "Noto Sans Bengali", sans-serif; color: #111; background: #dcdcdc; }
    .toolbar { position: sticky; top: 0; z-index: 5; display: flex; flex-wrap: wrap; gap: 12px; align-items: center; padding: 8px 14px; background: #f4f4f4; border-bottom: 1px solid #999; }
    .toolbar select, .toolbar button { font: inherit; padding: 4px 10px; border: 1px solid #555; background: #fff; }
    .toolbar button { cursor: pointer; }
    .toolbar .spacer { flex: 1; }
    .empty { margin: 30px auto; max-width: 500px; padding: 20px; background: #fff; text-align: center; }
    .page { display: flex; width: 297mm; min-height: 210mm; margin: 14px auto; padding: 10mm; background: #fff; box-shadow: 0 0 5px rgba(0,0,0,.35); }
    .copy { flex: 1 1 0; min-width: 0; max-width: 50%; padding: 0 8mm; }
    .copy:first-child { padding-left: 0; }
    .copy:last-child:not(:first-child) { padding-right: 0; }
    .copy + .copy { border-left: 2px dotted #bbb; }
    p { margin: 0; }
    header { position: relative; min-height: 62px; margin-bottom: 8px; padding: 0 64px; text-align: center; font-family: "Times New Roman", Georgia, "Noto Serif Bengali", serif; font-weight: 700; }
    .logo { position: absolute; top: 6px; left: 0; display: flex; align-items: center; justify-content: center; width: 58px; height: 58px; overflow: hidden; border: 1px solid #999; border-radius: 50%; color: #888; font: 400 11px Arial, sans-serif; }
    .logo img { width: 100%; height: 100%; object-fit: contain; }
    h1 { margin: 0; font: inherit; font-size: 22px; line-height: 1.2; }
    .doc { font-size: 17px; line-height: 1.35; }
    .which { font-size: 15px; line-height: 1.35; }
    .body { border: 1px solid #999; }
    .row { display: flex; border-bottom: 1px solid #999; }
    .row > span { min-width: 0; padding: 2px 6px; font-size: 11px; overflow-wrap: anywhere; }
    .row > span + span { border-left: 1px solid #999; }
    table { width: 100%; border-collapse: collapse; table-layout: fixed; }
    .c-sl, .c-tk { width: 13%; }
    th, td { border: solid #999; border-width: 0 0 1px; padding: 1.5px 7px; text-align: left; font-weight: 400; overflow-wrap: anywhere; }
    th + th, td + td { border-left-width: 1px; }
    thead th, .words > span:first-child { background: #e6e6e6; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    th.sl, td.sl { text-align: center; }
    th.tk, td.tk { text-align: right; }
    .totals { display: flex; align-items: center; justify-content: space-between; border-bottom: 1px solid #999; }
    .due { display: flex; flex-direction: column; width: 21%; margin-left: 17%; border: 1px solid #999; text-align: center; }
    .due span { padding: 1px 4px; }
    .due span + span { border-top: 1px solid #999; }
    .sums { flex: 1; }
    .sums > div { display: flex; justify-content: flex-end; }
    .sums span:first-child { padding: 1px 8px; white-space: nowrap; }
    /* the figures stand under the Tk column */
    .sums span:last-child { flex: 0 0 34.2%; max-width: 62px; padding: 1px 7px; border-left: 1px solid #999; border-bottom: 1px solid #999; text-align: right; }
    .sums > div:last-child span:last-child { border-bottom: 0; }
    .sums .strong { font-weight: 700; }
    .words { display: flex; }
    .words > span { padding: 3px 8px; }
    .words > span:first-child { flex: 0 0 25%; border-right: 1px solid #999; }
    .note { margin-top: 4px; color: #444; font-size: 10px; }
    footer { padding-top: 8mm; }
    .signs { display: flex; justify-content: space-between; padding: 0 16px; font-family: "Times New Roman", Georgia, serif; font-weight: 700; }
    .by { margin-top: 4mm; color: #666; font-size: 11px; text-align: center; }
    /* many fee heads: tighter rows keep the copies on the one page */
    .long th, .long td { padding-block: 0; font-size: 10px; line-height: 1.2; }
    .long .sums span { padding-block: 0; font-size: 12px; }
    .long footer { padding-top: 7mm; }
    .long .by { margin-top: 2mm; }
    /* three copies share the width */
    .three .copy { max-width: none; padding: 0 3mm; font-size: 11px; }
    .three .copy:first-child { padding-left: 0; }
    .three .copy:last-child { padding-right: 0; }
    .three header { padding: 0 40px; }
    .three .logo { width: 36px; height: 36px; }
    .three h1 { font-size: 15px; }
    .three .doc, .three .which { font-size: 12px; }
    .three .row > span { padding: 1px 3px; font-size: 9px; }
    .three .signs { padding: 0; font-size: 10px; }
    @media screen and (max-width: 800px) { .page { zoom: .45; } }
    @media print {
        body { background: #fff; }
        .toolbar, .empty-hide { display: none; }
        .page { width: auto; min-height: 0; margin: 0; padding: 0 3mm; box-shadow: none; break-after: page; page-break-after: always; }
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
    @php
        if ($byHead) {
            // every fee head of the school, with what is owed under it
            $rows = array_fill_keys($heads, 0);
            foreach ($s['lines'] as $line) {
                $rows[$line['label']] = ($rows[$line['label']] ?? 0) + $line['amount'];
            }
            $lines = collect($rows)->map(fn ($amount, $name) => [$name, $amount])->values();
        } else {
            $lines = collect($s['lines'])->map(fn ($l) => [trim($l['label'] . ' (' . $l['period'] . ')'), $l['amount']]);
        }
    @endphp
    <div class="page {{ count($shown) > 2 ? 'three' : '' }}">
        @foreach ($shown as $copy)
            <section class="copy {{ $lines->count() > 16 ? 'long' : '' }}">
                <header>
                    <span class="logo">@if ($school['logo'])<img src="{{ asset('storage/' . ltrim($school['logo'], '/')) }}" alt="">@else LOGO @endif</span>
                    <h1>{{ $school['name'] }}</h1>
                    <p class="doc">Student Fees Memo</p>
                    <p class="which">{{ $labels[$copy] }}</p>
                </header>

                <div class="body">
                    {{-- no money has been taken, so there is no transaction number --}}
                    <div class="row"><span style="width:25%">Transaction No :</span><span style="width:50%">Memo No : {{ $s['number'] }}</span><span style="width:25%">Date : {{ $date }}</span></div>
                    <div class="row"><span style="width:47%">Name : {{ $s['name'] }}</span><span style="width:40%">Student ID : {{ $s['code'] }}</span><span style="width:13%">Roll : {{ $s['roll'] }}</span></div>
                    <div class="row"><span style="width:37%">Class : {{ $s['class'] }}</span><span style="width:21%">Section : {{ $s['section'] }}</span><span style="width:42%">Month : {{ $month($s['periods']) }}</span></div>

                    <table>
                        <colgroup><col class="c-sl"><col><col class="c-tk"></colgroup>
                        <thead><tr><th class="sl">SL No</th><th>Particular</th><th class="tk">Tk</th></tr></thead>
                        <tbody>
                            @foreach ($lines as [$name, $amount])
                                <tr><td class="sl">{{ $loop->iteration }}</td><td>{{ $name }}</td><td class="tk">{{ $money($amount) }}</td></tr>
                            @endforeach
                        </tbody>
                    </table>

                    <div class="totals">
                        <div class="due"><span>Total Due</span><span>{{ $money($s['total']) }}</span></div>
                        <div class="sums">
                            <div><span>Total Fee</span><span class="strong">{{ $money($s['total'] - $s['late']) }}</span></div>
                            <div><span>Absent Fine</span><span>0</span></div>
                            <div><span>Late Fine</span><span>{{ $money($s['late']) }}</span></div>
                            <div><span>Gross Total</span><span class="strong">{{ $money($s['total']) }}</span></div>
                            <div><span>Remission</span><span>0</span></div>
                            <div><span>Total Received</span><span class="strong">0</span></div>
                        </div>
                    </div>

                    <div class="words"><span>In Words</span><span>{{ preg_replace(['/^Taka /', '/ Only$/'], '', $s['words']) }} Taka</span></div>
                </div>

                <p class="note">Due slip, not proof of payment. Last date: {{ $s['due_date'] ? $day($s['due_date']) : 'payable immediately' }}.</p>
                @if ($bank)
                    <p class="note">Deposit to: {{ $bank->bank_name ?: $bank->name }}@if ($bank->branch), {{ $bank->branch }}@endif @if ($bank->account_name) · A/C name: {{ $bank->account_name }}@endif @if ($bank->account_number) · A/C no: <b>{{ $bank->account_number }}</b>@endif @if ($bank->routing_number) · Routing: {{ $bank->routing_number }}@endif</p>
                @endif

                <footer>
                    <div class="signs">
                        <span>Student's Signature</span>
                        @if ($copy === 'bank')<span>Bank officer &amp; seal</span>@endif
                        <span>Official's Signature</span>
                    </div>
                    <p class="by">Generated By : SoftNiiq</p>
                </footer>
            </section>
        @endforeach
    </div>
@empty
    <div class="empty">Nothing is due, so there is no slip to print. If this month's fee is missing, raise it under Fee Generation or switch on automatic entry there.</div>
@endforelse

</body>
</html>

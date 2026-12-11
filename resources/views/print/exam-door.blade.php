@extends('print.layout')

@section('title', 'Room seat list · ' . $exam->name)
@section('doc', 'Room seat list (for the door)')
@section('runleft', $school['name'])
@section('runright', $exam->name . ' ' . $exam->academic_year)
@section('controls') <span class="note">{{ $exam->name }} · {{ $exam->academic_year }} · {{ $rooms->count() }} {{ $rooms->count() === 1 ? 'room' : 'rooms' }}, one page each</span> @endsection

@section('css')
    @font-face { font-family: "Noto Sans Bengali"; font-weight: 400; src: url("{{ asset('fonts/NotoSansBengali-400.ttf') }}") format("truetype"); }
    @font-face { font-family: "Noto Sans Bengali"; font-weight: 700; src: url("{{ asset('fonts/NotoSansBengali-700.ttf') }}") format("truetype"); }
    body { font-family: "Liberation Sans", Arial, "Noto Sans Bengali", sans-serif; }
    .roombox { margin: 2mm 0 3mm; padding: 3mm 0; text-align: center; border: 1.2pt solid var(--frame); border-radius: 3mm; }
    .roombox small { display: block; font-size: 9pt; letter-spacing: .2em; text-transform: uppercase; color: #333; }
    .roombox b { display: block; font-size: 34pt; line-height: 1.15; }
    .chips { text-align: center; margin-bottom: 3mm; font-size: 9.5pt; }
    .chips span { display: inline-block; margin: 0 1.5mm 1mm; padding: .6mm 3mm; border: .6pt solid #000; border-radius: 3mm; font-weight: 700; }
    .cols { display: flex; gap: 4mm; align-items: flex-start; }
    .cols > table { flex: 1; }
    table.list { width: 100%; font-size: 10pt; }
    table.list th, table.list td { border: .4pt solid #000; padding: 1mm 1.6mm; }
    table.list thead th { background: #ececec; }
    table.list tr.grp td { background: #dcdcdc; font-weight: 700; font-size: 10.5pt; }
    table.list td.seat { text-align: center; font-weight: 700; font-size: 11pt; white-space: nowrap; }
    table.list td.roll { text-align: center; font-weight: 700; width: 11mm; }
    table.list td small { display: block; font-weight: 400; font-size: 7.5pt; color: #333; }
    .hint { margin-top: 3mm; font-size: 8pt; text-align: center; }
@endsection

@section('body')
@foreach ($rooms as $room)
    @php
        // class headings and students as one list, split into two columns when long
        $lines = [];
        foreach ($room['seats']->groupBy('class_id') as $group) {
            $lines[] = ['head' => $group->first()->class_label . ($room['ranges'][$group->first()->class_label] ?? '' ? ' · Roll ' . $room['ranges'][$group->first()->class_label] : '') . ' · ' . $group->count() . ' students'];
            foreach ($group as $s) { $lines[] = ['s' => $s]; }
        }
        $parts = count($lines) > 24 ? array_chunk($lines, (int) ceil(count($lines) / 2)) : [$lines];
        $title = $room['name'];
    @endphp
    <div class="sheet">
        @include('print._head', ['title' => 'Examination seat list'])
        <div class="roombox"><small>Room</small><b>{{ $room['name'] }}</b></div>
        <div class="chips">
            @foreach ($room['classes'] as $label => $n) <span>{{ $label }}@if ($room['ranges'][$label] ?? '') (Roll {{ $room['ranges'][$label] }})@endif: {{ $n }}</span> @endforeach
            <span>Total: {{ $room['total'] }}</span>
        </div>
        <div class="cols">
            @foreach ($parts as $part)
                <table class="list">
                    <thead><tr><th>Roll</th><th>Name</th><th>Seat</th></tr></thead>
                    <tbody>
                        @foreach ($part as $line)
                            @if (isset($line['head']))
                                <tr class="grp"><td colspan="3">{{ $line['head'] }}</td></tr>
                            @else
                                <tr><td class="roll">{{ $line['s']->roll ?: '—' }}</td><td>{{ $line['s']->name }}</td>
                                    <td class="seat">{{ $line['s']->seat_no }}<small>Row {{ $line['s']->bench_row }} · Bench {{ $line['s']->bench_column }}</small></td></tr>
                            @endif
                        @endforeach
                    </tbody>
                </table>
            @endforeach
        </div>
        <p class="hint">{{ $exam->name }} {{ $exam->academic_year }} · Find your roll, then sit on your seat. Seats are counted from the front left, row by row.</p>
    </div>
@endforeach
@endsection

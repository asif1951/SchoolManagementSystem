@extends('print.layout')

@section('title', 'Daily routine · ' . $range)
@section('doc', 'Daily routine')
@section('runleft', $school['name'])
@section('runright', 'Daily routine · ' . $range)
@section('controls') <span class="note">{{ $range }} · {{ $sheets->count() }} {{ $sheets->count() === 1 ? 'class' : 'classes' }}, one page each</span> @endsection

@section('css')
    @font-face { font-family: "Noto Sans Bengali"; font-weight: 400; src: url("{{ asset('fonts/NotoSansBengali-400.ttf') }}") format("truetype"); }
    @font-face { font-family: "Noto Sans Bengali"; font-weight: 700; src: url("{{ asset('fonts/NotoSansBengali-700.ttf') }}") format("truetype"); }
    body { font-family: "Liberation Sans", Arial, "Noto Sans Bengali", sans-serif; }
    table.tab td.date { white-space: nowrap; text-align: left; }
    table.tab td.off { font-style: italic; background: #f3f3f3; }
    table.tab td.brk { background: #f3f3f3; font-size: 7.5pt; font-style: italic; }
    table.tab td .who { display: block; font-size: 7pt; color: #333; }
    table.tab th .time { display: block; font-weight: 400; font-size: 7pt; }
@endsection

@section('body')
@foreach ($sheets as $s)
<div class="sheet">
    @include('print._head', ['title' => 'Daily routine'])
    <table class="meta"><tr>
        <td><b>Class:</b> {{ $s['class'] }}</td>
        <td><b>Session:</b> {{ $sessionLabel }}@if ($s['shift']) · {{ $s['shift'] }}@endif</td>
        <td><b>Dates:</b> {{ $range }}</td>
        <td><b>Printed on:</b> {{ now('Asia/Dhaka')->format('d M Y') }}</td>
    </tr></table>

    @if (! $s['published'])
        <p>No routine has been published for this class yet. Off days are listed below.</p>
    @endif

    <table class="tab">
        <thead>
            <tr>
                <th class="left">Date</th>
                @forelse ($s['periods'] as $p)
                    <th>{{ $p['name'] }}<span class="time">{{ $p['time'] }}</span></th>
                @empty
                    <th>Periods</th>
                @endforelse
            </tr>
        </thead>
        <tbody>
            @forelse ($s['rows'] as $r)
                <tr>
                    <td class="date"><b>{{ $r['date_label'] }}</b><br>{{ $r['weekday'] }}@if ($r['follows'])<br><i>{{ $r['follows'] }}’s routine</i>@endif</td>
                    @if (! $r['working'])
                        <td class="off" colspan="{{ max(1, count($s['periods'])) }}">Off · {{ $r['reason'] }}</td>
                    @elseif (! $r['published'])
                        <td colspan="{{ max(1, count($s['periods'])) }}">—</td>
                    @else
                        @foreach ($r['periods'] as $p)
                            @if ($p['is_break'])
                                <td class="brk">Break</td>
                            @else
                                <td>@if ($p['subject']){{ $p['subject'] }}@if ($p['teacher'])<span class="who">{{ $p['teacher'] }}</span>@endif @else — @endif</td>
                            @endif
                        @endforeach
                    @endif
                </tr>
            @empty
                <tr><td colspan="{{ max(1, count($s['periods'])) + 1 }}">Nothing to show for these dates.</td></tr>
            @endforelse
        </tbody>
    </table>
    @if (collect($s['rows'])->contains(fn ($r) => $r['exam']))
        <p class="notes">Exam days: {{ collect($s['rows'])->filter(fn ($r) => $r['exam'])->map(fn ($r) => $r['date_label'] . ' (' . $r['exam'] . ')')->implode(', ') }}</p>
    @endif
    <div class="signs"><div>Class teacher</div><div>Head of institution</div></div>
</div>
@endforeach
@endsection

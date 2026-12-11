@extends('print.layout')

@section('title', 'Class seat list · ' . $exam->name)
@section('doc', 'Class seat list (for the notice board)')
@section('runleft', $school['name'])
@section('runright', $exam->name . ' ' . $exam->academic_year)
@section('controls') <span class="note">{{ $exam->name }} · {{ $exam->academic_year }} · {{ $sheets->count() }} {{ $sheets->count() === 1 ? 'class' : 'classes' }}, one page each</span> @endsection

@section('css')
    @font-face { font-family: "Noto Sans Bengali"; font-weight: 400; src: url("{{ asset('fonts/NotoSansBengali-400.ttf') }}") format("truetype"); }
    @font-face { font-family: "Noto Sans Bengali"; font-weight: 700; src: url("{{ asset('fonts/NotoSansBengali-700.ttf') }}") format("truetype"); }
    body { font-family: "Liberation Sans", Arial, "Noto Sans Bengali", sans-serif; }
    .classbox { margin: 2mm 0 3mm; padding: 2.5mm 0; text-align: center; border: 1.2pt solid var(--frame); border-radius: 3mm; }
    .classbox small { display: block; font-size: 9pt; letter-spacing: .2em; text-transform: uppercase; color: #333; }
    .classbox b { display: block; font-size: 26pt; line-height: 1.15; }
    table.tab td.room { font-weight: 700; font-size: 10.5pt; }
    .chips { text-align: center; margin-bottom: 3mm; font-size: 9.5pt; }
    .chips span { display: inline-block; margin: 0 1.5mm 1mm; padding: .6mm 3mm; border: .6pt solid #000; border-radius: 3mm; font-weight: 700; }
@endsection

@section('body')
@foreach ($sheets as $s)
    <div class="sheet">
        @include('print._head', ['title' => 'Examination seat list'])
        <div class="classbox"><small>Class</small><b>{{ $s['class'] }}</b>@if ($s['range'])<small style="margin-top:1mm;letter-spacing:.1em">Roll {{ $s['range'] }}</small>@endif</div>
        <div class="chips">
            @foreach ($s['rooms'] as $room => $n) <span>{{ $room }}: {{ $n }}</span> @endforeach
            <span>Total: {{ $s['seats']->count() }}</span>
        </div>
        <table class="tab">
            <thead><tr><th style="width:14mm">Roll</th><th class="left">Name</th><th>Room</th><th>Seat</th><th>Row</th><th>Bench</th></tr></thead>
            <tbody>
                @foreach ($s['seats'] as $x)
                    <tr class="{{ $loop->even ? 'zebra' : '' }}"><td><b>{{ $x->roll ?: '—' }}</b></td><td class="left">{{ $x->name }}</td><td class="room">{{ $x->room }}</td><td><b>{{ $x->seat_no }}</b></td><td>{{ $x->bench_row }}</td><td>{{ $x->bench_column }}</td></tr>
                @endforeach
            </tbody>
        </table>
        <p class="notes">{{ $exam->name }} {{ $exam->academic_year }} · Seats are counted from the front left of the room, row by row.</p>
    </div>
@endforeach
@endsection

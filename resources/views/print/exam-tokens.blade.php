@extends('print.layout')

@php
    $wide = $orientation === 'landscape';
    $perPage = $wide ? 6 : 8;        // portrait: 2 across, 4 down · landscape: 3 across, 2 down
    $logo = $school['logo'] ? asset('storage/' . ltrim($school['logo'], '/')) : null;
@endphp

@section('title', 'Seat Tokens' . ' · ' . $exam->name)
@section('doc', 'Seat Tokens')
@section('controls') <span class="note">{{ $exam->name }} · {{ $exam->academic_year }} · {{ $tokens->count() }} token(s)</span> @endsection

@section('css')
    @font-face { font-family: "Noto Sans Bengali"; font-weight: 400; src: url("{{ asset('fonts/NotoSansBengali-400.ttf') }}") format("truetype"); }
    @font-face { font-family: "Noto Sans Bengali"; font-weight: 700; src: url("{{ asset('fonts/NotoSansBengali-700.ttf') }}") format("truetype"); }
    body { font-family: "Liberation Sans", Arial, "Noto Sans Bengali", sans-serif; }
    /* the slips are cut apart, so the page has no frame of its own */
    .paper::before, .paper::after { display: none; }
    @media print { .frame, .runfoot { display: none; } }

    .tokens { display: grid; grid-template-columns: repeat({{ $wide ? 3 : 2 }}, 1fr); gap: 3mm; }
    .token { height: {{ $wide ? '86mm' : '64mm' }}; display: flex; flex-direction: column; border: .8pt dashed #000; padding: 2.5mm 3mm; overflow: hidden; break-inside: avoid; page-break-inside: avoid; }
    .token .top { display: flex; align-items: center; gap: 2mm; border-bottom: .6pt solid var(--frame); padding-bottom: 1.2mm; }
    .token .top img { width: 9mm; height: 9mm; object-fit: contain; }
    .token .top div { flex: 1; min-width: 0; text-align: center; }
    .token .school { font-size: 9.5pt; font-weight: 700; text-transform: uppercase; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .token .exam { font-size: 7.5pt; }
    .token .tag { align-self: center; margin: 1mm 0; padding: .4mm 4mm; border-radius: 3mm; border: .6pt solid #000; font-size: 7.5pt; font-weight: 700; letter-spacing: .1em; text-transform: uppercase; }
    .token .mid { display: flex; align-items: flex-start; gap: 2mm; margin-bottom: 1.5mm; }
    .token .info { flex: 1; min-width: 0; }
    .token .pic { flex: 0 0 auto; width: 17mm; height: 21mm; object-fit: cover; border: .6pt solid #000; display: block; }
    .token .pic.empty { display: flex; align-items: center; justify-content: center; font-size: 6.5pt; color: #555; border: .6pt dashed #666; }
    .token .name { font-size: 10pt; font-weight: 700; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .token .line { font-size: 8pt; margin-top: .6mm; }
    .token .roll { font-size: 11pt; font-weight: 700; margin-top: .8mm; }
    .token table { width: 100%; margin-top: auto; text-align: center; }
    .token th, .token td { border: .5pt solid #000; padding: .5mm 1mm; text-align: center; }
    .token th { font-size: 6.5pt; text-transform: uppercase; background: #ececec; }
    .token td { font-size: 12pt; font-weight: 700; }
    .token td.room { font-size: 9.5pt; }
@endsection

@section('body')
@foreach ($tokens->chunk($perPage) as $page)
    <div class="sheet">
        <div class="tokens">
            @foreach ($page as $t)
                @php $h = $headings[$t->class_id]; @endphp
                <div class="token">
                    <div class="top">
                        @if ($logo) <img src="{{ $logo }}" alt=""> @endif
                        <div><div class="school">{{ $school['name'] }}</div><div class="exam">{{ $exam->name }} · {{ $exam->academic_year }}</div></div>
                    </div>
                    <span class="tag">Seat Token</span>
                    <div class="mid">
                        <div class="info">
                            <div class="name">{{ $t->name }}</div>
                            <div class="line"><b>Class:</b> {{ $h['class'] }}</div>
                            <div class="line">@if ($h['shift'])<b>Shift:</b> {{ $h['shift'] }}@endif @if ($h['medium']) · <b>Medium:</b> {{ $h['medium'] }}@endif</div>
                            <div class="roll">Roll: {{ $t->roll ?: '—' }} <span style="font-weight:400;font-size:8pt">· ID {{ $t->code }}</span></div>
                        </div>
                        @if ($t->photo) <img class="pic" src="{{ asset('storage/' . ltrim($t->photo, '/')) }}" alt="">
                        @else <div class="pic empty">Photo</div> @endif
                    </div>
                    <table>
                        <tr><th>Room</th><th>Seat no.</th><th>Row</th><th>Bench</th></tr>
                        <tr><td class="room">{{ $t->room }}</td><td>{{ $t->seat_no }}</td><td>{{ $t->bench_row }}</td><td>{{ $t->bench_column }}</td></tr>
                    </table>
                </div>
            @endforeach
        </div>
    </div>
@endforeach
@endsection

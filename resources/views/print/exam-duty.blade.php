@extends('print.layout')

@section('title', 'Exam duty · ' . $exam->name)
@section('doc', 'Exam duty (room teachers)')
@section('runleft', $school['name'])
@section('runright', $exam->name . ' ' . $exam->academic_year)
@section('controls') <span class="note">{{ $exam->name }} · {{ $exam->academic_year }} · {{ $sheets->count() }} {{ $sheets->count() === 1 ? 'day' : 'days' }}, one page each</span> @endsection

@section('css')
    @font-face { font-family: "Noto Sans Bengali"; font-weight: 400; src: url("{{ asset('fonts/NotoSansBengali-400.ttf') }}") format("truetype"); }
    @font-face { font-family: "Noto Sans Bengali"; font-weight: 700; src: url("{{ asset('fonts/NotoSansBengali-700.ttf') }}") format("truetype"); }
    body { font-family: "Liberation Sans", Arial, "Noto Sans Bengali", sans-serif; }
    .daybox { margin: 2mm 0 3mm; padding: 2.5mm 0; text-align: center; border: 1.2pt solid var(--frame); border-radius: 3mm; }
    .daybox b { display: block; font-size: 20pt; line-height: 1.2; }
    .daybox small { display: block; font-size: 9.5pt; margin-top: .6mm; }
    table.tab td { padding: 2.2mm 1.8mm; font-size: 10pt; }
    table.tab td.room { font-weight: 700; font-size: 12pt; }
@endsection

@section('body')
@foreach ($sheets as $s)
    <div class="sheet">
        @include('print._head', ['title' => 'Examination duty'])
        <div class="daybox"><b>{{ $s['date'] }} · {{ $s['weekday'] }}</b><small>{{ $exam->name }} {{ $exam->academic_year }} · {{ implode(', ', $s['classes']) }}</small></div>
        <table class="tab">
            <thead><tr><th style="width:8mm">#</th><th>Room</th><th class="left">Classes</th><th>Time</th><th class="left">Teachers on duty</th><th style="width:38mm">Signature</th></tr></thead>
            <tbody>
                @forelse ($s['rows'] as $i => $r)
                    <tr><td>{{ $i + 1 }}</td><td class="room">{{ $r['room'] }}</td><td class="left">{{ $r['classes'] ?: '—' }}</td><td style="white-space:nowrap">{{ $r['time'] ?: '—' }}</td>
                        <td class="left">@forelse ($r['teachers'] as $t)<div><b>{{ $t }}</b></div>@empty <i>Not given yet</i>@endforelse</td>
                        <td>@foreach ($r['teachers'] as $t)<div style="height:6mm;border-bottom:.3pt dotted #000"></div>@endforeach</td></tr>
                @empty
                    <tr><td colspan="6">No room is arranged for this day yet.</td></tr>
                @endforelse
            </tbody>
        </table>
        <div class="signs"><div>Exam controller</div><div>Head of institution</div></div>
    </div>
@endforeach
@endsection

@extends('print.layout')

@section('title', 'Seat Plan' . ' · ' . $exam->name)
@section('doc', 'Seat Plan')
@section('runleft', $school['name'])
@section('runright', $exam->name)
@section('controls') <span class="note">{{ $exam->name }} · {{ $exam->academic_year }}</span> @endsection

@section('css')
    @font-face { font-family: "Noto Sans Bengali"; font-weight: 400; src: url("{{ asset('fonts/NotoSansBengali-400.ttf') }}") format("truetype"); }
    @font-face { font-family: "Noto Sans Bengali"; font-weight: 700; src: url("{{ asset('fonts/NotoSansBengali-700.ttf') }}") format("truetype"); }
    body { font-family: "Liberation Sans", Arial, "Noto Sans Bengali", sans-serif; }
    table.plan td { vertical-align: top; font-size: 7.5pt; }
    table.plan td div + div { border-top: .3pt dashed #000; margin-top: .6mm; padding-top: .6mm; }
@endsection

@section('body')
@foreach ($rooms as $room => $seats)
    <div class="sheet">
        @include('print._head', ['title' => 'Seat Plan'])
        <table class="meta"><tr><td><b>Examination:</b> {{ $exam->name }}</td><td><b>Room:</b> {{ $room }}</td><td><b>Students:</b> {{ $seats->count() }}</td>
            <td>{{ $seats->groupBy('class_id')->map(fn ($c) => trim($c->first()->class_name . ' ' . $c->first()->section) . ': ' . $c->count())->implode('  ·  ') }}</td></tr></table>
        <table class="tab plan">
            <thead><tr><th>Row</th>@for ($c = 1; $c <= $seats->max('bench_column'); $c++) <th>Bench {{ $c }}</th> @endfor</tr></thead>
            <tbody>
                @foreach ($seats->groupBy('bench_row') as $row => $inRow)
                    <tr><td>{{ $row }}</td>
                        @for ($c = 1; $c <= $seats->max('bench_column'); $c++)
                            <td>@foreach ($inRow->where('bench_column', $c) as $x) <div><b>{{ $x->roll ?: '—' }}</b> · {{ trim($x->class_name . ' ' . $x->section) }}<br><small>{{ $x->name }}</small></div> @endforeach</td>
                        @endfor
                    </tr>
                @endforeach
            </tbody>
        </table>
        <div class="signs"><div>Invigilator</div><div>Exam controller</div></div>
    </div>
@endforeach
@endsection

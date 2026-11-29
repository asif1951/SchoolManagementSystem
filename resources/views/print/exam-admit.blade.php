@extends('print.layout')

@section('title', 'Admit Card' . ' · ' . $exam->name)
@section('doc', 'Admit Card')
@section('runleft', $school['name'])
@section('runright', $class)
@section('controls') <span class="note">{{ $exam->name }} · {{ $exam->academic_year }}</span> @endsection

@section('css')
    @font-face { font-family: "Noto Sans Bengali"; font-weight: 400; src: url("{{ asset('fonts/NotoSansBengali-400.ttf') }}") format("truetype"); }
    @font-face { font-family: "Noto Sans Bengali"; font-weight: 700; src: url("{{ asset('fonts/NotoSansBengali-700.ttf') }}") format("truetype"); }
    body { font-family: "Liberation Sans", Arial, "Noto Sans Bengali", sans-serif; }
@endsection

@section('body')
@foreach ($students as $s)
    <div class="sheet">
        @include('print._head', ['title' => 'Admit Card', 'withPhoto' => true, 'photo' => $s->student_photo])
        <table class="meta">
            <tr><td><b>Name:</b> {{ $s->student_name }}</td><td><b>Student ID:</b> {{ $s->student_id }}</td><td><b>Roll:</b> {{ $s->roll_number ?: '—' }}</td><td><b>Class:</b> {{ $class }}@if ($shift) · <b>Shift:</b> {{ $shift }}@endif @if ($medium) · <b>Medium:</b> {{ $medium }}@endif</td></tr>
            <tr><td><b>Examination:</b> {{ $exam->name }} {{ $exam->academic_year }}</td><td><b>Admit card no:</b> {{ $cards[$s->id] }}</td>
                <td colspan="2"><b>Seat:</b> {{ isset($seats[$s->id]) ? $seats[$s->id]->name . ', row ' . $seats[$s->id]->bench_row . ', bench ' . $seats[$s->id]->bench_column : '—' }}</td></tr>
            <tr><td colspan="2"><b>Father:</b> {{ $s->father_name ?: '—' }}</td><td colspan="2"><b>Mother:</b> {{ $s->mother_name ?: '—' }}</td></tr>
        </table>
        <table class="tab">
            <thead><tr><th class="left">Subject</th><th>Date</th><th>Day</th><th>Time</th><th>Marks</th><th style="width:34mm">Invigilator</th></tr></thead>
            <tbody>
                @foreach (collect($subjects)->filter(fn ($x) => isset($takers[$x['id']][$s->id]))->sortBy(fn ($x) => ($schedule[$x['id']]->date ?? '9999') . ($schedule[$x['id']]->starts_at ?? '')) as $x)
                    @php $t = $schedule[$x['id']] ?? null; @endphp
                    <tr><td class="left">{{ $x['name'] }}</td><td>{{ $t ? \Illuminate\Support\Carbon::parse($t->date)->format('d M Y') : '' }}</td><td>{{ $t ? \Illuminate\Support\Carbon::parse($t->date)->format('l') : '' }}</td>
                        <td>{{ $t && $t->starts_at ? $t->starts_at . ($t->ends_at ? ' – ' . $t->ends_at : '') : '' }}</td><td>{{ (float) $x['full'] }}</td><td></td></tr>
                @endforeach
            </tbody>
        </table>
        @if ($exam->instructions) <div class="notes"><b>Instructions:</b><br>{!! nl2br(e($exam->instructions)) !!}</div> @endif
        <div class="signs"><div>Student</div><div>Class teacher</div><div>Head of institution</div></div>
    </div>
@endforeach
@endsection

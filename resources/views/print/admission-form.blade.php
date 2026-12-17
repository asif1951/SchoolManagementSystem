@extends('print.layout')

@php
    $kindLabels = trans('student.form_kinds');
    $filled = ! empty($values);
    $val = fn ($key) => $values[$key] ?? null;
    $optionLabel = fn ($key, $o) => $key === 'gender' ? __('student.' . strtolower($o)) : $o;
    $title = $settings['title'] . ($settings['title_bn'] ? ' · ' . $settings['title_bn'] : '');
@endphp

@section('title', $title)
@section('doc', $title)
@section('runleft', $school['name'])
@section('runright', $title)
@section('controls') <span class="note">{{ $filled ? ($student['code'] ?? '') : __('student.form_print_blank') }}</span> @endsection

@section('css')
    @font-face { font-family: "Noto Sans Bengali"; font-weight: 400; src: url("{{ asset('fonts/NotoSansBengali-400.ttf') }}") format("truetype"); }
    @font-face { font-family: "Noto Sans Bengali"; font-weight: 700; src: url("{{ asset('fonts/NotoSansBengali-700.ttf') }}") format("truetype"); }
    body { font-family: "Liberation Sans", Arial, "Noto Sans Bengali", sans-serif; }
    .kinds { display: flex; gap: 18pt; justify-content: center; margin: 4pt 0 8pt; font-size: 10pt; }
    .box { display: inline-block; width: 9pt; height: 9pt; border: 1px solid #000; margin-right: 4pt; vertical-align: -1pt; text-align: center; line-height: 9pt; font-size: 8pt; }
    .intro { font-size: 8.5pt; margin: 0 0 8pt; white-space: pre-line; }
    table.form { width: 100%; border-collapse: collapse; font-size: 10pt; }
    table.form td { padding: 5pt 4pt 3pt; vertical-align: bottom; }
    table.form td.lbl { width: 34%; white-space: nowrap; }
    table.form td.lbl .req { color: #b00; }
    table.form td.line { border-bottom: 1px dotted #000; min-height: 14pt; }
    table.form td.line.tall { height: 30pt; vertical-align: top; }
    table.form td.opts span { margin-right: 12pt; white-space: nowrap; }
    .top { display: flex; gap: 10pt; align-items: flex-start; }
    .top .left { flex: 1; }
    .photo-box { width: 30mm; height: 36mm; border: 1px solid #000; display: flex; align-items: center; justify-content: center; font-size: 8pt; color: #555; }
    .photo-box img { width: 100%; height: 100%; object-fit: cover; }
    .office { margin-top: 12pt; border: 1px solid #000; padding: 6pt 8pt; font-size: 9pt; }
    .office b { display: block; margin-bottom: 4pt; }
    .office .row { display: flex; gap: 14pt; margin-top: 8pt; }
    .office .row span { flex: 1; border-bottom: 1px dotted #000; padding-bottom: 2pt; }
    .signs { margin-top: 28pt; }
    .by { margin-top: 8pt; color: #666; font-size: 8.5pt; text-align: center; }
@endsection

@section('body')
<div class="sheet">
    @include('print._head', ['title' => $title])

    <div class="kinds">
        @foreach ($kindLabels as $k => $l)
            <span><span class="box">{{ $filled && $k === $kind ? '✓' : '' }}</span>{{ $l }}</span>
        @endforeach
    </div>

    @if ($settings['intro'])
        <p class="intro">{{ $settings['intro'] }}</p>
    @endif

    <div class="top">
        <div class="left">
            <table class="form">
                <tr>
                    <td class="lbl">{{ __('student.session') }}</td><td class="line">{{ $student['session'] ?? '' }}</td>
                </tr>
                <tr>
                    <td class="lbl">{{ __('student.medium') }} / {{ __('student.shift') }}</td><td class="line">{{ collect([$student['medium'] ?? null, $student['shift'] ?? null])->filter()->implode(' / ') }}</td>
                </tr>
                <tr>
                    <td class="lbl">{{ $public ? __('student.class') : __('student.class_section') }}</td><td class="line">{{ $student['class'] ?? '' }}</td>
                </tr>
                @unless ($public)
                    <tr>
                        <td class="lbl">{{ __('student.roll') }} / {{ __('student.code') }}</td><td class="line">{{ collect([$student['roll'] ?? null, $student['code'] ?? null])->filter()->implode(' / ') }}</td>
                    </tr>
                @endunless
            </table>
        </div>
        <div class="photo-box">
            @if (! empty($student['photo']))
                <img src="{{ asset('storage/' . ltrim($student['photo'], '/')) }}" alt="">
            @else
                {{ __('student.form_photo') }}
            @endif
        </div>
    </div>

    <table class="form">
        @foreach ($fields as $f)
            <tr>
                <td class="lbl">{{ $labels[$f['key']] ?? $f['key'] }}@if ($f['required'])<span class="req"> *</span>@endif</td>
                @if ($f['options'] && ! $filled)
                    <td class="opts">@foreach ($f['options'] as $o)<span><span class="box"></span>{{ $optionLabel($f['key'], $o) }}</span>@endforeach</td>
                @elseif ($f['options'])
                    <td class="line">{{ $val($f['key']) ? $optionLabel($f['key'], $val($f['key'])) : '' }}</td>
                @elseif ($f['type'] === 'date')
                    <td class="line">{{ $val($f['key']) ? \Illuminate\Support\Carbon::parse($val($f['key']))->format('d/m/Y') : '' }}@if (! $filled)<span style="color:#888">&nbsp;&nbsp;&nbsp;/&nbsp;&nbsp;&nbsp;&nbsp;/</span>@endif</td>
                @else
                    <td class="line {{ $f['type'] === 'textarea' ? 'tall' : '' }}">{{ $val($f['key']) }}</td>
                @endif
            </tr>
        @endforeach
    </table>

    <div class="signs"><div>{{ __('student.form_signature_guardian') }}</div><div>{{ __('student.form_signature_office') }}</div></div>

    <div class="office">
        <b>{{ __('student.form_for_office') }}</b>
        <div class="row"><span>{{ __('student.code') }}:</span><span>{{ __('student.class_section') }}:</span><span>{{ __('student.roll') }}:</span></div>
        <div class="row"><span>Date:</span><span>Received by:</span></div>
    </div>

    <p class="by">Generated By : SoftNiiq</p>
</div>
@endsection

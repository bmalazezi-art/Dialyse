@php
    $weekdays = ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'];
    $num = fn ($v, $d = 2) => number_format((float) $v, $d, app()->getLocale() === 'de' ? ',' : '.', '');
    $signed = fn ($v) => ($v > 0 ? '+' : '').$num($v);
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <title>{{ __('statement.title') }} · {{ $monthLabel }}</title>
    <style>
        @page { margin: 14mm 14mm; }
        body { font-family: "DejaVu Sans", sans-serif; font-size: 8.5px; color: #111; }
        .page { page-break-after: always; }
        .page:last-child { page-break-after: auto; }
        h1 { font-size: 14px; margin: 0; }
        .sub { color: #555; margin: 2px 0 10px; }
        table { border-collapse: collapse; width: 100%; }
        th, td { border: 0.5px solid #d1d5db; padding: 2.5px 4px; text-align: left; }
        th { background: #f3f4f6; font-weight: bold; }
        .r { text-align: right; }
        .we { background: #f6f6f6; }
        .hol { background: #e9ddff; }
        .hol-name { color: #5b21b6; font-weight: bold; }
        .chip { color: #fff; font-weight: bold; padding: 1px 4px; border-radius: 2px; }
        .sum { margin-top: 10px; width: 55%; }
        .sum td { padding: 3px 6px; }
        .neg { color: #c0392b; font-weight: bold; }
        .pos { color: #1e7e46; font-weight: bold; }
        .sign { margin-top: 28px; width: 100%; }
        .sign td { border: none; border-top: 0.6px solid #333; width: 45%; padding-top: 3px; color: #555; }
        .sign td.gap { border: none; width: 10%; }
        .muted { color: #666; }
    </style>
</head>
<body>
@foreach ($pages as $p)
    @php($e = $p['employee'])
    @php($t = $p['totals'])
    <div class="page">
        <h1>{{ __('statement.title') }} · {{ $monthLabel }}</h1>
        <div class="sub">
            <b>{{ $e->first_name }} {{ $e->last_name }}</b> · {{ __('employee.'.$e->role->value) }} · {{ $e->employment_pct }} %
            · {{ __('app.name') }}
        </div>

        <table>
            <thead>
                <tr>
                    <th style="width: 22%">{{ __('statement.col.day') }}</th>
                    <th style="width: 34%">{{ __('statement.col.shift') }}</th>
                    <th style="width: 14%">{{ __('statement.col.time') }}</th>
                    <th class="r" style="width: 10%">{{ __('statement.col.hours') }}</th>
                    <th style="width: 20%">{{ __('statement.col.note') }}</th>
                </tr>
            </thead>
            <tbody>
            @foreach ($p['days'] as $d)
                <tr class="{{ $d['holiday'] ? 'hol' : ($d['date']->isWeekend() ? 'we' : '') }}">
                    <td>{{ __('weekday.'.$weekdays[$d['date']->isoWeekday() - 1]) }} {{ $d['date']->format('d.m.') }}@if ($d['holiday'])<br><span class="hol-name">{{ $d['holiday'] }}</span>@endif</td>
                    <td>
                        @if ($d['code'])
                            <span class="chip" style="background: {{ $d['color'] }}; color: {{ $d['text'] ?? '#fff' }}">{{ $d['code'] }}</span> {{ $d['label'] }}
                            @if ($d['lead']) · <b>● {{ __('roster.tip.lead') }}</b> @endif
                        @else
                            <span class="muted">–</span>
                        @endif
                    </td>
                    <td>{{ $d['times'] ?? '' }}</td>
                    <td class="r">{{ $d['hours'] != 0 ? $num($d['hours']) : '' }}</td>
                    <td>
                        @if ($d['extra'] != 0){{ \App\Support\Minutes::hm($d['extra']) }} h @endif{{ $d['reason'] ?? '' }}
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>

        <table class="sum">
            <tr><td>{{ __('statement.sum.target') }}</td><td class="r">{{ $num($t['target']) }} h</td></tr>
            <tr><td>{{ __('statement.sum.actual') }}</td><td class="r">{{ $num($t['actual']) }} h</td></tr>
            <tr><td>{{ __('statement.sum.month') }}</td><td class="r {{ $t['actual'] - $t['target'] < 0 ? 'neg' : 'pos' }}">{{ $signed($t['actual'] - $t['target']) }} h</td></tr>
            <tr><td>{{ __('statement.sum.prev') }}</td><td class="r">{{ $signed($t['balance_prev']) }} h</td></tr>
            <tr><td>{{ __('statement.sum.paid') }}@if ($p['payout_note']) <span class="muted">({{ $p['payout_note'] }})</span>@endif</td><td class="r">{{ $t['paid'] != 0 ? '−'.$num($t['paid']).' h' : '–' }}</td></tr>
            <tr><td><b>{{ __('statement.sum.new') }}</b></td><td class="r {{ $t['balance_new'] < 0 ? 'neg' : 'pos' }}">{{ $signed($t['balance_new']) }} h</td></tr>
            <tr><td>{{ __('statement.sum.vacation') }}</td><td class="r">{{ $num($t['vacation_left'], 1) }} {{ __('statement.days') }}</td></tr>
        </table>

        <table class="sign">
            <tr>
                <td>{{ __('statement.sign.employee') }}</td>
                <td class="gap"></td>
                <td>{{ __('statement.sign.lead') }}</td>
            </tr>
        </table>
        <div class="muted" style="margin-top: 8px">{{ __('statement.created', ['date' => now()->format('d.m.Y H:i')]) }}</div>
    </div>
@endforeach
</body>
</html>

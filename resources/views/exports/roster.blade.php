@php
    $weekdays = ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'];
    $tone = fn ($day) => $day['holiday'] ? '#e9ddff' : ($day['weekday'] === 7 ? '#efefef' : ($day['weekday'] === 6 ? '#f2f7fd' : '#ffffff'));
    $num = fn ($v, $d = 2) => number_format($v, $d, app()->getLocale() === 'de' ? ',' : '.', '');
    $signed = fn ($v) => ($v > 0 ? '+' : '').$num($v);
    $showBalances = $showBalances ?? true;
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
    <style>
        @page { margin: 14mm 10mm; }
        body { font-family: "DejaVu Sans", sans-serif; font-size: 7.5px; color: #111; }
        h1 { font-size: 13px; margin: 0 0 2px; }
        .sub { color: #555; margin-bottom: 8px; }
        table { border-collapse: collapse; width: 100%; table-layout: fixed; }
        th, td { border: 0.5px solid #d1d5db; padding: 2px 1px; text-align: center; }
        th { font-weight: bold; }
        .name { text-align: left; width: 135px; padding-left: 4px; }
        .name small { color: #666; font-weight: normal; }
        .chip { color: #fff; font-weight: bold; display: block; padding: 2px 0; border-radius: 2px; }
        .ege { outline: 1.5px solid #38bdf8; border: 1.5px solid #38bdf8; }
        .metric { width: 34px; text-align: right; padding-right: 3px; background: #f6f6f6; }
        .neg { color: #c0392b; font-weight: bold; }
        .pos { color: #1e7e46; font-weight: bold; }
        .under { background: #fde68a; font-weight: bold; }
        .mark { color: #d6364a; }
        .legend { margin-top: 8px; }
        .legend span { display: inline-block; margin-right: 10px; }
        .legend b { color: #fff; padding: 1px 4px; border-radius: 2px; }
        .footer { margin-top: 6px; color: #666; }
            .chip { position: relative; }
        .lead { position: absolute; top: -3px; left: -3px; background: #1e3a8a; color: #fff; font-size: 6px; font-weight: bold; line-height: 7px; width: 7px; text-align: center; border-radius: 1px; }
    </style>
</head>
<body>
    <h1>{{ $title }}</h1>
    <div class="sub">
        {{ __('roster.status.'.$roster['status']) }}
        @if ($roster['published_at']) · {{ \Carbon\Carbon::parse($roster['published_at'])->format('d.m.Y H:i') }} @endif
        · {{ __('roster.footer', ['employees' => count($employees), 'days' => count($days)]) }}
    </div>

    <table>
        <thead>
            <tr>
                <th class="name">{{ __('roster.col.employee') }}</th>
                @foreach ($days as $day)
                    <th style="background: {{ $tone($day) }}">{{ __('weekday.'.$weekdays[$day['weekday'] - 1]) }}<br>{{ $day['day'] }}</th>
                @endforeach
                @if ($showBalances)
                    @foreach (['actual', 'target', 'balance_prev', 'paid', 'balance_new', 'vacation_left'] as $metric)
                        <th class="metric">{{ __('roster.col.'.$metric) }}</th>
                    @endforeach
                @endif
            </tr>
        </thead>
        <tbody>
            @foreach ($employees as $employee)
                <tr>
                    <td class="name">
                        {{ $employee['name'] }}@if ($employee['is_core']) ★@endif<br>
                        <small>{{ __('employee.'.$employee['role']) }} · {{ $employee['employment_pct'] }}%</small>
                    </td>
                    @foreach ($employee['entries'] as $i => $cell)
                        @php
                            $code = $cell ? ($codesById[$cell['code_id']] ?? null) : null;
                            $clr = $code ? \App\Support\ShiftColors::for($code['code'], $code['group'], $code['color'], $days[$i]['weekday']) : null;
                        @endphp
                        <td style="background: {{ $tone($days[$i]) }}">
                            @if ($code)
                                <span class="chip {{ $cell['location'] === 'EGE' ? 'ege' : '' }}" style="background: {{ $clr['background'] }}; color: {{ $clr['text'] }}">@if ($cell['lead'] ?? false)<span class="lead">L</span>@endif{{ $code['code'] }}@if ($cell['changed'] || $cell['note'] || $cell['extra_hours'] != 0 || $cell['swapped_with'])<span class="mark">•</span>@endif</span>
                            @endif
                        </td>
                    @endforeach
                    @if ($showBalances)
                        <td class="metric">{{ $num($employee['actual']) }}</td>
                        <td class="metric">{{ $num($employee['target']) }}</td>
                        <td class="metric">{{ $signed($employee['balance_prev']) }}</td>
                        <td class="metric">{{ $employee['paid'] > 0 ? $num($employee['paid']) : '' }}</td>
                        <td class="metric {{ $employee['balance_new'] < 0 ? 'neg' : ($employee['balance_new'] > 0 ? 'pos' : '') }}">{{ $signed($employee['balance_new']) }}</td>
                        <td class="metric">{{ $num($employee['vacation_left'], 1) }}</td>
                    @endif
                </tr>
            @endforeach
            @foreach (['early', 'late'] as $group)
                <tr>
                    <td class="name"><b>{{ __('roster.coverage_title') }}</b> – {{ __('shift_group.'.$group) }}</td>
                    @foreach ($coverage as $i => $c)
                        @php $cg = $c[$group]; @endphp
                        <td class="{{ $cg['have'] < $cg['need'] ? 'under' : '' }}" style="{{ $cg['have'] < $cg['need'] ? '' : 'background: '.$tone($days[$i]) }}">
                            @if ($cg['need'] > 0 || $cg['have'] > 0){{ $cg['have'] }}/{{ $cg['need'] }}@endif
                        </td>
                    @endforeach
                    @if ($showBalances)<td class="metric" colspan="6"></td>@endif
                </tr>
            @endforeach
        </tbody>
    </table>

    <div class="legend">
        @foreach ($codes as $code)
            <span><b style="background: {{ $code['color'] }}">{{ $code['code'] }}</b> {{ $code['label'] }}</span>
        @endforeach
        <span>{{ __('roster.legend_ege') }}</span>
        <span><span class="lead" style="position: static; display: inline-block">L</span> = {{ __('roster.legend_lead') }}</span>
        <span><b style="background: #7c3aed">&nbsp;&nbsp;</b> {{ __('roster.legend_holiday') }}</span>
        @if (config('dialyse.weekday_shift_colors.enabled'))
            <span>{{ __('roster.legend_weekday_colors') }}</span>
        @endif
        <span><span class="mark">•</span> {{ __('export.marker') }}</span>
    </div>
    @php($dayNotes = collect($days)->filter(fn ($d) => $d['note'] ?? null))
    @if ($dayNotes->isNotEmpty())
        <div class="legend">
            <b style="color: #111; padding: 0">{{ __('day_notes.title') }}:</b>
            @foreach ($dayNotes as $d)
                <span>{{ str_pad($d['day'], 2, '0', STR_PAD_LEFT) }}. – {{ $d['note'] }}</span>
            @endforeach
        </div>
    @endif
    <div class="footer">{{ __('export.generated', ['date' => now()->format('d.m.Y H:i')]) }}</div>
</body>
</html>

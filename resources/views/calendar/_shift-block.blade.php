{{-- One shift on the week grid. Overlapping shifts share the day's width. When the grid shows one area ($shown), the area name is visually hidden to leave room for the time and people, and screen readers still hear it. --}}
@php
    $info = $week->describe($shift, $now, $viewer);
    [$column, $columnCount] = $columns[$shift->id] ?? [0, 1];
    $style = 'top: '.$week->top($shift).'px; height: '.$week->height($shift).'px;';
    if ($columnCount > 1) {
        $style .= ' left: calc('.round($column * 100 / $columnCount, 3).'% + 2px); right: calc('.round(($columnCount - $column - 1) * 100 / $columnCount, 3).'% + 2px);';
    }
@endphp
{{-- The link's name is its visible text plus the hidden date and commas, read as one sentence. --}}
<a class="{{ $info['classes'] }}" href="{{ route('calendar.shift', [$shift] + $areaQuery) }}" style="{{ $style }}"><span class="t">{{ $info['time'] }}</span><span class="vh">, </span><span{!! count($shown) === 1 ? ' class="vh"' : '' !!}>{{ $info['area'] }}</span><span class="vh">, {{ $info['date'] }}</span>@foreach ($info['lines'] as $line)<span class="vh">, </span><span>{{ $line }}</span>@endforeach</a>

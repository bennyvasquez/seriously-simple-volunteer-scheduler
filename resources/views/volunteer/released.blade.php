{{-- "You're off" (wireframe 41), from the release's session flash: $released has the shifts (date, area, what, id, shadowSpot, nobodyAsked), regularCount, askedCount (the regular places someone was asked to cover), the shadows told, the regular line and, when they gave up their weekly slot, its weekday. --}}
@extends('layouts.app')

@php
    $shifts = $released['shifts'];
    $count = count($shifts);
    $regularCount = $released['regularCount'];
    $askedCount = $released['askedCount'] ?? $regularCount;
    $nobodyAsked = array_values(array_filter($shifts, fn (array $listed) => $listed['nobodyAsked'] ?? false));
    // The ones someone was asked to cover. Each links to its claim page, which works for every role: Home lists open shifts only for volunteers and area leads.
    $asked = array_values(array_filter($shifts, fn (array $listed) => ! $listed['shadowSpot'] && ! ($listed['nobodyAsked'] ?? false)));
    $shadows = $released['shadows'];
    $heading = match (true) {
        $count === 0 => 'You\'re no longer the '.$released['slotWeekday'].' regular',
        $count === 1 => 'You\'re off '.$shifts[0]['date'],
        default => 'You\'re off '.$count.' shifts',
    };
@endphp

@section('title', $heading)

@section('content')
<div role="status" class="result">
<h1>{{ $heading }}</h1>
@if ($count > 1)
<ul class="plain-list">
@foreach ($shifts as $listed)
<li>{{ $listed['shadowSpot'] ? $listed['date'].': shadow spot on '.$listed['area'] : $listed['date'].', '.$listed['what'] }}</li>
@endforeach
</ul>
@endif
@if ($count === 1 && $nobodyAsked !== [])
<p>{{ $shifts[0]['area'] }} still has the people it needs, so nobody else was asked.</p>
@else
@foreach ($nobodyAsked as $listed)
<p>{{ $listed['area'] }} still has the people it needs on {{ $listed['date'] }}, so nobody else was asked.</p>
@endforeach
@endif
@if ($askedCount === 1 && $count === 1)
<p>We've asked other volunteers to cover your {{ $shifts[0]['area'] }} shift. We'll email you when someone claims it.</p>
@elseif ($askedCount > 0 && $nobodyAsked !== [])
<p>We've asked other volunteers to cover the rest. We'll email you when someone claims one.</p>
@elseif ($askedCount > 0)
<p>We've asked other volunteers to cover the shifts that need someone. We'll email you when someone claims one.</p>
@endif
@if ($regularCount < $count)
<p>{{ $count === 1 ? 'You\'ve left your shadow spot.' : 'You\'ve left your shadow spots.' }} We've let the coordinators know.</p>
@endif
@if ($shadows !== [])
<p class="muted">{{ App\Http\Controllers\Volunteer\ReleaseController::names($shadows) }} {{ count($shadows) === 1 ? 'was' : 'were' }} going to shadow you. We've told them their shadow {{ count($shadows) === 1 ? 'spot is' : 'spots are' }} on hold until someone covers.</p>
@endif
@if ($released['regularLine'])<p class="muted">{{ $released['regularLine'] }}</p>@endif
@if (count($asked) === 1)
<p class="muted">Changed your mind? While it's still open, you can <a href="{{ route('shifts.take', $asked[0]['id']) }}">claim it back</a>.</p>
@elseif (count($asked) > 1)
<p class="muted">Changed your mind? While they're still open, you can claim them back:</p>
<ul class="plain-list">
@foreach ($asked as $listed)
<li><a href="{{ route('shifts.take', $listed['id']) }}">Claim back {{ $listed['date'] }}, {{ $listed['what'] }}</a></li>
@endforeach
</ul>
@endif
</div>

<section class="shift-section">
<h2>Your next shifts</h2>
@forelse ($next as $shift)
@include('volunteer._shift-card', ['shift' => $shift, 'action' => 'release', 'tag' => $shift->card_tag])
@empty
<p class="muted">You're not on any shifts in the next two weeks.</p>
@endforelse
</section>

<a href="{{ route('home') }}" class="btn">Back to home</a>
@endsection

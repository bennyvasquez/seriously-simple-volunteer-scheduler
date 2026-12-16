{{-- Screen 38: organization settings. Name, time zone, weeks ahead and reminders are for admins; the Shadowing panel and the link to the areas are for coordinators too. $isAdmin says which the viewer is. --}}
@extends('layouts.app')

@section('title', 'Organization settings')
@section('main-class', 'slot-page')

@section('content')
<nav aria-label="Breadcrumb" class="muted"><a href="{{ route('home') }}">Home</a> / Settings</nav>
<h1>Organization settings</h1>
<p class="muted">{{ $isAdmin ? 'Only admins can change the organization and schedule settings.' : 'Coordinators can change the shadowing setting. Admins change the rest.' }}</p>
@if (session('status'))
<p role="status" class="cal-status">{{ session('status') }}</p>
@endif

@if ($isAdmin)
<form method="POST" action="{{ route('settings') }}" class="panel slot-fields">
@csrf
@method('PUT')
<h2>The organization</h2>
<x-field name="name" label="Name" :value="old('name', $organization->name)" maxlength="150" required />
<div class="field">
<label for="timezone">Time zone</label>
<select name="timezone" id="timezone" aria-describedby="timezone-hint @error('timezone') timezone-error @enderror" @error('timezone') aria-invalid="true" @errorFocus @enderror>
@php $current = old('timezone', $organization->timezone); @endphp
@foreach ($timezones as $group => $zones)
<optgroup label="{{ $group }}">
@foreach ($zones as $timezone)
<option value="{{ $timezone }}" @selected($current === $timezone)>{{ $timezone }}</option>
@endforeach
</optgroup>
@endforeach
</select>
<span class="field-hint" id="timezone-hint">Shifts already made keep their exact time, so after a change they show at different clock times. New shifts use the new time zone.</span>
@error('timezone')<span class="field-error" id="timezone-error">{{ $message }}</span>@enderror
</div>

<h2>The schedule</h2>
<x-field name="weeks_ahead" type="number" label="Make shifts this many weeks ahead" :value="old('weeks_ahead', $organization->weeks_ahead)" hint="Every night, weekly slots turn into dated shifts this far ahead. More weeks lets volunteers plan further, and means more shifts to fix if a slot changes. You can choose from 1 to 26 weeks. Lowering it doesn't remove shifts already made." min="1" max="26" step="1" required />
@php $reminder = old('reminder_hours', $organization->reminder_hours === null ? 'off' : (string) $organization->reminder_hours); @endphp
<div class="field">
<label for="reminder_hours">Remind people before their shifts</label>
<select name="reminder_hours" id="reminder_hours" aria-describedby="reminder_hours-hint @error('reminder_hours') reminder_hours-error @enderror" @error('reminder_hours') aria-invalid="true" @errorFocus @enderror>
<option value="off" @selected((string) $reminder === 'off')>Off</option>
@foreach (\App\Models\Organization::REMINDER_CHOICES as $hours)
<option value="{{ $hours }}" @selected((string) $reminder === (string) $hours)>{{ $hours }} hours</option>
@endforeach
</select>
<span class="field-hint" id="reminder_hours-hint">Everyone on a shift gets an email this long before it starts. People can turn reminders off for themselves.</span>
@error('reminder_hours')<span class="field-error" id="reminder_hours-error">{{ $message }}</span>@enderror
</div>

<div class="add-actions">
<button type="submit" class="btn btn-primary">Save settings</button>
<a href="{{ route('home') }}" class="btn">Cancel</a>
</div>
</form>
@endif

<form method="POST" action="{{ route('settings.shadowing') }}" class="panel slot-fields">
@csrf
@method('PUT')
<h2>Shadowing</h2>
<x-field name="required_shadow_shifts" type="number" label="Shadow shifts before review" :value="old('required_shadow_shifts', $organization->required_shadow_shifts)" hint="Coordinators review someone once they've done this many. Changing it never un-clears anyone." min="1" max="10" step="1" required />
<div class="add-actions">
<button type="submit" class="btn btn-primary">Save shadowing</button>
@unless ($isAdmin)<a href="{{ route('home') }}" class="btn">Cancel</a>@endunless
</div>
</form>

<section class="panel slot-fields">
<h2>Areas</h2>
<p class="muted">Areas are the places and kinds of work that need people.</p>
<div class="add-actions"><a href="{{ route('calendar.areas.index') }}" class="btn">See and change areas</a></div>
</section>
@endsection

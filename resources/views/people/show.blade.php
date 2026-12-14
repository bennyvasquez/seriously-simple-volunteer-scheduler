{{-- Screen 27: one person. Area leads see Roles, Sign-in and Shadowing and clearance (screen 9) only; coordinators and admins also get the controls (including turning off and removing) and the changes about the person. --}}
@extends('layouts.app')

@section('title', $person->name)
@section('main-class', 'person-page')

@section('content')
<nav aria-label="Breadcrumb" class="muted"><a href="{{ route('people.index') }}">People</a> / {{ $firstName }}</nav>

@if (session('status'))
<p role="status" class="cal-status">{{ session('status') }}</p>
@endif
@foreach (['invite', 'role'] as $key)
@error($key)<p class="field-error" role="alert">{{ $message }}</p>@enderror
@endforeach

<div>
<h1>{{ $person->name }}@unless ($person->isActive()) <span class="tag">Turned off</span>@endunless</h1>
<div class="muted">{{ $person->email }}. @if ($joined)Joined {{ $joined }}.@else{{ match ($status->value) { 'waiting' => 'Invitation waiting', 'ran_out' => 'Invitation ran out', default => $status->label() } }}.@endif</div>
</div>

<div class="person-columns">
<div class="person-column">
<section class="panel" aria-labelledby="roles-heading">
<h2 id="roles-heading">Roles</h2>
<div class="row"><span>Volunteer</span><span class="muted">Everyone has this</span></div>
@foreach ($roleRows as $held)
<div class="row">
<span>{{ $held['label'] }}</span>
@if ($canManage && auth()->user()->canGrant($held['role']))
<form method="POST" action="{{ route('people.roles.destroy', $person) }}">
@csrf
<input type="hidden" name="role" value="{{ $held['role']->value }}">
@if ($held['area_id'])<input type="hidden" name="area" value="{{ $held['area_id'] }}">@endif
<button type="submit" class="btn">Remove</button>
</form>
@endif
</div>
@endforeach
@if ($canManage && $addable !== [])
<form method="POST" action="{{ route('people.roles.store', $person) }}" class="person-form">
@csrf
<label class="field">Add a role<select name="role">
@foreach ($addable as $value => $label)
<option value="{{ $value }}">{{ $label }}</option>
@endforeach
</select></label>
<button type="submit" class="btn">Add</button>
</form>
<p class="muted">Area leads and up need a password and an authenticator app. {{ $firstName }} will be asked to set them up the next time they sign in.</p>
@endif
</section>

<section class="panel" aria-labelledby="login-heading">
<h2 id="login-heading">Sign-in</h2>
<div class="row"><span>Invitation</span><span class="muted">{{ $status->label() }}@if ($joined) {{ $joined }}@endif</span></div>
<div class="row"><span>Last sign-in</span><span class="muted">{{ $lastLogin }}</span></div>
<div class="row"><span>Last seen</span><span class="muted">{{ $lastSeen }}</span></div>
<div class="row"><span>Signs in with</span><span class="muted">{{ $logsInWith }}</span></div>
@if ($isAdminViewer)
<a href="{{ route('people.security', $person) }}" class="muted">Sign-in and security</a>
@endif
@if ($canManage && $person->isActive() && $status !== \App\Enums\InvitationStatus::Accepted)
<form method="POST" action="{{ route('people.invite.send', $person) }}">
@csrf
@if ($status === \App\Enums\InvitationStatus::NotInvited)
<button type="submit" class="btn btn-primary">Invite {{ $firstName }}</button>
@else
<p class="muted">Sending a new one makes the old link stop working.</p>
<button type="submit" class="btn">Send a new invitation</button>
@endif
</form>
@endif
</section>

@include('people._clearance')

@if ($canManage && $person->isActive())
<section class="panel" aria-labelledby="turn-off-heading">
<h2 id="turn-off-heading">Turn off this account</h2>
@php
$shiftWords = $releases['shifts'].' future '.($releases['shifts'] === 1 ? 'shift' : 'shifts');
$slotWords = $releases['regulars'].' '.($releases['regulars'] === 1 ? 'slot' : 'slots');
@endphp
<p class="muted">{{ $firstName }} is signed out everywhere and can't sign in. Their history stays.@if ($releases['shifts'] > 0 && $releases['regulars'] > 0) This removes them from {{ $shiftWords }} and ends their time as a regular on {{ $slotWords }}.@elseif ($releases['shifts'] > 0) This removes them from {{ $shiftWords }}.@elseif ($releases['regulars'] > 0) This ends their time as a regular on {{ $slotWords }}.@endif</p>
<form method="POST" action="{{ route('people.turn-off', $person) }}">
@csrf
<button type="submit" class="btn">Turn off {{ $firstName }}'s account</button>
</form>
</section>
@endif

@if ($canManage)
<section class="panel" aria-labelledby="remove-heading">
<h2 id="remove-heading">Remove {{ $firstName }}</h2>
<p class="muted">Removing someone deletes their name, email address and membership ID from SSVS. Shifts they worked stay counted, under Removed person, and so do their entries in the change log. This can't be undone.</p>
<a href="{{ route('people.remove', $person) }}" class="btn">Remove {{ $firstName }}</a>
</section>
@endif
</div>

@if ($entries !== null)
<section class="panel person-column" aria-labelledby="changes-heading">
<div class="person-panel-head">
<h2 id="changes-heading">Changes about {{ $firstName }}</h2>
<a href="{{ $changeLogUrl }}" class="muted">See all in the change log</a>
</div>
@forelse ($entries as $entry)
<div class="entry">
<span>{{ $entry['sentence'] }}</span>
@if ($entry['changes'])<span class="muted">{{ $entry['changes'] }}</span>@endif
<span class="muted">{{ $entry['by'] }}, {{ $entry['at'] }}</span>
</div>
@empty
<p class="muted">Nothing has changed yet.</p>
@endforelse
@if ($changesPager->hasMorePages())<a class="btn" href="{{ $changesPager->nextPageUrl() }}" rel="next">Show older changes</a>@endif
@if ($changesPager->previousPageUrl())<a class="btn" href="{{ $changesPager->previousPageUrl() }}" rel="prev">Show newer changes</a>@endif
</section>
@endif
</div>
@endsection

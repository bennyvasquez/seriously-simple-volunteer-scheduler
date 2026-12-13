{{-- Home for coordinators and admins (wireframes 65 and 66): what needs attention, their own shifts, then links to manage the organization and their account. Two columns from 960px up, one below that (tablets and phones) in the same order. $attention is null when the organization isn't set up yet, so there's nothing to list. --}}
@extends('layouts.app')

@section('title', 'Home')
@section('main-class', 'home-staff')

@section('content')
@if (session('status'))
<p role="status">{{ session('status') }}</p>
@endif
<h1>{{ trim('Hi '.$user->firstName()) }}</h1>

<div class="home-columns">
<div class="home-main">
@if ($attention !== null)
@include('home._attention')
@endif
@include('volunteer._next-shifts')
</div>
<div class="home-side">
<section class="panel" aria-labelledby="manage-heading">
<h2 id="manage-heading">Manage</h2>
<ul class="link-list">
<li><a href="{{ route('people.index') }}">People</a></li>
<li><a href="{{ route('calendar.areas.index') }}">Areas</a></li>
<li><a href="{{ route('settings') }}">Organization settings</a></li>
<li><a href="{{ route('emails.index') }}">Emails we send</a></li>
<li><a href="{{ route('change-log.index') }}">Change log</a></li>
</ul>
</section>
<section class="panel" aria-labelledby="account-heading">
<h2 id="account-heading">Your account</h2>
<ul class="link-list">
<li><a href="{{ route('account.emails') }}">Emails you get</a></li>
<li><a href="{{ route('account.show') }}">Sign-in and security</a></li>
</ul>
<x-log-out />
</section>
</div>
</div>
@endsection

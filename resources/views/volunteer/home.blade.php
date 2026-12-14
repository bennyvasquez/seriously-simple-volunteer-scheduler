{{-- Home for volunteers and area leads. Coordinators and admins get home.staff instead (HomeController::home()). --}}
@extends('layouts.app')

@section('title', 'Home')

@section('content')
@if (session('status'))
<p role="status">{{ session('status') }}</p>
@endif
<h1>{{ trim('Hi '.$user->firstName()) }}</h1>

@foreach ($notices as $notice)
@include('volunteer._change-ask', ['notice' => $notice])
@endforeach

@if ($user->isCleared())
@include('volunteer._next-shifts', ['notices' => []])

@include('volunteer._open-shifts')
@else
@include('volunteer._shadow-home')
@endif

<section class="shift-section">
<h2>Your account</h2>
@can('viewAny', App\Models\User::class)
<a class="btn" href="{{ route('people.index') }}">People</a>
@endcan
<a class="btn" href="{{ route('account.emails') }}">Emails</a>
<a class="btn" href="{{ route('account.show') }}">Sign-in and security</a>
<x-log-out />
</section>
@endsection

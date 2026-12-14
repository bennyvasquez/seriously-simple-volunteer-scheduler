@extends('layouts.app')

@if ($link === null && $expiredInvitation)
@section('title', 'This invitation doesn\'t work anymore')

@section('content')
<div class="panel">
<h1>This invitation doesn't work anymore</h1>
<p>Invitations work once, for 7 days. If you already used it, sign in with your email address instead. If it ran out, ask whoever invited you to send a new one.</p>
<a class="btn btn-primary" href="{{ route('login') }}">Go to sign in</a>
</div>
@endsection
@elseif ($link === null)
@section('title', 'This link doesn\'t work anymore')

@section('content')
<div class="panel">
<h1>This link doesn't work anymore</h1>
<p>Sign-in links work once, for 15 minutes. If you asked for more than one, only the newest works. You can get a new one in a few seconds.</p>
<a class="btn btn-primary" href="{{ route('login') }}">Email me a new link</a>
<p class="muted">If this was an invitation that ran out, ask whoever invited you to send a new one.</p>
</div>
@endsection
@elseif ($link->purpose === \App\Enums\LoginLinkPurpose::Invitation)
@section('title', 'Welcome')

@section('content')
<h1>Welcome to {{ \App\Models\Organization::query()->value('name') ?? config('app.name') }}</h1>
<p>{{ $inviter ? $inviter.' invited you' : 'You\'ve been invited' }} to join our volunteer scheduling platform. Here you'll see your shifts, swap ones you can't make, and pick up open ones.</p>
<form method="POST" action="{{ route('login-link.consume', request()->route('token')) }}">
@csrf
<button type="submit" class="btn btn-primary">Get started</button>
</form>
<p class="muted">Next time, sign in with your email address and we'll send you a link. You don't need a password, but you can add one from Sign-in and security if you'd rather use one.</p>
@endsection
@else
@section('title', 'Sign in')

@section('content')
<h1>Sign in to {{ \App\Models\Organization::query()->value('name') ?? config('app.name') }}</h1>
<p>Press the button to finish signing in.</p>
<form method="POST" action="{{ route('login-link.consume', request()->route('token')) }}">
@csrf
<label class="check"><input type="checkbox" name="remember" value="1"> Keep me signed in on this device</label>
<button type="submit" class="btn btn-primary">Sign me in</button>
</form>
<p class="muted">We ask you to press a button because some email programs open links by themselves to check them for safety.</p>
@endsection
@endif

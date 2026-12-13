@extends('layouts.app')

@if (session('login_link_sent'))
@section('title', 'Check your email')

@section('content')
<h1>Check your email</h1>
<p>If {{ old('email') ?: 'that address' }} has an account, we've emailed it a link to sign in. The link works once, for the next 15 minutes.</p>
<p>Open the email on any device and press the link. You can close this page.</p>
<div class="panel">
<h2>Didn't get it?</h2>
<p class="muted">It can take a minute or two to arrive. Check your spam or junk folder, and make sure you typed the address you signed up with.</p>
<form method="POST" action="{{ route('login-link.request') }}">
@csrf
<input type="hidden" name="email" value="{{ old('email') }}">
<button type="submit" class="btn">Send another link</button>
</form>
</div>
<p class="muted">Still stuck? Ask a coordinator to check your address.</p>
<a class="btn" href="{{ route('login') }}">Back to sign in</a>
@endsection
@else
@section('title', 'Sign in')

@section('content')
<h1>Sign in</h1>
@php $intended = (string) parse_url((string) session('url.intended'), PHP_URL_PATH); @endphp
@if (preg_match('#^/shifts/\d+/take$#', $intended))
<p role="status">Sign in to claim this shift. Once you're in, we'll take you straight back to it.</p>
@elseif (preg_match('#^/changes/[0-9A-Za-z]+$#', $intended))
<p role="status">Sign in to answer about your shift. Once you're in, we'll take you straight back to it.</p>
@endif
@if (session('status'))
<p role="status">{{ session('status') }}</p>
@endif
<p>Enter your email address and we'll send you a link to sign in. You don't need a password.</p>
<form method="POST" action="{{ route('login-link.request') }}" id="login-form">
@csrf
<x-field name="email" type="email" label="Email address" autocomplete="email" :value="old('email')" />
<button type="submit" class="btn btn-primary" id="send-link">Email me a link</button>
<p class="divider">or</p>
<div class="panel">
<h2>Sign in with a password</h2>
<p class="muted">Anyone can add a password from their profile. Area leads, coordinators and admins always use one.</p>
<x-field name="password" type="password" label="Password" autocomplete="current-password" />
<label class="check"><input type="checkbox" name="remember" value="1"> Keep me signed in on this device</label>
<button type="submit" class="btn" id="password-login" formaction="{{ route('login') }}">Sign in with my password</button>
<a href="{{ route('password.request') }}">Forgot your password?</a>
</div>
</form>
@endsection

@push('scripts')
<script src="{{ asset('js/login.js') }}" defer></script>
@endpush
@endif

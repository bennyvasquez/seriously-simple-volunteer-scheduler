@extends('layouts.app')

@section('title', 'This page was open too long')

@section('content')
<h1>This page was open too long</h1>
<p>To keep your account safe, an open page will stop accepting content being sent as you after a while. That means nothing was submitted. Please go back and try again.</p>
<p class="muted">If that doesn't work, sign in again and start over.</p>
<a class="btn btn-primary" href="{{ route('login') }}">Go to sign in</a>
@endsection

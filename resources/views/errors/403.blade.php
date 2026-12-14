@extends('layouts.app')

@section('title', 'You can\'t open this page')

@section('content')
<h1>You can't open this page</h1>
<p>You don't currently have access to this page. If you think you should, ask a coordinator.</p>
<a class="btn btn-primary" href="{{ route('home') }}">Go to the home page</a>
@endsection

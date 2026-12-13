{{-- The list of areas (wireframe 67), for coordinators and admins: each area's color, name and what it calls its leads, with a link to edit it. The add and edit pages opened from here carry from=list, so saving comes back here. --}}
@extends('layouts.app')

@section('title', 'Areas')
@section('main-class', 'slot-page')

@section('content')
<nav aria-label="Breadcrumb" class="muted"><a href="{{ route('settings') }}">Settings</a> / Areas</nav>
<div class="people-head">
<h1>Areas</h1>
<a href="{{ route('calendar.areas.create', ['from' => 'list']) }}" class="btn btn-primary">Add an area</a>
</div>
@if (session('status'))
<p role="status" class="cal-status">{{ session('status') }}</p>
@endif
<p class="muted">An area is a place or kind of work that needs people, such as Front desk. Every shift belongs to one area.</p>

@if ($areas->isEmpty())
<p>There are no areas yet.</p>
@else
<table class="people-table area-table">
<thead><tr><th scope="col">Area</th><th scope="col">What its leads are called</th><th scope="col">Change it</th></tr></thead>
<tbody>
@foreach ($areas as $area)
<tr>
<td><span class="sw {{ $area->color->cssClass() }}"></span> <strong>{{ $area->name }}</strong></td>
<td>{{ $area->leadTitle() }}</td>
<td><a href="{{ route('calendar.areas.edit', ['area' => $area, 'from' => 'list']) }}">Edit<span class="vh"> {{ $area->name }}</span></a></td>
</tr>
@endforeach
</tbody>
</table>
@endif
@endsection

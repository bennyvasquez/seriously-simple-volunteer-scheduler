{{-- "Your next shifts" on both Homes. $next is HomeController::nextShifts(), $timezone the organization's, and $notices (optional) the open time changes to ask about under the heading; the volunteer's Home asks at the top of the page instead. --}}
<section class="shift-section">
<h2>Your next shifts</h2>
@foreach ($notices ?? [] as $notice)
@include('volunteer._change-ask', ['notice' => $notice, 'level' => 3])
@endforeach
@if ($next->isEmpty())
<p class="muted">You're not on any shifts in the next two weeks.</p>
@else
<div class="shift-cards">
@foreach ($next as $shift)
@include('volunteer._shift-card', ['shift' => $shift, 'action' => 'release', 'tag' => $shift->card_tag])
@endforeach
</div>
@endif
<a class="btn" href="{{ route('my-shifts') }}">All my shifts</a>
</section>

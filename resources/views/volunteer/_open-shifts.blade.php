{{-- "Open shifts you can claim". $open is HomeController::openShifts(), $timezone the organization's, and $heading (optional) replaces the heading. --}}
<section class="shift-section">
<h2>{{ $heading ?? 'Open shifts you can claim' }}</h2>
@forelse ($open as $shift)
@include('volunteer._shift-card', [
    'shift' => $shift,
    'action' => 'take',
    'strong' => $shift->needs_cover,
    'tag' => $shift->needs_cover ? 'Needs cover' : ($shift->has_no_regular ? 'No regular' : null),
    'note' => null,
])
@empty
<p class="muted">No open shifts in the next two weeks.</p>
@endforelse
</section>

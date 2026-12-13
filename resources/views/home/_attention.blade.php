{{-- "Needs attention" on Home for coordinators and admins. $attention is NeedsAttention::grouped(); a group with nothing in it is left out. An urgent item's thick border repeats what its text says ("starts today"). --}}
@php
    $groups = [
        ['heading' => 'Open shifts', 'items' => $attention['shifts'], 'more' => $attention['more_shifts']],
        ['heading' => 'Ready for review', 'items' => $attention['review'], 'more' => 0],
        ['heading' => 'Weekly slots with no regular', 'items' => $attention['slots'], 'more' => $attention['more_slots']],
    ];
    $groups = array_filter($groups, fn (array $group) => $group['items']->isNotEmpty());
@endphp
<section class="panel" aria-labelledby="attention-heading">
<h2 id="attention-heading">Needs attention <span class="muted">in the next {{ \App\Calendar\NeedsAttention::DAYS }} days</span></h2>
@forelse ($groups as $group)
<h3>{{ $group['heading'] }}</h3>
<ul class="link-list">
@foreach ($group['items'] as $item)
<li><a href="{{ $item['url'] }}" class="need{{ $item['urgent'] ? ' urgent' : '' }}"><strong>{{ $item['home_label'] }}</strong> <span class="muted">{{ $item['home_detail'] }}</span></a></li>
@endforeach
@if ($group['more'] > 0)
<li><a href="{{ route('calendar.week') }}">{{ $group['more'] }} more on the Schedule</a></li>
@endif
</ul>
@empty
<p class="muted">Nothing needs attention for the next {{ \App\Calendar\NeedsAttention::DAYS }} days.</p>
@endforelse
</section>

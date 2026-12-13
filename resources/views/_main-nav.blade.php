{{-- The menu on every signed-in page: Home, Schedule and Me, plus People and Settings for coordinators and admins. Those two are left off the phone's bottom menu (.nav-wide), where five don't fit; Home links to both. The area pages count as Settings. It's left out for anyone who can't use those pages yet: not signed in, turned off, or still setting up the password and two-factor that their role needs (User::hasFinishedSecuritySetup(), which EnsureAccountIsSecure also uses). --}}
@php
$navUser = auth()->user();
$showNav = $navUser !== null && $navUser->isActive() && $navUser->hasFinishedSecuritySetup();
$navStaff = $showNav && $navUser->isCoordinator();
$onAreas = request()->routeIs('calendar.areas.*');
@endphp
@if ($showNav)
<nav aria-label="Main" class="main-nav">
<a href="{{ route('home') }}" @if (request()->routeIs('home')) aria-current="page" @endif>Home</a>
<a href="{{ route('calendar.week') }}" @if (request()->routeIs('calendar.*') && ! $onAreas) aria-current="page" @endif>Schedule</a>
@if ($navStaff)
<a href="{{ route('people.index') }}" class="nav-wide" @if (request()->routeIs('people.*')) aria-current="page" @endif>People</a>
<a href="{{ route('settings') }}" class="nav-wide" @if (request()->routeIs('settings') || $onAreas) aria-current="page" @endif>Settings</a>
@endif
<a href="{{ route('account.show') }}" @if (request()->routeIs('account.*')) aria-current="page" @endif>Me</a>
</nav>
@endif

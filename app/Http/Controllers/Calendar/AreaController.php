<?php

namespace App\Http\Controllers\Calendar;

use App\Actions\Scheduling\CreateArea;
use App\Actions\Scheduling\UpdateArea;
use App\Enums\AreaColor;
use App\Http\Controllers\Controller;
use App\Models\Area;
use App\Models\Organization;
use App\Rules\NoWebAddress;
use App\Support\Input;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * The list of areas, and adding and editing them from that list or from the calendar sidebar. A page opened from the list carries `from=list`, so saving or cancelling goes back there; otherwise it goes back to the calendar. The route's can:viewAny middleware lets area leads reach the calendar, and the policy refuses them here: only coordinators and admins list, add or edit areas. The edit page also lists the area's weekly slots that haven't ended, with links to edit each one and add a regular, so a slot with no shifts on the calendar yet can still be reached.
 */
class AreaController extends Controller
{
    use KeepsAreaFilter;

    public function index(Request $request): View
    {
        Gate::forUser($request->user())->authorize('create', Area::class);

        return view('calendar.areas', ['areas' => Area::query()->orderBy('name')->orderBy('id')->get()]);
    }

    public function create(Request $request): View
    {
        Gate::forUser($request->user())->authorize('create', Area::class);

        return view('calendar.area', [
            'area' => null,
            'slots' => collect(),
            'colors' => AreaColor::cases(),
            'areaQuery' => $this->areaQuery($request),
            'fromList' => $this->fromList($request),
            'backDate' => Organization::current()->today()->toDateString(),
        ]);
    }

    public function store(Request $request, CreateArea $createArea): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('create', Area::class);

        $request->validate(['name' => ['required', 'string', 'max:100', new NoWebAddress]], [
            'name.required' => 'Give the area a name.',
            'name.max' => 'Keep the name to 100 characters or fewer.',
            'name.'.NoWebAddress::class => NoWebAddress::MESSAGE,
            'name.*' => 'Give the area a name.',
        ]);

        $area = $createArea->handle($request->user(), Input::string($request, 'name'));

        return $this->back($request)->with('status', "Added {$area->name}.");
    }

    public function edit(Request $request, Area $area): View
    {
        Gate::forUser($request->user())->authorize('update', $area);

        $today = Organization::current()->today()->toDateString();

        return view('calendar.area', [
            'area' => $area,
            // Slots that haven't ended, so a slot with no shifts on the calendar yet can still be found.
            'slots' => $area->weeklySlots()
                ->where(fn ($query) => $query->whereNull('valid_until')->orWhere('valid_until', '>=', $today))
                ->orderBy('weekday')->orderBy('start_time')->orderBy('id')->get(),
            'today' => $today,
            'colors' => AreaColor::cases(),
            'areaQuery' => $this->areaQuery($request),
            'fromList' => $this->fromList($request),
            'backDate' => Organization::current()->today()->toDateString(),
        ]);
    }

    public function update(Request $request, Area $area, UpdateArea $updateArea): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('update', $area);

        $request->validate([
            'name' => ['required', 'string', 'max:100', new NoWebAddress],
            'color' => ['required', Rule::enum(AreaColor::class)],
            'lead_name' => ['nullable', 'string', 'max:40', new NoWebAddress],
        ], [
            'name.required' => 'Give the area a name.',
            'name.max' => 'Keep the name to 100 characters or fewer.',
            'name.'.NoWebAddress::class => NoWebAddress::MESSAGE,
            'name.*' => 'Give the area a name.',
            'color.*' => 'Pick one of the colors listed.',
            'lead_name.'.NoWebAddress::class => NoWebAddress::MESSAGE,
            'lead_name.*' => 'Keep it to 40 characters or fewer.',
        ]);

        $area = $updateArea->handle($request->user(), $area, Input::string($request, 'name'), AreaColor::from(Input::string($request, 'color')), $request->input('lead_name'));

        return $this->back($request)->with('status', "Saved {$area->name}.");
    }

    /** Whether the person opened the form from the list of areas. Only the exact text counts; anything else is the calendar. */
    private function fromList(Request $request): bool
    {
        return Input::string($request, 'from') === 'list';
    }

    /** Where saving goes: the list of areas, or the week with the area filter the person came from. */
    private function back(Request $request): RedirectResponse
    {
        return $this->fromList($request)
            ? redirect()->route('calendar.areas.index')
            : redirect()->route('calendar.week', $this->areaQuery($request));
    }
}

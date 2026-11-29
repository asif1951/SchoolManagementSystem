<?php

namespace App\Http\Controllers\Hr;

use App\Models\Hr\HrOption;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/** HR Setup: the lists the school keeps (designations, organizers, committee types and terms, positions, categories). */
class SettingsController extends Controller
{
    private function allowed(Request $request, string $group): void
    {
        // committee lists belong to whoever manages committees, the rest to whoever manages records
        $this->need($request, in_array($group, ['committee_type', 'position', 'member_category'], true) ? 'hr.committees' : 'hr.manage');
    }

    public function index(Request $request)
    {
        $user = $this->need($request, 'hr.manage', 'hr.committees');
        $groups = collect(HrOption::GROUPS)->filter(fn ($label, $g) => $user->canDo(in_array($g, ['committee_type', 'position', 'member_category'], true) ? 'hr.committees' : 'hr.manage'));

        return Inertia::render('Hr/Settings', [
            'groups' => $groups, 'options' => HrOption::whereIn('group', $groups->keys())->orderBy('sort_order')->orderBy('name')->get()->groupBy('group'),
        ]);
    }

    private function save(Request $request, HrOption $option, string $group)
    {
        $this->allowed($request, $group);
        $this->tidy($request, 'name');
        $d = $request->validate([
            'name' => ['required', 'string', 'max:120', Rule::unique('hr_options', 'name')->where('group', $group)->ignore((int) $option->id)],
            'sort_order' => ['nullable', 'integer', 'between:0,65000'], 'is_active' => ['required', 'boolean'],
            'term_months' => $group === 'committee_type' ? ['required', 'integer', 'between:1,120'] : ['exclude'],
            'remind_days' => $group === 'committee_type' ? ['required', 'integer', 'between:1,365'] : ['exclude'],
            'is_single' => $group === 'position' ? ['required', 'boolean'] : ['exclude'],
            'links_teacher' => $group === 'member_category' ? ['required', 'boolean'] : ['exclude'],
            'is_head' => in_array($group, ['teacher_designation', 'position'], true) ? ['sometimes', 'boolean'] : ['exclude'],
        ]);
        $d['sort_order'] = $d['sort_order'] ?? ((int) HrOption::where('group', $group)->max('sort_order') + 1);
        $option->fill($d + ['group' => $group])->save();

        return back()->with('success', "\"{$option->name}\" saved.");
    }

    public function store(Request $request)
    {
        $group = $request->validate(['group' => ['required', Rule::in(array_keys(HrOption::GROUPS))]])['group'];

        return $this->save($request, new HrOption(), $group);
    }

    public function update(Request $request, HrOption $option)
    {
        return $this->save($request, $option, $option->group);
    }

    public function destroy(Request $request, HrOption $option)
    {
        $this->allowed($request, $option->group);

        try {
            $option->delete();                     // the database refuses while records use it
        } catch (QueryException) {
            return back()->withErrors(['option' => "\"{$option->name}\" is in use. Switch it off instead."]);
        }

        return back()->with('success', 'Deleted.');
    }
}

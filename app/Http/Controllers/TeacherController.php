<?php

namespace App\Http\Controllers;

use App\Models\Hr\Employee;
use App\Services\Translator;
use App\Support\Lists;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** The public Our Teachers and Staff pages. The people on them are HR records with "Show on website" switched on. */
class TeacherController extends Controller
{
    public function teachers(Request $request)
    {
        return $this->listing($request, 'teacher');
    }

    public function staff(Request $request)
    {
        return $this->listing($request, 'staff');
    }

    public function teacher(int $id)
    {
        return $this->profile($id, 'teacher');
    }

    public function staffMember(int $id)
    {
        return $this->profile($id, 'staff');
    }

    private function listing(Request $request, string $kind)
    {
        $f = [
            'search' => mb_substr(trim((string) $request->input('search', '')), 0, 80),
            'designation' => (int) $request->input('designation') ?: '',
        ];
        $like = '%'.addcslashes($f['search'], '%_\\').'%';
        // typed in Bangla: the English writings whose translation holds these words are searched for too
        $also = Translator::sourcesLike($f['search']);

        $query = Employee::query()->onWebsite($kind)
            ->when($f['search'] !== '', fn ($q) => $q->where(fn ($w) => $w->where('name_en', 'like', $like)->orWhere('name_bn', 'like', $like)->orWhereIn('name_en', $also)
                ->orWhereHas('designation', fn ($d) => $d->where('name', 'like', $like)->orWhereIn('name', $also))
                ->orWhereHas('subject', fn ($s) => $s->where('name', 'like', $like)->orWhereIn('name', $also))))
            ->when($f['designation'], fn ($q, $v) => $q->where('designation_id', $v));

        return Inertia::render('PublicPeople', [
            'kind' => $kind,
            'filters' => $f,
            'rows' => Lists::page($query, 12)->through(fn (Employee $e) => $e->websiteCard()),
            'designations' => Employee::query()->onWebsite($kind)->get(['id', 'designation_id'])->pluck('designation')->filter()->unique('id')
                ->map(fn ($d) => ['id' => $d->id, 'name' => $d->name])->values(),
        ]);
    }

    private function profile(int $id, string $kind)
    {
        $person = Employee::query()->onWebsite($kind)->findOrFail($id);

        return Inertia::render('PublicPerson', ['kind' => $kind, 'person' => $person->websiteProfile()]);
    }
}

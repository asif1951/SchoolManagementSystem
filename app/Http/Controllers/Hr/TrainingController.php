<?php

namespace App\Http\Controllers\Hr;

use App\Models\AuditLog;
use App\Models\Hr\Employee;
use App\Models\Hr\HrOption;
use App\Models\Hr\Training;
use App\Services\Hr\Files;
use App\Services\TabulationBuilder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;

/** Teacher ToT and Staff ToT: training records, and who has or has not received a training. */
class TrainingController extends Controller
{
    public function __construct(private Files $files)
    {
    }

    private function kind(string $kind): string
    {
        return $kind === 'teachers' ? 'teacher' : 'staff';
    }

    private function names(string $type)
    {
        return Training::where('participant_type', $type)->distinct()->orderBy('name')->pluck('name');
    }

    public function index(Request $request, string $kind)
    {
        $user = $this->need($request, 'hr.view', 'hr.manage');
        $type = $this->kind($kind);
        $view = $request->input('view') === 'report' ? 'report' : 'records';
        $training = mb_substr(trim((string) $request->input('training')), 0, 150);
        $search = mb_substr(trim((string) $request->input('search')), 0, 80);
        $records = null;

        if ($view === 'records') {
            $records = Training::query()->with('employee:id,uid,name_en,status')->where('participant_type', $type)
                ->when($training !== '', fn ($q) => $q->where('name', $training))
                ->when($search !== '', fn ($q) => $q->whereHas('employee', fn ($e) => $e->where('name_en', 'like', $this->like($search))->orWhere('uid', 'like', $this->like($search))))
                ->orderByDesc('starts_on')->orderByDesc('id')->paginate(25)->withQueryString()
                ->through(fn (Training $t) => $t->only(['id', 'employee_id', 'name', 'organizer', 'duration', 'venue', 'is_master_trainer', 'certificate_name'])
                    + ['starts_on' => $t->starts_on->toDateString(), 'ends_on' => $t->ends_on->toDateString(), 'person' => $t->employee->name_en, 'uid' => $t->employee->uid, 'left' => $t->employee->status !== 'active']);
        }

        $manage = $user->canDo('hr.manage');

        return Inertia::render('Hr/Training', [
            'kind' => $kind, 'view' => $view, 'filters' => ['training' => $training, 'search' => $search], 'names' => $this->names($type),
            'records' => $records, 'report' => $view === 'report' && $training !== '' ? $this->coverage($type, $training) : null,
            'organizers' => HrOption::where('group', 'organizer')->where('is_active', true)->orderBy('sort_order')->pluck('name'),
            'people' => $manage ? Employee::where('kind', $type)->orderByRaw("status = 'active' DESC")->orderBy('name_en')->get(['id', 'uid', 'name_en', 'status']) : [],
            'person' => (int) $request->input('person') ?: null, 'canManage' => $manage,
        ]);
    }

    /** the current people of a kind, split into those who have received the training and those who have not */
    private function coverage(string $type, string $training): array
    {
        $received = Training::where('participant_type', $type)->where('name', $training)->orderBy('starts_on')->get()->groupBy('employee_id');
        $people = Employee::with('designation:id,name')->where('kind', $type)->where('status', 'active')->orderBy('name_en')->get(['id', 'uid', 'name_en', 'phone', 'designation_id']);
        $line = fn (Employee $e) => ['id' => $e->id, 'uid' => $e->uid, 'name' => $e->name_en, 'designation' => $e->designation?->name, 'phone' => $e->phone];

        [$has, $not] = $people->partition(fn ($e) => isset($received[$e->id]));

        return [
            'training' => $training,
            'received' => $has->values()->map(function (Employee $e) use ($line, $received) {
                $last = $received[$e->id]->last();

                return $line($e) + ['ends_on' => $last->ends_on->toDateString(), 'organizer' => $last->organizer, 'master' => $received[$e->id]->contains('is_master_trainer', true), 'times' => $received[$e->id]->count()];
            })->all(),
            'missing' => $not->values()->map($line)->all(),
        ];
    }

    public function print(Request $request, string $kind, TabulationBuilder $school)
    {
        $this->need($request, 'hr.view', 'hr.manage');
        $training = mb_substr(trim((string) $request->input('training')), 0, 150);
        abort_if($training === '', 404);
        $info = $school->school();
        $asked = in_array($request->input('orientation'), ['portrait', 'landscape'], true) ? $request->input('orientation') : 'auto';

        return view('print.hr-training', ['school' => $info, 'frameColor' => $info['color'], 'hasLogo' => (bool) $info['logo'], 'asked' => $asked,
            'orientation' => $asked === 'auto' ? 'portrait' : $asked, 'keep' => $request->except('orientation'), 'who' => $kind === 'teachers' ? 'Teachers' : 'Staff',
            'r' => $this->coverage($this->kind($kind), $training)]);
    }

    private function save(Request $request, string $kind, Training $training)
    {
        $user = $this->need($request, 'hr.manage');
        $type = $this->kind($kind);
        $this->tidy($request, 'name', 'organizer');
        $d = $request->validate([
            'employee_id' => ['required', 'integer', \Illuminate\Validation\Rule::exists('employees', 'id')->where('kind', $type)],
            'name' => ['required', 'string', 'max:150'], 'organizer' => ['required', 'string', 'max:120'],
            'starts_on' => ['required', 'date_format:Y-m-d', 'after:1950-01-01'], 'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on', 'before_or_equal:+2 years'],
            'duration' => ['nullable', 'string', 'max:60'], 'venue' => ['nullable', 'string', 'max:200'], 'is_master_trainer' => ['required', 'boolean'],
            'certificate' => ['nullable', ...Files::DOCUMENT_RULES],
        ]);
        unset($d['certificate']);

        if (blank($d['duration'] ?? null)) {
            $days = (int) Carbon::parse($d['starts_on'])->diffInDays($d['ends_on']) + 1;
            $d['duration'] = $days . ($days === 1 ? ' day' : ' days');
        }

        $same = Training::where('employee_id', $d['employee_id'])->where('name', $d['name'])->whereDate('starts_on', $d['starts_on'])->where('id', '!=', (int) $training->id)->exists();

        if ($same) {
            return back()->withErrors(['name' => 'This person already has this training from that date.']);
        }

        $old = null;

        if ($request->hasFile('certificate')) {
            $old = $training->certificate;
            [$d['certificate'], $d['certificate_name']] = $this->files->document($request->file('certificate'));
        }

        $training->fill($d + ['participant_type' => $type])->save();
        $this->files->delete($old);
        AuditLog::record($training->employee, 'hr.training_saved', ['training' => $training->name], $user->id);

        return back()->with('success', 'Training saved.');
    }

    public function store(Request $request, string $kind)
    {
        return $this->save($request, $kind, new Training());
    }

    public function update(Request $request, string $kind, Training $training)
    {
        abort_unless($training->participant_type === $this->kind($kind), 404);

        return $this->save($request, $kind, $training);
    }

    public function destroy(Request $request, string $kind, Training $training)
    {
        $user = $this->need($request, 'hr.manage');
        abort_unless($training->participant_type === $this->kind($kind), 404);
        AuditLog::record($training->employee, 'hr.training_removed', ['training' => $training->name, 'starts_on' => $training->starts_on->toDateString()], $user->id);
        $training->delete();
        $this->files->delete($training->certificate);

        return back()->with('success', 'Training record removed.');
    }

    public function certificate(Request $request, string $kind, Training $training)
    {
        $this->need($request, 'hr.manage');
        abort_unless($training->participant_type === $this->kind($kind), 404);

        return $this->files->download($training->certificate, $training->certificate_name);
    }
}

<?php

namespace App\Http\Controllers\Sms;

use App\Models\SchoolClass;
use App\Models\Sms\Category;
use App\Models\Sms\Gateway;
use App\Models\Sms\Template;
use App\Models\Student;
use App\Models\StudyGroup;
use App\Services\Sms\Context;
use App\Services\Sms\Outbox;
use App\Services\Sms\Recipients;
use App\Services\Sms\Text;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** SMS Send: choose who, choose or write the wording, see exactly what will go, send now or later. */
class SendController extends SmsController
{
    public function __construct(private Recipients $recipients, private Outbox $outbox)
    {
    }

    public function create(Request $request)
    {
        $this->allow($request, 'sms.send');

        return Inertia::render('Sms/Send', [
            'gateways' => Gateway::where('is_active', true)->orderByDesc('is_default')->orderBy('name')->get(['id', 'name', 'price_per_segment', 'is_default', 'balance', 'driver']),
            'categories' => Category::where('is_active', true)->orderBy('name')->get(['id', 'name', 'code']),
            'templates' => Template::where('is_active', true)->orderBy('name')->get(['id', 'name', 'category_id', 'body']),
            'years' => SchoolClass::query()->distinct()->orderByDesc('academic_year')->pluck('academic_year'),
            'classNames' => SchoolClass::query()->distinct()->pluck('class_name')->sort(SORT_NATURAL)->values(),
            'classes' => SchoolClass::query()->where('status', 'active')->get()->sortBy(fn ($c) => $c->class_name . ' ' . $c->section, SORT_NATURAL)->map(fn ($c) => ['id' => $c->id, 'name' => $c->class_name, 'year' => (string) $c->academic_year, 'label' => $c->full_label])->values(),
            'groups' => StudyGroup::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'exams' => \Illuminate\Support\Facades\DB::table('exams')->orderByDesc('academic_year')->orderBy('sort_order')->limit(60)->get(['id', 'name', 'academic_year']),
            'audiences' => Recipients::AUDIENCES, 'to' => Recipients::TO, 'variables' => Text::VARIABLES,
            'token' => bin2hex(random_bytes(20)),
        ]);
    }

    /** who would get what, before anything is sent */
    public function preview(Request $request)
    {
        $this->allow($request, 'sms.send');
        [$spec, $d] = $this->input($request);
        $r = $this->recipients->resolve($spec);
        $gateway = $d['gateway_id'] ? Gateway::find($d['gateway_id']) : Outbox::defaultGateway();
        $ctx = new Context($d['exam_id'] ?? null, $d['attendance_date'] ?? null);

        $sample = $r['rows']->take(3)->map(function ($row) use ($d, $ctx) {
            $body = Text::fill($d['body'], $row['student'] ? $ctx->forStudent($row['student']) : $ctx->forPerson($row['name']));

            return ['name' => $row['name'], 'phone' => $row['phone'], 'body' => $body, 'segments' => Text::segments($body)[0]];
        })->values();

        $segments = 0;
        if ($r['rows']->count() <= 3000) {
            foreach ($r['rows'] as $row) {
                $segments += max(1, Text::segments(Text::fill($d['body'], $row['student'] ? $ctx->forStudent($row['student']) : $ctx->forPerson($row['name'])))[0]);
            }
        } else {
            $segments = (int) ($sample->avg('segments') * $r['rows']->count());
        }

        return response()->json([
            'count' => $r['rows']->count(), 'invalid' => array_slice($r['invalid'], 0, 30), 'invalid_count' => count($r['invalid']), 'duplicates' => $r['duplicates'],
            'sample' => $sample, 'segments' => $segments, 'cost' => $gateway ? round($segments * (float) $gateway->price_per_segment, 4) : null,
            'balance' => $gateway?->balance, 'people' => $r['rows']->take(25)->map(fn ($x) => ['name' => $x['name'], 'phone' => $x['phone'], 'sub' => $x['sub'] ?? ''])->values(),
        ]);
    }

    public function store(Request $request)
    {
        $this->allow($request, 'sms.send');
        [$spec, $d] = $this->input($request);
        $request->validate(['token' => ['required', 'string', 'size:40'], 'when' => ['required', 'in:now,later'], 'scheduled_at' => ['required_if:when,later', 'nullable', 'date_format:Y-m-d\TH:i']]);

        $gateway = $this->gateway($d['gateway_id']);
        if (! $gateway) {
            return back()->with('error', 'Choose a gateway that is switched on. Add one in SMS Setup first.');
        }

        $at = $request->input('when') === 'later' ? Outbox::utc($request->input('scheduled_at')) : null;
        if ($request->input('when') === 'later' && $at->lte(now()->addMinute())) {
            return back()->withErrors(['scheduled_at' => 'Choose a time at least a minute from now.']);
        }

        $r = $this->recipients->resolve($spec);
        if ($r['rows']->isEmpty()) {
            return back()->with('error', 'There is nobody with a valid number to send to.');
        }

        $made = $this->outbox->make($r['rows'], [
            'body' => $d['body'], 'category_id' => $d['category_id'] ?? null, 'template_id' => $d['template_id'] ?? null, 'gateway_id' => $gateway->id,
            'scheduled_at' => $at, 'user_id' => $request->user()->id, 'token' => $request->input('token'),
            'ctx' => new Context($d['exam_id'] ?? null, $d['attendance_date'] ?? null),
        ]);
        $this->audit($request, 'sms.send', 'sms_batch', $made['batch']->id, 'SMS batch', ['count' => $made['created'], 'when' => $request->input('when'), 'gateway' => $gateway->name]);

        if ($made['again']) {
            return redirect()->route('sms.report.index')->with('success', 'This was already sent. Nothing was sent twice.');
        }

        return redirect()->route('sms.report.index')->with('success', $at
            ? "{$made['created']} message(s) scheduled for " . self::local($at) . '.'
            : "{$made['created']} message(s) are on their way." . ($made['created'] > 15 ? ' Large sends go out in the background.' : ''));
    }

    /** one real message to one number through the chosen gateway */
    public function test(Request $request)
    {
        $this->allow($request, 'sms.send');
        $d = $request->validate(['gateway_id' => ['nullable', 'exists:sms_gateways,id'], 'phone' => ['required', 'string', 'max:30'], 'body' => ['required', 'string', 'max:1000']]);
        $phone = Text::phone($d['phone']);
        if (! $phone) {
            return back()->withErrors(['test_phone' => 'This is not a mobile number.']);
        }
        $gateway = $this->gateway($d['gateway_id'] ?? null);
        if (! $gateway) {
            return back()->with('error', 'Choose a gateway that is switched on.');
        }
        $m = GatewayController::makeTest($request, $gateway, $phone, Text::fill($d['body'], (new Context())->forPerson('Test', ['student_name' => 'Test Student', 'student_id' => '00000000', 'guardian_name' => 'Guardian', 'class_name' => 'Class', 'section_name' => 'A', 'roll_number' => '1', 'exam_name' => 'Exam', 'result' => 'Passed', 'due_amount' => '0', 'amount_paid' => '0', 'receipt_no' => 'R-0'])));

        return $m->status === 'failed' ? back()->with('error', 'Test failed: ' . $m->error) : back()->with('success', 'The gateway accepted the test message.');
    }

    /** a few students matching what is typed, to pick by name or ID */
    public function students(Request $request)
    {
        $this->allow($request, 'sms.send');
        $q = trim((string) $request->input('q'));

        return Student::query()->where('status', 'active')->with('schoolClass')
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('student_name', 'like', "%{$q}%")->orWhere('student_id', 'like', "{$q}%")))
            ->orderByDesc('academic_year')->orderBy('student_name')->limit(15)->get()
            ->map(fn ($s) => ['id' => $s->id, 'label' => $s->student_name, 'sub' => trim(($s->schoolClass?->full_label ?? '') . ' · ' . $s->student_id . ' · ' . $s->academic_year)]);
    }

    private function gateway(?int $id): ?Gateway
    {
        return $id ? Gateway::where('is_active', true)->find($id) : Outbox::defaultGateway();
    }

    /** the validated "who" and "what" of the form */
    private function input(Request $request): array
    {
        $d = $request->validate([
            'audience' => ['required', 'in:' . implode(',', array_keys(Recipients::AUDIENCES))], 'scope' => ['nullable', 'in:all,one'], 'year' => ['nullable', 'digits:4'], 'class_name' => ['nullable', 'string', 'max:60'],
            'class_id' => ['nullable', 'integer'], 'group_id' => ['nullable', 'integer'], 'student_ids' => ['nullable', 'array', 'max:2000'], 'student_ids.*' => ['integer'],
            'to' => ['nullable', 'in:' . implode(',', array_keys(Recipients::TO))], 'numbers' => ['nullable', 'string', 'max:200000'],
            'body' => ['required', 'string', 'max:1000'], 'category_id' => ['nullable', 'exists:sms_categories,id'], 'template_id' => ['nullable', 'exists:sms_templates,id'],
            'gateway_id' => ['nullable', 'exists:sms_gateways,id'], 'exam_id' => ['nullable', 'integer'], 'attendance_date' => ['nullable', 'date'],
        ], ['body.required' => 'Write the message or choose a template.']);

        if ($bad = Text::unknown($d['body'])) {
            abort(back()->withErrors(['body' => 'Unknown detail: {' . implode('}, {', $bad) . '}.']));
        }
        $d['gateway_id'] = isset($d['gateway_id']) ? (int) $d['gateway_id'] : null;

        return [array_intersect_key($d, array_flip(['audience', 'scope', 'year', 'class_name', 'class_id', 'group_id', 'student_ids', 'to', 'numbers'])), $d];
    }
}

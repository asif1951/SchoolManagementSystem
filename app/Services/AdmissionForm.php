<?php

namespace App\Services;

use App\Models\StudentProfile;
use App\Models\User;
use App\Support\Normalize;
use Illuminate\Support\Facades\DB;

/**
 * The admission form: a fixed set of a student's fields, each shown or hidden and required or optional by the
 * school's choice. One form for three purposes:
 *
 *   new      a new admission                      (office: the student is added; online: an application)
 *   update   a change to an existing student's details   (office: saved; online: approved by the office)
 *   readmit  an existing student enrolled in a new session (office: enrolled; online: approved by the office)
 *
 * The student's name and the guardian's mobile are always on the form and always required for a new admission.
 */
class AdmissionForm
{
    public const KINDS = ['new', 'update', 'readmit'];

    /** field => [type, shown by default, required by default]; the order is the order on the form */
    public const FIELDS = [
        'name_en'           => ['text', true, true],
        'name_bn'           => ['text', true, false],
        'dob'               => ['date', true, true],
        'gender'            => ['select', true, true],
        'brn'               => ['text', true, false],
        'religion'          => ['select', true, false],
        'blood_group'       => ['select', true, false],
        'father_name'       => ['text', true, true],
        'mother_name'       => ['text', true, false],
        'guardian_name'     => ['text', true, false],
        'guardian_mobile'   => ['tel', true, true],
        'guardian_relation' => ['text', true, false],
        'present_address'   => ['textarea', true, false],
        'permanent_address' => ['textarea', true, false],
        'previous_school'   => ['text', true, false],
    ];

    /** always shown and required: without them a student cannot be found or reached */
    public const LOCKED = ['name_en', 'guardian_mobile'];

    public const OPTIONS = [
        'gender'      => ['Male', 'Female', 'Other'],
        'religion'    => ['Islam', 'Hinduism', 'Buddhism', 'Christianity', 'Other'],
        'blood_group' => ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'],
    ];

    private ?array $cache = null;

    public function settings(): array
    {
        if ($this->cache !== null) {
            return $this->cache;
        }

        $row = DB::table('admission_form_settings')->first();
        $saved = $row ? (json_decode($row->fields, true) ?: []) : [];
        $fields = [];

        foreach (self::FIELDS as $key => [$type, $show, $required]) {
            $locked = in_array($key, self::LOCKED, true);
            $s = $saved[$key] ?? ['show' => $show, 'required' => $required];
            $shown = $locked || (bool) ($s['show'] ?? $show);
            $fields[$key] = ['show' => $shown, 'required' => $locked || ($shown && (bool) ($s['required'] ?? $required)), 'locked' => $locked, 'type' => $type];
        }

        return $this->cache = [
            'title' => $row->title ?? 'Admission form',
            'title_bn' => $row->title_bn ?? 'ভর্তি ফরম',
            'intro' => $row->intro ?? null,
            'fields' => $fields,
            'online_enabled' => $row ? (bool) $row->online_enabled : true,
            'online_kinds' => $row ? array_values(array_intersect(self::KINDS, json_decode($row->online_kinds, true) ?: [])) : self::KINDS,
        ];
    }

    public function save(array $d, User $by): void
    {
        $fields = [];

        foreach (self::FIELDS as $key => $_) {
            $locked = in_array($key, self::LOCKED, true);
            $show = $locked || (bool) ($d['fields'][$key]['show'] ?? false);
            $fields[$key] = ['show' => $show, 'required' => $locked || ($show && (bool) ($d['fields'][$key]['required'] ?? false))];
        }

        $row = [
            'title' => trim($d['title']), 'title_bn' => ($d['title_bn'] ?? null) ?: null, 'intro' => ($d['intro'] ?? null) ?: null,
            'fields' => json_encode($fields), 'online_enabled' => (bool) ($d['online_enabled'] ?? false),
            'online_kinds' => json_encode(array_values(array_intersect(self::KINDS, $d['online_kinds'] ?? []))),
            'updated_by' => $by->id, 'updated_at' => now(),
        ];

        DB::table('admission_form_settings')->exists()
            ? DB::table('admission_form_settings')->update($row)
            : DB::table('admission_form_settings')->insert($row + ['created_at' => now()]);

        $this->cache = null;
        \App\Models\AuditLog::record($by, 'updated', ['admission_form' => ['online' => $row['online_enabled'], 'kinds' => json_decode($row['online_kinds'])]], $by->id);
    }

    /** the shown fields, in order, for a screen or a printout */
    public function shown(): array
    {
        $out = [];

        foreach ($this->settings()['fields'] as $key => $f) {
            if ($f['show']) {
                $out[] = ['key' => $key, 'type' => $f['type'], 'required' => $f['required'], 'options' => self::OPTIONS[$key] ?? null];
            }
        }

        return $out;
    }

    /**
     * Validation for the student's fields. A new admission asks for the required fields; an update or re-admission
     * asks for nothing but sends only what changed (an empty field means "no change").
     */
    public function rules(string $kind): array
    {
        $base = [
            'name_en' => ['string', 'max:255'], 'name_bn' => ['string', 'max:255'],
            'brn' => ['string', 'max:40', function ($attribute, $value, $fail) {
                if (! Normalize::isValidBrn(Normalize::brn($value))) {
                    $fail(__('student.brn_digits'));
                }
            }],
            'dob' => ['date', 'before:today'],
            'gender' => ['in:' . implode(',', self::OPTIONS['gender'])],
            'religion' => ['in:' . implode(',', self::OPTIONS['religion'])],
            'blood_group' => ['in:' . implode(',', self::OPTIONS['blood_group'])],
            'father_name' => ['string', 'max:255'], 'mother_name' => ['string', 'max:255'], 'guardian_name' => ['string', 'max:255'],
            'guardian_mobile' => ['string', 'max:30', function ($attribute, $value, $fail) {
                if (! preg_match('/^1[3-9]\d{8}$/', (string) Normalize::mobile($value))) {
                    $fail(__('student.mobile_invalid'));
                }
            }],
            'guardian_relation' => ['string', 'max:50'],
            'present_address' => ['string', 'max:1000'], 'permanent_address' => ['string', 'max:1000'],
            'previous_school' => ['string', 'max:255'],
        ];

        $rules = [];

        foreach ($this->settings()['fields'] as $key => $f) {
            if (! $f['show']) {
                continue;
            }

            $required = $kind === 'new' && $f['required'];              // an existing student's record already has what it needs
            $rules[$key] = [$required ? 'required' : 'nullable', ...$base[$key]];
        }

        return $rules;
    }

    /** a student's current values for the form (the full BRN only for someone allowed to see it) */
    public function valuesOf(StudentProfile $p, ?User $viewer): array
    {
        $out = [];

        foreach (array_keys(self::FIELDS) as $key) {
            $v = $p->getAttribute($key);
            $out[$key] = $v instanceof \DateTimeInterface ? $v->format('Y-m-d') : $v;
        }

        if (! $viewer || ! $viewer->canDo('students.view_full_brn')) {
            $out['brn'] = null;                               // never sent back masked: an empty BRN means "unchanged"
        }

        return $out;
    }

    /** only the shown fields of the input, with empty values dropped for an update (they mean "no change") */
    public function pick(array $input, string $kind): array
    {
        $out = [];

        foreach ($this->settings()['fields'] as $key => $f) {
            if (! $f['show'] || ! array_key_exists($key, $input)) {
                continue;
            }

            $v = is_string($input[$key]) ? trim($input[$key]) : $input[$key];

            if ($kind === 'update' && ($v === null || $v === '')) {
                continue;
            }

            $out[$key] = $v === '' ? null : $v;
        }

        return $out;
    }
}

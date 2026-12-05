<?php

namespace App\Services\IdCards;

use App\Models\Hr\Employee;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\WebsiteSetting;
use App\Support\Normalize;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

/** The details printed on a card, read from the student and HR records. Salary, NID and bank details never appear. */
class CardPeople
{
    public const LIMIT = 200;

    public function school(): array
    {
        $s = WebsiteSetting::first();

        return [
            'school_name'    => $s?->school_name ?: config('app.name'),
            'school_motto'   => (string) $s?->school_motto,
            'school_address' => (string) $s?->address,
            'school_phone'   => (string) $s?->phone,
            'school_email'   => (string) $s?->email,
            'logo'           => $s?->school_logo && Storage::disk('public')->exists($s->school_logo) ? $s->school_logo : '',
        ];
    }

    public function search(string $type, ?int $classId, string $term, bool $past = false): Collection
    {
        if ($type === 'student') {
            // without a class or a search word there is nothing sensible to list
            if (! $classId && $term === '') {
                return collect();
            }

            return $this->students()
                ->when(! $past, fn ($q) => $q->where('status', 'active'))
                ->when($classId, fn ($q) => $q->where('class_id', $classId))
                ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w->where('student_id', 'like', $term . '%')
                    ->orWhereHas('profile', fn ($p) => $p->where('name_normalized', 'like', Normalize::name($term) . '%'))))
                ->orderByDesc('academic_year')->orderBy('class_id')->orderByRaw('CAST(roll_number AS UNSIGNED)')->orderBy('id')
                ->limit(self::LIMIT)->get()
                ->map(fn (Student $s) => $this->student($s));
        }

        return $this->employees($type)
            ->when(! $past, fn ($q) => $q->where('status', 'active'))
            ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w->where('uid', 'like', $term . '%')->orWhere('name_en', 'like', '%' . $term . '%')))
            ->orderBy('name_en')->orderBy('id')->limit(self::LIMIT)->get()
            ->map(fn (Employee $e) => $this->employee($e));
    }

    /** @return Collection<int,array> in the order the ids were given; ids that are not current people of this type are left out */
    public function find(string $type, array $ids, bool $past = false): Collection
    {
        $rows = $type === 'student'
            ? $this->students()->when(! $past, fn ($q) => $q->where('status', 'active'))->whereIn('id', $ids)->get()->map(fn (Student $s) => $this->student($s))
            : $this->employees($type)->when(! $past, fn ($q) => $q->where('status', 'active'))->whereIn('id', $ids)->get()->map(fn (Employee $e) => $this->employee($e));

        $byId = $rows->keyBy('person_id');

        return collect($ids)->map(fn ($id) => (int) $id)->unique()->map(fn ($id) => $byId->get($id))->filter()->values();
    }

    public function classes(): array
    {
        // newest session first; inside it, "Class 2" before "Class 10"
        return SchoolClass::query()->where('status', 'active')->get()
            ->sort(fn (SchoolClass $a, SchoolClass $b) => ((int) $b->academic_year <=> (int) $a->academic_year) ?: strnatcasecmp($a->class_name . ' ' . $a->section, $b->class_name . ' ' . $b->section))
            ->map(fn (SchoolClass $c) => ['id' => $c->id, 'label' => trim($c->full_label . ' · ' . $c->academic_year . ($c->shift_medium_label ? ' · ' . $c->shift_medium_label : ''))])
            ->values()->all();
    }

    private function students()
    {
        return Student::query()->with(['profile', 'schoolClass', 'studyGroup:id,name']);
    }

    private function employees(string $type)
    {
        return Employee::query()->with(['designation:id,name', 'subject:id,name'])->where('kind', $type);
    }

    private function student(Student $s): array
    {
        $p = $s->profile;
        $c = $s->schoolClass;
        $detail = collect([$c?->short_label, $s->roll_number ? 'Roll ' . $s->roll_number : null])->filter()->implode(' · ');

        return $this->person($s->id, [
            'name'            => $p?->name_en ?? $s->student_name,
            'name_bn'         => $p?->name_bn,
            'id'              => $p?->code ?? $s->student_id,
            'photo'           => $p?->photo ?? $s->student_photo,
            'class'           => $c?->class_label,
            'section'         => $c?->section_label,
            'class_section'   => $c?->short_label,
            'roll'            => $s->roll_number,
            'session'         => $s->academic_year,
            'group'           => $s->studyGroup?->name ?? $c?->group_name,
            'shift'           => $c?->shift_name,
            'blood_group'     => $p?->blood_group ?: $s->blood_group,
            'dob'             => $p?->dob?->format('d M Y'),
            'gender'          => ucfirst((string) ($p?->gender ?? $s->gender)),
            'father'          => $p?->father_name ?? $s->father_name,
            'mother'          => $p?->mother_name ?? $s->mother_name,
            'guardian'        => $p?->guardian_name ?? $s->guardian_name,
            // the guardian's number from the student's details; a parent's when no guardian number was entered
            'guardian_mobile' => $p?->guardian_mobile ?: ($s->guardian_phone ?: ($s->father_phone ?: $s->mother_phone)),
            'address'         => $p?->present_address ?? $s->present_address,
        ], $detail);
    }

    private function employee(Employee $e): array
    {
        return $this->person($e->id, [
            'name'         => $e->name_en,
            'name_bn'      => $e->name_bn,
            'id'           => $e->uid,
            'photo'        => $e->photo,
            'designation'  => $e->designation?->name,
            'department'   => $e->subject?->name,
            'blood_group'  => $e->blood_group,
            'phone'        => $e->phone,
            'email'        => $e->email,
            'dob'          => $e->date_of_birth?->format('d M Y'),
            'gender'       => ucfirst((string) $e->gender),
            'joining_date' => $e->joining_date?->format('d M Y'),
            'leaving_date' => $e->left_on?->format('d M Y'),
            'father'       => $e->father_name,
            'mother'       => $e->mother_name,
            'address'      => $e->present_address,
        ], (string) $e->designation?->name);
    }

    private function person(int $id, array $data, string $detail): array
    {
        $data = array_map(fn ($v) => (string) $v, $data);

        return ['person_id' => $id, 'name' => $data['name'], 'code' => $data['id'], 'detail' => $detail, 'data' => $data];
    }
}

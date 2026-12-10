<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\OnlineApplication;
use App\Models\Student;
use App\Models\User;
use App\Support\Normalize;
use App\Support\Serial;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Online admission: the public form stores an application; a user with `students.online_admission` approves
 * it (which creates the student and the enrollment through StudentRegistry, so every duplicate rule applies)
 * or rejects it with a remark. The applicant is never told whether a child is already registered.
 */
class OnlineAdmissionService
{
    public function __construct(private StudentRegistry $registry)
    {
    }

    public function submit(array $data, ?string $ip = null): OnlineApplication
    {
        $year = (int) ($data['academic_year'] ?? now()->year);
        $brn = Normalize::brn($data['brn'] ?? null);

        // the same application sent twice (a double click, a retry) is kept once
        $existing = OnlineApplication::where('status', 'pending')->where('academic_year', (string) $year)
            ->whereRaw('LOWER(name_en) = ?', [mb_strtolower(trim($data['name_en']))])
            ->where('guardian_mobile', $data['guardian_mobile'])
            ->when(($data['dob'] ?? null), fn ($q, $d) => $q->whereDate('dob', $d))
            ->first();

        if ($existing) {
            return $existing;
        }

        return OnlineApplication::create([
            'application_no' => Serial::format('OA', $year, Serial::next("application:{$year}"), 5),
            'academic_year'  => (string) $year,
            'class_name'     => $data['class_name'],
            'name_en'        => trim($data['name_en']),
            'name_bn'        => $data['name_bn'] ?? null,
            'brn'            => $brn,
            'dob'            => $data['dob'] ?? null,
            'gender'         => $data['gender'] ?? null,
            'religion'       => $data['religion'] ?? null,
            'father_name'    => $data['father_name'] ?? null,
            'mother_name'    => $data['mother_name'] ?? null,
            'guardian_name'  => $data['guardian_name'] ?? null,
            'guardian_mobile' => $data['guardian_mobile'],
            'guardian_relation' => $data['guardian_relation'] ?? null,
            'present_address' => $data['present_address'] ?? null,
            'previous_school' => $data['previous_school'] ?? null,
            'ip'             => $ip,
            'status'         => 'pending',
            'submitted_at'   => now(),
        ]);
    }

    /**
     * An application from the admission form's landing page. A new admission goes through submit() (same
     * double-send guard); an update or a re-admission names the student the applicant proved they know
     * (student ID and guardian mobile), never one taken from the request.
     */
    public function submitForm(array $data, string $kind, ?int $profileId, ?string $ip = null): OnlineApplication
    {
        $year = (int) ($data['academic_year'] ?? now()->year);

        if ($kind === 'new') {
            $application = $this->submit($data, $ip);
            $application->update(array_filter(['blood_group' => $data['blood_group'] ?? null, 'permanent_address' => $data['permanent_address'] ?? null,
                'class_id' => $data['class_id'] ?? null, 'roll_number' => $data['roll_number'] ?? null]));

            return $application;
        }

        $profile = \App\Models\StudentProfile::findOrFail($profileId);

        // one waiting request of a kind per student: a second one replaces the first's details
        $existing = OnlineApplication::where('status', 'pending')->where('kind', $kind)->where('profile_id', $profile->id)->first();

        $row = [
            'academic_year' => (string) $year, 'class_name' => $kind === 'readmit' ? $data['class_name'] : null,
            'class_id' => $kind === 'readmit' ? ($data['class_id'] ?? null) : null,
            'roll_number' => $kind === 'readmit' ? ($data['roll_number'] ?? null) : null,
            'change_reason' => $kind === 'update' ? ($data['change_reason'] ?? null) : null,
            'name_en' => trim((string) ($data['name_en'] ?? '')) ?: $profile->name_en,
            'guardian_mobile' => ($data['guardian_mobile'] ?? null) ?: $profile->guardian_mobile,
            'brn' => filled($data['brn'] ?? null) ? Normalize::brn($data['brn']) : null,
            'ip' => $ip, 'submitted_at' => now(),
        ];

        foreach (['name_bn', 'dob', 'gender', 'religion', 'blood_group', 'father_name', 'mother_name', 'guardian_name', 'guardian_relation', 'present_address', 'permanent_address', 'previous_school'] as $f) {
            $row[$f] = ($data[$f] ?? null) ?: null;
        }

        if ($existing) {
            $existing->update($row);

            return $existing;
        }

        return OnlineApplication::create($row + [
            'application_no' => Serial::format($kind === 'update' ? 'UP' : 'RA', $year, Serial::next("application:{$kind}:{$year}"), 5),
            'kind' => $kind, 'profile_id' => $profile->id, 'status' => 'pending',
        ]);
    }

    /**
     * What an update or re-admission would change: field => [old, new], only the fields the applicant filled
     * and that differ from the record. Read by the office before approving.
     */
    public function changes(OnlineApplication $a): array
    {
        $profile = $a->profile;

        if (! $profile || $a->kind === 'new') {
            return [];
        }

        $out = [];

        foreach (array_keys(AdmissionForm::FIELDS) as $f) {
            $new = $a->getAttribute($f);
            $new = $new instanceof \DateTimeInterface ? $new->format('Y-m-d') : $new;

            if ($new === null || $new === '') {
                continue;
            }

            $old = $profile->getAttribute($f);
            $old = $old instanceof \DateTimeInterface ? $old->format('Y-m-d') : $old;

            $same = $f === 'guardian_mobile' ? Normalize::mobile((string) $old) === Normalize::mobile((string) $new)
                : ($f === 'brn' ? Normalize::brn((string) $old) === Normalize::brn((string) $new) : trim((string) $old) === trim((string) $new));

            $same || $out[$f] = [$old, $new];
        }

        return $out;
    }

    /**
     * Approve an update (the changes are saved to the student, protected ones following the usual approval
     * rules) or a re-admission (the changes, then a new enrollment in the chosen class).
     *
     * @return array{student: ?Student, applied: array, requested: array}
     */
    public function approveChange(OnlineApplication $application, User $by, ?int $classId = null, ?string $roll = null): array
    {
        $this->can($by);

        return DB::transaction(function () use ($application, $by, $classId, $roll) {
            $application = OnlineApplication::lockForUpdate()->findOrFail($application->id);

            if ($application->status !== 'pending') {
                throw ValidationException::withMessages(['status' => 'This application has already been ' . $application->status . '.']);
            }

            $profile = $application->profile ?? throw ValidationException::withMessages(['status' => 'The student of this application no longer exists.']);
            $changes = array_map(fn ($c) => $c[1], $this->changes($application));
            $result = $changes
                ? $this->registry->update($profile, $changes, $by, "Online request {$application->application_no}" . ($application->change_reason ? ": {$application->change_reason}" : ''), null, 'online')
                : ['applied' => [], 'requested' => []];

            $student = null;

            if ($application->kind === 'readmit') {
                $classId || throw ValidationException::withMessages(['class_id' => 'Choose the class to enroll the student in.']);
                $student = $this->registry->enroll($profile->fresh(), ['class_id' => $classId, 'roll_number' => $roll]);
            }

            $application->update(['status' => 'approved', 'decided_by' => $by->id, 'decided_at' => now(), 'enrollment_id' => $student?->id]);
            AuditLog::record($application, 'approved', ['application' => $application->application_no, 'kind' => $application->kind, 'fields' => array_keys($changes)], $by->id);

            return ['student' => $student, 'applied' => $result['applied'], 'requested' => $result['requested']];
        });
    }

    /**
     * Approve: the student and the enrollment are created and linked to the application.
     *
     * @throws \App\Exceptions\DuplicateStudentException  the child is already registered (or looks like it)
     */
    public function approve(OnlineApplication $application, User $by, int $classId, ?string $roll = null, ?string $overrideReason = null): Student
    {
        $this->can($by);

        return DB::transaction(function () use ($application, $by, $classId, $roll, $overrideReason) {
            $application = OnlineApplication::lockForUpdate()->findOrFail($application->id);

            if ($application->status !== 'pending') {
                throw ValidationException::withMessages(['status' => 'This application has already been ' . $application->status . '.']);
            }

            if (($application->kind ?? 'new') !== 'new') {
                throw ValidationException::withMessages(['status' => 'This is not a new admission; approve it as an update or re-admission.']);
            }

            $student = $this->registry->admit([
                'name_en' => $application->name_en, 'name_bn' => $application->name_bn, 'brn' => $application->brn, 'dob' => $application->dob?->toDateString(),
                'gender' => $application->gender, 'religion' => $application->religion, 'father_name' => $application->father_name, 'mother_name' => $application->mother_name,
                'guardian_name' => $application->guardian_name, 'guardian_mobile' => $application->guardian_mobile, 'guardian_relation' => $application->guardian_relation,
                'present_address' => $application->present_address, 'previous_school' => $application->previous_school,
                'blood_group' => $application->blood_group, 'permanent_address' => $application->permanent_address,
                'class_id' => $classId, 'roll_number' => $roll,
            ], $by, 'online', $overrideReason);

            $application->update([
                'status' => 'approved', 'decided_by' => $by->id, 'decided_at' => now(), 'profile_id' => $student->profile_id, 'enrollment_id' => $student->id,
            ]);

            AuditLog::record($application, 'approved', ['application' => $application->application_no, 'student' => $student->student_id], $by->id);

            return $student;
        });
    }

    public function reject(OnlineApplication $application, User $by, string $remark): OnlineApplication
    {
        $this->can($by);

        if (trim($remark) === '') {
            throw ValidationException::withMessages(['remark' => 'A remark is required to reject an application.']);
        }

        return DB::transaction(function () use ($application, $by, $remark) {
            $application = OnlineApplication::lockForUpdate()->findOrFail($application->id);

            if ($application->status !== 'pending') {
                throw ValidationException::withMessages(['status' => 'This application has already been ' . $application->status . '.']);
            }

            $application->update(['status' => 'rejected', 'decision_remark' => $remark, 'decided_by' => $by->id, 'decided_at' => now()]);
            AuditLog::record($application, 'rejected', ['application' => $application->application_no, 'remark' => $remark], $by->id);

            return $application;
        });
    }

    private function can(User $by): void
    {
        if (! $by->canDo('students.online_admission')) {
            throw new AuthorizationException('You may not decide online applications.');
        }
    }
}

<?php

namespace Tests\Feature;

use App\Models\ClassSubjectTeacher;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesSchoolData;
use Tests\TestCase;

class SubjectTeacherTest extends TestCase
{
    use RefreshDatabase, MakesSchoolData;

    private User $admin;
    private User $classTeacher;   // Asif  — class teacher
    private User $mathTeacher;    // Rahim — teaches Math
    private User $englishTeacher; // Karim — teaches English
    private SchoolClass $class;
    /** @var array<int,Student> */
    private array $students;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin          = $this->makeUser(User::ROLE_ADMIN);
        $this->classTeacher   = $this->makeUser(User::ROLE_TEACHER, ['name' => 'Asif']);
        $this->mathTeacher    = $this->makeUser(User::ROLE_TEACHER, ['name' => 'Rahim']);
        $this->englishTeacher = $this->makeUser(User::ROLE_TEACHER, ['name' => 'Karim']);

        $this->class = $this->makeClass('Class 6', 'A', teacher: $this->classTeacher);
        $this->class->assignSubjectTeacher('Math', $this->mathTeacher);
        $this->class->assignSubjectTeacher('English', $this->englishTeacher);

        $this->students = [
            $this->makeStudent($this->class, 'S1', ['father_name' => 'Secret Father', 'blood_group' => 'O+']),
            $this->makeStudent($this->class, 'S2'),
            $this->makeStudent($this->class, 'S3'),
        ];
    }

    // ------------------------------------------------------------------
    // one teacher, many subjects, many classes
    // ------------------------------------------------------------------

    public function test_one_teacher_can_teach_several_subjects_in_several_classes(): void
    {
        $other = $this->makeClass('Class 7', 'A', teacher: $this->classTeacher);
        $third = $this->makeClass('Class 8', 'A');                        // Rahim does NOT teach here

        $other->assignSubjectTeacher('Math', $this->mathTeacher);
        $other->assignSubjectTeacher('English', $this->mathTeacher);      // Rahim also teaches English in Class 7

        $this->assertEqualsCanonicalizing(['Math', 'English'], $this->mathTeacher->fresh()->taughtSubjects()[$other->id]);
        $this->assertEqualsCanonicalizing(['Math'], $this->mathTeacher->fresh()->taughtSubjects()[$this->class->id]);

        $exam = \App\Models\Exam::create(['academic_year' => (string) $other->academic_year, 'name' => 'Final Examination', 'status' => 'open']);
        foreach ([$this->class, $other, $third] as $c) {
            \Illuminate\Support\Facades\DB::table('exam_classes')->insert(['exam_id' => $exam->id, 'class_id' => $c->id]);
        }

        $this->actingAs($this->mathTeacher)->get("/exam/marks/class-entry?exam={$exam->id}&class={$other->id}")->assertOk();
        $this->actingAs($this->mathTeacher)->get("/exam/marks/class-entry?exam={$exam->id}&class={$third->id}")->assertForbidden();

        $this->actingAs($this->mathTeacher)->get("/exam/marks/entry?exam={$exam->id}")->assertInertia(function ($page) use ($other, $third) {
            $ids = collect($page->toArray()['props']['classes'])->pluck('id');
            $this->assertTrue($ids->contains($this->class->id));
            $this->assertTrue($ids->contains($other->id));
            $this->assertFalse($ids->contains($third->id));
        });
    }

    // ------------------------------------------------------------------
    // assigning (admin screen) + history
    // ------------------------------------------------------------------

    public function test_admin_assigns_changes_and_clears_a_subject_teacher_with_history(): void
    {
        $newTeacher = $this->makeUser(User::ROLE_TEACHER, ['name' => 'Selim']);

        $assign = fn (?int $id) => $this->actingAs($this->admin)->post('/subject-teachers', [
            'class_id' => $this->class->id, 'subject' => 'Math', 'teacher_id' => $id,
        ]);

        $assign($newTeacher->employeeId())->assertSessionHas('success');
        $this->assertSame($newTeacher->employeeId(), $this->class->currentSubjectTeachers()->get('Math')->teacher_id);

        // Rahim lost the subject -> loses access to the sheet
        $exam = \App\Models\Exam::create(['academic_year' => (string) $this->class->academic_year, 'name' => 'Final Examination', 'status' => 'open']);
        \Illuminate\Support\Facades\DB::table('exam_classes')->insert(['exam_id' => $exam->id, 'class_id' => $this->class->id]);
        $this->actingAs($this->mathTeacher->fresh())->get("/exam/marks/class-entry?exam={$exam->id}&class={$this->class->id}")->assertForbidden();

        $assign(null)->assertSessionHas('success');
        $this->assertNull($this->class->currentSubjectTeachers()->get('Math'));

        $history = ClassSubjectTeacher::where('class_id', $this->class->id)->ofSubject('Math')->orderBy('id')->get()->pluck('teacher_name')->all();
        $this->assertSame(['Rahim', 'Selim'], $history);   // both stints kept
    }

    public function test_assignment_rules(): void
    {
        $parent = $this->makeUser(User::ROLE_USER);

        // not a teacher account
        $this->actingAs($this->admin)->post('/subject-teachers', ['class_id' => $this->class->id, 'subject' => 'Math', 'teacher_id' => $parent->employeeId()])
            ->assertSessionHasErrors('teacher_id');

        // a subject the class does not have
        $this->actingAs($this->admin)->post('/subject-teachers', ['class_id' => $this->class->id, 'subject' => 'Astrology', 'teacher_id' => $this->mathTeacher->employeeId()])
            ->assertSessionHas('error');

        // teachers cannot assign teachers
        $this->actingAs($this->classTeacher)->post('/subject-teachers', ['class_id' => $this->class->id, 'subject' => 'Math', 'teacher_id' => null])
            ->assertForbidden();
        $this->actingAs($this->classTeacher)->get('/subject-teachers')->assertForbidden();
        $this->actingAs($this->admin)->get('/subject-teachers')->assertOk();
    }

    public function test_same_teacher_assigned_twice_creates_no_extra_history(): void
    {
        $this->class->assignSubjectTeacher('Math', $this->mathTeacher);
        $this->class->assignSubjectTeacher('Math', $this->mathTeacher);

        $this->assertSame(1, ClassSubjectTeacher::where('class_id', $this->class->id)->ofSubject('Math')->count());
    }

    public function test_next_years_classes_inherit_the_subject_teachers(): void
    {
        $next = $this->makeClass('Class 7', 'A', now()->year + 1);   // pre-existing year? use ensureForYear instead
        $next->delete();

        SchoolClass::ensureForYear(now()->year + 1);

        $copied = SchoolClass::where('academic_year', (string) (now()->year + 1))->where('class_name', 'Class 6')->firstOrFail();

        $this->assertSame('Rahim', $copied->currentSubjectTeachers()->get('Math')->teacher_name);
        $this->assertSame('Karim', $copied->currentSubjectTeachers()->get('English')->teacher_name);
        $this->assertSame('Asif', $copied->class_teacher);
    }
}

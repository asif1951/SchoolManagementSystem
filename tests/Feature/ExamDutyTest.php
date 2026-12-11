<?php

namespace Tests\Feature;

use App\Models\Exam;
use App\Models\Hr\Employee;
use App\Models\SchoolClass;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\MakesSchoolData;
use Tests\TestCase;

/** Exam Duty: the teachers of each room on each exam day, and no teacher in two rooms at the same time. */
class ExamDutyTest extends TestCase
{
    use RefreshDatabase, MakesSchoolData;

    private User $admin;
    private Exam $exam;
    private SchoolClass $one;
    private SchoolClass $two;
    private SchoolClass $three;
    private int $room1;
    private int $room2;
    private int $room3;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = $this->makeUser(User::ROLE_ADMIN);
        [$this->one, $this->two, $this->three] = [$this->makeClass('Class 1', 'A', 2027), $this->makeClass('Class 2', 'A', 2027), $this->makeClass('Class 3', 'A', 2027)];

        foreach ([$this->one, $this->two, $this->three] as $c) {
            foreach (range(1, 2) as $i) {
                $this->makeStudent($c, "{$c->class_name} kid {$i}", ['roll_number' => (string) $i]);
            }
        }

        $math = Subject::findOrCreateByName('Math')->id;
        $this->actingAs($this->admin)->post('/exam', ['academic_year' => '2027', 'name' => 'Half Yearly', 'weight' => 40, 'is_final' => false, 'class_ids' => [$this->one->id, $this->two->id, $this->three->id]])->assertSessionHasNoErrors();
        $this->exam = Exam::firstOrFail();

        // 13 Mar: Class 1 and 2 at 10-12; Class 3 at 14-16 the same day
        foreach ([[$this->one, '10:00', '12:00'], [$this->two, '10:00', '12:00'], [$this->three, '14:00', '16:00']] as [$class, $from, $to]) {
            $this->actingAs($this->admin)->post('/exam/routine', ['exam_id' => $this->exam->id, 'class_id' => $class->id, 'subject_id' => $math, 'date' => '2027-03-13', 'starts_at' => $from, 'ends_at' => $to])->assertSessionHasNoErrors();
        }

        $room = fn (string $name) => DB::table('exam_rooms')->insertGetId(['name' => $name, 'bench_rows' => 1, 'bench_columns' => 2, 'per_bench' => 2, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        [$this->room1, $this->room2, $this->room3] = [$room('Room 1'), $room('Room 2'), $room('Room 3')];
        // Class 1 in Room 1, Class 2 in Room 2, Class 3 in Room 3 (one room each, class by class)
        $this->actingAs($this->admin)->post('/exam/seat-plan', ['exam' => $this->exam->id, 'classes' => [$this->one->id], 'rooms' => [$this->room1]]);
        DB::table('exam_seats')->insert($this->seatsOf($this->two, $this->room2) + []);
    }

    /** seats for a class in a room, added by hand next to the plan made through the screen */
    private function seatsOf(SchoolClass $class, int $room): array
    {
        return \App\Models\Student::where('class_id', $class->id)->pluck('id')->map(fn ($id, $i) => ['exam_id' => $this->exam->id, 'room_id' => $room, 'class_id' => $class->id, 'student_id' => $id, 'bench_row' => 1, 'bench_column' => 1, 'place' => $i + 1])->all();
    }

    private function teacher(string $name): Employee
    {
        return Employee::create(['kind' => 'teacher', 'status' => 'active', 'name_en' => $name, 'gender' => 'Male', 'phone' => '01712345678', 'joining_date' => '2020-01-01']);
    }

    /** save these teachers (all of them, as the screen sends the whole list) for a room of a day */
    private function save(int $room, array $teachers, string $date = '2027-03-13')
    {
        return $this->actingAs($this->admin)->put('/exam/duty', ['exam' => $this->exam->id, 'date' => $date, 'room' => $room, 'teachers' => array_map(fn ($t) => $t->id, $teachers)]);
    }

    public function test_two_teachers_are_given_to_each_room_of_the_day_and_listed(): void
    {
        [$a, $b, $c, $d] = [$this->teacher('Abdul'), $this->teacher('Babul'), $this->teacher('Kamal'), $this->teacher('Dulal')];
        $this->save($this->room1, [$a, $b])->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->save($this->room2, [$c, $d]);

        $page = $this->actingAs($this->admin)->get("/exam/duty?exam={$this->exam->id}&date=2027-03-13")->assertOk()->viewData('page')['props'];
        $this->assertCount(3, $page['days'][0]['classes']);                         // all three classes sit on the 13th
        $byRoom = collect($page['cards'])->keyBy('room');
        $this->assertSame(['Abdul', 'Babul'], collect($byRoom['Room 1']['duties'])->pluck('name')->all());
        $this->assertSame(2, count($byRoom['Room 2']['duties']));
        $this->assertSame(['Class 1 (A): 2'], collect($byRoom['Room 1']['classes'])->map(fn ($c) => $c['label'] . ': ' . $c['n'])->all());
        $this->assertSame('10:00 AM – 12:00 PM', $byRoom['Room 1']['time']);

        $this->actingAs($this->admin)->get("/exam/duty/print?exam={$this->exam->id}&date=2027-03-13")->assertOk()->assertSee('Abdul')->assertSee('Room 2');
    }

    public function test_one_teacher_cannot_watch_two_rooms_at_the_same_time_but_can_at_different_times(): void
    {
        $a = $this->teacher('Abdul');
        $this->save($this->room1, [$a])->assertSessionHasNoErrors();
        $this->save($this->room2, [$a])->assertSessionHasErrors('teacher');           // both rooms sit 10-12
        $this->assertSame(1, DB::table('exam_invigilators')->count());

        // the choice list shows him as busy in Room 2 (never offered), free for Room 3 (14-16)
        DB::table('exam_seats')->insert($this->seatsOf($this->three, $this->room3));
        $cards = collect($this->actingAs($this->admin)->get("/exam/duty?exam={$this->exam->id}&date=2027-03-13")->viewData('page')['props']['cards'])->keyBy('room');
        $this->assertSame('Room 1', ((array) $cards['Room 2']['busy'])[$a->id]);
        $this->assertArrayNotHasKey($a->id, (array) $cards['Room 3']['busy']);
        $this->save($this->room3, [$a])->assertSessionHasNoErrors();
        $this->assertSame(2, DB::table('exam_invigilators')->count());
    }

    public function test_a_room_is_changed_or_emptied_and_only_current_teachers_can_be_chosen(): void
    {
        $a = $this->teacher('Abdul');
        $gone = $this->teacher('Old');
        $gone->update(['status' => 'resigned']);
        $this->save($this->room1, [$gone])->assertSessionHasErrors('teacher');
        $this->save($this->room1, [$a]);
        $this->save($this->room1, [$a]);                                              // twice is still once
        $this->assertSame(1, DB::table('exam_invigilators')->count());

        $this->save($this->room1, [$a], '2027-03-14')->assertSessionHasErrors('teacher');   // no paper that day
        $this->save($this->room1, [])->assertSessionHas('success');          // an empty list takes everybody off
        $this->assertSame(0, DB::table('exam_invigilators')->count());

        $this->actingAs($this->makeUser(User::ROLE_CASHIER))->get("/exam/duty?exam={$this->exam->id}")->assertForbidden();
    }
}

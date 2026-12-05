<?php

namespace Tests\Feature;

use App\Models\IdCards\Card;
use App\Models\IdCards\CardBatch;
use App\Models\IdCards\CardDesign;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\MakesSchoolData;
use Tests\TestCase;

class IdCardTest extends TestCase
{
    use RefreshDatabase, MakesSchoolData;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->makeUser(User::ROLE_ADMIN);
    }

    private function layout(array $element = []): array
    {
        return ['orientation' => 'portrait', 'radius' => 20, 'front' => ['bg' => ['color' => '#ffffff'], 'elements' => [
            $element + ['id' => 'a', 'type' => 'text', 'x' => 10, 'y' => 10, 'w' => 300, 'h' => 40, 'text' => '{name}'],
        ]], 'back' => ['enabled' => false, 'elements' => []]];
    }

    private function user(array $abilities): User
    {
        static $n = 0;
        $role = Role::create(['slug' => 'idc' . ++$n, 'name' => 'Idc ' . $n, 'abilities' => $abilities]);
        \Illuminate\Support\Facades\Cache::forget('roles.map');

        return $this->makeUser($role->slug);
    }

    public function test_only_those_with_permission_reach_the_module(): void
    {
        $plain = $this->makeUser(User::ROLE_USER);

        foreach (['/id-cards/student', '/id-cards/designs', '/id-cards/history', '/id-cards/people?type=student&q=ab'] as $url) {
            $this->actingAs($plain)->get($url)->assertForbidden();
        }

        $viewer = $this->user(['idcards.view']);
        $this->actingAs($viewer)->get('/id-cards/history')->assertOk();
        $this->actingAs($viewer)->get('/id-cards/student')->assertForbidden();
        $this->actingAs($viewer)->post('/id-cards/designs', [])->assertForbidden();

        foreach (['/id-cards/student', '/id-cards/teacher', '/id-cards/staff', '/id-cards/designs', '/id-cards/designs/new?type=teacher', '/id-cards/history'] as $url) {
            $this->actingAs($this->admin)->get($url)->assertOk();
        }
        $this->actingAs($this->admin)->get('/id-cards')->assertRedirect('/id-cards/student');
    }

    public function test_a_design_is_saved_changed_copied_and_cleaned(): void
    {
        $this->actingAs($this->admin)->post(route('idcards.designs.store'), ['name' => 'Blue', 'type' => 'student', 'layout' => $this->layout([
            'color' => 'red;}body{', 'font' => 'evil', 'x' => 999999,
        ])])->assertRedirect()->assertSessionHasNoErrors();

        $design = CardDesign::firstOrFail();
        $el = $design->layout['front']['elements'][0];
        $this->assertTrue($design->is_default);
        $this->assertSame('#111827', $el['color']);
        $this->assertSame('figtree', $el['font']);
        $this->assertSame(1800, $el['x']);

        // a picture can only be one that was uploaded here
        $this->put(route('idcards.designs.update', $design->id), ['name' => 'Blue 2', 'type' => 'staff', 'layout' => $this->layout(['type' => 'image', 'source' => 'upload', 'src' => 'https://example.com/x.png'])])
            ->assertSessionHasNoErrors();
        $this->assertSame('', $design->fresh()->layout['front']['elements'][0]['src']);
        $this->assertSame('student', $design->fresh()->type);

        $this->post(route('idcards.designs.copy', $design->id));
        $copy = CardDesign::where('id', '!=', $design->id)->firstOrFail();
        $this->post(route('idcards.designs.default', $copy->id));
        $this->assertTrue($copy->fresh()->is_default);
        $this->assertFalse($design->fresh()->is_default);

        $this->get(route('idcards.designs.edit', $design->id))->assertOk()->assertInertia(fn (Assert $p) => $p->component('IdCards/Editor')->where('design.name', 'Blue 2'));

        $this->post(route('idcards.designs.store'), ['name' => 'Empty', 'type' => 'student', 'layout' => ['front' => ['elements' => []]]])->assertSessionHasErrors('layout');

        $this->delete(route('idcards.designs.destroy', $design->id));
        $this->assertSame(1, CardDesign::count());
    }

    public function test_pictures_are_uploaded_as_png(): void
    {
        Storage::fake('public');

        $path = $this->actingAs($this->admin)->postJson(route('idcards.designs.upload'), ['image' => UploadedFile::fake()->image('sign.jpg', 200, 80)])->assertOk()->json('path');
        $this->assertMatchesRegularExpression('#^idcards/[A-Za-z0-9]{40}\.png$#', $path);
        Storage::disk('public')->assertExists($path);

        $this->postJson(route('idcards.designs.upload'), ['image' => UploadedFile::fake()->create('x.svg', 5, 'image/svg+xml')])->assertStatus(422);
    }

    public function test_cards_are_issued_kept_in_history_printed_and_cancelled(): void
    {
        $class = $this->makeClass('Class 6', 'A');
        $a = $this->makeStudent($class, 'Rahim Uddin');
        $b = $this->makeStudent($class, 'Karima Khatun');

        $this->actingAs($this->admin)->getJson(route('idcards.people', ['type' => 'student', 'class_id' => $class->id]))
            ->assertOk()->assertJsonCount(2)->assertJsonPath('0.data.name', 'Rahim Uddin')->assertJsonPath('0.card', null);

        $this->post(route('idcards.issue'), ['type' => 'student', 'ids' => [$a->id, $b->id], 'layout' => $this->layout(), 'design_name' => 'Violet', 'valid_until' => now()->addYear()->toDateString()])
            ->assertSessionHasNoErrors()->assertRedirect();

        $batch = CardBatch::firstOrFail();
        $cards = $batch->cards()->get();
        $this->assertCount(2, $cards);
        $this->assertSame('ID-' . now()->year . '-00001', $cards[0]->serial);
        $this->assertSame($cards[0]->serial, $cards[0]->data['serial']);

        $this->get(route('idcards.print', $batch->id))->assertOk()->assertInertia(fn (Assert $p) => $p->component('IdCards/Print')->has('cards', 2));
        $this->get(route('idcards.print', ['batch' => $batch->id, 'card' => $cards[1]->id]))->assertInertia(fn (Assert $p) => $p->has('cards', 1)->where('cards.0.name', 'Karima Khatun'));

        $this->postJson(route('idcards.printed', $batch->id), ['ids' => [$cards[0]->id]])->assertNoContent();
        $this->assertSame(1, $cards[0]->fresh()->print_count);
        $this->assertSame(0, $cards[1]->fresh()->print_count);

        $this->post(route('idcards.void', $cards[0]->id), ['reason' => 'Lost'])->assertSessionHasNoErrors();
        $this->assertNotNull($cards[0]->fresh()->voided_at);

        $this->get(route('idcards.history', ['status' => 'void']))->assertInertia(fn (Assert $p) => $p->has('cards.data', 1)->where('cards.data.0.status', 'void'));
        $this->get(route('idcards.history', ['status' => 'valid']))->assertInertia(fn (Assert $p) => $p->has('cards.data', 1)->where('cards.data.0.name', 'Karima Khatun'));
        $this->get(route('idcards.history', ['q' => 'Rahim']))->assertInertia(fn (Assert $p) => $p->has('cards.data', 1));
    }

    public function test_blood_group_and_guardian_number_come_from_the_students_details(): void
    {
        $class = $this->makeClass('Class 7', 'A');
        $kid = $this->makeStudent($class, 'Sumi Akter', ['father_phone' => '01811111111']);

        $this->actingAs($this->admin)->post(route('idcards.issue'), ['type' => 'student', 'ids' => [$kid->id], 'layout' => $this->layout()])->assertSessionHasNoErrors();
        $card = Card::firstOrFail();
        $this->assertSame('01811111111', $card->data['guardian_mobile']);
        $this->assertSame('', $card->data['blood_group']);

        // entered later: the reprint shows it
        $kid->profile->update(['blood_group' => 'O+']);
        $this->get(route('idcards.print', $card->batch_id))->assertInertia(fn (Assert $p) => $p->where('cards.0.data.blood_group', 'O+'));
    }

    public function test_a_saved_design_is_copied_into_the_batch_and_teachers_get_cards(): void
    {
        $teacher = $this->makeUser(User::ROLE_TEACHER, ['name' => 'Salma Teacher']);
        $record = $this->hrRecord($teacher);
        $design = CardDesign::create(['name' => 'Staff room', 'type' => 'teacher', 'layout' => app(\App\Services\IdCards\CardLayout::class)->clean($this->layout())]);

        // a teacher is not a member of staff
        $this->actingAs($this->admin)->post(route('idcards.issue'), ['type' => 'staff', 'ids' => [$record->id], 'layout' => $this->layout()])->assertSessionHasErrors('ids');

        $this->post(route('idcards.issue'), ['type' => 'teacher', 'ids' => [$record->id], 'design_id' => $design->id])->assertSessionHasNoErrors();
        $design->delete();

        $batch = CardBatch::firstOrFail();
        $this->assertSame('Staff room', $batch->design_name);
        $this->assertSame('{name}', $batch->layout['front']['elements'][0]['text']);
        $this->assertSame('Salma Teacher', Card::firstOrFail()->person_name);
        $this->assertArrayNotHasKey('basic_salary', Card::firstOrFail()->data);
    }

    public function test_teacher_and_staff_cards_carry_the_blood_group_from_hr(): void
    {
        $record = $this->hrRecord($this->makeUser(User::ROLE_TEACHER, ['name' => 'Salma Teacher']));
        $this->actingAs($this->admin)->post(route('idcards.issue'), ['type' => 'teacher', 'ids' => [$record->id], 'layout' => $this->layout()])->assertSessionHasNoErrors();
        $card = Card::firstOrFail();
        $this->assertSame('', $card->data['blood_group']);

        $record->update(['blood_group' => 'AB-']);
        $this->get(route('idcards.print', $card->batch_id))->assertInertia(fn (Assert $p) => $p->where('cards.0.data.blood_group', 'AB-'));
    }

    public function test_a_design_saved_before_gets_the_blood_line_where_there_is_room(): void
    {
        $line = fn (string $id, int $x, int $y, string $text) => ['id' => $id, 'type' => 'text', 'x' => $x, 'y' => $y, 'w' => 150, 'h' => 34, 'text' => $text];
        $elements = [$line('a', 76, 576, 'ID No'), $line('b', 232, 576, '{id}'), $line('c', 76, 612, 'Mobile'), $line('d', 232, 612, '{phone}')];
        $clean = fn (array $els) => app(\App\Services\IdCards\CardLayout::class)->clean(['front' => ['elements' => $els]]);

        $free = CardDesign::create(['name' => 'Free', 'type' => 'staff', 'layout' => $clean($elements)]);
        $full = CardDesign::create(['name' => 'Full', 'type' => 'staff', 'layout' => $clean([...$elements, $line('e', 76, 648, 'Principal')])]);

        $migration = require database_path('migrations/2027_01_10_100000_add_blood_group_to_employees.php');
        $run = fn () => (fn () => $this->addLineToSavedDesigns())->call($migration);
        $run();
        $run();

        $added = collect($free->fresh()->layout['front']['elements'])->where('y', 648)->pluck('text')->all();
        $this->assertSame(['Blood', '{blood_group}'], array_values($added));
        $this->assertCount(5, $full->fresh()->layout['front']['elements']);
    }
}

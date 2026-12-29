<?php

namespace Tests\Feature;

use App\Models\ContactMessage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** The pages of the website's Student menu, and the messages of the Contact page on the dashboard. */
class StudentPagesTest extends TestCase
{
    use RefreshDatabase;

    private function amount(string $head, string $class, float $amount, array $more = []): void
    {
        DB::table('fee_amounts')->insert($more + ['academic_year' => (string) now('Asia/Dhaka')->year, 'fee_head_id' => DB::table('fee_heads')->where('name_en', $head)->value('id'), 'class_name' => $class, 'amount' => $amount]);
    }

    public function test_tuition_fees_come_from_the_fee_setup(): void
    {
        $this->get('/tuition-fees')->assertOk()->assertInertia(fn ($p) => $p->component('PublicFees')->has('fees', 0));

        $this->amount('Tuition Fee', 'Class 10', 900);
        $this->amount('Tuition Fee', 'Class 6', 500);
        $this->amount('Tuition Fee', 'Class 6', 600, ['section' => 'B']);
        $this->amount('Examination Fee', 'Class 6', 300);
        $this->amount('Admission Fee', 'Class 6', 0);                     // nothing to pay: not shown
        $this->amount('Tuition Fee', 'Class 6', 111, ['academic_year' => '2001']);

        $this->get('/tuition-fees')->assertInertia(fn ($p) => $p->where('filters.class', 'Class 6')->where('classes.1.key', 'Class 10')->has('years', 2)
            ->has('fees', 2)->where('fees.0.name', 'Tuition Fee')->where('fees.0.type', 'monthly')->has('fees.0.amounts', 2)
            ->where('fees.0.amounts.0.amount', 500)->where('fees.0.amounts.1.section', 'B')->where('fees.1.amounts.0.amount', 300));
        $this->get('/tuition-fees?class=Class 10')->assertInertia(fn ($p) => $p->has('fees', 1)->where('fees.0.amounts.0.amount', 900));
        $this->get('/tuition-fees?class=Nope&year=x')->assertOk()->assertInertia(fn ($p) => $p->where('filters.class', 'Class 6'));

        // a fee head switched off leaves the page
        DB::table('fee_heads')->where('name_en', 'Examination Fee')->update(['is_active' => false]);
        $this->get('/tuition-fees')->assertInertia(fn ($p) => $p->has('fees', 1));
    }

    public function test_the_exam_system_page_carries_the_grading_scale(): void
    {
        $this->get('/exam-system')->assertInertia(fn ($p) => $p->has('grades', 7)->where('grades.0.grade', 'A+')->where('grades.0.marks', '80 – 100')
            ->where('grades.1.marks', '70 – 79')->where('grades.6.fail', true)->where('grades.6.marks', '0 – 32'));
        $this->get('/student-uniform')->assertInertia(fn ($p) => $p->has('grades', 0));
    }

    public function test_a_student_page_is_written_in_the_admin_panel(): void
    {
        $url = '/website-management/student-pages/student-uniform';
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->post($url, ['title' => 'Boys', 'body' => 'White shirt', 'published' => true])->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->actingAs($admin)->post($url, ['title' => 'Draft', 'body' => 'Not yet', 'published' => false])->assertSessionHasNoErrors();
        $this->actingAs($admin)->get($url)->assertInertia(fn ($p) => $p->where('group', 'student')->has('kinds', 6)->where('rows.total', 2));
        $this->get('/student-uniform')->assertInertia(fn ($p) => $p->where('rows.total', 1)->where('rows.data.0.body', 'White shirt'));

        $this->actingAs(User::factory()->create(['role' => 'teacher']))->get($url)->assertForbidden();
    }

    public function test_a_message_of_the_contact_page_reaches_the_dashboard_at_once(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->get('/dashboard')->assertInertia(fn ($p) => $p->has('messages', 0)->where('unreadMessages', 0));

        auth()->logout();
        $this->post('/contact', ['name' => 'Parent', 'email' => 'parent@example.com', 'subject' => 'Admission', 'message' => str_repeat('Hello school ', 40)])->assertSessionHasNoErrors();
        $message = ContactMessage::firstOrFail();
        $this->get('/contact')->assertInertia(fn ($p) => $p->where('unreadMessages', 0));     // a visitor learns nothing

        $this->actingAs($admin)->get('/dashboard')->assertInertia(fn ($p) => $p->where('unreadMessages', 1)->has('messages', 1)
            ->where('messages.0.name', 'Parent')->where('messages.0.status', 'new')->where('messages.0.message', fn ($m) => mb_strlen($m) <= 143));
        $this->actingAs($admin)->get("/website-management/messages?open={$message->id}")->assertInertia(fn ($p) => $p->where('opened.id', $message->id));
        $this->actingAs($admin)->get('/website-management/messages?open=999')->assertOk()->assertInertia(fn ($p) => $p->where('opened', null));

        $this->actingAs($admin)->post("/website-management/messages/{$message->id}/read");
        $this->actingAs($admin)->get('/dashboard')->assertInertia(fn ($p) => $p->where('unreadMessages', 0)->where('messages.0.status', 'read'));
    }

    public function test_messages_stay_hidden_from_those_who_do_not_manage_the_website(): void
    {
        ContactMessage::create(['name' => 'Parent', 'email' => 'parent@example.com', 'message' => 'Private words', 'status' => 'new']);
        $user = User::factory()->create(['role' => 'teacher']);
        $user->forceFill(['extra_abilities' => ['dashboard.view']])->save();

        $this->actingAs($user)->get('/dashboard')->assertOk()->assertDontSee('Private words')
            ->assertInertia(fn ($p) => $p->where('messages', null)->where('unreadMessages', 0));
    }
}

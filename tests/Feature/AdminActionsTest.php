<?php

namespace Tests\Feature;

use App\Models\ContactMessage;
use App\Models\Notice;
use App\Models\SchoolClass;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\MakesSchoolData;
use Tests\TestCase;

/**
 * Regression tests for admin actions that used to be wired through closures
 * passing the wrong arguments to their controllers (so they threw TypeErrors).
 */
class AdminActionsTest extends TestCase
{
    use RefreshDatabase, MakesSchoolData;

    private function admin(): User
    {
        return $this->makeUser(User::ROLE_ADMIN);
    }

    public function test_messages_can_be_marked_read_unread_and_deleted(): void
    {
        $msg = ContactMessage::create(['name' => 'A', 'email' => 'a@example.com', 'message' => 'hi', 'status' => 'new']);

        $this->actingAs($this->admin())->post("/website-management/messages/{$msg->id}/read")->assertSessionHas('success');
        $this->assertSame('read', $msg->fresh()->status);

        $this->actingAs($this->admin())->post("/website-management/messages/{$msg->id}/unread")->assertSessionHas('success');
        $this->assertSame('new', $msg->fresh()->status);

        $this->actingAs($this->admin())->delete("/website-management/messages/{$msg->id}")->assertSessionHas('success');
        $this->assertModelMissing($msg);
    }

    public function test_notice_featured_flag_toggles_and_notice_can_be_deleted(): void
    {
        $notice = Notice::create(['title' => 'Holiday', 'notice_date' => now()->toDateString(), 'featured' => false, 'status' => 'published']);

        $this->actingAs($this->admin())->post("/website-management/notices/{$notice->id}/toggle-featured")->assertSessionHas('success');
        $this->assertTrue((bool) $notice->fresh()->featured);

        $this->actingAs($this->admin())->delete("/website-management/notices/{$notice->id}")->assertSessionHas('success');
        $this->assertModelMissing($notice);
    }

    public function test_the_website_shows_only_the_hr_people_switched_on(): void
    {
        $person = fn (array $d) => \App\Models\Hr\Employee::create($d + ['kind' => 'teacher', 'status' => 'active', 'phone' => '01712345678', 'email' => 'a@x.test']);
        $person(['name_en' => 'Shown Sir', 'show_on_website' => true]);
        $person(['name_en' => 'Hidden Sir', 'show_on_website' => false]);
        $person(['name_en' => 'Gone Sir', 'show_on_website' => true, 'status' => 'retired']);

        $this->get('/teachers')->assertOk()->assertInertia(fn ($page) => $page->has('rows.data', 1)->where('rows.data.0.name', 'Shown Sir')->where('rows.data.0.phone', null)->where('rows.data.0.email', null));
    }

    public function test_empty_class_can_be_deleted_via_both_class_screens(): void
    {
        $a = $this->makeClass('Class 1', 'A');
        $b = $this->makeClass('Class 2', 'A');

        $this->actingAs($this->admin())->delete("/classes/{$a->id}")->assertSessionHas('success');
        $this->actingAs($this->admin())->delete("/classesmanagement/{$b->id}")->assertSessionHas('success');

        $this->assertSame(0, SchoolClass::count());
    }

    public function test_class_with_students_is_protected_on_both_class_screens(): void
    {
        $a = $this->makeClass('Class 1', 'A');
        $this->makeStudent($a);

        $this->actingAs($this->admin())->delete("/classes/{$a->id}")->assertSessionHas('error');
        $this->actingAs($this->admin())->delete("/classesmanagement/{$a->id}")->assertSessionHas('error');

        $this->assertModelExists($a);
    }


}

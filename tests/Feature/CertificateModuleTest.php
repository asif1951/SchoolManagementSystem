<?php

namespace Tests\Feature;

use App\Models\Certificates\Issue;
use App\Models\Certificates\Template;
use App\Models\Certificates\Type;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\MakesSchoolData;
use Tests\TestCase;

class CertificateModuleTest extends TestCase
{
    use RefreshDatabase, MakesSchoolData;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->makeUser(User::ROLE_ADMIN);
    }

    private function layout(): array
    {
        return ['orientation' => 'landscape', 'front' => ['bg' => ['color' => '#ffffff'], 'elements' => [
            ['id' => 'a', 'type' => 'text', 'x' => 10, 'y' => 10, 'w' => 600, 'h' => 200, 'text' => '{body}', 'wrap' => true],
            ['id' => 'b', 'type' => 'text', 'x' => 10, 'y' => 300, 'w' => 300, 'h' => 40, 'text' => 'No: {number}'],
            ['id' => 'c', 'type' => 'image', 'x' => 10, 'y' => 400, 'w' => 80, 'h' => 80, 'source' => 'upload', 'src' => 'https://example.com/x.png'],
        ]]];
    }

    private function as(array $abilities): User
    {
        static $n = 0;
        $role = Role::create(['slug' => 'crt' . ++$n, 'name' => 'Crt ' . $n, 'abilities' => $abilities]);
        \Illuminate\Support\Facades\Cache::forget('roles.map');

        return $this->makeUser($role->slug);
    }

    private function issueTo(Type $type, array $extra): void
    {
        $this->actingAs($this->admin)->post(route('certs.issue.store'), $extra + ['type_id' => $type->id, 'layout' => $this->layout(), 'title' => $type->title, 'body' => $type->body])
            ->assertSessionHasNoErrors();
    }

    public function test_each_page_needs_its_permission(): void
    {
        $this->actingAs($this->makeUser(User::ROLE_USER));
        foreach (['/certificates/types', '/certificates/templates', '/certificates/issue', '/certificates/delivery', '/certificates/report', '/certificates/report/export'] as $url) {
            $this->get($url)->assertForbidden();
        }

        $this->actingAs($this->as(['certificates.view']))->get('/certificates/report')->assertOk();
        $this->get('/certificates/delivery')->assertForbidden();
        $this->post('/certificates/delivery', ['ids' => [1], 'status' => 'ready'])->assertForbidden();

        $this->actingAs($this->admin);
        $student = Type::where('code', 'TST')->firstOrFail();
        foreach (['/certificates/types', '/certificates/templates', "/certificates/templates/new?type={$student->id}", "/certificates/issue?type={$student->id}", '/certificates/delivery', '/certificates/report'] as $url) {
            $this->get($url)->assertOk();
        }
        $this->get('/certificates')->assertRedirect(route('certs.issue.create'));
    }

    public function test_types_are_set_up_filtered_and_kept_once_used(): void
    {
        $this->actingAs($this->admin)->post(route('certs.types.store'), ['name' => 'Sports', 'code' => 'spt', 'audience' => 'other', 'title' => 'Sports', 'body' => 'Awarded to {name}.', 'is_active' => true])
            ->assertSessionHasNoErrors();
        $type = Type::where('code', 'SPT')->firstOrFail();

        $this->get(route('certs.types.index', ['search' => 'Sport']))->assertInertia(fn (Assert $p) => $p->has('types.data', 1));
        $this->get(route('certs.types.index', ['audience' => 'teacher']))->assertInertia(fn (Assert $p) => $p->has('types.data', 1));
        $this->post(route('certs.types.store'), ['name' => 'Other', 'code' => 'SPT', 'audience' => 'other', 'title' => 'x', 'body' => 'x', 'is_active' => true])->assertSessionHasErrors('code');

        $this->issueTo($type, ['names' => "Abdul Karim\nSalma Begum | Guest"]);
        $this->assertSame(2, $type->issues()->count());

        $this->put(route('certs.types.update', $type->id), ['name' => 'Sports', 'code' => 'XYZ', 'audience' => 'other', 'title' => 'Sports', 'body' => 'x', 'is_active' => true])->assertSessionHasErrors('code');
        $this->delete(route('certs.types.destroy', $type->id))->assertSessionHas('error');
        $this->assertNotNull($type->fresh());
    }

    public function test_a_template_is_saved_and_cleaned(): void
    {
        $type = Type::where('code', 'TST')->firstOrFail();
        $this->actingAs($this->admin)->post(route('certs.templates.store'), ['name' => 'Gold', 'type_id' => $type->id, 'layout' => $this->layout()])->assertSessionHasNoErrors();

        $template = Template::firstOrFail();
        $this->assertTrue($template->is_default);
        $this->assertSame('a4', $template->layout['paper']);
        $this->assertTrue($template->layout['front']['elements'][0]['wrap']);
        $this->assertSame('', $template->layout['front']['elements'][2]['src']);

        $this->post(route('certs.templates.copy', $template->id));
        $this->get(route('certs.templates.index', ['search' => 'copy']))->assertInertia(fn (Assert $p) => $p->has('templates.data', 1));
    }

    public function test_certificates_get_numbers_wording_delivery_and_an_online_copy(): void
    {
        $class = $this->makeClass('Class 9', 'A');
        $kid = $this->makeStudent($class, 'Sumi Akter', ['gender' => 'Female', 'father_name' => 'Rahim', 'mother_name' => 'Karima', 'father_phone' => '01811111111']);
        $type = Type::where('code', 'TST')->firstOrFail();

        $this->issueTo($type, ['ids' => [$kid->id]]);
        $this->issueTo($type, ['ids' => [$kid->id]]);
        [$first, $second] = Issue::orderBy('id')->get()->all();
        $year = now()->year;
        $this->assertSame("TST-{$year}-00001", $first->number);
        $this->assertSame("TST-{$year}-00002", $second->number);
        $this->assertStringContainsString('Sumi Akter, daughter of Rahim and Karima', $first->data['body']);
        $this->assertStringContainsString('she bears a good moral character', $first->data['body']);

        $this->get(route('certs.print', $first->batch_id))->assertInertia(fn (Assert $p) => $p->where('issues.0.data.verify', route('certificate.verify', $first->token)));
        $this->post(route('certs.printed', $first->batch_id), ['ids' => [$first->id]])->assertNoContent();
        $this->assertSame('ready', $first->fresh()->delivery_status);

        $this->post(route('certs.deliver'), ['ids' => [$first->id], 'status' => 'delivered'])->assertSessionHasErrors('method');
        $this->post(route('certs.deliver'), ['ids' => [$first->id], 'status' => 'delivered', 'method' => 'hand', 'recipient' => 'Rahim'])->assertSessionHas('success');
        $this->assertSame('Rahim', $first->fresh()->delivered_to);
        $this->getJson(route('certs.history', $first->id))->assertOk()->assertJsonPath('0.recipient', 'Rahim');
        $this->get(route('certs.delivery'))->assertInertia(fn (Assert $p) => $p->has('records.data', 1)->where('stats.delivered', 1)->where('stats.pending', 1));
        $this->get(route('certs.report', ['search' => $second->number]))->assertInertia(fn (Assert $p) => $p->has('records.data', 1));

        $csv = $this->get(route('certs.export'))->assertOk()->streamedContent();
        $this->assertStringContainsString($first->number, $csv);

        // anyone with the address may check it, and is sent only what the sheet prints
        auth()->logout();
        $this->get(route('certificate.verify', $first->token))->assertOk()
            ->assertInertia(fn (Assert $p) => $p->where('certificate.void', false)->where('copy.data.number', $first->number)->missing('copy.data.guardian_mobile')->missing('copy.data.address'));
        $this->get('/verify/certificate/' . str_repeat('a', 40))->assertNotFound();

        $this->actingAs($this->admin)->post(route('certs.link', $first->id));
        $this->get(route('certificate.verify', $first->token))->assertInertia(fn (Assert $p) => $p->where('copy', null));

        $this->post(route('certs.void', $second->id), ['reason' => 'Wrong name']);
        $this->get(route('certificate.verify', $second->token))->assertInertia(fn (Assert $p) => $p->where('certificate.void', true)->where('copy', null));
        $this->post(route('certs.deliver'), ['ids' => [$second->id], 'status' => 'ready'])->assertSessionHas('error');
    }

    public function test_a_name_cannot_become_a_spreadsheet_formula(): void
    {
        $this->issueTo(Type::where('code', 'ACH')->firstOrFail(), ['names' => '=HYPERLINK("x")']);

        $this->assertStringContainsString("'=HYPERLINK", $this->get(route('certs.export'))->streamedContent());
    }
}

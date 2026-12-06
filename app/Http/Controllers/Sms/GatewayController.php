<?php

namespace App\Http\Controllers\Sms;

use App\Models\Sms\Category;
use App\Models\Sms\Gateway;
use App\Models\Sms\GatewayHistory;
use App\Models\Sms\Message;
use App\Models\Sms\Rule;
use App\Models\Sms\Template;
use App\Services\Sms\Client;
use App\Services\Sms\Outbox;
use App\Services\Sms\Sender;
use App\Services\Sms\Text;
use App\Support\Lists;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule as V;
use Inertia\Inertia;

/** SMS Setup: gateways (many, one default), a balance check, a test message, the history of changes, and the automatic rules. */
class GatewayController extends SmsController
{
    public function __construct(private Client $client)
    {
    }

    public function index(Request $request)
    {
        $this->allow($request, 'sms.setup', 'sms.view');
        $tab = in_array($request->input('tab'), ['gateways', 'rules', 'history'], true) ? $request->input('tab') : 'gateways';

        $history = Lists::page(GatewayHistory::query()->orderByDesc('id'), 15)
            ->through(fn ($h) => ['id' => $h->id, 'gateway' => $h->gateway_name, 'action' => $h->action, 'changes' => $h->changes, 'at' => self::local($h->created_at), 'by' => $h->user_id ? \App\Models\User::whereKey($h->user_id)->value('name') : null]);

        return Inertia::render('Sms/Setup', [
            'tab' => $tab,
            'gateways' => Gateway::orderByDesc('is_default')->orderBy('name')->get()->map(fn (Gateway $g) => $g->safe() + ($request->user()->canDo('sms.setup') ? ['receipt_url' => route('sms.receipt', $g->webhook_token)] : [])),
            'rules' => Rule::with('template:id,name')->orderBy('id')->get()->map(fn (Rule $r) => $r->only(['id', 'key', 'name', 'about', 'category_id', 'template_id', 'is_active', 'settings']) + ['last_run' => self::local($r->last_run_at), 'enabled_at' => self::local($r->enabled_at)]),
            'templates' => Template::where('is_active', true)->orderBy('name')->get(['id', 'name', 'category_id']),
            'categories' => Category::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'history' => $tab === 'history' ? $history : null,
            'variables' => Text::VARIABLES, 'can' => $this->can($request),
        ]);
    }

    public function store(Request $request)
    {
        $this->allow($request, 'sms.setup');
        $d = $this->data($request, null);
        $g = Gateway::create($d + ['webhook_token' => Str::random(40), 'is_default' => ! Gateway::where('is_default', true)->exists() && ($d['is_active'] ?? true)]);
        $this->note($request, $g, 'created', array_keys($d));

        return back()->with('success', "Gateway \"{$g->name}\" added.");
    }

    public function update(Request $request, Gateway $gateway)
    {
        $this->allow($request, 'sms.setup');
        $d = $this->data($request, $gateway);
        // a blank key or secret keeps the saved one; they are never sent back to the page
        foreach (['api_key', 'api_secret'] as $k) {
            if (blank($d[$k] ?? null)) {
                unset($d[$k]);
            }
        }
        $gateway->fill($d);
        $changed = array_keys($gateway->getDirty());
        if (! ($d['is_active'] ?? true)) {
            $gateway->is_default = false;
        }
        $gateway->save();
        $this->note($request, $gateway, 'updated', $changed);

        return back()->with('success', "Gateway \"{$gateway->name}\" saved.");
    }

    public function destroy(Request $request, Gateway $gateway)
    {
        $this->allow($request, 'sms.setup');
        if (Message::where('gateway_id', $gateway->id)->exists()) {
            return back()->with('error', "\"{$gateway->name}\" has sent messages, so it cannot be deleted. Switch it off instead.");
        }
        $this->note($request, $gateway, 'deleted', []);
        $gateway->delete();

        return back()->with('success', 'Gateway deleted.');
    }

    public function makeDefault(Request $request, Gateway $gateway)
    {
        $this->allow($request, 'sms.setup');
        if (! $gateway->is_active) {
            return back()->with('error', 'Switch the gateway on before making it the default.');
        }
        Gateway::where('is_default', true)->update(['is_default' => false]);
        $gateway->update(['is_default' => true]);
        $this->note($request, $gateway, 'default', ['is_default']);

        return back()->with('success', "\"{$gateway->name}\" is now the default gateway.");
    }

    public function balance(Request $request, Gateway $gateway)
    {
        $this->allow($request, 'sms.setup', 'sms.send');
        $r = $this->client->balance($gateway);

        return $r['ok'] ? back()->with('success', 'Balance: ' . rtrim(rtrim(number_format($r['value'], 4, '.', ''), '0'), '.')) : back()->with('error', $r['error']);
    }

    /** one real message through the gateway, answered on the spot */
    public function test(Request $request, Gateway $gateway)
    {
        $this->allow($request, 'sms.setup', 'sms.send');
        $d = $request->validate(['phone' => ['required', 'string', 'max:30'], 'message' => ['nullable', 'string', 'max:500']]);
        $phone = Text::phone($d['phone']);
        if (! $phone) {
            return back()->withErrors(['phone' => 'This is not a mobile number.']);
        }
        $m = $this->sendTest($request, $gateway, $phone, $d['message'] ?? 'Test message from ' . config('app.name') . '.');

        return $m->status === 'failed' ? back()->with('error', 'Test failed: ' . $m->error) : back()->with('success', 'The gateway accepted the test message' . ($gateway->driver === 'log' ? ' (test gateway: nothing was really sent).' : '. Delivery shows in the SMS report when the network confirms it.'));
    }

    public static function makeTest(Request $request, Gateway $g, string $phone, string $body): Message
    {
        [$segments] = Text::segments($body);
        $m = Message::create(['gateway_id' => $g->id, 'recipient_type' => 'custom', 'recipient_name' => 'Test', 'phone' => $phone, 'body' => $body, 'segments' => max(1, $segments), 'status' => 'pending', 'source' => 'test', 'user_id' => $request->user()->id, 'queued_at' => now()]);
        app(Sender::class)->deliver($m->id);

        return $m->refresh();
    }

    private function sendTest(Request $request, Gateway $g, string $phone, string $body): Message
    {
        return self::makeTest($request, $g, $phone, $body);
    }

    private function data(Request $request, ?Gateway $g): array
    {
        $d = $request->validate([
            'name'             => ['required', 'string', 'max:80', V::unique('sms_gateways', 'name')->ignore($g?->id)],
            'driver'           => ['required', 'in:http,log'],
            'api_url'          => ['required_if:driver,http', 'nullable', 'url:http,https', 'max:500'],
            'http_method'      => ['required', 'in:GET,POST'], 'body_format' => ['required', 'in:query,form,json'], 'auth' => ['required', 'in:none,basic,bearer'],
            'api_key'          => ['nullable', 'string', 'max:500'], 'api_secret' => ['nullable', 'string', 'max:500'], 'sender_id' => ['nullable', 'string', 'max:30'],
            'params'           => ['nullable', 'string', 'max:2000'],
            'success_path'     => ['nullable', 'string', 'max:100'], 'success_values' => ['nullable', 'string', 'max:200'], 'id_path' => ['nullable', 'string', 'max:100'], 'error_path' => ['nullable', 'string', 'max:100'],
            'balance_url'      => ['nullable', 'url:http,https', 'max:500'], 'balance_path' => ['nullable', 'string', 'max:100'],
            'status_url'       => ['nullable', 'url:http,https', 'max:500'], 'status_path' => ['nullable', 'string', 'max:100'],
            'dlr_id_field'     => ['nullable', 'string', 'max:60'], 'dlr_status_field' => ['nullable', 'string', 'max:60'], 'delivered_values' => ['nullable', 'string', 'max:200'], 'failed_values' => ['nullable', 'string', 'max:200'],
            'price_per_segment' => ['required', 'numeric', 'min:0', 'max:1000'], 'rate_per_minute' => ['required', 'integer', 'min:1', 'max:100000'], 'is_active' => ['required', 'boolean'],
        ]);

        if (filled($d['params'] ?? null) && ! is_array(json_decode($d['params'], true))) {
            abort(back()->withErrors(['params' => 'The fields must be a JSON object, for example {"to": "{to}", "text": "{message}"}.']));
        }
        foreach (['api_url', 'balance_url', 'status_url'] as $k) {
            if (filled($d[$k] ?? null) && $this->blocked($d[$k])) {
                abort(back()->withErrors([$k => 'This address points to a private or local machine and cannot be used.']));
            }
        }

        return $d;
    }

    /** a gateway address must be a public one: never a local or private machine */
    private function blocked(string $url): bool
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        if ($host === '' || $host === 'localhost' || str_ends_with($host, '.local') || str_ends_with($host, '.internal')) {
            return true;
        }
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return ! filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
        }

        return false;
    }

    /** what changed is written, never the values of a key or secret */
    private function note(Request $request, Gateway $g, string $action, array $fields): void
    {
        GatewayHistory::create(['gateway_id' => $g->id, 'gateway_name' => $g->name, 'user_id' => $request->user()->id, 'action' => $action, 'changes' => array_values(array_diff($fields, ['updated_at', 'webhook_token'])), 'created_at' => now()]);
        $this->audit($request, 'sms.gateway.' . $action, 'sms_gateway', (int) $g->id, $g->name, ['fields' => array_values(array_diff($fields, ['updated_at', 'webhook_token']))]);
    }
}

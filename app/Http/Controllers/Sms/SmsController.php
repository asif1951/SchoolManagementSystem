<?php

namespace App\Http\Controllers\Sms;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use Illuminate\Http\Request;

/** What every SMS controller shares. */
abstract class SmsController extends Controller
{
    protected function allow(Request $request, string ...$abilities): void
    {
        abort_unless(collect($abilities)->contains(fn ($a) => $request->user()->canDo($a)), 403);
    }

    protected function can(Request $request): array
    {
        $u = $request->user();

        return ['send' => $u->canDo('sms.send'), 'templates' => $u->canDo('sms.templates'), 'setup' => $u->canDo('sms.setup')];
    }

    /** one line of the audit trail; never carries a key or secret */
    protected function audit(Request $request, string $event, string $type, int $id, string $label, array $changes = []): void
    {
        AuditLog::create(['user_id' => $request->user()->id, 'event' => $event, 'auditable_type' => $type, 'auditable_id' => $id, 'label' => $label, 'changes' => $changes, 'ip' => $request->ip(), 'created_at' => now()]);
    }

    protected function dates(Request $request): array
    {
        $ok = fn ($v) => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $v) ? (string) $v : '';

        return [$ok($request->input('from')), $ok($request->input('to'))];
    }

    /** a time of ours in Dhaka for the screens */
    public static function local($t): ?string
    {
        return $t ? $t->copy()->timezone('Asia/Dhaka')->format('Y-m-d H:i') : null;
    }
}

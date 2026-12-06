<?php

namespace App\Http\Controllers\Sms;

use App\Models\Sms\Rule;
use App\Services\Sms\Automation;
use App\Services\Sms\Text;
use Illuminate\Http\Request;

/** Switch an automatic message on or off, choose its wording and when it goes. */
class RuleController extends SmsController
{
    public function update(Request $request, Rule $rule)
    {
        $this->allow($request, 'sms.setup');
        $d = $request->validate([
            'is_active' => ['required', 'boolean'], 'template_id' => ['required', 'exists:sms_templates,id'],
            'send_after' => ['nullable', 'date_format:H:i'], 'day_of_month' => ['nullable', 'integer', 'min:1', 'max:28'], 'min_due' => ['nullable', 'numeric', 'min:0'], 'skip_bulk_over' => ['nullable', 'integer', 'min:1', 'max:5000'],
        ]);

        $settings = $rule->settings ?? [];
        foreach (['send_after', 'day_of_month', 'min_due', 'skip_bulk_over'] as $k) {
            if (array_key_exists($k, $settings) && array_key_exists($k, $d) && $d[$k] !== null) {
                $settings[$k] = in_array($k, ['day_of_month', 'skip_bulk_over'], true) ? (int) $d[$k] : $d[$k];
            }
        }

        $turnedOn = $d['is_active'] && ! $rule->is_active;
        $rule->update(['is_active' => $d['is_active'], 'template_id' => $d['template_id'], 'settings' => $settings]
            + ($turnedOn ? ['enabled_at' => now(), 'cursor' => Automation::mark($rule->key)] : []));
        $this->audit($request, 'sms.rule', 'sms_rule', $rule->id, $rule->name, ['active' => $rule->is_active, 'template' => $rule->template_id]);

        return back()->with('success', "\"{$rule->name}\" " . ($rule->is_active ? ($turnedOn ? 'is on. It starts with what happens from now on.' : 'saved.') : 'is off.'));
    }
}

<?php

namespace App\Services\Fees;

use App\Services\Accounts\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Fee rules: school-wide defaults, with whole groups replaced for a class, a fee head, or a head of one class
 * (the narrowest wins). Also the late fee, worked out when money is collected.
 */
class Rules
{
    public const DEFAULTS = [
        'late' => ['enabled' => false, 'type' => 'fixed_once', 'value' => 0, 'grace_days' => 0, 'max' => 0, 'heads' => [], 'can_waive' => true],
        'partial' => ['allow' => true, 'min_type' => 'none', 'min_value' => 0, 'order' => 'oldest', 'late_first' => true],
        'advance' => ['allow' => true, 'max_months' => 12],
        'discount' => ['allow' => true, 'max_type' => 'percent', 'max_value' => 100, 'roles' => [], 'reason_required' => true],
        'general' => ['rounding' => 0, 'later_month' => 'warn'],
    ];

    /** groups that may be replaced for a fee head; the others concern a whole payment */
    public const HEAD_GROUPS = ['late', 'partial', 'discount'];

    private ?array $global = null;

    private ?Collection $overrides = null;

    public function global(): array
    {
        if ($this->global === null) {
            $stored = Settings::get('fee_rules') ?? [];
            $this->global = [];

            foreach (self::DEFAULTS as $group => $defaults) {
                $this->global[$group] = array_replace($defaults, $stored[$group] ?? []);
            }
        }

        return $this->global;
    }

    public function forget(): void
    {
        $this->global = null;
        $this->overrides = null;
    }

    /** the rules that apply to a class and, when given, one of its fee heads */
    public function for(?string $class = null, int $head = 0): array
    {
        $this->overrides ??= DB::table('fee_rule_overrides')->get()->keyBy(fn ($r) => "{$r->class_name}|{$r->fee_head_id}");
        $rules = $this->global();
        $keys = [];
        $class && $keys[] = "{$class}|0";
        $head && $keys[] = "|{$head}";
        $class && $head && $keys[] = "{$class}|{$head}";

        foreach ($keys as $key) {
            if ($row = $this->overrides->get($key)) {
                foreach (json_decode($row->rules, true) ?: [] as $group => $values) {
                    isset($rules[$group]) && $rules[$group] = array_replace(self::DEFAULTS[$group], $values);
                }
            }
        }

        return $rules;
    }

    /**
     * The late fee a due owes on a day, in paisa, after what was already paid or waived.
     *
     * @param  object  $due  a fee_dues row (with its class name in `class_name`)
     */
    public function lateFee(object $due, string $on): int
    {
        $open = Money::paisa($due->amount) - Money::paisa($due->waiver) - Money::paisa($due->paid) - Money::paisa($due->discount);

        if ($open <= 0) {
            return Money::paisa($due->late_frozen);
        }

        $rules = $this->for($due->class_name ?? null, (int) $due->fee_head_id);
        $late = $rules['late'];

        if (! $late['enabled'] || ($late['heads'] && ! in_array((int) $due->fee_head_id, array_map('intval', $late['heads']), true))) {
            return 0;
        }

        $from = CarbonImmutable::parse($due->due_date)->addDays((int) $late['grace_days']);
        $today = CarbonImmutable::parse($on);

        if ($today->lte($from)) {
            return 0;
        }

        $value = Money::paisa($late['value']);
        $amount = match ($late['type']) {
            'per_day' => $value * (int) $from->diffInDays($today),
            // every month begun counts
            'per_month' => $value * ((int) floor($from->addDay()->diffInMonths($today)) + 1),
            'percent' => (int) round($open * (float) $late['value'] / 100),
            default => $value,
        };

        $cap = Money::paisa($late['max']);
        $cap > 0 && $amount = min($amount, $cap);
        $amount = Money::round($amount, (int) $rules['general']['rounding']);

        return max(0, $amount - Money::paisa($due->late_paid) - Money::paisa($due->late_waived));
    }
}

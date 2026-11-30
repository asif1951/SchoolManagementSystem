<?php

namespace App\Services\Accounts;

use App\Models\User;
use App\Services\Fees\Money;
use App\Services\Hr\Leaves;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Approval of a document in steps: first the head (whoever holds the document's approval permission), then, for an
 * amount above the configured threshold, the President of the active committee (Committee Management). The President's
 * step is given with `accounts.president_approve`, and records the President's name. Nobody approves what they made,
 * or gives both steps, except an administrator.
 *
 * The caller keeps the document's status and does its posting when decide() answers "approved".
 */
class Approval
{
    public const PRESIDENT = 'accounts.president_approve';

    public function __construct(private Leaves $committee)
    {
    }

    /** the amount above which the President must approve too, per document type; null = never */
    public static function threshold(string $type): ?string
    {
        return Settings::get('approval_thresholds')[$type] ?? null;
    }

    public static function needsPresident(string $type, int $paisa): bool
    {
        $limit = self::threshold($type);

        return $limit !== null && $paisa > Money::paisa($limit);
    }

    /** @return Collection<int,object> the decisions so far */
    public function steps(Model $subject): Collection
    {
        return DB::table('approval_steps')->where('subject_type', $subject->getMorphClass())->where('subject_id', $subject->getKey())->orderBy('id')->get();
    }

    /** the step that comes next */
    public function next(Collection $steps): string
    {
        return $steps->contains(fn ($s) => $s->step === 'head' && $s->decision === 'approved') ? 'president' : 'head';
    }

    /** may this user give the next step? */
    public function may(User $user, Collection $steps, int $makerId, string $headAbility): bool
    {
        $step = $this->next($steps);

        return $user->canDo($step === 'head' ? $headAbility : self::PRESIDENT)
            && ($user->role === User::ROLE_ADMIN || ($user->id !== $makerId && ! $steps->contains('user_id', $user->id)));
    }

    /**
     * Record one decision. Call inside the transaction that locks the document.
     *
     * @return string  pending (another step follows) | approved | rejected
     */
    public function decide(Model $subject, bool $needsPresident, int $makerId, string $headAbility, bool $approve, ?string $remarks, User $by): string
    {
        $steps = $this->steps($subject);
        $step = $this->next($steps);
        $by->canDo($step === 'head' ? $headAbility : self::PRESIDENT) || abort(403);
        $this->may($by, $steps, $makerId, $headAbility) || Money::fail('approval', 'Someone else must approve what you made or already approved.');
        $approve || trim((string) $remarks) !== '' || Money::fail('remarks', 'Say why it is rejected.');

        $name = $by->name;

        if ($step === 'president') {
            $president = $this->committee->president() ?? Money::fail('approval', 'There is no President in an active committee. Add one under HR → Committees first.');
            $name = "{$president->name} (Committee President)";
        }

        DB::table('approval_steps')->insert(['subject_type' => $subject->getMorphClass(), 'subject_id' => $subject->getKey(), 'step' => $step,
            'decision' => $approve ? 'approved' : 'rejected', 'user_id' => $by->id, 'approver' => $name, 'remarks' => $remarks ?: null, 'created_at' => now()]);

        if (! $approve) {
            return 'rejected';
        }

        return $step === 'head' && $needsPresident ? 'pending' : 'approved';
    }
}

<?php

namespace App\Services\Accounts;

use App\Models\Accounts\Account;
use App\Models\Accounts\CashAccount;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The rules of the chart of accounts: a tree under the five types, headings that hold accounts and accounts that hold
 * money, and the system accounts automatic posting depends on.
 */
class Chart
{
    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }

    public function used(Account $a): bool
    {
        return DB::table('journal_lines')->where('account_id', $a->id)->exists();
    }

    /** @param array{code:string, name_en:string, name_bn:?string, type:string, parent_id:?int, is_group:bool, is_active:bool} $d */
    public function save(Account $account, array $d, User $by): Account
    {
        return DB::transaction(function () use ($account, $d, $by) {
            // one change of the tree at a time
            Account::query()->whereNull('parent_id')->lockForUpdate()->get(['id']);
            $account = $account->exists ? Account::lockForUpdate()->findOrFail($account->id) : $account;
            $before = $account->exists ? $account->getAttributes() : null;
            $parent = $d['parent_id'] ? Account::findOrFail($d['parent_id']) : null;

            if ($parent) {
                $parent->is_group || $this->fail('parent_id', 'Accounts can only be placed under a heading.');
                $parent->type === $d['type'] || $this->fail('parent_id', 'The heading belongs to another type.');

                // never under itself or one of its own children
                for ($p = $parent; $p; $p = $p->parent_id ? Account::find($p->parent_id) : null) {
                    ! $account->exists || $p->id !== $account->id || $this->fail('parent_id', 'An account cannot be placed under itself.');
                }
            }

            if ($account->exists) {
                $children = Account::where('parent_id', $account->id)->exists();
                $used = $this->used($account);
                $linked = CashAccount::where('account_id', $account->id)->exists();

                if ($account->system_key) {
                    $account->type === $d['type'] && $account->is_group === (bool) $d['is_group'] || $this->fail('type', 'The type of a system account cannot change.');
                    $d['is_active'] || $this->fail('is_active', 'Automatic posting uses this account, so it stays active.');
                }

                $account->type === $d['type'] || (! $used && ! $children && ! $linked) || $this->fail('type', 'The type cannot change once the account is used.');

                if ($account->is_group !== (bool) $d['is_group']) {
                    $d['is_group'] && ($used || $linked) && $this->fail('is_group', 'An account holding money cannot become a heading.');
                    ! $d['is_group'] && $children && $this->fail('is_group', 'This heading has accounts under it.');
                }

                ! $linked || $d['is_active'] || $this->fail('is_active', 'A cash, bank or wallet account uses it. Switch that off first.');
            }

            $account->fill($d)->save();
            Audit::saved($account, 'acc.account_saved', $before, $by);

            return $account;
        });
    }

    public function delete(Account $account, User $by): void
    {
        $account->system_key === null || $this->fail('account', 'A system account cannot be deleted.');
        ! $this->used($account) || $this->fail('account', 'This account has entries. Switch it off instead.');
        ! Account::where('parent_id', $account->id)->exists() || $this->fail('account', 'Remove or move the accounts under it first.');

        try {
            DB::transaction(function () use ($account, $by) {
                Audit::deleted($account, 'acc.account_deleted', $by);
                $account->delete();                                  // the database refuses while anything points to it
            });
        } catch (QueryException) {
            $this->fail('account', 'This account is in use. Switch it off instead.');
        }
    }

    /** a new account under a system heading, with the next free code */
    public function under(string $groupKey, string $name, User $by): Account
    {
        $group = Account::where('system_key', $groupKey)->firstOrFail();
        $code = (int) (Account::where('parent_id', $group->id)->pluck('code')->filter(fn ($c) => ctype_digit($c))->max() ?: (int) $group->code);

        do {
            $code++;
        } while (Account::where('code', (string) $code)->exists());

        return $this->save(new Account(), ['code' => (string) $code, 'name_en' => $name, 'name_bn' => null, 'type' => $group->type, 'parent_id' => $group->id, 'is_group' => false, 'is_active' => true], $by);
    }
}

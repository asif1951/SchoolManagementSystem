<?php

namespace App\Http\Controllers\Payroll;

use App\Http\Controllers\Accounts\Controller as Base;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

abstract class Controller extends Base
{
    protected function can(Request $request): array
    {
        $u = $request->user();

        return ['manage' => $u->canDo('payroll.manage'), 'approve' => $u->canDo('payroll.approve')];
    }

    protected function methods()
    {
        return DB::table('payment_methods as m')->join('cash_accounts as c', 'c.id', '=', 'm.cash_account_id')->where('m.is_active', true)->where('c.is_active', true)
            ->orderBy('m.sort_order')->get(['m.id', 'm.name', 'm.reference', 'm.kind']);
    }
}

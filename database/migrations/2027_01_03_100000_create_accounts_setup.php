<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Accounts, section 2: cash, bank and wallet accounts, payment methods, the default school chart of accounts and who
 * may use the module. Fiscal years are made by the school on screen.
 */
return new class extends Migration
{
    private const ROLES = [
        'accountant' => ['accounts.view', 'accounts.setup', 'accounts.year_close'],
        'head_teacher' => ['accounts.view'],
    ];

    public function up(): void
    {
        Schema::create('cash_accounts', function (Blueprint $t) {
            $t->id();
            $t->string('type', 10);                                  // cash | bank | wallet
            $t->string('name', 100)->unique();
            $t->foreignId('account_id')->unique()->constrained('accounts')->restrictOnDelete();
            $t->string('bank_name', 100)->nullable();
            $t->string('branch', 100)->nullable();
            $t->string('account_name', 150)->nullable();
            $t->string('account_number', 40)->nullable();            // bank account or wallet number
            $t->string('routing_number', 20)->nullable();
            $t->string('wallet_provider', 20)->nullable();           // bKash | Nagad | Rocket
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('payment_methods', function (Blueprint $t) {
            $t->id();
            $t->string('name', 60)->unique();
            $t->string('name_bn', 60)->nullable();
            $t->string('kind', 16);                                  // cash | bank_deposit | cheque | mobile_banking | card
            $t->foreignId('cash_account_id')->nullable()->constrained('cash_accounts')->restrictOnDelete();
            $t->string('reference', 16)->default('none');            // none | transaction_id | cheque_number: what must be given
            $t->boolean('is_active')->default(true);
            $t->unsignedSmallInteger('sort_order')->default(0);
            $t->timestamps();
        });

        $this->chart();
        $this->methods();
        $this->roles(true);
    }

    /** code, English, Bangla, type, parent code, heading?, the key automatic posting finds it by */
    private function chart(): void
    {
        $rows = [
            ['1000', 'Assets', 'সম্পদ', 'asset', null, true, null],
            ['1100', 'Cash and Bank', 'নগদ ও ব্যাংক', 'asset', '1000', true, 'cash_group'],
            ['1110', 'Cash in Hand', 'হাতে নগদ', 'asset', '1100', false, 'cash'],
            ['1120', 'Bank Accounts', 'ব্যাংক হিসাব', 'asset', '1100', true, 'bank_group'],
            ['1130', 'Mobile Banking Wallets', 'মোবাইল ব্যাংকিং ওয়ালেট', 'asset', '1100', true, 'wallet_group'],
            ['1200', 'Receivables', 'প্রাপ্য হিসাব', 'asset', '1000', true, null],
            ['1210', 'Student Fees Receivable', 'শিক্ষার্থীর বকেয়া ফি', 'asset', '1200', false, 'student_receivable'],
            ['1220', 'Staff Advance', 'কর্মচারী অগ্রিম', 'asset', '1200', false, 'staff_advance'],
            ['1300', 'Fixed Assets', 'স্থায়ী সম্পদ', 'asset', '1000', true, 'fixed_asset_group'],
            ['1310', 'Furniture', 'আসবাবপত্র', 'asset', '1300', false, null],
            ['1320', 'Computers and IT', 'কম্পিউটার ও আইটি', 'asset', '1300', false, null],
            ['1330', 'Laboratory Equipment', 'গবেষণাগার সরঞ্জাম', 'asset', '1300', false, null],
            ['1340', 'Sports Equipment', 'ক্রীড়া সরঞ্জাম', 'asset', '1300', false, null],
            ['1350', 'Vehicles', 'যানবাহন', 'asset', '1300', false, null],
            ['1360', 'Land and Building', 'জমি ও ভবন', 'asset', '1300', false, null],

            ['2000', 'Liabilities', 'দায়', 'liability', null, true, null],
            ['2100', 'Advance from Students', 'শিক্ষার্থীর অগ্রিম', 'liability', '2000', false, 'student_advance'],
            ['2200', 'Salary Payable', 'প্রদেয় বেতন', 'liability', '2000', false, 'salary_payable'],
            ['2300', 'Refundable Student Deposits', 'ফেরতযোগ্য জামানত', 'liability', '2000', false, 'refundable_deposits'],
            ['2400', 'Accounts Payable', 'প্রদেয় হিসাব', 'liability', '2000', false, 'payables'],
            ['2500', 'Salary Deductions Payable', 'বেতন কর্তন (প্রদেয়)', 'liability', '2000', false, 'deductions_payable'],
            ['2600', 'VAT and Tax Payable', 'প্রদেয় ভ্যাট ও কর', 'liability', '2000', false, null],

            ['3000', 'Fund and Equity', 'তহবিল', 'equity', null, true, null],
            ['3100', 'General Fund', 'সাধারণ তহবিল', 'equity', '3000', false, 'general_fund'],
            ['3200', 'Surplus or Deficit Brought Forward', 'পূর্ববর্তী উদ্বৃত্ত বা ঘাটতি', 'equity', '3000', false, 'retained_surplus'],

            ['4000', 'Income', 'আয়', 'income', null, true, null],
            ['4100', 'Tuition Fee', 'বেতন (টিউশন ফি)', 'income', '4000', false, null],
            ['4110', 'Admission Fee', 'ভর্তি ফি', 'income', '4000', false, null],
            ['4120', 'Examination Fee', 'পরীক্ষা ফি', 'income', '4000', false, null],
            ['4130', 'Transport Fee', 'পরিবহন ফি', 'income', '4000', false, null],
            ['4140', 'Other Fees', 'অন্যান্য ফি', 'income', '4000', false, null],
            ['4200', 'Late Fee Income', 'বিলম্ব ফি', 'income', '4000', false, 'late_fee_income'],
            ['4300', 'Government Grant', 'সরকারি অনুদান', 'income', '4000', false, null],
            ['4400', 'Donations', 'দান ও অনুদান', 'income', '4000', false, null],
            ['4500', 'Bank Interest', 'ব্যাংক সুদ', 'income', '4000', false, 'bank_interest'],
            ['4900', 'Other Income', 'অন্যান্য আয়', 'income', '4000', false, 'other_income'],

            ['5000', 'Expenses', 'ব্যয়', 'expense', null, true, null],
            ['5100', 'Salary Expense', 'বেতন ও ভাতা', 'expense', '5000', false, 'salary_expense'],
            ['5110', 'Waiver and Scholarship', 'মওকুফ ও বৃত্তি', 'expense', '5000', false, 'waiver_expense'],
            ['5120', 'Discount Allowed', 'প্রদত্ত ছাড়', 'expense', '5000', false, 'discount_expense'],
            ['5200', 'Utilities', 'বিদ্যুৎ, পানি ও গ্যাস', 'expense', '5000', false, null],
            ['5210', 'Rent', 'ভাড়া', 'expense', '5000', false, null],
            ['5220', 'Stationery and Printing', 'স্টেশনারি ও মুদ্রণ', 'expense', '5000', false, null],
            ['5230', 'Repair and Maintenance', 'মেরামত ও রক্ষণাবেক্ষণ', 'expense', '5000', false, 'repair_expense'],
            ['5240', 'Examination Expense', 'পরীক্ষা ব্যয়', 'expense', '5000', false, null],
            ['5250', 'Events and Sports', 'অনুষ্ঠান ও ক্রীড়া', 'expense', '5000', false, null],
            ['5300', 'Bank Charges', 'ব্যাংক চার্জ', 'expense', '5000', false, 'bank_charges'],
            ['5310', 'VAT and Tax', 'ভ্যাট ও কর', 'expense', '5000', false, 'tax_expense'],
            ['5900', 'Miscellaneous Expense', 'বিবিধ ব্যয়', 'expense', '5000', false, 'misc_expense'],
        ];
        $now = now();
        $ids = [];

        foreach ($rows as [$code, $en, $bn, $type, $parent, $group, $key]) {
            $ids[$code] = DB::table('accounts')->where('code', $code)->value('id') ?? DB::table('accounts')->insertGetId(['code' => $code, 'name_en' => $en, 'name_bn' => $bn,
                'type' => $type, 'parent_id' => $parent ? $ids[$parent] : null, 'is_group' => $group, 'system_key' => $key, 'created_at' => $now, 'updated_at' => $now]);
        }
    }

    private function methods(): void
    {
        $now = now();
        $cash = DB::table('cash_accounts')->insertGetId(['type' => 'cash', 'name' => 'Cash in Hand', 'account_id' => DB::table('accounts')->where('system_key', 'cash')->value('id'), 'created_at' => $now, 'updated_at' => $now]);

        // the bank and wallet methods are switched on once an account is linked to them
        foreach ([['Cash', 'নগদ', 'cash', $cash, 'none'], ['Bank Deposit', 'ব্যাংক জমা', 'bank_deposit', null, 'transaction_id'], ['Cheque', 'চেক', 'cheque', null, 'cheque_number'],
            ['Mobile Banking', 'মোবাইল ব্যাংকিং', 'mobile_banking', null, 'transaction_id'], ['Card', 'কার্ড', 'card', null, 'transaction_id']] as $i => [$name, $bn, $kind, $account, $reference]) {
            DB::table('payment_methods')->insert(['name' => $name, 'name_bn' => $bn, 'kind' => $kind, 'cash_account_id' => $account, 'reference' => $reference,
                'is_active' => $account !== null, 'sort_order' => $i + 1, 'created_at' => $now, 'updated_at' => $now]);
        }
    }

    private function roles(bool $add): void
    {
        foreach (self::ROLES as $slug => $abilities) {
            if ($role = DB::table('roles')->where('slug', $slug)->first()) {
                $have = json_decode($role->abilities, true) ?: [];
                $new = $add ? array_values(array_unique([...$have, ...$abilities])) : array_values(array_diff($have, $abilities));
                DB::table('roles')->where('id', $role->id)->update(['abilities' => json_encode($new), 'updated_at' => now()]);
            }
        }

        if ($add && DB::table('roles')->exists() && ! DB::table('roles')->where('slug', 'committee_president')->exists()) {
            DB::table('roles')->insert(['slug' => 'committee_president', 'name' => 'Committee President', 'description' => 'Sees the accounts and gives the approvals reserved for the President.',
                'abilities' => json_encode(['accounts.view']), 'is_system' => false, 'created_at' => now(), 'updated_at' => now()]);
        }

        Cache::forget(\App\Models\Role::CACHE_KEY);
    }

    public function down(): void
    {
        $this->roles(false);
        Schema::dropIfExists('payment_methods');
        Schema::dropIfExists('cash_accounts');
    }
};

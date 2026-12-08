<?php

namespace App\Services\Fees;

use App\Models\Accounts\FiscalYear;
use App\Models\Fees\Receipt;
use App\Models\Student;
use App\Models\User;
use App\Services\Accounts\Settings;
use App\Services\Accounts\VoucherNumbers;
use App\Services\TabulationBuilder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** The money receipt: its settings, its number, what is kept on it and what the receipt page is given. */
class Receipts
{
    public const PAPERS = ['a4' => 'A4', 'a5' => 'A5', 'half' => 'Half A4 (two on a page)', 't80' => 'Thermal 80 mm', 't58' => 'Thermal 58 mm', 'custom' => 'Custom size (set below)'];

    public const BORDERS = ['solid' => 'Solid', 'double' => 'Double', 'dashed' => 'Dashed', 'none' => 'No border'];

    public const COPIES = ['student' => 'Student copy', 'office' => 'Office copy', 'bank' => 'Bank copy'];

    public const HEADER = ['logo' => 'Logo', 'name' => 'School name', 'address' => 'Address', 'eiin' => 'EIIN', 'phone' => 'Phone', 'email' => 'Email', 'custom' => 'Custom header text'];

    public const FIELDS = ['photo' => 'Student photo', 'student_id' => 'Student ID', 'roll' => 'Roll', 'class' => 'Class, section and group', 'session' => 'Session', 'guardian' => 'Guardian name',
        'period' => 'Month or period', 'breakdown' => 'Fee head breakdown', 'waiver' => 'Waiver', 'discount' => 'Discount', 'late' => 'Late fee', 'previous_due' => 'Previous due',
        'paid' => 'Amount paid now', 'remaining_due' => 'Remaining due', 'advance' => 'Advance balance', 'method' => 'Payment method', 'transaction' => 'Transaction ID',
        'collector' => 'Collected by', 'datetime' => 'Date and time'];

    public const SIGNATURES = ['cashier' => 'Cashier', 'accountant' => 'Accountant', 'head' => 'Head Teacher'];

    public static function settings(): array
    {
        $defaults = [
            'paper' => 'a4', 'copies' => ['student', 'office'], 'separate' => false, 'language' => 'en',
            'header' => array_replace(array_fill_keys(array_keys(self::HEADER), true), ['eiin' => false, 'custom' => false]), 'eiin' => '', 'header_text' => '',
            'fields' => array_replace(array_fill_keys(array_keys(self::FIELDS), true), ['photo' => false, 'guardian' => false]),
            'words' => 'en', 'footer' => '', 'signatures' => ['cashier' => true, 'accountant' => false, 'head' => false], 'images' => [], 'qr' => true,
            'font' => 12, 'border' => 'solid', 'custom_w' => 210, 'custom_h' => 148, 'col_amount' => 22, 'col_period' => 22,
            'titles' => ['student' => 'STUDENT COPY', 'office' => 'SCHOOL COPY', 'bank' => 'BANK COPY'],
            'prefix' => 'MR', 'format' => '{PREFIX}-{YEAR}-{SEQ:6}',
        ];
        $stored = Settings::get('receipt') ?? [];

        $stored['titles'] = array_replace($defaults['titles'], $stored['titles'] ?? []);

        foreach (['header', 'fields', 'signatures'] as $group) {
            $stored[$group] = array_replace($defaults[$group], $stored[$group] ?? []);
        }

        return array_replace($defaults, $stored);
    }

    /** the next receipt number; call inside the collection's transaction */
    public function number(FiscalYear $year): string
    {
        $s = self::settings();

        return app(VoucherNumbers::class)->next($year, 'receipt', $s['format'], $s['prefix']);
    }

    public function snapshot(Student $student, User $by, int $previous, int $remaining, int $advance, ?\Illuminate\Support\Collection $left = null): array
    {
        $class = $student->schoolClass?->loadMissing('studyGroup');

        $taka = fn (array $line) => ['amount' => Money::taka($line['amount'])] + $line;
        $late = (int) $left?->sum('late');

        return ['remaining_items' => $left ? array_map($taka, PaySlips::byHead($left)) : [], 'remaining_late' => Money::taka($late),
            'name' => $student->student_name, 'student_id' => $student->student_id, 'roll' => $student->roll_number, 'class' => $class?->class_name, 'section' => $class?->section,
            'group' => DB::table('study_groups')->where('id', $student->study_group_id)->value('name'), 'session' => (string) $student->academic_year,
            'guardian' => $student->guardian_name ?: $student->father_name, 'photo' => $student->student_photo, 'collector' => $by->name,
            'previous_due' => Money::taka($previous), 'remaining_due' => Money::taka($remaining), 'advance' => Money::taka($advance), 'at' => now('Asia/Dhaka')->format('d M Y, h:i A')];
    }

    /** the school's details and the receipt settings, with signature pictures ready to show */
    public function frame(): array
    {
        $settings = self::settings();
        $school = app(TabulationBuilder::class)->school();
        $school['logo'] = $school['logo'] ? Storage::disk('public')->url($school['logo']) : null;
        $signatures = [];

        foreach ($settings['images'] as $who => $path) {
            if ($path && Storage::disk('local')->exists($path)) {
                $mime = str_ends_with($path, '.png') ? 'image/png' : 'image/jpeg';
                $signatures[$who] = "data:{$mime};base64," . base64_encode(Storage::disk('local')->get($path));
            }
        }

        unset($settings['images']);

        return ['settings' => $settings, 'school' => $school, 'signatures' => $signatures, 'heads' => self::heads()];
    }

    /** the memo lists every fee head in use, also those with nothing under them this time */
    public static function heads(): array
    {
        return DB::table('fee_heads')->where('is_active', true)->orderBy('sort_order')->orderBy('id')->pluck('name_en')->all();
    }

    /** everything printed on one receipt */
    public function data(Receipt $r): array
    {
        $items = DB::table('fee_receipt_items as i')->leftJoin('fee_dues as d', 'd.id', '=', 'i.fee_due_id')->leftJoin('fee_heads as h', 'h.id', '=', 'd.fee_head_id')
            ->where('i.fee_receipt_id', $r->id)->orderBy('i.id')->get(['i.*', 'h.name_bn as head_bn', 'd.amount', 'd.waiver']);
        $payments = DB::table('fee_receipt_payments as p')->join('payment_methods as m', 'm.id', '=', 'p.payment_method_id')->where('p.fee_receipt_id', $r->id)->get(['p.amount', 'p.reference', 'm.name', 'm.name_bn']);
        $snap = $r->snapshot;
        $snap['photo'] = ! empty($snap['photo']) && Storage::disk('public')->exists($snap['photo']) ? Storage::disk('public')->url($snap['photo']) : null;
        $total = Money::paisa($r->total);

        return ['number' => $r->receipt_no, 'date' => $r->date, 'student' => $snap, 'cancelled' => $r->status === 'cancelled',
            'items' => $items->map(fn ($i) => ['label' => $i->label, 'label_bn' => $i->kind === 'advance' ? 'অগ্রিম' : $i->head_bn, 'period' => $i->period_label, 'amount' => $i->amount,
                'waiver' => $i->waiver, 'paid' => $i->paid, 'discount' => $i->discount, 'late' => $i->late_paid])->all(),
            'totals' => ['fee' => $r->fee_paid, 'late' => $r->late_paid, 'late_waived' => $r->late_waived, 'discount' => $r->discount, 'advance_in' => $r->advance_in, 'paid' => $r->total,
                'tendered' => $r->tendered, 'change' => $r->change_given,
                'waiver' => Money::taka($items->sum(fn ($i) => Money::paisa($i->waiver)))],
            'payments' => $payments->map(fn ($p) => (array) $p)->all(), 'words_en' => Words::en($total), 'words_bn' => Words::bn($total),
            'verify' => route('receipt.verify', $r->verify_code)];
    }

    /** made-up figures for the preview on the settings screen */
    public function sample(): array
    {
        return ['number' => 'MR-2026-000001', 'date' => now('Asia/Dhaka')->toDateString(), 'cancelled' => false,
            'student' => ['name' => 'Sample Student', 'student_id' => 'STU-2026-0001', 'roll' => 7, 'class' => 'Class 8', 'section' => 'A', 'group' => null, 'session' => (string) now()->year,
                'guardian' => 'Sample Guardian', 'photo' => null, 'collector' => 'Cashier', 'previous_due' => '2150.00', 'remaining_due' => '500.00', 'remaining_late' => '0.00',
                'remaining_items' => [['label' => 'Tuition Fee', 'label_bn' => 'বেতন', 'period' => now()->format('F Y'), 'amount' => '500.00']], 'advance' => '0.00', 'at' => now('Asia/Dhaka')->format('d M Y, h:i A')],
            'items' => [['label' => 'Tuition Fee', 'label_bn' => 'বেতন', 'period' => now()->format('F Y'), 'amount' => '1200.00', 'waiver' => '200.00', 'paid' => '950.00', 'discount' => '50.00', 'late' => '50.00'],
                ['label' => 'Examination Fee', 'label_bn' => 'পরীক্ষা ফি', 'period' => 'Half Yearly', 'amount' => '600.00', 'waiver' => '0.00', 'paid' => '600.00', 'discount' => '0.00', 'late' => '0.00']],
            'totals' => ['fee' => '1550.00', 'late' => '50.00', 'late_waived' => '0.00', 'discount' => '50.00', 'advance_in' => '0.00', 'paid' => '1600.00', 'tendered' => '2000.00', 'change' => '400.00', 'waiver' => '200.00'],
            'payments' => [['name' => 'Cash', 'name_bn' => 'নগদ', 'amount' => '1000.00', 'reference' => null], ['name' => 'Mobile Banking', 'name_bn' => 'মোবাইল ব্যাংকিং', 'amount' => '600.00', 'reference' => 'TXN12345']],
            'words_en' => Words::en(160000), 'words_bn' => Words::bn(160000), 'verify' => url('/verify/receipt/sample')];
    }
}

<?php

namespace App\Services\Sms;

/** Phone numbers, message length and {variables}. */
final class Text
{
    /** the details a message can carry; the second part tells where the value comes from */
    public const VARIABLES = [
        'student_name' => 'Student name', 'student_id' => 'Student ID', 'guardian_name' => 'Guardian name', 'class_name' => 'Class', 'section_name' => 'Section',
        'roll_number' => 'Roll number', 'attendance_date' => 'Attendance date', 'exam_name' => 'Exam name', 'result' => 'Result', 'due_amount' => 'Due amount',
        'school_name' => 'School name', 'name' => 'Name of the person', 'date' => 'Today', 'amount_paid' => 'Amount paid', 'receipt_no' => 'Receipt number',
    ];

    /** one Bangladesh or international number in digits (8801XXXXXXXXX), or null when it cannot be a mobile number */
    public static function phone(?string $raw): ?string
    {
        $d = preg_replace('/\D+/', '', (string) $raw);
        $d = preg_replace('/^00/', '', $d);

        if (preg_match('/^01[3-9]\d{8}$/', $d)) {
            return '88' . $d;
        }
        if (preg_match('/^1[3-9]\d{8}$/', $d)) {
            return '880' . $d;
        }
        if (preg_match('/^8801[3-9]\d{8}$/', $d)) {
            return $d;
        }

        // another country: 8 to 15 digits, and not something that looks like a broken Bangladesh number
        return strlen($d) >= 8 && strlen($d) <= 15 && ! str_starts_with($d, '880') && ! str_starts_with($d, '01') ? $d : null;
    }

    /** @return array{0:int,1:string} segments and encoding (gsm | unicode) */
    public static function segments(string $text): array
    {
        if ($text === '') {
            return [0, 'gsm'];
        }

        $gsm = "@£\$¥èéùìòÇ\nØø\rÅåΔ_ΦΓΛΩΠΨΣΘΞÆæßÉ !\"#¤%&'()*+,-./0123456789:;<=>?¡ABCDEFGHIJKLMNOPQRSTUVWXYZÄÖÑÜ§¿abcdefghijklmnopqrstuvwxyzäöñüà";
        $ext = "^{}\\[~]|€\f";
        $units = 0;
        $isGsm = true;

        foreach (mb_str_split($text) as $ch) {
            if (str_contains($gsm, $ch)) {
                $units++;
            } elseif (str_contains($ext, $ch)) {
                $units += 2;
            } else {
                $isGsm = false;
                break;
            }
        }

        if ($isGsm) {
            return [$units <= 160 ? 1 : (int) ceil($units / 153), 'gsm'];
        }

        $units = strlen(mb_convert_encoding($text, 'UTF-16LE', 'UTF-8')) / 2;

        return [$units <= 70 ? 1 : (int) ceil($units / 67), 'unicode'];
    }

    /** the {names} used in a text */
    public static function used(string $body): array
    {
        preg_match_all('/\{([a-z_]+)\}/', $body, $m);

        return array_values(array_unique($m[1]));
    }

    public static function unknown(string $body): array
    {
        return array_values(array_diff(self::used($body), array_keys(self::VARIABLES)));
    }

    public static function fill(string $body, array $values): string
    {
        return preg_replace_callback('/\{([a-z_]+)\}/', fn ($m) => array_key_exists($m[1], $values) ? (string) $values[$m[1]] : $m[0], $body);
    }
}

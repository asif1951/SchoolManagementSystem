<?php

namespace App\Services\Fees;

/** An amount of taka written out, counting in thousand, lakh and crore. */
class Words
{
    private const EN = ['Zero', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine', 'Ten', 'Eleven', 'Twelve', 'Thirteen', 'Fourteen', 'Fifteen', 'Sixteen', 'Seventeen', 'Eighteen', 'Nineteen'];

    private const TENS = [2 => 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety'];

    private const BN = 'শূন্য এক দুই তিন চার পাঁচ ছয় সাত আট নয় দশ এগারো বারো তেরো চৌদ্দ পনেরো ষোলো সতেরো আঠারো উনিশ বিশ একুশ বাইশ তেইশ চব্বিশ পঁচিশ ছাব্বিশ সাতাশ আটাশ উনত্রিশ ত্রিশ একত্রিশ বত্রিশ তেত্রিশ চৌত্রিশ পঁয়ত্রিশ ছত্রিশ সাঁইত্রিশ আটত্রিশ উনচল্লিশ চল্লিশ একচল্লিশ বিয়াল্লিশ তেতাল্লিশ চুয়াল্লিশ পঁয়তাল্লিশ ছেচল্লিশ সাতচল্লিশ আটচল্লিশ উনপঞ্চাশ পঞ্চাশ একান্ন বায়ান্ন তিপ্পান্ন চুয়ান্ন পঞ্চান্ন ছাপ্পান্ন সাতান্ন আটান্ন উনষাট ষাট একষট্টি বাষট্টি তেষট্টি চৌষট্টি পঁয়ষট্টি ছেষট্টি সাতষট্টি আটষট্টি উনসত্তর সত্তর একাত্তর বাহাত্তর তিয়াত্তর চুয়াত্তর পঁচাত্তর ছিয়াত্তর সাতাত্তর আটাত্তর উনআশি আশি একাশি বিরাশি তিরাশি চুরাশি পঁচাশি ছিয়াশি সাতাশি আটাশি উননব্বই নব্বই একানব্বই বিরানব্বই তিরানব্বই চুরানব্বই পঁচানব্বই ছিয়ানব্বই সাতানব্বই আটানব্বই নিরানব্বই';

    public static function en(int $paisa): string
    {
        $under100 = fn (int $n) => $n < 20 ? self::EN[$n] : trim(self::TENS[intdiv($n, 10)] . ($n % 10 ? '-' . self::EN[$n % 10] : ''));
        $text = self::spell(intdiv($paisa, 100), $under100, ['crore' => 'Crore', 'lakh' => 'Lakh', 'thousand' => 'Thousand', 'hundred' => 'Hundred'], self::EN[0]);
        $rest = $paisa % 100;

        return "Taka {$text}" . ($rest ? ' and ' . $under100($rest) . ' Paisa' : '') . ' Only';
    }

    public static function bn(int $paisa): string
    {
        $words = explode(' ', self::BN);
        $under100 = fn (int $n) => $words[$n];
        $text = self::spell(intdiv($paisa, 100), $under100, ['crore' => 'কোটি', 'lakh' => 'লক্ষ', 'thousand' => 'হাজার', 'hundred' => 'শত'], $words[0]);
        $rest = $paisa % 100;

        return "{$text} টাকা" . ($rest ? ' ' . $under100($rest) . ' পয়সা' : '') . ' মাত্র';
    }

    private static function spell(int $n, \Closure $under100, array $names, string $zero): string
    {
        if ($n === 0) {
            return $zero;
        }

        $parts = [];

        foreach (['crore' => 10000000, 'lakh' => 100000, 'thousand' => 1000, 'hundred' => 100] as $key => $size) {
            if ($n >= $size) {
                $many = intdiv($n, $size);
                $parts[] = ($many < 100 ? $under100($many) : self::spell($many, $under100, $names, $zero)) . ' ' . $names[$key];
                $n %= $size;
            }
        }

        $n > 0 && $parts[] = $under100($n);

        return implode(' ', $parts);
    }
}

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * How to pay fees online, on Student → Mobile Banking, in English with its Bangla. Entries like any other: the office
 * edits them under Website Management → Student Pages, and the Bangla under Bangla Translations.
 */
return new class extends Migration
{
    /** the first entry is shown first; each line is [English, Bangla] */
    private const ENTRIES = [
        [
            ['How to pay fees online', 'অনলাইনে ফি দেওয়ার নিয়ম'],
            ['1. Open “Student → Pay Fees Online” on this website. No login is needed.', '১. এই ওয়েবসাইটের “শিক্ষার্থী → অনলাইনে ফি দিন” খুলুন। কোনো লগইন লাগবে না।'],
            ['2. Enter the student ID and date of birth, then press “Show my fees”.', '২. শিক্ষার্থী আইডি ও জন্মতারিখ দিয়ে “আমার ফি দেখুন” চাপুন।'],
            ['3. The fees that are due are shown. Untick any you do not want to pay now.', '৩. বাকি ফিগুলো দেখা যাবে। এখন যেটি দিতে চান না, সেটির টিক তুলে দিন।'],
            ['4. Press “Pay”. The secure SSLCommerz page opens.', '৪. “পরিশোধ করুন” চাপুন। SSLCommerz-এর নিরাপদ পেজ খুলবে।'],
            ['5. Pay there with bKash, Nagad, Rocket, a card or internet banking.', '৫. সেখানে বিকাশ, নগদ, রকেট, কার্ড বা ইন্টারনেট ব্যাংকিং দিয়ে টাকা দিন।'],
            ['6. You come back to this website by yourself and the receipt is shown. Print it or save it as a PDF.', '৬. নিজে থেকেই এই ওয়েবসাইটে ফিরে আসবেন এবং রসিদ দেখা যাবে। রসিদটি প্রিন্ট করুন বা পিডিএফ হিসেবে রাখুন।'],
        ],
        [
            ['Please remember when paying online', 'অনলাইনে ফি দেওয়ার সময় মনে রাখুন'],
            ['- If money was taken but no receipt is shown, do not pay again. Come back a little later and look under “Earlier online payments”.', '- টাকা কেটে গেছে কিন্তু রসিদ আসেনি, এমন হলে আবার টাকা দেবেন না। একটু পরে এসে “আগের অনলাইন পেমেন্ট” অংশে দেখুন।'],
            ['- If the payment failed or was cancelled, press “Pay again”.', '- পেমেন্ট সফল না হলে বা বাতিল হলে “আবার দিন” চাপুন।'],
            ['- Never tell anyone your PIN or OTP. The school never asks for them.', '- আপনার পিন বা ওটিপি কাউকে বলবেন না। বিদ্যালয় কখনো এগুলো জানতে চায় না।'],
            ['- If your fees are not shown or anything is wrong, contact the school office.', '- ফি দেখা না গেলে বা কোনো ভুল থাকলে বিদ্যালয়ের অফিসে যোগাযোগ করুন।'],
        ],
    ];

    public function up(): void
    {
        // tests make their own entries
        if (app()->environment('testing')) {
            return;
        }

        $now = now();

        // the page shows the newest first
        foreach (array_reverse(self::ENTRIES) as $lines) {
            [$title] = $lines[0];

            if (! DB::table('website_documents')->where('kind', 'mobile-banking')->where('title', $title)->exists()) {
                DB::table('website_documents')->insert(['kind' => 'mobile-banking', 'title' => $title, 'body' => implode("\n", array_column(array_slice($lines, 1), 0)),
                    'published' => true, 'created_at' => $now, 'updated_at' => $now]);
            }

            foreach ($lines as [$en, $bn]) {
                DB::table('translations')->insertOrIgnore(['hash' => sha1($en), 'source' => $en, 'bn' => $bn, 'manual' => true, 'created_at' => $now, 'updated_at' => $now]);
            }
        }
    }

    /** the office may have rewritten them by now: nothing is removed */
    public function down(): void
    {
    }
};

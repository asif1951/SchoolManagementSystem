<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * SMS Management.
 *
 *  sms_gateways         the providers (credentials encrypted), one is the default
 *  sms_gateway_history  every change of a gateway's settings (never the secrets)
 *  sms_categories       what a message is about
 *  sms_templates        reusable wording with {variables}
 *  sms_batches          one send action; its token stops a double click sending twice
 *  sms_messages         one message to one number, with its real delivery state
 *  sms_logs             what the gateways answered (secrets removed)
 *  sms_rules            automatic messages and their settings
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sms_gateways', function (Blueprint $t) {
            $t->id();
            $t->string('name', 80)->unique();
            $t->string('driver', 12)->default('http');           // http | log (log sends nothing: for trying the screens)
            $t->string('api_url', 500)->nullable();
            $t->string('http_method', 4)->default('POST');       // GET | POST
            $t->string('body_format', 6)->default('form');       // query | form | json
            $t->string('auth', 8)->default('none');              // none | basic | bearer
            $t->text('api_key')->nullable();                     // encrypted
            $t->text('api_secret')->nullable();                  // encrypted
            $t->string('sender_id', 30)->nullable();
            $t->text('params')->nullable();                      // JSON: field => "{to}" "{message}" "{sender}" "{api_key}" "{secret}"
            $t->string('success_path', 100)->nullable();         // JSON path of the answer that says "accepted"
            $t->string('success_values', 200)->nullable();       // comma separated; empty: any 2xx answer is accepted
            $t->string('id_path', 100)->nullable();              // JSON path of the provider's message id
            $t->string('error_path', 100)->nullable();
            $t->string('balance_url', 500)->nullable();
            $t->string('balance_path', 100)->nullable();
            $t->string('status_url', 500)->nullable();          // asks for the state of one message: {id}
            $t->string('status_path', 100)->nullable();
            $t->string('dlr_id_field', 60)->nullable();         // the delivery receipt the provider posts back to us
            $t->string('dlr_status_field', 60)->nullable();
            $t->string('delivered_values', 200)->nullable();
            $t->string('failed_values', 200)->nullable();
            $t->string('webhook_token', 40)->unique();
            $t->decimal('price_per_segment', 8, 4)->default(0);
            $t->unsignedSmallInteger('rate_per_minute')->default(120);
            $t->boolean('is_active')->default(true);
            $t->boolean('is_default')->default(false);
            $t->decimal('balance', 14, 4)->nullable();
            $t->timestamp('balance_checked_at')->nullable();
            $t->timestamps();
        });

        Schema::create('sms_gateway_history', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('gateway_id')->nullable()->index();
            $t->string('gateway_name', 80);
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('action', 20);
            $t->json('changes')->nullable();
            $t->timestamp('created_at')->useCurrent();
        });

        Schema::create('sms_categories', function (Blueprint $t) {
            $t->id();
            $t->string('name', 80)->unique();
            $t->string('code', 30)->unique();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('sms_templates', function (Blueprint $t) {
            $t->id();
            $t->string('name', 100)->unique();
            $t->foreignId('category_id')->nullable()->constrained('sms_categories')->nullOnDelete();
            $t->text('body');
            $t->boolean('is_active')->default(true);
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['category_id', 'is_active']);
        });

        Schema::create('sms_batches', function (Blueprint $t) {
            $t->id();
            $t->string('token', 40)->unique();
            $t->string('source', 8)->default('manual');         // manual | auto
            $t->foreignId('category_id')->nullable()->constrained('sms_categories')->nullOnDelete();
            $t->foreignId('gateway_id')->nullable()->constrained('sms_gateways')->nullOnDelete();
            $t->unsignedInteger('total')->default(0);
            $t->timestamp('scheduled_at')->nullable();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('created_at')->useCurrent();
        });

        Schema::create('sms_messages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('batch_id')->nullable()->constrained('sms_batches')->nullOnDelete();
            $t->foreignId('gateway_id')->nullable()->constrained('sms_gateways')->nullOnDelete();
            $t->foreignId('category_id')->nullable()->constrained('sms_categories')->nullOnDelete();
            $t->foreignId('template_id')->nullable()->constrained('sms_templates')->nullOnDelete();
            $t->string('recipient_type', 10);                    // student | teacher | staff | custom
            $t->unsignedBigInteger('recipient_id')->nullable();
            $t->string('recipient_name', 150)->nullable();
            $t->string('phone', 20);
            $t->text('body');
            $t->unsignedSmallInteger('segments')->default(1);
            $t->decimal('cost', 12, 4)->nullable();
            $t->string('status', 10)->default('pending');        // scheduled pending sending sent delivered failed
            $t->timestamp('scheduled_at')->nullable();
            $t->timestamp('queued_at')->nullable();
            $t->timestamp('next_attempt_at')->nullable();
            $t->timestamp('sent_at')->nullable();
            $t->timestamp('delivered_at')->nullable();
            $t->unsignedTinyInteger('attempts')->default(0);
            $t->string('provider_message_id', 100)->nullable();
            $t->string('error', 300)->nullable();
            $t->string('dedupe_key', 120)->nullable()->unique();   // an automatic message is made once
            $t->string('source', 8)->default('manual');
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();

            $t->index(['status', 'scheduled_at']);
            $t->index(['status', 'queued_at']);
            $t->index(['gateway_id', 'provider_message_id']);
            $t->index(['created_at']);
            $t->index(['category_id', 'created_at']);
            $t->index('phone');
        });

        Schema::create('sms_logs', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('message_id')->nullable()->index();
            $t->unsignedBigInteger('gateway_id')->nullable();
            $t->string('kind', 10);                              // send | balance | status | receipt | test
            $t->unsignedSmallInteger('http_status')->nullable();
            $t->string('summary', 1000)->nullable();
            $t->timestamp('created_at')->useCurrent();
            $t->index('created_at');
        });

        Schema::create('sms_rules', function (Blueprint $t) {
            $t->id();
            $t->string('key', 30)->unique();
            $t->string('name', 100);
            $t->string('about', 250)->nullable();
            $t->foreignId('category_id')->nullable()->constrained('sms_categories')->nullOnDelete();
            $t->foreignId('template_id')->nullable()->constrained('sms_templates')->nullOnDelete();
            $t->boolean('is_active')->default(false);
            $t->json('settings')->nullable();
            $t->timestamp('enabled_at')->nullable();
            $t->unsignedBigInteger('cursor')->default(0);
            $t->timestamp('last_run_at')->nullable();
            $t->timestamps();
        });

        $now = now();
        $cats = [
            'admission' => 'Student Admission Confirmation', 'attendance' => 'Attendance Notification', 'absence' => 'Absence Notification', 'exam_routine' => 'Examination Routine',
            'exam_result' => 'Examination Result', 'fee_reminder' => 'Fee Payment Reminder', 'due_reminder' => 'Due Payment Reminder', 'payment' => 'Payment Confirmation',
            'holiday' => 'Holiday Announcement', 'class_schedule' => 'Class Schedule', 'emergency' => 'Emergency Notification', 'general' => 'General Announcement',
        ];
        $catId = [];
        foreach ($cats as $code => $name) {
            $catId[$code] = DB::table('sms_categories')->insertGetId(['name' => $name, 'code' => $code, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
        }

        $tpl = [
            'admission' => ['Admission confirmation', 'Dear {guardian_name}, {student_name} (ID {student_id}) is admitted to {class_name} {section_name}. Welcome to {school_name}.'],
            'absence' => ['Absent today', 'Dear {guardian_name}, {student_name} ({class_name}) was absent from school on {attendance_date}. {school_name}'],
            'payment' => ['Payment received', 'Dear {guardian_name}, we received {amount_paid} Tk for {student_name} on {date}. Receipt {receipt_no}. Thank you. {school_name}'],
            'due_reminder' => ['Fee due reminder', 'Dear {guardian_name}, {student_name} has {due_amount} Tk unpaid fees. Please pay soon. {school_name}'],
            'exam_result' => ['Result published', 'Dear {guardian_name}, the {exam_name} result of {student_name}: {result}. {school_name}'],
            'general' => ['General notice', 'Dear {guardian_name}, a notice from {school_name}: '],
            'holiday' => ['Holiday notice', 'Dear {guardian_name}, {school_name} will remain closed on '],
        ];
        $tplId = [];
        foreach ($tpl as $code => [$name, $body]) {
            $tplId[$code] = DB::table('sms_templates')->insertGetId(['name' => $name, 'category_id' => $catId[$code], 'body' => $body, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
        }

        $rules = [
            ['admission', 'Admission confirmation', 'When a student is admitted, the guardian gets a message.', 'admission', ['skip_bulk_over' => 20]],
            ['absence', 'Absence notice', "When a student is marked absent for the day, the guardian is told after the chosen time.", 'absence', ['send_after' => '10:30']],
            ['payment', 'Payment confirmation', 'After a fee receipt is made, the guardian gets the amount and receipt number.', 'payment', []],
            ['due_reminder', 'Fee due reminder', 'Once a month, guardians of students with unpaid fees are reminded.', 'due_reminder', ['day_of_month' => 5, 'send_after' => '10:00', 'min_due' => 1]],
            ['result', 'Result published', 'When a class result is published, each guardian gets the result.', 'exam_result', []],
        ];
        foreach ($rules as [$key, $name, $about, $code, $settings]) {
            DB::table('sms_rules')->insert(['key' => $key, 'name' => $name, 'about' => $about, 'category_id' => $catId[$code], 'template_id' => $tplId[$code], 'is_active' => false, 'settings' => json_encode($settings), 'created_at' => $now, 'updated_at' => $now]);
        }
    }

    public function down(): void
    {
        foreach (['sms_rules', 'sms_logs', 'sms_messages', 'sms_batches', 'sms_templates', 'sms_categories', 'sms_gateway_history', 'sms_gateways'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};

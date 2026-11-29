<?php

use App\Support\PersonId;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * HR becomes the one place a teacher or member of staff exists.
 *
 *   employees          who works here (now with the optional login `user_id` and the website fields)
 *   users              who may sign in
 *   teaching work      points to employees: class teachers, subject teachers, routine, teaching plans and logs
 *   actions            (assigned_by, approved_by, created_by …) stay on users
 *
 * Every existing assignment is carried over: each teacher account, and each website profile, becomes an HR record.
 * The class's own teacher column, the stored teacher names, the subject names and the separate website `teachers` table
 * go away. Nothing is thrown away without a place to go; BACK UP THE DATABASE FIRST — it cannot be rolled back.
 */
return new class extends Migration
{
    /** columns that held a user id and now hold an employee id (the column name stays) */
    private const REPOINT = [['class_routine_slots', 'teacher_id'], ['teaching_plans', 'teacher_id'], ['teaching_logs', 'teacher_id'], ['teaching_logs', 'substitute_id'], ['attendance_sessions', 'teacher_id']];

    private const OFFSET = 1000000000;

    public function up(): void
    {
        $this->check();

        Schema::table('employees', function (Blueprint $t) {
            $t->foreignId('user_id')->nullable()->unique()->constrained('users')->nullOnDelete();
            $t->boolean('show_on_website')->default(false);
            $t->boolean('website_contact')->default(false);          // also publish the mobile and email
            $t->unsignedSmallInteger('website_order')->default(0);
            $t->string('bio', 2000)->nullable();
            $t->index(['show_on_website', 'status', 'website_order']);
        });

        // a record carried over from an account may not have these yet; the HR forms require them
        Schema::table('employees', function (Blueprint $t) {
            $t->string('gender', 10)->nullable()->change();
            $t->string('phone', 20)->nullable()->change();
            $t->date('joining_date')->nullable()->change();
            $t->unsignedBigInteger('designation_id')->nullable()->change();
        });

        // foreign keys to users come off before the values change
        foreach (self::REPOINT as [$table, $column]) {
            $this->dropForeignOn($table, $column);
        }

        Schema::table('class_subject_teachers', function (Blueprint $t) {
            $t->unsignedBigInteger('subject_id')->nullable()->after('class_id');
            $t->unsignedBigInteger('teacher_id')->nullable()->after('subject_id');
        });
        Schema::table('class_teacher_assignments', fn (Blueprint $t) => $t->unsignedBigInteger('teacher_id')->nullable()->after('class_id'));

        DB::transaction(function () {
            $this->importAccounts();
            $this->importWebsiteProfiles();
            $this->repoint();
        });

        foreach (self::REPOINT as [$table, $column]) {
            $required = $table !== 'class_routine_slots' && $column === 'teacher_id' && $table !== 'attendance_sessions';

            Schema::table($table, function (Blueprint $t) use ($column, $required) {
                $key = $t->foreign($column)->references('id')->on('employees');
                // a person is never deleted in HR; if one ever were, history that needs a teacher must block it
                $required ? $key->restrictOnDelete() : $key->nullOnDelete();
            });
        }

        $this->dropForeignOn('class_subject_teachers', 'user_id');
        Schema::table('class_subject_teachers', function (Blueprint $t) {
            $t->unsignedBigInteger('subject_id')->nullable(false)->change();
            $t->unsignedBigInteger('teacher_id')->nullable(false)->change();
            $t->index(['class_id', 'subject_id', 'ends_on'], 'idx_cst_class_subject');
            $t->index(['teacher_id', 'ends_on'], 'idx_cst_teacher');
            $t->foreign('subject_id')->references('id')->on('subjects')->restrictOnDelete();
            $t->foreign('teacher_id')->references('id')->on('employees')->restrictOnDelete();
        });
        Schema::table('class_subject_teachers', function (Blueprint $t) {
            $t->dropIndex('idx_cst_class_subject_current');
            $t->dropIndex('idx_cst_user_current');
            $t->dropColumn(['subject', 'user_id', 'teacher_name']);
        });

        $this->dropForeignOn('class_teacher_assignments', 'user_id');
        Schema::table('class_teacher_assignments', function (Blueprint $t) {
            $t->unsignedBigInteger('teacher_id')->nullable(false)->change();
            $t->index(['teacher_id', 'ends_on'], 'idx_cta_teacher');
            $t->foreign('teacher_id')->references('id')->on('employees')->restrictOnDelete();
        });
        Schema::table('class_teacher_assignments', function (Blueprint $t) {
            $t->dropIndex('idx_cta_user_current');
            $t->dropColumn(['user_id', 'teacher_name']);
        });

        // the current class teacher is the open assignment; no second copy on the class
        $this->dropForeignOn('classes', 'class_teacher_id');
        Schema::table('classes', function (Blueprint $t) {
            $t->dropIndex('idx_classes_teacher');
            $t->dropColumn('class_teacher_id');
        });

        Schema::dropIfExists('teachers');
    }

    public function down(): void
    {
        throw new RuntimeException('This change cannot be rolled back. Restore the database backup taken before it.');
    }

    /** stop, before anything changes, if something could not be carried over */
    private function check(): void
    {
        $unknown = DB::table('class_subject_teachers as t')->leftJoin('subjects as s', 's.name', '=', 't.subject')->whereNull('s.id')->distinct()->pluck('t.subject');

        if ($unknown->isNotEmpty()) {
            throw new RuntimeException('Subject teachers use subjects that are not in the subject list: ' . $unknown->implode(', ') . '. Add them under Subjects, then migrate again.');
        }
    }

    private function dropForeignOn(string $table, string $column): void
    {
        foreach (Schema::getForeignKeys($table) as $key) {
            if ($key['columns'] === [$column]) {
                Schema::table($table, fn (Blueprint $t) => $t->dropForeign($key['name']));
            }
        }
    }

    private function newEmployee(array $data): int
    {
        $now = now();
        $uid = $data['uid'] ?? null;

        if (! $uid || DB::table('employees')->where('uid', $uid)->exists()) {
            $uid = PersonId::next($data['kind'] === 'teacher' ? PersonId::TEACHER : PersonId::STAFF);
        }

        return DB::table('employees')->insertGetId(['uid' => $uid] + $data + ['status' => 'active', 'created_at' => $now, 'updated_at' => $now]);
    }

    /** every teacher account, and every account that holds teaching work, gets (or is linked to) an HR record */
    private function importAccounts(): void
    {
        $ids = DB::table('users')->where('role', 'teacher')->pluck('id');

        foreach ([['class_subject_teachers', 'user_id'], ['class_teacher_assignments', 'user_id'], ['classes', 'class_teacher_id'], ...self::REPOINT] as [$table, $column]) {
            $ids = $ids->merge(DB::table($table)->whereNotNull($column)->distinct()->pluck($column));
        }

        // an attendance sheet could name an account that no longer exists
        foreach (DB::table('users')->whereIn('id', $ids->unique()->values())->orderBy('id')->get() as $user) {
            $same = DB::table('employees')->whereNull('user_id')->where(fn ($q) => $q->where('uid', $user->uid)->orWhere('email', $user->email))->orderByRaw('uid = ? DESC', [$user->uid])->first();

            if ($same) {
                DB::table('employees')->where('id', $same->id)->update(['user_id' => $user->id]);
            } else {
                $this->newEmployee(['uid' => $user->uid, 'kind' => 'teacher', 'name_en' => mb_substr($user->name, 0, 150), 'email' => $user->email, 'user_id' => $user->id]);
            }
        }
    }

    private function importWebsiteProfiles(): void
    {
        if (! Schema::hasTable('teachers')) {
            return;
        }

        foreach (DB::table('teachers')->orderBy('id')->get() as $p) {
            $e = DB::table('employees')->where(function ($q) use ($p) {
                $q->where('uid', $p->uid ?: '-');
                $p->email && $q->orWhere('email', $p->email);
            })->first();
            $kind = $e->kind ?? (preg_match('/teacher|lecturer|principal|শিক্ষক|প্রভাষক/iu', (string) $p->designation) || blank($p->designation) ? 'teacher' : 'staff');
            $phone = preg_match('/^01[3-9]\d{8}$/', $digits = '0' . substr(preg_replace('/\D+/', '', (string) $p->phone), -10)) ? $digits : null;
            $web = ['show_on_website' => $p->display_on_website && $p->status === 'active', 'website_order' => max(0, min(65000, (int) $p->order)), 'bio' => $p->bio, 'website_contact' => true];
            $profile = ['photo' => $p->photo, 'phone' => $phone, 'designation_id' => $this->designation($kind, $p->designation),
                'education' => filled($p->qualification) ? json_encode([['degree' => $p->qualification]], JSON_UNESCAPED_UNICODE) : null];

            if ($e) {
                // fill only what HR does not have yet
                DB::table('employees')->where('id', $e->id)->update($web + array_filter($profile, fn ($v, $k) => $v !== null && blank($e->{$k}), ARRAY_FILTER_USE_BOTH));
            } else {
                $this->newEmployee(['uid' => $p->uid, 'kind' => $kind, 'name_en' => mb_substr($p->name, 0, 150), 'email' => $p->email] + $web + $profile
                    + ($p->status === 'active' ? [] : ['status' => 'resigned', 'left_on' => substr((string) ($p->updated_at ?: now()), 0, 10), 'leaving_reason' => 'Was inactive on the website list']));
            }
        }
    }

    private function designation(string $kind, ?string $name): ?int
    {
        $name = trim((string) preg_replace('/\s+/u', ' ', (string) $name));

        if ($name === '') {
            return null;
        }

        $group = "{$kind}_designation";
        $id = DB::table('hr_options')->where('group', $group)->where('name', $name)->value('id');

        return $id ?: DB::table('hr_options')->insertGetId(['group' => $group, 'name' => mb_substr($name, 0, 120),
            'sort_order' => (int) DB::table('hr_options')->where('group', $group)->max('sort_order') + 1, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function repoint(): void
    {
        $map = DB::table('employees')->whereNotNull('user_id')->pluck('id', 'user_id');

        // plain columns: moved out of the way first, so a user id and an employee id can never be mistaken
        foreach (self::REPOINT as [$table, $column]) {
            DB::statement("UPDATE {$table} SET {$column} = {$column} + " . self::OFFSET . " WHERE {$column} IS NOT NULL");
            DB::statement("UPDATE {$table} x JOIN employees e ON e.user_id = x.{$column} - " . self::OFFSET . " SET x.{$column} = e.id WHERE x.{$column} >= " . self::OFFSET);

            $left = DB::table($table)->where($column, '>=', self::OFFSET)->count();

            if ($left && $table === 'attendance_sessions') {
                DB::table($table)->where($column, '>=', self::OFFSET)->update([$column => null]);     // the sheet keeps the teacher's name
            } elseif ($left) {
                throw new RuntimeException("{$left} rows of {$table}.{$column} name an account that does not exist.");
            }
        }

        // the published routines are stored copies
        foreach (DB::table('class_routines')->whereNotNull('published_slots')->get(['id', 'published_slots']) as $r) {
            $slots = array_map(function ($s) use ($map) {
                if (! empty($s['teacher_id'])) {
                    $s['teacher_id'] = isset($map[$s['teacher_id']]) ? (int) $map[$s['teacher_id']] : null;
                }

                return $s;
            }, json_decode($r->published_slots, true) ?: []);
            DB::table('class_routines')->where('id', $r->id)->update(['published_slots' => json_encode($slots, JSON_UNESCAPED_UNICODE)]);
        }

        DB::statement('UPDATE class_subject_teachers t JOIN subjects s ON s.name = t.subject SET t.subject_id = s.id');

        // a class with a teacher but no open history line gets one; an open line that disagrees is closed
        $today = now()->toDateString();

        foreach (DB::table('classes')->whereNotNull('class_teacher_id')->get(['id', 'class_teacher_id', 'created_at']) as $c) {
            $open = DB::table('class_teacher_assignments')->where('class_id', $c->id)->whereNull('ends_on');

            if (! (clone $open)->where('user_id', $c->class_teacher_id)->exists()) {
                $open->update(['ends_on' => $today]);
                DB::table('class_teacher_assignments')->insert(['class_id' => $c->id, 'user_id' => $c->class_teacher_id, 'teacher_name' => (string) DB::table('users')->where('id', $c->class_teacher_id)->value('name'),
                    'starts_on' => substr((string) ($c->created_at ?: $today), 0, 10), 'created_at' => now(), 'updated_at' => now()]);
            }
        }

        foreach (DB::table('classes')->whereNull('class_teacher_id')->pluck('id') as $id) {
            DB::table('class_teacher_assignments')->where('class_id', $id)->whereNull('ends_on')->update(['ends_on' => $today]);
        }

        foreach (['class_subject_teachers', 'class_teacher_assignments'] as $table) {
            DB::statement("UPDATE {$table} t JOIN employees e ON e.user_id = t.user_id SET t.teacher_id = e.id");

            // history of an account that was deleted: a former teacher under the stored name
            foreach (DB::table($table)->whereNull('teacher_id')->get(['teacher_name', 'ends_on'])->groupBy('teacher_name') as $name => $rows) {
                $label = (string) $name !== '' ? (string) $name : 'Former teacher';
                $id = DB::table('employees')->where('name_en', $label)->where('status', '!=', 'active')->value('id')
                    ?? $this->newEmployee(['kind' => 'teacher', 'name_en' => mb_substr($label, 0, 150), 'status' => 'resigned', 'left_on' => substr((string) ($rows->max('ends_on') ?: $today), 0, 10),
                        'leaving_reason' => 'Account removed before HR records began']);
                DB::table($table)->whereNull('teacher_id')->where('teacher_name', $name)->update(['teacher_id' => $id, 'ends_on' => DB::raw("COALESCE(ends_on, '{$today}')")]);
            }
        }
    }
};

<?php

namespace App\Services;

use App\Models\Achievement;
use App\Models\CampusPlace;
use App\Models\Gallery;
use App\Models\Hr\Employee;
use App\Models\LeaderMessage;
use App\Models\Notice;
use App\Models\StudyReason;
use App\Models\Translation;
use App\Models\WebsiteAbout;
use App\Models\WebsiteContact;
use App\Models\WebsiteEvent;
use App\Models\WebsiteHero;
use App\Models\WebsiteSetting;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Client\Pool;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * The Bangla of what the school writes. Each line is translated once, by Google Translate, and kept in the
 * `translations` table; the office can correct any of them and a correction is never overwritten by the machine.
 * Nothing here makes a visitor wait: what is not translated yet is shown as written and fetched after the page has
 * been sent.
 */
final class Translator
{
    /** the same service by two addresses: a server that is refused at one is often let in at the other */
    private const ENDPOINTS = ['https://translate.googleapis.com/translate_a/single', 'https://translate.google.com/translate_a/single'];

    /** a longer paragraph is sent sentence by sentence */
    private const LONG = 1200;

    /** a page asks the browser to come back for the Bangla only while the first few tries are running */
    private const PAGE_TRIES = 3;

    /** why the last attempt failed, for whoever pressed the button */
    public static ?string $problem = null;

    /** lines, table cells and the bold marks of the school's writing are kept exactly; only the words between them go */
    private const BREAKS = '/(\r\n|\r|\n|\||\*\*)/';

    /**
     * What is translated ahead of any visitor: model => [which of its rows are public, its written fields].
     *
     * @return array<class-string<Model>, array{0: array<string, mixed>, 1: list<string>}>
     */
    public static function sources(): array
    {
        return [
            Notice::class => [['status' => 'published'], ['title', 'description']],
            WebsiteEvent::class => [[], ['title', 'location', 'description']],
            WebsiteAbout::class => [[], ['about_title', 'about_subtitle', 'about_description', 'school_history', 'mission', 'vision', 'core_values']],
            \App\Models\AboutSection::class => [['published' => true], ['title', 'body']],
            \App\Models\FounderDonor::class => [['published' => true], ['name', 'designation', 'contribution', 'since', 'body']],
            \App\Models\GoverningMember::class => [['published' => true], ['name', 'designation', 'since', 'body']],
            \App\Models\ExGoverningMember::class => [['published' => true], ['name', 'designation', 'since', 'body']],
            \App\Models\ExPrincipal::class => [['published' => true], ['name', 'designation', 'since', 'body']],
            \App\Models\WebsiteAdministrator::class => [['published' => true], ['name', 'designation', 'since', 'body']],
            WebsiteHero::class => [[], ['hero_title', 'hero_subtitle', 'hero_image_alt', 'button1_text', 'button2_text']],
            WebsiteSetting::class => [[], ['school_name', 'school_motto', 'address', 'short_description']],
            WebsiteContact::class => [[], ['address', 'office_hours']],
            Achievement::class => [['published' => true], ['title', 'body']],
            LeaderMessage::class => [[], ['name', 'designation', 'message']],
            StudyReason::class => [[], ['text']],
            CampusPlace::class => [['published' => true], ['title', 'body']],
            Gallery::class => [[], ['title']],
            Employee::class => [['show_on_website' => true, 'status' => 'active'], ['name_en', 'bio']],
            \App\Models\Exam::class => [['status' => 'open'], ['name', 'instructions']],
            \App\Models\Subject::class => [[], ['name']],
            \App\Models\JobCircular::class => [['published' => true], ['title', 'department', 'age_limit', 'experience', 'salary', 'location', 'fee', 'interview', 'education', 'responsibilities', 'requirements', 'how_to_apply']],
            \App\Models\WebsiteDocument::class => [['published' => true], ['title', 'body', 'authority']],
            \App\Models\BookListItem::class => [['published' => true], ['title', 'subject', 'author', 'publisher']],
            \App\Models\FacilityItem::class => [['published' => true], ['title', 'body']],
        ];
    }

    /** the pieces of a text that are translated on their own, already trimmed; pieces without English letters are left */
    public static function segments(?string $text): array
    {
        $out = [];
        foreach (preg_split(self::BREAKS, (string) $text) ?: [] as $line) {
            $line = trim($line);
            $parts = strlen($line) > self::LONG ? preg_split('/(?<=[.!?])\s+/', $line) : [$line];
            foreach ($parts as $part) {
                // web and mail addresses stay as they are
                if (preg_match('/[A-Za-z]/', $part) && ! preg_match('~^(https?://\S+|\S+@\S+\.\S+|www\.\S+)$~', $part)) {
                    $out[] = $part;
                }
            }
        }

        return $out;
    }

    /** @param array<string, string> $bangla segment => Bangla, as lookup() gives it */
    public static function apply(string $text, array $bangla): string
    {
        $pieces = preg_split(self::BREAKS, $text, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$text];
        foreach ($pieces as $i => $piece) {
            $line = trim($piece);
            if ($i % 2 || $line === '') {
                continue;
            }
            $new = $bangla[$line] ?? null;
            if ($new === null && strlen($line) > self::LONG) {
                $new = implode(' ', array_map(fn ($s) => $bangla[$s] ?? $s, preg_split('/(?<=[.!?])\s+/', $line)));
            }
            if ($new !== null) {
                $pieces[$i] = str_replace($line, $new, $piece);
            }
        }

        return implode('', $pieces);
    }

    /**
     * What is already known of these segments, in one query. The ones never seen are written down to be translated.
     *
     * @return array{0: array<string, string>, 1: bool} segment => Bangla, and whether some are still waiting
     */
    public static function lookup(array $segments): array
    {
        $segments = array_values(array_unique($segments));
        if (! $segments) {
            return [[], false];
        }
        $byHash = [];
        foreach ($segments as $segment) {
            $byHash[sha1($segment)] = $segment;
        }

        $bangla = [];
        $waiting = false;
        $seen = [];
        foreach (array_chunk(array_keys($byHash), 500) as $hashes) {
            foreach (Translation::query()->whereIn('hash', $hashes)->get(['hash', 'bn', 'tries']) as $row) {
                $seen[$row->hash] = true;
                if ($row->bn !== null) {
                    $bangla[$byHash[$row->hash]] = self::digits($row->bn);
                } elseif ($row->tries < self::PAGE_TRIES) {
                    $waiting = true;
                }
            }
        }

        if ($new = array_diff_key($byHash, $seen)) {
            $now = now();
            $rows = [];
            foreach ($new as $hash => $segment) {
                $rows[] = ['hash' => $hash, 'source' => $segment, 'created_at' => $now, 'updated_at' => $now];
            }
            foreach (array_chunk($rows, 200) as $chunk) {
                Translation::query()->insertOrIgnore($chunk);
            }
            $waiting = true;
        }

        return [$bangla, $waiting];
    }

    /** Translate what is waiting, a few at a time. Returns how many were done. */
    public static function fill(int $limit = 150): int
    {
        if (! config('services.translate.enabled')) {
            return 0;
        }
        $lock = Cache::lock('translations.fill', 120);
        if (! $lock->get()) {
            return 0;
        }

        $done = 0;
        self::$problem = null;
        try {
            // a line that keeps failing is asked for less and less often (2, 4, 8 … minutes, at most 6 hours), but never given up
            $rows = Translation::query()->whereNull('bn')
                ->where(fn ($q) => $q->whereNull('tried_at')->orWhere('tried_at', '<', now()->subMinute()))
                ->orderBy('tries')->orderBy('id')->limit($limit * 4)->get()
                ->filter(fn (Translation $t) => $t->tried_at === null || $t->tried_at->lt(now()->subMinutes(min(360, 2 ** $t->tries))))
                ->take($limit)->values();

            foreach ($rows->chunk(10) as $chunk) {
                $chunk = $chunk->values();
                $results = [];
                foreach (self::ENDPOINTS as $endpoint) {
                    $todo = $chunk->filter(fn ($row, $i) => ! isset($results[$i]))->all();
                    if (! $todo) {
                        break;
                    }
                    $answers = Http::pool(fn (Pool $pool) => collect($todo)->map(fn (Translation $row) => $pool->connectTimeout(3)->timeout(8)->asForm()
                        ->post($endpoint . '?client=gtx&sl=en&tl=bn&dt=t', ['q' => self::readable($row->source)]))->all());
                    foreach (array_keys($todo) as $n => $i) {
                        $bangla = self::read($answers[$n] ?? null);
                        if ($bangla !== null) {
                            $results[$i] = $bangla;
                        }
                    }
                }

                $failed = 0;
                foreach ($chunk as $i => $row) {
                    $bangla = $results[$i] ?? null;
                    // written only while still empty: the office may have typed its own meanwhile
                    Translation::query()->whereKey($row->id)->whereNull('bn')->update(
                        ['bn' => $bangla, 'tries' => $bangla === null ? $row->tries + 1 : $row->tries, 'tried_at' => now(), 'updated_at' => now()]
                    );
                    $bangla === null ? $failed++ : $done++;
                }
                // the service is not answering: leave the rest for later rather than keep knocking
                if ($failed === $chunk->count()) {
                    break;
                }
            }
        } finally {
            $lock->release();
        }
        // for the screen of the office: it can say why nothing is turning Bangla, long after the visit that failed
        self::$problem ? Cache::put('translations.problem', self::$problem, now()->addDay()) : ($done ? Cache::forget('translations.problem') : null);

        return $done;
    }

    /** a held-down key ("2024kkkkkk") is set apart, or the whole line comes back as it went */
    private static function readable(string $text): string
    {
        return trim(preg_replace(['/(\p{L})\1{3,}/u', '/ {2,}/'], [' $0 ', ' '], $text) ?? $text);
    }

    /** Bangla figures in Bangla writing; a mail or web address keeps its own */
    public static function digits(string $text): string
    {
        $figures = array_combine(range(0, 9), ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯']);

        // a number on its own, not the digit inside a name or a code ("As1f", "2024kk")
        return preg_replace_callback('/\S+/u', fn ($m) => preg_match('~@|://|www\.~', $m[0]) ? $m[0]
            : (preg_replace_callback('/(?<![A-Za-z\d])\d+(?![A-Za-z\d])/', fn ($n) => strtr($n[0], $figures), $m[0]) ?? $m[0]), $text) ?? $text;
    }

    private static function read(mixed $answer): ?string
    {
        if ($answer instanceof \Throwable) {
            self::$problem = $answer->getMessage();

            return null;
        }
        if (! $answer instanceof \Illuminate\Http\Client\Response || ! $answer->successful()) {
            self::$problem = $answer instanceof \Illuminate\Http\Client\Response ? 'Google answered with error ' . $answer->status() : 'no answer';

            return null;
        }
        $parts = $answer->json()[0] ?? null;
        if (! is_array($parts)) {
            return null;
        }
        $bangla = trim(implode('', array_map(fn ($p) => (string) ($p[0] ?? ''), $parts)));

        return $bangla === '' ? null : $bangla;
    }

    /** A record of the public website was saved: translate its writing once the answer has gone to the browser. */
    public static function saved(Model $model): void
    {
        [$where, $fields] = self::sources()[$model::class];
        foreach ($where as $column => $value) {
            // a row just made carries only what was set, so a column left to the database is read from it
            $has = array_key_exists($column, $model->getAttributes()) ? $model->getAttribute($column) : $model->fresh()?->getAttribute($column);
            if ($has != $value) {
                return;
            }
        }

        self::preferOwn($model);
        [, $waiting] = self::lookup(self::written($model, $fields));
        if ($waiting) {
            app()->terminating(fn () => self::fill());
        }
    }

    public static function written(Model $model, array $fields): array
    {
        return array_merge([], ...array_map(fn ($f) => self::segments($model->getAttribute($f)), $fields));
    }

    /** the Bangla names the office has already typed (school, teachers) always win over the machine */
    public static function preferOwn(Model $model): void
    {
        [$en, $bn] = match (true) {
            $model instanceof WebsiteSetting => [$model->school_name, $model->school_name_bn],
            $model instanceof Employee => [$model->name_en, $model->name_bn],
            default => [null, null],
        };
        $en = trim((string) $en);
        if ($en !== '' && filled($bn) && self::segments($en) === [$en]) {
            Translation::query()->updateOrCreate(['hash' => sha1($en)], ['source' => $en, 'bn' => trim($bn), 'manual' => true]);
        }
    }

    /** the English writings whose Bangla contains the words, so a Bangla search finds them */
    public static function sourcesLike(string $words): array
    {
        if ($words === '' || ! preg_match('/\p{Bengali}/u', $words)) {
            return [];
        }

        return Translation::query()->where('bn', 'like', '%' . addcslashes($words, '%_\\') . '%')->limit(100)->pluck('source')->all();
    }
}

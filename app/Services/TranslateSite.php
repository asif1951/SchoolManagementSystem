<?php

namespace App\Services;

/** Goes through everything the public website can show and translates what has no Bangla yet. */
final class TranslateSite
{
    public static function run(int $limit = 500): int
    {
        foreach (Translator::sources() as $model => [$where, $fields]) {
            $model::query()->where($where)->chunkById(100, function ($rows) use ($fields) {
                $segments = [];
                foreach ($rows as $row) {
                    Translator::preferOwn($row);
                    array_push($segments, ...Translator::written($row, $fields));
                }
                Translator::lookup($segments);
            });
        }

        return Translator::fill($limit);
    }
}

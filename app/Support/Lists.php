<?php

namespace App\Support;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/** One page of a list, with the filters kept in the links. */
final class Lists
{
    /** Past the end (the last row of the last page was just deleted) the last page is given instead of an empty one. */
    public static function page($query, int $perPage): LengthAwarePaginator
    {
        $page = $query->paginate($perPage);

        if ($page->isEmpty() && $page->currentPage() > 1) {
            $page = $query->paginate($perPage, ['*'], 'page', $page->lastPage());
        }

        return $page->withQueryString();
    }
}

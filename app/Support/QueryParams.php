<?php

namespace App\Support;

use Illuminate\Http\Request;

class QueryParams
{
    public static function pageLimit(Request $request, int $defaultLimit, ?int $max = null): array
    {
        $page = self::integer($request->query('page', 1));
        $limit = self::integer($request->query('limit', $defaultLimit));

        if ($page < 1) {
            $page = 1;
        }

        if ($limit < 1) {
            $limit = $defaultLimit;
        }

        if ($max !== null) {
            $limit = min($limit, $max);
        }

        return [$page, $limit];
    }

    private static function integer(mixed $value): int
    {
        if (is_int($value)) {
            return $value;
        }

        if (is_string($value) && is_numeric($value)) {
            return (int) $value;
        }

        return 0;
    }
}

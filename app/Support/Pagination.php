<?php

namespace App\Support;

class Pagination
{
    public static function make(int $page, int $limit, int $total): array
    {
        return [
            'page' => $page,
            'limit' => $limit,
            'total' => $total,
            'totalPages' => (int) ceil($total / max($limit, 1)) ?: 1,
        ];
    }
}

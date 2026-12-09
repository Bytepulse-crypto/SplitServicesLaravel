<?php

namespace App\Support;

class Ids
{
    public static function positive(mixed $id): ?int
    {
        if (is_int($id) && $id > 0) {
            return $id;
        }

        if (is_string($id) && ctype_digit($id) && (int) $id > 0) {
            return (int) $id;
        }

        return null;
    }
}

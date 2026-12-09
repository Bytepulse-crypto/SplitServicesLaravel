<?php

namespace App\Support;

class Text
{
    public static function filled(mixed $value): ?string
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        return $value;
    }
}

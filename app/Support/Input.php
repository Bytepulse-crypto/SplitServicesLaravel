<?php

namespace App\Support;

use Illuminate\Http\Request;

class Input
{
    public static function has(Request $request, string $key): bool
    {
        if ($request->isJson()) {
            $data = $request->json()->all();

            return is_array($data) && array_key_exists($key, $data);
        }

        return array_key_exists($key, $request->request->all());
    }
}

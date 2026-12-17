<?php

namespace App\Inventory;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Str;

class RemoteError
{
    public static function from(Response $response, string $service): string
    {
        $raw = null;
        $json = $response->json();

        if (is_array($json)) {
            $raw = $json['message'] ?? $json['error'] ?? null;
            if (is_array($raw)) {
                $raw = json_encode($raw);
            }
            if (! is_string($raw) && isset($json['errors'])) {
                $raw = is_string($json['errors']) ? $json['errors'] : json_encode($json['errors']);
            }
        }

        if (! is_string($raw) || trim($raw) === '') {
            $raw = $response->body();
        }

        $text = trim(preg_replace('/\s+/', ' ', strip_tags($raw)) ?? '');
        if ($text === '') {
            $text = 'No details were returned.';
        }

        return $service.' returned HTTP '.$response->status().'. '.Str::limit($text, 300);
    }
}

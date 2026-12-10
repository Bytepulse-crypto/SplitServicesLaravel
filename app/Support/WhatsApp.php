<?php

namespace App\Support;

class WhatsApp
{
    public static function url(string $digits, ?string $userAgent = null): string
    {
        $digits = preg_replace('/\D+/', '', $digits) ?? '';
        $agent = $userAgent ?? (string) request()->userAgent();
        $desktop = ! preg_match('/Android|iPhone|iPad|iPod|Mobile/i', $agent);

        if ($digits === '') {
            return $desktop ? 'https://web.whatsapp.com/' : 'https://wa.me/';
        }

        if ($desktop) {
            return 'https://web.whatsapp.com/send?phone='.$digits;
        }

        return 'https://wa.me/'.$digits;
    }
}

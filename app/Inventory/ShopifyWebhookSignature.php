<?php

namespace App\Inventory;

class ShopifyWebhookSignature
{
    public static function matches(string $body, string $header): bool
    {
        $secret = trim((string) config('inventory.shopify.webhook_secret'));
        if ($secret === '') {
            $secret = trim((string) config('inventory.shopify.client_secret'));
        }
        if ($secret === '' || $header === '') {
            return false;
        }

        $digest = base64_encode(hash_hmac('sha256', $body, $secret, true));

        return hash_equals($digest, $header);
    }
}

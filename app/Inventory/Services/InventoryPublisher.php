<?php

namespace App\Inventory\Services;

use App\Inventory\Models\InvChannelSync;
use App\Inventory\Models\InvProduct;
use App\Inventory\PushException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class InventoryPublisher
{
    public function __construct(
        private ShopifyProductClient $shopify,
        private FaireProductClient $faire,
    ) {
    }

    public function publish(InvProduct $product, ?string $only = null): void
    {
        if (blank($product->sku)) {
            $product->sku = 'INV-'.$product->id;
            $product->save();
        }

        foreach (['shopify', 'faire'] as $channel) {
            if ($only !== null && $only !== $channel) {
                continue;
            }
            $this->pushChannel($product, $channel, $only !== null);
        }
    }

    private function pushChannel(InvProduct $product, string $channel, bool $explicit): void
    {
        $sync = InvChannelSync::query()->firstOrNew([
            'inv_product_id' => $product->id,
            'channel' => $channel,
        ]);

        $client = $channel === 'shopify' ? $this->shopify : $this->faire;
        if (! $client->configured()) {
            if ($explicit) {
                $sync->status = 'skipped';
                $sync->message = $client->missingMessage();
                $sync->save();
            }

            return;
        }

        try {
            $result = $client->push($product, $sync->external_id);
            $url = $result['external_url'] ?? null;
            $sync->status = 'synced';
            $sync->external_id = $result['external_id'];
            $sync->external_url = is_string($url) && str_starts_with($url, 'https://') ? $url : null;
            $sync->message = $result['message'];
            $sync->synced_at = now();
            $sync->save();
        } catch (PushException $e) {
            $this->markFailed($sync, $channel, $product, $e->getMessage());
        } catch (\Throwable $e) {
            report($e);
            $this->markFailed($sync, $channel, $product, Str::limit($e->getMessage(), 300));
        }
    }

    private function markFailed(InvChannelSync $sync, string $channel, InvProduct $product, string $message): void
    {
        Log::warning('Inventory push failed', [
            'channel' => $channel,
            'product_id' => $product->id,
            'message' => $message,
        ]);

        $sync->status = 'failed';
        $sync->message = $message;
        $sync->save();
    }
}

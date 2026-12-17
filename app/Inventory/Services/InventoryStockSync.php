<?php

namespace App\Inventory\Services;

use App\Inventory\Models\InvProduct;
use App\Inventory\Models\InvShopifyEvent;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class InventoryStockSync
{
    public function __construct(private InventoryPublisher $publisher)
    {
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{duplicate: bool, changes: array<int, array{sku: string, quantity: int}>}
     */
    public function apply(string $webhookId, string $topic, array $payload): array
    {
        $deltas = $this->deltas($topic, $payload);
        if ($deltas === []) {
            $this->remember($webhookId, $topic);

            return ['duplicate' => false, 'changes' => []];
        }

        $changes = [];
        $touched = [];

        try {
            DB::transaction(function () use ($webhookId, $topic, $deltas, &$changes, &$touched) {
                InvShopifyEvent::query()->create([
                    'webhook_id' => $webhookId,
                    'topic' => $topic,
                ]);

                foreach ($deltas as $delta) {
                    $product = $this->findProduct($delta);
                    if (! $product) {
                        continue;
                    }

                    $locked = InvProduct::query()->whereKey($product->id)->lockForUpdate()->first();
                    if (! $locked) {
                        continue;
                    }

                    $next = max(0, (int) $locked->quantity + $delta['change']);
                    $locked->quantity = $next;
                    $locked->save();
                    $changes[] = ['sku' => (string) $locked->sku, 'quantity' => $next];
                    $touched[$locked->id] = $locked->id;
                }
            });
        } catch (QueryException $e) {
            if ($this->isDuplicate($e)) {
                return ['duplicate' => true, 'changes' => []];
            }

            throw $e;
        }

        foreach ($touched as $productId) {
            $product = InvProduct::query()->with('syncs')->find($productId);
            $faire = $product?->syncFor('faire');
            if (! $product || ! $faire || blank($faire->external_id)) {
                continue;
            }

            $this->publisher->publish($product, 'faire');
        }

        if ($changes !== []) {
            Log::info('Inventory stock updated from Shopify', [
                'topic' => $topic,
                'webhook_id' => $webhookId,
                'changes' => $changes,
            ]);
        }

        return ['duplicate' => false, 'changes' => $changes];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<int, array{sku: string, product_id: string, change: int}>
     */
    private function deltas(string $topic, array $payload): array
    {
        if ($topic === 'orders/create') {
            return $this->fromLines($payload['line_items'] ?? [], -1);
        }

        if ($topic === 'refunds/create') {
            $lines = [];
            foreach ($payload['refund_line_items'] ?? [] as $refundLine) {
                if (! is_array($refundLine)) {
                    continue;
                }
                $restock = strtolower((string) ($refundLine['restock_type'] ?? ''));
                if (! in_array($restock, ['return', 'cancel', 'legacy_restock'], true)) {
                    continue;
                }
                $line = is_array($refundLine['line_item'] ?? null) ? $refundLine['line_item'] : [];
                $line['quantity'] = $refundLine['quantity'] ?? 0;
                $lines[] = $line;
            }

            return $this->fromLines($lines, 1);
        }

        return [];
    }

    /**
     * @param  array<int, mixed>  $lines
     * @return array<int, array{sku: string, product_id: string, change: int}>
     */
    private function fromLines(array $lines, int $sign): array
    {
        $deltas = [];
        foreach ($lines as $line) {
            if (! is_array($line)) {
                continue;
            }
            $quantity = (int) ($line['quantity'] ?? 0);
            if ($quantity < 1) {
                continue;
            }
            $deltas[] = [
                'sku' => trim((string) ($line['sku'] ?? '')),
                'product_id' => trim((string) ($line['product_id'] ?? '')),
                'change' => $sign * $quantity,
            ];
        }

        return $deltas;
    }

    /**
     * @param  array{sku: string, product_id: string, change: int}  $delta
     */
    private function findProduct(array $delta): ?InvProduct
    {
        if ($delta['sku'] !== '') {
            $bySku = InvProduct::query()->where('sku', $delta['sku'])->first();
            if ($bySku) {
                return $bySku;
            }
        }

        if ($delta['product_id'] === '' || ! ctype_digit($delta['product_id'])) {
            return null;
        }

        return InvProduct::query()
            ->whereHas('syncs', function ($query) use ($delta) {
                $query->where('channel', 'shopify')
                    ->where('external_id', 'gid://shopify/Product/'.$delta['product_id']);
            })
            ->first();
    }

    private function remember(string $webhookId, string $topic): void
    {
        try {
            InvShopifyEvent::query()->create([
                'webhook_id' => $webhookId,
                'topic' => $topic,
            ]);
        } catch (QueryException $e) {
            if (! $this->isDuplicate($e)) {
                throw $e;
            }
        }
    }

    private function isDuplicate(QueryException $e): bool
    {
        $sqlState = (string) $e->getCode();

        return $sqlState === '23000' || $sqlState === '23505' || str_contains(strtolower($e->getMessage()), 'unique');
    }
}

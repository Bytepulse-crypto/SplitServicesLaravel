<?php

namespace Tests\Feature;

use App\Inventory\Models\InvProduct;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ShopifyWebhookTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'inventory.shopify.client_secret' => 'test-secret',
            'inventory.shopify.webhook_secret' => '',
            'inventory.faire.token' => 'faire_test',
            'inventory.faire.base_url' => 'https://www.faire.com/external-api/v2',
            'inventory.faire.country' => 'USA',
            'inventory.faire.currency' => 'USD',
            'inventory.faire.app_id' => '',
            'inventory.faire.app_secret' => '',
        ]);

        Http::fake([
            'https://www.faire.com/*' => Http::response([
                'id' => 'p_test',
                'lifecycle_state' => 'PUBLISHED',
            ]),
        ]);
    }

    public function test_a_shopify_sale_lowers_stock_and_updates_faire(): void
    {
        $product = $this->product(5);

        $response = $this->shopifyWebhook('orders/create', 'wh-sale', [
            'id' => 1001,
            'line_items' => [
                ['sku' => 'MUG-1', 'quantity' => 2, 'product_id' => 99],
            ],
        ]);

        $response->assertOk();
        $this->assertSame(3, $product->fresh()->quantity);

        Http::assertSent(function ($request) {
            if ($request->method() !== 'PUT') {
                return false;
            }
            $body = json_decode($request->body(), true);

            return ($body['variants'][0]['available_quantity'] ?? null) === 3;
        });
    }

    public function test_a_bad_signature_does_not_change_stock(): void
    {
        $product = $this->product(5);

        $this->call('POST', '/inventory_system/shopify/webhook', [], [], [], [
            'HTTP_X_SHOPIFY_HMAC_SHA256' => 'not-a-real-signature',
            'HTTP_X_SHOPIFY_TOPIC' => 'orders/create',
            'HTTP_X_SHOPIFY_WEBHOOK_ID' => 'wh-bad',
            'CONTENT_TYPE' => 'application/json',
        ], json_encode(['line_items' => [['sku' => 'MUG-1', 'quantity' => 2]]]))
            ->assertStatus(401);

        $this->assertSame(5, $product->fresh()->quantity);
    }

    public function test_the_same_webhook_is_applied_once(): void
    {
        $product = $this->product(5);
        $body = [
            'line_items' => [
                ['sku' => 'MUG-1', 'quantity' => 1, 'product_id' => 99],
            ],
        ];

        $this->shopifyWebhook('orders/create', 'wh-once', $body)->assertOk();
        $this->shopifyWebhook('orders/create', 'wh-once', $body)->assertOk()
            ->assertJsonPath('duplicate', true);

        $this->assertSame(4, $product->fresh()->quantity);
    }

    public function test_a_restocked_refund_puts_quantity_back(): void
    {
        $product = $this->product(4);

        $this->shopifyWebhook('refunds/create', 'wh-refund', [
            'refund_line_items' => [
                [
                    'quantity' => 1,
                    'restock_type' => 'return',
                    'line_item' => ['sku' => 'MUG-1', 'product_id' => 99, 'quantity' => 2],
                ],
            ],
        ])->assertOk();

        $this->assertSame(5, $product->fresh()->quantity);
    }

    public function test_a_refund_that_does_not_restock_leaves_quantity_unchanged(): void
    {
        $product = $this->product(4);

        $this->shopifyWebhook('refunds/create', 'wh-norestock', [
            'refund_line_items' => [
                [
                    'quantity' => 1,
                    'restock_type' => 'no_restock',
                    'line_item' => ['sku' => 'MUG-1', 'product_id' => 99],
                ],
            ],
        ])->assertOk();

        $this->assertSame(4, $product->fresh()->quantity);
    }

    private function product(int $quantity): InvProduct
    {
        $product = InvProduct::query()->create([
            'title' => 'Blue Mug',
            'sku' => 'MUG-1',
            'retail_price' => 19.99,
            'wholesale_price' => 12.50,
            'currency' => 'USD',
            'quantity' => $quantity,
            'faire_taxonomy_type_id' => 'tt_candle',
        ]);
        $product->syncs()->create([
            'channel' => 'faire',
            'status' => 'synced',
            'external_id' => 'p_test',
        ]);

        return $product;
    }

    private function shopifyWebhook(string $topic, string $id, array $payload)
    {
        $body = json_encode($payload);
        $hmac = base64_encode(hash_hmac('sha256', $body, 'test-secret', true));

        return $this->call('POST', '/inventory_system/shopify/webhook', [], [], [], [
            'HTTP_X_SHOPIFY_HMAC_SHA256' => $hmac,
            'HTTP_X_SHOPIFY_TOPIC' => $topic,
            'HTTP_X_SHOPIFY_WEBHOOK_ID' => $id,
            'CONTENT_TYPE' => 'application/json',
        ], $body);
    }
}

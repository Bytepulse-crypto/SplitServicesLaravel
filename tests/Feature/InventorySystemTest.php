<?php

namespace Tests\Feature;

use App\Inventory\Models\InvProduct;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class InventorySystemTest extends TestCase
{
    use RefreshDatabase;

    private bool $faireOk = true;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'inventory.shopify.store' => '',
            'inventory.shopify.token' => '',
            'inventory.shopify.client_id' => '',
            'inventory.shopify.client_secret' => '',
            'inventory.shopify.webhook_secret' => '',
            'inventory.shopify.location_id' => '',
            'inventory.faire.token' => '',
            'inventory.faire.app_id' => '',
            'inventory.faire.app_secret' => '',
            'inventory.faire.taxonomy_type_id' => '',
            'inventory.faire.country' => 'USA',
            'inventory.faire.currency' => 'USD',
        ]);
    }

    public function test_inventory_screen_is_public_and_detached_from_the_main_site(): void
    {
        $inventory = $this->get('/inventory_system');
        $inventory->assertOk();
        $inventory->assertSee('Add a product once');
        $inventory->assertDontSee('What you need before products show on the stores');
        $inventory->assertDontSee('Wholesale price');
        $inventory->assertDontSee('Faire category');
        $inventory->assertSee('Doc');
        $inventory->assertSee('/inventory_system/docs');
        $inventory->assertDontSee('Book Service');
        $inventory->assertDontSee('Split Services');

        $this->get('/inventory_system/docs')
            ->assertOk()
            ->assertSee('Roadmap')
            ->assertSee('Shopify Admin GraphQL')
            ->assertSee('Faire External API')
            ->assertDontSee('Book Service')
            ->assertDontSee('Split Services');

        $this->get('/')->assertOk()->assertDontSee('inventory_system');
        $this->get('/admin/login')->assertOk()->assertDontSee('inventory_system');

        $this->assertTrue(Schema::hasTable('inv_products'));
        $this->assertTrue(Schema::hasTable('inv_channel_syncs'));
        $this->assertFalse(Schema::hasColumn('service_requests', 'retail_price'));
    }

    public function test_product_is_saved_and_pushed_to_shopify_and_faire(): void
    {
        $this->connectStores();
        $this->faireOk = true;
        $this->fakeStores();

        $this->post('/inventory_system/products', $this->productPayload())
            ->assertRedirect('/inventory_system');

        $this->assertDatabaseHas('inv_products', [
            'title' => 'Blue Mug',
            'sku' => 'MUG-1',
            'currency' => 'USD',
        ]);
        $this->assertDatabaseHas('inv_channel_syncs', [
            'channel' => 'shopify',
            'status' => 'synced',
            'external_id' => 'gid://shopify/Product/99',
        ]);
        $this->assertDatabaseHas('inv_channel_syncs', [
            'channel' => 'faire',
            'status' => 'synced',
            'external_id' => 'p_test',
        ]);

        Http::assertSent(function ($request) {
            if (! str_contains($request->url(), 'graphql.json') || ! str_contains($request->body(), 'productSet')) {
                return false;
            }

            $body = json_decode($request->body(), true);
            $input = $body['variables']['input'] ?? [];

            return ($input['title'] ?? null) === 'Blue Mug'
                && ($input['variants'][0]['price'] ?? null) === '19.99'
                && ($input['variants'][0]['sku'] ?? null) === 'MUG-1'
                && ($input['variants'][0]['inventoryQuantities'][0]['quantity'] ?? null) === 4
                && $request->hasHeader('X-Shopify-Access-Token', 'shpat_test');
        });

        Http::assertSent(function ($request) {
            if ($request->method() !== 'POST' || ! str_ends_with($request->url(), '/products')) {
                return false;
            }

            $body = json_decode($request->body(), true);
            $price = $body['variants'][0]['prices'][0] ?? [];

            return ($body['name'] ?? null) === 'Blue Mug'
                && ($body['lifecycle_state'] ?? null) === 'PUBLISHED'
                && ($body['taxonomy_type']['id'] ?? null) === 'tt_candle'
                && ($price['wholesale_price']['amount_minor'] ?? null) === 1250
                && ($price['retail_price']['amount_minor'] ?? null) === 1999
                && $request->hasHeader('X-FAIRE-ACCESS-TOKEN', 'faire_test');
        });

        $this->get('/inventory_system')
            ->assertOk()
            ->assertSee('Blue Mug')
            ->assertSee('Created on Shopify')
            ->assertSee('Published on Faire')
            ->assertSee('Wholesale price')
            ->assertSee('Faire category');
    }

    public function test_missing_keys_still_save_the_product_without_calling_the_stores(): void
    {
        Http::fake();
        Http::preventStrayRequests();

        $this->post('/inventory_system/products', $this->productPayload())
            ->assertRedirect('/inventory_system');

        Http::assertNothingSent();
        $this->assertDatabaseCount('inv_channel_syncs', 0);
        $this->assertDatabaseCount('service_requests', 0);
    }

    public function test_a_connected_store_subscribes_to_shopify_sales_and_refunds(): void
    {
        config([
            'app.url' => 'https://splitservice.pk',
            'inventory.shopify.store' => 'demo.myshopify.com',
            'inventory.shopify.token' => 'shpat_test',
            'inventory.shopify.version' => '2026-10',
            'inventory.shopify.client_secret' => 'test-secret',
        ]);
        URL::forceRootUrl('https://splitservice.pk');
        URL::forceScheme('https');

        Http::fake(function ($request) {
            $body = $request->body();
            if (str_contains($body, 'shop {')) {
                return Http::response(['data' => ['shop' => ['name' => 'Demo Shop']]]);
            }
            if (str_contains($body, 'webhookSubscriptions(first')) {
                return Http::response(['data' => ['webhookSubscriptions' => ['nodes' => []]]]);
            }
            if (str_contains($body, 'webhookSubscriptionCreate')) {
                return Http::response([
                    'data' => [
                        'webhookSubscriptionCreate' => [
                            'userErrors' => [],
                            'webhookSubscription' => ['id' => 'gid://shopify/WebhookSubscription/1'],
                        ],
                    ],
                ]);
            }

            return Http::response(['message' => 'unexpected'], 500);
        });

        $this->get('/inventory_system')
            ->assertOk()
            ->assertSee('A sale or refund on Shopify updates the quantity on this page.');

        $topics = [];
        Http::assertSent(function ($request) use (&$topics) {
            $body = $request->body();
            if (! str_contains($body, 'webhookSubscriptionCreate')) {
                return false;
            }
            $json = json_decode($body, true);
            $topics[] = $json['variables']['topic'] ?? null;

            return ($json['variables']['webhookSubscription']['uri'] ?? null) === 'https://splitservice.pk/inventory_system/shopify/webhook';
        });
        sort($topics);
        $this->assertSame(['ORDERS_CREATE', 'REFUNDS_CREATE'], $topics);
    }

    public function test_faire_failure_does_not_undo_the_shopify_listing(): void
    {
        $this->connectStores();
        $this->faireOk = false;
        $this->fakeStores();

        $this->post('/inventory_system/products', $this->productPayload())
            ->assertRedirect('/inventory_system');

        $this->assertDatabaseHas('inv_channel_syncs', ['channel' => 'shopify', 'status' => 'synced']);
        $this->assertDatabaseHas('inv_channel_syncs', ['channel' => 'faire', 'status' => 'failed']);
    }

    public function test_send_again_retries_only_the_failed_channel(): void
    {
        $this->connectStores();
        $this->faireOk = false;
        $this->fakeStores();
        $this->post('/inventory_system/products', $this->productPayload());

        $this->faireOk = true;
        $product = InvProduct::query()->firstOrFail();

        $this->post('/inventory_system/products/'.$product->id.'/retry/faire')
            ->assertRedirect('/inventory_system');

        $this->assertDatabaseHas('inv_channel_syncs', [
            'inv_product_id' => $product->id,
            'channel' => 'faire',
            'status' => 'synced',
        ]);
    }

    public function test_invalid_product_is_not_saved(): void
    {
        $this->post('/inventory_system/products', [
            'title' => '',
            'retail_price' => 10,
            'wholesale_price' => 12,
            'quantity' => 1,
        ])->assertSessionHasErrors(['title', 'wholesale_price']);

        $this->assertDatabaseCount('inv_products', 0);
    }

    private function connectStores(): void
    {
        config([
            'inventory.shopify.store' => 'demo.myshopify.com',
            'inventory.shopify.token' => 'shpat_test',
            'inventory.shopify.version' => '2026-10',
            'inventory.faire.token' => 'faire_test',
            'inventory.faire.base_url' => 'https://www.faire.com/external-api/v2',
            'inventory.faire.taxonomy_type_id' => 'tt_candle',
            'inventory.faire.country' => 'USA',
            'inventory.faire.currency' => 'USD',
        ]);
    }

    private function fakeStores(): void
    {
        Http::fake(function ($request) {
            if (str_contains($request->url(), '/products/types')) {
                return Http::response([
                    'taxonomy_types' => [
                        ['id' => 'tt_candle', 'name' => 'Candles'],
                    ],
                ]);
            }

            if (str_contains($request->url(), '/brands/profile')) {
                return Http::response(['name' => 'Acme']);
            }

            if (str_contains($request->url(), 'faire.com') && $request->method() === 'POST') {
                if (! $this->faireOk) {
                    return Http::response(['message' => 'Category is not allowed'], 400);
                }

                return Http::response([
                    'id' => 'p_test',
                    'lifecycle_state' => 'PUBLISHED',
                    'name' => 'Blue Mug',
                ]);
            }

            $body = $request->body();
            if (str_contains($body, 'locations(first')) {
                return Http::response([
                    'data' => ['locations' => ['nodes' => [['id' => 'gid://shopify/Location/1']]]],
                ]);
            }
            if (str_contains($body, 'products(first')) {
                return Http::response(['data' => ['products' => ['nodes' => []]]]);
            }
            if (str_contains($body, 'publications(first')) {
                return Http::response([
                    'data' => ['publications' => ['nodes' => [['id' => 'gid://shopify/Publication/1']]]],
                ]);
            }
            if (str_contains($body, 'publishablePublish')) {
                return Http::response(['data' => ['publishablePublish' => ['userErrors' => []]]]);
            }
            if (str_contains($body, 'shop {')) {
                return Http::response(['data' => ['shop' => ['name' => 'Demo Shop']]]);
            }
            if (str_contains($body, 'productSet')) {
                return Http::response([
                    'data' => [
                        'productSet' => [
                            'product' => [
                                'id' => 'gid://shopify/Product/99',
                                'handle' => 'blue-mug',
                                'onlineStoreUrl' => 'https://demo.myshopify.com/products/blue-mug',
                            ],
                            'userErrors' => [],
                        ],
                    ],
                ]);
            }

            return Http::response(['message' => 'unexpected '.$request->method().' '.$request->url()], 500);
        });
    }

    private function productPayload(): array
    {
        return [
            'title' => 'Blue Mug',
            'description' => 'A sturdy mug',
            'sku' => 'MUG-1',
            'retail_price' => '19.99',
            'wholesale_price' => '12.50',
            'quantity' => 4,
            'vendor' => 'Acme',
            'product_type' => 'Mug',
            'image_url' => 'https://example.com/mug.jpg',
            'faire_taxonomy_type_id' => 'tt_candle',
        ];
    }
}

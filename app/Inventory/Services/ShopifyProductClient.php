<?php

namespace App\Inventory\Services;

use App\Inventory\Models\InvProduct;
use App\Inventory\PushException;
use App\Inventory\RemoteError;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class ShopifyProductClient
{
    public function configured(): bool
    {
        return $this->hasCredentials() && preg_match('/^[a-z0-9][a-z0-9-]*\.myshopify\.com$/', $this->store()) === 1;
    }

    public function missingMessage(): string
    {
        if (! $this->hasCredentials() || trim((string) config('inventory.shopify.store')) === '') {
            return 'Add SHOPIFY_STORE, SHOPIFY_CLIENT_ID, and SHOPIFY_CLIENT_SECRET to the .env file, then reload this page.';
        }

        return 'SHOPIFY_STORE must be the address that ends in .myshopify.com, such as tessttstoree.myshopify.com.';
    }

    public function status(): array
    {
        if (! $this->configured()) {
            return [
                'state' => 'missing',
                'label' => 'Not connected',
                'detail' => $this->missingMessage(),
            ];
        }

        $key = 'inv.shopify.ping.'.sha1($this->store().'|'.$this->credentialFingerprint());
        $cached = Cache::get($key);
        if (is_array($cached)) {
            return $cached;
        }

        try {
            $data = $this->graphql('query { shop { name } }', [], 8);
            $status = [
                'state' => 'ok',
                'label' => 'Connected',
                'detail' => $data['shop']['name'] ?? 'Shopify store',
            ];
            Cache::put($key, $status, 120);

            return $status;
        } catch (PushException $e) {
            return [
                'state' => 'error',
                'label' => 'Not working',
                'detail' => $e->getMessage(),
            ];
        }
    }

    public function ensureSaleWebhooks(string $callbackUrl): string
    {
        $callbackUrl = trim($callbackUrl);
        if (! str_starts_with($callbackUrl, 'https://')) {
            return 'Sale updates need this site on https.';
        }

        $key = 'inv.shopify.hooks.'.sha1($this->store().'|'.$callbackUrl.'|'.$this->credentialFingerprint());
        $cached = Cache::get($key);
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        try {
            $data = $this->graphql(<<<'GQL'
query {
  webhookSubscriptions(first: 25) {
    nodes { topic uri }
  }
}
GQL, [], 12);

            $have = [];
            foreach ($data['webhookSubscriptions']['nodes'] ?? [] as $node) {
                if (is_array($node) && ($node['uri'] ?? '') === $callbackUrl) {
                    $have[] = (string) ($node['topic'] ?? '');
                }
            }

            foreach (['ORDERS_CREATE', 'REFUNDS_CREATE'] as $topic) {
                if (in_array($topic, $have, true)) {
                    continue;
                }
                $created = $this->graphql(<<<'GQL'
mutation ($topic: WebhookSubscriptionTopic!, $webhookSubscription: WebhookSubscriptionInput!) {
  webhookSubscriptionCreate(topic: $topic, webhookSubscription: $webhookSubscription) {
    userErrors { message }
    webhookSubscription { id }
  }
}
GQL, [
                    'topic' => $topic,
                    'webhookSubscription' => [
                        'uri' => $callbackUrl,
                        'format' => 'JSON',
                    ],
                ], 12);
                $errors = $created['webhookSubscriptionCreate']['userErrors'] ?? [];
                if ($errors !== []) {
                    $text = collect($errors)->map(fn ($error) => $error['message'] ?? '')->filter()->implode(' ');
                    throw new PushException($text !== '' ? $text : 'Shopify did not accept '.$topic.'.');
                }
            }

            $message = 'A sale or refund on Shopify updates the quantity on this page.';
            Cache::put($key, $message, 3600);

            return $message;
        } catch (PushException $e) {
            return 'Shopify did not turn on sale updates. '.$e->getMessage();
        }
    }

    public function push(InvProduct $product, ?string $existingExternalId): array
    {
        $shopifyId = $existingExternalId ?: $this->findIdBySku((string) $product->sku);
        $locationId = $this->locationId();
        $created = $this->setProduct($product, $shopifyId, $locationId);

        $message = 'Created on Shopify.';
        if ($locationId === null) {
            $message .= ' Quantity was not sent because no Shopify location was found. Set SHOPIFY_LOCATION_ID if you need stock on the listing.';
        }
        $message .= ' '.$this->publishNote($created['external_id']);
        $created['message'] = trim($message);

        return $created;
    }

    private function setProduct(InvProduct $product, ?string $shopifyId, ?string $locationId): array
    {
        $input = $this->productInput($product, $locationId);
        if ($shopifyId) {
            $query = <<<'GQL'
mutation inventoryProductSet($input: ProductSetInput!, $identifier: ProductSetIdentifiers!, $synchronous: Boolean!) {
  productSet(synchronous: $synchronous, identifier: $identifier, input: $input) {
    product { id handle onlineStoreUrl }
    userErrors { field message }
  }
}
GQL;
            $variables = [
                'input' => $input,
                'identifier' => ['id' => $shopifyId],
                'synchronous' => true,
            ];
        } else {
            $query = <<<'GQL'
mutation inventoryProductSet($input: ProductSetInput!, $synchronous: Boolean!) {
  productSet(synchronous: $synchronous, input: $input) {
    product { id handle onlineStoreUrl }
    userErrors { field message }
  }
}
GQL;
            $variables = [
                'input' => $input,
                'synchronous' => true,
            ];
        }

        $data = $this->graphql($query, $variables);
        $errors = $data['productSet']['userErrors'] ?? [];
        if ($errors !== []) {
            $text = collect($errors)->map(fn ($error) => $error['message'] ?? 'Unknown error')->implode(' ');
            throw new PushException('Shopify: '.$text);
        }

        $created = $data['productSet']['product'] ?? null;
        if (! is_array($created) || empty($created['id'])) {
            throw new PushException('Shopify did not return the new product.');
        }

        $online = $created['onlineStoreUrl'] ?? null;
        $url = is_string($online) && str_starts_with($online, 'https://')
            ? $online
            : $this->adminUrl((string) $created['id']);

        return [
            'external_id' => (string) $created['id'],
            'external_url' => $url,
            'message' => 'Created on Shopify.',
        ];
    }

    private function productInput(InvProduct $product, ?string $locationId): array
    {
        $sku = (string) $product->sku;
        $variant = [
            'optionValues' => [
                ['optionName' => 'Title', 'name' => 'Default Title'],
            ],
            'price' => number_format((float) $product->retail_price, 2, '.', ''),
            'inventoryPolicy' => 'DENY',
            'inventoryItem' => [
                'tracked' => true,
            ],
        ];

        if ($sku !== '') {
            $variant['sku'] = $sku;
            $variant['inventoryItem']['sku'] = $sku;
        }

        if ($locationId) {
            $variant['inventoryQuantities'] = [[
                'locationId' => $locationId,
                'name' => 'available',
                'quantity' => (int) $product->quantity,
            ]];
        }

        $input = [
            'title' => $product->title,
            'status' => 'ACTIVE',
            'tags' => ['inventory-system'],
            'productOptions' => [[
                'name' => 'Title',
                'values' => [
                    ['name' => 'Default Title'],
                ],
            ]],
            'variants' => [$variant],
        ];

        $description = trim((string) $product->description);
        if ($description !== '') {
            $input['descriptionHtml'] = '<p>'.nl2br(e($description), false).'</p>';
        }
        if (filled($product->vendor)) {
            $input['vendor'] = $product->vendor;
        }
        if (filled($product->product_type)) {
            $input['productType'] = $product->product_type;
        }

        $image = trim((string) $product->image_url);
        if (str_starts_with(strtolower($image), 'https://')) {
            $path = parse_url($image, PHP_URL_PATH);
            $filename = is_string($path) ? basename($path) : '';
            if ($filename === '' || $filename === '.' || $filename === '/') {
                $filename = 'product.jpg';
            }
            $input['files'] = [[
                'originalSource' => $image,
                'alt' => $product->title,
                'filename' => $filename,
                'contentType' => 'IMAGE',
            ]];
        }

        return $input;
    }

    private function publishNote(string $productId): string
    {
        try {
            $data = $this->graphql(<<<'GQL'
query {
  publications(first: 20) {
    nodes { id }
  }
}
GQL);
            $ids = [];
            foreach ($data['publications']['nodes'] ?? [] as $node) {
                if (! empty($node['id'])) {
                    $ids[] = ['publicationId' => $node['id']];
                }
            }
            if ($ids === []) {
                return 'It is in Shopify admin. Publish it to the Online Store channel if you do not see it on the shop.';
            }

            $result = $this->graphql(<<<'GQL'
mutation ($id: ID!, $input: [PublicationInput!]!) {
  publishablePublish(id: $id, input: $input) {
    userErrors { message }
  }
}
GQL, ['id' => $productId, 'input' => $ids]);

            $errors = $result['publishablePublish']['userErrors'] ?? [];
            if ($errors !== []) {
                $text = collect($errors)->pluck('message')->implode(' ');

                return 'It is in Shopify admin, but publishing reported: '.$text;
            }

            return 'Published to your Shopify sales channels.';
        } catch (PushException $e) {
            return 'It is in Shopify admin. Publishing to the sales channel did not finish: '.$e->getMessage();
        }
    }

    private function findIdBySku(string $sku): ?string
    {
        $sku = str_replace(['"', '\\'], '', $sku);
        if ($sku === '') {
            return null;
        }

        try {
            $data = $this->graphql(<<<'GQL'
query ($query: String!) {
  products(first: 1, query: $query) {
    nodes { id }
  }
}
GQL, ['query' => 'sku:"'.$sku.'"']);
        } catch (PushException) {
            return null;
        }

        $id = $data['products']['nodes'][0]['id'] ?? null;

        return is_string($id) && $id !== '' ? $id : null;
    }

    private function locationId(): ?string
    {
        $configured = $this->normalizeLocation((string) config('inventory.shopify.location_id'));
        if ($configured) {
            return $configured;
        }

        $key = 'inv.shopify.location.'.sha1($this->store().'|'.$this->credentialFingerprint());
        $cached = Cache::get($key);
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        try {
            $data = $this->graphql(<<<'GQL'
query {
  locations(first: 1) {
    nodes { id }
  }
}
GQL);
        } catch (PushException) {
            return null;
        }

        $id = $data['locations']['nodes'][0]['id'] ?? null;
        if (! is_string($id) || $id === '') {
            return null;
        }

        Cache::put($key, $id, 600);

        return $id;
    }

    private function normalizeLocation(string $id): ?string
    {
        $id = trim($id);
        if ($id === '') {
            return null;
        }
        if (str_starts_with($id, 'gid://')) {
            return $id;
        }
        if (ctype_digit($id)) {
            return 'gid://shopify/Location/'.$id;
        }

        return $id;
    }

    private function adminUrl(string $gid): string
    {
        $numeric = basename(str_replace('\\', '/', $gid));

        return 'https://'.$this->store().'/admin/products/'.$numeric;
    }

    private function graphql(string $query, array $variables = [], int $timeout = 25): array
    {
        try {
            $response = Http::withHeaders([
                'X-Shopify-Access-Token' => $this->accessToken(),
            ])->acceptJson()->asJson()->timeout($timeout)->post($this->endpoint(), [
                'query' => $query,
                'variables' => $variables === [] ? new \stdClass() : $variables,
            ]);
        } catch (ConnectionException $e) {
            throw new PushException('Could not reach Shopify. Check SHOPIFY_STORE and the internet connection.');
        }

        if (! $response->successful()) {
            throw new PushException(RemoteError::from($response, 'Shopify'));
        }

        $json = $response->json();
        if (! is_array($json)) {
            throw new PushException('Shopify returned a response that was not JSON.');
        }
        if (! empty($json['errors'])) {
            $text = collect($json['errors'])->map(fn ($error) => $error['message'] ?? 'Unknown error')->implode(' ');
            throw new PushException('Shopify: '.$text);
        }

        return $json['data'] ?? [];
    }

    private function endpoint(): string
    {
        $version = trim((string) config('inventory.shopify.version')) ?: '2026-10';

        return 'https://'.$this->store().'/admin/api/'.$version.'/graphql.json';
    }

    private function store(): string
    {
        $store = trim((string) config('inventory.shopify.store'));
        $store = preg_replace('#^https?://#i', '', $store) ?? $store;
        $store = trim($store, "/ \t");
        $store = strtolower(explode('/', $store)[0]);
        if ($store !== '' && ! str_ends_with($store, '.myshopify.com') && ! str_contains($store, '.')) {
            $store .= '.myshopify.com';
        }

        return $store;
    }

    private function hasCredentials(): bool
    {
        if (trim((string) config('inventory.shopify.token')) !== '') {
            return true;
        }

        return trim((string) config('inventory.shopify.client_id')) !== ''
            && trim((string) config('inventory.shopify.client_secret')) !== '';
    }

    private function credentialFingerprint(): string
    {
        $static = trim((string) config('inventory.shopify.token'));
        if ($static !== '') {
            return 'token:'.sha1($static);
        }

        return 'app:'.sha1(trim((string) config('inventory.shopify.client_id')));
    }

    private function accessToken(): string
    {
        $static = trim((string) config('inventory.shopify.token'));
        if ($static !== '') {
            return $static;
        }

        $clientId = trim((string) config('inventory.shopify.client_id'));
        $clientSecret = trim((string) config('inventory.shopify.client_secret'));
        $key = 'inv.shopify.oauth.'.sha1($this->store().'|'.$clientId);
        $cached = Cache::get($key);
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        try {
            $response = Http::asForm()->acceptJson()->timeout(15)->post(
                'https://'.$this->store().'/admin/oauth/access_token',
                [
                    'grant_type' => 'client_credentials',
                    'client_id' => $clientId,
                    'client_secret' => $clientSecret,
                ]
            );
        } catch (ConnectionException) {
            throw new PushException('Could not reach Shopify to sign in. Check SHOPIFY_STORE.');
        }

        if ($response->status() === 404) {
            throw new PushException('Shopify could not find the store "'.$this->store().'". In Shopify admin, open Settings, then Domains, and copy the address that ends in .myshopify.com into SHOPIFY_STORE.');
        }

        if (! $response->successful()) {
            throw new PushException(RemoteError::from($response, 'Shopify'));
        }

        $token = (string) ($response->json('access_token') ?? '');
        if ($token === '') {
            throw new PushException('Shopify did not return an access token. Check SHOPIFY_CLIENT_ID and SHOPIFY_CLIENT_SECRET.');
        }

        $expires = (int) ($response->json('expires_in') ?? 3600);
        Cache::put($key, $token, max(60, $expires - 120));

        return $token;
    }
}

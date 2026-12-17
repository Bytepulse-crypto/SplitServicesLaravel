<?php

namespace App\Inventory\Services;

use App\Inventory\Models\InvProduct;
use App\Inventory\PushException;
use App\Inventory\RemoteError;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class FaireProductClient
{
    public function configured(): bool
    {
        return $this->token() !== '';
    }

    public function missingMessage(): string
    {
        return 'Add FAIRE_ACCESS_TOKEN to the .env file, then reload this page.';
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

        $key = 'inv.faire.ping.'.sha1($this->token());
        $cached = Cache::get($key);
        if (is_array($cached)) {
            return $cached;
        }

        try {
            $json = $this->send('GET', '/brands/profile', null, 8);
            $name = $json['name'] ?? $json['brand_name'] ?? ($json['brand']['name'] ?? null);
            $status = [
                'state' => 'ok',
                'label' => 'Connected',
                'detail' => is_string($name) && $name !== '' ? $name : 'Faire brand',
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

    public function taxonomyTypes(): array
    {
        if (! $this->configured()) {
            return [];
        }

        $key = 'inv.faire.types.'.sha1($this->token());
        $cached = Cache::get($key);
        if (is_array($cached) && $cached !== []) {
            return $cached;
        }

        try {
            $json = $this->send('GET', '/products/types', null, 12);
        } catch (PushException) {
            return [];
        }

        $rows = $json['taxonomy_types'] ?? $json['types'] ?? (array_is_list($json) ? $json : []);
        $types = [];
        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }
            $id = (string) ($row['id'] ?? '');
            if ($id === '') {
                continue;
            }
            $types[] = [
                'id' => $id,
                'name' => (string) ($row['name'] ?? $id),
            ];
        }

        usort($types, fn ($a, $b) => strcasecmp($a['name'], $b['name']));
        if ($types !== []) {
            Cache::put($key, $types, 3600);
        }

        return $types;
    }

    public function push(InvProduct $product, ?string $existingExternalId): array
    {
        $payload = $this->payload($product);

        if ($existingExternalId) {
            try {
                $json = $this->send('PUT', '/products/'.rawurlencode($existingExternalId), $payload);

                return $this->resultFrom($json, $this->describe($json));
            } catch (PushException $e) {
                if (! str_contains($e->getMessage(), 'HTTP 404')) {
                    throw $e;
                }
            }
        }

        $payload['lifecycle_state'] = 'PUBLISHED';

        try {
            $json = $this->send('POST', '/products', $payload);
        } catch (PushException $e) {
            if ($this->isTerminal($e)) {
                throw $e;
            }

            $payload['lifecycle_state'] = 'DRAFT';
            try {
                $json = $this->send('POST', '/products', $payload);
            } catch (PushException $draftError) {
                throw new PushException($draftError->getMessage());
            }

            return $this->resultFrom(
                $json,
                $this->describe($json).' Faire refused to publish it: '.$e->getMessage()
            );
        }

        return $this->resultFrom($json, $this->describe($json));
    }

    private function payload(InvProduct $product): array
    {
        $taxonomyId = $this->taxonomyId($product);
        $currency = strtoupper((string) ($product->currency ?: config('inventory.faire.currency', 'USD')));
        if (! preg_match('/^[A-Z]{3}$/', $currency)) {
            $currency = 'USD';
        }

        $country = strtoupper(trim((string) config('inventory.faire.country', 'USA')));
        if ($country === '') {
            $country = 'USA';
        }

        $description = trim((string) ($product->description ?: $product->title));
        $retail = $this->minor($product->retail_price);
        $wholesale = $this->minor($product->wholesale_price ?? $product->retail_price);

        $payload = [
            'idempotence_token' => 'inv-'.$product->id,
            'name' => $product->title,
            'description' => $description,
            'short_description' => Str::limit($description, 250, ''),
            'unit_multiplier' => 1,
            'minimum_order_quantity' => 1,
            'preorderable' => false,
            'taxonomy_type' => ['id' => $taxonomyId],
            'variant_option_sets' => [
                ['name' => 'Title'],
            ],
            'variants' => [[
                'idempotence_token' => 'inv-'.$product->id.'-v',
                'sku' => (string) $product->sku,
                'available_quantity' => (int) $product->quantity,
                'options' => [
                    ['name' => 'Title', 'value' => 'Default'],
                ],
                'prices' => [[
                    'geo_constraint' => [
                        'country' => $country,
                    ],
                    'wholesale_price' => [
                        'amount_minor' => $wholesale,
                        'currency' => $currency,
                    ],
                    'retail_price' => [
                        'amount_minor' => $retail,
                        'currency' => $currency,
                    ],
                ]],
            ]],
        ];

        $image = trim((string) $product->image_url);
        if (str_starts_with(strtolower($image), 'https://')) {
            $payload['images'] = [[
                'url' => $image,
                'original_url' => $image,
            ]];
        }

        return $payload;
    }

    private function taxonomyId(InvProduct $product): string
    {
        $id = trim((string) ($product->faire_taxonomy_type_id ?: config('inventory.faire.taxonomy_type_id')));
        if ($id === '') {
            throw new PushException('Pick a Faire category, or set FAIRE_TAXONOMY_TYPE_ID in the .env file.');
        }

        if (! str_starts_with($id, 'tt_')) {
            foreach ($this->taxonomyTypes() as $type) {
                if (strcasecmp($type['name'], $id) === 0) {
                    return $type['id'];
                }
            }

            throw new PushException('Faire category must be an id that starts with tt_. Pick one from the list.');
        }

        return $id;
    }

    private function minor(mixed $amount): int
    {
        return (int) round(((float) $amount) * 100);
    }

    private function describe(array $json): string
    {
        $state = strtoupper((string) ($json['lifecycle_state'] ?? ''));
        $id = (string) ($json['id'] ?? '');
        $suffix = $id !== '' ? ' ('.$id.')' : '';
        $warnings = $this->warningText($json);

        if ($state === 'PUBLISHED') {
            $message = 'Published on Faire'.$suffix.'.';
        } elseif ($state === 'DRAFT') {
            $message = 'Saved as a draft on Faire'.$suffix.'. It is in your Faire portal, but buyers will not see it until Faire’s publish checks pass.';
        } else {
            $message = 'Saved on Faire'.$suffix.'.';
        }

        if ($warnings !== '') {
            $message .= ' '.$warnings;
        }

        return $message;
    }

    private function warningText(array $json): string
    {
        $warnings = $json['publication_warnings'] ?? [];
        if (! is_array($warnings)) {
            return '';
        }

        $parts = [];
        foreach ($warnings as $warning) {
            if (is_string($warning)) {
                $parts[] = $warning;
            } elseif (is_array($warning)) {
                $parts[] = (string) ($warning['message'] ?? $warning['reason'] ?? '');
            }
        }

        return Str::limit(trim(implode(' ', array_filter($parts))), 400);
    }

    private function resultFrom(array $json, string $message): array
    {
        $id = (string) ($json['id'] ?? ($json['product']['id'] ?? ''));
        if ($id === '') {
            throw new PushException('Faire did not return a product id. '.$message);
        }

        $url = $json['url'] ?? null;

        return [
            'external_id' => $id,
            'external_url' => is_string($url) && str_starts_with($url, 'https://') ? $url : null,
            'message' => $message,
        ];
    }

    private function isTerminal(PushException $e): bool
    {
        foreach (['HTTP 401', 'HTTP 403', 'HTTP 404', 'Could not reach'] as $needle) {
            if (str_contains($e->getMessage(), $needle)) {
                return true;
            }
        }

        return false;
    }

    private function send(string $method, string $path, ?array $body = null, int $timeout = 25): array
    {
        try {
            $request = Http::withHeaders($this->headers())
                ->acceptJson()
                ->asJson()
                ->timeout($timeout);

            $url = $this->baseUrl().$path;
            $response = match ($method) {
                'GET' => $request->get($url),
                'PUT' => $request->put($url, $body ?? []),
                default => $request->post($url, $body ?? []),
            };
        } catch (ConnectionException) {
            throw new PushException('Could not reach Faire. Check the internet connection.');
        }

        if (! $response->successful()) {
            throw new PushException(RemoteError::from($response, 'Faire'));
        }

        $json = $response->json();

        return is_array($json) ? $json : [];
    }

    private function headers(): array
    {
        $appId = trim((string) config('inventory.faire.app_id'));
        $appSecret = trim((string) config('inventory.faire.app_secret'));
        if ($appId !== '' && $appSecret !== '') {
            return [
                'X-FAIRE-OAUTH-ACCESS-TOKEN' => $this->token(),
                'X-FAIRE-APP-CREDENTIALS' => base64_encode($appId.':'.$appSecret),
            ];
        }

        return [
            'X-FAIRE-ACCESS-TOKEN' => $this->token(),
        ];
    }

    private function baseUrl(): string
    {
        $base = rtrim((string) config('inventory.faire.base_url'), '/');
        if ($base === '') {
            $base = 'https://www.faire.com/external-api/v2';
        }

        return $base;
    }

    private function token(): string
    {
        return trim((string) config('inventory.faire.token'));
    }
}

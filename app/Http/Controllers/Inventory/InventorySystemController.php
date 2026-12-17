<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Inventory\Models\InvProduct;
use App\Inventory\Services\FaireProductClient;
use App\Inventory\Services\InventoryPublisher;
use App\Inventory\Services\ShopifyProductClient;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class InventorySystemController extends Controller
{
    public function index(ShopifyProductClient $shopify, FaireProductClient $faire): View
    {
        $connections = [
            'shopify' => $shopify->status(),
            'faire' => $faire->status(),
        ];
        if ($connections['shopify']['state'] === 'ok') {
            $connections['shopify']['detail'] = trim($connections['shopify']['detail']).'. '.$shopify->ensureSaleWebhooks(url('/inventory_system/shopify/webhook'));
        }

        $connectedNames = array_values(array_filter([
            $connections['shopify']['state'] === 'ok' ? 'Shopify' : null,
            $connections['faire']['state'] === 'ok' ? 'Faire' : null,
        ]));

        return view('inventory.index', [
            'products' => InvProduct::query()->with('syncs')->latest('id')->limit(100)->get(),
            'connections' => $connections,
            'taxonomyTypes' => $connections['faire']['state'] === 'ok' ? $faire->taxonomyTypes() : [],
            'defaultTaxonomy' => (string) config('inventory.faire.taxonomy_type_id'),
            'currency' => $this->currency(),
            'faireConnected' => $connections['faire']['state'] === 'ok',
            'lede' => 'Add a product once. It is saved on this page'.($connectedNames === [] ? '.' : ', then created on '.implode(' and ', $connectedNames).'.'),
        ]);
    }

    public function docs(): View
    {
        return view('inventory.docs', [
            'webhookUrl' => url('/inventory_system/shopify/webhook'),
        ]);
    }

    public function store(Request $request, InventoryPublisher $publisher, ShopifyProductClient $shopify, FaireProductClient $faire): RedirectResponse
    {
        $data = $this->validated($request);

        $product = InvProduct::query()->create([
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'sku' => $data['sku'] ?? null,
            'retail_price' => $data['retail_price'],
            'wholesale_price' => $data['wholesale_price'] ?? $data['retail_price'],
            'currency' => $this->currency(),
            'quantity' => $data['quantity'],
            'vendor' => $data['vendor'] ?? null,
            'product_type' => $data['product_type'] ?? null,
            'image_url' => $data['image_url'] ?? null,
            'faire_taxonomy_type_id' => $this->taxonomy($data),
        ]);

        $publisher->publish($product);

        $sent = array_values(array_filter([
            $shopify->configured() ? 'Shopify' : null,
            $faire->configured() ? 'Faire' : null,
        ]));
        $status = $sent === []
            ? 'Product saved on this page.'
            : 'Product saved. It was sent to '.implode(' and ', $sent).'.';

        return redirect()
            ->route('inventory.index')
            ->with('status', $status);
    }

    public function retry(InvProduct $product, string $channel, InventoryPublisher $publisher): RedirectResponse
    {
        $publisher->publish($product, $channel);

        return redirect()
            ->route('inventory.index')
            ->with('status', 'Sent '.$this->channelName($channel).' again.');
    }

    private function validated(Request $request): array
    {
        $validator = Validator::make($request->all(), [
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'sku' => ['nullable', 'string', 'max:100', Rule::unique('inv_products', 'sku')],
            'retail_price' => ['required', 'numeric', 'min:0', 'max:9999999'],
            'wholesale_price' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'quantity' => ['required', 'integer', 'min:0', 'max:1000000'],
            'vendor' => ['nullable', 'string', 'max:120'],
            'product_type' => ['nullable', 'string', 'max:120'],
            'image_url' => ['nullable', 'url', 'max:2000', 'regex:/^https:\/\//i'],
            'faire_taxonomy_type_id' => ['nullable', 'string', 'max:120'],
        ]);

        $validator->after(function ($validator) use ($request) {
            $retail = $request->input('retail_price');
            $wholesale = $request->input('wholesale_price');
            if ($wholesale === null || $wholesale === '' || ! is_numeric($retail) || ! is_numeric($wholesale)) {
                return;
            }
            if ((float) $wholesale > (float) $retail) {
                $validator->errors()->add('wholesale_price', 'Wholesale price cannot be higher than the retail price.');
            }
        });

        return $validator->validate();
    }

    private function taxonomy(array $data): ?string
    {
        $taxonomy = trim((string) ($data['faire_taxonomy_type_id'] ?? ''));
        if ($taxonomy === '') {
            $taxonomy = trim((string) config('inventory.faire.taxonomy_type_id'));
        }

        return $taxonomy !== '' ? $taxonomy : null;
    }

    private function currency(): string
    {
        $currency = strtoupper(trim((string) config('inventory.faire.currency', 'USD')));

        return preg_match('/^[A-Z]{3}$/', $currency) ? $currency : 'USD';
    }

    private function channelName(string $channel): string
    {
        return $channel === 'faire' ? 'Faire' : 'Shopify';
    }
}

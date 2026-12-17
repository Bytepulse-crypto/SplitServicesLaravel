<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Inventory</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Figtree:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/inventory.css') }}">
</head>
<body>
    <main class="wrap">
        <header class="page-head">
            <div class="page-head-row">
                <div>
                    <p class="eyebrow">Proof of concept</p>
                    <h1>Inventory</h1>
                </div>
                <a class="doc-link" href="{{ route('inventory.docs') }}">Doc</a>
            </div>
            <p class="lede">Add a product once. It is saved on this page, then created on Shopify and Faire.</p>
        </header>

        @if (session('status'))
            <p class="banner" role="status">{{ session('status') }}</p>
        @endif

        <section class="conn-grid" aria-label="Store connections">
            @foreach (['shopify' => 'Shopify', 'faire' => 'Faire'] as $key => $name)
                <article class="conn conn-{{ $connections[$key]['state'] }}">
                    <div>
                        <h2>{{ $name }}</h2>
                        <p class="conn-label">{{ $connections[$key]['label'] }}</p>
                    </div>
                    <p>{{ $connections[$key]['detail'] }}</p>
                </article>
            @endforeach
        </section>

        <section class="panel">
            <h2>New product</h2>
            @if ($errors->any())
                <p class="banner banner-bad" role="alert">Check the highlighted fields and try again.</p>
            @endif

            <form method="post" action="{{ route('inventory.products.store') }}" autocomplete="off">
                @csrf
                <div class="form-grid">
                    <label class="field span-2 {{ $errors->has('title') ? 'has-error' : '' }}">
                        <span>Title</span>
                        <input name="title" value="{{ old('title') }}" maxlength="255" required>
                        @error('title')<small>{{ $message }}</small>@enderror
                    </label>

                    <label class="field span-2 {{ $errors->has('description') ? 'has-error' : '' }}">
                        <span>Description</span>
                        <textarea name="description" rows="4" maxlength="5000">{{ old('description') }}</textarea>
                        @error('description')<small>{{ $message }}</small>@enderror
                    </label>

                    <label class="field {{ $errors->has('sku') ? 'has-error' : '' }}">
                        <span>SKU</span>
                        <input name="sku" value="{{ old('sku') }}" maxlength="100" placeholder="Optional">
                        @error('sku')<small>{{ $message }}</small>@enderror
                    </label>

                    <label class="field {{ $errors->has('product_type') ? 'has-error' : '' }}">
                        <span>Product type</span>
                        <input name="product_type" value="{{ old('product_type') }}" maxlength="120" placeholder="Mug, candle, shirt">
                        @error('product_type')<small>{{ $message }}</small>@enderror
                    </label>

                    <label class="field {{ $errors->has('retail_price') ? 'has-error' : '' }}">
                        <span>Retail price ({{ $currency }})</span>
                        <input name="retail_price" type="number" min="0" max="9999999" step="0.01" value="{{ old('retail_price') }}" required>
                        <small class="hint">This is the Shopify price and the Faire retail price.</small>
                        @error('retail_price')<small>{{ $message }}</small>@enderror
                    </label>

                    <label class="field {{ $errors->has('wholesale_price') ? 'has-error' : '' }}">
                        <span>Wholesale price ({{ $currency }})</span>
                        <input name="wholesale_price" type="number" min="0" max="9999999" step="0.01" value="{{ old('wholesale_price') }}" placeholder="Same as retail if empty">
                        <small class="hint">Faire only. Leave blank to use the retail price.</small>
                        @error('wholesale_price')<small>{{ $message }}</small>@enderror
                    </label>

                    <label class="field {{ $errors->has('quantity') ? 'has-error' : '' }}">
                        <span>Quantity</span>
                        <input name="quantity" type="number" min="0" max="1000000" step="1" value="{{ old('quantity', 1) }}" required>
                        @error('quantity')<small>{{ $message }}</small>@enderror
                    </label>

                    <label class="field {{ $errors->has('vendor') ? 'has-error' : '' }}">
                        <span>Brand</span>
                        <input name="vendor" value="{{ old('vendor') }}" maxlength="120" placeholder="Optional">
                        @error('vendor')<small>{{ $message }}</small>@enderror
                    </label>

                    <label class="field span-2 {{ $errors->has('image_url') ? 'has-error' : '' }}">
                        <span>Photo URL</span>
                        <input name="image_url" type="url" value="{{ old('image_url') }}" maxlength="2000" placeholder="https://...">
                        <small class="hint">Public https link. A file on this computer will not work, because Shopify and Faire download the photo themselves. Faire often keeps a product as a draft without a photo.</small>
                        @error('image_url')<small>{{ $message }}</small>@enderror
                    </label>

                    <label class="field span-2 {{ $errors->has('faire_taxonomy_type_id') ? 'has-error' : '' }}">
                        <span>Faire category</span>
                        @if (count($taxonomyTypes) > 0)
                            <input type="search" placeholder="Filter categories" data-type-filter>
                            <select name="faire_taxonomy_type_id" data-type-select>
                                <option value="">{{ $defaultTaxonomy !== '' ? 'Use the .env default' : 'Select a category' }}</option>
                                @foreach ($taxonomyTypes as $type)
                                    <option value="{{ $type['id'] }}" @selected(old('faire_taxonomy_type_id', $defaultTaxonomy) === $type['id'])>{{ $type['name'] }}</option>
                                @endforeach
                            </select>
                        @else
                            <input name="faire_taxonomy_type_id" value="{{ old('faire_taxonomy_type_id', $defaultTaxonomy) }}" maxlength="120" placeholder="tt_...">
                            <small class="hint">Needed for Faire. Paste a category id, or connect Faire and reload to load the list.</small>
                        @endif
                        @error('faire_taxonomy_type_id')<small>{{ $message }}</small>@enderror
                    </label>
                </div>
                <button class="btn" type="submit">Add product</button>
            </form>
        </section>

        <section class="panel">
            <h2>Products added here</h2>
            @if ($products->isEmpty())
                <p class="empty">No products yet.</p>
            @else
                <div class="product-list">
                    @foreach ($products as $product)
                        <article class="product">
                            <div class="product-top">
                                <h3>{{ $product->title }}</h3>
                                <p>{{ $product->priceLabel() }} · Qty {{ $product->quantity }}@if ($product->sku) · SKU {{ $product->sku }}@endif</p>
                            </div>
                            <div class="channels">
                                @foreach (['shopify' => 'Shopify', 'faire' => 'Faire'] as $channel => $channelName)
                                    @php
                                        $sync = $product->syncFor($channel);
                                        $status = $sync->status ?? 'skipped';
                                        $label = match ($status) {
                                            'synced' => str_contains(strtolower($sync->message ?? ''), 'draft') ? 'Saved as draft' : 'Sent',
                                            'failed' => 'Failed',
                                            default => 'Not sent',
                                        };
                                    @endphp
                                    <div class="channel">
                                        <div class="channel-head">
                                            <strong>{{ $channelName }}</strong>
                                            <span class="pill pill-{{ $status }}">{{ $label }}</span>
                                        </div>
                                        @if ($sync && $sync->message)
                                            <p class="sync-note">{{ $sync->message }}</p>
                                        @endif
                                        <div class="channel-actions">
                                            @if ($sync && $sync->external_url)
                                                <a href="{{ $sync->external_url }}" target="_blank" rel="noopener noreferrer">Open</a>
                                            @endif
                                            <form method="post" action="{{ route('inventory.products.retry', ['product' => $product, 'channel' => $channel]) }}">
                                                @csrf
                                                <button type="submit">Send {{ $channelName }} again</button>
                                            </form>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        </article>
                    @endforeach
                </div>
                <p class="hint list-hint">Send again uses the saved product. If the store already has that SKU, it updates the same listing.</p>
            @endif
        </section>

        <details class="setup" @if($needsSetup) open @endif>
            <summary>What you need before products show on the stores</summary>
            <ol>
                <li>Create a Shopify app in the Dev Dashboard. Copy the Client ID and Client secret. The store value looks like <code>my-store.myshopify.com</code>.</li>
                <li>In the Faire brand portal, open Settings, then Integrations, and copy the API key.</li>
                <li>Paste them into the <code>.env</code> file as <code>SHOPIFY_STORE</code>, <code>SHOPIFY_CLIENT_ID</code>, <code>SHOPIFY_CLIENT_SECRET</code>, and <code>FAIRE_ACCESS_TOKEN</code>.</li>
                <li>Reload this page. Both cards should say Connected. Then add a product.</li>
                <li>When this site is on a public https address, subscribe Shopify to <code>orders/create</code> and <code>refunds/create</code> at the webhook address below. Include the <code>read_orders</code> scope.</li>
            </ol>
            <p class="hint">Webhook address: <code>{{ url('/inventory_system/shopify/webhook') }}</code></p>
            <p class="hint">This page has no login. Anyone with the URL can add products to the connected stores. That is fine on your own computer.</p>
        </details>
    </main>
    <script>
        const filter = document.querySelector('[data-type-filter]');
        const select = document.querySelector('[data-type-select]');
        if (filter && select) {
            const options = [...select.options];
            filter.addEventListener('input', () => {
                const query = filter.value.trim().toLowerCase();
                const current = select.value;
                select.replaceChildren();
                options.forEach((option) => {
                    const text = (option.text + ' ' + option.value).toLowerCase();
                    if (query === '' || text.includes(query) || option.value === '') {
                        select.appendChild(option);
                    }
                });
                if ([...select.options].some((option) => option.value === current)) {
                    select.value = current;
                }
            });
        }
    </script>
</body>
</html>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Inventory roadmap</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Figtree:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/inventory.css') }}">
</head>
<body>
    <main class="wrap">
        <a class="back-link" href="{{ route('inventory.index') }}">Back to inventory</a>

        <header class="page-head">
            <p class="eyebrow">Proof of concept</p>
            <h1>Roadmap</h1>
            <p class="lede">One form saves the product here, then creates the same product on Shopify and Faire. A sale on Shopify updates the quantity here and on Faire.</p>
        </header>

        <section class="panel">
            <h2>Approach</h2>
            <p class="hint">This area is its own set of pages and tables. The AC service site does not link here, and these tables do not point at the service tables. Rolling back the inventory migrations removes only this data.</p>
            <div class="flow">
                <div>1. Form<small>Title, prices, quantity, photo URL</small></div>
                <div>2. Save<small><code>inv_products</code></small></div>
                <div>3. Shopify<small>Admin GraphQL</small></div>
                <div>4. Faire<small>External API v2</small></div>
            </div>
            <p class="hint">Each store is a separate client. The result for that store is a row in <code>inv_channel_syncs</code>: sent, failed, or not sent. Sending again updates the same listing when the SKU already exists.</p>
        </section>

        <section class="panel">
            <h2>Roadmap</h2>
            <ol class="roadmap">
                <li>
                    <div class="step-head">
                        <h2>1. Inventory screen</h2>
                        <span class="pill pill-synced">Done</span>
                    </div>
                    <p>Type <code>/inventory_system</code>. There is no login and no button on the rest of the site. Add a product, see each store’s result, and send one store again if it failed.</p>
                </li>
                <li>
                    <div class="step-head">
                        <h2>2. Create the product on Shopify</h2>
                        <span class="pill pill-pending">Built</span>
                    </div>
                    <p>A custom app in the Shopify Dev Dashboard. The app is installed on the store. This site exchanges the Client ID and Client secret for a short-lived token, then calls the Admin API.</p>
                    <ul>
                        <li>Token: <code>POST https://{store}.myshopify.com/admin/oauth/access_token</code> with <code>grant_type=client_credentials</code>. The token lasts about 24 hours and is cached.</li>
                        <li>API: Shopify Admin GraphQL, version 2026-10, at <code>/admin/api/2026-10/graphql.json</code>.</li>
                        <li><code>productSet</code> writes the title, description, SKU, retail price, tracked quantity, and the https photo.</li>
                        <li><code>publishablePublish</code> puts the product on the online store.</li>
                        <li>The same SKU updates the existing Shopify product instead of creating a second one.</li>
                    </ul>
                </li>
                <li>
                    <div class="step-head">
                        <h2>3. Create the product on Faire</h2>
                        <span class="pill pill-pending">Built</span>
                    </div>
                    <p>A Faire brand account, after Faire approves the application. The brand API key from Settings → Integrations is <code>FAIRE_ACCESS_TOKEN</code>.</p>
                    <ul>
                        <li>API: Faire External API v2, <code>https://www.faire.com/external-api/v2</code>.</li>
                        <li>Every call sends <code>X-FAIRE-ACCESS-TOKEN</code>.</li>
                        <li><code>GET /products/types</code> fills the category list on the form.</li>
                        <li><code>POST /products</code> creates the product. An idempotence token stops a double submit from creating two products.</li>
                        <li>Wholesale and retail prices are sent in minor units. Country and currency come from <code>FAIRE_COUNTRY</code> and <code>FAIRE_CURRENCY</code> (USA and USD).</li>
                        <li>The first try is published. If Faire rejects that, the same product is saved as a draft.</li>
                        <li>A later send uses <code>PUT /products/{id}</code>.</li>
                    </ul>
                </li>
                <li>
                    <div class="step-head">
                        <h2>4. Stock follows a Shopify sale</h2>
                        <span class="pill pill-pending">Built</span>
                    </div>
                    <p>Opening this inventory page on public https subscribes the connected store to <code>orders/create</code> and <code>refunds/create</code>. Shopify already changes its own stock. This site changes the local quantity, then pushes that quantity to Faire.</p>
                    <ul>
                        <li>Address: <code>{{ $webhookUrl }}</code></li>
                        <li>Shopify signs the raw body. The check is <code>X-Shopify-Hmac-Sha256</code>, HMAC-SHA256 with the app client secret.</li>
                        <li><code>orders/create</code> subtracts the line quantity. The match is the SKU, then the Shopify product id.</li>
                        <li><code>refunds/create</code> adds quantity only when the restock type is return, cancel, or legacy restock.</li>
                        <li>Quantity stops at zero. The webhook id is stored in <code>inv_shopify_events</code>, so a retry does not change stock twice.</li>
                        <li>If Faire already has the product, <code>PUT /products/{id}</code> sends the new quantity.</li>
                    </ul>
                </li>
                <li>
                    <div class="step-head">
                        <h2>5. Amazon and Walmart</h2>
                        <span class="pill pill-skipped">Later</span>
                    </div>
                    <p>Same pattern as Shopify and Faire: one new client, and one more channel on <code>inv_channel_syncs</code>. Amazon would use the Selling Partner API. Walmart would use the Marketplace API. They are not part of this proof.</p>
                </li>
            </ol>
        </section>

        <section class="panel">
            <h2>APIs in this proof</h2>
            <div class="api-grid">
                <article>
                    <h2>Shopify Admin GraphQL</h2>
                    <ul>
                        <li>Auth: client credentials, not a permanent admin token.</li>
                        <li>Scopes: products, inventory, locations, publications, and <code>read_orders</code> for the sale webhook.</li>
                        <li>Connection check: <code>shop { name }</code>.</li>
                    </ul>
                </article>
                <article>
                    <h2>Faire External API</h2>
                    <ul>
                        <li>Auth: brand access token. App id and secret stay empty for this single-brand key.</li>
                        <li>Connection check: <code>GET /brands/profile</code>.</li>
                        <li>A retailer (shopper) account has no API. The account has to be a brand.</li>
                    </ul>
                </article>
            </div>
        </section>

        <section class="panel">
            <h2>Still left on the live site</h2>
            <ol>
                <li>Shopify must answer at the <code>.myshopify.com</code> address in <code>SHOPIFY_STORE</code>. Until that store is online, the Shopify card stays on Not working.</li>
                <li>Finish the Faire brand application, then put the API key in <code>FAIRE_ACCESS_TOKEN</code>.</li>
                <li>Reload the inventory page while Shopify says Connected. The page subscribes this store to <code>orders/create</code> and <code>refunds/create</code>. No extra <code>.env</code> value is required. Leave <code>SHOPIFY_WEBHOOK_SECRET</code> empty so the existing Client secret checks the signature.</li>
                <li>After any <code>.env</code> change, run <code>php artisan config:clear</code> and reload the inventory page.</li>
            </ol>
        </section>
    </main>
</body>
</html>

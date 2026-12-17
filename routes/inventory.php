<?php

use App\Http\Controllers\Inventory\InventorySystemController;
use App\Http\Controllers\Inventory\ShopifyWebhookController;
use Illuminate\Support\Facades\Route;

/*
| Detached inventory proof of concept.
| Open /inventory_system by typing the URL. The rest of the site does not link here.
*/

Route::get('/inventory_system', [InventorySystemController::class, 'index'])
    ->name('inventory.index');

Route::get('/inventory_system/docs', [InventorySystemController::class, 'docs'])
    ->name('inventory.docs');

Route::post('/inventory_system/products', [InventorySystemController::class, 'store'])
    ->middleware('throttle:20,1')
    ->name('inventory.products.store');

Route::post('/inventory_system/products/{product}/retry/{channel}', [InventorySystemController::class, 'retry'])
    ->whereIn('channel', ['shopify', 'faire'])
    ->middleware('throttle:20,1')
    ->name('inventory.products.retry');

Route::post('/inventory_system/shopify/webhook', ShopifyWebhookController::class)
    ->name('inventory.shopify.webhook');

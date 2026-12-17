<?php

use App\Http\Controllers\Inventory\InventorySystemController;
use Illuminate\Support\Facades\Route;

/*
| Detached inventory proof of concept.
| Open /inventory_system by typing the URL. The rest of the site does not link here.
*/

Route::get('/inventory_system', [InventorySystemController::class, 'index'])
    ->name('inventory.index');

Route::post('/inventory_system/products', [InventorySystemController::class, 'store'])
    ->middleware('throttle:20,1')
    ->name('inventory.products.store');

Route::post('/inventory_system/products/{product}/retry/{channel}', [InventorySystemController::class, 'retry'])
    ->whereIn('channel', ['shopify', 'faire'])
    ->middleware('throttle:20,1')
    ->name('inventory.products.retry');

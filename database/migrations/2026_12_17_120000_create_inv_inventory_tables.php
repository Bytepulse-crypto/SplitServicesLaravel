<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Inventory proof of concept.
| These tables are not referenced by any other part of the site.
| Rolling this file back drops only inv_products and inv_channel_syncs.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inv_products', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('sku', 100)->nullable()->unique();
            $table->decimal('retail_price', 10, 2);
            $table->decimal('wholesale_price', 10, 2)->nullable();
            $table->char('currency', 3)->default('USD');
            $table->unsignedInteger('quantity')->default(0);
            $table->string('vendor')->nullable();
            $table->string('product_type')->nullable();
            $table->string('image_url', 2000)->nullable();
            $table->string('faire_taxonomy_type_id')->nullable();
            $table->timestamps();
        });

        Schema::create('inv_channel_syncs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inv_product_id')->constrained('inv_products')->cascadeOnDelete();
            $table->string('channel', 32);
            $table->string('status', 32)->default('pending');
            $table->string('external_id')->nullable();
            $table->string('external_url', 2000)->nullable();
            $table->text('message')->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();

            $table->unique(['inv_product_id', 'channel']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inv_channel_syncs');
        Schema::dropIfExists('inv_products');
    }
};

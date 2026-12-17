<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Remembers Shopify webhooks already applied.
| Rolling this file back drops only inv_shopify_events.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inv_shopify_events', function (Blueprint $table) {
            $table->id();
            $table->string('webhook_id')->unique();
            $table->string('topic', 64);
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inv_shopify_events');
    }
};

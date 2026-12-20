<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payers', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('inn', 12);
            $t->string('kpp', 9)->nullable();
            $t->string('address');
            $t->string('email');
            $t->boolean('is_fictional')->default(false);
            $t->string('note')->nullable();
            $t->timestamps();
        });

        Schema::create('orders', function (Blueprint $t) {
            $t->id();
            $t->string('number', 32)->index();
            $t->string('public_token', 64)->unique();
            $t->unsignedTinyInteger('demo_scenario')->nullable()->unique();
            $t->string('processing_status', 32)->index();
            $t->string('payment_status', 32)->index();
            $t->unsignedBigInteger('paid_kopecks')->default(0);
            $t->foreignId('payer_id')->constrained()->restrictOnDelete();
            $t->string('manager_name')->nullable();
            $t->string('manager_phone')->nullable();
            $t->string('manager_email')->nullable();
            $t->string('cancel_reason')->nullable();
            $t->timestamp('shipped_at')->nullable();
            $t->timestamps();
        });

        Schema::create('order_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('order_id')->constrained()->cascadeOnDelete();
            $t->unsignedSmallInteger('position');
            $t->string('client_name', 500);
            $t->unsignedInteger('quantity');
            $t->string('unit', 16);
            $t->string('status', 32);
            $t->string('previous_status', 32)->nullable();
            $t->string('supplier_name', 500)->nullable();
            $t->string('supplier_sku', 64)->nullable();
            $t->unsignedBigInteger('unit_price_kopecks')->nullable();
            $t->unsignedBigInteger('line_total_kopecks')->nullable();
            $t->string('shipping_eta')->nullable();
            $t->boolean('is_analog')->default(false);
            $t->string('manager_note', 1000)->nullable();
            $t->timestamp('decided_at')->nullable();
            $t->timestamps();
            $t->unique(['order_id', 'position']);
        });

        Schema::create('order_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('order_id')->constrained()->cascadeOnDelete();
            $t->string('type', 48);
            $t->string('title', 500);
            $t->string('body', 1000)->nullable();
            $t->string('actor', 16);
            $t->timestamp('created_at')->useCurrent();
            $t->index(['order_id', 'created_at']);
        });

        Schema::create('invoices', function (Blueprint $t) {
            $t->id();
            $t->foreignId('order_id')->constrained()->cascadeOnDelete();
            $t->string('number', 64);
            $t->unsignedInteger('version');
            $t->unsignedBigInteger('total_kopecks');
            $t->json('items_snapshot');
            $t->json('excluded_snapshot');
            $t->boolean('is_preliminary')->default(true);
            $t->boolean('is_actual')->default(true);
            $t->timestamps();
            $t->unique(['order_id', 'version']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoices');
        Schema::dropIfExists('order_events');
        Schema::dropIfExists('order_items');
        Schema::dropIfExists('orders');
        Schema::dropIfExists('payers');
    }
};

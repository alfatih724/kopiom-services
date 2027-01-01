<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();
            $table->string('name');
            $table->string('description');
            $table->string('category');
            $table->unsignedInteger('price');
            $table->json('temps');
            $table->boolean('has_sugar')->default(true);
            $table->json('visual');
            $table->boolean('is_available')->default(true);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('token', 40)->unique();
            $table->string('code', 12)->unique();
            $table->string('customer_name', 60);
            $table->string('customer_phone', 20);
            $table->string('fulfilment', 10);
            $table->string('courier_code', 20)->nullable();
            $table->string('driver_name', 60)->nullable();
            $table->string('driver_plate', 15)->nullable();
            $table->string('note', 200)->nullable();
            $table->unsignedInteger('subtotal');
            $table->unsignedInteger('unique_discount');
            $table->unsignedInteger('total');
            // Sama dengan total selama nominalnya masih "dipegang" pesanan ini.
            // Unique index menjamin satu nominal hanya menunjuk satu pesanan.
            $table->unsignedInteger('payable_key')->nullable()->unique();
            $table->text('qris_payload');
            $table->string('status', 20)->index();
            $table->string('pickup_code', 4);
            $table->string('payer_name', 60)->nullable();
            $table->timestamp('expires_at');
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
        });

        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->string('name');
            $table->unsignedInteger('price');
            $table->unsignedSmallInteger('qty');
            $table->string('temp', 10)->nullable();
            $table->string('sugar', 10)->nullable();
        });

        Schema::create('payment_notifications', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 100)->unique();
            $table->unsignedInteger('amount');
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('needs_attention')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_notifications');
        Schema::dropIfExists('order_items');
        Schema::dropIfExists('orders');
        Schema::dropIfExists('products');
    }
};

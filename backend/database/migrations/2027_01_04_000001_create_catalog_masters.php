<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Menu yang tadinya ditulis di seeder menjadi master yang dikelola dari admin.
 * Pesanan lama tetap utuh: pilihan per item dipindah ke satu kolom `options`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->string('name', 40);
            $table->string('vessel', 20); // bentuk 3D: cup, botol-kecil, botol
            $table->unsignedSmallInteger('sort')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        Schema::create('subcategories', function (Blueprint $table) {
            $table->id();
            $table->string('name', 40);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        Schema::create('option_groups', function (Blueprint $table) {
            $table->id();
            $table->string('name', 40);
            $table->string('note', 60)->nullable(); // hanya terlihat di admin
            $table->boolean('is_required')->default(false);
            $table->unsignedTinyInteger('max_select')->default(1);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        Schema::create('options', function (Blueprint $table) {
            $table->id();
            $table->foreignId('option_group_id')->constrained()->cascadeOnDelete();
            $table->string('name', 40);
            $table->unsignedInteger('price')->default(0);
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });
        Schema::create('option_group_product', function (Blueprint $table) {
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('option_group_id')->constrained()->cascadeOnDelete();
            $table->primary(['product_id', 'option_group_id']);
        });
        Schema::create('couriers', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('name', 40);
            $table->string('service', 40)->nullable();
            $table->string('url')->nullable();
            $table->unsignedSmallInteger('sort')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        Schema::create('settings', function (Blueprint $table) {
            $table->string('key', 40)->primary();
            $table->text('value')->nullable();
        });

        Schema::table('products', function (Blueprint $table) {
            $table->foreignId('category_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('subcategory_id')->nullable()->constrained()->restrictOnDelete();
            $table->boolean('is_active')->default(true);
        });
        Schema::table('users', function (Blueprint $table) {
            $table->string('role', 10)->default('cashier');
            $table->boolean('is_active')->default(true);
        });
        DB::table('users')->update(['role' => 'owner']);

        Schema::table('orders', fn (Blueprint $table) => $table->string('wa_notified_status', 20)->nullable());

        Schema::table('order_items', fn (Blueprint $table) => $table->json('options')->nullable());
        $label = ['ice' => 'Es', 'hot' => 'Panas', 'normal' => 'Manis biasa', 'less' => 'Kurang manis', 'none' => 'Tanpa gula'];
        foreach (DB::table('order_items')->get() as $item) {
            $options = [];
            if ($item->temp) {
                $options[] = ['group' => 'Sajian', 'name' => $label[$item->temp], 'price' => 0];
            }
            if ($item->sugar) {
                $options[] = ['group' => 'Gula', 'name' => $label[$item->sugar], 'price' => 0];
            }
            foreach (json_decode($item->addons ?? '[]', true) as $addon) {
                $options[] = ['group' => 'Tambahan', ...$addon];
            }
            DB::table('order_items')->where('id', $item->id)->update(['options' => json_encode($options)]);
        }

        Schema::table('order_items', fn (Blueprint $table) => $table->dropColumn(['temp', 'sugar', 'addons']));
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn(['category', 'temps', 'has_sugar', 'addons']));
    }

    public function down(): void
    {
        throw new RuntimeException('Migrasi ini memindahkan data dan tidak bisa dibalik. Pulihkan dari cadangan database.');
    }
};

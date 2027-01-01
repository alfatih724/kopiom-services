<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Courier;
use App\Models\OptionGroup;
use App\Models\Order;
use App\Models\Product;
use App\Models\Subcategory;
use App\Models\User;
use App\Services\QrisService;
use Database\Seeders\DatabaseSeeder;
use Firebase\JWT\JWT;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use QrisDinamis\Qris;
use Tests\TestCase;

class AdminTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
        $this->withoutDefer();
        config(['kopiom.qris.static' => '', 'kopiom.realtime.secret' => str_repeat('s', 32), 'kopiom.store.accepting_orders' => true]);
        $_ENV['ADMIN_EMAIL'] = $_SERVER['ADMIN_EMAIL'] = 'pemilik@kopiom.test';
        $_ENV['ADMIN_PASSWORD'] = $_SERVER['ADMIN_PASSWORD'] = 'kata-sandi-uji';
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('role', 'owner')->firstOrFail();
        Sanctum::actingAs($this->owner);
    }

    private function productData(array $override = []): array
    {
        return [
            'name' => 'Kopi Pandan', 'description' => null, 'price' => 19000, 'is_active' => true, 'is_available' => true,
            'category_id' => Category::first()->id, 'subcategory_id' => Subcategory::first()->id,
            'option_group_ids' => OptionGroup::limit(2)->pluck('id')->all(),
            'visual' => [
                'word' => 'Pandan', 'backdrop' => '#A8CC84', 'marble' => 0.3, 'streak' => null, 'topping' => null, 'print' => 'gelap',
                'layers' => [['color' => '#FFFFFF', 'height' => 0.4], ['color' => '#88AA44', 'height' => 0.45]],
            ],
            ...$override,
        ];
    }

    private function orderFor(Product $product): Order
    {
        $options = $product->optionGroups()->where('is_required', true)->with('options')->get()->map(fn ($g) => $g->options[0]->id);
        $now = now();
        $this->travelTo($now->copy()->subSeconds(10));
        $guard = $this->getJson('/api/order-guard')->json('token');
        $this->travelTo($now);
        $token = $this->postJson('/api/orders', [
            'guard_token' => $guard,
            'customer_name' => 'Budi', 'customer_phone' => '081234567890', 'fulfilment' => 'courier', 'courier_code' => 'gosend',
            'items' => [['product_id' => $product->id, 'qty' => 2, 'options' => $options]],
        ])->assertCreated()->json('data.token');

        return Order::firstWhere('token', $token);
    }

    public function test_seeded_menu_is_complete_and_seeding_again_keeps_admin_changes(): void
    {
        $store = $this->getJson('/api/store')->assertOk()->json();
        $this->assertSame(['Cup', 'Botol 250 ml', 'Botol 1 liter'], array_column($store['categories'], 'name'));
        $this->assertSame(['Kopi', 'Non kopi'], array_column($store['subcategories'], 'name'));
        $this->assertCount(19, $store['products']);
        $this->assertArrayNotHasKey('note', $store['option_groups'][0]);

        Product::query()->update(['price' => 12345]);
        $this->owner->update(['password' => 'sudah-diganti']);
        $this->seed(DatabaseSeeder::class);
        $this->assertSame(19, Product::where('price', 12345)->count());
        $this->assertTrue(password_verify('sudah-diganti', $this->owner->fresh()->password));
    }

    public function test_product_lifecycle(): void
    {
        $id = $this->postJson('/api/admin/products', $this->productData())->assertCreated()->assertJsonPath('data.slug', 'kopi-pandan')->json('data.id');
        $this->postJson('/api/admin/products', $this->productData())->assertCreated()->assertJsonPath('data.slug', 'kopi-pandan-2');

        $this->putJson("/api/admin/products/{$id}", $this->productData(['price' => 21000, 'is_active' => false]))->assertOk();
        $this->assertNotContains($id, array_column($this->getJson('/api/store')->json('products'), 'id'));
        $this->deleteJson("/api/admin/products/{$id}")->assertNoContent();

        $sold = Product::first();
        $this->orderFor($sold);
        $this->deleteJson("/api/admin/products/{$sold->id}")->assertConflict();
    }

    public function test_invalid_products_are_refused(): void
    {
        $visual = $this->productData()['visual'];
        $tooFull = [...$visual, 'layers' => [['color' => '#FFFFFF', 'height' => 0.6], ['color' => '#000000', 'height' => 0.6]]];
        foreach ([
            'price' => ['price' => 10], 'category_id' => ['category_id' => 999], 'option_group_ids.0' => ['option_group_ids' => [999]],
            'visual.layers' => ['visual' => $tooFull], 'visual.backdrop' => ['visual' => [...$visual, 'backdrop' => 'red;}']],
        ] as $field => $override) {
            $this->postJson('/api/admin/products', $this->productData($override))->assertJsonValidationErrors($field);
        }
    }

    public function test_hiding_a_category_hides_its_products(): void
    {
        $cup = Category::firstWhere('name', 'Cup');
        $this->putJson("/api/admin/categories/{$cup->id}", ['name' => 'Cup', 'vessel' => 'cup', 'is_active' => false])->assertOk();
        $this->assertCount(8, $this->getJson('/api/store')->json('products'));
        $this->deleteJson("/api/admin/categories/{$cup->id}")->assertConflict();
    }

    public function test_simple_masters(): void
    {
        $id = $this->postJson('/api/admin/subcategories', ['name' => 'Teh', 'is_active' => true])->assertCreated()->json('id');
        $this->postJson('/api/admin/subcategories', ['name' => 'Teh', 'is_active' => true])->assertJsonValidationErrors('name');
        $this->deleteJson("/api/admin/subcategories/{$id}")->assertNoContent();

        $this->postJson('/api/admin/couriers', ['name' => 'InDrive Kurir', 'is_active' => true, 'url' => 'https://indrive.com'])
            ->assertCreated()->assertJsonPath('code', 'indrive-kurir');
        $this->postJson('/api/admin/couriers', ['name' => 'X', 'is_active' => true, 'url' => 'javascript:alert(1)'])->assertJsonValidationErrors('url');

        $ids = Courier::orderByDesc('id')->pluck('id')->all();
        $this->putJson('/api/admin/reorder/couriers', ['ids' => $ids])->assertNoContent();
        $this->assertSame($ids, array_column($this->getJson('/api/admin/catalog')->json('couriers'), 'id'));
        $this->putJson('/api/admin/reorder/users', ['ids' => [1]])->assertNotFound();
    }

    public function test_option_groups_keep_ids_when_edited(): void
    {
        $group = OptionGroup::with('options')->firstWhere('name', 'Level gula');
        [$normal, $less] = $group->options;
        $row = fn ($id, $name, $default = false) => ['id' => $id, 'name' => $name, 'price' => 0, 'is_default' => $default, 'is_active' => true];
        $body = ['name' => 'Gula', 'note' => null, 'is_required' => true, 'is_active' => true, 'max_select' => 1];

        $this->putJson("/api/admin/option-groups/{$group->id}", [...$body, 'options' => [$row($less->id, 'Sedikit', true), $row(null, 'Ekstra manis'), $row($normal->id, 'Normal')]])
            ->assertOk()->assertJsonPath('data.options.0.id', $less->id)->assertJsonCount(3, 'data.options');
        $this->putJson("/api/admin/option-groups/{$group->id}", [...$body, 'options' => [$row(null, 'A', true), $row(null, 'B', true)]])
            ->assertJsonValidationErrors('options');
    }

    public function test_cashier_handles_orders_and_stock_only(): void
    {
        $product = Product::first();
        $order = $this->orderFor($product);
        Sanctum::actingAs(User::factory()->create(['role' => 'cashier']));

        $this->getJson('/api/admin/orders')->assertOk();
        $this->getJson('/api/admin/catalog')->assertOk();
        $this->postJson("/api/admin/orders/{$order->id}/status", ['status' => 'paid'])->assertOk();
        $this->patchJson("/api/admin/products/{$product->id}/stock", ['is_available' => false, 'price' => 1])->assertOk();
        $this->assertSame(17000, $product->fresh()->price);

        foreach ([['get', 'history?from=2027-01-01&to=2027-01-02'], ['get', 'settings'], ['put', 'settings'], ['put', 'settings/qris'], ['get', 'users'], ['post', 'users'],
            ['post', 'products'], ['delete', "products/{$product->id}"], ['post', 'categories'], ['post', 'option-groups'], ['put', 'reorder/products']] as [$method, $path]) {
            $this->json($method, "/api/admin/{$path}")->assertForbidden();
        }
    }

    public function test_accounts(): void
    {
        $data = ['name' => 'Sari', 'email' => 'sari@kopiom.test', 'role' => 'cashier', 'is_active' => true];
        $id = $this->postJson('/api/admin/users', [...$data, 'password' => 'delapan88'])->assertCreated()->assertJsonMissingPath('password')->json('id');
        $token = User::find($id)->createToken('kasir')->plainTextToken;
        $this->putJson("/api/admin/users/{$id}", [...$data, 'is_active' => false])->assertOk();
        $this->assertSame(0, User::find($id)->tokens()->count());
        $this->postJson('/api/admin/login', ['email' => $data['email'], 'password' => 'delapan88'])->assertUnprocessable();

        $this->putJson("/api/admin/users/{$this->owner->id}", ['name' => 'P', 'email' => 'p@kopiom.test', 'role' => 'cashier', 'is_active' => true])->assertConflict();
        $this->assertNotEmpty($token);
    }

    public function test_store_settings_override_the_defaults(): void
    {
        $body = ['name' => 'Kopi Om', 'address' => 'Jl. Uji 1', 'maps_url' => null, 'phone' => '08561000541', 'hours' => '08.00-20.00', 'accepting_orders' => false, 'payment_minutes' => 15];
        $this->putJson('/api/admin/settings', $body)->assertOk()->assertJsonPath('store.payment_minutes', 15);
        $this->getJson('/api/store')->assertJsonPath('store.address', 'Jl. Uji 1')->assertJsonPath('store.accepting_orders', false);
        $this->putJson('/api/admin/settings', [...$body, 'accepting_orders' => true])->assertOk();
        $this->assertEqualsWithDelta(15, now()->diffInMinutes($this->orderFor(Product::first())->expires_at), 0.2);
    }

    public function test_changing_the_qris_needs_the_password_and_a_valid_static_code(): void
    {
        $dynamic = app(QrisService::class)->forAmount(5000);
        $static = Qris::convert($dynamic, 1, keepStatic: true);
        $body = substr(str_replace(['010212', '540115802ID'], ['010211', '5802ID'], $static), 0, -4);
        $static = $body.Qris::crc16($body);
        $put = fn (string $payload, string $password = 'kata-sandi-uji') => $this->putJson('/api/admin/settings/qris', compact('payload', 'password'));

        $put($static, 'salah')->assertJsonValidationErrors('password');
        $put($dynamic)->assertJsonValidationErrors('payload');
        $put(substr($static, 0, -1).'0X')->assertJsonValidationErrors('payload');
        $put($static)->assertOk()->assertJsonPath('qris.merchant', 'KOPI OM DEMO');
        $this->assertFalse(app(QrisService::class)->isDemo());
    }

    public function test_history_counts_paid_sales_in_store_time(): void
    {
        $this->travelTo('2027-01-10 18:30:00'); // 11 Januari 01.30 WIB
        $paid = $this->orderFor(Product::first());
        $this->postJson("/api/admin/orders/{$paid->id}/status", ['status' => 'paid'])->assertOk();
        $this->orderFor(Product::first());

        $day = fn (string $d, string $more = '') => $this->getJson("/api/admin/history?from={$d}&to={$d}{$more}")->assertOk();
        $day('2027-01-10')->assertJsonPath('summary.orders', 0)->assertJsonPath('found', 0);
        $day('2027-01-11')->assertJsonPath('summary', ['orders' => 1, 'revenue' => $paid->total, 'items' => 2])
            ->assertJsonPath('found', 2)->assertJsonPath('top.0.qty', 2);
        $day('2027-01-11', '&q='.strtolower($paid->code))->assertJsonPath('found', 1);
        $day('2027-01-11', '&status=pending_payment&q=budi')->assertJsonPath('found', 1);
    }

    public function test_google_login_only_opens_registered_accounts(): void
    {
        config(['kopiom.google.client_id' => 'situs-kopiom']);
        $conf = tempnam(sys_get_temp_dir(), 'ssl');
        file_put_contents($conf, "[req]\ndistinguished_name=dn\n[dn]\n");
        $make = function () use ($conf) {
            $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA, 'config' => $conf]);
            openssl_pkey_export($key, $pem, null, ['config' => $conf]);

            return [$pem, openssl_pkey_get_details($key)['rsa']];
        };
        [$pem, $rsa] = $make();
        [$foreign] = $make();
        $b64 = fn (string $s) => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
        Http::swap(new Factory);
        Http::fake(['www.googleapis.com/*' => Http::response(['keys' => [['kty' => 'RSA', 'alg' => 'RS256', 'use' => 'sig', 'kid' => 'k1', 'n' => $b64($rsa['n']), 'e' => $b64($rsa['e'])]]]), '*' => Http::response()]);
        $token = fn (array $claims = [], ?string $key = null) => JWT::encode([
            'iss' => 'https://accounts.google.com', 'aud' => 'situs-kopiom', 'sub' => '111', 'email' => 'Sari.Kopi@gmail.com',
            'email_verified' => true, 'iat' => time(), 'exp' => time() + 3600, ...$claims,
        ], $key ?? $pem, 'RS256', 'k1');
        $login = fn (string $credential) => $this->withoutMiddleware(ThrottleRequests::class)
            ->postJson('/api/admin/login/google', ['credential' => $credential]);

        $login($token())->assertJsonValidationErrors('credential'); // belum didaftarkan
        $this->assertSame(1, User::count());

        $id = $this->postJson('/api/admin/users', ['name' => 'Sari', 'email' => 'sari.kopi@gmail.com', 'role' => 'owner', 'is_active' => true])->assertCreated()->json('id');
        foreach ([['aud' => 'situs-lain'], ['iss' => 'https://palsu.test'], ['exp' => time() - 60], ['email_verified' => false], ['email' => 'sari@domain.test']] as $wrong) {
            $login($token($wrong))->assertJsonValidationErrors('credential');
        }
        $login($token([], $foreign))->assertJsonValidationErrors('credential');
        $login('bukan-token')->assertJsonValidationErrors('credential');

        $bearer = $login($token())->assertOk()->json('token');
        $login($token(['sub' => '222']))->assertJsonValidationErrors('credential');               // email sama, orang lain
        $login($token(['email' => 'ganti@gmail.com']))->assertOk();                               // orang sama, email berganti
        $this->assertNotEmpty($bearer);

        // Kata sandi mati, dan QRIS dikonfirmasi lewat Google milik orang yang sedang masuk.
        $this->getJson('/api/admin/login')->assertExactJson(['google_client_id' => 'situs-kopiom', 'password' => false]);
        $this->postJson('/api/admin/login', ['email' => $this->owner->email, 'password' => 'kata-sandi-uji'])->assertForbidden();
        $this->putJson('/api/admin/settings/qris', ['payload' => 'x', 'password' => 'kata-sandi-uji'])->assertJsonValidationErrors('password');
        $this->putJson('/api/admin/settings/qris', ['payload' => 'x', 'credential' => $token()])->assertJsonValidationErrors('credential');
        Sanctum::actingAs(User::find($id));
        $this->putJson('/api/admin/settings/qris', ['payload' => 'x', 'credential' => $token()])->assertJsonValidationErrors('payload');

        User::find($id)->update(['is_active' => false]);
        $login($token())->assertJsonValidationErrors('credential');
    }

    public function test_menu_is_cached_and_refreshed_by_admin_changes(): void
    {
        $first = $this->getJson('/api/store')->assertOk();
        $etag = $first->headers->get('ETag');
        $this->assertNotEmpty($etag);
        $this->getJson('/api/store', ['If-None-Match' => $etag])->assertStatus(304);

        $id = $first->json('products.0.id');
        Product::whereKey($id)->update(['price' => 1]); // di luar admin: masih dari cache
        $this->getJson('/api/store')->assertJsonPath('products.0.price', 17000);
        $this->patchJson("/api/admin/products/{$id}/stock", ['is_available' => false])->assertOk();
        $this->getJson('/api/store', ['If-None-Match' => $etag])->assertOk()->assertJsonPath('products.0.is_available', false);
    }

    public function test_whatsapp_update_is_remembered(): void
    {
        $order = $this->orderFor(Product::first());
        $this->postJson("/api/admin/orders/{$order->id}/notified", ['status' => 'pending_payment'])->assertNoContent();
        $this->getJson('/api/admin/orders')->assertJsonPath('active.0.wa_notified_status', 'pending_payment')->assertJsonPath('active.0.token', $order->token);
    }
}

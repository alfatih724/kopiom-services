<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Courier;
use App\Models\OptionGroup;
use App\Models\Order;
use App\Models\PaymentNotification;
use App\Models\Product;
use App\Models\Subcategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use QrisDinamis\Qris;
use Tests\TestCase;

class OrderFlowTest extends TestCase
{
    use RefreshDatabase;

    private const WEBHOOK_SECRET = 'rahasia-webhook';

    private Product $coffee;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
        $this->withoutDefer();
        config([
            'kopiom.qris.static' => '',
            'kopiom.qris.webhook_secret' => self::WEBHOOK_SECRET,
            'kopiom.realtime.secret' => str_repeat('s', 32),
            'kopiom.store.accepting_orders' => true,
        ]);
        foreach (['gosend' => 'GoSend', 'maxim' => 'Maxim'] as $code => $name) {
            Courier::create(['code' => $code, 'name' => $name]);
        }
        $this->coffee = $this->product('kopi', 18000);
    }

    private function product(string $slug, int $price, array $extra = []): Product
    {
        return Product::create([
            'slug' => $slug, 'name' => ucfirst($slug), 'description' => '-', 'price' => $price, 'visual' => ['layers' => []],
            'category_id' => Category::firstOrCreate(['name' => 'Cup'], ['vessel' => 'cup'])->id,
            'subcategory_id' => Subcategory::firstOrCreate(['name' => 'Kopi'])->id,
            ...$extra,
        ])->refresh();
    }

    /** @param array<string, int> $options nama => harga */
    private function group(Product $product, string $name, array $options, bool $required = false, int $max = 1): OptionGroup
    {
        $group = OptionGroup::create(['name' => $name, 'is_required' => $required, 'max_select' => $max]);
        foreach ($options as $option => $price) {
            $group->options()->create(['name' => $option, 'price' => $price]);
        }
        $product->optionGroups()->attach($group);

        return $group->load('options');
    }

    /** Token seolah halaman checkout sudah dibuka sepuluh detik. */
    private function guardToken(int $age = 10): string
    {
        $now = now();
        $this->travelTo($now->copy()->subSeconds($age));
        $token = $this->getJson('/api/order-guard')->json('token');
        $this->travelTo($now);

        return $token;
    }

    private function place(array $override = []): TestResponse
    {
        // Batas laju diuji terpisah; di sini banyak pesanan dibuat sekaligus.
        return $this->withoutMiddleware(ThrottleRequests::class)->postJson('/api/orders', [
            'customer_name' => 'Budi', 'customer_phone' => '081234567890',
            'fulfilment' => 'courier', 'courier_code' => 'gosend',
            'items' => [['product_id' => $this->coffee->id, 'qty' => 2]], 'guard_token' => $this->guardToken(),
            ...$override,
        ]);
    }

    private function newOrder(array $override = []): Order
    {
        return Order::where('token', $this->place($override)->assertCreated()->json('data.token'))->firstOrFail();
    }

    private function webhook(string $reference, int $amount, ?string $secret = null, ?int $at = null): TestResponse
    {
        $body = json_encode(compact('reference', 'amount'));
        $at ??= time();

        return $this->call('POST', '/api/payments/webhook', [], [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_X_TIMESTAMP' => $at,
            'HTTP_X_SIGNATURE' => hash_hmac('sha256', "{$at}.{$body}", $secret ?? self::WEBHOOK_SECRET),
        ], $body);
    }

    private function cashier(Order $order, string $status, array $extra = []): TestResponse
    {
        Sanctum::actingAs(User::factory()->create());

        return $this->postJson("/api/admin/orders/{$order->id}/status", ['status' => $status, ...$extra]);
    }

    public function test_price_comes_from_the_database_and_qris_matches_the_total(): void
    {
        $data = $this->place(['items' => [['product_id' => $this->coffee->id, 'qty' => 2, 'price' => 1]], 'total' => 1])
            ->assertCreated()->json('data');

        $this->assertSame(36000, $data['subtotal']);
        $this->assertSame(36000, $data['total'] + $data['unique_discount']);
        $this->assertGreaterThanOrEqual(1, $data['unique_discount']);
        $this->assertLessThanOrEqual(99, $data['unique_discount']);
        $this->assertSame((string) $data['total'], Qris::parse($data['qris_payload'])->amount);
    }

    public function test_options_are_priced_and_checked_against_the_menu(): void
    {
        $latte = $this->product('latte', 16000);
        $sugar = $this->group($latte, 'Level gula', ['Normal sugar' => 0, 'Less sugar' => 0], required: true)->options;
        $extra = $this->group($latte, 'Tambahan', ['Extra shot' => 4000, 'Oat milk' => 2000, 'Krim' => 3000], max: 2)->options;
        $foreign = $this->group($this->coffee, 'Lain', ['Gratis' => 0])->options[0];
        $place = fn (...$ids) => $this->place(['items' => [['product_id' => $latte->id, 'qty' => 2, 'options' => $ids]]]);

        $data = $place($extra[0]->id, $sugar[1]->id, $extra[1]->id)->assertCreated()->json('data');
        $this->assertSame(44000, $data['subtotal']);
        $this->assertSame(['Less sugar', 'Extra shot', 'Oat milk'], array_column($data['items'][0]['options'], 'name'));

        $place($extra[0]->id)->assertJsonValidationErrors('items.0.options');                                  // gula wajib
        $place($sugar[0]->id, $sugar[1]->id)->assertJsonValidationErrors('items.0.options');                   // gula hanya satu
        $place($sugar[0]->id, ...$extra->pluck('id'))->assertJsonValidationErrors('items.0.options');          // tambahan maksimal dua
        $place($sugar[0]->id, $foreign->id)->assertJsonValidationErrors('items.0.options');                    // milik menu lain
        $extra[0]->update(['is_active' => false]);
        $place($sugar[0]->id, $extra[0]->id)->assertJsonValidationErrors('items.0.options');                   // sudah dimatikan

        $sugar[1]->delete();
        $this->assertSame('Less sugar', Order::firstWhere('token', $data['token'])->items[0]->options[0]['name']);
    }

    public function test_open_orders_never_share_an_amount_and_a_full_queue_is_reported(): void
    {
        for ($i = 0; $i < 99; $i++) {
            $this->place(['customer_phone' => '0812000000'.str_pad((string) $i, 2, '0', STR_PAD_LEFT)])->assertCreated();
        }
        $this->assertSame(99, Order::distinct()->count('total'));
        $this->place()->assertStatus(503);

        $this->travel(4)->hours();
        Order::query()->update(['status' => 'expired']);
        $this->place()->assertCreated();
    }

    public function test_invalid_orders_are_refused(): void
    {
        $soldOut = $this->product('habis', 10000, ['is_available' => false]);
        $hidden = $this->product('sembunyi', 10000, ['is_active' => false]);
        Courier::create(['code' => 'tutup', 'name' => 'Tutup', 'is_active' => false]);

        $this->place(['items' => [['product_id' => $soldOut->id, 'qty' => 1]]])->assertJsonValidationErrors('items.0.product_id');
        $this->place(['items' => [['product_id' => $hidden->id, 'qty' => 1]]])->assertJsonValidationErrors('items.0.product_id');
        $this->place(['courier_code' => 'tutup'])->assertJsonValidationErrors('courier_code');
        $this->place(['items' => [['product_id' => 999, 'qty' => 1]]])->assertUnprocessable();
        $this->place(['items' => [['product_id' => $this->coffee->id, 'qty' => -3]]])->assertUnprocessable();
        $this->place(['items' => []])->assertUnprocessable();
        $this->place(['courier_code' => null])->assertJsonValidationErrors('courier_code');
        $this->place(['courier_code' => 'bukan-kurir'])->assertJsonValidationErrors('courier_code');
        $this->place(['customer_phone' => '12345'])->assertJsonValidationErrors('customer_phone');
        $this->assertSame(0, Order::count());

        config(['kopiom.store.accepting_orders' => false]);
        $this->place()->assertStatus(503);
    }

    public function test_full_journey_until_the_courier_collects(): void
    {
        $order = $this->newOrder();
        $url = "/api/orders/{$order->token}";

        $this->postJson("{$url}/claim-paid", ['payer_name' => 'Budi S'])->assertJsonPath('data.status', 'payment_review');
        $this->cashier($order, 'paid')->assertOk();
        $this->cashier($order, 'preparing')->assertOk();
        $this->cashier($order, 'ready')->assertOk();
        $this->postJson("{$url}/courier", ['courier_code' => 'maxim', 'driver_name' => 'Andi', 'driver_plate' => 'B 1 X'])
            ->assertJsonPath('data.courier_code', 'maxim');

        $wrong = $order->pickup_code === '0000' ? '1111' : '0000';
        $this->cashier($order, 'handed_over')->assertJsonValidationErrors('pickup_code');
        $this->cashier($order, 'handed_over', ['pickup_code' => $wrong])->assertJsonValidationErrors('pickup_code');
        $this->cashier($order, 'handed_over', ['pickup_code' => $order->pickup_code])->assertOk();

        $this->getJson($url)->assertJsonPath('data.status', 'handed_over');
        Http::assertSent(fn ($r) => $r->hasHeader('X-Signature') && str_contains($r->body(), 'handed_over')
            && ! str_contains($r->body(), 'Budi') && ! str_contains($r->body(), $order->token));
    }

    public function test_tracking_link_reaches_the_cashier_and_only_https_is_accepted(): void
    {
        $order = $this->newOrder();
        $url = "/api/orders/{$order->token}/courier";
        $link = 'https://contoh-kurir.test/lacak/abc?id=1&x=2';

        $this->postJson($url, ['courier_code' => 'gosend', 'tracking_url' => $link])->assertJsonPath('data.tracking_url', $link);
        foreach (['javascript:alert(1)', 'http://contoh-kurir.test/a', 'data:text/html,x', 'bukan link', 'https://a.test/'.str_repeat('x', 500)] as $bad) {
            $this->postJson($url, ['courier_code' => 'gosend', 'tracking_url' => $bad])->assertJsonValidationErrors('tracking_url');
        }

        Sanctum::actingAs(User::factory()->create());
        $this->getJson('/api/admin/orders')->assertJsonPath('active.0.tracking_url', $link);

        $this->postJson($url, ['courier_code' => 'maxim', 'tracking_url' => null])->assertJsonPath('data.tracking_url', null);
    }

    public function test_customer_cannot_skip_payment(): void
    {
        $order = $this->newOrder();
        $this->postJson("/api/admin/orders/{$order->id}/status", ['status' => 'paid'])->assertUnauthorized();
        $this->getJson('/api/admin/orders')->assertUnauthorized();
        $this->cashier($order, 'preparing')->assertConflict();
        $this->getJson("/api/orders/{$order->id}")->assertNotFound();
    }

    public function test_admin_list_hides_the_pickup_code(): void
    {
        $this->newOrder();
        Sanctum::actingAs(User::factory()->create());
        $this->assertArrayNotHasKey('pickup_code', $this->getJson('/api/admin/orders')->assertOk()->json('active.0'));
    }

    public function test_unpaid_order_expires_but_a_late_payment_still_counts(): void
    {
        $order = $this->newOrder();
        $this->travel(31)->minutes();
        $this->getJson("/api/orders/{$order->token}")->assertJsonPath('data.status', 'expired');
        $this->postJson("/api/orders/{$order->token}/claim-paid")->assertConflict();

        $this->webhook('TRX-1', $order->total, at: now()->timestamp)->assertStatus(401); // jam server asli, bukan jam uji
        $this->webhook('TRX-1', $order->total)->assertOk();
        $this->assertSame('paid', $order->refresh()->status->value);
    }

    public function test_webhook_is_signed_and_idempotent(): void
    {
        $order = $this->newOrder();
        $this->webhook('TRX-1', $order->total, 'kunci-palsu')->assertUnauthorized();
        $this->webhook('TRX-1', $order->total, at: time() - 3600)->assertUnauthorized();
        $this->assertSame('pending_payment', $order->refresh()->status->value);

        $this->webhook('TRX-1', $order->total)->assertOk()->assertJson(['matched' => true]);
        $this->webhook('TRX-1', $order->total)->assertOk();
        $this->assertSame('paid', $order->refresh()->status->value);
        $this->assertSame(0, PaymentNotification::where('needs_attention', true)->count());

        $this->webhook('TRX-2', $order->total)->assertOk();   // bayar dua kali
        $this->webhook('TRX-3', 123)->assertOk()->assertJson(['matched' => false]);
        $this->assertSame(2, PaymentNotification::where('needs_attention', true)->count());

        config(['kopiom.qris.webhook_secret' => '']);
        $this->webhook('TRX-4', 1, '')->assertNotFound();
    }

    public function test_payment_after_cashier_confirmation_is_normal_but_for_a_cancelled_order_is_flagged(): void
    {
        $confirmed = $this->newOrder();
        $this->cashier($confirmed, 'paid')->assertOk();
        $this->webhook('TRX-1', $confirmed->total)->assertOk();
        $this->assertSame(0, PaymentNotification::where('needs_attention', true)->count());

        $cancelled = $this->newOrder();
        $this->postJson("/api/orders/{$cancelled->token}/cancel")->assertOk();
        $this->webhook('TRX-2', $cancelled->total)->assertOk();
        $this->assertSame('cancelled', $cancelled->refresh()->status->value);
        $this->assertSame(1, PaymentNotification::where('needs_attention', true)->count());
    }

    public function test_rejected_claim_gets_fresh_time_to_pay(): void
    {
        $order = $this->newOrder();
        $this->postJson("/api/orders/{$order->token}/claim-paid")->assertOk();
        $this->travel(50)->minutes();
        $this->cashier($order, 'pending_payment')->assertOk();
        $this->getJson("/api/orders/{$order->token}")->assertJsonPath('data.status', 'pending_payment');
    }

    public function test_login_gives_a_working_token(): void
    {
        $user = User::factory()->create();
        $token = $this->postJson('/api/admin/login', ['email' => $user->email, 'password' => 'password'])->assertOk()->json('token');
        $this->withToken($token)->getJson('/api/admin/orders')->assertOk();
    }

    public function test_bots_are_stopped_before_an_order_exists(): void
    {
        $this->place(['website' => 'https://spam.test'])->assertUnprocessable();
        $this->place(['guard_token' => null])->assertUnprocessable();
        $this->place(['guard_token' => $this->guardToken().'x'])->assertUnprocessable();
        $this->place(['guard_token' => $this->guardToken(1)])->assertUnprocessable();
        $this->place(['guard_token' => $this->guardToken(7300)])->assertUnprocessable();
        $this->assertSame(0, Order::count());

        $token = $this->guardToken();
        $this->place(['guard_token' => $token, 'items' => [['product_id' => 999, 'qty' => 1]]])->assertJsonValidationErrors('items.0.product_id');
        $this->place(['guard_token' => $token])->assertCreated(); // kegagalan tadi tidak menghanguskan token
        $this->place(['guard_token' => $token])->assertUnprocessable();
    }

    public function test_one_phone_cannot_pile_up_unpaid_orders(): void
    {
        foreach (['081234567890', '+6281234567890', '6281234567890'] as $phone) {
            $last = $this->place(['customer_phone' => $phone])->assertCreated()->json('data.token');
        }
        $this->place()->assertTooManyRequests();
        $this->place(['customer_phone' => '081299999999'])->assertCreated();
        $this->postJson("/api/orders/{$last}/cancel")->assertOk();
        $this->place()->assertCreated();
    }

    public function test_turnstile_is_checked_only_when_configured(): void
    {
        config(['kopiom.turnstile' => ['site_key' => 'situs', 'secret' => 'rahasia']]);
        $this->getJson('/api/order-guard')->assertJsonPath('turnstile_site_key', 'situs');
        Http::swap(new Factory);
        Http::fake(['challenges.cloudflare.com/*' => Http::sequence()->push(['success' => false])->push(['success' => true])->push('', 500), '*' => Http::response()]);

        $this->place(['turnstile_token' => 'a'])->assertUnprocessable();
        $this->place(['turnstile_token' => 'b'])->assertCreated();
        $this->place(['turnstile_token' => 'c'])->assertCreated(); // Cloudflare sedang gangguan
    }

    public function test_production_without_a_store_qris_explains_itself(): void
    {
        $this->app['env'] = 'production';
        $this->place()->assertStatus(503)->assertJsonPath('message', 'Pembayaran online Kopi Om belum siap. Pesan dulu lewat WhatsApp, ya.');
        $this->assertSame(0, Order::count());
    }

    public function test_login_limit_survives_a_changing_ip(): void
    {
        $codes = [];
        for ($i = 0; $i < 11; $i++) {
            $codes[] = $this->withServerVariables(['REMOTE_ADDR' => "8.8.8.{$i}"])
                ->postJson('/api/admin/login', ['email' => 'pemilik@kopiom.test', 'password' => 'salah'])->status();
        }
        $this->assertSame([...array_fill(0, 10, 422), 429], $codes);
    }

    public function test_login_is_rate_limited(): void
    {
        $user = User::factory()->create();
        $login = fn (string $password) => $this->postJson('/api/admin/login', ['email' => $user->email, 'password' => $password]);
        for ($i = 0; $i < 5; $i++) {
            $login('salah')->assertUnprocessable();
        }
        $login('password')->assertTooManyRequests();
    }
}

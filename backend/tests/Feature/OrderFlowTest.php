<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\PaymentNotification;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
        $this->coffee = $this->product('kopi', 18000);
    }

    private function product(string $slug, int $price, array $extra = []): Product
    {
        return Product::create([
            'slug' => $slug, 'name' => ucfirst($slug), 'description' => '-', 'category' => 'Kopi', 'price' => $price,
            'temps' => ['ice', 'hot'], 'visual' => ['vessel' => 'gelas', 'layers' => []], ...$extra,
        ])->refresh();
    }

    private function place(array $override = []): TestResponse
    {
        // Batas laju diuji terpisah; di sini banyak pesanan dibuat sekaligus.
        return $this->withoutMiddleware(ThrottleRequests::class)->postJson('/api/orders', [
            'customer_name' => 'Budi', 'customer_phone' => '081234567890',
            'fulfilment' => 'courier', 'courier_code' => 'gosend',
            'items' => [['product_id' => $this->coffee->id, 'qty' => 2, 'temp' => 'ice', 'sugar' => 'less']],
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

    public function test_addons_are_priced_from_the_menu(): void
    {
        $latte = $this->product('latte', 16000, ['addons' => [
            ['code' => 'extra_shot', 'name' => 'Extra shot', 'price' => 4000],
            ['code' => 'oat_milk', 'name' => 'Ganti oat milk', 'price' => 2000],
        ]]);
        $item = fn (array $addons) => ['items' => [['product_id' => $latte->id, 'qty' => 2, 'addons' => $addons]]];

        $data = $this->place($item(['oat_milk', 'extra_shot']))->assertCreated()->json('data');
        $this->assertSame(44000, $data['subtotal']);
        $this->assertSame(['Extra shot', 'Ganti oat milk'], array_column($data['items'][0]['addons'], 'name'));

        $this->place($item(['emas']))->assertJsonValidationErrors('items.0.addons');
        $this->place($item(['extra_shot', 'extra_shot']))->assertUnprocessable();
    }

    public function test_open_orders_never_share_an_amount_and_a_full_queue_is_reported(): void
    {
        for ($i = 0; $i < 99; $i++) {
            $this->place()->assertCreated();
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
        $hotOnly = $this->product('tubruk', 10000, ['temps' => ['hot']]);

        $this->place(['items' => [['product_id' => $soldOut->id, 'qty' => 1]]])->assertJsonValidationErrors('items.0.product_id');
        $this->place(['items' => [['product_id' => $hotOnly->id, 'qty' => 1, 'temp' => 'ice']]])->assertJsonValidationErrors('items.0.temp');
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

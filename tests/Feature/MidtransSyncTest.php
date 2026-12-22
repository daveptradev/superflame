<?php

namespace Tests\Feature;

use App\Mail\PaymentSuccessMail;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\MidtransGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Midtrans\Config;
use PHPUnit\Framework\Assert;
use Tests\TestCase;

class MidtransSyncTest extends TestCase
{
    use RefreshDatabase;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Mail::fake();
        config([
            'services.midtrans.production' => true,
            'services.midtrans.server_key' => 'fixture',
            'services.midtrans.notification_url' => 'https://superflame.live/midtrans/callback',
            'services.biteship.key' => 'shipping-test',
        ]);
        $this->product = Product::create(['name' => 'Sticker', 'image' => 'item.png', 'price' => 2000, 'stock' => 10]);
        $this->app->instance(MidtransGateway::class, new class extends MidtransGateway
        {
            protected function requestToken(array $params): string
            {
                Assert::assertSame('https://superflame.live/midtrans/callback', Config::$overrideNotifUrl);
                Assert::assertSame(9000, $params['transaction_details']['gross_amount']);

                return 'fake-token';
            }
        });
    }

    private function checkout(string $path = '/snap/token'): Order
    {
        $cart = [$this->product->toArray() + ['qty' => 1, 'size' => 'S']];
        $response = $this->withSession(['cart' => $cart])->post($path, [
            'email' => 'test@example.com', 'first_name' => 'Test', 'phone' => '081234567890',
            'address' => 'Test', 'province' => 'Jakarta', 'postal_code' => '12345',
            'courier' => 'jne', 'courier_service' => 'reg', 'shipping_cost' => 7000,
        ]);
        $response->assertOk()->assertSee('fake-token');
        $order = Order::latest('id')->firstOrFail();
        $this->assertTrue($order->canSyncPayment());
        $this->assertNotNull($order->payment_sync_at);
        $this->assertCount(1, $order->items);

        return $order;
    }

    private function settlement(Order $order): array
    {
        return ['order_id' => $order->midtrans_order_id, 'status_code' => '200',
            'gross_amount' => '9000.00', 'transaction_status' => 'settlement', 'currency' => 'IDR'];
    }

    public function test_both_routes_create_local_orders_and_override_only_their_own_notifications(): void
    {
        $before = Config::$overrideNotifUrl;
        $first = $this->checkout();
        $second = $this->checkout('/checkout/process');
        $this->assertNotSame($first->midtrans_order_id, $second->midtrans_order_id);
        $this->assertSame($before, Config::$overrideNotifUrl);
    }

    public function test_production_refuses_a_different_site_before_requesting_a_token(): void
    {
        config(['services.midtrans.notification_url' => 'https://other.example.com/midtrans/callback']);
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Invalid MIDTRANS_NOTIFICATION_URL');
        app(MidtransGateway::class)->token([]);
    }

    public function test_callback_first_clears_the_schedule_and_prevents_a_second_dispatch(): void
    {
        $order = $this->checkout();
        Http::fake(['https://api.biteship.com/*' => Http::response(['id' => 'SHIP'])]);
        $this->postJson('/midtrans/callback', $this->settlement($order) + [
            'signature_key' => hash('sha512', $order->midtrans_order_id.'2009000.00fixture'),
        ])->assertOk();
        $this->assertNull($order->refresh()->payment_sync_at);
        $this->assertSame('SHIP', $order->biteship_order_id);
        $this->travel(3)->minutes();
        $this->artisan('midtrans:sync')->assertSuccessful();
        Http::assertSentCount(1);
        Mail::assertSent(PaymentSuccessMail::class, 1);
        $this->assertSame(9, $this->product->fresh()->stock);
    }

    public function test_scheduler_recovers_missing_callback_and_late_webhook_does_not_duplicate_fulfilment(): void
    {
        $order = $this->checkout();
        $data = $this->settlement($order);
        Http::fake([
            "https://api.midtrans.com/v2/{$order->midtrans_order_id}/status" => Http::response($data),
            'https://api.biteship.com/*' => Http::response(['id' => 'SHIP']),
        ]);
        $this->artisan('midtrans:sync')->assertSuccessful();
        Http::assertNothingSent();
        $this->travel(3)->minutes();
        $this->artisan('midtrans:sync')->assertSuccessful();
        $this->assertSame('paid', $order->refresh()->payment_status);
        $this->assertNull($order->payment_sync_at);
        $this->assertSame('SHIP', $order->biteship_order_id);
        $this->postJson('/midtrans/callback', $data + [
            'signature_key' => hash('sha512', $order->midtrans_order_id.'2009000.00fixture'),
        ])->assertOk();
        $this->artisan('midtrans:sync')->assertSuccessful();
        Http::assertSentCount(2);
        Mail::assertSent(PaymentSuccessMail::class, 1);
        $this->assertSame(9, $this->product->fresh()->stock);
    }

    public function test_old_pending_order_requires_admin_review_before_sync(): void
    {
        $order = $this->checkout();
        $order->payment_sync_at = null;
        $order->save();
        $this->travel(3)->days();
        Http::fakeSequence()->push($this->settlement($order))->push(['id' => 'SHIP']);
        $this->artisan('midtrans:sync')->assertSuccessful();
        Http::assertNothingSent();
        $url = '/admin/orders/'.$order->id;
        $sync = $url.'/sync-payment';
        $this->actingAs(User::factory()->create())->post($sync, ['verified' => 1])->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $this->get($url, ['X-Requested-With' => 'XMLHttpRequest'])->assertSee('Sync Payment');
        $this->post($sync)->assertSessionHasErrors('verified');
        $this->post($sync, ['verified' => 1])->assertRedirect($url)->assertSessionHas('success');
        $this->assertSame('paid', $order->fresh()->payment_status);
        $this->get($url)->assertDontSee('Sync Payment');
        $this->post($sync, ['verified' => 1])->assertSessionHas('error');
        Http::assertSentCount(2);
    }

    public function test_errors_pending_and_inconsistent_responses_never_trigger_shipping(): void
    {
        $order = $this->checkout();
        $data = $this->settlement($order);
        Http::fakeSequence()->pushStatus(503)
            ->push(['order_id' => 'OTHER'] + $data)
            ->push(['gross_amount' => '2000.00'] + $data)
            ->push(['transaction_status' => 'pending'] + $data)
            ->push(['fraud_status' => 'challenge'] + $data)
            ->push(['transaction_status' => 'expire', 'status_code' => '202'] + $data);
        foreach (range(1, 6) as $attempt) {
            $this->travel(2)->minutes();
            $this->artisan('midtrans:sync')->assertSuccessful();
            $this->assertSame($attempt === 6 ? 'failed' : 'pending', $order->refresh()->payment_status);
        }
        $this->assertNull($order->payment_sync_at);
        Http::assertSentCount(6);
        Mail::assertNothingSent();
        $this->assertSame(10, $this->product->fresh()->stock);
    }
}

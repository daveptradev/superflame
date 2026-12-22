<?php

namespace Tests\Feature;

use App\Mail\PaymentSuccessMail;
use App\Mail\ShippingTrackingMail;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class BiteshipTest extends TestCase
{
    use RefreshDatabase;

    private Order $order;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.biteship.key' => 'test-key', 'services.midtrans.server_key' => 'fixture']);
        Http::preventStrayRequests();
        $this->product = Product::create(['name' => 'Tee', 'image' => 'item.png', 'price' => 50000, 'stock' => 10]);
        $this->product->sizes()->create(['size' => 'L', 'stock' => 6]);
        $this->order = Order::create(['email' => 'test@example.com', 'first_name' => 'Test', 'phone' => 'xxxx', 'address' => 'Test', 'postal_code' => '00000', 'province' => 'Test', 'courier' => 'jne', 'courier_service' => 'reg', 'midtrans_order_id' => 'LOCAL-TEST', 'total' => 100000, 'subtotal' => 100000]);
        $this->order->items()->create(['product_id' => $this->product->id, 'product_name' => 'Tee', 'image' => 'item.png', 'size' => 'L', 'price' => 50000, 'qty' => 2]);
    }

    private function notifyPayment(string $status = 'settlement')
    {
        return $this->postJson('/midtrans/callback', ['order_id' => 'LOCAL-TEST', 'status_code' => '200', 'gross_amount' => '100000.00', 'transaction_status' => $status, 'signature_key' => hash('sha512', 'LOCAL-TEST200100000.00fixture')]);
    }

    public function test_mail_failure_and_late_notifications_do_not_prevent_shipping_or_repeat_stock_changes(): void
    {
        Http::fake(['*' => Http::response(['success' => true, 'id' => 'SHIP'], 200)]);
        Mail::shouldReceive('to')->once()->andThrow(new \RuntimeException('Simulated failure'));
        foreach (['settlement', 'pending', 'cancel', 'settlement'] as $status) {
            $this->notifyPayment($status)->assertOk();
        }
        Http::assertSentCount(1);
        $this->assertSame('paid', $this->order->fresh()->payment_status);
        $this->assertSame('SHIP', $this->order->fresh()->biteship_order_id);
        $this->assertSame(8, $this->product->fresh()->stock);
        $this->assertSame(4, $this->product->sizes()->first()->stock);
    }

    public function test_retry_recovers_already_accepted_reference_after_lost_response(): void
    {
        Mail::fake();
        Http::fakeSequence()->pushStatus(503)->push(['code' => 40002060, 'success' => false, 'details' => [
            'order_id' => 'EXISTING', 'reference_id' => 'LOCAL-TEST', 'waybill_id' => 'WAYBILL',
        ]], 400);
        $this->notifyPayment()->assertOk();
        $this->notifyPayment()->assertOk();
        $this->artisan('biteship:retry')->assertSuccessful();
        Http::assertSentCount(1);
        $this->travel(61)->seconds();
        $this->artisan('biteship:retry')->assertSuccessful();
        $this->travel(1)->day();
        $this->artisan('biteship:retry')->assertSuccessful();
        Http::assertSentCount(2);
        foreach (Http::recorded() as [$request]) {
            $this->assertSame('LOCAL-TEST', $request['reference_id']);
        }
        $order = $this->order->fresh();
        $this->assertSame('EXISTING', $order->biteship_order_id);
        $this->assertSame('WAYBILL', $order->tracking_number);
        $this->assertNull($order->biteship_error);
        $this->assertNull($order->biteship_retry_at);
        Mail::assertSent(PaymentSuccessMail::class, 1);
        $this->assertSame(8, $this->product->fresh()->stock);
    }

    public function test_permanent_error_visible_and_admin_retry_requires_confirmation_and_current_attempt(): void
    {
        Mail::fake();
        Http::fakeSequence()->push(['error' => 'Postal code invalid'], 422)->push(['id' => 'SHIP']);
        $this->notifyPayment()->assertOk();
        $this->assertNull($this->order->fresh()->biteship_retry_at);
        $url = '/admin/orders/'.$this->order->id;
        $retry = $url.'/retry-biteship';
        $form = ['verified' => 1, 'attempt' => 1];
        $this->actingAs(User::factory()->create())->post($retry, $form)->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $this->get($url, ['X-Requested-With' => 'XMLHttpRequest'])->assertSee('Postal code invalid')->assertSee('Retry Biteship');
        $this->post($retry, ['attempt' => 1])->assertSessionHasErrors('verified');
        $this->post($retry, ['attempt' => 0, 'verified' => 1])->assertSessionHas('error');
        Http::assertSentCount(1);
        $this->post($retry, $form)->assertRedirect($url)->assertSessionHas('success');
        $this->post($retry, $form)->assertSessionHas('error');
        $this->get($url)->assertDontSee('Retry Biteship')->assertDontSee('Postal code invalid');
        Http::assertSentCount(2);
        $this->assertSame(8, $this->product->fresh()->stock);
        Mail::assertSent(PaymentSuccessMail::class, 1);
    }

    public function test_historical_and_delivered_orders_are_not_dispatched(): void
    {
        Http::fake();
        $this->order->update(['payment_status' => 'paid', 'status' => 'paid']);
        $this->artisan('biteship:retry')->assertSuccessful();
        $this->notifyPayment()->assertOk();
        $this->order->update(['status' => 'completed', 'shipping_status' => 'delivered']);
        $url = '/admin/orders/'.$this->order->id;
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $this->get($url)->assertDontSee('Retry Biteship');
        $this->post($url.'/retry-biteship', ['verified' => 1, 'attempt' => 0])->assertSessionHas('error');
        Http::assertNothingSent();
    }

    public function test_transient_errors_stop_after_three_retries(): void
    {
        Mail::fake();
        Http::fake(['*' => Http::response([], 429)]);
        $this->notifyPayment()->assertOk();
        foreach ([1, 5, 15] as $delay) {
            $this->assertTrue($this->order->fresh()->biteship_retry_at->isSameMinute(now()->addMinutes($delay)));
            $this->travel($delay)->minutes();
            $this->artisan('biteship:retry')->assertSuccessful();
        }
        Http::assertSentCount(4);
        $this->assertNull($this->order->fresh()->biteship_retry_at);
        $this->assertNotNull($this->order->fresh()->biteship_error);
    }

    public function test_network_timeout_is_retried_without_repeating_email(): void
    {
        Mail::fake();
        Http::fakeSequence()->pushFailedConnection()->push(['id' => 'AFTER-TIMEOUT']);
        $this->notifyPayment()->assertOk();
        $this->assertStringContainsString('Connection failed', $this->order->fresh()->biteship_error);
        $this->travel(2)->minutes();
        $this->artisan('biteship:retry')->assertSuccessful();
        $this->assertSame('AFTER-TIMEOUT', $this->order->fresh()->biteship_order_id);
        Mail::assertSent(PaymentSuccessMail::class, 1);
    }

    public function test_in_flight_attempt_cannot_be_started_by_admin_or_scheduler(): void
    {
        Http::fake();
        $this->order->forceFill(['payment_status' => 'paid', 'status' => 'paid', 'biteship_attempts' => 1, 'biteship_retry_at' => now()->addMinute()])->save();
        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->post('/admin/orders/'.$this->order->id.'/retry-biteship', ['verified' => 1, 'attempt' => 1])->assertSessionHas('error');
        $this->artisan('biteship:retry')->assertSuccessful();
        Http::assertNothingSent();
    }

    public function test_no_shipment_for_wrong_payment_amount_or_missing_config(): void
    {
        Http::fake();
        Mail::fake();
        $this->order->update(['total' => 120000]);
        $this->notifyPayment()->assertStatus(422);
        config(['services.midtrans.server_key' => null]);
        $this->notifyPayment()->assertStatus(503);
        Http::assertNothingSent();
        Mail::assertNothingSent();
        $this->assertSame('pending', $this->order->fresh()->payment_status);
    }

    private function shipment(string $status = 'confirmed', ?string $waybill = 'JO-TEST'): array
    {
        return [
            'success' => true, 'id' => 'SHIP', 'reference_id' => 'LOCAL-TEST',
            'status' => $status, 'delivery' => ['type' => 'now'],
            'courier' => ['company' => 'jnt', 'type' => 'ez', 'tracking_id' => 'INTERNAL', 'waybill_id' => $waybill],
        ];
    }

    public function test_create_maps_nested_fields_and_shows_public_waybill_in_admin_and_profile(): void
    {
        $this->freezeTime();
        Mail::fake();
        Http::fakeSequence()->push($this->shipment());
        $this->notifyPayment()->assertOk();
        $order = $this->order->refresh();
        $this->assertSame('now', $order->delivery_type);
        $this->assertSame('JO-TEST', $order->tracking_number);
        $this->assertSame('paid', $order->status);
        $this->assertTrue($order->biteship_sync_at->equalTo(now()->addMinutes(30)->startOfSecond()));
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $this->get('/admin/orders/'.$order->id)->assertOk()->assertSee('Sync Biteship')
            ->assertDontSee('Retry Biteship')->assertSee('J&T')->assertSee('EZ')->assertSee('Now')->assertSee('JO-TEST');
        $this->actingAs(User::factory()->create(['email' => $order->email]));
        $this->get('/profile')->assertOk()->assertSee('JO-TEST')->assertSee('Confirmed')->assertDontSee('INTERNAL');
        Mail::assertSent(ShippingTrackingMail::class, 1);
    }

    public function test_scheduler_waits_for_waybill_then_tracks_to_delivery_without_regression(): void
    {
        $this->freezeTime();
        Mail::fake();
        Http::fakeSequence()->push($this->shipment('confirmed', null))
            ->push($this->shipment('pickingUp'))->push($this->shipment('inTransit'))
            ->push($this->shipment('confirmed', null))->push($this->shipment('delivered'));
        $this->notifyPayment()->assertOk();
        $order = $this->order->refresh();
        $this->assertNull($order->tracking_number);
        Mail::assertNotSent(ShippingTrackingMail::class);
        foreach ([[5, 'picking_up', 'paid'], [30, 'in_transit', 'shipped'], [60, 'in_transit', 'shipped'], [60, 'delivered', 'completed']] as [$minutes, $shipping, $stage]) {
            $this->assertTrue($order->biteship_sync_at->equalTo(now()->addMinutes($minutes)->startOfSecond()));
            $this->travel($minutes)->minutes();
            $this->artisan('biteship:sync')->assertSuccessful();
            $this->assertSame($shipping, $order->refresh()->shipping_status);
            $this->assertSame($stage, $order->status);
            $this->assertSame('JO-TEST', $order->tracking_number);
        }
        $this->assertNull($order->biteship_sync_at);
        $this->travel(2)->days();
        $this->artisan('biteship:sync')->assertSuccessful();
        Http::assertSentCount(5);
        Mail::assertSent(ShippingTrackingMail::class, 1);
    }

    public function test_existing_order_sync_is_admin_only_and_never_creates_another_shipment(): void
    {
        Mail::fake();
        Http::fakeSequence()->push(['id' => 'OTHER'] + $this->shipment())
            ->push(['reference_id' => 'OTHER'] + $this->shipment())
            ->push($this->shipment())->push($this->shipment('cancelled'));
        $this->order->update(['status' => 'paid', 'payment_status' => 'paid', 'biteship_order_id' => 'SHIP']);
        $url = '/admin/orders/'.$this->order->id.'/sync-biteship';
        $this->actingAs(User::factory()->create())->post($url)->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $this->post($url)->assertSessionHas('error');
        $this->post($url)->assertSessionHas('error');
        $this->assertNull($this->order->refresh()->tracking_number);
        $this->post($url)->assertSessionHas('success');
        $this->assertSame('JO-TEST', $this->order->refresh()->tracking_number);
        $this->assertSame('now', $this->order->delivery_type);
        $this->post($url)->assertSessionHas('success');
        $this->assertNull($this->order->refresh()->biteship_sync_at);
        $this->assertSame('paid', $this->order->payment_status);
        $this->assertSame('cancelled', $this->order->shipping_status);
        $this->assertSame(10, $this->product->fresh()->stock);
        Http::assertSentCount(4);
        foreach (Http::recorded() as [$request]) {
            $this->assertSame('GET', $request->method());
            $this->assertSame('https://api.biteship.com/v1/orders/SHIP', $request->url());
        }
        Mail::assertSent(ShippingTrackingMail::class, 1);
    }

    public function test_tracking_mail_failure_never_causes_shipping_to_be_recreated(): void
    {
        Http::fakeSequence()->push($this->shipment())->push($this->shipment());
        $mailer = Mail::getFacadeRoot();
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('Mail unavailable'));
        $this->notifyPayment()->assertOk();
        $this->assertSame('SHIP', $this->order->refresh()->biteship_order_id);
        $this->assertFalse((bool) $this->order->tracking_email_sent);
        $this->assertNull($this->order->biteship_retry_at);
        $this->travel(31)->minutes();
        $this->artisan('biteship:retry')->assertSuccessful();
        Http::assertSentCount(1);
        Mail::swap($mailer);
        Mail::fake();
        $this->artisan('biteship:sync')->assertSuccessful();
        Mail::assertSent(ShippingTrackingMail::class, 1);
        $this->assertTrue((bool) $this->order->refresh()->tracking_email_sent);
    }

    public function test_webhooks_only_schedule_verified_lookup_and_failed_lookup_retries(): void
    {
        Mail::fake();
        Http::fakeSequence()->pushStatus(503)->push($this->shipment('picked'));
        $this->order->update(['payment_status' => 'paid', 'status' => 'paid', 'biteship_order_id' => 'SHIP']);
        $this->post('/api/biteship/webhook')->assertNoContent();
        foreach (['order.waybill_id', 'order.status', 'order.status'] as $event) {
            $this->postJson('/api/biteship/webhook', [
                'event' => $event, 'order_id' => 'SHIP', 'courier_waybill_id' => 'UNVERIFIED',
            ])->assertNoContent();
        }
        $this->assertNull($this->order->refresh()->tracking_number);
        $this->artisan('biteship:sync')->assertSuccessful();
        $this->assertNotNull($this->order->refresh()->biteship_error);
        $this->artisan('biteship:retry')->assertSuccessful();
        Http::assertSentCount(1);
        $this->travel(6)->minutes();
        $this->artisan('biteship:sync')->assertSuccessful();
        $this->assertSame('JO-TEST', $this->order->refresh()->tracking_number);
        $this->assertNull($this->order->biteship_error);
        $this->assertSame('shipped', $this->order->status);
        Mail::assertSent(ShippingTrackingMail::class, 1);
    }
}

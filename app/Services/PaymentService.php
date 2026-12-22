<?php

namespace App\Services;

use App\Mail\PaymentSuccessMail;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductSize;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

use function Illuminate\Support\defer;

class PaymentService
{
    public function __construct(private MidtransGateway $gateway, private BiteshipService $shipping) {}

    public function sync(Order $order): string
    {
        if ($order->canSyncPayment()) {
            $data = $this->gateway->status($order->midtrans_order_id);
            $this->apply($data, $order->id);
        }

        return $order->refresh()->payment_status;
    }

    // Both signed notifications and authenticated status lookups use the same locked transition.
    public function apply(array $data, ?int $expectedId = null): void
    {
        $paid = DB::transaction(function () use ($data, $expectedId) {
            $order = Order::where('midtrans_order_id', $data['order_id'])->lockForUpdate()->firstOrFail();
            abort_unless($order->midtrans_order_id === $data['order_id'], 422);
            if ($expectedId !== null && ($order->id !== $expectedId || ! $order->canSyncPayment())) {
                return null;
            }
            abort_unless((float) $data['gross_amount'] === (float) $order->total, 422);
            if ($order->payment_status === 'paid') {
                return null;
            }

            $status = $data['transaction_status'];
            if (in_array($status, ['deny', 'expire', 'cancel'], true)) {
                $order->payment_sync_at = null;
                $order->update(['payment_status' => 'failed', 'status' => 'cancelled']);

                return null;
            }
            if (! in_array($status, ['capture', 'settlement'], true)
                || ($status === 'capture' && ($data['fraud_status'] ?? null) !== 'accept')) {
                return null;
            }

            abort_unless((string) ($data['status_code'] ?? '') === '200'
                && ($data['fraud_status'] ?? 'accept') === 'accept', 422);
            $order->payment_sync_at = null;
            $order->payment_status = 'paid';
            if (! in_array($order->status, ['shipped', 'completed'], true)) {
                $order->status = 'paid';
            }
            // Persist dispatch intent atomically with payment and stock.
            if ($order->needsShipment()) {
                $order->biteship_retry_at = now();
            }
            $order->save();
            foreach ($order->items()->orderBy('product_id')->get() as $item) {
                $size = ProductSize::where('product_id', $item->product_id)
                    ->where('size', $item->size)->lockForUpdate()->first();
                $product = Product::lockForUpdate()->find($item->product_id);
                foreach (array_filter([$size, $product]) as $inventory) {
                    $inventory->update(['stock' => max(0, $inventory->stock - $item->qty)]);
                }
            }

            return $order;
        }, 3);

        if (! $paid) {
            return;
        }

        $dispatch = function () use ($paid) {
            try {
                $this->shipping->attempt($paid->id);
            } catch (\Throwable $e) {
                logger()->error('Shipment dispatch interrupted', ['order_id' => $paid->id, 'exception' => $e::class]);
            }
        };
        $email = function () use ($paid) {
            try {
                Mail::to($paid->email)->send(new PaymentSuccessMail($paid));
            } catch (\Throwable $e) {
                logger()->error('Payment email failed', ['order_id' => $paid->id, 'exception' => $e::class]);
            }
        };

        if ($expectedId === null) {
            defer($dispatch);
            defer($email);
        } else {
            $dispatch();
            $email();
        }
    }
}

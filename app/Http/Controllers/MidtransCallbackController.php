<?php

namespace App\Http\Controllers;

use App\Mail\PaymentSuccessMail;
use App\Mail\ShippingTrackingMail;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductSize;
use App\Services\BiteshipService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

use function Illuminate\Support\defer;

class MidtransCallbackController extends Controller
{
    public function handle(Request $request, BiteshipService $shipping)
    {
        $data = $request->validate([
            'order_id' => 'required|string',
            'status_code' => 'required',
            'gross_amount' => 'required|numeric',
            'signature_key' => 'required|string',
            'transaction_status' => 'required|string',
        ]);
        $key = config('services.midtrans.server_key');
        abort_unless(filled($key), 503);
        $signature = hash('sha512', $data['order_id'].$data['status_code'].$data['gross_amount'].$key);
        abort_unless(hash_equals($signature, $data['signature_key']), 403);

        $paid = DB::transaction(function () use ($data, $request) {
            $order = Order::where('midtrans_order_id', $data['order_id'])->lockForUpdate()->firstOrFail();
            abort_unless((float) $data['gross_amount'] === (float) $order->total, 422);
            if ($order->payment_status === 'paid') {
                return null;
            }

            $status = $data['transaction_status'];
            if (in_array($status, ['deny', 'expire', 'cancel'], true)) {
                $order->update(['payment_status' => 'failed', 'status' => 'cancelled']);

                return null;
            }
            if (! in_array($status, ['capture', 'settlement'], true)
                || ($status === 'capture' && $request->fraud_status !== 'accept')) {
                return null;
            }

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

        if ($paid) {
            defer(fn () => $shipping->attempt($paid->id));
            defer(function () use ($paid) {
                try {
                    Mail::to($paid->email)->send(new PaymentSuccessMail($paid));
                } catch (\Throwable $e) {
                    \Log::error('Payment email failed', ['order_id' => $paid->id, 'exception' => $e::class]);
                }
            });
        }

        return response()->json(['success' => true]);
    }

    public function biteshipWebhook(Request $request)
    {
        $request->validate(['order_id' => 'required|string', 'status' => 'required|string']);

        $biteshipOrderId =
            $request->order_id;

        $status =
            strtolower($request->status);

        $trackingNumber =
            $request->courier_waybill_id
            ?? $request->courier_tracking_id
            ?? null;

        $order = Order::where(
            'biteship_order_id',
            $biteshipOrderId
        )->first();

        if (! $order) {

            return response('ok', 200);
        }

        $order->update([

            'shipping_status' => $status,

            'tracking_number' => $trackingNumber
                ?? $order->tracking_number,
        ]);

        if ($status === 'delivered') {
            $order->update(['status' => 'completed']);
        }

        if ($trackingNumber && ! $order->tracking_email_sent) {
            defer(function () use ($order) {
                $current = $order->fresh();
                if ($current && ! $current->tracking_email_sent) {
                    Mail::to($current->email)->send(new ShippingTrackingMail($current));
                    $current->update(['tracking_email_sent' => true]);
                }
            });
        }

        return response('ok', 200);
    }
}

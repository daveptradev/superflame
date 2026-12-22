<?php

namespace App\Http\Controllers;

use App\Mail\ShippingTrackingMail;
use App\Models\Order;
use App\Services\PaymentService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;

use function Illuminate\Support\defer;

class MidtransCallbackController extends Controller
{
    public function handle(Request $request, PaymentService $payments)
    {
        $data = $request->validate([
            'order_id' => 'required|string',
            'status_code' => 'required|digits:3',
            'currency' => 'sometimes|in:IDR',
            'gross_amount' => 'required|numeric',
            'signature_key' => 'required|string',
            'transaction_status' => 'required|string',
            'fraud_status' => 'sometimes|string',
        ]);
        $key = config('services.midtrans.server_key');
        abort_unless(filled($key), 503);
        $signature = hash('sha512', $data['order_id'].$data['status_code'].$data['gross_amount'].$key);
        abort_unless(hash_equals($signature, $data['signature_key']), 403);

        $payments->apply($data);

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

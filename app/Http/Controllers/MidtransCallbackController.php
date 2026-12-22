<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Services\BiteshipSyncService;
use App\Services\PaymentService;
use Illuminate\Http\Request;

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
        // Biteship sends an empty verification POST when registering the endpoint.
        if (blank($request->getContent())) {
            return response()->noContent();
        }

        // Treat both status and waybill notifications as hints only. Never trust a
        // public webhook to set the waybill, complete an order or trigger an email.
        $id = $request->input('order_id') ?? $request->input('data.order_id');
        if (is_string($id) && filled($id) && strlen($id) <= 255) {
            Order::where('biteship_order_id', $id)
                ->where('payment_status', 'paid')
                ->whereIn('status', ['pending', 'paid', 'shipped'])
                ->where(fn ($query) => $query->whereNull('shipping_status')->orWhereNotIn('shipping_status', BiteshipSyncService::STOP))
                ->where(fn ($query) => $query->whereNull('biteship_sync_at')->orWhere('biteship_sync_at', '>', now()))
                ->update(['biteship_sync_at' => now()]);
        }

        return response()->noContent();
    }
}

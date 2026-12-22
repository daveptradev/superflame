<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\OrderItem;
use App\Services\MidtransGateway;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PaymentController extends Controller
{
    public function checkout(Request $request, MidtransGateway $gateway)
    {
        $request->validate([
            'email' => 'required|email',
            'first_name' => 'required',
            'phone' => 'required',
            'address' => 'required',
            'province' => 'required|string',
            'postal_code' => 'required',
            'courier' => 'required|string',
            'courier_service' => 'required|string',
        ]);
        $cart = session()->get('direct_checkout');
        if (! $cart) {
            $cart = session()->get('cart', []);
        }
        if (empty($cart)) {
            return response()->json([
                'message' => 'Data produk tidak ditemukan (Keranjang Kosong)',
            ], 400);
        }
        $subtotal = 0;
        $item_details = [];
        foreach ($cart as $item) {
            $price = (int) $item['price'];
            $qty = (int) $item['qty'];
            $subtotal += $price * $qty;
            $item_details[] = [
                'id' => $item['id'] ?? uniqid(),
                'price' => $price,
                'quantity' => $qty,
                'name' => substr($item['name'], 0, 50),
            ];
        }
        $shipping_cost = (int) $request->shipping_cost;
        if ($shipping_cost <= 0) {
            return response()->json([
                'message' => 'Harap pilih kurir pengiriman',
            ], 400);
        }
        $item_details[] = [
            'id' => 'SHIPPING',
            'price' => $shipping_cost,
            'quantity' => 1,
            'name' => 'Shipping Cost',
        ];
        $gross_amount = $subtotal + $shipping_cost;
        $midtransOrderId = 'SFLAME-'.strtoupper(Str::random(10));
        $order = DB::transaction(function () use ($request, $shipping_cost, $subtotal, $gross_amount, $midtransOrderId, $cart) {
            $order = Order::create([
                'user_id' => auth()->id(),
                'email' => $request->email,
                'first_name' => $request->first_name,
                'last_name' => $request->last_name,
                'phone' => $request->phone,
                'address' => $request->address,
                'province' => $request->province,
                'postal_code' => $request->postal_code,
                'shipping_cost' => $shipping_cost,
                'courier' => $request->courier,
                'courier_service' => $request->courier_service,
                'delivery_type' => $request->delivery_type,
                'subtotal' => $subtotal,
                'total' => $gross_amount,
                'payment_status' => 'pending',
                'status' => 'pending',
                'midtrans_order_id' => $midtransOrderId,
            ]);
            foreach ($cart as $item) {
                OrderItem::create([
                    'order_id' => $order->id,
                    'product_id' => $item['id'] ?? null,
                    'product_name' => $item['name'],
                    'image' => $item['image'],
                    'size' => $item['size'],
                    'price' => $item['price'],
                    'qty' => $item['qty'],
                ]);
            }

            return $order;
        });
        $params = [
            'transaction_details' => [
                'order_id' => $midtransOrderId,
                'gross_amount' => $gross_amount,
            ],
            'item_details' => $item_details,
            'customer_details' => [
                'first_name' => $request->first_name,
                'last_name' => $request->last_name,
                'email' => $request->email,
                'phone' => $request->phone,
            ],
        ];
        try {
            $snapToken = $gateway->token($params);
        } catch (\Exception $e) {
            logger()->error('Snap token unavailable', ['order_id' => $order->id, 'exception' => $e::class]);

            return response()->json(['message' => 'Pembayaran belum tersedia. Silakan coba lagi.'], 502);
        }

        Order::whereKey($order->id)->where('payment_status', 'pending')
            ->update(['payment_sync_at' => now()->addMinutes(2)]);

        return $request->routeIs('snap.token')
            ? response()->json(compact('snapToken'))
            : view('payment', ['snapToken' => $snapToken, 'order_id' => $midtransOrderId]);
    }

    public function success()
    {
        session()->forget(['direct_checkout', 'cart']);

        return view('success');
    }
}

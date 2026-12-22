<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\BiteshipService;
use App\Services\BiteshipSyncService;
use App\Services\PaymentService;
use Illuminate\Http\Request;

class OrderController extends Controller
{
    public function index(Request $request)
    {
        $request->validate([
            'q' => 'nullable|string|max:100',
            'payment' => 'nullable|string|max:100',
            'stage' => 'nullable|string|max:100',
        ]);

        $query = Order::query();
        $counts = (clone $query)->selectRaw('status, COUNT(*) as amount')->groupBy('status')->pluck('amount', 'status');
        $payments = (clone $query)->distinct()->pluck('payment_status');
        $stages = collect(['pending', 'paid', 'shipped', 'completed', 'cancelled'])->merge($counts->keys())->unique();

        foreach (['stage' => 'status', 'payment' => 'payment_status'] as $key => $column) {
            if ($request->filled($key)) {
                $query->where($column, $request->input($key));
            }
        }
        if ($request->filled('q')) {
            foreach (preg_split('/\s+/', trim($request->input('q'))) as $word) {
                $query->where(function ($q) use ($word) {
                    foreach (['first_name', 'last_name', 'email', 'midtrans_order_id'] as $field) {
                        $q->orWhere($field, 'like', "%$word%");
                    }
                    if (ctype_digit(ltrim($word, '#'))) {
                        $q->orWhere('id', (int) ltrim($word, '#'));
                    }
                });
            }
        }
        match ($request->input('sort')) {
            'total' => $query->orderByDesc('total'),
            'oldest' => $query->oldest()->orderBy('id'),
            default => $query->latest(),
        };
        $orders = $query->orderByDesc('id')->paginate(8)->withQueryString();

        return view('admin.orders.index', compact('orders', 'counts', 'payments', 'stages'));
    }

    public function show(Request $request, Order $order)
    {
        $order->load('items');

        return view($request->ajax() ? 'admin.orders.detail' : 'admin.orders.show', compact('order'));
    }

    public function syncPayment(Request $request, Order $order, PaymentService $payments)
    {
        $redirect = redirect()->route('orders.show', $order);
        if (! $order->canSyncPayment()) {
            return $redirect->with('error', 'Only pending Superflame payments can be synced.');
        }
        $request->validate(['verified' => 'accepted']);
        try {
            $status = $payments->sync($order);
        } catch (\Throwable $e) {
            logger()->warning('Manual payment sync failed', ['order_id' => $order->id, 'exception' => $e::class]);

            return $redirect->with('error', 'Could not verify this payment with Midtrans. Check the transaction before retrying.');
        }

        return $redirect->with('success', match ($status) {
            'paid' => 'Midtrans confirmed payment. Check shipping below.',
            'failed' => 'Midtrans reported a failed or cancelled payment.',
            default => 'Midtrans has not confirmed payment yet.',
        });
    }

    public function syncBiteship(Order $order, BiteshipSyncService $sync)
    {
        try {
            $ok = $sync->sync($order);
        } catch (\Throwable $e) {
            logger()->warning('Biteship sync failed', ['order_id' => $order->id, 'exception' => $e::class]);
            $ok = false;
        }

        return redirect()->route('orders.show', $order)->with(
            $ok ? 'success' : 'error',
            $ok ? 'Shipment details refreshed from Biteship.' : 'Could not verify the shipment with Biteship. No new shipment was requested.'
        );
    }

    public function retryBiteship(Request $request, Order $order, BiteshipService $shipping)
    {
        $request->validate(['attempt' => 'required|integer|min:0', 'verified' => 'accepted']);
        $ok = $shipping->attempt($order->id, $request->integer('attempt'));

        return redirect()->route('orders.show', $order)->with(
            $ok ? 'success' : 'error',
            $ok ? 'Biteship shipment confirmed.' : 'Shipment not created by this request. Check the shipping details below.'
        );
    }

    public function update(Request $request, Order $order)
    {
        $order->update($request->validate(['status' => 'required|in:pending,paid,shipped,completed,cancelled']));

        return back()->with('success', 'Order updated successfully');
    }
}

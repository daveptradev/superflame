<?php

use App\Models\Order;
use App\Services\BiteshipService;
use App\Services\BiteshipSyncService;
use App\Services\PaymentService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('biteship:retry', function (BiteshipService $shipping) {
    // Only process explicit intents. Historical paid orders may have been shipped manually.
    $ids = Order::where('payment_status', 'paid')
        ->whereIn('status', ['paid', 'pending'])
        ->whereNotNull('midtrans_order_id')->where('midtrans_order_id', '!=', '')
        ->where(fn ($q) => $q->whereNull('biteship_order_id')->orWhere('biteship_order_id', ''))
        ->where(fn ($q) => $q->whereNull('tracking_number')->orWhere('tracking_number', ''))
        ->where(fn ($query) => $query->whereNull('shipping_status')->orWhereIn('shipping_status', ['pending', '']))
        ->where('biteship_retry_at', '<=', now())
        ->orderBy('biteship_retry_at')->limit(20)->pluck('id');
    foreach ($ids as $id) {
        try {
            $shipping->attempt($id);
        } catch (Throwable $error) {
            report($error);
        }
    }
})->purpose('Retry due Biteship orders');

Schedule::command('biteship:retry')->everyMinute()->withoutOverlapping(5);

Artisan::command('midtrans:sync', function (PaymentService $payments) {
    // Only new tokenized orders opt in. Historical orders require manual review.
    $due = Order::where('payment_status', 'pending')->where('status', 'pending')
        ->where('midtrans_order_id', 'like', 'SFLAME-%')
        ->where('payment_sync_at', '<=', now())
        ->orderBy('payment_sync_at')->limit(20)->get();

    foreach ($due as $order) {
        $age = $order->created_at->diffInMinutes(now());
        if ($age >= 2880) {
            Order::whereKey($order->id)->update(['payment_sync_at' => null]);

            continue;
        }
        $delay = match (true) {
            $age < 15 => 2,
            $age < 60 => 10,
            default => 60,
        };
        // Reserve this check before HTTP so a timeout cannot starve later orders.
        $claimed = Order::whereKey($order->id)->where('payment_status', 'pending')
            ->where('status', 'pending')->where('payment_sync_at', '<=', now())
            ->update(['payment_sync_at' => now()->addMinutes($delay)->min($order->created_at->copy()->addDays(2))]);
        if (! $claimed) {
            continue;
        }
        try {
            $payments->sync($order);
        } catch (Throwable $error) {
            logger()->warning('Automatic payment sync failed', ['order_id' => $order->id, 'exception' => $error::class]);
        }
    }
})->purpose('Check pending Superflame payments with Midtrans');

Schedule::command('midtrans:sync')->everyMinute()->withoutOverlapping(10);

Artisan::command('biteship:sync', function (BiteshipSyncService $sync) {
    $orders = Order::where('biteship_sync_at', '<=', now())
        ->whereNotNull('biteship_order_id')->where('biteship_order_id', '!=', '')
        ->where('payment_status', 'paid')->whereIn('status', ['pending', 'paid', 'shipped'])
        ->orderBy('biteship_sync_at')->limit(20)->get();

    foreach ($orders as $order) {
        // Leave a retry scheduled even if the worker exits during the GET.
        $claimed = Order::whereKey($order->id)->where('biteship_sync_at', '<=', now())
            ->update(['biteship_sync_at' => now()->addMinutes(5)]);
        if (! $claimed) {
            continue;
        }
        try {
            if ($sync->sync($order)) {
                continue;
            }
        } catch (Throwable $e) {
            logger()->warning('Biteship sync failed', ['order_id' => $order->id, 'exception' => $e::class]);
        }

        Order::whereKey($order->id)->where('biteship_order_id', $order->biteship_order_id)
            ->whereNotNull('biteship_sync_at')
            ->update(['biteship_error' => 'Unable to verify shipment details. Automatic sync will retry.']);
    }
})->purpose('Refresh existing Biteship shipments without creating orders');

Schedule::command('biteship:sync')->everyMinute()->withoutOverlapping(10);

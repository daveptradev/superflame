<?php

use App\Models\Order;
use App\Services\BiteshipService;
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

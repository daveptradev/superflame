<?php

namespace App\Services;

use App\Mail\ShippingTrackingMail;
use App\Models\Order;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

class BiteshipSyncService
{
    private const PROGRESS = [
        'confirmed' => 1, 'allocated' => 2, 'picking_up' => 3,
        'picked' => 4, 'in_transit' => 5, 'dropping_off' => 6,
        'return_in_transit' => 7, 'delivered' => 8,
    ];

    public const STOP = ['delivered', 'cancelled', 'canceled', 'returned', 'disposed', 'rejected', 'courier_not_found'];

    public function sync(Order $order): bool
    {
        $id = $order->biteship_order_id;
        $key = config('services.biteship.key');
        if (blank($id) || blank($key)) {
            return false;
        }

        return (bool) Cache::lock('biteship-sync:'.$order->id, 60)->get(
            fn () => $this->retrieve($order, $id, $key)
        );
    }

    private function retrieve(Order $order, string $id, string $key): bool
    {
        // Never POST or retry creation when refreshing a known shipment.
        $response = Http::withHeaders(['Authorization' => $key])->acceptJson()
            ->withoutRedirecting()->connectTimeout(3)->timeout(8)
            ->get('https://api.biteship.com/v1/orders/'.rawurlencode($id));
        $data = $response->json();
        if (! $response->ok() || ($data['success'] ?? true) !== true
            || ($data['id'] ?? null) !== $id || ! is_string($data['status'] ?? null)
            || blank($data['status']) || ! is_array($data['courier'] ?? null)
            || (filled($data['reference_id'] ?? null) && $data['reference_id'] !== $order->midtrans_order_id)) {
            return false;
        }

        return $this->saveShipment($order, $data);
    }

    // A creation response must match the active attempt; a GET must match the stored ID.
    public function saveShipment(Order $snapshot, array $data, bool $creating = false): bool
    {
        $order = DB::transaction(function () use ($snapshot, $data, $creating) {
            $order = Order::lockForUpdate()->findOrFail($snapshot->id);
            if ($creating) {
                if (filled($order->biteship_order_id) || $order->biteship_attempts !== $snapshot->biteship_attempts) {
                    return null;
                }
                $order->biteship_order_id = $data['id'];
                $order->biteship_retry_at = null;
                $order->delivery_type = $order->delivery_type ?: 'now';
            } elseif ($order->biteship_order_id !== $data['id']) {
                return null;
            }

            foreach ([
                'delivery.type' => 'delivery_type',
                'courier.company' => 'courier',
                'courier.type' => 'courier_service',
                'courier.waybill_id' => 'tracking_number',
            ] as $path => $column) {
                $value = data_get($data, $path);
                if ((is_string($value) || is_int($value)) && filled($value)) {
                    $order->$column = trim((string) $value);
                }
            }

            $old = Str::snake($order->shipping_status ?? '');
            $status = is_string($data['status'] ?? null) ? Str::snake($data['status']) : 'waiting_pickup';
            if (in_array($old, self::STOP, true)
                || (isset(self::PROGRESS[$old], self::PROGRESS[$status]) && self::PROGRESS[$status] < self::PROGRESS[$old])) {
                $status = $old;
            }
            $order->shipping_status = $status;
            $order->biteship_error = null;
            if ($order->payment_status === 'paid' && ! in_array($order->status, ['completed', 'cancelled'], true)) {
                if ($status === 'delivered') {
                    $order->status = 'completed';
                } elseif ((self::PROGRESS[$status] ?? 0) >= self::PROGRESS['picked']) {
                    $order->status = 'shipped';
                } elseif ($order->status === 'pending' && isset(self::PROGRESS[$status])) {
                    $order->status = 'paid';
                }
            }

            $minutes = match (true) {
                in_array($status, self::STOP, true), in_array($order->status, ['cancelled', 'completed'], true) => null,
                blank($order->tracking_number) => 5,
                $order->status === 'shipped' => 60,
                default => 30,
            };
            $order->biteship_sync_at = $minutes ? now()->addMinutes($minutes) : null;
            $order->save();

            return $order;
        }, 3);

        if (! $order) {
            return false;
        }
        $this->notifyTracking($order);

        return true;
    }

    private function notifyTracking(Order $order): void
    {
        if (blank($order->tracking_number) || $order->tracking_email_sent || $order->payment_status !== 'paid'
            || in_array($order->status, ['completed', 'cancelled'], true)
            || in_array($order->shipping_status, self::STOP, true)) {
            return;
        }

        try {
            Cache::lock('tracking-mail:'.$order->id, 120)->get(function () use ($order) {
                $order->refresh();
                if (! $order->tracking_email_sent) {
                    Mail::to($order->email)->send(new ShippingTrackingMail($order));
                    $order->update(['tracking_email_sent' => true]);
                }
            });
        } catch (\Throwable $e) {
            logger()->warning('Tracking email failed', ['order_id' => $order->id, 'exception' => $e::class]);
        }
    }
}

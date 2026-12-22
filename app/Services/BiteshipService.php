<?php

namespace App\Services;

use App\Models\Order;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class BiteshipService
{
    public function __construct(private BiteshipSyncService $sync) {}

    private const DELAYS = [1, 5, 15];

    public function attempt(int $id, ?int $manualAttempt = null): bool
    {
        // Reserve before HTTP. A crashed process can be recovered after the lease.
        $order = DB::transaction(function () use ($id, $manualAttempt) {
            $order = Order::lockForUpdate()->find($id);
            if (! $order || ! $order->needsShipment()) {
                return null;
            }
            if ($manualAttempt === null) {
                if (! $order->biteship_retry_at || $order->biteship_retry_at->isFuture()) {
                    return null;
                }
                if ($order->biteship_attempts > count(self::DELAYS)) {
                    $order->biteship_retry_at = null;
                    $order->biteship_error = 'Previous attempt interrupted. Check Biteship before retrying.';
                    $order->save();

                    return null;
                }
            } elseif ($manualAttempt !== $order->biteship_attempts ||
                ($order->biteship_retry_at?->isFuture() && ! $order->biteship_error)) {
                return null;
            }
            $order->biteship_attempts++;
            $order->biteship_error = null;
            $order->biteship_retry_at = now()->addMinutes(2);
            $order->save();

            return $order;
        });

        if (! $order) {
            return false;
        }

        $key = config('services.biteship.key');
        if (blank($key)) {
            return $this->failed($order, 'Biteship API key is missing.', false);
        }
        if (! $order->courier || ! $order->courier_service || ! $order->postal_code || $order->items->isEmpty()) {
            return $this->failed($order, 'Check courier, service, postal code and items.', false);
        }

        try {
            $response = Http::withHeaders(['Authorization' => $key])
                ->withoutRedirecting()->connectTimeout(3)->timeout(8)
                ->post('https://api.biteship.com/v1/orders', $this->payload($order));
        } catch (ConnectionException $e) {
            return $this->failed($order, 'Connection failed. Shipment not confirmed.', true);
        }

        $data = $response->json();
        $duplicate = (string) ($data['code'] ?? '') === '40002060';
        if ($duplicate) {
            // Biteship returns the existing order for a previously accepted reference.
            $shipment = $data['details'] ?? [];
            if (($shipment['reference_id'] ?? null) !== $order->midtrans_order_id) {
                return $this->failed($order, 'Duplicate reference. Verify the order in Biteship.', false);
            }
        } elseif (! $response->successful() || ($data['success'] ?? true) !== true) {
            $status = $response->status();
            $message = $data['error'] ?? $data['message'] ?? null;
            $message = is_string($message) && ! str_contains($message, $key) ? $message : 'Request rejected';

            return $this->failed($order, "HTTP $status · ".$message,
                $response->serverError() || in_array($status, [408, 429], true));
        } else {
            $shipment = $data;
        }

        $shipmentId = $duplicate ? ($shipment['order_id'] ?? null) : ($shipment['id'] ?? $shipment['order_id'] ?? null);
        if (filled($shipment['reference_id'] ?? null) && $shipment['reference_id'] !== $order->midtrans_order_id) {
            return $this->failed($order, 'Unexpected shipment reference. Check Biteship before retrying.', false);
        }
        if (! is_string($shipmentId) || blank($shipmentId)) {
            return $this->failed($order, 'Biteship did not return an order ID. Verify the reference.', ! $duplicate);
        }
        if ($duplicate) {
            $shipment = [
                'status' => 'created',
                'courier' => ['waybill_id' => $shipment['waybill_id'] ?? null],
            ];
        }
        $shipment['id'] = $shipmentId;

        return $this->sync->saveShipment($order, $shipment, true);
    }

    private function finish(Order $order, array $values): bool
    {
        return Order::whereKey($order->id)->where('biteship_attempts', $order->biteship_attempts)
            ->where(fn ($q) => $q->whereNull('biteship_order_id')->orWhere('biteship_order_id', ''))->update($values) === 1;
    }

    private function failed(Order $order, string $message, bool $temporary): bool
    {
        $delay = self::DELAYS[$order->biteship_attempts - 1] ?? null;
        $this->finish($order, [
            'biteship_error' => mb_substr($message, 0, 250),
            'biteship_retry_at' => $temporary && $delay ? now()->addMinutes($delay) : null,
        ]);
        Log::warning('Biteship order not confirmed', ['order_id' => $order->id, 'attempt' => $order->biteship_attempts]);

        return false;
    }

    private function payload(Order $order): array
    {
        $items = [];

        foreach ($order->items as $item) {

            $items[] = [
                'name' => $item->product_name,
                'description' => "Size: {$item->size}",
                'value' => (int) $item->price,
                'quantity' => (int) $item->qty,
                'weight' => 1000,
            ];
        }

        return [

            // SHIPPER
            'shipper_contact_name' => 'SUPERFLAME',
            'shipper_contact_phone' => '085353910413',

            'shipper_organization' => 'SUPERFLAME',

            // PICKUP
            'origin_contact_name' => 'SUPERFLAME',
            'origin_contact_phone' => '085353910413',
            'origin_address' => 'Jl. Gebang Lama E No.30 blok e, Jetis, Wedomartani, Kec. Ngemplak, Kabupaten Sleman, Daerah Istimewa Yogyakarta 55584',
            'origin_postal_code' => 55584,

            // CUSTOMER
            'destination_contact_name' => $order->first_name.' '.$order->last_name,

            'destination_contact_phone' => $order->phone,

            'destination_address' => $order->address,

            'destination_postal_code' => $order->postal_code,

            // COURIER
            'courier_company' => strtolower($order->courier),

            'courier_type' => strtolower($order->courier_service),

            'delivery_type' => 'now',

            // ITEMS
            'items' => $items,

            // REFERENCE
            'reference_id' => $order->midtrans_order_id,
        ];
    }
}

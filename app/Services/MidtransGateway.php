<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Midtrans\Config;
use Midtrans\Snap;
use RuntimeException;

class MidtransGateway
{
    public function token(array $params): string
    {
        $url = config('services.midtrans.notification_url');
        $production = config('services.midtrans.production');
        if (! filter_var($url, FILTER_VALIDATE_URL) || ! str_starts_with($url, 'https://')
            || str_contains($url, ',') || parse_url($url, PHP_URL_PATH) !== '/midtrans/callback'
            || ($production && $url !== 'https://superflame.live/midtrans/callback')) {
            throw new RuntimeException('Invalid MIDTRANS_NOTIFICATION_URL');
        }

        Config::$serverKey = $this->key();
        Config::$isProduction = $production;
        Config::$isSanitized = true;
        Config::$is3ds = true;
        // The PHP SDK appends notification headers to static cURL options.
        $options = Config::$curlOptions;
        $previous = Config::$overrideNotifUrl;
        try {
            Config::$overrideNotifUrl = $url;

            return $this->requestToken($params);
        } finally {
            Config::$overrideNotifUrl = $previous;
            Config::$curlOptions = $options;
        }
    }

    protected function requestToken(array $params): string
    {
        return Snap::getSnapToken($params);
    }

    public function status(string $id): array
    {
        $host = config('services.midtrans.production') ? 'api.midtrans.com' : 'api.sandbox.midtrans.com';
        $response = Http::acceptJson()->withBasicAuth($this->key(), '')
            ->withoutRedirecting()->connectTimeout(3)->timeout(8)
            ->get("https://{$host}/v2/".rawurlencode($id).'/status');
        $data = $response->json();
        if (! $response->ok() || ($data['order_id'] ?? null) !== $id
            || ! is_numeric($data['gross_amount'] ?? null)
            || ! is_string($data['transaction_status'] ?? null)
            || ($data['currency'] ?? 'IDR') !== 'IDR') {
            throw new RuntimeException('Midtrans status unavailable or mismatched');
        }

        return $data;
    }

    private function key(): string
    {
        $key = config('services.midtrans.server_key');
        if (blank($key)) {
            throw new RuntimeException('Missing Midtrans server key');
        }

        return $key;
    }
}

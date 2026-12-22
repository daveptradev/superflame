<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Order extends Model
{
    protected $casts = [
        'biteship_sync_at' => 'datetime',
        'payment_sync_at' => 'datetime',
        'biteship_retry_at' => 'datetime',
        'biteship_attempts' => 'integer',
    ];

    public function courierLabel(): string
    {
        $code = strtoupper((string) $this->courier);

        return $code === 'JNT' ? 'J&T' : $code;
    }

    public function canSyncPayment(): bool
    {
        return $this->payment_status === 'pending'
            && $this->status === 'pending'
            && str_starts_with((string) $this->midtrans_order_id, 'SFLAME-');
    }

    public function needsShipment(): bool
    {
        return $this->payment_status === 'paid'
            && in_array($this->status, ['paid', 'pending'], true)
            && blank($this->biteship_order_id)
            && blank($this->tracking_number)
            && in_array($this->shipping_status, [null, '', 'pending'], true)
            && filled($this->midtrans_order_id);
    }

    protected $fillable = [

        // USER
        'user_id',

        // CUSTOMER
        'email',
        'first_name',
        'last_name',
        'phone',

        // ADDRESS
        'address',
        'province',
        'postal_code',

        // SHIPPING
        'courier',
        'courier_service',
        'shipping_cost',
        'biteship_order_id',
        'tracking_number',
        'shipping_status',
        'tracking_email_sent',
        'delivery_type',

        // PAYMENT
        'payment_status',
        'status',
        'midtrans_order_id',

        // PRICE
        'subtotal',
        'total',
    ];

    // =========================
    // RELATION
    // =========================

    public function items()
    {
        return $this->hasMany(OrderItem::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}

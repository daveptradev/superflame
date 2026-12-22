<div class="bar heading">
    <h2>Order {{ $order->midtrans_order_id ?: '#'.$order->id }}</h2>
    @if(request()->ajax())
        <button class="icon" data-close aria-label="Close order">✕</button>
    @else
        <a class="btn" href="{{ url('admin/orders') }}">All orders</a>
    @endif
</div>
<article>
    <div class="bar">
        <span class="muted">{{ $order->created_at?->format('d M Y, H:i') }}</span>
        <span class="delivery {{ $order->status }}">{{ ucfirst($order->status) }}</span>
    </div>
    <div class="block">
        <h3>Customer</h3>
        <strong>{{ $order->first_name }} {{ $order->last_name }}</strong>
        <p>{{ $order->email }}</p><p>{{ $order->phone }}</p>
    </div>
    <div class="block">
        <h3>Order items ({{ $order->items->sum('qty') }})</h3>
        @foreach($order->items as $item)
            <div class="flex entry">
                @if($item->image)<img alt="" src="{{ asset($item->image) }}">@endif
                <div><strong>{{ $item->product_name }}</strong><small>{{ $item->size }} · Qty {{ $item->qty }}</small></div>
                <span>Rp {{ number_format($item->price*$item->qty,0,',','.') }}</span>
            </div>
        @endforeach
        @foreach(['Subtotal'=>'subtotal','Shipping'=>'shipping_cost','Total'=>'total'] as $label=>$field)
            <div class="bar line"><span>{{ $label }}</span><span>Rp {{ number_format($order->$field,0,',','.') }}</span></div>
        @endforeach
        <div class="bar"><span>Payment</span><span class="status {{ $order->payment_status }}">{{ ucfirst($order->payment_status) }}</span></div>
        @if($order->canSyncPayment())
            <form method="post" action="{{ route('orders.sync-payment', $order) }}">
                @csrf
                <p>Sync checks Midtrans. A confirmed payment updates stock, sends email and may create a shipment.</p>
                <label class="flex">
                    <input type="checkbox" name="verified" value="1" required>
                    I checked that this order has not already been shipped manually.
                </label>
                <button class="btn" type="submit">Sync Payment</button>
            </form>
        @endif
    </div>
    <div class="block">
        <h3>Shipping</h3><p>{{ $order->address }}</p><p>{{ $order->province }} {{ $order->postal_code }}</p>
        @foreach([
            'Delivery' => ucfirst((string) $order->delivery_type),
            'Courier' => $order->courierLabel(),
            'Service' => strtoupper((string) $order->courier_service),
            'Tracking number' => $order->tracking_number,
            'Shipping status' => $order->shipping_status,
            'Biteship ID' => $order->biteship_order_id,
        ] as $label => $value)
            <div class="bar line"><span>{{ $label }}</span><span>{{ $value ?: '—' }}</span></div>
        @endforeach
        @if($order->biteship_order_id)
            @if(in_array($order->shipping_status, ['cancelled', 'canceled', 'rejected', 'courier_not_found', 'returned', 'disposed'], true))
                <p class="error">Review this shipment. Payment status has not changed.</p>
            @endif
            <form method="post" action="{{ route('orders.sync-biteship', $order) }}">
                @csrf
                <button class="btn" type="submit">Sync Biteship</button>
                <small>Refresh this shipment only. A newly available waybill can trigger a customer email.</small>
            </form>
        @endif
        @if($order->biteship_error)
            <div class="error" role="alert">
                <strong>Biteship · {{ $order->biteship_order_id ? 'Sync' : 'Attempt '.$order->biteship_attempts }}</strong>
                <p>{{ $order->biteship_error }}</p>
            </div>
        @endif
        @if($order->needsShipment())
            @if($order->biteship_retry_at && $order->biteship_error)
                <p>Automatic retry due {{ $order->biteship_retry_at->timezone('Asia/Jakarta')->format('d M Y H:i') }} WIB</p>
            @endif
            @if($order->biteship_retry_at?->isFuture() && !$order->biteship_error)
                <p>Contacting Biteship. Refresh to check the result.</p>
            @else
                <form class="retry-shipment" method="post" action="{{ url('admin/orders/'.$order->id.'/retry-biteship') }}">
                    @csrf
                    <input type="hidden" name="attempt" value="{{ $order->biteship_attempts }}">
                    <label class="flex">
                        <input type="checkbox" name="verified" value="1" required>
                        I checked Biteship and confirmed there is no existing shipment for this order.
                    </label>
                    <button class="btn" type="submit">Retry Biteship</button>
                </form>
            @endif
        @endif
    </div>
</article>
<footer class="flex">
    @if(request()->ajax())<button class="btn" data-close>Close</button>@endif
    <button class="btn primary" data-update="{{ url('admin/orders/'.$order->id) }}" data-stage="{{ $order->status }}">Update status</button>
</footer>

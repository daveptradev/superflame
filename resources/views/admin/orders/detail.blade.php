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
    </div>
    <div class="block">
        <h3>Shipping</h3><p>{{ $order->address }}</p><p>{{ $order->province }} {{ $order->postal_code }}</p>
        @foreach(['Delivery'=>'delivery_type','Courier'=>'courier','Service'=>'courier_service','Tracking number'=>'tracking_number','Shipping status'=>'shipping_status','Biteship ID'=>'biteship_order_id'] as $label=>$field)
            <div class="bar line"><span>{{ $label }}</span><span>{{ $order->$field ?: '—' }}</span></div>
        @endforeach
    </div>
</article>
<footer class="flex">
    @if(request()->ajax())<button class="btn" data-close>Close</button>@endif
    <button class="btn primary" data-update="{{ url('admin/orders/'.$order->id) }}" data-stage="{{ $order->status }}">Update status</button>
</footer>

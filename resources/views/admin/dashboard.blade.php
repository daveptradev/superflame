@extends('layouts.admin')
@section('content')
<div class="bar title">
    <h1>Dashboard</h1>
    <div class="flex">
        <form method="get">
            <select aria-label="Metrics period" name="days" onchange="this.form.submit()">
                @foreach([0=>'All time',7=>'Last 7 days',30=>'Last 30 days',90=>'Last 90 days'] as $value=>$label)
                    <option value="{{ $value }}" @selected($days===$value)>{{ $label }}</option>
                @endforeach
            </select>
        </form>
        <a class="btn primary" href="{{ url('admin/products/create') }}"><i data-i="plus"></i>Add product</a>
    </div>
</div>
<div class="grid stats">
    @foreach($metrics as $name=>$metric)
        @php($color = $loop->first ? '#ff4848' : '#999')
        <div class="panel stat">
            <div class="label"><i data-i="{{ $name }}"></i>{{ $days && $loop->index >= 2 ? 'New '.strtolower($name) : $name }}</div>
            <div class="number">{{ $loop->first ? 'Rp ' : '' }}{{ number_format($metric['value'],0,',','.') }}</div>
            <div class="delta">
                @if(!$days)
                    All time
                @elseif($metric['change'] !== null)
                    <b @if($metric['change']<0) style="color:#ff9090" @endif>{{ $metric['change']>0?'+':'' }}{{ $metric['change'] }}%</b> vs prev. {{ $days }}d
                @else
                    No prior activity
                @endif
            </div>
            <svg class="spark" viewBox="0 0 100 36" preserveAspectRatio="none" aria-label="Daily {{ strtolower($name) }} for the last {{ $days ?: 30 }} days">
                <title>Daily {{ strtolower($name) }} · last {{ $days ?: 30 }} days</title>
                <defs><linearGradient id="g{{ $name }}" x2="0" y2="1"><stop stop-color="{{ $color }}" stop-opacity=".25"/><stop offset="1" stop-color="{{ $color }}" stop-opacity="0"/></linearGradient></defs>
                <polygon points="0,36 {{ $metric['points'] }} 99,36" fill="url(#g{{ $name }})" stroke="none"/>
                <polyline points="{{ $metric['points'] }}" stroke="{{ $color }}"/>
            </svg>
        </div>
    @endforeach
</div>
<div class="grid middle">
    <div class="panel">
        @include('admin.partials.heading',['key'=>'orders'])
        <div class="row order columns"><span class="id">Order ID</span><span>Customer</span><span class="date">Date</span><span>Payment</span><span>Total</span></div>
        @forelse($latestOrders as $order)
            <a class="row order" data-order href="{{ url('admin/orders/'.$order->id) }}">
                <span class="id code">{{ $order->midtrans_order_id ?: '#'.$order->id }}</span>
                <span>{{ $order->first_name }} {{ $order->last_name }}</span>
                <span class="muted date">{{ $order->created_at?->format('d M') }}</span>
                <span class="status {{ $order->payment_status }}">{{ ucfirst($order->payment_status) }}</span>
                <span>Rp {{ number_format($order->total,0,',','.') }}</span>
            </a>
        @empty
            <p class="empty">No orders yet.</p>
        @endforelse
    </div>
    <div class="panel">
        @include('admin.partials.heading',['key'=>'products'])
        @forelse($latestProducts as $product)
            <a class="row product" href="{{ url('admin/products/'.$product->id.'/edit') }}">
                <img alt="" src="{{ asset('storage/'.$product->image) }}">
                <span><strong>{{ $product->name }}</strong><small>Rp {{ number_format($product->price,0,',','.') }}</small></span>
                <span class="stock {{ $product->stock<10?'low':'' }}">{{ $product->stock }} in stock</span>
            </a>
        @empty
            <p class="empty">No products yet.</p>
        @endforelse
    </div>
</div>
<div class="panel">
    @include('admin.partials.heading',['key'=>'livesets'])
    <div class="grid sets">
        @forelse($latestLivesets as $set)
            <a class="set flex" href="{{ url('admin/livesets/'.$set->id.'/edit') }}">
                <span class="thumb"><img alt="" src="{{ asset('storage/'.$set->image) }}"></span>
                <span><strong>{{ $set->title }}</strong><small>{{ $set->dj }}</small></span>
            </a>
        @empty
            <p class="empty">No livesets yet.</p>
        @endforelse
    </div>
</div>
@endsection

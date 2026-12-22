@extends('layouts.admin')
@section('content')
<div class="bar title"><div class="flex"><h1>Orders</h1><span class="count">{{ $counts->sum() }}</span></div></div>
<div class="panel">
    <div class="flex tabs">
        @foreach(collect([''])->merge($stages) as $stage)
            <a href="{{ request()->fullUrlWithQuery(['stage'=>$stage ?: null,'page'=>null]) }}"
               class="{{ (string) request('stage') === $stage ? 'selected' : '' }}">
                {{ $stage ? ucfirst($stage) : 'All orders' }}<b>{{ $stage ? $counts->get($stage,0) : $counts->sum() }}</b>
            </a>
        @endforeach
    </div>
    <form class="bar tools" method="get" id="order-filters">
        <div class="find">
            <input type="search" name="q" value="{{ request('q') }}" maxlength="100" aria-label="Search orders" placeholder="Search order ID or customer">
            <button class="submit-search" aria-label="Search orders" data-i="search"></button>
        </div>
        <select id="stageFilter" name="stage" aria-label="Order status">
            <option value="">All order statuses</option>
            @foreach($stages as $stage)
                <option value="{{ $stage }}" @selected(request('stage')===$stage)>{{ ucfirst($stage) }} ({{ $counts->get($stage,0) }})</option>
            @endforeach
        </select>
        <div class="flex filters">
            <select name="payment" aria-label="Payment status">
                <option value="">All payments</option>
                @foreach($payments as $payment)
                    <option value="{{ $payment }}" @selected(request('payment')===$payment)>{{ ucfirst($payment) }}</option>
                @endforeach
            </select>
            <select name="sort" aria-label="Sort orders">
                <option value="newest">Newest first</option>
                <option value="oldest" @selected(request('sort')==='oldest')>Oldest first</option>
                <option value="total" @selected(request('sort')==='total')>Highest total</option>
            </select>
        </div>
    </form>
    @if($orders->isEmpty())
        <div class="empty">No orders found.<a class="btn" href="{{ url('admin/orders') }}">Clear filters</a></div>
    @else
        <table class="orders" aria-label="Orders">
            <thead><tr><th>Order ID</th><th>Customer</th><th>Date</th><th>Payment</th><th>Order status</th><th>Total</th><th aria-label="Details"></th></tr></thead>
            <tbody>
            @foreach($orders as $order)
                <tr>
                    <td><a class="code" href="{{ url('admin/orders/'.$order->id) }}" data-order>{{ $order->midtrans_order_id ?: '#'.$order->id }}</a></td>
                    <td>{{ $order->first_name }} {{ $order->last_name }}<small>{{ $order->email }}</small></td>
                    <td>{{ $order->created_at?->format('d M Y') }}</td>
                    <td><span class="status {{ $order->payment_status }}">{{ ucfirst($order->payment_status) }}</span></td>
                    <td><span class="delivery {{ $order->status }}">{{ ucfirst($order->status) }}</span></td>
                    <td>Rp {{ number_format($order->total,0,',','.') }}</td><td><i data-i="next"></i></td>
                </tr>
            @endforeach
            </tbody>
        </table>
        <div class="bar pager">
            <small>{{ $orders->firstItem() }}–{{ $orders->lastItem() }} of {{ $orders->total() }} orders</small>
            @if($orders->hasPages())
                <div class="flex">
                    @if($orders->previousPageUrl())<a class="icon prev" aria-label="Previous page" href="{{ $orders->previousPageUrl() }}"><i data-i="next"></i></a>@endif
                    @foreach($orders->getUrlRange(max(1,$orders->currentPage()-2),min($orders->lastPage(),$orders->currentPage()+2)) as $number=>$href)
                        <a class="icon" href="{{ $href }}" @if($orders->currentPage()===$number) aria-current="page" @endif>{{ $number }}</a>
                    @endforeach
                    @if($orders->nextPageUrl())<a class="icon" aria-label="Next page" href="{{ $orders->nextPageUrl() }}"><i data-i="next"></i></a>@endif
                </div>
            @endif
        </div>
    @endif
</div>
@endsection

@extends('layouts.admin')
@section('content')
@php
    $base = url('admin/'.$kind);
    [$group, $columns] = match($kind) {
        'products' => ['stock levels', ['Product','Category','Price','Stock']],
        'events' => ['statuses', ['Event','Location','Date','Status']],
        'livesets' => ['genres', ['Liveset','Genre','Release date','Duration']],
        'audios' => ['categories', ['Audio','Artist','Release date','Category']],
    };
@endphp
<div class="bar title">
    <div class="flex"><h1>{{ ucfirst($kind) }}</h1><span class="count">{{ $items->count() }}</span></div>
    <a class="btn primary" href="{{ $base }}/create"><i data-i="plus"></i>Add {{ rtrim($kind,'s') }}</a>
</div>
<div class="panel" id="catalog">
    <div class="bar tools">
        <div class="find">
            <i data-i="search"></i>
            <input type="search" id="find" aria-label="Search {{ $kind }}" placeholder="Search {{ $kind }}">
        </div>
        <div class="flex filters">
            <select id="filter" aria-label="Filter by {{ $group }}"><option value="">All {{ $group }}</option></select>
            <select id="sort" aria-label="Sort by"><option>Newest first</option><option>Oldest first</option><option>Name A–Z</option></select>
        </div>
    </div>
    <table class="catalog {{ $kind==='livesets'?'media':'' }}" aria-label="{{ $kind }}">
        <thead><tr>
            @foreach($columns as $column)
                <th @class(['optional'=>$loop->index===1])>{{ $column }}</th>
            @endforeach
            <th aria-label="Edit"></th>
        </tr></thead>
        <tbody>
        @foreach($items as $item)
            @php
                $name = $item->name ?? $item->title;
                $filter = match($kind) {
                    'products' => !$item->stock ? 'Out of stock' : ($item->stock<10?'Low stock':'In stock'),
                    'events' => ucfirst($item->status),
                    'livesets' => $item->genre,
                    'audios' => $item->category,
                };
                $subtitle = match($kind) {
                    'products' => $item->category,
                    'events' => $item->location,
                    'livesets' => implode(' · ', array_filter([$item->dj,$item->event])),
                    'audios' => $item->artist.' · '.$item->tracks->count().' tracks',
                };
            @endphp
            <tr data-group="{{ $filter }}" data-name="{{ $name }}">
                <td><div class="flex item">
                    <img loading="lazy" alt="" src="{{ $item->image ? asset('storage/'.$item->image) : asset('assets/favicon.png') }}">
                    <a href="{{ $base }}/{{ $item->id }}/edit"><strong>{{ $name }}</strong><small>{{ $subtitle }}</small></a>
                </div></td>
                @switch($kind)
                    @case('products')
                        <td class="optional">{{ $item->category }}</td>
                        <td>
                            @if($item->saleprice !== null)
                                <s class="muted">Rp {{ number_format($item->price,0,',','.') }}</s><br>
                                Rp {{ number_format($item->saleprice,0,',','.') }}
                            @else
                                Rp {{ number_format($item->price,0,',','.') }}
                            @endif
                        </td>
                        <td class="{{ $item->stock<10?'low':'' }}">{{ $item->stock }} in stock</td>
                        @break
                    @case('events')
                        <td class="optional">{{ $item->location }}</td><td>{{ $item->date }}</td>
                        <td><span class="delivery {{ $item->status }}">{{ $filter }}</span></td>
                        @break
                    @case('livesets')
                        <td class="optional">{{ $item->genre }}</td><td>{{ $item->release_date ?: '—' }}</td><td>{{ $item->duration ?: '—' }}</td>
                        @break
                    @case('audios')
                        <td class="optional">{{ $item->artist }}</td><td>{{ $item->release_date ?: '—' }}</td><td>{{ $item->category }}</td>
                        @break
                @endswitch
                <td><i data-i="next"></i></td>
            </tr>
        @endforeach
        </tbody>
    </table>
    <div class="empty" @if($items->isNotEmpty()) hidden @endif>No {{ $kind }} found.</div>
    <div class="bar pager"><small aria-live="polite"></small><div class="flex"></div></div>
</div>
@endsection

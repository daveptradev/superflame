@php
    $section = request()->segment(2);
    $title = ucfirst($section);
    $user = auth()->user();
@endphp
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#070707">
    <title>{{ $title }} · Superflame Admin</title>
    <link rel="icon" href="{{ asset('assets/favicon.png') }}">
    {{-- The hosting document root is deployed separately from Laravel. --}}
    <style>{!! file_get_contents(resource_path('css/admin.css')) !!}</style>
</head>
<body>
<a class="skip" href="#main">Skip to content</a>
<div id="shade" onclick="toggleNav()"></div>
<aside id="rail">
    <div class="brand bar">
        <a href="{{ url('admin/dashboard') }}"><img src="{{ asset('assets/sflamered.png') }}" alt="Superflame"></a>
        <button class="icon mobile" aria-label="Close menu" onclick="toggleNav()" data-i="close"></button>
    </div>
    <nav aria-label="Admin">
        @foreach(['Overview'=>['dashboard'], 'Store'=>['orders','products'], 'Content'=>['livesets','events','audios']] as $group => $links)
            <div class="group">{{ $group }}</div>
            @foreach($links as $link)
                <a href="{{ url('admin/'.$link) }}" @if($section === $link) class="active" aria-current="page" @endif>
                    <i data-i="{{ $link === 'events' ? 'calendar' : ucfirst($link) }}"></i>{{ ucfirst($link) }}
                </a>
            @endforeach
        @endforeach
    </nav>
    <div class="account flex">
        <span class="avatar">{{ mb_strtoupper(mb_substr($user->name,0,2)) }}</span>
        <div>{{ $user->name }}<small>Administrator</small></div>
        <form action="{{ url('logout') }}" method="post">
            @csrf
            <button class="icon" title="Logout" aria-label="Logout"><svg viewBox="0 0 24 24"><path d="M10 4H4v16h6m-1-8h12m-5-5 5 5-5 5"/></svg></button>
        </form>
    </div>
</aside>
<main id="main">
    <header class="bar">
        <div class="crumb flex">
            <button class="icon" id="menu" aria-label="Toggle navigation" aria-controls="rail" onclick="toggleNav()" data-i="panel"></button>
            <span class="muted">Admin</span><i data-i="next"></i>{{ $title }}
        </div>
        <div class="flex">
            <button class="btn secondary search" aria-label="Search" data-open="search"><i data-i="search"></i><span>Search...</span><kbd>⌘ K</kbd></button>
            <small class="flex"><span class="dot"></span>System online</small>
        </div>
    </header>
    <div class="wrap" id="{{ $section === 'dashboard' ? 'home' : 'page' }}" data-enter>
        @if(session('success'))<div class="success" role="status">{{ session('success') }}</div>@endif
        @if(session('error'))<div class="error" role="alert">{{ session('error') }}</div>@endif
        @if($errors->any())
            <div class="error" role="alert">@foreach($errors->all() as $message)<p>{{ $message }}</p>@endforeach</div>
        @endif
        @yield('content')
    </div>
</main>
<dialog id="search" aria-label="Search admin">
    <div class="bar heading"><h2>Search admin</h2><button class="icon" data-close data-i="close" aria-label="Close"></button></div>
    <label class="info">Orders, products and content<input autofocus type="search" id="query" data-url="{{ url('admin/search') }}" placeholder="Enter at least 2 characters"></label>
    <div id="results" aria-live="polite"></div>
</dialog>
<dialog id="confirm" aria-label="Confirm deletion">
    <form class="info" method="post">
        @csrf
        @method('DELETE')
        <h2>Delete this item?</h2><strong id="target-name"></strong>
        <p>This action cannot be undone.</p>
        <div class="bar"><button class="btn" type="button" data-close>Cancel</button><button id="delete" class="btn primary">Delete</button></div>
    </form>
</dialog>
<dialog id="drawer" aria-label="Order details"></dialog>
<dialog id="status" aria-label="Update order status">
    <form method="post" class="info status-form">
        @csrf
        @method('PUT')
        <h2>Update order status</h2>
        <label>Order status
            <select name="status" required>
                @foreach(['pending','paid','shipped','completed','cancelled'] as $state)
                    <option value="{{ $state }}">{{ ucfirst($state) }}</option>
                @endforeach
            </select>
        </label>
        <small>Payment and shipping statuses are managed separately.</small>
        <div class="bar"><button class="btn" type="button" data-close>Cancel</button><button class="btn primary">Save status</button></div>
    </form>
</dialog>
<script>{!! file_get_contents(resource_path('js/admin.js')) !!}</script>
</body>
</html>

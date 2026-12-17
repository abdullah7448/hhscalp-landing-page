<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title>@yield('title', 'Orders') — {{ setting('store.name') }}</title>
<link rel="stylesheet" href="{{ asset('css/admin.css') }}?v={{ filemtime(public_path('css/admin.css')) }}">
</head>
<body>
<div class="layout">
  <nav class="side">
    <div class="logo">{{ setting('store.brand') ?: setting('store.name') }}</div>
    @php($r = request()->route()?->getName() ?? '')
    <a href="{{ route('admin.visitors.index') }}" class="{{ str_starts_with($r, 'admin.visitors') ? 'on' : '' }}">📊 Visitors</a>
    <a href="{{ route('admin.orders.index') }}" class="{{ str_starts_with($r, 'admin.orders') ? 'on' : '' }}">🧾 Orders</a>
    <a href="{{ route('admin.marketing.index') }}" class="{{ str_starts_with($r, 'admin.marketing') ? 'on' : '' }}">📣 Marketing data</a>
    <a href="{{ route('admin.failed.index') }}" class="{{ str_starts_with($r, 'admin.failed') ? 'on' : '' }}">⚠️ Incomplete orders</a>
    <a href="{{ route('admin.products.index') }}" class="{{ str_starts_with($r, 'admin.products') ? 'on' : '' }}">📦 Products</a>
    <a href="{{ route('admin.categories.index') }}" class="{{ str_starts_with($r, 'admin.categories') ? 'on' : '' }}">🏷️ Categories</a>
    <a href="{{ route('admin.settings.edit') }}" class="{{ str_starts_with($r, 'admin.settings') ? 'on' : '' }}">⚙️ Settings</a>
    <a href="{{ route('home') }}" target="_blank" rel="noopener">↗ Landing page</a>
    <form method="post" action="{{ route('admin.logout') }}" style="padding:8px 18px">@csrf<button class="btn sm" type="submit">Log out</button></form>
  </nav>
  <main class="main">
    @if(session('ok'))<div class="alert ok">{{ session('ok') }}</div>@endif
    @if(session('error'))<div class="alert err">{{ session('error') }}</div>@endif
    @if($errors->any())<div class="alert err">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
    @yield('content')
  </main>
</div>
</body>
</html>

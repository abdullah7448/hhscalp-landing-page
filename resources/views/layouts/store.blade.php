<!doctype html>
<html lang="bn">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>@yield('title', setting('store.name'))</title>
<meta name="description" content="@yield('description', '')">
<meta name="csrf-token" content="{{ csrf_token() }}">
<meta name="theme-color" content="#15803d">
@yield('head')
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
{{-- Fonts load without blocking the first paint (system font shows until they arrive) --}}
<link href="https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@400;500;600;700&display=swap" rel="stylesheet" media="print" onload="this.media='all'">
{{-- Hind Siliguri's "1" / "১" is hard to read: only these two characters come from Noto Sans Bengali --}}
<link href="https://fonts.googleapis.com/css2?family=Noto+Sans+Bengali:wght@400;600;700&text=%E0%A7%A71&display=swap" rel="stylesheet" media="print" onload="this.media='all'">
<noscript><link href="https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@400;500;600;700&display=swap" rel="stylesheet"></noscript>
<link rel="stylesheet" href="{{ asset('css/store.css') }}?v={{ filemtime(public_path('css/store.css')) }}">
<link rel="icon" href="{{ asset(ltrim((string) setting('store.logo', 'images/logo.webp'), '/')) }}">
</head>
<body>
@yield('body')

<footer class="ftr">
  <div class="wrap">
    <nav class="ftr-links">
      <a href="{{ route('page', 'privacy') }}">Privacy Policy</a>
      <a href="{{ route('page', 'terms') }}">Terms</a>
      <a href="{{ route('page', 'refund') }}">Refund Policy</a>
    </nav>
    <p>Copyright © Hedaaya. All Rights Reserved.</p>
  </div>
</footer>
@yield('scripts')
</body>
</html>

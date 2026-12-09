@extends('layouts.store')

@section('title', $title.' — '.setting('store.name'))

@section('body')
<header class="hdr">
  <div class="wrap">
    <a class="brand" href="{{ route('home') }}">
      <img src="{{ asset(ltrim(setting('store.logo'), '/')) }}" alt="{{ setting('store.name') }}" width="34" height="34">
      <span>{{ setting('store.brand') ?: setting('store.name') }}</span>
    </a>
  </div>
</header>
<main class="policy">
  <h1 style="color:var(--g9);margin-bottom:14px">{{ $title }}</h1>
  @if(trim($body) !== '')
    <div>{{ $body }}</div>
  @else
    <p style="color:var(--muted)">এই পৃষ্ঠার তথ্য শীঘ্রই যুক্ত করা হবে। বিস্তারিত জানতে যোগাযোগ করুন: {{ setting('store.phone') }}</p>
  @endif
</main>
@endsection

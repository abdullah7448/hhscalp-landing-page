@extends('layouts.store')

@php
  $price = (float) $package->price;
  $delivery = (float) setting('delivery.charge', 0);
  $total = $price + $delivery;
  $regular = (float) ($package->regular_price ?? $product->regular_price);
  $img = $product->imageUrl() ?: asset('images/hh/combo.webp');
  $phone = (string) setting('store.phone');
  $tel = preg_replace('/[^\d+]/', '', $phone);
  $wa = preg_replace('/\D/', '', (string) setting('store.whatsapp'));
  $messenger = (string) setting('store.messenger_url');
  $money = fn ($n) => '৳ '.number_format((float) $n, 2);
  $yt = ['lQCJ1CFmtpY', 'mPU4hhvIBnk', 'sN00O873pys', 'wdxkeq0lYmM', 'Q1_7VwlMXcQ', 'caxQchGIop4', 'DX5xse-KZA8', 'ezxMXv4qs2k'];
  $symptoms = [
    ['problem1.webp', 'শুকনো ও সাদা চামড়ার স্তর'],
    ['problem2.webp', 'চুলকানি ও ক্ষত সৃষ্টি হওয়া'],
    ['problem3.webp', 'খুশকির মতো ফ্লেক পড়া'],
    ['problem4.webp', 'মাথার ত্বক শক্ত বা লাল হওয়া'],
  ];
  $efficacy = [
    'ফাংগাল ইনফেকশন সম্পূর্ণ দূর করে।',
    'মাথার ত্বকে ফুঁসকুড়ি, ব্যথা সমস্যা ভালো করে।',
    'জিদ্দি খুশকি, এলার্জি এবং চুলকানি দূর করবে।',
    'মাথার ত্বকে একজিমা ও সোরিয়াসিস সমস্যা ভালো করে।',
    'মাত্র ১০-১৫ দিনে চুল পড়া বন্ধ করে ও রুক্ষ চুলকে প্রাণবন্ত করে।',
  ];
  $certs = [
    ['cert1.webp', 'BCSIR এনালাইসিস রিপোর্ট (১)', [['প্রতিষ্ঠান', 'BCSIR ল্যাবরেটরিজ, ঢাকা'], ['নমুনা', 'হেদায়া স্ক্যাল্প টনিক']], 'নমুনাটি নিরাপদ এবং এতে pH ৭.২ পাওয়া গেছে। এটি পানিতে সম্পূর্ণ দ্রবণীয়।'],
    ['cert2.webp', 'BCSIR এনালাইসিস রিপোর্ট (২)', [['প্রতিষ্ঠান', 'BCSIR ল্যাবরেটরিজ, ঢাকা'], ['নমুনা', 'হেদায়া ডিপ ক্লেনজিং শ্যাম্পু']], 'নমুনাটি pH ৬.৮ এবং পানিতে সম্পূর্ণ দ্রবণীয়, যা ব্যবহারের জন্য উপযুক্ত।'],
    ['cert3.webp', 'BSTI লাইসেন্স (স্ক্যাল্প রিফিল)', [['লাইসেন্স নম্বর', 'DHK-CM-0000000007410'], ['মেয়াদ', '২০২৬ - ২০২৯ পর্যন্ত']], 'বিএসটিআই দ্বারা পণ্যের গুণমান নিশ্চিত করার পর এই লাইসেন্সটি প্রদান করা হয়েছে।'],
    ['cert4.webp', 'BSTI লাইসেন্স (স্ক্যাল্প ওয়াশ)', [['লাইসেন্স নম্বর', 'DHK-CM-0000000007410'], ['মেয়াদ', '২০২৬ - ২০২৯ পর্যন্ত']], 'পণ্যের মান সঠিক থাকলেই এই গুণমান নিশ্চিতকরণ সনদটি প্রদান করা হয়।'],
  ];
  $items = [
    ['Infection Healer', '৳ ১,২৯০'],
    ['Infection Cleaner', '৳ ৯৯০'],
    ['সকল ধরনের সোরিয়াসিস (E-Book)', '৳ ৪৫০'],
    ['প্রাকৃতিক উপায় (E-Book)', '৳ ৬০০'],
    ['Private Facebook Support Group (Exclusive Access)', '৳ ২০০'],
    ['24/7 স্পেশালিস্ট সাপোর্ট', 'PRICELESS'],
  ];
  $check = '<svg viewBox="0 0 20 20" width="20" height="20" aria-hidden="true"><circle cx="10" cy="10" r="10" fill="#16a34a"/><path d="M5.5 10.5l3 3 6-6.5" fill="none" stroke="#fff" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>';
@endphp

@section('title', (string) ($product->meta_title ?: 'Scalp Care Combo'))
@section('description', (string) ($product->meta_description ?: 'সোরিয়াসিস, খুশকি ও ফাংগাল ইনফেকশন দূর করতে স্ক্যাল্প কেয়ার কম্বো।'))

@section('head')
<link rel="canonical" href="{{ url('/') }}">
<meta property="og:type" content="product">
<meta property="og:title" content="{{ $product->meta_title ?: 'Scalp Care Combo' }}">
<meta property="og:image" content="{{ $img }}">
<meta property="product:price:amount" content="{{ $price }}">
<meta property="product:price:currency" content="{{ setting('store.currency', 'BDT') }}">
<link rel="preconnect" href="https://i.ytimg.com">
<link rel="dns-prefetch" href="https://www.youtube-nocookie.com">
<link rel="dns-prefetch" href="https://www.youtube.com">
<link rel="preload" as="image" href="https://i.ytimg.com/vi/S1hsY1Xqlfk/hqdefault.jpg" fetchpriority="high">
@endsection

@section('body')
<div class="topbar" id="countdownBar">
  অফারের বাকি আর মাত্র
  <span class="cd" id="countdown" aria-live="off"><b data-cd="h">১২</b><i>ঘণ্টা</i><b data-cd="m">০০</b><i>মিনিট</i><b data-cd="s">০০</b><i>সেকেন্ড</i></span>
</div>

<main>
<section data-section="hero" class="hero">
  <div class="wrap narrow">
    <span class="pill">৩০ দিনের মানি ব্যাক গ্যারান্টি!</span>
    <h1>১৫ থেকে ৩০ দিনে ৯৯.৯৯% রেজাল্ট!</h1>
    <div class="video-box">
      <button type="button" class="yt" data-yt="S1hsY1Xqlfk" data-title="Hero ভিডিও" aria-label="ভিডিও চালু করুন">
        <img src="https://i.ytimg.com/vi/S1hsY1Xqlfk/hqdefault.jpg" alt="" width="480" height="360" fetchpriority="high">
        <span class="play" aria-hidden="true"></span>
      </button>
      <span class="cert-badge">BCSIR &amp; BSTI Certified</span>
    </div>
    <p class="lead">মলম, তেল, শ্যাম্পু, ঘরোয়া রেমেডি অনেক কিছু ট্রাই করেছেন? এবার বেছে নিন আসল সমাধান। <span class="red">সোরিয়াসিস, খুশকি ও ফাংগাল ইনফেকশন</span> দূর করতে স্ক্যাল্প কেয়ার কম্বো।</p>
    <a href="#order" class="btn-cta" data-order-cta="hero">এখনই অর্ডার করুন <span aria-hidden="true">→</span></a>
  </div>
</section>

<section data-section="symptoms" class="sec">
  <div class="wrap">
    <h2>আপনার স্ক্যাল্পে কি এই <span class="red">লক্ষণগুলো</span> আছে?</h2>
    <p class="sub">লক্ষণগুলো মিলে গেলে আর দেরি করবেন না, ইনফেকশন বাড়তে দেবেন না।</p>
    <div class="grid4">
      @foreach($symptoms as [$file, $label])
      <figure class="sym">
        <img src="{{ asset('images/hh/'.$file) }}" alt="{{ $label }}" width="300" height="300" loading="lazy" decoding="async">
        <figcaption>{{ $label }}</figcaption>
      </figure>
      @endforeach
    </div>
    <div class="sec-cta"><a href="#order" class="btn-cta" data-order-cta="symptoms">এখনই অর্ডার করুন <span aria-hidden="true">→</span></a></div>
  </div>
</section>

<section data-section="efficacy" class="sec soft" id="product-details">
  <div class="wrap two">
    <div>
      <h2 class="left">স্ক্যাল্প কেয়ার কম্বো-এর কার্যকারিতা:</h2>
      <ul class="ticks">
        @foreach($efficacy as $e)<li>{!! $check !!}<span>{{ $e }}</span></li>@endforeach
      </ul>
    </div>
    <div class="prod-card">
      <img src="{{ $img }}" alt="{{ $product->name }}" width="800" height="800" loading="lazy" decoding="async">
      <a href="#order" class="btn-cta" data-order-cta="efficacy">অর্ডার করুন</a>
    </div>
  </div>
</section>

<section data-section="videos" class="sec dark">
  <div class="wrap">
    <h2>গ্রাহকদের ভিডিও রিভিউ</h2>
    <p class="sub">যারা ব্যবহার করেছেন, তাদের মুখ থেকেই শুনুন সত্যতা</p>
    <div class="vgrid">
      @foreach($yt as $id)
      <button type="button" class="yt" data-yt="{{ $id }}" data-title="রিভিউ ভিডিও {{ $loop->iteration }}" aria-label="রিভিউ ভিডিও চালু করুন">
        <img src="https://i.ytimg.com/vi/{{ $id }}/hqdefault.jpg" alt="" width="480" height="360" loading="lazy" decoding="async">
        <span class="play" aria-hidden="true"></span>
      </button>
      @endforeach
    </div>
    <p class="swipe-hint" aria-hidden="true">← স্লাইড করে আরও ভিডিও দেখুন →</p>
    <div class="sec-cta"><a href="#order" class="btn-cta" data-order-cta="videos">এখনই অর্ডার করুন <span aria-hidden="true">→</span></a></div>
  </div>
</section>

<section data-section="reviews" class="sec">
  <div class="wrap">
    <h2>আমাদের রয়েছে <span class="green">৯৩,০০০+</span> পজিটিভ রিভিউ</h2>
    <div class="hscroll" data-lb-group="reviews">
      @for($i = 1; $i <= 6; $i++)
      <button type="button" class="shot" data-lb="{{ asset('images/hh/review'.$i.'.webp') }}" aria-label="রিভিউ {{ $i }} বড় করে দেখুন">
        <img src="{{ asset('images/hh/review'.$i.'.webp') }}" alt="গ্রাহকের রিভিউ {{ $i }}" loading="lazy" decoding="async" width="320" height="560">
      </button>
      @endfor
    </div>
    <p class="swipe-hint" aria-hidden="true">← স্লাইড করুন · ছবিতে চাপ দিয়ে বড় করে দেখুন →</p>
    <div class="sec-cta"><a href="#order" class="btn-cta" data-order-cta="reviews">এখনই অর্ডার করুন <span aria-hidden="true">→</span></a></div>
  </div>
</section>

<section data-section="certs" class="sec soft">
  <div class="wrap">
    <div class="center"><span class="pill yellow">১০০% পরীক্ষিত এবং অনুমোদিত</span></div>
    <h2>আমাদের সার্টিফিকেশন ও গুণমান নিশ্চিতকরণ</h2>
    <p class="sub">আমাদের স্ক্যাল্প কেয়ার কম্বো পণ্যটি বাংলাদেশের শীর্ষস্থানীয় সরকারি প্রতিষ্ঠান দ্বারা পরীক্ষিত এবং অনুমোদিত।</p>
    <div class="certs" data-lb-group="certs">
      @foreach($certs as [$file, $title, $rows, $text])
      <article class="cert">
        <button type="button" class="shot" data-lb="{{ asset('images/hh/'.$file) }}" aria-label="{{ $title }} বড় করে দেখুন">
          <img src="{{ asset('images/hh/'.$file) }}" alt="{{ $title }}" loading="lazy" decoding="async" width="400" height="560">
        </button>
        <h3>{{ $title }}</h3>
        <dl>@foreach($rows as [$k, $v])<dt>{{ $k }}:</dt><dd>{{ $v }}</dd>@endforeach</dl>
        <p>{{ $text }}</p>
      </article>
      @endforeach
    </div>
    <p class="swipe-hint" aria-hidden="true">← স্লাইড করুন · ছবিতে চাপ দিয়ে বড় করে দেখুন →</p>
    <div class="sec-cta"><a href="#order" class="btn-cta" data-order-cta="certs">এখনই অর্ডার করুন <span aria-hidden="true">→</span></a></div>
  </div>
</section>

<section data-section="package" class="sec">
  <div class="wrap narrow">
    <div class="pkg">
      <div class="pkg-head">
        <img src="{{ asset('images/hh/offer-tag.webp') }}" alt="" width="70" height="70" loading="lazy" decoding="async">
        <div><h2>কম্বো প্যাকেজে যা যা পাচ্ছেন</h2><p>আজই অর্ডার করলে পাচ্ছেন বিশেষ অফার!</p></div>
      </div>
      <ul class="pkg-items">
        @foreach($items as [$name, $val])<li>{!! $check !!}<span>{{ $name }}</span><b>{{ $val }}</b></li>@endforeach
      </ul>
      <div class="pkg-total">
        @if($regular > $price)<p>রেগুলার মোট মূল্য: <s>৳ {{ bn_digits(number_format($regular)) }}</s></p>@endif
        <p class="offer">আজকের অফার মূল্য মাত্র <b>৳{{ (int) $price }}</b> !</p>
        <p class="hurry">স্টক ফুরিয়ে যাওয়ার আগেই অর্ডার করুন!</p>
        <a href="#order" class="btn-cta" data-order-cta="package">অফার মূল্যে অর্ডার করুন</a>
      </div>
    </div>
    <ul class="trust">
      <li>
        <span class="ti"><svg viewBox="0 0 24 24" width="26" height="26" aria-hidden="true"><path fill="currentColor" d="M2 6h20v12H2zm2 2v8h16V8zm8 1.5a2.5 2.5 0 1 1 0 5 2.5 2.5 0 0 1 0-5zM5 9h2v2H5zm12 4h2v2h-2z"/></svg></span>
        <span><b>ক্যাশ অন ডেলিভারি</b>প্রোডাক্ট হাতে পেয়ে পেমেন্ট করার সুবিধা (Cash on Delivery)</span>
      </li>
      <li>
        <span class="ti"><svg viewBox="0 0 24 24" width="26" height="26" aria-hidden="true"><path fill="currentColor" d="M12 2l8 3v6c0 5-3.4 9.4-8 11-4.6-1.6-8-6-8-11V5zm-1.2 13.2l5.6-5.6-1.4-1.4-4.2 4.2-2-2-1.4 1.4z"/></svg></span>
        <span><b>সার্টিফায়েড ও নিরাপদ</b>BCSIR এবং BSTI Certified ১০০% প্রাকৃতিক ও সাইড-ইফেক্ট মুক্ত।</span>
      </li>
      <li>
        <span class="ti"><svg viewBox="0 0 24 24" width="26" height="26" aria-hidden="true"><path fill="currentColor" d="M12 4a8 8 0 0 1 7.7 6H22l-3.5 4-3.5-4h2.6A6 6 0 1 0 12 18a6 6 0 0 0 4.2-1.7l1.4 1.4A8 8 0 1 1 12 4zm-1 4h2v4.4l3 1.8-1 1.7-4-2.4z"/></svg></span>
        <span><b>মানি ব্যাক গ্যারান্টি</b>১৫ থেকে ৩০ দিনে কাজ না হলে মানি ব্যাক গ্যারান্টি!</span>
      </li>
      <li>
        <span class="ti"><svg viewBox="0 0 24 24" width="26" height="26" aria-hidden="true"><path fill="currentColor" d="M3 4h18v4H3zm1 5h16v11H4zm5 3v2h6v-2z"/></svg></span>
        <span><b>দেখে নিয়ে পেমেন্ট</b>প্রোডাক্ট হাতে পেয়ে, কোয়ালিটি চেক করে পেমেন্ট করার সুবিধা।</span>
      </li>
    </ul>
  </div>
</section>

<section data-section="order" class="sec soft" id="order">
  <div class="wrap narrow">
    <h2>অর্ডার করতে ফর্মটি পূরণ করুন</h2>
    @if($recentOrder)
    <div class="ordered" id="alreadyOrdered" data-clarity-mask="true">
      <div class="ordered-tick" aria-hidden="true">✓</div>
      <h3>আপনি অর্ডার করেছেন!</h3>
      <p>আমাদের প্রতিনিধি শীঘ্রই আপনাকে কল করে অর্ডারটি কনফার্ম করবেন।</p>
      <p class="ordered-no">অর্ডার নম্বর: <b>{{ $recentOrder->order_number }}</b></p>
      <a class="btn-cta" href="{{ route('order.success', $recentOrder) }}">অর্ডারের বিস্তারিত দেখুন</a>
      @if($tel)<p class="ordered-help">কোনো পরিবর্তন করতে চাইলে কল করুন: <a href="tel:{{ $tel }}">{{ $phone }}</a></p>@endif
    </div>
    @else
    @if($tester)<p class="tester-note">Tester mode: no 24-hour limit in this browser.</p>@endif
    <form id="checkoutForm" class="order" novalidate data-clarity-mask="true" autocomplete="on">
      <div class="col">
        <h3>Billing details</h3>
        <div class="fld" data-f="name">
          <label for="f_name">Name <abbr title="required">*</abbr></label>
          <input id="f_name" name="name" type="text" autocomplete="name" maxlength="120" required aria-describedby="e_name">
          <p class="msg" id="e_name" role="alert"></p>
        </div>
        <div class="fld" data-f="address">
          <label for="f_address">Address <abbr title="required">*</abbr></label>
          <input id="f_address" name="address" type="text" autocomplete="street-address" maxlength="500" required aria-describedby="e_address">
          <p class="msg" id="e_address" role="alert"></p>
        </div>
        <div class="fld" data-f="phone">
          <label for="f_phone">Phone <abbr title="required">*</abbr></label>
          <input id="f_phone" name="phone" type="tel" inputmode="tel" autocomplete="tel" maxlength="30" required aria-describedby="e_phone" placeholder="01XXXXXXXXX">
          <p class="msg" id="e_phone" role="alert"></p>
        </div>
        <h3>Shipping</h3>
        <div class="ship">
          <svg viewBox="0 0 24 24" width="26" height="26" aria-hidden="true"><path fill="currentColor" d="M3 5h11v9h1.2a3 3 0 0 1 5.6 0H22v-4.2L19.2 7H16V5h3.8L24 9.2V16h-2.2a3 3 0 0 1-5.6 0H9.8a3 3 0 0 1-5.6 0H1V5h2zm4 9a1.5 1.5 0 1 0 0 3 1.5 1.5 0 0 0 0-3zm12 0a1.5 1.5 0 1 0 0 3 1.5 1.5 0 0 0 0-3z"/></svg>
          <span>{{ $delivery > 0 ? 'Delivery charge '.$money($delivery) : 'Free shipping' }}</span>
        </div>
      </div>
      <div class="col">
        <h3>Your order</h3>
        <table class="sum">
          <tr><th>Product</th><th>Subtotal</th></tr>
          <tr><td>{{ $product->name }} <b>× 1</b></td><td>{{ $money($price) }}</td></tr>
          <tr><td>Subtotal</td><td>{{ $money($price) }}</td></tr>
          <tr><td>Shipping</td><td>{{ $delivery > 0 ? $money($delivery) : 'Free!' }}</td></tr>
          <tr class="tot"><td>Total</td><td>{{ $money($total) }}</td></tr>
        </table>
        <div class="paybox">
          <label><input type="radio" checked disabled> Cash on delivery</label>
          <p>Pay with cash upon delivery.</p>
        </div>
        <button type="submit" class="place" id="submitBtn">Place Order {{ $money($total) }}</button>
      </div>
    </form>
    @endif
  </div>
</section>

<section data-section="contact" class="sec">
  <div class="wrap narrow center">
    <h2>যেকোনো প্রয়োজনে যোগাযোগ করুন</h2>
    <div class="contact">
      @if($messenger)<a class="c-msg" href="{{ $messenger }}" target="_blank" rel="noopener" data-clarity-event="messenger_click">মেসেঞ্জারে মেসেজ করুন</a>@endif
      @if($wa)<a class="c-wa" href="https://wa.me/{{ $wa }}" target="_blank" rel="noopener" data-clarity-event="whatsapp_click">WhatsApp করুন</a>@endif
      @if($tel)<a class="c-call" href="tel:{{ $tel }}" data-clarity-event="call_click">কল করুন</a>@endif
    </div>
    <div class="sec-cta"><a href="#order" class="btn-cta" data-order-cta="contact">এখনই অর্ডার করুন <span aria-hidden="true">→</span></a></div>
  </div>
</section>
</main>

<div class="lb" id="lightbox" hidden role="dialog" aria-modal="true" aria-label="ছবি">
  <button type="button" class="lb-x" data-lb-close aria-label="বন্ধ করুন">&times;</button>
  <button type="button" class="lb-nav lb-prev" data-lb-step="-1" aria-label="আগের ছবি">&#8249;</button>
  <img id="lightboxImg" src="" alt="">
  <button type="button" class="lb-nav lb-next" data-lb-step="1" aria-label="পরের ছবি">&#8250;</button>
  <span class="lb-count" id="lightboxCount"></span>
</div>

@unless($recentOrder)
<div class="sticky-order" id="stickyOrder">
  <div class="so-price"><b>{{ $money($total) }}</b>@if($regular > $price)<s>৳ {{ number_format($regular) }}</s>@endif</div>
  <a href="#order" class="so-btn" data-order-cta="sticky" data-goto-form>অর্ডার করুন</a>
</div>
@endunless

<div class="float">
  @if($wa)<a class="f-wa" href="https://wa.me/{{ $wa }}" target="_blank" rel="noopener" aria-label="WhatsApp" data-clarity-event="whatsapp_float">
    <svg viewBox="0 0 24 24" width="28" height="28" aria-hidden="true"><path fill="#fff" d="M12 2a10 10 0 0 0-8.6 15.1L2 22l5-1.3A10 10 0 1 0 12 2zm0 18.2a8.2 8.2 0 0 1-4.2-1.2l-.3-.2-3 .8.8-2.9-.2-.3A8.2 8.2 0 1 1 12 20.2zm4.5-6.1c-.2-.1-1.5-.7-1.7-.8-.2-.1-.4-.1-.6.1l-.8 1c-.1.2-.3.2-.5.1a6.7 6.7 0 0 1-3.3-2.9c-.2-.4.2-.4.7-1.3.1-.2 0-.3 0-.4l-.8-1.8c-.2-.5-.4-.4-.6-.4h-.5a1 1 0 0 0-.7.3 3 3 0 0 0-.9 2.2 5.2 5.2 0 0 0 1.1 2.7 11.8 11.8 0 0 0 4.5 4c1.7.7 2.3.8 3.2.6.5-.1 1.5-.6 1.7-1.2.2-.6.2-1.1.2-1.2-.1-.1-.3-.2-.5-.3z"/></svg>
  </a>@endif
  @if($tel)<a class="f-call" href="tel:{{ $tel }}" aria-label="Call" data-clarity-event="call_float">
    <svg viewBox="0 0 24 24" width="26" height="26" aria-hidden="true"><path fill="#fff" d="M6.6 10.8a15.1 15.1 0 0 0 6.6 6.6l2.2-2.2c.3-.3.7-.4 1-.2 1.1.4 2.3.6 3.6.6.6 0 1 .4 1 1V20c0 .6-.4 1-1 1A17 17 0 0 1 3 4c0-.6.4-1 1-1h3.5c.6 0 1 .4 1 1 0 1.3.2 2.5.6 3.6.1.3 0 .7-.2 1z"/></svg>
  </a>@endif
</div>
@endsection

@section('scripts')
<script id="hh-config" type="application/json">{!! json_encode(['product' => $productData, 'tracking' => $tracking, 'checkoutUrl' => route('checkout.store')], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
<script src="{{ asset('js/tracker.js') }}?v={{ filemtime(public_path('js/tracker.js')) }}" defer></script>
<script src="{{ asset('js/landing.js') }}?v={{ filemtime(public_path('js/landing.js')) }}" defer></script>
@endsection

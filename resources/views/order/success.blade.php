@extends('layouts.store')

@section('title', 'অর্ডার সফল — '.$order->order_number)

@section('head')
<meta name="robots" content="noindex,nofollow">
@endsection

@php($phone = (string) setting('store.phone'))

@section('body')
<div class="strip">🎉 আপনার অর্ডারের জন্য ধন্যবাদ!</div>
<header class="hdr">
  <div class="wrap">
    <a class="brand" href="{{ route('home') }}">
      <img src="{{ asset(ltrim(setting('store.logo'), '/')) }}" alt="{{ setting('store.name') }}" width="34" height="34">
      <span>{{ setting('store.brand') ?: setting('store.name') }}</span>
    </a>
    @if($phone)<a class="hdr-call" href="tel:{{ preg_replace('/[^\d+]/', '', $phone) }}">📞 কল করুন</a>@endif
  </div>
</header>

<main class="wrap">
  <div class="success-hero">
    <div class="tick">✓</div>
    <h1>অর্ডার সফলভাবে গ্রহণ করা হয়েছে!</h1>
    <p style="color:var(--ink2);margin-top:6px">আমাদের প্রতিনিধি শীঘ্রই আপনাকে ফোন করে অর্ডারটি কনফার্ম করবেন।</p>
  </div>

  <div class="invoice" data-clarity-mask="true">
    <div class="inv-head">
      <div>
        <div class="brand"><img src="{{ asset(ltrim(setting('store.logo'), '/')) }}" alt="" width="34" height="34">{{ setting('store.name') }}</div>
        <div style="color:var(--muted);font-size:14px;margin-top:4px">{{ setting('store.address') }}@if($phone) · {{ $phone }}@endif</div>
      </div>
      <div class="inv-meta">
        <div style="font-size:20px;font-weight:700;color:var(--g9)">ইনভয়েস</div>
        <div>অর্ডার নং: <b>{{ $order->order_number }}</b></div>
        <div>তারিখ: <b>{{ $order->created_at->timezone(config('app.timezone'))->format('d M Y, h:i A') }}</b></div>
        <div>স্ট্যাটাস: <span class="status-pill">{{ ['pending' => 'অপেক্ষমাণ', 'processing' => 'প্রক্রিয়াধীন', 'confirmed' => 'কনফার্মড', 'completed' => 'সম্পন্ন', 'cancelled' => 'বাতিল', 'failed' => 'ব্যর্থ'][$order->status] ?? $order->status }}</span></div>
      </div>
    </div>

    <div class="inv-grid">
      <div class="inv-box">
        <h4>ডেলিভারি ঠিকানা</h4>
        <div style="font-weight:600">{{ $order->customer_name }}</div>
        <div>{{ $order->customer_phone }}</div>
        <div style="white-space:pre-line">{{ $order->customer_address }}</div>
      </div>
      <div class="inv-box">
        <h4>পেমেন্ট</h4>
        <div style="font-weight:600">{{ $order->payment_method === 'cod' ? 'ক্যাশ অন ডেলিভারি' : strtoupper($order->payment_method) }}</div>
        <div>পরিশোধযোগ্য: <b>{{ taka($order->total) }}</b></div>
        <div style="color:var(--muted);font-size:14px">পণ্য হাতে পেয়ে মূল্য পরিশোধ করুন</div>
      </div>
    </div>

    <table class="items">
      <thead><tr><th>পণ্য</th><th class="num">দাম</th><th class="num">পরিমাণ</th><th class="num">মোট</th></tr></thead>
      <tbody>
      @foreach($order->items as $item)
        <tr>
          <td>
            <div class="item-p">
              @if($item->image)<img src="{{ str_starts_with($item->image, 'http') ? $item->image : asset($item->image) }}" alt="" width="48" height="48">@endif
              <div><div style="font-weight:600">{{ $item->product_name }}</div>@if($item->package_name)<div style="color:var(--muted);font-size:13.5px">{{ $item->package_name }}</div>@endif</div>
            </div>
          </td>
          <td class="num">{{ taka($item->unit_price) }}</td>
          <td class="num">{{ bn_digits($item->quantity) }}</td>
          <td class="num">{{ taka($item->line_total) }}</td>
        </tr>
      @endforeach
      </tbody>
    </table>

    <div class="totals">
      <div class="row"><span>সাবটোটাল</span><span>{{ taka($order->subtotal) }}</span></div>
      <div class="row"><span>ডেলিভারি চার্জ</span><span>{{ (float) $order->delivery_charge > 0 ? taka($order->delivery_charge) : 'ফ্রি' }}</span></div>
      @if((float) $order->discount > 0)<div class="row"><span>ডিসকাউন্ট</span><span>− {{ taka($order->discount) }}</span></div>@endif
      <div class="row total"><span>সর্বমোট</span><span>{{ taka($order->total) }}</span></div>
    </div>

    <div class="inv-actions">
      <button type="button" class="btn btn-green" onclick="window.print()">🖨️ ইনভয়েস প্রিন্ট করুন</button>
      <a class="btn btn-ghost" href="{{ route('home') }}">হোমপেজে ফিরে যান</a>
    </div>
    <p style="text-align:center;color:var(--muted);font-size:14px;margin-top:14px">যেকোনো প্রয়োজনে কল করুন{{ $phone ? ': '.$phone : '' }} · অর্ডার নং {{ $order->order_number }} উল্লেখ করুন</p>
  </div>
</main>
@endsection

@section('scripts')
@if($purchasePixel && $pixelId)
{{-- Rendered only on the first visit right after checkout (server-side one-time flag).
     Same event_id as the Conversions API Purchase → Meta deduplicates. --}}
<script>
(function () {
  var cfg = {!! json_encode(['pixelId' => $pixelId] + $purchasePixel, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) !!};
  !function (f, b, e, v, n, t, s) {
    if (f.fbq) return; n = f.fbq = function () { n.callMethod ? n.callMethod.apply(n, arguments) : n.queue.push(arguments); };
    if (!f._fbq) f._fbq = n; n.push = n; n.loaded = !0; n.version = '2.0'; n.queue = []; t = b.createElement(e); t.async = !0;
    t.src = v; s = b.getElementsByTagName(e)[0]; s.parentNode.insertBefore(t, s);
  }(window, document, 'script', 'https://connect.facebook.net/en_US/fbevents.js');
  fbq.disablePushState = true; // no extra automatic PageView when the URL changes (#order)
  fbq('set', 'autoConfig', false, cfg.pixelId);
  fbq('init', cfg.pixelId, cfg.advancedMatching);
  fbq('track', 'Purchase', cfg.params, { eventID: cfg.eventId });
})();
</script>
@endif
@if($clarityId)
<script>
(function () {
  var mode = {!! json_encode((string) \App\Support\Consent::mode()) !!};
  var m = document.cookie.match('(?:^|; )hh_consent=([^;]*)'), choice = m ? decodeURIComponent(m[1]) : null;
  if (mode === 'opt_in' ? choice !== 'granted' : choice === 'denied') return;
  (function (c, l, a, r, i, t, y) {
    c[a] = c[a] || function () { (c[a].q = c[a].q || []).push(arguments); };
    t = l.createElement(r); t.async = 1; t.src = 'https://www.clarity.ms/tag/' + i;
    y = l.getElementsByTagName(r)[0]; y.parentNode.insertBefore(t, y);
  })(window, document, 'clarity', 'script', {!! json_encode($clarityId) !!});
  if (mode !== 'off') window.clarity('consent');
  window.clarity('event', 'order_success_view');
})();
</script>
@endif
@endsection

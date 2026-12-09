@extends('admin.layout')
@section('title', 'Order '.$order->order_number)
@section('content')
<div class="top">
  <h1>Order <span class="mono">{{ $order->order_number }}</span></h1>
  <div>
    <a class="btn" href="{{ route('order.success', $order) }}" target="_blank" rel="noopener">Invoice ↗</a>
    <a class="btn" href="{{ route('admin.orders.index') }}">← Orders</a>
  </div>
</div>

<div class="row2">
  <div class="card">
    <h2>Customer</h2>
    <dl class="kv">
      <dt>Name</dt><dd>{{ $order->customer_name }}</dd>
      <dt>Phone</dt><dd class="mono"><a href="tel:{{ $order->customer_phone }}">{{ $order->customer_phone }}</a></dd>
      <dt>Address</dt><dd style="white-space:pre-line">{{ $order->customer_address }}</dd>
      <dt>Placed</dt><dd>{{ $order->created_at->format('d M Y, H:i:s') }}</dd>
      <dt>Payment</dt><dd>Cash on delivery</dd>
    </dl>
  </div>
  <div class="card">
    <h2>Bizmation</h2>
    <dl class="kv">
      <dt>Status</dt><dd><span class="b {{ $order->bizmation_status }}">{{ $order->bizmation_status }}</span></dd>
      <dt>Bizmation ID</dt><dd class="mono">{{ $order->bizmation_order_id ?: '—' }}</dd>
      @if($order->bizmation_last_error)<dt>Error</dt><dd style="color:var(--red)">{{ $order->bizmation_last_error }}</dd>@endif
    </dl>
  </div>
</div>

<div class="card">
  <h2>Items</h2>
  <table class="t">
    <tr><th>Product</th><th>Unit price</th><th>Qty</th><th>Line total</th></tr>
    @foreach($order->items as $i)
    <tr><td>{{ $i->product_name }}</td><td>{{ number_format((float) $i->unit_price, 2) }}</td><td>{{ $i->quantity }}</td><td>{{ number_format((float) $i->line_total, 2) }}</td></tr>
    @endforeach
    <tr><td colspan="3" style="text-align:right">Delivery</td><td>{{ number_format((float) $order->delivery_charge, 2) }}</td></tr>
    <tr><td colspan="3" style="text-align:right"><b>Total ({{ $order->currency }})</b></td><td><b>{{ number_format((float) $order->total, 2) }}</b></td></tr>
  </table>
</div>

<div class="card">
  <h2>Ad attribution</h2>
  <dl class="kv">
    <dt>UTM</dt><dd>@forelse($order->utm ?? [] as $k => $v){{ $k }}={{ $v }}<br>@empty — @endforelse</dd>
    <dt>Facebook click (fbc)</dt><dd class="mono">{{ $order->fbc ?: '—' }}</dd>
    <dt>Landing URL</dt><dd class="mono">{{ $order->landing_url ?: '—' }}</dd>
    <dt>Purchase event_id</dt><dd class="mono">{{ $order->purchase_event_id }}</dd>
  </dl>
</div>
@endsection

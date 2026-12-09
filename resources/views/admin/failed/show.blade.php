@extends('admin.layout')
@section('title', 'Incomplete order #'.$f->id)
@section('content')
<div class="top">
  <h1>Incomplete order #{{ $f->id }}</h1>
  <a class="btn" href="{{ route('admin.failed.index') }}">← Back</a>
</div>
<div class="row2">
  <div class="card">
    <h2>Customer</h2>
    <dl class="kv">
      <dt>Name</dt><dd>{{ $f->customer_name }}</dd>
      <dt>Phone</dt><dd class="mono"><a href="tel:{{ $f->customer_phone }}">{{ $f->customer_phone }}</a></dd>
      <dt>Address</dt><dd style="white-space:pre-line">{{ $f->customer_address }}</dd>
      <dt>Product</dt><dd>{{ $f->product_name ?: '—' }} × {{ $f->quantity }}</dd>
      <dt>Value</dt><dd>{{ number_format((float) $f->total, 2) }}</dd>
      <dt>Captured</dt><dd>{{ $f->created_at->format('d M Y, H:i:s') }}</dd>
      <dt>Reason</dt><dd>{{ \App\Models\FailedOrder::REASONS[$f->reason] ?? $f->reason }}</dd>
      <dt>Ordered later</dt><dd>@if($f->convertedOrder)<a href="{{ route('admin.orders.show', $f->convertedOrder->id) }}">{{ $f->convertedOrder->order_number }}</a>@else no @endif</dd>
    </dl>
  </div>
  <div class="card">
    <h2>Bizmation</h2>
    <dl class="kv">
      <dt>Status</dt><dd><span class="b {{ $f->bizmation_status }}">{{ $f->bizmation_status }}</span></dd>
      @if($f->bizmation_last_error)<dt>Error</dt><dd style="color:var(--red)">{{ $f->bizmation_last_error }}</dd>@endif
    </dl>
    <h2 style="margin-top:16px">Ad attribution</h2>
    <dl class="kv">
      <dt>UTM</dt><dd>@forelse($f->utm ?? [] as $k => $v){{ $k }}={{ $v }}<br>@empty — @endforelse</dd>
      <dt>Landing URL</dt><dd class="mono">{{ $f->landing_url ?: '—' }}</dd>
    </dl>
  </div>
</div>
@endsection

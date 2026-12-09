@extends('admin.layout')
@section('title', 'Incomplete orders')
@section('content')
<div class="top"><h1>Incomplete orders <span class="muted" style="font-size:14px;font-weight:400">({{ number_format($items->total()) }})</span></h1></div>
<p class="muted">Visitors who filled in name, phone and address but did not place the order. These are also sent to Bizmation as failed orders.</p>
<form class="filters" method="get">
  <div><label>Search</label><input type="search" name="q" value="{{ request('q') }}" placeholder="Name or phone"></div>
  <button class="btn p">Search</button>
</form>
<div class="tw">
<table class="t">
  <tr><th>#</th><th>Date</th><th>Customer</th><th>Address</th><th>Reason</th><th>Ordered later</th><th>Bizmation</th></tr>
  @forelse($items as $f)
  <tr>
    <td><a href="{{ route('admin.failed.show', $f) }}">#{{ $f->id }}</a></td>
    <td class="muted">{{ $f->created_at->format('d M y, H:i') }}</td>
    <td>{{ $f->customer_name }}<br><a class="mono" href="tel:{{ $f->customer_phone }}">{{ $f->customer_phone }}</a></td>
    <td>{{ \Illuminate\Support\Str::limit($f->customer_address, 60) }}</td>
    <td><span class="b">{{ $reasons[$f->reason] ?? $f->reason }}</span></td>
    <td>@if($f->converted_order_id)<a href="{{ route('admin.orders.show', $f->converted_order_id) }}" class="b green">yes</a>@else — @endif</td>
    <td><span class="b {{ $f->bizmation_status }}">{{ $f->bizmation_status }}</span></td>
  </tr>
  @empty
  <tr><td colspan="7" class="muted">Nothing here.</td></tr>
  @endforelse
</table>
</div>
{{ $items->links() }}
@endsection

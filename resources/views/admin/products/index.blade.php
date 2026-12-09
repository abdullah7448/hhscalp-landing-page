@extends('admin.layout')
@section('title', 'Products')
@section('content')
<div class="top">
  <h1>Products</h1>
  <a class="btn p" href="{{ route('admin.products.create') }}">+ Add product</a>
</div>
<p class="muted">Name, Product ID and category are sent to Meta with every event (content_name, content_ids, content_category). The price is what the customer is charged.</p>
<div class="tw">
<table class="t">
  <tr><th></th><th>Name</th><th>Product ID</th><th>Category</th><th>Price</th><th>Status</th><th></th></tr>
  @forelse($products as $p)
  <tr>
    <td style="width:56px">@if($p->imageUrl())<img src="{{ $p->imageUrl() }}" alt="" width="44" height="44" style="border-radius:6px;object-fit:cover">@endif</td>
    <td><b>{{ $p->name }}</b>@if($p->id === $landingId)<br><span class="b green">On landing page</span>@endif</td>
    <td class="mono">{{ $p->contentId() }}</td>
    <td>{{ $p->category?->name ?: '—' }}</td>
    <td>৳{{ number_format($p->price(), 2) }}@if($p->sale_price !== null)<br><s class="muted">৳{{ number_format((float) $p->regular_price, 2) }}</s>@endif</td>
    <td><span class="b {{ $p->is_active ? 'green' : 'gray' }}">{{ $p->is_active ? 'Active' : 'Hidden' }}</span></td>
    <td style="white-space:nowrap">
      <a class="btn sm" href="{{ route('admin.products.edit', $p) }}">Edit</a>
      @if($p->id !== $landingId)
      <form class="inline" method="post" action="{{ route('admin.products.destroy', $p) }}" onsubmit="return confirm('Delete this product?')">@csrf @method('DELETE')<button class="btn sm d">Delete</button></form>
      @endif
    </td>
  </tr>
  @empty
  <tr><td colspan="7" class="muted">No products yet.</td></tr>
  @endforelse
</table>
</div>
@endsection

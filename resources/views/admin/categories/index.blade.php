@extends('admin.layout')
@section('title', 'Categories')
@section('content')
<div class="top">
  <h1>Categories</h1>
  <a class="btn p" href="{{ route('admin.categories.create') }}">+ Add category</a>
</div>
<p class="muted">The product's category is sent to Meta as content_category.</p>
<div class="tw">
<table class="t">
  <tr><th>Name</th><th>Products</th><th>Status</th><th></th></tr>
  @forelse($categories as $c)
  <tr>
    <td><b>{{ $c->name }}</b></td>
    <td>{{ $c->products_count }}</td>
    <td><span class="b {{ $c->is_active ? 'green' : 'gray' }}">{{ $c->is_active ? 'Active' : 'Hidden' }}</span></td>
    <td style="white-space:nowrap">
      <a class="btn sm" href="{{ route('admin.categories.edit', $c) }}">Edit</a>
      <form class="inline" method="post" action="{{ route('admin.categories.destroy', $c) }}" onsubmit="return confirm('Delete this category? Its products stay, without a category.')">@csrf @method('DELETE')<button class="btn sm d">Delete</button></form>
    </td>
  </tr>
  @empty
  <tr><td colspan="4" class="muted">No categories yet.</td></tr>
  @endforelse
</table>
</div>
@endsection

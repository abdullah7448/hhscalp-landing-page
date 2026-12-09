@extends('admin.layout')
@section('title', $product->exists ? 'Edit product' : 'Add product')
@section('content')
@php($val = fn ($f) => old($f, $product->{$f}))
<div class="top">
  <h1>{{ $product->exists ? 'Edit product' : 'Add product' }}</h1>
  <a class="btn" href="{{ route('admin.products.index') }}">← Products</a>
</div>
<form method="post" enctype="multipart/form-data" action="{{ $product->exists ? route('admin.products.update', $product) : route('admin.products.store') }}">
  @csrf @if($product->exists) @method('PUT') @endif
  <div class="card">
    <h2>Product (sent to Meta and Bizmation)</h2>
    <div class="row2">
      <div class="fg">
        <label for="name">Product name *</label>
        <input type="text" id="name" name="name" value="{{ $val('name') }}" required maxlength="190">
        <div class="h">Meta: content_name. Shown in the order form summary.</div>
      </div>
      <div class="fg">
        <label for="sku">Product ID (SKU)</label>
        <input type="text" id="sku" name="sku" value="{{ $val('sku') }}" maxlength="64" placeholder="e.g. HSCC">
        <div class="h">Meta: content_ids. Must match the ID in your Meta catalog if you use one.</div>
      </div>
    </div>
    <div class="row2">
      <div class="fg">
        <label for="category_id">Category</label>
        <select id="category_id" name="category_id">
          <option value="">— None —</option>
          @foreach($categories as $c)
          <option value="{{ $c->id }}" @selected((string) old('category_id', $product->category_id) === (string) $c->id)>{{ $c->name }}</option>
          @endforeach
        </select>
        <div class="h">Meta: content_category. <a href="{{ route('admin.categories.create') }}">Add a category</a></div>
      </div>
      <div class="fg">
        <label for="bizmation_title">Bizmation product title</label>
        <input type="text" id="bizmation_title" name="bizmation_title" value="{{ $val('bizmation_title') }}" maxlength="190" placeholder="{{ $product->name ?: 'Same as product name' }}">
        <div class="h">Must match the product title in Bizmation. Blank = product name.</div>
      </div>
    </div>
  </div>

  <div class="card">
    <h2>Price</h2>
    <div class="row3">
      <div class="fg">
        <label for="regular_price">Regular price (৳) *</label>
        <input type="number" id="regular_price" name="regular_price" step="0.01" min="0" value="{{ $val('regular_price') }}" required>
      </div>
      <div class="fg">
        <label for="sale_price">Offer price (৳)</label>
        <input type="number" id="sale_price" name="sale_price" step="0.01" min="0" value="{{ $val('sale_price') }}">
        <div class="h">Customer pays this if set.</div>
      </div>
      <div class="fg">
        <label for="max_quantity">Max quantity per order</label>
        <input type="number" id="max_quantity" name="max_quantity" min="1" max="50" value="{{ $val('max_quantity') }}">
      </div>
    </div>
    <label class="chk"><input type="checkbox" name="track_stock" value="1" @checked(old('track_stock', $product->track_stock))> Track stock</label>
    <div class="fg" style="max-width:220px">
      <label for="stock">Stock</label>
      <input type="number" id="stock" name="stock" min="0" value="{{ $val('stock') ?? 0 }}">
    </div>
  </div>

  <div class="card">
    <h2>Image &amp; visibility</h2>
    <div class="fg">
      <label for="image">Product image (jpg, png, webp, max 3 MB)</label>
      @if($product->imageUrl())<img src="{{ $product->imageUrl() }}" alt="" width="90" style="border-radius:8px;margin:4px 0 8px">@endif
      <input type="file" id="image" name="image" accept="image/jpeg,image/png,image/webp">
    </div>
    <label class="chk"><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $product->is_active))> Active (can be ordered)</label>
    <label class="chk"><input type="checkbox" name="on_landing" value="1" @checked(old('on_landing', $onLanding))> Sell this product on the landing page</label>
  </div>
  <button class="btn p" type="submit">Save product</button>
</form>
@endsection

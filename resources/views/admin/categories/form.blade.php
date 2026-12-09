@extends('admin.layout')
@section('title', $category->exists ? 'Edit category' : 'Add category')
@section('content')
<div class="top">
  <h1>{{ $category->exists ? 'Edit category' : 'Add category' }}</h1>
  <a class="btn" href="{{ route('admin.categories.index') }}">← Categories</a>
</div>
<form method="post" action="{{ $category->exists ? route('admin.categories.update', $category) : route('admin.categories.store') }}" class="card" style="max-width:520px">
  @csrf @if($category->exists) @method('PUT') @endif
  <div class="fg">
    <label for="name">Name *</label>
    <input type="text" id="name" name="name" value="{{ old('name', $category->name) }}" required maxlength="120">
  </div>
  <div class="fg">
    <label for="sort_order">Sort order</label>
    <input type="number" id="sort_order" name="sort_order" min="0" value="{{ old('sort_order', $category->sort_order ?? 0) }}" style="max-width:140px">
  </div>
  <label class="chk"><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $category->is_active))> Active</label>
  <button class="btn p" type="submit">Save category</button>
</form>
@endsection

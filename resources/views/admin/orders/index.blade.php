@extends('admin.layout')
@section('title', 'Orders')
@section('content')
<div class="top">
  <h1>Orders <span class="muted" style="font-size:14px;font-weight:400">({{ number_format($orders->total()) }})</span></h1>
  <a class="btn" href="{{ route('admin.orders.export', request()->query()) }}">⬇ Export CSV</a>
</div>
<form class="filters" method="get">
  <div><label>Search</label><input type="search" name="q" value="{{ request('q') }}" placeholder="Order #, phone or name"></div>
  <div><label>From</label><input type="date" name="from" value="{{ request('from') }}"></div>
  <div><label>To</label><input type="date" name="to" value="{{ request('to') }}"></div>
  <button class="btn p">Search</button>
</form>
<div class="tw">@include('admin.orders._table', ['orders' => $orders])</div>
{{ $orders->links() }}
@endsection

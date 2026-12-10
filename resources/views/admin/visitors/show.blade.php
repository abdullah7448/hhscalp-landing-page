@extends('admin.layout')
@section('title', 'Visitor '.substr($visitor->uuid, 0, 8))
@section('content')
<div class="top"><h1>Visitor timeline</h1><a class="btn" href="{{ route('admin.visitors.index') }}">← Visitors</a></div>
<div class="card">@include('admin.visitors._timeline')</div>
@endsection

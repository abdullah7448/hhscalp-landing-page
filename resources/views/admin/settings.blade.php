@extends('admin.layout')
@section('title', 'Settings')
@section('content')
@php
  $on = fn ($k) => $s->bool($k) ? 'checked' : '';
  $val = fn ($k, $f) => old($f, (string) $s->get($k, ''));
@endphp
<div class="top"><h1>Settings</h1></div>


<form method="post" action="{{ route('admin.settings.update') }}" autocomplete="off">
  @csrf @method('PUT')

  <div class="card">
    <h2>Meta Pixel + Conversions API</h2>
    <label class="chk"><input type="checkbox" name="meta_enabled" value="1" {{ $on('meta.enabled') }}> Enable Meta tracking</label>
    <div class="row2">
      <div class="fg">
        <label for="meta_pixel_id">Pixel ID</label>
        <input type="text" id="meta_pixel_id" name="meta_pixel_id" value="{{ $val('meta.pixel_id', 'meta_pixel_id') }}" inputmode="numeric">
      </div>
      <div class="fg">
        <label for="meta_access_token">Conversions API access token</label>
        <input type="password" id="meta_access_token" name="meta_access_token" value="" placeholder="{{ $s->masked('meta.access_token') ? 'Saved ('.$s->masked('meta.access_token').') — leave blank to keep' : 'Paste token' }}">
        @if($s->masked('meta.access_token'))<label class="chk h"><input type="checkbox" name="clear_meta_access_token" value="1"> Remove saved token</label>@endif
        <div class="h">Stored encrypted. Never shown on the website.</div>
      </div>
    </div>
    <div class="fg">
      <label for="meta_test_event_code">Test event code <span class="muted">(only while testing)</span></label>
      <input type="text" id="meta_test_event_code" name="meta_test_event_code" value="{{ $val('meta.test_event_code', 'meta_test_event_code') }}" placeholder="TEST12345" style="max-width:260px">
      <div class="h">From Events Manager → Test events. <b>Clear it before running ads</b>: while set, events only show under Test events.</div>
    </div>
    <div class="row2">
      <div>
        <label class="chk"><input type="checkbox" name="meta_browser_enabled" value="1" {{ $on('meta.browser_enabled') }}> Browser Pixel</label>
        <label class="chk"><input type="checkbox" name="meta_server_enabled" value="1" {{ $on('meta.server_enabled') }}> Server events (Conversions API)</label>
      </div>
      <div>
        @foreach($events as $e)
        <label class="chk"><input type="checkbox" name="event_{{ $e }}" value="1" {{ $on('meta.event.'.$e) }}> {{ $e }}</label>
        @endforeach
      </div>
    </div>
  </div>

  <div class="card">
    <h2>Microsoft Clarity</h2>
    <label class="chk"><input type="checkbox" name="clarity_enabled" value="1" {{ $on('clarity.enabled') }}> Enable Clarity</label>
    <div class="fg">
      <label for="clarity_project_id">Project ID</label>
      <input type="text" id="clarity_project_id" name="clarity_project_id" value="{{ $val('clarity.project_id', 'clarity_project_id') }}" style="max-width:260px">
      <div class="h">Clarity → Settings → Overview. Order form fields are masked in recordings.</div>
    </div>
  </div>

  <div class="card">
    <h2>Bizmation</h2>
    <label class="chk"><input type="checkbox" name="bizmation_enabled" value="1" {{ $on('bizmation.enabled') }}> Send orders to Bizmation</label>
    <label class="chk"><input type="checkbox" name="capture_incomplete" value="1" {{ $on('checkout.capture_abandoned') }}> Send incomplete checkouts as failed orders</label>
    <div class="row2">
      <div class="fg">
        <label for="bizmation_access_token">Access token</label>
        <input type="password" id="bizmation_access_token" name="bizmation_access_token" value="" placeholder="{{ $s->masked('bizmation.access_token') ? 'Saved ('.$s->masked('bizmation.access_token').') — leave blank to keep' : 'Paste token' }}">
        @if($s->masked('bizmation.access_token'))<label class="chk h"><input type="checkbox" name="clear_bizmation_access_token" value="1"> Remove saved token</label>@endif
      </div>
      <div class="fg">
        <label for="bizmation_inventory_id">Inventory ID</label>
        <input type="text" id="bizmation_inventory_id" name="bizmation_inventory_id" value="{{ $val('bizmation.inventory_id', 'bizmation_inventory_id') }}" inputmode="numeric">
      </div>
    </div>
    <p class="muted" style="margin:0">API address is fixed as in the Bizmation documentation: <span class="mono">https://api.bizmation.io/api/orders/store</span> (orders) and <span class="mono">/api/orders/custom-ft</span> (failed orders). The same token is used for both.</p>
  </div>

  <div class="card">
    <h2>Developer test link</h2>
    <p class="muted" style="margin-top:0">A customer can order once per 24 hours from one browser. Open this link once in your browser to place test orders without that limit (lasts 30 days). Do not share it.</p>
    @if(\App\Support\OrderGuard::key() !== '')
      <div class="fg">
        <input type="text" readonly value="{{ url('/') }}/?tester={{ \App\Support\OrderGuard::key() }}" onclick="this.select()" class="mono">
        <div class="h">Leave tester mode: <span class="mono">{{ url('/') }}/?tester=off</span></div>
      </div>
      <label class="chk"><input type="checkbox" name="new_tester_key" value="1"> Make a new link (the old link stops working)</label>
    @else
      <label class="chk"><input type="checkbox" name="new_tester_key" value="1"> Create a test link</label>
    @endif
  </div>

  <button class="btn p" type="submit">Save settings</button>
</form>
@endsection

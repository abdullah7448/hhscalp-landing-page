@extends('admin.layout')
@section('title', 'Marketing data')
@section('content')
@php
  $cur = setting('store.currency_symbol');
  $in = collect(request()->only(['q', 'from', 'to', 'source', 'campaign', 'adset', 'content']))->filter(fn ($v) => is_string($v) && $v !== '');
  $labels = ['source' => 'Source', 'campaign' => 'Campaign', 'adset' => 'Ad set', 'content' => 'Content'];
  $rowUrl = fn ($g) => route('admin.marketing.index', array_merge($in->all(), ['campaign' => $g->ad_campaign ?? $none, 'adset' => $g->ad_adset ?? $none]));
@endphp
<div class="top">
  <h1>Marketing data <span class="muted" style="font-size:14px;font-weight:400">which ad each order came from</span></h1>
  <a class="btn" href="{{ route('admin.marketing.export', $in->all()) }}">⬇ Export CSV</a>
</div>

<form class="filters" method="get">
  <div><label for="mq">Search</label><input id="mq" type="search" name="q" value="{{ $in->get('q') }}" placeholder="Order ID, name, phone, address"></div>
  <div><label for="mfrom">From</label><input id="mfrom" type="date" name="from" value="{{ $in->get('from') }}"></div>
  <div><label for="mto">To</label><input id="mto" type="date" name="to" value="{{ $in->get('to') }}"></div>
  @foreach($labels as $key => $label)
  <div><label for="m{{ $key }}">{{ $label }}</label>
    <select id="m{{ $key }}" name="{{ $key }}" style="max-width:220px">
      <option value="">All</option>
      @foreach($options[$key] as $o)<option value="{{ $o }}" @selected($in->get($key) === $o)>{{ $o }}</option>@endforeach
      @if($key !== 'source')<option value="{{ $none }}" @selected($in->get($key) === $none)>(not known)</option>@endif
    </select>
  </div>
  @endforeach
  <button class="btn p">Apply</button>
  @if($in->isNotEmpty())<a class="btn" href="{{ route('admin.marketing.index') }}">Clear</a>@endif
</form>

<div class="stats">
  <div class="stat"><div class="l">Orders</div><div class="v">{{ number_format($totals['orders']) }}</div></div>
  <div class="stat"><div class="l">Sales</div><div class="v">{{ $cur }}{{ number_format($totals['sales']) }}</div></div>
  <div class="stat"><div class="l">Campaign known</div><div class="v">{{ number_format($totals['known']) }}</div></div>
  <div class="stat"><div class="l">Campaign not known</div><div class="v">{{ number_format($totals['orders'] - $totals['known']) }}</div></div>
</div>

@if($groups->isNotEmpty())
<div class="card">
  <h2>Orders by campaign and ad set</h2>
  <div class="tw" style="margin:0">
  <table class="t">
    <thead><tr><th>Campaign</th><th>Ad set</th><th>Orders</th><th>Sales</th><th>Last order</th></tr></thead>
    <tbody>
    @foreach($groups as $g)
    <tr>
      <td><a href="{{ $rowUrl($g) }}">{{ $g->ad_campaign ?? '(not known)' }}</a></td>
      <td>{{ $g->ad_adset ?? '—' }}</td>
      <td><b>{{ number_format($g->orders) }}</b></td>
      <td>{{ $cur }}{{ number_format((float) $g->sales) }}</td>
      <td class="muted">{{ \Illuminate\Support\Carbon::parse($g->last_order)->timezone($tz)->format('d M y, h:i A') }}</td>
    </tr>
    @endforeach
    </tbody>
  </table>
  </div>
</div>
@endif

<div class="tw">
<table class="t" style="min-width:1250px">
  <thead><tr><th>Order ID</th><th>Name &amp; phone</th><th>Address</th><th>Total</th><th>Source</th><th>Campaign</th><th>Ad set</th><th>Ad / content</th><th>Placement</th><th>Meta Purchase</th></tr></thead>
  <tbody>
  @forelse($orders as $o)
    @php($ev = $o->trackingEvents->first())
    <tr>
      <td><a class="mono" href="{{ route('admin.orders.show', $o->id) }}">{{ $o->order_number }}</a><br><span class="muted" style="white-space:nowrap">{{ $o->created_at->timezone($tz)->format('d M y, h:i A') }}</span></td>
      <td>{{ $o->customer_name }}<br><a class="mono" href="tel:{{ $o->customer_phone }}">{{ $o->customer_phone }}</a></td>
      <td style="max-width:230px">{{ $o->customer_address }}</td>
      <td style="white-space:nowrap">{{ $cur }}{{ number_format((float) $o->total) }}<br><span class="muted">× {{ $o->items->sum('quantity') }}</span></td>
      <td>{{ $o->ad_source ?? '—' }}</td>
      <td style="max-width:200px"><b>{{ $o->ad_campaign ?? '—' }}</b></td>
      <td style="max-width:180px">{{ $o->ad_adset ?? '—' }}</td>
      <td style="max-width:200px">{{ $o->ad_name ?? $o->ad_content ?? '—' }}@if($o->ad_name && $o->ad_content && $o->ad_content !== $o->ad_name)<br><span class="muted">{{ $o->ad_content }}</span>@endif</td>
      <td>{{ $o->ad_placement ?? '—' }}</td>
      <td>
        @if($ev)<span class="b {{ $ev->status }}" title="{{ $ev->last_error }}">Server: {{ $ev->status }}</span><br><span class="muted">Browser: {{ $ev->browser_sent ? 'yes' : 'no' }}</span>
        @else<span class="muted">Not tracked</span>@endif
      </td>
    </tr>
  @empty
    <tr><td colspan="10" class="muted">No orders found.</td></tr>
  @endforelse
  </tbody>
</table>
</div>
{{ $orders->links() }}

<details class="card" @if($totals['orders'] > 0 && $totals['known'] === 0) open @endif>
  <summary><b>Campaign or ad set empty? Add this to the ads</b></summary>
  <p>Ads Manager → open the ad → Tracking → <b>URL parameters</b> → paste this line in every ad:</p>
@verbatim
  <pre>utm_source=facebook&amp;utm_medium=paid&amp;utm_campaign={{campaign.name}}&amp;utm_content={{ad.name}}&amp;campaign_id={{campaign.id}}&amp;adset_name={{adset.name}}&amp;adset_id={{adset.id}}&amp;ad_name={{ad.name}}&amp;ad_id={{ad.id}}&amp;placement={{placement}}</pre>
@endverbatim
  <p class="muted">Facebook only passes the click ID on its own. The campaign, ad set and ad names reach this page through these parameters. Orders made before they were added cannot be filled in later.</p>
</details>
@endsection

@extends('admin.layout')
@section('title', 'Visitors')
@section('content')
@php
  use App\Models\Visitor;
  use Illuminate\Support\Str;
  $dur = fn ($s) => Visitor::duration((int) $s);
  $statusCls = ['completed' => 'green', 'failed' => 'red', 'browsing' => 'gray'];
  $q = fn (array $extra) => route('admin.visitors.index', array_merge(request()->only(['from', 'to', 'campaign', 'content']), $extra));
@endphp
<div class="top">
  <h1>Visitors <span class="muted" style="font-size:14px;font-weight:400">({{ number_format($visitors->total()) }})</span></h1>
  <a class="btn" href="{{ route('admin.visitors.export', request()->query()) }}">⬇ Export CSV (Custom Audience)</a>
</div>

<div class="stats vstats">
  @foreach([
    'all' => ['All visitors', []], 'facebook' => ['From Facebook', ['source' => 'facebook']], 'identified' => ['Identified (phone)', ['who' => 'identified']],
    'returning' => ['Returning', ['who' => 'returning']], 'video' => ['Watched video', ['video' => 1]],
    'failed' => ['Failed orders', ['status' => 'failed']], 'completed' => ['Orders', ['status' => 'completed']],
  ] as $k => [$label, $extra])
  <a class="stat" href="{{ $q($extra) }}"><div class="l">{{ $label }}</div><div class="v">{{ number_format($totals[$k]) }}</div></a>
  @endforeach
  <div class="stat"><div class="l">Avg. time on site</div><div class="v">{{ $dur($totals['avg_time']) }}</div></div>
</div>

<form class="filters" method="get">
  <div><label>Facebook campaign</label>
    <select name="campaign" onchange="this.form.content && (this.form.content.value='');this.form.submit()"><option value="">All campaigns</option>
      @foreach($options['campaigns'] as $c)<option value="{{ $c }}" @selected(request('campaign') === $c)>{{ Str::limit($c, 50) }}</option>@endforeach
    </select></div>
  <div><label>Content / ad</label>
    <select name="content"><option value="">All content</option>
      @foreach($options['contents'] as $c)<option value="{{ $c }}" @selected(request('content') === $c)>{{ Str::limit($c, 50) }}</option>@endforeach
    </select></div>
  <div><label>From</label><input type="date" name="from" value="{{ request('from') }}"></div>
  <div><label>To</label><input type="date" name="to" value="{{ request('to') }}"></div>
  <div><label>Search</label><input type="search" name="q" value="{{ request('q') }}" placeholder="Name, phone or visitor ID"></div>
  <div><label>Visitor</label>
    <select name="who"><option value="">All</option>
      @foreach(['identified' => 'Identified', 'anonymous' => 'Anonymous', 'returning' => 'Returning', 'new' => 'New'] as $k => $l)<option value="{{ $k }}" @selected(request('who') === $k)>{{ $l }}</option>@endforeach
    </select></div>
  <div><label>Order status</label>
    <select name="status"><option value="">All</option>
      @foreach(Visitor::STATUSES as $k => $l)<option value="{{ $k }}" @selected(request('status') === $k)>{{ $l }}</option>@endforeach
    </select></div>
  <div><label>Last section</label>
    <select name="section"><option value="">All</option>
      @foreach(Visitor::SECTIONS as $k => $l)<option value="{{ $k }}" @selected(request('section') === $k)>{{ $l }}</option>@endforeach
    </select></div>
  <div><label>Sort by</label>
    <select name="sort">
      @foreach(['recent' => 'Last seen', 'time' => 'Time on site', 'video' => 'Video watched', 'scroll' => 'Scroll depth', 'visits' => 'Visits', 'clicks' => 'Clicks'] as $k => $l)<option value="{{ $k }}" @selected(request('sort', 'recent') === $k)>{{ $l }}</option>@endforeach
    </select></div>
  <input type="hidden" name="source" value="{{ request('source') }}">
  <label class="chk" style="margin:0 0 8px"><input type="checkbox" name="video" value="1" @checked(request('video') === '1')> Watched video</label>
  <button class="btn p">Filter</button>
  @if(request()->query())<a class="btn" href="{{ route('admin.visitors.index') }}">Reset</a>@endif
</form>

@if($campaigns->isNotEmpty())
<details class="card camp" open>
  <summary><b>Facebook campaign &amp; content performance</b> <span class="muted">— click a row to filter</span></summary>
  <div class="tw">
  <table class="t">
    <tr><th>Campaign</th><th>Content / ad</th><th class="num">Visitors</th><th class="num">Identified</th><th class="num">Orders</th><th class="num">Conv.</th><th class="num">Failed</th><th class="num">Avg. time</th><th class="num">Avg. video</th><th class="num">Avg. scroll</th></tr>
    @foreach($campaigns as $c)
    <tr class="crow" data-href="{{ $q(['campaign' => $c->utm_campaign, 'content' => $c->utm_content]) }}">
      <td><b>{{ Str::limit($c->utm_campaign, 40) }}</b></td>
      <td>{{ $c->utm_content ? Str::limit($c->utm_content, 40) : '—' }}</td>
      <td class="num">{{ number_format($c->visitors) }}</td>
      <td class="num">{{ number_format($c->identified) }}</td>
      <td class="num"><b>{{ number_format($c->orders) }}</b></td>
      <td class="num">{{ $c->visitors ? round($c->orders / $c->visitors * 100, 1) : 0 }}%</td>
      <td class="num">{{ number_format($c->failed) }}</td>
      <td class="num">{{ $dur($c->avg_time) }}</td>
      <td class="num">{{ $dur($c->avg_video) }}</td>
      <td class="num">{{ round($c->avg_scroll) }}%</td>
    </tr>
    @endforeach
  </table>
  </div>
</details>
@endif

<div class="tw">
<table class="t vt">
  <tr><th>Visitor</th><th>Campaign / content</th><th>Time on site</th><th>Videos watched</th><th>Scroll &amp; last section</th><th>Last click</th><th>Status</th></tr>
  @forelse($visitors as $v)
  @php($vids = $v->videos())
  <tr class="vrow" data-href="{{ route('admin.visitors.show', $v) }}" tabindex="0">
    <td>
      @if($v->name || $v->phone)<b>{{ $v->name ?: '—' }}</b><br><span class="mono">{{ $v->phone }}</span>
      @else<span class="muted">Anonymous</span> <span class="mono muted">#{{ substr($v->uuid, 0, 6) }}</span>@endif
      <div class="tags">@if($v->isReturning())<span class="b amber">Returning · {{ $v->visits }}</span>@else<span class="b gray">New</span>@endif</div>
    </td>
    <td>
      <span class="b src">{{ Str::limit($v->sourceLabel(), 18) }}</span>
      @if($v->campaignLabel())<div class="cl" title="{{ $v->campaignLabel() }}">{{ Str::limit($v->campaignLabel(), 34) }}</div>@endif
      @if($v->adLabel())<div class="muted cl" title="{{ $v->adLabel() }}">{{ Str::limit($v->adLabel(), 34) }}</div>@endif
    </td>
    <td><b>{{ $v->timeOnSite() }}</b>@if($v->visits > 1)<div class="muted">{{ $v->visits }} visits</div>@endif</td>
    <td>
      @forelse(array_slice($vids, 0, 2) as $x)
        <div class="vw" title="{{ $x['id'] }}"><span>{{ Str::limit($x['title'] ?: $x['id'], 16) }}</span> <b>{{ $dur($x['seconds']) }}</b>@if($x['percent']) <span class="muted">· {{ $x['percent'] }}%</span>@endif</div>
      @empty <span class="muted">—</span> @endforelse
      @if(count($vids) > 2)<div class="muted">+{{ count($vids) - 2 }} more · total {{ $v->videoTime() }}</div>@endif
    </td>
    <td>
      <div class="bar" title="{{ $v->max_scroll }}%"><i style="width:{{ (int) $v->max_scroll }}%"></i></div>
      <span class="muted">{{ $v->max_scroll }}%</span> · {{ $v->sectionLabel() ?: '—' }}
    </td>
    <td>@if($v->last_click)“{{ Str::limit($v->last_click, 24) }}”<div class="muted">{{ $v->sectionLabel($v->last_click_section) ?: '' }} @if($v->clicks > 1)· {{ $v->clicks }} clicks @endif</div>@else<span class="muted">—</span>@endif</td>
    <td><span class="b {{ $statusCls[$v->status] ?? '' }}">{{ Visitor::STATUSES[$v->status] ?? $v->status }}</span><div class="muted">{{ $v->last_seen_at?->diffForHumans(null, true, true) }}</div></td>
  </tr>
  @empty
  <tr><td colspan="7" class="muted">No visitors yet.</td></tr>
  @endforelse
</table>
</div>
{{ $visitors->links() }}

<div class="drawer" id="drawer" hidden>
  <div class="drawer-bg" data-close></div>
  <aside class="drawer-panel" role="dialog" aria-modal="true" aria-label="Visitor details">
    <button class="btn sm drawer-x" type="button" data-close>✕ Close</button>
    <div id="drawerBody"><p class="muted">Loading…</p></div>
  </aside>
</div>
<script>
(function () {
  var d = document.getElementById('drawer'), body = document.getElementById('drawerBody');
  function open(url) {
    d.hidden = false; document.body.style.overflow = 'hidden'; body.innerHTML = '<p class="muted">Loading…</p>';
    fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
      .then(function (r) { return r.text(); }).then(function (h) { body.innerHTML = h; })
      .catch(function () { body.innerHTML = '<p class="muted">Could not load.</p>'; });
  }
  function close() { d.hidden = true; document.body.style.overflow = ''; }
  document.addEventListener('click', function (e) {
    var c = e.target.closest('.crow'); if (c) { location.href = c.getAttribute('data-href'); return; }
    var row = e.target.closest('.vrow'); if (row && !e.target.closest('a')) { open(row.getAttribute('data-href')); return; }
    var other = e.target.closest('[data-visitor]'); if (other) { e.preventDefault(); open(other.getAttribute('href')); return; }
    if (e.target.closest('[data-close]')) close();
  });
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape' && !d.hidden) close();
    var row = e.target.closest && e.target.closest('.vrow'); if (row && e.key === 'Enter') open(row.getAttribute('data-href'));
  });
})();
</script>
@endsection

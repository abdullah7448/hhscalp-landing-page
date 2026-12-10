@extends('admin.layout')
@section('title', 'Visitors')
@section('content')
<div class="top">
  <h1>Visitors <span class="muted" style="font-size:14px;font-weight:400">({{ number_format($visitors->total()) }})</span></h1>
  <a class="btn" href="{{ route('admin.visitors.export', request()->query()) }}">⬇ Export CSV (Custom Audience)</a>
</div>

<div class="stats">
  @foreach(['all' => ['All visitors', []], 'identified' => ['Identified (phone)', ['who' => 'identified']], 'returning' => ['Returning', ['who' => 'returning']],
            'video' => ['Watched video', ['video' => 1]], 'failed' => ['Failed orders', ['status' => 'failed']], 'completed' => ['Completed', ['status' => 'completed']]] as $k => [$label, $q])
  <a class="stat" href="{{ route('admin.visitors.index', $q) }}" style="text-decoration:none;color:inherit"><div class="l">{{ $label }}</div><div class="v">{{ number_format($totals[$k]) }}</div></a>
  @endforeach
</div>

<form class="filters" method="get">
  <div><label>Search</label><input type="search" name="q" value="{{ request('q') }}" placeholder="Name, phone or visitor ID"></div>
  <div><label>Visitor</label>
    <select name="who"><option value="">All</option>
      @foreach(['identified' => 'Identified', 'anonymous' => 'Anonymous', 'returning' => 'Returning', 'new' => 'New'] as $k => $l)<option value="{{ $k }}" @selected(request('who') === $k)>{{ $l }}</option>@endforeach
    </select></div>
  <div><label>Order status</label>
    <select name="status"><option value="">All</option>
      @foreach(\App\Models\Visitor::STATUSES as $k => $l)<option value="{{ $k }}" @selected(request('status') === $k)>{{ $l }}</option>@endforeach
    </select></div>
  <div><label>Last section</label>
    <select name="section"><option value="">All</option>
      @foreach(\App\Models\Visitor::SECTIONS as $k => $l)<option value="{{ $k }}" @selected(request('section') === $k)>{{ $l }}</option>@endforeach
    </select></div>
  <div><label>Source / content</label><input type="search" name="source" value="{{ request('source') }}" placeholder="source, campaign, ad name / ID"></div>
  <div><label>From</label><input type="date" name="from" value="{{ request('from') }}"></div>
  <div><label>To</label><input type="date" name="to" value="{{ request('to') }}"></div>
  <label class="chk" style="margin:0 0 8px"><input type="checkbox" name="video" value="1" @checked(request('video') === '1')> Watched video</label>
  <button class="btn p">Filter</button>
  @if(request()->query())<a class="btn" href="{{ route('admin.visitors.index') }}">Reset</a>@endif
</form>

<div class="tw">
<table class="t vt">
  <tr><th>Visitor</th><th>Name &amp; phone</th><th>Source / content</th><th>Video</th><th>Scroll</th><th>Last section</th><th>Clicks / last click</th><th>Order</th><th>Last seen</th></tr>
  @forelse($visitors as $v)
  <tr class="vrow" data-href="{{ route('admin.visitors.show', $v) }}" tabindex="0">
    <td><span class="mono">{{ substr($v->uuid, 0, 8) }}</span><br>
      @if($v->isReturning())<span class="b amber">Returning · {{ $v->visits }}</span>@else<span class="b gray">New</span>@endif</td>
    <td>@if($v->name || $v->phone){{ $v->name ?: '—' }}<br><span class="mono">{{ $v->phone ?: '' }}</span>@else<span class="muted">Anonymous</span>@endif</td>
    <td>{{ $v->utm_source ?: ($v->referrer ? parse_url($v->referrer, PHP_URL_HOST) : 'Direct') }}@if($v->adLabel())<br><span class="muted" title="{{ $v->campaignLabel() }}">Ad: {{ \Illuminate\Support\Str::limit($v->adLabel(), 30) }}</span>@endif</td>
    <td>{{ $v->videoTime() }}</td>
    <td>{{ $v->max_scroll }}%</td>
    <td>{{ $v->sectionLabel() ?: '—' }}</td>
    <td>{{ $v->clicks }}@if($v->last_click)<br><span class="muted" title="{{ $v->last_click_at?->format('d M, H:i') }}">“{{ \Illuminate\Support\Str::limit($v->last_click, 26) }}”@if($v->last_click_section) · {{ $v->sectionLabel($v->last_click_section) }}@endif</span>@endif</td>
    <td><span class="b {{ ['completed' => 'green', 'failed' => 'red', 'browsing' => 'gray'][$v->status] ?? '' }}">{{ \App\Models\Visitor::STATUSES[$v->status] ?? $v->status }}</span></td>
    <td class="muted">{{ $v->last_seen_at?->diffForHumans() }}</td>
  </tr>
  @empty
  <tr><td colspan="9" class="muted">No visitors yet.</td></tr>
  @endforelse
</table>
</div>
{{ $visitors->links() }}

<div class="drawer" id="drawer" hidden>
  <div class="drawer-bg" data-close></div>
  <aside class="drawer-panel" role="dialog" aria-modal="true" aria-label="Visitor timeline">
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
    var row = e.target.closest('.vrow'); if (row && !e.target.closest('a')) { open(row.getAttribute('data-href')); return; }
    if (e.target.closest('[data-close]')) close();
  });
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape' && !d.hidden) close();
    var row = e.target.closest && e.target.closest('.vrow'); if (row && e.key === 'Enter') open(row.getAttribute('data-href'));
  });
})();
</script>
@endsection

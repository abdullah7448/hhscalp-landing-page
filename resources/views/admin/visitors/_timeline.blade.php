@php
  $mmss = fn ($s) => \App\Models\Visitor::duration((int) $s);
  $pos = fn ($s) => sprintf('%d:%02d', intdiv((int) $s, 60), ((int) $s) % 60);
  $sec = fn ($k) => \App\Models\Visitor::SECTIONS[$k] ?? $k;
  $sessions = $events->groupBy('session_id');
  $n = 0;
  $u = $visitor->last_utm ?? [];
  $vids = $visitor->videos();
  $secTimes = $visitor->sectionTimes();
  $secMax = max([1, ...array_values($secTimes)]);
  $others = $visitor->sameCustomer();
@endphp
<div class="tl-head">
  <h2 style="margin:0">{{ $visitor->name ?: 'Anonymous visitor' }}</h2>
  @if($visitor->phone)<div class="mono" style="font-size:16px">{{ $visitor->phone }}</div>@endif
  @if($visitor->address)<div class="muted">{{ $visitor->address }}</div>@endif
  <div class="tl-badges">
    @if($visitor->isReturning())<span class="b amber">Returning · {{ $visitor->visits }} visits</span>@else<span class="b gray">New</span>@endif
    <span class="b {{ ['completed' => 'green', 'failed' => 'red', 'browsing' => 'gray'][$visitor->status] ?? '' }}">{{ \App\Models\Visitor::STATUSES[$visitor->status] ?? $visitor->status }}</span>
    @if($visitor->last_order_id)<a class="b green" href="{{ route('admin.orders.show', $visitor->last_order_id) }}">Open order →</a>@endif
  </div>

  <div class="tiles">
    <div><span>Time on site</span><b>{{ $visitor->timeOnSite() }}</b></div>
    <div><span>Video watched</span><b>{{ $visitor->videoTime() }}</b></div>
    <div><span>Max scroll</span><b>{{ $visitor->max_scroll }}%</b></div>
    <div><span>Visits</span><b>{{ $visitor->visits }}</b></div>
    <div><span>Clicks</span><b>{{ $visitor->clicks }}</b></div>
    <div><span>Last section</span><b>{{ $visitor->sectionLabel() ?: '—' }}</b></div>
  </div>
  @if($visitor->last_click)
  <p class="lastclick">👆 Last click: <b>“{{ $visitor->last_click }}”</b>@if($visitor->last_click_section) in <b>{{ $sec($visitor->last_click_section) }}</b>@endif
    <span class="muted">· {{ $visitor->last_click_at?->format('d M, H:i') }}</span></p>
  @endif

  <h4 class="tl-sub">Came from</h4>
  <dl class="kv">
    <dt>Source</dt><dd>{{ $visitor->sourceLabel() }}@if($u['utm_medium'] ?? null) / {{ $u['utm_medium'] }}@endif</dd>
    @if($visitor->campaignLabel())<dt>Campaign</dt><dd><b>{{ $visitor->campaignLabel() }}</b>@if(($u['campaign_id'] ?? null) && ($u['campaign_id'] !== $visitor->campaignLabel())) <span class="muted mono">{{ $u['campaign_id'] }}</span>@endif</dd>@endif
    @if($u['adset_name'] ?? $u['adset_id'] ?? null)<dt>Ad set</dt><dd>{{ $u['adset_name'] ?? $u['adset_id'] }}</dd>@endif
    @if($visitor->utm_content)<dt>Content</dt><dd><b>{{ $visitor->utm_content }}</b></dd>@endif
    @if(($u['ad_name'] ?? null) && $u['ad_name'] !== $visitor->utm_content)<dt>Ad</dt><dd>{{ $u['ad_name'] }}</dd>@endif
    @if($u['ad_id'] ?? null)<dt>Ad ID</dt><dd class="mono">{{ $u['ad_id'] }}</dd>@endif
    @if($u['placement'] ?? $u['site_source_name'] ?? null)<dt>Placement</dt><dd>{{ trim(($u['site_source_name'] ?? '').' '.($u['placement'] ?? '')) }}</dd>@endif
    @if($visitor->first_utm && $visitor->first_utm !== $visitor->last_utm)<dt>First visit from</dt><dd>{{ $visitor->first_utm['utm_campaign'] ?? $visitor->first_utm['campaign_name'] ?? '' }} {{ $visitor->first_utm['utm_content'] ?? $visitor->first_utm['ad_name'] ?? '' }}</dd>@endif
    @if($visitor->landing_url)<dt>Landing URL</dt><dd class="mono" style="word-break:break-all;font-size:12px">{{ $visitor->landing_url }}</dd>@endif
    <dt>First seen</dt><dd>{{ $visitor->first_seen_at?->format('d M Y, H:i') }} · last {{ $visitor->last_seen_at?->diffForHumans() }}</dd>
  </dl>

  @if($vids)
  <h4 class="tl-sub">Videos watched</h4>
  <ul class="meter">
    @foreach($vids as $x)
    <li><span class="lbl">{{ $x['title'] ?: $x['id'] }} <a class="muted mono" href="https://youtu.be/{{ $x['id'] }}" target="_blank" rel="noopener">{{ $x['id'] }}</a></span>
      <span class="bar"><i style="width:{{ $x['percent'] }}%"></i></span>
      <span class="val"><b>{{ $mmss($x['seconds']) }}</b> · {{ $x['percent'] }}%</span></li>
    @endforeach
  </ul>
  @endif

  @if($secTimes)
  <h4 class="tl-sub">Time per section</h4>
  <ul class="meter">
    @foreach($secTimes as $k => $s)
    <li><span class="lbl">{{ $sec($k) }}</span><span class="bar"><i style="width:{{ round($s / $secMax * 100) }}%"></i></span><span class="val">{{ $mmss($s) }}</span></li>
    @endforeach
  </ul>
  @endif

  @if($others->isNotEmpty())
  <h4 class="tl-sub">Same customer on other browsers / devices</h4>
  <ul class="others">
    @foreach($others as $o)
    <li><a href="{{ route('admin.visitors.show', $o) }}" data-visitor>#{{ substr($o->uuid, 0, 8) }}</a> · {{ $o->campaignLabel() ?: $o->sourceLabel() }} · {{ $o->timeOnSite() }} on site ·
      <span class="b {{ ['completed' => 'green', 'failed' => 'red', 'browsing' => 'gray'][$o->status] ?? '' }}">{{ \App\Models\Visitor::STATUSES[$o->status] ?? $o->status }}</span>
      <span class="muted">{{ $o->last_seen_at?->diffForHumans() }}</span></li>
    @endforeach
  </ul>
  @endif
  <h4 class="tl-sub">Timeline</h4>
</div>

@forelse($sessions as $sid => $list)
  @php($n++)
  <h3 class="tl-visit">Visit {{ $n }} · {{ $list->first()->occurred_at->format('d M Y, H:i') }}</h3>
  <ol class="tl">
  @foreach($list as $e)
    @php($d = $e->data ?? [])
    <li class="tl-{{ $e->type }}">
      <time>{{ $e->occurred_at->format('H:i:s') }}</time>
      <span>
      @switch($e->type)
        @case('visit')
          🌐 Opened {{ $d['page'] ?? 'the page' }}
          @if(!empty($d['utm'])) — from @foreach($d['utm'] as $k => $v)<b>{{ $v }}</b>@if(!$loop->last) / @endif @endforeach
          @elseif(!empty($d['referrer'])) — from {{ parse_url($d['referrer'], PHP_URL_HOST) }}
          @else — direct @endif
          @if(!empty($d['returning'])) <span class="b amber">returning</span>@endif
          @break
        @case('click')
          👆 Clicked <b>“{{ $e->name }}”</b>@if(!empty($d['section'])) in {{ $sec($d['section']) }}@endif
          @if(!empty($d['opens_form'])) <span class="b green">→ order form</span>@endif
          @break
        @case('scroll') ↕ Scrolled to <b>{{ $d['percent'] ?? $e->name }}%</b> @break
        @case('section') 👁 Viewed <b>{{ $sec($e->name) }}</b> @break
        @case('section_time')
          ⏱ Time per section:
          @foreach(($d ?? []) as $k => $s){{ $sec($k) }} {{ $mmss($s) }}@if(!$loop->last), @endif @endforeach
          @break
        @case('video')
          ▶ <b>{{ $d['title'] ?? 'Video' }}</b> <span class="mono muted">{{ $d['video'] ?? '' }}</span>:
          @switch($e->name)
            @case('milestone') reached <b>{{ $d['percent'] ?? '' }}%</b> @break
            @case('seek') jumped from {{ $pos($d['from'] ?? 0) }} to {{ $pos($d['position'] ?? 0) }} @break
            @case('open') opened @break
            @default {{ $e->name }} at {{ $pos($d['position'] ?? 0) }}@if(isset($d['percent'])) ({{ $d['percent'] }}%)@endif
          @endswitch
          @if(!empty($d['watched'])) <span class="muted">(+{{ $d['watched'] }}s watched)</span>@endif
          @break
        @case('form') ✍ Started filling the order form @break
        @case('identify') 🪪 Identified as <b>{{ $visitor->name ?: '—' }}</b> {{ $visitor->phone }} @break
        @case('leave')
          🚪 Left — scroll {{ $d['max_scroll'] ?? 0 }}%, last section {{ $sec($d['last_section'] ?? '—') }}@if(!empty($d['duration'])), on page {{ $mmss($d['duration']) }}@endif
          @break
        @case('order') ✅ <b>Order {{ $e->name }}</b>@if(isset($d['total'])) · ৳{{ number_format($d['total']) }}@endif @break
        @case('failed_order') ⚠️ <b>Failed / incomplete order</b> ({{ $e->name }}) @break
        @default {{ $e->type }} {{ $e->name }}
      @endswitch
      </span>
    </li>
  @endforeach
  </ol>
@empty
  <p class="muted">No events recorded.</p>
@endforelse

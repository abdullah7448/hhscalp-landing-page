@php
  $mmss = fn ($s) => sprintf('%d:%02d', intdiv((int) $s, 60), ((int) $s) % 60);
  $sec = fn ($k) => \App\Models\Visitor::SECTIONS[$k] ?? $k;
  $sessions = $events->groupBy('session_id');
  $n = 0;
@endphp
<div class="tl-head">
  <h2 style="margin:0">{{ $visitor->name ?: 'Anonymous visitor' }}</h2>
  <div class="muted mono">{{ $visitor->phone }} · ID {{ $visitor->uuid }}</div>
  @if($visitor->address)<div class="muted">{{ $visitor->address }}</div>@endif
  <div class="tl-badges">
    @if($visitor->isReturning())<span class="b amber">Returning · {{ $visitor->visits }} visits</span>@else<span class="b gray">New</span>@endif
    <span class="b {{ ['completed' => 'green', 'failed' => 'red', 'browsing' => 'gray'][$visitor->status] ?? '' }}">{{ \App\Models\Visitor::STATUSES[$visitor->status] ?? $visitor->status }}</span>
    <span class="b">Video {{ $visitor->videoTime() }}</span>
    <span class="b">Scroll {{ $visitor->max_scroll }}%</span>
    <span class="b">Last section: {{ $visitor->sectionLabel() ?: '—' }}</span>
    <span class="b">{{ $visitor->clicks }} clicks</span>
    @if($visitor->last_click)<span class="b">Last click: “{{ \Illuminate\Support\Str::limit($visitor->last_click, 40) }}”@if($visitor->last_click_section) in {{ $visitor->sectionLabel($visitor->last_click_section) }}@endif</span>@endif
  </div>
  <dl class="kv" style="margin-top:10px">
    <dt>First source</dt><dd>@forelse($visitor->first_utm ?? [] as $k => $v){{ $k }}={{ $v }} @empty {{ $visitor->referrer ?: 'Direct' }} @endforelse</dd>
    @if($visitor->last_utm && $visitor->last_utm !== $visitor->first_utm)<dt>Last source</dt><dd>@foreach($visitor->last_utm as $k => $v){{ $k }}={{ $v }} @endforeach</dd>@endif
    @if($visitor->landing_url)<dt>Landing URL</dt><dd class="mono" style="word-break:break-all">{{ $visitor->landing_url }}</dd>@endif
    <dt>First seen</dt><dd>{{ $visitor->first_seen_at?->format('d M Y, H:i') }}</dd>
    @if($visitor->last_order_id)<dt>Order</dt><dd><a href="{{ route('admin.orders.show', $visitor->last_order_id) }}">Open order</a></dd>@endif
  </dl>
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
          ▶ Video <span class="mono">{{ $d['video'] ?? '' }}</span>:
          @switch($e->name)
            @case('milestone') reached <b>{{ $d['percent'] ?? '' }}%</b> @break
            @case('seek') jumped to {{ $mmss($d['position'] ?? 0) }} @break
            @default {{ $e->name }} at {{ $mmss($d['position'] ?? 0) }}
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

<div class="tw" style="border:0;margin:0">
<table class="t">
  <thead><tr><th>Order</th><th>Date</th><th>Customer</th><th>Items</th><th>Total</th><th>Bizmation</th></tr></thead>
  <tbody>
  @forelse($orders as $o)
    <tr>
      <td><a href="{{ route('admin.orders.show', $o->id) }}" class="mono">{{ $o->order_number }}</a></td>
      <td class="muted">{{ $o->created_at->format('d M y, H:i') }}</td>
      <td>{{ $o->customer_name }}<br><span class="muted mono">{{ $o->customer_phone }}</span></td>
      <td>@foreach($o->items as $i){{ $i->product_name }} <span class="muted">× {{ $i->quantity }}</span><br>@endforeach</td>
      <td>{{ setting('store.currency_symbol') }}{{ number_format((float) $o->total, 2) }}</td>
      <td><span class="b {{ $o->bizmation_status }}">{{ $o->bizmation_status }}</span></td>
    </tr>
  @empty
    <tr><td colspan="6" class="muted">No orders found.</td></tr>
  @endforelse
  </tbody>
</table>
</div>

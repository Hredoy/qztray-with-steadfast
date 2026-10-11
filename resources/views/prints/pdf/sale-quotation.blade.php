<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<style>
    body { font-family: DejaVu Sans, Arial, sans-serif; font-size: 11px; }
    table { width: 100%; border-collapse: collapse; margin-top: 12px; }
    th, td { border: 1px solid #999; padding: 4px 6px; text-align: left; }
    .r { text-align: right; }
    @include('prints.pdf._bn-font')
</style>
</head>
<body>
<h2>Quotation {{ $q->number }}</h2>
<p>{{ $q->name }} / {{ $q->phone }}<br>{{ $q->address }}<br>
@if($q->valid_until)Valid until: {{ $q->valid_until->toDateString() }}<br>@endif
Status: {{ $q->status }}</p>
<table>
    <thead><tr><th>#</th><th>Item</th><th class="r">Qty</th><th class="r">Price</th><th class="r">Discount</th><th class="r">Total</th></tr></thead>
    <tbody>
    @foreach($q->items as $n => $i)
        <tr><td>{{ $n + 1 }}</td><td>{{ $i->name }}</td><td class="r">{{ $i->qty }}</td><td class="r">{{ number_format($i->unit_price, 2) }}</td><td class="r">{{ number_format($i->discount, 2) }}{{ $i->discount_type === 'percent' ? '%' : '' }}</td><td class="r">{{ number_format($i->line_total, 2) }}</td></tr>
    @endforeach
    </tbody>
</table>
<p class="r">Subtotal: {{ number_format($q->subtotal, 2) }}<br>
Discount: -{{ number_format($q->discount_total, 2) }}<br>
Tax: {{ number_format($q->tax_total, 2) }}<br>
Delivery: {{ number_format($q->delivery_charge, 2) }}<br>
<strong>Total: {{ number_format($q->grand_total, 2) }}</strong></p>
@if($q->notes)<p>{{ $q->notes }}</p>@endif
</body>
</html>

<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<style>
    body { font-family: DejaVu Sans, Arial, sans-serif; font-size: 11px; }
    table { width: 100%; border-collapse: collapse; margin-top: 12px; }
    th, td { border: 1px solid #999; padding: 4px 6px; text-align: left; }
    @include('prints.pdf._bn-font')
</style>
</head>
<body>
<h2>Purchase Quotation {{ $q->number }}</h2>
<p>Supplier: {{ $q->supplier->name }}<br>
@if($q->valid_until)Valid until: {{ $q->valid_until->toDateString() }}<br>@endif
Status: {{ $q->status }}</p>
<table>
    <thead><tr><th>#</th><th>Item</th><th>Qty</th><th>MOQ</th><th>Lead (days)</th><th>Quoted price</th></tr></thead>
    <tbody>
    @foreach($rows as $n => $r)
        <tr><td>{{ $n + 1 }}</td><td>{{ $r['name'] }}</td><td>{{ $r['item']->qty }}</td><td>{{ $r['item']->moq }}</td><td>{{ $r['item']->lead_time_days }}</td><td>{{ $r['item']->quoted_price }}</td></tr>
    @endforeach
    </tbody>
</table>
@if($q->notes)<p>{{ $q->notes }}</p>@endif
</body>
</html>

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
<h2>Credit Note {{ $r->number }}</h2>
<p>Invoice: {{ $r->invoice->invoice_id }}<br>
Customer: {{ $r->customer?->name ?? $r->invoice->name }}<br>
Date: {{ $r->created_at->toDateString() }}<br>
@if($r->reason)Reason: {{ $r->reason }}<br>@endif</p>
<table>
    <thead><tr><th>#</th><th>Item</th><th>Qty</th><th>Unit price</th><th>Total</th></tr></thead>
    <tbody>
    @foreach($r->items as $n => $i)
        <tr><td>{{ $n + 1 }}</td><td>{{ $i->invoiceItem->name }}</td><td>{{ $i->qty }}</td><td>{{ number_format($i->unit_price, 2) }}</td><td>{{ number_format($i->total, 2) }}</td></tr>
    @endforeach
    <tr><td colspan="4"><strong>Credit total</strong></td><td><strong>{{ number_format($r->total, 2) }}</strong></td></tr>
    </tbody>
</table>
<p>Refund: {{ $r->refund_method }} {{ number_format($r->refund_amount, 2) }}</p>
</body>
</html>

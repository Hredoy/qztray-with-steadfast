<!doctype html>
<html>
<head>
<meta charset="utf-8">
<style>
    @page { margin: 28pt; }
    body { font-family: DejaVu Sans, Arial, sans-serif; font-size: 10pt; color: #000; }
    table { width: 100%; border-collapse: collapse; margin-top: 10pt; }
    th, td { border: 1px solid #999; padding: 4pt 6pt; text-align: left; vertical-align: top; }
    td.r, th.r { text-align: right; }
    .totals { width: 45%; margin-left: 55%; }
    .totals td { border: none; padding: 2pt 6pt; }
    h1 { font-size: 16pt; margin: 0; }
</style>
<style>@include('prints.pdf._bn-font')</style>
</head>
<body>
@if($logo)<img src="{{ $logo }}" alt="" style="height:36pt">@endif
<h1>INVOICE {{ $invoice->invoice_id }}</h1>
<div>{{ $invoice->created_at?->format('d M Y') }}</div>
<p><b>{{ $invoice->name }}</b><br>{{ $invoice->phone }}<br>{{ $invoice->address }}</p>

<table>
    <thead><tr>
        <th>Item</th><th>SKU</th><th class="r">Qty</th>
        @unless($legacy)<th class="r">Price</th><th class="r">Discount</th><th class="r">Tax</th><th class="r">Total</th>@endunless
    </tr></thead>
    <tbody>
    @forelse($lines as $l)
        <tr>
            <td>{{ $l['name'] }}@if($l['details'] || $l['note'])<br><small>{{ trim($l['details'].' '.$l['note']) }}</small>@endif</td>
            <td>{{ $l['sku'] }}</td><td class="r">{{ $l['qty'] }}</td>
            @unless($legacy)
            <td class="r">{{ number_format($l['unit_price'], 2) }}</td>
            <td class="r">{{ number_format($l['discount'], 2) }}</td>
            <td class="r">{{ number_format($l['tax_amount'], 2) }}</td>
            <td class="r">{{ number_format($l['line_total'], 2) }}</td>
            @endunless
        </tr>
    @empty
        <tr><td colspan="7">-</td></tr>
    @endforelse
    </tbody>
</table>

<table class="totals">
    @unless($legacy)
    <tr><td>Subtotal</td><td class="r">{{ number_format($invoice->subtotal, 2) }}</td></tr>
    <tr><td>Discount</td><td class="r">{{ number_format($invoice->discount_total, 2) }}</td></tr>
    <tr><td>Tax</td><td class="r">{{ number_format($invoice->tax_total, 2) }}</td></tr>
    <tr><td>Delivery</td><td class="r">{{ number_format($invoice->delivery_charge, 2) }}</td></tr>
    @endunless
    <tr><td><b>Total</b></td><td class="r"><b>{{ number_format($invoice->grand_total ?: $invoice->total, 2) }}</b></td></tr>
    @foreach($payments as $p)
    <tr><td>{{ ucfirst($p->type) }} {{ $p->method }}</td><td class="r">{{ number_format($p->amount, 2) }}</td></tr>
    @endforeach
    <tr><td>Paid</td><td class="r">{{ number_format($invoice->paid_amount, 2) }}</td></tr>
    <tr><td><b>Due</b></td><td class="r"><b>{{ number_format($invoice->due_amount, 2) }}</b></td></tr>
</table>
</body>
</html>

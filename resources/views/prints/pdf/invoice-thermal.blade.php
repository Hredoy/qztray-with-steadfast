<!doctype html>
<html>
<head>
<meta charset="utf-8">
<style>
    @page { margin: 0; }
    html, body { margin: 0; padding: 6pt 8pt; font-family: DejaVu Sans, Arial, sans-serif; font-size: 8pt; color: #000; }
    table { width: 100%; border-collapse: collapse; }
    td { padding: 1.5pt 0; vertical-align: top; border-bottom: 0.5pt dashed #aaa; }
    td.r { text-align: right; }
    .c { text-align: center; }
</style>
<style>@include('prints.pdf._bn-font')</style>
</head>
<body>
@if(!empty($brandLogo))<div class="c"><img src="{{ $brandLogo }}" style="width:90pt"></div>@endif
<div class="c"><b>INVOICE {{ $invoice->invoice_id }}</b><br>{{ $invoice->created_at?->format('d M Y') }}</div>
<div>{{ $invoice->name }} {{ $invoice->phone }}</div>
<table>
@foreach($lines as $l)
    <tr>
        <td>{{ $l['name'] }}@if($l['details'] || $l['note'])<br>{{ trim($l['details'].' '.$l['note']) }}@endif</td>
        <td class="r">{{ $l['qty'] }}@unless($legacy) x {{ number_format($l['unit_price'], 2) }}@endunless</td>
        @unless($legacy)<td class="r">{{ number_format($l['line_total'], 2) }}</td>@endunless
    </tr>
@endforeach
</table>
<table>
    @unless($legacy)
    <tr><td>Discount</td><td class="r">{{ number_format($invoice->discount_total, 2) }}</td></tr>
    <tr><td>Tax</td><td class="r">{{ number_format($invoice->tax_total, 2) }}</td></tr>
    <tr><td>Shipping</td><td class="r">{{ number_format($invoice->delivery_charge, 2) }}</td></tr>
    @endunless
    <tr><td><b>Total</b></td><td class="r"><b>{{ number_format($invoice->grand_total ?: $invoice->total, 2) }}</b></td></tr>
    @foreach($payments as $p)
    <tr><td>{{ ucfirst($p->type) }} {{ $p->method }}</td><td class="r">{{ number_format($p->amount, 2) }}</td></tr>
    @endforeach
    <tr><td><b>Due</b></td><td class="r"><b>{{ number_format($invoice->due_amount, 2) }}</b></td></tr>
</table>
<div class="c" style="margin-top:6pt"><b>Thank you for shopping with us!</b><br>We hope you love your purchase.<br>Share your experience &amp; tag us - we'd love to hear from you.<br>Questions or exchange? Message us anytime.<br>See you again soon!</div>
</body>
</html>

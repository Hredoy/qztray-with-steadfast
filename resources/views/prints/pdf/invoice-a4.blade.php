<!doctype html>
<html>
<head>
<meta charset="utf-8">
<style>
    @page { margin: 0 0 110pt 0; }
    body { font-family: DejaVu Sans, Arial, sans-serif; font-size: 8.5pt; color: #3b3340; margin: 0; }
    .deco-top { position: fixed; top: 0; left: 0; width: 595pt; }
    .deco-bottom { position: fixed; bottom: -110pt; left: 0; width: 595pt; }
    .page { position: relative; padding: 52pt 42pt 0; }
    table { border-collapse: collapse; width: 100%; }
    td { vertical-align: top; }
    .brand-name { font-size: 19pt; font-weight: bold; color: #f25c82; margin-top: 1pt; }
    .pill { display: inline-block; background: #f25c82; color: #fff; font-weight: bold; letter-spacing: .5pt; padding: 4pt 12pt; border-radius: 12pt; font-size: 8.5pt; }
    .inv-title { font-size: 25pt; font-weight: bold; color: #f25c82; text-align: right; }
    .to-name { font-weight: bold; margin-top: 6pt; font-size: 9.5pt; }
    .muted { color: #6a5f70; line-height: 1.5; }
    .hdr { background: #f25c82; color: #fff; border-radius: 12pt; padding: 7pt 10pt; font-weight: bold; font-size: 8pt; margin-top: 22pt; }
    .row { border: 1pt solid #e3dfeb; border-radius: 12pt; padding: 7pt 10pt; margin-top: 6pt; font-size: 8pt; }
    .c { text-align: center; } .r { text-align: right; }
    .t { border: 1pt solid #e3dfeb; border-radius: 12pt; padding: 5pt 12pt; margin-top: 5pt; font-weight: bold; font-size: 8pt; color: #f25c82; }
    .g { background: #f25c82; border-color: #f25c82; color: #fff; }
    .terms-h { color: #f25c82; font-weight: bold; font-size: 9pt; margin-bottom: 3pt; }
    .sign-wrap { width: 150pt; margin-left: auto; margin-top: 22pt; text-align: center; }
    .sign { border-top: 1pt solid #3b3340; text-align: center; padding-top: 4pt; font-size: 8pt; margin-top: 2pt; }
    .stamp { display: inline-block; border: 1.5pt solid #f25c82; color: #f25c82; font-weight: bold; letter-spacing: 2pt; padding: 3pt 10pt; border-radius: 8pt; font-size: 8.5pt; }
</style>
<style>@include('prints.pdf._bn-font')</style>
</head>
<body>
@php
    $total = (float) ($invoice->grand_total ?: $invoice->total);
    $due = (float) $invoice->due_amount;
    $paidAmt = (float) $invoice->paid_amount;
    $state = $due <= 0.004 && $total > 0 ? 'PAID' : ($paidAmt > 0 ? 'PARTIALLY PAID' : 'PAYMENT DUE');
    $money = fn ($n) => number_format((float) $n, 2);
    $biz = config('app.business_name');
@endphp
@if($decoTop ?? null)<img class="deco-top" src="{{ $decoTop }}" alt="">@endif
@if($decoBottom ?? null)<img class="deco-bottom" src="{{ $decoBottom }}" alt="">@endif

<div class="page">
    <table><tr>
        <td style="width:55%">
            @if($brandLogo ?? null)<img src="{{ $brandLogo }}" alt="" style="height:44pt">@endif
            <div class="brand-name">{{ $biz }}</div>
        </td>
        <td></td>
    </tr></table>

    <table style="margin-top:34pt"><tr>
        <td style="width:58%">
            <span class="pill">INVOICE TO :</span>
            <div class="to-name">{{ $invoice->name }}</div>
            <div class="muted">{{ $invoice->phone }}<br>{{ $invoice->address }}</div>
        </td>
        <td style="width:42%; text-align:right">
            <div class="inv-title">INVOICE</div>
            <div class="muted" style="margin-top:4pt">N&deg; {{ $invoice->invoice_id }}<br>{{ $invoice->created_at?->format('d M Y') }}</div>
        </td>
    </tr></table>

    <div class="hdr"><table><tr>
        <td style="width:7%" class="c">NO</td><td style="width:{{ $legacy ? 80 : 41 }}%" class="c">DESCRIPTION</td>
        @unless($legacy)<td style="width:17%" class="c">PRICE</td>@endunless
        <td style="width:10%" class="c">QTY</td>
        @unless($legacy)<td style="width:25%" class="c">TOTAL</td>@endunless
    </tr></table></div>

    @forelse($lines as $i => $l)
    <div class="row"><table><tr>
        <td style="width:7%" class="c">{{ $i + 1 }}</td>
        <td style="width:{{ $legacy ? 80 : 41 }}%" class="c">{{ $l['name'] }}@if($l['sku']) <span style="color:#a79cae">({{ $l['sku'] }})</span>@endif
            @if($l['details'] || $l['note'])<br><span style="color:#8d8296">{{ trim($l['details'].' '.$l['note']) }}</span>@endif</td>
        @unless($legacy)<td style="width:17%" class="c">{{ $money($l['unit_price']) }}</td>@endunless
        <td style="width:10%" class="c">{{ $l['qty'] }}</td>
        @unless($legacy)<td style="width:25%" class="c">{{ $money($l['line_total']) }}</td>@endunless
    </tr></table></div>
    @empty
    <div class="row c">-</div>
    @endforelse

    <table style="margin-top:18pt"><tr>
        <td style="width:50%; padding-right:22pt">
            <div class="terms-h">Terms &amp; Condition</div>
            <div class="muted" style="font-size:7.5pt">{{ $invoice->notes ?: 'Thank you for choosing '.$biz.'. Please keep this invoice for any exchange or support request.' }}</div>
            <div style="margin-top:14pt"><span class="stamp">{{ $state }}</span></div>
            <div class="muted" style="margin-top:8pt; font-size:7.5pt">
                Payment: {{ $invoice->payment_method ? ucfirst($invoice->payment_method) : 'Cash on delivery' }}
                @foreach($payments as $p)<br>{{ ucfirst($p->method) }}: {{ $money($p->amount) }}@endforeach
            </div>
        </td>
        <td style="width:50%">
            @unless($legacy)
            <div class="t"><table><tr><td>SUB TOTAL</td><td class="r">{{ $money($invoice->subtotal) }}</td></tr></table></div>
            @if($invoice->discount_total > 0)<div class="t"><table><tr><td>DISCOUNT</td><td class="r">-{{ $money($invoice->discount_total) }}</td></tr></table></div>@endif
            <div class="t"><table><tr><td>TAX</td><td class="r">{{ $money($invoice->tax_total) }}</td></tr></table></div>
            @if($invoice->delivery_charge > 0)<div class="t"><table><tr><td>DELIVERY</td><td class="r">{{ $money($invoice->delivery_charge) }}</td></tr></table></div>@endif
            @endunless
            <div class="t g"><table><tr><td style="color:#fff">TOTAL</td><td class="r" style="color:#fff">{{ $money($total) }}</td></tr></table></div>
            @if($due > 0.004)<div class="t"><table><tr><td>BALANCE DUE</td><td class="r">{{ $money($due) }}</td></tr></table></div>@endif
        </td>
    </tr></table>

    <div class="sign-wrap">
        @if($signature ?? null)<img src="{{ $signature }}" alt="" style="width:120pt">@endif
        <div class="sign"><b style="color:#2f3354">Umme Habiba</b><br><span style="color:#f25c82;letter-spacing:1pt">Authorised Signatory</span></div>
    </div>
</div>
</body>
</html>

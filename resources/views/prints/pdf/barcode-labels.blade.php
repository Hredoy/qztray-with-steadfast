<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<style>
    @page {
        margin: 5mm;
        size: A4 portrait;
    }
    html, body {
        margin: 0;
        padding: 0;
        font-family: DejaVu Sans, Arial, sans-serif;
        font-size: 0;        /* kills whitespace gaps between floats */
    }

    /* ── Label cell: 30 mm wide × 20 mm tall, 1 mm gap on right/bottom ─ */
    .label {
        display: inline-block;
        width: 30mm;
        height: 20mm;
        margin-right: 1.5mm;
        margin-bottom: 1.5mm;
        padding: 1mm 1.2mm 0.5mm;
        border: 0.4pt solid #cccccc;
        box-sizing: border-box;
        overflow: hidden;
        vertical-align: top;
        text-align: center;
        /* every 6th label has no right margin to keep row tight */
    }

    .label-name {
        font-size: 5.5pt;
        font-weight: bold;
        line-height: 1.2;
        white-space: nowrap;
        overflow: hidden;
        color: #111;
        display: block;
    }

    .label-variant {
        font-size: 4.5pt;
        color: #555;
        white-space: nowrap;
        overflow: hidden;
        line-height: 1.2;
        display: block;
        margin-bottom: 0.3mm;
    }

    .label-barcode {
        display: block;
        width: 27.5mm;
        height: 10mm;
        margin: 0 auto;
    }

    .label-code {
        font-size: 4.5pt;
        letter-spacing: 0.3pt;
        color: #222;
        margin-top: 0.2mm;
        display: block;
    }

    @if($logo)
    .label-logo {
        display: block;
        height: 2.5mm;
        width: auto;
        margin: 0 auto 0.5mm;
    }
    @endif
</style>
</head>
<body>
@forelse($labels as $label)
<div class="label">
    @if($logo)
    <img class="label-logo" src="{{ $logo }}" alt="logo">
    @endif
    <span class="label-name">{{ mb_strimwidth($label['product_name'], 0, 22, '…') }}</span>
    @if(!empty($label['variant_name']))
    <span class="label-variant">{{ mb_strimwidth($label['variant_name'], 0, 22, '…') }}</span>
    @endif
    <img class="label-barcode" src="{{ $label['barcode'] }}" alt="{{ $label['code'] }}">
    <span class="label-code">{{ $label['code'] }}</span>
</div>
@empty
<p style="font-size:10pt; color:#888; margin-top:20mm; text-align:center;">No labels to print.</p>
@endforelse
</body>
</html>

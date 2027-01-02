<!doctype html>
<html>
<head>
<meta charset="utf-8">
<title>{{ $title ?? 'Receipts' }} ({{ count($receipts) }})</title>
<style>
    @page { margin: 0; size: {{ $width }}mm auto; }
    html, body { margin: 0; padding: 0; font-family: DejaVu Sans, Arial, sans-serif; font-size: 8pt; color: #000; }
    table { width: 100%; border-collapse: collapse; }
    td { padding: 1.5pt 0; vertical-align: top; border-bottom: 0.5pt dashed #aaa; }
    td.r { text-align: right; white-space: nowrap; padding-left: 4pt; }
    .c { text-align: center; }
    .receipt { width: {{ $width }}mm; box-sizing: border-box; padding: 6pt 8pt; break-after: page; }
</style>
</head>
<body onload="window.print()">
@foreach($receipts as $receipt)
<div class="receipt">@include($body ?? 'prints.pdf._thermal-body', $receipt)</div>
@endforeach
</body>
</html>

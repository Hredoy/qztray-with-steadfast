<!doctype html>
<html>
<head>
<meta charset="utf-8">
<style>
    @page { margin: 0; }
    html, body { margin: 0; padding: 6pt 8pt; font-family: DejaVu Sans, Arial, sans-serif; font-size: 8pt; color: #000; }
    table { width: 100%; border-collapse: collapse; }
    td { padding: 1.5pt 0; vertical-align: top; border-bottom: 0.5pt dashed #aaa; }
    td.r { text-align: right; white-space: nowrap; padding-left: 4pt; }
    .c { text-align: center; }
</style>
<style>@include('prints.pdf._bn-font')</style>
</head>
<body>
@include($body ?? 'prints.pdf._thermal-body')
</body>
</html>

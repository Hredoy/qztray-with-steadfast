<!doctype html>
<html>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Payslip {{ $p['employee_name'] }} {{ $p['month'] }}</title>
<style>
    body { font-family: system-ui, Arial, sans-serif; color: #000; background: #fff; max-width: 640px; margin: 24px auto; padding: 0 16px; }
    table { width: 100%; border-collapse: collapse; margin-top: 16px; }
    td { padding: 6px 0; border-bottom: 1px solid #ccc; }
    td.r { text-align: right; white-space: nowrap; }
    .sign { margin-top: 56px; display: flex; justify-content: space-between; }
    @media print { button { display: none; } }
</style>
</head>
<body>
<h1>{{ config('app.name') }}: Payslip</h1>
<p><b>{{ $p['employee_name'] }}</b>@if($p['designation']), {{ $p['designation'] }}@endif<br>Month: {{ $p['month'] }}<br>
Status: {{ $p['status'] === 'paid' ? 'Paid on '.$p['paid_at'].' ('.$p['paid_method'].')' : 'Finalised, not yet paid' }}</p>
<table>
    <tr><td>Monthly base</td><td class="r">{{ number_format($p['base'], 2) }}</td></tr>
    <tr><td>Order entries: {{ $p['entries'] }} x {{ number_format($p['entry_rate'], 2) }}</td><td class="r">{{ number_format($p['entries'] * $p['entry_rate'], 2) }}</td></tr>
    <tr><td>Packagings: {{ $p['packagings'] }} x {{ number_format($p['packaging_rate'], 2) }}</td><td class="r">{{ number_format($p['packagings'] * $p['packaging_rate'], 2) }}</td></tr>
    @foreach($p['adjustments'] as $a)
    <tr><td>{{ ucfirst($a['type']) }}: {{ $a['note'] }}</td><td class="r">{{ $a['type'] === 'deduction' ? '-' : '' }}{{ number_format($a['amount'], 2) }}</td></tr>
    @endforeach
    <tr><td><b>Net pay (BDT)</b></td><td class="r"><b>{{ number_format($p['net'], 2) }}</b></td></tr>
</table>
<div class="sign"><span>Employee signature</span><span>Authorised signature</span></div>
<p><button type="button" onclick="window.print()">Print</button></p>
</body>
</html>

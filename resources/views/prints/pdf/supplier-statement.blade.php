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
<h2>Supplier Statement: {{ $supplier->name }}</h2>
<p>@if($s['from'] || $s['to']){{ $s['from'] ?? '...' }} to {{ $s['to'] ?? '...' }}@else All dates @endif</p>
<table>
    <thead><tr><th>Date</th><th>Type</th><th>Ref</th><th class="r">Purchases</th><th class="r">Paid / Returned</th><th class="r">Balance</th></tr></thead>
    <tbody>
    <tr><td colspan="5">Opening balance</td><td class="r">{{ number_format($s['opening'], 2) }}</td></tr>
    @foreach($s['rows'] as $r)
        <tr><td>{{ $r['date'] === '0000-01-01' ? '-' : $r['date'] }}</td><td>{{ str_replace('_', ' ', $r['type']) }}</td><td>{{ $r['ref'] }}</td>
            <td class="r">{{ $r['debit'] ? number_format($r['debit'], 2) : '' }}</td><td class="r">{{ $r['credit'] ? number_format($r['credit'], 2) : '' }}</td>
            <td class="r">{{ number_format($r['balance'], 2) }}</td></tr>
    @endforeach
    <tr><th colspan="5">Closing balance (we owe)</th><th class="r">{{ number_format($s['closing'], 2) }}</th></tr>
    </tbody>
</table>
</body>
</html>

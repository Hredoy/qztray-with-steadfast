<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<style>
    body { font-family: DejaVu Sans, Arial, sans-serif; font-size: 10px; }
    h2 { margin: 0 0 4px; }
    table { width: 100%; border-collapse: collapse; margin-top: 10px; }
    th, td { border: 1px solid #999; padding: 3px 5px; text-align: left; }
    th { background: #eee; }
    .r { text-align: right; }
    tfoot td { font-weight: bold; background: #f6f6f6; }
    @include('prints.pdf._bn-font')
</style>
</head>
<body>
@php
    $fmt = function ($v, $type) {
        if ($v === null || $v === '') return '';
        return match ($type) {
            'money', 'percent' => number_format((float) $v, 2),
            'number' => number_format((float) $v, floor((float) $v) == (float) $v ? 0 : 2),
            default => $v,
        };
    };
@endphp
<h2>{{ $r['title'] }}</h2>
<p>@if($r['uses_dates']){{ $r['applied']['from'] }} to {{ $r['applied']['to'] }}@else As of {{ now()->toDateString() }} @endif
    @if(!empty($r['applied']['q'])) · filter: {{ $r['applied']['q'] }} @endif · generated {{ now()->format('Y-m-d H:i') }}</p>
<table>
    <thead><tr>@foreach($r['columns'] as $c)<th class="{{ in_array($c['type'], ['money','number','percent']) ? 'r' : '' }}">{{ $c['label'] }}</th>@endforeach</tr></thead>
    <tbody>
    @forelse($r['rows'] as $row)
        <tr>@foreach($r['columns'] as $c)<td class="{{ in_array($c['type'], ['money','number','percent']) ? 'r' : '' }}">{{ $fmt($row[$c['key']] ?? '', $c['type']) }}</td>@endforeach</tr>
    @empty
        <tr><td colspan="{{ count($r['columns']) }}">No data for this period.</td></tr>
    @endforelse
    </tbody>
    @if($r['totals'])
    <tfoot><tr>@foreach($r['columns'] as $i => $c)<td class="{{ in_array($c['type'], ['money','number','percent']) ? 'r' : '' }}">{{ $i === 0 ? 'Total' : $fmt($r['totals'][$c['key']] ?? '', $c['type']) }}</td>@endforeach</tr></tfoot>
    @endif
</table>
</body>
</html>

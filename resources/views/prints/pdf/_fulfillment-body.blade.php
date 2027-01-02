<div class="c"><b>FULFILLMENT SLIP</b><br><b>{{ $invoice->invoice_id }}</b><br>{{ $invoice->created_at?->format('d M Y') }}</div>
<div>{{ $invoice->name }}</div>
<table>
@foreach($lines as $l)
    <tr>
        <td style="width:16pt"><div style="width:9pt;height:9pt;border:1pt solid #000"></div></td>
        <td>{{ $l['name'] }}@if($l['variant'] !== '')<br><b>{{ $l['variant'] }}</b>@endif</td>
        <td class="r"><b>x {{ $l['qty'] }}</b></td>
    </tr>
@endforeach
</table>
@if($lines)
<div class="c" style="margin-top:6pt"><b>Total quantity: {{ $totalQty }}</b></div>
@else
<div class="c" style="margin-top:6pt"><b>ITEMS COULD NOT BE LOADED<br>Check the invoice before packing.</b></div>
@endif

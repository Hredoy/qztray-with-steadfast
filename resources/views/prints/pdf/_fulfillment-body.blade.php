{{-- Read at arm's length while packing, so much larger than a receipt. --}}
<style>.slip{font-size:14pt;line-height:1.15} .slip td{padding:4pt 0;border-bottom:1pt dashed #000} .slip tr{page-break-inside:avoid}</style>
<div class="slip">
<div class="c"><b>FULFILLMENT SLIP</b><br><b>{{ $invoice->invoice_id }}</b><br>{{ $invoice->created_at?->format('d M Y') }}</div>
@include('prints.pdf._customer')
<table>
@foreach($lines as $l)
    <tr>
        <td style="width:22pt"><div style="width:14pt;height:14pt;border:1.5pt solid #000"></div></td>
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
</div>

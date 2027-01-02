{{-- White on black: the one thing a thermal printer can highlight, so the parcel's owner is found at a glance. --}}
<div class="c" style="background:#000;color:#fff;padding:5pt 3pt;margin:5pt 0;line-height:1.2;-webkit-print-color-adjust:exact;print-color-adjust:exact">
    <b style="font-size:15pt">{{ $invoice->name ?: ($invoice->customer?->name ?: 'Walk-in customer') }}</b>
    @if($invoice->phone)<br><b style="font-size:11pt">{{ $invoice->phone }}</b>@endif
</div>

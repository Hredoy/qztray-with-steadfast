<!doctype html>
<html>
<head>
    <meta charset="utf-8">
    <style>
        @page { margin: 0; }
        html, body { margin: 0; padding: 0; }

        /* Each slip is exactly one page */
        .slip-page{
            width: 214.56pt;
            height: 286.56pt;
            box-sizing: border-box;
            overflow: hidden;
            page-break-after: always;   /* important */
        }
        .slip-page:last-child{
            page-break-after: auto;
        }
    </style>
</head>
<body>

@foreach($slips as $s)
    <div class="slip-page">
        @include('prints.invoices.packaging-slip-pdf', [
            'invoice' => $s['invoice'],
            'courier' => $s['courier'],
            'shipment' => $s['shipment'],
            'recipient' => $s['recipient'],
            'handling' => $s['handling'],
            'qrBase64' => $s['qrBase64'],
            'barcodeBase64' => $s['barcodeBase64'],
            'barcodeText' => $s['barcodeText'],
            'brandLogo' => $s['brandLogo'],
            'miniLogo' => $s['miniLogo'],
            'packLogo' => $s['packLogo'],
        ])
    </div>
@endforeach

</body>
</html>

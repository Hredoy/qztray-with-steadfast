<!doctype html>
<html>
<head>
    <meta charset="utf-8">

    <style>
        @page { size: 3in 4in; margin: 10px; }
        html, body {
            margin: 0 !important;
            padding: 0 !important;
            height: 4in;
            width: 3in;
            font-family: "DejaVu Sans", sans-serif;
        }

        .sheet {
            margin: 0 !important;
            padding: 6pt;
            page-break-after: avoid !important;
            page-break-before: avoid !important;
        }

        .b-b{ border-bottom:2pt solid #000; }
        .b-t{ border-top:2pt solid #000; }
        .right{ text-align:right; }
        .center{ text-align:center; }
        .bold{ font-weight:800; }

        /* ===== FIXED ASSET SIZES (from your inches) ===== */
        .img-brand{ height:30pt; width:auto; }     /* 0.5672in */
        .img-qr{ height:30pt; width:30pt; }        /* 0.5385/0.5461in */
        .img-bar{ height:20pt; width:100%; }       /* 0.3959in */
        .img-mini{ max-width:28pt; max-height:30pt; width:auto; height:auto; }
        .img-pack{ height:20pt; width:auto; }      /* 0.3643in */
        .img-steadfast{ height:20pt; width:auto; } /* 0.1806in */
        .courier-badge{ font-size:9pt; font-weight:800; letter-spacing:0.5pt; white-space:nowrap; }

        /* ===== HEADER ===== */
        .hdr{ padding-bottom:3pt; margin-bottom:3pt; }
        .title{ font-size:12pt; font-weight:800; margin:0; line-height:1.0; white-space:nowrap; overflow:hidden; max-width:118pt; text-align:left; }
        .id{ font-size:11pt; font-weight:800; margin:0; line-height:1.0; text-align:left; }
        .courier-tag{ font-size:6.5pt; font-weight:700; letter-spacing:0.3pt; text-align:left; margin-top:1pt; }

        /* ===== BARCODE ===== */
        .bar{ padding:3pt 0 3pt; margin-bottom:3pt; }
        .barcode-text{ font-size:7.5pt; text-align:center; margin-top:1pt; }

        /* ===== META: Type + Tracking ID (courier-agnostic, tracking id centered/prominent) =====
           Single row, same footprint as the original two-line meta table —
           no second stacked table, so the fixed-height sections below still
           fit on one page. */
        .meta{ padding:3pt 0; margin-bottom:3pt; }
        .id-table{ width:100%; border-collapse:collapse; }
        .id-table td{ vertical-align:top; padding:0; }
        .id-table td.tracking{ text-align:center; border-left:1pt solid #000; padding-left:6pt; }
        .id-label{ font-size:6.5pt; font-weight:700; letter-spacing:0.4pt; text-transform:uppercase; }
        .id-value{ font-size:9pt; font-weight:800; margin-top:1pt; }
        .id-value.tracking-value{ font-size:11pt; margin-top:1pt; word-break:break-all; }

        .addr-cod-wrap{
            height:120pt;        /* 1.9172in total */
            overflow:hidden;
        }

        .addr{
            border:1pt solid #000;
            border-radius:8pt;
            padding:5pt;
            height:70pt;         /* part of 138pt */
            box-sizing:border-box;
            position:relative;
            font-size:8.5pt;
            line-height:1.15;
            overflow:hidden;
            margin-bottom:4pt;
        }
        .wrap-anywhere{ overflow-wrap:anywhere; word-break:break-word; }

        .cod{
            border:1pt solid #000;
            border-radius:8pt;
            overflow:hidden;
            width:100%;
        }
        .cod td{
            font-size:12pt;
            font-weight:800;
            padding:5pt;
        }
        .cod .l{ border-right:2pt solid #000; width:50%; }
        .cod .r{ width:50%; text-align:right; }

        .ftr{ padding-top:0pt; font-size:5pt; }
        .small{ font-size:5pt; font-weight:800; }

        *{ page-break-inside: avoid; }
    </style>

</head>

<body>
<div class="sheet">
    <div class="hdr b-b">
        <table width="100%" cellspacing="0" cellpadding="0">
            <tr>
                <td width="50pt" style="vertical-align:middle;">
                    <img src="{{ $brandLogo }}" class="img-brand" alt="Brand">
                </td>

                <td class="center" style="vertical-align:middle;">
                    <p class="title">{{ $courier['store_name'] }}</p>
                    <p class="id">ID:{{ $courier['store_id'] }}</p>
                    <div class="courier-tag">{{ strtoupper($courier['name']) }} DELIVERY</div>
                </td>

                <td width="45pt" class="right" style="vertical-align:middle;">
                    <img src="{{ $qrBase64 }}" class="img-qr" alt="QR">
                </td>
            </tr>
        </table>
    </div>
    <div class="bar b-b">
        <img src="{{ $barcodeBase64 }}" class="img-bar" alt="Barcode">
    </div>
    <div class="meta b-b">
        <table class="id-table" cellspacing="0" cellpadding="0">
            <tr>
                <td width="50%">
                    <div class="id-label">Type</div>
                    <div class="id-value">{{ $courier['name'] }}</div>
                </td>
                <td width="50%" class="tracking">
                    <div class="id-label">Tracking ID</div>
                    <div class="id-value tracking-value">{{ $courier['consignment_id'] ?? '-' }}</div>
                </td>
            </tr>
        </table>
    </div>
    <div class="addr-cod-wrap">
        <div class="addr">
            <table width="100%" cellspacing="0" cellpadding="0">
                <tr>
                    <td style="vertical-align:top;">
                        <div class="wrap-anywhere"><span class="bold">Name:</span> {{ $recipient['name'] }}</div>
                        <div class="wrap-anywhere"><span class="bold">Phone:</span> {{ $recipient['phone'] }}</div>
                        <div class="wrap-anywhere"><span class="bold">Address:</span> {{ $recipient['address'] }}</div>
                    </td>
                    <td width="28pt" class="right" style="vertical-align:bottom;">
                        <img src="{{ $miniLogo }}" class="img-mini" alt="Mini Logo">
                    </td>
                </tr>
            </table>
        </div>

        <table class="cod" cellspacing="0" cellpadding="0">
            <tr>
                <td class="l">COD</td>
                <td class="r">{{ $invoice->cod }}</td>
            </tr>
        </table>

    </div>
    <div class="ftr b-t">
        <table width="100%" cellspacing="0" cellpadding="0">
            <tr>
                <td width="70pt" style="vertical-align:bottom;">
                    <img src="{{ $packLogo }}" class="img-pack" alt="Packaging">
                </td>

                <td class="center small" style="vertical-align:bottom;">
                    thanks for purchase
                </td>

                <td width="80pt" class="right" style="vertical-align:bottom;">
                    @if($courier['logo'])
                        <img src="{{ $courier['logo'] }}" class="img-steadfast" alt="{{ $courier['name'] }}">
                    @else
                        <div class="courier-badge">{{ strtoupper($courier['name']) }}</div>
                    @endif
                    <div class="small">{{ $courier['site'] }}</div>
                </td>
            </tr>
        </table>
    </div>
</div>
</body>
</html>

<!doctype html>
<html>
<head>
    <meta charset="utf-8">

    <style>
        @page { size: 2.98in 3.98in; margin: 0; }
        html, body {
            margin: 0 !important;
            padding: 0 !important;
            width: 214.56pt;
            height: 284pt;
            overflow: hidden;
            font-family: "DejaVu Sans", sans-serif;
            color: #000;
            background: #fff;
        }

        * { box-sizing: border-box; }

        .sheet {
            width: 214.56pt;
            height: 282pt;
            padding: 4pt 4.5pt 0 4.5pt;
            overflow: hidden;
            page-break-before: avoid;
            page-break-after: avoid;
        }

        /* Fixed-height label: every band below is absolutely positioned and sums to 275pt. */
        .label {
            position: relative;
            width: 205.56pt;
            height: 278pt;
            overflow: hidden;
            border: 1.5pt solid #000;
            border-radius: 5pt;
        }

        .band { position: absolute; left: 0; right: 0; overflow: hidden; border-bottom: .8pt solid #000; }
        .pad { padding-left: 6pt; padding-right: 6pt; }
        .right { text-align: right; }
        .center { text-align: center; }
        .wrap { overflow-wrap: anywhere; word-break: break-word; }
        td { padding: 0; vertical-align: middle; }

        /* header 0-30 */
        .header { top: 0; height: 30pt; }
        .logo-cell { width: 30pt; text-align: center; }
        .brand-logo { max-width: 24pt; max-height: 20pt; width: auto; height: auto; }
        .brand-name { font-size: 10pt; font-weight: 900; line-height: 1; white-space: nowrap; overflow: hidden; }
        .brand-sub { margin-top: 2pt; font-size: 4.4pt; font-weight: 800; letter-spacing: .6pt; text-transform: uppercase; white-space: nowrap; }
        .store-meta {
            width: 70pt;
            border-left: 1pt solid #000;
            padding-left: 4pt;
            font-size: 5pt;
            font-weight: 800;
            line-height: 1.4;
            white-space: nowrap;
        }

        /* courier 30-58 */
        .courier { top: 30pt; height: 28pt; }
        .courier-name { font-size: 12pt; font-weight: 900; line-height: 1; text-transform: uppercase; white-space: nowrap; }
        .courier-caption { font-size: 5pt; font-weight: 800; }
        .courier-value { margin-top: 2pt; font-size: 6.6pt; font-weight: 900; line-height: 1.05; }
        .payment-box {
            width: 52pt;
            height: 20pt;
            background: #000;
            color: #fff;
            border-radius: 4pt;
            text-align: center;
            font-size: 11pt;
            font-weight: 900;
            line-height: 1;
            padding-top: 2.5pt;
        }
        .payment-small { display: block; margin-top: 1pt; font-size: 4.2pt; font-weight: 800; }

        /* consignment 58-88 */
        .consignment { top: 58pt; height: 30pt; }
        .section-label { font-size: 5.2pt; font-weight: 800; line-height: 1; }
        .consignment-value { margin-top: 3pt; font-weight: 900; line-height: 1; letter-spacing: .1pt; white-space: nowrap; }
        .qr-cell { width: 34pt; border-left: 1pt solid #000; text-align: center; }
        .qr { width: 23pt; height: 23pt; }
        .qr-copy { width: 40pt; font-size: 5pt; font-weight: 800; line-height: 1.15; padding-left: 3pt; }

        /* order info 88-110 */
        .order-info { top: 88pt; height: 22pt; }
        .info-cell { border-left: 1pt solid #000; padding-left: 4pt; vertical-align: middle; }
        .info-cell:first-child { border-left: 0; padding-left: 0; }
        .info-label { font-size: 4.8pt; font-weight: 800; line-height: 1; }
        .info-value { margin-top: 2pt; font-size: 5.6pt; font-weight: 900; line-height: 1.05; white-space: nowrap; }

        /* ship to 110-198 */
        .ship { top: 110pt; height: 90pt; }
        .ship-panel {
            position: absolute;
            top: 6pt;
            left: 6pt;
            right: 6pt;
            bottom: 4pt;
            border: .8pt solid #000;
            border-radius: 3pt;
        }
        .ship-tag {
            position: absolute;
            top: -5pt;
            left: -.8pt;
            background: #000;
            color: #fff;
            border-radius: 3pt;
            padding: 2.5pt 8pt;
            font-size: 6.6pt;
            font-weight: 900;
            line-height: 1;
        }
        .recipient-name {
            position: absolute;
            top: 9pt;
            left: 5pt;
            right: 5pt;
            height: 15pt;
            overflow: hidden;
            font-size: 9.6pt;
            font-weight: 900;
            line-height: 1.3;
            white-space: nowrap;
        }
        .phone-line {
            position: absolute;
            top: 23pt;
            left: 5pt;
            right: 5pt;
            height: 8pt;
            overflow: hidden;
            font-size: 6.6pt;
            font-weight: 800;
            line-height: 1.1;
            white-space: nowrap;
        }
        .address-line {
            position: absolute;
            top: 32.5pt;
            left: 5pt;
            right: 5pt;
            height: 25pt;
            overflow: hidden;
            font-size: 5.6pt;
            font-weight: 700;
            line-height: 1;
        }
        .recipient-prefix { font-weight: 900; margin-right: 3pt; }
        .cod-panel {
            position: absolute;
            left: 4pt;
            right: 4pt;
            top: 58pt;
            height: 16pt;
            border: 1.1pt solid #000;
            border-radius: 4pt;
            overflow: hidden;
        }
        .cod-table { width: 100%; height: 13.8pt; }
        .cod-panel-label {
            width: 46pt;
            border-right: 1pt solid #000;
            text-align: center;
            font-size: 5.4pt;
            font-weight: 900;
            line-height: 1.1;
        }
        .cod-panel-amount { font-size: 11.5pt; font-weight: 900; line-height: 1; padding-left: 8pt; white-space: nowrap; }
        .prepaid { font-size: 11pt; letter-spacing: .5pt; }

        /* barcode 198-232 */
        .barcode { top: 200pt; height: 30pt; padding-top: 3pt; }
        .barcode-img { display: block; margin: 0 auto; width: 140pt; height: 16pt; }
        .barcode-text { margin-top: 2pt; font-size: 5.6pt; font-weight: 900; letter-spacing: .6pt; line-height: 1; white-space: nowrap; }

        /* handling 232-258 */
        .handling { top: 230pt; height: 26pt; padding-top: 3pt; padding-bottom: 1pt; }
        .handling-item {
            width: 33.33%;
            border-left: 1pt solid #000;
            text-align: center;
            font-size: 4.8pt;
            font-weight: 800;
            line-height: 1.1;
        }
        .handling-item:first-child { border-left: 0; }
        .handling-mark { display: block; margin-bottom: 1.5pt; font-size: 8pt; font-weight: 900; line-height: 1; }

        /* footer 258-275 */
        .footer {
            position: absolute;
            top: 256pt;
            left: 0;
            right: 0;
            height: 18pt;
            padding-top: 5.5pt;
            font-size: 5.4pt;
            font-weight: 800;
            text-align: center;
            line-height: 1;
            overflow: hidden;
        }
    </style>
</head>

<body>
<div class="sheet">
    <div class="label">
        <div class="band header pad">
            <table width="100%" cellspacing="0" cellpadding="0">
                <tr>
                    <td class="logo-cell">
                        <img src="{{ $brandLogo }}" class="brand-logo" alt="Brand">
                    </td>
                    <td style="padding-left:4pt;">
                        <div class="brand-name">{{ $courier['store_name'] }}</div>
                        <div class="brand-sub">Shop more live better</div>
                    </td>
                    <td class="store-meta">
                        Store ID: {{ $courier['store_id'] }}<br>
                        Courier: {{ $courier['name'] }}<br>
                        {{ $courier['site'] }}
                    </td>
                </tr>
            </table>
        </div>

        <div class="band courier pad">
            <table width="100%" cellspacing="0" cellpadding="0">
                <tr>
                    <td>
                        <div class="courier-name">{{ $courier['name'] }}</div>
                    </td>
                    <td width="58pt" style="border-left:1pt solid #000; padding-left:6pt;">
                        <div class="courier-caption">Courier Service</div>
                        <div class="courier-value">{{ $courier['name'] }}</div>
                    </td>
                    <td width="60pt" class="right">
                        <div class="payment-box">
                            {{ $shipment['payment_type'] }}
                            <span class="payment-small">{{ $shipment['payment_type'] === 'COD' ? 'Cash on Delivery' : 'Paid Order' }}</span>
                        </div>
                    </td>
                </tr>
            </table>
        </div>

        <div class="band consignment pad">
            <table width="100%" cellspacing="0" cellpadding="0">
                <tr>
                    <td>
                        <div class="section-label">Consignment ID</div>
                        @php($cid = (string) ($courier['consignment_id'] ?? '-'))
                        <div class="consignment-value" style="font-size: {{ strlen($cid) > 16 ? 7.5 : (strlen($cid) > 12 ? 9.5 : 11.5) }}pt;">{{ $cid }}</div>
                    </td>
                    <td class="qr-cell">
                        <img src="{{ $qrBase64 }}" class="qr" alt="QR">
                    </td>
                    <td class="qr-copy">Scan to track<br>consignment</td>
                </tr>
            </table>
        </div>

        <div class="band order-info pad">
            <table width="100%" cellspacing="0" cellpadding="0">
                <tr>
                    <td class="info-cell" style="width:35%;">
                        <div class="info-label">Invoice ID</div>
                        <div class="info-value">{{ $shipment['invoice_id'] }}</div>
                    </td>
                    <td class="info-cell" style="width:27%;">
                        <div class="info-label">Order Date</div>
                        <div class="info-value">{{ $shipment['order_date'] }}</div>
                    </td>
                    <td class="info-cell" style="width:17%;">
                        <div class="info-label">Package</div>
                        <div class="info-value">{{ $shipment['package_number'] }}</div>
                    </td>
                    <td class="info-cell" style="width:21%;">
                        <div class="info-label">Weight</div>
                        <div class="info-value">{{ $shipment['weight'] }}</div>
                    </td>
                </tr>
            </table>
        </div>

        <div class="band ship">
            <div class="ship-panel">
                <div class="ship-tag">Ship To</div>
                <div class="recipient-name">{{ $recipient['name'] }}</div>
                <div class="phone-line wrap"><span class="recipient-prefix">Ph</span>{{ $recipient['phone'] }}</div>
                <div class="address-line wrap"><span class="recipient-prefix">To</span>{{ $recipient['address'] }}</div>

                <div class="cod-panel"><table class="cod-table" cellspacing="0" cellpadding="0">
                    <tr>
                        <td class="cod-panel-label">{{ $shipment['payment_type'] === 'COD' ? 'COD AMOUNT' : 'PAYMENT' }}</td>
                        <td class="cod-panel-amount {{ $shipment['payment_type'] === 'COD' ? '' : 'prepaid' }}">
                            @if($shipment['payment_type'] === 'COD')
                                Tk {{ $shipment['cod_amount'] }}
                            @else
                                PREPAID
                            @endif
                        </td>
                    </tr>
                </table></div>
            </div>
        </div>

        <div class="band barcode pad center">
            <img src="{{ $barcodeBase64 }}" class="barcode-img" alt="Barcode">
            <div class="barcode-text">{{ $barcodeText }}</div>
        </div>

        <div class="band handling pad">
            <table width="100%" height="21pt" cellspacing="0" cellpadding="0">
                <tr>
                    <td class="handling-item"><span class="handling-mark">&#10004;</span>{{ $handling[0] ?? 'Handle with care' }}</td>
                    <td class="handling-item"><span class="handling-mark">&#9730;</span>{{ $handling[1] ?? 'Keep dry' }}</td>
                    <td class="handling-item"><span class="handling-mark">&#8648;</span>{{ $handling[2] ?? 'This side up' }}</td>
                </tr>
            </table>
        </div>

        <div class="footer">
            Thank you for shopping with us!
        </div>
    </div>
</div>
</body>
</html>

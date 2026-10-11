<!doctype html>
<html>
<head>
    <meta charset="utf-8">
    <style>
        /* Each page = 80mm × 200mm — must match Windows printer custom paper size */
        @page {
            margin: 0;
            size: 226.77pt 566.93pt;
        }

        html, body {
            margin: 0;
            padding: 0;
            font-family: DejaVu Sans, Arial, sans-serif;
            font-size: 9pt;
            color: #000;
        }

        /* ── PAGE WRAPPER ───────────────────────────────────────────── */
        /* Each .page is exactly one printed receipt = one auto-cut     */
        .page {
            width: 226.77pt;
            height: 566.93pt;
            box-sizing: border-box;
            page-break-after: always;
            overflow: hidden;
        }
        .page:last-child {
            page-break-after: auto;
        }

        /* ── PAGE 1 : LOGO ──────────────────────────────────────────── */
        .logo-page {
            display: block;
            text-align: center;
            padding: 20pt 10pt;
        }
        .logo-page img {
            width: 80%;
            height: auto;
            margin: 0 auto 16pt auto;
            display: block;
        }
        .logo-page .tagline {
            font-size: 8pt;
            color: #555;
            text-align: center;
        }

        /* ── PAGE 2 : INSTRUCTION RECEIPT ──────────────────────────── */
        .receipt-page {
            padding: 6pt 8pt 8pt 8pt;
        }

        /* Dividers */
        .dashed { border: none; border-top: 1pt dashed #000; margin: 4pt 0; }
        .solid  { border: none; border-top: 1pt solid  #000; margin: 4pt 0; }

        /* Header */
        .r-header { text-align: center; margin-bottom: 3pt; }
        .r-header .doc-title { font-size: 9pt; font-weight: bold; letter-spacing: 0.8pt; }
        .r-header .sub       { font-size: 7pt; color: #555; }

        /* Info rows */
        .row { margin: 1.5pt 0; font-size: 8pt; }
        .row .lbl { font-weight: bold; }

        /* Section title */
        .sec { font-size: 7.5pt; font-weight: bold; text-transform: uppercase; letter-spacing: 0.4pt; margin: 3pt 0 1.5pt 0; }

        /* Address */
        .body-text { font-size: 8pt; line-height: 1.4; white-space: pre-wrap; word-break: break-all; overflow-wrap: anywhere; }

        /* Totals */
        .totals { width: 100%; font-size: 8pt; }
        .totals td { padding: 1pt 0; vertical-align: top; }
        .totals td.r { text-align: right; }
        .totals .bold  { font-weight: bold; }
        .totals .large { font-size: 10pt; font-weight: bold; }

        /* Items table */
        .items-table { width: 100%; border-collapse: collapse; font-size: 7pt; margin-top: 1.5pt; }
        .items-table thead tr { border-bottom: 1pt solid #000; }
        .items-table th { padding: 1.5pt 1.5pt; text-align: left; font-weight: bold; }
        .items-table th.r { text-align: right; }
        .items-table td { padding: 2pt 1.5pt; border-bottom: 0.5pt dashed #aaa; vertical-align: top; }
        .items-table td.r { text-align: right; }
        .items-table .detail    { font-size: 6.5pt; color: #444; }
        .items-table .note-cell { font-size: 6.5pt; color: #333; font-style: italic; }
        .items-table .no-items td { text-align: center; color: #777; padding: 4pt 0; }

        /* Footer */
        .footer { text-align: center; font-size: 7.5pt; color: #555; margin-top: 4pt; }
        .footer .thanks { font-size: 9pt; font-weight: bold; color: #000; }
    </style>
    <style>@include('prints.pdf._bn-font')</style>
</head>
<body>

{{-- ═══════════════════════════════════════════════════════════
     PAGE 1 — Logo  (auto-cut after this page)
═══════════════════════════════════════════════════════════ --}}
<div class="page logo-page">
    @if($logo)
    <img src="{{ $logo }}" alt="Brand Logo">
    @endif
    <div class="tagline">Thank you for your order!</div>
</div>

{{-- ═══════════════════════════════════════════════════════════
     PAGE 2 — Instruction Receipt  (auto-cut after this page)
═══════════════════════════════════════════════════════════ --}}
<div class="page receipt-page">

    <div class="r-header">
        <div class="doc-title">INSTRUCTION &amp; PAYSLIP</div>
        <div class="sub">{{ now()->format('d M Y, h:i A') }}</div>
    </div>

    <hr class="solid">

    <div class="row"><span class="lbl">Invoice #:</span> {{ $invoice->invoice_id }}</div>
    @if($invoice->stead_fast_id)
    <div class="row"><span class="lbl">Steadfast:</span> {{ $invoice->stead_fast_id }}</div>
    @endif
    <div class="row"><span class="lbl">Delivery:</span> {{ $invoice->delivery_type == 1 ? 'Pick-up' : 'Home Delivery' }}</div>

    <hr class="dashed">

    <div class="sec">Customer</div>
    <div class="row"><span class="lbl">Name:</span> {{ $invoice->name }}</div>
    <div class="row"><span class="lbl">Phone:</span> {{ $invoice->phone }}</div>
    <div class="row"><span class="lbl">Address:</span></div>
    <div class="body-text" style="margin-left:4pt;">{{ $invoice->address }}</div>

    <hr class="dashed">

    <div class="sec">Purchase Items</div>
    <table class="items-table">
        <thead>
            <tr>
                <th style="width:42%">Item</th>
                <th class="r" style="width:13%">Qty</th>
                <th style="width:25%">Details</th>
                <th style="width:20%">Note</th>
            </tr>
        </thead>
        <tbody>
            @forelse($items as $row)
            <tr>
                <td>{{ $row['item'] ?? '' }}</td>
                <td class="r">{{ $row['qty'] ?: '-' }}</td>
                <td class="detail">{{ $row['details'] ?? '' }}</td>
                <td class="note-cell">{{ $row['note'] ?? '' }}</td>
            </tr>
            @empty
            <tr class="no-items"><td colspan="4">No items parsed.</td></tr>
            @endforelse
        </tbody>
    </table>

    <hr class="solid">

    <div class="sec">Payment</div>
    <table class="totals">
        <tr>
            <td>Total</td>
            <td class="r bold">৳ {{ number_format($invoice->total, 2) }}</td>
        </tr>
        <tr>
            <td>COD Amount</td>
            <td class="r large">৳ {{ number_format($invoice->cod, 2) }}</td>
        </tr>
        @if($invoice->wgt)
        <tr>
            <td>Weight</td>
            <td class="r">{{ $invoice->wgt }}</td>
        </tr>
        @endif
    </table>

    <hr class="dashed">

    <div class="footer">
        <div class="thanks">Thank You!</div>
        <div>Please handle with care.</div>
    </div>

</div>
</body>
</html>

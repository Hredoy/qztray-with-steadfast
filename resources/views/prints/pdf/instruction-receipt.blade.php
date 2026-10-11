<!doctype html>
<html>
<head>
    <meta charset="utf-8">
    <style>
        @page {
            margin: 0;
            size: 226.77pt 566.93pt; /* 80mm x 200mm — match Windows driver */
        }

        html, body {
            margin: 0;
            padding: 0;
            font-family: DejaVu Sans, Arial, sans-serif;
            font-size: 9pt;
            color: #000;
            width: 226.77pt;
        }

        .receipt {
            width: 226.77pt;
            padding: 6pt 8pt 10pt 8pt;
            box-sizing: border-box;
        }

        /* Logo */
        .logo-wrap { text-align: center; margin-bottom: 5pt; }
        .logo-wrap img { width: 50%; height: auto; display: block; margin: 0 auto; }

        /* Dividers */
        .dashed { border: none; border-top: 1pt dashed #000; margin: 5pt 0; }
        .solid  { border: none; border-top: 1pt solid  #000; margin: 5pt 0; }

        /* Header */
        .header { text-align: center; margin-bottom: 4pt; }
        .header .doc-title { font-size: 10pt; font-weight: bold; letter-spacing: 1pt; }
        .header .sub { font-size: 7pt; color: #555; margin-top: 1pt; }

        /* Info rows */
        .row { margin: 2pt 0; font-size: 8pt; }
        .row .lbl { font-weight: bold; }

        /* Section title */
        .sec { font-size: 8pt; font-weight: bold; text-transform: uppercase; letter-spacing: 0.4pt; margin: 4pt 0 2pt 0; }

        /* Address text */
        .body-text { font-size: 8pt; line-height: 1.4; white-space: pre-wrap; word-break: break-all; overflow-wrap: anywhere; }

        /* Totals */
        .totals { width: 100%; font-size: 8pt; }
        .totals td { padding: 1.5pt 0; vertical-align: top; }
        .totals td.r { text-align: right; }
        .totals .bold { font-weight: bold; }
        .totals .large { font-size: 10pt; font-weight: bold; }

        /* Purchase items table */
        .items-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 7.5pt;
            margin-top: 2pt;
        }
        .items-table thead tr {
            border-bottom: 1pt solid #000;
        }
        .items-table th {
            padding: 2pt 2pt;
            text-align: left;
            font-size: 7pt;
            font-weight: bold;
        }
        .items-table th.r { text-align: right; }
        .items-table td {
            padding: 2.5pt 2pt;
            border-bottom: 0.5pt dashed #aaa;
            vertical-align: top;
        }
        .items-table td.r { text-align: right; }
        .items-table .detail { font-size: 7pt; color: #444; }
        .items-table .note-cell { font-size: 7pt; color: #333; font-style: italic; }
        .items-table .no-items td { text-align: center; font-size: 8pt; color: #777; padding: 6pt 0; }

        /* Footer */
        .footer { text-align: center; font-size: 7.5pt; color: #555; margin-top: 6pt; }
        .footer .thanks { font-size: 9pt; font-weight: bold; color: #000; }
    </style>
    <style>@include('prints.pdf._bn-font')</style>
</head>
<body>
<div class="receipt">

    {{-- Logo --}}
    @if($logo)
    <div class="logo-wrap">
        <img src="{{ $logo }}" alt="Brand Logo">
    </div>
    @endif

    {{-- Document header --}}
    <div class="header">
        <div class="doc-title">INSTRUCTION &amp; PAYSLIP</div>
        <div class="sub">{{ now()->format('d M Y, h:i A') }}</div>
    </div>

    <hr class="solid">

    {{-- Invoice meta --}}
    <div class="row"><span class="lbl">Invoice #:</span> {{ $invoice->invoice_id }}</div>
    @if($invoice->stead_fast_id)
    <div class="row"><span class="lbl">Steadfast:</span> {{ $invoice->stead_fast_id }}</div>
    @endif
    <div class="row"><span class="lbl">Delivery:</span> {{ $invoice->delivery_type == 1 ? 'Pick-up' : 'Home Delivery' }}</div>

    <hr class="dashed">

    {{-- Customer --}}
    <div class="sec">Customer</div>
    <div class="row"><span class="lbl">Name:</span> {{ $invoice->name }}</div>
    <div class="row"><span class="lbl">Phone:</span> {{ $invoice->phone }}</div>
    <div class="row"><span class="lbl">Address:</span></div>
    <div class="body-text" style="margin-left:4pt;">{{ $invoice->address }}</div>

    <hr class="dashed">

    {{-- AI-parsed purchase items --}}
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
            <tr class="no-items">
                <td colspan="4">No items parsed.</td>
            </tr>
            @endforelse
        </tbody>
    </table>

    <hr class="solid">

    {{-- Payment --}}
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

    {{-- Footer --}}
    <div class="footer">
        <div class="thanks">Thank You!</div>
        <div>Please handle with care.</div>
    </div>

</div>
</body>
</html>

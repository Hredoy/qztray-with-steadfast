<?php

return [
    'printer_name' => env('DIRECT_PRINT_PRINTER', 'Xprinter XP-T361U'),
    'sumatra_path' => env('SUMATRA_PDF_PATH', 'C:\\SumatraPDF\\SumatraPDF.exe'),
    'linux_command' => env('LINUX_PRINT_COMMAND', 'lp'),

    // POS receipt roll width: 80 or 58 (mm). The length follows the invoice.
    'thermal_width_mm' => env('THERMAL_PAPER_WIDTH', 80),

    // Wait between two receipts or fulfillment slips, to tear off the first.
    'cut_pause_seconds' => env('PRINT_CUT_PAUSE_SECONDS', 8),

    // Paper sizes in DomPDF points [x1, y1, x2, y2]  (1 inch = 72 pt)
    'paper' => [
        'packaging_slip' => [0, 0, 214.56, 286.56], // 2.98 in x 3.98 in
        'logo'           => [0, 0, 144, 215.28],    // 2 in × 2.99 in
        'receipt'        => [0, 0, 226.77, 566.93], // 80 mm × 200 mm — set SAME in Windows driver
    ],
];

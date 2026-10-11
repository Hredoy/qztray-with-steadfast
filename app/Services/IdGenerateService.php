<?php

namespace App\Services;

use App\Models\Invoice;

class IdGenerateService
{
    public function generateNextSaleInvoiceNo(): string
    {
        $saleInvoiceCount = Invoice::where('created_at', 'like', date('Y-m-d').'%')->count();

        return 'SI-'.date('ymd').sprintf('%04d', $saleInvoiceCount + 1);
    }

    public function generateNextPurchaseReturnNo(): string
    {
        $count = \App\Models\PurchaseReturn::where('created_at', 'like', date('Y-m-d').'%')->count();

        return 'PR-'.date('ymd').sprintf('%04d', $count + 1);
    }

    public function generateNextSaleReturnNo(): string
    {
        $count = \App\Models\SaleReturn::where('created_at', 'like', date('Y-m-d').'%')->count();

        return 'SR-'.date('ymd').sprintf('%04d', $count + 1);
    }

    public function generateNextPurchaseQuotationNo(): string
    {
        $count = \App\Models\PurchaseQuotation::where('created_at', 'like', date('Y-m-d').'%')->count();

        return 'PQ-'.date('ymd').sprintf('%04d', $count + 1);
    }
}

<?php

namespace App\Http\Controllers\API\Mobile;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\OrderNote;
use App\Models\Product;
use App\Models\PurchaseImport;
use App\Services\Preorder\PreorderStats;
use App\Support\Erp\PreorderSettings;
use App\Support\MobileData;

class DashboardController extends Controller
{
    public function index()
    {
        return response()->json([
            'stats' => [
                'customers' => Customer::count(),
                'order_notes' => OrderNote::count(),
                'invoices' => Invoice::count(),
                'products' => Product::count(),
                'purchase_imports' => PurchaseImport::count(),
                'revenue_total' => (float) Invoice::revenueRecognised()->sum('total'),
                'order_note_due_total' => (float) OrderNote::sum('due'),
            ],
            'preorder' => (PreorderSettings::enabled() || Invoice::where('sale_type', 'preorder')->exists()) ? app(PreorderStats::class)->summary() : null,
            'recent_invoices' => Invoice::query()
                ->latest('id')
                ->limit(5)
                ->get()
                ->map(fn (Invoice $invoice) => MobileData::invoice($invoice))
                ->values(),
            'recent_order_notes' => OrderNote::query()
                ->latest('id')
                ->limit(5)
                ->get()
                ->map(fn (OrderNote $orderNote) => MobileData::orderNote($orderNote))
                ->values(),
        ]);
    }
}

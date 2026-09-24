<?php

namespace App\Http\Controllers\API\Mobile;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\OrderNote;
use App\Services\IdGenerateService;
use App\Support\MobileData;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use SabitAhmad\SteadFast\DTO\OrderRequest;
use SabitAhmad\SteadFast\SteadFast;

class OrderNoteApiController extends Controller
{
    public function index(Request $request)
    {
        $q = $request->string('q')->toString();

        $orderNotes = OrderNote::query()
            ->with(['customer', 'invoice'])
            ->when($q, function ($query) use ($q) {
                $query->where(function ($sub) use ($q) {
                    $sub->where('name', 'like', "%{$q}%")
                        ->orWhere('phone', 'like', "%{$q}%")
                        ->orWhere('product_list', 'like', "%{$q}%");
                });
            })
            ->latest('id')
            ->paginate((int) $request->integer('per_page', 15))
            ->withQueryString();

        return response()->json([
            'data' => $orderNotes->getCollection()->map(fn (OrderNote $orderNote) => MobileData::orderNote($orderNote, $request->bearerToken()))->values(),
            'meta' => MobileData::pagination($orderNotes),
            'customers' => Customer::query()->latest('id')->get(['id', 'name', 'phone']),
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);

        $orderNote = DB::transaction(function () use ($data) {
            $customer = $this->resolveCustomer($data);

            $orderNote = $customer->orderNotes()->create([
                'name' => $data['name'],
                'phone' => $data['phone'],
                'address' => $data['address'],
                'product_list' => $data['product_list'],
                'paid' => $data['paid'],
                'due' => $data['due'],
                'total' => $data['paid'] + $data['due'],
            ]);

            $customer->addresses()->firstOrCreate(['address' => $data['address']]);

            return $orderNote->load(['customer.addresses', 'invoice']);
        });

        return response()->json([
            'message' => 'Order note created successfully.',
            'data' => MobileData::orderNote($orderNote, $request->bearerToken()),
        ], 201);
    }

    public function show(Request $request, OrderNote $orderNote)
    {
        $orderNote->load(['customer.addresses', 'invoice']);

        return response()->json(['data' => MobileData::orderNote($orderNote, $request->bearerToken())]);
    }

    public function update(Request $request, OrderNote $orderNote)
    {
        $data = $this->validated($request);

        DB::transaction(function () use ($data, $orderNote) {
            $customer = $this->resolveCustomer($data);

            $orderNote->update([
                'customer_id' => $customer->id,
                'name' => $data['name'],
                'phone' => $data['phone'],
                'address' => $data['address'],
                'product_list' => $data['product_list'],
                'paid' => $data['paid'],
                'due' => $data['due'],
                'total' => $data['paid'] + $data['due'],
            ]);

            $customer->addresses()->firstOrCreate(['address' => $data['address']]);
        });

        return response()->json([
            'message' => 'Order note updated successfully.',
            'data' => MobileData::orderNote($orderNote->fresh()->load(['customer.addresses', 'invoice']), $request->bearerToken()),
        ]);
    }

    public function destroy(OrderNote $orderNote)
    {
        if ($orderNote->invoice_id) {
            return response()->json(['message' => 'Converted order notes cannot be deleted.'], 422);
        }

        $orderNote->delete();

        return response()->json(['message' => 'Order note deleted successfully.']);
    }

    public function convert(Request $request, OrderNote $orderNote, IdGenerateService $idGenerateService, SteadFast $steadfast)
    {
        if ($orderNote->invoice_id) {
            return response()->json([
                'message' => 'Order note already converted.',
                'data' => MobileData::invoice(Invoice::findOrFail($orderNote->invoice_id), $request->bearerToken()),
            ]);
        }

        $invoice = DB::transaction(function () use ($orderNote, $idGenerateService) {
            $invoice = Invoice::create([
                'customer_id' => $orderNote->customer_id,
                'order_note_id' => $orderNote->id,
                'invoice_id' => $idGenerateService->generateNextSaleInvoiceNo(),
                'wgt' => '0.5',
                'name' => $orderNote->name,
                'phone' => $orderNote->phone,
                'address' => $orderNote->address,
                'delivery_type' => 2,
                'cod' => $orderNote->due,
                'total' => $orderNote->total,
                'instruction' => $orderNote->product_list,
                'notes' => null,
            ]);

            $orderNote->update(['invoice_id' => $invoice->id]);

            return $invoice;
        });

        $order = new OrderRequest(
            invoice: $invoice->invoice_id,
            recipient_name: $invoice->name,
            recipient_phone: $invoice->phone,
            recipient_address: $invoice->address,
            cod_amount: $invoice->cod,
            note: 'Handle with care'
        );

        $response = $steadfast->createOrder($order);

        if ($response->status) {
            $invoice->stead_fast_id = $response->consignment['consignment_id'];
            $invoice->save();
        }

        return response()->json([
            'message' => 'Order note converted successfully.',
            'data' => MobileData::invoice($invoice, $request->bearerToken()),
        ]);
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'customer_id' => ['nullable', 'exists:customers,id'],
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', 'max:255'],
            'address' => ['required', 'string', 'max:255'],
            'product_list' => ['required', 'string', 'max:5000'],
            'paid' => ['required', 'numeric', 'min:0'],
            'due' => ['required', 'numeric', 'min:0'],
        ]);
    }

    private function resolveCustomer(array $data): Customer
    {
        if (! empty($data['customer_id'])) {
            return Customer::findOrFail($data['customer_id']);
        }

        return Customer::firstOrCreate(
            ['phone' => $data['phone']],
            ['name' => $data['name']]
        );
    }
}

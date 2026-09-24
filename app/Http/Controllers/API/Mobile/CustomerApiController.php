<?php

namespace App\Http\Controllers\API\Mobile;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Support\MobileData;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CustomerApiController extends Controller
{
    public function index(Request $request)
    {
        $q = $request->string('q')->toString();

        $customers = Customer::query()
            ->with('addresses')
            ->when($q, function ($query) use ($q) {
                $query->where(function ($sub) use ($q) {
                    $sub->where('name', 'like', "%{$q}%")
                        ->orWhere('phone', 'like', "%{$q}%");
                });
            })
            ->latest('id')
            ->paginate((int) $request->integer('per_page', 15))
            ->withQueryString();

        return response()->json([
            'data' => $customers->getCollection()->map(fn (Customer $customer) => MobileData::customer($customer))->values(),
            'meta' => MobileData::pagination($customers),
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);

        $customer = DB::transaction(function () use ($data) {
            $customer = Customer::create([
                'name' => $data['name'],
                'phone' => $data['phone'],
            ]);

            foreach ($data['addresses'] as $address) {
                $customer->addresses()->create($address);
            }

            return $customer->load('addresses');
        });

        return response()->json([
            'message' => 'Customer created successfully.',
            'data' => MobileData::customer($customer, true),
        ], 201);
    }

    public function show(Customer $customer)
    {
        $customer->load([
            'addresses',
            'orderNotes' => fn ($query) => $query->latest('id')->with('invoice'),
            'invoices' => fn ($query) => $query->latest('id'),
        ]);

        return response()->json([
            'data' => MobileData::customer($customer, true),
        ]);
    }

    public function update(Request $request, Customer $customer)
    {
        $data = $this->validated($request);

        DB::transaction(function () use ($customer, $data) {
            $customer->update([
                'name' => $data['name'],
                'phone' => $data['phone'],
            ]);

            $customer->addresses()->delete();

            foreach ($data['addresses'] as $address) {
                $customer->addresses()->create($address);
            }
        });

        return response()->json([
            'message' => 'Customer updated successfully.',
            'data' => MobileData::customer($customer->fresh()->load('addresses'), true),
        ]);
    }

    public function destroy(Customer $customer)
    {
        $customer->delete();

        return response()->json(['message' => 'Customer deleted successfully.']);
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', 'max:255'],
            'addresses' => ['required', 'array', 'min:1'],
            'addresses.*.address' => ['required', 'string', 'max:255'],
        ]);
    }
}

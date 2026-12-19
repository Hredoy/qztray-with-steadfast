<?php

namespace App\Http\Controllers;

use App\Services\Inbox\DeliveryRequestException;
use App\Services\Inbox\DeliveryRequestService;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** Unauthenticated. Every bad link gets the same 404 page; the page never carries customer data. */
class PublicDeliveryController extends Controller
{
    public function __construct(private DeliveryRequestService $requests) {}

    public function show(Request $request, string $token)
    {
        if ($request->session()->get('delivery_done')) {
            return Inertia::render('delivery/Form', ['state' => 'done']);
        }
        try {
            $this->requests->check($token);
        } catch (DeliveryRequestException) {
            return $this->invalid();
        }

        return Inertia::render('delivery/Form', ['state' => 'form']);
    }

    public function store(Request $request, string $token)
    {
        try {
            $this->requests->check($token);
        } catch (DeliveryRequestException) {
            return $this->invalid();
        }

        // A bot filling the hidden field gets the normal success path and nothing is created.
        if ($request->filled('website')) {
            return redirect("/d/$token")->with('delivery_done', true);
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'max:40', fn ($a, $v, $fail) => InboxController::canonicalPhone((string) $v) !== null ?: $fail('Enter a phone number with 10 to 15 digits.')],
            'address' => ['required', 'string', 'max:500'],
            'thana' => ['required', 'string', 'max:100'],
            'district' => ['required', 'string', 'max:100'],
            'marketing_opt_in' => ['sometimes', 'boolean'],
        ]);

        try {
            $this->requests->submit($token, $data);
        } catch (DeliveryRequestException) {
            return $this->invalid();
        }

        return redirect("/d/$token")->with('delivery_done', true);
    }

    private function invalid()
    {
        return Inertia::render('delivery/Form', ['state' => 'invalid'])->toResponse(request())->setStatusCode(404);
    }
}

<?php

namespace App\Http\Controllers\API\Shop;

use App\Http\Controllers\Controller;
use App\Services\Inbox\DeliveryRequestException;
use App\Services\Inbox\DeliveryRequestService;
use Illuminate\Http\Request;

/** The delivery-details link sent in chat. Every bad link is the same 404; no customer data goes out. */
class DeliveryController extends Controller
{
    public function __construct(private DeliveryRequestService $requests) {}

    public function show(string $token)
    {
        try {
            $this->requests->check($token);
        } catch (DeliveryRequestException) {
            abort(404);
        }

        return response()->noContent();
    }

    public function store(Request $request, string $token)
    {
        $this->show($token);
        $data = $request->validate(DeliveryRequestService::rules());
        try {
            $this->requests->submit($token, $data);
        } catch (DeliveryRequestException) {
            abort(404);
        }

        return response()->json([], 201);
    }
}

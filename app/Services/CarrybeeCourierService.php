<?php

namespace App\Services;

use App\Models\CarrybeeLog;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;

/**
 * Thin wrapper around the Carrybee Delivery API (v2).
 *
 * Endpoint paths and payload shapes follow Carrybee's published API docs.
 * Unlike Pathao, auth is a static set of headers (no OAuth token exchange).
 */
class CarrybeeCourierService
{
    public function configured(): bool
    {
        $config = config('services.carrybee');

        return filled($config['client_id'] ?? null)
            && filled($config['client_secret'] ?? null)
            && filled($config['client_context'] ?? null);
    }

    public function storeId(): ?string
    {
        return config('services.carrybee.store_id');
    }

    public function cities(): array
    {
        return $this->extractList($this->get('/api/v2/cities', [], 'cities'), 'cities');
    }

    public function zones(int $cityId): array
    {
        return $this->extractList($this->get("/api/v2/cities/{$cityId}/zones", [], 'zones'), 'zones');
    }

    public function areas(int $cityId, int $zoneId): array
    {
        return $this->extractList($this->get("/api/v2/cities/{$cityId}/zones/{$zoneId}/areas", [], 'areas'), 'areas');
    }

    public function areaSuggestion(string $search): array
    {
        return $this->extractList($this->get('/api/v2/area-suggestion', ['search' => $search], 'area_suggestion'), 'items');
    }

    public function addressDetails(string $query): array
    {
        $response = $this->post('/api/v2/address-details', ['query' => $query], 'address_details');

        return $response['data'] ?? [];
    }

    public function stores(): array
    {
        return $this->extractList($this->get('/api/v2/stores', [], 'stores'), 'stores');
    }

    public function createStore(array $data): array
    {
        $response = $this->post('/api/v2/stores', $data, 'create_store');

        return $response['data'] ?? [];
    }

    /**
     * @return array{consignment_id: ?string, delivery_fee: mixed, cod_fee: mixed, collectable_amount: mixed, raw: array}
     */
    public function createOrder(array $data): array
    {
        $response = $this->post('/api/v2/orders', $data, 'create_order');
        $order = $response['data']['order'] ?? $response['data'] ?? $response;

        return [
            'consignment_id' => $order['consignment_id'] ?? null,
            'delivery_fee' => $order['delivery_fee'] ?? null,
            'cod_fee' => $order['cod_fee'] ?? null,
            'collectable_amount' => $order['collectable_amount'] ?? null,
            'raw' => $order,
        ];
    }

    public function orderInfo(string $consignmentId): array
    {
        $response = $this->get("/api/v2/orders/{$consignmentId}/details", [], 'order_info');

        return $response['data'] ?? $response;
    }

    public function cancelOrder(string $consignmentId, string $reason): array
    {
        $response = $this->post("/api/v2/orders/{$consignmentId}/cancel", [
            'cancellation_reason' => $reason,
        ], 'cancel_order');

        return $response['data'] ?? [];
    }

    public function reversePickup(array $data): array
    {
        $response = $this->post('/api/v2/orders/reverse-pickup', $data, 'reverse_pickup');

        return $response['data'] ?? [];
    }

    public function reversePickupFromOrder(string $consignmentId, array $data): array
    {
        $response = $this->post("/api/v2/orders/{$consignmentId}/reverse-pickup", $data, 'reverse_pickup_from_order');

        return $response['data'] ?? [];
    }

    public function exchange(string $consignmentId, array $data): array
    {
        $response = $this->post("/api/v2/orders/{$consignmentId}/exchange", $data, 'exchange');

        return $response['data']['order'] ?? $response['data'] ?? [];
    }

    private function request(): PendingRequest
    {
        $config = config('services.carrybee');

        return Http::acceptJson()
            ->baseUrl(rtrim((string) $config['base_url'], '/'))
            ->timeout(20)
            ->withHeaders([
                'Client-ID' => $config['client_id'],
                'Client-Secret' => $config['client_secret'],
                'Client-Context' => $config['client_context'],
            ]);
    }

    private function get(string $endpoint, array $query, string $type): array
    {
        try {
            $response = $this->request()->get($endpoint, $query);
            $this->log($type, $query, $response->json() ?? [], $endpoint, $response->status(), $response->successful() ? null : $response->body());

            return $response->throw()->json() ?? [];
        } catch (RequestException $e) {
            $this->log($type.'_error', $query, $e->response?->json() ?? [], $endpoint, $e->response?->status() ?? 500, $e->getMessage());
            throw $e;
        }
    }

    private function post(string $endpoint, array $data, string $type): array
    {
        try {
            $response = $this->request()->post($endpoint, $data);
            $this->log($type, $data, $response->json() ?? [], $endpoint, $response->status(), $response->successful() ? null : $response->body());

            return $response->throw()->json() ?? [];
        } catch (RequestException $e) {
            $this->log($type.'_error', $data, $e->response?->json() ?? [], $endpoint, $e->response?->status() ?? 500, $e->getMessage());
            throw $e;
        }
    }

    private function extractList(array $payload, string $key): array
    {
        $list = $payload['data'][$key] ?? $payload['data'] ?? $payload;

        return is_array($list) ? array_values($list) : [];
    }

    private function log(string $type, array $request, array $response, string $endpoint, int $statusCode, ?string $error): void
    {
        try {
            CarrybeeLog::create([
                'type' => $type,
                'request' => $this->filterSensitive($request),
                'response' => $response,
                'endpoint' => $endpoint,
                'status_code' => $statusCode,
                'error' => $error,
            ]);
        } catch (\Throwable) {
            // logging must never break the booking flow
        }
    }

    private function filterSensitive(array $data): array
    {
        foreach (['client_secret'] as $key) {
            if (isset($data[$key])) {
                $data[$key] = '***FILTERED***';
            }
        }

        return $data;
    }
}

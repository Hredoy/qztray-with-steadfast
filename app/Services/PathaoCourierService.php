<?php

namespace App\Services;

use App\Models\PathaoLog;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Thin wrapper around the Pathao Courier Merchant API (v1).
 *
 * Endpoint paths and payload shapes follow Pathao's published Courier API
 * docs; verify against the merchant panel docs if Pathao changes them.
 */
class PathaoCourierService
{
    public function configured(): bool
    {
        $config = config('services.pathao');

        return filled($config['client_id'] ?? null)
            && filled($config['client_secret'] ?? null)
            && filled($config['username'] ?? null)
            && filled($config['password'] ?? null);
    }

    public function storeId(): ?string
    {
        return config('services.pathao.store_id');
    }

    public function cities(): array
    {
        return $this->extractList($this->get('/aladdin/api/v1/city-list', [], 'cities'));
    }

    public function zones(int $cityId): array
    {
        return $this->extractList($this->get("/aladdin/api/v1/cities/{$cityId}/zone-list", [], 'zones'));
    }

    public function areas(int $zoneId): array
    {
        return $this->extractList($this->get("/aladdin/api/v1/zones/{$zoneId}/area-list", [], 'areas'));
    }

    public function stores(): array
    {
        return $this->extractList($this->get('/aladdin/api/v1/stores', [], 'stores'));
    }

    public function calculatePrice(array $data): array
    {
        $response = $this->post('/aladdin/api/v1/merchant/price-plan', $data, 'price_calculation');

        return $response['data'] ?? $response;
    }

    /**
     * @return array{consignment_id: ?string, order_status: ?string, delivery_fee: mixed, raw: array}
     */
    public function createOrder(array $data): array
    {
        $response = $this->post('/aladdin/api/v1/orders', $data, 'create_order');
        $order = $response['data'] ?? $response;

        return [
            'consignment_id' => $order['consignment_id'] ?? null,
            'order_status' => $order['order_status'] ?? null,
            'delivery_fee' => $order['delivery_fee'] ?? null,
            'raw' => $order,
        ];
    }

    public function orderInfo(string $consignmentId): array
    {
        $response = $this->get("/aladdin/api/v1/orders/{$consignmentId}/info", [], 'order_info');

        return $response['data'] ?? $response;
    }

    private function accessToken(): string
    {
        return Cache::remember('pathao_courier_access_token', now()->addMinutes(50), function () {
            $config = config('services.pathao');

            $response = Http::acceptJson()
                ->baseUrl(rtrim((string) $config['base_url'], '/'))
                ->timeout(20)
                ->post('/aladdin/api/v1/issue-token', [
                    'client_id' => $config['client_id'],
                    'client_secret' => $config['client_secret'],
                    'username' => $config['username'],
                    'password' => $config['password'],
                    'grant_type' => 'password',
                ]);

            $this->log('issue_token', [], $response->json() ?? [], '/aladdin/api/v1/issue-token', $response->status(), $response->successful() ? null : $response->body());

            $response->throw();

            return (string) $response->json('access_token');
        });
    }

    private function request(): PendingRequest
    {
        return Http::acceptJson()
            ->baseUrl(rtrim((string) config('services.pathao.base_url'), '/'))
            ->timeout(20)
            ->withToken($this->accessToken());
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

    private function extractList(array $payload): array
    {
        $list = $payload['data']['data'] ?? $payload['data'] ?? $payload;

        return is_array($list) ? array_values($list) : [];
    }

    private function log(string $type, array $request, array $response, string $endpoint, int $statusCode, ?string $error): void
    {
        try {
            PathaoLog::create([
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
        foreach (['client_secret', 'password'] as $key) {
            if (isset($data[$key])) {
                $data[$key] = '***FILTERED***';
            }
        }

        return $data;
    }
}

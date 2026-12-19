<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\CarrybeeLog;
use App\Models\Invoice;
use App\Services\CarrybeeCourierService;
use App\Services\Sales\InvoiceFulfillment;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Receives delivery-status push events from Carrybee.
 *
 * Per Carrybee's Webhook Integration docs, this endpoint must, for every
 * request:
 *   - respond with HTTP 202
 *   - echo back the `X-CB-Webhook-Integration-Header` header with the exact
 *     secret value Carrybee generated for this merchant (saved under
 *     Business Settings > Integrations > Carrybee Courier — Carrybee assigns
 *     this value itself, it is not one you choose).
 *
 * The HTTP status is therefore always 202 regardless of internal outcome;
 * anything unexpected (unknown consignment id, no matching invoice, secret
 * mismatch) is only recorded in `carrybee_logs` for troubleshooting.
 */
class CarrybeeWebhookController extends Controller
{
    /**
     * Carrybee webhook "event" values mapped to a human-readable delivery status.
     */
    private const EVENT_STATUS_MAP = [
        'order.created' => 'created',
        'order.create-failed' => 'create_failed',
        'order.updated' => 'updated',
        'order.pickup-requested' => 'pickup_requested',
        'order.assigned-for-pickup' => 'assigned_for_pickup',
        'order.picked' => 'picked',
        'order.pickup-failed' => 'pickup_failed',
        'order.pickup-cancelled' => 'pickup_cancelled',
        'order.at-the-sorting-hub' => 'at_the_sorting_hub',
        'order.on-the-way-to-central-warehouse' => 'on_the_way_to_central_warehouse',
        'order.at-central-warehouse' => 'at_central_warehouse',
        'order.in-transit' => 'in_transit',
        'order.received-at-last-mile-hub' => 'received_at_last_mile_hub',
        'order.assigned-for-delivery' => 'assigned_for_delivery',
        'order.delivery-on-hold' => 'delivery_on_hold',
        'order.delivered' => 'delivered',
        'order.partial-delivery' => 'partial_delivered',
        'order.delivery-failed' => 'delivery_failed',
        'order.returned' => 'returned',
        'order.paid-return' => 'paid_return',
        'order.exchange' => 'exchange',
        'order.paid' => 'paid',
        'order.returned-at-sorting' => 'returned_at_sorting',
        'order.returned-in-transit' => 'returned_in_transit',
        'order.returned-to-merchant' => 'returned_to_merchant',
    ];

    public function handle(Request $request): Response
    {
        $payload = $request->all();
        $secret = (string) config('services.carrybee.webhook_secret');

        $incomingSecret = $request->header('X-CB-Webhook-Integration-Header');
        $secretMismatch = filled($incomingSecret) && filled($secret) && ! hash_equals($secret, $incomingSecret);

        $logType = $secretMismatch ? 'secret_mismatch' : $this->processPayload($payload);

        $this->log($payload, $logType);

        return response('', HttpResponse::HTTP_ACCEPTED)
            ->header('X-CB-Webhook-Integration-Header', $secret);
    }

    private function processPayload(array $payload): string
    {
        $consignmentId = $payload['consignment_id'] ?? null;

        if (! $consignmentId) {
            return 'missing_consignment_id';
        }

        $invoice = Invoice::query()->where('carrybee_consignment_id', $consignmentId)->first();

        if (! $invoice) {
            return 'invoice_not_found';
        }

        // Anyone can post here (the secret is echoed back to every caller), so ask Carrybee itself.
        // shortcut: synchronous API call, queue it if Carrybee starts timing the webhook out.
        try {
            $actual = app(CarrybeeCourierService::class)->orderInfo($invoice->carrybee_consignment_id)['transfer_status'] ?? null;
        } catch (\Throwable) {
            $actual = null;
        }

        if (! $actual) {
            return 'unconfirmed';
        }

        $event = $payload['event'] ?? null;
        $status = InvoiceFulfillment::confirmedCourierStatus(self::EVENT_STATUS_MAP[$event] ?? $event, $actual);

        if ($status !== $invoice->delivery_status) {
            $invoice->tracking_logs = [
                ...($invoice->tracking_logs ?? []),
                [
                    'status' => $status,
                    'source' => 'webhook',
                    'checked_at' => now()->toIso8601String(),
                ],
            ];
        }

        $invoice->delivery_status = $status;
        $invoice->delivery_status_checked_at = now();
        $invoice->save();

        return 'processed';
    }

    private function log(array $payload, string $type): void
    {
        try {
            CarrybeeLog::create([
                'type' => 'webhook_'.$type,
                'request' => $payload,
                'response' => null,
                'endpoint' => '/api/webhooks/carrybee',
                'status_code' => HttpResponse::HTTP_ACCEPTED,
                'error' => $type === 'processed' ? null : $type,
            ]);
        } catch (\Throwable) {
            // logging must never break webhook delivery
        }
    }
}

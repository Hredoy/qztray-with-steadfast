<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\PathaoLog;
use App\Services\PathaoCourierService;
use App\Services\Sales\InvoiceFulfillment;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Receives delivery-status push events from Pathao Courier.
 *
 * Per Pathao's merchant panel "Webhook Integration" checklist, this endpoint
 * must, for every request (including the verification ping Pathao sends
 * when the webhook is registered):
 *   - respond with HTTP 202
 *   - include a response header `X-Pathao-Merchant-Webhook-Integration-Secret`
 *     whose value is exactly the webhook secret Pathao generated for this
 *     merchant (saved under Business Settings > Integrations > Pathao
 *     Courier — Pathao assigns this value itself, it is not one you choose).
 *
 * The HTTP status is therefore always 202 regardless of internal outcome;
 * anything unexpected (unknown consignment id, no matching invoice, secret
 * mismatch) is only recorded in `pathao_logs` for troubleshooting.
 */
class PathaoWebhookController extends Controller
{
    public function handle(Request $request): Response
    {
        $payload = $request->all();
        $secret = (string) config('services.pathao.webhook_secret');

        $incomingSecret = $request->header('X-Pathao-Merchant-Webhook-Integration-Secret');
        $secretMismatch = filled($incomingSecret) && filled($secret) && ! hash_equals($secret, $incomingSecret);

        $logType = $secretMismatch ? 'secret_mismatch' : $this->processPayload($payload);

        $this->log($payload, $logType);

        return response('', HttpResponse::HTTP_ACCEPTED)
            ->header('X-Pathao-Merchant-Webhook-Integration-Secret', $secret);
    }

    private function processPayload(array $payload): string
    {
        $consignmentId = $payload['consignment_id']
            ?? $payload['object_id']
            ?? $payload['order_id']
            ?? null;

        if (! $consignmentId) {
            return 'missing_consignment_id';
        }

        $invoice = Invoice::query()->where('pathao_consignment_id', $consignmentId)->first();

        if (! $invoice) {
            return 'invoice_not_found';
        }

        // Anyone can post here (the secret is echoed back to every caller), so ask Pathao itself.
        // shortcut: synchronous API call, queue it if Pathao starts timing the webhook out.
        try {
            $actual = app(PathaoCourierService::class)->orderInfo($invoice->pathao_consignment_id)['order_status'] ?? null;
        } catch (\Throwable) {
            $actual = null;
        }

        if (! $actual) {
            return 'unconfirmed';
        }

        $status = InvoiceFulfillment::confirmedCourierStatus($payload['event'] ?? null, $actual);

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
            PathaoLog::create([
                'type' => 'webhook_'.$type,
                'request' => $payload,
                'response' => null,
                'endpoint' => '/api/webhooks/pathao',
                'status_code' => HttpResponse::HTTP_ACCEPTED,
                'error' => $type === 'processed' ? null : $type,
            ]);
        } catch (\Throwable) {
            // logging must never break webhook delivery
        }
    }
}

<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\Integration;
use App\Services\Inbox\InboundWhatsApp;
use App\Services\Inbox\WhatsAppCloud;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Public endpoint Meta calls. Trust comes from the verify token (setup) and the signed body (messages). */
class WhatsAppWebhookController extends Controller
{
    public function verify(Request $request): Response
    {
        $token = (string) (Integration::credentials(WhatsAppCloud::KEY)['verify_token'] ?? '');
        abort_unless($token !== '' && $request->query('hub_mode') === 'subscribe' && hash_equals($token, (string) $request->query('hub_verify_token')), 403);

        return response((string) $request->query('hub_challenge'))->header('Content-Type', 'text/plain');
    }

    public function handle(Request $request, InboundWhatsApp $inbound): Response
    {
        $secret = (string) (Integration::credentials(WhatsAppCloud::KEY)['app_secret'] ?? '');
        $expected = 'sha256='.hash_hmac('sha256', $request->getContent(), $secret);
        abort_unless($secret !== '' && hash_equals($expected, (string) $request->header('X-Hub-Signature-256')), 403);

        $inbound->handle($request->json()->all());

        return response('', 200);
    }
}

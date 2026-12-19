<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\Integration;
use App\Services\Inbox\InboundMeta;
use App\Services\Inbox\MetaGraph;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Public endpoint Meta calls for Messenger and Instagram. Same trust model as the WhatsApp one: verify token on setup, signed body for events. */
class MetaWebhookController extends Controller
{
    public function verify(Request $request): Response
    {
        $token = (string) (Integration::credentials(MetaGraph::KEY)['verify_token'] ?? '');
        abort_unless($token !== '' && $request->query('hub_mode') === 'subscribe' && hash_equals($token, (string) $request->query('hub_verify_token')), 403);

        return response((string) $request->query('hub_challenge'))->header('Content-Type', 'text/plain');
    }

    public function handle(Request $request, InboundMeta $inbound): Response
    {
        $secret = (string) (Integration::credentials(MetaGraph::KEY)['app_secret'] ?? '');
        $expected = 'sha256='.hash_hmac('sha256', $request->getContent(), $secret);
        abort_unless($secret !== '' && hash_equals($expected, (string) $request->header('X-Hub-Signature-256')), 403);

        $inbound->handle($request->json()->all());

        return response('', 200);
    }
}

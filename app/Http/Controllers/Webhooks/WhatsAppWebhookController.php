<?php

namespace App\Http\Controllers\Webhooks;

use App\Services\WhatsApp\WebhookInbox;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class WhatsAppWebhookController
{
    public function verify(Request $request): Response
    {
        $verifyToken = config()->string('whatsapp.verify_token');
        $challenge = $request->query('hub_challenge');
        $submitted = $request->query('hub_verify_token');

        abort_unless($verifyToken !== '' && is_string($submitted) && hash_equals($verifyToken, $submitted)
            && $request->query('hub_mode') === 'subscribe' && is_string($challenge)
            && ctype_digit($challenge) && strlen($challenge) <= 128, 403);

        return response($challenge)->header('Content-Type', 'text/plain');
    }

    public function receive(Request $request, WebhookInbox $inbox): Response
    {
        $body = $request->getContent();
        abort_if(strlen($body) > 2 * 1024 * 1024, 413);

        $secret = config()->string('whatsapp.app_secret');
        $signature = $request->headers->get('X-Hub-Signature-256', '');
        abort_unless($secret !== ''
            && hash_equals('sha256='.hash_hmac('sha256', $body, $secret), $signature), 403);

        $payload = json_decode($body, true, 64);
        abort_unless(is_array($payload), 400);

        $inbox->store($payload, $secret);

        return response('', 200);
    }
}

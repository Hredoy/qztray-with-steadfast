<?php

namespace App\Services\Inbox;

use App\Models\Integration;
use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/** The shop's WhatsApp number on Meta's Cloud API. Every failure is a WhatsAppException with a readable reason. */
class WhatsAppCloud
{
    public const KEY = 'whatsapp_cloud';

    /** Checks the token and subscribes our app to the account; without that Meta sends no webhooks. */
    public function connect(): array
    {
        $number = $this->call(fn ($http) => $http->get($this->setting('phone_number_id'), ['fields' => 'display_phone_number,verified_name']))->json();
        $this->call(fn ($http) => $http->post($this->setting('business_account_id').'/subscribed_apps'));

        return $number;
    }

    public function sendText(string $to, string $body): string
    {
        return $this->send($to, 'text', ['body' => $body]);
    }

    public function sendMedia(string $to, string $type, string $path, string $mime, string $name, ?string $caption): string
    {
        $mediaId = $this->call(fn ($http) => $http
            ->attach('file', fopen($path, 'r'), $name, ['Content-Type' => $mime])
            ->post($this->setting('phone_number_id').'/media', ['messaging_product' => 'whatsapp', 'type' => $mime]))->json('id');

        return $this->send($to, $type, array_filter([
            'id' => $mediaId,
            'caption' => $caption,
            'filename' => $type === 'document' ? $name : null,
        ]));
    }

    /** Approved templates without variables: we have nothing to fill them with yet. */
    public function templates(): array
    {
        $data = $this->call(fn ($http) => $http->get($this->setting('business_account_id').'/message_templates', ['status' => 'APPROVED', 'limit' => 100]))->json('data', []);

        return collect($data)
            ->where('status', 'APPROVED')
            ->reject(fn ($t) => str_contains(json_encode($t['components'] ?? []), '{{'))
            ->map(fn ($t) => [
                'name' => $t['name'],
                'language' => $t['language'],
                'body' => (string) (collect($t['components'] ?? [])->firstWhere('type', 'BODY')['text'] ?? ''),
            ])
            ->values()
            ->all();
    }

    public function sendTemplate(string $to, string $name, string $language): string
    {
        return $this->send($to, 'template', ['name' => $name, 'language' => ['code' => $language]]);
    }

    /** Streams the file to $toPath (documents can be 100 MB) and returns its mime type. */
    public function downloadMedia(string $mediaId, string $toPath): string
    {
        $info = $this->call(fn ($http) => $http->get($mediaId))->json();
        $this->call(fn ($http) => $http->timeout(300)->sink($toPath)->get($info['url']));

        return (string) ($info['mime_type'] ?? 'application/octet-stream');
    }

    private function send(string $to, string $type, array $content): string
    {
        $response = $this->call(fn ($http) => $http->post($this->setting('phone_number_id').'/messages', [
            'messaging_product' => 'whatsapp', 'to' => $to, 'type' => $type, $type => $content,
        ]));

        return $response->json('messages.0.id') ?? throw new WhatsAppException('WhatsApp did not confirm the message.');
    }

    private function setting(string $name): string
    {
        return Integration::credentials(self::KEY)[$name] ?? throw new WhatsAppException('WhatsApp is not connected: '.$name.' is missing.');
    }

    private function call(Closure $request): Response
    {
        $http = Http::baseUrl(config('services.whatsapp.graph_url'))
            ->withToken($this->setting('access_token'))
            ->connectTimeout(5)->timeout(20);

        try {
            $response = $request($http);
        } catch (ConnectionException) {
            throw new WhatsAppException('Could not reach WhatsApp. Check the internet connection.');
        }

        if ($response->failed()) {
            throw new WhatsAppException($response->json('error.message') ?? 'WhatsApp error '.$response->status());
        }

        return $response;
    }
}

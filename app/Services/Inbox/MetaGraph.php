<?php

namespace App\Services\Inbox;

use App\Models\Integration;
use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/** The shop's Facebook Page (and linked Instagram account) on Meta's Graph API. Every failure is a MetaException; nothing is retried here. */
class MetaGraph
{
    public const KEY = 'meta_pages';

    /** Graph codes for rate limits / temporary blocks (4 app, 17 user, 32 page, 613 custom); unverified against Meta's current reference. */
    private const THROTTLE_CODES = [4, 17, 32, 613];

    /** @param string|null $from the id whose /messages edge sends: the Page by default, the Instagram account for Instagram */
    public function send(string $recipientId, array $message, ?string $from = null): string
    {
        return $this->messageId($this->call(fn ($http) => $http->post(($from ?? $this->setting('page_id')).'/messages', [
            'recipient' => ['id' => $recipientId], 'messaging_type' => 'RESPONSE', 'message' => $message,
        ])));
    }

    /** Uploads the local file as the message attachment ($type is Meta's: image, audio, video or file). */
    public function sendFile(string $recipientId, string $type, string $path, string $mime, string $name, ?string $from = null): string
    {
        $handle = is_readable($path) ? @fopen($path, 'r') : false;
        if ($handle === false) {
            throw new MetaException('The file to send could not be read.');
        }

        try {
            return $this->messageId($this->call(fn ($http) => $http
                ->attach('filedata', $handle, $name, ['Content-Type' => $mime])
                ->post(($from ?? $this->setting('page_id')).'/messages', [
                    'recipient' => json_encode(['id' => $recipientId]),
                    'messaging_type' => 'RESPONSE',
                    'message' => json_encode(['attachment' => ['type' => $type, 'payload' => ['is_reusable' => false]]]),
                ])));
        } finally {
            fclose($handle);
        }
    }

    public function profileName(string $id): ?string
    {
        return $this->call(fn ($http) => $http->get($id, ['fields' => 'name']))->json('name');
    }

    /** Subscribes our app to the Page's messages; without that Meta sends no webhooks. */
    public function subscribe(): array
    {
        return $this->call(fn ($http) => $http->post($this->setting('page_id').'/subscribed_apps', ['subscribed_fields' => 'messages']))->json();
    }

    /** @return array{id: string, name: string} */
    public function page(): array
    {
        return $this->call(fn ($http) => $http->get($this->setting('page_id'), ['fields' => 'id,name']))->json();
    }

    /** Streams to $toPath and returns the mime type. The URL is a CDN link, so the Page token is not sent. */
    public function download(string $url, string $toPath): string
    {
        $parts = parse_url($url);
        $host = strtolower($parts['host'] ?? '');
        $allowed = ($parts['scheme'] ?? '') === 'https' && collect(config('services.meta.media_hosts'))
            ->contains(fn ($suffix) => $host === $suffix || str_ends_with($host, '.'.$suffix));
        if (! $allowed) {
            throw new MetaException('Refused to download media from an untrusted address.');
        }

        try {
            // No redirects: an allowlisted host must not be able to bounce us to an internal address.
            $response = Http::connectTimeout(5)->timeout(300)->withoutRedirecting()->sink($toPath)->get($url);
        } catch (\Throwable $e) {
            @unlink($toPath);
            throw $e instanceof ConnectionException ? new MetaException('Could not reach Meta. Check the internet connection.') : $e;
        }
        if ($response->redirect() || $response->failed()) {
            @unlink($toPath);
            throw new MetaException($response->redirect() ? 'Meta media download was redirected and refused.' : 'Meta media download failed ('.$response->status().').');
        }

        return (string) ($response->header('Content-Type') ?: 'application/octet-stream');
    }

    public function setting(string $name): string
    {
        return Integration::credentials(self::KEY)[$name] ?? throw new MetaException('Messenger is not connected: '.$name.' is missing.');
    }

    private function messageId(Response $response): string
    {
        return $response->json('message_id') ?? throw new MetaException('Meta did not confirm the message.');
    }

    private function call(Closure $request): Response
    {
        $http = Http::baseUrl(config('services.meta.graph_url'))
            ->withToken($this->setting('page_access_token'))
            ->connectTimeout(5)->timeout(20);

        try {
            $response = $request($http);
        } catch (ConnectionException) {
            throw new MetaException('Could not reach Meta. Check the internet connection.');
        }

        if ($response->failed()) {
            $reason = $response->json('error.message') ?? 'Meta error '.$response->status();
            if ($response->status() === 429 || in_array($response->json('error.code'), self::THROTTLE_CODES, true)) {
                throw new MetaException('Meta is limiting messages right now, try again later. ('.$reason.')');
            }
            throw new MetaException($reason);
        }

        return $response;
    }
}

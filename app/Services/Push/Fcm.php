<?php

namespace App\Services\Push;

use App\Models\PushToken;
use Google\Auth\Credentials\ServiceAccountCredentials;
use Google\Auth\HttpHandler\HttpHandlerFactory;
use GuzzleHttp\Client;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/** Firebase Cloud Messaging, HTTP v1. Never throws: a push that fails must not fail an order or a payment. */
class Fcm
{
    public function configured(): bool
    {
        return $this->credentials() !== null;
    }

    private function credentials(): ?array
    {
        $path = config('fcm.credentials');
        $json = $path && is_file($path) ? json_decode((string) file_get_contents($path), true) : null;

        return isset($json['project_id']) ? $json : null;
    }

    private function accessToken(array $credentials): string
    {
        // Keyed by the key itself, so a replaced file is used at once.
        return Cache::remember(self::tokenCacheKey($credentials), 3000, fn () => (new ServiceAccountCredentials('https://www.googleapis.com/auth/firebase.messaging', $credentials))
            ->fetchAuthToken(HttpHandlerFactory::build(new Client(['connect_timeout' => 5, 'timeout' => 15])))['access_token']);
    }

    public static function tokenCacheKey(array $credentials): string
    {
        return 'fcm.access_token.'.md5(($credentials['client_email'] ?? '').($credentials['private_key_id'] ?? ''));
    }

    /**
     * Data-only, so the app (expo-notifications reads title, message, body and channelId) and the
     * website's service worker show it themselves and get the same tap data. Returns whether Firebase took it.
     *
     * @param  array<string, mixed>  $data
     */
    public function send(PushToken $device, string $title, string $body, array $data, string $channel, ?string $image = null, ?int $ttl = null): bool
    {
        $credentials = $this->credentials();
        if (! $credentials) {
            Cache::add('fcm.off_logged', 1, 86400) && Log::info('Push is off: no Firebase service account key (FCM_CREDENTIALS).');

            return false;
        }

        // Old news is worse than none: nothing waits for an offline phone longer than this.
        $ttl ??= ['payments' => 21600, 'offers' => 14400][$channel] ?? 86400;

        try {
            $message = [
                'token' => $device->token,
                'data' => ['title' => $title, 'message' => $body, 'body' => json_encode($data), 'channelId' => $channel],
                'android' => ['priority' => in_array($channel, ['stock', 'offers', 'followups'], true) ? 'NORMAL' : 'HIGH', 'ttl' => "{$ttl}s"],
                'webpush' => ['headers' => ['Urgency' => 'high', 'TTL' => (string) $ttl]],
            ];
            // A picture needs Firebase's own notification block; Android then draws it.
            if ($image) {
                $message['android']['notification'] = ['title' => $title, 'body' => $body, 'image' => $image, 'channel_id' => $channel];
                $message['data']['image'] = $image;
            }
            $response = Http::connectTimeout(5)->timeout(15)->withToken($this->accessToken($credentials))
                ->post("https://fcm.googleapis.com/v1/projects/{$credentials['project_id']}/messages:send", ['message' => $message]);

            if ($response->successful()) {
                return true;
            }
            $codes = array_column($response->json('error.details') ?? [], 'errorCode');
            $fields = array_column(array_merge([], ...array_column($response->json('error.details') ?? [], 'fieldViolations')), 'field');
            // Only proof the token itself is bad removes it. A sender mismatch means our key is wrong, so it does not.
            if (in_array('UNREGISTERED', $codes, true) || in_array('message.token', $fields, true)) {
                $device->delete();
            } else {
                // Status only: the response can echo the token.
                Log::warning('Push refused by Firebase.', ['status' => $response->status(), 'codes' => $codes]);
            }
        } catch (\Throwable $e) {
            Log::warning('Push failed.', ['error' => $e::class]);
        }

        return false;
    }
}

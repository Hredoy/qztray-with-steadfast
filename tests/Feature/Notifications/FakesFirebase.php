<?php

namespace Tests\Feature\Notifications;

use App\Models\PushToken;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/** A pretend service account key and access token; Firebase itself is Http::fake. */
trait FakesFirebase
{
    protected function firebase(mixed $response = null): void
    {
        $path = tempnam(sys_get_temp_dir(), 'fcm');
        $key = ['type' => 'service_account', 'project_id' => 'demo'];
        file_put_contents($path, json_encode($key));
        config(['fcm.credentials' => $path]);
        // Forever: tests travel past the real token's hour.
        Cache::forever(\App\Services\Push\Fcm::tokenCacheKey($key), 'test-access');
        Http::fake(['fcm.googleapis.com/*' => $response ?? Http::response(['name' => 'ok'])]);
    }

    protected function fcmToken(string $name = 'a'): string
    {
        return str_pad("tok-$name-", 40, 'x');
    }

    protected function staffDevice(User $user, string $name = 'staff'): PushToken
    {
        return PushToken::create(['user_id' => $user->id, 'token' => $this->fcmToken($name)]);
    }

    /** @return list<array{token: string, title: string, message: string, data: array, channel: string}> */
    protected function pushes(): array
    {
        return Http::recorded(fn ($r) => str_contains($r->url(), 'fcm.googleapis.com'))->map(fn ($pair) => [
            'token' => $pair[0]['message']['token'], 'title' => $pair[0]['message']['data']['title'], 'message' => $pair[0]['message']['data']['message'],
            'data' => json_decode($pair[0]['message']['data']['body'], true), 'channel' => $pair[0]['message']['data']['channelId'],
        ])->values()->all();
    }

    /** What one device was told, by title. */
    protected function told(string $name): array
    {
        return array_values(array_map(fn ($p) => $p['title'], array_filter($this->pushes(), fn ($p) => Str::startsWith($p['token'], "tok-$name-"))));
    }
}

<?php

namespace App\Notifications;

use App\Models\PushToken;
use App\Services\Push\Fcm;

class FcmChannel
{
    public function __construct(private Fcm $fcm) {}

    public function send(object $notifiable, Notice $notice): void
    {
        $devices = $notifiable instanceof PushToken ? collect([$notifiable]) : $notifiable->pushTokens()->get();
        foreach ($devices as $device) {
            if ($device->signedIn() && $device->wantsPush($notice->channel())) {
                [$title, $body] = $notice->text($device->locale, push: true);
                $this->fcm->send($device, $title, $body, $notice->data, $notice->channel());
            }
        }
    }
}

<?php

// Push notifications (Firebase Cloud Messaging). With nothing set, sending does nothing. See docs/notifications/setup.md.
return [
    // Path to the service account key, outside the repository.
    'credentials' => env('FCM_CREDENTIALS'),
    // The web app's public config. Web push stays off until all are filled in.
    'web' => [
        'apiKey' => env('FCM_WEB_API_KEY'),
        'projectId' => env('FCM_WEB_PROJECT_ID'),
        'messagingSenderId' => env('FCM_WEB_SENDER_ID'),
        'appId' => env('FCM_WEB_APP_ID'),
        'vapidKey' => env('FCM_WEB_VAPID_KEY'),
    ],
];

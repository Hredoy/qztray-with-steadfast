import axios from 'axios';

/** The web app's Firebase config, shared by the server only when all of it is set. */
export interface PushConfig {
    apiKey: string;
    projectId: string;
    messagingSenderId: string;
    appId: string;
    vapidKey: string;
}

// iPhone has these only once the site is on the home screen, so the button stays hidden until then.
export const pushSupported = () => typeof window !== 'undefined' && 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;

async function browserToken(config: PushConfig): Promise<string> {
    const [{ initializeApp, getApps }, { getMessaging, getToken }] = await Promise.all([import('firebase/app'), import('firebase/messaging')]);
    const { vapidKey, ...options } = config;
    const app = getApps()[0] ?? initializeApp(options);
    await navigator.serviceWorker.register('/sw.js');

    // Subscribing fails until the worker is active, which registering does not wait for.
    return getToken(getMessaging(app), { vapidKey, serviceWorkerRegistration: await navigator.serviceWorker.ready });
}

/** Registers this browser with the shop. Asks for permission only when `ask` is set, which needs a click. */
export async function registerBrowser(config: PushConfig, url: string, body: Record<string, unknown>, ask: boolean) {
    if (!pushSupported()) return null;
    const permission = ask ? await Notification.requestPermission() : Notification.permission;
    if (permission !== 'granted') return null;
    const token = await browserToken(config);
    const { data } = await axios.post<{ channels?: { key: string; label: string; on: boolean }[] }>(url, { ...body, token });

    return { token, channels: data.channels ?? [] };
}

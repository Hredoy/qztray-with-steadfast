export const BASE = (process.env.EXPO_PUBLIC_API_URL || 'https://kawaicart.com').replace(/\/+$/, '');

export class ApiError extends Error {
  status: number;
  errors: Record<string, string[]>;
  constructor(status: number, message = '', errors: Record<string, string[]> = {}) {
    super(message);
    this.status = status;
    this.errors = errors;
  }
}

// Set by the app: who is calling, in which language, and what to do when the server says no.
export const session = {
  token: null as string | null,
  locale: 'en',
  onUnauthorized: () => {},
  onNetwork: (_online: boolean) => {},
};

export async function api<T = any>(path: string, options: { method?: string; body?: object | FormData } = {}): Promise<T> {
  const upload = options.body instanceof FormData;
  const token = session.token;
  const controller = new AbortController();
  const timer = setTimeout(() => controller.abort(), upload ? 90000 : 30000);
  let response: Response;
  try {
    response = await fetch(`${BASE}/api/shop/${path}`, {
      method: options.method ?? (options.body ? 'POST' : 'GET'),
      headers: {
        Accept: 'application/json',
        'Accept-Language': session.locale,
        ...(token ? { Authorization: `Bearer ${token}` } : null),
        ...(options.body && !upload ? { 'Content-Type': 'application/json' } : null),
      },
      body: upload ? (options.body as FormData) : options.body ? JSON.stringify(options.body) : undefined,
      signal: controller.signal,
    });
  } catch {
    session.onNetwork(false);
    throw new ApiError(0);
  } finally {
    clearTimeout(timer);
  }
  session.onNetwork(true);
  const text = response.status === 204 ? '' : await response.text();
  let data: any = null; // 204 has no body
  try {
    data = text ? JSON.parse(text) : null;
  } catch {
    if (response.ok) throw new ApiError(502);
  }
  if (!response.ok) {
    if (response.status === 401 && token) session.onUnauthorized();
    throw new ApiError(response.status, data?.message, data?.errors);
  }
  return data as T;
}

<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\Integration;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class IntegrationController extends Controller
{
    /**
     * Providers manageable from this page. More can be added here later
     * (e.g. pathao_commerce) without changing the page structure.
     */
    private const PROVIDERS = ['steadfast', 'pathao_courier', 'carrybee'];

    public function index(Request $request): Response
    {
        $integrations = Integration::query()
            ->whereIn('key', self::PROVIDERS)
            ->get()
            ->keyBy('key');

        return Inertia::render('business-settings/Integrations', [
            'status' => $request->session()->get('status'),
            'steadfast' => $this->maskedCredentials($integrations->get('steadfast'), [
                'base_url', 'api_key', 'secret_key', 'store_name', 'store_id',
            ]),
            'pathaoCourier' => $this->maskedCredentials($integrations->get('pathao_courier'), [
                'base_url', 'client_id', 'client_secret', 'username', 'password', 'store_id', 'store_name', 'webhook_secret',
            ]),
            'carrybee' => $this->maskedCredentials($integrations->get('carrybee'), [
                'base_url', 'client_id', 'client_secret', 'client_context', 'store_id', 'store_name', 'webhook_secret',
            ]),
        ]);
    }

    public function updateSteadfast(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'base_url' => ['nullable', 'string', 'max:255'],
            'api_key' => ['nullable', 'string', 'max:255'],
            'secret_key' => ['nullable', 'string', 'max:255'],
            'store_name' => ['nullable', 'string', 'max:255'],
            'store_id' => ['nullable', 'string', 'max:255'],
            'is_enabled' => ['boolean'],
        ]);

        $this->save('steadfast', 'Steadfast Courier', $data);

        return back()->with('status', 'steadfast-updated');
    }

    public function updatePathaoCourier(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'base_url' => ['nullable', 'string', 'max:255'],
            'client_id' => ['nullable', 'string', 'max:255'],
            'client_secret' => ['nullable', 'string', 'max:255'],
            'username' => ['nullable', 'string', 'max:255'],
            'password' => ['nullable', 'string', 'max:255'],
            'store_id' => ['nullable', 'string', 'max:255'],
            'store_name' => ['nullable', 'string', 'max:255'],
            'webhook_secret' => ['nullable', 'string', 'max:255'],
            'is_enabled' => ['boolean'],
        ]);

        $this->save('pathao_courier', 'Pathao Courier', $data);

        return back()->with('status', 'pathao-courier-updated');
    }

    public function updateCarrybee(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'base_url' => ['nullable', 'string', 'max:255'],
            'client_id' => ['nullable', 'string', 'max:255'],
            'client_secret' => ['nullable', 'string', 'max:255'],
            'client_context' => ['nullable', 'string', 'max:255'],
            'store_id' => ['nullable', 'string', 'max:255'],
            'store_name' => ['nullable', 'string', 'max:255'],
            'webhook_secret' => ['nullable', 'string', 'max:255'],
            'is_enabled' => ['boolean'],
        ]);

        $this->save('carrybee', 'Carrybee Courier', $data);

        return back()->with('status', 'carrybee-updated');
    }

    /**
     * Persist only the fields the admin actually changed, so leaving a
     * masked secret field untouched does not overwrite the stored value.
     */
    private function save(string $key, string $name, array $data): void
    {
        $enabled = (bool) ($data['is_enabled'] ?? false);
        unset($data['is_enabled']);

        $existing = Integration::credentials($key);

        $credentials = collect($data)
            ->map(fn ($value, $field) => $this->isMaskedValue($value) ? ($existing[$field] ?? null) : $value)
            ->all();

        Integration::upsertCredentials($key, $name, $credentials, $enabled);
    }

    private function isMaskedValue(?string $value): bool
    {
        return $value !== null && str_contains($value, '••••');
    }

    private function maskedCredentials(?Integration $integration, array $fields): array
    {
        $credentials = $integration?->credentials ?? [];
        $secretFields = ['api_key', 'secret_key', 'client_secret', 'client_context', 'password', 'webhook_secret'];

        $result = ['is_enabled' => (bool) $integration?->is_enabled];

        foreach ($fields as $field) {
            $value = $credentials[$field] ?? '';

            if (in_array($field, $secretFields, true) && filled($value)) {
                $result[$field] = '••••'.substr($value, -4);
            } else {
                $result[$field] = $value;
            }
        }

        return $result;
    }
}

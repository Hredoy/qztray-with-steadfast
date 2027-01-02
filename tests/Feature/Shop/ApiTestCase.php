<?php

namespace Tests\Feature\Shop;

use App\Models\CustomerAccount;
use App\Models\CustomerToken;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StockLevel;
use App\Models\Warehouse;
use App\Support\Erp\CheckoutSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

abstract class ApiTestCase extends TestCase
{
    use RefreshDatabase;

    protected ProductVariant $v;

    protected function setUp(): void
    {
        parent::setUp();
        config(['features.storefront' => true, 'features.storefront_checkout' => true]);
        Storage::fake('local');
        Storage::fake('public');
        CheckoutSettings::save(['bkash' => '01700000001', 'delivery_inside' => 60, 'delivery_outside' => 120, 'cod_enabled' => true]);
        $this->v = $this->variant(100, 20);
    }

    protected function variant(int $price, int $onHand, array $product = []): ProductVariant
    {
        $p = Product::create($product + ['name' => 'Drop', 'show_online' => true]);
        $v = $p->variants()->create(['sale_price' => $price, 'stock' => $onHand, 'cost_price' => 37]);
        StockLevel::lockFor($v->id, Warehouse::default()->id);
        StockLevel::where('product_variant_id', $v->id)->update(['on_hand' => $onHand]);

        return $v;
    }

    protected function account(string $phone = '01712345678'): CustomerAccount
    {
        return CustomerAccount::create(['name' => 'Rahim', 'phone' => $phone, 'phone_key' => substr($phone, -10), 'password' => 'secret-pass-1']);
    }

    protected function payload(array $over = []): array
    {
        // Cash on delivery pays the delivery charge first.
        $over += ($over['payment_method'] ?? 'cod') === 'cod' ? ['advance_method' => 'bkash', 'trx_id' => 'COD-ADVANCE'] : [];

        return $over + [
            'client_key' => (string) Str::uuid(), 'name' => 'Rahim', 'phone' => '01712345678', 'address' => 'Road 1', 'thana' => 'Kotwali', 'district' => 'Chattogram',
            'zone' => 'inside', 'payment_method' => 'cod', 'items' => [['variant_id' => $this->v->id, 'qty' => 1]],
        ];
    }

    /** One API call as a fresh phone would make it: guards forget the previous caller. */
    protected function api(string $method, string $path, array $data = [], ?string $token = null, array $headers = [])
    {
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();
        if ($token) {
            $headers['Authorization'] = 'Bearer '.$token;
        }
        $files = array_filter($data, fn ($v) => $v instanceof \Illuminate\Http\UploadedFile);
        $headers += ['Accept' => 'application/json'];

        return $files
            ? $this->call($method, '/api/shop/'.$path, array_diff_key($data, $files), [], $files, $this->transformHeadersToServerVars($headers))
            : $this->json($method, '/api/shop/'.$path, $data, $headers);
    }

    protected function token(?CustomerAccount $account = null): string
    {
        return CustomerToken::issue($account ?? $this->account());
    }
}

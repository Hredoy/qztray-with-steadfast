<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\InboxConversation;
use App\Models\Product;
use App\Models\Promotion;
use App\Models\StockLevel;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Inbox\DeliveryRequestService;
use App\Support\Erp\CheckoutSettings;
use App\Support\Erp\PolicyPages;
use App\Support\Erp\PreorderSettings;
use App\Support\Erp\ShopPages;
use App\Support\Images;
use Illuminate\Database\Seeder;
use RuntimeException;

/** Sample shop for trying the customer app on a throwaway database. Refuses to run anywhere else. */
class ShopDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('apptest') || config('database.default') !== 'sqlite') {
            throw new RuntimeException('ShopDemoSeeder only runs with APP_ENV=apptest on SQLite.');
        }
        if (Product::exists()) {
            return;
        }

        $toys = Category::create(['name' => 'Toys']);
        $beauty = Category::create(['name' => 'Beauty']);
        $this->product('Plush bunny', $toys, '#f7a8c4', ['Pink' => [450, 8], 'White' => [480, 2]], ['description' => "A soft bunny.\nমোলায়েম খরগোশ।"]);
        $this->product('Star night lamp', $toys, '#8fb8e8', ['' => [990, 5]]);
        $this->product('Lip balm set', $beauty, '#c2246b', ['' => [320, 30]]);
        $this->product('Moon bag (pre-order)', $beauty, '#a78bfa', ['' => [1500, 0]], ['online_preorder' => true, 'arrival_note' => 'Arrives in March']);
        $this->product('Sold out keyring', $toys, '#9ca3af', ['' => [150, 0]]);

        Promotion::create(['name' => 'Demo 10%', 'code' => 'DEMO10', 'kind' => 'order', 'value_type' => 'percent', 'value' => 10]);
        CheckoutSettings::save(['bkash' => '01700000001', 'nagad' => '01800000002', 'bank' => 'Demo Bank, A/C 0000', 'delivery_inside' => 60, 'delivery_outside' => 120, 'cod_enabled' => true]);
        PreorderSettings::save('refund', 30, false);
        PolicyPages::save('terms', "Demo terms.\nPayment is checked by staff.");
        $site = ShopPages::get();
        $site['pages'] = [['slug' => 'about', 'title' => 'About us', 'title_bn' => 'আমাদের কথা', 'blocks' => [['type' => 'text', 'title' => 'Hello', 'title_bn' => 'হ্যালো', 'body' => 'A demo page.', 'body_bn' => 'একটি ডেমো পাতা।', 'button' => 'Shop', 'button_bn' => 'দোকান', 'link' => '/']]]];
        $site['product'] = [['type' => 'text', 'title' => 'Delivery in 2 to 5 days', 'title_bn' => '২ থেকে ৫ দিনে ডেলিভারি', 'below' => true]];
        ShopPages::save($site);

        $chat = InboxConversation::create(['channel' => 'whatsapp', 'external_id' => '8801712345678', 'phone' => '8801712345678', 'name' => 'Demo', 'last_inbound_at' => now(), 'last_message_at' => now()]);
        $staff = User::factory()->create(['email' => 'demo-staff@example.test']);
        $this->command?->info('Delivery link: '.app(DeliveryRequestService::class)->issue($chat, $staff));
    }

    /** @param array<string, array{0: int, 1: int}> $variants name => [price, on hand] */
    private function product(string $name, Category $category, string $color, array $variants, array $extra = []): void
    {
        $picture = imagecreatetruecolor(800, 800);
        imagefill($picture, 0, 0, imagecolorallocate($picture, ...sscanf($color, '#%2x%2x%2x')));
        imagefilledellipse($picture, 400, 400, 420, 420, imagecolorallocate($picture, 255, 250, 248));
        ob_start();
        imagewebp($picture);
        $product = Product::create($extra + ['name' => $name, 'category_id' => $category->id, 'show_online' => true, 'image_path' => Images::put(ob_get_clean(), 'products')]);
        foreach ($variants as $variant => [$price, $onHand]) {
            $v = $product->variants()->create(['variant_name' => $variant ?: null, 'sale_price' => $price, 'stock' => $onHand]);
            StockLevel::lockFor($v->id, Warehouse::default()->id);
            StockLevel::where('product_variant_id', $v->id)->update(['on_hand' => $onHand]);
        }
    }
}

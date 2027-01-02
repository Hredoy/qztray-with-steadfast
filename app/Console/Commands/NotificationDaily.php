<?php

namespace App\Console\Commands;

use App\Models\CustomerAccount;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Notifications\Notice;
use App\Services\Push\Notify;
use App\Services\Shop\ShopCatalog;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class NotificationDaily extends Command
{
    protected $signature = 'notifications:daily';

    protected $description = 'Wishlist items back in stock (shoppers) and the low-stock count (staff)';

    public function handle(ShopCatalog $catalog): int
    {
        $low = ProductVariant::where('is_active', true)->where('stock', '>', 0)->whereColumn('stock', '<=', 'reorder_level')->count();
        $low && Notify::staff('low_stock', ['count' => $low], ['url' => '/inventory']);

        // A wish saved while sold out is marked; when the product can be bought again its owner hears once.
        foreach (DB::table('customer_favourites')->distinct()->pluck('product_id') as $id) {
            $product = Product::find($id);
            $available = $product && ProductVariant::sellable()->where('product_id', $id)->pluck('id')
                ->contains(fn ($v) => ($catalog->orderable($v)['available'] ?? 0) > 0);
            $wishes = fn () => DB::table('customer_favourites')->where('product_id', $id);
            if (! $available) {
                $wishes()->update(['was_out' => true]);

                continue;
            }
            $waiting = CustomerAccount::where('active', true)->whereIn('id', $wishes()->where('was_out', true)->pluck('customer_account_id'))->get();
            $wishes()->update(['was_out' => false]);
            rescue(fn () => $waiting->each->notify(new Notice('back_in_stock', ['name' => $product->name], ['url' => "/shop/p/$id"])));
        }

        return self::SUCCESS;
    }
}

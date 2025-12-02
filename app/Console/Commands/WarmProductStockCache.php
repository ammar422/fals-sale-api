<?php

namespace App\Console\Commands;

use App\Models\Product;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class WarmProductStockCache extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'cache:warm-product-stock';
    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Warm cache for product stock';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $products = Product::active()->get();

        foreach ($products as $product) {
            Cache::remember(
                "product:{$product->id}:available_stock",
                now()->addSeconds(3),
                fn() => $product->real_time_available_stock
            );
        }

        $this->info("Warmed cache for {$products->count()} products");
    }
}

<?php

namespace App\Services;

use App\Models\Product;
use App\Models\Hold;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class StockService
{
   
    public function createHold(int $productId, int $quantity, ?string $sessionId = null): ?Hold
    {
        return DB::transaction(function () use ($productId, $quantity, $sessionId) {
            // Lock product for update
            $product = Product::where('id', $productId)
                ->lockForUpdate()
                ->first();

            if (!$product || !$product->is_active) {
                return null;
            }

            // Check real-time available stock
            $realTimeAvailable = $product->real_time_available_stock;
            
            if ($realTimeAvailable < $quantity) {
                return null;
            }

            // Reserve stock
            if (!$product->reserveStock($quantity)) {
                return null;
            }

            // Create hold
            $hold = Hold::create([
                'product_id' => $productId,
                'quantity' => $quantity,
                'session_id' => $sessionId,
                'status' => 'pending',
                'expires_at' => now()->addMinutes(2),
            ]);

            // Invalidate product cache
            Cache::forget("product:{$productId}:available_stock");
            Cache::forget("product:{$productId}:details");

            return $hold;
        }, 3); 
    }

   
    public function getProductWithStock(int $productId): ?array
    {
        return Cache::remember(
            "product:{$productId}:details",
            now()->addSeconds(5), 
            function () use ($productId) {
                $product = Product::find($productId);
                
                if (!$product) {
                    return null;
                }

                return [
                    'id' => $product->id,
                    'name' => $product->name,
                    'sku' => $product->sku,
                    'price' => $product->price,
                    'total_stock' => $product->total_stock,
                    'available_stock' => $product->real_time_available_stock,
                    'is_active' => $product->is_active,
                ];
            }
        );
    }

  
    public function processExpiredHolds(int $batchSize = 100): int
    {
        $expired = 0;
        
        Hold::where('status', 'pending')
            ->where('expires_at', '<=', now())
            ->chunkById($batchSize, function ($holds) use (&$expired) {
                foreach ($holds as $hold) {
                    try {
                        $hold->markAsExpired();
                        $expired++;
                    } catch (\Exception $e) {
                        Log::error('Failed to expire hold', [
                            'hold_id' => $hold->id,
                            'error' => $e->getMessage(),
                        ]);
                    }
                }
            });

        return $expired;
    }
}
<?php

namespace App\Models;

use Illuminate\Support\Facades\DB;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Product extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'name',
        'sku',
        'price',
        'total_stock',
        'available_stock',
        'is_active',
    ];

    protected $casts = [
        'price' => 'decimal:2',
        'total_stock' => 'integer',
        'available_stock' => 'integer',
        'is_active' => 'boolean',
    ];

    public function holds()
    {
        return $this->hasMany(Hold::class);
    }

    public function orders()
    {
        return $this->hasMany(Order::class);
    }

   
    public function getRealTimeAvailableStockAttribute(): int
    {
        $reservedQuantity = $this->holds()
            ->where('status', 'pending')
            ->where('expires_at', '>', now())
            ->sum('quantity');

        return max(0, $this->available_stock - $reservedQuantity);
    }

    
    public function reserveStock(int $quantity): bool
    {
        return DB::transaction(function () use ($quantity) {
            $product = Product::where('id', $this->id)
                ->lockForUpdate()
                ->first();

            if ($product->available_stock < $quantity) {
                return false;
            }

            $product->decrement('available_stock', $quantity);
            return true;
        });
    }

 
    public function releaseStock(int $quantity): void
    {
        DB::transaction(function () use ($quantity) {
            $product = Product::where('id', $this->id)
                ->lockForUpdate()
                ->first();

            $product->increment('available_stock', $quantity);
        });
    }
}

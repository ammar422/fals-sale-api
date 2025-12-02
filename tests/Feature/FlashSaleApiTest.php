<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\Product;

class FlashSaleApiTest extends TestCase
{
    protected $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->product = Product::create([
            'name' => 'Flash Sale Item',
            'sku' => 'FLASH-001',
            'price' => 49.99,
            'total_stock' => 50,
            'available_stock' => 50,
            'is_active' => true,
        ]);
    }

    public function test_get_product_with_stock()
    {
        $response = $this->getJson("/api/products/{$this->product->id}");

        $response->assertOk()
            ->assertJsonStructure([
                'data' => [
                    'id',
                    'name',
                    'sku',
                    'price',
                    'total_stock',
                    'available_stock',
                    'is_active',
                ]
            ]);
    }

    public function test_create_hold_success()
    {
        $response = $this->postJson('/api/holds', [
            'product_id' => $this->product->id,
            'quantity' => 2,
        ]);

        $response->assertStatus(201)
            ->assertJsonStructure([
                'data' => [
                    'hold_id',
                    'expires_at',
                    'quantity',
                    'product_id',
                ]
            ]);
    }

    public function test_create_hold_insufficient_stock()
    {
        $response = $this->postJson('/api/holds', [
            'product_id' => $this->product->id,
            'quantity' => 100, // More than available
        ]);

        $response->assertStatus(409);
    }

    public function test_create_order_from_valid_hold()
    {
        // First create a hold
        $holdResponse = $this->postJson('/api/holds', [
            'product_id' => $this->product->id,
            'quantity' => 1,
        ]);

        $holdId = $holdResponse->json('data.hold_id');

        // Create order from hold
        $orderResponse = $this->postJson('/api/orders', [
            'hold_id' => $holdId,
        ]);

        $orderResponse->assertStatus(201)
            ->assertJsonStructure([
                'data' => [
                    'order_id',
                    'status',
                    'total_amount',
                    'created_at',
                ]
            ]);
    }

    public function test_cannot_create_order_from_expired_hold()
    {
        // Create and manually expire a hold
        $hold = \App\Models\Hold::create([
            'id' => \Illuminate\Support\Str::uuid(),
            'product_id' => $this->product->id,
            'quantity' => 1,
            'status' => 'pending',
            'expires_at' => now()->subMinutes(10), // Expired
        ]);

        $response = $this->postJson('/api/orders', [
            'hold_id' => $hold->id,
        ]);

        $response->assertStatus(409);
    }
}

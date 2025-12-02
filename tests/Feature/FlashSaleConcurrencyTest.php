<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\Product;
use Illuminate\Support\Facades\Cache;

class FlashSaleConcurrencyTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Reset product stock
        Product::truncate();
        Product::create([
            'name' => 'Test Product',
            'sku' => 'TEST-001',
            'price' => 10.00,
            'total_stock' => 10,
            'available_stock' => 10,
            'is_active' => true,
        ]);
    }

    public function test_concurrent_hold_requests_do_not_oversell()
    {
        $productId = 1;
        $concurrentRequests = 15; // More than available stock
        $successfulHolds = 0;
        $failedHolds = 0;

        // Make concurrent requests
        $promises = [];

        for ($i = 0; $i < $concurrentRequests; $i++) {
            $promises[] = async(function () use ($productId) {
                return $this->postJson('/api/holds', [
                    'product_id' => $productId,
                    'quantity' => 1,
                ]);
            });
        }

        // Wait for all requests
        $responses = await($promises);

        foreach ($responses as $response) {
            if ($response->status() === 201) {
                $successfulHolds++;
            } else {
                $failedHolds++;
            }
        }

        // Verify we didn't oversell
        $this->assertEquals(10, $successfulHolds);
        $this->assertEquals(5, $failedHolds);

        // Verify stock is now 0
        $product = Product::find($productId);
        $this->assertEquals(0, $product->available_stock);
    }

    public function test_hold_expiration_releases_stock()
    {
        $productId = 1;

        // Create a hold
        $response = $this->postJson('/api/holds', [
            'product_id' => $productId,
            'quantity' => 5,
        ]);

        $response->assertStatus(201);
        $holdId = $response->json('data.hold_id');

        // Verify stock reduced
        $product = Product::find($productId);
        $this->assertEquals(5, $product->available_stock);

        // Manually expire the hold (simulate time passing)
        \App\Models\Hold::where('id', $holdId)->update([
            'expires_at' => now()->subMinutes(5),
        ]);

        // Run expiration command
        $this->artisan('holds:expire');

        // Verify stock restored
        $product->refresh();
        $this->assertEquals(10, $product->available_stock);

        // Verify hold marked as expired
        $hold = \App\Models\Hold::find($holdId);
        $this->assertEquals('expired', $hold->status);
    }

    public function test_webhook_idempotency()
    {
        $order = \App\Models\Order::factory()->create([
            'status' => 'pending',
            'total_amount' => 100.00,
        ]);

        $idempotencyKey = 'test-key-' . uniqid();
        $webhookData = [
            'order_id' => $order->id,
            'payment_id' => 'pay_' . uniqid(),
            'status' => 'success',
            'amount' => 100.00,
            'currency' => 'USD',
            'timestamp' => now()->toISOString(),
        ];

        // First request
        $response1 = $this->postJson('/api/payments/webhook', $webhookData, [
            'Idempotency-Key' => $idempotencyKey,
        ]);

        $response1->assertOk();

        // Same request again
        $response2 = $this->postJson('/api/payments/webhook', $webhookData, [
            'Idempotency-Key' => $idempotencyKey,
        ]);

        // Should return same response (idempotent)
        $response2->assertOk();
        $this->assertEquals(
            $response1->json(),
            $response2->json()
        );

        // Verify order only processed once
        $order->refresh();
        $this->assertEquals('paid', $order->status);

        // Check idempotency key record
        $this->assertDatabaseHas('idempotency_keys', [
            'key' => $idempotencyKey,
            'resource_id' => $order->id,
        ]);
    }

    public function test_webhook_arrives_before_order_creation()
    {
        $orderId = \Illuminate\Support\Str::uuid();
        $paymentId = 'pay_' . uniqid();

        $webhookData = [
            'order_id' => $orderId,
            'payment_id' => $paymentId,
            'status' => 'success',
            'amount' => 100.00,
            'currency' => 'USD',
            'timestamp' => now()->toISOString(),
        ];

        // Send webhook before order exists
        $response = $this->postJson('/api/payments/webhook', $webhookData, [
            'Idempotency-Key' => $paymentId,
        ]);

        $response->assertStatus(202); // Accepted

        // Now create the order
        $order = \App\Models\Order::create([
            'id' => $orderId,
            'product_id' => 1,
            'quantity' => 1,
            'total_amount' => 100.00,
            'status' => 'pending',
        ]);

        // The webhook should be processed via the retry mechanism
        // In real scenario, a job would pick it up

        $this->assertTrue(Cache::has("pending_webhook:{$paymentId}"));
    }
}

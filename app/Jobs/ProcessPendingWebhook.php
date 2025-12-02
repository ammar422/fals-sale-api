<?php

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class ProcessPendingWebhook implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(
        protected string $orderId,
        protected array $webhookData
    ) {}

    public function handle()
    {
        // Wait for order to be created
        $maxAttempts = 10;
        $attempt = 0;

        while ($attempt < $maxAttempts) {
            try {
                // Try to find the order
                $order = \App\Models\Order::find($this->orderId);

                if ($order) {
                    // Re-process the webhook
                    Http::post(config('app.url') . '/api/payments/webhook', $this->webhookData)
                        ->withHeaders([
                            'Idempotency-Key' => $this->webhookData['payment_id'],
                        ]);
                    break;
                }

                $attempt++;
                sleep(1); // Wait 1 second between attempts
            } catch (\Exception $e) {
                Log::error('Failed to process pending webhook', [
                    'order_id' => $this->orderId,
                    'error' => $e->getMessage(),
                ]);
                break;
            }
        }

        if ($attempt >= $maxAttempts) {
            Log::error('Failed to process webhook after max attempts', [
                'order_id' => $this->orderId,
            ]);
        }
    }
}

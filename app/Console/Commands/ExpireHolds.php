<?php

namespace App\Console\Commands;

use App\Models\IdempotencyKey;
use App\Services\StockService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class ExpireHolds extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'holds:expire';
    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Expire old holds and release stock';

    protected StockService $stockService;

    public function __construct(StockService $stockService)
    {
        parent::__construct();
        $this->stockService = $stockService;
    }

    public function handle()
    {
        Log::info('Starting hold expiration process');

        $expiredCount = $this->stockService->processExpiredHolds();

        Log::info('Hold expiration completed', [
            'expired_count' => $expiredCount
        ]);

        $this->info("Expired {$expiredCount} holds");

        // Also clean up old idempotency keys
        IdempotencyKey::where('expires_at', '<', now()->subDays(7))->delete();
    }
}

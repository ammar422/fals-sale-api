<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class IdempotencyKey extends Model
{
    use HasFactory;

    protected $fillable = [
        'key',
        'request_hash',
        'resource_type',
        'resource_id',
        'response',
        'processed_at',
        'expires_at',
    ];

    protected $casts = [
        'response' => 'array',
        'processed_at' => 'datetime',
        'expires_at' => 'datetime',
    ];

    public function isProcessed(): bool
    {
        return !is_null($this->processed_at);
    }

    public function markAsProcessed(string $resourceId, array $response): void
    {
        $this->update([
            'resource_id' => $resourceId,
            'response' => $response,
            'processed_at' => now(),
        ]);
    }
}
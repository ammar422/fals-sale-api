<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use App\Models\IdempotencyKey;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class IdempotencyMiddleware
{
    public function handle(Request $request, Closure $next)
    {
        // Only apply to POST, PUT, PATCH requests
        if (!in_array($request->method(), ['POST', 'PUT', 'PATCH'])) {
            return $next($request);
        }

        $idempotencyKey = $request->header('Idempotency-Key');
        
        if (!$idempotencyKey) {
            return $next($request);
        }

        // Generate request hash
        $requestHash = md5($request->getContent() . $request->path());

        // Try to acquire lock for this key
        $lock = Cache::lock("idempotency:{$idempotencyKey}", 10);
        
        if (!$lock->get()) {
            return response()->json([
                'error' => 'Processing previous request with same idempotency key'
            ], Response::HTTP_CONFLICT);
        }

        try {
            // Check if we've already processed this request
            $existing = IdempotencyKey::where('key', $idempotencyKey)->first();
            
            if ($existing) {
                if ($existing->isProcessed()) {
                    // Return cached response
                    $lock->release();
                    return response()->json($existing->response);
                }
                
                // Same key but different request? Error
                if ($existing->request_hash !== $requestHash) {
                    Log::warning('Idempotency key conflict', [
                        'key' => $idempotencyKey,
                        'existing_hash' => $existing->request_hash,
                        'new_hash' => $requestHash,
                    ]);
                    
                    $lock->release();
                    return response()->json([
                        'error' => 'Idempotency key already used for different request'
                    ], Response::HTTP_CONFLICT);
                }
                
                // Same request still processing
                $lock->release();
                return response()->json([
                    'error' => 'Request is still being processed'
                ], Response::HTTP_ACCEPTED);
            }

            // Create new idempotency key record
            $idempotencyRecord = IdempotencyKey::create([
                'key' => $idempotencyKey,
                'request_hash' => $requestHash,
                'expires_at' => now()->addHours(24),
            ]);

            // Store in request for controller to use
            $request->attributes->set('idempotency_key', $idempotencyRecord);

            // Process the request
            $response = $next($request);

            // Store response if successful
            if ($response->isSuccessful()) {
                $idempotencyRecord->markAsProcessed(
                    $request->attributes->get('resource_id', null),
                    json_decode($response->getContent(), true)
                );
            }

            return $response;
        } finally {
            $lock->release();
        }
    }
}
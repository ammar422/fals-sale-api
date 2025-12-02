<?php

namespace App\Http\Controllers;

use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Validator;

class PaymentWebhookController extends Controller
{
    public function handle(Request $request)
    {
        // Validate webhook payload
        $validator = Validator::make($request->all(), [
            'order_id' => 'required|uuid',
            'payment_id' => 'required|string',
            'status' => 'required|in:success,failed',
            'amount' => 'required|numeric|min:0',
            'currency' => 'required|string|size:3',
            'timestamp' => 'required|date',
        ]);

        if ($validator->fails()) {
            Log::warning('Invalid webhook payload', $validator->errors()->toArray());
            return response()->json([
                'error' => 'Invalid payload'
            ], Response::HTTP_BAD_REQUEST);
        }

        return DB::transaction(function () use ($request) {
            // Get or create order
            $order = Order::where('id', $request->order_id)->first();
            
            // If order doesn't exist yet (webhook arrived before order creation)
            if (!$order) {
                Log::info('Webhook arrived before order creation', [
                    'order_id' => $request->order_id,
                    'payment_id' => $request->payment_id,
                ]);
                
                // Store webhook for later processing
                Cache::put(
                    "pending_webhook:{$request->payment_id}",
                    $request->all(),
                    now()->addMinutes(5)
                );
                
                return response()->json([
                    'message' => 'Webhook received, order not found yet. Will retry.'
                ], Response::HTTP_ACCEPTED);
            }

            // Check if already processed
            if ($order->status === 'paid' && $request->status === 'success') {
                Log::info('Payment already processed', [
                    'order_id' => $order->id,
                    'payment_id' => $request->payment_id,
                ]);
                
                return response()->json([
                    'message' => 'Payment already processed'
                ]);
            }

            // Process payment
            if ($request->status === 'success') {
                // Verify amount matches
                if ($order->total_amount != $request->amount) {
                    Log::error('Payment amount mismatch', [
                        'order_amount' => $order->total_amount,
                        'payment_amount' => $request->amount,
                        'order_id' => $order->id,
                    ]);
                    
                    $order->markAsFailed();
                    
                    return response()->json([
                        'error' => 'Payment amount mismatch'
                    ], Response::HTTP_BAD_REQUEST);
                }

                $order->markAsPaid([
                    'payment_id' => $request->payment_id,
                    'currency' => $request->currency,
                    'timestamp' => $request->timestamp,
                ]);

                Log::info('Payment successful', [
                    'order_id' => $order->id,
                    'payment_id' => $request->payment_id,
                ]);
            } else {
                $order->markAsFailed();
                
                Log::info('Payment failed', [
                    'order_id' => $order->id,
                    'payment_id' => $request->payment_id,
                ]);
            }

            // Store resource ID in idempotency key if exists
            if ($idempotencyKey = $request->attributes->get('idempotency_key')) {
                $request->attributes->set('resource_id', $order->id);
            }

            return response()->json([
                'message' => 'Payment processed successfully',
                'order_status' => $order->status,
            ]);
        }, 3);
    }
}
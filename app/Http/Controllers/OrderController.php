<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Hold;
use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Log;

class OrderController extends Controller
{
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'hold_id' => 'required|uuid|exists:holds,id',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'errors' => $validator->errors()
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return DB::transaction(function () use ($request) {
            // Lock the hold for update
            $hold = Hold::where('id', $request->hold_id)
                ->lockForUpdate()
                ->first();

            // Validate hold
            if (!$hold->isValid()) {
                return response()->json([
                    'error' => 'Hold is invalid or expired'
                ], Response::HTTP_CONFLICT);
            }

            // Check if hold already converted
            if ($hold->order()->exists()) {
                return response()->json([
                    'error' => 'Hold already converted to order'
                ], Response::HTTP_CONFLICT);
            }

            // Create order
            $order = Order::create([
                'hold_id' => $hold->id,
                'product_id' => $hold->product_id,
                'quantity' => $hold->quantity,
                'total_amount' => $hold->product->price * $hold->quantity,
                'status' => 'pending',
            ]);

            // Mark hold as converted
            $hold->markAsConverted();

            Log::info('Order created', [
                'order_id' => $order->id,
                'hold_id' => $hold->id,
                'product_id' => $hold->product_id,
            ]);

            return response()->json([
                'data' => [
                    'order_id' => $order->id,
                    'status' => $order->status,
                    'total_amount' => $order->total_amount,
                    'created_at' => $order->created_at->toISOString(),
                ]
            ], Response::HTTP_CREATED);
        }, 3);
    }

    public function show(string $id)
    {
        $order = Order::with(['product', 'hold'])
            ->findOrFail($id);

        return response()->json([
            'data' => [
                'id' => $order->id,
                'status' => $order->status,
                'quantity' => $order->quantity,
                'total_amount' => $order->total_amount,
                'paid_at' => $order->paid_at?->toISOString(),
                'product' => [
                    'id' => $order->product->id,
                    'name' => $order->product->name,
                ],
                'hold' => $order->hold ? [
                    'id' => $order->hold->id,
                    'expires_at' => $order->hold->expires_at->toISOString(),
                ] : null,
            ]
        ]);
    }
}
<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Services\StockService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Log;

class HoldController extends Controller
{
    protected StockService $stockService;

    public function __construct(StockService $stockService)
    {
        $this->stockService = $stockService;
    }

    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'product_id' => 'required|integer|exists:products,id',
            'quantity' => 'required|integer|min:1|max:10',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'errors' => $validator->errors()
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $sessionId = $request->header('X-Session-ID', session()->getId());

        Log::info('Hold creation attempt', [
            'product_id' => $request->product_id,
            'quantity' => $request->quantity,
            'session_id' => $sessionId,
        ]);

        $hold = $this->stockService->createHold(
            $request->product_id,
            $request->quantity,
            $sessionId
        );

        if (!$hold) {
            return response()->json([
                'error' => 'Insufficient stock or product unavailable'
            ], Response::HTTP_CONFLICT);
        }

        return response()->json([
            'data' => [
                'hold_id' => $hold->id,
                'expires_at' => $hold->expires_at->toISOString(),
                'quantity' => $hold->quantity,
                'product_id' => $hold->product_id,
            ]
        ], Response::HTTP_CREATED);
    }
}

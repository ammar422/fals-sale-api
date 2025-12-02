<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Services\StockService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;

class ProductController extends Controller
{
    protected StockService $stockService;

    public function __construct(StockService $stockService)
    {
        $this->stockService = $stockService;
    }

    public function show(int $id)
    {
        $productData = $this->stockService->getProductWithStock($id);

        if (!$productData) {
            return response()->json([
                'error' => 'Product not found'
            ], Response::HTTP_NOT_FOUND);
        }

        return response()->json([
            'data' => $productData
        ]);
    }

    public function index()
    {
        $products = Cache::remember('products:active', now()->addMinutes(5), function () {
            return Product::active()
                ->select(['id', 'name', 'sku', 'price', 'is_active'])
                ->get()
                ->toArray();
        });

        return response()->json(['data' => $products]);
    }
}
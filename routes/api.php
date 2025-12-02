<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\ProductController;

// Route::get('/user', function (Request $request) {
//     return $request->user();
// })->middleware('auth:sanctum');


Route::apiResource('product', ProductController::class)->only('index', 'show');
Route::apiResource('hold', ProductController::class)->only('store');
Route::apiResource('order', ProductController::class)->only('show', 'store');

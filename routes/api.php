<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ProductPhotoController;
use App\Http\Controllers\ProductReviewController;
use App\Http\Controllers\CartController;
use App\Http\Controllers\CartProductController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\OrderProductController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\VoucherController;

// PUBLIC

Route::post('/register', [AuthController::class, 'register']);
Route::post('/login', [AuthController::class, 'login']);

Route::get('/products', [ProductController::class, 'index']);
Route::get('/products/{product}', [ProductController::class, 'show']);
Route::get('/admin/products/{product}/variants', [ProductController::class, 'show']); // variants come through the normal show() response

Route::get('/categories', [CategoryController::class, 'index']);
Route::get('/categories/{category}', [CategoryController::class, 'show']);

Route::get('/product-photos', [ProductPhotoController::class, 'index']);
Route::get('/product-photos/{product_photo}', [ProductPhotoController::class, 'show']);

Route::get('/vouchers', [VoucherController::class, 'index']);
Route::get('/products/{product}/reviews', [ProductController::class, 'reviews']);


// PRIVATE (any logged-in user)
Route::middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::put('/profile/password', [AuthController::class, 'changePassword']);
    Route::apiResource('carts', CartController::class);
    Route::apiResource('cart-products', CartProductController::class);

    Route::get('/my-orders', [OrderController::class, 'myOrders']);
    Route::apiResource('orders', OrderController::class);
    Route::apiResource('order-products', OrderProductController::class);
    Route::apiResource('payments', PaymentController::class);

    Route::post('/vouchers/check', [VoucherController::class, 'check'])->middleware('throttle:20,1');
    Route::get('/my-reviews', [ProductReviewController::class, 'mine']);
    Route::post('/product-reviews', [ProductReviewController::class, 'store']);
    Route::put('/product-reviews/{product_review}', [ProductReviewController::class, 'update']);
    Route::delete('/product-reviews/{product_review}', [ProductReviewController::class, 'destroy']);

    // PRIVATE + ADMIN ONLY (nested, so auth runs first)
    Route::middleware('admin')->group(function () {

        Route::get('/reviews', [ProductReviewController::class, 'index']);
        Route::post('/reviews/{productReview}/respond', [ProductReviewController::class, 'respond']);
        Route::delete('/reviews/{productReview}', [ProductReviewController::class, 'destroy']);
        Route::get('/admin/trending-products', [ProductController::class, 'trendingProducts']);
        Route::apiResource('users', UserController::class);
        Route::apiResource('products', ProductController::class)
            ->except(['index', 'show']);

        Route::apiResource('categories', CategoryController::class)
            ->except(['index', 'show']);

        Route::apiResource('product-photos', ProductPhotoController::class)
            ->except(['index', 'show']);
            
        Route::apiResource('product-reviews', ProductReviewController::class)
            ->except(['store', 'update', 'destroy']); 
        Route::get('/admin/vouchers', [VoucherController::class, 'adminIndex']);
        Route::post('/vouchers', [VoucherController::class, 'store']);
        Route::put('/vouchers/{voucher}', [VoucherController::class, 'update']);
        Route::delete('/vouchers/{voucher}', [VoucherController::class, 'destroy']);      
            });
});
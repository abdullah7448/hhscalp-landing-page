<?php

use App\Http\Controllers\Admin;
use App\Http\Controllers\BehaviorController;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\LandingController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\PageController;
use App\Http\Controllers\TrackingController;
use App\Http\Middleware\CaptureAttribution;
use Illuminate\Support\Facades\Route;

// ---- Storefront ----
Route::get('/', [LandingController::class, 'home'])->middleware(CaptureAttribution::class)->name('home');
Route::post('/checkout', [CheckoutController::class, 'store'])->middleware('throttle:checkout')->name('checkout.store');
Route::post('/checkout/incomplete', [CheckoutController::class, 'incomplete'])->middleware('throttle:abandoned')->name('checkout.incomplete');
Route::post('/t/event', [TrackingController::class, 'store'])->middleware('throttle:tracking')->name('track.event');
Route::post('/t/b', [BehaviorController::class, 'store'])->middleware('throttle:behavior')->name('track.behavior');
Route::get('/order/{order}', [OrderController::class, 'success'])->name('order.success');
Route::get('/page/{page}', [PageController::class, 'show'])->name('page');

// ---- Admin: order lists (read-only) + Meta / Clarity / Bizmation settings ----
Route::prefix('admin')->name('admin.')->group(function () {
    Route::get('login', [Admin\AuthController::class, 'showLogin'])->name('login');
    Route::post('login', [Admin\AuthController::class, 'login'])->middleware('throttle:admin-login')->name('login.submit');
    Route::post('logout', [Admin\AuthController::class, 'logout'])->name('logout');

    Route::middleware(['auth', 'can:admin'])->group(function () {
        Route::redirect('/', '/admin/orders')->name('dashboard');
        Route::get('visitors/export', [Admin\VisitorController::class, 'export'])->name('visitors.export');
        Route::get('visitors', [Admin\VisitorController::class, 'index'])->name('visitors.index');
        Route::get('visitors/{visitor}', [Admin\VisitorController::class, 'show'])->name('visitors.show');
        Route::get('marketing/export', [Admin\MarketingController::class, 'export'])->name('marketing.export');
        Route::get('marketing', [Admin\MarketingController::class, 'index'])->name('marketing.index');
        Route::get('orders/export', [Admin\OrderController::class, 'export'])->name('orders.export');
        Route::get('orders', [Admin\OrderController::class, 'index'])->name('orders.index');
        Route::get('orders/{order:id}', [Admin\OrderController::class, 'show'])->name('orders.show');
        Route::get('failed-orders', [Admin\FailedOrderController::class, 'index'])->name('failed.index');
        Route::resource('products', Admin\ProductController::class)->except('show');
        Route::resource('categories', Admin\CategoryController::class)->except('show');
        Route::get('settings', [Admin\SettingsController::class, 'edit'])->name('settings.edit');
        Route::put('settings', [Admin\SettingsController::class, 'update'])->name('settings.update');
        Route::get('failed-orders/{failedOrder}', [Admin\FailedOrderController::class, 'show'])->name('failed.show');
    });
});

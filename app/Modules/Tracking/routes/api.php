<?php

use App\Http\Controllers\Api\Customer\CancellationController;
use App\Http\Controllers\Api\Customer\CustomerWalletController;
use App\Http\Controllers\Api\Customer\OrdersController;
use App\Http\Controllers\Api\Customer\TrackingController;
use App\Http\Controllers\Api\Driver\DriverJobController;
use App\Http\Controllers\Api\Driver\DriverWorkController;
use App\Http\Controllers\Api\Messaging\ChatController;
use App\Http\Controllers\Api\Messaging\DispatchChatController;
use Illuminate\Support\Facades\Route;

// Public, token-guarded tracking page data.
Route::get('/v1/track/{token}', [TrackingController::class, 'show'])->middleware('throttle:60,1');
Route::post('/v1/track/{token}/reply', [TrackingController::class, 'reply'])->middleware('throttle:10,1');
// The voice provider's callback for calls through the shared number.
Route::post('/v1/voice/{secret}', [ChatController::class, 'voice'])->middleware('throttle:120,1');

Route::middleware(['auth:sanctum'])->prefix('v1')->group(function () {
    Route::prefix('driver')->middleware('throttle:120,1')->group(function () {
        Route::get('/me', [DriverWorkController::class, 'me']);
        Route::get('/handle', [DriverWorkController::class, 'handle']);
        Route::put('/handle', [DriverWorkController::class, 'setHandle'])->middleware('throttle:10,1');
        Route::post('/availability', [DriverWorkController::class, 'availability']);
        Route::get('/offers', [DriverWorkController::class, 'offers']);
        Route::post('/offers/{offer}/accept', [DriverWorkController::class, 'accept'])->whereNumber('offer');
        Route::post('/offers/{offer}/decline', [DriverWorkController::class, 'decline'])->whereNumber('offer');
        Route::get('/jobs', [DriverWorkController::class, 'jobs']);
        Route::get('/jobs/{shipment}', [DriverWorkController::class, 'job']);
        Route::post('/jobs/{shipment}/start', [DriverWorkController::class, 'start']);
        Route::post('/jobs/{shipment}/release', [DriverWorkController::class, 'release']);
        Route::post('/jobs/{shipment}/issue', [DriverWorkController::class, 'issue']);
        Route::post('/jobs/{shipment}/fail', [DriverWorkController::class, 'fail']);
        Route::get('/earnings', [DriverWorkController::class, 'earnings']);
        Route::get('/statements/{week}', [DriverWorkController::class, 'statement']);
        Route::get('/rewards', [DriverWorkController::class, 'rewards']);
        Route::get('/fuel', [DriverWorkController::class, 'fuel']);
        Route::post('/fuel', [DriverWorkController::class, 'logFuel'])->middleware('throttle:20,1');
        Route::get('/packages/lookup', [DriverWorkController::class, 'package'])->middleware('throttle:60,1');
        Route::post('/location', [DriverJobController::class, 'location']);
        Route::post('/stops/{stop}/complete', [DriverJobController::class, 'completeStop']);
        Route::post('/stops/{stop}/exceptions', [DriverJobController::class, 'requestException']);
        Route::post('/sync', [DriverJobController::class, 'sync']);
        Route::get('/jobs/{shipment}/chat', [ChatController::class, 'show']);
        Route::post('/jobs/{shipment}/chat', [ChatController::class, 'send'])->middleware('throttle:30,1');
        Route::post('/jobs/{shipment}/call', [ChatController::class, 'call'])->middleware('throttle:6,1');
        Route::get('/jobs/{shipment}/dispatch-chat', [DispatchChatController::class, 'show']);
        Route::post('/jobs/{shipment}/dispatch-chat', [DispatchChatController::class, 'send'])->middleware('throttle:30,1');
    });
    Route::get('/banks', [CustomerWalletController::class, 'banks']);
    Route::prefix('customer')->group(function () {
        Route::get('/orders', [OrdersController::class, 'index']);
        Route::get('/orders/{shipment}', [OrdersController::class, 'show']);
        Route::post('/shipments/{shipment}/release', [OrdersController::class, 'release'])->middleware('throttle:10,1');
        Route::get('/shipments/{shipment}/delivery-code', [TrackingController::class, 'deliveryCode']);
        Route::post('/shipments/{shipment}/delivery-code', [TrackingController::class, 'newDeliveryCode'])->middleware('throttle:6,60');
        Route::get('/shipments/{shipment}/chat', [ChatController::class, 'show']);
        Route::post('/shipments/{shipment}/chat', [ChatController::class, 'send'])->middleware('throttle:30,1');
        Route::post('/shipments/{shipment}/call', [ChatController::class, 'call'])->middleware('throttle:6,1');
        Route::get('/shipments/{shipment}/cancel-preview', [CancellationController::class, 'preview']);
        Route::post('/shipments/{shipment}/cancel', [CancellationController::class, 'cancel']);

        Route::get('/wallet', [CustomerWalletController::class, 'show']);
        Route::post('/wallet/top-up', [CustomerWalletController::class, 'topUp']);
        Route::get('/bank-accounts', [CustomerWalletController::class, 'bankAccounts']);
        Route::post('/bank-accounts', [CustomerWalletController::class, 'addBankAccount']);
        Route::post('/wallet/withdraw', [CustomerWalletController::class, 'withdraw']);
        Route::post('/agreements/{agreement}/pay', [CustomerWalletController::class, 'payAgreement']);
        Route::get('/payment-methods', [CustomerWalletController::class, 'gateways']);
        Route::post('/payments/{reference}/check', [CustomerWalletController::class, 'checkPayment'])->middleware('throttle:30,1');
    });
});

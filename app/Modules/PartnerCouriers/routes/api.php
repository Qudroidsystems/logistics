<?php

use App\Modules\PartnerCouriers\PartnerCouriersController as C;
use Illuminate\Support\Facades\Route;

/*
| Loaded after app/Modules/Partner/routes/api.php (alphabetical), so POST /deliveries here takes over the older one.
| /me, /quotes and /cancel stay with the Partner module.
*/
Route::prefix('v1/partner')->group(function () {
    Route::post('/quotes/options', [C::class, 'options'])->middleware(['api.client:quotes', 'throttle:120,1']);
    Route::post('/deliveries', [C::class, 'store'])->middleware('api.client:deliveries');
    Route::get('/deliveries/{externalOrderId}', [C::class, 'show'])->middleware('api.client:deliveries');
    Route::get('/deliveries/{externalOrderId}/tracking', [C::class, 'tracking'])->middleware(['api.client:deliveries', 'throttle:240,1']);
    Route::post('/deliveries/{externalOrderId}/reply', [C::class, 'reply'])->middleware(['api.client:deliveries', 'throttle:30,1']);
});

Route::middleware(['auth:sanctum', 'throttle:60,1'])->prefix('v1')->group(function () {
    Route::get('/provider/cod', [C::class, 'providerCod']);
    Route::get('/admin/cod', [C::class, 'adminCod'])->middleware('permission:Approve withdrawal');
    Route::post('/admin/cod/{collection}/confirm-deposit', [C::class, 'confirmDeposit'])->middleware('permission:Approve withdrawal')->whereNumber('collection');
});

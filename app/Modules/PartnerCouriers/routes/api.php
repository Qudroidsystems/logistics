<?php

use App\Modules\PartnerCouriers\PartnerCouriersController as C;
use Illuminate\Support\Facades\Route;

/*
| The partner delivery API (/v1/partner/...) lives in the Partner module (MerchantDeliveryService), which also
| handles own delivery teams, stock and cash on delivery. This module only adds the cash pages below.
*/
Route::middleware(['auth:sanctum', 'throttle:60,1'])->prefix('v1')->group(function () {
    Route::get('/provider/cod', [C::class, 'providerCod']);
    Route::get('/admin/cod', [C::class, 'adminCod'])->middleware('permission:Approve withdrawal');
    Route::post('/admin/cod/{collection}/confirm-deposit', [C::class, 'confirmDeposit'])->middleware('permission:Approve withdrawal')->whereNumber('collection');
});

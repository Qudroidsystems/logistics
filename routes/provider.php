<?php

use App\Http\Controllers\Provider\AccountingController as Acc;
use App\Http\Controllers\Provider\AlertsController as A;
use App\Http\Controllers\Provider\BackofficeController as Bo;
use App\Http\Controllers\Provider\BusinessAccountsController as Ba;
use App\Http\Controllers\Provider\PickupPointsController as Pp;
use App\Http\Controllers\Provider\PricingController as P;
use App\Http\Controllers\Provider\PromoCodesController as Pc;
use App\Http\Controllers\Provider\CashController as Cash;
use App\Http\Controllers\Provider\FleetController as Fl;
use App\Http\Controllers\Provider\DispatchChatController as Dc;
use App\Http\Controllers\Provider\VehiclesController as Vh;
use App\Http\Controllers\Provider\MarketingController as Mk;
use App\Http\Controllers\Provider\RequestsController as R;
use App\Http\Controllers\Provider\SetupController as S;
use App\Http\Controllers\Provider\VerificationController as V;
use App\Http\Controllers\Provider\WorkspaceController as W;
use Illuminate\Support\Facades\Route;

/** The provider's own workspace (companies, riders and shoppers). Roles are checked inside the controller. */
Route::middleware('auth')->prefix('provider')->name('provider.')->group(function () {
    Route::get('/', [W::class, 'dashboard'])->name('dashboard');

    Route::get('/dispatch', [W::class, 'board'])->name('dispatch');
    Route::post('/dispatch/assign-group', [W::class, 'assignGroup'])->middleware('throttle:30,1')->name('dispatch.group');
    Route::get('/fleet', [Fl::class, 'index'])->name('fleet');
    Route::get('/vehicles', [Vh::class, 'index'])->name('vehicles');
    Route::get('/cross-border', [\App\Http\Controllers\Provider\CrossBorderController::class, 'index'])->name('crossborder');
    Route::post('/cross-border/lanes', [\App\Http\Controllers\Provider\CrossBorderController::class, 'saveLane'])->name('crossborder.lane.store');
    Route::post('/cross-border/lanes/{lane}', [\App\Http\Controllers\Provider\CrossBorderController::class, 'saveLane'])->whereNumber('lane')->name('crossborder.lane.update');
    Route::post('/cross-border/{shipment}/stage', [\App\Http\Controllers\Provider\CrossBorderController::class, 'advance'])->whereNumber('shipment')->name('crossborder.advance');
    Route::get('/cross-border/{shipment}/invoice', [\App\Http\Controllers\Provider\CrossBorderController::class, 'invoice'])->whereNumber('shipment')->name('crossborder.invoice');
    Route::get('/background-checks', [\App\Http\Controllers\Provider\BackgroundChecksController::class, 'index'])->name('bg');
    Route::post('/background-checks/drivers/{driver}', [\App\Http\Controllers\Provider\BackgroundChecksController::class, 'open'])->whereNumber('driver')->name('bg.open');
    Route::post('/background-checks/{check}', [\App\Http\Controllers\Provider\BackgroundChecksController::class, 'record'])->whereNumber('check')->name('bg.record');
    Route::get('/background-checks/{check}/report', [\App\Http\Controllers\Provider\BackgroundChecksController::class, 'report'])->whereNumber('check')->name('bg.report');
    Route::get('/warehouse', [\App\Http\Controllers\Provider\WarehouseController::class, 'index'])->name('warehouse');
    Route::get('/warehouse/export', [\App\Http\Controllers\Provider\WarehouseController::class, 'export'])->name('warehouse.export');
    Route::post('/warehouse/warehouses', [\App\Http\Controllers\Provider\WarehouseController::class, 'saveWarehouse'])->name('warehouse.store');
    Route::post('/warehouse/warehouses/{warehouse}', [\App\Http\Controllers\Provider\WarehouseController::class, 'saveWarehouse'])->whereNumber('warehouse')->name('warehouse.update');
    Route::post('/warehouse/receive', [\App\Http\Controllers\Provider\WarehouseController::class, 'receive'])->name('warehouse.receive');
    Route::post('/warehouse/count', [\App\Http\Controllers\Provider\WarehouseController::class, 'count'])->name('warehouse.count');
    Route::post('/warehouse/transfer', [\App\Http\Controllers\Provider\WarehouseController::class, 'transfer'])->name('warehouse.transfer');
    Route::get('/rewards', [\App\Http\Controllers\Provider\RewardsController::class, 'index'])->name('rewards');
    Route::post('/rewards', [\App\Http\Controllers\Provider\RewardsController::class, 'store'])->name('rewards.store');
    Route::post('/rewards/{campaign}/end', [\App\Http\Controllers\Provider\RewardsController::class, 'end'])->whereNumber('campaign')->name('rewards.end');
    Route::put('/vehicles/{vehicle}/care', [Vh::class, 'care'])->where('vehicle', '[A-Za-z0-9]{26}')->name('vehicles.care');
    Route::post('/vehicles/{vehicle}/service', [Vh::class, 'service'])->where('vehicle', '[A-Za-z0-9]{26}')->middleware('throttle:30,1')->name('vehicles.service');
    Route::post('/vehicles/{vehicle}/fuel', [Vh::class, 'fuel'])->where('vehicle', '[A-Za-z0-9]{26}')->middleware('throttle:60,1')->name('vehicles.fuel');
    Route::get('/fleet/live', [Fl::class, 'live'])->middleware('throttle:120,1')->name('fleet.live');
    Route::get('/fleet/drivers/{driver}/trail', [Fl::class, 'trail'])->where('driver', '[A-Za-z0-9]{26}')->middleware('throttle:60,1')->name('fleet.trail');
    Route::get('/jobs', [W::class, 'jobs'])->name('jobs');
    Route::get('/jobs/{shipment}', [W::class, 'job'])->name('job');
    Route::post('/jobs/{shipment}/assign', [W::class, 'assignJob'])->name('job.assign');
    Route::post('/jobs/{shipment}/cancel', [W::class, 'cancelJob'])->name('job.cancel');
    Route::get('/jobs/{shipment}/dispatch-chat', [Dc::class, 'show'])->middleware('throttle:120,1')->name('job.chat');
    Route::post('/jobs/{shipment}/dispatch-chat', [Dc::class, 'send'])->middleware('throttle:30,1')->name('job.chat.send');
    Route::get('/jobs/{shipment}/edit', [Bo::class, 'editJob'])->name('job.edit');
    Route::put('/jobs/{shipment}', [Bo::class, 'updateJob'])->name('job.update');
    Route::get('/bookings/new', [Bo::class, 'newBooking'])->name('booking.new');
    Route::get('/bookings/bulk', [Bo::class, 'bulk'])->name('bulk');
    Route::get('/bookings/bulk/template.csv', [Bo::class, 'bulkTemplate'])->name('bulk.template');
    Route::post('/bookings/bulk', [Bo::class, 'bulkCheck'])->middleware('throttle:10,1')->name('bulk.check');
    Route::get('/bookings/bulk/{batch}', [Bo::class, 'bulkShow'])->name('bulk.show');
    Route::post('/bookings/bulk/{batch}/book', [Bo::class, 'bulkBook'])->middleware('throttle:10,1')->name('bulk.book');
    Route::post('/bookings/bulk/{batch}/discard', [Bo::class, 'bulkDiscard'])->name('bulk.discard');
    Route::post('/bookings/price', [Bo::class, 'price'])->middleware('throttle:30,1')->name('booking.price');
    Route::post('/bookings', [Bo::class, 'storeBooking'])->middleware('throttle:20,1')->name('booking.store');
    Route::get('/reports/{report}/export.{format}', [Bo::class, 'export'])->whereIn('format', ['xlsx', 'pdf'])->name('reports.export');
    Route::get('/reports/{report?}', [Bo::class, 'reports'])->name('reports');
    Route::get('/jobs/{shipment}/labels', [P::class, 'labels'])->name('job.labels');
    Route::post('/jobs/{shipment}/exceptions/{exception}', [W::class, 'decideException'])->name('job.exception');
    Route::post('/jobs/{shipment}/return', [Pp::class, 'bookReturn'])->middleware('throttle:20,1')->name('job.return');

    // The provider's own promo codes, paid out of their share of each job
    Route::get('/promo-codes', [Pc::class, 'index'])->name('promos');
    Route::post('/promo-codes', [Pc::class, 'store'])->name('promos.store');
    Route::post('/promo-codes/{promo}/toggle', [Pc::class, 'toggle'])->whereNumber('promo')->name('promos.toggle');
    // Campaigns to the provider's own customers, and Google review requests
    Route::get('/campaigns', [Mk::class, 'index'])->name('campaigns');
    Route::post('/campaigns', [Mk::class, 'store'])->name('campaigns.store');
    Route::post('/campaigns/{campaign}', [Mk::class, 'update'])->whereNumber('campaign')->name('campaigns.update');
    Route::post('/campaigns/{campaign}/{action}', [Mk::class, 'action'])->whereNumber('campaign')->whereIn('action', ['test', 'send', 'cancel'])->middleware('throttle:20,1')->name('campaigns.action');
    Route::post('/reviews', [Mk::class, 'saveReviews'])->name('reviews.save');
    // Cash on delivery: count in what riders collected, then pay the senders
    Route::get('/cash', [Cash::class, 'index'])->name('cash');
    Route::post('/cash/hand-in', [Cash::class, 'handIn'])->name('cash.handin');
    Route::post('/cash/pay-out', [Cash::class, 'payOut'])->name('cash.payout');
    // Accounting: a daily journal of wallet money sent to the provider's QuickBooks or Xero
    Route::get('/accounting', [Acc::class, 'index'])->name('accounting');
    Route::post('/accounting/connect/{service}', [Acc::class, 'connect'])->whereIn('service', ['quickbooks', 'xero'])->name('accounting.connect');
    Route::get('/accounting/callback/{service}', [Acc::class, 'callback'])->whereIn('service', ['quickbooks', 'xero'])->name('accounting.callback');
    Route::post('/accounting', [Acc::class, 'save'])->name('accounting.save');
    Route::post('/accounting/sync', [Acc::class, 'syncNow'])->middleware('throttle:6,1')->name('accounting.sync');
    Route::post('/accounting/disconnect', [Acc::class, 'disconnect'])->name('accounting.disconnect');
    // Business accounts: customers who book on credit, billed by monthly invoice
    Route::get('/business-accounts', [Ba::class, 'index'])->name('accounts');
    Route::post('/business-accounts', [Ba::class, 'store'])->name('accounts.store');
    Route::get('/business-accounts/{account}', [Ba::class, 'show'])->name('accounts.show');
    Route::put('/business-accounts/{account}', [Ba::class, 'store'])->name('accounts.update');
    Route::post('/business-accounts/{account}/status', [Ba::class, 'status'])->name('accounts.status');
    Route::post('/business-accounts/{account}/invoice', [Ba::class, 'issue'])->name('accounts.issue');
    Route::get('/invoices/{invoice}.pdf', [Ba::class, 'pdf'])->name('invoices.pdf');
    Route::post('/invoices/{invoice}/send', [Ba::class, 'send'])->middleware('throttle:10,1')->name('invoices.send');
    Route::post('/invoices/{invoice}/paid', [Ba::class, 'paid'])->name('invoices.paid');

    // Pickup points: where parcels wait for the receiver, and the counter where they collect
    Route::get('/pickup-points', [Pp::class, 'index'])->name('points');
    Route::post('/pickup-points', [Pp::class, 'store'])->name('points.store');
    Route::put('/pickup-points/{point}', [Pp::class, 'store'])->name('points.update');
    Route::post('/pickup-points/{point}/status', [Pp::class, 'status'])->name('points.status');
    Route::post('/pickup-points/parcels/{shipment}/collect', [Pp::class, 'collect'])->middleware('throttle:30,1')->name('points.collect');
    Route::post('/pickup-points/parcels/{shipment}/not-collected', [Pp::class, 'notCollected'])->name('points.not_collected');

    // Proof of delivery: the provider's standard checks per service type
    Route::get('/verification', [V::class, 'index'])->name('verification');
    Route::post('/verification', [V::class, 'save'])->name('verification.save');
    Route::delete('/verification/{serviceType}', [V::class, 'remove'])->whereNumber('serviceType')->name('verification.remove');

    // Arrival alerts: when the job giver and receiver hear the rider is close
    Route::get('/alerts', [A::class, 'index'])->name('alerts');
    Route::post('/alerts', [A::class, 'save'])->name('alerts.save');

    // Pricing calculator: cost profiles and estimates
    Route::get('/pricing', [P::class, 'index'])->name('pricing');
    Route::post('/pricing/profiles', [P::class, 'save'])->name('pricing.save');
    Route::put('/pricing/profiles/{profile}', [P::class, 'save'])->name('pricing.update');
    Route::delete('/pricing/profiles/{profile}', [P::class, 'retire'])->name('pricing.retire');
    Route::post('/pricing/estimate', [P::class, 'estimate'])->middleware('throttle:30,1')->name('pricing.estimate');

    // Customer requests: inbox, offers and negotiation
    Route::get('/requests', [R::class, 'index'])->name('requests');
    Route::get('/requests/{serviceRequest}', [R::class, 'show'])->name('request');
    Route::post('/requests/{serviceRequest}/offer', [R::class, 'offer'])->name('request.offer');
    Route::get('/negotiations/{thread}', [R::class, 'thread'])->name('thread');
    Route::post('/negotiations/{thread}/say', [R::class, 'say'])->name('thread.say');
    Route::post('/negotiations/{thread}/counter', [R::class, 'counter'])->name('thread.counter');
    Route::post('/negotiations/{thread}/accept', [R::class, 'accept'])->name('thread.accept');

    Route::get('/wallet', [W::class, 'wallet'])->name('wallet');
    Route::get('/statements', [W::class, 'statements'])->name('statements');
    Route::get('/reviews', [W::class, 'reviews'])->name('reviews');
    Route::post('/wallet/payout', [W::class, 'requestPayout'])->name('payout');
    Route::post('/wallet/bank', [W::class, 'addBank'])->name('bank');

    Route::get('/team', [W::class, 'team'])->name('team');
    Route::put('/team/members/{user}/handle', [W::class, 'driverHandle'])->whereNumber('user')->middleware('throttle:20,1')->name('team.handle');
    Route::post('/team/invite', [W::class, 'invite'])->name('team.invite');
    Route::delete('/team/invitations/{invitation}', [W::class, 'revokeInvite'])->name('team.revoke');
    Route::put('/team/members/{user}/role', [W::class, 'changeRole'])->whereNumber('user')->name('team.role');
    Route::delete('/team/members/{user}', [W::class, 'removeMember'])->whereNumber('user')->name('team.remove');
    Route::put('/team/members/{user}/driver-status', [W::class, 'driverStatus'])->whereNumber('user')->name('team.driver');
    Route::put('/team/members/{user}/driver-pay', [W::class, 'driverPay'])->whereNumber('user')->name('team.pay');
    Route::put('/team/members/{user}/vehicle', [W::class, 'assignVehicle'])->whereNumber('user')->name('team.vehicle');

    // Becoming a provider and getting the account ready
    Route::get('/start', [S::class, 'start'])->middleware('marketplace')->name('start');
    Route::post('/start', [S::class, 'register'])->middleware(['marketplace', 'throttle:10,1'])->name('register');
    Route::get('/setup', [S::class, 'onboarding'])->name('onboarding');
    Route::post('/setup/profile', [S::class, 'saveProfile'])->name('profile.save');
    Route::post('/setup/handle', [S::class, 'saveHandle'])->middleware('throttle:10,1')->name('handle.save');
    Route::post('/setup/availability', [S::class, 'availability'])->name('availability');
    Route::post('/setup/documents', [S::class, 'uploadDocument'])->middleware('throttle:20,1')->name('document.upload');
    Route::post('/setup/vehicles', [S::class, 'addVehicle'])->name('vehicle.add');
    Route::post('/setup/rate-cards', [S::class, 'saveRateCard'])->name('ratecard.save');
    Route::delete('/setup/rate-cards/{card}', [S::class, 'deleteRateCard'])->whereNumber('card')->name('ratecard.delete');
    Route::post('/setup/areas', [S::class, 'saveAreas'])->name('areas.save');
    Route::post('/setup/submit', [S::class, 'submit'])->name('submit');
});

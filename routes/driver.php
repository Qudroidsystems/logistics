<?php

use App\Http\Controllers\Driver\HomeController as D;
use Illuminate\Support\Facades\Route;

/** The driver's phone pages. Only people with an active driver profile get past the controller. */
Route::middleware('auth')->prefix('driver')->name('driver.')->group(function () {
    Route::get('/', [D::class, 'home'])->name('home');
    Route::post('/availability', [D::class, 'availability'])->name('availability');
    Route::post('/handle', [D::class, 'handle'])->middleware('throttle:10,1')->name('handle');
    Route::post('/offers/{offer}/accept', [D::class, 'accept'])->whereNumber('offer')->name('offer.accept');
    Route::post('/offers/{offer}/decline', [D::class, 'decline'])->whereNumber('offer')->name('offer.decline');
    Route::get('/jobs/{shipment}', [D::class, 'job'])->name('job');
    Route::post('/jobs/{shipment}/start', [D::class, 'start'])->name('job.start');
    Route::post('/jobs/{shipment}/stops/{stop}/complete', [D::class, 'completeStop'])->whereNumber('stop')->name('stop.complete');
    Route::post('/jobs/{shipment}/stops/{stop}/exception', [D::class, 'stopException'])->whereNumber('stop')->name('stop.exception');
    Route::post('/jobs/{shipment}/scan', [D::class, 'scan'])->middleware('throttle:60,1')->name('job.scan');
    Route::post('/jobs/{shipment}/release', [D::class, 'release'])->name('job.release');
    Route::post('/jobs/{shipment}/issue', [D::class, 'issue'])->name('job.issue');
    Route::post('/jobs/{shipment}/fail', [D::class, 'fail'])->name('job.fail');
    Route::post('/location', [D::class, 'location'])->middleware('throttle:120,1')->name('location');
    Route::get('/history', [D::class, 'history'])->name('history');
    Route::get('/statements/{week}', [D::class, 'statement'])->where('week', '\d{4}-\d{2}-\d{2}')->name('statement');
    Route::get('/me', [\App\Http\Controllers\MeController::class, 'show'])->name('me');
    Route::post('/me', [\App\Http\Controllers\MeController::class, 'profile'])->middleware('throttle:20,1')->name('me.profile');
    Route::post('/me/password', [\App\Http\Controllers\MeController::class, 'password'])->middleware('throttle:6,1')->name('me.password');
    Route::get('/phone', [\App\Http\Controllers\PhonePageController::class, 'show'])->name('phone');
    Route::post('/phone', [\App\Http\Controllers\PhonePageController::class, 'save'])->middleware('throttle:10,1')->name('phone.save');
    Route::post('/phone/send', [\App\Http\Controllers\PhonePageController::class, 'send'])->middleware('throttle:6,1')->name('phone.send');
    Route::post('/phone/verify', [\App\Http\Controllers\PhonePageController::class, 'verify'])->middleware('throttle:10,1')->name('phone.verify');
});

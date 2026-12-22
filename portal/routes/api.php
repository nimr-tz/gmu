<?php

use App\Http\Controllers\FoundCallsLinkController;
use Illuminate\Support\Facades\Route;

// The daily call search hands its calls over here, with its own key and no sign-in.
Route::middleware(['feature:call_finder', 'throttle:30,1'])->controller(FoundCallsLinkController::class)->group(function () {
    Route::get('found-calls',  'known')->name('found-calls.known');
    Route::post('found-calls', 'receive')->name('found-calls.receive');
});

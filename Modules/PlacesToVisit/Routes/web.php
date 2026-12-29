<?php

use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Public Routes — venue prize redemption
|--------------------------------------------------------------------------
| Deliberately outside the admin group: cafe staff have no WADDI account.
| The 32-char token in the path is the venue's only credential, and a code
| entered here can only redeem if it was won at that same venue.
*/
Route::group(['prefix' => 'spots', 'namespace' => 'Publik'], function () {
    Route::get('redeem/{token}', 'PrizeRedemptionController@show')->name('spots.redeem');
    Route::post('redeem/{token}', 'PrizeRedemptionController@redeem')
        ->middleware('throttle:20,1')
        ->name('spots.redeem.submit');
});

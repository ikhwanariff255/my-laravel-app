<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\DefectSyncController;
use App\Http\Controllers\Api\V1\DownloadController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "api" middleware group. Make something great!
|
*/

Route::middleware('auth:sanctum')->get('/user', function (Request $request) {
    return $request->user();
});

/*
| Inspector mobile app (v1). Every route except login needs a Sanctum token
| sent as "Authorization: Bearer <token>".
*/
Route::prefix('v1')->name('api.v1.')->group(function () {
    Route::post('/auth/login', [AuthController::class, 'login'])
        ->middleware('throttle:api-login')
        ->name('login');

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('/auth/me', [AuthController::class, 'me'])->name('me');
        Route::post('/auth/logout', [AuthController::class, 'logout'])->name('logout');

        // Everything the phone needs before going to site
        Route::get('/download', DownloadController::class)->name('download');

        // Upload what was recorded offline
        Route::post('/inspections/{inspection}/defects', [DefectSyncController::class, 'store'])->name('defects.store');
        Route::post('/defects/{uuid}/photos', [DefectSyncController::class, 'storePhoto'])
            ->whereUuid('uuid')
            ->name('defects.photos.store');
    });
});

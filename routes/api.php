<?php

use App\Http\Controllers\ApiController;
use App\Http\Controllers\DeployWinnerController;
use App\Http\Controllers\DrawController;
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

Route::group(['prefix' => 'get-data'], function () {
    Route::get('prize', [ApiController::class, 'prizeAll']);
    Route::get('locations', [ApiController::class, 'locationsAll']);
    Route::get('coordinator', [ApiController::class, 'coordinatorMapping']);
    Route::get('wilayah', [ApiController::class, 'wilayah']);
    Route::get('scramble', [ApiController::class, 'scrambleStock']);
    // Pemanasan koneksi DB + plan SP getWinner sebelum undian pertama.
    Route::get('warmup', [ApiController::class, 'warmup']);
    // Gabungan prize + wilayah + coordinator (+?grand=1 => scramble):
    // 1 request untuk seluruh data awal halaman (hemat boot per-request).
    Route::get('bootstrap', [ApiController::class, 'bootstrap']);
});

Route::group(['prefix' => 'draw'], function () {
    Route::post('pick', [DrawController::class, 'pick']);
    Route::get('recent', [DrawController::class, 'recent']);
});

// Shortcut Q/W: pemicu SP deploy pengundian tanpa parameter.
Route::group(['prefix' => 'deploy'], function () {
    Route::post('get-winner/uppd', [DeployWinnerController::class, 'uppd'])->name('deploy.get-winner.uppd');
    Route::post('get-winner/samsat', [DeployWinnerController::class, 'samsat'])->name('deploy.get-winner.samsat');
});

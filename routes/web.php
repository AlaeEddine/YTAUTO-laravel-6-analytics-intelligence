<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\ConnectionsController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\LearningController;
use App\Http\Controllers\ThumbnailsController;
use App\Http\Controllers\VideosController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Routes publiques L6
|--------------------------------------------------------------------------
*/

Route::get('/health', fn () => response()->json(['ok' => true, 'app' => 'L6', 'time' => now()->toIso8601String()]));

/*
|--------------------------------------------------------------------------
| OAuth Google (retour des DEUX projets Analytics FR/AR)
|--------------------------------------------------------------------------
*/

Route::get('/google/{channelCode}/callback', [ConnectionsController::class, 'callback'])
    ->whereIn('channelCode', ['fr', 'ar'])
    ->name('l6.google.callback');

/*
|--------------------------------------------------------------------------
| CONTRAT D'EXPORT pour L2/L3 (lecture seule, versionne, aucune ecriture)
|--------------------------------------------------------------------------
*/

Route::get('/api/v1/strategies', [LearningController::class, 'apiStrategies'])->name('l6.api.strategies');

/*
|--------------------------------------------------------------------------
| Dashboard L6 (authentification locale)
|--------------------------------------------------------------------------
*/

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('l6.login');
    Route::post('/login', [AuthController::class, 'login'])->name('l6.login.submit');
});

Route::middleware('l6.auth')->name('l6.')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');

    Route::get('/videos', [VideosController::class, 'index'])->name('videos');
    Route::get('/videos/{videoId}', [VideosController::class, 'show'])->name('videos.show');

    Route::get('/thumbnails', [ThumbnailsController::class, 'index'])->name('thumbnails');

    Route::get('/learning', [LearningController::class, 'index'])->name('learning');
    Route::post('/learning/recommendations/{recommendationId}/approve', [LearningController::class, 'approve'])->name('recommendations.approve');
    Route::post('/learning/recommendations/{recommendationId}/reject', [LearningController::class, 'reject'])->name('recommendations.reject');
    Route::post('/learning/recommendations/{recommendationId}/evaluate', [LearningController::class, 'evaluate'])->name('recommendations.evaluate');
    Route::post('/learning/experiments', [LearningController::class, 'storeExperiment'])->name('experiments.store');

    Route::get('/connections', [ConnectionsController::class, 'index'])->name('connections');
    Route::get('/connections/{channelCode}/authorize', [ConnectionsController::class, 'authorizeChannel'])
        ->whereIn('channelCode', ['fr', 'ar'])->name('connections.authorize');
    Route::post('/connections/{channelCode}/disconnect', [ConnectionsController::class, 'disconnect'])
        ->whereIn('channelCode', ['fr', 'ar'])->name('connections.disconnect');
});

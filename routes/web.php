<?php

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
Route::get('/api/v1/system/autonomy', function () {
    $token = (string) config('ytauto.integration.status_token', '');
    $provided = (string) request()->header('X-L6-Status-Token', request()->query('token', ''));
    if ($token === '' || ! hash_equals($token, $provided)) {
        abort(403);
    }
    return response()->json(app(\App\Services\Autonomy\SystemStateService::class)->snapshot());
})->name('l6.api.autonomy');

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
Route::post('/api/v1/strategies/feedback', [LearningController::class, 'apiStrategiesFeedback'])
    ->name('l6.api.strategies.feedback');
Route::post('/api/v1/attribution/l5/ingest', [\App\Http\Controllers\AttributionIngestController::class, 'ingest'])
    ->name('l6.api.attribution.l5.ingest');

/*
|--------------------------------------------------------------------------
| Dashboard L6 (accès direct, sans authentification locale)
|--------------------------------------------------------------------------
*/

Route::name('l6.')->group(function () {

    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');

    Route::get('/videos', [VideosController::class, 'index'])->name('videos');
    Route::get('/videos/{videoId}', [VideosController::class, 'show'])->name('videos.show');

    Route::get('/thumbnails', [ThumbnailsController::class, 'index'])->name('thumbnails');

    Route::get('/learning', [LearningController::class, 'index'])->name('learning');
    Route::post('/learning/recommendations/{recommendationId}/approve', [LearningController::class, 'approve'])->name('recommendations.approve');
    Route::post('/learning/recommendations/{recommendationId}/reject', [LearningController::class, 'reject'])->name('recommendations.reject');
    Route::post('/learning/recommendations/{recommendationId}/apply', [LearningController::class, 'apply'])->name('recommendations.apply');
    Route::post('/learning/recommendations/{recommendationId}/rollback', [LearningController::class, 'rollback'])->name('recommendations.rollback');
    Route::post('/learning/recommendations/{recommendationId}/evaluate', [LearningController::class, 'evaluate'])->name('recommendations.evaluate');
    Route::post('/learning/experiments', [LearningController::class, 'storeExperiment'])->name('experiments.store');

    Route::get('/connections', [ConnectionsController::class, 'index'])->name('connections');
    Route::get('/connections/{channelCode}/authorize', [ConnectionsController::class, 'authorizeChannel'])
        ->whereIn('channelCode', ['fr', 'ar'])->name('connections.authorize');
    Route::post('/connections/{channelCode}/disconnect', [ConnectionsController::class, 'disconnect'])
        ->whereIn('channelCode', ['fr', 'ar'])->name('connections.disconnect');
});

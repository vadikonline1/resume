<?php

use App\Http\Controllers\Api\V1\JobPostController;
use App\Http\Controllers\Api\V1\PublicJobPostController;
use Illuminate\Support\Facades\Route;

// API v1 (docs/PLAN.md §4, Faza 10). Prefixul /api vine din bootstrap/app.php; documentația e la /docs/api.
Route::prefix('v1')->name('api.v1.')->group(function () {
    // Anunțurile publicate: fără token, limitate pe IP.
    Route::get('public/jobs', [PublicJobPostController::class, 'index'])
        ->middleware('throttle:api-public')
        ->name('public.jobs.index');

    // Anunțurile companiei tokenului. Ordinea: autentificare, membru activ, limita pe token, apoi abilitățile.
    Route::middleware(['auth:sanctum', 'api.company', 'throttle:api-company'])->group(function () {
        Route::middleware('ability:jobs:read')->group(function () {
            Route::get('jobs', [JobPostController::class, 'index'])->name('jobs.index');
            Route::get('jobs/{job}', [JobPostController::class, 'show'])->whereNumber('job')->name('jobs.show');
        });

        Route::middleware('ability:jobs:write')->group(function () {
            Route::post('jobs', [JobPostController::class, 'store'])->name('jobs.store');
            Route::put('jobs/by-external/{externalId}', [JobPostController::class, 'upsert'])->name('jobs.upsert');
            Route::put('jobs/{job}', [JobPostController::class, 'update'])->whereNumber('job')->name('jobs.update');
            Route::delete('jobs/{job}', [JobPostController::class, 'destroy'])->whereNumber('job')->name('jobs.destroy');
        });
    });
});

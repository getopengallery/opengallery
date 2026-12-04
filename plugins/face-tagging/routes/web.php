<?php

use Illuminate\Support\Facades\Route;
use Plugins\FaceTagging\Http\AssetController;
use Plugins\FaceTagging\Http\ImagesOfYouController;
use Plugins\FaceTagging\Http\ScanController;

Route::middleware('static')->get('face-tagging/assets/{version}/{file}', AssetController::class)
    ->where('file', '.+')
    ->name('face-tagging.asset');

Route::middleware(['web', 'auth'])->prefix('face-tagging')->name('face-tagging.')->group(function () {
    Route::get('scan', [ScanController::class, 'index'])->name('scan.index');
    Route::post('scan/{photo}', [ScanController::class, 'store'])->whereNumber('photo')->name('scan.store');
});

Route::middleware(['web', 'auth'])->get('images-of-you', ImagesOfYouController::class)->name('face-tagging.images-of-you');

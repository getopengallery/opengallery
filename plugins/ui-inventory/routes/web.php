<?php

use Illuminate\Support\Facades\Route;
use Plugins\UiInventory\Http\EnsureInventoryIsOpen;
use Plugins\UiInventory\Http\InventoryController;

Route::middleware(['web', EnsureInventoryIsOpen::class])->prefix('_inventory')->name('ui-inventory.')->group(function () {
    Route::get('/', [InventoryController::class, 'index'])->name('index');
    Route::get('frame/{frame}', [InventoryController::class, 'frame'])->where('frame', '[a-z0-9-]+')->name('frame');
});

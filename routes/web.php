<?php

use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\CreditController;
use App\Http\Controllers\GenerationController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'Welcome')->name('home');

Route::middleware(['auth'])->group(function () {
    Route::redirect('dashboard', '/studio')->name('dashboard');
    Route::get('studio', [GenerationController::class, 'index'])->name('studio');
    Route::post('generations', [GenerationController::class, 'store'])->middleware('throttle:20,1')->name('generations.store');
    Route::post('credits', [CreditController::class, 'store'])->middleware('throttle:10,1')->name('credits.store');
    Route::get('admin/report', ReportController::class)->middleware('can:admin')->name('admin.report');
});

require __DIR__.'/settings.php';

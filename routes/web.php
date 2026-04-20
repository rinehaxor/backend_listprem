<?php

use App\Http\Controllers\Export\ExcelExportController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

// Export Excel — hanya bisa diakses admin yang sudah login Filament
Route::middleware(['auth'])->prefix('export')->group(function () {
    Route::get('/incomes', [ExcelExportController::class, 'incomes'])->name('export.incomes');
    Route::get('/expenses', [ExcelExportController::class, 'expenses'])->name('export.expenses');
});

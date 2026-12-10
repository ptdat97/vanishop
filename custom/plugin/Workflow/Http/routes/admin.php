<?php

use Illuminate\Support\Facades\Route;
use Plugin\Workflow\Http\Controllers\Admin\RuleController;
use Plugin\Workflow\Http\Controllers\Admin\RunController;

Route::get('/', [RuleController::class, 'index'])->name('index');
Route::post('templates', [RuleController::class, 'templates'])->name('templates');
Route::get('create', [RuleController::class, 'create'])->name('create');
Route::post('/', [RuleController::class, 'store'])->name('store');
Route::post('dry-run', [RuleController::class, 'dryRun'])->name('dry-run');
Route::get('lookup/{kind}', [RuleController::class, 'lookup'])->whereIn('kind', ['category', 'brand', 'tag'])->name('lookup');
Route::get('runs', [RunController::class, 'index'])->name('runs.index');
Route::post('runs/retry', [RunController::class, 'retry'])->name('runs.retry');
Route::post('runs/cancel', [RunController::class, 'cancel'])->name('runs.cancel');
Route::get('{rule}', [RuleController::class, 'edit'])->whereNumber('rule')->name('edit');
Route::put('{rule}', [RuleController::class, 'update'])->whereNumber('rule')->name('update');
Route::post('{rule}/active', [RuleController::class, 'active'])->whereNumber('rule')->name('active');
Route::delete('{rule}', [RuleController::class, 'destroy'])->whereNumber('rule')->name('destroy');

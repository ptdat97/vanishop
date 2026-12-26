<?php

use Illuminate\Support\Facades\Route;
use Modules\Customer\Http\Controllers\Admin\CustomerController;
use Modules\Customer\Http\Controllers\Admin\CustomerGroupController;
use Modules\Customer\Http\Controllers\Admin\PolicyVersionController;

Route::get('customers', [CustomerController::class, 'index'])->name('customers.index');
Route::get('policy-versions/{number}', [PolicyVersionController::class, 'show'])->whereNumber('number')->name('policy-versions.show');
Route::get('customer-groups', [CustomerGroupController::class, 'index'])->name('customer-groups.index');
Route::post('customer-groups', [CustomerGroupController::class, 'store'])->name('customer-groups.store');
Route::put('customer-groups/{group}', [CustomerGroupController::class, 'update'])->whereNumber('group')->name('customer-groups.update');
Route::delete('customer-groups/{group}', [CustomerGroupController::class, 'destroy'])->whereNumber('group')->name('customer-groups.destroy');
Route::post('customers/{customer}/notes', [CustomerController::class, 'addNote'])->where('customer', '[0-9A-Za-z]{26}')->name('customers.notes.store');
Route::put('customers/{customer}/segment', [CustomerController::class, 'segment'])->where('customer', '[0-9A-Za-z]{26}')->name('customers.segment');
Route::get('customers/{customer}', [CustomerController::class, 'show'])->where('customer', '[0-9A-Za-z]{26}')->name('customers.show');
Route::post('customers/{customer}/merge', [CustomerController::class, 'merge'])->where('customer', '[0-9A-Za-z]{26}')->name('customers.merge');
Route::get('customers/{customer}/export', [CustomerController::class, 'export'])->where('customer', '[0-9A-Za-z]{26}')->name('customers.export');
Route::post('customers/{customer}/anonymize', [CustomerController::class, 'anonymize'])->where('customer', '[0-9A-Za-z]{26}')->name('customers.anonymize');

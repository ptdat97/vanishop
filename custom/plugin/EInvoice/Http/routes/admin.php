<?php

use Illuminate\Support\Facades\Route;
use Plugin\EInvoice\Http\Controllers\Admin\InvoiceController;

// /{admin}/plugins/vani-einvoice/… — tên route admin.plugins.vani-einvoice.*
Route::get('invoices', [InvoiceController::class, 'index'])->name('invoices.index');
Route::post('orders/{order}/invoice', [InvoiceController::class, 'issue'])->whereNumber('order')->name('orders.issue');
Route::post('invoices/{invoice}/retry', [InvoiceController::class, 'retry'])->whereNumber('invoice')->name('invoices.retry');
Route::post('invoices/{invoice}/record', [InvoiceController::class, 'record'])->whereNumber('invoice')->name('invoices.record');
Route::post('invoices/{invoice}/buyer', [InvoiceController::class, 'buyer'])->whereNumber('invoice')->name('invoices.buyer');
Route::post('invoices/{invoice}/cancel', [InvoiceController::class, 'cancel'])->whereNumber('invoice')->name('invoices.cancel');
Route::post('invoices/{invoice}/replace', [InvoiceController::class, 'replace'])->whereNumber('invoice')->name('invoices.replace');

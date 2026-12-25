<?php

use Illuminate\Support\Facades\Route;
use Modules\Ordering\Http\Controllers\Admin\CommercialInvoiceController;
use Modules\Ordering\Http\Controllers\Admin\OrderAdditionController;
use Modules\Ordering\Http\Controllers\Admin\OrderController;
use Modules\Ordering\Http\Controllers\Admin\OrderReplacementController;
use Modules\Ordering\Http\Controllers\Admin\OrderStatusController;

// Prefix: /{admin}/orders — tên route: admin.orders.*
Route::get('orders', [OrderController::class, 'index'])->name('orders.index');
Route::post('orders/bulk-confirm', [OrderController::class, 'bulkConfirm'])->name('orders.bulk-confirm');
Route::get('orders/print', [OrderController::class, 'print'])->name('orders.print');
Route::get('orders/export', [OrderController::class, 'export'])->name('orders.export');
Route::post('orders/bulk-status', [OrderStatusController::class, 'bulkStatus'])->name('orders.bulk-status');
Route::post('orders/bulk-work', [OrderController::class, 'bulkWork'])->name('orders.bulk-work');
Route::get('orders/{order}', [OrderController::class, 'show'])->name('orders.show');
Route::get('orders/{order}/commercial-invoice', CommercialInvoiceController::class)->name('orders.commercial-invoice');
Route::post('orders/{order}/confirm', [OrderController::class, 'confirm'])->name('orders.confirm');
Route::post('orders/{order}/confirmation/{channel}', [OrderController::class, 'requestConfirmation'])->where('channel', '[a-z0-9_-]+')->name('orders.confirmation');
Route::post('orders/bulk-confirmation/{channel}', [OrderController::class, 'bulkRequestConfirmation'])->where('channel', '[a-z0-9_-]+')->name('orders.bulk-confirmation');
Route::post('orders/{order}/cancel', [OrderController::class, 'cancel'])->name('orders.cancel');
Route::post('orders/{order}/complete', [OrderStatusController::class, 'complete'])->name('orders.complete');
Route::post('orders/{order}/status', [OrderStatusController::class, 'changeStatus'])->name('orders.status');
Route::post('orders/{order}/status-actions/{code}', [OrderController::class, 'statusAction'])->where('code', '[a-z0-9._-]+')->name('orders.status-action');
Route::post('orders/{order}/cancel-lines', [OrderController::class, 'cancelLines'])->name('orders.cancel-lines');
Route::put('orders/{order}/shipping-address', [OrderController::class, 'updateAddress'])->name('orders.shipping-address');
Route::put('orders/{order}/phone', [OrderController::class, 'updatePhone'])->name('orders.phone');
Route::post('orders/{order}/change-variant', [OrderController::class, 'changeVariant'])->name('orders.change-variant');
Route::post('orders/{order}/shipping-fee', [OrderController::class, 'changeShippingFee'])->name('orders.shipping-fee');
Route::get('orders/{order}/lines/variants', [OrderAdditionController::class, 'variants'])->name('orders.lines.variants');
Route::post('orders/{order}/lines/preview', [OrderAdditionController::class, 'preview'])->name('orders.lines.preview');
Route::post('orders/{order}/lines', [OrderAdditionController::class, 'store'])->name('orders.lines.store');
// Đổi sang mẫu khác trước khi hàng rời kho (L117).
Route::post('orders/{order}/lines/{line}/replace/preview', [OrderReplacementController::class, 'preview'])->whereNumber('line')->name('orders.lines.replace.preview');
Route::post('orders/{order}/lines/{line}/replace', [OrderReplacementController::class, 'store'])->whereNumber('line')->name('orders.lines.replace');
Route::post('orders/{order}/notes', [OrderController::class, 'addNote'])->name('orders.notes');

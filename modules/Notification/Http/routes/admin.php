<?php

use Illuminate\Support\Facades\Route;
use Modules\Notification\Http\Controllers\Admin\ChannelController;
use Modules\Notification\Http\Controllers\Admin\MailTestController;
use Modules\Notification\Http\Controllers\Admin\NotificationController;

Route::get('notifications/templates', [NotificationController::class, 'templates'])->name('notifications.templates.index');
Route::post('notifications/templates', [NotificationController::class, 'store'])->name('notifications.templates.store');
Route::post('notifications/templates/preview', [NotificationController::class, 'preview'])->name('notifications.templates.preview');
Route::put('notifications/templates/{template}', [NotificationController::class, 'update'])->name('notifications.templates.update');
Route::delete('notifications/templates/{template}', [NotificationController::class, 'destroy'])->name('notifications.templates.destroy');
Route::get('notifications/channels', [ChannelController::class, 'index'])->name('notifications.channels.index');
Route::put('notifications/channels', [ChannelController::class, 'update'])->name('notifications.channels.update');
Route::post('notifications/channels/toggle', [ChannelController::class, 'toggle'])->name('notifications.channels.toggle');
Route::get('notifications/logs', [NotificationController::class, 'logs'])->name('notifications.logs');
Route::post('notifications/logs/resend', [NotificationController::class, 'resend'])->name('notifications.logs.resend');
Route::post('notifications/mail/test', MailTestController::class)->middleware('throttle:6,1,admin-mail-test')->name('notifications.mail.test');

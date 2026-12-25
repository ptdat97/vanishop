<?php

use Illuminate\Support\Facades\Route;
use Plugin\ZaloZns\Http\Controllers\WebhookController;

Route::post('webhook', WebhookController::class)->name('webhook');

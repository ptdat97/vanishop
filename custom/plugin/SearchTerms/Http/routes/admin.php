<?php

use Illuminate\Support\Facades\Route;
use Plugin\SearchTerms\Http\Controllers\SearchTermController;

Route::get('/', SearchTermController::class)->name('index');

<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\CheckoutController;

Route::post('/checkout/session', [CheckoutController::class, 'createSession']);
Route::post('/stripe/webhook', [CheckoutController::class, 'webhook']);
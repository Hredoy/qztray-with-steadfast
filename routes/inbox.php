<?php

// Loaded twice, both behind can:inbox.use: web (/inbox/data, session) and mobile (/api/mobile/inbox, token).

use App\Http\Controllers\InboxController;
use Illuminate\Support\Facades\Route;

Route::get('conversations', [InboxController::class, 'index']);
Route::get('conversations/{conversation}', [InboxController::class, 'show']);
Route::post('conversations/{conversation}/messages', [InboxController::class, 'store']);
Route::post('conversations/{conversation}/template', [InboxController::class, 'template']);
Route::post('conversations/{conversation}/delivery-form', [InboxController::class, 'deliveryForm']);
Route::put('conversations/{conversation}/lead', [InboxController::class, 'lead']);
Route::put('conversations/{conversation}/marketing', [InboxController::class, 'marketing']);
Route::post('conversations/{conversation}/customer', [InboxController::class, 'customer']);
Route::get('templates', [InboxController::class, 'templates']);
Route::post('messages/{message}/retry', [InboxController::class, 'retry']);
Route::get('messages/{message}/media', [InboxController::class, 'media']);

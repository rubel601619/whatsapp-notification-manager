<?php

use App\Http\Controllers\WhatsApp\WhatsAppAdminController;
use Illuminate\Support\Facades\Route;
use Inertia\EncryptHistoryMiddleware;

Route::inertia('/', 'Welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::inertia('dashboard', 'Dashboard')->name('dashboard');

    Route::prefix('whatsapp')->name('whatsapp.')->middleware(['can:manage-whatsapp', 'cache.headers:no_store', EncryptHistoryMiddleware::class])->group(function () {
        Route::get('/', [WhatsAppAdminController::class, 'overview'])->name('overview');
        Route::get('/messages', [WhatsAppAdminController::class, 'messages'])->name('messages');
        Route::get('/messages/{message}', [WhatsAppAdminController::class, 'message'])->whereUuid('message')->name('message');
        Route::post('/messages/{message}/cancel', [WhatsAppAdminController::class, 'cancel'])->whereUuid('message')->name('cancel');
        Route::get('/contacts', [WhatsAppAdminController::class, 'contacts'])->name('contacts');
        Route::get('/contacts/{contact}', [WhatsAppAdminController::class, 'contact'])->whereNumber('contact')->name('contact');
        Route::post('/contacts/{contact}/consent', [WhatsAppAdminController::class, 'consent'])->whereNumber('contact')->name('consent');
        Route::get('/templates', [WhatsAppAdminController::class, 'templates'])->name('templates');
    });
});

require __DIR__.'/settings.php';

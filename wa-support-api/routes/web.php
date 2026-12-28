<?php

use App\Http\Controllers\LegalController;
use App\Http\Controllers\MonitoringController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\Settings\AdminPhoneSettingsController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\WhatsAppWebhookController;
use Illuminate\Support\Facades\Route;

Route::get('/up', fn () => response()->noContent(200));

Route::get('/privacy', [LegalController::class, 'privacy'])->name('legal.privacy');
Route::get('/privacy-policy', fn () => redirect()->route('legal.privacy', [], 301));
Route::get('/support', [LegalController::class, 'support'])->name('legal.support');

// Chat attachments for the web inbox and the Android app.
// Serves /storage/wa-media/... even when the public/storage symlink is absent.
Route::get('/storage/wa-media/{path}', [\App\Http\Controllers\MediaFileController::class, 'show'])
    ->where('path', '.*')
    ->name('media.show');

Route::get('/webhook/whatsapp', [WhatsAppWebhookController::class, 'verify']);
Route::post('/webhook/whatsapp', [WhatsAppWebhookController::class, 'handle']);

Route::get('/', function () {
    return auth()->check()
        ? redirect()->route('dashboard')
        : redirect()->route('login');
});

// Smart open link (app App Link + web). Auth middleware stores intended URL for login.
Route::get('/c/{conversation}', [MonitoringController::class, 'deepLink'])
    ->middleware(['auth', 'verified'])
    ->name('conversations.deep');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/dashboard', [MonitoringController::class, 'dashboard'])->name('dashboard');
    Route::get('/conversations', [MonitoringController::class, 'index'])->name('conversations.index');
    Route::post('/conversations', [MonitoringController::class, 'store'])->name('conversations.store');
    Route::post('/conversations/search', [MonitoringController::class, 'search'])->name('conversations.search');
    Route::get('/conversations/{conversation}', [MonitoringController::class, 'show'])->name('conversations.show');
    Route::post('/conversations/{conversation}/send-text', [MonitoringController::class, 'sendText'])->name('conversations.send-text');
    Route::post('/conversations/{conversation}/send-media', [MonitoringController::class, 'sendMedia'])->name('conversations.send-media');
    Route::post('/conversations/{conversation}/send-template', [MonitoringController::class, 'sendTemplate'])->name('conversations.send-template');
    Route::post('/conversations/{conversation}/send-smart-template', [MonitoringController::class, 'sendSmartTemplate'])
        ->name('conversations.send-smart-template');
    Route::post('/conversations/{conversation}/send-document-template', [MonitoringController::class, 'sendDocumentTemplate'])
        ->name('conversations.send-document-template');
    Route::patch('/conversations/{conversation}/assign', [MonitoringController::class, 'assign'])
        ->name('conversations.assign');
    Route::post('/conversations/{conversation}/archive', [MonitoringController::class, 'archive'])
        ->name('conversations.archive');
    Route::post('/conversations/{conversation}/unarchive', [MonitoringController::class, 'unarchive'])
        ->name('conversations.unarchive');

    Route::middleware('role:admin')->group(function () {
        Route::get('/users', [UserController::class, 'index'])->name('users.index');
        Route::get('/users/create', [UserController::class, 'create'])->name('users.create');
        Route::post('/users', [UserController::class, 'store'])->name('users.store');
        Route::get('/users/{user}/edit', [UserController::class, 'edit'])->name('users.edit');
        Route::patch('/users/{user}', [UserController::class, 'update'])->name('users.update');
        Route::delete('/users/{user}', [UserController::class, 'destroy'])->name('users.destroy');

        Route::get('/settings/admin-phones', [AdminPhoneSettingsController::class, 'edit'])->name('settings.admin-phones');
        Route::put('/settings/admin-phones', [AdminPhoneSettingsController::class, 'update'])->name('settings.admin-phones.update');
    });

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

require __DIR__.'/auth.php';

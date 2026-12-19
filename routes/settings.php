<?php

use App\Http\Controllers\Settings\IntegrationController;
use App\Http\Controllers\Settings\PasswordController;
use App\Http\Controllers\Settings\ProfileController;
use App\Http\Controllers\Settings\TwoFactorAuthenticationController;
use App\Http\Controllers\Settings\WhatsappSettingsController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth'])->group(function () {
    Route::redirect('settings', '/settings/profile');

    // Day 81: business settings and courier credentials need the settings.manage permission.
    Route::middleware('can:settings.manage')->group(function () {
        Route::get('business-settings/whatsapp', [WhatsappSettingsController::class, 'index'])->name('business-settings.whatsapp');
        Route::put('/business-settings/whatsapp', [WhatsappSettingsController::class, 'update'])
            ->name('business-settings.whatsapp.update');

        Route::get('business-settings/integrations', [IntegrationController::class, 'index'])->name('business-settings.integrations');
        Route::put('business-settings/integrations/steadfast', [IntegrationController::class, 'updateSteadfast'])
            ->name('business-settings.integrations.steadfast');
        Route::put('business-settings/integrations/pathao-courier', [IntegrationController::class, 'updatePathaoCourier'])
            ->name('business-settings.integrations.pathao-courier');
        Route::put('business-settings/integrations/carrybee', [IntegrationController::class, 'updateCarrybee'])
            ->name('business-settings.integrations.carrybee');
        Route::put('business-settings/integrations/whatsapp', [IntegrationController::class, 'updateWhatsappCloud'])
            ->name('business-settings.integrations.whatsapp');
        Route::post('business-settings/integrations/whatsapp/test', [IntegrationController::class, 'testWhatsappCloud'])
            ->name('business-settings.integrations.whatsapp.test');
        Route::put('business-settings/integrations/meta', [IntegrationController::class, 'updateMetaPages'])
            ->name('business-settings.integrations.meta');
        Route::post('business-settings/integrations/meta/test', [IntegrationController::class, 'testMetaPages'])
            ->name('business-settings.integrations.meta.test');
    });

    Route::get('settings/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('settings/profile', [ProfileController::class, 'update'])->name('profile.update');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::delete('settings/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    Route::get('settings/password', [PasswordController::class, 'edit'])->name('user-password.edit');

    Route::put('settings/password', [PasswordController::class, 'update'])
        ->middleware('throttle:6,1')
        ->name('user-password.update');

    Route::inertia('settings/appearance', 'settings/Appearance')->name('appearance.edit');

    Route::get('settings/two-factor', [TwoFactorAuthenticationController::class, 'show'])
        ->name('two-factor.show');
});

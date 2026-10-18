<?php

// Admin da plataforma: admin.meusistema.com. Guard "platform", schema public, sem tenant.

use App\Http\Controllers\Platform\BackupDownloadController;
use App\Http\Controllers\Platform\LogoutController;
use App\Http\Controllers\Platform\SearchController;
use App\Http\Controllers\Platform\TenantsExportController;
use App\Livewire\Platform\Announcements;
use App\Livewire\Platform\AuditLog;
use App\Livewire\Platform\Auth\AcceptInvite;
use App\Livewire\Platform\Auth\Login;
use App\Livewire\Platform\Auth\TwoFactor;
use App\Livewire\Platform\Dashboard;
use App\Livewire\Platform\Health;
use App\Livewire\Platform\Plans;
use App\Livewire\Platform\Team;
use App\Livewire\Platform\Tenants;
use Illuminate\Support\Facades\Route;

Route::middleware('guest:platform')->group(function () {
    Route::get('/login', Login::class)->name('login');
    Route::get('/login/2fa', TwoFactor::class)->name('two-factor');
    Route::get('/convite/{member}', AcceptInvite::class)->middleware(['signed', 'throttle:20,1'])->name('invite');
});

Route::middleware('auth:platform')->group(function () {
    Route::get('/', Dashboard::class)->name('dashboard');
    Route::get('/tenants', Tenants\Index::class)->name('tenants.index');
    Route::get('/tenants/exportar.csv', TenantsExportController::class)->name('tenants.export');
    Route::get('/busca', SearchController::class)->middleware('throttle:120,1')->name('search');
    Route::get('/tenants/novo', Tenants\Create::class)->middleware('can:platform.manage-tenants')->name('tenants.create');
    Route::get('/tenants/{tenant}', Tenants\Show::class)->withTrashed()->name('tenants.show');
    Route::get('/backups/{backup}/download', BackupDownloadController::class)->name('backups.download');
    Route::get('/assinaturas', \App\Livewire\Platform\Billing\Index::class)->name('billing.index');
    Route::get('/planos', Plans::class)->name('plans');
    Route::get('/avisos', Announcements::class)->middleware('can:platform.manage-tenants')->name('announcements');
    Route::get('/equipe', Team::class)->middleware('can:platform.manage-tenants')->name('team');
    Route::get('/registro', AuditLog::class)->name('audit');
    Route::get('/sistema', Health::class)->name('health');
    Route::post('/logout', LogoutController::class)->name('logout');
});

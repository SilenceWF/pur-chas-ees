<?php

use App\Http\Controllers\Admin;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BrandController;
use App\Http\Controllers\ExportController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PrintController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\RequestController;
use App\Http\Controllers\SetupController;
use App\Models\PurchaseRequest;
use Illuminate\Support\Facades\Route;

Route::get('/brand/logo', [BrandController::class, 'logo'])->name('brand.logo');
Route::get('/brand/favicon', [BrandController::class, 'favicon'])->name('brand.favicon');
Route::post('/locale', [AuthController::class, 'locale'])->name('locale');
Route::post('/theme', [AuthController::class, 'theme'])->name('theme');
Route::get('/privacy', [ProfileController::class, 'privacy'])->name('privacy');

// First run: no company pack installed yet.
Route::get('/setup', [SetupController::class, 'show'])->name('setup');
Route::post('/setup', [SetupController::class, 'install'])->name('setup.install');

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'show'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->name('login.store');
    Route::get('/auth/microsoft', [AuthController::class, 'redirectToMicrosoft'])->name('auth.microsoft');
    Route::get('/auth/microsoft/callback', [AuthController::class, 'microsoftCallback']);
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

    Route::get('/', [HomeController::class, 'home'])->name('home');
    Route::get('/profile', [ProfileController::class, 'show'])->name('profile');
    Route::put('/profile/substitute', [ProfileController::class, 'substitute'])->name('profile.substitute');
    Route::get('/me/data', [ProfileController::class, 'data'])->name('me.data');

    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::get('/notifications/{id}', [NotificationController::class, 'open'])->name('notifications.open');
    Route::post('/notifications/read', [NotificationController::class, 'readAll'])->name('notifications.read');

    Route::get('/requests', [RequestController::class, 'index'])->name('requests.index');
    Route::get('/requests/new', [RequestController::class, 'create'])->name('requests.create');
    Route::post('/requests', [RequestController::class, 'store'])->name('requests.store');
    Route::get('/requests/{purchase}', [RequestController::class, 'show'])->name('requests.show');
    Route::get('/requests/{purchase}/edit', [RequestController::class, 'edit'])->name('requests.edit');
    Route::put('/requests/{purchase}', [RequestController::class, 'update'])->name('requests.update');
    Route::delete('/requests/{purchase}', [RequestController::class, 'destroy'])->name('requests.destroy');
    Route::post('/requests/{purchase}/submit', [RequestController::class, 'submit'])->name('requests.submit');
    Route::post('/requests/{purchase}/decide', [RequestController::class, 'decide'])->name('requests.decide');
    Route::post('/requests/{purchase}/withdraw', [RequestController::class, 'withdraw'])->name('requests.withdraw');
    Route::post('/requests/{purchase}/cancel', [RequestController::class, 'cancel'])->name('requests.cancel');
    Route::post('/requests/{purchase}/move', [RequestController::class, 'move'])->name('requests.move');
    Route::post('/requests/{purchase}/documents', [RequestController::class, 'attach'])->name('documents.store');
    Route::get('/requests/{purchase}/print.pdf', [PrintController::class, 'pdf'])->name('requests.pdf');
    Route::get('/documents/{document}', [RequestController::class, 'document'])->name('documents.show');
    Route::delete('/documents/{document}', [RequestController::class, 'removeDocument'])->name('documents.destroy');

    Route::middleware('role:admin,finance')->group(function () {
        Route::get('/exports', [ExportController::class, 'index'])->name('exports.index');
        Route::post('/exports', [ExportController::class, 'store'])->name('exports.store');
        Route::get('/exports/{batch}.xlsx', [ExportController::class, 'excel'])->name('exports.excel');
        Route::get('/exports/{batch}.zip', [ExportController::class, 'zip'])->name('exports.zip');
    });

    // Admins and auditors read; only admins change.
    Route::prefix('admin')->name('admin.')->middleware('role:admin,auditor')->group(function () {
        Route::get('/', [Admin\DashboardController::class, 'index'])->name('dashboard');
        Route::get('/audit', [Admin\AuditController::class, 'index'])->name('audit');

        Route::middleware('role:admin')->group(function () {
            Route::get('/users', [Admin\UserController::class, 'index'])->name('users.index');
            Route::get('/users/import', [Admin\ImportController::class, 'show'])->name('import');
            Route::post('/users/import', [Admin\ImportController::class, 'upload'])->name('import.upload');
            Route::post('/users/import/apply', [Admin\ImportController::class, 'apply'])->name('import.apply');
            Route::get('/users/import/template', [Admin\ImportController::class, 'template'])->name('import.template');
            Route::get('/users/create', [Admin\UserController::class, 'create'])->name('users.create');
            Route::post('/users', [Admin\UserController::class, 'store'])->name('users.store');
            Route::get('/users/{user}/edit', [Admin\UserController::class, 'edit'])->name('users.edit');
            Route::put('/users/{user}', [Admin\UserController::class, 'update'])->name('users.update');

            Route::get('/departments', [Admin\DepartmentController::class, 'index'])->name('departments.index');
            Route::post('/departments', [Admin\DepartmentController::class, 'store'])->name('departments.store');
            Route::put('/departments/{department}', [Admin\DepartmentController::class, 'update'])->name('departments.update');
            Route::delete('/departments/{department}', [Admin\DepartmentController::class, 'destroy'])->name('departments.destroy');

            Route::get('/forms', [Admin\FormController::class, 'index'])->name('forms.index');
            Route::get('/forms/{type}', [Admin\FormController::class, 'edit'])->whereIn('type', PurchaseRequest::TYPES)->name('forms.edit');
            Route::put('/forms/{type}', [Admin\FormController::class, 'update'])->whereIn('type', PurchaseRequest::TYPES)->name('forms.update');
            Route::delete('/forms/{type}', [Admin\FormController::class, 'reset'])->whereIn('type', PurchaseRequest::TYPES)->name('forms.reset');
            Route::get('/lists', [Admin\ListController::class, 'edit'])->name('lists.edit');
            Route::put('/lists', [Admin\ListController::class, 'update'])->name('lists.update');

            Route::get('/settings', [Admin\SettingsController::class, 'index'])->name('settings');
            Route::post('/settings/logo', [Admin\SettingsController::class, 'logo'])->name('settings.logo');
            Route::delete('/settings/logo', [Admin\SettingsController::class, 'logoRemove'])->name('settings.logo.remove');
            Route::post('/settings/favicon', [Admin\SettingsController::class, 'favicon'])->name('settings.favicon');
            Route::delete('/settings/favicon', [Admin\SettingsController::class, 'faviconRemove'])->name('settings.favicon.remove');
            Route::post('/settings/mail', [Admin\SettingsController::class, 'mailToggle'])->name('settings.mail');
            Route::post('/settings/mail/test', [Admin\SettingsController::class, 'mailTest'])->name('settings.mail.test');
            Route::post('/settings/pack', [Admin\SettingsController::class, 'packUpload'])->name('settings.pack');

            Route::get('/entra', [Admin\EntraController::class, 'pending'])->name('entra.pending');
            Route::post('/entra/approve', [Admin\EntraController::class, 'approve'])->name('entra.approve');
            Route::post('/entra/ignore', [Admin\EntraController::class, 'ignore'])->name('entra.ignore');
            Route::post('/entra/{candidate}/restore', [Admin\EntraController::class, 'restore'])->name('entra.restore');
            Route::post('/entra/settings', [Admin\EntraController::class, 'settings'])->name('entra.settings');
            Route::post('/entra/run', [Admin\EntraController::class, 'run'])->name('entra.run');
        });
    });
});

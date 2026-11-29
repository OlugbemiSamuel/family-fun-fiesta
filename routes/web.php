<?php

use App\Http\Controllers\AccreditationController;
use App\Http\Controllers\EmailTrackingController;
use App\Http\Controllers\PagesController;
use App\Http\Controllers\PaymentManagementController;
use App\Http\Controllers\ProfileController;
use App\Http\Middleware\EnsureAdmin;
use Illuminate\Support\Facades\Route;

Route::get('/', 'PagesController@index');
Route::get('/reserve', 'PagesController@reserve');
Route::get('/tickets', 'PagesController@tickets');
Route::post('/bookings', 'PaymentController@init');
Route::get('/bookings/verification/{id}', 'PagesController@booked');
Route::get('/t/{code}', 'PagesController@verifyTicket');
Route::get('/track/open/{token}', [EmailTrackingController::class, 'trackOpen'])
    ->name('email.track.open');

Route::middleware(['auth', EnsureAdmin::class])->group(function () {
    Route::get('/dashboard', 'PagesController@dashboard')->name('dashboard');
    Route::get('/dashboard/export-qr', 'PagesController@exportQr')->name('export');
    Route::post('create-user', 'PaymentController@createUser')->name('users.create');
    Route::get('/dashboard/bookers', 'PagesController@bookers')->name('dashboard.bookers');
    Route::get('/dashboard/payments', [PaymentManagementController::class, 'index'])->name('dashboard.payments');
    Route::post('/dashboard/payments/reconcile', [PaymentManagementController::class, 'reconcile'])
        ->name('dashboard.payments.reconcile');
    Route::post('/dashboard/payments/{payment}/resend-qr', [PaymentManagementController::class, 'resend'])
        ->name('dashboard.payments.resend');
    Route::post('/dashboard/send-qr/{id}', [PaymentManagementController::class, 'resendBooker'])
        ->name('dashboard.bookers.resend');
    Route::post('/dashboard/send-qr', [PaymentManagementController::class, 'resendBookings'])
        ->name('dashboard.sendqr');
    Route::post('/dashboard/check-in/{code}', [PagesController::class, 'checkIn'])->name('dashboard.check-in');
    Route::get('/accreditation', [AccreditationController::class, 'index'])->name('accreditation');
    Route::post('/accreditation/check-in/{code}', [AccreditationController::class, 'checkIn'])->name('accreditation.check-in');
});

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

require __DIR__.'/auth.php';

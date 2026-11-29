<?php

use App\Http\Controllers\AuthController;
// Controllers
use App\Http\Controllers\MidtransWebhookController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\VisitorController;
use Illuminate\Support\Facades\Route;

// Public password reset routes (no auth, only web)
Route::get('/pengelola/password/reset/{token}', [PengelolaPenghuniController::class, 'showResetFormToken'])
    ->name('pengelola.password.reset');
Route::post('/pengelola/password/reset', [PengelolaPenghuniController::class, 'resetPasswordViaEmail'])
    ->name('pengelola.password.update');

/*
|--------------------------------------------------------------------------
| Midtrans Webhook Payment Notification
|--------------------------------------------------------------------------
*/
Route::post('/midtrans/webhook', [MidtransWebhookController::class, 'handleNotification'])
    ->name('midtrans.webhook');

use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Admin\LaporanSistemController;
use App\Http\Controllers\Admin\RolePermissionController;
use App\Http\Controllers\Admin\UserController as AdminUserController;
use App\Http\Controllers\PemilikKost\DashboardController as PemilikKostDashboardController;
use App\Http\Controllers\PemilikKost\KamarController as PemilikKostKamarController;
use App\Http\Controllers\PemilikKost\LaporanController as PemilikKostLaporanController;
use App\Http\Controllers\PemilikKost\PenghuniController as PemilikKostPenghuniController;
use App\Http\Controllers\Pengelola\BookingController as PengelolaBookingController;
use App\Http\Controllers\Pengelola\DashboardController as PengelolaDashboardController;
use App\Http\Controllers\Pengelola\KamarController as PengelolaKamarController;
use App\Http\Controllers\Pengelola\KeluhanController as PengelolaKeluhanController;
use App\Http\Controllers\Pengelola\LaporanController as PengelolaLaporanController;
use App\Http\Controllers\Pengelola\PembayaranController as PengelolaPembayaranController;
use App\Http\Controllers\Pengelola\PenghuniController as PengelolaPenghuniController;
use App\Http\Controllers\Pengelola\PerpanjanganController as PengelolaPerpanjanganController;
use App\Http\Controllers\Pengelola\RatingController as PengelolaRatingController;
use App\Http\Controllers\Pengelola\TagihanController as PengelolaTagihanController;
use App\Http\Controllers\Penghuni\BookingController as PenghuniBookingController;
use App\Http\Controllers\Penghuni\DashboardController as PenghuniDashboardController;
use App\Http\Controllers\Penghuni\KeluhanController as PenghuniKeluhanController;
use App\Http\Controllers\Penghuni\PembayaranController as PenghuniPembayaranController;
use App\Http\Controllers\Penghuni\PerpanjanganController as PenghuniPerpanjanganController;
use App\Http\Controllers\Penghuni\RatingController as PenghuniRatingController;
use App\Http\Controllers\Penghuni\RiwayatController as PenghuniRiwayatController;
use App\Http\Controllers\Penghuni\TagihanController as PenghuniTagihanController;

// Public password reset routes (no auth, only web)
Route::get('/pengelola/password/reset/{token}', [PengelolaPenghuniController::class, 'showResetFormToken'])
    ->name('pengelola.password.reset');
Route::post('/pengelola/password/reset', [PengelolaPenghuniController::class, 'resetPasswordViaEmail'])
    ->name('pengelola.password.update');

/*
|--------------------------------------------------------------------------
| Visitor
|--------------------------------------------------------------------------
*/

Route::get('/', [VisitorController::class, 'home'])->name('home');

Route::get('/kamar', [VisitorController::class, 'kamarIndex'])
    ->name('kamar.index');

Route::get('/kamar/{id}', [VisitorController::class, 'kamarDetail'])
    ->name('kamar.detail');

Route::get('/ulasan', [VisitorController::class, 'ulasanIndex'])
    ->name('ulasan.index');

Route::get('/tentang', [VisitorController::class, 'tentang'])
    ->name('tentang');

// Public password reset routes (no auth, only web)
Route::get('/pengelola/password/reset/{token}', [PengelolaPenghuniController::class, 'showResetFormToken'])
    ->name('pengelola.password.reset');
Route::post('/pengelola/password/reset', [PengelolaPenghuniController::class, 'resetPasswordViaEmail'])
    ->name('pengelola.password.update');

/*
|--------------------------------------------------------------------------
| Authentication
|--------------------------------------------------------------------------
*/

Route::middleware('guest')->group(function () {

    Route::get('/login', [AuthController::class, 'showLoginForm'])
        ->name('login');

    Route::post('/login', [AuthController::class, 'login'])
        ->name('login.post');

    Route::get('/register', [AuthController::class, 'showRegisterForm'])
        ->name('register');

    Route::post('/register', [AuthController::class, 'register'])
        ->name('register.post');
});

Route::post('/logout', [AuthController::class, 'logout'])
    ->middleware('auth')
    ->name('logout');

// Public password reset routes (no auth, only web)
Route::get('/pengelola/password/reset/{token}', [PengelolaPenghuniController::class, 'showResetFormToken'])
    ->name('pengelola.password.reset');
Route::post('/pengelola/password/reset', [PengelolaPenghuniController::class, 'resetPasswordViaEmail'])
    ->name('pengelola.password.update');

/*
|--------------------------------------------------------------------------
| Profile
|--------------------------------------------------------------------------
*/

Route::middleware('auth')->group(function () {

    Route::get('/notifications', [NotificationController::class, 'index'])
        ->name('notifications.index');

    Route::get('/notifications/{id}', [NotificationController::class, 'open'])
        ->name('notifications.open');

    Route::patch('/notifications/{id}/read', [NotificationController::class, 'markAsRead'])
        ->name('notifications.read');

    Route::patch('/notifications/read-all', [NotificationController::class, 'markAllAsRead'])
        ->name('notifications.read-all');

    Route::get('/profile', [ProfileController::class, 'show'])
        ->name('profile');

    Route::put('/profile', [ProfileController::class, 'update'])
        ->name('profile.update');

    Route::put('/profile/password', [ProfileController::class, 'updatePassword'])
        ->name('profile.password');
});

// Public password reset routes (no auth, only web)
Route::get('/pengelola/password/reset/{token}', [PengelolaPenghuniController::class, 'showResetFormToken'])
    ->name('pengelola.password.reset');
Route::post('/pengelola/password/reset', [PengelolaPenghuniController::class, 'resetPasswordViaEmail'])
    ->name('pengelola.password.update');

/*
|--------------------------------------------------------------------------
| Admin / Super Admin
|--------------------------------------------------------------------------
*/

Route::middleware(['auth', 'role:super-admin'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {

        Route::get('/dashboard', [AdminDashboardController::class, 'index'])
            ->name('dashboard');

        // Users
        Route::middleware('permission:manage-users')->group(function () {
            Route::get('/users', [AdminUserController::class, 'index'])
                ->name('users.index');

            Route::get('/users/create', [AdminUserController::class, 'create'])
                ->name('users.create');

            Route::post('/users', [AdminUserController::class, 'store'])
                ->name('users.store');

            Route::get('/users/{id}/edit', [AdminUserController::class, 'edit'])
                ->name('users.edit');

            Route::put('/users/{id}', [AdminUserController::class, 'update'])
                ->name('users.update');

            Route::patch('/users/{id}/status', [AdminUserController::class, 'toggleStatus'])
                ->name('users.toggle');

            Route::delete('/users/{id}', [AdminUserController::class, 'destroy'])
                ->name('users.destroy');
        });

        // Role & Permission
        Route::middleware('permission:manage-roles')->group(function () {
            Route::get('/roles-permissions', [RolePermissionController::class, 'index'])
                ->name('roles.index');

            Route::put('/roles-permissions/{id}', [RolePermissionController::class, 'updatePermissions'])
                ->name('roles.update');
        });

        // Laporan Sistem
        Route::middleware('permission:view-laporan-sistem')->group(function () {
            Route::get('/laporan', [LaporanSistemController::class, 'index'])
                ->name('laporan');
        });

        Route::middleware('permission:manage-kamar')->group(function () {
            Route::get('/kamar/create', [PengelolaKamarController::class, 'create'])->name('kamar.create');
            Route::post('/kamar', [PengelolaKamarController::class, 'store'])->name('kamar.store');
            Route::get('/kamar/{id}/edit', [PengelolaKamarController::class, 'edit'])->name('kamar.edit');
            Route::put('/kamar/{id}', [PengelolaKamarController::class, 'update'])->name('kamar.update');
            Route::get('/kamar/{id}/preview-destroy', [PengelolaKamarController::class, 'previewDestroy'])->name('kamar.preview-destroy');
            Route::delete('/kamar/{id}', [PengelolaKamarController::class, 'destroy'])->name('kamar.destroy');
        });
        Route::middleware('permission:view-kamar')->group(function () {
            Route::get('/kamar', [PengelolaKamarController::class, 'index'])->name('kamar.index');
            Route::get('/kamar/{id}', [PengelolaKamarController::class, 'show'])->name('kamar.show');
        });

        // Booking
        Route::middleware('permission:validate-booking')->group(function () {
            Route::get('/booking', [PengelolaBookingController::class, 'index'])->name('booking.index');
            Route::get('/booking/{id}', [PengelolaBookingController::class, 'show'])->name('booking.show');
            Route::patch('/booking/{id}/approve', [PengelolaBookingController::class, 'approve'])->name('booking.approve');
            Route::patch('/booking/{id}/reject', [PengelolaBookingController::class, 'reject'])->name('booking.reject');
        });

        // Penghuni
        Route::middleware('permission:manage-penghuni')->group(function () {
            Route::get('/penghuni', [PengelolaPenghuniController::class, 'index'])->name('penghuni.index');
            Route::get('/penghuni/{id}/edit', [PengelolaPenghuniController::class, 'edit'])->name('penghuni.edit');
            Route::put('/penghuni/{id}', [PengelolaPenghuniController::class, 'update'])->name('penghuni.update');
            // Reset password routes
            Route::get('/penghuni/{id}/password/reset', [PengelolaPenghuniController::class, 'showResetForm'])->name('penghuni.password.request');
            Route::post('/penghuni/{id}/password/email', [PengelolaPenghuniController::class, 'sendResetLink'])->name('penghuni.password.email');
            Route::post('/penghuni/{id}/password/reset', [PengelolaPenghuniController::class, 'resetPassword'])->name('penghuni.password.update');

            Route::get('/penghuni/{id}', [PengelolaPenghuniController::class, 'show'])->name('penghuni.show');
        });

        // Tagihan
        Route::middleware('permission:manage-tagihan')->group(function () {
            Route::get('/tagihan', [PengelolaTagihanController::class, 'index'])->name('tagihan.index');
            Route::get('/tagihan/create', [PengelolaTagihanController::class, 'create'])->name('tagihan.create');
            Route::post('/tagihan', [PengelolaTagihanController::class, 'store'])->name('tagihan.store');
            Route::get('/tagihan/{id}', [PengelolaTagihanController::class, 'show'])->name('tagihan.show');
        });

        // Pembayaran
        Route::middleware('permission:validate-pembayaran')->group(function () {
            Route::get('/pembayaran', [PengelolaPembayaranController::class, 'index'])->name('pembayaran.index');
            Route::get('/pembayaran/{id}', [PengelolaPembayaranController::class, 'show'])->name('pembayaran.show');
            Route::patch('/pembayaran/{id}/approve', [PengelolaPembayaranController::class, 'approve'])->name('pembayaran.approve');
            Route::patch('/pembayaran/{id}/reject', [PengelolaPembayaranController::class, 'reject'])->name('pembayaran.reject');
        });

        // Perpanjangan
        Route::middleware('permission:validate-booking')->group(function () {
            Route::get('/perpanjangan', [PengelolaPerpanjanganController::class, 'index'])->name('perpanjangan.index');
            Route::get('/perpanjangan/{id}', [PengelolaPerpanjanganController::class, 'show'])->name('perpanjangan.show');
            Route::patch('/perpanjangan/{id}/approve', [PengelolaPerpanjanganController::class, 'approve'])->name('perpanjangan.approve');
            Route::patch('/perpanjangan/{id}/reject', [PengelolaPerpanjanganController::class, 'reject'])->name('perpanjangan.reject');
        });

        // Keluhan
        Route::middleware('permission:manage-keluhan')->group(function () {
            Route::get('/keluhan', [PengelolaKeluhanController::class, 'index'])->name('keluhan.index');
            Route::get('/keluhan/{id}', [PengelolaKeluhanController::class, 'show'])->name('keluhan.show');
            Route::put('/keluhan/{id}', [PengelolaKeluhanController::class, 'update'])->name('keluhan.update');
        });

        // Rating
        Route::middleware('permission:manage-rating')->group(function () {
            Route::get('/rating', [PengelolaRatingController::class, 'index'])->name('rating.index');
            Route::patch('/rating/{id}/approve', [PengelolaRatingController::class, 'approve'])->name('rating.approve');
            Route::patch('/rating/{id}/reject', [PengelolaRatingController::class, 'reject'])->name('rating.reject');
            Route::post('/rating/{id}/balas', [PengelolaRatingController::class, 'balas'])->name('rating.balas');
            Route::post('/rating/bulk-action', [PengelolaRatingController::class, 'bulkAction'])->name('rating.bulk');
            Route::post('/rating/approve-all', [PengelolaRatingController::class, 'approveAll'])->name('rating.approve-all');
        });

    });

// Public password reset routes (no auth, only web)
Route::get('/pengelola/password/reset/{token}', [PengelolaPenghuniController::class, 'showResetFormToken'])
    ->name('pengelola.password.reset');
Route::post('/pengelola/password/reset', [PengelolaPenghuniController::class, 'resetPasswordViaEmail'])
    ->name('pengelola.password.update');

/*
|--------------------------------------------------------------------------
| Pengelola (Operasional Kost)
| Menggunakan dashboard dan rute operasional pemilik yang sudah lengkap
|--------------------------------------------------------------------------
*/

Route::middleware(['auth', 'role:pengelola'])
    ->prefix('pengelola')
    ->name('pengelola.')
    ->group(function () {

        Route::get('/dashboard', [PengelolaDashboardController::class, 'index'])
            ->name('dashboard');

        // Kamar
        Route::middleware('permission:manage-kamar')->group(function () {
            Route::get('/kamar/create', [PengelolaKamarController::class, 'create'])->name('kamar.create');
            Route::post('/kamar', [PengelolaKamarController::class, 'store'])->name('kamar.store');
            Route::get('/kamar/{id}/edit', [PengelolaKamarController::class, 'edit'])->name('kamar.edit');
            Route::put('/kamar/{id}', [PengelolaKamarController::class, 'update'])->name('kamar.update');
            Route::get('/kamar/{id}/preview-destroy', [PengelolaKamarController::class, 'previewDestroy'])->name('kamar.preview-destroy');
            Route::delete('/kamar/{id}', [PengelolaKamarController::class, 'destroy'])->name('kamar.destroy');
        });

        Route::middleware('permission:view-kamar')->group(function () {
            Route::get('/kamar', [PengelolaKamarController::class, 'index'])->name('kamar.index');
            Route::get('/kamar/{id}', [PengelolaKamarController::class, 'show'])->name('kamar.show');
        });

        // Booking
        Route::middleware('permission:validate-booking')->group(function () {
            Route::get('/booking', [PengelolaBookingController::class, 'index'])->name('booking.index');
            Route::get('/booking/{id}', [PengelolaBookingController::class, 'show'])->name('booking.show');
            Route::patch('/booking/{id}/approve', [PengelolaBookingController::class, 'approve'])->name('booking.approve');
            Route::patch('/booking/{id}/reject', [PengelolaBookingController::class, 'reject'])->name('booking.reject');
        });

        // Penghuni
        Route::middleware('permission:manage-penghuni')->group(function () {
            Route::get('/penghuni', [PengelolaPenghuniController::class, 'index'])->name('penghuni.index');
            Route::get('/penghuni/{id}/edit', [PengelolaPenghuniController::class, 'edit'])->name('penghuni.edit');
            Route::put('/penghuni/{id}', [PengelolaPenghuniController::class, 'update'])->name('penghuni.update');
            // Reset password routes
            Route::get('/penghuni/{id}/password/reset', [PengelolaPenghuniController::class, 'showResetForm'])->name('penghuni.password.request');
            Route::post('/penghuni/{id}/password/email', [PengelolaPenghuniController::class, 'sendResetLink'])->name('penghuni.password.email');
            Route::post('/penghuni/{id}/password/reset', [PengelolaPenghuniController::class, 'resetPassword'])->name('penghuni.password.update');

            Route::get('/penghuni/{id}', [PengelolaPenghuniController::class, 'show'])->name('penghuni.show');
        });

        // Tagihan
        Route::middleware('permission:manage-tagihan')->group(function () {
            Route::get('/tagihan', [PengelolaTagihanController::class, 'index'])->name('tagihan.index');
            Route::get('/tagihan/create', [PengelolaTagihanController::class, 'create'])->name('tagihan.create');
            Route::post('/tagihan', [PengelolaTagihanController::class, 'store'])->name('tagihan.store');
            Route::get('/tagihan/{id}', [PengelolaTagihanController::class, 'show'])->name('tagihan.show');
        });

        // Pembayaran
        Route::middleware('permission:validate-pembayaran')->group(function () {
            Route::get('/pembayaran', [PengelolaPembayaranController::class, 'index'])->name('pembayaran.index');
            Route::get('/pembayaran/{id}', [PengelolaPembayaranController::class, 'show'])->name('pembayaran.show');
            Route::patch('/pembayaran/{id}/approve', [PengelolaPembayaranController::class, 'approve'])->name('pembayaran.approve');
            Route::patch('/pembayaran/{id}/reject', [PengelolaPembayaranController::class, 'reject'])->name('pembayaran.reject');
        });

        // Perpanjangan
        Route::middleware('permission:validate-booking')->group(function () {
            Route::get('/perpanjangan', [PengelolaPerpanjanganController::class, 'index'])->name('perpanjangan.index');
            Route::get('/perpanjangan/{id}', [PengelolaPerpanjanganController::class, 'show'])->name('perpanjangan.show');
            Route::patch('/perpanjangan/{id}/approve', [PengelolaPerpanjanganController::class, 'approve'])->name('perpanjangan.approve');
            Route::patch('/perpanjangan/{id}/reject', [PengelolaPerpanjanganController::class, 'reject'])->name('perpanjangan.reject');
        });

        // Keluhan
        Route::middleware('permission:manage-keluhan')->group(function () {
            Route::get('/keluhan', [PengelolaKeluhanController::class, 'index'])->name('keluhan.index');
            Route::get('/keluhan/{id}', [PengelolaKeluhanController::class, 'show'])->name('keluhan.show');
            Route::put('/keluhan/{id}', [PengelolaKeluhanController::class, 'update'])->name('keluhan.update');
        });

        // Rating
        Route::middleware('permission:manage-rating')->group(function () {
            Route::get('/rating', [PengelolaRatingController::class, 'index'])->name('rating.index');
            Route::patch('/rating/{id}/approve', [PengelolaRatingController::class, 'approve'])->name('rating.approve');
            Route::patch('/rating/{id}/reject', [PengelolaRatingController::class, 'reject'])->name('rating.reject');
            Route::post('/rating/{id}/balas', [PengelolaRatingController::class, 'balas'])->name('rating.balas');
            Route::post('/rating/bulk-action', [PengelolaRatingController::class, 'bulkAction'])->name('rating.bulk');
            Route::post('/rating/approve-all', [PengelolaRatingController::class, 'approveAll'])->name('rating.approve-all');
        });

        // Laporan
        Route::middleware('permission:view-laporan-operasional')->group(function () {
            Route::get('/laporan', [PengelolaLaporanController::class, 'index'])
                ->name('laporan.index');
        });
    });

// Backward compatibility: redirect URL lama /pemilik// Public password reset routes (no auth, only web)
Route::get('/pengelola/password/reset/{token}', [PengelolaPenghuniController::class, 'showResetFormToken'])
    ->name('pengelola.password.reset');
Route::post('/pengelola/password/reset', [PengelolaPenghuniController::class, 'resetPasswordViaEmail'])
    ->name('pengelola.password.update');

/* ke /pengelola// Public password reset routes (no auth, only web)
Route::get('/pengelola/password/reset/{token}', [PengelolaPenghuniController::class, 'showResetFormToken'])
    ->name('pengelola.password.reset');
Route::post('/pengelola/password/reset', [PengelolaPenghuniController::class, 'resetPasswordViaEmail'])
    ->name('pengelola.password.update');

/*
Route::middleware(['auth', 'role:pengelola'])->group(function () {
    Route::get('/pemilik', fn () => redirect(route('pengelola.dashboard'), 301));
    Route::get('/pemilik/{path}', function ($path) {
        return redirect('/pengelola/'.$path, 301);
    })->where('path', '.*');
    Route::match(['post', 'patch', 'put', 'delete'], '/pemilik/{path}', function ($path) {
        return redirect('/pengelola/'.$path, 307);
    })->where('path', '.*');
});

// Public password reset routes (no auth, only web)
Route::get('/pengelola/password/reset/{token}', [PengelolaPenghuniController::class, 'showResetFormToken'])
    ->name('pengelola.password.reset');
Route::post('/pengelola/password/reset', [PengelolaPenghuniController::class, 'resetPasswordViaEmail'])
    ->name('pengelola.password.update');

/*
|--------------------------------------------------------------------------
| Pemilik Kost (Read-Only Monitoring & Laporan)
|--------------------------------------------------------------------------
*/

Route::middleware(['auth', 'role:pemilik-kost'])
    ->prefix('pemilik-kost')
    ->name('pemilik-kost.')
    ->group(function () {

        Route::get('/dashboard', [PemilikKostDashboardController::class, 'index'])
            ->name('dashboard');

        // Kamar (Read-only)
        Route::middleware('permission:view-kamar')->group(function () {
            Route::get('/kamar', [PemilikKostKamarController::class, 'index'])->name('kamar.index');
            Route::get('/kamar/{id}', [PemilikKostKamarController::class, 'show'])->name('kamar.show');
        });

        // Penghuni (Read-only)
        Route::middleware('permission:view-penghuni-readonly,manage-penghuni')->group(function () {
            Route::get('/penghuni', [PemilikKostPenghuniController::class, 'index'])->name('penghuni.index');
            Route::get('/penghuni/{id}', [PemilikKostPenghuniController::class, 'show'])->name('penghuni.show');
        });

        // Laporan Operasional & Keuangan (Read-only)
        Route::middleware('permission:view-laporan-operasional')->group(function () {
            Route::get('/laporan', [PemilikKostLaporanController::class, 'index'])->name('laporan.index');
        });
    });

// Public password reset routes (no auth, only web)
Route::get('/pengelola/password/reset/{token}', [PengelolaPenghuniController::class, 'showResetFormToken'])
    ->name('pengelola.password.reset');
Route::post('/pengelola/password/reset', [PengelolaPenghuniController::class, 'resetPasswordViaEmail'])
    ->name('pengelola.password.update');

/*
|--------------------------------------------------------------------------
| Penghuni
|--------------------------------------------------------------------------
*/

Route::middleware(['auth', 'role:penghuni'])
    ->prefix('penghuni')
    ->name('penghuni.')
    ->group(function () {

        Route::get('/dashboard', [PenghuniDashboardController::class, 'index'])
            ->name('dashboard');

        // Booking
        Route::middleware('permission:create-booking')->group(function () {
            Route::get('/booking', [PenghuniBookingController::class, 'index'])
                ->name('booking.index');

            Route::get('/booking/create', [PenghuniBookingController::class, 'create'])
                ->name('booking.create');

            Route::post('/booking', [PenghuniBookingController::class, 'store'])
                ->name('booking.store');

            Route::get('/booking/{id}', [PenghuniBookingController::class, 'show'])
                ->name('booking.show');

            Route::get('/booking/{id}/bayar', [PenghuniBookingController::class, 'showBayar'])
                ->name('booking.bayar');

            Route::patch('/booking/{id}/cancel', [PenghuniBookingController::class, 'cancel'])
                ->name('booking.cancel');
        });

        // Tagihan
        Route::middleware('permission:view-self-tagihan')->group(function () {
            Route::get('/tagihan', [PenghuniTagihanController::class, 'index'])
                ->name('tagihan.index');

            Route::get('/tagihan/{id}', [PenghuniTagihanController::class, 'show'])
                ->name('tagihan.show');

            Route::get('/tagihan/{id}/bayar', [PenghuniTagihanController::class, 'showBayar'])
                ->name('tagihan.bayar');
        });

        // Pembayaran
        Route::middleware('permission:create-pembayaran')->group(function () {
            Route::get('/pembayaran', [PenghuniPembayaranController::class, 'index'])
                ->name('pembayaran.index');

            Route::get('/pembayaran/create', [PenghuniPembayaranController::class, 'create'])
                ->name('pembayaran.create');

            Route::post('/pembayaran', [PenghuniPembayaranController::class, 'store'])
                ->name('pembayaran.store');

            Route::get('/pembayaran/{id}', [PenghuniPembayaranController::class, 'show'])
                ->name('pembayaran.show');
        });

        // Keluhan
        Route::middleware('permission:create-keluhan')->group(function () {
            Route::get('/keluhan', [PenghuniKeluhanController::class, 'index'])
                ->name('keluhan.index');

            Route::get('/keluhan/create', [PenghuniKeluhanController::class, 'create'])
                ->name('keluhan.create');

            Route::post('/keluhan', [PenghuniKeluhanController::class, 'store'])
                ->name('keluhan.store');

            Route::get('/keluhan/{id}', [PenghuniKeluhanController::class, 'show'])
                ->name('keluhan.show');
        });

        // Perpanjangan
        Route::middleware('permission:create-booking')->group(function () {
            Route::get('/perpanjangan', [PenghuniPerpanjanganController::class, 'index'])
                ->name('perpanjangan.index');

            Route::get('/perpanjangan/create', [PenghuniPerpanjanganController::class, 'create'])
                ->name('perpanjangan.create');

            Route::post('/perpanjangan', [PenghuniPerpanjanganController::class, 'store'])
                ->name('perpanjangan.store');

            Route::get('/perpanjangan/{id}', [PenghuniPerpanjanganController::class, 'show'])
                ->name('perpanjangan.show');

            Route::get('/perpanjangan/{id}/bayar', [PenghuniPerpanjanganController::class, 'showBayar'])
                ->name('perpanjangan.bayar');
        });

        // Rating
        Route::middleware('permission:create-rating')->group(function () {
            Route::get('/rating', [PenghuniRatingController::class, 'index'])
                ->name('rating.index');

            Route::get('/rating/create', [PenghuniRatingController::class, 'create'])
                ->name('rating.create');

            Route::post('/rating', [PenghuniRatingController::class, 'store'])
                ->name('rating.store');
        });

        // Riwayat
        Route::middleware('permission:view-self-profile')->group(function () {
            Route::get('/riwayat', [PenghuniRiwayatController::class, 'index'])
                ->name('riwayat.index');
        });
    });

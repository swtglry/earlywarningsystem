<?php

use App\Http\Controllers\AnalyticsController;
use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\DeliveryController;
use App\Http\Controllers\Master\ClassController;
use App\Http\Controllers\Master\HolidayController;
use App\Http\Controllers\Master\StudentManageController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\RiskController;
use App\Http\Controllers\StudentController;
use App\Http\Controllers\UserController;
use App\Http\Middleware\EnsureRole;
use App\Http\Middleware\EnsureUserIsActive;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', EnsureUserIsActive::class, 'verified'])->group(function () {
    Route::get('/absensi', [AttendanceController::class, 'index'])->name('absensi.index');
    Route::post('/absensi', [AttendanceController::class, 'store'])->name('absensi.store');
    Route::get('/siswa', [StudentController::class, 'index'])->name('siswa.index');
    Route::get('/siswa/{student}', [StudentController::class, 'show'])->whereNumber('student')->name('siswa.show');

    Route::get('/risiko', [RiskController::class, 'index'])->name('risiko.index');
    Route::post('/risiko/jalankan', [RiskController::class, 'run'])->name('risiko.run');

    Route::get('/analitik', [AnalyticsController::class, 'index'])->name('analitik.index');

    Route::get('/notifikasi', [NotificationController::class, 'index'])->name('notifikasi.index');
    Route::post('/notifikasi/baca', [NotificationController::class, 'readAll'])->name('notifikasi.read');

    Route::get('/pengiriman', [DeliveryController::class, 'index'])->name('pengiriman.index');
    Route::post('/pengiriman/kirim-ulang', [DeliveryController::class, 'retry'])->name('pengiriman.retry');
    Route::post('/pengiriman/uji', [DeliveryController::class, 'test'])->name('pengiriman.test');

    // Master data: admin & guru BK
    Route::middleware(EnsureRole::class . ':admin,guru_bk')->prefix('master')->name('master.')->group(function () {
        Route::get('/kelas', [ClassController::class, 'index'])->name('kelas.index');
        Route::post('/kelas', [ClassController::class, 'store'])->name('kelas.store');
        Route::put('/kelas/{kelas}', [ClassController::class, 'update'])->whereNumber('kelas')->name('kelas.update');
        Route::delete('/kelas/{kelas}', [ClassController::class, 'destroy'])->whereNumber('kelas')->name('kelas.destroy');

        Route::get('/siswa', [StudentManageController::class, 'index'])->name('siswa.index');
        Route::get('/siswa/tambah', [StudentManageController::class, 'create'])->name('siswa.create');
        Route::get('/siswa/template', [StudentManageController::class, 'template'])->name('siswa.template');
        Route::post('/siswa/impor', [StudentManageController::class, 'import'])->name('siswa.import');
        Route::post('/siswa', [StudentManageController::class, 'store'])->name('siswa.store');
        Route::get('/siswa/{siswa}/ubah', [StudentManageController::class, 'edit'])->whereNumber('siswa')->name('siswa.edit');
        Route::put('/siswa/{siswa}', [StudentManageController::class, 'update'])->whereNumber('siswa')->name('siswa.update');
        Route::delete('/siswa/{siswa}', [StudentManageController::class, 'destroy'])->whereNumber('siswa')->name('siswa.destroy');

        Route::get('/libur', [HolidayController::class, 'index'])->name('libur.index');
        Route::post('/libur', [HolidayController::class, 'store'])->name('libur.store');
        Route::put('/libur/{libur}', [HolidayController::class, 'update'])->whereNumber('libur')->name('libur.update');
        Route::delete('/libur/{libur}', [HolidayController::class, 'destroy'])->whereNumber('libur')->name('libur.destroy');
    });

    // Pengguna: hanya admin
    Route::middleware(EnsureRole::class . ':admin')->prefix('pengguna')->name('pengguna.')->group(function () {
        Route::get('/', [UserController::class, 'index'])->name('index');
        Route::get('/tambah', [UserController::class, 'create'])->name('create');
        Route::post('/', [UserController::class, 'store'])->name('store');
        Route::get('/{user}/ubah', [UserController::class, 'edit'])->whereNumber('user')->name('edit');
        Route::put('/{user}', [UserController::class, 'update'])->whereNumber('user')->name('update');
        Route::post('/{user}/aktif', [UserController::class, 'toggle'])->whereNumber('user')->name('toggle');
        Route::post('/{user}/uji-telegram', [UserController::class, 'testTelegram'])->whereNumber('user')->name('telegram');
    });
});

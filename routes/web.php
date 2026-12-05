<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ParkingDeviceController;
use App\Http\Controllers\ParkingMaintenanceController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])
        ->name('login');

    Route::post('/login', [AuthController::class, 'login'])
        ->middleware('throttle:6,1')
        ->name('login.store');

    Route::get('/register', [AuthController::class, 'showRegister'])
        ->name('register');

    Route::post('/register', [AuthController::class, 'register'])
        ->name('register.store');
});

Route::post('/logout', [AuthController::class, 'logout'])
    ->middleware('auth')
    ->name('logout');

Route::middleware('auth')->group(function () {
    Route::redirect('/', '/dashboard');

    Route::get('/dashboard', [DashboardController::class, 'index'])
        ->name('dashboard');

    Route::get('/dashboard/live-data', [DashboardController::class, 'liveData'])
        ->name('dashboard.live-data');

    Route::get('/parking-log', [DashboardController::class, 'parkingLog'])
        ->name('parking-log');

    Route::get('/parking-log/export', [DashboardController::class, 'exportParkingLog'])
        ->name('parking-log.export');

    Route::get('/parking-log/{log}', [DashboardController::class, 'show'])
        ->name('parking-log.show');

    Route::get('/slots/{slot}', [DashboardController::class, 'slotShow'])
        ->name('slots.show');
});

Route::get('/plate-captures/file/{path}', [DashboardController::class, 'plateFile'])
    ->where('path', '.*')
    ->name('plate-captures.file');

Route::get('/plate-captures/{sensor}', [DashboardController::class, 'plateCapture'])
    ->name('plate-captures.show');

// 1. Menerima data kendaraan (foto) dari ESP32-CAM.
// Slot sengaja dikosongkan dulu dan baru diisi saat ESP32 mengirim update slot.
Route::post('/upload-foto', [ParkingDeviceController::class, 'uploadPhoto'])
    ->name('device.upload-photo');

// 2. Menerima status 3 sensor ultrasonik dari ESP32-A (?s1=1&s2=0&s3=0)
// Tiap sensor terikat ke slot tetap: s1 = A-01, s2 = A-02, s3 = A-03.
Route::match(['get', 'post'], '/update-slot', [ParkingDeviceController::class, 'updateSlot'])
    ->name('device.update-slot');

// 3. Generate denah penuh 3 lantai (24 slot/lantai = 72 slot) tanpa menghapus riwayat foto
Route::get('/setup-denah-3-lantai', [ParkingMaintenanceController::class, 'setupFloors'])
    ->middleware('auth')
    ->name('maintenance.setup-floors');

// 4. Menghapus data & file foto uji coba
Route::get('/hapus-data-coba', [ParkingMaintenanceController::class, 'clearTestData'])
    ->middleware('auth')
    ->name('maintenance.clear-test-data');

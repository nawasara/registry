<?php

use Illuminate\Support\Facades\Route;
use Nawasara\Registry\Http\Api\Staff\MeController;
use Nawasara\Registry\Http\Api\Staff\OpdController;
use Nawasara\Registry\Http\Api\Staff\OpdEmployeeController;

/*
|--------------------------------------------------------------------------
| Endpoint PANEL PEGAWAI: /api/v1/staff/registry
|--------------------------------------------------------------------------
| Dimuat oleh RegistryServiceProvider::registerStaffRoutes dengan middleware
| `api`. Limiter `nawasara-registry-staff` dipasang SESUDAH autentikasi,
| supaya kuncinya `sub` pegawai, bukan IP kantor yang dipakai bersama.
|
| Berbeda dari routes/api.php (token layanan), yang memanggil di sini adalah
| PEGAWAI dengan JWT realm pegawai, dan jawabannya terbatas pada dirinya dan
| OPD-nya.
|
| Data yang dipakai lintas aplikasi (siapa saya, OPD apa saja, siapa rekan
| satu OPD) tinggal di sini, bukan di paket aplikasi seperti aspirations.
*/

// Satu-satunya yang TIDAK menuntut baris `users`: ASN yang belum punya akun
// Nawasara tetap perlu tahu keadaannya.
Route::get('/me', MeController::class)
    ->middleware(['api.staff.identity', 'throttle:nawasara-registry-staff'])
    ->name('me');

Route::middleware(['api.staff', 'throttle:nawasara-registry-staff'])->group(function () {
    Route::get('/opds', OpdController::class)->name('opds.index');
    Route::get('/opd/employees', OpdEmployeeController::class)->name('opd.employees.index');
});

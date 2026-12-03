<?php

use Illuminate\Support\Facades\Route;
use Nawasara\Registry\Livewire\Opd\Index as OpdIndex;
use Nawasara\Registry\Livewire\Opd\Form as OpdForm;
use Nawasara\Registry\Livewire\Asset\Index as AssetIndex;
use Nawasara\Registry\Livewire\Membership\Index as MembershipIndex;
use Nawasara\Registry\Livewire\MembershipRequest\Index as MembershipRequestIndex;
use Nawasara\Registry\Livewire\Employee\Index as EmployeeIndex;
use Nawasara\Registry\Livewire\Employee\Show as EmployeeShow;
use Spatie\Permission\Middleware\PermissionMiddleware;

Route::middleware(['web', 'auth'])->prefix('nawasara-registry')->group(function () {
    Route::get('opd', OpdIndex::class)
        ->middleware(PermissionMiddleware::using('registry.opd.view'))
        ->name('nawasara-registry.opd.index');

    Route::get('opd/create', OpdForm::class)
        ->middleware(PermissionMiddleware::using('registry.opd.manage'))
        ->name('nawasara-registry.opd.create');

    Route::get('opd/{id}/edit', OpdForm::class)
        ->middleware(PermissionMiddleware::using('registry.opd.manage'))
        ->name('nawasara-registry.opd.edit');

    Route::get('assets', AssetIndex::class)
        ->middleware(PermissionMiddleware::using('registry.asset.view'))
        ->name('nawasara-registry.asset.index');

    Route::get('membership', MembershipIndex::class)
        ->middleware(PermissionMiddleware::using('registry.membership.manage'))
        ->name('nawasara-registry.membership.index');

    // Data kepegawaian dari SIMAS Hebat + tombol memperbaruinya.
    Route::get('employees', EmployeeIndex::class)
        ->middleware(PermissionMiddleware::using('registry.employee.view'))
        ->name('nawasara-registry.employee.index');

    // Profil satu ASN, dicari lewat NIP (kebanyakan ASN belum punya akun).
    Route::get('employees/{nip}', EmployeeShow::class)
        ->where('nip', '[0-9]{18}')
        ->middleware(PermissionMiddleware::using('registry.employee.view'))
        ->name('nawasara-registry.employee.show');

    // Pengajuan petugas dari admin OPD (panel GO) — disetujui di sini.
    Route::get('membership-requests', MembershipRequestIndex::class)
        ->middleware(PermissionMiddleware::using('registry.membership.manage'))
        ->name('nawasara-registry.membership-request.index');
});

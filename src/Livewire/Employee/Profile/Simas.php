<?php

namespace Nawasara\Registry\Livewire\Employee\Profile;

use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Nawasara\Registry\Services\EmployeeProfile;
use Nawasara\Registry\Services\SimasDirectory;

/** Bagian "Menurut SIMAS Hebat" pada profil, beserta tombol memperbaruinya. */
class Simas extends Component
{
    #[Locked]
    public string $nip = '';

    public function mount(string $nip): void
    {
        $this->authorize('registry.employee.view');
        $this->nip = $nip;
    }

    /**
     * Tanya SIMAS ulang untuk NIP ini. Batasnya sama dengan tombol di Data
     * Pegawai (per admin per menit): blokir firewall SIMAS menghentikan
     * pembaruan saat login untuk semua orang, bukan hanya layar ini.
     */
    public function refresh(): void
    {
        $this->authorize('registry.employee.sync');

        $key = 'registry-employee-sync:'.auth()->id();
        $limit = max(1, (int) config('nawasara-registry.employee_sync.manual_per_minute', 10));

        if (RateLimiter::tooManyAttempts($key, $limit)) {
            $this->dispatch('toast', ['type' => 'error', 'message' => 'Terlalu sering. Tunggu '.RateLimiter::availableIn($key).' detik supaya SIMAS Hebat tidak memblokir Nawasara.']);

            return;
        }
        RateLimiter::hit($key, 60);

        $result = app(SimasDirectory::class)->refreshOne($this->nip);
        app(EmployeeProfile::class)->forget($this->nip);

        $this->dispatch('toast', ['type' => $result['status'] === 'ok' ? 'success' : 'warning', 'message' => $result['message']]);
        $this->dispatch('registry-profile-refreshed');
    }

    public function render()
    {
        $found = app(EmployeeProfile::class)->find($this->nip);

        return view('nawasara-registry::livewire.pages.employee.profile.simas', [
            'p' => $found ? EmployeeProfile::identity($this->nip, $found['simas'], $found['employee'], $found['keycloak'], $found['user']) : null,
        ]);
    }
}

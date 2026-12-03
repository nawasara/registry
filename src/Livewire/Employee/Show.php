<?php

namespace Nawasara\Registry\Livewire\Employee;

use Livewire\Attributes\Locked;
use Livewire\Component;
use Nawasara\Registry\Services\EmployeeProfile;

/**
 * Profil satu ASN: /nawasara-registry/employees/{nip}.
 *
 * Kerangka saja; tiap bagian komponen sendiri (Profile\Simas, Profile\Account,
 * Profile\Opd). Dicari lewat NIP, bukan id pengguna, karena sebagian besar
 * ASN di direktori belum pernah login dan tidak punya baris `users`.
 */
class Show extends Component
{
    #[Locked]
    public string $nip = '';

    public function mount(string $nip): void
    {
        $this->authorize('registry.employee.view');
        $this->nip = $nip;
    }

    public function render()
    {
        $found = app(EmployeeProfile::class)->find($this->nip);

        $name = $found
            ? EmployeeProfile::identity($this->nip, $found['simas'], $found['employee'], $found['keycloak'], $found['user'])['name']
            : null;

        return view('nawasara-registry::livewire.pages.employee.show', [
            'found' => $found !== null,
            'name' => $name,
        ])->layout('nawasara-ui::components.layouts.app');
    }
}

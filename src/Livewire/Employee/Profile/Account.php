<?php

namespace Nawasara\Registry\Livewire\Employee\Profile;

use Livewire\Attributes\Locked;
use Livewire\Component;
use Nawasara\Registry\Services\EmployeeProfile;

/**
 * Bagian "Akun" pada profil: akun SSO Keycloak dan akun panel Nawasara.
 *
 * Email dan WhatsApp hanya untuk pemegang `registry.employee.contact.view`,
 * dan setiap kali ditampilkan dicatat di log aktivitas: daftar kontak pegawai
 * adalah sasaran yang menarik, dan tanpa catatan tidak ada yang tahu siapa
 * membuka kontak siapa.
 */
class Account extends Component
{
    #[Locked]
    public string $nip = '';

    public function mount(string $nip): void
    {
        $this->authorize('registry.employee.view');
        $this->nip = $nip;

        // Di mount, bukan render: satu kunjungan = satu catatan, sekalipun
        // komponen ini kelak diberi aksi atau listener yang me-render ulang.
        if (auth()->user()?->can('registry.employee.contact.view')) {
            $found = app(EmployeeProfile::class)->find($nip);
            $kontak = $found ? EmployeeProfile::account($found['keycloak'], $found['user'], true) : [];

            if (($kontak['email'] ?? null) || ($kontak['whatsapp'] ?? null)) {
                activity('registry')
                    ->causedBy(auth()->user())
                    ->withProperties(['nip' => $nip])
                    ->log('Melihat kontak pegawai');
            }
        }
    }

    public function render()
    {
        $found = app(EmployeeProfile::class)->find($this->nip);
        $withContact = (bool) auth()->user()?->can('registry.employee.contact.view');

        $a = null;
        if ($found) {
            $roles = $found['user'] && method_exists($found['user'], 'getRoleNames')
                ? $found['user']->getRoleNames()->all()
                : [];

            $a = EmployeeProfile::account($found['keycloak'], $found['user'], $withContact, $roles);
        }

        return view('nawasara-registry::livewire.pages.employee.profile.account', [
            'a' => $a,
            'withContact' => $withContact,
        ]);
    }
}

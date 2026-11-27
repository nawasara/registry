<?php

namespace Nawasara\Registry\Livewire\Employee;

use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Data Pegawai, dua tab:
 *   - accounts   akun Nawasara ber-NIP (Section\Table + Section\Detail). Di
 *                sini keanggotaan OPD mengikuti SIMAS.
 *   - directory  seluruh ASN menurut direktori SIMAS (Section\Directory).
 *                Hanya dibaca; tidak mengubah keanggotaan siapa pun.
 */
class Index extends Component
{
    #[Url]
    public string $tab = 'accounts';

    public function mount(): void
    {
        $this->authorize('registry.employee.view');
        $this->setTab($this->tab);
    }

    public function setTab(string $tab): void
    {
        $this->tab = in_array($tab, ['accounts', 'directory'], true) ? $tab : 'accounts';
    }

    public function render()
    {
        return view('nawasara-registry::livewire.pages.employee.index')
            ->layout('nawasara-ui::components.layouts.app');
    }
}

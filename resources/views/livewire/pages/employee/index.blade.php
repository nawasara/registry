<div>
    <x-slot name="breadcrumb">
        <livewire:nawasara-ui.shared-components.breadcrumb
            :items="[['label' => 'Registry Aset', 'url' => '#'], ['label' => 'Data Pegawai']]" />
    </x-slot>

    <x-nawasara-ui::page.container>
        <div class="mb-4">
            <x-nawasara-ui::tab-switcher
                :items="[
                    ['key' => 'accounts', 'label' => 'Akun Nawasara', 'icon' => 'lucide-user-check'],
                    ['key' => 'directory', 'label' => 'Direktori SIMAS (semua ASN)', 'icon' => 'lucide-book-user'],
                ]"
                :active="$tab"
                wire-method="setTab" />
        </div>

        @if ($tab === 'directory')
            <livewire:nawasara-registry.employee.section.directory wire:key="tab-directory" />
        @else
            <livewire:nawasara-registry.employee.section.table wire:key="tab-accounts" />
            <livewire:nawasara-registry.employee.section.detail />
        @endif
    </x-nawasara-ui::page.container>
</div>

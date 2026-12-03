<div>
    <x-slot name="breadcrumb">
        <livewire:nawasara-ui.shared-components.breadcrumb
            :items="[['label' => 'Registry Aset', 'url' => '#'], ['label' => 'Data Pegawai', 'url' => route('nawasara-registry.employee.index', ['tab' => 'directory'])], ['label' => 'Profil']]" />
    </x-slot>

    <x-nawasara-ui::page.container>
        @if (! $found)
            <x-nawasara-ui::empty-state icon="lucide-user-x"
                title="Pegawai tidak ditemukan"
                description="NIP ini tidak ada di direktori SIMAS, akun SSO, maupun akun Nawasara." />
        @else
            <x-nawasara-ui::page-header :title="$name" :description="'NIP '.$nip">
                <x-nawasara-ui::button color="neutral" :href="route('nawasara-registry.employee.index', ['tab' => 'directory'])" wire:navigate>
                    Kembali ke daftar
                </x-nawasara-ui::button>
            </x-nawasara-ui::page-header>

            <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
                <livewire:nawasara-registry.employee.profile.simas :nip="$nip" wire:key="profile-simas-{{ $nip }}" />
                <livewire:nawasara-registry.employee.profile.account :nip="$nip" wire:key="profile-account-{{ $nip }}" />
            </div>

            <div class="mt-4">
                <livewire:nawasara-registry.employee.profile.opd :nip="$nip" wire:key="profile-opd-{{ $nip }}" />
            </div>
        @endif
    </x-nawasara-ui::page.container>
</div>

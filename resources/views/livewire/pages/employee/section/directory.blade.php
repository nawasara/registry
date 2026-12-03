<div>
    @php $c = $this->coverage; @endphp

    <x-nawasara-ui::page-header
        title="Direktori SIMAS"
        description="Seluruh ASN di Akun Kisara beserta jabatannya menurut SIMAS Hebat. Dilengkapi otomatis satu NIP per menit, ditambah salinan dari login SSO tiap jam. Hanya untuk dibaca: tidak mengubah keanggotaan OPD siapa pun."
        :count="$this->rows->total()" />

    <div class="grid grid-cols-2 md:grid-cols-5 gap-3 mb-4">
        <x-nawasara-ui::stat-card compact label="ASN" :value="number_format($c['asn'], 0, ',', '.')" color="neutral" icon="lucide-users" />
        <x-nawasara-ui::stat-card compact label="Ada di SIMAS" :value="number_format($c['ok'], 0, ',', '.')" color="success" icon="lucide-check-circle"
            :active="$statusFilter === 'ok'" wire:click="toggleStatus('ok')" />
        <x-nawasara-ui::stat-card compact label="Tidak ada di SIMAS" :value="number_format($c['not_found'], 0, ',', '.')" color="warning" icon="lucide-user-x"
            :active="$statusFilter === 'not_found'" wire:click="toggleStatus('not_found')" />
        <x-nawasara-ui::stat-card compact label="Belum diperiksa" :value="number_format($c['pending'], 0, ',', '.')" color="info" icon="lucide-hourglass"
            :active="$statusFilter === 'pending'" wire:click="toggleStatus('pending')" />
        <x-nawasara-ui::stat-card compact label="Kelengkapan" :value="($c['asn'] > 0 ? number_format(($c['ok'] + $c['not_found']) / $c['asn'] * 100, 1, ',', '.') : '0').'%'"
            :color="$c['paused'] ? 'danger' : 'primary'" icon="lucide-gauge" />
    </div>

    @if ($c['paused'])
        <div class="mb-4 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800 dark:border-amber-700/50 dark:bg-amber-900/30 dark:text-amber-300">
            Pelengkapan otomatis sedang berhenti sementara karena SIMAS Hebat menolak atau tidak terjangkau. Ia berjalan lagi sendiri; tidak perlu tindakan.
        </div>
    @endif

    <div class="space-y-2 mb-4">
        <div class="flex flex-col md:flex-row md:flex-nowrap md:items-center gap-2">
            <div class="flex flex-wrap items-center gap-2 shrink-0">
                <x-nawasara-ui::filter-panel label="Filter"
                    :state="['statusFilter' => $statusFilter, 'opdFilter' => $opdFilter, 'jenisFilter' => $jenisFilter]"
                    :labels="['statusFilter' => $this->statusOptions, 'opdFilter' => $this->opdOptions, 'jenisFilter' => $this->jenisOptions]">
                    <x-nawasara-ui::filter-group label="Status" model="statusFilter"
                        :items="$this->statusOptions" icon="lucide-circle-dot" />
                    <x-nawasara-ui::filter-group label="Jenis Jabatan" model="jenisFilter"
                        :items="$this->jenisOptions" icon="lucide-briefcase" />
                    <x-nawasara-ui::filter-group label="OPD" model="opdFilter"
                        :items="$this->opdOptions" icon="lucide-building-2" />
                </x-nawasara-ui::filter-panel>
            </div>

            <x-nawasara-ui::search-input model="search" placeholder="Cari nama, NIP, atau jabatan..." />
        </div>

        <div data-filter-chips class="flex flex-wrap items-center gap-2"></div>
    </div>

    @if ($this->rows->total() === 0)
        @if (trim($search) !== '' || $opdFilter !== '' || $statusFilter !== '' || $jenisFilter !== '')
            <x-nawasara-ui::empty-state icon="lucide-search-x"
                title="Tidak ada yang cocok"
                description="Ubah kata kunci atau saringannya." />
        @else
            <x-nawasara-ui::empty-state icon="lucide-inbox"
                title="Direktori masih kosong"
                description="Daftar ASN diambil dari Akun Kisara setiap jam. Bila tetap kosong, periksa sinkron Keycloak." />
        @endif
    @else
        <x-nawasara-ui::table :headers="['Pegawai', 'OPD', 'Jabatan', 'Diperiksa', 'Status', '']" stickyLast>
            <x-slot:table>
                @foreach ($this->rows as $row)
                    @php
                        $checked = $row->checked_at ? \Illuminate\Support\Carbon::parse($row->checked_at)->timezone('Asia/Jakarta') : null;
                        $sumber = ['slow' => 'otomatis', 'sso' => 'login SSO', 'login' => 'saat login', 'manual' => 'manual', 'pic' => 'penetapan PIC'][$row->source] ?? null;
                        $namaKc = trim(($row->first_name ?? '').' '.($row->last_name ?? ''));
                    @endphp
                    <tr wire:key="dir-{{ $row->kc_id }}">
                        <td class="px-4 py-3 text-sm">
                            <div class="font-medium text-neutral-800 dark:text-neutral-100">{{ $row->nama ?: ($namaKc !== '' ? $namaKc : '-') }}</div>
                            <div class="font-mono text-xs text-neutral-500 dark:text-neutral-400">{{ $row->username }}</div>
                        </td>
                        <td class="px-4 py-3 text-sm text-neutral-700 dark:text-neutral-200">
                            @if ($row->opd_name)
                                {{ $row->opd_name }}
                            @elseif ($row->skpd)
                                <span class="text-amber-700 dark:text-amber-400">SIMAS: {{ $row->skpd }}</span>
                            @else
                                <span class="text-neutral-500 dark:text-neutral-400">-</span>
                            @endif
                            @if ($row->unit)
                                <div class="mt-0.5 text-xs text-neutral-500 dark:text-neutral-400">{{ $row->unit }}</div>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-sm text-neutral-700 dark:text-neutral-200">
                            {{ $row->nama_jabatan ?? '-' }}
                            @if ($row->jenis_jabatan)
                                <div class="mt-0.5 text-xs text-neutral-500 dark:text-neutral-400">{{ $row->jenis_jabatan }}{{ $row->jenis_kepegawaian ? ' · '.$row->jenis_kepegawaian : '' }}</div>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-sm text-neutral-700 dark:text-neutral-200">
                            @if ($checked)
                                <span title="{{ $checked->format('d M Y H:i') }} WIB">{{ $checked->diffForHumans() }}</span>
                                @if ($sumber)
                                    <div class="text-xs text-neutral-500 dark:text-neutral-400">{{ $sumber }}</div>
                                @endif
                            @else
                                <span class="text-neutral-500 dark:text-neutral-400">Belum</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-sm">
                            @if ($row->status === 'ok' && $row->simas_opd_id)
                                <x-nawasara-ui::badge color="success">Ada di SIMAS</x-nawasara-ui::badge>
                            @elseif ($row->status === 'ok')
                                <x-nawasara-ui::badge color="warning">OPD belum dikenal</x-nawasara-ui::badge>
                            @elseif ($row->status === 'not_found')
                                <x-nawasara-ui::badge color="neutral">Tidak ada di SIMAS</x-nawasara-ui::badge>
                            @elseif ($row->status === 'error')
                                <x-nawasara-ui::badge color="danger">Gagal</x-nawasara-ui::badge>
                            @else
                                <x-nawasara-ui::badge color="info">Belum diperiksa</x-nawasara-ui::badge>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-right">
                            <x-nawasara-ui::dropdown-menu-action :id="'dir-'.$row->kc_id" :items="[
                                ['type' => 'link', 'label' => 'Lihat profil', 'url' => route('nawasara-registry.employee.show', $row->username),
                                 'navigate' => true, 'icon' => 'lucide-id-card', 'permission' => 'registry.employee.view'],
                                ['type' => 'click', 'label' => 'Perbarui dari SIMAS', 'wire:click' => 'refresh(\''.$row->username.'\')',
                                 'icon' => 'lucide-refresh-cw', 'permission' => 'registry.employee.sync'],
                            ]" />
                        </td>
                    </tr>
                @endforeach
            </x-slot:table>
        </x-nawasara-ui::table>

        <div class="mt-4">{{ $this->rows->links() }}</div>
    @endif
</div>

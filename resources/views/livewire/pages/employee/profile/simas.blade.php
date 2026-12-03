<div>
    <x-nawasara-ui::page.card class="h-full">
        @php
            $wib = fn ($t) => $t ? $t->copy()->timezone('Asia/Jakarta')->format('d M Y H:i').' WIB' : '-';
            $sumber = ['login' => 'otomatis saat login', 'manual' => 'manual', 'pic' => 'saat penetapan PIC', 'sso' => 'disalin dari login SSO', 'slow' => 'pelengkapan otomatis'][$p['source'] ?? ''] ?? null;
            $dt = 'text-neutral-500 dark:text-neutral-400';
            $dd = 'sm:col-span-2 text-neutral-800 dark:text-neutral-100';
        @endphp

        <div class="mb-3 flex items-start justify-between gap-3">
            <h3 class="text-sm font-semibold text-neutral-800 dark:text-neutral-100">Menurut SIMAS Hebat</h3>
            @can('registry.employee.sync')
                <x-nawasara-ui::icon-button icon="refresh-cw" tooltip="Perbarui dari SIMAS" placement="left"
                    wire:click="refresh" wire:loading.attr="disabled" wire:target="refresh" />
            @endcan
        </div>

        @if (! $p || ! $p['simas_status'])
            <p class="text-sm text-neutral-600 dark:text-neutral-300">Belum pernah diperiksa ke SIMAS Hebat. Data akan terisi saat giliran pelengkapan otomatis, atau tekan tombol perbarui.</p>
        @elseif ($p['simas_status'] === 'not_found')
            <p class="text-sm text-red-600 dark:text-red-400">NIP ini tidak ditemukan di SIMAS Hebat (diperiksa {{ $wib($p['checked_at']) }}).</p>
        @else
            <dl class="grid grid-cols-1 gap-x-4 gap-y-2 text-sm sm:grid-cols-3">
                <dt class="{{ $dt }}">OPD</dt>
                <dd class="{{ $dd }}">
                    {{ $p['opd'] ?? $p['skpd'] ?? '-' }}
                    @if ($p['skpd'] && ! $p['opd_known'])
                        <div class="mt-0.5 text-xs text-amber-700 dark:text-amber-400">SKPD “{{ $p['skpd'] }}” belum dikenal Registry.</div>
                    @endif
                </dd>
                <dt class="{{ $dt }}">Unit</dt>
                <dd class="{{ $dd }}">{{ $p['unit'] ?? '-' }}</dd>
                <dt class="{{ $dt }}">Jabatan</dt>
                <dd class="{{ $dd }}">{{ $p['jabatan'] ?? '-' }}</dd>
                <dt class="{{ $dt }}">Jenis jabatan</dt>
                <dd class="{{ $dd }}">{{ $p['jenis_jabatan'] ?? '-' }}</dd>
                <dt class="{{ $dt }}">Kepegawaian</dt>
                <dd class="{{ $dd }}">{{ $p['jenis_kepegawaian'] ?? '-' }}</dd>
                <dt class="{{ $dt }}">Terakhir sinkron</dt>
                <dd class="{{ $dd }}">
                    {{ $wib($p['synced_at']) }}
                    @if ($sumber)
                        <span class="text-xs text-neutral-500 dark:text-neutral-400">({{ $sumber }})</span>
                    @endif
                    @if ($p['simas_status'] === 'error' && $p['simas_error'])
                        <div class="mt-0.5 text-xs text-red-600 dark:text-red-400">Percobaan terakhir gagal: {{ $p['simas_error'] }}</div>
                    @endif
                </dd>
            </dl>
        @endif
    </x-nawasara-ui::page.card>
</div>

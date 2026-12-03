<div>
    <x-nawasara-ui::page.card>
        <h3 class="mb-3 text-sm font-semibold text-neutral-800 dark:text-neutral-100">Keanggotaan OPD &amp; aset</h3>

        @if (! $d['user'])
            <p class="text-sm text-neutral-600 dark:text-neutral-300">
                Keanggotaan OPD dan aset melekat pada akun Nawasara. Pegawai ini belum pernah masuk, jadi keduanya belum ada.
            </p>
        @else
            <div class="grid grid-cols-1 gap-6 text-sm lg:grid-cols-2">
                <section class="space-y-2">
                    <h4 class="text-xs font-semibold uppercase tracking-wide text-neutral-500 dark:text-neutral-400">Keanggotaan OPD</h4>
                    @if ($d['membership'])
                        <p class="text-neutral-800 dark:text-neutral-100">
                            {{ $d['membership']->opd?->name ?? '-' }}
                            @unless ($d['membership']->aktif)
                                <x-nawasara-ui::badge color="neutral">Nonaktif</x-nawasara-ui::badge>
                            @endunless
                        </p>
                        @if ($d['moves']->isNotEmpty())
                            <ul class="space-y-1 text-xs text-neutral-600 dark:text-neutral-300">
                                @foreach ($d['moves'] as $move)
                                    <li>
                                        {{ $move->created_at?->timezone('Asia/Jakarta')->format('d M Y H:i') }}:
                                        @if (empty($move->properties['dari']))
                                            menjadi anggota {{ $move->properties['ke'] ?? '-' }}
                                        @else
                                            dipindah dari {{ $move->properties['dari'] }} ke {{ $move->properties['ke'] ?? '-' }}
                                        @endif
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    @else
                        <p class="text-neutral-600 dark:text-neutral-300">Belum menjadi anggota OPD mana pun.</p>
                    @endif
                </section>

                <section class="space-y-2">
                    <h4 class="text-xs font-semibold uppercase tracking-wide text-neutral-500 dark:text-neutral-400">Aset yang dipegang</h4>
                    @forelse ($d['assets'] as $asset)
                        <div class="flex items-start justify-between gap-3 border-b border-gray-200 pb-1 last:border-0 dark:border-neutral-700">
                            <div>
                                <div class="text-neutral-800 dark:text-neutral-100">{{ $asset->identifier }}</div>
                                <div class="text-xs text-neutral-500 dark:text-neutral-400">
                                    {{ (int) $asset->pj_user_id === (int) $d['user']->id ? 'PIC utama' : 'PIC cadangan' }}
                                    · {{ $asset->opd?->name ?? 'tanpa OPD' }}
                                </div>
                            </div>
                            @if ($d['membership'] && $asset->opd_id && (int) $asset->opd_id !== (int) $d['membership']->opd_id)
                                <x-nawasara-ui::badge color="warning">Beda OPD</x-nawasara-ui::badge>
                            @endif
                        </div>
                    @empty
                        <p class="text-neutral-600 dark:text-neutral-300">Tidak memegang aset.</p>
                    @endforelse
                </section>
            </div>
        @endif
    </x-nawasara-ui::page.card>
</div>

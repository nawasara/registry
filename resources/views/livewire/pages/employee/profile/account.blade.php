<div>
    <x-nawasara-ui::page.card class="h-full">
        @php
            $wib = fn ($t) => $t ? $t->copy()->timezone('Asia/Jakarta')->format('d M Y H:i').' WIB' : '-';
            $dt = 'text-neutral-500 dark:text-neutral-400';
            $dd = 'sm:col-span-2 text-neutral-800 dark:text-neutral-100';
        @endphp

        <h3 class="mb-3 text-sm font-semibold text-neutral-800 dark:text-neutral-100">Akun</h3>

        @if ($a)
            <dl class="grid grid-cols-1 gap-x-4 gap-y-2 text-sm sm:grid-cols-3">
                @if ($withContact)
                    <dt class="{{ $dt }}">Email</dt>
                    <dd class="{{ $dd }} break-all">
                        {{ $a['email'] ?? '-' }}
                        @if ($a['email'] && $a['has_sso'] && ! $a['email_verified'])
                            <x-nawasara-ui::badge color="warning">Belum diverifikasi</x-nawasara-ui::badge>
                        @endif
                    </dd>
                    <dt class="{{ $dt }}">WhatsApp</dt>
                    <dd class="{{ $dd }}">{{ $a['whatsapp'] ?? '-' }}</dd>
                @endif

                <dt class="{{ $dt }}">Akun SSO</dt>
                <dd class="{{ $dd }}">
                    @if (! $a['has_sso'])
                        <x-nawasara-ui::badge color="neutral">Tidak ada</x-nawasara-ui::badge>
                    @elseif ($a['sso_enabled'])
                        <x-nawasara-ui::badge color="success">Aktif</x-nawasara-ui::badge>
                    @else
                        <x-nawasara-ui::badge color="danger">Nonaktif</x-nawasara-ui::badge>
                    @endif
                </dd>

                @if ($a['has_sso'])
                    <dt class="{{ $dt }}">Verifikasi dua langkah</dt>
                    <dd class="{{ $dd }}">{{ $a['totp'] ? 'Aktif (OTP)' : 'Belum' }}</dd>
                    @if ($a['required_actions'])
                        <dt class="{{ $dt }}">Tindakan tertunda</dt>
                        <dd class="{{ $dd }}">{{ implode(', ', $a['required_actions']) }}</dd>
                    @endif
                    <dt class="{{ $dt }}">Akun dibuat</dt>
                    <dd class="{{ $dd }}">{{ $wib($a['sso_created_at']) }}</dd>
                @endif

                <dt class="{{ $dt }}">Akun Nawasara</dt>
                <dd class="{{ $dd }}">
                    @if ($a['has_panel'])
                        <x-nawasara-ui::badge color="success">Ada</x-nawasara-ui::badge>
                        @if ($a['roles'])
                            <div class="mt-1 flex flex-wrap gap-1">
                                @foreach ($a['roles'] as $role)
                                    <x-nawasara-ui::badge color="info">{{ $role }}</x-nawasara-ui::badge>
                                @endforeach
                            </div>
                        @endif
                    @else
                        <span class="text-neutral-600 dark:text-neutral-300">Belum pernah masuk panel Nawasara.</span>
                    @endif
                </dd>
            </dl>

            @unless ($withContact)
                <p class="mt-3 text-xs text-neutral-500 dark:text-neutral-400">Email dan WhatsApp hanya terlihat oleh pemegang izin kontak pegawai.</p>
            @endunless
        @endif
    </x-nawasara-ui::page.card>
</div>

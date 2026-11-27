<?php

namespace Nawasara\Registry\Services;

use DateTimeInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Nawasara\Keycloak\Models\KeycloakUser;
use Nawasara\Registry\Exceptions\SimasHebatException;
use Nawasara\Registry\Models\SimasProfile;

/**
 * Melengkapi data SIMAS untuk SEMUA ASN, pelan-pelan.
 *
 * SIMAS Hebat tidak punya endpoint daftar: ia hanya menjawab satu NIP per
 * panggilan, dan firewall-nya memblokir IP pemanggil secara total begitu
 * merasa dibanjiri. Karena itu direktori ini diisi SATU NIP per menit
 * (11.832 akun ≈ 8 hari), dengan tiga pengaman:
 *
 *  1. **Salin dulu, panggil belakangan.** Akun yang sudah punya atribut
 *     simas_* di Keycloak (diisi authenticator saat login) disalin tanpa
 *     memanggil SIMAS sama sekali. Jatah panggilan hanya untuk yang belum.
 *  2. **Berhenti total saat diblokir.** IP prod (103.109.206.55) adalah IP
 *     yang sama yang dipakai authenticator Keycloak dan pencarian NIP saat
 *     menetapkan PIC. Blokir akibat job ini akan mematikan keduanya. Jadi
 *     halaman blokir menghentikan job ini 24 jam (bawaan), dan ikut menyalakan
 *     penanda blokir bersama yang dihormati semua pemanggil lain.
 *  3. **Tanpa retry.** Kegagalan dicatat pada barisnya lalu dicoba lagi
 *     giliran berikutnya, bukan diulang di tempat.
 *
 * Yang SENGAJA tidak dilakukan: memindah keanggotaan OPD atau menyentuh
 * `nawasara_registry_employees`. Itu tetap urusan EmployeeSyncService saat
 * pegawai sendiri login, supaya job latar tidak pernah mengubah akses siapa pun.
 */
class SimasDirectory
{
    /** Job lambat berhenti sementara; terpisah dari penanda blokir bersama. */
    public const PAUSE_CACHE_KEY = 'nawasara-registry:simas-slow-paused';

    private const ERROR_STREAK_KEY = 'nawasara-registry:simas-slow-error-streak';

    /** Satu panggilan SIMAS per jendela every_minutes, berapa pun job yang mengantre. */
    private const CALL_SLOT_KEY = 'nawasara-registry:simas-slow-call-slot';

    /** Batas kandidat yang ditelusuri per putaran untuk mencari yang perlu dipanggil. */
    private const SCAN_LIMIT = 50;

    public function __construct(
        private ?SimasHebatClient $simas = null,
        private ?UnitKerjaMatcher $matcher = null,
    ) {
        $this->matcher ??= new UnitKerjaMatcher;
    }

    /**
     * Satu putaran job lambat.
     *
     * @return array{status: string, fetched: int, copied: int, not_found: int, errors: int}
     */
    public function runSlow(): array
    {
        $counts = ['status' => 'ok', 'fetched' => 0, 'copied' => 0, 'not_found' => 0, 'errors' => 0];

        if (! config('nawasara-registry.employee_sync.slow.enabled', true)) {
            return ['status' => 'disabled'] + $counts;
        }

        if (Cache::has(EmployeeSyncService::BLOCKED_CACHE_KEY) || Cache::has(self::PAUSE_CACHE_KEY)) {
            return ['status' => 'paused'] + $counts;
        }

        if (! $this->simas) {
            return ['status' => 'not_configured'] + $counts;
        }

        $budget = max(1, (int) config('nawasara-registry.employee_sync.slow.per_run', 1));
        $gap = max(0, (int) config('nawasara-registry.employee_sync.slow.gap_seconds', 3));
        $slotClaimed = false;

        foreach ($this->candidates(self::SCAN_LIMIT) as $kcUser) {
            if ($budget <= 0) {
                break;
            }

            $nip = (string) $kcUser->username;
            $profile = SimasProfile::where('nip', $nip)->first();

            if ($this->safeCopy($kcUser, $profile)) {
                $counts['copied']++;

                continue;
            }

            // Jatah waktu dihitung di sini, bukan di penjadwal. Penjadwal hanya
            // MENGANTREKAN job; bila worker sempat sibuk 20 menit, 20 job
            // menumpuk lalu berjalan beruntun dalam hitungan detik, atau
            // sejajar bila worker lebih dari satu. Tanpa penjaga ini, itulah
            // ledakan panggilan yang hendak dihindari seluruh desain ini.
            if (! $slotClaimed) {
                if (! static::claimCallSlot()) {
                    $counts['status'] = 'throttled';

                    break;
                }
                $slotClaimed = true;
            }

            if ($counts['fetched'] + $counts['not_found'] + $counts['errors'] > 0 && $gap > 0) {
                sleep($gap);
            }

            $budget--;
            $outcome = $this->fetchOne($nip);

            if ($outcome === 'blocked' || $outcome === 'stopped') {
                $counts['status'] = $outcome;
                if ($outcome === 'stopped') {
                    $counts['errors']++;
                }

                break;
            }

            $counts[$outcome]++;
        }

        if ($counts['fetched'] > 0 || $counts['not_found'] > 0) {
            Cache::forget(self::ERROR_STREAK_KEY);
        }

        return $counts;
    }

    /**
     * "Perbarui dari SIMAS" untuk satu NIP di tab Direktori SIMAS.
     *
     * Tidak memindah keanggotaan siapa pun (beda dari EmployeeSyncService);
     * hanya menulis direktori. Menghormati penanda blokir bersama, dan halaman
     * blokir menyalakannya, sama seperti jalur lain.
     *
     * @return array{status: string, message: string}
     */
    public function refreshOne(string $nip, string $source = EmployeeSyncService::SOURCE_MANUAL): array
    {
        // Jeda karena blokir berlaku juga untuk tombol manual: mengetuk lagi
        // dari IP yang sama hanya memperpanjang blokirnya.
        if (Cache::has(EmployeeSyncService::BLOCKED_CACHE_KEY) || Cache::get(self::PAUSE_CACHE_KEY) === 'simas_blocked') {
            return ['status' => 'blocked', 'message' => 'SIMAS Hebat sedang memblokir Nawasara. Coba lagi nanti; pelengkapan otomatis juga sedang berhenti.'];
        }

        if (! $this->simas) {
            return ['status' => 'not_configured', 'message' => 'Kredensial SIMAS Hebat belum diatur di Vault.'];
        }

        try {
            $data = $this->simas->pegawai($nip);
        } catch (SimasHebatException $e) {
            if ($e->errorCode === 'simas_not_found') {
                $this->record($nip, SimasProfile::STATUS_NOT_FOUND, null, $source);

                return ['status' => 'not_found', 'message' => 'NIP ini tidak ditemukan di SIMAS Hebat.'];
            }

            if ($e->errorCode === 'simas_blocked') {
                // Sama seperti job lambat: jalur lain menahan diri 1 jam, job
                // lambat berhenti pause_hours_on_block jam.
                Cache::put(EmployeeSyncService::BLOCKED_CACHE_KEY, true, now()->addHour());
                Cache::put(self::PAUSE_CACHE_KEY, 'simas_blocked', now()->addHours(static::pauseHoursFor('simas_blocked')));
            } else {
                $this->record($nip, SimasProfile::STATUS_ERROR, null, $source, null, $e->getMessage());
            }

            Log::warning('[registry] simas directory manual refresh failed', ['code' => $e->errorCode]);

            return ['status' => 'error', 'message' => 'Gagal: '.$e->getMessage()];
        }

        $profile = $this->record($nip, SimasProfile::STATUS_OK, $data, $source);

        return [
            'status' => 'ok',
            'message' => $profile->simas_opd_id
                ? 'Data diperbarui dari SIMAS Hebat.'
                : 'Data diperbarui, tetapi OPD "'.($profile->skpd ?? '-').'" belum dikenal Registry.',
        ];
    }

    /**
     * Salin semua akun yang atribut simas_*-nya di Keycloak lebih baru daripada
     * baris direktori. Tidak memanggil SIMAS. Dijalankan tiap jam, sesudah
     * mirror Keycloak (`nawasara-keycloak:sync`, menit 0) diperbarui.
     *
     * @return array{scanned: int, copied: int}
     */
    public function copyAllFromKeycloak(): array
    {
        $scanned = 0;
        $copied = 0;

        $this->asnQuery()
            ->where('nawasara_keycloak_users.attributes', 'like', '%simas_synced_at%')
            ->chunkById(500, function ($rows) use (&$scanned, &$copied) {
                $profiles = SimasProfile::whereIn('nip', $rows->pluck('username'))->get()->keyBy('nip');

                foreach ($rows as $kcUser) {
                    $scanned++;
                    if ($this->safeCopy($kcUser, $profiles->get($kcUser->username))) {
                        $copied++;
                    }
                }
            }, 'nawasara_keycloak_users.id', 'id');

        return ['scanned' => $scanned, 'copied' => $copied];
    }

    /**
     * Tulis hasil SIMAS untuk satu NIP. Dipakai juga oleh EmployeeSyncService
     * supaya login, tombol manual, dan penetapan PIC ikut melengkapi direktori.
     *
     * @param  array<string, mixed>|null  $data  jawaban SimasHebatClient::parse(), null bila tidak ada data baru
     */
    public function record(string $nip, string $status, ?array $data, string $source, ?DateTimeInterface $syncedAt = null, ?string $error = null): SimasProfile
    {
        $profile = SimasProfile::firstOrNew(['nip' => $nip]);
        $now = now();

        if ($status === SimasProfile::STATUS_OK && $data !== null) {
            $match = $this->matcher->matchSimas($data);

            // Dipotong ke panjang kolom. Satu nama unit SIMAS yang kepanjangan
            // tidak boleh menggagalkan penyimpanan; baris yang gagal disimpan
            // tetap terlihat "belum dicoba" dan dipanggil ulang tiap menit.
            $profile->fill([
                'nama' => static::clip($data['nama_lengkap'] ?? null, 255),
                'nama_jabatan' => static::clip($data['nama_jabatan'] ?? null, 255),
                'jenis_jabatan' => static::clip($data['jenis_jabatan'] ?? null, 64),
                'jenis_kepegawaian' => static::clip($data['jenis_kepegawaian'] ?? null, 32),
                'skpd' => static::clip($data['skpd'] ?? null, 255),
                'unit' => static::clip($data['unit'] ?? null, 255),
                'simas_opd_id' => $match['opd']?->id,
                'status' => SimasProfile::STATUS_OK,
                'error' => null,
                'synced_at' => $syncedAt ?? $now,
            ]);
        } else {
            // Data lama dipertahankan. Galat sesaat pada pegawai yang datanya
            // sudah ada tidak boleh menghapus jabatannya dari layar.
            $profile->status = static::statusAfterFailure($profile->exists ? $profile->status : null, $status);
            $profile->error = $error ? mb_substr($error, 0, 250) : null;
        }

        $profile->source = $source;
        $profile->checked_at = $now;
        $profile->save();

        return $profile;
    }

    /**
     * Status baris setelah percobaan yang tidak menghasilkan data.
     *
     * "Tidak ditemukan" selalu ditulis: SIMAS sendiri yang menyatakannya
     * (pensiun, berhenti). Galat lain TIDAK menimpa `ok`, karena itu soal
     * jaringan atau sumber, bukan soal pegawainya.
     */
    public static function statusAfterFailure(?string $current, string $attempt): string
    {
        if ($attempt === SimasProfile::STATUS_NOT_FOUND) {
            return SimasProfile::STATUS_NOT_FOUND;
        }

        return $current ?? SimasProfile::STATUS_ERROR;
    }

    /**
     * Apakah data Keycloak layak disalin menggantikan baris direktori.
     *
     * Disalin bila baris belum ada, atau Keycloak lebih baru daripada percobaan
     * terakhir kita. Dibandingkan per detik: Keycloak mengirim nanodetik,
     * database menyimpan detik utuh, dan tanpa pembulatan setiap putaran akan
     * menyalin ulang data yang sama.
     */
    public static function keycloakIsNewer(?Carbon $keycloakSyncedAt, ?Carbon $profileCheckedAt): bool
    {
        if ($keycloakSyncedAt === null) {
            return false;
        }

        if ($profileCheckedAt === null) {
            return true;
        }

        return $keycloakSyncedAt->copy()->startOfSecond()->gt($profileCheckedAt->copy()->startOfSecond());
    }

    /**
     * Berapa lama job berhenti setelah galat tertentu, dalam jam. Null berarti
     * lanjut ke NIP berikutnya pada putaran berikutnya.
     */
    public static function pauseHoursFor(string $errorCode): ?int
    {
        return match ($errorCode) {
            'simas_blocked' => max(1, (int) config('nawasara-registry.employee_sync.slow.pause_hours_on_block', 24)),
            'simas_auth_failed', 'simas_not_configured' => 6,
            // Bagi IP pemanggil ini, "tak terjangkau" adalah wujud blokir total
            // yang paling mungkin: firewall yang membuang paket, bukan menjawab
            // halaman blokir. Diperlakukan sebagai NIP gagal biasa, job akan
            // terus mengetuk tiap menit di IP yang sama dengan Keycloak.
            'simas_unreachable' => 1,
            default => null,
        };
    }

    /**
     * Cakupan direktori, untuk dipantau.
     *
     * @return array{asn: int, ok: int, not_found: int, error: int, pending: int, paused: bool}
     */
    public function coverage(): array
    {
        $asn = $this->asnQuery()->count();

        // Hanya baris milik akun ASN aktif. Direktori juga memuat NIP dari jalur
        // login/PIC dan akun yang sudah dinonaktifkan; menghitungnya membuat
        // "pending" terlalu kecil dan persen ok terlalu besar.
        $byStatus = $this->asnQuery()
            ->join('nawasara_registry_simas_profiles as p', 'p.nip', '=', 'nawasara_keycloak_users.username')
            ->select('p.status', DB::raw('count(*) as n'))
            ->groupBy('p.status')
            ->pluck('n', 'status');

        $done = (int) $byStatus->sum();

        return [
            'asn' => $asn,
            'ok' => (int) ($byStatus[SimasProfile::STATUS_OK] ?? 0),
            'not_found' => (int) ($byStatus[SimasProfile::STATUS_NOT_FOUND] ?? 0),
            'error' => (int) ($byStatus[SimasProfile::STATUS_ERROR] ?? 0),
            'pending' => max(0, $asn - $done),
            'paused' => Cache::has(self::PAUSE_CACHE_KEY) || Cache::has(EmployeeSyncService::BLOCKED_CACHE_KEY),
        ];
    }

    /**
     * Antrean: yang belum pernah dicoba lebih dulu, lalu yang paling lama
     * tidak diperiksa. Galat dicoba lagi lebih cepat daripada data yang sudah
     * benar, tetapi tidak dalam putaran yang sama.
     *
     * @return \Illuminate\Support\Collection<int, KeycloakUser>
     */
    protected function candidates(int $limit)
    {
        $okBefore = now()->subDays(max(1, (int) config('nawasara-registry.employee_sync.slow.refresh_days', 30)));
        $errorBefore = now()->subHours(max(1, (int) config('nawasara-registry.employee_sync.slow.error_retry_hours', 24)));

        return $this->asnQuery()
            ->leftJoin('nawasara_registry_simas_profiles as p', 'p.nip', '=', 'nawasara_keycloak_users.username')
            ->where(function ($q) use ($okBefore, $errorBefore) {
                $q->whereNull('p.id')
                    ->orWhere(fn ($q) => $q->where('p.status', SimasProfile::STATUS_ERROR)->where('p.checked_at', '<', $errorBefore))
                    // Data ok yang penyegarannya gagal: datanya tetap tampil,
                    // tetapi dicoba lagi setelah error_retry_hours, bukan
                    // menunggu refresh_days berikutnya.
                    ->orWhere(fn ($q) => $q->where('p.status', SimasProfile::STATUS_OK)->whereNotNull('p.error')->where('p.checked_at', '<', $errorBefore))
                    ->orWhere(fn ($q) => $q->whereIn('p.status', [SimasProfile::STATUS_OK, SimasProfile::STATUS_NOT_FOUND])->where('p.checked_at', '<', $okBefore));
            })
            ->orderByRaw('p.id IS NULL DESC')
            ->orderBy('p.checked_at')
            ->orderBy('nawasara_keycloak_users.id')
            ->limit($limit)
            ->select('nawasara_keycloak_users.*')
            ->get();
    }

    /** Akun ASN aktif di direktori Keycloak: username = NIP 18 digit. */
    public function asnQuery()
    {
        return KeycloakUser::query()
            ->where('nawasara_keycloak_users.enabled', true)
            ->whereRaw('LENGTH(nawasara_keycloak_users.username) = 18')
            ->whereRaw("nawasara_keycloak_users.username REGEXP '^[0-9]{18}$'");
    }

    protected function copyFromKeycloak(KeycloakUser $kcUser, ?SimasProfile $profile): bool
    {
        $status = $kcUser->attributeValue('simas_status');
        $syncedAt = SsoLoginImporter::parseTime($kcUser->attributeValue('simas_synced_at'));

        if (! in_array($status, [SimasProfile::STATUS_OK, SimasProfile::STATUS_NOT_FOUND], true)
            || ! static::keycloakIsNewer($syncedAt, $profile?->checked_at)) {
            return false;
        }

        $nip = (string) $kcUser->username;

        if ($status === SimasProfile::STATUS_NOT_FOUND) {
            $this->record($nip, SimasProfile::STATUS_NOT_FOUND, null, EmployeeSyncService::SOURCE_SSO);

            return true;
        }

        $skpd = $kcUser->attributeValue('simas_skpd');
        $unit = $kcUser->attributeValue('simas_unit');

        $this->record($nip, SimasProfile::STATUS_OK, [
            'nama_lengkap' => $kcUser->attributeValue('simas_nama'),
            'nama_jabatan' => $kcUser->attributeValue('simas_jabatan'),
            'jenis_jabatan' => $kcUser->attributeValue('simas_jenis_jabatan'),
            'jenis_kepegawaian' => $kcUser->attributeValue('simas_jenis_kepegawaian'),
            'skpd' => $skpd,
            'unit' => $unit,
            'unit_kerja' => trim(($skpd ?? '').' '.($unit ?? '')) ?: null,
        ], EmployeeSyncService::SOURCE_SSO, $syncedAt);

        return true;
    }

    /** @return 'fetched'|'not_found'|'errors'|'blocked'|'stopped' */
    protected function fetchOne(string $nip): string
    {
        try {
            $data = $this->simas->pegawai($nip);
        } catch (SimasHebatException $e) {
            if ($e->errorCode === 'simas_not_found') {
                $this->safeRecord($nip, SimasProfile::STATUS_NOT_FOUND, null);

                return 'not_found';
            }

            $pause = static::pauseHoursFor($e->errorCode);

            if ($pause !== null) {
                if ($e->errorCode === 'simas_blocked') {
                    // Penanda bersama: login, tombol manual, dan pencarian PIC
                    // ikut menahan diri, dengan jangka yang sama seperti
                    // EmployeeSyncService. Job ini sendiri menahan diri lebih lama.
                    Cache::put(EmployeeSyncService::BLOCKED_CACHE_KEY, true, now()->addHour());
                }

                Cache::put(self::PAUSE_CACHE_KEY, $e->errorCode, now()->addHours($pause));
                Log::warning('[registry] simas slow sync paused', ['code' => $e->errorCode, 'hours' => $pause, 'nip' => $nip]);

                return $e->errorCode === 'simas_blocked' ? 'blocked' : 'stopped';
            }

            $this->safeRecord($nip, SimasProfile::STATUS_ERROR, null, $e->getMessage());

            // add() dulu: pada cache database (dipakai prod), increment atas
            // kunci yang belum ada memulangkan false, sehingga hitungannya
            // selalu 0 dan jeda ini tidak pernah menyala. TTL supaya galat yang
            // tersebar berhari-hari tidak terkumpul menjadi jeda.
            Cache::add(self::ERROR_STREAK_KEY, 0, now()->addHours(6));
            $streak = (int) Cache::increment(self::ERROR_STREAK_KEY);
            if ($streak >= 3) {
                Cache::put(self::PAUSE_CACHE_KEY, $e->errorCode, now()->addHour());
                Cache::forget(self::ERROR_STREAK_KEY);
                Log::warning('[registry] simas slow sync paused after repeated errors', ['code' => $e->errorCode, 'hours' => 1]);

                return 'stopped';
            }

            Log::info('[registry] simas slow sync error', ['code' => $e->errorCode, 'nip' => $nip]);

            return 'errors';
        }

        if (! $this->safeRecord($nip, SimasProfile::STATUS_OK, $data)) {
            return 'errors';
        }

        return 'fetched';
    }

    /**
     * Tulis hasil job lambat tanpa pernah melempar.
     *
     * Bila penyimpanan gagal, NIP itu akan tetap tampak belum pernah dicoba,
     * tetap di kepala antrean, dan SIMAS ditanya ulang tiap menit selamanya.
     * Jadi kegagalan menulis data jatuh ke baris `error` minimal, yang
     * menggeser NIP itu ke belakang antrean.
     */
    protected function safeRecord(string $nip, string $status, ?array $data, ?string $error = null): bool
    {
        try {
            $this->record($nip, $status, $data, 'slow', null, $error);

            return true;
        } catch (\Throwable $e) {
            Log::warning('[registry] simas directory write failed', ['nip' => $nip, 'status' => $status, 'error' => $e->getMessage()]);
        }

        try {
            $this->record($nip, SimasProfile::STATUS_ERROR, null, 'slow', null, 'Gagal menyimpan: '.$e->getMessage());
        } catch (\Throwable $e2) {
            Log::error('[registry] simas directory fallback write failed', ['nip' => $nip, 'error' => $e2->getMessage()]);
        }

        return false;
    }

    /** Salin dari Keycloak tanpa melempar; satu baris rusak tidak menghentikan salinan per jam. */
    protected function safeCopy(KeycloakUser $kcUser, ?SimasProfile $profile): bool
    {
        try {
            return $this->copyFromKeycloak($kcUser, $profile);
        } catch (\Throwable $e) {
            Log::warning('[registry] simas copy from keycloak failed for one user', ['nip' => $kcUser->username, 'error' => $e->getMessage()]);

            return false;
        }
    }

    /**
     * Klaim jatah satu panggilan SIMAS untuk jendela every_minutes ini.
     *
     * Cache::add atomik di semua store yang dipakai, jadi job yang menumpuk
     * atau worker yang sejajar tidak dapat memanggil dua kali dalam satu
     * jendela.
     */
    public static function claimCallSlot(): bool
    {
        $every = max(1, min(59, (int) config('nawasara-registry.employee_sync.slow.every_minutes', 1)));

        return Cache::add(self::CALL_SLOT_KEY, true, now()->addSeconds(max(30, $every * 60 - 5)));
    }

    /** Potong teks ke panjang kolom; string kosong menjadi null. */
    public static function clip(?string $value, int $max): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim($value);

        return $value === '' ? null : mb_substr($value, 0, $max);
    }
}

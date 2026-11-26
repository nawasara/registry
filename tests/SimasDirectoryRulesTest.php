<?php

declare(strict_types=1);

namespace Nawasara\Registry\Tests;

use Illuminate\Support\Carbon;
use Nawasara\Registry\Models\SimasProfile;
use Nawasara\Registry\Services\SimasDirectory;
use PHPUnit\Framework\TestCase;

/**
 * Aturan direktori SIMAS seluruh ASN yang salahnya tidak menghasilkan galat:
 * jabatan yang diam-diam hilang dari layar, atau jatah panggilan SIMAS yang
 * habis untuk data yang sebenarnya sudah ada.
 */
class SimasDirectoryRulesTest extends TestCase
{
    /**
     * Galat jaringan TIDAK boleh menghapus status `ok`.
     *
     * Pegawai yang jabatannya sudah tercatat akan hilang dari daftar pemeriksa
     * hanya karena SIMAS sempat tidak terjangkau saat gilirannya disegarkan.
     */
    public function test_galat_sesaat_tidak_menimpa_ok(): void
    {
        $this->assertSame(SimasProfile::STATUS_OK, SimasDirectory::statusAfterFailure(SimasProfile::STATUS_OK, SimasProfile::STATUS_ERROR));
        $this->assertSame(SimasProfile::STATUS_ERROR, SimasDirectory::statusAfterFailure(null, SimasProfile::STATUS_ERROR), 'Belum pernah ada data.');
    }

    /** "Tidak ditemukan" dinyatakan SIMAS sendiri (pensiun, berhenti), jadi selalu ditulis. */
    public function test_tidak_ditemukan_selalu_ditulis(): void
    {
        $this->assertSame(SimasProfile::STATUS_NOT_FOUND, SimasDirectory::statusAfterFailure(SimasProfile::STATUS_OK, SimasProfile::STATUS_NOT_FOUND));
        $this->assertSame(SimasProfile::STATUS_NOT_FOUND, SimasDirectory::statusAfterFailure(null, SimasProfile::STATUS_NOT_FOUND));
    }

    /** Data Keycloak dipakai bila lebih baru; tanpa baris, selalu disalin. */
    public function test_salin_dari_keycloak_bila_lebih_baru(): void
    {
        $kc = Carbon::parse('2026-11-20 10:00:00', 'UTC');

        $this->assertTrue(SimasDirectory::keycloakIsNewer($kc, null), 'Belum ada baris.');
        $this->assertTrue(SimasDirectory::keycloakIsNewer($kc, $kc->copy()->subDay()));
        $this->assertFalse(SimasDirectory::keycloakIsNewer($kc, $kc->copy()->addMinute()), 'Kita lebih baru.');
        $this->assertFalse(SimasDirectory::keycloakIsNewer(null, null), 'Keycloak belum pernah bertanya ke SIMAS.');
    }

    /**
     * Dibandingkan per DETIK.
     *
     * Keycloak mengirim nanodetik, database menyimpan detik utuh. Tanpa
     * pembulatan, data yang sama terlihat "lebih baru" di setiap putaran dan
     * disalin ulang selamanya.
     */
    public function test_pecahan_detik_tidak_dianggap_lebih_baru(): void
    {
        $kc = Carbon::parse('2026-11-20 10:00:00.987654', 'UTC');
        $db = Carbon::parse('2026-11-20 10:00:00', 'UTC');

        $this->assertFalse(SimasDirectory::keycloakIsNewer($kc, $db));
    }

    /**
     * Hanya blokir dan kredensial yang menghentikan job.
     *
     * NIP yang gagal sendiri (timeout, jawaban aneh) cukup dicatat lalu dilewati;
     * menghentikan seluruh job karena satu NIP membuat direktori tidak pernah
     * selesai.
     */
    public function test_hanya_galat_sistemik_yang_menghentikan_job(): void
    {
        $this->assertSame(6, SimasDirectory::pauseHoursFor('simas_auth_failed'));
        $this->assertSame(6, SimasDirectory::pauseHoursFor('simas_not_configured'));
        $this->assertNull(SimasDirectory::pauseHoursFor('simas_unexpected_shape'));
        $this->assertNull(SimasDirectory::pauseHoursFor('simas_error'));
    }

    /**
     * ⚠️ "Tak terjangkau" MENGHENTIKAN job.
     *
     * Firewall yang membuang paket menghasilkan timeout, bukan halaman blokir.
     * Bila dianggap NIP gagal biasa, job terus mengetuk tiap menit di IP yang
     * sama dengan authenticator Keycloak.
     */
    public function test_tak_terjangkau_dianggap_kemungkinan_blokir(): void
    {
        $this->assertSame(1, SimasDirectory::pauseHoursFor('simas_unreachable'));
    }

    /** Nilai SIMAS dipotong ke panjang kolom, bukan menggagalkan penyimpanan. */
    public function test_nilai_dipotong_ke_panjang_kolom(): void
    {
        $this->assertSame(64, mb_strlen(SimasDirectory::clip(str_repeat('é', 300), 64)));
        $this->assertNull(SimasDirectory::clip('   ', 255));
        $this->assertNull(SimasDirectory::clip(null, 255));
        $this->assertSame('PNS', SimasDirectory::clip(' PNS ', 32));
    }
}

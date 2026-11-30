<?php

namespace Nawasara\Registry\Tests;

use Carbon\Carbon;
use Nawasara\Registry\Http\Api\Staff\MeController;
use Nawasara\Registry\Http\Api\Staff\OpdController;
use Nawasara\Registry\Models\Opd;
use Nawasara\Registry\Models\SimasProfile;
use Nawasara\Registry\Services\OpdEmployeeDirectory;
use Nawasara\Registry\Services\SimasSnapshot;
use PHPUnit\Framework\TestCase;

/**
 * Endpoint panel pegawai /staff/registry: yang diuji adalah hal yang salahnya
 * tidak menghasilkan galat, yaitu kolom yang bocor dan sumber SIMAS yang basi.
 */
class StaffPanelEndpointsTest extends TestCase
{
    private const NIP = '198001012005011001';

    private function profile(): SimasProfile
    {
        $p = new SimasProfile;
        // forceFill tanpa tanggal: atribut tanggal butuh koneksi DB untuk formatnya.
        $p->forceFill([
            'nip' => self::NIP,
            'nama' => 'NAMA PEGAWAI',
            'nama_jabatan' => 'Kepala Bidang Bina Marga',
            'jenis_jabatan' => 'Jabatan Struktural',
            'jenis_kepegawaian' => 'PNS',
            'skpd' => 'DINAS UJI',
            'unit' => 'BIDANG BINA MARGA',
            'status' => 'ok',
            'error' => 'rahasia internal',
            'source' => 'slow',
        ]);

        return $p;
    }

    public function test_baris_pegawai_hanya_kolom_dasar(): void
    {
        $out = OpdEmployeeDirectory::present($this->profile());

        $this->assertSame(['nip', 'name', 'jabatan', 'jenis_jabatan', 'is_struktural', 'unit', 'synced_at'], array_keys($out));
        $this->assertTrue($out['is_struktural']);
        $this->assertArrayNotHasKey('error', $out);
        $this->assertArrayNotHasKey('skpd', $out);
    }

    public function test_struktural_dikenali_apa_pun_ejaannya(): void
    {
        $this->assertTrue(OpdEmployeeDirectory::isStruktural('STRUKTURAL'));
        $this->assertFalse(OpdEmployeeDirectory::isStruktural('Jabatan Fungsional'));
        $this->assertFalse(OpdEmployeeDirectory::isStruktural(null));
    }

    public function test_opd_tanpa_alamat_dan_kontak(): void
    {
        $opd = new Opd;
        $opd->forceFill([
            'id' => 7, 'code' => 'DISKOMINFO', 'name' => 'Dinas Kominfo', 'parent_id' => null,
            'address' => 'Jl. Uji', 'phone' => '0352', 'email' => 'dinas@uji',
        ]);

        $this->assertSame(
            ['id' => 7, 'code' => 'DISKOMINFO', 'name' => 'Dinas Kominfo', 'parent_id' => null],
            OpdController::present($opd),
        );
    }

    public function test_me_tanpa_akun_tetap_utuh(): void
    {
        $out = MeController::present(['sub' => 'abc', 'preferred_username' => self::NIP], self::NIP, false, null, null);

        $this->assertSame(['sub', 'nip', 'name', 'email', 'has_account', 'opd', 'simas'], array_keys($out));
        $this->assertFalse($out['has_account']);
        $this->assertNull($out['opd']);
        $this->assertNull($out['simas']);
        // Tanpa nama di token dan tanpa SIMAS: jatuh ke username.
        $this->assertSame(self::NIP, $out['name']);
    }

    public function test_me_tidak_memuat_peran_atau_izin(): void
    {
        $out = MeController::present(
            ['sub' => 'abc', 'name' => 'Nama', 'roles' => ['developer']],
            self::NIP,
            true,
            ['id' => 7, 'code' => 'DISKOMINFO', 'name' => 'Dinas Kominfo'],
            ['nama' => 'NAMA', 'nama_jabatan' => 'Pranata', 'error' => 'x', 'synced_at' => null],
        );

        $this->assertArrayNotHasKey('roles', $out);
        $this->assertArrayNotHasKey('permissions', $out);
        $this->assertSame('Pranata', $out['simas']['jabatan']);
        $this->assertArrayNotHasKey('error', $out['simas']);
    }

    public function test_simas_yang_lebih_baru_menang(): void
    {
        $lama = ['nama' => 'DIREKTORI', '_at' => Carbon::parse('2026-11-01')];
        $baru = ['nama' => 'KEYCLOAK', '_at' => Carbon::parse('2026-11-29')];

        $this->assertSame('KEYCLOAK', SimasSnapshot::fresher($lama, $baru)['nama']);
        $this->assertSame('DIREKTORI', SimasSnapshot::fresher(
            ['nama' => 'DIREKTORI', '_at' => Carbon::parse('2026-11-29')],
            ['nama' => 'KEYCLOAK', '_at' => Carbon::parse('2026-11-01')],
        )['nama']);
        // Waktu Keycloak tak diketahui: direktori menang.
        $this->assertSame('DIREKTORI', SimasSnapshot::fresher($lama, ['nama' => 'KEYCLOAK', '_at' => null])['nama']);
        $this->assertSame('KEYCLOAK', SimasSnapshot::fresher(null, $baru)['nama']);
        $this->assertNull(SimasSnapshot::fresher(null, null));
    }

    public function test_nip_hanya_dari_username_18_digit(): void
    {
        $this->assertSame(self::NIP, SimasSnapshot::nipFromClaims(['preferred_username' => self::NIP]));
        $this->assertNull(SimasSnapshot::nipFromClaims(['preferred_username' => 'admin-uji']));
        $this->assertSame(self::NIP, SimasSnapshot::nipFromClaims(['preferred_username' => 'svc', 'nip' => self::NIP]));
        $this->assertNull(SimasSnapshot::nipFromClaims([]));
    }
}

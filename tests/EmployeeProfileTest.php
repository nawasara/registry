<?php

namespace Nawasara\Registry\Tests;

use Nawasara\Keycloak\Models\KeycloakUser;
use Nawasara\Registry\Models\Employee;
use Nawasara\Registry\Models\SimasProfile;
use Nawasara\Registry\Services\EmployeeProfile;
use PHPUnit\Framework\TestCase;

/**
 * Profil ASN: yang diuji adalah hal yang salahnya tidak menghasilkan galat,
 * yaitu kontak yang ikut terkirim tanpa izin, dan sumber yang tertukar.
 */
class EmployeeProfileTest extends TestCase
{
    private const NIP = '198001012005011001';

    private function keycloak(): KeycloakUser
    {
        $k = new KeycloakUser;
        $k->forceFill([
            'username' => self::NIP, 'email' => 'pegawai@contoh.test',
            'first_name' => 'NAMA', 'last_name' => 'KEYCLOAK',
            'enabled' => true, 'totp' => false, 'email_verified' => true,
            'attributes' => ['whatsapp_number' => ['6281200000000']],
            'required_actions' => [],
        ]);

        return $k;
    }

    public function test_tanpa_izin_kontak_email_dan_wa_tidak_dibawa(): void
    {
        $out = EmployeeProfile::account($this->keycloak(), null, false);

        $this->assertArrayNotHasKey('email', $out);
        $this->assertArrayNotHasKey('whatsapp', $out);
        $this->assertTrue($out['has_sso']);
        $this->assertFalse($out['has_panel']);
    }

    public function test_dengan_izin_kontak_dibawa(): void
    {
        $out = EmployeeProfile::account($this->keycloak(), null, true);

        $this->assertSame('pegawai@contoh.test', $out['email']);
        $this->assertSame('6281200000000', $out['whatsapp']);
    }

    public function test_simas_didahulukan_atas_employee(): void
    {
        $simas = new SimasProfile;
        $simas->forceFill(['nip' => self::NIP, 'nama' => 'DARI DIREKTORI', 'nama_jabatan' => 'Kabid', 'status' => 'ok']);
        $emp = new Employee;
        $emp->forceFill(['nip' => self::NIP, 'simas_nama' => 'DARI EMPLOYEE', 'nama_jabatan' => 'Lama']);

        $out = EmployeeProfile::identity(self::NIP, $simas, $emp, null, null);

        $this->assertSame('DARI DIREKTORI', $out['name']);
        $this->assertSame('Kabid', $out['jabatan']);
    }

    public function test_simas_tidak_ditemukan_jatuh_ke_employee_lalu_keycloak(): void
    {
        $simas = new SimasProfile;
        $simas->forceFill(['nip' => self::NIP, 'status' => 'not_found']);

        $this->assertSame('NAMA KEYCLOAK', EmployeeProfile::identity(self::NIP, $simas, null, $this->keycloak(), null)['name']);
        $this->assertSame('not_found', EmployeeProfile::identity(self::NIP, $simas, null, null, null)['simas_status']);
        // Tanpa nama di mana pun: NIP, bukan string kosong.
        $this->assertSame(self::NIP, EmployeeProfile::identity(self::NIP, null, null, null, null)['name']);
    }
}

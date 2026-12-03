<?php

namespace Nawasara\Registry\Tests;

use Nawasara\Keycloak\Models\KeycloakUser;
use PHPUnit\Framework\TestCase;

/**
 * Baris Direktori SIMAS adalah KeycloakUser dengan kolom pilihan.
 *
 * Ditulis setelah halaman Data Pegawai 500 di prod: kueri memberi alias
 * `username as nip`, tetapi KeycloakUser punya accessor getNipAttribute()
 * yang membaca kolom JSON `attributes`. Accessor menang atas alias, sehingga
 * `$row->nip` selalu null dan route() profil gagal "Missing parameter: nip".
 */
class DirectoryRowTest extends TestCase
{
    private const NIP = '198001012005011001';

    public function test_alias_nip_ditimpa_accessor_jadi_pakai_username(): void
    {
        $row = new KeycloakUser;
        // Bentuk baris hasil select: tanpa kolom `attributes`.
        $row->setRawAttributes(['kc_id' => 1, 'username' => self::NIP, 'nip' => self::NIP]);

        $this->assertNull($row->nip, 'accessor nip membaca attributes, bukan alias kolom');
        $this->assertSame(self::NIP, $row->username);
    }
}

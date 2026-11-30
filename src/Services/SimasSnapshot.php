<?php

namespace Nawasara\Registry\Services;

use Nawasara\Keycloak\Models\KeycloakUser;
use Nawasara\Registry\Models\SimasProfile;

/**
 * Data SIMAS terbaru untuk satu NIP: direktori (SimasProfile) atau atribut
 * Keycloak, mana yang lebih baru.
 *
 * Keduanya dibandingkan karena pegawai yang BARU login sudah punya data segar
 * di Keycloak (authenticator menulisnya saat login), sementara direktori baru
 * menyalinnya tiap jam. Hanya status `ok` yang dipakai: data galat tidak
 * ditampilkan sebagai jabatan seseorang.
 *
 * Informasi saja. Jangan dijadikan syarat akses: direktori belum lengkap
 * untuk semua ASN, dan syarat yang bergantung padanya menahan orang yang sah.
 */
class SimasSnapshot
{
    /**
     * @return array{nama: ?string, nama_jabatan: ?string, jenis_jabatan: ?string, jenis_kepegawaian: ?string, skpd: ?string, unit: ?string, synced_at: ?string}|null
     */
    public function forNip(string $nip, string $keycloakSub = ''): ?array
    {
        $profile = SimasProfile::where('nip', $nip)->where('status', SimasProfile::STATUS_OK)->first();

        $fromProfile = $profile ? [
            'nama' => $profile->nama,
            'nama_jabatan' => $profile->nama_jabatan,
            'jenis_jabatan' => $profile->jenis_jabatan,
            'jenis_kepegawaian' => $profile->jenis_kepegawaian,
            'skpd' => $profile->skpd,
            'unit' => $profile->unit,
            'synced_at' => $profile->synced_at?->toIso8601String(),
            '_at' => $profile->synced_at,
        ] : null;

        $kcUser = $keycloakSub !== '' ? KeycloakUser::where('user_id', $keycloakSub)->first() : null;
        $fromKeycloak = null;

        if ($kcUser && $kcUser->attributeValue('simas_status') === 'ok') {
            $at = SsoLoginImporter::parseTime($kcUser->attributeValue('simas_synced_at'));
            $fromKeycloak = [
                'nama' => $kcUser->attributeValue('simas_nama'),
                'nama_jabatan' => $kcUser->attributeValue('simas_jabatan'),
                'jenis_jabatan' => $kcUser->attributeValue('simas_jenis_jabatan'),
                'jenis_kepegawaian' => $kcUser->attributeValue('simas_jenis_kepegawaian'),
                'skpd' => $kcUser->attributeValue('simas_skpd'),
                'unit' => $kcUser->attributeValue('simas_unit'),
                'synced_at' => $at?->toIso8601String(),
                '_at' => $at,
            ];
        }

        $pick = static::fresher($fromProfile, $fromKeycloak);

        if ($pick !== null) {
            unset($pick['_at']);
        }

        return $pick;
    }

    /**
     * Yang lebih baru dari dua sumber; direktori menang bila waktu Keycloak
     * tidak diketahui. Fungsi murni supaya dapat diuji tanpa basis data.
     *
     * @param  array<string, mixed>|null  $fromProfile  dengan kunci `_at` (Carbon|null)
     * @param  array<string, mixed>|null  $fromKeycloak dengan kunci `_at` (Carbon|null)
     * @return array<string, mixed>|null
     */
    public static function fresher(?array $fromProfile, ?array $fromKeycloak): ?array
    {
        return match (true) {
            $fromProfile === null => $fromKeycloak,
            $fromKeycloak === null => $fromProfile,
            default => ($fromKeycloak['_at'] && (! $fromProfile['_at'] || $fromKeycloak['_at']->gt($fromProfile['_at'])))
                ? $fromKeycloak : $fromProfile,
        };
    }

    /**
     * NIP dari klaim token realm pegawai. Username realm pegawai ADALAH NIP;
     * selain 18 digit (akun layanan, akun uji) dianggap tidak punya NIP,
     * bukan ditebak.
     *
     * @param  array<string, mixed>  $claims
     */
    public static function nipFromClaims(array $claims): ?string
    {
        foreach ([$claims['preferred_username'] ?? null, $claims['nip'] ?? null] as $candidate) {
            if (is_string($candidate) && preg_match('/^\d{18}$/', $candidate) === 1) {
                return $candidate;
            }
        }

        return null;
    }
}

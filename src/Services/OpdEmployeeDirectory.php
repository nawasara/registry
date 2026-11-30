<?php

namespace Nawasara\Registry\Services;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Nawasara\Registry\Models\SimasProfile;

/**
 * Pegawai satu OPD menurut direktori SIMAS (SimasProfile), untuk dipilih.
 *
 * Satu tempat untuk query dan bentuk barisnya, supaya panel mana pun yang
 * menampilkan rekan satu OPD memakai urutan, pencarian, dan daftar kolom yang
 * sama. Dipakai `GET /staff/registry/opd/employees` dan oleh paket
 * aspirations, yang menambahkan kolom khas Lapor GO di controllernya sendiri.
 *
 * Sumbernya SimasProfile, bukan `users` atau atribut Keycloak: hanya direktori
 * SIMAS yang memuat ASN yang belum pernah login. Pegawai yang tidak muncul di
 * sini belum tersalin dari SIMAS, bukan tidak ada.
 */
class OpdEmployeeDirectory
{
    public const PER_PAGE = 25;

    public function paginate(int $opdId, string $q = '', int $perPage = self::PER_PAGE): LengthAwarePaginator
    {
        $q = trim($q);

        return SimasProfile::query()
            ->where('simas_opd_id', $opdId)
            ->where('status', SimasProfile::STATUS_OK)
            ->when($q !== '', function ($query) use ($q) {
                // % dan _ dari ketikan dicocokkan apa adanya, bukan sebagai pola.
                $term = '%'.addcslashes($q, '%_\\').'%';
                $query->where(fn ($w) => $w->where('nama', 'like', $term)
                    ->orWhere('nip', 'like', $term)
                    ->orWhere('nama_jabatan', 'like', $term)
                    ->orWhere('unit', 'like', $term));
            })
            // Jabatan struktural (Kabid, Kasi, Sekretaris) di atas: merekalah
            // yang paling sering dicari saat menunjuk atasan atau pemeriksa.
            ->orderByRaw("CASE WHEN jenis_jabatan LIKE '%truktural%' THEN 0 ELSE 1 END")
            ->orderBy('nama')
            // Nama kembar ada; tanpa pemecah seri, satu orang bisa muncul di
            // dua halaman dan orang lain tidak muncul di halaman mana pun.
            ->orderBy('nip')
            ->paginate($perPage);
    }

    /**
     * Satu baris, sebagai DAFTAR-IZIN: siapa dan di mana. Tidak ada NIK,
     * email, nomor telepon, atau kolom galat sinkronisasi; NIP ikut karena
     * itulah kunci untuk menunjuk seseorang.
     *
     * @return array<string, mixed>
     */
    public static function present(SimasProfile $p): array
    {
        return [
            'nip' => $p->nip,
            'name' => $p->nama,
            'jabatan' => $p->nama_jabatan,
            'jenis_jabatan' => $p->jenis_jabatan,
            'is_struktural' => static::isStruktural($p->jenis_jabatan),
            'unit' => $p->unit,
            'synced_at' => $p->synced_at?->toIso8601String(),
        ];
    }

    /** SIMAS menulis "Jabatan Struktural", "STRUKTURAL", dst.; tidak seragam. */
    public static function isStruktural(?string $jenisJabatan): bool
    {
        return $jenisJabatan !== null && stripos($jenisJabatan, 'struktural') !== false;
    }
}

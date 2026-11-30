<?php

namespace Nawasara\Registry\Http\Api\Staff;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Nawasara\Registry\Models\Opd;

/**
 * GET /api/v1/staff/registry/opds?q=   (api.staff)
 *
 * Daftar OPD untuk pilihan di panel pegawai (alihkan laporan, pilih tujuan).
 * Terbuka bagi setiap pegawai yang login: nama dan kode OPD bukan rahasia,
 * dan izin untuk BERTINDAK atas OPD lain diperiksa oleh endpoint aksinya,
 * bukan dengan menyembunyikan daftarnya.
 *
 * Tanpa paginasi, sama seperti `/staff/aspirations/opds` yang digantikannya,
 * karena dipakai sebagai isi dropdown. Daftar-izin: id, kode, nama, induk.
 * Alamat, telepon, dan email dinas tidak ikut; yang butuh itu memakai API
 * token `registry.opd.read`.
 */
class OpdController
{
    public function __invoke(Request $request): JsonResponse
    {
        $data = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
        ]);

        $q = trim((string) ($data['q'] ?? ''));

        $opds = Opd::query()
            ->when($q !== '', fn ($query) => $query->search($q))
            ->orderBy('name')
            ->orderBy('id')
            ->get(['id', 'code', 'name', 'parent_id']);

        return response()->json([
            'data' => $opds->map(fn (Opd $o) => static::present($o))->all(),
        ]);
    }

    /** @return array{id: int, code: ?string, name: string, parent_id: ?int} */
    public static function present(Opd $o): array
    {
        return [
            'id' => (int) $o->id,
            'code' => $o->code,
            'name' => (string) $o->name,
            // Sekolah adalah OPD dengan induk (dinas pendidikan).
            'parent_id' => $o->parent_id !== null ? (int) $o->parent_id : null,
        ];
    }
}

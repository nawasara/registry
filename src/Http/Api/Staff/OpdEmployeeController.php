<?php

namespace Nawasara\Registry\Http\Api\Staff;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Nawasara\Registry\Models\Opd;
use Nawasara\Registry\Models\SimasProfile;
use Nawasara\Registry\Services\OpdEmployeeDirectory;
use Nawasara\Registry\Support\MembershipResolver;

/**
 * GET /api/v1/staff/registry/opd/employees?q=&page=   (api.staff)
 *
 * Rekan satu OPD pemanggil, untuk setiap pegawai yang login ke panel.
 *
 * - **OPD pemanggil saja**, dari MembershipResolver tanpa peran istimewa,
 *   fail-closed: tanpa keanggotaan, daftar kosong dengan
 *   `meta.reason = not_linked_to_opd`. Admin lintas OPD pun hanya melihat
 *   OPD keanggotaannya di sini; endpoint ini bukan alat menelusuri seluruh
 *   direktori.
 * - **Kolom dasar saja** (OpdEmployeeDirectory::present). Status khas satu
 *   aplikasi (mis. petugas Lapor GO) tetap di paket aplikasinya.
 *
 * Dipindah dari `/staff/aspirations/opd/employees` (30 November 2026): daftar
 * pegawai tidak ada hubungannya dengan aspirasi, dan aplikasi lain tidak
 * semestinya bergantung pada paket aspirasi untuk mengetahui rekan kerja.
 */
class OpdEmployeeController
{
    public function __construct(
        protected MembershipResolver $memberships,
        protected OpdEmployeeDirectory $directory,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        $opdId = $this->memberships->opdIdFor($request->user());

        if ($opdId === null) {
            return response()->json(['data' => [], 'meta' => ['reason' => 'not_linked_to_opd']]);
        }

        $data = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $page = $this->directory->paginate($opdId, (string) ($data['q'] ?? ''));

        return response()->json([
            'data' => collect($page->items())
                ->map(fn (SimasProfile $p) => OpdEmployeeDirectory::present($p))
                ->all(),
            'meta' => [
                'opd' => Opd::whereKey($opdId)->value('name'),
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'total' => $page->total(),
            ],
        ]);
    }
}

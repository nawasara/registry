<?php

namespace Nawasara\Registry\Http\Api\Staff;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Nawasara\Registry\Models\Opd;
use Nawasara\Registry\Services\SimasSnapshot;
use Nawasara\Registry\Support\MembershipResolver;

/**
 * GET /api/v1/staff/registry/me   (api.staff.identity)
 *
 * Siapa pegawai yang sedang login, dari sisi Registry: identitas token, OPD
 * keanggotaannya, dan data SIMAS-nya. Bagian umum dari
 * `/staff/aspirations/me`, supaya panel selain Lapor GO tidak perlu bertanya
 * ke paket aspirasi untuk mengetahui OPD penggunanya.
 *
 * Yang SENGAJA tidak ada di sini: peran, izin, dan lingkup data. Ketiganya
 * milik tiap aplikasi (izin `aspirations.*` hanya berarti bagi Lapor GO), dan
 * tetap dijawab oleh `/me` aplikasi masing-masing.
 *
 * Di belakang `api.staff.identity`, bukan `api.staff`: ASN yang belum punya
 * baris `users` tetap mendapat jawaban (`has_account: false`, `opd: null`)
 * alih-alih 403 yang tidak menjelaskan apa-apa.
 *
 * Tanpa parameter: hanya data pemanggil sendiri yang dapat dibaca.
 */
class MeController
{
    public function __construct(
        protected MembershipResolver $memberships,
        protected SimasSnapshot $simas,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        $claims = (array) $request->attributes->get('staff_claims', []);
        $sub = (string) ($claims['sub'] ?? '');

        $userModel = config('auth.providers.users.model', \App\Models\User::class);
        $user = $sub !== '' ? $userModel::query()->where('keycloak_id', $sub)->first() : null;

        // Tanpa peran istimewa: yang ditanyakan OPD tempat orang ini
        // bertugas, bukan seberapa luas ia boleh melihat.
        $opdId = $user ? $this->memberships->opdIdFor($user) : null;
        $opd = $opdId ? Opd::find($opdId, ['id', 'code', 'name']) : null;

        $nip = SimasSnapshot::nipFromClaims($claims);

        return response()->json([
            'data' => static::present(
                $claims,
                $nip,
                $user !== null,
                $opd ? ['id' => (int) $opd->id, 'code' => $opd->code, 'name' => $opd->name] : null,
                $nip ? $this->simas->forNip($nip, $sub) : null,
            ),
        ]);
    }

    /**
     * Bentuk jawaban sebagai DAFTAR-IZIN (AGENTS.md §10a).
     *
     * @param  array<string, mixed>  $claims
     * @param  array{id: int, code: ?string, name: string}|null  $opd
     * @param  array<string, mixed>|null  $simas
     * @return array<string, mixed>
     */
    public static function present(array $claims, ?string $nip, bool $hasAccount, ?array $opd, ?array $simas): array
    {
        return [
            'sub' => $claims['sub'] ?? null,
            'nip' => $nip,
            'name' => $claims['name'] ?? $simas['nama'] ?? $claims['preferred_username'] ?? null,
            'email' => $claims['email'] ?? null,
            // Sudah punya akun Nawasara (baris `users`)? Tanpanya belum ada
            // keanggotaan OPD, dan endpoint `api.staff` lain menjawab 403.
            'has_account' => $hasAccount,
            // OPD keanggotaan: yang menentukan lingkup data di paket lain.
            // Bisa berbeda dari `simas.skpd` bila SIMAS belum mutakhir.
            'opd' => $opd,
            'simas' => $simas === null ? null : [
                'nama' => $simas['nama'] ?? null,
                'jabatan' => $simas['nama_jabatan'] ?? null,
                'jenis_jabatan' => $simas['jenis_jabatan'] ?? null,
                'jenis_kepegawaian' => $simas['jenis_kepegawaian'] ?? null,
                'skpd' => $simas['skpd'] ?? null,
                'unit' => $simas['unit'] ?? null,
                'synced_at' => $simas['synced_at'] ?? null,
            ],
        ];
    }
}

<?php

namespace Nawasara\Registry\Services;

use Illuminate\Database\Eloquent\Model;
use Nawasara\Keycloak\Models\KeycloakUser;
use Nawasara\Registry\Models\Employee;
use Nawasara\Registry\Models\SimasProfile;

/**
 * Profil satu ASN dari tiga sumber, dicari lewat NIP:
 *
 * - **SIMAS** (SimasProfile, cadangan: Employee): nama, jabatan, OPD, unit.
 *   Ada untuk ASN yang belum pernah login sekalipun.
 * - **Keycloak** (KeycloakUser, username = NIP): email, WhatsApp, status akun, 2FA.
 * - **Nawasara** (users): akun panel dan perannya.
 *
 * ## Kontak hanya bila diminta
 *
 * Email dan WhatsApp tidak dibawa sama sekali bila `$withContact` false, alih-
 * alih dibawa lalu disembunyikan di blade. Data yang tidak sampai ke komponen
 * Livewire tidak dapat bocor lewat snapshot-nya.
 */
class EmployeeProfile
{
    /**
     * Hasil find() per NIP, selama satu request. Halaman profil memanggil
     * find() dari empat komponen; tanpa memo itu ~20 kueri untuk data yang
     * sama. Didaftarkan `scoped`, jadi worker antrean tidak menyimpan data basi.
     *
     * @var array<string, array|null>
     */
    protected array $memo = [];

    /** Lupakan memo NIP ini, mis. setelah "Perbarui dari SIMAS". */
    public function forget(string $nip): void
    {
        unset($this->memo[$nip]);
    }

    /**
     * @return array{simas: ?SimasProfile, employee: ?Employee, keycloak: ?KeycloakUser, user: ?Model}|null
     *         null bila NIP ini tidak dikenal oleh satu sumber pun.
     */
    public function find(string $nip): ?array
    {
        if (preg_match('/^\d{18}$/', $nip) !== 1) {
            return null;
        }

        if (array_key_exists($nip, $this->memo)) {
            return $this->memo[$nip];
        }

        return $this->memo[$nip] = $this->load($nip);
    }

    protected function load(string $nip): ?array
    {

        $simas = SimasProfile::with('simasOpd:id,name')->where('nip', $nip)->first();

        $keycloak = class_exists(KeycloakUser::class)
            ? KeycloakUser::where('username', $nip)->first()
            : null;

        $userModel = config('auth.providers.users.model');
        $user = $userModel::where('username', $nip)->first()
            ?? ($keycloak?->user_id ? $userModel::where('keycloak_id', $keycloak->user_id)->first() : null);

        // Milik akun ini didahulukan; baris lama tanpa user_id ditemukan lewat NIP.
        $employee = ($user ? Employee::with('simasOpd:id,name')->where('user_id', $user->id)->first() : null)
            ?? Employee::with('simasOpd:id,name')->where('nip', $nip)->first();

        if (! $simas && ! $employee && ! $keycloak && ! $user) {
            return null;
        }

        return compact('simas', 'employee', 'keycloak', 'user');
    }

    /**
     * Siapa dan di mana. SimasProfile didahulukan (diperbarui berkala untuk
     * semua ASN); Employee hanya cadangan untuk pemilik akun yang belum
     * tersalin ke direktori.
     *
     * @return array<string, mixed>
     */
    public static function identity(string $nip, ?SimasProfile $simas, ?Employee $employee, ?KeycloakUser $keycloak, ?Model $user): array
    {
        $fromSimas = $simas && $simas->status === SimasProfile::STATUS_OK;

        return [
            'nip' => $nip,
            'name' => ($fromSimas ? $simas->nama : null)
                ?: $employee?->simas_nama
                ?: ($keycloak ? $keycloak->full_name : null)
                ?: $user?->name
                ?: $nip,
            'jabatan' => $fromSimas ? $simas->nama_jabatan : $employee?->nama_jabatan,
            'jenis_jabatan' => $fromSimas ? $simas->jenis_jabatan : $employee?->jenis_jabatan,
            'jenis_kepegawaian' => $fromSimas ? $simas->jenis_kepegawaian : $employee?->jenis_kepegawaian,
            'skpd' => $fromSimas ? $simas->skpd : $employee?->simas_skpd,
            'unit' => $fromSimas ? $simas->unit : $employee?->simas_unit,
            // Hanya relasi yang sudah dimuat find(): tanpa kueri tambahan per bagian.
            'opd' => self::loadedOpdName($fromSimas ? $simas : $employee),
            'opd_known' => $fromSimas ? $simas->simas_opd_id !== null : $employee?->simas_opd_id !== null,
            // Status SIMAS: ok, not_found, error, atau null = belum diperiksa.
            'simas_status' => $simas?->status ?? $employee?->simas_status,
            'simas_error' => $simas?->error ?? $employee?->simas_error,
            'synced_at' => $fromSimas ? $simas->synced_at : $employee?->simas_synced_at,
            'checked_at' => $simas?->checked_at ?? $employee?->simas_checked_at,
            'source' => $simas?->source ?? $employee?->simas_source,
        ];
    }

    private static function loadedOpdName(?Model $m): ?string
    {
        return $m && $m->relationLoaded('simasOpd') ? $m->getRelation('simasOpd')?->name : null;
    }

    /**
     * Akun SSO (Keycloak) dan akun panel (Nawasara).
     *
     * @return array<string, mixed>
     */
    public static function account(?KeycloakUser $keycloak, ?Model $user, bool $withContact, array $roles = []): array
    {
        $out = [
            'has_sso' => $keycloak !== null,
            'sso_enabled' => (bool) $keycloak?->enabled,
            'email_verified' => (bool) $keycloak?->email_verified,
            'totp' => (bool) $keycloak?->totp,
            'required_actions' => array_values((array) ($keycloak?->required_actions ?? [])),
            'sso_created_at' => $keycloak?->kc_created_at,
            'sso_synced_at' => $keycloak?->last_synced_at,
            'has_panel' => $user !== null,
            'panel_user_id' => $user?->getKey(),
            'roles' => array_values($roles),
        ];

        if ($withContact) {
            $out['email'] = $keycloak?->email ?: $user?->email;
            $out['whatsapp'] = $keycloak?->whatsapp;
        }

        return $out;
    }
}

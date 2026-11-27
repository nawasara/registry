<?php

namespace Nawasara\Registry\Livewire\Employee\Section;

use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Nawasara\Registry\Models\Opd;
use Nawasara\Registry\Models\SimasProfile;
use Nawasara\Registry\Services\SimasDirectory;

/**
 * Tab "Direktori SIMAS": SELURUH ASN di direktori Keycloak beserta data
 * kepegawaiannya, bukan hanya pemilik akun Nawasara.
 *
 * Diisi pelan oleh SimasDirectory (satu NIP per menit, ditambah salinan dari
 * Keycloak tiap jam). Baris yang belum diperiksa tetap ditampilkan dengan nama
 * dari Keycloak, supaya jelas bahwa orangnya ada dan datanya menyusul.
 */
class Directory extends Component
{
    use WithPagination;

    #[Url(as: 'dstatus')]
    public string $statusFilter = '';

    #[Url(as: 'dopd')]
    public string $opdFilter = '';

    #[Url(as: 'djenis')]
    public string $jenisFilter = '';

    #[Url(as: 'dq')]
    public string $search = '';

    public function mount(): void
    {
        // Induknya sudah menggerbang halaman; dicek lagi di sini karena
        // komponen Livewire dapat dipanggil langsung.
        $this->authorize('registry.employee.view');
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['statusFilter', 'opdFilter', 'jenisFilter', 'search'], true)) {
            $this->resetPage('dpage');
        }
    }

    #[Computed]
    public function coverage(): array
    {
        return app(SimasDirectory::class)->coverage();
    }

    #[Computed]
    public function statusOptions(): array
    {
        return [
            'ok' => 'Ada di SIMAS',
            'opd_unknown' => 'OPD belum dikenal Registry',
            'not_found' => 'Tidak ada di SIMAS',
            'error' => 'Gagal diperiksa',
            'pending' => 'Belum diperiksa',
        ];
    }

    #[Computed]
    public function jenisOptions(): array
    {
        return ['struktural' => 'Struktural', 'fungsional' => 'Fungsional', 'pelaksana' => 'Pelaksana'];
    }

    #[Computed]
    public function opdOptions(): array
    {
        return Opd::orderBy('name')->pluck('name', 'id')->mapWithKeys(fn ($n, $id) => [(string) $id => $n])->all();
    }

    #[Computed]
    public function rows()
    {
        return app(SimasDirectory::class)->asnQuery()
            ->leftJoin('nawasara_registry_simas_profiles as p', 'p.nip', '=', 'nawasara_keycloak_users.username')
            ->leftJoin('nawasara_registry_opd as o', 'o.id', '=', 'p.simas_opd_id')
            ->when($this->statusFilter !== '', function ($q) {
                match ($this->statusFilter) {
                    'pending' => $q->whereNull('p.id'),
                    'opd_unknown' => $q->where('p.status', SimasProfile::STATUS_OK)->whereNull('p.simas_opd_id'),
                    default => $q->where('p.status', $this->statusFilter),
                };
            })
            ->when($this->opdFilter !== '', fn ($q) => $q->where('p.simas_opd_id', (int) $this->opdFilter))
            ->when($this->jenisFilter !== '', fn ($q) => $q->where('p.jenis_jabatan', 'like', '%'.$this->jenisFilter.'%'))
            ->when(trim($this->search) !== '', function ($q) {
                $term = '%'.addcslashes(trim($this->search), '%_\\').'%';
                // Sengaja TIDAK menelusuri kolom `attributes` Keycloak: isinya
                // JSON mentah (surel, nomor HP), dan pencarian di sana menjadi
                // alat menebak data itu.
                $q->where(fn ($w) => $w->where('nawasara_keycloak_users.username', 'like', $term)
                    ->orWhere('p.nama', 'like', $term)
                    ->orWhere('p.nama_jabatan', 'like', $term)
                    ->orWhere('nawasara_keycloak_users.first_name', 'like', $term)
                    ->orWhere('nawasara_keycloak_users.last_name', 'like', $term));
            })
            ->select([
                'nawasara_keycloak_users.id as kc_id', 'nawasara_keycloak_users.username as nip',
                'nawasara_keycloak_users.first_name', 'nawasara_keycloak_users.last_name',
                'p.nama', 'p.nama_jabatan', 'p.jenis_jabatan', 'p.jenis_kepegawaian',
                'p.skpd', 'p.unit', 'p.simas_opd_id', 'o.name as opd_name',
                'p.status', 'p.source', 'p.synced_at', 'p.checked_at',
            ])
            ->orderByRaw('p.nama IS NULL')
            ->orderBy('p.nama')
            ->orderBy('nawasara_keycloak_users.first_name')
            ->paginate(25, pageName: 'dpage');
    }

    /** Kartu angka sebagai saringan: klik sekali menyaring, klik lagi melepas. */
    public function toggleStatus(string $status): void
    {
        $this->statusFilter = $this->statusFilter === $status ? '' : $status;
        $this->resetPage('dpage');
    }

    /** Tanya SIMAS ulang untuk satu NIP. Dibatasi per admin, sama dengan tab Akun. */
    public function refresh(string $nip): void
    {
        $this->authorize('registry.employee.sync');

        if (preg_match('/^\d{18}$/', $nip) !== 1) {
            return;
        }

        $key = 'registry-employee-sync:'.auth()->id();
        $limit = max(1, (int) config('nawasara-registry.employee_sync.manual_per_minute', 10));

        if (RateLimiter::tooManyAttempts($key, $limit)) {
            $this->dispatch('toast', ['type' => 'error', 'message' => 'Terlalu sering. Tunggu '.RateLimiter::availableIn($key).' detik supaya SIMAS Hebat tidak memblokir Nawasara.']);

            return;
        }
        RateLimiter::hit($key, 60);

        $result = app(SimasDirectory::class)->refreshOne($nip);

        $this->dispatch('toast', ['type' => $result['status'] === 'ok' ? 'success' : 'warning', 'message' => $result['message']]);
        unset($this->rows, $this->coverage);
    }

    public function render()
    {
        return view('nawasara-registry::livewire.pages.employee.section.directory');
    }
}

<?php

namespace Nawasara\Registry\Livewire\Employee\Profile;

use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;
use Nawasara\Registry\Models\Asset;
use Nawasara\Registry\Models\AssetAssignment;
use Nawasara\Registry\Models\Membership;
use Nawasara\Registry\Services\EmployeeProfile;
use Spatie\Activitylog\Models\Activity;

/**
 * Bagian "Keanggotaan OPD & aset" pada profil.
 *
 * Keanggotaan dan aset melekat pada akun panel (`users`), jadi ASN yang
 * belum pernah login memang belum punya keduanya. Itu bukan data hilang.
 */
class Opd extends Component
{
    #[Locked]
    public string $nip = '';

    public function mount(string $nip): void
    {
        $this->authorize('registry.employee.view');
        $this->nip = $nip;
    }

    /** Pembaruan SIMAS dapat memindahkan keanggotaan OPD. */
    #[On('registry-profile-refreshed')]
    public function refreshed(): void
    {
        app(EmployeeProfile::class)->forget($this->nip);
    }

    public function render()
    {
        $found = app(EmployeeProfile::class)->find($this->nip);
        $user = $found['user'] ?? null;

        $d = ['user' => $user, 'membership' => null, 'moves' => collect(), 'assets' => collect()];

        if ($user) {
            $membership = Membership::with('opd:id,name')->where('user_id', $user->id)->first();
            $backupIds = AssetAssignment::where('user_id', $user->id)->pluck('asset_id');

            $d['membership'] = $membership;
            $d['assets'] = Asset::with('opd:id,name')
                ->where(fn ($q) => $q->where('pj_user_id', $user->id)->orWhereIn('id', $backupIds))
                ->orderBy('identifier')->limit(50)->get();
            $d['moves'] = $membership
                ? Activity::where('subject_type', $membership->getMorphClass())
                    ->where('subject_id', $membership->id)
                    ->whereIn('description', [
                        'Keanggotaan OPD dipindah mengikuti SIMAS Hebat',
                        'Keanggotaan OPD dibuat dari SIMAS Hebat',
                    ])
                    ->latest('id')->limit(10)->get()
                : collect();
        }

        return view('nawasara-registry::livewire.pages.employee.profile.opd', ['d' => $d]);
    }
}

<?php

namespace Nawasara\Registry\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Nawasara\Registry\Services\SimasDirectory;

/**
 * Tiap menit: lengkapi data SIMAS satu NIP lagi (lihat SimasDirectory).
 *
 * Satu percobaan saja. Firewall SIMAS menghukum pengulangan, dan menit
 * berikutnya toh mencoba lagi.
 */
class SlowSimasSyncJob implements ShouldBeUnique, ShouldQueue
{
    /**
     * Paling banyak satu job di antrean. Penjaga jatah panggilan yang
     * sebenarnya ada di SimasDirectory::claimCallSlot(); ini hanya mencegah
     * antrean dipenuhi job yang toh akan menolak dirinya sendiri.
     */
    public int $uniqueFor = 120;

    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public int $timeout = 90;

    public function handle(SimasDirectory $directory): void
    {
        $started = microtime(true);

        try {
            $counts = $directory->runSlow();
        } catch (\Throwable $e) {
            Log::warning('[registry] simas slow sync failed', ['error' => $e->getMessage()]);

            return;
        }

        $ms = (int) round((microtime(true) - $started) * 1000);

        // Berhenti adalah perubahan keadaan: dicatat info. Putaran biasa tiap
        // menit dicatat debug saja, supaya tidak menenggelamkan log.
        if (in_array($counts['status'], ['blocked', 'stopped'], true)) {
            Log::info('[registry] simas slow sync stopped', $counts + ['ms' => $ms]);
        } elseif ($counts['fetched'] + $counts['not_found'] + $counts['errors'] + $counts['copied'] > 0) {
            Log::debug('[registry] simas slow sync run', $counts + ['ms' => $ms]);
        }
    }
}

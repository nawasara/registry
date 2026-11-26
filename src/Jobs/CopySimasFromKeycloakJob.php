<?php

namespace Nawasara\Registry\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Nawasara\Registry\Services\SimasDirectory;

/**
 * Tiap jam: salin atribut simas_* dari mirror Keycloak ke direktori SIMAS.
 *
 * Tidak memanggil SIMAS. Yang mengisi atribut itu authenticator Keycloak saat
 * pegawai login ke aplikasi mana pun; job ini memastikan direktori ikut segar
 * tanpa menghabiskan jatah panggilan job lambat.
 */
class CopySimasFromKeycloakJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public int $timeout = 300;

    public function handle(SimasDirectory $directory): void
    {
        $started = microtime(true);
        $counts = $directory->copyAllFromKeycloak();

        Log::info('[registry] simas copy from keycloak completed', $counts + [
            'ms' => (int) round((microtime(true) - $started) * 1000),
        ]);
    }
}

<?php

namespace Nawasara\Registry\Console;

use Illuminate\Console\Command;
use Nawasara\Registry\Services\SimasDirectory;

/**
 * Seberapa lengkap direktori SIMAS seluruh ASN, dan apakah job lambat sedang
 * berhenti karena blokir firewall.
 */
class SimasCoverageCommand extends Command
{
    protected $signature = 'nawasara-registry:simas-coverage';

    protected $description = 'Show SIMAS directory coverage for all ASN accounts';

    public function handle(SimasDirectory $directory): int
    {
        $c = $directory->coverage();
        $pct = $c['asn'] > 0 ? round(($c['ok'] / $c['asn']) * 100, 1) : 0;

        $this->table(['ASN', 'ok', 'not_found', 'error', 'pending', 'ok %', 'paused'], [[
            $c['asn'], $c['ok'], $c['not_found'], $c['error'], $c['pending'], $pct, $c['paused'] ? 'yes' : 'no',
        ]]);

        return self::SUCCESS;
    }
}

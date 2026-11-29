<?php

namespace App\Services\Chain;

use Illuminate\Support\Facades\Cache;
use Throwable;

class ChainStatus
{
    /** Status node untuk ditampilkan di UI (di-cache 10 detik agar halaman tetap cepat). */
    public static function snapshot(): array
    {
        if (! ChainClient::isLive()) {
            return ['mode' => 'simulation', 'online' => false, 'block' => null, 'chain_id' => null];
        }

        return Cache::remember('chain.snapshot', 10, function () {
            try {
                $c = app(ChainClient::class);

                return ['mode' => 'live', 'online' => true, 'block' => $c->blockNumber(), 'chain_id' => $c->chainId()];
            } catch (Throwable $e) {
                return ['mode' => 'live', 'online' => false, 'block' => null, 'chain_id' => null, 'error' => $e->getMessage()];
            }
        });
    }
}

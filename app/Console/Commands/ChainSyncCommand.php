<?php

namespace App\Console\Commands;

use App\Services\Chain\ChainClient;
use App\Services\Chain\ChainException;
use App\Services\Chain\ChainSync;
use Illuminate\Console\Command;

class ChainSyncCommand extends Command
{
    protected $signature = 'chain:sync';
    protected $description = 'Sinkronkan event smart contract SKINVENTORY ke database';

    public function handle(ChainSync $sync): int
    {
        if (! ChainClient::isLive()) {
            $this->warn('BLOCKCHAIN_MODE bukan "live". Tidak ada yang disinkronkan.');

            return self::SUCCESS;
        }

        try {
            $r = $sync->sync();
        } catch (ChainException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info("Blok {$r['from']}–{$r['to']}: {$r['applied']} transaksi baru, {$r['products']} produk, {$r['skipped']} dilewati.");

        return self::SUCCESS;
    }
}

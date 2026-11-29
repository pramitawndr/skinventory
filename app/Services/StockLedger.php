<?php

namespace App\Services;

use App\Models\Batch;
use App\Models\Product;
use App\Models\StockReport;
use App\Models\StockTransaction;
use App\Models\User;
use App\Services\Chain\ChainException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Satu-satunya pintu untuk mengubah saldo stok. Dua jalur:
 *  - Simulasi : langsung menulis ledger di database (mode demo).
 *  - Chain    : menerapkan event yang sudah terverifikasi dari smart contract (mode live).
 */
class StockLedger
{
    // ------------------------------------------------------------------ jalur simulasi

    public function registerProductSimulated(Product $product): Product
    {
        $product->update([
            'onchain_status' => 'simulated',
            'onchain_tx_hash' => self::fakeHash("product:{$product->id}"),
        ]);

        return $product;
    }

    /** Mendaftarkan batch + mencatat Stok Awal (sama seperti registerBatch pada kontrak). */
    public function registerBatchSimulated(Batch $batch, User $actor, ?Carbon $at = null): StockTransaction
    {
        return DB::transaction(function () use ($batch, $actor, $at) {
            $batch = Batch::whereKey($batch->id)->lockForUpdate()->firstOrFail();

            if ($batch->transactions()->exists()) {
                throw ValidationException::withMessages(['batch' => 'Batch ini sudah memiliki catatan stok awal.']);
            }

            $hash = self::fakeHash("batch:{$batch->id}");
            $batch->update(['quantity' => $batch->initial_stock, 'onchain_status' => 'simulated', 'onchain_tx_hash' => $hash]);

            return $this->createRow($batch, StockTransaction::TYPE_AWAL, $batch->initial_stock, $batch->initial_stock, $actor,
                null, $hash, null, 'simulated', $at ?? now(), null, null);
        });
    }

    public function recordSimulated(
        Batch $batch,
        string $type,
        int $qty,
        User $actor,
        ?string $notes = null,
        ?Carbon $at = null,
        ?User $recorder = null,
    ): StockTransaction {
        return DB::transaction(function () use ($batch, $type, $qty, $actor, $notes, $at, $recorder) {
            $batch = Batch::whereKey($batch->id)->lockForUpdate()->firstOrFail();

            $this->guardRules($batch, $type, $qty, $notes);

            $balance = $batch->quantity + (in_array($type, StockTransaction::INCOMING, true) ? $qty : -$qty);
            $batch->update(['quantity' => $balance]);

            return $this->createRow($batch, $type, $qty, $balance, $actor, $recorder?->wallet_address, self::fakeHash("tx:{$batch->id}:".microtime(true)),
                null, 'simulated', $at ?? now(), $notes, null);
        });
    }

    /** Aturan yang sama dengan kontrak: jumlah > 0, stok keluar tidak boleh melebihi saldo, alasan wajib untuk penyesuaian. */
    public function guardRules(Batch $batch, string $type, int $qty, ?string $notes): void
    {
        if ($qty < 1) {
            throw ValidationException::withMessages(['quantity' => 'Jumlah harus lebih dari 0.']);
        }
        if (in_array($type, StockTransaction::OUTGOING, true) && $qty > $batch->quantity) {
            throw ValidationException::withMessages(['quantity' => "Jumlah melebihi stok tersedia ({$batch->quantity} unit)."]);
        }
        if (in_array($type, [StockTransaction::TYPE_ADJ_NAIK, StockTransaction::TYPE_ADJ_TURUN], true)) {
            $len = strlen(trim((string) $notes));
            if ($len === 0) {
                throw ValidationException::withMessages(['notes' => 'Alasan penyesuaian wajib diisi.']);
            }
            if ($len > config('skinventory.max_reason_length')) {
                throw ValidationException::withMessages(['notes' => 'Alasan maksimal '.config('skinventory.max_reason_length').' karakter.']);
            }
        }
    }

    // ------------------------------------------------------------------ jalur blockchain

    /**
     * Menerapkan satu event StockTransaction (sudah di-decode & diverifikasi) ke database.
     * Idempoten: event yang sama (chain_tx_id sama) tidak akan tercatat dua kali.
     */
    public function applyChainEvent(array $ev, ?User $reporter = null, ?string $notes = null): StockTransaction
    {
        return DB::transaction(function () use ($ev, $reporter, $notes) {
            if ($existing = StockTransaction::where('chain_tx_id', $ev['transactionId'])->first()) {
                return $existing;
            }

            $batch = Batch::whereKey($ev['batchId'])->lockForUpdate()->first();
            if (! $batch) {
                throw new ChainException("Batch #{$ev['batchId']} ada di blockchain tetapi belum ada di database.");
            }
            if (! $ev['type']) {
                throw new ChainException('Jenis transaksi on-chain tidak dikenal.');
            }

            $tx = $this->createRow(
                $batch, $ev['type'], $ev['amount'], $ev['balanceAfter'], $reporter,
                strtolower($ev['actor']), $ev['txHash'], $ev['blockNumber'], 'confirmed',
                Carbon::createFromTimestamp($ev['timestamp']),
                $notes ?? ($ev['reason'] !== '' ? $ev['reason'] : null), $ev['transactionId'],
            );

            // Saldo batch mengikuti saldo transaksi on-chain terbaru.
            $latest = StockTransaction::where('batch_id', $batch->id)->whereNotNull('chain_tx_id')->max('chain_tx_id');
            if ($ev['transactionId'] >= $latest) {
                $batch->quantity = $ev['balanceAfter'];
            }
            if ($ev['type'] === StockTransaction::TYPE_AWAL) {
                $batch->initial_stock = $ev['amount'];
                $batch->onchain_status = 'confirmed';
                $batch->onchain_tx_hash = $ev['txHash'];
                $batch->onchain_block = $ev['blockNumber'];
            }
            $batch->save();

            return $tx;
        });
    }

    public function applyProductEvent(array $ev): ?Product
    {
        $product = Product::find($ev['productId']);
        $product?->update([
            'onchain_status' => 'confirmed',
            'onchain_tx_hash' => $ev['txHash'],
            'onchain_block' => $ev['blockNumber'],
        ]);

        return $product;
    }

    // ------------------------------------------------------------------ pengajuan Admin

    public function finalizeReport(StockReport $report, User $reviewer, StockTransaction $tx): void
    {
        $report->update([
            'status' => 'approved',
            'reviewed_by' => $reviewer->id,
            'reviewed_at' => now(),
            'stock_transaction_id' => $tx->id,
        ]);
    }

    // ------------------------------------------------------------------ util

    private function createRow(
        Batch $batch, string $type, int $qty, int $balance, ?User $actor, ?string $wallet, ?string $hash,
        ?int $block, string $status, Carbon $at, ?string $notes, ?int $chainId,
    ): StockTransaction {
        $tx = StockTransaction::create([
            'batch_id' => $batch->id,
            'user_id' => $actor?->id,
            'type' => $type,
            'quantity' => $qty,
            'balance_after' => $balance,
            'notes' => $notes,
            'actor_wallet' => $wallet ?? $actor?->wallet_address,
            'chain_tx_id' => $chainId,
            'blockchain_tx_hash' => $hash,
            'block_number' => $block,
            'onchain_status' => $status,
            'occurred_at' => $at,
        ]);

        $tx->transaction_code = sprintf('TXN-%s-%04d', $at->format('Y'), $tx->id);
        $tx->save();

        return $tx;
    }

    public static function fakeHash(string $seed): string
    {
        return '0x'.hash('sha256', $seed.random_bytes(8));
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\StockTransaction;
use App\Services\Chain\ChainClient;
use App\Services\Chain\ChainException;
use App\Services\Chain\ChainStatus;
use Illuminate\Http\Request;

/**
 * "Verifikasi Blockchain": mencocokkan catatan database dengan receipt di node (mode live).
 * Pada mode simulasi, hanya dapat memeriksa catatan database dan ditandai jelas sebagai simulasi.
 */
class VerificationController extends Controller
{
    public function index(Request $request, ChainClient $chain)
    {
        $q = trim((string) $request->query('q', ''));
        $result = null;

        if ($q !== '') {
            $result = $this->check($q, $chain);
        }

        return view('verification.index', [
            'q' => $q,
            'result' => $result,
            'chain' => ChainStatus::snapshot(),
            'sample' => StockTransaction::where('onchain_status', 'confirmed')->latest('id')->value('blockchain_tx_hash')
                ?? StockTransaction::latest('id')->value('transaction_code'),
        ]);
    }

    private function check(string $q, ChainClient $chain): array
    {
        $isHash = (bool) preg_match('/^0x[0-9a-fA-F]{64}$/', $q);

        $txs = StockTransaction::with('batch.product', 'user')
            ->where(fn ($w) => $isHash ? $w->where('blockchain_tx_hash', strtolower($q))->orWhere('blockchain_tx_hash', $q) : $w->where('transaction_code', $q))
            ->orderBy('id')->get();

        $out = ['query' => $q, 'is_hash' => $isHash, 'db' => $txs, 'receipt' => null, 'events' => [], 'error' => null, 'verdict' => 'notfound', 'checks' => []];

        $live = ChainClient::isLive();
        $hash = $isHash ? $q : ($txs->first()?->blockchain_tx_hash);

        if ($live && $hash && (! $txs->first() || $txs->first()->isConfirmed() || $isHash)) {
            try {
                $receipt = $chain->receipt($hash, 1);
                if ($receipt) {
                    $out['receipt'] = $receipt;
                    $out['events'] = array_values(array_filter($chain->decodeReceipt($receipt), fn ($e) => $e['event'] === 'StockTransaction'));
                }
            } catch (ChainException $e) {
                $out['error'] = $e->getMessage();
            }
        }

        if ($out['receipt']) {
            $ok = ($out['receipt']['status'] ?? '') === '0x1' && strtolower($out['receipt']['to'] ?? '') === $chain->contract();
            $out['checks'][] = ['label' => 'Transaksi sukses & ditujukan ke smart contract SKINVENTORY', 'ok' => $ok];

            if ($txs->isEmpty()) {
                $out['checks'][] = ['label' => 'Transaksi belum ada di database (jalankan sinkronisasi)', 'ok' => false];
                $out['verdict'] = $ok ? 'chain_only' : 'mismatch';
            } else {
                $allMatch = true;
                foreach ($txs as $t) {
                    $ev = collect($out['events'])->firstWhere('transactionId', $t->chain_tx_id);
                    $match = $ev && $ev['batchId'] === $t->batch_id && $ev['amount'] === $t->quantity && $ev['balanceAfter'] === $t->balance_after
                        && $ev['type'] === $t->type && strtolower($ev['actor']) === strtolower((string) $t->actor_wallet);
                    $out['checks'][] = ['label' => "{$t->transaction_code}: jenis, jumlah, saldo & wallet pencatat sama dengan event on-chain", 'ok' => (bool) $match];
                    $allMatch = $allMatch && $match;
                }
                $out['verdict'] = $ok && $allMatch ? 'verified' : 'mismatch';
            }
        } elseif ($txs->isNotEmpty()) {
            $out['verdict'] = $txs->first()->isConfirmed() ? 'unreachable' : 'simulated';
        }

        return $out;
    }
}

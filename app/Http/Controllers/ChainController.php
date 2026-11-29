<?php

namespace App\Http\Controllers;

use App\Models\Batch;
use App\Models\Product;
use App\Models\StockReport;
use App\Services\Chain\ChainClient;
use App\Services\Chain\ChainException;
use App\Services\Chain\ChainSync;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ChainController extends Controller
{
    /** Dipanggil browser setelah transaksi MetaMask selesai. Server memverifikasi sendiri ke node. */
    public function confirm(Request $request, ChainSync $sync): JsonResponse
    {
        abort_unless(ChainClient::isLive(), 404);

        $data = $request->validate([
            'tx_hash' => ['required', 'regex:/^0x[0-9a-fA-F]{64}$/'],
            'kind' => ['required', 'in:product,batch,report,none'],
            'id' => ['required', 'integer', 'min:0'],
        ]);

        // Produk, batch, dan otorisasi wallet di kontrak dikelola Admin.
        if (in_array($data['kind'], ['product', 'batch', 'none'], true)) {
            abort_unless($request->user()->isAdmin(), 403, 'Hanya Admin yang dapat mencatat produk, batch, atau otorisasi wallet.');
        }

        if ($data['kind'] === 'none') {
            return response()->json(['message' => 'Transaksi tercatat.']);
        }

        $expect = match ($data['kind']) {
            'product' => ['kind' => 'product', 'product' => Product::findOrFail($data['id'])],
            'batch' => ['kind' => 'batch', 'batch' => Batch::with('product')->findOrFail($data['id'])],
            'report' => $this->reportExpectation((int) $data['id'], $request->user()),
        };

        try {
            $message = $sync->confirm($data['tx_hash'], $request->user(), $expect);
        } catch (ChainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['message' => $message]);
    }

    private function reportExpectation(int $id, $user): array
    {
        $report = StockReport::with('batch', 'user')->findOrFail($id);
        abort_unless($report->isPending(), 422, 'Pengajuan ini sudah diproses.');

        // Penyesuaian: hanya Auditor. Stok masuk/keluar: hanya Petugas Gudang yang membuatnya.
        $allowed = $report->isAdjustment()
            ? $user->isAuditor()
            : ($user->canRecordStock() && $report->user_id === $user->id);
        abort_unless($allowed, 403, 'Anda tidak berwenang mencatat transaksi ini.');

        return ['kind' => 'report', 'report' => $report];
    }

    public function sync(ChainSync $sync)
    {
        abort_unless(ChainClient::isLive(), 404);

        try {
            $r = $sync->sync();
        } catch (ChainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', "Sinkronisasi selesai (blok {$r['from']}–{$r['to']}): {$r['applied']} transaksi baru, {$r['products']} produk, {$r['skipped']} dilewati.");
    }
}

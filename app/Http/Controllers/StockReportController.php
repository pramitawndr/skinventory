<?php

namespace App\Http\Controllers;

use App\Models\Batch;
use App\Models\StockReport;
use App\Models\StockTransaction;
use App\Services\Chain\ChainClient;
use App\Services\Chain\ChainSteps;
use App\Services\Chain\ChainStatus;
use App\Services\StockLedger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Halaman "Transaksi Stok".
 *  - Petugas Gudang : mencatat stok masuk/keluar (langsung tercatat) dan mengajukan penyesuaian stok.
 *  - Auditor/Manajer: memeriksa pengajuan penyesuaian, lalu menyetujui (dicatat ke blockchain) atau menolak.
 */
class StockReportController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $tab = in_array($request->query('tipe'), ['masuk', 'keluar', 'penyesuaian'], true) ? $request->query('tipe') : 'masuk';

        $queue = StockReport::with(['batch.product', 'user', 'reviewer', 'stockTransaction']);
        if ($user->isAuditor()) {
            // Auditor hanya menangani pengajuan penyesuaian stok.
            $queue->whereIn('type', StockReport::ADJUSTMENTS);
        } else {
            $queue->where('user_id', $user->id);
        }

        $base = clone $queue;

        return view('stock-reports.index', [
            'tab' => $tab,
            'batches' => Batch::with('product')->where('status', 'aktif')->where('onchain_status', '!=', 'pending')
                ->orderBy('batch_code')->get(),
            'reports' => $queue->orderByRaw("CASE status WHEN 'pending' THEN 0 ELSE 1 END")->latest('id')->paginate(8)->withQueryString(),
            'pending' => (clone $base)->where('status', 'pending')->count(),
            'approved' => (clone $base)->where('status', 'approved')->count(),
            'rejected' => (clone $base)->where('status', 'rejected')->count(),
            'chain' => ChainStatus::snapshot(),
        ]);
    }

    /** Hanya Petugas Gudang (dijaga oleh route). */
    public function store(Request $request, StockLedger $ledger)
    {
        $user = $request->user();

        $data = $request->validate([
            'batch_id' => ['required', 'exists:batches,id'],
            'type' => ['required', Rule::in(array_keys(StockReport::TYPES))],
            'quantity' => ['required', 'integer', 'min:1', 'max:100000000'],
            'transaction_date' => ['nullable', 'date', 'before_or_equal:today'],
            'location' => ['nullable', 'string', 'max:120'],
            'reference' => ['nullable', 'string', 'max:150'],
            'notes' => ['nullable', 'string', 'max:'.config('skinventory.max_reason_length')],
        ]);

        $batch = Batch::findOrFail($data['batch_id']);

        if ($batch->status !== 'aktif') {
            throw ValidationException::withMessages(['batch_id' => 'Batch tidak aktif (karantina/nonaktif).']);
        }
        if ($batch->onchain_status === 'pending') {
            throw ValidationException::withMessages(['batch_id' => 'Batch belum terdaftar di blockchain.']);
        }
        if ($data['type'] === StockTransaction::TYPE_MASUK && $batch->expiry_date->isPast()) {
            throw ValidationException::withMessages(['batch_id' => 'Batch sudah kedaluwarsa, tidak dapat menerima stok masuk.']);
        }

        // Penyesuaian wajib beralasan, jumlah keluar tidak boleh melebihi saldo (aturan sama dengan kontrak).
        $ledger->guardRules($batch, $data['type'], $data['quantity'], $data['notes'] ?? null);

        $report = StockReport::create($data + ['user_id' => $user->id, 'status' => 'pending']);

        // Penyesuaian: menunggu persetujuan Auditor, saldo belum berubah.
        if ($report->isAdjustment()) {
            return redirect()->route('stock-reports.index', ['tipe' => 'penyesuaian'])
                ->with('success', 'Pengajuan penyesuaian terkirim dan menunggu persetujuan Auditor.');
        }

        // Stok masuk/keluar: Petugas Gudang mencatat langsung, tanpa persetujuan.
        if (ChainClient::isLive()) {
            return redirect()->route('stock-reports.index', ['tipe' => $report->type])
                ->with('success', 'Konfirmasi transaksi di MetaMask untuk mencatatnya ke blockchain.')
                ->with('autochain', ChainSteps::forReport($report));
        }

        return $this->recordDirectSimulated($report, $user, $ledger);
    }

    private function recordDirectSimulated(StockReport $report, $user, StockLedger $ledger)
    {
        try {
            DB::transaction(function () use ($report, $user, $ledger) {
                $r = StockReport::whereKey($report->id)->lockForUpdate()->firstOrFail();
                abort_unless($r->isPending(), 422, 'Pencatatan ini sudah diproses sebelumnya.');

                $tx = $ledger->recordSimulated($r->batch, $r->type, $r->quantity, $user, $r->notes, null, $user);
                $ledger->finalizeReport($r, $user, $tx);
            });
        } catch (ValidationException $e) {
            // Terjadi perubahan saldo di antara validasi dan pencatatan: tandai gagal, jangan biarkan menggantung.
            $report->update(['status' => 'rejected', 'reviewed_by' => $user->id, 'reviewed_at' => now(),
                'reviewer_note' => collect($e->errors())->flatten()->first()]);

            return redirect()->route('stock-reports.index', ['tipe' => $report->type])->with('error', collect($e->errors())->flatten()->first());
        }

        return redirect()->route('stock-reports.index', ['tipe' => $report->type])
            ->with('success', 'Transaksi dicatat ke ledger dan saldo stok diperbarui.');
    }

    /** Mode simulasi: Auditor menyetujui pengajuan penyesuaian. Mode live memakai MetaMask (ChainController). */
    public function approve(Request $request, StockReport $stockReport, StockLedger $ledger)
    {
        abort_unless($stockReport->isAdjustment(), 422, 'Hanya pengajuan penyesuaian yang memerlukan persetujuan Auditor.');

        if (ChainClient::isLive()) {
            return back()->with('error', 'Pada mode live, persetujuan dilakukan lewat tombol MetaMask.');
        }

        return $this->approveSimulated($stockReport, $request->user(), $ledger);
    }

    private function approveSimulated(StockReport $report, $auditor, StockLedger $ledger)
    {
        try {
            DB::transaction(function () use ($report, $auditor, $ledger) {
                $r = StockReport::whereKey($report->id)->lockForUpdate()->firstOrFail();
                abort_unless($r->isPending(), 422, 'Pengajuan ini sudah diproses sebelumnya.');

                // Penanggung jawab = pengaju (Petugas); penanda tangan/pencatat = Auditor.
                $tx = $ledger->recordSimulated($r->batch, $r->type, $r->quantity, $r->user ?? $auditor, $r->notes, null, $auditor);
                $ledger->finalizeReport($r, $auditor, $tx);
            });
        } catch (ValidationException $e) {
            return redirect()->route('stock-reports.index')->with('error', collect($e->errors())->flatten()->first());
        }

        return redirect()->route('stock-reports.index')->with('success', 'Penyesuaian disetujui, dicatat ke ledger, dan saldo stok diperbarui.');
    }

    public function reject(Request $request, StockReport $stockReport)
    {
        $data = $request->validate(['reviewer_note' => ['required', 'string', 'max:500']]);

        abort_unless($stockReport->isAdjustment(), 422, 'Hanya pengajuan penyesuaian yang dapat ditolak.');
        abort_unless($stockReport->isPending(), 422, 'Pengajuan ini sudah diproses sebelumnya.');

        $stockReport->update([
            'status' => 'rejected', 'reviewed_by' => $request->user()->id, 'reviewed_at' => now(), 'reviewer_note' => $data['reviewer_note'],
        ]);

        return back()->with('success', 'Pengajuan ditolak. Saldo stok tidak berubah.');
    }
}

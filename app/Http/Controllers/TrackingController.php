<?php

namespace App\Http\Controllers;

use App\Models\Batch;
use App\Models\StockTransaction;
use Illuminate\Http\Request;

/** Halaman "Pelacakan Batch". */
class TrackingController extends Controller
{
    public function index(Request $request)
    {
        $code = trim((string) $request->query('code', ''));

        $batch = null;
        if ($code !== '') {
            $batch = Batch::with('product')->where('batch_code', $code)->first()
                ?? Batch::with('product')->where('batch_code', 'like', "%{$code}%")->orderBy('batch_code')->first();
        }

        // Pilihan cepat: batch dengan aktivitas terbaru.
        $recent = Batch::with('product')
            ->whereIn('id', StockTransaction::query()->selectRaw('batch_id')->groupBy('batch_id')->orderByRaw('MAX(occurred_at) DESC')->limit(3))
            ->get();

        return view('tracking.index', [
            'code' => $code,
            'batch' => $batch,
            'events' => $batch ? $batch->transactions()->with('user')->orderByDesc('occurred_at')->orderByDesc('id')->get() : collect(),
            'recent' => $recent,
        ]);
    }
}

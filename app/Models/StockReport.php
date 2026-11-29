<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockReport extends Model
{
    public const TYPES = [
        StockTransaction::TYPE_MASUK => 'Stok Masuk',
        StockTransaction::TYPE_KELUAR => 'Stok Keluar',
        StockTransaction::TYPE_ADJ_NAIK => 'Penyesuaian (+)',
        StockTransaction::TYPE_ADJ_TURUN => 'Penyesuaian (-)',
    ];

    /** Jenis yang memerlukan persetujuan Auditor. Stok masuk/keluar dicatat langsung oleh Petugas Gudang. */
    public const ADJUSTMENTS = [StockTransaction::TYPE_ADJ_NAIK, StockTransaction::TYPE_ADJ_TURUN];

    protected $fillable = [
        'batch_id', 'user_id', 'reviewed_by', 'stock_transaction_id',
        'type', 'quantity', 'transaction_date', 'location', 'reference',
        'status', 'notes', 'reviewer_note', 'reviewed_at',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'transaction_date' => 'date',
            'reviewed_at' => 'datetime',
        ];
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(Batch::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function stockTransaction(): BelongsTo
    {
        return $this->belongsTo(StockTransaction::class, 'stock_transaction_id');
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }

    public function isAdjustment(): bool
    {
        return in_array($this->type, self::ADJUSTMENTS, true);
    }

    public function isPending(): bool
    {
        return $this->status === 'pending';
    }
}

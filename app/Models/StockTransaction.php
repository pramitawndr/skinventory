<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Ledger transaksi stok. Sengaja dibuat "append-only": baris tidak boleh dihapus,
 * dan kolom inti (jenis, jumlah, saldo) tidak boleh diubah setelah dicatat.
 */
class StockTransaction extends Model
{
    public const TYPE_AWAL = 'awal';
    public const TYPE_MASUK = 'masuk';
    public const TYPE_KELUAR = 'keluar';
    public const TYPE_ADJ_NAIK = 'penyesuaian_naik';
    public const TYPE_ADJ_TURUN = 'penyesuaian_turun';

    public const LABELS = [
        self::TYPE_AWAL => 'Stok Awal',
        self::TYPE_MASUK => 'Stok Masuk',
        self::TYPE_KELUAR => 'Stok Keluar',
        self::TYPE_ADJ_NAIK => 'Penyesuaian (+)',
        self::TYPE_ADJ_TURUN => 'Penyesuaian (-)',
    ];

    /** Urutan sama dengan enum TxType pada smart contract. */
    public const CHAIN_TYPES = [
        0 => self::TYPE_AWAL,
        1 => self::TYPE_MASUK,
        2 => self::TYPE_KELUAR,
        3 => self::TYPE_ADJ_NAIK,
        4 => self::TYPE_ADJ_TURUN,
    ];

    public const INCOMING = [self::TYPE_AWAL, self::TYPE_MASUK, self::TYPE_ADJ_NAIK];
    public const OUTGOING = [self::TYPE_KELUAR, self::TYPE_ADJ_TURUN];

    /** Kolom yang boleh diisi belakangan (mis. setelah receipt dikonfirmasi). */
    private const MUTABLE = ['transaction_code', 'blockchain_tx_hash', 'block_number', 'onchain_status', 'chain_tx_id', 'updated_at'];

    protected $fillable = [
        'batch_id', 'user_id', 'transaction_code', 'type', 'quantity', 'balance_after', 'notes',
        'actor_wallet', 'chain_tx_id', 'blockchain_tx_hash', 'block_number', 'onchain_status', 'occurred_at',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'balance_after' => 'integer',
            'occurred_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (self $tx) {
            $illegal = array_diff(array_keys($tx->getDirty()), self::MUTABLE);
            if ($illegal) {
                throw new LogicException('Ledger tidak dapat diubah: '.implode(', ', $illegal));
            }
        });

        static::deleting(function () {
            throw new LogicException('Catatan ledger tidak dapat dihapus.');
        });
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(Batch::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function label(): string
    {
        return self::LABELS[$this->type] ?? $this->type;
    }

    public function isIncoming(): bool
    {
        return in_array($this->type, self::INCOMING, true);
    }

    /** Perubahan saldo bertanda (+/-). */
    public function signedQuantity(): int
    {
        return $this->isIncoming() ? $this->quantity : -$this->quantity;
    }

    public function isConfirmed(): bool
    {
        return $this->onchain_status === 'confirmed';
    }
}

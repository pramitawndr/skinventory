<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Batch extends Model
{
    protected $fillable = [
        'product_id', 'batch_code', 'manufacturing_date', 'expiry_date',
        'initial_stock', 'quantity', 'status',
        'onchain_status', 'onchain_tx_hash', 'onchain_block',
    ];

    protected function casts(): array
    {
        return [
            'manufacturing_date' => 'date',
            'expiry_date' => 'date',
            'initial_stock' => 'integer',
            'quantity' => 'integer',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(StockTransaction::class);
    }

    /** Sisa hari sampai kedaluwarsa (negatif bila sudah lewat). */
    public function daysLeft(): int
    {
        return (int) today()->diffInDays($this->expiry_date, false);
    }

    /** expired | soon | safe */
    public function expiryState(): string
    {
        $d = $this->daysLeft();

        return match (true) {
            $d < 0 => 'expired',
            $d <= config('skinventory.soon_days') => 'soon',
            default => 'safe',
        };
    }

    public function isOnchain(): bool
    {
        return $this->onchain_status === 'confirmed';
    }

    public function scopeExpiringWithin(Builder $q, int $days): Builder
    {
        return $q->whereDate('expiry_date', '>=', today())
            ->whereDate('expiry_date', '<=', today()->addDays($days));
    }

    public function scopeExpired(Builder $q): Builder
    {
        return $q->whereDate('expiry_date', '<', today());
    }

    public function scopeSafe(Builder $q): Builder
    {
        return $q->whereDate('expiry_date', '>', today()->addDays(config('skinventory.soon_days')));
    }
}

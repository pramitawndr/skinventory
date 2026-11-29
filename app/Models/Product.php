<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Product extends Model
{
    public const CATEGORIES = ['Serum', 'Toner', 'Pembersih', 'Pelembab', 'Tabir Surya', 'Krim Mata', 'Masker'];

    protected $fillable = [
        'sku', 'name', 'brand', 'category', 'size', 'unit', 'bpom_number',
        'min_stock', 'description', 'is_active',
        'onchain_status', 'onchain_tx_hash', 'onchain_block',
    ];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'min_stock' => 'integer'];
    }

    public function batches(): HasMany
    {
        return $this->hasMany(Batch::class);
    }

    /** Total stok = jumlah saldo seluruh batch. Memakai withSum('batches','quantity') bila tersedia. */
    public function getTotalStockAttribute(): int
    {
        return (int) ($this->attributes['batches_sum_quantity'] ?? $this->batches()->sum('quantity'));
    }

    public function isLowStock(): bool
    {
        return $this->total_stock < $this->min_stock;
    }

    public function isOnchain(): bool
    {
        return $this->onchain_status === 'confirmed';
    }
}

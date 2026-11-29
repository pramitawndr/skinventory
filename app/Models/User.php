<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;

#[Fillable(['name', 'email', 'password', 'role', 'wallet_address', 'is_active'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    public const ROLE_ADMIN = 'admin';
    public const ROLE_PETUGAS = 'petugas';
    public const ROLE_AUDITOR = 'auditor';

    public const ROLES = [
        self::ROLE_ADMIN => 'Admin',
        self::ROLE_PETUGAS => 'Petugas Gudang',
        self::ROLE_AUDITOR => 'Auditor / Manajer',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
    }

    public function isAuditor(): bool
    {
        return $this->role === self::ROLE_AUDITOR;
    }

    public function isAdmin(): bool
    {
        return $this->role === self::ROLE_ADMIN;
    }

    public function isPetugas(): bool
    {
        return $this->role === self::ROLE_PETUGAS;
    }

    /** Petugas Gudang: mencatat stok masuk/keluar dan mengajukan penyesuaian stok. */
    public function canRecordStock(): bool
    {
        return $this->isPetugas();
    }

    /** Admin & Auditor/Manajer: melihat dan mengekspor laporan. */
    public function canViewReports(): bool
    {
        return in_array($this->role, [self::ROLE_ADMIN, self::ROLE_AUDITOR], true);
    }

    public function roleLabel(): string
    {
        return self::ROLES[$this->role] ?? ucfirst($this->role);
    }

    public function initials(): string
    {
        return Str::of($this->name)->explode(' ')->filter()->take(2)
            ->map(fn ($w) => Str::upper(Str::substr($w, 0, 1)))->implode('');
    }

    public function setWalletAddressAttribute(?string $value): void
    {
        $this->attributes['wallet_address'] = $value ? strtolower(trim($value)) : null;
    }

    public function shortWallet(): ?string
    {
        return $this->wallet_address ? self::shorten($this->wallet_address) : null;
    }

    public static function shorten(string $value, int $head = 6, int $tail = 4): string
    {
        return strlen($value) > $head + $tail + 3
            ? substr($value, 0, $head).'...'.substr($value, -$tail)
            : $value;
    }
}

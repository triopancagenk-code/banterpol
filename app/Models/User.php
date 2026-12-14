<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;

class User extends Authenticatable
{
    use HasFactory, Notifiable;

    protected $fillable = [
        'name',
        'email',
        'email_verified_at',
        'google_id',
        'phone',
        'role',
        'is_active',
        'avatar',
        'password',
        'password_set_at',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password_set_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Dapatkan URL foto profil yang valid (mendukung Google avatar URL maupun local storage upload).
     */
    public function getAvatarUrlAttribute(): ?string
    {
        if (empty($this->avatar)) {
            return null;
        }

        if (Str::startsWith($this->avatar, ['http://', 'https://'])) {
            return $this->avatar;
        }

        return asset('storage/' . $this->avatar);
    }

    /**
     * Memeriksa apakah pengguna sudah pernah mengatur kata sandi sendiri.
     * Jika pengguna mendaftar melalui Google dan belum pernah membuat kata sandi, bernilai false.
     */
    public function hasSetPassword(): bool
    {
        if (empty($this->google_id)) {
            return true;
        }

        return !is_null($this->password_set_at);
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin' || $this->role === 'direktur' || $this->email === 'admin' || $this->email === 'admin_001' || $this->email === 'direktur' || $this->email === 'direktur@banterpool.net' || $this->isThreeFive() || $this->isBanterpoolAdmin();
    }

    public function isThreeFive(): bool
    {
        $email = strtolower($this->email ?? '');
        $username = strtolower(explode('@', $email)[0]);
        return str_contains($username, 'threefive') || $username === 'admin' || $username === 'admin_001' || $email === 'threefive@banterpool.net' || $email === 'threefive@35.net';
    }

    public function isBanterpoolAdmin(): bool
    {
        if ($this->isThreeFive()) {
            return false;
        }

        $email = strtolower($this->email ?? '');
        $username = strtolower(explode('@', $email)[0]);
        return str_contains($username, 'banterpol') || str_contains($username, 'banterpool');
    }

    public function isDirektur(): bool
    {
        return $this->role === 'direktur' || $this->email === 'direktur' || $this->email === 'direktur@banterpool.net';
    }

    public function isTechnician(): bool
    {
        return $this->role === 'technician' || $this->role === 'teknisi' || $this->isAdmin() || strtolower($this->email) === 'admindaily' || strtolower($this->email) === 'admindaily@banterpool.net';
    }

    public function isCollector(): bool
    {
        return $this->role === 'collector' || $this->role === 'kolektor' || $this->isAdmin();
    }

    public function assignedOrders()
    {
        return $this->hasMany(Order::class, 'technician_id');
    }

    /**
     * Memeriksa apakah pengguna sudah berlangganan layanan internet aktif di sistem.
     */
    public function isSubscribed(): bool
    {
        // 1. Cek pesanan yang sudah selesai atau berstatus pelanggan aktif
        $hasActiveOrder = Order::where(function ($q) {
            $q->where('user_id', $this->id)
              ->orWhere('customer_email', $this->email);
            if (!empty($this->phone)) {
                $q->orWhere('customer_phone', $this->phone);
            }
        })
        ->where(function ($q) {
            $q->whereIn('status', ['Selesai', 'Selesai / Aktif', 'Aktif', 'selesai', 'aktif', 'Non-Aktif', 'non-aktif', 'Isolir', 'isolir'])
              ->orWhere('order_number', 'like', 'PLG-%');
        })
        ->exists();

        if ($hasActiveOrder) {
            return true;
        }

        $hasBillType = \App\Services\BillingService::hasBillTypeColumn();

        // 2. Cek apakah pengguna memiliki catatan tagihan layanan bulanan (bukan sekadar pembayaran pemasangan baru)
        return Bill::where(function ($q) {
            $q->where('user_id', $this->id)
              ->orWhere('customer_email', $this->email);
            if (!empty($this->phone)) {
                $q->orWhere('customer_phone', $this->phone);
            }
        })
        ->where('bill_number', 'not like', 'PSG-%')
        ->when($hasBillType, function ($q) {
            $q->where(function ($t) {
                $t->whereNull('bill_type')->orWhere('bill_type', '!=', 'installation');
            });
        })
        ->exists();
    }
}

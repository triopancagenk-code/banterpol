<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Bill extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'bill_number',
        'bill_type',
        'order_id',
        'customer_name',
        'customer_phone',
        'customer_email',
        'address',
        'package_name',
        'speed',
        'period',
        'due_date',
        'bill_date',
        'amount',
        'tax',
        'total',
        'status',
        'payment_method',
        'paid_at',
        'collected_by',
        'collector_notes',
        'receipt_number',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'tax' => 'decimal:2',
            'total' => 'decimal:2',
            'paid_at' => 'datetime',
        ];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    public function getVirtualAccountAttribute(): string
    {
        if ($this->relationLoaded('order') && $this->order && !empty($this->order->virtual_account)) {
            return $this->order->virtual_account;
        }

        if (!empty($this->order_id)) {
            try {
                if ($this->order && !empty($this->order->virtual_account)) {
                    return $this->order->virtual_account;
                }
            } catch (\Throwable $e) {}
        }

        return Order::generateVirtualAccount($this->customer_phone);
    }

    /**
     * Cek apakah catatan ini merupakan Pembayaran Pemasangan (bukan tagihan bulanan rutin).
     */
    public function isInstallationBill(): bool
    {
        $type = strtolower(trim((string) ($this->bill_type ?? '')));
        if ($type === 'installation') {
            return true;
        }

        if (str_starts_with((string) $this->bill_number, 'PSG-')) {
            return true;
        }

        return stripos((string) $this->period, 'Biaya Pemasangan') !== false;
    }

    /**
     * Cek apakah pesanan terkait tagihan ini sudah berstatus 'Selesai' / 'Selesai / Aktif'.
     * Tagihan maupun pembayaran pemasangan pada monitoring tagihan HANYA muncul jika pesanan sudah selesai dipasang.
     */
    public function isOrderCompleted(): bool
    {
        if (!$this->order_id) {
            return true;
        }

        $order = $this->order ?: Order::find($this->order_id);
        if (!$order) {
            return true;
        }

        return $order->isCompletedCustomer();
    }

    /**
     * Scope query untuk tagihan yang siap tampil di Monitoring Tagihan & Rekap Pembayaran:
     * - Mengikuti Data Pelanggan (pesanan sudah berstatus 'Selesai' / aktif).
     * - Tagihan Lunas & Pembayaran Pemasangan (PSG- / bill_type = 'installation') langsung muncul setelah pesanan selesai.
     * - Tagihan Bulanan (INV-) terbit sesuai jadwal tanggal 5 bulan tersebut.
     */
    public function scopeActiveForMonitoring($query)
    {
        $now = now('Asia/Jakarta');
        $nextMonthKey = $now->copy()->addMonth()->format('Ym');
        $hasBillType = \App\Services\BillingService::hasBillTypeColumn();

        return $query->where(function ($q) {
            $q->whereNull('order_id')
              ->orWhereHas('order', function ($oq) {
                  $oq->forCustomerData();
              });
        })->where(function ($q) use ($now, $nextMonthKey, $hasBillType) {
            // Tagihan Lunas & Pembayaran Pemasangan (setelah order Selesai) selalu tampil
            $q->where('status', 'Lunas')
              ->orWhere('bill_number', 'like', 'PSG-%');

            if ($hasBillType) {
                $q->orWhere('bill_type', 'installation');
            }

            $q->orWhere(function ($uq) use ($now, $nextMonthKey) {
                // Tagihan bulanan belum lunas untuk bulan mendatang hanya terbit mulai tgl 5 bulan tersebut
                $currentMonthKey = $now->format('Ym');
                if ($now->day < 5) {
                    $uq->where('bill_number', '<', "INV-{$currentMonthKey}-");
                } else {
                    $uq->where('bill_number', '<', "INV-{$nextMonthKey}-");
                }
            });
        });
    }
}

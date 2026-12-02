<?php

namespace App\Services;

use App\Models\Bill;
use App\Models\Order;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class BillingService
{
    /**
     * Cek apakah kolom bill_type sudah tersedia di tabel bills.
     */
    public static function hasBillTypeColumn(): bool
    {
        try {
            return Schema::hasColumn('bills', 'bill_type');
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Memastikan kolom bill_type tersedia di tabel bills (self-healing migration).
     */
    public static function ensureBillTypeColumnExists(): bool
    {
        try {
            if (!Schema::hasColumn('bills', 'bill_type')) {
                Schema::table('bills', function (Blueprint $table) {
                    $table->string('bill_type', 30)->default('monthly')->after('bill_number')->index();
                });
            }
            return true;
        } catch (\Throwable $e) {
            Log::warning('Self-healing check kolom bill_type: ' . $e->getMessage());
            return self::hasBillTypeColumn();
        }
    }

    /**
     * Parsing string tanggal jatuh tempo ke objek Carbon (batas pembayaran maksimal tanggal 20).
     */
    public static function parseDueDate(string $dueDateStr): Carbon
    {
        $idToEn = [
            'Januari' => 'January', 'Februari' => 'February', 'Maret' => 'March',
            'April' => 'April', 'Mei' => 'May', 'Juni' => 'June',
            'Juli' => 'July', 'Agustus' => 'August', 'September' => 'September',
            'Oktober' => 'October', 'November' => 'November', 'Desember' => 'December',
            'Jan' => 'Jan', 'Feb' => 'Feb', 'Mar' => 'Mar', 'Apr' => 'Apr',
            'Agu' => 'Aug', 'Ags' => 'Aug', 'Sep' => 'Sep', 'Okt' => 'Oct',
            'Nov' => 'Nov', 'Des' => 'Dec'
        ];

        $cleaned = trim($dueDateStr);
        foreach ($idToEn as $id => $en) {
            $cleaned = preg_replace('/\b' . $id . '\b/i', $en, $cleaned);
        }

        try {
            $carbon = Carbon::parse($cleaned);
            return $carbon->day(20);
        } catch (\Exception $e) {
            return now('Asia/Jakarta')->day(20);
        }
    }

    /**
     * Memeriksa apakah pesanan merupakan pemesanan baru pada bulan berjalan/mendatang.
     * Pelanggan yang baru memesan pada bulan berjalan HANYA muncul di Data Pelanggan,
     * dan tagihannya untuk data pelanggan baru, baru akan muncul bulan depan.
     */
    public static function isNewOrderInCurrentOrFutureMonth(Order $customer, ?Carbon $targetMonth = null): bool
    {
        $targetMonth = $targetMonth ? $targetMonth->copy()->startOfMonth() : now('Asia/Jakarta')->startOfMonth();

        // 1. Data pelanggan yang sudah ada (kode PLG- atau BTR-) bukan merupakan pesanan baru
        if (str_starts_with((string)$customer->order_number, 'PLG-') || str_starts_with((string)$customer->order_number, 'BTR-')) {
            return false;
        }

        // 2. Jika bukan format pesanan baru (ORD-), maka dianggap sebagai data pelanggan yang sudah ada
        if (!str_starts_with((string)$customer->order_number, 'ORD-')) {
            return false;
        }

        // 3. Jika pelanggan sudah memiliki riwayat tagihan Lunas, berarti bukan lagi pemesanan baru yang menunggu tagihan pertama
        if (Bill::where('order_id', $customer->id)->where('status', 'Lunas')->exists()) {
            return false;
        }

        // 4. Jika pelanggan sudah memiliki tagihan untuk bulan target, berarti tagihan sudah aktif diterbitkan
        $dueDateStr = '20 ' . $targetMonth->translatedFormat('M Y');
        if (Bill::where('order_id', $customer->id)
                ->where(function ($q) use ($dueDateStr, $targetMonth) {
                    $q->where('due_date', $dueDateStr)
                      ->orWhere('period', 'like', '%' . $targetMonth->translatedFormat('M Y') . '%');
                })->exists()) {
            return false;
        }

        // 5. Periksa tanggal dari order_number jika ada format ORD-YYYYMM
        if (preg_match('/ORD-(\d{4})(\d{2})/', (string)$customer->order_number, $matches)) {
            $orderNumMonthKey = $matches[1] . '-' . $matches[2];
            if ($orderNumMonthKey < $targetMonth->format('Y-m')) {
                return false; // Pesanan dari bulan sebelumnya, bukan pesanan baru bulan ini
            }
        }

        // 4. Untuk pesanan baru (ORD-): periksa tanggal pemesanan atau tanggal pemasangan
        $orderDate = null;
        if (!empty($customer->installed_at)) {
            $orderDate = Carbon::parse($customer->installed_at);
        } elseif (!empty($customer->installation_date)) {
            $orderDate = Carbon::parse($customer->installation_date);
        } elseif (!empty($customer->created_at)) {
            $orderDate = Carbon::parse($customer->created_at);
        }

        if (!$orderDate) {
            return true;
        }

        // Jika bulan pemesanan / pemasangan sama atau setelah bulan target,
        // maka tergolong pelanggan yang baru memesan (tagihan baru muncul bulan depan)
        return $orderDate->format('Y-m') >= $targetMonth->format('Y-m');
    }

    /**
     * Menerbitkan catatan Pembayaran Pemasangan ketika status pemasangan pelanggan baru selesai.
     * Terpisah dari tagihan bulanan rutin (menggunakan nomor PSG-YYYYMM-XXX dan bill_type = 'installation').
     */
    public static function generateInstallationBillForOrder(Order $order, bool $respectOrderPaidStatus = false): ?Bill
    {
        if (in_array(strtolower(trim((string) $order->status)), ['dibatalkan', 'batal'])) {
            return null;
        }

        // Hanya terbitkan ketika status pemasangan sudah Selesai / Aktif (bukan saat masih menunggu / dipasang)
        if (!$order->isCompletedCustomer()) {
            return null;
        }

        // Untuk pelanggan migrasi/lama (PLG-), gunakan alur tagihan bulanan standar
        if (str_starts_with((string) $order->order_number, 'PLG-') || str_starts_with((string) $order->order_number, 'BTR-PLG-')) {
            return self::generateBillForOrder($order);
        }

        // Pastikan idempoten: jika pembayaran/tagihan untuk order ini sudah ada, kembalikan yang ada
        $existingBill = Bill::where('order_id', $order->id)->first();
        if ($existingBill) {
            return $existingBill;
        }

        $hasBillType = self::ensureBillTypeColumnExists();
        $now = now('Asia/Jakarta');

        // Nomor referensi pembayaran pemasangan unik: PSG-YYYYMM-XXX
        $prefix = 'PSG-' . $now->format('Ym') . '-';
        $latestBill = Bill::where('bill_number', 'like', "{$prefix}%")
            ->orderBy('id', 'desc')
            ->first();

        $nextSeq = 1;
        if ($latestBill) {
            $parts = explode('-', $latestBill->bill_number);
            $lastPart = end($parts);
            if (is_numeric($lastPart)) {
                $nextSeq = (int) $lastPart + 1;
            }
        }

        $billNumber = $prefix . str_pad($nextSeq, 3, '0', STR_PAD_LEFT);
        while (Bill::where('bill_number', $billNumber)->exists()) {
            $nextSeq++;
            $billNumber = $prefix . str_pad($nextSeq, 3, '0', STR_PAD_LEFT);
        }

        $packageName = $order->package_name ?: 'Paket 20 Mbps';
        $basePrice = (float) $order->price;
        if ($basePrice <= 0) {
            if (str_contains($packageName, '50')) {
                $basePrice = 220000;
            } elseif (str_contains($packageName, '30')) {
                $basePrice = 165000;
            } else {
                $basePrice = 110000;
            }
        }

        $installFee = (float) ($order->installation_fee ?? 0);
        $amount = $basePrice + $installFee;
        $tax = (float) ($order->tax ?? 0);
        $total = ((float) $order->total > 0) ? (float) $order->total : ($amount + $tax);

        $speed = $order->speed;
        if (empty($speed)) {
            if (str_contains($packageName, '50')) {
                $speed = '50 Mbps';
            } elseif (str_contains($packageName, '30')) {
                $speed = '30 Mbps';
            } else {
                $speed = '20 Mbps';
            }
        }

        $userId = $order->user_id;
        if (!$userId && !empty($order->customer_email) && $order->customer_email !== '-') {
            $userId = User::where('email', $order->customer_email)->value('id');
        }

        $billDateStr = $now->translatedFormat('d M Y');
        $dueDateStr = !empty($order->installation_date)
            ? Carbon::parse($order->installation_date)->translatedFormat('d M Y')
            : $now->translatedFormat('d M Y');

        $isPaid = $respectOrderPaidStatus && strtolower(trim((string) $order->payment_status)) === 'lunas';

        $data = [
            'user_id' => $userId,
            'bill_number' => $billNumber,
            'order_id' => $order->id,
            'customer_name' => $order->customer_name,
            'customer_phone' => $order->customer_phone,
            'customer_email' => $order->customer_email,
            'address' => $order->address,
            'package_name' => $packageName,
            'speed' => $speed,
            'period' => 'Biaya Pemasangan Baru (' . ($order->order_number ?: $now->translatedFormat('M Y')) . ')',
            'due_date' => $dueDateStr,
            'bill_date' => $billDateStr,
            'amount' => $amount,
            'tax' => $tax,
            'total' => $total,
            'status' => $isPaid ? 'Lunas' : 'Belum Bayar',
            'payment_method' => $order->payment_method,
            'paid_at' => $isPaid ? $now : null,
            'collected_by' => $isPaid ? 'Verifikasi Admin' : null,
            'receipt_number' => $isPaid ? ('KWT-' . $now->format('Ym') . '-' . rand(100, 999)) : null,
            'collector_notes' => 'Pembayaran pemasangan baru (' . $packageName . ') - bukan tagihan bulanan.',
        ];

        if ($hasBillType) {
            $data['bill_type'] = 'installation';
        }

        return Bill::create($data);
    }

    /**
     * Menerbitkan tagihan pertama untuk pesanan baru / pendaftaran langganan.
     * Terbit tanggal 05, batas pembayaran maksimal selalu tanggal 20.
     */
    public static function generateBillForOrder(Order $order): ?Bill
    {
        // Pastikan idempoten: jika tagihan untuk order ini sudah ada, kembalikan yang ada
        $existingBill = Bill::where('order_id', $order->id)->first();
        if ($existingBill) {
            return $existingBill;
        }

        $now = now('Asia/Jakarta');
        $baseDate = $order->installed_at 
            ? Carbon::parse($order->installed_at) 
            : ($order->created_at ? Carbon::parse($order->created_at) : $now);

        // Jika hari ini >= 5, gunakan bulan sekarang; jika belum, gunakan bulan pemasangan
        $billMonth = ($now->day >= 5) ? $now->copy()->startOfMonth() : $baseDate->copy()->startOfMonth();

        // Tanggal tagihan terbit: selalu tanggal 05
        $billDateStr = '05 ' . $billMonth->translatedFormat('M Y');

        // Jatuh tempo: selalu tanggal 20 setiap bulannya
        $dueDateStr = '20 ' . $billMonth->translatedFormat('M Y');

        // Periode langganan: 1 bulan penuh
        $periodEnd = $billMonth->copy()->endOfMonth();
        $periodStr = '01 ' . $billMonth->translatedFormat('M Y') . ' – ' . $periodEnd->translatedFormat('d M Y');

        // Nomor invoice terformat unik: INV-YYYYMM-XXX
        $prefix = 'INV-' . $billMonth->format('Ym') . '-';
        $latestBill = Bill::where('bill_number', 'like', "{$prefix}%")
            ->orderBy('id', 'desc')
            ->first();

        $nextSeq = 1;
        if ($latestBill) {
            $parts = explode('-', $latestBill->bill_number);
            $lastPart = end($parts);
            if (is_numeric($lastPart)) {
                $nextSeq = (int) $lastPart + 1;
            }
        }

        $billNumber = $prefix . str_pad($nextSeq, 3, '0', STR_PAD_LEFT);
        while (Bill::where('bill_number', $billNumber)->exists()) {
            $nextSeq++;
            $billNumber = $prefix . str_pad($nextSeq, 3, '0', STR_PAD_LEFT);
        }

        $amount = (float) $order->price;
        if ($amount <= 0) {
            if (str_contains($order->package_name, '50')) {
                $amount = 220000;
            } elseif (str_contains($order->package_name, '30')) {
                $amount = 165000;
            } else {
                $amount = 110000;
            }
        }
        $tax = (float) ($order->tax ?? 0);
        $total = $amount + $tax;

        $speed = $order->speed;
        if (empty($speed)) {
            if (str_contains($order->package_name, '50')) {
                $speed = '50 Mbps';
            } elseif (str_contains($order->package_name, '30')) {
                $speed = '30 Mbps';
            } else {
                $speed = '20 Mbps';
            }
        }

        $userId = $order->user_id;
        if (!$userId && !empty($order->customer_email) && $order->customer_email !== '-') {
            $userId = User::where('email', $order->customer_email)->value('id');
        }

        // Status: jika hari ini sudah melewati tanggal 20, status Jatuh Tempo, sebaliknya Belum Bayar
        $status = ($now->day > 20) ? 'Jatuh Tempo' : 'Belum Bayar';

        $hasBillType = self::ensureBillTypeColumnExists();

        $billData = [
            'user_id' => $userId,
            'bill_number' => $billNumber,
            'order_id' => $order->id,
            'customer_name' => $order->customer_name,
            'customer_phone' => $order->customer_phone,
            'customer_email' => $order->customer_email,
            'address' => $order->address,
            'package_name' => $order->package_name ?: 'Paket 20 Mbps',
            'speed' => $speed,
            'period' => $periodStr,
            'due_date' => $dueDateStr,
            'bill_date' => $billDateStr,
            'amount' => $amount,
            'tax' => $tax,
            'total' => $total,
            'status' => $status,
            'collector_notes' => 'Tagihan langganan. Terbit tanggal 05, batas bayar maksimal tanggal 20 (' . $dueDateStr . ').',
        ];

        if ($hasBillType) {
            $billData['bill_type'] = 'monthly';
        }

        $bill = Bill::create($billData);

        return $bill;
    }

    /**
     * Menerbitkan tagihan untuk bulan selanjutnya setelah suatu tagihan dinyatakan 'Lunas'.
     * Terbit tanggal 05 bulan berikutnya, batas pembayaran tanggal 20 bulan berikutnya.
     */
    public static function generateNextBillForPaidBill(Bill $paidBill): Bill
    {
        $currentDue = self::parseDueDate($paidBill->due_date ?: ($paidBill->paid_at ? $paidBill->paid_at->format('d M Y') : now()->format('d M Y')));
        $nextMonth = $currentDue->copy()->addMonth()->startOfMonth();

        $now = now('Asia/Jakarta');
        // Tagihan bulan berikutnya baru terbit pada tanggal 5 bulan tersebut
        if ($now->format('Y-m') < $nextMonth->format('Y-m') || ($now->format('Y-m') === $nextMonth->format('Y-m') && $now->day < 5)) {
            return $paidBill;
        }

        $nextBillDateStr = '05 ' . $nextMonth->translatedFormat('M Y');
        $nextDueDateStr = '20 ' . $nextMonth->translatedFormat('M Y');

        // Cek apakah tagihan dengan due_date tersebut sudah pernah dibuat untuk order / customer ini
        $existingNextBill = Bill::where(function ($q) use ($paidBill) {
            if ($paidBill->order_id) {
                $q->where('order_id', $paidBill->order_id);
            } else {
                $q->where('customer_email', $paidBill->customer_email)
                  ->orWhere('customer_name', $paidBill->customer_name);
            }
        })
        ->where('due_date', $nextDueDateStr)
        ->first();

        if ($existingNextBill) {
            return $existingNextBill;
        }

        // Nomor invoice terformat unik: INV-YYYYMM-XXX
        $prefix = 'INV-' . $nextMonth->format('Ym') . '-';
        $latestBill = Bill::where('bill_number', 'like', "{$prefix}%")
            ->orderBy('id', 'desc')
            ->first();

        $nextSeq = 1;
        if ($latestBill) {
            $parts = explode('-', $latestBill->bill_number);
            $lastPart = end($parts);
            if (is_numeric($lastPart)) {
                $nextSeq = (int) $lastPart + 1;
            }
        }

        $billNumber = $prefix . str_pad($nextSeq, 3, '0', STR_PAD_LEFT);
        while (Bill::where('bill_number', $billNumber)->exists()) {
            $nextSeq++;
            $billNumber = $prefix . str_pad($nextSeq, 3, '0', STR_PAD_LEFT);
        }

        $periodEnd = $nextMonth->copy()->endOfMonth();
        $periodStr = '01 ' . $nextMonth->translatedFormat('M Y') . ' – ' . $periodEnd->translatedFormat('d M Y');

        $now = now('Asia/Jakarta');
        $status = ($now->greaterThan($nextMonth->copy()->day(20)->endOfDay())) ? 'Jatuh Tempo' : 'Belum Bayar';

        $nextBill = Bill::create([
            'user_id' => $paidBill->user_id,
            'bill_number' => $billNumber,
            'order_id' => $paidBill->order_id,
            'customer_name' => $paidBill->customer_name,
            'customer_phone' => $paidBill->customer_phone,
            'customer_email' => $paidBill->customer_email,
            'address' => $paidBill->address,
            'package_name' => $paidBill->package_name,
            'speed' => $paidBill->speed,
            'period' => $periodStr,
            'due_date' => $nextDueDateStr,
            'bill_date' => $nextBillDateStr,
            'amount' => $paidBill->amount,
            'tax' => $paidBill->tax,
            'total' => $paidBill->total,
            'status' => $status,
            'collector_notes' => 'Tagihan bulan selanjutnya setelah pelunasan ' . $paidBill->bill_number . '. Terbit tanggal 05, jatuh tempo tanggal 20 (' . $nextDueDateStr . ').',
        ]);

        return $nextBill;
    }

    /**
     * Sinkronisasi Tagihan Bulanan Berdasarkan Data Pelanggan (Master Data):
     * - Setiap tanggal 5 setiap bulannya: tagihan diterbitkan otomatis untuk seluruh pelanggan di Data Pelanggan.
     * - Tanggal tagihan (bill_date): 05 [Bulan] [Tahun].
     * - Batas pembayaran maksimal (due_date / jatuh tempo): 20 [Bulan] [Tahun].
     * - Periode pemakaian (period): 01 [Bulan] [Tahun] – [Akhir Bulan] [Bulan] [Tahun].
     * - Status otomatis:
     *   * Jika hari ini <= 20: 'Belum Bayar' (atau 'Menunggu Verifikasi')
     *   * Jika hari ini > 20: 'Jatuh Tempo'
     *   * Jika sudah bayar / diverifikasi: 'Lunas' (otomatis masuk ke Rekap Pembayaran)
     */
    public static function syncMonthlyBillsFromDataPelanggan($now = null, bool $forceAll = false): int
    {
        if ($now instanceof \DateTimeInterface) {
            $now = Carbon::parse($now->format('Y-m-d H:i:s'))->setTimezone('Asia/Jakarta');
        } else {
            $now = now('Asia/Jakarta');
        }
        $createdCount = 0;

        // Tagihan bulanan untuk pelanggan yang sudah ada (terbit tgl 05, jatuh tempo tgl 20)
        $month = $now->copy()->startOfMonth();
        $billDateStr = '05 ' . $month->translatedFormat('M Y');
        $dueDateStr = '20 ' . $month->translatedFormat('M Y');
        $periodEnd = $month->copy()->endOfMonth();
        $periodStr = '01 ' . $month->translatedFormat('M Y') . ' – ' . $periodEnd->translatedFormat('d M Y');

        $monthPrefix = 'INV-' . $month->format('Ym') . '-';
        $customers = Order::forCustomerData()->get();

        foreach ($customers as $customer) {
            // Monitoring Tagihan mengikuti Data Pelanggan:
            // Seluruh pelanggan yang terdaftar di Data Pelanggan diterbitkan tagihan bulanan pada bulan berjalan.

            // Cari apakah sudah ada tagihan / pembayaran pemasangan untuk pelanggan ini pada bulan berjalan berdasarkan order_id unik
            $monthPrefixInstall = 'PSG-' . $month->format('Ym') . '-';
            $hasBillType = self::hasBillTypeColumn();

            $existingBill = Bill::where('order_id', $customer->id)
                ->where(function ($q) use ($dueDateStr, $month, $monthPrefixInstall, $hasBillType) {
                    $q->where('due_date', $dueDateStr)
                      ->orWhere('period', 'like', '%' . $month->translatedFormat('M Y') . '%')
                      ->orWhere('bill_number', 'like', "{$monthPrefixInstall}%");

                    if ($hasBillType) {
                        $q->orWhere(function ($instQ) use ($month) {
                            $instQ->where('bill_type', 'installation')
                                  ->whereYear('created_at', $month->year)
                                  ->whereMonth('created_at', $month->month);
                        });
                    }
                })->first();

            // Jika belum ada berdasarkan order_id, cari apakah ada tagihan manual (order_id null) milik pelanggan ini
            if (!$existingBill) {
                $existingBill = Bill::whereNull('order_id')
                    ->where(function ($q) use ($customer) {
                        $q->where('customer_name', $customer->customer_name);
                        if (!empty($customer->customer_phone) && $customer->customer_phone !== '-') {
                            $q->orWhere('customer_phone', $customer->customer_phone);
                        }
                    })
                    ->where(function ($q) use ($dueDateStr, $month) {
                        $q->where('due_date', $dueDateStr)
                          ->orWhere('period', 'like', '%' . $month->translatedFormat('M Y') . '%');
                    })->first();

                if ($existingBill) {
                    $existingBill->order_id = $customer->id;
                    $existingBill->save();
                }
            }

            if ($existingBill) {
                    if ($existingBill->isInstallationBill()) {
                        continue;
                    }
                    // Update due_date jika masih format tanggal lama
                    if (!preg_match('/^20\s+/i', (string) $existingBill->due_date)) {
                        $existingBill->due_date = $dueDateStr;
                    }
                    // Jika belum bayar dan hari ini > 20, update status ke 'Jatuh Tempo'
                    if ($existingBill->status === 'Belum Bayar' && $now->day > 20) {
                        $existingBill->status = 'Jatuh Tempo';
                    }
                    if (empty($existingBill->bill_date)) {
                        $existingBill->bill_date = $billDateStr;
                    }
                    $existingBill->save();
                } else {
                    // Buat tagihan baru bulan berjalan untuk pelanggan ini
                    $seq = Bill::where('bill_number', 'like', "{$monthPrefix}%")->count() + 1;
                    $billNumber = $monthPrefix . str_pad($seq, 3, '0', STR_PAD_LEFT);
                    while (Bill::where('bill_number', $billNumber)->exists()) {
                        $seq++;
                        $billNumber = $monthPrefix . str_pad($seq, 3, '0', STR_PAD_LEFT);
                    }

                    $amount = (float) $customer->price;
                    if ($amount <= 0) {
                        if (str_contains($customer->package_name, '50')) {
                            $amount = 220000;
                        } elseif (str_contains($customer->package_name, '30')) {
                            $amount = 165000;
                        } else {
                            $amount = 110000;
                        }
                    }

                    $speed = $customer->speed;
                    if (empty($speed)) {
                        if (str_contains($customer->package_name, '50')) {
                            $speed = '50 Mbps';
                        } elseif (str_contains($customer->package_name, '30')) {
                            $speed = '30 Mbps';
                        } else {
                            $speed = '20 Mbps';
                        }
                    }

                    $tax = (float) ($customer->tax ?? 0);
                    $total = $amount + $tax;
                    $status = ($now->day > 20) ? 'Jatuh Tempo' : 'Belum Bayar';

                    Bill::create([
                        'user_id' => $customer->user_id,
                        'bill_number' => $billNumber,
                        'order_id' => $customer->id,
                        'customer_name' => $customer->customer_name,
                        'customer_phone' => $customer->customer_phone,
                        'customer_email' => $customer->customer_email,
                        'address' => $customer->address,
                        'package_name' => $customer->package_name ?: 'Paket 20 Mbps',
                        'speed' => $speed,
                        'period' => $periodStr,
                        'due_date' => $dueDateStr,
                        'bill_date' => $billDateStr,
                        'amount' => $amount,
                        'tax' => $tax,
                        'total' => $total,
                        'status' => $status,
                        'payment_method' => null,
                        'collector_notes' => 'Tagihan bulanan per tanggal 05. Batas bayar tanggal 20 (' . $dueDateStr . ').',
                    ]);

                    $createdCount++;
                }
            }

        // Periksa dan perbarui status semua tagihan aktif yang melewati tanggal jatuh tempo
        self::updateOverdueBills($now);

        // Pastikan semua tagihan jatuh temponya berada pada tanggal 20
        self::normalizeAllBillDueDates();

        return $createdCount;
    }

    /**
     * Update tagihan 'Belum Bayar' menjadi 'Jatuh Tempo' jika hari ini sudah melewati tanggal 20.
     */
    public static function updateOverdueBills(?Carbon $now = null): int
    {
        $now = $now ? $now->copy()->setTimezone('Asia/Jakarta') : now('Asia/Jakarta');
        $bills = Bill::where('status', 'Belum Bayar')->get();
        $updated = 0;

        foreach ($bills as $bill) {
            if ($bill->isInstallationBill()) {
                continue;
            }
            $due = self::parseDueDate((string) $bill->due_date);
            if ($now->greaterThan($due->endOfDay())) {
                $bill->status = 'Jatuh Tempo';
                $bill->save();
                $updated++;
            }
        }

        return $updated;
    }

    /**
     * Sinkronisasi tagihan pelanggan (POV Pelanggan Web):
     * Sinkronkan tagihan bulanan dari data pelanggan.
     */
    public static function syncCustomerBills(User $user): void
    {
        self::syncMonthlyBillsFromDataPelanggan();
    }

    /**
     * Sinkronisasi tagihan pelanggan berdasarkan data kontak / order:
     */
    public static function syncCustomerBillsForCustomer(?string $customerEmail, ?string $customerName = null, ?string $customerPhone = null, ?int $orderId = null, ?int $userId = null): void
    {
        self::syncMonthlyBillsFromDataPelanggan();
    }

    /**
     * Sinkronisasi otomatis dari order pendaftaran dan master data pelanggan.
     */
    public static function syncCompletedOrdersWithoutBills(): int
    {
        return self::syncMonthlyBillsFromDataPelanggan();
    }

    /**
     * Pastikan semua tagihan jatuh temponya berada pada tanggal 20.
     */
    public static function normalizeAllBillDueDates(): int
    {
        $bills = Bill::all();
        $updated = 0;
        foreach ($bills as $bill) {
            if ($bill->isInstallationBill()) {
                continue;
            }
            $oldDue = trim((string) $bill->due_date);
            if (!empty($oldDue) && !preg_match('/^20\s+/i', $oldDue)) {
                $bill->due_date = preg_replace('/^\d{1,2}\s+/', '20 ', $oldDue);
                $bill->save();
                $updated++;
            }
        }
        return $updated;
    }
}

<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Admin\AdminController;
use App\Models\Bill;
use App\Models\Order;
use App\Models\Package;
use App\Services\BillingService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class HomeController extends Controller
{
    private function redirectIfStaff()
    {
        if (!auth()->check()) {
            return null;
        }

        if (auth()->user()->role === 'technician' || auth()->user()->role === 'teknisi') {
            return redirect()->route('teknisi.dashboard');
        }

        if (auth()->user()->role === 'collector' || auth()->user()->role === 'kolektor') {
            return redirect()->route('kolektor.dashboard');
        }

        return null;
    }

    public static function getUserExistingOrder(?User $user = null): ?Order
    {
        $user = $user ?: auth()->user();
        if (!$user) {
            return null;
        }

        return Order::where(function ($q) use ($user) {
            $q->where('user_id', $user->id)
              ->orWhere('customer_email', $user->email);
            if (!empty($user->phone)) {
                $q->orWhere('customer_phone', $user->phone);
            }
        })
        ->where('order_number', 'not like', 'PLG-%')
        ->whereNotIn('status', ['Dibatalkan', 'Batal'])
        ->latest('id')
        ->first();
    }

    public function index()
    {
        if ($redirect = $this->redirectIfStaff()) {
            return $redirect;
        }

        $existingOrder = self::getUserExistingOrder();

        return view('pages.home', compact('existingOrder'));
    }

    public function tentangKami()
    {
        return view('pages.tentang-kami');
    }

    public function paket()
    {
        // Jika pelanggan sudah berlangganan dan bukan admin, alihkan langsung ke halaman tagihan tanpa notifikasi
        if (auth()->check() && !auth()->user()->isAdmin() && auth()->user()->isSubscribed()) {
            return redirect()->route('tagihan');
        }

        try {
            $packages = Package::where('is_active', true)->get();
        } catch (\Exception $e) {
            $packages = collect();
        }

        $existingOrder = self::getUserExistingOrder();

        return view('pages.paket', compact('packages', 'existingOrder'));
    }

    public function tagihan(Request $request)
    {
        if (auth()->check()) {
            if (auth()->user()->role === 'collector' || auth()->user()->role === 'kolektor') {
                return redirect()->route('kolektor.tagihan');
            }
            if (auth()->user()->role === 'technician' || auth()->user()->role === 'teknisi') {
                return redirect()->route('teknisi.dashboard');
            }
        }

        $user = auth()->user();
        $statusFilter = $request->input('status', 'all');
        $search = $request->input('q', '');

        $isAdminUser = $user && ($user->isAdmin() || $user->role === 'admin' || $user->role === 'direktur');
        $rawPreviewEmail = trim((string) $request->input('customer_email', ''));
        $rawPreviewOrderId = (int) $request->input('order_id', 0);
        $hasExplicitPreview = ($rawPreviewEmail !== '' && $rawPreviewEmail !== '-') || $rawPreviewOrderId > 0;

        // Jika Admin masuk ke Web Pelanggan (/tagihan) tanpa pratinjau pelanggan tertentu,
        // halaman tagihan dikosongkan karena daftar seluruh tagihan hanya untuk akun masing-masing pelanggan / Admin Panel.
        if ($isAdminUser && !$hasExplicitPreview) {
            $activeBill = [
                'id' => '-',
                'package_name' => '-',
                'speed' => '-',
                'period' => '-',
                'due_date' => '-',
                'bill_date' => '-',
                'price' => '0',
                'tax' => '0',
                'total' => '0',
                'total_raw' => 0,
                'virtual_account' => '-',
                'status' => 'Lunas',
                'has_unpaid' => false,
            ];
            $historyBills = [];
            $bills = [];
            $counts = [
                'all' => 0,
                'menunggu' => 0,
                'belum_bayar' => 0,
                'lunas' => 0,
                'jatuh_tempo' => 0,
            ];
            $isAdminPreview = false;
            $adminPreviewCustomer = null;
            $availablePreviewCustomers = [];
            $inProgressOrder = null;
            $isNewlyPaidCustomer = false;
            $nextBillMonthName = null;
            $nextBillDateFormatted = null;

            return view('pages.tagihan', compact(
                'activeBill', 'historyBills', 'bills', 'statusFilter', 'search', 'counts',
                'isAdminPreview', 'adminPreviewCustomer', 'availablePreviewCustomers', 'inProgressOrder',
                'isNewlyPaidCustomer', 'nextBillMonthName', 'nextBillDateFormatted'
            ));
        }

        // Otomatis sinkronkan pesanan selesai agar tagihan terbit
        BillingService::syncCompletedOrdersWithoutBills();

        $isAdminPreview = false;
        $adminPreviewCustomer = null;
        $availablePreviewCustomers = [];
        $targetEmail = null;
        $targetName = null;
        $targetPhone = null;
        $targetOrderId = null;
        $targetUserId = null;

        // 1. Cek parameter eksplisit di URL query
        if ($rawPreviewEmail !== '' && $rawPreviewEmail !== '-') {
            $targetEmail = $rawPreviewEmail;
        }
        if ($rawPreviewOrderId > 0) {
            $targetOrderId = $rawPreviewOrderId;
        }

        // 2. Tentukan target pelanggan yang tagihannya sedang dilihat
        if ($isAdminUser) {
            // Admin meninjau POV Pelanggan tertentu via parameter eksplisit
            $isAdminPreview = true;

            $availablePreviewCustomers = Bill::select('customer_name', 'customer_email', 'customer_phone', 'order_id')
                ->whereNotNull('customer_email')
                ->where('customer_email', '!=', '')
                ->where('customer_email', '!=', '-')
                ->latest('id')
                ->get()
                ->unique(function ($item) {
                    return $item->order_id ?: ($item->customer_email . '|' . $item->customer_name);
                })
                ->values();

            $selectedCust = Bill::where(function ($q) use ($targetEmail, $targetOrderId) {
                    if ($targetOrderId) {
                        $q->where('order_id', $targetOrderId);
                    } elseif ($targetEmail) {
                        $q->where('customer_email', $targetEmail);
                    }
                })
                ->latest('id')
                ->first(['customer_name', 'customer_email', 'customer_phone', 'order_id']);

            if ($selectedCust) {
                $targetName = $selectedCust->customer_name;
                $targetPhone = $selectedCust->customer_phone;
                $targetEmail = $targetEmail ?: $selectedCust->customer_email;
                $targetOrderId = $targetOrderId ?: $selectedCust->order_id;
            }

            if ($targetName || $targetEmail) {
                $adminPreviewCustomer = [
                    'name' => $targetName ?: 'Pelanggan',
                    'email' => ($targetEmail && $targetEmail !== '-') ? $targetEmail : '-',
                    'phone' => ($targetPhone && $targetPhone !== '-') ? $targetPhone : '-',
                ];
            }
        } elseif ($user) {
            // User adalah Pelanggan (Customer)
            $targetUserId = $user->id;
            $targetEmail = $user->email;
            $targetName = $user->name;
            $targetPhone = $user->phone;

            // Cek dari session order jika baru selesai checkout
            if (session()->has('customer_order_id')) {
                $sessOrder = Order::find(session('customer_order_id'));
                if ($sessOrder) {
                    $targetOrderId = $sessOrder->id;
                    if ($sessOrder->customer_email) $targetEmail = $sessOrder->customer_email;
                    if ($sessOrder->customer_name) $targetName = $sessOrder->customer_name;
                    if ($sessOrder->customer_phone) $targetPhone = $sessOrder->customer_phone;
                }
            }
        } else {
            // Guest / Tanpa Login
            if (session()->has('customer_order_id')) {
                $sessOrder = Order::find(session('customer_order_id'));
                if ($sessOrder) {
                    $targetEmail = $sessOrder->customer_email;
                    $targetName = $sessOrder->customer_name;
                    $targetPhone = $sessOrder->customer_phone;
                    $targetOrderId = $sessOrder->id;
                }
            }

            // Jika guest mencari q tertentu (no invoice atau hp)
            if (!empty($search)) {
                $searchBill = Bill::where('bill_number', 'like', "%{$search}%")
                    ->orWhere('customer_phone', 'like', "%{$search}%")
                    ->orWhere('customer_email', 'like', "%{$search}%")
                    ->latest('id')
                    ->first();
                if ($searchBill) {
                    $targetEmail = $searchBill->customer_email;
                    $targetName = $searchBill->customer_name;
                    $targetPhone = $searchBill->customer_phone;
                    $targetOrderId = $searchBill->order_id;
                }
            }
        }

        // 3. Otomatis sinkronkan tagihan pelanggan (tagihan pendaftaran awal & tagihan bulan selanjutnya setelah lunas)
        if (!empty($targetEmail) || !empty($targetName) || !empty($targetPhone) || !empty($targetOrderId) || !empty($targetUserId)) {
            BillingService::syncCustomerBillsForCustomer($targetEmail, $targetName, $targetPhone, $targetOrderId, $targetUserId);
        } elseif ($user) {
            BillingService::syncCustomerBills($user);
        }

        // 4. Ambil seluruh tagihan milik pelanggan ini dari database (HANYA jika pesanan terkait sudah 'Selesai' / aktif)
        $hasValidEmail = !empty($targetEmail) && trim((string) $targetEmail) !== '-';
        $hasValidName = !empty($targetName) && trim((string) $targetName) !== '-';
        $hasValidPhone = !empty($targetPhone) && trim((string) $targetPhone) !== '-';

        $userAllBills = Bill::activeForMonitoring()
            ->where(function ($query) use ($targetEmail, $targetName, $targetPhone, $targetOrderId, $hasValidEmail, $hasValidName, $hasValidPhone, $user, $isAdminPreview) {
                if ($user && !$isAdminPreview) {
                    $query->where('user_id', $user->id)
                          ->orWhereHas('order', function ($oq) use ($user) {
                              $oq->where('user_id', $user->id);
                          });
                    if (!empty($targetOrderId)) {
                        $query->orWhere('order_id', $targetOrderId);
                    }
                    if ($hasValidEmail) {
                        $query->orWhere('customer_email', $targetEmail);
                    }
                    if ($hasValidName) {
                        $query->orWhere('customer_name', $targetName);
                    }
                    if ($hasValidPhone) {
                        $query->orWhere('customer_phone', $targetPhone);
                    }
                } else {
                    $matched = false;
                    if (!empty($targetOrderId)) {
                        $query->where('order_id', $targetOrderId);
                        $matched = true;
                    }
                    if ($hasValidEmail) {
                        $matched ? $query->orWhere('customer_email', $targetEmail) : $query->where('customer_email', $targetEmail);
                        $matched = true;
                    }
                    if (!$matched && $hasValidName) {
                        $query->where('customer_name', $targetName);
                        $matched = true;
                    }
                    if (!$matched && $hasValidPhone) {
                        $query->where('customer_phone', $targetPhone);
                        $matched = true;
                    }
                    if (!$matched) {
                        $query->whereRaw('1 = 0');
                    }
                }
            })
            ->latest('id')
            ->get()
            ->filter(fn($b) => $b->isOrderCompleted())
            ->values();

        // Cek apakah pelanggan memiliki pesanan yang masih dalam proses pemasangan (belum selesai)
        $inProgressOrder = null;
        if ($user && !$isAdminPreview) {
            $inProgressOrder = Order::where(function ($q) use ($user, $targetOrderId, $targetEmail, $targetPhone, $hasValidEmail, $hasValidPhone) {
                $q->where('user_id', $user->id);
                if (!empty($targetOrderId)) $q->orWhere('id', $targetOrderId);
                if ($hasValidEmail) $q->orWhere('customer_email', $targetEmail);
                if ($hasValidPhone) $q->orWhere('customer_phone', $targetPhone);
            })->whereNotIn('status', ['Selesai', 'Selesai / Aktif', 'Aktif', 'Dibatalkan'])->latest('id')->first();
        }

        // Cek apakah pelanggan baru yang memesan di bulan berjalan / jadwal mendatang
        $nowJakarta = now('Asia/Jakarta');
        $newlyOrder = Order::where(function ($q) use ($user, $targetOrderId, $targetEmail, $targetPhone) {
            if ($user) $q->where('user_id', $user->id);
            if (!empty($targetOrderId)) $q->orWhere('id', $targetOrderId);
            if (!empty($targetEmail)) $q->orWhere('customer_email', $targetEmail);
            if (!empty($targetPhone)) $q->orWhere('customer_phone', $targetPhone);
        })
        ->latest('id')
        ->first();

        $isNewlyPaidCustomer = false;
        $nextBillMonthName = null;
        $nextBillDateFormatted = null;

        if ($newlyOrder && \App\Services\BillingService::isNewOrderInCurrentOrFutureMonth($newlyOrder, $nowJakarta)) {
            $isNewlyPaidCustomer = true;
            $orderDate = $newlyOrder->installed_at 
                ? \Carbon\Carbon::parse($newlyOrder->installed_at) 
                : ($newlyOrder->installation_date ? \Carbon\Carbon::parse($newlyOrder->installation_date) : ($newlyOrder->created_at ? \Carbon\Carbon::parse($newlyOrder->created_at) : $nowJakarta));
            $nextMonth = $orderDate->copy()->addMonth()->startOfMonth();
            $nextBillMonthName = $nextMonth->translatedFormat('F Y');
            $nextBillDateFormatted = '05 ' . $nextMonth->translatedFormat('M Y');
        }

        // Tagihan belum bayar / jatuh tempo aktif pengguna (tagihan bulan selanjutnya jika sebelumnya sudah lunas)
        $activeBillModel = $userAllBills->whereIn('status', ['Belum Bayar', 'Jatuh Tempo', 'Menunggu Verifikasi'])->first();
        $userPaidBills = $userAllBills->where('status', 'Lunas');

        if ($activeBillModel) {
            $isActiveInst = $activeBillModel->isInstallationBill();
            $activeBill = [
                'id' => $activeBillModel->bill_number,
                'bill_type' => $isActiveInst ? 'installation' : 'monthly',
                'is_installation' => $isActiveInst,
                'order_status' => $activeBillModel->order?->status,
                'package_name' => $activeBillModel->package_name,
                'speed' => $activeBillModel->speed ?? '20 Mbps',
                'period' => $isActiveInst ? $activeBillModel->period : ('Periode ' . $activeBillModel->period),
                'due_date' => $activeBillModel->due_date,
                'bill_date' => $activeBillModel->bill_date,
                'price' => number_format($activeBillModel->amount, 0, ',', '.'),
                'tax' => number_format($activeBillModel->tax, 0, ',', '.'),
                'total' => number_format($activeBillModel->total, 0, ',', '.'),
                'total_raw' => (int) $activeBillModel->total,
                'virtual_account' => $activeBillModel->virtual_account,
                'status' => $activeBillModel->status === 'Jatuh Tempo' ? 'Jatuh Tempo' : ($activeBillModel->status === 'Menunggu Verifikasi' ? 'Menunggu Verifikasi' : 'Belum Dibayar'),
                'has_unpaid' => true,
            ];
        } else {
            $activeBill = [
                'id' => '-',
                'bill_type' => 'monthly',
                'is_installation' => false,
                'order_status' => null,
                'package_name' => '-',
                'speed' => '-',
                'period' => '-',
                'due_date' => '-',
                'bill_date' => '-',
                'price' => '0',
                'tax' => '0',
                'total' => '0',
                'total_raw' => 0,
                'virtual_account' => '-',
                'status' => 'Lunas',
                'has_unpaid' => false,
            ];
        }

        // Susun daftar tagihan terstruktur seperti pada POV Admin dan Direktur
        $allBillsData = $userAllBills->map(function ($b) {
            $vaNumber = $b->virtual_account;
            $isInst = $b->isInstallationBill();
            return [
                'id' => $b->bill_number,
                'bill_type' => $isInst ? 'installation' : 'monthly',
                'is_installation' => $isInst,
                'order_status' => $b->order?->status,
                'customer_name' => $b->customer_name,
                'customer_phone' => $b->customer_phone,
                'virtual_account' => $vaNumber,
                'customer_email' => $b->customer_email ?? '-',
                'package_name' => $b->package_name,
                'speed' => $b->speed ?? '20 Mbps',
                'period' => $b->period,
                'due_date' => $b->due_date,
                'bill_date' => $b->bill_date,
                'amount' => number_format((float) $b->amount, 0, ',', '.'),
                'tax' => number_format((float) $b->tax, 0, ',', '.'),
                'total' => number_format((float) $b->total, 0, ',', '.'),
                'total_raw' => (float) $b->total,
                'status' => $b->status,
                'payment_method' => $b->payment_method ?? 'BRI Virtual Account',
                'proof_image' => null,
                'created_at' => $b->created_at ? $b->created_at->format('Y-m-d H:i') : '-',
                'paid_date' => $b->paid_at ? \Carbon\Carbon::parse($b->paid_at)->translatedFormat('d M Y') : '-',
                'address' => $b->address,
                'odp' => $b->order?->assigned_odp ?? 'ODP-CLK-01',
            ];
        });

        // Filter tab dan pencarian seperti POV Admin & Direktur
        $bills = $allBillsData->filter(function ($item) use ($statusFilter, $search) {
            if ($statusFilter === 'installation') {
                $matchStatus = !empty($item['is_installation']);
            } else {
                $matchStatus = ($statusFilter === 'all') || ($item['status'] === $statusFilter);
            }
            $matchSearch = empty($search) ||
                (stripos($item['package_name'], $search) !== false) ||
                (stripos($item['id'], $search) !== false) ||
                (stripos($item['virtual_account'] ?? '', $search) !== false) ||
                (stripos($item['period'], $search) !== false) ||
                (stripos($item['due_date'], $search) !== false) ||
                (stripos($item['payment_method'], $search) !== false) ||
                (stripos($item['status'], $search) !== false);

            return $matchStatus && $matchSearch;
        })->values()->all();

        $counts = [
            'all' => $allBillsData->count(),
            'pemasangan' => $allBillsData->where('is_installation', true)->count(),
            'menunggu' => $allBillsData->where('status', 'Menunggu Verifikasi')->count(),
            'belum_bayar' => $allBillsData->where('status', 'Belum Bayar')->count(),
            'lunas' => $allBillsData->where('status', 'Lunas')->count(),
            'jatuh_tempo' => $allBillsData->where('status', 'Jatuh Tempo')->count(),
        ];

        $historyBills = $userPaidBills->map(function ($b) {
            return [
                'id' => $b->bill_number,
                'period' => $b->period,
                'year' => $b->created_at ? $b->created_at->format('Y') : date('Y'),
                'package_name' => $b->package_name,
                'bill_date' => $b->bill_date,
                'due_date' => $b->due_date,
                'paid_date' => $b->paid_at ? \Carbon\Carbon::parse($b->paid_at)->translatedFormat('d M Y') : '-',
                'total' => 'Rp' . number_format((float) $b->total, 0, ',', '.'),
                'payment_method' => $b->payment_method ?? 'BRI Virtual Account',
                'status' => $b->status,
            ];
        })->values()->toArray();

        return view('pages.tagihan', compact(
            'activeBill', 'historyBills', 'bills', 'statusFilter', 'search', 'counts',
            'isAdminPreview', 'adminPreviewCustomer', 'availablePreviewCustomers', 'inProgressOrder',
            'isNewlyPaidCustomer', 'nextBillMonthName', 'nextBillDateFormatted'
        ));
    }

    public function paymentTagihan(Request $request)
    {
        $invoice = $request->input('invoice');
        $dbBill = null;
        if ($invoice) {
            $dbBill = Bill::activeForMonitoring()->where('bill_number', $invoice)->first();
        } elseif (auth()->check()) {
            $user = auth()->user();
            $dbBill = Bill::activeForMonitoring()->where(function ($q) use ($user) {
                $q->where('user_id', $user->id)
                  ->orWhereHas('order', function ($oq) use ($user) {
                      $oq->where('user_id', $user->id);
                  })
                  ->orWhere('customer_email', $user->email)
                  ->orWhere('customer_name', $user->name);
            })->whereIn('status', ['Belum Bayar', 'Jatuh Tempo', 'Menunggu Verifikasi'])->latest('id')->first();
            if ($dbBill) {
                $invoice = $dbBill->bill_number;
            }
        }

        if (!$dbBill && !$invoice) {
            return redirect()->route('tagihan')->with('info', 'Tidak ada tagihan tertunda yang perlu dibayar.');
        }

        $customerOrder = $dbBill ? $dbBill->order : null;
        if (!$customerOrder && $dbBill) {
            $customerOrder = Order::where('customer_phone', $dbBill->customer_phone)
                ->orWhere('customer_email', $dbBill->customer_email)
                ->orWhere('customer_name', $dbBill->customer_name)
                ->latest('id')
                ->first();
        }
        if (!$customerOrder && auth()->check()) {
            $user = auth()->user();
            $customerOrder = Order::where('user_id', $user->id)
                ->orWhere('customer_email', $user->email)
                ->orWhere('customer_name', $user->name)
                ->latest('id')
                ->first();
        }

        $vaNumber = null;
        if ($customerOrder && !empty($customerOrder->virtual_account)) {
            $vaNumber = $customerOrder->virtual_account;
        } elseif ($dbBill) {
            $vaNumber = $dbBill->virtual_account;
        } else {
            $vaNumber = Order::generateVirtualAccount(auth()->user()?->phone);
        }

        $customerName = $dbBill ? $dbBill->customer_name : ($customerOrder ? $customerOrder->customer_name : (auth()->user()?->name ?? 'Pelanggan'));

        $billData = [
            'invoice' => $invoice ?? ('INV-' . date('Ym') . '-0001'),
            'is_installation' => $dbBill ? $dbBill->isInstallationBill() : false,
            'virtual_account' => $vaNumber,
            'customer_name' => $customerName,
            'package_name' => $dbBill ? $dbBill->package_name : $request->input('package', 'Paket WiFi Banterpool'),
            'period' => $dbBill ? $dbBill->period : $request->input('period', now()->locale('id')->translatedFormat('F Y')),
            'due_date' => $dbBill ? $dbBill->due_date : $request->input('due_date', '05 ' . now()->locale('id')->addMonth()->translatedFormat('M Y')),
            'price' => $dbBill ? number_format($dbBill->amount, 0, ',', '.') : $request->input('price', '150.000'),
            'price_raw' => $dbBill ? (int) $dbBill->amount : (int) $request->input('price_raw', 150000),
            'tax' => $dbBill ? number_format($dbBill->tax, 0, ',', '.') : $request->input('tax', '0'),
            'tax_raw' => $dbBill ? (int) $dbBill->tax : (int) $request->input('tax_raw', 0),
            'installation_fee' => 'Rp.0 (Gratis)',
            'total' => $dbBill ? number_format($dbBill->total, 0, ',', '.') : $request->input('total', '150.000'),
            'total_raw' => $dbBill ? (int) $dbBill->total : (int) $request->input('total_raw', 150000),
            'status' => 'Menunggu Pembayaran',
        ];

        return view('pages.payment-tagihan', compact('billData'));
    }

    /**
     * Konfirmasi Pembayaran Tagihan dari Pelanggan & Terbitkan Tagihan Bulan Selanjutnya
     */
    public function confirmPaymentTagihan(Request $request)
    {
        $invoice = $request->input('invoice');
        $paymentMethod = $request->input('payment_method', 'BRI Virtual Account');

        $bill = null;
        if ($invoice) {
            $bill = Bill::activeForMonitoring()->where('bill_number', $invoice)->first();
        }

        if (!$bill && auth()->check()) {
            $user = auth()->user();
            $bill = Bill::activeForMonitoring()->where(function ($q) use ($user) {
                $q->where('user_id', $user->id)
                  ->orWhereHas('order', function ($oq) use ($user) {
                      $oq->where('user_id', $user->id);
                  })
                  ->orWhere('customer_email', $user->email)
                  ->orWhere('customer_name', $user->name);
            })->whereIn('status', ['Belum Bayar', 'Jatuh Tempo'])->latest('id')->first();
        }

        if ($bill) {
            $bill->status = 'Lunas';
            $bill->paid_at = now('Asia/Jakarta');
            $bill->payment_method = $paymentMethod;
            if (empty($bill->receipt_number)) {
                $bill->receipt_number = 'KWT-' . date('Ym') . '-' . rand(100, 999);
            }
            $bill->save();

            if ($bill->order_id) {
                Order::where('id', $bill->order_id)->update(['payment_status' => 'Lunas']);
            }

            // Tagihan bulan selanjutnya akan diterbitkan otomatis pada tanggal 5 bulan depan
            Bill::where(function ($q) use ($bill) {
                if ($bill->order_id) {
                    $q->where('order_id', $bill->order_id);
                } else {
                    $q->where('customer_name', $bill->customer_name);
                }
            })
            ->where('status', 'Belum Bayar')
            ->where('id', '!=', $bill->id)
            ->where('bill_number', '>', $bill->bill_number)
            ->delete();
        }

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => 'Pembayaran berhasil dikonfirmasi.',
                'invoice' => $bill ? $bill->bill_number : $invoice,
            ]);
        }

        return redirect()->route('tagihan')->with('success', 'Pembayaran berhasil dikonfirmasi!');
    }

    public function checkout(Request $request)
    {
        if (auth()->check()) {
            if (!auth()->user()->isAdmin() && auth()->user()->isSubscribed()) {
                return redirect()->route('tagihan')->with('warning', '1 akun hanya dapat memiliki 1 layanan internet aktif. Akun Anda telah terdaftar sebagai pelanggan Banterpool.');
            }
            $existingOrder = self::getUserExistingOrder();
            if ($existingOrder) {
                if (in_array($existingOrder->status, ['Selesai', 'Selesai / Aktif', 'Aktif', 'selesai', 'aktif'])) {
                    return redirect()->route('tagihan')->with('warning', '1 akun hanya dapat memiliki 1 layanan internet aktif. Akun Anda telah terdaftar pada ' . $existingOrder->package_name . '.');
                }
                return redirect()->route('order.detail', ['order_number' => $existingOrder->order_number])->with('warning', '1 akun hanya dapat memesan 1 layanan internet. Anda telah memiliki pengajuan pesanan aktif (' . $existingOrder->order_number . ').');
            }
        }

        $customerData = [
            'name' => $request->input('name', (auth()->user() ? auth()->user()->name : 'Nama Pelanggan')),
            'phone' => $request->input('phone', (auth()->user() && auth()->user()->phone ? auth()->user()->phone : '08xxxxxxxxxx')),
            'email' => $request->input('email', (auth()->user() ? auth()->user()->email : 'emailpelanggan@gmail.com')),
            'id_card_number' => $request->input('id_card_number'),
            'birth_place' => $request->input('birth_place'),
            'birth_date' => $request->input('birth_date'),
            'address' => $request->input('address', 'Jl. Raya Pernasidi No. 45, Kec. Cilongok, Kab. Banyumas'),
            'latitude' => $request->input('latitude', '-7.413200'),
            'longitude' => $request->input('longitude', '109.138800'),
            'installation_date' => $request->input('installation_date'),
            'installation_time' => $request->input('installation_time', 'pagi'),
        ];

        return view('pages.checkout', compact('customerData'));
    }

    public function payment(Request $request)
    {
        if ($request->has('invoice') || $request->input('type') === 'tagihan') {
            return redirect()->route('tagihan.payment', $request->query());
        }

        // Pelanggan baru hanya mengajukan pesanan (tidak langsung bayar di awal).
        // Dialihkan langsung ke konfirmasi pengajuan pesanan dengan status 'Menunggu Konfirmasi'.
        return redirect()->route('payment.status', $request->query());
    }

    public function paymentStatus(Request $request)
    {
        if (auth()->check()) {
            $existingOrder = self::getUserExistingOrder();
            $reqOrderNum = $request->input('order_number');
            if ($existingOrder && (!$reqOrderNum || $reqOrderNum !== $existingOrder->order_number)) {
                if (in_array($existingOrder->status, ['Selesai', 'Aktif'])) {
                    return redirect()->route('tagihan')->with('warning', '1 akun hanya dapat memiliki 1 layanan internet aktif. Akun Anda telah terdaftar pada ' . $existingOrder->package_name . '.');
                }
                return redirect()->route('order.detail', ['order_number' => $existingOrder->order_number])->with('warning', '1 akun hanya dapat memesan 1 layanan internet. Anda telah memiliki pengajuan pesanan aktif (' . $existingOrder->order_number . ').');
            }
        }

        $isSuccess = $request->input('status') !== 'failed';
        $packageName = $request->input('package_name', 'Paket 20 Mbps');
        $speed = $request->input('package_speed', '20 Mbps');
        
        $priceRaw = (float) str_replace(['.', ','], ['', '.'], $request->input('package_price', '110000'));
        if ($priceRaw < 1000) {
            $priceRaw = $priceRaw * 1000;
        }
        if ($priceRaw <= 0) {
            $priceRaw = 110000;
        }
        $tax = 0;
        $total = $priceRaw;

        $orderNumber = $request->input('order_number');
        $order = null;
        
        if (!$orderNumber && $isSuccess) {
            $orderNumber = 'ORD-' . date('Ymd') . '-' . rand(100, 999);
            
            try {
                $address = $request->input('address', (auth()->user() && auth()->user()->address) ? auth()->user()->address : 'Jl. Raya Pernasidi No. 45, Kec. Cilongok, Kab. Banyumas');
                $village = \App\Services\CustomerImportService::resolveVillage(null, null, $address);
                $phone = $request->input('phone', (auth()->user() && auth()->user()->phone) ? auth()->user()->phone : '081234567890');
                $va = $request->input('virtual_account');
                if (empty($va)) {
                    $existing = Order::where('customer_phone', $phone)->latest('id')->first();
                    $va = $existing ? $existing->virtual_account : Order::generateVirtualAccount($phone);
                }

                $order = Order::updateOrCreate(
                    ['order_number' => $orderNumber],
                    [
                        'user_id' => auth()->id(),
                        'customer_name' => $request->input('name', auth()->user() ? auth()->user()->name : 'Pelanggan Baru'),
                        'customer_phone' => $phone,
                        'virtual_account' => $va,
                        'customer_email' => $request->input('email', auth()->user() ? auth()->user()->email : 'pelanggan@gmail.com'),
                        'id_card_number' => $request->input('id_card_number'),
                        'birth_place' => $request->input('birth_place'),
                        'birth_date' => $request->input('birth_date'),
                        'address' => $address,
                        'village' => $village,
                        'latitude' => $request->input('latitude', '-7.413200'),
                        'longitude' => $request->input('longitude', '109.138800'),
                        'package_name' => $packageName,
                        'speed' => $speed,
                        'price' => $priceRaw,
                        'installation_fee' => 0,
                        'tax' => $tax,
                        'total' => $total,
                        'installation_date' => $request->input('installation_date', now()->addDay()->format('Y-m-d')),
                        'installation_time' => $request->input('installation_time', 'pagi'),
                        'payment_method' => $request->input('payment_method', 'Bayar Setelah Pemasangan (Konfirmasi Admin)'),
                        'payment_status' => 'Menunggu Pembayaran',
                        'status' => 'Menunggu Konfirmasi',
                        'admin_notes' => 'Pengajuan pesanan baru dari website pelanggan.',
                    ]
                );

                // Terbitkan Pembayaran Pemasangan hanya jika pesanan sudah langsung berstatus Selesai
                if ($order->status === 'Selesai') {
                    BillingService::generateInstallationBillForOrder($order, false);
                }

                session([
                    'customer_order_id' => $order->id,
                    'customer_order_number' => $order->order_number,
                    'customer_email' => $order->customer_email,
                    'customer_name' => $order->customer_name,
                    'customer_phone' => $order->customer_phone,
                ]);

                if (auth()->check()) {
                    $currUser = auth()->user();
                    if (empty($currUser->phone) && !empty($order->customer_phone)) {
                        $currUser->phone = $order->customer_phone;
                        $currUser->save();
                    }
                }
            } catch (\Exception $e) {
                // Resilient fallback
            }
        } elseif ($orderNumber) {
            try {
                $order = Order::where('order_number', $orderNumber)->first();
            } catch (\Exception $e) {}
        }

        $customerData = [
            'order_number' => $orderNumber ?: ($order ? $order->order_number : 'ORD-' . date('Ymd') . '-000123'),
            'name' => $order ? $order->customer_name : $request->input('name', 'Nama Pelanggan'),
            'phone' => $order ? $order->customer_phone : $request->input('phone', '08xxxxxxxxxx'),
            'email' => $order ? $order->customer_email : $request->input('email', 'emailpelanggan@gmail.com'),
            'id_card_number' => $order ? $order->id_card_number : $request->input('id_card_number'),
            'birth_place' => $order ? $order->birth_place : $request->input('birth_place'),
            'birth_date' => $order ? ($order->birth_date ? $order->birth_date->format('Y-m-d') : null) : $request->input('birth_date'),
            'address' => $order ? $order->address : $request->input('address', 'Jl. Raya Pernasidi No. 45, Kec. Cilongok, Kab. Banyumas'),
            'latitude' => $order ? $order->latitude : $request->input('latitude', '-7.413200'),
            'longitude' => $order ? $order->longitude : $request->input('longitude', '109.138800'),
            'installation_date' => $order ? ($order->installation_date ? $order->installation_date->format('Y-m-d') : null) : $request->input('installation_date'),
            'installation_time' => $order ? $order->installation_time : $request->input('installation_time', 'pagi'),
            'package_name' => $order ? $order->package_name : $packageName,
            'package_speed' => $order ? $order->speed : $speed,
            'price' => number_format($order ? $order->price : $priceRaw, 0, ',', '.'),
            'tax' => number_format($tax, 0, ',', '.'),
            'total' => number_format($order ? $order->total : $total, 0, ',', '.'),
            'status' => $order ? $order->status : 'Menunggu Konfirmasi',
            'payment_status' => $order ? $order->payment_status : 'Menunggu Pembayaran',
            'payment_method' => $order ? $order->payment_method : 'Bayar Setelah Pemasangan (Konfirmasi Admin)',
            'created_at' => $order ? $order->created_at : now(),
        ];

        return view('pages.payment-status', compact('customerData', 'order'));
    }

    public function orderDetail(Request $request)
    {
        $orderNumber = $request->input('order_number') ?: session('customer_order_number');
        $order = null;
        if ($orderNumber) {
            try {
                $order = Order::where('order_number', $orderNumber)->where('order_number', 'not like', 'PLG-%')->first();
            } catch (\Exception $e) {}
        }
        
        if (!$order && auth()->check()) {
            try {
                $order = Order::where(function ($q) {
                    $q->where('user_id', auth()->id())
                      ->orWhere('customer_email', auth()->user()->email);
                })
                ->where('order_number', 'not like', 'PLG-%')
                ->latest()
                ->first();
            } catch (\Exception $e) {}
        }

        $userOrders = collect();
        if (auth()->check()) {
            try {
                $userOrders = Order::where(function ($q) {
                    $q->where('user_id', auth()->id())
                      ->orWhere('customer_email', auth()->user()->email);
                })
                ->where('order_number', 'not like', 'PLG-%')
                ->latest()
                ->take(10)
                ->get();
            } catch (\Exception $e) {}
        }

        $hasOrder = ($order !== null);

        $customerData = [
            'order_number' => $order ? $order->order_number : ($orderNumber ?: '-'),
            'name' => $order ? $order->customer_name : $request->input('name', (auth()->user() ? auth()->user()->name : 'Nama Pelanggan')),
            'phone' => $order ? $order->customer_phone : $request->input('phone', (auth()->user() && auth()->user()->phone ? auth()->user()->phone : '-')),
            'email' => $order ? $order->customer_email : $request->input('email', (auth()->user() ? auth()->user()->email : '-')),
            'id_card_number' => $order ? $order->id_card_number : $request->input('id_card_number'),
            'birth_place' => $order ? $order->birth_place : $request->input('birth_place'),
            'birth_date' => $order ? ($order->birth_date ? $order->birth_date->format('Y-m-d') : null) : $request->input('birth_date'),
            'address' => $order ? $order->address : $request->input('address', (auth()->user() && auth()->user()->address ? auth()->user()->address : '-')),
            'latitude' => $order ? $order->latitude : $request->input('latitude', null),
            'longitude' => $order ? $order->longitude : $request->input('longitude', null),
            'installation_date' => $order ? ($order->installation_date ? $order->installation_date->format('Y-m-d') : null) : $request->input('installation_date'),
            'installation_time' => $order ? $order->installation_time : $request->input('installation_time', 'pagi'),
            'package_name' => $order ? $order->package_name : $request->input('package_name', 'Paket 20 Mbps'),
            'speed' => $order ? $order->speed : $request->input('package_speed', '20 Mbps'),
            'price' => $order ? number_format($order->price, 0, ',', '.') : $request->input('package_price', '110.000'),
            'tax' => $order ? number_format($order->tax, 0, ',', '.') : '0',
            'total' => $order ? number_format($order->total, 0, ',', '.') : $request->input('package_price', '110.000'),
            'status' => $order ? $order->status : 'Menunggu Konfirmasi',
            'payment_status' => $order ? $order->payment_status : 'Menunggu Pembayaran',
            'payment_method' => $order ? $order->payment_method : 'Bayar Setelah Pemasangan (Konfirmasi Admin)',
            'technician' => $order ? $order->technician : null,
            'technician_notes' => $order ? $order->technician_notes : null,
            'admin_notes' => $order ? $order->admin_notes : null,
            'created_at' => $order ? $order->created_at : now(),
        ];

        return view('pages.order-detail', compact('customerData', 'order', 'hasOrder', 'userOrders'));
    }

    public function laporanMasalah(Request $request)
    {
        if (auth()->check()) {
            if (auth()->user()->role === 'technician' || auth()->user()->role === 'teknisi') {
                return redirect()->route('teknisi.gangguan');
            }
            if (auth()->user()->role === 'collector' || auth()->user()->role === 'kolektor') {
                return redirect()->route('kolektor.gangguan');
            }
        }

        $defaultTickets = [];

        $myTickets = session('my_tickets', $defaultTickets);
        $myTickets = \App\Http\Controllers\Admin\AdminController::pruneOldTickets($myTickets, 3);
        session(['my_tickets' => $myTickets]);

        return view('pages.laporan-masalah', compact('myTickets'));
    }

    public function storeLaporanMasalah(Request $request)
    {
        $category = $request->input('category') ?: $request->input('type', 'Gangguan Koneksi');
        $subCategory = $request->input('sub_category') ?: '-';
        $description = $request->input('description', '');
        $ticketId = 'TCK-' . date('Ym') . '-' . rand(100, 999);

        // Upload & Penyimpanan Foto Bukti Gambar / Lampiran dari Pelanggan
        $attachmentName = null;
        $attachmentUrl = null;
        $attachmentType = null;
        $attachmentSize = null;

        if ($request->hasFile('attachment')) {
            $file = $request->file('attachment');
            if ($file->isValid()) {
                $originalName = $file->getClientOriginalName();
                $extension = strtolower($file->getClientOriginalExtension());
                $bytes = $file->getSize();
                $attachmentSize = $bytes > 1048576 
                    ? number_format($bytes / 1048576, 2) . ' MB' 
                    : number_format($bytes / 1024, 0) . ' KB';

                $safeName = pathinfo($originalName, PATHINFO_FILENAME);
                $safeName = preg_replace('/[^A-Za-z0-9_\-]/', '_', $safeName);
                $filename = 'tiket_' . date('Ymd_His') . '_' . rand(100, 999) . '_' . $safeName . '.' . $extension;

                $destinationPath = public_path('uploads/laporan');
                if (!file_exists($destinationPath)) {
                    mkdir($destinationPath, 0755, true);
                }

                $file->move($destinationPath, $filename);

                $attachmentName = $originalName;
                $attachmentUrl = '/uploads/laporan/' . $filename;
                $attachmentType = in_array($extension, ['jpg', 'jpeg', 'png', 'webp', 'gif']) ? 'image' : ($extension === 'pdf' ? 'pdf' : 'file');
            }
        }

        $now = now('Asia/Jakarta')->locale('id');
        $createdAtFormatted = $now->translatedFormat('l, d F Y, H:i') . ' WIB';
        $createdAtWithSeconds = $now->translatedFormat('l, d F Y, H:i:s') . ' WIB';
        $createdDateOnly = $now->translatedFormat('l, d F Y');
        $timeOnly = $now->format('H:i:s') . ' WIB';

        $user = auth()->user();
        $customerName = $user ? $user->name : 'Pelanggan Banterpool';
        $customerPhone = ($user && $user->phone) ? $user->phone : '081234567890';
        $customerAddress = ($user && $user->address) ? $user->address : 'Desa Cilongok RT 02/03, Kec. Cilongok, Banyumas';

        $priority = 'Normal';
        if (stripos($category, 'LOS') !== false || stripos($category, 'Putus') !== false || stripos($subCategory, 'LOS') !== false || stripos($subCategory, 'Putus') !== false) {
            $priority = 'Kritis';
        } elseif (stripos($category, 'Lambat') !== false || stripos($category, 'Tanpa Internet') !== false || stripos($subCategory, 'Drop') !== false) {
            $priority = 'Tinggi';
        }

        $newTicket = [
            'id' => $ticketId,
            'customer_name' => $customerName,
            'customer_phone' => $customerPhone,
            'address' => $customerAddress,
            'odp' => 'ODP-CLK-01',
            'type' => $category,
            'category' => $subCategory,
            'priority' => $priority,
            'description' => $description,
            'status' => 'Menunggu Respon',
            'technician' => 'Belum Ditugaskan',
            'created_at' => $createdAtFormatted,
            'created_date' => $createdDateOnly,
            'created_time' => $timeOnly,
            'created_at_full' => $createdAtWithSeconds,
            'created_at_short' => $createdAtWithSeconds,
            'updated_at' => $createdAtFormatted,
            'updated_date' => $createdDateOnly,
            'updated_time' => $timeOnly,
            'updated_at_full' => $createdAtWithSeconds,
            'updated_at_short' => $createdAtWithSeconds,
            'updated_at_iso' => $now->toIso8601String(),
            'created_at_iso' => $now->toIso8601String(),
            'created_timestamp' => $now->timestamp,
            'updated_timestamp' => $now->timestamp,
            'notes' => 'Laporan kendala baru masuk dari portal pelanggan.',
            'coordinates' => '-7.4132, 109.1388',
            'attachment' => $attachmentName,
            'attachment_url' => $attachmentUrl,
            'attachment_type' => $attachmentType,
            'attachment_size' => $attachmentSize,
            'is_new_incoming' => true,
            'is_recently_updated' => true,
            'status_history' => [
                [
                    'status' => 'Menunggu Respon',
                    'technician' => 'Belum Ditugaskan',
                    'notes' => 'Laporan kendala dikirim oleh pelanggan.',
                    'updated_at' => $createdAtWithSeconds,
                    'admin' => 'Pelanggan (' . $customerName . ')'
                ]
            ]
        ];

        // 1. Simpan ke Global Cache & Session Admin (POV Admin & Direktur)
        $adminTickets = Cache::get('trouble_tickets') ?: session('admin_tickets') ?: (new AdminController)->getTicketsData();
        // Prune otomatis riwayat tiket > 3 hari sebelum menambah tiket baru
        $adminTickets = AdminController::pruneOldTickets($adminTickets, 3);
        array_unshift($adminTickets, $newTicket);
        Cache::forever('trouble_tickets', $adminTickets);
        session(['admin_tickets' => $adminTickets]);

        // 2. Sinkronkan juga ke Session Teknisi Lapangan jika ada
        $techTickets = session('technician_tickets');
        if ($techTickets && is_array($techTickets)) {
            array_unshift($techTickets, $newTicket);
            session(['technician_tickets' => $techTickets]);
        }

        // 3. Simpan ke Session Pelanggan (POV Pelanggan)
        $existingTickets = session('my_tickets', []);

        array_unshift($existingTickets, $newTicket);
        session(['my_tickets' => $existingTickets]);

        return redirect()->back()->with('ticket_success', [
            'id' => $ticketId,
            'category' => $category,
            'sub_category' => $subCategory,
            'message' => 'Laporan kendala berhasil dikirimkan ke Tim Dukungan & NOC Banterpool pada ' . $timeOnly . '. Teknisi kami akan segera memproses laporan Anda.'
        ]);
    }
}


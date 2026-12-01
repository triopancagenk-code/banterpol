@extends('layouts.app')

@section('title', 'WiFi Banterpool - Status & Detail Pemesanan')

@push('styles')
<style>
  #order-print-proof {
    display: none;
  }

  @media print {
    @page {
      size: A4 portrait;
      margin: 0;
    }

    html, body, main {
      display: block !important;
      background: #ffffff !important;
      margin: 0 !important;
      padding: 0 !important;
      height: auto !important;
      min-height: 0 !important;
      overflow: visible !important;
      -webkit-print-color-adjust: exact;
      print-color-adjust: exact;
    }

    nav,
    footer,
    .bg-wave-container,
    .order-screen-only {
      display: none !important;
    }

    #order-print-proof {
      display: block !important;
      width: 100% !important;
      max-width: 100% !important;
      padding: 10mm 12mm !important;
      margin: 0 !important;
      background: #ffffff !important;
      color: #111827 !important;
      font-family: 'Poppins', Arial, sans-serif !important;
      font-size: 9.5px !important;
      line-height: 1.38 !important;
      break-inside: avoid;
      page-break-inside: avoid;
    }

    .print-kop {
      display: flex;
      justify-content: space-between;
      align-items: flex-end;
      border-bottom: 2px solid #111827;
      padding-bottom: 8px;
      margin-bottom: 10px;
    }

    .print-grid-2 {
      display: grid;
      grid-template-columns: 1fr 1fr;
      gap: 10px;
      margin-bottom: 10px;
    }

    .print-box {
      border: 1px solid #d1d5db;
      border-radius: 6px;
      padding: 8px 10px;
    }

    .print-box-title {
      font-size: 9px;
      font-weight: 700;
      text-transform: uppercase;
      letter-spacing: 0.05em;
      color: #6b7280;
      border-bottom: 1px solid #e5e7eb;
      padding-bottom: 4px;
      margin-bottom: 6px;
    }

    .print-row {
      display: flex;
      justify-content: space-between;
      gap: 8px;
      margin-bottom: 4px;
    }

    .print-row:last-child {
      margin-bottom: 0;
    }

    .print-label {
      color: #6b7280;
      font-size: 9.5px;
      flex-shrink: 0;
    }

    .print-value {
      color: #111827;
      font-weight: 600;
      font-size: 9.5px;
      text-align: right;
      word-break: break-word;
    }
  }
</style>
@endpush

@section('content')
<div class="order-screen-only w-full max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 py-4 sm:py-6 relative">

  <!-- Bar Atas: Tombol Kembali & Form Lacak Order Lain -->
  <div class="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-3 mb-4 sm:mb-6">
    <a href="{{ route('home') }}" class="inline-flex items-center gap-2 text-brand font-bold text-sm hover:underline">
      <i class="fa-solid fa-arrow-left"></i> Kembali ke Beranda
    </a>

    <!-- Form Pencarian / Lacak Nomor Order Lain -->
    <form action="{{ route('order.detail') }}" method="GET" class="flex items-center gap-2 w-full sm:w-auto">
      <div class="relative w-full sm:w-64">
        <input type="text" 
               name="order_number" 
               value="{{ request('order_number') }}" 
               placeholder="Cari No. Order (ORD-...)" 
               class="w-full pl-8 pr-3 py-1.5 text-xs border border-gray-300 rounded-xl focus:ring-brand focus:border-brand font-mono">
        <i class="fa-solid fa-magnifying-glass absolute left-3 top-2.5 text-gray-400 text-xs"></i>
      </div>
      <button type="submit" class="shrink-0 bg-slate-900 hover:bg-black text-white px-3 py-1.5 rounded-xl text-xs font-bold transition">
        Lacak
      </button>
    </form>
  </div>

  @if($hasOrder ?? false)
    @php
      $status = $customerData['status'] ?? 'Menunggu Konfirmasi';
      $isMenunggu = in_array($status, ['Menunggu Konfirmasi', 'Menunggu', 'Pending']);
      $isJadwal = in_array($status, ['Jadwal Teknisi', 'Dijadwalkan']);
      $isProses = in_array($status, ['Sedang Dipasang', 'Proses', 'Pemasangan']);
      $isSelesai = in_array($status, ['Selesai', 'Aktif']);
      $isKendala = in_array($status, ['Kendala Lapangan', 'Kendala']);
      $isBatal = in_array($status, ['Dibatalkan', 'Batal']);
    @endphp

    <!-- Card Utama Detail & Status Pemesanan -->
    <div class="border border-black rounded-2xl p-4 sm:p-6 bg-white space-y-4 sm:space-y-5 shadow-sm">

      <!-- Header Status Pemesanan -->
      <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-3 pb-4 border-b border-gray-200">
        <div>
          <div class="flex flex-wrap items-center gap-2 mb-1.5">
            @if($isMenunggu)
              <span class="bg-amber-100 text-amber-800 border border-amber-200 px-2.5 py-0.5 rounded-full text-[11px] font-bold inline-flex items-center gap-1.5">
                <span class="w-1.5 h-1.5 rounded-full bg-amber-500 animate-pulse"></span>
                <span>Menunggu Konfirmasi Admin</span>
              </span>
            @elseif($isJadwal)
              <span class="bg-blue-100 text-blue-800 border border-blue-200 px-2.5 py-0.5 rounded-full text-[11px] font-bold inline-flex items-center gap-1.5">
                <i class="fa-solid fa-calendar-check text-blue-600"></i>
                <span>Jadwal Teknisi Ditentukan</span>
              </span>
            @elseif($isProses)
              <span class="bg-purple-100 text-purple-800 border border-purple-200 px-2.5 py-0.5 rounded-full text-[11px] font-bold inline-flex items-center gap-1.5">
                <span class="w-1.5 h-1.5 rounded-full bg-purple-600 animate-ping"></span>
                <span>Sedang Dalam Pemasangan</span>
              </span>
            @elseif($isSelesai)
              <span class="bg-emerald-100 text-emerald-800 border border-emerald-200 px-2.5 py-0.5 rounded-full text-[11px] font-bold inline-flex items-center gap-1.5">
                <i class="fa-solid fa-circle-check text-emerald-600"></i>
                <span>Layanan Aktif / Selesai</span>
              </span>
            @elseif($isKendala)
              <span class="bg-orange-100 text-orange-800 border border-orange-200 px-2.5 py-0.5 rounded-full text-[11px] font-bold inline-flex items-center gap-1.5">
                <i class="fa-solid fa-triangle-exclamation text-orange-600"></i>
                <span>Kendala Lapangan</span>
              </span>
            @elseif($isBatal)
              <span class="bg-red-100 text-red-800 border border-red-200 px-2.5 py-0.5 rounded-full text-[11px] font-bold inline-flex items-center gap-1.5">
                <i class="fa-solid fa-xmark text-red-600"></i>
                <span>Pesanan Dibatalkan</span>
              </span>
            @endif

            <span class="text-xs text-gray-400">•</span>
            <span class="text-[11px] font-mono font-bold text-gray-500">ID: {{ $customerData['order_number'] ?? '-' }}</span>
          </div>

          <h1 class="text-base sm:text-lg font-extrabold text-black leading-snug">Status Pengajuan Pemesanan</h1>
          <p class="text-[11px] text-gray-500 mt-0.5">
            Diajukan: {{ !empty($customerData['created_at']) ? \Carbon\Carbon::parse($customerData['created_at'])->translatedFormat('d M Y, H:i') : now()->translatedFormat('d M Y, H:i') }} WIB
          </p>
        </div>

        <div class="flex items-center gap-2 self-stretch sm:self-auto">
          <button type="button" onclick="window.print()" class="flex-1 sm:flex-initial border border-gray-300 hover:border-black text-gray-700 hover:text-black bg-white px-3.5 py-2 rounded-xl text-xs font-bold transition flex items-center justify-center gap-1.5 shadow-xs">
            <i class="fa-solid fa-print"></i>
            <span>Cetak Bukti</span>
          </button>
        </div>
      </div>

      <!-- Banner Status Singkat -->
      @if($isMenunggu)
        <div class="bg-amber-50 border border-amber-200 rounded-xl p-3 sm:p-3.5 flex items-start gap-3 text-xs text-amber-900">
          <div class="w-8 h-8 rounded-lg bg-amber-100 text-amber-700 flex items-center justify-center text-sm shrink-0 mt-0.5">
            <i class="fa-solid fa-hourglass-half"></i>
          </div>
          <div class="space-y-0.5">
            <h4 class="font-bold text-black text-xs">Menunggu Konfirmasi Admin</h4>
            <p class="text-[11px] text-gray-600 leading-snug">
              Admin memeriksa ketersediaan ODP & akan menghubungi Anda via WhatsApp. Pembayaran dilakukan setelah terpasang.
            </p>
          </div>
        </div>
      @elseif($isJadwal)
        <div class="bg-blue-50 border border-blue-200 rounded-xl p-3 sm:p-3.5 flex items-start gap-3 text-xs text-blue-900">
          <div class="w-8 h-8 rounded-lg bg-blue-100 text-blue-700 flex items-center justify-center text-sm shrink-0 mt-0.5">
            <i class="fa-solid fa-calendar-check"></i>
          </div>
          <div class="space-y-0.5">
            <h4 class="font-bold text-black text-xs">Jadwal Teknisi Dikonfirmasi</h4>
            <p class="text-[11px] text-gray-600 leading-snug">
              Tim teknisi dijadwalkan ke lokasi pemasangan sesuai tanggal & sesi yang ditentukan.
            </p>
          </div>
        </div>
      @elseif($isProses)
        <div class="bg-purple-50 border border-purple-200 rounded-xl p-3 sm:p-3.5 flex items-start gap-3 text-xs text-purple-900">
          <div class="w-8 h-8 rounded-lg bg-purple-100 text-purple-700 flex items-center justify-center text-sm shrink-0 mt-0.5">
            <i class="fa-solid fa-truck-fast"></i>
          </div>
          <div class="space-y-0.5">
            <h4 class="font-bold text-black text-xs">Sedang Dalam Pemasangan</h4>
            <p class="text-[11px] text-gray-600 leading-snug">
              Teknisi sedang melakukan penarikan kabel optik & konfigurasi modem di lokasi Anda.
            </p>
          </div>
        </div>
      @elseif($isSelesai)
        <div class="bg-emerald-50 border border-emerald-200 rounded-xl p-3 sm:p-3.5 flex items-start gap-3 text-xs text-emerald-900">
          <div class="w-8 h-8 rounded-lg bg-emerald-100 text-emerald-700 flex items-center justify-center text-sm shrink-0 mt-0.5">
            <i class="fa-solid fa-circle-check"></i>
          </div>
          <div class="space-y-0.5">
            <h4 class="font-bold text-black text-xs">Layanan Aktif & Terpasang</h4>
            <p class="text-[11px] text-gray-600 leading-snug">
              Instalasi selesai dan koneksi internet Anda sudah aktif.
            </p>
          </div>
        </div>
      @endif

      <!-- Timeline Tracking Alur Pemesanan 4 Langkah -->
      <div class="border border-gray-200 rounded-xl p-3.5 sm:p-4 bg-gray-50/50">
        <h3 class="text-[11px] font-bold text-black uppercase tracking-wider mb-3.5">Progres Pengajuan Layanan</h3>

        <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 relative">
          <!-- Step 1: Pengajuan -->
          <div class="flex items-center gap-2.5">
            <div class="w-7 h-7 rounded-full bg-emerald-600 text-white flex items-center justify-center font-bold text-[11px] shrink-0">
              <i class="fa-solid fa-check"></i>
            </div>
            <div>
              <p class="text-[11px] font-bold text-black">1. Pengajuan</p>
              <p class="text-[10px] text-gray-500">Diterima sistem</p>
            </div>
          </div>

          <!-- Step 2: Konfirmasi Admin -->
          <div class="flex items-center gap-2.5">
            @if($isMenunggu)
              <div class="w-7 h-7 rounded-full bg-amber-500 text-white flex items-center justify-center font-bold text-[11px] shrink-0 animate-pulse">
                <i class="fa-solid fa-clock"></i>
              </div>
              <div>
                <p class="text-[11px] font-bold text-amber-700">2. Konfirmasi</p>
                <p class="text-[10px] text-amber-600 font-semibold">Diproses</p>
              </div>
            @elseif($isJadwal || $isProses || $isSelesai)
              <div class="w-7 h-7 rounded-full bg-emerald-600 text-white flex items-center justify-center font-bold text-[11px] shrink-0">
                <i class="fa-solid fa-check"></i>
              </div>
              <div>
                <p class="text-[11px] font-bold text-black">2. Terkonfirmasi</p>
                <p class="text-[10px] text-gray-500">Disetujui</p>
              </div>
            @else
              <div class="w-7 h-7 rounded-full bg-gray-200 text-gray-400 flex items-center justify-center font-bold text-[11px] shrink-0">
                2
              </div>
              <div>
                <p class="text-[11px] font-bold text-gray-400">2. Konfirmasi</p>
                <p class="text-[10px] text-gray-400">Menunggu</p>
              </div>
            @endif
          </div>

          <!-- Step 3: Pemasangan Teknisi -->
          <div class="flex items-center gap-2.5">
            @if($isJadwal || $isProses)
              <div class="w-7 h-7 rounded-full bg-blue-600 text-white flex items-center justify-center font-bold text-[11px] shrink-0 animate-pulse">
                <i class="fa-solid fa-wrench"></i>
              </div>
              <div>
                <p class="text-[11px] font-bold text-blue-700">3. Pemasangan</p>
                <p class="text-[10px] text-blue-600 font-semibold">{{ $isProses ? 'Dipasang' : 'Terjadwal' }}</p>
              </div>
            @elseif($isSelesai)
              <div class="w-7 h-7 rounded-full bg-emerald-600 text-white flex items-center justify-center font-bold text-[11px] shrink-0">
                <i class="fa-solid fa-check"></i>
              </div>
              <div>
                <p class="text-[11px] font-bold text-black">3. Terpasang</p>
                <p class="text-[10px] text-gray-500">Selesai</p>
              </div>
            @else
              <div class="w-7 h-7 rounded-full bg-gray-200 text-gray-400 flex items-center justify-center font-bold text-[11px] shrink-0">
                3
              </div>
              <div>
                <p class="text-[11px] font-bold text-gray-400">3. Pemasangan</p>
                <p class="text-[10px] text-gray-400">Menunggu</p>
              </div>
            @endif
          </div>

          <!-- Step 4: Layanan Aktif -->
          <div class="flex items-center gap-2.5">
            @if($isSelesai)
              <div class="w-7 h-7 rounded-full bg-emerald-600 text-white flex items-center justify-center font-bold text-[11px] shrink-0">
                <i class="fa-solid fa-wifi"></i>
              </div>
              <div>
                <p class="text-[11px] font-bold text-emerald-700">4. Aktif</p>
                <p class="text-[10px] text-emerald-600 font-semibold">Siap pakai</p>
              </div>
            @else
              <div class="w-7 h-7 rounded-full bg-gray-200 text-gray-400 flex items-center justify-center font-bold text-[11px] shrink-0">
                4
              </div>
              <div>
                <p class="text-[11px] font-bold text-gray-400">4. Aktif</p>
                <p class="text-[10px] text-gray-400">Tahap akhir</p>
              </div>
            @endif
          </div>
        </div>
      </div>

      <!-- Info Paket Internet -->
      <div>
        <h3 class="text-[11px] font-bold text-gray-400 uppercase tracking-wider mb-2">Paket Langganan</h3>
        <div class="border border-black rounded-xl p-3.5 sm:p-4 bg-white flex flex-col sm:flex-row justify-between items-start sm:items-center gap-2.5">
          <div class="flex items-center gap-3">
            <div class="w-10 h-10 rounded-xl bg-red-50 flex items-center justify-center text-brand text-lg shrink-0">
              <i class="fa-solid fa-wifi"></i>
            </div>
            <div>
              <h4 class="font-extrabold text-black text-sm">{{ $customerData['package_name'] ?? 'Paket 20 Mbps' }}</h4>
              <p class="text-[11px] text-gray-500">{{ $customerData['speed'] ?? '20 Mbps' }} • Unlimited tanpa FUP</p>
            </div>
          </div>
          <div class="text-left sm:text-right">
            <p class="font-extrabold text-brand text-sm sm:text-base">Rp{{ $customerData['price'] ?? '110.000' }} <span class="text-[11px] text-gray-500 font-normal">/bulan</span></p>
            <p class="text-[10px] text-gray-500 font-medium">Gratis pemasangan kabel standar</p>
          </div>
        </div>
      </div>

      <!-- Grid Detail Informasi Pelanggan & Jadwal -->
      <div class="grid grid-cols-1 md:grid-cols-2 gap-4">

        <!-- Box Data Pelanggan -->
        <div>
          <h3 class="text-[11px] font-bold text-gray-400 uppercase tracking-wider mb-2">Informasi Pelanggan</h3>
          <div class="border border-gray-200 rounded-xl p-3.5 sm:p-4 space-y-2.5 text-xs bg-gray-50/70">
            <div>
              <p class="text-gray-400 text-[10px]">Nama Pelanggan</p>
              <p class="font-bold text-black flex items-center gap-2">
                <i class="fa-regular fa-user text-brand"></i> {{ $customerData['name'] }}
              </p>
            </div>
            <div>
              <p class="text-gray-400 text-[10px]">No. HP / WhatsApp</p>
              <p class="font-bold text-black flex items-center gap-2">
                <i class="fa-solid fa-phone text-brand"></i> {{ $customerData['phone'] }}
              </p>
            </div>
            <div>
              <p class="text-gray-400 text-[10px]">Email</p>
              <p class="font-bold text-black flex items-center gap-2">
                <i class="fa-regular fa-envelope text-brand"></i> {{ $customerData['email'] }}
              </p>
            </div>
            <div>
              <p class="text-gray-400 text-[10px]">No. KTP (NIK)</p>
              <p class="font-bold text-black font-mono flex items-center gap-2">
                <i class="fa-regular fa-id-card text-brand font-sans"></i> {{ $customerData['id_card_number'] ?? '-' }}
              </p>
            </div>
            <div>
              <p class="text-gray-400 text-[10px]">Tempat, Tanggal Lahir</p>
              <p class="font-bold text-black flex items-center gap-2">
                <i class="fa-regular fa-calendar text-brand"></i>
                {{ $customerData['birth_place'] ?? '' }}{{ (!empty($customerData['birth_place']) && !empty($customerData['birth_date'])) ? ', ' : '' }}{{ !empty($customerData['birth_date']) ? \Carbon\Carbon::parse($customerData['birth_date'])->translatedFormat('d F Y') : '-' }}
              </p>
            </div>
            <div>
              <p class="text-gray-400 text-[10px]">Alamat Pemasangan</p>
              <p class="font-bold text-black leading-snug flex items-start gap-2">
                <i class="fa-solid fa-location-dot text-brand mt-0.5 shrink-0"></i>
                <span>{{ $customerData['address'] }}</span>
              </p>
              @if(!empty($customerData['latitude']) && !empty($customerData['longitude']))
                <div class="mt-1.5 flex flex-wrap items-center gap-2 text-[10px]">
                  <span class="inline-flex items-center gap-1 bg-red-50 text-brand px-2 py-0.5 rounded border border-red-200">
                    <i class="fa-solid fa-crosshairs text-[9px]"></i> GPS: {{ $customerData['latitude'] }}, {{ $customerData['longitude'] }}
                  </span>
                  <a href="https://www.google.com/maps?q={{ $customerData['latitude'] }},{{ $customerData['longitude'] }}" target="_blank" class="text-brand font-bold hover:underline inline-flex items-center gap-1">
                    <span>Buka Maps</span>
                    <i class="fa-solid fa-arrow-up-right-from-square text-[8px]"></i>
                  </a>
                </div>
              @endif
            </div>
          </div>
        </div>

        <!-- Box Jadwal & Teknisi -->
        <div>
          <h3 class="text-[11px] font-bold text-gray-400 uppercase tracking-wider mb-2">Jadwal & Pembayaran</h3>
          <div class="border border-gray-200 rounded-xl p-3.5 sm:p-4 space-y-2.5 text-xs bg-gray-50/70">
            <div>
              <p class="text-gray-400 text-[10px]">Nomor Order</p>
              <p class="font-extrabold text-brand font-mono">{{ $customerData['order_number'] }}</p>
            </div>
            <div>
              <p class="text-gray-400 text-[10px]">Jadwal Pemasangan</p>
              <p class="font-bold text-black flex items-center gap-2">
                <i class="fa-regular fa-clock text-brand"></i>
                @if(!empty($customerData['installation_date']))
                  {{ \Carbon\Carbon::parse($customerData['installation_date'])->translatedFormat('d M Y') }}
                @else
                  Sesuai konfirmasi admin
                @endif
                <span class="text-gray-500 font-normal">
                  ({{ ($customerData['installation_time'] ?? '') == 'pagi' ? 'Pagi 08:00-12:00' : 'Siang 13:00-16:00' }})
                </span>
              </p>
            </div>
            <div>
              <p class="text-gray-400 text-[10px]">Teknisi Lapangan</p>
              @if(!empty($customerData['technician']))
                <p class="font-bold text-black flex items-center gap-2">
                  <i class="fa-solid fa-user-gear text-brand"></i> {{ $customerData['technician'] }}
                </p>
              @else
                <p class="text-gray-500 italic flex items-center gap-2">
                  <i class="fa-solid fa-user-clock text-gray-400"></i> Menunggu penugasan admin
                </p>
              @endif
            </div>
            <div>
              <p class="text-gray-400 text-[10px]">Metode Pembayaran</p>
              <p class="font-bold text-black">
                {{ $customerData['payment_method'] ?? 'Bayar Setelah Terpasang' }}
              </p>
            </div>
            <div>
              <p class="text-gray-400 text-[10px] mb-0.5">Status Pembayaran</p>
              @if($isSelesai && ($customerData['payment_status'] ?? '') === 'Lunas')
                <span class="bg-emerald-100 text-emerald-800 px-2.5 py-0.5 rounded-full text-[10px] font-bold inline-flex items-center gap-1">
                  <i class="fa-solid fa-check"></i> Sudah Lunas
                </span>
              @else
                <span class="bg-amber-100 text-amber-800 px-2.5 py-0.5 rounded-full text-[10px] font-bold inline-flex items-center gap-1">
                  <i class="fa-regular fa-clock"></i> Bayar Setelah Terpasang
                </span>
              @endif
            </div>
            @if(!empty($customerData['admin_notes']))
              <div class="pt-2 border-t border-gray-200">
                <p class="text-gray-400 text-[10px]">Catatan Admin</p>
                <p class="text-gray-700 italic text-[11px]">{{ $customerData['admin_notes'] }}</p>
              </div>
            @endif
          </div>
        </div>

      </div>

      <!-- Rincian Biaya -->
      <div class="pt-3 border-t border-gray-200">
        <h3 class="text-[11px] font-bold text-gray-400 uppercase tracking-wider mb-2">Rincian Biaya</h3>
        <div class="space-y-1.5 text-xs">
          <div class="flex justify-between text-gray-600">
            <span>Biaya Langganan {{ $customerData['package_name'] ?? 'Paket WiFi' }}</span>
            <span class="font-bold text-black">Rp{{ $customerData['price'] ?? '110.000' }}</span>
          </div>
          <div class="flex justify-between text-gray-600">
            <span>Biaya Pemasangan</span>
            <span class="font-bold text-emerald-600">Gratis</span>
          </div>
          <div class="border-t border-gray-200 pt-2 flex justify-between items-center text-xs">
            <span class="font-extrabold text-black">Total Tagihan Saat Aktif</span>
            <span class="font-extrabold text-brand text-sm sm:text-base">Rp{{ $customerData['total'] ?? '110.000' }}</span>
          </div>
        </div>
      </div>

      <!-- Tombol Aksi Bawah -->
      <div class="pt-3 flex flex-col sm:flex-row justify-between items-center gap-2.5 border-t border-gray-100">
        <!-- Hubungi Admin via WA -->
        <a href="https://wa.me/628818679774?text={{ urlencode('Halo Admin BANTERPOOL, saya ingin menanyakan progres status pesanan saya dengan No. Order: ' . ($customerData['order_number'] ?? '') . ' atas nama ' . ($customerData['name'] ?? '') . '.') }}" 
           target="_blank"
           class="w-full sm:w-auto inline-flex items-center justify-center gap-2 bg-emerald-600 hover:bg-emerald-700 text-white font-bold px-5 py-2.5 rounded-xl text-xs transition shadow-sm">
          <i class="fa-brands fa-whatsapp text-sm"></i>
          <span>Hubungi Admin via WhatsApp</span>
        </a>

        <div class="flex items-center gap-2 w-full sm:w-auto">
          <a href="{{ route('home') }}" class="flex-1 sm:flex-initial border border-gray-300 hover:bg-gray-100 text-gray-700 font-bold px-5 py-2.5 rounded-xl text-xs transition text-center">
            Ke Beranda
          </a>
          @if($isSelesai)
            <a href="{{ route('tagihan') }}" class="flex-1 sm:flex-initial bg-brand hover:bg-brand-700 text-white font-bold px-5 py-2.5 rounded-xl text-xs transition text-center shadow-sm inline-flex items-center justify-center gap-1.5">
              <i class="fa-solid fa-file-invoice-dollar"></i>
              <span>Kelola Tagihan</span>
            </a>
          @endif
        </div>
      </div>

      <!-- Keterangan Kebijakan 1 Akun 1 Layanan -->
      <div class="pt-2 border-t border-gray-100 flex items-center gap-2 text-[11px] text-gray-500">
        <i class="fa-solid fa-circle-info text-amber-500 shrink-0"></i>
        <span>Ketentuan: 1 akun hanya untuk 1 layanan internet Banterpool.</span>
      </div>

    </div>

  @else
    <!-- Empty State Pemesanan Pelanggan -->
    <div class="border border-slate-200 rounded-2xl p-6 sm:p-10 bg-white text-center shadow-xs">
      <div class="w-12 h-12 rounded-xl bg-red-50 text-brand flex items-center justify-center mx-auto mb-3 text-xl">
        <i class="fa-solid fa-box-open"></i>
      </div>
      <h2 class="text-base sm:text-lg font-extrabold text-slate-900 mb-1.5">Belum Ada Pemesanan Ditemukan</h2>
      <p class="text-xs sm:text-sm text-slate-500 max-w-md mx-auto mb-6">
        Nomor pesanan tidak ditemukan atau Anda belum memiliki riwayat pengajuan pesanan. Masukkan nomor order Anda di kolom pencarian di atas atau ajukan pesanan baru sekarang.
      </p>
      <div class="flex flex-wrap items-center justify-center gap-3">
        <a href="{{ route('paket') }}" class="inline-flex items-center gap-2 bg-brand hover:bg-brand-700 text-white font-bold text-xs px-6 py-3 rounded-xl transition shadow-xs">
          <i class="fa-solid fa-wifi"></i>
          <span>Pilih Paket Langganan</span>
        </a>
        <a href="{{ route('home') }}" class="inline-flex items-center gap-2 border border-slate-300 text-slate-700 hover:bg-slate-50 font-bold text-xs px-6 py-3 rounded-xl transition">
          <i class="fa-solid fa-house"></i>
          <span>Ke Beranda</span>
        </a>
      </div>
    </div>
  @endif

</div>

@if($hasOrder ?? false)
  @php
    $pStatus = $customerData['status'] ?? 'Menunggu Konfirmasi';
    $pIsSelesai = in_array($pStatus, ['Selesai', 'Aktif']);
    $pPaidDone = $pIsSelesai && (($customerData['payment_status'] ?? '') === 'Lunas');
    $pTimeLabel = ($customerData['installation_time'] ?? '') == 'pagi' ? 'Pagi (08:00 - 12:00 WIB)' : 'Siang (13:00 - 16:00 WIB)';
    $pBirthInfo = trim(($customerData['birth_place'] ?? '') . ((!empty($customerData['birth_place']) && !empty($customerData['birth_date'])) ? ', ' : '') . (!empty($customerData['birth_date']) ? \Carbon\Carbon::parse($customerData['birth_date'])->translatedFormat('d M Y') : ''));
  @endphp

  <!-- Dokumen Cetak Bukti 1 Halaman (Hanya Tampil Saat Print) -->
  <div id="order-print-proof">
    <!-- Kop Dokumen -->
    <div class="print-kop">
      <div>
        <div style="font-size: 16px; font-weight: 900; letter-spacing: 0.02em; color: #111827;">
          BANTER<span style="color: #D31818;">POOL</span>
        </div>
        <div style="font-size: 9px; color: #4b5563;">
          PT Saga Infrastruktur Media Selaras • Fiber Broadband Internet
        </div>
      </div>
      <div style="text-align: right;">
        <div style="font-size: 11px; font-weight: 800; text-transform: uppercase; letter-spacing: 0.04em;">
          Bukti Pengajuan Pemesanan
        </div>
        <div style="font-size: 10px; font-weight: 700; font-family: monospace; color: #D31818;">
          {{ $customerData['order_number'] ?? '-' }}
        </div>
        <div style="font-size: 8.5px; color: #6b7280;">
          Diajukan: {{ !empty($customerData['created_at']) ? \Carbon\Carbon::parse($customerData['created_at'])->translatedFormat('d M Y, H:i') : now()->translatedFormat('d M Y, H:i') }} WIB
        </div>
      </div>
    </div>

    <!-- Bar Status Ringkas -->
    <div class="print-box" style="display: flex; justify-content: space-between; align-items: center; background: #f9fafb; margin-bottom: 10px;">
      <div>
        <span style="font-size: 9px; color: #6b7280;">Status Pesanan:</span>
        <strong style="font-size: 10.5px; color: #111827; margin-left: 4px;">{{ $pStatus }}</strong>
      </div>
      <div>
        <span style="font-size: 9px; color: #6b7280;">Status Pembayaran:</span>
        <strong style="font-size: 10px; color: #111827; margin-left: 4px;">
          {{ $pPaidDone ? 'Sudah Lunas' : 'Bayar Setelah Terpasang' }}
        </strong>
      </div>
    </div>

    <!-- Informasi Pelanggan & Jadwal -->
    <div class="print-grid-2">
      <div class="print-box">
        <div class="print-box-title">Informasi Pelanggan</div>
        <div class="print-row">
          <span class="print-label">Nama</span>
          <span class="print-value">{{ $customerData['name'] ?? '-' }}</span>
        </div>
        <div class="print-row">
          <span class="print-label">No. HP / WA</span>
          <span class="print-value">{{ $customerData['phone'] ?? '-' }}</span>
        </div>
        <div class="print-row">
          <span class="print-label">Email</span>
          <span class="print-value">{{ $customerData['email'] ?? '-' }}</span>
        </div>
        <div class="print-row">
          <span class="print-label">No. KTP (NIK)</span>
          <span class="print-value" style="font-family: monospace;">{{ $customerData['id_card_number'] ?? '-' }}</span>
        </div>
        @if(!empty($pBirthInfo))
          <div class="print-row">
            <span class="print-label">TTL</span>
            <span class="print-value">{{ $pBirthInfo }}</span>
          </div>
        @endif
        <div class="print-row" style="align-items: flex-start;">
          <span class="print-label">Alamat</span>
          <span class="print-value" style="max-width: 68%;">{{ $customerData['address'] ?? '-' }}</span>
        </div>
        @if(!empty($customerData['latitude']) && !empty($customerData['longitude']))
          <div class="print-row">
            <span class="print-label">Koordinat GPS</span>
            <span class="print-value" style="font-family: monospace;">{{ $customerData['latitude'] }}, {{ $customerData['longitude'] }}</span>
          </div>
        @endif
      </div>

      <div class="print-box">
        <div class="print-box-title">Layanan & Jadwal Pemasangan</div>
        <div class="print-row">
          <span class="print-label">Paket Layanan</span>
          <span class="print-value">{{ $customerData['package_name'] ?? 'Paket 20 Mbps' }}</span>
        </div>
        <div class="print-row">
          <span class="print-label">Kecepatan</span>
          <span class="print-value">{{ $customerData['speed'] ?? '20 Mbps' }} (Unlimited)</span>
        </div>
        <div class="print-row">
          <span class="print-label">Jadwal Pasang</span>
          <span class="print-value">
            @if(!empty($customerData['installation_date']))
              {{ \Carbon\Carbon::parse($customerData['installation_date'])->translatedFormat('d M Y') }} • {{ $pTimeLabel }}
            @else
              Menyesuaikan admin ({{ $pTimeLabel }})
            @endif
          </span>
        </div>
        <div class="print-row">
          <span class="print-label">Teknisi</span>
          <span class="print-value">{{ !empty($customerData['technician']) ? $customerData['technician'] : 'Menunggu penugasan admin' }}</span>
        </div>
        <div class="print-row">
          <span class="print-label">Metode Bayar</span>
          <span class="print-value">{{ $customerData['payment_method'] ?? 'Bayar Setelah Pemasangan' }}</span>
        </div>
        @if(!empty($customerData['admin_notes']))
          <div class="print-row" style="align-items: flex-start;">
            <span class="print-label">Catatan Admin</span>
            <span class="print-value" style="max-width: 65%;">{{ $customerData['admin_notes'] }}</span>
          </div>
        @endif
      </div>
    </div>

    <!-- Rincian Biaya -->
    <div class="print-box" style="margin-bottom: 10px;">
      <div class="print-box-title">Rincian Estimasi Biaya</div>
      <div class="print-row">
        <span class="print-label">Biaya Langganan {{ $customerData['package_name'] ?? 'Paket WiFi' }}</span>
        <span class="print-value">Rp{{ $customerData['price'] ?? '110.000' }} /bulan</span>
      </div>
      <div class="print-row">
        <span class="print-label">Biaya Pemasangan & Konfigurasi</span>
        <span class="print-value" style="color: #059669;">Gratis (Promo Pemasangan)</span>
      </div>
      <div class="print-row" style="border-top: 1px solid #d1d5db; padding-top: 5px; margin-top: 5px;">
        <span style="font-size: 10px; font-weight: 700; color: #111827;">Total Tagihan Saat Layanan Aktif</span>
        <span style="font-size: 11px; font-weight: 800; color: #D31818;">Rp{{ $customerData['total'] ?? '110.000' }}</span>
      </div>
    </div>

    <!-- Catatan & Footer Dokumen -->
    <div style="border-top: 1px dashed #d1d5db; padding-top: 7px; font-size: 8.5px; color: #4b5563;">
      <p style="margin: 0 0 3px 0;"><strong>Catatan:</strong> Pembayaran baru dilakukan setelah teknisi selesai memasang perangkat dan koneksi internet aktif normal. 1 akun hanya berlaku untuk 1 layanan internet BANTERPOOL.</p>
      <div style="display: flex; justify-content: space-between; color: #6b7280; margin-top: 4px;">
        <span>Admin WhatsApp: 0881-8679-774 | Email: banterpool@gmail.com</span>
        <span>Dicetak: {{ now('Asia/Jakarta')->translatedFormat('d M Y, H:i') }} WIB</span>
      </div>
    </div>
  </div>
@endif
@endsection

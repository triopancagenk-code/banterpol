@push('styles')
  <style>
      .order-stepper {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        align-items: start;
        width: 100%;
      }
      .order-stepper-step {
        position: relative;
        display: flex;
        flex-direction: column;
        align-items: center;
        gap: 0.25rem;
        text-align: center;
        min-width: 0;
        padding-left: 2px;
        padding-right: 2px;
      }
      .order-stepper-line {
        position: absolute;
        top: 9px;
        left: 50%;
        width: 100%;
        height: 2px;
        z-index: 0;
      }
      .order-stepper-circle {
        position: relative;
        z-index: 10;
        width: 1.25rem;
        height: 1.25rem;
        font-size: 9px;
        flex-shrink: 0;
      }
      .order-stepper-circle i {
        font-size: 9px;
      }
      .order-stepper-circle--outline {
        background-color: #ffffff;
      }
      .order-stepper-label {
        width: 100%;
        min-width: 0;
        line-height: 1.25;
      }
      .order-stepper-title {
        font-size: 9px;
        line-height: 1.25;
      }
      .order-stepper-sub {
        font-size: 8px;
        line-height: 1.25;
      }
      .order-stepper-connector {
        display: none;
      }

      @media (min-width: 640px) {
        .order-stepper {
          display: flex;
          align-items: center;
          justify-content: space-between;
        }
        .order-stepper-step {
          flex-direction: row;
          gap: 0.5rem;
          text-align: left;
          flex-shrink: 0;
          padding-left: 0;
          padding-right: 0;
        }
        .order-stepper-line {
          display: none;
        }
        .order-stepper-circle {
          width: 1.75rem;
          height: 1.75rem;
          font-size: 0.75rem;
        }
        .order-stepper-circle i {
          font-size: 0.75rem;
        }
        .order-stepper-circle--clock i {
          font-size: 10px;
        }
        .order-stepper-circle--outline {
          background-color: transparent;
        }
        .order-stepper-label {
          width: auto;
        }
        .order-stepper-title {
          font-size: 0.75rem;
          white-space: nowrap;
        }
        .order-stepper-sub {
          font-size: 10px;
          overflow: visible;
          text-overflow: clip;
          white-space: normal;
        }
        .order-stepper-connector {
          display: block;
          flex: 1 1 0%;
          height: 2px;
          min-width: 6px;
          margin-left: 0.625rem;
          margin-right: 0.625rem;
        }
        .order-stepper--spacious .order-stepper-connector {
          margin-left: 0.75rem;
          margin-right: 0.75rem;
        }
      }
  </style>
@endpush

<div class="order-stepper {{ !empty($spaciousConnectors) ? 'order-stepper--spacious' : '' }} {{ $containerClass ?? '' }}">
  <!-- Step 1: Pilih Paket -->
  <div class="order-stepper-step">
    <div class="order-stepper-line bg-brand"></div>
    <div class="order-stepper-circle rounded-full bg-brand text-white flex items-center justify-center font-bold">
      <i class="fa-solid fa-check"></i>
    </div>
    <div class="order-stepper-label">
      <p class="order-stepper-title font-bold text-black">Pilih Paket</p>
      <p class="order-stepper-sub text-gray-400 truncate">{{ $packageName }}</p>
    </div>
  </div>
  <div class="order-stepper-connector bg-brand"></div>

  <!-- Step 2: Data Pelanggan -->
  <div class="order-stepper-step">
    <div class="order-stepper-line bg-brand"></div>
    <div class="order-stepper-circle rounded-full bg-brand text-white flex items-center justify-center font-bold">
      <i class="fa-solid fa-check"></i>
    </div>
    <div class="order-stepper-label">
      <p class="order-stepper-title font-bold text-black">Data Pelanggan</p>
      <p class="order-stepper-sub text-gray-400">Lengkap</p>
    </div>
  </div>
  <div class="order-stepper-connector bg-brand"></div>

  <!-- Step 3: Konfirmasi Pesanan -->
  <div class="order-stepper-step">
    <div class="order-stepper-line {{ ($currentStep ?? 3) >= 4 ? 'bg-brand' : 'bg-gray-200' }}"></div>
    <div class="order-stepper-circle rounded-full bg-brand text-white flex items-center justify-center font-bold">
      @if(($currentStep ?? 3) >= 4)
        <i class="fa-solid fa-check"></i>
      @else
        3
      @endif
    </div>
    <div class="order-stepper-label">
      <p class="order-stepper-title font-bold text-black">Konfirmasi</p>
      <p class="order-stepper-sub text-gray-400">Pesanan</p>
    </div>
  </div>
  <div class="order-stepper-connector {{ ($currentStep ?? 3) >= 4 ? 'bg-brand' : 'bg-gray-200' }}"></div>

  <!-- Step 4: Status Pengajuan -->
  <div class="order-stepper-step">
    @if(($currentStep ?? 3) >= 4)
      <div class="order-stepper-circle order-stepper-circle--clock rounded-full bg-amber-500 text-white flex items-center justify-center font-bold shadow-sm animate-pulse">
        <i class="fa-solid fa-clock"></i>
      </div>
      <div class="order-stepper-label">
        <p class="order-stepper-title font-bold text-amber-600">Status</p>
        <p class="order-stepper-sub text-amber-500 font-semibold">{{ $step4Subtitle ?? 'Menunggu' }}</p>
      </div>
    @else
      <div class="order-stepper-circle order-stepper-circle--outline rounded-full border border-black text-black flex items-center justify-center font-bold">
        4
      </div>
      <div class="order-stepper-label">
        <p class="order-stepper-title font-bold text-gray-400">Status</p>
        <p class="order-stepper-sub text-gray-400">{{ $step4Subtitle ?? 'Pengajuan' }}</p>
      </div>
    @endif
  </div>
</div>

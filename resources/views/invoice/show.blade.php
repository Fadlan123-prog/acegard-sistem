@extends('dashboard.index')

@section('title', 'Detail Invoice')

@section('breadcrumb', 'Invoices')

@section('content')

{{-- ═══ STEP TRACKER ══════════════════════════════════════════════════════════ --}}
@php
    $s1 = $invoice->isStep1Done();
    $s2 = $invoice->isStep2Done();
    $s3 = $invoice->isStep3Done();
    $stockDone = $invoice->isStockDeducted();
    $commissionPreviewData = $s2 && !$s3 ? app(\App\Services\CommissionReleaseService::class)->preview($invoice) : [];
    $commissionPreview     = $commissionPreviewData['rows'] ?? [];
    $isSecondCar           = $commissionPreviewData['is_second_car'] ?? false;
    $isThirdCar            = $commissionPreviewData['is_third_car']  ?? false;
@endphp

@include('invoice._dp-flow', ['invoice' => $invoice, 'type' => 'car'])

<x-ui.card class="mb-3">
    <div class="py-1">

        {{-- STEP BAR --}}
        <div class="d-flex align-items-center gap-0 mb-4" style="position:relative;">
            {{-- Line behind steps --}}
            <div style="position:absolute;top:20px;left:calc(16.67%);right:calc(16.67%);height:3px;
                background:linear-gradient(to right,
                    {{ $s2 ? '#16a34a' : '#e2e8f0' }} 50%,
                    {{ $s3 ? '#16a34a' : '#e2e8f0' }} 50%);
                z-index:0;"></div>

            @foreach([
                ['num'=>1,'done'=>$s1,'label'=>'DP + Kartu Garansi','sub'=>'Invoice & warranty card dibuat','icon'=>'mdi:file-document-check-outline'],
                ['num'=>2,'done'=>$s2,'label'=>'Pelunasan + Stok','sub'=>$s2 ? ($invoice->pelunasan_at?->isoFormat('D MMM Y') ?? '-') : 'Bayar sisa & potong stok','icon'=>'mdi:cash-check'],
                ['num'=>3,'done'=>$s3,'label'=>'Komisi Dirilis','sub'=>$s3 ? $invoice->commission_released_at?->isoFormat('D MMM Y, HH:mm') : 'Komisi ke teknisi & marketing','icon'=>'mdi:account-cash'],
            ] as $step)
            <div class="d-flex flex-column align-items-center flex-fill" style="position:relative;z-index:1;">
                <div class="rounded-circle d-flex align-items-center justify-content-center fw-bold mb-2"
                     style="width:40px;height:40px;font-size:1rem;
                     background:{{ $step['done'] ? '#16a34a' : ($step['num'] == $invoice->currentStep()+1 ? '#1d4ed8' : '#e2e8f0') }};
                     color:{{ $step['done'] || $step['num'] == $invoice->currentStep()+1 ? '#fff' : '#94a3b8' }};
                     border:3px solid {{ $step['done'] ? '#16a34a' : '#e2e8f0' }};">
                    @if($step['done'])
                        <iconify-icon icon="mdi:check" style="font-size:20px;"></iconify-icon>
                    @else
                        {{ $step['num'] }}
                    @endif
                </div>
                <div class="text-center">
                    <div class="fw-semibold small {{ $step['done'] ? 'text-success' : ($step['num'] == $invoice->currentStep()+1 ? 'text-primary' : 'text-muted') }}">
                        {{ $step['label'] }}
                    </div>
                    <div class="text-muted" style="font-size:.7rem;">{{ $step['sub'] }}</div>
                </div>
            </div>
            @endforeach
        </div>

        {{-- AKSI STEP --}}
        <div class="d-flex gap-3 flex-wrap">

            {{-- STEP 2: Pelunasan --}}
            @if($s1 && !$s2 && $invoice->isQcBlocking())
            <div class="border rounded-3 p-3 flex-fill" style="background:{{ $invoice->isQcFailed() ? '#fef2f2' : '#fffbeb' }};border-color:{{ $invoice->isQcFailed() ? '#fecaca' : '#fde68a' }}!important;">
                <div class="fw-semibold mb-2" style="color:{{ $invoice->isQcFailed() ? '#b91c1c' : '#92400e' }};">
                    <iconify-icon icon="{{ $invoice->isQcFailed() ? 'mdi:close-circle-outline' : 'mdi:clock-outline' }}" class="me-1"></iconify-icon>
                    {{ $invoice->isQcFailed() ? 'QC Ditolak' : 'Menunggu Pemeriksaan QC' }}
                </div>
                <div class="text-muted small">
                    @if($invoice->isQcFailed())
                        Pekerjaan dikembalikan ke teknisi untuk diperbaiki.
                        @if($invoice->qc_notes)
                            <br><strong>Catatan:</strong> {{ $invoice->qc_notes }}
                        @endif
                    @else
                        Pelunasan tidak dapat dicatat sampai supervisor menyetujui QC di halaman
                        <a href="{{ route('work-orders.index', ['work_status' => 'pending_qc']) }}">Penugasan Pekerjaan</a>.
                    @endif
                </div>
            </div>
            @elseif($s1 && !$s2 && !$invoice->isFinalIssued())
            <div class="border rounded-3 p-3 flex-fill" style="background:#f8fafc;">
                <div class="fw-semibold mb-1"><iconify-icon icon="mdi:file-clock-outline" class="me-1"></iconify-icon>Menunggu Invoice Utama</div>
                <div class="text-muted small">Pelunasan dicatat setelah invoice utama diterbitkan, yaitu setelah pekerjaan selesai.</div>
            </div>
            @elseif($s1 && !$s2)
            <div class="border rounded-3 p-3 flex-fill" style="background:#f0f9ff;border-color:#bae6fd!important;">
                <div class="fw-semibold mb-2" style="color:#0369a1;">
                    <iconify-icon icon="mdi:cash-check" class="me-1"></iconify-icon>Catat Pelunasan
                </div>
                <div class="text-muted small mb-3">
                    Sisa tagihan:
                    <strong class="text-danger">Rp{{ number_format($invoice->remaining_payment, 0, ',', '.') }}</strong>
                </div>
                <form method="POST" action="{{ route('invoice.pelunasan', $invoice->id) }}"
                      onsubmit="var r={{ (int) $invoice->remaining_payment }},a=parseInt(this.amount.value||r);return confirm(a>=r?'Konfirmasi pelunasan Rp'+r.toLocaleString('id-ID')+'?':'Catat pembayaran sebagian Rp'+a.toLocaleString('id-ID')+'? Sisa Rp'+(r-a).toLocaleString('id-ID')+' tetap tertagih.')">
                    @csrf
                    <div class="row g-2 align-items-end">
                        <div class="col-md-4">
                            <label class="form-label small mb-1">Jumlah dibayar (Rp)</label>
                            <input type="number" name="amount" min="1" max="{{ (int) $invoice->remaining_payment }}" step="1"
                                   value="{{ (int) $invoice->remaining_payment }}"
                                   class="form-control form-control-sm @error('amount') is-invalid @enderror">
                            @error('amount')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            <div class="form-text">Kurang dari sisa = pembayaran sebagian.</div>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small mb-1">Metode</label>
                            <select name="payment_method" class="form-select form-select-sm">
                                <option value="">Metode bayar...</option>
                                @foreach(['cash'=>'Cash','transfer'=>'Transfer','credit'=>'Kredit','tokopedia'=>'Tokopedia'] as $v=>$l)
                                    <option value="{{ $v }}" {{ $invoice->payment_method === $v ? 'selected' : '' }}>{{ $l }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small mb-1">Catatan</label>
                            <input type="text" name="notes" maxlength="255" class="form-control form-control-sm" placeholder="Opsional">
                        </div>
                        <div class="col-md-2">
                            <x-ui.button type="submit" variant="primary" size="sm" class="text-nowrap w-100">
                                <iconify-icon icon="mdi:check" class="me-1"></iconify-icon>Catat
                            </x-ui.button>
                        </div>
                    </div>
                </form>
                @include('invoice._payment-history')
            </div>
            @elseif($s2)
            <div class="d-flex gap-2 flex-wrap">
                <div class="border rounded-3 p-3" style="background:#f0fdf4;border-color:#bbf7d0!important;min-width:180px;">
                    <div class="fw-semibold text-success small">
                        <iconify-icon icon="mdi:check-circle" class="me-1"></iconify-icon>Pelunasan Tercatat
                    </div>
                    <div class="text-muted" style="font-size:.75rem;">
                        {{ $invoice->pelunasan_at?->isoFormat('D MMM Y, HH:mm') ?? '-' }}
                    </div>
                </div>
                <div class="border rounded-3 p-3"
                     style="background:{{ $stockDone ? '#f0fdf4' : '#fef9c3' }};border-color:{{ $stockDone ? '#bbf7d0' : '#fde047' }}!important;min-width:180px;">
                    <div class="fw-semibold small {{ $stockDone ? 'text-success' : '' }}"
                         style="{{ !$stockDone ? 'color:#a16207;' : '' }}">
                        <iconify-icon icon="{{ $stockDone ? 'mdi:check-circle' : 'mdi:alert-circle-outline' }}" class="me-1"></iconify-icon>
                        Stok {{ $stockDone ? 'Terpotong' : 'Belum Terpotong' }}
                    </div>
                    <div class="text-muted" style="font-size:.75rem;">
                        {{ $stockDone ? $invoice->stock_deducted_at?->isoFormat('D MMM Y, HH:mm') : 'Perlu diperiksa' }}
                    </div>
                    @if(!$stockDone)
                    <form method="POST" action="{{ route('invoice.pelunasan', $invoice->id) }}" class="mt-2"
                          onsubmit="return confirm('Coba potong stok lagi untuk invoice ini?')">
                        @csrf
                        <x-ui.button type="submit" variant="secondary" size="sm">
                            <iconify-icon icon="mdi:refresh" class="me-1"></iconify-icon>Potong Stok Ulang
                        </x-ui.button>
                    </form>
                    @endif
                </div>
            </div>
            @include('invoice._payment-history')
            @endif

            {{-- STEP 3: Rilis Komisi --}}
            @if($s2 && !$s3)
            <div class="border rounded-3 p-3 flex-fill" style="background:#fdf4ff;border-color:#e9d5ff!important;">
                <div class="fw-semibold mb-2" style="color:#7c3aed;">
                    <iconify-icon icon="mdi:account-cash" class="me-1"></iconify-icon>Rilis Komisi
                </div>

                {{-- Badge urutan mobil hari ini --}}
                @if($isThirdCar)
                <x-ui.alert type="danger" class="mb-2 d-flex gap-2 align-items-center py-2" style="font-size:.8rem;">
                    <iconify-icon icon="mdi:car-multiple" style="font-size:16px;flex-shrink:0;"></iconify-icon>
                    <span><strong>Mobil ke-3</strong> hari ini — rate otomatis naik ke <strong>Fullset Ekstra Plus</strong></span>
                </x-ui.alert>
                @elseif($isSecondCar)
                <x-ui.alert type="warning" class="mb-2 d-flex gap-2 align-items-center py-2" style="font-size:.8rem;">
                    <iconify-icon icon="mdi:car-multiple" style="font-size:16px;flex-shrink:0;"></iconify-icon>
                    <span><strong>Mobil ke-2</strong> hari ini — rate otomatis naik ke <strong>Fullset Ekstra</strong></span>
                </x-ui.alert>
                @endif

                @if(count($commissionPreview))
                <div class="mb-3">
                    @foreach($commissionPreview as $cp)
                    <div class="d-flex justify-content-between align-items-center py-1 border-bottom small">
                        <div>
                            <span class="badge me-1" style="font-size:.65rem;
                                background:{{ $cp['role']==='installer' ? '#eff6ff' : ($cp['role']==='marketing' ? '#fdf4ff' : '#fff7ed') }};
                                color:{{ $cp['role']==='installer' ? '#1d4ed8' : ($cp['role']==='marketing' ? '#7c3aed' : '#c2410c') }};">
                                {{ ucfirst(str_replace('_',' ',$cp['role'])) }}
                            </span>
                            {{ $cp['employee_name'] }}
                            @if(!empty($cp['note']))
                            <div class="text-muted" style="font-size:.65rem;padding-left:4px;">{{ $cp['note'] }}</div>
                            @endif
                        </div>
                        <span class="fw-semibold">Rp{{ number_format($cp['amount'], 0, ',', '.') }}</span>
                    </div>
                    @endforeach
                </div>
                @else
                <div class="text-muted small mb-3">Tidak ada komisi yang akan dirilis.</div>
                @endif

                <form method="POST" action="{{ route('invoice.release-commission', $invoice->id) }}"
                      onsubmit="return confirm('Rilis komisi untuk invoice ini?\nTindakan ini tidak dapat dibatalkan.')">
                    @csrf

                    {{-- Checkbox Lebaran --}}
                    <div class="form-check mb-3">
                        <input class="form-check-input" type="checkbox" name="lebaran" value="1" id="chkLebaran"
                               onchange="updateLebaranPreview(this.checked)">
                        <label class="form-check-label small fw-semibold" for="chkLebaran" style="color:#c2410c;">
                            <iconify-icon icon="mdi:star" class="me-1" style="color:#f59e0b;"></iconify-icon>
                            Bonus Lebaran (2× rate)
                        </label>
                    </div>

                    <x-ui.button type="submit" size="sm" class="w-100" style="background:#7c3aed;color:#fff;">
                        <iconify-icon icon="mdi:send-check" class="me-1"></iconify-icon>Rilis Komisi Sekarang
                    </x-ui.button>
                </form>
            </div>
            @elseif($s3)
            <div class="border rounded-3 p-3" style="background:#f0fdf4;border-color:#bbf7d0!important;min-width:200px;">
                <div class="fw-semibold text-success small">
                    <iconify-icon icon="mdi:check-circle" class="me-1"></iconify-icon>Komisi Telah Dirilis
                </div>
                <div class="text-muted" style="font-size:.75rem;">
                    {{ $invoice->commission_released_at?->isoFormat('D MMM Y, HH:mm') ?? '-' }}
                </div>
                @if(auth()->user()->hasRole('superadmin'))
                <form method="POST" action="{{ route('invoice.rerelease-commission', $invoice->id) }}"
                      class="mt-2"
                      onsubmit="return confirm('Rilis ULANG komisi?\nKomisi lama akan dihapus dan dihitung ulang.\nGunakan hanya jika komisi sebelumnya salah.')">
                    @csrf
                    <x-ui.button type="submit" variant="outline" size="sm" class="w-100" style="font-size:.72rem;">
                        <iconify-icon icon="mdi:refresh" class="me-1"></iconify-icon>Rilis Ulang (Koreksi)
                    </x-ui.button>
                </form>
                @endif
            </div>
            @endif

        </div>
    </div>
</x-ui.card>
{{-- ═══ END STEP TRACKER ═════════════════════════════════════════════════════ --}}

{{-- ═══ TEKNISI & KENEK BAR ═══════════════════════════════════════════════════ --}}
<x-ui.card class="mb-3">
    <div class="d-flex flex-wrap gap-4 align-items-center">
        <div class="d-flex align-items-center gap-2">
            <span class="d-flex align-items-center justify-content-center rounded-circle"
                  style="width:34px;height:34px;background:#eff6ff;flex-shrink:0;">
                <iconify-icon icon="mdi:account-hard-hat" style="color:#1d4ed8;font-size:18px;"></iconify-icon>
            </span>
            <div>
                <div style="font-size:.7rem;color:#6b7280;font-weight:600;text-transform:uppercase;letter-spacing:.04em;">Teknisi</div>
                <div class="fw-semibold" style="font-size:.9rem;">
                    {{ $customer->tukang?->name ?? '<span class="text-muted fst-italic" style="font-size:.8rem;">Belum ditentukan</span>' }}
                </div>
            </div>
        </div>
        <div style="width:1px;height:36px;background:#e5e7eb;"></div>
        <div class="d-flex align-items-center gap-2">
            <span class="d-flex align-items-center justify-content-center rounded-circle"
                  style="width:34px;height:34px;background:#f0fdf4;flex-shrink:0;">
                <iconify-icon icon="mdi:account-wrench" style="color:#16a34a;font-size:18px;"></iconify-icon>
            </span>
            <div>
                <div style="font-size:.7rem;color:#6b7280;font-weight:600;text-transform:uppercase;letter-spacing:.04em;">Kenek</div>
                <div class="fw-semibold" style="font-size:.9rem;">
                    {{ $customer->kenek?->name ?? '<span class="text-muted fst-italic" style="font-size:.8rem;">—</span>' }}
                </div>
            </div>
        </div>
        @if($customer->install_date)
        <div style="width:1px;height:36px;background:#e5e7eb;"></div>
        <div class="d-flex align-items-center gap-2">
            <span class="d-flex align-items-center justify-content-center rounded-circle"
                  style="width:34px;height:34px;background:#fdf4ff;flex-shrink:0;">
                <iconify-icon icon="mdi:calendar-check" style="color:#7c3aed;font-size:18px;"></iconify-icon>
            </span>
            <div>
                <div style="font-size:.7rem;color:#6b7280;font-weight:600;text-transform:uppercase;letter-spacing:.04em;">Tgl Pemasangan</div>
                <div class="fw-semibold" style="font-size:.9rem;">
                    {{ \Carbon\Carbon::parse($customer->install_date)->isoFormat('D MMM Y') }}
                </div>
            </div>
        </div>
        @endif
    </div>
</x-ui.card>
{{-- ═══ END TEKNISI & KENEK BAR ════════════════════════════════════════════════ --}}

<x-ui.card>
    @slot('header')
        <div class="ui-card-title">Detail Invoice #{{ $invoice->invoice_number }}</div>
        <div class="d-flex gap-2">

            {{-- Download PDF --}}
            <a href="{{ route('invoice.download', $invoice->id) }}"
                class="w-32-px h-32-px bg-primary-light text-primary-600 rounded-circle d-inline-flex align-items-center justify-content-center"
                title="Download PDF">
                <iconify-icon icon="ic:baseline-download"></iconify-icon>
            </a>

            {{-- Edit --}}
            <a href="{{ route('invoice.edit', $invoice->id) }}"
                class="w-32-px h-32-px bg-success-focus text-success-main rounded-circle d-inline-flex align-items-center justify-content-center"
                title="Edit Invoice">
                <iconify-icon icon="lucide:edit"></iconify-icon>
            </a>

            {{-- Delete --}}
            <form action="{{ route('invoice.destroy', $invoice->id) }}" method="POST" onsubmit="return confirm('Hapus invoice ini?')" style="display: inline;">
                @csrf
                @method('DELETE')
                <button type="submit"
                    class="w-32-px h-32-px bg-danger-focus text-danger-main rounded-circle d-inline-flex align-items-center justify-content-center border-0"
                    title="Hapus Invoice">
                    <iconify-icon icon="mingcute:delete-2-line"></iconify-icon>
                </button>
            </form>

        </div>
    @endslot

    {{-- Pelaksana (hanya tampil di layar, tidak dicetak di PDF) --}}
    <div class="d-flex flex-wrap gap-4 mb-3 small text-muted">
        <div><span class="fw-semibold text-dark">Teknisi:</span> {{ $customer->tukang?->name ?? '-' }}</div>
        <div><span class="fw-semibold text-dark">Kenek:</span> {{ $customer->kenek?->name ?? '-' }}</div>
        @if($customer->install_date)
            <div><span class="fw-semibold text-dark">Tanggal pemasangan:</span> {{ \Carbon\Carbon::parse($customer->install_date)->isoFormat('D MMMM Y') }}</div>
        @endif
    </div>

    @if($invoice->usesDpFlow())
        <div class="d-flex flex-wrap gap-2 mb-3">
            <a href="{{ route('invoice.show', [$invoice->id, 'pratinjau' => 'dp']) }}"
               class="btn btn-sm {{ $previewMode === 'dp' ? 'btn-primary' : 'btn-outline-primary' }}">Invoice Uang Muka</a>
            @if($invoice->isFinalIssued())
                <a href="{{ route('invoice.show', [$invoice->id, 'pratinjau' => 'final']) }}"
                   class="btn btn-sm {{ $previewMode === 'final' ? 'btn-primary' : 'btn-outline-primary' }}">Invoice Utama</a>
            @else
                <span class="btn btn-sm btn-outline-secondary disabled" title="Diterbitkan setelah pekerjaan selesai">Invoice Utama (belum terbit)</span>
            @endif
        </div>
    @endif

    <div class="border rounded-3 overflow-hidden" style="background:#e9edf3;">
        <iframe id="invoicePreview" title="Pratinjau invoice" sandbox="allow-same-origin"
                srcdoc="{{ $previewHtml }}"
                style="display:block;width:100%;height:1100px;border:0;"></iframe>
    </div>
    <script>
        (function () {
            var f = document.getElementById('invoicePreview');
            function fit() {
                try { f.style.height = (f.contentDocument.documentElement.scrollHeight + 4) + 'px'; } catch (e) {}
            }
            f.addEventListener('load', fit);
            window.addEventListener('resize', fit);
        })();
    </script>
</x-ui.card>
@endsection

{{-- Alur Invoice Uang Muka lalu Invoice Utama. Wajib: $invoice, $type (car|building|ppf). Tidak tampil untuk invoice tanpa DP. --}}
@if($invoice->usesDpFlow())
@php
    $downloadRoute = ['car' => 'invoice.download', 'building' => 'invoice.building.download', 'ppf' => 'ppf-invoices.download'][$type];
    $dpPaid        = $invoice->dpPaidAmount();
    $dpDue         = $invoice->dpRemaining();
    $workDone      = $type === 'car' ? $invoice->work_status === 'completed' : true;
    $finalIssued   = $invoice->isFinalIssued();
    $methods       = ['cash' => 'Cash', 'transfer' => 'Transfer', 'debit' => 'Debit', 'credit' => 'Kredit', 'tokopedia' => 'Tokopedia'];
@endphp
<x-ui.card class="mb-3">
    <div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-3">
        <div>
            <div class="fw-semibold"><iconify-icon icon="mdi:cash-fast" class="me-1"></iconify-icon>Alur Uang Muka</div>
            <div class="text-muted small">Uang muka lunas dulu, pengerjaan dimulai, lalu invoice utama diterbitkan setelah pekerjaan selesai.</div>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            <x-ui.badge :variant="$invoice->isDpPaid() ? 'success' : 'warning'">{{ $invoice->isDpPaid() ? 'Uang muka lunas' : 'Menunggu uang muka' }}</x-ui.badge>
            <x-ui.badge :variant="$finalIssued ? 'success' : 'secondary'">{{ $finalIssued ? 'Invoice utama terbit' : 'Invoice utama belum terbit' }}</x-ui.badge>
        </div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-md-3"><div class="text-muted small">Invoice uang muka</div><div class="fw-semibold">{{ $invoice->dp_number }}</div></div>
        <div class="col-md-3"><div class="text-muted small">Uang muka (DP)</div><div class="fw-semibold">Rp{{ number_format($invoice->dpAmount(), 0, ',', '.') }}</div></div>
        <div class="col-md-3"><div class="text-muted small">Sudah dibayar</div><div class="fw-semibold">Rp{{ number_format($dpPaid, 0, ',', '.') }}</div></div>
        <div class="col-md-3"><div class="text-muted small">Sisa uang muka</div><div class="fw-semibold {{ $dpDue > 0 ? 'text-danger' : 'text-success' }}">Rp{{ number_format($dpDue, 0, ',', '.') }}</div></div>
    </div>

    <div class="d-flex flex-wrap gap-2 mb-2">
        <x-ui.button :href="route($downloadRoute, [$invoice->id, 'dokumen' => 'dp'])" target="_blank" variant="outline" size="sm">
            <iconify-icon icon="mdi:file-pdf-box" class="me-1"></iconify-icon>Unduh Invoice Uang Muka
        </x-ui.button>
        @if($finalIssued)
            <x-ui.button :href="route($downloadRoute, $invoice->id)" target="_blank" variant="outline" size="sm">
                <iconify-icon icon="mdi:file-pdf-box" class="me-1"></iconify-icon>Unduh Invoice Utama
            </x-ui.button>
        @endif
    </div>

    @if(!$invoice->isDpPaid())
        <form method="POST" action="{{ route('invoice-dp.pay', [$type, $invoice->id]) }}" class="border rounded-3 p-3 mt-2" style="background:#f0f9ff;border-color:#bae6fd!important;"
              onsubmit="var r={{ $dpDue }},a=parseInt(this.amount.value||r);return confirm('Catat pembayaran uang muka Rp'+a.toLocaleString('id-ID')+'?')">
            @csrf
            <div class="fw-semibold small mb-2" style="color:#0369a1;">Catat Pembayaran Uang Muka</div>
            <div class="row g-2 align-items-end">
                <div class="col-md-4">
                    <label class="form-label small mb-1" for="dp-amount">Jumlah dibayar (Rp)</label>
                    <input type="number" id="dp-amount" name="amount" min="1" max="{{ $dpDue }}" step="1" value="{{ $dpDue }}"
                           class="form-control form-control-sm @error('amount') is-invalid @enderror">
                    @error('amount')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-3">
                    <label class="form-label small mb-1" for="dp-method">Metode</label>
                    <select id="dp-method" name="method" class="form-select form-select-sm">
                        <option value="">Metode bayar...</option>
                        @foreach($methods as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label small mb-1" for="dp-notes">Catatan</label>
                    <input type="text" id="dp-notes" name="notes" maxlength="255" class="form-control form-control-sm" placeholder="Opsional">
                </div>
                <div class="col-md-2">
                    <x-ui.button type="submit" variant="primary" size="sm" class="w-100">Catat</x-ui.button>
                </div>
            </div>
        </form>
    @elseif(!$finalIssued)
        <form method="POST" action="{{ route('invoice-dp.issue-final', [$type, $invoice->id]) }}" class="border rounded-3 p-3 mt-2" style="background:#f0fdf4;border-color:#bbf7d0!important;"
              onsubmit="return confirm('Terbitkan invoice utama? Pastikan pekerjaan sudah selesai.')">
            @csrf
            @error('final')<div class="text-danger small mb-2">{{ $message }}</div>@enderror
            <div class="fw-semibold small mb-1" style="color:#15803d;">Terbitkan Invoice Utama</div>
            <div class="text-muted small mb-2">
                @if($workDone)
                    Pekerjaan selesai. Invoice utama memuat data yang sama dengan invoice uang muka, dengan uang muka sudah diperhitungkan.
                @else
                    Menunggu teknisi menyelesaikan pekerjaan. Invoice utama baru bisa diterbitkan setelah itu.
                @endif
            </div>
            <x-ui.button type="submit" variant="success" size="sm" :disabled="!$workDone">
                <iconify-icon icon="mdi:file-document-check-outline" class="me-1"></iconify-icon>Terbitkan Invoice Utama
            </x-ui.button>
        </form>
    @elseif($type === 'ppf' && $invoice->status !== 'void' && (int) $invoice->remaining_payment > 0)
        <form method="POST" action="{{ route('ppf-invoices.pay', $invoice->id) }}" class="border rounded-3 p-3 mt-2" style="background:#f0f9ff;border-color:#bae6fd!important;">
            @csrf
            <div class="fw-semibold small mb-2" style="color:#0369a1;">Catat Pembayaran Sisa Tagihan (Rp{{ number_format($invoice->remaining_payment, 0, ',', '.') }})</div>
            <div class="row g-2 align-items-end">
                <div class="col-md-4"><input type="number" name="amount" min="1" max="{{ (int) $invoice->remaining_payment }}" value="{{ (int) $invoice->remaining_payment }}" class="form-control form-control-sm @error('amount') is-invalid @enderror" aria-label="Jumlah dibayar">@error('amount')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                <div class="col-md-3"><select name="method" class="form-select form-select-sm" aria-label="Metode"><option value="">Metode bayar...</option>@foreach($methods as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach</select></div>
                <div class="col-md-3"><input type="text" name="notes" maxlength="255" class="form-control form-control-sm" placeholder="Catatan" aria-label="Catatan"></div>
                <div class="col-md-2"><x-ui.button type="submit" variant="primary" size="sm" class="w-100">Catat</x-ui.button></div>
            </div>
        </form>
    @endif

    @include('invoice._payment-history')
</x-ui.card>
@endif

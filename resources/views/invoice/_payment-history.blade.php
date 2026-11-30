@php
    $payments = $invoice->payments()->with('receiver:id,name')->get();
    $methodLabels = ['cash'=>'Cash','transfer'=>'Transfer','credit'=>'Kredit','tokopedia'=>'Tokopedia','debit'=>'Debit'];
@endphp
@if($payments->isNotEmpty())
<div class="mt-3">
    <div class="fw-semibold small mb-2">
        <iconify-icon icon="mdi:history" class="me-1"></iconify-icon>Riwayat Pembayaran
    </div>
    <div class="table-responsive">
        <table class="table table-sm align-middle mb-0">
            <thead>
                <tr class="text-muted small">
                    <th>Tanggal</th><th class="text-end">Jumlah</th><th>Metode</th><th>Diterima oleh</th><th>Catatan</th><th></th>
                </tr>
            </thead>
            <tbody>
                @foreach($payments as $p)
                <tr class="{{ $p->voided_at ? 'text-decoration-line-through text-muted' : '' }}">
                    <td>{{ $p->paid_at?->isoFormat('D MMM Y, HH:mm') }}</td>
                    <td class="text-end">Rp{{ number_format($p->amount, 0, ',', '.') }}</td>
                    <td>{{ $methodLabels[$p->method] ?? '-' }}</td>
                    <td>{{ $p->receiver?->name ?? '-' }}</td>
                    <td>{{ $p->kind === 'dp' ? 'Uang muka (DP)' . ($p->notes ? ' · ' . $p->notes : '') : $p->notes }}</td>
                    <td class="text-end">
                        @if($p->voided_at)
                            <span class="badge bg-secondary">Dibatalkan</span>
                        @elseif(!$invoice->isStep2Done())
                        <form method="POST" action="{{ route('invoice-payments.void', $p->id) }}"
                              onsubmit="return confirm('Batalkan pembayaran Rp{{ number_format($p->amount, 0, ',', '.') }}? Sisa tagihan akan naik lagi.')">
                            @csrf
                            <button type="submit" class="btn btn-link btn-sm text-danger p-0">Batalkan</button>
                        </form>
                        @endif
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
@endif

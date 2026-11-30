@php
    use App\Support\InvoiceDocument as Doc;
    $mode      = $mode ?? 'final';
    $isDp      = $mode === 'dp';
    $status    = Doc::status($invoice);
    $bank      = Doc::bank($branch ?? null);
    $rows      = Doc::payments($invoice);
    $paidSum   = collect($rows)->sum('amount');
    $method    = $invoice->payment_method ?? $invoice->type ?? null;
    $remaining = $status['key'] === 'paid' ? 0 : (int) $invoice->remaining_payment;
    $dpAmount  = $invoice->dpAmount();
    $dpPaid    = $isDp ? $invoice->dpPaidAmount() : 0;
    $dpDue     = $isDp ? $invoice->dpRemaining() : 0;
    // Metode dari pembayaran terakhir yang tercatat; bila belum ada pembayaran, metode yang dipilih di invoice.
    $lastMethod  = collect($rows)->pluck('method')->filter()->last() ?: $method;
    $shownMethod = $lastMethod ? mb_strtoupper(Doc::method($lastMethod)) : null;
@endphp
<table style="margin-top: 14px;">
    <tr>
        <td style="width: 47%; padding-right: 14px;">
            <div class="box">
                <div class="h3">Cara pembayaran</div>
                <div>Transfer rupiah ke {{ $bank['bank'] }}</div>
                <div class="acc">{{ $bank['number'] }}</div>
                <div class="muted">a.n. {{ $bank['name'] }}</div>
                <div class="muted" style="font-size: 9px; margin-top: 4px;">Cantumkan nomor invoice pada berita transfer.</div>
            </div>
            @if($shownMethod)
                <div class="methodbox">
                    <table class="method">
                        <tr><td class="lbl">Metode pembayaran</td><td class="val">{{ $shownMethod }}</td></tr>
                    </table>
                </div>
            @endif
        </td>
        <td>
            <table class="sum">
                <tr><td>Harga</td><td class="r">{{ Doc::idr($invoice->price) }}</td></tr>
                <tr><td>Diskon</td><td class="r">{{ (int) $invoice->discount > 0 ? '- ' : '' }}{{ Doc::idr($invoice->discount) }}</td></tr>
                <tr class="tot"><td>Total pekerjaan</td><td class="r">{{ Doc::idr($invoice->total_price) }}</td></tr>
            </table>
            @if($isDp)
                <table class="sum" style="margin-top: 8px;">
                    <tr><td class="b">Uang muka (DP)</td><td class="r b">{{ Doc::idr($dpAmount) }}</td></tr>
                    @if($dpPaid > 0)<tr class="sub"><td>Sudah dibayar</td><td class="r">{{ Doc::idr($dpPaid) }}</td></tr>@endif
                    <tr class="sub"><td>Sisa pembayaran setelah uang muka</td><td class="r">{{ Doc::idr((int) $invoice->total_price - $dpAmount) }}</td></tr>
                </table>
                <table class="due {{ $dpDue === 0 ? 'paid' : '' }}">
                    <tr><td class="lbl">{{ $dpDue === 0 ? 'Uang muka' : 'Uang muka yang harus dibayar' }}</td><td class="amt">{{ $dpDue === 0 ? 'LUNAS' : Doc::idr($dpDue) }}</td></tr>
                </table>
            @else
                @if(count($rows))
                    <div class="h3" style="margin-top: 10px;">Pembayaran diterima</div>
                    <table class="sum">
                        @foreach($rows as $r)
                            <tr class="sub">
                                <td>{{ Doc::date($r['date'], 'j M') }} · {{ $r['label'] }}@if($r['method']) ({{ Doc::method($r['method']) }})@endif</td>
                                <td class="r">{{ Doc::idr($r['amount']) }}</td>
                            </tr>
                        @endforeach
                        <tr><td class="b">Total dibayar</td><td class="r b">{{ Doc::idr($paidSum) }}</td></tr>
                    </table>
                @endif
                <table class="due {{ $status['key'] === 'paid' ? 'paid' : '' }}">
                    <tr><td class="lbl">{{ $status['key'] === 'paid' ? 'Status' : 'Sisa tagihan' }}</td><td class="amt">{{ $status['key'] === 'paid' ? 'LUNAS' : Doc::idr($remaining) }}</td></tr>
                </table>
            @endif
        </td>
    </tr>
</table>

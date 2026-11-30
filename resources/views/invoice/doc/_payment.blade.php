@php
    use App\Support\InvoiceDocument as Doc;
    $status   = Doc::status($invoice);
    $bank     = Doc::bank($branch ?? null);
    $rows     = Doc::payments($invoice);
    $paidSum  = collect($rows)->sum('amount');
    $method   = $invoice->payment_method ?? $invoice->type ?? null;
    $remaining = $status['key'] === 'paid' ? 0 : (int) $invoice->remaining_payment;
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
            @if($method)
                <div class="muted" style="margin-top: 8px;">Metode pembayaran terakhir: <span class="b" style="color:#14171f;">{{ Doc::method($method) }}</span></div>
            @endif
        </td>
        <td>
            <table class="sum">
                <tr><td>Harga</td><td class="r">{{ Doc::idr($invoice->price) }}</td></tr>
                <tr><td>Diskon</td><td class="r">- {{ Doc::idr($invoice->discount) }}</td></tr>
                <tr class="tot"><td>Total tagihan</td><td class="r">{{ Doc::idr($invoice->total_price) }}</td></tr>
            </table>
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
        </td>
    </tr>
</table>

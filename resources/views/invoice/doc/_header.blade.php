@php
    use App\Support\InvoiceDocument as Doc;
    $mode   = $mode ?? 'final';
    $isDp   = $mode === 'dp';
    $status = $isDp ? Doc::dpStatus($invoice) : Doc::status($invoice);
    $number = $isDp ? $invoice->dp_number : $invoice->invoice_number;
@endphp
<table>
    <tr>
        <td style="width: 58%;">
            <img class="logo" src="{{ Doc::logoPath($web ?? false) }}" alt="ACEGARD">
            <div class="muted" style="margin-top: 6px; font-size: 9.5px; max-width: 260px;">{{ Doc::address($branch ?? null) }}</div>
        </td>
        <td class="r">
            <div class="ttl" style="{{ $isDp ? 'font-size: 16px;' : '' }}">{{ $isDp ? 'INVOICE UANG MUKA' : ($title ?? 'INVOICE') }}</div>
            <div class="b" style="font-size: 12px;">{{ $number }}</div>
            <div class="muted">Tanggal {{ Doc::date($invoice->invoice_date) }}</div>
            @if(!$isDp && $invoice->usesDpFlow())<div class="muted">Mengacu pada invoice uang muka {{ $invoice->dp_number }}</div>@endif
            @if(!empty($cardNumber))<div class="muted">No. kartu garansi {{ $cardNumber }}</div>@endif
            <div class="stamp {{ $status['key'] }}">{{ $status['label'] }}</div>
        </td>
    </tr>
</table>
<div class="hdline"></div>

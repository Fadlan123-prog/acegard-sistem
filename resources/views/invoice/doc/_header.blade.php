@php
    use App\Support\InvoiceDocument as Doc;
    $status = Doc::status($invoice);
@endphp
<table>
    <tr>
        <td style="width: 58%;">
            <img class="logo" src="{{ Doc::logoPath() }}" alt="ACEGARD">
            <div class="muted" style="margin-top: 6px; font-size: 9.5px; max-width: 260px;">{{ Doc::address($branch ?? null) }}</div>
        </td>
        <td class="r">
            <div class="ttl">{{ $title ?? 'INVOICE' }}</div>
            <div class="b" style="font-size: 12px;">{{ $invoice->invoice_number }}</div>
            <div class="muted">Tanggal {{ Doc::date($invoice->invoice_date) }}</div>
            @if(!empty($cardNumber))<div class="muted">No. kartu garansi {{ $cardNumber }}</div>@endif
            <div class="stamp {{ $status['key'] }}">{{ $status['label'] }}</div>
        </td>
    </tr>
</table>

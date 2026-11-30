<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>{{ $invoice->invoice_number }}</title>
    @include('invoice.doc._styles')
</head>
<body class="{{ ($web ?? false) ? 'web' : '' }}">
@php
    use App\Support\InvoiceDocument as Doc;
    $totalMeters = $customer->products->sum('meters');
@endphp
@include('invoice.doc._header', ['cardNumber' => $customer->card_number])

<table style="margin-top: 16px;">
    <tr>
        <td style="width: 50%; padding-right: 8px;">
            <div class="box"><div class="h3">Ditagihkan kepada</div>
                <table class="kv">
                    <tr><td>Nama</td><td>{{ $customer->name }}</td></tr>
                    <tr><td>Telepon</td><td>{{ $customer->phone_number ?: '-' }}</td></tr>
                    <tr><td>Email</td><td>{{ $customer->email ?: '-' }}</td></tr>
                    <tr><td>Alamat</td><td>{{ $customer->address ?: '-' }}</td></tr>
                </table>
            </div>
        </td>
        <td style="width: 50%; padding-left: 8px;">
            <div class="box"><div class="h3">Lokasi pekerjaan</div>
                <table class="kv">
                    <tr><td>Kota</td><td>{{ $customer->city ?: '-' }}</td></tr>
                    <tr><td>Alamat</td><td>{{ $customer->address ?: '-' }}</td></tr>
                    <tr><td>Aplikator</td><td>{{ $customer->applicator ?: '-' }}</td></tr>
                    <tr><td>Garansi</td><td>{{ $customer->warantee_start ? Doc::date($customer->warantee_start, 'd/m/Y') . ' s/d ' . Doc::date($customer->warantee_end, 'd/m/Y') : '-' }}</td></tr>
                </table>
            </div>
        </td>
    </tr>
</table>

<div class="h3" style="margin-top: 16px;">Rincian pekerjaan</div>
<table class="items">
    <thead><tr><th>Area / kategori</th><th>Produk</th><th>Kegelapan</th><th class="r">Meter</th></tr></thead>
    <tbody>
        @forelse($customer->products as $item)
            <tr>
                <td>{{ $item->category->name ?? '-' }}</td>
                <td>{{ $item->product->name ?? '-' }}</td>
                <td>{{ $item->product->description ?? '-' }}</td>
                <td class="r">{{ rtrim(rtrim(number_format((float) $item->meters, 2, ',', '.'), '0'), ',') }} m</td>
            </tr>
        @empty
            <tr><td colspan="4" class="muted">Belum ada produk terdaftar.</td></tr>
        @endforelse
        @if($customer->products->count() > 1)
            <tr><td colspan="3" class="b">Total</td><td class="r b">{{ rtrim(rtrim(number_format((float) $totalMeters, 2, ',', '.'), '0'), ',') }} m</td></tr>
        @endif
    </tbody>
</table>

@include('invoice.doc._payment')
@include('invoice.doc._close')
@include('invoice.doc._terms', ['type' => 'building', 'cardNumber' => $customer->card_number])
</body>
</html>

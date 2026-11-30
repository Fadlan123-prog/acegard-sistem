<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>{{ $invoice->invoice_number }}</title>
    @include('invoice.doc._styles')
</head>
<body class="{{ ($web ?? false) ? 'web' : '' }}">
@php use App\Support\InvoiceDocument as Doc; @endphp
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
            <div class="box"><div class="h3">Kendaraan</div>
                <table class="kv">
                    <tr><td>Merek</td><td>{{ $customer->vehicle_brand ?: '-' }}</td></tr>
                    <tr><td>Model</td><td>{{ $customer->vehicle_model ?: '-' }}</td></tr>
                    <tr><td>Plat nomor</td><td>{{ $customer->plat_number ?: '-' }}</td></tr>
                    <tr><td>Tahun</td><td>{{ $customer->vehicle_year ?: '-' }}</td></tr>
                </table>
            </div>
        </td>
    </tr>
</table>

<div class="h3" style="margin-top: 16px;">Rincian pekerjaan</div>
<table class="items">
    <thead><tr><th>Bagian</th><th>Produk</th><th>Kegelapan</th><th class="r">Garansi</th></tr></thead>
    <tbody>
        @forelse($customer->customerProducts as $item)
            <tr>
                <td>{{ $item->part->name ?? '-' }}</td>
                <td>{{ $item->categoryProduct->name ?? '-' }} · {{ $item->product->name ?? '-' }}</td>
                <td>{{ $item->product->description ?? '-' }}</td>
                <td class="r">{{ $item->categoryProduct?->duration ? $item->categoryProduct->duration . ' tahun' : '-' }}</td>
            </tr>
        @empty
            <tr><td colspan="4" class="muted">Belum ada produk terdaftar.</td></tr>
        @endforelse
    </tbody>
</table>

@include('invoice.doc._payment')
@include('invoice.doc._close')
@include('invoice.doc._terms', ['type' => 'car', 'cardNumber' => $customer->card_number])
</body>
</html>

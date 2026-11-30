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

    $customer = $invoice->customer;
    $ins      = $invoice->installation;
    $branch   = $invoice->branch;
    $product  = $ins->ppfProduct ?? null;
    $techNames = $ins && method_exists($ins, 'technicians') ? ($ins->technicians ?? collect())->pluck('name')->implode(', ') : '';
    $isWarrantyActive = $ins
        && ($ins->warranty_status ?? 'active') === 'active'
        && ! empty($ins->warranty_end)
        && $ins->warranty_end >= now()->toDateString();
@endphp
@include('invoice.doc._header', ['cardNumber' => $customer->card_number ?? null, 'title' => 'INVOICE PPF'])

<table style="margin-top: 16px;">
    <tr>
        <td style="width: 50%; padding-right: 8px;">
            <div class="box"><div class="h3">Ditagihkan kepada</div>
                <table class="kv">
                    <tr><td>Nama</td><td>{{ $customer->name ?? '-' }}</td></tr>
                    <tr><td>Telepon</td><td>{{ $customer->phone ?: '-' }}</td></tr>
                    <tr><td>Email</td><td>{{ $customer->email ?: '-' }}</td></tr>
                    <tr><td>Alamat</td><td>{{ collect([$customer->address ?? null, $customer->city ?? null])->filter()->implode(', ') ?: '-' }}</td></tr>
                </table>
            </div>
        </td>
        <td style="width: 50%; padding-left: 8px;">
            <div class="box"><div class="h3">Kendaraan</div>
                <table class="kv">
                    <tr><td>Merek</td><td>{{ $customer->vehicle_brand ?: '-' }}</td></tr>
                    <tr><td>Model</td><td>{{ $customer->vehicle_model ?: '-' }}</td></tr>
                    <tr><td>Plat nomor</td><td>{{ $customer->vehicle_plate ?: '-' }}</td></tr>
                    <tr><td>Tahun / warna</td><td>{{ $customer->vehicle_year ?: '-' }} / {{ $customer->vehicle_color ?: '-' }}</td></tr>
                </table>
            </div>
        </td>
    </tr>
</table>

<div class="h3" style="margin-top: 16px;">Rincian pekerjaan</div>
<table class="items">
    <thead><tr><th>Produk PPF</th><th>Tipe pemasangan</th><th>Tanggal pasang</th><th class="r">Garansi</th></tr></thead>
    <tbody>
        <tr>
            <td>{{ $product->name ?? '-' }}@if(! empty($product->brand)) · {{ $product->brand }}@endif</td>
            <td>{{ strtoupper($ins->install_type ?? '-') }}</td>
            <td>{{ Doc::date($ins->install_date ?? null, 'd/m/Y') }}</td>
            <td class="r">{{ $ins->warranty_years ?? null ? $ins->warranty_years . ' tahun' : '-' }}</td>
        </tr>
    </tbody>
</table>
<table class="kv" style="margin-top: 8px;">
    @if($techNames)<tr><td style="width: 90px;">Teknisi</td><td>{{ $techNames }}</td></tr>@endif
    <tr>
        <td style="width: 90px;">Masa garansi</td>
        <td>{{ ! empty($ins->warranty_start) ? Doc::date($ins->warranty_start, 'd/m/Y') : '-' }} s/d {{ ! empty($ins->warranty_end) ? Doc::date($ins->warranty_end, 'd/m/Y') : '-' }}
            ({{ $isWarrantyActive ? 'aktif' : 'tidak aktif atau berakhir' }})</td>
    </tr>
</table>

@include('invoice.doc._payment')
@include('invoice.doc._close')
@include('invoice.doc._terms', ['type' => 'ppf', 'cardNumber' => $customer->card_number ?? null, 'title' => 'INVOICE PPF'])
</body>
</html>

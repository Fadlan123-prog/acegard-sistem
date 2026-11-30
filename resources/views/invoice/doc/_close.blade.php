@php use App\Support\InvoiceDocument as Doc; $sig = Doc::signaturePath(); @endphp
<table class="close">
    <tr>
        <td style="width: 55%; padding-right: 20px;" class="note">
            Invoice ini diterbitkan secara elektronik dan sah tanpa tanda tangan basah. Dengan melakukan pembayaran, pelanggan menyetujui syarat dan ketentuan di halaman berikutnya.
            @if(($mode ?? 'final') === 'dp')
                <br><br><b>Pengerjaan dimulai setelah uang muka lunas.</b> Invoice utama diterbitkan setelah pekerjaan selesai, memuat data yang sama dan memperhitungkan uang muka yang sudah dibayar.
            @endif
        </td>
        <td class="seal">
            <div class="muted">Hormat kami</div>
            <img class="cap" src="{{ Doc::logoPath() }}" alt="Cap ACEGARD">
            @if($sig)<br><img class="sig" src="{{ $sig }}" alt="Tanda tangan">@else<div class="blank"></div>@endif
            <div class="name">ACEGARD INDONESIA</div>
            <div class="muted">Ditandatangani oleh Owner</div>
            <div class="dig">Ditandatangani dan dicap secara digital</div>
        </td>
    </tr>
</table>

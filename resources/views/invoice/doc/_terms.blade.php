@php
    use App\Support\InvoiceDocument as Doc;
    $isPpf = $type === 'ppf';
    $isBuilding = $type === 'building';
    $product = $isPpf ? 'ACEGARD PPF' : 'ACEGARD Nano Ceramic Film';
@endphp
<div class="pgbreak"></div>
<table>
    <tr>
        <td><img src="{{ Doc::logoPath() }}" alt="ACEGARD" style="width: 90px;"></td>
        <td class="r"><div class="b" style="font-size: 14px; letter-spacing: 1px;">SYARAT &amp; KETENTUAN</div><div class="muted">{{ $invoice->invoice_number }}</div></td>
    </tr>
</table>
<div class="hdline"></div>

<div class="tc">
    <p style="margin-top: 12px;">Dengan melakukan pembayaran atas invoice ini, pelanggan menyatakan telah membaca dan menyetujui syarat dan ketentuan berikut.</p>

    <h4>1. Pembayaran</h4>
    <ol>
        <li>Harga dan diskon pada invoice ini telah disepakati di awal dan tidak berubah setelah pesanan disetujui.</li>
        @if($invoice->usesDpFlow())
            <li>Uang muka (DP) dibayar lebih dulu dan harus lunas sebelum pengerjaan dimulai. Invoice utama diterbitkan setelah pekerjaan selesai, memuat data yang sama dan memperhitungkan uang muka yang sudah dibayar.</li>
            <li>Sisa tagihan dilunasi setelah pekerjaan selesai{{ $isBuilding ? ' dan diperiksa bersama' : ' dan sebelum serah terima' }}.</li>
        @else
            <li>Tagihan dilunasi setelah pekerjaan selesai{{ $isBuilding ? ' dan diperiksa bersama' : ' dan sebelum serah terima' }}.</li>
        @endif
        <li>Pembayaran boleh dicicil. Setiap pembayaran yang masuk dicatat pada bagian Pembayaran diterima, dan sisa tagihan ikut diperbarui.</li>
        <li>Transfer hanya ke rekening yang tertera di invoice ini. Simpan bukti transfer Anda.</li>
        @if($invoice->usesDpFlow())<li>Pembatalan setelah bahan disiapkan: DP tidak dikembalikan.</li>@endif
        <li>Seluruh transaksi tidak dapat dikembalikan (refund).</li>
    </ol>

    <h4>2. Pengerjaan dan serah terima</h4>
    <ol>
        @if($isBuilding)
            <li>Pelanggan menyediakan akses lokasi, area kerja, dan listrik sesuai kesepakatan. Perubahan jadwal diberitahukan paling lambat 1 hari kerja sebelumnya.</li>
            <li>Harga mengikuti kesepakatan di awal. Bila ukuran sebenarnya berbeda dari yang disepakati, selisihnya dibicarakan sebelum pelunasan.</li>
            <li>Periksa hasil pemasangan bersama perwakilan Acegard saat pekerjaan selesai. Keberatan atas hasil pekerjaan disampaikan paling lambat 3 hari setelah itu.</li>
        @else
            <li>Pengerjaan mengikuti jadwal yang disepakati. Perubahan jadwal oleh pelanggan diberitahukan paling lambat 1 hari kerja sebelumnya.</li>
            <li>Keluarkan barang pribadi dari kendaraan sebelum pengerjaan. Barang yang tertinggal bukan tanggung jawab kami.</li>
            <li>Periksa hasil pemasangan saat kendaraan diserahkan. Keberatan atas hasil pekerjaan disampaikan paling lambat 3 hari setelah serah terima.</li>
        @endif
    </ol>

    <h4>3. Garansi {{ $product }}</h4>
    <p class="sub">Garansi dapat diklaim jika:</p>
    <ol>
        @if($isPpf)
            <li>Tepi terangkat atau menggelembung akibat mutu pemasangan.</li>
            <li>Perekat gagal atau lapisan terlepas pada pemakaian normal (sesuai cakupan produk).</li>
            <li>Menguning atau retak dalam masa garansi (bila termasuk cakupan).</li>
            <li>Kode garansi valid dan masih dalam masa garansi.</li>
        @elseif($isBuilding)
            <li>Film menggelembung.</li>
            <li>Film terkelupas atau tidak menempel pada kaca.</li>
            <li>Film berubah warna.</li>
        @else
            <li>Film mengganggu sinyal di dalam kabin mobil.</li>
            <li>Film menggelembung.</li>
            <li>Film terkelupas atau tidak menempel pada kaca.</li>
            <li>Film berubah warna.</li>
        @endif
    </ol>
    <p class="sub">Garansi tidak dapat diklaim jika:</p>
    <ol>
        @if($isPpf)
            <li>Kecelakaan, benturan, atau goresan akibat pemakaian (penggantian berbayar per panel).</li>
            <li>Kerusakan akibat cat ulang atau perbaikan bodi, pengamplasan, dan poles agresif.</li>
            <li>Pemakaian bahan kimia keras atau perawatan yang keliru.</li>
            <li>Masa garansi habis atau status garansi tidak berlaku.</li>
        @else
            <li>Dipindahtangankan dari pembeli pertama.</li>
            <li>Kerusakan akibat kesalahan atau kelalaian pengguna, disengaja maupun tidak, atau akibat bencana alam.</li>
            <li>Dipasang berlapis dengan merek lain. Bila pemasangan berlapis dengan produk Acegard atas permintaan pelanggan, garansi hanya berlaku untuk lapisan pertama.</li>
            <li>Pemasangan tidak dilakukan oleh dealer resmi ACEGARD NANO CERAMIC.</li>
            <li>Pendaftaran tidak sesuai dengan data pelanggan.</li>
        @endif
    </ol>
    <p style="margin-top: 5px;">Cara klaim: {{ $isBuilding ? 'siapkan nomor invoice ini, lalu hubungi cabang tempat Anda memasang.' : 'siapkan nomor kartu garansi di invoice ini, lalu ajukan lewat halaman Garansi di acegard.id atau hubungi cabang tempat Anda memasang.' }}</p>

    <h4>4. Perawatan</h4>
    @if($isPpf)
        <p>Hindari pembersih dan sikat abrasif. Gunakan kain microfiber dan sampo pH netral. Hindari cuci bertekanan tinggi langsung ke tepi film pada beberapa hari pertama setelah pemasangan.</p>
        <p style="margin-top: 4px;">Kebijakan: bila masalah terbukti akibat pemasangan, perbaikan atau penggantian gratis dan mengikuti sisa masa garansi. Bila akibat pengguna atau kecelakaan, penggantian dikenai biaya per panel.</p>
    @else
        <p>Setelah pemasangan, tampilan berkabut dapat muncul. Ini sementara dan berasal dari kelembapan air saat pemasangan. Film dapat dibersihkan dengan cairan non-asam dan kain microfiber setelah 4 minggu.{{ $isBuilding ? '' : ' Jangan menurunkan kaca sebelum film benar-benar kering.' }} Hindari pembersih abrasif dan sikat berbulu kasar yang dapat menggores film.</p>
    @endif

    <h4>5. Ketentuan hukum</h4>
    <p class="small">Seluruh pengguna {{ $product }} wajib mematuhi hukum dan peraturan yang berlaku di Indonesia.@if(! $isBuilding && ! $isPpf) Dealer resmi ACEGARD tidak bertanggung jawab atas pelanggaran peraturan lalu lintas oleh pengguna.@endif</p>
</div>

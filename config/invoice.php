<?php

return [
    // Dipakai bila cabang belum mengisi rekening/alamat. Isi nilai cabang di menu Cabang.
    'default_bank' => [
        'bank'    => 'Bank Central Asia (BCA)',
        'name'    => 'Hendy Tanpratama',
        'number'  => '8900140747',
    ],
    'default_address' => 'Jl. KH. Hasyim Ashari, RT.007/RW.002, Nerogtog, Kec. Cipondoh, Kota Tangerang, Banten 15146',

    // Cap memakai logo. Tanda tangan digital Owner: taruh berkas PNG latar transparan di path ini (relatif ke public/).
    'logo_path'      => 'assets/frontend/images/new-acegard-logo.webp',
    'signature_path' => 'assets/invoice/signature-owner.png',
];

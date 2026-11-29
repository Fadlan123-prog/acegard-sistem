<?php

return [
    // Masa berlaku link verifikasi SPK publik (hari sejak SPK diterbitkan). 0 = tanpa batas.
    'public_ttl_days' => (int) env('SPK_PUBLIC_TTL_DAYS', 90),
];

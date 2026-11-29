<?php

namespace App\Http\Controllers;

use App\Models\SalesOrder;

class SpkPublicController extends Controller
{
    public function show(string $token)
    {
        $salesOrder = SalesOrder::with(['branch', 'items', 'tukang', 'kenek', 'marketing', 'technicians'])
            ->where('spk_token', $token)
            ->firstOrFail();

        // Link publik berisi data pelanggan dan harga, jadi dibatasi masa berlakunya.
        $ttlDays = (int) config('spk.public_ttl_days', 90);
        if ($ttlDays > 0 && $salesOrder->spk_issued_at && $salesOrder->spk_issued_at->lt(now()->subDays($ttlDays))) {
            abort(410, 'Link verifikasi SPK ini sudah kedaluwarsa. Hubungi cabang untuk SPK terbaru.');
        }

        return response()
            ->view('spk.public', compact('salesOrder'))
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }
}

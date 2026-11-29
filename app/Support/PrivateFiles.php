<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Penyimpanan file sensitif (dokumen ekspor/impor, bukti klaim, dokumen PPF,
 * foto kerja). File baru disimpan di disk privat dan hanya bisa dibuka lewat
 * route `private-file` yang mewajibkan login. File lama yang masih di disk
 * publik tetap terbaca lewat route yang sama sampai dipindah dengan
 * `php artisan files:privatize`.
 */
class PrivateFiles
{
    public const DISK = 'local';
    public const LEGACY_DISK = 'public';

    /** Folder yang boleh dilayani oleh route private-file. */
    public const FOLDERS = [
        'export-order-documents',
        'import-order-documents',
        'employee-claims',
        'ppf/docs',
        'job-photos',
    ];

    public static function store(UploadedFile $file, string $folder): string
    {
        return $file->store($folder, self::DISK);
    }

    public static function delete(?string $path): void
    {
        if (!$path) {
            return;
        }
        Storage::disk(self::DISK)->delete($path);
        Storage::disk(self::LEGACY_DISK)->delete($path);
    }

    public static function url(?string $path): ?string
    {
        return $path ? route('private-file', ['path' => $path]) : null;
    }

    public static function isAllowedPath(string $path): bool
    {
        if ($path === '' || str_contains($path, '..') || str_contains($path, "\0") || str_starts_with($path, '/')) {
            return false;
        }
        foreach (self::FOLDERS as $folder) {
            if (str_starts_with($path, $folder . '/')) {
                return true;
            }
        }
        return false;
    }

    /** Disk tempat file berada, atau null bila tidak ditemukan. */
    public static function diskFor(string $path): ?string
    {
        foreach ([self::DISK, self::LEGACY_DISK] as $disk) {
            if (Storage::disk($disk)->exists($path)) {
                return $disk;
            }
        }
        return null;
    }

    /** Apakah $user boleh membuka file ini (peran untuk dokumen ekspor/impor, cabang untuk sisanya). */
    public static function canAccess(User $user, string $path): bool
    {
        if ($user->hasAnyRole(['superadmin', 'owner'])) {
            return true;
        }

        if (str_starts_with($path, 'export-order-documents/') || str_starts_with($path, 'import-order-documents/')) {
            return $user->hasRole('export_import');
        }

        $fileBranch = self::branchIdOf($path);
        if ($fileBranch === null) {
            return false; // file yatim atau tanpa pemilik: hanya superadmin/owner
        }

        $mine = $user->branches()->pluck('branches.id')->map(fn ($id) => (int) $id)->all();
        if ($user->employee?->branch_id) {
            $mine[] = (int) $user->employee->branch_id;
        }

        return in_array($fileBranch, $mine, true);
    }

    /** Cabang pemilik file, atau null bila tidak ada record yang memakainya. */
    public static function branchIdOf(string $path): ?int
    {
        $id = DB::table('customer_ppf_installations')
            ->where(fn ($q) => $q->where('checklist_image', $path)->orWhere('job_order_image', $path))
            ->value('branch_id');

        $id ??= DB::table('invoices')
            ->join('customers', 'customers.id', '=', 'invoices.customer_id')
            ->where(fn ($q) => $q->where('invoices.job_photo', $path)->orWhere('invoices.checklist_photo', $path))
            ->value('customers.branch_id');

        $id ??= DB::table('employee_claims')->where('proof_path', $path)->value('branch_id');

        return $id === null ? null : (int) $id;
    }
}

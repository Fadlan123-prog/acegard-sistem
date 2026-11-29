<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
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
}

<?php

namespace App\Http\Controllers;

use App\Support\PrivateFiles;
use Illuminate\Support\Facades\Storage;

class PrivateFileController extends Controller
{
    public function show(string $path)
    {
        abort_unless(PrivateFiles::isAllowedPath($path), 404);

        $disk = PrivateFiles::diskFor($path);
        abort_if($disk === null, 404);

        return Storage::disk($disk)->response($path, null, [
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control'          => 'private, max-age=300',
        ]);
    }
}

<?php

namespace App\Http\Controllers;

use App\Support\PrivateFiles;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class PrivateFileController extends Controller
{
    public function show(Request $request, string $path)
    {
        abort_unless(PrivateFiles::isAllowedPath($path), 404);

        abort_unless(PrivateFiles::canAccess($request->user(), $path), 403);

        $disk = PrivateFiles::diskFor($path);
        abort_if($disk === null, 404);

        return Storage::disk($disk)->response($path, null, [
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control'          => 'private, max-age=300',
        ]);
    }
}

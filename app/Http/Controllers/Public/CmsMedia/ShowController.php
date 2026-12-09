<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public\CmsMedia;

use App\Cms\Contracts\PublicMediaQueryContract;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;

final class ShowController
{
    public function __invoke(string $id, PublicMediaQueryContract $media): Response
    {
        $projection = $media->find($id);
        abort_if($projection === null || ! $projection->isDisplayable(), 404);

        $disk = Storage::disk($projection->storageDisk);
        abort_unless($disk->exists($projection->storagePath), 404);

        // Byte-streamed, never response()->file($disk->path(...)): path()
        // exists only on the local driver, so file() would break the moment
        // a row points at object storage. Streaming works on every driver.
        $contents = $disk->get($projection->storagePath);
        abort_unless(is_string($contents), 404);

        return response($contents, 200, [
            'Content-Type' => $projection->mimeType,
            'Content-Length' => (string) strlen($contents),
            'Cache-Control' => 'public, max-age=86400',
            'ETag' => '"'.$projection->contentHash.'"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
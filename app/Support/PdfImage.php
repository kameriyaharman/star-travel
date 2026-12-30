<?php

namespace App\Support;

use Illuminate\Support\Facades\Storage;

/** dompdf reads images from disk, so map a site path to a data URI. Remote images are never fetched. */
class PdfImage
{
    public static function src(?string $path): ?string
    {
        if (! $path || str_contains($path, '..')) {
            return null;
        }
        $file = match (true) {
            str_starts_with($path, '/media/photos/') => Storage::path(substr($path, 7)),
            str_starts_with($path, '/img/') => public_path(substr($path, 1)),
            default => null,
        };

        return $file && is_file($file) && ($mime = mime_content_type($file)) && str_starts_with($mime, 'image/')
            ? "data:$mime;base64,".base64_encode(file_get_contents($file)) : null;
    }
}

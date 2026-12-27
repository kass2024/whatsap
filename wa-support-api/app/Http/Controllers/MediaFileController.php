<?php

namespace App\Http\Controllers;

use App\Models\Message;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class MediaFileController extends Controller
{
    /**
     * Serve chat media from the public disk at the same /storage/wa-media/... URLs
     * used by the web inbox and the Android app.
     *
     * public/storage is a symlink that Git does not track, so it can be missing.
     * When it is missing, Apache sends these requests to Laravel, which previously
     * answered 404 even though the file was stored on disk.
     */
    public function show(Request $request, string $path): BinaryFileResponse
    {
        $path = str_replace('\\', '/', $path);
        $path = ltrim($path, '/');

        if ($path === '' || str_contains($path, '..') || str_contains($path, "\0")) {
            abort(404);
        }

        $relative = 'wa-media/'.$path;
        $disk = Storage::disk('public');

        if (! $disk->exists($relative) || ! is_file($disk->path($relative))) {
            abort(404);
        }

        $message = Message::query()
            ->where('media_path', $relative)
            ->orderByDesc('id')
            ->first(['mime_type', 'file_name', 'message_type']);

        $mime = $this->contentType($disk->path($relative), $message?->mime_type);
        $downloadName = $this->downloadName($relative, $message?->file_name, $mime);

        $response = response()->file($disk->path($relative), [
            'Content-Type' => $mime,
            'X-Content-Type-Options' => 'nosniff',
        ]);

        $response->setContentDisposition('inline', $downloadName);

        return $response;
    }

    private function contentType(string $absolutePath, ?string $storedMime): string
    {
        $storedMime = is_string($storedMime) ? trim($storedMime) : '';
        if ($storedMime !== '' && $storedMime !== 'application/octet-stream') {
            return $storedMime;
        }

        $detected = mime_content_type($absolutePath);

        return is_string($detected) && $detected !== '' ? $detected : 'application/octet-stream';
    }

    private function downloadName(string $relative, ?string $originalName, string $mime): string
    {
        $originalName = is_string($originalName) ? trim(basename(str_replace('\\', '/', $originalName))) : '';
        if ($originalName !== '' && $originalName !== '.' && $originalName !== '..') {
            return $originalName;
        }

        $name = basename($relative);
        if (str_ends_with(strtolower($name), '.bin')) {
            $extension = match (true) {
                str_starts_with($mime, 'audio/ogg') => 'ogg',
                str_starts_with($mime, 'audio/') => 'audio',
                str_starts_with($mime, 'image/jpeg') => 'jpg',
                str_starts_with($mime, 'image/png') => 'png',
                $mime === 'application/pdf' => 'pdf',
                default => 'bin',
            };
            $name = substr($name, 0, -4).'.'.$extension;
        }

        return $name;
    }
}

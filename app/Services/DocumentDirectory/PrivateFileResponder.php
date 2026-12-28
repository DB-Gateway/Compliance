<?php

namespace App\Services\DocumentDirectory;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class PrivateFileResponder
{
    /** @var list<string> */
    public const INLINE_MIMES = [
        'application/pdf',
        'image/jpeg',
        'image/png',
    ];

    public static function isConfinedPath(?string $path, string $allowedPrefix): bool
    {
        if (! is_string($path) || $path === '') {
            return false;
        }

        if (str_contains($path, '\\') || str_contains($path, "\0")) {
            return false;
        }

        $segments = explode('/', $path);
        if (array_intersect(['', '.', '..'], $segments) !== []) {
            return false;
        }

        $prefix = rtrim(str_replace('\\', '/', $allowedPrefix), '/').'/';

        return Str::startsWith($path, $prefix);
    }

    public static function sanitizeFilename(string $filename, string $fallback = 'document', int $maxLength = 200): string
    {
        $clean = preg_replace('/[\x00-\x1f\x7f]+/u', '', $filename) ?? '';
        $clean = basename(str_replace('\\', '/', $clean));
        $clean = preg_replace('/["\\\\\/;]+/u', '_', $clean) ?? '';
        $clean = trim($clean, " \t\n\r\0\x0B.");

        if ($clean === '' || in_array($clean, ['.', '..'], true)) {
            return $fallback;
        }

        return Str::limit($clean, $maxLength, '');
    }

    public static function sanitizeTitle(string $filename, string $fallback = 'Untitled', int $maxLength = 120): string
    {
        return self::sanitizeFilename($filename, $fallback, $maxLength);
    }

    public static function safeExtension(UploadedFile $upload, string $fallback = 'bin'): string
    {
        $raw = strtolower((string) ($upload->extension() ?: $upload->getClientOriginalExtension() ?: $fallback));
        $clean = preg_replace('/[^a-z0-9]/', '', $raw) ?: $fallback;

        return $clean;
    }

    public static function deleteConfined(Filesystem $disk, ?string $path, string $allowedPrefix): void
    {
        if (! self::isConfinedPath($path, $allowedPrefix)) {
            return;
        }

        $disk->delete($path);
    }

    public static function stream(
        ?string $path,
        string $filename,
        string $allowedPrefix,
        bool $inline,
        string $diskName = 'local',
        ?string $fallbackDownloadMime = null,
    ): StreamedResponse {
        abort_unless(self::isConfinedPath($path, $allowedPrefix), 404);

        $disk = Storage::disk($diskName);
        abort_unless($disk->fileExists((string) $path), 404);

        $safeName = self::sanitizeFilename($filename);
        $detectedMime = $disk->mimeType((string) $path) ?: null;

        $headers = [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ];

        if ($inline) {
            abort_unless(in_array($detectedMime, self::INLINE_MIMES, true), 415);

            $headers['Content-Type'] = $detectedMime;
            $headers['Content-Security-Policy'] = 'sandbox';

            return $disk->response((string) $path, $safeName, $headers, 'inline');
        }

        $headers['Content-Type'] = $detectedMime ?: ($fallbackDownloadMime ?: 'application/octet-stream');

        return $disk->download((string) $path, $safeName, $headers);
    }
}

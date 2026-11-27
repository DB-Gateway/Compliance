<?php

namespace App\Services\PermitsLicenses;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Private compliance file storage under storage/app/private/compliance-evidence/
 * (local disk, compatible with DatabaseResetService cleanup).
 */
class PermitComplianceStorage
{
    public const ROOT_DIRECTORY = 'compliance-evidence';

    /**
     * @return array{
     *     file_path: string,
     *     original_file_name: string,
     *     mime_type: string,
     *     file_size: int,
     *     file_sha256: string
     * }
     */
    public function store(UploadedFile $file, string $subdirectory): array
    {
        $safeSubdir = trim(str_replace('\\', '/', $subdirectory), '/');
        $extension = strtolower($file->getClientOriginalExtension() ?: $file->extension() ?: 'bin');
        $storedName = Str::uuid().'.'.preg_replace('/[^a-z0-9]/', '', $extension);
        $directory = self::ROOT_DIRECTORY.'/'.$safeSubdir;

        $path = $file->storeAs($directory, $storedName, 'local');
        $realPath = $file->getRealPath();
        $sha256 = is_string($realPath) && is_file($realPath)
            ? (string) hash_file('sha256', $realPath)
            : hash('sha256', (string) Storage::disk('local')->get($path));

        $originalName = $this->sanitizeOriginalFilename($file->getClientOriginalName());

        return [
            'file_path' => $path,
            'original_file_name' => $originalName,
            'mime_type' => (string) ($file->getClientMimeType() ?: $file->getMimeType() ?: 'application/octet-stream'),
            'file_size' => (int) ($file->getSize() ?: 0),
            'file_sha256' => $sha256,
        ];
    }

    public function download(string $filePath, string $originalName, ?string $mimeType = null): StreamedResponse
    {
        abort_unless(
            Str::startsWith($filePath, self::ROOT_DIRECTORY.'/')
            && ! str_contains($filePath, '..')
            && Storage::disk('local')->exists($filePath),
            404,
            'The requested compliance document could not be found.'
        );

        $headers = [
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'no-store, private',
        ];

        if (filled($mimeType)) {
            $headers['Content-Type'] = $mimeType;
        }

        return Storage::disk('local')->download(
            $filePath,
            $this->sanitizeOriginalFilename($originalName),
            $headers
        );
    }

    private function sanitizeOriginalFilename(string $filename): string
    {
        $clean = basename(str_replace('\\', '/', $filename));
        $clean = preg_replace('/[^\w.\-\s()]+/u', '_', $clean) ?: 'document';

        return Str::limit(trim($clean), 200, '');
    }
}

<?php

namespace App\Services\PermitsLicenses;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Private compliance file storage under storage/app/private/compliance-evidence/
 * (local disk, retained during database reset).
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
        if ($path === false) {
            throw new \RuntimeException('Unable to save the uploaded compliance document.');
        }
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

    public static function hasFile(?string $filePath): bool
    {
        return filled($filePath)
            && Str::startsWith($filePath, self::ROOT_DIRECTORY.'/')
            && ! str_contains($filePath, '..')
            && Storage::disk('local')->fileExists($filePath);
    }

    public function download(string $filePath, string $originalName, ?string $mimeType = null): StreamedResponse
    {
        abort_unless(
            self::hasFile($filePath),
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

    public function inline(string $filePath, string $originalName, ?string $mimeType = null): StreamedResponse
    {
        abort_unless(
            self::hasFile($filePath),
            404,
            'The requested compliance document could not be found.'
        );

        $safeName = $this->sanitizeOriginalFilename($originalName);
        $resolvedMime = Storage::disk('local')->mimeType($filePath);
        abort_unless(in_array($resolvedMime, ['application/pdf', 'image/jpeg', 'image/png'], true), 415);
        $headers = [
            'Content-Security-Policy' => "sandbox",
            'Content-Type' => $resolvedMime,
            'Content-Disposition' => 'inline; filename="'.$safeName.'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'no-store, private',
        ];

        return Storage::disk('local')->response($filePath, $safeName, $headers, 'inline');
    }

    /**
     * Store a local file (such as a seeded sample PDF) under private compliance storage.
     *
     * @return array{
     *     file_path: string,
     *     original_file_name: string,
     *     mime_type: string,
     *     file_size: int,
     *     file_sha256: string
     * }
     */
    public function storeFromLocalPath(string $sourcePath, string $originalName, string $subdirectory, ?string $mimeType = null): array
    {
        $contents = file_get_contents($sourcePath);
        if ($contents === false) {
            throw new \RuntimeException("Unable to read source file: {$sourcePath}");
        }

        $safeSubdir = trim(str_replace('\\', '/', $subdirectory), '/');
        $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION) ?: 'pdf');
        $storedName = Str::uuid().'.'.preg_replace('/[^a-z0-9]/', '', $extension);
        $path = self::ROOT_DIRECTORY.'/'.$safeSubdir.'/'.$storedName;

        Storage::disk('local')->put($path, $contents);

        return [
            'file_path' => $path,
            'original_file_name' => $this->sanitizeOriginalFilename($originalName),
            'mime_type' => $mimeType ?: (mime_content_type($sourcePath) ?: 'application/pdf'),
            'file_size' => strlen($contents),
            'file_sha256' => hash('sha256', $contents),
        ];
    }

    private function sanitizeOriginalFilename(string $filename): string
    {
        $clean = basename(str_replace('\\', '/', $filename));
        $clean = preg_replace('/[^\w.\-\s()]+/u', '_', $clean) ?: 'document';

        return Str::limit(trim($clean), 200, '');
    }

    public function deleteStored(?string $filePath): void
    {
        if (! is_string($filePath) || $filePath === '' || str_contains($filePath, '..')) {
            return;
        }

        if (! Str::startsWith($filePath, self::ROOT_DIRECTORY.'/')) {
            return;
        }

        Storage::disk('local')->delete($filePath);
    }
}

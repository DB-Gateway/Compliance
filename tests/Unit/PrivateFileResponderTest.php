<?php

namespace Tests\Unit;

use App\Services\DocumentDirectory\PrivateFileResponder;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class PrivateFileResponderTest extends TestCase
{
    public function test_confined_path_rejects_traversal_backslashes_null_bytes_and_outside_prefixes(): void
    {
        $this->assertTrue(PrivateFileResponder::isConfinedPath('sales-support-storage/doc.pdf', 'sales-support-storage'));
        $this->assertTrue(PrivateFileResponder::isConfinedPath('sales-support/lto/1/cert.pdf', 'sales-support/lto'));

        $this->assertFalse(PrivateFileResponder::isConfinedPath('', 'sales-support-storage'));
        $this->assertFalse(PrivateFileResponder::isConfinedPath(null, 'sales-support-storage'));
        $this->assertFalse(PrivateFileResponder::isConfinedPath('sales-support-storage/../.env', 'sales-support-storage'));
        $this->assertFalse(PrivateFileResponder::isConfinedPath('sales-support-storage/./doc.pdf', 'sales-support-storage'));
        $this->assertFalse(PrivateFileResponder::isConfinedPath('sales-support-storage//doc.pdf', 'sales-support-storage'));
        $this->assertFalse(PrivateFileResponder::isConfinedPath('sales-support-storage\\doc.pdf', 'sales-support-storage'));
        $this->assertFalse(PrivateFileResponder::isConfinedPath("sales-support-storage/doc.pdf\0.png", 'sales-support-storage'));
        $this->assertFalse(PrivateFileResponder::isConfinedPath('sales-support-storage-other/doc.pdf', 'sales-support-storage'));
        $this->assertFalse(PrivateFileResponder::isConfinedPath('dnd-storage/doc.pdf', 'sales-support-storage'));
    }

    public function test_sanitize_filename_strips_paths_quotes_semicolons_and_control_chars(): void
    {
        $this->assertSame('report_2026.pdf', PrivateFileResponder::sanitizeFilename('report_2026.pdf'));
        $this->assertSame('evil_header_test.pdf', PrivateFileResponder::sanitizeFilename("../../evil\"header;test.pdf\r\n"));
        $this->assertSame('document', PrivateFileResponder::sanitizeFilename('..'));
        $this->assertSame('document', PrivateFileResponder::sanitizeFilename(" \r\n "));
    }

    public function test_delete_confined_refuses_to_delete_files_outside_allowed_prefix(): void
    {
        Storage::fake('local');
        $disk = Storage::disk('local');
        $disk->put('dnd-storage/protected.pdf', '%PDF-1.4 protected');
        $disk->put('sales-support-storage/deletable.pdf', '%PDF-1.4 ok');

        PrivateFileResponder::deleteConfined($disk, 'dnd-storage/protected.pdf', 'sales-support-storage');
        PrivateFileResponder::deleteConfined($disk, 'sales-support-storage/../dnd-storage/protected.pdf', 'sales-support-storage');
        PrivateFileResponder::deleteConfined($disk, 'sales-support-storage/deletable.pdf', 'sales-support-storage');

        $disk->assertExists('dnd-storage/protected.pdf');
        $disk->assertMissing('sales-support-storage/deletable.pdf');
    }

    public function test_stream_blocks_non_allowlisted_inline_mime_and_sets_sandbox_csp_on_pdf(): void
    {
        Storage::fake('local');
        $disk = Storage::disk('local');
        $disk->put('sales-support-storage/safe.pdf', "%PDF-1.4\n%%EOF");
        $disk->put('sales-support-storage/xss.html', '<html><script>alert(1)</script></html>');

        $response = PrivateFileResponder::stream(
            'sales-support-storage/safe.pdf',
            'safe"name;.pdf',
            'sales-support-storage',
            inline: true,
        );

        $this->assertSame('sandbox', $response->headers->get('Content-Security-Policy'));
        $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('safe_name_.pdf', (string) $response->headers->get('Content-Disposition'));

        try {
            PrivateFileResponder::stream(
                'sales-support-storage/xss.html',
                'xss.html',
                'sales-support-storage',
                inline: true,
            );
            $this->fail('Expected HTTP 415 for HTML inline preview.');
        } catch (HttpException $exception) {
            $this->assertSame(415, $exception->getStatusCode());
        }
    }
}

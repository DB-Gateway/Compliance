<?php

namespace App\Services\SalesSupport;

use App\Models\LtoDraftItem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;

class LtoSignedFormReader
{
    private const REQUIRED_FIELDS = [
        'date' => 'Date',
        'business-name' => 'Business Name',
        'business-address' => 'Business Address',
        'contact-number' => 'Contact Number',
        'email' => 'Email Address',
        'representative' => 'Authorized Representative',
        'designation' => 'Designation',
        'residential-address' => 'Affiant Residential Address',
    ];

    /**
     * Read and match fields from an uploaded signed LTO application form.
     *
     * @param  array{business-name: string, business-address: string}  $expectedDndFields
     * @return array{matched: bool, fields: array<string, string>, mismatches: list<string>}
     */
    public function read(UploadedFile $file, array $expectedDndFields): array
    {
        $raw = @file_get_contents($file->getRealPath());
        if (! is_string($raw) || $raw === '' || ! str_starts_with($raw, '%PDF-')) {
            return [
                'matched' => false,
                'fields' => [],
                'mismatches' => ['Document could not be read automatically. Please perform a manual check before approving.'],
            ];
        }

        $extracted = $this->extractEmbeddedMetadata($raw);
        if ($extracted === []) {
            $extracted = $this->extractFromPdfText($raw);
        }

        $mismatches = [];
        $missingLabels = [];
        foreach (self::REQUIRED_FIELDS as $key => $label) {
            if (trim((string) ($extracted[$key] ?? '')) === '') {
                $missingLabels[] = $label;
            }
        }

        if ($missingLabels !== []) {
            $mismatches[] = 'Missing or unreadable fields: '.implode(', ', $missingLabels).'.';
        }

        foreach (['business-name' => 'Business Name', 'business-address' => 'Business Address'] as $key => $label) {
            $expected = $this->normalize($expectedDndFields[$key] ?? '');
            $actual = $this->normalize($extracted[$key] ?? '');
            if ($expected !== '' && $actual !== '' && $expected !== $actual) {
                $mismatches[] = "{$label} in the document does not match the DND record.";
            }
        }

        if (isset($extracted['date']) && $extracted['date'] !== '') {
            $parsedDate = $this->normalizeDate($extracted['date']);
            if ($parsedDate === null) {
                $mismatches[] = 'Date format in the document could not be verified.';
                unset($extracted['date']);
            } else {
                $extracted['date'] = $parsedDate;
            }
        }

        $normalized = LtoDraftItem::capitalizeFormFields(array_intersect_key($extracted, self::REQUIRED_FIELDS));

        return [
            'matched' => $mismatches === [],
            'fields' => $normalized,
            'mismatches' => $mismatches,
        ];
    }

    /** @return array<string, string> */
    private function extractEmbeddedMetadata(string $raw): array
    {
        if (! preg_match('/GWCMS-LTO-V1:([A-Za-z0-9+\/=]+)/', $raw, $match)) {
            return [];
        }

        $decoded = base64_decode($match[1], true);
        if (! is_string($decoded)) {
            return [];
        }

        $data = json_decode($decoded, true);
        if (! is_array($data)) {
            return [];
        }

        $fields = [];
        foreach (array_keys(self::REQUIRED_FIELDS) as $key) {
            if (isset($data[$key]) && is_string($data[$key])) {
                $fields[$key] = trim($data[$key]);
            }
        }

        return $fields;
    }

    /** @return array<string, string> */
    private function extractFromPdfText(string $raw): array
    {
        $chunks = [$raw];
        if (preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $raw, $streams)) {
            foreach ($streams[1] as $stream) {
                $inflated = @gzuncompress($stream);
                if (is_string($inflated) && $inflated !== '') {
                    $chunks[] = $inflated;
                }
            }
        }

        $text = implode("\n", array_map(fn (string $chunk) => $this->extractReadableLines($chunk), $chunks));
        if (trim($text) === '') {
            return [];
        }

        $fields = [];
        $patterns = [
            'date' => '/(?:^|\n)\s*Date\s*:\s*([^\n]+)/i',
            'business-name' => '/(?:^|\n)\s*Business\s+Name\s*:\s*([^\n]+)/i',
            'business-address' => '/(?:^|\n)\s*Business\s+Address\s*:\s*([^\n]+)/i',
            'contact-number' => '/(?:^|\n)\s*Contact\s+Number\s*:\s*([^\n]+)/i',
            'email' => '/(?:^|\n)\s*Email(?:\s+Address)?\s*:\s*([^\s\n]+)/i',
            'representative' => '/(?:^|\n)\s*Authorized\s+Representative\s*:\s*([^\n]+)/i',
            'designation' => '/(?:^|\n)\s*Designation\s*:\s*([^\n]+)/i',
            'residential-address' => '/(?:^|\n)\s*(?:Affiant\s+)?Residential\s+Address\s*:\s*([^\n]+)/i',
        ];

        foreach ($patterns as $key => $pattern) {
            if (preg_match($pattern, $text, $match)) {
                $fields[$key] = trim($match[1]);
            }
        }

        return $fields;
    }

    private function extractReadableLines(string $chunk): string
    {
        $lines = [];
        if (preg_match_all('/\(([^()\\\\]*(?:\\\\.[^()\\\\]*)*)\)\s*Tj/s', $chunk, $matches)) {
            foreach ($matches[1] as $str) {
                $lines[] = stripcslashes($str);
            }
        }

        return implode("\n", $lines);
    }

    private function normalizeDate(string $value): ?string
    {
        try {
            return Carbon::parse(trim($value))->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }

    private function normalize(string $value): string
    {
        return mb_strtoupper(trim(preg_replace('/\s+/u', ' ', $value) ?? ''), 'UTF-8');
    }
}

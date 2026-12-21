<?php

namespace App\Services\Dnd;

use App\Models\DealerApplication;
use App\Models\Site;
use App\Support\DndDashboard;
use RuntimeException;
use XMLWriter;
use ZipArchive;

class DealerDevelopmentReport
{
    public function workbook(array $entries): string
    {
        $hasOwned = collect($entries)->contains(fn ($entry) => ($entry['state']['property_tenure'] ?? 'leased') === Site::TENURE_OWNED);
        $hasLeased = collect($entries)->contains(fn ($entry) => ($entry['state']['property_tenure'] ?? 'leased') !== Site::TENURE_OWNED);
        $propertyHeading = $hasOwned && $hasLeased ? 'Site Details / Lease Documents' : ($hasOwned ? 'Site Details' : 'Lease Documents');
        $rows = array_map(static function (array $entry) use ($propertyHeading): array {
            $progress = DndDashboard::dealerProgress($entry, DealerApplication::LIFECYCLE_SECTIONS);
            $propertyStatus = $progress['Site Details'] ?? $progress['Lease Documents'];
            return [
            'Reference' => $entry['reference'],
            'Dealer' => $entry['dealer_name'],
            'Company' => $entry['company_name'],
            'Dealer Status' => $entry['dealer_status'] === Site::DEALER_STATUS_CLOSED ? 'Closed' : 'Active',
            'Files to Submit' => $entry['business_permit_documents'] === [] ? '—' : count($entry['business_permit_document_needs']),
            'Files Awaited' => $entry['company_documents'] === [] ? '—' : count($entry['company_document_needs']),
            'Last Updated (Manila)' => $entry['updated_at'],
            'Updated By' => $entry['updated_by'],
            'Dealer Information' => $progress['Dealer Information'],
            'Dealer Documents' => $progress['Dealer Documents'],
            $propertyHeading => $propertyStatus,
            'Project Plan' => $progress['Project Plan'],
            ];
        }, $entries);

        $path = tempnam(sys_get_temp_dir(), 'dealer-report-');
        if ($path === false) {
            throw new RuntimeException('Unable to create the dealer report.');
        }

        try {
            $zip = new ZipArchive;
            if ($zip->open($path, ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Unable to open the dealer report workbook.');
            }

            $parts = [
                '[Content_Types].xml' => <<<'XML'
                    <Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">
                      <Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>
                      <Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>
                      <Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>
                    </Types>
                    XML,
                '_rels/.rels' => <<<'XML'
                    <Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
                      <Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>
                    </Relationships>
                    XML,
                'xl/workbook.xml' => <<<'XML'
                    <workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">
                      <sheets><sheet name="Dealer Development" sheetId="1" r:id="rId1"/></sheets>
                    </workbook>
                    XML,
                'xl/_rels/workbook.xml.rels' => <<<'XML'
                    <Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
                      <Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>
                    </Relationships>
                    XML,
                'xl/worksheets/sheet1.xml' => $this->worksheet([array_keys($rows[0]), ...$rows]),
            ];

            foreach ($parts as $name => $xml) {
                if (! $zip->addFromString($name, $xml)) {
                    $zip->unchangeAll();
                    $zip->close();
                    throw new RuntimeException('Unable to write the dealer report workbook.');
                }
            }

            if (! $zip->close() || ($contents = file_get_contents($path)) === false) {
                throw new RuntimeException('Unable to finish the dealer report workbook.');
            }

            return $contents;
        } finally {
            unlink($path);
        }
    }

    private function worksheet(array $rows): string
    {
        $xml = new XMLWriter;
        $xml->openMemory();
        $xml->startDocument('1.0', 'UTF-8');
        $xml->startElementNS(null, 'worksheet', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        $xml->startElement('cols');
        foreach ([22, 28, 30, 16, 17, 17, 30, 22, 22, 22, 22, 22] as $index => $width) {
            $xml->startElement('col');
            $xml->writeAttribute('min', (string) ($index + 1));
            $xml->writeAttribute('max', (string) ($index + 1));
            $xml->writeAttribute('width', (string) $width);
            $xml->writeAttribute('customWidth', '1');
            $xml->endElement();
        }
        $xml->endElement();
        $xml->startElement('sheetData');
        foreach ($rows as $row) {
            $xml->startElement('row');
            foreach ($row as $value) {
                $xml->startElement('c');
                if (is_int($value)) {
                    $xml->writeElement('v', (string) $value);
                } else {
                    $xml->writeAttribute('t', 'inlineStr');
                    $xml->startElement('is');
                    $xml->writeElement('t', preg_replace('/[^\x09\x0A\x0D\x20-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', (string) $value) ?? '');
                    $xml->endElement();
                }
                $xml->endElement();
            }
            $xml->endElement();
        }
        $xml->endDocument();

        return $xml->outputMemory();
    }
}

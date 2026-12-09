<?php

namespace App\Services\Inventory;

use Illuminate\Validation\ValidationException;
use SimpleXMLElement;
use ZipArchive;

final class UnsoldUnitWorkbook
{
    public const HEADERS = [
        'make' => 'Make',
        'engine_number' => 'Engine Number',
        'chassis_number' => 'Chassis Number',
        'sticker_number' => 'Conduction Sticker / CSR Number',
    ];

    public const MAX_UNITS = 200;

    public function read(string $filename): array
    {
        $zip = new ZipArchive;
        if ($zip->open($filename, ZipArchive::RDONLY) !== true) {
            $this->invalid('Open the workbook in Excel and save it as an .xlsx file.');
        }

        try {
            $book = $this->xml($zip, 'xl/workbook.xml');
            $sheet = ($book->xpath('//*[local-name()="sheet"]') ?: [])[0] ?? null;
            $relationshipId = $sheet?->xpath('@*[local-name()="id"]')[0] ?? null;
            $relationships = $this->xml($zip, 'xl/_rels/workbook.xml.rels');
            $target = null;
            foreach ($relationships->children() as $relation) {
                if ((string) $relation['Id'] === (string) $relationshipId
                    && str_ends_with((string) $relation['Type'], '/worksheet')
                    && (string) $relation['TargetMode'] !== 'External') {
                    $target = (string) $relation['Target'];
                    break;
                }
            }
            $path = $target === null ? '' : (str_starts_with($target, '/') ? ltrim($target, '/') : 'xl/'.$target);
            if (! preg_match('~^xl/worksheets/[a-zA-Z0-9_.-]+\.xml$~D', $path)) {
                $this->invalid('The first sheet must be an inventory worksheet.');
            }

            $strings = [];
            if ($zip->locateName('xl/sharedStrings.xml') !== false) {
                foreach ($this->xml($zip, 'xl/sharedStrings.xml')->xpath('//*[local-name()="si"]') as $string) {
                    $strings[] = $this->text($string);
                }
            }

            return $this->rows($this->xml($zip, $path), $strings);
        } finally {
            $zip->close();
        }
    }

    private function rows(SimpleXMLElement $sheet, array $strings): array
    {
        $columns = [];
        $units = [];
        $skipped = [];
        $required = array_map(strtolower(...), self::HEADERS);
        $headerRead = false;

        foreach ($sheet->xpath('//*[local-name()="sheetData"]/*[local-name()="row"]') as $row) {
            $cells = [];
            $formulas = [];
            $number = (int) $row['r'];
            foreach ($row->xpath('./*[local-name()="c"]') as $cell) {
                if (! preg_match('/^([A-Z]+)\d+$/D', (string) $cell['r'], $ref)) {
                    continue;
                }
                $value = (string) ($cell->xpath('./*[local-name()="v"]')[0] ?? '');
                $cells[$ref[1]] = trim(match ((string) $cell['t']) {
                    's' => $strings[(int) $value] ?? '',
                    'inlineStr' => $this->text($cell),
                    default => $value,
                });
                if ($cell->xpath('./*[local-name()="f"]')) {
                    $formulas[$ref[1]] = true;
                }
            }
            if (! array_filter($cells, fn (string $value) => $value !== '') && $formulas === []) {
                continue;
            }
            if (! $headerRead) {
                $columns = array_intersect(array_map(fn ($value) => strtolower(preg_replace('/\s+/u', ' ', $value)), $cells), $required);
                if (count($columns) !== count($required) || count(array_unique($columns)) !== count($required)) {
                    $this->invalid('Use the Make, Engine Number, Chassis Number, and Conduction Sticker / CSR Number headings.');
                }
                $headerRead = true;

                continue;
            }
            $unit = [];
            foreach ($columns as $column => $heading) {
                $unit[array_search($heading, $required, true)] = $cells[$column] ?? '';
            }
            if (array_intersect_key($formulas, $columns)) {
                $skipped[$number] = 'Use text values in the vehicle columns.';
            } elseif ($unit['chassis_number'] === '') {
                $skipped[$number] = 'Chassis number is required.';
            } elseif (array_any($unit, fn ($value) => mb_strlen($value) > 60 || preg_match('/[\x00-\x1F\x7F]/', $value))) {
                $skipped[$number] = 'Keep each field to 60 characters on one line.';
            } else {
                $units[$number] = $unit;
            }
        }
        if (! $headerRead || ($units === [] && $skipped === [])) {
            $this->invalid('The workbook has no vehicle rows.');
        }

        return [$units, $skipped];
    }

    private function text(SimpleXMLElement $node): string
    {
        return implode('', array_map(strval(...), $node->xpath('.//*[local-name()="t" and not(ancestor::*[local-name()="rPh"])]')));
    }

    private function xml(ZipArchive $zip, string $path): SimpleXMLElement
    {
        $entry = $zip->statName($path);
        if (! $entry || $entry['size'] > 2 * 1024 * 1024) {
            $this->invalid('The workbook is missing a required sheet or exceeds the import size limit.');
        }
        $contents = $zip->getFromName($path);
        $xml = $contents !== false && ! str_contains($contents, "\0") && ! str_contains($contents, '<!DOCTYPE')
            ? @simplexml_load_string($contents, SimpleXMLElement::class, LIBXML_NONET)
            : false;
        if ($xml === false) {
            $this->invalid('Excel could not read the uploaded workbook structure.');
        }

        return $xml;
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['workbook' => $message]);
    }
}

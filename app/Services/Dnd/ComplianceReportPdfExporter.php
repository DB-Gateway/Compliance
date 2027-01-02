<?php

namespace App\Services\Dnd;

use Carbon\CarbonImmutable;
use tFPDF;

final class ComplianceReportPdfExporter
{
    private bool $unicodeFont = false;

    private string $fontFamily = 'Arial';

    public function __construct(
        private readonly ComplianceReportAggregator $aggregator = new ComplianceReportAggregator,
    ) {}

    /**
     * Generate a Gateway-branded PDF binary string using setasign/tfpdf.
     *
     * @param  list<array<string, mixed>>  $rows
     * @param  array<string, mixed>  $config
     */
    public function export(string $title, CarbonImmutable $asOf, array $rows, array $config): string
    {
        $orientation = ($config['orientation'] ?? 'landscape') === 'portrait' ? 'P' : 'L';
        $pdf = new class($orientation, 'mm', 'A4') extends tFPDF
        {
            public string $footerFontFamily = 'Arial';

            public string $footerLeft = 'Gateway Compliance Management System · DND Reports';

            public function Footer(): void
            {
                $this->SetY(-12);
                $this->SetDrawColor(220, 230, 242);
                $this->Line(12, $this->GetY(), $this->GetPageWidth() - 12, $this->GetY());
                $this->Ln(1.5);
                $this->SetFont($this->footerFontFamily, '', 7.5);
                $this->SetTextColor(100, 116, 139);
                $this->Cell(0, 5, $this->footerLeft, 0, 0, 'L');
                $this->Cell(0, 5, 'Page '.$this->PageNo(), 0, 0, 'R');
            }
        };

        $pdf->SetMargins(12, 12, 12);
        $pdf->SetAutoPageBreak(true, 16);
        $this->configureFonts($pdf);
        $pdf->footerFontFamily = $this->fontFamily;
        $pdf->footerLeft = $this->encodeText('Gateway Compliance Management System · DND Reports');
        $pdf->AddPage();

        $globalFilters = is_array($config['globalFilters'] ?? null) ? $config['globalFilters'] : [];
        $globalLogic = (string) ($config['globalFilterLogic'] ?? 'AND');
        $baseRows = $this->aggregator->filterRows($rows, $globalFilters, $globalLogic);

        $this->renderHeaderBanner($pdf, $title, $asOf, $globalFilters, $globalLogic, count($baseRows), count($rows));

        $sections = is_array($config['sections'] ?? null) ? $config['sections'] : [];
        foreach ($sections as $idx => $section) {
            if ($idx > 0 && $pdf->GetY() > ($orientation === 'P' ? 230 : 155)) {
                $pdf->AddPage();
            }

            $secRows = $this->aggregator->filterRows(
                $baseRows,
                is_array($section['filters'] ?? null) ? $section['filters'] : [],
                (string) ($section['filterLogic'] ?? 'AND'),
            );

            $secTitle = trim((string) ($section['title'] ?? '')) ?: 'Section '.($idx + 1);
            $viewType = (string) ($section['viewType'] ?? 'matrix');
            $this->renderSectionHeader($pdf, $idx + 1, $viewType, $secTitle, count($secRows));

            if ($viewType === 'matrix') {
                $this->renderMatrix($pdf, $this->aggregator->aggregateMatrix($secRows, $section));
            } elseif ($viewType === 'bar') {
                $this->renderBarChart($pdf, $this->aggregator->aggregateBar($secRows, $section));
            } else {
                $this->renderTabular($pdf, $this->aggregator->aggregateTabular($secRows, $section), (bool) ($section['showTotals'] ?? true));
            }

            $pdf->Ln(6);
        }

        return (string) $pdf->Output('S');
    }

    private function configureFonts(tFPDF $pdf): void
    {
        $regular = base_path('vendor/setasign/tfpdf/font/unifont/DejaVuSans.ttf');
        $bold = base_path('vendor/setasign/tfpdf/font/unifont/DejaVuSans-Bold.ttf');

        if (is_file($regular) && is_file($bold)) {
            try {
                $pdf->AddFont('DejaVu', '', 'DejaVuSans.ttf', true);
                $pdf->AddFont('DejaVu', 'B', 'DejaVuSans-Bold.ttf', true);
                $this->unicodeFont = true;
                $this->fontFamily = 'DejaVu';

                return;
            } catch (\Throwable) {
                // Fall back to core Arial + PHP currency prefix
            }
        }

        $this->unicodeFont = false;
        $this->fontFamily = 'Arial';
    }

    /**
     * @param  list<array<string, mixed>>  $globalFilters
     */
    private function renderHeaderBanner(
        tFPDF $pdf,
        string $title,
        CarbonImmutable $asOf,
        array $globalFilters,
        string $globalLogic,
        int $matchedCount,
        int $totalCount,
    ): void {
        $usableWidth = $pdf->GetPageWidth() - 24;
        $startX = 12.0;
        $startY = $pdf->GetY();

        // Gateway Navy banner box
        $pdf->SetFillColor(11, 36, 71);
        $pdf->Rect($startX, $startY, $usableWidth, 18, 'F');
        // Crimson accent underline
        $pdf->SetFillColor(180, 35, 56);
        $pdf->Rect($startX, $startY + 18, $usableWidth, 1.4, 'F');

        $pdf->SetXY($startX + 4, $startY + 3);
        $pdf->SetTextColor(255, 255, 255);
        $pdf->SetFont($this->fontFamily, 'B', 13);
        $pdf->Cell($usableWidth - 68, 7, $this->encodeText($this->truncate($title, 70)), 0, 0, 'L');

        $pdf->SetFont($this->fontFamily, '', 8.5);
        $pdf->SetTextColor(203, 213, 225);
        $pdf->Cell(60, 7, $this->encodeText("As of {$asOf->format('M j, Y')}"), 0, 1, 'R');

        $pdf->SetX($startX + 4);
        $pdf->SetFont($this->fontFamily, '', 8);
        $pdf->SetTextColor(199, 214, 232);
        $pdf->Cell($usableWidth - 68, 5, $this->encodeText('Dealers Network Development · Live Compliance & Lease Report'), 0, 0, 'L');
        $pdf->Cell(60, 5, $this->encodeText("{$matchedCount} of {$totalCount} dealers · Asia/Manila"), 0, 1, 'R');

        $pdf->SetY($startY + 21.5);

        // Active filter summary strip
        $filterSummary = $this->formatFilterSummary($globalFilters, $globalLogic);
        $pdf->SetFillColor(248, 250, 252);
        $pdf->SetDrawColor(220, 230, 242);
        $pdf->SetTextColor(82, 100, 130);
        $pdf->SetFont($this->fontFamily, '', 7.5);
        $pdf->Cell($usableWidth, 6, '  '.$this->encodeText($this->truncate($filterSummary, 140)), 1, 1, 'L', true);

        $pdf->SetTextColor(29, 43, 65);
        $pdf->Ln(4);
    }

    private function renderSectionHeader(tFPDF $pdf, int $number, string $viewType, string $secTitle, int $rowCount): void
    {
        $usableWidth = $pdf->GetPageWidth() - 24;
        $numLabel = str_pad((string) $number, 2, '0', STR_PAD_LEFT);
        $typeLabel = match ($viewType) {
            'tabular' => 'TABULAR',
            'bar' => 'BAR CHART',
            default => 'MATRIX',
        };

        $y = $pdf->GetY();
        // Number pill
        $pdf->SetFillColor(11, 36, 71);
        $pdf->SetTextColor(255, 255, 255);
        $pdf->SetFont($this->fontFamily, 'B', 8);
        $pdf->Cell(9, 6.5, $numLabel, 0, 0, 'C', true);

        // Type badge
        if ($viewType === 'tabular') {
            $pdf->SetFillColor(227, 245, 233);
            $pdf->SetTextColor(8, 113, 58);
        } elseif ($viewType === 'bar') {
            $pdf->SetFillColor(255, 234, 219);
            $pdf->SetTextColor(161, 72, 18);
        } else {
            $pdf->SetFillColor(232, 240, 255);
            $pdf->SetTextColor(20, 87, 219);
        }
        $pdf->SetFont($this->fontFamily, 'B', 7);
        $pdf->Cell(18, 6.5, $typeLabel, 0, 0, 'C', true);

        // Title + count
        $pdf->SetTextColor(11, 36, 71);
        $pdf->SetFont($this->fontFamily, 'B', 10.5);
        $pdf->Cell($usableWidth - 52, 6.5, '  '.$this->encodeText($this->truncate($secTitle, 64)), 0, 0, 'L');

        $pdf->SetTextColor(100, 116, 139);
        $pdf->SetFont($this->fontFamily, '', 7.5);
        $dealerWord = $rowCount === 1 ? 'dealer' : 'dealers';
        $pdf->Cell(25, 6.5, $this->encodeText("{$rowCount} {$dealerWord}"), 0, 1, 'R');

        $pdf->SetDrawColor(220, 230, 242);
        $pdf->Line(12, $y + 7.2, 12 + $usableWidth, $y + 7.2);
        $pdf->Ln(2);
        $pdf->SetTextColor(29, 43, 65);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function renderMatrix(tFPDF $pdf, array $data): void
    {
        if ($data['rows'] === []) {
            $pdf->SetFont($this->fontFamily, '', 8);
            $pdf->SetTextColor(100, 116, 139);
            $pdf->Cell(0, 7, 'No matching dealership records for this section.', 0, 1);

            return;
        }

        $hasCols = $data['colField'] !== 'none';
        $headers = [ComplianceReportAggregator::FIELD_LABELS[$data['rowField']] ?? $data['rowField']];
        if ($hasCols) {
            array_push($headers, ...$data['columns']);
        }
        $headers[] = 'Total';

        $usableWidth = $pdf->GetPageWidth() - 24;
        $colCount = count($headers);
        $firstColWidth = min(56, max(32, $usableWidth * 0.25));
        $otherWidth = $colCount > 1 ? ($usableWidth - $firstColWidth) / ($colCount - 1) : $usableWidth;

        $drawHeader = function () use ($pdf, $headers, $firstColWidth, $otherWidth): void {
            $pdf->SetFont($this->fontFamily, 'B', 7.5);
            $pdf->SetFillColor(11, 36, 71);
            $pdf->SetTextColor(255, 255, 255);
            $pdf->SetDrawColor(35, 62, 102);
            foreach ($headers as $i => $h) {
                $w = $i === 0 ? $firstColWidth : $otherWidth;
                $pdf->Cell($w, 6.5, $this->encodeText($this->truncate((string) $h, 16)), 1, 0, $i === 0 ? 'L' : 'R', true);
            }
            $pdf->Ln();
            $pdf->SetDrawColor(216, 226, 238);
            $pdf->SetTextColor(29, 43, 65);
        };

        $drawHeader();

        $metric = $data['metric'];
        foreach ($data['rows'] as $rIdx => $row) {
            if ($pdf->GetY() > $pdf->GetPageHeight() - 22) {
                $pdf->AddPage();
                $drawHeader();
            }

            $fill = $rIdx % 2 === 1;
            $pdf->SetFillColor(248, 250, 252);
            $pdf->SetFont($this->fontFamily, '', 7.5);
            $pdf->Cell($firstColWidth, 6, $this->encodeText($this->truncate((string) $row['key'], 26)), 1, 0, 'L', $fill);
            if ($hasCols) {
                foreach ($data['columns'] as $col) {
                    $pdf->Cell($otherWidth, 6, $this->encodeText($this->formatMetric($row['cells'][$col] ?? null, $metric)), 1, 0, 'R', $fill);
                }
            }
            $pdf->SetFont($this->fontFamily, 'B', 7.5);
            $pdf->SetFillColor(241, 245, 249);
            $pdf->Cell($otherWidth, 6, $this->encodeText($this->formatMetric($row['total'], $metric)), 1, 1, 'R', true);
        }

        // Totals Row
        $pdf->SetFont($this->fontFamily, 'B', 7.5);
        $pdf->SetFillColor(238, 242, 247);
        $pdf->SetTextColor(11, 36, 71);
        $pdf->SetDrawColor(180, 196, 216);
        $pdf->Cell($firstColWidth, 6.5, 'Total', 1, 0, 'L', true);
        if ($hasCols) {
            foreach ($data['columns'] as $col) {
                $pdf->Cell($otherWidth, 6.5, $this->encodeText($this->formatMetric($data['colTotals'][$col] ?? null, $metric)), 1, 0, 'R', true);
            }
        }
        $pdf->Cell($otherWidth, 6.5, $this->encodeText($this->formatMetric($data['grandTotal'], $metric)), 1, 1, 'R', true);
        $pdf->SetTextColor(29, 43, 65);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function renderBarChart(tFPDF $pdf, array $data): void
    {
        $items = $data['items'];
        if ($items === []) {
            $pdf->SetFont($this->fontFamily, '', 8);
            $pdf->SetTextColor(100, 116, 139);
            $pdf->Cell(0, 7, 'No matching data for bar chart.', 0, 1);

            return;
        }

        $max = 0.0;
        foreach ($items as $item) {
            $val = (float) ($item['value'] ?? 0);
            if ($val > $max) {
                $max = $val;
            }
        }
        $max = $max > 0 ? $max : 1.0;

        $usableWidth = $pdf->GetPageWidth() - 24;
        $labelWidth = 52;
        $valueWidth = 32;
        $barMaxWidth = max(44, $usableWidth - $labelWidth - $valueWidth - 10);
        $metric = $data['metric'];

        $pdf->SetFont($this->fontFamily, '', 8);
        foreach ($items as $idx => $item) {
            $y = $pdf->GetY();
            if ($y > $pdf->GetPageHeight() - 20) {
                $pdf->AddPage();
                $y = $pdf->GetY();
            }

            $val = (float) ($item['value'] ?? 0);
            $barWidth = ($val / $max) * $barMaxWidth;

            // Subtle alternating row backdrop
            if ($idx % 2 === 1) {
                $pdf->SetFillColor(248, 250, 252);
                $pdf->Rect(12, $y, $usableWidth, 7, 'F');
            }

            $pdf->SetTextColor(11, 36, 71);
            $pdf->SetFont($this->fontFamily, 'B', 7.5);
            $pdf->Cell($labelWidth, 7, ' '.$this->encodeText($this->truncate((string) $item['category'], 26)), 0, 0, 'L');

            $trackX = $pdf->GetX() + 2;
            // Track background
            $pdf->SetFillColor(232, 238, 246);
            $pdf->Rect($trackX, $y + 1.6, $barMaxWidth, 3.8, 'F');
            // Filled bar (Crimson for #1, Navy for others)
            if ($barWidth > 0) {
                if ($idx === 0) {
                    $pdf->SetFillColor(180, 35, 56);
                } else {
                    $pdf->SetFillColor(11, 36, 71);
                }
                $pdf->Rect($trackX, $y + 1.6, max(0.8, $barWidth), 3.8, 'F');
            }

            $pdf->SetX($trackX + $barMaxWidth + 2);
            $pdf->SetFont($this->fontFamily, 'B', 7.5);
            $pdf->SetTextColor(29, 43, 65);
            $pdf->Cell($valueWidth, 7, $this->encodeText($this->formatMetric($item['value'], $metric)).' ', 0, 1, 'R');
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function renderTabular(tFPDF $pdf, array $data, bool $showTotals = true): void
    {
        if ($data['rows'] === []) {
            $pdf->SetFont($this->fontFamily, '', 8);
            $pdf->SetTextColor(100, 116, 139);
            $pdf->Cell(0, 7, 'No matching dealership records for this table.', 0, 1);

            return;
        }

        $cols = $data['columns'];
        $usableWidth = $pdf->GetPageWidth() - 24;
        $widths = $this->computeTabularWidths($cols, $usableWidth);
        $groupBy = (string) ($data['groupBy'] ?? 'none');

        $drawHeader = function () use ($pdf, $cols, $widths): void {
            $pdf->SetFont($this->fontFamily, 'B', 7);
            $pdf->SetFillColor(11, 36, 71);
            $pdf->SetTextColor(255, 255, 255);
            $pdf->SetDrawColor(35, 62, 102);
            foreach ($cols as $i => $col) {
                $label = ComplianceReportAggregator::FIELD_LABELS[$col] ?? $col;
                $align = in_array($col, ['monthlyRent', 'remainingValidityDays'], true) ? 'R' : 'L';
                $pdf->Cell($widths[$i], 6.5, $this->encodeText($this->truncate($label, 18)), 1, 0, $align, true);
            }
            $pdf->Ln();
            $pdf->SetDrawColor(216, 226, 238);
            $pdf->SetTextColor(29, 43, 65);
        };

        $drawHeader();

        $groups = [];
        if ($groupBy !== 'none') {
            foreach ($data['rows'] as $row) {
                $gKey = trim((string) ($row[$groupBy] ?? '')) ?: 'Unspecified';
                $groups[$gKey][] = $row;
            }
        } else {
            $groups['__all__'] = $data['rows'];
        }

        $rowIndex = 0;
        foreach ($groups as $gLabel => $groupRows) {
            if ($groupBy !== 'none') {
                if ($pdf->GetY() > $pdf->GetPageHeight() - 24) {
                    $pdf->AddPage();
                    $drawHeader();
                }
                $count = count($groupRows);
                $suffix = $count === 1 ? '1 dealer' : "{$count} dealers";
                $pdf->SetFont($this->fontFamily, 'B', 7.5);
                $pdf->SetFillColor(232, 240, 254);
                $pdf->SetTextColor(11, 36, 71);
                $pdf->Cell($usableWidth, 6, ' '.$this->encodeText("{$gLabel} ({$suffix})"), 1, 1, 'L', true);
                $pdf->SetTextColor(29, 43, 65);
            }

            foreach ($groupRows as $row) {
                if ($pdf->GetY() > $pdf->GetPageHeight() - 20) {
                    $pdf->AddPage();
                    $drawHeader();
                }

                $fill = $rowIndex % 2 === 1;
                $pdf->SetFillColor(248, 250, 252);
                $pdf->SetFont($this->fontFamily, '', 7);
                foreach ($cols as $i => $col) {
                    $val = $row[$col] ?? null;
                    if ($col === 'monthlyRent') {
                        $text = $val === null ? '—' : $this->formatCurrency((float) $val);
                        $align = 'R';
                    } elseif ($col === 'remainingValidityDays') {
                        $text = $val === null ? '—' : ((int) $val).' d';
                        $align = 'R';
                    } elseif (is_bool($val)) {
                        $text = $val ? 'Yes' : 'No';
                        $align = 'L';
                    } else {
                        $text = $val === null || $val === '' ? '—' : (string) $val;
                        $align = 'L';
                    }
                    $maxChars = max(8, (int) floor($widths[$i] / 1.75));
                    $pdf->Cell($widths[$i], 5.8, $this->encodeText($this->truncate($text, $maxChars)), 1, 0, $align, $fill);
                }
                $pdf->Ln();
                $rowIndex++;
            }

            if ($showTotals && $groupBy !== 'none') {
                $subRent = $this->deduplicatedRentSum($groupRows);
                $pdf->SetFont($this->fontFamily, 'B', 7);
                $pdf->SetFillColor(241, 245, 249);
                $pdf->SetTextColor(11, 36, 71);
                foreach ($cols as $i => $col) {
                    if ($i === 0) {
                        $text = "Subtotal · {$gLabel}";
                        $align = 'L';
                    } elseif ($col === 'monthlyRent') {
                        $text = $subRent !== null ? $this->formatCurrency($subRent) : '—';
                        $align = 'R';
                    } else {
                        $text = '';
                        $align = 'L';
                    }
                    $pdf->Cell($widths[$i], 5.8, $this->encodeText($this->truncate($text, 24)), 1, 0, $align, true);
                }
                $pdf->Ln();
                $pdf->SetTextColor(29, 43, 65);
            }
        }

        if ($showTotals) {
            $pdf->SetFont($this->fontFamily, 'B', 7.5);
            $pdf->SetFillColor(238, 242, 247);
            $pdf->SetTextColor(11, 36, 71);
            $pdf->SetDrawColor(180, 196, 216);
            $rentSummary = $data['totals']['totalMonthlyRent'] !== null
                ? $this->formatCurrency((float) $data['totals']['totalMonthlyRent'])
                : 'N/A';

            if (in_array('monthlyRent', $cols, true)) {
                foreach ($cols as $i => $col) {
                    if ($i === 0) {
                        $text = "Grand Total ({$data['totals']['rowCount']})";
                        $align = 'L';
                    } elseif ($col === 'monthlyRent') {
                        $text = $rentSummary;
                        $align = 'R';
                    } else {
                        $text = '';
                        $align = 'L';
                    }
                    $pdf->Cell($widths[$i], 6.5, $this->encodeText($text), 1, 0, $align, true);
                }
                $pdf->Ln();
            } else {
                $pdf->Cell($usableWidth, 6.5, $this->encodeText("Grand Total: {$data['totals']['rowCount']} Dealers · {$data['totals']['uniqueLeaseCount']} Unique Leases · Rent: {$rentSummary}"), 1, 1, 'L', true);
            }
            $pdf->SetTextColor(29, 43, 65);
        }
    }

    /**
     * @param  list<string>  $cols
     * @return list<float>
     */
    private function computeTabularWidths(array $cols, float $usableWidth): array
    {
        $weights = [
            'dealer' => 2.1,
            'company' => 1.8,
            'region' => 1.35,
            'city' => 1.25,
            'currentStage' => 1.35,
            'facilityHub' => 1.2,
            'monthlyRent' => 1.3,
            'leaseExpiry' => 1.1,
            'renewalIntent' => 1.1,
            'facilityType' => 1.1,
            'facilityClass' => 0.9,
            'leaseStatus' => 0.95,
            'ownership' => 0.85,
            'remainingValidityDays' => 0.95,
        ];

        $totalWeight = 0.0;
        $colWeights = [];
        foreach ($cols as $col) {
            $w = $weights[$col] ?? 1.0;
            $colWeights[] = $w;
            $totalWeight += $w;
        }

        return array_map(
            static fn (float $w): float => ($w / max(0.1, $totalWeight)) * $usableWidth,
            $colWeights
        );
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    private function deduplicatedRentSum(array $rows): ?float
    {
        $seen = [];
        $sum = 0.0;
        $hasRent = false;

        foreach ($rows as $row) {
            $rent = $row['monthlyRent'] ?? null;
            if (! is_numeric($rent)) {
                continue;
            }
            $leaseId = $row['leaseId'] ?? null;
            if ($leaseId !== null) {
                if (isset($seen[$leaseId])) {
                    continue;
                }
                $seen[$leaseId] = true;
            }
            $sum += (float) $rent;
            $hasRent = true;
        }

        return $hasRent ? round($sum, 2) : null;
    }

    private function formatMetric(mixed $value, string $metric): string
    {
        if ($value === null) {
            return '—';
        }
        if ($metric === 'checkmark') {
            return ((int) $value) > 0 ? ($this->unicodeFont ? '✓' : 'Yes') : '—';
        }
        if ($metric === 'sum_rent' || $metric === 'avg_rent') {
            return $this->formatCurrency((float) $value);
        }
        if ($metric === 'avg_validity') {
            return number_format((float) $value, 1).' d';
        }

        return number_format((float) $value, 0);
    }

    private function formatCurrency(float $amount): string
    {
        $prefix = $this->unicodeFont ? '₱' : 'PHP ';

        return $prefix.number_format($amount, 2);
    }

    /**
     * @param  list<array<string, mixed>>  $filters
     */
    private function formatFilterSummary(array $filters, string $logic): string
    {
        if ($filters === []) {
            return 'Active Filters: None (All active DND dealerships)';
        }

        $parts = [];
        foreach ($filters as $filter) {
            $field = ComplianceReportAggregator::FIELD_LABELS[$filter['field'] ?? ''] ?? ($filter['field'] ?? '');
            $op = ($filter['operator'] ?? 'is_any') === 'is_none' ? 'is not' : 'is';
            $vals = implode(', ', array_map('strval', $filter['values'] ?? []));
            $parts[] = "{$field} {$op} [{$vals}]";
        }

        return 'Active Filters ('.$logic.'): '.implode(' | ', $parts);
    }

    private function truncate(string $text, int $max): string
    {
        return mb_strlen($text) > $max ? mb_substr($text, 0, $max - 1).'…' : $text;
    }

    private function encodeText(string $text): string
    {
        if ($this->unicodeFont) {
            return $text;
        }

        $converted = @iconv('UTF-8', 'ISO-8859-1//TRANSLIT//IGNORE', $text);

        return $converted === false ? $text : $converted;
    }
}

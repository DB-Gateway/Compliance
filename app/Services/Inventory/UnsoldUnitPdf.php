<?php

namespace App\Services\Inventory;

use App\Models\LtoInventoryTask;
use setasign\Fpdi\Tfpdf\Fpdi;

final class UnsoldUnitPdf
{
    public function generate(LtoInventoryTask $task): string
    {
        $pdf = new Fpdi('P', 'pt', [612, 1008]);
        $pdf->SetTitle('LTO Inventory of Unsold Motor Vehicles');
        $pdf->AddFont('DejaVu', '', 'DejaVuSans.ttf', true);
        $pdf->setSourceFile(resource_path('pdf/lto-unsold-units.pdf'));
        $template = $pdf->importPage(1);
        $pages = array_chunk($task->units ?? [], 40) ?: [[]];

        foreach ($pages as $units) {
            $pdf->AddPage();
            $pdf->useImportedPage($template);
            foreach ($units as $index => $unit) {
                $y = 256.8 + 14.4 * $index;
                foreach ([
                    'make' => [61, 119],
                    'engine_number' => [186, 112],
                    'chassis_number' => [304, 112],
                    'sticker_number' => [421, 150],
                ] as $key => [$x, $width]) {
                    $this->text($pdf, $unit[$key] ?? '', $x, $y, $width);
                }
            }
            if ($units === []) {
                $this->text($pdf, 'No unsold motor vehicles', 61, 256.8, 119, 8);
            }
            // Put the typed name below the writable signature space.
            $this->text($pdf, $task->submitter_name, 37, 904, 145, 10, center: true);
            $this->text($pdf, $task->designation, 303.3, 904, 114, 10, center: true);
        }

        return $pdf->Output('S');
    }

    private function text(Fpdi $pdf, string $value, float $x, float $y, float $width, float $size = 9, bool $center = false): void
    {
        $pdf->SetFont('DejaVu', '', $size);
        $measured = $pdf->GetStringWidth($value);
        if ($measured > $width) {
            $pdf->SetFontSize($size * $width / $measured);
        }
        if ($center) {
            $x += ($width - $pdf->GetStringWidth($value)) / 2;
        }
        $pdf->Text($x, $y, $value);
    }
}

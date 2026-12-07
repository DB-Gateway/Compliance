<?php

namespace App\Services\SalesSupport;

use App\Models\LtoDraftItem;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use LogicException;
use setasign\Fpdi\Tfpdf\Fpdi;

class LtoPrintableApplication
{
    // Coordinates in points, measured from the top-left of the US Legal template.
    private const VEHICLE_MARKS = ['car' => [242, 369], 'uv' => [314, 369], 'suv' => [387, 369]];

    private const DOCUMENT_MARKS = [
        'business-permit' => [78, 459], 'display-center' => [114, 517], 'bir-invoice' => [78, 706],
    ];

    public function generate(array $fields): string
    {
        $fields = LtoDraftItem::capitalizeFormFields($fields);
        $pdf = new Fpdi('P', 'pt', [612, 1008]);
        $pdf->SetTitle('LTO New Application for Accreditation');
        $pdf->SetKeywords('GWCMS-LTO-V1:'.base64_encode(json_encode($fields, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)));
        $pdf->AddFont('DejaVu', '', 'DejaVuSans.ttf', true);
        $pages = $pdf->setSourceFile(resource_path('pdf/lto-new-application.pdf'));
        if ($pages !== 2) {
            throw new LogicException('The LTO application template must have two pages.');
        }

        [$address, $addressContinuation] = $this->businessAddressLines($pdf, $fields['business-address']);
        $this->addPage($pdf, 1);
        $this->text($pdf, strtoupper(Carbon::parse($fields['date'])->format('F j, Y')), 409, 189, 128, 'date');
        $this->text($pdf, $fields['business-name'], 172, 213, 361, 'business-name');
        $this->text($pdf, $address, 190, 228, 341, 'business-address');
        $this->text($pdf, $addressContinuation, 74, 242, 459, 'business-address');
        $this->text($pdf, $fields['contact-number'], 157, 257, 122, 'contact-number');
        $this->text($pdf, $fields['email'], 386, 257, 147, 'email');
        $this->text($pdf, $fields['representative'], 73, 750, 208, 'representative');
        $this->text($pdf, $fields['designation'], 392, 750, 143, 'designation');

        $pdf->Rect(91.5, 365.6, 7, 7, 'F');
        $pdf->SetFont('DejaVu', '', 7);
        $dot = '●';
        foreach (self::VEHICLE_MARKS as [$x, $y]) {
            $pdf->Text($x - $pdf->GetStringWidth($dot) / 2, $y + 2.35, $dot);
        }
        $pdf->SetLineWidth(1.1);
        foreach (self::DOCUMENT_MARKS as [$x, $y]) {
            $pdf->Line($x - 3, $y, $x - 0.5, $y + 2.5);
            $pdf->Line($x - 0.5, $y + 2.5, $x + 4.5, $y - 4.5);
        }

        $this->addPage($pdf, 2);
        $this->text($pdf, $fields['representative'], 120, 248, 189, 'representative');
        $this->text($pdf, $fields['residential-address'], 75, 275, 279, 'residential-address');
        $this->text($pdf, $fields['business-name'], 342, 328, 194, 'business-name');
        $this->text($pdf, $address, 280, 354, 255, 'business-address');
        $this->text($pdf, $addressContinuation, 75, 380, 327, 'business-address');
        $this->text($pdf, 'DEALER', 312, 406, 224, 'classification');
        $this->text($pdf, $fields['representative'], 358, 739, 159, 'representative');

        return $pdf->Output('S');
    }

    private function addPage(Fpdi $pdf, int $page): void
    {
        $template = $pdf->importPage($page);
        $pdf->AddPage('P', [612, 1008]);
        $pdf->useTemplate($template);
    }

    private function businessAddressLines(Fpdi $pdf, string $address): array
    {
        $pdf->SetFont('DejaVu', '', 8);
        $first = [];
        $words = explode(' ', $this->singleLine($address));
        while ($words && $pdf->GetStringWidth(implode(' ', [...$first, $words[0]])) <= 255) {
            $first[] = array_shift($words);
        }

        return [implode(' ', $first), implode(' ', $words)];
    }

    private function text(Fpdi $pdf, string $value, float $x, float $y, float $width, string $field): void
    {
        $value = $this->singleLine($value);
        if ($value === '') {
            return;
        }

        $pdf->SetFont('DejaVu', '', 10);
        $measured = $pdf->GetStringWidth($value);
        if ($measured > $width) {
            $size = floor(100 * $width / $measured) / 10;
            if ($size < 8) {
                throw ValidationException::withMessages([
                    'fields.'.$field => 'Shorten the '.$field.' so it fits on the printed form.',
                ]);
            }
            $pdf->SetFontSize($size);
        }
        $left = $x + ($width - $pdf->GetStringWidth($value)) / 2;
        $pdf->Text($left, $y, $value);
    }

    private function singleLine(string $value): string
    {
        return trim(preg_replace('/[\s\p{Cc}]+/u', ' ', $value) ?? '');
    }
}

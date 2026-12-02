<?php

namespace App\Services\PermitsLicenses;

use App\Models\BusinessPermitApplication;
use App\Models\Site;
use App\Models\SitePermit;
use Illuminate\Support\Str;

/**
 * Verbatim lease-reference vs. printed-permit address comparator (SPEC-001 §4, SPEC-003).
 *
 * Preserves both addresses exactly as entered and classifies discrepancies into:
 * - matched (nonblocking)
 * - spacing_notice (nonblocking notice — whitespace-only difference)
 * - postal_code_warning (nonblocking warning — 4-digit postal code omitted on one side only)
 * - material_mismatch (blocking pending review — conflicting postal code or differing street/unit/barangay/city)
 */
class PermitAddressComparator
{
    /** The caller holds the site lock for the duration of the transaction. */
    public function recheckSite(Site $site): void
    {
        $checked = $site->currentPermits()->whereIn('permit_type', SitePermit::ADDRESS_CHECKED_TYPES)
            ->lockForUpdate()->get();
        $issued = $site->businessPermitApplications()->where('status', BusinessPermitApplication::STATUS_ISSUED)
            ->lockForUpdate()->get();

        foreach ($checked->toBase()->concat($issued) as $permit) {
            if (filled($permit->printed_address) && $permit->compared_reference_address !== $site->lease_reference_address) {
                $permit->update($this->recheckAttributes($site->lease_reference_address, $permit->printed_address));
            }
        }
    }

    public function recheckAttributes(?string $reference, ?string $printed): array
    {
        $comparison = $this->compare($reference, $printed);

        return [
            'compared_reference_address' => $reference,
            'address_check_status' => $comparison['status'],
            'address_check_message' => $comparison['message'],
            'address_reviewed_by' => null,
            'address_reviewed_at' => null,
            'address_review_reason' => null,
        ];
    }

    /**
     * @return array{
     *     status: string,
     *     blocking: bool,
     *     message: string,
     *     reference_address: string,
     *     printed_address: string
     * }
     */
    public function compare(?string $leaseReferenceAddress, ?string $printedAddress): array
    {
        $rawReference = (string) ($leaseReferenceAddress ?? '');
        $rawPrinted = (string) ($printedAddress ?? '');

        if (trim($rawReference) === '') {
            return [
                'status' => SitePermit::ADDRESS_MATERIAL_MISMATCH,
                'blocking' => true,
                'message' => 'Lease reference address is missing on the site record. Update the site lease address or confirm same site with a recorded reason.',
                'reference_address' => $rawReference,
                'printed_address' => $rawPrinted,
            ];
        }

        if (trim($rawPrinted) === '') {
            return [
                'status' => SitePermit::ADDRESS_MATERIAL_MISMATCH,
                'blocking' => true,
                'message' => 'Printed address on the uploaded permit is blank.',
                'reference_address' => $rawReference,
                'printed_address' => $rawPrinted,
            ];
        }

        // 1. Exact case-insensitive match (verbatim)
        if (Str::lower($rawReference) === Str::lower($rawPrinted)) {
            return [
                'status' => SitePermit::ADDRESS_MATCHED,
                'blocking' => false,
                'message' => 'Printed permit address matches the lease reference address.',
                'reference_address' => $rawReference,
                'printed_address' => $rawPrinted,
            ];
        }

        // 2. Spacing-only difference (nonblocking notice)
        if ($this->stripWhitespace($rawReference) === $this->stripWhitespace($rawPrinted)) {
            return [
                'status' => SitePermit::ADDRESS_SPACING_NOTICE,
                'blocking' => false,
                'message' => 'Notice: Only spacing differs between the printed permit address and the lease reference address.',
                'reference_address' => $rawReference,
                'printed_address' => $rawPrinted,
            ];
        }

        // 3. Extract trailing 4-digit Philippine postal codes
        [$refCore, $refZip] = $this->splitTrailingPostalCode($rawReference);
        [$printedCore, $printedZip] = $this->splitTrailingPostalCode($rawPrinted);

        if ($refZip !== null && $printedZip !== null && $refZip !== $printedZip) {
            return [
                'status' => SitePermit::ADDRESS_MATERIAL_MISMATCH,
                'blocking' => true,
                'message' => "Material discrepancy: conflicting postal codes ({$refZip} vs {$printedZip}). Confirm same site with a reason or upload a corrected permit.",
                'reference_address' => $rawReference,
                'printed_address' => $rawPrinted,
            ];
        }

        $oneZipOmitted = ($refZip !== null) !== ($printedZip !== null);
        if ($oneZipOmitted && $this->normalizeCoreForPostalComparison($refCore) === $this->normalizeCoreForPostalComparison($printedCore)) {
            $presentZip = $refZip ?? $printedZip;
            $missingSide = $printedZip === null ? 'permit address' : 'lease reference address';

            return [
                'status' => SitePermit::ADDRESS_POSTAL_CODE_WARNING,
                'blocking' => false,
                'message' => "Warning: Postal code ({$presentZip}) is omitted from the {$missingSide}, while the rest of the address matches.",
                'reference_address' => $rawReference,
                'printed_address' => $rawPrinted,
            ];
        }

        // 4. Material difference (street number, street, unit, barangay, city, etc.)
        return [
            'status' => SitePermit::ADDRESS_MATERIAL_MISMATCH,
            'blocking' => true,
            'message' => 'Material address discrepancy detected against the lease reference address. Item remains Pending until confirmed as the same site with a reason or replaced with a corrected upload.',
            'reference_address' => $rawReference,
            'printed_address' => $rawPrinted,
        ];
    }

    private function stripWhitespace(string $value): string
    {
        return (string) preg_replace('/\s+/u', '', Str::lower($value));
    }

    /**
     * Separate a trailing 4-digit postal code (without touching leading street numbers).
     *
     * @return array{0: string, 1: ?string}
     */
    private function splitTrailingPostalCode(string $address): array
    {
        $trimmed = trim($address);

        if (preg_match('/^(.*?\S)(?:[,\s]+(?:zip(?:\s*code)?|postal(?:\s*code)?)?[:\s-]*)(\d{4})\s*$/iu', $trimmed, $matches)) {
            $core = rtrim($matches[1], " \t\n\r\0\x0B,;-");

            if ($core !== '') {
                return [$core, $matches[2]];
            }
        }

        return [$trimmed, null];
    }

    private function normalizeCoreForPostalComparison(string $core): string
    {
        $trimmed = rtrim(trim($core), " \t\n\r\0\x0B,;-");

        return $this->stripWhitespace($trimmed);
    }
}

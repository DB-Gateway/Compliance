<?php

namespace App\Models;

use App\Support\ChecklistValidity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

class LtoDraftItem extends Model
{
    public const REFERENCE = 'LTO-2026-0042'; // Standalone drafts created before the DND handoff.

    public const RENEWAL_PREFIX = 'RENEWAL:';

    public const ACCREDITATION_KEY = 'lto_accreditation';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'fields' => 'array',
            'files' => 'array',
            'document_history' => 'array',
            'permit_evidence' => 'array',
            'version' => 'integer',
            'renewal_cycle' => 'integer',
        ];
    }

    public static function renewalReference(string $siteReference): string
    {
        return self::RENEWAL_PREFIX.strtoupper($siteReference);
    }

    /** @return list<string> */
    public function uploadPaths(): array
    {
        return array_values(array_filter([
            ...array_column($this->files ?? [], 'path'),
            ...array_column($this->permit_evidence ?? [], 'path'),
        ], 'is_string'));
    }

    public static function sections(): array
    {
        $documents = collect([
            [
                'key' => 'secretary_certificate',
                'label' => "Secretary's Certificate (Notarized)",
                'hint' => 'PDF, JPG or PNG · max 10 MB',
            ],
            [
                'key' => 'corporate_secretary_ids',
                'label' => 'Corporate Secretary IDs',
                'hint' => 'Valid government IDs · PDF, JPG or PNG',
            ],
            [
                'key' => 'authorized_signatory_ids',
                'label' => 'Authorized Signatory IDs',
                'hint' => 'IDs of signatory on application form · PDF, JPG or PNG',
            ],
            [
                'key' => 'business_permit_ctc',
                'label' => 'Business Permit CTC',
                'hint' => 'Certified True Copy · PDF, JPG or PNG',
            ],
            [
                'key' => 'business_permit_receipt',
                'label' => 'Business Permit Receipt',
                'hint' => 'Official Receipt · PDF, JPG or PNG',
            ],
            [
                'key' => 'invoice',
                'label' => 'Invoice',
                'hint' => 'Blank invoice PDF · PDF, JPG or PNG',
            ],
            [
                'key' => 'inspection_certificate',
                'label' => 'Inspection Certificate',
                'hint' => 'PDF, JPG or PNG · max 10 MB',
            ],
        ])->keyBy('key');
        $requiredPhotos = [
            [
                'key' => 'lto_tarpaulin',
                'label' => 'LTO Process Flow Tarpaulin',
                'hint' => 'LTO layout · JPG or PNG',
            ],
            [
                'key' => 'glass_door',
                'label' => 'Glass Door Signage',
                'hint' => 'Company name, complete address & operating hours · JPG or PNG',
            ],
            [
                'key' => 'facade',
                'label' => 'Front Showroom Facade',
                'hint' => 'Company name, brand logo & address · JPG or PNG',
            ],
        ];

        return [
            'mairdoe' => ['title' => 'MAIRDOE Account', 'icon' => 'user-round', 'items' => [
                ['key' => 'confirmation', 'label' => 'MAIRDOE Account Confirmation'],
            ]],
            'application-form' => ['title' => 'Application Form', 'icon' => 'file-text', 'items' => [
                ['key' => 'signed-form', 'label' => 'Signed Application Form', 'hint' => 'PDF, JPG or PNG'],
            ]],
            'documents-ids' => ['title' => 'Documents & IDs', 'icon' => 'file-text',
                'items' => $documents->only(['secretary_certificate', 'corporate_secretary_ids', 'authorized_signatory_ids', 'invoice', 'inspection_certificate'])],
            'business-permit' => ['title' => 'Business Permit', 'icon' => 'scroll-text',
                'items' => $documents->only(['business_permit_ctc', 'business_permit_receipt'])],
            'photos' => ['title' => 'Photos', 'icon' => 'camera', 'items' => [
                ['key' => 'showroom', 'label' => 'Showroom with display units', 'hint' => 'Showroom angles · JPG or PNG'],
                ...$requiredPhotos,
            ]],
        ];
    }

    public static function renewalSections(): array
    {
        $sections = self::sections();

        return [
            'renewal-form' => [
                'title' => 'Renewal Application Form',
                'icon' => 'file-text',
                'items' => [
                    ['key' => 'renewal-signed-form', 'label' => 'Signed Renewal Form', 'hint' => 'PDF, JPG or PNG'],
                ],
            ],
            'secretary-certificate' => [
                'title' => 'Secretary’s Certificate & IDs', 'icon' => 'users',
                'items' => $sections['documents-ids']['items']->only(['secretary_certificate', 'corporate_secretary_ids', 'authorized_signatory_ids']),
            ],
            'business-permit' => $sections['business-permit'],
            'unsold-units' => [
                'title' => 'Unsold Units (Inventory)',
                'icon' => 'clipboard-list',
                'items' => [
                    [
                        'key' => 'unsold_units',
                        'label' => 'Signed Unsold-Unit Document',
                    ],
                ],
            ],
        ];
    }

    public const FIELDS = [
        'confirmation' => [
            'account-number' => ['MAIRDOE account number', 'required|string|max:120', 'text'],
            'created-date' => ['Date Created', 'nullable|date_format:Y-m-d', 'date'],
        ],
        'signed-form' => [
            'date' => ['Date', 'required|date_format:Y-m-d', 'date'],
            'business-name' => ['Business Name', 'required|string|max:255', 'text'],
            'business-address' => ['Business Address', 'required|string|max:1000', 'text'],
            'contact-number' => ['Contact Number', 'required|string|max:50', 'tel'],
            'email' => ['Email Address', 'required|email|max:255', 'email'],
            'representative' => ['Authorized Representative', 'required|string|max:255', 'text'],
            'designation' => ['Designation', 'required|string|max:255', 'text'],
            'residential-address' => ['Residential Address', 'nullable|string|max:300', 'text'],
        ],
        'renewal-signed-form' => [
            'prior-accreditation-number' => ['Prior Accreditation Number', 'nullable|string|max:120', 'text'],
            'prior-expiry-date' => ['Prior Expiry Date', 'nullable|date_format:Y-m-d', 'date'],
            'date' => ['Date', 'required|date_format:Y-m-d', 'date'],
            'business-name' => ['Business Name', 'required|string|max:255', 'text'],
            'business-address' => ['Business Address', 'required|string|max:1000', 'text'],
            'contact-number' => ['Contact Number', 'required|string|max:50', 'tel'],
            'email' => ['Email Address', 'required|email|max:255', 'email'],
            'representative' => ['Authorized Representative', 'required|string|max:255', 'text'],
            'designation' => ['Designation', 'required|string|max:255', 'text'],
            'residential-address' => ['Residential Address', 'nullable|string|max:300', 'text'],
        ],
        self::ACCREDITATION_KEY => [
            'accreditation-number' => ['LTO Accreditation Number', 'required|string|max:120', 'text'],
            'validity-date' => ['Validity Date', 'required|date_format:Y-m-d', 'date'],
        ],
    ];

    public static function allowsUpload(string $item): bool
    {
        return $item !== 'confirmation';
    }

    public static function fieldRules(string $item, bool $forPrint = false): array
    {
        $fields = collect(self::FIELDS[$item] ?? [])->map(fn ($field) => $field[1])->all();
        if ($forPrint && in_array($item, ['signed-form', 'renewal-signed-form'], true)) {
            $fields['residential-address'] = 'required|string|max:300';
        }
        $rules = ['fields' => $fields ? 'required|array:'.implode(',', array_keys($fields)) : 'prohibited'];
        foreach ($fields as $name => $rule) {
            $rules['fields.'.$name] = $rule;
        }
        return $rules;
    }

    public static function capitalizeFormFields(array $fields): array
    {
        foreach ($fields as $name => $value) {
            if (is_string($value) && ! in_array($name, ['email', 'date', 'prior-expiry-date'], true)) {
                $fields[$name] = mb_strtoupper($value, 'UTF-8');
            }
        }

        return $fields;
    }

    public function hasRequiredEvidence(): bool
    {
        if (! self::allowsUpload($this->item_key)) {
            return true;
        }

        foreach ($this->files ?? [] as $file) {
            if (self::fileIsAvailable($file)) {
                return true;
            }
        }

        return false;
    }

    private static function fileIsAvailable(array $file): bool
    {
        return filled($file['path'] ?? null) && Storage::disk('local')->fileExists($file['path']);
    }

    public function presentation(?callable $urlResolver = null, bool $includeUnavailable = false): array
    {
        $files = [];
        $missing = 0;
        foreach ($this->files ?? [] as $index => $file) {
            if (! $includeUnavailable && ! self::fileIsAvailable($file)) {
                $missing++;

                continue;
            }

            $files[] = [
                'index' => $index,
                'name' => $file['name'],
                'uploaded_at' => $file['uploaded_at'] ?? ($includeUnavailable ? null : \Illuminate\Support\Carbon::createFromTimestamp(Storage::disk('local')->lastModified($file['path']))->toIso8601String()),
                'url' => $urlResolver
                    ? $urlResolver($index)
                    : route('sales-support.applications.file', [
                        $this->item_key, $index, 'version' => $this->version,
                        ...($this->reference === self::REFERENCE ? [] : ['dealer' => $this->reference]),
                    ]),
            ];
        }

        $presentation = ['version' => $this->version, 'fields' => $this->fields, 'files' => $files];
        if ($missing > 0) {
            $presentation['missing_files'] = $missing;
        }
        if ($this->item_key === self::ACCREDITATION_KEY) {
            $date = $files === [] ? null : ($this->fields['validity-date'] ?? null);
            $today = today(config('compliance.sla.timezone'));
            $presentation['validity'] = ChecklistValidity::describe(
                $date ?: null,
                $today,
                noticeThrough: $today->copy()->addDays(LtoAccreditation::RENEWAL_NOTICE_DAYS),
            );
            if (! str_starts_with($this->reference, self::RENEWAL_PREFIX)) {
                $presentation['document_history'] = array_map(static function (array $entry) use ($today): array {
                    $expiry = filled($entry['validity_date'] ?? null)
                        ? Carbon::parse($entry['validity_date'], $today->timezone)
                        : null;

                    return [
                        ...$entry,
                        'status' => $expiry?->lt($today) ? 'Expired' : 'Superseded',
                        'validity_label' => $expiry?->format('M j, Y') ?? '—',
                    ];
                }, $this->document_history ?? []);
            }
        }

        return $presentation;
    }
}

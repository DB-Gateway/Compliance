<?php

namespace App\Services\Dnd;

use Illuminate\Validation\ValidationException;

final class ComplianceReportAggregator
{
    /** @var list<string> */
    public const FORBIDDEN_KEYS = ['lessor', 'permitCompliance', 'document'];

    /**
     * Canonical default option sets per dimension (always included in matrix columns
     * in canonical order, merged with any additional values found in live records).
     *
     * @var array<string, list<string>>
     */
    public const DEFAULT_DIMENSION_OPTIONS = [
        'dealerStatus' => ['Active', 'Closed'],
        'facilityClass' => ['3S', '2S', '1S', 'Mall Inline', 'Car Display only', 'Service only', 'Stock Yard'],
        'facilityType' => ['Main Facility', 'Satellite', 'Stock Yard'],
        'ownership' => ['Leased', 'Owned'],
        'leaseStatus' => ['Active', 'Expiring', 'Expired', 'Not available'],
        'applicationStatus' => ['Pending', 'Completed'],
        'currentStage' => ['Dealer Information', 'Dealer Documents', 'Lease Documents', 'Site Details', 'Project Plan'],
        'region' => [
            'NCR District 1', 'NCR District 2', 'NCR District 3', 'NCR District 4',
            'North Luzon', 'South Luzon', 'Visayas', 'North Mindanao', 'South Mindanao',
        ],
        'facilityHub' => ['Standalone'],
        'renewalIntent' => ['Renew Lease', 'Extend Lease', 'End Lease'],
        'expiryWindow' => ['Expired', '≤ 3 mos', '≤ 6 mos', '≤ 12 mos', '> 12 mos'],
        'leaseTermBand' => ['< 1 yr', '1–3 yrs', '3–5 yrs', '5+ yrs'],
    ];

    /** @var list<string> */
    public const BASE_DIMENSION_FIELDS = [
        'dealer', 'company', 'region', 'city', 'facilityClass', 'facilityType',
        'facilityHub', 'ownership', 'leaseStatus', 'applicationStatus', 'currentStage',
    ];

    /** @var list<string> */
    public const BASE_COL_FIELDS = [
        'none', 'leaseStatus', 'ownership', 'applicationStatus', 'currentStage',
        'facilityClass', 'facilityType', 'facilityHub', 'region', 'company',
    ];

    /** @var list<string> */
    public const MATRIX_VALUES = ['count', 'lease_count', 'checkmark', 'sum_rent', 'cumulative_lease', 'avg_rent', 'avg_validity'];

    /** @var list<string> */
    public const BAR_METRICS = ['count', 'lease_count', 'sum_rent', 'cumulative_lease', 'avg_rent', 'avg_validity'];

    /** @var list<string> */
    public const BAR_ORIENTATIONS = ['horizontal', 'vertical'];

    /** @var list<string> */
    public const BAR_SORT_BY = ['value', 'category'];

    /** @var list<string> */
    public const BAR_SORT_DIR = ['asc', 'desc'];

    /** @var list<string> */
    public const BAR_LIMITS = ['all', 'top_5', 'top_10', 'bottom_10'];

    /** @var list<string> */
    public const BASE_TABULAR_GROUP_BY = [
        'none', 'region', 'company', 'facilityClass', 'facilityType', 'facilityHub',
        'ownership', 'leaseStatus', 'applicationStatus', 'currentStage',
    ];

    /** @var list<string> */
    public const BASE_TABULAR_COLUMNS = [
        'dealer', 'company', 'region', 'city', 'facilityClass', 'facilityType',
        'facilityHub', 'ownership', 'applicationStatus', 'currentStage', 'leaseStatus',
        'renewalIntent', 'expiryWindow', 'leaseTermBand', 'monthlyRent', 'leaseExpiry',
        'remainingValidityDays',
    ];

    /** @var list<string> */
    public const BASE_TABULAR_SORT_BY = [
        'dealer', 'company', 'region', 'city', 'facilityClass', 'facilityType',
        'ownership', 'leaseStatus', 'applicationStatus', 'currentStage',
        'monthlyRent', 'leaseExpiry', 'remainingValidityDays',
    ];

    /** @var list<string> */
    public const BASE_FILTER_FIELDS = [
        'company', 'dealer', 'region', 'city', 'facilityHub', 'facilityClass',
        'facilityType', 'ownership', 'applicationStatus', 'currentStage',
        'leaseStatus', 'renewalIntent', 'expiryWindow', 'leaseTermBand',
        'sharedLease', 'preTerminated',
    ];

    /** @var list<string> */
    public const FILTER_OPERATORS = ['is_any', 'is_none'];

    /** @var list<string> */
    public const FILTER_LOGIC = ['AND', 'OR'];

    /** @var array<string, string> */
    public const FIELD_LABELS = [
        'dealer' => 'Dealer Name',
        'company' => 'Company',
        'region' => 'Region',
        'city' => 'City',
        'facilityClass' => 'Facility Class',
        'facilityType' => 'Facility Type',
        'facilityHub' => 'Facility Hub',
        'ownership' => 'Ownership',
        'dealerStatus' => 'Dealer Status',
        'applicationStatus' => 'Application Status',
        'currentStage' => 'Current Stage',
        'leaseStatus' => 'Lease Status',
        'renewalIntent' => 'Renewal Intent',
        'expiryWindow' => 'Expiry Window',
        'leaseTermBand' => 'Lease Term Band',
        'sharedLease' => 'Shared Lease',
        'preTerminated' => 'Pre-terminated',
        'monthlyRent' => 'Monthly Rent',
        'leaseExpiry' => 'Lease Expiry',
        'remainingValidityDays' => 'Remaining Validity (Days)',
        'none' => 'None',
    ];

    public function isDealerStatusEnabled(?bool $override = null): bool
    {
        return $override ?? (bool) config('compliance.features.dealer_operational_status', false);
    }

    /**
     * @return array<string, list<string>>
     */
    public function allowLists(?bool $dealerStatusEnabled = null): array
    {
        $withDealerStatus = $this->isDealerStatusEnabled($dealerStatusEnabled);
        $extra = $withDealerStatus ? ['dealerStatus'] : [];

        return [
            'matrixRowFields' => [...self::BASE_DIMENSION_FIELDS, ...$extra],
            'matrixColFields' => [...self::BASE_COL_FIELDS, ...$extra],
            'matrixValues' => self::MATRIX_VALUES,
            'barCategories' => [...self::BASE_DIMENSION_FIELDS, ...$extra],
            'barMetrics' => self::BAR_METRICS,
            'barOrientations' => self::BAR_ORIENTATIONS,
            'barSortBy' => self::BAR_SORT_BY,
            'barSortDir' => self::BAR_SORT_DIR,
            'barLimits' => self::BAR_LIMITS,
            'tabularGroupBy' => [...self::BASE_TABULAR_GROUP_BY, ...$extra],
            'tabularColumns' => [...self::BASE_TABULAR_COLUMNS, ...$extra],
            'tabularSortBy' => [...self::BASE_TABULAR_SORT_BY, ...$extra],
            'filterFields' => [...self::BASE_FILTER_FIELDS, ...$extra],
            'filterOperators' => self::FILTER_OPERATORS,
            'filterLogic' => self::FILTER_LOGIC,
        ];
    }

    /**
     * Validate a report/preset/bulk-pack config strictly (throws 422 ValidationException on invalid/forbidden input).
     *
     * @param  array<string, mixed>  $config
     * @return array<string, mixed>
     */
    public function validateConfig(array $config, bool $requireSections = true, ?bool $dealerStatusEnabled = null): array
    {
        $this->rejectForbiddenKeys($config, 'config');
        $lists = $this->allowLists($dealerStatusEnabled);

        if (isset($config['globalFilterLogic']) && ! in_array($config['globalFilterLogic'], self::FILTER_LOGIC, true)) {
            throw ValidationException::withMessages(['config.globalFilterLogic' => ['Invalid global filter logic.']]);
        }

        if (isset($config['globalFilters'])) {
            if (! is_array($config['globalFilters'])) {
                throw ValidationException::withMessages(['config.globalFilters' => ['Global filters must be an array.']]);
            }
            $this->validateFilters($config['globalFilters'], $lists['filterFields'], 'config.globalFilters');
        }

        $sections = $config['sections'] ?? [];
        if (! is_array($sections)) {
            throw ValidationException::withMessages(['config.sections' => ['Sections must be an array.']]);
        }

        if ($requireSections && count($sections) === 0) {
            throw ValidationException::withMessages(['config.sections' => ['At least one section is required.']]);
        }

        foreach ($sections as $index => $section) {
            if (! is_array($section)) {
                throw ValidationException::withMessages(["config.sections.{$index}" => ['Section must be an object.']]);
            }

            $prefix = "config.sections.{$index}";
            $viewType = $section['viewType'] ?? null;
            if (! in_array($viewType, ['matrix', 'tabular', 'bar'], true)) {
                throw ValidationException::withMessages(["{$prefix}.viewType" => ['Invalid section view type.']]);
            }

            if (isset($section['filterLogic']) && ! in_array($section['filterLogic'], self::FILTER_LOGIC, true)) {
                throw ValidationException::withMessages(["{$prefix}.filterLogic" => ['Invalid section filter logic.']]);
            }

            if (isset($section['filters'])) {
                if (! is_array($section['filters'])) {
                    throw ValidationException::withMessages(["{$prefix}.filters" => ['Section filters must be an array.']]);
                }
                $this->validateFilters($section['filters'], $lists['filterFields'], "{$prefix}.filters");
            }

            if ($viewType === 'matrix') {
                $rowField = $section['rowField'] ?? 'region';
                $colField = $section['colField'] ?? 'none';
                $matrixValue = $section['matrixValue'] ?? 'count';

                if (! in_array($rowField, $lists['matrixRowFields'], true)) {
                    throw ValidationException::withMessages(["{$prefix}.rowField" => ['Invalid matrix row field.']]);
                }
                if (! in_array($colField, $lists['matrixColFields'], true)) {
                    throw ValidationException::withMessages(["{$prefix}.colField" => ['Invalid matrix column field.']]);
                }
                if (! in_array($matrixValue, $lists['matrixValues'], true)) {
                    throw ValidationException::withMessages(["{$prefix}.matrixValue" => ['Invalid matrix metric.']]);
                }
                if ($matrixValue === 'checkmark' && $rowField !== 'dealer') {
                    throw ValidationException::withMessages(["{$prefix}.matrixValue" => ['Checkmark metric is only valid when row field is dealer.']]);
                }
            } elseif ($viewType === 'bar') {
                $checks = [
                    'barCategory' => [$section['barCategory'] ?? 'region', $lists['barCategories'], 'Invalid bar category.'],
                    'barMetric' => [$section['barMetric'] ?? 'count', $lists['barMetrics'], 'Invalid bar metric.'],
                    'barOrientation' => [$section['barOrientation'] ?? 'horizontal', $lists['barOrientations'], 'Invalid bar orientation.'],
                    'barSortBy' => [$section['barSortBy'] ?? 'value', $lists['barSortBy'], 'Invalid bar sort field.'],
                    'barSortDir' => [$section['barSortDir'] ?? 'desc', $lists['barSortDir'], 'Invalid bar sort direction.'],
                    'barLimit' => [$section['barLimit'] ?? 'all', $lists['barLimits'], 'Invalid bar limit.'],
                ];
                foreach ($checks as $key => [$val, $allowed, $message]) {
                    if (! in_array($val, $allowed, true)) {
                        throw ValidationException::withMessages(["{$prefix}.{$key}" => [$message]]);
                    }
                }
            } elseif ($viewType === 'tabular') {
                $groupBy = $section['groupBy'] ?? 'none';
                $sortBy = $section['sortBy'] ?? 'dealer';
                $sortDir = $section['sortDir'] ?? 'asc';
                $cols = $section['tabularColumns'] ?? ['dealer', 'company', 'region', 'leaseStatus'];

                if (! in_array($groupBy, $lists['tabularGroupBy'], true)) {
                    throw ValidationException::withMessages(["{$prefix}.groupBy" => ['Invalid tabular groupBy field.']]);
                }
                if (! in_array($sortBy, $lists['tabularSortBy'], true)) {
                    throw ValidationException::withMessages(["{$prefix}.sortBy" => ['Invalid tabular sortBy field.']]);
                }
                if (! in_array($sortDir, ['asc', 'desc'], true)) {
                    throw ValidationException::withMessages(["{$prefix}.sortDir" => ['Invalid tabular sortDir.']]);
                }
                if (! is_array($cols)) {
                    throw ValidationException::withMessages(["{$prefix}.tabularColumns" => ['Tabular columns must be an array.']]);
                }
                foreach ($cols as $col) {
                    if (! in_array($col, $lists['tabularColumns'], true)) {
                        throw ValidationException::withMessages(["{$prefix}.tabularColumns" => ["Invalid tabular column: {$col}."]]);
                    }
                }
                $sections[$index]['tabularColumns'] = $this->lockDealerColumn($cols);
            }
        }

        $config['sections'] = $sections;

        return $config;
    }

    /**
     * Gracefully sanitize legacy saved configs on read, returning ['config' => ..., 'warnings' => string[]].
     *
     * @param  array<string, mixed>  $config
     * @return array{config: array<string, mixed>, warnings: list<string>}
     */
    public function sanitizeConfig(array $config, ?bool $dealerStatusEnabled = null): array
    {
        $lists = $this->allowLists($dealerStatusEnabled);
        $warnings = [];

        if (isset($config['globalFilters']) && is_array($config['globalFilters'])) {
            [$config['globalFilters'], $filterWarnings] = $this->sanitizeFilters($config['globalFilters'], $lists['filterFields']);
            array_push($warnings, ...$filterWarnings);
        }

        if (! in_array($config['globalFilterLogic'] ?? 'AND', self::FILTER_LOGIC, true)) {
            $config['globalFilterLogic'] = 'AND';
        }

        $sections = is_array($config['sections'] ?? null) ? $config['sections'] : [];
        foreach ($sections as $index => $section) {
            if (! is_array($section)) {
                unset($sections[$index]);
                $warnings[] = 'Removed invalid report section.';

                continue;
            }

            if (isset($section['filters']) && is_array($section['filters'])) {
                [$section['filters'], $secWarnings] = $this->sanitizeFilters($section['filters'], $lists['filterFields']);
                array_push($warnings, ...$secWarnings);
            }

            if (! in_array($section['filterLogic'] ?? 'AND', self::FILTER_LOGIC, true)) {
                $section['filterLogic'] = 'AND';
            }

            $viewType = in_array($section['viewType'] ?? '', ['matrix', 'tabular', 'bar'], true)
                ? $section['viewType']
                : 'matrix';
            $section['viewType'] = $viewType;

            if ($viewType === 'matrix') {
                if (! in_array($section['rowField'] ?? '', $lists['matrixRowFields'], true)) {
                    $warnings[] = sprintf('Replaced unsupported matrix row field "%s" with "dealer".', (string) ($section['rowField'] ?? ''));
                    $section['rowField'] = 'dealer';
                }
                if (! in_array($section['colField'] ?? 'none', $lists['matrixColFields'], true)) {
                    $warnings[] = sprintf('Replaced unsupported matrix column field "%s" with "none".', (string) ($section['colField'] ?? ''));
                    $section['colField'] = 'none';
                }
                if (! in_array($section['matrixValue'] ?? 'count', $lists['matrixValues'], true)) {
                    $section['matrixValue'] = 'count';
                }
                if (($section['matrixValue'] ?? 'count') === 'checkmark' && $section['rowField'] !== 'dealer') {
                    $warnings[] = 'Reset checkmark metric to count because row field is not Dealer Name.';
                    $section['matrixValue'] = 'count';
                }
            } elseif ($viewType === 'bar') {
                if (! in_array($section['barCategory'] ?? '', $lists['barCategories'], true)) {
                    $warnings[] = sprintf('Replaced unsupported bar category "%s" with "region".', (string) ($section['barCategory'] ?? ''));
                    $section['barCategory'] = 'region';
                }
                if (! in_array($section['barMetric'] ?? 'count', $lists['barMetrics'], true)) {
                    $section['barMetric'] = 'count';
                }
            } elseif ($viewType === 'tabular') {
                if (! in_array($section['groupBy'] ?? 'none', $lists['tabularGroupBy'], true)) {
                    $warnings[] = sprintf('Replaced unsupported tabular group "%s" with "none".', (string) ($section['groupBy'] ?? ''));
                    $section['groupBy'] = 'none';
                }
                if (! in_array($section['sortBy'] ?? 'dealer', $lists['tabularSortBy'], true)) {
                    $warnings[] = sprintf('Replaced unsupported tabular sort "%s" with "dealer".', (string) ($section['sortBy'] ?? ''));
                    $section['sortBy'] = 'dealer';
                }
                $cols = is_array($section['tabularColumns'] ?? null) ? $section['tabularColumns'] : ['dealer'];
                $cleanCols = [];
                foreach ($cols as $col) {
                    if (in_array($col, $lists['tabularColumns'], true)) {
                        $cleanCols[] = $col;
                    } else {
                        $warnings[] = sprintf('Removed unsupported tabular column "%s".', (string) $col);
                    }
                }
                $section['tabularColumns'] = $this->lockDealerColumn($cleanCols);
            }

            $sections[$index] = $section;
        }

        $config['sections'] = array_values($sections);

        return [
            'config' => $config,
            'warnings' => array_values(array_unique($warnings)),
        ];
    }

    /**
     * Filter dataset rows using AND/OR filter rules.
     *
     * @param  list<array<string, mixed>>  $rows
     * @param  list<array<string, mixed>>  $filters
     * @return list<array<string, mixed>>
     */
    public function filterRows(array $rows, array $filters, string $logic = 'AND'): array
    {
        $activeRules = array_values(array_filter(
            $filters,
            fn ($rule) => is_array($rule) && ! empty($rule['field']) && is_array($rule['values'] ?? null) && count($rule['values']) > 0
        ));

        if ($activeRules === []) {
            return array_values($rows);
        }

        $useOr = strtoupper($logic) === 'OR';

        return array_values(array_filter($rows, function (array $row) use ($activeRules, $useOr): bool {
            foreach ($activeRules as $rule) {
                $matched = $this->matchesRule($row, $rule);
                if ($useOr && $matched) {
                    return true;
                }
                if (! $useOr && ! $matched) {
                    return false;
                }
            }

            return ! $useOr;
        }));
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  array<string, mixed>  $section
     * @return array<string, mixed>
     */
    public function aggregateMatrix(array $rows, array $section): array
    {
        $rowField = (string) ($section['rowField'] ?? 'region');
        $colField = (string) ($section['colField'] ?? 'none');
        $metric = (string) ($section['matrixValue'] ?? 'count');
        $hasCols = $colField !== 'none';

        $rowGroups = [];
        $colKeysMap = [];

        foreach ($rows as $row) {
            $rKey = $this->displayDimensionValue($row[$rowField] ?? null);
            $cKey = $hasCols ? $this->displayDimensionValue($row[$colField] ?? null) : '__total__';
            $rowGroups[$rKey][$cKey][] = $row;
            if ($hasCols) {
                $colKeysMap[$cKey] = true;
            }
        }

        $dataColKeys = array_keys($colKeysMap);
        sort($dataColKeys, SORT_NATURAL | SORT_FLAG_CASE);
        if ($hasCols && isset(self::DEFAULT_DIMENSION_OPTIONS[$colField])) {
            $defaults = self::DEFAULT_DIMENSION_OPTIONS[$colField];
            $extras = array_values(array_filter(
                $dataColKeys,
                static fn (string $key): bool => ! in_array($key, $defaults, true)
            ));
            $colKeys = [...$defaults, ...$extras];
        } else {
            $colKeys = $dataColKeys;
        }
        $dataRowKeys = array_keys($rowGroups);
        sort($dataRowKeys, SORT_NATURAL | SORT_FLAG_CASE);
        if (isset(self::DEFAULT_DIMENSION_OPTIONS[$rowField])) {
            $defaults = self::DEFAULT_DIMENSION_OPTIONS[$rowField];
            $extras = array_values(array_filter(
                $dataRowKeys,
                static fn (string $key): bool => ! in_array($key, $defaults, true)
            ));
            $orderedRowKeys = [...$defaults, ...$extras];
        } else {
            $orderedRowKeys = $dataRowKeys;
        }

        $matrixRows = [];
        foreach ($orderedRowKeys as $rKey) {
            $cols = $rowGroups[$rKey] ?? [];
            $allRowItems = [];
            $cells = [];
            foreach ($cols as $cKey => $bucket) {
                array_push($allRowItems, ...$bucket);
                if ($hasCols) {
                    $cells[$cKey] = $this->computeMetric($bucket, $metric);
                }
            }
            if ($hasCols) {
                foreach ($colKeys as $cKey) {
                    if (! array_key_exists($cKey, $cells)) {
                        $cells[$cKey] = $this->emptyMetricValue($metric);
                    }
                }
            }

            $matrixRows[] = [
                'key' => $rKey,
                'cells' => $cells,
                'total' => $this->computeMetric($allRowItems, $metric),
            ];
        }

        $colTotals = [];
        if ($hasCols) {
            foreach ($colKeys as $cKey) {
                $bucket = [];
                foreach ($rowGroups as $cols) {
                    if (isset($cols[$cKey])) {
                        array_push($bucket, ...$cols[$cKey]);
                    }
                }
                $colTotals[$cKey] = $this->computeMetric($bucket, $metric);
            }
        }

        return [
            'rowField' => $rowField,
            'colField' => $colField,
            'metric' => $metric,
            'columns' => $colKeys,
            'rows' => $matrixRows,
            'colTotals' => $colTotals,
            'grandTotal' => $this->computeMetric($rows, $metric),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  array<string, mixed>  $section
     * @return array<string, mixed>
     */
    public function aggregateBar(array $rows, array $section): array
    {
        $categoryField = (string) ($section['barCategory'] ?? 'region');
        $metric = (string) ($section['barMetric'] ?? 'count');
        $sortBy = (string) ($section['barSortBy'] ?? 'value');
        $sortDir = (string) ($section['barSortDir'] ?? 'desc');
        $limit = (string) ($section['barLimit'] ?? 'all');

        $groups = [];
        foreach ($rows as $row) {
            $key = $this->displayDimensionValue($row[$categoryField] ?? null);
            $groups[$key][] = $row;
        }

        $items = [];
        foreach ($groups as $key => $bucket) {
            $items[] = [
                'category' => $key,
                'value' => $this->computeMetric($bucket, $metric),
                'count' => count($bucket),
            ];
        }

        usort($items, function (array $a, array $b) use ($sortBy, $sortDir): int {
            $cmp = $sortBy === 'category'
                ? strnatcasecmp((string) $a['category'], (string) $b['category'])
                : (($a['value'] ?? -INF) <=> ($b['value'] ?? -INF));

            return $sortDir === 'asc' ? $cmp : -$cmp;
        });

        if ($limit === 'top_5') {
            $items = array_slice($items, 0, 5);
        } elseif ($limit === 'top_10') {
            $items = array_slice($items, 0, 10);
        } elseif ($limit === 'bottom_10') {
            $items = array_slice($items, -10);
        }

        return [
            'categoryField' => $categoryField,
            'metric' => $metric,
            'orientation' => (string) ($section['barOrientation'] ?? 'horizontal'),
            'items' => array_values($items),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  array<string, mixed>  $section
     * @return array<string, mixed>
     */
    public function aggregateTabular(array $rows, array $section): array
    {
        $columns = $this->lockDealerColumn(
            is_array($section['tabularColumns'] ?? null) ? $section['tabularColumns'] : ['dealer', 'company', 'region', 'leaseStatus']
        );
        $sortBy = (string) ($section['sortBy'] ?? 'dealer');
        $sortDir = strtolower((string) ($section['sortDir'] ?? 'asc')) === 'desc' ? 'desc' : 'asc';
        $groupBy = (string) ($section['groupBy'] ?? 'none');

        $sorted = array_values($rows);
        usort($sorted, function (array $a, array $b) use ($sortBy, $sortDir): int {
            $va = $a[$sortBy] ?? null;
            $vb = $b[$sortBy] ?? null;
            if ($va === null && $vb === null) {
                return 0;
            }
            if ($va === null) {
                return 1;
            }
            if ($vb === null) {
                return -1;
            }
            $cmp = is_numeric($va) && is_numeric($vb)
                ? ((float) $va <=> (float) $vb)
                : strnatcasecmp((string) $va, (string) $vb);

            return $sortDir === 'asc' ? $cmp : -$cmp;
        });

        $groups = [];
        if ($groupBy !== 'none') {
            $grouped = [];
            foreach ($sorted as $row) {
                $gKey = $this->displayDimensionValue($row[$groupBy] ?? null);
                $grouped[$gKey][] = $row;
            }
            ksort($grouped, SORT_NATURAL | SORT_FLAG_CASE);
            foreach ($grouped as $gKey => $bucket) {
                $groups[] = [
                    'group' => $gKey,
                    'rows' => $bucket,
                    'totals' => $this->computeTabularTotals($bucket),
                ];
            }
        }

        return [
            'columns' => $columns,
            'groupBy' => $groupBy,
            'rows' => $sorted,
            'groups' => $groups,
            'totals' => $this->computeTabularTotals($sorted),
        ];
    }

    /**
     * @param  list<string>  $columns
     * @return list<string>
     */
    public function lockDealerColumn(array $columns): array
    {
        $filtered = array_values(array_filter(
            array_unique(array_map('strval', $columns)),
            fn (string $col): bool => $col !== '' && $col !== 'dealer'
        ));

        return ['dealer', ...$filtered];
    }

    /**
     * @param  list<array<string, mixed>>  $bucket
     */
    private function computeMetric(array $bucket, string $metric): int|float|null
    {
        if ($metric === 'count') {
            return count($bucket);
        }

        if ($metric === 'checkmark') {
            return count($bucket) > 0 ? 1 : 0;
        }

        // Deduplicate by unique SiteLease::id for lease_count, sum_rent, avg_rent, avg_validity.
        $uniqueLeases = [];
        foreach ($bucket as $row) {
            $leaseId = $row['leaseId'] ?? null;
            if ($leaseId === null) {
                continue;
            }
            $uniqueLeases[(int) $leaseId] ??= $row;
        }

        if ($metric === 'lease_count') {
            return count($uniqueLeases);
        }

        if ($metric === 'cumulative_lease') {
            $cumulative = [];
            foreach ($uniqueLeases as $row) {
                if (isset($row['cumulativeRent']) && is_numeric($row['cumulativeRent'])) {
                    $cumulative[] = (float) $row['cumulativeRent'];
                }
            }

            return $cumulative === [] ? null : round(array_sum($cumulative), 2);
        }

        if ($metric === 'sum_rent' || $metric === 'avg_rent') {
            $rents = [];
            foreach ($uniqueLeases as $row) {
                if (isset($row['monthlyRent']) && is_numeric($row['monthlyRent'])) {
                    $rents[] = (float) $row['monthlyRent'];
                }
            }
            if ($rents === []) {
                return null;
            }

            $sum = (float) array_sum($rents);

            return $metric === 'sum_rent' ? $sum : round($sum / count($rents), 2);
        }

        if ($metric === 'avg_validity') {
            $days = [];
            foreach ($uniqueLeases as $row) {
                if (isset($row['remainingValidityDays']) && is_numeric($row['remainingValidityDays'])) {
                    $days[] = (float) $row['remainingValidityDays'];
                }
            }

            return $days === [] ? null : round(array_sum($days) / count($days), 1);
        }

        return count($bucket);
    }

    private function emptyMetricValue(string $metric): int|float|null
    {
        return match ($metric) {
            'count', 'lease_count', 'checkmark' => 0,
            default => null,
        };
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array{rowCount: int, uniqueLeaseCount: int, totalMonthlyRent: float|null}
     */
    private function computeTabularTotals(array $rows): array
    {
        $uniqueLeases = [];
        $rents = [];

        foreach ($rows as $row) {
            $leaseId = $row['leaseId'] ?? null;
            if ($leaseId !== null && ! isset($uniqueLeases[(int) $leaseId])) {
                $uniqueLeases[(int) $leaseId] = true;
                if (isset($row['monthlyRent']) && is_numeric($row['monthlyRent'])) {
                    $rents[] = (float) $row['monthlyRent'];
                }
            }
        }

        return [
            'rowCount' => count($rows),
            'uniqueLeaseCount' => count($uniqueLeases),
            'totalMonthlyRent' => $rents === [] ? null : (float) array_sum($rents),
        ];
    }

    private function displayDimensionValue(mixed $value): string
    {
        if ($value === null || $value === '') {
            return 'Not recorded';
        }
        if (is_bool($value)) {
            return $value ? 'Yes' : 'No';
        }

        return (string) $value;
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array<string, mixed>  $rule
     */
    private function matchesRule(array $row, array $rule): bool
    {
        $field = (string) $rule['field'];
        $operator = (string) ($rule['operator'] ?? 'is_any');
        $values = $rule['values'] ?? [];
        $raw = $row[$field] ?? null;

        if ($field === 'sharedLease' || $field === 'preTerminated') {
            $rowBool = (bool) $raw;
            $normalized = array_map(function ($val): bool {
                if (is_bool($val)) {
                    return $val;
                }

                return in_array(strtolower(trim((string) $val)), ['yes', 'true', '1'], true);
            }, $values);

            $in = in_array($rowBool, $normalized, true);

            return $operator === 'is_none' ? ! $in : $in;
        }

        $rowStr = $raw === null ? '' : (string) $raw;
        $strValues = array_map(fn ($v) => $v === null ? '' : (string) $v, $values);
        $in = in_array($rowStr, $strValues, true);

        return $operator === 'is_none' ? ! $in : $in;
    }

    private function rejectForbiddenKeys(mixed $data, string $path): void
    {
        if (is_string($data)) {
            if (in_array($data, self::FORBIDDEN_KEYS, true)) {
                throw ValidationException::withMessages([$path => ["Field \"{$data}\" is not supported in DND Reports."]]);
            }

            return;
        }

        if (! is_array($data)) {
            return;
        }

        foreach ($data as $key => $value) {
            if (is_string($key) && in_array($key, self::FORBIDDEN_KEYS, true)) {
                throw ValidationException::withMessages(["{$path}.{$key}" => ["Field \"{$key}\" is not supported in DND Reports."]]);
            }
            $this->rejectForbiddenKeys($value, "{$path}.{$key}");
        }
    }

    /**
     * @param  list<mixed>  $filters
     * @param  list<string>  $allowedFields
     */
    private function validateFilters(array $filters, array $allowedFields, string $path): void
    {
        foreach ($filters as $i => $filter) {
            if (! is_array($filter)) {
                throw ValidationException::withMessages(["{$path}.{$i}" => ['Filter rule must be an object.']]);
            }
            $field = $filter['field'] ?? null;
            $operator = $filter['operator'] ?? 'is_any';
            $values = $filter['values'] ?? null;

            if (! in_array($field, $allowedFields, true)) {
                throw ValidationException::withMessages(["{$path}.{$i}.field" => ['Invalid filter field.']]);
            }
            if (! in_array($operator, self::FILTER_OPERATORS, true)) {
                throw ValidationException::withMessages(["{$path}.{$i}.operator" => ['Invalid filter operator.']]);
            }
            if (! is_array($values)) {
                throw ValidationException::withMessages(["{$path}.{$i}.values" => ['Filter values must be an array.']]);
            }
        }
    }

    /**
     * @param  list<mixed>  $filters
     * @param  list<string>  $allowedFields
     * @return array{0: list<array<string, mixed>>, 1: list<string>}
     */
    private function sanitizeFilters(array $filters, array $allowedFields): array
    {
        $clean = [];
        $warnings = [];

        foreach ($filters as $filter) {
            if (! is_array($filter)) {
                continue;
            }
            $field = (string) ($filter['field'] ?? '');
            if (! in_array($field, $allowedFields, true)) {
                $warnings[] = sprintf('Removed unsupported filter field "%s".', $field);

                continue;
            }
            $clean[] = [
                'field' => $field,
                'operator' => in_array($filter['operator'] ?? 'is_any', self::FILTER_OPERATORS, true)
                    ? $filter['operator']
                    : 'is_any',
                'values' => is_array($filter['values'] ?? null) ? array_values($filter['values']) : [],
            ];
        }

        return [$clean, $warnings];
    }
}

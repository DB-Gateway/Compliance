// GW-CMS DND Reports Builder — Pure Aggregation Engine & Alpine.js Module
// Strictly conforms to docs/specs/012-dnd-reports.md (DND-only, zero lessor/permitCompliance/document).

export const FORBIDDEN_FIELDS = new Set(['lessor', 'permitCompliance', 'document']);

export const BOOLEAN_FILTER_FIELDS = new Set(['sharedLease', 'preTerminated']);

export const DEFAULT_DIMENSION_OPTIONS = {
    dealerStatus: ['Active', 'Closed'],
    facilityClass: ['3S', '2S', '1S', 'Mall Inline', 'Car Display only', 'Service only', 'Stock Yard'],
    facilityType: ['Main Facility', 'Satellite', 'Stock Yard'],
    ownership: ['Leased', 'Owned'],
    leaseStatus: ['Active', 'Expiring', 'Expired', 'Not available'],
    applicationStatus: ['Pending', 'Completed'],
    region: [
        'NCR District 1', 'NCR District 2', 'NCR District 3', 'NCR District 4',
        'North Luzon', 'South Luzon', 'Visayas', 'North Mindanao', 'South Mindanao',
    ],
    facilityHub: ['Standalone'],
    renewalIntent: ['Renew Lease', 'Extend Lease', 'End Lease'],
    expiryWindow: ['Expired', '≤ 3 mos', '≤ 6 mos', '≤ 12 mos', '> 12 mos'],
    leaseTermBand: ['< 1 yr', '1–3 yrs', '3–5 yrs', '5+ yrs'],
};

export const TABULAR_COLUMN_PRESETS = [
    {
        key: 'standard',
        label: 'Standard Overview',
        columns: ['dealer', 'region', 'facilityClass', 'leaseStatus', 'monthlyRent', 'leaseExpiry', 'remainingValidityDays'],
    },
    {
        key: 'financial',
        label: 'Financial & Rent',
        columns: ['dealer', 'company', 'region', 'ownership', 'leaseStatus', 'monthlyRent', 'leaseTermBand', 'leaseExpiry'],
    },
    {
        key: 'renewal',
        label: 'Renewal & Pipeline',
        columns: ['dealer', 'region', 'facilityType', 'leaseStatus', 'renewalIntent', 'expiryWindow', 'remainingValidityDays'],
    },
    {
        key: 'compact',
        label: 'Compact Directory',
        columns: ['dealer', 'region', 'city', 'facilityClass', 'leaseStatus'],
    },
];

export const BUILT_IN_REPORT_PRESETS = [
    {
        id: 'builtin-exec-overview',
        name: 'Executive Lease Overview',
        builtIn: true,
        scope: 'shared',
        config: {
            schemaVersion: 1,
            title: 'Dealer Development Report',
            globalFilterLogic: 'AND',
            globalFilters: [],
            sections: [
                {
                    id: 'sec-b1',
                    viewType: 'matrix',
                    title: 'Region vs Lease Status',
                    rowField: 'region',
                    colField: 'leaseStatus',
                    matrixValue: 'count',
                    filterLogic: 'AND',
                    filters: [],
                },
                {
                    id: 'sec-b2',
                    viewType: 'matrix',
                    title: 'Dealer vs Lease Status',
                    rowField: 'dealer',
                    colField: 'leaseStatus',
                    matrixValue: 'checkmark',
                    filterLogic: 'AND',
                    filters: [],
                },
                {
                    id: 'sec-b3',
                    viewType: 'tabular',
                    title: 'Dealer Lease Directory by Region',
                    groupBy: 'region',
                    tabularColumns: ['dealer', 'region', 'facilityClass', 'leaseStatus', 'monthlyRent', 'leaseExpiry', 'remainingValidityDays'],
                    sortBy: 'remainingValidityDays',
                    sortDir: 'asc',
                    showTotals: true,
                    filterLogic: 'AND',
                    filters: [],
                },
                {
                    id: 'sec-b4',
                    viewType: 'bar',
                    title: 'Current Monthly Rent by Region',
                    barCategory: 'region',
                    barMetric: 'sum_rent',
                    barOrientation: 'horizontal',
                    barSortBy: 'value',
                    barSortDir: 'desc',
                    barLimit: 'all',
                    filterLogic: 'AND',
                    filters: [{ field: 'ownership', operator: 'is_any', values: ['Leased'] }],
                },
            ],
        },
    },
    {
        id: 'builtin-renewal-watch',
        name: 'Expiring Leases Watchlist',
        builtIn: true,
        scope: 'shared',
        config: {
            schemaVersion: 1,
            title: 'Expiring Leases Watchlist',
            globalFilterLogic: 'AND',
            globalFilters: [
                { field: 'ownership', operator: 'is_any', values: ['Leased'] },
                { field: 'leaseStatus', operator: 'is_any', values: ['Expiring', 'Expired'] },
            ],
            sections: [
                {
                    id: 'sec-rw1',
                    viewType: 'tabular',
                    title: 'Priority Expiring & Expired Leases',
                    groupBy: 'leaseStatus',
                    tabularColumns: ['dealer', 'region', 'facilityClass', 'leaseStatus', 'renewalIntent', 'expiryWindow', 'monthlyRent', 'remainingValidityDays'],
                    sortBy: 'remainingValidityDays',
                    sortDir: 'asc',
                    showTotals: true,
                    filterLogic: 'AND',
                    filters: [],
                },
                {
                    id: 'sec-rw2',
                    viewType: 'bar',
                    title: 'At-Risk Rent by Region',
                    barCategory: 'region',
                    barMetric: 'sum_rent',
                    barOrientation: 'horizontal',
                    barSortBy: 'value',
                    barSortDir: 'desc',
                    barLimit: 'all',
                    filterLogic: 'AND',
                    filters: [],
                },
            ],
        },
    },
    {
        id: 'builtin-network-profile',
        name: 'Network Facility Profile',
        builtIn: true,
        scope: 'shared',
        config: {
            schemaVersion: 1,
            title: 'Network Facility Profile',
            globalFilterLogic: 'AND',
            globalFilters: [],
            sections: [
                {
                    id: 'sec-np1',
                    viewType: 'matrix',
                    title: 'Region × Facility Class',
                    rowField: 'region',
                    colField: 'facilityClass',
                    matrixValue: 'count',
                    filterLogic: 'AND',
                    filters: [],
                },
                {
                    id: 'sec-np2',
                    viewType: 'matrix',
                    title: 'Region × Facility Type',
                    rowField: 'region',
                    colField: 'facilityType',
                    matrixValue: 'count',
                    filterLogic: 'AND',
                    filters: [],
                },
                {
                    id: 'sec-np3',
                    viewType: 'bar',
                    title: 'Dealers by Facility Class',
                    barCategory: 'facilityClass',
                    barMetric: 'count',
                    barOrientation: 'vertical',
                    barSortBy: 'value',
                    barSortDir: 'desc',
                    barLimit: 'all',
                    filterLogic: 'AND',
                    filters: [],
                },
            ],
        },
    },
];

export const BUILT_IN_BULK_PACKS = [
    {
        id: 'pack-region-suite',
        name: 'Regional Breakdown Suite',
        items: [
            { viewType: 'matrix', rowField: 'region', colField: 'leaseStatus', matrixValue: 'count' },
            { viewType: 'matrix', rowField: 'region', colField: 'facilityClass', matrixValue: 'count' },
            { viewType: 'matrix', rowField: 'region', colField: 'ownership', matrixValue: 'count' },
            { viewType: 'bar', barCategory: 'region', barMetric: 'sum_rent', barOrientation: 'horizontal' },
        ],
    },
    {
        id: 'pack-facility-mix',
        name: 'Facility Mix Pack',
        items: [
            { viewType: 'matrix', rowField: 'region', colField: 'facilityType', matrixValue: 'count' },
            { viewType: 'matrix', rowField: 'facilityClass', colField: 'ownership', matrixValue: 'count' },
            { viewType: 'bar', barCategory: 'facilityClass', barMetric: 'count', barOrientation: 'vertical' },
        ],
    },
    {
        id: 'pack-lease-audit',
        name: 'Lease Financial Pack',
        items: [
            { viewType: 'tabular', groupBy: 'leaseStatus', columnPreset: 'financial', showTotals: true },
            { viewType: 'bar', barCategory: 'company', barMetric: 'sum_rent', barOrientation: 'horizontal' },
            { viewType: 'bar', barCategory: 'region', barMetric: 'avg_validity', barOrientation: 'horizontal' },
        ],
    },
];

export function slugifyFilename(value) {
    return String(value || 'dnd-report')
        .toLowerCase()
        .replace(/[^a-z0-9]+/g, '-')
        .replace(/^-+|-+$/g, '')
        .slice(0, 80) || 'dnd-report';
}

const MATRIX_ROW_FIELDS_BASE = [
    'dealer',
    'company',
    'region',
    'city',
    'facilityClass',
    'facilityType',
    'facilityHub',
    'ownership',
    'leaseStatus',
    'applicationStatus',
];

const MATRIX_COL_FIELDS_BASE = [
    'none',
    'leaseStatus',
    'ownership',
    'applicationStatus',
    'facilityClass',
    'facilityType',
    'facilityHub',
    'region',
    'company',
];

const TABULAR_GROUP_FIELDS_BASE = [
    'none',
    'region',
    'company',
    'facilityClass',
    'facilityType',
    'facilityHub',
    'ownership',
    'leaseStatus',
    'applicationStatus',
];

const TABULAR_COLUMN_FIELDS_BASE = [
    'dealer',
    'company',
    'region',
    'city',
    'facilityClass',
    'facilityType',
    'facilityHub',
    'ownership',
    'applicationStatus',
    'leaseStatus',
    'renewalIntent',
    'expiryWindow',
    'leaseTermBand',
    'monthlyRent',
    'leaseExpiry',
    'remainingValidityDays',
];

const TABULAR_SORT_FIELDS_BASE = [
    'dealer',
    'company',
    'region',
    'city',
    'facilityClass',
    'facilityType',
    'ownership',
    'leaseStatus',
    'applicationStatus',
    'monthlyRent',
    'leaseExpiry',
    'remainingValidityDays',
];

const FILTER_FIELDS_BASE = [
    'company',
    'dealer',
    'region',
    'city',
    'facilityHub',
    'facilityClass',
    'facilityType',
    'ownership',
    'applicationStatus',
    'leaseStatus',
    'renewalIntent',
    'expiryWindow',
    'leaseTermBand',
    'sharedLease',
    'preTerminated',
];

export const FIELD_LABELS = {
    none: 'None',
    dealer: 'Dealer Name',
    company: 'Company',
    region: 'Region',
    city: 'City / Municipality',
    facilityClass: 'Facility Class',
    facilityType: 'Facility Type',
    facilityHub: 'Facility Hub',
    ownership: 'Ownership',
    dealerStatus: 'Dealer Status',
    applicationStatus: 'Dealer Development Status',
    leaseStatus: 'Lease Status',
    renewalIntent: 'Renewal Intent',
    expiryWindow: 'Expiry Window',
    leaseTermBand: 'Lease Term Band',
    sharedLease: 'Shared Lease',
    preTerminated: 'Pre-Terminated',
    monthlyRent: 'Monthly Rent',
    leaseExpiry: 'Lease Expiry',
    remainingValidityDays: 'Remaining Validity',
};

export const MATRIX_VALUE_OPTIONS = [
    { key: 'count', label: 'Dealer Count', shortLabel: 'Dealers', group: 'Counts' },
    { key: 'lease_count', label: 'Lease Count', shortLabel: 'Leases', group: 'Counts' },
    { key: 'checkmark', label: 'Checkmark (✓ / —)', shortLabel: 'Check', group: 'Counts', dealerRowsOnly: true },
    { key: 'sum_rent', label: 'Current Monthly Lease', shortLabel: 'Current Lease', group: 'Lease' },
    { key: 'cumulative_lease', label: 'Cumulative Lease', shortLabel: 'Cumulative Lease', group: 'Lease' },
    { key: 'avg_rent', label: 'Average Monthly Lease', shortLabel: 'Avg Lease', group: 'Lease' },
    { key: 'avg_validity', label: 'Avg Remaining Validity (Days)', shortLabel: 'Avg Days', group: 'Lease' },
];

export const BAR_METRIC_OPTIONS = MATRIX_VALUE_OPTIONS.filter((opt) => !opt.dealerRowsOnly);

export const BAR_LIMIT_OPTIONS = [
    { key: 'all', label: 'All Categories' },
    { key: 'top_5', label: 'Top 5' },
    { key: 'top_10', label: 'Top 10' },
    { key: 'bottom_10', label: 'Bottom 10' },
];

export const BAR_SORT_OPTIONS = [
    { key: 'value', label: 'Metric Value' },
    { key: 'category', label: 'Category Name' },
];

const NUMERIC_TABULAR_COLUMNS = new Set(['monthlyRent', 'remainingValidityDays']);

const MATRIX_VALUE_SET = new Set(MATRIX_VALUE_OPTIONS.map((o) => o.key));
const BAR_METRIC_SET = new Set(BAR_METRIC_OPTIONS.map((o) => o.key));
const BAR_LIMIT_SET = new Set(['all', 'top_5', 'top_10', 'bottom_10']);
const BAR_SORT_BY_SET = new Set(['value', 'category']);
const BAR_SORT_DIR_SET = new Set(['asc', 'desc']);
const BAR_ORIENTATION_SET = new Set(['horizontal', 'vertical']);
const VALID_OPERATORS = new Set(['is_any', 'is_none']);
const VALID_LOGIC = new Set(['AND', 'OR']);

function getAllowLists(allowDealerStatus = false) {
    const withStatus = (arr) => (allowDealerStatus ? [...arr, 'dealerStatus'] : [...arr]);
    return {
        matrixRow: new Set(withStatus(MATRIX_ROW_FIELDS_BASE)),
        matrixCol: new Set(withStatus(MATRIX_COL_FIELDS_BASE)),
        barCategory: new Set(withStatus(MATRIX_ROW_FIELDS_BASE)),
        tabularGroup: new Set(withStatus(TABULAR_GROUP_FIELDS_BASE)),
        tabularColumns: new Set(withStatus(TABULAR_COLUMN_FIELDS_BASE)),
        tabularSort: new Set(withStatus(TABULAR_SORT_FIELDS_BASE)),
        filterFields: new Set(withStatus(FILTER_FIELDS_BASE)),
    };
}

function normalizeBooleanValue(val) {
    if (typeof val === 'boolean') return val;
    if (val === 1 || val === '1') return true;
    if (val === 0 || val === '0') return false;
    const str = String(val ?? '').trim().toLowerCase();
    if (str === 'true' || str === 'yes') return true;
    if (str === 'false' || str === 'no') return false;
    return null;
}

function getRowFieldLabel(row, field) {
    if (BOOLEAN_FILTER_FIELDS.has(field)) {
        return row[field] ? 'Yes' : 'No';
    }
    const raw = row[field];
    if (raw === null || raw === undefined || String(raw).trim() === '') {
        return 'Not recorded';
    }
    return String(raw);
}

/**
 * Evaluate a single filter rule against a dataset row.
 */
export function evaluateFilterRule(row, rule) {
    if (!rule || !rule.field || !Array.isArray(rule.values) || rule.values.length === 0) {
        return true;
    }

    const operator = rule.operator === 'is_none' ? 'is_none' : 'is_any';
    const field = rule.field;

    let matched = false;
    if (BOOLEAN_FILTER_FIELDS.has(field)) {
        const rowBool = Boolean(row?.[field]);
        matched = rule.values.some((v) => {
            const parsed = normalizeBooleanValue(v);
            return parsed !== null && parsed === rowBool;
        });
    } else {
        const rowVal = row?.[field];
        if (rowVal === null || rowVal === undefined || String(rowVal).trim() === '') {
            matched = rule.values.some((v) => v === null || v === undefined || String(v).trim() === '' || String(v) === 'Not recorded');
        } else {
            const rowStr = String(rowVal);
            matched = rule.values.some((v) => String(v) === rowStr);
        }
    }

    return operator === 'is_none' ? !matched : matched;
}

/**
 * Apply a list of filter rules using AND or OR logic.
 */
export function applySectionFilters(rows, filters = [], logic = 'AND') {
    if (!Array.isArray(rows) || rows.length === 0) return [];
    const active = (Array.isArray(filters) ? filters : []).filter(
        (rule) => rule && rule.field && Array.isArray(rule.values) && rule.values.length > 0
    );
    if (active.length === 0) return rows.slice();

    const useOr = String(logic).toUpperCase() === 'OR';
    return rows.filter((row) =>
        useOr
            ? active.some((rule) => evaluateFilterRule(row, rule))
            : active.every((rule) => evaluateFilterRule(row, rule))
    );
}

/**
 * Apply global filters followed by section-level filters.
 */
export function applyCombinedFilters(rows, globalFilters = [], globalLogic = 'AND', sectionFilters = [], sectionLogic = 'AND') {
    const afterGlobal = applySectionFilters(rows, globalFilters, globalLogic);
    return applySectionFilters(afterGlobal, sectionFilters, sectionLogic);
}

/**
 * Ensure `dealer` (Dealer Name) is always locked at column index 0 with no duplicates.
 */
export function ensureLockedDealerColumn(columns = [], primaryField = 'dealer') {
    const anchor = typeof primaryField === 'string' && primaryField ? primaryField : 'dealer';
    const list = Array.isArray(columns) ? columns : [];
    const rest = [];
    const seen = new Set([anchor]);
    for (const key of list) {
        if (typeof key !== 'string' || !key || seen.has(key)) continue;
        seen.add(key);
        rest.push(key);
    }
    return [anchor, ...rest];
}

function sanitizeFilterRules(filters, allowSet, warnings, contextLabel) {
    if (!Array.isArray(filters)) return [];
    const clean = [];
    for (const rule of filters) {
        if (!rule || typeof rule !== 'object') continue;
        const field = String(rule.field ?? '');
        if (!field || FORBIDDEN_FIELDS.has(field) || !allowSet.has(field)) {
            if (field) {
                warnings.push(`Removed unsupported filter "${field}" from ${contextLabel}.`);
            }
            continue;
        }
        const operator = VALID_OPERATORS.has(rule.operator) ? rule.operator : 'is_any';
        const values = Array.isArray(rule.values) ? rule.values.slice() : [];
        clean.push({
            id: rule.id || `flt-${Math.random().toString(36).slice(2, 9)}`,
            field,
            operator,
            values,
        });
    }
    return clean;
}

/**
 * Gracefully sanitize a report/preset config against the frozen DND-only allow-lists.
 */
export function sanitizeReportConfig(rawConfig = {}, options = {}) {
    const allowDealerStatus = Boolean(options.allowDealerStatus);
    const allow = getAllowLists(allowDealerStatus);
    const warnings = [];

    const globalFilterLogic = VALID_LOGIC.has(String(rawConfig?.globalFilterLogic || '').toUpperCase())
        ? String(rawConfig.globalFilterLogic).toUpperCase()
        : 'AND';

    const globalFilters = sanitizeFilterRules(rawConfig?.globalFilters, allow.filterFields, warnings, 'global filters');

    const rawSections = Array.isArray(rawConfig?.sections) ? rawConfig.sections : [];
    const sections = rawSections.map((raw, idx) => {
        const label = raw?.title || `Section ${idx + 1}`;
        const rawType = raw?.viewType ?? raw?.type;
        const type = ['matrix', 'tabular', 'bar'].includes(rawType) ? rawType : 'matrix';
        const filterLogic = VALID_LOGIC.has(String(raw?.filterLogic || '').toUpperCase())
            ? String(raw.filterLogic).toUpperCase()
            : 'AND';
        const filters = sanitizeFilterRules(raw?.filters, allow.filterFields, warnings, `"${label}"`);

        const base = {
            id: raw?.id || `sec-${idx + 1}-${Math.random().toString(36).slice(2, 7)}`,
            type,
            title: String(raw?.title || `Section ${idx + 1}`),
            description: raw?.description ? String(raw.description) : '',
            collapsed: Boolean(raw?.collapsed),
            filterLogic,
            filters,
        };

        if (type === 'matrix') {
            let rowField = String(raw?.rowField || 'region');
            if (!allow.matrixRow.has(rowField)) {
                warnings.push(`Replaced unsupported matrix row "${rowField}" in "${label}" with "region".`);
                rowField = 'region';
            }
            let colField = String(raw?.colField || 'leaseStatus');
            if (!allow.matrixCol.has(colField)) {
                warnings.push(`Replaced unsupported matrix column "${colField}" in "${label}" with "leaseStatus".`);
                colField = 'leaseStatus';
            }
            let matrixValue = String(raw?.matrixValue || 'count');
            if (!MATRIX_VALUE_SET.has(matrixValue)) {
                warnings.push(`Replaced unsupported matrix value "${matrixValue}" in "${label}" with "count".`);
                matrixValue = 'count';
            }
            if (matrixValue === 'checkmark' && rowField !== 'dealer') {
                warnings.push(`Changed "checkmark" value to "count" in "${label}" because rows are not set to Dealer.`);
                matrixValue = 'count';
            }
            return { ...base, rowField, colField, matrixValue };
        }

        if (type === 'tabular') {
            let groupBy = String(raw?.groupBy || 'none');
            if (!allow.tabularGroup.has(groupBy)) {
                warnings.push(`Replaced unsupported groupBy "${groupBy}" in "${label}" with "none".`);
                groupBy = 'none';
            }
            const rawCols = Array.isArray(raw?.tabularColumns) ? raw.tabularColumns : ['dealer', 'region', 'leaseStatus'];
            const validCols = [];
            for (const col of rawCols) {
                if (!allow.tabularColumns.has(col)) {
                    warnings.push(`Removed unsupported column "${col}" from "${label}".`);
                    continue;
                }
                validCols.push(col);
            }
            const tabularColumns = ensureLockedDealerColumn(validCols);

            let sortBy = String(raw?.sortBy || 'dealer');
            if (!allow.tabularSort.has(sortBy)) {
                warnings.push(`Replaced unsupported sortBy "${sortBy}" in "${label}" with "dealer".`);
                sortBy = 'dealer';
            }
            const sortDir = BAR_SORT_DIR_SET.has(raw?.sortDir) ? raw.sortDir : 'asc';
            const showTotals = raw?.showTotals !== false;

            return { ...base, groupBy, tabularColumns, sortBy, sortDir, showTotals };
        }

        // Bar chart
        let barCategory = String(raw?.barCategory || 'region');
        if (!allow.barCategory.has(barCategory)) {
            warnings.push(`Replaced unsupported bar category "${barCategory}" in "${label}" with "region".`);
            barCategory = 'region';
        }
        let barMetric = String(raw?.barMetric || 'count');
        if (!BAR_METRIC_SET.has(barMetric)) {
            warnings.push(`Replaced unsupported bar metric "${barMetric}" in "${label}" with "count".`);
            barMetric = 'count';
        }
        const barOrientation = BAR_ORIENTATION_SET.has(raw?.barOrientation) ? raw.barOrientation : 'horizontal';
        const barSortBy = BAR_SORT_BY_SET.has(raw?.barSortBy) ? raw.barSortBy : 'value';
        const barSortDir = BAR_SORT_DIR_SET.has(raw?.barSortDir) ? raw.barSortDir : 'desc';
        const barLimit = BAR_LIMIT_SET.has(raw?.barLimit) ? raw.barLimit : 'all';

        return { ...base, barCategory, barMetric, barOrientation, barSortBy, barSortDir, barLimit };
    });

    return {
        config: {
            schemaVersion: 1,
            ...(rawConfig?.title ? { title: String(rawConfig.title) } : {}),
            globalFilters,
            globalFilterLogic,
            sections,
        },
        warnings: [...new Set(warnings)],
    };
}

/**
 * Deduplicate rows by unique non-null leaseId (matches ComplianceReportAggregator).
 */
function getUniqueLeaseRows(rows) {
    const seen = new Set();
    const unique = [];
    for (const row of rows) {
        if (row.leaseId === null || row.leaseId === undefined) continue;
        const key = String(row.leaseId);
        if (seen.has(key)) continue;
        seen.add(key);
        unique.push(row);
    }
    return unique;
}

/**
 * Compute a metric value over a set of rows with shared-lease deduplication.
 */
function computeMetricValue(rows, metric) {
    if (!rows || rows.length === 0) {
        return metric === 'checkmark' ? false : metric === 'count' || metric === 'lease_count' ? 0 : null;
    }

    if (metric === 'count') {
        return rows.length;
    }

    if (metric === 'checkmark') {
        return rows.length > 0;
    }

    const uniqueLeaseRows = getUniqueLeaseRows(rows);

    if (metric === 'lease_count') {
        return uniqueLeaseRows.length;
    }

    if (metric === 'cumulative_lease') {
        const cumulativeValues = uniqueLeaseRows
            .map((r) => r.cumulativeRent)
            .filter((v) => typeof v === 'number' && Number.isFinite(v));
        if (!cumulativeValues.length) return null;
        return Math.round(cumulativeValues.reduce((sum, v) => sum + v, 0) * 100) / 100;
    }

    if (metric === 'sum_rent') {
        const rentValues = uniqueLeaseRows
            .map((r) => (typeof r.monthlyRent === 'number' && Number.isFinite(r.monthlyRent) ? r.monthlyRent : null))
            .filter((v) => v !== null);
        if (rentValues.length === 0) return null;
        return rentValues.reduce((acc, v) => acc + v, 0);
    }

    if (metric === 'avg_rent') {
        const rentValues = uniqueLeaseRows
            .map((r) => (typeof r.monthlyRent === 'number' && Number.isFinite(r.monthlyRent) ? r.monthlyRent : null))
            .filter((v) => v !== null);
        if (rentValues.length === 0) return null;
        return rentValues.reduce((acc, v) => acc + v, 0) / rentValues.length;
    }

    if (metric === 'avg_validity') {
        const validityValues = uniqueLeaseRows
            .map((r) =>
                typeof r.remainingValidityDays === 'number' && Number.isFinite(r.remainingValidityDays)
                    ? r.remainingValidityDays
                    : null
            )
            .filter((v) => v !== null);
        if (validityValues.length === 0) return null;
        return validityValues.reduce((acc, v) => acc + v, 0) / validityValues.length;
    }

    return rows.length;
}

function uniqueSortedValues(rows, field) {
    const vals = new Set();
    for (const row of rows) {
        vals.add(getRowFieldLabel(row, field));
    }
    return [...vals].sort((a, b) => a.localeCompare(b, undefined, { numeric: true, sensitivity: 'base' }));
}

function mergeWithDefaultDimensionOptions(field, liveValues = []) {
    const defaults = DEFAULT_DIMENSION_OPTIONS[field];
    if (!defaults) {
        return [...new Set(liveValues)].sort((a, b) => a.localeCompare(b, undefined, { numeric: true, sensitivity: 'base' }));
    }
    const merged = [...defaults];
    const seen = new Set(defaults);
    const extras = [];
    for (const val of liveValues) {
        if (!seen.has(val)) {
            seen.add(val);
            extras.push(val);
        }
    }
    extras.sort((a, b) => a.localeCompare(b, undefined, { numeric: true, sensitivity: 'base' }));
    return [...merged, ...extras];
}

/**
 * Aggregate dataset rows into a Matrix pivot table.
 */
export function aggregateMatrix(rows, config = {}) {
    const rowField = config.rowField || 'region';
    const colField = config.colField || 'none';
    const rawMetric = config.matrixValue || 'count';
    const matrixValue = rawMetric === 'checkmark' && rowField !== 'dealer' ? 'count' : rawMetric;

    const list = Array.isArray(rows) ? rows : [];
    const liveRowKeys = uniqueSortedValues(list, rowField);
    const rowKeys = mergeWithDefaultDimensionOptions(rowField, liveRowKeys);
    const liveColKeys = colField === 'none' ? [] : uniqueSortedValues(list, colField);
    const colKeys =
        colField === 'none'
            ? ['All']
            : mergeWithDefaultDimensionOptions(colField, liveColKeys);

    const rowMap = new Map();
    for (const rowKey of rowKeys) {
        rowMap.set(rowKey, []);
    }
    for (const row of list) {
        const rKey = getRowFieldLabel(row, rowField);
        if (!rowMap.has(rKey)) rowMap.set(rKey, []);
        rowMap.get(rKey).push(row);
    }

    const matrixRows = rowKeys.map((rowKey) => {
        const rowBucket = rowMap.get(rowKey) || [];
        const cells = colKeys.map((colKey) => {
            const matchedRows =
                colField === 'none'
                    ? rowBucket
                    : rowBucket.filter((r) => getRowFieldLabel(r, colField) === colKey);
            return {
                rowKey,
                colKey,
                value: computeMetricValue(matchedRows, matrixValue),
                matchedRows,
                count: matchedRows.length,
            };
        });
        return {
            key: rowKey,
            label: rowKey,
            cells,
            total: matrixValue === 'checkmark' ? rowBucket.length : computeMetricValue(rowBucket, matrixValue),
            matchedRows: rowBucket,
        };
    });

    const colTotals = colKeys.map((colKey) => {
        const matchedRows =
            colField === 'none'
                ? list
                : list.filter((r) => getRowFieldLabel(r, colField) === colKey);
        return {
            colKey,
            value: matrixValue === 'checkmark' ? matchedRows.length : computeMetricValue(matchedRows, matrixValue),
            matchedRows,
        };
    });

    const grandTotal = matrixValue === 'checkmark' ? list.length : computeMetricValue(list, matrixValue);

    return {
        rowField,
        colField,
        matrixValue,
        columns: colKeys,
        rows: matrixRows,
        colTotals,
        grandTotal,
        rowCount: list.length,
    };
}

function compareTabularRows(a, b, sortBy, sortDir) {
    const dir = sortDir === 'desc' ? -1 : 1;
    const va = a?.[sortBy];
    const vb = b?.[sortBy];

    const aNull = va === null || va === undefined || va === '';
    const bNull = vb === null || vb === undefined || vb === '';
    if (aNull && bNull) return String(a.dealer || '').localeCompare(String(b.dealer || ''));
    if (aNull) return 1; // Nulls always sort last
    if (bNull) return -1;

    if (typeof va === 'number' && typeof vb === 'number') {
        return (va - vb) * dir;
    }

    return String(va).localeCompare(String(vb), undefined, { numeric: true, sensitivity: 'base' }) * dir;
}

function computeTabularTotals(rows) {
    const uniqueLeaseRows = getUniqueLeaseRows(rows);
    const rentValues = uniqueLeaseRows
        .map((r) => (typeof r.monthlyRent === 'number' && Number.isFinite(r.monthlyRent) ? r.monthlyRent : null))
        .filter((v) => v !== null);
    const validityValues = uniqueLeaseRows
        .map((r) =>
            typeof r.remainingValidityDays === 'number' && Number.isFinite(r.remainingValidityDays)
                ? r.remainingValidityDays
                : null
        )
        .filter((v) => v !== null);

    return {
        dealerCount: rows.length,
        uniqueLeaseCount: uniqueLeaseRows.length,
        monthlyRent: rentValues.length > 0 ? rentValues.reduce((acc, v) => acc + v, 0) : null,
        avgValidityDays:
            validityValues.length > 0 ? validityValues.reduce((acc, v) => acc + v, 0) / validityValues.length : null,
    };
}

/**
 * Aggregate dataset rows into a Tabular view with optional grouping and deduplicated totals.
 */
const SUMMARY_TABULAR_COLUMNS = [
    { key: 'dealerCount', label: 'Dealer Count', numeric: true },
    { key: 'leaseCount', label: 'Lease Count', numeric: true },
    { key: 'monthlyRent', label: 'Current Monthly Lease', numeric: true },
    { key: 'cumulativeRent', label: 'Cumulative Lease', numeric: true },
    { key: 'avgValidityDays', label: 'Avg Remaining Validity (Days)', numeric: true },
];

export function aggregateTabular(rows, config = {}) {
    const primaryField = config.primaryField || 'dealer';
    const list = Array.isArray(rows) ? rows.slice() : [];
    const sortDir = config.sortDir === 'desc' ? 'desc' : 'asc';
    const showTotals = config.showTotals !== false;

    if (primaryField !== 'dealer') {
        const selectedKeys = (Array.isArray(config.tabularColumns) ? config.tabularColumns : [])
            .filter(k => SUMMARY_TABULAR_COLUMNS.some(c => c.key === k));
        const metricKeys = selectedKeys.length ? selectedKeys : SUMMARY_TABULAR_COLUMNS.map(c => c.key);
        const liveKeys = uniqueSortedValues(list, primaryField);
        const orderedKeys = mergeWithDefaultDimensionOptions(primaryField, liveKeys);
        const bucketMap = new Map(orderedKeys.map(k => [k, []]));
        for (const row of list) {
            const key = getRowFieldLabel(row, primaryField);
            if (!bucketMap.has(key)) bucketMap.set(key, []);
            bucketMap.get(key).push(row);
        }

        const summaryRows = orderedKeys.map((key, idx) => {
            const bucket = bucketMap.get(key) || [];
            const record = { id: `summary-${idx}`, [primaryField]: key };
            for (const mk of metricKeys) {
                if (mk === 'dealerCount') record[mk] = bucket.length;
                else if (mk === 'leaseCount') record[mk] = computeMetricValue(bucket, 'lease_count');
                else if (mk === 'monthlyRent') record[mk] = computeMetricValue(bucket, 'sum_rent');
                else if (mk === 'cumulativeRent') record[mk] = computeMetricValue(bucket, 'cumulative_lease');
                else if (mk === 'avgValidityDays') record[mk] = computeMetricValue(bucket, 'avg_validity');
            }
            return record;
        });

        const sortBy = [primaryField, ...metricKeys].includes(config.sortBy) ? config.sortBy : primaryField;
        summaryRows.sort((a, b) => {
            const av = a[sortBy];
            const bv = b[sortBy];
            const dir = sortDir === 'desc' ? -1 : 1;
            if (typeof av === 'number' || typeof bv === 'number') {
                return ((av ?? -Infinity) - (bv ?? -Infinity)) * dir;
            }
            return String(av ?? '').localeCompare(String(bv ?? ''), undefined, { numeric: true, sensitivity: 'base' }) * dir;
        });

        const columns = [
            { key: primaryField, label: FIELD_LABELS[primaryField] || primaryField, locked: true, numeric: false },
            ...metricKeys.map(k => {
                const meta = SUMMARY_TABULAR_COLUMNS.find(c => c.key === k);
                return { key: k, label: meta?.label || k, locked: false, numeric: true };
            }),
        ];

        const grandTotal = {
            dealerCount: list.length,
            leaseCount: computeMetricValue(list, 'lease_count'),
            monthlyRent: computeMetricValue(list, 'sum_rent'),
            cumulativeRent: computeMetricValue(list, 'cumulative_lease'),
            avgValidityDays: computeMetricValue(list, 'avg_validity'),
        };
        return {
            groupBy: 'none',
            columns,
            groups: [{ key: 'all', label: 'All Records', rows: summaryRows, subtotal: grandTotal }],
            grandTotal,
            totals: grandTotal,
            showTotals,
            rowCount: summaryRows.length,
        };
    }

    const groupBy = config.groupBy || 'none';
    const columnKeys = ensureLockedDealerColumn(config.tabularColumns || [primaryField, 'region', 'leaseStatus'], primaryField);
    const sortBy = config.sortBy || primaryField;

    list.sort((a, b) => compareTabularRows(a, b, sortBy, sortDir));

    const columns = columnKeys.map((key) => ({
        key,
        label: FIELD_LABELS[key] || key,
        locked: key === primaryField,
        numeric: NUMERIC_TABULAR_COLUMNS.has(key),
    }));

    let groups = [];
    if (groupBy === 'none') {
        groups = [
            {
                key: '__all__',
                label: 'All Records',
                rows: list,
                subtotal: computeTabularTotals(list),
            },
        ];
    } else {
        const map = new Map();
        for (const row of list) {
            const label = getRowFieldLabel(row, groupBy);
            if (!map.has(label)) map.set(label, []);
            map.get(label).push(row);
        }
        const sortedLabels = [...map.keys()].sort((a, b) =>
            a.localeCompare(b, undefined, { numeric: true, sensitivity: 'base' })
        );
        groups = sortedLabels.map((label) => {
            const groupRows = map.get(label);
            return {
                key: label,
                label,
                rows: groupRows,
                subtotal: computeTabularTotals(groupRows),
            };
        });
    }

    return {
        groupBy,
        columns,
        groups,
        totals: computeTabularTotals(list),
        showTotals,
        rowCount: list.length,
    };
}

/**
 * Aggregate dataset rows into a Bar Chart dataset with sorting and Top/Bottom limits.
 */
export function aggregateBar(rows, config = {}) {
    const barCategory = config.barCategory || 'region';
    const barMetric = BAR_METRIC_SET.has(config.barMetric) ? config.barMetric : 'count';
    const barSortBy = config.barSortBy === 'category' ? 'category' : 'value';
    const barSortDir = config.barSortDir === 'asc' ? 'asc' : 'desc';
    const barLimit = BAR_LIMIT_SET.has(config.barLimit) ? config.barLimit : 'all';

    const list = Array.isArray(rows) ? rows : [];
    const buckets = new Map();
    for (const row of list) {
        const key = getRowFieldLabel(row, barCategory);
        if (!buckets.has(key)) buckets.set(key, []);
        buckets.get(key).push(row);
    }

    let items = [...buckets.entries()].map(([key, matchedRows]) => ({
        key,
        label: key,
        value: computeMetricValue(matchedRows, barMetric),
        matchedRows,
        count: matchedRows.length,
    }));

    const dir = barSortDir === 'asc' ? 1 : -1;
    items.sort((a, b) => {
        if (barSortBy === 'category') {
            return a.label.localeCompare(b.label, undefined, { numeric: true, sensitivity: 'base' }) * dir;
        }
        const aNull = a.value === null || a.value === undefined;
        const bNull = b.value === null || b.value === undefined;
        if (aNull && bNull) return a.label.localeCompare(b.label);
        if (aNull) return 1;
        if (bNull) return -1;
        if (a.value === b.value) return a.label.localeCompare(b.label);
        return (a.value - b.value) * dir;
    });

    if (barLimit === 'top_5') {
        items = items.slice(0, 5);
    } else if (barLimit === 'top_10') {
        items = items.slice(0, 10);
    } else if (barLimit === 'bottom_10') {
        const ascItems = items
            .slice()
            .filter((item) => item.value !== null && item.value !== undefined)
            .sort((a, b) => a.value - b.value);
        items = ascItems.slice(0, 10);
    }

    const numericValues = items
        .map((item) => (typeof item.value === 'number' && Number.isFinite(item.value) ? item.value : 0));
    const maxValue = numericValues.length > 0 ? Math.max(...numericValues, 0) : 0;
    const total = computeMetricValue(list, barMetric);

    return {
        barCategory,
        barMetric,
        barOrientation: config.barOrientation === 'vertical' ? 'vertical' : 'horizontal',
        items: items.map((item) => ({
            ...item,
            pct: maxValue > 0 && typeof item.value === 'number' ? Math.max(0, Math.min(100, (item.value / maxValue) * 100)) : 0,
        })),
        maxValue,
        total,
        rowCount: list.length,
    };
}

export function formatCurrency(value) {
    if (value === null || value === undefined || !Number.isFinite(Number(value))) {
        return '—';
    }
    return `₱${Number(value).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
}

export function formatMetricValue(value, metric) {
    if (metric === 'checkmark') {
        return value ? '✓' : '—';
    }
    if (value === null || value === undefined || !Number.isFinite(Number(value))) {
        return '—';
    }
    if (metric === 'sum_rent' || metric === 'cumulative_lease' || metric === 'avg_rent') {
        return formatCurrency(value);
    }
    if (metric === 'avg_validity') {
        const rounded = Math.round(Number(value) * 10) / 10;
        return `${rounded.toLocaleString('en-PH')} d`;
    }
    return Number(value).toLocaleString('en-PH');
}

export function createDefaultSections() {
    return [
        {
            id: 'sec-default-1',
            type: 'matrix',
            title: 'Region vs Lease Status',
            description: 'Active dealership distribution across regions and lease statuses.',
            collapsed: false,
            rowField: 'region',
            colField: 'leaseStatus',
            matrixValue: 'count',
            filterLogic: 'AND',
            filters: [],
            customTitle: false,
        },
    ];
}

function getCsrfToken() {
    if (typeof document === 'undefined') return '';
    return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
}

function openNativeDialog(id) {
    if (typeof document === 'undefined') return;
    const dialog = document.getElementById(id);
    if (!dialog) return;
    if (typeof dialog.showModal === 'function' && !dialog.open) {
        dialog.showModal();
    } else {
        dialog.setAttribute('open', 'open');
    }
}

function closeNativeDialog(id) {
    if (typeof document === 'undefined') return;
    const dialog = document.getElementById(id);
    if (!dialog) return;
    if (typeof dialog.close === 'function' && dialog.open) {
        dialog.close();
    } else {
        dialog.removeAttribute('open');
    }
}

function buildFieldOptionGroups(allowDealerStatus) {
    const statusOpt = allowDealerStatus ? [{ key: 'dealerStatus', label: 'Dealer Status' }] : [];
    return {
        rowGroups: [
            {
                label: 'Entity & Location',
                options: [
                    { key: 'dealer', label: 'Dealer' },
                    { key: 'company', label: 'Company' },
                    { key: 'region', label: 'Region' },
                    { key: 'city', label: 'City / Municipality' },
                ],
            },
            {
                label: 'Facility',
                options: [
                    { key: 'facilityClass', label: 'Facility Class' },
                    { key: 'facilityType', label: 'Facility Type' },
                    { key: 'facilityHub', label: 'Facility Hub' },
                    { key: 'ownership', label: 'Ownership' },
                ],
            },
            {
                label: 'Status & Lease',
                options: [
                    ...statusOpt,
                    { key: 'leaseStatus', label: 'Lease Status' },
                    { key: 'applicationStatus', label: 'Dealer Development Status' },
                ],
            },
        ],
        colOptions: [
            { key: 'none', label: 'None (Single Column)' },
            ...statusOpt,
            { key: 'leaseStatus', label: 'Lease Status' },
            { key: 'ownership', label: 'Ownership' },
            { key: 'applicationStatus', label: 'Dealer Development Status' },
            { key: 'facilityClass', label: 'Facility Class' },
            { key: 'facilityType', label: 'Facility Type' },
            { key: 'facilityHub', label: 'Facility Hub' },
            { key: 'region', label: 'Region' },
            { key: 'company', label: 'Company' },
        ],
        groupOptions: [
            { key: 'none', label: 'None (Flat List)' },
            { key: 'region', label: 'Region' },
            { key: 'company', label: 'Company' },
            { key: 'facilityClass', label: 'Facility Class' },
            { key: 'facilityType', label: 'Facility Type' },
            { key: 'facilityHub', label: 'Facility Hub' },
            { key: 'ownership', label: 'Ownership' },
            ...statusOpt,
            { key: 'leaseStatus', label: 'Lease Status' },
            { key: 'applicationStatus', label: 'Dealer Development Status' },
        ],
        tabularColumns: [
            { key: 'dealer', label: 'Dealer Name', locked: true },
            { key: 'company', label: 'Company' },
            { key: 'region', label: 'Region' },
            { key: 'city', label: 'City / Municipality' },
            { key: 'facilityClass', label: 'Facility Class' },
            { key: 'facilityType', label: 'Facility Type' },
            { key: 'facilityHub', label: 'Facility Hub' },
            { key: 'ownership', label: 'Ownership' },
            ...statusOpt,
            { key: 'applicationStatus', label: 'Dealer Development Status' },
            { key: 'leaseStatus', label: 'Lease Status' },
            { key: 'renewalIntent', label: 'Renewal Intent' },
            { key: 'expiryWindow', label: 'Expiry Window' },
            { key: 'leaseTermBand', label: 'Lease Term Band' },
            { key: 'monthlyRent', label: 'Monthly Rent' },
            { key: 'leaseExpiry', label: 'Lease Expiry' },
            { key: 'remainingValidityDays', label: 'Remaining Validity' },
        ],
        sortOptions: [
            { key: 'dealer', label: 'Dealer Name' },
            { key: 'company', label: 'Company' },
            { key: 'region', label: 'Region' },
            { key: 'city', label: 'City / Municipality' },
            { key: 'facilityClass', label: 'Facility Class' },
            { key: 'facilityType', label: 'Facility Type' },
            { key: 'ownership', label: 'Ownership' },
            ...statusOpt,
            { key: 'leaseStatus', label: 'Lease Status' },
            { key: 'applicationStatus', label: 'Dealer Development Status' },
            { key: 'monthlyRent', label: 'Monthly Rent' },
            { key: 'leaseExpiry', label: 'Lease Expiry' },
            { key: 'remainingValidityDays', label: 'Remaining Validity' },
        ],
        filterGroups: [
            {
                label: 'Entity & Location',
                options: [
                    { key: 'company', label: 'Company' },
                    { key: 'dealer', label: 'Dealer' },
                    { key: 'region', label: 'Region' },
                    { key: 'city', label: 'City / Municipality' },
                ],
            },
            {
                label: 'Facility',
                options: [
                    { key: 'facilityHub', label: 'Facility Hub' },
                    { key: 'facilityClass', label: 'Facility Class' },
                    { key: 'facilityType', label: 'Facility Type' },
                    { key: 'ownership', label: 'Ownership' },
                ],
            },
            {
                label: 'Status & Application',
                options: [
                    ...statusOpt,
                    { key: 'applicationStatus', label: 'Dealer Development Status' },
                ],
            },
            {
                label: 'Lease & Terms',
                options: [
                    { key: 'leaseStatus', label: 'Lease Status' },
                    { key: 'renewalIntent', label: 'Renewal Intent' },
                    { key: 'expiryWindow', label: 'Expiry Window' },
                    { key: 'leaseTermBand', label: 'Lease Term Band' },
                    { key: 'sharedLease', label: 'Shared Lease' },
                    { key: 'preTerminated', label: 'Pre-Terminated' },
                ],
            },
        ],
    };
}

export function registerDndReports(Alpine) {
    Alpine.data('dndReports', (bootstrap = {}) => {
        const allowDealerStatus = Boolean(bootstrap?.features?.dealerOperationalStatus);
        const catalog = buildFieldOptionGroups(allowDealerStatus);

        return {
            asOf: bootstrap.asOf || '',
            timezone: bootstrap.timezone || 'Asia/Manila',
            features: bootstrap.features || { dealerOperationalStatus: false, historyUi: false },
            permissions: bootstrap.permissions || { canManageSharedPresets: false, canViewAllExportHistory: false },
            urls: bootstrap.urls || {},

            rows: Array.isArray(bootstrap.rows) ? bootstrap.rows : [],
            presets: Array.isArray(bootstrap.presets) ? bootstrap.presets : [],
            bulkPacks: Array.isArray(bootstrap.bulkPacks) ? bootstrap.bulkPacks : [],
            warnings: Array.isArray(bootstrap.warnings) ? bootstrap.warnings : [],

            catalog,
            builtInPresets: BUILT_IN_REPORT_PRESETS,
            builtInBulkPacks: BUILT_IN_BULK_PACKS,
            tabularColumnPresets: TABULAR_COLUMN_PRESETS,
            matrixValueOptions: MATRIX_VALUE_OPTIONS,
            barMetricOptions: BAR_METRIC_OPTIONS,
            barSortOptions: BAR_SORT_OPTIONS,
            barLimitOptions: BAR_LIMIT_OPTIONS,

            reportTitle: 'Dealer Development Report',
            globalFiltersOpen: false,
            globalFilterLogic: 'AND',
            globalFilters: [],
            sections: createDefaultSections(),
            activePresetId: 'builtin-exec-overview',

            // Live search states inside filter pickers
            filterSearches: {},
            showAddSectionMenu: false,
            showPresetsMenu: false,
            openColumnPickerId: null,
            openValuePickerId: null,

            // Toast / notice feedback
            toast: null,
            toastTimer: null,

            // Dialog states
            drilldown: { title: '', subtitle: '', rows: [], search: '' },
            previewSection: null,
            previewDrillData: null,
            fullPreviewIds: null,
            savePresetForm: {
                mode: 'create',
                id: null,
                name: '',
                description: '',
                scope: 'personal',
                saving: false,
                error: '',
            },
            bulkAddState: {
                activeTab: 'matrix',
                stagedQueue: [],
                matrixRow: 'region',
                matrixValue: 'count',
                tabColPreset: 'standard',
                tabShowTotals: true,
                barMetric: 'sum_rent',
                barOrientation: 'horizontal',
                savingPack: false,
                packName: '',
                packScope: 'personal',
                packError: '',
                saving: false,
            },
            exportForm: {
                title: 'Dealer Development Report',
                filename: 'dnd-compliance-lease-report',
                format: 'pdf',
                orientation: 'landscape',
                oneSheetPerSection: true,
                includeSummarySheet: true,
                selectedIds: [],
                submitting: false,
                error: '',
            },
            historyState: {
                loading: false,
                error: '',
                jobs: [],
                total: 0,
                loadedOnce: false,
            },

            init() {
                // Sanitize any preset warnings already emitted by server
                if (this.warnings.length > 0) {
                    this.showToast('Some saved preset fields were updated to match the current DND report schema.', 'warning');
                }
            },

            fieldLabel(key) {
                return FIELD_LABELS[key] || key;
            },

            isBooleanField(field) {
                return BOOLEAN_FILTER_FIELDS.has(field);
            },

            formatCurrency(value) {
                return formatCurrency(value);
            },

            formatMetric(value, metric) {
                return formatMetricValue(value, metric);
            },

            formatDate(value) {
                if (!value) return '—';
                const parsed = new Date(`${value}T00:00:00`);
                if (Number.isNaN(parsed.getTime())) return String(value);
                return parsed.toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' });
            },

            formatDateTime(iso) {
                if (!iso) return '—';
                const parsed = new Date(iso);
                if (Number.isNaN(parsed.getTime())) return String(iso);
                return parsed.toLocaleString('en-US', {
                    month: 'short',
                    day: 'numeric',
                    year: 'numeric',
                    hour: 'numeric',
                    minute: '2-digit',
                });
            },

            formatFileSize(bytes) {
                const n = Number(bytes || 0);
                if (!n) return '—';
                if (n < 1024) return `${n} B`;
                if (n < 1024 * 1024) return `${(n / 1024).toFixed(1)} KB`;
                return `${(n / (1024 * 1024)).toFixed(2)} MB`;
            },

            get globalFilteredRows() {
                return applySectionFilters(this.rows, this.globalFilters, this.globalFilterLogic);
            },

            get globalActiveFilterCount() {
                return this.globalFilters.filter((f) => f.values && f.values.length > 0).length;
            },

            get filteredDrilldownRows() {
                const q = (this.drilldown.search || '').trim().toLowerCase();
                if (!q) return this.drilldown.rows;
                return this.drilldown.rows.filter((r) =>
                    [r.dealer, r.referenceCode, r.company, r.region, r.city, r.leaseStatus]
                        .filter(Boolean)
                        .some((v) => String(v).toLowerCase().includes(q))
                );
            },

            showToast(message, type = 'info') {
                if (this.toastTimer) clearTimeout(this.toastTimer);
                this.toast = { message, type };
                this.toastTimer = setTimeout(() => {
                    this.toast = null;
                }, type === 'error' || type === 'warning' ? 7500 : 4500);
            },

            dismissToast() {
                if (this.toastTimer) clearTimeout(this.toastTimer);
                this.toast = null;
            },

            dismissWarning(index) {
                this.warnings.splice(index, 1);
            },

            get previewSectionIndex() {
                if (!this.previewSection) return -1;
                return this.sections.findIndex((s) => s.id === this.previewSection.id);
            },

            get fullPreviewSections() {
                if (!Array.isArray(this.fullPreviewIds)) return this.sections;
                const idSet = new Set(this.fullPreviewIds);
                return this.sections.filter((s) => idSet.has(s.id));
            },

            // Option discovery for filter multi-selects (always merges canonical defaults)
            filterOptionsFor(field) {
                if (BOOLEAN_FILTER_FIELDS.has(field)) {
                    return [
                        { value: true, label: 'Yes' },
                        { value: false, label: 'No' },
                    ];
                }
                const live = [];
                for (const row of this.rows) {
                    live.push(getRowFieldLabel(row, field));
                }
                return mergeWithDefaultDimensionOptions(field, live)
                    .map((label) => ({ value: label, label }));
            },

            getFieldOptions(field) {
                return this.filterOptionsFor(field);
            },

            filteredOptionsFor(ruleId, field) {
                const options = this.filterOptionsFor(field);
                const q = String(this.filterSearches[ruleId] || '').trim().toLowerCase();
                if (!q) return options;
                return options.filter((o) => o.label.toLowerCase().includes(q));
            },

            isValueSelected(rule, val) {
                if (BOOLEAN_FILTER_FIELDS.has(rule.field)) {
                    const target = normalizeBooleanValue(val);
                    return rule.values.some((v) => normalizeBooleanValue(v) === target);
                }
                return rule.values.some((v) => String(v) === String(val));
            },

            toggleFilterValue(rule, val) {
                if (BOOLEAN_FILTER_FIELDS.has(rule.field)) {
                    const target = normalizeBooleanValue(val);
                    const idx = rule.values.findIndex((v) => normalizeBooleanValue(v) === target);
                    if (idx >= 0) {
                        rule.values.splice(idx, 1);
                    } else {
                        rule.values.push(target);
                    }
                    return;
                }
                const idx = rule.values.findIndex((v) => String(v) === String(val));
                if (idx >= 0) {
                    rule.values.splice(idx, 1);
                } else {
                    rule.values.push(String(val));
                }
            },

            allowedFilterKeysForSection(section) {
                if (!section) return null;
                const keys = new Set();
                if (section.type === 'matrix') {
                    if (section.rowField) keys.add(section.rowField);
                    if (section.colField && section.colField !== 'none') keys.add(section.colField);
                    if (['lease_count', 'sum_rent', 'cumulative_lease', 'avg_rent', 'avg_validity'].includes(section.matrixValue)) {
                        keys.add('ownership');
                        keys.add('leaseStatus');
                        keys.add('expiryWindow');
                    }
                } else if (section.type === 'tabular') {
                    keys.add(section.primaryField || 'dealer');
                    if (section.groupBy && section.groupBy !== 'none') keys.add(section.groupBy);
                    for (const col of (section.tabularColumns || [])) keys.add(col);
                } else if (section.type === 'bar') {
                    if (section.barCategory) keys.add(section.barCategory);
                    if (['lease_count', 'sum_rent', 'cumulative_lease', 'avg_rent', 'avg_validity'].includes(section.barMetric)) {
                        keys.add('ownership');
                        keys.add('leaseStatus');
                    }
                }
                return keys;
            },

            filterGroupsForScope(section = null) {
                const groups = this.catalog.filterGroups || [];
                const allowed = this.allowedFilterKeysForSection(section);
                if (!allowed) return groups;
                return groups
                    .map(group => ({
                        ...group,
                        options: (group.options || []).filter(opt => allowed.has(opt.key)),
                    }))
                    .filter(group => group.options.length > 0);
            },

            pruneSectionFilters(section) {
                if (!section || !Array.isArray(section.filters) || !section.filters.length) return;
                const allowed = this.allowedFilterKeysForSection(section);
                if (!allowed) return;
                section.filters = section.filters.filter(rule => allowed.has(rule.field));
            },

            availableMatrixValueOptions(section, group = null) {
                const isDealerRow = section?.rowField === 'dealer';
                return this.matrixValueOptions.filter(opt => {
                    if (group && opt.group !== group) return false;
                    if (opt.dealerRowsOnly && !isDealerRow) return false;
                    return true;
                });
            },

            toggleSectionFilters(section) {
                const nextOpen = !section.filtersOpen;
                section.filtersOpen = nextOpen;
                if (nextOpen && (!Array.isArray(section.filters) || section.filters.length === 0)) {
                    section.filters = Array.isArray(section.filters) ? section.filters : [];
                    this.addFilter(section.filters, section);
                }
            },

            addFilter(targetFilters, section = null) {
                const groups = this.filterGroupsForScope(section);
                const firstField = groups[0]?.options?.[0]?.key || 'region';
                targetFilters.push({
                    id: `flt-${Date.now()}-${Math.random().toString(36).slice(2, 6)}`,
                    field: firstField,
                    operator: 'is_any',
                    values: [],
                });
            },

            onFilterFieldChange(rule) {
                rule.values = [];
                this.filterSearches[rule.id] = '';
            },

            removeFilter(targetFilters, index) {
                const [removed] = targetFilters.splice(index, 1);
                if (removed?.id) delete this.filterSearches[removed.id];
            },

            // Section operations
            addSection(type) {
                const id = `sec-${Date.now()}-${Math.random().toString(36).slice(2, 6)}`;
                let section;
                if (type === 'matrix') {
                    section = {
                        id,
                        type: 'matrix',
                        title: 'New Matrix Summary',
                        description: '',
                        collapsed: false,
                        rowField: 'region',
                        colField: 'leaseStatus',
                        matrixValue: 'count',
                        filterLogic: 'AND',
                        filters: [],
                    };
                } else if (type === 'tabular') {
                    section = {
                        id,
                        type: 'tabular',
                        title: 'New Tabular Directory',
                        description: '',
                        collapsed: false,
                        groupBy: 'none',
                        tabularColumns: ['dealer', 'region', 'facilityClass', 'leaseStatus', 'monthlyRent'],
                        sortBy: 'dealer',
                        sortDir: 'asc',
                        showTotals: true,
                        filterLogic: 'AND',
                        filters: [],
                    };
                } else {
                    section = {
                        id,
                        type: 'bar',
                        title: 'New Bar Chart',
                        description: '',
                        collapsed: false,
                        barCategory: 'region',
                        barMetric: 'count',
                        barOrientation: 'horizontal',
                        barSortBy: 'value',
                        barSortDir: 'desc',
                        barLimit: 'all',
                        filterLogic: 'AND',
                        filters: [],
                    };
                }
                this.sections.push(section);
                this.showAddSectionMenu = false;
                this.showToast(`Added ${type.toUpperCase()} section.`, 'info');
            },

            duplicateSection(index) {
                const src = this.sections[index];
                if (!src) return;
                const copy = JSON.parse(JSON.stringify(src));
                copy.id = `sec-${Date.now()}-${Math.random().toString(36).slice(2, 6)}`;
                copy.title = `${src.title} (Copy)`;
                this.sections.splice(index + 1, 0, copy);
            },

            moveSection(index, delta) {
                const target = index + delta;
                if (target < 0 || target >= this.sections.length) return;
                const items = this.sections;
                const [moved] = items.splice(index, 1);
                items.splice(target, 0, moved);
            },

            removeSection(index) {
                this.sections.splice(index, 1);
            },

            syncAutoSectionTitle(section) {
                if (!section || section.customTitle) return;
                const findLabel = (list, key) => (list || []).find(o => o.key === key)?.label || key;
                if (section.type === 'matrix') {
                    const rowOpts = (this.catalog.rowGroups || []).flatMap(g => g.options || []);
                    const rowLabel = findLabel(rowOpts, section.rowField);
                    if (section.colField && section.colField !== 'none') {
                        section.title = `${rowLabel} vs ${findLabel(this.catalog.colOptions, section.colField)}`;
                    } else {
                        section.title = `${rowLabel} — ${findLabel(this.matrixValueOptions, section.matrixValue)}`;
                    }
                } else if (section.type === 'tabular') {
                    const primaryLabel = findLabel(this.catalog.tabularColumns, section.primaryField || 'dealer');
                    section.title = section.groupBy && section.groupBy !== 'none'
                        ? `${primaryLabel} Directory by ${findLabel(this.catalog.groupOptions, section.groupBy)}`
                        : `${primaryLabel} Directory`;
                } else if (section.type === 'bar') {
                    const metricOpts = this.barMetricOptions || [];
                    const catOpts = (this.catalog.rowGroups || []).flatMap(g => g.options || []);
                    section.title = `${findLabel(metricOpts, section.barMetric)} by ${findLabel(catOpts, section.barCategory)}`;
                }
            },

            onMatrixRowChange(section) {
                if (section.matrixValue === 'checkmark' && section.rowField !== 'dealer') {
                    section.matrixValue = 'count';
                    this.showToast('Checkmark is only available when Rows is set to Dealer. Switched value to Dealer Count.', 'info');
                }
                if (section.colField !== 'none' && section.colField === section.rowField) {
                    section.colField = 'none';
                }
                this.pruneSectionFilters(section);
                this.syncAutoSectionTitle(section);
            },

            availableTabularColumns(section) {
                const primary = section?.primaryField || 'dealer';
                if (primary === 'dealer') {
                    return (this.catalog.tabularColumns || []).filter(c => c.key !== 'dealer');
                }
                return SUMMARY_TABULAR_COLUMNS.map(c => ({ key: c.key, label: c.label, numeric: true }));
            },

            availableGroupOptions(section) {
                const primary = section?.primaryField || 'dealer';
                if (primary !== 'dealer') {
                    return [{ key: 'none', label: 'None (Summary)' }];
                }
                return (this.catalog.groupOptions || []).filter(opt => opt.key === 'none' || opt.key !== primary);
            },

            availableSortOptions(section) {
                const primary = section?.primaryField || 'dealer';
                const cols = this.availableTabularColumns(section);
                const selected = new Set(section?.tabularColumns || []);
                return [
                    { key: primary, label: FIELD_LABELS[primary] || primary },
                    ...cols.filter(c => selected.has(c.key)).map(c => ({ key: c.key, label: c.label })),
                ];
            },

            onTabularPrimaryFieldChange(section) {
                const primary = section.primaryField || 'dealer';
                const allowed = this.availableTabularColumns(section);
                if (primary === 'dealer') {
                    const allowedKeys = new Set(allowed.map(c => c.key));
                    section.tabularColumns = (section.tabularColumns || []).filter(k => allowedKeys.has(k));
                    if (!section.tabularColumns.length) {
                        section.tabularColumns = ['region', 'facilityClass', 'leaseStatus', 'monthlyRent'];
                    }
                } else {
                    section.tabularColumns = allowed.map(c => c.key);
                    section.groupBy = 'none';
                }
                if (section.groupBy === primary) section.groupBy = 'none';
                const validSort = new Set([primary, ...section.tabularColumns]);
                if (!validSort.has(section.sortBy)) section.sortBy = primary;
                this.pruneSectionFilters(section);
                this.syncAutoSectionTitle(section);
            },

            toggleTabularColumn(section, colKey) {
                const primary = section.primaryField || 'dealer';
                if (colKey === primary) return;
                const current = (Array.isArray(section.tabularColumns) ? [...section.tabularColumns] : []).filter(k => k !== primary);
                const idx = current.indexOf(colKey);
                if (idx >= 0) {
                    current.splice(idx, 1);
                } else {
                    current.push(colKey);
                }
                section.tabularColumns = current;
                if (![primary, ...section.tabularColumns].includes(section.sortBy)) section.sortBy = primary;
                this.pruneSectionFilters(section);
            },

            isTabularColumnSelected(section, colKey) {
                return Array.isArray(section.tabularColumns) && section.tabularColumns.includes(colKey);
            },

            // Live section data computation
            sectionRows(section) {
                return applyCombinedFilters(
                    this.rows,
                    this.globalFilters,
                    this.globalFilterLogic,
                    section.filters,
                    section.filterLogic
                );
            },

            matrixData(section) {
                return aggregateMatrix(this.sectionRows(section), section);
            },

            tabularData(section) {
                return aggregateTabular(this.sectionRows(section), section);
            },

            barData(section) {
                return aggregateBar(this.sectionRows(section), section);
            },

            badgeVariantForStatus(status) {
                const s = String(status || '').toLowerCase();
                if (s === 'active' || s === 'completed') return 'active';
                if (s === 'expiring' || s === 'pending') return 'in-progress';
                if (s === 'expired' || s === 'closed') return 'danger';
                return 'neutral';
            },

            getSectionMetaSummary(section, count) {
                if (!section) return '';
                if (section.type === 'matrix') {
                    const valOpt = MATRIX_VALUE_OPTIONS.find((v) => v.key === section.matrixValue);
                    const cols = section.colField === 'none' ? 'Single Column' : this.fieldLabel(section.colField);
                    return `${this.fieldLabel(section.rowField)} × ${cols} · ${valOpt?.shortLabel || 'Count'} · ${count} dealer${count === 1 ? '' : 's'}`;
                }
                if (section.type === 'tabular') {
                    const grp = section.groupBy === 'none' ? 'Flat list' : `Grouped by ${this.fieldLabel(section.groupBy)}`;
                    const colCount = ensureLockedDealerColumn(section.tabularColumns, section.primaryField || 'dealer').length;
                    return `${grp} · ${colCount} columns · ${count} dealer${count === 1 ? '' : 's'}`;
                }
                const metricOpt = BAR_METRIC_OPTIONS.find((v) => v.key === section.barMetric);
                return `${metricOpt?.shortLabel || 'Count'} by ${this.fieldLabel(section.barCategory)} · ${count} dealer${count === 1 ? '' : 's'}`;
            },

            sectionTypeBadgeClass(type) {
                if (type === 'tabular') return 'is-tabular';
                if (type === 'bar') return 'is-bar';
                return 'is-matrix';
            },

            sectionTypeLabel(type) {
                if (type === 'tabular') return 'Tabular';
                if (type === 'bar') return 'Bar Chart';
                return 'Matrix';
            },

            describeFilterRule(rule) {
                if (!rule || !rule.field || !Array.isArray(rule.values) || rule.values.length === 0) return '';
                const label = this.fieldLabel(rule.field);
                const op = rule.operator === 'is_none' ? '≠' : '=';
                const vals = rule.values.map((v) => {
                    if (BOOLEAN_FILTER_FIELDS.has(rule.field)) {
                        return normalizeBooleanValue(v) ? 'Yes' : 'No';
                    }
                    return String(v);
                });
                const summary = vals.length > 2 ? `${vals.slice(0, 2).join(', ')} +${vals.length - 2}` : vals.join(', ');
                return `${label} ${op} ${summary}`;
            },

            // Drill-down (embedded in preview modal when open, otherwise modal)
            handleDataPointClick(title, subtitle, rows) {
                const dialog = typeof document !== 'undefined' ? document.getElementById('dnd-reports-section-preview-dialog') : null;
                if (dialog && dialog.open) {
                    this.previewDrillData = {
                        title,
                        subtitle,
                        rows: Array.isArray(rows) ? rows : [],
                    };
                    return;
                }
                this.openDrilldown(title, subtitle, rows);
            },

            openDrilldown(title, subtitle, rows) {
                this.drilldown = {
                    title,
                    subtitle,
                    rows: Array.isArray(rows) ? rows : [],
                    search: '',
                };
                openNativeDialog('dnd-reports-drilldown-dialog');
            },

            // Previews
            openSectionPreview(section) {
                this.previewSection = section;
                this.previewDrillData = null;
                openNativeDialog('dnd-reports-section-preview-dialog');
            },

            prevPreviewSection() {
                const idx = this.previewSectionIndex;
                if (idx > 0) {
                    this.previewSection = this.sections[idx - 1];
                    this.previewDrillData = null;
                }
            },

            nextPreviewSection() {
                const idx = this.previewSectionIndex;
                if (idx >= 0 && idx < this.sections.length - 1) {
                    this.previewSection = this.sections[idx + 1];
                    this.previewDrillData = null;
                }
            },

            openFullPreview(selectedIds = null) {
                this.fullPreviewIds = Array.isArray(selectedIds) ? selectedIds.slice() : null;
                openNativeDialog('dnd-reports-full-preview-dialog');
            },

            // Payload builder (matches frozen contract §6.4 / §6.5)
            serializeConfig() {
                const cleanSections = this.sections.map((s) => {
                    const common = {
                        id: s.id,
                        viewType: s.type,
                        title: s.title,
                        isCustomTitle: Boolean(s.isCustomTitle),
                        filterLogic: s.filterLogic || 'AND',
                        filters: (s.filters || [])
                            .filter((f) => f.field && Array.isArray(f.values) && f.values.length > 0)
                            .map((f) => ({
                                field: f.field,
                                operator: f.operator || 'is_any',
                                values: f.values,
                            })),
                    };
                    if (s.type === 'matrix') {
                        return {
                            ...common,
                            rowField: s.rowField,
                            colField: s.colField,
                            matrixValue: s.matrixValue === 'checkmark' && s.rowField !== 'dealer' ? 'count' : s.matrixValue,
                        };
                    }
                    if (s.type === 'tabular') {
                        return {
                            ...common,
                            groupBy: s.groupBy,
                            primaryField: s.primaryField || 'dealer',
                            tabularColumns: ensureLockedDealerColumn(s.tabularColumns, s.primaryField || 'dealer'),
                            sortBy: s.sortBy,
                            sortDir: s.sortDir,
                            showTotals: Boolean(s.showTotals),
                        };
                    }
                    return {
                        ...common,
                        barCategory: s.barCategory,
                        barMetric: s.barMetric,
                        barOrientation: s.barOrientation,
                        barSortBy: s.barSortBy,
                        barSortDir: s.barSortDir,
                        barLimit: s.barLimit,
                    };
                });

                return {
                    schemaVersion: 1,
                    title: this.reportTitle,
                    globalFilterLogic: this.globalFilterLogic,
                    globalFilters: this.globalFilters
                        .filter((f) => f.field && Array.isArray(f.values) && f.values.length > 0)
                        .map((f) => ({
                            field: f.field,
                            operator: f.operator || 'is_any',
                            values: f.values,
                        })),
                    sections: cleanSections,
                };
            },

            // Presets
            loadPreset(preset) {
                if (!preset) return;
                const { config, warnings } = sanitizeReportConfig(preset.config || preset.config_json || {}, {
                    allowDealerStatus: this.features.dealerOperationalStatus,
                });
                this.reportTitle = config.title || preset.name || this.reportTitle;
                this.globalFilters = config.globalFilters;
                this.globalFilterLogic = config.globalFilterLogic;
                this.sections = config.sections.length > 0 ? config.sections : createDefaultSections();
                this.activePresetId = preset.id;
                this.showPresetsMenu = false;
                if (warnings.length > 0) {
                    this.warnings = [...new Set([...this.warnings, ...warnings])];
                    this.showToast(`Loaded "${preset.name}" with ${warnings.length} compatibility adjustment(s).`, 'warning');
                } else {
                    this.showToast(`Loaded preset "${preset.name}".`, 'success');
                }
            },

            openSavePresetDialog(mode = 'create') {
                const existing = mode === 'update' ? this.presets.find((p) => p.id === this.activePresetId) : null;
                this.savePresetForm = {
                    mode: existing ? 'update' : 'create',
                    id: existing?.id || null,
                    name: existing?.name || this.reportTitle,
                    description: existing?.description || '',
                    scope: existing?.scope || 'personal',
                    saving: false,
                    error: '',
                };
                openNativeDialog('dnd-reports-save-preset-dialog');
            },

            async submitSavePreset() {
                const name = this.savePresetForm.name.trim();
                if (!name) {
                    this.savePresetForm.error = 'Enter a preset name.';
                    return;
                }
                this.savePresetForm.saving = true;
                this.savePresetForm.error = '';

                const isUpdate = this.savePresetForm.mode === 'update' && this.savePresetForm.id;
                const url = isUpdate
                    ? `${this.urls.presetsBase}/${this.savePresetForm.id}`
                    : this.urls.presetsStore;
                const method = isUpdate ? 'PATCH' : 'POST';

                try {
                    const res = await fetch(url, {
                        method,
                        headers: {
                            'Content-Type': 'application/json',
                            Accept: 'application/json',
                            'X-CSRF-TOKEN': getCsrfToken(),
                        },
                        body: JSON.stringify({
                            name,
                            description: this.savePresetForm.description.trim() || null,
                            scope: this.permissions.canManageSharedPresets ? this.savePresetForm.scope : 'personal',
                            config: this.serializeConfig(),
                        }),
                    });
                    const data = await res.json().catch(() => ({}));
                    if (!res.ok) {
                        this.savePresetForm.error = data.message || 'Could not save preset.';
                        return;
                    }
                    const saved = data.preset || data;
                    if (isUpdate) {
                        const idx = this.presets.findIndex((p) => p.id === saved.id);
                        if (idx >= 0) this.presets.splice(idx, 1, saved);
                    } else {
                        this.presets.unshift(saved);
                    }
                    this.activePresetId = saved.id;
                    closeNativeDialog('dnd-reports-save-preset-dialog');
                    this.showToast(`Saved preset "${saved.name}".`, 'success');
                } catch {
                    this.savePresetForm.error = 'Network error while saving preset.';
                } finally {
                    this.savePresetForm.saving = false;
                }
            },

            pendingDeletePreset: null,
            deletingPreset: false,

            requestDeletePreset(preset) {
                if (!preset?.id) return;
                this.pendingDeletePreset = preset;
                document.getElementById('dndReportsDeletePresetDialog')?.showModal();
            },

            async confirmDeletePreset() {
                const preset = this.pendingDeletePreset;
                if (!preset?.id || this.deletingPreset) return;
                this.deletingPreset = true;
                try {
                    const res = await fetch(`${this.urls.presetsBase}/${preset.id}`, {
                        method: 'DELETE',
                        headers: {
                            Accept: 'application/json',
                            'X-CSRF-TOKEN': getCsrfToken(),
                        },
                    });
                    if (!res.ok) {
                        const data = await res.json().catch(() => ({}));
                        this.showToast(data.message || 'Could not delete preset.', 'error');
                        return;
                    }
                    this.presets = this.presets.filter((p) => p.id !== preset.id);
                    if (this.activePresetId === preset.id) this.activePresetId = null;
                    document.getElementById('dndReportsDeletePresetDialog')?.close();
                    this.pendingDeletePreset = null;
                    this.showToast(`Deleted preset "${preset.name}".`, 'success');
                } catch {
                    this.showToast('Network error while deleting preset.', 'error');
                } finally {
                    this.deletingPreset = false;
                }
            },

            async deletePreset(preset) {
                this.requestDeletePreset(preset);
            },

            // Multi-Type Bulk Add Modal
            openBulkAddDialog() {
                this.bulkAddState = {
                    activeTab: 'matrix',
                    stagedQueue: [],
                    matrixRow: 'region',
                    matrixValue: 'count',
                    tabColPreset: 'standard',
                    tabShowTotals: true,
                    barMetric: 'sum_rent',
                    barOrientation: 'horizontal',
                    savingPack: false,
                    packName: '',
                    packScope: 'personal',
                    packError: '',
                    saving: false,
                };
                openNativeDialog('dnd-reports-bulk-add-dialog');
            },

            bulkSignature(item) {
                const type = item.viewType || item.type;
                if (type === 'matrix') {
                    return `matrix:${item.rowField}:${item.colField}:${item.matrixValue}`;
                }
                if (type === 'tabular') {
                    return `tabular:${item.groupBy || 'none'}:${item.columnPreset || 'standard'}`;
                }
                return `bar:${item.barCategory}:${item.barMetric}:${item.barOrientation || 'horizontal'}`;
            },

            bulkItemExists(item) {
                const sig = this.bulkSignature(item);
                return this.sections.some((s) => this.bulkSignature(s) === sig);
            },

            bulkItemStaged(item) {
                const sig = this.bulkSignature(item);
                return this.bulkAddState.stagedQueue.some((q) => this.bulkSignature(q) === sig);
            },

            toggleBulkStagedItem(item) {
                const sig = this.bulkSignature(item);
                const idx = this.bulkAddState.stagedQueue.findIndex((q) => this.bulkSignature(q) === sig);
                if (idx >= 0) {
                    this.bulkAddState.stagedQueue.splice(idx, 1);
                } else {
                    this.bulkAddState.stagedQueue.push({ ...item });
                }
            },

            loadBulkPackIntoQueue(pack) {
                const rawItems = Array.isArray(pack?.items)
                    ? pack.items
                    : Array.isArray(pack?.config?.sections)
                        ? pack.config.sections
                        : [];
                const seen = new Set(this.bulkAddState.stagedQueue.map((q) => this.bulkSignature(q)));
                let added = 0;
                for (const item of rawItems) {
                    const normalized = {
                        ...item,
                        viewType: item.viewType || item.type || 'matrix',
                    };
                    const sig = this.bulkSignature(normalized);
                    if (seen.has(sig) || this.bulkItemExists(normalized)) continue;
                    seen.add(sig);
                    this.bulkAddState.stagedQueue.push(normalized);
                    added += 1;
                }
                if (added === 0) {
                    this.showToast(`All sections in "${pack.name}" are already added or queued.`, 'info');
                }
            },

            getBulkQueuedLabel(item) {
                const type = item.viewType || item.type;
                if (type === 'matrix') {
                    return item.colField === 'none'
                        ? `${this.fieldLabel(item.rowField)} Summary`
                        : `${this.fieldLabel(item.rowField)} × ${this.fieldLabel(item.colField)}`;
                }
                if (type === 'tabular') {
                    return item.groupBy === 'none'
                        ? 'Flat Dealer Directory'
                        : `Directory by ${this.fieldLabel(item.groupBy)}`;
                }
                const m = BAR_METRIC_OPTIONS.find((o) => o.key === item.barMetric);
                return `${m?.shortLabel || 'Count'} by ${this.fieldLabel(item.barCategory)}`;
            },

            buildSectionFromBulkItem(item, index = 0) {
                const id = `sec-${Date.now()}-${index}-${Math.random().toString(36).slice(2, 6)}`;
                const type = item.viewType || item.type || 'matrix';
                const common = {
                    id,
                    type,
                    description: '',
                    collapsed: false,
                    filterLogic: item.filterLogic || 'AND',
                    filters: Array.isArray(item.filters) ? JSON.parse(JSON.stringify(item.filters)) : [],
                };
                if (type === 'matrix') {
                    const rowField = item.rowField || 'region';
                    const colField = item.colField || 'leaseStatus';
                    const matrixValue = item.matrixValue === 'checkmark' && rowField !== 'dealer' ? 'count' : (item.matrixValue || 'count');
                    return {
                        ...common,
                        title: item.title || (colField === 'none'
                            ? `${this.fieldLabel(rowField)} Summary`
                            : `${this.fieldLabel(rowField)} × ${this.fieldLabel(colField)}`),
                        rowField,
                        colField,
                        matrixValue,
                    };
                }
                if (type === 'tabular') {
                    const preset = TABULAR_COLUMN_PRESETS.find((p) => p.key === item.columnPreset) || TABULAR_COLUMN_PRESETS[0];
                    const groupBy = item.groupBy || 'none';
                    return {
                        ...common,
                        title: item.title || (groupBy === 'none'
                            ? 'Dealer Directory'
                            : `Dealer Directory by ${this.fieldLabel(groupBy)}`),
                        groupBy,
                        tabularColumns: ensureLockedDealerColumn(item.tabularColumns || preset.columns),
                        sortBy: item.sortBy || 'dealer',
                        sortDir: item.sortDir || 'asc',
                        showTotals: item.showTotals !== false,
                    };
                }
                const barCategory = item.barCategory || 'region';
                const barMetric = item.barMetric || 'sum_rent';
                const metricMeta = BAR_METRIC_OPTIONS.find((m) => m.key === barMetric);
                return {
                    ...common,
                    title: item.title || `${metricMeta?.shortLabel || 'Count'} by ${this.fieldLabel(barCategory)}`,
                    barCategory,
                    barMetric,
                    barOrientation: item.barOrientation === 'vertical' ? 'vertical' : 'horizontal',
                    barSortBy: item.barSortBy || 'value',
                    barSortDir: item.barSortDir || (barMetric === 'avg_validity' ? 'asc' : 'desc'),
                    barLimit: item.barLimit || 'all',
                };
            },

            commitBulkAddQueue() {
                if (this.bulkAddState.stagedQueue.length === 0) return;
                const appended = this.bulkAddState.stagedQueue.map((it, idx) => this.buildSectionFromBulkItem(it, idx));
                this.sections.push(...appended);
                closeNativeDialog('dnd-reports-bulk-add-dialog');
                this.showToast(`Added ${appended.length} section${appended.length === 1 ? '' : 's'}.`, 'success');
            },

            async submitSaveStagedPack() {
                const name = this.bulkAddState.packName.trim();
                if (!name) {
                    this.bulkAddState.packError = 'Enter a pack name.';
                    return;
                }
                if (this.bulkAddState.stagedQueue.length === 0) {
                    this.bulkAddState.packError = 'Queue at least one section first.';
                    return;
                }
                this.bulkAddState.saving = true;
                this.bulkAddState.packError = '';
                const builtSections = this.bulkAddState.stagedQueue.map((it, idx) => this.buildSectionFromBulkItem(it, idx));
                try {
                    const res = await fetch(this.urls.bulkPacksStore, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            Accept: 'application/json',
                            'X-CSRF-TOKEN': getCsrfToken(),
                        },
                        body: JSON.stringify({
                            name,
                            description: null,
                            scope: this.permissions.canManageSharedPresets ? this.bulkAddState.packScope : 'personal',
                            config: {
                                schemaVersion: 1,
                                sections: builtSections.map((s) => ({
                                    ...s,
                                    viewType: s.type,
                                })),
                            },
                        }),
                    });
                    const data = await res.json().catch(() => ({}));
                    if (!res.ok) {
                        this.bulkAddState.packError = data.message || 'Could not save bulk pack.';
                        return;
                    }
                    const saved = data.bulkPack || data;
                    this.bulkPacks.unshift(saved);
                    this.bulkAddState.packName = '';
                    this.bulkAddState.savingPack = false;
                    this.showToast(`Saved bulk pack "${saved.name}".`, 'success');
                } catch {
                    this.bulkAddState.packError = 'Network error while saving bulk pack.';
                } finally {
                    this.bulkAddState.saving = false;
                }
            },

            // Export
            openExportDialog(format = 'pdf') {
                const nonEmptyIds = this.sections
                    .filter((s) => this.sectionRows(s).length > 0)
                    .map((s) => s.id);
                this.exportForm.title = this.reportTitle;
                this.exportForm.filename = slugifyFilename(this.reportTitle);
                this.exportForm.format = format;
                this.exportForm.selectedIds = nonEmptyIds.length > 0 ? nonEmptyIds : this.sections.map((s) => s.id);
                this.exportForm.error = '';
                openNativeDialog('dnd-reports-export-dialog');
            },

            toggleExportSection(id) {
                const idx = this.exportForm.selectedIds.indexOf(id);
                if (idx >= 0) {
                    this.exportForm.selectedIds.splice(idx, 1);
                } else {
                    this.exportForm.selectedIds.push(id);
                }
            },

            selectAllExportSections() {
                this.exportForm.selectedIds = this.sections.map((s) => s.id);
            },

            clearExportSections() {
                this.exportForm.selectedIds = [];
            },

            previewFullReportFromExport() {
                if (this.exportForm.selectedIds.length === 0) return;
                this.openFullPreview(this.exportForm.selectedIds);
            },

            async submitExport() {
                if (this.exportForm.submitting) return;
                if (this.exportForm.selectedIds.length === 0) {
                    this.exportForm.error = 'Select at least one section to export.';
                    return;
                }
                this.exportForm.submitting = true;
                this.exportForm.error = '';

                const config = this.serializeConfig();
                const selectedSet = new Set(this.exportForm.selectedIds);
                const selectedSections = config.sections.filter((s) => selectedSet.has(s.id));
                const payload = {
                    title: (this.exportForm.title || this.reportTitle).trim(),
                    filename: slugifyFilename(this.exportForm.filename || this.reportTitle),
                    format: this.exportForm.format,
                    orientation: this.exportForm.orientation,
                    oneSheetPerSection: Boolean(this.exportForm.oneSheetPerSection),
                    includeSummarySheet: Boolean(this.exportForm.includeSummarySheet),
                    globalFilters: config.globalFilters,
                    globalFilterLogic: config.globalFilterLogic,
                    sections: selectedSections,
                };

                try {
                    const res = await fetch(this.urls.export, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            Accept: 'application/json',
                            'X-CSRF-TOKEN': getCsrfToken(),
                        },
                        body: JSON.stringify(payload),
                    });
                    const data = await res.json().catch(() => ({}));
                    if (!res.ok || !data?.job?.downloadUrl) {
                        const msg = data.message || `Export failed (HTTP ${res.status}).`;
                        this.exportForm.error = msg;
                        this.showToast(msg, 'error');
                        return;
                    }
                    const job = data.job;
                    const link = document.createElement('a');
                    link.href = job.downloadUrl;
                    link.setAttribute('download', job.fileName || `dnd-report.${payload.format}`);
                    document.body.appendChild(link);
                    link.click();
                    link.remove();

                    if (this.historyState.loadedOnce) {
                        this.historyState.jobs.unshift(job);
                        this.historyState.total += 1;
                    }
                    closeNativeDialog('dnd-reports-export-dialog');
                    this.showToast(`Exported "${job.fileName || payload.title}".`, 'success');
                } catch {
                    const msg = 'Network error while generating export.';
                    this.exportForm.error = msg;
                    this.showToast(msg, 'error');
                } finally {
                    this.exportForm.submitting = false;
                }
            },

            // History drawer (gated by features.historyUi)
            async openHistoryDrawer() {
                if (!this.features.historyUi) return;
                openNativeDialog('dnd-reports-history-drawer');
                await this.refreshHistory();
            },

            async refreshHistory() {
                if (!this.features.historyUi || !this.urls.history) return;
                this.historyState.loading = true;
                this.historyState.error = '';
                try {
                    const res = await fetch(this.urls.history, {
                        headers: { Accept: 'application/json' },
                    });
                    const data = await res.json().catch(() => ({}));
                    if (!res.ok) {
                        this.historyState.error = data.message || 'Could not load export history.';
                        return;
                    }
                    this.historyState.jobs = Array.isArray(data.jobs) ? data.jobs : [];
                    this.historyState.total = Number(data?.meta?.total ?? this.historyState.jobs.length);
                    this.historyState.loadedOnce = true;
                } catch {
                    this.historyState.error = 'Network error while loading export history.';
                } finally {
                    this.historyState.loading = false;
                }
            },
        };
    });
}

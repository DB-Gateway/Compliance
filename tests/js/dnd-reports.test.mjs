import test from 'node:test';
import assert from 'node:assert/strict';

import {
    evaluateFilterRule,
    applySectionFilters,
    applyCombinedFilters,
    sanitizeReportConfig,
    ensureLockedDealerColumn,
    aggregateMatrix,
    aggregateTabular,
    aggregateBar,
} from '../../resources/js/ui/dnd-reports.js';

const SAMPLE_ROWS = [
    {
        id: 1,
        referenceCode: 'DLR-001',
        dealer: 'Metro Auto Makati',
        dealerUrl: '/dnd/dealer-development/1/completed',
        company: 'AutoNation PH Corp.',
        region: 'NCR District 1',
        city: 'Makati City',
        facilityClass: '3S',
        facilityType: 'Main Facility',
        facilityHub: 'Standalone',
        ownership: 'Leased',
        dealerStatus: 'Active',
        applicationStatus: 'Completed',
        currentStage: 'Project Plan',
        leaseId: 101,
        leaseUrl: '/dnd/dealer-development/leases/101',
        leaseStatus: 'Active',
        renewalIntent: 'Renew Lease',
        expiryWindow: '≤ 12 mos',
        leaseTermBand: '5+ yrs',
        preTerminated: false,
        sharedLease: false,
        leaseExpiry: '2027-08-15',
        remainingValidityDays: 229,
        remainingValidityLabel: '7 Months, 17 Days',
        monthlyRent: 400000,
    },
    {
        id: 2,
        referenceCode: 'DLR-002',
        dealer: 'Manila Bay Motors',
        dealerUrl: '/dnd/dealer-development/2/completed',
        company: 'AutoNation PH Corp.',
        region: 'NCR District 1',
        city: 'Manila',
        facilityClass: '3S',
        facilityType: 'Main Facility',
        facilityHub: 'Otis hub',
        ownership: 'Leased',
        dealerStatus: 'Active',
        applicationStatus: 'Completed',
        currentStage: 'Lease Documents',
        leaseId: 202, // Shared lease with DLR-003
        leaseUrl: '/dnd/dealer-development/leases/202',
        leaseStatus: 'Expiring',
        renewalIntent: 'Renew Lease',
        expiryWindow: '≤ 3 mos',
        leaseTermBand: '3–5 yrs',
        preTerminated: false,
        sharedLease: true,
        leaseExpiry: '2027-01-16',
        remainingValidityDays: 18,
        remainingValidityLabel: '18 Days',
        monthlyRent: 300000,
    },
    {
        id: 3,
        referenceCode: 'DLR-003',
        dealer: 'Pasig East Motors',
        dealerUrl: '/dnd/dealer-development/3/edit',
        company: 'Metro Mobility Group Inc.',
        region: 'NCR District 1',
        city: 'Pasig City',
        facilityClass: '2S',
        facilityType: 'Satellite',
        facilityHub: 'Otis hub',
        ownership: 'Leased',
        dealerStatus: 'Active',
        applicationStatus: 'Pending',
        currentStage: 'Lease Documents',
        leaseId: 202, // Shared lease with DLR-002
        leaseUrl: '/dnd/dealer-development/leases/202',
        leaseStatus: 'Expiring',
        renewalIntent: 'Renew Lease',
        expiryWindow: '≤ 3 mos',
        leaseTermBand: '3–5 yrs',
        preTerminated: false,
        sharedLease: true,
        leaseExpiry: '2027-01-16',
        remainingValidityDays: 18,
        remainingValidityLabel: '18 Days',
        monthlyRent: 300000,
    },
    {
        id: 4,
        referenceCode: 'DLR-004',
        dealer: 'Alabang South Auto',
        dealerUrl: '/dnd/dealer-development/4/completed',
        company: 'AutoNation PH Corp.',
        region: 'NCR District 4',
        city: 'Muntinlupa City',
        facilityClass: '3S',
        facilityType: 'Main Facility',
        facilityHub: 'Standalone',
        ownership: 'Owned',
        dealerStatus: 'Active',
        applicationStatus: 'Completed',
        currentStage: 'Site Details',
        leaseId: null,
        leaseUrl: null,
        leaseStatus: 'Not available',
        renewalIntent: null,
        expiryWindow: null,
        leaseTermBand: null,
        preTerminated: false,
        sharedLease: false,
        leaseExpiry: null,
        remainingValidityDays: null,
        remainingValidityLabel: null,
        monthlyRent: null,
    },
    {
        id: 5,
        referenceCode: 'DLR-005',
        dealer: 'Dagupan Coastal Motors',
        dealerUrl: '/dnd/dealer-development/5/edit',
        company: 'Northern Luzon Motors Corp.',
        region: 'North Luzon',
        city: 'Dagupan City',
        facilityClass: '1S',
        facilityType: 'Satellite',
        facilityHub: 'Standalone',
        ownership: 'Leased',
        dealerStatus: 'Closed',
        applicationStatus: 'Pending',
        currentStage: 'Lease Documents',
        leaseId: 303,
        leaseUrl: '/dnd/dealer-development/leases/303',
        leaseStatus: 'Expired',
        renewalIntent: 'End Lease',
        expiryWindow: 'Expired',
        leaseTermBand: '< 1 yr',
        preTerminated: true,
        sharedLease: false,
        leaseExpiry: '2026-12-15',
        remainingValidityDays: -14,
        remainingValidityLabel: 'Expired',
        monthlyRent: null, // Expired lease has null current_rent
    },
];

test('evaluateFilterRule handles is_any, is_none, and boolean fields', () => {
    assert.equal(
        evaluateFilterRule(SAMPLE_ROWS[0], { field: 'region', operator: 'is_any', values: ['NCR District 1'] }),
        true
    );
    assert.equal(
        evaluateFilterRule(SAMPLE_ROWS[3], { field: 'region', operator: 'is_any', values: ['NCR District 1'] }),
        false
    );
    assert.equal(
        evaluateFilterRule(SAMPLE_ROWS[3], { field: 'region', operator: 'is_none', values: ['NCR District 1'] }),
        true
    );
    assert.equal(
        evaluateFilterRule(SAMPLE_ROWS[1], { field: 'sharedLease', operator: 'is_any', values: [true] }),
        true
    );
    assert.equal(
        evaluateFilterRule(SAMPLE_ROWS[0], { field: 'sharedLease', operator: 'is_any', values: [true] }),
        false
    );
    assert.equal(
        evaluateFilterRule(SAMPLE_ROWS[4], { field: 'preTerminated', operator: 'is_any', values: ['true'] }),
        true
    );
    assert.equal(
        evaluateFilterRule(SAMPLE_ROWS[0], { field: 'preTerminated', operator: 'is_any', values: ['Yes'] }),
        false
    );
    assert.equal(
        evaluateFilterRule(SAMPLE_ROWS[3], { field: 'renewalIntent', operator: 'is_any', values: ['Renew Lease'] }),
        false
    );
    assert.equal(
        evaluateFilterRule(SAMPLE_ROWS[3], { field: 'renewalIntent', operator: 'is_none', values: ['Renew Lease'] }),
        true
    );
});

test('applySectionFilters respects AND and OR logic', () => {
    const filters = [
        { field: 'region', operator: 'is_any', values: ['NCR District 1'] },
        { field: 'ownership', operator: 'is_any', values: ['Owned'] },
    ];

    assert.equal(applySectionFilters(SAMPLE_ROWS, filters, 'AND').length, 0);
    assert.equal(applySectionFilters(SAMPLE_ROWS, filters, 'OR').length, 4);
    assert.equal(applySectionFilters(SAMPLE_ROWS, [], 'AND').length, SAMPLE_ROWS.length);
});

test('applyCombinedFilters composes global and section filters', () => {
    const globalFilters = [{ field: 'ownership', operator: 'is_any', values: ['Leased'] }];
    const sectionFilters = [
        { field: 'leaseStatus', operator: 'is_any', values: ['Active'] },
        { field: 'preTerminated', operator: 'is_any', values: [true] },
    ];

    const result = applyCombinedFilters(SAMPLE_ROWS, globalFilters, 'AND', sectionFilters, 'OR');
    assert.deepEqual(
        result.map((row) => row.id),
        [1, 5]
    );
});

test('ensureLockedDealerColumn always keeps dealer locked at index 0', () => {
    assert.deepEqual(ensureLockedDealerColumn(['region', 'leaseStatus']), ['dealer', 'region', 'leaseStatus']);
    assert.deepEqual(ensureLockedDealerColumn(['region', 'dealer', 'monthlyRent', 'dealer']), [
        'dealer',
        'region',
        'monthlyRent',
    ]);
    assert.deepEqual(ensureLockedDealerColumn([]), ['dealer']);
});

test('sanitizeReportConfig removes forbidden/deferred keys and emits warnings', () => {
    const dirty = {
        schemaVersion: 1,
        globalFilters: [
            { field: 'lessor', operator: 'is_any', values: ['Ayala'] },
            { field: 'dealerStatus', operator: 'is_any', values: ['Active'] },
            { field: 'region', operator: 'is_any', values: ['NCR District 1'] },
        ],
        globalFilterLogic: 'AND',
        sections: [
            {
                id: 'sec-1',
                type: 'matrix',
                title: 'Legacy Matrix',
                rowField: 'permitCompliance',
                colField: 'document',
                matrixValue: 'checkmark',
                filters: [{ field: 'permitCompliance', operator: 'is_any', values: ['Compliant'] }],
                filterLogic: 'AND',
            },
            {
                id: 'sec-2',
                type: 'tabular',
                title: 'Legacy Table',
                groupBy: 'lessor',
                tabularColumns: ['region', 'lessor', 'permitCompliance', 'dealer', 'monthlyRent'],
                sortBy: 'lessor',
                sortDir: 'asc',
                showTotals: true,
                filters: [],
                filterLogic: 'AND',
            },
        ],
    };

    const { config, warnings } = sanitizeReportConfig(dirty, { allowDealerStatus: false });

    assert.equal(config.globalFilters.length, 1);
    assert.equal(config.globalFilters[0].field, 'region');

    assert.equal(config.sections[0].rowField, 'region');
    assert.equal(config.sections[0].colField, 'leaseStatus');
    // rowField is not 'dealer', so checkmark must fall back to 'count'
    assert.equal(config.sections[0].matrixValue, 'count');
    assert.equal(config.sections[0].filters.length, 0);

    assert.equal(config.sections[1].groupBy, 'none');
    assert.deepEqual(config.sections[1].tabularColumns, ['dealer', 'region', 'monthlyRent']);
    assert.equal(config.sections[1].sortBy, 'dealer');
    assert.ok(warnings.length >= 3, 'Expected warnings for sanitized legacy keys');
});

test('aggregateMatrix deduplicates shared leases and excludes null rent from avg_rent', () => {
    const countMatrix = aggregateMatrix(SAMPLE_ROWS, {
        rowField: 'region',
        colField: 'none',
        matrixValue: 'count',
    });
    const ncrCount = countMatrix.rows.find((r) => r.key === 'NCR District 1');
    assert.equal(ncrCount.cells[0].value, 3);

    const leaseCountMatrix = aggregateMatrix(SAMPLE_ROWS, {
        rowField: 'region',
        colField: 'none',
        matrixValue: 'lease_count',
    });
    const ncrLeaseCount = leaseCountMatrix.rows.find((r) => r.key === 'NCR District 1');
    // DLR-002 and DLR-003 share leaseId 202 => 2 unique leases (101 and 202)
    assert.equal(ncrLeaseCount.cells[0].value, 2);

    const sumRentMatrix = aggregateMatrix(SAMPLE_ROWS, {
        rowField: 'region',
        colField: 'none',
        matrixValue: 'sum_rent',
    });
    const ncrSumRent = sumRentMatrix.rows.find((r) => r.key === 'NCR District 1');
    // 400000 (lease 101) + 300000 (lease 202 counted ONCE) = 700000
    assert.equal(ncrSumRent.cells[0].value, 700000);
    const ownedSumRent = sumRentMatrix.rows.find((r) => r.key === 'NCR District 4');
    assert.equal(ownedSumRent.cells[0].value, null);

    const avgRentMatrix = aggregateMatrix(SAMPLE_ROWS, {
        rowField: 'ownership',
        colField: 'none',
        matrixValue: 'avg_rent',
    });
    const leasedAvg = avgRentMatrix.rows.find((r) => r.key === 'Leased');
    // Unique leases with non-null rent: 101 (400k), 202 (300k); 303 has null rent and is excluded!
    assert.equal(leasedAvg.cells[0].value, 350000);
    const ownedAvg = avgRentMatrix.rows.find((r) => r.key === 'Owned');
    assert.equal(ownedAvg.cells[0].value, null);

    const avgValidityMatrix = aggregateMatrix(SAMPLE_ROWS, {
        rowField: 'region',
        colField: 'none',
        matrixValue: 'avg_validity',
    });
    const ncrAvgValidity = avgValidityMatrix.rows.find((r) => r.key === 'NCR District 1');
    // Unique leases: 101 (229) and 202 (18) => (229 + 18) / 2 = 123.5
    assert.equal(ncrAvgValidity.cells[0].value, 123.5);

    const checkmarkMatrix = aggregateMatrix(SAMPLE_ROWS, {
        rowField: 'dealer',
        colField: 'leaseStatus',
        matrixValue: 'checkmark',
    });
    const metroRow = checkmarkMatrix.rows.find((r) => r.key === 'Metro Auto Makati');
    const activeCell = metroRow.cells.find((c) => c.colKey === 'Active');
    const expiredCell = metroRow.cells.find((c) => c.colKey === 'Expired');
    assert.equal(activeCell.value, true);
    assert.equal(expiredCell.value, false);
});

test('aggregateTabular deduplicates rent totals by leaseId and enforces locked dealer column', () => {
    const result = aggregateTabular(SAMPLE_ROWS, {
        groupBy: 'region',
        tabularColumns: ['region', 'monthlyRent', 'leaseExpiry'],
        sortBy: 'monthlyRent',
        sortDir: 'desc',
        showTotals: true,
    });

    assert.equal(result.columns[0].key, 'dealer');
    // Unique leases across SAMPLE_ROWS: 101 (400k), 202 (300k), 303 (null) => total 700,000
    assert.equal(result.totals.monthlyRent, 700000);
    assert.equal(result.totals.uniqueLeaseCount, 3);
    assert.equal(result.totals.dealerCount, 5);

    const ncrGroup = result.groups.find((g) => g.label === 'NCR District 1');
    assert.equal(ncrGroup.subtotal.monthlyRent, 700000);
    assert.equal(ncrGroup.subtotal.uniqueLeaseCount, 2);
});

test('aggregateBar deduplicates shared leases, excludes null rent from avg_rent, and applies sort/limit', () => {
    const result = aggregateBar(SAMPLE_ROWS, {
        barCategory: 'region',
        barMetric: 'sum_rent',
        barSortBy: 'value',
        barSortDir: 'desc',
        barLimit: 'top_5',
    });

    assert.equal(result.items[0].key, 'NCR District 1');
    assert.equal(result.items[0].value, 700000);
    assert.equal(result.total, 700000);

    const limited = aggregateBar(SAMPLE_ROWS, {
        barCategory: 'dealer',
        barMetric: 'lease_count',
        barSortBy: 'value',
        barSortDir: 'desc',
        barLimit: 'top_5',
    });
    assert.equal(limited.items.length, 5);
});

test('aggregateMatrix includes canonical default columns even when options have 0 matching rows', () => {
    const activeOnly = [SAMPLE_ROWS[0]]; // Only NCR District 1, 3S, Main Facility, Active, Leased

    const statusMatrix = aggregateMatrix(activeOnly, {
        rowField: 'region',
        colField: 'dealerStatus',
        matrixValue: 'count',
    });
    assert.deepEqual(statusMatrix.columns, ['Active', 'Closed']);
    const closedCell = statusMatrix.rows[0].cells.find((c) => c.colKey === 'Closed');
    assert.equal(closedCell.value, 0);
    assert.equal(closedCell.count, 0);

    const classMatrix = aggregateMatrix(activeOnly, {
        rowField: 'region',
        colField: 'facilityClass',
        matrixValue: 'sum_rent',
    });
    assert.deepEqual(classMatrix.columns, [
        '3S',
        '2S',
        '1S',
        'Mall Inline',
        'Car Display only',
        'Service only',
        'Stock Yard',
    ]);
    const mallCell = classMatrix.rows[0].cells.find((c) => c.colKey === 'Mall Inline');
    assert.equal(mallCell.value, null);
    assert.equal(mallCell.count, 0);

    const typeMatrix = aggregateMatrix(activeOnly, {
        rowField: 'region',
        colField: 'facilityType',
        matrixValue: 'count',
    });
    assert.deepEqual(typeMatrix.columns, ['Main Facility', 'Satellite', 'Stock Yard']);
});

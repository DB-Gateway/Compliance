import assert from 'node:assert/strict';
import test from 'node:test';
import { buildDealerReportCsv } from '../../resources/js/ui/dealer-report.js';

test('dealer report preserves CSV quoting and treats spreadsheet formulas as text', () => {
    assert.equal(buildDealerReportCsv([
        { Dealer: 'North, "Metro"', Reference: 'DEALER-001', Status: 'Active' },
        { Dealer: ' =1+1', Reference: 'DEALER-002', Status: 'Closed' },
    ]), '"Dealer","Reference","Status"\r\n"North, ""Metro""","DEALER-001","Active"\r\n"\' =1+1","DEALER-002","Closed"');
});

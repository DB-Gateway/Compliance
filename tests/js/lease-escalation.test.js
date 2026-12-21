import assert from 'node:assert/strict';
import test from 'node:test';
import {
    computeLeaseEscalationForecast,
    computeRenewalNotice,
} from '../../resources/js/ui/lease-escalation.js';

test('forecast stays not ready until all required fields including escalation start date are validly filled', () => {
    const base = {
        start_date: '2025-03-01',
        end_date: '2035-02-28',
        monthly_rent: '450000',
        annual_escalation: '5',
        escalation_start_date: '2026-03-01',
    };

    assert.equal(computeLeaseEscalationForecast({ ...base, escalation_start_date: '' }, '2025-06-01').ready, false);
    assert.equal(computeLeaseEscalationForecast({ ...base, annual_escalation: '' }, '2025-06-01').ready, false);
    assert.equal(computeLeaseEscalationForecast({ ...base, monthly_rent: '0' }, '2025-06-01').ready, false);
    assert.equal(computeLeaseEscalationForecast({ ...base, escalation_start_date: '2024-03-01' }, '2025-06-01').ready, false);
    assert.equal(computeLeaseEscalationForecast({ ...base, escalation_start_date: '2036-03-01' }, '2025-06-01').ready, false);
});

test('forecast matches mockup 5% yearly compounding from Year 2 escalation start date', () => {
    const forecast = computeLeaseEscalationForecast({
        start_date: '2025-03-01',
        end_date: '2035-02-28',
        monthly_rent: '450000.00',
        annual_escalation: '5.0',
        escalation_start_date: '2026-03-01',
    }, '2025-06-01');

    assert.equal(forecast.ready, true);
    assert.equal(forecast.rateLabel, '5%');
    assert.equal(forecast.rows.length, 10);

    assert.equal(forecast.rows[0].yearNumber, 1);
    assert.equal(forecast.rows[0].monthlyRentLabel, '₱450,000.00');
    assert.equal(forecast.rows[0].spanTotalLabel, '₱5,400,000.00');
    assert.equal(forecast.rows[0].status, 'current');

    assert.equal(forecast.rows[1].yearNumber, 2);
    assert.equal(forecast.rows[1].monthlyRentLabel, '₱472,500.00');
    assert.equal(forecast.rows[1].spanTotalLabel, '₱5,670,000.00');
    assert.equal(forecast.rows[1].status, 'scheduled');

    assert.equal(forecast.rows[2].yearNumber, 3);
    assert.equal(forecast.rows[2].monthlyRentLabel, '₱496,125.00');
    assert.equal(forecast.rows[2].spanTotalLabel, '₱5,953,500.00');
    assert.equal(forecast.rows[2].status, 'scheduled');
});

test('lease table labels show the inclusive date span and the years where rent rises', () => {
    const forecast = computeLeaseEscalationForecast({
        start_date: '2026-01-01',
        end_date: '2028-03-15',
        monthly_rent: '100000',
        annual_escalation: '5',
        escalation_start_date: '2027-01-01',
    });

    assert.deepEqual(forecast.rows.map(row => [row.yearLabel, row.monthsLabel, row.escalationRateLabel]), [
        ['2026', 'Jan 1 – Dec 31', '—'],
        ['2027', 'Jan 1 – Dec 31', '5%'],
        ['2028', 'Jan 1 – Mar 15', '5%'],
    ]);
    assert.equal(forecast.rows[2].spanTotal, 273846.77);
});

test('delayed escalation start date holds base rent until escalation begins', () => {
    const forecast = computeLeaseEscalationForecast({
        start_date: '2025-03-01',
        end_date: '2029-02-28',
        monthly_rent: '450000',
        annual_escalation: '5',
        escalation_start_date: '2027-03-01',
    }, '2026-12-01');

    assert.equal(forecast.yearCount, 4);
    assert.deepEqual(forecast.rows.map(row => [row.monthlyRent, row.escalationRateLabel, row.status]), [
        [450000, '—', 'current'],
        [472500, '5%', 'scheduled'],
        [496125, '5%', 'scheduled'],
    ]);
});

test('a delayed increase ends the base row and runs to the next lease anniversary', () => {
    const forecast = computeLeaseEscalationForecast({
        start_date: '2025-03-01',
        end_date: '2027-02-28',
        monthly_rent: '450000',
        annual_escalation: '5',
        escalation_start_date: '2026-09-01',
    }, '2025-05-01');

    assert.deepEqual(forecast.rows.map(row => [
        row.yearNumber, row.yearLabel, row.monthsLabel, row.monthlyRentLabel, row.escalationRateLabel, row.spanTotal,
    ]), [
        [1, '2025–2026', 'Mar 1 – Aug 31', '₱450,000.00', '—', 8100000],
        [2, '2026–2027', 'Sep 1 – Feb 28', '₱472,500.00', '5%', 2835000],
    ]);
    assert.equal(forecast.totalContractRent, 10935000);
});

test('an increase inside a billing month takes effect on its date and uses the full rate through the lease anniversary', () => {
    const forecast = computeLeaseEscalationForecast({
        start_date: '2026-01-01',
        end_date: '2027-07-20',
        monthly_rent: '310000',
        annual_escalation: '10',
        escalation_start_date: '2026-07-16',
    }, '2026-07-16');

    assert.deepEqual(forecast.rows.map(row => [
        row.periodStartIso, row.periodEndIso, row.monthlyRent, row.escalationRateLabel, row.spanTotal, row.status,
    ]), [
        ['2026-01-01', '2026-07-15', 310000, '—', 2010000, 'completed'],
        ['2026-07-16', '2026-12-31', 341000, '10%', 1881000, 'current'],
        ['2027-01-01', '2027-07-20', 375100, '10%', 2492600, 'scheduled'],
    ]);
    assert.equal(forecast.totalContractRent, 6383600);
});

test('eleven months of escalation precede a partial final lease year', () => {
    const forecast = computeLeaseEscalationForecast({
        start_date: '2026-12-09',
        end_date: '2028-10-17',
        monthly_rent: '4000',
        annual_escalation: '5',
        escalation_start_date: '2027-01-09',
    });

    assert.deepEqual(forecast.rows.map(row => [
        row.periodStartIso, row.periodEndIso, row.monthlyRent, row.escalationRateLabel, row.spanTotal,
    ]), [
        ['2026-12-09', '2027-01-08', 4000, '—', 4000],
        ['2027-01-09', '2027-12-08', 4200, '5%', 46200],
        ['2027-12-09', '2028-10-17', 4410, '5%', 45380.32],
    ]);
    assert.equal(forecast.totalContractRent, 95580.32);
});

test('annual rows show only the latest monthly rent and rate', () => {
    const forecast = computeLeaseEscalationForecast({
        start_date: '2026-12-01',
        end_date: '2028-12-30',
        monthly_rent: '100',
        annual_escalation: '5',
        escalation_start_date: '2026-12-31',
    });
    assert.equal(forecast.rows[1].escalationRateLabel, '5%');
    assert.equal(forecast.rows[1].monthlyRentLabel, '₱105.00');
    assert.equal(forecast.rows[1].spanTotal, 1158.39);
    assert.equal(forecast.rows[2].monthlyRentLabel, '₱110.25');
    assert.equal(forecast.rows[2].escalationRateLabel, '5%');
});

test('proration uses lease billing months and includes an increase on the last lease day', () => {
    const forecast = computeLeaseEscalationForecast({
        start_date: '2026-03-15',
        end_date: '2026-04-01',
        monthly_rent: '310000',
        annual_escalation: '10',
        escalation_start_date: '2026-04-01',
    });

    assert.deepEqual(forecast.rows.map(row => [row.monthsLabel, row.monthlyRentLabel, row.spanTotalLabel]), [
        ['Mar 15 – Mar 31', '₱310,000.00', '₱170,000.00'],
        ['Apr 1', '₱341,000.00', '₱11,000.00'],
    ]);
    assert.equal(forecast.rows[1].escalationRateLabel, '10%');
    assert.equal(forecast.totalContractRent, 181000);
});

test('escalation set to lease start preserves the base year and uses leap-day anniversaries', () => {
    const forecast = computeLeaseEscalationForecast({
        start_date: '2024-02-29',
        end_date: '2028-02-29',
        monthly_rent: '100.05',
        annual_escalation: '5',
        escalation_start_date: '2024-02-29',
    });

    assert.deepEqual(forecast.rows.map(row => [row.periodStartIso, row.monthlyRent, row.escalationRateLabel]), [
        ['2024-02-29', 100.05, '—'],
        ['2025-02-28', 105.05, '5%'],
        ['2026-02-28', 110.3, '5%'],
        ['2027-02-28', 115.82, '5%'],
        ['2028-02-29', 121.61, '5%'],
    ]);
});

test('zero escalation does not split the row or display an increase', () => {
    const forecast = computeLeaseEscalationForecast({
        start_date: '2026-01-01',
        end_date: '2026-12-31',
        monthly_rent: '100000',
        annual_escalation: '0',
        escalation_start_date: '2026-06-15',
    });

    assert.deepEqual(forecast.rows.map(row => [row.monthsLabel, row.escalationRateLabel, row.spanTotal]), [
        ['Jan 1 – Dec 31', '—', 1200000],
    ]);
});

test('pre-termination cuts off the forecast without reducing a partial year increase', () => {
    const lease = { start_date: '2026-01-01', end_date: '2030-12-31', pretermination_date: '2027-03-15',
        monthly_rent: '10000', annual_escalation: '5', escalation_start_date: '2027-01-01' };
    const forecast = computeLeaseEscalationForecast(lease, '2027-03-02');
    assert.equal(forecast.rows.length, 2);
    assert.equal(forecast.rows[1].periodEndIso, '2027-03-15');
    assert.equal(forecast.rows[1].monthlyRent, 10500);
    assert.equal(forecast.rows[1].escalationRateLabel, '5%');
    assert.equal(forecast.totalContractRent, 146080.65);
    lease.pretermination_date = '2026-03-31';
    assert.equal(computeLeaseEscalationForecast(lease).totalContractRent, 30000);
});

test('first reminder is six calendar months before the inclusive end date', () => {
    const notice = computeRenewalNotice('2025-03-01', '2035-02-28');
    assert.ok(notice);
    assert.equal(notice.dueDateIso, '2034-08-28');
    assert.equal(notice.dueMonthYear, 'August 2034');
});

test('a nine-month first increase uses the full 5% and compounds on the lease anniversary', () => {
    const forecast = computeLeaseEscalationForecast({
        start_date: '2026-12-01',
        end_date: '2031-11-30',
        monthly_rent: '10000',
        annual_escalation: '5',
        escalation_start_date: '2028-03-01',
    });
    assert.deepEqual(forecast.rows.map(row => row.escalationRateLabel), ['—', '5%', '5%', '5%', '5%']);
    assert.equal(forecast.rows[1].monthlyRent, 10500);
    assert.equal(forecast.rows[1].spanTotal, 94500);
    assert.equal(forecast.totalContractRent, 661575.72);
});

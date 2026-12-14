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
    assert.equal(forecast.rows[0].monthlyRentLabel, 'PHP 450,000.00');
    assert.equal(forecast.rows[0].spanTotalLabel, 'PHP 5,400,000.00');
    assert.equal(forecast.rows[0].status, 'current');

    assert.equal(forecast.rows[1].yearNumber, 2);
    assert.equal(forecast.rows[1].monthlyRentLabel, 'PHP 472,500.00');
    assert.equal(forecast.rows[1].spanTotalLabel, 'PHP 5,670,000.00');
    assert.equal(forecast.rows[1].status, 'scheduled');

    assert.equal(forecast.rows[2].yearNumber, 3);
    assert.equal(forecast.rows[2].monthlyRentLabel, 'PHP 496,125.00');
    assert.equal(forecast.rows[2].spanTotalLabel, 'PHP 5,953,500.00');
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
        ['2028', 'Jan 1 – Mar 15', '1.03%'],
    ]);
    assert.equal(forecast.rows[2].spanTotal, 263492.76);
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
        [1, '2025–2026', 'Mar 1 – Aug 31', 'PHP 450,000.00', '—', 8100000],
        [2, '2026–2027', 'Sep 1 – Feb 28', 'PHP 461,250.00', '2.5%', 2767500],
    ]);
    assert.equal(forecast.totalContractRent, 10867500);
});

test('an increase inside a billing month takes effect on its date and is prorated through the lease anniversary', () => {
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
        ['2026-07-16', '2026-12-31', 324260, '4.6%', 1788660, 'current'],
        ['2027-01-01', '2027-07-20', 342224, '5.54%', 2274133.68, 'scheduled'],
    ]);
    assert.equal(forecast.totalContractRent, 6072793.68);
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
        ['2027-01-09', '2027-12-08', 4183.2, '4.58%', 46015.2],
        ['2027-12-09', '2028-10-17', 4362.66, '4.29%', 44893.18],
    ]);
    assert.equal(forecast.totalContractRent, 94908.38);
});

test('annual rows show only the latest monthly rent and rate', () => {
    const forecast = computeLeaseEscalationForecast({
        start_date: '2026-12-01',
        end_date: '2028-12-30',
        monthly_rent: '100',
        annual_escalation: '5',
        escalation_start_date: '2026-12-31',
    });
    assert.equal(forecast.rows[1].escalationRateLabel, '4.6%');
    assert.equal(forecast.rows[1].monthlyRentLabel, 'PHP 104.60');
    assert.equal(forecast.rows[1].spanTotal, 1153.97);
    assert.equal(forecast.rows[2].monthlyRentLabel, 'PHP 109.83');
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
        ['Mar 15 – Mar 31', 'PHP 310,000.00', 'PHP 170,000.00'],
        ['Apr 1', 'PHP 310,093.00', 'PHP 10,003.00'],
    ]);
    assert.equal(forecast.rows[1].escalationRateLabel, '0.03%');
    assert.equal(forecast.totalContractRent, 180003);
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
        ['2028-02-29', 115.83, '0.01%'],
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

test('first reminder is twelve calendar months before the inclusive end date', () => {
    const notice = computeRenewalNotice('2025-03-01', '2035-02-28');
    assert.ok(notice);
    assert.equal(notice.dueDateIso, '2034-02-28');
    assert.equal(notice.dueMonthYear, 'February 2034');
});

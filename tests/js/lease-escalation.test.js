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

    assert.equal(forecast.rows[0].periodLabel, 'Year 1 (2025)');
    assert.equal(forecast.rows[0].monthlyRentLabel, 'PHP 450,000.00');
    assert.equal(forecast.rows[0].annualTotalLabel, 'PHP 5,400,000.00');
    assert.equal(forecast.rows[0].status, 'current');
    assert.equal(forecast.rows[0].statusLabel, 'Current');

    assert.equal(forecast.rows[1].periodLabel, 'Year 2 (2026)');
    assert.equal(forecast.rows[1].monthlyRentLabel, 'PHP 472,500.00');
    assert.equal(forecast.rows[1].annualTotalLabel, 'PHP 5,670,000.00');
    assert.equal(forecast.rows[1].status, 'scheduled');

    assert.equal(forecast.rows[2].periodLabel, 'Year 3 (2027)');
    assert.equal(forecast.rows[2].monthlyRentLabel, 'PHP 496,125.00');
    assert.equal(forecast.rows[2].annualTotalLabel, 'PHP 5,953,500.00');
    assert.equal(forecast.rows[2].status, 'scheduled');
});

test('delayed escalation start date holds base rent until escalation begins', () => {
    const forecast = computeLeaseEscalationForecast({
        start_date: '2025-03-01',
        end_date: '2029-02-28',
        monthly_rent: '450000',
        annual_escalation: '5',
        escalation_start_date: '2027-03-01',
    }, '2026-12-01');

    assert.equal(forecast.rows.length, 4);
    assert.equal(forecast.rows[0].monthlyRent, 450000);
    assert.equal(forecast.rows[0].status, 'completed');
    assert.equal(forecast.rows[1].monthlyRent, 450000);
    assert.equal(forecast.rows[1].status, 'current');
    assert.equal(forecast.rows[2].monthlyRent, 472500);
    assert.equal(forecast.rows[2].status, 'scheduled');
    assert.equal(forecast.rows[3].monthlyRent, 496125);
});

test('mid-year escalation start date produces accurate split-rate annual total', () => {
    const forecast = computeLeaseEscalationForecast({
        start_date: '2025-03-01',
        end_date: '2027-02-28',
        monthly_rent: '450000',
        annual_escalation: '5',
        escalation_start_date: '2026-09-01',
    }, '2025-05-01');

    assert.equal(forecast.rows.length, 2);
    assert.equal(forecast.rows[0].isSplitRate, false);
    assert.equal(forecast.rows[0].annualTotal, 5400000);

    assert.equal(forecast.rows[1].isSplitRate, true);
    assert.equal(forecast.rows[1].monthlyRentLabel, 'PHP 450,000.00 → PHP 472,500.00');
    assert.equal(forecast.rows[1].monthlyDetail, '6 mos / 6 mos');
    assert.equal(forecast.rows[1].annualTotal, 5535000);
});

test('renewal notice computes 6 months prior to lease expiration matching mockup September 2034', () => {
    const notice = computeRenewalNotice('2025-03-01', '2035-02-28');
    assert.ok(notice);
    assert.equal(notice.dueDateIso, '2034-09-01');
    assert.equal(notice.dueMonthYear, 'September 2034');
});

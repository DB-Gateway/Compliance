const MS_PER_DAY = 86400000;
const MAX_FORECAST_YEARS = 50;
const monthDay = new Intl.DateTimeFormat('en-US', { month: 'short', day: 'numeric', timeZone: 'UTC' });

export function parseIsoDate(value) {
    const text = String(value || '').trim();
    const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(text);
    if (!match) {
        return null;
    }
    const year = Number(match[1]);
    const month = Number(match[2]);
    const day = Number(match[3]);
    const utc = Date.UTC(year, month - 1, day);
    const date = new Date(utc);
    if (
        date.getUTCFullYear() !== year
        || date.getUTCMonth() + 1 !== month
        || date.getUTCDate() !== day
    ) {
        return null;
    }
    return { year, month, day, utc };
}

function dateObjFromUtc(utc) {
    const date = new Date(utc);
    return {
        year: date.getUTCFullYear(),
        month: date.getUTCMonth() + 1,
        day: date.getUTCDate(),
        utc: Date.UTC(date.getUTCFullYear(), date.getUTCMonth(), date.getUTCDate()),
    };
}

function daysInUtcMonth(year, month) {
    return new Date(Date.UTC(year, month, 0)).getUTCDate();
}

export function addMonthsUtc(dateObj, monthsToAdd) {
    const totalMonths = dateObj.year * 12 + (dateObj.month - 1) + monthsToAdd;
    const year = Math.floor(totalMonths / 12);
    const month = ((totalMonths % 12) + 12) % 12 + 1;
    const day = Math.min(dateObj.day, daysInUtcMonth(year, month));
    return {
        year,
        month,
        day,
        utc: Date.UTC(year, month - 1, day),
    };
}

export function formatLeaseDuration(start, endDate, { omitZeroYears = false, omitZeroMonths = false, inclusiveEnd = true } = {}) {
    const end = inclusiveEnd ? dateObjFromUtc(endDate.utc + MS_PER_DAY) : endDate;
    let wholeMonths = (end.year - start.year) * 12 + end.month - start.month;
    // Anchor each anniversary to the original day, even across a short February.
    if (addMonthsUtc(start, wholeMonths).utc > end.utc) {
        wholeMonths -= 1;
    }
    const days = (end.utc - addMonthsUtc(start, wholeMonths).utc) / MS_PER_DAY;
    const unit = (count, name) => count + ' ' + name + (count === 1 ? '' : 's');
    return [
        ...(omitZeroYears && wholeMonths < 12 ? [] : [unit(Math.floor(wholeMonths / 12), 'Year')]),
        ...(omitZeroMonths && wholeMonths % 12 === 0 ? [] : [unit(wholeMonths % 12, 'Month')]),
        unit(days, 'Day'),
    ].join(', ');
}

function toIsoString(dateObj) {
    return `${String(dateObj.year).padStart(4, '0')}-${String(dateObj.month).padStart(2, '0')}-${String(dateObj.day).padStart(2, '0')}`;
}

export function formatPhpCurrency(amount, prefix = 'PHP ') {
    const numeric = Number(amount);
    if (!Number.isFinite(numeric)) {
        return '—';
    }
    return `${prefix}${numeric.toLocaleString('en-US', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    })}`;
}

export function formatRatePercent(rate) {
    const numeric = Number(rate);
    if (!Number.isFinite(numeric)) {
        return '';
    }
    const fixed = Number.isInteger(numeric)
        ? String(numeric)
        : numeric.toFixed(2).replace(/\.?0+$/, '');
    return `${fixed}%`;
}

export function formatDisplayDateUtc(dateObj, month = 'long') {
    if (!dateObj) {
        return '—';
    }
    return new Intl.DateTimeFormat('en-US', {
        month,
        day: 'numeric',
        year: 'numeric',
        timeZone: 'UTC',
    }).format(new Date(dateObj.utc));
}

export function formatMonthYearUtc(dateObj) {
    if (!dateObj) {
        return '';
    }
    return new Intl.DateTimeFormat('en-US', {
        month: 'long',
        year: 'numeric',
        timeZone: 'UTC',
    }).format(new Date(dateObj.utc));
}

export function applicableLeaseEnd(lease) {
    const date = lease?.pretermination_date;
    return date && parseIsoDate(date) && lease.start_date && date > lease.start_date && date <= lease.end_date
        ? date : lease?.end_date;
}

export function leaseRemainingPeriod(start, end, todayDate, missingLabel) {
    const today = parseIsoDate(todayDate);
    if (!start || !end || !today || end.utc <= start.utc) return { label: missingLabel, tone: 'is-pending' };
    if (today.utc > end.utc) return { label: 'Expired', tone: 'is-expired' };
    return {
        label: formatLeaseDuration(today.utc < start.utc ? start : today, end, { omitZeroYears: true, omitZeroMonths: true }),
        tone: today.utc >= addMonthsUtc(end, -6).utc ? 'is-warning' : 'is-remaining',
    };
}

export function preterminationPeriod(lease, todayDate) {
    if (!lease?.pretermination_date || applicableLeaseEnd(lease) !== lease.pretermination_date) return null;
    const start = parseIsoDate(lease.start_date);
    const end = parseIsoDate(lease.pretermination_date);
    const { label, tone } = leaseRemainingPeriod(start, end, todayDate);
    if (tone === 'is-pending') return null;
    return { total: formatLeaseDuration(start, end), remaining: label, tone };
}

export function computeRenewalNotice(startDateStr, endDateStr, noticeMonths = 6) {
    const start = parseIsoDate(startDateStr);
    const end = parseIsoDate(endDateStr);
    if (!end || (start && end.utc <= start.utc)) {
        return null;
    }

    const dueDate = addMonthsUtc(end, -noticeMonths);

    return {
        dueDateIso: toIsoString(dueDate),
        dueMonthYear: formatMonthYearUtc(dueDate),
        dueDisplayDate: formatDisplayDateUtc(dueDate),
        startDisplayDate: formatDisplayDateUtc(start),
        endDisplayDate: formatDisplayDateUtc(end),
        noticeMonths,
    };
}

export function computeLeaseEscalationForecast(lease, todayDateStr) {
    const empty = {
        ready: false,
        rate: null,
        rateLabel: '',
        escalationStartLabel: '',
        rows: [],
        yearCount: 0,
        totalContractRent: 0,
        totalContractRentLabel: '',
        signature: '',
        truncated: false,
    };

    if (!lease || typeof lease !== 'object') {
        return empty;
    }

    const start = parseIsoDate(lease.start_date);
    const signedEnd = parseIsoDate(lease.end_date);
    const endDate = applicableLeaseEnd(lease);
    const end = parseIsoDate(endDate);
    const escStart = parseIsoDate(lease.escalation_start_date);
    const rentRaw = String(lease.monthly_rent ?? '').trim();
    const rateRaw = String(lease.annual_escalation ?? '').trim();

    if (!start || !signedEnd || !end || end.utc <= start.utc) {
        return empty;
    }

    const baseRent = Number(rentRaw);
    if (rentRaw === '' || !Number.isFinite(baseRent) || baseRent <= 0) {
        return empty;
    }

    const rate = Number(rateRaw);
    if (rateRaw === '' || !Number.isFinite(rate) || rate < 0 || rate > 100) {
        return empty;
    }

    if (!escStart || escStart.utc < start.utc || escStart.utc > signedEnd.utc) {
        return empty;
    }

    const today = parseIsoDate(todayDateStr);
    const endExclusiveUtc = end.utc + MS_PER_DAY;
    const forecastLimitUtc = addMonthsUtc(start, MAX_FORECAST_YEARS * 12).utc;
    const rateLabel = formatRatePercent(rate);
    const rateBasisPoints = Math.round(rate * 100);
    let monthlyRentCents = Math.round(baseRent * 100);
    // A date matching the lease start keeps the first lease year at the base rate.
    const firstIncreaseUtc = escStart.utc === start.utc ? addMonthsUtc(start, 12).utc : escStart.utc;
    let nextEscalationUtc = rateBasisPoints > 0 ? firstIncreaseUtc : Infinity;
    let activeRateLabel = '—';
    let totalContractRentCents = 0;
    const segments = [];
    let segment;
    let monthIndex = 0;

    for (; monthIndex < MAX_FORECAST_YEARS * 12; monthIndex += 1) {
        const monthStartUtc = addMonthsUtc(start, monthIndex).utc;
        if (monthStartUtc >= endExclusiveUtc) {
            break;
        }

        const nextMonthUtc = addMonthsUtc(start, monthIndex + 1).utc;
        const monthEndUtc = Math.min(nextMonthUtc, endExclusiveUtc);
        const billingDays = (nextMonthUtc - monthStartUtc) / MS_PER_DAY;

        for (let portionStartUtc = monthStartUtc; portionStartUtc < monthEndUtc;) {
            const yearNumber = Math.floor(monthIndex / 12) + 1;
            if (portionStartUtc === nextEscalationUtc) {
                activeRateLabel = rateLabel;
                monthlyRentCents += Math.round(monthlyRentCents * rateBasisPoints / 10000);
                nextEscalationUtc = addMonthsUtc(start, yearNumber * 12).utc;
            }

            // Keep the initial base rent together, then resume lease-year boundaries.
            const beforeIncrease = rateBasisPoints > 0 && portionStartUtc < firstIncreaseUtc;
            if (!segment || (rateBasisPoints > 0 && portionStartUtc === firstIncreaseUtc) ||
                (!beforeIncrease && segment.yearNumber !== yearNumber)) {
                segment = {
                    startUtc: portionStartUtc,
                    yearNumber,
                    monthlyRent: monthlyRentCents / 100,
                    escalationRateLabel: activeRateLabel,
                    totalCents: 0,
                };
                segments.push(segment);
            }

            const portionEndUtc = Math.min(monthEndUtc, nextEscalationUtc);
            const coveredDays = (portionEndUtc - portionStartUtc) / MS_PER_DAY;
            const portionRentCents = Math.round(monthlyRentCents * coveredDays / billingDays);
            segment.totalCents += portionRentCents;
            segment.endUtc = portionEndUtc - MS_PER_DAY;
            totalContractRentCents += portionRentCents;
            portionStartUtc = portionEndUtc;
        }
    }

    const rows = [];
    for (const { startUtc, endUtc, yearNumber, monthlyRent, escalationRateLabel, totalCents } of segments) {
        const periodStart = dateObjFromUtc(startUtc);
        const periodEnd = dateObjFromUtc(endUtc);
        const startLabel = monthDay.format(startUtc);
        const spanTotal = totalCents / 100;
        let status = 'scheduled';
        if (today?.utc >= startUtc) {
            status = today.utc <= endUtc ? 'current' : 'completed';
        }

        rows.push({
            yearNumber,
            yearLabel: periodEnd.year === periodStart.year ? String(periodStart.year) : `${periodStart.year}–${periodEnd.year}`,
            monthsLabel: startUtc === endUtc ? startLabel : `${startLabel} – ${monthDay.format(endUtc)}`,
            periodStartIso: toIsoString(periodStart),
            periodEndIso: toIsoString(periodEnd),
            monthlyRent,
            monthlyRentLabel: formatPhpCurrency(monthlyRent, '₱'),
            escalationRateLabel,
            spanTotal,
            spanTotalLabel: formatPhpCurrency(spanTotal, '₱'),
            status,
        });
    }

    const totalContractRent = totalContractRentCents / 100;

    return {
        ready: rows.length > 0,
        rate,
        rateLabel,
        escalationStartLabel: formatDisplayDateUtc(escStart),
        rows,
        yearCount: Math.ceil(monthIndex / 12),
        totalContractRent,
        totalContractRentLabel: formatPhpCurrency(totalContractRent, '₱'),
        signature: `${lease.start_date}|${endDate}|${baseRent}|${rate}|${lease.escalation_start_date}`,
        truncated: forecastLimitUtc < endExclusiveUtc,
    };
}

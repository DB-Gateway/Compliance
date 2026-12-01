const MS_PER_DAY = 86400000;
const MAX_FORECAST_YEARS = 50;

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

function fullYearsBetweenUtc(anchor, target) {
    if (target.utc < anchor.utc) {
        return -1;
    }
    let years = target.year - anchor.year;
    if (target.month < anchor.month || (target.month === anchor.month && target.day < anchor.day)) {
        years -= 1;
    }
    return Math.max(0, years);
}

function roundCents(value) {
    return Math.round((value + Number.EPSILON) * 100) / 100;
}

function toIsoString(dateObj) {
    return `${String(dateObj.year).padStart(4, '0')}-${String(dateObj.month).padStart(2, '0')}-${String(dateObj.day).padStart(2, '0')}`;
}

export function formatPhpCurrency(amount) {
    const numeric = Number(amount);
    if (!Number.isFinite(numeric)) {
        return '—';
    }
    return `PHP ${numeric.toLocaleString('en-US', {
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

export function formatDisplayDateUtc(dateObj) {
    if (!dateObj) {
        return '—';
    }
    return new Intl.DateTimeFormat('en-US', {
        month: 'short',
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

export function computeRenewalNotice(startDateStr, endDateStr, noticeMonths = 6) {
    const start = parseIsoDate(startDateStr);
    const end = parseIsoDate(endDateStr);
    if (!start || !end || end.utc <= start.utc) {
        return null;
    }

    const endExclusive = dateObjFromUtc(end.utc + MS_PER_DAY);
    const dueDate = addMonthsUtc(endExclusive, -noticeMonths);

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
        totalContractRent: 0,
        totalContractRentLabel: '',
        signature: '',
        truncated: false,
    };

    if (!lease || typeof lease !== 'object') {
        return empty;
    }

    const start = parseIsoDate(lease.start_date);
    const end = parseIsoDate(lease.end_date);
    const escStart = parseIsoDate(lease.escalation_start_date);
    const rentRaw = String(lease.monthly_rent ?? '').trim();
    const rateRaw = String(lease.annual_escalation ?? '').trim();

    if (!start || !end || end.utc <= start.utc) {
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

    if (!escStart || escStart.utc < start.utc || escStart.utc > end.utc) {
        return empty;
    }

    const today = parseIsoDate(todayDateStr);
    const endExclusive = dateObjFromUtc(end.utc + MS_PER_DAY);
    const startsAtLeaseStart = escStart.utc === start.utc;
    const rows = [];
    let totalContractRent = 0;
    let truncated = false;

    for (let yearIndex = 0; yearIndex < MAX_FORECAST_YEARS; yearIndex += 1) {
        const periodStart = addMonthsUtc(start, yearIndex * 12);
        if (periodStart.utc >= endExclusive.utc) {
            break;
        }

        const nextYearStart = addMonthsUtc(start, (yearIndex + 1) * 12);
        const periodEndExclusive = nextYearStart.utc < endExclusive.utc ? nextYearStart : endExclusive;
        const periodEndInclusiveUtc = periodEndExclusive.utc - MS_PER_DAY;

        const segments = [];
        let annualTotal = 0;
        let monthsCovered = 0;

        for (let monthOffset = 0; monthOffset < 12; monthOffset += 1) {
            const monthStart = addMonthsUtc(start, yearIndex * 12 + monthOffset);
            if (monthStart.utc >= periodEndExclusive.utc) {
                break;
            }
            const monthNext = addMonthsUtc(start, yearIndex * 12 + monthOffset + 1);
            const fullMonthMs = monthNext.utc - monthStart.utc;
            const coveredMs = Math.min(monthNext.utc, periodEndExclusive.utc) - monthStart.utc;
            const weight = fullMonthMs > 0 ? Math.min(1, coveredMs / fullMonthMs) : 1;

            let steps = 0;
            if (monthStart.utc >= escStart.utc) {
                const elapsedYears = fullYearsBetweenUtc(escStart, monthStart);
                steps = startsAtLeaseStart ? elapsedYears : elapsedYears + 1;
            }

            const monthlyRent = roundCents(baseRent * Math.pow(1 + rate / 100, steps));
            annualTotal = roundCents(annualTotal + roundCents(monthlyRent * weight));
            monthsCovered += weight;

            const lastSegment = segments[segments.length - 1];
            if (lastSegment && lastSegment.rent === monthlyRent) {
                lastSegment.months += weight;
            } else {
                segments.push({ rent: monthlyRent, months: weight });
            }
        }

        totalContractRent = roundCents(totalContractRent + annualTotal);

        let status = 'scheduled';
        let statusLabel = 'Scheduled';
        if (today) {
            if (today.utc >= periodStart.utc && today.utc <= periodEndInclusiveUtc) {
                status = 'current';
                statusLabel = 'Current';
            } else if (today.utc > periodEndInclusiveUtc) {
                status = 'completed';
                statusLabel = 'Completed';
            }
        }

        const isFullYear = Math.abs(monthsCovered - 12) < 0.05;
        const roundedMonths = Math.max(1, Math.round(monthsCovered * 10) / 10);
        const periodLabel = isFullYear
            ? `Year ${yearIndex + 1} (${periodStart.year})`
            : `Year ${yearIndex + 1} (${periodStart.year} · ${roundedMonths} ${roundedMonths === 1 ? 'mo' : 'mos'})`;

        const isSplitRate = segments.length > 1;
        const monthlyRentLabel = isSplitRate
            ? `${formatPhpCurrency(segments[0].rent)} → ${formatPhpCurrency(segments[segments.length - 1].rent)}`
            : formatPhpCurrency(segments[0]?.rent ?? baseRent);

        const monthlyDetail = isSplitRate
            ? segments.map((seg) => {
                const m = Math.round(seg.months * 10) / 10;
                return `${m} ${m === 1 ? 'mo' : 'mos'}`;
            }).join(' / ')
            : '';

        rows.push({
            yearNumber: yearIndex + 1,
            calendarYear: periodStart.year,
            periodLabel,
            periodStartIso: toIsoString(periodStart),
            periodEndIso: toIsoString(dateObjFromUtc(periodEndInclusiveUtc)),
            monthlyRent: segments[segments.length - 1]?.rent ?? baseRent,
            monthlyRentLabel,
            monthlyDetail,
            isSplitRate,
            annualTotal,
            annualTotalLabel: formatPhpCurrency(annualTotal),
            status,
            statusLabel,
        });

        if (yearIndex === MAX_FORECAST_YEARS - 1 && nextYearStart.utc < endExclusive.utc) {
            truncated = true;
        }
    }

    const rateLabel = formatRatePercent(rate);

    return {
        ready: rows.length > 0,
        rate,
        rateLabel,
        escalationStartLabel: formatDisplayDateUtc(escStart),
        rows,
        totalContractRent,
        totalContractRentLabel: formatPhpCurrency(totalContractRent),
        signature: `${lease.start_date}|${lease.end_date}|${baseRent}|${rate}|${lease.escalation_start_date}`,
        truncated,
    };
}

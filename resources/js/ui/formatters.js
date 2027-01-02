/**
 * Format a byte count into a human-readable file size string.
 *
 * @param {number | null | undefined} bytes
 * @param {string} [emptyLabel='0 B']
 * @returns {string}
 */
export function formatFileSize(bytes, emptyLabel = '0 B') {
    if (bytes === null || bytes === undefined || typeof bytes !== 'number' || Number.isNaN(bytes) || bytes <= 0) {
        return emptyLabel;
    }

    const units = ['B', 'KB', 'MB', 'GB'];
    let value = bytes;
    let unitIndex = 0;

    while (value >= 1024 && unitIndex < units.length - 1) {
        value /= 1024;
        unitIndex += 1;
    }

    if (unitIndex === 0) {
        return `${Math.round(value)} B`;
    }

    const formatted = Number.isInteger(value) ? String(value) : value.toFixed(1).replace(/\.0$/, '');
    return `${formatted} ${units[unitIndex]}`;
}

/**
 * Format an ISO date/time string in Asia/Manila timezone.
 *
 * @param {string | number | Date | null | undefined} iso
 * @param {Intl.DateTimeFormatOptions} [options={}]
 * @returns {string}
 */
export function formatManilaDateTime(iso, options = {}) {
    if (iso === null || iso === undefined || iso === '') {
        return '';
    }

    const date = iso instanceof Date ? iso : new Date(iso);
    if (Number.isNaN(date.getTime())) {
        return '';
    }

    return new Intl.DateTimeFormat('en-PH', {
        timeZone: 'Asia/Manila',
        year: 'numeric',
        month: 'short',
        day: 'numeric',
        hour: 'numeric',
        minute: '2-digit',
        ...options,
    }).format(date);
}

/**
 * Format a numeric value as Philippine Peso currency.
 *
 * @param {number | string | null | undefined} value
 * @param {Intl.NumberFormatOptions & { emptyLabel?: string }} [options={}]
 * @returns {string}
 */
export function formatPhpCurrency(value, options = {}) {
    const { emptyLabel = '—', ...intlOptions } = options;

    if (value === null || value === undefined || value === '') {
        return emptyLabel;
    }

    const numericValue = typeof value === 'number' ? value : Number(value);
    if (Number.isNaN(numericValue)) {
        return emptyLabel;
    }

    return new Intl.NumberFormat('en-PH', {
        style: 'currency',
        currency: 'PHP',
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
        ...intlOptions,
    }).format(numericValue);
}

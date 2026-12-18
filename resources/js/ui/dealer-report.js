export function buildDealerReportCsv(rows) {
    const columns = Object.keys(rows[0] ?? {});
    const encode = value => {
        let cell = String(value ?? '');
        if (/^[\s\uFEFF]*[=+@-]|^[\t\r\n]/u.test(cell)) cell = "'" + cell;
        return '"' + cell.replaceAll('"', '""') + '"';
    };
    return [columns, ...rows.map(row => columns.map(column => row[column]))]
        .map(row => row.map(encode).join(',')).join('\r\n');
}

export function registerDealerReport(Alpine) {
    Alpine.data('dealerReport', filename => ({
        selected: [],
        visibleIds: [],

        init() {
            this.visibleIds = [...this.$root.querySelectorAll('[data-report-record]')].map(row => row.dataset.reportId);
        },

        exportReport() {
            const rows = [...this.$root.querySelectorAll('[data-report-record]')]
                .filter(row => this.selected.includes(row.dataset.reportId))
                .map(row => JSON.parse(row.dataset.reportRecord));
            if (!rows.length) return;

            const blob = new Blob(['\uFEFF', buildDealerReportCsv(rows)], { type: 'text/csv;charset=utf-8' });
            const url = URL.createObjectURL(blob);
            const link = document.createElement('a');
            link.href = url;
            link.download = filename + '.csv';
            link.click();
            setTimeout(() => URL.revokeObjectURL(url), 1000);
        },
    }));
}

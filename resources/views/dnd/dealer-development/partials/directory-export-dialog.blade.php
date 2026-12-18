<x-ui.dialog id="dealerDevelopmentExport" x-ref="reportPreview" size="lg"
    title="Export Dealer Development Report"
    description="Review the selected dealers before downloading the Excel workbook.">
    <div class="grid gap-3">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h3 class="text-sm font-semibold">Selected dealers (<span x-text="reportSelection.length"></span>)</h3>
            <x-ui.badge size="sm">Excel (.xlsx)</x-ui.badge>
        </div>
        <div class="max-h-64 overflow-auto">
            <x-ui.table caption="Selected dealers for export">
                <x-slot:head>
                    <tr>
                        <th scope="col">Reference</th>
                        <th scope="col">Dealer &amp; Company</th>
                        <th scope="col">Dealer Status</th>
                    </tr>
                </x-slot:head>
                <template x-for="id in reportSelection" :key="id">
                    <tr>
                        <td x-text="reportDealers[id].reference"></td>
                        <td>
                            <div class="dd-dealer-cell">
                                <span class="dd-dealer-name" x-text="reportDealers[id].name"></span>
                                <span class="dd-dealer-company" x-text="reportDealers[id].company"></span>
                            </div>
                        </td>
                        <td>
                            <span class="ui-badge ui-badge-sm" :class="reportDealers[id].status === 'Active' ? 'ui-badge-resolved' : 'ui-badge-cancelled'"
                                x-text="reportDealers[id].status"></span>
                        </td>
                    </tr>
                </template>
            </x-ui.table>
        </div>
        <p class="text-sm text-[var(--ui-ink-muted)]">The report also includes outstanding document counts, the last update and staff member, and progress for each Dealer Development section.</p>
    </div>
    <x-slot:footer>
        <x-ui.button type="button" variant="secondary" data-dialog-close autofocus>Cancel</x-ui.button>
        <form method="POST" action="{{ route('dnd.dealer-development.export') }}" @submit="$refs.reportPreview.close()">
            @csrf
            <template x-for="id in reportSelection" :key="id">
                <input type="hidden" name="dealer_ids[]" :value="id">
            </template>
            <x-ui.button type="submit" x-bind:disabled="!reportSelection.length">
                <x-slot:icon><x-icons.download width="14" height="14" /></x-slot:icon>
                Download Excel
            </x-ui.button>
        </form>
    </x-slot:footer>
</x-ui.dialog>

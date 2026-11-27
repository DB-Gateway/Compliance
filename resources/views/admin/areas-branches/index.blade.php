<x-app-layout :page-title="$pageTitle">
    @php
        $canAddBranch = $areas->isNotEmpty() && $brands->isNotEmpty();
        $filterQuery = array_filter(
            ['search' => $search, 'region' => $region, 'brand_id' => $brandId, 'branch_id' => $branchId],
            fn ($value) => $value !== '' && $value !== false,
        );
        $branchOptions = $branchChoices->mapWithKeys(fn ($branch) => [
            $branch->id => $branch->name.' — '.$regionLabels[$branch->id],
        ]);
        $brandOptions = $brands->pluck('name', 'id');
        $activeFilters = [
            'Search' => $search,
            'Area / Region' => $regions[$region] ?? null,
            'Brand' => $brandId === false ? null : ($brandOptions[$brandId] ?? "Unavailable brand #{$brandId}"),
            'Branch' => $branchId === false ? null : ($branchChoices->firstWhere('id', $branchId)?->name ?? "Unavailable branch #{$branchId}"),
        ];
        $branchLink = 'break-words font-semibold underline decoration-[var(--ui-border)] underline-offset-4 hover:text-[var(--ui-crimson-500)] hover:decoration-current';
    @endphp

    <div class="mx-auto grid max-w-[1600px] min-w-0 gap-4">
        <x-ui.page-header class="mb-0" title="Areas & Branches">
            <x-slot:actions>
                <x-ui.button type="button" variant="secondary" data-dialog-open="add-area">Add Area</x-ui.button>
                <x-ui.button type="button" variant="secondary" data-dialog-open="add-brand">Add Brand</x-ui.button>
                @if ($canAddBranch)
                    <x-ui.button type="button" data-dialog-open="add-branch">Add Branch</x-ui.button>
                @endif
            </x-slot:actions>
        </x-ui.page-header>

        @if (session('success'))
            <x-ui.alert variant="success">{{ session('success') }}</x-ui.alert>
        @endif
        @if (session('error'))
            <x-ui.alert variant="error">{{ session('error') }}</x-ui.alert>
        @endif
        @unless ($canAddBranch)
            <p class="ui-field-hint">Add an area and a brand before adding a branch.</p>
        @endunless

        <div data-filter-region="branch-directory" class="grid min-w-0 gap-4">
            <x-ui.panel title="Filters" footer-class="ui-panel-footer-compact">
                <x-slot:actions>
                    <div class="flex flex-wrap gap-2" role="group" aria-label="Directory layout">
                        @foreach (['vertical' => 'Vertical', 'horizontal' => 'Horizontal'] as $key => $label)
                            <x-ui.button :href="route('admin.areas-branches.index', $filterQuery + ['layout' => $key])"
                                :variant="$layout === $key ? 'navy' : 'secondary'" size="sm"
                                :aria-current="$layout === $key ? 'true' : null">
                                {{ $label }}
                            </x-ui.button>
                        @endforeach
                    </div>
                </x-slot:actions>

                <x-ui.filter-toolbar :action="route('admin.areas-branches.index')"
                    :reset-url="route('admin.areas-branches.index', ['layout' => $layout])"
                    submit-label="Apply Filters" aria-label="Filter branch directory">
                    <input type="hidden" name="layout" value="{{ $layout }}">
                    <x-ui.filter-search id="directory-search" label="Search Branches" :value="$search" icon="search"
                        :class="$search !== '' ? 'ui-filter-control-active' : null" placeholder="Name, code, brand, or city" />
                    <x-ui.filter-select id="directory-region" name="region" label="Area / Region" all-label="All regions"
                        :options="$regions" :value="$region" :highlighted="$region !== ''" icon="map" />
                    <x-ui.filter-select id="directory-brand" name="brand_id" label="Brand" all-label="All brands"
                        :options="$brandOptions" :value="$brandId" :highlighted="$brandOptions->has($brandId)" icon="tag" />
                    <x-ui.filter-select id="directory-branch" name="branch_id" label="Branch" all-label="All branches"
                        :options="$branchOptions" :value="$branchId" :highlighted="$branchOptions->has($branchId)" icon="map-pin" />
                </x-ui.filter-toolbar>

                @if ($filterQuery)
                    <x-slot:footer>
                        <div class="flex w-full min-w-0 flex-wrap items-center gap-x-3 gap-y-1.5" data-branch-filter-summary>
                            <p class="shrink-0 text-xs font-medium text-[var(--ui-ink-subtle)]">
                                Showing {{ number_format($branches->count()) }} of {{ number_format($branchChoices->count()) }} {{ Str::plural('branch', $branchChoices->count()) }}
                            </p>
                            <ul class="flex min-w-0 flex-wrap gap-1.5" aria-label="Active filters">
                                @foreach ($activeFilters as $label => $value)
                                    @continue($value === null || $value === '')
                                    <li class="min-w-0 max-w-full">
                                        <x-ui.badge variant="info" size="sm" class="max-w-full whitespace-normal [overflow-wrap:anywhere]">
                                            <span class="font-normal">{{ $label }}</span> · {{ $value }}
                                        </x-ui.badge>
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    </x-slot:footer>
                @endif
            </x-ui.panel>

            @if ($layout === 'vertical')
                <x-ui.table caption="Branch directory" data-directory-layout="vertical">
                    <x-slot:head>
                        <tr>
                            <th scope="col">Branch</th>
                            <th scope="col">Area / Region</th>
                            <th scope="col">Brand</th>
                            <th scope="col">City</th>
                            <th scope="col">Status</th>
                            <th scope="col">Actions</th>
                        </tr>
                    </x-slot:head>

                    @foreach ($branches as $branch)
                        <tr>
                            <td data-label="Branch">
                                <div class="flex min-w-0 items-center gap-2">
                                    <span class="grid h-8 w-8 shrink-0 place-items-center rounded-full bg-[var(--ui-navy-700)] text-white" aria-hidden="true">
                                        <x-icons.map-pin width="16" height="16" />
                                    </span>
                                    <div class="min-w-0">
                                        <a class="{{ $branchLink }}" href="{{ route('admin.branches.show', $branch) }}">{{ $branch->name }}</a>
                                        <span class="block text-xs text-[var(--ui-ink-muted)]">{{ $branch->code }}</span>
                                    </div>
                                </div>
                            </td>
                            <td data-label="Area / Region">{{ $regionLabels[$branch->id] }}</td>
                            <td data-label="Brand">{{ $branch->brands->pluck('name')->join(', ') ?: ($branch->brand ?: '—') }}</td>
                            <td data-label="City">{{ $cities[$branch->code] ?? '—' }}</td>
                            <td data-label="Status">
                                <x-ui.badge :variant="$branch->is_active ? 'active' : 'inactive'">
                                    {{ $branch->is_active ? 'Active' : 'Inactive' }}
                                </x-ui.badge>
                            </td>
                            <td data-label="Actions">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <x-ui.button :href="route('admin.branches.show', $branch)" variant="secondary" size="sm" icon-only
                                        aria-label="View {{ $branch->name }}" title="View Branch">
                                        <x-slot:icon><x-icons.eye /></x-slot:icon>
                                    </x-ui.button>
                                    <x-ui.button :href="route('admin.branches.edit', $branch)" variant="secondary" size="sm" icon-only
                                        aria-label="Edit {{ $branch->name }}" title="Edit Branch">
                                        <x-slot:icon><x-icons.pencil /></x-slot:icon>
                                    </x-ui.button>
                                    <x-ui.button type="button" variant="soft-danger" size="sm" icon-only
                                        aria-label="Delete {{ $branch->name }}" title="Delete Branch"
                                        data-dialog-open="delete-branch" data-branch-name="{{ $branch->name }}"
                                        data-branch-delete-url="{{ route('admin.branches.destroy', $branch) }}">
                                        <x-slot:icon><x-icons.trash-2 /></x-slot:icon>
                                    </x-ui.button>
                                </div>
                            </td>
                        </tr>
                    @endforeach

                    @if ($branches->isEmpty())
                        <x-slot:empty>No branches match the selected filters.</x-slot:empty>
                    @endif
                </x-ui.table>
            @else
                <div class="grid min-w-0 items-start gap-4 lg:grid-cols-2 2xl:grid-cols-3" data-directory-layout="horizontal">
                    @forelse ($branches->groupBy(fn ($branch) => $regionLabels[$branch->id]) as $label => $group)
                        <x-ui.panel :title="$label" :flush="true">
                            <ul class="divide-y divide-[var(--ui-divider)]">
                                @foreach ($group as $branch)
                                    @php
                                        $brandNames = $branch->brands->pluck('name')->join(', ') ?: $branch->brand;
                                        $details = collect([$brandNames, $cities[$branch->code] ?? null])->filter()->join(' · ');
                                    @endphp
                                    <li>
                                        <a class="flex min-h-11 flex-wrap items-baseline justify-between gap-x-3 gap-y-1 px-4 py-2 text-sm hover:bg-[var(--ui-cobalt-soft)]"
                                            href="{{ route('admin.branches.show', $branch) }}">
                                            <span class="{{ $branchLink }}">{{ $branch->name }}</span>
                                            <span class="text-[var(--ui-ink-muted)]">
                                                @if ($details !== '')
                                                    {{ $details }}
                                                @endif
                                                @unless ($branch->is_active)
                                                    <x-ui.badge variant="inactive" size="sm">Inactive</x-ui.badge>
                                                @endunless
                                            </span>
                                        </a>
                                    </li>
                                @endforeach
                            </ul>
                        </x-ui.panel>
                    @empty
                        <x-ui.panel class="col-span-full">
                            <p class="text-sm text-[var(--ui-ink-muted)]">No branches match the selected filters.</p>
                        </x-ui.panel>
                    @endforelse
                </div>
            @endif
        </div>
    </div>

    @include('admin.areas-branches.create-dialogs')
    @include('admin.areas-branches.delete-dialog', ['branch' => null])

    <script>
        (() => {
            const dialog = document.getElementById('delete-branch');
            const branchName = dialog.querySelector('[data-delete-branch-name]');
            const confirm = dialog.querySelector('[data-delete-branch-confirm]');

            document.addEventListener('click', (event) => {
                const trigger = event.target.closest('[data-branch-delete-url]');
                if (!trigger) return;

                branchName.textContent = trigger.dataset.branchName;
                confirm.form.action = trigger.dataset.branchDeleteUrl;
                confirm.disabled = false;
            }, { capture: true });

            dialog.addEventListener('close', () => {
                confirm.disabled = true;
                confirm.form.removeAttribute('action');
            });
        })();
    </script>
</x-app-layout>

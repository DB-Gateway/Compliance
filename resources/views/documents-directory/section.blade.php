@php
    $icon = match ($key) {
        'lease', 'business_permit' => 'clipboard-list',
        'project', 'dnd_requirements' => 'building-2',
        'lto_accreditation' => 'award',
        'photos' => 'camera',
        default => 'file-text',
    };
    $today = \Carbon\CarbonImmutable::today(config('compliance.sla.timezone', 'Asia/Manila'));
@endphp

@if ($key !== 'storage')
<section aria-labelledby="dnd-documents-{{ $key }}"
    class="min-w-0 rounded-xl border border-[var(--ui-border)] bg-[var(--ui-surface)]">
    <header class="flex items-center gap-3 rounded-t-xl bg-[var(--ui-surface-subtle)] px-4 py-3">
        <span class="pl-fm-subfolder-icon shrink-0" aria-hidden="true">
            <x-dynamic-component :component="'icons.'.$icon" width="17" height="17" />
        </span>
        <div class="min-w-0">
            <h3 id="dnd-documents-{{ $key }}" class="text-sm font-bold text-[var(--ui-ink-strong)]">{{ $label }}</h3>
            @if ($sectionFiles->isEmpty())
                <p class="mt-0.5 text-xs text-[var(--ui-ink-muted)]">
                    @if ($files->hasPages())
                        No documents from this section on this page.
                    @elseif ($search !== '')
                        No documents match your search.
                    @else
                        No documents uploaded.
                    @endif
                </p>
            @endif
        </div>
    </header>
@endif

    @if ($key === 'project')
        @foreach (['contractor' => 'Contractors', 'soa' => 'Statements of Account'] as $kind => $heading)
            @php($projectFolders = $sectionFiles->where('kind', $kind))
            @if ($projectFolders->isNotEmpty())
                <div class="m-3">
                    <h4 class="mb-2 text-xs font-semibold text-[var(--ui-ink-muted)]">{{ $heading }}</h4>
                    <div class="divide-y divide-[var(--ui-border)] overflow-hidden rounded-lg border border-[var(--ui-border)]">
                        @foreach ($sort === 'updated_desc' ? $projectFolders->sortBy('position') : $projectFolders as $folder)
                            <details class="group" @if ($search !== '') open @endif>
                                <summary class="flex cursor-pointer list-none items-center gap-3 px-3.5 py-3 hover:bg-[var(--ui-surface-subtle)] group-open:bg-[var(--ui-surface-subtle)]">
                                    <span class="pl-fm-subfolder-icon shrink-0" aria-hidden="true"><x-icons.folder width="18" height="18" /></span>
                                    <span class="min-w-0 flex-1 break-words text-sm font-semibold text-[var(--ui-ink-strong)]">{{ $folder['title'] }}</span>
                                    <span class="whitespace-nowrap text-xs text-[var(--ui-ink-muted)]">
                                        {{ $folder['children']->count() }} {{ Str::plural('file', $folder['children']->count()) }}
                                    </span>
                                    <x-icons.chevron-right width="16" height="16" class="shrink-0 text-[var(--ui-ink-muted)] group-open:rotate-90" />
                                </summary>
                                @include('documents-directory.file-list', ['sectionFiles' => $folder['children']])
                            </details>
                        @endforeach
                    </div>
                </div>
            @endif
        @endforeach
    @endif
    @include('documents-directory.file-list', ['sectionFiles' => $sectionFiles->whereNull('children')])
@if ($key !== 'storage')
</section>
@endif

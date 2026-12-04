@php
    $notStarted = in_array($doc['eval']['status'] ?? 'valid', ['missing', 'undecided'], true);
    $isOptional = $doc['is_not_applicable'] ?? false;
    $complete = $doc['eval']['passes_gate'] ?? true;
@endphp
<div class="pl-checklist-label">
    @if ($notStarted)
        <span class="sr-only" x-text="checklistStatus('not-started', 'dnd-requirements', @js($doc['key'])) === 'pending' ? 'Pending:' : 'Not Started:'">Not Started:</span>
    @else
        <span class="sr-only">{{ $isOptional ? 'Optional:' : ($complete ? 'Complete:' : 'Pending:') }}</span>
    @endif
    @if ($isOptional)
        <span class="inline-grid w-4 shrink-0 place-items-center text-[var(--ui-ink-muted)]" aria-hidden="true">
            <x-icons.circle-minus width="13" height="13" />
        </span>
    @elseif ($complete && ($showCompleteIcon ?? true))
        <span class="dd-repo-check" aria-hidden="true">
            <x-icons.circle-check width="13" height="13" />
        </span>
    @elseif (! $complete)
        <span class="inline-grid w-4 shrink-0 place-items-center text-[var(--ui-status-current-accent)]" aria-hidden="true">
            <span @if ($notStarted) x-show="checklistStatus('not-started', 'dnd-requirements', @js($doc['key'])) === 'pending'" x-cloak @endif>
                <x-icons.clock width="13" height="13" />
            </span>
        </span>
    @endif
    @if (($previewName ?? false) && $doc['preview_url'])
        <button type="button" class="min-w-0 break-words text-left underline underline-offset-2 hover:text-[var(--ui-cobalt-700)]"
            aria-label="Preview {{ $doc['label'] }}"
            @click="$dispatch('company-document-preview', @js([
                'title' => $doc['label'].' — '.$site->operating_name,
                'file_name' => $doc['file_name'] ?: $doc['label'],
                'preview_url' => $doc['preview_url'],
                'download_url' => $doc['download_url'],
            ]))">{{ $doc['label'] }}</button>
    @else
        <span class="min-w-0 break-words">{{ $doc['label'] }}</span>
    @endif
</div>

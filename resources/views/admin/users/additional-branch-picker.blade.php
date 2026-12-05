<fieldset aria-describedby="additional-branch-hint{{ $assignmentError ? ' additional-branch-error' : '' }}">
    <legend class="ui-field-label">Additional Branches</legend>
    <p id="additional-branch-hint" class="ui-field-hint mt-1">Optional. Choose branches across any area.</p>

    @if ($branches->isNotEmpty())
        <x-ui.select id="assigned_branch_ids" name="assigned_branch_ids[]" multiple size="5"
            aria-label="Additional Branches" :aria-describedby="$assignmentError ? 'additional-branch-hint additional-branch-error' : 'additional-branch-hint'"
            :invalid="filled($assignmentError)" class="mt-2">
            @foreach ($branches as $branch)
                <option value="{{ $branch->id }}" @selected(in_array((string) $branch->id, $selectedBranchIds, true))>
                    {{ $branch->name }}{{ $branch->area ? ' — '.$branch->area->name : '' }}{{ $branch->is_active ? '' : ' (Inactive)' }}
                </option>
            @endforeach
        </x-ui.select>

        <div data-additional-branch-picker hidden>
            <div class="my-2 flex flex-wrap gap-2">
                <x-ui.button type="button" variant="secondary" size="sm" data-select-all aria-controls="additional-branch-list">Select All</x-ui.button>
                <x-ui.button type="button" variant="secondary" size="sm" data-clear-all aria-controls="additional-branch-list">Clear All</x-ui.button>
            </div>
            <div id="additional-branch-list" data-branch-choices
                class="max-h-44 overflow-auto rounded-lg border border-[var(--ui-border)] bg-white px-3 py-2"></div>
        </div>
    @else
        <p class="ui-field-hint">No branches available.</p>
    @endif

    @if ($assignmentError)
        <p id="additional-branch-error" class="ui-field-error" role="alert">{{ $assignmentError }}</p>
    @endif
</fieldset>

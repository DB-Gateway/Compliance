@php
    $resetOptions = \App\Services\DatabaseResetService::OPTIONS;
    $dealerOptions = array_intersect_key($resetOptions, array_flip(['dnd', 'permits', 'lto', 'inventory']));
    $otherOptions = array_diff_key($resetOptions, $dealerOptions);
    $resetConfirmation = session('reset_confirmation');
    $reviewedCategories = $resetConfirmation ? session('verified_reset.categories', []) : [];
    $selectedCategories = old('categories', $reviewedCategories);
    $categoryError = $errors->first('categories') ?: $errors->first('categories.*');
    $resetSelection = \Illuminate\Support\Js::from([
        'selected' => $selectedCategories,
        'options' => array_keys($resetOptions),
        'dealerOptions' => array_keys($dealerOptions),
        'reviewing' => false,
        'passwordVisible' => false,
    ]);
@endphp

<x-ui.dialog id="verify-reset" title="Reset Database" description="Choose which workspaces to clear for all users. Verify your administrator password."
    :open="$errors->has('reset_password') || filled($categoryError)" class="database-reset-dialog"
    :x-data="$resetSelection"
    x-on:close="$refs.password.value = ''; passwordVisible = false"
    x-on:keydown.escape.stop x-on:pageshow.window="reviewing = false; passwordVisible = false">
    <form id="verify-reset-form" method="POST" action="{{ route('admin.database.verify') }}" x-on:submit="reviewing = true">
        @csrf
        <fieldset @if ($categoryError) aria-describedby="reset-categories-error" @endif>
            <legend class="database-reset-legend">Select data to reset</legend>
            <div class="mb-2 flex justify-end">
                <x-ui.button type="button" variant="secondary" size="sm" aria-controls="database-reset-options"
                    x-on:click="selected = selected.length === options.length ? [] : [...options]" x-bind:disabled="reviewing">
                    <span x-text="selected.length === options.length ? 'Clear all' : 'Select all'">Select all</span>
                </x-ui.button>
            </div>
            <div id="database-reset-options" class="database-reset-options">
                <div role="group" aria-labelledby="reset-dealer-label">
                    <label class="database-reset-option database-reset-group">
                        <input type="checkbox" class="ui-checkbox" aria-controls="reset-dealer-options"
                            x-bind:checked="dealerOptions.every(option => selected.includes(option))"
                            x-effect="$el.indeterminate = dealerOptions.some(option => selected.includes(option)) && !dealerOptions.every(option => selected.includes(option))"
                            x-on:change="selected = $el.checked ? [...new Set([...selected, ...dealerOptions])] : selected.filter(option => !dealerOptions.includes(option))"
                            @checked(array_diff(array_keys($dealerOptions), $selectedCategories) === [])
                            @unless ($errors->has('reset_password')) autofocus @endunless>
                        <span id="reset-dealer-label" class="database-reset-option-label">Dealer Operations</span>
                    </label>
                    <div id="reset-dealer-options" class="database-reset-suboptions">
                        @foreach ($dealerOptions as $key => $option)
                            @include('admin.reset-data-option')
                        @endforeach
                    </div>
                </div>

                @foreach ($otherOptions as $key => $option)
                    @include('admin.reset-data-option')
                @endforeach
            </div>
            @if ($categoryError)
                <x-ui.field-error id="reset-categories-error" class="mt-2" :message="$categoryError" />
            @endif
        </fieldset>

        <p class="database-reset-detail mt-3">Accounts, companies, organization data and audit history stay. Shared sites and files stay where still in use.</p>
        <a class="ui-table-ref mt-1 inline-block" href="{{ route('admin.audit-logs.index', ['cleanup' => 'start']) }}">Clear audit logs</a>

        <x-ui.field class="mt-4" label="Administrator password" for="reset-password" name="reset_password" required>
            <div class="flex items-center gap-2">
                <x-ui.input id="reset-password" name="password" type="password" autocomplete="current-password"
                    class="min-w-0 flex-1" x-ref="password" x-bind:type="passwordVisible ? 'text' : 'password'"
                    :autofocus="$errors->has('reset_password')" :aria-invalid="$errors->has('reset_password') ? 'true' : null"
                    :aria-describedby="$errors->has('reset_password') ? 'reset-password-error' : null" required />
                <x-ui.button type="button" variant="secondary" class="shrink-0" aria-controls="reset-password"
                    aria-label="Show administrator password"
                    x-bind:aria-label="passwordVisible ? 'Hide administrator password' : 'Show administrator password'"
                    x-on:click="passwordVisible = !passwordVisible">
                    <span x-text="passwordVisible ? 'Hide' : 'Show'">Show</span>
                </x-ui.button>
            </div>
        </x-ui.field>
    </form>

    <x-slot:footer>
        <p class="database-reset-count" aria-live="polite" x-text="`${selected.length} selected`">{{ count($selectedCategories) }} selected</p>
        <x-ui.button type="button" variant="secondary" data-dialog-close>Cancel</x-ui.button>
        <x-ui.button form="verify-reset-form" :disabled="$selectedCategories === []" x-bind:disabled="!selected.length || reviewing">
            <span x-text="reviewing ? 'Verifying…' : 'Review reset'">Review reset</span>
        </x-ui.button>
    </x-slot:footer>
</x-ui.dialog>

@if ($resetConfirmation && $reviewedCategories !== [])
    <x-ui.dialog id="confirm-reset" title="Review database reset" description="Confirm the data you want to permanently delete."
        variant="danger" :open="true" class="database-reset-dialog" x-data="{ resetting: false }" x-on:pageshow.window="resetting = false">
        <form id="confirm-reset-form" method="POST" action="{{ route('admin.database.reset') }}" x-on:submit="resetting = true">
            @csrf
            <input type="hidden" name="confirmation" value="{{ $resetConfirmation }}">
            <ul class="database-reset-review" aria-label="Selected data">
                @foreach ($reviewedCategories as $key)
                    <li>
                        <x-icons.check class="database-reset-check" />
                        <span>
                            <span class="database-reset-option-label">{{ $resetOptions[$key]['label'] }}</span>
                            <span class="database-reset-detail">{{ $resetOptions[$key]['description'] }}</span>
                        </span>
                    </li>
                @endforeach
            </ul>
            <p class="mt-4"><strong>This reset cannot be undone.</strong> This affects all users. Shared sites and files still in use are kept. Pause work in the selected areas before resetting.</p>
        </form>

        <x-slot:footer>
            <x-ui.button type="button" variant="ghost" class="mr-auto" data-dialog-open="verify-reset"
                x-on:click="$el.closest('dialog').close()">Edit selection</x-ui.button>
            <x-ui.button type="button" variant="secondary" data-dialog-close autofocus>Cancel</x-ui.button>
            <x-ui.button form="confirm-reset-form" variant="danger" x-bind:disabled="resetting">
                <span x-text="resetting ? 'Resetting…' : 'Reset selected data'">Reset selected data</span>
            </x-ui.button>
        </x-slot:footer>
    </x-ui.dialog>
@endif

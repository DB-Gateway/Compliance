@php
    $resetOptions = \App\Services\DatabaseResetService::OPTIONS;
    $resetConfirmation = session('reset_confirmation');
    $reviewedCategories = $resetConfirmation ? session('verified_reset.categories', []) : [];
    $selectedCategories = old('categories', $reviewedCategories);
    $categoryError = $errors->first('categories') ?: $errors->first('categories.*');
@endphp

<x-ui.dialog id="verify-reset" title="Reset Database" description="Choose what to delete, then verify your administrator password."
    :open="$errors->has('reset_password') || filled($categoryError)" class="database-reset-dialog"
    :x-data="'{ selected: '.\Illuminate\Support\Js::from($selectedCategories).', reviewing: false }'"
    x-on:close="$refs.password.value = ''" x-on:keydown.escape.stop x-on:pageshow.window="reviewing = false">
    <form id="verify-reset-form" method="POST" action="{{ route('admin.database.verify') }}" x-on:submit="reviewing = true">
        @csrf
        <fieldset @if ($categoryError) aria-describedby="reset-categories-error" @endif>
            <legend class="database-reset-legend">Select data to reset</legend>
            <div class="database-reset-options">
                @foreach ($resetOptions as $key => $option)
                    <label class="database-reset-option">
                        <input type="checkbox" name="categories[]" value="{{ $key }}" x-model="selected"
                            aria-labelledby="reset-{{ $key }}-label" aria-describedby="reset-{{ $key }}-description"
                            @checked(in_array($key, $selectedCategories, true))
                            @if ($loop->first && ! $errors->has('reset_password')) autofocus @endif>
                        <span>
                            <span id="reset-{{ $key }}-label" class="database-reset-option-label">{{ $option['label'] }}</span>
                            <span id="reset-{{ $key }}-description" class="database-reset-detail">{{ $option['description'] }}</span>
                        </span>
                    </label>
                @endforeach
            </div>
            @if ($categoryError)
                <p id="reset-categories-error" class="ui-field-error mt-2" role="alert">{{ $categoryError }}</p>
            @endif
        </fieldset>

        <p class="database-reset-detail mt-3">Protected data includes user accounts, company folders, areas, branches and audit history.</p>

        <x-ui.field class="mt-4" label="Administrator password" for="reset-password" name="reset_password" required>
            <x-ui.input id="reset-password" name="password" type="password" autocomplete="current-password"
                x-ref="password" :autofocus="$errors->has('reset_password')" :aria-invalid="$errors->has('reset_password') ? 'true' : null"
                :aria-describedby="$errors->has('reset_password') ? 'reset-password-error' : null" required />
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
            <p class="mt-4"><strong>This reset cannot be undone.</strong> Pause work in the selected areas before resetting.</p>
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

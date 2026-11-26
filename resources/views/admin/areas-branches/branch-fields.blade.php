@php
    $branchFieldErrors = $errors->getBag($fieldErrorBag);
    $brandError = $branchFieldErrors->first('brand_ids') ?: $branchFieldErrors->first('brand_ids.*');
@endphp

<div class="grid gap-4 sm:grid-cols-2">
    <x-ui.field label="Branch Name" :for="$fieldPrefix.'-name'" name="name" :error-bag="$fieldErrorBag" :required="true">
        <x-ui.input :id="$fieldPrefix.'-name'" name="name" :value="$branchValues['name'] ?? ''" :error-bag="$fieldErrorBag" maxlength="150" required autofocus />
    </x-ui.field>

    <x-ui.field label="Branch Code" :for="$fieldPrefix.'-code'" name="code" :error-bag="$fieldErrorBag" :required="true">
        <x-ui.input :id="$fieldPrefix.'-code'" name="code" :value="$branchValues['code'] ?? ''" :error-bag="$fieldErrorBag" maxlength="50" required />
    </x-ui.field>

    <x-ui.field label="Assigned Area" :for="$fieldPrefix.'-area'" name="area_id" :error-bag="$fieldErrorBag" :required="true"
        :hint="$editingBranch ? 'Changing the area also moves accounts that use this branch as their primary branch.' : null">
        <x-ui.select :id="$fieldPrefix.'-area'" name="area_id" :error-bag="$fieldErrorBag" :aria-describedby="$editingBranch ? $fieldPrefix.'-area-hint' : null" required>
            <option value="">Select area</option>
            @foreach ($areas as $area)
                <option value="{{ $area->id }}" @selected((string) ($branchValues['area_id'] ?? '') === (string) $area->id)>{{ $area->name }}</option>
            @endforeach
        </x-ui.select>
    </x-ui.field>

    @if ($editingBranch)
        <x-ui.field label="Branch Status" :for="$fieldPrefix.'-status'" name="is_active" :error-bag="$fieldErrorBag" :required="true">
            <x-ui.select :id="$fieldPrefix.'-status'" name="is_active" :error-bag="$fieldErrorBag" required>
                <option value="1" @selected((bool) $branchValues['is_active'])>Active</option>
                <option value="0" @selected(! $branchValues['is_active'])>Inactive</option>
            </x-ui.select>
        </x-ui.field>
    @endif

    <fieldset class="sm:col-span-2" @if ($brandError) aria-describedby="{{ $fieldPrefix }}-brands-error" @endif>
        <legend class="ui-field-label mb-2">Brands <span class="ui-field-required" aria-hidden="true">*</span><span class="sr-only">(Required)</span></legend>
        <div class="grid max-h-48 gap-2 overflow-y-auto rounded-lg border border-slate-200 p-3 sm:grid-cols-2">
            @foreach ($brands as $brand)
                <label class="flex items-start gap-2 text-sm">
                    <input type="checkbox" name="brand_ids[]" value="{{ $brand->id }}" @checked(in_array($brand->id, $selectedBrandIds)) class="mt-0.5 rounded border-slate-300 text-[var(--ui-cobalt-600)]">
                    <span>{{ $brand->name }}</span>
                </label>
            @endforeach
        </div>
        @if ($brandError)
            <p id="{{ $fieldPrefix }}-brands-error" class="ui-field-error" role="alert">{{ $brandError }}</p>
        @endif
    </fieldset>

    <x-ui.field label="Branch Head Name" :for="$fieldPrefix.'-head-name'" name="branch_head_name" :error-bag="$fieldErrorBag">
        <x-ui.input :id="$fieldPrefix.'-head-name'" name="branch_head_name" :value="$branchValues['branch_head_name'] ?? ''" :error-bag="$fieldErrorBag" maxlength="150" />
    </x-ui.field>

    <x-ui.field label="Branch Head Role" :for="$fieldPrefix.'-head-role'" name="branch_head_role" :error-bag="$fieldErrorBag">
        <x-ui.input :id="$fieldPrefix.'-head-role'" name="branch_head_role" :value="$branchValues['branch_head_role'] ?? ''" :error-bag="$fieldErrorBag" maxlength="50" />
    </x-ui.field>

    <x-ui.field label="Branch Head Mobile" :for="$fieldPrefix.'-head-mobile'" name="branch_head_mobile" :error-bag="$fieldErrorBag">
        <x-ui.input :id="$fieldPrefix.'-head-mobile'" type="tel" name="branch_head_mobile" :value="$branchValues['branch_head_mobile'] ?? ''" :error-bag="$fieldErrorBag" maxlength="50" />
    </x-ui.field>

    <x-ui.field label="Address" :for="$fieldPrefix.'-address'" name="address" :error-bag="$fieldErrorBag" class="sm:col-span-2">
        <x-ui.textarea :id="$fieldPrefix.'-address'" name="address" :error-bag="$fieldErrorBag" maxlength="500" rows="2">{{ $branchValues['address'] ?? '' }}</x-ui.textarea>
    </x-ui.field>
</div>

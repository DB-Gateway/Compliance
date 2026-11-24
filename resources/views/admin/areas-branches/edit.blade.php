<x-app-layout>
    <style>
        .branch-edit-page {
            padding: 22px 28px 28px;
        }

        .branch-edit-header {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 16px;
            margin-bottom: 16px;
        }

        .branch-edit-eyebrow {
            margin: 0 0 5px;
            color: #f51b3f;
            font-size: 10px;
            font-weight: 800;
            letter-spacing: 1.3px;
        }

        .branch-edit-title {
            margin: 0;
            color: #0a2449;
            font-size: 24px;
            font-weight: 800;
        }

        .branch-edit-subtitle {
            margin: 6px 0 0;
            color: #61759a;
            font-size: 12px;
        }

        .branch-edit-card {
            border: 1px solid #dce5f2;
            border-radius: 10px;
            background: #ffffff;
        }

        .branch-edit-card-body {
            padding: 20px;
        }

        .branch-edit-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 15px 16px;
        }

        .branch-edit-field.full {
            grid-column: 1 / -1;
        }

        .branch-edit-field label {
            display: block;
            margin-bottom: 6px;
            color: #405574;
            font-size: 11px;
            font-weight: 800;
        }

        .branch-edit-field input,
        .branch-edit-field select {
            box-sizing: border-box;
            width: 100%;
            min-height: 39px;
            padding: 8px 10px;
            border: 1px solid #cfdbea;
            border-radius: 7px;
            color: #17365f;
            font-size: 13px;
            outline: none;
        }

        .branch-edit-field select[multiple] {
            min-height: 145px;
            padding: 7px;
        }

        .branch-edit-field input:focus,
        .branch-edit-field select:focus {
            border-color: #246bfd;
            box-shadow: 0 0 0 3px rgba(36, 107, 253, .10);
        }

        .branch-edit-help {
            margin-top: 5px;
            color: #7183a1;
            font-size: 10px;
        }

        .branch-edit-error {
            margin-top: 5px;
            color: #dc2626;
            font-size: 11px;
        }

        .branch-edit-actions {
            display: flex;
            justify-content: flex-end;
            gap: 8px;
            margin-top: 20px;
        }

        .branch-edit-button {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 36px;
            padding: 8px 12px;
            border: 0;
            border-radius: 7px;
            background: #246bfd;
            color: #ffffff;
            cursor: pointer;
            font-size: 12px;
            font-weight: 800;
            text-decoration: none;
        }

        .branch-edit-button:hover {
            background: #1457db;
        }

        .branch-edit-button-secondary {
            border: 1px solid #cfdbea;
            background: #ffffff;
            color: #304b70;
        }

        .branch-edit-button-secondary:hover {
            background: #f7f9fc;
        }

        @media (max-width: 700px) {
            .branch-edit-page {
                padding: 18px 14px;
            }

            .branch-edit-header,
            .branch-edit-grid {
                grid-template-columns: 1fr;
                flex-direction: column;
            }
        }
    </style>

    <div class="branch-edit-page">
        <div class="branch-edit-header">
            <div>
                <p class="branch-edit-eyebrow">BRANCH MASTER DATA</p>
                <h1 class="branch-edit-title">Edit Branch</h1>
                <p class="branch-edit-subtitle">
                    Update branch information, area, brands, and operational status.
                </p>
            </div>

            <a class="concern-button secondary branch-edit-button branch-edit-button-secondary"
                href="{{ route('admin.branches.show', $branch) }}">
                ← Back to Branch
            </a>
        </div>

        <section class="branch-edit-card">
            <div class="branch-edit-card-body">
                <form method="POST" action="{{ route('admin.branches.update', $branch) }}">
                    @csrf
                    @method('PUT')

                    <div class="branch-edit-grid">
                        <div class="branch-edit-field">
                            <label for="name">Branch Name *</label>
                            <input id="name" name="name" value="{{ old('name', $branch->name) }}" required>

                            @error('name')
                            <div class="branch-edit-error">{{ $message }}</div>
                            @enderror
                        </div>

                        <div class="branch-edit-field">
                            <label for="code">Branch Code *</label>
                            <input id="code" name="code" value="{{ old('code', $branch->code) }}" required>

                            @error('code')
                            <div class="branch-edit-error">{{ $message }}</div>
                            @enderror
                        </div>

                        <div class="branch-edit-field">
                            <label for="area_id">Assigned Area *</label>
                            <select id="area_id" name="area_id" required>
                                <option value="">Select area</option>

                                @foreach ($areas as $area)
                                <option value="{{ $area->id }}" {{ (string) old('area_id', $branch->area_id) ===
                                    (string) $area->id ? 'selected' : '' }}>
                                    {{ $area->name }}
                                </option>
                                @endforeach
                            </select>

                            @error('area_id')
                            <div class="branch-edit-error">{{ $message }}</div>
                            @enderror
                        </div>

                        <div class="branch-edit-field">
                            <label for="is_active">Branch Status *</label>
                            <select id="is_active" name="is_active" required>
                                <option value="1" {{ (string) old('is_active', $branch->is_active ? '1' : '0') === '1' ?
                                    'selected' : '' }}>
                                    Active
                                </option>

                                <option value="0" {{ (string) old('is_active', $branch->is_active ? '1' : '0') === '0' ?
                                    'selected' : '' }}>
                                    Inactive
                                </option>
                            </select>

                            @error('is_active')
                            <div class="branch-edit-error">{{ $message }}</div>
                            @enderror
                        </div>

                        <div class="branch-edit-field full">
                            <label for="brand_ids">Brand / Brands *</label>
                            <select id="brand_ids" name="brand_ids[]" multiple required>
                                @foreach ($brands as $brand)
                                <option value="{{ $brand->id }}" {{ in_array($brand->id, old('brand_ids',
                                    $branch->brands->pluck('id')->all())) ? 'selected' : '' }}>
                                    {{ $brand->name }}
                                </option>
                                @endforeach
                            </select>

                            <div class="branch-edit-help">
                                Hold <strong>Ctrl</strong> while selecting multiple brands.
                            </div>

                            @error('brand_ids')
                            <div class="branch-edit-error">{{ $message }}</div>
                            @enderror
                        </div>
                    </div>

                    <div class="branch-edit-actions">
                        <a class="branch-edit-button branch-edit-button-secondary"
                            href="{{ route('admin.branches.show', $branch) }}">
                            Cancel
                        </a>

                        <button class="branch-edit-button" type="submit">
                            Save Changes
                        </button>
                    </div>
                </form>
            </div>
        </section>
    </div>
</x-app-layout>

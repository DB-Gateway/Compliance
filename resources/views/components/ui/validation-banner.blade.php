@props([
    'id' => null,
    'title' => null,
    'message' => null,
    'messages' => [],
    'hidden' => false,
])

@once
    <style>
        .ui-validation-banner {
            display: flex;
            align-items: center;
            gap: 8px;
            background-color: #fef2f2;
            border: 1px solid #fecaca;
            border-left: 4px solid #dc2626;
            color: #991b1b;
            padding: 8px 12px;
            font-size: 12.5px;
            font-weight: 600;
            margin-top: 8px;
            border-radius: 4px;
        }
        .ui-validation-banner[hidden] {
            display: none;
        }
        .ui-validation-banner-icon {
            flex-shrink: 0;
            color: #dc2626;
            display: inline-flex;
            align-items: center;
        }
        .ui-validation-banner-body {
            display: grid;
            gap: 2px;
            min-width: 0;
        }
        .ui-validation-banner-title {
            font-weight: 700;
        }
        .ui-validation-banner-list {
            margin: 2px 0 0;
            padding-left: 18px;
            font-weight: 500;
            list-style: disc;
        }
    </style>
    <script>
        window.GwValidation = window.GwValidation || {
            resolveEl(target) {
                return typeof target === 'string' ? document.getElementById(target) : target;
            },
            show(banner, message) {
                const el = this.resolveEl(banner);
                if (!el) return;
                if (message) {
                    const textEl = el.querySelector('[data-validation-message]');
                    if (textEl) textEl.textContent = message;
                }
                el.hidden = false;
            },
            hide(banner) {
                const el = this.resolveEl(banner);
                if (el) el.hidden = true;
            },
            bindForm({ form, isActive = () => true, fields = [] }) {
                const formEl = this.resolveEl(form);
                if (!formEl) return;

                const resolved = fields.map((cfg) => ({
                    input: this.resolveEl(cfg.input),
                    errorTarget: this.resolveEl(cfg.errorTarget || cfg.input),
                    banner: this.resolveEl(cfg.banner),
                    focusTarget: cfg.focusTarget ? this.resolveEl(cfg.focusTarget) : null,
                    errorClass: cfg.errorClass || 'paper-input-error',
                    isValid: cfg.isValid || ((el) => Boolean(el && String(el.value || '').trim() !== '')),
                }));

                resolved.forEach((f) => {
                    if (!f.input) return;
                    const evt = f.input.type === 'file' ? 'change' : 'input';
                    f.input.addEventListener(evt, () => {
                        if (f.isValid(f.input)) {
                            f.errorTarget?.classList.remove(f.errorClass);
                            this.hide(f.banner);
                        }
                    });
                });

                const validate = () => {
                    if (!isActive()) return true;
                    let firstInvalid = null;

                    resolved.forEach((f) => {
                        if (!f.input) return;
                        if (!f.isValid(f.input)) {
                            f.errorTarget?.classList.add(f.errorClass);
                            this.show(f.banner);
                            firstInvalid = firstInvalid || f.focusTarget || f.input;
                        } else {
                            f.errorTarget?.classList.remove(f.errorClass);
                            this.hide(f.banner);
                        }
                    });

                    if (firstInvalid) {
                        firstInvalid.scrollIntoView({ behavior: 'smooth', block: 'center' });
                        firstInvalid.focus?.();
                        return false;
                    }
                    return true;
                };

                resolved.forEach((f) => {
                    f.input?.addEventListener('invalid', (e) => {
                        e.preventDefault();
                        validate();
                    });
                });

                formEl.addEventListener('submit', (e) => {
                    if (!validate()) {
                        e.preventDefault();
                    }
                });
            },
        };
    </script>
@endonce

<div
    @if ($id) id="{{ $id }}" @endif
    role="alert"
    @if ($hidden) hidden @endif
    {{ $attributes->merge(['class' => 'ui-validation-banner']) }}
>
    <span class="ui-validation-banner-icon" aria-hidden="true"><x-icons.triangle-alert /></span>
    <span class="ui-validation-banner-body" data-validation-message>
        @if ($title)
            <span class="ui-validation-banner-title">{{ $title }}</span>
        @endif
        @if ($message)
            <span>{{ $message }}</span>
        @elseif (count($messages) > 1)
            <ul class="ui-validation-banner-list">
                @foreach ($messages as $item)
                    <li>{{ $item }}</li>
                @endforeach
            </ul>
        @elseif (count($messages) === 1)
            <span>{{ $messages[0] }}</span>
        @else
            {{ $slot }}
        @endif
    </span>
</div>

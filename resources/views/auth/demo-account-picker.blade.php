@inject('demoLoginAccounts', 'App\Services\DemoLoginAccounts')

@php
    $demoAccounts = $demoLoginAccounts->accounts();
@endphp

@if ($demoAccounts !== [])
    @section('demoAccountStyles')
        <style>
            .login-shell:has(> .demo-account-picker) {
                align-content: center;
                gap: 20px;
            }

            @media (min-width: 1024px) {
                .login-shell:has(> .demo-account-picker) {
                    grid-template-columns: minmax(0, 1fr) 390px minmax(0, 1fr);
                    align-items: center;
                    column-gap: 24px;
                    padding-inline: clamp(20px, 3vw, 48px);
                }

                .login-shell:has(> .demo-account-picker) > .login-card {
                    grid-column: 2;
                }

                .login-shell > .demo-account-picker {
                    grid-column: 3;
                    justify-self: end;
                }
            }

            .demo-account-picker {
                width: min(360px, 100%);
                min-width: 0;
                padding: 16px;
                border: 1px solid rgba(255, 255, 255, 0.12);
                border-radius: 12px;
                background: rgba(15, 23, 42, 0.88);
                color: #e2e8f0;
            }

            .debug-fill-list {
                display: grid;
                gap: 6px;
                max-height: 55vh;
                max-height: min(460px, 55svh);
                margin: 0;
                overflow-y: auto;
                padding: 4px;
                list-style: none;
            }

            #debugAutoFillContainer .debug-fill-btn {
                display: grid;
                align-content: center;
                gap: 2px;
                min-height: 44px;
                width: 100%;
                padding: 6px 10px;
                border: 1px solid rgba(255, 255, 255, 0.12);
                border-radius: 9px;
                background: rgba(255, 255, 255, 0.045);
                color: #f1f5f9;
                cursor: pointer;
                text-align: left;
                overflow-wrap: anywhere;
                transition: background 0.15s ease, border-color 0.15s ease;
            }

            #debugAutoFillContainer .debug-fill-btn:hover {
                border-color: rgba(251, 191, 36, 0.6);
                background: rgba(255, 255, 255, 0.09);
            }

            #debugAutoFillContainer .debug-fill-btn:focus-visible {
                outline: 3px solid #fbbf24;
                outline-offset: 2px;
            }

            .debug-fill-btn strong {
                font-size: 13px;
                line-height: 1.35;
            }

            .demo-account-type {
                color: #aeb9c9;
                font-size: 12px;
                line-height: 1.35;
            }
        </style>
    @endsection

    @section('demoAccountPanel')
        <aside id="debugAutoFillContainer" class="demo-account-picker" aria-label="Demo accounts">
            <ul class="debug-fill-list" role="list">
                @foreach ($demoAccounts as $account)
                    @php($displayName = preg_replace('/\s+officer$/i', '', $account['name']))
                    <li>
                        <button
                            type="button"
                            class="debug-fill-btn"
                            aria-label="Use {{ $displayName }}, {{ $account['type'] }}"
                            data-debug-username="{{ $account['username'] }}"
                            data-debug-password="{{ $account['password'] }}"
                        >
                            <strong>{{ $displayName }}</strong>
                            <span class="demo-account-type">{{ $account['type'] }}</span>
                        </button>
                    </li>
                @endforeach
            </ul>

            <script>
                (() => {
                    const picker = document.getElementById('debugAutoFillContainer');
                    const username = document.getElementById('username');
                    const password = document.getElementById('password');
                    const loginButton = username?.form?.querySelector('button[type="submit"]');

                    if (!picker || !username || !password) return;

                    picker.addEventListener('click', (event) => {
                        const button = event.target.closest('.debug-fill-btn');
                        if (!button) return;

                        username.value = button.dataset.debugUsername;
                        password.value = button.dataset.debugPassword;
                        username.dispatchEvent(new Event('input', { bubbles: true }));
                        password.dispatchEvent(new Event('input', { bubbles: true }));
                        loginButton?.focus();
                    });
                })();
            </script>
        </aside>
    @endsection
@endif

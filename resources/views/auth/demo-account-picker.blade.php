@inject('demoAccounts', 'App\Services\DemoLoginAccounts')

@php
    $demoAccountGroups = $demoAccounts->groups();
@endphp

@if (! empty($demoAccountGroups))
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
                border: 1px solid rgba(251, 191, 36, 0.38);
                border-radius: 12px;
                background: linear-gradient(145deg, rgba(35, 31, 22, 0.78), rgba(15, 23, 42, 0.88));
                color: #e2e8f0;
            }

            .demo-account-heading {
                margin: 0;
                padding-bottom: 12px;
                border-bottom: 1px solid rgba(255, 255, 255, 0.09);
                color: #fef3c7;
                font-size: 14px;
                font-weight: 800;
            }

            #debugAutoFillContainer .debug-fill-list {
                display: flex;
                flex-direction: column;
                gap: 13px;
                max-height: 55vh;
                max-height: min(460px, 55svh);
                margin-top: 13px;
                overflow-y: auto;
                padding: 3px 6px 3px 3px;
            }

            #debugAutoFillContainer .debug-group-title {
                margin: 0 0 7px;
                color: #aeb9c9;
                font-size: 10px;
                font-weight: 800;
                letter-spacing: 0.08em;
                text-transform: uppercase;
            }

            #debugAutoFillContainer .debug-group-items {
                display: grid;
                gap: 7px;
            }

            #debugAutoFillContainer .debug-fill-btn {
                display: flex;
                min-height: 44px;
                width: 100%;
                align-items: center;
                justify-content: space-between;
                gap: 10px;
                padding: 8px 10px;
                border: 1px solid rgba(255, 255, 255, 0.12);
                border-radius: 9px;
                background: rgba(255, 255, 255, 0.045);
                color: #f1f5f9;
                cursor: pointer;
                text-align: left;
                transition: background 0.15s ease, border-color 0.15s ease, transform 0.15s ease;
            }

            #debugAutoFillContainer .debug-fill-btn:hover {
                transform: translateY(-1px);
                border-color: rgba(251, 191, 36, 0.6);
                background: rgba(255, 255, 255, 0.09);
            }

            #debugAutoFillContainer .debug-fill-btn:focus-visible {
                outline: 3px solid #fbbf24;
                outline-offset: 2px;
            }

            .demo-account-copy {
                display: grid;
                min-width: 0;
                gap: 4px;
            }

            .demo-account-copy strong {
                color: var(--account-accent, #f1f5f9);
                font-size: 12px;
                line-height: 1.35;
            }

            .demo-account-copy > span {
                color: #aeb9c9;
                font-size: 11px;
                line-height: 1.35;
            }

            .demo-account-copy > .demo-account-type {
                color: #e2e8f0;
                font-size: 11px;
                font-weight: 600;
            }

            .demo-account-action {
                flex: 0 0 auto;
                color: #fcd34d;
                font-size: 16px;
            }
        </style>
    @endsection

    @section('demoAccountPanel')
        <aside id="debugAutoFillContainer" class="demo-account-picker" aria-labelledby="demoAccountHeading">
            <h2 id="demoAccountHeading" class="demo-account-heading">Demo accounts</h2>

            <div class="debug-fill-list">
                @foreach ($demoAccountGroups as $groupName => $groupAccounts)
                    <div>
                        <h3 class="debug-group-title">{{ $groupName }}</h3>
                        <div class="debug-group-items">
                            @foreach ($groupAccounts as $account)
                                <button
                                    type="button"
                                    class="debug-fill-btn"
                                    aria-label="Use {{ $account['name'] }}@if (! empty($account['type'])) ({{ $account['type'] }})@endif demo account"
                                    data-debug-username="{{ $account['username'] }}"
                                    data-debug-password="{{ $account['password'] }}"
                                >
                                    <span class="demo-account-copy">
                                        <strong style="--account-accent: {{ $account['accent'] }}">{{ $account['name'] }}</strong>
                                        @if (! empty($account['type']))
                                            <span class="demo-account-type">{{ $account['type'] }}</span>
                                        @endif
                                        @if (! empty($account['scope']))
                                            <span>{{ $account['scope'] }}</span>
                                        @endif
                                        @if ($account['username'] === 'admin')
                                            <span>Username <code>{{ $account['username'] }}</code></span>
                                            <span>Password <code>{{ $account['password'] }}</code></span>
                                        @endif
                                    </span>
                                    <span class="demo-account-action" aria-hidden="true">→</span>
                                </button>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </div>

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

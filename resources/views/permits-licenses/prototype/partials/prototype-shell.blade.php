{{-- Shared Actionable Notifications Dialog, File Preview Dialog & Toast Stack --}}
@php
    $protoRoutes = [
        'dashboard' => route('permits-licenses.dashboard'),
        'companyIndex' => route('permits-licenses.company-documents.index'),
        'companyShowBase' => url('/permits-licenses/company-documents'),
        'dealerIndex' => route('permits-licenses.dealer-compliance.index'),
        'dealerShowBase' => url('/permits-licenses/dealer-compliance'),
        'renewalIndex' => route('permits-licenses.renewals.index'),
        'renewalShowBase' => url('/permits-licenses/renewals'),
    ];
@endphp

{{-- Actionable Prototype Notifications Dialog --}}
<x-ui.dialog
    id="plProtoNotificationsDialog"
    eyebrow="PERMITS & LICENSES ALERTS"
    title="Actionable Notifications"
    description="Simulated reminders and handoff alerts. Click any item to jump directly to the affected record."
    size="md"
    variant="info"
>
    <x-slot:icon>
        <x-icons.bell width="20" height="20" />
    </x-slot:icon>

    <div class="ui-notification-modal-summary">
        <span class="ui-notification-modal-hint">
            <strong x-text="$store.plProto.unreadNotificationsCount"></strong> unread prototype alert(s)
        </span>
        <x-ui.button
            type="button"
            variant="secondary"
            size="sm"
            @click="$store.plProto.markAllNotificationsRead()"
            x-bind:disabled="$store.plProto.unreadNotificationsCount === 0"
        >
            Mark all read
        </x-ui.button>
    </div>

    <div class="ui-notification-modal-list" role="list" aria-label="Actionable compliance alerts">
        <template x-for="item in ($store.plProto.state?.notifications || [])" :key="item.id">
            <div
                class="border-b border-[var(--ui-divider)] p-3.5 last:border-b-0"
                :class="item.unread ? 'bg-[#fff9f9] border-l-[3px] border-l-[var(--ui-crimson-500)]' : 'bg-white'"
                role="listitem"
            >
                <div class="flex flex-wrap items-start justify-between gap-2">
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-1.5">
                            <span
                                class="ui-badge ui-badge-sm"
                                :class="item.severity === 'danger' ? 'ui-badge-denied' : (item.severity === 'warning' ? 'ui-badge-in-progress' : 'ui-badge-info')"
                                x-text="item.category"
                            ></span>
                            <span class="text-[11px] text-[var(--ui-ink-subtle)]" x-text="item.timestamp"></span>
                        </div>
                        <p class="mt-1.5 text-[13px] font-bold text-[var(--ui-ink-strong)]" x-text="item.title"></p>
                        <p class="mt-0.5 text-xs text-[var(--ui-ink-muted)]" x-text="item.message"></p>
                    </div>
                    <x-ui.button
                        type="button"
                        variant="secondary"
                        size="sm"
                        @click="$store.plProto.openNotification(item)"
                    >
                        <span x-text="item.cta_label"></span>
                    </x-ui.button>
                </div>
            </div>
        </template>
    </div>

    <x-slot:footer>
        <x-ui.button type="button" variant="secondary" data-dialog-close>Close</x-ui.button>
    </x-slot:footer>
</x-ui.dialog>

{{-- Shared Read-Only Document Preview Dialog --}}
<x-ui.dialog
    id="plProtoPreviewDialog"
    eyebrow="SYNTHETIC DOCUMENT PREVIEW"
    title="Document Reference Preview"
    size="md"
>
    <x-slot:icon>
        <x-icons.file-text width="20" height="20" />
    </x-slot:icon>

    <template x-if="$store.plProto.previewDoc">
        <div class="grid gap-3">
            <div>
                <h3 class="text-base font-bold text-[var(--ui-ink-strong)]" x-text="$store.plProto.previewDoc.title"></h3>
                <p class="text-xs text-[var(--ui-ink-muted)]" x-text="$store.plProto.previewDoc.subtitle"></p>
            </div>

            {{-- Visual Mock Scanned Document Sheet --}}
            <div class="relative overflow-hidden rounded-lg border border-[var(--ui-border-strong)] bg-white p-4 shadow-sm">
                <div class="flex items-center justify-between border-b border-[var(--ui-divider)] pb-2.5">
                    <div>
                        <span class="pl-doc-caption font-semibold text-[var(--ui-crimson-600)]">Disposable Mock Certificate Preview</span>
                        <p class="mt-0.5 pl-doc-body font-semibold text-[var(--ui-ink-strong)]" x-text="$store.plProto.previewDoc.title"></p>
                    </div>
                    <x-ui.badge variant="info" size="sm">PDF Mock</x-ui.badge>
                </div>

                <div class="mt-3 rounded border border-[var(--ui-divider)] bg-[var(--ui-surface-subtle)] p-3">
                    <div class="flex items-center gap-2">
                        <x-icons.paperclip width="15" height="15" class="text-[var(--ui-cobalt-600)]" />
                        <span class="pl-proto-filename" x-text="$store.plProto.previewDoc.fileName"></span>
                    </div>
                    <dl class="pl-proto-meta-dl mt-2.5">
                        <div class="pl-proto-meta-row">
                            <dt>Reference #:</dt>
                            <dd class="pl-proto-num" x-text="$store.plProto.previewDoc.reference"></dd>
                        </div>
                        <div class="pl-proto-meta-row">
                            <dt>Recorded:</dt>
                            <dd class="pl-proto-num" x-text="$store.plProto.previewDoc.recordedAt + ' · ' + $store.plProto.previewDoc.recordedBy"></dd>
                        </div>
                        <div class="pl-proto-meta-row">
                            <dt>File Size:</dt>
                            <dd class="pl-proto-num" x-text="$store.plProto.previewDoc.fileSize"></dd>
                        </div>
                        <div class="pl-proto-meta-row">
                            <dt>Remarks:</dt>
                            <dd x-text="$store.plProto.previewDoc.remarks"></dd>
                        </div>
                    </dl>
                </div>
            </div>

            <x-ui.alert variant="info">
                Prototype mock preview only. In production, Codex will stream authorized private files through scoped Laravel download routes with `X-Content-Type-Options: nosniff`.
            </x-ui.alert>
        </div>
    </template>

    <x-slot:footer>
        <x-ui.button type="button" variant="secondary" data-dialog-close>Close</x-ui.button>
    </x-slot:footer>
</x-ui.dialog>

{{-- Transient Prototype Toast Notification --}}
<div
    class="dd-toast-stack"
    role="status"
    aria-live="polite"
    aria-atomic="true"
    x-show="$store.plProto.toast.visible"
    x-transition
    x-cloak
>
    <div
        class="dd-toast-card"
        :class="{
            'is-info': $store.plProto.toast.variant === 'info',
            'is-warning': $store.plProto.toast.variant === 'warning',
        }"
    >
        <div class="min-w-0 flex-1">
            <strong x-text="$store.plProto.toast.title"></strong>
            <span x-text="$store.plProto.toast.message"></span>
        </div>
        <button
            type="button"
            class="border-0 bg-transparent text-lg leading-none text-[var(--ui-ink-subtle)] hover:text-[var(--ui-ink-strong)]"
            aria-label="Dismiss notification"
            @click="$store.plProto.dismissToast()"
        >&times;</button>
    </div>
</div>

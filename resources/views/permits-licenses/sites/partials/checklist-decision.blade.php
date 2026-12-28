<div id="permit-decision-{{ $doc['key'] }}" data-checklist-decision-region data-section="{{ $decisionReturnSection ?? 'business-permit' }}" class="inline-flex flex-wrap items-center gap-1">
    @unless ($dealerClosed)
    <form class="inline-flex" @submit.prevent="if (bpReady && !window.confirm('Changing this prerequisite while Business Permit is unlocked may change the Business Permit status. Continue?')) return; saveChecklistDecision($event, $el.closest('[data-checklist-decision-region]'))" method="POST" action="{{ route('permits-licenses.sites.prerequisites.update', [$site, $doc['key']]) }}">
        @csrf
        @method('PUT')
        <input type="hidden" name="return_section" value="{{ $decisionReturnSection ?? 'business-permit' }}">
        <input type="hidden" name="applicability" value="{{ $optional ? 'applicable' : 'not_applicable' }}">
        @unless ($optional)
            <input type="hidden" name="not_applicable_reason" value="Marked optional in the Compliance checklist.">
        @endunless
        <button type="submit" :disabled="savingDecision" class="ui-badge ui-badge-sm !font-normal ring-1 ring-inset ring-[var(--ui-divider)] hover:bg-[var(--ui-surface)]"
            aria-label="{{ $optional ? 'Set as required' : 'Set as optional' }} — {{ $doc['label'] }}">
            {{ $optional ? 'Set as required' : 'Set as optional' }}
        </button>
    </form>
    @endunless
    <span x-cloak x-show="decisionErrorRow === $el.parentElement.id" x-text="decisionError" role="alert" class="w-full text-xs text-red-700"></span>
</div>

<div class="dd-part-box dd-dispatch-bar">
    <div class="dd-dispatch-label">
        <strong>Have all corporate documents been dispatched to the Distributor?</strong>
    </div>

    <div class="dd-dispatch-controls">
        <label class="dd-radio-label">
            <input
                type="radio"
                name="other_docs_dispatched"
                value="yes"
                @disabled($readOnlyDnd) x-bind:disabled="sectionLocked"
                x-model="documents.other_documents.dispatched"
                @change="updateStatusDate('other_documents', $event.target.value)"
            >
            <span>Yes, Transmitted</span>
        </label>

        <label class="dd-radio-label">
            <input
                type="radio"
                name="other_docs_dispatched"
                value="not_yet"
                @disabled($readOnlyDnd) x-bind:disabled="sectionLocked"
                x-model="documents.other_documents.dispatched"
                @change="updateStatusDate('other_documents', $event.target.value)"
            >
            <span>Not Yet</span>
        </label>

        <p
            id="other_docs_dispatched_date"
            class="dd-auto-date dd-dispatch-auto-date"
            aria-label="Date dispatched to distributor"
            aria-live="polite"
        >
            <span x-show="statusDateDisplay('other_documents')" x-text="statusDateDisplay('other_documents')" x-cloak></span>
            <em class="dd-auto-date-placeholder" x-show="!statusDateDisplay('other_documents')">{{ $readOnlyDnd ? 'Not recorded' : 'Auto-Updated' }}</em>
        </p>
    </div>
</div>

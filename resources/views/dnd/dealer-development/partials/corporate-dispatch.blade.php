<div @class(['dd-part-box dd-dispatch-bar', 'dd-tinted-question dd-tinted-question-neutral' => ! $readOnlyDnd])>
    <div class="dd-dispatch-label">
        <strong id="corporate-dispatch-question">
            {{ $readOnlyDnd ? 'Have all corporate documents been dispatched to the Distributor?' : 'Have you submitted all requirements to the distributor?' }}
        </strong>
    </div>

    <div class="dd-dispatch-controls" role="radiogroup" aria-labelledby="corporate-dispatch-question">
        <label class="{{ $readOnlyDnd ? 'dd-radio-label' : 'dd-choice-pill is-yes' }}"
            @unless ($readOnlyDnd) :class="{ 'is-selected': documents.other_documents.dispatched === 'yes' }" @endunless>
            <input
                type="radio"
                name="other_docs_dispatched"
                value="yes"
                @unless ($readOnlyDnd) class="dd-choice-input" @endunless
                @disabled($readOnlyDnd) x-bind:disabled="sectionLocked || (documents.other_documents.dispatched !== 'yes' && (!isSecretaryCertComplete || !corporateDocumentsList.every(document => document.available)))"
                x-model="documents.other_documents.dispatched"
                @change="updateStatusDate('other_documents', $event.target.value)"
            >
            <span>{{ $readOnlyDnd ? 'Yes, Transmitted' : 'Yes' }}</span>
        </label>

        <label class="{{ $readOnlyDnd ? 'dd-radio-label' : 'dd-choice-pill is-no' }}"
            @unless ($readOnlyDnd) :class="{ 'is-selected': documents.other_documents.dispatched === 'not_yet' }" @endunless>
            <input
                type="radio"
                name="other_docs_dispatched"
                value="not_yet"
                @unless ($readOnlyDnd) class="dd-choice-input" @endunless
                @disabled($readOnlyDnd) x-bind:disabled="sectionLocked"
                x-model="documents.other_documents.dispatched"
                @change="updateStatusDate('other_documents', $event.target.value)"
            >
            <span>{{ $readOnlyDnd ? 'Not Yet' : 'No' }}</span>
        </label>

        @if ($readOnlyDnd)
            <p
                id="other_docs_dispatched_date"
                class="dd-auto-date dd-dispatch-auto-date"
                aria-label="Date dispatched to distributor"
                aria-live="polite"
            >
                <span x-show="statusDateDisplay('other_documents')" x-text="statusDateDisplay('other_documents')" x-cloak></span>
                <em class="dd-auto-date-placeholder" x-show="!statusDateDisplay('other_documents')">{{ $readOnlyDnd ? 'Not recorded' : 'Auto-Updated' }}</em>
            </p>
        @endif
    </div>
</div>

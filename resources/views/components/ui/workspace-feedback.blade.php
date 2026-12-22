<div id="gw-feedback" class="gw-feedback" data-navigating>
    <div class="gw-navigation-track" aria-hidden="true"></div>
    <div class="gw-connection" role="status" aria-live="polite" hidden>
        <x-icons.triangle-alert width="17" height="17" />
        <span data-connection-message></span>
        <button type="button" aria-label="Dismiss connection message" data-dismiss-connection>
            <x-icons.x width="16" height="16" />
        </button>
    </div>
    <template id="gw-transfer-template">
        <div class="gw-transfer">
            <div class="gw-transfer-line">
                <span class="gw-transfer-file"></span>
                <span class="gw-transfer-state"></span>
            </div>
            <progress max="100"></progress>
        </div>
    </template>
    <template id="gw-save-template">
        <div class="gw-save-note" role="status" aria-live="polite">
            <span class="gw-spinner" aria-hidden="true"></span>
            <span data-save-message>Saving changes…</span>
        </div>
    </template>
</div>

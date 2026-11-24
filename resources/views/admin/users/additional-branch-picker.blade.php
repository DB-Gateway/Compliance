<style>
    #assigned_branch_ids[hidden] {
        display: none;
    }

    .additional-branch-actions {
        display: flex;
        flex-wrap: wrap;
        gap: 8px;
        margin: 8px 0;
    }

    .additional-branch-list {
        max-height: 180px;
        overflow: auto;
        border: 1px solid #d7dee8;
        border-radius: 7px;
        padding: 6px 10px;
        background: #fff;
    }

    .additional-branch-list .additional-branch-choice {
        display: flex;
        align-items: flex-start;
        gap: 8px;
        margin: 0;
        padding: 5px 0;
        font-weight: 500;
        cursor: pointer;
    }

    .additional-branch-list .additional-branch-choice input {
        flex: none;
        width: 16px;
        height: 16px;
        margin-top: 1px;
        padding: 0;
        border-radius: 4px;
        background-color: transparent;
        outline: revert;
    }

    .additional-branch-list .additional-branch-choice input:checked {
        background-color: #246bfd;
    }

    .additional-branch-outside-filter {
        margin-top: 6px;
        padding-top: 6px;
        border-top: 1px solid #d7dee8;
        font-size: 12px;
        color: #41536a;
    }
</style>

<div id="additional-branch-picker" hidden>
    <div class="additional-branch-actions">
        <x-ui.button type="button" variant="secondary" size="sm" data-select-all aria-controls="additional-branch-list">Select All</x-ui.button>
        <x-ui.button type="button" variant="secondary" size="sm" data-clear-all aria-controls="additional-branch-list">Clear All</x-ui.button>
    </div>
    <div id="additional-branch-list" class="additional-branch-list" role="group" aria-labelledby="additional-branch-label"></div>
    <p data-empty-branches hidden>No branches match the current filters.</p>
</div>

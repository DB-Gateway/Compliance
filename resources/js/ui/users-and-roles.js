const filterNames = ['search', 'month', 'role', 'status', 'page'];

function prepareAccountAction(dialog, trigger) {
    const { userActionUrl, userActionTitle, userActionLabel, userActionMessage, userActionStatus,
        userActionPending, userCurrentStatus, userCurrentRole } = trigger.dataset;
    const form = dialog.querySelector('form');
    form.action = userActionUrl;
    form.dataset.userPending = userActionPending;
    dialog.querySelector('.ui-dialog-title').textContent = userActionTitle;
    dialog.querySelector('#account-action-message').textContent = userActionMessage;

    for (const [name, value] of Object.entries({
        _method: userActionStatus && 'PATCH',
        account_status: userActionStatus,
        expected_account_status: userCurrentStatus,
        expected_system_role: userCurrentRole,
    })) {
        const input = form.elements.namedItem(name);
        input.value = value ?? '';
        input.disabled = !value;
    }

    const submit = form.querySelector('[type="submit"]');
    submit.querySelector('.ui-btn-label').textContent = userActionLabel;
    const removesAccess = userActionStatus === 'inactive' || userActionStatus === 'suspended';
    submit.classList.toggle('ui-btn-danger', removesAccess);
    submit.classList.toggle('ui-btn-primary', !removesAccess);
}

function showRoleConfirmation(dialog, form) {
    const { system_role: role, area_id: area, branch_id: branch, department } = form.elements;
    const { userCurrentArea, userCurrentBranch, userCurrentAreaLabel, userCurrentBranchLabel,
        userCurrentAdditional, userCurrentDepartment } = form.dataset;
    const additional = form.querySelector('#assigned_branch_ids');
    const currentAdditional = userCurrentAdditional ? userCurrentAdditional.split(',') : [];
    const selectedAdditional = [...(additional?.selectedOptions ?? [])];
    const roleOption = role.selectedOptions[0];
    const selectedBranch = branch.selectedOptions[0];
    const changes = [];

    if (role.value === 'system_admin') {
        changes.push(userCurrentArea || userCurrentBranch || currentAdditional.length
            ? 'Area and branch assignments will be cleared. The account will have access to all areas and branches.'
            : 'The account will have access to all areas and branches.');
    } else {
        const areaLabel = 'All areas / Network-wide';
        const effectiveArea = selectedBranch?.dataset.areaId || area.value;
        const effectiveAreaLabel = selectedBranch?.dataset.areaName || (area.value ? area.selectedOptions[0].textContent.trim() : areaLabel);
        if (effectiveArea !== userCurrentArea) {
            changes.push(`Area: ${userCurrentAreaLabel || areaLabel} → ${effectiveAreaLabel}`);
        }
        if (branch.value !== userCurrentBranch) {
            changes.push(`Primary branch: ${userCurrentBranchLabel || 'None'} → ${branch.value ? selectedBranch.textContent.trim() : 'None'}`);
        }
        const added = selectedAdditional.filter((option) => !currentAdditional.includes(option.value));
        const removed = [...(additional?.options ?? [])]
            .filter((option) => currentAdditional.includes(option.value) && !option.selected);

        if (added.length) changes.push(`Additional branches to add: ${added.map((option) => option.textContent.trim()).join(', ')}`);
        if (removed.length) changes.push(`Additional branches to remove: ${removed.map((option) => option.textContent.trim()).join(', ')}`);
        if (!changes.length) changes.push('Area and branch assignments stay the same.');
    }

    const nextDepartment = department.value.trim() || roleOption.dataset.department;
    if (nextDepartment !== userCurrentDepartment) {
        changes.push(`Department: ${userCurrentDepartment || 'None'} → ${nextDepartment}`);
    }

    dialog.querySelector('[data-new-role-label]').textContent = roleOption.textContent.trim();
    dialog.querySelector('[data-assignment-changes]').replaceChildren(...changes.map((change) => {
        const item = document.createElement('li');
        item.textContent = change;
        return item;
    }));
    dialog.showModal();
}

export function initUsersAndRoles() {
    const actionDialog = document.getElementById('accountActionDialog');
    if (!actionDialog) return;

    const roleDialog = document.getElementById('userRoleChangeDialog');
    const actionForm = actionDialog.querySelector('form');
    const pendingForms = new Map();

    document.addEventListener('click', (event) => {
        const trigger = event.target.closest('[data-user-action-url]');
        if (!trigger) return;
        if (pendingForms.has(actionForm)) {
            event.stopImmediatePropagation();
            return;
        }
        prepareAccountAction(actionDialog, trigger);
    });

    document.addEventListener('submit', (event) => {
        const form = event.target;
        if (event.defaultPrevented || !form.matches('form[data-user-pending]')) return;
        if (pendingForms.has(form)) {
            event.preventDefault();
            return;
        }

        const submit = event.submitter ?? form.querySelector('[type="submit"]');
        if (form.hasAttribute('data-user-role-confirm') && !submit?.hasAttribute('data-role-confirm-submit')
            && form.elements.system_role.value !== form.elements.expected_system_role.value) {
            event.preventDefault();
            showRoleConfirmation(roleDialog, form);
            return;
        }

        if (form.hasAttribute('data-user-directory-action')) {
            const url = new URL(form.action);
            const current = new URL(window.location.href);
            for (const name of filterNames) {
                url.searchParams.delete(name);
                if (current.searchParams.get(name)) url.searchParams.set(name, current.searchParams.get(name));
            }
            form.action = url.href;
        }

        if (!submit) return;
        const label = submit.querySelector('.ui-btn-label');
        const status = document.createElement('span');
        status.className = 'sr-only';
        status.setAttribute('role', 'status');
        submit.insertAdjacentElement('afterend', status);
        pendingForms.set(form, { submit, label, text: label.textContent, status });
        form.setAttribute('aria-busy', 'true');
        submit.disabled = true;
        label.textContent = form.dataset.userPending;
        status.textContent = form.dataset.userPending;
    });

    for (const [id, openerId] of [['createUserModal', 'openCreateUser'], ['importUsersModal', 'openImportUsers']]) {
        const drawer = document.getElementById(id);
        drawer?.addEventListener('close', () => {
            if (document.activeElement === document.body) document.getElementById(openerId)?.focus();
        });
    }

    const focusValidation = () => {
        for (const form of document.querySelectorAll('[data-user-form]')) {
            const invalid = [...form.querySelectorAll('[aria-invalid="true"]')]
                .find((control) => !control.disabled && !control.closest('fieldset[disabled]'));
            const firstField = invalid?.hidden ? form.querySelector('[data-branch-choices] input') : invalid;
            const target = firstField ?? form.parentElement.querySelector('[data-validation-summary]');
            const drawer = form.closest('dialog');
            if (drawer && !drawer.open) target?.setAttribute('autofocus', '');
            else target?.focus();
        }
    };

    if (document.readyState !== 'complete') document.addEventListener('DOMContentLoaded', focusValidation);
    else focusValidation();

    window.addEventListener('pageshow', () => {
        for (const [form, { submit, label, text, status }] of pendingForms) {
            form.removeAttribute('aria-busy');
            submit.disabled = false;
            label.textContent = text;
            status.remove();
        }
        pendingForms.clear();
    });
}

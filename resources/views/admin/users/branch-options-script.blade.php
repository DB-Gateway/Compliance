<script>
    document.addEventListener('DOMContentLoaded', () => {
        const form = document.querySelector('[data-user-form]');
        if (!form) return;

        const role = form.elements.system_role;
        const department = form.elements.department;
        const area = form.elements.area_id;
        const primaryBranch = form.elements.branch_id;
        const scope = form.querySelector('[data-user-scope]');
        const fullAccess = form.querySelector('[data-full-access]');
        const branches = [...primaryBranch.options];
        let defaultDepartment = role.selectedOptions?.[0]?.dataset.department ?? '';
        department.placeholder = defaultDepartment;

        function updatePrimaryBranches(preserveExisting = false) {
            const selected = primaryBranch.value;
            const visible = branches.filter(option => !option.value || !area.value || option.dataset.areaId === area.value);
            const retained = preserveExisting && branches.find(option => option.value === selected && !visible.includes(option));

            if (retained) {
                const group = document.createElement('optgroup');
                group.label = 'Current branch outside the assigned area';
                group.append(retained);
                primaryBranch.replaceChildren(...visible, group);
            } else {
                primaryBranch.replaceChildren(...visible);
            }

            primaryBranch.value = retained || visible.some(option => option.value === selected) ? selected : '';
        }

        function updateScope() {
            const isAdmin = role.value === 'system_admin';
            scope.hidden = isAdmin;
            scope.disabled = isAdmin;
            fullAccess.hidden = !isAdmin;
        }

        role.addEventListener('change', () => {
            const nextDepartment = role.selectedOptions?.[0]?.dataset.department ?? '';
            if (department.value && department.value.toLowerCase() === defaultDepartment.toLowerCase()) {
                department.value = nextDepartment;
            }
            defaultDepartment = nextDepartment;
            department.placeholder = defaultDepartment;
            updateScope();
        });
        area.addEventListener('change', () => updatePrimaryBranches());
        primaryBranch.addEventListener('change', () => updatePrimaryBranches());
        updatePrimaryBranches(true);
        updateScope();

        const additional = form.querySelector('#assigned_branch_ids');
        const picker = form.querySelector('[data-additional-branch-picker]');
        if (!additional || !picker) return;

        const list = picker.querySelector('[data-branch-choices]');
        const selectAll = picker.querySelector('[data-select-all]');
        const clearAll = picker.querySelector('[data-clear-all]');

        const choices = [...additional.options].map(option => {
            const label = document.createElement('label');
            label.className = 'flex cursor-pointer items-start gap-2 py-1 text-sm';

            const checkbox = document.createElement('input');
            checkbox.type = 'checkbox';
            checkbox.checked = option.selected;
            checkbox.className = 'mt-0.5 rounded border-slate-400 text-[var(--ui-cobalt-600)]';
            if (additional.getAttribute('aria-invalid') === 'true') {
                checkbox.setAttribute('aria-describedby', 'additional-branch-error');
            }
            checkbox.addEventListener('change', () => {
                option.selected = checkbox.checked;
            });

            label.append(checkbox, option.textContent.trim());
            list.append(label);
            return { option, checkbox };
        });

        const selectEveryBranch = selected => {
            for (const { option, checkbox } of choices) {
                option.selected = selected;
                checkbox.checked = selected;
            }
        };

        selectAll.addEventListener('click', () => selectEveryBranch(true));
        clearAll.addEventListener('click', () => selectEveryBranch(false));
        picker.hidden = false;
        additional.hidden = true;
    });
</script>

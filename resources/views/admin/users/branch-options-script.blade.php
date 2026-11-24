<script>
    function createBranchOptionsFilter(select) {
        const options = Array.from(select.options);

        return function (matches, keepSelectedOutsideFilter = false) {
            const selected = new Set(Array.from(select.selectedOptions, option => option.value));
            const visible = options.filter(matches);

            select.replaceChildren(...visible);

            if (keepSelectedOutsideFilter) {
                const retained = options.filter(option => selected.has(option.value) && !matches(option));

                if (retained.length) {
                    const group = document.createElement('optgroup');
                    group.label = 'Current selections outside this filter';
                    group.append(...retained);
                    select.append(group);
                }
            }

            if (select.multiple) {
                for (const option of select.options) {
                    option.selected = selected.has(option.value);
                }
            } else {
                const value = selected.values().next().value;
                select.value = visible.some(option => option.value === value) ? value : '';
            }
        };
    }

    function createAdditionalBranchPicker(select) {
        const picker = document.getElementById('additional-branch-picker');
        const list = document.getElementById('additional-branch-list');
        const selectAll = picker.querySelector('[data-select-all]');
        const clearAll = picker.querySelector('[data-clear-all]');
        const empty = picker.querySelector('[data-empty-branches]');
        let choices = new Map();

        function updateSelection() {
            for (const [option, checkbox] of choices) {
                checkbox.checked = option.selected;
            }
        }

        function setSelection(matches, selected = true) {
            for (const option of select.options) {
                if (matches(option)) {
                    option.selected = selected;
                }
            }
            updateSelection();
        }

        selectAll.addEventListener('click', () => setSelection(option => option.parentElement === select));
        clearAll.addEventListener('click', () => setSelection(() => true, false));
        select.hidden = true;

        return {
            setSelection,
            render() {
                picker.hidden = select.disabled;
                if (select.disabled) return;

                choices = new Map();
                const content = document.createDocumentFragment();

                for (const child of select.children) {
                    const group = child.tagName === 'OPTGROUP';
                    const container = group ? document.createElement('div') : content;

                    if (group) {
                        container.className = 'additional-branch-outside-filter';
                        container.textContent = child.label;
                        container.setAttribute('role', 'group');
                        container.setAttribute('aria-label', child.label);
                        content.append(container);
                    }

                    for (const option of group ? child.children : [child]) {
                        const label = document.createElement('label');
                        const checkbox = document.createElement('input');
                        label.className = 'additional-branch-choice';
                        checkbox.type = 'checkbox';
                        checkbox.addEventListener('change', () => {
                            option.selected = checkbox.checked;
                        });
                        label.append(checkbox, option.textContent.trim());
                        container.append(label);
                        choices.set(option, checkbox);
                    }
                }

                list.replaceChildren(content);
                list.hidden = choices.size === 0;
                empty.hidden = choices.size !== 0;
                selectAll.disabled = !Array.from(select.options).some(option => option.parentElement === select);
                clearAll.disabled = choices.size === 0;
                updateSelection();
            }
        };
    }
</script>

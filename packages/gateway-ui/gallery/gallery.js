document.addEventListener('DOMContentLoaded', () => {
    const edit = document.querySelector('[data-gallery-edit]');
    const cancel = document.querySelector('[data-gallery-cancel]');
    const save = document.querySelector('[data-gallery-save]');
    const record = document.querySelector('#gallery-record');
    let savedValue = record.value;
    const setEditing = (active) => {
        edit.disabled = active;
        cancel.disabled = !active;
        save.disabled = !active;
        record.disabled = !active;
    };
    edit.addEventListener('click', () => { setEditing(true); record.focus(); });
    cancel.addEventListener('click', () => { record.value = savedValue; setEditing(false); edit.focus(); });
    save.addEventListener('click', () => {
        savedValue = record.value;
        setEditing(false);
        edit.focus();
        document.dispatchEvent(new CustomEvent('gateway-ui:toast', {
            detail: { title: 'Changes saved', message: 'Your changes have been saved.', variant: 'success' },
        }));
    });
});

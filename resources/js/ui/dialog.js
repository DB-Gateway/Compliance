// GW-CMS Progressive-Enhancement Native <dialog> & Copy Controller
export function initUiDialogs() {
    if (typeof document === 'undefined') {
        return;
    }

    const openDialog = (dialog) => {
        if (!dialog) return;
        if (typeof dialog.showModal === 'function' && !dialog.open) {
            dialog.showModal();
        } else {
            dialog.setAttribute('open', 'open');
        }
    };

    const closeDialog = (dialog) => {
        if (!dialog) return;
        if (typeof dialog.close === 'function' && dialog.open) {
            dialog.close();
        } else {
            dialog.removeAttribute('open');
        }
    };

    document.addEventListener('click', async (event) => {
        const copyTrigger = event.target.closest('[data-copy-text]');
        if (copyTrigger) {
            const text = copyTrigger.getAttribute('data-copy-text') || '';
            const labelNode = copyTrigger.querySelector('[data-copy-label]') || copyTrigger;
            const originalLabel = copyTrigger.dataset.copyOriginalLabel || labelNode.textContent;
            copyTrigger.dataset.copyOriginalLabel = originalLabel;

            let copied = false;
            let temp;
            try {
                if (navigator.clipboard?.writeText) {
                    await navigator.clipboard.writeText(text);
                    copied = true;
                } else {
                    temp = document.createElement('textarea');
                    temp.value = text;
                    temp.setAttribute('readonly', 'readonly');
                    temp.style.position = 'fixed';
                    temp.style.opacity = '0';
                    (copyTrigger.closest('dialog') || document.body).appendChild(temp);
                    temp.select();
                    copied = document.execCommand('copy');
                }
            } catch {
                copied = false;
            } finally {
                temp?.remove();
            }
            if (copyTrigger.getAttribute('data-copy-text') !== text) return;
            labelNode.textContent = copied ? 'Copied!' : 'Copy failed';
            window.setTimeout(() => {
                labelNode.textContent = originalLabel;
            }, 1800);
            copyTrigger.dispatchEvent(new CustomEvent('copy-result', { bubbles: true, detail: { text, copied } }));
            return;
        }

        const openTrigger = event.target.closest('[data-dialog-open]');
        if (openTrigger) {
            const targetId = openTrigger.getAttribute('data-dialog-open');
            const dialog = targetId ? document.getElementById(targetId) : null;
            if (dialog) {
                event.preventDefault();
                openDialog(dialog);
            }
            return;
        }

        const closeTrigger = event.target.closest('[data-dialog-close]');
        if (closeTrigger) {
            const dialog = closeTrigger.closest('dialog');
            if (dialog) {
                event.preventDefault();
                closeDialog(dialog);
            }
            return;
        }

        if (event.target instanceof HTMLDialogElement && event.target.hasAttribute('data-dialog-backdrop-close')) {
            closeDialog(event.target);
        }
    });

    const autoOpenDialogs = () => {
        document.querySelectorAll('dialog[data-dialog-auto-open="true"]').forEach((dialog) => {
            openDialog(dialog);
        });
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', autoOpenDialogs);
    } else {
        autoOpenDialogs();
    }
}

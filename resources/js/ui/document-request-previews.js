const triggerSelector = '[data-permit-request-trigger]';
const previewSelector = '[data-permit-request-preview]';

function previewFor(target) {
    if (!(target instanceof Element)) return null;

    const trigger = target.closest(triggerSelector);
    if (trigger) {
        const targetId = trigger.getAttribute('popovertarget') || trigger.getAttribute('data-request-preview-target');
        return trigger.popoverTargetElement ?? (targetId ? document.getElementById(targetId) : null);
    }

    return target.closest(previewSelector);
}

export function initDocumentRequestPreviews() {
    if (!HTMLElement.prototype.showPopover) return;

    let activePreview = null;
    let hoverPreview = null;
    let closeTimer;

    function positionPreview() {
        if (!activePreview?.isConnected || !activePreview.matches(':popover-open')) return;

        const trigger = document.getElementById(activePreview.getAttribute('aria-labelledby'));
        if (!trigger) return;

        const anchor = trigger.getBoundingClientRect();
        const { clientWidth, clientHeight } = document.documentElement;
        if (anchor.bottom <= 0 || anchor.top >= clientHeight) {
            activePreview.hidePopover();
            return;
        }

        const { offsetWidth, offsetHeight } = activePreview;
        const stack = trigger.closest('[data-request-preview-stack]')?.getBoundingClientRect();

        if (stack) {
            // Keep the other request triggers in this cell reachable while the preview is open.
            const toRight = stack.right + 4;
            const toLeft = stack.left - offsetWidth - 4;
            if (toRight + offsetWidth <= clientWidth - 8 || toLeft >= 8) {
                const left = toRight + offsetWidth <= clientWidth - 8 ? toRight : toLeft;
                activePreview.style.left = `${left}px`;
                activePreview.style.top = `${Math.max(8, Math.min(anchor.top, clientHeight - offsetHeight - 8))}px`;
                return;
            }
        }

        const below = (stack?.bottom ?? anchor.bottom) + 4;
        const above = (stack?.top ?? anchor.top) - offsetHeight - 4;
        const top = below + offsetHeight > clientHeight - 8 && above >= 8 ? above : below;
        activePreview.style.left = `${Math.max(8, Math.min(anchor.left, clientWidth - offsetWidth - 8))}px`;
        activePreview.style.top = `${Math.max(8, Math.min(top, clientHeight - offsetHeight - 8))}px`;
    }

    document.addEventListener('toggle', (event) => {
        const preview = event.target;
        if (!preview.matches?.(previewSelector)) return;

        if (event.newState === 'open') {
            activePreview = preview;
            positionPreview();
        } else {
            if (activePreview === preview) activePreview = null;
            if (hoverPreview === preview) hoverPreview = null;
        }
    }, true);

    document.addEventListener('pointerover', (event) => {
        if (event.pointerType !== 'mouse') return;

        const preview = previewFor(event.target);
        if (!preview) return;

        clearTimeout(closeTimer);
        if (preview !== previewFor(event.relatedTarget) && !preview.matches(':popover-open')
            && event.target.closest(triggerSelector)) {
            hoverPreview = preview;
            preview.showPopover();
        }
    });

    document.addEventListener('pointerout', (event) => {
        if (event.pointerType !== 'mouse' || !hoverPreview || previewFor(event.target) !== hoverPreview
            || previewFor(event.relatedTarget) === hoverPreview) return;

        const preview = hoverPreview;
        closeTimer = setTimeout(() => preview.hidePopover(), 110);
    });

    document.addEventListener('click', (event) => {
        if (event.detail > 0 && hoverPreview?.matches(':popover-open')
            && event.target.closest(`button${triggerSelector}`) && previewFor(event.target) === hoverPreview) {
            event.preventDefault();
        }
    });

    window.addEventListener('resize', positionPreview);
    window.addEventListener('scroll', positionPreview, { capture: true, passive: true });
}

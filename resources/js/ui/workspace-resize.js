export function initWorkspaceResize() {
    document.querySelectorAll('[data-panel-width-key]').forEach(enableWorkspaceResize);
}

function enableWorkspaceResize(workspace) {
    const divider = workspace.querySelector('.pl-workspace-divider');
    const form = document.getElementById(divider.getAttribute('aria-controls'));
    const storageKey = `gw-cms:panel-width:${workspace.dataset.panelWidthKey}`;
    let drag;

    try {
        const percent = Number(window.localStorage.getItem(storageKey));
        if (percent > 0 && percent < 100) {
            workspace.style.setProperty('--pl-form-width', `${percent}%`);
        }
    } catch {
        // Resizing still works for this page when browser storage is unavailable.
    }

    function saveWidth(percent) {
        try {
            window.localStorage.setItem(storageKey, String(percent));
        } catch {
            // The current width is already applied.
        }
    }

    function updateSeparatorValue() {
        const dividerWidth = divider.offsetWidth;
        if (!dividerWidth) return;

        const style = getComputedStyle(workspace);
        const min = parseFloat(style.getPropertyValue('--pl-form-min'));
        const max = workspace.clientWidth - dividerWidth - parseFloat(style.getPropertyValue('--pl-rail-min'));
        const width = Math.round(form.getBoundingClientRect().width);
        divider.setAttribute('aria-valuemin', min);
        divider.setAttribute('aria-valuemax', max);
        divider.setAttribute('aria-valuenow', width);
        divider.setAttribute('aria-valuetext', `${width} pixels wide`);
    }

    function resize(width) {
        const min = Number(divider.getAttribute('aria-valuemin'));
        const max = Number(divider.getAttribute('aria-valuemax'));
        const bounded = Math.min(max, Math.max(min, width));
        if (Math.abs(bounded - form.getBoundingClientRect().width) < 0.5) return;

        const percent = bounded / workspace.clientWidth * 100;
        workspace.style.setProperty('--pl-form-width', `${percent}%`);
        updateSeparatorValue();
        return percent;
    }

    divider.addEventListener('pointerdown', (event) => {
        if (event.button !== 0 || drag) return;

        event.preventDefault();
        drag = { id: event.pointerId, x: event.clientX, width: form.getBoundingClientRect().width };
        divider.setPointerCapture(drag.id);
        workspace.classList.add('is-resizing');
    });

    divider.addEventListener('pointermove', (event) => {
        if (drag?.id !== event.pointerId) return;

        const percent = resize(drag.width + event.clientX - drag.x);
        if (percent !== undefined) drag.percent = percent;
    });

    divider.addEventListener('lostpointercapture', (event) => {
        if (drag?.id !== event.pointerId) return;

        if (drag.percent !== undefined) saveWidth(drag.percent);
        drag = undefined;
        workspace.classList.remove('is-resizing');
    });

    divider.addEventListener('keydown', (event) => {
        const width = form.getBoundingClientRect().width;
        const targetWidths = {
            ArrowLeft: width - 24,
            ArrowRight: width + 24,
            Home: Number(divider.getAttribute('aria-valuemin')),
            End: Number(divider.getAttribute('aria-valuemax')),
        };
        if (!Object.hasOwn(targetWidths, event.key)) return;

        event.preventDefault();
        const percent = resize(targetWidths[event.key]);
        if (percent !== undefined) saveWidth(percent);
    });

    new ResizeObserver(updateSeparatorValue).observe(workspace);
    updateSeparatorValue();
}

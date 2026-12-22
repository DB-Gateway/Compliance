const feedback = () => globalThis.document?.getElementById?.('gw-feedback');
const offline = () => globalThis.navigator?.onLine === false;
const offlineMessage = 'You’re offline. Reconnect before saving or loading new records.';
const interrupted = 'Save not confirmed. Check your connection and review the record before trying again.';

// One request preserves section revisions and atomic validation. Blob parts reference
// the original Files, so measuring byte ranges does not read the files into JS memory.
export function uploadBody(form) {
    const token = crypto.getRandomValues(new Uint32Array(4)).join('-');
    // Blob normalizes its media type to lowercase, including the boundary parameter.
    const boundary = '----gateway-' + token;
    const escape = text => text.replaceAll('\r', '%0D').replaceAll('\n', '%0A').replaceAll('"', '%22');
    const parts = [];
    const files = [];
    let offset = 0;
    function append(part) {
        const blob = typeof part === 'string' ? new Blob([part]) : part;
        parts.push(blob);
        offset += blob.size;
    }
    for (const [key, value] of form) {
        const header = '--' + boundary + '\r\nContent-Disposition: form-data; name="' + escape(key) + '"';
        if (typeof value === 'string') {
            append(header + '\r\n\r\n' + value.replace(/\r\n|\r|\n/g, '\r\n'));
        } else {
            append(header + '; filename="' + escape(value.name) + '"\r\nContent-Type: ' +
                (value.type || 'application/octet-stream') + '\r\n\r\n');
            if (value.name) files.push({ key, name: value.name, start: offset, end: offset + value.size });
            append(value);
        }
        append('\r\n');
    }
    append('--' + boundary + '--\r\n');
    return { files, body: new Blob(parts, { type: 'multipart/form-data; boundary=' + boundary }) };
}

export function transferState(file, loaded) {
    if (loaded < file.start) return ['Queued', 0];
    if (loaded >= file.end) return ['Confirming', 100];
    return ['Uploading', Math.floor(100 * (loaded - file.start) / (file.end - file.start))];
}

let noticeTimer;
export class SaveConnectionError extends TypeError {
    constructor(message) {
        super(message);
        this.reported = connectionNotice(message);
    }
}

export function connectionNotice(text, recovered = false) {
    const box = globalThis.document?.querySelector?.('.gw-connection');
    if (!box) return;
    clearTimeout(noticeTimer);
    box.querySelector('[data-connection-message]').textContent = text;
    box.classList.toggle('is-online', recovered);
    box.hidden = false;
    if (recovered) noticeTimer = setTimeout(() => { box.hidden = true; }, 4500);
    return true;
}

function transferField(root, file) {
    const id = /^files\[(.+)\]$/.exec(file.key)?.[1];
    const input = root?.elements?.namedItem(file.key)
        || (file.key === 'files[lease_contract_file_input]' && document.querySelector('#leaseDecisionDialog[open] #lease_renewal_contract'))
        || (id && document.getElementById(id))
        || root?.querySelector?.('input[type=file][name="' + CSS.escape(file.key) + '"]');
    return input?.closest?.('.ui-field, .dr-upload-box, .dd-document-entry') || input?.parentElement;
}

function saving(root, button, files, native = false) {
    const note = document.getElementById('gw-save-template').content.firstElementChild.cloneNode(true);
    const message = note.querySelector('[data-save-message]');
    const dialog = button?.closest('dialog[open]') || root?.closest?.('dialog[open]');
    const actions = button?.closest('.pl-permit-actions-end, .pl-permit-actions-row');
    if (actions && !dialog) {
        note.classList.add('is-inline');
        actions.prepend(note);
    } else {
        (dialog || document.body).append(note);
    }
    button?.setAttribute('aria-busy', 'true');
    const rows = files.map(file => {
        const field = transferField(root, file);
        if (!field) return null;
        const row = document.getElementById('gw-transfer-template').content.firstElementChild.cloneNode(true);
        const bar = row.querySelector('progress');
        bar.setAttribute('aria-label', 'Upload ' + file.name);
        const name = row.querySelector('.gw-transfer-file');
        name.textContent = name.title = file.name;
        const state = row.querySelector('.gw-transfer-state');
        if (field.matches('label')) field.after(row);
        else field.append(row);
        const controls = field.querySelectorAll('button:not(:disabled), input[type=file]:enabled');
        for (const control of controls) control.inert = true;
        return { row, state, bar, file, controls };
    }).filter(Boolean);
    let slowTimer;
    let last = -1;
    function update(loaded, total) {
        if (loaded === last) return;
        last = loaded;
        const confirming = total && loaded >= total;
        const count = files.length;
        const label = count === 1 ? '1 document' : count + ' documents';
        const title = !count ? 'Saving changes…' : confirming ? 'Confirming save…' : 'Uploading ' + label + '…';
        if (message.textContent !== title) message.textContent = title;
        note.classList.remove('is-slow');
        clearTimeout(slowTimer);
        slowTimer = setTimeout(() => {
            note.classList.add('is-slow');
            message.textContent = 'Taking longer than usual. Keep this page open.';
        }, 8000);
        for (const { state, bar, file, row } of rows) {
            if (native) {
                state.textContent = 'Uploading…';
                continue;
            }
            const [phase, percent] = transferState(file, loaded);
            bar.value = percent;
            row.classList.toggle('is-confirming', phase === 'Confirming');
            state.textContent = phase === 'Uploading' ? phase + ' · ' + percent + '%' : phase;
        }
    }
    update(0, 0);
    return {
        update,
        finish() {
            clearTimeout(slowTimer);
            button?.removeAttribute('aria-busy');
            note.remove();
            for (const { row, controls } of rows) {
                row.remove();
                for (const control of controls) control.inert = false;
            }
        },
    };
}

function upload(url, options, body, update) {
    return new Promise((resolve, reject) => {
        const xhr = new XMLHttpRequest();
        xhr.open(options.method, url);
        for (const [key, value] of Object.entries(options.headers || {})) xhr.setRequestHeader(key, value);
        xhr.upload.onprogress = event => update(event.loaded, body.size);
        xhr.upload.onload = () => update(body.size, body.size);
        xhr.onerror = xhr.onabort = xhr.ontimeout = () => reject(new TypeError(interrupted));
        xhr.onload = () => {
            if (!xhr.status) return reject(new TypeError(interrupted));
            resolve(new Response([204, 205, 304].includes(xhr.status) ? null : xhr.responseText, {
                status: xhr.status, headers: { 'Content-Type': xhr.getResponseHeader('Content-Type') || '' },
            }));
        };
        xhr.send(body);
    });
}

export async function sendSave(url, options, root, button) {
    if (offline()) {
        throw new SaveConnectionError(offlineMessage);
    }
    if (!globalThis.document?.querySelector?.('#gw-feedback')) return fetch(url, options);
    const hasFiles = options.body instanceof FormData
        && [...options.body.values()].some(value => typeof value !== 'string' && value.name);
    const { body, files } = hasFiles ? uploadBody(options.body) : { files: [] };
    const ui = saving(root, button, files);
    try {
        const response = await (hasFiles ? upload(url, options, body, ui.update) : fetch(url, options));
        const notice = document.querySelector('.gw-connection');
        if (notice?.querySelector('[data-connection-message]')?.textContent === interrupted) notice.hidden = true;
        return response;
    } catch {
        throw new SaveConnectionError(interrupted);
    } finally {
        ui.finish();
    }
}

async function submitDocuments(form, button) {
    if (form.hasAttribute('data-uploading')) return;
    const body = new FormData(form);
    form.setAttribute('data-uploading', '');
    form.dispatchEvent(new CustomEvent('upload-busy', { detail: true }));
    form.querySelector('[data-upload-error]')?.remove();
    try {
        const response = await sendSave(form.action, {
            method: 'POST',
            headers: { Accept: 'application/json', 'X-Gateway-Upload': 'progress' },
            body,
        }, form, button);
        const data = await response.json().catch(() => ({}));
        if (response.ok && data.redirect_url) {
            const destination = new URL(data.redirect_url, location.href);
            if (destination.origin === location.origin) {
                location.assign(destination.href);
                return;
            }
        }
        const messages = response.status === 422 ? Object.values(data.errors || {}).flat() : [];
        throw new Error(messages.join(' ') || (response.status === 419 || response.status === 401
            ? 'Your session expired. Sign in again before uploading.' : 'Upload not confirmed. Check the record before trying again.'));
    } catch (error) {
        const alert = document.createElement('p');
        alert.dataset.uploadError = '';
        alert.className = 'ui-alert ui-alert-error';
        alert.setAttribute('role', 'alert');
        alert.textContent = error.message;
        form.prepend(alert);
        alert.scrollIntoView({ block: 'nearest' });
    } finally {
        form.removeAttribute('data-uploading');
        form.dispatchEvent(new CustomEvent('upload-busy', { detail: false }));
    }
}

export function initWorkspaceFeedback() {
    const host = feedback() || globalThis.document?.getElementById?.('gw-navigation');
    if (!host) return;
    let submission;
    let navigationTimer;
    const start = () => {
        host.setAttribute('data-navigating', '');
        clearTimeout(navigationTimer);
        navigationTimer = setTimeout(() => host.removeAttribute('data-navigating'), 30000);
    };
    const reset = () => {
        clearTimeout(navigationTimer);
        host.removeAttribute('data-navigating');
        submission?.finish();
        submission = null;
    };
    const checkConnection = () => {
        if (offline()) connectionNotice(offlineMessage);
    };
    window.addEventListener('pageshow', reset);
    window.addEventListener('pagehide', reset);
    if (document.readyState === 'complete') reset();
    if (window.navigation) {
        window.navigation.addEventListener('navigate', event => {
            if (event.hashChange || event.downloadRequest != null || event.destination.sameDocument) return;
            start();
            event.signal.addEventListener('abort', reset, { once: true });
        });
        window.navigation.addEventListener('navigateerror', reset);
    } else {
        window.addEventListener('beforeunload', start);
    }
    // Navigation is shared. Only workspaces with the full feedback component own form events.
    const notice = host.querySelector('.gw-connection');
    if (!notice) return;
    host.querySelector('[data-dismiss-connection]').addEventListener('click', () => {
        notice.hidden = true;
    });
    document.querySelector('.gateway-topbar')?.after(notice);
    checkConnection();
    window.addEventListener('offline', checkConnection);
    window.addEventListener('pageshow', checkConnection);
    window.addEventListener('online', () => connectionNotice('Back online. Review any unsaved changes before saving.', true));
    document.addEventListener('click', event => {
        if (!offline() || event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey) return;
        const link = event.target.closest('a[href]');
        if (!link || link.target === '_blank' || link.origin !== location.origin) return;
        if (link.hash && link.pathname === location.pathname && link.search === location.search) return;
        event.preventDefault();
        checkConnection();
    });
    document.addEventListener('submit', event => {
        if (event.target.method === 'dialog') return;
        if (offline() || submission) {
            event.preventDefault();
            event.stopImmediatePropagation();
            checkConnection();
        }
    }, true);
    document.addEventListener('submit', event => {
        const form = event.target;
        if (event.defaultPrevented || form.target === '_blank' || form.method !== 'post'
            || form.action.includes('/export')) return;
        if (form.hasAttribute('data-document-upload')) {
            event.preventDefault();
            void submitDocuments(form, event.submitter);
            return;
        }
        // Native redirects and validation stay with the browser. There is no byte count here.
        const files = [...form.querySelectorAll('input[type=file]:enabled')].flatMap(input =>
            [...input.files].map(file => ({ key: input.name, name: file.name })));
        setTimeout(() => {
            if (event.defaultPrevented) return;
            submission = saving(form, event.submitter, files, true);
            start();
        }, 0);
    });
}

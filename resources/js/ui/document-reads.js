export function initDocumentReads() {
    const markers = [...document.querySelectorAll('[data-document-read]')];
    if (!markers.length) return;

    for (const marker of markers) {
        if (marker.hasAttribute?.('data-dnd-read')) continue;
        const { documentRead, readTarget, readVersion } = marker.dataset;
        let sending = false;
        const visible = new Set();

        function stop() {
            observer.disconnect();
            changes.disconnect();
            document.removeEventListener('visibilitychange', read);
        }

        async function read() {
            if (sending || document.visibilityState !== 'visible'
                || ![...visible].some(el => el.isConnected && el.matches(readTarget))) return;
            sending = true;
            try {
                const response = await fetch(documentRead, {
                    method: 'POST',
                    headers: {
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                    },
                    body: JSON.stringify({ document_version: readVersion }),
                    keepalive: true,
                });
                if (response.ok || [404, 409].includes(response.status)) {
                    stop();
                    document.dispatchEvent(new Event('notifications:refresh'));
                }
            } catch {
                // Retry when the document next comes into view.
            } finally {
                sending = false;
            }
        }

        const observer = new IntersectionObserver(entries => {
            for (const entry of entries) {
                if (entry.isIntersecting && entry.intersectionRatio > 0) visible.add(entry.target);
                else visible.delete(entry.target);
            }
            read();
        }, { threshold: [0, 0.01] });
        const observe = () => document.querySelectorAll(readTarget).forEach(el => observer.observe(el));
        // Alpine loads the dealer's corporate documents after the initial page render.
        const changes = new MutationObserver(observe);
        const corporate = document.getElementById('part-d-other-documents');
        if (corporate) changes.observe(corporate, { childList: true, subtree: true, attributes: true, attributeFilter: ['class', 'data-corporate-doc'] });
        document.addEventListener('visibilitychange', read);
        observe();
    }
}

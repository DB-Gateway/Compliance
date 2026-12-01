export function printUploadedFile() {
    const { url, name, kind } = this.uploadedFilePreview;
    if (!url) return;

    if (kind === 'pdf') {
        const frame = this.$refs.uploadedFileFrame;
        if (frame?.contentWindow) {
            try {
                frame.contentWindow.focus();
                frame.contentWindow.print();
                return;
            } catch {
                // Fall back to opening the blob URL in a new tab for printing.
            }
        }
        const printWin = window.open(url, '_blank');
        if (printWin) {
            printWin.focus();
            printWin.addEventListener('load', () => {
                try {
                    printWin.print();
                } catch {
                    // User can print from the browser PDF toolbar.
                }
            });
        }
        return;
    }

    if (kind === 'image') {
        const printFrame = document.createElement('iframe');
        printFrame.style.position = 'fixed';
        printFrame.style.right = '0';
        printFrame.style.bottom = '0';
        printFrame.style.width = '0';
        printFrame.style.height = '0';
        printFrame.style.border = '0';
        document.body.appendChild(printFrame);

        const doc = printFrame.contentDocument || printFrame.contentWindow?.document;
        if (!doc) {
            document.body.removeChild(printFrame);
            return;
        }
        doc.open();
        doc.write(`<!doctype html><html><head><title>${String(name || 'Print').replace(/[<>&"]/g, '')}</title><style>body{margin:0;display:grid;place-items:center;min-height:100vh;}img{max-width:100%;max-height:100vh;object-fit:contain;}</style></head><body><img src="${url}" alt=""></body></html>`);
        doc.close();

        const img = doc.querySelector('img');
        const triggerPrint = () => {
            printFrame.contentWindow?.focus();
            printFrame.contentWindow?.print();
            setTimeout(() => {
                if (printFrame.parentNode) {
                    printFrame.parentNode.removeChild(printFrame);
                }
            }, 1000);
        };

        if (img && !img.complete) {
            img.onload = triggerPrint;
            img.onerror = triggerPrint;
        } else {
            triggerPrint();
        }
    }
}

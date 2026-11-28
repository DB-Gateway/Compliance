import { PDFDocument, PageSizes, StandardFonts } from 'pdf-lib';

function wrapText(text, measure, width) {
    const lines = [];
    let line = '';

    for (const word of text.split(' ')) {
        const nextLine = line ? `${line} ${word}` : word;
        if (measure(nextLine) <= width) {
            line = nextLine;
            continue;
        }

        if (line) lines.push(line);
        line = '';
        for (const character of word) {
            if (line && measure(line + character) > width) {
                lines.push(line);
                line = '';
            }
            line += character;
        }
    }

    if (line) lines.push(line);
    return lines;
}

export async function createSecretaryCertificatePdf(title, paragraphs) {
    const pdf = await PDFDocument.create();
    pdf.setTitle(title);
    const page = pdf.addPage(PageSizes.A4);
    const { width, height } = page.getSize();
    const margin = 64;
    const regular = await pdf.embedFont(StandardFonts.TimesRoman);
    const bold = await pdf.embedFont(StandardFonts.TimesRomanBold);
    const italic = await pdf.embedFont(StandardFonts.TimesRomanItalic);
    const characters = new Set(regular.getCharacterSet());
    const useBrowserFonts = [...[title, ...paragraphs].join('')].some(character => !characters.has(character.codePointAt(0)));

    // Use browser font fallback for names outside the standard PDF font's character set.
    const canvas = useBrowserFonts ? document.createElement('canvas') : null;
    const scale = 2;
    let context = null;
    if (canvas) {
        canvas.width = Math.ceil(width * scale);
        canvas.height = Math.ceil(height * scale);
        context = canvas.getContext('2d');
        context.scale(scale, scale);
        context.fillStyle = '#ffffff';
        context.fillRect(0, 0, width, height);
        context.fillStyle = '#000000';
    }

    let top = 90;
    const blocks = [
        { text: title, font: bold, style: 'bold', size: 19, centered: true },
        ...paragraphs.map((text, index) => ({
            text, font: index === 1 ? italic : regular, style: index === 1 ? 'italic' : 'normal', size: 12,
        })),
    ];

    for (const { text, font, style, size, centered } of blocks) {
        if (context) context.font = `${style} ${size}px "Times New Roman", serif`;
        const measure = context ? line => context.measureText(line).width : line => font.widthOfTextAtSize(line, size);

        for (const line of wrapText(text, measure, width - 2 * margin)) {
            const x = centered ? (width - measure(line)) / 2 : margin;
            if (context) {
                context.fillText(line, x, top);
            } else {
                page.drawText(line, { x, y: height - top, size, font });
            }
            top += size * 1.5;
        }
        top += 14;
    }

    if (canvas) {
        const image = await pdf.embedPng(canvas.toDataURL('image/png'));
        page.drawImage(image, { x: 0, y: 0, width, height });
    }

    return pdf.save();
}

/** Read a payment screenshot in the browser. Results are suggestions: the user always confirms them. */
export async function readScreenshot(file) {
    const { createWorker } = await import('tesseract.js');
    const base = `${window.location.origin}/build/ocr`;
    const worker = await createWorker('eng', 1, { workerPath: `${base}/worker.min.js`, corePath: base, langPath: base });
    try {
        const { data } = await worker.recognize(file);
        return parse(data.text);
    } finally {
        worker.terminate();
    }
}

const MONTHS = 'jan feb mar apr may jun jul aug sep oct nov dec'.split(' ');

export function parse(text) {
    const flat = text.replace(/\s+/g, ' ');
    const ref = /(?:UTR|UPI\s*(?:transaction|ref(?:erence)?)|transaction|txn|ref(?:erence)?)\s*(?:id|no|number)?\.?\s*[:#-]?\s*([A-Z0-9]*\d[A-Z0-9]{7,})/i.exec(flat)?.[1] ?? /\b\d{12}\b/.exec(flat)?.[0] ?? '';
    const money = [...flat.matchAll(/(?:₹|rs\.?|inr)\s*([\d,]+(?:\.\d{1,2})?)/gi)].map((m) => Number(m[1].replace(/,/g, ''))).filter((v) => v > 0);
    // The rupee sign is often misread, so fall back to a comma-grouped number.
    const grouped = [...flat.matchAll(/\b(\d{1,3}(?:,\d{2,3})+)(?:\.\d{1,2})?\b/g)].map((m) => Number(m[1].replace(/,/g, '')));
    const amount = money[0] ?? grouped[0] ?? '';
    let date = '';
    const a = /(\d{1,2})\s*(jan|feb|mar|apr|may|jun|jul|aug|sep|oct|nov|dec)[a-z]*,?\s*(\d{4})/i.exec(flat);
    const b = /\b(\d{1,2})[/-](\d{1,2})[/-](\d{4})\b/.exec(flat);
    const pad = (v) => String(v).padStart(2, '0');
    if (a) date = `${a[3]}-${pad(MONTHS.indexOf(a[2].toLowerCase()) + 1)}-${pad(a[1])}`;
    else if (b && b[2] <= 12) date = `${b[3]}-${pad(b[2])}-${pad(b[1])}`;
    const to = /(?:paid to|to|recipient|beneficiary)\s*:?\s*([A-Z][A-Za-z .&]{2,40})/.exec(text)?.[1]?.split('\n')[0].trim() ?? '';
    return { txn_ref: ref, amount, date, to };
}

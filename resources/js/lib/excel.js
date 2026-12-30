import { api, save } from './api';

export async function exportExcel(name, columns, rows, filters) {
    const { default: write } = await import('write-excel-file/browser');
    const head = columns.map((c) => ({ value: c.label, fontWeight: 'bold', backgroundColor: '#3D0C09', textColor: '#FFFFFF' }));
    const body = rows.map((r) => columns.map((c) => {
        const v = c.value ? c.value(r) : r[c.key];
        if (typeof v === 'number') return { value: v, type: Number, format: Number.isInteger(v) ? '#,##0' : '#,##0.00' };
        return v === null || v === undefined || v === '' ? null : { value: String(v), type: String };
    }));
    const blob = await write([head, ...body], { columns: columns.map((c) => ({ width: Math.max(12, c.label.length + 4) })) }).toBlob();
    save(blob, `${name}.xlsx`);
    api('downloads', { body: { name, filters, rows: rows.length } }).catch(() => {});
}

const csv = (text) => {
    const rows = [[]];
    let cell = '', quoted = false;
    for (let i = 0; i < text.length; i++) {
        const c = text[i];
        if (quoted) { if (c === '"' && text[i + 1] === '"') { cell += '"'; i++; } else if (c === '"') quoted = false; else cell += c; }
        else if (c === '"') quoted = true;
        else if (c === ',') { rows.at(-1).push(cell); cell = ''; }
        else if (c === '\n') { rows.at(-1).push(cell.replace(/\r$/, '')); cell = ''; rows.push([]); }
        else cell += c;
    }
    rows.at(-1).push(cell);
    return rows;
};

/** Read .xlsx or .csv into objects keyed by a normalised header row. */
export async function readSheet(file) {
    let rows;
    if (/\.xlsx$/i.test(file.name)) {
        const { readSheet: read } = await import('read-excel-file/browser');
        rows = await read(file);
    } else rows = csv((await file.text()).replace(/^\uFEFF/, ''));
    const keys = (rows[0] ?? []).map((h) => String(h ?? '').trim().toLowerCase().replace(/[^a-z0-9]+/g, '_'));
    return rows.slice(1).filter((r) => r.some((c) => c !== null && String(c).trim() !== ''))
        .map((r) => Object.fromEntries(keys.map((k, i) => [k, r[i] instanceof Date ? r[i].toISOString().slice(0, 10) : r[i] ?? '']).filter(([k]) => k)));
}

export const sampleCsv = (name, header, example) => save(new Blob([`${header.join(',')}\n${example.join(',')}\n`], { type: 'text/csv' }), `${name}.csv`);

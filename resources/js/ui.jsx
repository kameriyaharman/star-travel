import { ArrowDown, ArrowUp, Columns3, Download, Inbox, Search, X } from 'lucide-react';
import { createContext, useContext, useEffect, useId, useMemo, useRef, useState } from 'react';
import { createPortal } from 'react-dom';
import { Link } from 'react-router-dom';
import { api } from './lib/api';
import { exportExcel } from './lib/excel';
import { BOOKING, PAY, STAGES, TONE, date, initials, inr, label } from './lib/format';

export const App = createContext(null);
export const useApp = () => useContext(App);
export const useCan = () => { const { me } = useApp(); return (...m) => m.some((x) => me.user.permissions.includes(x)); };

export const toast = (text, bad = false) => window.dispatchEvent(new CustomEvent('toast', { detail: { text, bad } }));
export function Toasts() {
    const [items, set] = useState([]);
    useEffect(() => {
        const on = (e) => { const id = Math.random(); set((s) => [...s.slice(-2), { id, ...e.detail }]); setTimeout(() => set((s) => s.filter((x) => x.id !== id)), e.detail.bad ? 7000 : 3500); };
        window.addEventListener('toast', on);
        return () => window.removeEventListener('toast', on);
    }, []);
    return <div className="toasts" role="status">{items.map((t) => <div key={t.id} className={`toast ${t.bad ? 'bad' : ''}`}>{t.text}</div>)}</div>;
}

/** Runs one request at a time and reports the outcome. */
export function useAction() {
    const [busy, setBusy] = useState(false);
    const run = async (fn, done) => {
        if (busy) return undefined;
        setBusy(true);
        try { const r = await fn(); if (done) toast(done); return r ?? true; } catch (e) { toast(e.message, true); return false; } finally { setBusy(false); }
    };
    return [busy, run];
}

export const Btn = ({ kind = '', icon: I, children, className = '', to, ...p }) => {
    const c = `btn ${kind} ${!children ? 'icon' : ''} ${className}`;
    const inner = <>{I && <I size={15} />}{children}</>;
    return to ? <Link className={c} to={to} {...p}>{inner}</Link> : <button type="button" className={c} {...p}>{inner}</button>;
};
export const Badge = ({ s, tone, children }) => <span className={`badge t-${tone ?? TONE[s] ?? 'grey'}`}>{children ?? STAGES[s] ?? label(s)}</span>;
export const Stage = ({ s }) => <Badge s={s}>{STAGES[s]}</Badge>;
export const PayBadge = ({ s }) => <Badge s={s}>{PAY[s] ?? label(s)}</Badge>;
export const BookBadge = ({ s }) => <Badge s={s}>{BOOKING[s] ?? label(s)}</Badge>;
const COLORS = ['#e8760a', '#7e140c', '#0f8478', '#7c3aed', '#2563eb', '#b45309', '#be185d', '#4d7c0f'];
export const Avatar = ({ name = '' }) => <span className="avatar" aria-hidden="true" style={{ background: COLORS[[...name].reduce((a, c) => a + c.charCodeAt(0), 0) % COLORS.length] }}>{initials(name)}</span>;
export const Person = ({ name, sub }) => <span className="row"><Avatar name={name} /><span className="grow">{name}{sub && <span className="muted small" style={{ display: 'block' }}>{sub}</span>}</span></span>;
export const Dot = ({ c }) => <i className="dot" style={{ background: c }} />;

export const Card = ({ title, tools, children, className = '', ...p }) => <section className={`card ${className}`} {...p}>{(title || tools) && <div className="head">{typeof title === 'string' ? <h2>{title}</h2> : title ?? <span />}{tools && <div className="row wrap">{tools}</div>}</div>}{children}</section>;
const TINT = { green: ['#dcf5e4', '#146c34'], orange: ['#ffe8d1', '#c75f00'], blue: ['#dfe9ff', '#1d4fd7'], red: ['#fbe0de', '#a11a10'], purple: ['#ece4ff', '#6327d3'], yellow: ['#fdf1c4', '#855b00'], teal: ['#d5f3ef', '#0b6b62'] };
export function Stat({ icon: I, tone = 'orange', k, v, s, to, onClick }) {
    const body = <><span className="ic" style={{ background: TINT[tone][0], color: TINT[tone][1] }}><I size={18} /></span><span><span className="k">{k}</span><span className="v" style={{ display: 'block' }}>{v}</span>{s && <span className="s">{s}</span>}</span></>;
    return to ? <Link to={to} className="card stat">{body}</Link> : onClick ? <button type="button" onClick={onClick} className="card stat">{body}</button> : <div className="card stat">{body}</div>;
}
export const Empty = ({ title = 'Nothing here yet', children }) => <div className="empty"><Inbox size={26} /><b>{title}</b>{children && <span>{children}</span>}</div>;
export const Load = ({ q, children }) => (q.error && !q.data ? <div className="card empty"><b>{q.error.message}</b><Btn onClick={q.reload}>Try again</Btn></div> : !q.data ? <div className="load" role="progressbar" aria-label="Loading" /> : <>{q.loading && <div className="load" style={{ position: 'fixed', top: 0, left: 0, right: 0, zIndex: 99 }} />}{children(q.data)}</>);
export const Tabs = ({ items, value, onChange }) => <div className="tabs" role="tablist">{items.filter(Boolean).map(([k, l, n]) => <button type="button" role="tab" aria-selected={value === k} key={k} className={`tab ${value === k ? 'on' : ''}`} onClick={() => onChange(k)}>{l}{n !== undefined && ` (${n})`}</button>)}</div>;
export const Meter = ({ v, max }) => <div className="meter"><i style={{ width: `${max ? Math.min(100, (v / max) * 100) : 0}%` }} /></div>;

export function Field({ label: l, error, hint, full, children, ...p }) {
    const id = useId();
    const control = children ?? <input {...p} id={id} value={p.value ?? ''} className={`input ${error ? 'bad' : ''}`} />;
    return <label className={`field ${full ? 'full' : ''}`} htmlFor={children ? undefined : id}><span>{l}{p.required && ' *'}</span>{control}{hint && <small>{hint}</small>}{error && <em>{[].concat(error)[0]}</em>}</label>;
}
export const Area = ({ value, ...p }) => <textarea className="input" value={value ?? ''} {...p} />;
export const Select = ({ options, blank, value, className = '', ...p }) => <select className={`input ${className}`} value={value ?? ''} {...p}>{blank !== undefined && <option value="">{blank}</option>}{options.map((o) => (Array.isArray(o) ? <option key={o[0]} value={o[0]}>{o[1]}</option> : <option key={o} value={o}>{o}</option>))}</select>;
export const Check = ({ label: l, checked, onChange, ...p }) => <label className="check"><input type="checkbox" checked={!!checked} onChange={(e) => onChange(e.target.checked)} {...p} /><span>{l}</span></label>;
export const Chips = ({ options, value = [], onChange }) => <div className="chips">{options.map((o) => <button type="button" key={o} aria-pressed={value.includes(o)} className={`chip ${value.includes(o) ? 'on' : ''}`} onClick={() => onChange(value.includes(o) ? value.filter((x) => x !== o) : [...value, o])}>{o}</button>)}</div>;
export const SearchBox = ({ value, onChange, placeholder = 'Search' }) => <div className="search"><Search size={15} /><input className="input" type="search" aria-label={placeholder} placeholder={placeholder} value={value} onChange={(e) => onChange(e.target.value)} /></div>;

/** Searchable dropdown. `free` also accepts typed text that is not in the list. */
export function Combo({ options, value, onChange, placeholder = 'Search and select', free, disabled }) {
    const [open, setOpen] = useState(false);
    const [q, setQ] = useState('');
    const [at, setAt] = useState(0);
    const box = useRef();
    const cur = options.find((o) => String(o.id) === String(value));
    const list = useMemo(() => { const s = q.toLowerCase(); return options.filter((o) => `${o.label} ${o.sub ?? ''}`.toLowerCase().includes(s)).slice(0, 60); }, [q, options]);
    useEffect(() => { const f = (e) => !box.current?.contains(e.target) && setOpen(false); document.addEventListener('pointerdown', f); return () => document.removeEventListener('pointerdown', f); }, []);
    const pick = (o) => { onChange(o ? o.id : '', o); setOpen(false); setQ(''); };
    return <div className="combo" ref={box}>
        <input className="input" role="combobox" aria-expanded={open} disabled={disabled} placeholder={placeholder} value={open ? q : cur?.label ?? (free ? value ?? '' : '')}
            onFocus={() => { setOpen(true); setQ(''); setAt(0); }} onChange={(e) => { setQ(e.target.value); setAt(0); if (free) onChange(e.target.value, null); }} onBlur={() => setTimeout(() => !box.current?.contains(document.activeElement) && setOpen(false), 120)}
            onKeyDown={(e) => { if (e.key === 'ArrowDown') { e.preventDefault(); setAt(Math.min(at + 1, list.length - 1)); } if (e.key === 'ArrowUp') { e.preventDefault(); setAt(Math.max(at - 1, 0)); } if (e.key === 'Enter' && open) { e.preventDefault(); list[at] ? pick(list[at]) : setOpen(false); } if (e.key === 'Escape') { e.stopPropagation(); setOpen(false); } }} />
        {open && !disabled && <div className="menu">{value && !free ? <button type="button" className="muted" onClick={() => pick(null)}>Clear selection</button> : null}{list.map((o, i) => <button type="button" key={o.id} className={i === at ? 'hit' : ''} onClick={() => pick(o)}>{o.label}{o.sub && <small>{o.sub}</small>}</button>)}{!list.length && <div className="muted" style={{ padding: 8 }}>{free ? 'Press Enter to use this text' : 'No match'}</div>}</div>}
    </div>;
}

export function Modal({ title, sub, onClose, children, footer, width, drawer }) {
    const ref = useRef();
    useEffect(() => {
        const before = document.activeElement;
        ref.current?.querySelector('.body input:not([type=hidden]):not([role=combobox]), .body select, .body textarea')?.focus();
        const key = (e) => {
            if (e.key === 'Escape') onClose();
            if (e.key === 'Tab') {
                const f = [...ref.current.querySelectorAll('button, input, select, textarea, a[href]')].filter((x) => !x.disabled && x.offsetParent);
                if (e.shiftKey && document.activeElement === f[0]) { e.preventDefault(); f.at(-1)?.focus(); } else if (!e.shiftKey && document.activeElement === f.at(-1)) { e.preventDefault(); f[0]?.focus(); }
            }
        };
        document.addEventListener('keydown', key);
        return () => { document.removeEventListener('keydown', key); before?.focus?.(); };
    }, []); // eslint-disable-line
    return createPortal(<div className={`veil ${drawer ? 'drawer' : ''}`}><div className="modal" role="dialog" aria-modal="true" aria-label={title} ref={ref} style={{ '--w': `${width ?? 620}px` }}>
        <header><div><h2>{title}</h2>{sub && <div className="muted">{sub}</div>}</div><Btn kind="ghost sm" icon={X} aria-label="Close" onClick={onClose} /></header><div className="body">{children}</div>{footer && <footer>{footer}</footer>}</div></div>, document.body);
}

/** Modal with form state, server-side field errors and Save / Cancel. */
export function FormModal({ title, sub, initial, fields, onSave, onClose, saveLabel = 'Save', width, extra }) {
    const [d, set] = useState(initial);
    const [err, setErr] = useState({});
    const [busy, setBusy] = useState(false);
    const put = (k, v) => set((s) => ({ ...s, ...(typeof k === 'object' ? k : { [k]: v }) }));
    const save = async (e) => {
        e?.preventDefault();
        if (busy) return;
        setBusy(true);
        try { await onSave(d); onClose(); } catch (x) { setErr(x.fields ?? {}); toast(x.message, true); setBusy(false); }
    };
    return <Modal {...{ title, sub, onClose, width }} footer={<><Btn onClick={onClose}>Cancel</Btn><Btn kind="primary" disabled={busy} onClick={save}>{busy ? 'Saving…' : saveLabel}</Btn></>}>
        <form className="form" onSubmit={save}>{(typeof fields === 'function' ? fields(d, put) : fields).filter(Boolean).map((f) => <Input key={f.k} f={f} value={d[f.k]} put={put} error={err[f.k]} />)}<button hidden type="submit" /></form>{extra?.(d, put)}
    </Modal>;
}
export function Input({ f, value, put, error }) {
    const p = { label: f.label, error, hint: f.hint, full: f.full, required: f.req };
    const set = (v) => (f.on ? put(f.on(v)) : put(f.k, v));
    if (f.type === 'node') return <div className={f.full === false ? '' : 'full'} style={{ gridColumn: f.full === false ? undefined : '1 / -1' }}>{f.node}</div>;
    if (f.type === 'select') return <Field {...p}><Select options={f.options} blank={f.blank} value={value} onChange={(e) => set(e.target.value)} /></Field>;
    if (f.type === 'combo') return <div className={`field ${f.full ? 'full' : ''}`}><span>{f.label}{f.req && ' *'}</span><Combo options={f.options} value={value} free={f.free} onChange={(v, o) => (f.pick ? put(f.pick(v, o)) : set(v))} />{f.hint && <small>{f.hint}</small>}{error && <em>{error[0]}</em>}</div>;
    if (f.type === 'area') return <Field {...p} full={f.full ?? true}><Area rows={f.rows ?? 3} value={value} onChange={(e) => set(e.target.value)} /></Field>;
    if (f.type === 'check') return <div className="field" style={{ alignSelf: 'end', paddingBottom: 8 }}><Check label={f.label} checked={value} onChange={set} /></div>;
    if (f.type === 'chips') return <div className="field full"><span>{f.label}</span><Chips options={f.options} value={value ?? []} onChange={set} /></div>;
    if (f.type === 'photo') return <PhotoField label={f.label} value={value} onChange={set} />;
    if (f.type === 'file') return <Field {...p}><input type="file" className="input" accept={f.accept ?? 'image/*,application/pdf'} onChange={(e) => set(e.target.files[0] ?? null)} /></Field>;
    return <Field {...p} type={f.type ?? 'text'} value={value} min={f.min} max={f.max} step={f.step ?? (f.type === 'number' ? 'any' : undefined)} placeholder={f.ph} disabled={f.off} onChange={(e) => set(e.target.value)} />;
}
export function PhotoField({ label: l = 'Photo', value, onChange }) {
    const [busy, run] = useAction();
    const up = (file) => file && run(async () => { const f = new FormData(); f.append('file', file); onChange((await api('photos', { body: f })).path); });
    return <Field label={l} hint={busy ? 'Uploading…' : 'JPG, PNG or WebP up to 6 MB'}><div className="row">{value && <img className="thumb" src={value} alt="" />}<input type="file" accept="image/jpeg,image/png,image/webp" className="input" onChange={(e) => up(e.target.files[0])} />{value && <Btn kind="ghost sm" icon={X} aria-label="Remove photo" onClick={() => onChange('')} />}</div></Field>;
}
export function Confirm({ title, children, onYes, onClose, yes = 'Confirm', kind = 'primary' }) {
    const [busy, run] = useAction();
    return <Modal title={title} onClose={onClose} width={440} footer={<><Btn onClick={onClose}>Cancel</Btn><Btn kind={kind} disabled={busy} onClick={async () => (await run(onYes)) !== false && onClose()}>{yes}</Btn></>}><div>{children}</div></Modal>;
}

const show = (c, r) => (c.render ? c.render(r) : c.fmt === 'inr' ? inr(r[c.key]) : c.fmt === 'date' ? date(r[c.key]) : r[c.key] ?? '—');
/**
 * Table with frozen first column, sorting, paging, column picker and Excel export.
 * Pass `server` = { page, onPage, perPage, onPerPage } for a paged endpoint, or plain `rows`.
 */
export function Table({ cols, rows, server, onRow, name, foot, empty, plain, tools, initialPer = 10 }) {
    const [sort, setSort] = useState(null);
    const [page, setPage] = useState(1);
    const [per, setPer] = useState(initialPer);
    const [hide, setHide] = useState(() => new Set(cols.filter((c) => c.hidden).map((c) => c.key)));
    const [pick, setPick] = useState(false);
    const vis = cols.filter((c) => !hide.has(c.key));
    const data = server ? server.page.data : rows;
    const sorted = useMemo(() => {
        const c = sort && cols.find((x) => x.key === sort.k);
        if (!c) return data;
        const v = c.value ?? ((r) => r[c.key]);
        return [...data].sort((a, b) => { const x = v(a) ?? '', y = v(b) ?? ''; return (typeof x === 'number' && typeof y === 'number' ? x - y : String(x).localeCompare(String(y), 'en', { numeric: true })) * sort.d; });
    }, [data, sort, cols]);
    const total = server ? server.page.total : rows.length;
    const size = server ? server.page.per_page : per;
    const last = Math.max(1, Math.ceil(total / size));
    const cur = Math.min(server ? server.page.current_page : page, last);
    const slice = server || plain ? sorted : sorted.slice((cur - 1) * per, cur * per);
    const go = (p) => (server ? server.onPage(p) : setPage(p));
    const pages = [...new Set([1, cur - 1, cur, cur + 1, last])].filter((p) => p >= 1 && p <= last);
    return <><div className={`tbl cards ${plain === 'flat' ? '' : 'frozen'}`}><table><thead><tr>{vis.map((c) => <th key={c.key} className={c.right || c.fmt === 'inr' ? 'right' : ''} aria-sort={sort?.k === c.key ? (sort.d > 0 ? 'ascending' : 'descending') : undefined}>{c.label && c.sort !== false ? <button type="button" onClick={() => setSort({ k: c.key, d: sort?.k === c.key ? -sort.d : 1 })}>{c.label}{sort?.k === c.key && (sort.d > 0 ? <ArrowUp size={11} /> : <ArrowDown size={11} />)}</button> : c.label}</th>)}</tr></thead>
        <tbody>{slice.map((r, i) => <tr key={r.id ?? i} className={onRow ? 'click' : ''} onClick={onRow ? (e) => !e.target.closest('a,button,input,select') && onRow(r) : undefined}>{vis.map((c) => { const v = show(c, r); return <td key={c.key} data-l={c.label} className={`${c.right || c.fmt === 'inr' ? 'right num' : c.fmt === 'date' ? 'nw' : ''} ${v === '—' ? 'nil' : ''}`}>{v}</td>; })}</tr>)}</tbody>{foot && total > 0 && <tfoot><tr>{vis.map((c) => <td key={c.key} data-l={c.label} className={c.right || c.fmt === 'inr' ? 'right num' : ''}>{foot[c.key] ?? ''}</td>)}</tr></tfoot>}</table></div>
        {!total && (empty ?? <Empty title="No records found" />)}
        {!plain && total > 0 && <div className="pager"><span>Showing {(cur - 1) * size + 1} to {Math.min(cur * size, total)} of {total.toLocaleString('en-IN')}</span><span className="row wrap">{tools}
            <span className="combo"><Btn kind="ghost sm" icon={Columns3} onClick={() => setPick(!pick)}>Columns</Btn>{pick && <div className="menu right" style={{ top: 'auto', bottom: '110%' }}>{cols.slice(1).filter((c) => c.label).map((c) => <div key={c.key} style={{ padding: '5px 8px' }}><Check label={c.label} checked={!hide.has(c.key)} onChange={(on) => setHide((s) => { const n = new Set(s); on ? n.delete(c.key) : n.add(c.key); return n; })} /></div>)}<button type="button" onClick={() => setPick(false)}>Done</button></div>}</span>
            {name && !server && <Btn kind="ghost sm" icon={Download} onClick={() => exportTable(name, cols, sorted)}>Excel</Btn>}
            <Select aria-label="Rows per page" options={[10, 25, 50, 100].map((n) => [n, `${n} rows`])} value={size} onChange={(e) => { const n = +e.target.value; if (server) server.onPerPage(n); else { setPer(n); setPage(1); } }} />
            <span><button type="button" aria-label="Previous page" disabled={cur === 1} onClick={() => go(cur - 1)}>‹</button>{pages.map((p, i) => <span key={p}>{i > 0 && p - pages[i - 1] > 1 && '…'}<button type="button" className={p === cur ? 'on' : ''} onClick={() => go(p)}>{p}</button></span>)}<button type="button" aria-label="Next page" disabled={cur === last} onClick={() => go(cur + 1)}>›</button></span></span></div>}</>;
}
export const exportTable = (name, cols, rows, filters) => exportExcel(name, cols.filter((c) => c.label && c.excel !== false).map((c) => ({ ...c, value: c.value ?? ((r) => { const v = r[c.key]; return v && typeof v === 'object' ? v.name ?? '' : v; }) })), rows, filters).catch(() => toast('The Excel file could not be created.', true));

export function useDebounced(v, ms = 300) {
    const [d, set] = useState(v);
    useEffect(() => { const t = setTimeout(() => set(v), ms); return () => clearTimeout(t); }, [v, ms]);
    return d;
}
/** Filters + paging state for a paged endpoint. */
export function useList(initial = {}) {
    const [f, setF] = useState({ q: '', ...initial });
    const [page, setPage] = useState(1);
    const [per, setPer] = useState(10);
    const q = useDebounced(f.q);
    return { f, set: (o) => { setF((s) => ({ ...s, ...o })); setPage(1); }, params: { ...f, q, page, per_page: per }, paging: { onPage: setPage, onPerPage: (n) => { setPer(n); setPage(1); } } };
}

import { Download, FileText } from 'lucide-react';
import { useState } from 'react';
import { Link } from 'react-router-dom';
import { Page } from '../Shell';
import { download, qs, useApi } from '../lib/api';
import { PAY, addDays, ago, date, inr, iso, label, month } from '../lib/format';
import { Badge, Btn, Card, Combo, Empty, Load, Meter, SearchBox, Select, Table, Tabs, useAction, useApp, useCan } from '../ui';

const SETS = {
    Sales: [['team', 'Sales person'], ['employees', 'Employee activity'], ['sources', 'Lead source'], ['campaigns', 'Campaigns'], ['cost-per-lead', 'Cost per lead'], ['brands', 'Brands'], ['destinations', 'Destinations'], ['segments', 'B2B and B2C'], ['trips', 'Confirmed trips'], ['dropped', 'Dropped leads']],
    Operations: [['bookings', 'Bookings'], ['vendor-volume', 'Supplier volume']],
    Finance: [['trip-profit', 'Trip profit'], ['brand-profit', 'Brand profit'], ['collections', 'Daily collection'], ['monthly', 'Monthly cash flow'], ['expenditure', 'Expenditure'], ['customer-outstanding', 'Customer outstanding'], ['supplier-outstanding', 'Supplier outstanding'], ['settlements', 'Supplier settlements'], ['verification', 'Payment verification'], ['commission', 'Agent commission']],
};
const NODATE = ['monthly', 'customer-outstanding', 'supplier-outstanding', 'commission'];
const RANGES = () => { const now = new Date(); const y = now.getMonth() >= 3 ? now.getFullYear() : now.getFullYear() - 1; const last = new Date(now.getFullYear(), now.getMonth() - 1, 1); return { month: ['This month', month()], last: ['Last month', { from: iso(last), to: iso(new Date(now.getFullYear(), now.getMonth(), 0)) }], d90: ['Last 90 days', { from: addDays(iso(), -89), to: iso() }], fy: ['Financial year', { from: `${y}-04-01`, to: `${y + 1}-03-31` }], custom: ['Custom dates', null] }; };
const SUM = ['inr', 'num'];

export default function Reports() {
    const can = useCan();
    const [tab, setTab] = useState('Sales');
    const [name, setName] = useState('team');
    const [r, setR] = useState('month');
    const [custom, setCustom] = useState(month());
    const all = RANGES();
    const range = all[r][1] ?? custom;
    const q = useApi(tab === 'log' ? null : `reports/${name}?${qs(range)}`);
    return <Page title="Reports" sub="Every table downloads to Excel"><Tabs value={tab} onChange={(t) => { setTab(t); SETS[t] && setName(SETS[t][0][0]); }} items={[...Object.keys(SETS).filter((k) => k !== 'Finance' || can('finance')).map((k) => [k, k]), ['log', 'Activity log']]} />
        {tab === 'log' ? <Log /> : <><div className="card bar"><Select aria-label="Report" options={SETS[tab]} value={name} onChange={(e) => setName(e.target.value)} style={{ fontWeight: 650 }} />{NODATE.includes(name) ? <span className="muted">As of today</span> : <><Select aria-label="Period" options={Object.entries(all).map(([k, v]) => [k, v[0]])} value={r} onChange={(e) => setR(e.target.value)} />{r === 'custom' && <><input className="input w" type="date" aria-label="From" value={custom.from} onChange={(e) => e.target.value && setCustom({ ...custom, from: e.target.value })} /><input className="input w" type="date" aria-label="To" value={custom.to} onChange={(e) => e.target.value && setCustom({ ...custom, to: e.target.value })} /></>}<span className="muted small">{date(range.from)} to {date(range.to)}</span></>}</div>
            <Load q={q}>{(d) => <Report key={`${name}${d.from}${d.to}`} d={d} title={SETS[tab].find((x) => x[0] === name)?.[1]} />}</Load></>}</Page>;
}
function Report({ d, title }) {
    const show = (f, k) => (x) => { const v = x[k]; if (v === null || v === undefined || v === '') return '—'; return f === 'inr' ? inr(v) : f === 'pct' ? `${v}%` : f === 'date' ? date(v) : f === 'num' ? v : f === 'status' ? <Badge s={v}>{PAY[v] ?? label(v)}</Badge> : f === 'trip' ? <Link className="link" to={`/trips/${x.id}`}>{v}</Link> : v; };
    const cols = d.columns.map(([key, l, f]) => ({ key, label: l, right: ['inr', 'num', 'pct'].includes(f), render: show(f, key), value: (x) => x[key] }));
    const foot = d.rows.length > 1 ? Object.fromEntries(d.columns.map(([k, , f], i) => [k, i === 0 ? 'Total' : SUM.includes(f) && !['response', 'cpl', 'cpc'].includes(k) ? (f === 'inr' ? inr : (x) => x)(d.rows.reduce((a, x) => a + (Number(x[k]) || 0), 0)) : ''])) : undefined;
    const main = d.columns.find((c) => c[2] === 'inr' && d.rows.some((x) => x[c[0]] > 0)) ?? d.columns.find((c) => c[2] === 'num');
    const top = main && [...d.rows].filter((x) => x[main[0]] > 0).sort((a, b) => b[main[0]] - a[main[0]]).slice(0, 6);
    return <>{top?.length > 1 && <Card title={`${title}: top by ${main[1].toLowerCase()}`}><div className="grid g2" style={{ gap: '4px 28px' }}>{top.map((x, i) => <div key={i} className="stack tight" style={{ padding: '5px 0' }}><span className="row between"><span className="ellip">{[x.customer, x.code].filter(Boolean).join(' · ') || show(d.columns[0][2], d.columns[0][0])(x)}</span><b className="num">{main[2] === 'inr' ? inr(x[main[0]]) : x[main[0]]}</b></span><Meter v={x[main[0]]} max={top[0][main[0]]} /></div>)}</div></Card>}<section className="card flush"><Table rows={d.rows} cols={cols} foot={foot} name={title} initialPer={25} empty={<Empty title="No data in this period" />} /></section></>;
}
function Log() {
    const { me } = useApp();
    const [u, setU] = useState('');
    const a = useApi(`activity?${qs({ user_id: u })}`);
    const d = useApi('downloads');
    return <div className="grid g2"><Card title="Recent activity" tools={<Select aria-label="Team member" blank="Everyone" options={me.users.map((x) => [x.id, x.name])} value={u} onChange={(e) => setU(e.target.value)} />}><Load q={a}>{(l) => <div className="list" style={{ maxHeight: 620, overflow: 'auto' }}>{l.map((x) => <Link key={x.id} to={x.trip ? `/trips/${x.trip.id}?tab=activity` : '/'}><span className="grow">{x.text}<br /><span className="muted small">{x.user?.name ?? 'System'}{x.trip && ` · ${x.trip.code}`}</span></span><span className="muted small">{ago(x.created_at)}</span></Link>)}</div>}</Load></Card><Card title="Excel downloads"><Load q={d}>{(l) => (l.length ? <div className="list">{l.map((x) => <div key={x.id}><span>{x.name}<br /><span className="muted small">{x.user?.name} · {x.rows} rows</span></span><span className="muted small">{ago(x.created_at)}</span></div>)}</div> : <Empty title="No downloads yet" />)}</Load></Card></div>;
}

/** Documents of one trip at a time: quotes, invoice, receipts and vouchers are created from live data. */
export function Documents() {
    const can = useCan();
    const [text, setText] = useState('');
    const [busy, run] = useAction();
    const [id, setId] = useState('');
    const list = useApi('trips?stage=converted,on_trip,past,quote_sent&per_page=200');
    const t = useApi(id ? `trips/${id}` : null);
    const Row = ({ n, s, p }) => <div><span className="row"><FileText size={16} color="#c75f00" /><span>{n}<br /><span className="muted small">{s}</span></span></span><Btn kind="sm" icon={Download} disabled={busy} onClick={() => run(() => download(p))}>PDF</Btn></div>;
    return <Page title="Documents" sub="Quotations, invoices, receipts and vouchers"><Card title="Find a trip"><Combo placeholder="Search trip or guest" options={(list.data?.page.data ?? []).map((x) => ({ id: x.id, label: `${x.code} · ${x.customer.name}`, sub: x.destination }))} value={id} onChange={setId} /></Card>
        {id ? <Load q={t}>{({ trip: x }) => { const docs = [...x.quotes.filter((q) => q.selling > 0).map((q) => [`Quotation Q${q.version}`, `${inr(q.selling)} · ${label(q.status)}`, `quotes/${q.id}/pdf`]), x.converted_at && ['Invoice', x.code, `trips/${x.id}/invoice`], ...x.payments.filter((p) => p.status === 'verified' && p.direction !== 'out').map((p) => ['Payment receipt', `${inr(p.amount)} · ${date(p.paid_at)}`, `payments/${p.id}/receipt`]), ...(can('operations') ? x.bookings.filter((b) => b.voucher_no && b.status !== 'cancelled').map((b) => [`Voucher · ${b.title}`, b.voucher_no, `bookings/${b.id}/voucher`]) : [])].filter(Boolean).filter((z) => z[0].toLowerCase().includes(text.toLowerCase())); return <Card title={`${x.code} · ${x.customer.name}`} tools={<SearchBox value={text} onChange={setText} placeholder="Filter documents" />}>{docs.length ? <div className="list">{docs.map((z) => <Row key={z[2]} n={z[0]} s={z[1]} p={z[2]} />)}</div> : <Empty title="No documents yet" />}</Card>; }}</Load> : <Card><Empty title="Select a trip to see its documents" /></Card>}</Page>;
}

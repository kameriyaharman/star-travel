import { Play, Shuffle } from 'lucide-react';
import { useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import { Page } from '../Shell';
import { api, useApi } from '../lib/api';
import { ago, phone, stamp } from '../lib/format';
import { Badge, Btn, Card, Empty, Field, Load, Modal, Select, Stage, Stat, Table, Tabs, useAction, useApp, useCan } from '../ui';
import { SheetImport } from './Masters';

export function Distribution() {
    const q = useApi('distribution');
    const can = useCan();
    const [sel, setSel] = useState([]);
    const [move, setMove] = useState(false);
    const [tab, setTab] = useState('queue');
    const [busy, run] = useAction();
    return <Page title="Lead Distribution" sub="Equal, one by one, to every available sales person"><Load q={q}>{(d) => { const c = d.config; const on = d.team.filter((u) => u.active && u.available); return <>
        <div className="stats"><Stat icon={Shuffle} tone={c.enabled && d.open_now ? 'green' : 'yellow'} k="Automatic sharing" v={!c.enabled ? 'Off' : d.open_now ? 'Running' : 'Paused'} s={`${c.start} to ${c.end}${can('organization') ? '' : ''}`} /><Stat icon={Shuffle} tone={d.queue.length ? 'red' : 'green'} k="Waiting leads" v={d.queue.length} s={d.queue.length && !d.open_now ? 'shared when the day starts' : 'not assigned yet'} /><Stat icon={Shuffle} tone="blue" k="Available now" v={`${on.length} of ${d.team.length}`} s="sales people" /><Stat icon={Shuffle} tone="purple" k="Shared today" v={d.team.reduce((a, u) => a + u.today, 0)} s="leads" /></div>
        <div className="card bar"><span className="muted grow">Leads received between {c.start} and {c.end} are shared in turn. Later leads wait and are shared first the next working day.</span>{can('organization') && <Btn to="/settings?tab=distribution">Change rules</Btn>}<Btn kind="primary" icon={Play} disabled={busy || !d.queue.length} onClick={() => run(async () => { await api('distribution/run', { method: 'POST' }); q.reload(); }, 'Waiting leads shared')}>Share waiting leads now</Btn></div>
        <section className="card flush"><div className="head"><h2>Team this month</h2></div><Table plain rows={d.team} cols={[{ key: 'name', label: 'Sales person' }, { key: 'team', label: 'Team', render: (u) => (u.team === 'both' ? 'B2B + B2C' : u.team.toUpperCase()) }, { key: 'today', label: 'Today', right: true }, { key: 'received', label: 'Received', right: true }, { key: 'contacted', label: 'Contacted', right: true }, { key: 'pending', label: 'Pending', right: true, render: (u) => <span className={u.pending ? 'c-red' : ''}>{u.pending}</span> }, { key: 'converted', label: 'Converted', right: true }, { key: 'open', label: 'Open work', right: true, render: (u) => `${u.open}${u.max_workload ? ` / ${u.max_workload}` : ''}` }, { key: 'available', label: 'Available', render: (u) => <label className="check"><input type="checkbox" aria-label={`${u.name} available`} checked={u.available && u.active} disabled={!u.active || busy} onChange={(e) => { const v = e.target.checked; run(async () => { await api(`distribution/users/${u.id}`, { method: 'PUT', body: { available: v } }); q.reload(); }); }} />{u.available ? 'Yes' : 'On leave'}</label> }]} /></section>
        <Tabs value={tab} onChange={setTab} items={[['queue', 'Waiting leads', d.queue.length], ['history', 'Assignment history']]} />
        {tab === 'queue' ? <section className="card flush"><Table rows={d.queue} empty={<Empty title="No lead is waiting" />} tools={sel.length > 0 && <Btn kind="primary sm" onClick={() => setMove(true)}>Assign {sel.length}</Btn>} cols={[{ key: 'code', label: 'Trip', render: (t) => <span className="row"><input type="checkbox" aria-label={`Select ${t.code}`} checked={sel.includes(t.id)} onChange={(e) => setSel(e.target.checked ? [...sel, t.id] : sel.filter((x) => x !== t.id))} /><Link to={`/trips/${t.id}`}>{t.code}</Link></span> }, { key: 'guest', label: 'Guest', render: (t) => t.customer.name, value: (t) => t.customer.name }, { key: 'phone', label: 'Phone', render: (t) => phone(t.customer.phone) }, { key: 'brand', label: 'Brand', render: (t) => t.brand?.name ?? '—' }, { key: 'source', label: 'Source' }, { key: 'destination', label: 'Destination' }, { key: 'received_at', label: 'Received', render: (t) => stamp(t.received_at) }]} /></section>
            : <section className="card flush"><Table rows={d.history} cols={[{ key: 'code', label: 'Trip', render: (a) => (a.trip ? <Link to={`/trips/${a.trip.id}`}>{a.trip.code}</Link> : '—'), value: (a) => a.trip?.code }, { key: 'from', label: 'From', render: (a) => a.from?.name ?? 'New lead' }, { key: 'to', label: 'To', render: (a) => a.to?.name }, { key: 'method', label: 'How', render: (a) => (a.method === 'manual' ? `By ${a.by?.name ?? 'system'}` : 'Automatic') }, { key: 'reason', label: 'Reason' }, { key: 'created_at', label: 'When', render: (a) => ago(a.created_at) }]} /></section>}
        {move && <Assign ids={sel} onClose={() => setMove(false)} onDone={() => { setSel([]); q.reload(); }} />}</>; }}</Load></Page>;
}
function Assign({ ids, onClose, onDone }) {
    const { me } = useApp();
    const [u, setU] = useState('');
    const [reason, setReason] = useState('');
    const [busy, run] = useAction();
    return <Modal title={`Assign ${ids.length} leads`} width={420} onClose={onClose} footer={<Btn kind="primary" disabled={!u || busy} onClick={async () => { if (await run(() => api('assign', { body: { trip_ids: ids, user_id: u, reason } }), 'Leads assigned')) { onDone(); onClose(); } }}>Assign</Btn>}><Field label="Sales person"><Select blank="Select" options={me.users.filter((x) => x.active && x.takes_leads).map((x) => [x.id, x.name])} value={u} onChange={(e) => setU(e.target.value)} /></Field><Field label="Reason" value={reason} onChange={(e) => setReason(e.target.value)} /></Modal>;
}

export function Duplicates() {
    const q = useApi('duplicates');
    const nav = useNavigate();
    const [busy, run] = useAction();
    const [all, setAll] = useState(false);
    const act = (e, action) => run(async () => { const r = await api(`duplicates/${e.id}`, { body: { action } }); q.reload(); if (action === 'separate') nav(`/trips/${r.trip_id}`); }, action === 'keep' ? 'Kept on the existing trip' : 'Separate trip created');
    return <Page title="Duplicate Leads" sub="Same phone number, more than one enquiry"><Load q={q}>{(d) => { const open = d.filter((e) => !e.reviewed_at); return <><Tabs value={all} onChange={setAll} items={[[false, 'To review', open.length], [true, 'All', d.length]]} /><section className="card flush"><Table rows={all ? d : open} empty={<Empty title="No duplicate to review" />} cols={[{ key: 'guest', label: 'Guest', render: (e) => e.customer.name, value: (e) => e.customer.name }, { key: 'phone', label: 'Phone', render: (e) => phone(e.customer.phone) }, { key: 'brand', label: 'New enquiry', render: (e) => <>{e.brand?.name ?? 'No brand'}<br /><span className="muted small">{e.source} · {stamp(e.created_at)}</span></> }, { key: 'trip', label: 'Existing trip', render: (e) => <><Link className="link" to={`/trips/${e.trip.id}`}>{e.trip.code}</Link> <Stage s={e.trip.stage} /><br /><span className="muted small">{e.trip.brand?.name ?? 'No brand'} · {e.trip.user?.name ?? 'Unassigned'}</span></> }, { key: 'message', label: 'Message' }, { key: 'x', label: '', sort: false, render: (e) => (e.reviewed_at ? <Badge tone="green">Reviewed</Badge> : <span className="row"><Btn kind="sm" disabled={busy} onClick={() => act(e, 'keep')}>Same enquiry</Btn><Btn kind="sm" disabled={busy} onClick={() => act(e, 'separate')}>Separate trip</Btn></span>) }]} /></section></>; }}</Load></Page>;
}

export function Import() {
    const { me } = useApp();
    const can = useCan();
    const [brand, setBrand] = useState('');
    const y = new Date().getFullYear();
    return <Page title="Import Data" sub="Bring old Excel registers into the CRM"><div className="grid g2">
        {can('assign') && <SheetImport title="Leads" sample="leads" header={['name', 'phone', 'email', 'destination', 'start_date', 'nights', 'adults', 'children', 'source', 'segment', 'brand', 'campaign', 'requirement']} example={['Raj Verma', '9876543210', '', 'Ujjain', `${y + 1}-01-20`, 2, 2, 0, 'Website', 'b2c', me.brands[0]?.name ?? '', '', 'Mahakal darshan with family']} extra={<Field label="Brand when the sheet has none"><Select blank="None" options={me.brands.map((b) => [b.id, b.name])} value={brand} onChange={(e) => setBrand(e.target.value)} /></Field>} onRows={(rows) => api('import/leads', { body: { rows, brand_id: brand || null } })} />}
        {can('finance') && <SheetImport title="Old supplier dues (opening balance)" sample="opening-balances" header={['supplier', 'type', 'amount', 'date', 'description', 'invoice_no']} example={['Hotel Bhavya', 'hotel', 25000, `${y}-11-15`, 'November bookings', 'HB-118']} onRows={(rows) => api('finance/opening', { body: { rows: rows.map((r) => ({ ...r, type: String(r.type || 'other').toLowerCase(), date: r.date || null, description: String(r.description ?? ''), invoice_no: r.invoice_no ? String(r.invoice_no) : null, supplier: String(r.supplier) })) } })} extra={<div className="note">The whole file is saved only if every row is correct. Importing the same file twice adds the dues twice.</div>} />}
        <Card title="Hotel, cab and activity prices"><p className="muted" style={{ marginBottom: 12 }}>Price sheets are uploaded from the rate master, next to the prices they change.</p><div className="row wrap"><Btn to="/rates">Hotel prices</Btn><Btn to="/transport">Cab and activity prices</Btn></div></Card></div></Page>;
}

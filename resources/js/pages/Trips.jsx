import { Download, KanbanSquare, List, Plus } from 'lucide-react';
import { useState } from 'react';
import { Link, useNavigate, useSearchParams } from 'react-router-dom';
import { Page } from '../Shell';
import { api, qs, useApi } from '../lib/api';
import { STAGES, ago, date, inr, nights, pax } from '../lib/format';
import { Badge, Btn, Empty, FormModal, Load, Person, SearchBox, Select, Stage, Table, Tabs, exportTable, toast, useAction, useApp, useCan, useDebounced } from '../ui';

const COLS = [
    { key: 'code', label: 'Trip ID', render: (t) => <Link to={`/trips/${t.id}`}>{t.code}</Link>, value: (t) => t.code },
    { key: 'guest', label: 'Guest', render: (t) => <Person name={t.customer.name} />, value: (t) => t.customer.name },
    { key: 'phone', label: 'Phone', hidden: true, render: (t) => t.customer.phone, value: (t) => t.customer.phone },
    { key: 'destination', label: 'Destination' },
    { key: 'nights', label: 'Duration', render: (t) => nights(t.nights) },
    { key: 'pax', label: 'Pax', render: (t) => <span style={{ whiteSpace: 'nowrap' }}>{pax(t)}</span>, value: pax },
    { key: 'start_date', label: 'Start date', fmt: 'date' },
    { key: 'brand', label: 'Brand', render: (t) => t.brand?.name ?? '—', value: (t) => t.brand?.name },
    { key: 'source', label: 'Source', render: (t) => <>{t.source}{t.agent && <span className="muted small"> · {t.agent.agency_name}</span>}{t.repeats > 0 && <> <Badge tone="yellow">{t.repeats + 1} enquiries</Badge></>}</> },
    { key: 'stage', label: 'Stage', render: (t) => <Stage s={t.stage} />, value: (t) => STAGES[t.stage] },
    { key: 'user', label: 'Sales', render: (t) => t.user?.name ?? <span className="muted">Unassigned</span>, value: (t) => t.user?.name },
    { key: 'quote_amount', label: 'Quote', fmt: 'inr' },
    { key: 'last_followup', label: 'Last follow-up', render: (t) => <span style={{ whiteSpace: 'nowrap' }}>{ago(t.last_followup)}</span> },
];

export function TripTable({ filters = {}, compact }) {
    const [page, setPage] = useState(1);
    const [per, setPer] = useState(compact ? 6 : 10);
    const key = JSON.stringify(filters);
    const [seen, setSeen] = useState(key);
    if (seen !== key) { setSeen(key); setPage(1); }
    const q = useApi(`trips?${qs({ ...filters, page, per_page: per })}`);
    const nav = useNavigate();
    return <Load q={q}>{(d) => <Table cols={compact ? COLS.filter((c) => !['last_followup', 'phone'].includes(c.key)) : COLS} server={{ page: { ...d.page }, onPage: setPage, onPerPage: (n) => { setPer(n); setPage(1); } }} onRow={(t) => nav(`/trips/${t.id}`)} empty={<Empty title="No trips match these filters" />} />}</Load>;
}

export default function Trips() {
    const { me } = useApp();
    const can = useCan();
    const [sp, setSp] = useSearchParams();
    const [text, setText] = useState(sp.get('q') ?? '');
    const q = useDebounced(text);
    const [view, setView] = useState('list');
    const [busy, run] = useAction();
    const f = { ...Object.fromEntries(['stage', 'destination', 'user_id', 'source', 'tag', 'brand_id', 'segment'].map((k) => [k, sp.get(k) ?? ''])), q };
    const set = (o) => setSp((p) => { const n = new URLSearchParams(p); Object.entries(o).forEach(([k, v]) => (v ? n.set(k, v) : n.delete(k))); return n; }, { replace: true });
    const { stage, ...rest } = f;
    const head = useApi(`trips?${qs({ ...rest, per_page: 1 })}`);
    const c = head.data?.counts ?? {};
    const dl = () => run(async () => {
        let rows = [];
        for (let p = 1, last = 1; p <= last && p <= 25; p++) { const r = await api(`trips?${qs({ ...f, per_page: 200, page: p })}`); rows = rows.concat(r.page.data); last = r.page.last_page; }
        await exportTable('Trips', COLS, rows, qs(f));
    });
    return <Page title="Leads & Trips" sub={head.data ? `${head.data.total} trips` : ''}>
        <Tabs value={stage} onChange={(s) => set({ stage: s })} items={[...Object.entries(STAGES).map(([k, l]) => (k !== 'cancelled' || c[k]) && [k, l, c[k] ?? 0]), ['', 'All', head.data?.total ?? 0]]} />
        <div className="card bar"><SearchBox value={text} onChange={setText} placeholder="Search ID, guest, phone" />
            <Select aria-label="Brand" blank="Brand: All" options={me.brands.map((b) => [b.id, b.name])} value={f.brand_id} onChange={(e) => set({ brand_id: e.target.value })} />
            <Select aria-label="Destination" blank="Destination: All" options={me.destinations.map((x) => x.name)} value={f.destination} onChange={(e) => set({ destination: e.target.value })} />
            {can('all_trips') && <Select aria-label="Sales team" blank="Sales team: All" options={[['none', 'Unassigned'], ...me.users.filter((u) => u.takes_leads).map((u) => [u.id, u.name])]} value={f.user_id} onChange={(e) => set({ user_id: e.target.value })} />}
            <Select aria-label="Source" blank="Source: All" options={me.sources} value={f.source} onChange={(e) => set({ source: e.target.value })} />
            <Select aria-label="Tags" blank="Tags" options={me.tags} value={f.tag} onChange={(e) => set({ tag: e.target.value })} />
            <Select aria-label="Segment" blank="B2B + B2C" options={[['b2c', 'B2C'], ['b2b', 'B2B']]} value={f.segment} onChange={(e) => set({ segment: e.target.value })} />
            <Btn icon={view === 'list' ? KanbanSquare : List} onClick={() => setView(view === 'list' ? 'kanban' : 'list')}>{view === 'list' ? 'Kanban' : 'List'}</Btn>
            <Btn icon={Download} disabled={busy} onClick={dl}>Export to Excel</Btn>{can('leads') && <Btn kind="primary" icon={Plus} to="/new-query">New query</Btn>}</div>
        {view === 'list' ? <section className="card flush"><TripTable filters={f} /></section> : <Kanban filters={rest} />}
    </Page>;
}

const LANES = [['new', '#5f6877'], ['in_progress', '#d97706'], ['quote_sent', '#2563eb'], ['converted', '#16a34a'], ['on_trip', '#7c3aed']];
function Kanban({ filters }) {
    const q = useApi(`trips?${qs({ ...filters, stage: LANES.map((l) => l[0]).join(','), per_page: 200 })}`);
    const [over, setOver] = useState('');
    const [drop, setDrop] = useState(null);
    const move = async (stage) => {
        setOver('');
        const t = q.data.page.data.find((x) => x.id === drop);
        if (!t || t.stage === stage) return;
        if (['converted', 'on_trip'].includes(stage)) { toast('A trip is confirmed from its accepted quotation, not by moving the card.', true); return; }
        try { await api(`trips/${t.id}/stage`, { body: { stage } }); q.reload(); } catch (e) { toast(e.message, true); }
    };
    return <Load q={q}>{(d) => <section className="card flush"><div className="kan">{LANES.map(([s, c]) => { const list = d.page.data.filter((t) => t.stage === s); return <div key={s} className={over === s ? 'over' : ''} onDragOver={(e) => { e.preventDefault(); setOver(s); }} onDragLeave={() => setOver('')} onDrop={() => move(s)}><b style={{ color: c }}>● {STAGES[s]} <span className="muted">({d.counts[s] ?? 0})</span></b>
        {list.slice(0, 40).map((t) => <Link key={t.id} to={`/trips/${t.id}`} draggable onDragStart={() => setDrop(t.id)}><b>{t.customer.name}</b><div className="muted small">{t.code} · {t.destination} · {nights(t.nights)} · {pax(t)}</div><div className="muted small">{t.source} · {date(t.start_date)}</div>{t.quote_amount > 0 && <div className="small bold">{inr(t.quote_amount)}</div>}</Link>)}</div>; })}</div></section>}</Load>;
}

export const DropModal = ({ trip, onClose, onDone }) => <FormModal title={`Drop ${trip.code}`} initial={{ reason: '' }} saveLabel="Drop trip" onClose={onClose} fields={[{ k: 'reason', label: 'Reason', type: 'combo', free: true, req: true, full: true, options: ['Budget too low', 'Booked elsewhere', 'Travel postponed', 'Not reachable', 'Wrong enquiry'].map((x) => ({ id: x, label: x })) }]} onSave={async (d) => { await api(`trips/${trip.id}/stage`, { body: { stage: 'dropped', ...d } }); toast('Trip dropped'); onDone(); }} />;

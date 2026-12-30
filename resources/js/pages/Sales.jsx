import { Check, MessageCircle, Pencil, Phone, Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { Link, useNavigate, useSearchParams } from 'react-router-dom';
import { Page } from '../Shell';
import { openWhatsApp } from '../lib/actions';
import { api, qs, useApi } from '../lib/api';
import { ago, inr, iso, label, localNow, nights, phone, stamp } from '../lib/format';
import { Badge, Btn, Card, Combo, Confirm, Empty, FormModal, Load, Modal, SearchBox, Select, Table, Tabs, toast, useAction, useApp, useCan, useDebounced, useList } from '../ui';
import { DoneForm, TaskForm } from './Trip';
import { TripTable } from './Trips';

export function Quotes() {
    const l = useList({ status: '' });
    const q = useApi(`quotes?${qs(l.params)}`);
    const nav = useNavigate();
    return <Page title="Quotes" sub="All quotations"><Load q={q}>{(d) => <><Tabs value={l.f.status} onChange={(s) => l.set({ status: s })} items={[['', 'All', Object.values(d.counts).reduce((a, b) => a + b, 0)], ...['draft', 'sent', 'revised', 'accepted'].map((s) => [s, s === 'sent' ? 'Shared' : label(s), d.counts[s] ?? 0])]} />
        <div className="card bar"><SearchBox value={l.f.q} onChange={(v) => l.set({ q: v })} placeholder="Search trip, guest, destination" /></div>
        <section className="card flush"><Table server={{ page: d.page, ...l.paging }} onRow={(x) => nav(`/quotes/${x.id}`)} cols={[{ key: 'code', label: 'Quote', render: (x) => <Link to={`/quotes/${x.id}`}>{x.trip.code} · Q{x.version}</Link>, value: (x) => x.trip.code }, { key: 'guest', label: 'Guest', render: (x) => x.trip.customer.name, value: (x) => x.trip.customer.name }, { key: 'dest', label: 'Destination', render: (x) => x.trip.destination, value: (x) => x.trip.destination }, { key: 'nights', label: 'Duration', render: (x) => nights(x.nights) }, { key: 'user', label: 'By', render: (x) => x.user?.name, value: (x) => x.user?.name }, { key: 'cost', label: 'Cost', fmt: 'inr' }, { key: 'selling', label: 'Selling', fmt: 'inr' }, { key: 'views', label: 'Opened', right: true, render: (x) => (x.views ? `${x.views}×` : '—') }, { key: 'status', label: 'Status', render: (x) => <Badge s={x.status}>{x.status === 'sent' ? 'Shared' : label(x.status)}</Badge> }, { key: 'created_at', label: 'Created', render: (x) => ago(x.created_at) }]} /></section></>}</Load></Page>;
}

export function ItineraryStart() {
    return <Page title="Itinerary Builder" sub="Pick a trip to build or edit its plan"><div className="card bar between"><span className="muted">Open a trip, or start with a new query.</span><Btn kind="primary" icon={Plus} to="/new-query">New query</Btn></div><section className="card flush"><TripTable filters={{ stage: 'new,in_progress,quote_sent' }} /></section></Page>;
}

export function Packages() {
    const { me } = useApp();
    const can = useCan();
    const nav = useNavigate();
    const q = useApi('masters/packages?all=1');
    const [f, set] = useState({ q: '', dest: '', cat: '' });
    const [use, setUse] = useState(null);
    const [edit, setEdit] = useState(null);
    const [del, setDel] = useState(null);
    return <Page title="Package Library" sub={q.data ? `${q.data.length} ready itineraries` : ''}><div className="card bar"><SearchBox value={f.q} onChange={(v) => set({ ...f, q: v })} placeholder="Search package" /><Select aria-label="Destination" blank="Destination: All" options={me.destinations.map((d) => [d.id, d.name])} value={f.dest} onChange={(e) => set({ ...f, dest: e.target.value })} /><Select aria-label="Category" blank="Category: All" options={me.tags} value={f.cat} onChange={(e) => set({ ...f, cat: e.target.value })} /><Btn kind="primary" icon={Plus} onClick={() => setEdit({ name: '', nights: 2, destination_id: '', category: '', cities: '', price_per_person: '' })}>New package</Btn></div>
        <Load q={q}>{(rows) => { const list = rows.filter((p) => `${p.name} ${p.cities}`.toLowerCase().includes(f.q.toLowerCase()) && (!f.dest || p.destination_id === +f.dest) && (!f.cat || p.category === f.cat)); return list.length ? <div className="grid g3">{list.map((p) => <article key={p.id} className="card pack">{(p.photo || p.destination?.photo) && <img src={p.photo || p.destination.photo} alt="" />}<div className="in"><div><h2>{p.name} <span className="muted small">{nights(p.nights)}</span></h2><span className="muted">{p.cities}</span></div><div className="row between"><span className="accent" style={{ fontSize: 15 }}>{p.price_per_person ? `${inr(p.price_per_person)} / person` : 'Price on request'}</span><span className="row tight"><Btn kind="ghost sm" icon={Pencil} aria-label={`Edit ${p.name}`} onClick={() => setEdit(p)} /><Btn kind="ghost sm" icon={Trash2} aria-label={`Delete ${p.name}`} onClick={() => setDel(p)} />{can('quotes') && <Btn kind="sm" onClick={() => setUse(p)}>Use for trip</Btn>}</span></div></div></article>)}</div> : <Card><Empty title="No package matches">Save any quotation as a package from the pricing step.</Empty></Card>; }}</Load>
        {use && <UsePackage p={use} onClose={() => setUse(null)} nav={nav} />}
        {edit && <FormModal title={edit.id ? 'Edit package' : 'New package'} sub={edit.id ? undefined : 'Tip: a quotation saved as a package brings its hotels and rates along'} initial={edit} onClose={() => setEdit(null)} fields={[{ k: 'name', label: 'Name', req: true }, { k: 'destination_id', label: 'Destination', type: 'select', blank: 'Select', options: me.destinations.map((d) => [d.id, d.name]) }, { k: 'cities', label: 'Cities' }, { k: 'nights', label: 'Nights', type: 'number', min: 0, step: 1, req: true, off: !!edit.id }, { k: 'price_per_person', label: 'Price per person', type: 'number', min: 0 }, { k: 'category', label: 'Category', type: 'select', blank: 'None', options: me.tags }, { k: 'photo', label: 'Photo', type: 'photo' }]} onSave={async (d) => { await api(`masters/packages${d.id ? `/${d.id}` : ''}`, { method: d.id ? 'PUT' : 'POST', body: d }); toast('Package saved'); q.reload(); }} />}
        {del && <Confirm title={`Delete ${del.name}?`} kind="danger" yes="Delete" onClose={() => setDel(null)} onYes={async () => { await api(`masters/packages/${del.id}`, { method: 'DELETE' }); q.reload(); }}>Quotations already made from it are not affected.</Confirm>}</Page>;
}
function UsePackage({ p, onClose, nav }) {
    const t = useApi('trips?stage=new,in_progress,quote_sent&per_page=200');
    const [id, setId] = useState('');
    const [busy, run] = useAction();
    return <Modal title={`Use ${p.name}`} width={480} onClose={onClose} footer={<><Btn onClick={() => nav(`/new-query?package=${p.id}`)}>New guest</Btn><Btn kind="primary" disabled={!id || busy} onClick={() => run(async () => { const x = await api(`trips/${id}/quotes`, { body: { package_id: p.id } }); nav(`/quotes/${x.id}`); })}>Create quote</Btn></>}><div className="field"><span>Trip</span><Combo options={(t.data?.page.data ?? []).map((x) => ({ id: x.id, label: `${x.code} · ${x.customer.name}`, sub: `${x.destination ?? ''} · ${nights(x.nights)}` }))} value={id} onChange={setId} /></div></Modal>;
}

export function Tasks() {
    const { me } = useApp();
    const can = useCan();
    const [sp, setSp] = useSearchParams();
    const view = sp.get('view') ?? 'open';
    const [user, setUser] = useState('');
    const q = useApi(`tasks?${qs({ view, user_id: user })}`);
    const [m, setM] = useState(null);
    const wa = (t) => openWhatsApp(t.trip.customer.phone, me.templates.followup.replaceAll('{name}', t.trip.customer.name).replaceAll('{destination}', t.trip.destination ?? '').replaceAll('{brand}', me.org.name));
    return <Page title="Tasks" sub="Follow-ups and assigned work"><Load q={q}>{(d) => <><div className="row wrap between"><Tabs value={view} onChange={(v) => setSp({ view: v }, { replace: true })} items={[['open', 'All open', d.counts.open], ['overdue', 'Overdue', d.counts.overdue], ['today', 'Today', d.counts.today], ['week', 'Next 7 days', d.counts.week], ['done', 'Completed', d.counts.done]]} /><span className="row">{can('dashboard_all') && <Select aria-label="Team member" blank="Everyone" options={me.users.map((u) => [u.id, u.name])} value={user} onChange={(e) => setUser(e.target.value)} />}<Btn kind="primary" icon={Plus} onClick={() => setM('new')}>New task</Btn></span></div>
        <section className="card flush"><Table rows={d.rows} name="Tasks" empty={<Empty title={view === 'open' ? 'All caught up' : 'Nothing in this list'} />} cols={[{ key: 'due_at', label: 'Due', render: (t) => <span className={!t.done_at && new Date(t.due_at) < new Date() ? 'c-red' : ''}>{ago(t.due_at)}</span> }, { key: 'title', label: 'Task' }, { key: 'trip', label: 'Trip', render: (t) => (t.trip ? <Link className="link" to={`/trips/${t.trip.id}`}>{t.trip.code}</Link> : '—'), value: (t) => t.trip?.code }, { key: 'guest', label: 'Guest', render: (t) => (t.trip ? `${t.trip.customer.name} · ${t.trip.destination ?? ''}` : '—'), value: (t) => t.trip?.customer.name }, { key: 'user', label: 'Assigned to', render: (t) => t.user?.name, value: (t) => t.user?.name }, { key: 'outcome', label: 'Outcome', hidden: view !== 'done' },
            { key: 'a', label: '', sort: false, render: (t) => (t.done_at ? <Badge tone="green">Done</Badge> : <span className="row">{t.trip && <><a className="btn sm icon" aria-label="Call" href={`tel:+91${t.trip.customer.phone}`}><Phone size={14} /></a><Btn kind="sm" icon={MessageCircle} aria-label="WhatsApp" onClick={() => wa(t)} /></>}<Btn kind="sm" icon={Check} onClick={() => setM(t)}>Done</Btn></span>) }]} /></section></>}</Load>
        {m === 'new' && <TaskForm users={can('assign') ? me.users : null} onClose={() => setM(null)} onDone={q.reload} />}{m?.id && <DoneForm task={m} onClose={() => setM(null)} onDone={q.reload} />}</Page>;
}

export function Calls() {
    const { me } = useApp();
    const can = useCan();
    const [add, setAdd] = useState(false);
    const l = useList();
    const q = useApi(`trips?${qs({ ...l.params, channel: 'call' })}`);
    const nav = useNavigate();
    return <Page title="Call Enquiries" sub="Leads received on the phone"><div className="card bar"><SearchBox value={l.f.q} onChange={(v) => l.set({ q: v })} placeholder="Search guest, phone" /><Btn kind="primary" icon={Phone} onClick={() => setAdd(true)}>Quick add call lead</Btn></div><section className="card flush"><Load q={q}>{(d) => <Table server={{ page: d.page, ...l.paging }} onRow={(t) => nav(`/trips/${t.id}`)} cols={[{ key: 'code', label: 'Trip' }, { key: 'guest', label: 'Customer', render: (t) => t.customer.name, value: (t) => t.customer.name }, { key: 'phone', label: 'Mobile', render: (t) => phone(t.customer.phone) }, { key: 'brand', label: 'Brand', render: (t) => t.brand?.name ?? '—' }, { key: 'received_at', label: 'Call time', render: (t) => stamp(t.received_at) }, { key: 'requirement', label: 'Requirement', render: (t) => t.requirement ?? t.destination ?? '—' }, { key: 'user', label: 'Employee', render: (t) => t.user?.name ?? 'Unassigned' }, { key: 'stage', label: 'Stage', render: (t) => <Badge s={t.stage} /> }]} />}</Load></section>
        {add && <FormModal title="Quick add call lead" initial={{ name: '', phone: '', brand_id: '', destination: '', received_at: localNow(), requirement: '', followup_at: '', remarks: '', user_id: '' }} onClose={() => setAdd(false)} fields={[{ k: 'name', label: 'Customer name', req: true }, { k: 'phone', label: 'Mobile number', type: 'tel', req: true }, { k: 'brand_id', label: 'Brand called', type: 'select', blank: 'Select', options: me.brands.map((b) => [b.id, b.name]) }, { k: 'destination', label: 'Destination', type: 'select', blank: 'Select', options: me.destinations.map((x) => x.name) }, { k: 'received_at', label: 'Call date and time', type: 'datetime-local', max: `${iso()}T23:59` }, { k: 'followup_at', label: 'Follow-up', type: 'datetime-local' }, can('assign') && { k: 'user_id', label: 'Employee', type: 'select', blank: 'Assign automatically', options: me.users.filter((u) => u.takes_leads).map((u) => [u.id, u.name]) }, { k: 'requirement', label: 'Requirement', type: 'area' }, { k: 'remarks', label: 'Remarks', type: 'area', rows: 2 }]} onSave={async (d) => { const r = await api('trips', { body: { ...d, source: 'Direct call', channel: 'call' } }); toast(r.duplicate ? `This guest already has ${r.code}. The call was added there.` : `${r.code} created`); q.reload(); }} />}</Page>;
}

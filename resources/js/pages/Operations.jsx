import { AlertCircle, Bed, Bus, ChevronLeft, ChevronRight, Download, LogIn, LogOut, Luggage, Plane, Ticket } from 'lucide-react';
import { useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import { Page } from '../Shell';
import { api, download, qs, useApi } from '../lib/api';
import { BOOKING, addDays, date, inr, iso, label, num, shortDate } from '../lib/format';
import { Badge, BookBadge, Btn, Card, Combo, Empty, Field, FormModal, Input, Load, Modal, SearchBox, Select, Stage, Stat, Table, Tabs, toast, useAction, useCan, useList } from '../ui';

export const TYPE = { hotel: 'Hotel', transport: 'Transport', activity: 'Activity', flight: 'Flight', visa: 'Visa', service: 'Service' };
const ICON = { hotel: Bed, transport: Bus, activity: Ticket, flight: Plane };
const open = (b) => ['pending', 'enquiry_sent', 'on_hold'].includes(b.status);
const actual = (b) => (b.actual_cost === null ? null : b.actual_cost + num(b.extra_cost));

export function BookingTable({ rows, server, hideTrip, onRow }) {
    const cols = [
        { key: 'title', label: 'Service', render: (b) => { const I = ICON[b.type] ?? Ticket; return <span className="row"><I size={14} />{b.title}</span>; } },
        !hideTrip && { key: 'trip', label: 'Trip', render: (b) => <Link className="link" to={`/trips/${b.trip.id}?tab=bookings`}>{b.trip.code}</Link>, value: (b) => b.trip.code },
        !hideTrip && { key: 'guest', label: 'Guest', render: (b) => b.trip.customer.name, value: (b) => b.trip.customer.name },
        { key: 'start_date', label: 'Dates', render: (b) => `${shortDate(b.start_date)}${b.end_date && b.end_date !== b.start_date ? ` to ${shortDate(b.end_date)}` : ''}`, value: (b) => b.start_date },
        { key: 'detail', label: 'Detail', render: (b) => (b.type === 'hotel' ? [`${b.nights ?? 1}N`, `${b.qty} rm`, b.room, b.meal].filter(Boolean).join(' · ') : b.details?.driver_name ? `${b.details.driver_name} · ${b.details.vehicle_no ?? ''}` : b.city ?? '—') },
        { key: 'supplier', label: 'Supplier', render: (b) => b.supplier?.name ?? <span className="c-red">Not selected</span>, value: (b) => b.supplier?.name },
        { key: 'quoted_cost', label: 'Quoted', fmt: 'inr' }, { key: 'actual_cost', label: 'Actual', fmt: 'inr', render: (b) => inr(actual(b)), value: actual },
        { key: 'diff', label: 'Difference', right: true, render: (b) => { const a = actual(b); if (a === null) return '—'; const x = b.quoted_cost - a; return <span className={x < 0 ? 'c-red' : x > 0 ? 'c-green' : 'muted'}>{x > 0 ? '+' : ''}{inr(x)}</span>; } },
        { key: 'confirmation_no', label: 'Confirmation' }, { key: 'status', label: 'Status', render: (b) => <BookBadge s={b.status} /> },
    ].filter(Boolean);
    return <Table plain={!server} rows={rows} server={server} cols={cols} onRow={onRow} empty={<Empty title="No bookings here" />} />;
}

const detailFields = { hotel: [['special', 'Special request']], transport: [['driver_name', 'Driver name'], ['driver_phone', 'Driver phone'], ['vehicle_no', 'Vehicle number'], ['pickup', 'Pick-up point'], ['pickup_time', 'Pick-up time'], ['drop', 'Drop point'], ['drop_time', 'Drop time'], ['route', 'Route']], flight: [['airline', 'Airline'], ['flight_no', 'Flight number'], ['pnr', 'PNR']] };
const suppliersOf = (list, type) => (list ?? []).filter((s) => (type === 'hotel' ? s.type === 'hotel' : type === 'transport' ? s.type === 'cab' : !['hotel', 'cab'].includes(s.type))).map((s) => ({ id: s.id, label: s.name, sub: s.city }));

export function BookingEditor({ booking: b, onClose, onDone }) {
    const sup = useApi('masters/suppliers?all=1');
    const [d, set] = useState({ ...b, details: Array.isArray(b.details) ? {} : { ...b.details }, actual_cost: b.actual_cost ?? '', supplier_id: b.supplier_id ?? '' });
    const [busy, run] = useAction();
    const [file, setFile] = useState(null);
    const put = (k, v) => set((s) => ({ ...s, ...(typeof k === 'object' ? k : { [k]: v }) }));
    const I = (f) => <Input key={f.k} f={f} value={d[f.k]} put={put} />;
    const save = (status) => run(async () => {
        const body = Object.fromEntries(['title', 'supplier_id', 'start_date', 'end_date', 'qty', 'nights', 'room', 'meal', 'actual_cost', 'extra_cost', 'customer_charge', 'status', 'confirmation_no', 'remarks', 'details'].map((k) => [k, d[k] === '' ? null : d[k]]));
        if (status) body.status = status;
        if (body.status === 'cancelled' && b.status !== 'cancelled' && num(body.actual_cost) === num(b.actual_cost)) delete body.actual_cost; // default: no charge retained
        if (b.type !== 'hotel') { delete body.nights; delete body.room; delete body.meal; }
        await api(`bookings/${b.id}`, { method: 'PUT', body });
        if (file) { const f = new FormData(); f.append('file', file); await api(`bookings/${b.id}/file`, { body: f }); }
        toast(status === 'confirmed' ? 'Booking confirmed. The supplier ledger is updated.' : 'Booking saved'); onDone(); onClose();
    });
    const diff = d.actual_cost === '' || d.actual_cost === null ? null : num(b.quoted_cost) - num(d.actual_cost) - num(d.extra_cost);
    return <Modal drawer width={560} title={b.title} sub={`${b.trip?.code ?? ''} · ${b.trip?.customer?.name ?? ''}`} onClose={onClose} footer={<>{b.voucher_no && b.status !== 'cancelled' && <Btn icon={Download} disabled={busy} onClick={() => run(() => download(`bookings/${b.id}/voucher`))}>Voucher</Btn>}<Btn disabled={busy} kind={open(b) ? '' : 'primary'} onClick={() => save()}>Save</Btn>{open(b) && <Btn kind="primary" disabled={busy} onClick={() => save('confirmed')}>Confirm booking</Btn>}</>}>
        <div className="form">{I({ k: 'supplier_id', label: 'Supplier', type: 'combo', full: true, req: true, options: suppliersOf(sup.data, b.type) })}{I({ k: 'start_date', label: b.type === 'hotel' ? 'Check-in' : 'From', type: 'date' })}{I({ k: 'end_date', label: b.type === 'hotel' ? 'Check-out' : 'To', type: 'date', min: d.start_date })}
            {I({ k: 'qty', label: b.type === 'hotel' ? 'Rooms' : 'Quantity', type: 'number', min: 1, step: 1 })}{b.type === 'hotel' && <>{I({ k: 'nights', label: 'Nights', type: 'number', min: 1, step: 1 })}{I({ k: 'room', label: 'Room type' })}{I({ k: 'meal', label: 'Meal plan', type: 'select', blank: '—', options: ['EP', 'CP', 'MAP', 'AP'] })}</>}</div>
        <Card title="Cost" tools={diff !== null && <Badge tone={diff < 0 ? 'red' : 'green'}>{diff === 0 ? 'Same as quoted' : diff > 0 ? `${inr(diff)} saved` : `${inr(-diff)} over quote`}</Badge>}><div className="form"><Field label="Quoted cost" value={num(b.quoted_cost)} disabled />{I({ k: 'actual_cost', label: d.status === 'cancelled' ? 'Supplier cancellation charge' : 'Actual cost', type: 'number', min: 0, req: true })}{I({ k: 'extra_cost', label: 'Extra services cost', type: 'number', min: 0 })}{I({ k: 'customer_charge', label: 'Charge to customer for extras', type: 'number', min: 0, hint: 'Added to the customer receivable' })}</div>
            {b.payable && <p className="muted small" style={{ marginTop: 8 }}>In supplier ledger: {inr(b.payable.amount)}, paid {inr(b.payable.paid)}.</p>}</Card>
        <div className="form">{I({ k: 'status', label: 'Status', type: 'select', options: Object.entries(BOOKING) })}{I({ k: 'confirmation_no', label: 'Confirmation number' })}{(detailFields[b.type] ?? []).map(([k, l]) => <Field key={k} label={l} value={d.details[k]} onChange={(e) => set({ ...d, details: { ...d.details, [k]: e.target.value } })} />)}{I({ k: 'remarks', label: 'Remarks', type: 'area', rows: 2 })}<Field label="Confirmation file" full hint={b.attachment ? undefined : 'Photo or PDF up to 8 MB'}><input type="file" className="input" accept="image/*,application/pdf" onChange={(e) => setFile(e.target.files[0])} />{b.attachment && <a className="link" href={`/api/files/${b.attachment}`} target="_blank" rel="noreferrer">Open current file</a>}</Field></div></Modal>;
}

export function NewBooking({ trip, onClose, onDone }) {
    const sup = useApi('masters/suppliers?all=1');
    return <FormModal title="Add service" sub={`${trip.code} · ${trip.customer.name}`} initial={{ type: 'activity', title: '', supplier_id: '', start_date: trip.start_date ?? '', end_date: '', qty: 1, quoted_cost: 0, customer_charge: '' }} onClose={onClose} fields={(d) => [{ k: 'type', label: 'Type', type: 'select', options: Object.entries(TYPE), on: (v) => ({ type: v, supplier_id: '' }) }, { k: 'title', label: 'Service', req: true }, { k: 'supplier_id', label: 'Supplier', type: 'combo', options: suppliersOf(sup.data, d.type) }, { k: 'qty', label: d.type === 'hotel' ? 'Rooms' : 'Quantity', type: 'number', min: 1, step: 1 }, d.type === 'hotel' && { k: 'nights', label: 'Nights', type: 'number', min: 1, step: 1 }, { k: 'start_date', label: 'From', type: 'date' }, { k: 'end_date', label: 'To', type: 'date', min: d.start_date }, { k: 'quoted_cost', label: 'Expected cost', type: 'number', min: 0 }, { k: 'customer_charge', label: 'Charge to customer', type: 'number', min: 0, hint: 'Leave empty if already in the package' }]} onSave={async (d) => { await api(`trips/${trip.id}/bookings`, { body: Object.fromEntries(Object.entries(d).filter(([, v]) => v !== '')) }); toast('Service added'); onDone(); }} />;
}

export function OpsBoard() {
    const q = useApi('operations');
    const nav = useNavigate();
    const Rows = ({ list, on }) => list.length ? <div className="list">{list.map((b) => <Link key={b.id} to={`/trips/${b.trip_id}?tab=bookings`}><span className="grow"><b>{b.title}</b><br /><span className="muted small">{b.trip.customer.name} · {b.trip.code}{b.details?.driver_name && ` · ${b.details.driver_name}`}</span></span><span className="right"><b>{shortDate(b[on])}</b><br /><BookBadge s={b.status} /></span></Link>)}</div> : <Empty title="Nothing in the next 7 days" />;
    return <Load q={q}>{(d) => <><div className="stats"><Stat icon={Bed} tone="yellow" k="Hotels to confirm" v={d.cards.pending_hotels} to="/bookings?type=hotel" /><Stat icon={Bus} k="Cabs to confirm" v={d.cards.pending_cabs} to="/bookings?type=transport" /><Stat icon={AlertCircle} tone="red" k="Other services" v={d.cards.pending_other} s="to confirm" to="/bookings" /><Stat icon={LogIn} tone="green" k="Check-ins" v={d.cards.checkins} s="next 7 days" to="/calendar" /><Stat icon={LogOut} tone="blue" k="Check-outs" v={d.cards.checkouts} s="next 7 days" to="/calendar" /><Stat icon={Luggage} tone="purple" k="On trip now" v={d.cards.live} to="/trips?stage=on_trip" /></div>
        <section className="card flush"><div className="head"><h2>Trips waiting for bookings</h2></div><Table plain rows={d.new_trips} onRow={(t) => nav(`/trips/${t.id}?tab=bookings`)} empty={<Empty title="Every service is confirmed" />} cols={[{ key: 'code', label: 'Trip', render: (t) => <Link to={`/trips/${t.id}?tab=bookings`}>{t.code}</Link> }, { key: 'guest', label: 'Guest', render: (t) => t.customer.name, value: (t) => t.customer.name }, { key: 'destination', label: 'Destination' }, { key: 'start_date', label: 'Starts', fmt: 'date' }, { key: 'pending_bookings', label: 'To confirm', right: true, render: (t) => `${t.pending_bookings} of ${t.bookings_count}` }, { key: 'stage', label: 'Stage', render: (t) => <Stage s={t.stage} /> }]} /></section>
        <div className="grid g3"><Card title="Upcoming check-ins"><Rows list={d.arrivals} on="start_date" /></Card><Card title="Upcoming check-outs"><Rows list={d.departures} on="end_date" /></Card><Card title="Cabs on the road"><Rows list={d.cabs} on="start_date" /></Card></div></>}</Load>;
}
export const Operations = () => <Page title="Operations Desk" sub="Hotels, cabs and services for confirmed trips"><OpsBoard /></Page>;

export function Bookings() {
    const sp = new URLSearchParams(window.location.search);
    const l = useList({ type: sp.get('type') ?? '', status: sp.get('status') ?? 'pending,enquiry_sent,on_hold', from: '', to: '', supplier_id: '' });
    const q = useApi(`bookings?${qs(l.params)}`);
    const sup = useApi('masters/suppliers?all=1');
    const [edit, setEdit] = useState(null);
    const n = (k) => k.split(',').reduce((a, s) => a + (q.data?.counts[s] ?? 0), 0);
    const T = [['pending,enquiry_sent,on_hold', 'To confirm'], ['confirmed,changed', 'Confirmed'], ['checked_in', 'Checked in'], ['checked_out', 'Checked out'], ['cancelled', 'Cancelled']];
    return <Page title="Bookings" sub="Hotels, cabs, activities, flights and visa"><Tabs value={l.f.status} onChange={(s) => l.set({ status: s })} items={[...T.map(([k, v]) => [k, v, n(k)]), ['', 'All', Object.values(q.data?.counts ?? {}).reduce((a, b) => a + b, 0)]]} />
        <div className="card bar"><SearchBox value={l.f.q} onChange={(v) => l.set({ q: v })} placeholder="Search guest, trip, confirmation no." /><Select aria-label="Type" blank="Type: All" options={Object.entries(TYPE)} value={l.f.type} onChange={(e) => l.set({ type: e.target.value })} /><div style={{ width: 200 }}><Combo placeholder="Supplier: All" options={(sup.data ?? []).map((s) => ({ id: s.id, label: s.name, sub: s.city }))} value={l.f.supplier_id} onChange={(v) => l.set({ supplier_id: v })} /></div><input className="input w" type="date" aria-label="From date" value={l.f.from} onChange={(e) => l.set({ from: e.target.value })} /><input className="input w" type="date" aria-label="To date" value={l.f.to} onChange={(e) => l.set({ to: e.target.value })} /></div>
        <section className="card flush"><Load q={q}>{(d) => <BookingTable server={{ page: d.page, ...l.paging }} onRow={setEdit} />}</Load></section>{edit && <BookingEditor booking={edit} onClose={() => setEdit(null)} onDone={q.reload} />}</Page>;
}

const KIND = { trip: ['Trips', 'purple'], arrival: ['Check-in', 'green'], departure: ['Check-out', 'blue'], cab: ['Cabs', 'orange'], activity: ['Activities', 'yellow'] };
export function Calendar() {
    const [m, setM] = useState(iso().slice(0, 7));
    const [kind, setKind] = useState('');
    const [day, setDay] = useState(null);
    const first = `${m}-01`;
    const start = addDays(first, -((new Date(`${first}T00:00`).getDay() + 6) % 7));
    const days = Array.from({ length: 42 }, (_, i) => addDays(start, i)).filter((d, i, a) => i < 35 || a[35].slice(0, 7) === m);
    const q = useApi(`calendar?${qs({ from: days[0], to: days.at(-1) })}`);
    const move = (n) => { const d = new Date(`${first}T00:00`); d.setMonth(d.getMonth() + n); setM(iso(d).slice(0, 7)); };
    const Ev = ({ e }) => <Link className={`ev t-${KIND[e.kind][1]}`} to={`/trips/${e.trip_id}?tab=bookings`} title={`${e.title} · ${e.sub}`}>{e.title}</Link>;
    return <Page title="Calendar" sub="Trips, check-ins, check-outs, cabs and activities"><section className="card flush"><div className="bar"><Btn icon={ChevronLeft} aria-label="Previous month" onClick={() => move(-1)} /><h2 style={{ minWidth: 130, textAlign: 'center' }}>{new Date(`${first}T00:00`).toLocaleDateString('en-GB', { month: 'long', year: 'numeric' })}</h2><Btn icon={ChevronRight} aria-label="Next month" onClick={() => move(1)} /><Btn onClick={() => setM(iso().slice(0, 7))}>Today</Btn><span className="grow" /><Tabs value={kind} onChange={setKind} items={[['', 'All'], ...Object.entries(KIND).map(([k, v]) => [k, v[0]])]} /></div>
        <Load q={q}>{(all) => <div className="cal">{['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'].map((d) => <div className="dow" key={d}>{d}</div>)}{days.map((d) => { const ev = all.filter((e) => e.date === d && (!kind || e.kind === kind)); return <div key={d} className={`${d.slice(0, 7) !== m ? 'off' : ''} ${d === iso() ? 'today' : ''} ${ev.length ? '' : 'none'}`}><b className="small">{+d.slice(8)}</b>{ev.slice(0, 3).map((e, i) => <Ev key={i} e={e} />)}{ev.length > 3 && <button type="button" className="link small" style={{ textAlign: 'left' }} onClick={() => setDay([d, ev])}>+{ev.length - 3} more</button>}</div>; })}</div>}</Load></section>
        {day && <Modal title={date(day[0])} width={480} onClose={() => setDay(null)}><div className="list">{day[1].map((e, i) => <Link key={i} to={`/trips/${e.trip_id}?tab=bookings`}><span>{e.title}<br /><span className="muted small">{e.sub}</span></span><Badge tone={KIND[e.kind][1]}>{KIND[e.kind][0]}</Badge></Link>)}</div></Modal>}</Page>;
}

export function Amendments() {
    const q = useApi('amendments');
    const can = useCan();
    return <Page title="Changes & Refunds" sub="Amended and cancelled trips"><section className="card flush"><Load q={q}>{(d) => <Table rows={d} name="Changes and refunds" empty={<Empty title="No trip has been changed">Open a confirmed trip and use Amend or cancel.</Empty>} cols={[{ key: 'code', label: 'Trip', render: (a) => <Link to={`/trips/${a.trip.id}?tab=${can('finance') ? 'payments' : 'bookings'}`}>{a.trip.code}</Link>, value: (a) => a.trip.code }, { key: 'guest', label: 'Guest', render: (a) => a.trip.customer.name, value: (a) => a.trip.customer.name }, { key: 'type', label: 'Change', render: (a) => <Badge tone={a.type === 'cancellation' ? 'red' : 'orange'}>{label(a.type)}</Badge> }, { key: 'reason', label: 'Reason' }, { key: 'old_amount', label: 'Earlier', fmt: 'inr' }, { key: 'new_amount', label: 'Now', fmt: 'inr' }, { key: 'refund_due', label: 'Refund due then', fmt: 'inr' }, { key: 'user', label: 'By', render: (a) => a.user?.name ?? '—', value: (a) => a.user?.name }, { key: 'created_at', label: 'Date', fmt: 'date' }]} />}</Load></section></Page>;
}

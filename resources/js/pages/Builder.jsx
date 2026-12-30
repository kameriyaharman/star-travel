import { Bed, Bus, Copy, Download, GripVertical, Link2, Mail, MessageCircle, Pencil, Plus, Save, Sparkles, Ticket, Trash2, Utensils, Zap } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { Link, useNavigate, useParams } from 'react-router-dom';
import { Page } from '../Shell';
import { shareQuote } from '../lib/actions';
import { api, download, useApi } from '../lib/api';
import { inr, nights, num } from '../lib/format';
import { hotelTotal, price } from '../lib/pricing';
import { Area, Badge, Btn, Card, Check, Combo, Confirm, Empty, Field, FormModal, Load, Modal, PhotoField, Select, Tabs, toast, useAction, useApp, useCan } from '../ui';
import { GuestDoc } from './Guest';

const STEPS = [['days', '1. Day-wise itinerary'], ['hotels', '2. Hotels'], ['transport', '3. Transport & activities'], ['others', '4. Flights / visa / others'], ['price', '5. Pricing & markup'], ['share', '6. Preview & share']];
const MEALS = [['EP', 'EP'], ['CP', 'CP'], ['MAP', 'MAP'], ['AP', 'AP']];
const N = ({ label, value, onChange, step = 'any', ...p }) => <input className="input" aria-label={label} type="number" min="0" step={step} value={value ?? ''} onChange={(e) => onChange(e.target.value === '' ? '' : Number(e.target.value))} {...p} />;

export default function Builder() {
    const { id } = useParams();
    const q = useApi(`quotes/${id}`);
    return <Load q={q}>{(d) => <Editor key={id} init={d} reload={q.reload} />}</Load>;
}

function Editor({ init, reload }) {
    const { me } = useApp();
    const can = useCan();
    const nav = useNavigate();
    const { quote, versions } = init;
    const trip = quote.trip;
    const locked = quote.status === 'accepted' || !!trip.converted_at;
    const [step, setStep] = useState('days');
    const [d, setD] = useState(quote.data);
    const [saved, setSaved] = useState({ state: 'saved', extra: init });
    const [busy, run] = useAction();
    const [modal, setModal] = useState(null);
    const lib = useApi(`library?destination=${encodeURIComponent(d.destination ?? '')}`);
    const dirty = useRef(false);
    const live = useRef(d);
    const timer = useRef();
    const put = (o) => { if (locked) return; dirty.current = true; setSaved((s) => ({ ...s, state: 'editing' })); setD((s) => { const n = { ...s, ...(typeof o === 'function' ? o(s) : o) }; live.current = n; return n; }); };

    const save = async () => {
        if (!dirty.current || locked) return true;
        clearTimeout(timer.current);
        dirty.current = false;
        setSaved((s) => ({ ...s, state: 'saving' }));
        try { const r = await api(`quotes/${quote.id}`, { method: 'PUT', body: { data: live.current } }); setSaved({ state: dirty.current ? 'editing' : 'saved', extra: r }); return true; } catch (e) { dirty.current = true; setSaved((s) => ({ ...s, state: 'error' })); toast(e.message, true); return false; }
    };
    useEffect(() => { if (!dirty.current) return undefined; timer.current = setTimeout(save, 1500); return () => clearTimeout(timer.current); }, [d]); // eslint-disable-line
    // Leaving the page must not lose the last edit.
    useEffect(() => { const warn = (e) => { if (dirty.current) { e.preventDefault(); save(); } }; window.addEventListener('beforeunload', warn); return () => { window.removeEventListener('beforeunload', warn); save(); }; }, []); // eslint-disable-line
    const go = async (s) => { if (s === 'share' && !(await save())) return; setStep(s); };
    const p = price(d);
    const ctx = { d, put, lib: lib.data, locked, me, setModal };
    return <Page title={`Itinerary Builder: Q${quote.version}`} crumbs={[[trip.code, `/trips/${trip.id}`]]} sub={`${trip.customer.name} · ${d.destination ?? ''} ${nights(d.nights)}`}
        actions={<><Select aria-label="Version" value={quote.id} onChange={async (e) => { await save(); nav(`/quotes/${e.target.value}`); }} options={versions.map((v) => [v.id, `Q${v.version} · ${v.status}`])} style={{ width: 130 }} />{!locked && <Btn icon={Save} onClick={save} disabled={saved.state === 'saving'}>{{ saved: 'Saved', saving: 'Saving…', editing: 'Save', error: 'Retry save' }[saved.state]}</Btn>}</>}>
        {locked && <div className="note">{quote.status === 'accepted' ? 'This quotation was accepted and is locked.' : 'This trip is confirmed with another quotation, so this one is read only.'} <Link className="link" to={`/trips/${trip.id}`}>Open trip</Link></div>}
        <Tabs items={STEPS} value={step} onChange={go} />
        <fieldset disabled={locked && step !== 'share'} style={{ border: 0, padding: 0, margin: 0, minWidth: 0 }}>
            {step === 'days' && <Days {...ctx} quote={quote} trip={trip} />}
            {step === 'hotels' && <Hotels {...ctx} p={p} />}
            {step === 'transport' && <Transport {...ctx} p={p} />}
            {step === 'others' && <Others {...ctx} p={p} />}
            {step === 'price' && <Pricing {...ctx} p={p} />}
        </fieldset>
        {step === 'share' && <Share {...{ quote, d, put, save, locked, trip, run, busy, setModal, reload }} extra={saved.extra} />}
        {step !== 'share' && <div className="card bar between"><span><span className="muted">Total cost</span> <b>{inr(p.cost)}</b> <span className="muted" style={{ marginLeft: 14 }}>Guest price</span> <b className="accent" style={{ fontSize: 16 }}>{inr(p.selling)}</b></span><span className="row">{step !== 'days' && <Btn onClick={() => go(STEPS[STEPS.findIndex((s) => s[0] === step) - 1][0])}>Back</Btn>}<Btn kind="primary" onClick={() => go(STEPS[STEPS.findIndex((s) => s[0] === step) + 1][0])}>Next</Btn></span></div>}
        {modal === 'package' && <FormModal title="Save as package" width={440} initial={{ name: `${d.destination} ${nights(d.nights)}`, category: '' }} onClose={() => setModal(null)} fields={[{ k: 'name', label: 'Package name', req: true, full: true }, { k: 'category', label: 'Category', type: 'select', blank: 'None', options: me.tags }]} onSave={async (x) => { await save(); await api(`quotes/${quote.id}/package`, { body: x }); toast('Package saved to the library'); }} />}
        {modal === 'convert' && <Confirm title="Confirm this trip?" yes="Confirm trip" onClose={() => setModal(null)} onYes={async () => { if (!(await save())) throw new Error('Save the quotation first.'); await api(`quotes/${quote.id}/convert`, { method: 'POST' }); toast('Trip confirmed. Bookings and receivable are ready.'); nav(`/trips/${trip.id}`); }}>The guest has agreed to {inr(p.selling)}. The quotation will be locked, and bookings and the receivable will be created automatically.</Confirm>}
    </Page>;
}

const blankDay = (city = '') => ({ title: 'New day', description: '', city, photo: '', meals: 'B', transfer: '', activity: '' });

function Days({ d, put, lib, locked, me, quote }) {
    const [edit, setEdit] = useState(null);
    const [drag, setDrag] = useState(null);
    const [over, setOver] = useState(null);
    const [busy, run] = useAction();
    const cities = (d.cities || lib?.cities || d.destination || '').split(',').map((c) => c.trim()).filter(Boolean);
    const [ai, setAi] = useState({ star: 3, cab_type: 'Dzire', stays: {} });
    const [ask, setAsk] = useState(false);
    const days = d.days ?? [];
    const set = (list) => put({ days: list, nights: Math.max(0, list.length - 1) });
    const drop = (i) => {
        setOver(null);
        if (drag?.sight) addSight(drag.sight, i);
        else if (drag?.day !== undefined && drag.day !== i) { const l = [...days]; const [x] = l.splice(drag.day, 1); l.splice(i, 0, x); put({ days: l }); }
        setDrag(null);
    };
    const addSight = (s, i) => put((c) => ({ days: c.days.map((x, j) => (j !== i ? x : { ...x, title: /^(New day|Sightseeing day|Day at leisure|Day \d+)/.test(x.title) || !x.title ? s.name : `${x.title} · ${s.name}`, description: [x.description, s.description].filter(Boolean).join(' '), photo: x.photo || s.photo, city: x.city || s.city })) }));
    const setNights = (n) => { const want = Math.min(60, Math.max(0, n)) + 1; const l = days.slice(0, want); while (l.length < want) l.push(blankDay(days.at(-1)?.city || cities[0])); put({ nights: want - 1, days: l }); };
    const stays = cities.map((c) => ({ city: c, nights: num(ai.stays[c]) })).filter((s) => s.nights > 0);
    const generate = () => run(async () => {
        const r = await api(`quotes/${quote.id}/draft`, { body: { destination: d.destination, nights: d.nights, stays, star: ai.star, cab_type: ai.cab_type, adults: d.adults, children: d.children, start_date: d.start_date || null } });
        // Inclusions start from the preset named after this destination, if there is one.
        const base = !d.inclusions && !d.exclusions && me.presets.find((x) => d.destination && x.name.toLowerCase().includes(d.destination.toLowerCase()));
        put({ ...r, ...(base ? { inclusions: base.inclusions, exclusions: base.exclusions } : {}) }); setAsk(false);
    }, 'Draft ready. Check each day, hotel and rate before sharing.');
    return <div className="grid side-r"><div className="stack">
        <Card title="Basic details (changes only this quotation)"><div className="form" style={{ gridTemplateColumns: 'repeat(auto-fit, minmax(142px, 1fr))' }}><Field label="Destination"><Select value={d.destination} blank="Select" options={[...new Set([...me.destinations.map((x) => x.name), d.destination].filter(Boolean))]} onChange={(e) => put({ destination: e.target.value, cities: me.destinations.find((x) => x.name === e.target.value)?.cities ?? d.cities })} /></Field><Field label="Start" type="date" value={d.start_date} onChange={(e) => put({ start_date: e.target.value })} /><Field label="Nights" type="number" min="0" max="60" value={d.nights} onChange={(e) => setNights(+e.target.value)} /><Field label="Adults" type="number" min="1" value={d.adults} onChange={(e) => put({ adults: +e.target.value })} /><Field label="Children" type="number" min="0" value={d.children} onChange={(e) => put({ children: +e.target.value })} /><Field label="Cities" value={d.cities} onChange={(e) => put({ cities: e.target.value })} /></div></Card>
        {days.map((x, i) => <section key={i} className={`card daycard ${over === i ? 'over' : ''}`} draggable={!locked} onDragStart={() => setDrag({ day: i })} onDragEnd={() => setOver(null)} onDragOver={(e) => { e.preventDefault(); setOver(i); }} onDrop={(e) => { e.preventDefault(); drop(i); }}>
            {x.photo ? <img className="dph" src={x.photo} alt="" /> : <span className="dph" />}<div className="grow"><div className="row between" style={{ alignItems: 'flex-start' }}><h3><span className="dayno">Day {i + 1}</span>{x.title}</h3><span className="row tight muted"><GripVertical size={15} className="handle" aria-hidden="true" /><Btn kind="ghost sm" icon={Pencil} aria-label={`Edit day ${i + 1}`} onClick={() => setEdit(i)} /><Btn kind="ghost sm" icon={Copy} aria-label={`Duplicate day ${i + 1}`} onClick={() => set([...days.slice(0, i + 1), { ...x }, ...days.slice(i + 1)])} /><Btn kind="ghost sm" icon={Trash2} aria-label={`Delete day ${i + 1}`} disabled={days.length === 1} onClick={() => set(days.filter((_, j) => j !== i))} /></span></div>
                <p style={{ margin: '4px 0 8px' }}>{x.description || <span className="muted">Add a description for the guest.</span>}</p><div className="tags">{x.transfer && <Badge tone="blue"><Bus size={11} />{x.transfer}</Badge>}{x.activity && <Badge tone="purple"><Ticket size={11} />{x.activity}</Badge>}{x.city && <Badge tone="green"><Bed size={11} />{x.city}</Badge>}{x.meals && <Badge><Utensils size={11} />{x.meals}</Badge>}</div></div></section>)}
        <div className="row"><Btn icon={Plus} onClick={() => { set([...days, blankDay(days.at(-1)?.city)]); setEdit(days.length); }}>Add day</Btn><Btn icon={Copy} onClick={() => set([...days, { ...(days.at(-1) ?? blankDay()) }])}>Next day (copy)</Btn></div></div>
        <div className="stack"><Card title="Itinerary draft"><p className="muted" style={{ marginBottom: 10 }}>Builds all {num(d.nights) + 1} days with sightseeing, hotels and cab from your own rate master.</p>{cities.length > 1 && <><h3>Nights per city</h3><div className="form" style={{ gridTemplateColumns: 'repeat(3, minmax(0, 1fr))', margin: '6px 0 10px' }}>{cities.map((c) => <Field key={c} label={c} type="number" min="0" value={ai.stays[c] ?? ''} onChange={(e) => setAi({ ...ai, stays: { ...ai.stays, [c]: e.target.value } })} />)}</div></>}
            <div className="form" style={{ gridTemplateColumns: '1fr 1fr', marginBottom: 10 }}><Field label="Hotel star"><Select value={ai.star} options={[2, 3, 4, 5].map((s) => [s, `${s} star`])} onChange={(e) => setAi({ ...ai, star: +e.target.value })} /></Field><Field label="Cab"><Select value={ai.cab_type} options={me.cab_types} onChange={(e) => setAi({ ...ai, cab_type: e.target.value })} /></Field></div>
            <Btn kind="primary" icon={Sparkles} disabled={busy || !d.destination} onClick={() => (d.hotels?.length || days.some((x) => x.description) ? setAsk(true) : generate())}>{busy ? 'Preparing…' : 'Generate day-wise plan'}</Btn></Card>
            <Card title={`Sightseeing library: ${d.destination ?? ''}`}>{lib?.sightseeings?.length ? <div className="list">{lib.sightseeings.map((s) => <div key={s.id} draggable={!locked} onDragStart={() => setDrag({ sight: s })}><span className="row grow">{s.photo && <img className="thumb" src={s.photo} alt="" />}<span><b>{s.name}</b><br /><span className="muted small">{s.city} · {s.duration}</span></span></span><select className="input" aria-label={`Add ${s.name} to a day`} style={{ width: 84 }} value="" onChange={(e) => addSight(s, +e.target.value)}><option value="">+ Add</option>{days.map((_, i) => <option key={i} value={i}>Day {i + 1}</option>)}</select></div>)}</div> : <Empty title="No sightseeing saved">Add places under Masters, Destinations.</Empty>}<p className="muted small" style={{ marginTop: 8 }}>Drag a place onto any day. Its text and photo are filled in.</p></Card></div>
        {ask && <Confirm title="Replace the current plan?" yes="Replace" onClose={() => setAsk(false)} onYes={generate}>The new draft replaces the days, hotels and transport already in this quotation.</Confirm>}
        {edit !== null && days[edit] && <DayForm day={days[edit]} n={edit + 1} cities={cities} onClose={() => setEdit(null)} onSave={(x) => put({ days: days.map((o, j) => (j === edit ? x : o)) })} />}</div>;
}
function DayForm({ day, n, cities, onClose, onSave }) {
    const [x, set] = useState(day);
    const f = (k) => ({ value: x[k], onChange: (e) => set({ ...x, [k]: e.target.value }) });
    const meals = (x.meals || '').split(',').map((m) => m.trim()).filter(Boolean);
    return <Modal title={`Day ${n}`} onClose={onClose} footer={<><Btn onClick={onClose}>Cancel</Btn><Btn kind="primary" onClick={() => { onSave(x); onClose(); }}>Save day</Btn></>}><div className="form"><Field label="Title" full {...f('title')} /><Field label="Description for the guest" full><Area rows={4} {...f('description')} /></Field><Field label="Night stay city"><Combo free options={cities.map((c) => ({ id: c, label: c }))} value={x.city} onChange={(v) => set({ ...x, city: v })} /></Field><Field label="Transfer / cab" {...f('transfer')} /><Field label="Activity" {...f('activity')} />
        <div className="field"><span>Meals</span><div className="row" style={{ minHeight: 34 }}>{[['B', 'Breakfast'], ['L', 'Lunch'], ['D', 'Dinner']].map(([k, l]) => <Check key={k} label={l} checked={meals.includes(k)} onChange={(on) => set({ ...x, meals: ['B', 'L', 'D'].filter((m) => (m === k ? on : meals.includes(m))).join(', ') })} />)}</div></div><div className="full"><PhotoField value={x.photo} onChange={(v) => set({ ...x, photo: v })} /></div></div></Modal>;
}

const Grid = ({ head, children, foot }) => <div className="tbl frozen"><table className="edit"><thead><tr>{head.map((h, i) => <th key={i}>{h}</th>)}</tr></thead><tbody>{children}</tbody>{foot && <tfoot><tr><td colSpan={head.length - 2}>{foot[0]}</td><td colSpan={2} className="num">{foot[1]}</td></tr></tfoot>}</table></div>;

function Hotels({ d, put, lib, p }) {
    const [busy, run] = useAction();
    const rows = d.hotels ?? [];
    const hotels = lib?.hotels ?? [];
    const used = rows.reduce((a, h) => a + num(h.nights), 0);
    const set = (i, o) => put({ hotels: rows.map((h, j) => (i === j ? { ...h, ...o } : h)) });
    const fresh = (o = {}) => { const last = rows.at(-1); return { city: '', hotel_id: '', hotel: '', star: 3, room: 'Deluxe', meal: 'CP', from_night: last ? num(last.from_night) + num(last.nights) : 1, nights: 1, rooms: Math.max(1, Math.ceil(num(d.adults) / 2)), double: 0, aweb_qty: 0, aweb: 0, cweb_qty: 0, cweb: 0, cwoeb_qty: 0, cwoeb: 0, special: '', special_cost: 0, ...o }; };
    const get = (list = rows) => d.start_date ? run(async () => { const r = await api('prices', { body: { start_date: d.start_date, hotels: list } }); put({ hotels: r }); const miss = r.filter((h) => h.rate_note).length; toast(miss ? `${miss} hotel ${miss === 1 ? 'row has' : 'rows have'} no rate for these dates. Enter it by hand.` : 'Rates filled from the rate master', !!miss); }) : toast('Set the start date first. Rates depend on the season.', true);
    const pick = (i, id) => { const h = hotels.find((x) => x.id === id); if (!h) { set(i, { hotel_id: '', hotel: '' }); return; } const list = rows.map((r, j) => (i === j ? { ...r, hotel_id: h.id, hotel: h.name, star: h.star, city: h.city } : r)); put({ hotels: list }); if (d.start_date) get(list); };
    const upgrade = () => { const list = rows.map((r) => { const h = hotels.filter((x) => x.city === r.city && x.star > num(r.star)).sort((a, b) => a.star - b.star)[0]; return h ? { ...r, hotel_id: h.id, hotel: h.name, star: h.star } : r; }); if (list.every((r, i) => r.hotel_id === rows[i].hotel_id)) { toast('No higher star hotel is saved for these cities.', true); return; } put({ hotels: list }); get(list); };
    return <Card title="Hotels (night-wise)" tools={used !== num(d.nights) && rows.length > 0 && <Badge tone="yellow">{used} of {d.nights} nights covered</Badge>}>
        {rows.length ? <Grid head={['Night', 'Hotel', 'Room', 'Meal', 'Nights', 'Rooms', 'Double / night', 'Extra adult', 'Child with bed', 'Child no bed', 'Total', '']} foot={['Hotels total', inr(p.part.hotels)]}>{rows.map((h, i) => <tr key={i}><td><N label="From night" step="1" value={h.from_night} onChange={(v) => set(i, { from_night: v })} style={{ minWidth: 48, width: 48 }} /></td><td style={{ minWidth: 165 }}><Combo options={hotels.map((x) => ({ id: x.id, label: x.name, sub: `${x.city} · ${x.star}★` }))} value={h.hotel_id} onChange={(v) => pick(i, v)} placeholder="Select hotel" />{h.rate_note ? <span className="c-red small">{h.rate_note}</span> : <span className="muted small">{h.city}{h.star ? ` · ${h.star}★` : ''}{h.special && ` · ${h.special}`}</span>}</td>
            <td style={{ minWidth: 96 }}><Combo free options={[...new Set((hotels.find((x) => x.id === h.hotel_id)?.rates ?? []).map((r) => r.room))].map((r) => ({ id: r, label: r }))} value={h.room} onChange={(v) => set(i, { room: v })} /></td><td><Select aria-label="Meal plan" options={MEALS} value={h.meal} onChange={(e) => set(i, { meal: e.target.value })} style={{ width: 72, minWidth: 72, paddingRight: 20 }} /></td><td><N label="Nights" step="1" value={h.nights} onChange={(v) => set(i, { nights: v })} style={{ minWidth: 52, width: 52 }} /></td><td><N label="Rooms" step="1" value={h.rooms} onChange={(v) => set(i, { rooms: v })} style={{ minWidth: 52, width: 52 }} /></td><td><N label="Double rate" value={h.double} onChange={(v) => set(i, { double: v })} style={{ minWidth: 78, width: 78 }} /></td>
            {[['aweb', 'Extra adult'], ['cweb', 'Child with bed'], ['cwoeb', 'Child without bed']].map(([k, l]) => <td key={k}><span className="row tight"><N label={`${l} count`} step="1" value={h[`${k}_qty`]} onChange={(v) => set(i, { [`${k}_qty`]: v })} style={{ minWidth: 40, width: 40 }} />×<N label={`${l} rate`} value={h[k]} onChange={(v) => set(i, { [k]: v })} style={{ minWidth: 62, width: 62 }} /></span></td>)}<td className="num bold">{inr(hotelTotal(h))}</td><td><Btn kind="ghost sm" icon={Trash2} aria-label="Remove hotel" onClick={() => put({ hotels: rows.filter((_, j) => j !== i) })} /></td></tr>)}</Grid> : <Empty title="No hotels added">Add the first night, then use Next night.</Empty>}
        {rows.length > 0 && <details style={{ marginTop: 10 }}><summary className="link">Special service (cake, decoration, houseboat)</summary>{rows.map((h, i) => <div className="row" key={i} style={{ marginTop: 8 }}><span style={{ width: 150 }} className="ellip">{h.hotel || `Row ${i + 1}`}</span><input className="input" aria-label="Special service" placeholder="Service" value={h.special ?? ''} onChange={(e) => set(i, { special: e.target.value })} /><N label="Service cost" value={h.special_cost} onChange={(v) => set(i, { special_cost: v })} style={{ width: 120 }} /></div>)}</details>}
        <div className="row wrap" style={{ marginTop: 12 }}><Btn kind="primary" icon={Zap} disabled={busy || !rows.length} onClick={() => get()}>Get prices</Btn><Btn icon={Plus} onClick={() => put({ hotels: [...rows, fresh()] })}>{rows.length ? 'Next night' : 'Add hotel'}</Btn>{rows.length > 0 && <><Btn icon={Copy} onClick={() => put({ hotels: [...rows, { ...rows.at(-1), from_night: num(rows.at(-1).from_night) + num(rows.at(-1).nights) }] })}>Duplicate</Btn><Btn disabled={busy} onClick={upgrade}>Try higher star hotels</Btn></>}</div></Card>;
}

function Transport({ d, put, lib, p, me }) {
    const t = d.transport ?? [];
    const a = d.activities ?? [];
    const [same, setSame] = useState(true);
    const setT = (i, o) => put({ transport: t.map((x, j) => (i === j ? { ...x, ...o } : o.cab_type && same ? { ...x, cab_type: o.cab_type } : x)) });
    const setA = (i, o) => put({ activities: a.map((x, j) => (i === j ? { ...x, ...o } : x)) });
    const dayOpts = (d.days ?? []).map((_, i) => [i + 1, `Day ${i + 1}`]);
    const rates = lib?.transport ?? [];
    return <div className="stack"><Card title="Transport (day-wise)" tools={<Check label="Same cab type for all days" checked={same} onChange={setSame} />}>
        {t.length ? <Grid head={['Day', 'Rate / route', 'Service', 'Cab', 'Qty', 'Cost', '']} foot={['Transport total', inr(p.part.transport)]}>{t.map((x, i) => <tr key={i}><td><Select aria-label="Day" options={dayOpts} value={x.day} onChange={(e) => setT(i, { day: +e.target.value })} style={{ width: 90 }} /></td><td style={{ minWidth: 200 }}><Combo placeholder="Pick a rate" options={rates.filter((r) => !same || i === 0 || r.cab_type === t[0].cab_type).map((r) => ({ id: r.id, label: r.route, sub: `${r.cab_type} · up to ${r.capacity} · ${inr(r.price)}` }))} value={x.rate_id} onChange={(v, o) => { const r = rates.find((z) => z.id === v); setT(i, r ? { rate_id: r.id, service: x.service || r.route, cab_type: r.cab_type, cost: r.price } : { rate_id: '' }); }} /></td><td style={{ minWidth: 190 }}><input className="input" aria-label="Service" value={x.service ?? ''} onChange={(e) => setT(i, { service: e.target.value })} /></td><td style={{ minWidth: 130 }}><Select aria-label="Cab type" options={[...new Set([...me.cab_types, x.cab_type].filter(Boolean))]} value={x.cab_type} onChange={(e) => setT(i, { cab_type: e.target.value })} /></td><td><N label="Quantity" step="1" value={x.qty} onChange={(v) => setT(i, { qty: v })} /></td><td><N label="Cost" value={x.cost} onChange={(v) => setT(i, { cost: v })} style={{ minWidth: 96 }} /></td><td><Btn kind="ghost sm" icon={Trash2} aria-label="Remove cab" onClick={() => put({ transport: t.filter((_, j) => j !== i) })} /></td></tr>)}</Grid> : <Empty title="No transport added" />}
        <div className="row wrap" style={{ marginTop: 12 }}><Btn icon={Plus} onClick={() => put({ transport: [...t, { day: Math.min(t.length + 1, dayOpts.length || 1), service: d.days?.[t.length]?.title ?? '', cab_type: t[0]?.cab_type ?? me.cab_types[0], qty: 1, cost: 0 }] })}>Add cab</Btn>{!t.length && <Btn onClick={() => put({ transport: (d.days ?? []).map((x, i) => ({ day: i + 1, service: x.title, cab_type: me.cab_types[0], qty: 1, cost: 0 })) })}>One cab for every day</Btn>}</div></Card>
        <Card title="Activities">{a.length ? <Grid head={['Day', 'Activity', 'Unit', 'Qty', 'Rate', 'Cost', '']} foot={['Activities total', inr(p.part.activities)]}>{a.map((x, i) => <tr key={i}><td><Select aria-label="Day" options={dayOpts} value={x.day} onChange={(e) => setA(i, { day: +e.target.value })} style={{ width: 90 }} /></td><td style={{ minWidth: 220 }}><Combo free options={(lib?.activities ?? []).map((r) => ({ id: r.name, label: r.name, sub: `${r.unit} · ${inr(r.price)}` }))} value={x.name} onChange={(v, o) => { const r = o && lib.activities.find((z) => z.name === v); setA(i, r ? { name: r.name, unit: r.unit, price: r.price, supplier_id: r.supplier_id, qty: r.unit === 'Per person' ? num(d.adults) + num(d.children) : 1 } : { name: v }); }} /></td><td className="muted">{x.unit}</td><td><N label="Quantity" step="1" value={x.qty} onChange={(v) => setA(i, { qty: v })} /></td><td><N label="Rate" value={x.price} onChange={(v) => setA(i, { price: v })} /></td><td className="num bold">{inr(num(x.price) * num(x.qty))}</td><td><Btn kind="ghost sm" icon={Trash2} aria-label="Remove activity" onClick={() => put({ activities: a.filter((_, j) => j !== i) })} /></td></tr>)}</Grid> : <Empty title="No activities added" />}<div style={{ marginTop: 12 }}><Btn icon={Plus} onClick={() => put({ activities: [...a, { day: 1, name: '', unit: 'Per person', qty: 1, price: 0, supplier_id: null }] })}>Add activity</Btn></div></Card></div>;
}

function Others({ d, put, p }) {
    const o = d.others ?? [];
    const set = (i, x) => put({ others: o.map((y, j) => (i === j ? { ...y, ...x } : y)) });
    return <Card title="Flights, visa and other services">{o.length ? <Grid head={['Type', 'Description for the guest', 'Cost', '']} foot={['Others total', inr(p.part.others)]}>{o.map((x, i) => <tr key={i}><td><Select aria-label="Type" options={[['flight', 'Flight'], ['visa', 'Visa'], ['service', 'Other service']]} value={x.type} onChange={(e) => set(i, { type: e.target.value })} style={{ width: 130 }} /></td><td style={{ minWidth: 260 }}><input className="input" aria-label="Description" value={x.name ?? ''} onChange={(e) => set(i, { name: e.target.value })} /></td><td><N label="Cost" value={x.cost} onChange={(v) => set(i, { cost: v })} style={{ minWidth: 110 }} /></td><td><Btn kind="ghost sm" icon={Trash2} aria-label="Remove" onClick={() => put({ others: o.filter((_, j) => j !== i) })} /></td></tr>)}</Grid> : <Empty title="Nothing added">Flights and visa stay out of the price unless you add them here.</Empty>}<div className="row wrap" style={{ marginTop: 12 }}>{[['flight', 'Flight'], ['visa', 'Visa'], ['service', 'Other service']].map(([k, l]) => <Btn key={k} icon={Plus} onClick={() => put({ others: [...o, { type: k, name: k === 'service' ? '' : l, cost: 0 }] })}>{l}</Btn>)}</div></Card>;
}

function Pricing({ d, put, p, me, setModal }) {
    const x = d.pricing ?? {};
    const set = (o) => put({ pricing: { ...x, ...o } });
    const f = (k) => ({ value: x[k] ?? '', onChange: (e) => set({ [k]: e.target.value }) });
    const min = num(me.org.min_markup);
    const L = ({ k, v, big }) => <div><span className={big ? 'bold' : ''}>{k}</span><b className={`num ${big ? 'big accent' : ''}`}>{v}</b></div>;
    const pct = x.markup_type !== 'amount';
    return <div className="grid g3"><Card title="Price calculation"><div className="sum"><L k="Hotels" v={inr(p.part.hotels)} /><L k="Transport" v={inr(p.part.transport)} /><L k="Activities" v={inr(p.part.activities)} /><L k="Flights / visa / others" v={p.part.others ? inr(p.part.others) : 'Not included'} /><L k="Total cost" v={inr(p.cost)} big /><L k={pct && x.strategy !== 'component' ? `Markup ${num(x.markup_value)}%` : 'Markup'} v={inr(p.markup)} />{p.discount > 0 && <L k="Discount" v={`−${inr(p.discount)}`} />}<L k="Cost + markup" v={inr(p.net)} /><L k={`GST ${num(x.gst)}% (on ${x.tax_on === 'markup' ? 'markup' : 'cost + markup'})`} v={inr(p.tax)} /><L k="Before rounding" v={inr(p.before)} /><L k={`Final price${num(x.rounding) > 1 ? ` (rounded to ₹${x.rounding})` : ''}`} v={inr(p.selling)} big /></div>
        <p className={`small ${p.markupPercent < min ? 'c-red' : 'muted'}`} style={{ marginTop: 8 }}>Profit on this quote: {inr(p.profit)} ({p.selling ? ((p.profit / p.selling) * 100).toFixed(1) : 0}% of price). {p.markupPercent < min ? `Markup is below the ${min}% minimum, so a manager must send it.` : `Meets the ${min}% minimum markup.`}</p></Card>
        <Card title="Pricing strategy"><div className="form" style={{ gridTemplateColumns: '1fr 1fr' }}><Field label="Strategy"><Select options={[['overall', 'Overall'], ['person', 'Per person'], ['component', 'Per component']]} {...f('strategy')} /></Field><Field label="Markup type"><Select options={[['percent', 'Percent (%)'], ['amount', 'Amount (₹)']]} {...f('markup_type')} /></Field>
            {x.strategy === 'component' ? [['hotels', 'Hotels'], ['transport', 'Transport'], ['activities', 'Activities'], ['others', 'Others']].map(([k, l]) => <Field key={k} label={`${l} markup ${pct ? '%' : '₹'}`} type="number" min="0" value={x.component?.[k]} onChange={(e) => set({ component: { ...(Array.isArray(x.component) ? {} : x.component), [k]: e.target.value } })} />) : <Field label={`Markup ${pct ? '%' : x.strategy === 'person' ? '₹ per person' : '₹'}`} type="number" min="0" {...f('markup_value')} />}
            <Field label="Discount ₹" type="number" min="0" {...f('discount')} /><Field label="Tax on"><Select options={[['total', 'Cost + markup'], ['markup', 'Markup only']]} {...f('tax_on')} /></Field><Field label="GST %" type="number" min="0" max="28" {...f('gst')} /><Field label="Rounding"><Select options={[1, 5, 10, 50, 100, 500].map((r) => [r, `₹${r}`])} {...f('rounding')} /></Field><Field label="FOC persons" type="number" min="0" value={d.foc} onChange={(e) => put({ foc: +e.target.value })} />
            <div className="full"><Check label={`Show per person price (${inr(p.selling / p.pax)} approx.)`} checked={x.show_per_person} onChange={(v) => set({ show_per_person: v })} /></div><Field label="Remarks for guest" full><Area {...f('remarks')} /></Field><Field label="Internal comments (never shown to guest)" full><Area {...f('internal')} /></Field></div></Card>
        <Card title="Inclusions / exclusions"><div className="stack"><Select aria-label="Load preset" blank="Load preset" options={me.presets.map((s) => s.name)} value="" onChange={(e) => { const s = me.presets.find((y) => y.name === e.target.value); s && put({ inclusions: s.inclusions, exclusions: s.exclusions }); }} /><Field label="Inclusions (one per line)"><Area rows={7} value={d.inclusions} onChange={(e) => put({ inclusions: e.target.value })} /></Field><Field label="Exclusions (one per line)"><Area rows={6} value={d.exclusions} onChange={(e) => put({ exclusions: e.target.value })} /></Field><Btn onClick={() => setModal('package')}>Save this plan as a package</Btn></div></Card></div>;
}

const OPTS = [['prices', 'Show prices'], ['branding', 'Star Travels branding (off for B2B agent)'], ['days', 'Day-wise itinerary'], ['photos', 'Photos'], ['inclusions', 'Inclusions / exclusions'], ['terms', 'T&C and bank details']];
function Share({ quote, d, put, save, locked, trip, extra, run, busy, setModal, reload }) {
    const [doc, setDoc] = useState(null);
    const [mail, setMail] = useState(null);
    const load = () => api(`quotes/${quote.id}/preview`).then(setDoc).catch((e) => toast(e.message, true));
    useEffect(() => { load(); }, []); // eslint-disable-line
    const opt = async (k, v) => { put({ options: { ...d.options, [k]: v } }); setTimeout(async () => { if (await save()) load(); }, 0); };
    const send = (via) => run(async () => { if (!(await save())) return; await shareQuote(quote, via, extra.whatsapp, trip.customer.phone); reload(); });
    return <div className="grid side-r"><section className="card">{doc ? <GuestDoc q={doc} /> : <div className="load" />}</section><div className="stack stick">
        <Card title="Share with guest"><div className="stack tight" style={{ gap: 8 }}><Btn kind="wa block" icon={MessageCircle} disabled={busy} onClick={() => send('whatsapp')}>WhatsApp with web link</Btn><Btn className="block" icon={Mail} onClick={() => setMail({ to: trip.customer.email ?? '', subject: extra.email.subject, body: extra.email.body })}>Email with PDF</Btn><Btn className="block" icon={Download} disabled={busy} onClick={() => run(() => download(`quotes/${quote.id}/pdf`))}>PDF</Btn><Btn className="block" icon={Link2} disabled={busy} onClick={() => send('link')}>Copy web link</Btn>{!locked && <Btn kind="primary block" onClick={() => setModal('convert')}>Guest confirmed: convert to trip</Btn>}</div></Card>
        {!locked && <Card title="PDF and web options"><div className="stack tight" style={{ gap: 8 }}>{OPTS.map(([k, l]) => <Check key={k} label={l} checked={d.options?.[k] ?? true} onChange={(v) => opt(k, v)} />)}</div></Card>}
        <Card title="WhatsApp message"><p className="pre" style={{ background: '#d9fdd3', borderRadius: 8, padding: 10 }}>{extra.whatsapp}</p><p className="muted small" style={{ marginTop: 8 }}>{quote.views ? `Guest opened this quote ${quote.views} times.` : 'You will be told when the guest opens the link. They can accept the quote there.'}</p></Card></div>
        {mail && <FormModal title="Email quotation" sub="The PDF is attached" initial={mail} saveLabel="Send email" onClose={() => setMail(null)} fields={[{ k: 'to', label: 'To', type: 'email', req: true, full: true }, { k: 'subject', label: 'Subject', full: true }, { k: 'body', label: 'Message', type: 'area', rows: 9 }]} onSave={async (m) => { await save(); await shareQuote(quote, 'email', '', '', m); reload(); }} />}</div>;
}

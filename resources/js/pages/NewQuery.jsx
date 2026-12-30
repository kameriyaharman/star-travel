import { AlertTriangle, Upload } from 'lucide-react';
import { useEffect, useState } from 'react';
import { Link, useNavigate, useSearchParams } from 'react-router-dom';
import { Page } from '../Shell';
import { api, useApi } from '../lib/api';
import { date, localNow, nights } from '../lib/format';
import { Btn, Card, Check, Input, Stage, toast, useApp, useCan, useDebounced } from '../ui';

const opt = (l) => l.map((x) => ({ id: x, label: x }));
export const tripFields = (me, d) => {
    const dest = me.destinations.find((x) => x.name === d.destination);
    return [
        { k: 'destination', label: 'Destination', type: 'combo', free: true, options: opt(me.destinations.map((x) => x.name)), pick: (v, o) => { const m = me.destinations.find((x) => x.name === v); return { destination: v, ...(o && m ? { cities: m.cities } : {}) }; } },
        { k: 'cities', label: 'Cities', hint: dest?.cities ? `Suggested: ${dest.cities}` : undefined }, { k: 'start_date', label: 'Start date', type: 'date' }, { k: 'nights', label: 'No. of nights', type: 'number', min: 0, step: 1 },
        { k: 'adults', label: 'Adults', type: 'number', min: 1, step: 1 }, { k: 'children', label: 'Children', type: 'number', min: 0, step: 1 }, Number(d.children) > 0 && { k: 'child_ages', label: 'Child ages', ph: '8, 11' }, { k: 'foc', label: 'FOC', type: 'number', min: 0, step: 1 },
        { k: 'budget', label: 'Budget (optional)', ph: '80,000 to 90,000' }, { k: 'hotel_category', label: 'Hotel category', type: 'select', blank: 'Any', options: ['2 star', '3 star', '4 star', '5 star', 'Homestay'] }, { k: 'rooms', label: 'Rooms', type: 'number', min: 1, step: 1 }, { k: 'meal_plan', label: 'Meal plan', type: 'select', blank: 'Any', options: [['EP', 'EP: room only'], ['CP', 'CP: breakfast'], ['MAP', 'MAP: breakfast + dinner'], ['AP', 'AP: all meals']] },
        { k: 'vehicle', label: 'Vehicle preference', type: 'select', blank: 'Any', options: me.cab_types }, { k: 'tags', label: 'Tags', type: 'chips', options: me.tags }, { k: 'requirement', label: 'Requirement', type: 'area' },
    ].filter(Boolean);
};
export const guestFields = [{ k: 'salutation', label: 'Salutation', type: 'select', blank: '—', options: ['Mr.', 'Mrs.', 'Ms.', 'Dr.', 'Shri', 'Smt.'] }, { k: 'name', label: 'Guest name', req: true }, { k: 'phone', label: 'Phone', type: 'tel', req: true }, { k: 'alt_phone', label: 'Alternate phone', type: 'tel' }, { k: 'email', label: 'Email', type: 'email' }, { k: 'city', label: 'Guest city' }];

/** Shows who a phone number belongs to and which trip is already open. */
export function PhoneCheck({ phone, force, setForce, onUse }) {
    const p = useDebounced(phone);
    const q = useApi(p?.replace(/\D/g, '').length >= 10 ? `check-phone?phone=${encodeURIComponent(p)}` : null);
    const c = p && q.data?.customer;
    useEffect(() => { if (c && onUse) onUse(c); }, [c?.id]); // eslint-disable-line
    const open = c && q.data.trips.find((t) => ['new', 'in_progress', 'quote_sent', 'converted', 'on_trip'].includes(t.stage));
    if (!c) return <p className="muted">Enter the phone number. If this guest enquired before, their trips appear here.</p>;
    return <div className="stack"><div className="note row"><AlertTriangle size={16} color="#c75f00" /><b>Phone matches an existing guest: {c.name}</b></div><div className="list">{q.data.trips.map((t) => <div key={t.id}><span><Link className="link" to={`/trips/${t.id}`}>{t.code}</Link> · {t.destination} {nights(t.nights)}<br /><span className="muted small">{t.brand?.name ?? t.source} · {t.user?.name ?? 'Unassigned'} · {date(t.start_date)}</span></span><Stage s={t.stage} /></div>)}</div>
        {open ? <><p>{open.code} is still open with {open.user?.name ?? 'nobody yet'}. This enquiry will be added to it, so two people do not call the same guest.</p><Check label="This is a separate new trip" checked={force} onChange={setForce} /></> : <p className="muted">No open trip. A new one will be created with the full history linked.</p>}</div>;
}

export default function NewQuery() {
    const { me } = useApp();
    const can = useCan();
    const nav = useNavigate();
    const [sp] = useSearchParams();
    const [d, set] = useState({ source: 'Website', segment: 'b2c', brand_id: me.brands.length === 1 ? me.brands[0].id : '', nights: 2, adults: 2, children: 0, foc: 0, rooms: 1, tags: [], phone: sp.get('phone') ?? '', name: sp.get('name') ?? '', user_id: '' });
    const [err, setErr] = useState({});
    const [busy, setBusy] = useState(false);
    const [force, setForce] = useState(false);
    const agents = useApi(d.segment === 'b2b' ? 'masters/agents?all=1' : null);
    const put = (k, v) => set((s) => ({ ...s, ...(typeof k === 'object' ? k : { [k]: v }) }));
    const save = async (next) => {
        setBusy(true); setErr({});
        try {
            const r = await api('trips', { body: { ...d, channel: { 'Direct call': 'call', WhatsApp: 'whatsapp' }[d.source] ?? 'manual', force_new: force } });
            toast(r.duplicate ? `Added to ${r.code}, which is already open${r.owner ? ` with ${r.owner}` : ''}` : `${r.code} created${r.owner ? ` and assigned to ${r.owner}` : ', waiting in the lead queue'}`);
            if (!r.mine) nav('/trips');
            else if (next && !r.duplicate) { const q = await api(`trips/${r.id}/quotes`, { method: 'POST', body: sp.get('package') ? { package_id: sp.get('package') } : {} }); nav(`/quotes/${q.id}`); } else nav(`/trips/${r.id}`);
        } catch (e) { setErr(e.fields ?? {}); toast(e.message, true); setBusy(false); }
    };
    const F = (list) => <div className="form">{list.map((f) => <Input key={f.k} f={f} value={d[f.k]} put={put} error={err[f.k]} />)}</div>;
    return <Page title="New Query" sub="Create trip" crumbs={[['Leads & Trips', '/trips']]}><div className="grid side-r"><form className="stack" onSubmit={(e) => { e.preventDefault(); save(false); }}>
        <Card title="Guest">{F(guestFields)}</Card>
        <Card title="Source">{F([{ k: 'source', label: 'Query source', type: 'select', options: me.sources, req: true }, { k: 'brand_id', label: 'Brand', type: 'select', blank: 'Select brand', options: me.brands.filter((b) => b.active).map((b) => [b.id, b.name]) }, { k: 'segment', label: 'Customer type', type: 'select', options: [['b2c', 'B2C: direct customer'], ['b2b', 'B2B: travel agent']] }, ...(d.segment === 'b2b' ? [{ k: 'agent_id', label: 'Travel agent', type: 'combo', options: (agents.data ?? []).map((a) => ({ id: a.id, label: a.agency_name, sub: a.agent_name })) }] : []),
            ...(can('assign') ? [{ k: 'user_id', label: 'Sales person', type: 'select', blank: 'Assign automatically', options: me.users.filter((u) => u.takes_leads && u.active).map((u) => [u.id, u.name]) }] : []), { k: 'campaign', label: 'Campaign (optional)' }, { k: 'reference', label: 'Reference ID (optional)' }, { k: 'followup_at', label: 'First follow-up', type: 'datetime-local', min: localNow() }])}</Card>
        <Card title="Trip details">{F(tripFields(me, d))}</Card>
        <div className="row wrap" style={{ justifyContent: 'flex-end' }}>{can('assign') && <Btn icon={Upload} to="/import">Bulk upload Excel</Btn>}<button className="btn" disabled={busy}>Save</button>{can('quotes') && <Btn kind="primary" disabled={busy} onClick={() => save(true)}>Save and build itinerary</Btn>}</div></form>
        <Card title="Duplicate guest check" className="stick"><PhoneCheck phone={d.phone} force={force} setForce={setForce} onUse={(c) => set((s) => ({ ...s, name: s.name || c.name, email: s.email || c.email || '', salutation: s.salutation || c.salutation || '' }))} /></Card></div></Page>;
}

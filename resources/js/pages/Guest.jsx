import { Check, Download, MapPin, Phone, X } from 'lucide-react';
import { useEffect, useState } from 'react';
import { useParams } from 'react-router-dom';
import { api, download } from '../lib/api';
import { date, inr } from '../lib/format';
import { Btn, Confirm, Empty, toast, useAction } from '../ui';

const lines = (s) => (s || '').split('\n').map((x) => x.trim()).filter(Boolean);

/** The document the guest sees. The builder preview, the web link and the PDF share the same data. */
export function GuestDoc({ q }) {
    const o = q.options;
    return <div className="stack" style={{ gap: 18 }}>
        <div className="hero" style={{ backgroundImage: `url(${JSON.stringify(q.photo)})` }}>{q.brand ? <div className="glogo">{q.brand.logo ? <img src={q.brand.logo} alt={q.brand.name} /> : <b style={{ color: '#3d0c09', fontSize: 17 }}>{q.brand.name}</b>}</div> : <span />}
            <div className="row wrap between" style={{ alignItems: 'flex-end' }}><div><h1>{q.destination}{q.tagline && ` · ${q.tagline}`}</h1><div>{q.nights} Nights / {q.nights + 1} Days{q.cities && ` · ${q.cities}`}</div><div>Prepared for {q.guest} · {q.adults} Adults{q.children > 0 && ` + ${q.children} ${q.children === 1 ? 'Child' : 'Children'}`}{q.start_date && ` · ${date(q.start_date)}`}</div></div>{q.price !== null && <div className="pr">Package price{q.gst > 0 && ' (incl. GST)'}<b>{inr(q.price)}</b>{q.per_person && <span className="small">{inr(q.per_person)} per person approx.</span>}</div>}</div></div>
        {q.days.length > 0 && <section>{q.days.map((d, i) => <div className="gday" key={i}>{o.photos && d.photo && <img src={d.photo} alt="" loading="lazy" />}<div className="grow"><h3>Day {i + 1}: {d.title}</h3><p style={{ margin: '3px 0' }}>{d.description}</p><span className="muted small">{[d.transfer, d.activity, d.city && `Stay: ${d.city}`, d.meals && `Meals: ${d.meals}`].filter(Boolean).join(' · ')}</span></div></div>)}</section>}
        {q.hotels.length > 0 && <section><h2 style={{ marginBottom: 8 }}>Hotels</h2><div className="tbl cards frozen"><table><thead><tr>{['City', 'Hotel', 'Nights', 'Rooms', 'Room and meal'].map((h) => <th key={h}>{h}</th>)}</tr></thead><tbody>{q.hotels.map((h, i) => <tr key={i}><td data-l="City">{h.city}</td><td data-l="Hotel">{h.hotel || 'To be confirmed'}{h.star ? ` · ${h.star}★` : ''}{h.special && <span className="muted"> · {h.special}</span>}</td><td data-l="Nights">{h.nights}</td><td data-l="Rooms">{h.rooms}</td><td data-l="Room and meal">{h.room} · {h.meal}</td></tr>)}</tbody></table></div></section>}
        {(q.activities.length > 0 || q.others.length > 0) && <section><h2>Activities and services</h2><p>{[...q.activities.map((a) => `${a.name}${a.qty > 1 ? ` × ${a.qty}` : ''}`), ...q.others].join(' · ')}</p></section>}
        {q.remarks && <div className="note pre">{q.remarks}</div>}
        {(q.inclusions || q.exclusions) && <div className="grid g2"><section><h2 className="c-green">Inclusions</h2>{lines(q.inclusions).map((l) => <div key={l} className="row" style={{ alignItems: 'flex-start', marginTop: 4 }}><Check size={15} color="#15803d" />{l}</div>)}</section><section><h2 className="c-red">Exclusions</h2>{lines(q.exclusions).map((l) => <div key={l} className="row" style={{ alignItems: 'flex-start', marginTop: 4 }}><X size={15} color="#dc2626" />{l}</div>)}</section></div>}
        {q.terms && <details><summary className="link">Terms and conditions</summary><ol className="muted">{lines(q.terms).map((l) => <li key={l}>{l}</li>)}</ol></details>}
        {q.bank && <section><h2>Bank details</h2><p className="pre">{q.bank}</p></section>}
        {q.brand && <footer className="muted" style={{ borderTop: '1px solid var(--line)', paddingTop: 12 }}><b>{q.brand.name}</b>{q.brand.phone && <> · <Phone size={12} /> {q.brand.phone}</>}{q.brand.email && ` · ${q.brand.email}`}{q.brand.address && <> · <MapPin size={12} /> {q.brand.address}</>}</footer>}
    </div>;
}

export default function Guest() {
    const { token } = useParams();
    const [q, set] = useState(null);
    const [err, setErr] = useState('');
    const [ask, setAsk] = useState(false);
    const [busy, run] = useAction();
    useEffect(() => { api(`guest/${token}`).then((d) => { set(d); document.title = `${d.destination} itinerary for ${d.guest}`; }).catch((e) => setErr(e.status === 404 ? 'This itinerary link is not valid.' : e.message)); }, [token]);
    if (err) return <Empty title={err}>Ask your travel consultant for a new link.</Empty>;
    if (!q) return <div className="load" />;
    return <div className="guest">{q.status === 'accepted' && <div className="note green"><b>Thank you! Your trip is confirmed.</b> Your consultant will share payment details and vouchers.</div>}{q.expired && <div className="note">A newer version of this itinerary may be available. Please check with your consultant.</div>}<section className="card"><GuestDoc q={q} /></section>
        <div className="gbar"><Btn icon={Download} disabled={busy} onClick={() => run(() => download(`guest/${token}/pdf`))}>Download PDF</Btn>{q.status === 'sent' && !q.locked && <Btn kind="primary" icon={Check} onClick={() => setAsk(true)}>Accept quote</Btn>}</div>
        {ask && <Confirm title="Accept this itinerary?" yes="Yes, confirm my trip" onClose={() => setAsk(false)} onYes={async () => { set(await api(`guest/${token}/accept`, { method: 'POST' })); toast('Your trip is confirmed'); }}>{q.destination}, {q.nights} nights{q.start_date && ` from ${date(q.start_date)}`}{q.price !== null && <> for <b>{inr(q.price)}</b></>}.</Confirm>}</div>;
}

import { BadgeCheck, BellRing, FileText, IndianRupee, Luggage, Magnet, Phone, Plus } from 'lucide-react';
import { useState } from 'react';
import { Link } from 'react-router-dom';
import { Page } from '../Shell';
import { qs, useApi } from '../lib/api';
import { addDays, inr, iso, month, phone, time } from '../lib/format';
import { Btn, Card, Dot, Empty, Load, Meter, Select, Stat, Tabs, useApp, useCan } from '../ui';
import { FinanceBoard } from './Finance';
import { OpsBoard } from './Operations';
import { TripTable } from './Trips';

const RANGE = { today: 'Today', week: 'Week', month: 'Month' };
const rangeOf = (r) => (r === 'today' ? { from: iso(), to: iso() } : r === 'week' ? { from: addDays(iso(), -((new Date().getDay() + 6) % 7)), to: addDays(iso(), 6 - ((new Date().getDay() + 6) % 7)) } : month());

export default function Dashboard() {
    const can = useCan();
    const { me } = useApp();
    const views = [(can('dashboard_all') || can('quotes')) && ['sales', can('dashboard_all') ? 'Business' : 'Sales'], can('operations') && ['ops', 'Operations'], can('finance') && ['fin', 'Finance']].filter(Boolean);
    const first = { finance_manager: 'fin', ops_manager: 'ops' }[me.user.role] ?? views[0]?.[0];
    const [v, setV] = useState(first);
    return <Page title="Dashboard" sub={`${me.org.name} · Welcome, ${me.user.name}`}>
        {views.length > 1 && <Tabs items={views} value={v} onChange={setV} />}
        {v === 'sales' ? <SalesBoard /> : v === 'ops' ? <OpsBoard /> : v === 'fin' ? <FinanceBoard /> : <Card title="Rate master"><p>Keep hotel, transport and activity rates up to date so the itinerary builder can price trips.</p><br /><div className="row wrap"><Btn kind="primary" to="/rates">Hotels & Rates</Btn><Btn to="/transport">Transport & Activities</Btn><Btn to="/destinations">Destinations</Btn></div></Card>}
    </Page>;
}

function SalesBoard() {
    const { me } = useApp();
    const all = useCan()('dashboard_all');
    const [r, setR] = useState('month');
    const [user, setUser] = useState('');
    const q = useApi(`dashboard?${qs({ ...rangeOf(r), user_id: user })}`);
    return <><div className="card bar"><Tabs items={Object.entries(RANGE)} value={r} onChange={setR} /><span className="grow" />{all && <Select aria-label="Team member" blank="Team: All" options={me.users.filter((u) => u.takes_leads).map((u) => [u.id, u.name])} value={user} onChange={(e) => setUser(e.target.value)} />}{useCan()('leads') && <Btn kind="primary" icon={Plus} to="/new-query">New query</Btn>}</div>
        <Load q={q}>{(d) => { const diff = d.leads_before ? Math.round(((d.leads - d.leads_before) / d.leads_before) * 100) : null; return <>
            <div className="stats">
                <Stat icon={IndianRupee} tone="green" k="Revenue" v={inr(d.revenue)} s={`${d.converted} trips converted`} to="/trips?stage=converted" />
                <Stat icon={Magnet} k="Leads" v={d.leads} s={diff === null ? 'in this period' : `${diff >= 0 ? '+' : ''}${diff}% vs before`} to="/trips" />
                <Stat icon={FileText} tone="blue" k="Quotes sent" v={d.quotes} to={all ? undefined : '/quotes'} />
                <Stat icon={BadgeCheck} tone="red" k="Conversion" v={`${d.conversion}%`} s="leads to converted" />
                <Stat icon={BellRing} tone="yellow" k="Follow-ups today" v={d.followups.today} s={`${d.followups.overdue} overdue`} to="/tasks" />
                <Stat icon={Luggage} tone="purple" k="Trips starting (7 days)" v={d.starting.week} s={`${d.starting.today} today`} to="/trips?stage=converted,on_trip" />
            </div>
            {all && <div className="grid g2"><Card title="Brand performance"><div className="list">{d.brands.map((b) => <Link key={b.id} to={`/trips?brand_id=${b.id}`}><span className="grow"><span className="row"><Dot c={b.color} />{b.name}</span><Meter v={b.leads} max={d.brands[0].leads} /></span><span className="right num"><b>{b.leads} leads · {b.converted} won</b><br /><span className="muted small">{inr(b.revenue)}</span></span></Link>)}</div></Card>
                <Card title="Team performance"><div className="list">{d.team.map((b) => <Link key={b.id} to={`/trips?user_id=${b.id}`}><span className="grow">{b.name}<Meter v={b.leads} max={d.team[0].leads} /></span><span className="right num"><b>{b.leads} leads · {b.converted} won</b><br /><span className="muted small">{inr(b.revenue)}</span></span></Link>)}{!d.team.length && <Empty title="No leads assigned in this period" />}</div></Card></div>}
            <section className="card flush"><TripTable compact filters={{ user_id: user }} /></section>
            <div className="grid g3">
                <Card title="Pending follow-ups"><div className="list"><Link to="/tasks?view=today"><span>Today</span><b>{d.followups.today}</b></Link><Link to="/tasks?view=overdue"><span>Overdue</span><b className={d.followups.overdue ? 'c-red' : ''}>{d.followups.overdue}</b></Link><Link to="/tasks?view=week"><span>Next 7 days</span><b>{d.followups.week}</b></Link>
                    {d.next_calls.slice(0, 3).map((t) => <Link key={t.id} to={t.trip ? `/trips/${t.trip.id}` : '/tasks'}><span className="grow ellip"><Phone size={12} /> {time(t.due_at)} · {t.trip?.customer.name ?? t.title}</span><span className="muted small">{phone(t.trip?.customer.phone)}</span></Link>)}</div></Card>
                <Card title="Leads by source"><div className="list">{d.sources.slice(0, 7).map((s) => <Link key={s.name} to={`/trips?source=${encodeURIComponent(s.name)}`}><span>{s.name}</span><b>{s.leads}</b></Link>)}</div></Card>
                <Card title="Top destinations"><div className="list">{d.destinations.map((s) => <div key={s.name}><span>{s.name}</span><b>{s.leads} leads · {s.converted} converted</b></div>)}</div>{all && <div className="list" style={{ borderTop: '1px solid var(--line)' }}>{d.segments.map((s) => <Link key={s.name} to={`/trips?segment=${s.name.toLowerCase()}`}><span>{s.name}</span><b>{s.leads} leads · {inr(s.revenue)}</b></Link>)}</div>}</Card>
            </div></>; }}</Load></>;
}

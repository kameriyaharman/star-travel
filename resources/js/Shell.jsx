import { AlertTriangle, BarChart3, Bell, BookOpen, Building2, Bus, CalendarDays, CheckSquare, ChevronDown, ClipboardList, Contact, FileStack, FileText, Handshake, History, Home, Hotel, Inbox, LayoutDashboard, LogOut, Magnet, Map, MapPin, Menu, MessageCircle, Package, PanelLeftClose, PanelLeftOpen, Phone, Plus, Receipt, ReceiptText, Search, Settings, Shuffle, Truck, Upload, UserRound, Wallet, Wrench } from 'lucide-react';
import { Suspense, lazy, useCallback, useEffect, useRef, useState } from 'react';
import { Link, NavLink, Navigate, Route, Routes, useLocation, useNavigate } from 'react-router-dom';
import { api, useApi } from './lib/api';
import { ago } from './lib/format';
import { App, Btn, Empty, FormModal, toast, useApp, useCan, useDebounced } from './ui';

const L = (f, n = 'default') => lazy(() => f().then((m) => ({ default: m[n] })));
const Dashboard = L(() => import('./pages/Dashboard'));
const Trips = L(() => import('./pages/Trips'));
const NewQuery = L(() => import('./pages/NewQuery'));
const Trip = L(() => import('./pages/Trip'));
const Builder = L(() => import('./pages/Builder'));
const S = (n) => L(() => import('./pages/Sales'), n);
const M = (n) => L(() => import('./pages/Masters'), n);
const O = (n) => L(() => import('./pages/Operations'), n);
const F = (n) => L(() => import('./pages/Finance'), n);
const [Quotes, Packages, Tasks, Calls, ItineraryStart] = ['Quotes', 'Packages', 'Tasks', 'Calls', 'ItineraryStart'].map(S);
const [Destinations, Rates, Transport, Suppliers, Agents, Guests] = ['Destinations', 'Rates', 'Transport', 'Suppliers', 'Agents', 'Guests'].map(M);
const [Operations, Bookings, Calendar, Amendments] = ['Operations', 'Bookings', 'Calendar', 'Amendments'].map(O);
const [Finance, Receivables, Payables, Ledger, Transactions, Bills, Expenses] = ['Finance', 'Receivables', 'Payables', 'Ledger', 'Transactions', 'Bills', 'Expenses'].map(F);
const Leads = L(() => import('./pages/Leads'), 'Distribution');
const Duplicates = L(() => import('./pages/Leads'), 'Duplicates');
const Import = L(() => import('./pages/Leads'), 'Import');
const Chat = L(() => import('./pages/Chat'));
const Reports = L(() => import('./pages/Reports'));
const Documents = L(() => import('./pages/Reports'), 'Documents');
const SettingsPage = L(() => import('./pages/Settings'));

/** [path, label, icon, modules that may open it, element] */
const MENU = [
    ['', [['/', 'Dashboard', LayoutDashboard, null, Dashboard], ['/tasks', 'Tasks', CheckSquare, null, Tasks]]],
    ['SALES', [
        ['/trips', 'Leads & Trips', Magnet, ['leads', 'operations', 'finance'], Trips], ['/new-query', 'New Query', Plus, ['leads'], NewQuery], ['/distribution', 'Lead Distribution', Shuffle, ['assign'], Leads], ['/duplicates', 'Duplicate Leads', AlertTriangle, ['assign'], Duplicates],
        ['/inbox', 'WhatsApp Inbox', MessageCircle, ['communication'], Chat], ['/calls', 'Call Enquiries', Phone, ['leads'], Calls], ['/itinerary', 'Itinerary Builder', Map, ['quotes'], ItineraryStart], ['/quotes', 'Quotes', FileText, ['quotes'], Quotes], ['/packages', 'Package Library', Package, ['masters', 'quotes'], Packages],
        ['/guests', 'Guests', Contact, ['leads'], Guests], ['/agents', 'B2B Agents', Handshake, ['leads', 'finance'], Agents], ['/import', 'Import Data', Upload, ['assign', 'finance'], Import]]],
    ['OPERATIONS', [['/operations', 'Operations Desk', Wrench, ['operations'], Operations], ['/bookings', 'Bookings', ClipboardList, ['operations'], Bookings], ['/calendar', 'Calendar', CalendarDays, ['operations'], Calendar], ['/amendments', 'Changes & Refunds', History, ['operations', 'finance'], Amendments]]],
    ['FINANCE', [['/finance', 'Finance Overview', Wallet, ['finance'], Finance], ['/finance/receivables', 'Receivables', Receipt, ['finance'], Receivables], ['/ledgers', 'Ledgers & Settlement', BookOpen, ['finance'], Payables], ['/finance/transactions', 'Transactions', ReceiptText, ['finance'], Transactions], ['/finance/bills', 'Vendor Bills', FileStack, ['finance'], Bills], ['/finance/expenses', 'Expenses', Truck, ['finance'], Expenses]]],
    ['MASTERS', [['/destinations', 'Destinations', MapPin, ['masters'], Destinations], ['/rates', 'Hotels & Rates', Hotel, ['masters'], Rates], ['/transport', 'Transport & Activities', Bus, ['masters'], Transport], ['/suppliers', 'Suppliers', Building2, ['masters', 'operations', 'finance'], Suppliers]]],
    ['SYSTEM', [['/reports', 'Reports', BarChart3, ['reports'], Reports], ['/documents', 'Documents', FileText, ['leads', 'operations', 'finance'], Documents], ['/settings', 'Settings', Settings, ['organization'], SettingsPage]]],
];
const allow = (user, mods) => !mods || mods.some((m) => user.permissions.includes(m));

function Side({ mini, setMini, open, close }) {
    const { me } = useApp();
    const [shut, setShut] = useState(() => new Set(JSON.parse(localStorage.getItem('nav-shut') ?? '[]')));
    const flip = (s) => setShut((o) => { const n = new Set(o); n.has(s) ? n.delete(s) : n.add(s); localStorage.setItem('nav-shut', JSON.stringify([...n])); return n; });
    const { pathname } = useLocation();
    useEffect(() => { document.querySelector('.side .item.on')?.scrollIntoView({ block: 'nearest' }); }, [pathname]);
    return <aside className={`side ${open ? 'open' : ''}`}><Link to="/" className="logo" onClick={close}><img src={mini ? '/img/icon.png' : '/img/logo.png'} alt="Star Travels" /></Link>
        <nav aria-label="Main">{MENU.map(([sec, items]) => { const list = items.filter((i) => allow(me.user, i[3])); return list.length ? <div key={sec}>{sec && <button type="button" className={`sec ${shut.has(sec) ? 'shut' : ''}`} aria-expanded={!shut.has(sec)} onClick={() => flip(sec)}><span>{sec}</span><ChevronDown size={12} /></button>}
            {!shut.has(sec) && list.map(([to, l, I]) => <NavLink key={to} to={to} end={to === '/' || to === '/finance'} title={mini ? l : undefined} onClick={close} className={({ isActive }) => `item ${isActive ? 'on' : ''}`}><I size={16} /><span>{l}</span></NavLink>)}</div> : null; })}</nav>
        <div className="fold"><button type="button" className="item" onClick={() => setMini(!mini)} aria-label={mini ? 'Expand menu' : 'Collapse menu'}>{mini ? <PanelLeftOpen size={16} /> : <PanelLeftClose size={16} />}<span>Collapse menu</span></button></div></aside>;
}

function usePop() {
    const [open, set] = useState(false);
    const ref = useRef();
    useEffect(() => { const f = (e) => !ref.current?.contains(e.target) && set(false); document.addEventListener('pointerdown', f); return () => document.removeEventListener('pointerdown', f); }, []);
    return [open, set, ref];
}
function Find() {
    const [q, setQ] = useState('');
    const [open, set, ref] = usePop();
    const d = useDebounced(q);
    const r = useApi(d.length > 1 ? `find?q=${encodeURIComponent(d)}` : null);
    return <div className="search" ref={ref} style={{ width: 220 }}><Search size={15} /><input className="input" type="search" aria-label="Search trips, guests and suppliers" placeholder="Search trips, guests…" value={q} onFocus={() => set(true)} onChange={(e) => { setQ(e.target.value); set(true); }} />
        {open && d.length > 1 && r.data && <div className="menu right" style={{ width: 320 }}>{r.data.map((x, i) => <Link key={i} to={x.link} onClick={() => { set(false); setQ(''); }}><b>{x.title}</b><small>{x.type}{x.sub && ` · ${x.sub}`}</small></Link>)}{!r.data.length && <div className="muted" style={{ padding: 9 }}>No match for “{d}”</div>}</div>}</div>;
}
function Alerts() {
    const [open, set, ref] = usePop();
    const r = useApi('alerts');
    const { reload } = r;
    const seen = useRef(null);
    useEffect(() => { const t = setInterval(() => !document.hidden && reload(), 45000); return () => clearInterval(t); }, [reload]);
    useEffect(() => { const top = r.data?.items[0]; if (!top) return; if (seen.current !== null && top.id > seen.current && !top.read_at) toast(`${top.title}: ${top.body ?? ''}`); seen.current = top.id; }, [r.data]);
    return <div className="combo" ref={ref}><button type="button" className="btn icon bell" aria-label={`Notifications, ${r.data?.unread ?? 0} unread`} onClick={() => { set(!open); if (!open && r.data?.unread) api('alerts/read', { method: 'POST' }).then(reload); }}><Bell size={16} />{r.data?.unread > 0 && <i>{r.data.unread > 99 ? '99+' : r.data.unread}</i>}</button>
        {open && <div className="menu right" style={{ width: 310, maxHeight: 420 }}>{r.data?.items.length ? r.data.items.map((a) => <Link key={a.id} to={a.link || '/'} onClick={() => set(false)}><b>{a.title}</b><small>{a.body}</small><small>{ago(a.created_at)}</small></Link>) : <Empty title="No notifications" />}</div>}</div>;
}
function Me() {
    const { me, setMe, signOut } = useApp();
    const [open, set, ref] = usePop();
    const [edit, setEdit] = useState(false);
    return <div className="combo" ref={ref}><button type="button" className="btn me" onClick={() => set(!open)}><UserRound size={15} /><span>{me.user.name}</span></button>
        {open && <div className="menu right"><div style={{ padding: '7px 10px' }}><b>{me.user.name}</b><small>{me.user.role_label}</small></div><button type="button" onClick={() => { set(false); setEdit(true); }}>My profile and password</button><button type="button" onClick={signOut}><span className="row"><LogOut size={14} />Sign out</span></button></div>}
        {edit && <FormModal title="My profile" initial={{ ...me.user, current_password: '', password: '', password_confirmation: '' }} onClose={() => setEdit(false)} fields={[{ k: 'name', label: 'Name', req: true }, { k: 'phone', label: 'Phone' }, { k: 'available', label: 'Available for new leads', type: 'check' }, { k: 'current_password', label: 'Current password', type: 'password', full: true, hint: 'Only needed to set a new password' }, { k: 'password', label: 'New password', type: 'password' }, { k: 'password_confirmation', label: 'Repeat new password', type: 'password' }]}
            onSave={async (d) => { setMe(await api('profile', { method: 'PUT', body: d })); toast('Profile saved'); }} />}</div>;
}

/** Page heading with breadcrumb, search, alerts and account. */
export function Page({ title, sub, crumbs, children, actions }) {
    const { openMenu } = useApp();
    useEffect(() => { document.title = `${title} · Star Travels CRM`; }, [title]);
    return <div className="page"><header className="top"><div className="row" style={{ alignItems: 'flex-start' }}><Btn className="burger" icon={Menu} aria-label="Open menu" onClick={openMenu} /><div><h1>{title}</h1><div className="crumb">{crumbs?.map(([l, to]) => <span key={to}><Link to={to}>{l}</Link> › </span>)}{sub}</div></div></div><div className="tools">{actions}<Find /><Alerts /><Me /></div></header>{children}</div>;
}

function Login({ onIn }) {
    const [d, set] = useState({ email: '', password: '', remember: true });
    const [err, setErr] = useState('');
    const [busy, setBusy] = useState(false);
    const go = async (e) => { e.preventDefault(); setBusy(true); setErr(''); try { onIn(await api('login', { body: d })); } catch (x) { setErr(x.message); setBusy(false); } };
    return <div className="login"><div className="art"><h1>Every lead, trip and payment in one place.</h1><p>Sales, operations and finance for all Star Travels brands.</p></div><form onSubmit={go}><img src="/img/logo.png" alt="Star Travels" /><div><h1>Sign in</h1><p className="muted">Use the login your admin gave you.</p></div>{err && <div className="note red" role="alert">{err}</div>}
        <label className="field"><span>Email</span><input className="input" type="email" autoComplete="username" required value={d.email} onChange={(e) => set({ ...d, email: e.target.value })} /></label><label className="field"><span>Password</span><input className="input" type="password" autoComplete="current-password" required value={d.password} onChange={(e) => set({ ...d, password: e.target.value })} /></label>
        <label className="check"><input type="checkbox" checked={d.remember} onChange={(e) => set({ ...d, remember: e.target.checked })} />Keep me signed in</label><button className="btn primary block" disabled={busy}>{busy ? 'Signing in…' : 'Sign in'}</button></form></div>;
}

export default function Shell() {
    const [me, setMe] = useState(undefined);
    const [mini, setMini] = useState(localStorage.getItem('nav-mini') === '1');
    const [open, setOpen] = useState(false);
    const nav = useNavigate();
    const at = useLocation();
    const main = useRef();
    useEffect(() => { api('me').then(setMe).catch((e) => setMe(e.status === 401 ? null : { failed: e.message })); const out = () => setMe(null); window.addEventListener('signed-out', out); return () => window.removeEventListener('signed-out', out); }, []);
    useEffect(() => { main.current?.scrollTo(0, 0); }, [at.pathname]);
    const refresh = useCallback(() => api('me').then(setMe), []);
    if (me === undefined) return <div className="load" />;
    if (me === null) return <Login onIn={setMe} />;
    if (me.failed) return <div className="empty" style={{ height: '100%', alignContent: 'center' }}><b>{me.failed}</b><Btn onClick={() => window.location.reload()}>Reload</Btn></div>;
    const signOut = async () => { await api('logout', { method: 'POST' }).catch(() => {}); setMe(null); nav('/'); };
    const routes = MENU.flatMap(([, i]) => i).filter((i) => allow(me.user, i[3]));
    const can = (m) => me.user.permissions.includes(m);
    return <App.Provider value={{ me, setMe, refresh, signOut, openMenu: () => setOpen(true) }}><div className={`shell ${mini ? 'mini' : ''}`}>
        <Side mini={mini} setMini={(v) => { setMini(v); localStorage.setItem('nav-mini', v ? '1' : '0'); }} open={open} close={() => setOpen(false)} />{open && <div className="shade" onClick={() => setOpen(false)} />}
        <main className="main" ref={main}><Suspense fallback={<div className="load" />}><Routes>
            {routes.map(([p, , , , E]) => <Route key={p} path={p} element={<E />} />)}
            {['leads', 'operations', 'finance'].some(can) && <Route path="/trips/:id" element={<Trip />} />}{can('quotes') && <Route path="/quotes/:id" element={<Builder />} />}{can('finance') && <Route path="/ledgers/:id" element={<Ledger />} />}
            <Route path="*" element={at.pathname === '/' ? <Navigate to="/tasks" /> : <Page title="Page not found"><div className="card"><Empty title="This page does not exist or you do not have access to it"><Link className="link" to="/">Go to dashboard</Link></Empty></div></Page>} /></Routes></Suspense></main>
        <Bottom can={can} more={() => setOpen(true)} /></div></App.Provider>;
}
function Bottom({ can, more }) {
    const T = ({ to, i: I, l }) => <NavLink to={to} end={to === '/'} className={({ isActive }) => (isActive ? 'on' : '')}><I size={19} />{l}</NavLink>;
    return <nav className="bottom" aria-label="Quick menu"><T to="/" i={Home} l="Home" />{can('leads') || can('operations') || can('finance') ? <T to="/trips" i={Magnet} l="Trips" /> : <T to="/rates" i={Hotel} l="Rates" />}{can('quotes') ? <T to="/new-query" i={Plus} l="Query" /> : can('operations') ? <T to="/bookings" i={ClipboardList} l="Bookings" /> : <T to="/transport" i={Bus} l="Cabs" />}
        {can('quotes') ? <T to="/quotes" i={FileText} l="Quotes" /> : can('finance') ? <T to="/ledgers" i={BookOpen} l="Ledgers" /> : <T to="/tasks" i={Inbox} l="Tasks" />}<button type="button" onClick={more}><Menu size={19} />More</button></nav>;
}
export { useCan };

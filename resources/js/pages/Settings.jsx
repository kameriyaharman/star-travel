import { Copy, Pencil, Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { useSearchParams } from 'react-router-dom';
import { Page } from '../Shell';
import { api, useApi } from '../lib/api';
import { ago, label } from '../lib/format';
import { Area, Badge, Btn, Card, Check, Chips, Confirm, Empty, Field, FormModal, Input, Load, Table, Tabs, toast, useAction, useApp } from '../ui';

const TABS = [['org', 'Company'], ['brands', 'Brands'], ['users', 'Users'], ['permissions', 'Permissions'], ['distribution', 'Lead sharing'], ['texts', 'Messages & terms'], ['lists', 'Lists'], ['integrations', 'Lead sources'], ['whatsapp', 'WhatsApp numbers']];
const MOD = { dashboard_all: 'Full business dashboard', leads: 'Leads and trips', all_trips: 'See everyone’s trips', assign: 'Assign and import leads', communication: 'WhatsApp inbox', quotes: 'Itineraries and quotes', masters: 'Rates and destinations', operations: 'Operations and bookings', finance: 'Finance and ledgers', reports: 'Reports', organization: 'Settings and users' };

export default function Settings() {
    const [sp, setSp] = useSearchParams();
    const tab = sp.get('tab') ?? 'org';
    const q = useApi('settings');
    const { refresh } = useApp();
    const done = () => { q.reload(); refresh(); };
    const V = { org: Org, brands: Brands, users: Users, permissions: Permissions, distribution: Sharing, texts: Texts, lists: Lists, integrations: Integrations, whatsapp: Whatsapp }[tab] ?? Org;
    return <Page title="Settings" sub="Company, team and connections"><Tabs items={TABS} value={tab} onChange={(t) => setSp({ tab: t }, { replace: true })} /><Load q={q}>{(d) => <V d={d} s={d.settings} done={done} />}</Load></Page>;
}
const put = (key, value) => api(`settings/${key}`, { method: 'PUT', body: { value } });

function Org({ s, done }) {
    const [d, set] = useState(s.org);
    const [busy, run] = useAction();
    const F = [['name', 'Company name'], ['tagline', 'Tagline'], ['phone', 'Phone'], ['email', 'Email'], ['website', 'Website'], ['gstin', 'GSTIN'], ['prefix', 'Trip ID prefix'], ['default_markup', 'Default markup %', 'number'], ['min_markup', 'Minimum markup % (below this a manager must send)', 'number'], ['gst', 'Default GST %', 'number'], ['address', 'Address', 'area', 2], ['bank', 'Bank details shown to customers', 'area', 4]];
    return <Card title="Company details"><div className="form">{F.map(([k, l, type, rows]) => <Input key={k} f={{ k, label: l, type, rows, min: 0 }} value={d[k]} put={(a, v) => set({ ...d, [a]: v })} />)}</div><br /><Btn kind="primary" disabled={busy} onClick={() => run(async () => { await put('org', d); done(); }, 'Company details saved')}>Save</Btn></Card>;
}

const Remove = ({ what, path, onClose, done, children }) => <Confirm title={`Delete ${what}?`} kind="danger" yes="Delete" onClose={onClose} onYes={async () => { await api(path, { method: 'DELETE' }); done(); }}>{children}</Confirm>;
const Acts = ({ onEdit, onDel }) => <span className="row tight"><Btn kind="ghost sm" icon={Pencil} aria-label="Edit" onClick={onEdit} />{onDel && <Btn kind="ghost sm" icon={Trash2} aria-label="Delete" onClick={onDel} />}</span>;

function Brands({ d, done }) {
    const q = useApi('masters/brands?all=1');
    const [e, setE] = useState(null);
    const [x, setX] = useState(null);
    const ok = () => { q.reload(); done(); };
    return <section className="card flush"><div className="bar between"><span className="muted">Each brand has its own logo on quotes, its own numbers and lead sources.</span><Btn kind="primary" icon={Plus} onClick={() => setE({ name: '', code: '', color: '#e8760a', active: true, team: [] })}>Add brand</Btn></div><Load q={q}>{(rows) => <Table plain rows={rows} cols={[{ key: 'name', label: 'Brand', render: (b) => <span className="row"><i className="dot" style={{ background: b.color }} />{b.name}</span> }, { key: 'code', label: 'Code' }, { key: 'phone', label: 'Phone' }, { key: 'website', label: 'Website', render: (b) => (b.website ? <a className="link" href={b.website} target="_blank" rel="noreferrer">{b.website.replace(/^https?:\/\//, '')}</a> : '—') }, { key: 'users', label: 'Team', render: (b) => b.users.map((u) => u.name.split(' ')[0]).join(', ') || 'Everyone' }, { key: 'google_spend', label: 'Google spend', fmt: 'inr' }, { key: 'meta_spend', label: 'Meta spend', fmt: 'inr' }, { key: 'active', label: 'Status', render: (b) => <Badge tone={b.active ? 'green' : 'grey'}>{b.active ? 'Active' : 'Inactive'}</Badge> }, { key: 'a', label: '', sort: false, render: (b) => <Acts onEdit={() => setE({ ...b, team: b.users.map((u) => d.users.find((y) => y.id === u.id)?.name).filter(Boolean) })} onDel={() => setX(b)} /> }]} />}</Load>
        {e && <FormModal title={e.id ? 'Edit brand' : 'Add brand'} width={720} initial={e} onClose={() => setE(null)} fields={[{ k: 'name', label: 'Brand name', req: true }, { k: 'code', label: 'Short code', req: true }, { k: 'color', label: 'Colour', type: 'color' }, { k: 'phone', label: 'Phone' }, { k: 'whatsapp', label: 'WhatsApp number' }, { k: 'email', label: 'Email', type: 'email' }, { k: 'website', label: 'Website (https://…)', type: 'url' }, { k: 'landing_url', label: 'Landing page (https://…)', type: 'url' }, { k: 'google_ads', label: 'Google Ads account' }, { k: 'google_spend', label: 'Google Ads spend', type: 'number', min: 0 }, { k: 'meta_ads', label: 'Meta Ads account' }, { k: 'meta_spend', label: 'Meta Ads spend', type: 'number', min: 0 }, { k: 'logo', label: 'Logo', type: 'photo' }, { k: 'team', label: 'Team for this brand', type: 'chips', options: d.users.filter((u) => u.takes_leads).map((u) => u.name) }, { k: 'active', label: 'Active', type: 'check' }]} onSave={async (v) => { const body = { ...v, user_ids: d.users.filter((u) => v.team.includes(u.name)).map((u) => u.id) }; delete body.team; delete body.users; await api(`masters/brands${v.id ? `/${v.id}` : ''}`, { method: v.id ? 'PUT' : 'POST', body }); toast('Brand saved'); ok(); }} />}
        {x && <Remove what={x.name} path={`masters/brands/${x.id}`} onClose={() => setX(null)} done={ok}>If the brand already has trips, mark it inactive instead.</Remove>}</section>;
}

function Users({ d, done }) {
    const [e, setE] = useState(null);
    return <section className="card flush"><div className="bar between"><span className="muted">Each person signs in with their own email. The role decides what they see.</span><Btn kind="primary" icon={Plus} onClick={() => setE({ name: '', email: '', phone: '', role: 'sales_exec', team: 'both', active: true, available: true, takes_leads: true, max_workload: 0, password: '' })}>Add user</Btn></div><Table plain rows={d.users} cols={[{ key: 'name', label: 'Name' }, { key: 'email', label: 'Login email' }, { key: 'phone', label: 'Phone' }, { key: 'role', label: 'Role', render: (u) => d.roles[u.role] }, { key: 'team', label: 'Team', render: (u) => (u.team === 'both' ? 'B2B + B2C' : u.team.toUpperCase()) }, { key: 'takes_leads', label: 'Gets leads', render: (u) => (u.takes_leads ? (u.available ? 'Yes' : 'On leave') : 'No') }, { key: 'active', label: 'Status', render: (u) => <Badge tone={u.active ? 'green' : 'red'}>{u.active ? 'Active' : 'Blocked'}</Badge> }, { key: 'a', label: '', sort: false, render: (u) => <Acts onEdit={() => setE({ ...u, password: '' })} /> }]} />
        {e && <FormModal title={e.id ? 'Edit user' : 'Add user'} initial={e} onClose={() => setE(null)} fields={[{ k: 'name', label: 'Name', req: true }, { k: 'email', label: 'Login email', type: 'email', req: true }, { k: 'phone', label: 'Phone', type: 'tel' }, { k: 'role', label: 'Role', type: 'select', options: Object.entries(d.roles) }, { k: 'team', label: 'Team', type: 'select', options: [['both', 'B2B + B2C'], ['b2b', 'B2B'], ['b2c', 'B2C']] }, { k: 'max_workload', label: 'Open lead limit', type: 'number', min: 0, step: 1, hint: '0 = no limit' }, { k: 'password', label: e.id ? 'New password' : 'Password', type: 'password', req: !e.id, hint: e.id ? 'Leave empty to keep the current one' : 'At least 8 characters', full: true }, { k: 'takes_leads', label: 'Gets new leads', type: 'check' }, { k: 'available', label: 'Available today', type: 'check' }, { k: 'active', label: 'Can sign in', type: 'check' }]} onSave={async (v) => { await api(`settings/users${v.id ? `/${v.id}` : ''}`, { method: v.id ? 'PUT' : 'POST', body: v }); toast('User saved'); done(); }} />}</section>;
}

function Permissions({ d, s, done }) {
    const [p, set] = useState(s.permissions);
    const [busy, run] = useAction();
    const roles = Object.entries(d.roles).filter(([k]) => k !== 'super_admin');
    return <Card title="What each role can open" tools={<Btn kind="primary" disabled={busy} onClick={() => run(async () => { await put('permissions', p); done(); }, 'Permissions saved')}>Save</Btn>}><p className="muted" style={{ marginBottom: 10 }}>Director / Super Admin always has full access.</p><div className="tbl frozen"><table><thead><tr><th>Section</th>{roles.map(([k, l]) => <th key={k}>{l}</th>)}</tr></thead><tbody>{d.modules.map((m) => <tr key={m}><td>{MOD[m] ?? label(m)}</td>{roles.map(([r, l]) => <td key={r}><input type="checkbox" style={{ width: 17, height: 17, accentColor: 'var(--orange)' }} aria-label={`${l}: ${MOD[m]}`} checked={(p[r] ?? []).includes(m)} onChange={(e) => set({ ...p, [r]: e.target.checked ? [...(p[r] ?? []), m] : p[r].filter((x) => x !== m) })} /></td>)}</tr>)}</tbody></table></div></Card>;
}

const DAYS = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
function Sharing({ s, done }) {
    const [d, set] = useState(s.distribution);
    const [busy, run] = useAction();
    return <Card title="Automatic lead sharing"><div className="stack"><Check label="Share new leads automatically and equally" checked={d.enabled} onChange={(v) => set({ ...d, enabled: v })} /><div className="form"><Field label="Start time" type="time" value={d.start} onChange={(e) => set({ ...d, start: e.target.value })} /><Field label="End time" type="time" value={d.end} onChange={(e) => set({ ...d, end: e.target.value })} /></div><div className="field"><span>Working days</span><Chips options={DAYS} value={d.days.map((x) => DAYS[x])} onChange={(v) => set({ ...d, days: v.map((x) => DAYS.indexOf(x)) })} /></div><Check label="Send a brand’s leads only to that brand’s team" checked={d.brand_only} onChange={(v) => set({ ...d, brand_only: v })} /><p className="muted">Leads that arrive outside these hours wait and are shared first when the next working day starts.</p><div><Btn kind="primary" disabled={busy} onClick={() => run(async () => { await put('distribution', d); done(); }, 'Lead sharing saved')}>Save</Btn></div></div></Card>;
}

function Texts({ s, done }) {
    const [t, set] = useState(s.templates);
    const [terms, setTerms] = useState(s.terms);
    const [presets, setP] = useState(s.presets);
    const [busy, run] = useAction();
    const save = () => run(async () => { await put('templates', t); await put('terms', terms); await put('presets', presets); done(); }, 'Messages and terms saved');
    const pre = (i, o) => setP(presets.map((p, j) => (i === j ? { ...p, ...o } : p)));
    return <><div className="grid g2"><Card title="Messages"><div className="stack">{[['whatsapp_quote', 'WhatsApp quotation'], ['followup', 'WhatsApp follow-up'], ['email_subject', 'Email subject', 1], ['email_body', 'Email message', 8]].map(([k, l, r]) => <Field key={k} label={l}><Area rows={r ?? 5} style={r === 1 ? { minHeight: 36 } : undefined} value={t[k]} onChange={(e) => set({ ...t, [k]: e.target.value })} /></Field>)}<p className="muted small">Filled automatically: {'{name} {destination} {duration} {price} {link} {brand}'}</p></div></Card><Card title="Terms and conditions"><Area rows={12} aria-label="Terms and conditions" value={terms} onChange={(e) => setTerms(e.target.value)} /></Card></div>
        <Card title="Inclusion presets" tools={<Btn icon={Plus} onClick={() => setP([...presets, { name: 'New preset', inclusions: '', exclusions: '' }])}>Add preset</Btn>}><div className="stack">{presets.map((p, i) => <div key={i} className="form" style={{ borderBottom: '1px solid var(--line-2)', paddingBottom: 12 }}><div className="full row"><input className="input" aria-label="Preset name" value={p.name} onChange={(e) => pre(i, { name: e.target.value })} /><Btn kind="ghost" icon={Trash2} aria-label="Remove preset" onClick={() => setP(presets.filter((_, j) => j !== i))} /></div><Field label="Inclusions"><Area rows={4} value={p.inclusions} onChange={(e) => pre(i, { inclusions: e.target.value })} /></Field><Field label="Exclusions"><Area rows={4} value={p.exclusions} onChange={(e) => pre(i, { exclusions: e.target.value })} /></Field></div>)}</div></Card><div><Btn kind="primary" disabled={busy} onClick={save}>Save all</Btn></div></>;
}

function Lists({ s, done }) {
    const L = [['sources', 'Lead sources'], ['tags', 'Trip tags'], ['cab_types', 'Cab types'], ['expense_categories', 'Expense categories'], ['banks', 'Our bank accounts']];
    const [d, set] = useState(Object.fromEntries(L.map(([k]) => [k, s[k].join('\n')])));
    const [busy, run] = useAction();
    return <><div className="grid g3">{L.map(([k, l]) => <Card key={k} title={l}><Area rows={9} aria-label={l} value={d[k]} onChange={(e) => set({ ...d, [k]: e.target.value })} /><p className="muted small">One per line</p></Card>)}</div><div><Btn kind="primary" disabled={busy} onClick={() => run(async () => { for (const [k] of L) await put(k, d[k].split('\n').map((x) => x.trim()).filter(Boolean)); done(); }, 'Lists saved')}>Save lists</Btn></div></>;
}

const copy = (t) => navigator.clipboard.writeText(t).then(() => toast('Copied')).catch(() => toast('Select the text and copy it', true));
const Code = ({ children }) => <div className="row" style={{ alignItems: 'flex-start' }}><pre className="card grow" style={{ margin: 0, fontSize: 11.5, whiteSpace: 'pre-wrap', overflowWrap: 'anywhere', background: '#faf7f3' }}>{children}</pre><Btn kind="sm" icon={Copy} aria-label="Copy" onClick={() => copy(children)} /></div>;
const TYPES = { website: 'Website form', booking_site: 'Booking website', meta: 'Meta Lead Ads', google: 'Google Ads landing page', email: 'Email / other tool' };
function Integrations({ d, done }) {
    const { me } = useApp();
    const [e, setE] = useState(null);
    const [x, setX] = useState(null);
    const [how, setHow] = useState(null);
    const cur = d.integrations.find((i) => i.id === how);
    const url = cur && `${d.base_url}/api/hooks/${cur.type === 'booking_site' ? 'booking' : 'lead'}/${cur.key}`;
    return <><section className="card flush"><div className="bar between"><span className="muted">Connect each website or landing page once. Its leads then arrive by themselves.</span><Btn kind="primary" icon={Plus} onClick={() => setE({ name: '', type: 'website', brand_id: '', active: true })}>Add source</Btn></div><Table plain rows={d.integrations} empty={<Empty title="No lead source connected yet" />} cols={[{ key: 'name', label: 'Name' }, { key: 'type', label: 'Type', render: (i) => TYPES[i.type] }, { key: 'brand', label: 'Brand', render: (i) => i.brand?.name ?? '—' }, { key: 'received', label: 'Received', right: true }, { key: 'last_received_at', label: 'Last lead', render: (i) => ago(i.last_received_at) }, { key: 'active', label: 'Status', render: (i) => <Badge tone={i.active ? 'green' : 'grey'}>{i.active ? 'On' : 'Off'}</Badge> }, { key: 'h', label: '', sort: false, render: (i) => <span className="row"><Btn kind="sm" onClick={() => setHow(i.id)}>How to connect</Btn><Acts onEdit={() => setE({ ...i })} onDel={() => setX(i)} /></span> }]} /></section>
        {cur && <Card title={`Connect ${cur.name}`}>{cur.type === 'meta' ? <div className="stack"><p>Give these to the person who manages your Meta app. The page must be subscribed to <b>leadgen</b>.</p><Code>{`${d.base_url}/api/hooks/meta`}</Code>{!(d.status.meta && d.status.meta_leads) && <div className="note">Not active yet: META_VERIFY_TOKEN, META_APP_SECRET and META_PAGE_TOKEN must be set on the server first.</div>}</div> : <div className="stack"><p>Send a POST request to this address. Keep it private.</p><Code>{url}</Code><p>{cur.type === 'booking_site' ? 'Example booking (JSON). The same external_id is never added twice.' : 'Example HTML form:'}</p><Code>{cur.type === 'booking_site' ? JSON.stringify({ external_id: 'BK-1001', name: 'Raj Verma', phone: '9876543210', package: 'Ujjain Darshan', start_date: '2027-01-20', nights: 2, adults: 2, amount: 12500, paid_amount: 5000, transaction_ref: 'pay_123' }, null, 2) : `<form action="${url}" method="post">\n  <input name="name" required placeholder="Name">\n  <input name="phone" required placeholder="Mobile">\n  <input name="destination" placeholder="Destination">\n  <textarea name="message"></textarea>\n  <input name="website_url" style="display:none" tabindex="-1" autocomplete="off">\n  <input type="hidden" name="campaign" value="Jan offer">\n  <button>Send enquiry</button>\n</form>`}</Code></div>}</Card>}
        <Card title="Email">{d.status.mail ? <Badge tone="green">Connected</Badge> : <div className="note">Email is not connected yet. Quotations can be sent on WhatsApp or by link until MAIL settings are added on the server.</div>}</Card>
        {e && <FormModal title={e.id ? 'Edit source' : 'Add lead source'} width={460} initial={e} onClose={() => setE(null)} fields={[{ k: 'name', label: 'Name', req: true, full: true, ph: 'mahakaldarshan.com contact form' }, { k: 'type', label: 'Type', type: 'select', options: Object.entries(TYPES) }, { k: 'brand_id', label: 'Brand', type: 'select', blank: 'None', options: me.brands.map((b) => [b.id, b.name]) }, { k: 'active', label: 'Active', type: 'check' }]} onSave={async (v) => { const r = await api(`settings/integrations${v.id ? `/${v.id}` : ''}`, { method: v.id ? 'PUT' : 'POST', body: v }); setHow(r.id); toast('Lead source saved'); done(); }} />}
        {x && <Remove what={x.name} path={`settings/integrations/${x.id}`} onClose={() => setX(null)} done={done}>Leads from this source will stop arriving. Existing leads stay.</Remove>}</>;
}

function Whatsapp({ d, done }) {
    const { me } = useApp();
    const [e, setE] = useState(null);
    const [x, setX] = useState(null);
    return <><div className="note">Numbers with a Phone number ID and token from Meta’s WhatsApp Cloud API send and receive inside the CRM. Every other number works in manual mode: the CRM opens WhatsApp with the message ready.</div><section className="card flush"><div className="bar between"><span className="muted">One row per number</span><Btn kind="primary" icon={Plus} onClick={() => setE({ number: '', brand_id: '', user_id: '', department: '', phone_number_id: '', business_account_id: '', token: '' })}>Add number</Btn></div><Table plain rows={d.whatsapp} empty={<Empty title="No numbers added" />} cols={[{ key: 'number', label: 'Number' }, { key: 'brand', label: 'Brand', render: (w) => w.brand?.name ?? '—' }, { key: 'user', label: 'Used by', render: (w) => w.user?.name ?? w.department ?? '—' }, { key: 'status', label: 'Status', render: (w) => <Badge s={w.status}>{{ connected: 'Connected', manual: 'Manual', error: 'Check token' }[w.status]}</Badge> }, { key: 'a', label: '', sort: false, render: (w) => <Acts onEdit={() => setE({ ...w, token: '' })} onDel={() => setX(w)} /> }]} /></section>
        <Card title="Webhook address for Meta"><Code>{`${d.base_url}/api/hooks/meta`}</Code>{!d.status.meta && <p className="muted" style={{ marginTop: 8 }}>Incoming messages start once META_VERIFY_TOKEN and META_APP_SECRET are set on the server.</p>}</Card>
        {e && <FormModal title={e.id ? 'Edit number' : 'Add number'} initial={e} onClose={() => setE(null)} fields={[{ k: 'number', label: 'WhatsApp number', req: true }, { k: 'brand_id', label: 'Brand', type: 'select', blank: 'None', options: me.brands.map((b) => [b.id, b.name]) }, { k: 'user_id', label: 'Used by', type: 'select', blank: 'Shared', options: me.users.map((u) => [u.id, u.name]) }, { k: 'department', label: 'Department' }, { k: 'phone_number_id', label: 'Phone number ID (Meta)' }, { k: 'business_account_id', label: 'Business account ID (Meta)' }, { k: 'token', label: 'Access token', type: 'password', full: true, hint: e.id ? 'Leave empty to keep the saved token' : 'Stored encrypted. Leave empty for manual mode' }]} onSave={async (v) => { const r = await api(`settings/whatsapp${v.id ? `/${v.id}` : ''}`, { method: v.id ? 'PUT' : 'POST', body: v }); r.status === 'error' ? toast('Saved, but Meta did not accept this ID and token.', true) : toast('Number saved'); done(); }} />}
        {x && <Remove what={x.number} path={`settings/whatsapp/${x.id}`} onClose={() => setX(null)} done={done}>Old chats stay in the inbox.</Remove>}</>;
}

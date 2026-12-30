import { Activity, BedDouble, Check as Tick, Clock, Copy, CreditCard, Download, FilePlus2, FileText, MessageCircle, MessageSquare, Pencil, Phone, Plus, RefreshCw, Send, Trash2, UserCheck } from 'lucide-react';
import { useState } from 'react';
import { Link, useNavigate, useParams, useSearchParams } from 'react-router-dom';
import { Page } from '../Shell';
import { api, download, useApi } from '../lib/api';
import { shareQuote } from '../lib/actions';
import { addDays, ago, date, inr, iso, label, localNow, nights, num, pax, phone, shortDate, stamp } from '../lib/format';
import { Badge, BookBadge, Btn, Card, Confirm, Empty, FormModal, Load, Modal, PayBadge, Select, Stage, Table, Tabs, toast, useAction, useApp, useCan } from '../ui';
import { guestFields, tripFields } from './NewQuery';
import { BookingEditor, BookingTable, NewBooking } from './Operations';
import { PaymentForm, VerifyModal } from './Finance';
import { DropModal } from './Trips';

const ICON = { created: Plus, assigned: UserCheck, quote: FileText, itinerary: Pencil, sent: Send, opened: Activity, accepted: Tick, converted: Tick, stage: RefreshCw, comment: MessageSquare, call: Phone, followup: Clock, payment: CreditCard, booking: BedDouble };

export default function Trip() {
    const { id } = useParams();
    const q = useApi(`trips/${id}`);
    return <Load q={q}>{(d) => <Body key={id} d={d} reload={q.reload} />}</Load>;
}

function Body({ d, reload }) {
    const { trip: t, money: m } = d;
    const { me } = useApp();
    const can = useCan();
    const nav = useNavigate();
    const [sp, setSp] = useSearchParams();
    const [modal, setModal] = useState(null);
    const [busy, run] = useAction();
    const tab = sp.get('tab') ?? (can('quotes') || !t.converted_at ? 'basic' : can('operations') ? 'bookings' : 'payments');
    const close = () => setModal(null);
    const latest = t.quotes[0];
    const live = ['converted', 'on_trip', 'past'].includes(t.stage);
    const newQuote = (body) => run(async () => { const x = await api(`trips/${t.id}/quotes`, { method: 'POST', body: body ?? {} }); nav(`/quotes/${x.id}`); });
    const share = (x) => run(async () => { const full = await api(`quotes/${x.id}`); await shareQuote(x, 'whatsapp', full.whatsapp, t.customer.phone); reload(); });
    const chat = () => run(async () => { const c = d.conversation_id ? { id: d.conversation_id } : await api('chats/start', { body: { trip_id: t.id } }); nav(`/inbox?id=${c.id}`); });
    return <Page title={`Trip ${t.code}`} sub={t.code} crumbs={[['Leads & Trips', '/trips']]}>
        <section className="card thead">{d.photo && <img className="ph" src={d.photo} alt="" />}<div className="grow" style={{ minWidth: 240 }}><h2 className="row wrap" style={{ fontSize: 16 }}>{t.code} · {t.customer.name} <Stage s={t.stage} /></h2><div className="muted">{t.destination ?? 'Destination not set'}{t.cities && ` (${t.cities})`} · {t.start_date ? `${shortDate(t.start_date)} to ${date(addDays(t.start_date, t.nights))}` : 'Dates not set'} · {nights(t.nights)} · {pax(t)}{t.child_ages && ` (${t.child_ages} yrs)`} · {t.source} · <a href={`tel:+91${t.customer.phone}`} className="link">{phone(t.customer.phone)}</a></div>
            <div className="tags" style={{ marginTop: 7 }}>{t.brand && <Badge tone="orange">{t.brand.name}</Badge>}<Badge tone="blue">{t.segment.toUpperCase()}</Badge>{(t.tags ?? []).map((x) => <Badge key={x} tone="purple">{x}</Badge>)}{t.hotel_category && <Badge>{t.hotel_category}</Badge>}{t.drop_reason && <Badge tone="red">{t.drop_reason}</Badge>}</div></div>
            <div className="right"><div className="muted small">Package price</div><div style={{ fontSize: 19, fontWeight: 750 }}>{inr(m?.billed ?? latest?.selling)}</div><div className="muted small">Sales: {t.user?.name ?? 'Unassigned'}</div></div>
            <div className="stack tight">{can('leads') && <Btn onClick={() => setModal('edit')}>Edit details</Btn>}{!t.converted_at && t.stage !== 'dropped' && can('leads') && <Btn kind="danger" onClick={() => setModal('drop')}>Drop trip</Btn>}{t.stage === 'dropped' && can('leads') && <Btn disabled={busy} onClick={() => run(async () => { await api(`trips/${t.id}/stage`, { body: { stage: 'in_progress' } }); reload(); }, 'Trip reopened')}>Reopen</Btn>}{live && can('operations', 'finance') && <Btn onClick={() => setModal('amend')}>Amend or cancel</Btn>}</div></section>
        <Tabs value={tab} onChange={(v) => setSp({ tab: v }, { replace: true })} items={[['basic', 'Basic Details'], ['quotes', 'All Quotes', t.quotes.length], t.converted_at && ['bookings', 'Bookings', t.bookings.length], t.converted_at && ['payments', 'Payments'], ['docs', 'Docs / PDF'], ['activity', 'Activities']]} />
        {tab === 'basic' && <div className="grid side-r"><div className="stack"><Quotes {...{ t, can, busy, newQuote, share, setModal }} /><Card title="Requirement" tools={can('communication') && <Btn kind="sm" icon={MessageCircle} disabled={busy} onClick={chat}>Open chat</Btn>}><p className="pre">{t.requirement || 'No requirement noted.'}</p><div className="list" style={{ marginTop: 8 }}>{[['Budget', t.budget], ['Rooms', t.rooms], ['Meal plan', t.meal_plan], ['Vehicle', t.vehicle], ['Email', t.customer.email], ['Alternate phone', t.customer.alt_phone], ['Travel agent', t.agent && `${t.agent.agency_name} · ${t.agent.commission_percent}% commission · ${t.agent.credit_days} days credit`], ['Remarks', t.remarks]].filter((x) => x[1]).map(([k, v]) => <div key={k}><span className="muted">{k}</span><span className="right">{v}</span></div>)}</div></Card>
            <Card title="Enquiry and assignment history"><div className="feed">{t.enquiries.map((e) => <div key={`e${e.id}`}><span className="grow"><b>{e.brand?.name ?? 'No brand'}</b> · {e.source}{e.campaign && ` · ${e.campaign}`} {e.duplicate && <Badge tone="yellow">Repeat</Badge>}<br /><span className="muted small">{stamp(e.created_at)}</span></span></div>)}{t.assignments.map((a) => <div key={`a${a.id}`}><span className="grow">{a.from ? `${a.from.name} → ` : ''}<b>{a.to?.name}</b> <span className="muted">{a.method === 'manual' ? `by ${a.by?.name ?? 'system'}` : 'automatic'}{a.reason && ` · ${a.reason}`}</span><br /><span className="muted small">{stamp(a.created_at)}</span></span></div>)}</div>{d.other_trips.length > 0 && <><h3 style={{ marginTop: 10 }}>Other trips by this guest</h3><div className="list">{d.other_trips.map((o) => <Link key={o.id} to={`/trips/${o.id}`}><span>{o.code} · {o.destination}</span><Stage s={o.stage} /></Link>)}</div></>}</Card></div>
            <TasksCard t={t} reload={reload} /></div>}
        {tab === 'quotes' && <Quotes {...{ t, can, busy, newQuote, share, setModal }} />}
        {tab === 'bookings' && <Card className="flush" title="Bookings" tools={can('operations') && t.stage !== 'cancelled' && <Btn kind="sm" icon={Plus} onClick={() => setModal('booking')}>Add service</Btn>}><BookingTable rows={t.bookings.map((b) => ({ ...b, trip: { id: t.id, code: t.code, customer: t.customer } }))} hideTrip onRow={can('operations') ? (b) => setModal({ booking: b }) : undefined} /></Card>}
        {tab === 'payments' && m && <Payments {...{ t, m, can, reload, setModal }} />}
        {tab === 'docs' && <Docs t={t} m={m} run={run} busy={busy} can={can} />}
        {tab === 'activity' && <Card title="Activity log"><Feed items={t.activities} /></Card>}
        {modal === 'edit' && <FormModal title="Edit trip" sub="Brand and source stay as first received" width={820} initial={{ ...t, ...Object.fromEntries(guestFields.map((f) => [f.k, t.customer[f.k] ?? ''])) }} fields={(x) => [...guestFields, ...tripFields(me, x), { k: 'remarks', label: 'Remarks', type: 'area' }]} onClose={close} onSave={async (x) => { const keys = [...guestFields.map((f) => f.k), ...tripFields(me, { children: 1 }).map((f) => f.k), 'remarks']; await api(`trips/${t.id}`, { method: 'PUT', body: Object.fromEntries(keys.map((k) => [k, x[k] ?? null])) }); toast('Trip updated'); reload(); }} />}
        {modal === 'drop' && <DropModal trip={t} onClose={close} onDone={reload} />}
        {modal === 'amend' && <Amend t={t} m={m} onClose={close} reload={reload} />}
        {modal === 'start' && <StartQuote t={t} onClose={close} go={newQuote} busy={busy} />}
        {modal?.convert && <Confirm title={`Confirm trip with Q${modal.convert.version}?`} yes="Confirm trip" onClose={close} onYes={async () => { await api(`quotes/${modal.convert.id}/convert`, { method: 'POST' }); toast('Trip confirmed. Bookings and receivable are ready.'); reload(); }}>The guest has agreed to {inr(modal.convert.selling)}. This locks the quotation, creates the hotel, cab and activity bookings for operations, and adds the amount to receivables.</Confirm>}
        {modal === 'booking' && <NewBooking trip={t} onClose={close} onDone={reload} />}
        {modal?.booking && <BookingEditor booking={modal.booking} onClose={close} onDone={reload} />}
        {modal?.pay && <PaymentForm trip={{ ...m, id: t.id }} refund={modal.pay === 'refund'} finance={can('finance')} onClose={close} onDone={reload} />}
        {modal?.verify && <VerifyModal payment={modal.verify} onClose={close} onDone={reload} />}
        {modal === 'inst' && <Instalments t={t} m={m} onClose={close} reload={reload} />}
    </Page>;
}

const Quotes = ({ t, can, busy, newQuote, share, setModal }) => <Card title="All quotes"><Table plain rows={t.quotes} empty={<Empty title="No quotation yet">Start from a blank plan, a saved package or an earlier quotation.</Empty>} cols={[
    { key: 'version', label: 'Quote', render: (q) => (can('quotes') ? <Link className="link" to={`/quotes/${q.id}`}>Q{q.version}</Link> : `Q${q.version}`) }, { key: 'created_at', label: 'Created', render: (q) => stamp(q.created_at) }, { key: 'user', label: 'By', render: (q) => q.user?.name ?? '—', value: (q) => q.user?.name },
    { key: 'hotels', label: 'Hotels', sort: false, render: (q) => [...new Set((q.data.hotels ?? []).map((h) => `${h.star}★`))].join(', ') || '—' }, { key: 'cost', label: 'Cost', fmt: 'inr' }, { key: 'selling', label: 'Selling', fmt: 'inr' }, { key: 'status', label: 'Status', render: (q) => <Badge s={q.status}>{label(q.status)}{q.views > 0 && ` · opened ${q.views}×`}</Badge> },
    { key: 'act', label: '', sort: false, render: (q) => !t.converted_at && ['sent', 'draft'].includes(q.status) && can('quotes') && q.selling > 0 && <Btn kind="sm" onClick={() => setModal({ convert: q })}>Confirm</Btn> }]} />
    {can('quotes') && !t.converted_at && <div className="row wrap" style={{ marginTop: 10 }}>{t.quotes[0] && <Btn kind="primary" icon={Copy} disabled={busy} onClick={() => newQuote({ from_quote: t.quotes[0].id })}>New quote (copy Q{t.quotes[0].version})</Btn>}<Btn kind={t.quotes[0] ? '' : 'primary'} icon={FilePlus2} onClick={() => setModal('start')}>{t.quotes[0] ? 'Other start' : 'Create quotation'}</Btn>{t.quotes[0]?.selling > 0 && <Btn kind="wa" icon={MessageCircle} disabled={busy} onClick={() => share(t.quotes[0])}>Send Q{t.quotes[0].version} on WhatsApp</Btn>}</div>}</Card>;

function StartQuote({ t, onClose, go, busy }) {
    const packs = useApi('masters/packages?all=1');
    const old = useApi('quotes?per_page=100');
    const [src, setSrc] = useState('');
    const [pk, setPk] = useState('');
    return <Modal title="Create quotation" sub={`${t.code} · ${t.destination ?? ''} · ${nights(t.nights)}`} onClose={onClose} width={520}><div className="stack">
        <Card title="Custom itinerary"><div className="row between"><span className="muted">Start with an empty {nights(t.nights)} plan.</span><Btn kind="primary" disabled={busy} onClick={() => go()}>Start</Btn></div></Card>
        <Card title="Saved package"><div className="row"><div className="grow"><Select blank="Select package" value={pk} onChange={(e) => setPk(e.target.value)} options={(packs.data ?? []).map((p) => [p.id, `${p.name} · ${nights(p.nights)}`])} /></div><Btn disabled={!pk || busy} onClick={() => go({ package_id: pk })}>Use</Btn></div></Card>
        <Card title="Existing quotation"><div className="row"><div className="grow"><Select blank="Select quotation" value={src} onChange={(e) => setSrc(e.target.value)} options={(old.data?.page.data ?? []).map((x) => [x.id, `${x.trip.code} Q${x.version} · ${x.trip.destination} · ${x.trip.customer.name}`])} /></div><Btn disabled={!src || busy} onClick={() => go({ from_quote: src })}>Copy</Btn></div></Card></div></Modal>;
}

function TasksCard({ t, reload }) {
    const { me } = useApp();
    const can = useCan();
    const [text, setText] = useState('');
    const [busy, run] = useAction();
    const [modal, setModal] = useState(null);
    const post = (type) => text.trim() && run(async () => { await api(`trips/${t.id}/comment`, { body: { text, type } }); setText(''); reload(); }, type === 'call' ? 'Call logged' : 'Comment added');
    return <Card title="Tasks, follow-ups and comments"><div className="feed">{t.tasks.slice(0, 8).map((x) => { const late = !x.done_at && new Date(x.due_at) < new Date(); return <div key={x.id}><span className="grow"><b className={x.done_at ? 'muted' : ''}>{x.title}</b><br /><span className="muted small">{ago(x.due_at)} · {x.user?.name}{x.outcome && ` · ${x.outcome}`}</span></span>{x.done_at ? <Badge tone="green">Done</Badge> : <><Badge tone={late ? 'red' : 'orange'}>{late ? 'Overdue' : 'Open'}</Badge><Btn kind="sm" icon={Tick} aria-label="Mark done" onClick={() => setModal(x)} /></>}</div>; })}
        {t.activities.filter((a) => ['comment', 'call'].includes(a.type)).slice(0, 6).map((a) => <div key={`c${a.id}`}><span className="fi">{a.type === 'call' ? <Phone size={13} /> : <MessageSquare size={13} />}</span><span className="grow pre">{a.text}<br /><span className="muted small">{ago(a.created_at)} · {a.user?.name}</span></span></div>)}</div>
        <textarea className="input" style={{ marginTop: 10 }} aria-label="Add comment or call note" placeholder="Add comment or call note…" value={text} onChange={(e) => setText(e.target.value)} /><div className="row wrap" style={{ marginTop: 8 }}><Btn disabled={busy || !text.trim()} onClick={() => post('comment')}>Add comment</Btn><Btn icon={Phone} disabled={busy || !text.trim()} onClick={() => post('call')}>Log call</Btn><Btn icon={Clock} onClick={() => setModal('new')}>Set reminder</Btn></div>
        {modal === 'new' && <TaskForm trip={t} users={can('assign') ? me.users : null} onClose={() => setModal(null)} onDone={reload} />}{modal?.id && <DoneForm task={modal} onClose={() => setModal(null)} onDone={reload} />}</Card>;
}
export const TaskForm = ({ trip, users, onClose, onDone }) => <FormModal title="Set reminder" width={460} initial={{ title: trip ? `Follow up with ${trip.customer.name}` : '', due_at: localNow(new Date(Date.now() + 3600e3)), user_id: '' }} onClose={onClose} fields={[{ k: 'title', label: 'What to do', req: true, full: true }, { k: 'due_at', label: 'When', type: 'datetime-local', req: true }, users && { k: 'user_id', label: 'For', type: 'select', blank: trip ? 'Trip owner' : 'Me', options: users.filter((u) => u.active).map((u) => [u.id, u.name]) }]} onSave={async (d) => { await api('tasks', { body: { ...d, trip_id: trip?.id, type: trip ? 'followup' : 'task' } }); toast('Reminder set'); onDone(); }} />;
export const DoneForm = ({ task, onClose, onDone }) => <FormModal title={task.title} sub="Record the outcome" width={460} saveLabel="Mark done" initial={{ outcome: '', next_at: '' }} onClose={onClose} fields={[{ k: 'outcome', label: 'Outcome', type: 'area', ph: 'Wants 4 star option' }, { k: 'next_at', label: 'Next follow-up (optional)', type: 'datetime-local', full: true }]} onSave={async (d) => { await api(`tasks/${task.id}/done`, { body: d }); toast('Follow-up saved'); onDone(); }} />;

const Feed = ({ items }) => <div className="feed">{items.map((a) => { const I = ICON[a.type] ?? Activity; return <div key={a.id}><span className="fi"><I size={13} /></span><span className="grow pre">{a.text}<br /><span className="muted small">{stamp(a.created_at)}{a.user && ` · ${a.user.name}`}</span></span></div>; })}</div>;

function Payments({ t, m, can, reload, setModal }) {
    const fin = can('finance');
    const Line = ({ k, v, big, tone }) => <div><span>{k}</span><b className={`num ${big ? 'big' : ''} ${tone ?? ''}`}>{inr(v)}</b></div>;
    return <div className="grid side-r"><div className="stack"><Card className="flush" title="Payments" tools={<>{(can('leads') || fin) && m.outstanding > 0 && <Btn kind="primary sm" icon={Plus} onClick={() => setModal({ pay: 'in' })}>Record payment</Btn>}{fin && m.outstanding < 0 && <Btn kind="sm" onClick={() => setModal({ pay: 'refund' })}>Record refund</Btn>}</>}><Table plain rows={t.payments.filter((p) => p.direction !== 'out')} empty={<Empty title="No payment recorded" />} cols={[
        { key: 'paid_at', label: 'Date', fmt: 'date' }, { key: 'direction', label: 'Type', render: (p) => (p.direction === 'refund' ? 'Refund' : 'Received') }, { key: 'amount', label: 'Amount', fmt: 'inr' }, { key: 'mode', label: 'Mode' }, { key: 'txn_ref', label: 'Reference' }, { key: 'status', label: 'Status', render: (p) => <PayBadge s={p.status} /> },
        { key: 'a', label: '', sort: false, render: (p) => <span className="row">{p.proof && <a className="link" href={`/api/files/${p.proof}`} target="_blank" rel="noreferrer">Proof</a>}{p.status === 'verified' && <Btn kind="sm" onClick={() => download(`payments/${p.id}/receipt`).catch((e) => toast(e.message, true))}>Receipt</Btn>}{p.status === 'pending' && fin && <Btn kind="sm" onClick={() => setModal({ verify: p })}>Verify</Btn>}</span> }]} /></Card>
        <Card title="Payment schedule" tools={fin && <Btn kind="sm" icon={Pencil} onClick={() => setModal('inst')}>Edit</Btn>}><div className="list">{t.instalments.map((i) => <div key={i.id}><span>{i.label}<br /><span className="muted small">Due {date(i.due_date)}</span></span><b className="num">{inr(i.amount)}</b></div>)}</div></Card>
        {t.amendments.length > 0 && <Card title="Changes and cancellation"><div className="feed">{t.amendments.map((a) => <div key={a.id}><span className="grow"><b>{label(a.type)}</b>: {a.reason}<br /><span className="muted small">{stamp(a.created_at)} · {a.user?.name}</span></span><span className="num">{inr(a.old_amount)} → {inr(a.new_amount)}</span></div>)}</div></Card>}</div>
        <div className="stack"><Card title="Customer account" tools={<PayBadge s={m.state} />}><div className="sum"><Line k="Package and extras" v={m.billed} /><Line k="Received" v={m.received} />{m.in_verification > 0 && <Line k="Waiting for verification" v={m.in_verification} />}<Line k={m.outstanding < 0 ? 'Refund due' : 'Outstanding'} v={Math.abs(m.outstanding)} big tone={m.outstanding > 0 ? 'accent' : ''} /></div></Card>
            {fin && <Card title="Trip profit" tools={<Badge tone={m.costs_final ? 'green' : 'yellow'}>{m.costs_final ? 'All costs confirmed' : 'Costs still open'}</Badge>}><div className="sum"><Line k="Package excluding tax" v={m.revenue} /><Line k="Hotel" v={m.hotel_cost} /><Line k="Transport" v={m.transport_cost} /><Line k="Activities and services" v={m.other_cost} /><Line k="Agent commission" v={m.commission} /><Line k="Other expenses" v={m.expenses} /><Line k="Recorded cost" v={m.spent} /><Line k="Estimated profit" v={m.estimated_profit} />{m.costs_final && <><Line k="Actual profit" v={m.actual_profit} big tone={m.actual_profit < 0 ? 'c-red' : 'c-green'} /><div><span>Margin</span><b>{m.margin}%</b></div></>}</div></Card>}</div></div>;
}

function Docs({ t, m, run, busy, can }) {
    const get = (p) => run(() => download(p));
    const Doc = ({ n, s, p, href }) => <div><span className="row"><FileText size={16} color="#c75f00" /><span>{n}<br /><span className="muted small">{s}</span></span></span>{href ? <a className="btn sm" href={href} target="_blank" rel="noreferrer">Open</a> : <Btn kind="sm" icon={Download} disabled={busy} onClick={() => get(p)}>PDF</Btn>}</div>;
    const list = [...t.quotes.filter((q) => q.selling > 0).map((q) => <Doc key={`q${q.id}`} n={`Quotation Q${q.version}`} s={`${inr(q.selling)} · ${label(q.status)}`} p={`quotes/${q.id}/pdf`} />), m && <Doc key="inv" n="Invoice" s={inr(m.billed)} p={`trips/${t.id}/invoice`} />, ...(can('operations') ? t.bookings.filter((b) => b.voucher_no && b.status !== 'cancelled').map((b) => <Doc key={`v${b.id}`} n={`Voucher · ${b.title}`} s={b.voucher_no} p={`bookings/${b.id}/voucher`} />) : []),
        ...t.payments.filter((p) => p.status === 'verified' && p.direction !== 'out').map((p) => <Doc key={`r${p.id}`} n={p.direction === 'refund' ? 'Refund receipt' : 'Payment receipt'} s={`${inr(p.amount)} · ${date(p.paid_at)}`} p={`payments/${p.id}/receipt`} />), ...t.payments.filter((p) => p.proof && p.direction !== 'out').map((p) => <Doc key={`p${p.id}`} n="Payment proof" s={`${inr(p.amount)} · ${date(p.paid_at)}`} href={`/api/files/${p.proof}`} />)].filter(Boolean);
    return <Card title="Documents">{list.length ? <div className="list">{list}</div> : <Empty title="Documents appear here once a quotation is ready" />}</Card>;
}

const Amend = ({ t, m, onClose, reload }) => <FormModal title={`Amend or cancel ${t.code}`} width={560} saveLabel="Save change" initial={{ type: 'amendment', new_amount: t.package_amount, start_date: t.start_date ?? '', reason: '' }} onClose={onClose} fields={(d) => [{ k: 'type', label: 'Change', type: 'select', options: [['amendment', 'Amend trip'], ['cancellation', 'Cancel trip']], on: (v) => ({ type: v, new_amount: v === 'cancellation' ? 0 : t.package_amount }) }, { k: 'new_amount', label: d.type === 'cancellation' ? 'Cancellation charge kept' : 'New package amount', type: 'number', min: 0, req: true }, d.type === 'amendment' && { k: 'start_date', label: 'Start date', type: 'date', hint: 'All bookings move by the same number of days' }, { k: 'reason', label: 'Reason', type: 'area', req: true },
    { k: 'n', type: 'node', node: <div className="note">{num(m.received) > num(d.new_amount) ? <>Refund due to the customer: <b>{inr(m.received - d.new_amount)}</b>.</> : <>Balance to collect: <b>{inr(d.new_amount - m.received)}</b>.</>}{d.type === 'cancellation' && ' Confirmed bookings stay open so operations can enter each supplier’s cancellation charge.'}</div> }]}
    onSave={async (d) => { await api(`trips/${t.id}/amend`, { body: { ...d, start_date: d.type === 'amendment' && d.start_date ? d.start_date : undefined } }); toast(d.type === 'cancellation' ? 'Trip cancelled' : 'Trip amended'); reload(); }} />;

function Instalments({ t, m, onClose, reload }) {
    const [rows, set] = useState(t.instalments.map((i) => ({ label: i.label, amount: i.amount, due_date: i.due_date ?? iso() })));
    const [busy, run] = useAction();
    const left = m.billed - rows.reduce((a, r) => a + num(r.amount), 0);
    const put = (i, k, v) => set(rows.map((r, j) => (i === j ? { ...r, [k]: v } : r)));
    return <Modal title="Payment schedule" sub={`Total ${inr(m.billed)}`} onClose={onClose} footer={<><Btn onClick={onClose}>Cancel</Btn><Btn kind="primary" disabled={busy || Math.abs(left) > 1} onClick={async () => { if (await run(() => api(`finance/trips/${t.id}/instalments`, { method: 'PUT', body: { rows } }), 'Schedule saved')) { onClose(); reload(); } }}>Save</Btn></>}>
        {rows.map((r, i) => <div className="row" key={i}><input className="input" aria-label="Label" value={r.label} onChange={(e) => put(i, 'label', e.target.value)} /><input className="input" aria-label="Amount" type="number" value={r.amount} onChange={(e) => put(i, 'amount', e.target.value)} /><input className="input" aria-label="Due date" type="date" value={r.due_date} onChange={(e) => put(i, 'due_date', e.target.value)} /><Btn kind="ghost sm" icon={Trash2} aria-label="Remove" onClick={() => set(rows.filter((_, j) => j !== i))} /></div>)}
        <div className="row between"><Btn kind="sm" icon={Plus} onClick={() => set([...rows, { label: `Instalment ${rows.length + 1}`, amount: Math.max(0, left), due_date: iso() }])}>Add instalment</Btn><span className={Math.abs(left) > 1 ? 'c-red' : 'c-green'}>{Math.abs(left) > 1 ? `${inr(Math.abs(left))} ${left > 0 ? 'left to schedule' : 'too much'}` : 'Total matches'}</span></div></Modal>;
}

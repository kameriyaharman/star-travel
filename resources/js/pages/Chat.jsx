import { ArrowLeft, Paperclip, Plus, Send, StickyNote } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { Link, useSearchParams } from 'react-router-dom';
import { Page } from '../Shell';
import { api, qs, toForm, useApi } from '../lib/api';
import { ago, phone, stamp } from '../lib/format';
import { Avatar, Badge, Btn, Dot, Empty, FormModal, Load, SearchBox, Select, Stage, toast, useAction, useApp, useCan, useDebounced } from '../ui';
import { TaskForm } from './Trip';

const useEvery = (fn, ms) => { const r = useRef(fn); r.current = fn; useEffect(() => { const t = setInterval(() => !document.hidden && r.current(), ms); return () => clearInterval(t); }, [ms]); };

export default function Chat() {
    const { me } = useApp();
    const can = useCan();
    const [sp, setSp] = useSearchParams();
    const id = sp.get('id');
    const [f, set] = useState({ q: '', brand_id: '', user_id: '', unread: '' });
    const s = useDebounced(f.q);
    const list = useApi(`chats?${qs({ ...f, q: s })}`);
    const [add, setAdd] = useState(false);
    useEvery(list.reload, 12000);
    return <Page title="WhatsApp Inbox" sub="All brand numbers in one place"><div className="card bar"><SearchBox value={f.q} onChange={(v) => set({ ...f, q: v })} placeholder="Search name or phone" /><Select aria-label="Brand" blank="Brand: All" options={me.brands.map((b) => [b.id, b.name])} value={f.brand_id} onChange={(e) => set({ ...f, brand_id: e.target.value })} />{can('all_trips') && <Select aria-label="Team member" blank="Everyone" options={[['none', 'Unassigned'], ...me.users.filter((u) => u.takes_leads).map((u) => [u.id, u.name])]} value={f.user_id} onChange={(e) => set({ ...f, user_id: e.target.value })} />}<Btn kind={f.unread ? 'primary' : ''} aria-pressed={!!f.unread} onClick={() => set({ ...f, unread: f.unread ? '' : 1 })}>Unread</Btn><Btn icon={Plus} onClick={() => setAdd(true)}>Log a chat</Btn></div>
        <section className={`card chat ${id ? 'open' : ''}`}><div className="left"><div className="convs"><Load q={list}>{(d) => (d.length ? d.map((c) => <button type="button" key={c.id} className={`conv ${String(c.id) === id ? 'on' : ''}`} onClick={() => setSp({ id: c.id })}><Avatar name={c.customer.name} /><span className="grow"><span className="row between"><b className="ellip">{c.customer.name}</b><span className="muted small">{ago(c.last_message_at)}</span></span><span className="row between"><span className="muted small ellip">{c.last_text ?? 'No message yet'}</span>{c.unread > 0 && <Badge tone="green">{c.unread}</Badge>}</span><span className="row small muted">{c.brand && <><Dot c={c.brand.color} />{c.brand.name}</>}</span></span></button>) : <Empty title="No chats" />)}</Load></div></div>
            {id ? <Thread key={id} id={id} back={() => setSp({})} onChange={list.reload} /> : <><div className="mid"><Empty title="Select a chat" /></div><div className="who" /></>}</section>
        {add && <FormModal title="Log a WhatsApp chat" sub="For numbers that are not connected yet. The guest is added as a lead." initial={{ name: '', phone: '', brand_id: '', body: '' }} onClose={() => setAdd(false)} fields={[{ k: 'name', label: 'Name', req: true }, { k: 'phone', label: 'Phone', type: 'tel', req: true }, { k: 'brand_id', label: 'Brand', type: 'select', blank: 'Select', options: me.brands.map((b) => [b.id, b.name]) }, { k: 'body', label: 'Message from guest', type: 'area', req: true }]} onSave={async (d) => { await api('chats/manual', { body: d }); toast('Chat saved'); list.reload(); }} />}</Page>;
}

function Thread({ id, back, onChange }) {
    const { me } = useApp();
    const can = useCan();
    const q = useApi(`chats/${id}`);
    const [text, setText] = useState('');
    const [kind, setKind] = useState('out');
    const [file, setFile] = useState(null);
    const [busy, run] = useAction();
    const [task, setTask] = useState(false);
    const end = useRef();
    useEvery(q.reload, 6000);
    const n = q.data?.messages.at(-1)?.id;
    useEffect(() => { if (end.current) end.current.scrollTop = end.current.scrollHeight; }, [n]);
    useEffect(() => { n && onChange(); }, [n]); // eslint-disable-line
    if (!q.data) return <><div className="mid"><Load q={q}>{() => null}</Load></div><div className="who" /></>;
    const { conversation: c, messages, live, next_task: next } = q.data;
    const send = () => run(async () => {
        const win = kind === 'out' && !live ? window.open('', '_blank') : null; // opened on the tap so phones allow it
        try { const r = await api(`chats/${id}/messages`, { body: file ? toForm({ body: text, kind, file }) : { body: text, kind } }); if (r.link && win) win.location.href = r.link; else win?.close(); if (r.message.status === 'failed') toast('WhatsApp did not accept this message.', true); } catch (e) { win?.close(); throw e; }
        setText(''); setFile(null); q.reload(); onChange();
    });
    return <><div className="mid"><div className="bar" style={{ borderBottom: '1px solid var(--line)' }}><Btn kind="ghost" className="burger" icon={ArrowLeft} aria-label="Back to chats" onClick={back} /><span className="grow"><b>{c.customer.name}</b><br /><span className="muted small">{phone(c.customer.phone)}{c.brand && ` · ${c.brand.name}`}</span></span>{can('assign') ? <Select aria-label="Assigned to" blank="Unassigned" options={me.users.filter((u) => u.active).map((u) => [u.id, u.name])} value={c.user_id} onChange={(e) => e.target.value && run(async () => { await api(`chats/${id}/assign`, { body: { user_id: e.target.value } }); q.reload(); onChange(); }, 'Chat assigned')} /> : null}</div>
        <div className="msgs" ref={end}>{messages.map((m) => <div key={m.id} className={`msg ${m.direction}`}>{m.body}{m.attachment && <a className="link" style={{ display: 'block' }} href={`/api/files/${m.attachment}`} target="_blank" rel="noreferrer">Open attachment</a>}<small>{m.direction !== 'in' && m.user && `${m.user.name} · `}{stamp(m.created_at)}{m.status && ` · ${{ logged: 'opened in WhatsApp', failed: 'not sent' }[m.status] ?? m.status}`}</small></div>)}{!messages.length && <Empty title="No messages yet" />}</div>
        <div style={{ padding: 10, borderTop: '1px solid var(--line)' }} className="stack">{!live && kind === 'out' && <span className="muted small">This number is not on the WhatsApp API. Send opens WhatsApp with your text ready, and the message is saved here.</span>}{file && <span className="row small">{file.name}<Btn kind="ghost sm" onClick={() => setFile(null)}>Remove</Btn></span>}
            <div className="row" style={{ alignItems: 'flex-end' }}><textarea className="input" style={{ minHeight: 40, height: 40 }} aria-label="Message" placeholder={{ out: 'Type a message', note: 'Internal note, guest will not see it', in: 'Paste the guest’s reply' }[kind]} value={text} onChange={(e) => setText(e.target.value)} onKeyDown={(e) => { if (e.key === 'Enter' && !e.shiftKey && (text.trim() || file)) { e.preventDefault(); send(); } }} /><label className="btn icon" aria-label="Attach file" title="Attach file"><Paperclip size={15} /><input type="file" hidden accept="image/*,application/pdf" onChange={(e) => setFile(e.target.files[0])} /></label><Btn kind="wa" icon={Send} aria-label="Send" disabled={busy || (!text.trim() && !file)} onClick={send} /></div>
            <div className="row wrap"><Select aria-label="Message type" style={{ width: 150 }} options={[['out', 'To guest'], ['note', 'Internal note'], ...(live ? [] : [['in', 'Guest’s reply']])]} value={kind} onChange={(e) => setKind(e.target.value)} />{kind === 'note' && <StickyNote size={14} />}<Btn kind="sm" onClick={() => { setKind('out'); setText(me.templates.followup.replaceAll('{name}', c.customer.name).replaceAll('{destination}', c.trip?.destination ?? '').replaceAll('{brand}', c.brand?.name ?? me.org.name)); }}>Follow-up text</Btn></div></div></div>
        <div className="who" style={{ padding: 14, overflow: 'auto', gap: 12 }}><h2>Lead details</h2>{c.trip ? <><div className="row wrap"><Link className="link" to={`/trips/${c.trip.id}`}>{c.trip.code}</Link><Stage s={c.trip.stage} /></div><div className="sum">{[['Destination', c.trip.destination], ['Travel date', c.trip.start_date], ['Travellers', `${c.trip.adults}A ${c.trip.children ? `+ ${c.trip.children}C` : ''}`], ['Sales', c.trip.user?.name ?? 'Unassigned'], ['Source', c.trip.source]].map(([k, v]) => <div key={k}><span className="muted">{k}</span><span>{v || '—'}</span></div>)}</div><div className="stack tight" style={{ gap: 8 }}><Btn to={`/trips/${c.trip.id}?tab=quotes`}>Quotes</Btn><Btn onClick={() => setTask(true)}>Set follow-up</Btn></div>{next && <div className="note">Next: {next.title}<br /><b>{stamp(next.due_at)}</b></div>}</> : <span className="muted">No trip linked.</span>}</div>
        {task && <TaskForm trip={{ ...c.trip, customer: c.customer }} onClose={() => setTask(false)} onDone={q.reload} />}</>;
}

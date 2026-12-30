export const num = (v) => Number(v) || 0;
export const inr = (v) => (v === null || v === undefined || v === '' ? '—' : `${v < 0 ? '−' : ''}₹${Math.abs(Math.round(num(v))).toLocaleString('en-IN')}`);
const parse = (v) => (v ? new Date(/^\d{4}-\d{2}-\d{2}$/.test(v) ? `${v}T00:00:00` : v) : null);
export const date = (v) => (v ? parse(v).toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric' }) : '—');
export const shortDate = (v) => (v ? parse(v).toLocaleDateString('en-GB', { day: 'numeric', month: 'short' }) : '—');
export const time = (v) => parse(v).toLocaleTimeString('en-IN', { hour: 'numeric', minute: '2-digit' });
export const iso = (d = new Date()) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
export const addDays = (v, n) => { const d = parse(v); d.setDate(d.getDate() + n); return iso(d); };
export const localNow = (d = new Date()) => `${iso(d)}T${String(d.getHours()).padStart(2, '0')}:${String(d.getMinutes()).padStart(2, '0')}`;
export const ago = (v) => {
    if (!v) return '—';
    const day = iso(parse(v));
    if (day === iso()) return `Today ${time(v)}`;
    if (day === addDays(iso(), -1)) return 'Yesterday';
    return shortDate(v);
};
export const stamp = (v) => (v ? `${shortDate(v)}, ${time(v)}` : '—');
export const nights = (n) => `${num(n)}N/${num(n) + 1}D`;
export const pax = (t) => `${num(t.adults)}A${num(t.children) ? ` + ${t.children}C` : ''}`;
export const label = (s) => (s ? s.replace(/_/g, ' ').replace(/^./, (c) => c.toUpperCase()) : '—');
export const phone = (p) => (p?.length === 10 ? `${p.slice(0, 5)} ${p.slice(5)}` : p || '—');
export const initials = (n = '') => n.split(' ').slice(0, 2).map((x) => x[0]).join('').toUpperCase();
export const month = () => ({ from: iso(new Date(new Date().getFullYear(), new Date().getMonth(), 1)), to: iso(new Date(new Date().getFullYear(), new Date().getMonth() + 1, 0)) });

export const STAGES = { new: 'New Query', in_progress: 'In Progress', quote_sent: 'Quote Sent', converted: 'Converted', on_trip: 'On Trip', past: 'Past Trips', dropped: 'Dropped', cancelled: 'Cancelled' };
export const BOOKING = { pending: 'Pending', enquiry_sent: 'Enquiry sent', on_hold: 'On hold', confirmed: 'Confirmed', checked_in: 'Checked in', checked_out: 'Checked out', changed: 'Changed', cancelled: 'Cancelled' };
export const PAY = { paid: 'Paid', partial: 'Partially paid', unpaid: 'Unpaid', upcoming: 'Upcoming', verification: 'Under verification', disputed: 'Disputed', pending: 'To verify', verified: 'Verified', rejected: 'Rejected' };
export const TONE = {
    new: 'grey', in_progress: 'orange', quote_sent: 'blue', converted: 'green', on_trip: 'purple', past: 'grey', dropped: 'red', cancelled: 'red',
    pending: 'yellow', enquiry_sent: 'blue', on_hold: 'orange', confirmed: 'green', checked_in: 'purple', checked_out: 'grey', changed: 'orange',
    paid: 'green', partial: 'orange', unpaid: 'red', upcoming: 'blue', verification: 'yellow', disputed: 'purple', verified: 'green', rejected: 'red',
    draft: 'grey', sent: 'blue', revised: 'grey', accepted: 'green', review: 'yellow', connected: 'green', manual: 'grey', error: 'red',
};

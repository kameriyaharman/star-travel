import { api } from './api';
import { toast } from '../ui';

/** Open WhatsApp with a ready message. The window opens first so phones do not block it. */
export const openWhatsApp = (phone, text) => window.open(`https://wa.me/${phone?.length === 10 ? '91' : ''}${phone}?text=${encodeURIComponent(text)}`, '_blank', 'noopener');
export async function shareQuote(q, via, message, phone, extra) {
    await api(`quotes/${q.id}/send`, { body: { via, ...extra } });
    if (via === 'whatsapp') openWhatsApp(phone, message);
    if (via === 'link') { await navigator.clipboard?.writeText(`${window.location.origin}/q/${q.token}`).catch(() => {}); toast('Web link copied'); }
    if (via === 'email') toast('Email sent with the PDF');
}

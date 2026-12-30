// Live preview of QuoteService::price in PHP. The server recalculates on every save.
const n = (v) => Math.max(0, Number(v) || 0);
const or = (v, d) => (v === undefined || v === null ? d : v);
const r2 = (v) => Math.round((v + Number.EPSILON) * 100) / 100;

export const hotelTotal = (h) => (n(or(h.rooms, 1)) * n(h.double) + n(h.aweb_qty) * n(h.aweb) + n(h.cweb_qty) * n(h.cweb) + n(h.cwoeb_qty) * n(h.cwoeb)) * n(or(h.nights, 1)) + n(h.special_cost);

export function price(d) {
    const sum = (rows, f) => (rows ?? []).reduce((a, x) => a + f(x), 0);
    const part = {
        hotels: sum(d.hotels, hotelTotal),
        transport: sum(d.transport, (t) => n(t.cost) * n(or(t.qty, 1))),
        activities: sum(d.activities, (a) => n(a.price) * n(or(a.qty, 1))),
        others: sum(d.others, (o) => n(o.cost)),
    };
    const cost = part.hotels + part.transport + part.activities + part.others;
    const p = d.pricing ?? {};
    const pax = Math.max(1, (Number(d.adults) || 1) + (Number(d.children) || 0) - (Number(d.foc) || 0));
    const percent = (p.markup_type ?? 'percent') === 'percent';
    const v = n(p.markup_value);
    let markup;
    if (p.strategy === 'component') markup = Object.entries(part).reduce((a, [k, c]) => a + (percent ? (c * n(p.component?.[k])) / 100 : n(p.component?.[k])), 0);
    else if (p.strategy === 'person') markup = percent ? (cost * v) / 100 : v * pax;
    else markup = percent ? (cost * v) / 100 : v;
    markup = r2(markup);
    const discount = Math.min(n(p.discount), cost + markup);
    const net = cost + markup - discount;
    const tax = r2(((p.tax_on === 'markup' ? Math.max(0, markup - discount) : net) * n(p.gst)) / 100);
    const before = net + tax;
    const step = Math.max(1, parseInt(p.rounding, 10) || 1);
    const selling = Math.ceil(r2(before) / step) * step;
    return { part, cost, markup, discount, net, tax, before, selling, pax, profit: r2(selling - tax - cost), markupPercent: cost > 0 ? ((markup - discount) / cost) * 100 : 0 };
}

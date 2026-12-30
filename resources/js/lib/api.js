import { useCallback, useEffect, useRef, useState } from 'react';

const cookie = (n) => decodeURIComponent(document.cookie.match(new RegExp(`(?:^|; )${n}=([^;]*)`))?.[1] ?? '');

export async function api(path, { method, body, raw } = {}) {
    const form = body instanceof FormData;
    const res = await fetch(`/api/${path}`, {
        method: method ?? (body ? 'POST' : 'GET'),
        credentials: 'same-origin',
        headers: { Accept: 'application/json', 'X-XSRF-TOKEN': cookie('XSRF-TOKEN'), ...(body && !form ? { 'Content-Type': 'application/json' } : {}) },
        body: body ? (form ? body : JSON.stringify(body)) : undefined,
    }).catch(() => { throw new Error('No connection. Check your internet and try again.'); });
    if (raw && res.ok) return res;
    const data = await res.json().catch(() => null);
    if (!res.ok) {
        if (res.status === 401 && path !== 'login' && path !== 'me') window.dispatchEvent(new Event('signed-out'));
        const err = new Error(Object.values(data?.errors ?? {})[0]?.[0] ?? { 413: 'This file is too large.', 419: 'Your session expired. Reload the page.', 429: 'Too many attempts. Wait a minute and try again.' }[res.status] ?? data?.message ?? 'Something went wrong. Please try again.');
        err.status = res.status;
        err.fields = data?.errors ?? {};
        throw err;
    }
    return data;
}

export const qs = (o) => new URLSearchParams(Object.entries(o).filter(([, v]) => v !== '' && v !== null && v !== undefined && v !== false)).toString();

/** Load an endpoint and keep the previous data on screen while it refreshes. */
export function useApi(path) {
    const [state, set] = useState({ data: null, error: null, loading: true });
    const turn = useRef(0);
    const load = useCallback(async () => {
        if (!path) return;
        const id = ++turn.current;
        set((s) => ({ ...s, loading: true }));
        try {
            const data = await api(path);
            if (id === turn.current) set({ data, error: null, loading: false });
        } catch (error) {
            if (id === turn.current) set((s) => ({ ...s, error, loading: false }));
        }
    }, [path]);
    useEffect(() => { load(); return () => { turn.current++; }; }, [load]);
    return { ...state, reload: load };
}

export async function download(path) {
    const res = await api(path, { raw: true });
    const name = /filename="?([^";]+)/.exec(res.headers.get('content-disposition') ?? '')?.[1] ?? 'file.pdf';
    save(await res.blob(), name);
}

export function save(blob, name) {
    const a = document.createElement('a');
    a.href = URL.createObjectURL(blob);
    a.download = name;
    a.click();
    setTimeout(() => URL.revokeObjectURL(a.href), 5000);
}

export function toForm(o) {
    const f = new FormData();
    Object.entries(o).forEach(([k, v]) => { if (v !== null && v !== undefined && v !== '') f.append(k, v); });
    return f;
}

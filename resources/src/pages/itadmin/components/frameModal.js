/**
 * IT Admin's frame modal (2026-12-12, HTD-IT's `admin.include.frame-modal`): a related record always opens in a modal
 * that loads the Murano page itself with ?embed=1 (no menu, no top bar), never on another page.
 *
 *   import { openFrame } from './components/frameModal';
 *   openFrame('/itadmin/assets?open=12', { title: 'Device', form: true });
 *
 * Rules copied from HTD-IT:
 *  - links clicked inside the frame stay inside it (embed=1 is added by the embedded page's router guard);
 *  - closing (✕, Esc, backdrop) on a page other than the one it opened -- and not a form -- goes back to that first page;
 *  - any successful save inside marks it saved; after closing, the page behind reloads its lists (`it:frame-saved`);
 *  - ⤢ full screen, remembered (localStorage itFrameFull);
 *  - ctxLocation = the current IT location (localStorage itCurrentLocation) unless the URL already has a location.
 * Nested frames: an embedded page opens its own frame in the TOP window (window.top.__itFrame), so modals stack once.
 */
import { reactive } from 'vue';

// One stack per window even if this module ends up in two build chunks (seen 2026-12-12: the ISP form's frames never showed).
export const frameState = window.__itFrameState || (window.__itFrameState = reactive({ stack: [] }));

function withEmbed(url) {
    // The SPA lives under /next/ (router base): a bare /itadmin/... would be redirected there and the frame would take it
    // for "left its page" and close at once.
    if (url.startsWith('/') && !url.startsWith('/next/')) url = '/next' + url;
    const u = new URL(url, window.location.origin);
    u.searchParams.set('embed', '1');
    const loc = localStorage.getItem('itCurrentLocation');
    if (loc && !u.searchParams.has('location') && !u.searchParams.has('ctxLocation')) u.searchParams.set('ctxLocation', loc);
    return u.pathname + u.search + u.hash;
}

export function openFrame(url, opts = {}) {
    const top = window.top !== window && window.top.__itFrame ? window.top.__itFrame : null;
    if (top) return top.open(url, opts);
    frameState.stack.push({ id: Date.now() + Math.random(), url: withEmbed(url), first: withEmbed(url), title: opts.title || '',
        form: !!opts.form, saved: false, onSaved: opts.onSaved || null });
}

export function closeFrame() {
    const f = frameState.stack.pop();
    if (!f) return;
    if (f.saved) {
        if (typeof f.onSaved === 'function') f.onSaved(f.url);
        window.dispatchEvent(new CustomEvent('it:frame-saved', { detail: { url: f.url } }));
    }
}

/** Called from inside an embedded page after a successful save (useFrameSaved). */
export function markFrameSaved() {
    try {
        const top = window.top;
        if (top !== window && top.__itFrame) top.__itFrame.saved();
    } catch (e) { /* cross-origin: nothing to tell */ }
}

/** True when this page runs inside the frame modal. */
export const inFrame = () => new URLSearchParams(window.location.search).get('embed') === '1';

window.__itFrame = {
    open: (url, opts) => openFrame(url, opts),
    close: () => closeFrame(),
    saved: () => { const f = frameState.stack[frameState.stack.length - 1]; if (f) f.saved = true; },
};

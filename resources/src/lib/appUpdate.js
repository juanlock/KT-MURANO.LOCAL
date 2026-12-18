/**
 * "Actualizar" also brings the newest version of the screens (user, 2026-12-18): the page's own HTML is fetched again
 * (no cache) and, when its app script (content-hashed, e.g. /js/app.Ez6ysJ3U.js) is not the one this tab loaded, a
 * deploy happened since -- the page reloads instead of only refreshing the data. Returns true when it reloads.
 */
export async function reloadIfNewVersion() {
  const pick = root => root.querySelector('script[type="module"][src^="/js/app."]')?.getAttribute('src') || null;
  const current = pick(document);
  if (!current) return false;
  try {
    const res = await fetch(window.location.pathname, { cache: 'no-store', credentials: 'same-origin' });
    if (!res.ok) return false;
    const latest = pick(new DOMParser().parseFromString(await res.text(), 'text/html'));
    if (latest && latest !== current) {
      window.location.reload();
      return true;
    }
  } catch (e) {
    /* offline / a hiccup: just refresh the data */
  }
  return false;
}

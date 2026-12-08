// عامل الخدمة (PWA): وجوده يجعل البرنامج قابلاً للتركيب كتطبيق على الهاتف.
// لا يخزّن أي صفحة فيها بيانات — كل الصفحات من السيرفر مباشرة (السرعة والصحّة كما هي).
// يخزّن ملفات الشكل الثابتة فقط (خطوط/أيقونات/CSS) ويعرض «لا اتصال» عند انقطاع الإنترنت.
const CACHE = 'msa-payroll-v7'; // v3 (2026-12-04): page hors-ligne ouvre la copie de l'ecole // v2 (2026-10-18): أيقونة التطبيق الجديدة (شعار رواتب الأساتذة)
const BASE = new URL('./', self.location.href).pathname;
const OFFLINE = BASE + 'hors-ligne.html';
self.addEventListener('install', (e) => { e.waitUntil(caches.open(CACHE).then((c) => c.addAll([OFFLINE])).then(() => self.skipWaiting())); });
self.addEventListener('activate', (e) => { e.waitUntil(caches.keys().then((ks) => Promise.all(ks.filter((k) => k !== CACHE).map((k) => caches.delete(k)))).then(() => self.clients.claim())); });
// (2026-12-08) online server SILENT (no answer at all, as on 04/12 and 08/12): do not leave a white page for 20+ s.
// After 5 s without an answer, ask a tiny file (4 s): alive => keep waiting (heavy report); dead => offline page (opens the school copy on school computers).
const SLOW_MS = 5000, PROBE_MS = 4000;
function msaProbe() { const ctl = new AbortController(), t = setTimeout(() => ctl.abort(), PROBE_MS); return fetch(new URL("hors-ligne.html?sw=" + Date.now(), self.registration.scope).href, { cache: "no-store", signal: ctl.signal }).then((r) => { clearTimeout(t); return !!r && r.status < 600; }).catch(() => { clearTimeout(t); return false; }); }
async function msaNav(req, offline) {
  const net = fetch(req); net.catch(() => {});
  try {
    const first = await Promise.race([net, new Promise((res) => setTimeout(() => res("SLOW"), SLOW_MS))]);
    if (first !== "SLOW") return first;
    if (await msaProbe()) return await net;
    return caches.match(offline);
  } catch (e) {
    if (await msaProbe()) { try { return await fetch(req); } catch (e2) {} }
    return caches.match(offline);
  }
}
self.addEventListener('fetch', (e) => {
  const req = e.request; if (req.method !== 'GET') return;
  const url = new URL(req.url);
  if (url.origin !== self.location.origin) return;
  if (/\/assets\/(fonts|vendor|img|logos)\//.test(url.pathname)) {
    e.respondWith(fetch(req).then((r) => { if (r.ok) { const c = r.clone(); caches.open(CACHE).then((x) => x.put(req, c)); } return r; }).catch(() => caches.match(req, { ignoreSearch: true })));
    return;
  }
  if (req.mode === 'navigate') e.respondWith(msaNav(req, OFFLINE));
});

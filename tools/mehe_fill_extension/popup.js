/* نافذة المساعد: يجلب JSON من البرنامج (بجلسته — من نافذة البرنامج المفتوحة أو بكوكيز المتصفّح) ثمّ يرسله إلى سكربت الصفحة:
   - موازنة الوزارة (psb.mehe.gov.lb): pages/mehe_budget.php?export=json ⇒ content.js
   - صندوق التعويضات (caisseindemnite.com): pages/eoc_portal.php?tab=…&period=…&export=json ⇒ content_eoc.js */
const $ = (s) => document.querySelector(s);
let budget = null, eocStmt = null, eocLists = null;
const fmt = (v) => String(Math.round(Number(v) || 0)).replace(/\B(?=(\d{3})+(?!\d))/g, ',');
const esc = (s) => String(s === null || s === undefined ? '' : s).replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));

chrome.storage.local.get(['base', 'budget', 'eocStmt', 'eocLists', 'eocAuto'], (st) => {
  if (st.base) $('#base').value = st.base;
  if (st.budget) { budget = st.budget; showInfo(); }
  if (st.eocLists) { eocLists = st.eocLists; showEocLists(); }
  if (st.eocStmt) { eocStmt = st.eocStmt; showEocInfo(); }
  if (st.eocAuto) $('#eocStop').style.display = '';
});
$('#base').addEventListener('change', () => chrome.storage.local.set({ base: $('#base').value }));
// أظهر القسم المناسب للموقع المفتوح أوّلاً
chrome.tabs.query({ active: true, currentWindow: true }, (tabs) => {
  const u = (tabs && tabs[0] && tabs[0].url) || '';
  if (/caisseindemnite\.com/.test(u)) { $('#secMehe').classList.add('dim'); }
  else if (/psb\.mehe\.gov\.lb/.test(u)) { $('#secEoc').classList.add('dim'); document.body.insertBefore($('#secMehe'), $('#secEoc')); }
});

/* ===== الجلب من البرنامج ===== */
const BASES = ['https://msapayroll.com/', 'http://localhost/saint-maxime-payroll/', 'https://192.168.1.60/saint-maxime-payroll/'];
// يُنفَّذ داخل تبويب البرنامج نفسه (نفس الأصل ⇒ الكوكيز تُرسَل دائماً، حتى من نافذة التطبيق المثبّت)
function inTabFetch(base, path) {
  return fetch(base + path, { credentials: 'same-origin', cache: 'no-store' })
    .then(r => (r.headers.get('content-type') || '').indexOf('json') >= 0 ? r.json().then(j => ({ ok: true, json: j })) : { ok: false, url: r.url, status: r.status }, e => ({ ok: false, err: String(e) }));
}
const DIAG = []; const T0 = { t: 0 }; const since = () => ((Date.now() - T0.t) / 1000).toFixed(1) + 's';
const withTimeout = (p, ms, label) => Promise.race([p, new Promise((_, rej) => setTimeout(() => rej(new Error('مهلة ' + label + ' انتهت (' + ms / 1000 + ' ث)')), ms))]);
async function fetchViaTab(b, path) {
  let tabs = [];
  try { tabs = await withTimeout(chrome.tabs.query({ url: b + '*' }), 5000, 'tabs.query'); } catch (e) { DIAG.push('tabs.query: ' + (e.message || e)); }
  DIAG.push(since() + ' تبويبات البرنامج المفتوحة على ' + b + ': ' + tabs.length);
  const ping = (id) => withTimeout(chrome.scripting.executeScript({ target: { tabId: id }, func: () => location.href + ' | ' + document.readyState }), 5000, 'نبضة');
  for (const t of tabs) {
    let alive = false;
    try { await ping(t.id); alive = true; } catch (e) { DIAG.push(since() + ' تبويب ' + t.id + ' لا يستجيب: ' + (e.message || e)); }
    if (!alive) { // إيدج يُنيم نافذة التطبيق الخلفية ⇒ تفعيل ثمّ إعادة تحميل
      try {
        await chrome.tabs.update(t.id, { active: true });
        const tryWake = async (limitMs) => { const end = Date.now() + limitMs; while (!alive && Date.now() < end) { await new Promise(r => setTimeout(r, 700)); const cur = await chrome.tabs.get(t.id).catch(() => null); if (!cur || cur.discarded || cur.status !== 'complete') continue; try { await withTimeout(chrome.scripting.executeScript({ target: { tabId: t.id }, func: () => document.readyState }), 2500, 'نبضة'); alive = true; } catch (e) { /* نائم */ } } };
        await tryWake(8000);
        if (!alive) { DIAG.push(since() + ' إعادة تحميل نافذة البرنامج'); await chrome.tabs.reload(t.id); await tryWake(20000); }
      } catch (e) { DIAG.push(since() + ' تعذّر إيقاظه: ' + (e.message || e)); }
      if (!alive) continue;
    }
    for (let attempt = 1; attempt <= 2; attempt++) {
      try {
        const [res] = await withTimeout(chrome.scripting.executeScript({ target: { tabId: t.id }, func: inTabFetch, args: [b, path] }), 30000, 'تبويب ' + t.id);
        const rr = res && res.result;
        if (rr && rr.ok) return rr.json;
        DIAG.push(since() + ' تبويب ' + t.id + ': ' + JSON.stringify(rr || null)); break;
      } catch (e) { DIAG.push(since() + ' تبويب ' + t.id + ' محاولة ' + attempt + ': ' + (e.message || e)); }
    }
  }
  return null;
}
async function fetchFrom(b, path) {
  const viaTab = await fetchViaTab(b, path);
  if (viaTab) return viaTab;
  const ac = new AbortController(); const tm = setTimeout(() => ac.abort(), 15000);
  const r = await fetch(b + path, { credentials: 'include', cache: 'no-store', signal: ac.signal }).finally(() => clearTimeout(tm));
  const ct = r.headers.get('content-type') || '';
  if (r.ok && ct.indexOf('json') >= 0) return r.json();
  DIAG.push('مباشر ' + b + ' ⇒ ' + r.status + ' ' + ct.split(';')[0] + ' @ ' + r.url);
  const atLogin = /login\.php/.test(r.url || '');
  const er = new Error(r.status !== 200 ? 'خطأ ' + r.status : (atLogin ? 'أنت غير مسجَّل دخولك بالبرنامج في هذا المتصفّح.' : 'البرنامج لم يُرجع البيانات — افتح صفحة البرنامج في هذا المتصفّح وسجّل دخولك ثمّ أعد الجلب.'));
  er.login = atLogin; er.url = r.url; throw er;
}
/** جلب من النسخة المختارة (أو تلقائي: أوّل نسخة فيها جلسة) — يعرض العدّاد والتشخيص بالصندوق المعطى */
async function fetchJson(path, boxSel) {
  const sel = $('#base').value; const box = $(boxSel); box.textContent = 'جارٍ الجلب…'; T0.t = Date.now(); DIAG.length = 0;
  const tick = setInterval(() => { box.textContent = 'جارٍ الجلب من البرنامج… ' + Math.round((Date.now() - T0.t) / 1000) + ' ث (الاستضافة قد تتأخّر، انتظر)'; }, 1000);
  let base = sel === 'auto' ? BASES[0] : sel;
  try {
    let got = null;
    if (sel === 'auto') { const errs = []; for (const b of BASES) { try { got = await fetchFrom(b, path); base = b; break; } catch (e) { errs.push(e); } } if (!got) { const real = errs.find(e => !e.login); throw real || Object.assign(new Error('أنت غير مسجَّل دخولك بالبرنامج في هذا المتصفّح (لا أونلاين ولا محلّي).'), { login: true }); } }
    else got = await fetchFrom(base, path);
    clearInterval(tick); if (got && typeof got === 'object') got.__base = base; return got;
  } catch (e) {
    clearInterval(tick);
    box.innerHTML = '<span class="bad">تعذّر الجلب: ' + esc(e.message || e) + '</span>'
      + (e.login ? '<br><span class="muted">الجلسة تُقرأ من هذا المتصفّح فقط. افتح البرنامج هنا وسجّل دخولك ثمّ أعد الجلب.</span><br><a href="#" class="openLogin">فتح صفحة دخول البرنامج في تبويب جديد</a>' : '')
      + (DIAG.length ? '<details><summary class="muted">تفاصيل تقنية</summary><div class="muted" dir="ltr" style="font-size:11px;word-break:break-all">' + DIAG.map(x => esc(x)).join('<br>') + '</div></details>' : '');
    DIAG.length = 0;
    const a = box.querySelector('.openLogin'); if (a) a.addEventListener('click', (ev) => { ev.preventDefault(); chrome.tabs.create({ url: base + 'login.php' }); });
    return null;
  }
}
/** إرسال أمر إلى سكربت الصفحة (مع حقنه إن لم يكن محمَّلاً) */
async function sendToTab(urlRe, file, msg, badMsg, outSel) {
  const [tab] = await chrome.tabs.query({ active: true, currentWindow: true });
  const out = $(outSel); out.style.display = 'block';
  if (!tab || !urlRe.test(tab.url || '')) { out.innerHTML = '<span class="bad">' + badMsg + '</span>'; return null; }
  out.textContent = 'جارٍ…';
  try { return await chrome.tabs.sendMessage(tab.id, msg); }
  catch (e) {
    try { await chrome.scripting.executeScript({ target: { tabId: tab.id }, files: [file] }); return await chrome.tabs.sendMessage(tab.id, msg); }
    catch (e2) { out.innerHTML = '<span class="bad">تعذّر الوصول إلى الصفحة: ' + esc(e2.message || e2) + ' — حدّث الصفحة (F5) وأعد المحاولة.</span>'; return null; }
  }
}

/* ===== 🏛️ صندوق التعويضات ===== */
function showEocLists() {
  if (!eocLists) return;
  const s = $('#eocStmt'); s.innerHTML = '<option value="">اختر البيان…</option>';
  const grp = (label, arr, kind) => { if (!arr || !arr.length) return; const g = document.createElement('optgroup'); g.label = label; arr.forEach((x) => { const o = document.createElement('option'); o.value = kind + '|' + x.period; o.textContent = x.label + (x.saved ? (x.status === 'locked' ? ' — معتمد' : ' — محفوظ') : ''); g.appendChild(o); }); s.appendChild(g); };
  grp('البيان العام (سنوي)', eocLists.general, 'general'); grp('البيان المالي (فصلي)', eocLists.financial, 'financial');
  if (eocStmt) s.value = eocStmt.kind + '|' + eocStmt.period;
  s.style.display = ''; $('#eocFetch').style.display = '';
  if (!eocStmt) $('#eocInfo').innerHTML = '<b>' + esc(eocLists.school) + '</b> — رقم المدرسة ' + esc(eocLists.school_no) + '<br><span class="muted">اختر البيان ثمّ «جلب هذا البيان»</span>';
}
function showEocInfo() {
  if (!eocStmt) return;
  const n = (eocStmt.lines || []).length; const miss = (eocStmt.lines || []).filter((l) => l.missing && l.missing.length).length;
  const t = eocStmt.totals || {};
  $('#eocInfo').innerHTML = '<b>' + esc(eocStmt.school) + '</b> — ' + (eocStmt.kind === 'general' ? 'البيان العام ' : 'البيان المالي ') + esc(eocStmt.period)
    + '<br>أسطر: <b>' + n + '</b>' + (eocStmt.kind === 'general' ? ' · ملاك ' + (t.staff || 0) + ' · متعاقدون ' + (t.contract || 0) : ' · المجموع العام ' + fmt(t.grand || 0) + ' ل.ل')
    + (miss ? '<br><span class="bad">⚠️ ' + miss + ' سطراً فيه خانات ناقصة بالبرنامج (تُعبَّأ ناقصة ويرفضها الموقع عند الحفظ)</span>' : '<br><span class="ok">✅ كل الخانات مكتملة</span>')
    + '<br><span class="muted">جُلب ' + new Date(eocStmt.generated).toLocaleString('ar-LB') + '</span>';
  ['#eocCheck', '#eocFill', '#eocAutoMissing', '#eocAutoAll'].forEach((s) => { $(s).disabled = false; });
  const p = $('#eocPick'); p.innerHTML = '<option value="">تعبئة النموذج بـ: أوّل أستاذ ناقص على الموقع (تلقائي)</option>';
  (eocStmt.lines || []).forEach((l, i) => { const o = document.createElement('option'); o.value = String(i); o.textContent = l.teacher_name + (l.teacher_no ? ' — ' + l.teacher_no : ''); p.appendChild(o); });
  p.style.display = '';
}
$('#eocList').addEventListener('click', async () => {
  const j = await fetchJson('pages/eoc_portal.php?tab=general&export=json', '#eocInfo');
  if (!j) return; eocLists = j; chrome.storage.local.set({ eocLists }); eocStmt = null; chrome.storage.local.set({ eocStmt: null }); showEocLists();
});
$('#eocFetch').addEventListener('click', async () => {
  const v = $('#eocStmt').value; if (!v) { $('#eocInfo').innerHTML = '<span class="bad">اختر البيان أوّلاً</span>'; return; }
  const [kind, period] = v.split('|');
  const j = await fetchJson('pages/eoc_portal.php?tab=' + kind + '&period=' + encodeURIComponent(period) + '&export=json', '#eocInfo');
  if (!j) return; eocStmt = j; chrome.storage.local.set({ eocStmt }); showEocInfo();
});
const EOC_RE = /^https:\/\/(www\.)?caisseindemnite\.com\//;
const EOC_BAD = 'افتح بوّابة صندوق التعويضات (caisseindemnite.com) في هذا التبويب: البيان العام ← تعبئة، أو البيان المالي ← تعبئة.';
function renderEoc(res) {
  const out = $('#eocOut'); if (!res) { out.innerHTML = '<span class="bad">لا جواب من الصفحة</span>'; return; }
  let h = '<b>' + esc(res.title || '') + '</b>';
  if (res.matched !== undefined) h += '<br>موجودون على الموقع ومطابقون: <b>' + res.matched + '</b>';
  if (res.missing && res.missing.length) h += '<br><span class="bad">ناقصون على الموقع (' + res.missing.length + '):</span><ul>' + res.missing.map((x) => '<li>' + esc(x) + '</li>').join('') + '</ul>';
  else if (res.missing) h += '<br><span class="ok">لا أحد ناقص على الموقع</span>';
  if (res.extra && res.extra.length) h += '<br><span class="muted">على الموقع وليسوا ببيان البرنامج (' + res.extra.length + '): ' + res.extra.map(esc).join('، ') + '</span>';
  if (res.who) h += '<br>عُبِّئ النموذج بـ<b>' + esc(res.who) + '</b> (' + res.filled + ' خانة)';
  if (res.notes && res.notes.length) h += '<ul>' + res.notes.map((x) => '<li>' + esc(x) + '</li>').join('') + '</ul>';
  if (res.next) h += '<br><span class="ok">' + esc(res.next) + '</span>';
  out.innerHTML = h;
}
$('#eocCheck').addEventListener('click', async () => renderEoc(await sendToTab(EOC_RE, 'content_eoc.js', { target: 'eoc', action: 'check', statement: eocStmt }, EOC_BAD, '#eocOut')));
$('#eocFill').addEventListener('click', async () => { const pick = $('#eocPick').value; renderEoc(await sendToTab(EOC_RE, 'content_eoc.js', { target: 'eoc', action: 'fill', statement: eocStmt, pick: pick === '' ? null : Number(pick) }, EOC_BAD, '#eocOut')); });
async function eocAuto(mode) {
  const n = (eocStmt.lines || []).length;
  if (!confirm(mode === 'all' ? 'ترحيل تلقائي لكل الأسطر (' + n + '): الناقص يُضاف والموجود يُعدَّل بأرقام البرنامج، ويكبس «حفظ» تلقائياً سطراً سطراً. متابعة؟' : 'ترحيل تلقائي: يضيف الأساتذة الناقصين على الموقع فقط ويكبس «حفظ» تلقائياً لكل واحد. الموجودون لا يُمسّون. متابعة؟')) return;
  const res = await sendToTab(EOC_RE, 'content_eoc.js', { target: 'eoc', action: 'auto', mode, statement: eocStmt }, EOC_BAD, '#eocOut');
  renderEoc(res); if (res && !(res.notes || []).some((x) => /لا شيء/.test(x))) $('#eocStop').style.display = '';
}
$('#eocAutoMissing').addEventListener('click', () => eocAuto('missing'));
$('#eocAutoAll').addEventListener('click', () => eocAuto('all'));
$('#eocStop').addEventListener('click', async () => { await chrome.storage.local.set({ eocAuto: null }); $('#eocStop').style.display = 'none'; renderEoc(await sendToTab(EOC_RE, 'content_eoc.js', { target: 'eoc', action: 'stop', statement: eocStmt || { lines: [] } }, EOC_BAD, '#eocOut')); });

/* ===== 🏫 موازنة الوزارة ===== */
function showInfo() {
  if (!budget) return;
  const s = budget.staff || {};
  $('#info').innerHTML = `<b>${esc(budget.school)}</b> — ${esc(budget.sy)}<br>ملاك ${s.tit ? s.tit.length : 0} · متعاقدون ${s.con ? s.con.length : 0} · إداريون ${s.adm ? s.adm.length : 0} · معفيون ${(budget.students || []).length} · صفوف أقساط ${(budget.revenues || []).length}`
    + `<br><span class="${budget.summary && budget.summary.okBalance && budget.summary.okRatio ? 'ok' : 'bad'}">${budget.summary && budget.summary.okBalance && budget.summary.okRatio ? '✅ متوازنة وضمن النسب' : '⚠️ غير متوازنة بعد — الفرق ' + fmt(budget.summary ? budget.summary.diffL : 0) + ' ل.ل'}</span>`
    + `<br><span class="muted">جُلبت ${new Date(budget.generated).toLocaleString('ar-LB')}</span>`;
  $('#fill').disabled = false; $('#check').disabled = false; $('#sync').disabled = false;
}
$('#fetch').addEventListener('click', async () => { const j = await fetchJson('pages/mehe_budget.php?export=json', '#info'); if (!j) return; budget = j; chrome.storage.local.set({ budget }); showInfo(); });
function render(res) {
  if (!res) { $('#out').innerHTML = '<span class="bad">لا جواب من الصفحة</span>'; return; }
  const li = (a, n) => '<ul>' + a.slice(0, n).map(x => `<li>${esc(x)}</li>`).join('') + (a.length > n ? `<li>… و${a.length - n} غيرها</li>` : '') + '</ul>';
  const ch = res.changes || [], ex = res.extra || [];
  let h = `<b>${esc(res.title || '')}</b>` + ((res.sections || []).length ? `<br>القسم المفتوح: <b>${esc(res.sections.join('، '))}</b>` : '') + `<br>${res.dry ? 'خانات ستتغيّر' : 'خانات عُبِّئت'}: <b>${res.dry ? ch.length : res.filled}</b>` + (res.matched ? ` · موظفون طُوبقوا: <b>${res.matched}</b>` : '');
  if (res.mirrored) h += `<br><span class="ok">🪞 البرنامج أخذ عن المنصّة ${res.mirrored} معلومة (أعداد الهيكل / أدوار / مستويات / معرّفات) ليبقى مثلها.</span>`;
  if (ex.length) h += `<br><span class="bad">على الموقع وليسوا بالبرنامج (${ex.length}) — لم يُمَسّوا؛ احذفهم بكبسة «حذف» إن تركوا:</span>` + li(ex, 40);
  if (res.unmatched && res.unmatched.length) h += `<br><span class="bad">موظفون غير موجودين بصفحة الوزارة (${res.unmatched.length}):</span><ul>` + res.unmatched.map(x => `<li>${esc(x)}</li>`).join('') + '</ul><span class="muted">أضفهم على الموقع (إن كان فيه زرّ إضافة) ثمّ أعد التعبئة.</span>';
  if (res.notes && res.notes.length) h += '<ul>' + res.notes.map(x => `<li>${esc(x)}</li>`).join('') + '</ul>';
  if (ch.length) h += `<details${res.dry ? ' open' : ''}><summary>${res.dry ? 'ما الذي سيتغيّر' : 'ما الذي تغيّر'} (${ch.length})</summary>` + li(ch, 400) + '</details>';
  if (res.filled) h += '<br><span class="ok">راجع القسم، ثمّ اكبس أنت «حفظ واستمرار» على الموقع وافتح القسم التالي وأعد «تعبئة». «ارسل» بآخر قسم — أنت فقط.</span>';
  else if (!res.dry && (res.sections || []).length && !ch.length) h += '<br><span class="ok">هذا القسم مطابق للبرنامج — لا شيء يتغيّر.</span>';
  $('#out').innerHTML = h;
}
const MEHE_RE = /^https:\/\/psb\.mehe\.gov\.lb\//; const MEHE_BAD = 'افتح صفحة الموازنة على psb.mehe.gov.lb في هذا التبويب أوّلاً (أرسل الآن ← صفحة الإدخال).';
/* 🎓 (2026-12-02) المعفيون: صفّ الولد ومنحته يتغيّران عبر select2 الصفحة (حدث select2:select يجلب قسط الصفّ من المنصّة) ⇒ سكربت بعالم الصفحة.
   يكبس «تعديل» السطر، يختار الصفّ كما بالبرنامج، فتضع المنصّة المنحة (ولد أستاذ ملاك = قسط الصفّ، تحسبه هي)؛ ولد غير الملاك: المبلغ من البرنامج. لا حفظ. */
/* سكربت يعمل بعالم الصفحة (مكتفٍ بنفسه — لا يرى شيئاً من popup). sync = «مطابقة كاملة»: يحذف سطر المعفى غير الموجود بالبرنامج (كبسة الحذف) ويضيف الناقص
   (كبسة «إضافة» ثمّ الاسم، وليّ الأمر الموظف، الصفّ) — على الشاشة فقط؛ الحفظ بكبسة «حفظ واستمرار». وليّ أمر غير موجود بلائحة الموقع ⇒ لا يُضاف ويُذكَر. */
function studentsPageFn(list, dry, sync) {
  const out = { changes: [], notes: [], filled: 0 }; const $ = window.jQuery; if (!$ || !document.getElementById('studentTable')) return out;
  const norm = (s) => String(s || '').replace(/\u00a0/g, ' ').replace(/[أإآ]/g, 'ا').replace(/ى/g, 'ي').replace(/ة/g, 'ه').replace(/[ًٌٍَُِّْـ]/g, '').replace(/\s+/g, ' ').trim();
  const nc = (s) => norm(s).replace(/\s*-\s*/g, '-'); const num = (x) => parseFloat(String(x || '').replace(/,/g, '')) || 0; const fmt = (n) => Number(n).toLocaleString('en-US');
  const nameOf = (r) => $(r).find('input[name="StudentName"]').val();
  // وليّ الأمر: الاسم نفسه، وإلّا واحد وحيد له الاسم الأوّل والعائلة نفسهما، وإلّا واحد وحيد كل كلمات الأقصر ضمن الأطول
  const tok = (s) => norm(s).replace(/^(الاخت|الاب|الخوري)\s+/, '').split(' ').filter(Boolean);
  const tmatch = (name, opts) => { opts = opts.filter((o) => o.value !== '' && norm(o.textContent) !== ''); const n = norm(name); if (!n) return null;
    let c = opts.filter((o) => norm(o.textContent) === n); if (c.length === 1) return c[0]; if (c.length > 1) return null;
    // (2026-12-03 أبلح: «ابوزيدان» بالبرنامج و«ابو زيدان» على المنصّة) نفس الاسم بلا فراغات
    const ns = n.replace(/ /g, ''); c = opts.filter((o) => norm(o.textContent).replace(/ /g, '') === ns); if (c.length === 1) return c[0]; if (c.length > 1) return null;
    const t = tok(name); if (t.length < 2) return null;
    c = opts.filter((o) => { const u = tok(o.textContent); return u.length >= 2 && u[0] === t[0] && u[u.length - 1] === t[t.length - 1]; }); if (c.length === 1) return c[0]; if (c.length > 1) return null;
    c = opts.filter((o) => { const u = tok(o.textContent); const [s, l] = u.length <= t.length ? [u, t] : [t, u]; return s.length >= 2 && s[0] === l[0] && s.every((w) => l.indexOf(w) >= 0); }); if (c.length === 1) return c[0]; if (c.length > 1) return null;
    // إملاء مختلف بكلمة واحدة («رانيه» / «رانيا»): نفس عدد الكلمات (3+)، كلمة واحدة فقط تختلف وأوّل 3 أحرف منها نفسها
    c = opts.filter((o) => { const u = tok(o.textContent); if (u.length !== t.length || t.length < 3) return false; const df = u.map((w, i) => i).filter((i) => u[i] !== t[i]); return df.length === 1 && u[df[0]].slice(0, 3) === t[df[0]].slice(0, 3) && u[df[0]].length > 3; }); return c.length === 1 ? c[0] : null; };
  const rows = $('#studentTable tbody tr.student').toArray(); const used = new Set(); const pairs = [], missing = [];
  list.forEach((g) => { const tr = rows.find((r) => !used.has(r) && norm(nameOf(r)) === norm(g.student)); if (!tr) { missing.push(g); return; } used.add(tr); pairs.push([g, tr]); });
  if (sync) {
    rows.filter((r) => !used.has(r)).forEach((r) => { out.changes.push('🗑 حذف معفى عن الموقع (ليس بالبرنامج): ' + nameOf(r) + ' (' + fmt(num($(r).find('.scholarship-amount-ll').val())) + ' ل.ل)');
      if (!dry) { const b = r.querySelector('.delete-row-btn'); if (b) { b.click(); out.filled++; } } });
    const anySel = (cls) => $('#studentTable select.' + cls).first().find('option').toArray();
    missing.forEach((g) => { const lab = g.student + ' (' + (g.teacher || '') + ' · ' + (g.class || '') + ')';
      if (dry) { const to = anySel('teacher-dropdown'), co = anySel('class-dropdown');
        if (to.length && !tmatch(g.teacher, to)) { out.notes.push('⚠ معفى ' + lab + ': وليّ أمره غير موجود (أو أكثر من واحد) بلائحة موظفي الموقع — لن يُضاف؛ احفظ أقسام الموظفين أوّلاً أو أضفه بيدك'); return; }
        if (co.length && !co.some((o) => nc(o.textContent) === nc(g.class))) { out.notes.push('⚠ معفى ' + lab + ': صفّه غير موجود بقائمة الموقع — لن يُضاف'); return; }
        out.changes.push('➕ إضافة معفى على الموقع: ' + lab); return; }
      const before = $('#studentTable tbody tr.student').toArray(); const add = document.getElementById('addStudent'); if (!add) { out.notes.push('⚠ لا زرّ «إضافة» بقسم المعفيين — ' + lab); return; }
      add.click(); const tr = $('#studentTable tbody tr.student').toArray().find((r) => before.indexOf(r) < 0); if (!tr) { out.notes.push('⚠ الموقع لم يفتح سطراً جديداً — ' + lab); return; }
      const $r = $(tr), $t = $r.find('select.teacher-dropdown'), $c = $r.find('select.class-dropdown');
      const to = tmatch(g.teacher, $t.find('option').toArray()), co = $c.find('option').toArray().find((o) => nc(o.textContent) === nc(g.class));
      if (!to || !co) { const b = tr.querySelector('.delete-row-btn'); if (b) b.click(); else $r.remove();
        out.notes.push('⚠ معفى ' + lab + ': ' + (!to ? 'وليّ أمره غير موجود (أو أكثر من واحد) بلائحة موظفي الموقع' : 'صفّه غير موجود بقائمة الموقع') + ' — لم يُضَف'); return; }
      $r.find('input[name="StudentName"]').val(g.student).trigger('input').trigger('change');
      $c.val(co.value).trigger('change'); $t.val(to.value).trigger('change');
      const d = ($t.select2('data') || [])[0] || { id: to.value, text: to.textContent };
      $t.trigger({ type: 'select2:select', params: { data: d } }); // المنصّة تضع المنحة: ولد أستاذ ملاك = قسط الصفّ
      const $a = $r.find('.scholarship-amount-ll'), $u = $r.find('.scholarship-amount-usd');
      if (d.teacherType !== 0) { $a.prop('readonly', false).prop('disabled', false).val(num(g.ll)).trigger('input').trigger('change'); if (num(g.usd)) $u.prop('readonly', false).prop('disabled', false).val(num(g.usd)).trigger('input').trigger('change'); }
      else if (Math.abs(num($a.val()) - num(g.ll)) > 1) out.notes.push('≠ معفى ' + g.student + ': المنصّة تحسب المنحة ' + fmt(num($a.val())) + ' والبرنامج ' + fmt(num(g.ll)) + ' (قسط الصفّ المحفوظ بقسم الإيرادات على الموقع)');
      out.changes.push('➕ أُضيف معفى: ' + lab + ' — ' + fmt(num($a.val())) + ' ل.ل'); out.filled++; });
  }
  pairs.forEach(([g, tr]) => { const $r = $(tr);
    let opened = false; const edit = () => { if (opened || dry) return; opened = true; const b = tr.querySelector('.edit-row-btn'); if (b) b.click(); };
    // وليّ الأمر على الموقع غير الذي بالبرنامج (الحدث: آيفي تاجي على اسم دوللي كرم والبرنامج ريتا طنوس) ⇒ بالمطابقة الكاملة يُصحَّح
    if (sync) { const $t = $r.find('select.teacher-dropdown'); const to = tmatch(g.teacher, $t.find('option').toArray()); const curT = $t.find('option:selected')[0];
      if (to && String($t.val()) !== String(to.value)) { out.changes.push('معفى ' + g.student + ' — وليّ الأمر: ' + (curT ? curT.textContent.trim() : '(فارغ)') + ' ← ' + to.textContent.trim());
        if (!dry) { edit(); $t.prop('disabled', false).val(to.value).trigger('change'); const d = ($t.select2('data') || [])[0] || { id: to.value, text: to.textContent }; $t.trigger({ type: 'select2:select', params: { data: d } }); out.filled++; } } }
    const $c = $r.find('select.class-dropdown'); const curO = $c.find('option:selected')[0]; const want = nc(g.class); let classChanged = false;
    if (!curO || nc(curO.textContent) !== want) { const opt = $c.find('option').toArray().find((o) => nc(o.textContent) === want);
      if (!opt) out.notes.push('معفى ' + g.student + ': صفّه «' + g.class + '» غير موجود بقائمة الموقع — عدّله بيدك');
      else { classChanged = true; out.changes.push('معفى ' + g.student + ' — الصف: ' + (curO ? curO.textContent.trim() : '(فارغ)') + ' ← ' + opt.textContent.trim());
        if (!dry) { edit(); $c.val(opt.value).trigger('change'); $c.trigger({ type: 'select2:select', params: { data: { id: opt.value, text: opt.textContent } } }); out.filled++; } } }
    if (dry && classChanged) return; // المنحة تحسبها المنصّة بعد تغيير الصفّ
    const $a = $r.find('.scholarship-amount-ll'); const cur = num($a.val()); const w = num(g.ll);
    if (Math.abs(cur - w) > 1) { const perm = String($r.find('.teacher-type').val()) === 'Permanent';
      if (perm) out.notes.push('≠ معفى ' + g.student + ': المنصّة تحسب المنحة ' + fmt(cur) + ' والبرنامج ' + fmt(w) + ' (قسط الصفّ المحفوظ بقسم الإيرادات على الموقع)');
      else { out.changes.push('معفى ' + g.student + ' — المنحة ل.ل: ' + fmt(cur) + ' ← ' + fmt(w)); if (!dry) { edit(); $a.prop('readonly', false).prop('disabled', false).val(w).trigger('input').trigger('change'); out.filled++; } } } });
  return out;
} /*END studentsPageFn*/
async function studentsMain(dry, sync) {
  try { const [tab] = await chrome.tabs.query({ active: true, currentWindow: true }); if (!tab || !MEHE_RE.test(tab.url || '')) return null;
    const r = await chrome.scripting.executeScript({ target: { tabId: tab.id }, world: 'MAIN', args: [(budget && budget.students) || [], !!dry, !!sync], func: studentsPageFn });
    return r && r[0] ? r[0].result : null; } catch (e) { return { changes: [], notes: ['⚠ المعفيون: ' + (e.message || e)], filled: 0 }; }
}
/* 🪞 (2026-12-02) البرنامج = المنصّة: ما قرأه المساعد عن الصفحة (أعداد الهيكل + أدوار/مستويات/معرّفات تُركت كما على الموقع) يُكتَب بالبرنامج، ثمّ تُجلَب الموازنة من جديد. */
async function mirrorToProgram(res) {
  const s = res && res.site; if (!s || (!s.struct && !s.classes && !(s.staff || []).length) || !budget || !budget.csrf || !budget.__base) return;
  try { const body = new URLSearchParams({ mehe_site: JSON.stringify(s), csrf: budget.csrf });
    const r = await fetch(budget.__base + 'pages/mehe_budget.php', { method: 'POST', credentials: 'include', cache: 'no-store', body }); const j = await r.json();
    if (j && j.ok && j.changed > 0) { res.mirrored = j.changed; if (s.struct) res.notes = (res.notes || []).filter((x) => !/^≠ (عدد|إجمالي عدد)/.test(x)); // الأعداد صارت بالبرنامج كما على المنصّة ⇒ فروقها القديمة لا تُعرَض
      const base = budget.__base; try { const nb = await fetchFrom(base, 'pages/mehe_budget.php?export=json'); if (nb && nb.staff) { nb.__base = base; budget = nb; chrome.storage.local.set({ budget }); showInfo(); } } catch (e) {} }
    else if (j && !j.ok) res.notes = (res.notes || []).concat(['⚠ البرنامج لم يأخذ معلومات المنصّة: ' + (j.msg || '')]);
  } catch (e) { res.notes = (res.notes || []).concat(['⚠ تعذّر ردّ معلومات المنصّة إلى البرنامج: ' + (e.message || e)]); }
}
async function runMehe(action) {
  const res = await sendToTab(MEHE_RE, 'content.js', { action, budget }, MEHE_BAD, '#out'); if (!res) return res;
  await mirrorToProgram(res);
  if ((res.sections || []).indexOf('قائمة الطلاب المعفيين') >= 0) { const s = await studentsMain(action === 'check' || action === 'checksync', action === 'sync' || action === 'checksync'); if (s) { res.changes = (res.changes || []).concat(s.changes); res.notes = (res.notes || []).concat(s.notes); res.filled = (res.filled || 0) + (s.filled || 0); } }
  return res;
}
$('#fill').addEventListener('click', async () => { syncArmed = false; render(await runMehe('fill')); });
$('#check').addEventListener('click', async () => { syncArmed = false; render(await runMehe('check')); });
/* 🔁 (2026-12-02) «مطابقة كاملة»: مثل التعبئة + يضيف الموظفين الناقصين على الموقع ويحذف أسطر مَن ليسوا بالبرنامج — على الشاشة فقط، بخطوتين:
   الكبسة الأولى تعرض الأسماء (بلا كتابة) والثانية تنفّذ. الحفظ يبقى بكبسة «حفظ واستمرار» للمستخدم. */
let syncArmed = false;
$('#sync').addEventListener('click', async () => {
  if (!syncArmed) { const res = await runMehe('checksync'); render(res); if (res && (res.changes || []).length) { syncArmed = true; $('#sync').textContent = '⚠ تأكيد: نفّذ ما بالقائمة (إضافة/حذف/تعبئة) على الشاشة'; } return; }
  syncArmed = false; $('#sync').textContent = SYNC_LABEL; render(await runMehe('sync'));
});
const SYNC_LABEL = $('#sync').textContent;

/* سكربت صفحة psb.mehe.gov.lb: يستقبل موازنة البرنامج (JSON) ويعبّئ خانات القسم المفتوح من صفحة الموازنة.
   لا يكبس «حفظ واستمرار» ولا «ارسل» ولا «حذف» ولا «إضافة» — التعبئة فقط، والمراجعة والحفظ والإرسال للمستخدم.
   🔄 (2026-12-02) المنصّة تغيّرت: صارت أقساماً منفصلة (كل قسم يُحمَّل لوحده ويُحفَظ بـ«حفظ واستمرار»)، وخانات جداول الموظفين تُعرَف
   بأصنافها (class) لا بأسمائها. لذلك: المساعد يعبّئ «القسم المفتوح» فقط · الخانات التي تحسبها المنصّة لوحدها (للقراءة فقط: الضمان،
   صندوق التعويضات، أجور ما فوق النصاب، أعداد الهيكل) لا تُكتَب أبداً — تُقارَن برقم البرنامج ويُذكَر الفرق · «مراجعة» = قائمة بما
   سيتغيّر (القديم ← الجديد) بلا أي كتابة · الموظف غير الموجود على الموقع لا يُضاف آلياً، والموجود على الموقع وليس بالبرنامج لا يُحذَف: يُذكَران. */
(function () {
  if (window.__msaMeheFill) return; window.__msaMeheFill = true;
  const norm = (s) => String(s || '').replace(/ /g, ' ').replace(/[أإآ]/g, 'ا').replace(/ى/g, 'ي').replace(/ة/g, 'ه').replace(/[ًٌٍَُِّْـ]/g, '').replace(/\s+/g, ' ').trim();
  const fire = (el) => { ['input', 'change', 'blur'].forEach((t) => el.dispatchEvent(new Event(t, { bubbles: true }))); };
  const numOf = (x) => { const t = String(x === null || x === undefined ? '' : x).replace(/,/g, '').trim(); if (!/^-?\d+(\.\d+)?$/.test(t)) return null; return parseFloat(t); };
  const fmt = (x) => { const n = numOf(x); return n === null ? String(x === null || x === undefined ? '' : x) : n.toLocaleString('en-US', { maximumFractionDigits: 2 }); };
  const raw = (x) => String(x || '').replace(/\u00a0/g, ' ').replace(/\s+/g, ' ').trim();
  let filled = 0, matched = 0, DRY = false, SYNC = false, ctx = ''; const unmatched = [], notes = [], changes = [], extra = [], sections = [];
  // 🪞 (2026-12-02 «بدي الموازنة اللي عنا بالبرنامج تكون متل موازنة التربية»): ما تقرّره المنصّة يُردّ للبرنامج — أعداد الهيكل (تحسبها هي) ولكل موظف مطابَق
  //   دوره/مستواه الذي تُرك كما على الموقع ومعرّفه إن كان ناقصاً بالبرنامج. قراءة عن الصفحة فقط؛ الكتابة بالبرنامج يقوم بها popup برمز أمانه.
  let curE = null, siteStruct = null, siteClasses = null; const siteStaff = {};
  const back = (k, v) => { if (!curE || !curE.key || v === undefined || v === null || String(v).trim() === '') return; (siteStaff[curE.key] = siteStaff[curE.key] || { key: curE.key })[k] = String(v).trim(); };

  /** اسم الخانة كما يراه المستخدم: عنوان العامود (بالجداول) أو التسمية المربوطة بها */
  function labelOf(el) {
    try {
      const td = el.closest('td');
      if (td) { const table = td.closest('table'); const hr = table && table.querySelector('thead tr'); const th = hr && hr.cells[td.cellIndex]; const col = th ? raw(th.textContent) : '';
        const first = td.parentElement.cells[0]; const row = first && first !== td && !first.querySelector('input,select') ? raw(first.textContent) : '';
        return [row, col].filter(Boolean).join(' · '); }
      const l = el.id ? document.querySelector('label[for="' + el.id + '"]') : null; if (l) return raw(l.textContent).replace(/\s*\*$/, '');
      const box = el.closest('.form-group, .mb-3, .col, [class*="col-"], div'); const l2 = box && box.querySelector('label'); if (l2) return raw(l2.textContent).replace(/\s*\*$/, '');
    } catch (e) {}
    return el.name || el.id || '';
  }
  const log = (el, from, to) => { changes.push((ctx ? ctx + ' — ' : '') + labelOf(el) + ': ' + (from === '' ? '(فارغ)' : from) + ' ← ' + (to === '' ? '(فارغ)' : to)); };

  function setVal(el, v) {
    if (!el) return false;
    const s = v === null || v === undefined ? '' : String(v);
    if (el.tagName === 'SELECT') return setSelect(el, s);
    if (el.type === 'checkbox') { const want = !!v; if (el.checked === want) return true;
      if (el.disabled) { notes.push('خانة مقفلة على الموقع لم تُغيَّر: ' + labelOf(el)); return false; }
      log(el, el.checked ? '☑' : '☐', want ? '☑' : '☐'); if (!DRY) { el.checked = want; fire(el); filled++; } return true; }
    if (el.readOnly || el.disabled) return false; // تحسبها المنصّة — لا تُكتَب (تُقارَن بـcmpRO)
    const a = numOf(el.value), b = numOf(s);
    if (el.value === s || (a !== null && b !== null && a === b)) return true;
    log(el, a !== null ? fmt(a) : el.value, b !== null ? fmt(b) : s);
    if (!DRY) { el.value = s; fire(el); filled++; }
    return true;
  }
  function setSelect(sel, label, { multi = false } = {}) {
    const want = (Array.isArray(label) ? label : [label]).map(norm).filter((x) => x !== '');
    if (!want.length) return false;
    const opts = Array.from(sel.options); const hit = opts.filter((o) => want.indexOf(norm(o.textContent)) >= 0);
    if (hit.length < want.length) { notes.push((ctx ? ctx + ' — ' : '') + labelOf(sel) + ': قيمة غير موجودة بقائمة الموقع «' + (Array.isArray(label) ? label.join('، ') : label) + '»'); if (!hit.length) return false; }
    const cur = opts.filter((o) => o.selected); const same = multi ? (cur.length === hit.length && cur.every((o) => hit.indexOf(o) >= 0)) : (cur.length > 0 && cur[0] === hit[0]);
    if (same) return true;
    log(sel, cur.map((o) => raw(o.textContent)).join('، '), hit.map((o) => raw(o.textContent)).join('، '));
    if (!DRY) { if (multi) opts.forEach((o) => { o.selected = hit.indexOf(o) >= 0; }); else sel.value = hit[0].value; fire(sel); filled++; }
    return true;
  }
  /** خانة تحسبها المنصّة لوحدها: لا تُكتَب؛ إذا اختلف رقمها عن رقم البرنامج بأكثر من ليرة يُذكَر الفرق */
  function cmpRO(el, v, what, tol) {
    if (!el) return; const a = numOf(el.value), b = numOf(v); if (a === null || b === null) return;
    if (Math.abs(a - b) > (tol === undefined ? 1 : tol)) notes.push('≠ ' + (ctx ? ctx + ' — ' : '') + (what || labelOf(el)) + ': الموقع يحسب ' + fmt(a) + ' والبرنامج ' + fmt(b));
  }
  const byName = (n) => { const q = (x) => document.querySelector('[name="' + x.replace(/"/g, '\\"') + '"]'); return q(n) || q(n.replace(/^Budget\./, '')) || q('Budget.' + n.replace(/^Budget\./, '')); };
  const byId = (id) => document.getElementById(id);
  const boxes = (prefix, list) => { const want = (list || []).map(norm); // خانات تفتيش باسم يبدأ بـprefix: تُضبَط على لائحة البرنامج بنصّ تسميتها
    document.querySelectorAll('input[type=checkbox][name^="' + prefix + '"]').forEach((cb) => { const l = cb.id ? document.querySelector('label[for="' + cb.id + '"]') : null; if (l) setVal(cb, want.indexOf(norm(l.textContent)) >= 0); }); };
  const rowByLabel = (scope, label) => { // صفّ جدول بنصّ أوّل خلية
    const want = norm(label);
    return Array.from((scope || document).querySelectorAll('tr')).find((tr) => { const td = tr.querySelector('td'); return td && norm(td.textContent) === want; });
  };
  const numIn = (tr) => Array.from(tr.querySelectorAll('input:not([type=hidden]):not([type=radio]):not([type=checkbox])'));

  function fillInfo(b) {
    if (!byId('updateSchoolInfoForm') && !byName('Budget.PrincipalName')) return; sections.push('تحديث معلومات المدرسة'); ctx = '';
    setVal(byName('Budget.PrincipalName'), b.info.director); setVal(byName('Budget.ParentsCommitteeChairman'), b.info.parents_head); setVal(byName('Budget.ParentsCommitteeChairmanPhoneNumber'), b.info.parents_phone);
    boxes('Budget.SelectedPrograms', b.info.programs); boxes('Budget.SelectedEducationLevels', b.info.levels); boxes('Budget.SelectedClasses', b.info.classes);
    // لجنة المال: مجموعة أسماء (الترتيب لا يهمّ). نفس المجموعة = لا تغيير؛ وإلّا تُكتَب بالترتيب، والزائد/الناقص من الخانات يُذكَر
    const fin = (b.info.fin || []).filter((x) => norm(x) !== ''); const ins = Array.from(document.querySelectorAll('input[name^="Budget.FinancialCommitteeMembers"][name$=".Name"]'));
    const A = fin.map(norm).sort().join('|'), B = ins.map((i) => norm(i.value)).filter(Boolean).sort().join('|');
    if (A !== B) { fin.forEach((nm, i) => { if (ins[i]) setVal(ins[i], nm); });
      if (fin.length > ins.length) notes.push('لجنة المال: البرنامج فيه ' + fin.length + ' أعضاء والموقع ' + ins.length + ' خانات — اكبس «اضافة عضو» ثمّ أعد التعبئة');
      if (fin.length < ins.length) notes.push('لجنة المال: على الموقع ' + ins.length + ' أعضاء والبرنامج ' + fin.length + ' — احذف الزائد على الموقع إن لزم'); }
  }
  function fillSurvey(b) {
    if (!byId('updateServeyForm') && !byName('Budget.AreaOfOpenPlaygrounds')) return; sections.push('استطلاع'); ctx = '';
    const s = b.survey;
    setVal(byName('Budget.AreaOfOpenPlaygrounds'), s.open); setVal(byName('Budget.AreaOfClosedPlaygrounds'), s.closed); setVal(byName('Budget.BuildingOwnerName'), s.owner_name);
    boxes('Budget.SelectedBuildingOwners', s.owner); boxes('Budget.SelectedBuildingSharedWith', s.shared); boxes('Budget.SelectedInternetUsage', s.internet); boxes('Budget.SelectedBudgetOtherDetail', s.other);
    Object.keys(s.buildings).forEach((k) => { const tr = rowByLabel(null, k); if (tr) setVal(numIn(tr)[0], s.buildings[k]); else notes.push('نوع مبنى غير موجود: ' + k); });
    Object.keys(s.rooms).forEach((k) => { const tr = rowByLabel(null, k); if (tr) setVal(numIn(tr)[0], s.rooms[k]); else notes.push('غرفة غير موجودة: ' + k); });
    // المعدّات: المنصّة تكتب «ناسخ scanner» وبرنامجنا «scanner ناسخ» ⇒ مطابقة بمجموعة الكلمات (بلا ترتيب، بلا حالة أحرف)
    const tok = (x) => norm(x).toLowerCase().replace(/\bicd\b/, 'lcd').split(' ').filter(Boolean).sort().join(' '); // المنصّة تكتب «Icd» بحرف I
    const eqRows = Array.from(document.querySelectorAll('input[name*="BudgetTechnologyEquipmentsPickListItemLite"]')).map((i) => i.closest('tr')).filter((r, i, a) => r && a.indexOf(r) === i);
    Object.keys(s.equipment).forEach((k) => { const tr = eqRows.find((r) => tok(r.querySelector('td').textContent) === tok(k)) || rowByLabel(null, k); if (tr) { const ins = numIn(tr); setVal(ins[0], s.equipment[k].admin); setVal(ins[1], s.equipment[k].edu); } else notes.push('معدّة غير موجودة: ' + k); });
    Object.keys(s.languages).forEach((k) => { const tr = rowByLabel(null, k); if (!tr) { notes.push('لغة غير موجودة: ' + k); return; }
      const radios = Array.from(tr.querySelectorAll('input[type=radio]')); const idx = Math.max(0, Math.min(2, (s.languages[k] || 3) - 1)); const r = radios[idx]; if (!r || r.checked) return;
      const names = ['أولى', 'ثانية', 'غير معتمدة']; const was = radios.findIndex((x) => x.checked);
      changes.push('اللغة ' + k + ': ' + (was < 0 ? '(فارغ)' : names[was]) + ' ← ' + names[idx]);
      if (!DRY && !r.disabled) { r.click(); fire(r); filled++; } });
  }

  /* 🤝 (2026-11-09، بعد حادثة مطابقة صندوق التعويضات بالفرزل — «عم نشتغل مع الدولة مع أرزاق الناس»): مطابقة جدول الموظفين كلّه معاً على مراحل:
     معرّف الموظف (FundId) عند الجميع أوّلاً، ثمّ الاسم الحرفي، ثمّ أوّل كلمتين، ثمّ هيكل الاسم (اندره/اندريه…). الضمانات:
     · سطر الموقع لا يأخذه موظفان · سطر معرّفه لموظف آخر بالموازنة لا يُعطى لغيره · معرّف البرنامج ≠ معرّف السطر ⇒ لا تعبئة · أكثر من مرشّح ⇒ لا تعبئة.
     🔴 (2026-12-02) «أوّل كلمتين» وحدها لا تكفي (ندى ميلاد بو خليل ≠ ندى ميلاد بوجبرايل): تُقبَل فقط إذا اسم العائلة نفسه بعد شيل «ال» والفراغات
     (كركي = الكركي، بو خليل = بوخليل)؛ وإلّا لا تعبئة ويُذكَر الاثنان للمراجعة. تُرجع سطر الموقع لكل موظف (أو null). */
  const nameIn = (r) => r.querySelector('input.Name, input[name$=".Name"]'); const fundIn = (r) => r.querySelector('input.FundId, input[name$=".FundId"]');
  function assignStaff(table, emps, allIds, kind) {
    const rows = Array.from(table.querySelectorAll('tbody tr')).filter((tr) => nameIn(tr));
    const rn = (r) => norm((nameIn(r) || {}).value); const rid = (r) => norm((fundIn(r) || {}).value);
    const sk = (s) => norm(s).replace(/[اويءآ]/g, '');
    const fam = (s) => { const w = norm(s).split(' '); return w.slice(2).join('').replace(/^ال/, ''); }; // اسم العائلة (ما بعد الاسم واسم الأب) ملتصقاً بلا «ال»
    const res = (emps || []).map(() => null); const used = new Set(); const blocked = new Set();
    const free = (r, idv) => { if (used.has(r)) return false; const x = rid(r); if (!x) return true; return idv ? x === idv : !allIds.has(x); };
    const passes = [
      (idv) => (idv ? rows.filter((r) => !used.has(r) && rid(r) === idv) : []),
      (idv, nm) => (nm ? rows.filter((r) => free(r, idv) && rn(r) === nm) : []),
      (idv, nm) => (nm ? rows.filter((r) => free(r, idv) && sk(rn(r)) === sk(nm)) : []),
      (idv, nm) => { if (!nm) return []; const k2 = nm.split(' ').slice(0, 2).join(' '); return rows.filter((r) => free(r, idv) && rn(r).indexOf(k2 + ' ') === 0 && fam(rn(r)) !== '' && sk(fam(rn(r))) === sk(fam(nm))); },
    ];
    passes.forEach((pass) => (emps || []).forEach((e, i) => { if (res[i]) return; const c = pass(norm(e.mehe_id), norm(e.name)); if (c.length === 1) { res[i] = c[0]; used.add(c[0]); } }));
    (emps || []).forEach((e, i) => { if (res[i]) return; const idv = norm(e.mehe_id), nm = norm(e.name);
      const same = rows.filter((r) => rn(r) === nm); const k2 = nm.split(' ').slice(0, 2).join(' '); const near = rows.filter((r) => !used.has(r) && rn(r).indexOf(k2 + ' ') === 0);
      const n0 = notes.length;
      if (same.length > 1) notes.push('✋ ' + e.name + ': الاسم مكرّر على الموقع (' + same.length + ' أسطر) — لم يُعبَّأ، عبّه بيدك');
      else if (same.length === 1 && idv && rid(same[0]) && rid(same[0]) !== idv) notes.push('✋ ' + e.name + ': معرّف الموظف بالبرنامج (' + idv + ') غير المعرّف على الموقع (' + rid(same[0]) + ') — لم يُعبَّأ، راجعه');
      else if (same.length === 1 && used.has(same[0])) notes.push('✋ ' + e.name + ': سطره على الموقع أخذه موظف آخر بنفس الاسم/المعرّف — لم يُعبَّأ، راجعه');
      else if (near.length) notes.push('✋ ' + e.name + ': على الموقع اسم قريب «' + near.map((r) => (nameIn(r) || {}).value).join('»، «') + '» باسم عائلة مختلف — لم يُعبَّأ؛ إذا هو نفس الشخص صحّح الاسم بالبرنامج أو على الموقع');
      if (notes.length > n0) blocked.add(i); });
    res.unused = rows.filter((r) => !used.has(r)); res.blocked = blocked;
    return res;
  }
  const staffIds = (b) => { const s = new Set(); ['tit', 'con', 'adm'].forEach((k) => ((b.staff || {})[k] || []).forEach((e) => { const v = norm(e.mehe_id); if (v) s.add(v); })); return s; };
  // خانات السطر: الصنف (المنصّة الجديدة) أوّلاً، ثمّ آخر الاسم (المنصّة القديمة)
  const FCLS = { FundId: '.FundId', StartDate: '.StartDate', WorkStartDate: '.WorkStartDate', WeeklyHoursPerm: '[class*="-weekly-hours-perm"]', WeeklyHoursContract: '[class*="-weekly-hours-contract"]',
    BasicSalary: '[class*="-basic-salary"]', SocialAssistanceLL: '[class*="-social-assistanc-ll"]', SocialAssistanceUSD: '[class*="-social-assistanc-usd"]', RetroEffectLL: '[class*="-retro-effect-ll"]',
    CompensationWorkDoneAboveQuotaLL: '[class*="-compensation-work-done-above-quota-ll"]', CompensationWorkGreater35HoursLL: '[class*="-compensation-work-greater35-hours-ll"]', BonuseAssistanceLL: '[class*="-bonuse-assistance-ll"]',
    AdditionalTasksFees: '[class*="-additional-tasks-fees-ll"]', FamilyContributionLL: '[class*="-family-contribution-ll"]', TransportationLL: '[class*="-transportation-ll"]', NSSFContributionLL: '[class*="-nnsf-contribution-ll"]',
    CompensationFundLL: '[class*="-compensation-fund-ll"]', ScholarshipsLL: '[class*="-Scholarships-ll"]' };
  const cell = (tr, sfx) => (FCLS[sfx] ? tr.querySelector('input' + FCLS[sfx]) : null) || tr.querySelector('input[name$=".' + sfx + '"]');
  // خانة للقراءة فقط = تحسبها المنصّة بعد كتابة الأساس/الإضافي ⇒ تُقارَن بعد التعبئة فقط (بالمراجعة لم تُحسَب بعد على الأرقام الجديدة)
  const setSfx = (tr, sfx, v) => { const el = cell(tr, sfx); if (!el) return; if (el.readOnly || el.disabled) { if (!DRY) cmpRO(el, v); } else setVal(el, v); };
  // قوائم السطر: بصنفها (المنصّة الجديدة)، وإلّا بمحتواها (القائمة التي فيها «أستاذ \ معلم» هي الدور…)
  const KCLS = { role: '.TeaherRoles', level: '.BudgetTeacherEducationLevels', qual: '.TeacherQualification', mode: '.WorkTypes', nssf: '.ContractedTeacherNSSFTypes, .AdminstrativeTeacherNSSFTypes', adm: '.AdminstrativeEmployeeTypes' };
  const PROBE = { role: ['أستاذ \\ معلم', 'ناظر', 'محاسب', 'اداري'], qual: ['بكالوريا قسم ثاني', 'اجازة تعليمية', 'اجازة جامعية', 'غيره'], mode: ['دوام كامل', 'دوام جزئي'], nssf: ['مضمون', 'غير مضمون'], adm: ['فوق السن', 'اجنبي'], level: ['كل المراحل', 'روضة'] };
  const selOf = (tr, kind) => tr.querySelector('select' + KCLS[kind].split(', ').join(', select')) || (() => { const probes = PROBE[kind].map(norm); return Array.from(tr.querySelectorAll('select')).find((s) => { const opts = Array.from(s.options).map((o) => norm(o.textContent)); return probes.every((p) => opts.indexOf(p) >= 0); }) || null; })();
  const selKind = (tr, kind, label, opt) => { const el = selOf(tr, kind); if (!label) return;
    const lab = kind === 'level' ? String(label).split(/[،,]/).map((x) => x.trim()).filter(Boolean) : label; // المستوى متعدّد: «متوسط، ثانوي»
    if (!el) { notes.push('قائمة «' + kind + '» غير موجودة بصفّ ' + ((nameIn(tr) || {}).value || '')); return; }
    // 🔴 (2026-12-02) لا نمحو معلومة محدّدة على الموقع بقيمة عامّة من البرنامج: المنصّة تعدّ «النظارة/الإدارة التعليمية» من دور كل موظف.
    //   · المستوى بالبرنامج «غير محدد» والموقع فيه مستوى ⇒ يبقى كما هو · الدور بالبرنامج «أستاذ \ معلم» (القيمة العامّة) والموقع فيه دور آخر ⇒ يبقى ويُذكَر.
    const curT = Array.from(el.options).filter((o) => o.selected).map((o) => norm(o.textContent)); const GEN = norm('غير محدد');
    const selRaw = () => Array.from(el.options).filter((o) => o.selected).map((o) => raw(o.textContent));
    if (kind === 'level' && lab.length === 1 && norm(lab[0]) === GEN && curT.some((x) => x !== GEN)) { back('level', selRaw().join('، ')); return; }
    // دور بالبرنامج تسميته ليست من لائحة المنصّة (مثل «عامل / عاملة تنظيفات» من ملفّ الموظف) والموقع فيه دور محدَّد ⇒ يبقى دور الموقع ويأخذه البرنامج (البرنامج = المنصّة)
    if (kind === 'role' && norm(label) !== '' && !Array.from(el.options).some((o) => norm(o.textContent) === norm(label)) && curT.length && curT[0] !== '' && curT[0] !== GEN) { back('role', selRaw()[0]); return; }
    if (kind === 'role' && norm(label) === norm('أستاذ \\ معلم') && curT.length && curT[0] !== norm(label) && curT[0] !== GEN) { notes.push('ℹ ' + ((nameIn(tr) || {}).value || '') + ': دوره على الموقع «' + raw(Array.from(el.options).find((o) => o.selected).textContent) + '» وبالبرنامج «أستاذ \\ معلم» — تُرك كما على الموقع؛ إذا تغيّر دوره فعلاً حدّده بملفّه بالبرنامج'); back('role', selRaw()[0]); return; }
    setSelect(el, lab, opt || {}); };
  const staffTables = () => ({ T: byId('permanentherTable'), C: byId('contractorTable') || byId('conractedTeacherTable'), A: byId('adminTeacherTable') });
  const months = (ids, v) => { const el = ids.map((x) => byId(x) || byName(x)).find(Boolean); if (el) setVal(el, v); };
  const ROWFILL = {
    tit: (tr, e) => {
      if (e.mehe_id) setSfx(tr, 'FundId', e.mehe_id);
      selKind(tr, 'role', e.role); selKind(tr, 'level', e.level, { multi: true }); selKind(tr, 'qual', e.qual);
      setSfx(tr, 'StartDate', e.cadre_date); setSfx(tr, 'WorkStartDate', e.start_date); setSfx(tr, 'WeeklyHoursPerm', e.h_cadre); setSfx(tr, 'WeeklyHoursContract', e.h_extra);
      setSfx(tr, 'BasicSalary', e.base); setSfx(tr, 'SocialAssistanceLL', e.extra_ll); setSfx(tr, 'SocialAssistanceUSD', e.extra_usd); setSfx(tr, 'RetroEffectLL', e.retro);
      setSfx(tr, 'BonuseAssistanceLL', e.bonus); setSfx(tr, 'AdditionalTasksFees', e.tasks_ll); setSfx(tr, 'FamilyContributionLL', e.family); setSfx(tr, 'TransportationLL', e.transport);
      // بعد كتابة الأساس والإضافي تحسب المنصّة هذه الخانات لوحدها ⇒ مقارنة فقط
      setSfx(tr, 'CompensationWorkDoneAboveQuotaLL', e.missions_ll); setSfx(tr, 'CompensationWorkGreater35HoursLL', e.missions35); setSfx(tr, 'NSSFContributionLL', e.cnss); setSfx(tr, 'CompensationFundLL', e.fund); },
    con: (tr, e) => {
      if (e.mehe_id) setSfx(tr, 'FundId', e.mehe_id);
      selKind(tr, 'role', e.role); selKind(tr, 'level', e.level, { multi: true }); selKind(tr, 'mode', e.mode); selKind(tr, 'nssf', e.cnss_type); selKind(tr, 'qual', e.qual);
      setSfx(tr, 'WorkStartDate', e.start_date); setSfx(tr, 'WeeklyHoursContract', e.h_cadre);
      setSfx(tr, 'BasicSalary', e.base); setSfx(tr, 'SocialAssistanceLL', e.extra_ll); setSfx(tr, 'SocialAssistanceUSD', e.extra_usd); setSfx(tr, 'BonuseAssistanceLL', e.bonus); setSfx(tr, 'AdditionalTasksFees', e.tasks_ll); setSfx(tr, 'TransportationLL', e.transport);
      setSfx(tr, 'NSSFContributionLL', e.cnss); },
    adm: (tr, e) => {
      if (e.mehe_id) setSfx(tr, 'FundId', e.mehe_id);
      selKind(tr, 'role', e.role); selKind(tr, 'adm', e.admin_type); selKind(tr, 'nssf', e.cnss_type);
      setSfx(tr, 'WorkStartDate', e.start_date); setSfx(tr, 'BasicSalary', e.base); setSfx(tr, 'SocialAssistanceLL', e.extra_ll); setSfx(tr, 'SocialAssistanceUSD', e.extra_usd); setSfx(tr, 'AdditionalTasksFees', e.tasks_ll); setSfx(tr, 'ScholarshipsLL', e.grants_ll); setSfx(tr, 'TransportationLL', e.transport);
      setSfx(tr, 'NSSFContributionLL', e.cnss); },
  };
  const ADDBTN = { tit: 'addPermenenrRowButton', con: 'addContractorRowButton', adm: 'addAdminRowButton' };
  /* قسم موظفين واحد. الوضع العادي: الناقص والزائد يُذكَران فقط. وضع «المطابقة الكاملة» (SYNC — بكبسة صريحة من المستخدم بعد عرض الأسماء عليه):
     الزائد على الموقع يُشال بكبسة «حذف» سطره، والناقص يُضاف بكبسة «+» القسم ويُعبَّأ. الموظف المحجوب للشكّ (✋ اسم قريب/مكرّر) لا يُضاف أبداً،
     وما دام هناك محجوب لا يُحذَف أيّ سطر بهذا القسم (قد يكون سطره هو). كلّه على الشاشة فقط — الحفظ بكبسة «حفظ واستمرار» للمستخدم. */
  function staffSection(table, key, kind, title, b, ids) {
    sections.push(title); const emps = b.staff[key] || []; const m = assignStaff(table, emps, ids, kind);
    const canDel = SYNC && m.blocked.size === 0;
    m.unused.forEach((r) => { const nm = (nameIn(r) || {}).value || '(بلا اسم)'; const btn = r.querySelector('button.delete-row');
      if (canDel && btn) { changes.push(kind + ' · ' + nm + ': يُحذَف سطره عن الموقع (ليس بالبرنامج)'); if (!DRY) { btn.click(); filled++; } }
      else extra.push(kind + ': ' + nm); });
    emps.forEach((e, i) => { let tr = m[i];
      if (!tr && SYNC && !m.blocked.has(i) && norm(e.name) !== '') { const btn = byId(ADDBTN[key]);
        if (btn) { changes.push(kind + ' · ' + e.name + ': سطر جديد على الموقع'); if (DRY) return;
          const had = new Set(Array.from(table.querySelectorAll('tbody tr'))); btn.click(); tr = Array.from(table.querySelectorAll('tbody tr')).find((r) => !had.has(r) && nameIn(r)) || null;
          if (tr) { const ni = nameIn(tr); ni.value = e.name; fire(ni); filled++; } else notes.push('⚠ ' + e.name + ': كبسة الإضافة لم تفتح سطراً جديداً — أضفه بيدك'); } }
      if (!tr) { unmatched.push(kind + ': ' + e.name); return; }
      matched++; ctx = kind + ' · ' + e.name; curE = e;
      { const fv = String((fundIn(tr) || {}).value || '').trim(); if (!norm(e.mehe_id) && /^\d{4,20}$/.test(fv)) back('mehe_id', fv); }
      ROWFILL[key](tr, e); curE = null; });
    ctx = kind;
  }
  function fillStaff(b) {
    const { T, C, A } = staffTables(); const ids = staffIds(b);
    if (T) { staffSection(T, 'tit', 'ملاك', 'أعضاء هيئة التدريس في الملاك', b, ids); months(['permanentSalaryMonths', 'Budget.PermanentTeaherSalaryMonths'], b.months.tit.salary); months(['permanentTransportationMonths', 'Budget.PermanentTeaherTransportationMonths'], b.months.tit.transport); }
    if (C) { staffSection(C, 'con', 'متعاقد', 'أعضاء هيئة التدريس المتعاقدين', b, ids); months(['contractorSalaryMonths', 'Budget.ContractedTeaherSalaryMonths'], b.months.con.salary); months(['contractorTransportationMonths', 'Budget.ContractedTeaherTransportationMonths'], b.months.con.transport); }
    if (A) { staffSection(A, 'adm', 'إداري', 'الموظفون الإداريون', b, ids); months(['administrativeTeaherSalaryMonths', 'Budget.AdministrativeTeaherSalaryMonths'], b.months.adm.salary); months(['administrativeTeaherTransportationMonths', 'Budget.AdministrativeTeaherTransportationMonths'], b.months.adm.transport); }
    ctx = '';
  }
  function fillStructure(b) {
    const s = b.structure; const isNew = !!byId('AdministrativeStructureForm') || !!byId('NumberOfAdministrativeStaff');
    const rows = [['عدد الإداريين الخاضعين لقانون العمل', s.admin_law], ['عدد المستخدمين الخاضعين لقانون العمل', s.workers_law], ['عدد باقي المرتبطين بسير العمل', s.others], ['عدد القائمين بالإدارة التعليمية (مدير-مساعد-منسق-مشرف)', s.mgmt], ['عدد القائمين بالنظارة', s.supervision]];
    const find = (lb) => rowByLabel(null, lb) || Array.from(document.querySelectorAll('tr')).find((r) => { const td = r.querySelector('td'); return td && norm(td.textContent).indexOf(norm(lb).slice(0, 18)) === 0; });
    if (!isNew && !find(rows[0][0])) return; sections.push('الهيكل الإداري والتعليمي'); ctx = '';
    if (isNew) { const ids = { admin_law: 'NumberOfAdministrativeStaff', workers_law: 'NumberOfEmployees', others: 'NumberOfOthersInvolved', mgmt: 'NumberOfEducationalAdministrationStaff', supervision: 'NumberOfSupervisoryStaff', teaching: 'NumberOfTeachingStaff', in_cadre: 'NumberOfPermanentTeachingStaff', out_cadre: 'NumberOfContractedTeachingStaff', total: 'totalNumberOfStaff' };
      const o = {}; let ok = true; Object.keys(ids).forEach((k) => { const el = byId(ids[k]); const v = el ? numOf(el.value) : null; if (v === null) ok = false; else o[k] = v; }); if (ok) siteStruct = o; }
    // المنصّة الجديدة تعدّ هذه الأعداد لوحدها من أدوار الموظفين المحفوظين (للقراءة فقط) ⇒ مقارنة فقط؛ القديمة: كتابة
    rows.forEach(([lb, v]) => { const tr = find(lb); if (!tr) { notes.push('سطر هيكل غير موجود: ' + lb); return; } const el = numIn(tr)[0]; if (!el) return;
      if (el.readOnly || el.disabled) { if (String(el.value).trim() !== '') cmpRO(el, v, lb, 0.5); /* أعداد أشخاص: فرق واحد يُذكَر (2026-12-02: 3 مقابل 2 لم يكن يظهر) */ } else setVal(el, v); });
    if (isNew && siteStruct) [['teaching', 'عدد القائمين بالتدريس'], ['in_cadre', 'عدد الداخلين في الملاك'], ['out_cadre', 'عدد غير الداخلين في الملاك'], ['total', 'إجمالي عدد الموظفين']].forEach(([k, lb]) => { if (s[k] !== undefined && Math.abs(siteStruct[k] - s[k]) > 0.5) notes.push('≠ ' + lb + ': الموقع يحسب ' + fmt(siteStruct[k]) + ' والبرنامج ' + fmt(s[k])); });
    Object.keys(s.classes).forEach((lv) => { const tr = Array.from(document.querySelectorAll('input.number-of-classes, input[name^="Budget.BudgetEducationLevelPickListItemLite"]')).map((i) => i.closest('tr')).find((r) => r && norm(r.querySelector('td').textContent) === norm(lv));
      // 🛟 (2026-12-02 الحدث: أصفار البرنامج كادت تمحو 3/9/4/6 عن المنصّة) عدد فصول فاضٍ بالبرنامج لا يُكتَب فوق رقم موجود على الموقع — رقم الموقع يبقى ويأخذه البرنامج
      if (tr) { const el = numIn(tr)[0]; const sv = el ? (numOf(el.value) || 0) : 0; const pv = Number(s.classes[lv]) || 0;
        if (!pv && sv > 0) { (siteClasses = siteClasses || {})[lv] = sv; notes.push('عدد فصول «' + lv + '» فاضٍ بالبرنامج — بقي رقم الموقع (' + fmt(sv) + ') وأخذه البرنامج'); } else setVal(el, s.classes[lv]); }
      else if (s.classes[lv]) notes.push('مرحلة غير موجودة بجدول الفصول: ' + lv); });
  }
  /** المعفيون: أسطر المنصّة تُعدَّل بنافذتها الخاصّة ⇒ مقارنة فقط (اسم التلميذ + المبلغ)، والفرق يُذكَر ليُصحَّح بكبسات الموقع */
  function fillStudents(b) {
    const t = byId('studentTable'); if (!t) return; sections.push('قائمة الطلاب المعفيين'); ctx = '';
    const rows = Array.from(t.querySelectorAll('tbody tr')).filter((tr) => tr.querySelector('input.StudentName, input[name$="StudentName"]'));
    const site = rows.map((tr) => ({ n: norm(tr.querySelector('input.StudentName, input[name$="StudentName"]').value), raw: tr.querySelector('input.StudentName, input[name$="StudentName"]').value, ll: numOf((tr.querySelector('input.scholarship-amount-ll, input[name$="ScholarshipAmountLL"]') || {}).value) || 0 }));
    const used = new Set();
    (b.students || []).forEach((g) => { const i = site.findIndex((x, k) => !used.has(k) && x.n === norm(g.student));
      if (i < 0) { if (!SYNC) notes.push('معفى ناقص على الموقع: ' + g.student + ' (' + (g.teacher || '') + ' · ' + (g.class || '') + ' · ' + fmt(g.ll) + ' ل.ل) — أضفه بكبسة الإضافة'); return; } used.add(i);
    });
    site.forEach((x, k) => { if (!used.has(k) && !SYNC) notes.push('معفى على الموقع وليس بالبرنامج: ' + x.raw + ' (' + fmt(x.ll) + ' ل.ل) — احذفه إن لم يعد معفى'); });
  }
  function fillSeverance(b) {
    const t = byId('severanceCompensationTable'); if (!t) return; sections.push('تعويضات الصرف للداخلين في الملاك'); ctx = '';
    const rows = Array.from(t.querySelectorAll('tbody tr')).filter((tr) => tr.querySelector('input:not([type=hidden]),select'));
    const items = b.severance || [];
    items.forEach((x, i) => { const tr = rows[i]; if (!tr) return; ctx = 'صرف · ' + x.name; const ins = numIn(tr); [x.name, x.eos_ll, x.eos_usd, x.tasks_ll, x.tasks_usd, x.receipt_no, x.receipt_date, x.notes].forEach((v, k) => setVal(ins[k], v)); }); ctx = '';
    if (items.length > rows.length) notes.push('تعويضات الصرف: الموقع فيه ' + rows.length + ' سطراً والبرنامج ' + items.length + ' — أضف ' + (items.length - rows.length) + ' أسطر على الموقع ثمّ أعد التعبئة');
    if (items.length < rows.length) notes.push('تعويضات الصرف: على الموقع ' + rows.length + ' سطراً والبرنامج ' + items.length + ' — راجع الزائد على الموقع');
  }
  function fillExpenses(b) {
    const hids = Array.from(document.querySelectorAll('input[type=hidden].ExpenceName, input[type=hidden][name$="ExpenceName"]')); if (!hids.length && !byId('operationsTable')) return; sections.push('تكاليف التشغيل');
    const used = new Set();
    Object.keys(b.expenses).forEach((lb) => { const hid = hids.find((h) => norm(h.value) === norm(lb)) || hids.find((h) => h.value.length > 6 && norm(lb).indexOf(norm(h.value)) === 0); const tr = hid ? hid.closest('tr') : null; if (!tr) { notes.push('بند نفقات غير موجود على الموقع: ' + lb); return; } used.add(hid);
      ctx = hid.value; setVal(tr.querySelector('input.expense-sum-ll, input[name$="AmountLL"]'), b.expenses[lb].ll); setVal(tr.querySelector('input.expense-sum-usd, input[name$="AmountUSD"]'), b.expenses[lb].usd); }); ctx = '';
    hids.forEach((h) => { if (!used.has(h)) notes.push('بند نفقات على الموقع وليس بالبرنامج (لم يُمَسّ): ' + h.value); });
  }
  function fillRevenues(b) {
    const ins = Array.from(document.querySelectorAll('input.TuitionLL, input[name^="Budget.BudgetPickListItemLite"][name$=".TuitionLL"]')); if (!ins.length && !byId('IncomeTable')) return; sections.push('الإيرادات');
    const rows = ins.map((i) => i.closest('tr')); const used = new Set(); const cls = (r) => { const tds = r.querySelectorAll('td'); return tds.length > 1 ? norm(tds[1].textContent) : ''; };
    b.revenues.forEach((rv) => { const tr = rows.find((r) => cls(r) === norm(rv.class) && (!rv.program || norm(r.querySelector('td').textContent) === norm(rv.program))) || rows.find((r) => cls(r) === norm(rv.class));
      if (!tr) { notes.push('صفّ أقساط غير موجود على الموقع: ' + rv.class); return; } used.add(tr); ctx = rv.class;
      setVal(tr.querySelector('input.TuitionLL, input[name$=".TuitionLL"]'), rv.fee_ll); setVal(tr.querySelector('input.TuitionUSD, input[name$=".TuitionUSD"]'), rv.fee_usd); setVal(tr.querySelector('input.NumberOfStudents, input[name$=".NumberOfStudents"]'), rv.students); }); ctx = '';
    rows.forEach((r) => { if (!used.has(r)) notes.push('صفّ أقساط على الموقع وليس بالبرنامج (لم يُمَسّ): ' + cls(r)); });
  }
  function run(b, dry, sync) {
    filled = 0; matched = 0; DRY = !!dry; SYNC = !!sync; curE = null; siteStruct = null; siteClasses = null; Object.keys(siteStaff).forEach((k) => delete siteStaff[k]); ctx = ''; unmatched.length = 0; notes.length = 0; changes.length = 0; extra.length = 0; sections.length = 0;
    if (!b || !b.staff) return { title: 'لا موازنة', filled: 0, matched: 0, unmatched: [], notes: ['اجلب الموازنة من البرنامج أوّلاً'], changes: [], extra: [], sections: [] };
    [['معلومات المدرسة', fillInfo], ['الاستطلاع', fillSurvey], ['الموظفون', fillStaff], ['الهيكل', fillStructure], ['المعفيون', fillStudents], ['الصرف', fillSeverance], ['النفقات', fillExpenses], ['الإيرادات', fillRevenues]]
      .forEach(([nm, fn]) => { try { fn(b); } catch (e) { notes.push('⚠ ' + nm + ': ' + e.message); } });
    if (!sections.length) notes.push('لا قسم معروف مفتوح بهذه الصفحة — افتح قسماً من لائحة الأقسام (معلومات المدرسة، الاستطلاع، الملاك…) ثمّ أعد المحاولة');
    return { title: b.school + ' — ' + b.sy + (dry ? ' (مراجعة)' : ''), dry: DRY, sync: SYNC, filled, matched, unmatched: unmatched.slice(), notes: Array.from(new Set(notes)), changes: changes.slice(), extra: extra.slice(), sections: sections.slice(), site: { struct: siteStruct, classes: siteClasses, staff: Object.keys(siteStaff).map((k) => siteStaff[k]) } };
  }
  window.__msaMeheRun = run; // للفحص المحلي
  if (typeof chrome !== 'undefined' && chrome.runtime && chrome.runtime.onMessage) {
    chrome.runtime.onMessage.addListener((msg, sender, sendResponse) => { if (!msg || !msg.action) return;
      sendResponse(run(msg.budget, msg.action === 'check' || msg.action === 'checksync', msg.action === 'sync' || msg.action === 'checksync')); return true; });
  }
})();

<?php
/**
 * 👨‍👩‍👧📋 ملف التعويض العائلي الجماعي / Allocations familiales groupées (2026-09-24)
 * «بدل ما فوت على كل موظف: ملف فيه أسماء الموظفين وقدام كل موظف قديش تعويض الأولاد وقديش تعويض الزوجة ومن تاريخ لتاريخ
 *  متل الموجود بملفه — بحدّد أي فئة وأي مدرسة — وبس أحطّهم وأكبس طبّق يروح كل تعويض على ملف كل موظف»
 * الحفظ = نفس حفظ ملف الموظف حرفياً (familyAllowanceBulkApply ← applyFamilyAllowanceDates + recalcEmployeeYear) — لا قانون جديد ولا حساب جديد.
 * المتغيّر فقط يُحفَظ؛ المتعاقد لا يستحقّ (قانون المعلمين) فخاناته مقفولة.
 */
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/payroll_calculator.php';
requireLogin();
requireCsrf();
if (!canEdit()) { header('Location: ' . BASE_URL . 'index.php'); exit; }
ensureFamilyAllowanceDateColumns();

$currentPage = 'family_allowances';
$pageTitle = 'Allocations familiales / التعويض العائلي';
$db = getDB();
@set_time_limit(0);

// ===== النطاق: المدارس (🏫 2026-09-26 «بدي اقدر اختار كمان عدة مدارس»: وحدة لحالها أو مجموعة معاً أو الكل — pageSchoolScope) + الفئات + السنة + بحث + عرض =====
$schScope = pageSchoolScope();
$scopeAll = $schScope['all']; $scopeIds = $schScope['ids']; $scopeMulti = $schScope['multi'];
$hasScope = count($scopeIds) > 0;
$validCats = ['titulaire' => 'enseignant_titulaire', 'contractuel' => 'enseignant_contractuel', 'employe' => 'employe'];
$catLbl = ['titulaire' => 'الملاك', 'contractuel' => 'المتعاقدين', 'employe' => 'الموظفين'];
$rawCats = $_POST['cat'] ?? $_GET['cat'] ?? null;
$categories = array_values(array_intersect(is_array($rawCats) ? $rawCats : ($rawCats !== null ? [$rawCats] : []), array_keys($validCats)));
// ✅ (2026-09-24 «الفئة اللي حاطط عليها تشك مارك بس هي تبيّن، وإذا ما حطّيت على أي فئة ما لازم يبيّنوا موظفينها» ثم «اتفقنا نغيّر تشك مارك»):
//    حتى أوّل فتحة بلا أي تشك مارك — لا أحد يبيّن حتى يشيّك فئة (أو أكثر)؛ المشيّكة فقط تبيّن
$schoolYear = (string)($_GET['sy'] ?? $_POST['sy'] ?? (activeSchoolYear() === 'all' ? currentSchoolYear() : activeSchoolYear()));
if (!preg_match('/^\d{4}-\d{4}$/', $schoolYear)) $schoolYear = currentSchoolYear();
$q = trim((string)($_GET['q'] ?? $_POST['q'] ?? ''));
$show = in_array($_GET['show'] ?? $_POST['show'] ?? 'all', ['all', 'with', 'without'], true) ? ($_GET['show'] ?? $_POST['show'] ?? 'all') : 'all';

// قيد النطاق بصيغة SQL (alias e) — المصدر الواحد للعرض والحفظ معاً
$scopeSql = ''; $scopeParams = [];
$scopeSql .= pageSchoolScopeSql($schScope, 'e.school_id'); // مدرسة أو مجموعة أو كل الفاعلة
// ☑️⚡ (2026-09-26 «بس حدّد الفئة هي اللي لازم تبيّن مش العكس» — ثالث مرّة): الفئة **لا تُرسَل للسيرفر**: كل فئات النطاق تُحمَّل مرّة واحدة
//    وكل صفّ يحمل data-cat، والتشك مارك يخفي/يبيّن الصفوف فوراً بالمتصفّح (faApplyLiveFilter) بلا أي إعادة تحميل ولا انتظار —
//    الصفوف غير المشيّكة تصل مخفيّة (style=display:none) فتبقى الصفحة صحيحة حتى بلا جافاسكريبت. المجاميع تُحسب من الصفوف الظاهرة.
[$yf, $yp] = yearEmploymentFilter($schoolYear, 'e.'); // موظفو السنة (راتب أو دخول ضمنها؛ التارك من الكل قبلها لا يظهر)
$scopeSql .= $yf; $scopeParams = array_merge($scopeParams, $yp);

$backQ = $schScope['query'] . '&sy=' . urlencode($schoolYear) . '&show=' . $show . '&cat_set=1' . ($q !== '' ? '&q=' . urlencode($q) : '');
foreach ($categories as $c) $backQ .= '&cat[]=' . urlencode($c);

// ===== طبّق: المتغيّر فقط يُحفَظ كما يحفظه ملف الموظف =====
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $hasScope && ($_POST['action'] ?? '') === 'apply') {
    if (!$scopeAll && isSuperAdmin()) { $_SESSION['active_schools'] = $scopeIds; unset($_SESSION['report_schools']); } // المدارس المختارة بالصفحة = القصد الصريح (المبدّل الأعلى يتبعها)
    $lkSchools = $scopeIds;
    $lkHit = array_values(array_filter($lkSchools, fn($sid) => isSchoolYearLocked($sid, $schoolYear)));
    if ($lkHit) { $_SESSION['flash_error'] = yearLockedMsg($lkHit[0], $schoolYear); }
    else {
        $rows = is_array($_POST['fa'] ?? null) ? $_POST['fa'] : [];
        $res = familyAllowanceBulkApply($db, $rows, $schoolYear, $scopeSql, $scopeParams, (string)($_SESSION['username'] ?? ''));
        if ($res['changed'] > 0) {
            $names = $res['names']; $more = count($names) > 8 ? ' … (+' . (count($names) - 8) . ')' : '';
            $_SESSION['flash_success'] = '✅ طُبّق التعويض العائلي على ملف ' . $res['changed'] . ' موظف وأُعيد حساب رواتب ' . $res['recalc'] . ' للسنة ' . $schoolYear
                . ' — ' . implode('، ', array_slice($names, 0, 8)) . $more . ($res['skipped'] ? ' (تُخطّي ' . $res['skipped'] . ': متعاقد أو خارج النطاق)' : '');
        } else $_SESSION['flash_error'] = 'ما في أي تغيير — كل القيم مطابقة لملفات الموظفين.' . ($res['skipped'] ? ' (' . $res['skipped'] . ' متعاقد لا يستحقّ)' : '');
    }
    header('Location: ' . BASE_URL . 'pages/family_allowances.php?' . $backQ);
    exit;
}

// ===== ⚖️📅 (2026-12-12) قرار تعويض عائلي جديد «ابتداءً من تاريخ»: معاينة ⇒ اعتماد ⇒ تراجع (familyAllowanceDecision*) =====
$decAct = ($_SERVER['REQUEST_METHOD'] === 'POST') ? (string)($_POST['action'] ?? '') : '';
if (in_array($decAct, ['dec_preview', 'dec_apply', 'dec_cancel', 'dec_undo'], true) && $hasScope) {
    $decNum = function ($v): ?int { $v = trim((string)$v); if ($v === '') return null; return max(0, (int)round((float)str_replace([',', ' '], '', $v))); };
    $decWho = (string)($_SESSION['username'] ?? '');
    $decGo = function (string $extra = '') use ($backQ) { header('Location: ' . BASE_URL . 'pages/family_allowances.php?' . $backQ . $extra); exit; };
    if ($decAct === 'dec_cancel') { unset($_SESSION['fa_dec']); $decGo(); }
    if ($decAct === 'dec_preview') {
        $dCats = array_values(array_intersect(is_array($_POST['dc'] ?? null) ? $_POST['dc'] : [], array_keys($validCats)));
        $dFrom = trim((string)($_POST['dfrom'] ?? '')); $dCh = $decNum($_POST['dchild'] ?? ''); $dSp = $decNum($_POST['dspouse'] ?? '');
        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $dFrom)) $_SESSION['flash_error'] = 'Choisissez le mois de début / اختَر «ابتداءً من» أيّ شهر.';
        elseif ($dCh === null && $dSp === null) $_SESSION['flash_error'] = 'Saisissez le montant par enfant et/ou celui de l’épouse / اكتب تعويض الولد أو تعويض الزوجة (أو الاثنين).';
        elseif (!$dCats) $_SESSION['flash_error'] = 'Cochez au moins une catégorie / اختَر فئة واحدة على الأقلّ.';
        else { $_SESSION['fa_dec'] = ['from' => $dFrom, 'child' => $dCh, 'spouse' => $dSp, 'cats' => $dCats, 'scope' => $schScope['query'], 'sy' => $schoolYear]; $decGo('&dec=1#faDec'); }
        $decGo('#faDec');
    }
    if ($decAct === 'dec_apply') {
        $dp = $_SESSION['fa_dec'] ?? null;
        if (!is_array($dp) || ($dp['scope'] ?? '') !== $schScope['query'] || ($dp['sy'] ?? '') !== $schoolYear) { unset($_SESSION['fa_dec']); $_SESSION['flash_error'] = 'La sélection a changé — refaites l’aperçu / تغيّر الاختيار — أعِد المعاينة.'; $decGo('#faDec'); }
        $dEng = lawEngineFromYm((string)$dp['from']);   // 📅 الأشهر التي مرّت لا تُعاد كتابتها: القرار يدخل الراتب من شهر الكتابة، وفرق ما قبله = مفعول رجعي
        $dSy = schoolYearOfMonth((int)substr($dEng, 0, 4), (int)substr($dEng, 5, 2));
        $lkHit = array_values(array_filter($scopeIds, fn($sid) => isSchoolYearLocked($sid, $dSy)));
        if ($lkHit) { $_SESSION['flash_error'] = yearLockedMsg($lkHit[0], $dSy); $decGo('&dec=1#faDec'); }
        $dPlan = familyAllowanceDecisionPlan($db, $dEng, $dp['child'], $dp['spouse'], $dp['cats'], $scopeSql, $scopeParams);
        $dKeys = array_map('strval', is_array($_POST['dk'] ?? null) ? $_POST['dk'] : []);
        $res = familyAllowanceDecisionApply($db, $dPlan, $dKeys, $dEng, $dp['child'], $dp['spouse'], $dp['cats'], (string)$schScope['label'], $decWho, (string)$dp['from'], date('Y-m'));
        unset($_SESSION['fa_dec']);
        if ($res['emps'] > 0) $_SESSION['flash_success'] = '✅ Décision appliquée à ' . $res['emps'] . ' employé(s) à partir de ' . $dp['from'] . ' — les mois précédents et les mois payés restent inchangés / طُبّق القرار على ' . $res['emps'] . ' موظف ابتداءً من ' . $dp['from']
            . ' — الأشهر التي قبله والأشهر المدفوعة لم تُمسّ.' . ($dEng !== $dp['from'] ? ' ⏪ مفعول رجعي: الأشهر من ' . $dp['from'] . ' حتى قبل ' . $dEng . ' بقيت كما قُبضت — فرقها يطلع بصفحة المفعول الرجعي / Rétroactif : les mois passés ne sont pas modifiés.' : '') . ($res['locked'] ? ' (' . $res['locked'] . ' سنة مقفلة لم يُعَد حسابها)' : '');
        else $_SESSION['flash_error'] = 'Aucun employé sélectionné — rien n’a changé / لم يُختَر أيّ موظف — لم يتغيّر شيء.';
        $decGo('#faDec');
    }
    if ($decAct === 'dec_undo') {
        $res = familyAllowanceDecisionUndo($db, (int)($_POST['dec_id'] ?? 0), $decWho);
        $_SESSION[$res['emps'] > 0 || $res['reverted'] > 0 ? 'flash_success' : 'flash_error'] = ($res['emps'] > 0 || $res['reverted'] > 0)
            ? '↩️ Décision annulée : ' . $res['reverted'] . ' ligne(s) remise(s) comme avant / تراجع عن القرار: رجع ' . $res['reverted'] . ' سطراً كما كان قبله.' . ($res['kept'] ? ' (' . $res['kept'] . ' سطراً عُدّل بعد القرار فبقي كما هو)' : '')
            : 'Décision introuvable ou déjà annulée / القرار غير موجود أو سبق التراجع عنه.';
        $decGo('#faDec');
    }
}

include __DIR__ . '/../includes/header.php';

// ===== الصفوف =====
$rows = [];
if ($hasScope) {
    $sql = "SELECT e.*, s.name_ar AS school_ar, s.name_fr AS school_fr FROM employees e LEFT JOIN schools s ON s.id = e.school_id WHERE e.is_deleted = 0" . $scopeSql;
    $params = $scopeParams;
    if ($q !== '') {
        $sql .= " AND (CONCAT_WS(' ', e.first_name_ar, e.last_name_ar, e.first_name_fr, e.last_name_fr, e.father_name_ar) LIKE ? OR CONCAT_WS(' ', e.last_name_ar, e.first_name_ar) LIKE ?)";
        $params[] = '%' . $q . '%'; $params[] = '%' . $q . '%';
    }
    if ($show === 'with') $sql .= " AND (COALESCE(e.family_allowance_spouse_lbp,0) > 0 OR COALESCE(e.family_allowance_children_lbp,0) > 0)";
    if ($show === 'without') $sql .= " AND COALESCE(e.family_allowance_spouse_lbp,0) = 0 AND COALESCE(e.family_allowance_children_lbp,0) = 0";
    $sql .= " ORDER BY e.school_id, FIELD(e.employee_type,'enseignant_titulaire','employe','enseignant_contractuel'),
              COALESCE(NULLIF(e.last_name_ar,''),e.last_name_fr), COALESCE(NULLIF(e.first_name_ar,''),e.first_name_fr)";
    $st = $db->prepare($sql); $st->execute($params);
    $rows = $st->fetchAll(PDO::FETCH_ASSOC);
}
// الشهر المرجعي لعمود «الساري»: هذا الشهر إن كان ضمن السنة المختارة وإلا أوّل شهر فيها (تشرين الأول)
[$syY1] = schoolYearToYears($schoolYear);
$refM = (int)date('n'); $refY = (int)date('Y');
if (schoolYearOfDate(date('Y-m-01')) !== $schoolYear) { $refM = 10; $refY = (int)$syY1; }
$typeLbl = ['enseignant_titulaire' => 'ملاك', 'enseignant_contractuel' => 'متعاقد', 'employe' => 'موظف'];
$typeLblFr = ['enseignant_titulaire' => 'Titulaire', 'enseignant_contractuel' => 'Contractuel', 'employe' => 'Employé'];
$typeCls = ['enseignant_titulaire' => 'fa-t', 'enseignant_contractuel' => 'fa-c', 'employe' => 'fa-e'];
$nWith = 0; $totSp = 0; $totCh = 0; $totCur = 0;
foreach ($rows as $r) { $v = familyAllowanceForMonth($r, $refM, $refY); if ($v > 0) $nWith++; $totCur += $v; if (familyAllowanceEligible($r)) { $totSp += (int)$r['family_allowance_spouse_lbp']; $totCh += (int)$r['family_allowance_children_lbp']; } }
$mo = fn($d) => ($d && (string)$d !== '0000-00-00') ? substr((string)$d, 0, 7) : '';
?>
<style>
/* 📌 (2026-09-26 «بس انزل بالصفحة لازم عناوين الصفحة يضلّوا مبيّنين»): بلا حاوية تمرير حول الجدول حتى يلتصق رأس الجدول
   بأعلى الشاشة (تحت الشريط العلوي الملتصق) أثناء تمرير الصفحة؛ العرض الزائد يمرَّر أفقياً على مستوى الصفحة بلا قصّ */
.fa-wrap { overflow:visible; }
.card.fa-card { overflow:visible; }
:root { --msa-top: 0px; }
table.fa-table { width:100%; border-collapse:collapse; font-size:13px; }
.fa-table th, .fa-table td { border:1px solid #e2e8f0; padding:5px 4px; text-align:center; vertical-align:middle; white-space:nowrap; }
.fa-table thead th { background:#1F4E5F; color:#fff; font-weight:700; position:sticky; top:var(--msa-top); z-index:2; }
.fa-table thead tr.sub th { background:#2b6478; font-weight:600; font-size:12px; top:calc(var(--msa-top) + 33px); }
.fa-table th.sp, .fa-table td.sp { background:#fdf2f8; } .fa-table thead th.sp { background:#9d174d; } .fa-table thead tr.sub th.sp { background:#be185d; }
.fa-table th.ch, .fa-table td.ch { background:#eff6ff; } .fa-table thead th.ch { background:#1d4ed8; } .fa-table thead tr.sub th.ch { background:#2563eb; }
.fa-table td.nm { text-align:right; font-weight:700; white-space:normal; min-width:150px; }
.fa-table td.nm a { color:#1F4E5F; text-decoration:none; } .fa-table td.nm a:hover { text-decoration:underline; }
.fa-table td.nm small { display:block; color:#64748b; font-weight:400; font-size:11.5px; }
/* 🧹 (2026-12-12 p1) أسماء أصناف هذه الصفحة تبدأ بـfa- فكانت Font Awesome تحقن أيقونة: سطر فارغ بمربّع تحت رأس الجدول (.fa-table) وحرف E/T/C قبل شارة الفئة (.fa-e/.fa-t/.fa-c) */
table.fa-table::before, .fa-badge::before, .fa-kpi::before, .fa-bar::before, .fa-note::before, .fa-law::before, .fa-filters::before, .fa-wrap::before, .fa-tot::before, .fa-act::before { content:none !important; display:none !important; }
/* 📐 (2026-12-12 p1 «الجدول أعرض من الصفحة»): خانات أضيق + الشهر نصّاً «10/2026» خارج التعديل (خانة الشهر تظهر فقط بالصفّ المفتوح للتعديل) ⇒ الجدول ضمن الصفحة والقائمة مثبّتة */
.fa-table input.amt { width:96px; text-align:center; font-weight:700; direction:ltr; }
.fa-table input.amt.pc { width:92px; }
.fa-table input.amt.calc { border-color:transparent; background:#e2e8f0; cursor:default; }
.fa-table input.mon { width:112px; direction:ltr; font-size:11.5px; font-family:inherit; padding:4px 3px; }
.fa-table input.mon::-webkit-calendar-picker-indicator { margin:0; padding:0; }
.fa-table tr[data-id]:not(.editing) > td > input.mon { display:none; }
.fa-table tr[data-id].editing > td > .mon-t { display:none; }
.fa-table .mon-t { direction:ltr; display:inline-block; font-weight:600; color:#334155; }
.fa-table input.pc:disabled { background:transparent !important; border-color:transparent !important; }
.fa-table td.fa-note { white-space:normal; min-width:90px; }
.fa-table td.nb { font-weight:800; color:#1e3a8a; direction:ltr; }
.fa-table td.nb.z { color:#94a3b8; font-weight:400; }
.fa-table input { padding:4px 6px; border:1px solid #cbd5e1; border-radius:5px; background:#fff; }
.fa-table input:focus { outline:2px solid #3b82f6; border-color:#3b82f6; }
.fa-table input[readonly] { border-color:transparent; background:transparent; cursor:default; }
.fa-table input[readonly]::-webkit-calendar-picker-indicator { display:none; }
.fa-table tr.editing td { background:#fefce8 !important; }
.fa-table tr.editing input:not([disabled]) { border-color:#f59e0b; background:#fff; }
.fa-act .btn { padding:3px 8px; font-size:12px; }
.fa-table tr.changed td { background:#fef9c3 !important; }
.fa-table tr.changed td.nm::before { content:'✏️ '; }
.fa-table tr.na td { background:#f8fafc; color:#94a3b8; }
.fa-table tfoot th { font-size:13.5px; font-weight:800; position:sticky; bottom:0; }
.fa-table tr.na input { background:#f1f5f9; color:#94a3b8; }
.fa-chg-tbl td { border:none; padding:3px 4px; }
.fa-chg-tbl input.amt { width:130px; } .fa-chg-tbl input.mon { width:140px; }
.fa-badge { display:inline-block; padding:1px 8px; border-radius:999px; font-size:11px; font-weight:700; }
.fa-t { background:#dcfce7; color:#166534; } .fa-c { background:#fee2e2; color:#991b1b; } .fa-e { background:#e0e7ff; color:#3730a3; }
.fa-tot { font-weight:800; color:#1F4E5F; }
.fa-note { color:#b45309; font-size:11px; white-space:normal; max-width:120px; }
/* ⚖️📅 (2026-12-12) بطاقة «قرار جديد ابتداءً من شهر» — خارج ورقة الطباعة */
.fa-dec { border:1px solid #c7d2fe; background:#f8faff; border-radius:10px; padding:12px 14px; margin:0 0 12px; }
.fa-dec::before, .fa-dec *[class^="fa-dec"]::before { content:none !important; }
.fa-dec-h { font-weight:800; color:#1e3a8a; font-size:14.5px; margin-bottom:4px; }
.fa-dec-x, .fa-dec-n { color:#475569; font-size:12.5px; line-height:1.7; display:block; }
.fa-dec-f { display:flex; gap:12px; flex-wrap:wrap; align-items:flex-end; margin:10px 0 6px; }
.fa-dec-f > label, .fa-dec-c { display:flex; flex-direction:column; gap:3px; font-size:12.5px; font-weight:700; color:#334155; margin:0; }
.fa-dec-f input.form-control { width:170px; } .fa-dec-f input.fd-amt { direction:ltr; text-align:center; font-weight:700; }
.fa-dec-c .school-checks { display:flex; flex-direction:row; flex-wrap:wrap; gap:8px 10px; padding:5px 8px; } .fa-dec-c .school-checks .chk { display:inline-flex; width:auto; border:1px solid #cbd5e1; background:#fff; padding:4px 10px; font-weight:600; align-items:center; gap:6px; margin:0; }
.fa-dec-c .school-checks .chk:has(input:checked), .fa-dec-c .school-checks .chk:has(input:checked) span { color:#fff !important; }
.fa-dec-c .school-checks .chk input { width:16px; height:16px; margin:0; } .fa-dec-c .school-checks .chk:has(input:checked) { background:#dbeafe; border-color:#1d4ed8; color:#1e3a8a; }
.fa-dec-p { border-top:1px dashed #c7d2fe; margin-top:10px; padding-top:10px; }
.fa-dec-ph { font-weight:700; color:#1e3a8a; margin-bottom:6px; }
table.fa-dec-t { border-collapse:collapse; font-size:13px; margin:6px 0; background:#fff; max-width:100%; }
.fa-dec-t th, .fa-dec-t td { border:1px solid #e2e8f0; padding:5px 9px; text-align:center; vertical-align:middle; }
.fa-dec-t thead th { background:#1F4E5F; color:#fff; } .fa-dec-t tfoot th { background:#eef2ff; }
.fa-dec-t td.nm { text-align:start; font-weight:700; } .fa-dec-t td.nm small { display:block; font-weight:400; color:#64748b; font-size:11.5px; text-align:left; }
.fa-dec-t td.rk { color:#b45309; font-size:11.5px; } .fa-dec-t tr.un td { color:#94a3b8; text-decoration:line-through; } .fa-dec-t tr.un td:last-child { text-decoration:none; }
.fa-dec-b { display:flex; gap:10px; margin-top:8px; } .fa-dec-no { margin:6px 0; font-size:12.5px; color:#475569; } .fa-dec-l { margin-top:12px; } .fa-dec-u { font-size:12px; color:#64748b; }
.fa-kpis { display:flex; gap:10px; flex-wrap:wrap; margin:0 0 12px; }
.fa-kpi { flex:1; min-width:150px; background:#f8fafc; border:1px solid #e2e8f0; border-radius:10px; padding:8px 12px; display:flex; gap:10px; align-items:center; }
.fa-kpi .v { font-size:20px; font-weight:800; color:#1F4E5F; } .fa-kpi .l { font-size:11.5px; color:#64748b; }
.fa-bar { position:sticky; bottom:0; background:#fff; border-top:2px solid #1F4E5F; padding:10px 14px; display:flex; gap:12px; align-items:center; flex-wrap:wrap; z-index:5; box-shadow:0 -4px 12px rgba(0,0,0,.06); }
.fa-bar .cnt { font-weight:800; color:#b45309; }
.fa-law { background:#f8fafc; border:1px solid #e2e8f0; border-radius:8px; padding:8px 12px; font-size:12.5px; color:#475569; line-height:1.8; margin-bottom:10px; }
.fa-filters { display:flex; gap:10px; flex-wrap:wrap; align-items:flex-end; margin-bottom:10px; }
.fa-filters .form-group { margin:0; min-width:150px; }
/* ☑️ (2026-09-26 «حاطط تشك مارك قدّام المتعاقدين مش الموظفين»): بالعربي الصندوق يقع يمين كلمته فيبدو كأنّه للكلمة التالية —
   كل فئة بإطار مستقلّ (الصندوق + الكلمة معاً) بفراغ واضح بينها، كخانات المدارس */
.fa-cats .school-checks { gap:8px 18px; padding:6px 10px; }
.fa-cats .school-checks .chk { border:1px solid #cbd5e1; background:#fff; padding:4px 10px; font-weight:600; direction:rtl; }
.fa-cats .school-checks .chk input { margin:0 0 0 6px; width:16px; height:16px; }
.fa-cats .school-checks .chk:has(input:checked) { background:#dbeafe; border-color:#1d4ed8; color:#1e3a8a; }
@media print { .fa-bar, .fa-filters, .no-print { display:none !important; } .fa-table input { border:none; background:transparent; } }
</style>

<div class="card fa-card"><?php /* 📌 fa-card: بلا قصّ (overflow) حتى يلتصق رأس الجدول أثناء التمرير */ ?>
    <div class="card-header"><h3>
        <span dir="ltr"><i class="fas fa-people-roof"></i> Allocations familiales — fichier groupé</span>
        <div style="font-size:0.85em;font-weight:600;opacity:0.9">التعويض العائلي — ملف جماعي لكل الموظفين</div>
    </h3></div>
    <div class="card-body">
        <div class="fa-law">
            <div dir="ltr" style="text-align:left" class="rl-o-fr">Devant chaque employé, saisissez l’<strong>allocation de l’épouse</strong> et celle des <strong>enfants</strong> en L.L, avec la durée « du mois → au mois », puis cliquez sur <strong>Appliquer</strong> :
            tout est enregistré dans le dossier de chaque employé (même enregistrement que sa fiche) et les salaires de l’année choisie sont recalculés. « Du » vide avec un montant = à partir du premier mois non payé · « Au » vide = continu · pour l’arrêter, mettez « Au mois » sans remettre le montant à zéro.
            <strong>Titulaire</strong> : de l’école · <strong>Employé</strong> (Code du travail) : de la CNSS · <strong>Contractuel</strong> : non éligible (loi des enseignants), cases verrouillées · pas de partage entre époux.
            <br>🧒 <strong>Par enfant × nombre d’enfants :</strong> saisissez le montant d’un enfant ; le programme le multiplie par le nombre d’enfants du dossier et remplit le total. Vide = le total reste tel qu’il est écrit.
            <br>📅 <strong>Changement en cours d’année :</strong> le bouton « Mensuel » ouvre des lignes : type + à partir du mois + nouveau montant — valable à partir de ce mois jusqu’au changement suivant (0 = arrêt).</div>
            <div dir="rtl" class="rl-o-ar">اكتب قدّام كل موظف <strong>تعويض الزوجة</strong> و<strong>تعويض الأولاد</strong> بالليرة ومدّة كل واحد «من شهر ← إلى شهر»، ثم اكبس <strong>طبّق</strong>:
            يروح كل شي على ملف كل موظف (نفس حفظ ملفه) ويُعاد حساب رواتب السنة المختارة. «من» فارغ مع مبلغ = من أوّل شهر غير مدفوع · «إلى» فارغ = مستمرّ · لإيقافه حطّ «إلى شهر» لا تصفّر المبلغ.
            <strong>الملاك</strong> من المدرسة · <strong>الموظف</strong> خاضع لقانون العمل من الضمان · <strong>المتعاقد</strong> لا يستحقّ (قانون المعلمين) فخاناته مقفولة · لا يُقسَّم بين الزوجين.
            <br>🧒 <strong>للولد الواحد × عدد الأولاد:</strong> اكتب قديش بيطلع للولد الواحد والبرنامج بيضربه بعدد الأولاد المسجَّل بملفّه وبيحطّ المجموع لحاله. فارغ = المجموع بيبقى متل ما هو مكتوب.
            <br>📅 <strong>تغيّر المبلغ خلال السنة:</strong> زرّ «شهري» قدّام الموظف يفتح سطوراً: النوع + من شهر + المبلغ الجديد — يسري من ذلك الشهر ويبقى نفسه بكل الأشهر بعده حتى تغيّره بشهر آخر (0 = يوقف).</div>
        </div>

        <form method="GET" class="fa-filters no-print" id="faFilter" autocomplete="off">
            <?= pageSchoolPickerHtml($schScope, 'faFilter') ?>
            <div class="form-group">
                <label class="form-label">Année scolaire / السنة الدراسية</label>
                <input type="text" name="sy" class="form-control" value="<?= e($schoolYear) ?>" onchange="this.form.submit()" style="width:120px">
            </div>
            <div class="form-group fa-cats">
                <label class="form-label">Catégorie / الفئة</label>
                <input type="hidden" name="cat_set" value="1">
                <div class="school-checks">
                <?php foreach ($catLbl as $k => $l): ?>
                    <label class="chk"><input type="checkbox" autocomplete="off" name="cat[]" value="<?= $k ?>" <?= in_array($k, $categories, true) ? 'checked' : '' ?> onchange="window.faApplyLiveFilter&&faApplyLiveFilter()"> <?= $l ?></label>
                <?php endforeach; ?>
                </div>
            </div>
            <div class="form-group">
                <label class="form-label">Afficher / أظهر</label>
                <select name="show" class="form-select" onchange="this.form.submit()">
                    <option value="all" <?= $show === 'all' ? 'selected' : '' ?>>الكل / Tous</option>
                    <option value="with" <?= $show === 'with' ? 'selected' : '' ?>>عندهم تعويض / Avec allocation</option>
                    <option value="without" <?= $show === 'without' ? 'selected' : '' ?>>بلا تعويض / Sans allocation</option>
                </select>
            </div>
            <div class="form-group">
                <label class="form-label">Recherche / بحث بالاسم</label>
                <input type="text" name="q" class="form-control" value="<?= e($q) ?>" placeholder="اسم…" style="width:160px">
            </div>
            <div class="form-group"><button type="submit" class="btn btn-secondary"><i class="fas fa-filter"></i> Filtrer / فلتر</button></div>
        </form>

<?php if ($hasScope): ?>
<?php /* ⚖️📅 (2026-12-12 «اذا طلع تعويض عيلة جديد بتاريخ معين» + «لأيّ فئة» + «القديم ما ينمحى») قرار جديد ابتداءً من شهر: معاينة ⇒ اعتماد ⇒ تراجع — خارج ورقة الطباعة */
        $B = fn(string $fr, string $ar) => '<span class="rl-o-fr">' . $fr . '</span><span class="rl-o-sep"> / </span><span class="rl-o-ar">' . $ar . '</span>';
        $decP = (isset($_GET['dec']) && is_array($_SESSION['fa_dec'] ?? null) && ($_SESSION['fa_dec']['scope'] ?? '') === $schScope['query'] && ($_SESSION['fa_dec']['sy'] ?? '') === $schoolYear) ? $_SESSION['fa_dec'] : null;
        $decEng = $decP ? lawEngineFromYm((string)$decP['from']) : ''; $decRetro = $decP ? lawRetroMonths((string)$decP['from'], $decEng) : [];
        $decPlan = $decP ? familyAllowanceDecisionPlan($db, $decEng, $decP['child'], $decP['spouse'], $decP['cats'], $scopeSql, $scopeParams) : [];
        $decList = familyAllowanceDecisionsList($db);
        $decCatFr = ['titulaire' => 'Titulaires', 'contractuel' => 'Contractuels', 'employe' => 'Employés'];
        $decKind = ['children' => ['Enfants', 'الأولاد'], 'spouse' => ['Épouse', 'الزوجة']];
        $decSkip = ['n0' => ['Aucun enfant n’y a droit (âge ou papier de l’année)', 'ما في ولد بيطلعلو (العمر أو ورقة السنة)'], 'nodob' => ['Dates de naissance des enfants manquantes — à écrire dans sa fiche', 'ناقص تاريخ ولادة الأولاد — تُكتب بملفّه'], 'same' => ['Déjà à ce montant', 'على هذا المبلغ أصلاً'],
            'off' => ['Allocation désactivée dans sa fiche — non concerné', 'الاحتساب مطفأ بملفّه — لا يطلع له تعويض'], 'spw' => ['Conjoint travaille : pas d’allocation épouse', 'الزوج يعمل: لا تعويض زوجة'],
            'nc' => ['« Conjoint travaille ? » non confirmé dans sa fiche — pas d’allocation épouse avant confirmation', 'خانة «الزوج/الزوجة يعمل؟» غير مأكّدة بملفّه — لا تعويض زوجة قبل التأكيد'], 'win' => ['La période écrite dans sa fiche ne couvre pas ce mois', 'مدّة التعويض المكتوبة بملفّه لا تغطّي هذا الشهر'], 'imp' => ['Allocation déjà stockée sans montant dans sa fiche — écrire d’abord le montant dans sa fiche', 'له تعويض مخزَّن بلا مبلغ بملفّه — يُكتب المبلغ بملفّه أوّلاً']];   // 15/12/2026
        $decNote = ['off' => ['compte désactivé dans sa fiche', 'الاحتساب مطفأ بملفّه'], 'spw' => ['conjoint travaille : pas d’allocation épouse', 'الزوج يعمل: لا تعويض زوجة'], 'later' => ['a un changement ultérieur qui prendra le relais', 'عنده تغيير لاحق يسري من شهره']];
        ?>
        <div class="fa-dec no-print" id="faDec">
            <div class="fa-dec-h"><i class="fas fa-scale-balanced"></i> <?= $B('Nouvelle décision d’allocation familiale — à partir d’un mois', 'قرار تعويض عائلي جديد — ابتداءً من شهر') ?></div>
            <div class="fa-dec-x"><?= $B('Le programme applique le nouveau montant à partir du mois choisi. Les mois précédents gardent l’ancien montant, les mois payés ne changent pas, et chaque décision reste enregistrée ci-dessous.', 'البرنامج يطبّق المبلغ الجديد من الشهر المختار. الأشهر التي قبله تبقى على المبلغ القديم، والأشهر المدفوعة لا تتغيّر، وكل قرار يبقى مسجَّلاً تحت.') ?></div>
            <form method="POST" class="fa-dec-f no-quicksave" autocomplete="off">
                <?= csrfField() ?><input type="hidden" name="action" value="dec_preview">
                <?= $schScope['hidden'] ?><input type="hidden" name="sy" value="<?= e($schoolYear) ?>"><input type="hidden" name="show" value="<?= e($show) ?>"><input type="hidden" name="q" value="<?= e($q) ?>"><input type="hidden" name="cat_set" value="1">
                <?php foreach ($categories as $c): ?><input type="hidden" name="cat[]" value="<?= e($c) ?>"><?php endforeach; ?>
                <label><span><?= $B('À partir de', 'ابتداءً من') ?></span><input type="month" name="dfrom" class="form-control" value="<?= e($decP['from'] ?? '') ?>" required></label>
                <label><span><?= $B('Par enfant (L.L)', 'تعويض الولد الواحد (ل.ل)') ?></span><input type="text" inputmode="numeric" name="dchild" class="form-control fd-amt" value="<?= isset($decP['child']) ? number_format((int)$decP['child']) : '' ?>" placeholder="—"></label>
                <label><span><?= $B('Épouse (L.L)', 'تعويض الزوجة (ل.ل)') ?></span><input type="text" inputmode="numeric" name="dspouse" class="form-control fd-amt" value="<?= isset($decP['spouse']) ? number_format((int)$decP['spouse']) : '' ?>" placeholder="—"></label>
                <div class="fa-dec-c"><span><?= $B('Pour quelle catégorie', 'لأيّ فئة') ?></span>
                    <div class="school-checks">
                        <label class="chk"><input type="checkbox" id="fdAll" autocomplete="off"> <?= $B('Toutes', 'الكل') ?></label>
                        <?php foreach ($catLbl as $k => $l): ?><label class="chk"><input type="checkbox" class="fd-cat" autocomplete="off" name="dc[]" value="<?= $k ?>" <?= in_array($k, $decP['cats'] ?? [], true) ? 'checked' : '' ?>> <?= $B($decCatFr[$k], $l) ?></label><?php endforeach; ?>
                    </div>
                </div>
                <button type="submit" class="btn btn-primary"><i class="fas fa-eye"></i> <?= $B('Aperçu', 'معاينة') ?></button>
            </form>
            <small class="fa-dec-n"><?= $B('Case vide = ce type n’est pas touché · 0 = arrêt à partir de ce mois · Contractuel : non éligible selon la loi des enseignants — il n’est concerné que si vous cochez sa catégorie.', 'خانة فارغة = هذا النوع لا يُمسّ · 0 = يوقف من هذا الشهر · المتعاقد لا يستحقّ بقانون المعلّمين — لا يشمله القرار إلا إذا اخترتَ فئته.') ?></small>
<?php if ($decP && $decRetro): ?>
            <div class="alert alert-warning" style="margin:8px 0;font-weight:700">⏪ <?= $B('Loi rétroactive : ' . count($decRetro) . ' mois déjà passés (' . substr($decRetro[0], 5, 2) . '/' . substr($decRetro[0], 0, 4) . ' → ' . substr(end($decRetro), 5, 2) . '/' . substr(end($decRetro), 0, 4) . ') ne sont pas modifiés — leur différence sort dans la page « Rétroactif ». Le salaire prend le nouveau montant à partir de ' . substr($decEng, 5, 2) . '/' . substr($decEng, 0, 4) . '.',
                'قانون بمفعول رجعي: ' . count($decRetro) . ' أشهر مرقت (' . substr($decRetro[0], 5, 2) . '/' . substr($decRetro[0], 0, 4) . ' ← ' . substr(end($decRetro), 5, 2) . '/' . substr(end($decRetro), 0, 4) . ') ما بتتغيّر — فرقها بيطلع بصفحة «المفعول الرجعي». الراتب بياخد الرقم الجديد من ' . substr($decEng, 5, 2) . '/' . substr($decEng, 0, 4) . '.') ?></div>
<?php endif; ?>
<?php if ($decP): $decOk = array_filter($decPlan, fn($p) => $p['skip'] === null); $decNo = array_filter($decPlan, fn($p) => $p['skip'] !== null);
            $decSumO = array_sum(array_column($decOk, 'old')); $decSumN = array_sum(array_column($decOk, 'new')); $decContr = count(array_filter($decOk, fn($p) => $p['type'] === 'enseignant_contractuel')); ?>
            <form method="POST" class="fa-dec-p no-quicksave" id="faDecP">
                <?= csrfField() ?><input type="hidden" name="action" value="dec_apply" id="fdAct">
                <?= $schScope['hidden'] ?><input type="hidden" name="sy" value="<?= e($schoolYear) ?>"><input type="hidden" name="show" value="<?= e($show) ?>"><input type="hidden" name="q" value="<?= e($q) ?>"><input type="hidden" name="cat_set" value="1">
                <?php foreach ($categories as $c): ?><input type="hidden" name="cat[]" value="<?= e($c) ?>"><?php endforeach; ?>
                <div class="fa-dec-ph"><?= $B('Aperçu — rien n’est encore appliqué', 'معاينة — لم يُطبَّق شيء بعد') ?> · <?= $B('à partir de', 'ابتداءً من') ?> <b dir="ltr"><?= e(substr($decP['from'], 5, 2) . '/' . substr($decP['from'], 0, 4)) ?></b>
                    <?php if ($decP['child'] !== null): ?> · <?= $B('par enfant', 'للولد') ?> <b dir="ltr"><?= number_format((int)$decP['child']) ?></b><?php endif; ?>
                    <?php if ($decP['spouse'] !== null): ?> · <?= $B('épouse', 'الزوجة') ?> <b dir="ltr"><?= number_format((int)$decP['spouse']) ?></b><?php endif; ?>
                    · <?= e($schScope['label']) ?></div>
<?php if ($decContr): ?><div class="alert alert-warning" style="margin:8px 0"><i class="fas fa-triangle-exclamation"></i> <?= $B($decContr . ' ligne(s) de contractuels : selon la loi des enseignants ils ne sont pas éligibles — ils recevront l’allocation parce que vous avez coché leur catégorie. Décochez ceux que vous ne voulez pas.', $decContr . ' سطراً لمتعاقدين: بقانون المعلّمين لا يستحقّون — سيأخذون التعويض لأنّك اخترتَ فئتهم. شيل التشك عمّن لا تريده.') ?></div><?php endif; ?>
<?php if (!$decOk): ?><div class="alert alert-info" style="margin:8px 0"><?= $B('Personne à modifier avec ces choix.', 'لا أحد يتغيّر عنده شيء بهذا الاختيار.') ?></div><?php else: ?>
                <table class="fa-dec-t">
                    <thead><tr><th><input type="checkbox" id="fdChkAll" checked autocomplete="off"></th><th><?= $B('Nom', 'الاسم') ?></th><th><?= $B('Catégorie', 'الفئة') ?></th><?php if ($scopeMulti): ?><th><?= $B('École', 'المدرسة') ?></th><?php endif; ?><th><?= $B('Type', 'النوع') ?></th><th><?= $B('Enfants', 'الأولاد') ?></th><th><?= $B('Avant', 'قبل') ?></th><th><?= $B('Après', 'بعد') ?></th><th><?= $B('Différence / mois', 'الفرق بالشهر') ?></th><th><?= $B('Remarque', 'ملاحظة') ?></th></tr></thead>
                    <tbody>
                    <?php foreach ($decOk as $dk => $p): $df = $p['new'] - $p['old']; ?>
                        <tr><td><input type="checkbox" class="fd-k" name="dk[]" value="<?= e($dk) ?>" checked autocomplete="off"></td>
                            <td class="nm"><?= e($p['name']) ?><?php if ($p['name_fr'] && $p['name_fr'] !== $p['name']): ?><small dir="ltr"><?= e($p['name_fr']) ?></small><?php endif; ?></td>
                            <td><span class="fa-badge <?= $typeCls[$p['type']] ?? '' ?>"><?= $B($typeLblFr[$p['type']] ?? '', $typeLbl[$p['type']] ?? '') ?></span></td>
                            <?php if ($scopeMulti): ?><td style="white-space:normal;font-size:12px"><?= e($p['school']) ?></td><?php endif; ?>
                            <td><?= $B($decKind[$p['kind']][0], $decKind[$p['kind']][1]) ?></td>
                            <td dir="ltr"><?= $p['kind'] === 'children' ? '× ' . (int)$p['n'] : '' ?></td>
                            <td dir="ltr"><?= number_format($p['old']) ?></td><td dir="ltr"><b><?= number_format($p['new']) ?></b></td>
                            <td dir="ltr"><?= ($df > 0 ? '+' : '') . number_format($df) ?></td>
                            <td class="rk"><?= implode(' · ', array_map(fn($nk) => $B($decNote[$nk][0], $decNote[$nk][1]), $p['notes'])) ?></td></tr>
                    <?php endforeach; ?>
                    </tbody>
                    <tfoot><tr><th colspan="<?= $scopeMulti ? 6 : 5 ?>" style="text-align:end"><?= $B('Total', 'المجموع') ?> (<?= count($decOk) ?>)</th><th dir="ltr"><?= number_format($decSumO) ?></th><th dir="ltr"><?= number_format($decSumN) ?></th><th dir="ltr"><?= ($decSumN - $decSumO > 0 ? '+' : '') . number_format($decSumN - $decSumO) ?></th><th></th></tr></tfoot>
                </table>
<?php endif; ?>
<?php if ($decNo): ?>
                <details class="fa-dec-no"><summary><?= $B(count($decNo) . ' ligne(s) non concernée(s)', count($decNo) . ' سطراً لا يشمله القرار') ?></summary>
                    <ul><?php foreach ($decNo as $p): ?><li><?= e($p['name']) ?> — <?= $B($decKind[$p['kind']][0], $decKind[$p['kind']][1]) ?> : <?= $B($decSkip[$p['skip']][0], $decSkip[$p['skip']][1]) ?></li><?php endforeach; ?></ul></details>
<?php endif; ?>
                <div class="fa-dec-b">
                    <?php if ($decOk): ?><button type="submit" class="btn btn-success" onclick="return confirm('Appliquer la décision aux employés cochés ?\nاعتماد القرار للموظفين المشيَّكين؟')"><i class="fas fa-check"></i> <?= $B('Appliquer la décision', 'اعتماد القرار') ?></button><?php endif; ?>
                    <button type="submit" class="btn btn-secondary" onclick="document.getElementById('fdAct').value='dec_cancel'"><i class="fas fa-xmark"></i> <?= $B('Annuler', 'إلغاء') ?></button>
                </div>
            </form>
<?php endif; ?>
<?php if ($decList): ?>
            <div class="fa-dec-l"><b><i class="fas fa-clock-rotate-left"></i> <?= $B('Décisions enregistrées', 'القرارات المسجَّلة') ?></b>
                <table class="fa-dec-t">
                    <thead><tr><th><?= $B('À partir de', 'ابتداءً من') ?></th><th><?= $B('Par enfant', 'للولد الواحد') ?></th><th><?= $B('Épouse', 'الزوجة') ?></th><th><?= $B('Catégorie', 'الفئة') ?></th><th><?= $B('Écoles', 'المدارس') ?></th><th><?= $B('Employés', 'الموظفون') ?></th><th><?= $B('Par / le', 'مَن / متى') ?></th><th></th></tr></thead>
                    <tbody><?php foreach ($decList as $d): $dCs = array_filter(explode(',', (string)$d['cats'])); ?>
                        <tr class="<?= $d['undone_at'] ? 'un' : '' ?>"><td dir="ltr"><b><?php $dAf = (string)(($d['apply_from'] ?? '') ?: $d['from_month']); ?><?= e(substr($dAf, 5, 2) . '/' . substr($dAf, 0, 4)) ?></b><?= $dAf < (string)$d['from_month'] ? ' ⏪' : '' ?></td>
                            <td dir="ltr"><?= $d['child_lbp'] !== null ? number_format((int)$d['child_lbp']) : '—' ?></td><td dir="ltr"><?= $d['spouse_lbp'] !== null ? number_format((int)$d['spouse_lbp']) : '—' ?></td>
                            <td><?= $B(e(implode(' + ', array_map(fn($c) => $decCatFr[$c] ?? $c, $dCs))), e(implode(' + ', array_map(fn($c) => $catLbl[$c] ?? $c, $dCs)))) ?></td>
                            <td style="white-space:normal;font-size:12px"><?= e((string)$d['scope_label']) ?></td><td><?= (int)$d['n_emps'] ?></td>
                            <td style="font-size:12px"><?= e((string)$d['created_by']) ?> · <span dir="ltr"><?= e(date('d/m/Y H:i', strtotime((string)$d['created_at']))) ?></span></td>
                            <td><?php if ($d['undone_at']): ?><span class="fa-dec-u"><?= $B('Annulée le', 'تُراجِع عنه في') ?> <span dir="ltr"><?= e(date('d/m/Y', strtotime((string)$d['undone_at']))) ?></span></span>
                                <?php else: ?><form method="POST" class="no-quicksave" style="margin:0" onsubmit="return confirm('Annuler cette décision et remettre chaque employé comme avant ?\nالتراجع عن هذا القرار وإرجاع كل موظف كما كان قبله؟')"><?= csrfField() ?><input type="hidden" name="action" value="dec_undo"><input type="hidden" name="dec_id" value="<?= (int)$d['id'] ?>">
                                    <?= $schScope['hidden'] ?><input type="hidden" name="sy" value="<?= e($schoolYear) ?>"><input type="hidden" name="show" value="<?= e($show) ?>"><input type="hidden" name="cat_set" value="1"><?php foreach ($categories as $c): ?><input type="hidden" name="cat[]" value="<?= e($c) ?>"><?php endforeach; ?>
                                    <button type="submit" class="btn btn-sm btn-secondary"><i class="fas fa-rotate-left"></i> <?= $B('Annuler la décision', 'تراجع') ?></button></form><?php endif; ?></td></tr>
                    <?php endforeach; ?></tbody>
                </table>
            </div>
<?php endif; ?>
        </div>
        <script>
        (function () { var all = document.getElementById('fdAll'), cats = [].slice.call(document.querySelectorAll('.fd-cat'));
            function sync() { if (all) all.checked = cats.length > 0 && cats.every(function (c) { return c.checked; }); }
            if (all) all.addEventListener('change', function () { cats.forEach(function (c) { c.checked = all.checked; }); });
            cats.forEach(function (c) { c.addEventListener('change', sync); }); sync();
            [].slice.call(document.querySelectorAll('.fd-amt')).forEach(function (i) { i.addEventListener('blur', function () { var v = i.value.replace(/[^\d]/g, ''); i.value = v === '' ? '' : Number(v).toLocaleString('en-US'); }); });
            var ka = document.getElementById('fdChkAll'); if (ka) ka.addEventListener('change', function () { [].slice.call(document.querySelectorAll('.fd-k')).forEach(function (c) { c.checked = ka.checked; }); });
        })();
        </script>

        <div class="fa-kpis">
            <div class="fa-kpi"><span><div class="v" id="faShown"><?= count($rows) ?></div><div class="l"><span class="rl-o-fr">Employés affichés</span><span class="rl-o-sep"> / </span><span class="rl-o-ar">موظف ظاهر</span></div></span></div>
            <div class="fa-kpi"><span><div class="v" id="faNWith"><?= $nWith ?></div><div class="l"><span class="rl-o-fr">Avec allocation en vigueur (<?= monthName($refM, 'fr') . ' ' . $refY ?>)</span><span class="rl-o-sep"> / </span><span class="rl-o-ar">عندهم تعويض ساري (<?= monthName($refM, 'ar') . ' ' . $refY ?>)</span></div></span></div>
            <div class="fa-kpi"><span><div class="v" id="faTotCurK"><?= number_format($totCur) ?></div><div class="l"><span class="rl-o-fr">Total en vigueur <?= monthName($refM, 'fr') . ' ' . $refY ?> (L.L)</span><span class="rl-o-sep"> / </span><span class="rl-o-ar">مجموع الساري <?= monthName($refM, 'ar') . ' ' . $refY ?> (ل.ل)</span></div></span></div>
            <div class="fa-kpi"><span><div class="v" id="faTotSpK"><?= number_format($totSp) ?></div><div class="l"><span class="rl-o-fr">Total allocation épouse aux dossiers (L.L)</span><span class="rl-o-sep"> / </span><span class="rl-o-ar">مجموع تعويض الزوجة بالملفات (ل.ل)</span></div></span></div>
            <div class="fa-kpi"><span><div class="v" id="faTotChK"><?= number_format($totCh) ?></div><div class="l"><span class="rl-o-fr">Total allocation enfants aux dossiers (L.L)</span><span class="rl-o-sep"> / </span><span class="rl-o-ar">مجموع تعويض الأولاد بالملفات (ل.ل)</span></div></span></div>
        </div>

        <form method="POST" id="faForm" class="no-quicksave"><?php /* no-quicksave (2026-12-12): لكل صفّ كبسة «حفظ» + «طبّق» تحت — كبسة الحفظ الفورية بجانب الخانة مكرّرة وتعرّض الجدول */ ?>
            <?= csrfField() ?>
            <input type="hidden" name="action" value="apply">
            <?= $schScope['hidden'] ?><input type="hidden" name="sy" value="<?= e($schoolYear) ?>">
            <input type="hidden" name="show" value="<?= e($show) ?>"><input type="hidden" name="q" value="<?= e($q) ?>"><input type="hidden" name="cat_set" value="1">
            <span id="faCatHidden"><?php foreach ($categories as $c): ?><input type="hidden" name="cat[]" value="<?= e($c) ?>"><?php endforeach; ?></span>
            <div class="fa-wrap">
            <table class="fa-table">
                <thead>
                    <tr>
                        <th rowspan="2">#</th>
                        <th rowspan="2">Modifier / تعديل</th>
                        <th rowspan="2">Nom / الاسم</th>
                        <th rowspan="2">Catégorie / الفئة</th>
                        <?php if ($scopeMulti): ?><th rowspan="2">École / المدرسة</th><?php endif; ?>
                        <th colspan="3" class="sp">Épouse / تعويض الزوجة</th>
                        <th colspan="5" class="ch">Enfants / تعويض الأولاد</th>
                        <th rowspan="2" style="min-width:96px"><span class="rl-pair"><span class="rl-fr">En vigueur</span><span class="rl-sep"> / </span><span class="rl-ar">الساري</span></span><br><small><span class="rl-pair"><span class="rl-fr"><?= monthName($refM, 'fr') . ' ' . $refY ?></span><span class="rl-sep"> / </span><span class="rl-ar"><?= monthName($refM, 'ar') . ' ' . $refY ?></span></span></small></th>
                        <th rowspan="2">Mensuel / شهري</th>
                        <th rowspan="2">Remarque / ملاحظة</th>
                    </tr>
                    <tr class="sub">
                        <th class="sp">L.L / المبلغ</th><th class="sp">Du / من شهر</th><th class="sp">Au / إلى شهر</th>
                        <th class="ch">Par enfant / للولد الواحد</th><th class="ch" title="Nombre d’enfants (dossier) / عدد الأولاد بملفّه">× Enfants / × الأولاد</th><th class="ch">Total L.L / المجموع</th><th class="ch">Du / من شهر</th><th class="ch">Au / إلى شهر</th>
                    </tr>
                </thead>
                <tbody>
                <tr id="faNoRows"<?= ($rows && $categories) ? ' style="display:none"' : '' ?>><td colspan="16" style="padding:24px;color:#64748b"><?= !$categories ? '☐ ما في ولا فئة مشيّكة — أشّر الملاك أو المتعاقدين أو الموظفين فوق / Cochez une catégorie' : 'لا موظفين ضمن هذا النطاق / Aucun employé' ?></td></tr>
                <?php $i = 0; foreach ($rows as $r): $i++; $id = (int)$r['id']; $elig = familyAllowanceEligible($r);
                    $name = empFullNameAr($r);
                    $nameFr = empFullNameFr($r);
                    $cur = familyAllowanceForMonth($r, $refM, $refY);
                    $notes = [];
                    if (!$elig) $notes[] = ['متعاقد: لا يستحقّ', 'Contractuel : non éligible'];
                    else {
                        if (!empty($r['spouse_works'])) $notes[] = ['الزوج يعمل: لا تعويض زوجة', 'Conjoint travaille : pas d’allocation épouse'];
                        if (isset($r['count_spouse_allowance']) && (int)$r['count_spouse_allowance'] !== 1) $notes[] = ['احتساب الزوجة مطفأ بملفه', 'Épouse non comptée (dossier)'];
                        if (isset($r['count_children_allowance']) && (int)$r['count_children_allowance'] !== 1) $notes[] = ['احتساب الأولاد مطفأ بملفه', 'Enfants non comptés (dossier)'];
                    }
                    $nbK = (int)($r['number_of_children'] ?? 0); $pcV = (int)($r['family_allowance_per_child_lbp'] ?? 0); // 🧒× (2026-12-12) للولد الواحد × عدد الأولاد بملفّه
                    if ($elig && $nbK <= 0 && (int)$r['family_allowance_children_lbp'] > 0) $notes[] = ['عدد الأولاد 0 بملفه', 'Nombre d’enfants = 0 au dossier'];
                    $moT = function ($d) use ($mo) { $v = $mo($d); return $v !== '' ? substr($v, 5, 2) . '/' . substr($v, 0, 4) : ''; }; // الشهر نصّاً «10/2026» (بلا لغة)
                    $dis = $elig ? '' : ' disabled'; $ro = $elig ? ' readonly' : ''; // ✏️ الصفّ مقفول للقراءة حتى يُكبس «تعديل» (2026-09-24 «لازم يكون قدام الموظف في إديت») ?>
                    <?php $cat = array_search($r['employee_type'], $validCats, true) ?: ''; ?><tr class="<?= $elig ? '' : 'na' ?>" data-id="<?= $id ?>" data-cat="<?= e($cat) ?>" data-school="<?= (int)$r['school_id'] ?>" data-cur="<?= (int)$cur ?>"<?= in_array($cat, $categories, true) ? '' : ' style="display:none"' ?>>
                        <td><?= $i ?></td>
                        <td class="fa-act" style="white-space:nowrap">
                            <?php if ($elig): ?>
                            <button type="button" class="btn btn-sm btn-primary fa-edit-btn" title="تعديل هذا الصفّ / Modifier"><i class="fas fa-pen"></i> <span class="rl-pair"><span class="rl-fr">Modifier</span><span class="rl-sep"> / </span><span class="rl-ar">تعديل</span></span></button>
                            <button type="button" class="btn btn-sm btn-success fa-save-btn" style="display:none" title="حفظ هذا الموظف وحده / Enregistrer"><i class="fas fa-save"></i> <span class="rl-pair"><span class="rl-fr">Enregistrer</span><span class="rl-sep"> / </span><span class="rl-ar">حفظ</span></span></button>
                            <?php endif; ?>
                            <a href="<?= BASE_URL ?>pages/employees.php?action=edit&id=<?= $id ?>&tab=finance" target="_blank" class="btn btn-sm btn-light" title="فتح ملفه / Ouvrir la fiche"><i class="fas fa-folder-open"></i></a>
                        </td>
                        <td class="nm"><a href="<?= BASE_URL ?>pages/employees.php?action=edit&id=<?= $id ?>&tab=finance" target="_blank" title="فتح الملف / Ouvrir la fiche"><?= e($name) ?></a><?php if ($nameFr && $nameFr !== $name): ?><small dir="ltr" style="text-align:left"><?= e($nameFr) ?></small><?php endif; ?></td>
                        <td><span class="fa-badge <?= $typeCls[$r['employee_type']] ?? '' ?>"><?php if (isset($typeLbl[$r['employee_type']])): ?><span class="rl-pair"><span class="rl-fr"><?= $typeLblFr[$r['employee_type']] ?></span><span class="rl-sep"> / </span><span class="rl-ar"><?= $typeLbl[$r['employee_type']] ?></span></span><?php else: ?><?= e($r['employee_type']) ?><?php endif; ?></span></td>
                        <?php if ($scopeMulti): ?><td style="white-space:normal;font-size:12px"><?= e($r['school_ar'] ?: $r['school_fr']) ?></td><?php endif; ?>
                        <td class="sp"><input type="text" inputmode="numeric" class="amt" name="fa[<?= $id ?>][sp]" value="<?= $elig ? number_format((int)$r['family_allowance_spouse_lbp']) : '' ?>" data-orig="<?= $elig ? number_format((int)$r['family_allowance_spouse_lbp']) : '' ?>"<?= $dis . $ro ?>></td>
                        <td class="sp"><input type="month" class="mon" name="fa[<?= $id ?>][spf]" value="<?= e($mo($r['family_allowance_spouse_from'])) ?>" data-orig="<?= e($mo($r['family_allowance_spouse_from'])) ?>"<?= $dis . $ro ?>><span class="mon-t"><?= $elig ? e($moT($r['family_allowance_spouse_from'])) : '' ?></span></td>
                        <td class="sp"><input type="month" class="mon" name="fa[<?= $id ?>][spt]" value="<?= e($mo($r['family_allowance_spouse_to'])) ?>" data-orig="<?= e($mo($r['family_allowance_spouse_to'])) ?>"<?= $dis . $ro ?>><span class="mon-t"><?= $elig ? e($moT($r['family_allowance_spouse_to'])) : '' ?></span></td>
                        <td class="ch"><input type="text" inputmode="numeric" class="amt pc" name="fa[<?= $id ?>][pc]" value="<?= ($elig && $pcV > 0) ? number_format($pcV) : '' ?>" data-orig="<?= ($elig && $pcV > 0) ? number_format($pcV) : '' ?>" data-n="<?= $nbK ?>" title="<?= $nbK > 0 ? 'Par enfant × ' . $nbK . ' / للولد الواحد × ' . $nbK : 'Nombre d’enfants = 0 dans le dossier / عدد الأولاد 0 بملفّه — عدّله من ملفّه' ?>"<?= ($elig && $nbK > 0) ? $ro : ' disabled' ?>></td>
                        <td class="ch nb<?= $nbK > 0 ? '' : ' z' ?>">× <?= $nbK ?></td>
                        <td class="ch"><input type="text" inputmode="numeric" class="amt" name="fa[<?= $id ?>][ch]" value="<?= $elig ? number_format((int)$r['family_allowance_children_lbp']) : '' ?>" data-orig="<?= $elig ? number_format((int)$r['family_allowance_children_lbp']) : '' ?>"<?= $dis . $ro ?>></td>
                        <td class="ch"><input type="month" class="mon" name="fa[<?= $id ?>][chf]" value="<?= e($mo($r['family_allowance_children_from'])) ?>" data-orig="<?= e($mo($r['family_allowance_children_from'])) ?>"<?= $dis . $ro ?>><span class="mon-t"><?= $elig ? e($moT($r['family_allowance_children_from'])) : '' ?></span></td>
                        <td class="ch"><input type="month" class="mon" name="fa[<?= $id ?>][cht]" value="<?= e($mo($r['family_allowance_children_to'])) ?>" data-orig="<?= e($mo($r['family_allowance_children_to'])) ?>"<?= $dis . $ro ?>><span class="mon-t"><?= $elig ? e($moT($r['family_allowance_children_to'])) : '' ?></span></td>
                        <td class="fa-tot"><?= $cur > 0 ? number_format($cur) : '—' ?></td>
                        <?php $chgRows = $elig ? familyAllowanceChangesRows($id) : []; ?>
                        <td><?php if ($elig): ?><button type="button" class="btn btn-sm <?= $chgRows ? 'btn-warning' : 'btn-light' ?> fa-chg-btn" data-id="<?= $id ?>" title="القوانين الجديدة — المبلغ من شهر"><i class="fas fa-calendar-days"></i> <?= $chgRows ? count($chgRows) : '' ?></button><?php else: ?>—<?php endif; ?></td>
                        <td class="fa-note"><?= implode(' · ', array_map(fn($nt) => '<span class="rl-pair"><span class="rl-fr">' . e($nt[1]) . '</span><span class="rl-sep"> / </span><span class="rl-ar">' . e($nt[0]) . '</span></span>', $notes)) ?></td>
                    </tr>
                    <?php if ($elig): /* 📅💱 سطر التغييرات الشهرية (مخفيّ حتى يُكبس «شهري») — نفس صيغة ملف الموظف: النوع + من شهر + المبلغ الجديد */ ?>
                    <tr class="fa-chg-row" data-for="<?= $id ?>" data-nb="<?= $nbK ?>" style="display:none">
                        <td colspan="<?= $scopeMulti ? 16 : 15 ?>" style="text-align:right;background:#fffbeb;padding:8px 14px">
                            <input type="hidden" name="fa[<?= $id ?>][chg_set]" value="1" data-orig="1">
                            <div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;margin-bottom:6px">
                                <strong style="font-size:12.5px"><i class="fas fa-calendar-days"></i> <?= e($name) ?> — <span class="rl-o-fr">Nouvelles lois : montant dès le mois</span><span class="rl-o-sep"> · </span><span class="rl-o-ar">القوانين الجديدة: المبلغ من شهر</span></strong>
                                <button type="button" class="btn btn-sm btn-light fa-chg-add" data-id="<?= $id ?>"><i class="fas fa-plus"></i> <span class="rl-o-fr">Nouvelle loi</span><span class="rl-o-sep"> / </span><span class="rl-o-ar">قانون جديد</span></button>
                                <small style="color:#78350f"><span class="rl-o-fr">S’applique dès le mois choisi et reste le même jusqu’à la loi suivante · 0 = arrêt · Enfants : saisir le montant <b>par enfant</b> (× <?= $nbK ?> = total)</span><span class="rl-o-sep"> / </span><span class="rl-o-ar">يسري من الشهر المختار ويبقى نفسه حتى القانون التالي · 0 = يوقف · الأولاد: اكتب مبلغ <b>الولد الواحد</b> (× <?= $nbK ?> = المجموع)</span></small>
                            </div>
                            <table class="fa-chg-tbl" style="border-collapse:collapse;font-size:12.5px">
                                <?php foreach ($chgRows as $ci => $cr): ?>
                                <tr>
                                    <td><select name="fa[<?= $id ?>][chg][<?= $ci ?>][kind]" class="form-select" style="padding:3px 6px" data-orig="<?= e($cr['kind']) ?>"><option value="children" <?= $cr['kind'] === 'children' ? 'selected' : '' ?> data-fr="Enfants" data-ar="الأولاد">الأولاد</option><option value="spouse" <?= $cr['kind'] === 'spouse' ? 'selected' : '' ?> data-fr="Épouse" data-ar="الزوجة">الزوجة</option></select></td>
                                    <td><input type="month" class="mon" name="fa[<?= $id ?>][chg][<?= $ci ?>][from]" value="<?= e($cr['from']) ?>" data-orig="<?= e($cr['from']) ?>"></td>
                                    <td><input type="text" inputmode="numeric" class="amt chg-unit" name="fa[<?= $id ?>][chg][<?= $ci ?>][unit]" value="<?= ($cr['unit'] ?? null) !== null ? number_format((int)$cr['unit']) : '' ?>" data-orig="<?= ($cr['unit'] ?? null) !== null ? number_format((int)$cr['unit']) : '' ?>" data-fr="Par enfant" data-ar="للولد الواحد" placeholder="للولد الواحد"<?= $cr['kind'] === 'spouse' ? ' style="visibility:hidden"' : '' ?>></td>
                                    <td><input type="text" inputmode="numeric" class="amt chg-amt" name="fa[<?= $id ?>][chg][<?= $ci ?>][amt]" value="<?= number_format((int)$cr['amt']) ?>" data-orig="<?= number_format((int)$cr['amt']) ?>"></td>
                                    <td><button type="button" class="btn btn-sm btn-danger fa-chg-del" data-fr="Supprimer" data-ar="حذف" title="حذف">✕</button></td>
                                </tr>
                                <?php endforeach; ?>
                            </table>
                        </td>
                    </tr>
                    <?php endif; ?>
                <?php endforeach; ?>
                </tbody>
                <?php /* 🧮 «ما تنسى ديماً يكون في مجموع للكل» (2026-09-24): صفّ المجموع لكل الظاهرين — يتحدّث فوراً بالـJS وأنت تكتب */ ?>
                <tfoot>
                    <tr class="fa-total-row">
                        <th colspan="<?= $scopeMulti ? 5 : 4 ?>" style="text-align:right;background:#1F4E5F;color:#fff"><span>Total / المجموع</span> (<span id="faTotN"><?= count($rows) ?></span> <span class="rl-pair"><span class="rl-fr">employé(s)</span><span class="rl-sep"> / </span><span class="rl-ar">موظف</span></span>)</th>
                        <th class="sp" style="background:#9d174d;color:#fff" id="faTotSp"><?= number_format($totSp) ?></th>
                        <th class="sp" colspan="2" style="background:#9d174d;color:#fff;font-weight:400;font-size:11.5px">ل.ل / L.L</th>
                        <th class="ch" colspan="2" style="background:#1d4ed8;color:#fff"></th>
                        <th class="ch" style="background:#1d4ed8;color:#fff" id="faTotCh"><?= number_format($totCh) ?></th>
                        <th class="ch" colspan="2" style="background:#1d4ed8;color:#fff;font-weight:400;font-size:11.5px">ل.ل / L.L</th>
                        <th style="background:#1F4E5F;color:#fff" id="faTotCur"><?= number_format($totCur) ?></th>
                        <th colspan="2" style="background:#1F4E5F;color:#fff;font-weight:400;font-size:11.5px"><span class="rl-pair"><span class="rl-fr">En vigueur <?= monthName($refM, 'fr') . ' ' . $refY ?></span><span class="rl-sep"> / </span><span class="rl-ar">الساري <?= monthName($refM, 'ar') . ' ' . $refY ?></span></span></th>
                    </tr>
                </tfoot>
            </table>
            </div>
            <div class="fa-bar">
                <button type="submit" class="btn btn-primary" id="faApply" disabled><i class="fas fa-check-double"></i> Appliquer / طبّق على ملفات الموظفين</button>
                <span><span class="rl-o-fr">Modifiés : </span><span class="rl-o-ar">المعدَّلون: </span><span class="cnt" id="faCnt">0</span> <span class="rl-o-fr">— seuls les changements sont enregistrés ; les salaires <?= e($schoolYear) ?> des concernés sont recalculés.</span><span class="rl-o-ar">— يُحفَظ المتغيّر فقط، ويُعاد حساب رواتب <?= e($schoolYear) ?> للمعنيين.</span></span>
                <?php $catLblFr = ['titulaire' => 'Titulaires', 'contractuel' => 'Contractuels', 'employe' => 'Employés']; ?>
                <span style="color:#64748b;font-size:12px"><span class="rl-o-fr">Portée : </span><span class="rl-o-ar">النطاق: </span><?= e($schScope['label']) ?> · <span class="rl-o-fr"><?= count($categories) >= 3 ? 'toutes les catégories' : ($categories ? e(implode(' + ', array_map(fn($c) => $catLblFr[$c], $categories))) : 'aucune catégorie') ?></span><span class="rl-o-ar"><?= count($categories) >= 3 ? 'كل الفئات' : ($categories ? e(implode(' + ', array_map(fn($c) => $catLbl[$c], $categories))) : 'لا فئة') ?></span> · <?= e($schoolYear) ?></span>
            </div>
        </form>
<?php else: ?>
        <div class="alert alert-info">اختر مدرسة أو أكثر من الأعلى / Choisissez une ou plusieurs écoles.</div>
<?php endif; ?>
    </div>
</div>

<script>
// ☑️⚡ (2026-09-26 «بس حدّد الفئة هي اللي لازم تبيّن مش العكس»): الجدول يتبع التشك مارك فوراً بالمتصفّح — لا انتظار للسيرفر ولا لأي إعادة تحميل.
//    كل صفّ يحمل data-cat/data-school؛ عند أي تغيير (أو عند عرض الصفحة) تُخفى الصفوف غير المشيّكة ويُحدَّث عدّاد «موظف ظاهر»،
//    ثم يُعاد الحساب من السيرفر (msaSubmitSoon) لتصحيح المجاميع — لكن ما يراه المستخدم صحيح من اللحظة الأولى.
// 📌 رأس الجدول يلتصق تحت الشريط العلوي: نقيس ارتفاعه (يتغيّر مع عرض الشاشة) ونمرّره كمتغيّر CSS
(function () {
    var tb = document.querySelector('.topbar');
    var set = function () { document.documentElement.style.setProperty('--msa-top', (tb && getComputedStyle(tb).position === 'sticky' ? Math.round(tb.getBoundingClientRect().height) : 0) + 'px'); };
    set(); window.addEventListener('resize', set); window.addEventListener('load', set);
    if (window.ResizeObserver && tb) new ResizeObserver(set).observe(tb);
})();
window.faApplyLiveFilter = function () {
    var f = document.getElementById('faFilter'); if (!f) return;
    var cats = [].slice.call(f.querySelectorAll('input[name="cat[]"]:checked')).map(function (c) { return c.value; });
    var schBoxes = f.querySelectorAll('input[name="sch[]"]'); var allBox = f.querySelector('input[name="sch_all"]');
    var schools = (schBoxes.length && !(allBox && allBox.checked)) ? [].slice.call(schBoxes).filter(function (c) { return c.checked; }).map(function (c) { return c.value; }) : null;
    var num = function (v) { return parseInt(String(v == null ? '' : v).replace(/[^0-9]/g, ''), 10) || 0; };
    var shown = 0, nWith = 0, totCur = 0, totSp = 0, totCh = 0;
    document.querySelectorAll('tr[data-id][data-cat]').forEach(function (tr) {
        var ok = cats.indexOf(tr.getAttribute('data-cat')) !== -1 && (schools === null || schools.indexOf(tr.getAttribute('data-school')) !== -1);
        tr.style.display = ok ? '' : 'none';
        var chg = tr.nextElementSibling; if (!ok && chg && chg.classList.contains('fa-chg-row')) chg.style.display = 'none';
        if (!ok) return;
        shown++; var cur = num(tr.getAttribute('data-cur')); if (cur > 0) nWith++; totCur += cur;
        var a = tr.querySelector('input.amt[name$="[sp]"]'), b = tr.querySelector('input.amt[name$="[ch]"]');
        if (a && !a.disabled) totSp += num(a.value); if (b && !b.disabled) totCh += num(b.value);
    });
    var set = function (id, v) { var el = document.getElementById(id); if (el) el.textContent = typeof v === 'number' ? v.toLocaleString('en-US') : v; };
    set('faShown', shown); set('faTotN', shown); set('faNWith', nWith); set('faTotCurK', totCur); set('faTotSpK', totSp); set('faTotChK', totCh); set('faTotSp', totSp); set('faTotCh', totCh); set('faTotCur', totCur);
    var nr = document.getElementById('faNoRows');
    if (nr) { nr.style.display = shown ? 'none' : ''; var td = nr.querySelector('td'); if (td) td.textContent = cats.length ? 'لا موظفين ضمن هذا النطاق / Aucun employé' : '☐ ما في ولا فئة مشيّكة — أشّر الملاك أو المتعاقدين أو الموظفين فوق / Cochez une catégorie'; }
    var hid = document.getElementById('faCatHidden'); if (hid) hid.innerHTML = cats.map(function (c) { return '<input type="hidden" name="cat[]" value="' + c + '">'; }).join('');
    try { var u = new URL(location.href); u.searchParams.delete('cat[]'); cats.forEach(function (c) { u.searchParams.append('cat[]', c); }); u.searchParams.set('cat_set', '1'); history.replaceState(null, '', u.toString()); } catch (e) {}
};
(function () {
    var f = document.getElementById('faFilter');
    if (f) f.addEventListener('change', function (e) { if (e.target && (e.target.name === 'cat[]' || e.target.name === 'sch[]' || e.target.name === 'sch_all')) window.faApplyLiveFilter(); });
    window.addEventListener('pageshow', window.faApplyLiveFilter);
    window.faApplyLiveFilter();
})();
(function () {
    var form = document.getElementById('faForm'); if (!form) return;
    var btn = document.getElementById('faApply'), cnt = document.getElementById('faCnt');
    function fmt(v) { v = String(v || '').replace(/[^\d]/g, ''); return v ? Number(v).toLocaleString('en-US') : ''; }
    function subRow(tr) { var n = tr.nextElementSibling; return (n && n.classList.contains('fa-chg-row')) ? n : null; }
    function rowChanged(tr) {
        var ch = false, sub = subRow(tr);
        var scan = function (el) {
            el.querySelectorAll('input,select').forEach(function (inp) {
                if (inp.type === 'hidden') return;
                if (inp.dataset.orig === undefined) { ch = true; return; } // سطر تغيير جديد
                var cur = inp.classList.contains('amt') ? fmt(inp.value) : inp.value;
                var org = inp.classList.contains('amt') ? fmt(inp.dataset.orig) : inp.dataset.orig;
                if (cur !== org) ch = true;
            });
        };
        scan(tr);
        if (sub) { scan(sub); if (sub.dataset.dirty === '1') ch = true; }
        tr.classList.toggle('changed', ch);
        return ch;
    }
    // ✏️ «لازم يكون قدام الموظف في إديت» (2026-09-24): الصفّ مقفول للقراءة؛ «تعديل» يفتحه (وسطر «شهري» معه)، و«حفظ» يرسل هذا الموظف وحده
    // 🧒× (2026-12-12) للولد الواحد × عدد الأولاد (data-n من ملفّه) = خانة المجموع (تُقفَل ما دام مبلغ الولد مكتوباً) — الخادم يعيد نفس الحسبة (familyAllowanceChildrenTotal)
    function syncPc(tr, calc) {
        var pc = tr.querySelector('input.pc'), ch = tr.querySelector('input.amt[name$="[ch]"]'); if (!pc || !ch || pc.disabled) return;
        var n = parseInt(pc.getAttribute('data-n'), 10) || 0, v = parseInt(fmt(pc.value).replace(/,/g, ''), 10) || 0;
        if (v > 0 && n > 0) { if (calc) ch.value = (v * n).toLocaleString('en-US'); ch.readOnly = true; ch.classList.add('calc'); }
        else { ch.classList.remove('calc'); if (tr.classList.contains('editing')) ch.readOnly = false; }
    }
    form.addEventListener('input', function (ev) { if (ev.target && ev.target.classList && ev.target.classList.contains('pc')) syncPc(ev.target.closest('tr'), true); });
    // 📐 (2026-12-12) الجدول لا يطلع أبداً خارج الصفحة: إن عرض (صفّ مفتوح للتعديل على شاشة ضيّقة) يتصغّر بقدر الحاجة فقط
    function fitTable() {
        var t = form.querySelector('table.fa-table'), w = t && t.parentElement; if (!t || !w) return;
        t.style.zoom = ''; var av = w.clientWidth, nat = t.offsetWidth;
        if (nat > av + 2) t.style.zoom = Math.max(av / nat, 0.6).toFixed(3);
    }
    window.addEventListener('resize', fitTable); window.addEventListener('load', fitTable); setTimeout(fitTable, 0);
    function unlockRow(tr) {
        if (!tr || tr.classList.contains('editing')) return;
        tr.classList.add('editing');
        tr.querySelectorAll('input[readonly]').forEach(function (i) { i.removeAttribute('readonly'); });
        syncPc(tr, false); fitTable();
        var eb = tr.querySelector('.fa-edit-btn'), sb = tr.querySelector('.fa-save-btn');
        if (eb) eb.style.display = 'none'; if (sb) sb.style.display = '';
    }
    form.addEventListener('click', function (ev) {
        var eb = ev.target.closest('.fa-edit-btn'), sb = ev.target.closest('.fa-save-btn');
        if (eb) { var tr = eb.closest('tr'); unlockRow(tr); var f = tr.querySelector('input.amt'); if (f) { f.focus(); f.select && f.select(); } return; }
        if (sb) {
            var tr2 = sb.closest('tr');
            if (!rowChanged(tr2)) { alert('ما في تغيير بهذا الصفّ / Aucun changement'); return; }
            if (!confirm('حفظ التعويض العائلي لهذا الموظف وحده وإعادة حساب رواتبه؟\nEnregistrer ce dossier ?')) return;
            form.querySelectorAll('tbody tr[data-id]').forEach(function (o) {
                if (o === tr2) return;
                o.querySelectorAll('input').forEach(function (i) { i.disabled = true; });
                var so = subRow(o); if (so) so.querySelectorAll('input,select').forEach(function (i) { i.disabled = true; });
            });
            form.dataset.rowSubmit = '1'; form.submit(); return;
        }
    });
    // 📅💱 فتح/إغلاق سطر التغييرات الشهرية + إضافة/حذف سطر
    form.addEventListener('click', function (ev) {
        var b = ev.target.closest('.fa-chg-btn, .fa-chg-add, .fa-chg-del'); if (!b) return;
        if (b.classList.contains('fa-chg-btn')) {
            unlockRow(b.closest('tr'));
            var sub = form.querySelector('tr.fa-chg-row[data-for="' + b.dataset.id + '"]'); if (!sub) return;
            sub.style.display = sub.style.display === 'none' ? '' : 'none';
            if (sub.style.display === '' && !sub.querySelector('.fa-chg-tbl tr')) addChg(b.dataset.id);
        } else if (b.classList.contains('fa-chg-add')) { addChg(b.dataset.id); }
        else { var tr = b.closest('tr'), sub2 = b.closest('tr.fa-chg-row'); tr.remove(); if (sub2) sub2.dataset.dirty = '1'; refresh(); }
    });
    /* 🧒 18/12/2026: «للولد الواحد» × عدد الأولاد = المجموع (السيرفر يحسبه عند الحفظ) */
    form.addEventListener('input', function (ev) { var t = ev.target, tr = t.closest('.fa-chg-tbl tr'); if (!tr) return; var sub = t.closest('tr.fa-chg-row'), nb = parseInt(sub ? sub.dataset.nb : '0', 10) || 0, u = tr.querySelector('.chg-unit'), a = tr.querySelector('.chg-amt'); if (!u || !a) return;
        if (t === u && nb > 0) { var v = parseInt(String(u.value).replace(/[^0-9]/g, ''), 10) || 0; a.value = u.value === '' ? a.value : (v * nb).toLocaleString('en-US'); } else if (t === a) u.value = ''; });
    form.addEventListener('change', function (ev) { var t = ev.target, tr = t.closest('.fa-chg-tbl tr'); if (!tr || t.tagName !== 'SELECT') return; var u = tr.querySelector('.chg-unit'); if (u) { u.style.visibility = t.value === 'children' ? '' : 'hidden'; if (t.value !== 'children') u.value = ''; } });
    /* 🌐 18/12/2026 «اللغة = كل شي»: خيارات النوع + نصّ الخانات الفارغة + «حذف» تتبع حبّة اللغة (body.rl-fr / rl-ar / الاثنتان) */
    function chgLang(root) { var c = document.body.classList, m = c.contains('rl-fr') ? 'fr' : (c.contains('rl-ar') ? 'ar' : 'both');
        (root || form).querySelectorAll('.fa-chg-tbl [data-fr][data-ar]').forEach(function (x) { var t = m === 'fr' ? x.dataset.fr : (m === 'ar' ? x.dataset.ar : x.dataset.fr + ' / ' + x.dataset.ar);
            if (x.tagName === 'OPTION') x.textContent = t; else if (x.tagName === 'INPUT') x.placeholder = t; else x.title = t; }); }
    chgLang(); setTimeout(chgLang, 400); new MutationObserver(function () { chgLang(); }).observe(document.body, { attributes: true, attributeFilter: ['class'] });
    function addChg(id) {
        var sub = form.querySelector('tr.fa-chg-row[data-for="' + id + '"]'); if (!sub) return;
        var tb = sub.querySelector('.fa-chg-tbl'), n = 'n' + Date.now(), tr = document.createElement('tr');
        tr.innerHTML = '<td><select name="fa[' + id + '][chg][' + n + '][kind]" class="form-select" style="padding:3px 6px"><option value="children" data-fr="Enfants" data-ar="الأولاد">الأولاد</option><option value="spouse" data-fr="Épouse" data-ar="الزوجة">الزوجة</option></select></td>'
            + '<td><input type="month" class="mon" name="fa[' + id + '][chg][' + n + '][from]"></td>'
            + '<td><input type="text" inputmode="numeric" class="amt chg-unit" name="fa[' + id + '][chg][' + n + '][unit]" data-fr="Par enfant" data-ar="للولد الواحد" placeholder="للولد الواحد"></td>'
            + '<td><input type="text" inputmode="numeric" class="amt chg-amt" name="fa[' + id + '][chg][' + n + '][amt]" data-fr="Total" data-ar="المجموع" placeholder="المجموع"></td>'
            + '<td><button type="button" class="btn btn-sm btn-danger fa-chg-del" data-fr="Supprimer" data-ar="حذف" title="حذف">✕</button></td>';
        tb.appendChild(tr); chgLang(tr.parentNode); tr.querySelector('input[type=month]').focus(); refresh();
    }
    function refresh() {
        var n = 0, tSp = 0, tCh = 0;
        form.querySelectorAll('tbody tr[data-id]').forEach(function (tr) {
            if (rowChanged(tr)) n++;
            if (tr.style.display === 'none') return; // ⚡ المجاميع من الصفوف الظاهرة فقط
            var a = tr.querySelector('input.amt[name$="[sp]"]'), b = tr.querySelector('input.amt[name$="[ch]"]');
            if (a && !a.disabled) tSp += parseInt(fmt(a.value).replace(/,/g, ''), 10) || 0;
            if (b && !b.disabled) tCh += parseInt(fmt(b.value).replace(/,/g, ''), 10) || 0;
        });
        cnt.textContent = n; btn.disabled = n === 0;
        var eSp = document.getElementById('faTotSp'), eCh = document.getElementById('faTotCh');
        if (eSp) eSp.textContent = tSp.toLocaleString('en-US');
        if (eCh) eCh.textContent = tCh.toLocaleString('en-US');
    }
    form.addEventListener('input', refresh);
    form.addEventListener('change', refresh);
    form.querySelectorAll('input.amt').forEach(function (inp) {
        inp.addEventListener('blur', function () { inp.value = fmt(inp.value); refresh(); });
        // Enter = انزل للخانة نفسها بالصفّ التالي (إدخال سريع عمودياً)
        inp.addEventListener('keydown', function (ev) {
            if (ev.key !== 'Enter') return; ev.preventDefault();
            var tr = inp.closest('tr'), idx = Array.prototype.indexOf.call(tr.querySelectorAll('input'), inp), nx = tr.nextElementSibling;
            while (nx && nx.querySelectorAll('input').length <= idx) nx = nx.nextElementSibling;
            if (nx) { var t = nx.querySelectorAll('input')[idx]; if (t && !t.disabled) { t.focus(); t.select && t.select(); } }
        });
    });
    form.addEventListener('submit', function (ev) {
        if (form.dataset.rowSubmit === '1') return; // «حفظ» صفّ واحد — مؤكَّد ومجهَّز
        var n = parseInt(cnt.textContent, 10) || 0;
        if (n === 0) { ev.preventDefault(); return; }
        if (!confirm('طبّق التعويض العائلي على ملفات ' + n + ' موظف وأعِد حساب رواتبهم؟\nAppliquer sur ' + n + ' dossier(s) ?')) ev.preventDefault();
        // الصفوف غير المتغيّرة لا تُرسَل أصلاً (أخفّ وأسرع؛ الخادم يقارن أيضاً)
        else form.querySelectorAll('tbody tr[data-id]:not(.changed)').forEach(function (tr) {
            tr.querySelectorAll('input').forEach(function (i) { i.disabled = true; });
            var sub = subRow(tr); if (sub) sub.querySelectorAll('input,select').forEach(function (i) { i.disabled = true; });
        });
    });
    refresh();
})();
</script>
<?php include __DIR__ . '/../includes/footer.php'; ?>

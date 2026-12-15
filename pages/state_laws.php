<?php
/**
 * 🏛️ قوانين الدولة (2026-08-26 — بطلب المستخدم): «لازم تحط بأساس البرنامج الضمان وضريبة
 * الدخل وصندوق التعويضات كل واحد مستقل لحالو ونكتب نحنا ساعتها التقارير والمذكرات
 * والقوانين اللي بتطلع من الدولة — والنسب المئوية والحدود القصوى والحدود الادنى».
 * ثلاثة أركان مستقلة، كلٌّ يعرض نسبه المئوية وحدوده (الأقصى والأدنى) وشطوره المؤرّخة
 * (من تاريخ إلى تاريخ)، مع أزرار الإضافة/التعديل التي تفتح محرّر كل جدول (وكل تعديل
 * هناك يعيد حساب الرواتب المتأثرة تلقائياً). القراءة للجميع والتعديل بصلاحية المدير.
 */
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
requireLogin();
$currentPage = 'state_laws';
$pageTitle = 'Toutes les lois / كل القوانين بمكان واحد';   // 14/12/2026: نفس اسم الرابط بباب «القوانين»
$db = getDB();
$lang = $_SESSION['lang'] ?? 'fr';

// ===== 🏛️ (2026-12-12) القوانين بمكان واحد: سطر لكل قانون + «قانون جديد» (كتابة أو رفع ورقة) ⇒ معاينة ⇒ اعتماد ⇒ تراجع (includes/laws_hub.php) =====
require_once __DIR__ . '/../includes/payroll_calculator.php';   // إعادة الحساب بعد «اعتماد» (recalcEmployeeYear) — بدونه القرار يُكتب والرواتب لا تُعاد
require_once __DIR__ . '/../includes/laws_hub.php';
lawsHubEnsure();
$lhSelf = BASE_URL . 'pages/state_laws.php';
$lhCan = isSuperAdmin();                                  // قانون وطني على كل المدارس ⇒ المدير العامّ وحده
$lhIds = array_map('intval', allActiveSchoolIdsCached());
$lhScopeSql = $lhIds ? ' AND e.school_id IN (' . implode(',', $lhIds) . ')' : ' AND 1=0';
$lhNum = function ($v): ?int { $v = trim((string)$v); if ($v === '') return null; return max(0, (int)round((float)str_replace([',', ' ', "\u{00A0}"], '', $v))); };
$lhAct = ($_SERVER['REQUEST_METHOD'] === 'POST') ? (string)($_POST['action'] ?? '') : '';
if (strpos($lhAct, 'law_') === 0) {
    requireCsrf();
    $lhGo = function (string $q = '') use ($lhSelf) { header('Location: ' . $lhSelf . $q); exit; };
    if (!$lhCan) { $_SESSION['flash_error'] = 'Réservé à l’administrateur général / للمدير العامّ فقط.'; $lhGo(); }
    $lhWho = (string)($_SESSION['username'] ?? '');
    $lhLoiP = in_array((string)($_POST['loi'] ?? ''), ['transport', 'family'], true) ? (string)$_POST['loi'] : '';
    if ($lhAct === 'law_cancel') { $l = isset($_SESSION['lh_tr']) ? 'transport' : (isset($_SESSION['lh_fa']) ? 'family' : $lhLoiP); unset($_SESSION['lh_tr'], $_SESSION['lh_fa'], $_SESSION['lh_fa_pre']); $lhGo($l !== '' ? '?loi=' . $l . '#lhLoi' : ''); }   // ✖️ «كبسة كنسل اذا ما بدي احفظ»: لا شيء يُكتب
    if ($lhAct === 'law_upload') {
        $f = $_FILES['paper'] ?? null; $ext = strtolower(pathinfo((string)($f['name'] ?? ''), PATHINFO_EXTENSION));
        if (!$f || ($f['error'] ?? 1) !== UPLOAD_ERR_OK || !in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'pdf'], true)) { $_SESSION['flash_error'] = 'Choisissez une image ou un PDF / اختَر صورة أو PDF.'; $lhGo(); }
        $dir = __DIR__ . '/../uploads/law_papers'; if (!is_dir($dir)) @mkdir($dir, 0777, true);
        $name = 'loi_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
        if (!@move_uploaded_file($f['tmp_name'], $dir . '/' . $name)) { $_SESSION['flash_error'] = 'Envoi impossible / تعذّر الرفع.'; $lhGo(); }
        [$ok, $r] = lawsHubRead($dir . '/' . $name);
        if (session_status() !== PHP_SESSION_ACTIVE) @session_start();
        $db->prepare("INSERT INTO law_papers (file, orig_name, status, lecture, created_by, created_at) VALUES (?,?,?,?,?,NOW())")
           ->execute(['uploads/law_papers/' . $name, mb_substr((string)$f['name'], 0, 250), $ok ? 'lu' : 'illisible', json_encode($ok ? $r : ['erreur' => $r], JSON_UNESCAPED_UNICODE), $lhWho]);
        unset($_SESSION['lh_tr'], $_SESSION['lh_fa'], $_SESSION['lh_fa_pre']);
        $lhGo('?paper=' . (int)$db->lastInsertId() . '#lhNew');
    }
    $lhPaper = (int)($_POST['paper_id'] ?? 0) ?: null;
    if ($lhAct === 'law_tr_preview') {
        // ⚖️📅 15/12/2026 «بدك تفصل قانون العمل عن قانون المعلمين» + «دايما حط يوم شهر سنة»: لمَن = أحد القانونين (سطر لكلٍّ)، والتاريخ كامل؛ الحساب يبقى شهرياً (lawsHubDateYm)
        $fromD = lawsHubDate((string)($_POST['tfrom'] ?? '')); $from = lawsHubDateYm($fromD); $amt = $lhNum($_POST['tamount'] ?? '');
        $tReg = (string)($_POST['treg'] ?? ''); $tCats = $tReg === 'tous' ? array_keys(lawsHubCats()) : lawsHubRegimeCats($tReg);
        if ($from === '') $_SESSION['flash_error'] = 'Écrivez la date d’application (jour/mois/année) / اكتب تاريخ التطبيق (يوم/شهر/سنة).';
        elseif (!$amt) $_SESSION['flash_error'] = 'Saisissez le montant par jour / اكتب قيمة النقل باليوم.';
        elseif (!$tCats) $_SESSION['flash_error'] = 'Choisissez : Code du travail ou Loi des enseignants / اختَر: قانون العمل أو قانون المعلمين.';
        else { unset($_SESSION['lh_fa']); $_SESSION['lh_tr'] = ['from' => $from, 'amount' => $amt, 'paper' => $lhPaper, 'cats' => lawsHubTransportCats($tCats), 'edit' => (int)($_POST['edit_id'] ?? 0), 'from_d' => $fromD, 'issued' => lawsHubDate((string)($_POST['issued'] ?? '')) ?: date('Y-m-d')]; }
        $lhGo(isset($_SESSION['lh_tr']) ? '?loi=transport#lhNew' : '?loi=transport&new=1' . ((int)($_POST['edit_id'] ?? 0) ? '&edit=' . (int)$_POST['edit_id'] : '') . '#lhNew');
    }
    if ($lhAct === 'law_tr_apply') {
        $p = $_SESSION['lh_tr'] ?? null; unset($_SESSION['lh_tr']);
        if (!is_array($p)) { $_SESSION['flash_error'] = 'Recommencez / أعِد الكتابة ثمّ «معاينة».'; $lhGo('?loi=transport&new=1#lhNew'); }
        $lhEd = (int)($p['edit'] ?? 0);
        if ($lhEd > 0) {   // ✏️ «تعديل» = يرجع القانون القديم كما كان قبله ثمّ يُكتب الجديد — بنفس مسارَي التراجع والاعتماد (لا مسار ثالث)
            if (!lawsHubTransportPlan($db, lawEngineFromYm((string)$p['from']), (float)$p['amount'], (array)($p['cats'] ?? []))) { $_SESSION['flash_error'] = 'Valeur ou mois invalide / قيمة أو شهر غير صالح — لم يتغيّر شيء.'; $lhGo('?loi=transport#lhLoi'); }
            [$okU, $rU] = lawsHubTransportUndo($db, $lhEd, $lhWho);
            if (session_status() !== PHP_SESSION_ACTIVE) @session_start();
            if (!$okU) { $_SESSION['flash_error'] = (string)$rU . ' — لم يتغيّر شيء / rien n’a changé.'; $lhGo('?loi=transport#lhLoi'); }
        }
        [$ok, $r] = lawsHubTransportApply($db, (string)$p['from'], (float)$p['amount'], $lhWho, $p['paper'] ?? null, (string)($p['issued'] ?? ''), (array)($p['cats'] ?? []), (string)($p['from_d'] ?? ''));
        if (session_status() !== PHP_SESSION_ACTIVE) @session_start();
        if ($ok) $_SESSION['flash_success'] = '✅ Transport : ' . formatLBP($p['amount']) . ' par jour à partir du ' . lawsHubDmy((string)($p['from_d'] ?? $p['from'])) . ' — les mois payés restent inchangés / النقل اليومي ' . formatLBP($p['amount']) . ' ابتداءً من ' . lawsHubDmy((string)($p['from_d'] ?? $p['from'])) . ' — ' . lawsHubCatsLabel((array)($p['cats'] ?? []) ?: array_keys(lawsHubCats()), 'ar')
            . ' — الأشهر المدفوعة لم تُمسّ.' . (lawEngineFromYm((string)$p['from']) !== (string)$p['from'] ? ' ⏪ مفعول رجعي: الأشهر التي مرّت بقيت كما قُبضت — فرقها يطلع بصفحة المفعول الرجعي.' : '') . ' (' . (int)($r['res']['changed'] ?? 0) . ' سطر راتب تغيّر، ' . (int)($r['res']['paid'] ?? 0) . ' مدفوع بقي كما هو)';
        else $_SESSION['flash_error'] = (string)$r;
        $lhGo('?loi=transport#lhLoi');
    }
    if ($lhAct === 'law_tr_undo') {
        [$ok, $r] = lawsHubTransportUndo($db, (int)($_POST['chg_id'] ?? 0), $lhWho);
        if (session_status() !== PHP_SESSION_ACTIVE) @session_start();
        $_SESSION[$ok ? 'flash_success' : 'flash_error'] = $ok ? '↩️ Loi de transport annulée — tout est revenu comme avant / انحذف قانون النقل — رجع كل شيء كما كان.' : (string)$r;
        $lhGo('?loi=transport#lhLoi');
    }
    if ($lhAct === 'law_fa_preview') {
        $dReg = (string)($_POST['dreg'] ?? ''); $cats = $dReg === 'tous' ? array_keys(lawsHubCats()) : lawsHubRegimeCats($dReg);   // ⚖️ 15/12/2026: قانون العمل أو قانون المعلمين
        $fromD = lawsHubDate((string)($_POST['dfrom'] ?? '')); $from = lawsHubDateYm($fromD); $ch = $lhNum($_POST['dchild'] ?? ''); $sp = $lhNum($_POST['dspouse'] ?? '');
        if ($from === '') $_SESSION['flash_error'] = 'Écrivez la date d’application (jour/mois/année) / اكتب تاريخ التطبيق (يوم/شهر/سنة).';
        elseif ($ch === null && $sp === null) $_SESSION['flash_error'] = 'Saisissez le montant par enfant et/ou celui de l’épouse / اكتب تعويض الولد أو تعويض الزوجة (أو الاثنين).';
        elseif (!$cats) $_SESSION['flash_error'] = 'Choisissez : Code du travail ou Loi des enseignants / اختَر: قانون العمل أو قانون المعلمين.';
        else { unset($_SESSION['lh_tr']); $_SESSION['lh_fa'] = ['from' => $from, 'child' => $ch, 'spouse' => $sp, 'cats' => $cats, 'paper' => $lhPaper, 'from_d' => $fromD, 'issued' => lawsHubDate((string)($_POST['issued'] ?? '')) ?: date('Y-m-d')]; unset($_SESSION['lh_fa_pre']); }
        $lhGo(isset($_SESSION['lh_fa']) ? '?loi=family#lhNew' : '?loi=family&new=1#lhNew');
    }
    if ($lhAct === 'law_fa_edit') {   // ✏️ «تعديل» قرار عائلي: يرجع القرار كما كان قبله (نفس مسار التراجع) ثمّ تُفتح الخانات معبّأة بأرقامه ليُكتب من جديد ويُحفظ
        $id = (int)($_POST['dec_id'] ?? 0); $dRow = null;
        foreach (familyAllowanceDecisionsList($db, 300) as $d) if ((int)$d['id'] === $id && empty($d['undone_at'])) $dRow = $d;
        if (!$dRow) { $_SESSION['flash_error'] = 'Décision introuvable ou déjà annulée / القرار غير موجود أو سبق حذفه.'; $lhGo('?loi=family#lhLoi'); }
        $res = familyAllowanceDecisionUndo($db, $id, $lhWho);
        if (session_status() !== PHP_SESSION_ACTIVE) @session_start();
        unset($_SESSION['lh_tr'], $_SESSION['lh_fa']);
        $_SESSION['lh_fa_pre'] = ['dfrom' => substr((string)((($dRow['law_date'] ?? '') ?: ($dRow['apply_from'] ?? '')) ?: $dRow['from_month']), 0, 10), 'dchild' => $dRow['child_lbp'] !== null ? (int)$dRow['child_lbp'] : '', 'dspouse' => $dRow['spouse_lbp'] !== null ? (int)$dRow['spouse_lbp'] : '',
            'cats' => array_values(array_filter(explode(',', (string)$dRow['cats']))), 'issued' => substr((string)($dRow['issued_on'] ?? ''), 0, 10) ?: date('Y-m-d')];
        $_SESSION['flash_success'] = '✏️ Décision remise comme avant (' . (int)$res['reverted'] . ' ligne(s)). Ses chiffres sont dans le formulaire : modifiez puis « Aperçu » / القرار رجع متل ما كان قبلو (' . (int)$res['reverted'] . ' سطر). أرقامو تحت بالخانات: عدّل واكبس «معاينة».';
        $lhGo('?loi=family&new=1#lhNew');
    }
    if ($lhAct === 'law_fa_apply') {
        $p = $_SESSION['lh_fa'] ?? null; unset($_SESSION['lh_fa']);
        if (!is_array($p)) { $_SESSION['flash_error'] = 'Recommencez / أعِد الكتابة ثمّ «معاينة».'; $lhGo('?loi=family&new=1#lhNew'); }
        $eng = lawEngineFromYm((string)$p['from']);   // 📅 الأشهر التي مرّت لا تُعاد كتابتها
        $sy = schoolYearOfMonth((int)substr($eng, 0, 4), (int)substr($eng, 5, 2));
        $plan = array_filter(familyAllowanceDecisionPlan($db, $eng, $p['child'], $p['spouse'], $p['cats'], $lhScopeSql, []), fn($r) => !isSchoolYearLocked((int)$r['school_id'], $sy));
        $keys = array_map('strval', is_array($_POST['dk'] ?? null) ? $_POST['dk'] : []);
        $res = familyAllowanceDecisionApply($db, $plan, $keys, $eng, $p['child'], $p['spouse'], $p['cats'], 'كل المدارس', $lhWho, (string)$p['from'], (string)($p['issued'] ?? ''), (string)($p['from_d'] ?? ''), true);
        if (session_status() !== PHP_SESSION_ACTIVE) @session_start();
        if ($res['emps'] > 0) $_SESSION['flash_success'] = '✅ Décision appliquée à ' . $res['emps'] . ' employé(s) à partir du ' . lawsHubDmy((string)($p['from_d'] ?? $p['from'])) . ' — les mois précédents et les mois payés restent inchangés / طُبّق القرار على ' . $res['emps'] . ' موظف ابتداءً من ' . lawsHubDmy((string)($p['from_d'] ?? $p['from'])) . ' — الأشهر التي قبله والأشهر المدفوعة لم تُمسّ.' . ($eng !== $p['from'] ? ' ⏪ مفعول رجعي: الأشهر من ' . $p['from'] . ' حتى قبل ' . $eng . ' بقيت كما قُبضت — فرقها يطلع بصفحة المفعول الرجعي / Rétroactif : les mois passés ne sont pas modifiés.' : '');
        elseif ((int)($res['id'] ?? 0) > 0) $_SESSION['flash_success'] = '✅ Loi enregistrée à partir du ' . lawsHubDmy((string)($p['from_d'] ?? $p['from'])) . '. Aucun dossier n’est complet aujourd’hui : elle s’appliquera toute seule à chacun dès que sa fiche sera complétée / القانون انحفظ ابتداءً من ' . lawsHubDmy((string)($p['from_d'] ?? $p['from'])) . '. ما في ملفّ جاهز اليوم: بيطبَّق لحاله لكل واحد أوّل ما يكتمل ملفّه (تاريخ ولادة الأولاد / تأكيد «الزوجة تعمل؟»). ما تغيّر ولا راتب.';
        else $_SESSION['flash_error'] = 'Aucun employé sélectionné — rien n’a changé / لم يُختَر أيّ موظف — لم يتغيّر شيء.';
        $lhGo('?loi=family#lhLoi');
    }
    if ($lhAct === 'law_fa_undo') {
        $res = familyAllowanceDecisionUndo($db, (int)($_POST['dec_id'] ?? 0), $lhWho);
        if (session_status() !== PHP_SESSION_ACTIVE) @session_start();
        $okU = $res['emps'] > 0 || $res['reverted'] > 0;
        $_SESSION[$okU ? 'flash_success' : 'flash_error'] = $okU ? '↩️ Décision annulée : ' . $res['reverted'] . ' ligne(s) remise(s) comme avant / انحذف القرار: رجع ' . $res['reverted'] . ' سطراً كما كان قبله.' : 'Décision introuvable ou déjà annulée / القرار غير موجود أو سبق حذفه.';
        $lhGo('?loi=family#lhLoi');
    }
    $lhGo();
}
// تركيب ذاتي: عمود الحد الأدنى المؤرّخ (نفسه في صفحة الحدود — أيّ المدخلين فُتح أولاً يركّبه)
try { $db->query("SELECT min_salary_lbp FROM cnss_brackets LIMIT 1"); }
catch (Exception $e) { try { $db->exec("ALTER TABLE cnss_brackets ADD COLUMN min_salary_lbp BIGINT NULL COMMENT 'الحد الأدنى للأجر الخاضع (فارغ = بلا حد أدنى)' AFTER max_salary_lbp"); } catch (Exception $e2) {} }

// النِّسَب المؤرّخة مجمّعة بالمفتاح
$ratesByKey = [];
try {
    foreach ($db->query("SELECT param_key, value, effective_from, effective_to, notes FROM rate_history ORDER BY param_key, effective_from DESC")->fetchAll(PDO::FETCH_ASSOC) as $r)
        $ratesByKey[$r['param_key']][] = $r;
} catch (Exception $e) {}
// الحدود المؤرّخة مجمّعة بالفرع
$limitsByBranch = [];
try {
    foreach ($db->query("SELECT * FROM cnss_brackets ORDER BY branch, effective_from DESC")->fetchAll(PDO::FETCH_ASSOC) as $r)
        $limitsByBranch[$r['branch']][] = $r;
} catch (Exception $e) {}
// الشطور الضريبية مجمّعة بفترتها
$taxSets = [];
try {
    foreach ($db->query("SELECT * FROM tax_brackets ORDER BY effective_from DESC, bracket_number")->fetchAll(PDO::FETCH_ASSOC) as $r)
        $taxSets[$r['effective_from'] . '|' . ($r['effective_to'] ?: '')][] = $r;
} catch (Exception $e) {}

$fmtPct = fn($v) => nfc((float)$v, 2, true) . '%';
$fmtPeriod = fn($f, $t) => formatDate($f) . ' ← ' . ($t ? formatDate($t) : '<span class="badge badge-success">حتى الآن / En cours</span>');

// جدول نِسَب لركن
function slRates(array $ratesByKey, array $keys) {
    global $fmtPct, $fmtPeriod;
    echo '<table class="table"><thead><tr><th>المعامل / Paramètre</th><th>القيمة / Valeur</th><th>سارية / Période</th><th>ملاحظة (المذكرة/القانون)</th></tr></thead><tbody>';
    $any = false;
    foreach ($keys as $k) {
        foreach ($ratesByKey[$k] ?? [] as $i => $r) {
            $any = true;
            $isLbp = (ratedParams()[$k]['unit'] ?? '') === 'lbp';
            echo '<tr' . ($i === 0 ? ' style="font-weight:700"' : ' style="opacity:.75"') . '>'
               . '<td>' . ($i === 0 ? e(ratedParamLabel($k, 'ar')) . '<br><small dir="ltr">' . e(ratedParamLabel($k, 'fr')) . '</small>' : '<small style="color:var(--gray-500)">↳ سابقاً</small>') . '</td>'
               . '<td class="num">' . ($isLbp ? formatLBP($r['value']) : $fmtPct($r['value'])) . '</td>'
               . '<td>' . $fmtPeriod($r['effective_from'], $r['effective_to']) . '</td>'
               . '<td><small>' . e($r['notes'] ?? '') . '</small></td></tr>';
        }
    }
    if (!$any) echo '<tr><td colspan="4" class="text-muted">لا نِسَب مدخلة بعد</td></tr>';
    echo '</tbody></table>';
}
// جدول حدود لفروع
function slLimits(array $limitsByBranch, array $branchKeys) {
    global $fmtPeriod;
    $names = cnssBranches();
    echo '<table class="table"><thead><tr><th>الفرع / Branche</th><th>الحد الأقصى / Plafond</th><th>الحد الأدنى / Minimum</th><th>سارية / Période</th><th>ملاحظة (المذكرة/القانون)</th></tr></thead><tbody>';
    $any = false;
    foreach ($branchKeys as $bk) {
        foreach ($limitsByBranch[$bk] ?? [] as $i => $r) {
            $any = true;
            echo '<tr' . ($i === 0 ? ' style="font-weight:700"' : ' style="opacity:.75"') . '>'
               . '<td>' . ($i === 0 ? e($names[$bk]['ar'] ?? $bk) : '<small style="color:var(--gray-500)">↳ سابقاً</small>') . '</td>'
               . '<td class="num">' . ($r['max_salary_lbp'] !== null ? formatLBP($r['max_salary_lbp']) : '<span class="text-muted">بلا سقف</span>') . '</td>'
               . '<td class="num">' . (($r['min_salary_lbp'] ?? null) !== null ? formatLBP($r['min_salary_lbp']) : '<span class="text-muted">—</span>') . '</td>'
               . '<td>' . $fmtPeriod($r['effective_from'], $r['effective_to']) . '</td>'
               . '<td><small>' . e($r['notes'] ?? '') . '</small></td></tr>';
        }
        if (empty($limitsByBranch[$bk])) {
            echo '<tr><td>' . e($names[$bk]['ar'] ?? $bk) . '</td><td colspan="4" class="text-muted">لا حدود مدخلة (بلا سقف/بلا حد أدنى)</td></tr>';
            $any = true;
        }
    }
    if (!$any) echo '<tr><td colspan="5" class="text-muted">لا حدود</td></tr>';
    echo '</tbody></table>';
}

include __DIR__ . '/../includes/header.php';
?>

<?php $slLoiVue = in_array((string)($_GET['loi'] ?? ''), ['transport', 'family'], true) || !empty($_SESSION['lh_tr']) || !empty($_SESSION['lh_fa']); ?>
<div class="alert alert-info"<?= $slLoiVue ? ' hidden' : '' ?>>
    <i class="fas fa-scale-balanced"></i>
    <?= $lang === 'ar'
        ? 'هذه صفحة قوانين الدولة: ثلاثة أركان مستقلة — الضمان الاجتماعي، صندوق التعويضات، وضريبة الدخل. كل نسبة مئوية وكل حدّ أقصى وأدنى وكل شطر مؤرَّخ «من تاريخ إلى تاريخ»؛ وعند صدور مذكرة أو قانون جديد اكبس زرّ التعديل بالركن المعني وأضف صفاً جديداً بتاريخه — البرنامج يطبّقه تلقائياً على الأشهر التي يسري عليها ويعيد حساب الرواتب المتأثرة.'
        : 'Lois de l\'État en trois piliers indépendants — CNSS, Caisse d\'indemnités, Impôt sur le revenu. Chaque taux, plafond, minimum et tranche est daté (du/au) ; ajoutez chaque nouvelle circulaire comme ligne datée via les boutons d\'édition.' ?>
</div>

<?php /* ========== 🏛️ القوانين بمكان واحد (2026-12-12) ========== */
$lhAr = ($lang === 'ar'); $T = fn($fr, $a) => $lhAr ? $a : $fr;
$lhTax = null;   // الشطور السارية اليوم من $taxSets المحمَّلة فوق (المصدر الواحد)
foreach ($taxSets as $lhPer => $lhSet) { [$lhPf, $lhPt] = explode('|', $lhPer); if ($lhPf <= date('Y-m-d') && ($lhPt === '' || $lhPt >= date('Y-m-d'))) { $lhR = array_map(fn($x) => (float)$x['rate_percent'], $lhSet); $lhTax = ['effective_from' => $lhPf, 'n' => count($lhSet), 'lo' => min($lhR), 'hi' => max($lhR)]; break; } }
$lhRows = lawsHubRows($db, $lang, $lhTax);
$lhTr = $_SESSION['lh_tr'] ?? null; $lhFa = $_SESSION['lh_fa'] ?? null;
$lhDoc = null; $lhRead = null;
$lhDocId = isset($_GET['paper']) ? (int)$_GET['paper'] : (int)(($lhTr['paper'] ?? 0) ?: ($lhFa['paper'] ?? 0));
if ($lhDocId > 0) { $q = $db->prepare("SELECT * FROM law_papers WHERE id = ?"); $q->execute([$lhDocId]); $lhDoc = $q->fetch(PDO::FETCH_ASSOC) ?: null; }
if ($lhDoc) { $lhRead = json_decode((string)$lhDoc['lecture'], true) ?: []; if (empty($lhRead['erreur'])) $lhRead = lawsHubNormalize($lhRead); }
$lhReadOk = $lhRead && empty($lhRead['erreur']);
$lhOpen = $lhTr ? 'transport' : ($lhFa ? 'family' : ($lhReadOk ? (['transport' => 'transport', 'allocations_familiales' => 'family'][$lhRead['type']] ?? '') : ''));
$lhPre = ['tfrom' => $lhTr['from_d'] ?? '', 'tamount' => $lhTr['amount'] ?? '', 'dfrom' => $lhFa['from_d'] ?? '', 'dchild' => $lhFa['child'] ?? '', 'dspouse' => $lhFa['spouse'] ?? '', 'cats' => $lhFa['cats'] ?? array_keys(lawsHubCats()), 'issued' => ($lhTr['issued'] ?? null) ?: (($lhFa['issued'] ?? null) ?: date('Y-m-d'))];
if ($lhReadOk && !$lhTr && !$lhFa) {
    $ym = $lhRead['date_effet'] ? substr($lhRead['date_effet'], 0, 10) : '';
    if (!empty($lhRead['date_parution'])) $lhPre['issued'] = substr((string)$lhRead['date_parution'], 0, 10);   /* 📅 تاريخ الصدور مقروء من الورقة — يُراجَع قبل الاعتماد */
    if ($lhRead['type'] === 'transport') { $lhPre['tfrom'] = $ym; $lhPre['tamount'] = $lhRead['transport_jour'] ?: ''; }
    if ($lhRead['type'] === 'allocations_familiales') { $lhPre['dfrom'] = $ym; $lhPre['dchild'] = $lhRead['alloc_enfant'] ?: ''; $lhPre['dspouse'] = $lhRead['alloc_epouse'] ?: ''; if ($lhRead['categories']) $lhPre['cats'] = $lhRead['categories']; }
}
/* 👁️ 14/12/2026 «حط معاينة وبتفتح الصفحة وبقلبها يكون في اذا جديد او تعديل او حزف وبعدين حفظ واكيد من الى» + «كبسة كنسل اذا ما بدي احفظ»:
   ?loi=transport|family = صفحة القانون وحده: جدول أرقامه (القيمة · لمَن · من · إلى) + «جديد» + «تعديل»/«حذف» لكل سطر؛ الخانات تنفتح بـ«جديد»/«تعديل» وفيها «حفظ» و«إلغاء». */
$lhLoi = in_array((string)($_GET['loi'] ?? ''), ['transport', 'family'], true) ? (string)$_GET['loi'] : $lhOpen;
$lhEditRow = null;
if ($lhCan && $lhLoi === 'transport') {
    $lhEdId = (int)($lhTr['edit'] ?? ($_GET['edit'] ?? 0));
    if ($lhEdId > 0) foreach (lawsHubTransportHistory($db) as $h) if ($h['id'] === $lhEdId) $lhEditRow = $h;
    if ($lhEditRow && !$lhTr) { $lhPre['tfrom'] = ($lhEditRow['from_d'] ?? '') ?: $lhEditRow['from']; $lhPre['tamount'] = $lhEditRow['amount']; if ($lhEditRow['issued'] !== '') $lhPre['issued'] = ($lhEditRow['issued_d'] ?? '') ?: $lhEditRow['issued']; }
}
if ($lhCan && $lhLoi === 'family' && !$lhFa && is_array($_SESSION['lh_fa_pre'] ?? null)) $lhPre = array_merge($lhPre, $_SESSION['lh_fa_pre']);
$lhFormOpen = $lhCan && $lhLoi !== '' && (!empty($_GET['new']) || $lhEditRow || $lhOpen === $lhLoi);
/* 🔁 15/12/2026 «يكون في منقول متل بعضهن»: «انقل» = نفس أرقام السطر وتواريخه تنفتح بالخانات للقانون الآخر (عمل ⇄ معلمين) — لا يُحفظ شيء قبل «معاينة» ثمّ «تأكيد الحفظ» */
$lhCopy = null; $lhCopyReg = '';
if ($lhCan && $lhLoi !== '' && !$lhTr && !$lhFa && !$lhEditRow && (int)($_GET['copy'] ?? 0) > 0) {
    foreach (($lhLoi === 'transport' ? lawsHubTransportHistory($db) : lawsHubFamilyHistory($db)) as $h) if ($h['id'] === (int)$_GET['copy']) $lhCopy = $h;
    if ($lhCopy && ($rgC = lawsHubRegimeOf((array)$lhCopy['cats'])) !== '') {
        $lhCopyReg = $rgC === 'travail' ? 'enseignants' : 'travail';
        $cf = ($lhCopy['from_d'] ?? '') ?: $lhCopy['from']; $ci = ($lhCopy['issued_d'] ?? '') ?: $lhCopy['issued'];
        if ($lhLoi === 'transport') { $lhPre['tfrom'] = $cf; $lhPre['tamount'] = $lhCopy['amount']; }
        else { $lhPre['dfrom'] = $cf; $lhPre['dchild'] = $lhCopy['child'] ?? ''; $lhPre['dspouse'] = $lhCopy['spouse'] ?? ''; }
        if ($ci !== '') $lhPre['issued'] = $ci;
    } else $lhCopy = null;
}
foreach (['tfrom', 'dfrom', 'issued'] as $lhDk) $lhPre[$lhDk] = lawsHubDate((string)$lhPre[$lhDk]);   // 📅 الخانات يوم/شهر/سنة (القديم المكتوب بالشهر = أوّله)
if ($lhPre['issued'] === '') $lhPre['issued'] = date('Y-m-d');
/* لمَن: القانون المختار بالخانات ('' = جديد لم يُختَر بعد، 'tous' = سطر قديم للكلّ) */
$lhRegPick = function (array $cats, bool $existing) use ($lhCopyReg): string {
    if ($lhCopyReg !== '') return $lhCopyReg;
    $cats = array_values(array_intersect(array_keys(lawsHubCats()), $cats));
    if (!$cats || count($cats) === count(lawsHubCats())) return $existing ? 'tous' : '';
    return lawsHubRegimeOf($cats);
};
/* 📅 تاريخ بعد أوّل الشهر ⇒ يدخل الراتب من الشهر التالي (الراتب شهري) — يُقال بالمعاينة */
$lhDayNote = function (string $d, string $ym) use ($T): string {
    if ($d === '' || substr($d, 8, 2) === '01') return '';
    return '<div class="lh-sum" style="color:#b45309">' . $T('Date ', 'التاريخ ') . '<b dir="ltr">' . e(lawsHubDmy($d)) . '</b>' . $T(' : entre dans le salaire à partir du mois ', ': بيدخل الراتب من شهر ') . '<b dir="ltr">' . e(substr($ym, 5, 2) . '/' . substr($ym, 0, 4)) . '</b>' . $T(' (le salaire est mensuel).', ' (الراتب شهري).') . '</div>';
};
$lhFmt = fn($v) => ($v === '' || $v === null) ? '' : number_format((float)$v, 0, '', ',');
$lhMy = fn(string $ym) => substr($ym, 5, 2) . '/' . substr($ym, 0, 4);
// ⏪ تنبيه المفعول الرجعي بالمعاينة: الأشهر التي مرّت لا تتغيّر، فرقها بصفحة «المفعول الرجعي»
$lhRetroNote = function (array $retro, string $eng) use ($T, $lhMy): string {
    if (!$retro) return '';
    return '<div class="alert alert-warning" style="font-weight:700;margin:0 0 10px">⏪ ' . $T('Loi rétroactive : ' . count($retro) . ' mois déjà passés (' . $lhMy($retro[0]) . ' → ' . $lhMy(end($retro)) . ') ne sont pas modifiés — leur différence sort dans la page « Rétroactif ». Le salaire prend le nouveau montant à partir de ' . $lhMy($eng) . '.',
        'قانون بمفعول رجعي: ' . count($retro) . ' أشهر مرقت (' . $lhMy($retro[0]) . ' ← ' . $lhMy(end($retro)) . ') ما بتتغيّر — فرقها بيطلع بصفحة «المفعول الرجعي». الراتب بياخد الرقم الجديد من ' . $lhMy($eng) . '.') . '</div>';
};
$lhMon = fn($d) => $d ? substr((string)$d, 5, 2) . '/' . substr((string)$d, 0, 4) : '—';
$lhTypeLbl = ['transport' => $T('Transport journalier', 'النقل اليومي'), 'allocations_familiales' => $T('Allocations familiales', 'التعويض العائلي'), 'bareme_impot' => $T('Impôt sur le revenu', 'ضريبة الدخل'),
    'cnss' => $T('Sécurité sociale', 'الضمان الاجتماعي'), 'caisse_indemnites' => $T('Caisse d’indemnités', 'صندوق التعويضات'), 'salaire_minimum' => $T('Salaire minimum', 'الحدّ الأدنى للأجور'), 'grille_salaires' => $T('Grille des salaires', 'سلسلة الرواتب'), 'autre' => $T('Autre', 'غير ذلك')];
$lhTypeLink = ['bareme_impot' => 'tax_brackets.php', 'cnss' => 'rates_history.php', 'caisse_indemnites' => 'rates_history.php', 'salaire_minimum' => 'rates_history.php', 'grille_salaires' => 'salary_scales.php'];
?>
<span data-rl-default="both" hidden></span><?php $lhTitleRow = null; if ($lhLoi !== '') foreach ($lhRows as $r) if ($r['key'] === $lhLoi) $lhTitleRow = $r; /* 🔠 صفحة قانون واحد: العنوان الكبير = اسم القانون نفسه */ ?><?= lawsPageTitle((string)($lhTitleRow['name'] ?? $pageTitle)) ?><style>
.lh-card .card-body { padding: 14px 16px; }
.lh-top { display: flex; gap: 10px; align-items: center; flex-wrap: wrap; margin-bottom: 12px; }
.lh-top form { display: flex; gap: 8px; align-items: center; flex-wrap: wrap; margin: 0; }
.lh-top .lh-hint { color: #64748b; font-size: 12.5px; }
table.lh-table { width: 100%; border-collapse: collapse; }
table.lh-table th { text-align: start; font-size: 12.5px; color: #475569; padding: 6px 10px; border-bottom: 2px solid #e2e8f0; white-space: nowrap; }
table.lh-table td { padding: 9px 10px; border-bottom: 1px solid #eef2f7; vertical-align: middle; }
table.lh-table td.lh-name { font-weight: 700; border-bottom: 2px solid #cbd5e1; }
table.lh-cols { table-layout: fixed; } table.lh-cols td.lh-reg { white-space: normal !important; overflow-wrap: anywhere; }
table.lh-cols th { border-bottom: 0; padding-inline: 16px 10px; }
.lh-box { border: 2px solid var(--lhc); border-inline-start-width: 10px; border-radius: 12px; margin: 0 0 14px; overflow: hidden; background: #fff; box-shadow: 0 1px 3px rgba(15,23,42,.08); break-inside: avoid; }
.lh-box table.lh-table td { border-bottom: 1px solid #e2e8f0; }
.lh-box table.lh-table tr.lh-last td, .lh-box table.lh-table td.lh-name, .lh-box table.lh-table td.lh-act[rowspan] { border-bottom: 0; }
.lh-box table.lh-table td.lh-name { background: var(--lhc); color: #fff; font-size: 18px; font-weight: 800; line-height: 1.4; } /* 🔠 15/12/2026 «العناوين اي حالة لازم تكون مبينة اكتر شي وواضحة» */
.lh-box table.lh-table td.lh-name i { color: #fff; }
.lh-box table.lh-table tr:hover td.lh-name, .lh-box table.lh-table td.lh-name:hover { background: var(--lhc) !important; color: #fff !important; } /* 15/12/2026 «بس حط سوري فوق… بيطفي»: الاسم يبقى بلونه تحت الفأرة */
.lh-box table.lh-table td.lh-act .btn { background: var(--lhc); border-color: var(--lhc); }
table.lh-table td.lh-reg { font-weight: 600; color: #334155; white-space: nowrap; }
table.lh-table tr.lh-last td, table.lh-table td.lh-act[rowspan] { border-bottom: 2px solid #cbd5e1; }
table.lh-table tr.lh-off td.lh-reg, table.lh-table tr.lh-off td.lh-val { color: #94a3b8; font-weight: 400; }
table.lh-table td.lh-name i { color: var(--primary); width: 22px; text-align: center; }
table.lh-table td.lh-val { font-weight: 700; }
table.lh-table td.lh-val small { display: block; font-weight: 400; color: #64748b; }
table.lh-table td.lh-act { text-align: end; white-space: nowrap; }
.lh-new { margin-top: 14px; border: 2px solid var(--primary); border-radius: 12px; padding: 14px 16px; background: #f8fafc; }
.lh-new h4 { margin: 0 0 10px; color: var(--primary); }
.lh-fields { display: flex; gap: 12px; flex-wrap: wrap; align-items: flex-end; }
.lh-fields label { display: block; font-size: 12.5px; font-weight: 700; color: #334155; margin-bottom: 3px; }
.lh-fields input[type=month], .lh-fields input[type=text] { height: 38px; border: 1px solid #cbd5e1; border-radius: 8px; padding: 0 10px; font-size: 15px; width: 170px; }
.lh-fields input.lh-amt { text-align: end; direction: ltr; font-weight: 700; }
.lh-cats { display: flex; gap: 8px; flex-wrap: wrap; }
.lh-cats label { display: inline-flex; align-items: center; gap: 6px; margin: 0; padding: 7px 12px; border: 1px solid #cbd5e1; border-radius: 999px; background: #fff; font-weight: 600; cursor: pointer; white-space: nowrap; }
.lh-prev { margin-top: 12px; }
.lh-prev .lh-sum { font-weight: 700; margin-bottom: 8px; }
.lh-prev table { width: 100%; border-collapse: collapse; background: #fff; }
.lh-prev th, .lh-prev td { padding: 6px 9px; border: 1px solid #e2e8f0; font-size: 13.5px; }
.lh-prev th { background: #f1f5f9; text-align: start; }
.lh-prev td.n { text-align: end; direction: ltr; white-space: nowrap; }
.lh-prev td.up { font-weight: 700; color: #166534; }
.lh-prev td.down { font-weight: 700; color: #b91c1c; }
.lh-prev tr.lh-down td { background: #fef2f2; }
.lh-scroll { max-height: 420px; overflow: auto; border-radius: 8px; }
.lh-btns { display: flex; gap: 8px; flex-wrap: wrap; margin-top: 12px; }
.lh-paper { margin-top: 14px; border: 1px solid #cbd5e1; border-radius: 12px; padding: 12px 14px; background: #fffbeb; }
.lh-paper b { color: #92400e; }
.lh-hist { margin-top: 14px; }
.lh-hist summary { cursor: pointer; font-weight: 700; color: #334155; }
.lh-hist table { width: 100%; border-collapse: collapse; margin-top: 8px; }
.lh-hist td, .lh-hist th { padding: 6px 9px; border-bottom: 1px solid #eef2f7; font-size: 13.5px; text-align: start; }
.lh-hist tr.undone td { opacity: .55; text-decoration: line-through; }
.lh-hist tr.undone td:last-child { text-decoration: none; }
</style>
<div class="card lh-card" id="lhCard">
    <div class="card-header"><h3><i class="fas fa-scale-balanced"></i> <?= biFA('Toutes les lois en un seul endroit', 'كل القوانين بمكان واحد') ?></h3></div>
    <div class="card-body">
        <?php if ($lhLoi === ''): /* ===== لائحة كل القوانين ===== */ ?>
        <?php if ($lhCan): ?>
        <div class="lh-top no-print">
            <form method="POST" enctype="multipart/form-data" class="no-quicksave">
                <?= csrfField() ?><input type="hidden" name="action" value="law_upload">
                <input type="file" name="paper" accept="image/*,application/pdf" required>
                <button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-file-arrow-up"></i> <?= biFA('Lire la page de la loi', 'اقرأ ورقة القانون') ?></button>
            </form>
            <span class="lh-hint"><?= biFA('Envoyez la page au lieu de taper les chiffres. Rien n’est appliqué avant « Confirmer ».', 'ارفع الورقة بدل ما تكتب الأرقام. لا شيء يُطبَّق قبل كبسة «تأكيد الحفظ».') ?></span>
        </div>
        <?php endif; ?>

        <div class="no-print" style="margin-bottom:10px"><a class="btn btn-primary btn-sm" href="<?= BASE_URL ?>pages/law_retro.php"><i class="fas fa-clock-rotate-left"></i> <?= biFA('Rétroactif — différences à payer', 'المفعول الرجعي — الفروقات اللي بدّها تندفع') ?></a></div>
        <?php /* 🎨 15/12/2026 «لازم كل حالة تكون بمربع لحالها ومفرق عن غيرها»: كل قانون مربّع مستقلّ بلونه (لا أحمر ولا برتقالي) */
        $lhCol = ['transport' => '#2563eb', 'family' => '#0d9488', 'deduction' => '#7c3aed', 'tax' => '#4338ca', 'cnss' => '#15803d', 'eoc' => '#0e7490', 'minwage' => '#475569', 'scale' => '#a21caf']; ?>
        <table class="lh-table lh-cols"><colgroup><col style="width:25%"><col style="width:21%"><col><col style="width:11%"><col class="no-print" style="width:14%"></colgroup>
            <thead><tr><th><?= biFA('Loi', 'القانون') ?></th><th><?= biFA('Quelle loi', 'لأيّ قانون') ?></th><th><?= biFA('En vigueur', 'الساري') ?></th><th><?= biFA('Depuis', 'من تاريخ') ?></th><th class="no-print"></th></tr></thead></table>
            <?php foreach ($lhRows as $r): $lhLn = $r['lines']; $lhN = count($lhLn); ?>
            <div class="lh-box" data-lh-box="<?= e($r['key']) ?>" style="--lhc:<?= $lhCol[$r['key']] ?? '#475569' ?>"><table class="lh-table lh-cols"><colgroup><col style="width:25%"><col style="width:21%"><col><col style="width:11%"><col class="no-print" style="width:14%"></colgroup><tbody>
            <?php /* ⚖️ 15/12/2026: سطر لقانون العمل + سطر لقانون المعلمين (الضريبة = سطر مشترك) */ ?>
                <?php foreach ($lhLn as $li => $l): ?>
                <tr class="lh-reg-<?= e($l['reg']) ?><?= $li === $lhN - 1 ? ' lh-last' : '' ?><?= !empty($l['off']) ? ' lh-off' : '' ?>">
                    <?php if ($li === 0): ?><td class="lh-name" rowspan="<?= $lhN ?>"><i class="fas <?= e($r['icon']) ?>"></i> <?= nl2br(e($r['name'])) ?></td><?php endif; ?>
                    <td class="lh-reg"><?= e($l['label']) ?></td>
                    <td class="lh-val"><?= e($l['value']) ?><?php if ($l['note'] !== ''): ?><small><?= e($l['note']) ?></small><?php endif; ?></td>
                    <td dir="ltr" style="text-align:start"><?= e(!empty($l['off']) ? '—' : (preg_match('/^\d{4}-/', (string)$l['since']) ? lawsHubDmy((string)$l['since']) : ((string)$l['since'] ?: '—'))) ?></td>
                    <?php if ($li === 0): ?><td class="lh-act no-print" rowspan="<?= $lhN ?>">
                        <?php if ($r['form']): ?><a class="btn btn-primary btn-sm" data-lh-open="<?= e($r['form']) ?>" href="<?= e($lhSelf . '?loi=' . $r['form'] . '#lhLoi') ?>"><i class="fas fa-eye"></i> <?= biFA('Aperçu', 'معاينة') ?></a>
                        <?php elseif ($r['link']): ?><a class="btn btn-primary btn-sm" href="<?= BASE_URL ?>pages/<?= e($r['link']) ?>"><i class="fas fa-eye"></i> <?= biFA('Aperçu', 'معاينة') ?></a><?php endif; ?>
                    </td><?php endif; ?>
                </tr>
                <?php endforeach; ?>
            </tbody></table></div>
            <?php endforeach; ?>
        <?php else: /* ===== 👁️ صفحة قانون واحد: جدول أرقامه (من ← إلى) + جديد / تعديل / حذف ===== */
            $lhVT = ($lhLoi === 'transport'); $lhH = $lhVT ? lawsHubTransportHistory($db) : lawsHubFamilyHistory($db); $lhNowYm = date('Y-m');
            $lhRowMeta = null; foreach ($lhRows as $r) if ($r['key'] === $lhLoi) $lhRowMeta = $r;
            $lhAllCats = array_keys(lawsHubCats()); $lhViewUrl = $lhSelf . '?loi=' . $lhLoi; ?>
        <div class="no-print" style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:10px">
            <a class="btn btn-primary btn-sm" href="<?= e($lhSelf) ?>"><i class="fas fa-scale-balanced"></i> <?= biFA('Toutes les lois', 'كل القوانين') ?></a>
            <?php if ($lhCan): ?><a class="btn btn-success btn-sm" id="lhNewBtn" href="<?= e($lhViewUrl . '&new=1#lhNew') ?>"><i class="fas fa-plus"></i> <?= biFA('Nouveau', 'جديد') ?></a><?php endif; ?>
        </div>
        <h4 id="lhLoi" style="margin:0 0 8px;color:var(--primary)"><i class="fas fa-table-list"></i> <?= biFA('Valeurs par date', 'الأرقام حسب التاريخ') ?></h4>
        <?= lawsHubRegimeBox($db, $lang, $lhLoi, $lhTax) ?>
        <table class="lh-table" id="lhLoiTable">
            <thead><tr><th><?= biFA('Valeur', 'القيمة') ?></th><th><?= biFA('Pour qui', 'لمَن') ?></th><th><?= biFA('Du', 'من') ?></th><th><?= biFA('Au', 'إلى') ?></th><th><?= biFA('Parution', 'تاريخ الصدور') ?></th><th class="no-print"></th></tr></thead>
            <tbody>
            <?php foreach ($lhH as $h): $cur = ($h['from'] === '' || $h['from'] <= $lhNowYm) && ($h['to'] === null || $h['to'] >= $lhNowYm);
                if ($lhVT) $hv = formatLBP($h['amount']) . ' ' . $T('par jour', 'باليوم');
                else { $v = []; if ($h['child'] !== null) $v[] = formatLBP($h['child']) . ' ' . $T('par enfant', 'للولد'); if ($h['spouse'] !== null) $v[] = formatLBP($h['spouse']) . ' ' . $T('épouse', 'للزوجة'); $hv = $v ? implode(' · ', $v) : $T('Selon la fiche de chaque employé', 'حسب ملفّ كل موظف'); }
                $hw = lawsHubCatsLabel($h['cats'] ?: $lhAllCats, $lang) . ((!$lhVT && $h['id'] > 0) ? ' — ' . $h['scope'] . ' (' . (int)$h['n'] . ')' : ''); ?>
                <tr<?= $cur ? '' : ' style="opacity:.7"' ?>>
                    <td class="lh-val"><?= e($hv) ?><?php if ($cur): ?> <span class="badge badge-success"><?= biFA('en vigueur', 'ساري') ?></span><?php endif; ?></td>
                    <td><?= e($hw) ?></td>
                    <td dir="ltr"><?= $h['from'] === '' ? e($T('Base', 'من الأساس')) : e(lawsHubDmy(($h['from_d'] ?? '') ?: $h['from'])) ?></td>
                    <td dir="ltr"><?= $h['to'] === null ? e($T('jusqu’à nouvelle loi', 'لحدّ قانون جديد')) : e(date('t/m/Y', strtotime($h['to'] . '-01'))) ?></td>
                    <td dir="ltr"><?= e(lawsHubDmy(($h['issued_d'] ?? '') ?: $h['issued'])) ?></td>
                    <td class="lh-act no-print"><?php if ($lhCan && $h['id'] > 0): ?>
                        <?php if (($lhRgO = lawsHubRegimeOf((array)$h['cats'])) !== ''): ?><a class="btn btn-info btn-sm lh-copier" href="<?= e($lhViewUrl . '&new=1&copy=' . (int)$h['id'] . '#lhNew') ?>" title="<?= $T('Ouvre les mêmes chiffres pour l’autre loi — rien n’est enregistré avant la confirmation', 'بتنفتح نفس الأرقام للقانون التاني — ما بينحفظ شي قبل التأكيد') ?>"><i class="fas fa-copy"></i> <?= $lhRgO === 'travail' ? $T('Copier → enseignants', 'انقل لقانون المعلمين') : $T('Copier → travail', 'انقل لقانون العمل') ?></a><?php endif; ?>
                        <?php if ($lhVT): ?><a class="btn btn-primary btn-sm" href="<?= e($lhViewUrl . '&edit=' . (int)$h['id'] . '#lhNew') ?>"><i class="fas fa-pen"></i> <?= biFA('Modifier', 'تعديل') ?></a>
                        <?php else: ?><form method="POST" class="no-quicksave" style="display:inline;margin:0" onsubmit="return confirm('<?= $T('Modifier : la décision est d’abord remise comme avant, puis ses chiffres s’ouvrent pour être réécrits et enregistrés. Continuer ?', 'التعديل: القرار بيرجع أوّل شي متل ما كان قبلو، وبعدين بتنفتح أرقامو لتكتبها من جديد وتحفظ. كمّل؟') ?>')"><?= csrfField() ?><input type="hidden" name="action" value="law_fa_edit"><input type="hidden" name="dec_id" value="<?= (int)$h['id'] ?>"><button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-pen"></i> <?= biFA('Modifier', 'تعديل') ?></button></form><?php endif; ?>
                        <form method="POST" class="no-quicksave" style="display:inline;margin:0" onsubmit="return confirm('<?= $T('Supprimer cette ligne et tout remettre comme avant ?', 'تحذف هالسطر وترجّع كل شي متل ما كان قبلو؟') ?>')"><?= csrfField() ?><input type="hidden" name="action" value="<?= $lhVT ? 'law_tr_undo' : 'law_fa_undo' ?>"><input type="hidden" name="<?= $lhVT ? 'chg_id' : 'dec_id' ?>" value="<?= (int)$h['id'] ?>"><button type="submit" class="btn btn-danger btn-sm"><i class="fas fa-trash"></i> <?= biFA('Supprimer', 'حذف') ?></button></form>
                    <?php endif; ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <div style="margin-top:6px;color:#64748b;font-size:12.5px" id="lhLoiNote"><?= $T('Chaque ligne s’applique de sa date « Du » jusqu’à la loi suivante. Les mois déjà payés ne changent jamais : leur différence sort dans « Rétroactif ».', 'كل سطر بيمشي من تاريخ «من» لحدّ القانون اللي بعدو. الأشهر المدفوعة ما بتتغيّر أبداً: فرقها بيطلع بـ«المفعول الرجعي».') ?></div>
        <?php endif; ?>

        <div id="lhNew">
        <?php if ($lhDoc): ?>
            <div class="lh-paper">
                <b><i class="fas fa-file-lines"></i> <?= biFA('Page lue :', 'الورقة المقروءة:') ?></b>
                <a href="<?= e(BASE_URL . $lhDoc['file']) ?>" target="_blank"><?= e($lhDoc['orig_name'] ?: basename($lhDoc['file'])) ?></a>
                <?php if (!$lhReadOk): ?>
                    <div style="margin-top:6px;color:#b91c1c;font-weight:700"><?= e((string)($lhRead['erreur'] ?? '')) ?></div>
                <?php else: ?>
                    <div style="margin-top:6px"><b><?= biFA('Type :', 'النوع:') ?></b> <?= e($lhTypeLbl[$lhRead['type']] ?? $lhRead['type']) ?><?php if ($lhRead['reference'] !== ''): ?> — <?= e($lhRead['reference']) ?><?php endif; ?></div>
                    <?php $lhDmy = fn($d) => $d ? substr($d, 8, 2) . '/' . substr($d, 5, 2) . '/' . substr($d, 0, 4) : '—'; /* 📅 التاريخان المقروءان ظاهران للمراجعة */ ?>
                    <div style="margin-top:4px" id="lhReadDates"><b><?= biFA('Date de parution :', 'تاريخ الصدور:') ?></b> <span dir="ltr"><?= e($lhDmy((string)($lhRead['date_parution'] ?? ''))) ?></span> · <b><?= biFA('Date d’application :', 'تاريخ التطبيق:') ?></b> <span dir="ltr"><?= e($lhDmy((string)($lhRead['date_effet'] ?? ''))) ?></span></div>
                    <?php if ($lhRead['resume'] !== ''): ?><div style="margin-top:4px"><?= e($lhRead['resume']) ?></div><?php endif; ?>
                    <?php if ($lhRead['remarques'] !== ''): ?><div style="margin-top:4px;color:#b45309"><b><?= biFA('À vérifier :', 'للتحقّق بالعين:') ?></b> <?= e($lhRead['remarques']) ?></div><?php endif; ?>
                    <?php if (isset($lhTypeLink[$lhRead['type']])): ?>
                        <div style="margin-top:8px"><?= $T('Cette loi se saisit dans sa page datée :', 'هذا القانون يُكتب بصفحته المؤرّخة:') ?> <a class="btn btn-primary btn-sm" href="<?= BASE_URL ?>pages/<?= e($lhTypeLink[$lhRead['type']]) ?>"><?= e($lhTypeLbl[$lhRead['type']]) ?></a></div>
                    <?php elseif ($lhRead['type'] === 'autre'): ?>
                        <div style="margin-top:8px;font-weight:700"><?= $T('Aucun chiffre de paie reconnu sur cette page — rien à appliquer.', 'ما في رقم رواتب معروف بهذه الورقة — لا شيء للتطبيق.') ?></div>
                    <?php else: ?>
                        <div style="margin-top:8px;font-weight:700"><?= $T('Les chiffres lus sont dans le formulaire ci-dessous : comparez avec la page, puis « Enregistrer ».', 'الأرقام المقروءة تحت بالخانات: قارنها بالورقة ثمّ «حفظ».') ?></div>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <?php if ($lhCan): ?>
        <div class="lh-new no-print" data-lh-panel="transport"<?= ($lhLoi === 'transport' && $lhFormOpen) ? '' : ' hidden' ?>>
            <h4><i class="fas fa-bus"></i> <?= $lhEditRow ? $T('Modifier — transport journalier', 'تعديل — النقل اليومي') : $T('Nouveau — transport journalier', 'جديد — النقل اليومي') ?></h4>
            <form method="POST" class="no-quicksave">
                <?= csrfField() ?><input type="hidden" name="action" value="law_tr_preview"><input type="hidden" name="paper_id" value="<?= (int)($lhDoc['id'] ?? 0) ?>"><input type="hidden" name="edit_id" value="<?= (int)($lhEditRow['id'] ?? 0) ?>">
                <fieldset<?= $lhTr ? ' disabled' : '' ?> style="border:0;padding:0;margin:0;min-width:0"><div class="lh-fields">
                    <div><label><?= biFA('Date d’application (jour/mois/année)', 'تاريخ التطبيق (يوم/شهر/سنة)') ?></label><input type="date" name="tfrom" value="<?= e((string)$lhPre['tfrom']) ?>" required></div>
                    <div><label><?= biFA('Date de parution (jour/mois/année)', 'تاريخ الصدور (يوم/شهر/سنة)') ?></label><input type="date" name="issued" value="<?= e((string)$lhPre['issued']) ?>"></div>
                    <div><label><?= biFA('Montant par jour (L.L)', 'القيمة باليوم (ل.ل)') ?></label><input type="text" class="lh-amt" inputmode="numeric" name="tamount" value="<?= e($lhFmt($lhPre['tamount'])) ?>" required></div>
                    <div><label><?= biFA('Pour qui', 'لمَن') ?></label><div class="lh-cats" id="lhTrCats"><?php /* 👥 14/12/2026 «بدو يكون في خيار لكل فئة»: الثلاث معلَّمة = الكلّ (القانون العامّ كما كان) */ $lhTc = ($lhTr['cats'] ?? []) ?: (($lhEditRow && !$lhTr && $lhEditRow['cats']) ? $lhEditRow['cats'] : (($lhReadOk && !$lhTr && $lhRead['type'] === 'transport' && $lhRead['categories']) ? $lhRead['categories'] : array_keys(lawsHubCats()))); /* ✏️ تعديل: فئات السطر نفسه */ $lhTReg = $lhRegPick((array)$lhTc, (bool)($lhTr || $lhEditRow)); /* ⚖️ 15/12/2026: قانون العمل أو قانون المعلمين — سطر لكلٍّ */ ?>
                        <?php foreach (lawsHubRegimes() as $rk => $rl): ?><label><input type="radio" name="treg" value="<?= e($rk) ?>"<?= $lhTReg === $rk ? ' checked' : '' ?> required> <?= e($rl[$lhAr ? 'ar' : 'fr']) ?></label><?php endforeach; ?><?php if ($lhTReg === 'tous'): ?><label><input type="radio" name="treg" value="tous" checked> <?= biFA('Tous (ancienne ligne)', 'الكلّ (سطر قديم)') ?></label><?php endif; ?>
                    </div></div>
                    <?php if (!$lhTr): /* مرحلة التأكيد: كبستا «تأكيد الحفظ» و«إلغاء» تحت فقط */ ?><div style="display:flex;gap:8px"><button type="submit" class="btn btn-success"><i class="fas fa-eye"></i> <?= biFA('Aperçu', 'معاينة') ?></button> <a class="btn btn-secondary lh-annuler" href="<?= e($lhSelf . '?loi=transport#lhLoi') ?>"><i class="fas fa-xmark"></i> <?= biFA('Annuler', 'إلغاء') ?></a></div><?php endif; ?>
                </div></fieldset>
            </form>
            <?php if ($lhTr): $tEng = lawEngineFromYm((string)$lhTr['from']); $tp = lawsHubTransportPlan($db, $tEng, (float)$lhTr['amount'], (array)($lhTr['cats'] ?? [])); ?>
            <div class="lh-prev">
                <?= $lhRetroNote(lawRetroMonths((string)$lhTr['from'], $tEng), $tEng) ?><?= $lhDayNote((string)($lhTr['from_d'] ?? ''), (string)$lhTr['from']) ?>
                <div class="lh-sum" id="lhTrWho"><?= $T('Pour : ', 'لمَن: ') ?><b><?= e(lawsHubCatsLabel(($tp['cats'] ?? []) ?: array_keys(lawsHubCats()), $lhAr ? 'ar' : 'fr')) ?></b><?php if (!empty($tp['cats'])): ?> — <?= $T('les autres catégories gardent leur valeur.', 'باقي الفئات بتضلّ على قيمتها.') ?><?php endif; ?></div>
                <div class="lh-sum"><?= $T('Rien n’est encore enregistré. Ce qui va changer (les mois déjà payés ne sont pas touchés) :', 'بعد ما انحفظ شي. شو رح يتغيّر (الأشهر المدفوعة لا تُمسّ):') ?></div>
                <table style="max-width:560px"><thead><tr><th><?= biFA('Mois', 'الشهر') ?></th><th><?= biFA('Avant', 'كان') ?></th><th><?= biFA('Après', 'صار') ?></th></tr></thead><tbody>
                <?php foreach ($tp['months'] ?? [] as $mrow): ?>
                    <tr><td><?= sprintf('%02d/%04d', $mrow['ym'] % 100, intdiv($mrow['ym'], 100)) ?></td><td class="n"><?php $ov = array_unique(array_map('intval', $mrow['olds'] ?? [$mrow['old']])); if (count($ov) <= 1): ?><?= formatLBP($mrow['old']) ?><?php else: foreach ($mrow['olds'] as $ock => $ovv): ?><div><?= e(lawsHubCats()[$ock][$lhAr ? 1 : 0]) ?>: <?= formatLBP($ovv) ?></div><?php endforeach; endif; ?></td><td class="n up"><?= formatLBP($mrow['new']) ?></td></tr>
                <?php endforeach; ?>
                </tbody></table>
                <?php if (!empty($tp['until'])): ?><div style="margin-top:6px;color:#b45309"><?= $T('S’arrête au ', 'يتوقّف عند ') . sprintf('%02d/%04d', $tp['until'] % 100, intdiv($tp['until'], 100)) . $T(' : une autre valeur y est déjà écrite.', ': مكتوب هناك قيمة أخرى.') ?></div><?php endif; ?>
                <div style="margin-top:6px;color:#64748b;font-size:12.5px"><?= $T('Les années suivantes gardent cette valeur jusqu’à la prochaine loi.', 'السنين الجاية بتبقى على هذه القيمة لحدّ القانون الجديد.') ?></div>
                <form method="POST" class="no-quicksave lh-btns">
                    <?= csrfField() ?><input type="hidden" name="action" value="law_tr_apply" id="lhTrAct">
                    <button type="submit" class="btn btn-success"><i class="fas fa-check"></i> <?= biFA('Confirmer l’enregistrement', 'تأكيد الحفظ') ?></button>
                    <button type="submit" class="btn btn-secondary" onclick="document.getElementById('lhTrAct').value='law_cancel'"><i class="fas fa-xmark"></i> <?= biFA('Annuler', 'إلغاء') ?></button>
                </form>
            </div>
            <?php endif; ?>
        </div>

        <div class="lh-new no-print" data-lh-panel="family"<?= ($lhLoi === 'family' && $lhFormOpen) ? '' : ' hidden' ?>>
            <h4><i class="fas fa-children"></i> <?= $T('Nouveau — allocations familiales', 'جديد — التعويض العائلي') ?><?php if ($lhCopy && $lhLoi === 'family'): ?> <small style="font-weight:600;color:#0f766e">— <?= $T('copie pour : ', 'منقول لـ: ') . e(lawsHubRegimes()[$lhCopyReg][$lhAr ? 'ar' : 'fr']) ?></small><?php endif; ?></h4>
            <form method="POST" class="no-quicksave">
                <?= csrfField() ?><input type="hidden" name="action" value="law_fa_preview"><input type="hidden" name="paper_id" value="<?= (int)($lhDoc['id'] ?? 0) ?>">
                <fieldset<?= $lhFa ? ' disabled' : '' ?> style="border:0;padding:0;margin:0;min-width:0"><div class="lh-fields">
                    <div><label><?= biFA('Date d’application (jour/mois/année)', 'تاريخ التطبيق (يوم/شهر/سنة)') ?></label><input type="date" name="dfrom" value="<?= e((string)$lhPre['dfrom']) ?>" required></div>
                    <div><label><?= biFA('Date de parution (jour/mois/année)', 'تاريخ الصدور (يوم/شهر/سنة)') ?></label><input type="date" name="issued" value="<?= e((string)$lhPre['issued']) ?>"></div>
                    <div><label><?= biFA('Par enfant (L.L / mois)', 'للولد الواحد (ل.ل بالشهر)') ?></label><input type="text" class="lh-amt" inputmode="numeric" name="dchild" value="<?= e($lhFmt($lhPre['dchild'])) ?>"></div>
                    <div><label><?= biFA('Épouse (L.L / mois)', 'للزوجة (ل.ل بالشهر)') ?></label><input type="text" class="lh-amt" inputmode="numeric" name="dspouse" value="<?= e($lhFmt($lhPre['dspouse'])) ?>"></div>
                    <div><label><?= biFA('Pour qui', 'لمَن') ?></label><div class="lh-cats" id="lhFaCats"><?php $lhDReg = $lhRegPick((array)$lhPre['cats'], (bool)($lhFa || !empty($_SESSION['lh_fa_pre']))); ?>
                        <?php foreach (lawsHubRegimes() as $rk => $rl): ?><label><input type="radio" name="dreg" value="<?= e($rk) ?>"<?= $lhDReg === $rk ? ' checked' : '' ?> required> <?= e($rl[$lhAr ? 'ar' : 'fr']) ?></label><?php endforeach; ?><?php if ($lhDReg === 'tous'): ?><label><input type="radio" name="dreg" value="tous" checked> <?= biFA('Tous (ancienne ligne)', 'الكلّ (سطر قديم)') ?></label><?php endif; ?>
                    </div></div>
                    <?php if (!$lhFa): /* مرحلة التأكيد: كبستا «تأكيد الحفظ» و«إلغاء» تحت فقط */ ?><div style="display:flex;gap:8px"><button type="submit" class="btn btn-success"><i class="fas fa-eye"></i> <?= biFA('Aperçu', 'معاينة') ?></button> <a class="btn btn-secondary lh-annuler" href="<?= e($lhSelf . '?loi=family#lhLoi') ?>"><i class="fas fa-xmark"></i> <?= biFA('Annuler', 'إلغاء') ?></a></div><?php endif; ?>
                </div></fieldset>
            </form>
            <?php if ($lhFa):
                $fEng = lawEngineFromYm((string)$lhFa['from']); $lhRetro = lawRetroMonths((string)$lhFa['from'], $fEng);
                $fSy = schoolYearOfMonth((int)substr($fEng, 0, 4), (int)substr($fEng, 5, 2));
                $fPlan = familyAllowanceDecisionPlan($db, $fEng, $lhFa['child'], $lhFa['spouse'], $lhFa['cats'], $lhScopeSql, []);
                $fLock = array_filter($fPlan, fn($p) => isSchoolYearLocked((int)$p['school_id'], $fSy)); $fPlan = array_diff_key($fPlan, $fLock);
                // 🏫 15/12/2026 («طلع… موظفين… مش بي مكسيموس»): القانون وطني على كل المدارس، لكن أسماء المدرسة المختارة من فوق تطلع أوّلاً
                $fSel = isAllSchools() ? [] : array_map('intval', (array)activeSchoolIds());
                if ($fSel) $fPlan = array_filter($fPlan, fn($p) => in_array((int)$p['school_id'], $fSel, true)) + array_filter($fPlan, fn($p) => !in_array((int)$p['school_id'], $fSel, true));
                $fOk = array_filter($fPlan, fn($p) => $p['skip'] === null); $fNo = array_filter($fPlan, fn($p) => $p['skip'] !== null);
                $fNc = array_filter($fNo, fn($p) => $p['skip'] === 'nc'); $fNo = array_diff_key($fNo, $fNc);
                $fNd = array_filter($fNo, fn($p) => $p['skip'] === 'nodob'); $fNo = array_diff_key($fNo, $fNd);   // 👶 «ولد بلا تاريخ ولادة ما بينحسب»: لائحة ظاهرة لحالها   // 🔒 «اذا مش ماكد ما منحط»: لائحة ظاهرة لحالها
                $fOpt = array_filter($fOk, fn($p) => !empty($p['force']) && $p['new'] >= $p['old']);   // متعاقد لا يقبض تعويضاً اليوم: يظهر غير مختار (يُعلَّم باليد إن كان يستحقّ)
                $fDown = array_filter($fOk, fn($p) => $p['new'] < $p['old']);   // 🛡️ مَن ينقص تعويضه بالقرار: غير مختار تلقائياً (يختاره المدير بيده إن أراد)
                $fUp = array_diff_key($fOk, $fDown, $fOpt);
                $fCost = array_sum(array_map(fn($p) => $p['new'] - $p['old'], $fUp)); $fEmps = count(array_unique(array_map(fn($p) => $p['id'], $fUp)));
                $fKind = ['children' => $T('Enfants', 'الأولاد'), 'spouse' => $T('Épouse', 'الزوجة')];
                $fType = ['enseignant_titulaire' => $T('Titulaire', 'ملاك'), 'enseignant_contractuel' => $T('Contractuel', 'متعاقد'), 'employe' => $T('Employé', 'موظف')];
                $fSkip = ['n0' => $T('Aucun enfant n’y a droit (âge ou papier de l’année)', 'ما في ولد بيطلعلو (العمر أو ورقة السنة)'), 'nodob' => $T('Dates de naissance des enfants manquantes', 'ناقص تاريخ ولادة الأولاد'), 'same' => $T('Déjà à ce montant', 'على هذا المبلغ أصلاً'), 'off' => $T('Allocation désactivée dans sa fiche', 'لا يطلع له تعويض (مطفأ بملفّه)'), 'spw' => $T('Conjoint travaille', 'الزوج يعمل'), 'nc' => $T('« Conjoint travaille ? » non confirmé', 'خانة «الزوج/الزوجة يعمل؟» غير مأكّدة'), 'win' => $T('La période écrite dans sa fiche ne couvre pas cette date', 'مدّة التعويض المكتوبة بملفّه لا تغطّي هذا التاريخ'), 'imp' => $T('Allocation déjà stockée sans montant dans sa fiche — écrire d’abord le montant dans sa fiche', 'له تعويض مخزَّن بلا مبلغ بملفّه — يُكتب المبلغ بملفّه أوّلاً')];
            ?>
            <div class="lh-prev">
                <?= $lhRetroNote($lhRetro, $fEng) ?><?= $lhDayNote((string)($lhFa['from_d'] ?? ''), (string)$lhFa['from']) ?>
                <div class="lh-sum" id="lhFaWho"><?= $T('Pour : ', 'لمَن: ') ?><b><?= e(lawsHubCatsLabel((array)$lhFa['cats'], $lhAr ? 'ar' : 'fr')) ?></b></div>
                <div class="lh-sum"><?= $fEmps ?> <?= $T('employé(s) concerné(s) dans toutes les écoles', 'موظف معنيّ بكل المدارس') ?> · <?= $T('Coût en plus par mois : ', 'الكلفة الزايدة بالشهر: ') ?><span dir="ltr"><?= ($fCost >= 0 ? '+' : '') . formatLBP($fCost) ?></span></div>
                <?php if ($fDown): ?><div style="font-weight:700;color:#b91c1c;margin-bottom:8px"><?= count($fDown) ?> <?= $T('ont aujourd’hui plus que la nouvelle loi : ils ne sont pas cochés (leur allocation ne baisse pas). Cochez-les seulement si vous le voulez.', 'عندهم اليوم أكتر من القانون الجديد: مش مختارين (تعويضهم ما بينقص). علّمهم بإيدك بس إذا بدّك.') ?></div><?php endif; ?>
                <?php if ($fOpt): ?><div style="font-weight:700;color:#0f766e;margin-bottom:8px"><?= count($fOpt) ?> <?= $T('contractuel(s) sans allocation aujourd’hui : non cochés. Cochez seulement ceux qui y ont droit.', 'متعاقد ما بيقبض تعويض اليوم: مش مختارين. علّم بس اللي بيطلعلو.') ?></div><?php endif; ?>
                <?php if (!$fOk): ?><div style="font-weight:700;color:#b91c1c"><?= $T('Aucun dossier n’est complet aujourd’hui. « Confirmer » enregistre la loi : elle s’appliquera toute seule à chacun dès que sa fiche sera complétée.', 'ما في ملفّ جاهز اليوم. «تأكيد الحفظ» بيسجّل القانون، وبيطبَّق لحاله لكل واحد أوّل ما يكتمل ملفّه.') ?></div><?php endif; ?>
                <form method="POST" class="no-quicksave">
                    <?= csrfField() ?><input type="hidden" name="action" value="law_fa_apply" id="lhFaAct">
                    <?php if ($fOk): ?>
                    <div class="lh-scroll"><table>
                        <thead><tr><th><input type="checkbox" id="lhChkAll" checked></th><th><?= biFA('Nom', 'الاسم') ?></th><th><?= biFA('École', 'المدرسة') ?></th><th><?= biFA('Catégorie', 'الفئة') ?></th><th><?= biFA('Pour', 'عن') ?></th><th><?= biFA('Avant', 'كان') ?></th><th><?= biFA('Après', 'صار') ?></th></tr></thead>
                        <tbody>
                        <?php foreach ($fOk as $k => $p): ?>
                            <?php $dn = isset($fDown[$k]); ?><tr<?= $dn ? ' class="lh-down"' : '' ?>><td><input type="checkbox" class="lh-k" name="dk[]" value="<?= e($k) ?>"<?= ($dn || isset($fOpt[$k])) ? '' : ' checked' ?>></td>
                                <td><?= e($lhAr ? $p['name'] : ($p['name_fr'] ?: $p['name'])) ?></td><td><?= e($p['school']) ?></td><td><?= e($fType[$p['type']] ?? $p['type']) ?></td>
                                <td><?= e($fKind[$p['kind']]) ?><?= $p['kind'] === 'children' ? ' × ' . (int)$p['n'] : '' ?><?php if ($p['kind'] === 'children' && !empty($p['kc'])): $kcT = []; if ($p['kc']['no_dob'] > 0) $kcT[] = $p['kc']['no_dob'] . ' ' . $T('sans date de naissance', 'بلا تاريخ ولادة'); if ($p['kc']['need'] > 0) $kcT[] = $p['kc']['need'] . ' ' . $T('+18 sans papier de l’année', 'فوق 18 بلا ورقة السنة'); if ($p['kc']['over'] > 0) $kcT[] = $p['kc']['over'] . ' ' . $T('25 ans et plus', '25 وما فوق'); if ($kcT): ?> <small style="color:#b45309">(<?= e(implode(' · ', $kcT)) ?>)</small><?php endif; endif; ?></td>
                                <td class="n"><?= formatLBP($p['old']) ?></td><td class="n <?= $dn ? 'down' : 'up' ?>"><?= formatLBP($p['new']) ?></td></tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table></div>
                    <?php endif; ?>
                    <?php if ($fNd): ?>
                    <div id="lhFaNd" style="margin-top:10px;padding:10px 12px;border:1px solid #cbd5e1;border-radius:10px;background:#f8fafc">
                        <div style="font-weight:700;color:var(--primary)"><i class="fas fa-cake-candles"></i> <?= count($fNd) ?> <?= $T('sans dates de naissance des enfants — pas d’allocation enfant par la loi tant que les dates ne sont pas dans leur fiche (page « Décisions d’abattement »). Dès qu’elles y sont, la loi s’applique toute seule.', 'ناقص تاريخ ولادة الأولاد — ما بيطلع لهم تعويض الولد بالقانون لحدّ ما تنكتب التواريخ بملفّهم (صفحة «قرارات التنزيل»). أوّل ما تنكتب، القانون بيطبَّق لحاله.') ?> <a class="btn btn-primary btn-sm" href="<?= BASE_URL ?>pages/tax_suggestions.php"><i class="fas fa-children"></i> <?= biFA('Ouvrir', 'افتح الصفحة') ?></a></div>
                        <div class="lh-scroll" style="max-height:220px;margin-top:6px"><ul style="margin:0"><?php foreach ($fNd as $p): ?><li><?= e($lhAr ? $p['name'] : ($p['name_fr'] ?: $p['name'])) ?> (<?= e($p['school']) ?>)<?= $p['old'] > 0 ? ' — ' . $T('garde ', 'بيضلّ على ') . formatLBP($p['old']) : '' ?></li><?php endforeach; ?></ul></div>
                    </div>
                    <?php endif; ?>
                    <?php if ($fNc): ?>
                    <div id="lhFaNc" style="margin-top:10px;padding:10px 12px;border:1px solid #cbd5e1;border-radius:10px;background:#f8fafc">
                        <div style="font-weight:700;color:var(--primary)"><i class="fas fa-user-check"></i> <?= count($fNc) ?> <?= $T('à confirmer : « Conjoint travaille ? » — pas d’allocation épouse tant que la case n’est pas confirmée dans leur fiche. Dès la confirmation, la loi s’applique toute seule.', 'بدّهم تأكيد: «الزوج/الزوجة يعمل؟» — ما بيطلع لهم تعويض زوجة لحدّ ما تتأكّد الخانة بملفّهم. أوّل ما تتأكّد، القانون بيطبَّق لحاله.') ?></div>
                        <div class="lh-scroll" style="max-height:220px;margin-top:6px"><ul style="margin:0"><?php foreach ($fNc as $p): ?><li><?= e($lhAr ? $p['name'] : ($p['name_fr'] ?: $p['name'])) ?> (<?= e($p['school']) ?>)</li><?php endforeach; ?></ul></div>
                    </div>
                    <?php endif; ?>
                    <?php if ($fNo || $fLock): ?>
                    <details style="margin-top:8px"><summary style="cursor:pointer;font-weight:700"><?= count($fNo) + count($fLock) ?> <?= biFA('non concerné(s) — voir pourquoi', 'لا يشملهم القرار — شوف ليش') ?></summary>
                        <ul style="margin:6px 0 0"><?php foreach ($fNo as $p): ?><li><?= e($lhAr ? $p['name'] : ($p['name_fr'] ?: $p['name'])) ?> (<?= e($p['school']) ?>) — <?= e($fKind[$p['kind']]) ?> : <?= e($fSkip[$p['skip']] ?? $p['skip']) ?></li><?php endforeach; ?>
                        <?php foreach ($fLock as $p): ?><li><?= e($lhAr ? $p['name'] : ($p['name_fr'] ?: $p['name'])) ?> (<?= e($p['school']) ?>) — <?= $T('année verrouillée', 'السنة مقفلة') ?></li><?php endforeach; ?></ul>
                    </details>
                    <?php endif; ?>
                    <div class="lh-btns">
                        <button type="submit" class="btn btn-success"><i class="fas fa-check"></i> <?= biFA('Confirmer l’enregistrement', 'تأكيد الحفظ') ?></button>
                        <button type="submit" class="btn btn-secondary" onclick="document.getElementById('lhFaAct').value='law_cancel'"><i class="fas fa-xmark"></i> <?= biFA('Annuler', 'إلغاء') ?></button>
                    </div>
                </form>
            </div>
            <?php endif; ?>
        </div>
        <?php endif; ?>
        </div>

        <?php
        $lhHist = [];
        foreach (lawsHubChanges($db) as $c) { $nj = json_decode((string)$c['new_json'], true) ?: []; $lhHist[] = ['at' => (string)$c['created_at'], 'what' => $T('Transport journalier', 'النقل اليومي'), 'val' => formatLBP($nj['amount'] ?? 0), 'from' => (string)(($c['apply_from'] ?? '') ?: $c['from_month']), 'retro' => (string)($c['apply_from'] ?? '') !== '' && (string)$c['apply_from'] < (string)$c['from_month'], 'who' => lawsHubCatsLabel((array)($nj['cats'] ?? []) ?: array_keys(lawsHubCats()), $lang), 'by' => (string)$c['created_by'], 'undone' => !empty($c['undone_at']), 'act' => 'law_tr_undo', 'fld' => 'chg_id', 'id' => (int)$c['id']]; }
        foreach (familyAllowanceDecisionsList($db, 20) as $d) { $v = []; if ($d['child_lbp'] !== null) $v[] = formatLBP($d['child_lbp']) . ' ' . $T('par enfant', 'للولد'); if ($d['spouse_lbp'] !== null) $v[] = formatLBP($d['spouse_lbp']) . ' ' . $T('épouse', 'للزوجة');
            $lhHist[] = ['at' => (string)$d['created_at'], 'what' => $T('Allocations familiales', 'التعويض العائلي'), 'val' => implode(' · ', $v), 'from' => (string)(($d['apply_from'] ?? '') ?: $d['from_month']), 'retro' => (string)($d['apply_from'] ?? '') !== '' && (string)$d['apply_from'] < (string)$d['from_month'], 'who' => lawsHubCatsLabel(array_filter(explode(',', (string)$d['cats'])), $lang) . ' — ' . (string)$d['scope_label'] . ' (' . (int)$d['n_emps'] . ')', 'by' => (string)$d['created_by'], 'undone' => !empty($d['undone_at']), 'act' => 'law_fa_undo', 'fld' => 'dec_id', 'id' => (int)$d['id']]; }
        usort($lhHist, fn($a, $b) => strcmp($b['at'], $a['at']));
        if ($lhHist && $lhLoi === ''): ?>
        <details class="lh-hist no-print" id="lhHist"<?= (count(array_filter($lhHist, fn($h) => !$h['undone'])) ? ' open' : '') ?>>
            <summary><?= $T('Lois appliquées d’ici', 'القوانين المعتمدة من هنا') ?> (<?= count($lhHist) ?>)</summary>
            <table><thead><tr><th><?= biFA('Loi', 'القانون') ?></th><th><?= biFA('Valeur', 'القيمة') ?></th><th><?= biFA('Depuis', 'من تاريخ') ?></th><th><?= biFA('Pour qui', 'لمَن') ?></th><th><?= biFA('Saisi le', 'انكتب بتاريخ') ?></th><th></th></tr></thead><tbody>
            <?php foreach ($lhHist as $h): ?>
                <tr class="<?= $h['undone'] ? 'undone' : '' ?>"><td><?= e($h['what']) ?></td><td dir="ltr"><?= e($h['val']) ?></td><td><?= e($lhMon($h['from'])) ?><?= !empty($h['retro']) ? ' ⏪' : '' ?></td><td><?= e($h['who']) ?></td><td><?= e(substr($h['at'], 0, 16)) ?> — <?= e($h['by']) ?></td>
                    <td><?= $h['undone'] ? $T('supprimée', 'انحذف') : $T('en vigueur', 'معتمَد') ?></td></tr>
            <?php endforeach; ?>
            </tbody></table>
        </details>
        <?php endif; ?>
    </div>
</div>
<script>
(function () {
    var card = document.getElementById('lhCard'); if (!card) return;
    card.querySelectorAll('input.lh-amt').forEach(function (i) {
        i.addEventListener('input', function () { var d = i.value.replace(/[^\d]/g, ''); i.value = d ? Number(d).toLocaleString('en-US') : ''; });
    });
    var all = document.getElementById('lhChkAll');
    if (all) all.addEventListener('change', function () { card.querySelectorAll('input.lh-k').forEach(function (c) { if (!c.closest('tr.lh-down')) c.checked = all.checked; }); });
})();
</script>

<?php if ($lhLoi === ''): /* الأركان الثلاثة: على لائحة كل القوانين فقط */ ?>
<?php /* ========== ١) الضمان الاجتماعي ========== */ ?>
<div class="card">
    <div class="card-header"><h3>
        <span dir="ltr"><i class="fas fa-shield-alt"></i> 1) Sécurité sociale (CNSS)</span>
        <div style="font-size:0.85em;font-weight:600;opacity:0.9">١) الضمان الاجتماعي — مستقل لحاله</div>
    </h3></div>
    <div class="card-body">
        <h4 style="color:var(--primary)">النسب المئوية / Taux</h4>
        <?php slRates($ratesByKey, ['cnss_employee_rate', 'cnss_employer_rate', 'family_compensation_rate', 'end_of_service_rate', 'minimum_wage_lbp']); ?>
        <h4 style="color:var(--primary);margin-top:14px">الحدود القصوى والدنيا لكل فرع / Plafonds &amp; minimums</h4>
        <?php slLimits($limitsByBranch, ['maladie_maternite', 'allocations_familiales', 'fin_de_service']); ?>
        <div class="no-print" style="display:flex;gap:8px;flex-wrap:wrap;margin-top:8px">
            <a class="btn btn-primary btn-sm" href="<?= BASE_URL ?>pages/rates_history.php"><i class="fas fa-percent"></i> إضافة/تعديل النسب / Taux</a>
            <a class="btn btn-primary btn-sm" href="<?= BASE_URL ?>pages/social_security.php"><i class="fas fa-sliders"></i> إضافة/تعديل الحدود / Limites</a>
        </div>
    </div>
</div>

<?php /* ========== ٢) صندوق التعويضات ========== */ ?>
<div class="card">
    <div class="card-header"><h3>
        <span dir="ltr"><i class="fas fa-building-columns"></i> 2) Caisse d'indemnités</span>
        <div style="font-size:0.85em;font-weight:600;opacity:0.9">٢) صندوق التعويضات (الهيئة التعليمية) — مستقل لحاله</div>
    </h3></div>
    <div class="card-body">
        <h4 style="color:var(--primary)">النسب المئوية / Taux</h4>
        <?php slRates($ratesByKey, ['eoc_employee_rate', 'eoc_employer_rate']); ?>
        <h4 style="color:var(--primary);margin-top:14px">الحدود القصوى والدنيا / Plafonds &amp; minimums</h4>
        <?php slLimits($limitsByBranch, ['eoc']); ?>
        <div class="no-print" style="display:flex;gap:8px;flex-wrap:wrap;margin-top:8px">
            <a class="btn btn-primary btn-sm" href="<?= BASE_URL ?>pages/rates_history.php"><i class="fas fa-percent"></i> إضافة/تعديل النسب / Taux</a>
            <a class="btn btn-primary btn-sm" href="<?= BASE_URL ?>pages/social_security.php"><i class="fas fa-sliders"></i> إضافة/تعديل الحدود / Limites</a>
        </div>
    </div>
</div>

<?php /* ========== ٣) ضريبة الدخل ========== */ ?>
<div class="card">
    <div class="card-header"><h3>
        <span dir="ltr"><i class="fas fa-file-invoice-dollar"></i> 3) Impôt sur le revenu</span>
        <div style="font-size:0.85em;font-weight:600;opacity:0.9">٣) ضريبة الدخل (الباب الثاني — الرواتب والأجور) — مستقلة لحالها</div>
    </h3></div>
    <div class="card-body">
        <h4 style="color:var(--primary)">الشطور المؤرّخة / Tranches datées</h4>
        <?php if (!$taxSets): ?>
            <p class="text-muted">لا شطور مدخلة بعد</p>
        <?php else: $first = true; foreach ($taxSets as $period => $set): [$pf, $pt] = explode('|', $period); ?>
            <div style="margin-bottom:10px;<?= $first ? '' : 'opacity:.75' ?>">
                <div style="font-weight:700;margin-bottom:4px"><?= $first ? '📌 السارية: ' : '↳ سابقاً: ' ?><?= $fmtPeriod($pf, $pt) ?></div>
                <table class="table" style="max-width:720px"><thead><tr><th>#</th><th>الشطر السنوي / Tranche annuelle</th><th>النسبة / Taux</th></tr></thead><tbody>
                <?php foreach ($set as $b): ?>
                    <tr><td><?= (int)$b['bracket_number'] ?></td>
                        <td class="num"><?= formatLBP($b['annual_from']) ?> ← <?= $b['annual_to'] !== null ? formatLBP($b['annual_to']) : 'وما فوق / et plus' ?></td>
                        <td><?= $fmtPct($b['rate_percent']) ?></td></tr>
                <?php endforeach; ?>
                </tbody></table>
            </div>
        <?php $first = false; endforeach; endif; ?>
        <div class="no-print" style="display:flex;gap:8px;flex-wrap:wrap;margin-top:8px">
            <a class="btn btn-primary btn-sm" href="<?= BASE_URL ?>pages/tax_brackets.php"><i class="fas fa-layer-group"></i> إضافة/تعديل الشطور / Tranches</a>
        </div>
        <div class="alert alert-info" style="margin-top:10px;font-size:13px">
            ℹ️ التنزيلات العائلية (الشخصي/الزوج/الأولاد) قيمها القانونية مطبّقة تلقائياً بالمعادلة حسب تاريخ كل شهر،
            وقرارات كل موظف (نعم/كلا) من صفحة «اقتراحات إخراج القيد» وملف الموظف.
        </div>
    </div>
</div>

<?php endif; ?>
<?php include __DIR__ . '/../includes/footer.php'; ?>

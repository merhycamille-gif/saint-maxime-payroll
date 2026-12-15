<?php


/**
 * 🏛️ القوانين بمكان واحد (12/12/2026 — بكلماته: «كل شي بقانون لازم ينكتب مرة وحدة بمكان واحد ومن هونيك ورايح بيطبق على كل واحد
 * بيتبع اي قانون» + «ما تنسى الفئة او الفئات اللي بيطبق عليها القانون وتاريخو» + «محل اقدر ارفعلك صفحة القوانين وانت طبقها اذا ما بدي
 * اكتبها» + «اهم شي ما تخرب رواتب الموظفين» + «بدي يكون بدون تعقيد»).
 *
 * هذا الملفّ **لا يحسب راتباً**: يجمع العرض، ويكتب القانون الجديد عبر المصدر الواحد الموجود لكل قانون:
 *   النقل اليومي  ⇒ transportRatesSave / transportResyncMonths (rate_history: transport_daily_lbp — الشهر المدفوع والسنة المقفلة لا يُمسّان)
 *   التعويض العائلي ⇒ familyAllowanceDecisionPlan / Apply / Undo (سطر «تغيير شهري» عند كل معنيّ؛ القديم يبقى)
 *   الباقي (شطور، ضمان، صندوق، سلسلة، شهادات) ⇒ صفحته المؤرّخة الموجودة (رابط).
 * الورقة المرفوعة تُقرأ فقط (lawsHubRead) وتعبّئ خانات «قانون جديد» — لا شيء يُكتب قبل «اعتماد».
 */
require_once __DIR__ . '/tax_law_reader.php';

function lawsHubEnsure(): void {
    static $done = false; if ($done) return; $done = true;
    try {
        $db = getDB();
        $db->exec("CREATE TABLE IF NOT EXISTS law_papers (
            id INT AUTO_INCREMENT PRIMARY KEY,
            file VARCHAR(255) NOT NULL,
            orig_name VARCHAR(255) NULL,
            status VARCHAR(12) NOT NULL DEFAULT 'lu',
            lecture MEDIUMTEXT NULL,
            created_by VARCHAR(100) NULL,
            created_at DATETIME NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $db->exec("CREATE TABLE IF NOT EXISTS law_changes (
            id INT AUTO_INCREMENT PRIMARY KEY,
            kind VARCHAR(30) NOT NULL,
            from_month DATE NOT NULL,
            new_json MEDIUMTEXT NULL,
            prev_json MEDIUMTEXT NULL,
            paper_id INT NULL,
            created_by VARCHAR(100) NULL,
            created_at DATETIME NULL,
            undone_at DATETIME NULL,
            undone_by VARCHAR(100) NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        if (!msaHasCol($db, 'law_changes', 'apply_from')) $db->exec("ALTER TABLE law_changes ADD COLUMN apply_from DATE NULL COMMENT 'تاريخ التطبيق — قبل from_month = مفعول رجعي', ADD COLUMN issued_on DATE NULL COMMENT 'تاريخ الصدور'");
        if (!msaHasCol($db, 'law_changes', 'law_date')) $db->exec("ALTER TABLE law_changes ADD COLUMN law_date DATE NULL COMMENT 'تاريخ التطبيق كما كُتب (يوم/شهر/سنة)'");
    } catch (Throwable $e) {}
}

/** الفئات الثلاث (نفس مفاتيح قرار التعويض العائلي) */
function lawsHubCats(): array {
    return ['employe' => ['Employés', 'الموظفون'], 'titulaire' => ['Titulaires', 'الملاك'], 'contractuel' => ['Contractuels', 'المتعاقدون']];
}
/**
 * ⚖️ 15/12/2026 «بدك تفصل قانون العمل عن قانون المعلمين… دايما فئة قانون العمل اللي هي للموظفين لحالها سطر وقانون المعلمين لحالها سطر
 * لان اوقات كتير بتكون القوانين مختلفة» + «وبكل القوانين»: القانونان اللذان يُكتب لهما كل قانون — قانون العمل = الموظفون، قانون المعلمين = الملاك + المتعاقدون.
 * التخزين كما كان (فئات): لا جدول جديد ولا مسار حساب جديد.
 */
function lawsHubRegimes(): array {
    return ['travail' => ['fr' => 'Code du travail (employés)', 'ar' => 'قانون العمل (الموظفون)', 'cats' => ['employe']],
            'enseignants' => ['fr' => 'Loi des enseignants (titulaires + contractuels)', 'ar' => 'قانون المعلمين (ملاك + متعاقد)', 'cats' => ['titulaire', 'contractuel']]];
}
/** فئات القانون المختار ('' أو غير معروف = []) */
function lawsHubRegimeCats(string $reg): array { return lawsHubRegimes()[$reg]['cats'] ?? []; }
/** القانون الذي تطابقه هذه الفئات بالضبط ('' = الكلّ أو خليط قديم) */
function lawsHubRegimeOf(array $cats): string {
    $cats = array_values(array_intersect(array_keys(lawsHubCats()), $cats)); sort($cats);
    foreach (lawsHubRegimes() as $k => $r) { $c = $r['cats']; sort($c); if ($c === $cats) return $k; }
    return '';
}
/** هل سطر بهذه الفئات يسري على هذا القانون؟ ([] = الكلّ) */
function lawsHubCoversRegime(array $cats, string $reg): bool { return !$cats || (bool)array_intersect($cats, lawsHubRegimeCats($reg)); }
/** تاريخ قانون كما يُكتب (يوم/شهر/سنة — 15/12/2026 «دايما حط يوم شهر سنة مش شهر لحالو»): يقبل YYYY-MM-DD أو YYYY-MM القديمة؛ يرجع تاريخاً كاملاً أو '' */
function lawsHubDate(string $v): string {
    $v = trim($v);
    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $v, $m) && checkdate((int)$m[2], (int)$m[3], (int)$m[1]) && (int)$m[1] >= 1990 && (int)$m[1] <= 2100) return $v;
    if (preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $v)) return $v . '-01';
    return '';
}
/** الشهر الذي يدخل منه القانون الراتب: تاريخ بأوّل الشهر = شهره؛ بعد أوّل الشهر = الشهر التالي (نفس قاعدة النِّسَب والسقوف والشطور: الساري بأوّل الشهر). */
function lawsHubDateYm(string $date): string {
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m)) return '';
    $y = (int)$m[1]; $mo = (int)$m[2];
    if ((int)$m[3] > 1) { if (++$mo > 12) { $mo = 1; $y++; } }
    return sprintf('%04d-%02d', $y, $mo);
}
function lawsHubDmy(?string $d): string { $d = (string)$d; return preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $d, $m) ? $m[3] . '/' . $m[2] . '/' . $m[1] : (preg_match('/^(\d{4})-(\d{2})$/', $d, $m) ? '01/' . $m[2] . '/' . $m[1] : '—'); }
function lawsHubCatsLabel(array $cats, string $lang): string {
    $all = lawsHubCats(); $cats = array_values(array_intersect(array_keys($all), $cats));
    if (!$cats) return '—';
    if (count($cats) === count($all)) return $lang === 'ar' ? 'الكلّ' : 'Tous';
    if (($rg = lawsHubRegimeOf($cats)) !== '') return lawsHubRegimes()[$rg][$lang === 'ar' ? 'ar' : 'fr'];
    return implode($lang === 'ar' ? ' + ' : ' + ', array_map(fn($c) => $all[$c][$lang === 'ar' ? 1 : 0], $cats));
}

/** النقل اليومي العامّ (كل المدارس) الساري اليوم + منذ متى (آخر سطر عامّ ≤ هذا الشهر؛ بلا سطر = القيمة الأساسية). */
function lawsHubTransportNow(PDO $db): array {
    $m = (int)date('n'); $y = (int)date('Y');
    $val = transportDailyLawForMonth($m, $y, true, 0); $since = null; $next = null;
    try {
        $q = $db->prepare("SELECT effective_from FROM rate_history WHERE param_key = 'transport_daily_lbp' AND effective_from <= ? ORDER BY effective_from DESC, id DESC LIMIT 1");
        $q->execute([sprintf('%04d-%02d-01', $y, $m)]); $since = $q->fetchColumn() ?: null;
        $q = $db->prepare("SELECT effective_from, value FROM rate_history WHERE param_key = 'transport_daily_lbp' AND effective_from > ? ORDER BY effective_from, id LIMIT 1");
        $q->execute([sprintf('%04d-%02d-01', $y, $m)]); $next = $q->fetch(PDO::FETCH_ASSOC) ?: null;
        $nSch = (int)$db->query("SELECT COUNT(DISTINCT param_key) FROM rate_history WHERE param_key LIKE 'transport\\_daily\\_lbp:S%'")->fetchColumn();
    } catch (Throwable $e) { $nSch = 0; }
    $byCat = []; foreach (array_keys(lawsHubCats()) as $ck) $byCat[$ck] = transportDailyLawForCat($m, $y, 0, $ck);   // 👥 قيمة كل فئة اليوم (تختلف فقط إن جاء قانون لفئة)
    return ['value' => (float)$val, 'since' => $since, 'next' => $next, 'schools_own' => $nSch, 'by_cat' => $byCat];
}

/** معاينة قانون نقل جديد (قراءة فقط): القيمة قبل/بعد لكل شهر من شهر البداية حتى آخر سنة فيها رواتب مخزَّنة. */
function lawsHubTransportPlan(PDO $db, string $fromYm, float $amount, array $cats = []): array {
    if (!preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $fromYm, $m) || $amount <= 0) return [];
    $y = (int)$m[1]; $mo = (int)$m[2]; $key = $y * 100 + $mo;
    $sy = schoolYearOfMonth($y, $mo); $yms = schoolYearYms($sy);
    $cats = lawsHubTransportCats($cats);                       // [] = الكلّ (القانون العامّ)؛ وإلا الفئات التي جاء لها القانون
    $later = [];
    try {
        $keys = ['transport_daily_lbp']; foreach ($cats as $ck) $keys[] = 'transport_daily_lbp:C' . $ck;
        $q = $db->prepare("SELECT DATE_FORMAT(effective_from, '%Y%m') ym, value FROM rate_history WHERE param_key IN (" . implode(',', array_fill(0, count($keys), '?')) . ") AND effective_from > ? ORDER BY effective_from");
        $q->execute(array_merge($keys, [sprintf('%04d-%02d-01', $y, $mo)])); foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $r) $later[(int)$r['ym']] = (float)$r['value'];
    } catch (Throwable $e) {}
    $until = $later ? min(array_keys($later)) : null;          // القانون الجديد يسري حتى أوّل قيمة مكتوبة بعده
    $months = [];
    foreach ($yms as $ym) {
        if ($ym < $key) continue;
        if ($until !== null && $ym >= $until) break;
        $olds = []; foreach (($cats ?: array_keys(lawsHubCats())) as $ck) $olds[$ck] = transportDailyLawForCat($ym % 100, intdiv($ym, 100), 0, $ck);
        $months[] = ['ym' => $ym, 'old' => $cats ? reset($olds) : transportDailyLawForMonth($ym % 100, intdiv($ym, 100), false, 0), 'olds' => $olds, 'new' => round($amount)];
    }
    return ['from' => $fromYm, 'sy' => $sy, 'amount' => round($amount), 'months' => $months, 'until' => $until, 'cats' => $cats];
}
/** فئات قانون نقل: مفاتيح صالحة فقط؛ الثلاث كلّها أو لا شيء ⇒ [] = «الكلّ» (القانون العامّ، كما كان دائماً). */
function lawsHubTransportCats(array $cats): array {
    $all = array_keys(lawsHubCats()); $cats = array_values(array_intersect($all, array_map('strval', $cats)));
    return (!$cats || count($cats) === count($all)) ? [] : $cats;
}

/** أشهر السنين الدراسية **التالية** لسنة القانون التي فيها رواتب مخزَّنة (قيمتها ترث القانون الجديد ⇒ يلزم إعادة نقلها أيضاً). */
function lawsHubLaterYms(PDO $db, string $sy): array {
    $yms = [];
    try { $q = $db->prepare("SELECT DISTINCT school_year FROM monthly_salaries WHERE school_year > ? ORDER BY school_year"); $q->execute([$sy]);
          foreach ($q->fetchAll(PDO::FETCH_COLUMN) as $y) if (preg_match('/^\d{4}-\d{4}$/', (string)$y)) foreach (schoolYearYms((string)$y) as $ym) $yms[] = $ym; } catch (Throwable $e) {}
    return $yms;
}
/** يحفظ قيم سنة عبر transportRatesSave ثمّ يعيد نقل أشهر السنين التالية التي تغيّرت قيمتها (نفس transportResyncMonths: غير المدفوع فقط). */
function lawsHubTransportSave(PDO $db, string $sy, array $vals, string $cat = ''): array {
    $later = lawsHubLaterYms($db, $sy); $before = [];
    foreach ($later as $ym) $before[$ym] = transportDailyLawForCat($ym % 100, intdiv($ym, 100), 0, $cat);
    $res = $cat !== '' ? transportCatRatesSave($db, $sy, $vals, $cat) : transportRatesSave($db, $sy, $vals, 0);
    $chg = []; foreach ($later as $ym) if (abs(transportDailyLawForCat($ym % 100, intdiv($ym, 100), 0, $cat) - $before[$ym]) > 0.001) $chg[] = $ym;
    if ($chg) { $r2 = transportResyncMonths($db, $chg, 0); foreach (['changed', 'paid', 'locked'] as $k) $res['res'][$k] = (int)($res['res'][$k] ?? 0) + (int)($r2[$k] ?? 0); }
    return $res;
}

/** اعتماد قانون نقل جديد: يكتب سطر الشهر بالجدول العامّ عبر transportRatesSave (نفس مسار صفحة النظام) ⇒ الأشهر غير المدفوعة فقط تُعاد. */
function lawsHubTransportApply(PDO $db, string $fromYm, float $amount, string $who, ?int $paperId = null, ?string $issuedYm = null, array $cats = [], ?string $lawDate = null): array {
    lawsHubEnsure();
    $applyYm = $fromYm; $fromYm = lawEngineFromYm($fromYm);   // 📅 الأشهر التي مرّت لا تُعاد كتابتها — فرقها بصفحة المفعول الرجعي
    $cats = lawsHubTransportCats($cats);
    $plan = lawsHubTransportPlan($db, $fromYm, $amount, $cats); if (!$plan) return [false, 'قيمة أو شهر غير صالح / Valeur ou mois invalide.'];
    $sy = $plan['sy']; $yms = schoolYearYms($sy); $ymNew = (int)str_replace('-', '', $fromYm);
    $q = $db->prepare("SELECT DATE_FORMAT(effective_from, '%Y%m') ym, value FROM rate_history WHERE param_key = ? AND effective_from BETWEEN ? AND ? ORDER BY effective_from, id");
    $res = ['changed' => [], 'res' => ['changed' => 0, 'paid' => 0, 'locked' => 0, 'people' => 0]]; $prev = []; $prevCat = [];
    foreach (($cats ?: ['']) as $ck) {                          // '' = القانون العامّ (الكلّ) · وإلا سطر لكل فئة جاء لها القانون
        $vals = []; $pv = [];
        $q->execute(['transport_daily_lbp' . ($ck !== '' ? ':C' . $ck : ''), sprintf('%04d-10-01', intdiv($yms[0], 100)), sprintf('%04d-09-30', intdiv($yms[11], 100))]);
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $r) { $vals[(int)$r['ym']] = (float)$r['value']; $pv[(int)$r['ym']] = (float)$r['value']; }
        $vals[$ymNew] = round($amount);
        $r1 = lawsHubTransportSave($db, $sy, $vals, $ck);
        foreach (['changed', 'paid', 'locked', 'people'] as $k) $res['res'][$k] += (int)($r1['res'][$k] ?? 0);
        if ($ck === '') $prev = $pv; else $prevCat[$ck] = $pv;
    }
    $db->prepare("INSERT INTO law_changes (kind, from_month, new_json, prev_json, paper_id, created_by, created_at, apply_from, issued_on, law_date) VALUES ('transport', ?, ?, ?, ?, ?, NOW(), ?, ?, ?)")
       ->execute([$fromYm . '-01', json_encode(['amount' => round($amount), 'sy' => $sy, 'cats' => $cats, 'res' => $res['res'] ?? null]), json_encode(['sy' => $sy, 'vals' => $prev] + ($cats ? ['cat_vals' => $prevCat] : [])), $paperId, $who,
                  $applyYm . '-01', lawsHubDate((string)$issuedYm) ?: null, lawsHubDate((string)$lawDate) ?: null]);
    return [true, $res];
}

/** تراجع عن قانون نقل: يرجّع قيم السنة كما كانت قبله (نفس المسار ⇒ الأشهر غير المدفوعة تعود). */
function lawsHubTransportUndo(PDO $db, int $id, string $who): array {
    lawsHubEnsure();
    $q = $db->prepare("SELECT * FROM law_changes WHERE id = ? AND kind = 'transport' AND undone_at IS NULL"); $q->execute([$id]);
    $row = $q->fetch(PDO::FETCH_ASSOC); if (!$row) return [false, 'القانون غير موجود أو سبق التراجع عنه / Introuvable ou déjà annulé.'];
    $p = json_decode((string)$row['prev_json'], true); if (!is_array($p) || empty($p['sy'])) return [false, 'لا نسخة سابقة / Pas de version précédente.'];
    $later = $db->prepare("SELECT COUNT(*) FROM law_changes WHERE kind = 'transport' AND undone_at IS NULL AND id > ? AND new_json LIKE ?");
    $later->execute([$id, '%"sy":"' . $p['sy'] . '"%']);
    if ((int)$later->fetchColumn() > 0) return [false, 'يوجد قانون نقل أحدث بنفس السنة — تراجع عنه أوّلاً / Annulez d’abord la loi plus récente.'];
    if (!empty($p['cat_vals']) && is_array($p['cat_vals'])) {   // 👥 قانون جاء لفئة/فئات: ترجع سطور كل فئة كما كانت قبله
        $res = ['res' => ['changed' => 0, 'paid' => 0, 'locked' => 0, 'people' => 0]];
        foreach ($p['cat_vals'] as $ck => $cv) { $vals = []; foreach ((array)$cv as $ym => $v) $vals[(int)$ym] = (float)$v;
            $r1 = lawsHubTransportSave($db, (string)$p['sy'], $vals, (string)$ck); foreach (['changed', 'paid', 'locked', 'people'] as $k) $res['res'][$k] += (int)($r1['res'][$k] ?? 0); }
    } else {
    $vals = []; foreach ((array)($p['vals'] ?? []) as $ym => $v) $vals[(int)$ym] = (float)$v;
    $res = lawsHubTransportSave($db, (string)$p['sy'], $vals);
    }
    $db->prepare("UPDATE law_changes SET undone_at = NOW(), undone_by = ? WHERE id = ?")->execute([$who, $id]);
    return [true, $res];
}

/**
 * 👁️ 14/12/2026 «حط معاينة وبتفتح الصفحة وبقلبها يكون في اذا جديد او تعديل او حزف وبعدين حفظ واكيد من الى» — سطور قانون واحد للعرض (قراءة فقط):
 * سطر الأساس ثمّ كل قانون معتمد (غير متراجَع عنه) بترتيب تاريخ التطبيق، ولكلٍّ «من» و«إلى». «إلى» = الشهر قبل القانون التالي الذي يغطّي
 * كل فئاته (وأنواعه)؛ فارغ = «لحدّ قانون جديد» (القاعدة المتّفق عليها: القانون من تاريخ ويبقى حتى قانون جديد).
 */
function lawsHubHistoryTo(array $rows): array {
    $all = array_keys(lawsHubCats()); $n = count($rows);
    foreach ($rows as $i => $r) {
        $mine = $r['cats'] ?: $all;
        for ($j = $i + 1; $j < $n; $j++) {
            $x = $rows[$j]; if ($x['from'] <= $r['from']) continue;
            if (isset($r['kinds']) && array_diff($r['kinds'], $x['kinds'] ?? [])) continue;
            if (!array_diff($mine, $x['cats'] ?: $all)) { $rows[$i]['to'] = date('Y-m', strtotime($x['from'] . '-01 -1 month')); break; }
        }
    }
    return $rows;
}
function lawsHubTransportHistory(PDO $db): array {
    lawsHubEnsure();
    $out = [['id' => 0, 'amount' => (float)transportLawDailyLbp(), 'cats' => [], 'from' => '', 'issued' => '', 'to' => null]];
    try { $rs = $db->query("SELECT * FROM law_changes WHERE kind = 'transport' AND undone_at IS NULL ORDER BY COALESCE(apply_from, from_month), id")->fetchAll(PDO::FETCH_ASSOC); } catch (Throwable $e) { $rs = []; }
    foreach ($rs as $c) { $nj = json_decode((string)$c['new_json'], true) ?: [];
        $out[] = ['id' => (int)$c['id'], 'amount' => (float)($nj['amount'] ?? 0), 'cats' => lawsHubTransportCats((array)($nj['cats'] ?? [])),
                  'from' => substr((string)(($c['apply_from'] ?? '') ?: $c['from_month']), 0, 7), 'issued' => substr((string)($c['issued_on'] ?? ''), 0, 7), 'to' => null,
                  'from_d' => substr((string)((($c['law_date'] ?? '') ?: ($c['apply_from'] ?? '')) ?: $c['from_month']), 0, 10), 'issued_d' => substr((string)($c['issued_on'] ?? ''), 0, 10)]; }
    return lawsHubHistoryTo($out);
}
function lawsHubFamilyHistory(PDO $db): array {
    $out = [['id' => 0, 'child' => null, 'spouse' => null, 'cats' => [], 'kinds' => ['child', 'spouse'], 'from' => '', 'issued' => '', 'n' => 0, 'scope' => '', 'to' => null]];
    $ds = [];
    foreach (familyAllowanceDecisionsList($db, 300) as $d) { if (!empty($d['undone_at'])) continue;
        $k = []; if ($d['child_lbp'] !== null) $k[] = 'child'; if ($d['spouse_lbp'] !== null) $k[] = 'spouse';
        $ds[] = ['id' => (int)$d['id'], 'child' => $d['child_lbp'] !== null ? (int)$d['child_lbp'] : null, 'spouse' => $d['spouse_lbp'] !== null ? (int)$d['spouse_lbp'] : null,
                 'cats' => array_values(array_filter(explode(',', (string)$d['cats']))), 'kinds' => $k, 'from' => substr((string)(($d['apply_from'] ?? '') ?: $d['from_month']), 0, 7),
                 'issued' => substr((string)($d['issued_on'] ?? ''), 0, 7), 'n' => (int)$d['n_emps'], 'scope' => (string)$d['scope_label'], 'to' => null,
                 'from_d' => substr((string)((($d['law_date'] ?? '') ?: ($d['apply_from'] ?? '')) ?: $d['from_month']), 0, 10), 'issued_d' => substr((string)($d['issued_on'] ?? ''), 0, 10)]; }
    usort($ds, fn($x, $y) => [$x['from'], $x['id']] <=> [$y['from'], $y['id']]);
    return lawsHubHistoryTo(array_merge($out, $ds));
}

function lawsHubChanges(PDO $db, int $limit = 20): array {
    lawsHubEnsure();
    try { return $db->query("SELECT * FROM law_changes ORDER BY id DESC LIMIT " . (int)$limit)->fetchAll(PDO::FETCH_ASSOC); } catch (Throwable $e) { return []; }
}

/** آخر قرار تعويض عائلي ساري (غير متراجَع عنه) لكل نوع — للعرض بسطر القانون. */
function lawsHubFamilyNow(PDO $db): array {
    $out = ['child' => null, 'spouse' => null];
    foreach (familyAllowanceDecisionsList($db, 60) as $d) {
        if (!empty($d['undone_at'])) continue;
        if (substr((string)$d['from_month'], 0, 7) > date('Y-m')) continue;
        foreach (['child' => 'child_lbp', 'spouse' => 'spouse_lbp'] as $k => $col)
            if ($out[$k] === null && $d[$col] !== null) $out[$k] = ['value' => (int)$d[$col], 'since' => (string)(($d['apply_from'] ?? '') ?: $d['from_month']), 'cats' => array_filter(explode(',', (string)$d['cats']))];
        if ($out['child'] !== null && $out['spouse'] !== null) break;
    }
    return $out;
}

/** سطور الصفحة: قانون لكل سطر — الاسم، الرقم الساري، من تاريخ، لمَن، ومحلّ تعديله. (عرض فقط) */
function lawsHubRows(PDO $db, string $lang, ?array $taxNow = null): array {
    $ar = ($lang === 'ar'); $T = fn($fr, $a) => $ar ? $a : $fr; $today = date('Y-m-d'); $m = (int)date('n'); $y = (int)date('Y');
    $all = $T('Tous', 'الكلّ'); $rows = [];
    $rate = function (string $k) use ($db, $today) {
        try { $q = $db->prepare("SELECT value, effective_from FROM rate_history WHERE param_key = ? AND effective_from <= ? AND (effective_to IS NULL OR effective_to >= ?) ORDER BY effective_from DESC, id DESC LIMIT 1");
              $q->execute([$k, $today, $today]); return $q->fetch(PDO::FETCH_ASSOC) ?: null; } catch (Throwable $e) { return null; }
    };
    $pct = fn($r) => $r ? nfc((float)$r['value'], 2, true) . '%' : '—';

    $tr = lawsHubTransportNow($db);
    $rows[] = ['key' => 'transport', 'icon' => 'fa-bus', 'name' => 'Indemnité de transport (par jour de présence)' . "\n" . 'تعويض النقل (عن كل يوم حضور)',
        'value' => formatLBP($tr['value']), 'since' => $tr['since'], 'who' => $T('Tous ceux qui ont un transport journalier', 'كلّ مَن له نقل يومي'),
        'note' => implode(' · ', array_map(fn($ck) => lawsHubCats()[$ck][$ar ? 1 : 0] . ': ' . formatLBP($tr['by_cat'][$ck]), array_keys(array_filter($tr['by_cat'], fn($v) => abs($v - $tr['value']) > 0.001))))
                . ((array_filter($tr['by_cat'], fn($v) => abs($v - $tr['value']) > 0.001) && ($tr['next'] || $tr['schools_own'])) ? ' · ' : '')
                . ($tr['next'] ? $T('Puis ', 'ثمّ ') . formatLBP($tr['next']['value']) . $T(' à partir de ', ' ابتداءً من ') . substr((string)$tr['next']['effective_from'], 0, 7) : '')
                . ($tr['schools_own'] ? ($tr['next'] ? ' · ' : '') . $tr['schools_own'] . $T(' école(s) ont une valeur à elles (le chiffre le plus récent s’applique)', ' مدرسة مكتوب لها رقم (الأحدث تاريخاً هو اللي بيمشي)') : ''),
        'form' => 'transport', 'link' => null];

    $fa = lawsHubFamilyNow($db);
    $faVal = []; $faSince = null; $faCats = [];
    foreach (['child' => $T('par enfant', 'للولد'), 'spouse' => $T('épouse', 'للزوجة')] as $k => $lbl)
        if ($fa[$k]) { $faVal[] = formatLBP($fa[$k]['value']) . ' ' . $lbl; $faSince = max((string)$faSince, $fa[$k]['since']); $faCats = array_merge($faCats, $fa[$k]['cats']); }
    $rows[] = ['key' => 'family', 'icon' => 'fa-children', 'name' => 'Allocations familiales (enfant / épouse)' . "\n" . 'التعويض العائلي (الولد / الزوجة)',
        'value' => $faVal ? implode(' · ', $faVal) : $T('Selon la fiche de chaque employé', 'حسب ملفّ كل موظف'), 'since' => $faSince,
        'who' => $faVal ? lawsHubCatsLabel(array_unique($faCats), $lang) : $T('Ceux qui y ont droit', 'مَن يطلع له تعويض'), 'note' => '', 'form' => 'family', 'link' => null];

    $u = familyDeductionUnits($today);
    try { $fdS = $db->prepare("SELECT MAX(effective_from) FROM family_tax_deductions WHERE effective_from <= ?"); $fdS->execute([$today]); $fdS = $fdS->fetchColumn() ?: null; } catch (Throwable $e) { $fdS = null; }
    $rows[] = ['key' => 'deduction', 'icon' => 'fa-people-roof', 'name' => 'Abattement familial (impôt sur le revenu)' . "\n" . 'التنزيل العائلي (ضريبة الدخل)',
        'value' => formatLBP($u['personal']) . ' ' . $T('personnel', 'شخصي') . ' · ' . formatLBP($u['spouse']) . ' ' . $T('épouse', 'للزوجة') . ' · ' . formatLBP($u['child']) . ' ' . $T('par enfant', 'للولد'),
        'since' => $fdS, 'who' => $all, 'note' => $T('par an', 'بالسنة'), 'form' => null, 'link' => 'tax_brackets.php?vue=deduction'];

    $tb = $taxNow;   // الشطور تُقرأ بصفحتها (المصدر الواحد: لا قراءة للجدول هنا) وتُمرَّر جاهزة
    $rows[] = ['key' => 'tax', 'icon' => 'fa-file-invoice-dollar', 'name' => 'Impôt sur le revenu (tranches)' . "\n" . 'ضريبة الدخل (الشطور)',
        'value' => $tb ? (int)$tb['n'] . ' ' . $T('tranches', 'شطور') . ' · ' . nfc((float)$tb['lo'], 2, true) . '% → ' . nfc((float)$tb['hi'], 2, true) . '%' : '—',
        'since' => $tb['effective_from'] ?? null, 'who' => $all, 'note' => '', 'form' => null, 'link' => 'tax_brackets.php?vue=tax'];

    $ce = $rate('cnss_employee_rate'); $cr = $rate('cnss_employer_rate'); $fc = $rate('family_compensation_rate'); $es = $rate('end_of_service_rate');
    $rows[] = ['key' => 'cnss', 'icon' => 'fa-shield-alt', 'name' => 'Sécurité sociale (CNSS)' . "\n" . 'الضمان الاجتماعي',
        'value' => $T('Employé ', 'الموظف ') . $pct($ce) . ' · ' . $T('École ', 'المدرسة ') . $pct($cr) . ' · ' . $T('Alloc. fam. ', 'عائلي ') . $pct($fc) . ' · ' . $T('Fin de service ', 'نهاية خدمة ') . $pct($es),
        'since' => max(array_map(fn($r) => (string)($r['effective_from'] ?? ''), [$ce ?: [], $cr ?: [], $fc ?: [], $es ?: []])) ?: null,
        'who' => $T('Les inscrits à la CNSS', 'المسجَّلون بالضمان'), 'note' => '', 'form' => null, 'link' => 'rates_history.php?vue=cnss'];

    $oe = $rate('eoc_employee_rate'); $or = $rate('eoc_employer_rate');
    $rows[] = ['key' => 'eoc', 'icon' => 'fa-building-columns', 'name' => 'Caisse d’indemnités (enseignants)' . "\n" . 'صندوق التعويضات (المعلّمون)',
        'value' => $T('Enseignant ', 'الأستاذ ') . $pct($oe) . ' · ' . $T('École ', 'المدرسة ') . $pct($or),
        'since' => max((string)($oe['effective_from'] ?? ''), (string)($or['effective_from'] ?? '')) ?: null, 'who' => $T('Titulaires', 'الملاك'), 'note' => '', 'form' => null, 'link' => 'rates_history.php?vue=eoc'];

    $mw = $rate('minimum_wage_lbp');
    $rows[] = ['key' => 'minwage', 'icon' => 'fa-coins', 'name' => 'Salaire minimum' . "\n" . 'الحدّ الأدنى للأجور',
        'value' => $mw ? formatLBP($mw['value']) : '—', 'since' => $mw['effective_from'] ?? null, 'who' => $all, 'note' => '', 'form' => null, 'link' => 'rates_history.php?vue=minwage'];

    try { $sc = $db->prepare("SELECT name_ar, name_fr, effective_from FROM salary_scale_versions WHERE effective_from <= ? ORDER BY effective_from DESC LIMIT 1"); $sc->execute([$today]); $sc = $sc->fetch(PDO::FETCH_ASSOC) ?: null; }
    catch (Throwable $e) { $sc = null; }
    $rows[] = ['key' => 'scale', 'icon' => 'fa-stairs', 'name' => 'Grille des salaires (et grade par diplôme)' . "\n" . 'سلسلة الرواتب (والدرجة حسب الشهادة)',
        'value' => $sc ? (string)($ar ? ($sc['name_ar'] ?: $sc['name_fr']) : ($sc['name_fr'] ?: $sc['name_ar'])) : '—', 'since' => $sc['effective_from'] ?? null,
        'who' => $T('Titulaires', 'الملاك'), 'note' => '', 'form' => null, 'link' => 'salary_scales.php'];

    // ⚖️ 15/12/2026 «فئة قانون العمل لحالها سطر وقانون المعلمين لحالها سطر» + «وبكل القوانين» + «ضريبة الدخل هي ذاتها»: سطور كل قانون (عرض فقط — الأرقام من نفس مصادر الحساب)
    $nowYm = date('Y-m'); $off = fn(string $why) => ['value' => $why, 'since' => null, 'note' => '', 'off' => true];
    $curOf = function (array $hist, string $reg, ?string $field = null) use ($nowYm) { $best = null;
        foreach ($hist as $h) { if ((int)$h['id'] <= 0 || $h['from'] > $nowYm || ($h['to'] !== null && $h['to'] < $nowYm) || !lawsHubCoversRegime((array)$h['cats'], $reg)) continue;
            if ($field !== null && ($h[$field] ?? null) === null) continue;
            if ($best === null || $h['from'] >= $best['from']) $best = $h; }
        return $best; };
    $trH = lawsHubTransportHistory($db); $faH = lawsHubFamilyHistory($db); $ln = [];
    foreach (array_keys(lawsHubRegimes()) as $rg) {
        $cs = lawsHubRegimeCats($rg); $h = $curOf($trH, $rg); $v0 = (float)$tr['by_cat'][$cs[0]]; $nt = [];
        foreach (array_slice($cs, 1) as $ck) if (abs((float)$tr['by_cat'][$ck] - $v0) > 0.001) $nt[] = lawsHubCats()[$ck][$ar ? 1 : 0] . ': ' . formatLBP($tr['by_cat'][$ck]);
        $ln['transport'][$rg] = ['value' => formatLBP($v0) . ' ' . $T('par jour', 'باليوم'), 'since' => ($h ? (($h['from_d'] ?? '') ?: $h['from']) : $tr['since']) ?: $T('Base', 'من الأساس'), 'note' => implode(' · ', $nt)];
        $v = []; $s = '';
        foreach (['child' => $T('par enfant', 'للولد'), 'spouse' => $T('épouse', 'للزوجة')] as $k => $lbl) if ($h = $curOf($faH, $rg, $k)) { $v[] = formatLBP($h[$k]) . ' ' . $lbl; $s = max($s, (string)((($h['from_d'] ?? '') ?: $h['from']))); }
        $ln['family'][$rg] = ['value' => $v ? implode(' · ', $v) : $T('Selon la fiche de chaque employé', 'حسب ملفّ كل موظف'), 'since' => $s ?: null, 'note' => ''];
    }
    $sMax = fn(array $rs) => max(array_map(fn($r) => (string)($r['effective_from'] ?? ''), array_map(fn($r) => $r ?: [], $rs))) ?: null;
    $pv = fn(string $k, string $rg) => nfc((float)getRateAsOfReg($k, $rg, $m, $y, 0), 2, true) . '%';   // ⚖️ المرحلة 3: نسبة كل قانون من مصدر الحساب نفسه
    $ln['cnss'] = ['travail' => ['value' => $T('Maladie-maternité : employé ', 'مرض وأمومة: الموظف ') . $pv('cnss_employee_rate', 'travail') . ' · ' . $T('école ', 'المدرسة ') . $pv('cnss_employer_rate', 'travail') . ' · ' . $T('Allocations familiales ', 'تعويضات عائلية ') . $pct($fc) . ' · ' . $T('Fin de service ', 'نهاية خدمة ') . $pct($es), 'since' => $sMax([$ce, $cr, $fc, $es]), 'note' => $T('3 branches', '3 فروع')],
        'enseignants' => ['value' => $T('Maladie-maternité : enseignant ', 'مرض وأمومة: الأستاذ ') . $pv('cnss_employee_rate', 'enseignants') . ' · ' . $T('école ', 'المدرسة ') . $pv('cnss_employer_rate', 'enseignants'), 'since' => $sMax([$ce, $cr]), 'note' => $T('une seule branche', 'فرع واحد فقط')]];
    $byKey = []; foreach ($rows as $r) $byKey[$r['key']] = $r;
    $ln['eoc'] = ['travail' => $off($T('Ne s’applique pas au Code du travail', 'لا يسري على قانون العمل')), 'enseignants' => ['value' => $byKey['eoc']['value'], 'since' => $byKey['eoc']['since'], 'note' => $T('titulaires', 'للملاك')]];
    $ln['minwage'] = ['travail' => ['value' => $byKey['minwage']['value'], 'since' => $byKey['minwage']['since'], 'note' => ''], 'enseignants' => $off($T('Ne s’applique pas : leurs salaires suivent la grille', 'لا يسري: رواتبهم بالسلسلة'))];
    $ln['scale'] = ['travail' => $off($T('Ne s’applique pas au Code du travail', 'لا يسري على قانون العمل')), 'enseignants' => ['value' => $byKey['scale']['value'], 'since' => $byKey['scale']['since'], 'note' => $T('titulaires', 'للملاك')]];
    foreach ($rows as $i => $r) {
        $L = [];
        if (isset($ln[$r['key']])) foreach (lawsHubRegimes() as $rg => $rd) $L[] = ['reg' => $rg, 'label' => $rd[$ar ? 'ar' : 'fr']] + $ln[$r['key']][$rg] + ['off' => false];
        else $L[] = ['reg' => 'commun', 'label' => $T('Commun : Code du travail + Loi des enseignants', 'مشترك: قانون العمل + قانون المعلمين'), 'value' => $r['value'], 'since' => $r['since'], 'note' => $r['note'], 'off' => false];
        $rows[$i]['lines'] = $L;
    }
    return $rows;
}
/** ⚖️ علبة «الساري اليوم» بسطرَي القانونين لقانون واحد (تُعرض برأس صفحة كل قانون) — HTML جاهز، عرض فقط. */
function lawsHubRegimeBox(PDO $db, string $lang, string $key, ?array $taxNow = null): string {
    $ar = ($lang === 'ar'); $row = null;
    try { foreach (lawsHubRows($db, $lang, $taxNow) as $r) if ($r['key'] === $key) $row = $r; } catch (Throwable $e) { return ''; }
    if (!$row) return '';
    $h = '<table class="lh-reg" id="lhRegBox" style="width:100%;border-collapse:collapse;margin:0 0 10px;border:1px solid #cbd5e1;border-radius:8px"><thead><tr>'
       . '<th style="text-align:start;padding:6px 10px;font-size:12.5px;color:#475569;border-bottom:2px solid #e2e8f0">' . biFA('Quelle loi', 'لأيّ قانون') . '</th>'
       . '<th style="text-align:start;padding:6px 10px;font-size:12.5px;color:#475569;border-bottom:2px solid #e2e8f0">' . biFA('En vigueur aujourd’hui', 'الساري اليوم') . '</th>'
       . '<th style="text-align:start;padding:6px 10px;font-size:12.5px;color:#475569;border-bottom:2px solid #e2e8f0">' . biFA('Depuis', 'من تاريخ') . '</th></tr></thead><tbody>';
    foreach ($row['lines'] as $l) {
        if ($l['value'] === '—' && $l['reg'] === 'commun') $l['value'] = $ar ? 'نفس الأرقام للقانونين' : 'Mêmes chiffres pour les deux lois';
        $h .= '<tr data-reg="' . e($l['reg']) . '"' . (!empty($l['off']) ? ' style="color:#94a3b8"' : '') . '><td style="padding:7px 10px;font-weight:700;border-bottom:1px solid #eef2f7">' . e($l['label']) . '</td>'
            . '<td style="padding:7px 10px;border-bottom:1px solid #eef2f7">' . e($l['value']) . ($l['note'] !== '' ? ' <small style="color:#64748b">(' . e($l['note']) . ')</small>' : '') . '</td>'
            . '<td dir="ltr" style="padding:7px 10px;border-bottom:1px solid #eef2f7;text-align:start">' . e(!empty($l['off']) ? '—' : (preg_match('/^\d{4}-/', (string)$l['since']) ? lawsHubDmy((string)$l['since']) : ((string)$l['since'] ?: '—'))) . '</td></tr>';
    }
    return $h . '</tbody></table>';
}

/**
 * قراءة ورقة قانون (صورة/PDF): أيّ قانون هي + الرقم + تاريخ السريان + الفئات. تُرجع [true, قراءة] أو [false, رسالة].
 * القراءة لا تكتب شيئاً — تعبّئ خانات «قانون جديد» ليراجعها المدير.
 */
function lawsHubRead(string $path): array {
    if (!taxLawReady()) return [false, 'خدمة القراءة غير مفعَّلة — اكتب الأرقام بإيدك / Lecture non activée : saisissez les chiffres.'];
    $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
    $mime = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'pdf' => 'application/pdf'][$ext] ?? '';
    $raw = @file_get_contents($path);
    if ($mime === '' || $raw === false || $raw === '') return [false, 'ملفّ غير صالح / Fichier invalide.'];
    if (strlen($raw) > 20 * 1024 * 1024) return [false, 'الملفّ أكبر من 20 ميغا / Fichier trop volumineux.'];
    $doc = ['type' => $mime === 'application/pdf' ? 'document' : 'image', 'source' => ['type' => 'base64', 'media_type' => $mime, 'data' => base64_encode($raw)]];
    $sys = <<<'TXT'
You read one official Lebanese page (a law, decree, ministerial decision or circular) for the payroll program of a group of private schools. The director uploads the page instead of typing its figures; what you return pre-fills a form that he checks against the page before anything is applied, so a missing value is safe and an invented one is not.

Transcribe only what is printed. Never complete a figure from memory, from earlier laws or by arithmetic; if a figure is missing, illegible or cut off, return 0 for it and say so in "remarques". Copy amounts digit by digit in Lebanese pounds; convert Arabic-Indic digits to Western digits.

What to return:
- type: what the page sets. "transport" = the daily transport allowance (بدل النقل اليومي). "allocations_familiales" = the family allowance paid per child and/or for the spouse (التعويض العائلي / التعويضات العائلية). "bareme_impot" = the income-tax brackets on salaries or the family tax deductions (التنزيل العائلي). "cnss" = social-security rates or ceilings. "caisse_indemnites" = the teachers' indemnity fund rates. "salaire_minimum" = the minimum wage. "grille_salaires" = a salary scale (سلسلة الرتب والرواتب). "autre" = anything else, or a page that sets several of these at once (describe it in "resume").
- date_effet: the date from which the page says its figures apply, as YYYY-MM-DD (first day of the period if only a month or a year is given). Empty string if the page states no effective date; do not substitute the signature or publication date.
- date_parution: the date the page itself was issued — the date printed with its number, its signature, or its publication in the Official Gazette (الجريدة الرسمية) — as YYYY-MM-DD. It is a different thing from date_effet: a page signed in December can apply from October. Empty string if the page prints no such date or the date is incomplete or illegible; when the page prints several (signature and publication), return the signature date and name the other in "remarques".
- transport_jour: the daily transport amount, when type is "transport"; otherwise 0.
- alloc_enfant, alloc_epouse: the monthly family allowance for one child and for the spouse, when type is "allocations_familiales"; 0 for the one the page does not state.
- categories: who the page says it applies to, among "titulaire" (teachers in the permanent cadre — الملاك), "contractuel" (contract teachers — المتعاقدون), "employe" (non-teaching employees — الموظفون / الأجراء). Empty list when the page does not say.
- reference: the law, decree or decision number and its date, in Arabic as printed (empty if none).
- resume: one or two short Arabic sentences saying what the page decides, in plain words for a school director.
- remarques: in Arabic, short and factual: what the director must check by eye (an unclear digit, two possible dates, a condition). Empty when there is nothing to flag.
TXT;
    $num = ['type' => 'integer'];
    $schema = ['type' => 'object', 'additionalProperties' => false,
        'required' => ['type', 'date_effet', 'date_parution', 'transport_jour', 'alloc_enfant', 'alloc_epouse', 'categories', 'reference', 'resume', 'remarques'],
        'properties' => [
            'type' => ['type' => 'string', 'enum' => ['transport', 'allocations_familiales', 'bareme_impot', 'cnss', 'caisse_indemnites', 'salaire_minimum', 'grille_salaires', 'autre']],
            'date_effet' => ['type' => 'string'], 'date_parution' => ['type' => 'string'], 'transport_jour' => $num, 'alloc_enfant' => $num, 'alloc_epouse' => $num,
            'categories' => ['type' => 'array', 'items' => ['type' => 'string', 'enum' => ['titulaire', 'contractuel', 'employe']]],
            'reference' => ['type' => 'string'], 'resume' => ['type' => 'string'], 'remarques' => ['type' => 'string'],
        ]];
    [$ok, $r] = taxLawCall(['model' => 'claude-opus-5-5', 'max_tokens' => 8000, 'system' => $sys,
        'output_config' => ['effort' => 'high', 'format' => ['type' => 'json_schema', 'schema' => $schema]],
        'messages' => [['role' => 'user', 'content' => [$doc, ['type' => 'text', 'text' => 'Read this page.']]]]]);
    if (!$ok) return [false, $r];
    $fail = 'تعذّرت قراءة الورقة — جرّب صورة أوضح أو اكتب الأرقام بإيدك / Lecture impossible.';
    if (in_array($r['stop_reason'] ?? '', ['refusal', 'max_tokens'], true)) return [false, $fail];
    $j = null; foreach ((array)($r['content'] ?? []) as $b) if (($b['type'] ?? '') === 'text') { $j = json_decode((string)$b['text'], true); break; }
    if (!is_array($j) || empty($j['type'])) return [false, $fail];
    return [true, lawsHubNormalize($j)];
}

/** شكل واحد لما يأتي من القراءة. */
function lawsHubNormalize(array $d): array {
    $int = fn($v) => max(0, (int)preg_replace('/[^\d]/', '', (string)$v));
    $date = (string)($d['date_effet'] ?? ''); if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) $date = '';
    /* 📅 14/12/2026 تاريخ الصدور من الورقة نفسها: تاريخ حقيقي غير مستقبلي فقط، وإلا فارغ (يبقى للمدير أن يكتبه) */
    $iss = (string)($d['date_parution'] ?? ''); if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $iss, $mi) || !checkdate((int)$mi[2], (int)$mi[3], (int)$mi[1]) || $iss > date('Y-m-d') || (int)$mi[1] < 1990) $iss = '';
    return ['type' => (string)($d['type'] ?? 'autre'), 'date_effet' => $date, 'date_parution' => $iss, 'transport_jour' => $int($d['transport_jour'] ?? 0),
        'alloc_enfant' => $int($d['alloc_enfant'] ?? 0), 'alloc_epouse' => $int($d['alloc_epouse'] ?? 0),
        'categories' => array_values(array_intersect(array_keys(lawsHubCats()), (array)($d['categories'] ?? []))),
        'reference' => mb_substr((string)($d['reference'] ?? ''), 0, 300), 'resume' => mb_substr((string)($d['resume'] ?? ''), 0, 600), 'remarques' => mb_substr((string)($d['remarques'] ?? ''), 0, 600)];
}

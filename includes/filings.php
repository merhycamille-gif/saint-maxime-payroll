<?php
/**
 * 🧾📎 filings-20261207 «لازم يكون في محل نرفع الوصل والتصريح بالبرنامج حتى وقت بدنا نعمل التسويات السنوية يكونو معنا»
 *   قسم «التصريح والوصل» داخل صفحة ر10 (ضريبة الدخل، فصلي) وصفحتَي تصريح الضمان (شهري/فصلي):
 *   لكل فترة: المتوجّب (يحسبه البرنامج — قراءة فقط) × المصرَّح × المدفوع + تاريخ ورقم الوصل + ملفّا التصريح والوصل.
 *   • الضمان على رقم صاحب العمل لا على المدرسة («المدارس اللي عندها نفس الرقم هودي بيكونو نفس الوصل والتصريح»).
 *   • الدورية: أقلّ من 10 أجراء = فصلي، 10 وما فوق = شهري؛ تغيّر العدد = تنبيه فقط («خلي يطلع التنبيه وانا وقتها بقرر»).
 *   • «ما يخرب البرنامج»: لا جدول جديد ولا تعديل على أي حساب — التخزين صفوف بجدول settings (مفتاح filing|…)، والملفّات بـuploads/filings
 *     (محجوبة عن الرابط المباشر، تُعرض عبر البرنامج بعد الدخول فقط).
 */

/* ───────────── تخزين ───────────── */
function filingsKey(string $kind, string $owner, int $year, string $period): string { return 'filing|' . $kind . '|' . $owner . '|' . $year . '|' . $period; }
function filingsRead(PDO $db, string $key): array {
    try { $st = $db->prepare("SELECT `value` FROM settings WHERE `key` = ?"); $st->execute([$key]); $v = $st->fetchColumn(); $a = ($v === false || $v === null) ? [] : json_decode((string)$v, true); return is_array($a) ? $a : []; }
    catch (Throwable $e) { return []; }
}
function filingsWrite(PDO $db, string $key, array $data): void {
    $db->prepare("INSERT INTO settings (`key`, `value`, `description`) VALUES (?,?,?) ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)")
       ->execute([$key, json_encode($data, JSON_UNESCAPED_UNICODE), 'تصريح ووصل (filings)']);
}
/** 📥 (2026-12-07) ر10 المقدَّمة فعلاً للفصول 1-3 سنة 2026 — مقروءة حرفياً من منصّة وزارة المالية (eservices.finance.gov.lb، وضع العرض) بحضوره، مؤسّسة مؤسّسة.
 *  تُزرع مرّة واحدة (لا تدوس تسجيلاً موجوداً) لتكون «المقدَّم فعلاً» مصدر تسوية الفصل الرابع: ر5 = ر10 (1+2+3+4).
 *  الأعمدة: عدد · 120 مجموع المدفوع · 130 نقل · 150 تنزيلات أخرى · 160 الصافية · 170 التنزيل العائلي · 180 الخاضع · 190 الضريبة · تاريخ التقديم · مطابق للبرنامج بالحرف؟ */
function filingsMofFiled2026(): array {
    return [
        2  => [1 => [29, 5237910000, 719550000, 204991100, 4313368900, 3081075000, 1232293900, 26050000, '2026-04-01', 0],
               2 => [29, 5237910000, 719550000, 204191100, 4314168900, 3081075000, 1233093900, 26070000, '2026-07-01', 0],
               3 => [29, 4644360000, 126000000, 204191100, 4314168900, 3081075000, 1233093900, 26070000, '2026-10-02', 0]],
        3  => [1 => [44, 10706175000, 1134000000, 385881700, 9186293300, 4734480000, 4451813300, 127950000, '2026-04-01', 0],
               2 => [43, 10548175000, 1116000000, 384581700, 9047593300, 4594480000, 4453113300, 127980000, '2026-07-02', 0],
               3 => [44, 9272175000, 81000000, 384581700, 8806593300, 4453980000, 4352613300, 125760000, '2026-10-02', 0]],
        4  => [1 => [184, 51167877000, 4552200000, 2413433200, 44202243800, 20002950000, 24199293800, 770790000, '2026-04-01', 0],
               2 => [184, 51167877000, 4552200000, 2407093200, 44208583800, 20002950000, 24205633800, 770980000, '2026-07-02', 0],
               3 => [182, 46571727000, 54000000, 2407093200, 44110633800, 19785000000, 24325633800, 773860000, '2026-10-02', 0]],
        5  => [1 => [30, 6388020000, 761400000, 271483700, 5355136300, 3228225000, 2126911300, 54240000, '2026-04-01', 0],
               2 => [30, 6388020000, 761400000, 270983700, 5355636300, 3228225000, 2127411300, 54250000, '2026-07-02', 0],
               3 => [30, 5653620000, 27000000, 270983700, 5355636300, 3228225000, 2127411300, 54250000, '2026-10-02', 0]],
        6  => [1 => [31, 6704008000, 694800000, 243677500, 5765530500, 3196369000, 2569161500, 74670000, '2026-04-01', 0],
               2 => [30, 6667008000, 685800000, 242977500, 5738230500, 3168369000, 2569861500, 74700000, '2026-07-02', 0],
               3 => [30, 5915499000, 0, 242977500, 5672521500, 3102660000, 2569861500, 74700000, '2026-10-02', 0]],
        7  => [1 => [22, 6008829000, 567000000, 278655900, 5163173100, 2448300000, 2714873100, 73710000, '2026-04-01', 0],
               2 => [21, 5647494000, 540000000, 258355800, 4849138200, 2335800000, 2513338200, 67450000, '2026-07-02', 0],
               3 => [22, 4960494000, 27000000, 258355800, 4675138200, 2223300000, 2451838200, 66220000, '2026-10-02', 0]],
        11 => [1 => [7, 808500000, 194400000, 0, 614100000, 614100000, 0, 0, '2026-04-01', 1],
               2 => [6, 692100000, 162000000, 0, 530100000, 530100000, 0, 0, '2026-07-02', 1],
               3 => [7, 692100000, 162000000, 0, 530100000, 530100000, 0, 0, '2026-10-02', 0]],
        13 => [1 => [1, 117000000, 27000000, 0, 90000000, 90000000, 0, 0, '2026-04-01', 1],
               2 => [1, 117000000, 27000000, 0, 90000000, 90000000, 0, 0, '2026-07-02', 1],
               3 => [1, 90000000, 0, 0, 90000000, 90000000, 0, 0, '2026-10-02', 1]],
        18 => [1 => [1, 119400000, 32400000, 0, 87000000, 87000000, 0, 0, '2026-04-02', 1],
               2 => [1, 119400000, 32400000, 0, 87000000, 87000000, 0, 0, '2026-07-02', 1],
               3 => [1, 119400000, 32400000, 0, 87000000, 87000000, 0, 0, '2026-10-02', 1]],
    ];
}
/** يزرع المقدَّم أعلاه مرّة واحدة لكل نسخة (علامة filings_mof2026_seeded)؛ الموجود لا يُمسّ */
function filingsSeedMof2026(PDO $db): void {
    static $done = false; if ($done) return; $done = true;
    try {
        $st = $db->prepare("SELECT `value` FROM settings WHERE `key` = 'filings_mof2026_seeded'"); $st->execute();
        if ($st->fetchColumn() !== false) return;
        foreach (filingsMofFiled2026() as $sid => $qs) foreach ($qs as $q => $v) {
            $key = filingsKey('tax', 'S' . $sid, 2026, 'Q' . $q);
            if (filingsRead($db, $key)) continue;
            filingsWrite($db, $key, ['declared' => $v[7], 'lines' => ['cnt' => $v[0], 'paid_tot' => $v[1], 'trans' => $v[2], 'fam' => 0, 'other' => $v[3], 'tb' => $v[4], 'fd' => $v[5], 'net' => $v[6], 'declared' => $v[7]],
                'asis' => $v[9], 'submitted' => $v[8], 'src' => 'mof-platform', 'note' => 'مقروء من منصّة وزارة المالية 07/12/2026', 'by' => 'system', 'at' => date('Y-m-d H:i:s')]);
        }
        $db->prepare("INSERT INTO settings (`key`, `value`, `description`) VALUES ('filings_mof2026_seeded', ?, 'ر10 المقدَّمة 2026 ف1-3 (زرع مرّة واحدة)') ON DUPLICATE KEY UPDATE `value` = `value`")->execute([date('Y-m-d H:i:s')]);
    } catch (Throwable $e) {}
}
/** كل فترات سنة لصاحب (مفتاح الفترة => بيانات) */
function filingsYear(PDO $db, string $kind, string $owner, int $year): array {
    $out = [];
    if ($kind === 'tax' && $year === 2026) filingsSeedMof2026($db);
    try {
        $pre = 'filing|' . $kind . '|' . $owner . '|' . $year . '|';
        $st = $db->prepare("SELECT `key`, `value` FROM settings WHERE `key` LIKE ?"); $st->execute([str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $pre) . '%']);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) { $a = json_decode((string)$r['value'], true); if (is_array($a)) $out[substr((string)$r['key'], strlen($pre))] = $a; }
    } catch (Throwable $e) {}
    return $out;
}
function filingsDir(): string {
    $dir = dirname(__DIR__) . '/uploads/filings';
    if (!is_dir($dir)) @mkdir($dir, 0775, true);
    if (is_dir($dir) && !is_file($dir . '/.htaccess')) @file_put_contents($dir . '/.htaccess', "Require all denied\n");
    return $dir;
}
/** رقم مكتوب (فواصل/أرقام عربية) ⇒ عدد صحيح أو null للفارغ */
function filingsNum($v): ?int {
    $v = strtr(trim((string)$v), ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9']);
    if ($v === '') return null;
    $neg = strpos($v, '-') === 0;
    $d = preg_replace('/[^0-9]/', '', $v);
    if ($d === '') return null;
    return ($neg ? -1 : 1) * (int)$d;
}
function filingsFmt($v): string { return ($v === null || $v === '') ? '' : number_format((float)$v, 0, '.', ','); }

/* ───────────── الصلاحية: مدارس صاحب التصريح كلّها ضمن ما يحقّ للمستخدم ───────────── */
function filingsAllowed(array $schoolIds): bool {
    if (!$schoolIds) return false;
    if (isSuperAdmin()) return true;
    $mine = isViewer() ? array_map('intval', (array)viewerAllowedSchoolIds()) : [(int)($_SESSION['school_id'] ?? 0)];
    foreach ($schoolIds as $id) if (!in_array((int)$id, $mine, true)) return false;
    return true;
}

/* ───────────── أصحاب التصريح ───────────── */
/** ضريبة الدخل: التصريح على المدرسة (رقمها المالي) — أو المجموعة المختارة معاً كما تعرضها الصفحة */
function filingsTaxOwner(array $school): array {
    $ids = !empty($school['_group_ids']) ? array_map('intval', (array)$school['_group_ids']) : [(int)$school['id']];
    sort($ids);
    return ['kind' => 'tax', 'key' => 'S' . implode('-', $ids), 'ids' => $ids,
            'label' => (string)($school['name_ar'] ?: ($school['name_fr'] ?? '')), 'number' => (string)($school['finance_number'] ?? ''), 'names' => (array)($school['_group_names'] ?? [])];
}
/** الضمان: التصريح على رقم صاحب العمل — كل المدارس غير المحذوفة بنفس الرقم (ولو لم تكن مختارة من فوق) */
function filingsCnssOwner(PDO $db, array $school): array {
    $key = cnssEmployerNumberKey($school['nssf_employer_number'] ?? '');
    $ids = []; $names = [];
    if ($key !== '') {
        foreach ($db->query("SELECT id, name_ar, name_fr, nssf_employer_number FROM schools WHERE is_deleted = 0 ORDER BY id")->fetchAll(PDO::FETCH_ASSOC) as $s) {
            if (cnssEmployerNumberKey($s['nssf_employer_number'] ?? '') === $key) { $ids[] = (int)$s['id']; $names[(int)$s['id']] = (string)($s['name_ar'] ?: $s['name_fr']); }
        }
    }
    if (!$ids) { $ids = [(int)$school['id']]; $names = [(int)$school['id'] => (string)($school['name_ar'] ?: ($school['name_fr'] ?? ''))]; $key = ''; }
    $emp = cnssEmployerSchool(['name_ar' => reset($names), 'name_fr' => '', 'nssf_employer_number' => $school['nssf_employer_number'] ?? '']);
    return ['kind' => 'cnss', 'key' => $key !== '' ? $key : ('S' . (int)$school['id']), 'ids' => $ids,
            'label' => count($ids) > 1 ? (string)$emp['name_ar'] : (string)reset($names), 'number' => (string)($school['nssf_employer_number'] ?? ''), 'names' => array_values($names)];
}

/* ───────────── المتوجّب (قراءة فقط من الرواتب المحسوبة) ───────────── */
/** الضمان لكل شهر من سنة ميلادية — نفس استعلامات نموذج 190A (official_forms: cnss_contrib_*) مجمّعةً بالشهر ولمدارس صاحب العمل كلّها.
 *  يعيد [شهر => ['c1' مرض وأمومة, 'c2' نهاية خدمة, 'c3' تعويضات عائلية, 'fp' عائلي مدفوع, 'n' عدد الأجراء]] */
function filingsCnssDue(PDO $db, array $ids, int $year): array {
    $out = []; for ($m = 1; $m <= 12; $m++) $out[$m] = ['c1' => 0, 'c2' => 0, 'c3' => 0, 'fp' => 0, 'n' => 0];
    $in = implode(',', array_map('intval', $ids)); if ($in === '') return $out;
    foreach ([[($year - 1) . '-' . $year, '1,2,3,4,5,6,7,8,9'], [$year . '-' . ($year + 1), '10,11,12']] as [$sy, $months]) {
        [$yf, $yp] = yearEmploymentFilter($sy, 'e.');
        $run = function (string $select, string $where) use ($db, $yf, $yp, $year, $months, $in) {
            $st = $db->prepare("SELECT ms.month m, $select FROM monthly_salaries ms JOIN employees e ON e.id = ms.employee_id
                WHERE $where AND e.is_deleted = 0" . $yf . " AND ms.year = ? AND ms.month IN ($months) AND ms.school_id IN ($in) GROUP BY ms.month");
            $st->execute(array_merge($yp, [$year])); return $st->fetchAll(PDO::FETCH_ASSOC);
        };
        foreach ($run("COUNT(DISTINCT CASE WHEN (ms.cnss_amount_lbp+ms.school_cnss_8_lbp)>0 THEN ms.employee_id END) n, COALESCE(SUM(ms.cnss_amount_lbp + ms.school_cnss_8_lbp),0) c", "e.cnss_subject = 1") as $r) { $out[(int)$r['m']]['c1'] = (int)$r['c']; $out[(int)$r['m']]['n'] = (int)$r['n']; }
        foreach ($run("COALESCE(SUM(ms.school_end_of_service_8_5_lbp),0) c", empTypeAtSql('e.') . " = 'employe'") as $r) $out[(int)$r['m']]['c2'] = (int)$r['c'];
        foreach ($run("COALESCE(SUM(ms.school_family_comp_6_lbp),0) c", empTypeAtSql('e.') . " = 'employe'") as $r) $out[(int)$r['m']]['c3'] = (int)$r['c'];
        foreach ($run("COALESCE(SUM(ms.family_allowance_lbp),0) c", "1 = 1" . cnssFamilyPaidTypeSql('e.')) as $r) $out[(int)$r['m']]['fp'] = (int)$r['c'];
    }
    return $out;
}
/** عدد الأجراء الخاضعين للضمان بآخر شهر محسوب (حتى الشهر الحالي) لصاحب العمل — أساس «أقلّ من 10 = فصلي» */
function filingsCnssHeadcount(PDO $db, array $ids): array {
    $in = implode(',', array_map('intval', $ids)); if ($in === '') return ['n' => 0, 'ym' => ''];
    try {
        $r = $db->query("SELECT ms.year y, ms.month m, COUNT(DISTINCT ms.employee_id) n FROM monthly_salaries ms JOIN employees e ON e.id = ms.employee_id
            WHERE e.is_deleted = 0 AND e.cnss_subject = 1 AND (ms.cnss_amount_lbp + ms.school_cnss_8_lbp) > 0 AND ms.school_id IN ($in)
              AND (ms.year * 100 + ms.month) <= " . (int)date('Ym') . " GROUP BY ms.year, ms.month ORDER BY ms.year DESC, ms.month DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
        return $r ? ['n' => (int)$r['n'], 'ym' => sprintf('%04d-%02d', $r['y'], $r['m'])] : ['n' => 0, 'ym' => ''];
    } catch (Throwable $e) { return ['n' => 0, 'ym' => '']; }
}
/** ضريبة الفصل كما بنموذج ر10 (المصدر نفسه mofQuarterEmpData، بلا فلاتر الفئة) لنطاق الصفحة */
function filingsTaxDue(PDO $db, int $year): array {
    $out = [];
    for ($q = 1; $q <= 4; $q++) { try { $out[$q] = (int)(($q < 4 ? mofQuarterEmpDataRaw($db, $q, $year, '') : mofQuarterEmpData($db, $q, $year, ''))['sum']['tax'] ?? 0); } /* ف1-3 = حساب البرنامج الخام (ليظهر الفرق عن المقدَّم)؛ ف4 = بعد التسوية */ catch (Throwable $e) { $out[$q] = 0; } }
    return $out;
}

/* ───────────── 📋 (2026-12-07 «بدي التصريح اللي بيطلع من عنا يكون هوي ذاته مكتوب بالتفصيل… إذا نفس الشي قدمتو بحط تمّ التقديم،
 *    وإذا في رقم غير يكون في إمكانية التغيير متل ما قدمتو وبعدين حفظ») تفاصيل التصريح بنداً بنداً — نفس أرقام النموذج الرسمي ───────────── */
/** سطور تصريح الضمان (190A) لفترة: لكل فرع عدد الأجراء · الأجور الخاضعة · الاشتراك، ثمّ العائلي المدفوع. نفس استعلامات النموذج لمدارس صاحب العمل. */
function filingsCnssLines(PDO $db, array $ids, int $year, array $months): array {
    $in = implode(',', array_map('intval', $ids)); $ms = implode(',', array_map('intval', $months)); $m0 = (int)$months[0];
    $v = ['n1' => 0, 'b1' => 0, 'n2' => 0, 'b2' => 0, 'n3' => 0, 'b3' => 0, 'fp' => 0];
    if ($in !== '' && $ms !== '') {
        $sy = $m0 >= 10 ? ($year . '-' . ($year + 1)) : (($year - 1) . '-' . $year);
        [$yf, $yp] = yearEmploymentFilter($sy, 'e.');
        $run = function (string $select, string $where) use ($db, $yf, $yp, $year, $ms, $in) {
            $st = $db->prepare("SELECT $select FROM monthly_salaries ms JOIN employees e ON e.id = ms.employee_id
                WHERE $where AND e.is_deleted = 0" . $yf . " AND ms.year = ? AND ms.month IN ($ms) AND ms.school_id IN ($in)");
            $st->execute(array_merge($yp, [$year])); return $st->fetch(PDO::FETCH_ASSOC) ?: [];
        };
        $a = $run("COUNT(DISTINCT CASE WHEN (ms.cnss_amount_lbp+ms.school_cnss_8_lbp)>0 THEN ms.employee_id END) n, COALESCE(SUM(ms.cnss_amount_lbp + ms.school_cnss_8_lbp),0) c, " . cnssTravSumSql('ms.cnss_amount_lbp + ms.school_cnss_8_lbp') . " ct", "e.cnss_subject = 1"); $b1t = (int)($a['ct'] ?? 0);
        $t = $run("COUNT(DISTINCT CASE WHEN ms.school_end_of_service_8_5_lbp>0 THEN ms.employee_id END) n, COALESCE(SUM(ms.school_end_of_service_8_5_lbp),0) c", empTypeAtSql('e.') . " = 'employe'");
        $f = $run("COUNT(DISTINCT CASE WHEN ms.school_family_comp_6_lbp>0 THEN ms.employee_id END) n, COALESCE(SUM(ms.school_family_comp_6_lbp),0) c", empTypeAtSql('e.') . " = 'employe'");
        $q = $run("COALESCE(SUM(ms.family_allowance_lbp),0) c", "1 = 1" . cnssFamilyPaidTypeSql('e.'));
        $v = ['n1' => (int)($a['n'] ?? 0), 'b1' => (int)($a['c'] ?? 0), 'n2' => (int)($t['n'] ?? 0), 'b2' => (int)($t['c'] ?? 0), 'n3' => (int)($f['n'] ?? 0), 'b3' => (int)($f['c'] ?? 0), 'fp' => (int)($q['c'] ?? 0)];
    }
    $w1 = cnssWageFromContrib($v['b1'], $b1t ?? 0, 'tot', $m0, $year);   // ⚖️ 15/12/2026: كل قانون على نسبته (متل بعض ⇒ كما كان)
    $w2 = $v['b2'] ? (int)round($v['b2'] / rateFrac('end_of_service_rate', $m0, $year, 8.5)) : 0;
    $w3 = $v['b3'] ? (int)round($v['b3'] / rateFrac('family_compensation_rate', $m0, $year, 6)) : 0;
    return [
        ['head' => 'Maladie-maternité / فرع المرض والأمومة'],
        ['code' => 'n1', 'label' => 'Nombre de salariés / عدد الأجراء', 'val' => $v['n1'], 'cnt' => 1],
        ['code' => 'w1', 'label' => 'Salaires soumis / الأجور الخاضعة', 'val' => $w1],
        ['code' => 'b1', 'label' => 'Cotisation / الاشتراك', 'val' => $v['b1'], 'sum' => 1],
        ['code' => 'p1', 'label' => 'Majoration de retard / زيادة التأخير', 'val' => 0, 'pen' => 1],
        ['head' => 'Fin de service / فرع نهاية الخدمة'],
        ['code' => 'n2', 'label' => 'Nombre de salariés / عدد الأجراء', 'val' => $v['n2'], 'cnt' => 1],
        ['code' => 'w2', 'label' => 'Salaires soumis / الأجور الخاضعة', 'val' => $w2],
        ['code' => 'b2', 'label' => 'Cotisation / الاشتراك', 'val' => $v['b2'], 'sum' => 1],
        ['code' => 'p2', 'label' => 'Majoration de retard / زيادة التأخير', 'val' => 0, 'pen' => 1],
        ['head' => 'Allocations familiales / فرع التعويضات العائلية'],
        ['code' => 'n3', 'label' => 'Nombre de salariés / عدد الأجراء', 'val' => $v['n3'], 'cnt' => 1],
        ['code' => 'w3', 'label' => 'Salaires soumis / الأجور الخاضعة', 'val' => $w3],
        ['code' => 'b3', 'label' => 'Cotisation / الاشتراك', 'val' => $v['b3'], 'sum' => 1],
        ['code' => 'p3', 'label' => 'Majoration de retard / زيادة التأخير', 'val' => 0, 'pen' => 1],
        ['head' => 'Récapitulatif / الخلاصة'],
        ['code' => 'total', 'label' => 'Total des cotisations / مجموع الاشتراكات', 'val' => $v['b1'] + $v['b2'] + $v['b3'], 'calc' => 1],
        ['code' => 'fp', 'label' => 'Allocations familiales payées (à déduire) / التعويضات العائلية المدفوعة (تُحسم)', 'val' => $v['fp'], 'sum' => -1],
        ['code' => 'declared', 'label' => 'Net à payer / الصافي المتوجّب دفعه', 'val' => $v['b1'] + $v['b2'] + $v['b3'] - $v['fp'], 'calc' => 1, 'net' => 1],
        /* ⏰ 18/12/2026: زيادات التأخير (دفع خارج المهلة) — تُكتب لكل فرع، تُضاف للمدفوع ولا تدخل المصرَّح ولا التسوية السنوية (التسوية على الأجور) */
        ['code' => 'pentot', 'label' => 'Total des majorations de retard / مجموع زيادات التأخير', 'val' => 0, 'calc' => 1, 'pen' => 2],
        ['code' => 'topay', 'label' => 'Total à payer avec majorations / المجموع المتوجّب دفعه مع الزيادات', 'val' => $v['b1'] + $v['b2'] + $v['b3'] - $v['fp'], 'calc' => 1, 'net' => 1, 'pen' => 2],
    ];
}
/** سطور تصريح ر10 لفصل: من مجاميع النموذج نفسها (mofQuarterEmpData) */
function filingsTaxLines(array $S): array {
    return [
        ['code' => 'cnt', 'label' => 'Nombre de salariés / عدد الأجراء', 'val' => (int)($S['cnt'] ?? 0), 'cnt' => 1],
        ['code' => 'paid_tot', 'label' => 'Total des sommes payées / مجموع المبالغ المدفوعة', 'val' => (int)($S['paid'] ?? 0)],
        ['code' => 'trans', 'label' => 'Transport / بدل النقل', 'val' => (int)($S['trans'] ?? 0)],
        ['code' => 'fam', 'label' => 'Allocations familiales / التعويضات العائلية', 'val' => (int)($S['fam'] ?? 0)],
        ['code' => 'other', 'label' => 'Autres exonérations / إعفاءات أخرى', 'val' => (int)($S['other'] ?? 0)],
        ['code' => 'tb', 'label' => 'Salaires imposables / الرواتب الخاضعة', 'val' => (int)($S['tb'] ?? 0)],
        ['code' => 'fd', 'label' => 'Abattement familial / التنزيل العائلي', 'val' => (int)($S['fd'] ?? 0)],
        ['code' => 'net', 'label' => 'Net imposable / الصافي الخاضع للضريبة', 'val' => (int)($S['net'] ?? 0)],
        ['code' => 'declared', 'label' => 'Impôt dû (R10) / الضريبة المتوجّبة', 'val' => (int)($S['tax'] ?? 0), 'net' => 1],
    ];
}
/** أكواد السطور المسموح حفظها لكل نوع */
function filingsLineCodes(string $kind): array {
    if ($kind === 'eoc') return ['n', 'e6', 'add', 'sch'];
    return $kind === 'cnss' ? ['n1', 'w1', 'b1', 'p1', 'n2', 'w2', 'b2', 'p2', 'n3', 'w3', 'b3', 'p3', 'fp'] : ['cnt', 'paid_tot', 'trans', 'fam', 'other', 'tb', 'fd', 'net', 'declared'];
}

/* ───────────── دورية الضمان (شهري/فصلي) ───────────── */
function filingsFreqKey(string $owner): string { return 'filing_freq|' . $owner; }
/** القاعدة: أقلّ من 10 = فصلي (Q)، 10 وما فوق = شهري (M) */
function filingsFreqRule(int $n): string { return $n < 10 ? 'Q' : 'M'; }
/** يعيد ['init','changes'=>[['from'=>'YYYY-MM','type']],'ack','stored'(bool)] — غير محفوظ بعد ⇒ init من القاعدة */
function filingsFreq(PDO $db, string $owner, int $headcount): array {
    $f = filingsRead($db, filingsFreqKey($owner));
    if (!in_array($f['init'] ?? '', ['M', 'Q'], true)) return ['init' => filingsFreqSchool($db, $owner) ?? filingsFreqRule($headcount), 'changes' => [], 'ack' => '', 'stored' => false];
    $f['changes'] = array_values(array_filter((array)($f['changes'] ?? []), fn($c) => is_array($c) && preg_match('/^\d{4}-\d{2}$/', (string)($c['from'] ?? '')) && in_array($c['type'] ?? '', ['M', 'Q'], true)));
    usort($f['changes'], fn($a, $b) => strcmp($a['from'], $b['from']));
    $f['ack'] = (string)($f['ack'] ?? ''); $f['stored'] = true;
    return $f;
}
function filingsFreqAt(array $f, int $year, int $month): string {
    $t = $f['init']; $ym = sprintf('%04d-%02d', $year, $month);
    foreach ($f['changes'] as $c) if ($c['from'] <= $ym) $t = $c['type'];
    return $t;
}
/** 🔴 17/12/2026 «اذا انا حطيت شهري يعتمد شهري واذا حطيت فصلي يعتمد فصلي شو ما كانت المؤسسة»: خيار المدير هو الحَكَم (صفحة المدرسة، التصريح، التسوية = خيار واحد)؛ عدد الأجراء تنبيه فقط. */
function filingsFreqSchool(PDO $db, string $owner): ?string {
    $ids = filingsOwnerIds($db, 'cnss', $owner); if (!$ids) return null;
    return array_intersect($ids, cnssQuarterlySchoolIds()) ? 'Q' : 'M';
}
/** خيار جديد من شهر (YYYY-MM) وطالع، أو حتى $until فقط (ما بعدها يبقى كما كان) */
function filingsFreqApply(array $f, string $type, string $from, string $until = '', int $n = 0): array {
    $after = $until !== '' ? filingsFreqAt($f, (int)substr($until, 0, 4), (int)substr($until, 5, 2)) : ''; $has = false; $ch = [];
    foreach ($f['changes'] as $c) if ($c['from'] < $from || ($until !== '' && $c['from'] >= $until)) { $ch[] = $c; if ($c['from'] === $until) $has = true; }
    $ch[] = ['from' => $from, 'type' => $type]; if ($until !== '' && !$has) $ch[] = ['from' => $until, 'type' => $after];
    usort($ch, fn($a, $b) => strcmp($a['from'], $b['from'])); $f['changes'] = $ch; unset($f['stored']); $f['ack'] = filingsFreqRule($n) !== $type ? filingsFreqRule($n) : '';   // قرّر بنفسه بعكس القاعدة ⇒ لا تنبيه؛ وإن تغيّر العدد لاحقاً يطلع التنبيه كما اتُّفق
    return $f;
}
/** حفظ الدورية + نفس الخيار بصفحة كل مدارس الرقم (cnss_quarterly) */
function filingsFreqStore(PDO $db, string $owner, array $f): void {
    unset($f['stored']); filingsWrite($db, filingsFreqKey($owner), $f); $ids = filingsOwnerIds($db, 'cnss', $owner);
    if ($ids) { $db->prepare("UPDATE schools SET cnss_quarterly = ? WHERE id IN (" . implode(',', $ids) . ")")->execute([filingsFreqNow($f) === 'Q' ? 1 : 0]); cnssQuarterlySchoolIds(true); }
}
/** من صفحة المدرسة: الخيار الجديد يسري على السنة الميلادية الحالية وطالع */
function filingsFreqFromSchool(PDO $db, int $schoolId): void {
    cnssQuarterlySchoolIds(true); $s = $db->query("SELECT * FROM schools WHERE id = " . $schoolId)->fetch(PDO::FETCH_ASSOC); if (!$s) return;
    $ow = filingsCnssOwner($db, $s); $n = filingsCnssHeadcount($db, $ow['ids'])['n']; $f = filingsFreq($db, $ow['key'], $n); $t = !empty($s['cnss_quarterly']) ? 'Q' : 'M';
    filingsFreqStore($db, $ow['key'], filingsFreqNow($f) === $t ? $f : filingsFreqApply($f, $t, date('Y') . '-01', '', $n));
}
function filingsFreqNow(array $f): string { return filingsFreqAt($f, (int)date('Y'), (int)date('n')); }
/** فترات سنة ميلادية حسب الدورية: [['key'=>'M03'|'Q1','months'=>[..],'label'=>..]] */
function filingsCnssPeriods(array $f, int $year): array {
    $out = []; $qAr = [1 => 'الفصل الأوّل', 2 => 'الفصل الثاني', 3 => 'الفصل الثالث', 4 => 'الفصل الرابع'];
    for ($q = 1; $q <= 4; $q++) {
        $m1 = ($q - 1) * 3 + 1;
        if (filingsFreqAt($f, $year, $m1) === 'Q') $out[] = ['key' => 'Q' . $q, 'months' => [$m1, $m1 + 1, $m1 + 2], 'label' => $qAr[$q], 'label_fr' => 'Trimestre ' . $q, 'q' => $q, 'm' => 0];
        else for ($m = $m1; $m <= $m1 + 2; $m++) $out[] = ['key' => sprintf('M%02d', $m), 'months' => [$m], 'label' => monthName($m, 'ar'), 'label_fr' => monthName($m, 'fr'), 'q' => $q, 'm' => $m];
    }
    return $out;
}

/* ───────────── الحفظ والرفع وعرض الملفّ (قبل أي إخراج) ───────────── */
function filingsOwnerIds(PDO $db, string $kind, string $owner): array {
    if (preg_match('/^S(\d+(?:-\d+)*)$/', $owner, $m)) return array_map('intval', explode('-', $m[1]));
    if ($kind !== 'cnss') return [];
    $ids = [];
    foreach ($db->query("SELECT id, nssf_employer_number FROM schools WHERE is_deleted = 0")->fetchAll(PDO::FETCH_ASSOC) as $s) if (cnssEmployerNumberKey($s['nssf_employer_number'] ?? '') === $owner) $ids[] = (int)$s['id'];
    return $ids;
}
function filingsBackUrl(): string {
    $u = (string)($_SERVER['REQUEST_URI'] ?? (BASE_URL . 'pages/official_forms.php'));
    $u = preg_replace('~[?&]filing_file=[^&#]*~', '', $u);
    return preg_replace('~#.*$~', '', $u) . '#filings';
}
function filingsHandle(PDO $db): void {
    /* عرض ملفّ مرفوع — للداخلين فقط وضمن مدارسهم */
    if (isset($_GET['filing_file'])) {
        $p = explode('|', (string)$_GET['filing_file']);
        $which = (($_GET['w'] ?? '') === 'rcpt') ? 'rcpt_file' : 'decl_file';
        if (count($p) !== 4 || !in_array($p[0], ['tax', 'cnss', 'eoc'], true) || !filingsAllowed(filingsOwnerIds($db, $p[0], $p[1]))) { http_response_code(403); die('غير مسموح'); }
        $d = filingsRead($db, filingsKey($p[0], $p[1], (int)$p[2], $p[3]));
        $fn = basename((string)($d[$which]['file'] ?? '')); $path = filingsDir() . '/' . $fn;
        if ($fn === '' || !is_file($path)) { http_response_code(404); die('<div style="font-family:sans-serif;padding:40px;text-align:center" dir="rtl">الملفّ غير موجود على هذه النسخة — الملفّات المرفوعة محفوظة حيث رُفعت (الأونلاين).</div>'); }
        $ext = strtolower(pathinfo($fn, PATHINFO_EXTENSION));
        $ct = ['pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png'][$ext] ?? 'application/octet-stream';
        while (ob_get_level()) @ob_end_clean();
        header('Content-Type: ' . $ct); header('Content-Length: ' . filesize($path)); header('X-Content-Type-Options: nosniff');
        header('Content-Disposition: inline; filename="' . preg_replace('/[^A-Za-z0-9_.-]/', '_', $fn) . '"');
        readfile($path); exit;
    }
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || empty($_POST['filing_do'])) return;
    $back = filingsBackUrl();
    $fail = function (string $msg) use ($back) { $_SESSION['flash_error'] = $msg; header('Location: ' . $back); exit; };
    if (!canEdit()) $fail('قراءة فقط: التعديل غير مسموح / Lecture seule');
    if (!verifyCsrf($_POST['csrf'] ?? '')) $fail('رمز الأمان غير صحيح — أعد تحميل الصفحة / Jeton invalide');
    $kind = (string)($_POST['f_kind'] ?? ''); $owner = (string)($_POST['f_owner'] ?? ''); $year = (int)($_POST['f_year'] ?? 0); $period = (string)($_POST['f_period'] ?? '');
    if (!in_array($kind, ['tax', 'cnss', 'eoc'], true) || !preg_match('/^[A-Za-z0-9-]{1,60}$/', $owner) || $year < 2000 || $year > 2100) $fail('طلب غير صالح');
    if (!filingsAllowed(filingsOwnerIds($db, $kind, $owner))) $fail('خارج صلاحيتك');
    $do = (string)$_POST['filing_do'];

    /* دورية الضمان: تغيير بقراره / إبقاء (إسكات التنبيه) */
    if ($do === 'freq' && $kind === 'cnss') {
        $hc = filingsCnssHeadcount($db, filingsOwnerIds($db, 'cnss', $owner));
        $f = filingsFreq($db, $owner, $hc['n']); $old = $f; unset($f['stored']);
        $act = (string)($_POST['f_act'] ?? '');
        if ($act === 'year') {   // من صفحة التسوية: السنة كلّها شهري أو فصلي (سنة سابقة ⇒ هي وحدها؛ الحالية ⇒ وطالع)
            $type = (string)($_POST['f_type'] ?? ''); if (!in_array($type, ['M', 'Q'], true)) $fail('طلب غير صالح');
            $f = filingsFreqApply($f, $type, $year . '-01', $year < (int)date('Y') ? ($year + 1) . '-01' : '', $hc['n']); $back = preg_replace('~#.*$~', '', $back) . '#tasDecl';
            $msg = 'تصريح الضمان سنة ' . $year . ': ' . ($type === 'M' ? 'شهري' : 'فصلي');
        }
        elseif ($act === 'keep') { $f['ack'] = filingsFreqRule($hc['n']); $msg = 'بقيت الدورية كما هي — التنبيه انطفأ'; }
        else {
            $type = (string)($_POST['f_type'] ?? ''); $fy = (int)($_POST['f_from_y'] ?? 0); $fq = (int)($_POST['f_from_q'] ?? 0);
            if (!in_array($type, ['M', 'Q'], true) || $fy < 2000 || $fy > 2100 || $fq < 1 || $fq > 4) $fail('اختر الدورية والفصل الذي تبدأ منه');
            $from = sprintf('%04d-%02d', $fy, ($fq - 1) * 3 + 1);
            $f['changes'] = array_values(array_filter($f['changes'], fn($c) => $c['from'] < $from));   // ما بعد تاريخ البدء يُستبدل
            $f['changes'][] = ['from' => $from, 'type' => $type]; $f['ack'] = '';
            $msg = 'الدورية صارت «' . ($type === 'M' ? 'شهري' : 'فصلي') . '» ابتداءً من الفصل ' . $fq . ' / ' . $fy;
        }
        filingsFreqStore($db, $owner, $f);
        try { logAudit('update', 'settings', 0, json_encode($old, JSON_UNESCAPED_UNICODE), filingsFreqKey($owner) . ' ' . json_encode($f, JSON_UNESCAPED_UNICODE)); } catch (Throwable $e) {}
        $_SESSION['flash_success'] = $msg; header('Location: ' . $back); exit;
    }

    if ($do === 'taswiya' && $kind === 'cnss') filingsTaswiyaSave($db, $owner, $year, preg_replace('~#.*$~', '', $back) . '#tasDecl');   // ينهي الطلب
    if (!preg_match('/^(Q[1-4]|M(0[1-9]|1[0-2]))$/', $period) || ($kind !== 'cnss' && $period[0] !== 'Q')) $fail('فترة غير صالحة');
    $key = filingsKey($kind, $owner, $year, $period);
    $d = filingsRead($db, $key); $old = $d; $dir = filingsDir();

    if ($do === 'delete') {   // Effacer: التسجيل كلّه مع ملفّاته (يبقى أثره بسجلّ التعديلات)
        foreach (['decl_file', 'rcpt_file'] as $slot) { $fn = basename((string)($d[$slot]['file'] ?? '')); if ($fn !== '' && is_file($dir . '/' . $fn)) @unlink($dir . '/' . $fn); }
        $db->prepare("DELETE FROM settings WHERE `key` = ?")->execute([$key]);
        try { logAudit('delete', 'settings', 0, $key . ' ' . json_encode($old, JSON_UNESCAPED_UNICODE), ''); } catch (Throwable $e) {}
        $_SESSION['flash_success'] = 'Effacé / انمسح التسجيل'; header('Location: ' . $back); exit;
    }
    if ($do === 'delfile') {
        $which = (($_POST['f_which'] ?? '') === 'rcpt') ? 'rcpt_file' : 'decl_file';
        $fn = basename((string)($d[$which]['file'] ?? ''));
        if ($fn !== '' && is_file($dir . '/' . $fn)) @unlink($dir . '/' . $fn);
        unset($d[$which]); filingsWrite($db, $key, $d);
        try { logAudit('delete', 'settings', 0, $key . ' ' . $which . '=' . $fn, ''); } catch (Throwable $e) {}
        $_SESSION['flash_success'] = 'انحذف الملفّ: ' . ($which === 'rcpt_file' ? 'الوصل' : 'التصريح'); header('Location: ' . $back); exit;
    }
    if ($do !== 'save') $fail('طلب غير صالح');

    $fields = $kind === 'cnss' ? ['b1', 'b2', 'b3', 'fp', 'paid'] : ($kind === 'eoc' ? ['paid'] : ['declared', 'paid']);
    foreach ($fields as $k) { $v = filingsNum($_POST['f_' . $k] ?? ''); if ($v === null) unset($d[$k]); else $d[$k] = $v; }
    // 💵 18/12/2026 («وقت بحط قديش دفعت وصل الضمان بدي كمان حدو قديش دفعت بالدولار على سعر الدولار»): سعر الدولار يوم الدفع يُحفظ مع الوصل؛ المبلغ بالدولار يُحسب ولا يُحفظ
    if ($kind === 'cnss') { $v = filingsNum($_POST['f_rate'] ?? ''); if ($v === null || $v <= 0 || !isset($d['paid'])) unset($d['rate']); else $d['rate'] = $v; }
    // 📋 السطور التفصيلية كما قُدِّمت للدولة (f_l[code]) + علامة «تمّ التقديم» (كما هو / مع تعديل)
    $lp = (array)($_POST['f_l'] ?? []); $ln = [];
    foreach (filingsLineCodes($kind) as $c) { $v = filingsNum($lp[$c] ?? ($_POST['f_' . $c] ?? '')); if ($v !== null) $ln[$c] = $v; }
    if ($ln) { $d['lines'] = $ln; foreach (['b1', 'b2', 'b3', 'fp', 'declared'] as $k) if (isset($ln[$k])) $d[$k] = $ln[$k];
        $d['asis'] = !empty($_POST['f_asis']) ? 1 : 0; if (empty($d['submitted'])) $d['submitted'] = date('Y-m-d H:i'); }
    else unset($d['lines'], $d['asis'], $d['submitted']);
    if ($kind === 'cnss') { if (isset($d['b1']) || isset($d['b2']) || isset($d['b3']) || isset($d['fp'])) $d['declared'] = (int)($d['b1'] ?? 0) + (int)($d['b2'] ?? 0) + (int)($d['b3'] ?? 0) - (int)($d['fp'] ?? 0); else unset($d['declared']); }
    if ($kind === 'eoc') { if (isset($ln['e6']) || isset($ln['add']) || isset($ln['sch'])) $d['declared'] = (int)($ln['e6'] ?? 0) + (int)($ln['add'] ?? 0) + (int)($ln['sch'] ?? 0); else unset($d['declared']); }
    $pd = trim((string)($_POST['f_paid_date'] ?? '')); if ($pd !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $pd)) $fail('تاريخ الدفع غير صالح');
    $d['paid_date'] = $pd; $d['receipt_no'] = mb_substr(trim((string)($_POST['f_receipt_no'] ?? '')), 0, 60); $d['note'] = mb_substr(trim((string)($_POST['f_note'] ?? '')), 0, 300);
    $errs = []; $ups = 0;
    foreach (['decl' => 'decl_file', 'rcpt' => 'rcpt_file'] as $inp => $slot) {
        $u = $_FILES['f_' . $inp] ?? null;
        if (!$u || (int)($u['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) continue;
        $nm = $slot === 'rcpt_file' ? 'الوصل' : 'التصريح';
        if ((int)$u['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($u['tmp_name'])) { $errs[] = "تعذّر رفع $nm"; continue; }
        $ext = strtolower(pathinfo((string)$u['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, ['pdf', 'jpg', 'jpeg', 'png'], true)) { $errs[] = "$nm: الملفّ يجب أن يكون PDF أو صورة (JPG/PNG)"; continue; }
        if ((int)$u['size'] > 15 * 1024 * 1024) { $errs[] = "$nm: الحجم أكبر من 15MB"; continue; }
        $head = (string)@file_get_contents($u['tmp_name'], false, null, 0, 8);   // المحتوى فعلاً PDF/صورة (لا يكفي الامتداد)
        $okSig = $ext === 'pdf' ? (strpos($head, '%PDF') === 0) : ($ext === 'png' ? (strncmp($head, "\x89PNG", 4) === 0) : (strncmp($head, "\xFF\xD8", 2) === 0));
        if (!$okSig) { $errs[] = "$nm: محتوى الملفّ لا يطابق نوعه"; continue; }
        $fn = preg_replace('/[^A-Za-z0-9_-]/', '_', $kind . '_' . $owner . '_' . $year . '_' . $period . '_' . $inp) . '_' . bin2hex(random_bytes(6)) . '.' . $ext;
        if (!@move_uploaded_file($u['tmp_name'], $dir . '/' . $fn)) { $errs[] = "تعذّر حفظ $nm"; continue; }
        $oldFn = basename((string)($d[$slot]['file'] ?? '')); if ($oldFn !== '' && is_file($dir . '/' . $oldFn)) @unlink($dir . '/' . $oldFn);
        $d[$slot] = ['file' => $fn, 'orig' => mb_substr((string)$u['name'], 0, 150), 'at' => date('Y-m-d H:i')]; $ups++;
    }
    $d['by'] = (string)($_SESSION['full_name'] ?? $_SESSION['username'] ?? ''); $d['saved'] = date('Y-m-d H:i');
    filingsWrite($db, $key, $d);
    try { logAudit('update', 'settings', 0, json_encode($old, JSON_UNESCAPED_UNICODE), $key . ' ' . json_encode($d, JSON_UNESCAPED_UNICODE)); } catch (Throwable $e) {}
    if ($errs) $_SESSION['flash_error'] = 'انحفظت الأرقام، لكن: ' . implode(' · ', $errs);
    else $_SESSION['flash_success'] = (!empty($d['asis']) ? 'تمّ التقديم كما هو — انحفظ' : 'انحفظ التصريح والوصل') . ($ups ? " ($ups ملفّ مرفوع)" : '') . ' / Enregistré';
    header('Location: ' . $back); exit;
}

/* ───────────── العرض ───────────── */
function filingsFileUrl(string $kind, string $owner, int $year, string $period, string $w): string {
    return BASE_URL . 'pages/official_forms.php?filing_file=' . rawurlencode($kind . '|' . $owner . '|' . $year . '|' . $period) . '&w=' . $w;
}
/** حالة فترة: ok (كامل ومطابق) · part (ناقص أو فيه فرق) · due (انتهت ولا شيء مسجّل) · none (لم تنتهِ بعد) */
/** 💵 المدفوع بالدولار = المدفوع ÷ سعر الدولار (كسر بفاصلة، بلا أصفار زائدة)؛ '' إن نقص أحدهما */
function filingsUsd($paid, $rate): string { return ($paid === null || $paid === '' || (float)$rate <= 0) ? '' : nfc((float)$paid / (float)$rate, 2); }
/** ⏰ مجموع زيادات التأخير المسجَّلة لفترة (الفروع الثلاثة) */
function filingsPen(array $d): int { $l = (array)($d['lines'] ?? []); return (int)($l['p1'] ?? 0) + (int)($l['p2'] ?? 0) + (int)($l['p3'] ?? 0); }
function filingsStatus(array $d, int $year, array $months): string {
    $ended = sprintf('%04d-%02d', $year, max($months)) < date('Y-m');
    $has = isset($d['declared']) || isset($d['paid']) || !empty($d['decl_file']) || !empty($d['rcpt_file']);
    if (!$has) return $ended ? 'due' : 'none';
    $full = isset($d['declared'], $d['paid']) && !empty($d['decl_file']) && !empty($d['rcpt_file']) && (int)$d['declared'] + filingsPen($d) === (int)$d['paid'];
    return $full ? 'ok' : 'part';
}
/** 🌐 18/12/2026 («بالعربي يصير الجدول كلّه عربي ومن اليمين للشمال» ⇒ «تفضل»): نصّ بلغتين يتبع حبّة اللغة (body.rl-fr / rl-ar / rl-both — أصناف rl-o-* بـapp.css).
 *  نصّ واحد «Fr / Ar» يُقسَم عند أوّل « / »؛ بلا فاصل ⇒ كما هو. */
function filingsBi(string $fr, string $ar = ''): string {
    if ($ar === '') { if (strpos($fr, ' / ') === false) return e($fr); [$fr, $ar] = explode(' / ', $fr, 2); }
    return '<span class="rl-o-fr">' . e($fr) . '</span><span class="rl-o-sep"> / </span><span class="rl-o-ar">' . e($ar) . '</span>';
}
/**
 * القسم كاملاً (no-print). $o: kind, owner(array), year, cur(مفتاح الفترة المعروضة), periods[[key,months,label,href]], due[key=>int],
 *   dueParts[key=>[b1,b2,b3,fp]] (الضمان), top(html تنبيه/دورية اختياري), wrong(html: الفترة ليست من دورية هذه الصفحة)
 */
function filingsBox(PDO $db, array $o): string {
    $kind = $o['kind']; $ow = $o['owner']; $year = (int)$o['year']; $cur = (string)$o['cur']; $isC = $kind === 'cnss';
    $all = filingsYear($db, $kind, $ow['key'], $year);
    $E = canEdit();
    $bi = fn(string $fr, string $ar = '') => filingsBi($fr, $ar);
    $stTxt = ['ok' => $bi('Complet et conforme', 'كامل ومطابق'), 'part' => $bi('Incomplet ou avec écart', 'ناقص أو فيه فرق'), 'due' => $bi('Pas encore enregistré', 'لم يُسجَّل بعد'), 'none' => '—'];
    $num = fn($v) => ($v === null) ? '<span style="color:#94a3b8">—</span>' : '<span dir="ltr">' . filingsFmt($v) . '</span>';
    $diff = function ($a, $b) { if ($a === null || $b === null) return '<span style="color:#94a3b8">—</span>'; $x = (int)$a - (int)$b; return $x === 0 ? '<span style="color:#15803d;font-weight:700">0</span>' : '<b dir="ltr" style="color:#92400e">' . ($x > 0 ? '+' : '−') . filingsFmt(abs($x)) . '</b>'; };
    $fileA = function (array $d, string $slot, string $pk) use ($kind, $ow, $year, $bi) {
        if (empty($d[$slot]['file'])) return '<span style="color:#94a3b8">—</span>';
        return '<a class="btn btn-sm btn-primary" target="_blank" href="' . e(filingsFileUrl($kind, $ow['key'], $year, $pk, $slot === 'rcpt_file' ? 'rcpt' : 'decl')) . '" title="' . e((string)($d[$slot]['orig'] ?? '')) . '"><i class="fas fa-paperclip"></i> ' . $bi('Voir', 'عرض') . '</a>';
    };
    ob_start(); ?>
<style>#filings tr[data-st="ok"] > td{background:#e7f7ec !important}#filings tr[data-st="part"] > td,#filings tr[data-st="due"] > td{background:#fff6d6 !important}#filings tr.filing-cur > td{border-top:2px solid #1e3a5f;border-bottom:2px solid #1e3a5f;font-weight:700}#filings .filings-wrap{overflow-x:auto;margin-bottom:14px;border:1px solid #dbe3ee;border-radius:10px}#filings table.filings-tbl{width:100%;border-collapse:collapse;font-size:14px}#filings table.filings-tbl th{background:#f1f5f9;color:#475569;font-weight:700;font-size:12.5px;padding:9px 10px;text-align:start;white-space:nowrap;border-bottom:1px solid #dbe3ee}#filings table.filings-tbl td{padding:8px 10px;white-space:nowrap;border-bottom:1px solid #eef2f7;background:#fff}#filings table.filings-tbl th,#filings table.filings-tbl td{padding-left:7px;padding-right:7px}#filings table.filings-tbl th{white-space:normal;line-height:1.25}#filings table.filings-tbl td:last-child{white-space:normal}#filings table.filings-tbl tr.filings-total > td{background:#dbe7f6;color:#173f6f;font-weight:800;border-bottom:0}#filings table.filings-lines td{white-space:normal}#filings table.filings-lines td:nth-child(2),#filings table.filings-lines td:nth-child(4){white-space:nowrap;font-weight:700}#filings table.filings-lines input.form-control{max-width:210px;padding:5px 9px;font-weight:700}#filings table.filings-lines tr.filings-grp > td{background:#e8eef6;color:#173f6f;font-weight:800}#filings table.filings-lines tr.filings-netrow > td{background:#eef6ff;font-weight:800}#filings table.filings-lines tr.filing-changed > td{background:#fff6d6 !important}#filings table.filings-lines input.filing-calc{background:#eef2f7}body.rl-ar #filings{direction:rtl}body.rl-fr #filings{direction:ltr}#filings .rl-o-fr,#filings .rl-o-ar{unicode-bidi:isolate}#filings th .rl-o-fr,#filings th .rl-o-ar{display:block}#filings th .rl-o-sep{display:none}#filings th .rl-o-ar{font-weight:600}#filings .filing-badge{display:inline-block;margin-inline-start:10px;padding:2px 10px;border-radius:999px;background:#dcfce7;color:#166534;font-size:12.5px;font-weight:700}</style>
<div class="card no-print" id="filings" style="max-width:<?= $isC ? 1500 : 1180 ?>px;margin:18px auto 0">
    <div class="card-header"><h3>
        <i class="fas fa-folder-open"></i> <?= $bi('Déclaration & reçu de paiement', 'التصريح والوصل') ?> — <bdi dir="ltr"><?= e((string)($o['ylab'] ?? $year)) ?></bdi>
        <div style="font-size:0.85em;font-weight:600;opacity:0.9"><?= e($ow['label']) ?><?= $ow['number'] !== '' ? ' · <bdi dir="ltr">' . e($ow['number']) . '</bdi>' : '' ?></div>
    </h3></div>
    <div class="card-body">
        <?php if ($isC && count($ow['names']) > 1): ?>
        <div class="alert alert-info" style="margin-bottom:12px"><i class="fas fa-circle-info"></i> <?= $bi('Une seule déclaration et un seul reçu pour tous les établissements inscrits sous ce numéro (' . count($ow['names']) . ')', 'تصريح واحد ووصل واحد لكل المؤسّسات المسجّلة على هذا الرقم (' . count($ow['names']) . ')') ?>: <b><?= e(implode(' · ', $ow['names'])) ?></b> — <?= $bi('le « dû » ici est leur total.', '«المتوجّب» هنا مجموعها كلّها.') ?></div>
        <?php endif; ?>
        <?= $o['top'] ?? '' ?>
        <?php /* ⚖️ 18/12/2026 («اذا بدنا نعمل تسوية شو لازم نكون عارفين شو مقدمين للضمان بالاشهر» ⇒ «صح»): الجدول يبيّن لكل فترة الأجور المصرَّح عنها بالفروع الثلاثة، وينبّه للفترات الناقصة قبل التسوية */
        $wNum = function (array $d, string $c) use ($num) { $v = $d['lines'][$c] ?? null; return $num(($v === null || $v === '') ? null : (int)$v); };
        if ($isC): $miss = []; foreach ($o['periods'] as $p) { $d0 = $all[$p['key']] ?? []; $ended0 = sprintf('%04d-%02d', (int)($p['y'] ?? $year), max($p['months'])) < date('Y-m'); if ($ended0 && !isset($d0['lines']['w1'], $d0['lines']['w2'], $d0['lines']['w3'])) $miss[] = $bi((string)($p['label_fr'] ?? $p['label']), (string)$p['label']); }
            if ($miss): ?>
        <div class="alert" id="filingsMiss" style="margin-bottom:12px;background:#fff6d6;border:1px solid #f0c36d;color:#7c4a03"><div style="font-weight:800"><i class="fas fa-triangle-exclamation"></i> <?= $bi('Avant la régularisation annuelle : ' . count($miss) . (count($miss) === 1 ? ' période terminée sans' : ' périodes terminées sans') . ' salaires déclarés enregistrés', 'قبل التسوية السنوية: ' . count($miss) . (count($miss) === 1 ? ' فترة منتهية' : ' فترات منتهية') . ' لم تُسجَّل أجورها المصرَّح عنها') ?></div>
            <div style="margin-top:4px"><b><?= implode(' · ', $miss) ?></b></div>
            <div style="margin-top:4px"><?= $bi('La régularisation les considère déposées avec les chiffres du programme : écart nul. Cliquez « Saisir » sur la ligne et enregistrez ce qui a été déposé.', 'التسوية تعتبرها مقدَّمة بأرقام البرنامج، ففرقها يطلع صفراً. اكبس «إدخال» بسطر الفترة وسجّل ما قُدِّم فعلاً.') ?></div></div>
        <?php else: ?>
        <div class="alert alert-success" id="filingsMiss" style="margin-bottom:12px"><i class="fas fa-circle-check"></i> <?= $bi('Toutes les périodes terminées sont enregistrées avec leurs salaires déclarés — prêt pour la régularisation annuelle.', 'كل الفترات المنتهية مسجَّلة بأجورها المصرَّح عنها — جاهزة للتسوية السنوية.') ?></div>
        <?php endif; endif; ?>
        <div class="filings-wrap"><table class="filings-tbl">
            <thead><tr>
                <th><?= $bi('Période', 'الفترة') ?></th><th><?= $bi('Saisie', 'التسجيل') ?></th><?php if ($isC): ?><th><?= $bi('Salaires déclarés : maladie', 'الأجور المصرَّحة: المرض والأمومة') ?></th><th><?= $bi('Salaires déclarés : fin de service', 'الأجور المصرَّحة: نهاية الخدمة') ?></th><th><?= $bi('Salaires déclarés : alloc. familiales', 'الأجور المصرَّحة: التعويضات العائلية') ?></th><?php endif; ?><th><?= $bi('Dû (programme)', 'المتوجّب') ?></th><th><?= $bi('Déclaré', 'المصرَّح') ?></th><th><?= $bi('Écart', 'الفرق') ?></th><?php if ($isC): ?><th><?= $bi('Majorations de retard', 'زيادات التأخير') ?></th><?php endif; ?>
                <th><?= $bi('Payé', 'المدفوع') ?></th><th><?= $bi('Écart', 'الفرق') ?></th><th><?= $bi('Reçu (date · n°)', 'الوصل (تاريخ · رقم)') ?></th><th><?= $bi('Déclaration', 'التصريح') ?></th><th><?= $bi('Reçu', 'الوصل') ?></th><th><?= $bi('État', 'الحالة') ?></th>
            </tr></thead>
            <tbody>
            <?php $tPen = 0; $tW = ['w1' => 0, 'w2' => 0, 'w3' => 0]; $anyW = false; $tD = 0; $tDec = 0; $tP = 0; $anyDec = false; $anyP = false; $tX1 = 0; $tX2 = 0; $anyX2 = false;
            foreach ($o['periods'] as $p): $d = $all[$p['key']] ?? []; $due = (int)($o['due'][$p['key']] ?? 0); $st = filingsStatus($d, (int)($p['y'] ?? $year), $p['months']);
                $dec = isset($d['declared']) ? (int)$d['declared'] : null; $pd = isset($d['paid']) ? (int)$d['paid'] : null; $pen = filingsPen($d); $tPen += $pen;
                $tD += $due; if ($dec !== null) { $tDec += $dec; $anyDec = true; } if ($pd !== null) { $tP += $pd; $anyP = true; } if ($dec !== null) $tX1 += $due - $dec; if ($dec !== null && $pd !== null) { $tX2 += $dec + $pen - $pd; $anyX2 = true; } $isCur = $p['key'] === $cur; ?>
                <tr data-filing="<?= e($p['key']) ?>" data-st="<?= $st ?>"<?= $isCur ? ' class="filing-cur"' : '' ?>>
                    <td style="white-space:nowrap;font-weight:700"><a href="<?= e($p['href']) ?>#filings"><?= $bi((string)($p['label_fr'] ?? $p['label']), (string)$p['label']) ?></a></td>
                    <td><a class="btn btn-sm <?= $d ? 'btn-warning' : 'btn-primary' ?> filing-go" href="<?= e($p['href']) ?>#filingOpen"><?= !$E ? '<i class="fas fa-eye"></i> ' . $bi('Voir', 'عرض') : ($d ? '<i class="fas fa-pen"></i> ' . $bi('Modifier', 'تعديل') : '<i class="fas fa-plus"></i> ' . $bi('Saisir', 'إدخال')) ?></a></td>
                    <?php if ($isC): foreach (['w1', 'w2', 'w3'] as $wc) { if (isset($d['lines'][$wc]) && $d['lines'][$wc] !== '') { $tW[$wc] += (int)$d['lines'][$wc]; $anyW = true; } ?><td data-w="<?= $wc ?>"><?= $wNum($d, $wc) ?></td><?php } endif; ?>
                    <td><?= $num($due) ?></td><td><?= $num($dec) ?></td><td><?= $diff($dec === null ? null : $due, $dec) ?></td><?php if ($isC): ?><td data-pen="1"><?= $num($pen ?: null) ?></td><?php endif; ?>
                    <td><?= $num($pd) ?></td><td><?= $diff($dec === null ? null : $dec + $pen, $pd) ?></td>
                    <td style="white-space:nowrap"><?= e(!empty($d['paid_date']) ? formatDate($d['paid_date']) : '') ?><?= !empty($d['receipt_no']) ? ' · <bdi dir="ltr">' . e($d['receipt_no']) . '</bdi>' : '' ?></td>
                    <td><?= $fileA($d, 'decl_file', $p['key']) ?></td><td><?= $fileA($d, 'rcpt_file', $p['key']) ?></td>
                    <td style="white-space:nowrap"><?= $stTxt[$st] ?></td>
                </tr>
            <?php endforeach; ?>
                <tr class="filings-total">
                    <td><?= $bi('Total', 'المجموع') ?> <bdi dir="ltr"><?= e((string)($o['ylab'] ?? $year)) ?></bdi></td><td></td><?php if ($isC): foreach (['w1', 'w2', 'w3'] as $wc): ?><td><?= $num($anyW ? $tW[$wc] : null) ?></td><?php endforeach; endif; ?><td><?= $num($tD) ?></td><td><?= $num($anyDec ? $tDec : null) ?></td><td><?= $diff($anyDec ? $tX1 : null, $anyDec ? 0 : null) ?></td><?php if ($isC): ?><td><?= $num($tPen ?: null) ?></td><?php endif; ?>
                    <td><?= $num($anyP ? $tP : null) ?></td><td><?= $diff($anyX2 ? $tX2 : null, $anyX2 ? 0 : null) ?></td><td colspan="4"></td>
                </tr>
            </tbody>
        </table></div>
        <p class="text-muted" style="margin:-6px 0 14px;font-size:13px"><i class="fas fa-circle-info"></i> <?= $bi('1er écart = dû − déclaré (régularisé en fin d\'année) · 2e écart = déclaré + majorations de retard − payé. Les écarts du total = périodes enregistrées seulement. Le « dû » est calculé par le programme à partir des salaires.' . ($isC ? ' « Salaires déclarés » = ce qui est écrit dans la déclaration déposée pour chaque branche, comparé par la régularisation annuelle aux salaires réels ; « — » = non enregistré.' : ''), 'الفرق الأوّل = المتوجّب − المصرَّح (هو ما يُسوّى بآخر السنة) · الفرق الثاني = المصرَّح + زيادات التأخير − المدفوع. فروق سطر المجموع = مجموع فروق الفترات المسجّلة فقط. «المتوجّب» يحسبه البرنامج من الرواتب ولا يُكتب.' . ($isC ? ' «الأجور المصرَّحة» = ما كُتب بالتصريح المقدَّم لكل فرع، وهي ما تقارنه التسوية السنوية بالأجور الفعلية؛ «—» = لم تُسجَّل.' : '')) ?></p>

        <?php if (!empty($o['wrong'])): echo $o['wrong'];
        else: $d = $all[$cur] ?? []; $curP = null; foreach ($o['periods'] as $p) if ($p['key'] === $cur) $curP = $p;
            $due = (int)($o['due'][$cur] ?? 0); $parts = $o['dueParts'][$cur] ?? null; $hasRec = (bool)$d;
            $inp = function (string $name, string $lbl, $val, $dueVal = null, string $extra = '') use ($bi) { ob_start(); ?>
                <div class="form-group"><label class="form-label"><?= $bi($lbl) ?></label>
                    <input type="text" inputmode="numeric" dir="ltr" autocomplete="off" class="form-control filing-num" name="<?= e($name) ?>" value="<?= e(filingsFmt($val)) ?>"<?= $dueVal !== null ? ' data-due="' . (int)$dueVal . '"' : '' ?><?= $extra ?>>
                    <?php if ($dueVal !== null): ?><small class="text-muted"><?= $bi('Dû', 'المتوجّب') ?>: <bdi dir="ltr"><?= filingsFmt($dueVal) ?></bdi></small><?php endif; ?></div>
            <?php return ob_get_clean(); }; ?>
        <div id="filingEdit" style="border:1px solid #cbd5e1;border-radius:10px;padding:14px 16px;background:#f8fafc;scroll-margin-top:150px">
            <div style="font-weight:800;color:#173f6f;margin-bottom:10px"><i class="fas fa-pen-to-square"></i> <?= $bi((string)($curP['label_fr'] ?? ($curP['label'] ?? $cur)), (string)($curP['label'] ?? $cur)) ?> <bdi dir="ltr"><?= e((string)($o['ylab'] ?? $year)) ?></bdi> — <?= $bi('Dû', 'المتوجّب') ?>: <bdi dir="ltr"><?= filingsFmt($due) ?></bdi> <?= $bi('L.L', 'ل.ل') ?></div>
            <?php if (!$E && !$hasRec): ?><div class="text-muted"><?= $bi('Rien n\'est encore enregistré pour cette période.', 'لم يُسجَّل شيء لهذه الفترة بعد.') ?></div><?php endif; ?>
            <?php if ($E): ?>
            <form method="POST" enctype="multipart/form-data" action="" id="filingForm" class="no-quicksave lockedit"<?= $hasRec ? '' : ' data-lock-new="1"' ?>><?php /* no-quicksave: كبسة «حفظ» الفورية بجانب الحقل كانت تتنقّل لحظة الكبس (blur ⇒ change) فتزيح الصفحة وتضيع الكبسة على «حفظ» — هنا كبسة حفظ واحدة ثابتة */ ?>
                <?= csrfField() ?>
                <input type="hidden" name="filing_do" value="save"><input type="hidden" name="f_kind" value="<?= e($kind) ?>"><input type="hidden" name="f_owner" value="<?= e($ow['key']) ?>">
                <input type="hidden" name="f_year" value="<?= (int)$year ?>"><input type="hidden" name="f_period" value="<?= e($cur) ?>">
                <?php $lines = (array)($o['lines'][$cur] ?? []); $sv = (array)($d['lines'] ?? []); ?>
                <div style="margin:0 0 8px;font-weight:700;color:#334155"><i class="fas fa-list-check"></i> <?= $bi('Déclaration détaillée, telle que calculée par le programme', 'التصريح بالتفصيل كما يطلع من البرنامج') ?>
                    <?php if (!empty($d['submitted'])): ?><span class="filing-badge"><i class="fas fa-check"></i> <?= !empty($d['asis']) ? $bi('Déposé tel quel', 'تمّ التقديم كما هو') : $bi('Déposé avec modification', 'تمّ التقديم مع تعديل') ?> — <bdi dir="ltr"><?= e((string)$d['submitted']) ?></bdi></span><?php endif; ?></div>
                <div class="filings-wrap" style="margin-bottom:10px"><table class="filings-tbl filings-lines">
                    <thead><tr><th><?= $bi('Rubrique', 'البند') ?></th><th><?= $bi('Programme', 'حسب البرنامج') ?></th><th><?= $bi('Déposé', 'المقدَّم للدولة') ?></th><th><?= $bi('Écart', 'الفرق') ?></th></tr></thead>
                    <tbody>
                    <?php foreach ($lines as $L): if (isset($L['head'])): ?>
                        <tr class="filings-grp"><td colspan="4"><?= $bi((string)$L['head']) ?></td></tr>
                    <?php continue; endif;
                        $c = $L['code']; $pv = (int)$L['val']; $calc = !empty($L['calc']);
                        $stored = $c === 'declared' ? ($d['declared'] ?? null) : ($sv[$c] ?? ($d[$c] ?? null));
                        $cv = $hasRec && $stored !== null ? (int)$stored : $pv;   // لا تسجيل بعد ⇒ أرقام البرنامج جاهزة
                        $name = in_array($c, ['b1', 'b2', 'b3', 'fp'], true) || ($c === 'declared' && !$isC) ? 'f_' . $c : 'f_l[' . $c . ']'; ?>
                        <tr<?= !empty($L['net']) ? ' class="filings-netrow"' : '' ?>>
                            <td><?= $bi((string)$L['label']) ?></td>
                            <td><bdi dir="ltr"><?= filingsFmt($pv) ?></bdi></td>
                            <td><input type="text" inputmode="numeric" dir="ltr" autocomplete="off" class="form-control filing-num<?= $calc ? ' filing-calc' : '' ?>" data-code="<?= e($c) ?>" data-due="<?= $pv ?>"<?= isset($L['sum']) ? ' data-sum="' . (int)$L['sum'] . '"' : '' ?><?= !empty($L['pen']) ? ' data-pen="' . (int)$L['pen'] . '"' : '' ?>
                                <?= $calc ? 'readonly tabindex="-1"' . ($c === 'declared' ? ' id="filingNet"' : '') : 'name="' . e($name) . '"' ?> value="<?= e(filingsFmt($cv)) ?>"></td>
                            <td class="filing-diff" data-for="<?= e($c) ?>"></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table></div>
                <input type="hidden" name="f_asis" id="filingAsIsFlag" value="0">
                <div class="form-row cols-3">
                    <?= $inp('f_paid', 'Montant payé / المبلغ المدفوع', $d['paid'] ?? null) ?>
                    <?php if ($isC): /* 💵 سعر الدولار: المحفوظ مع الوصل، وإلّا سعر البرنامج لشهر الدفع (أو آخر شهر بالفترة) */
                        $rt = (int)($d['rate'] ?? 0);
                        if ($rt <= 0) { $rm = (int)max($curP['months'] ?? [(int)date('n')]); $ry = (int)($curP['y'] ?? $year); if (!empty($d['paid_date'])) { $ry = (int)substr($d['paid_date'], 0, 4); $rm = (int)substr($d['paid_date'], 5, 2); } $rt = (int)round((float)getExchangeRate($rm, $ry)); } ?>
                    <?= $inp('f_rate', 'Taux du dollar / سعر الدولار', $rt ?: null) ?>
                    <div class="form-group"><label class="form-label"><?= $bi('Payé en dollars', 'المدفوع بالدولار') ?></label>
                        <input type="text" dir="ltr" class="form-control" id="filingUsd" readonly tabindex="-1" style="background:#eef2f7;font-weight:700" value="<?= e(filingsUsd($d['paid'] ?? null, $rt)) ?>"></div>
                    <?php endif; ?>
                    <?php if (!$isC): ?><div class="form-group"><label class="form-label"><?= $bi('Date de paiement', 'تاريخ الدفع') ?></label><input type="date" class="form-control" name="f_paid_date" value="<?= e((string)($d['paid_date'] ?? '')) ?>"></div><?php endif; ?>
                </div>
                <div class="form-row cols-3">
                    <?php if ($isC): ?><div class="form-group"><label class="form-label"><?= $bi('Date de paiement', 'تاريخ الدفع') ?></label><input type="date" class="form-control" name="f_paid_date" value="<?= e((string)($d['paid_date'] ?? '')) ?>"></div><?php endif; ?>
                    <div class="form-group"><label class="form-label"><?= $bi('N° du reçu', 'رقم الوصل') ?></label><input type="text" dir="ltr" class="form-control" name="f_receipt_no" maxlength="60" value="<?= e((string)($d['receipt_no'] ?? '')) ?>"></div>
                    <div class="form-group"><label class="form-label"><?= $bi('Note', 'ملاحظة') ?></label><input type="text" class="form-control" name="f_note" maxlength="300" value="<?= e((string)($d['note'] ?? '')) ?>"></div>
                </div>
                <div class="form-row cols-2">
                    <div class="form-group"><label class="form-label"><i class="fas fa-file-lines"></i> <?= $bi('Déclaration déposée (PDF/image)', 'التصريح المقدَّم (PDF/صورة)') ?></label>
                        <input type="file" class="form-control" name="f_decl" accept=".pdf,.jpg,.jpeg,.png">
                        <?php if (!empty($d['decl_file'])): ?><small><?= $bi('Enregistré', 'المحفوظ') ?>: <a target="_blank" href="<?= e(filingsFileUrl($kind, $ow['key'], $year, $cur, 'decl')) ?>"><?= e((string)$d['decl_file']['orig']) ?></a> · <?= e((string)$d['decl_file']['at']) ?> — <?= $bi('un nouveau fichier le remplace', 'رفع ملفّ جديد يستبدله') ?></small><?php endif; ?></div>
                    <div class="form-group"><label class="form-label"><i class="fas fa-receipt"></i> <?= $bi('Reçu de paiement (PDF/image)', 'وصل الدفع (PDF/صورة)') ?></label>
                        <input type="file" class="form-control" name="f_rcpt" accept=".pdf,.jpg,.jpeg,.png">
                        <?php if (!empty($d['rcpt_file'])): ?><small><?= $bi('Enregistré', 'المحفوظ') ?>: <a target="_blank" href="<?= e(filingsFileUrl($kind, $ow['key'], $year, $cur, 'rcpt')) ?>"><?= e((string)$d['rcpt_file']['orig']) ?></a> · <?= e((string)$d['rcpt_file']['at']) ?> — <?= $bi('un nouveau fichier le remplace', 'رفع ملفّ جديد يستبدله') ?></small><?php endif; ?></div>
                </div>
                <div style="display:flex;gap:10px;flex-wrap:wrap;align-items:center">
                    
                    <button type="submit" class="btn btn-success" id="filingSave"><i class="fas fa-floppy-disk"></i> <?= $bi('Enregistrer', 'حفظ') ?></button>
                    <button type="button" class="btn btn-success" id="filingAsIs" title="قدّمتَ التصريح للدولة بنفس أرقام البرنامج بالحرف"><i class="fas fa-check-double"></i> <?= $bi('Déposé tel quel', 'تمّ التقديم كما هو') ?></button>
                    <button type="button" class="btn btn-primary" id="filingCopyDue" title="يرجّع كل الخانات لأرقام البرنامج (بلا حفظ)"><i class="fas fa-rotate-left"></i> <?= $bi('Remettre les chiffres du programme', 'رجّع أرقام البرنامج') ?></button>
                    <?php if (!empty($d['saved'])): ?><small class="text-muted"><?= $bi('Dernier enregistrement', 'آخر حفظ') ?>: <bdi dir="ltr"><?= e((string)$d['saved']) ?></bdi><?= !empty($d['by']) ? ' — ' . e((string)$d['by']) : '' ?></small><?php endif; ?>
                </div>
            </form>
            <?php if ($hasRec): ?>
            <form method="POST" action="" style="display:inline-block;margin:10px 0 0" onsubmit="return confirm('مسح تسجيل هذه الفترة كلّه (الأرقام والملفّات المرفوعة)؟')"><?= csrfField() ?>
                <input type="hidden" name="filing_do" value="delete"><input type="hidden" name="f_kind" value="<?= e($kind) ?>"><input type="hidden" name="f_owner" value="<?= e($ow['key']) ?>"><input type="hidden" name="f_year" value="<?= (int)$year ?>"><input type="hidden" name="f_period" value="<?= e($cur) ?>">
                <button type="submit" class="btn btn-sm btn-danger" id="filingDel"><i class="fas fa-trash"></i> <?= $bi('Effacer l\'enregistrement', 'مسح التسجيل') ?></button></form>
            <?php endif; ?>
            <?php foreach (['decl' => ['decl_file', 'التصريح', 'de la déclaration'], 'rcpt' => ['rcpt_file', 'الوصل', 'du reçu']] as $w => [$slot, $nm, $nmF]): if (empty($d[$slot])) continue; ?>
            <form method="POST" action="" style="display:inline-block;margin:10px 0 0" onsubmit="return confirm('حذف ملفّ <?= $nm ?> المرفوع؟')"><?= csrfField() ?>
                <input type="hidden" name="filing_do" value="delfile"><input type="hidden" name="f_which" value="<?= $w ?>"><input type="hidden" name="f_kind" value="<?= e($kind) ?>"><input type="hidden" name="f_owner" value="<?= e($ow['key']) ?>"><input type="hidden" name="f_year" value="<?= (int)$year ?>"><input type="hidden" name="f_period" value="<?= e($cur) ?>">
                <button type="submit" class="btn btn-sm btn-danger"><i class="fas fa-trash"></i> <?= $bi('Supprimer le fichier ' . $nmF, 'حذف ملفّ ' . $nm) ?></button></form>
            <?php endforeach; ?>
            <?php elseif ($hasRec): ?>
            <div><?= $bi('Déclaré', 'المصرَّح') ?>: <b dir="ltr"><?= filingsFmt($d['declared'] ?? null) ?: '—' ?></b> · <?= $bi('Payé', 'المدفوع') ?>: <b dir="ltr"><?= filingsFmt($d['paid'] ?? null) ?: '—' ?></b><?= ($isC && filingsUsd($d['paid'] ?? null, $d['rate'] ?? 0) !== '') ? ' = <b dir="ltr">' . filingsUsd($d['paid'], $d['rate']) . ' $</b> (' . $bi('taux', 'سعر الدولار') . ' <bdi dir="ltr">' . filingsFmt($d['rate']) . '</bdi>)' : '' ?><?= !empty($d['paid_date']) ? ' · ' . e(formatDate($d['paid_date'])) : '' ?><?= !empty($d['receipt_no']) ? ' · ' . $bi('reçu', 'وصل') . ' <bdi dir="ltr">' . e($d['receipt_no']) . '</bdi>' : '' ?></div>
            <?php endif; ?>
        </div>
        <script>
        (function () {
            var f = document.getElementById('filingForm'); if (!f) return;
            var num = function (s) { s = String(s || '').replace(/[٠-٩]/g, function (c) { return '٠١٢٣٤٥٦٧٨٩'.indexOf(c); }); var neg = /^\s*-/.test(s); s = s.replace(/[^0-9]/g, ''); return s === '' ? null : (neg ? -1 : 1) * parseInt(s, 10); };
            var fmt = function (n) { return n === null ? '' : n.toLocaleString('en-US'); };
            var lines = f.querySelectorAll('.filings-lines .filing-num');
            var calc = function () {
                var tot = 0, net = 0, pen = 0;
                lines.forEach(function (el) { if (el.getAttribute('data-pen') === '1') pen += num(el.value) || 0; });
                lines.forEach(function (el) { var k = el.getAttribute('data-sum'); if (k === null) return; var v = num(el.value) || 0; if (k === '1') tot += v; net += (k === '1' ? 1 : -1) * v; });
                lines.forEach(function (el) { if (!el.classList.contains('filing-calc')) return; var cc = el.getAttribute('data-code'); el.value = fmt(cc === 'total' ? tot : cc === 'pentot' ? pen : cc === 'topay' ? net + pen : net); });
                lines.forEach(function (el) { var c = el.getAttribute('data-code'), td = f.querySelector('.filing-diff[data-for="' + c + '"]'); if (!td) return;
                    if (el.hasAttribute('data-pen')) { td.innerHTML = ''; return; }   /* زيادة التأخير ليست تعديلاً على التصريح: لا فرق ولا تلوين ولا «مع تعديل» */
                    var x = (num(el.value) || 0) - (parseInt(el.getAttribute('data-due'), 10) || 0);
                    td.innerHTML = x === 0 ? '<span style="color:#15803d;font-weight:700">=</span>' : '<b dir="ltr" style="color:#92400e">' + (x > 0 ? '+' : '−') + fmt(Math.abs(x)) + '</b>';
                    el.closest('tr').classList.toggle('filing-changed', x !== 0); });
            };
            f.querySelectorAll('.filing-num').forEach(function (el) { el.addEventListener('input', function () { var n = num(el.value); el.value = fmt(n); calc(); }); });
            /* 💵 18/12/2026: المدفوع بالدولار = المدفوع ÷ سعر الدولار — يتحسب لحاله وقت الكتابة (كسر بفاصلة، بلا أصفار زائدة) */
            var usd = document.getElementById('filingUsd'), fp = f.querySelector('[name="f_paid"]'), fr = f.querySelector('[name="f_rate"]');
            if (usd && fp && fr) { var usdCalc = function () { var p = num(fp.value), r = num(fr.value); if (p === null || !r || r <= 0) { usd.value = ''; return; }
                    var c = Math.round(p * 100 / r), neg = c < 0; c = Math.abs(c); var fx = c % 100, s = Math.floor(c / 100).toLocaleString('en-US'); if (fx) s += ',' + (fx < 10 ? '0' : '') + fx; usd.value = (neg ? '-' : '') + s; };
                fp.addEventListener('input', usdCalc); fr.addEventListener('input', usdCalc); usdCalc(); }
            var reset = function () { lines.forEach(function (el) { if (!el.classList.contains('filing-calc') && !el.hasAttribute('data-pen')) el.value = fmt(parseInt(el.getAttribute('data-due'), 10) || 0); }); calc(); };
            var cp = document.getElementById('filingCopyDue'); if (cp) cp.addEventListener('click', reset);
            var flag = document.getElementById('filingAsIsFlag'), asis = document.getElementById('filingAsIs');
            if (asis) asis.addEventListener('click', function () { reset(); if (flag) flag.value = '1'; var sb = document.getElementById('filingSave'); if (f.requestSubmit) f.requestSubmit(sb); else sb.click(); });
            f.addEventListener('submit', function (ev) { if (flag && flag.value !== '1') { var ch = f.querySelector('.filings-lines tr.filing-changed'); flag.value = ch ? '0' : '1'; } });
            calc();
        })();
        </script>
        <script>
        (function () {   /* 🔘 18/12/2026: كبسة السطر (#filingOpen) ⇒ ينزل لتسجيل الفترة ويفتحه للكتابة فوراً، بلا كبسة ثانية */
            var go = function () {
                if (location.hash !== '#filingOpen') return;
                var box = document.getElementById('filingEdit'); if (!box) return;
                var f = document.getElementById('filingForm');
                if (f && f.dataset.lockState === 'locked') { var b = f.querySelector('.lockedit-btns > button'); if (b) b.click(); }
                box.scrollIntoView({ block: 'start' });
                var i = f && f.querySelector('.filings-lines input.filing-num:not([readonly]):not([disabled])'); if (i) { try { i.focus({ preventScroll: true }); i.select(); } catch (e) {} }
            };
            /* 18/12/2026: لا ننتظر load (معاينة الـPDF داخل الصفحة تؤخّره كثيراً) — نفتح فور جهوز الصفحة ونعيد التثبيت بعد أن ينتهي حافظ موضع التمرير */
            var again = function () { [0, 250, 700, 1500, 2600].forEach(function (ms) { setTimeout(go, ms); }); };
            if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', again); else again();
            window.addEventListener('load', function () { setTimeout(go, 50); });
            window.addEventListener('hashchange', go);
        })();
        </script>
        <?php endif; ?>
        <script>
        (function () {   /* 🌐 18/12/2026 «كبست ادخال قلبت الصفحة للفرنسي»: حبّة اللغة محفوظة لكل عنوان صفحة ⇒ الانتقال لفترة ثانية من هذا القسم يحمل اللغة المختارة معه */
            document.addEventListener('click', function (ev) {
                var a = ev.target && ev.target.closest ? ev.target.closest('#filings a[href]') : null; if (!a) return;
                try {
                    var u = new URL(a.href, location.href); if (u.pathname !== location.pathname) return;
                    var ui = (document.documentElement.getAttribute('lang') || 'fr').toLowerCase().indexOf('ar') === 0 ? 'ar' : 'fr', k = 'msa_rl_pg:' + ui + ':';
                    var v = sessionStorage.getItem(k + location.pathname + location.search);
                    if (v) sessionStorage.setItem(k + u.pathname + u.search, v); else sessionStorage.removeItem(k + u.pathname + u.search);
                } catch (e) {}
            }, true);
        })();
        </script>
    </div>
</div>
    <?php return ob_get_clean();
}

/* ───────────── تجميع القسم لكل صفحة ───────────── */
/** صفحة ر10: الفصل المعروض $rq من السنة $rqy */
function filingsTaxSection(PDO $db, array $school, int $rq, int $rqy, string $baseQs): string {
    try {
        $ow = filingsTaxOwner($school);
        if (!filingsAllowed($ow['ids'])) return '';
        $qAr = [1 => 'الفصل الأوّل', 2 => 'الفصل الثاني', 3 => 'الفصل الثالث', 4 => 'الفصل الرابع'];
        $dueQ = filingsTaxDue($db, $rqy); $periods = []; $due = [];
        $lines = []; try { $lines['Q' . $rq] = filingsTaxLines(($rq < 4 ? mofQuarterEmpDataRaw($db, $rq, $rqy, '') : mofQuarterEmpData($db, $rq, $rqy, ''))['sum']); } catch (Throwable $e) {}
        for ($q = 1; $q <= 4; $q++) { $m1 = ($q - 1) * 3 + 1; $periods[] = ['key' => 'Q' . $q, 'months' => [$m1, $m1 + 1, $m1 + 2], 'label' => $qAr[$q], 'label_fr' => 'Trimestre ' . $q, 'href' => BASE_URL . 'pages/official_forms.php?form=tax_r10&rq=' . $q . '&rqy=' . $rqy . $baseQs]; $due['Q' . $q] = $dueQ[$q]; }
        return filingsBox($db, ['kind' => 'tax', 'owner' => $ow, 'year' => $rqy, 'cur' => 'Q' . $rq, 'periods' => $periods, 'due' => $due, 'lines' => $lines]);
    } catch (Throwable $e) { return ''; }   // القسم إضافي: أي خطأ فيه لا يكسر صفحة ر10
}
/** صفحتا تصريح الضمان: $isQuarter = صفحة الفصلي؛ الفترة المعروضة = $quarter أو $month من $year */
function filingsCnssSection(PDO $db, array $school, bool $isQuarter, int $year, int $month, int $quarter, string $baseQs): string {
    try {
        $ow = filingsCnssOwner($db, $school);
        if (!filingsAllowed($ow['ids'])) return '';
        $hc = filingsCnssHeadcount($db, $ow['ids']);
        $f = filingsFreq($db, $ow['key'], $hc['n']);
        if (!$f['stored'] && canEdit() && $hc['ym'] !== '') { filingsWrite($db, filingsFreqKey($ow['key']), ['init' => $f['init'], 'changes' => [], 'ack' => '']); $f['stored'] = true; }   // أوّل مرّة: تُثبَّت الدورية من القاعدة ليُكشف أيّ تغيّر لاحق
        $byM = filingsCnssDue($db, $ow['ids'], $year);
        $periods = filingsCnssPeriods($f, $year); $due = []; $parts = [];
        $U = BASE_URL . 'pages/official_forms.php?form=';
        foreach ($periods as &$p) {
            $b = ['b1' => 0, 'b2' => 0, 'b3' => 0, 'fp' => 0];
            foreach ($p['months'] as $m) { $b['b1'] += $byM[$m]['c1']; $b['b2'] += $byM[$m]['c2']; $b['b3'] += $byM[$m]['c3']; $b['fp'] += $byM[$m]['fp']; }
            $parts[$p['key']] = $b; $due[$p['key']] = $b['b1'] + $b['b2'] + $b['b3'] - $b['fp'];
            $p['href'] = $p['m'] ? ($U . 'cnss_contrib_monthly&month=' . $p['m'] . '&year=' . $year . $baseQs) : ($U . 'cnss_contrib_annual&quarter=' . $p['q'] . '&year=' . $year . $baseQs);
        }
        unset($p);
        $cur = $isQuarter ? 'Q' . $quarter : sprintf('M%02d', $month);
        $curOk = false; foreach ($periods as $p) if ($p['key'] === $cur) $curOk = true;
        $wrong = '';
        if (!$curOk) {
            $other = null; foreach ($periods as $p) if (in_array($isQuarter ? ($quarter - 1) * 3 + 1 : $month, $p['months'], true)) $other = $p;
            $wrong = '<div class="alert alert-info"><i class="fas fa-circle-info"></i> ضمان هذه المؤسّسة بهذه الفترة <b>' . ($isQuarter ? 'شهري' : 'فصلي') . '</b> — التصريح والوصل يُسجَّلان بصفحة '
                   . ($other ? '<a class="btn btn-sm btn-primary" href="' . e($other['href']) . '#filings">' . ($isQuarter ? 'التصريح الشهري' : 'التصريح الفصلي') . ' — ' . e($other['label']) . '</a>' : ($isQuarter ? 'التصريح الشهري' : 'التصريح الفصلي')) . '</div>';
        }
        /* سطر الدورية + تنبيه تغيّر العدد (لا يقلب شيئاً لحاله) */
        $now = filingsFreqNow($f); $rule = filingsFreqRule($hc['n']); $tn = ['M' => 'شهري', 'Q' => 'فصلي']; $tnF = ['M' => 'mensuelle', 'Q' => 'trimestrielle'];
        $hid = csrfField() . '<input type="hidden" name="filing_do" value="freq"><input type="hidden" name="f_kind" value="cnss"><input type="hidden" name="f_owner" value="' . e($ow['key']) . '"><input type="hidden" name="f_year" value="' . (int)$year . '">';
        $qNow = intdiv((int)date('n') - 1, 3) + 1; $qNext = $qNow === 4 ? 1 : $qNow + 1; $yNext = $qNow === 4 ? (int)date('Y') + 1 : (int)date('Y');
        $top = '<div style="display:flex;gap:10px;flex-wrap:wrap;align-items:center;margin-bottom:12px"><span><i class="fas fa-calendar-days"></i> ' . filingsBi('Périodicité', 'دورية التصريح') . ': <b>' . filingsBi($tnF[$now], $tn[$now]) . '</b> — ' . filingsBi('salariés assujettis', 'عدد الأجراء الخاضعين') . ': <b>' . (int)$hc['n'] . '</b>' . ($hc['ym'] !== '' ? ' <small class="text-muted">(' . e($hc['ym']) . ')</small>' : '') . ' <small class="text-muted">· ' . filingsBi('règle : moins de 10 = trimestrielle, 10 et plus = mensuelle', 'القاعدة: أقلّ من 10 = فصلي، 10 وما فوق = شهري') . '</small></span></div>';
        if (canEdit()) {   // تغيير الدورية بيده بأيّ وقت (مثلاً الضمان سجّلها بغير ما تقوله القاعدة)
            $oth = $now === 'M' ? 'Q' : 'M';
            $top = substr($top, 0, -6) . '<details style="margin:0"><summary class="btn btn-sm btn-primary" style="cursor:pointer"><i class="fas fa-right-left"></i> ' . filingsBi('Changer la périodicité', 'تغيير الدورية') . '</summary>'
                 . '<form method="POST" action="" style="display:flex;gap:8px;flex-wrap:wrap;align-items:end;margin:8px 0 0">' . $hid . '<input type="hidden" name="f_type" value="' . $oth . '">'
                 . '<label style="margin:0">ابتداءً من <select name="f_from_q" class="form-select" style="display:inline-block;width:auto">' . implode('', array_map(fn($q) => '<option value="' . $q . '"' . ($q === $qNext ? ' selected' : '') . '>الفصل ' . $q . '</option>', [1, 2, 3, 4])) . '</select></label>'
                 . '<input type="number" name="f_from_y" class="form-control" style="width:100px" min="2000" max="2100" value="' . $yNext . '">'
                 . '<button type="submit" class="btn btn-success"><i class="fas fa-check"></i> حوّلها إلى «' . $tn[$oth] . '»</button></form></details></div>';
        }
        if (canEdit() && $hc['ym'] !== '' && $rule !== $now && $f['ack'] !== $rule) {
            $top .= '<div class="alert alert-warning" id="filingFreqAlert" style="margin-bottom:12px"><div style="font-weight:800;margin-bottom:8px"><i class="fas fa-bell"></i> تنبيه: عدد الأجراء صار ' . (int)$hc['n'] . ' (' . ($rule === 'M' ? '10 وما فوق' : 'أقلّ من 10') . ') والدورية المسجّلة «' . $tn[$now] . '». حسب القاعدة تصير «' . $tn[$rule] . '» — القرار لك، البرنامج لا يغيّر شيئاً لحاله.</div>'
                  . '<div style="display:flex;gap:10px;flex-wrap:wrap;align-items:end">'
                  . '<form method="POST" action="" style="display:flex;gap:8px;flex-wrap:wrap;align-items:end;margin:0">' . $hid . '<input type="hidden" name="f_type" value="' . $rule . '">'
                  . '<label style="margin:0">ابتداءً من <select name="f_from_q" class="form-select" style="display:inline-block;width:auto">' . implode('', array_map(fn($q) => '<option value="' . $q . '"' . ($q === $qNext ? ' selected' : '') . '>الفصل ' . $q . '</option>', [1, 2, 3, 4])) . '</select></label>'
                  . '<input type="number" name="f_from_y" class="form-control" style="width:100px" min="2000" max="2100" value="' . $yNext . '">'
                  . '<button type="submit" class="btn btn-primary"><i class="fas fa-right-left"></i> حوّلها إلى «' . $tn[$rule] . '»</button></form>'
                  . '<form method="POST" action="" style="margin:0">' . $hid . '<input type="hidden" name="f_act" value="keep"><button type="submit" class="btn btn-success"><i class="fas fa-check"></i> أبقِها «' . $tn[$now] . '»</button></form>'
                  . '</div></div>';
        }
        $lines = []; if ($curOk) foreach ($periods as $p) if ($p['key'] === $cur) $lines[$cur] = filingsCnssLines($db, $ow['ids'], $year, $p['months']);
        return filingsBox($db, ['kind' => 'cnss', 'owner' => $ow, 'year' => $year, 'cur' => $cur, 'periods' => $periods, 'due' => $due, 'dueParts' => $parts, 'top' => $top, 'wrong' => $wrong, 'lines' => $lines]);
    } catch (Throwable $e) { return ''; }   // القسم إضافي: أي خطأ فيه لا يكسر صفحة التصريح
}

/* ───────────── 🏛️ 17/12/2026 — التسوية السنوية تقرأ المصرَّح عنه فعلاً («لازم متل ضريبة الدخل نحط كل شهر للمؤسسة الشهرية وكل فصل للفصلية قيمة المبالغ المصرح عنها قبل»)
 *  المصدر الواحد = تسجيلات «التصريح والوصل» نفسها (lines: w1 المرض · w2 نهاية الخدمة · w3 العائلي)؛ فترة غير مسجّلة ⇒ رقم البرنامج.
 *  التصريح على رقم صاحب العمل كلّه ⇒ يُطبَّق فقط حين تكون كل مدارسه العاملة مختارة. ───────────── */
/** خانات التسوية ⇐ [كود الأجور، كود الاشتراك] */
function filingsTaswiyaMap(): array { return ['fin' => ['w2', 'b2'], 'fam' => ['w3', 'b3'], 'mal' => ['w1', 'b1']]; }
/** نسب الفروع الثلاثة بشهر */
function filingsTaswiyaRates(int $m, int $y): array { return ['fin' => rateFrac('end_of_service_rate', $m, $y, 8.5), 'fam' => rateFrac('family_compensation_rate', $m, $y, 6), 'mal' => cnssTotalFrac($m, $y)]; }
/** $monthly = أجور البرنامج شهراً بشهر (cnssTaswiyaData). يعيد: ok/why/owner/need · rows[key,label,months,prog,dec|null,href] · monthly (12 شهراً، الفصل بشهره الأخير) · tot · n (المسجَّل) */
function filingsTaswiya(PDO $db, int $fy, array $selIds, array $monthly): array {
    $selIds = array_map('intval', $selIds); $K = ['fin', 'fam', 'mal']; $zero = ['fin' => 0, 'fam' => 0, 'mal' => 0];
    $o = ['ok' => false, 'why' => '', 'owner' => null, 'need' => [], 'rows' => [], 'monthly' => $monthly, 'tot' => $zero, 'n' => 0];
    $f = ['init' => 'M', 'changes' => []]; $rec = [];
    $rows = $selIds ? $db->query("SELECT * FROM schools WHERE id IN (" . implode(',', $selIds) . ")")->fetchAll(PDO::FETCH_ASSOC) : [];
    $owners = []; foreach ($rows as $s) { $w = filingsCnssOwner($db, $s); $owners[$w['key']] = $w; }
    if (count($owners) > 1) $o['why'] = 'numbers';
    elseif ($owners) {
        $ow = $o['owner'] = reset($owners); $f = filingsFreq($db, $ow['key'], filingsCnssHeadcount($db, $ow['ids'])['n']);
        $act = array_map('intval', $db->query("SELECT id FROM schools WHERE is_active = 1 AND id IN (" . implode(',', $ow['ids']) . ")")->fetchAll(PDO::FETCH_COLUMN));
        if (array_diff($act, $selIds)) { $o['why'] = 'partial'; $o['need'] = $act; } else { $o['ok'] = true; $rec = filingsYear($db, 'cnss', $ow['key'], $fy); }
    }
    foreach ($monthly as $m => $_) $o['monthly'][$m] = $zero;
    foreach (filingsCnssPeriods($f, $fy) as $p) {
        $prog = $zero; foreach ($p['months'] as $m) foreach ($K as $k) $prog[$k] += (int)($monthly[$m][$k] ?? 0);
        $d = $rec[$p['key']] ?? []; $l = (array)($d['lines'] ?? []); $dec = null; $rt = filingsTaswiyaRates($p['months'][0], $fy);
        foreach (filingsTaswiyaMap() as $k => [$w, $b]) {
            $v = $l[$w] ?? null; $bv = $l[$b] ?? ($d[$b] ?? null);
            if ($v === null && $bv !== null && $rt[$k] > 0) $v = (int)round($bv / $rt[$k]);   // سُجّل الاشتراك وحده
            if ($v !== null) $dec[$k] = (int)$v;
        }
        if ($dec === null && count($p['months']) === 3) {   // سُجّلت أشهره الثلاثة قبل أن يختار «فصلي» ⇒ مجموعها
            $sum = $zero; $c3 = 0; foreach ($p['months'] as $m) { $lm = (array)($rec[sprintf('M%02d', $m)]['lines'] ?? []); if (!isset($lm['w1'], $lm['w2'], $lm['w3'])) break; $c3++; foreach (filingsTaswiyaMap() as $k => [$w]) $sum[$k] += (int)$lm[$w]; }
            if ($c3 === 3) $dec = $sum;
        }
        if ($dec !== null) { $dec += $zero; $o['n']++; }
        $use = $dec ?? $prog; $last = max($p['months']); foreach ($p['months'] as $m) if ($m !== $last) $o['monthly'][$m]['vide'] = 1;   // فصلي: الشهران الأوّلان فاضيان كما بملفّاتهم (كسارة/عبرا 2024-2025)
        foreach ($K as $k) { $o['monthly'][$last][$k] += $use[$k]; $o['tot'][$k] += $use[$k]; }
        $o['rows'][] = ['key' => $p['key'], 'label' => $p['label'], 'months' => $p['months'], 'prog' => $prog, 'dec' => $dec, 'use' => $use, 'own' => !empty($l),
            'href' => BASE_URL . 'pages/official_forms.php?form=' . ($p['m'] ? 'cnss_contrib_monthly&month=' . $p['m'] : 'cnss_contrib_annual&quarter=' . $p['q']) . '&year=' . $fy . ($o['owner'] ? '&school_id=' . (int)$o['owner']['ids'][0] : '')];
    }
    return $o;
}
/** حفظ المصرَّح من صفحة التسوية بنفس تسجيلات «التصريح والوصل» (المدفوع والملفّات لا تُمسّ). يُحفظ ما تغيّر فقط؛ f_rest=1 ⇒ والباقي غير المسجَّل كما هو بالبرنامج (الفترات المنتهية). */
function filingsTaswiyaSave(PDO $db, string $owner, int $year, string $back): void {
    $ids = filingsOwnerIds($db, 'cnss', $owner); $act = $ids ? array_map('intval', $db->query("SELECT id FROM schools WHERE is_active = 1 AND id IN (" . implode(',', $ids) . ")")->fetchAll(PDO::FETCH_COLUMN)) : [];
    $T = filingsTaswiya($db, $year, $act ?: $ids, cnssTaswiyaData($db, $year, $act ?: $ids)['monthly']); $in = (array)($_POST['t'] ?? []); $rest = !empty($_POST['f_rest']); $row = (string)($_POST['f_row'] ?? ''); $del = !empty($_POST['f_del']); $n = 0;   // f_row = سطر واحد (إدخال/تعديل/مسح)
    if ($T['ok']) foreach ($T['rows'] as $r) {
        $v = []; $empty = true; foreach (['fin', 'fam', 'mal'] as $k) { $x = filingsNum($in[$r['key']][$k] ?? ''); if ($x !== null) $empty = false; $v[$k] = (int)$x; }
        if ($row !== '' ? $r['key'] !== $row : !$rest) continue;
        if ($del) $empty = true; elseif ($rest) { $v = $r['use']; $empty = false; } elseif (!isset($in[$row])) continue;
        $ended = sprintf('%04d-%02d', $year, max($r['months'])) < date('Y-m'); $same = $v === $r['use'];
        if ($empty ? $r['dec'] === null : ($rest ? ($r['dec'] !== null || !$ended || array_sum($r['prog']) <= 0) : ($same && $r['dec'] !== null))) continue;
        $key = filingsKey('cnss', $owner, $year, $r['key']); $d = filingsRead($db, $key); $old = $d;
        if ($empty) unset($d['lines'], $d['b1'], $d['b2'], $d['b3'], $d['fp'], $d['declared'], $d['asis'], $d['submitted']);   // تفريغ الخانات الثلاث = إلغاء التسجيل
        else {
            $pl = []; foreach (filingsCnssLines($db, $ids, $year, $r['months']) as $x) if (isset($x['code']) && in_array($x['code'], filingsLineCodes('cnss'), true)) $pl[$x['code']] = (int)$x['val'];
            $l = (array)($d['lines'] ?? []) + $pl; $rt = filingsTaswiyaRates($r['months'][0], $year);
            foreach (filingsTaswiyaMap() as $k => [$w, $b]) {
                if ($r['dec'] !== null && $v[$k] === $r['dec'][$k]) continue;   // خانة لم تتغيّر: اشتراكها المسجَّل يبقى
                $l[$w] = $v[$k];
                $l[$b] = $v[$k] === $r['prog'][$k] ? $pl[$b] : (($k === 'mal' && cnssRegSplit($r['months'][0], $year) && $pl[$w] > 0) ? (int)round($v[$k] * $pl[$b] / $pl[$w]) : (int)round($v[$k] * $rt[$k]));
            }
            $d['lines'] = $l; foreach (['b1', 'b2', 'b3', 'fp'] as $c) $d[$c] = (int)($l[$c] ?? 0);
            $d['declared'] = $d['b1'] + $d['b2'] + $d['b3'] - $d['fp']; $d['asis'] = array_intersect_key($l, $pl) == $pl ? 1 : 0; if (empty($d['submitted'])) $d['submitted'] = date('Y-m-d H:i');
        }
        $d['by'] = (string)($_SESSION['full_name'] ?? $_SESSION['username'] ?? ''); $d['saved'] = date('Y-m-d H:i');
        filingsWrite($db, $key, $d); $n++;
        try { logAudit('update', 'settings', 0, json_encode($old, JSON_UNESCAPED_UNICODE), $key . ' ' . json_encode($d, JSON_UNESCAPED_UNICODE)); } catch (Throwable $e) {}
    }
    $_SESSION['flash_success'] = $n ? ($del ? 'Effacé / انمسح' : "Enregistré / انحفظ المصرَّح عنه ($n)") : 'Aucun changement / ما في شي تغيّر'; header('Location: ' . $back); exit;
}
/** قسم إدخال المصرَّح عنه تحت التسوية (لا يُطبع) */
function filingsTaswiyaBox(array $T, int $fy): string {
    if (!$T['ok']) {
        if ($T['why'] !== 'partial') return '';
        return '<div class="alert alert-warning no-print" id="tasDecl" style="margin-top:12px"><i class="fas fa-circle-info"></i> التصريح للضمان واحد لكل المدارس يلّي إلها نفس الرقم. لتعبّي المصرَّح عنه وتنحسب التسوية عليه، لازم تختارها كلّها مع بعضها. '
             . (function_exists('cnssSchoolGroups') ? '<button type="button" class="btn btn-primary btn-sm" onclick="tsPick([' . implode(',', $T['need']) . ']);document.querySelector(\'.ts-school\').form.submit()"><i class="fas fa-school"></i> Toutes les écoles du numéro / كل مدارس الرقم (' . count($T['need']) . ')</button>' : '') . '</div>';
    }
    $ow = $T['owner']; $E = canEdit() && filingsAllowed($ow['ids']); $H = ['fin' => 'Fin de service / نهاية الخدمة', 'fam' => 'Allocations familiales / التعويضات العائلية', 'mal' => 'Maladie-maternité / المرض والأمومة'];
    $left = count($T['rows']) - $T['n']; $ty = array_unique(array_map(fn($r) => $r['key'][0], $T['rows'])); $ty = count($ty) === 1 ? reset($ty) : ''; ob_start(); ?>
<style>#tasDecl{scroll-margin-top:200px}#tasDecl table{width:100%;border-collapse:collapse;font-size:14px}#tasDecl th{background:#f1f5f9;color:#173f6f;padding:8px;border:1px solid #dbe3ee;text-align:center}#tasDecl td{padding:6px 8px;border:1px solid #e2e8f0;text-align:center;vertical-align:middle}#tasDecl small{display:block;color:#64748b}#tasDecl input.tas-num{text-align:center;min-width:140px}#tasDecl tr.tas-diff td{background:#fff6d6}#tasDecl .tas-tot td{font-weight:800;background:#eef4fb}</style>
<div class="card no-print" id="tasDecl" style="max-width:1180px;margin:18px auto 0">
    <div class="card-header"><h3><span dir="ltr"><i class="fas fa-file-signature"></i> Salaires déjà déclarés à la CNSS — <?= (int)$fy ?></span>
        <div style="font-size:0.85em;font-weight:600;opacity:0.9">الأجور المصرَّح عنها للضمان — <?= e($ow['label']) ?><?= $ow['number'] !== '' ? ' · <bdi dir="ltr">' . e($ow['number']) . '</bdi>' : '' ?></div></h3></div>
    <div class="card-body">
        <div id="tasFreq" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin-bottom:12px"><b>Déclaration / التصريح:</b>
            <?php foreach (['M' => 'Mensuelle / شهري', 'Q' => 'Trimestrielle / فصلي'] as $tk => $tn): if ($ty === $tk || !$E): if ($ty === $tk): ?><span class="btn btn-success" style="pointer-events:none"><i class="fas fa-check"></i> <?= $tn ?></span><?php endif; else: ?>
            <form method="POST" action="" class="no-quicksave" style="margin:0"><?= csrfField() ?><input type="hidden" name="filing_do" value="freq"><input type="hidden" name="f_act" value="year"><input type="hidden" name="f_kind" value="cnss"><input type="hidden" name="f_owner" value="<?= e($ow['key']) ?>"><input type="hidden" name="f_year" value="<?= (int)$fy ?>"><input type="hidden" name="f_type" value="<?= $tk ?>"><button type="submit" class="btn btn-primary"><?= $tn ?></button></form>
            <?php endif; endforeach; ?></div>
        <form method="POST" action="" id="tasForm" class="no-quicksave"><?= csrfField() ?>
            <input type="hidden" name="filing_do" value="taswiya"><input type="hidden" name="f_kind" value="cnss"><input type="hidden" name="f_owner" value="<?= e($ow['key']) ?>"><input type="hidden" name="f_year" value="<?= (int)$fy ?>"><input type="hidden" name="f_rest" id="tasRest" value="0"><input type="hidden" name="f_row" id="tasRow" value=""><input type="hidden" name="f_del" id="tasDel" value="0">
            <div style="overflow-x:auto"><table>
                <thead><tr><th>Période / الفترة</th><?php foreach ($H as $t): ?><th><?= e($t) ?></th><?php endforeach; ?><th>État / الحالة</th><?php if ($E): ?><th></th><?php endif; ?></tr></thead>
                <tbody>
                <?php foreach ($T['rows'] as $r): $st = $r['dec'] === null ? 'غير مسجَّل — رقم البرنامج' : ($r['dec'] == $r['prog'] ? 'مسجَّل كما هو' : 'مسجَّل — فيه فرق'); ?>
                <tr data-tas="<?= e($r['key']) ?>"<?= $r['dec'] !== null && $r['dec'] != $r['prog'] ? ' class="tas-diff"' : '' ?>>
                    <td style="white-space:nowrap;font-weight:700"><a href="<?= e($r['href']) ?>#filings" title="التصريح والوصل لهذه الفترة"><?= e($r['label']) ?></a></td>
                    <?php foreach ($H as $k => $t): ?><td><b dir="ltr" class="tas-ro"<?= $r['dec'] === null ? ' style="color:#94a3b8"' : '' ?>><?= filingsFmt($r['use'][$k]) ?></b><?php if ($E): ?><input type="text" inputmode="numeric" dir="ltr" autocomplete="off" class="form-control tas-num" style="display:none" disabled data-k="<?= $k ?>" name="t[<?= e($r['key']) ?>][<?= $k ?>]" value="<?= e(filingsFmt($r['use'][$k])) ?>"><?php endif; ?><small>البرنامج: <bdi dir="ltr"><?= filingsFmt($r['prog'][$k]) ?></bdi></small></td><?php endforeach; ?>
                    <td style="white-space:nowrap"><?= $st ?></td>
                    <?php if ($E): ?><td style="white-space:nowrap">
                        <button type="button" class="btn btn-sm btn-primary tas-open"><i class="fas fa-<?= $r['dec'] === null ? 'plus' : 'pen' ?>"></i> <?= $r['dec'] === null ? 'Nouveau / إدخال' : 'Modifier / تعديل' ?></button>
                        <button type="submit" class="btn btn-sm btn-success tas-save" style="display:none"><i class="fas fa-floppy-disk"></i> Enregistrer / حفظ</button>
                        <button type="button" class="btn btn-sm btn-secondary tas-cancel" style="display:none"><i class="fas fa-xmark"></i> Annuler / إلغاء</button>
                        <?php if ($r['own']): ?><button type="submit" class="btn btn-sm btn-danger tas-del"><i class="fas fa-trash"></i> Effacer / مسح</button><?php endif; ?></td><?php endif; ?>
                </tr>
                <?php endforeach; ?>
                <tr class="tas-tot"><td>Total / المجموع</td><?php foreach ($H as $k => $t): ?><td><bdi dir="ltr" class="tas-sum" data-k="<?= $k ?>"><?= filingsFmt($T['tot'][$k]) ?></bdi></td><?php endforeach; ?><td></td><?php if ($E): ?><td></td><?php endif; ?></tr>
                </tbody></table></div>
            <?php if ($E && $left > 0): ?><div style="display:flex;gap:10px;flex-wrap:wrap;align-items:center;margin-top:12px">
                <button type="submit" class="btn btn-primary" id="tasRestBtn" title="يسجّل الفترات المنتهية غير المسجّلة بأرقام البرنامج"><i class="fas fa-check-double"></i> Le reste déclaré tel quel / الباقي تصرّح عنه كما هو</button>
            </div><?php endif; ?>
        </form>
    </div>
</div>
<script>(function(){var f=document.getElementById('tasForm');if(!f)return;var num=function(s){s=String(s||'').replace(/[٠-٩]/g,function(c){return '٠١٢٣٤٥٦٧٨٩'.indexOf(c);}).replace(/[^0-9]/g,'');return s===''?null:parseInt(s,10);},$=function(i){return document.getElementById(i);};
var sum=function(){['fin','fam','mal'].forEach(function(k){var t=0;f.querySelectorAll('.tas-num[data-k="'+k+'"]').forEach(function(x){t+=num(x.value)||0;});f.querySelector('.tas-sum[data-k="'+k+'"]').textContent=t.toLocaleString('en-US');});};
var set=function(tr,on){tr.querySelectorAll('.tas-num').forEach(function(i){if(!on)i.value=i.defaultValue;i.disabled=!on;i.style.display=on?'':'none';});tr.querySelectorAll('.tas-ro,.tas-open,.tas-del').forEach(function(x){x.style.display=on?'none':'';});tr.querySelectorAll('.tas-save,.tas-cancel').forEach(function(x){x.style.display=on?'':'none';});};
f.addEventListener('input',function(ev){var i=ev.target;if(!i.classList.contains('tas-num'))return;var n=num(i.value);i.value=n===null?'':n.toLocaleString('en-US');sum();});
f.addEventListener('click',function(ev){var b=ev.target.closest('button');if(!b)return;var tr=b.closest('tr[data-tas]');$('tasRow').value=tr?tr.getAttribute('data-tas'):'';$('tasRest').value=b.id==='tasRestBtn'?'1':'0';$('tasDel').value=b.classList.contains('tas-del')?'1':'0';
if(b.classList.contains('tas-open')){f.querySelectorAll('tr[data-tas]').forEach(function(x){if(x!==tr)set(x,false);});set(tr,true);sum();var i=tr.querySelector('.tas-num');i.focus();i.select();}
else if(b.classList.contains('tas-cancel')){set(tr,false);sum();}
else if(b.classList.contains('tas-del')){if(!confirm('مسح المصرَّح عنه لهذه الفترة؟'))ev.preventDefault();}
else if(b.id==='tasRestBtn'){if(!confirm('تسجيل كل الفترات المنتهية غير المسجّلة بأرقام البرنامج؟'))ev.preventDefault();}});})();</script>
<?php return (string)ob_get_clean();
}

/* ───────────── 🏛️ 17/12/2026 صندوق التعويضات: «التصريح والوصل» داخل صفحة المحسومات الفصلية — كل مدرسة لوحدها، على السنة المدرسية (ف1 = ت1–ك1) ───────────── */
/** أشهر فصل الصندوق وسنته الميلادية */
function filingsEocQuarter(int $q, int $sy0): array { return $q === 1 ? [[10, 11, 12], $sy0] : [[($q - 2) * 3 + 1, ($q - 2) * 3 + 2, ($q - 2) * 3 + 3], $sy0 + 1]; }
/** أرقام البيان الفصلي لمدارس محدّدة: ['n','e6' المحسومات الفصلية,'add' نصف راتب + درجة,'sch' مساهمة المدرسة] */
function filingsEocParts(PDO $db, array $ids, int $sy0, int $q): array {
    [$ms, $y] = filingsEocQuarter($q, $sy0); $in = implode(',', array_map('intval', $ids)); if ($in === '') return ['n' => 0, 'e6' => 0, 'add' => 0, 'sch' => 0];
    [$yf, $yp] = yearEmploymentFilter($sy0 . '-' . ($sy0 + 1), 'e.');
    $st = $db->prepare("SELECT COUNT(DISTINCT CASE WHEN (ms.caisse_amount_lbp + ms.eoc_grade_lbp) > 0 THEN e.id END) n, COALESCE(SUM(ms.caisse_amount_lbp),0) e6, COALESCE(SUM(ms.eoc_grade_lbp),0) `add`, COALESCE(SUM(ms.school_eoc_6_lbp),0) sch
        FROM monthly_salaries ms JOIN employees e ON e.id = ms.employee_id WHERE " . empTypeAtSql('e.', 'ms.school_year') . " = 'enseignant_titulaire' AND e.is_deleted = 0" . $yf . "
          AND ms.year = ? AND ms.month IN (" . implode(',', $ms) . ") AND (ms.base_plus_echelon_lbp > 0 OR ms.net_salary_lbp > 0 OR ms.total_due_lbp > 0) AND e.school_id IN ($in)");
    $st->execute(array_merge($yp, [$y])); return array_map('intval', $st->fetch(PDO::FETCH_ASSOC) ?: ['n' => 0, 'e6' => 0, 'add' => 0, 'sch' => 0]);
}
function filingsEocLines(array $v): array {
    return [
        ['code' => 'n', 'label' => "Nombre d'enseignants / عدد الأساتذة", 'val' => $v['n'], 'cnt' => 1],
        ['code' => 'e6', 'label' => 'Retenues trimestrielles / المحسومات الفصلية', 'val' => $v['e6'], 'sum' => 1],
        ['code' => 'add', 'label' => 'Demi-salaire et échelons / نصف الراتب والدرجة', 'val' => $v['add'], 'sum' => 1],
        ['code' => 'sch', 'label' => "Contribution de l'école / مساهمة المدرسة", 'val' => $v['sch'], 'sum' => 1],
        ['code' => 'declared', 'label' => 'Total général / المجموع العام', 'val' => $v['e6'] + $v['add'] + $v['sch'], 'calc' => 1, 'net' => 1],
    ];
}
function filingsEocHref(int $sid, int $sy0, int $q): string { return BASE_URL . 'pages/official_forms.php?form=eoc_quarterly&quarter=' . ($q === 1 ? 4 : $q - 1) . '&school_year=' . $sy0 . '-' . ($sy0 + 1) . '&school_id=' . $sid; }
/** $calQ = مفتاح الصفحة الميلادي (4 = ت1–ك1 = الفصل الأوّل) */
function filingsEocSection(PDO $db, int $calQ, string $schoolYear): string {
    try {
        $ids = activeSchoolIds() ?: allActiveSchoolIdsCached(); $sy0 = (int)substr($schoolYear, 0, 4); $q = $calQ === 4 ? 1 : $calQ + 1; $parts = [];
        if (count($ids) !== 1) {   // بيان واحد لكل مدرسة ⇒ يختار المدرسة
            $h = ''; foreach (allSchools() as $s) if (in_array((int)$s['id'], $ids, true) && filingsAllowed([(int)$s['id']]) && array_sum(filingsEocParts($db, [(int)$s['id']], $sy0, $q)) > 0) $h .= '<a class="btn btn-sm btn-primary" href="' . e(filingsEocHref((int)$s['id'], $sy0, $q)) . '#filings">' . e((string)($s['name_ar'] ?: $s['name_fr'])) . '</a> ';
            return $h === '' ? '' : '<div class="card no-print" id="filings" style="max-width:1180px;margin:18px auto 0"><div class="card-header"><h3>Déclaration &amp; reçu / التصريح والوصل</h3></div><div class="card-body"><div style="margin-bottom:10px">لكل مدرسة بيانها — اختر المدرسة:</div><div style="display:flex;gap:8px;flex-wrap:wrap">' . $h . '</div></div></div>';
        }
        $sid = (int)reset($ids); if (!filingsAllowed([$sid])) return '';
        $s = $db->query("SELECT * FROM schools WHERE id = " . $sid)->fetch(PDO::FETCH_ASSOC); if (!$s) return '';
        $qAr = [1 => 'الفصل الأوّل', 2 => 'الفصل الثاني', 3 => 'الفصل الثالث', 4 => 'الفصل الرابع']; $periods = []; $due = [];
        for ($i = 1; $i <= 4; $i++) {
            [$ms, $y] = filingsEocQuarter($i, $sy0); $parts[$i] = filingsEocParts($db, [$sid], $sy0, $i);
            $due['Q' . $i] = $parts[$i]['e6'] + $parts[$i]['add'] + $parts[$i]['sch'];
            $periods[] = ['key' => 'Q' . $i, 'months' => $ms, 'y' => $y, 'label' => $qAr[$i], 'href' => filingsEocHref($sid, $sy0, $i)];
        }
        return filingsBox($db, ['kind' => 'eoc', 'owner' => ['key' => 'S' . $sid, 'ids' => [$sid], 'label' => (string)($s['name_ar'] ?: $s['name_fr']), 'number' => (string)($s['caisse_number'] ?? ''), 'names' => []],
            'year' => $sy0, 'ylab' => $schoolYear, 'cur' => 'Q' . $q, 'periods' => $periods, 'due' => $due, 'lines' => ['Q' . $q => filingsEocLines($parts[$q])]]);
    } catch (Throwable $e) { return ''; }   // القسم إضافي: أي خطأ فيه لا يكسر الصفحة
}

/* ───────────── ⚖️📋 17/12/2026 «كل شهر بدنا نحط المبالغ اللي قدمناها… لازم يكون في لائحة تطلع شو في فرق شهري او فصلي او سنوي» ─────────────
 *  المتوجّب (رقم البرنامج) × المصرَّح عنه (المسجَّل بقسم «التصريح والوصل») لكل مؤسّسة، للضمان وصندوق التعويضات والمالية.
 *  المتوجّب = المصرَّح عنه + الفرق + غير المسجَّل بعد — دائماً. مصدر واحد للشاشة والإكسل. */
function filingsEcartParams(): array {
    $k = ['cnss' => 'الضمان', 'eoc' => 'صندوق التعويضات', 'tax' => 'المالية'];
    $kinds = isset($_GET['kinds_set']) ? array_values(array_intersect(array_keys($k), (array)($_GET['kinds'] ?? []))) : array_keys($k);
    $v = in_array($_GET['v'] ?? '', ['month', 'quarter', 'year'], true) ? $_GET['v'] : 'year';
    $y = (int)($_GET['year'] ?? date('Y')); if ($y < 2000 || $y > 2100) $y = (int)date('Y');
    $m = max(1, min(12, (int)($_GET['month'] ?? date('n')))); $q = max(1, min(4, (int)($_GET['q'] ?? ceil($m / 3))));
    $sy = $_GET['school_year'] ?? activeSchoolYear(); if (!preg_match('/^\d{4}-\d{4}$/', (string)$sy)) $sy = currentSchoolYear();
    if ($v === 'month') $t = ['fr' => monthName($m, 'fr') . ' ' . $y, 'ar' => monthName($m, 'ar') . ' ' . $y];
    elseif ($v === 'quarter') $t = ['fr' => monthName($q * 3 - 2, 'fr') . ' – ' . monthName($q * 3, 'fr') . ' ' . $y, 'ar' => monthName($q * 3 - 2, 'ar') . ' – ' . monthName($q * 3, 'ar') . ' ' . $y];
    else $t = ['fr' => 'Année ' . $y, 'ar' => 'سنة ' . $y];
    return ['kinds' => $kinds, 'names' => $k, 'v' => $v, 'year' => $y, 'month' => $m, 'q' => $q, 'sy' => $sy, 'title' => $t];
}
/** ضريبة كل فصل كما حسبها البرنامج، لكل مدرسة، بسؤال واحد لكل فصل: [school_id => [1..4 => مبلغ]] — نفس شروط ر10 (mofQuarterAgg) */
function filingsTaxRawBySchool(PDO $db, int $y): array {
    static $memo = []; if (isset($memo[$y])) return $memo[$y]; $out = [];
    for ($q = 1; $q <= 4; $q++) {
        [$yf, $yp] = yearEmploymentFilter($q === 4 ? $y . '-' . ($y + 1) : ($y - 1) . '-' . $y, 'e.');
        $st = $db->prepare("SELECT e.school_id sid, SUM(ms.income_tax_lbp) t FROM employees e JOIN monthly_salaries ms ON ms.employee_id = e.id WHERE e.is_deleted = 0 AND e.tax_subject = 1" . $yf . "
            AND ms.year = ? AND ms.month BETWEEN " . ($q * 3 - 2) . " AND " . ($q * 3) . " AND (ms.base_plus_echelon_lbp > 0 OR ms.net_salary_lbp > 0 OR ms.total_due_lbp > 0) GROUP BY e.school_id");
        $st->execute(array_merge($yp, [$y])); foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) $out[(int)$r['sid']][$q] = (int)$r['t'];
    }
    return $memo[$y] = $out;
}
/** يعيد [kind => [['label','per','due','dec','diff','unrec','n','rec','href'], …]] */
function filingsEcartRows(PDO $db, array $P, array $ids): array {
    $out = []; $y = $P['year']; $now = date('Y-m'); $short = function_exists('duesSchoolShortNames') ? duesSchoolShortNames() : []; $S = [];
    foreach (allSchools() as $s) if (in_array((int)$s['id'], $ids, true) && filingsAllowed([(int)$s['id']])) $S[(int)$s['id']] = $s;
    $ord = array_flip(array_keys($short)); uksort($S, fn($a, $b) => [$ord[$a] ?? 999, $a] <=> [$ord[$b] ?? 999, $b]);
    $nm = fn(int $id) => isset($short[$id]) ? $short[$id][0] . ' / ' . $short[$id][1] : (string)($S[$id]['name_fr'] ?? '') . ' / ' . (string)($S[$id]['name_ar'] ?? '');
    $qN = fn(int $q) => 'Trimestre ' . $q . ' / الفصل ' . $q; $U = BASE_URL . 'pages/official_forms.php?form=';
    $wantM = $P['v'] === 'month' ? [$P['month']] : ($P['v'] === 'quarter' ? [$P['q'] * 3 - 2, $P['q'] * 3 - 1, $P['q'] * 3] : range(1, 12));
    $push = function (string $kind, string $label, array $ps) use (&$out, $P, $now) {
        $r = ['label' => $label, 'per' => '', 'due' => 0, 'dec' => 0, 'diff' => 0, 'unrec' => 0, 'n' => 0, 'rec' => 0, 'href' => '']; $todo = '';
        foreach ($ps as $p) {
            if ($p['dec'] === null && $P['v'] !== 'month' && $p['ym'] > $now) continue;   // فترة لم تبدأ بعد لا تُطلب
            $r['n']++; $r['due'] += $p['due']; $r['href'] = $p['href']; $r['per'] = $p['label'];
            if ($p['dec'] === null) { $r['unrec'] += $p['due']; if ($todo === '') $todo = $p['href']; } else { $r['rec']++; $r['dec'] += $p['dec']; $r['diff'] += $p['due'] - $p['dec']; }
        }
        if (!$r['n'] || (!$r['due'] && !$r['rec'])) return;
        if ($todo !== '') $r['href'] = $todo;   // الكبسة تفتح أوّل فترة غير مسجّلة
        if ($r['n'] > 1) $r['per'] = $P['v'] === 'year' ? ($kind === 'eoc' ? $P['sy'] : 'Année ' . $P['year'] . ' / سنة ' . $P['year']) : $P['title']['fr'] . ' / ' . $P['title']['ar'];
        $out[$kind][] = $r;
    };
    $dec = fn(array $all, string $k) => isset($all[$k]['declared']) ? (int)$all[$k]['declared'] : null;
    foreach ($P['kinds'] as $kind) {
        $out[$kind] = [];
        if ($kind === 'cnss') {
            $seen = [];
            foreach ($S as $sid => $s) {
                $ow = filingsCnssOwner($db, $s); if (isset($seen[$ow['key']]) || !filingsAllowed($ow['ids'])) continue; $seen[$ow['key']] = 1;
                $f = filingsFreq($db, $ow['key'], filingsCnssHeadcount($db, $ow['ids'])['n']); $by = filingsCnssDue($db, $ow['ids'], $y); $all = filingsYear($db, 'cnss', $ow['key'], $y); $ps = [];
                foreach (filingsCnssPeriods($f, $y) as $p) {
                    if (!array_intersect($p['months'], $wantM)) continue;
                    $d = 0; foreach ($p['months'] as $m) $d += $by[$m]['c1'] + $by[$m]['c2'] + $by[$m]['c3'] - $by[$m]['fp'];
                    $ps[] = ['label' => $p['m'] ? monthName($p['m'], 'fr') . ' / ' . monthName($p['m'], 'ar') : $qN($p['q']), 'ym' => sprintf('%04d-%02d', $y, $p['months'][0]), 'due' => $d, 'dec' => $dec($all, $p['key']),
                             'href' => ($p['m'] ? $U . 'cnss_contrib_monthly&month=' . $p['m'] : $U . 'cnss_contrib_annual&quarter=' . $p['q']) . '&year=' . $y . '&school_id=' . $sid];
                }
                $e0 = cnssEmployerSchool($s); $push('cnss', count($ow['ids']) > 1 ? (string)($e0['name_fr'] ?: $s['name_fr']) . ' / ' . $ow['label'] : $nm($sid), $ps);
            }
        } elseif ($kind === 'eoc') {
            $sy0 = $P['v'] === 'year' ? (int)substr($P['sy'], 0, 4) : ($wantM[0] >= 10 ? $y : $y - 1);
            $qs = $P['v'] === 'year' ? [1, 2, 3, 4] : [$wantM[0] >= 10 ? 1 : (int)ceil($wantM[0] / 3) + 1];
            foreach ($S as $sid => $s) {
                $all = filingsYear($db, 'eoc', 'S' . $sid, $sy0); $ps = [];
                foreach ($qs as $q) {
                    [$ms, $cy] = filingsEocQuarter($q, $sy0); $v = filingsEocParts($db, [$sid], $sy0, $q);
                    $ps[] = ['label' => $qN($q), 'ym' => sprintf('%04d-%02d', $cy, $ms[0]), 'due' => $v['e6'] + $v['add'] + $v['sch'], 'dec' => $dec($all, 'Q' . $q), 'href' => filingsEocHref($sid, $sy0, $q)];
                }
                $push('eoc', $nm($sid), $ps);
            }
        } else {
            $qs = $P['v'] === 'year' ? [1, 2, 3, 4] : [(int)ceil($wantM[0] / 3)]; $old = $GLOBALS['msa_school_override'] ?? null; $taxR = filingsTaxRawBySchool($db, $y);
            try {
                foreach ($S as $sid => $s) {
                    $GLOBALS['msa_school_override'] = [$sid]; $all = filingsYear($db, 'tax', 'S' . $sid, $y); $ps = [];
                    $raw = ($taxR[$sid] ?? []) + [1 => 0, 2 => 0, 3 => 0, 4 => 0]; if (!array_sum($raw) && !$all) continue;
                    foreach ($qs as $q) {
                        $d = $raw[$q];   // نفس متوجّب صفحة ر10؛ ف4 = فصله + التسوية السنوية + فروق الفصول المقدَّمة (بالعرض السنوي لا تُضاف: ظاهرة بخانة الفرق، فيبقى المجموع = ضريبة السنة)
                        if ($q === 4 && $y >= 2026 && $raw[4]) $d += (int)mofYearEmpData($db, $y, '')['sum']['tax'] - array_sum($raw);
                        if ($q === 4 && $P['v'] !== 'year') for ($i = 1; $i <= 3; $i++) { $l = (array)($all['Q' . $i]['lines'] ?? []); if (isset($l['paid_tot'], $l['tb'], $l['net'], $l['declared'])) $d += $raw[$i] - (int)$l['declared']; }
                        $ps[] = ['label' => $qN($q), 'ym' => sprintf('%04d-%02d', $y, $q * 3 - 2), 'due' => $d, 'dec' => $dec($all, 'Q' . $q), 'href' => $U . 'tax_r10&rq=' . $q . '&rqy=' . $y . '&school_id=' . $sid];
                    }
                    $push('tax', $nm($sid), $ps);
                }
            } finally { if ($old === null) unset($GLOBALS['msa_school_override']); else $GLOBALS['msa_school_override'] = $old; }
        }
    }
    return $out;
}
function filingsEcartState(array $r): string { return $r['rec'] === 0 ? 'Non enregistré / غير مسجَّل' : ($r['rec'] < $r['n'] ? 'Enregistré ' . $r['rec'] . ' sur ' . $r['n'] . ' / مسجَّل ' . $r['rec'] . ' من ' . $r['n'] : ($r['diff'] ? 'Écart / فيه فرق' : 'Conforme / مطابق')); }

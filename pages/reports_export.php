<?php
/**
 * تصدير تقارير reports.php إلى Excel/Word حقيقي (.xlsx/.docx) — رسمي ومنظّم على A4.
 * نفس استعلامات وأعمدة reports.php، عبر مولّد ReportTable (بلا مكتبات خارجية).
 *   ?report=<type>&format=xlsx|docx&month=&year=&school_year=&emp_type=&cols[]=
 */
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/report_helpers.php';
require_once __DIR__ . '/../includes/report_export.php';
require_once __DIR__ . '/../includes/filings.php';
requireLogin();

$db = getDB();
$report = $_GET['report'] ?? '';
$format = in_array($_GET['format'] ?? 'xlsx', ['docx', 'pdf'], true) ? $_GET['format'] : 'xlsx';
$month = (int)($_GET['month'] ?? date('n'));
$year = (int)($_GET['year'] ?? date('Y'));
$schoolYear = $_GET['school_year'] ?? activeSchoolYear();
if ($schoolYear === 'all') $schoolYear = currentSchoolYear();

$schoolSql = reportSchoolSql('ms.school_id');
$schoolSqlEmp = reportSchoolSql('e.school_id');
$multi = reportIsMultiSchool();
$school = reportHeaderSchool(); // 🏫 المدرسة المشيّكة بمنتقي التقرير (لا مبدّل الأعلى) — null عند عدّة مدارس
$periodSchoolYear = ($month >= 10) ? ($year . '-' . ($year + 1)) : (($year - 1) . '-' . $year);
msaTypeYear((isset($_GET['month']) || !isset($_GET['school_year'])) ? $periodSchoolYear : $schoolYear);   // 🔁 الفئة بصفة السنة المعروضة
[$empYearFilter, $empYearParams] = yearEmploymentFilter($periodSchoolYear, 'e.');
[$annualEmpFilter, $annualEmpParams] = yearEmploymentFilter($schoolYear, 'e.');

// 🧑‍🏫 فلترا الفئة والضريبة الموحّدان (مطابقان لـreports.php): الملاك/المتعاقدون/الموظفون/الكل
// + خاضع للضريبة/لا يخضع/الكل — يسريان على استعلام كل تقرير مصدَّر وعنوانه (الملف = الشاشة).
// ☑️ (2026-09-25) الفئة = خانات تشييك (المصدر الواحد empTypeSelection) — الملف = الشاشة
$empTypeState = empTypeSelection();
$empTypeSel = (!$empTypeState['all'] && count($empTypeState['sel']) === 1) ? $empTypeState['sel'][0] : '';
$taxSubSel = in_array($_GET['tax_sub'] ?? '', ['1', '0'], true) ? $_GET['tax_sub'] : '';
$empTypeSql = empTypeSqlFrom($db, $empTypeState)
            . ($taxSubSel !== '' ? " AND e.tax_subject = " . (int)$taxSubSel : '');
$empTypeTitle = (empTypeTitleFrom($empTypeState) !== '' ? (' — ' . empTypeTitleFrom($empTypeState)) : '')
              . ($taxSubSel !== '' ? ($taxSubSel === '1' ? ' — الخاضعون للضريبة' : ' — غير الخاضعين للضريبة') : '');

$nm = function ($r) { return empFullNameAr($r); };
$catTitle = fn($t) => empCategoryTitle($t);

// عمود المدرسة (في وضع عدة مدارس)
$schCol = $multi;

$rep = null;

if ($report === 'monthly_summary') {
    $st = $db->prepare("SELECT e.first_name_fr,e.last_name_fr,e.first_name_ar,e.last_name_ar, e.father_name_ar, e.father_name_fr," . empTypeAtSql('e.') . " AS employee_type,e.school_id," . familyDedSelectCols('e') . ",ms.*
        FROM monthly_salaries ms JOIN employees e ON e.id=ms.employee_id
        WHERE ms.year=? AND ms.month=? AND e.is_deleted=0 AND (ms.base_plus_echelon_lbp>0 OR ms.net_salary_lbp>0 OR ms.total_due_lbp>0)" . $schoolSql . $empYearFilter . $empTypeSql . "
        ORDER BY e.school_id, FIELD(" . empTypeAtSql('e.') . ",'enseignant_titulaire','enseignant_contractuel','employe'), REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(COALESCE(NULLIF(e.first_name_ar,''),e.first_name_fr),'أ','ا'),'إ','ا'),'آ','ا'),'ى','ي'),'ة','ه')");
    $st->execute(array_merge([$year, $month], $empYearParams));
    $data = $st->fetchAll();

    $rep = new ReportTable('كشف الرواتب الشهري — ' . monthName($month, 'ar') . ' ' . $year . $empTypeTitle, true);
    $rep->schoolHeader($school);
    $head = ['#']; if ($schCol) $head[] = 'المدرسة';
    // الأعمدة تتبع زرّ «الراتب المركّب يشمل» — العمود غير المختار يُخفى (متل الشاشة)
    $head = array_merge($head, ['الاسم', 'الفئة', 'الدرجة', 'أساس الراتب', 'قيمة الدرجة', 'الراتب بعد التدرّج']);
    $w = $schCol ? [5, 18, 26, 14, 8, 16, 14, 18] : [5, 28, 14, 8, 16, 14, 18];
    if (salaryCompHas('extra')) { $head[] = 'الأجر الإضافي'; $w[] = 14; }
    if (salaryCompHas('aide'))  { $head[] = 'مكافأة ومساعدة'; $w[] = 14; }
    $head[] = 'الراتب المركّب (' . salaryCompLabel() . ')'; $w[] = 18;
    // 👨‍👩‍👧 التنزيل العائلي (حصّة الشهر) ثم الخاضع بعد حسمه قبل الضريبة — كالشاشة (2026-09-15)
    $head = array_merge($head, [contribLbl('الضمان', 'cnss_employee_rate', $month, $year), contribLbl('الصندوق', 'eoc_employee_rate', $month, $year), 'درجة / نصف راتب (إلى الصندوق)', 'التنزيل العائلي (حصّة الشهر)', 'الراتب الخاضع (بعد حسم التنزيل)', 'الضريبة', 'الصافي', 'تعويض عائلي']);
    $w = array_merge($w, [14, 14, 14, 14, 16, 12, 16, 14]);
    if (netFamColShown()) { $head[] = 'الصافي + التعويض العائلي'; $w[] = 18; } // 👨‍👩‍👧➕ موجود (بالمبلغ أو فارغاً) / غير موجود (2026-09-20)
    if (transportColShown()) { $head[] = 'تعويض النقل'; $w[] = 14; } // 🚌 موجود (بالمبلغ أو فارغاً) / غير موجود
    if (dueColShown()) { $head[] = 'الإجمالي المتوجب'; $w[] = 18; } // 💰 موجود (بالمبلغ أو فارغاً) / غير موجود
    $rep->head($head);
    $rep->widths($w);

    $z = ['base' => 0, 'ech' => 0, 'bpe' => 0, 'extra' => 0, 'aide' => 0, 'composed' => 0, 'cnss' => 0, 'caisse' => 0, 'eocg' => 0, 'fded' => 0, 'txb' => 0, 'tax' => 0, 'net' => 0, 'fam' => 0, 'tr' => 0, 'tot' => 0];
    $G = $z; $cur = null; $sub = $z; $subN = 0; $rn = 0;
    $emit = function ($label, $a, $n) use ($rep, $schCol) {
        // محاذاة الأعمدة: بعد (#,[school],name,type,grade) تبدأ الأرقام
        $pad = $schCol ? 5 : 4; $row = array_fill(0, $pad, ''); $row[$pad - 1] = 'مجموع ' . $label . ' — العدد: ' . $n;
        $row = array_merge($row, [$a['base'], $a['ech'], $a['bpe']]);
        if (salaryCompHas('extra')) $row[] = $a['extra'];
        if (salaryCompHas('aide'))  $row[] = $a['aide'];
        $row[] = $a['composed'];
        $row = array_merge($row, [$a['cnss'], $a['caisse'], $a['eocg'], $a['fded'], $a['txb'], $a['tax'], $a['net'], $a['fam']]);
        if (netFamColShown()) $row[] = netFamColMode() === 'amount' ? $a['net'] + $a['fam'] : '';
        if (transportColShown()) $row[] = salaryCompHas('transport') ? $a['tr'] : '';
        if (dueColShown()) $row[] = dueColMode() === 'amount' ? $a['tot'] : '';
        $rep->totalRow($row);
    };
    foreach ($data as $r) {
        if ($cur !== null && $r['employee_type'] !== $cur) { $emit($catTitle($cur), $sub, $subN); $sub = $z; $subN = 0; }
        if ($r['employee_type'] !== $cur) { $cur = $r['employee_type']; $rep->sectionRow($catTitle($cur)); }
        $tr = (int)$r['transport_lbp'];
        $msFded = familyDedMonthShare($r, (int)$month, (int)$year); // حصّة الشهر من التنزيل العائلي (المصدر الواحد)
        $v = ['base' => (int)$r['base_salary_lbp'], 'ech' => (int)$r['echelon_value_lbp'], 'bpe' => (int)$r['base_plus_echelon_lbp'], 'extra' => extraWageLbp($r), 'aide' => aideCompLbp($r), 'composed' => composedSalaryLbp($r), 'eocg' => (int)$r['eoc_grade_lbp'], 'cnss' => (int)$r['cnss_amount_lbp'], 'caisse' => (int)$r['caisse_amount_lbp'], 'fded' => $msFded, 'txb' => taxableAfterFamilyDed($r, $msFded), 'tax' => (int)$r['income_tax_lbp'], 'net' => (int)$r['net_salary_lbp'], 'fam' => (int)$r['family_allowance_lbp'], 'tr' => $tr, 'tot' => dueShownLbp($r)];
        foreach ($v as $k => $val) { $sub[$k] += $val; $G[$k] += $val; }
        $subN++; $rn++;
        $row = [$rn]; if ($schCol) $row[] = schoolNameById($r['school_id']);
        $row = array_merge($row, [$nm($r) . empBadgesText($r, $db, $periodSchoolYear), employeeTypeLabel($r['employee_type']), gradeDisplay($r['employee_type'], $r['grade_at_month']), $v['base'], $v['ech'], $v['bpe']]);
        if (salaryCompHas('extra')) $row[] = $v['extra'];
        if (salaryCompHas('aide'))  $row[] = $v['aide'];
        $row[] = $v['composed'];
        $row = array_merge($row, [$v['cnss'], $v['caisse'], $v['eocg'], $v['fded'], $v['txb'], $v['tax'], $v['net'], $v['fam']]);
        if (netFamColShown()) $row[] = netFamColMode() === 'amount' ? $v['net'] + $v['fam'] : '';
        if (transportColShown()) $row[] = salaryCompHas('transport') ? $v['tr'] : '';
        if (dueColShown()) $row[] = dueColMode() === 'amount' ? $v['tot'] : '';
        $rep->row($row);
    }
    if ($data) { $emit($catTitle($cur), $sub, $subN); $emit('الإجمالي العام', $G, $rn); }
    // 🆕 (2026-09-23) ملفات ناقصة (موظفو السنة بلا راتب محسوب) — أسماء فقط تحت المجاميع، لا تدخل بأي مجموع
    $incRows = incompleteEmployeesRows($db, $periodSchoolYear, $schoolSqlEmp, $empTypeSql);
    if ($incRows) {
        $rep->sectionRow('⚠️ ملفات ناقصة — بلا راتب محسوب (العدد: ' . count($incRows) . ') — أكمل الملف ثم احسب الراتب');
        foreach ($incRows as $ie) {
            $rn++; $row = [$rn]; if ($schCol) $row[] = schoolNameById($ie['school_id']);
            $row = array_merge($row, [$nm($ie) . empBadgesText($ie, $db, $periodSchoolYear), employeeTypeLabel($ie['employee_type']), gradeDisplay($ie), incompleteFileText($ie, $db, $periodSchoolYear)]);
            $rep->row($row);
        }
    }

} elseif ($report === 'cnss_summary') {
    $st = $db->prepare("SELECT " . empTypeAtSql('e.') . " AS employee_type,e.first_name_fr,e.last_name_fr,e.first_name_ar,e.last_name_ar, e.father_name_ar, e.father_name_fr,e.nssf_number,e.birth_date,e.school_id,ms.base_salary_lbp,ms.base_plus_echelon_lbp,ms.transport_lbp,ms.cnss_amount_lbp,ms.school_cnss_8_lbp,ms.school_family_comp_6_lbp,ms.school_end_of_service_8_5_lbp,ms.family_allowance_lbp,ms.extra_lbp,ms.prime_fixe_lbp,ms.prime_fixe_usd_law,ms.aide_complementaire_lbp
        FROM monthly_salaries ms JOIN employees e ON e.id=ms.employee_id
        WHERE ms.year=? AND ms.month=? AND e.is_deleted=0 AND (ms.base_plus_echelon_lbp>0 OR ms.net_salary_lbp>0 OR ms.total_due_lbp>0) AND e.cnss_subject=1" . $schoolSql . $empYearFilter . $empTypeSql . "
        ORDER BY e.school_id, FIELD(" . empTypeAtSql('e.') . ",'enseignant_titulaire','enseignant_contractuel','employe'), REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(COALESCE(NULLIF(e.first_name_ar,''),e.first_name_fr),'أ','ا'),'إ','ا'),'آ','ا'),'ى','ي'),'ة','ه')");
    $st->execute(array_merge([$year, $month], $empYearParams));
    $data = $st->fetchAll();
    $rep = new ReportTable('كشف اشتراكات الضمان — ' . monthName($month, 'ar') . ' ' . $year . $empTypeTitle, true);
    // 🏛️ ترويسة كشف الضمان باسم صاحب العمل لدى الصندوق (25-82-043 ⇒ الجمعية)
    $rep->schoolHeader(cnssEmployerSchool($school));
    $head = ['#']; if ($schCol) $head[] = 'المدرسة';
    $head = array_merge($head, ['رقم الضمان', 'الاسم', 'أساس الراتب']);
    if (salaryCompHas('extra')) $head[] = 'الأجر الإضافي';
    if (salaryCompHas('aide'))  $head[] = 'مكافأة ومساعدة';
    $head[] = 'الراتب المركّب (' . salaryCompLabel() . ')';
    // 🛡️ (2026-11-08) + التعويضات العائلية 6٪ ونهاية الخدمة 8.5٪ (الموظف الخاضع لقانون العمل فقط؛ الأستاذ «—») + مجموع حصّة المدرسة — كالشاشة
    $head = array_merge($head, ['وعاء الضمان', contribLbl('الأجير', 'cnss_employee_rate', $month, $year), contribLbl('المدرسة', 'cnss_employer_rate', $month, $year),
                                contribLbl('التعويضات العائلية', 'family_compensation_rate', $month, $year), contribLbl('نهاية الخدمة', 'end_of_service_rate', $month, $year), 'مجموع حصّة المدرسة',
                                'مجموع الاشتراكات المستحقة', 'تعويضات عائلية مدفوعة', 'الباقي المتوجب للصندوق']); // 🧾 (2026-11-18) كالشاشة
    $rep->head($head);
    $z = ['base' => 0, 'extra' => 0, 'aide' => 0, 'composed' => 0, 'cnss' => 0, 'school' => 0, 'fam6' => 0, 'eos85' => 0, 'schtot' => 0, 'due' => 0, 'fapaid' => 0, 'rest' => 0]; $G = $z; $cur = null; $sub = $z; $subN = 0; $rn = 0;
    $pad = $schCol ? 4 : 3;
    $emit = function ($label, $a, $n) use ($rep, $pad) {
        $row = array_fill(0, $pad, ''); $row[$pad - 1] = 'مجموع ' . $label . ' — العدد: ' . $n;
        $row[] = $a['base'];
        if (salaryCompHas('extra')) $row[] = $a['extra'];
        if (salaryCompHas('aide'))  $row[] = $a['aide'];
        $naC = $label !== 'المجموع العام' && !$a['fam6'] && !$a['eos85']; // مجموع فئة أساتذة ⇒ «—» كصفوفها
        $row = array_merge($row, [$a['composed'], '', $a['cnss'], $a['school'], $naC ? '—' : $a['fam6'], $naC ? '—' : $a['eos85'], $a['schtot'], $a['due'], $naC ? '—' : $a['fapaid'], $a['rest']]);
        $rep->totalRow($row);
    };
    foreach ($data as $r) {
        if ($cur !== null && $r['employee_type'] !== $cur) { $emit($catTitle($cur), $sub, $subN); $sub = $z; $subN = 0; }
        if ($r['employee_type'] !== $cur) { $cur = $r['employee_type']; $rep->sectionRow($catTitle($cur)); }
        $isEmpl = $cur === 'employe';
        $base = (int)$r['base_salary_lbp']; $ex = extraWageLbp($r); $ai = aideCompLbp($r); $comp = composedSalaryLbp($r); $cnss = (int)$r['cnss_amount_lbp']; $sch = (int)$r['school_cnss_8_lbp'];
        $fam6 = $isEmpl ? (int)$r['school_family_comp_6_lbp'] : 0; $eos85 = $isEmpl ? (int)$r['school_end_of_service_8_5_lbp'] : 0; $schtot = $sch + $fam6 + $eos85;
        $due = $cnss + $schtot; $faPaid = $isEmpl ? (int)$r['family_allowance_lbp'] : 0;
        foreach (['base' => $base, 'extra' => $ex, 'aide' => $ai, 'composed' => $comp, 'cnss' => $cnss, 'school' => $sch, 'fam6' => $fam6, 'eos85' => $eos85, 'schtot' => $schtot, 'due' => $due, 'fapaid' => $faPaid, 'rest' => $due - $faPaid] as $k => $val) { $sub[$k] += $val; $G[$k] += $val; }
        $subN++; $rn++;
        $row = [$rn]; if ($schCol) $row[] = schoolNameById($r['school_id']);
        $row = array_merge($row, [cnssWithBirthYear($r['nssf_number'], $r['birth_date']), $nm($r) . empBadgesText($r, $db, $periodSchoolYear), $base]);
        if (salaryCompHas('extra')) $row[] = $ex;
        if (salaryCompHas('aide'))  $row[] = $ai;
        $row = array_merge($row, [$comp, ($cnss ? (int)round($cnss / 0.03) : 0), $cnss, $sch, $isEmpl ? $fam6 : '—', $isEmpl ? $eos85 : '—', $schtot, $due, $isEmpl ? $faPaid : '—', $due - $faPaid]);
        $rep->row($row);
    }
    if ($data) { $emit($catTitle($cur), $sub, $subN); $emit('المجموع العام', $G, $rn); }

} elseif ($report === 'dues_summary') {
    // 🧾🏫 (2026-11-18) المتوجّبات حسب المدرسة — نفس مصدر الشاشة (duesParams + duesRows)
    // 🗓️💱 (2026-11-20) لكل جهة فترتها وسعرها: رأس كل عمود يحملهما حين تختلف الجهات · الضمان «حسب المؤسّسة» ⇒ عمود «فترة الضمان» لكل مدرسة
    $P = duesParams(); $dRows = duesRows($db, $P); $dK = $P['kinds']; $dLab = duesKinds(); $dMulti = count($dK) > 1; $dC = $P['cfg'];
    $dLabAr = fn($kk) => ($dC[$kk]['label_all'] ?? $dC[$kk]['label'])['ar'];
    $dAuto = in_array('cnss', $dK, true) && $dC['cnss']['per'] === 'auto';
    $rep = new ReportTable('المتوجّبات حسب المدرسة' . ($P['uniform'] ? ' — ' . $P['label']['ar'] . ' — 1 $ = ' . nfc($P['rate'], 2) . ' ل.ل'
        : ' — ' . implode(' · ', array_map(fn($kk) => $dLab[$kk] . ': ' . $dLabAr($kk) . ' (سعر الدولار ' . nfc($dC[$kk]['rate'], 2) . ')', $dK))), false);
    $rep->schoolHeader($school);
    $head = ['#', 'المدرسة'];
    foreach ($dK as $kk) { $head[] = $dLab[$kk] . ' (ل.ل)' . ($P['uniform'] ? '' : ' — ' . ($kk === 'cnss' && $dAuto ? $dC['cnss']['label']['ar'] . ' (* فصلي: ' . $dC['cnss']['qcfg']['short']['ar'] . ')' : ($dC[$kk]['short']['ar'] ?? $dLabAr($kk)))); $head[] = $dLab[$kk] . ' ($)' . ($P['uniform'] ? '' : ' — سعر الدولار ' . nfc($dC[$kk]['rate'], 2)); }   // صيغة عربية: «1 $ = …» تنقلب بورقة من اليمين
    if ($dMulti) { $head[] = 'المجموع (ل.ل)'; $head[] = 'المجموع ($)'; }
    $rep->head($head);
    $dT = array_fill_keys($dK, 0); $dTu = array_fill_keys($dK, 0.0); $dG = 0; $dGu = 0.0; $rn = 0;
    foreach ($dRows as $r) {
        $row = [++$rn, $r['fr'] . ' / ' . $r['ar'] . (($dAuto && !empty($r['cnss_q'])) ? ' *' : '')]; $rowT = 0; $rowU = 0.0;   // * = مؤسّسة ضمانها فصلي (الفصل مكتوب برأس عمود الضمان) — علامة قصيرة حتى لا يتّسع عمود المدرسة فتنقسم الورقة
        foreach ($dK as $kk) { $v = (int)$r[$kk]; $u = round($v / $dC[$kk]['rate'], 2); $dT[$kk] += $v; $dTu[$kk] += $u; $rowT += $v; $rowU += $u; $row[] = $v ?: ''; $row[] = $v ? $u : ''; }
        if ($dMulti) { $dG += $rowT; $dGu += $rowU; $row[] = $rowT ?: ''; $row[] = $rowT ? round($P['uniform'] ? $rowT / $P['rate'] : $rowU, 2) : ''; }
        $rep->row($row);
    }
    if ($dRows && $dK) {
        $row = ['', 'المجموع'];
        foreach ($dK as $kk) { $row[] = $dT[$kk]; $row[] = round($P['uniform'] ? $dT[$kk] / $dC[$kk]['rate'] : $dTu[$kk], 2); }
        if ($dMulti) { $row[] = $dG; $row[] = round($P['uniform'] ? $dG / $P['rate'] : $dGu, 2); }
        $rep->totalRow($row);
    }

} elseif ($report === 'ecarts') {
    // ⚖️📋 (17/12/2026) الفروقات: المتوجّب والمصرَّح عنه — نفس مصدر الشاشة (filingsEcartRows)
    $P = filingsEcartParams(); $eR = filingsEcartRows($db, $P, array_map('intval', selectedReportSchoolIds() ?: allActiveSchoolIdsCached())); $arOf = fn($x) => trim((string)(explode(' / ', (string)$x, 2)[1] ?? $x));
    $rep = new ReportTable('الفروقات: المتوجّب والمصرَّح عنه — ' . $P['title']['ar'], false); $rep->schoolHeader($school);
    $rep->head(['#', 'الجهة', 'المؤسّسة', 'الفترة', 'المتوجّب (ل.ل)', 'المصرَّح عنه (ل.ل)', 'الفرق (ل.ل)', 'غير مسجَّل بعد (ل.ل)', 'الحالة']);
    foreach ($P['kinds'] as $kk) {
        $T = ['due' => 0, 'dec' => 0, 'diff' => 0, 'unrec' => 0]; $rn = 0;
        foreach ($eR[$kk] as $r) { foreach ($T as $k => $_) $T[$k] += $r[$k]; $rep->row([++$rn, $P['names'][$kk], $arOf($r['label']), $arOf($r['per']), $r['due'], $r['rec'] ? $r['dec'] : '', $r['rec'] ? $r['diff'] : '', $r['unrec'] ?: '', $arOf(filingsEcartState($r))]); }
        if ($rn) $rep->totalRow(['', 'مجموع ' . $P['names'][$kk], '', '', $T['due'], $T['dec'], $T['diff'], $T['unrec'], '']);
    }

} elseif ($report === 'tax_summary') {
    $st = $db->prepare("SELECT " . empTypeAtSql('e.') . " AS employee_type,e.first_name_fr,e.last_name_fr,e.first_name_ar,e.last_name_ar, e.father_name_ar, e.father_name_fr,e.finance_ministry_number,e.school_id,e.social_status,e.spouse_works,e.payment_months_per_year,COALESCE(e.apply_family_deduction,1) afd,COALESCE(e.grant_spouse_addition,0) gsa,COALESCE(e.grant_children_addition,0) gca,e.id eid,ms.base_salary_lbp,ms.base_plus_echelon_lbp,ms.transport_lbp,ms.income_tax_lbp,ms.taxable_base_lbp,ms.extra_lbp,ms.prime_fixe_lbp,ms.prime_fixe_usd_law,ms.aide_complementaire_lbp
        FROM monthly_salaries ms JOIN employees e ON e.id=ms.employee_id
        WHERE ms.year=? AND ms.month=? AND e.is_deleted=0 AND (ms.base_plus_echelon_lbp>0 OR ms.net_salary_lbp>0 OR ms.total_due_lbp>0) AND e.tax_subject=1" . $schoolSql . $empYearFilter . $empTypeSql . "
        ORDER BY e.school_id, FIELD(" . empTypeAtSql('e.') . ",'enseignant_titulaire','enseignant_contractuel','employe'), REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(COALESCE(NULLIF(e.first_name_ar,''),e.first_name_fr),'أ','ا'),'إ','ا'),'آ','ا'),'ى','ي'),'ة','ه')");
    $st->execute(array_merge([$year, $month], $empYearParams));
    $data = $st->fetchAll();
    // عمود «التنزيل العائلي» (2026-08-06): المصدر الوحيد familyDedMonthShare (report_helpers) — حصّة الشهر
    // (السنوي ÷ 12)، يتبع زرّ ملفه والزوج العامل، ثم «الخاضع» = بعد حسم الحصّة
    $fdOf = fn($r) => familyDedMonthShare($r, (int)$month, (int)$year);
    $rep = new ReportTable('كشف ضريبة الدخل — ' . monthName($month, 'ar') . ' ' . $year . $empTypeTitle, true);
    $rep->schoolHeader($school);
    $head = ['#']; if ($schCol) $head[] = 'المدرسة';
    $head = array_merge($head, ['رقم المالية', 'الاسم', 'أساس الراتب']);
    if (salaryCompHas('extra')) $head[] = 'الأجر الإضافي';
    if (salaryCompHas('aide'))  $head[] = 'مكافأة ومساعدة';
    $head[] = 'الراتب المركّب (' . salaryCompLabel() . ')';
    $head = array_merge($head, ['التنزيل العائلي (حصّة الشهر)', 'الراتب الخاضع (بعد حسم التنزيل)', 'ضريبة الدخل']);
    $rep->head($head);
    $z = ['base' => 0, 'extra' => 0, 'aide' => 0, 'composed' => 0, 'txb' => 0, 'fded' => 0, 'tax' => 0]; $G = $z; $cur = null; $sub = $z; $subN = 0; $rn = 0;
    $pad = $schCol ? 4 : 3;
    $emit = function ($label, $a, $n) use ($rep, $pad) {
        $row = array_fill(0, $pad, ''); $row[$pad - 1] = 'مجموع ' . $label . ' — العدد: ' . $n;
        $row[] = $a['base'];
        if (salaryCompHas('extra')) $row[] = $a['extra'];
        if (salaryCompHas('aide'))  $row[] = $a['aide'];
        $row = array_merge($row, [$a['composed'], $a['fded'], $a['txb'], $a['tax']]);
        $rep->totalRow($row);
    };
    foreach ($data as $r) {
        if ($cur !== null && $r['employee_type'] !== $cur) { $emit($catTitle($cur), $sub, $subN); $sub = $z; $subN = 0; }
        if ($r['employee_type'] !== $cur) { $cur = $r['employee_type']; $rep->sectionRow($catTitle($cur)); }
        $base = (int)$r['base_salary_lbp']; $ex = extraWageLbp($r); $ai = aideCompLbp($r); $comp = composedSalaryLbp($r);
        // التنزيل المعروض بحدّ الراتب الخاضع (ما بيصير نيغاتيف — قاعدة المستخدم + دليل المالية ص55) — داخل familyDedMonthShare
        $fded = $fdOf($r); $txb = taxableAfterFamilyDed($r, $fded); $tax = (int)$r['income_tax_lbp'];
        foreach (['base' => $base, 'extra' => $ex, 'aide' => $ai, 'composed' => $comp, 'fded' => $fded, 'txb' => $txb, 'tax' => $tax] as $k => $val) { $sub[$k] += $val; $G[$k] += $val; }
        $subN++; $rn++;
        $row = [$rn]; if ($schCol) $row[] = schoolNameById($r['school_id']);
        $row = array_merge($row, [$r['finance_ministry_number'], $nm($r) . empBadgesText($r, $db, $periodSchoolYear), $base]);
        if (salaryCompHas('extra')) $row[] = $ex;
        if (salaryCompHas('aide'))  $row[] = $ai;
        $row = array_merge($row, [$comp, $fded, $txb, $tax]);
        $rep->row($row);
    }
    if ($data) { $emit($catTitle($cur), $sub, $subN); $emit('المجموع العام', $G, $rn); }

} elseif ($report === 'eoc_summary') {
    $st = $db->prepare("SELECT e.first_name_fr,e.last_name_fr,e.first_name_ar,e.last_name_ar,e.father_name_ar,e.father_name_fr,e.caisse_number,e.school_id,ms.base_salary_lbp,ms.base_plus_echelon_lbp,ms.transport_lbp,ms.caisse_amount_lbp,ms.eoc_grade_lbp,ms.school_eoc_6_lbp,ms.extra_lbp,ms.prime_fixe_lbp,ms.prime_fixe_usd_law,ms.aide_complementaire_lbp
        FROM monthly_salaries ms JOIN employees e ON e.id=ms.employee_id
        WHERE ms.year=? AND ms.month=? AND e.is_deleted=0 AND (ms.base_plus_echelon_lbp>0 OR ms.net_salary_lbp>0 OR ms.total_due_lbp>0) AND " . empTypeAtSql('e.') . "='enseignant_titulaire'" . $schoolSql . $empYearFilter . "
        ORDER BY e.school_id, REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(COALESCE(NULLIF(e.first_name_ar,''),e.first_name_fr),'أ','ا'),'إ','ا'),'آ','ا'),'ى','ي'),'ة','ه')");
    $st->execute(array_merge([$year, $month], $empYearParams));
    $data = $st->fetchAll();
    $rep = new ReportTable('كشف صندوق التعويضات — ' . monthName($month, 'ar') . ' ' . $year, true);
    $rep->schoolHeader($school);
    $head = ['#']; if ($schCol) $head[] = 'المدرسة';
    $head = array_merge($head, ['رقم الصندوق', 'الاسم', 'أساس الراتب']);
    if (salaryCompHas('extra')) $head[] = 'الأجر الإضافي';
    if (salaryCompHas('aide'))  $head[] = 'مكافأة ومساعدة';
    $head[] = 'الراتب المركّب (' . salaryCompLabel() . ')';
    $head = array_merge($head, [contribLbl('الأجير', 'eoc_employee_rate', $month, $year), 'درجة/نصف راتب', contribLbl('المدرسة', 'eoc_employer_rate', $month, $year)]);
    $rep->head($head);
    $T = ['base' => 0, 'extra' => 0, 'aide' => 0, 'composed' => 0, 'caisse' => 0, 'grade' => 0, 'school' => 0]; $rn = 0;
    foreach ($data as $r) {
        $base = (int)$r['base_salary_lbp']; $ex = extraWageLbp($r); $ai = aideCompLbp($r); $comp = composedSalaryLbp($r); $ca = (int)$r['caisse_amount_lbp']; $gr = (int)$r['eoc_grade_lbp']; $sc = (int)$r['school_eoc_6_lbp'];
        $T['base'] += $base; $T['extra'] += $ex; $T['aide'] += $ai; $T['composed'] += $comp; $T['caisse'] += $ca; $T['grade'] += $gr; $T['school'] += $sc; $rn++;
        $row = [$rn]; if ($schCol) $row[] = schoolNameById($r['school_id']);
        $row = array_merge($row, [$r['caisse_number'], empFullNameAr($r) . empBadgesText($r, $db, $periodSchoolYear), $base]); // 👨 الاسم الثلاثي بلوائح الصندوق (2026-10-08)
        if (salaryCompHas('extra')) $row[] = $ex;
        if (salaryCompHas('aide'))  $row[] = $ai;
        $row = array_merge($row, [$comp, $ca, ($gr > 0 ? $gr : '—'), $sc]);
        $rep->row($row);
    }
    if ($data) {
        $pad = $schCol ? 4 : 3; $row = array_fill(0, $pad, ''); $row[$pad - 1] = 'المجاميع — العدد: ' . $rn;
        $row[] = $T['base'];
        if (salaryCompHas('extra')) $row[] = $T['extra'];
        if (salaryCompHas('aide'))  $row[] = $T['aide'];
        $rep->totalRow(array_merge($row, [$T['composed'], $T['caisse'], $T['grade'], $T['school']]));
    }

} elseif ($report === 'employee_list') {
    // الفلتر الموحّد (نفس منتقي الفئة بكل التقارير)
    $empType = $empTypeSel;
    $typeSql = $empTypeSql;
    [$yf, $yp] = yearEmploymentFilter(activeSchoolYear(), 'e.');
    $st = $db->prepare("SELECT e.* FROM employees e WHERE e.is_deleted=0" . $schoolSqlEmp . $typeSql . $yf . " ORDER BY e.school_id, FIELD(" . empTypeAtSql('e.') . ",'enseignant_titulaire','enseignant_contractuel','employe'), REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(COALESCE(NULLIF(e.first_name_ar,''),e.first_name_fr),'أ','ا'),'إ','ا'),'آ','ا'),'ى','ي'),'ة','ه')");
    $st->execute($yp);
    $data = $st->fetchAll();
    $scaleMap = [];
    $scaleMap = scaleSalaryMap();
    // آخر راتب محسوب لكل موظف — للأساس الفعلي + الإضافي/المكافأة/النقل/المركّب (نفس الشاشة).
    // 🔴 يُفضَّل آخر راتب **ضمن السنة الدراسية النشطة** — السنوات المولّدة مسبقاً بلا إضافي/نقل.
    $bonusSy = activeSchoolYear();
    if ($bonusSy === 'all' || !preg_match('/^\d{4}-\d{4}$/', (string)$bonusSy)) $bonusSy = currentSchoolYear();
    $bonusMap = [];
    $bmQ = $db->prepare("SELECT ms.employee_id, ms.extra_lbp, ms.prime_fixe_lbp, ms.prime_fixe_usd_law, ms.aide_complementaire_lbp,
                                ms.base_plus_echelon_lbp, ms.transport_lbp, ms.exchange_rate, ms.year, ms.month
                         FROM monthly_salaries ms
                         JOIN (SELECT employee_id, MAX(year*12+month) ym FROM monthly_salaries WHERE is_calculated=1 AND school_year=? GROUP BY employee_id) lt
                           ON lt.employee_id=ms.employee_id AND (ms.year*12+ms.month)=lt.ym AND ms.school_year=?");
    $bmQ->execute([$bonusSy, $bonusSy]);
    foreach ($bmQ as $b) $bonusMap[(int)$b['employee_id']] = $b;
    foreach ($db->query("SELECT ms.employee_id, ms.extra_lbp, ms.prime_fixe_lbp, ms.prime_fixe_usd_law, ms.aide_complementaire_lbp,
                                ms.base_plus_echelon_lbp, ms.transport_lbp, ms.exchange_rate, ms.year, ms.month
                         FROM monthly_salaries ms
                         JOIN (SELECT employee_id, MAX(year*12+month) ym FROM monthly_salaries WHERE is_calculated=1 GROUP BY employee_id) lt
                           ON lt.employee_id=ms.employee_id AND (ms.year*12+ms.month)=lt.ym") as $b) {
        $eid = (int)$b['employee_id'];
        if (!isset($bonusMap[$eid])) $bonusMap[$eid] = $b;
    }
    $baseMap = array_map(fn($b) => (float)$b['base_plus_echelon_lbp'], $bonusMap);
    // مَن أرسل تحديثاً لملفّه عبر الرابط الموحّد + تاريخ آخر إرسال (لعمود التصدير)
    $submitMap = [];
    try {
        foreach ($db->query("SELECT employee_id, MAX(submitted_at) last_sub FROM info_submissions WHERE employee_id IS NOT NULL GROUP BY employee_id") as $s) {
            $submitMap[(int)$s['employee_id']] = $s['last_sub'];
        }
    } catch (Exception $e) { /* الجدول غير موجود → الكل «لم يُرسل» */ }
    // 🔴 نفس أعمدة الشاشة (reports.php) تماماً — أي عمود يختاره المستخدم يجب أن يصل للملف
    $cols = [
        'code' => ['Code', fn($r) => $r['employee_code']],
        'name' => ['الاسم', fn($r) => (empFullNameFr($r)) . empBadgesText($r, $db, $bonusSy)], // 🆕 (2026-09-23) (جديد) (ملف ناقص)
        'name_ar' => ['الاسم بالعربي', fn($r) => empFullNameAr($r)],
        'type' => ['الفئة', fn($r) => employeeTypeLabel($r['employee_type'])],
        'tax' => ['يخضع للضرائب', fn($r) => empDeductionsText($r)], // 🧾 (2026-11-02) الضمان + الضريبة + الصندوق
        'diploma' => ['الشهادة', fn($r) => $r['employee_type'] === 'employe' ? jobTitleLabel($r['job_title'] ?? '') : diplomaLabel($r['diploma'])],
        'diploma_img' => ['صورة الشهادة', fn($r) => !empty($r['diploma_doc_path']) ? (BASE_URL . $r['diploma_doc_path']) : '—'],
        'civil_img' => ['صورة إخراج القيد', fn($r) => !empty($r['id_document_path']) ? (BASE_URL . $r['id_document_path']) : '—'],
        'submit_status' => ['تحديث الملف', fn($r) => isset($submitMap[(int)$r['id']]) ? ('أرسل — ' . formatDate(substr((string)$submitMap[(int)$r['id']],0,10))) : 'لم يُرسل'],
        'grade' => ['الدرجة', fn($r) => gradeDisplay($r)],
        'salary' => ['الراتب', fn($r) => $r['employee_type'] === 'employe'
                        ? (int)($baseMap[(int)$r['id']] ?? 0)
                        : (int)($scaleMap[(int)round($r['current_grade'])] ?? 0)],
        'extra_wage' => ['الأجر الإضافي', fn($r) => isset($bonusMap[(int)$r['id']]) ? extraWageLbp($bonusMap[(int)$r['id']]) : 0],
        'aide' => ['مكافأة ومساعدة', fn($r) => isset($bonusMap[(int)$r['id']]) ? aideCompLbp($bonusMap[(int)$r['id']]) : 0],
        'transport' => ['تعويض النقل', fn($r) => isset($bonusMap[(int)$r['id']]) ? (int)$bonusMap[(int)$r['id']]['transport_lbp'] : 0],
        'composed' => ['الراتب المركّب', fn($r) => isset($bonusMap[(int)$r['id']]) ? composedSalaryLbp($bonusMap[(int)$r['id']]) : 0],
        'nssf' => ['رقم الضمان', fn($r) => cnssWithBirthYear($r['nssf_number'], $r['birth_date'] ?? '', '')],
        'mof' => ['رقم المالية', fn($r) => $r['finance_ministry_number']],
        'caisse' => ['رقم الصندوق', fn($r) => $r['caisse_number']],
        'phone' => ['هاتف', fn($r) => implode(' / ', array_filter([trim($r['phone1']), trim($r['phone2'])]))],
        'email' => ['Email', fn($r) => $r['email']],
        'address' => ['السكن', fn($r) => trim(implode(' ', array_filter([$r['gouvernorat'], $r['district'], $r['ville'], $r['rue'], $r['immeuble']])))],
        'birth' => ['الولادة', fn($r) => trim(formatDate($r['birth_date']) . ' ' . $r['birth_place'])],
        'social' => ['الوضع العائلي', fn($r) => $r['social_status'] . ' (' . (int)$r['number_of_children'] . ')'],
        'hire' => ['تاريخ الدخول', fn($r) => formatDate(shownHireDate($r))],
        'titul' => ['دخول الملاك', fn($r) => formatDate(shownTitularizationDate($r))],
        'hours' => ['ساعات/أسبوع', fn($r) => nfc((float)$r['hours_per_week'], 1, true)],
        'days' => ['أيام/أسبوع', fn($r) => (int)$r['days_per_week']],
        'status' => ['الحالة', fn($r) => employeeStatusLabel($r['status'])['label']],
        'gaps' => ['ملف ناقص', fn($r) => incompleteFileText($r, $db, $bonusSy)], // 🆕 (2026-09-23) نفس عمود الشاشة
    ];
    $defaultCols = ['code', 'name', 'type', 'grade', 'hire', 'tax', 'status'];   // 📅🧾 (2026-11-02) كالشاشة
    $sel = $_GET['cols'] ?? $defaultCols;
    if (!is_array($sel)) $sel = $defaultCols;
    $sel = array_values(array_filter($sel, fn($c) => isset($cols[$c])));
    if (!$sel) $sel = $defaultCols;
    $rep = new ReportTable('لائحة الموظفين' . $empTypeTitle, false);
    $rep->schoolHeader($school);
    $head = ['#']; if ($schCol) $head[] = 'المدرسة';
    foreach ($sel as $c) $head[] = $cols[$c][0];
    $rep->head($head);
    // 🔴 تطابق الشاشة مع التصدير («الأرقام تركب»): صفّ مجاميع الأعمدة المالية — كان الملف
    // المُصدَّر يعرض أعمدة مبالغ بلا أي مجموع، بينما الشاشة تعرض المجموع.
    $sumCols = [
        'salary'     => fn($r) => $r['employee_type'] === 'employe'
                            ? (float)($bonusMap[(int)$r['id']]['base_plus_echelon_lbp'] ?? 0)
                            : (float)($scaleMap[(int)round($r['current_grade'])] ?? 0),
        'extra_wage' => fn($r) => isset($bonusMap[(int)$r['id']]) ? extraWageLbp($bonusMap[(int)$r['id']]) : 0,
        'aide'       => fn($r) => isset($bonusMap[(int)$r['id']]) ? aideCompLbp($bonusMap[(int)$r['id']]) : 0,
        'transport'  => fn($r) => isset($bonusMap[(int)$r['id']]) ? (float)$bonusMap[(int)$r['id']]['transport_lbp'] : 0,
        'composed'   => fn($r) => isset($bonusMap[(int)$r['id']]) ? composedSalaryLbp($bonusMap[(int)$r['id']]) : 0,
    ];
    $colTot = array_fill_keys(array_keys($sumCols), 0.0);
    $cur = null; $rn = 0;
    foreach ($data as $r) {
        if ($r['employee_type'] !== $cur) { $cur = $r['employee_type']; $rep->sectionRow($catTitle($cur)); }
        $rn++; $row = [$rn]; if ($schCol) $row[] = schoolNameById($r['school_id']);
        foreach ($sel as $c) {
            $row[] = ($cols[$c][1])($r);
            if (isset($sumCols[$c])) $colTot[$c] += $sumCols[$c]($r);
        }
        $rep->row($row);
    }
    if ($data) {
        $pad = ($schCol ? 2 : 1);
        $row = array_fill(0, $pad, ''); $row[$pad - 1] = 'المجموع (' . count($data) . ')';
        $hasMoneyCol = (bool)array_intersect($sel, array_keys($sumCols));
        if ($hasMoneyCol) {
            foreach ($sel as $c) $row[] = isset($sumCols[$c]) ? formatLBP($colTot[$c]) : '';
        } else {
            $row[$pad - 1] = 'العدد الإجمالي: ' . count($data);
        }
        $rep->totalRow($row);
    }

} elseif ($report === 'annual_totals') {
    // 📊 مدارس × بنود مختارة + صفّ مجاميع لكل بند — نفس مصدر الشاشة (annualTotalRows) (2026-09-06)
    $atSel = annualTotalSelected();
    [$atRows, $atTot] = annualTotalRows($db, $schoolYear, $annualEmpFilter, $annualEmpParams, $empTypeSql, $schoolSql);
    $rep = new ReportTable('المجاميع السنوية — لكل مدرسة ولكل بند — ' . $schoolYear . $empTypeTitle, true);
    $rep->schoolHeader($school);
    $rep->head(array_merge(['#', 'المدرسة', 'عدد الأشخاص (Effectif)', 'الأشهر المدفوعة (Mois payés)'], array_map(fn($k) => annualTotalLabel($k, 'ar', $schoolYear) . ' (ل.ل)', $atSel)));
    $rep->widths(array_merge([5, 30, 12, 14], array_fill(0, count($atSel), 18)));
    $rn = 0;
    foreach ($atRows as $r) {
        $rep->row(array_merge([++$rn, schoolNameById($r['school_id']), (int)$r['persons'], (int)$r['cnt']], array_map(fn($k) => (int)$r[$k], $atSel)));
    }
    if (count($atRows) > 1) {
        $rep->totalRow(array_merge(['', 'المجموع', (int)$atTot['persons'], (int)$atTot['cnt']], array_map(fn($k) => (int)$atTot[$k], $atSel)));
    }

} elseif ($report === 'new_teachers') {
    // 🆕 (2026-09-23) الأساتذة الجدد — نفس مصدر الشاشة (newTeachersReportRows + newTeachersReportCols) + ملاحظة الملف المالي
    $data = newTeachersReportRows($db, $schoolYear, $schoolSqlEmp, $empTypeSql);
    $ntCols = newTeachersReportCols();
    $ntOk = count(array_filter($data, fn($r) => $r['fin_ok']));
    $rep = new ReportTable('الأساتذة الجدد — الداخلون خلال السنة الدراسية ' . $schoolYear . $empTypeTitle . ' (العدد: ' . count($data) . ' — مكتمل: ' . $ntOk . ' — غير مكتمل: ' . (count($data) - $ntOk) . ')', true);
    $rep->schoolHeader($school);
    $head = ['#']; $w = [5]; if ($schCol) { $head[] = 'المدرسة'; $w[] = 18; }
    foreach ($ntCols as $c) { $head[] = $c[0]; $w[] = $c[2]; }
    $rep->head($head); $rep->widths($w);
    $rn = 0; $cur = null;
    foreach ($data as $r) {
        if ($schCol && (int)$r['school_id'] !== $cur) { $cur = (int)$r['school_id']; $rep->sectionRow(schoolNameById($cur)); }
        $rn++; $row = [$rn]; if ($schCol) $row[] = schoolNameById($r['school_id']);
        foreach ($ntCols as $c) $row[] = (string)($c[1])($r);
        $rep->row($row);
    }
    if ($data) { $pad = $schCol ? 2 : 1; $row = array_fill(0, $pad, ''); $row[$pad - 1] = 'العدد الإجمالي: ' . count($data) . ' — مكتمل: ' . $ntOk . ' — غير مكتمل: ' . (count($data) - $ntOk); $rep->totalRow($row); }

} else {
    http_response_code(400);
    die('نوع تقرير غير معروف للتصدير: ' . htmlspecialchars($report));
}

$rep->export($format); // Python احترافي (openpyxl/python-docx) مع fallback لليدوي

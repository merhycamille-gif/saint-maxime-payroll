<?php
/**
 * Rapports / التقارير — متعدد المدارس
 * اختيار: مدرسة واحدة / عدة مدارس / الكل
 */
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/report_helpers.php';
require_once __DIR__ . '/../includes/report_center.php';
require_once __DIR__ . '/../includes/filings.php';
requireLogin();

$currentPage = 'reports';
$pageTitle = 'Rapports / التقارير';
$db = getDB();

$report = $_GET['report'] ?? '';
$GLOBALS['msa_m13_opt'] = ($report === 'annual_totals');   // 🎁 (2026-10-18) خيار «شهر التعويض» بقائمة «المزيد» — المجاميع السنوية فقط هنا
$month = (int)($_GET['month'] ?? date('n'));
$year = (int)($_GET['year'] ?? date('Y'));
$repRate = getExchangeRate($month, $year); // سعر صرف الشهر (لعرض البنود بالدولار — التقارير الشهرية بشهر واحد)
$schoolYear = $_GET['school_year'] ?? activeSchoolYear();
if ($schoolYear === 'all') $schoolYear = currentSchoolYear(); // تقارير السنة تحتاج سنة محددة
msaTypeYear((isset($_GET['month']) || !isset($_GET['school_year'])) ? (($month >= 10) ? ($year . '-' . ($year + 1)) : (($year - 1) . '-' . $year)) : $schoolYear);   // 🔁 الفئة بصفة السنة المعروضة

// 🧑‍🏫 فلتر الفئة الموحّد بكل التقارير (طلب المستخدم 2026-08-04): «الملاك لحالون أو
// المتعاقدين أو الموظفين أو مع بعض» + «خاضع للضرائب أو لا يخضع» —
// يُطبَّق على الاستعلام والعنوان والتصدير معاً.
// ☑️ (2026-09-25) الفئة = خانات تشييك: المشيّكة فقط تبيّن، ولا واحدة ⇒ لا أحد (المصدر الواحد empTypeSelection بـfunctions.php)
$empTypeState = empTypeSelection();
$empTypeSel = (!$empTypeState['all'] && count($empTypeState['sel']) === 1) ? $empTypeState['sel'][0] : ''; // فئة واحدة مشيّكة (للعناوين المفردة)
$taxSubSel = in_array($_GET['tax_sub'] ?? '', ['1', '0'], true) ? $_GET['tax_sub'] : '';
$empTypeSql = empTypeSqlFrom($db, $empTypeState)
            . ($taxSubSel !== '' ? " AND e.tax_subject = " . (int)$taxSubSel : '');
// لاحقة العنوان: تظهر الفئات المشيّكة/الخضوع على رأس التقرير المطبوع
$empTypeTitle = (empTypeTitleFrom($empTypeState) !== '' ? (' — ' . empTypeTitleFrom($empTypeState)) : '')
              . ($taxSubSel !== '' ? ($taxSubSel === '1' ? ' — الخاضعون للضريبة' : ' — غير الخاضعين للضريبة') : '');

// فلتر المدارس (آمن — أرقام)
$schoolSql = reportSchoolSql('ms.school_id');     // للجداول المرتبطة برواتب (alias ms)
$schoolSqlEmp = reportSchoolSql('e.school_id');   // لجداول الموظفين (alias e)
$multi = reportIsMultiSchool();

// فلتر «موظفي السنة المعروضة» الموحّد — نفس مصدر بيان صندوق التعويضات (yearEmploymentFilter):
// يستبعد المحذوفين والتاركين (أي تاريخ ترك) وصفوف الأشباح، فلا يُحتسب موظفون سابقون تركها
// الاستيراد على جدول الرواتب. السنة الدراسية مشتقّة من الشهر/السنة (تشرين الأول = سنة جديدة).
$periodSchoolYear = ($month >= 10) ? ($year . '-' . ($year + 1)) : (($year - 1) . '-' . $year);
[$empYearFilter, $empYearParams] = yearEmploymentFilter($periodSchoolYear, 'e.');
// النسخة السنوية من الفلتر (للتقارير المبنية على السنة الدراسية المختارة $schoolYear)
[$annualEmpFilter, $annualEmpParams] = yearEmploymentFilter($schoolYear, 'e.');
$selectedNames = (function() {
    $ids = selectedReportSchoolIds();
    if (empty($ids)) return 'Toutes les écoles / كل المدارس';
    return implode(' + ', array_map('schoolNameById', $ids));
})();

// تصدير Excel/Word حقيقي منسّق عبر الخادم (reports_export.php) لهذه التقارير
$exportableReports = ['monthly_summary','cnss_summary','tax_summary','eoc_summary','employee_list','annual_totals','dues_summary','ecarts','new_teachers'];
if ($report && in_array($report, $exportableReports, true)) {
    $qs = http_build_query(array_filter([
        'report' => $report, 'month' => $month, 'year' => $year,
        'school_year' => $schoolYear,
        'tax_sub' => $_GET['tax_sub'] ?? null,
        'per' => $_GET['per'] ?? null, 'q' => $_GET['q'] ?? null, 'rate' => $_GET['rate'] ?? null, 'kinds_set' => $_GET['kinds_set'] ?? null, 'v' => $_GET['v'] ?? null, // 🧾 المتوجّبات حسب المدرسة
    ], fn($v) => $v !== null && $v !== '')) . ((in_array($report, ['dues_summary', 'ecarts'], true) && !empty($_GET['kinds']) && is_array($_GET['kinds'])) ? '&' . http_build_query(['kinds' => array_values($_GET['kinds'])]) : '') . ($report === 'dues_summary' ? (($__dq = http_build_query(array_filter(array_intersect_key($_GET, array_flip(preg_grep('/^((per|month|q|year|rate)_(cnss|eoc|tax)|sy_eoc)$/', array_keys($_GET)))), 'is_scalar'))) !== '' ? '&' . $__dq : '') : '') . empTypeQueryFrom($empTypeState); // ☑️ الفئات المشيّكة تصل للتصدير
    $colsQ = '';
    if (!empty($_GET['cols']) && is_array($_GET['cols'])) foreach ($_GET['cols'] as $c) $colsQ .= '&cols[]=' . urlencode($c);
    if (!empty($_GET['items']) && is_array($_GET['items'])) foreach ($_GET['items'] as $c) $colsQ .= '&items[]=' . urlencode($c); // بنود المجاميع السنوية المختارة
    $exportOpts['server'] = BASE_URL . 'pages/reports_export.php?' . $qs . $colsQ;
    $exportTitle = 'تقرير';
}

// وضع «عرض المستند»: عند فتح تقرير محدّد تختفي القوائم ويصير الرجوع لنفس الصفحة الأصلية
if ($report !== '') $docFocus = true;
// صفحة القائمة (بلا تقرير مختار): لا شيء يُصدَّر — شريط التصدير زائد يعجّق الواجهة (2026-08-19)
if ($report === '') $hideExportToolbar = true;

$compactSalaryComp = true; // 📐 (2026-10-11 «راس الصفحة قدّيش أخذ مساحة») الخيارات الخمسة مطوية «Colonnes & options» متل الرواتب الشهرية
include __DIR__ . '/../includes/header.php';

/**
 * منتقي المدارس (للمدير العام فقط) — يوضع داخل كل نموذج تقرير
 */
function reportSchoolPicker() {
    if (!isSuperAdmin()) return;
    // 🔵 المدارس الفاعلة فقط (is_active=1) — كانت المدارس المعطّلة تظهر كخيار بالتقارير
    // وتُدمَج بياناتها في وضع «كل المدارس» رغم أنها لا تظهر بمبدّل المدارس بالأعلى.
    $schools = allSchools();
    $selected = selectedReportSchoolIds(); // فارغة = الكل
    ?>
    <div class="form-group mb-0" style="grid-column:1 / -1">
        <label class="form-label"><i class="fas fa-school"></i> Écoles / المدارس</label>
        <div class="school-checks">
            <label class="chk all"><input type="checkbox" value="all" onclick="toggleAllSchools(this)" <?= empty($selected) ? 'checked' : '' ?>> <strong>Toutes / الكل</strong></label>
            <?php foreach ($schools as $s): ?>
            <label class="chk"><input type="checkbox" name="schools[]" value="<?= (int)$s['id'] ?>" onclick="onSchoolCheck()" <?= in_array((int)$s['id'], $selected) ? 'checked' : '' ?>> <?= e($s['name_fr']) ?></label>
            <?php endforeach; ?>
        </div>
    </div>
    <?php
}

/**
 * منتقيا الفلترة الموحّدان — بكل التقارير:
 * (١) الفئة: الملاك لحالهم / المتعاقدون / الموظفون / الكل مع بعض
 * (٢) الضريبة: خاضع للضريبة / غير خاضع / الكل
 */
function empTypePicker() {
    global $empTypeState, $taxSubSel;
    // ☑️ (2026-09-25) خانات تشييك بدل «الكل مع بعض»: المشيّكة فقط تبيّن — المصدر الواحد empTypeCheckboxes
    echo empTypeCheckboxes($empTypeState); ?>
    <div class="form-group mb-0">
        <label class="form-label"><i class="fas fa-file-invoice-dollar"></i> Impôt / الضريبة</label>
        <select name="tax_sub" class="form-select">
            <option value="">Tous / الكل</option>
            <option value="1" <?= $taxSubSel === '1' ? 'selected' : '' ?>>Soumis / خاضع للضريبة</option>
            <option value="0" <?= $taxSubSel === '0' ? 'selected' : '' ?>>Non soumis / لا يخضع</option>
        </select>
    </div>
<?php }

/**
 * صورة/مستند مصغّر داخل لائحة الموظفين (صورة الشهادة / صورة إخراج القيد).
 * صورة → مصغّرة قابلة للنقر تفتح الأصل كاملاً؛ PDF → زر فتح؛ لا ملف → «—».
 */
function reportDocThumb($path) {
    if (empty($path)) return '<span class="text-muted">—</span>';
    $url = BASE_URL . e($path);
    if (preg_match('/\.(jpg|jpeg|png|gif|webp)$/i', $path)) {
        return '<a href="' . $url . '" target="_blank" title="فتح كامل / Ouvrir">'
             . '<img src="' . $url . '" class="doc-thumb-cell" style="max-height:80px;max-width:120px;border:1px solid #ccc;border-radius:4px;object-fit:cover"></a>';
    }
    return '<a href="' . $url . '" target="_blank" class="btn btn-sm btn-info"><i class="fas fa-file-pdf"></i> PDF</a>';
}
?>

<?php if (!$report):
    // ====== مركز التقارير المنظّم بأقسام ======
    $categories = reportCenterCategories();   // 📚 (2026-10-16) الأقسام بمصدر واحد — includes/report_center.php (تُستعمل أيضاً بأبواب الشريط العلوي)
    /* 🧭 14/12/2026 «في كتير امور مكررة»: كل شي بباب واحد ⇒ مركز التقارير يعرض تقاريره هو فقط.
       أوراق الضمان/الصندوق/المالية محلّها باب «الدولة»، والبطاقات التي صار لها باب (بطاقة الراتب، بطاقة وسيرة الأستاذ، الإفادات، الداخلون والتاركون) لا تتكرّر هنا. عرض فقط — المصدر report_center.php لم يتغيّر. */
    $rcAilleurs = '~annual_slip\.php|eoc_portal\.php|left_teachers\.php|employee_history\.php|attestations\.php|form=teacher_card(&|$)|report=new_teachers|report=titularized~';
    $rcEtat = false;
    foreach ($categories as $rcI => $rcC) {
        if (preg_match('~CNSS|Impôt|Caisse EOC~u', (string)$rcC['title'])) { unset($categories[$rcI]); $rcEtat = true; continue; }
        $categories[$rcI]['tiles'] = array_values(array_filter($rcC['tiles'], fn($t) => !preg_match($rcAilleurs, (string)($t['url'] ?? ''))));
        if (!$categories[$rcI]['tiles']) unset($categories[$rcI]);
    }
    $categories = array_values($categories);
?>
    <div class="card">
        <div class="card-header"><h3>
            <span dir="ltr"><i class="fas fa-chart-bar"></i> Centre de rapports</span>
            <div style="font-size:0.85em;font-weight:600;opacity:0.9">مركز التقارير</div>
        </h3></div>
        <div class="card-body">
            <?php if (isSuperAdmin()): ?>
            <div class="alert alert-info no-print">
                <i class="fas fa-info-circle"></i>
                Dans chaque rapport, vous pouvez choisir <strong>une école, plusieurs écoles ou toutes</strong>. / في كل تقرير يمكنك اختيار مدرسة واحدة أو عدة مدارس أو كلّها.
            </div>
            <?php endif; ?>
            <?php if (!empty($rcEtat)): ?>
            <div class="alert alert-info no-print"><i class="fas fa-landmark"></i> Les documents CNSS, Caisse et Finances sont dans la porte «&nbsp;État&nbsp;». / أوراق الضمان وصندوق التعويضات والمالية كلّها بباب «الدولة».</div>
            <?php endif; ?>
            <?php foreach ($categories as $cat): ?>
            <div class="report-cat" style="--rc:<?= $cat['color'] ?>">
                <?php $ctParts = explode(' / ', $cat['title'], 2); ?>
                <h4 class="report-cat-title" style="--rc:<?= $cat['color'] ?>">
                    <span dir="ltr"><i class="fas <?= $cat['icon'] ?>"></i> <?= e($ctParts[1] ?? $cat['title']) ?></span>
                    <div style="font-size:0.85em;font-weight:600;opacity:0.9"><?= e($ctParts[0]) ?></div>
                </h4>
                <div class="report-grid">
                    <?php foreach ($cat['tiles'] as $t): ?>
                    <a href="<?= e($t['url']) ?>" class="report-card">
                        <span class="report-card-icon" style="background:<?= $t['color'] ?>1a;color:<?= $t['color'] ?>"><i class="fas <?= $t['icon'] ?>"></i></span>
                        <span class="report-card-text">
                            <span class="rc-fr"><?= e($t['fr']) ?></span>
                            <span class="rc-ar"><?= e($t['ar']) ?></span>
                        </span>
                    </a>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
<?php else: ?>
    <?php /* زرّا الرجوع/الطباعة صارا بالشريط العلوي الموحّد وشريط التصدير (وضع doc-view) */ ?>
    <?php echo officialFormStyles(); ?>
    <style>
    /* تقارير reports.php كلّها جداول واسعة (١٦ عموداً) → A4 أفقي مرتّب يسع كل الأعمدة بلا قصّ */
    @media print {
        @page { size: A4 landscape; margin: 7mm; }
        /* حجم 12pt (متل «12» بالوورد — بطلب المستخدم) + جدول يتأقلم على A4 ويلفّ النص بلا قصّ.
           توزيع الأعمدة حسب المحتوى (auto لا fixed): العمود المالي يأخذ عرضه فلا يُقصّ رقم،
           والتصغير المحسوب --pz (المقيس على عرض الورقة الحقيقي) يتكفّل بالجدول الأوسع من ورقته */
        .doc-table { font-size: 12pt !important; width: 100% !important; }
        /* break-word (لا anywhere): يلفّ عند الفراغات فلا ينقسم الرقم المالي بنصّه أبداً */
        .doc-table th, .doc-table td { padding: 3px 5px !important; word-wrap: break-word; overflow-wrap: break-word; }
        .no-print { display: none !important; }
    }
    /* على الشاشة: تمرير أفقي للجداول الواسعة بدل ضغط الأعمدة */
    .report-table-wrap { overflow-x: auto; }
    /* تقارير هذه الصفحة تُطبع A4 أفقياً دائماً → هدف التصغير المحسوب هو عرض الورقة الأفقية */
    .doc-table { --pz-target: 1075; }
    </style>
<?php /* الملاءمة التلقائية للجداول الواسعة صارت مشتركة في officialFormStyles() — تعمل هنا وفي النماذج الرسمية */ ?>
    <?php /* الترويسة (مدرسة واحدة/بانر المدارس) صارت داخل الورقة الموحّدة docSheetStart */ ?>
    <?php if ($report === 'monthly_summary'):
        $stmt = $db->prepare("SELECT ms.employee_id, e.first_name_fr, e.last_name_fr, e.first_name_ar, e.last_name_ar, e.father_name_ar, e.father_name_fr, " . empTypeAtSql('e.') . " AS employee_type, e.school_id, " . familyDedSelectCols('e') . ", ms.*
                              FROM monthly_salaries ms
                              JOIN employees e ON e.id = ms.employee_id
                              WHERE ms.year = ? AND ms.month = ? AND e.is_deleted = 0 AND (ms.base_plus_echelon_lbp > 0 OR ms.net_salary_lbp > 0 OR ms.total_due_lbp > 0)" . $schoolSql . $empYearFilter . $empTypeSql . "
                              ORDER BY e.school_id, FIELD(" . empTypeAtSql('e.') . ",'enseignant_titulaire','enseignant_contractuel','employe'), REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(COALESCE(NULLIF(e.first_name_ar,''),e.first_name_fr),'أ','ا'),'إ','ا'),'آ','ا'),'ى','ي'),'ة','ه'), REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(COALESCE(NULLIF(e.last_name_ar,''),e.last_name_fr),'أ','ا'),'إ','ا'),'آ','ا'),'ى','ي'),'ة','ه'), e.id");
        $stmt->execute(array_merge([$year, $month], $empYearParams));
        $data = $stmt->fetchAll();
        // 👨‍👩‍👧 عمودا التنزيل العائلي (حصّة الشهر) والخاضع بعد حسمه قبل الضريبة (الثلاثية الملزمة — 2026-09-15)
        $totals = ['cnss'=>0,'caisse'=>0,'eocg'=>0,'fded'=>0,'txb'=>0,'tax'=>0,'net'=>0,'family'=>0,'total'=>0,'extra'=>0,'aide'=>0,'base'=>0,'ech'=>0,'bpe'=>0,'trans'=>0,
                   'extra_usd'=>0.0,'aide_usd'=>0.0,'trans_usd'=>0.0,'composed'=>0,'composed_usd'=>0.0,
                                  'base_usd'=>0.0,'ech_usd'=>0.0,'bpe_usd'=>0.0,'cnss_usd'=>0.0,'caisse_usd'=>0.0,'eocg_usd'=>0.0,'fded_usd'=>0.0,'txb_usd'=>0.0,'tax_usd'=>0.0,'net_usd'=>0.0,'family_usd'=>0.0,'total_usd'=>0.0];
        $rn = 0;
    ?>
        <form method="GET" class="card no-print">
            <input type="hidden" name="report" value="monthly_summary">
            <div class="card-body form-row cols-3">
                <div class="form-group mb-0">
                    <label class="form-label">Mois / الشهر</label>
                    <select name="month" class="form-select">
                        <?php for($m=1;$m<=12;$m++): ?><option value="<?=$m?>" <?=$m===$month?'selected':''?>><?=monthName($m)?></option><?php endfor; ?>
                    </select>
                </div>
                <div class="form-group mb-0">
                    <label class="form-label">Année / السنة</label>
                    <input type="number" name="year" class="form-control" value="<?= $year ?>">
                </div>
                <?php empTypePicker(); ?>
                <div class="form-group mb-0">
                    <label class="form-label">&nbsp;</label>
                    <button class="btn btn-primary w-100"><i class="fas fa-search"></i> Afficher / عرض</button>
                </div>
                <?php reportSchoolPicker(); ?>
            </div>
        </form>

        <?= docSheetStart('Résumé mensuel', 'كشف رواتب شهري', [monthName($month) . ' ' . $year . $empTypeTitle], ['month' => $month, 'year' => $year]) . fileVsStoredBanner($data, $month, $year) ?>
                <div class="report-table-wrap" dir="rtl"><table class="doc-table" dir="rtl">
                    <thead><tr>
                        <th>#</th>
                        <?php if ($multi): ?><th>المدرسة</th><?php endif; ?>
                        <th>الاسم</th><th>الفئة</th><th>الدرجة</th>
                        <th>أساس الراتب</th><th>قيمة الدرجة</th><th>الراتب بعد التدرّج<?= rateHead('law') ?></th>
                        <?= extraAideHeads('', $data, $month, $year) ?>
                        <th style="background:#4338ca">الراتب المركّب<br><small style="font-weight:400"><?= e(salaryCompLabel()) ?></small><?= rateHead('mkt', $month, $year) ?></th>
                        <th>الضمان<?= contribHead('cnss_employee_rate', $month, $year) ?></th><th>الصندوق<?= contribHead('eoc_employee_rate', $month, $year) ?></th><th>درجة / نصف راتب<br><small style="font-weight:400">إلى الصندوق</small></th><?= familyDedHeads() ?><th>الضريبة</th>
                        <th>الصافي<?= rateHead('mkt', $month, $year) ?></th><th>التعويضات العائلية</th><?= netFamHead('', 'الصافي + التعويض العائلي' . rateHead('mkt', $month, $year)) ?><?= transportHead() ?><?= dueHead() ?>
                    </tr></thead>
                    <tbody>
                        <?php
                        $colspanLbl = $multi ? 5 : 4;
                        $zeroT = ['base'=>0,'ech'=>0,'bpe'=>0,'extra'=>0,'aide'=>0,'cnss'=>0,'caisse'=>0,'eocg'=>0,'fded'=>0,'txb'=>0,'tax'=>0,'net'=>0,'family'=>0,'trans'=>0,'total'=>0,
                                  'extra_usd'=>0.0,'aide_usd'=>0.0,'trans_usd'=>0.0,'composed'=>0,'composed_usd'=>0.0,
                                  'base_usd'=>0.0,'ech_usd'=>0.0,'bpe_usd'=>0.0,'cnss_usd'=>0.0,'caisse_usd'=>0.0,'eocg_usd'=>0.0,'fded_usd'=>0.0,'txb_usd'=>0.0,'tax_usd'=>0.0,'net_usd'=>0.0,'family_usd'=>0.0,'total_usd'=>0.0];
                        // عرض مبلغ بند بالعملتين انطلاقاً من مجموعَي الليرة والدولار المتراكمَين (لصفوف المجاميع)
                        $dualTot = function($lbp, $usd) {
                            $m = displayCurrency();
                            if ($m === 'lbp') return formatLBP($lbp);
                            if ($m === 'usd') return formatUSD($usd);
                            return formatLBP($lbp) . '<span class="money-usd">' . formatUSD($usd) . '</span>';
                        };
                        // صفّ مجاميع (فرعي لكل فئة أو إجمالي عام) بنفس ترتيب الأعمدة
                        $sumRow = function($label, $t, $isGrand) use ($colspanLbl, $dualTot) {
                            $bg = $isGrand ? '' : 'background:#e0e7ff;';
                            ob_start(); ?>
                            <tr class="<?= $isGrand ? 'total-row' : 'subtotal-row' ?>" style="<?= $bg ?>font-weight:700">
                                <td colspan="<?= $colspanLbl ?>" style="text-align:right"><?= $label ?></td>
                                <td><?= dualLaw($t['base'], $t['base_usd'], true) ?></td><td><?= dualLaw($t['ech'], $t['ech_usd'], true) ?></td><td><?= dualLaw($t['bpe'], $t['bpe_usd'], true) ?></td>
                                <?php if (salaryCompHas('extra')): ?><td><?= $dualTot($t['extra'], $t['extra_usd']) ?></td><?php endif; ?><?php if (salaryCompHas('aide')): ?><td><?= $dualTot($t['aide'], $t['aide_usd']) ?></td><?php endif; ?>
                                <td style="background:#eef2ff"><strong><?= $dualTot($t['composed'], $t['composed_usd']) ?></strong></td>
                                <td><?= $dualTot($t['cnss'], $t['cnss_usd']) ?></td><td><?= $dualTot($t['caisse'], $t['caisse_usd']) ?></td><td><?= $dualTot($t['eocg'] ?? 0, $t['eocg_usd'] ?? 0) ?></td>
                                <td><?= $dualTot($t['fded'], $t['fded_usd']) ?></td><td><?= $dualTot($t['txb'], $t['txb_usd']) ?></td><td><?= $dualTot($t['tax'], $t['tax_usd']) ?></td>
                                <td><?= $dualTot($t['net'], $t['net_usd']) ?></td><td><?= $dualTot($t['family'], $t['family_usd']) ?></td><?= netFamTd($dualTot($t['net'] + $t['family'], $t['net_usd'] + $t['family_usd']), '') ?><?= transportTd($dualTot($t['trans'], $t['trans_usd']), '') ?>
                                <?= dueTd('<strong>' . $dualTot($t['total'], $t['total_usd']) . '</strong>', '') ?>
                            </tr>
                        <?php return ob_get_clean(); };
                        $curCat=null; $catTot=$zeroT; $catN=0;
                        foreach ($data as $r):
                            $cat = $r['employee_type'];
                            if ($curCat !== null && $cat !== $curCat) { echo $sumRow('مجموع '.empCategoryTitle($curCat).' — العدد: '.$catN, $catTot, false); $catTot=$zeroT; $catN=0; }
                            $rTrans = (int)$r['transport_lbp']; // من ملف الأستاذ — transport_lbp = transport_complement_lbp فلا تجمعهما (دوبل)
                            $rRate = rowRate($r);
                            $msFded = familyDedMonthShare($r, (int)$month, (int)$year); // حصّة الشهر من التنزيل العائلي (المصدر الواحد)
                            $v = ['base'=>(int)$r['base_salary_lbp'],'ech'=>(int)$r['echelon_value_lbp'],'bpe'=>(int)$r['base_plus_echelon_lbp'],
                                  'extra'=>extraWageLbp($r),'aide'=>aideCompLbp($r),'cnss'=>(int)$r['cnss_amount_lbp'],'caisse'=>(int)$r['caisse_amount_lbp'],'eocg'=>(int)$r['eoc_grade_lbp'],
                                  'fded'=>$msFded,'txb'=>taxableAfterFamilyDed($r,$msFded),'fded_usd'=>lbpToUsd($msFded,$rRate),'txb_usd'=>lbpToUsd(taxableAfterFamilyDed($r,$msFded),$rRate),
                                  'tax'=>(int)$r['income_tax_lbp'],'net'=>(int)$r['net_salary_lbp'],'family'=>(int)$r['family_allowance_lbp'],
                                  'trans'=>$rTrans,'total'=>dueShownLbp($r),
                                  'extra_usd'=>extraWageUsd($r),'aide_usd'=>lbpToUsd(aideCompLbp($r),$rRate),'trans_usd'=>lbpToUsd($rTrans,$rRate),
                                  'composed'=>composedSalaryLbp($r),'composed_usd'=>composedSalaryUsd($r),
                                  'base_usd'=>0.0,'ech_usd'=>0.0, // 📄 كما بالبطاقة: الأساس والدرجة بالليرة فقط
                                  'bpe_usd'=>lawUsdRow($r, 'bpe'),'cnss_usd'=>lbpToUsd((int)$r['cnss_amount_lbp'],$rRate),
                                  'caisse_usd'=>lbpToUsd((int)$r['caisse_amount_lbp'],$rRate),'eocg_usd'=>lbpToUsd((int)$r['eoc_grade_lbp'],$rRate),'tax_usd'=>lbpToUsd((int)$r['income_tax_lbp'],$rRate),
                                  'net_usd'=>lbpToUsd((int)$r['net_salary_lbp'],$rRate),'family_usd'=>lbpToUsd((int)$r['family_allowance_lbp'],$rRate),
                                  'total_usd'=>lbpToUsd(dueShownLbp($r),$rRate)];
                            foreach ($v as $k=>$val) { $catTot[$k]+=$val; $totals[$k]+=$val; }
                            $catN++;
                            echo categoryHeaderRow($curCat, $cat, ($multi?18:17) + compColsCount() + netFamColsCount());
                        ?>
                            <tr>
                                <td><?= ++$rn ?></td>
                                <?php if ($multi): ?><td><small><?= e(schoolNameById($r['school_id'])) ?></small></td><?php endif; ?>
                                <td><?= e(empFullNameAr($r)) ?><?= empBadges($r, $db, $periodSchoolYear) ?></td>
                                <td><small><?= employeeTypeLabel($r['employee_type']) ?></small></td>
                                <td><?= e(gradeDisplay($r['employee_type'], $r['grade_at_month'])) ?></td>
                                <td><?= moneyLaw($r['base_salary_lbp'], [], $r, 'base') ?></td>
                                <td><?= moneyLaw($r['echelon_value_lbp']) ?></td>
                                <td><?= moneyLaw($r['base_plus_echelon_lbp'], [], $r, 'bpe') ?></td>
                                <?php if (salaryCompHas('extra')): ?><td><?= extraWageMoney($r) ?></td><?php endif; ?>
                                <?php if (salaryCompHas('aide')): ?><td><?= money(aideCompLbp($r), $rRate) ?></td><?php endif; ?>
                                <td style="background:#eef2ff"><strong><?= dualFromUsd(composedSalaryLbp($r), composedSalaryUsd($r)) ?></strong></td>
                                <td><?= money($r['cnss_amount_lbp'], $rRate) ?></td>
                                <td><?= money($r['caisse_amount_lbp'], $rRate) ?></td>
                                <td><?= (int)$r['eoc_grade_lbp'] > 0 ? money($r['eoc_grade_lbp'], $rRate) : '—' ?></td>
                                <td><?= money($v['fded'], $rRate) ?></td>
                                <td><?= money($v['txb'], $rRate) ?></td>
                                <td><?= money($r['income_tax_lbp'], $rRate) ?></td>
                                <td><?= money($r['net_salary_lbp'], $rRate) ?></td>
                                <td><?= money($r['family_allowance_lbp'], $rRate) ?></td>
                                <?= netFamTd(money(netFamLbp($r), $rRate), '') ?>
                                <?= transportTd(money($rTrans, $rRate), '') ?>
                                <?= dueTd('<strong>' . money(dueShownLbp($r), $rRate) . '</strong>', '') ?>
                            </tr>
                        <?php endforeach; ?>
                        <?php if ($data) echo $sumRow('مجموع '.empCategoryTitle($curCat).' — العدد: '.$catN, $catTot, false); ?>
                        <?php if (!$data): ?><tr><td colspan="<?= ($multi?17:16) + compColsCount() + dueColsCount() + netFamColsCount() ?>" class="text-center text-muted">لا توجد بيانات — احسب رواتب هذا الشهر أولاً</td></tr><?php endif; ?>
                        <?php if ($data) echo $sumRow('الإجمالي العام — مجموع كل الفئات (العدد: '.$rn.')', $totals, true); ?>
                        <?php
                        // 🆕 (2026-09-23) «الأساتذة الجداد اللي بعتوا عاللينك وكبست موافق وما كمّلت الملف لازم يبيّنوا بالتقرير»:
                        //    موظفو السنة بلا أي راتب محسوب (ملف ناقص) يُلحَقون بأسمائهم تحت المجاميع — لا يدخلون بأي مجموع.
                        $incRows = incompleteEmployeesRows($db, $periodSchoolYear, $schoolSqlEmp, $empTypeSql);
                        $incSpan = ($multi?17:16) + compColsCount() + dueColsCount() + netFamColsCount();
                        if ($incRows): ?>
                            <tr class="subtotal-row" style="background:#fef3c7;font-weight:700"><td colspan="<?= $incSpan ?>" style="text-align:right">⚠️ Dossiers incomplets — sans salaire calculé / ملفات ناقصة — بلا راتب محسوب (العدد: <?= count($incRows) ?>) — أكمل الملف ثم احسب الراتب</td></tr>
                            <?php foreach ($incRows as $ie): ?>
                            <tr class="incomplete-row" style="background:#fffbeb">
                                <td><?= ++$rn ?></td>
                                <?php if ($multi): ?><td><small><?= e(schoolNameById($ie['school_id'])) ?></small></td><?php endif; ?>
                                <td><?= e(empFullNameAr($ie)) ?><?= empBadges($ie, $db, $periodSchoolYear) ?></td>
                                <td><small><?= employeeTypeLabel($ie['employee_type']) ?></small></td>
                                <td><?= e(gradeDisplay($ie)) ?></td>
                                <td colspan="<?= $incSpan - ($multi?5:4) ?>" style="text-align:right;color:#92400e"><?= e(incompleteFileText($ie, $db, $periodSchoolYear)) ?></td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table></div>
        <?= docSheetEnd() ?>
    <?php elseif ($report === 'cnss_summary'):
        $stmt = $db->prepare("SELECT ms.employee_id, " . empTypeAtSql('e.') . " AS employee_type, e.first_name_fr, e.last_name_fr, e.first_name_ar, e.last_name_ar, e.father_name_ar, e.father_name_fr, e.nssf_number, e.birth_date, e.school_id, ms.base_salary_lbp, ms.base_plus_echelon_lbp, ms.transport_lbp, ms.cnss_amount_lbp, ms.school_cnss_8_lbp, ms.school_family_comp_6_lbp, ms.school_end_of_service_8_5_lbp, ms.family_allowance_lbp, ms.taxable_base_lbp, ms.extra_lbp, ms.prime_fixe_lbp, ms.prime_fixe_usd_law, ms.aide_complementaire_lbp
                              FROM monthly_salaries ms
                              JOIN employees e ON e.id = ms.employee_id
                              WHERE ms.year = ? AND ms.month = ? AND e.is_deleted = 0 AND (ms.base_plus_echelon_lbp > 0 OR ms.net_salary_lbp > 0 OR ms.total_due_lbp > 0) AND e.cnss_subject = 1" . $schoolSql . $empYearFilter . $empTypeSql . "
                              ORDER BY e.school_id, FIELD(" . empTypeAtSql('e.') . ",'enseignant_titulaire','enseignant_contractuel','employe'), REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(COALESCE(NULLIF(e.first_name_ar,''),e.first_name_fr),'أ','ا'),'إ','ا'),'آ','ا'),'ى','ي'),'ة','ه'), REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(COALESCE(NULLIF(e.last_name_ar,''),e.last_name_fr),'أ','ا'),'إ','ا'),'آ','ا'),'ى','ي'),'ة','ه'), e.id");
        $stmt->execute(array_merge([$year, $month], $empYearParams));
        $data = $stmt->fetchAll();
        $te=0;$ts=0;$teExtra=0;$teAide=0;$teBase=0;
    ?>
        <form method="GET" class="card no-print">
            <input type="hidden" name="report" value="cnss_summary">
            <div class="card-body form-row cols-3">
                <div class="form-group mb-0"><label class="form-label">Mois / الشهر</label><select name="month" class="form-select"><?php for($m=1;$m<=12;$m++): ?><option value="<?=$m?>" <?=$m===$month?'selected':''?>><?=monthName($m)?></option><?php endfor; ?></select></div>
                <div class="form-group mb-0"><label class="form-label">Année / السنة</label><input type="number" name="year" class="form-control" value="<?= $year ?>"></div>
                <?php empTypePicker(); ?>
                <div class="form-group mb-0"><label class="form-label">&nbsp;</label><button class="btn btn-primary w-100">Afficher / عرض</button></div>
                <?php reportSchoolPicker(); ?>
            </div>
        </form>
        <?php /* 🏛️ ترويسة كشف الضمان باسم صاحب العمل لدى الصندوق (25-82-043 ⇒ الجمعية) */ ?>
        <?= docSheetStart('CNSS — cotisations mensuelles', 'كشف الضمان الاجتماعي الشهري', [monthName($month) . ' ' . $year . $empTypeTitle], ['month' => $month, 'year' => $year, 'school' => cnssEmployerSchool(reportHeaderSchool())]) . fileVsStoredBanner($data, $month, $year) ?>
                <div class="report-table-wrap" dir="rtl"><table class="doc-table" dir="rtl">
                    <thead><tr><th>#</th><?php if ($multi): ?><th>المدرسة</th><?php endif; ?><th>رقم الضمان</th><th>الاسم</th><th>أساس الراتب</th><?= extraAideHeads('', $data, $month, $year) ?><th style="background:#4338ca">الراتب المركّب<br><small style="font-weight:400"><?= e(salaryCompLabel()) ?></small><?= rateHead('mkt', $month, $year) ?></th><th>وعاء الضمان</th><th>الأجير<?= contribHead('cnss_employee_rate', $month, $year) ?></th><th>المدرسة<?= contribHead('cnss_employer_rate', $month, $year) ?></th><th>التعويضات العائلية<?= contribHead('family_compensation_rate', $month, $year) ?></th><th>نهاية الخدمة<?= contribHead('end_of_service_rate', $month, $year) ?></th><th style="background:#4338ca">مجموع حصّة المدرسة</th><th>مجموع الاشتراكات المستحقة</th><th>تعويضات عائلية مدفوعة</th><th style="background:#4338ca">الباقي المتوجب للصندوق</th></tr></thead>
                    <tbody>
                        <?php
                        /* 🛡️ (2026-11-08 «فيك تزيد عامودين الناقصين») فرعا التعويضات العائلية 6٪ ونهاية الخدمة 8.5٪ للموظف الخاضع لقانون العمل فقط
                         *   (الأستاذ غير خاضع لهما ⇒ «—») من المخزّن بالشهر، + «مجموع حصّة المدرسة» = 8٪ + 6٪ + 8.5٪ */
                        $zC = ['base'=>0,'extra'=>0,'extra_usd'=>0,'aide'=>0,'composed'=>0,'composed_usd'=>0,'cnss'=>0,'school'=>0,'fam6'=>0,'eos85'=>0,'schtot'=>0,'due'=>0,'fapaid'=>0,'rest'=>0]; $G = $zC; $csL = $multi?4:3;
                        /* 🧾 (2026-11-18 «بدّي 1 والآخر») كآخر 3 خانات بورقة برنامجه القديم: مجموع الاشتراكات المستحقة = 3٪ الأجير + حصّة المدرسة ·
                         *   تعويضات عائلية مدفوعة = التعويض العائلي المقبوض بالشهر (للموظف الخاضع لفرع العائلي فقط؛ الأستاذ «—») · الباقي المتوجب للصندوق = المجموع − المدفوعة */
                        $drawTotal = function($label,$a,$isGrand) use ($csL, $repRate){
                            $bg=$isGrand?'':'background:#e0e7ff;'; $cls=$isGrand?'total-row':'subtotal-row'; ?>
                            <tr class="<?= $cls ?>" style="<?= $bg ?>font-weight:700"><td colspan="<?= $csL ?>" style="text-align:right"><?= e($label) ?></td>
                                <td><?= moneyLaw($a['base']) ?></td><?php if (salaryCompHas('extra')): ?><td><?= dualFromUsd($a['extra'], $a['extra_usd']) ?></td><?php endif; ?><?php if (salaryCompHas('aide')): ?><td><?= money($a['aide'], $repRate) ?></td><?php endif; ?>
                                <td style="background:#eef2ff"><strong><?= dualFromUsd($a['composed'], $a['composed_usd']) ?></strong></td>
                                <td></td><td><?= money($a['cnss'], $repRate) ?></td><td><?= money($a['school'], $repRate) ?></td>
                                <?php $naC = !$isGrand && !$a['fam6'] && !$a['eos85']; /* مجموع فئة أساتذة ⇒ «—» كصفوفها */ ?>
                                <td><?= $naC ? '—' : money($a['fam6'], $repRate) ?></td><td><?= $naC ? '—' : money($a['eos85'], $repRate) ?></td><td style="background:#eef2ff"><strong><?= money($a['schtot'], $repRate) ?></strong></td>
                                <td><?= money($a['due'], $repRate) ?></td><td><?= $naC ? '—' : money($a['fapaid'], $repRate) ?></td><td style="background:#eef2ff"><strong><?= money($a['rest'], $repRate) ?></strong></td></tr>
                        <?php };
                        $rn=0; $curCat=null; $sub=$zC;
                        foreach ($data as $r):
                            $cat=$r['employee_type'];
                            if ($cat !== $curCat):
                                if ($curCat !== null) $drawTotal('مجموع '.empCategoryTitle($curCat), $sub, false);
                                $sub=$zC; $curCat=$cat;
                                ?><tr class="cat-row"><td colspan="<?= ($multi?15:14) + compColsCount(false) ?>" style="text-align:right;font-weight:700;background:#dbeafe"><?= e(empCategoryTitle($cat)) ?></td></tr><?php
                            endif;
                            $isEmpl = $cat === 'employe'; $fam6 = $isEmpl ? (int)$r['school_family_comp_6_lbp'] : 0; $eos85 = $isEmpl ? (int)$r['school_end_of_service_8_5_lbp'] : 0;
                            $due = (int)$r['cnss_amount_lbp'] + (int)$r['school_cnss_8_lbp'] + $fam6 + $eos85; $faPaid = $isEmpl ? (int)$r['family_allowance_lbp'] : 0;
                            $add=['base'=>(int)$r['base_salary_lbp'],'extra'=>extraWageLbp($r),'extra_usd'=>extraWageUsd($r),'aide'=>aideCompLbp($r),'composed'=>composedSalaryLbp($r),'composed_usd'=>composedSalaryUsd($r),'cnss'=>(int)$r['cnss_amount_lbp'],'school'=>(int)$r['school_cnss_8_lbp'],
                                  'fam6'=>$fam6,'eos85'=>$eos85,'schtot'=>(int)$r['school_cnss_8_lbp']+$fam6+$eos85,'due'=>$due,'fapaid'=>$faPaid,'rest'=>$due-$faPaid];
                            foreach ($add as $k=>$v){ $G[$k]+=$v; $sub[$k]+=$v; } ?>
                            <tr>
                                <td><?= ++$rn ?></td>
                                <?php if ($multi): ?><td><small><?= e(schoolNameById($r['school_id'])) ?></small></td><?php endif; ?>
                                <td><?= e(cnssWithBirthYear($r['nssf_number'], $r['birth_date'])) ?></td>
                                <td><?= e(empFullNameAr($r)) ?><?= empBadges($r, $db, $periodSchoolYear) ?></td>
                                <td><?= moneyLaw($r['base_salary_lbp'], [], $r, 'base') ?></td>
                                <?php if (salaryCompHas('extra')): ?><td><?= extraWageMoney($r) ?></td><?php endif; ?>
                                <?php if (salaryCompHas('aide')): ?><td><?= money(aideCompLbp($r), $repRate) ?></td><?php endif; ?>
                                <td style="background:#eef2ff"><strong><?= dualFromUsd(composedSalaryLbp($r), composedSalaryUsd($r)) ?></strong></td>
                                <?php /* وعاء الضمان الفعلي مشتقّاً من اشتراك ٣٪ المخزّن — لا وعاء الضريبة (يطلع صفر تحت العتبة) */ ?>
                                <td><?= money($r['cnss_amount_lbp'] ? (int)round($r['cnss_amount_lbp']/0.03) : 0, $repRate) ?></td>
                                <td><?= money($r['cnss_amount_lbp'], $repRate) ?></td>
                                <td><?= money($r['school_cnss_8_lbp'], $repRate) ?></td>
                                <td><?= $isEmpl ? money($fam6, $repRate) : '—' ?></td>
                                <td><?= $isEmpl ? money($eos85, $repRate) : '—' ?></td>
                                <td style="background:#eef2ff"><strong><?= money($add['schtot'], $repRate) ?></strong></td>
                                <td><?= money($due, $repRate) ?></td>
                                <td><?= $isEmpl ? money($faPaid, $repRate) : '—' ?></td>
                                <td style="background:#eef2ff"><strong><?= money($due - $faPaid, $repRate) ?></strong></td>
                            </tr>
                        <?php endforeach;
                        if ($data && $curCat !== null) $drawTotal('مجموع '.empCategoryTitle($curCat), $sub, false);
                        if (!$data): ?><tr><td colspan="<?= ($multi?15:14) + compColsCount(false) ?>" class="text-center text-muted">لا توجد بيانات</td></tr><?php endif; ?>
                        <?php if ($data) $drawTotal('المجموع العام — العدد: '.$rn, $G, true); ?>
                    </tbody>
                </table></div>
        <?= docSheetEnd() ?>
    <?php elseif ($report === 'dues_summary'):
        /* 🧾🏫 (2026-11-18) المتوجّبات حسب المدرسة — كملفّه «SR GLADIS CNSS»: المصدر الواحد duesParams/duesRows (report_helpers.php)
           🗓️💱 (2026-11-20) لكل جهة سطر خيارات: مشيّكة · الفترة · الشهر أو الفصل · السنة · سعر الدولار — وكل عمود يحمل فترته وسعره.
           الضمان «حسب المؤسّسة»: المؤسّسات الفصلية (schools.cnss_quarterly) بالفصل والباقي بالشهر + عمود «فترة الضمان» · فصل الصندوق على السنة المدرسية (ف1 = ت1–ك1) */
        $P = duesParams(); $dRows = duesRows($db, $P); $dK = $P['kinds']; $dLab = duesKinds(); $dMulti = count($dK) > 1; $dC = $P['cfg'];
        $dUsdK = fn($v, $kk) => $v / $dC[$kk]['rate'];
        $dLabOf = fn($kk) => $dC[$kk]['label_all'] ?? $dC[$kk]['label'];
        $dSub = function ($kk) use ($dC, $dLabOf) { $l = $dC[$kk]['label_all'] ?? ($dC[$kk]['short'] ?? $dC[$kk]['label']); return $l['fr'] . ' / ' . $l['ar']; };   // رأس العمود: التسمية القصيرة (الأشهر بسطر العنوان)
        $dFr = ['cnss' => 'CNSS', 'eoc' => 'Caisse des indemnités', 'tax' => 'Impôt sur le revenu'];
        $dAuto = in_array('cnss', $dK, true) && $dC['cnss']['per'] === 'auto';   // عمود «فترة الضمان» لكل مدرسة
        $dQNames = []; if ($dC['cnss']['per'] === 'auto') { $dSn = duesSchoolShortNames(); foreach (cnssQuarterlySchoolIds() as $qs) $dQNames[] = ($dSn[$qs][0] ?? (string)schoolNameById($qs, 'fr')) . ' / ' . ($dSn[$qs][1] ?? (string)schoolNameById($qs, 'ar')); }
        $dSy0 = (int)substr((string)currentSchoolYear(), 0, 4); $dSyList = range($dSy0 + 1, $dSy0 - 4); if (!in_array((int)$dC['eoc']['sy'], $dSyList, true)) $dSyList[] = (int)$dC['eoc']['sy']; rsort($dSyList);
    ?>
        <form method="GET" class="card no-print">
            <input type="hidden" name="report" value="dues_summary"><input type="hidden" name="kinds_set" value="1">
            <div class="card-body">
                <div class="dues-opts" style="display:grid;grid-template-columns:minmax(150px,auto) minmax(250px,1.2fr) minmax(400px,2fr) minmax(120px,.6fr) minmax(120px,.7fr);gap:8px 10px;align-items:center;max-width:1300px">
                    <div class="form-label mb-0">Afficher / شو بدّك تشوف</div><div class="form-label mb-0">Période / الفترة</div><div class="form-label mb-0">Mois / trimestre — الشهر / الفصل</div><div class="form-label mb-0">Année / السنة</div><div class="form-label mb-0">1 $ = ? L.L / سعر الدولار</div>
                    <?php foreach ($dLab as $kk => $kl): $c = $dC[$kk]; $isQ = $c['per'] === 'quarter'; $isM = $c['per'] === 'month'; $isA = $c['per'] === 'auto'; ?>
                        <label class="chk" style="font-weight:700;margin:0"><input type="checkbox" name="kinds[]" value="<?= $kk ?>" <?= in_array($kk, $dK, true) ? 'checked' : '' ?>> <?= e($kl) ?></label>
                        <select name="per_<?= $kk ?>" class="form-select" onchange="duesTog('<?= $kk ?>')">
                            <?php if ($kk === 'cnss'): ?><option value="auto" <?= $isA ? 'selected' : '' ?>>Selon l'établissement / حسب المؤسّسة</option><?php endif; ?>
                            <option value="month" <?= $isM ? 'selected' : '' ?>><?= $kk === 'cnss' ? 'Mensuel pour tous / شهري للكل' : 'Mensuel / شهري' ?></option>
                            <option value="quarter" <?= $isQ ? 'selected' : '' ?>><?= $kk === 'cnss' ? 'Trimestriel pour tous / فصلي للكل' : 'Trimestriel / فصلي' ?></option>
                        </select>
                        <div style="display:flex;gap:6px">
                            <select name="month_<?= $kk ?>" class="form-select" style="<?= $isQ ? 'display:none' : '' ?>" title="Mois / الشهر"><?php for ($m = 1; $m <= 12; $m++): ?><option value="<?= $m ?>" <?= $m === (int)$c['month'] ? 'selected' : '' ?>><?= monthName($m) ?></option><?php endfor; ?></select>
                            <select name="q_<?= $kk ?>" class="form-select" style="<?= $isM ? 'display:none' : '' ?>" title="Trimestre / الفصل"><?php for ($qq = 1; $qq <= 4; $qq++): $qmm = duesQuarter($kk, $qq, 2000)[0]; ?><option value="<?= $qq ?>" <?= $qq === (int)$c['q'] ? 'selected' : '' ?>><?= $qq ?> — <?= e(monthName($qmm[0])) ?> – <?= e(monthName($qmm[2])) ?></option><?php endfor; ?></select>
                        </div>
                        <div>
                            <input type="number" name="year_<?= $kk ?>" class="form-control" value="<?= (int)$c['ycal'] ?>" style="<?= ($kk === 'eoc' && $isQ) ? 'display:none' : '' ?>" title="Année civile / السنة الميلادية">
                            <?php if ($kk === 'eoc'): ?><select name="sy_eoc" class="form-select" style="<?= $isQ ? '' : 'display:none' ?>" title="Année scolaire / السنة المدرسية"><?php foreach ($dSyList as $sy_): ?><option value="<?= $sy_ ?>" <?= $sy_ === (int)$c['sy'] ? 'selected' : '' ?>><?= $sy_ ?>-<?= $sy_ + 1 ?></option><?php endforeach; ?></select><?php endif; ?>
                        </div>
                        <input type="text" name="rate_<?= $kk ?>" class="form-control" inputmode="decimal" value="<?= e(nfc($c['rate'], 2)) ?>">
                    <?php endforeach; ?>
                </div>
                <small style="display:block;color:var(--gray-600);margin-top:8px" dir="rtl">الضمان «حسب المؤسّسة»: المؤسّسات الفصلية (<?= e(implode('، ', array_map(fn($x) => explode(' / ', $x)[1], $dQNames)) ?: 'لا يوجد') ?>) بيطلع ضمانها عن الفصل والباقي عن الشهر — بتتغيّر من صفحة المدرسة. · صندوق التعويضات: الفصل 1 = تشرين الأول – كانون الأول (سنة مدرسية). · المالية والضمان: الفصل 1 = كانون الثاني – آذار (سنة ميلادية).</small>
                <div class="form-row cols-3" style="margin-top:10px">
                    <div class="form-group mb-0"><button class="btn btn-primary w-100">Afficher / عرض</button></div>
                    <?php reportSchoolPicker(); ?>
                </div>
            </div>
        </form>
        <script>function duesTog(k) { var f = document.querySelector('.dues-opts'); if (!f) return; var per = f.querySelector('[name=per_' + k + ']').value, m = f.querySelector('[name=month_' + k + ']'), q = f.querySelector('[name=q_' + k + ']'), y = f.querySelector('[name=year_' + k + ']'), sy = k === 'eoc' ? f.querySelector('[name=sy_eoc]') : null;
            m.style.display = per === 'quarter' ? 'none' : ''; q.style.display = per === 'month' ? 'none' : ''; if (sy) { sy.style.display = per === 'quarter' ? '' : 'none'; y.style.display = per === 'quarter' ? 'none' : ''; } }</script>
        <?php $dMeta = $P['uniform'] ? [$P['label']['fr'] . ' / ' . $P['label']['ar'], '1 $ = ' . nfc($P['rate'], 2) . ' L.L'] : array_map(fn($kk) => $dFr[$kk] . ' : ' . $dLabOf($kk)['fr'] . ' · 1 $ = ' . nfc($dC[$kk]['rate'], 2) . ' L.L / ' . $dLab[$kk] . ' : ' . $dLabOf($kk)['ar'] . " · \u{2066}1 $ = " . nfc($dC[$kk]['rate'], 2) . " L.L\u{2069}", $dK);   /* وجهان «FR / AR» لكل جهة — doclang يُظهر وجه لغة التقرير */ ?>
        <?= docSheetStart('Montants dus par école', 'المتوجّبات حسب المدرسة', $dMeta, ['month' => $P['months'][0], 'year' => $P['year'], 'comp' => false]) ?>
                <div class="report-table-wrap" dir="rtl"><table class="doc-table" dir="rtl">
                    <thead><tr><th>#</th><th>المدرسة</th><?php foreach ($dK as $kk): ?><th><?= e($dLab[$kk]) ?><?php if (!$P['uniform']): ?><small style="font-weight:400;display:block"><?= e($dSub($kk)) ?></small><?php endif; ?></th><th><?= e($dLab[$kk]) ?><br><small style="font-weight:400">$</small><?php if (!$P['uniform']): ?><small style="font-weight:400;display:block" dir="ltr">1 $ = <?= e(nfc($dC[$kk]['rate'], 2)) ?></small><?php endif; ?></th><?php endforeach; ?><?php if ($dMulti): ?><th style="background:#4338ca">المجموع</th><th style="background:#4338ca">المجموع<br><small style="font-weight:400">$</small></th><?php endif; ?></tr></thead>
                    <tbody>
                        <?php $dT = array_fill_keys($dK, 0); $dTu = array_fill_keys($dK, 0.0); $dG = 0; $dGu = 0.0; $rn = 0; $dLead = 2;
                        foreach ($dRows as $r): $rowT = 0; $rowU = 0.0; ?>
                            <tr><td><?= ++$rn ?></td><td style="text-align:start;font-weight:600"><span><?= e($r['fr'] . ' / ' . $r['ar']) ?></span><?php if ($dAuto && !empty($r['cnss_q'])): $pl = $dC['cnss']['qcfg']['short']; /* المؤسّسة الفصلية: فترة ضمانها تحت اسمها (الشهرية = الشهر المكتوب برأس العمود) — بلا عمود ولا سطر زائد فتبقى الورقة واحدة */ ?><small class="dues-per" style="display:block;font-weight:400;white-space:nowrap">CNSS : <?= e($pl['fr']) ?> / الضمان: <?= e($pl['ar']) ?></small><?php endif; ?></td>
                                <?php foreach ($dK as $kk): $v = (int)$r[$kk]; $u = round($dUsdK($v, $kk), 2); $dT[$kk] += $v; $dTu[$kk] += $u; $rowT += $v; $rowU += $u; ?><td><?= $v ? nfc($v, 0) : '' ?></td><td><?= $v ? nfc($u, 2) : '' ?></td><?php endforeach; ?>
                                <?php if ($dMulti): $dG += $rowT; $dGu += $rowU; ?><td style="background:#eef2ff"><strong><?= $rowT ? nfc($rowT, 0) : '' ?></strong></td><td style="background:#eef2ff"><strong><?= $rowT ? nfc($P['uniform'] ? $rowT / $P['rate'] : $rowU, 2) : '' ?></strong></td><?php endif; ?>
                            </tr>
                        <?php endforeach;
                        if (!$dK): ?><tr><td colspan="2" class="text-center text-muted">علِّم نوعاً واحداً على الأقلّ (الضمان / صندوق التعويضات / المالية)</td></tr>
                        <?php elseif ($dRows): ?>
                            <tr class="total-row" style="font-weight:700"><td colspan="<?= $dLead ?>" style="text-align:start">Total / المجموع</td>
                                <?php foreach ($dK as $kk): ?><td><?= nfc($dT[$kk], 0) ?></td><td><?= nfc($P['uniform'] ? $dUsdK($dT[$kk], $kk) : $dTu[$kk], 2) ?></td><?php endforeach; ?>
                                <?php if ($dMulti): ?><td style="background:#eef2ff"><strong><?= nfc($dG, 0) ?></strong></td><td style="background:#eef2ff"><strong><?= nfc($P['uniform'] ? $dG / $P['rate'] : $dGu, 2) ?></strong></td><?php endif; ?>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table></div>
        <?= docSheetEnd() ?>
    <?php elseif ($report === 'ecarts'):
        /* ⚖️📋 (17/12/2026) «لازم يكون في لائحة تطلع شو في فرق شهري او فصلي او سنوي» — المصدر الواحد filingsEcartRows (includes/filings.php) */
        $P = filingsEcartParams(); $eR = filingsEcartRows($db, $P, array_map('intval', selectedReportSchoolIds() ?: allActiveSchoolIdsCached()));
        $eD = fn(int $x) => $x === 0 ? '0' : '<b dir="ltr" style="color:#92400e">' . ($x > 0 ? '' : '-') . nfc(abs($x), 0) . '</b>'; ?>
        <form method="GET" class="card no-print" id="ecForm">
            <input type="hidden" name="report" value="ecarts"><input type="hidden" name="kinds_set" value="1">
            <div class="card-body">
                <div style="display:flex;gap:14px;flex-wrap:wrap;align-items:end">
                    <div><label class="form-label">Vue / العرض</label><select name="v" class="form-select" onchange="ecTog()"><option value="month" <?= $P['v'] === 'month' ? 'selected' : '' ?>>Mensuel / شهري</option><option value="quarter" <?= $P['v'] === 'quarter' ? 'selected' : '' ?>>Trimestriel / فصلي</option><option value="year" <?= $P['v'] === 'year' ? 'selected' : '' ?>>Annuel / سنوي</option></select></div>
                    <div data-v="month"><label class="form-label">Mois / الشهر</label><select name="month" class="form-select"><?php for ($m = 1; $m <= 12; $m++): ?><option value="<?= $m ?>" <?= $m === $P['month'] ? 'selected' : '' ?>><?= monthName($m) ?></option><?php endfor; ?></select></div>
                    <div data-v="quarter"><label class="form-label">Trimestre / الفصل</label><select name="q" class="form-select"><?php for ($q = 1; $q <= 4; $q++): ?><option value="<?= $q ?>" <?= $q === $P['q'] ? 'selected' : '' ?>><?= e(monthName($q * 3 - 2)) ?> – <?= e(monthName($q * 3)) ?></option><?php endfor; ?></select></div>
                    <div><label class="form-label">Année / السنة</label><input type="number" name="year" class="form-control" style="width:110px" value="<?= $P['year'] ?>"></div>
                    <?php foreach ($P['names'] as $kk => $kl): ?><label class="chk" style="font-weight:700;margin:0 0 8px"><input type="checkbox" name="kinds[]" value="<?= $kk ?>" <?= in_array($kk, $P['kinds'], true) ? 'checked' : '' ?>> <?= e($kl) ?></label><?php endforeach; ?>
                    <button class="btn btn-primary">Afficher / عرض</button>
                </div>
                <div class="form-row cols-3" style="margin-top:10px"><?php reportSchoolPicker(); ?></div>
            </div>
        </form>
        <script>function ecTog() { var f = document.getElementById('ecForm'); f.querySelectorAll('[data-v]').forEach(function (x) { x.style.display = x.getAttribute('data-v') === f.v.value ? '' : 'none'; }); } ecTog();</script>
        <?= docSheetStart('Écarts : dû et déclaré', 'الفروقات: المتوجّب والمصرَّح عنه', [$P['title']['fr'] . ' / ' . $P['title']['ar']], ['month' => $P['month'], 'year' => $P['year'], 'comp' => false]) ?>
                <div class="report-table-wrap" dir="rtl"><table class="doc-table" id="ecTable" dir="rtl">
                    <thead><tr><th>#</th><th>المؤسّسة</th><th>الفترة</th><th>المتوجّب</th><th>المصرَّح عنه</th><th>الفرق</th><th>غير مسجَّل بعد</th><th>الحالة</th></tr></thead>
                    <tbody>
                    <?php foreach ($P['kinds'] as $kk): $T = ['due' => 0, 'dec' => 0, 'diff' => 0, 'unrec' => 0]; $rn = 0; ?>
                        <tr class="cat-row"><td colspan="8" style="text-align:start;font-weight:700;background:#dbeafe"><?= e($P['names'][$kk]) ?></td></tr>
                        <?php foreach ($eR[$kk] as $r): foreach ($T as $k => $_) $T[$k] += $r[$k]; ?>
                        <tr data-ec="<?= $kk ?>"><td><?= ++$rn ?></td><td style="text-align:start;font-weight:600"><span><?= e($r['label']) ?></span></td><td><span><?= e($r['per']) ?></span></td><td><?= nfc($r['due'], 0) ?></td><td><?= $r['rec'] ? nfc($r['dec'], 0) : '' ?></td><td><?= $r['rec'] ? $eD($r['diff']) : '' ?></td><td><?= $r['unrec'] ? nfc($r['unrec'], 0) : '' ?></td><td><span><?= e(filingsEcartState($r)) ?></span> <a class="btn btn-sm btn-primary no-print no-export" href="<?= e($r['href']) ?>#filings"><i class="fas fa-<?= $r['rec'] < $r['n'] ? 'plus' : 'pen' ?>"></i> <?= $r['rec'] < $r['n'] ? 'Nouveau / إدخال' : 'Modifier / تعديل' ?></a></td></tr>
                        <?php endforeach; if (!$rn): ?><tr><td colspan="8" class="text-center text-muted">لا شيء لهذه الفترة</td></tr><?php else: ?>
                        <tr class="subtotal-row" style="font-weight:700;background:#e0e7ff"><td colspan="3" style="text-align:start">مجموع <?= e($P['names'][$kk]) ?></td><td><?= nfc($T['due'], 0) ?></td><td><?= nfc($T['dec'], 0) ?></td><td><?= $eD($T['diff']) ?></td><td><?= nfc($T['unrec'], 0) ?></td><td></td></tr>
                        <?php endif; endforeach; ?>
                    </tbody>
                </table></div>
        <?= docSheetEnd() ?>
    <?php elseif ($report === 'tax_summary'):
        $stmt = $db->prepare("SELECT ms.employee_id, " . empTypeAtSql('e.') . " AS employee_type, e.first_name_fr, e.last_name_fr, e.first_name_ar, e.last_name_ar, e.father_name_ar, e.father_name_fr, e.finance_ministry_number, e.school_id, e.social_status, e.spouse_works, e.payment_months_per_year, COALESCE(e.apply_family_deduction, 1) afd, COALESCE(e.grant_spouse_addition, 0) gsa, COALESCE(e.grant_children_addition, 0) gca, e.id eid, ms.base_salary_lbp, ms.base_plus_echelon_lbp, ms.transport_lbp, ms.income_tax_lbp, ms.taxable_base_lbp, ms.extra_lbp, ms.prime_fixe_lbp, ms.prime_fixe_usd_law, ms.aide_complementaire_lbp
                              FROM monthly_salaries ms JOIN employees e ON e.id = ms.employee_id
                              WHERE ms.year = ? AND ms.month = ? AND e.is_deleted = 0 AND (ms.base_plus_echelon_lbp > 0 OR ms.net_salary_lbp > 0 OR ms.total_due_lbp > 0) AND e.tax_subject = 1" . $schoolSql . $empYearFilter . $empTypeSql . "
                              ORDER BY e.school_id, FIELD(" . empTypeAtSql('e.') . ",'enseignant_titulaire','enseignant_contractuel','employe'), REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(COALESCE(NULLIF(e.first_name_ar,''),e.first_name_fr),'أ','ا'),'إ','ا'),'آ','ا'),'ى','ي'),'ة','ه'), REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(COALESCE(NULLIF(e.last_name_ar,''),e.last_name_fr),'أ','ا'),'إ','ا'),'آ','ا'),'ى','ي'),'ة','ه'), e.id");
        $stmt->execute(array_merge([$year, $month], $empYearParams));
        $data = $stmt->fetchAll();
        $t=0;$txExtra=0;$txAide=0;$txBase=0;
        // عمود «التنزيل العائلي» (طلب 2026-08-06 + تصحيحه: «الكشف شهري ⇒ التنزيل شهري،
        // وعموده قبل الخاضع للضريبة لأنه يُحسم منه»): حصّة الشهر = السنوي الساري ÷ 12
        // — ويتبع زرّ «تطبيق التنزيل العائلي» بملفه (مطفأ = 0). و«الراتب الخاضع للضريبة»
        // المعروض = بعد حسم حصّة التنزيل (فتركب الأعمدة كالتصريح). المصدر الواحد familyDedMonthShare.
        $fdOf = fn($r) => familyDedMonthShare($r, (int)$month, (int)$year);
    ?>
        <form method="GET" class="card no-print">
            <input type="hidden" name="report" value="tax_summary">
            <div class="card-body form-row cols-3">
                <div class="form-group mb-0"><label class="form-label">Mois / الشهر</label><select name="month" class="form-select"><?php for($m=1;$m<=12;$m++): ?><option value="<?=$m?>" <?=$m===$month?'selected':''?>><?=monthName($m)?></option><?php endfor; ?></select></div>
                <div class="form-group mb-0"><label class="form-label">Année / السنة</label><input type="number" name="year" class="form-control" value="<?= $year ?>"></div>
                <?php empTypePicker(); ?>
                <div class="form-group mb-0"><label class="form-label">&nbsp;</label><button class="btn btn-primary w-100">Afficher / عرض</button></div>
                <?php reportSchoolPicker(); ?>
            </div>
        </form>
        <?= docSheetStart('Impôt sur le revenu', 'كشف ضريبة الدخل الشهري', [monthName($month) . ' ' . $year . $empTypeTitle], ['month' => $month, 'year' => $year]) . fileVsStoredBanner($data, $month, $year) ?>
                <div class="report-table-wrap" dir="rtl"><table class="doc-table" dir="rtl">
                    <thead><tr><th>#</th><?php if ($multi): ?><th>المدرسة</th><?php endif; ?><th>الرقم المالي</th><th>الاسم</th><th>أساس الراتب</th><?= extraAideHeads('', $data, $month, $year) ?><th style="background:#4338ca">الراتب المركّب<br><small style="font-weight:400"><?= e(salaryCompLabel()) ?></small><?= rateHead('mkt', $month, $year) ?></th><th>التنزيل العائلي<br><small style="font-weight:400">حصّة الشهر — مطفأ بملفه = 0</small></th><th>الراتب الخاضع للضريبة<br><small style="font-weight:400">بعد حسم التنزيل</small></th><th>الضريبة</th></tr></thead>
                    <tbody>
                        <?php
                        $zX = ['base'=>0,'extra'=>0,'extra_usd'=>0,'aide'=>0,'composed'=>0,'composed_usd'=>0,'txb'=>0,'fded'=>0,'tax'=>0]; $G = $zX; $csL = $multi?4:3;
                        $drawTotal = function($label,$a,$isGrand) use ($csL, $repRate){
                            $bg=$isGrand?'':'background:#e0e7ff;'; $cls=$isGrand?'total-row':'subtotal-row'; ?>
                            <tr class="<?= $cls ?>" style="<?= $bg ?>font-weight:700"><td colspan="<?= $csL ?>" style="text-align:right"><?= e($label) ?></td>
                                <td><?= moneyLaw($a['base']) ?></td><?php if (salaryCompHas('extra')): ?><td><?= dualFromUsd($a['extra'], $a['extra_usd']) ?></td><?php endif; ?><?php if (salaryCompHas('aide')): ?><td><?= money($a['aide'], $repRate) ?></td><?php endif; ?>
                                <td style="background:#eef2ff"><strong><?= dualFromUsd($a['composed'], $a['composed_usd']) ?></strong></td>
                                <td><strong><?= money($a['fded'], $repRate) ?></strong></td><td><strong><?= money($a['txb'], $repRate) ?></strong></td><td><strong><?= money($a['tax'], $repRate) ?></strong></td></tr>
                        <?php };
                        $rn=0; $curCat=null; $sub=$zX;
                        foreach ($data as $r):
                            $cat=$r['employee_type'];
                            if ($cat !== $curCat):
                                if ($curCat !== null) $drawTotal('مجموع '.empCategoryTitle($curCat), $sub, false);
                                $sub=$zX; $curCat=$cat;
                                ?><tr class="cat-row"><td colspan="<?= ($multi?9:8) + compColsCount(false) ?>" style="text-align:right;font-weight:700;background:#dbeafe"><?= e(empCategoryTitle($cat)) ?></td></tr><?php
                            endif;
                            // التنزيل المعروض بحدّ الراتب الخاضع (ما بيصير نيغاتيف — قاعدة المستخدم + دليل المالية ص55) — داخل familyDedMonthShare
                            $fded43=$fdOf($r);
                            $add=['base'=>(int)$r['base_salary_lbp'],'extra'=>extraWageLbp($r),'extra_usd'=>extraWageUsd($r),'aide'=>aideCompLbp($r),'composed'=>composedSalaryLbp($r),'composed_usd'=>composedSalaryUsd($r),'fded'=>$fded43,'txb'=>taxableAfterFamilyDed($r,$fded43),'tax'=>(int)$r['income_tax_lbp']];
                            foreach ($add as $k=>$v){ $G[$k]+=$v; $sub[$k]+=$v; } ?>
                            <tr>
                                <td><?= ++$rn ?></td>
                                <?php if ($multi): ?><td><small><?= e(schoolNameById($r['school_id'])) ?></small></td><?php endif; ?>
                                <td><?= e($r['finance_ministry_number']) ?></td>
                                <td><?= e(empFullNameAr($r)) ?><?= empBadges($r, $db, $periodSchoolYear) ?></td>
                                <td><?= moneyLaw($r['base_salary_lbp'], [], $r, 'base') ?></td>
                                <?php if (salaryCompHas('extra')): ?><td><?= extraWageMoney($r) ?></td><?php endif; ?>
                                <?php if (salaryCompHas('aide')): ?><td><?= money(aideCompLbp($r), $repRate) ?></td><?php endif; ?>
                                <td style="background:#eef2ff"><strong><?= dualFromUsd(composedSalaryLbp($r), composedSalaryUsd($r)) ?></strong></td>
                                <td><?= money($add['fded'], $repRate) ?></td>
                                <td><?= money($add['txb'], $repRate) ?></td>
                                <td><strong><?= money($r['income_tax_lbp'], $repRate) ?></strong></td>
                            </tr>
                        <?php endforeach;
                        if ($data && $curCat !== null) $drawTotal('مجموع '.empCategoryTitle($curCat), $sub, false);
                        if (!$data): ?><tr><td colspan="<?= ($multi?9:8) + compColsCount(false) ?>" class="text-center text-muted">لا توجد بيانات</td></tr><?php endif; ?>
                        <?php if ($data) $drawTotal('المجموع العام — العدد: '.$rn, $G, true); ?>
                    </tbody>
                </table></div>
        <?= docSheetEnd() ?>
    <?php elseif ($report === 'eoc_summary'):
        $stmt = $db->prepare("SELECT ms.employee_id, e.first_name_fr, e.last_name_fr, e.first_name_ar, e.last_name_ar, e.father_name_ar, e.father_name_fr, e.caisse_number, e.school_id, ms.base_salary_lbp, ms.base_plus_echelon_lbp, ms.transport_lbp, ms.caisse_amount_lbp, ms.eoc_grade_lbp, ms.school_eoc_6_lbp, ms.extra_lbp, ms.prime_fixe_lbp, ms.prime_fixe_usd_law, ms.aide_complementaire_lbp
                              FROM monthly_salaries ms JOIN employees e ON e.id = ms.employee_id
                              WHERE ms.year = ? AND ms.month = ? AND e.is_deleted = 0 AND (ms.base_plus_echelon_lbp > 0 OR ms.net_salary_lbp > 0 OR ms.total_due_lbp > 0) AND " . empTypeAtSql('e.') . " = 'enseignant_titulaire'" . $schoolSql . $empYearFilter . "
                              ORDER BY e.school_id, FIELD(" . empTypeAtSql('e.') . ",'enseignant_titulaire','enseignant_contractuel','employe'), REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(COALESCE(NULLIF(e.first_name_ar,''),e.first_name_fr),'أ','ا'),'إ','ا'),'آ','ا'),'ى','ي'),'ة','ه'), REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(COALESCE(NULLIF(e.last_name_ar,''),e.last_name_fr),'أ','ا'),'إ','ا'),'آ','ا'),'ى','ي'),'ة','ه'), e.id");
        $stmt->execute(array_merge([$year, $month], $empYearParams));
        $data = $stmt->fetchAll();
        $te=0;$ts=0;$teg=0;$teEx=0;$teExU=0;$teAi=0;$teBaseE=0;$teComposed=0;$teComposedU=0;
    ?>
        <form method="GET" class="card no-print">
            <input type="hidden" name="report" value="eoc_summary">
            <div class="card-body form-row cols-3">
                <div class="form-group mb-0"><label class="form-label">Mois / الشهر</label><select name="month" class="form-select"><?php for($m=1;$m<=12;$m++): ?><option value="<?=$m?>" <?=$m===$month?'selected':''?>><?=monthName($m)?></option><?php endfor; ?></select></div>
                <div class="form-group mb-0"><label class="form-label">Année / السنة</label><input type="number" name="year" class="form-control" value="<?= $year ?>"></div>
                <div class="form-group mb-0"><label class="form-label">&nbsp;</label><button class="btn btn-primary w-100">Afficher / عرض</button></div>
                <?php reportSchoolPicker(); ?>
            </div>
        </form>
        <?= docSheetStart('Caisse EOC — retenues mensuelles', 'كشف صندوق التعليم الخاص الشهري', [monthName($month) . ' ' . $year], ['month' => $month, 'year' => $year]) . fileVsStoredBanner($data, $month, $year) ?>
                <div class="report-table-wrap" dir="rtl"><table class="doc-table" dir="rtl">
                    <thead><tr><th>#</th><?php if ($multi): ?><th>المدرسة</th><?php endif; ?><th>رقم الصندوق</th><th>الاسم</th><th>أساس الراتب</th><?= extraAideHeads('', $data, $month, $year) ?><th style="background:#4338ca">الراتب المركّب<br><small style="font-weight:400"><?= e(salaryCompLabel()) ?></small><?= rateHead('mkt', $month, $year) ?></th><th>الأجير<?= contribHead('eoc_employee_rate', $month, $year) ?></th><th>درجة/نصف راتب</th><th>المدرسة<?= contribHead('eoc_employer_rate', $month, $year) ?></th></tr></thead>
                    <tbody>
                        <?php $rn=0; foreach ($data as $r): $te += $r['caisse_amount_lbp']; $ts += $r['school_eoc_6_lbp']; $teg += $r['eoc_grade_lbp']; $teEx += extraWageLbp($r); $teExU += extraWageUsd($r); $teAi += aideCompLbp($r); $teBaseE += (int)$r['base_salary_lbp']; $teComposed += composedSalaryLbp($r); $teComposedU += composedSalaryUsd($r); ?>
                            <tr>
                                <td><?= ++$rn ?></td>
                                <?php if ($multi): ?><td><small><?= e(schoolNameById($r['school_id'])) ?></small></td><?php endif; ?>
                                <td><?= e($r['caisse_number']) ?></td>
                                <td><?= e(empFullNameAr($r)) /* 👨 الاسم الثلاثي بلوائح الصندوق (2026-10-08) */ ?><?= empBadges($r, $db, $periodSchoolYear) ?></td>
                                <td><?= moneyLaw($r['base_salary_lbp'], [], $r, 'base') ?></td>
                                <?php if (salaryCompHas('extra')): ?><td><?= extraWageMoney($r) ?></td><?php endif; ?>
                                <?php if (salaryCompHas('aide')): ?><td><?= money(aideCompLbp($r), $repRate) ?></td><?php endif; ?>
                                <td style="background:#eef2ff"><strong><?= dualFromUsd(composedSalaryLbp($r), composedSalaryUsd($r)) ?></strong></td>
                                <td><?= money($r['caisse_amount_lbp'], $repRate) ?></td>
                                <td><?= (int)$r['eoc_grade_lbp'] > 0 ? money($r['eoc_grade_lbp'], $repRate) : '—' ?></td>
                                <td><?= money($r['school_eoc_6_lbp'], $repRate) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (!$data): ?><tr><td colspan="<?= ($multi?9:8) + compColsCount(false) ?>" class="text-center text-muted">لا توجد بيانات</td></tr><?php endif; ?>
                        <?php if ($data): // لا تطبع صفّ مجاميع أصفار على شهر بلا بيانات (كان يظهر تحت «لا توجد بيانات») ?>
                        <tr class="total-row"><td colspan="<?= $multi?4:3 ?>">المجاميع — العدد: <?= $rn ?></td><td><?= moneyLaw($teBaseE) ?></td><?php if (salaryCompHas('extra')): ?><td><?= dualFromUsd($teEx, $teExU) ?></td><?php endif; ?><?php if (salaryCompHas('aide')): ?><td><?= money($teAi, $repRate) ?></td><?php endif; ?><td style="background:#eef2ff"><strong><?= dualFromUsd($teComposed, $teComposedU) ?></strong></td><td><?= money($te, $repRate) ?></td><td><?= money($teg, $repRate) ?></td><td><?= money($ts, $repRate) ?></td></tr>
                        <?php endif; ?>
                    </tbody>
                </table></div>
        <?= docSheetEnd() ?>
    <?php elseif ($report === 'employee_list'):
        // الفلتر الموحّد (نفس منتقي الفئة بكل التقارير)
        $empType = $empTypeSel;
        $typeSql = $empTypeSql;
        // فلترة حسب السنة الدراسية المختارة (سنة محددة = موظفو تلك السنة؛ كل السنين = الكل)
        [$yf, $yp] = yearEmploymentFilter(activeSchoolYear(), 'e.');
        $stmtEL = $db->prepare("SELECT e.* FROM employees e WHERE e.is_deleted = 0" . $schoolSqlEmp . $typeSql . $yf . " ORDER BY e.school_id, FIELD(" . empTypeAtSql('e.') . ",'enseignant_titulaire','enseignant_contractuel','employe'), REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(COALESCE(NULLIF(e.first_name_ar,''),e.first_name_fr),'أ','ا'),'إ','ا'),'آ','ا'),'ى','ي'),'ة','ه'), REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(COALESCE(NULLIF(e.last_name_ar,''),e.last_name_fr),'أ','ا'),'إ','ا'),'آ','ا'),'ى','ي'),'ة','ه'), e.id");
        $stmtEL->execute($yp);
        $data = $stmtEL->fetchAll();
        $typeLabels = [
            'enseignant_titulaire'   => 'أساتذة الملاك / Titulaires',
            'enseignant_contractuel' => 'أساتذة متعاقدون / Contractuels',
            'employe'                => 'موظفون / Employés',
        ];
        $listTitle = ($empType && isset($typeLabels[$empType])) ? $typeLabels[$empType]
                   : ($empTypeState['all'] ? 'كل الموظفين / Tout le personnel' : empTypeTitleFrom($empTypeState)); // ☑️ أكثر من فئة مشيّكة
    ?>
        <?php
        // سلسلة 2017: الراتب حسب الدرجة (لعمود الراتب)
        $scaleMap = [];
        $scaleMap = scaleSalaryMap();
        // آخر راتب محسوب لكل موظف (لأعمدة الإضافي/المكافأة/النقل + أساس الموظف الإداري الفعلي)
        // 🔴 يُفضَّل آخر راتب **ضمن السنة الدراسية النشطة**: السنوات المولّدة مسبقاً (المستقبلية)
        // بلا إضافي/نقل، فأخذ «آخر راتب بالمطلق» كان يُظهر أصفاراً مع أن السنة المعروضة فيها القيم.
        $bonusSy = activeSchoolYear();
        if ($bonusSy === 'all' || !preg_match('/^\d{4}-\d{4}$/', (string)$bonusSy)) $bonusSy = currentSchoolYear();
        $bonusMap = [];
        $bmQ = $db->prepare("SELECT ms.employee_id, ms.extra_lbp, ms.prime_fixe_lbp, ms.prime_fixe_usd_law, ms.aide_complementaire_lbp, ms.base_plus_echelon_lbp, ms.transport_lbp, ms.exchange_rate, ms.year, ms.month
                             FROM monthly_salaries ms
                             JOIN (SELECT employee_id, MAX(year*12+month) ym FROM monthly_salaries WHERE is_calculated=1 AND school_year=? GROUP BY employee_id) lt
                               ON lt.employee_id=ms.employee_id AND (ms.year*12+ms.month)=lt.ym AND ms.school_year=?");
        $bmQ->execute([$bonusSy, $bonusSy]);
        foreach ($bmQ as $b) $bonusMap[(int)$b['employee_id']] = $b;
        // من ليس له رواتب بالسنة النشطة → آخر راتب بالمطلق (متل السابق)
        foreach ($db->query("SELECT ms.employee_id, ms.extra_lbp, ms.prime_fixe_lbp, ms.prime_fixe_usd_law, ms.aide_complementaire_lbp, ms.base_plus_echelon_lbp, ms.transport_lbp, ms.exchange_rate, ms.year, ms.month
                             FROM monthly_salaries ms
                             JOIN (SELECT employee_id, MAX(year*12+month) ym FROM monthly_salaries WHERE is_calculated=1 GROUP BY employee_id) lt
                               ON lt.employee_id=ms.employee_id AND (ms.year*12+ms.month)=lt.ym") as $b) {
            $eid = (int)$b['employee_id'];
            if (!isset($bonusMap[$eid])) $bonusMap[$eid] = $b;
        }
        // مَن أرسل تحديثاً لملفّه عبر الرابط الموحّد (أي حالة) + تاريخ آخر إرسال — لعمود «حالة تحديث الملف»
        $submitMap = [];
        try {
            foreach ($db->query("SELECT employee_id, MAX(submitted_at) last_sub, COUNT(*) n FROM info_submissions WHERE employee_id IS NOT NULL GROUP BY employee_id") as $s) {
                $submitMap[(int)$s['employee_id']] = ['last' => $s['last_sub'], 'n' => (int)$s['n']];
            }
        } catch (Exception $e) { /* جدول الطلبات غير موجود بعد → الكل «لم يُرسل» */ }
        $submitStatusCell = function($r) use ($submitMap) {
            $s = $submitMap[(int)$r['id']] ?? null;
            if ($s) return '<span style="color:#15803d;font-weight:700"><i class="fas fa-circle-check"></i> أرسل</span><br><small style="color:#555">'.e(formatDate(substr((string)$s['last'],0,10))).'</small>';
            return '<span style="color:#b91c1c;font-weight:700"><i class="fas fa-circle-xmark"></i> لم يُرسل</span>';
        };
        // الأعمدة المتاحة: key => [label, دالة العرض]
        $availCols = [
            'code'    => ['Code', fn($r) => '<strong>'.e($r['employee_code']).'</strong>'],
            // 🌐 (2026-11-02 «التقرير عربي بس نصّه فرنسي») الاسم/الفئة/الوضع/الحالة بوجهين «FR / AR» فتُظهر لغة التقرير وجهها (doclang.js)؛ بلا اسم عربي ⇒ الفرنسي وحده
            'name'    => ['الاسم / Nom', fn($r) => empNamePair($r) . empBadges($r, $db, $bonusSy)], // 🆕 شارتا «جديد» و«ملف ناقص» (2026-09-23)
            'name_ar' => ['الاسم بالعربي / Nom (arabe)', fn($r) => e(empFullNameAr($r))],
            'type'    => ['الفئة / Type', fn($r) => e(employeeTypeLabel($r['employee_type'], 'fr') . ' / ' . employeeTypeLabel($r['employee_type'], 'ar'))],
            'tax'     => ['يخضع للضرائب / Soumis aux retenues', fn($r) => e(empDeductionsText($r))], // 🧾 (2026-11-02 طلبه) «ضرائب» = الضمان + الضريبة + الصندوق
            // الموظف الإداري: تُعرَض وظيفته بدل الشهادة (مطابق للتصدير — كانا مختلفَين)
            'diploma' => ['الشهادة / Diplôme', fn($r) => $r['employee_type'] === 'employe' ? jobTitleLabel($r['job_title'] ?? '') : diplomaLabel($r['diploma'])],
            'diploma_img' => ['صورة الشهادة / Copie du diplôme', fn($r) => reportDocThumb($r['diploma_doc_path'] ?? '')],
            'civil_img'   => ['صورة إخراج القيد / Extrait d\'état civil', fn($r) => reportDocThumb($r['id_document_path'] ?? '')],
            'submit_status' => ['تحديث الملف / Mise à jour', $submitStatusCell],
            'grade'   => ['الدرجة / Échelon', fn($r) => gradeDisplay($r)],
            // الأستاذ: راتب السلسلة حسب درجته. الموظف الإداري: راتبه الفعلي المتّفق عليه (لا سلسلة رتب — قانون العمل).
            'salary'  => ['الراتب (قانون) / Salaire', fn($r) => $r['employee_type'] === 'employe'
                            ? money((float)($bonusMap[(int)$r['id']]['base_plus_echelon_lbp'] ?? 0), isset($bonusMap[(int)$r['id']]) ? rowRate($bonusMap[(int)$r['id']]) : null)
                            : money($scaleMap[(int)round($r['current_grade'])] ?? 0)],
            'extra_wage' => ['الأجر الإضافي / Supplément', fn($r) => isset($bonusMap[(int)$r['id']]) ? extraWageMoney($bonusMap[(int)$r['id']]) : money(0)],
            'aide'    => ['مكافأة ومساعدة / Prime & aide', fn($r) => isset($bonusMap[(int)$r['id']]) ? money(aideCompLbp($bonusMap[(int)$r['id']]), rowRate($bonusMap[(int)$r['id']])) : money(0)],
            'transport' => ['تعويض النقل / Transport', fn($r) => isset($bonusMap[(int)$r['id']]) ? money((float)$bonusMap[(int)$r['id']]['transport_lbp'], rowRate($bonusMap[(int)$r['id']])) : money(0)],
            'composed' => ['الراتب المركّب / Salaire composé', fn($r) => isset($bonusMap[(int)$r['id']]) ? dualFromUsd(composedSalaryLbp($bonusMap[(int)$r['id']]), composedSalaryUsd($bonusMap[(int)$r['id']])) : money(0)],
            'nssf'    => ['ضمان / N° CNSS', fn($r) => e(cnssWithBirthYear($r['nssf_number'], $r['birth_date'] ?? '', ''))],
            'mof'     => ['مالية / N° MOF', fn($r) => e($r['finance_ministry_number'])],
            'caisse'  => ['صندوق / N° Caisse', fn($r) => e($r['caisse_number'])],
            'phone'   => ['هاتف / Tél.', fn($r) => e(implode(' / ', array_filter([trim($r['phone1']), trim($r['phone2'])])))],
            'email'   => ['Email', fn($r) => e($r['email'])],
            'address' => ['السكن / Adresse', fn($r) => e(trim(implode(' ', array_filter([$r['gouvernorat'],$r['district'],$r['ville'],$r['rue'],$r['immeuble']]))))],
            'birth'   => ['الولادة / Naissance', fn($r) => trim(formatDate($r['birth_date']).' '.e($r['birth_place']))],
            'social'  => ['عائلي / Famille', fn($r) => e(socialStatusLabel($r['social_status'], 'fr') . ' / ' . socialStatusLabel($r['social_status'], 'ar')) . ' ('.(int)$r['number_of_children'].')'],
            'hire'    => ['تاريخ الدخول / Date d\'embauche', fn($r) => formatDate(shownHireDate($r))],
            'titul'   => ['الملاك / Titularisation', fn($r) => formatDate(shownTitularizationDate($r))],
            'hours'   => ['ساعات/أسبوع / Heures/sem.', fn($r) => nfc((float)$r['hours_per_week'], 1, true)],
            'days'    => ['أيام/أسبوع / Jours/sem.', fn($r) => (int)$r['days_per_week']],
            'status'  => ['الحالة / Statut', fn($r) => '<span class="badge badge-'.employeeStatusLabel($r['status'])['badge'].'">'.e(employeeStatusLabel($r['status'], 'fr')['label'] . ' / ' . employeeStatusLabel($r['status'], 'ar')['label']).'</span>'],
            'gaps'    => ['ملف ناقص / Dossier incomplet', fn($r) => e(incompleteFileText($r, $db, $bonusSy))], // 🆕 (2026-09-23) النواقص بالتفصيل — فارغ للملف المكتمل
        ];
        $defaultCols = ['code','name','type','grade','hire','tax','status'];   // 📅🧾 (2026-11-02) + تاريخ الدخول + يخضع للضرائب
        $selectedCols = $_GET['cols'] ?? $defaultCols;
        if (!is_array($selectedCols)) $selectedCols = $defaultCols;
        $selectedCols = array_values(array_filter($selectedCols, fn($c) => isset($availCols[$c])));
        if (empty($selectedCols)) $selectedCols = $defaultCols;
        ?>
        <form method="GET" class="card no-print">
            <input type="hidden" name="report" value="employee_list">
            <div class="card-body">
                <div class="form-row cols-3">
                    <?php empTypePicker(); ?>
                    <?php reportSchoolPicker(); ?>
                </div>
                <label class="form-label" style="margin-top:14px;display:block">📋 المعلومات اللي بدّك ياها بالتقرير / Colonnes à afficher:</label>
                <?php /* ☑️ (2026-09-27 p1) مجموعات مُعنونة بشبكة مرصوفة بدل الرصّ الحرّ — كل معلومة بخانتها */
                $colGroups = [
                    ['Identité / الهوية',                 ['code', 'name', 'name_ar', 'type', 'birth', 'social']],
                    ['Poste & salaire / الوظيفة والراتب',  ['diploma', 'grade', 'salary', 'extra_wage', 'aide', 'transport', 'composed', 'hours', 'days']],
                    ['Numéros officiels / الأرقام الرسمية', ['nssf', 'mof', 'caisse']],
                    ['Dates / التواريخ',                    ['hire', 'titul']],
                    ['Contact / الاتصال',                   ['phone', 'email', 'address']],
                    ['Dossier & statut / الملف والحالة',    ['status', 'tax', 'gaps', 'submit_status', 'diploma_img', 'civil_img']],
                ];
                $grouped = array_merge(...array_map(fn($g) => $g[1], $colGroups)); $rest = array_diff(array_keys($availCols), $grouped); if ($rest) $colGroups[] = ['Autres / أخرى', array_values($rest)]; ?>
                <div class="school-checks">
                    <?php foreach ($colGroups as [$gTitle, $gKeys]): ?>
                    <div class="chk-group"><div class="chk-group-title"><?= e($gTitle) ?></div>
                        <?php foreach ($gKeys as $k): if (!isset($availCols[$k])) continue; $c = $availCols[$k]; ?>
                        <label class="chk"><input type="checkbox" name="cols[]" value="<?= $k ?>" <?= in_array($k, $selectedCols, true) ? 'checked' : '' ?>> <?= e($c[0]) ?></label>
                        <?php endforeach; ?>
                    </div>
                    <?php endforeach; ?>
                </div>
                <button class="btn btn-primary" style="margin-top:14px"><i class="fas fa-filter"></i> عرض التقرير / Afficher</button>
                <a class="btn btn-secondary" style="margin-top:14px" href="<?= BASE_URL ?>pages/name_check.php" title="أسماء فيها حرف كبير بنصّ الكلمة أو صغير بأوّلها أو فراغ زائد — للمراجعة والتصحيح"><i class="fas fa-spell-check"></i> Vérifier les noms / فحص الأسماء</a><?php /* 🔤 (2026-11-02) */ ?>
            </div>
        </form>
        <?php $ltParts = explode(' / ', $listTitle, 2); ?>
        <?= docSheetStart('Liste du personnel — ' . ($ltParts[1] ?? $listTitle), 'لائحة الموظفين — ' . $ltParts[0], array_values(array_filter(['العدد: ' . count($data), $taxSubSel !== '' ? ($taxSubSel === '1' ? 'الخاضعون للضريبة' : 'غير الخاضعين للضريبة') : ''])), ['comp' => false]) ?>
                <div class="report-table-wrap" dir="rtl"><table class="doc-table" dir="rtl">
                    <thead><tr>
                        <th>#</th>
                        <?php if ($multi): ?><th>المدرسة</th><?php endif; ?>
                        <?php foreach ($selectedCols as $k) echo '<th>'.e($availCols[$k][0]).'</th>'; ?>
                    </tr></thead>
                    <tbody>
                        <?php
                        // مجاميع الأعمدة المالية (إن اختيرت) — بالليرة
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
                        // ✍️ (2026-08-25) «بدي المجموع»: مجموع الدولار للأعمدة التي خاناتها بالعملتين
                        // = جمع أرقام الصفوف المدوّرة نفسها (الأرقام تركب)
                        // ✍️ (2026-08-28) «كل شي موحّد»: عمود «الراتب (قانون)» صار بالعملتين هو أيضاً
                        $colTotUsd = array_fill_keys(['salary','extra_wage','aide','transport','composed'], 0.0);
                        $rn=0; $curCat=null; foreach ($data as $r): ?>
                            <?= categoryHeaderRow($curCat, $r['employee_type'], count($selectedCols) + 1 + ($multi?1:0)) ?>
                            <tr>
                                <td><?= ++$rn ?></td>
                                <?php if ($multi): ?><td><small><?= e(schoolNameById($r['school_id'])) ?></small></td><?php endif; ?>
                                <?php foreach ($selectedCols as $k) {
                                    echo '<td>'.($availCols[$k][1])($r).'</td>';
                                    if (isset($sumCols[$k])) {
                                        $colTot[$k] += $sumCols[$k]($r);
                                        if (isset($colTotUsd[$k]))
                                            $colTotUsd[$k] += lbpToUsd($sumCols[$k]($r), isset($bonusMap[(int)$r['id']]) ? rowRate($bonusMap[(int)$r['id']]) : getExchangeRate());
                                    }
                                } ?>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (!$data): ?><tr><td colspan="<?= count($selectedCols) + 1 + ($multi?1:0) ?>" class="text-center text-muted">Aucun employé</td></tr><?php endif; ?>
                        <?php $hasMoneyCol = (bool)array_intersect($selectedCols, array_keys($sumCols)); ?>
                        <?php if ($hasMoneyCol): ?>
                        <tr class="total-row"><td colspan="<?= 1 + ($multi?1:0) ?>">المجموع (<?= count($data) ?>)</td>
                            <?php // المجموع بالعملتين متل الخانات (dualFromUsd يتبع زرّ العملة؛ «الراتب قانون» ليرة فقط)
                            foreach ($selectedCols as $k) echo '<td>'.(isset($sumCols[$k]) ? '<strong>'.(isset($colTotUsd[$k]) ? dualFromUsd($colTot[$k], $colTotUsd[$k]) : formatLBP($colTot[$k])).'</strong>' : '').'</td>'; ?>
                        </tr>
                        <?php else: ?>
                        <tr class="total-row"><td colspan="<?= count($selectedCols) + 1 + ($multi?1:0) ?>">العدد الإجمالي / Total : <strong><?= count($data) ?></strong></td></tr><?php /* 🌐 (2026-11-02) الرقم بعنصر مستقلّ حتى لا يختفي مع الوجه الفرنسي بالعربي */ ?>
                        <?php endif; ?>
                    </tbody>
                </table></div>
        <?= docSheetEnd() ?>
    <?php elseif ($report === 'annual_totals'):
        // 📊 المجاميع السنوية — بنود قابلة للاختيار + صفّ لكل مدرسة + صفّ مجاميع لكل بند (طلبه 2026-09-06)
        // المنطق والبنود بـincludes/report_helpers.php (annualTotalItems/annualTotalRows) — نفسها للتصدير.
        $atItems = annualTotalItems();
        $atGroups = annualTotalGroups();
        $atSel = annualTotalSelected();
        [$atRows, $atTot] = annualTotalRows($db, $schoolYear, $annualEmpFilter, $annualEmpParams, $empTypeSql, $schoolSql);
        $atCur = displayCurrency();
        $atCell = function ($lbp, $usd) use ($atCur) {
            if ($atCur === 'lbp') return formatLBP($lbp);
            if ($atCur === 'usd') return formatUSD($usd);
            return formatLBP($lbp) . '<span class="money-usd">' . formatUSD($usd) . '</span>';
        };
        $cyA = (int)date('Y'); $startA = ((int)date('n') >= 10) ? $cyA : $cyA - 1;
    ?>
        <form method="GET" class="card no-print">
            <input type="hidden" name="report" value="annual_totals">
            <div class="card-body form-row cols-3">
                <div class="form-group mb-0">
                    <label class="form-label"><i class="fas fa-calendar-alt"></i> Année scolaire / السنة الدراسية</label>
                    <select name="school_year" class="form-select">
                        <?php for ($ya = $startA + 1; $ya >= 2006; $ya--): $syA = $ya . '-' . ($ya + 1); ?>
                            <option value="<?= $syA ?>" <?= $syA === $schoolYear ? 'selected' : '' ?>><?= $syA ?></option>
                        <?php endfor; ?>
                    </select>
                </div>
                <?php empTypePicker(); ?>
                <div class="form-group mb-0" style="grid-column:1 / -1">
                    <label class="form-label"><i class="fas fa-list-check"></i> Rubriques du rapport / بنود التقرير — <small class="text-muted">اختر ما تريده بالتقرير (الكل افتراضياً)</small></label>
                    <div class="school-checks at-items">
                        <label class="chk all"><input type="checkbox" onclick="atToggleAll(this)" <?= count($atSel) === count($atItems) ? 'checked' : '' ?>> <strong>Toutes / الكل</strong></label>
                        <?php foreach ($atGroups as $gk => $gl): ?>
                            <div class="chk-group"><?php /* ☑️ (2026-09-27 p1) مجموعة مُعنونة بالشبكة المرصوفة */ ?>
                                <div class="chk-group-title"><?= e($gl[0]) ?> / <?= e($gl[1]) ?></div>
                                <?php foreach ($atItems as $k => $it): if ($it['g'] !== $gk) continue; ?>
                                    <label class="chk" style="margin:0"><input type="checkbox" name="items[]" value="<?= e($k) ?>" onclick="atOnCheck()" <?= in_array($k, $atSel, true) ? 'checked' : '' ?>> <?= e($it['ar']) ?></label>
                                <?php endforeach; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php reportSchoolPicker(); ?>
                <div class="form-group mb-0"><label class="form-label">&nbsp;</label><button class="btn btn-primary w-100"><i class="fas fa-search"></i> Afficher / عرض</button></div>
            </div>
        </form>
        <script>
        function atToggleAll(b){ document.querySelectorAll('.at-items input[name="items[]"]').forEach(c=>c.checked=b.checked); }
        function atOnCheck(){ var all=document.querySelectorAll('.at-items input[name="items[]"]'); var n=Array.from(all).filter(c=>c.checked).length; var ab=document.querySelector('.at-items .all input'); if(ab) ab.checked=(n===all.length); }
        </script>

        <?php // ↔️ (2026-09-13) «مجاميع سنوية» من خانة كشوف الرواتب (لوائح الدولة) ⇒ من الشمال لليمين — الاتجاه فقط ?>
        <?= docSheetStart('Totaux annuels par école et par rubrique', 'المجاميع السنوية — لكل مدرسة ولكل بند', [$schoolYear . $empTypeTitle, count($atSel) . ' بند' . (m13InReports() ? ' — مع شهر التعويض (13) لمن عنده' : ' — بلا شهر التعويض (13)')], ['dir' => 'rtl', 'annual' => true, 'law' => false]) ?>
                <div class="report-table-wrap" dir="rtl"><table class="doc-table" dir="rtl"><?php /* 🔁 (2026-10-22 «للدولة من اليمين للشمال») كانت ltr منذ 09-13؛ اللغة المختارة تقلبها */ ?>
                    <thead><tr>
                        <th>#</th><th>المدرسة / École</th><th>عدد الأشخاص<br><small style="font-weight:400;opacity:.8">Effectif</small></th><th>الأشهر المدفوعة<br><small style="font-weight:400;opacity:.8">Mois payés</small></th><?php /* 👥📅 (2026-09-27) رقمان بدل «عدد الكشوف» الغامض */ ?>
                        <?php foreach ($atSel as $k): ?><th><?= e(annualTotalLabel($k, 'ar')) ?><?= annualTotalRateHead($k, $schoolYear) ?><br><small style="font-weight:400;opacity:.8"><?= e(annualTotalLabel($k, 'fr')) ?></small></th><?php endforeach; ?>
                    </tr></thead>
                    <tbody>
                        <?php $rn = 0; foreach ($atRows as $r): ?>
                        <tr>
                            <td><?= ++$rn ?></td>
                            <td style="white-space:nowrap;text-align:right"><strong><?= e(schoolNameById($r['school_id'])) ?></strong></td>
                            <td><?= (int)$r['persons'] ?></td><td><?= (int)$r['cnt'] ?></td>
                            <?php foreach ($atSel as $k): ?><td style="white-space:nowrap"><?= $atCell($r[$k], $r[$k . '_usd']) ?></td><?php endforeach; ?>
                        </tr>
                        <?php endforeach; ?>
                        <?php if (!$atRows): ?><tr><td colspan="<?= 4 + count($atSel) ?>" class="text-center">لا كشوف محسوبة بهذا النطاق / Aucune fiche</td></tr><?php endif; ?>
                        <?php if (count($atRows) > 1): ?>
                        <tr class="total-row" style="background:var(--gold-light);font-weight:800">
                            <td colspan="2">المجموع / Total — <?= count($atRows) ?> مدارس</td>
                            <td><?= (int)$atTot['persons'] ?></td><td><?= (int)$atTot['cnt'] ?></td>
                            <?php foreach ($atSel as $k): ?><td style="white-space:nowrap"><?= $atCell($atTot[$k], $atTot[$k . '_usd']) ?></td><?php endforeach; ?>
                        </tr>
                        <?php endif; ?>
                    </tbody>
                </table></div>
                <?php if ($atRows): ?>
                <p class="text-muted" style="margin:10px 0 0;font-size:12px"><i class="fas fa-circle-info"></i>
                    «عدد الأشخاص» = من تقاضى راتباً بالمدرسة خلال السنة (بالمجموع: الشخص المنقول بين مدرستين يُعدّ مرّة). «الأشهر المدفوعة» = مجموع الشهور المحسوبة لكل الأشخاص (شخص × شهر). كل خانة = مجموع الشهور المحسوبة للسنة الدراسية <?= e($schoolYear) ?> بالمدرسة. الدولار يُجمع شهراً بشهر بسعر صرف كل شهر (بلا فراطات).
                    <?php if (in_array('total', $atSel, true) && !salaryCompHas('transport')): ?>النقل غير مشمول بالمتوجب لأن زرّ «الراتب يشمل» لا يتضمّنه.<?php endif; ?>
                    <?php if (m13InReports()): ?> شهر التعويض (13) لمن عنده بملفه مضاف إلى الرواتب والصافي والمتوجّب كما على بطاقته السنوية (بلا ضمان ولا ضريبة ولا صندوق) — يُشال من قائمة «المزيد».<?php else: ?> شهر التعويض (13) غير مشمول — يُضاف من قائمة «المزيد».<?php endif; ?>
                </p>
                <?php endif; ?>
        <?= docSheetEnd() ?>
    <?php elseif ($report === 'titularized'):
        // 🎓 الداخلون في الملاك بتاريخ معيّن — لكل مدرسة (طلب المستخدم 2026-08-27: «تقرير
        // بأسماء الأساتذة اللي دخلو في الملاك لكل مدرسة بتاريخ 1/10/2023»).
        // فلتر التاريخ حرّ (الافتراضي 1/10/2023) — المصدر titularization_date بملف الأستاذ،
        // والفئة أساتذة الملاك حصراً (الدخول في الملاك لا يعني المتعاقدين/الإداريين).
        // 🏫 (طلبه 2026-09-04) «تقرير أقدر أعرف الأساتذة الداخلين بسنة معيّنة لكل مدرسة، أنا أختار التاريخ والمدرسة —
        //    مثلاً 1/10/2023 مين بمدرسة معيّنة داخل على المدرسة»: نفس التقرير صار بوضعين —
        //    tmode=hire (الدخول إلى المدرسة، hire_date، كل الفئات) | tmode=titular (الدخول في الملاك، الملاك فقط)
        //    وبمدى: tspan=day (بهذا التاريخ بالضبط) | tspan=year (كل السنة الدراسية التي يقع فيها التاريخ: 1/10 → 30/9)
        // 📅 (2026-10-18 «لازم يكون في تقرير الأساتذة والموظفين اللي دخلوا إلى المدرسة 1-10 من نفس السنة») الافتراضي = 1/10 من السنة الدراسية المعروضة
        //    (كان 1/10/2023 ثابتاً) — «كل السنين» ⇒ 1/10 من السنة الدراسية الحالية.
        $tDefSy = preg_match('/^\d{4}-\d{4}$/', (string)activeSchoolYear()) ? activeSchoolYear() : schoolYearOfDate(date('Y-m-d'));
        $tdate = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_GET['tdate'] ?? '')) ? $_GET['tdate'] : (schoolYearToYears($tDefSy)[0] . '-10-01');
        $tmode = (($_GET['tmode'] ?? 'titular') === 'hire') ? 'hire' : 'titular';
        $tspan = (($_GET['tspan'] ?? 'day') === 'year') ? 'year' : 'day';
        $tcol  = $tmode === 'hire' ? 'e.hire_date' : 'e.titularization_date';
        $tTypeSql = $tmode === 'hire' ? '' : " AND e.employee_type = 'enseignant_titulaire'";
        if ($tspan === 'year') {
            $tsy = schoolYearOfDate($tdate);
            [$tsy1, $tsy2] = schoolYearToYears($tsy);
            $tFrom = $tsy1 . '-10-01'; $tTo = $tsy2 . '-09-30';
            $tWhere = " AND $tcol BETWEEN ? AND ?"; $tParams = [$tFrom, $tTo];
            $tLblFr = ($tmode === 'hire' ? "Entrés à l'école — année " : 'Entrés au cadre — année ') . $tsy;
            $tLblAr = ($tmode === 'hire' ? 'الداخلون إلى المدرسة خلال السنة الدراسية ' : 'الداخلون في الملاك خلال السنة الدراسية ') . $tsy . ' (' . formatDate($tFrom) . ' → ' . formatDate($tTo) . ')';
        } else {
            $tWhere = " AND $tcol = ?"; $tParams = [$tdate];
            $tLblFr = ($tmode === 'hire' ? "Entrés à l'école le " : 'Entrés au cadre le ') . formatDate($tdate);
            $tLblAr = ($tmode === 'hire' ? 'الداخلون إلى المدرسة بتاريخ ' : 'الداخلون في الملاك بتاريخ ') . formatDate($tdate);
        }
        // 🚪 (2026-09-28 «التارك ما لازم يبين بسنين بعد تركه ولا بمحل»): الداخلون بتاريخ كذا = من أساتذة السنة المعروضة فقط
        //    (yearEmploymentFilter الموحّد)؛ «كل السنين» = بلا فلتر (التاريخ القديم كما هو).
        $tMember = ''; $tMP = [];
        if (preg_match('/^\d{4}-\d{4}$/', (string)activeSchoolYear())) [$tMember, $tMP] = yearEmploymentFilter(activeSchoolYear(), 'e.');
        $stmtT = $db->prepare("SELECT e.* FROM employees e
                               WHERE e.is_deleted = 0" . $tTypeSql . $tWhere . $schoolSqlEmp . $tMember . "
                               ORDER BY e.school_id, FIELD(" . empTypeAtSql('e.') . ",'enseignant_titulaire','enseignant_contractuel','employe'), $tcol, REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(COALESCE(NULLIF(e.first_name_ar,''),e.first_name_fr),'أ','ا'),'إ','ا'),'آ','ا'),'ى','ي'),'ة','ه'), REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(COALESCE(NULLIF(e.last_name_ar,''),e.last_name_fr),'أ','ا'),'إ','ا'),'آ','ا'),'ى','ي'),'ة','ه'), e.id");
        $stmtT->execute(array_merge($tParams, $tMP));
        $data = $stmtT->fetchAll();
    ?>
        <form method="GET" class="card no-print">
            <input type="hidden" name="report" value="titularized">
            <div class="card-body form-row cols-3">
                <div class="form-group mb-0">
                    <label class="form-label"><i class="fas fa-door-open"></i> Type d'entrée / نوع الدخول</label>
                    <?php /* ☑️ (2026-09-29) خانات ظاهرة بدل القائمة المنسدلة (قاعدته: أي اختيار قصير = خانات) */ ?>
                    <div class="school-checks">
                        <label class="chk"><input type="radio" name="tmode" value="hire" <?= $tmode === 'hire' ? 'checked' : '' ?> autocomplete="off"> <span>Entrée à l'école (toutes catégories) / الدخول إلى المدرسة (كل الفئات)</span></label>
                        <label class="chk"><input type="radio" name="tmode" value="titular" <?= $tmode === 'titular' ? 'checked' : '' ?> autocomplete="off"> <span>Entrée au cadre (titulaires) / الدخول في الملاك (الملاك فقط)</span></label>
                    </div>
                </div>
                <div class="form-group mb-0">
                    <label class="form-label"><i class="fas fa-calendar-check"></i> Date / التاريخ</label>
                    <input type="date" name="tdate" class="form-control" value="<?= e($tdate) ?>">
                </div>
                <div class="form-group mb-0">
                    <label class="form-label"><i class="fas fa-calendar-days"></i> Période / المدى</label>
                    <div class="school-checks">
                        <label class="chk"><input type="radio" name="tspan" value="day" <?= $tspan === 'day' ? 'checked' : '' ?> autocomplete="off"> <span>À cette date exacte / بهذا التاريخ بالضبط</span></label>
                        <label class="chk"><input type="radio" name="tspan" value="year" <?= $tspan === 'year' ? 'checked' : '' ?> autocomplete="off"> <span>Toute l'année scolaire de cette date / كل السنة الدراسية لهذا التاريخ</span></label>
                    </div>
                </div>
                <div class="form-group mb-0"><label class="form-label">&nbsp;</label><button class="btn btn-primary w-100"><i class="fas fa-search"></i> Afficher / عرض</button></div>
                <?php reportSchoolPicker(); ?>
            </div>
        </form>
        <?php /* 📚 (2026-10-27 «ليش مش بتقرير الداخلون بتاريخ… يكون في كبسة استخدام أجير دغري») ⇒ الصفحة الجماعية بنفس المدارس والتاريخ والداخلين مشيّك عليهم */
              if ($tmode === 'hire' && $data && function_exists('canEdit') && canEdit()):
                  $bkSch = ''; foreach ((array)selectedReportSchoolIds() as $bs) $bkSch .= '&schools[]=' . (int)$bs;
                  $bkUrl = BASE_URL . 'pages/attestations_bulk.php?type=cnss_hire&hire=' . rawurlencode($tdate) . '&span=' . $tspan . $bkSch; ?>
        <div class="no-print" style="display:flex;gap:10px;flex-wrap:wrap;align-items:center;margin:0 0 10px;padding:10px 14px;border:1px solid #bae6fd;background:#f0f9ff;border-radius:10px">
            <strong style="color:#075985"><i class="fas fa-layer-group"></i> لكل الداخلين بهذا التقرير (<?= count($data) ?>):</strong>
            <a class="btn btn-primary" href="<?= $bkUrl ?>"><i class="fas fa-shield-halved"></i> استخدام أجير بالضمان — طباعة / إيميل / واتساب</a>
            <?php /* 🧾 (2026-11-04) ر3 المالية للخاضعين للضرائب فقط (الصفحة الجماعية تفلترهم تلقائياً لنماذج الدولة) */ ?>
            <a class="btn btn-primary" style="background:#0e7490" href="<?= BASE_URL ?>pages/attestations_bulk.php?type=mof_r3&tax=1&hire=<?= rawurlencode($tdate) ?>&span=<?= $tspan . $bkSch ?>"><i class="fas fa-file-invoice-dollar"></i> ر3 المالية — للخاضعين للضرائب</a>
            <a class="btn btn-light" href="<?= BASE_URL ?>pages/attestations_bulk.php?hire=<?= rawurlencode($tdate) ?>&span=<?= $tspan . $bkSch ?>"><i class="fas fa-file-lines"></i> إفادة أخرى للكل</a>
        </div>
        <?php endif; ?>
        <?= docSheetStart($tLblFr, $tLblAr, ['العدد: ' . count($data)], ['comp' => false]) ?>
                <div class="report-table-wrap" dir="rtl"><table class="doc-table" dir="rtl">
                    <thead><tr>
                        <th>#</th>
                        <?php if ($multi): ?><th>المدرسة / École</th><?php endif; ?>
                        <th>الاسم / Nom</th>
                        <?php /* 🛡️ (2026-10-27 «بتقرير الداخلين بتاريخ 1/10: قدّام الاسم يخضع للضرائب أو لا، ورقم الضمان إذا بملفه — حتى أعرف أيّ نموذج استخدام أطبع»)
                                 «ضرائب» عنده = الضمان أوّلاً (وتلقائياً ضريبة الدخل)؛ الصندوق معروف من الفئة فلا عمود له.
                                 رقم الضمان يظهر فقط إذا كان حقيقياً (hasNssfNumber: «0»/«1» القديمة ≠ رقم) — وإلا الخانة فاضية = نموذج «لا يحمل رقم». */
                              $tCnssCols = [
                                  // 🧾 (2026-11-04) المصدر الواحد empTaxSubject (ضمان + ضريبة دخل) = نفس فلتر ر3 بالإفادات الجماعية؛ غير الخاضع يظهر سببه
                                  'tax_subj' => ['يخضع للضرائب / Soumis aux retenues', fn($r) => empTaxSubject($r) ? 'نعم / Oui' : 'لا / Non'],
                                  'nssf'     => ['رقم الضمان / N° CNSS', fn($r) => hasNssfNumber($r['nssf_number'] ?? '') ? cnssWithBirthYear($r['nssf_number'], $r['birth_date'] ?? '', '') : ''],
                              ]; ?>
                        <?php foreach ($tCnssCols as $c): ?><th><?= e($c[0]) ?></th><?php endforeach; ?>
                        <th>الشهادة / Diplôme</th><th>الدرجة الحالية / Échelon</th>
                        <th>دخول المدرسة / Embauche</th><th>دخول الملاك / Titularisation</th><th>الحالة / Statut</th>
                    </tr></thead>
                    <tbody>
                        <?php
                        $colsN = ($multi ? 8 : 7) + count($tCnssCols);
                        $rn = 0; $curSch = null; $schN = 0;
                        // صفّ عدد المدرسة (عند تعدد المدارس) — «لكل مدرسة» بمجموع فرعي
                        $schSum = function($sid, $n) use ($colsN, $tmode) {
                            return '<tr class="subtotal-row" style="background:#e0e7ff;font-weight:700"><td colspan="' . $colsN . '" style="text-align:right">' . ($tmode === 'hire' ? 'عدد الداخلين إلى المدرسة' : 'عدد الداخلين في الملاك') . ' — ' . e(schoolNameById($sid)) . ': ' . $n . '</td></tr>';
                        };
                        foreach ($data as $r):
                            if ($multi && $curSch !== null && (int)$r['school_id'] !== $curSch) { echo $schSum($curSch, $schN); $schN = 0; }
                            if ($multi && (int)$r['school_id'] !== $curSch): $curSch = (int)$r['school_id']; ?>
                                <tr class="cat-row"><td colspan="<?= $colsN ?>" style="text-align:right;font-weight:700;background:#dbeafe"><i class="fas fa-school"></i> <?= e(schoolNameById($curSch)) ?></td></tr>
                            <?php endif; $schN++; ?>
                            <tr>
                                <td><?= ++$rn ?></td>
                                <?php if ($multi): ?><td><small><?= e(schoolNameById($r['school_id'])) ?></small></td><?php endif; ?>
                                <td><strong><?= e(empFullNameAr($r)) ?></strong><?= empBadges($r, $db, activeSchoolYear() === 'all' ? currentSchoolYear() : activeSchoolYear()) ?></td>
                                <?php foreach ($tCnssCols as $k => $c): $txt = (string)($c[1])($r); ?>
                                    <td style="white-space:nowrap;<?= $txt === 'لا / Non' ? 'color:#92400e;font-weight:700' : '' ?>"<?= $k === 'nssf' ? ' dir="ltr"' : '' ?>><?= e($txt) ?></td>
                                <?php endforeach; ?>
                                <td><?= diplomaLabel($r['diploma']) ?></td>
                                <td><?= e(gradeDisplay($r)) ?></td>
                                <td><?= formatDate(shownHireDate($r)) ?></td>
                                <td><?= formatDate(shownTitularizationDate($r)) ?></td>
                                <td><span class="badge badge-<?= employeeStatusLabel($r['status'])['badge'] ?>"><?= e(employeeStatusLabel($r['status'])['label']) ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if ($multi && $curSch !== null) echo $schSum($curSch, $schN); ?>
                        <?php if (!$data): ?><tr><td colspan="<?= $colsN ?>" class="text-center text-muted"><?= $tmode === 'hire' ? 'لا يوجد من دخل المدرسة بهذا التاريخ / Aucune entrée à l\'école à cette date' : 'لا يوجد أساتذة دخلوا الملاك بهذا التاريخ / Aucun enseignant titularisé à cette date' ?></td></tr><?php endif; ?>
                        <?php if ($data): ?><tr class="total-row"><td colspan="<?= $colsN ?>">العدد الإجمالي / Total: <?= $rn ?></td></tr><?php endif; ?>
                    </tbody>
                </table></div>
        <?= docSheetEnd() ?>
    <?php elseif ($report === 'new_teachers'):
        // 🆕 (2026-09-23) «بدي تقرير اسمه الأساتذة الجداد وفيه ملاحظة مين مكمّل ملفه المالي ومين لا — وأكيد فيه كامل المعلومات عن ملفه»:
        //    كل من دخل المدرسة ضمن السنة الدراسية المختارة (المصدر الواحد newTeachersReportRows) + كل أعمدة الملف (newTeachersReportCols)
        //    + ملاحظة الملف المالي (✅ راتب محسوب / ❌ لا راتب + النواقص) + المصدر (رابط/يدوي) + زرّ «أكمل الملف».
        $data = newTeachersReportRows($db, $schoolYear, $schoolSqlEmp, $empTypeSql);
        $ntCols = newTeachersReportCols();
        $ntOk = count(array_filter($data, fn($r) => $r['fin_ok'])); $ntNo = count($data) - $ntOk;
        $cyN = (int)date('Y'); $startN = ((int)date('n') >= 10) ? $cyN : $cyN - 1;
        [$ntY1, $ntY2] = schoolYearToYears($schoolYear);
    ?>
        <form method="GET" class="card no-print">
            <input type="hidden" name="report" value="new_teachers">
            <div class="card-body form-row cols-3">
                <div class="form-group mb-0">
                    <label class="form-label"><i class="fas fa-calendar-alt"></i> Année scolaire / السنة الدراسية</label>
                    <select name="school_year" class="form-select">
                        <?php for ($yn = $startN + 1; $yn >= 2006; $yn--): $syN = $yn . '-' . ($yn + 1); ?>
                            <option value="<?= $syN ?>" <?= $syN === $schoolYear ? 'selected' : '' ?>><?= $syN ?></option>
                        <?php endfor; ?>
                    </select>
                </div>
                <?php empTypePicker(); ?>
                <div class="form-group mb-0"><label class="form-label">&nbsp;</label><button class="btn btn-primary w-100"><i class="fas fa-search"></i> Afficher / عرض</button></div>
                <?php reportSchoolPicker(); ?>
            </div>
        </form>
        <?= docSheetStart('Nouveaux enseignants — ' . $schoolYear, 'الأساتذة الجدد — الداخلون خلال السنة الدراسية ' . $schoolYear . ' (' . formatDate($ntY1 . '-10-01') . ' → ' . formatDate($ntY2 . '-09-30') . ')' . $empTypeTitle,
                ['العدد: ' . count($data) . ' — ✅ الملف المالي مكتمل: ' . $ntOk . ' — ❌ غير مكتمل: ' . $ntNo], ['comp' => false]) ?>
                <div class="report-table-wrap" dir="rtl"><table class="doc-table" dir="rtl" style="font-size:11px">
                    <thead><tr>
                        <th>#</th>
                        <?php if ($multi): ?><th>المدرسة / École</th><?php endif; ?>
                        <?php foreach ($ntCols as $k => $c): ?><th<?= $k === 'note' ? ' style="min-width:260px"' : '' ?>><?= e($c[0]) ?></th><?php endforeach; ?>
                        <th class="no-print"></th>
                    </tr></thead>
                    <tbody>
                        <?php
                        $colsN = count($ntCols) + 2 + ($multi ? 1 : 0);
                        $rn = 0; $curSch = null; $schN = 0; $schOk = 0;
                        $schSum = function($sid, $n, $ok) use ($colsN) {
                            return '<tr class="subtotal-row" style="background:#e0e7ff;font-weight:700"><td colspan="' . $colsN . '" style="text-align:right">عدد الجدد — ' . e(schoolNameById($sid)) . ': ' . $n . ' (✅ مكتمل: ' . $ok . ' — ❌ غير مكتمل: ' . ($n - $ok) . ')</td></tr>';
                        };
                        foreach ($data as $r):
                            if ($multi && $curSch !== null && (int)$r['school_id'] !== $curSch) { echo $schSum($curSch, $schN, $schOk); $schN = 0; $schOk = 0; }
                            if ($multi && (int)$r['school_id'] !== $curSch): $curSch = (int)$r['school_id']; ?>
                                <tr class="cat-row"><td colspan="<?= $colsN ?>" style="text-align:right;font-weight:700;background:#dbeafe"><i class="fas fa-school"></i> <?= e(schoolNameById($curSch)) ?></td></tr>
                            <?php endif; $schN++; if ($r['fin_ok']) $schOk++; ?>
                            <tr style="<?= $r['fin_ok'] ? '' : 'background:#fffbeb' ?>">
                                <td><?= ++$rn ?></td>
                                <?php if ($multi): ?><td><small><?= e(schoolNameById($r['school_id'])) ?></small></td><?php endif; ?>
                                <?php foreach ($ntCols as $k => $c): $txt = (string)($c[1])($r); ?>
                                    <td<?= $k === 'note' ? ' style="text-align:right;' . ($r['fin_ok'] ? 'color:#166534' : 'color:#92400e;font-weight:700') . '"' : ($k === 'phone' || $k === 'email' ? ' dir="ltr"' : '') ?>><?= $k === 'name_fr' ? '<strong>' . e($txt) . '</strong>' : (strpos($txt, '⚠️') !== false ? '<span style="color:#b45309;font-weight:700">' . e($txt) . '</span>' : e($txt)) ?></td>
                                <?php endforeach; ?>
                                <td class="no-print"><a class="btn btn-sm <?= $r['fin_ok'] ? 'btn-secondary' : 'btn-warning' ?>" href="<?= BASE_URL ?>pages/employees.php?action=edit&id=<?= (int)$r['id'] ?>"><i class="fas fa-pen"></i> <?= $r['fin_ok'] ? 'الملف' : 'أكمل الملف' ?></a></td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if ($multi && $curSch !== null) echo $schSum($curSch, $schN, $schOk); ?>
                        <?php if (!$data): ?><tr><td colspan="<?= $colsN ?>" class="text-center text-muted">لا أساتذة جدداً بهذه السنة / Aucun nouvel enseignant cette année</td></tr><?php endif; ?>
                        <?php if ($data): ?><tr class="total-row"><td colspan="<?= $colsN ?>">العدد الإجمالي / Total: <?= $rn ?> — ✅ الملف المالي مكتمل: <?= $ntOk ?> — ❌ غير مكتمل: <?= $ntNo ?></td></tr><?php endif; ?>
                    </tbody>
                </table></div>
        <?= docSheetEnd() ?>
    <?php endif; ?>

    <script>
    // منتقي المدارس: "الكل" يلغي الباقي، واختيار مدرسة يلغي "الكل"
    function toggleAllSchools(allBox){
        if(allBox.checked){
            document.querySelectorAll('input[name="schools[]"]').forEach(c=>c.checked=false);
        }
    }
    function onSchoolCheck(){
        var any = Array.from(document.querySelectorAll('input[name="schools[]"]')).some(c=>c.checked);
        var allBox = document.querySelector('.school-checks .all input');
        if(allBox) allBox.checked = !any;
    }
    </script>
<?php endif; ?>

<?php include __DIR__ . '/../includes/footer.php'; ?>

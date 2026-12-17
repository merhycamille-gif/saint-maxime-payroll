<?php
/**
 * official_forms.php — النماذج الرسمية اللبنانية (وزارة المالية + الضمان + صندوق التعويضات)
 * أُعيد بناؤها لتطابق النماذج الرسمية الحقيقية (Desktop\نماذج) وتُعبَّأ حسب كل أستاذ.
 *   - وزارة المالية (أخضر): ر3/ر5/ر6/ر6ت/ر10
 *   - الضمان (أزرق): إعلام استخدام/ترك أجير (41A) · إفادة عمل (489) · تصريح زوجة (485A) · التصريح السنوي (386)
 *   - تقارير داخلية: بطاقة الأستاذ · لائحة الهيئة · صندوق · كشف رواتب · فروقات · تقرير عام
 *
 * الاستعمال: official_forms.php?form=<نوع>&employee_id=<id>&year=<y>&month=<m>
 */
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/report_helpers.php';
require_once __DIR__ . '/../includes/eos_forms.php'; // 🏦 نماذج تعويض نهاية الخدمة p1/p2/p3 (2026-09-19)
require_once __DIR__ . '/../includes/report_export.php';
requireLogin();
// لا نشترط مدرسة واحدة — التقارير المجمّعة تعمل مع عدة مدارس/الكل،
// والنماذج الفردية تأخذ مدرستها من الموظف المختار.

$db = getDB();
$form = preg_replace('/[^a-z0-9_]/', '', $_GET['form'] ?? '');
$GLOBALS['msa_m13_opt'] = in_array($form, ['employer_cost', 'general_report'], true);   // 🎁 (2026-10-18) خيار «شهر التعويض» — تقارير المصاريف السنوية فقط
$employeeId = (int)($_GET['employee_id'] ?? 0);
$year = (int)($_GET['year'] ?? date('Y'));
$month = (int)($_GET['month'] ?? date('n'));
$schoolYear = $_GET['school_year'] ?? activeSchoolYear();
if ($schoolYear === 'all') $schoolYear = currentSchoolYear();
// 🔒 تحقّق من شكل السنة: قيمة غير صالحة كانت تُفرِّغ فلتر السنة (yearEmploymentFilter)
// فيُحتسب كل التاريخ بالتصاريح المؤسّسية، وتُسبّب «Undefined array key 1» بتفكيك السنة.
if (!preg_match('/^\d{4}-\d{4}$/', (string)$schoolYear)) $schoolYear = currentSchoolYear();
msaTypeYear($schoolYear);   // 🔁 الفئة بصفة السنة المعروضة
$month = ($month >= 1 && $month <= 12) ? $month : (int)date('n');
$year  = ($year >= 2000 && $year <= 2100) ? $year : (int)date('Y');
$school = currentSchool();
// 🔵 نموذج لأستاذ محدّد في وضع «كل المدارس»: المؤسسة صاحبة العمل هي **مدرسة الأستاذ**
// (كان $school = null فتُطبَع ترويسة فارغة وتظهر تحذيرات «قراءة من قيمة فارغة»).
if (!$school && $employeeId > 0) {
    $sOwn = $db->prepare("SELECT s.* FROM employees e JOIN schools s ON s.id = e.school_id
                           WHERE e.id = ? AND e.is_deleted = 0" . schoolScopeSql('e.school_id'));
    $sOwn->execute([$employeeId]);
    $school = $sOwn->fetch() ?: null;
}
// 🔵 النماذج المؤسّسية (تصاريح الضريبة والضمان) تُصدَر باسم مؤسسة واحدة ورقمها لدى الضمان.
// في وضع «كل المدارس» كان $school = null فتُطبَع الترويسة فارغة وتُدمَج أرقام كل المدارس
// في تصريح واحد بلا رقم صاحب عمل. الآن نطلب اختيار مدرسة بوضوح.
$institutionForms = ['tax_r5','tax_r10','tax_r7','tax_emp_report','tax_r13','cnss_annual','cnss_contrib_monthly','cnss_contrib_annual','cnss_nominative_monthly'];   // 📨 tax_r13 (2026-11-05)
$ofSchoolPicked = false; // 🏫 مدرسة واحدة اختيرت بالرابط (&school_id=) من ضمن المختارة
$ofSchoolGroup = false;  // 🏫 (2026-09-25 «بدي اختار أو وحدة لحالها أو مجموعة») عدة مدارس مختارة ⇒ التصريح للمجموعة معاً
if (in_array($form, $institutionForms, true) && !$school) {
    $school = institutionSchoolPick();
    if ($school) { $ofSchoolPicked = true; }
    else { $school = institutionGroupSchool(strpos($form, 'cnss_') === 0); $ofSchoolGroup = $school && !empty($school['_group_ids']); } // 🏛️ (2026-10-16) الضمان: صاحب عمل واحد لكل تصريح
    if (!$school) { $_SESSION['flash_error'] = 'لا مدارس فاعلة / Aucune école active.'; header('Location: ' . BASE_URL . 'pages/tax_declarations.php'); exit; }
}
if ($form === 'eoc_quarterly' && isset($_GET['school_id']) && ($pE = institutionSchoolPick())) { $school = $pE; $ofSchoolPicked = true; }   // 🏛️ 17/12/2026: بيان الصندوق لمدرسة واحدة من الرابط
$lang = $_SESSION['lang'] ?? 'fr';

require_once __DIR__ . '/../includes/filings.php'; filingsHandle($db);   // 🧾📎 filings-20261207: حفظ/رفع/عرض «التصريح والوصل» (قبل أي إخراج)
eosHandlePost($db); // 🏦 حفظ/حذف خانات نماذج نهاية الخدمة المعدَّلة يدوياً (قبل أي إخراج)
// 🏛️ حفظ «معلومات المؤسسة للنماذج الرسمية» (mof_profile — ر5/ر6/ر10 طبق الأصل 2026-08-23)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_mof_profile']) && $school) {
    requireCsrf();
    ensureMofProfile20260823();
    $keys = ['gov','caza','town','quarter','street','cadastral','lot','building','floor','fax','pob','region','email',
             'trade_name','rep_name','rep_title','contact_name','contact_reg','contact_phone','contact_fax',
             'preparer_name','preparer_reg','preparer_phone','preparer_fax','signer_name','signer_title'];
    $p = [];
    foreach ($keys as $k) $p[$k] = trim((string)($_POST['mof_' . $k] ?? ''));
    $db->prepare("UPDATE schools SET mof_profile=? WHERE id=?")
       ->execute([json_encode($p, JSON_UNESCAPED_UNICODE), (int)$school['id']]);
    $_SESSION['flash_success'] = 'انحفظت معلومات المؤسسة — رح تنزل تلقائياً بنماذج ر5/ر6/ر10 / Informations de l\'établissement enregistrées.';
    $qs = $_GET ? ('?' . http_build_query($_GET)) : '';
    header('Location: ' . BASE_URL . 'pages/official_forms.php' . $qs);
    exit;
}

/** صندوق تعبئة معلومات المؤسسة (يُحفَظ مرة واحدة لكل مدرسة — ينزل بر5/ر6/ر10) */
function mofProfileBox($school) {
    ensureMofProfile20260823();
    $db = getDB();
    $st = $db->prepare("SELECT mof_profile FROM schools WHERE id=?");
    $st->execute([(int)$school['id']]);
    $prof = mofProfile(['mof_profile' => $st->fetchColumn(), 'email' => $school['email'] ?? '']);
    $f = function ($k, $lblFr, $lblAr) use ($prof) {
        return '<div class="form-group"><label class="form-label">' . e($lblFr) . ' / ' . e($lblAr) . '</label>'
             . '<input type="text" name="mof_' . e($k) . '" class="form-control" value="' . e($prof[$k]) . '"></div>';
    };
    $filled = count(array_filter($prof));
    ob_start(); ?>
    <details class="no-print" style="border:1px solid #bae6fd;background:#f0f9ff;border-radius:10px;padding:10px 16px;margin-bottom:14px" <?= $filled < 5 ? 'open' : '' ?>>
        <summary style="font-weight:700;color:#0369a1;cursor:pointer"><i class="fas fa-building"></i>
            Informations de l'établissement (adresse + responsables) / معلومات المؤسسة للنماذج الرسمية — تُحفَظ مرة واحدة وتنزل تلقائياً
        </summary>
        <form method="POST" action="" style="margin-top:10px">
            <?= csrfField() ?>
            <input type="hidden" name="save_mof_profile" value="1">
            <div class="form-row cols-3">
                <?= $f('trade_name', 'Enseigne commerciale', 'الشهرة التجارية') ?>
                <?= $f('gov', 'Gouvernorat', 'محافظة') ?>
                <?= $f('caza', 'Caza', 'قضاء') ?>
                <?= $f('town', 'Localité', 'منطقة - بلدة') ?>
                <?= $f('quarter', 'Quartier', 'الحي') ?>
                <?= $f('street', 'Rue', 'الشارع') ?>
                <?= $f('cadastral', 'Zone cadastrale', 'المنطقة العقارية') ?>
                <?= $f('lot', 'N° lot/section', 'رقم العقار/القسم') ?>
                <?= $f('building', 'Immeuble', 'المبنى') ?>
                <?= $f('floor', 'Étage', 'الطابق') ?>
                <?= $f('fax', 'Fax', 'فاكس') ?>
                <?= $f('pob', 'B.P. n°', 'صندوق البريد: رقم') ?>
                <?= $f('region', 'Région (B.P.)', 'المنطقة') ?>
                <?= $f('email', 'E-mail', 'البريد الإلكتروني') ?>
                <?= $f('rep_name', 'Représentant — nom complet', 'ممثل المؤسسة — الاسم الكامل') ?>
                <?= $f('rep_title', 'Qualité', 'الصفة') ?>
                <?= $f('contact_name', 'Chargé du courrier — nom', 'المكلف بتبليغ البريد — الاسم') ?>
                <?= $f('contact_reg', 'Son n° d\'enregistrement (Finances)', 'رقم تسجيله (المالية)') ?>
                <?= $f('contact_phone', 'Son téléphone', 'هاتفه') ?>
                <?= $f('contact_fax', 'Son fax', 'فاكسه') ?>
                <?= $f('preparer_name', 'Préparateur de la déclaration — nom', 'الذي ساهم بتحضير التصريح — الاسم') ?>
                <?= $f('preparer_reg', 'Son n° d\'enregistrement', 'رقم تسجيله') ?>
                <?= $f('preparer_phone', 'Son téléphone', 'هاتفه') ?>
                <?= $f('preparer_fax', 'Son fax', 'فاكسه') ?>
                <?= $f('signer_name', 'Signataire de l\'attestation — nom', 'الموقّع على الإفادة — الاسم') ?>
                <?= $f('signer_title', 'Sa qualité', 'صفته') ?>
            </div>
            <button class="btn btn-primary"><i class="fas fa-floppy-disk"></i> Enregistrer / احفظ معلومات المؤسسة</button>
        </form>
    </details>
    <?php return ob_get_clean();
}

// فلترا «موظفي الفترة» الموحّدان (نفس مصدر بيان صندوق التعويضات yearEmploymentFilter) —
// يُطبّقان على كل تصاريح وكشوف المؤسسة فيستبعدان المحذوفين والتاركين وصفوف الأشباح، فلا
// يُحتسب موظفون سابقون من سنوات ماضية تركها الاستيراد على جدول الرواتب.
//  - بحسب السنة الدراسية المعروضة $schoolYear (للتقارير السنوية المؤسّسية):
[$ofYearFilter, $ofYearParams] = yearEmploymentFilter($schoolYear, 'e.');
//  - بحسب السنة الدراسية المشتقّة من شهر/سنة الفترة (للكشوف الشهرية؛ تشرين الأول = سنة جديدة):
$ofMonthSchoolYear = ($month >= 10) ? ($year . '-' . ($year + 1)) : (($year - 1) . '-' . $year);
[$ofMonthFilter, $ofMonthParams] = yearEmploymentFilter($ofMonthSchoolYear, 'e.');

// 🧑‍🏫 فلترا الفئة والخضوع للضريبة الموحّدان («بدي بكل التقارير» 2026-08-04) — نفس فلترَي
// صفحة التقارير: يدخلان استعلام كل نموذج/كشف جماعي، ويظهر المختار على رأس المستند المطبوع.
// ☑️ (2026-09-25) الفئة = خانات تشييك: المشيّكة فقط تبيّن، ولا واحدة ⇒ لا أحد (المصدر الواحد empTypeSelection)
$empTypeState = empTypeSelection();
$empTypeSel = (!$empTypeState['all'] && count($empTypeState['sel']) === 1) ? $empTypeState['sel'][0] : '';
$taxSubSel = in_array($_GET['tax_sub'] ?? '', ['1', '0'], true) ? $_GET['tax_sub'] : '';
$ofEmpFilter = empTypeSqlFrom($db, $empTypeState)
             . ($taxSubSel !== '' ? " AND e.tax_subject = " . (int)$taxSubSel : '');
// 🏫 منتقي المدارس بالتقرير العام: «الكل» (بلا schools[]) = تصفير الاختيار المحفوظ بالجلسة — قبل رسم المنتقي والاستعلام
if (isset($_GET['schools_set']) && !isset($_GET['schools'])) $_SESSION['report_schools'] = [];
// ↔️ (2026-09-13 «اللوائح اللي منقدّمها للدولة اللبنانية — المالية والضمان وصندوق التعويضات — بس اللي بخانة كشوف الرواتب
//    ما عدا بطاقة الأستاذ السنوية: من الشمال لليمين — الاتجاه بس»): كشوف خانة «كشوف الرواتب» بمركز التقارير تُعرَض LTR دائماً.
//    الاتجاه فقط (الأعمدة والأرقام والنصوص كما هي). البطاقة السنوية (annual_slip) لا تُمَسّ. المصدر الواحد: ofStateLtrForms().
function ofStateLtrForms(): array { return ['salary_all', 'salary_detail', 'payment_list', 'employer_cost', 'full_register']; }
// 🔤 (2026-09-14 «أسماء الأساتذة باللوائح اللي من الشمال لليمين يكونوا باللغة الأجنبية كمان»): خانة الاسم بلوائح الدولة الأربع
//    (salary_all/payment_list/full_register/salary_detail) = الاسم العربي + الاسم الفرنسي تحته بسطر ثانٍ (المصدر الواحد). employer_cost بلا أسماء.
function ofStateNameCell(array $r): string {
    $ar = empFullNameAr($r);
    $fr = empFullNameFr($r);
    if ($ar === '') return '<span class="nm-fr" dir="ltr">' . e($fr) . '</span>';
    if ($fr === '') return e($ar);
    return e($ar) . '<br><span class="nm-fr" dir="ltr">' . e($fr) . '</span>';
}
$ofDir = 'rtl';   // 🔁 (2026-10-22 «صحّح معلوماتك: للدولة من اليمين للشمال») الافتراضي rtl للجميع (كان ltr لكشوف الدولة منذ 09-13)؛ اللغة المختارة بالشريط تقلبه (doclang: فرنسي ⇒ ltr)
// نسخة لاستعلامات بلا alias (FROM employees WHERE ...)
$ofEmpFilterPlain = str_replace(' e.', ' ', $ofEmpFilter);
// نسخة لاستعلامات الرواتب بلا join مع الموظفين (FROM monthly_salaries ms WHERE ...)
$ofEmpFilterMs = $ofEmpFilter !== ''
    ? " AND ms.employee_id IN (SELECT id FROM employees WHERE 1=1" . $ofEmpFilterPlain . ")"
    : '';
$ofFilterTitle = empTypeTitleFrom($empTypeState)
               . ($taxSubSel !== '' ? ((empTypeTitleFrom($empTypeState) !== '' ? ' — ' : '') . ($taxSubSel === '1' ? 'الخاضعون للضريبة' : 'غير الخاضعين للضريبة')) : '');

// النماذج التي تحتاج موظفاً محدّداً (تُعبَّأ لكل أستاذ)
$perEmployee = ['cnss_employ','cnss_terminate','cnss_work','cnss_wife',
                'teacher_card','eoc_card','tax_register','tax_r6','tax_r6t',
                'tax_r4','cnss_employ2','cnss_work_detail','cnss_eos_invite',
                'cnss_eos_wage','cnss_parent','cnss_eos_settle','cnss_eos_doc','cnss_eos_2y','cnss_eos_annual'];
// 🏦 نماذج نهاية الخدمة (الضمان) للخاضعين لقانون العمل فقط = الموظف الإداري والأستاذ المتعاقد (الملاك نهاية خدمته من صندوق التعويضات)
$laborLawOnly = ['cnss_eos_doc','cnss_eos_2y','cnss_eos_annual'];
// نماذج خاصة بالموظف الإداري فقط (الأستاذ ياخذ نهاية خدمته من صندوق التعويضات)
$employeeOnly = ['cnss_eos_settle'];
// نماذج خاصة بالملاك فقط (صندوق التعويضات = الأستاذ الملاك)
$titulaireOnly = ['eoc_card'];
// نماذج خاصة بالأساتذة (بطاقة الأستاذ فيها درجة/مواد/مرحلة — لا تخصّ الموظف الإداري)
$teacherOnly = ['teacher_card'];

$titles = [
    'cnss_employ'    => 'Déclaration d\'embauche d\'un salarié (CNSS 41A) / إعلام عن استخدام أجير (CNSS 41A)',
    'cnss_terminate' => 'Déclaration de cessation de travail d\'un salarié (CNSS 41A) / إعلام عن ترك أجير عمله (CNSS 41A)',
    'cnss_employ2'   => 'Déclaration d\'embauche d\'un salarié + charges de famille (CNSS 2-AA) / تصريح باستخدام أجير + العيال (CNSS 2-AA)',
    'cnss_work'      => 'Attestation de travail (CNSS 489) / إفادة عمل لمن يهمه الأمر (CNSS 489)',
    'cnss_work_detail'=> 'Attestation de travail — maladie (détaillée) (CNSS 2M) / إفادة عمل — مرض (مفصّلة) (CNSS 2M)',
    'cnss_wife'      => 'Déclaration concernant l\'épouse (CNSS 485A) / تصريح عن الزوجة (CNSS 485A)',
    'cnss_annual'    => 'Déclaration nominative annuelle (CNSS 386) / التصريح الاسمي السنوي (CNSS 386)',
    'cnss_nominative_monthly' => 'État mensuel des cotisations CNSS — nominatif détaillé / كشف اشتراكات الضمان الشهري — اسمي مفصّل',
    'salary_detail'  => 'Détail des salaires — tous les enseignants/employés / معلومات تفصيلية عن الراتب — جميع الأساتذة/الموظفون',
    'cnss_contrib_monthly' => 'Déclaration mensuelle CNSS (CNSS 190A) / تصريح الضمان الشهري (CNSS 190A)',
    'cnss_contrib_annual'  => 'Déclaration trimestrielle CNSS (CNSS 190A) / تصريح الضمان الفصلي (CNSS 190A)',
    'cnss_taswiya'   => 'Régularisation annuelle CNSS (formulaire officiel, 4 feuilles) / تسوية الضمان السنوية — طبق الأصل (cnss 351)',
    'cnss_eos_invite'=> 'Convocation/attestation de fixation des salaires — fin de service (CNSS 215A) / دعوة/إفادة تحديد الأجور — نهاية الخدمة (CNSS 215A)',
    'cnss_eos_wage'  => 'Attestation du dernier salaire — fin de service (CNSS 207) / إفادة بالأجر الأخير — نهاية الخدمة (CNSS 207)',
    'cnss_eos_settle'=> 'Demande de liquidation de l\'indemnité de fin de service — employé (CNSS) / طلب تصفية تعويض نهاية الخدمة — للموظف (CNSS)',
    'cnss_parent'    => 'Demande d\'enquête sociale pour le parent (CNSS 482) / طلب تحقيق اجتماعي للوالد (CNSS 482)',
    'tax_r5'         => 'Formulaire R5 — déclaration annuelle de l\'impôt sur les salaires / نموذج ر5 — تصريح سنوي عن ضريبة الرواتب',
    'tax_r6'         => 'Formulaire R6 — état annuel individuel / نموذج ر6 — كشف سنوي إفرادي',
    'tax_r6t'        => 'Formulaire R6/T — état annuel individuel rectificatif / نموذج ر6/ت — تعديل كشف سنوي إفرادي',
    'tax_r4'         => 'Formulaire R4 — fiche de renseignements + charges de famille / نموذج ر4 — بيان معلومات + جدول العيال',
    'tax_r7'         => 'Formulaire R7 — état des départs en cours d\'année / نموذج ر7 — كشف تاركي العمل خلال السنة',
    'tax_emp_report' => 'Impôt sur le revenu — enseignant/employé (détaillé) / تقرير ضريبة الدخل - الأستاذ/الموظف',
    'tax_r10'        => 'Formulaire R10 — état périodique de versement de l\'impôt / نموذج ر10 — بيان دوري بتأدية الضريبة',
    'tax_register'   => 'Formulaire R3 — demande d\'inscription d\'un nouveau salarié / نموذج ر3 — طلب تسجيل مستخدم/أجير جديد',
    'tax_r13'        => 'Formulaire R1-3 — lettre de demande d\'enregistrement (accompagne les R3) / نموذج ر3-1 — كتاب طلب تسجيل مستخدمين/أجراء (المرافق لطلبات ر3)',
    'teacher_card'   => 'Fiche de l\'enseignant / بطاقة الأستاذ',
    'teaching_staff' => 'Liste du corps enseignant / لائحة الهيئة التعليمية',
    'eoc_card'       => 'Fiche du titulaire — Caisse d\'indemnités / بطاقة ملاك — صندوق التعويضات',
    'eoc_staff'      => 'État général (titulaires/contractuels) — Caisse d\'indemnités / بيان عام (ملاك/متعاقدين) — صندوق التعويضات',
    'eoc_quarterly'  => 'Retenues trimestrielles — Caisse d\'indemnités / المحسومات الفصلية — صندوق التعويضات',
    'salary_all'     => 'État des salaires de tous les employés / كشف رواتب كل الموظفين',
    'differences'    => 'État des écarts / augmentations / كشف الفروقات / الزيادة',
    'general_report' => 'Rapport général récapitulatif / تقرير عام بالمجاميع',
    'payment_list'   => 'État de paiement / liste de paie / كشف الدفع / لائحة الرواتب',
    'employer_cost'  => 'Coût total pour l\'établissement / كلفة المؤسسة الإجمالية',
    'full_register'  => 'Tous les enseignants — état complet avec coûts / جميع الأساتذة — كشف شامل بالكلفة',
    'staff_stats'    => 'Statistiques du personnel / إحصاءات الموظفين',
    'general_info'   => 'Informations générales sur le personnel / معلومات عامة عن الموظفين',
];
$titles += eosForms(); // 🏦 مستند التصفية + جدول السنتين + جدول الأجور السنوية
// 📬 (2026-11-04 «بعتت بيان عام وصل المتعاقد وما وصل الملاك»): الفئة بالعنوان ⇒ موضوع الإيميل واسم ملف الـPDF يميّزان الملاك عن المتعاقدين
//    (كانا متطابقَين «État général (titulaires/contractuels)» فلا يُعرَف أيّ الرسالتين وصلت). الفرنسي بلا عربي والعربي بلا فرنسي كي يبقى التقسيم FR/AR سليماً.
if ($form === 'eoc_staff') {
    $eocCatT = (($_GET['cat'] ?? 'titulaire') === 'contractuel') ? 'contractuel' : 'titulaire';
    $titles['eoc_staff'] = $eocCatT === 'contractuel' ? 'État général (Contractuels) — Caisse d\'indemnités / بيان عام (المتعاقدون) — صندوق التعويضات'
                                                      : 'État général (Titulaires) — Caisse d\'indemnités / بيان عام (الداخلون في الملاك) — صندوق التعويضات';
}
$pageTitle = $titles[$form] ?? 'Rapports officiels / تقارير رسمية';
$currentPage = 'reports';

/* ===== دوال جلب البيانات ===== */
function ofGetEmployee($db, $id) {
    $stmt = $db->prepare("SELECT * FROM employees WHERE id = ? AND is_deleted = 0 AND " . schoolScopeWhere('school_id'));
    $stmt->execute([$id]);
    return $stmt->fetch();
}
// 🏦📅 (2026-10-18 «ببيان عام صندوق التعويضات ديما بدك تحطّ الراتب بعد التدرّج تبع 1-10 لأن نحنا منقدّم البيان قبل 31-12 من بداية السنة —
//    إنت معتمد راتب كانون الثاني وهيدا غلط») راتب تشرين الأول (أوّل السنة الدراسية المعروضة) لكل موظف؛ إن لم يُحسب بعد ⇒ أوّل شهر
//    محسوب بتلك السنة؛ وإن لا شيء ⇒ آخر راتب (ofLatestSalary). استعلام واحد لكل الموظفين.
function ofOctoberSalary($db, $empId, $sy = null) {
    $sy = $sy ?: activeSchoolYear();
    if ($sy === 'all' || !preg_match('/^\d{4}-\d{4}$/', (string)$sy)) $sy = currentSchoolYear();
    static $bulk = [];
    if (!isset($bulk[$sy])) {
        $bulk[$sy] = [];
        [$y1] = schoolYearToYears($sy);
        $q = $db->prepare("SELECT ms.* FROM monthly_salaries ms WHERE ms.is_calculated = 1 AND ms.school_year = ?
                           ORDER BY ms.employee_id, (ms.year = ? AND ms.month = 10) DESC, ms.year, ms.month");
        $q->execute([$sy, (int)$y1]);
        foreach ($q->fetchAll() as $r) { $e = (int)$r['employee_id']; if (!isset($bulk[$sy][$e])) $bulk[$sy][$e] = $r; }
    }
    return $bulk[$sy][(int)$empId] ?? ofLatestSalary($db, $empId);
}

function ofLatestSalary($db, $empId, $year = null) {
    $sql = "SELECT * FROM monthly_salaries WHERE employee_id = ? AND is_calculated = 1";
    $params = [$empId];
    if ($year) { $sql .= " AND year = ?"; $params[] = $year; }
    else {
        // النماذج تعرض «عن السنة المدرسية النشطة» — فضّل آخر راتب **ضمنها**:
        // السنوات المولّدة مسبقاً (المستقبلية) تكون بلا إضافي/مكافآت/نقل، فأخذ «آخر راتب
        // بالمطلق» كان يُظهر أصفاراً مع أن رواتب السنة المعروضة فيها القيم الصحيحة.
        $sy = activeSchoolYear();
        if ($sy === 'all' || !preg_match('/^\d{4}-\d{4}$/', (string)$sy)) $sy = currentSchoolYear();
        // 🚀 (2026-10-03 «بدي البرنامج كلو سريع»): الكشوف تنادي هذه الدالّة لكل موظف (300+ استعلام بالصفحة) — من النداء الرابع
        // تُحمَّل آخر رواتب السنة لكل الموظفين باستعلام واحد (GET فقط؛ نفس الصفّ: الأحدث سنة/شهراً ضمن السنة الدراسية).
        static $calls = 0, $bulk = [];
        if (++$calls > 3 && function_exists('msaLookupOn') && msaLookupOn()) {
            if (!isset($bulk[$sy])) {
                $bulk[$sy] = [];
                $bq = $db->prepare("SELECT ms.* FROM monthly_salaries ms JOIN (SELECT employee_id, MAX(year * 100 + month) ym FROM monthly_salaries WHERE is_calculated = 1 AND school_year = ? GROUP BY employee_id) x
                    ON x.employee_id = ms.employee_id AND ms.year * 100 + ms.month = x.ym WHERE ms.is_calculated = 1 AND ms.school_year = ? ORDER BY ms.id");
                $bq->execute([$sy, $sy]);
                foreach ($bq->fetchAll() as $br) { $be = (int)$br['employee_id']; if (!isset($bulk[$sy][$be])) $bulk[$sy][$be] = $br; }
            }
            if (isset($bulk[$sy][(int)$empId])) return $bulk[$sy][(int)$empId];
        } else {
        $stmt = $db->prepare($sql . " AND school_year = ? ORDER BY year DESC, month DESC LIMIT 1");
        $stmt->execute(array_merge($params, [$sy]));
        $row = $stmt->fetch();
        if ($row) return $row;
        }
        // لا رواتب بالسنة النشطة → آخر راتب بالمطلق (متل السابق)
    }
    $sql .= " ORDER BY year DESC, month DESC LIMIT 1";
    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetch();
}
// تجميع سنوي لراتب أستاذ خلال السنة الدراسية (للنماذج الضريبية الإفرادية)
function ofAnnualAgg($db, $empId, $schoolYear) {
    $stmt = $db->prepare("SELECT
        SUM(base_plus_echelon_lbp) AS base,
        SUM(extra_lbp+prime_fixe_lbp+aide_complementaire_lbp) AS extra,
        SUM(extra_lbp+prime_fixe_lbp) AS extra_wage,
        SUM(" . extraWageUsdSql('') . ") AS extra_wage_usd,
        SUM(aide_complementaire_lbp) AS aide,
        SUM(aide_complementaire_lbp/NULLIF(exchange_rate,0)) AS aide_usd,
        SUM(family_allowance_lbp) AS family,
        SUM(transport_lbp) AS transport,
        SUM(transport_lbp/NULLIF(exchange_rate,0)) AS transport_usd,
        SUM(taxable_base_lbp) AS taxable,
        SUM(income_tax_lbp) AS tax,
        SUM(cnss_amount_lbp) AS cnss_emp,
        SUM(school_cnss_8_lbp) AS cnss_school,
        SUM(caisse_amount_lbp+eoc_grade_lbp+school_eoc_6_lbp) AS eoc,
        COUNT(*) AS months
        FROM monthly_salaries WHERE employee_id = ? AND school_year = ?");
    $stmt->execute([$empId, $schoolYear]);
    return $stmt->fetch() ?: [];
}
$genderMark = fn($e,$g)=> '';

$emp = $employeeId ? ofGetEmployee($db, $employeeId) : null;
// النموذج الفردي يأخذ ترويسة مدرسة الموظف المختار (يدعم وضع عدة مدارس/الكل)
if ($emp) {
    $schStmt = $db->prepare("SELECT * FROM schools WHERE id = ? AND is_deleted = 0");
    $schStmt->execute([$emp['school_id']]);
    $school = $schStmt->fetch() ?: $school;
}
// 🏛️ نماذج الضمان كلها تصدر باسم صاحب العمل المسجَّل برقمه لدى الصندوق
// (25-82-043 ⇒ «الراهبات المخلصيات لسيدة البشارة» — بطلب المستخدم 2026-08-19):
if (strpos($form, 'cnss') === 0 && $school) $school = cnssEmployerSchool($school);
// 🏛️ ر3 صار طبق الأصل حصراً («عمول شغلك صح دغري» 2026-08-22): باختيار الموظف ينتقل
// لشاشة النموذج الرسمي المعبّى (mof_r3 بالإفادات — صورة النموذج + القيم + PDF/Excel)
// بدل النسخة المبنية HTML القديمة التي انشالت من هالصفحة نهائياً.
if ($form === 'tax_register' && $emp) {
    header('Location: ' . BASE_URL . 'pages/attestations.php?employee_id=' . (int)$emp['id'] . '&type=mof_r3');
    exit;
}
// 🏛️📄 (2026-10-17 «إعلام استخدام أجير / أجير عنده رقم / ترك أجير / إفادة عمل للضمان كنّا عاملينهم مرتّبين إكسل ووورد وPDF — هلّق غلط»)
// نماذج الضمان الفردية الأربعة لها نسخة رسمية طبق الأصل معبّأة (صفحة الإفادات + official_export: PDF/Excel على قالب الصندوق نفسه).
// النسخة HTML القديمة هنا كانت تعطي من الشريط إكسل/وورد عامّين (نسخ الشاشة سطراً سطراً) ⇒ باختيار الموظف ننتقل للنموذج الرسمي
// كما ر3. (raw=1 = احتياط official_export حين تغيب ملفات القالب ⇒ تبقى النسخة المبنية هنا بلا دوران.)
if ($emp && empty($_GET['raw'])) {
    $hasReg = hasNssfNumber($emp['nssf_number'] ?? ''); // مسجّل سابقاً بالصندوق ⇒ نموذج «أجير عنده رقم» («0»/«1» بالملفات القديمة ≠ رقم — 2026-10-27)
    $offType = ['cnss_employ' => ($hasReg ? 'cnss_hire_reg' : 'cnss_hire_new'),
                'cnss_employ2' => 'cnss_hire_new', 'cnss_terminate' => 'cnss_leave', 'cnss_work' => 'cnss_travail',
                'cnss_work_detail' => 'cnss_travail'][$form] ?? '';   // 🏛️ (2026-10-18 «إفادة عمل الضمان في نموذج رسمي — حاطط غير شي») المفصّلة (مرض) = القالب الرسمي نفسه + قسم الأجور الثلاثة الأخيرة (detail=1)
    if ($offType !== '') { header('Location: ' . BASE_URL . 'pages/attestations.php?employee_id=' . (int)$emp['id'] . '&type=' . $offType . ($form === 'cnss_work_detail' ? '&detail=1' : '')); exit; }
}
$famStatus = $emp['social_status'] ?? '';
$isMarried = strpos($famStatus, 'marie') === 0;

// النماذج الحكومية ثابتة التصميم — أخفِ Excel/Word العامّين (يطلعان متل بلوك)؛ محلّهما PDF رسمي
// + أزرار التعبئة من القالب الرسمي (للنماذج المدعومة مثل الضمان).
// 📗 (2026-09-14 «ما بقى في طباعة إكسل ولا وورد»): الكشوف الجدولية (doc-table داخل ppExportArea) ترجع لها أزرار
//    Excel/Word بالمتصفّح — المصدر الواحد ofOfficeForms(); النماذج الرسمية الثابتة تبقى بلا.
function ofOfficeForms(): array { return ['salary_all', 'salary_detail', 'payment_list', 'employer_cost', 'full_register', 'teaching_staff', 'eoc_staff', 'eoc_quarterly', 'differences', 'general_report', 'staff_stats', 'general_info']; }
$exportOpts['no_office'] = !in_array($form, ofOfficeForms(), true);

// وضع «عرض المستند»: عند فتح نموذج/تقرير تختفي القوائم ويصير الرجوع لنفس الصفحة الأصلية
if ($form !== '') $docFocus = true;
else { header('Location: ' . BASE_URL . 'pages/reports.php'); exit; } // v2026: بلا نموذج مختار ⇒ مركز التقارير (كانت صفحة فاضية)

// صفحة القائمة (بلا نموذج مختار): لا شيء يُصدَّر — شريط التصدير زائد (2026-08-19)
if ($form === '') $hideExportToolbar = true;
include __DIR__ . '/../includes/header.php';

echo officialFormStyles();

/* ===== شريط الفلترة الموحّد (الفئة + الخضوع للضريبة) — فوق كل نموذج/كشف جماعي ===== */
$ofFilterableForms = ['salary_all', 'payment_list', 'full_register', 'general_report', 'differences',
    'employer_cost', 'general_info', 'salary_detail', 'teaching_staff', 'eoc_staff', 'eoc_quarterly',
    'cnss_nominative_monthly', 'cnss_annual', 'cnss_contrib_monthly', 'cnss_contrib_annual',
    'tax_r5', 'tax_r10', 'tax_r7', 'tax_emp_report', 'staff_stats'];
if ($ofSchoolPicked && $school) echo institutionSchoolBadgeHtml($school); // 🏫 لمدرسة واحدة مختارة بالرابط
if ($ofSchoolGroup && $school) echo institutionGroupBadgeHtml($school);   // 🏫 لمجموعة المدارس المختارة معاً
if ($form !== '' && in_array($form, $ofFilterableForms, true)):
?>
<form method="get" class="card no-print">
    <div class="card-body form-row cols-3">
        <?php foreach ($_GET as $gk => $gv): if (in_array($gk, ['emp_type', 'emp_type_set', 'tax_sub', 'schools_set'], true) || is_array($gv)) continue; ?>
            <input type="hidden" name="<?= e($gk) ?>" value="<?= e((string)$gv) ?>">
        <?php endforeach; ?>
        <?= empTypeCheckboxes($empTypeState) /* ☑️ (2026-09-25) خانات تشييك: المشيّكة فقط تبيّن */ ?>
        <div class="form-group mb-0">
            <label class="form-label"><i class="fas fa-file-invoice-dollar"></i> Impôt / الضريبة</label>
            <select name="tax_sub" class="form-select">
                <option value="">Tous / الكل</option>
                <option value="1" <?= $taxSubSel === '1' ? 'selected' : '' ?>>Soumis / خاضع للضريبة</option>
                <option value="0" <?= $taxSubSel === '0' ? 'selected' : '' ?>>Non soumis / لا يخضع</option>
            </select>
        </div>
        <div class="form-group mb-0"><label class="form-label">&nbsp;</label><button class="btn btn-primary w-100"><i class="fas fa-filter"></i> Filtrer / فلترة</button></div>
        <?php if ($form === 'general_report' && isSuperAdmin()): // 🏫 منتقي المدارس بالتقرير العام («وكمان اختار مدارس» 2026-09-17) — نفس منتقي مركز التقارير
            $ofPickSel = selectedReportSchoolIds(); ?>
        <input type="hidden" name="schools_set" value="1">
        <div class="form-group mb-0" style="grid-column:1 / -1">
            <label class="form-label"><i class="fas fa-school"></i> Écoles / المدارس</label>
            <div class="school-checks">
                <label class="chk all"><input type="checkbox" value="all" onclick="ofToggleAllSchools(this)" <?= empty($ofPickSel) ? 'checked' : '' ?>> <strong>Toutes / الكل</strong></label>
                <?php foreach (allSchools() as $s): ?>
                <label class="chk"><input type="checkbox" name="schools[]" value="<?= (int)$s['id'] ?>" onclick="ofOnSchoolCheck()" <?= in_array((int)$s['id'], $ofPickSel, true) ? 'checked' : '' ?>> <?= e($s['name_fr']) ?></label>
                <?php endforeach; ?>
            </div>
        </div>
        <script>
        function ofToggleAllSchools(a){ if(a.checked){ document.querySelectorAll('input[name="schools[]"]').forEach(function(c){c.checked=false;}); } }
        function ofOnSchoolCheck(){ var any=Array.from(document.querySelectorAll('input[name="schools[]"]')).some(function(c){return c.checked;}); var b=document.querySelector('.school-checks .all input'); if(b) b.checked=!any; }
        </script>
        <?php endif; ?>
    </div>
</form>
<?php if ($ofFilterTitle !== ''): ?>
<script>
// الفلتر المختار يُطبَع على رأس المستند نفسه (داخل ppExportArea) فلا يُقرأ كشف مفلتر على أنه كامل
document.addEventListener('DOMContentLoaded', function () {
    var d = document.getElementById('ppExportArea'); if (!d) return;
    var t = d.querySelector('.doc-title') || d.firstElementChild;
    var y = t && t.nextElementSibling; if (y && y.classList.contains('doc-year')) t = y; // السنة تبقى مباشرة تحت العنوان، والفلتر بعدها
    var n = document.createElement('div');
    n.className = 'doc-subtitle'; n.style.fontWeight = '700';
    n.textContent = <?= json_encode('الفلتر: ' . $ofFilterTitle, JSON_UNESCAPED_UNICODE) ?>;
    if (t) t.insertAdjacentElement('afterend', n);
});
</script>
<?php endif; ?>
<?php endif;

/* ===== شاشة اختيار موظف ===== */
if (in_array($form, $perEmployee) && !$emp):
    // فلترة حسب السنة الدراسية المختارة (دالة موحّدة): سنة محددة = موظفو تلك السنة فقط (إلهم رواتب فيها)
    [$yearWhere, $yearParams] = yearEmploymentFilter(activeSchoolYear());
    // تقييد لائحة الاختيار حسب النموذج: خاص بالموظف الإداري / بالملاك / بالأساتذة
    $onlyEmp = in_array($form, $employeeOnly) ? " AND " . empTypeAtSql('') . "='employe'"
             : (in_array($form, $laborLawOnly) ? " AND " . empTypeAtSql('') . " IN ('employe','enseignant_contractuel')"
             : (in_array($form, $titulaireOnly) ? " AND " . empTypeAtSql('') . "='enseignant_titulaire'"
             : (in_array($form, $teacherOnly) ? " AND " . empTypeAtSql('') . " IN ('enseignant_titulaire','enseignant_contractuel')" : '')));
    $list = $db->prepare("SELECT id, first_name_fr, last_name_fr, first_name_ar, last_name_ar, father_name_ar, father_name_fr, employee_code, phone1, phone2
                          FROM employees WHERE is_deleted = 0 AND " . schoolScopeWhere('school_id') . $onlyEmp . $yearWhere . "
                          ORDER BY FIELD(" . empTypeAtSql('') . ",'enseignant_titulaire','enseignant_contractuel','employe'), REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(COALESCE(NULLIF(first_name_ar,''),first_name_fr),'أ','ا'),'إ','ا'),'آ','ا'),'ى','ي'),'ة','ه'), REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(COALESCE(NULLIF(last_name_ar,''),last_name_fr),'أ','ا'),'إ','ا'),'آ','ا'),'ى','ي'),'ة','ه'), id");
    $list->execute($yearParams);
    $emps = $list->fetchAll();
?>
    <div class="card no-print">
        <div class="card-header"><?php
            $ofTParts = array_map('trim', explode(' / ', $titles[$form] ?? ''));
            $ofTFr = []; $ofTAr = [];
            foreach ($ofTParts as $ofTp) { if ($ofTp === '') continue; if (preg_match('/\p{Arabic}/u', $ofTp)) $ofTAr[] = $ofTp; else $ofTFr[] = $ofTp; }
        ?><h3>
            <span dir="ltr"><i class="fas fa-user-check"></i> <?= e(implode(' / ', $ofTFr)) ?> — Choisir l'employé</span>
            <div style="font-size:0.85em;font-weight:600;opacity:0.9"><?= e(implode(' / ', $ofTAr)) ?> — اختر الموظف</div>
        </h3></div>
        <div class="card-body">
            <form method="get" class="form-row cols-2">
                <input type="hidden" name="form" value="<?= e($form) ?>">
                <div class="form-group mb-0">
                    <label class="form-label">الموظف / Employé</label>
                    <select name="employee_id" class="form-select" required>
                        <option value="">— Choisir / اختر —</option>
                        <?php foreach ($emps as $x): ?>
                        <option value="<?= (int)$x['id'] ?>" data-phone="<?= e(trim(($x['phone1'] ?? '').' '.($x['phone2'] ?? ''))) ?>" data-search="<?= e(empFullNameAr($x)) ?>">
                            <?= e(empFullNameFr($x) ?: empFullNameAr($x)) ?>
                            <?= $x['employee_code'] ? ' ('.e($x['employee_code']).')' : '' ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group mb-0">
                    <label class="form-label">&nbsp;</label>
                    <button class="btn btn-primary"><i class="fas fa-file-alt"></i> Afficher le formulaire / عرض النموذج</button>
                </div>
            </form>
        </div>
    </div>
    <?php include __DIR__ . '/../includes/footer.php'; exit;
endif;

echo officialFormToolbar();

/* ========================================================================
 *  النماذج الرسمية بالصورة الأصلية (طبق الأصل + البيانات فوقها)
 * ====================================================================== */
$govForms = ['cnss_employ','cnss_terminate','cnss_employ2','cnss_work','cnss_work_detail',
             'cnss_wife','cnss_annual','cnss_contrib_monthly','cnss_contrib_annual',
             'cnss_eos_invite','cnss_eos_wage','cnss_parent',
             'tax_register','tax_r4','tax_r5','tax_r6','tax_r6t','tax_r7','tax_r10'];
// إعادة بناء النموذج نفسه HTML طبق الأصل (لا لزق فوق صورة) — بطلب المستخدم 2026-06-14:
// «تنقل النموذج متل ما هو وتكتبه وتجهّزه متله تماماً فتجي المعلومات بمحلّها». وضع الصورة معطّل.
$imageForms = [];
if (in_array($form, $imageForms)) {
    // مفتاح صورة الخلفية (ر6/ت يستعمل صورة ر6)
    $bgKey = ($form === 'tax_r6t') ? 'tax_r6' : $form;

    // قيم مشتركة
    $natAr = $emp ? natDocAr($emp) : ''; // 🌍 (2026-11-16) التسمية العربية بدل المفتاح الخام
    $sal = $emp ? ofLatestSalary($db, $emp['id']) : null;
    $salary = $sal ? composedSalaryLbp($sal) : 0; // الراتب المركّب (يتبع «الراتب يشمل»)
    $data = [];

    if ($emp) {
        $common = [
            'school_name' => $school['name_ar'] ?? '',
            'address'     => $school['address'] ?? '',
            'emp_nbox'    => $school['nssf_employer_number'] ?? '',
            'school_finance' => $school['finance_number'] ?? '',
            'emp_reg'     => cnssWithBirthYear($emp['nssf_number'] ?? '', $emp['birth_date'] ?? '', ''), // 🪪 سنة الولادة-رقم الضمان بكل المطبوعات (2026-09-21)
            'nssf'        => cnssWithBirthYear($emp['nssf_number'] ?? '', $emp['birth_date'] ?? '', ''),
            'name'        => $emp['first_name_ar'] ?: $emp['first_name_fr'],
            'lastname'    => $emp['last_name_ar'] ?: $emp['last_name_fr'],
            'fullname'    => empFullNameAr($emp),
            'father'      => $emp['father_name_ar'] ?? '',
            'mother'      => trim(($emp['mother_first_name'] ?? '') . ' ' . ($emp['mother_last_name'] ?? '')),
            'birth'       => formatDate($emp['birth_date']) . '  ' . ($emp['birth_place'] ?? ''),
            'birth_date'  => formatDate($emp['birth_date']),
            'birth_place' => $emp['birth_place'] ?? '',
            'registry'    => $emp['civil_registry_number'] ?? '',
            'registry_place' => $emp['civil_registry_place'] ?? '',
            'nationality' => $natAr,
            'finance'     => $emp['finance_ministry_number'] ?? '',
            'hire'        => formatDate(shownHireDate($emp)),
            'leftdate'    => formatDate(leftDateOf($emp) ?: ($emp['left_date_cnss'] ?: ($emp['left_date_finance'] ?: $emp['left_date_eoc']))),
            'children'    => (string)($emp['number_of_children'] ?? ''),
            'salary'      => $salary ? formatLBP($salary, false) : '',
            'job'         => employeeTypeLabel($emp['employee_type'], 'ar'),
            'sign_place'  => $school['ville'] ?? 'بيروت',
            'today'       => formatDate(date('Y-m-d')),
        ];
        // مجموع الأجور التاريخي + اشتراك نهاية الخدمة 8.5% (لنماذج 215A/207)
        // 🔴 الأشهر الفعلية الماضية فقط (حتى شهر اليوم) — لا أشهر مستقبلية من سنة مفتوحة للتجهيز
        $tw = (int)($db->query("SELECT COALESCE(SUM(base_plus_echelon_lbp+extra_lbp+prime_fixe_lbp),0)
                                FROM monthly_salaries WHERE employee_id=" . (int)$emp['id'] . " AND is_calculated=1
                                  AND (year * 100 + month) <= " . ((int)date('Y') * 100 + (int)date('n')))->fetchColumn());
        $common['total_wages'] = $tw ? formatLBP($tw, false) : '';
        $common['eos_amount']  = $tw ? formatLBP((int)round($tw * rateFrac('end_of_service_rate', $month, $year, 8.5)), false) : '';

        // بيانات ر6 السنوية (كشف إفرادي): مجاميع السنة الدراسية المختارة
        if ($form === 'tax_r6' || $form === 'tax_r6t') {
            $ag = ofAnnualAgg($db, $emp['id'], $schoolYear);
            $b6 = (int)($ag['base'] ?? 0); $e6 = (int)($ag['extra'] ?? 0);
            $f6 = (int)($ag['family'] ?? 0); $t6 = (int)($ag['transport'] ?? 0);
            $tax6 = (int)($ag['tax'] ?? 0); $txb6 = (int)($ag['taxable'] ?? 0);
            [$gy6] = schoolYearToYears($schoolYear);
            $common['r6_year']    = (string)$gy6;
            $common['r6_base']    = $b6 ? formatLBP($b6, false) : '';
            $common['r6_extra']   = $e6 ? formatLBP($e6, false) : '';
            $common['r6_family']  = $f6 ? formatLBP($f6, false) : '';
            $common['r6_trans']   = $t6 ? formatLBP($t6, false) : '';
            $common['r6_tot1']    = formatLBP($b6 + $e6 + $f6 + $t6, false);
            $common['r6_tot2']    = formatLBP($f6 + $t6, false);
            $common['r6_tot3']    = formatLBP($b6 + $e6, false);
            $common['r6_net']     = formatLBP($txb6, false);
            $common['r6_tax']     = $tax6 ? formatLBP($tax6, false) : '';
        }
        $data = $common;
    } else {
        // نماذج مستوى المؤسسة (مجاميع المدرسة)
        [$gy] = schoolYearToYears($schoolYear);
        $data = [
            'school_name'    => $school['name_ar'] ?? '',
            'school_finance' => $school['finance_number'] ?? '',
            'emp_nbox'       => $school['nssf_employer_number'] ?? '',
            'address'        => $school['address'] ?? '',
            'sign_place'     => $school['ville'] ?? 'بيروت',
            'year'           => (string)$gy,
        ];
        $tq = $db->prepare("SELECT COUNT(DISTINCT employee_id) n,
                SUM(base_plus_echelon_lbp+extra_lbp+prime_fixe_lbp+aide_complementaire_lbp) gross,
                SUM(transport_lbp) transport,
                SUM(taxable_base_lbp) taxable, SUM(income_tax_lbp) tax
            FROM monthly_salaries ms WHERE ms.school_year=? AND " . schoolScopeWhere('ms.school_id') . $ofEmpFilterMs);
        $tq->execute([$schoolYear]); $tg = $tq->fetch();
        $w = (int)($tg['taxable'] ?? 0);
        // اشتراكات الضمان من الأعمدة المخزّنة لكل فرع (لا من وعاء الضريبة × النسبة):
        // وعاء الضمان يُشتقّ من اشتراك المرض ٣٪ (يخضع له الجميع) فيبقى متّسقاً مع الحد الأقصى.
        $bSql = "SELECT COUNT(DISTINCT employee_id) n, SUM(cnss_amount_lbp) m3, " . cnssTravSumSqlMs('cnss_amount_lbp') . " m3t, SUM(school_cnss_8_lbp) m8,
                    SUM(school_end_of_service_8_5_lbp) eos, SUM(school_family_comp_6_lbp) fam6
                 FROM monthly_salaries ms WHERE ";
        if ($form === 'cnss_contrib_monthly') {
            $bq = $db->prepare($bSql . "ms.month=? AND ms.year=? AND " . schoolScopeWhere('ms.school_id') . $ofEmpFilterMs);
            $bq->execute([$month, $year]);
        } else {
            $bq = $db->prepare($bSql . "ms.school_year=? AND " . schoolScopeWhere('ms.school_id') . $ofEmpFilterMs);
            $bq->execute([$schoolYear]);
        }
        $bb = $bq->fetch();
        $cnM = (int)($bb['m3'] ?? 0) + (int)($bb['m8'] ?? 0);
        $cnE = (int)($bb['eos'] ?? 0); $cnF = (int)($bb['fam6'] ?? 0);
        if ((int)($bb['m3'] ?? 0)) $w = cnssWageFromContrib((int)$bb['m3'], (int)($bb['m3t'] ?? 0), 'emp', $month, $year);   // ⚖️ 15/12/2026: كل قانون على نسبته
        if ($form === 'cnss_contrib_monthly') $tg['n'] = $bb['n'] ?? 0;
        $data['count']      = (string)(int)($tg['n'] ?? 0);
        $data['gross']      = formatLBP((int)($tg['gross'] ?? 0), false);
        $data['transport']  = formatLBP((int)($tg['transport'] ?? 0), false);
        $data['net']        = formatLBP((int)(($tg['gross'] ?? 0) - ($tg['transport'] ?? 0)), false);
        $data['taxable']    = formatLBP((int)($tg['taxable'] ?? 0), false);
        $data['tax']        = formatLBP((int)($tg['tax'] ?? 0), false);
        $data['wages']      = formatLBP($w, false);
        $data['cn_maladie'] = formatLBP($cnM, false);
        $data['cn_eos']     = formatLBP($cnE, false);
        $data['cn_family']  = formatLBP($cnF, false);
        $data['cn_total']   = formatLBP($cnM + $cnE + $cnF, false);
    }
    // ===== صفوف الجداول الديناميكية =====
    $extra = [];
    if ($form === 'cnss_annual') {
        // أجور كل شهر تحت الفروع الثلاثة (المرض/العائلية/نهاية الخدمة)
        // وعاء الضمان لكل شهر = يُشتقّ من اشتراك المرض ٣٪ المخزّن (لا من وعاء الضريبة)
        $mq = $db->prepare("SELECT month, SUM(cnss_amount_lbp) m3, " . cnssTravSumSqlMs('cnss_amount_lbp') . " m3t FROM monthly_salaries ms
                            WHERE ms.school_year=? AND " . schoolScopeWhere('ms.school_id') . $ofEmpFilterMs . " GROUP BY month");
        $mq->execute([$schoolYear]);
        $bym = []; foreach ($mq->fetchAll() as $r) $bym[(int)$r['month']] = cnssWageFromContrib((int)$r['m3'], (int)($r['m3t'] ?? 0), 'emp', (int)$r['month'], $year);
        $ys = 24.8; $dy = 1.72; $cols = [17, 28.5, 40];
        foreach ([1,2,3,4,5,6,7,8,9,10,11,12] as $i => $mn) {
            if (empty($bym[$mn])) continue;
            foreach ($cols as $cx) $extra[] = ['x'=>$cx, 'y'=>$ys+$i*$dy, 'val'=>formatLBP($bym[$mn],false), 's'=>1.7];
        }
        $tot = array_sum($bym);
        foreach ($cols as $cx) $extra[] = ['x'=>$cx, 'y'=>$ys+13*$dy, 'val'=>formatLBP($tot,false), 's'=>1.8];
    }
    elseif ($form === 'tax_r7') {
        // لائحة تاركي العمل خلال السنة
        [$y1f,$y2f] = schoolYearToYears($schoolYear);
        $st = "$y1f-10-01"; $en = "$y2f-09-30";
        $q = $db->prepare("SELECT * FROM employees WHERE is_deleted=0 AND " . schoolScopeWhere('school_id') . $ofEmpFilterPlain . "
            AND " . leftDateSqlFor('finance') . " BETWEEN ? AND ?
            ORDER BY FIELD(" . empTypeAtSql('') . ",'enseignant_titulaire','enseignant_contractuel','employe'), REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(COALESCE(NULLIF(first_name_ar,''),first_name_fr),'أ','ا'),'إ','ا'),'آ','ا'),'ى','ي'),'ة','ه'), REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(COALESCE(NULLIF(last_name_ar,''),last_name_fr),'أ','ا'),'إ','ا'),'آ','ا'),'ى','ي'),'ة','ه'), id");
        $q->execute([$st,$en]);
        $lrows = $q->fetchAll();
        $ys = 26.0; $dy = 3.62;
        foreach ($lrows as $i => $r) {
            if ($i > 15) break;
            $y = $ys + $i*$dy;
            $left = leftDateOfFor($r, 'finance'); // 🚪 ترك المالية (أو من الكل)
            $nm = trim(($r['first_name_ar'].' '.$r['father_name_ar'].' '.$r['last_name_ar'])) ?: empFullNameFr($r);
            $extra[] = ['x'=>72,'y'=>$y,'val'=>$nm,'s'=>2.1];
            $extra[] = ['x'=>54,'y'=>$y,'val'=>$r['finance_ministry_number'],'s'=>2.0];
            $extra[] = ['x'=>40,'y'=>$y,'val'=>cnssWithBirthYear($r['nssf_number'], $r['birth_date'] ?? '', ''),'s'=>2.0];
            $extra[] = ['x'=>26,'y'=>$y,'val'=>formatDate(shownHireDate($r)),'s'=>2.0];
            $extra[] = ['x'=>12,'y'=>$y,'val'=>formatDate($left),'s'=>2.0];
        }
    }
    elseif ($form === 'cnss_work_detail' && $emp) {
        // إفادة عمل (CNSS 2M): جدول الأشهر الستة (عمود «الشهر» فقط) + قسم آخر 3 أشهر (الأجر المدفوع)
        // 🔴 الأشهر الفعلية الماضية فقط (حتى شهر اليوم) — لا أشهر مستقبلية من سنة مفتوحة للتجهيز
        $q = $db->prepare("SELECT month, year, (base_plus_echelon_lbp+extra_lbp+prime_fixe_lbp) p
                           FROM monthly_salaries WHERE employee_id=? AND is_calculated=1
                             AND (year * 100 + month) <= ?
                           ORDER BY year DESC, month DESC LIMIT 6");
        $q->execute([$emp['id'], (int)date('Y') * 100 + (int)date('n')]);
        $rowsP = $q->fetchAll();
        $six = array_reverse($rowsP);          // الأقدم→الأحدث للجدول (6 أشهر)
        $last3 = array_slice($rowsP, 0, 3);     // أحدث 3 أشهر لقسم الأجر المدفوع
        $last3 = array_reverse($last3);
        // عمود «الشهر» في الجدول (العمود الأقصى يميناً) للأشهر الستة
        $ys = 33.0; $dy = 3.45;
        foreach ($six as $i => $p) {
            $extra[] = ['x'=>93, 'y'=>$ys + $i*$dy, 'val'=>monthName((int)$p['month'],'ar'), 's'=>1.9];
        }
        // قسم «مفصّلاً كما يلي»: 3 أسطر (شهر ........ الأجر المدفوع ........ ل.ل)
        $yw = 59.6; $dw = 2.5;
        foreach ($last3 as $i => $p) {
            $y = $yw + $i*$dw;
            $extra[] = ['x'=>58, 'y'=>$y, 'val'=>monthName((int)$p['month'],'ar').' '.$p['year'], 's'=>2.0];
            $extra[] = ['x'=>22, 'y'=>$y, 'val'=>formatLBP((int)$p['p'],false), 's'=>2.0];
        }
        // المبلغ الإجمالي خلال الثلاثة أشهر الأخيرة (سطر «قدره»)
        $sum3 = 0; foreach ($last3 as $p) $sum3 += (int)$p['p'];
        $extra[] = ['x'=>30, 'y'=>57.0, 'val'=>formatLBP($sum3,false), 's'=>2.0];
    }
    elseif ($form === 'tax_r4' && $emp) {
        // جدول العيال (صفحة 2): الزوج/الزوجة + الأولاد
        $ys = 16.0; $dy = 7.3;
        $deps = [];
        if ($isMarried && empty($emp['spouse_works'])) $deps[] = 'الزوج / الزوجة';
        for ($cN=1; $cN <= (int)($emp['number_of_children'] ?? 0); $cN++) $deps[] = 'ولد';
        foreach ($deps as $i => $rel) {
            if ($i > 5) break;
            $extra[] = ['x'=>62,'y'=>$ys+$i*$dy,'val'=>$rel,'s'=>2.4];
        }
    }

    echo renderOfficialBg($bgKey, $data, $extra);
    include __DIR__ . '/../includes/footer.php';
    exit;
}

/* ========================================================================
 *  (احتياطي HTML — يُستعمل فقط لو ما في صورة خلفية)
 *  وزارة المالية — النماذج الخضراء
 * ====================================================================== */
if ($form === 'tax_r6'):
    // 🏛️ ر6 صار طبق الأصل («بعتلك اكسل بدي ياهون طبق الاصل» 2026-08-23): شاشة خيارات
    // (السنة الميلادية) ثم زرّا الطباعة/الإكسل على قالب المستخدم نفسه (mof_r6).
    $fy = (int)($_GET['fy'] ?? 0);
    if ($fy < 2000 || $fy > 2100) $fy = mofDefaultFy();   // 📅 السنة المختارة من فوق
    $nm6 = empFullNameAr($emp);
    $exp6 = BASE_URL . 'pages/official_export.php?form=mof_r6&emp=' . (int)$emp['id'] . '&fy=' . $fy;
?>
    <div class="card no-print" style="max-width:760px;margin:0 auto">
        <div class="card-header"><h3>
            <span dir="ltr"><i class="fas fa-file-invoice"></i> Formulaire R6 (officiel) — <?= e($nm6) ?></span>
            <div style="font-size:0.85em;font-weight:600;opacity:0.9">كشف سنوي إفرادي بإجمالي إيرادات المستخدم/الأجير — ر6</div>
        </h3></div>
        <div class="card-body">
            <form method="get" class="form-row cols-3" style="align-items:end;margin-bottom:14px">
                <input type="hidden" name="form" value="tax_r6">
                <input type="hidden" name="employee_id" value="<?= (int)$emp['id'] ?>">
                <div class="form-group">
                    <label class="form-label">Année (civile) / عن أعمال سنة (ميلادية)</label>
                    <input type="number" name="fy" class="form-control" value="<?= $fy ?>" min="2000" max="2100" onchange="this.form.submit()">
                </div>
            </form>
            <?php /* 📅🧾 (12/12/2026 «الفرق او المفعول الرجعي بيضل انا خياري») خياره: مشيَّكة = الفرق ينضاف للورقة السنوية؛ بلا تشييك = كما هي. تظهر فقط إن وُجد قانون له مفعول رجعي */
            require_once __DIR__ . '/../includes/laws_hub.php'; require_once __DIR__ . '/../includes/law_retro.php';
            $mofRetroHas = false; try { foreach (lawRetroLaws($db) as $rl) foreach ($rl['months'] as $rm) if ((int)substr($rm, 0, 4) === (int)$fy) { $mofRetroHas = true; break 2; } } catch (Throwable $e) {}
            if ($mofRetroHas): ?>
            <label class="mof-retro-opt" style="display:flex;gap:8px;align-items:center;margin:0 0 12px;padding:10px 14px;border-radius:12px;background:#fff7ed;border:1px solid #fdba74;font-weight:700;cursor:pointer">
                <input type="checkbox" id="mofRetroChk" style="width:20px;height:20px"> <span>Ajouter la différence rétroactive / <bdi>ضمّ فرق المفعول الرجعي (بخيارك)</bdi></span></label>
            <script>document.addEventListener('DOMContentLoaded', function () { var c = document.getElementById('mofRetroChk'); if (!c) return;
                c.addEventListener('change', function () { document.querySelectorAll('a[href*="form=mof_r5"], a[href*="form=mof_r6"]').forEach(function (a) {
                    if (/[?&]check=1/.test(a.getAttribute('href'))) return; var h = a.getAttribute('href').replace(/&retro=1/, ''); a.setAttribute('href', c.checked ? h.replace(/(fy=\d+)/, '$1&retro=1') : h); }); }); });</script>
            <?php endif; ?>
            <div style="display:flex;gap:12px;flex-wrap:wrap">
                <a class="btn btn-danger btn-lg" href="<?= e($exp6) ?>" target="_blank"><i class="fas fa-print"></i> Formulaire officiel R6 (PDF) / <bdi>النموذج الرسمي ر6</bdi></a>
                <a class="btn btn-success btn-lg" href="<?= e($exp6) ?>&format=xlsx"><i class="fas fa-file-excel"></i> Excel officiel rempli / <bdi>Excel رسمي (معبّى)</bdi></a>
            </div>
            <p class="text-muted mt-3"><i class="fas fa-info-circle"></i> النموذج يطلع <strong>طبق الأصل عن نموذج ر6 الرسمي</strong> (قالب ملفك نفسه) معبّأً تلقائياً: المؤسسة ورقمها المالي، هوية الموظف ورقمه المالي ووضعه العائلي وعنوانه، مدة العمل بالسنة، وكل سطور الإيرادات ١٠٠–٣١٠ والتنزيل العائلي ٣٣٠ والتنزيلات الأخرى ٣٤٠ وصافي الإيرادات ٣٥٠ والضريبة السنوية ٣٦٠ — من رواتب السنة الميلادية المختارة (مصدر واحد: monthly_salaries).</p>
        </div>
    </div>
<?php
    include __DIR__ . '/../includes/footer.php';
    exit;
elseif ($form === 'tax_r6t'):
    $isAmend = true;
    $a = ofAnnualAgg($db, $emp['id'], $schoolYear);
    [$gy1] = schoolYearToYears($schoolYear);
    $base=(int)($a['base']??0); $extra=(int)($a['extra']??0); $fam=(int)($a['family']??0);
    $extraWage=(int)($a['extra_wage']??0); $aide=(int)($a['aide']??0); // عمودان منفصلان (موحّد مع باقي التقارير)
    $trans=(int)($a['transport']??0); $taxable=(int)($a['taxable']??0); $tax=(int)($a['tax']??0);
    $totalIncome=$base+$extra+$fam+$trans; $nonTax=$fam+$trans;
    // صفوف الرموز: [رمز, شرح, إجمالي, غير خاضع, خاضع]
    // «الأجر الإضافي» (extra+prime) في الرمز ١٢٠، و«مكافأة ومساعدة» (aide) في الرمز ٣٠٠ —
    // المجموع (base+extraWage+aide) = base+extra السابق نفسه (لا يتغيّر أي رقم خاضع/ضريبة).
    $rows = [
        ['١٠٠','الراتب الأساسي/الأجور اليومية',$base,0,$base],
        ['١١٠','بدل تمثيل','','',''],
        ['١٢٠','الأجر الإضافي (مكافآت وعمولات وساعات إضافية)',$extraWage,0,$extraWage],
        ['١٣٠','تعويض عائلي عن الزوجة', $isMarried?$fam:0, $isMarried?$fam:0, ''],
        ['١٤٠','تعويض عائلي عن الأولاد', $isMarried?'':0, '', ''],
        ['١٥٠','تعويضات نقل وانتقال',$trans,$trans,''],
        ['١٦٠','بدل سيارة','','',''],['١٧٠','بدل سكن','','',''],
        ['١٨٠','بدل طعام','','',''],['١٩٠','بدل ملبس','','',''],
        ['٢٠٠','تعويض صندوق','','',''],['٢١٠','تأمينات صحية','','',''],
        ['٢٢٠','منح تعليم','','',''],['٢٣٠','منح زواج','','',''],
        ['٢٤٠','منح ولادة','','',''],['٢٥٠','مساعدات مرضية','','',''],
        ['٢٦٠','مساعدات وفاة','','',''],['٣٠٠','مكافأة ومساعدة (منح وتقديمات أخرى)',$aide,0,$aide],
    ];
?>
<div class="official-doc mof-form rtl" id="ppExportArea">
    <div class="mof-head">
        <div class="mof-gov">الجمهورية اللبنانية<br>وزارة المالية<br>مديرية المالية العامة<br>مديرية الواردات – ضريبة الرواتب والأجور</div>
        <div class="mof-titles"><div class="mof-title"><?= $isAmend?'تعديل كشف سنوي إفرادي':'كشف سنوي إفرادي' ?><br>بإجمالي إيرادات المستخدم/الأجير</div></div>
        <div class="mof-code">ر<?= $isAmend?' ٦/ت':' ٦' ?></div>
    </div>
    <div class="mof-body">
        <div class="info-grid">
            <div><span class="k">اسم الشركة/المؤسسة:</span> <?= fillVal($school['name_ar']) ?></div>
            <div><span class="k">عن أعمال سنة:</span> <?= fillVal((int)$gy1) ?></div>
            <div><span class="k">رقم التسجيل (وزارة المالية):</span> <?= digitBoxes($school['finance_number'],10) ?></div>
            <div><span class="k">عدد الأجراء/المستخدمين:</span> <?= fillVal('') ?></div>
        </div>
        <div class="doc-section">إسم الأجير/المستخدم</div>
        <div class="info-grid">
            <div><span class="k">الاسم:</span> <?= fillVal($emp['first_name_ar'] ?: $emp['first_name_fr']) ?></div>
            <div><span class="k">إسم الأب:</span> <?= fillVal($emp['father_name_ar']) ?></div>
            <div><span class="k">الشهرة:</span> <?= fillVal($emp['last_name_ar'] ?: $emp['last_name_fr']) ?></div>
            <div><span class="k">رقم التسجيل الشخصي:</span> <?= digitBoxes($emp['finance_ministry_number'],10) ?></div>
            <div><span class="k">نوع العمل:</span> <?= fillVal(employeeTypeLabel($emp['employee_type'],'ar')) ?></div>
            <div><span class="k">نوع الأجر:</span> <?= cbox('شهري',true) ?><?= cbox('يومي') ?><?= cbox('بالساعة') ?></div>
            <div><span class="k">الوضع العائلي:</span> <?= cbox('أعزب',!$isMarried) ?><?= cbox('متزوج',$isMarried) ?><?= cbox('أرمل') ?><?= cbox('مطلق') ?></div>
            <div><span class="k">عدد الأولاد:</span> <?= fillVal($emp['number_of_children']) ?></div>
            <div class="full"><span class="k">العنوان:</span> <?= fillVal(empAddress($emp)) ?></div>
        </div>

        <table class="code-table">
            <thead><tr>
                <th class="code-cell">الرمز</th><th>الشرح</th>
                <th>إجمالي الإيرادات (١)</th><th>الإيرادات غير الخاضعة (٢)</th><th>الإيرادات الخاضعة (٣)</th>
            </tr></thead>
            <tbody>
            <?php foreach ($rows as $r): ?>
                <tr>
                    <td class="code-cell"><?= $r[0] ?></td>
                    <td class="lbl"><?= e($r[1]) ?></td>
                    <td class="num"><?= $r[2]!==''?formatLBP($r[2],false):'' ?></td>
                    <td class="num"><?= $r[3]!==''?formatLBP($r[3],false):'' ?></td>
                    <td class="num"><?= $r[4]!==''?formatLBP($r[4],false):'' ?></td>
                </tr>
            <?php endforeach; ?>
                <tr class="sum"><td class="code-cell">٣١٠</td><td class="lbl">المجموع</td>
                    <td class="num"><?= formatLBP($totalIncome,false) ?></td>
                    <td class="num"><?= formatLBP($nonTax,false) ?></td>
                    <td class="num"><?= formatLBP($base+$extra,false) ?></td></tr>
                <tr><td class="code-cell">٣٣٠</td><td class="lbl" colspan="3">ينزل: تنزيل عائلي</td><td class="num"><?= fillVal('') ?></td></tr>
                <tr><td class="code-cell">٣٤٠</td><td class="lbl" colspan="3">تنزيلات أخرى</td><td class="num"><?= fillVal('') ?></td></tr>
                <tr class="gray"><td class="code-cell">٣٥٠</td><td class="lbl" colspan="3">صافي الإيرادات الخاضعة</td><td class="num"><strong><?= formatLBP($taxable,false) ?></strong></td></tr>
                <tr class="sum"><td class="code-cell">٣٦٠</td><td class="lbl" colspan="3">الضريبة السنوية المتوجبة</td><td class="num"><strong><?= formatLBP($tax,false) ?></strong></td></tr>
            </tbody>
        </table>
        <div class="sign-row"><?= signatureBox('توقيع ممثل المؤسسة وخاتمها', $school['ville'] ?? 'بيروت', formatDate(date('Y-m-d'))) ?></div>
        <div class="doc-note">* توضع علامة × في المربع المناسب. ** العدد يشمل الزوجة في حال كانت لا تعمل والأولاد الذين هم على عاتق المستخدم/الأجير.</div>
    </div>
</div>

<?php /* ر3 (tax_register): انشالت النسخة المبنية HTML — صار التحويل لنموذج mof_r3
         طبق الأصل (صورة + قيم) قبل رسم الصفحة («عمول شغلك صح دغري» 2026-08-22) */ ?>
<?php elseif ($form === 'tax_r10'):
    // 🏛️ ر10 صار طبق الأصل («بعتلك اكسل بدي ياهون طبق الاصل» 2026-08-23): شاشة خيارات
    // (الفصل + السنة) ثم زرّا الطباعة/الإكسل على قالب المستخدم نفسه (mof_r10).
    $rqNow = intdiv((int)date('n') - 1, 3) + 1;
    $rq  = (int)($_GET['rq'] ?? 0);
    $rqy = (int)($_GET['rqy'] ?? 0);
    if ($rq < 1 || $rq > 4) {
        $rq = $rqNow - 1; $rqyDef = (int)date('Y');
        if ($rq < 1) { $rq = 4; $rqyDef--; }
    } else { $rqyDef = (int)date('Y'); }
    if ($rqy < 2000 || $rqy > 2100) $rqy = $rqyDef;
    $rqMonthsMap = [1 => [1,2,3], 2 => [4,5,6], 3 => [7,8,9], 4 => [10,11,12]];
    $fltQ = empTypeQueryFrom($empTypeState) . ($taxSubSel !== '' ? '&tax_sub=' . $taxSubSel : '') . ($ofSchoolPicked ? '&school_id=' . (int)$school['id'] : '');
    $exp10 = BASE_URL . 'pages/official_export.php?form=mof_r10&rq=' . $rq . '&rqy=' . $rqy . $fltQ;
?>
    <div class="card no-print" style="max-width:860px;margin:0 auto">
        <div class="card-header"><h3>
            <span dir="ltr"><i class="fas fa-file-invoice-dollar"></i> Formulaire R10 (officiel) — <?= e($school['name_fr'] ?: $school['name_ar']) ?></span>
            <div style="font-size:0.85em;font-weight:600;opacity:0.9">بيان دوري بتأدية ضريبة الرواتب والأجور — ر10</div>
        </h3></div>
        <div class="card-body">
            <form method="get" class="form-row cols-3" style="align-items:end;margin-bottom:14px">
                <input type="hidden" name="form" value="tax_r10">
                <?= empTypeHiddenFrom($empTypeState) ?>
                <?php if ($taxSubSel !== ''): ?><input type="hidden" name="tax_sub" value="<?= e($taxSubSel) ?>"><?php endif; ?>
                <div class="form-group mb-0"><label class="form-label">Trimestre / عن الفترة (الفصل)</label>
                    <select name="rq" class="form-select" onchange="this.form.submit()">
                        <?php foreach ([1,2,3,4] as $qq): $mm = $rqMonthsMap[$qq]; ?>
                            <option value="<?= $qq ?>" <?= $qq === $rq ? 'selected' : '' ?>>الفصل <?= ['١','٢','٣','٤'][$qq-1] ?> — <?= monthName($mm[0],'ar') ?> إلى <?= monthName($mm[2],'ar') ?></option>
                        <?php endforeach; ?>
                    </select></div>
                <div class="form-group mb-0"><label class="form-label">Année / السنة</label>
                    <input type="number" name="rqy" class="form-control" value="<?= $rqy ?>" min="2000" max="2100" onchange="this.form.submit()"></div>
            </form>
            <?= mofProfileBox($school) ?>
<?php   // 🔍 (2026-12-07) الفصل الرابع ورقتان: «متل ما هي بالرواتب» (للمقارنة) و«المعدّلة» (اللي بتتقدّم = ر5 = ر6 = مجموع ر10) + الفرق خانة خانة
            $r10Two = null;
            if ($rq === 4 && $rqy >= 2026) { try { require_once __DIR__ . '/../includes/filings.php';
                $r10A = filingsTaxLines(mofQuarterEmpDataRaw($db, 4, $rqy, mofEmpFilterSql($db))['sum']); $r10B = filingsTaxLines(mofQuarterEmpData($db, 4, $rqy, mofEmpFilterSql($db))['sum']);
                $r10Two = []; foreach ($r10A as $i => $la) $r10Two[] = [$la['label'], (int)$la['val'], (int)$r10B[$i]['val']]; } catch (Throwable $e) { $r10Two = null; } }
?>
            <?php if ($r10Two): ?><div style="font-weight:800;margin-bottom:6px" id="r10AdjTitle"><i class="fas fa-paper-plane"></i> R10 T4 régularisé — à déposer / <bdi>ر10 الفصل الرابع المعدّلة — هي اللي بتتقدّم للدولة</bdi></div><?php endif; ?>
            <div style="display:flex;gap:12px;flex-wrap:wrap">
                <a class="btn btn-danger btn-lg" href="<?= e($exp10) ?>" target="_blank"><i class="fas fa-print"></i> Formulaire officiel R10 (PDF) / <bdi>النموذج الرسمي ر10</bdi></a>
                <a class="btn btn-success btn-lg" href="<?= e($exp10) ?>&format=xlsx"><i class="fas fa-file-excel"></i> Excel officiel rempli / <bdi>Excel رسمي (معبّى)</bdi></a>
            </div>
            <?php if ($r10Two): ?>
            <div style="font-weight:800;margin:16px 0 6px"><i class="fas fa-scale-balanced"></i> R10 T4 tel que la paie — pour comparer seulement / <bdi>ر10 الفصل الرابع متل ما هي بالرواتب — للمقارنة فقط، ما بتتقدّم</bdi></div>
            <div style="display:flex;gap:12px;flex-wrap:wrap">
                <a class="btn btn-primary" id="r10RawPdf" href="<?= e($exp10) ?>&raw=1" target="_blank"><i class="fas fa-print"></i> PDF / <bdi>متل ما هي بالرواتب</bdi></a>
                <a class="btn btn-primary" id="r10RawXls" href="<?= e($exp10) ?>&raw=1&format=xlsx"><i class="fas fa-file-excel"></i> Excel / <bdi>متل ما هي بالرواتب</bdi></a>
            </div>
            <div class="table-responsive" style="margin-top:12px"><table class="table" id="r10TwoTable">
                <thead><tr><th>Rubrique / <bdi>البند</bdi></th><th class="num">Selon la paie / <bdi>متل ما هي بالرواتب</bdi></th><th class="num">Régularisé (à déposer) / <bdi>المعدّلة (بتتقدّم)</bdi></th><th class="num">Écart / <bdi>الفرق</bdi></th></tr></thead>
                <tbody><?php foreach ($r10Two as $t2): $df2 = $t2[2] - $t2[1]; ?>
                    <?php $hl2 = $df2 ? ' style="background:#fff8e1;font-weight:700"' : ''; ?><tr><td<?= $hl2 ?>><?= e($t2[0]) ?></td><td class="num" dir="ltr"<?= $hl2 ?>><?= number_format($t2[1]) ?></td><td class="num" dir="ltr"<?= $hl2 ?>><?= number_format($t2[2]) ?></td><td class="num" dir="ltr"<?= $hl2 ?>><?= $df2 ? ($df2 > 0 ? '+' : '−') . number_format(abs($df2)) : '=' ?></td></tr>
                <?php endforeach; ?></tbody></table></div>
            <p class="text-muted" style="margin-top:6px"><i class="fas fa-info-circle"></i> <bdi>المعدّلة = حساب السنة حسب القانون (ر5 = مجموع ر6) ناقص اللي تقدَّم بالفصول 1 و2 و3. الرواتب ما بتتغيّر.</bdi></p>
            <?php endif; ?>
            <p class="text-muted mt-3"><i class="fas fa-info-circle"></i> النموذج يطلع <strong>طبق الأصل عن نموذج ر10 الرسمي</strong> (قالب ملفك نفسه) معبّأً تلقائياً: المؤسسة ورقمها المالي وعنوانها وممثلها والمكلف بتبليغ البريد، وأرقام الفصل المختار ١٠٠–١٩٠ و٢٦٠–٣٠٠ من رواتب أشهر الفصل حصراً (مصدر واحد: monthly_salaries)<?= $ofFilterTitle !== '' ? ' — الفلتر: ' . e($ofFilterTitle) : '' ?>.</p>
        </div>
    </div>
    <?= filingsTaxSection($db, $school, $rq, $rqy, $ofSchoolPicked ? '&school_id=' . (int)$school['id'] : '') /* 🧾📎 filings-20261207 */ ?>
<?php
    include __DIR__ . '/../includes/footer.php';
    exit;
elseif ($form === 'tax_r13'):
    // 📨 (2026-11-05 «لازم تكون بملف التقارير واسمها ر3-1») كتاب طلب تسجيل مستخدمين/أجراء (ر1-3) المرافق لدفعة ر3 — شاشة خيارات (عدد الطلبات + التاريخ)
    //    ثمّ الطباعة على النموذج الرسمي (official_export?form=mof_r13). بالإفادات الجماعية يُضاف تلقائياً أوّل الملف المدموج.
    $n13 = max(1, min(9999, (int)($_GET['n'] ?? 1)));
    $d13 = (string)($_GET['date'] ?? date('Y-m-d')); if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $d13) || !strtotime($d13)) $d13 = date('Y-m-d');
    $exp13 = BASE_URL . 'pages/official_export.php?form=mof_r13&n=' . $n13 . '&date=' . urlencode($d13) . ($ofSchoolPicked ? '&sch=' . (int)$school['id'] : '');
?>
    <div class="card no-print" style="max-width:860px;margin:0 auto">
        <div class="card-header"><h3>
            <span dir="ltr"><i class="fas fa-envelope-open-text"></i> Formulaire R1-3 — lettre de demande d'enregistrement — <?= e($school['name_fr'] ?: $school['name_ar']) ?></span>
            <div style="font-size:0.85em;font-weight:600;opacity:0.9">ر3-1 — كتاب طلب تسجيل مستخدمين/أجراء (المرافق لطلبات ر3)</div>
        </h3></div>
        <div class="card-body">
            <form method="get" class="form-row cols-3" style="align-items:end;margin-bottom:14px">
                <input type="hidden" name="form" value="tax_r13">
                <?php if ($ofSchoolPicked): ?><input type="hidden" name="school_id" value="<?= (int)$school['id'] ?>"><?php endif; ?>
                <div class="form-group mb-0"><label class="form-label">Nombre de demandes R3 jointes / عدد طلبات ر3 المرفقة</label>
                    <input type="number" name="n" class="form-control" value="<?= $n13 ?>" min="1" max="9999" onchange="this.form.submit()"></div>
                <div class="form-group mb-0"><label class="form-label">Date du courrier / تاريخ الكتاب</label>
                    <input type="date" name="date" class="form-control" value="<?= e($d13) ?>" onchange="this.form.submit()"></div>
            </form>
            <?= mofProfileBox($school) ?>
            <div style="display:flex;gap:12px;flex-wrap:wrap">
                <a class="btn btn-danger btn-lg" href="<?= e($exp13) ?>" target="_blank"><i class="fas fa-print"></i> Formulaire officiel R1-3 (PDF) / <bdi>النموذج الرسمي ر3-1</bdi></a>
                <a class="btn btn-light btn-lg" href="<?= BASE_URL ?>pages/attestations_bulk.php?type=mof_r3"><i class="fas fa-layer-group"></i> R3 en groupe / <bdi>طلبات ر3 دفعة واحدة (الكتاب يُضاف تلقائياً)</bdi></a>
            </div>
            <p class="text-muted mt-3"><i class="fas fa-info-circle"></i> الكتاب يطلع <strong>طبق الأصل عن نموذج ر1-3 الرسمي</strong> معبّأً تلقائياً: اسم المؤسسة والشهرة، رقمها المالي بالمربّعات ورقم الضمان، البلدة والشارع والهاتف والبريد، المسؤول (الاسم الكامل والصفة) ومقدّم الكتاب، عدد الطلبات المرفقة، والتاريخ المختار. التوقيع وقسم «خاص بالإدارة» يبقيان فارغين.</p>
        </div>
    </div>
<?php
    include __DIR__ . '/../includes/footer.php';
    exit;
elseif ($form === 'tax_r5'):
    // 🏛️ ر5 صار طبق الأصل (2026-08-23): سنة ميلادية = مجموع فصولها الأربعة (متل ر10 تماماً
    // فالسنوي «يركب» على الفصول بالمليم) — شاشة خيارات ثم الطباعة/الإكسل على قالبه نفسه.
    $fy = (int)($_GET['fy'] ?? 0);
    if ($fy < 2000 || $fy > 2100) $fy = mofDefaultFy();   // 📅 السنة المختارة من فوق
    $fltQ = empTypeQueryFrom($empTypeState) . ($taxSubSel !== '' ? '&tax_sub=' . $taxSubSel : '') . ($ofSchoolPicked ? '&school_id=' . (int)$school['id'] : '');
    $exp5 = BASE_URL . 'pages/official_export.php?form=mof_r5&fy=' . $fy . $fltQ;
?>
    <div class="card no-print" style="max-width:860px;margin:0 auto">
        <div class="card-header"><h3>
            <span dir="ltr"><i class="fas fa-file-invoice-dollar"></i> Formulaire R5 (officiel) — <?= e($school['name_fr'] ?: $school['name_ar']) ?></span>
            <div style="font-size:0.85em;font-weight:600;opacity:0.9">تصريح سنوي عن ضريبة الدخل على الرواتب والأجور — ر5</div>
        </h3></div>
        <div class="card-body">
            <form method="get" class="form-row cols-3" style="align-items:end;margin-bottom:14px">
                <input type="hidden" name="form" value="tax_r5">
                <?= empTypeHiddenFrom($empTypeState) ?>
                <?php if ($taxSubSel !== ''): ?><input type="hidden" name="tax_sub" value="<?= e($taxSubSel) ?>"><?php endif; ?>
                <div class="form-group mb-0"><label class="form-label">Année fiscale (civile) / السنة المالية (ميلادية)</label>
                    <input type="number" name="fy" class="form-control" value="<?= $fy ?>" min="2000" max="2100" onchange="this.form.submit()"></div>
            </form>
            <?= mofProfileBox($school) ?>
            <?php /* 📅🧾 (12/12/2026 «الفرق او المفعول الرجعي بيضل انا خياري») خياره: مشيَّكة = الفرق ينضاف للورقة السنوية؛ بلا تشييك = كما هي. تظهر فقط إن وُجد قانون له مفعول رجعي */
            require_once __DIR__ . '/../includes/laws_hub.php'; require_once __DIR__ . '/../includes/law_retro.php';
            $mofRetroHas = false; try { foreach (lawRetroLaws($db) as $rl) foreach ($rl['months'] as $rm) if ((int)substr($rm, 0, 4) === (int)$fy) { $mofRetroHas = true; break 2; } } catch (Throwable $e) {}
            if ($mofRetroHas): ?>
            <label class="mof-retro-opt" style="display:flex;gap:8px;align-items:center;margin:0 0 12px;padding:10px 14px;border-radius:12px;background:#fff7ed;border:1px solid #fdba74;font-weight:700;cursor:pointer">
                <input type="checkbox" id="mofRetroChk" style="width:20px;height:20px"> <span>Ajouter la différence rétroactive / <bdi>ضمّ فرق المفعول الرجعي (بخيارك)</bdi></span></label>
            <script>document.addEventListener('DOMContentLoaded', function () { var c = document.getElementById('mofRetroChk'); if (!c) return;
                c.addEventListener('change', function () { document.querySelectorAll('a[href*="form=mof_r5"], a[href*="form=mof_r6"]').forEach(function (a) {
                    if (/[?&]check=1/.test(a.getAttribute('href'))) return; var h = a.getAttribute('href').replace(/&retro=1/, ''); a.setAttribute('href', c.checked ? h.replace(/(fy=\d+)/, '$1&retro=1') : h); }); }); });</script>
            <?php endif; ?>
            <div class="btn-grid"><?php /* 📐 (2026-10-01 «رتّب الكبسات بكل البرنامج»): شبكة أزرار متساوية بدل رصّ على 3 أسطر */ ?>
                <a class="btn btn-danger btn-lg" href="<?= e($exp5) ?>" target="_blank"><i class="fas fa-print"></i> Formulaire officiel R5 (PDF) / <bdi>النموذج الرسمي ر5</bdi></a>
                <a class="btn btn-success btn-lg" href="<?= e($exp5) ?>&format=xlsx"><i class="fas fa-file-excel"></i> Excel officiel rempli / <bdi>Excel رسمي (معبّى)</bdi></a>
                <a class="btn btn-lg" style="background:#7c3aed;color:#fff" href="<?= e(BASE_URL . 'pages/official_export.php?form=mof_r567&fy=' . $fy . $fltQ) ?>"><i class="fas fa-file-export"></i> Fichier ministère R567 / <bdi>ملف الوزارة (ر5+ر6+ر7)</bdi></a>
                <a class="btn btn-lg" id="r567CompareBtn" style="background:#b45309;color:#fff" href="<?= e(BASE_URL . 'pages/official_export.php?form=mof_r567&fy=' . $fy . $fltQ) ?>&compare=1" title="نفس ملف الوزارة + سطر مجموع كل عمود تحت آخر موظف — للمقارنة فقط، لا يُرفع للدولة"><i class="fas fa-scale-balanced"></i> Copie de comparaison (avec totaux) / <bdi>نسخة للمقارنة (مع المجموع) — لا تُرسل</bdi></a>
                <a class="btn btn-lg" style="background:#0e7490;color:#fff" href="<?= e(BASE_URL . 'pages/official_export.php?form=mof_r567&fy=' . $fy . $fltQ) ?>&check=1" target="_blank"><i class="fas fa-magnifying-glass"></i> Vérifier les régions / <bdi>تدقيق أسماء المناطق (أكواد الوزارة)</bdi></a>
                <a class="btn btn-lg" style="background:#166534;color:#fff" href="<?= e(BASE_URL . 'pages/r567_check.php') ?>"><i class="fas fa-file-shield"></i> Vérifier le XML / <bdi>فحص ملف XML قبل الإرسال</bdi></a>
            </div>
            <p class="text-muted mt-3"><i class="fas fa-info-circle"></i> زرّ <strong>«ملف الوزارة R567»</strong> ينزّل ملف الوزارة الرسمي بالماكرو (R5 + R6 صف لكل موظف + R7 التاركون) معبّأً بأرقام السنة — افتحه بإكسل واكبس زرّ التوليد فيه فيطلع ملف R567.xml للرفع على بوابة المالية. النموذج يطلع <strong>طبق الأصل عن نموذج ر5 الرسمي</strong> (قالب ملفك نفسه) معبّأً تلقائياً: المؤسسة ورقمها المالي وعنوانها والمكلف بتبليغ البريد ومحضّر التصريح والموقّع، وسطور السنة الميلادية ١٠٠–١٩٠ (مجموع الفصول الأربعة — يطابق نماذج ر10 بالمليم) و٢٥١–٢٩٠ من monthly_salaries حصراً<?= $ofFilterTitle !== '' ? ' — الفلتر: ' . e($ofFilterTitle) : '' ?>.</p>
        </div>
    </div>
<?php
    include __DIR__ . '/../includes/footer.php';
    exit;

/* =====================================================================
 * 🧾 تقرير ضريبة الأستاذ - الموظف («بدي تقرير مرتب بكامل التفاصيل» — رسمته
 * Desktop\تقرير ضريبة الاستاذ-الموظف.xlsx ‏2026-08-23): كشف اسمي مفصّل بأعمدة
 * سطور ر5/ر10 نفسها لكل موظف عن فترة من–إلى (أشهر ميلادية)، محسوباً فصلاً ففصلاً
 * بمنطق ر10 المعتمد نفسه — فمجموعه يطابق ر10 للفصل ور5 للسنة الميلادية بالمليم.
 * =================================================================== */
elseif ($form === 'tax_emp_report'):
    $rqNow = intdiv((int)date('n') - 1, 3) + 1;
    $defQ = $rqNow - 1; $defY = (int)date('Y');
    if ($defQ < 1) { $defQ = 4; $defY--; }
    $qmMap = [1 => [1, 2, 3], 2 => [4, 5, 6], 3 => [7, 8, 9], 4 => [10, 11, 12]];
    $fm  = (int)($_GET['fm'] ?? $qmMap[$defQ][0]);
    $fyr = (int)($_GET['fyr'] ?? $defY);
    $tm  = (int)($_GET['tm'] ?? $qmMap[$defQ][2]);
    $tyr = (int)($_GET['tyr'] ?? $defY);
    $fm = min(12, max(1, $fm)); $tm = min(12, max(1, $tm));
    if ($fyr < 2000 || $fyr > 2100) $fyr = $defY;
    if ($tyr < 2000 || $tyr > 2100) $tyr = $defY;
    if ($tyr * 100 + $tm < $fyr * 100 + $fm) { $tyr = $fyr; $tm = $fm; }
    // المدى يُقسَّم فصولاً ميلادية — كل فصل بفلتر سنته الدراسية وتنزيله العائلي المجزّأ (متل ر10)
    $EMPR = [];
    for ($y = $fyr; $y <= $tyr; $y++) {
        foreach ($qmMap as $qq => $qmm) {
            $months = array_values(array_filter($qmm, fn($m) => ($y * 100 + $m) >= ($fyr * 100 + $fm) && ($y * 100 + $m) <= ($tyr * 100 + $tm)));
            if (!$months) continue;
            $syQ = ($qq === 4) ? ($y . '-' . ($y + 1)) : (($y - 1) . '-' . $y);
            [$yfq, $ypq] = yearEmploymentFilter($syQ, 'e.');
            $inQ = implode(',', $months);
            $st = $db->prepare("SELECT e.id, e.school_id, " . empTypeAtSql('e.') . " AS employee_type,
                    e.first_name_ar, e.last_name_ar, e.father_name_ar, e.father_name_fr, e.first_name_fr, e.last_name_fr,
                    e.social_status, e.spouse_works, COALESCE(e.apply_family_deduction,1) afd, COALESCE(e.grant_spouse_addition,0) gsa, COALESCE(e.grant_children_addition,0) gca,
                    SUM(ms.base_plus_echelon_lbp) base, SUM(ms.extra_lbp+ms.prime_fixe_lbp) extraw,
                    SUM(ms.aide_complementaire_lbp) aide, SUM(ms.transport_lbp) trans,
                    SUM(ms.caisse_amount_lbp+ms.eoc_grade_lbp) other,
                    SUM(ms.taxable_base_lbp) tb, SUM(ms.income_tax_lbp) tax, COUNT(DISTINCT ms.month) mcnt
                FROM employees e JOIN monthly_salaries ms ON ms.employee_id = e.id
                WHERE e.is_deleted=0 AND e.tax_subject=1" . $yfq . $ofEmpFilter . " AND ms.year=? AND ms.month IN ($inQ)
                  AND (ms.base_plus_echelon_lbp > 0 OR ms.net_salary_lbp > 0 OR ms.total_due_lbp > 0) AND " . schoolScopeWhere('e.school_id') . "
                GROUP BY e.id");
            $st->execute(array_merge($ypq, [$y]));
            foreach ($st->fetchAll() as $r) {
                // 🟰 نفس محرّك ر10 التراكمي (mofCumTax — «انتبه ر5 كمان بدها تكون مجموع ر10
                // على أربع فصول» 2026-08-24): تنزيل الفترة = تراكمي السنة حتى آخر شهرها −
                // تراكمي ما قبلها، فالتقرير يطابق ر10 للفصل ور5/ر6 للسنة بالمليم
                $Cx = mofCumTax($db, $r, $y, (int)end($months));
                $Px = mofCumTax($db, $r, $y, (int)$months[0] - 1);
                $id = (int)$r['id'];
                if (!isset($EMPR[$id])) {
                    $EMPR[$id] = ['type' => $r['employee_type'], 'school_id' => (int)$r['school_id'],
                        'name' => (empFullNameAr($r)),
                        'base' => 0, 'extraw' => 0, 'aide' => 0, 'trans' => 0, 'other' => 0, 'tb' => 0, 'tax' => 0, 'fd' => 0, 'net' => 0, 'months' => 0];
                }
                foreach (['base', 'extraw', 'aide', 'trans', 'tb', 'tax'] as $k) $EMPR[$id][$k] += (int)$r[$k];
                // «تنزيلات أخرى» = الفرق الحقيقي عن الأساس الخاضع المخزَّن (متل ر5/ر6/ر10)
                $EMPR[$id]['other'] += max(0, (int)$r['base'] + (int)$r['extraw'] + (int)$r['aide'] - (int)$r['tb']);
                $EMPR[$id]['fd'] += $Cx['fd'] - $Px['fd'];
                $EMPR[$id]['net'] += $Cx['net'] - $Px['net'];
                $EMPR[$id]['months'] += (int)$r['mcnt'];
            }
        }
    }
    $typeOrd = ['enseignant_titulaire' => 0, 'enseignant_contractuel' => 1, 'employe' => 2];
    uasort($EMPR, fn($a, $b) => [($typeOrd[$a['type']] ?? 9), $a['name']] <=> [($typeOrd[$b['type']] ?? 9), $b['name']]);
    $multiS = (count(activeSchoolIds()) !== 1);
    $lbpOrBlank = fn($v) => ((int)$v) ? formatLBP((int)$v, false) : '';
    $monthsAr = []; for ($mm = 1; $mm <= 12; $mm++) $monthsAr[$mm] = monthName($mm, 'ar');
?>
    <form method="get" class="card no-print">
        <input type="hidden" name="form" value="tax_emp_report">
        <?= empTypeHiddenFrom($empTypeState) ?>
        <?php if ($taxSubSel !== ''): ?><input type="hidden" name="tax_sub" value="<?= e($taxSubSel) ?>"><?php endif; ?>
        <div class="card-body form-row cols-3">
            <div class="form-group mb-0"><label class="form-label">Du (mois) / الفترة من شهر</label>
                <select name="fm" class="form-select"><?php foreach ($monthsAr as $mm => $mn): ?><option value="<?= $mm ?>" <?= $mm === $fm ? 'selected' : '' ?>><?= e($mn) ?></option><?php endforeach; ?></select></div>
            <div class="form-group mb-0"><label class="form-label">Année / سنة</label>
                <input type="number" name="fyr" class="form-control" value="<?= $fyr ?>" min="2000" max="2100"></div>
            <div class="form-group mb-0"><label class="form-label">&nbsp;</label></div>
            <div class="form-group mb-0"><label class="form-label">Au (mois) / إلى شهر</label>
                <select name="tm" class="form-select"><?php foreach ($monthsAr as $mm => $mn): ?><option value="<?= $mm ?>" <?= $mm === $tm ? 'selected' : '' ?>><?= e($mn) ?></option><?php endforeach; ?></select></div>
            <div class="form-group mb-0"><label class="form-label">Année / سنة</label>
                <input type="number" name="tyr" class="form-control" value="<?= $tyr ?>" min="2000" max="2100"></div>
            <div class="form-group mb-0"><label class="form-label">&nbsp;</label><button class="btn btn-primary w-100"><i class="fas fa-search"></i> Afficher / عرض</button></div>
        </div>
    </form>
    <div id="ppExportArea" class="land-report">
    <?= docSheetStart('Impôt sur le revenu — enseignant/employé (état nominatif détaillé)',
                      'تقرير ضريبة الدخل - الأستاذ/الموظف',
                      ['الفترة من ' . monthName($fm, 'ar') . ' ' . $fyr . ' إلى ' . monthName($tm, 'ar') . ' ' . $tyr,
                       'عدد الموظفين: ' . count($EMPR)], ['comp' => false, 'scope' => 'active']) ?>
        <div class="report-table-wrap" dir="rtl"><table class="doc-table" dir="rtl">
            <thead><tr>
                <th>الرقم</th>
                <?php if ($multiS): ?><th>المدرسة</th><?php endif; ?>
                <th>الاسم والشهرة</th>
                <th>الأساسي<br><small>(أساس + درجات)</small></th>
                <th>الأجر الإضافي<?= extraPctHead($EMPR, null, null, schoolYearOfMonth((int)$fyr, (int)$fm)) ?></th>
                <th>مكافأة ومساعدة</th>
                <th>تعويض النقل</th>
                <th style="background:#4338ca">الإجمالي</th>
                <th>ينزل: تعويضات<br>نقل وانتقال</th>
                <th>تعويضات تمثيل</th>
                <th>تنزيلات أخرى<br><small>(صندوق + درجة)</small></th>
                <th>المبالغ الصافية</th>
                <th>التنزيل<br>العائلي</th>
                <th>الرواتب الخاضعة<br>للضريبة</th>
                <th style="background:#b91c1c">الضريبة المتوجبة</th>
            </tr></thead>
            <tbody>
            <?php
            $T = ['base' => 0, 'extraw' => 0, 'aide' => 0, 'trans' => 0, 'other' => 0, 'tb' => 0, 'tax' => 0, 'fd' => 0, 'gross' => 0, 'taxable' => 0];
            $i = 0;
            foreach ($EMPR as $er):
                $i++;
                $gross = $er['base'] + $er['extraw'] + $er['aide'] + $er['trans'];
                $taxable = (int)$er['net']; // الخاضع التراكمي — يطابق ر10 للفصل ور5 للسنة
                foreach (['base', 'extraw', 'aide', 'trans', 'other', 'tb', 'tax', 'fd'] as $k) $T[$k] += $er[$k];
                $T['gross'] += $gross; $T['taxable'] += $taxable;
            ?>
                <tr>
                    <td><?= $i ?></td>
                    <?php if ($multiS): ?><td><small><?= e(schoolNameById($er['school_id'], 'ar')) ?></small></td><?php endif; ?>
                    <td style="text-align:right"><?= e($er['name']) ?></td>
                    <td class="num"><?= $lbpOrBlank($er['base']) ?></td>
                    <td class="num"><?= $lbpOrBlank($er['extraw']) ?></td>
                    <td class="num"><?= $lbpOrBlank($er['aide']) ?></td>
                    <td class="num"><?= $lbpOrBlank($er['trans']) ?></td>
                    <td class="num"><strong><?= formatLBP($gross, false) ?></strong></td>
                    <td class="num"><?= $lbpOrBlank($er['trans']) ?></td>
                    <td class="num"></td>
                    <td class="num"><?= $lbpOrBlank($er['other']) ?></td>
                    <td class="num"><?= formatLBP($er['tb'], false) ?></td>
                    <td class="num"><?= $lbpOrBlank($er['fd']) ?></td>
                    <td class="num"><strong><?= formatLBP($taxable, false) ?></strong></td>
                    <td class="num"><strong><?= $lbpOrBlank($er['tax']) ?: '0' ?></strong></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$EMPR): ?><tr><td colspan="<?= $multiS ? 16 : 15 ?>" class="text-center">لا رواتب محتسبة بهذه الفترة / Aucun salaire calculé sur cette période</td></tr><?php endif; ?>
            </tbody>
            <?php if ($EMPR): ?>
            <tfoot><tr class="total-row">
                <td colspan="<?= $multiS ? 3 : 2 ?>">المجموع (<?= count($EMPR) ?> موظفاً)</td>
                <td class="num"><strong><?= formatLBP($T['base'], false) ?></strong></td>
                <td class="num"><strong><?= formatLBP($T['extraw'], false) ?></strong></td>
                <td class="num"><strong><?= formatLBP($T['aide'], false) ?></strong></td>
                <td class="num"><strong><?= formatLBP($T['trans'], false) ?></strong></td>
                <td class="num"><strong><?= formatLBP($T['gross'], false) ?></strong></td>
                <td class="num"><strong><?= formatLBP($T['trans'], false) ?></strong></td>
                <td class="num"></td>
                <td class="num"><strong><?= formatLBP($T['other'], false) ?></strong></td>
                <td class="num"><strong><?= formatLBP($T['tb'], false) ?></strong></td>
                <td class="num"><strong><?= formatLBP($T['fd'], false) ?></strong></td>
                <td class="num"><strong><?= formatLBP($T['taxable'], false) ?></strong></td>
                <td class="num"><strong><?= formatLBP($T['tax'], false) ?></strong></td>
            </tr></tfoot>
            <?php endif; ?>
        </table></div>
        <p style="font-size:12pt;margin-top:8px" class="doc-note">
            الأعمدة بترابط سطور نموذج ر5/ر10 نفسه: الإجمالي (١٢٠) − النقل (١٣٠) − التمثيل (١٤٠) − التنزيلات الأخرى (١٥٠) = المبالغ الصافية (١٦٠)،
            والصافية − التنزيل العائلي (١٧٠) = الخاضع للضريبة (١٨٠) — ومجاميع هذا الكشف تطابق نموذج ر10 للفصل ونموذج ر5 للسنة الميلادية نفسها بالمليم.
        </p>
    <?= docSheetEnd() ?>
    </div>
<?php
    include __DIR__ . '/../includes/footer.php';
    exit;
?>

<?php
/* ========================================================================
 *  الضمان الاجتماعي — النماذج الزرقاء
 * ====================================================================== */
elseif ($form === 'cnss_employ' || $form === 'cnss_terminate'):
    $isTerm = ($form === 'cnss_terminate');
    $sal = ofLatestSalary($db, $emp['id']);
    $salary = $sal ? cnssSubjectWageLbp($sal, $emp) : 0; // يتبع زرّ الخضوع بملف الأستاذ
    $exW = $sal ? extraWageLbp($sal) : 0; $aid = $sal ? aideCompLbp($sal) : 0;
?>
<div class="official-doc cnss-form rtl" id="ppExportArea">
    <div class="cnss-head">الصندوق الوطني للضمان الاجتماعي</div>
    <div class="cnss-title">إعـــلام<br><span style="font-size:12pt"><?= $isTerm?'عن ترك أجير عمله في المؤسسة':'عن استخدام أجير' ?></span></div>

    <div class="doc-p">إن صاحب العمل الموقّع أدناه،</div>
    <div class="fline"><span class="lbl">المسؤول عن مؤسسة</span> <?= fval($school['name_ar']) ?></div>
    <div class="fline"><span class="lbl">المسجّلة في الصندوق الوطني للضمان الاجتماعي تحت رقم :</span> <?= digitBoxes($school['nssf_employer_number'],8) ?></div>
    <div class="fline"><span class="lbl">سجل تجاري : مكان</span> <?= fval('','g') ?> <span class="lbl">رقم</span> <?= fval('','g') ?> <span class="lbl">هاتف</span> <?= fval($school['phone'],'g') ?></div>
    <div class="fline"><span class="lbl">وعنوانها الكامل :</span> <?= fval($school['address'],'lg') ?></div>
    <div class="doc-p">يصرّح بأن الأجير المبيّنة هويته فيما يلي:</div>
    <?php $hasReg = hasNssfNumber($emp['nssf_number'] ?? ''); ?>
    <div class="fline">
        <?= fopt('الأجير مسجّل سابقاً في الصندوق تحت الرقم', '', $hasReg) ?> <?= $hasReg ? nssfBoxesWithYear($emp['nssf_number'], $emp['birth_date'] ?? '', 8) : '<span class="val g">&nbsp;</span>' ?>
    </div>
    <div class="fline"><?= fopt('الأجير غير مسجّل سابقاً في الصندوق', '', !$hasReg) ?></div>

    <div class="fline"><span class="lbl">الجنس :</span> <?= fopt('ذكر',1) ?> <?= fopt('أنثى',2) ?></div>
    <div class="fline"><span class="lbl">اسم الأجير</span> <?= fval($emp['first_name_ar'] ?: $emp['first_name_fr']) ?> <span class="lbl">الشهرة</span> <?= fval($emp['last_name_ar'] ?: $emp['last_name_fr']) ?> <span class="lbl">رقمه في الصندوق</span> <?= fval(cnssWithBirthYear($emp['nssf_number'], $emp['birth_date'] ?? '', ''),'g') ?></div>
    <div class="fline"><span class="lbl">اسم الأب</span> <?= fval($emp['father_name_ar']) ?> <span class="lbl">اسم الأم وشهرتها</span> <?= fval(trim($emp['mother_first_name'].' '.$emp['mother_last_name'])) ?></div>
    <div class="fline"><span class="lbl">تاريخ ومحل الولادة</span> <?= fval(formatDate($emp['birth_date']).' - '.$emp['birth_place']) ?> <span class="lbl">رقم السجل</span> <?= fval($emp['civil_registry_number'],'g') ?></div>
    <div class="fline"><span class="lbl">الجنسية</span> <?= fval(natDocAr($emp),'g') ?></div>
    <div class="fline"><span class="lbl">الوضع العائلي :</span> <?= fopt('أعزب',1,!$isMarried) ?> <?= fopt('متأهل',2,$isMarried) ?> <?= fopt('أرمل',3) ?> <?= fopt('مطلق',4) ?> <?= fopt('هاجر',5) ?></div>

    <?php if (!$isTerm): ?>
    <div class="fline"><span class="lbl">استُخدم فيها منذ</span> <?= fval(formatDate(shownHireDate($emp))) ?> <span class="lbl">عدد ساعات العمل في الشهر</span> <?= fval('','g') ?></div>
    <div class="fline"><span class="lbl">الدوام :</span> <?= fopt('كامل',1,true) ?> <?= fopt('جزئي',2) ?></div>
    <div class="fline"><span class="lbl">عمل الأجير الحالي</span> <?= fval(cnssOccupationAr($emp)) ?> <span class="lbl">إن الراتب الحالي</span> <?= fval($salary?formatLBP($salary,false):'','g') ?> <span class="lbl">ل.ل</span></div>
    <div class="fline"><span class="lbl">منها الأجر الإضافي</span> <?= fval($exW?formatLBP($exW,false):'—','g') ?> <span class="lbl">ل.ل — ومكافأة ومساعدة</span> <?= fval($aid?formatLBP($aid,false):'—','g') ?> <span class="lbl">ل.ل</span></div>
    <div class="fline"><span class="lbl">طريقة دفع الأجر :</span> <?= fopt('شهري',1,true) ?> <?= fopt('اسبوعي',2) ?> <?= fopt('يومي',3) ?> <?= fopt('لقاء عمولة',4) ?> <?= fopt('على الإنتاج',5) ?></div>
    <div class="fline"><span class="lbl">هل يعمل حسب معرفتك لدى صاحب عمل آخر :</span> <?= fopt('نعم',1) ?> <?= fopt('كلا',2) ?></div>
    <?php else: ?>
    <div class="fline"><span class="lbl">استُخدم فيها منذ</span> <?= fval(formatDate(shownHireDate($emp))) ?></div>
    <div class="fline"><span class="lbl">ترك العمل بها منذ</span> <?= fval(formatDate(leftDateOfFor($emp, 'cnss'))) ?></div>
    <div class="fline"><span class="lbl">سبب ترك العمل :</span> <?= fopt('استقالة',1) ?> <?= fopt('بلوغ السن',2) ?> <?= fopt('عجز',3) ?> <?= fopt('زواج',4) ?> <?= fopt('وفاة',5) ?> <?= fopt('هجرة',6) ?> <?= fopt('عمل آخر',7) ?></div>
    <div class="fline"><span class="lbl">إن راتب الأجير بتاريخ ترك العمل هو</span> <?= fval($salary?formatLBP($salary,false):'') ?> <span class="lbl">ل.ل</span></div>
    <div class="fline"><span class="lbl">منها الأجر الإضافي</span> <?= fval($exW?formatLBP($exW,false):'—','g') ?> <span class="lbl">ل.ل — ومكافأة ومساعدة</span> <?= fval($aid?formatLBP($aid,false):'—','g') ?> <span class="lbl">ل.ل</span></div>
    <?php endif; ?>

    <div class="sign-row">
        <?= signatureBox('اسم وتوقيع الأجير', '', '') ?>
        <?= signatureBox('ختم المؤسسة واسم وتوقيع الشخص المسؤول', $school['ville'] ?? 'بيروت', formatDate(date('Y-m-d'))) ?>
    </div>
</div>

<?php elseif ($form === 'cnss_work'): // 489 إفادة عمل
    $sal = ofLatestSalary($db, $emp['id']);
    $salary = $sal ? cnssSubjectWageLbp($sal, $emp) : 0; // يتبع زرّ الخضوع بملف الأستاذ
    $exW = $sal ? extraWageLbp($sal) : 0; $aid = $sal ? aideCompLbp($sal) : 0;
?>
<div class="official-doc cnss-form rtl" id="ppExportArea">
    <div class="cnss-head">الصندوق الوطني للضمان الاجتماعي</div>
    <div class="cnss-title"><u>إفـــادة لمن يهمه الأمر</u></div>
    <p style="line-height:2.2;margin-top:24px">
        تفيد مؤسسة <?= fillVal($school['name_ar']) ?> المسجّلة في الصندوق الوطني للضمان الاجتماعي
        تحت رقم <?= fillVal($school['nssf_employer_number']) ?>، أن المضمون
        <?= fillVal(empFullNameAr($emp)) ?> رقمه <?= fillVal(cnssWithBirthYear($emp['nssf_number'], $emp['birth_date'] ?? '', '')) ?>
        قد بدأ العمل لدينا بدوام كامل اعتباراً من تاريخ <?= fillVal(formatDate(shownHireDate($emp))) ?>،
        ويتقاضى راتباً شهرياً قدره <?= fillVal($salary?formatLBP($salary):'') ?>،
        وهو مستمر في عمله حتى تاريخه.
    </p>
    <div class="info-grid">
        <div><span class="k">منها الأجر الإضافي:</span> <strong><?= formatLBP($exW) ?></strong></div>
        <div><span class="k">منها مكافأة ومساعدة:</span> <strong><?= formatLBP($aid) ?></strong></div>
    </div>
    <div class="sign-row" style="margin-top:50px">
        <div class="sign-box"></div>
        <?= signatureBox('الخاتم والتوقيع', $school['ville'] ?? 'بيروت', formatDate(date('Y-m-d'))) ?>
    </div>
</div>

<?php elseif ($form === 'cnss_wife'): // 485A تصريح عن الزوجة ?>
<div class="official-doc cnss-form rtl" id="ppExportArea">
    <div class="cnss-head">الصندوق الوطني للضمان الاجتماعي
        <div class="sub">المديرية الفنية — دائرة التعويضات العائلية</div></div>
    <div class="cnss-title"><u>تصريح عن الزوجة</u></div>

    <div class="doc-section">معلومات عن المضمون</div>
    <div class="fline"><span class="lbl">أنا المضمون الموقّع أدناه المسجّل في الصندوق تحت الرقم :</span> <?= nssfBoxesWithYear($emp['nssf_number'], $emp['birth_date'] ?? '', 8) ?></div>
    <div class="fline"><span class="lbl">الاسم والشهرة</span> <?= fval(empFullNameAr($emp)) ?> <span class="lbl">اسم الأم وشهرتها</span> <?= fval(trim($emp['mother_first_name'].' '.$emp['mother_last_name'])) ?></div>
    <div class="fline"><span class="lbl">اسم الأب</span> <?= fval($emp['father_name_ar']) ?> <span class="lbl">رقم السجل</span> <?= fval($emp['civil_registry_number'],'g') ?></div>
    <div class="fline"><span class="lbl">العامل في مؤسسة</span> <?= fval($school['name_ar']) ?> <span class="lbl">رقمها</span> <?= digitBoxes($school['nssf_employer_number'],8) ?></div>
    <div class="fline"><span class="lbl">عنوانها</span> <?= fval($school['address'],'lg') ?></div>

    <div class="doc-section">معلومات عن الزوجة</div>
    <div class="doc-p">أصرّح وعلى مسؤوليتي أن زوجتي :</div>
    <div class="fline"><span class="lbl">الاسم الثلاثي</span> <?= fval('') ?> <span class="lbl">تاريخ الولادة</span> <?= fval('','g') ?></div>
    <div class="fline"><?= fopt('',2) ?> <span class="lbl">تزاول عملاً مأجوراً. نوع العمل</span> <?= fval('') ?></div>
    <div class="fline"><?= fopt('',3) ?> <span class="lbl">لا تزاول عملاً مأجوراً وتعيش معي تحت سقف واحد.</span></div>
    <div class="sign-row">
        <?= signatureBox('توقيع المضمون','','') ?>
        <?= signatureBox('خاتم وتوقيع صاحب العمل', $school['ville'] ?? 'بيروت', formatDate(date('Y-m-d'))) ?>
    </div>
    <div class="doc-note">يُقدَّم هذا التصريح سنوياً إلى مكتب التبعية، ويرفق به إخراج قيد عائلي أصلي لا يتعدى تاريخ إصداره ثلاثة أشهر.</div>
</div>

<?php elseif ($form === 'cnss_annual'): // 386 التصريح الاسمي السنوي (مؤسسة)
    [$y1,$y2] = schoolYearToYears($schoolYear);
    // مجموع الأجور الخاضعة لكل فرع لكل شهر — بنفس مصدر بيان صندوق التعويضات
    // (yearEmploymentFilter) لاستبعاد المحذوفين والتاركين وصفوف الأشباح.
    [$yf,$yp] = yearEmploymentFilter($schoolYear, 'e.');
    // الاشتراكات من الأعمدة المخزّنة لكل فرع (لا من وعاء الضريبة): المرض ٣٪+٨٪، نهاية الخدمة ٨.٥٪،
    // التعويضات العائلية ٦٪. وعاء كل شهر يُشتقّ من اشتراك المرض ٣٪ (المرض يخضع له الجميع).
    $mq = $db->prepare("SELECT ms.month,
                            SUM(ms.cnss_amount_lbp) m3, " . cnssTravSumSql('ms.cnss_amount_lbp') . " m3t, SUM(ms.school_cnss_8_lbp) m8,
                            SUM(ms.school_end_of_service_8_5_lbp) eos, SUM(ms.school_family_comp_6_lbp) fam6,
                            SUM(ms.extra_lbp+ms.prime_fixe_lbp) ex, SUM(ms.aide_complementaire_lbp) ai,
                            SUM(" . extraWageUsdSql('ms.') . ") ex_usd, SUM(FLOOR(ms.aide_complementaire_lbp/NULLIF(ms.exchange_rate,0))) ai_usd
                        FROM employees e JOIN monthly_salaries ms ON ms.employee_id=e.id
                        WHERE e.is_deleted=0 AND e.cnss_subject=1" . $yf . " AND ms.school_year=? AND " . schoolScopeWhere('e.school_id') . "
                        GROUP BY ms.month");
    $mq->execute(array_merge($yp, [$schoolYear]));
    $byMonth = []; $brM = ['m3'=>0,'m8'=>0,'eos'=>0,'fam6'=>0,'ex'=>0,'ai'=>0,'ex_usd'=>0.0,'ai_usd'=>0.0];
    foreach ($mq->fetchAll() as $r) {
        $byMonth[(int)$r['month']] = cnssWageFromContrib((int)$r['m3'], (int)($r['m3t'] ?? 0), 'emp', (int)$r['month'], $year);   // ⚖️ 15/12/2026: كل قانون على نسبته
        $brM['m3']+=(int)$r['m3']; $brM['m8']+=(int)$r['m8']; $brM['eos']+=(int)$r['eos']; $brM['fam6']+=(int)$r['fam6'];
        $brM['ex']+=(int)$r['ex']; $brM['ai']+=(int)$r['ai']; $brM['ex_usd']+=(float)$r['ex_usd']; $brM['ai_usd']+=(float)$r['ai_usd'];
    }
    $order = [1=>'كانون الثاني',2=>'شباط',3=>'آذار',4=>'نيسان',5=>'أيار',6=>'حزيران',7=>'تموز',8=>'آب',9=>'أيلول',10=>'تشرين الأول',11=>'تشرين الثاني',12=>'كانون الأول'];
    $totalWages = array_sum($byMonth);
    $cMaladie = $brM['m3'] + $brM['m8'];          // اشتراك المرض والأمومة الفعلي المخزّن
    $cEos     = $brM['eos'];                        // نهاية الخدمة ٨.٥٪ (للموظفين)
    $cFamily  = $brM['fam6'];                       // التعويضات العائلية ٦٪ (للموظفين)
    $cTotal   = $cMaladie + $cEos + $cFamily;
    $baseEos  = $cEos    ? (int)round($cEos/rateFrac('end_of_service_rate', $month, $year, 8.5)) : 0;
    $baseFam  = $cFamily ? (int)round($cFamily/rateFrac('family_compensation_rate', $month, $year, 6)) : 0;
?>
<div class="official-doc cnss-form rtl" id="ppExportArea">
    <div class="cnss-head">الصندوق الوطني للضمان الاجتماعي — جانب صاحب العمل</div>
    <div class="cnss-title"><u>التصريح الاسمي السنوي</u><br><span style="font-size:12pt">لسنة <?= e($schoolYear) ?></span></div>

    <div class="info-grid">
        <div><span class="k">إسم المؤسسة:</span> <?= fillVal($school['name_ar']) ?></div>
        <div><span class="k">رقمها في الصندوق:</span> <?= digitBoxes($school['nssf_employer_number'],8) ?></div>
    </div>

    <div class="doc-section">(أ) مراجعة الأجور التي دُفعت عنها اشتراكات خلال السنة</div>
    <table class="doc-table" style="max-width:560px;margin:6px auto">
        <thead><tr><th>المدة</th><th>الأجور الخاضعة (ل.ل)</th></tr></thead>
        <tbody>
        <?php foreach ($order as $mn=>$lbl): ?>
            <tr><td><?= $lbl ?></td><td class="num"><?= isset($byMonth[$mn])?formatLBP($byMonth[$mn],false):'' ?></td></tr>
        <?php endforeach; ?>
            <tr class="total-row"><td>المجاميع</td><td class="num"><?= formatLBP($totalWages,false) ?></td></tr>
            <tr><td>منها: الأجر الإضافي (خلال السنة)</td><td class="num"><?= dualFromUsd($brM['ex'],$brM['ex_usd'],false) ?></td></tr>
            <tr><td>منها: مكافأة ومساعدة (خلال السنة)</td><td class="num"><?= dualFromUsd($brM['ai'],$brM['ai_usd'],false) ?></td></tr>
        </tbody>
    </table>

    <div class="doc-section">(ب) اشتراكات التسوية السنوية المتوجب تسديدها</div>
    <table class="doc-table" style="max-width:640px;margin:6px auto">
        <thead><tr><th>الفرع</th><th>مجموع الأجور</th><th>المعدل</th><th>الاشتراك المتوجب</th></tr></thead>
        <tbody>
            <tr><td>المرض والأمومة</td><td class="num"><?= formatLBP($totalWages,false) ?></td><td>١١٪</td><td class="num"><?= formatLBP($cMaladie,false) ?></td></tr>
            <tr><td>نهاية الخدمة</td><td class="num"><?= formatLBP($baseEos,false) ?></td><td>٨.٥٪</td><td class="num"><?= formatLBP($cEos,false) ?></td></tr>
            <tr><td>التعويضات العائلية</td><td class="num"><?= formatLBP($baseFam,false) ?></td><td>٦٪</td><td class="num"><?= formatLBP($cFamily,false) ?></td></tr>
            <tr class="total-row"><td colspan="3">مجموع اشتراكات التسوية المتوجب دفعها</td><td class="num"><?= formatLBP($cTotal,false) ?></td></tr>
        </tbody>
    </table>
    <div class="doc-note">يتوجب إرفاق هذا التصريح بالجدول الاسمي السنوي (لائحة المضمونين).</div>
    <div class="sign-row"><?= signatureBox('ختم المؤسسة والتوقيع', $school['ville'] ?? 'بيروت', formatDate(date('Y-m-d'))) ?></div>
</div>

<?php
/* ========================================================================
 *  تقارير داخلية (بطاقات/لوائح/كشوف) — ديزاين البرنامج
 * ====================================================================== */
elseif ($form === 'teacher_card'):
    $sal = ofLatestSalary($db, $emp['id']);
    $salary = $sal ? $sal['base_plus_echelon_lbp'] : (int)scaleSalaryLBP($emp['current_grade']);
?>
<style>/* 🖨️ بطاقة الأستاذ صفحة واحدة: التوقيع كان يقفز وحده لورقة ثانية فاضية (جردة 2026-08-19)
   — تكثيف بسيط بالطباعة فقط يُبقي البطاقة كاملة بتوقيعها على A4 واحدة */
@media print{ .tcard .info-grid{gap:7px 26px;margin:8px 0} .tcard .doc-section{margin:8px 0 4px}
  .tcard .sign-row{margin-top:10px;page-break-inside:avoid} .tcard .sign-box .sign-label{margin-bottom:20px} }</style>
<div class="official-doc rtl tcard" id="ppExportArea">
    <?= schoolLetterhead($school) ?>
    <div class="doc-title">بطاقة الأستاذ — للعام الدراسي <?= e($schoolYear) ?></div><?= rateSubtitle(null, null, true, null, false) ?>
    <div class="doc-section">الهوية</div>
    <div class="info-grid">
        <div><span class="k">الاسم والشهرة:</span> <?= fillVal(empFullNameAr($emp)) ?></div>
        <div><span class="k">اسم الأب:</span> <?= fillVal($emp['father_name_ar']) ?></div>
        <div><span class="k">اسم الأم وشهرتها:</span> <?= fillVal(trim($emp['mother_first_name'].' '.$emp['mother_last_name'])) ?></div>
        <div><span class="k">محل وتاريخ الولادة:</span> <?= fillVal($emp['birth_place'].' - '.formatDate($emp['birth_date'])) ?></div>
        <div><span class="k">الجنسية:</span> <?= fillVal(natDocAr($emp)) ?></div>
        <div><span class="k">رقم السجل:</span> <?= fillVal($emp['civil_registry_number'].' / '.$emp['civil_registry_place']) ?></div>
        <div><span class="k">الوضع العائلي:</span> <?= fillVal(socialStatusLabel($emp['social_status'],'ar')) ?></div>
        <div><span class="k">عدد الأولاد:</span> <?= fillVal($emp['number_of_children']) ?></div>
        <div><span class="k">رقم الهاتف:</span> <?= fillVal($emp['phone1'] ?: $emp['phone2']) ?></div>
        <div class="full"><span class="k">محل الإقامة:</span> <?= fillVal(empAddress($emp)) ?></div>
    </div>
    <div class="doc-section">المسار المهني والتعليمي</div>
    <div class="info-grid">
        <div><span class="k">الوظيفة/الفئة:</span> <?= fillVal(employeeTypeLabel($emp['employee_type'],'ar')) ?></div>
        <div><span class="k">أعلى شهادة رسمية:</span> <?= fillVal(diplomaLabel($emp['diploma'],'ar')) ?></div>
        <div><span class="k">الاختصاص:</span> <?= fillVal($emp['specialization']) ?></div>
        <div><span class="k">تاريخ المباشرة:</span> <?= fillVal(formatDate(shownHireDate($emp))) ?></div>
        <div><span class="k">تاريخ الدخول في الملاك:</span> <?= fillVal(formatDate(shownTitularizationDate($emp))) ?></div>
        <div><span class="k">الدرجة الحالية:</span> <?= fillVal(rtrim(rtrim((string)$emp['current_grade'],'0'),'.')) ?></div>
        <div><span class="k">المرحلة:</span> <?= fillVal($emp['niveau_scolaire']) ?></div>
        <div><span class="k">مادة التدريس:</span> <?= fillVal($emp['subjects_taught']) ?></div>
        <div><span class="k">عدد الساعات الأسبوعية:</span> <?= fillVal(rtrim(rtrim((string)$emp['hours_per_week'],'0'),'.')) ?></div>
        <div><span class="k">رقمه في الضمان:</span> <?= fillVal(cnssWithBirthYear($emp['nssf_number'], $emp['birth_date'] ?? '', '')) ?></div>
        <div><span class="k">رقمه المالي:</span> <?= fillVal($emp['finance_ministry_number']) ?></div>
        <?php if (salaryCompHas('extra')): ?><div><span class="k">الأجر الإضافي:</span> <strong><?= ($sal ? extraWageMoney($sal) : money(0)) ?></strong></div><?php endif; ?>
        <?php if (salaryCompHas('aide')): ?><div><span class="k">مكافأة ومساعدة:</span> <strong><?= money($sal ? aideCompLbp($sal) : 0, $sal ? rowRate($sal) : null) ?></strong></div><?php endif; ?>
        <div class="full"><span class="k">الراتب الشهري (سلسلة):</span> <strong><?= money($sal ? (int)$sal['base_plus_echelon_lbp'] : (int)$salary, $sal ? rowRate($sal) : null) ?></strong></div>
        <div class="full" style="background:#eef2ff;padding:4px 8px;border-radius:6px"><span class="k">الراتب المركّب (<?= e(salaryCompLabel()) ?>):</span> <strong><?= $sal ? dualFromUsd(composedSalaryLbp($sal), composedSalaryUsd($sal)) : formatLBP($salary) ?></strong></div>
    </div>
    <div class="sign-row"><?= signatureBox('توقيع المدير وخاتم المدرسة', $school['ville'] ?? '', formatDate(date('Y-m-d'))) ?></div>
</div>

<?php elseif ($form === 'teaching_staff'):
    // بيان عام بمعلومات عن أفراد الهيئة التعليمية (متعاقدين / ملاك / الكل) — مطابق Ecole.exe
    $cat = $_GET['cat'] ?? 'all';   // all | titulaire | contractuel
    $catSql = '';
    $catSql = " AND " . empTypeAtSql('') . " IN ('enseignant_titulaire','enseignant_contractuel')";   // ⚖️ 27/11/2026: الفئة تُحدَّد بعد الجلب من المصدر الواحد empFundKind() (ملاك بلغ 64 = متعاقد عند الصندوق)
    $catTitle = ['titulaire'=>'الداخلين في الملاك', 'contractuel'=>'المتعاقدين'][$cat] ?? 'المتعاقدين والملاك';
    [$yf, $yp] = yearEmploymentFilter(activeSchoolYear());
    $q = $db->prepare("SELECT * FROM employees WHERE is_deleted=0 AND " . schoolScopeWhere('school_id') . $catSql . $yf . $ofEmpFilterPlain . "
                       ORDER BY REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(COALESCE(NULLIF(first_name_ar,''),first_name_fr),'أ','ا'),'إ','ا'),'آ','ا'),'ى','ي'),'ة','ه'), REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(COALESCE(NULLIF(last_name_ar,''),last_name_fr),'أ','ا'),'إ','ا'),'آ','ا'),'ى','ي'),'ة','ه'), id");
    $q->execute($yp);
    $rows = $q->fetchAll();
    $sy = (activeSchoolYear()==='all') ? $schoolYear : activeSchoolYear();
    usort($rows, fn($a, $b) => (empFundKind($a, $sy) === 'staff' ? 0 : 1) <=> (empFundKind($b, $sy) === 'staff' ? 0 : 1));   // الملاك أوّلاً ثمّ المتعاقدون (الترتيب الأبجدي داخل كل فئة يبقى)
    if ($cat === 'titulaire' || $cat === 'contractuel') $rows = array_values(array_filter($rows, fn($r) => (empFundKind($r, $sy) === 'staff') === ($cat === 'titulaire')));
    $X = '<span style="font-weight:700">X</span>';
?>
    <form method="get" class="card no-print">
        <input type="hidden" name="form" value="teaching_staff">
        <div class="card-body form-row cols-2">
            <div class="form-group mb-0"><label class="form-label">Catégorie / الفئة</label>
                <select name="cat" class="form-select" onchange="this.form.submit()">
                    <option value="all" <?=$cat==='all'?'selected':''?>>Contractuels et titulaires / المتعاقدون والملاك معاً</option>
                    <option value="titulaire" <?=$cat==='titulaire'?'selected':''?>>Titulaires uniquement / الداخلون في الملاك فقط</option>
                    <option value="contractuel" <?=$cat==='contractuel'?'selected':''?>>Contractuels uniquement / المتعاقدون فقط</option>
                </select></div>
            <div class="form-group mb-0"><label class="form-label">&nbsp;</label><button class="btn btn-primary"><i class="fas fa-eye"></i> Afficher / عرض</button></div>
        </div>
    </form>
<div class="official-doc rtl land-report" id="ppExportArea" style="max-width:100%">
    <div style="display:flex;justify-content:space-between;align-items:flex-start;font-size:12pt;margin-bottom:6px">
        <div>دائرة الهيئة التعليمية في المدارس الخاصة</div>
        <div style="text-align:left">
            <div style="font-weight:700"><?= e($school['name_ar'] ?? '') ?></div>
            <div><?= e($school['address'] ?? '') ?><?= !empty($school['phone'])?' — هاتف: '.e($school['phone']):'' ?></div>
        </div>
    </div>
    <div class="doc-title" style="margin:6px 0">بيان عام بمعلومات عن جميع أفراد الهيئة التعليمية <?= e($catTitle) ?></div>
    <div class="doc-year">عن السنة المدرسية <?= e($sy) ?></div><?= rateSubtitle(null, null, true) ?>
    <table class="doc-table">
        <thead>
            <tr>
                <th rowspan="2">#</th><th rowspan="2">الإسم والشهرة</th><th rowspan="2">أعلى شهادة علمية</th>
                <th rowspan="2">تاريخ المباشرة</th><th rowspan="2">الفئة</th>
                <th colspan="4">المرحلة التي يعلّم فيها</th>
                <th rowspan="2">مادة التدريس</th><th rowspan="2">عدد الساعات</th>
                <th rowspan="2">خاضع للضريبة</th><th rowspan="2">أساس الراتب</th><?= extraAideHeads(' rowspan="2"', $rows, null, null, $sy) ?><?= transportHead(' rowspan="2"') ?><th rowspan="2">الراتب</th><th rowspan="2">توقيع</th>
            </tr>
            <tr><th>حضانة</th><th>ابتدائي</th><th>متوسط</th><th>ثانوي</th></tr>
        </thead>
        <tbody>
        <?php $ttG = ['base'=>0,'base_u'=>0.0,'ex'=>0,'ex_u'=>0.0,'ai'=>0,'ai_u'=>0.0,'tr'=>0,'tr_u'=>0.0,'sal'=>0,'sal_u'=>0.0];
        foreach ($rows as $i=>$r):
            $nv = $r['niveau_scolaire'] ?? '';
            $sal = ofLatestSalary($db, $r['id']);
            $rsal = 0;
            if ($sal) {
                // الملاك: راتب السلسلة؛ المتعاقد (بالدولار): الصافي الفعلي
                $rsal = (int)$sal['base_plus_echelon_lbp'];
                if ($rsal <= 0) $rsal = (int)$sal['net_salary_lbp'];
            }
            if ($rsal <= 0) $rsal = (int)scaleSalaryLBP($r['current_grade']);
            // مجاميع أسفل الجدول (المكوّنات بالليرة + دولار مجموع صفّاً صفّاً بسعر شهر كل صف)
            $ttRate = $sal ? rowRate($sal) : getExchangeRate();
            $ttG['base'] += $sal ? (int)$sal['base_salary_lbp'] : 0; $ttG['base_u'] += 0; // 📄 الأساس بالليرة فقط كما بالبطاقة
            $ttG['ex']   += $sal ? extraWageLbp($sal) : 0;  $ttG['ex_u'] += $sal ? extraWageUsd($sal) : 0;
            $ttG['ai']   += $sal ? aideCompLbp($sal) : 0;   $ttG['ai_u'] += $sal ? lbpToUsd(aideCompLbp($sal), $ttRate) : 0;
            $ttG['tr']   += $sal ? (int)$sal['transport_lbp'] : 0; $ttG['tr_u'] += $sal ? lbpToUsd((int)$sal['transport_lbp'], $ttRate) : 0;
            $ttG['sal']  += $rsal; $ttG['sal_u'] += $sal ? lawUsdRow($sal, 'bpe', $rsal) : 0;
        ?>
            <tr>
                <td><?= $i+1 ?></td>
                <?php /* 👨 (2026-10-08 «بلوائح صندوق التعويضات بدنا نحطّ اسم الأستاذ كامل مع اسم الأب»): الاسم الثلاثي */ ?>
                <td style="text-align:right"><?= e(empFullNameAr($r)) ?></td>
                <td><?= e(diplomaLabel($r['diploma'],'ar')) ?></td>
                <td><?= formatDate(shownHireDate($r)) ?></td>
                <td><?php // الفئة: معلّم للابتدائي/الحضانة، مدرّس للمتوسط/الثانوي
                    $isMod = (strpos($nv,'secondaire')!==false || strpos($nv,'intermediaire')!==false);
                    echo $isMod ? 'مدرّس' : ((strpos($nv,'primaire')!==false || strpos($nv,'maternelle')!==false) ? 'معلّم' : 'مدرّس'); ?></td>
                <td><?= strpos($nv,'maternelle')!==false?$X:'' ?></td>
                <td><?= strpos($nv,'primaire')!==false?$X:'' ?></td>
                <td><?= strpos($nv,'intermediaire')!==false?$X:'' ?></td>
                <td><?= strpos($nv,'secondaire')!==false?$X:'' ?></td>
                <td><?= e($r['subjects_taught']) ?></td>
                <td><?= rtrim(rtrim((string)$r['hours_per_week'],'0'),'.') ?></td>
                <td><?= $r['tax_subject']?$X:'' ?></td>
                <td class="num"><?= moneyLaw($sal ? (int)$sal['base_salary_lbp'] : 0, ['withCur'=>false]) ?></td>
                <?php if (salaryCompHas('extra')): ?><td class="num"><?= ($sal ? extraWageMoney($sal, ['withCur'=>false]) : money(0, $ttRate, ['withCur'=>false])) ?></td><?php endif; ?>
                <?php if (salaryCompHas('aide')): ?><td class="num"><?= money($sal ? aideCompLbp($sal) : 0, $ttRate, ['withCur'=>false]) ?></td><?php endif; ?>
                <?= transportTd(money($sal ? (int)$sal['transport_lbp'] : 0, $ttRate, ['withCur'=>false])) ?>
                <td class="num"><?= moneyLaw($rsal, ['withCur'=>false], $sal ?: null, 'bpe') ?></td>
                <td>&nbsp;</td>
            </tr>
        <?php endforeach; ?>
        <?php if(!$rows): ?><tr><td colspan="<?= 15 + compColsCount() ?>" class="text-center">لا يوجد أفراد بهذه الفئة لهذه السنة</td></tr><?php endif; ?>
        </tbody>
        <?php if ($rows): ?><tfoot><tr class="total-row">
            <td colspan="12" style="text-align:right">المجموع — العدد: <?= count($rows) ?></td>
            <td class="num"><?= dualLaw($ttG['base'],$ttG['base_u'],false) ?></td>
            <?= extraAideTotalCells($ttG['ex'],$ttG['ex_u'],$ttG['ai'],$ttG['ai_u']) ?>
            <?= transportTotalCell($ttG['tr'],$ttG['tr_u']) ?>
            <td class="num"><strong><?= dualLaw($ttG['sal'],$ttG['sal_u'],false) ?></strong></td>
            <td></td>
        </tr></tfoot><?php endif; ?>
    </table>
    <div style="margin-top:10px;font-weight:700">العدد الإجمالي: <?= count($rows) ?></div>
    <div class="sign-row"><?= signatureBox('توقيع المدير وخاتم المدرسة', $school['ville'] ?? '', formatDate(date('Y-m-d'))) ?></div>
</div>

<?php elseif ($form === 'eoc_staff'):
    // بيان عام — صندوق التعويضات (ملاك / متعاقدين) — طبق نموذج صندوق التعويضات الرسمي
    $cat = ($_GET['cat'] ?? 'titulaire') === 'contractuel' ? 'contractuel' : 'titulaire';
    $isMlk = ($cat === 'titulaire');
    $typeSql = empTypeAtSql('') . " IN ('enseignant_titulaire','enseignant_contractuel')";   // ⚖️ 27/11/2026: الفئة من المصدر الواحد empFundKind() بعد الجلب — ملاك بلغ 64 يطلع ببيان المتعاقدين لا الملاك
    $catTitle = $isMlk ? 'الداخلين في الملاك' : 'المتعاقدين';
    [$yf, $yp] = yearEmploymentFilter(activeSchoolYear());
    $q = $db->prepare("SELECT * FROM employees WHERE is_deleted=0 AND " . schoolScopeWhere('school_id') . " AND $typeSql" . $yf . $ofEmpFilterPlain . "
                       ORDER BY REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(COALESCE(NULLIF(first_name_ar,''),first_name_fr),'أ','ا'),'إ','ا'),'آ','ا'),'ى','ي'),'ة','ه'), REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(COALESCE(NULLIF(last_name_ar,''),last_name_fr),'أ','ا'),'إ','ا'),'آ','ا'),'ى','ي'),'ة','ه'), id");
    $q->execute($yp);
    $rows = $q->fetchAll();
    $sy = (activeSchoolYear()==='all') ? $schoolYear : activeSchoolYear();
    $rows = array_values(array_filter($rows, fn($r) => (empFundKind($r, $sy) === 'staff') === $isMlk));
    $X = '<span style="font-weight:700">X</span>';
    $nCols = 17 + compColsCount();   // 🗑️ (2026-10-15 «لا شي») عمود «تعاقد رسمي» للمتعاقدين انشال بطلبه // الأعمدة الثابتة + أعمدة المكوّنات الظاهرة (تتبع «الراتب يشمل»)
?>
    <form method="get" class="card no-print">
        <input type="hidden" name="form" value="eoc_staff">
        <div class="card-body form-row cols-2">
            <div class="form-group mb-0"><label class="form-label">Catégorie / الفئة</label>
                <select name="cat" class="form-select" onchange="this.form.submit()">
                    <option value="titulaire" <?=$cat==='titulaire'?'selected':''?>>Titulaires / الداخلون في الملاك</option>
                    <option value="contractuel" <?=$cat==='contractuel'?'selected':''?>>Contractuels / المتعاقدون</option>
                </select></div>
            <div class="form-group mb-0"><label class="form-label">&nbsp;</label><button class="btn btn-primary"><i class="fas fa-eye"></i> Afficher / عرض</button></div>
        </div>
    </form>
<div class="official-doc rtl land-report" id="ppExportArea" style="max-width:100%">
    <div style="display:flex;justify-content:space-between;align-items:flex-start;font-size:12pt;margin-bottom:6px">
        <div style="font-weight:700;line-height:1.6">صندوق التعويضات<br><span style="font-weight:400">لأفراد الهيئة التعليمية في المدارس الخاصة</span></div>
        <div style="text-align:left">
            <div style="font-weight:700"><?= e($school['name_ar'] ?? '') ?></div>
            <div><?= e($school['address'] ?? '') ?><?= !empty($school['phone'])?' — هاتف: '.e($school['phone']):'' ?></div>
            <div>الرقم المالي: <?= e($school['finance_number'] ?? '') ?></div>
        </div>
    </div>
    <div class="doc-title" style="margin:6px 0">بيان عام بمعلومات عن جميع أفراد الهيئة التعليمية <?= e($catTitle) ?></div>
    <div class="doc-year">عن السنة المدرسية <?= e($sy) ?></div><?= rateSubtitle(null, null, true) ?>
    <div class="doc-subtitle">الرواتب بعد التدرّج كما في 1/10/<?= (int)schoolYearToYears($sy)[0] ?> (البيان يُقدَّم قبل 31/12)</div><?php /* 🏦📅 (2026-10-18) */ ?>
    <table class="doc-table">
        <thead>
            <tr>
                <th rowspan="2">#</th><th rowspan="2">الرقم المالي</th>
                <th rowspan="2">الاسم والشهرة وفقاً لبطاقة الهوية</th>
                <th rowspan="2">أعلى شهادة عند دخوله الملاك</th>
                <th rowspan="2">تاريخ دخوله الخدمة في المدرسة</th>
                <th colspan="4">الفئة</th>
                <th colspan="4">المرحلة</th>
                <th rowspan="2">عدد ساعات التعليم</th>
                <th rowspan="2">أساس الراتب بعد التدرّج<br><small style="font-weight:400">1/10</small></th>
                <?= extraAideHeads(' rowspan="2"', $rows, null, null, $sy) ?><?= transportHead(' rowspan="2"') ?>
                <th rowspan="2" style="background:#4338ca">الراتب المركّب<br><small style="font-weight:400"><?= e(salaryCompLabel()) ?></small><?= rateHead('mkt', $month, $year) ?></th>
                <th rowspan="2">التوقيع</th>
            </tr>
            <tr>
                <th>حاضنة</th><th>معلم</th><th>مدرس</th><th>أستاذ ثانوي</th>
                <th>ح</th><th>أ</th><th>م</th><th>ث</th>
            </tr>
        </thead>
        <tbody>
        <?php $esG = ['base'=>0,'ex'=>0,'ex_u'=>0.0,'ai'=>0,'ai_u'=>0.0,'tr'=>0,'tr_u'=>0.0,'comp'=>0,'comp_u'=>0.0,'contract'=>0];
        foreach ($rows as $i=>$r):
            $nv = $r['niveau_scolaire'] ?? '';
            $hasMat = strpos($nv,'maternelle')!==false; $hasPrim = strpos($nv,'primaire')!==false;
            $hasInt = strpos($nv,'intermediaire')!==false; $hasSec = strpos($nv,'secondaire')!==false;
            // الفئة (رتبة واحدة): حاضنة/معلم(ابتدائي)/مدرس(متوسط)/أستاذ ثانوي
            $catCol = $hasSec ? 'sec' : ($hasInt ? 'int' : ($hasPrim ? 'prim' : ($hasMat ? 'mat' : 'int')));
            $sal = ofOctoberSalary($db, $r['id'], $sy);   // 🏦📅 راتب 1/10 من السنة المعروضة (لا آخر شهر محسوب) — البيان يُقدَّم قبل 31/12
            $rsal = $sal ? (int)$sal['base_plus_echelon_lbp'] : 0;
            if ($rsal <= 0 && $sal) $rsal = (int)$sal['net_salary_lbp'];
            if ($rsal <= 0) $rsal = (int)scaleSalaryLBP($r['current_grade']);
            $contract = (int)($r['contract_salary_lbp'] ?? 0);
            // مجاميع أسفل الجدول — «أساس الراتب» = الأساس بعد التدرّج (base_plus_echelon) كما يطلبه الصندوق
            $esRate = $sal ? rowRate($sal) : null;
            $esG['base'] += $sal ? (int)$sal['base_plus_echelon_lbp'] : $rsal;
            $esG['ex']   += $sal ? extraWageLbp($sal) : 0;  $esG['ex_u'] += $sal ? extraWageUsd($sal) : 0;
            $esG['ai']   += $sal ? aideCompLbp($sal) : 0;   $esG['ai_u'] += $sal ? lbpToUsd(aideCompLbp($sal), $esRate) : 0;
            $esG['tr']   += $sal ? (int)$sal['transport_lbp'] : 0; $esG['tr_u'] += $sal ? lbpToUsd((int)$sal['transport_lbp'], $esRate) : 0;
            $esG['comp'] += $sal ? composedSalaryLbp($sal) : $rsal;
            $esG['comp_u'] += $sal ? composedSalaryUsd($sal) : 0;
            $esG['contract'] += $contract;
        ?>
            <tr>
                <td><?= $i+1 ?></td>
                <?php /* بيان صندوق التعويضات: «الرقم المالي» للملاك = رقمه لدى الصندوق (بيانه الرسمي 2025-02-10)
                         لا رقم وزارة المالية؛ المتعاقد ليس منتسباً للصندوق فيبقى رقم المالية */ ?>
                <td><?= e(trim((string)($r['caisse_number'] ?? ''))) /* ⚖️ 27/11/2026 (المدير: «رقم المالية بس لضريبة الدخل، ورقم الصندوق ما إلو علاقة» ⇒ «نعم» فضِّ الخانة): بورقة الصندوق لا يُكتب إلّا رقمه عند الصندوق؛ مَن لا رقم له عند الصندوق تبقى خانته فارغة (لا رقم وزارة المالية). */ ?></td>
                <?php /* 👨 (2026-10-08 «بلوائح صندوق التعويضات بدنا نحطّ اسم الأستاذ كامل مع اسم الأب»): الاسم الثلاثي */ ?>
                <td style="text-align:right"><?= e(empFullNameAr($r)) ?></td>
                <td><?= e(diplomaLabel($r['diploma'],'ar')) ?></td>
                <td><?= formatDate(shownHireDate($r)) ?></td><?php /* 📅 (2026-10-18 «تاريخ الدخول هوي تاريخ الدخول في المدرسة مش تاريخ الملاك») للملاك والمتعاقدين سواء */ ?>
                <td><?= $catCol==='mat'?$X:'' ?></td>
                <td><?= $catCol==='prim'?$X:'' ?></td>
                <td><?= $catCol==='int'?$X:'' ?></td>
                <td><?= $catCol==='sec'?$X:'' ?></td>
                <td><?= $hasMat?$X:'' ?></td>
                <td><?= $hasPrim?$X:'' ?></td>
                <td><?= $hasInt?$X:'' ?></td>
                <td><?= $hasSec?$X:'' ?></td>
                <td><?= rtrim(rtrim((string)$r['hours_per_week'],'0'),'.') ?></td>
                <td class="num"><?= formatLBP($sal ? (int)$sal['base_plus_echelon_lbp'] : $rsal,false) ?></td><?php /* الأساس بعد التدرّج (1/10) */ ?>
                <?php if (salaryCompHas('extra')): ?><td class="num"><?= ($sal ? extraWageMoney($sal, ['withCur'=>false]) : money(0, null, ['withCur'=>false])) ?></td><?php endif; ?>
                <?php if (salaryCompHas('aide')): ?><td class="num"><?= money($sal ? aideCompLbp($sal) : 0, $sal ? rowRate($sal) : null, ['withCur'=>false]) ?></td><?php endif; ?>
                <?= transportTd(money($sal ? (int)$sal['transport_lbp'] : 0, $sal ? rowRate($sal) : null, ['withCur'=>false])) ?>
                <td class="num" style="background:#eef2ff"><strong><?= $sal ? dualFromUsd(composedSalaryLbp($sal), composedSalaryUsd($sal), false) : formatLBP($rsal,false) ?></strong></td>
                <td>&nbsp;</td>
            </tr>
        <?php endforeach; ?>
        <?php if(!$rows): ?><tr><td colspan="<?= $nCols ?>" class="text-center">لا يوجد أفراد بهذه الفئة لهذه السنة</td></tr><?php endif; ?>
        </tbody>
        <?php if ($rows): ?><tfoot><tr class="total-row">
            <td colspan="14" style="text-align:right">المجموع — العدد: <?= count($rows) ?></td>
            <td class="num"><?= formatLBP($esG['base'],false) ?></td>
            <?= extraAideTotalCells($esG['ex'],$esG['ex_u'],$esG['ai'],$esG['ai_u']) ?>
            <?= transportTotalCell($esG['tr'],$esG['tr_u']) ?>
            <td class="num" style="background:#eef2ff"><strong><?= dualFromUsd($esG['comp'],$esG['comp_u'],false) ?></strong></td>
            <td></td>
        </tr></tfoot><?php endif; ?>
    </table>
    <div style="margin-top:10px;font-weight:700">العدد الإجمالي: <?= count($rows) ?></div>
    <div class="sign-row"><?= signatureBox('توقيع المدير وخاتم المدرسة', $school['ville'] ?? '', formatDate(date('Y-m-d'))) ?></div>
</div>

<?php elseif ($form === 'eoc_card'):
    $sal = ofLatestSalary($db, $emp['id']);
    $base = $sal ? $sal['base_plus_echelon_lbp'] : (int)scaleSalaryLBP($emp['current_grade']);
    $eoc = $sal ? $sal['caisse_amount_lbp'] : 0;
    $eocGradeCard = $sal ? (int)($sal['eoc_grade_lbp'] ?? 0) : 0;
?>
<div class="official-doc rtl" id="ppExportArea">
    <?= schoolLetterhead($school) ?>
    <div class="doc-title">بطاقة ملاك — صندوق التعويضات لأساتذة التعليم الخاص</div><?= rateSubtitle(null, null, true, null, false) ?>
    <div class="info-grid">
        <div><span class="k">الاسم والشهرة:</span> <?= fillVal(empFullNameAr($emp)) ?></div>
        <div><span class="k">اسم الأب:</span> <?= fillVal($emp['father_name_ar']) ?></div>
        <div><span class="k">المدرسة:</span> <?= fillVal($school['name_ar']) ?></div>
        <div><span class="k">رقم الملاك:</span> <?= fillVal($emp['caisse_number']) ?></div>
        <div><span class="k">أعلى شهادة:</span> <?= fillVal(diplomaLabel($emp['diploma'],'ar')) ?></div>
        <div><span class="k">تاريخ الدخول في الملاك:</span> <?= fillVal(formatDate(shownTitularizationDate($emp))) ?></div>
        <div><span class="k">الدرجة الحالية:</span> <?= fillVal(rtrim(rtrim((string)$emp['current_grade'],'0'),'.')) ?></div>
        <div><span class="k">عدد ساعات التعليم:</span> <?= fillVal(rtrim(rtrim((string)$emp['hours_per_week'],'0'),'.')) ?></div>
        <div><span class="k">الراتب الأساسي (سلسلة):</span> <strong><?= money($sal ? (int)$sal['base_plus_echelon_lbp'] : (int)$base, $sal ? rowRate($sal) : null) ?></strong></div>
        <?php if (salaryCompHas('extra')): ?><div><span class="k">الأجر الإضافي:</span> <strong><?= ($sal ? extraWageMoney($sal) : money(0)) ?></strong></div><?php endif; ?>
        <?php if (salaryCompHas('aide')): ?><div><span class="k">مكافأة ومساعدة:</span> <strong><?= money($sal ? aideCompLbp($sal) : 0, $sal ? rowRate($sal) : null) ?></strong></div><?php endif; ?>
        <div style="background:#eef2ff;padding:4px 8px;border-radius:6px"><span class="k">الراتب المركّب (<?= e(salaryCompLabel()) ?>):</span> <strong><?= $sal ? dualFromUsd(composedSalaryLbp($sal), composedSalaryUsd($sal)) : formatLBP($base) ?></strong></div>
        <div><span class="k">اشتراك الصندوق (٦٪):</span> <strong><?= formatLBP($eoc) ?></strong></div>
        <?php if ($eocGradeCard > 0): ?><div><span class="k">درجة / نصف راتب (آخر حسم):</span> <strong><?= formatLBP($eocGradeCard) ?></strong></div><?php endif; ?>
    </div>
    <div class="sign-row"><?= signatureBox('توقيع المدير وخاتم المدرسة', $school['ville'] ?? '', formatDate(date('Y-m-d'))) ?></div>
</div>

<?php elseif ($form === 'eoc_quarterly'):
    // المحسومات الفصلية — صندوق التعويضات: مطابق للنموذج الرسمي (بيان بالمحسومات المقتطعة ومساهمة
    // المدرسة عن أفراد الهيئة التعليمية الداخلين في الملاك) — بطلب المستخدم 2026-07-29 (صورة النموذج الورقي)
    // تركيب ذاتي: عمود «رقم المدرسة لدى صندوق التعويضات» في جدول المدارس
    try { $db->query("SELECT caisse_number FROM schools LIMIT 1"); }
    catch (Exception $e) { try { $db->exec("ALTER TABLE schools ADD COLUMN caisse_number VARCHAR(50) NULL COMMENT 'رقم المدرسة لدى صندوق التعويضات'"); } catch (Exception $e2) {} }
    // 🔴 أُزيلت التعبئة الذاتية بالاسم (2026-07-30): كان `LIKE '%مكسيموس%'` يطابق أيضاً
    // «مركز البطريرك مكسيموس الخامس حكيم» (٣ مؤسسات) فكتب رقم صندوق المدرسة 75210 عندها،
    // فكان بيانها الفصلي يُطبَع برقم مؤسسة أخرى تحت توقيع المدير وخَتمه.
    // الرقم يُدخَل يدوياً من صفحة المدارس لكل مدرسة، والإصلاح الذاتي في healCaisseNumbers().
    // 🏛️ (2026-11-16 قراره «صندوق التعويضات على السنة المدرسية: ت1–ك1 = الفصل الأول؛ المالية والضمان على السنة الميلادية» + «صحّح متل الموقع»):
    //    أسماء الفصول هنا بترتيب السنة المدرسية كموقع الصندوق (202701 = الفصل الأول). المفتاح ?quarter يبقى ميلادياً (4 = ت1–ك1) فلا تتغيّر الروابط ولا الرزنامة.
    $qNames = [4=>'الفصل الأول (تشرين الأول - تشرين الثاني - كانون الأول)', 1=>'الفصل الثاني (كانون الثاني - شباط - آذار)',
               2=>'الفصل الثالث (نيسان - أيار - حزيران)', 3=>'الفصل الرابع (تموز - آب - أيلول)'];
    $qShort = [4=>'الفصل الأول', 1=>'الفصل الثاني', 2=>'الفصل الثالث', 3=>'الفصل الرابع'];
    $quarter = max(1, min(4, (int)($_GET['quarter'] ?? ceil($month/3))));
    [$qy1, $qy2] = schoolYearToYears($schoolYear);
    $qm = [1=>[1,2,3], 2=>[4,5,6], 3=>[7,8,9], 4=>[10,11,12]][$quarter];
    $qYear = ($quarter === 4) ? $qy1 : $qy2;       // الفصل الرابع (ت١/ت٢/ك١) بالسنة الأولى
    $ph = implode(',', array_fill(0, 3, '?'));
    // تفصيل لكل أستاذ ملاك: الراتب السابق (أساس قبل التدرّج) والحالي (بعد التدرّج) + المحسوم الفصلي لصندوق التعويضات
    $q = $db->prepare("SELECT e.id, e.school_id, e.caisse_number, e.titularization_date,
            e.first_name_ar, e.last_name_ar, e.first_name_fr, e.last_name_fr, e.father_name_ar, e.father_name_fr,
            MAX(ms.base_salary_lbp) prevSal, MAX(ms.base_plus_echelon_lbp) currSal,
            MAX(ms.extra_lbp + ms.prime_fixe_lbp) extraM,
            COUNT(DISTINCT ms.month) months, MAX(ms.caisse_amount_lbp) monthlyCaisse,
            SUM(ms.caisse_amount_lbp) qCaisse, SUM(ms.eoc_grade_lbp) gradeHalf
        FROM employees e JOIN monthly_salaries ms ON ms.employee_id = e.id
        WHERE " . empTypeAtSql('e.') . "='enseignant_titulaire' AND e.is_deleted=0" . $ofYearFilter . "
              AND ms.year=? AND ms.month IN ($ph) AND (ms.base_plus_echelon_lbp > 0 OR ms.net_salary_lbp > 0 OR ms.total_due_lbp > 0) AND " . schoolScopeWhere('e.school_id') . "
        GROUP BY e.id
        ORDER BY e.school_id, REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(COALESCE(NULLIF(e.first_name_ar,''),e.first_name_fr),'أ','ا'),'إ','ا'),'آ','ا'),'ى','ي'),'ة','ه'), REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(COALESCE(NULLIF(e.last_name_ar,''),e.last_name_fr),'أ','ا'),'إ','ا'),'آ','ا'),'ى','ي'),'ة','ه'), e.id");
    $q->execute(array_merge($ofYearParams, [$qYear], $qm));
    $rows = $q->fetchAll();
    // ⚖️ 27/11/2026 (المصدر الواحد): مَن ليس خاضعاً للصندوق بأيّ شهر من الفصل (ملاك بلغ 64 / ترك الصندوق) لا يظهر بالبيان الفصلي — كبوّابة الصندوق (eocFinancialRows).
    if ($rows) { $eocE = []; foreach ($db->query("SELECT * FROM employees WHERE id IN (" . implode(',', array_map(fn($r) => (int)$r['id'], $rows)) . ")")->fetchAll() as $x) $eocE[(int)$x['id']] = $x;
        $rows = array_values(array_filter($rows, function ($r) use ($eocE, $qYear, $qm) { $e = $eocE[(int)$r['id']] ?? null; if (!$e) return true; foreach ($qm as $m_) if (monthSubjectTo($e, 'eoc', (int)$qYear, (int)$m_)) return true; return false; })); }
    // 🤝 (2026-11-16) «الراتب السابق» = قبل الدرجة — قاعدة البيان المالي بصفحة موقع الصندوق نفسها (eocFinancialRows)، لا MAX على أشهر الفصل
    //    (كان يأخذ أساس تشرين الثاني بعد أن صارت الدرجة داخله فيطلع السابق = الحالي: الين منصور 3,560,000 بدل 3,445,000).
    $eocPrevMap = [];
    try {
        require_once __DIR__ . '/../includes/eoc_portal.php';
        foreach (eocFinancialRows($db, activeSchoolIds(), eocCodeOfMonth((int)$qYear, (int)$qm[0]), eocDefaults('financial')) as $fr) if (!empty($fr['emp_id'])) $eocPrevMap[(int)$fr['emp_id']] = (int)round((float)($fr['auto']['previous_salary'] ?? 0));
    } catch (Throwable $e) { $eocPrevMap = []; }
    foreach ($rows as &$rPrev) { $pv = $eocPrevMap[(int)$rPrev['id']] ?? 0; if ($pv > 0 && $pv <= (int)$rPrev['currSal']) $rPrev['prevSal'] = $pv; }
    unset($rPrev);
    $multiS = (count(activeSchoolIds()) !== 1);
    $qMonthsLabel = implode(' - ', array_map(fn($m)=>monthName($m,'ar'), $qm));
    // نصف الراتب مقابل «مختلف/درجة»: إذا وقع تاريخ دخول الملاك ضمن هذا الفصل → المبلغ نصف راتب، وإلا فهو قسط درجة/زيادة
    $isTitInQuarter = function ($r) use ($qYear, $qm) {
        $td = $r['titularization_date'] ?? null;
        if (!$td || $td === '0000-00-00') return false;
        return ((int)date('Y', strtotime($td)) === $qYear) && in_array((int)date('n', strtotime($td)), $qm, true);
    };
    // عمود «الأجر الإضافي» يتبع زرّ «الراتب يشمل» (طلب المستخدم p1) — المحسومات نفسها تبقى المخزّنة القانونية
    $allSpan = ($multiS ? 12 : 11) + (salaryCompHas('extra') ? 1 : 0);
?>
    <form method="get" class="card no-print">
        <input type="hidden" name="form" value="eoc_quarterly"><?php if ($ofSchoolPicked): ?><input type="hidden" name="school_id" value="<?= (int)$school['id'] ?>"><?php endif; ?>
        <div class="card-body form-row cols-3">
            <div class="form-group mb-0"><label class="form-label">Trimestre / الفصل</label>
                <select name="quarter" class="form-select" onchange="this.form.submit()"><?php foreach ($qNames as $qn=>$ql): ?><option value="<?=$qn?>" <?=$qn===$quarter?'selected':''?>><?= e($ql) ?></option><?php endforeach; ?></select></div>
            <div class="form-group mb-0"><label class="form-label">&nbsp;</label><button class="btn btn-primary w-100"><i class="fas fa-search"></i> Afficher / عرض</button></div>
        </div>
    </form>
<div class="official-doc rtl land-report" id="ppExportArea" style="max-width:100%">
    <?php /* ترويسة النموذج الرسمي: صندوق التعويضات يميناً، عنوان البيان ورقم الهاتف يساراً */ ?>
    <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:14px;margin-bottom:4px">
        <div style="font-weight:700;line-height:1.7;font-size:12pt">صندوق التعويضات<br>
            <span style="font-weight:600">لأفراد الهيئة التعليمية في المدارس الخاصة</span><br>
            <span style="font-weight:400">في مدرسة: <?= e($school['name_ar'] ?? '') ?><?= !empty($school['ville']) ? ' - ' . e($school['ville']) : '' ?> / غير مجاني</span>
        </div>
        <div style="text-align:left;line-height:1.7;font-size:12pt">
            <strong>بيان بالمحسومات المقتطعة ومساهمة المدرسة<br>عن أفراد الهيئة التعليمية الداخلين في الملاك</strong><br>
            رقم الهاتف: <?= ($school['phone'] ?? '') !== '' ? '<bdi dir="ltr">' . e($school['phone']) . '</bdi>' : '<span style="display:inline-block;min-width:90px;border-bottom:1px dotted #475569">&nbsp;</span>' ?>
        </div>
    </div>
    <div style="display:flex;justify-content:space-between;font-size:12pt;margin-bottom:2px">
        <div>رقم المدرسة: <strong><?= e($school['caisse_number'] ?? '') ?: '<span style="display:inline-block;min-width:80px;border-bottom:1px dotted #475569">&nbsp;</span>' ?></strong>
             &nbsp;&nbsp; من السنة المدرسية <strong><bdi dir="ltr"><?= e($schoolYear) ?></bdi></strong></div>
        <div>صفحة 1 من 1</div>
    </div>
    <div style="font-size:12pt;margin-bottom:6px">عن الفصل: <strong><?= e($qShort[$quarter]) ?></strong> (<?= e($qMonthsLabel) ?>)</div>
    <table class="doc-table">
        <thead><tr>
            <?php if ($multiS): ?><th>المدرسة</th><?php endif; ?>
            <th>الرقم المالي</th><th>الاسم والشهرة</th><th>اسم الأب</th>
            <th>الراتب السابق</th><th>الراتب الحالي</th>
            <?php if (salaryCompHas('extra')): ?><th>الأجر الاضافي<?= extraPctHead(null, null, null, $schoolYear) ?></th><?php endif; ?>
            <th>محسومات شهرية</th><th>محسومات فصلية</th>
            <th>نصف راتب</th><th>درجة / مختلف</th><th>المبلغ الإضافي</th><th>ملاحظات</th>
        </tr></thead>
        <tbody>
        <?php $totPrev=0;$totCur=0;$totM=0;$totQ=0;$totHalf=0;$totMisc=0;$totEx=0; foreach ($rows as $i=>$r):
            $mc=(int)$r['monthlyCaisse']; $qc=(int)$r['qCaisse']; $gh=(int)$r['gradeHalf']; $exM=(int)$r['extraM'];
            $half = ($gh > 0 && $isTitInQuarter($r)) ? $gh : 0;   // دخل الملاك بهذا الفصل → نصف راتب
            $misc = $gh - $half;                                   // وإلا → قسط درجة/زيادة (مختلف)
            $totPrev+=(int)$r['prevSal']; $totCur+=(int)$r['currSal']; $totM+=$mc; $totQ+=$qc; $totHalf+=$half; $totMisc+=$misc; $totEx+=$exM; ?>
            <tr>
                <?php if ($multiS): ?><td><small><?= e(schoolNameById($r['school_id'],'ar')) ?></small></td><?php endif; ?>
                <td><?= e($r['caisse_number']) ?></td>
                <td style="text-align:right"><?= e(empFullNameAr($r)) ?></td>
                <td><?= e(trim((string)$r['father_name_ar']) ?: (string)$r['father_name_fr']) ?></td>
                <td class="num"><?= formatLBP($r['prevSal'],false) ?></td>
                <td class="num"><?= formatLBP($r['currSal'],false) ?></td>
                <?php if (salaryCompHas('extra')): ?><td class="num"><?= $exM>0?formatLBP($exM,false):'0' ?></td><?php endif; ?>
                <td class="num"><?= formatLBP($mc,false) ?></td>
                <td class="num"><strong><?= formatLBP($qc,false) ?></strong></td>
                <td class="num"><?= $half>0?formatLBP($half,false):'0' ?></td>
                <td class="num"><?= $misc>0?formatLBP($misc,false):'0' ?></td>
                <td class="num"><?= ($half+$misc)>0?formatLBP($half+$misc,false):'0' ?></td>
                <td>&nbsp;</td>
            </tr>
        <?php endforeach; ?>
        <?php if(!$rows): ?><tr><td colspan="<?= $allSpan ?>" class="text-center">لا يوجد أساتذة ملاك بهذا الفصل</td></tr><?php endif; ?>
        </tbody>
        <tfoot><tr class="total-row">
            <td colspan="<?= $multiS ? 4 : 3 ?>">المجموع</td>
            <td class="num"><strong><?= formatLBP($totPrev,false) ?></strong></td>
            <td class="num"><strong><?= formatLBP($totCur,false) ?></strong></td>
            <?php if (salaryCompHas('extra')): ?><td class="num"><strong><?= formatLBP($totEx,false) ?></strong></td><?php endif; ?>
            <td class="num"><strong><?= formatLBP($totM,false) ?></strong></td>
            <td class="num"><strong><?= formatLBP($totQ,false) ?></strong></td>
            <td class="num"><strong><?= formatLBP($totHalf,false) ?></strong></td>
            <td class="num"><strong><?= formatLBP($totMisc,false) ?></strong></td>
            <td class="num"><strong><?= formatLBP($totHalf+$totMisc,false) ?></strong></td>
            <td></td>
        </tr></tfoot>
    </table>

    <?php // خلاصة النموذج الرسمي: المحسومات المقتطعة + مساهمة المدرسة + المجموع العام + التفقيط + نص المادة 6
    $deducted = $totQ + $totHalf + $totMisc;   // المحسومات المقتطعة = الفصلية + نصف الراتب + المختلف
    $grand = $deducted + $totQ;                // + مساهمة المدرسة (توازي المحسومات الفصلية 6%)
    ?>
    <div style="display:flex;justify-content:space-between;gap:24px;margin-top:14px;font-size:12pt;line-height:2">
        <div style="flex:1">
            <div>عدد الأساتذة: <strong><?= count($rows) ?></strong></div>
            <div><strong>فقط <?= e(numToArabicWords($grand)) ?> ليرة لبنانية لا غير</strong></div>
            <div style="margin-top:8px;font-size:12pt">ملاحظة: نص المادة 6 من المرسوم الاشتراعي رقم 47 تاريخ 29/06/1983<br>
                تتكوّن المحسومات من:<br>
                1- نصف راتب الشهر الأول من خدمة الموظف .<br>
                2- ستة بالمئة من الراتب الشهري .<br>
                3- القسط الأول من كل زيادة تطرأ على الراتب .</div>
        </div>
        <div style="min-width:330px">
            <table style="border-collapse:collapse;width:100%;font-size:12pt">
                <tr><td style="padding:3px 8px">المحسومات المقتطعة</td>
                    <td class="num" style="padding:3px 8px;border-bottom:1px solid #333"><?= formatLBP($totQ,false) ?> + <?= formatLBP($totHalf+$totMisc,false) ?></td>
                    <td style="padding:3px 8px">=</td><td class="num" style="padding:3px 8px"><strong><?= formatLBP($deducted,false) ?></strong></td></tr>
                <tr><td style="padding:3px 8px">مساهمة المدرسة</td>
                    <td class="num" style="padding:3px 8px"><?= formatLBP($totQ,false) ?></td>
                    <td style="padding:3px 8px">=</td><td class="num" style="padding:3px 8px"><strong><?= formatLBP($totQ,false) ?></strong></td></tr>
                <tr><td style="padding:6px 8px;font-weight:700">المجموع العام:</td><td></td><td></td>
                    <td class="num" style="padding:6px 8px;border-top:2px solid #333"><strong><?= formatLBP($grand,false) ?></strong></td></tr>
            </table>
            <div style="margin-top:16px;line-height:2.2">
                نظّم وصدّق على مسؤوليتي بتاريخ <span style="display:inline-block;min-width:110px;border-bottom:1px dotted #475569">&nbsp;</span><br>
                توقيع المدير أو من يقوم مقامه<br><br>
                ختم المدرسة
            </div>
        </div>
    </div>
</div>
<?= filingsEocSection($db, $quarter, (string)$schoolYear) /* 🏛️ 17/12/2026: التصريح والوصل لصندوق التعويضات */ ?>

<?php elseif ($form === 'salary_all'):
    $stmt = $db->prepare("SELECT " . empTypeAtSql('e.') . " AS employee_type, e.first_name_ar, e.last_name_ar, e.father_name_ar, e.father_name_fr, e.first_name_fr, e.last_name_fr, e.social_status, e.spouse_works, e.payment_months_per_year, COALESCE(e.apply_family_deduction, 1) afd, COALESCE(e.grant_spouse_addition, 0) gsa, COALESCE(e.grant_children_addition, 0) gca, ms.*
                          FROM monthly_salaries ms JOIN employees e ON e.id=ms.employee_id
                          WHERE ms.month=? AND ms.year=? AND e.is_deleted=0 AND (ms.base_plus_echelon_lbp > 0 OR ms.net_salary_lbp > 0 OR ms.total_due_lbp > 0)" . $ofMonthFilter . $ofEmpFilter . " AND" . schoolScopeWhere('e.school_id') . "
                          ORDER BY FIELD(" . empTypeAtSql('e.') . ",'enseignant_titulaire','enseignant_contractuel','employe'), REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(COALESCE(NULLIF(e.first_name_ar,''),e.first_name_fr),'أ','ا'),'إ','ا'),'آ','ا'),'ى','ي'),'ة','ه'), REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(COALESCE(NULLIF(e.last_name_ar,''),e.last_name_fr),'أ','ا'),'إ','ا'),'آ','ا'),'ى','ي'),'ة','ه'), e.id");
    $stmt->execute(array_merge([$month, $year], $ofMonthParams));
    $rows = $stmt->fetchAll();
    $T = ['base'=>0,'ech'=>0,'bpe'=>0,'extra'=>0,'aide'=>0,'caisse'=>0,'fded'=>0,'txb'=>0,'tax'=>0,'cnss'=>0,'ded'=>0,'fam'=>0,'trans'=>0,'due'=>0,'net'=>0];
    // عمود «التنزيل العائلي» (قاعدة المستخدم 2026-08-06): حصّة الشهر (السنوي الساري ÷ 12)،
    // قبل «الخاضع للضريبة»، والخاضع المعروض = بعد حسم الحصّة. غير الخاضع للضريبة لا تنزيل له.
    // يتبع زرّ «تطبيق التنزيل العائلي» بملفه — المصدر الواحد familyDedMonthShare (report_helpers).
    $sfdOf = fn($r) => familyDedMonthShare($r, (int)$month, (int)$year);
?>
    <form method="get" class="card no-print">
        <input type="hidden" name="form" value="salary_all">
        <div class="card-body form-row cols-3">
            <div class="form-group mb-0"><label class="form-label">Mois / الشهر</label><select name="month" class="form-select"><?php for($m=1;$m<=12;$m++): ?><option value="<?=$m?>" <?=$m===$month?'selected':''?>><?=monthName($m,'ar')?></option><?php endfor; ?></select></div>
            <div class="form-group mb-0"><label class="form-label">Année / السنة</label><input type="number" name="year" class="form-control" value="<?= $year ?>"></div>
            <div class="form-group mb-0"><label class="form-label">&nbsp;</label><button class="btn btn-primary w-100"><i class="fas fa-search"></i> Afficher / عرض</button></div>
        </div>
    </form>
<?php
    // تسمية العملة المعروضة (تظهر تحت عنوان الكشف الرسمي)
    $curMode = displayCurrency();
    $curLbl = ($curMode === 'usd') ? 'العملة: دولار أميركي' : (($curMode === 'both') ? 'العملة: ليرة لبنانية + دولار أميركي' : 'العملة: ليرة لبنانية');
?>
<div class="official-doc <?= $ofDir ?> land-report" id="ppExportArea" style="max-width:100%" dir="<?= $ofDir ?>">
    <?= schoolLetterhead($school) ?>
    <div class="doc-title">كشف الرواتب والأجور الشهري — <?= monthName($month,'ar').' '.$year ?></div>
    <div class="doc-subtitle"><?= e($curLbl) ?></div><?= rateSubtitle($month, $year) ?>
    <table class="doc-table">
        <thead><tr>
            <th>#</th><th>الاسم</th><th>أساس الراتب</th><th>درجة عادية واستثنائية</th><th>الراتب بعد التدرّج<?= rateHead('law') ?></th>
            <?= extraAideHeads('', $rows, $month, $year) ?>
            <th style="background:#4338ca">الراتب المركّب<br><small style="font-weight:400"><?= e(salaryCompLabel()) ?></small><?= rateHead('mkt', $month, $year) ?></th>
            <th>صندوق التعويضات<?= contribHead('eoc_employee_rate', $month, $year) ?></th><th>درجة / نصف راتب<br><small style="font-weight:400">إلى صندوق التعويضات</small></th><th>التنزيل العائلي<br><small style="font-weight:400">حصّة الشهر</small></th><th>الراتب الخاضع للضريبة<br><small style="font-weight:400">بعد حسم التنزيل</small></th><th>ضريبة الدخل</th><th>الضمان الاجتماعي<?= contribHead('cnss_employee_rate', $month, $year) ?></th>
            <?php // 📐 (2026-09-19 p1) «عمود الصافي دغري بعد عمود المحسومات بكل البرنامج»: محسومات ← صافي ← عائلي ← نقل ← مجموع المدفوعات ?>
            <th>مجموع المحسومات</th><th>الصافي<?= rateHead('mkt', $month, $year) ?></th><th>تعويض عائلي</th><?= netFamHead('', 'الصافي + التعويض العائلي' . rateHead('mkt', $month, $year)) ?><?= transportHead('', 'تعويض نقل') ?><?= dueHead('', 'مجموع المدفوعات' . rateHead('mkt', $month, $year)) ?>
            <th>توقيع الموظف</th>
        </tr></thead>
        <tbody>
        <?php
        $zeroT = array_fill_keys(array_keys($T), 0);
        // ✍️ (2026-08-28، p1 تيا نخلة) توحيد العملتين: كل أعمدة المبالغ تعرض الدولار (تدوير لتحت)
        // حسب وضع العملة — لا أعمدة «مبقّعة» (بعضها بدولار وبعضها بلاه). المجاميع = جمع دولارات
        // الصفوف المدوّرة نفسها (قاعدة «الأرقام تركب»).
        foreach (['base_usd','ech_usd','bpe_usd','caisse_usd','eocg','eocg_usd','fded_usd','txb_usd','tax_usd','cnss_usd','ded_usd','fam_usd','due_usd','net_usd','extra_usd','aide_usd','trans_usd','composed','composed_usd'] as $uk) { $zeroT[$uk]=0.0; if(!isset($T[$uk])) $T[$uk]=0.0; }
        // صفّ مجاميع (فرعي لفئة أو إجمالي عام) بنفس ترتيب أعمدة الجدول
        $drawTotal = function($label, $a, $isGrand) {
            $bg = $isGrand ? '' : 'background:#e0e7ff;'; $cls = $isGrand ? 'total-row' : 'subtotal-row'; ?>
            <tr class="<?= $cls ?>" style="<?= $bg ?>font-weight:700"><td colspan="2" style="text-align:right"><?= e($label) ?></td>
                <td class="num"><?= dualLaw($a['base'],$a['base_usd'],false) ?></td><td class="num"><?= dualLaw($a['ech'],$a['ech_usd'],false) ?></td>
                <td class="num"><?= dualLaw($a['bpe'],$a['bpe_usd'],false) ?></td>
                <?= extraAideTotalCells($a['extra'],$a['extra_usd'],$a['aide'],$a['aide_usd']) ?>
                <td class="num" style="background:#eef2ff"><strong><?= dualFromUsd($a['composed'],$a['composed_usd'],false) ?></strong></td>
                <td class="num"><?= dualFromUsd($a['caisse'],$a['caisse_usd'],false) ?></td>
                <td class="num"><?= dualFromUsd($a['eocg'],$a['eocg_usd'],false) ?></td>
                <td class="num"><?= dualFromUsd($a['fded'],$a['fded_usd'],false) ?></td>
                <td class="num"><?= dualFromUsd($a['txb'],$a['txb_usd'],false) ?></td><td class="num"><?= dualFromUsd($a['tax'],$a['tax_usd'],false) ?></td>
                <td class="num"><?= dualFromUsd($a['cnss'],$a['cnss_usd'],false) ?></td><td class="num"><?= dualFromUsd($a['ded'],$a['ded_usd'],false) ?></td>
                <td class="num"><strong><?= dualFromUsd($a['net'],$a['net_usd'],false) ?></strong></td>
                <td class="num"><?= dualFromUsd($a['fam'],$a['fam_usd'],false) ?></td><?= netFamTotalCell($a['net'] + $a['fam'], $a['net_usd'] + $a['fam_usd']) ?><?= transportTotalCell($a['trans'],$a['trans_usd']) ?>
                <?= dueTotalCell($a['due'], $a['due_usd']) ?>
                <td></td>
            </tr>
        <?php };
        $nn=0; $curCat=null; $sub=$zeroT;
        foreach ($rows as $r):
            $cat = $r['employee_type'];
            if ($cat !== $curCat):
                if ($curCat !== null) $drawTotal('مجموع '.empCategoryTitle($curCat), $sub, false);
                $sub = $zeroT; $curCat = $cat;
                ?><tr class="cat-row"><td colspan="<?= 16 + compColsCount() + dueColsCount() + netFamColsCount() ?>" style="text-align:right;font-weight:700;background:#dbeafe"><?= e(empCategoryTitle($cat)) ?></td></tr><?php
            endif;
            $rRate = rowRate($r);
            // التنزيل المعروض بحدّ الراتب الخاضع (ما بيصير نيغاتيف — قاعدة المستخدم + دليل المالية ص55) — داخل familyDedMonthShare
            $sfd = $sfdOf($r);
            $add = ['base'=>$r['base_salary_lbp'],'ech'=>$r['echelon_value_lbp'],'bpe'=>$r['base_plus_echelon_lbp'],'extra'=>extraWageLbp($r),'aide'=>aideCompLbp($r),'caisse'=>$r['caisse_amount_lbp'],'eocg'=>(int)$r['eoc_grade_lbp'],'fded'=>$sfd,'txb'=>taxableAfterFamilyDed($r,$sfd),'tax'=>$r['income_tax_lbp'],'cnss'=>$r['cnss_amount_lbp'],'ded'=>$r['total_retenues_lbp'],'fam'=>$r['family_allowance_lbp'],'trans'=>$r['transport_lbp'],'due'=>dueShownLbp($r),'net'=>$r['net_salary_lbp'],
                    'extra_usd'=>extraWageUsd($r),'aide_usd'=>lbpToUsd(aideCompLbp($r),$rRate),'trans_usd'=>lbpToUsd((int)$r['transport_lbp'],$rRate),
                    'composed'=>composedSalaryLbp($r),'composed_usd'=>composedSalaryUsd($r)];
            // مرايا الدولار لكل الأعمدة (تدوير لتحت) — للمجاميع «الأرقام تركب»؛ الأساس/الدرجة/بعد التدرّج بدولار القانون (÷1500)
            foreach (['caisse','eocg','fded','txb','tax','cnss','ded','fam','due','net'] as $uk) $add[$uk.'_usd'] = lbpToUsd((float)$add[$uk], $rRate);
            foreach (['base','ech','bpe'] as $uk) $add[$uk.'_usd'] = lawUsdRow($r, $uk, $add[$uk]); // 📄 كما بالبطاقة
            foreach ($add as $k=>$val) { $T[$k]+=$val; $sub[$k]+=$val; } ?>
            <tr><td><?= ++$nn ?></td>
                <td style="text-align:right"><?= ofStateNameCell($r) ?></td>
                <td class="num"><?= moneyLaw($r['base_salary_lbp'], ['withCur'=>false]) ?></td>
                <td class="num"><?= moneyLaw($r['echelon_value_lbp'], ['withCur'=>false]) ?></td>
                <td class="num"><?= moneyLaw($r['base_plus_echelon_lbp'], ['withCur'=>false], $r, 'bpe') ?></td>
                <?= extraAideCells($r) ?>
                <td class="num" style="background:#eef2ff"><strong><?= dualFromUsd(composedSalaryLbp($r), composedSalaryUsd($r), false) ?></strong></td>
                <td class="num"><?= money($r['caisse_amount_lbp'], $rRate, ['withCur'=>false]) ?></td>
                <td class="num"><?= (int)$r['eoc_grade_lbp'] > 0 ? money($r['eoc_grade_lbp'], $rRate, ['withCur'=>false]) : '—' ?></td>
                <td class="num"><?= money($add['fded'], $rRate, ['withCur'=>false]) ?></td>
                <td class="num"><?= money($add['txb'], $rRate, ['withCur'=>false]) ?></td>
                <td class="num"><?= money($r['income_tax_lbp'], $rRate, ['withCur'=>false]) ?></td>
                <td class="num"><?= money($r['cnss_amount_lbp'], $rRate, ['withCur'=>false]) ?></td>
                <td class="num"><?= money($r['total_retenues_lbp'], $rRate, ['withCur'=>false]) ?></td>
                <td class="num"><strong><?= money($r['net_salary_lbp'], $rRate, ['withCur'=>false]) ?></strong></td>
                <td class="num"><?= money($r['family_allowance_lbp'], $rRate, ['withCur'=>false]) ?></td>
                <?= netFamCell($r) ?>
                <?= transportCell($r) ?>
                <?= dueCell($r) ?>
                <td style="min-width:60px"></td></tr>
        <?php endforeach;
        if ($rows && $curCat !== null) $drawTotal('مجموع '.empCategoryTitle($curCat), $sub, false);
        if(!$rows): ?><tr><td colspan="<?= 16 + compColsCount() + dueColsCount() + netFamColsCount() ?>" class="text-center">لا توجد رواتب محسوبة لهذا الشهر</td></tr><?php endif; ?>
        </tbody>
        <?php if ($rows): ?><tfoot><?php $drawTotal('المجموع العام ('.count($rows).')', $T, true); ?></tfoot><?php endif; ?>
    </table>
    <div class="sign-row">
        <?= signatureBox('إعداد: المحاسب') ?>
        <?= signatureBox('تدقيق: مدير الموارد البشرية') ?>
        <?= signatureBox('اعتماد: المدير العام مع الختم', $school['ville'] ?? '', formatDate(date('Y-m-d'))) ?>
    </div>
</div>

<?php elseif ($form === 'differences'):
    [$cy1] = schoolYearToYears($schoolYear);
    $prevSY = ($cy1-1).'-'.$cy1;
    $q = $db->prepare("SELECT e.id, " . empTypeAtSql('e.') . " AS employee_type, e.first_name_ar, e.last_name_ar, e.father_name_ar, e.father_name_fr, e.first_name_fr, e.last_name_fr,
                   SUM(CASE WHEN ms.school_year=? THEN ms.net_salary_lbp ELSE 0 END) AS cur,
                   SUM(CASE WHEN ms.school_year=? THEN ms.net_salary_lbp ELSE 0 END) AS prev,
                   SUM(CASE WHEN ms.school_year=? THEN ms.extra_lbp+ms.prime_fixe_lbp ELSE 0 END) AS extra_wage,
                   SUM(CASE WHEN ms.school_year=? THEN " . extraWageUsdSql('ms.') . " ELSE 0 END) AS extra_wage_usd,
                   SUM(CASE WHEN ms.school_year=? THEN ms.aide_complementaire_lbp ELSE 0 END) AS aide,
                   SUM(CASE WHEN ms.school_year=? THEN FLOOR(ms.aide_complementaire_lbp/NULLIF(ms.exchange_rate,0)) ELSE 0 END) AS aide_usd,
                   SUM(CASE WHEN ms.school_year=? THEN ms.base_plus_echelon_lbp ELSE 0 END) AS bpe,
                   SUM(CASE WHEN ms.school_year=? AND " . pctLawHolderInSql((string)($schoolYear ?? $sy ?? activeSchoolYear())) . " THEN " . lawUsdSql('ms.base_plus_echelon_lbp') . " ELSE 0 END) AS bpe_usd,
                   SUM(CASE WHEN ms.school_year=? THEN FLOOR(ms.base_plus_echelon_lbp/NULLIF(ms.exchange_rate,0)) ELSE 0 END) AS bpe_usd_mkt,
                   SUM(CASE WHEN ms.school_year=? THEN ms.transport_lbp ELSE 0 END) AS transport,
                   SUM(CASE WHEN ms.school_year=? THEN FLOOR(ms.transport_lbp/NULLIF(ms.exchange_rate,0)) ELSE 0 END) AS transport_usd,
                   SUM(CASE WHEN ms.school_year=? THEN ms.base_salary_lbp ELSE 0 END) AS base_salary,
                   SUM(CASE WHEN ms.school_year=? THEN 0 ELSE 0 END) AS base_salary_usd,
                   SUM(CASE WHEN ms.school_year=? THEN FLOOR(ms.net_salary_lbp/NULLIF(ms.exchange_rate,0)) ELSE 0 END) AS cur_usd,
                   SUM(CASE WHEN ms.school_year=? THEN FLOOR(ms.net_salary_lbp/NULLIF(ms.exchange_rate,0)) ELSE 0 END) AS prev_usd
            FROM employees e JOIN monthly_salaries ms ON ms.employee_id=e.id
            WHERE e.is_deleted=0 AND ms.school_year IN (?, ?) AND " . schoolScopeWhere('e.school_id') . "
            GROUP BY e.id, " . empTypeAtSql('e.') . " HAVING (cur>0 OR prev>0) ORDER BY FIELD(" . empTypeAtSql('e.') . ",'enseignant_titulaire','enseignant_contractuel','employe'), REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(COALESCE(NULLIF(e.first_name_ar,''),e.first_name_fr),'أ','ا'),'إ','ا'),'آ','ا'),'ى','ي'),'ة','ه'), REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(COALESCE(NULLIF(e.last_name_ar,''),e.last_name_fr),'أ','ا'),'إ','ا'),'آ','ا'),'ى','ي'),'ة','ه'), e.id");
    $q->execute([$schoolYear, $prevSY, $schoolYear, $schoolYear, $schoolYear, $schoolYear, $schoolYear, $schoolYear, $schoolYear, $schoolYear, $schoolYear, $schoolYear, $schoolYear, $schoolYear, $prevSY, $schoolYear, $prevSY]);
    $rows = $q->fetchAll();
    $tc=0;$tp=0;$tEx=0;$tAi=0;$tBase=0;
?>
<div class="official-doc rtl land-report" id="ppExportArea" style="max-width:100%">
    <?= schoolLetterhead($school) ?>
    <div class="doc-title">كشف الفروقات — <?= e($prevSY) ?> مقابل <?= e($schoolYear) ?></div><?= rateSubtitle(null, null, true) ?>
    <table class="doc-table">
        <thead><tr><th>#</th><th>الاسم والشهرة</th><th>أساس الراتب</th><?= extraAideHeads('', $rows, null, null, $schoolYear) ?><th style="background:#4338ca">الراتب المركّب<br><small style="font-weight:400"><?= e(salaryCompLabel()) ?></small></th><th>صافي <?= e($prevSY) ?></th><th>صافي <?= e($schoolYear) ?></th><th>الفرق</th></tr></thead>
        <tbody>
        <?php
        $zD = ['base'=>0,'ex'=>0,'ai'=>0,'prev'=>0,'cur'=>0,'ex_usd'=>0.0,'ai_usd'=>0.0,'composed'=>0,'composed_usd'=>0.0,'base_usd'=>0.0,'prev_usd'=>0.0,'cur_usd'=>0.0]; $G=$zD;
        $drawTotal = function($label,$a,$isGrand){
            $bg=$isGrand?'':'background:#e0e7ff;'; $cls=$isGrand?'total-row':'subtotal-row'; $d=$a['cur']-$a['prev']; $du=$a['cur_usd']-$a['prev_usd']; ?>
            <tr class="<?= $cls ?>" style="<?= $bg ?>font-weight:700"><td colspan="2" style="text-align:right"><?= e($label) ?></td>
                <td class="num"><?= dualLaw($a['base'],$a['base_usd'],false) ?></td>
                <?= extraAideTotalCells($a['ex'],$a['ex_usd'],$a['ai'],$a['ai_usd']) ?>
                <td class="num" style="background:#eef2ff"><strong><?= dualFromUsd($a['composed'],$a['composed_usd'],false) ?></strong></td>
                <td class="num"><?= dualFromUsd($a['prev'],$a['prev_usd'],false) ?></td><td class="num"><?= dualFromUsd($a['cur'],$a['cur_usd'],false) ?></td>
                <td class="num" style="color:<?= $d>=0?'#15803d':'#b91c1c' ?>"><strong><?= ($d>=0?'+':'').dualFromUsd($d,$du,false) ?></strong></td></tr>
        <?php };
        $nn=0; $curCat=null; $sub=$zD;
        foreach ($rows as $r):
            $cat=$r['employee_type'];
            if ($cat !== $curCat):
                if ($curCat !== null) $drawTotal('مجموع '.empCategoryTitle($curCat), $sub, false);
                $sub=$zD; $curCat=$cat;
                ?><tr class="cat-row"><td colspan="<?= 7 + compColsCount(false) ?>" style="text-align:right;font-weight:700;background:#dbeafe"><?= e(empCategoryTitle($cat)) ?></td></tr><?php
            endif;
            $compL = (int)$r['bpe'] + (salaryCompHas('extra')?(int)$r['extra_wage']:0) + (salaryCompHas('aide')?(int)$r['aide']:0) + (salaryCompHas('transport')?(int)$r['transport']:0);
            $compU = (float)$r['bpe_usd_mkt'] + (salaryCompHas('extra')?(float)$r['extra_wage_usd']:0) + (salaryCompHas('aide')?(float)$r['aide_usd']:0) + (salaryCompHas('transport')?(float)$r['transport_usd']:0);
            $add=['base'=>(int)$r['base_salary'],'ex'=>(int)$r['extra_wage'],'ai'=>(int)$r['aide'],'prev'=>(int)$r['prev'],'cur'=>(int)$r['cur'],'ex_usd'=>(float)$r['extra_wage_usd'],'ai_usd'=>(float)$r['aide_usd'],'composed'=>$compL,'composed_usd'=>$compU,
                  'base_usd'=>(float)$r['base_salary_usd'],'prev_usd'=>(float)$r['prev_usd'],'cur_usd'=>(float)$r['cur_usd']];
            foreach ($add as $k=>$v){ $G[$k]+=$v; $sub[$k]+=$v; }
            $diff=$r['cur']-$r['prev']; $diffU=(float)$r['cur_usd']-(float)$r['prev_usd']; ?>
            <tr><td><?= ++$nn ?></td>
                <td style="text-align:right"><?= e(empFullNameAr($r)) ?></td>
                <td class="num"><?= dualLaw((int)$r['base_salary'],(float)$r['base_salary_usd'],false) ?></td>
                <?php if (salaryCompHas('extra')): ?><td class="num"><?= dualFromUsd((int)$r['extra_wage'],(float)$r['extra_wage_usd'],false) ?></td><?php endif; ?>
                <?php if (salaryCompHas('aide')): ?><td class="num"><?= dualFromUsd((int)$r['aide'],(float)$r['aide_usd'],false) ?></td><?php endif; ?>
                <td class="num" style="background:#eef2ff"><strong><?= dualFromUsd($compL,$compU,false) ?></strong></td>
                <td class="num"><?= dualFromUsd($r['prev'],(float)$r['prev_usd'],false) ?></td>
                <td class="num"><?= dualFromUsd($r['cur'],(float)$r['cur_usd'],false) ?></td>
                <td class="num" style="color:<?= $diff>=0?'#15803d':'#b91c1c' ?>"><strong><?= ($diff>=0?'+':'').dualFromUsd($diff,$diffU,false) ?></strong></td></tr>
        <?php endforeach;
        if ($rows && $curCat !== null) $drawTotal('مجموع '.empCategoryTitle($curCat), $sub, false);
        if(!$rows): ?><tr><td colspan="<?= 7 + compColsCount(false) ?>" class="text-center">لا توجد بيانات للمقارنة</td></tr><?php endif; ?>
        </tbody>
        <?php if ($rows): ?><tfoot><?php $drawTotal('المجموع العام', $G, true); ?></tfoot><?php endif; ?>
    </table>
    <div class="sign-row"><?= signatureBox('توقيع المدير وخاتم المدرسة', $school['ville'] ?? '', formatDate(date('Y-m-d'))) ?></div>
</div>

<?php elseif ($form === 'general_report'):
    // الموازنة السنوية المقدّرة على الرواتب والأجور والمحسومات القانونية (مطابق Ecole.exe — p12)
    // سطر لكل مدرسة مختارة + سطر مجموع.
    // 📐 ترتيب الأعمدة بطلبه (p1 2026-09-17): المؤسسة ← الراتب بعد التدرّج ← الأجر الإضافي ← المكافأة ← النقل ← المجموع
    //    ← الصافي ← الضمان ← صندوق التعويضات ← ضريبة الدخل ← المجموع الأخير (= الصافي + الضمان + الصندوق + الضريبة).
    //    الإضافي/المكافأة/النقل تتبع شريط «الراتب يشمل» (أعمدة اختيارية)، والمدارس من منتقي المدارس أعلاه (schools[]).
    $q = $db->prepare("SELECT ms.school_id,
            SUM(ms.base_salary_lbp) base_salary,
            SUM(ms.base_plus_echelon_lbp) bpe,
            SUM(CASE WHEN " . pctLawHolderInSql((string)($schoolYear ?? $sy ?? activeSchoolYear())) . " THEN " . lawUsdSql('ms.base_plus_echelon_lbp') . " ELSE 0 END) bpe_usd,
            SUM(FLOOR(ms.base_plus_echelon_lbp/NULLIF(ms.exchange_rate,0))) bpe_usd_mkt,
            SUM(ms.net_salary_lbp) net,
            SUM(ms.extra_lbp + ms.prime_fixe_lbp) extra_wage,
            SUM(" . extraWageUsdSql('ms.') . ") extra_wage_usd,
            SUM(ms.aide_complementaire_lbp) aide,
            SUM(FLOOR(ms.aide_complementaire_lbp/NULLIF(ms.exchange_rate,0))) aide_usd,
            SUM(ms.transport_lbp) transport,
            SUM(FLOOR(ms.transport_lbp/NULLIF(ms.exchange_rate,0))) transport_usd,
            SUM(ms.cnss_amount_lbp + ms.school_cnss_8_lbp) cnss,
            SUM(ms.caisse_amount_lbp + ms.eoc_grade_lbp + ms.school_eoc_6_lbp) eoc,
            SUM(ms.income_tax_lbp) tax,
            0 base_salary_usd,
            SUM(FLOOR(ms.net_salary_lbp/NULLIF(ms.exchange_rate,0))) net_usd,
            SUM(FLOOR((ms.cnss_amount_lbp + ms.school_cnss_8_lbp)/NULLIF(ms.exchange_rate,0))) cnss_usd,
            SUM(FLOOR((ms.caisse_amount_lbp + ms.eoc_grade_lbp + ms.school_eoc_6_lbp)/NULLIF(ms.exchange_rate,0))) eoc_usd,
            SUM(FLOOR(ms.income_tax_lbp/NULLIF(ms.exchange_rate,0))) tax_usd
        FROM monthly_salaries ms JOIN employees e ON e.id=ms.employee_id
        WHERE e.is_deleted=0" . $ofYearFilter . $ofEmpFilter . " AND ms.school_year=?" . reportSchoolSql('ms.school_id') . " GROUP BY ms.school_id ORDER BY ms.school_id");
    $q->execute(array_merge($ofYearParams, [$schoolYear]));
    $sdata = $q->fetchAll();
    // 🎁 (2026-10-18 قراره) شهر التعويض (13) كما على البطاقة يُضاف لكل مدرسة إلى بعد التدرّج/الإضافي/المكافأة/الصافي — لا ضمان ولا صندوق ولا ضريبة
    if (m13InReports()) {
        require_once __DIR__ . '/../includes/annual_slip_data.php';
        $stG13 = $db->prepare("SELECT DISTINCT ms.employee_id FROM monthly_salaries ms JOIN employees e ON e.id=ms.employee_id WHERE e.is_deleted=0" . $ofYearFilter . $ofEmpFilter . " AND ms.school_year=?" . reportSchoolSql('ms.school_id'));
        $stG13->execute(array_merge($ofYearParams, [$schoolYear])); $inG13 = array_flip(array_map('intval', $stG13->fetchAll(PDO::FETCH_COLUMN)));
        foreach (thirteenthMonthByEmployee($db, (string)$schoolYear) as $eidG => $xG) {
            if (!isset($inG13[$eidG])) continue;
            foreach ($sdata as $iG => $sdG) {
                if ((int)$sdG['school_id'] !== $xG['school_id']) continue;
                foreach (['bpe' => 'bpe', 'extra_wage' => 'extra', 'aide' => 'aide', 'net' => 'net'] as $rk => $xk) $sdata[$iG][$rk] = (int)$sdG[$rk] + $xG[$xk];
                foreach (['bpe_usd_mkt' => 'bpe_usd', 'extra_wage_usd' => 'extra_usd', 'aide_usd' => 'aide_usd', 'net_usd' => 'net_usd'] as $rk => $xk) $sdata[$iG][$rk] = (float)$sdG[$rk] + $xG[$xk];
                break;
            }
        }
    }
    $T = ['bpe'=>0,'extra'=>0,'aide'=>0,'trans'=>0,'composed'=>0,'netWith'=>0,'cnss'=>0,'eoc'=>0,'tax'=>0,'total'=>0,
          'bpe_usd'=>0.0,'extra_usd'=>0.0,'aide_usd'=>0.0,'trans_usd'=>0.0,'composed_usd'=>0.0,'netWith_usd'=>0.0,'cnss_usd'=>0.0,'eoc_usd'=>0.0,'tax_usd'=>0.0,'total_usd'=>0.0];
    $boxName   = (count($sdata)===1) ? schoolNameById($sdata[0]['school_id'],'ar') : 'المدارس المختارة';
    $boxNameFr = (count($sdata)===1) ? schoolNameById($sdata[0]['school_id'],'fr') : 'Écoles sélectionnées';
    $grTransAmt = salaryCompHas('transport'); // النقل بالمبلغ = يدخل بالمجموع والصافي؛ «بلا مبلغ»/«غير موجود» = لا يدخل (الأرقام تركب)
?>
<?php // ↔️ بطلبه (2026-09-17): هذا التقرير من الشمال لليمين، وكل عنوان بالفرنسية فوق العربية (grBi = سطر فرنسي ثم عربي)
      $grBi = fn(string $fr, string $ar) => '<span class="bi-fr" dir="ltr">' . e($fr) . '</span><span class="bi-ar" dir="rtl">' . e($ar) . '</span>';
      $grSub = fn(string $fr, string $ar) => '<small class="bi-fr" style="font-weight:400">' . e($fr) . '</small><small class="bi-ar" style="font-weight:400">' . e($ar) . '</small>';
      $grCompFr = implode(' + ', array_map(fn($k) => ['extra' => 'supplément', 'aide' => 'prime'][$k], array_values(array_intersect(salaryComp(), ['extra', 'aide'])))) . ($grTransAmt ? ' + transport' : '');
      $grCompAr = str_replace('الأساسي + ', '', salaryCompLabel()) . ($grTransAmt ? ' + النقل' : '');
      if ($grCompFr === '' || $grCompFr === ' + transport') { $grCompFr = trim($grCompFr, ' +'); $grCompAr = trim(str_replace('الأساسي فقط', '', $grCompAr), ' +'); }
?>
<style>.official-doc .bi-fr{display:block;font-family:Arial,Helvetica,sans-serif;direction:ltr;unicode-bidi:isolate;}.official-doc .bi-ar{display:block;direction:rtl;unicode-bidi:isolate;}</style>
<div class="official-doc ltr land-report" id="ppExportArea" dir="ltr" style="max-width:100%">
    <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:20px;margin-bottom:8px">
        <div style="border:1.5px solid #b8860b;border-radius:6px;padding:10px 16px;font-weight:700;text-align:center;min-width:160px">
            <?= $grBi($boxNameFr, $boxName) ?>
        </div>
        <div style="flex:1;text-align:center">
            <div style="font-weight:700;font-size:13pt">Budget annuel prévisionnel des salaires et traitements</div>
            <div style="font-weight:700;font-size:13pt">الموازنة السنوية المقدّرة على الرواتب والأجور</div>
            <div style="font-size:12pt">et des retenues légales dues<br>والمحسومات القانونية المتوجبة</div>
            <div style="font-weight:700;margin-top:6px"><?= e($schoolYear) ?></div>
        </div>
    </div>
    <table class="doc-table" style="margin-top:8px">
        <thead><tr>
            <th><?= $grBi('Établissement', 'اسم المؤسسة') ?></th>
            <th><?= $grBi('Salaire après échelon', 'الراتب بعد التدرّج') ?><?= rateHead('law') ?></th>
            <?php if (salaryCompHas('extra')): ?><th><?= $grBi('Supplément', 'الأجر الإضافي') ?><?= extraPctHead(null, null, null, $schoolYear) ?></th><?php endif; ?>
            <?php if (salaryCompHas('aide')): ?><th><?= $grBi('Prime et aide', 'مكافأة ومساعدة') ?></th><?php endif; ?>
            <?php if (transportColShown()): ?><th><?= $grBi('Transport', 'تعويض النقل') ?></th><?php endif; ?>
            <th style="background:#4338ca"><?= $grBi('Total', 'المجموع') ?><?= $grSub('salaire après échelon' . ($grCompFr !== '' ? ' + ' . $grCompFr : ''), 'الراتب بعد التدرّج' . ($grCompAr !== '' ? ' + ' . $grCompAr : '')) ?></th>
            <th><?= $grBi('Salaires nets', 'الرواتب الصافية') ?><?= $grTransAmt ? $grSub('avec transport', 'مع تعويض النقل') : '' ?></th>
            <th><?= $grBi('CNSS', 'الضمان الاجتماعي') ?><?php $pcE = contribPct('cnss_employee_rate', null, null, $schoolYear); $pcS = contribPct('cnss_employer_rate', null, null, $schoolYear); $pfE = contribPct('eoc_employee_rate', null, null, $schoolYear); $pfS = contribPct('eoc_employer_rate', null, null, $schoolYear); /* 📊 النِّسَب مؤرَّخة (2026-09-27) */ ?><?= $grSub("salarié $pcE % + école $pcS %", "الأجير $pcE % + المدرسة $pcS %") ?></th><th><?= $grBi('Caisse des indemnités', 'صندوق التعويضات') ?><?= $grSub("salarié $pfE % + échelon/½ salaire + école $pfS %", "الأجير $pfE % + درجة/نصف راتب + المدرسة $pfS %") ?></th><th><?= $grBi('Impôt sur le revenu', 'ضريبة الدخل') ?></th>
            <th><?= $grBi('Total', 'المجموع') ?><?= $grSub('net + CNSS + caisse + impôt', 'الصافي + الضمان + الصندوق + الضريبة') ?></th>
        </tr></thead>
        <tbody>
        <?php foreach ($sdata as $sd):
            $net=(int)$sd['net']; $trans=(int)$sd['transport']; $cnss=(int)$sd['cnss']; $eoc=(int)$sd['eoc']; $tax=(int)$sd['tax'];
            $exW=(int)$sd['extra_wage']; $aid=(int)$sd['aide'];
            $exWu=(float)($sd['extra_wage_usd']??0); $aidu=(float)($sd['aide_usd']??0); $transu=(float)($sd['transport_usd']??0);
            $bpe=(int)($sd['bpe']??0); $bpeu=(float)($sd['bpe_usd']??0); $bpeuM=(float)($sd['bpe_usd_mkt']??0);
            // المجموع = الراتب بعد التدرّج + الأعمدة الظاهرة (الإضافي/المكافأة بالزرّ، والنقل إن كان بالمبلغ) — دولاره بسعر الشهر
            $composed = $bpe + (salaryCompHas('extra')?$exW:0) + (salaryCompHas('aide')?$aid:0) + ($grTransAmt?$trans:0);
            $composedu = $bpeuM + (salaryCompHas('extra')?$exWu:0) + (salaryCompHas('aide')?$aidu:0) + ($grTransAmt?$transu:0);
            // 🔴 «الأرقام تركب»: عمود النقل يتبع زرّ «الراتب يشمل»، فإن كان مخفياً أو بلا مبلغ وجب
            // ألّا يدخل في «الصافية» ولا في «المجموع» — وإلّا ظهرت قفزة بلا عمود يفسّرها.
            $transShown = salaryCompHas('transport') ? $trans : 0;
            $netWith=$net+$transShown; $tot=$netWith+$cnss+$eoc+$tax;
            $netu=(float)($sd['net_usd']??0); $cnssu=(float)($sd['cnss_usd']??0); $eocu=(float)($sd['eoc_usd']??0); $taxu=(float)($sd['tax_usd']??0);
            $netWithu=$netu+($grTransAmt?$transu:0); $totu=$netWithu+$cnssu+$eocu+$taxu;
            $T['bpe']+=$bpe;$T['extra']+=$exW;$T['aide']+=$aid;$T['trans']+=$trans;$T['composed']+=$composed;$T['netWith']+=$netWith;$T['cnss']+=$cnss;$T['eoc']+=$eoc;$T['tax']+=$tax;$T['total']+=$tot;
            $T['bpe_usd']+=$bpeu;$T['extra_usd']+=$exWu;$T['aide_usd']+=$aidu;$T['trans_usd']+=$transu;$T['composed_usd']+=$composedu;$T['netWith_usd']+=$netWithu;$T['cnss_usd']+=$cnssu;$T['eoc_usd']+=$eocu;$T['tax_usd']+=$taxu;$T['total_usd']+=$totu;
        ?>
            <tr>
                <td style="text-align:left;font-weight:600"><?= $grBi(schoolNameById($sd['school_id'],'fr'), schoolNameById($sd['school_id'],'ar')) ?></td>
                <td class="num"><?= dualLaw($bpe, $bpeu, false) ?></td>
                <?= extraAideTotalCells($exW,$exWu,$aid,$aidu) ?>
                <?= transportTd(dualFromUsd($trans,$transu,false)) ?>
                <td class="num" style="background:#eef2ff"><strong><?= dualFromUsd($composed,$composedu,false) ?></strong></td>
                <td class="num"><?= dualFromUsd($netWith,$netWithu,false) ?></td>
                <td class="num"><?= dualFromUsd($cnss,$cnssu,false) ?></td>
                <td class="num"><?= dualFromUsd($eoc,$eocu,false) ?></td>
                <td class="num"><?= dualFromUsd($tax,$taxu,false) ?></td>
                <td class="num"><strong><?= dualFromUsd($tot,$totu,false) ?></strong></td>
            </tr>
        <?php endforeach; ?>
        <?php if(!$sdata): ?><tr><td colspan="<?= 7 + compColsCount() ?>" class="text-center">Aucune donnée pour cette année / لا توجد بيانات لهذه السنة</td></tr><?php endif; ?>
        </tbody>
        <tfoot><tr class="total-row">
            <td style="text-align:left"><?= $grBi('Total', 'المجموع') ?></td>
            <td class="num"><?= dualLaw($T['bpe'],$T['bpe_usd'],false) ?></td>
            <?= extraAideTotalCells($T['extra'],$T['extra_usd'],$T['aide'],$T['aide_usd']) ?>
            <?= transportTotalCell($T['trans'],$T['trans_usd']) ?>
            <td class="num" style="background:#eef2ff"><strong><?= dualFromUsd($T['composed'],$T['composed_usd'],false) ?></strong></td>
            <td class="num"><?= dualFromUsd($T['netWith'],$T['netWith_usd'],false) ?></td>
            <td class="num"><?= dualFromUsd($T['cnss'],$T['cnss_usd'],false) ?></td>
            <td class="num"><?= dualFromUsd($T['eoc'],$T['eoc_usd'],false) ?></td>
            <td class="num"><?= dualFromUsd($T['tax'],$T['tax_usd'],false) ?></td>
            <td class="num"><strong><?= dualFromUsd($T['total'],$T['total_usd'],false) ?></strong></td>
        </tr></tfoot>
    </table>
    <div class="sign-row" dir="ltr"><div class="sign-box"><div class="sign-label"><?= $grBi('Comptable', 'المحاسب') ?></div><div class="sign-line">&nbsp;</div></div><div class="sign-box"><div class="sign-place"><?= e(($school['ville'] ?? '') ?: '..............') ?>, le / في <?= e(formatDate(date('Y-m-d'))) ?></div><div class="sign-label"><?= $grBi('Directeur', 'المدير') ?></div><div class="sign-line">&nbsp;</div></div></div>
</div>

<?php
/* ========================================================================
 *  نماذج إضافية — وزارة المالية (ر4/ر7) والضمان (190A/351/215A/207/2-AA/2M/482)
 * ====================================================================== */
elseif ($form === 'tax_r4'): // بيان معلومات من الأجير إلى رب العمل + جدول العيال ?>
<div class="official-doc mof-form rtl" id="ppExportArea">
    <div class="mof-head">
        <div class="mof-gov">الجمهورية اللبنانية<br>وزارة المالية<br>مديرية المالية العامة<br>مديرية الواردات – ضريبة الرواتب والأجور</div>
        <div class="mof-titles"><div class="mof-title">بيان معلومات من المستخدم/الأجير إلى رب العمل</div></div>
        <div class="mof-code">ر ٤</div>
    </div>
    <div class="mof-body">
        <div class="info-grid">
            <div><span class="k">إسم الشركة/المؤسسة:</span> <?= fillVal($school['name_ar']) ?></div>
            <div><span class="k">رقم التسجيل:</span> <?= digitBoxes($school['finance_number'],10) ?></div>
        </div>
        <div class="doc-section">تعريف</div>
        <div class="info-grid">
            <div><span class="k">١. الإسم:</span> <?= fillVal($emp['first_name_ar'] ?: $emp['first_name_fr']) ?></div>
            <div><span class="k">٢. الشهرة:</span> <?= fillVal($emp['last_name_ar'] ?: $emp['last_name_fr']) ?></div>
            <div><span class="k">٣. إسم الأب:</span> <?= fillVal($emp['father_name_ar']) ?></div>
            <div><span class="k">٤. إسم الأم وشهرتها:</span> <?= fillVal(trim($emp['mother_first_name'].' '.$emp['mother_last_name'])) ?></div>
            <div><span class="k">٥. الجنس:</span> <?= cbox('ذكر') ?><?= cbox('أنثى') ?></div>
            <div><span class="k">٦. الجنسية:</span> <?= fillVal(natDocAr($emp)) ?></div>
            <div><span class="k">٧. محل الولادة:</span> <?= fillVal($emp['birth_place']) ?></div>
            <div><span class="k">٨. تاريخ الولادة:</span> <?= fillVal(formatDate($emp['birth_date'])) ?></div>
            <div><span class="k">٩. رقم السجل:</span> <?= fillVal($emp['civil_registry_number']) ?></div>
            <div><span class="k">١٠. مكان السجل:</span> <?= fillVal($emp['civil_registry_place']) ?></div>
            <div><span class="k">١٢. الوضع العائلي:</span> <?= cbox('أعزب',!$isMarried) ?><?= cbox('متزوج',$isMarried) ?><?= cbox('أرمل') ?><?= cbox('مطلق') ?></div>
            <div><span class="k">١٤. عدد الأولاد على العاتق:</span> <?= fillVal($emp['number_of_children']) ?></div>
        </div>

        <div class="doc-section">جدول الأشخاص على عاتق المستخدم/الأجير لغاية احتساب التنزيل العائلي</div>
        <table class="doc-table">
            <thead><tr><th>#</th><th>الإسم والشهرة</th><th>صلة القرابة</th><th>تاريخ الولادة</th><th>الوضع العائلي</th><th>التنزيل العائلي (ل.ل)</th></tr></thead>
            <tbody>
            <?php
                $deps = [];
                if ($isMarried && !$emp['spouse_works']) $deps[] = ['', 'الزوج/الزوجة', '', 'متأهل'];
                for ($c=1; $c <= (int)$emp['number_of_children']; $c++) $deps[] = ['', 'ولد', '', 'أعزب'];
                if (!$deps) $deps[] = ['','','',''];
                foreach ($deps as $i=>$d): ?>
                <tr><td><?= $i+1 ?></td><td><?= fillVal($d[0]) ?></td><td><?= e($d[1]) ?></td><td><?= fillVal($d[2]) ?></td><td><?= e($d[3]) ?></td><td>&nbsp;</td></tr>
            <?php endforeach; ?>
                <tr class="total-row"><td colspan="5">المجموع ل.ل</td><td>&nbsp;</td></tr>
            </tbody>
        </table>
        <div class="sign-row"><?= signatureBox('إسم المستخدم/الأجير والتوقيع', $school['ville'] ?? 'بيروت', formatDate(date('Y-m-d'))) ?></div>
    </div>
</div>

<?php elseif ($form === 'tax_r7'): // كشف تاركي العمل خلال السنة (مؤسسة)
    [$y1,$y2] = schoolYearToYears($schoolYear);
    $start = "$y1-10-01"; $end = "$y2-09-30";
    $q = $db->prepare("SELECT * FROM employees WHERE is_deleted=0 AND " . schoolScopeWhere('school_id') . $ofEmpFilterPlain . "
        AND " . leftDateSqlFor('finance') . " BETWEEN ? AND ?
        ORDER BY FIELD(" . empTypeAtSql('') . ",'enseignant_titulaire','enseignant_contractuel','employe'), REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(COALESCE(NULLIF(first_name_ar,''),first_name_fr),'أ','ا'),'إ','ا'),'آ','ا'),'ى','ي'),'ة','ه'), REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(COALESCE(NULLIF(last_name_ar,''),last_name_fr),'أ','ا'),'إ','ا'),'آ','ا'),'ى','ي'),'ة','ه'), id");
    $q->execute([$start,$end]);
    $rows = $q->fetchAll();
?>
<div class="official-doc mof-form rtl" id="ppExportArea">
    <div class="mof-head">
        <div class="mof-gov">الجمهورية اللبنانية<br>وزارة المالية<br>مديرية المالية العامة<br>مديرية الواردات – ضريبة الرواتب والأجور</div>
        <div class="mof-titles"><div class="mof-title">كشف إجمالي بالمستخدمين/الأجراء<br>الذين تركوا العمل خلال السنة</div></div>
        <div class="mof-code">ر ٧</div>
    </div>
    <div class="mof-body">
        <div class="info-grid">
            <div><span class="k">إسم المؤسسة:</span> <?= fillVal($school['name_ar']) ?></div>
            <div><span class="k">عن أعمال سنة:</span> <?= fillVal((int)$y1) ?></div>
        </div>
        <table class="doc-table">
            <thead><tr><th>#</th><th>إسم المستخدم/الأجير (الثلاثي)</th><th>رقم التسجيل الشخصي</th><th>رقم الانتساب (الضمان)</th><th>تاريخ بدء العمل</th><th>تاريخ انتهاء العمل</th></tr></thead>
            <tbody>
            <?php foreach ($rows as $i=>$r):
                $left = leftDateOfFor($r, 'finance'); ?>
                <tr><td><?= $i+1 ?></td>
                    <td><?= e(trim(($r['first_name_ar'].' '.$r['father_name_ar'].' '.$r['last_name_ar'])) ?: empFullNameFr($r)) ?></td>
                    <td><?= e($r['finance_ministry_number']) ?></td>
                    <td><?= e(cnssWithBirthYear($r['nssf_number'], $r['birth_date'] ?? '', '')) ?></td>
                    <td><?= formatDate(shownHireDate($r)) ?></td>
                    <td><?= formatDate($left) ?></td></tr>
            <?php endforeach; ?>
            <?php if(!$rows): ?><tr><td colspan="6" class="text-center">لا أحد ترك العمل خلال هذه السنة</td></tr><?php endif; ?>
            </tbody>
        </table>
        <div class="sign-row"><?= signatureBox('توقيع ممثل المؤسسة وخاتمها', $school['ville'] ?? 'بيروت', formatDate(date('Y-m-d'))) ?></div>
    </div>
</div>

<?php elseif ($form === 'cnss_taswiya'):
    // 🏛️ تسوية الضمان السنوية طبق الأصل (2026-08-26): قالبه الرسمي بأوراقه الأربع يُعبَّأ
    // لسنة ميلادية ولمدارس تُختار بحرّية — كل مدرسة لحالها أو ذوات رقم الضمان المشترك مع
    // بعضها («خيار اي مدارس اختارها مع بعض وكل وحدة كمان لحالها»). الشاشة معاينة للتدقيق
    // وزر Excel يبثّ الملف الرسمي نفسه (official_export.php?form=cnss_taswiya).
    $tsFy = (int)($_GET['fy'] ?? mofDefaultFy());
    if ($tsFy < 2000 || $tsFy > 2100) $tsFy = mofDefaultFy();
    $tsSel = array_values(array_filter(array_map('intval', (array)($_GET['ts_schools'] ?? []))));
    if (!$tsSel && $school) $tsSel = [(int)$school['id']];
    $tsAll = $db->query("SELECT id, name_ar, nssf_employer_number FROM schools WHERE is_deleted=0 AND is_active=1 ORDER BY name_ar")->fetchAll(PDO::FETCH_ASSOC);
    $tsGroups = [];
    foreach ($tsAll as $s) $tsGroups[cnssEmployerNumberKey($s['nssf_employer_number'] ?? '') ?: ('id' . $s['id'])][] = (int)$s['id'];
    $tsData = $tsSel ? cnssTaswiyaData($db, $tsFy, $tsSel) : null;
    $tsSelSchools = $tsSel ? array_values(array_filter($tsAll, fn($s) => in_array((int)$s['id'], $tsSel, true))) : [];
    $tsKeys = array_unique(array_map(fn($s) => cnssEmployerNumberKey($s['nssf_employer_number'] ?? ''), $tsSelSchools));
    $tsEmp = $tsSelSchools ? cnssEmployerSchool($tsSelSchools[0]) : null;
    $tsName = (count($tsSelSchools) === 1) ? ($tsSelSchools[0]['name_ar'] ?? '')
            : ((count($tsKeys) === 1 && $tsEmp) ? ($tsEmp['name_ar'] ?? '') : '');
    $tsExp = BASE_URL . 'pages/official_export.php?form=cnss_taswiya&fy=' . $tsFy . '&schools=' . implode(',', $tsSel);
?>
    <form method="get" class="card no-print">
        <input type="hidden" name="form" value="cnss_taswiya">
        <div class="card-body">
            <div class="form-row cols-3">
                <div class="form-group mb-0"><label class="form-label">Année (civile) / السنة الميلادية</label>
                    <select name="fy" class="form-select">
                        <?php for ($yv = (int)date('Y'); $yv >= 2024; $yv--): ?>
                            <option value="<?= $yv ?>" <?= $yv === $tsFy ? 'selected' : '' ?>><?= $yv ?></option>
                        <?php endfor; ?>
                    </select></div>
                <div class="form-group mb-0" style="grid-column:span 2"><label class="form-label">&nbsp;</label>
                    <div style="display:flex;gap:8px;flex-wrap:wrap">
                        <?php foreach ($tsGroups as $gk => $gids): if (count($gids) < 2) continue; ?>
                            <button type="button" class="btn btn-secondary btn-sm" onclick="tsPick([<?= implode(',', $gids) ?>])">
                                🏛️ مجموعة الرقم <?= e($gk) ?> (<?= count($gids) ?> مؤسسات مع بعضها)</button>
                        <?php endforeach; ?>
                        <button type="button" class="btn btn-secondary btn-sm" onclick="tsPick([])">✖ إلغاء التحديد</button>
                    </div></div>
            </div>
            <div class="form-group" style="margin-top:10px"><label class="form-label">Écoles incluses / المدارس المشمولة بالتسوية (اختر وحدة لحالها أو عدة مدارس مع بعضها)</label>
                <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(320px,1fr));gap:6px">
                <?php foreach ($tsAll as $s): ?>
                    <label style="display:flex;align-items:center;gap:8px;border:1px solid var(--gray-200);border-radius:8px;padding:6px 10px;cursor:pointer">
                        <input type="checkbox" class="ts-school" name="ts_schools[]" value="<?= (int)$s['id'] ?>" <?= in_array((int)$s['id'], $tsSel, true) ? 'checked' : '' ?>>
                        <span style="flex:1"><?= e($s['name_ar']) ?></span>
                        <small style="color:var(--gray-600);direction:ltr"><?= e($s['nssf_employer_number'] ?? '') ?></small>
                    </label>
                <?php endforeach; ?>
                </div></div>
            <div style="display:flex;gap:8px;flex-wrap:wrap">
                <button class="btn btn-primary"><i class="fas fa-eye"></i> Afficher / عرض المعاينة</button>
                <?php if ($tsSel && $tsData && $tsData['totals']['count'] > 0): ?>
                    <a class="btn btn-success" href="<?= e($tsExp) ?>"><i class="fas fa-file-excel"></i> Excel officiel (4 feuilles) / ملف التسوية الرسمي طبق الأصل</a>
                    <a class="btn btn-primary" href="#tasDecl"><i class="fas fa-file-signature"></i> Salaires déjà déclarés / المصرَّح عنه قبل</a>
                <?php endif; ?>
            </div>
            <?php if (count($tsKeys) > 1): ?>
                <div class="alert alert-warning" style="margin-top:10px">⚠️ المدارس المختارة أرقام ضمانها مختلفة — التسوية الرسمية تُنظَّم لرقم مؤسسة واحد. تأكد من اختيارك.</div>
            <?php endif; ?>
        </div>
    </form>
    <script>function tsPick(ids){document.querySelectorAll('.ts-school').forEach(c=>{c.checked=ids.includes(parseInt(c.value));});}</script>

    <?php if ($tsData): $T = $tsData['totals']; $tsDec = filingsTaswiya($db, $tsFy, $tsSel, $tsData['monthly']); $T['aFin'] = $tsDec['tot']['fin']; $T['aFam'] = $tsDec['tot']['fam']; $T['aMal'] = $tsDec['tot']['mal']; /* 🏛️ 17/12/2026: (أ) = المصرَّح عنه فعلاً */ ?>
    <div class="official-doc rtl land-report" id="ppExportArea" style="max-width:100%">
        <div style="display:flex;justify-content:space-between;align-items:flex-start;font-size:12pt;margin-bottom:6px">
            <div style="font-weight:700;line-height:1.6">الصندوق الوطني للضمان الاجتماعي<br><span style="font-weight:400">التسوية السنوية — معاينة للتدقيق قبل تنزيل الملف الرسمي</span></div>
            <div style="text-align:left">
                <div style="font-weight:700"><?= e($tsName ?: (count($tsSelSchools) . ' مدارس مختارة')) ?></div>
                <div>رقم المؤسسة: <span dir="ltr"><?= e($tsSelSchools[0]['nssf_employer_number'] ?? '') ?></span> — عن سنة <?= $tsFy ?></div>
                <div>عدد الأجراء: <?= (int)$T['count'] ?> (منهم <?= (int)$T['workers'] ?> خاضع لنهاية الخدمة — الموظف بعد 64 لا يُعدّ)</div>
            </div>
        </div>
        <div class="doc-title" style="margin:6px 0">الجدول الملحق — الرواتب والأجور (<?= (int)$T['count'] ?> أجيراً، بكتل 19 سطراً طبق الأصل)</div><?= rateSubtitle(null, null, true, null, false) ?>
        <table class="doc-table">
            <thead><tr><th>#</th><th>رقم المضمون</th><th>سنة الولادة</th><th>الفئة</th><th>الاسم والشهرة</th>
                <th>بدء العمل</th><th>ترك العمل</th><th>مدة العمل (أشهر)</th><th>اجمالي الاجور السنوية</th>
                <th>نهاية الخدمة (دون حد اقصى)</th><th>الاشتراكات 8.5%</th><th>التعويضات العائلية (ضمن الحد)</th><th>المرض والامومة</th></tr></thead>
            <tbody>
            <?php foreach ($tsData['persons'] as $i => $p): ?>
                <tr><td><?= $i + 1 ?></td>
                    <td><?= e($p['nssf']) ?></td>
                    <td><?= e($p['birth']) ?></td>
                    <td><?= $p['worker'] ? 'عامل' : 'مدرّس' ?></td>
                    <td style="text-align:right"><?= e($p['name']) ?></td>
                    <td><?= $p['hy'] ? sprintf('%02d/%02d/%d', $p['hd'], $p['hm'], $p['hy']) : '' ?></td>
                    <td><?= $p['ly'] ? sprintf('%02d/%02d/%d', $p['ld'], $p['lm'], $p['ly']) : '' ?></td>
                    <td><?= (int)$p['months'] ?></td>
                    <td class="num"><?= formatLBP($p['N'], false) ?></td>
                    <td class="num"><?= formatLBP($p['O'], false) ?></td>
                    <td class="num"><?= formatLBP($p['P'], false) ?></td>
                    <td class="num"><?= formatLBP($p['Q'], false) ?></td>
                    <td class="num"><?= formatLBP($p['R'], false) ?></td></tr>
            <?php endforeach; ?>
            <?php if (!$tsData['persons']): ?><tr><td colspan="13" class="text-center">لا أجراء خاضعين للضمان بهذه السنة للمدارس المختارة</td></tr><?php endif; ?>
            </tbody>
            <?php if ($tsData['persons']): ?><tfoot><tr class="total-row">
                <td colspan="3">المجموع — العدد: <?= (int)$T['count'] ?></td><td><?= (int)$T['workers'] ?> خاضع لنهاية الخدمة</td><td></td><td></td><td></td><td></td>
                <td class="num"><?= formatLBP($T['N'], false) ?></td>
                <td class="num"><?= formatLBP($T['O'], false) ?></td>
                <td class="num"><?= formatLBP($T['P'], false) ?></td>
                <td class="num"><?= formatLBP($T['Q'], false) ?></td>
                <td class="num"><?= formatLBP($T['R'], false) ?></td>
            </tr></tfoot><?php endif; ?>
        </table>

        <div class="doc-title" style="margin:14px 0 6px">التصريح الاسمي — (أ) الأجور التي دفعت عنها الاشتراكات شهرياً + (ب) اشتراكات التسوية</div>
        <table class="doc-table" style="max-width:760px">
            <thead><tr><th>المدة</th><th>فرع نهاية الخدمة</th><th>فرع التعويضات العائلية</th><th>فرع المرض والامومة</th></tr></thead>
            <tbody>
            <?php foreach ($tsDec['rows'] as $tsR): $mm = $tsR['use']; ?>
                <tr><td><?= e($tsR['label']) ?></td>
                    <td class="num"><?= formatLBP($mm['fin'], false) ?></td>
                    <td class="num"><?= formatLBP($mm['fam'], false) ?></td>
                    <td class="num"><?= formatLBP($mm['mal'], false) ?></td></tr>
            <?php endforeach; ?>
            <tr class="total-row"><td>المجاميع (حقل 1/2/3)</td>
                <td class="num"><?= formatLBP($T['aFin'], false) ?></td>
                <td class="num"><?= formatLBP($T['aFam'], false) ?></td>
                <td class="num"><?= formatLBP($T['aMal'], false) ?></td></tr>
            <tr><td>مجموع الأجور وفقاً للجدول الملحق (حقل 4/5/6)</td>
                <td class="num"><?= formatLBP($T['O'], false) ?></td>
                <td class="num"><?= formatLBP($T['Q'], false) ?></td>
                <td class="num"><?= formatLBP($T['R'], false) ?></td></tr>
            <?php // النسب مؤرّخة من rate_history (نموذجه: 8.5٪ / 6٪ / 11٪)
                $dFin = $T['O'] - $T['aFin']; $dFam = $T['Q'] - $T['aFam']; $dMal = $T['R'] - $T['aMal'];
                $rFin = rateFrac('end_of_service_rate', 12, $tsFy, 8.5);
                $rFam = rateFrac('family_compensation_rate', 12, $tsFy, 6);
                $rMal = cnssTotalFrac(12, $tsFy);
                if (cnssRegSplit(12, $tsFy) && $T['R'] > 0) $rMal = (($T['malTrav'] ?? 0) * cnssTotalFracReg('travail', 12, $tsFy) + ($T['R'] - ($T['malTrav'] ?? 0)) * cnssTotalFracReg('enseignants', 12, $tsFy)) / $T['R'];   // ⚖️ نسبتان مختلفتان: النسبة موزونة بأجور كل قانون
                $cFin = (int)round($dFin * $rFin); $cFam = (int)round($dFam * $rFam); $cMal = (int)round($dMal * $rMal); ?>
            <tr><td>أجور التسوية (الفرق)</td>
                <td class="num"><?= formatLBP($dFin, false) ?></td>
                <td class="num"><?= formatLBP($dFam, false) ?></td>
                <td class="num"><?= formatLBP($dMal, false) ?></td></tr>
            <tr class="total-row"><td>اشتراكات التسوية (<?= nfc($rFin * 100, 1, true) ?>% / <?= nfc($rFam * 100, 1, true) ?>% / <?= nfc($rMal * 100, 1, true) ?>%)</td>
                <td class="num"><?= formatLBP($cFin, false) ?></td>
                <td class="num"><?= formatLBP($cFam, false) ?></td>
                <td class="num"><?= formatLBP($cMal, false) ?></td></tr>
            <tr class="total-row"><td colspan="3">مجموع اشتراكات التسوية المتوجب دفعها</td>
                <td class="num"><?= formatLBP($cFin + $cFam + $cMal, false) ?></td></tr>
            </tbody>
        </table>
        <div class="alert alert-info no-print" style="margin-top:10px;font-size:13px">
            ℹ️ ملف الـExcel الرسمي يحوي الأوراق الأربع طبق الأصل (فقرة 50 + التسوية + الرواتب والاجور + التصريح الاسمي)
            بعدد الأسطر نفسه (كتل 19 سطراً يليها «المجموع»)، وصيَغ القالب الرسمية تبقى حيّة (P = O×8.5% والمجاميع والتصريح (ب) تُحسب تلقائياً في Excel).
        </div>
    </div>
    <?= $tsData['persons'] ? filingsTaswiyaBox($tsDec, $tsFy) : '' ?>
    <?php endif; ?>

<?php elseif ($form === 'cnss_contrib_monthly' || $form === 'cnss_contrib_annual'):
    // تصريح الضمان — نفس فورمة Excel (CNSS 190A). شهري = شهر واحد، فصلي = 3 أشهر حسب الفصل.
    $isQuarter = ($form === 'cnss_contrib_annual');
    $qNames = [1=>'الفصل الأول (كانون الثاني - شباط - آذار)', 2=>'الفصل الثاني (نيسان - أيار - حزيران)',
               3=>'الفصل الثالث (تموز - آب - أيلول)', 4=>'الفصل الرابع (تشرين الأول - تشرين الثاني - كانون الأول)'];
    $quarter = max(1, min(4, (int)($_GET['quarter'] ?? ceil($month/3))));
    if ($isQuarter) { $months = [($quarter-1)*3+1, ($quarter-1)*3+2, ($quarter-1)*3+3]; $plabel = $qNames[$quarter].' '.$year; }
    else           { $months = [$month]; $plabel = monthName($month,'ar').' '.$year; }
    $ph = implode(',', array_fill(0, count($months), '?'));
    // الاشتراكات محسوبة بالبرنامج لكل فرع (مع الحد الأقصى للراتب المخزّن أصلاً):
    //  - فرع المرض والأمومة (١١٪ = ٣٪ أجير + ٨٪ مؤسسة): يخضع له **الجميع** (أساتذة + موظفون).
    //  - فرع نهاية الخدمة (٨.٥٪) + فرع التعويضات العائلية (٦٪): يخضع له **الموظفون فقط**
    //    (الأستاذ ياخذ نهاية خدمته من صندوق التعويضات لا من الضمان).
    // عدد الأجراء واشتراكاتهم يُحتسبان من **نفس مصدر بيان صندوق التعويضات** عبر
    // yearEmploymentFilter: يستبعد المحذوفين والتاركين (أي تاريخ ترك ضمان/مالية/صندوق)
    // والصفوف الصفرية، فلا تُحتسب «صفوف أشباح» لموظفين سابقين تركها الاستيراد على جدول
    // الرواتب. السنة الدراسية للفترة المصرَّح عنها (تشرين الأول يبدأ سنة جديدة):
    $periodSY = ($months[0] >= 10) ? ($year . '-' . ($year + 1)) : (($year - 1) . '-' . $year);
    [$yf, $yp] = yearEmploymentFilter($periodSY, 'e.');
    $params = array_merge($yp, [$year], $months);
    $q1 = $db->prepare("SELECT COUNT(DISTINCT CASE WHEN (ms.cnss_amount_lbp+ms.school_cnss_8_lbp)>0 THEN ms.employee_id END) n,
            COALESCE(SUM(ms.cnss_amount_lbp + ms.school_cnss_8_lbp),0) c, " . cnssTravSumSql('ms.cnss_amount_lbp + ms.school_cnss_8_lbp') . " ct
        FROM monthly_salaries ms JOIN employees e ON e.id=ms.employee_id
        WHERE e.cnss_subject=1 AND e.is_deleted=0" . $yf . $ofEmpFilter . " AND ms.year=? AND ms.month IN ($ph) AND " . schoolScopeWhere('ms.school_id'));
    $q1->execute($params); $a = $q1->fetch();
    $q2 = $db->prepare("SELECT COUNT(DISTINCT CASE WHEN ms.school_end_of_service_8_5_lbp>0 THEN ms.employee_id END) n,
            COALESCE(SUM(ms.school_end_of_service_8_5_lbp),0) c
        FROM monthly_salaries ms JOIN employees e ON e.id=ms.employee_id
        WHERE " . empTypeAtSql('e.') . "='employe' AND e.is_deleted=0" . $yf . $ofEmpFilter . " AND ms.year=? AND ms.month IN ($ph) AND " . schoolScopeWhere('ms.school_id'));
    $q2->execute($params); $t = $q2->fetch();
    $q2b = $db->prepare("SELECT COUNT(DISTINCT CASE WHEN ms.school_family_comp_6_lbp>0 THEN ms.employee_id END) n,
            COALESCE(SUM(ms.school_family_comp_6_lbp),0) c
        FROM monthly_salaries ms JOIN employees e ON e.id=ms.employee_id
        WHERE " . empTypeAtSql('e.') . "='employe' AND e.is_deleted=0" . $yf . $ofEmpFilter . " AND ms.year=? AND ms.month IN ($ph) AND " . schoolScopeWhere('ms.school_id'));
    $q2b->execute($params); $fam = $q2b->fetch();
    // 👨‍👩‍👧 التعويضات العائلية المدفوعة = موظفو قانون العمل فقط (تعويض أستاذ الملاك من المدرسة لا يدخل الضمان — 2026-09-25)
    $q3 = $db->prepare("SELECT COALESCE(SUM(ms.family_allowance_lbp),0) f FROM monthly_salaries ms JOIN employees e ON e.id=ms.employee_id
        WHERE e.is_deleted=0" . cnssFamilyPaidTypeSql('e.') . $yf . $ofEmpFilter . " AND ms.year=? AND ms.month IN ($ph) AND " . schoolScopeWhere('ms.school_id'));
    $q3->execute($params); $fpaid = (int)$q3->fetchColumn();
    // الاشتراك المخزّن لكل فرع، والأجور = الاشتراك ÷ المعدل (الأساس الفعلي بعد الحد الأقصى)
    $c1=(int)$a['c']; $n1=(int)$a['n']; $w1=cnssWageFromContrib($c1, (int)($a['ct'] ?? 0), 'tot', $month, $year);   /* ⚖️ 15/12/2026: كل قانون على نسبته */
    $c2=(int)$t['c']; $n2=(int)$t['n']; $w2=$c2 ? (int)round($c2/rateFrac('end_of_service_rate', $month, $year, 8.5)) : 0;
    $c3=(int)$fam['c']; $n3=(int)$fam['n']; $w3=$c3 ? (int)round($c3/rateFrac('family_compensation_rate', $month, $year, 6)) : 0;
    $total=$c1+$c2+$c3; $net=$total-$fpaid;
    // ملاحظة: القالب يطبع @@plabel@@ ثم @@year@@ بخانتين متجاورتين — لا تضع السنة داخل
    // plabel (كانت السنة تظهر مرّتين «آب 2026 2026» — لاحظها المستخدم 2026-08-01)
    $plabelNoYear = $isQuarter ? $qNames[$quarter] : monthName($month, 'ar');
    $vars = [
        'school'=>$school['name_ar'], 'empno'=>$school['nssf_employer_number'], 'year'=>$year, 'plabel'=>$plabelNoYear,
        'n1'=>$n1, 'w1'=>formatLBP($w1,false), 'c1'=>formatLBP($c1,false),
        'n2'=>$n2, 'w2'=>formatLBP($w2,false), 'c2'=>formatLBP($c2,false),
        'n3'=>$n3, 'w3'=>formatLBP($w3,false), 'c3'=>formatLBP($c3,false),
        'total'=>formatLBP($total,false), 'fpaid'=>formatLBP($fpaid,false), 'net'=>formatLBP($net,false),
    ];
    $ofExp = BASE_URL . 'pages/official_export.php?form=' . e($form) . '&month=' . (int)$month . '&year=' . (int)$year . ($ofSchoolPicked ? '&school_id=' . (int)$school['id'] : '') . (!empty($school['_cnss_key']) ? '&cnss_emp=' . rawurlencode($school['_cnss_key']) : ''); // 🏛️ (2026-10-16) نفس صاحب العمل بالملف الرسمي
?>
    <?php if (!$isQuarter): ?>
    <div class="no-print" style="background:#e9f9ee;border:2px solid #1a7f37;border-radius:10px;padding:14px;margin-bottom:14px;text-align:center">
        <div style="font-weight:700;margin-bottom:8px;font-size:15px">📥 Formulaire officiel conforme (rempli automatiquement) — cliquez pour télécharger / النموذج الرسمي طبق الأصل (معبّى تلقائياً) — اكبس وحمّل:</div>
        <a class="btn btn-danger btn-lg" href="<?= $ofExp ?>&format=pdf"><i class="fas fa-file-pdf"></i> Télécharger PDF officiel / تحميل PDF رسمي</a>
        <a class="btn btn-success btn-lg" href="<?= $ofExp ?>&format=xlsx"><i class="fas fa-file-excel"></i> Télécharger Excel officiel / تحميل Excel رسمي</a>
    </div>
    <?php endif; ?>
    <form method="get" class="card no-print">
        <input type="hidden" name="form" value="<?= e($form) ?>">
        <div class="card-body form-row cols-3">
            <?php if ($isQuarter): ?>
            <div class="form-group mb-0"><label class="form-label">Trimestre / الفصل</label>
                <select name="quarter" class="form-select">
                    <?php foreach ($qNames as $qn=>$ql): ?><option value="<?=$qn?>" <?=$qn===$quarter?'selected':''?>><?= e($ql) ?></option><?php endforeach; ?>
                </select></div>
            <?php else: ?>
            <div class="form-group mb-0"><label class="form-label">Mois / الشهر</label>
                <select name="month" class="form-select"><?php for($m=1;$m<=12;$m++): ?><option value="<?=$m?>" <?=$m===$month?'selected':''?>><?=monthName($m,'ar')?></option><?php endfor; ?></select></div>
            <?php endif; ?>
            <div class="form-group mb-0"><label class="form-label">Année / السنة</label><input type="number" name="year" class="form-control" value="<?= $year ?>"></div>
            <div class="form-group mb-0"><label class="form-label">&nbsp;</label><button class="btn btn-primary w-100"><i class="fas fa-search"></i> Afficher / عرض</button></div>
        </div>
    </form>
    <?php
    // 🎯 المعاينة عالشاشة = النموذج الرسمي المعبّى نفسه (قالب الإكسل الرسمي → PDF) —
    // أرتب وأدقّ من النسخة المرسومة HTML التي كانت تحتاج «ضل ظبط» (طلب المستخدم 2026-08-01).
    // متاح حيث LibreOffice موجود (كمبيوتر المدرسة)؛ أونلاين تبقى النسخة المرسومة كما هي.
    $loPreview = false;
    if (!$isQuarter) {
        foreach (['C:/Program Files/LibreOffice/program/soffice.exe', 'C:/Program Files (x86)/LibreOffice/program/soffice.exe'] as $soPath) {
            if (@is_file($soPath)) { $loPreview = true; break; }
        }
    }
    ?>
    <?php if ($loPreview): ?>
    <div class="doc-sheet no-print" style="padding:10px">
        <iframe src="<?= $ofExp ?>&format=pdf&inline=1" title="CNSS 190A"
                style="width:100%;height:80vh;border:none;border-radius:6px;background:#fff"></iframe>
    </div>
    <div class="official-doc rtl print-only" id="ppExportArea" style="max-width:100%;padding:6mm">
        <?= renderFormTemplate('cnss_190a', $vars) ?>
    </div>
    <?php else: ?>
    <div class="official-doc rtl" id="ppExportArea" style="max-width:100%;padding:6mm">
        <?= renderFormTemplate('cnss_190a', $vars) ?>
    </div>
    <?php endif; ?>
    <?= filingsCnssSection($db, $school, $isQuarter, (int)$year, (int)$month, (int)$quarter, ($ofSchoolPicked ? '&school_id=' . (int)$school['id'] : '') . (!empty($school['_cnss_key']) ? '&cnss_emp=' . rawurlencode($school['_cnss_key']) : '')) /* 🧾📎 filings-20261207: تحت النموذج (ما فوق المستند يطويه شريط «الخيارات») */ ?>

<?php elseif ($form === 'cnss_eos_settle'): // طلب تصفية تعويض نهاية الخدمة (موظف)
    // 🖨️ 2026-08-19: كانت «نفس فورمة Excel» (eos_settle.html) تُطبع مخربطة بالكامل
    // (نصوص متراكبة وخانات بلا محلها — جردة الطباعة الشاملة) — أُعيد بناؤها نموذجاً
    // مبنياً نظيفاً بنمط نماذج الضمان (fline/cbox) بنفس بنود النموذج الرسمي حرفياً.
    $hireD = $emp['hire_date'];
    $leftD = leftDateOfFor($emp, 'cnss') ?: date('Y-m-d'); // 🚪 ترك الضمان (أو من الكل)
    $years = ($hireD && strtotime($hireD)) ? (int)floor((strtotime($leftD)-strtotime($hireD))/(365.25*86400)) : 0;
?>
    <div class="alert alert-info no-print"><i class="fas fa-info-circle"></i> Formulaire réservé à l'employé administratif (l'enseignant perçoit son indemnité de fin de service de la Caisse d'indemnités, non de la CNSS). / نموذج خاص بالموظف الإداري (الأستاذ ياخذ تعويض نهاية الخدمة من صندوق التعويضات لا من الضمان).</div>
    <div class="official-doc cnss-form rtl" id="ppExportArea">
        <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:12px">
            <div class="cnss-head">الصندوق الوطني<br>للضمان الاجتماعي<br><span class="sub">المديرية الفنية — دائرة تعويض نهاية الخدمة</span></div>
            <table style="border-collapse:collapse;font-size:12pt;text-align:center">
                <tr><th style="border:1px solid #333;padding:3px 10px">المكتب</th>
                    <th style="border:1px solid #333;padding:3px 10px">رقم الطلب في المكتب</th>
                    <th style="border:1px solid #333;padding:3px 10px">رقم طلب التصفية<br>دائرة نهاية الخدمة</th></tr>
                <tr><td style="border:1px solid #333;padding:12px"></td><td style="border:1px solid #333"></td><td style="border:1px solid #333"></td></tr>
            </table>
        </div>
        <div class="cnss-title">طــلــب تصــفـيــة تـعـويــض نـهـايــة الـخـدمــة</div>
        <div class="doc-p">حضرة المدير العام للصندوق الوطني للضمان الاجتماعي المحترم،</div>
        <div class="doc-p">أنا المضمون (1) / صاحب الحق / الوكيل الموقّع أدناه،</div>
        <div class="fline"><span class="lbl">أرجو الموافقة على تصفية (1):</span> <?= cbox('تعويضي', true, 'X') ?> <?= cbox('تعويض المضمون :') ?> <?= fval(empFullNameAr($emp)) ?></div>
        <div class="fline"><span class="lbl">علماً أنني (1) / أنه منتسب (2):</span> <?= cbox('إلزامياً', true, 'X') ?> <?= cbox('اختيارياً') ?> <span class="lbl">إلى نظام تعويض نهاية الخدمة ومسجَّل في الصندوق تحت رقم:</span> <?= nssfBoxesWithYear($emp['nssf_number'], $emp['birth_date'] ?? '', 8) ?></div>
        <div class="fline"><span class="lbl">وأعمل (1) / وكان يعمل في مؤسسة:</span> <?= fval($school['name_ar']) ?> <span class="lbl">رقمها</span> <?= fval($school['nssf_employer_number'], 'g') ?></div>
        <div class="fline"><span class="lbl">وعنوانها:</span> <?= fval($school['address'], 'lg') ?><?php if ($years > 0): ?> <span class="lbl">(مدة الخدمة: <?= $years ?> سنة)</span><?php endif; ?></div>
        <div class="fline"><span class="lbl">وذلك بسبب (2):</span> <?= cbox('بلوغ السن') ?> <?= cbox('العجز') ?> <?= cbox('الوفاة') ?> <?= cbox('ترك العمل المأجور نهائياً', true, 'X') ?> <?= cbox('الزواج') ?></div>
        <div class="doc-section">وأقدّم ربطاً المستندات المطلوبة (2):</div>
        <div class="fline"><?= cbox('صورة عن الهوية') ?> <?= cbox('إخراج قيد إفرادي') ?> <?= cbox('إخراج قيد عائلي') ?> <?= cbox('وثيقة زواج') ?> <?= cbox('تقرير طبي') ?></div>
        <div class="fline"><?= cbox('وكالة') ?> <?= cbox('تحقيق اجتماعي') ?> <?= cbox('وثيقة وفاة') ?> <?= cbox('حكم وصاية') ?> <?= cbox('إفادة بتحديد الأجور والاشتراكات') ?></div>
        <div class="fline"><?= cbox('إفادة بالأجر والكسب الأخير', true, 'X') ?> <?= cbox('إعلام ترك العمل') ?> <?= cbox('مستندات أخرى') ?> <?= fval('', 'lg') ?></div>
        <div class="fline" style="margin-top:16px"><span class="lbl">التاريخ:</span> <?= fval(formatDate(date('Y-m-d')), 'g') ?>
            <span class="lbl">اسم المضمون / صاحب الحق / الوكيل:</span> <?= fval(empFullNameAr($emp)) ?>
            <span class="lbl">التوقيع:</span> <?= fval('', 'g') ?></div>
        <div class="doc-note">(1) اشطب العبارة غير المناسبة &nbsp;&nbsp; (2) ضع علامة X في المربع المناسب</div>
        <div style="border:1.5px solid #333;border-radius:6px;margin-top:14px;padding:8px 12px;min-height:70px">
            <strong>حقل مخصص للصندوق</strong>
        </div>
    </div>

<?php elseif ($form === 'cnss_eos_invite' || $form === 'cnss_eos_wage'):
    // 215A دعوة/إفادة تحديد الأجور — 207 إفادة بالأجر الأخير (نهاية الخدمة)
    $isWage = ($form === 'cnss_eos_wage');
    // مجموع الأجور بحسب خيار خضوع الأستاذ (الزرّ الأخضر): الأساس دائماً + الأجر الإضافي/المكافأة إن خاضعَين
    // 🔴 الأشهر الفعلية الماضية فقط (حتى شهر اليوم) — لا أشهر مستقبلية من سنة مفتوحة للتجهيز
    $tot = $db->prepare("SELECT SUM(base_plus_echelon_lbp) base, SUM(extra_lbp+prime_fixe_lbp) exw, SUM(aide_complementaire_lbp) aide
                         FROM monthly_salaries WHERE employee_id=? AND is_calculated=1 AND (year * 100 + month) <= ?");
    $tot->execute([$emp['id'], (int)date('Y') * 100 + (int)date('n')]); $tw = $tot->fetch();
    $totExW = (int)($tw['exw'] ?? 0); $totAid = (int)($tw['aide'] ?? 0);
    $totalWages = (int)($tw['base'] ?? 0)
        + (!empty($emp['cnss_includes_extra']) ? $totExW : 0)
        + (!empty($emp['cnss_includes_prime_aide']) ? $totAid : 0);
    $sal = ofLatestSalary($db, $emp['id']);
    $lastSalary = $sal ? cnssSubjectWageLbp($sal, $emp) : 0;
    $lastExW = $sal ? extraWageLbp($sal) : 0; $lastAid = $sal ? aideCompLbp($sal) : 0;
    $eos = round($totalWages*rateFrac('end_of_service_rate', $month, $year, 8.5));
?>
<div class="official-doc cnss-form rtl" id="ppExportArea">
    <div class="cnss-head">الصندوق الوطني للضمان الاجتماعي
        <div class="sub">المديرية الفنية — دائرة تعويض نهاية الخدمة</div></div>
    <div class="cnss-title"><u>إفـــادة <?= $isWage?'بالأجر أو الكسب الأخير':'المؤسسة بالأجور والاشتراكات' ?></u></div>
    <p style="line-height:2.2;margin-top:18px">
        تفيد مؤسسة <?= fillVal($school['name_ar']) ?> رقمها <?= fillVal($school['nssf_employer_number']) ?>،
        أن المضمون <?= fillVal(empFullNameAr($emp)) ?> رقمه <?= fillVal(cnssWithBirthYear($emp['nssf_number'], $emp['birth_date'] ?? '', '')) ?>
        عمل لحسابها من تاريخ <?= fillVal(formatDate(shownHireDate($emp))) ?>
        لغاية <?= fillVal(formatDate(leftDateOfFor($emp, 'cnss'))) ?>.
    </p>
    <?php if ($isWage): ?>
    <div class="info-grid">
        <div><span class="k">طريقة احتساب الأجر:</span> <?= cbox('شهري',true) ?><?= cbox('يومي') ?><?= cbox('بالساعة') ?></div>
        <div class="full"><span class="k">وبلغ مقدار أجره عن الشهر الأخير مع جميع لواحقه:</span> <strong><?= $lastSalary?formatLBP($lastSalary):fillVal('') ?></strong></div>
        <div><span class="k">منها الأجر الإضافي:</span> <strong><?= formatLBP($lastExW) ?></strong></div>
        <div><span class="k">منها مكافأة ومساعدة:</span> <strong><?= formatLBP($lastAid) ?></strong></div>
    </div>
    <?php else: ?>
    <div class="info-grid">
        <div class="full"><span class="k">بلغ مجموع الأجور المدفوعة:</span> <strong><?= $totalWages?formatLBP($totalWages):fillVal('') ?></strong></div>
        <div><span class="k">منها الأجر الإضافي:</span> <strong><?= formatLBP($totExW) ?></strong></div>
        <div><span class="k">منها مكافأة ومساعدة:</span> <strong><?= formatLBP($totAid) ?></strong></div>
        <div class="full"><span class="k">الاشتراكات المتوجبة للصندوق (المجموع × ٨.٥٪):</span> <strong><?= $totalWages?formatLBP($eos):fillVal('') ?></strong></div>
    </div>
    <?php endif; ?>
    <div class="sign-row">
        <?= signatureBox('إسم المسؤول وصفته وتوقيعه وخاتم المؤسسة', $school['ville'] ?? 'بيروت', formatDate(date('Y-m-d'))) ?>
        <?= signatureBox('إفادة المضمون / صاحب الحق — التوقيع','','') ?>
    </div>
</div>

<?php elseif (in_array($form, ['cnss_eos_doc','cnss_eos_2y','cnss_eos_annual'], true)): // 🏦 p1/p2/p3 نماذج تعويض نهاية الخدمة (2026-09-19)
    $eosSaved = ofeLoad($db, (int)$emp['id'], $form);
    $GLOBALS['OFE_DATA'] = $eosSaved['data'];
    $eosD = eosData($db, $emp, $school);
    echo eosEditBar($form, (int)$emp['id'], $eosSaved);
    if ($form === 'cnss_eos_doc') echo eosRenderDoc($emp, $eosD);
    elseif ($form === 'cnss_eos_2y') echo eosRender2y($emp, $eosD);
    else echo eosRenderAnnual($emp, $eosD);
?>

<?php elseif ($form === 'cnss_employ2'): // 2-AA تصريح باستخدام أجير + جدول العيال
    $sal = ofLatestSalary($db, $emp['id']);
    $salary = $sal ? cnssSubjectWageLbp($sal, $emp) : 0; // يتبع زرّ الخضوع بملف الأستاذ
    $exW = $sal ? extraWageLbp($sal) : 0; $aid = $sal ? aideCompLbp($sal) : 0;
?>
<div class="official-doc cnss-form rtl" id="ppExportArea">
    <div class="cnss-head">الصندوق الوطني للضمان الاجتماعي</div>
    <div class="cnss-title"><u>تصريح باستخدام أجير</u><br><span style="font-size:12pt;font-weight:600">(يملأ هذا التصريح من قبل صاحب العمل وعلى مسؤوليته)</span></div>
    <div class="doc-section">أ – معلومات خاصة بالمؤسسة</div>
    <div class="info-grid">
        <div class="full"><span class="k">إسم صاحب العمل أو الشركة:</span> <?= fillVal($school['name_ar']) ?></div>
        <div><span class="k">رقم المؤسسة في الصندوق:</span> <?= digitBoxes($school['nssf_employer_number'],8) ?></div>
        <div class="full"><span class="k">عنوان المؤسسة (مكان عمل الأجير):</span> <?= fillVal($school['address']) ?></div>
    </div>
    <div class="doc-section">ب – معلومات خاصة بالأجير</div>
    <div class="fline"><span class="lbl">٣. الجنس :</span> <?= fopt('ذكر',1) ?> <?= fopt('أنثى',2) ?> <span class="lbl">رقمه في الصندوق</span> <?= fval(cnssWithBirthYear($emp['nssf_number'], $emp['birth_date'] ?? '', ''),'g') ?></div>
    <div class="fline"><span class="lbl">٤. اسم الأجير</span> <?= fval($emp['first_name_ar'] ?: $emp['first_name_fr']) ?> <span class="lbl">الشهرة</span> <?= fval($emp['last_name_ar'] ?: $emp['last_name_fr']) ?></div>
    <div class="fline"><span class="lbl">٥. اسم الأب</span> <?= fval($emp['father_name_ar']) ?> <span class="lbl">اسم الأم وشهرتها</span> <?= fval(trim($emp['mother_first_name'].' '.$emp['mother_last_name'])) ?></div>
    <div class="fline"><span class="lbl">٦. تاريخ ومحل الولادة</span> <?= fval(formatDate($emp['birth_date']).' - '.$emp['birth_place']) ?> <span class="lbl">رقم السجل</span> <?= fval($emp['civil_registry_number'],'g') ?></div>
    <div class="fline"><span class="lbl">٧. الوضع العائلي :</span> <?= fopt('أعزب',1,!$isMarried) ?> <?= fopt('متأهل',2,$isMarried) ?> <?= fopt('أرمل',3) ?> <?= fopt('مطلق',4) ?></div>
    <div class="fline"><span class="lbl">٨. محل الإقامة</span> <?= fval($emp['ville']) ?> <span class="lbl">١٠. تاريخ دخول العمل</span> <?= fval(formatDate(shownHireDate($emp)),'g') ?></div>
    <div class="fline"><span class="lbl">دوام العمل :</span> <?= fopt('كامل',1,true) ?> <?= fopt('جزئي',2) ?></div>
    <div class="fline"><span class="lbl">١١. عمل الأجير الحالي</span> <?= fval(cnssOccupationAr($emp)) ?> <span class="lbl">الراتب</span> <?= fval($salary?formatLBP($salary,false):'','g') ?> <span class="lbl">ل.ل</span></div>
    <div class="fline"><span class="lbl">منها الأجر الإضافي</span> <?= fval($exW?formatLBP($exW,false):'—','g') ?> <span class="lbl">ل.ل — ومكافأة ومساعدة</span> <?= fval($aid?formatLBP($aid,false):'—','g') ?> <span class="lbl">ل.ل</span></div>
    <div class="fline"><span class="lbl">١٢. طريقة دفع الأجر :</span> <?= fopt('شهري',1,true) ?> <?= fopt('اسبوعي',2) ?> <?= fopt('يومي',3) ?> <?= fopt('لقاء عمولة',4) ?> <?= fopt('على الإنتاج',5) ?></div>
    <div class="doc-section">تصريح عن أفراد عائلة الأجير للإستفادة من التعويضات العائلية</div>
    <table class="doc-table">
        <thead><tr><th>#</th><th>الأفراد على العاتق</th><th>الإسم والشهرة</th><th>تاريخ ومحل الولادة</th><th>ذكر/أنثى</th></tr></thead>
        <tbody>
        <?php
            $deps = [];
            $deps[] = ['والد/والدة الأجير','',''];
            if ($isMarried) $deps[] = ['زوجة/زوج الأجير','',''];
            for ($c=1;$c<=(int)$emp['number_of_children'];$c++) $deps[] = ['الأولاد على العاتق','',''];
            foreach ($deps as $i=>$d): ?>
            <tr><td><?= $i+1 ?></td><td><?= e($d[0]) ?></td><td><?= fillVal($d[1]) ?></td><td><?= fillVal($d[2]) ?></td><td>&nbsp;</td></tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <div class="sign-row">
        <?= signatureBox('اسم الأجير والتوقيع','','') ?>
        <?= signatureBox('ختم المؤسسة واسم وتوقيع الشخص المسؤول', $school['ville'] ?? 'بيروت', formatDate(date('Y-m-d'))) ?>
    </div>
</div>

<?php elseif ($form === 'cnss_work_detail'): // 2M إفادة عمل — مرض (مفصّلة)
    // 🔴 الأشهر الفعلية الماضية فقط (حتى شهر اليوم) — لا أشهر مستقبلية من سنة مفتوحة للتجهيز
    $rows = $db->prepare("SELECT month, year, base_plus_echelon_lbp, extra_lbp, prime_fixe_lbp, prime_fixe_usd_law, aide_complementaire_lbp
                          FROM monthly_salaries WHERE employee_id=? AND is_calculated=1
                            AND (year * 100 + month) <= ?
                          ORDER BY year DESC, month DESC LIMIT 6");
    $rows->execute([$emp['id'], (int)date('Y') * 100 + (int)date('n')]);
    $paid = array_reverse($rows->fetchAll());
?>
<div class="official-doc cnss-form rtl" id="ppExportArea">
    <div class="cnss-head">الصندوق الوطني للضمان الاجتماعي
        <div class="sub">مديرية ضمان المرض والأمومة</div></div>
    <div class="cnss-title"><u>إفـــادة عمل</u></div>
    <p>إن رب العمل الموقّع أدناه المسؤول عن مؤسسة <?= fillVal($school['name_ar']) ?>
       رقمها في الصندوق <?= fillVal($school['nssf_employer_number']) ?>، يفيد أن الأجير
       <?= fillVal(empFullNameAr($emp)) ?> رقمه في الصندوق <?= fillVal(cnssWithBirthYear($emp['nssf_number'], $emp['birth_date'] ?? '', '')) ?>
       عمل خلال الستة أشهر السابقة للمرض، وفقاً للتوزيع التالي:</p>
    <table class="doc-table" style="max-width:680px;margin:6px auto">
        <thead><tr><th>الشهر</th><th>عدد أيام/أسابيع العمل الفعلي</th><th>الأجر الإضافي</th><th>مكافأة ومساعدة</th><th>الأجر المدفوع (ل.ل)</th></tr></thead>
        <tbody>
        <?php for ($i=0;$i<6;$i++): $p=$paid[$i] ?? null; ?>
            <tr><td><?= $p?monthName($p['month'],'ar').' '.$p['year']:'&nbsp;' ?></td><td>&nbsp;</td><td class="num"><?= $p?extraWageMoney($p,['withCur'=>false]):'' ?></td><td class="num"><?= $p?money(aideCompLbp($p),rowRate($p),['withCur'=>false]):'' ?></td><td class="num"><?= $p?formatLBP(cnssSubjectWageLbp($p,$emp),false):'' ?></td></tr>
        <?php endfor; ?>
        </tbody>
    </table>
    <div class="info-grid" style="margin-top:8px">
        <div><span class="k">انقطع عن العمل بتاريخ:</span> <span class="fill dotted">&nbsp;</span></div>
        <div><span class="k">عاد إلى العمل بتاريخ:</span> <span class="fill dotted">&nbsp;</span></div>
        <div class="full"><?= cbox('إن أجره قد انقطع خلال فترة مرضه') ?><?= cbox('لم ينقطع') ?> &nbsp; <?= cbox('مرضه ناتج عن طارئ عمل') ?><?= cbox('غير ناتج') ?></div>
    </div>
    <div class="sign-row"><?= signatureBox('اسم وتوقيع المسؤول وخاتم المؤسسة', $school['ville'] ?? 'بيروت', formatDate(date('Y-m-d'))) ?></div>
    <div class="doc-note">تاريخ المرض هو تاريخ مرض المضمون نفسه أو تاريخ مرض أحد أفراد عائلته.</div>
</div>

<?php elseif ($form === 'cnss_parent'): // 482 طلب إجراء تحقيق اجتماعي للاستفادة عن الوالد
    $sal = ofLatestSalary($db, $emp['id']);
    $salary = $sal ? $sal['base_plus_echelon_lbp']+$sal['extra_lbp']+$sal['prime_fixe_lbp'] : 0;
?>
<div class="official-doc cnss-form rtl" id="ppExportArea">
    <div class="cnss-head">الصندوق الوطني للضمان الاجتماعي</div>
    <div class="cnss-title"><u>طلب إجراء تحقيق اجتماعي</u><br><span style="font-size:12pt">للاستفادة عن الوالد</span></div>
    <div class="info-grid">
        <div><span class="k">اسم المضمون:</span> <?= fillVal(empFullNameAr($emp)) ?></div>
        <div><span class="k">رقمه في الضمان:</span> <?= fillVal(cnssWithBirthYear($emp['nssf_number'], $emp['birth_date'] ?? '', '')) ?></div>
        <div><span class="k">المؤسسة ورقمها:</span> <?= fillVal($school['name_ar'].' - '.$school['nssf_employer_number']) ?></div>
        <div><span class="k">الأجر الشهري:</span> <?= fillVal($salary?formatLBP($salary):'') ?></div>
        <div><span class="k">اسم الوالد وتاريخ ولادته:</span> <span class="fill dotted" style="min-width:180px">&nbsp;</span></div>
        <div><span class="k">اسم الوالدة وتاريخ ولادتها:</span> <?= fillVal(trim(trim($emp['mother_first_name'].' '.$emp['mother_last_name']) . ((!empty($emp['mother_birth_date']) && $emp['mother_birth_date'] !== '0000-00-00') ? ' — ' . formatDate($emp['mother_birth_date']) : ''))) ?></div><?php /* 👩 (2026-11-05) تاريخ ولادة الأم من الملف */ ?>
        <div class="full"><span class="k">عنوان سكن المضمون:</span> <?= fillVal(empAddress($emp)) ?></div>
        <div class="full"><span class="k">عمل الوالد/الوالدة ومداخيلهما:</span> <span class="fill dotted" style="min-width:260px">&nbsp;</span></div>
    </div>
    <p style="font-size:12pt;margin-top:10px">أتعهّد بأنني معيل لوالدي/لوالدتي، وأفيد على مسؤوليتي بأن جميع المعلومات الواردة أعلاه صحيحة.</p>
    <div class="sign-row"><?= signatureBox('توقيع المضمون','',formatDate(date('Y-m-d'))) ?></div>
    <div class="doc-note">المستندات المرفقة: إفادة عمل من المؤسسة · إخراج قيد عائلي للوالد · إفادة من الإدارات الرسمية · تقرير اللجنة الطبية عند العجز.</div>
</div>

<?php
/* ========================================================================
 *  تقارير إدارية/مالية حديثة
 * ====================================================================== */
elseif ($form === 'payment_list'):
    // كشف الدفع: لائحة الرواتب الصافية للموظفين (لشهر) — للدفع/التحويل المصرفي + توقيع
    $stmt = $db->prepare("SELECT " . empTypeAtSql('e.') . " AS employee_type, e.employee_code, e.first_name_ar, e.last_name_ar, e.father_name_ar, e.father_name_fr, e.first_name_fr, e.last_name_fr,
                                 e.nssf_number, e.birth_date, ms.base_salary_lbp, ms.base_plus_echelon_lbp, ms.exchange_rate, ms.net_salary_lbp, ms.total_due_lbp, ms.family_allowance_lbp, ms.transport_lbp,
                                 ms.extra_lbp, ms.prime_fixe_lbp, ms.prime_fixe_usd_law, ms.aide_complementaire_lbp
                          FROM monthly_salaries ms JOIN employees e ON e.id=ms.employee_id
                          WHERE ms.month=? AND ms.year=? AND e.is_deleted=0 AND (ms.base_plus_echelon_lbp > 0 OR ms.net_salary_lbp > 0 OR ms.total_due_lbp > 0)" . $ofMonthFilter . $ofEmpFilter . " AND" . schoolScopeWhere('e.school_id') . "
                          ORDER BY FIELD(" . empTypeAtSql('e.') . ",'enseignant_titulaire','enseignant_contractuel','employe'), REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(COALESCE(NULLIF(e.first_name_ar,''),e.first_name_fr),'أ','ا'),'إ','ا'),'آ','ا'),'ى','ي'),'ة','ه'), REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(COALESCE(NULLIF(e.last_name_ar,''),e.last_name_fr),'أ','ا'),'إ','ا'),'آ','ا'),'ى','ي'),'ة','ه'), e.id");
    $stmt->execute(array_merge([$month, $year], $ofMonthParams));
    $rows = $stmt->fetchAll();
    $tNet=0; $tDue=0; $tEx=0; $tAi=0; $tBase=0; $tTrans=0;
?>
    <form method="get" class="card no-print">
        <input type="hidden" name="form" value="payment_list">
        <div class="card-body form-row cols-3">
            <div class="form-group mb-0"><label class="form-label">Mois / الشهر</label><select name="month" class="form-select"><?php for($m=1;$m<=12;$m++): ?><option value="<?=$m?>" <?=$m===$month?'selected':''?>><?=monthName($m,'ar')?></option><?php endfor; ?></select></div>
            <div class="form-group mb-0"><label class="form-label">Année / السنة</label><input type="number" name="year" class="form-control" value="<?= $year ?>"></div>
            <div class="form-group mb-0"><label class="form-label">&nbsp;</label><button class="btn btn-primary w-100"><i class="fas fa-search"></i> Afficher / عرض</button></div>
        </div>
    </form>
<div class="official-doc <?= $ofDir ?> land-report" id="ppExportArea" dir="<?= $ofDir ?>" style="max-width:100%">
    <?= schoolLetterhead($school) ?>
    <div class="doc-title">كشف الدفع — رواتب <?= monthName($month,'ar').' '.$year ?></div><?= rateSubtitle($month, $year) ?>
    <table class="doc-table">
        <thead><tr><th>#</th><th>الرمز</th><th>الاسم والشهرة</th><th>رقم الضمان</th><th>أساس الراتب</th><?= extraAideHeads('', $rows, $month, $year) ?><th style="background:#4338ca">الراتب المركّب<br><small style="font-weight:400"><?= e(salaryCompLabel()) ?></small><?= rateHead('mkt', $month, $year) ?></th><?= transportHead() ?><th>الصافي (ل.ل)<?= rateHead('mkt', $month, $year) ?></th><?= netFamHead('', 'الصافي + التعويض العائلي (ل.ل)' . rateHead('mkt', $month, $year)) ?><?= dueHead('', 'الإجمالي المتوجب (ل.ل)' . rateHead('mkt', $month, $year)) ?><th>التوقيع بالاستلام</th></tr></thead>
        <tbody>
        <?php
        $zP = ['base'=>0,'ex'=>0,'ai'=>0,'trans'=>0,'net'=>0,'fam'=>0,'due'=>0,'ex_usd'=>0.0,'ai_usd'=>0.0,'trans_usd'=>0.0,'composed'=>0,'composed_usd'=>0.0,'base_usd'=>0.0,'net_usd'=>0.0,'fam_usd'=>0.0,'due_usd'=>0.0]; $G = $zP;
        $drawTotal = function($label,$a,$isGrand){
            $bg=$isGrand?'':'background:#e0e7ff;'; $cls=$isGrand?'total-row':'subtotal-row'; ?>
            <tr class="<?= $cls ?>" style="<?= $bg ?>font-weight:700"><td colspan="4" style="text-align:right"><?= e($label) ?></td>
                <td class="num"><?= dualLaw($a['base'],$a['base_usd'],false) ?></td>
                <?= extraAideTotalCells($a['ex'],$a['ex_usd'],$a['ai'],$a['ai_usd']) ?>
                <td class="num" style="background:#eef2ff"><strong><?= dualFromUsd($a['composed'],$a['composed_usd'],false) ?></strong></td>
                <?= transportTotalCell($a['trans'],$a['trans_usd']) ?>
                <td class="num"><?= dualFromUsd($a['net'],$a['net_usd'],false) ?></td><?= netFamTotalCell($a['net'] + $a['fam'], $a['net_usd'] + $a['fam_usd']) ?><?= dueTotalCell($a['due'], $a['due_usd']) ?><td></td>
            </tr>
        <?php };
        $nn=0; $curCat=null; $sub=$zP;
        foreach ($rows as $r):
            $cat=$r['employee_type'];
            if ($cat !== $curCat):
                if ($curCat !== null) $drawTotal('مجموع '.empCategoryTitle($curCat), $sub, false);
                $sub=$zP; $curCat=$cat;
                ?><tr class="cat-row"><td colspan="<?= 8 + compColsCount() + dueColsCount() + netFamColsCount() ?>" style="text-align:right;font-weight:700;background:#dbeafe"><?= e(empCategoryTitle($cat)) ?></td></tr><?php
            endif;
            $rRate=rowRate($r);
            $add=['base'=>(int)$r['base_salary_lbp'],'ex'=>extraWageLbp($r),'ai'=>aideCompLbp($r),'trans'=>(int)$r['transport_lbp'],'net'=>(int)$r['net_salary_lbp'],'fam'=>(int)$r['family_allowance_lbp'],'due'=>dueShownLbp($r),
                  'ex_usd'=>extraWageUsd($r),'ai_usd'=>lbpToUsd(aideCompLbp($r),$rRate),'trans_usd'=>lbpToUsd((int)$r['transport_lbp'],$rRate),
                  'composed'=>composedSalaryLbp($r),'composed_usd'=>composedSalaryUsd($r),
                  'base_usd'=>0.0,'net_usd'=>lbpToUsd((int)$r['net_salary_lbp'],$rRate),'fam_usd'=>lbpToUsd((int)$r['family_allowance_lbp'],$rRate),'due_usd'=>lbpToUsd(dueShownLbp($r),$rRate)];
            foreach ($add as $k=>$v){ $G[$k]+=$v; $sub[$k]+=$v; } ?>
            <tr>
                <td><?= ++$nn ?></td>
                <td><?= e($r['employee_code']) ?></td>
                <td style="text-align:right"><?= ofStateNameCell($r) ?></td>
                <td><?= e(cnssWithBirthYear($r['nssf_number'], $r['birth_date'] ?? '', '')) ?></td>
                <td class="num"><?= moneyLaw($r['base_salary_lbp'], ['withCur'=>false]) ?></td>
                <?= extraAideCells($r) ?>
                <td class="num" style="background:#eef2ff"><strong><?= dualFromUsd(composedSalaryLbp($r), composedSalaryUsd($r), false) ?></strong></td>
                <?= transportCell($r) ?>
                <td class="num"><?= money($r['net_salary_lbp'], $rRate, ['withCur'=>false]) ?></td>
                <?= netFamCell($r) ?>
                <?= dueCell($r, true, true) ?>
                <td style="min-width:90px">&nbsp;</td>
            </tr>
        <?php endforeach;
        if ($rows && $curCat !== null) $drawTotal('مجموع '.empCategoryTitle($curCat), $sub, false);
        if(!$rows): ?><tr><td colspan="<?= 8 + compColsCount() + dueColsCount() + netFamColsCount() ?>" class="text-center">لا توجد رواتب محسوبة لهذا الشهر</td></tr><?php endif; ?>
        </tbody>
        <?php if ($rows): ?><tfoot><?php $drawTotal('المجموع العام ('.count($rows).' موظف)', $G, true); ?></tfoot><?php endif; ?>
    </table>
    <div class="sign-row"><?= signatureBox('أمين الصندوق / المحاسب', $school['ville'] ?? '', formatDate(date('Y-m-d'))) ?><?= signatureBox('توقيع المدير وخاتم المدرسة','','') ?></div>
</div>

<?php elseif ($form === 'full_register'):
    // جميع الأساتذة — كشف شامل بالكلفة (مطابق p5): لكل أستاذ الراتب + مساهمات المؤسسة + الكلفة
    $stmt = $db->prepare("SELECT e.school_id, " . empTypeAtSql('e.') . " AS employee_type, e.first_name_ar, e.last_name_ar, e.father_name_ar, e.father_name_fr, e.first_name_fr, e.last_name_fr,
                                 e.hours_per_week, " . familyDedSelectCols('e') . ", ms.*
                          FROM monthly_salaries ms JOIN employees e ON e.id=ms.employee_id
                          WHERE ms.month=? AND ms.year=? AND e.is_deleted=0 AND (ms.base_plus_echelon_lbp > 0 OR ms.net_salary_lbp > 0 OR ms.total_due_lbp > 0)" . $ofMonthFilter . $ofEmpFilter . " AND" . schoolScopeWhere('e.school_id') . "
                          ORDER BY e.school_id, FIELD(" . empTypeAtSql('e.') . ",'enseignant_titulaire','enseignant_contractuel','employe'), REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(COALESCE(NULLIF(e.first_name_ar,''),e.first_name_fr),'أ','ا'),'إ','ا'),'آ','ا'),'ى','ي'),'ة','ه'), REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(COALESCE(NULLIF(e.last_name_ar,''),e.last_name_fr),'أ','ا'),'إ','ا'),'آ','ا'),'ى','ي'),'ة','ه'), e.id");
    $stmt->execute(array_merge([$month, $year], $ofMonthParams));
    $rows = $stmt->fetchAll();
    $multiS = (count(activeSchoolIds()) !== 1);
    // 👨‍👩‍👧 عمودا التنزيل العائلي (حصّة الشهر) والخاضع بعد حسمه قبل ضريبة الدخل (الثلاثية الملزمة — 2026-09-15)
    $T = ['base'=>0,'ech'=>0,'bpe'=>0,'extra'=>0,'aide'=>0,'cnss8'=>0,'eoc6'=>0,'eos85'=>0,'fam6'=>0,'fam'=>0,'trans'=>0,'fded'=>0,'txb'=>0,'tax'=>0,'cost'=>0];
?>
    <form method="get" class="card no-print">
        <input type="hidden" name="form" value="full_register">
        <div class="card-body form-row cols-3">
            <div class="form-group mb-0"><label class="form-label">Mois / الشهر</label><select name="month" class="form-select"><?php for($m=1;$m<=12;$m++): ?><option value="<?=$m?>" <?=$m===$month?'selected':''?>><?=monthName($m,'ar')?></option><?php endfor; ?></select></div>
            <div class="form-group mb-0"><label class="form-label">Année / السنة</label><input type="number" name="year" class="form-control" value="<?= $year ?>"></div>
            <div class="form-group mb-0"><label class="form-label">&nbsp;</label><button class="btn btn-primary w-100"><i class="fas fa-search"></i> Afficher / عرض</button></div>
        </div>
    </form>
<div class="official-doc <?= $ofDir ?> land-report" id="ppExportArea" dir="<?= $ofDir ?>" style="max-width:100%">
    <?php if (!$multiS) echo schoolLetterhead($school); ?>
    <div class="doc-title">جميع الأساتذة — كشف شامل بالرواتب وكلفة المؤسسة</div><?= rateSubtitle(null, null, true) ?>
    <div style="text-align:center;font-size:12pt;margin-bottom:8px"><?= monthName($month,'ar').' '.$year ?></div>
    <table class="doc-table">
        <thead><tr>
            <th>#</th><?php if ($multiS): ?><th>المدرسة</th><?php endif; ?>
            <th>اسم الأستاذ</th><th>عدد الساعات</th><th>أساس الراتب</th><th>درجة وتدرّج</th><th>الراتب بعد التدرّج<?= rateHead('law') ?></th>
            <?= extraAideHeads('', $rows, $month, $year) ?>
            <th style="background:#4338ca">الراتب المركّب<br><small style="font-weight:400"><?= e(salaryCompLabel()) ?></small><?= rateHead('mkt', $month, $year) ?></th>
            <th>مساهمة الضمان<?= contribHead('cnss_employer_rate', $month, $year) ?></th><th>صندوق التعويضات<?= contribHead('eoc_employer_rate', $month, $year) ?></th><th>نهاية الخدمة<?= contribHead('end_of_service_rate', $month, $year) ?></th><th>تعويضات عائلية<?= contribHead('family_compensation_rate', $month, $year) ?></th>
            <th>التعويضات العائلية</th><?= transportHead() ?><?= familyDedHeads() ?><th>ضريبة الدخل</th><th>الكلفة على المؤسسة<?= rateHead('mkt', $month, $year) ?></th>
        </tr></thead>
        <tbody>
        <?php
        $zeroT = array_fill_keys(array_keys($T), 0); $csLbl = $multiS?4:3;
        foreach (['extra_usd','aide_usd','trans_usd','composed','composed_usd','base_usd','ech_usd','bpe_usd','cnss8_usd','eoc6_usd','eos85_usd','fam6_usd','fam_usd','fded_usd','txb_usd','tax_usd','cost_usd'] as $uk) { $zeroT[$uk]=0.0; if(!isset($T[$uk])) $T[$uk]=0.0; }
        $drawTotal = function($label,$a,$isGrand) use ($csLbl){
            $bg=$isGrand?'':'background:#e0e7ff;'; $cls=$isGrand?'total-row':'subtotal-row'; ?>
            <tr class="<?= $cls ?>" style="<?= $bg ?>font-weight:700"><td colspan="<?= $csLbl ?>" style="text-align:right"><?= e($label) ?></td>
                <td class="num"><?= dualLaw($a['base'],$a['base_usd'],false) ?></td><td class="num"><?= dualLaw($a['ech'],$a['ech_usd'],false) ?></td><td class="num"><?= dualLaw($a['bpe'],$a['bpe_usd'],false) ?></td>
                <?= extraAideTotalCells($a['extra'],$a['extra_usd'],$a['aide'],$a['aide_usd']) ?>
                <td class="num" style="background:#eef2ff"><strong><?= dualFromUsd($a['composed'],$a['composed_usd'],false) ?></strong></td>
                <td class="num"><?= dualFromUsd($a['cnss8'],$a['cnss8_usd'],false) ?></td><td class="num"><?= dualFromUsd($a['eoc6'],$a['eoc6_usd'],false) ?></td>
                <td class="num"><?= dualFromUsd($a['eos85'],$a['eos85_usd'],false) ?></td><td class="num"><?= dualFromUsd($a['fam6'],$a['fam6_usd'],false) ?></td>
                <td class="num"><?= dualFromUsd($a['fam'],$a['fam_usd'],false) ?></td><?= transportTotalCell($a['trans'],$a['trans_usd']) ?>
                <td class="num"><?= dualFromUsd($a['fded'],$a['fded_usd'],false) ?></td><td class="num"><?= dualFromUsd($a['txb'],$a['txb_usd'],false) ?></td><td class="num"><?= dualFromUsd($a['tax'],$a['tax_usd'],false) ?></td>
                <td class="num"><strong><?= dualFromUsd($a['cost'],$a['cost_usd'],false) ?></strong></td>
            </tr>
        <?php };
        $nn=0; $curCat=null; $sub=$zeroT;
        foreach ($rows as $r):
            $cat=$r['employee_type'];
            if ($cat !== $curCat):
                if ($curCat !== null) $drawTotal('مجموع '.empCategoryTitle($curCat), $sub, false);
                $sub=$zeroT; $curCat=$cat;
                ?><tr class="cat-row"><td colspan="<?= ($multiS?17:16) + compColsCount() ?>" style="text-align:right;font-weight:700;background:#dbeafe"><?= e(empCategoryTitle($cat)) ?></td></tr><?php
            endif;
            $cost = (int)$r['base_plus_echelon_lbp'] + (int)$r['extra_lbp'] + (int)$r['prime_fixe_lbp'] + (int)$r['aide_complementaire_lbp']
                  + (int)$r['family_allowance_lbp'] + (int)$r['transport_lbp']
                  + (int)$r['school_cnss_8_lbp'] + (int)$r['school_eoc_6_lbp'] + (int)$r['school_end_of_service_8_5_lbp'] + (int)$r['school_family_comp_6_lbp']
                  - hiddenCompsLbp($r, true); // الكلفة المعروضة = مجموع الأعمدة الظاهرة فقط (زرّ «الراتب يشمل»)
            $rRate=rowRate($r);
            $frFded = familyDedMonthShare($r, (int)$month, (int)$year); // حصّة الشهر من التنزيل العائلي (المصدر الواحد)
            $add=['base'=>(int)$r['base_salary_lbp'],'ech'=>(int)$r['echelon_value_lbp'],'bpe'=>(int)$r['base_plus_echelon_lbp'],'extra'=>extraWageLbp($r),'aide'=>aideCompLbp($r),'cnss8'=>(int)$r['school_cnss_8_lbp'],'eoc6'=>(int)$r['school_eoc_6_lbp'],'eos85'=>(int)$r['school_end_of_service_8_5_lbp'],'fam6'=>(int)$r['school_family_comp_6_lbp'],'fam'=>(int)$r['family_allowance_lbp'],'trans'=>(int)$r['transport_lbp'],'fded'=>$frFded,'txb'=>taxableAfterFamilyDed($r, $frFded),'tax'=>(int)$r['income_tax_lbp'],'cost'=>$cost,
                  'extra_usd'=>extraWageUsd($r),'aide_usd'=>lbpToUsd(aideCompLbp($r),$rRate),'trans_usd'=>lbpToUsd((int)$r['transport_lbp'],$rRate),
                  'composed'=>composedSalaryLbp($r),'composed_usd'=>composedSalaryUsd($r)];
            foreach (['cnss8','eoc6','eos85','fam6','fam','fded','txb','tax','cost'] as $uk) $add[$uk.'_usd'] = lbpToUsd((float)$add[$uk], $rRate);
            foreach (['base','ech','bpe'] as $uk) $add[$uk.'_usd'] = lawUsdRow($r, $uk, $add[$uk]); // 📄 كما بالبطاقة // دولار القانون ÷1500
            foreach ($add as $k=>$v){ $T[$k]+=$v; $sub[$k]+=$v; } ?>
            <tr>
                <td><?= ++$nn ?></td>
                <?php if ($multiS): ?><td><small><?= e(schoolNameById($r['school_id'],'ar')) ?></small></td><?php endif; ?>
                <td style="text-align:right"><?= ofStateNameCell($r) ?></td>
                <td><?= rtrim(rtrim((string)$r['hours_per_week'],'0'),'.') ?></td>
                <td class="num"><?= moneyLaw($r['base_salary_lbp'], ['withCur'=>false]) ?></td>
                <td class="num"><?= moneyLaw($r['echelon_value_lbp'], ['withCur'=>false]) ?></td>
                <td class="num"><?= moneyLaw($r['base_plus_echelon_lbp'], ['withCur'=>false], $r, 'bpe') ?></td>
                <?= extraAideCells($r) ?>
                <td class="num" style="background:#eef2ff"><strong><?= dualFromUsd(composedSalaryLbp($r), composedSalaryUsd($r), false) ?></strong></td>
                <td class="num"><?= money($r['school_cnss_8_lbp'], $rRate, ['withCur'=>false]) ?></td>
                <td class="num"><?= money($r['school_eoc_6_lbp'], $rRate, ['withCur'=>false]) ?></td>
                <td class="num"><?= money($r['school_end_of_service_8_5_lbp'], $rRate, ['withCur'=>false]) ?></td>
                <td class="num"><?= money($r['school_family_comp_6_lbp'], $rRate, ['withCur'=>false]) ?></td>
                <td class="num"><?= money($r['family_allowance_lbp'], $rRate, ['withCur'=>false]) ?></td>
                <?= transportCell($r) ?>
                <td class="num"><?= money($add['fded'], $rRate, ['withCur'=>false]) ?></td>
                <td class="num"><?= money($add['txb'], $rRate, ['withCur'=>false]) ?></td>
                <td class="num"><?= money($r['income_tax_lbp'], $rRate, ['withCur'=>false]) ?></td>
                <td class="num"><strong><?= money($cost, $rRate, ['withCur'=>false]) ?></strong></td>
            </tr>
        <?php endforeach;
        if ($rows && $curCat !== null) $drawTotal('مجموع '.empCategoryTitle($curCat), $sub, false);
        if(!$rows): ?><tr><td colspan="<?= ($multiS?17:16) + compColsCount() ?>" class="text-center">لا توجد رواتب محسوبة لهذا الشهر</td></tr><?php endif; ?>
        </tbody>
        <?php if ($rows): ?><tfoot><?php $drawTotal('المجموع العام ('.count($rows).')', $T, true); ?></tfoot><?php endif; ?>
    </table>
    <div class="sign-row"><?= signatureBox('المحاسب', '', '') ?><?= signatureBox('المدير', $school['ville'] ?? '', formatDate(date('Y-m-d'))) ?></div>
</div>

<?php elseif ($form === 'employer_cost'):
    // كلفة المؤسسة الإجمالية: الراتب + كل مساهمات رب العمل (لسنة دراسية)
    $q = $db->prepare("SELECT
            SUM(base_plus_echelon_lbp+extra_lbp+prime_fixe_lbp+aide_complementaire_lbp) gross,
            SUM(base_salary_lbp) baseS, SUM(base_plus_echelon_lbp) bpe,
            SUM(extra_lbp+prime_fixe_lbp) extraWage, SUM(aide_complementaire_lbp) aideC,
            SUM(family_allowance_lbp) family, SUM(transport_lbp) transport,
            SUM(school_cnss_8_lbp) cnss8, SUM(school_eoc_6_lbp) eoc6,
            SUM(school_family_comp_6_lbp) fam6, SUM(school_end_of_service_8_5_lbp) eos85,
            SUM(income_tax_lbp) tax, SUM(cnss_amount_lbp) cnssEmp, SUM(caisse_amount_lbp) eocEmp,
            SUM(net_salary_lbp) net, COUNT(DISTINCT ms.employee_id) n,
            0 baseS_usd,
            SUM(CASE WHEN " . pctLawHolderInSql((string)($schoolYear ?? $sy ?? activeSchoolYear()), 'employee_id') . " THEN " . lawUsdSql('base_plus_echelon_lbp') . " ELSE 0 END) bpe_usd,
            SUM(FLOOR(base_plus_echelon_lbp/NULLIF(exchange_rate,0))) bpe_usd_mkt,
            SUM(" . extraWageUsdSql('') . ") extraWage_usd,
            SUM(FLOOR(aide_complementaire_lbp/NULLIF(exchange_rate,0))) aideC_usd,
            SUM(FLOOR(family_allowance_lbp/NULLIF(exchange_rate,0))) family_usd,
            SUM(FLOOR(transport_lbp/NULLIF(exchange_rate,0))) transport_usd,
            SUM(FLOOR(school_cnss_8_lbp/NULLIF(exchange_rate,0))) cnss8_usd,
            SUM(FLOOR(school_eoc_6_lbp/NULLIF(exchange_rate,0))) eoc6_usd,
            SUM(FLOOR(school_family_comp_6_lbp/NULLIF(exchange_rate,0))) fam6_usd,
            SUM(FLOOR(school_end_of_service_8_5_lbp/NULLIF(exchange_rate,0))) eos85_usd
        FROM monthly_salaries ms JOIN employees e ON e.id=ms.employee_id
        WHERE e.is_deleted=0" . $ofYearFilter . $ofEmpFilter . " AND ms.school_year=? AND " . schoolScopeWhere('ms.school_id'));
    $q->execute(array_merge($ofYearParams, [$schoolYear])); $g = $q->fetch();
    // 🎁 (2026-10-18 قراره) شهر التعويض (13) كما على البطاقة: يُضاف إلى الرواتب (بعد التدرّج/الإضافي/المكافأة) والصافي — بلا أي مساهمة أو محسوم
    $m13Sum = ['bpe' => 0, 'extra' => 0, 'aide' => 0, 'net' => 0, 'bpe_usd' => 0, 'extra_usd' => 0, 'aide_usd' => 0, 'n' => 0];
    if (m13InReports()) {
        require_once __DIR__ . '/../includes/annual_slip_data.php';
        $stE13 = $db->prepare("SELECT DISTINCT ms.employee_id FROM monthly_salaries ms JOIN employees e ON e.id=ms.employee_id WHERE e.is_deleted=0" . $ofYearFilter . $ofEmpFilter . " AND ms.school_year=? AND " . schoolScopeWhere('ms.school_id'));
        $stE13->execute(array_merge($ofYearParams, [$schoolYear])); $in13 = array_flip(array_map('intval', $stE13->fetchAll(PDO::FETCH_COLUMN)));
        foreach (thirteenthMonthByEmployee($db, (string)$schoolYear) as $eid13 => $x13) {
            if (!isset($in13[$eid13])) continue;
            $m13Sum['n']++; foreach (['bpe', 'extra', 'aide', 'net', 'bpe_usd', 'extra_usd', 'aide_usd'] as $k13) $m13Sum[$k13] += $x13[$k13];
        }
        $g['baseS'] = (int)($g['baseS'] ?? 0) + $m13Sum['bpe'];   // كالبطاقة: أساس شهر 13 = بعد التدرّج (بلا قفزة درجة)
        $g['bpe'] = (int)($g['bpe'] ?? 0) + $m13Sum['bpe']; $g['extraWage'] = (int)($g['extraWage'] ?? 0) + $m13Sum['extra']; $g['aideC'] = (int)($g['aideC'] ?? 0) + $m13Sum['aide']; $g['net'] = (int)($g['net'] ?? 0) + $m13Sum['net'];
        $g['bpe_usd_mkt'] = (float)($g['bpe_usd_mkt'] ?? 0) + $m13Sum['bpe_usd']; $g['extraWage_usd'] = (float)($g['extraWage_usd'] ?? 0) + $m13Sum['extra_usd']; $g['aideC_usd'] = (float)($g['aideC_usd'] ?? 0) + $m13Sum['aide_usd'];
    }
    $fam=(int)($g['family']??0); $trans=(int)($g['transport']??0);
    $cnss8=(int)($g['cnss8']??0); $eoc6=(int)($g['eoc6']??0); $fam6=(int)($g['fam6']??0); $eos85=(int)($g['eos85']??0);
    $famU=(float)($g['family_usd']??0); $transU=(float)($g['transport_usd']??0);
    $cnss8U=(float)($g['cnss8_usd']??0); $eoc6U=(float)($g['eoc6_usd']??0); $fam6U=(float)($g['fam6_usd']??0); $eos85U=(float)($g['eos85_usd']??0);
    $employerCharges = $cnss8+$eoc6+$fam6+$eos85;
    $employerChargesU = $cnss8U+$eoc6U+$fam6U+$eos85U;
    // «الأرقام تركب» + زرّ «الراتب يشمل»: الإجمالي والكلفة = مجموع البنود الظاهرة فقط
    $gross = (int)($g['bpe']??0)
           + (salaryCompHas('extra') ? (int)($g['extraWage']??0) : 0)
           + (salaryCompHas('aide')  ? (int)($g['aideC']??0) : 0);
    $grossU = (float)($g['bpe_usd_mkt']??0) // الإجمالي بسعر الشهر (bpe_usd = دولار القانون لسطر «منها: الراتب بعد التدرّج» فقط)
            + (salaryCompHas('extra') ? (float)($g['extraWage_usd']??0) : 0)
            + (salaryCompHas('aide')  ? (float)($g['aideC_usd']??0) : 0);
    $totalCost = $gross+$fam+(salaryCompHas('transport') ? $trans : 0)+$employerCharges;
    $totalCostU = $grossU+$famU+(salaryCompHas('transport') ? $transU : 0)+$employerChargesU;
    $grossParts = ['أساسي + درجة'];
    if (salaryCompHas('extra')) $grossParts[] = 'إضافي';
    if (salaryCompHas('aide'))  $grossParts[] = 'مكافآت';
    $lines = [
        ['الرواتب الإجمالية (' . implode(' + ', $grossParts) . ')', $gross, false, $grossU],
        ['— منها: أساس الراتب', (int)($g['baseS']??0), true, (float)($g['baseS_usd']??0)],
        ['— منها: الراتب بعد التدرّج', (int)($g['bpe']??0), true, (float)($g['bpe_usd']??0)],
    ];
    if (salaryCompHas('extra')) $lines[] = ['— منها: الأجر الإضافي', (int)($g['extraWage']??0), true, (float)($g['extraWage_usd']??0)];
    if (salaryCompHas('aide'))  $lines[] = ['— منها: مكافأة ومساعدة', (int)($g['aideC']??0), true, (float)($g['aideC_usd']??0)];
    if ($m13Sum['n'] > 0) $lines[] = ['— منها: شهر التعويض (13) لـ' . $m13Sum['n'] . ' — بلا محسومات ولا مساهمات', $m13Sum['bpe'] + (salaryCompHas('extra') ? $m13Sum['extra'] : 0) + (salaryCompHas('aide') ? $m13Sum['aide'] : 0), true, (float)($m13Sum['bpe_usd'] + (salaryCompHas('extra') ? $m13Sum['extra_usd'] : 0) + (salaryCompHas('aide') ? $m13Sum['aide_usd'] : 0))];
    $lines[] = ['التعويضات العائلية', $fam, false, $famU];
    if (salaryCompHas('transport')) $lines[] = ['تعويضات النقل', $trans, false, $transU];
    $lines = array_merge($lines, [
        ['— مساهمة المؤسسة بالضمان (٨٪ مرض)', $cnss8, true, $cnss8U],
        ['— مساهمة المؤسسة بنهاية الخدمة (٨.٥٪)', $eos85, true, $eos85U],
        ['— مساهمة المؤسسة بالتعويضات العائلية (٦٪)', $fam6, true, $fam6U],
        ['— مساهمة المؤسسة بصندوق التعويضات (٦٪)', $eoc6, true, $eoc6U],
        ['مجموع مساهمات المؤسسة', $employerCharges, false, $employerChargesU],
        ['الكلفة الإجمالية على المؤسسة', $totalCost, false, $totalCostU],
    ]);
?>
<div class="official-doc <?= $ofDir ?>" id="ppExportArea" dir="<?= $ofDir ?>">
    <?= schoolLetterhead($school) ?>
    <div class="doc-title">كلفة المؤسسة الإجمالية — للعام الدراسي <?= e($schoolYear) ?></div><?= rateSubtitle(null, null, true, null, false) ?>
    <div class="kv">عدد الموظفين المشمولين: <strong><?= (int)($g['n']??0) ?></strong></div>
    <table class="doc-table" style="max-width:620px;margin:14px auto">
        <thead><tr><th>البيان</th><th>المبلغ</th></tr></thead>
        <tbody>
        <?php foreach ($lines as $ln): $isTot = ($ln[0]==='مجموع مساهمات المؤسسة' || $ln[0]==='الكلفة الإجمالية على المؤسسة'); ?>
            <tr class="<?= $isTot?'total-row':'' ?>"><td style="text-align:right;<?= $ln[2]?'padding-right:24px;color:#475569':'' ?>"><?= e($ln[0]) ?></td><td class="num"><?= (strpos($ln[0], 'أساس الراتب') !== false || strpos($ln[0], 'الراتب بعد التدرّج') !== false) ? dualLaw($ln[1], $ln[3] ?? 0.0, false) : dualFromUsd($ln[1], $ln[3] ?? 0.0, false) ?></td></tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <div class="doc-note">الكلفة الإجمالية = الرواتب + التعويضات العائلية<?= salaryCompHas('transport') ? ' + النقل' : '' ?> + كل مساهمات المؤسسة (الضمان + نهاية الخدمة + العائلية + صندوق التعويضات) — البنود بحسب زرّ «الراتب يشمل».</div>
    <div class="sign-row"><?= signatureBox('المحاسب', '', '') ?><?= signatureBox('المدير', $school['ville'] ?? '', formatDate(date('Y-m-d'))) ?></div>
</div>

<?php elseif ($form === 'staff_stats'):
    // إحصاءات الموظفين: توزيع حسب النوع/الشهادة/الحالة + متوسط الدرجة
    [$yf,$yp] = yearEmploymentFilter(activeSchoolYear());
    $byType = $db->prepare("SELECT " . empTypeAtSql('') . " t, COUNT(*) c FROM employees WHERE is_deleted=0 AND " . schoolScopeWhere('school_id') . $yf . $ofEmpFilterPlain . " GROUP BY " . empTypeAtSql('') . "");
    $byType->execute($yp); $types = $byType->fetchAll();
    $byStatus = $db->prepare("SELECT status s, COUNT(*) c FROM employees WHERE is_deleted=0 AND " . schoolScopeWhere('school_id') . $yf . $ofEmpFilterPlain . " GROUP BY status");
    $byStatus->execute($yp); $statuses = $byStatus->fetchAll();
    $byDip = $db->prepare("SELECT COALESCE(NULLIF(diploma,''),'(غير محدد)') d, COUNT(*) c FROM employees WHERE is_deleted=0 AND " . schoolScopeWhere('school_id') . $yf . $ofEmpFilterPlain . " GROUP BY diploma ORDER BY c DESC");
    $byDip->execute($yp); $dips = $byDip->fetchAll();
    $totQ = $db->prepare("SELECT COUNT(*) n FROM employees WHERE is_deleted=0 AND " . schoolScopeWhere('school_id') . $yf . $ofEmpFilterPlain);
    $totQ->execute($yp); $totN = (int)$totQ->fetchColumn();
?>
<div class="official-doc rtl" id="ppExportArea">
    <?= schoolLetterhead($school) ?>
    <div class="doc-title">إحصاءات الموظفين — <?= e(activeSchoolYear()==='all'?'كل السنين':activeSchoolYear()) ?></div>
    <div class="kv" style="font-size:12pt;margin-bottom:14px">العدد الإجمالي: <strong><?= $totN ?></strong></div>
    <div class="form-row cols-3">
        <div>
            <div class="doc-section">حسب الفئة</div>
            <table class="doc-table"><thead><tr><th>الفئة</th><th>العدد</th></tr></thead><tbody>
            <?php foreach ($types as $r): ?><tr><td><?= e(employeeTypeLabel($r['t'],'ar')) ?></td><td><?= (int)$r['c'] ?></td></tr><?php endforeach; ?>
            </tbody></table>
        </div>
        <div>
            <div class="doc-section">حسب الحالة</div>
            <table class="doc-table"><thead><tr><th>الحالة</th><th>العدد</th></tr></thead><tbody>
            <?php foreach ($statuses as $r): $sl=employeeStatusLabel($r['s'],'ar'); ?><tr><td><?= e($sl['label']) ?></td><td><?= (int)$r['c'] ?></td></tr><?php endforeach; ?>
            </tbody></table>
        </div>
        <div>
            <div class="doc-section">حسب الشهادة</div>
            <table class="doc-table"><thead><tr><th>الشهادة</th><th>العدد</th></tr></thead><tbody>
            <?php foreach ($dips as $r): ?><tr><td><?= e(diplomaLabel($r['d'],'ar')) ?></td><td><?= (int)$r['c'] ?></td></tr><?php endforeach; ?>
            </tbody></table>
        </div>
    </div>
    <div class="sign-row"><?= signatureBox('المدير', $school['ville'] ?? '', formatDate(date('Y-m-d'))) ?></div>
</div>

<?php elseif ($form === 'general_info'):
    // معلومات عامة عن الموظفين (مطابق Ecole.exe — p13)
    [$yf,$yp] = yearEmploymentFilter(activeSchoolYear());
    $q = $db->prepare("SELECT * FROM employees WHERE is_deleted=0 AND " . schoolScopeWhere('school_id') . $yf . $ofEmpFilterPlain . "
                       ORDER BY FIELD(" . empTypeAtSql('') . ",'enseignant_titulaire','enseignant_contractuel','employe'), REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(COALESCE(NULLIF(first_name_ar,''),first_name_fr),'أ','ا'),'إ','ا'),'آ','ا'),'ى','ي'),'ة','ه'), REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(COALESCE(NULLIF(last_name_ar,''),last_name_fr),'أ','ا'),'إ','ا'),'آ','ا'),'ى','ي'),'ة','ه'), id");
    $q->execute($yp); $rows = $q->fetchAll();
    $today = new DateTime();
?>
<div class="official-doc rtl land-report" id="ppExportArea" style="max-width:100%">
    <?= schoolLetterhead($school) ?>
    <div class="doc-title">معلومات عامة عن الموظفين — <?= e(activeSchoolYear()==='all'?'كل السنين':activeSchoolYear()) ?></div><?= rateSubtitle(null, null, true, null, false) ?>
    <table class="doc-table">
        <thead><tr>
            <th>#</th><th>الإسم والشهرة</th><th>تاريخ الولادة</th><th>العمر</th>
            <th>تاريخ الدخول</th><th>تاريخ الترك</th><th>رقم الصندوق</th><th>الرقم المالي</th><th>الراتب<?php if (compColsCount()): ?><br><small style="font-weight:400"><?= e(salaryCompLabel()) ?></small><?php endif; ?></th>
        </tr></thead>
        <tbody>
        <?php $curCat=null; $giTot=0; foreach ($rows as $i=>$r): echo categoryHeaderRow($curCat, $r['employee_type'], 9);
            $age = '';
            if (!empty($r['birth_date']) && strtotime($r['birth_date'])) {
                $age = $today->diff(new DateTime($r['birth_date']))->y;
            }
            $left = leftDateOf($r); // 🚪 الترك من الكل
            $sal = ofLatestSalary($db, $r['id']);
            // fallback عند غياب صف راتب: الأستاذ من السلسلة، والموظف الإداري لا سلسلة له (راتبه مباشر) → 0
            $rsalFallback = ($r['employee_type'] === 'enseignant_titulaire') ? (int)scaleSalaryLBP($r['current_grade']) : 0;
            // الراتب المعروض يتبع خيارات «الراتب يشمل» (إضافي/مكافأة/نقل) متل باقي التقارير
            $rsal = $sal ? ((int)composedSalaryLbp($sal) ?: (int)$sal['net_salary_lbp']) : $rsalFallback;
            $giRate = $sal ? rowRate($sal) : getExchangeRate();
            $giTot += $rsal; $giTotUsd = ($giTotUsd ?? 0.0) + lbpToUsd($rsal, $giRate);
        ?>
            <tr>
                <td><?= $i+1 ?></td>
                <td style="text-align:right"><?= e(empFullNameAr($r)) ?></td>
                <td><?= $r['birth_date']?formatDate($r['birth_date']):'' ?></td>
                <td><?= $age ?></td>
                <td><?= formatDate(shownHireDate($r)) ?></td>
                <td><?= $left?formatDate($left):'—' ?></td>
                <td><?= e(cnssWithBirthYear($r['nssf_number'], $r['birth_date'] ?? '', '')) ?></td>
                <td><?= e($r['finance_ministry_number']) ?></td>
                <td class="num"><?= money($rsal, $giRate, ['withCur'=>false]) ?></td>
            </tr>
        <?php endforeach; ?>
        <?php if(!$rows): ?><tr><td colspan="9" class="text-center">لا يوجد موظفون</td></tr><?php endif; ?>
        </tbody>
        <?php if ($rows): ?><tfoot><tr class="total-row">
            <td colspan="8" style="text-align:right">المجموع — العدد: <?= count($rows) ?></td>
            <td class="num"><strong><?= dualFromUsd($giTot, $giTotUsd ?? 0.0, false) ?></strong></td>
        </tr></tfoot><?php endif; ?>
    </table>
    <div style="margin-top:10px;font-weight:700">العدد الإجمالي: <?= count($rows) ?></div>
    <div class="sign-row"><?= signatureBox('توقيع المدير وخاتم المدرسة', $school['ville'] ?? '', formatDate(date('Y-m-d'))) ?></div>
</div>

<?php elseif ($form === 'cnss_nominative_monthly'):
    // كشف اشتراكات الضمان الشهري — اسمي مفصّل (صف لكل مضمون) — مطابق للنموذج المعتمد:
    //   المرض والأمومة = أجير ٣٪ + مدرسة ٨٪ (يخضع له الجميع)؛ نهاية الخدمة ٨.٥٪ والتعويضات
    //   العائلية ٦٪ للموظفين فقط (الأستاذ ياخذ نهاية خدمته من صندوق التعويضات لا من الضمان).
    //   الأرقام مأخوذة كما خزّنها محرّك البرنامج لكل شهر (مع سقف الأجر الخاضع لكل فرع).
    // فلتر «موظفي الفترة» الموحّد محسوب بأعلى الملف حسب شهر/سنة الكشف ($ofMonthFilter/$ofMonthParams).
    $sql = "SELECT e.first_name_ar, e.last_name_ar, e.father_name_ar, e.father_name_fr, e.first_name_fr, e.last_name_fr,
                   e.nssf_number, e.birth_date, " . empTypeAtSql('e.') . " AS employee_type, e.hire_date,
                   ms.base_salary_lbp, ms.base_plus_echelon_lbp, ms.extra_lbp, ms.prime_fixe_lbp, ms.prime_fixe_usd_law, ms.aide_complementaire_lbp, ms.transport_lbp, ms.taxable_base_lbp,
                   ms.cnss_amount_lbp, ms.school_cnss_8_lbp,
                   ms.school_end_of_service_8_5_lbp, ms.school_family_comp_6_lbp, ms.family_allowance_lbp
            FROM monthly_salaries ms JOIN employees e ON e.id = ms.employee_id
            WHERE e.is_deleted = 0 AND e.cnss_subject = 1" . $ofMonthFilter . $ofEmpFilter . "
              AND ms.year = ? AND ms.month = ? AND " . schoolScopeWhere('ms.school_id') . "
              AND (ms.taxable_base_lbp > 0 OR ms.cnss_amount_lbp > 0 OR ms.base_plus_echelon_lbp > 0)
            ORDER BY FIELD(" . empTypeAtSql('e.') . ",'enseignant_titulaire','enseignant_contractuel','employe'),
                     REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(COALESCE(NULLIF(e.first_name_ar,''), e.first_name_fr),'أ','ا'),'إ','ا'),'آ','ا'),'ى','ي'),'ة','ه'), REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(COALESCE(NULLIF(e.last_name_ar,''), e.last_name_fr),'أ','ا'),'إ','ا'),'آ','ا'),'ى','ي'),'ة','ه'), e.id";
    $st = $db->prepare($sql);
    $st->execute(array_merge($ofMonthParams, [$year, $month]));
    $rows = $st->fetchAll();
    $fmt = fn($v) => (int)$v ? formatLBP((int)$v, false) : '0';
    // المجاميع
    $T = ['baseSal'=>0,'teach'=>0,'cola'=>0,'bonus'=>0,'trans'=>0,'work'=>0,'base'=>0,'nT'=>0,'nW'=>0,
          'm3'=>0,'m8'=>0,'mtot'=>0,'eos'=>0,'fam6'=>0,'due'=>0,'fpaid'=>0,'rest'=>0];
    // أعمدة الإضافي/المكافأة/النقل تتبع زرّ «الراتب يشمل» بالترويسة (كباقي الكشوف) —
    // عمود «مجموع الرواتب ضمن الحد الأقصى» يبقى وعاء الضمان القانوني المخزّن كما هو.
    $nomCols = 19 + compColsCount();
?>
    <form method="get" class="card no-print">
        <input type="hidden" name="form" value="cnss_nominative_monthly">
        <div class="card-body form-row cols-3">
            <div class="form-group mb-0"><label class="form-label">Mois / الشهر</label>
                <select name="month" class="form-select"><?php for($m=1;$m<=12;$m++): ?><option value="<?=$m?>" <?=$m===$month?'selected':''?>><?=monthName($m,'ar')?></option><?php endfor; ?></select></div>
            <div class="form-group mb-0"><label class="form-label">Année / السنة</label><input type="number" name="year" class="form-control" value="<?= (int)$year ?>"></div>
            <div class="form-group mb-0"><label class="form-label">&nbsp;</label><button class="btn btn-primary w-100"><i class="fas fa-search"></i> Afficher / عرض</button></div>
        </div>
    </form>
<div class="official-doc rtl land-report" id="ppExportArea" style="max-width:100%">
    <div style="display:flex;justify-content:space-between;align-items:flex-start;font-size:12pt;margin-bottom:6px">
        <div><div style="font-weight:700">المدرسة: <?= e($school['name_ar'] ?? '') ?></div>
             <div>رقمها في الضمان: <?= e($school['nssf_employer_number'] ?? '') ?></div></div>
        <div style="text-align:left">الصندوق الوطني للضمان الاجتماعي</div>
    </div>
    <div class="doc-title" style="margin:4px 0">اشتراكات الضمان المتوجبة عن شهر <?= e(monthName($month,'ar')) ?> <?= (int)$year ?></div><?= rateSubtitle($month, $year) ?>
    <table class="doc-table">
        <thead>
            <tr>
                <th rowspan="2">#</th>
                <th rowspan="2">رقمها في الضمان</th>
                <th rowspan="2">الاسم والشهرة</th>
                <th rowspan="2">ملاك / متعاقد / مستخدم</th>
                <th rowspan="2">أساس الراتب</th>
                <th rowspan="2">رواتب الأساتذة</th>
                <?= extraAideHeads(' rowspan="2"', $rows, $month, $year) ?><?= transportHead(' rowspan="2"') ?>
                <th rowspan="2">رواتب العمال</th>
                <th rowspan="2">مجموع الرواتب ضمن الحد الأقصى</th>
                <th rowspan="2">عدد الأساتذة</th>
                <th rowspan="2">عدد العمال</th>
                <th rowspan="2">تاريخ الدخول في الضمان</th>
                <th colspan="3">المرض والأمومة</th>
                <th rowspan="2">نهاية الخدمة 8.5%</th>
                <th rowspan="2">تعويضات عائلية 6%</th>
                <th rowspan="2">مجموع الاشتراكات المستحقة</th>
                <th rowspan="2">تعويضات عائلية مدفوعة</th>
                <th rowspan="2">الباقي المتوجب للصندوق</th>
            </tr>
            <tr><th>الأجير 3%</th><th>مدرسة 8%</th><th>المجموع</th></tr>
        </thead>
        <tbody>
        <?php $curCat=null; foreach ($rows as $i=>$r):
            $type = $r['employee_type'];
            echo categoryHeaderRow($curCat, $type, $nomCols);
            $isTeacher = in_array($type, ['enseignant_titulaire','enseignant_contractuel']);
            $status = ['enseignant_titulaire'=>'ملاك','enseignant_contractuel'=>'متعاقد','employe'=>'مستخدم'][$type] ?? '';
            $base = (int)$r['base_plus_echelon_lbp'];
            $teach = $isTeacher ? $base : 0;
            $work  = $isTeacher ? 0 : $base;
            // عمودان منفصلان بطلب المستخدم: «الأجر الإضافي» = prime_fixe (+extra القديم)، «مكافأة ومساعدة» = aide_complementaire.
            $cola  = (int)$r['extra_lbp'] + (int)$r['prime_fixe_lbp']; // الأجر الإضافي
            $bonus = (int)$r['aide_complementaire_lbp'];               // مكافأة ومساعدة
            $trans = (int)$r['transport_lbp'];                          // تعويض النقل (عرض فقط — ليس من وعاء الضمان)
            $m3    = (int)$r['cnss_amount_lbp'];
            $m8    = (int)$r['school_cnss_8_lbp'];
            // مجموع الرواتب ضمن الحد الأقصى = وعاء الضمان الفعلي الذي احتُسب عليه الاشتراك
            // (يُشتقّ من الاشتراك المخزّن ٣٪ فيبقى متّسقاً مع باقي الأعمدة حتى عند تطبيق السقف).
            $capped= $m3 ? (int)round($m3 / rateFracReg('cnss_employee_rate', cnssRegimeOfType($type), $month, $year, 3)) : (int)$r['taxable_base_lbp'];   // ⚖️ 15/12/2026: نسبة قانون صاحب السطر
            $mtot  = $m3 + $m8;
            $eos   = (int)$r['school_end_of_service_8_5_lbp'];
            $fam6  = (int)$r['school_family_comp_6_lbp'];
            $due   = $mtot + $eos + $fam6;
            $fpaid = cnssFamilyPaidLbp($r);                            // 👨‍👩‍👧 تعويض الموظف (قانون العمل) فقط — الأستاذ 0 (2026-09-25)
            $rest  = $due - $fpaid;
            $T['baseSal']+=(int)$r['base_salary_lbp'];
            $T['teach']+=$teach; $T['cola']+=$cola; $T['bonus']+=$bonus; $T['trans']+=$trans; $T['work']+=$work;
            $T['base']+=$capped; $T['nT']+=$isTeacher?1:0; $T['nW']+=$isTeacher?0:1;
            $T['m3']+=$m3; $T['m8']+=$m8; $T['mtot']+=$mtot; $T['eos']+=$eos; $T['fam6']+=$fam6;
            $T['due']+=$due; $T['fpaid']+=$fpaid; $T['rest']+=$rest;
            $name = empFullNameAr($r);
        ?>
            <tr>
                <td><?= $i+1 ?></td>
                <td><?= e(cnssWithBirthYear($r['nssf_number'], $r['birth_date'])) ?></td>
                <td style="text-align:right;white-space:nowrap"><?= e($name) ?></td>
                <td><?= e($status) ?></td>
                <td class="num"><?= $fmt((int)$r['base_salary_lbp']) ?></td>
                <td class="num"><?= $fmt($teach) ?></td>
                <?php if (salaryCompHas('extra')): ?><td class="num"><?= $fmt($cola) ?></td><?php endif; ?>
                <?php if (salaryCompHas('aide')): ?><td class="num"><?= $fmt($bonus) ?></td><?php endif; ?>
                <?= transportTd($fmt($trans)) ?>
                <td class="num"><?= $fmt($work) ?></td>
                <td class="num"><?= $fmt($capped) ?></td>
                <td><?= $isTeacher?1:0 ?></td>
                <td><?= $isTeacher?0:1 ?></td>
                <td><?= shownHireDate($r)?formatDate(shownHireDate($r)):'' ?></td>
                <td class="num"><?= $fmt($m3) ?></td>
                <td class="num"><?= $fmt($m8) ?></td>
                <td class="num"><?= $fmt($mtot) ?></td>
                <td class="num"><?= $fmt($eos) ?></td>
                <td class="num"><?= $fmt($fam6) ?></td>
                <td class="num"><?= $fmt($due) ?></td>
                <td class="num"><?= $fmt($fpaid) ?></td>
                <td class="num"><?= $fmt($rest) ?></td>
            </tr>
        <?php endforeach; ?>
        <?php if(!$rows): ?><tr><td colspan="<?= $nomCols ?>" class="text-center">لا يوجد مضمونون لهذا الشهر</td></tr><?php endif; ?>
        </tbody>
        <?php if ($rows): ?>
        <tfoot>
            <tr class="total-row">
                <td colspan="4">المجاميع</td>
                <td class="num"><?= $fmt($T['baseSal']) ?></td>
                <td class="num"><?= $fmt($T['teach']) ?></td>
                <?php if (salaryCompHas('extra')): ?><td class="num"><?= $fmt($T['cola']) ?></td><?php endif; ?>
                <?php if (salaryCompHas('aide')): ?><td class="num"><?= $fmt($T['bonus']) ?></td><?php endif; ?>
                <?= transportTd($fmt($T['trans'])) ?>
                <td class="num"><?= $fmt($T['work']) ?></td>
                <td class="num"><?= $fmt($T['base']) ?></td>
                <td><?= $T['nT'] ?></td>
                <td><?= $T['nW'] ?></td>
                <td></td>
                <td class="num"><?= $fmt($T['m3']) ?></td>
                <td class="num"><?= $fmt($T['m8']) ?></td>
                <td class="num"><?= $fmt($T['mtot']) ?></td>
                <td class="num"><?= $fmt($T['eos']) ?></td>
                <td class="num"><?= $fmt($T['fam6']) ?></td>
                <td class="num"><?= $fmt($T['due']) ?></td>
                <td class="num"><?= $fmt($T['fpaid']) ?></td>
                <td class="num"><?= $fmt($T['rest']) ?></td>
            </tr>
        </tfoot>
        <?php endif; ?>
    </table>
    <div style="margin-top:8px;font-weight:700">عدد المضمونين: <?= count($rows) ?> &nbsp;—&nbsp; المتوجب للصندوق: <?= $fmt($T['rest']) ?> ل.ل</div>
    <div class="sign-row"><?= signatureBox('اسم المسؤول وصفته وتوقيعه وخاتم المؤسسة', $school['ville'] ?? 'بيروت', formatDate(date('Y-m-d'))) ?></div>
</div>

<?php elseif ($form === 'salary_detail'):
    // معلومات تفصيلية عن الراتب — جميع الأساتذة/الموظفون (مطابق p3/p4): مجمّع حسب الفئة،
    // صفّ «المجموع» لكل فئة + مجموع عام. الأعمدة من جدول monthly_salaries كما يخزّنها المحرّك.
    $sql = "SELECT e.first_name_ar,e.last_name_ar, e.father_name_ar, e.father_name_fr,e.first_name_fr,e.last_name_fr," . empTypeAtSql('e.') . " AS employee_type, " . familyDedSelectCols('e') . ", ms.*
            FROM monthly_salaries ms JOIN employees e ON e.id=ms.employee_id
            WHERE ms.month=? AND ms.year=? AND e.is_deleted=0
              AND (ms.base_plus_echelon_lbp>0 OR ms.net_salary_lbp>0 OR ms.total_due_lbp>0)" . $ofMonthFilter . $ofEmpFilter . "
              AND " . schoolScopeWhere('e.school_id') . "
            ORDER BY FIELD(" . empTypeAtSql('e.') . ",'enseignant_titulaire','enseignant_contractuel','employe'),
                     REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(COALESCE(NULLIF(e.first_name_ar,''), e.first_name_fr),'أ','ا'),'إ','ا'),'آ','ا'),'ى','ي'),'ة','ه'), REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(COALESCE(NULLIF(e.last_name_ar,''), e.last_name_fr),'أ','ا'),'إ','ا'),'آ','ا'),'ى','ي'),'ة','ه'), e.id";
    $st = $db->prepare($sql);
    $st->execute(array_merge([$month, $year], $ofMonthParams));
    $rows = $st->fetchAll();
    $catLabel = ['enseignant_titulaire'=>'الملاك','enseignant_contractuel'=>'المتعاقدين','employe'=>'الموظفين'];
    $sdRate = getExchangeRate($month, $year); // سعر صرف الشهر (كل الصفوف بنفس الشهر)
    $fmt = fn($v) => (int)$v ? money((int)$v, $sdRate, ['withCur'=>false]) : '0';
    $fmtL = fn($v) => (int)$v ? moneyLaw((int)$v, ['withCur'=>false]) : '0'; // 💵 الأساس/الدرجة/بعد التدرّج بدولار القانون ÷1500
    // مفاتيح الأعمدة الرقمية القابلة للجمع
    $keys = ['base','ech','bpe','bpe_usd','cola','cola_usd','bonus','composed','composed_usd','half','caisse','gross','fded','txb','tax','cnss','ret','net','fam','trans','due'];
    $fmtEx = fn($lbp, $usd) => (int)$lbp ? dualFromUsd((int)$lbp, (int)$usd, false) : '0'; // 🧮 الأجر الإضافي بدولار القانون
    $zero = array_fill_keys($keys, 0);
    // استخراج قيم صفّ واحد
    $rowVals = function($r) use ($month, $year) {
        // «الأجر الإجمالي» يتبع زرّ «الراتب يشمل» (الأرقام تركب): أساس+درجة + الظاهر من الإضافي/المكافأة
        $gross = (int)$r['base_plus_echelon_lbp']
               + (salaryCompHas('extra') ? (int)$r['extra_lbp'] + (int)$r['prime_fixe_lbp'] : 0)
               + (salaryCompHas('aide')  ? (int)$r['aide_complementaire_lbp'] : 0);
        // 👨‍👩‍👧 «p1 بهيدا التقرير مافي عامود للتنزيل العائلي» (2026-09-15): حصّة الشهر قبل الخاضع، والخاضع بعد حسمها (المصدر الواحد)
        $fded = familyDedMonthShare($r, (int)$month, (int)$year);
        return [
            'base'=>(int)$r['base_salary_lbp'], 'ech'=>(int)$r['echelon_value_lbp'], 'bpe'=>(int)$r['base_plus_echelon_lbp'], 'bpe_usd'=>(int)lawUsdRow($r, 'bpe'), // 📄 كما بالبطاقة
            // عمودان منفصلان: «الأجر الإضافي» = prime_fixe (+extra)، «مكافأة ومساعدة» = aide_complementaire (موحّد مع كشف الضمان الاسمي)
            'cola'=>(int)$r['extra_lbp']+(int)$r['prime_fixe_lbp'], 'cola_usd'=>(int)extraWageUsd($r), 'bonus'=>(int)$r['aide_complementaire_lbp'],
            'composed'=>composedSalaryLbp($r), 'composed_usd'=>(int)composedSalaryUsd($r),
            'half'=>(int)$r['eoc_grade_lbp'], 'caisse'=>(int)$r['caisse_amount_lbp'], 'gross'=>$gross,
            'fded'=>$fded, 'txb'=>taxableAfterFamilyDed($r, $fded), 'tax'=>(int)$r['income_tax_lbp'], 'cnss'=>(int)$r['cnss_amount_lbp'],
            'ret'=>(int)$r['total_retenues_lbp'], 'net'=>(int)$r['net_salary_lbp'], 'fam'=>(int)$r['family_allowance_lbp'],
            'trans'=>(int)$r['transport_lbp'],
            // «مجموع المدفوعات» = المستحق المعروض (يطرح النقل إن كان عموده مخفياً — الأرقام تركب)
            'due'=>dueShownLbp($r),
        ];
    };
    // عدد الأعمدة الظاهرة (لصفوف عناوين الفئات): 17 ثابتاً (منها التنزيل العائلي) + أعمدة «الراتب يشمل» المختارة
    $sdCols = 16 + compColsCount() + dueColsCount() + netFamColsCount();
?>
    <form method="get" class="card no-print">
        <input type="hidden" name="form" value="salary_detail">
        <div class="card-body form-row cols-3">
            <div class="form-group mb-0"><label class="form-label">Mois / الشهر</label>
                <select name="month" class="form-select"><?php for($m=1;$m<=12;$m++): ?><option value="<?=$m?>" <?=$m===$month?'selected':''?>><?=monthName($m,'ar')?></option><?php endfor; ?></select></div>
            <div class="form-group mb-0"><label class="form-label">Année / السنة</label><input type="number" name="year" class="form-control" value="<?= (int)$year ?>"></div>
            <div class="form-group mb-0"><label class="form-label">&nbsp;</label><button class="btn btn-primary w-100"><i class="fas fa-search"></i> Afficher / عرض</button></div>
        </div>
    </form>
<div class="official-doc <?= $ofDir ?> land-report" id="ppExportArea" dir="<?= $ofDir ?>" style="max-width:100%">
    <div style="display:flex;justify-content:space-between;align-items:flex-start;font-size:12pt;margin-bottom:6px">
        <div style="border:1px solid #333;padding:6px 10px;font-size:12pt;line-height:1.7">
            <div style="font-weight:700">معلومات تفصيلية عن الراتب</div>
            <div>للعام الدراسي: <?= e($ofMonthSchoolYear) ?></div>
            <div>شهر: <?= e(monthName($month,'ar')) ?></div>
        </div>
        <div style="text-align:left;font-weight:700"><?= e($school['name_ar'] ?? '') ?></div>
    </div>
    <div class="doc-title" style="margin:4px 0">جميع الأساتذة / الموظفون</div><?= rateSubtitle($month, $year) ?>
    <table class="doc-table">
        <thead>
            <tr>
                <th rowspan="2">رقم</th>
                <th rowspan="2">الاسم و الشهرة</th>
                <th rowspan="2">أساس الراتب</th>
                <th rowspan="2">درجة عادية واستثنائية</th>
                <th rowspan="2">الراتب بعد الدرج<?= rateHead('law') ?></th>
                <?= extraAideHeads(' rowspan="2"', $rows, $month, $year) ?>
                <th rowspan="2" style="background:#4338ca">الراتب المركّب<br><small style="font-weight:400"><?= e(salaryCompLabel()) ?></small><?= rateHead('mkt', $month, $year) ?></th>
                <th colspan="8">المحسومات القانونية</th>
                <th rowspan="2">الصافي<?= rateHead('mkt', $month, $year) ?></th>
                <th rowspan="2">تعويض عائلي</th>
                <?= netFamHead(' rowspan="2"', 'الصافي + التعويض العائلي' . rateHead('mkt', $month, $year)) ?>
                <?= transportHead(' rowspan="2"', 'تعويض نقل') ?>
                <?= dueHead(' rowspan="2"', 'مجموع المدفوعات' . rateHead('mkt', $month, $year)) ?>
            </tr>
            <tr>
                <th>نصف راتب،درجة</th>
                <th>صندوق التعويضات<?= contribHead('eoc_employee_rate', $month, $year) ?></th>
                <th>الأجر الإجمالي<?= rateHead('mkt', $month, $year) ?></th>
                <?= familyDedHeads() ?>
                <th>ضريبة الدخل</th>
                <th>الضمان الاجتماعي<br>المرض والأمومة<?= contribHead('cnss_employee_rate', $month, $year) ?></th>
                <th>مجموع المحسومات</th>
            </tr>
            <tr style="display:none"></tr>
        </thead>
        <tbody>
        <?php
        // صفّ بيانات
        $drawRow = function($n, $name, $v) use ($fmt, $fmtEx, $fmtL) { ?>
            <tr>
                <td><?= $n ?></td>
                <td style="text-align:right;white-space:nowrap"><?= $name /* HTML جاهز من ofStateNameCell */ ?></td>
                <td class="num"><?= $fmtL($v['base']) ?></td>
                <td class="num"><?= $fmtL($v['ech']) ?></td>
                <td class="num"><?= (int)$v['bpe'] ? dualLaw($v['bpe'], $v['bpe_usd'], false) : '0' ?></td>
                <?php if (salaryCompHas('extra')): ?><td class="num"><?= $fmtEx($v['cola'], $v['cola_usd']) ?></td><?php endif; ?>
                <?php if (salaryCompHas('aide')): ?><td class="num"><?= $fmt($v['bonus']) ?></td><?php endif; ?>
                <td class="num" style="background:#eef2ff"><strong><?= $fmtEx($v['composed'], $v['composed_usd']) ?></strong></td>
                <td class="num"><?= $fmt($v['half']) ?></td>
                <td class="num"><?= $fmt($v['caisse']) ?></td>
                <td class="num"><?= $fmtEx($v['gross'], $v['composed_usd']) ?></td>
                <td class="num"><?= $fmt($v['fded']) ?></td>
                <td class="num"><?= $fmt($v['txb']) ?></td>
                <td class="num"><?= $fmt($v['tax']) ?></td>
                <td class="num"><?= $fmt($v['cnss']) ?></td>
                <td class="num"><?= $fmt($v['ret']) ?></td>
                <td class="num"><?= $fmt($v['net']) ?></td>
                <td class="num"><?= $fmt($v['fam']) ?></td>
                <?= netFamTd($fmt($v['net'] + $v['fam'])) ?>
                <?= transportTd($fmt($v['trans'])) ?>
                <?= dueTd($fmt($v['due'])) ?>
            </tr>
        <?php };
        // صفّ مجموع
        $drawTotal = function($label, $a) use ($fmt, $fmtEx, $fmtL) { ?>
            <tr class="total-row">
                <td></td><td style="text-align:right"><?= e($label) ?></td>
                <td class="num"><?= $fmtL($a['base']) ?></td><td class="num"><?= $fmtL($a['ech']) ?></td>
                <td class="num"><?= (int)$a['bpe'] ? dualLaw($a['bpe'], $a['bpe_usd'], false) : '0' ?></td>
                <?php if (salaryCompHas('extra')): ?><td class="num"><?= $fmtEx($a['cola'], $a['cola_usd']) ?></td><?php endif; ?>
                <?php if (salaryCompHas('aide')): ?><td class="num"><?= $fmt($a['bonus']) ?></td><?php endif; ?>
                <td class="num" style="background:#eef2ff"><strong><?= $fmtEx($a['composed'], $a['composed_usd']) ?></strong></td><td class="num"><?= $fmt($a['half']) ?></td>
                <td class="num"><?= $fmt($a['caisse']) ?></td><td class="num"><?= $fmtEx($a['gross'], $a['composed_usd']) ?></td>
                <td class="num"><?= $fmt($a['fded']) ?></td><td class="num"><?= $fmt($a['txb']) ?></td><td class="num"><?= $fmt($a['tax']) ?></td>
                <td class="num"><?= $fmt($a['cnss']) ?></td><td class="num"><?= $fmt($a['ret']) ?></td>
                <td class="num"><?= $fmt($a['net']) ?></td><td class="num"><?= $fmt($a['fam']) ?></td>
                <?= netFamTd($fmt($a['net'] + $a['fam'])) ?>
                <?= transportTd($fmt($a['trans'])) ?>
                <?= dueTd($fmt($a['due'])) ?>
            </tr>
        <?php };
        $n = 0; $curCat = null; $sub = $zero; $grand = $zero;
        foreach ($rows as $r):
            $cat = $r['employee_type'];
            if ($cat !== $curCat):
                if ($curCat !== null) $drawTotal('المجموع', $sub);
                $sub = $zero; $curCat = $cat;
                ?><tr><td colspan="<?= $sdCols ?>" style="text-align:right;font-weight:700;background:#eef2ff"><?= e($catLabel[$cat] ?? $cat) ?></td></tr><?php
            endif;
            $v = $rowVals($r);
            foreach ($keys as $k) { $sub[$k]+=$v[$k]; $grand[$k]+=$v[$k]; }
            $drawRow(++$n, ofStateNameCell($r), $v);
        endforeach;
        if ($curCat !== null) $drawTotal('المجموع', $sub);
        if (!$rows): ?><tr><td colspan="<?= $sdCols ?>" class="text-center">لا توجد رواتب محسوبة لهذا الشهر</td></tr><?php endif;
        ?>
        </tbody>
        <?php if ($rows): ?>
        <tfoot><?php $drawTotal('المجموع العام', $grand); ?></tfoot>
        <?php endif; ?>
    </table>
    <div style="margin-top:8px;font-weight:700">عدد الموظفين: <?= $n ?></div>
    <div class="sign-row"><?= signatureBox('توقيع المدير وخاتم المدرسة', $school['ville'] ?? '', formatDate(date('Y-m-d'))) ?></div>
</div>

<?php
endif;
include __DIR__ . '/../includes/footer.php';

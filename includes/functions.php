<?php
/* 🔠 15/12/2026 «وعناوين النسب المئوية والحدود القصوى»: عنوان الصفحة شريط كبير واضح فوق المحتوى — فرنسي + عربي بنفس الحجم */
if (!function_exists('lawsPageTitle')) { function lawsPageTitle(string $t): string { $p = array_map('trim', explode(strpos($t, "\n") !== false ? "\n" : ' / ', $t, 2)); $fr = $p[0]; $ar = $p[1] ?? ''; if ($ar !== '' && preg_match('/\p{Arabic}/u', $fr)) { [$fr, $ar] = [$ar, $fr]; }
    return '<style>/* 🔠 15/12/2026 «انت برايك ها العناوين مبيني»: كل عنوان مربّع بصفحات القوانين = شريط غامق، أبيض، عريض */ .main-content .card > .card-header { background: var(--lc, #0f766e) !important; padding: 12px 16px !important; border: 0 !important; } .main-content .card > .card-header h3, .main-content .card > .card-header h4 { margin: 0; color: #fff !important; font-size: 19px !important; font-weight: 800 !important; line-height: 1.4; } .main-content .card > .card-header h3 > span, .main-content .card > .card-header h3 > div, .main-content .card > .card-header h3 > small, .main-content .card > .card-header h3 > span > span, .main-content .card > .card-header h3 i { color: #fff !important; font-size: 19px !important; font-weight: 800 !important; opacity: 1 !important; background: transparent !important; } #lhLoi { background: #0f172a; color: #fff !important; font-size: 20px !important; font-weight: 800 !important; padding: 12px 16px; border-radius: 10px; line-height: 1.4; } #lhLoi i { color: #fff !important; }</style><div class="loi-page-title" style="margin:0 0 14px;padding:14px 18px;border-radius:12px;background:#1d4ed8;color:#fff;font-size:24px;font-weight:800;line-height:1.4;display:flex;flex-wrap:wrap;gap:6px 18px;align-items:center"><i class="fas fa-scale-balanced"></i><span dir="ltr" style="font-size:24px!important;font-weight:800!important;color:#fff!important">' . e($fr) . '</span>' . ($ar !== '' ? '<span style="font-size:24px!important;font-weight:800!important;color:#fff!important">' . e($ar) . '</span>' : '') . '</div>'; } }
/* 🌐 15/12/2026 «اتفقنا فرنسي عربي… ليش ما في عربي تحت Aperçu»: كل كبسة/عنوان/رأس عمود بصفحات القوانين = فرنسي فوق وعربي تحته */
if (!function_exists('biFA')) { function biFA(string $fr, string $ar): string { return $fr . ' <span class="bi-ar" style="display:block;font-size:.88em;font-weight:600;line-height:1.25">' . $ar . '</span>'; } }
/**
 * Helper Functions
 */

require_once __DIR__ . '/../config/database.php';

// 🔁 (2026-09-28 «صار يفتل وعطاني ERR_CONNECTION_TIMED_OUT» + «ما رح أعمل تجارب — البرنامج كلو صح»): المتصفّح يعيد إرسال نماذج POST
//    تلقائياً عند انقطاع الاتصال (header.php: msaPostRetry) ويرفق req_id فريداً لكل إرسال — إن كان الإرسال الأوّل وصل وعولج وضاع ردّه،
//    الإعادة لا تُعالَج مرّة ثانية (لا تكرار حفظ/إنشاء) بل تُعاد للصفحة نفسها حيث يظهر أثر الحفظ الأوّل.
//    (هنا لا بـconfig/database.php: ذاك ملف خاصّ بكل خادم وغير منشور — هذا الملف يصل لكل الخوادم بالنشر.)
if (!function_exists('msaPostIsDuplicate')) {
    function msaPostIsDuplicate(string $rid): bool {
        if ($rid === '' || !preg_match('/^[A-Za-z0-9_-]{8,64}$/', $rid)) return false;
        $done = $_SESSION['msa_done_req'] ?? [];
        if (in_array($rid, $done, true)) return true;
        $done[] = $rid; if (count($done) > 60) $done = array_slice($done, -60);
        $_SESSION['msa_done_req'] = $done;
        return false;
    }
}
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['req_id']) && PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_ACTIVE && msaPostIsDuplicate((string)$_POST['req_id'])) {
    header('Location: ' . (string)($_SERVER['REQUEST_URI'] ?? '/'), true, 303);
    exit;
}

// =====================================================
// Authentication
// =====================================================
function isLoggedIn() {
    return isset($_SESSION['user_id']);
}

// 👨 (2026-10-08 «لازم بكل التقارير يطلع الاسم كامل: الاسم مع الأب مع العيلة»): الاسم الثلاثي = المصدر الواحد للأسماء
//    بكل التقارير/اللوائح/النماذج/الإكسل. عربي: الأوّل + الأب + الشهرة (وإلا الفرنسي)؛ فرنسي: الأوّل + الأب + الشهرة.
if (!function_exists('empFullNameAr')) {
    function empFullNameAr(array $e): string {
        $parts = array_filter([trim((string)($e['first_name_ar'] ?? '')), trim((string)($e['father_name_ar'] ?? '')), trim((string)($e['last_name_ar'] ?? ''))], 'strlen');
        $name = trim(implode(' ', $parts));
        if ($name !== '') return $name;
        return empFullNameFr($e);
    }
}
if (!function_exists('empFullNameFr')) {
    /** 🌐 (2026-11-02) الاسم بوجهين «FR / AR» لخانات التقارير — doclang.js يُظهر وجه لغة التقرير؛ بلا اسم عربي مستقلّ ⇒ الفرنسي وحده (لا تكرار) */
    function empNamePair(array $e): string {
        $fr = empFullNameFr($e); $ar = empFullNameAr($e);
        if ($ar === '' || $ar === $fr || !preg_match('/[\x{0600}-\x{06FF}]/u', $ar)) return htmlspecialchars($fr, ENT_QUOTES, 'UTF-8');
        return htmlspecialchars($fr . ' / ' . $ar, ENT_QUOTES, 'UTF-8');
    }
    /** 🧾 (2026-11-04 «ر3 طلع لغير الخاضع للضرائب — خطأ؛ الخاضع = الخاضع للضمان») المصدر الواحد لنماذج الدولة (ر3 المالية + الضمان):
     *  خاضع للضرائب = يخضع للضمان ولضريبة الدخل معاً (الصندوق يتبع الفئة فلا يدخل). تقرير الداخلين بتاريخ + الإفادات الجماعية يقرآنه. */
    function empTaxSubject(array $e): bool { return (int)($e['cnss_subject'] ?? 1) === 1 && (int)($e['tax_subject'] ?? 1) === 1; }
    /** سبب عدم الخضوع بكلمتين (فاضي إن كان خاضعاً) — للشارة جنب الاسم وتنبيه الخادم */
    function empTaxMissLabel(array $e): string {
        $c = (int)($e['cnss_subject'] ?? 1) === 1; $t = (int)($e['tax_subject'] ?? 1) === 1;
        if (!$c && !$t) return 'غير خاضع للضرائب'; if (!$c) return 'غير خاضع للضمان'; if (!$t) return 'غير خاضع لضريبة الدخل'; return '';
    }
    /** 🧾 (2026-11-02 «اتفقنا نعتمد أوّل شي ضرائب الضمان») «يخضع للضرائب» = كل المحسومات: الضمان + ضريبة الدخل + الصندوق (كبسات ملف الموظف الثلاث).
     *  يرجع «Oui / نعم» إن خضع للثلاثة، «Non / كلا» إن لم يخضع لشيء، وإلّا الأسماء بالضبط بالترتيب ضمان ثمّ ضريبة ثمّ صندوق («CNSS + Impôt / ضمان + ضريبة»). */
    function empDeductionsText(array $e): string {
        $f = [
            ['on' => (int)($e['cnss_subject'] ?? 1) === 1, 'fr' => 'CNSS',   'ar' => 'ضمان'],
            ['on' => (int)($e['tax_subject'] ?? 1) === 1,  'fr' => 'Impôt',  'ar' => 'ضريبة'],
            ['on' => (int)($e['eoc_subject'] ?? 1) === 1 && !titulaireExemptEoc64($e, (int)date('n'), (int)date('Y')),  'fr' => 'Caisse', 'ar' => 'صندوق'],   // 26/11: ملاك بلغ 64 = لا صندوق
        ];
        $on = array_values(array_filter($f, fn($x) => $x['on']));
        if (count($on) === 3) return 'Oui / نعم';
        if (!$on) return 'Non / كلا';
        return implode(' + ', array_column($on, 'fr')) . ' / ' . implode(' + ', array_column($on, 'ar'));
    }
    function empFullNameFr(array $e): string {
        $parts = array_filter([trim((string)($e['first_name_fr'] ?? '')), trim((string)($e['father_name_fr'] ?? '')), trim((string)($e['last_name_fr'] ?? ''))], 'strlen');
        $name = trim(implode(' ', $parts));
        if ($name !== '') return $name;
        $ar = array_filter([trim((string)($e['first_name_ar'] ?? '')), trim((string)($e['father_name_ar'] ?? '')), trim((string)($e['last_name_ar'] ?? ''))], 'strlen');
        return trim(implode(' ', $ar));
    }
}

function requireLogin() {
    ensurePrimeUsdLawColumn(); // 🧮 عمود دولار القانون للإضافي — يتركّب ذاتياً قبل أي استعلام
    ensureMsaCoverIndex20261130(); // ⚡ فهرس التسريع لجدول الرواتب (مرّة واحدة)
    // منع المتصفّح من تخبئة الصفحات: حتى تنعكس تبديلات العملة/«الراتب يشمل» فوراً بلا Ctrl+F5،
    // وأماناً لأنّ الصفحات فيها بيانات رواتب حسّاسة يجب ألّا تُخزَّن بذاكرة المتصفّح.
    if (!headers_sent()) {
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');
        header('Expires: 0');
    }
    if (!isLoggedIn()) {
        header('Location: ' . BASE_URL . 'login.php');
        exit;
    }
    // قفل مركزي لمستخدمي «قراءة فقط» (يسري على كل الصفحات والمنافذ لأن requireLogin تُستدعى في كلٍّ منها)
    enforceViewerRestrictions();
}

function currentUser() {
    if (!isLoggedIn()) return null;
    return [
        'id' => $_SESSION['user_id'],
        'username' => $_SESSION['username'],
        'full_name' => $_SESSION['full_name'],
        'role' => $_SESSION['role']
    ];
}

function isAdmin() {
    return isLoggedIn() && in_array($_SESSION['role'] ?? '', ['admin', 'superadmin']);
}

// =====================================================
// صلاحية «قراءة فقط» (حساب مدرسة يشاهد التقارير والإفادات فقط)
// =====================================================

/** مستخدم بدور viewer = قراءة فقط، لا يعدّل ولا فاصلة. */
function isViewer() {
    return isLoggedIn() && ($_SESSION['role'] ?? '') === 'viewer';
}

/** 🖥️🔒 (2026-10-18 «هيك أنا ما بعود بغيّر شي على الكمبيوتر» + «وإذا بدي غيّر على الكمبيوتر لازم كمان يتغيّر أونلاين») نسخة الكمبيوتر (localhost + مزامنة
 *  من الأونلاين مهيّأة) مرآة للأونلاين: أي تعديل عليها يُمحى بأوّل مزامنة ⇒ قراءة وطباعة فقط، والتعديل أونلاين (كبسة بالهيدر). إلغاؤه: define('LOCAL_EDITS_ALLOWED', true) بـconfig المحلي. */
function pcReadOnly(): bool {
    // 🔁 (2026-10-18 لاحقاً: «لنفترض ما في إنترنت واضطريت اشتغل على الكمبيوتر… يبقى كل شي نفس الشي بالمكانين») المزامنة صارت باتّجاهين
    //    (localSyncCycle) فالتعديل على الكمبيوتر مسموح ويُرفع تلقائياً — القراءة-فقط تُفعَّل يدوياً فقط بـdefine('LOCAL_READ_ONLY', true).
    if (php_sapi_name() === 'cli' || !defined('ONLINE_SYNC_URL') || !defined('LOCAL_READ_ONLY') || !LOCAL_READ_ONLY) return false;
    return msaIsMirrorHost();
}
/** 🖥️ (2026-10-21 «نحطّ برنامج الرواتب على السيرفر متل الأقساط») هل هذا الطلب على نسخة المرآة (الكمبيوتر أو سيرفر المدرسة)؟
 *  localhost/127.0.0.1 دائماً، أو أي مضيف مذكور بـONLINE_SYNC_LOCAL_HOSTS بـconfig المحلي (مثل '192.168.1.60'، مفصولة بفواصل). الأونلاين لا يعرّفها. */
/** 🏫 (2026-12-04) Is this computer inside the school (Saint Maxime)? = its internet address is in the same block of 16 as a known address of the school.
 *  The known addresses are written by the school server itself into tmp/ip_ecole.txt ("address date" per line; the school's address changes often).
 *  Only used to mark the computer so the same icon opens the school server's copy when the online program does not answer (hors-ligne.html). */
function msaSchoolPc(): bool {
    static $r = null; if ($r !== null) return $r;
    $ip = (string)($_SERVER['REMOTE_ADDR'] ?? ''); if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) return $r = false;
    $f = __DIR__ . '/../tmp/ip_ecole.txt'; if (!is_file($f)) return $r = false;
    foreach ((array)@file($f, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $l) { $x = trim(explode(' ', trim((string)$l))[0]); if (filter_var($x, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) && (ip2long($x) >> 4) === (ip2long($ip) >> 4)) return $r = true; }
    return $r = false;
}
function msaIsMirrorHost(): bool {
    $host = strtolower((string)($_SERVER['HTTP_HOST'] ?? ''));
    if ($host === '') return false;
    if (strpos($host, 'localhost') !== false || strpos($host, '127.0.0.1') !== false) return true;
    if (!defined('ONLINE_SYNC_LOCAL_HOSTS')) return false;
    $h = preg_replace('/:\d+$/', '', $host);
    foreach (explode(',', strtolower((string)ONLINE_SYNC_LOCAL_HOSTS)) as $x) if (trim($x) !== '' && trim($x) === $h) return true;
    return false;
}
/** هل يملك المستخدم صلاحية التعديل؟ (أي دور ما عدا viewer — وعلى نسخة الكمبيوتر لا أحد: التعديل أونلاين). */
function canEdit() {
    return isLoggedIn() && !isViewer() && !pcReadOnly();
}

/**
 * التقارير/الصفحات التي يستطيع المدير تفعيلها/تعطيلها لكل حساب مدرسة (checklist).
 * المفتاح = اسم الملف (basename) ؛ القيمة = التسمية بالعربي/الفرنسي.
 */
function viewerReportPages() {
    return [
        'reports.php'          => ['fr' => 'Rapports',            'ar' => 'التقارير'],
        'attestations.php'     => ['fr' => 'Attestations',        'ar' => 'إفادات الأساتذة'],
        'annual_slip.php'      => ['fr' => 'Relevé annuel',       'ar' => 'الكشف السنوي'],
        'monthly_payroll.php'  => ['fr' => 'Paie mensuelle',      'ar' => 'الراتب الشهري'],
        'employee_history.php' => ['fr' => 'Dossier enseignant',  'ar' => 'سيرة الأستاذ'],
    ];
}

/** منافذ التصدير/الطباعة التابعة لكل صفحة (تُفتح فقط إن كانت الصفحة الأمّ مسموحة). */
function viewerReportExports() {
    return [
        'reports.php'     => ['reports_export.php'],
        'annual_slip.php' => ['annual_slip_export.php'],
        'attestations.php' => ['employee_fiche.php'],   // 🪪 (2026-10-19) بطاقة الأستاذ A4 تتبع صلاحية الإفادات/الملف الكامل
        'employee_history.php' => ['employee_full_history.php'],   // 🕰️ (2026-10-31) «التاريخ الكامل» قراءة فقط يتبع صلاحية «سيرة الأستاذ» (كان رابطه يطرد حساب المدرسة للوحة)
    ];
}

/** صفحات البنية التحتية المسموحة دائماً لأي حساب مدرسة (ملاحة/طباعة/كلمة مرور). */
function viewerBaseScripts() {
    return [
        'index.php',                                 // لوحة القيادة (صفحة الوصول)
        'print_pdf.php',                             // طباعة PDF
        'html_export.php',                           // 🖨️ (2026-10-31) تحويل الصفحة المعروضة إلى PDF/Excel/Word — عرض فقط (كان «احفظها عالكمبيوتر» يحفظ صفحة اللوحة)
        'official_forms.php', 'official_export.php', // النماذج الرسمية (طباعة)
        'settings.php',                              // لتغيير كلمة المرور فقط
        'switch_year.php', 'switch_lang.php', 'switch_school.php', 'logout.php', // ملاحة
        // مبدّلات العرض والبحث (كانت ناقصة فكان حساب المدرسة يُطرد عند تغيير العملة/مكوّنات الراتب
        // ويرجع بحث Ctrl+K فارغاً — كلّها عرض فقط ولا تعدّل بيانات):
        'switch_currency.php', 'switch_salarycomp.php', 'ajax_search.php',
        'switch_rateline.php', // 💱 (2026-10-17) إظهار/إخفاء سطر سعر الصرف بالعناوين — عرض فقط
        'switch_totals.php',   // ➕ (2026-10-17) عمود مجموع السطر / مجموع كل فئة — عرض فقط
        'switch_m13.php',      // 🎁 (2026-10-18) شهر التعويض بتقارير المصاريف: مشمول/غير مشمول — عرض فقط
        'key_preview.php',     // 👁️ (2026-10-31) «رجوع للمدير» من وضع معاينة «كما تراه المدرسة» — لا يفعل شيئاً لحساب مدرسة حقيقي (لا لقطة مدير بجلسته)
    ];
}

/**
 * يبني قائمة الصفحات المسموحة لحساب مدرسة بناءً على اختياره المخزّن (allowed_pages).
 * - $allowedRaw = null  ⇒ حساب لم يُضبط بعد (قديم) ⇒ كل التقارير (توافق خلفي).
 * - $allowedRaw = ''    ⇒ لا شيء مختار ⇒ لوحة القيادة فقط.
 * - '"a.php,b.php"'     ⇒ الصفحات المختارة فقط.
 */
function viewerAllowedScriptsForUser($allowedRaw) {
    $pages = viewerReportPages();
    $exports = viewerReportExports();
    if ($allowedRaw === null) {
        $sel = array_keys($pages); // قديم: اعرض الكل
    } else {
        $sel = array_filter(array_map('trim', explode(',', (string)$allowedRaw)));
    }
    $allowed = viewerBaseScripts();
    foreach ($sel as $s) {
        if (!isset($pages[$s])) continue;         // تجاهل أي قيمة غير معروفة
        $allowed[] = $s;
        if (!empty($exports[$s])) $allowed = array_merge($allowed, $exports[$s]);
    }
    return array_values(array_unique($allowed));
}

/** قائمة الصفحات المسموحة للمستخدم (viewer) الحالي — تُحسب مرّة وتُخزَّن. */
function currentViewerAllowedScripts() {
    static $cache = null;
    if ($cache !== null) return $cache;
    ensureUsersPermsColumn();
    $raw = null;
    try {
        $st = getDB()->prepare("SELECT allowed_pages FROM users WHERE id = ?");
        $st->execute([(int)($_SESSION['user_id'] ?? 0)]);
        $val = $st->fetchColumn();
        $raw = ($val === false) ? null : $val; // NULL بالقاعدة ⇒ الكل
    } catch (Exception $e) { $raw = null; }
    $cache = viewerAllowedScriptsForUser($raw);
    // 🏛️👁️ (2026-11-23 «الإعدادات ما لازم تشوفها») الرئاسة العامة: صفحة الإعدادات تُفتح فقط إن علّمها المدير ببطاقة «شو بتشوف» — المدارس كما هي.
    if (viewerIsHq() && !viewerHqSettingsAllowed($raw)) $cache = array_values(array_diff($cache, ['settings.php']));
    if (viewerStrictSchool()) $cache = array_values(array_diff($cache, ['settings.php']));   // 👁️🔒 (2026-11-30) مدرسة «عرض بحت»: بلا صفحة الإعدادات
    if (viewerIsHq()) $cache = array_values(array_unique(array_merge($cache, ['send_report.php', 'mail_status.php'])));   // 🏛️📤 (2026-11-23) الرئاسة ترسل ما تراه بالإيميل (PDF) — لا كتابة بالداتا
    return $cache;
}

/** 👁️🔒 (2026-11-30 «أوعى يكون في شي يتعدّل» ⇒ «بدّي هيك») حساب مدرسة معلَّم «عرض بحت» (settings.viewer_strict_ids = أرقام المستخدمين بفواصل):
 *  يشوف ويطبع ويحفظ PDF فقط — بلا صفحة «الإعدادات» (تغيير كلمة السرّ) وبلا كبسة «تعديل / كتابة» قبل الطباعة. باقي حسابات المدارس كما هي (قراره 31/10). */
function viewerStrictSchool(): bool {
    static $c = null;
    if ($c !== null) return $c;
    if (!isViewer()) return $c = false;
    try { $ids = array_filter(array_map('intval', explode(',', (string)getSetting('viewer_strict_ids', '')))); return $c = in_array((int)($_SESSION['user_id'] ?? 0), $ids, true); }
    catch (Throwable $e) { return $c = false; }
}
/** 🏛️👁️ (2026-11-23) الحساب الحالي = «الرئاسة العامة» (viewer متعدّد المدارس: school_id فارغ). */
function viewerIsHq(): bool {
    static $c = null;
    if ($c !== null) return $c;
    if (!isViewer()) return $c = false;
    try {
        $st = getDB()->prepare("SELECT school_id FROM users WHERE id = ?");
        $st->execute([(int)($_SESSION['user_id'] ?? 0)]);
        $v = $st->fetchColumn();
        return $c = ($v === null);
    } catch (Throwable $e) { return $c = false; }
}
/** هل «الإعدادات» معلَّمة ضمن صفحات الرئاسة؟ (allowed_pages يحوي settings.php) */
function viewerHqSettingsAllowed($allowedRaw): bool {
    if ($allowedRaw === null) return false;
    return in_array('settings.php', array_map('trim', explode(',', (string)$allowedRaw)), true);
}

/** هل يستطيع المستخدم الحالي رؤية هذه الصفحة؟ (غير الـviewer يرى كل شيء). */
function viewerCanSeePage($script) {
    if (!isViewer()) return true;
    return in_array($script, currentViewerAllowedScripts(), true);
}

/** تركيب أعمدة صلاحيات المدرسة ذاتياً إن لم تكن موجودة (auto-heal، بلا تدخّل يدوي). */
function ensureUsersPermsColumn() {
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        $db = getDB();
        if (!msaHasCol($db, 'users', 'allowed_pages')) {
            $db->exec("ALTER TABLE users ADD COLUMN allowed_pages TEXT NULL");   // التقارير المسموحة
        }
        if (!msaHasCol($db, 'users', 'allowed_schools')) {
            $db->exec("ALTER TABLE users ADD COLUMN allowed_schools TEXT NULL");  // المدارس المسموحة ('all' أو قائمة ids)
        }
    } catch (Exception $e) { /* تجاهل الفشل الصامت */ }
}

/**
 * المدارس التي يُسمح لحساب المدرسة (viewer) الحالي برؤيتها.
 *  - allowed_schools = 'all'  ⇒ كل المدارس (يُحلّ إلى كل الـids الفعّالة).
 *  - '2,5,7'                  ⇒ المدارس المحددة.
 *  - NULL/''                  ⇒ مدرسته المفردة (school_id) — توافق خلفي.
 * يرجع مصفوفة ids (مُحلّاة). تُحسب مرّة وتُخزَّن.
 */
/**
 * 🏛️🚫 (2026-10-31 «مدرسة القديس مكسيموس ما لازم تبين عند الرئاسة العامة — هيدي مستقلّة») المدارس المستقلّة عن الرئاسة:
 * لا تدخل بأي حساب متعدّد المدارس (الرئاسة: «كل المدارس» أو لائحة) — لا باللائحة ولا بالتقارير ولا بشريط المدارس.
 * حساب المدرسة المفرد لمدرسة مستقلّة يبقى كما هو. تُحفَظ بالإعداد hq_excluded_schools (تركيب ذاتي أوّل مرّة: القديس مكسيموس).
 */
function hqExcludedSchoolIds(): array {
    static $c = null;
    if ($c !== null) return $c;
    $raw = null;
    try { $raw = getSetting('hq_excluded_schools', null); } catch (Throwable $e) {}
    if ($raw === null || $raw === '') {
        $ids = [];
        try { foreach (allSchools(false) as $s) if (mb_strpos((string)$s['name_ar'], 'القديس مكسيموس') !== false || stripos((string)$s['name_fr'], 'COLLEGE MAXIMOS') !== false) $ids[] = (int)$s['id']; } catch (Throwable $e) {}
        $raw = implode(',', $ids);
        if ($raw !== '') { try { setSetting('hq_excluded_schools', $raw); } catch (Throwable $e) {} }
    }
    return $c = array_values(array_unique(array_filter(array_map('intval', explode(',', (string)$raw)), fn($x) => $x > 0)));
}
/** يشيل المدارس المستقلّة من نطاق متعدّد المدارس (الرئاسة) — المفرد لا يُمسّ */
function hqScopeFilter(array $ids): array {
    if (count($ids) <= 1) return $ids;
    $ex = hqExcludedSchoolIds();
    return $ex ? array_values(array_filter($ids, fn($x) => !in_array((int)$x, $ex, true))) : $ids;
}

function viewerAllowedSchoolIds() {
    static $cache = null;
    if ($cache !== null) return $cache;
    ensureUsersPermsColumn();
    $raw = null; $sid = 0;
    try {
        $st = getDB()->prepare("SELECT school_id, allowed_schools FROM users WHERE id = ?");
        $st->execute([(int)($_SESSION['user_id'] ?? 0)]);
        $r = $st->fetch();
        if ($r) { $raw = $r['allowed_schools']; $sid = (int)($r['school_id'] ?? 0); }
    } catch (Exception $e) {}

    if ($raw === 'all') {
        $cache = hqScopeFilter(array_map(fn($s) => (int)$s['id'], allSchools(false))); // كل المدارس (ما عدا المستقلّة عن الرئاسة)
    } elseif ($raw !== null && $raw !== '') {
        $ids = array_filter(array_map('intval', explode(',', $raw)), fn($x) => $x > 0);
        $cache = hqScopeFilter(array_values(array_unique($ids)));
    } else {
        $cache = $sid > 0 ? [$sid] : []; // مدرسة مفردة (توافق خلفي)
    }
    return $cache;
}

/**
 * يطبّق قيود مستخدم «قراءة فقط»:
 *  (1) إيقاف فوري إن أُوقف الحساب.
 *  (2) قفل الصفحات حسب صلاحيات هذا الحساب تحديداً (checklist المدير).
 *  (3) قفل التعديل: يمنع أي كتابة (POST/حذف) عدا تغيير كلمة المرور.
 * يُستدعى مركزياً من requireLogin() فيسري على كل البرنامج ومنافذ الطباعة/التصدير.
 * لا يؤثّر إطلاقاً على المدير/المشغّل — ينفّذ شيئاً فقط عندما يكون الدور viewer.
 */
function enforceViewerRestrictions() {
    if (!isViewer()) return; // غير الـviewer: لا شيء يتغيّر

    // (1) إيقاف فوري: إذا أوقف المدير هذا الحساب (is_active=0) يُطرَد حالاً حتى لو كان مسجّل دخول.
    static $activeChecked = false;
    if (!$activeChecked) {
        $activeChecked = true;
        try {
            $st = getDB()->prepare("SELECT is_active FROM users WHERE id = ?");
            $st->execute([(int)($_SESSION['user_id'] ?? 0)]);
            $row = $st->fetch();
            if (!$row || (int)$row['is_active'] !== 1) {
                $_SESSION = [];
                if (session_id() !== '') @session_destroy();
                header('Location: ' . BASE_URL . 'login.php');
                exit;
            }
        } catch (Exception $e) { /* تجاهل الفشل الصامت */ }
    }

    $script = basename($_SERVER['SCRIPT_NAME'] ?? ($_SERVER['PHP_SELF'] ?? ''));

    // (2) قفل الصفحات حسب صلاحيات هذا الحساب
    if (!in_array($script, currentViewerAllowedScripts(), true)) {
        $_SESSION['flash_error'] = 'قراءة فقط: لا تملك صلاحية الدخول إلى هذه الصفحة. / Lecture seule : accès non autorisé.';
        header('Location: ' . BASE_URL . 'index.php');
        exit;
    }

    // (3) قفل التعديل — يُسمح فقط بتغيير كلمة المرور من صفحة الإعدادات
    $isPasswordChange = ($script === 'settings.php' && ($_POST['action'] ?? '') === 'change_password');
    // 🖨️ (2026-10-31 «ما في للطبع… احفظها عالكمبيوتر» بحساب مدرسة) html_export.php = تحويل الصفحة المعروضة إلى PDF/Excel/Word (POST html ⇒ ملف) بلا أي كتابة بالقاعدة —
    //    كان POST حساب القراءة يُطرد للوحة فيحفظ المتصفّح صفحة اللوحة باسم .pdf. القراءة فقط تبقى: لا يعدّل شيئاً، فقط يطبع ما يراه.
    $isRenderOnly = ($script === 'html_export.php') || ($script === 'send_report.php' && viewerIsHq());   // 🏛️📤 (2026-11-23) إرسال PDF بالإيميل للرئاسة: إخراج لا تعديل
    $isWrite = (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') || isset($_GET['delete']);
    if ($isWrite && !$isPasswordChange && !$isRenderOnly) {
        $_SESSION['flash_error'] = 'قراءة فقط: التعديل غير مسموح. / Lecture seule : modification interdite.';
        header('Location: ' . BASE_URL . 'index.php');
        exit;
    }
}

// =====================================================
// Multi-School (تعدد المدارس)
// =====================================================

// مدير عام: يرى كل المدارس ويبدّل بينها
function isSuperAdmin() {
    return isLoggedIn() && ($_SESSION['role'] ?? '') === 'superadmin';
}

/**
 * المدرسة الفعّالة الحالية.
 * - مستخدم عادي: مدرسته الثابتة دائماً.
 * - مدير عام: المدرسة المختارة من الأعلى (أو 0 = كل المدارس).
 * يرجع int (0 يعني "كل المدارس" — متاح للمدير العام فقط).
 */
/**
 * المدارس الفعّالة المختارة من الأعلى (تطبّق على كل البرنامج: اللوائح والتقارير).
 * مصفوفة ids — فارغة = كل المدارس. المستخدم العادي: مدرسته فقط.
 * يدعم اختيار عدة مدارس معاً (واحدة/تنتين/تلاتة/الكل).
 */
function activeSchoolIds() {
    // 🏫 (2026-09-25) تجاوز لطلب واحد: تصريح مؤسّسي (ضمان/ضريبة) اختير له مدرسة من ضمن المختارة
    //    (institutionSchoolPick) — لا يغيّر اختيار المستخدم العام بالجلسة.
    if (!empty($GLOBALS['msa_school_override'])) return array_values(array_map('intval', (array)$GLOBALS['msa_school_override']));
    // حساب مدرسة (قراءة فقط): نطاقه = المدارس المسموحة له.
    // إن كان يملك عدة مدارس (أو الكل) يستطيع تصفيتها من المبدّل الأعلى (ضمن المسموح فقط).
    if (isViewer()) {
        $allowed = viewerAllowedSchoolIds();
        if (count($allowed) <= 1) return $allowed;               // مدرسة واحدة (أو لا شيء)
        $sel = $_SESSION['active_schools'] ?? [];
        if (!is_array($sel)) $sel = [];
        $sel = array_values(array_intersect(array_map('intval', $sel), $allowed));
        return $sel ?: $allowed;                                  // فارغ = كل المسموح
    }
    if (!isSuperAdmin()) {
        $sid = (int)($_SESSION['school_id'] ?? 0);
        return $sid > 0 ? [$sid] : [];
    }
    // توافق خلفي: إذا في active_school_id قديم مفرد ولا يوجد active_schools
    if (!isset($_SESSION['active_schools']) && !empty($_SESSION['active_school_id'])) {
        $_SESSION['active_schools'] = [(int)$_SESSION['active_school_id']];
    }
    $ids = $_SESSION['active_schools'] ?? [];
    if (!is_array($ids)) $ids = [];
    return array_values(array_unique(array_filter(array_map('intval', $ids), fn($x) => $x > 0)));
}

/**
 * 🏫 (2026-09-25 «اخترت مدرستين وكبست تصريح الضمان الشهري عم بينطّ على صفحة التصاريح الرسمية»):
 * التصاريح المؤسّسية (ضمان/ضريبة) تُصدَر لمدرسة واحدة برقم صاحب عمل واحد. مع عدة مدارس مختارة
 * لا نطرد المستخدم: نعرض له المدارس المختارة ليختار واحدة (زرّ لكل مدرسة برابط &school_id=)،
 * وعند وصول school_id ضمن نطاقه نحصر هذا الطلب فقط بها (msa_school_override) — الاختيار العام لا يتغيّر.
 * تعيد: صفّ المدرسة المختارة، أو null (اعرض المنتقي) — المصدر الواحد لـofficial_forms/official_export.
 */
function institutionSchoolPick(): ?array {
    $sid = (int)($_GET['school_id'] ?? 0);
    if ($sid <= 0) return null;
    $scope = activeSchoolIds() ?: allActiveSchoolIdsCached();
    if (!in_array($sid, array_map('intval', $scope), true)) return null;
    $GLOBALS['msa_school_override'] = [$sid];
    return currentSchool();
}
/** المدارس ضمن النطاق الحالي (المختارة من الأعلى، أو كل الفاعلة بوضع «الكل») */
function institutionSchoolChoices(): array {
    $ids = activeSchoolIds() ?: allActiveSchoolIdsCached();
    $out = [];
    foreach (allSchools() as $s) if (in_array((int)$s['id'], $ids, true)) $out[] = $s;
    return $out;
}
/**
 * 🏫 (2026-09-25 «وقت بدي اختار أي تصريح ممكن اختار مدرسة لحالها وممكن اختار عدة مدارس — بملفات الضمان ما عم تخلّيني
 * اختار عدة مدارس مع بعضها، بدي اختار أو وحدة لحالها أو مجموعة»): مع عدة مدارس مختارة التصريح المؤسّسي يُصدَر
 * **للمجموعة معاً** (الاستعلامات تجمعها عبر schoolScopeWhere)، وصاحب العمل = صفّ «مدرسة مجموعة»:
 * الأساس = أوّل مدرسة مختارة (id/العنوان/mof_profile)، والاسم = اسم صاحب العمل الموحّد إن تشاركت المدارس رقم الضمان
 * نفسه (معظمها 25-82-043 = الراهبات المخلصيات)، وإلا أسماؤها متسلسلة + علم _group_mixed للتنبيه.
 * يعيد null بمدرسة واحدة (currentSchool تكفي) أو بلا مدارس.
 */
function institutionGroupSchool(bool $byCnssEmployer = false): ?array {
    $rows = institutionSchoolChoices();
    if (count($rows) <= 1) return $rows ? $rows[0] : null;
    // 🏛️ (2026-10-16 «تصريح الضمان للمدارس اللي عندن نفس رقم الضمان لازم يكون اسم المؤسسة الراهبات المخلصيات لسيدة البشارة — بس للضمان هيك»)
    //    بنماذج الضمان التصريح الواحد = صاحب عمل واحد (رقم واحد). مدارس مختارة بأرقام مختلفة ⇒ هذا الطلب وحده يُحصر بمجموعة الرقم
    //    المختار (&cnss_emp=) أو الأكبر عدداً (25-82-043 = الراهبات المخلصيات لسيدة البشارة)، والمجموعات الأخرى حبوب للتبديل بالشارة.
    //    لا يغيّر اختيار المستخدم بالجلسة (msa_school_override لهذا الطلب فقط). نماذج المالية تبقى كما كانت.
    $cnssGroups = null; $cnssKey = '';
    if ($byCnssEmployer) {
        $groups = [];
        foreach ($rows as $s) { $groups[cnssEmployerNumberKey($s['nssf_employer_number'] ?? '')][] = $s; }
        if (count($groups) > 1) {
            $known = fn(array $gs) => (int)((cnssEmployerSchool($gs[0])['name_ar'] ?? '') !== ($gs[0]['name_ar'] ?? '')); // رقم معروف بلائحة أصحاب العمل (الراهبات) يتقدّم عند التعادل
            uasort($groups, fn($a, $b) => [count($b), $known($b)] <=> [count($a), $known($a)]);
            $want = cnssEmployerNumberKey((string)($_GET['cnss_emp'] ?? ''));
            $cnssKey = ($want !== '' && isset($groups[$want])) ? $want : (string)array_key_first($groups);
            $cnssGroups = [];
            foreach ($groups as $k => $gs) {
                $e = cnssEmployerSchool($gs[0]);
                $cnssGroups[$k] = ['key' => $k, 'number' => (string)($gs[0]['nssf_employer_number'] ?? ''), 'count' => count($gs),
                                   'name' => count($gs) === 1 ? (string)($gs[0]['name_ar'] ?: $gs[0]['name_fr']) : (string)($e['name_ar'] ?? ''),
                                   'ids' => array_map(fn($s) => (int)$s['id'], $gs), 'schools' => array_map(fn($s) => (string)($s['name_ar'] ?: $s['name_fr']), $gs)];
            }
            $rows = array_values($groups[$cnssKey]);
            $GLOBALS['msa_school_override'] = array_map(fn($s) => (int)$s['id'], $rows);
            if (count($rows) === 1) {
                $one = $rows[0];
                $one['_group_ids'] = [(int)$one['id']]; $one['_group_names'] = [(string)($one['name_ar'] ?: $one['name_fr'])]; $one['_group_mixed'] = false;
                $one['_cnss_groups'] = $cnssGroups; $one['_cnss_key'] = $cnssKey;
                return $one;
            }
        }
    }
    $base = $rows[0];
    $keys = array_unique(array_map(fn($s) => cnssEmployerNumberKey($s['nssf_employer_number'] ?? ''), $rows));
    $same = count($keys) === 1 && $keys[0] !== '';
    $g = $base;
    $g['_group_ids'] = array_map(fn($s) => (int)$s['id'], $rows);
    $g['_group_names'] = array_map(fn($s) => (string)($s['name_ar'] ?: $s['name_fr']), $rows);
    $g['_group_mixed'] = !$same;
    if ($same) {
        $e = cnssEmployerSchool($base); // اسم صاحب العمل الموحّد حسب رقمه (إن كان معروفاً) وإلا اسم الأولى
        $g['name_ar'] = $e['name_ar']; $g['name_fr'] = $e['name_fr'];
        if ($e['name_ar'] === $base['name_ar']) { // رقم غير معروف بلائحة أصحاب العمل ⇒ الأسماء متسلسلة
            $g['name_ar'] = implode(' + ', $g['_group_names']);
            $g['name_fr'] = implode(' + ', array_map(fn($s) => (string)($s['name_fr'] ?: $s['name_ar']), $rows));
        }
    } else {
        $g['name_ar'] = implode(' + ', $g['_group_names']);
        $g['name_fr'] = implode(' + ', array_map(fn($s) => (string)($s['name_fr'] ?: $s['name_ar']), $rows));
    }
    if ($cnssGroups !== null) { $g['_cnss_groups'] = $cnssGroups; $g['_cnss_key'] = $cnssKey; }
    return $g;
}
/** شارة فوق التصريح: «التصريح لمجموعة المدارس: …» (+ تنبيه إن اختلفت أرقام الضمان) */
function institutionGroupBadgeHtml(array $g): string {
    // 🏛️ (2026-10-16) نماذج الضمان: صاحب عمل واحد لكل تصريح + حبوب التبديل بين أرقام الضمان المختارة
    if (!empty($g['_cnss_groups'])) {
        $cur = (string)($g['_cnss_key'] ?? '');
        $h = '<div class="no-print" style="background:#eef2ff;border:1px solid #c7d2fe;border-radius:10px;padding:10px 14px;margin-bottom:12px;font-weight:700">'
           . '<i class="fas fa-shield-alt"></i> تصريح الضمان لصاحب العمل / Déclaration CNSS de l\'employeur : <b>' . e((string)($g['name_ar'] ?? '')) . '</b>'
           . ' <span style="font-weight:400;color:#475569">— رقم ' . e((string)($g['nssf_employer_number'] ?? '')) . ' · ' . count($g['_group_ids'] ?? []) . ' مؤسسة'
           . (count($g['_group_ids'] ?? []) > 1 ? ' (' . e(implode(' + ', $g['_group_names'] ?? [])) . ')' : '') . '</span>';
        if (count($g['_cnss_groups']) > 1) {
            $h .= '<div class="cnss-emp-pick" style="margin-top:6px;display:flex;flex-wrap:wrap;gap:6px;align-items:center"><span style="font-weight:600;color:#475569">أرقام ضمان أخرى ضمن اختيارك — تصريح لكل رقم / Autres employeurs :</span>';
            foreach ($g['_cnss_groups'] as $k => $grp) {
                $q = $_GET; $q['cnss_emp'] = $k; $url = '?' . http_build_query($q);
                $h .= '<a class="btn btn-sm ' . ($k === $cur ? 'btn-primary' : 'btn-light') . '" href="' . e($url) . '" title="' . e(implode(' + ', $grp['schools'])) . '"><i class="fas fa-building"></i> ' . e($grp['name']) . ' — ' . e($grp['number']) . ' (' . (int)$grp['count'] . ')</a>';
            }
            $h .= '</div>';
        }
        return $h . '</div>';
    }
    $h = '<div class="no-print" style="background:#eef2ff;border:1px solid #c7d2fe;border-radius:10px;padding:10px 14px;margin-bottom:12px;font-weight:700">'
       . '<i class="fas fa-school"></i> التصريح لمجموعة المدارس معاً / Déclaration groupée : ' . e(implode(' + ', $g['_group_names'] ?? []))
       . ' <span style="font-weight:400;color:#475569">— رقم صاحب العمل: ' . e((string)($g['nssf_employer_number'] ?? '')) . '</span>';
    if (!empty($g['_group_mixed'])) $h .= '<div style="color:#b91c1c;font-weight:700;margin-top:6px">⚠️ المدارس المختارة بأرقام ضمان مختلفة — التصريح يجمعها تحت رقم المدرسة الأولى. اختر مدارس بنفس رقم صاحب العمل إن أردت تصريحاً رسمياً واحداً.</div>';
    return $h . '</div>';
}
/** شارة فوق التصريح: «لمدرسة: X — اختر مدرسة أخرى» عندما اختيرت من المنتقي */
function institutionSchoolBadgeHtml(array $school): string {
    $base = $_GET; unset($base['school_id']);
    return '<div class="no-print" style="background:#eef2ff;border:1px solid #c7d2fe;border-radius:10px;padding:10px 14px;margin-bottom:12px;font-weight:700">'
         . '<i class="fas fa-school"></i> التصريح لمدرسة / École : ' . e($school['name_ar'] ?: $school['name_fr'])
         . ' &nbsp;—&nbsp; <a href="?' . e(http_build_query($base)) . '">اختر مدرسة أخرى / autre école</a></div>';
}

// المدرسة الحالية المفردة (لعمليات الإدخال/النماذج): الرقم إذا مختارة وحدة فقط، وإلا 0
function currentSchoolId() {
    $ids = activeSchoolIds();
    return count($ids) === 1 ? $ids[0] : 0;
}

// هل نحن في وضع "كل المدارس" أو عدة مدارس (عرض مجمّع)؟
function isAllSchools() {
    return count(activeSchoolIds()) !== 1;
}

/**
 * جملة SQL لتقييد الاستعلام بالمدارس المختارة (واحدة أو عدة). آمنة (أرقام).
 * مثال: "SELECT * FROM employees WHERE is_deleted=0" . schoolScopeSql()
 */
/**
 * 🔵 معرّفات المدارس **الفاعلة** (is_active=1) — تعريف «كل المدارس».
 * وضع «كل المدارس» كان يعني «بلا أي فلترة» فتُدمَج بياناتُ المدارس المعطّلة في كل
 * المجاميع (641 مليون ل.ل بسنة 2025-2026) رغم أنها لا تظهر بمبدّل المدارس ولا بالتقارير.
 * القاعدة الملزِمة: أي عرض/تقرير يستثني المدارس المعطّلة.
 */
function allActiveSchoolIdsCached() {
    static $ids = null;
    if ($ids === null) {
        try { $ids = array_map('intval', array_column(allSchools(), 'id')); }
        catch (Exception $e) { $ids = []; }
    }
    return $ids;
}

function schoolScopeSql($column = 'school_id') {
    $ids = activeSchoolIds();
    if (empty($ids)) $ids = allActiveSchoolIdsCached(); // «الكل» = كل الفاعلة (لا المعطّلة)
    if (empty($ids)) return ' ';                        // لا مدارس فاعلة: لا تُعطّل الصفحة
    $in = implode(',', array_map('intval', $ids));
    return " AND {$column} IN ({$in}) ";
}

// نفس الفكرة لكن كأول شرط (بدون AND بادئة)
function schoolScopeWhere($column = 'school_id') {
    $ids = activeSchoolIds();
    if (empty($ids)) $ids = allActiveSchoolIdsCached();
    if (empty($ids)) return ' 1 ';
    $in = implode(',', array_map('intval', $ids));
    return " {$column} IN ({$in}) ";
}

/**
 * يتطلّب اختيار مدرسة محددة (لصفحات إدخال البيانات).
 * المدير العام في وضع "كل المدارس" لا يمكنه إضافة/تعديل — يُعاد توجيهه لاختيار مدرسة.
 */
function requireSchoolSelected() {
    if (currentSchoolId() === 0) {
        $_SESSION['flash_error'] = 'يرجى اختيار مدرسة محددة من الأعلى أولاً / Veuillez sélectionner une école';
        header('Location: ' . BASE_URL . 'pages/schools.php');
        exit;
    }
}

/**
 * 🔵 من وضع «كل المدارس»: إن كان الإجراء يخصّ موظفاً معيّناً، بدّل الجلسة لمدرسته تلقائياً
 * وأكمل — بدل تحويل المستخدم للائحة المدارس ليختار بنفسه. تُستدعى قبل requireSchoolSelected().
 * تتقيد بالمدارس المسموحة للمستخدم (schoolScopeSql) فلا تفتح مدرسة ليست من صلاحياته.
 */
function autoSwitchToEmployeeSchool(int $employeeId): void {
    if ($employeeId <= 0 || !isAllSchools()) return;
    $st = getDB()->prepare("SELECT school_id FROM employees WHERE id = ? AND is_deleted = 0" . schoolScopeSql());
    $st->execute([$employeeId]);
    $sid = (int)$st->fetchColumn();
    if ($sid > 0) {
        $_SESSION['active_schools'] = [$sid];
        unset($_SESSION['report_schools']);
    }
}

// بيانات المدرسة الحالية (صف من جدول schools) أو null في وضع "الكل"
function currentSchool() {
    static $cache = [];
    $sid = currentSchoolId();
    if ($sid === 0) return null;
    if (!array_key_exists($sid, $cache)) {
        $stmt = getDB()->prepare("SELECT * FROM schools WHERE id = ? AND is_deleted = 0");
        $stmt->execute([$sid]);
        $cache[$sid] = $stmt->fetch() ?: null;
    }
    return $cache[$sid];
}

// اسم المدرسة الحالية حسب اللغة (مع بديل في وضع "الكل")
function currentSchoolName($lang = null) {
    $lang = $lang ?: ($_SESSION['lang'] ?? 'fr');
    $school = currentSchool();
    if (!$school) {
        return $lang === 'ar' ? 'كل المدارس' : 'Toutes les écoles';
    }
    return $lang === 'ar' ? $school['name_ar'] : $school['name_fr'];
}

/* 🏛️ صاحب العمل تجاه الضمان الاجتماعي (بطلب المستخدم 2026-08-19):
 * «كل شي تابع للضمان» (الإفادات والنماذج والتقارير) يصدر باسم صاحب العمل المسجَّل
 * لدى الصندوق برقمه — فكل المؤسسات التي رقمها 25-82-043 تصدر أوراق ضمانها باسم
 * «الراهبات المخلصيات لسيدة البشارة» (الجمعية صاحبة الرقم)، وما عداها باسم مؤسسته.
 * المطابقة برقم صاحب العمل مطبَّعاً (تجاهل الفراغات والأصفار البادئة: «25 - 82 - 43» = «25 - 82 - 043»). */
function cnssEmployerNumberKey($num): string {
    $num = strtr((string)$num, ['٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4','٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9']);
    $parts = preg_split('/[^0-9]+/', $num, -1, PREG_SPLIT_NO_EMPTY);
    return implode('-', array_map('intval', $parts));
}
/* ☑️ دوام العمل بنماذج استخدام الأجير (2026-10-27): أقل من 72 ساعة **بالشهر** = جزئي، 72 وما فوق = كامل.
 * $hrsMonth = ساعات الشهر كما بالشاشة (الافتراضي ساعات الأسبوع × 4)؛ $chosen = اختيار المستخدم الصريح (full|part) يغلب الرقم.
 * بلا ساعات ولا اختيار = كامل (كما كان النموذج يطلع دائماً). */
function cnssDawamOf($hrsMonth, string $chosen = ''): string {
    if ($chosen === 'full' || $chosen === 'part') return $chosen;
    $h = trim((string)$hrsMonth);
    if ($h === '' || !is_numeric($h)) return 'full';
    return (float)$h < 72 ? 'part' : 'full';
}
/* «عمل الأجير» في نماذج الضمان (بطلب المستخدم 2026-08-19): الأستاذ يُكتب «أستاذ» فقط
 * (لا «أستاذ في الملاك» ولا «أستاذ متعاقد») — والموظف الإداري حسب وظيفته الفعلية. */
function cnssOccupationAr(array $emp): string {
    if (($emp['employee_type'] ?? '') === 'employe') {
        $jt = trim((string)($emp['job_title'] ?? ''));
        return $jt !== '' ? jobTitleLabel($jt, 'ar') : 'موظف';
    }
    return 'أستاذ';
}

/* 🏙️ «صحح العنوان» (بطلب المستخدم 2026-08-20): عناوين مدارس مخزّنة بمقاطع مكررة
 * («عبرا - عبرا - الراهبات المخلصيات») — للعرض بالوثائق نشيل المقطع المكرر ونبقي أول ظهور. */
function dedupeAddress($addr): string {
    $parts = preg_split('/\s*[-–ـ]\s*/u', trim((string)$addr), -1, PREG_SPLIT_NO_EMPTY);
    $seen = []; $out = [];
    foreach ($parts as $p) {
        $k = preg_replace('/\s+/u', ' ', trim($p));
        // مقطع بلا أي حرف/رقم («.» وحدها) = زبالة إدخال — لا يُعرض
        if ($k === '' || isset($seen[$k]) || !preg_match('/[\p{L}\p{N}]/u', $k)) continue;
        $seen[$k] = 1; $out[] = $k;
    }
    return implode(' - ', $out);
}

/**
 * 🩹 شفاء ذاتي مرّة واحدة (2026-08-20 «صححها كلها وين ما كان — برنامج ما لازم يكون فيه أخطاء»):
 * عناوين مدارس مخزّنة بمقاطع مكررة («عبرا - عبرا - الراهبات المخلصيات»، وزوج مكرر كامل بمدرسة)
 * وألف مكررة بأول كلمة («االمحتقرة») — ننقّي address (وaddress_fr إن وُجد) بالداتا نفسها،
 * فتصير كل الشاشات والتقارير والنماذج نظيفة من مصدرها. idempotent: المنقّى لا يتبدّل ثانيةً.
 */
function healSchoolAddressDedupe20260820() {
    $flag = 'school_address_dedupe_2026_08_20';
    if (getSetting($flag, '') !== '') return;
    try {
        $db = getDB();
        $cols = ['address'];
        try { $db->query("SELECT address_fr FROM schools LIMIT 1"); $cols[] = 'address_fr'; } catch (Throwable $e) {}
        $n = 0;
        foreach ($db->query("SELECT * FROM schools")->fetchAll(PDO::FETCH_ASSOC) as $s) {
            foreach ($cols as $c) {
                $old = (string)($s[$c] ?? '');
                if (trim($old) === '') continue;
                $new = preg_replace('/(^|\s)اا/u', '$1ا', dedupeAddress($old));
                if ($new !== $old) {
                    $db->prepare("UPDATE schools SET `$c` = ? WHERE id = ?")->execute([$new, (int)$s['id']]);
                    $n++;
                }
            }
        }
        setSetting($flag, date('Y-m-d H:i') . " ($n حقل)");
    } catch (Throwable $e) { /* لا تكسر الصفحة — يُعاد عند الفتح التالي */ }
}

/**
 * 🩹 شفاء ذاتي مرّة واحدة (2026-08-21 «اسم المكان مظبوط بالفرنسي»): حرف تشكيل عربي ضائع
 * بأول الاسم الفرنسي لمدرسة («ُEcole St.Georges» بيارون) — ننقّي name_fr وaddress_fr من
 * حروف التشكيل والتطويل العربية بالداتا نفسها فتصير كل الإفادات اللاتينية نظيفة. idempotent.
 */
function healSchoolNameFrDiacritics20260821() {
    $flag = 'school_name_fr_diacritics_2026_08_21';
    if (getSetting($flag, '') !== '') return;
    try {
        $db = getDB();
        $n = 0;
        foreach ($db->query("SELECT * FROM schools")->fetchAll(PDO::FETCH_ASSOC) as $s) {
            foreach (['name_fr', 'address_fr'] as $c) {
                if (!array_key_exists($c, $s)) continue;
                $old = (string)($s[$c] ?? '');
                if (trim($old) === '') continue;
                $new = trim(preg_replace('/[\x{0617}-\x{061A}\x{064B}-\x{0652}\x{0670}\x{0640}]/u', '', $old));
                if ($new !== $old) {
                    $db->prepare("UPDATE schools SET `$c` = ? WHERE id = ?")->execute([$new, (int)$s['id']]);
                    $n++;
                }
            }
        }
        setSetting($flag, date('Y-m-d H:i') . " ($n حقل)");
    } catch (Throwable $e) { /* لا تكسر الصفحة — يُعاد عند الفتح التالي */ }
}

/**
 * 🩹 شفاء ذاتي (2026-08-20 «الراتب بدك تجمعو مع الإضافي أو المكافأة إذا محطوطين — صحح»):
 * علاوات (أجر إضافي/نقل) موجودة بنسخة الكمبيوتر وناقصة أونلاين (مثال السي موسى: الإضافي
 * 133م مفقود أونلاين فطلع «الراتب الحالي» بنموذج الضمان أساساً فقط). اللائحة الكاملة مولَّدة
 * من الداتا المحلية بassets/data/bonuses_backfill_20260820.json — هنا نضيف **الناقص فقط**
 * (موظف مطابق الهوية بالاسم أو رقم الضمان، وما عنده علاوة فعّالة من نفس النوع لنفس السنة)
 * ثم نعيد حساب أشهر تلك السنة الموجودة له. يعمل دفعاتٍ (25 موظفاً بالفتحة) حتى لا يعلّق
 * الأونلاين، ويتابع تلقائياً بالفتحات التالية إلى أن يختم بـdone. idempotent بالكامل.
 */
function healBonusBackfill20260820() {
    $flagKey = 'bonus_backfill_2026_08_20';
    $st = getSetting($flagKey, '');
    if (strpos($st, 'done') === 0) return;
    $file = __DIR__ . '/../assets/data/bonuses_backfill_20260820.json';
    if (!is_file($file)) return;
    try {
        $db = getDB();
        $list = json_decode((string)file_get_contents($file), true);
        if (!is_array($list) || !$list) { setSetting($flagKey, 'done (ملف فارغ)'); return; }
        $byEmp = [];
        foreach ($list as $r) $byEmp[(int)$r['e']][] = $r;
        $ids = array_keys($byEmp); sort($ids);
        $from = (strpos($st, 'i=') === 0) ? (int)substr($st, 2) : 0;
        $insTot = (strpos($st, 'i=') === 0 && strpos($st, '+') !== false) ? (int)substr($st, strpos($st, '+') + 1) : 0;
        @set_time_limit(600);
        require_once __DIR__ . '/payroll_calculator.php';
        $batch = 0;
        for ($i = $from; $i < count($ids); $i++) {
            if (++$batch > 25) { setSetting($flagKey, 'i=' . $i . ' +' . $insTot); return; } // يتابع بالفتحة الجاية
            $eid = $ids[$i];
            $eq = $db->prepare("SELECT first_name_ar, last_name_ar, nssf_number FROM employees WHERE id=? AND is_deleted=0");
            $eq->execute([$eid]);
            $er = $eq->fetch();
            if (!$er) continue;
            $recalcYears = [];
            foreach ($byEmp[$eid] as $b) {
                // أمان الهوية: نفس الاسم والشهرة، أو نفس رقم الضمان — وإلا لا نلمس
                $nameOk = trim((string)$er['first_name_ar']) === trim((string)$b['fn'])
                       && trim((string)$er['last_name_ar'])  === trim((string)$b['ln']);
                $nssfOk = trim((string)$b['ns']) !== '' && trim((string)$er['nssf_number']) === trim((string)$b['ns']);
                if (!$nameOk && !$nssfOk) continue;
                $has = $db->prepare("SELECT 1 FROM employee_bonuses WHERE employee_id=? AND school_year=? AND bonus_type=? AND is_active=1 LIMIT 1");
                $has->execute([$eid, $b['sy'], $b['t']]);
                if ($has->fetchColumn()) continue; // عنده — لا تكرار ولا تعديل
                $db->prepare("INSERT INTO employee_bonuses (employee_id,bonus_type,period_number,school_year,amount,value_type,currency,start_month,end_month,is_active)
                              VALUES (?,?,?,?,?,?,?,?,?,1)")
                   ->execute([$eid, $b['t'], $b['p'], $b['sy'], $b['a'], $b['vt'], $b['cur'], $b['sm'], $b['em']]);
                $recalcYears[(string)$b['sy']] = 1; $insTot++;
            }
            foreach (array_keys($recalcYears) as $sy) {
                // 🔴 (2026-08-29) كان يستدعي المحرّك الكامل مباشرةً فصفّر أساس المنقولين بلا إعداد أونلاين
                // (عبرا/الانتقال/النياح/البشارة — 2026-08-20). المسار الآمن الوحيد: recalcEmployeeYear.
                try { recalcEmployeeYear($eid, $sy); } catch (Throwable $e) {}
            }
        }
        setSetting($flagKey, 'done ' . date('Y-m-d H:i') . " (+$insTot علاوة)");
    } catch (Throwable $e) { /* لا تكسر الصفحة — يُعاد عند الفتح التالي */ }
}

function cnssEmployerSchool(?array $school): ?array {
    if (!$school) return $school;
    static $EMPLOYERS = [
        '25-82-43' => ['ar' => 'الراهبات المخلصيات لسيدة البشارة',
                       'fr' => "Sœurs Salvatoriennes de Notre-Dame de l'Annonciation"],
    ];
    $key = cnssEmployerNumberKey($school['nssf_employer_number'] ?? '');
    if ($key !== '' && isset($EMPLOYERS[$key])) {
        $school['name_ar'] = $EMPLOYERS[$key]['ar'];
        $school['name_fr'] = $EMPLOYERS[$key]['fr'];
    }
    return $school;
}

// تحويل قائمة معرّفات الصفوف ("13,14") إلى أسماء مفصولة بفواصل عربية. يرجع '—' إن لم توجد.
// محصّن: لو جدول class_levels غير موجود (قبل migration 015) يرجع '—'.
// $frOnly=true: الأسماء الفرنسية فقط (CP، CE1...) — تُستعمل بالكشف السنوي بطلب المستخدم.
function classLevelNames($csv, bool $frOnly = false) {
    static $map = null;
    if ($map === null) {
        $map = [];
        // 🩹 شفاء ذاتي (طلب المستخدم 2026-08-25: «أسماء الصفوف بالفرنسي EB7,EB8...»): صفوف
        // زُرعت بلا name_fr (البذر 015 لا يملأه) فكان الكشف يسقط للعربي — نملأ الفرنسي
        // المعروف بالذاكرة دائماً، ونثبّته بقاعدة البيانات (محجوب عن حسابات القراءة-فقط)
        $frDefaults = [
            'روضة أولى'=>'PS','روضة ثانية'=>'MS','روضة ثالثة'=>'GS',
            'الأول أساسي'=>'EB1','الثاني أساسي'=>'EB2','الثالث أساسي'=>'EB3','الرابع أساسي'=>'EB4',
            'الخامس أساسي'=>'EB5','السادس أساسي'=>'EB6','السابع أساسي'=>'EB7','الثامن أساسي'=>'EB8','التاسع أساسي'=>'EB9',
            'الأول ثانوي'=>'Secondaire 1','الثاني ثانوي'=>'Secondaire 2','الثالث ثانوي'=>'Secondaire 3',
        ];
        try { foreach (getDB()->query("SELECT id, name, name_fr FROM class_levels") as $r) {
            $fr = trim((string)($r['name_fr'] ?? ''));
            $ar = trim((string)$r['name']);
            if ($fr === '' && isset($frDefaults[$ar])) {
                $fr = $frDefaults[$ar];
                if (!isViewer()) {
                    try { getDB()->prepare("UPDATE class_levels SET name_fr = ? WHERE id = ? AND (name_fr IS NULL OR name_fr = '')")
                                 ->execute([$fr, (int)$r['id']]); } catch (Exception $eH) {}
                }
            }
            $map[(int)$r['id']] = ['fr' => $fr, 'ar' => (string)$r['name']];
        } }
        catch (Exception $e) { $map = []; }
    }
    $names = [];
    foreach (array_filter(array_map('intval', explode(',', (string)$csv))) as $cid) {
        if (!isset($map[$cid])) continue;
        $fr = $map[$cid]['fr']; $ar = $map[$cid]['ar'];
        // العرض: الفرنسي قبل العربي (fr / ar)، أو الفرنسي وحده ($frOnly)، مع سقوط للعربي إن لا فرنسي
        $names[] = $frOnly ? ($fr !== '' ? $fr : $ar) : ($fr !== '' ? ($fr . ' / ' . $ar) : $ar);
    }
    if (!$names) return '—';
    return implode($frOnly ? ', ' : '، ', $names);
}

/**
 * 🏫 نطاق المدارس للصفحات الجماعية (2026-09-26 «بدي بصفحة التعويضات اقدر اختار كمان عدة مدارس»):
 * التعويض العائلي والمكافآت/النقل الجماعي كانا يقبلان مدرسة واحدة أو «كل المدارس» فقط — القاعدة الملزمة
 * [feedback-one-school-or-group]: أي صفحة = مدرسة واحدة أو مجموعة مختارة معاً أو الكل، بلا طرد لمدرسة واحدة.
 * يقرأ (GET ثم POST): sch_all=1 (الكل) أو sch[]=id (مجموعة) — والقديم sch=all / sch=id يبقى مفهوماً.
 * الافتراضي (بلا أي وسيط): المدارس المختارة بالمبدّل الأعلى (فارغة = الكل). sch_set بلا شيء مشيّك = الكل.
 * غير المدير العام: مدارسه المسموحة فقط مهما أرسل. «الكل» = المدارس الفاعلة فقط (المعطّلة لا تُدمَج).
 * يعيد: all (bool) · ids (المدارس المعنيّة فعلياً، حتى بوضع الكل) · multi (أكثر من مدرسة) · label · query (للروابط) · hidden (للفورمات).
 */
/** 🏫 (2026-11-14 «إذا مختار مدرسة معيّنة… بكل الأيقونات وحتى النظام يعطيني معلومات المدرسة اللي مختارها… وإذا مختار مدرستين أو كلّن بيفرجيني اللي مختارهن»)
 *  لائحة مدارس للعرض ⇒ فقط المختارة من الأعلى (فارغ = كل المدارس). للعرض فقط — لوائح التحقّق من الصلاحية تبقى كاملة. */
function msaSelectedSchools(array $schools): array {
    $sel = activeSchoolIds();
    if (!$sel) return $schools;
    return array_values(array_filter($schools, fn($s) => in_array((int)($s['id'] ?? 0), $sel, true)));
}
function pageSchoolScope(): array {
    $active = allActiveSchoolIdsCached();
    $top_ = activeSchoolIds(); if ($top_ && isSuperAdmin()) $active = array_values(array_intersect($active, $top_));   // 🏫 منتقي الصفحة ضمن المدارس المختارة من الأعلى فقط
    $ids = []; $all = false;
    if (!isSuperAdmin()) {
        $ids = activeSchoolIds();
    } else {
        $rawArr = $_GET['sch'] ?? $_POST['sch'] ?? null;
        if (isset($_GET['sch_all']) || isset($_POST['sch_all'])) $all = true;
        elseif (is_array($rawArr)) $ids = array_map('intval', $rawArr);
        elseif ($rawArr !== null && (string)$rawArr !== '') { if ((string)$rawArr === 'all') $all = true; else $ids = [(int)$rawArr]; }
        elseif (isset($_GET['sch_set']) || isset($_POST['sch_set'])) $all = true;
        else $ids = activeSchoolIds();
        $ids = array_values(array_unique(array_filter($ids, fn($x) => in_array((int)$x, $active, true))));
        if (!$all && !$ids && !is_array($rawArr) && ($rawArr === null || (string)$rawArr === '')) $all = true; // بلا اختيار صالح = الكل
        if ($all) $ids = $active;
    }
    $names = [];
    if (!$all) foreach (allSchools() as $s) if (in_array((int)$s['id'], $ids, true)) $names[] = (string)($s['name_ar'] ?: $s['name_fr']);
    $q = $all ? 'sch_all=1' : implode('&', array_map(fn($i) => 'sch%5B%5D=' . (int)$i, $ids));
    $hidden = $all ? '<input type="hidden" name="sch_all" value="1">' : implode('', array_map(fn($i) => '<input type="hidden" name="sch[]" value="' . (int)$i . '">', $ids));
    return [
        'all'    => $all,
        'ids'    => $ids,
        'multi'  => $all || count($ids) > 1,
        'label'  => $all ? 'كل المدارس' : ($names ? implode(' + ', $names) : '—'),
        'query'  => $q,
        'hidden' => $hidden . '<input type="hidden" name="sch_set" value="1">',
    ];
}
/** شرط SQL للنطاق (يبدأ بـ AND) — أرقام آمنة؛ بلا مدارس = لا أحد */
function pageSchoolScopeSql(array $scope, string $column = 'e.school_id'): string {
    if (!$scope['ids']) return ' AND 1=0';
    return ' AND ' . $column . ' IN (' . implode(',', array_map('intval', $scope['ids'])) . ')';
}
/** منتقي المدارس بخانات تشييك (الكل + مدرسة مدرسة) — يرسل الفورم عند أي تغيير؛ غير المدير العام: حقول مخفية */
function pageSchoolPickerHtml(array $scope, string $formId = ''): string {
    if (!isSuperAdmin()) return $scope['hidden'];
    $sub = '(window.msaSubmitSoon||function(f){f.submit()})(this.form)'; // ⏳ إرسال مؤجَّل يجمع عدّة مدارس بإرسال واحد (app.js)
    $spList = msaSelectedSchools(allSchools());
    $spFew = count($spList) <= 3;   // 🧹 (2026-12-05 «رتّب كل الصفحات»): مدرسة أو اثنتان/ثلاث ⇒ خانة عادية بنفس سطر الفلاتر، لا سطر كامل العرض
    $h = '<div class="form-group mb-0' . ($spFew ? ' msa-sp-few' : '') . '"' . ($spFew ? '' : ' style="grid-column:1 / -1;flex:1 1 100%"') . '><label class="form-label"><i class="fas fa-school"></i> Écoles / <bdi>المدارس</bdi>'
       . ($spFew ? '' : ' <small style="font-weight:400;color:#64748b">— وحدة لحالها أو مجموعة معاً أو الكل / une, plusieurs ou toutes</small>') . '</label>'
       . '<div class="school-checks msa-school-pick"><input type="hidden" name="sch_set" value="1">'
       . '<span hidden data-msa-sync-name="sch_all" data-msa-sync-values="' . ($scope['all'] ? '1' : '') . '"></span>' // 🔁 msaSyncForms
       . '<span hidden data-msa-sync-name="sch[]" data-msa-sync-values="' . ($scope['all'] ? '' : implode(',', $scope['ids'])) . '"></span>'
       . '<label class="chk all"><input type="checkbox" autocomplete="off" name="sch_all" value="1"' . ($scope['all'] ? ' checked' : '') . ' onclick="msaSchoolPickAll(this);' . $sub . '"> <strong>Toutes / الكل</strong></label>';
    foreach (msaSelectedSchools(allSchools()) as $s) {
        $sid = (int)$s['id'];
        $h .= '<label class="chk"><input type="checkbox" autocomplete="off" name="sch[]" value="' . $sid . '"' . ((!$scope['all'] && in_array($sid, $scope['ids'], true)) ? ' checked' : '') . ' onclick="msaSchoolPickOne(this);' . $sub . '"> ' . e($s['name_ar'] ?: $s['name_fr']) . '</label>';
    }
    $h .= '</div></div>'
        . '<script>function msaSchoolPickAll(b){var w=b.closest(".msa-school-pick");if(b.checked){w.querySelectorAll(\'input[name="sch[]"]\').forEach(function(c){c.checked=false;});}else if(!Array.from(w.querySelectorAll(\'input[name="sch[]"]\')).some(function(c){return c.checked;})){b.checked=true;}}'
        . 'function msaSchoolPickOne(b){var w=b.closest(".msa-school-pick");var any=Array.from(w.querySelectorAll(\'input[name="sch[]"]\')).some(function(c){return c.checked;});var a=w.querySelector(\'input[name="sch_all"]\');if(a)a.checked=!any;}</script>';
    return $h;
}

/**
 * 📐 p12 (2026-10-03 «الترتيب»): يضع شريطَي الخيارات والتصدير بعد فورم الاختيار (GET بطاقة no-print) إن بدأت به الصفحة،
 * فيصير الترتيب: الاختيار ← الخيارات ← الكبسات ← المستند. إن لم تبدأ الصفحة بفورم اختيار: الشريطان أوّلاً كما كان.
 */
function msaOrderTopBars(string $bars, string $body): string {
    if (preg_match('/<form\b[^>]*>/i', $body, $m, PREG_OFFSET_CAPTURE)) {
        $tag = $m[0][0]; $at = (int)$m[0][1];
        // ما قبل الفورم: ستايل/سكربت الصفحة لا يُحسبان؛ شارة صغيرة مقبولة، أمّا جدول أو نصّ طويل فمعناه أنّ الفورم ليس رأس الصفحة
        $pre = $at < 300000 ? (string)preg_replace('#<(style|script)\b.*?</\1>#is', '', substr($body, 0, $at)) : '<table';
        if (mb_strlen(trim(strip_tags($pre))) < 3000 && stripos($tag, 'method="get"') !== false && preg_match('/class="[^"]*\bcard\b[^"]*"/', $tag) && strpos($tag, 'no-print') !== false
            && stripos($pre, '<table') === false && strpos($pre, 'doc-sheet') === false) {
            $end = stripos($body, '</form>', $at);
            if ($end !== false) {
                $end += 7;
                // فورمات اختيار متتالية (فلترة ثم شهر/سنة…) تبقى كلها فوق الشريطين
                while (preg_match('/\G(?:\s+|<(style|script)\b.*?<\/\1>|<!--.*?-->)*(<form\b[^>]*>)/is', $body, $n, PREG_OFFSET_CAPTURE, $end)
                    && stripos($n[2][0], 'method="get"') !== false && preg_match('/class="[^"]*\bcard\b[^"]*"/', $n[2][0]) && strpos($n[2][0], 'no-print') !== false
                    && ($e2 = stripos($body, '</form>', (int)$n[2][1])) !== false) { $end = $e2 + 7; }
                return substr($body, 0, $end) . $bars . substr($body, $end);
            }
        }
    }
    return $bars . $body;
}

// قائمة كل المدارس الفعّالة
function allSchools($activeOnly = true) {
    $sql = "SELECT * FROM schools WHERE is_deleted = 0";
    if ($activeOnly) $sql .= " AND is_active = 1";
    $sql .= " ORDER BY name_fr";
    return getDB()->query($sql)->fetchAll();
}

/**
 * المدارس المختارة في التقرير.
 * - مستخدم عادي: مدرسته فقط.
 * - مدير عام: يقرأ $_GET['schools'][] (مصفوفة ids). فارغة = كل المدارس.
 * يرجع مصفوفة ids (فارغة تعني "كل المدارس").
 */
function selectedReportSchoolIds() {
    if (!isSuperAdmin()) {
        // 🔴 حساب مدرسة (قراءة فقط) قد يكون مصرّحاً له بعدّة مدارس — وقتها users.school_id = NULL
        // فكان $sid = 0 ويُفهَم «كل المدارس» فيرى تقارير كل المدارس! الصحّ: مدارسه المصرّح بها فقط.
        if (isViewer()) {
            $allowed = viewerAllowedSchoolIds();
            if (!empty($allowed)) return array_values(array_map('intval', $allowed));
        }
        $sid = (int)($_SESSION['school_id'] ?? 0);
        // بلا مدرسة ولا تصريح: لا شيء (id مستحيل) — أفضل من كشف كل المدارس
        return $sid > 0 ? [$sid] : [-1];
    }
    // اختيار عدة مدارس معاً (٣ أو ٥ أو ٨ أو الكل) — يُثبَّت بالجلسة ليبقى محفوظاً
    if (isset($_GET['schools'])) {
        $sel = array_map('intval', (array)$_GET['schools']);
        $sel = array_values(array_unique(array_filter($sel, fn($x) => $x > 0)));
        $_SESSION['report_schools'] = $sel;       // فارغة = الكل
        return $sel;
    }
    if (isset($_SESSION['report_schools'])) {
        return $_SESSION['report_schools'];
    }
    // الافتراضي: يتبع اختيار المدارس العام من الأعلى (واحدة/عدة/الكل)
    return activeSchoolIds();
}

/**
 * فلترة «مَن كان موظّفاً خلال السنة الدراسية» — يرجع [sql, params].
 * السنة الدراسية تبدأ 1 تشرين الأول وتنتهي 30 أيلول. «all» أو فارغ = بلا فلترة.
 * $prefix: بادئة الأعمدة (مثلاً 'e.').
 */
// 📅 شرط «مَن يُفتَح له العام الجديد» (2026-09-14 «أساتذة نفس السنة مش أساتذة كل البرنامج»): فتح السنة كان يأخذ كل «فاعل» بلا تاريخ
//    ترك فنسخ 229 موظفاً لـ2026-2027 لم يُدفَع لهم شيء بـ2025-2026 (41 براتب قديم). القاعدة: راتب فعلي بالسنة السابقة (مستمرّ) أو
//    دخوله منذ بداية السنة السابقة (جديد). إن لم يكن للمدرسة أي راتب فعلي بالسنة السابقة (أوّل سنة لها بالبرنامج) يبقى الشرط القديم.
//    يُرجع جزء SQL يبدأ بـ" AND " (أو '' ) لاستعمال داخل استعلام على employees بلا alias.
function openYearCarrySql(PDO $db, int $schoolId, int $y1): string {
    $prevSy = ($y1 - 1) . '-' . $y1;
    $nz = '(m.base_plus_echelon_lbp > 0 OR m.net_salary_lbp > 0 OR m.total_due_lbp > 0)';
    $st = $db->prepare("SELECT 1 FROM monthly_salaries m JOIN employees e2 ON e2.id = m.employee_id WHERE e2.school_id = ? AND m.school_year = ? AND $nz LIMIT 1");
    $st->execute([$schoolId, $prevSy]);
    if (!$st->fetchColumn()) return '';
    return " AND (EXISTS (SELECT 1 FROM monthly_salaries m WHERE m.employee_id = employees.id AND m.school_year = " . $db->quote($prevSy) . " AND $nz)
                 OR hire_date >= " . $db->quote(($y1 - 1) . '-10-01') . ")";
}

/**
 * 🚪 تواريخ الترك الأربعة (2026-09-18 — «لازم يكون فيه تاريخ ترك للضمان وتاريخ لصندوق التعويضات وتاريخ للكل،
 * ومن بعدها حسب موضوع الترك بيصير — وإذا الترك من الكل يعني ما في اسم ولا رواتب من بعده»):
 *   • left_date_all     = ترك من الكل (نهائي): هو وحده الذي يُخرج الاسم والرواتب من السنين اللاحقة (قاعدة التارك §١٠).
 *   • left_date_cnss    = ترك الضمان: يوقف اشتراكات الضمان ولوائحه/إفاداته من الشهر التالي فقط — الاسم والراتب يكمّلان.
 *   • left_date_finance = ترك المالية: يوقف الضريبة ونماذج المالية فقط.
 *   • left_date_eoc     = ترك صندوق التعويضات: يوقف الصندوق ولوائحه فقط.
 * تاريخ الجهة الفعلي = الأبكر بين تاريخ الجهة وتاريخ «الكل» (مَن ترك الكل ترك كل جهة).
 * قبل هذا التاريخ كان أيّ تاريخ من الثلاثة = ترك كامل؛ فعند تركيب العمود يُعبَّأ «الكل» مرّة واحدة بالأبكر من
 * الثلاثة لكل الموجودين (لا يتغيّر أي سلوك قائم) — والقاعدة الجديدة تسري على ما يُدخَل بعدها.
 * العمود يتركّب ذاتياً (منهج DB self-install) — لا خطوة يدوية.
 */
/**
 * 📆 (2026-09-28 p1 «أنت بس محدّدلي هيدي الفترة غلط — لازم أنا حدّد الفترة اللي بدّي ياها»): الفترة المدفوعة بالسنة الدراسية
 * تُحدَّد بملف الموظف من شهر ← إلى شهر (بترتيب السنة الدراسية ت1 ← أيلول) بدل عدد ثابت يبدأ من ت1 دائماً.
 * الأعمدة pay_from_month / pay_to_month تتركّب ذاتياً؛ payment_months_per_year يبقى = عدد الأشهر (للتوافق مع كل ما يقرأه).
 */
function ensurePayPeriodColumns(): void {
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        $db = getDB();
        if (!msaHasCol($db, 'employees', 'pay_from_month')) {
            $db->exec("ALTER TABLE employees ADD COLUMN pay_from_month TINYINT NOT NULL DEFAULT 10 COMMENT 'أوّل شهر مدفوع بالسنة الدراسية' AFTER payment_months_per_year");
            $db->exec("ALTER TABLE employees ADD COLUMN pay_to_month TINYINT NOT NULL DEFAULT 9 COMMENT 'آخر شهر مدفوع بالسنة الدراسية' AFTER pay_from_month");
            // الموجودون: كانت الفترة تبدأ من ت1 دائماً وعدد أشهرها 12/11/10 ⇒ إلى أيلول/آب/تموز
            $db->exec("UPDATE employees SET pay_from_month = 10, pay_to_month = CASE COALESCE(payment_months_per_year,12) WHEN 10 THEN 7 WHEN 11 THEN 8 ELSE 9 END");
        }
    } catch (Throwable $e) { /* صلاحيات — paidMonthsFor يعود لعدد الأشهر */ }
}
/** أشهر السنة الدراسية بالترتيب: ت1(y1) … أيلول(y2) */
function schoolYearMonthList(int $y1, int $y2): array {
    return [[10,$y1],[11,$y1],[12,$y1],[1,$y2],[2,$y2],[3,$y2],[4,$y2],[5,$y2],[6,$y2],[7,$y2],[8,$y2],[9,$y2]];
}
/** ترتيب الشهر داخل السنة الدراسية: ت1=0 … أيلول=11 */
function schoolYearMonthIndex(int $m): int { return ($m + 2) % 12; }
/** الفترة المدفوعة للموظف بسنة دراسية: [[m,y],…] من pay_from_month إلى pay_to_month (وإلا من عدد الأشهر القديم) */
function paidMonthsFor(array $emp, int $y1, int $y2): array {
    $from = (int)($emp['pay_from_month'] ?? 0); $to = (int)($emp['pay_to_month'] ?? 0);
    $n = (int)($emp['payment_months_per_year'] ?? 12);
    // بلا أعمدة، أو صفّ كُتب بالعدد القديم فقط (10/11) وبقيت أعمدته على الافتراضي ت1 ← أيلول ⇒ العدد هو المرجع
    if ($from < 1 || $from > 12 || $to < 1 || $to > 12 || ($from === 10 && $to === 9 && ($n === 10 || $n === 11))) {
        $from = 10; $to = ($n === 10) ? 7 : (($n === 11) ? 8 : 9);
    }
    $a = schoolYearMonthIndex($from); $b = schoolYearMonthIndex($to);
    if ($b < $a) $b = $a; // فترة مقلوبة = شهر واحد (لا يُسمح بها من الفورم)
    $out = [];
    foreach (schoolYearMonthList($y1, $y2) as $i => $my) if ($i >= $a && $i <= $b) $out[] = $my;
    return $out;
}
/** نصّ الفترة المدفوعة لملف الموظف/الإفادات: «من تشرين الأول إلى أيلول (12 شهراً)» */
function paidPeriodLabel(array $emp, string $lang = 'ar'): string {
    $ms = paidMonthsFor($emp, 2000, 2001);
    if (!$ms) return '';
    $f = $ms[0][0]; $t = $ms[count($ms) - 1][0]; $n = count($ms);
    return $lang === 'ar' ? ('من ' . monthName($f, 'ar') . ' إلى ' . monthName($t, 'ar') . ' (' . $n . ' ' . ($n >= 3 && $n <= 10 ? 'أشهر' : 'شهراً') . ')')
                          : (monthName($f, 'fr', true) . ' → ' . monthName($t, 'fr', true) . ' (' . $n . ' mois)');
}
/** هل الشهر ضمن الفترة المدفوعة بملف الموظف؟ (الفترة نفسها لكل سنة دراسية — مصدرها paidMonthsFor) */
function monthInPaidPeriod(array $emp, int $month): bool {
    foreach (paidMonthsFor($emp, 2000, 2001) as $my) if ((int)$my[0] === $month) return true;
    return false;
}
/**
 * 📆🧹 (2026-09-30 مايكل متى #1820 عبرا: «أنا حطّيت 9 أشهر والبطاقة طلعت 12 شهر — هيدا خطأ برمجي» ثم توضيحه: «كل اللي بدّي ياه:
 * بس غيّر، بنفس السنة يتغيّر»): تقصير الفترة المدفوعة كان يعيد حساب أشهر الفترة الجديدة فقط ويترك الأشهر التي صارت خارجها مخزّنة
 * براتب كامل ⇒ تبقى بالبطاقة وبكل الكشوف. المصدر الواحد لشيلها — **دائماً لسنة دراسية واحدة محدّدة** (السنة التي يُعاد حسابها:
 * recalcEmployeeYear، تركيب المنقول، المحرّك calculateAndSave، احتساب البطاقة، إعادة فتح السنة). لا شفاء دوري ولا مسّ لسنة أخرى.
 *  - يُشال فقط الصفّ **غير المدفوع** (is_paid=0) وغير شهر التعويض، خارج «من شهر ← إلى شهر» بملفه؛ المدفوع لا يُمسّ أبداً.
 *  - سنة البرنامج الحالية وما بعدها: كل صفّ خارج الفترة. سنة سابقة: الصفّ الصفري فقط — إلا إذا $explicit (هو غيّر الفترة وهذه
 *    السنة معروضة أمامه ⇒ «بنفس السنة يتغيّر»).
 *  - السنة المقفولة لمدرسته لا تُمسّ. كل محي يُسجَّل بالتدقيق مع الصفوف كاملة (قابلة للاسترجاع).
 * يعيد عدد الصفوف المشالة (وأسماء أشهرها بـ$GLOBALS['msa_pay_period_pruned'][id] لرسالة الحفظ).
 */
function prunePaidPeriodRows(int $employeeId, string $schoolYear, bool $explicit = false): int {
    if ($employeeId <= 0 || !preg_match('/^\d{4}-\d{4}$/', $schoolYear)) return 0;
    $n = 0;
    try {
        $db = getDB();
        ensurePayPeriodColumns();
        $e = $db->query("SELECT id, school_id, payment_months_per_year, pay_from_month, pay_to_month FROM employees WHERE id = $employeeId AND is_deleted = 0")->fetch(PDO::FETCH_ASSOC);
        if (!$e) return 0;
        if (isSchoolYearLocked((int)$e['school_id'], $schoolYear)) return 0; // 🔒 سنة مقفولة
        $in = array_map(fn($my) => (int)$my[0], paidMonthsFor($e, 2000, 2001));
        if (!$in || count($in) >= 12) return 0; // الفترة كاملة (ت1 ← أيلول) — لا شهر خارجها
        $st = $db->prepare("SELECT * FROM monthly_salaries WHERE employee_id = ? AND school_year = ? AND COALESCE(is_paid, 0) = 0 AND COALESCE(is_indemnity_month, 0) = 0
                AND month NOT IN (" . implode(',', $in) . ") ORDER BY year, month");
        $st->execute([$employeeId, $schoolYear]);
        $past = !$explicit && strcmp($schoolYear, (string)currentSchoolYear()) < 0;
        $ids = []; $gone = []; $labels = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $zero = (int)$r['net_salary_lbp'] === 0 && (int)$r['total_due_lbp'] === 0 && (int)$r['base_plus_echelon_lbp'] === 0
                 && ((int)$r['extra_lbp'] + (int)$r['prime_fixe_lbp'] + (int)$r['aide_complementaire_lbp']) === 0;
            if ($past && !$zero) continue; // سنة سابقة بلا فعل صريح: الصفري فقط
            $ids[] = (int)$r['id'];
            $gone[] = array_filter($r, fn($v) => $v !== null && $v !== '' && $v !== '0' && $v !== '0.00');
            $labels[] = monthName((int)$r['month'], 'ar') . ' ' . (int)$r['year'];
        }
        if (!$ids) return 0;
        $n = (int)$db->exec("DELETE FROM monthly_salaries WHERE id IN (" . implode(',', $ids) . ") AND COALESCE(is_paid, 0) = 0");
        if ($n > 0) {
            $GLOBALS['msa_pay_period_pruned'][$employeeId] = array_merge($GLOBALS['msa_pay_period_pruned'][$employeeId] ?? [], $labels);
            try { logAudit('prune_paid_period', 'monthly_salaries', $employeeId, $gone, ['sy' => $schoolYear, 'period' => paidPeriodLabel($e), 'deleted' => $n, 'months' => $labels]); } catch (Throwable $t) {}
        }
    } catch (Throwable $t) { /* لا نُعطّل الحفظ/الصفحة */ }
    return $n;
}

function ensureLeftDateAllColumn(): void {
    ensurePayPeriodColumns(); // 📆 يركّب أعمدة الفترة المدفوعة معه (كل صفحة تمرّ من هنا)
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        $db = getDB();
        msaFinNumbers20261207($db);   // 📥 أرقام المالية المقروءة من المنصّة (مرّة واحدة)
        $fresh = false;
        if (!msaHasCol($db, 'employees', 'left_date_all')) {
            $db->exec("ALTER TABLE employees ADD COLUMN left_date_all DATE NULL COMMENT 'ترك من الكل (نهائي) — وحده يُخرج الاسم والرواتب' AFTER left_date_eoc");
            $fresh = true;
        }
        if ($fresh || getSetting('left_date_all_migrated_20260918', '') === '') {
            $trio = "LEAST(COALESCE(" . validDateSql('left_date_cnss') . ",'9999-12-31'),COALESCE(" . validDateSql('left_date_finance') . ",'9999-12-31'),COALESCE(" . validDateSql('left_date_eoc') . ",'9999-12-31'))";
            $n = (int)$db->exec("UPDATE employees SET left_date_all = NULLIF($trio, '9999-12-31') WHERE (left_date_all IS NULL OR left_date_all = '0000-00-00') AND $trio < '9999-12-31'");
            setSetting('left_date_all_migrated_20260918', 'done ' . date('Y-m-d H:i') . ' rows=' . $n);
        }
        // 🎁 (2026-10-19 «بشهر التعويض لازم يكون عندي خيار الأجر الإضافي والمكافأة والمساعدة… تلقائياً إذا حطيت شهر التعويض لازم تحطهن»):
        //    مرّة واحدة: كل من عنده شهر التعويض يصير شهره يشمل الأجر الإضافي والمكافأة والمساعدة (الخياران مشغَّلان)؛
        //    بعدها يطفئ ما لا يريده من ملف الأستاذ. شهر التعويض يبقى دائماً بلا محسومات ولا نقل (annual_slip_data).
        if (msaHasCol($db, 'employees', 'm13_include_extra') && getSetting('m13_options_default_on_20261019', '') === '') {
            $n13 = (int)$db->exec("UPDATE employees SET m13_include_extra = 1, m13_include_aide = 1 WHERE has_13th_month = 1 AND is_deleted = 0 AND (m13_include_extra = 0 OR m13_include_aide = 0)");
            setSetting('m13_options_default_on_20261019', 'done ' . date('Y-m-d H:i') . ' rows=' . $n13);
        }
    } catch (Throwable $e) { /* لا تكسر الصفحة */ }
}
/** تعبير SQL لتاريخ «الترك من الكل» (9999-12-31 = لم يترك) — المصدر الواحد لقاعدة التارك بكل البرنامج */
/**
 * 🔴 تاريخ وهمي (0000-00-00 / 0001-01-01…) = لا تاريخ (2026-09-19): كرستيان عون (1438، النجاة) كان عنده ترك صندوق «0001-01-01»
 * فنسخته تعبئة «الكل» ثم اعتبره التقليم تاركاً منذ الأزل ومحا 43 شهراً من رواتبه أونلاين (منها 33 مدفوعاً). كل تعبير ترك يمرّ من هنا.
 */
/**
 * 🩹 شفاء ذاتي مرّة واحدة (2026-09-19): تواريخ الترك الوهمية (< 1900) تُصفَّر بكل الأعمدة الأربعة (تُسجَّل بتقرير المخالفات «صُحِّح تلقائياً»)،
 * واسترجاع رواتب كرستيان عون (1438، النجاة) الـ43 شهراً + بندَي النقل من نسخة الأونلاين 2026-09-18 14:31 (tools/data/rows_1438_20260919.json)
 * — إدراج الناقص فقط (لا يلمس الموجود). «ترك من الكل» عنده يصير فارغاً؛ الضمان والمالية يبقيان موقوفين من 2026-06-30 — قراره إن كان تركاً نهائياً.
 */
function healBogusLeftDates20260919(): void {
    try {
        if (getSetting('heal_bogus_left_dates_20260919', '') !== '') return;
        $db = getDB();
        ensureLeftDateAllColumn();
        $fixed = [];
        $cols = ['left_date_all', 'left_date_cnss', 'left_date_finance', 'left_date_eoc'];
        $where = implode(' OR ', array_map(fn($c) => "($c IS NOT NULL AND $c < '1900-01-01')", $cols));
        foreach ($db->query("SELECT id, first_name_ar, last_name_ar, first_name_fr, last_name_fr, school_id, " . implode(',', $cols) . " FROM employees WHERE $where") as $e) {
            $bad = []; foreach ($cols as $c) if ($e[$c] !== null && (string)$e[$c] < '1900-01-01') $bad[] = $c . '=' . $e[$c];
            $fixed[] = (int)$e['id'];
            $nm = trim(($e['first_name_ar'] ?: $e['first_name_fr']) . ' ' . ($e['last_name_ar'] ?: $e['last_name_fr']));
            if (function_exists('complianceLogAuto')) complianceLogAuto($db, 'left_impossible', (int)$e['id'], currentSchoolYear(), $nm,
                'تاريخ ترك وهمي (' . implode(' · ', $bad) . ') — كان يُعتبر تاركاً منذ الأزل فتُمحى رواتبه', 'تصفير التاريخ الوهمي (لا تاريخ)', 'صُفِّر تلقائياً 2026-09-19');
        }
        $n = 0;
        foreach ($cols as $c) $n += (int)$db->exec("UPDATE employees SET $c = NULL WHERE $c IS NOT NULL AND $c < '1900-01-01'");
        // استرجاع كرستيان عون
        $rest = ['rows' => 0, 'bonuses' => 0];
        $f = __DIR__ . '/../tools/data/rows_1438_20260919.json';
        $emp = $db->query("SELECT id, last_name_ar, is_deleted FROM employees WHERE id = 1438")->fetch(PDO::FETCH_ASSOC);
        if ($emp && !(int)$emp['is_deleted'] && (string)$emp['last_name_ar'] === 'عون' && is_file($f)) {
            $j = json_decode((string)file_get_contents($f), true) ?: [];
            $msCols = array_column($db->query("SHOW COLUMNS FROM monthly_salaries")->fetchAll(PDO::FETCH_ASSOC), 'Field');
            $has = $db->prepare("SELECT id FROM monthly_salaries WHERE employee_id = 1438 AND year = ? AND month = ?");
            foreach ($j['monthly_salaries'] ?? [] as $r) {
                $has->execute([(int)$r['year'], (int)$r['month']]); if ($has->fetchColumn()) continue;
                unset($r['id']); $r = array_intersect_key($r, array_flip($msCols));
                $db->prepare("INSERT INTO monthly_salaries (" . implode(',', array_keys($r)) . ") VALUES (" . implode(',', array_fill(0, count($r), '?')) . ")")->execute(array_values($r));
                $rest['rows']++;
            }
            $bCols = array_column($db->query("SHOW COLUMNS FROM employee_bonuses")->fetchAll(PDO::FETCH_ASSOC), 'Field');
            $hasB = $db->prepare("SELECT id FROM employee_bonuses WHERE employee_id = 1438 AND bonus_type = ? AND school_year = ? AND period_number = ?");
            foreach ($j['employee_bonuses'] ?? [] as $b) {
                $hasB->execute([(string)$b['bonus_type'], (string)$b['school_year'], (int)$b['period_number']]); if ($hasB->fetchColumn()) continue;
                unset($b['id']); $b = array_intersect_key($b, array_flip($bCols));
                $db->prepare("INSERT INTO employee_bonuses (" . implode(',', array_keys($b)) . ") VALUES (" . implode(',', array_fill(0, count($b), '?')) . ")")->execute(array_values($b));
                $rest['bonuses']++;
            }
            if ($rest['rows'] || $rest['bonuses']) {
                if (function_exists('complianceLogAuto')) complianceLogAuto($db, 'left_impossible', 1438, '2025-2026', 'كرستيان عون',
                    'مُحيت رواتبه (43 شهراً منها 33 مدفوعاً) وبندا النقل بسبب تاريخ الترك الوهمي 0001-01-01', 'استرجاعها من نسخة الأونلاين 2026-09-18',
                    'استُرجع ' . $rest['rows'] . ' شهراً و' . $rest['bonuses'] . ' بند نقل — «ترك من الكل» فارغ؛ الضمان والمالية موقوفان من 2026-06-30 بقراره');
            }
        }
        setSetting('heal_bogus_left_dates_20260919', 'done ' . date('Y-m-d H:i') . ' dates=' . $n . ' rows=' . $rest['rows'] . ' bon=' . $rest['bonuses']);
        if ($n || $rest['rows'] || $rest['bonuses']) logAudit('heal_bogus_left_dates', 'employees', 0, null, ['ids' => $fixed, 'dates' => $n, 'restored' => $rest]);
    } catch (Throwable $e) {}
}

function validDateSql(string $expr): string {
    return "CASE WHEN $expr IS NULL OR $expr < '1900-01-01' THEN NULL ELSE $expr END";
}
function leftDateSql(string $prefix = ''): string {
    ensureLeftDateAllColumn();
    return "COALESCE(" . validDateSql("{$prefix}left_date_all") . ",'9999-12-31')";
}
/** أعمدة تواريخ الترك الأربعة مع تسمياتها (للفحوص والتقارير) */
function leftDateColumns(): array {
    return ['left_date_all' => 'الكل', 'left_date_cnss' => 'الضمان', 'left_date_finance' => 'المالية', 'left_date_eoc' => 'الصندوق'];
}
/** تعبير SQL لتاريخ ترك جهة معيّنة (cnss | finance | eoc) = الأبكر بين تاريخ الجهة وتاريخ الكل */
function leftDateSqlFor(string $kind, string $prefix = ''): string {
    $col = ['cnss' => 'left_date_cnss', 'finance' => 'left_date_finance', 'eoc' => 'left_date_eoc'][$kind] ?? null;
    if ($col === null) return leftDateSql($prefix);
    return "LEAST(COALESCE(" . validDateSql("{$prefix}{$col}") . ",'9999-12-31'), " . leftDateSql($prefix) . ")";
}
/** PHP: تاريخ «الترك من الكل» لصفّ موظف (null = لم يترك) */
function leftDateOf(array $emp): ?string {
    $v = (string)($emp['left_date_all'] ?? '');
    return ($v !== '' && $v >= '1900-01-01') ? substr($v, 0, 10) : null; // وهمي (< 1900) = لا تاريخ
}
/** PHP: تاريخ ترك جهة معيّنة (cnss | finance | eoc) = الأبكر بين تاريخ الجهة وتاريخ الكل (null = لم يتركها) */
function leftDateOfFor(array $emp, string $kind): ?string {
    $col = ['cnss' => 'left_date_cnss', 'finance' => 'left_date_finance', 'eoc' => 'left_date_eoc'][$kind] ?? null;
    $ds = [leftDateOf($emp)];
    if ($col !== null) { $v = (string)($emp[$col] ?? ''); $ds[] = ($v !== '' && $v >= '1900-01-01') ? substr($v, 0, 10) : null; }
    $ds = array_filter($ds);
    return $ds ? min($ds) : null;
}
/** هل شهر الراتب (year,month) ما زال خاضعاً لجهة معيّنة؟ شهر الترك نفسه يبقى خاضعاً، ويتوقّف من الشهر التالي */
/**
 * ⚖️ صفة الأستاذ ببيانات صندوق التعويضات لسنة مدرسية: 'staff' (صفحة الملاك) أو 'contract' (صفحة المتعاقدين) — المصدر الوحيد.
 * (2026-11-27، المدير: «إذا أستاذ طلع 64 ببطّل اسمو يبيّن بصفحة ملاك الصندوق، ببيّن بصفحة المتعاقدين لو بيعلّم 30 ساعة،
 *  لأنّ أيّ أستاذ بيكون اسمو بصفحة صندوق التعويضات إجباري بدّك تدفع عنّو».)
 * (2026-11-27 أيضاً: «إذا أستاذ طلع على 64 ببحر السنة بدّو يصير متعاقد وبينقل اسمو إلى بيان المتعاقدين».)
 * ⇒ ملاك بلغ 64 = متعاقد عند الصندوق من شهر بلوغه: للسنة الجارية يُنظر لشهر اليوم، لسنة ماضية لآخر شهرها (أيلول)، لسنة قادمة لأوّلها (تشرين الأوّل).
 * ملفّه وراتبه بالبرنامج لا يتغيّران لحالهما («المتعاقد نحنا منحدّدو»). $asOf (Y-m-d) للفحص فقط.
 */
/** 🔁 صفة الموظف بسنة دراسية معيّنة (المصدر الواحد): مَن كان ملاكاً وصار متعاقداً من سنة (contract_from_sy) يبقى «ملاك» بسنواته قبلها. */
function empTypeInYear(array $emp, string $schoolYear): string {
    $t = (string)($emp['employee_type'] ?? ''); $c = (string)($emp['contract_from_sy'] ?? '');
    return ($t !== 'enseignant_titulaire' && $c !== '' && preg_match('/^\d{4}-\d{4}$/', $schoolYear) && strcmp($schoolYear, $c) < 0) ? 'enseignant_titulaire' : $t;
}
/** 🔁 صفحة تعرض سنة معيّنة تعلن سنتها هنا مرّة واحدة: كل استعلاماتها (فلتر/ترتيب/عنوان الفئة) وكل صفوف الموظفين المجلوبة تصير بصفة تلك السنة. */
function msaTypeYear(?string $sy): void {
    if (!is_string($sy) || !preg_match('/^\d{4}-\d{4}$/', $sy)) return;
    $db = getDB(); if (!msaHasCol($db, 'employees', 'contract_from_sy')) return;
    $GLOBALS['MSA_TYPE_SY'] = $sy;
    try { $db->setAttribute(PDO::ATTR_STATEMENT_CLASS, ['MsaTypeStatement']); } catch (Throwable $t) {}
}
/** صفّ موظف مجلوب (فيه employee_type + contract_from_sy) ⇒ صفته بسنة الصفحة المعلَنة */
function msaTypeRowFix($r) {
    if (is_array($r) && isset($GLOBALS['MSA_TYPE_SY'], $r['employee_type'], $r['contract_from_sy'])) $r['employee_type'] = empTypeInYear($r, $GLOBALS['MSA_TYPE_SY']);
    return $r;
}
/** تعبير SQL لصفة الموظف: بسنة الصفحة المعلَنة (msaTypeYear)، أو بسنة الصفّ ($syExpr مثل 'ms.school_year')، وإلا العمود كما هو. */
function empTypeAtSql(string $alias = 'e.', ?string $syExpr = null): string {
    $col = $alias . 'employee_type';
    if ($syExpr === null) { if (empty($GLOBALS['MSA_TYPE_SY'])) return $col; $syExpr = getDB()->quote($GLOBALS['MSA_TYPE_SY']); }
    elseif (!msaHasCol(getDB(), 'employees', 'contract_from_sy')) return $col;
    return "IF($col <> 'enseignant_titulaire' AND COALESCE({$alias}contract_from_sy,'') > $syExpr, 'enseignant_titulaire', $col)";
}
class MsaTypeStatement extends PDOStatement {
    protected function __construct() {}
    #[\ReturnTypeWillChange] public function fetch($mode = null, $cursorOrientation = PDO::FETCH_ORI_NEXT, $cursorOffset = 0) { return msaTypeRowFix($mode === null ? parent::fetch() : parent::fetch($mode, $cursorOrientation, $cursorOffset)); }
    #[\ReturnTypeWillChange] public function fetchAll($mode = null, ...$args) { $a = $mode === null ? parent::fetchAll() : parent::fetchAll($mode, ...$args); if (!empty($GLOBALS['MSA_TYPE_SY'])) foreach ($a as $k => $r) if (is_array($r) && isset($r['employee_type'], $r['contract_from_sy'])) $a[$k] = msaTypeRowFix($r); return $a; }
    public function getIterator(): Iterator { while (($r = $this->fetch()) !== false) yield $r; }
}
/** هل هذه السنة قبل تحوّله من ملاك إلى متعاقد؟ (رواتبها مدفوعة كملاك ⇒ لا يُعاد حسابها بمحرّك المتعاقد) */
function empYearBeforeContract(array $emp, string $schoolYear): bool {
    return ($emp['employee_type'] ?? '') !== 'enseignant_titulaire' && empTypeInYear($emp, $schoolYear) === 'enseignant_titulaire';
}
function empFundKind(array $emp, string $schoolYear, ?string $asOf = null): string {
    if (empTypeInYear($emp, $schoolYear) !== 'enseignant_titulaire') return 'contract';
    $emp['employee_type'] = 'enseignant_titulaire';   // سنة كان فيها ملاكاً
    [$y1] = schoolYearToYears($schoolYear); $y1 = (int)$y1;
    $deb = sprintf('%04d-10', $y1); $fin = sprintf('%04d-09', $y1 + 1); $auj = substr($asOf ?? date('Y-m-d'), 0, 7);
    $ref = $auj < $deb ? $deb : ($auj > $fin ? $fin : $auj);
    if (titulaireExemptEoc64($emp, (int)substr($ref, 5, 2), (int)substr($ref, 0, 4))) return 'contract';
    // ⚖️ 27/11/2026 (تدقيق: 11 أستاذاً دخلوا الملاك 1/10/2026 كانوا يظهرون «ملاك» ببيانات السنة السابقة): الحقيقة = الرواتب المخزَّنة —
    //    له رواتب بتلك السنة ولم يُحسَم عنه للصندوق بأيّ شهر منها (لا منه ولا من المدرسة) ⇒ لم يكن من ملاك الصندوق تلك السنة ⇒ متعاقد.
    //    (تاريخ دخول الملاك المسجَّل تقريبي عند 206 أساتذة فلا يُعتمَد.)
    return (!empty($emp['id']) && empFundPaidInYear((int)$emp['id'], $schoolYear) === false) ? 'contract' : 'staff';
}
/** هل حُسم عنه لصندوق التعويضات (منه أو من المدرسة أو درجة/نصف) بأيّ شهر من السنة؟ true/false، أو null إن لا رواتب له بتلك السنة (لا حكم). كاش لكل سنة. */
function empFundPaidInYear(int $empId, string $schoolYear): ?bool {
    static $c = [];
    if (!isset($c[$schoolYear])) { $c[$schoolYear] = []; try { $st = getDB()->prepare("SELECT employee_id, SUM(caisse_amount_lbp + school_eoc_6_lbp + eoc_grade_lbp) s FROM monthly_salaries WHERE school_year = ? AND base_plus_echelon_lbp > 0 GROUP BY employee_id"); $st->execute([$schoolYear]); foreach ($st->fetchAll() as $r) $c[$schoolYear][(int)$r['employee_id']] = (float)$r['s'] > 0; } catch (Throwable $e) {} }
    return $c[$schoolYear][$empId] ?? null;
}
/** هل حُسم عنه للصندوق بأيّ شهر من أشهر معيّنة ([[سنة،شهر]،…])؟ true/false، أو null إن لم تُحسَب رواتب كل تلك الأشهر بعد. */
function empFundPaidInMonths(int $empId, array $months): ?bool {
    if (!$months) return null; $w = []; foreach ($months as $ym) $w[] = '(year = ' . (int)$ym[0] . ' AND month = ' . (int)$ym[1] . ')';
    try { $r = getDB()->query("SELECT COUNT(*) n, COALESCE(SUM(caisse_amount_lbp + school_eoc_6_lbp + eoc_grade_lbp), 0) s FROM monthly_salaries WHERE employee_id = $empId AND base_plus_echelon_lbp > 0 AND (" . implode(' OR ', $w) . ")")->fetch(); } catch (Throwable $e) { return null; }
    if ((int)$r['n'] < count($months)) return null;
    return (float)$r['s'] > 0;
}

function monthSubjectTo(array $emp, string $kind, int $year, int $month): bool {
    // ⚖️ (2026-11-26 «بس تصلّح شغلة بالأساس، لحالها تتصلّح بكل البرنامج وبكل التقارير»): سنّ الـ64 جزء من المصدر الواحد — أيّ شاشة/تقرير/تصريح يسأل «خاضع للصندوق؟» يمرّ من هنا.
    if ($kind === 'eoc' && function_exists('titulaireExemptEoc64') && titulaireExemptEoc64($emp, $month, $year)) return false;   // ⚖️ ملاك بلغ 64
    $ld = leftDateOfFor($emp, $kind);
    if ($ld === null) return true;
    return sprintf('%04d-%02d-01', $year, $month) <= $ld;
}

/**
 * ⚖️ راتب الموظف الإداري حسب قانون العمل (2026-09-18 «إذا موظف لازم يخضع راتبه لقانون العمل وأنا إذا بدي غيّرو بغيّرو»):
 * عمود salary_labor_law (1 = أساس راتبه = الحد الأدنى للأجور الساري بتاريخ الشهر من «النِّسَب حسب التاريخ»، يتغيّر
 * تلقائياً مع القانون). 0 = راتب محدّد بيده (ليرة/دولار) كما كان. يتركّب ذاتياً. الموظفون القدامى لا يتغيّرون (0).
 */
/** 🧹 (2026-09-23 أحمد بصبوص) عمود ذاتي: المستخدم صفّر الأساس بيده من الملف المالي ⇒ المحرّك سيّده (لا «منقول») */
function ensureBaseClearedColumn(): void {
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        $db = getDB();
        if (!msaHasCol($db, 'employees', 'base_cleared_by_user')) {
            $db->exec("ALTER TABLE employees ADD COLUMN base_cleared_by_user TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'صفّر المستخدم الأساس بيده من الملف المالي (2026-09-23) ⇒ يُحسب بأساس 0 لا يُعامَل كمنقول' AFTER contract_salary_lbp");
        }
    } catch (Throwable $e) { /* لا تكسر الصفحة */ }
}
function ensureSalaryLaborLawColumn(): void {
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        $db = getDB();
        if (!msaHasCol($db, 'employees', 'salary_labor_law')) {
            $db->exec("ALTER TABLE employees ADD COLUMN salary_labor_law TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'موظف إداري: الأساس = الحد الأدنى للأجور الساري (قانون العمل)' AFTER contract_salary_lbp");
        }
    } catch (Throwable $e) { /* لا تكسر الصفحة */ }
}
/** 💵📅 (2026-09-21) تركيب ذاتي: عمود «أساس الدولار يسري من السنة الدراسية» — قبلها يُعتمد الراتب المتفق عليه بالليرة (contract_salary_lbp).
 *  السبب: متعاقدو عبرا صاروا بأساس دولار من 2026-2027، وأي إعادة حساب لـ2025-2026 (كشفهم القديم المدقَّق) كانت تخرّبها بالأساس الجديد. */
function ensureUsdBaseFromSyColumn(): void {
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        $db = getDB();
        if (!msaHasCol($db, 'employees', 'usd_base_from_sy')) {
            $db->exec("ALTER TABLE employees ADD COLUMN usd_base_from_sy VARCHAR(9) NULL DEFAULT NULL COMMENT 'أساس الدولار يسري من السنة الدراسية (قبلها: الراتب بالليرة)' AFTER base_salary_usd");
        }
    } catch (Throwable $e) { /* لا تكسر الصفحة */ }
}
/** 📅🔴 (2026-12-25 «لازم يكون دايما بداية للتاريخ») تركيب ذاتي: عمود base_steps — تاريخ كل تغيير بأساس المتعاقد/الموظف.
 *  JSON: [{"from":"2026-10","mode":"direct_lbp","lbp":1000000,"usd":0,"labor":0}, …] = القيم التي كانت سارية **قبل** شهر from.
 *  السبب: أساس أستاذ بالنجاة تغيّر بالملفّ (قصده من ت1 2026) وإعادة الحساب طبّقته على سنة مضت. ما مرّ يبقى. */
function ensureBaseStepsColumn(): void {
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        $db = getDB();
        if (!msaHasCol($db, 'employees', 'base_steps')) {
            $db->exec("ALTER TABLE employees ADD COLUMN base_steps TEXT NULL DEFAULT NULL COMMENT 'تغييرات الأساس المؤرَّخة: القيم السارية قبل كل شهر from (JSON)'");
        }
    } catch (Throwable $e) { /* لا تكسر الصفحة */ }
}
/** لائحة تغييرات الأساس مرتّبة بالشهر (from تصاعدياً) */
function empBaseSteps($emp): array {
    $a = json_decode((string)(is_array($emp) ? ($emp['base_steps'] ?? '') : $emp), true);
    if (!is_array($a)) return [];
    $a = array_values(array_filter($a, fn($s) => is_array($s) && preg_match('/^\d{4}-\d{2}$/', (string)($s['from'] ?? ''))));
    usort($a, fn($x, $y) => strcmp($x['from'], $y['from']));
    return $a;
}
/** الموظف كما كان أساسه بهذا الشهر (المصدر الواحد): شهر قبل تغيير مؤرَّخ ⇒ قيم الأساس السابقة لذلك التغيير. */
function empBaseAtMonth(array $emp, int $month, int $year): array {
    $steps = empBaseSteps($emp); if (!$steps) return $emp;
    $ym = sprintf('%04d-%02d', $year, $month);
    foreach ($steps as $s) {            // أوّل تغيير بعد هذا الشهر ⇒ قيمه السابقة هي السارية
        if ($s['from'] > $ym) {
            $emp['salary_input_mode']   = (string)($s['mode'] ?? 'direct_lbp');
            $emp['contract_salary_lbp'] = (float)($s['lbp'] ?? 0);
            $emp['base_salary_usd']     = (float)($s['usd'] ?? 0);
            $emp['salary_labor_law']    = (int)($s['labor'] ?? 0);
            break;
        }
    }
    return $emp;
}
/** بصمة الأساس الفعلي (لمعرفة إن تغيّر): قانون العمل / دولار / ليرة */
function empBaseSig(array $e): string {
    if (($e['employee_type'] ?? '') === 'employe' && !empty($e['salary_labor_law'])) return 'labor';
    if (($e['salary_input_mode'] ?? '') === 'direct_usd') return 'usd:' . round((float)($e['base_salary_usd'] ?? 0), 2);
    return 'lbp:' . (int)round((float)($e['contract_salary_lbp'] ?? 0));
}
/** هل هذا تغيير أساس يحتاج تاريخ بداية؟ (متعاقد/موظف، كان له أساس، وصار غيره) */
function empBaseChangeNeedsDate(array $old, array $new): bool {
    if (($old['employee_type'] ?? '') === 'enseignant_titulaire' || ($new['employee_type'] ?? '') === 'enseignant_titulaire') return false;
    $o = empBaseSig($old); if ($o === 'lbp:0' || $o === 'usd:0') return false;   // بلا أساس سابق = إدخال أوّل
    return $o !== empBaseSig($new);
}
/** يسجّل تغيير الأساس «ابتداءً من شهر»: الأشهر قبله تبقى على ما كان سارياً فيها. $old = صفّ الموظف قبل الحفظ. يعيد true إن سُجّل. */
function empBaseRecordChange(PDO $db, int $id, array $old, string $fromYm): bool {
    if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $fromYm)) return false;
    ensureBaseStepsColumn();
    [$y, $m] = array_map('intval', explode('-', $fromYm));
    $pm = $m - 1; $py = $y; if ($pm < 1) { $pm = 12; $py--; }
    $was = empBaseAtMonth($old, $pm, $py);                       // ما كان سارياً بالشهر السابق للتغيير
    $steps = array_values(array_filter(empBaseSteps($old), fn($s) => $s['from'] < $fromYm));   // تغيير لاحق مسجَّل يُستبدَل بهذا
    $steps[] = ['from' => $fromYm, 'mode' => (string)($was['salary_input_mode'] ?? 'direct_lbp'), 'lbp' => (int)round((float)($was['contract_salary_lbp'] ?? 0)),
                'usd' => round((float)($was['base_salary_usd'] ?? 0), 2), 'labor' => (int)(($was['employee_type'] ?? '') === 'employe' && !empty($was['salary_labor_law']))];
    $db->prepare("UPDATE employees SET base_steps = ? WHERE id = ?")->execute([json_encode($steps, JSON_UNESCAPED_UNICODE), $id]);
    try { logAudit('base_change_from', 'employees', $id, ['base' => empBaseSig($was)], ['from' => $fromYm]); } catch (Throwable $e) {}
    return true;
}
/** نصّ قيمة تغيير مسجَّل (للعرض بالملفّ) */
function empBaseStepLabel(array $s): string {
    if (!empty($s['labor'])) return 'قانون العمل / SMIG';
    if (($s['mode'] ?? '') === 'direct_usd') return '$' . rtrim(rtrim(number_format((float)($s['usd'] ?? 0), 2, '.', ''), '0'), '.');
    return number_format((float)($s['lbp'] ?? 0), 0, ',', ' ') . ' ل.ل';
}
/** هل أساس الدولار (direct_usd) ساري على هذا الشهر؟ فارغ = كل السنوات؛ وإلا من تلك السنة الدراسية فصاعداً. */
function usdBaseAppliesForMonth(array $emp, int $month, int $year): bool {
    if (($emp['salary_input_mode'] ?? '') !== 'direct_usd') return false;
    $from = trim((string)($emp['usd_base_from_sy'] ?? ''));
    if ($from === '' || !preg_match('/^\d{4}-\d{4}$/', $from)) return true;
    return schoolYearOfMonth($year, $month) >= $from;
}
/** هل هذا الموظف على «قانون العمل» (أساسه الحد الأدنى الساري)؟ — للموظف الإداري فقط */
function isLaborLawSalary(array $emp): bool {
    return (($emp['employee_type'] ?? '') === 'employe') && !empty($emp['salary_labor_law']);
}
/** الحد الأدنى للأجور الساري بتاريخ الشهر (ل.ل، بلا فراطات) */
function laborLawMinWage(?int $month = null, ?int $year = null): int {
    return (int)floor(getRateAsOf('minimum_wage_lbp', $month, $year, 0));
}
/**
 * 👨‍👩‍👧 التعويض العائلي مؤرَّخ «من شهر ← إلى شهر» (2026-09-20 — طانيوس طنوس/عبرا: «حطّيت تعويضاً عائلياً وما بيّن ببطاقته
 * السنوية» ⇒ «لازم نحطّ تاريخ للتعويض العائلي من ← إلى وبيضلّ ياخد»). القانون بلسانه (نفس اليوم):
 *  - التعويض العائلي (يُدفَع) ≠ التنزيل العائلي (إعفاء ضريبي). التعويض **لا يُقسَّم** بين الزوجين إذا الزوج يعمل
 *    (الذي يُقسَّم هو تنزيل الأولاد بالضريبة) — يبطل تنصيف 2026-08-06.
 *  - المصدر حسب الفئة: الملاك من المدرسة (إن أعطاه) · **المتعاقد لا يستحقّ شيئاً** (قانون المعلمين) · موظف قانون العمل من الضمان.
 * العمودان يتركّبان ذاتياً؛ from فارغ = من الأزل (السلوك القديم)، to فارغ = مستمرّ. المقارنة بالشهر (اليوم دائماً 01).
 * 👫 (2026-09-20 مساءً «تاريخ الزوجة لحال وتاريخ الأولاد لحال»): مدّتان مستقلّتان — family_allowance_spouse_from/to
 * وfamily_allowance_children_from/to؛ العمودان القديمان (family_allowance_from/to) يُنسخان مرّة إلى المدّتين ثم يبقيان بلا استعمال.
 */
function ensureFamilyAllowanceDateColumns(): void {
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        $db = getDB();
        if (!msaHasCol($db, 'employees', 'family_allowance_from')) {
            $db->exec("ALTER TABLE employees ADD COLUMN family_allowance_from DATE NULL DEFAULT NULL COMMENT 'التعويض العائلي: من شهر (أول الشهر)' AFTER family_allowance_children_lbp");
        }
        if (!msaHasCol($db, 'employees', 'family_allowance_to')) {
            $db->exec("ALTER TABLE employees ADD COLUMN family_allowance_to DATE NULL DEFAULT NULL COMMENT 'التعويض العائلي: إلى شهر (فارغ = مستمرّ)' AFTER family_allowance_from");
        }
        // 🧒× (10/12/2026 «بدي حط قديش الولد بيطلعلو وبضرب بعدد الولاد»): مبلغ الولد الواحد — المجموع (family_allowance_children_lbp) = هذا × عدد الأولاد، يُحسب عند الحفظ
        // 🧒 18/12/2026 («بسطر التغيير بحط مبلغ الولد الواحد والبرنامج بيضرب»): ما كتبه المدير للولد الواحد بسطر تغيير يدوي (المبلغ المخزَّن = هذا × عدد الأولاد يوم الحفظ)
        try { if (!msaHasCol($db, 'family_allowance_changes', 'unit_lbp')) $db->exec("ALTER TABLE family_allowance_changes ADD COLUMN unit_lbp BIGINT NULL DEFAULT NULL COMMENT 'سطر يدوي: للولد الواحد كما كُتب'"); } catch (Throwable $t) {}
        if (!msaHasCol($db, 'employees', 'family_allowance_per_child_lbp')) $db->exec("ALTER TABLE employees ADD COLUMN family_allowance_per_child_lbp INT NULL DEFAULT NULL COMMENT 'تعويض الولد الواحد'");
        // 👫 مدّتان مستقلّتان (الزوجة / الأولاد) — تتركّبان ذاتياً وتُعبَّآن مرّة من المدّة القديمة المشتركة
        $fresh = false;
        foreach (['family_allowance_spouse_from' => 'تعويض الزوجة: من شهر', 'family_allowance_spouse_to' => 'تعويض الزوجة: إلى شهر',
                  'family_allowance_children_from' => 'تعويض الأولاد: من شهر', 'family_allowance_children_to' => 'تعويض الأولاد: إلى شهر'] as $col => $cmt) {
            if (!msaHasCol($db, 'employees', $col)) {
                $db->exec("ALTER TABLE employees ADD COLUMN $col DATE NULL DEFAULT NULL COMMENT '$cmt' AFTER family_allowance_to");
                $fresh = true;
            }
        }
        if ($fresh) {
            $db->exec("UPDATE employees SET family_allowance_spouse_from = family_allowance_from, family_allowance_spouse_to = family_allowance_to,
                       family_allowance_children_from = family_allowance_from, family_allowance_children_to = family_allowance_to
                       WHERE family_allowance_from IS NOT NULL AND family_allowance_spouse_from IS NULL AND family_allowance_children_from IS NULL");
        }
        // ⚖️📅 (2026-12-12) قرارات التعويض العائلي «ابتداءً من تاريخ» + علامة المتعاقد المشمول بقرار — يتركّبان ذاتياً
        if (!msaHasCol($db, 'employees', 'family_allowance_force')) $db->exec("ALTER TABLE employees ADD COLUMN family_allowance_force TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'متعاقد مشمول بقرار تعويض عائلي'");
        $db->exec("CREATE TABLE IF NOT EXISTS family_allowance_decisions (
            id INT AUTO_INCREMENT PRIMARY KEY,
            from_month DATE NOT NULL COMMENT 'أوّل الشهر الذي يسري منه القرار',
            child_lbp BIGINT NULL COMMENT 'تعويض الولد الواحد (NULL = لم يُمسّ)',
            spouse_lbp BIGINT NULL COMMENT 'تعويض الزوجة (NULL = لم يُمسّ)',
            cats VARCHAR(120) NOT NULL DEFAULT '',
            scope_label VARCHAR(255) NULL,
            applied_json LONGTEXT NULL COMMENT 'ما كُتب عند كل موظف وما كان قبله (للتراجع)',
            n_emps INT NOT NULL DEFAULT 0,
            created_by VARCHAR(100) NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            undone_at DATETIME NULL,
            undone_by VARCHAR(100) NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        if (!msaHasCol($db, 'family_allowance_decisions', 'apply_from')) $db->exec("ALTER TABLE family_allowance_decisions ADD COLUMN apply_from DATE NULL COMMENT 'تاريخ التطبيق (أوّل الشهر) — قبل from_month = مفعول رجعي', ADD COLUMN issued_on DATE NULL COMMENT 'تاريخ الصدور'");
        // 📅 (2026-12-15 «دايما حط يوم شهر سنة مش شهر لحالو») تاريخ التطبيق كما كُتب باليوم — للعرض؛ apply_from يبقى أوّل شهر دخول الحساب
        if (!msaHasCol($db, 'family_allowance_decisions', 'law_date')) $db->exec("ALTER TABLE family_allowance_decisions ADD COLUMN law_date DATE NULL COMMENT 'تاريخ التطبيق كما كُتب (يوم/شهر/سنة)'");
        // 📅💱 (2026-09-24 «أوقات خلال السنة بتتغيّر قيمة التعويض من شهر لشهر») جدول التغييرات الشهرية — يتركّب ذاتياً
        $db->exec("CREATE TABLE IF NOT EXISTS family_allowance_changes (
            id INT AUTO_INCREMENT PRIMARY KEY,
            employee_id INT NOT NULL,
            kind ENUM('spouse','children') NOT NULL DEFAULT 'children',
            from_month DATE NOT NULL COMMENT 'أوّل الشهر الذي يسري منه المبلغ الجديد',
            amount_lbp BIGINT NOT NULL DEFAULT 0 COMMENT 'المبلغ الجديد (0 = يوقف من هذا الشهر)',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            KEY idx_emp (employee_id, kind, from_month)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        // 👶 (2026-12-15 «اكيد هيدا قانون الا اذا جاب افادة انو بعدو عم يتعلم») سطر كتبه قانون: مبلغ الولد الواحد — المبلغ بكل شهر = هذا × عدد الأولاد المستحقّين بذاك الشهر
        if (!msaHasCol($db, 'family_allowance_changes', 'per_child_lbp')) $db->exec("ALTER TABLE family_allowance_changes ADD COLUMN per_child_lbp BIGINT NULL COMMENT 'سطر قانون: للولد الواحد × المستحقّين بالشهر (NULL = مبلغ ثابت)'");
    } catch (Throwable $e) { /* لا تكسر الصفحة */ }
}
/**
 * 📅💱 التغييرات الشهرية للتعويض العائلي (2026-09-24 «لازم التعويض يكون شهري: بختار أي شهر وبحطّ القيمة اللي بتتغيّر،
 * وإذا ما غيّرتها بأي شهر بتضلّ هي ذاتها خلال السنة حتى غيّرها بأي شهر»): لكل موظف لائحة [kind ⇒ [[مفتاح الشهر, المبلغ], ...] مرتّبة].
 * المبلغ بملفه هو البداية، وكل تغيير يسري من شهره حتى التغيير التالي (0 = يوقف). كاش ثابت لكل موظف (يُصفَّر بعد الحفظ).
 */
function familyAllowanceChanges(int $empId): array {
    static $cache = [];
    if ($empId <= 0) return ['spouse' => [], 'children' => []];
    if (!empty($GLOBALS['__fa_chg_reset'][$empId])) { unset($cache[$empId], $GLOBALS['__fa_chg_reset'][$empId]); }
    if (isset($cache[$empId])) return $cache[$empId];
    $out = ['spouse' => [], 'children' => []]; $pcL = []; $unL = [];
    try {
        ensureFamilyAllowanceDateColumns();
        // 🚀 (2026-10-03): على صفحات العرض (GET) تُحمَّل تغييرات كل الموظفين مرّة واحدة — كان استعلاماً لكل موظف (329 بصفحة التعويضات العائلية)
        static $bulk = null;
        if ($bulk === null && function_exists('msaLookupOn') && msaLookupOn()) {
            $bulk = [];
            foreach (getDB()->query("SELECT employee_id, kind, from_month, amount_lbp, per_child_lbp, unit_lbp FROM family_allowance_changes ORDER BY from_month, id")->fetchAll(PDO::FETCH_ASSOC) as $br) $bulk[(int)$br['employee_id']][] = $br;
        }
        if ($bulk !== null && empty($GLOBALS['__fa_chg_bulk_off'])) { $rows = $bulk[$empId] ?? []; }
        else { $st = getDB()->prepare("SELECT kind, from_month, amount_lbp, per_child_lbp, unit_lbp FROM family_allowance_changes WHERE employee_id = ? ORDER BY from_month, id"); $st->execute([$empId]); $rows = $st->fetchAll(PDO::FETCH_ASSOC); }
        foreach ($rows as $r) {
            $k = familyAllowanceDateKey($r['from_month']); if ($k === null) continue;
            $out[$r['kind'] === 'spouse' ? 'spouse' : 'children'][$k] = max(0, (int)$r['amount_lbp']); // الأحدث لنفس الشهر يغلب
            if ($r['kind'] !== 'spouse') { if (($r['per_child_lbp'] ?? null) !== null) $pcL[$k] = max(0, (int)$r['per_child_lbp']); else unset($pcL[$k]); if (($r['unit_lbp'] ?? null) !== null) $unL[$k] = max(0, (int)$r['unit_lbp']); else unset($unL[$k]); }
        }
        foreach ($out as &$l) ksort($l); unset($l);
    } catch (Throwable $e) {}
    $GLOBALS['__fa_chg_unit'][$empId] = $unL;   // 🧒 18/12/2026: «للولد الواحد» كما كتبه المدير (للعرض)
    $GLOBALS['__fa_chg_pc'][$empId] = $pcL;   // 👶 سطور «للولد الواحد» (قانون) — يقرأها familyAllowanceKindAmount
    return $cache[$empId] = $out;
}
function familyAllowanceChangesReset(int $empId): void { $GLOBALS['__fa_chg_reset'][$empId] = true; $GLOBALS['__fa_chg_bulk_off'] = true; }
/** هل له أي تعويض مسجّل (مبلغ بملفه أو تغيير شهري)؟ — تستعمله مسارات المنقولين والمخالفات بدل «المبلغ > 0» فقط */
function familyAllowanceHasAny(array $emp): bool {
    // ↩️ 15/12/2026: حذف قانون عائلي عن موظف «منقول» لم يبقَ بملفّه مبلغ ولا سطر ⇒ أشهره من شهر القانون يجب أن تُعاد حسبتها (ترجع 0 كما كانت) — راجع familyAllowanceDecisionUndo
    if (!empty($GLOBALS['msa_fam_refresh'][(int)($emp['id'] ?? 0)])) return true;
    if ((float)($emp['family_allowance_spouse_lbp'] ?? 0) > 0 || (float)($emp['family_allowance_children_lbp'] ?? 0) > 0) return true;
    $c = familyAllowanceChanges((int)($emp['id'] ?? 0));
    return (bool)($c['spouse'] || $c['children']);
}
/** المبلغ الساري لنوع بشهر معيّن: مبلغ الملف ثم آخر تغيير شهره ≤ هذا الشهر (المصدر الواحد لتطبيق التغييرات) */
function familyAllowanceKindAmount(array $emp, int $month, int $year, string $kind): float {
    $kind = $kind === 'spouse' ? 'spouse' : 'children';
    $amt = max(0.0, (float)($emp["family_allowance_{$kind}_lbp"] ?? 0));
    $k = $year * 12 + $month;
    $gk = null;
    foreach (familyAllowanceChanges((int)($emp['id'] ?? 0))[$kind] as $ck => $cAmt) { if ($ck <= $k) { $amt = (float)$cAmt; $gk = $ck; } else break; }
    // 👶 15/12/2026: السطر الساري كتبه قانون (للولد الواحد) ⇒ المبلغ = للولد × المستحقّين بهذا الشهر (العمر والورقة) — الولد يسقط لحاله من شهر بلوغه
    if ($kind === 'children' && $gk !== null && isset($GLOBALS['__fa_chg_pc'][(int)($emp['id'] ?? 0)][$gk]))
        $amt = (float)($GLOBALS['__fa_chg_pc'][(int)$emp['id']][$gk] * familyAllowanceKidsCount((int)$emp['id'], $month, $year)['n']);
    return $amt;
}
/**
 * حفظ لائحة التغييرات الشهرية لموظف (المصدر الواحد لملف الموظف والملف الجماعي): $rows = [[kind, from (YYYY-MM), amt], ...]
 * تُستبدَل اللائحة كاملة؛ الصفوف الفارغة/غير الصالحة تُهمَل. يرجع true إن تغيّر شيء فعلاً (للمقارنة قبل إعادة الحساب).
 */
function saveFamilyAllowanceChanges(PDO $db, int $empId, array $rows, ?int $nKids = null): bool {
    ensureFamilyAllowanceDateColumns();
    if ($nKids === null) { try { $nq = $db->prepare("SELECT number_of_children FROM employees WHERE id = ?"); $nq->execute([$empId]); $nKids = (int)$nq->fetchColumn(); } catch (Throwable $t) { $nKids = 0; } }
    $new = [];
    foreach ($rows as $r) {
        if (!is_array($r)) continue;
        $kind = (($r['kind'] ?? '') === 'spouse') ? 'spouse' : 'children';
        if (!preg_match('/^(\d{4})-(\d{2})$/', trim((string)($r['from'] ?? '')), $m)) continue;
        $amt = max(0, (int)round((float)str_replace([',', ' '], '', (string)($r['amt'] ?? ''))));
        if (trim((string)($r['amt'] ?? '')) === '') continue; // بلا مبلغ = صفّ فارغ
        // 👶 pc (للولد الواحد — سطر قانون): مُرسَل ⇒ يُعتمَد؛ غير مُرسَل (ملفّ الموظف) ⇒ يبقى كما كان إن لم يتغيّر المبلغ، ويسقط إن عدّل المدير المبلغ بيده (صار مبلغاً ثابتاً)
        $pcIn = array_key_exists('pc', $r) ? (($kind === 'spouse' || $r['pc'] === null || $r['pc'] === '') ? null : max(0, (int)$r['pc'])) : false;
        // 🧒 18/12/2026: unit = «للولد الواحد» كتبه المدير بسطر التغيير ⇒ المبلغ = unit × عدد الأولاد بملفه (يُحسب عند كتابته/تعديله فقط؛ سطر قديم لم يتغيّر يبقى على مبلغه)
        $unIn = array_key_exists('unit', $r) ? (($kind === 'spouse' || trim((string)$r['unit']) === '') ? null : max(0, (int)round((float)str_replace([',', ' '], '', (string)$r['unit'])))) : false;
        $new[$kind . '|' . $m[1] . '-' . $m[2] . '-01'] = [$kind, $m[1] . '-' . $m[2] . '-01', $amt, $pcIn, $unIn];
    }
    ksort($new);
    $cur = [];
    try {
        $st = $db->prepare("SELECT kind, from_month, amount_lbp, per_child_lbp, unit_lbp FROM family_allowance_changes WHERE employee_id = ? ORDER BY from_month, id"); $st->execute([$empId]);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) $cur[$r['kind'] . '|' . substr((string)$r['from_month'], 0, 10)] = [$r['kind'], substr((string)$r['from_month'], 0, 10), (int)$r['amount_lbp'], $r['per_child_lbp'] === null ? null : (int)$r['per_child_lbp'], $r['unit_lbp'] === null ? null : (int)$r['unit_lbp']];
    } catch (Throwable $e) {}
    ksort($cur);
    foreach ($new as $nk => $nr) {
        if ($nr[4] === false) $new[$nk][4] = (isset($cur[$nk]) && $cur[$nk][2] === $nr[2]) ? $cur[$nk][4] : null;   // لم يُرسَل (قرار/قانون) ⇒ يبقى إن لم يتغيّر المبلغ
        elseif ($nr[4] !== null && $nr[4] > 0) {
            if (isset($cur[$nk]) && $cur[$nk][4] === $nr[4]) $new[$nk][2] = $cur[$nk][2];          // نفس «للولد الواحد» ⇒ المبلغ المخزَّن كما هو (تغيّر عدد الأولاد لاحقاً لا يعدّل شهوراً مضت)
            elseif ($nKids > 0) $new[$nk][2] = $nr[4] * $nKids;                                    // جديد/معدَّل ⇒ × عدد الأولاد
            else $new[$nk][4] = null;                                                                // بلا عدد أولاد بملفه ⇒ المبلغ كما كُتب
        } else $new[$nk][4] = null;
        if ($new[$nk][3] === false) $new[$nk][3] = (isset($cur[$nk]) && $cur[$nk][2] === $new[$nk][2]) ? $cur[$nk][3] : null;
    }
    if ($cur === $new) return false;
    $db->prepare("DELETE FROM family_allowance_changes WHERE employee_id = ?")->execute([$empId]);
    $ins = $db->prepare("INSERT INTO family_allowance_changes (employee_id, kind, from_month, amount_lbp, per_child_lbp, unit_lbp) VALUES (?, ?, ?, ?, ?, ?)");
    foreach ($new as $r) $ins->execute([$empId, $r[0], $r[1], $r[2], $r[3], $r[4]]);
    familyAllowanceChangesReset($empId);
    return true;
}
/** لائحة التغييرات لموظف بصيغة الفورم [[kind, from YYYY-MM, amt], ...] (للعرض بملفه وبالملف الجماعي) */
function familyAllowanceChangesRows(int $empId): array {
    $o = [];
    foreach (familyAllowanceChanges($empId) as $kind => $l) foreach ($l as $k => $amt) $o[] = ['kind' => $kind, 'from' => sprintf('%04d-%02d', intdiv($k - 1, 12), (($k - 1) % 12) + 1), 'amt' => $amt, 'pc' => ($kind === 'children' ? ($GLOBALS['__fa_chg_pc'][$empId][$k] ?? null) : null), 'unit' => ($kind === 'children' ? ($GLOBALS['__fa_chg_unit'][$empId][$k] ?? null) : null)];
    usort($o, fn($a, $b) => [$a['from'], $a['kind']] <=> [$b['from'], $b['kind']]);
    return $o;
}
/**
 * 👶⚖️ 15/12/2026 («اكيد هيدا قانون الا اذا جاب افادة انو بعدو عم يتعلم» + «البنت لغاية 25 اذا مش متزوجة» ⇒ «صح»): حالة ولد للتعويض العائلي بتاريخ.
 * تحت 18 ⇒ يستحقّ · من 18 إلى ما قبل 25: الصبي بإفادة تعليم لتلك السنة الدراسية، البنت بإخراج قيد (غير متزوّجة) لتلك السنة · 25 وما فوق ⇒ لا · بلا تاريخ ولادة ⇒ لا.
 * (التنزيل الضريبي له قاعدته familyDeductionChildState — البنت هناك بلا حدّ عمر؛ هنا 25 بقانون الضمان.) نفس الأوراق المرفوعة بصفحة «قرارات التنزيل».
 */
function familyAllowanceChildState(array $kid, array $proofs, string $asOf): array {
    [$cid, $dob, $sx] = $kid;
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$dob) || $dob < '1900-01-01') return [false, 'no_dob'];
    if ($dob > $asOf) return [false, 'not_born'];
    if (date('Y-m-d', strtotime($dob . ' +18 years')) > $asOf) return [true, 'minor'];
    if (date('Y-m-d', strtotime($dob . ' +25 years')) <= $asOf) return [false, 'over25'];
    $sy = schoolYearOfMonth((int)substr($asOf, 0, 4), (int)substr($asOf, 5, 2)); $pr = $proofs[$cid . '|' . $sy] ?? '';
    if ($sx === 'M') return $pr === 'univ' ? [true, 'univ'] : [false, 'need_univ'];
    if ($sx === 'F') return $pr === 'extrait' ? [true, 'fille'] : [false, 'need_extrait'];
    return [false, 'need_sexe'];
}
/** أولاد موظف المسجَّلون + أوراقهم: ['kids' => [[id, تاريخ الولادة, M|F|''], …], 'proofs' => ['id|سنة' => نوع]] */
function familyAllowanceKids(int $empId): array {
    $o = ['kids' => [], 'proofs' => []];
    if ($empId <= 0) return $o;
    $on = function_exists('msaLookupOn') && msaLookupOn(); $M = &msaLookupMemo(); $mk = 'fakids|' . $empId;
    if ($on && isset($M[$mk])) return $M[$mk];
    try {
        $db = getDB(); ensureEmployeeChildren20260823();
        $q = $db->prepare("SELECT id, birth_date, sexe FROM employee_children WHERE employee_id = ? ORDER BY birth_date, id"); $q->execute([$empId]);
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $k) $o['kids'][] = [(int)$k['id'], (string)$k['birth_date'], strtoupper((string)($k['sexe'] ?? ''))];
        if ($o['kids']) foreach ($db->query("SELECT child_id, school_year, kind FROM employee_child_proofs WHERE child_id IN (" . implode(',', array_map(fn($k) => (int)$k[0], $o['kids'])) . ")")->fetchAll(PDO::FETCH_ASSOC) as $pr)
            $o['proofs'][(int)$pr['child_id'] . '|' . $pr['school_year']] = (string)$pr['kind'];
    } catch (Throwable $e) {}
    if ($on) $M[$mk] = $o;
    return $o;
}
/** عدد الأولاد المستحقّين للتعويض بشهر (المستحقّ بأوّل الشهر) + لماذا سقط الباقون: ['n', 'dated', 'no_dob', 'need', 'over'] */
function familyAllowanceKidsCount(int $empId, int $month, int $year): array {
    $x = familyAllowanceKids($empId); $asOf = sprintf('%04d-%02d-01', $year, $month); $o = ['n' => 0, 'dated' => 0, 'no_dob' => 0, 'need' => 0, 'over' => 0];
    foreach ($x['kids'] as $kid) {
        [$ok, $why] = familyAllowanceChildState($kid, $x['proofs'], $asOf);
        if ($why !== 'no_dob') $o['dated']++;
        if ($ok) $o['n']++; elseif ($why === 'no_dob') $o['no_dob']++; elseif ($why === 'over25') $o['over']++; elseif ($why !== 'not_born') $o['need']++;
    }
    return $o;
}
/** هل يستحقّ هذا الموظف تعويضاً عائلياً بحسب فئته؟ — المتعاقد (قانون المعلمين) لا: لا من المدرسة ولا من الضمان */
function familyAllowanceEligible(array $emp): bool {
    // ⚖️ (2026-12-12) المتعاقد يأخذ فقط إن شمله هو قرارٌ اختيرت فيه فئة المتعاقدين باليد (family_allowance_force) — الافتراضي كما كان: لا يستحقّ
    return (($emp['employee_type'] ?? '') !== 'enseignant_contractuel') || !empty($emp['family_allowance_force']);
}
/** مفتاح شهر (سنة×12+شهر) من تاريخ 'YYYY-MM-DD'، أو null إن فارغاً/وهمياً */
function familyAllowanceDateKey($d): ?int {
    $d = (string)$d;
    if ($d === '' || $d === '0000-00-00' || $d < '1900-01-01' || !preg_match('/^(\d{4})-(\d{2})/', $d, $m)) return null;
    return (int)$m[1] * 12 + (int)$m[2];
}
/** هل الشهر ضمن مدّة تعويض الزوجة ('spouse') أو الأولاد ('children') بملفه؟ (from فارغ = من الأزل، to فارغ = مستمرّ؛ to شامل لشهره) */
function familyAllowanceMonthInWindow(array $emp, int $month, int $year, string $kind = 'children'): bool {
    $k = $year * 12 + $month;
    $kind = $kind === 'spouse' ? 'spouse' : 'children';
    $f = familyAllowanceDateKey($emp["family_allowance_{$kind}_from"] ?? '');
    $t = familyAllowanceDateKey($emp["family_allowance_{$kind}_to"] ?? '');
    if ($f !== null && $k < $f) return false;
    if ($t !== null && $k > $t) {
        // 🔁 18/12/2026 («المبلغ القديم بيخلص لحالو لمّا يبلّش الجديد» ⇒ «صح»): «إلى شهر» ينهي المبلغ القديم؛ تغيير شهره بعد «إلى شهر» يفتح التعويض من شهره (كان يُهمَل فتصير الأشهر صفراً)
        foreach (array_keys(familyAllowanceChanges((int)($emp['id'] ?? 0))[$kind]) as $ck) if ($ck > $t && $ck <= $k) return true;
        return false;
    }
    return true;
}
/** أبكر «من شهر» بين المدّتين (للمنقول: ما قبله يبقى مخزّناً كما هو) — null إن كانت إحدى المدّتين بلا بداية وصاحبها له مبلغ */
function familyAllowanceFromKeyMin(array $emp): ?int {
    $keys = [];
    $chg = familyAllowanceChanges((int)($emp['id'] ?? 0)); // 📅💱 تغييرات شهرية بلا مبلغ بالملف = تبدأ من أوّل تغيير
    // ↩️ 15/12/2026 (حذف قانون): بلا أيّ مصدر باقٍ ⇒ إعادة الحسبة من شهر القانون المحذوف فقط — ما قبله يبقى على مخزّنه
    $rfK = (int)($GLOBALS['msa_fam_refresh'][(int)($emp['id'] ?? 0)] ?? 0);
    if ($rfK > 0 && !$chg['spouse'] && !$chg['children'] && (float)($emp['family_allowance_spouse_lbp'] ?? 0) <= 0 && (float)($emp['family_allowance_children_lbp'] ?? 0) <= 0) return $rfK;
    foreach (['spouse', 'children'] as $kind) {
        $f = familyAllowanceDateKey($emp["family_allowance_{$kind}_from"] ?? '');
        if ((float)($emp["family_allowance_{$kind}_lbp"] ?? 0) <= 0) {
            if (!$chg[$kind]) continue;
            $k0 = min(array_keys($chg[$kind]));
            $keys[] = ($f !== null) ? max($f, $k0) : $k0;
            continue;
        }
        if ($f === null) return null;
        $keys[] = $f;
    }
    return $keys ? min($keys) : null;
}
/**
 * 🔑 المصدر الواحد: التعويض العائلي المستحقّ لشهر معيّن (ل.ل، بلا فراطات) — يستعمله المحرّك (computeFrom)
 * ومسار المنقولين (overlayStoredYearBonuses) وتقرير المخالفات، فلا يختلف رقم عن رقم.
 * الفئة ← المدّة ← الزرّان ← الزوج العامل: لا تعويض زوج (يأخذه من جهة عمله)، وتعويض الأولاد **كاملاً** (لا يُقسَّم).
 */
function familyAllowanceForMonth(array $emp, int $month, int $year): int {
    if (!familyAllowanceEligible($emp)) return 0;
    // 👫 مدّة الزوجة ومدّة الأولاد مستقلّتان (2026-09-20 مساءً)
    // 📅💱 (2026-09-24) المبلغ = مبلغ الملف ثم آخر تغيير شهري ≤ هذا الشهر (familyAllowanceKindAmount) — إن لم يتغيّر بشهر يبقى نفسه
    $sp = familyAllowanceMonthInWindow($emp, $month, $year, 'spouse')   ? familyAllowanceKindAmount($emp, $month, $year, 'spouse')   : 0.0;
    $ch = familyAllowanceMonthInWindow($emp, $month, $year, 'children') ? familyAllowanceKindAmount($emp, $month, $year, 'children') : 0.0;
    if ((int)($emp['count_spouse_allowance'] ?? 1) !== 1) $sp = 0;
    if ((int)($emp['count_children_allowance'] ?? 1) !== 1) $ch = 0;
    if (!empty($emp['spouse_works'])) $sp = 0;
    return (int)floor($sp + $ch);
}
/**
 * بداية افتراضية لمدّة التعويض حين يُدخَل مبلغ بلا «من شهر»: أوّل شهر **غير مدفوع** بعد آخر شهر مدفوع له،
 * ولا أقلّ من أوّل السنة الدراسية الحالية ولا من سنة دخوله — فالتعويض الجديد لا يعدّل شهراً مدفوعاً أبداً،
 * والمستخدم يرى التاريخ بملفه ويغيّره متى شاء.
 */
function defaultFamilyAllowanceFrom(int $empId, ?PDO $db = null): string {
    $db = $db ?: getDB();
    $cands = [];
    [$cy] = schoolYearToYears(currentSchoolYear());
    $cands[] = sprintf('%04d-10-01', (int)$cy);
    try {
        if ($empId > 0) {
            $r = $db->query("SELECT e.hire_date, (SELECT MAX(year*12+month) FROM monthly_salaries WHERE employee_id = e.id AND is_paid = 1) lp FROM employees e WHERE e.id = " . (int)$empId)->fetch(PDO::FETCH_ASSOC);
            if ($r) {
                if (!empty($r['hire_date']) && (string)$r['hire_date'] >= '1900-01-01') { $hs = schoolYearOfDate($r['hire_date']); if ($hs) $cands[] = substr($hs, 0, 4) . '-10-01'; }
                if (!empty($r['lp'])) { $k = (int)$r['lp']; $cands[] = sprintf('%04d-%02d-01', intdiv($k, 12), ($k % 12) + 1); } // الشهر التالي لآخر مدفوع
            }
        }
    } catch (Throwable $e) {}
    return max($cands);
}
/**
 * 👨‍👩‍👧 (2026-09-20) مدّة التعويض العائلي بعد الحفظ: مبلغ بلا «من شهر» يأخذ البداية الافتراضية (أوّل شهر غير مدفوع —
 * لا يُعدَّل شهر مدفوع أبداً، والمستخدم يراها بملفه ويغيّرها)، و«إلى» قبل «من» تُلغى. تُستدعى قبل recalcEmployeeYear.
 */
function applyFamilyAllowanceDates($db, int $id, array $data): void {
    // 👫 مدّتان مستقلّتان: الزوجة لحالها والأولاد لحالهم (2026-09-20 مساءً «تاريخ الزوجة لحال وتاريخ الأولاد لحال»)
    $dflt = null; $set = [];
    foreach (['spouse', 'children'] as $kind) {
        $from = $data["family_allowance_{$kind}_from"] ?? null;
        $to   = $data["family_allowance_{$kind}_to"] ?? null;
        if ((int)($data["family_allowance_{$kind}_lbp"] ?? 0) > 0 && empty($from)) { $dflt = $dflt ?: defaultFamilyAllowanceFrom($id, $db); $from = $dflt; }
        if ($from && $to && $to < $from) $to = null;
        $set[$kind] = [$from ?: null, $to ?: null];
    }
    try { $db->prepare("UPDATE employees SET family_allowance_spouse_from = ?, family_allowance_spouse_to = ?, family_allowance_children_from = ?, family_allowance_children_to = ?,
                        family_allowance_from = ?, family_allowance_to = ? WHERE id = ?")
             ->execute([$set['spouse'][0], $set['spouse'][1], $set['children'][0], $set['children'][1], $set['children'][0] ?: $set['spouse'][0], $set['children'][1] ?: $set['spouse'][1], $id]); } catch (Throwable $e) {}
}

/**
 * 👨‍👩‍👧📋 (2026-09-24 «ملف تعويض عائلي: كل الموظفين وقدام كل واحد الزوجة/الأولاد من–إلى، وبس أحطّهم وأكبس طبّق يروح على ملف كل موظف»)
 * المصدر الواحد لتطبيق التعويض العائلي جماعياً: لكل صفّ مُرسَل (id ⇒ sp/spf/spt/ch/chf/cht) يُقارَن بملفه، ومَن تغيّر شيء عنده فقط
 * يُحفَظ بالضبط كما يحفظه ملف الموظف نفسه (المبلغان + applyFamilyAllowanceDates + recalcEmployeeYear على السنة المختارة) — لا مسار حساب جديد.
 * المتعاقد (لا يستحقّ بقانون المعلمين) يُتخطّى. $idSql = قيد النطاق (مدرسة/فئة/سنة) بـalias e — الصفّ خارج النطاق يُتجاهل.
 * يرجع ['changed'=>عدد المحفوظين, 'recalc'=>عدد المُعاد حسابهم, 'skipped'=>المتخطَّون, 'names'=>[...]].
 */
/** 🧒× (2026-12-12 «قديش بيطلع للولد ومنضربو بعدد الأولاد» — المصدر الواحد لملفّ الموظف والملفّ الجماعي):
 *  مبلغ الولد الواحد × عدد الأولاد = تعويض الأولاد؛ بلا مبلغ للولد يبقى المجموع المكتوب كما هو. */
function familyAllowanceChildrenTotal(int $perChild, int $nbChildren, int $typedTotal): int {
    return $perChild > 0 ? $perChild * max(0, $nbChildren) : max(0, $typedTotal);
}

function familyAllowanceBulkApply(PDO $db, array $rows, string $schoolYear, string $idSql = '', array $idParams = [], string $who = ''): array {
    ensureFamilyAllowanceDateColumns();
    $out = ['changed' => 0, 'recalc' => 0, 'skipped' => 0, 'names' => []];
    $mon = function ($v): ?string { return preg_match('/^(\d{4})-(\d{2})$/', trim((string)$v), $m) ? $m[1] . '-' . $m[2] . '-01' : null; };
    $amt = function ($v): int { return max(0, (int)round((float)str_replace([',', ' '], '', (string)$v))); };
    $sel = $db->prepare("SELECT e.* FROM employees e WHERE e.id = ? AND e.is_deleted = 0" . $idSql);
    $upd = $db->prepare("UPDATE employees SET family_allowance_spouse_lbp = ?, family_allowance_children_lbp = ? WHERE id = ?");
    foreach ($rows as $id => $r) {
        $id = (int)$id; if ($id <= 0 || !is_array($r)) continue;
        $sel->execute(array_merge([$id], $idParams));
        $emp = $sel->fetch(PDO::FETCH_ASSOC);
        if (!$emp) { $out['skipped']++; continue; }
        if (!familyAllowanceEligible($emp)) { $out['skipped']++; continue; }
        $new = ['family_allowance_spouse_lbp' => $amt($r['sp'] ?? 0), 'family_allowance_children_lbp' => $amt($r['ch'] ?? 0),
                'family_allowance_spouse_from' => $mon($r['spf'] ?? ''), 'family_allowance_spouse_to' => $mon($r['spt'] ?? ''),
                'family_allowance_children_from' => $mon($r['chf'] ?? ''), 'family_allowance_children_to' => $mon($r['cht'] ?? '')];
        // 🧒× (2026-12-12) «للولد الواحد» إن أُرسلت خانته (pc): الأولاد = المبلغ × عدد الأولاد بملفّه (familyAllowanceChildrenTotal، نفس ملفّ الموظف).
        //    عدد الأولاد 0 بملفّه ⇒ الخانة تُهمَل ولا يُمسّ شيء (لا يُصفَّر تعويض قائم)؛ الخانة غير مُرسَلة ⇒ كل شيء كالسابق حرفياً.
        $pcSent = array_key_exists('pc', $r); $pcOld = (int)($emp['family_allowance_per_child_lbp'] ?? 0); $pcNew = $pcOld;
        if ($pcSent) {
            $pcIn = $amt($r['pc']); $nbK = (int)($emp['number_of_children'] ?? 0);
            if ($pcIn > 0 && $nbK <= 0) $pcSent = false;
            else { $pcNew = $pcIn; $new['family_allowance_children_lbp'] = familyAllowanceChildrenTotal($pcNew, $nbK, $new['family_allowance_children_lbp']); }
        }
        $pcChanged = $pcSent && $pcNew !== $pcOld;
        $old = ['family_allowance_spouse_lbp' => (int)($emp['family_allowance_spouse_lbp'] ?? 0), 'family_allowance_children_lbp' => (int)($emp['family_allowance_children_lbp'] ?? 0)];
        foreach (['family_allowance_spouse_from', 'family_allowance_spouse_to', 'family_allowance_children_from', 'family_allowance_children_to'] as $k) {
            $v = (string)($emp[$k] ?? ''); $old[$k] = ($v === '' || $v === '0000-00-00') ? null : substr($v, 0, 7) . '-01';
        }
        // «إلى» قبل «من» تُلغى (نفس قاعدة applyFamilyAllowanceDates) قبل المقارنة حتى لا يُعَدّ تغييراً وهمياً
        foreach (['spouse', 'children'] as $kd) if ($new["family_allowance_{$kd}_from"] && $new["family_allowance_{$kd}_to"] && $new["family_allowance_{$kd}_to"] < $new["family_allowance_{$kd}_from"]) $new["family_allowance_{$kd}_to"] = null;
        // مبلغ بلا «من» يأخذ البداية الافتراضية عند الحفظ — فلا يُعَدّ تغييراً إن كان المخزّن أصلاً كذلك (مبلغ نفسه + «من» موجود)
        $same = true;
        foreach ($new as $k => $v) {
            if ($v === $old[$k]) continue;
            if (in_array($k, ['family_allowance_spouse_from', 'family_allowance_children_from'], true) && $v === null && $old[$k] !== null
                && $new[str_replace('_from', '_lbp', $k)] === $old[str_replace('_from', '_lbp', $k)]) { $new[$k] = $old[$k]; continue; } // أبقى «من» المخزّن
            $same = false;
        }
        // 📅💱 التغييرات الشهرية (إن أُرسلت لائحتها مع الصفّ) — تُقارَن وتُحفَظ بالمصدر الواحد saveFamilyAllowanceChanges
        $chgChanged = false;
        if (!empty($r['chg_set']) || (isset($r['chg']) && is_array($r['chg']))) $chgChanged = saveFamilyAllowanceChanges($db, $id, is_array($r['chg'] ?? null) ? array_values($r['chg']) : []);
        if ($pcChanged) $db->prepare("UPDATE employees SET family_allowance_per_child_lbp = ? WHERE id = ?")->execute([$pcNew > 0 ? $pcNew : null, $id]);
        if ($same && !$chgChanged) { // مبلغ الولد وحده تغيّر والمجموع نفسه ⇒ يُسجَّل بلا أيّ إعادة حساب (الرواتب لا تُمسّ)
            if ($pcChanged) { try { logAudit('family_allowance_bulk', 'employees', $id, ['family_allowance_per_child_lbp' => $pcOld], ['family_allowance_per_child_lbp' => $pcNew, 'by' => $who]); } catch (Throwable $t) {}
                $out['changed']++; $out['names'][] = trim(($emp['first_name_ar'] ?: $emp['first_name_fr']) . ' ' . ($emp['last_name_ar'] ?: $emp['last_name_fr'])); }
            continue;
        }
        $upd->execute([$new['family_allowance_spouse_lbp'], $new['family_allowance_children_lbp'], $id]);
        applyFamilyAllowanceDates($db, $id, $new);
        try { logAudit('family_allowance_bulk', 'employees', $id, array_intersect_key($emp, $new), $new + ['sy' => $schoolYear, 'by' => $who]); } catch (Throwable $t) {}
        $out['changed']++;
        try { if (recalcEmployeeYear($id, $schoolYear) > 0) $out['recalc']++; } catch (Throwable $t) {}
        $out['names'][] = trim(($emp['first_name_ar'] ?: $emp['first_name_fr']) . ' ' . ($emp['last_name_ar'] ?: $emp['last_name_fr']));
    }
    return $out;
}

/* ═══════════════ ⚖️📅 قرار تعويض عائلي جديد «ابتداءً من تاريخ» (2026-12-12) ═══════════════
 * طلبه: «اذا طلع تعويض عيلة جديد بتاريخ معين شو العمل» ⇒ «خانة وحدة: تعويض الولد كذا وتعويض الزوجة كذا ابتداءً من تاريخ كذا، والبرنامج يطبّقها لحاله»
 *        + «بدنا نحط لاي فئة: الموظف او الملاك او المتعاقد او الكل» + «وما تنسى التعويض القديم ما ينمحى».
 * التنفيذ بلا أيّ مسار حساب جديد: القرار يُكتَب عند كل معنيّ كسطر «تغيير شهري» (family_allowance_changes، نفس saveFamilyAllowanceChanges)
 *   ⇒ المحرّك يقرأه من مصدره الواحد (familyAllowanceKindAmount): ما قبل الشهر يبقى على القديم بالحرف، والمدفوع محميّ (recalcEmployeeYear).
 * مَن يشمله: الملاك/الموظف = مَن له تعويض سارٍ من ذلك النوع عند التاريخ؛ المتعاقد (لا يستحقّ بقانون المعلّمين) = فقط إن اختيرت فئته بالقرار
 *   (عنده أولاد / متزوّج وزوجه لا يعمل) ويُعلَّم family_allowance_force. كل قرار سطر محفوظ بـfamily_allowance_decisions (ما كُتب عند كل موظف وما كان قبله) ⇒ «تراجع».
 */
/**
 * 📅 (12/12/2026 — «القانون بيقول من تاريخ اللي بحطو ببلش التطبيق» + «واللي قبلو بيضل متل ما هو» + «لازم يكون في بالبرنامج تاريخ الصدور وتاريخ التطبيق»):
 * كل قانون له **تاريخ تطبيق** (من أيّ شهر الحقّ) و**تاريخ صدور**. الشهر الذي مرّ قبل شهر كتابة القانون بالبرنامج قُبض على القديم ⇒ **لا يُعاد كتابته**:
 * سطر القانون يُكتب للمحرّك من شهر الكتابة (lawEngineFromYm)، وفرق الأشهر بين التطبيق وشهر الكتابة (lawRetroMonths) يطلع بصفحة «المفعول الرجعي».
 * (علامة «مدفوع» غير مستعملة بالسنة الجارية، فلا يُعتمَد عليها.)
 */
function lawEngineFromYm(string $applyYm, ?string $today = null): string {
    $now = substr($today ?: date('Y-m-d'), 0, 7);
    return (preg_match('/^\d{4}-\d{2}$/', $applyYm) && strcmp($applyYm, $now) < 0) ? $now : $applyYm;
}
/** أشهر المفعول الرجعي: من شهر التطبيق حتى الشهر السابق لشهر الكتابة (فارغة إذا القانون غير رجعي). */
function lawRetroMonths(string $applyYm, string $engineYm): array {
    $out = [];
    if (!preg_match('/^(\d{4})-(\d{2})$/', $applyYm, $a) || !preg_match('/^\d{4}-\d{2}$/', $engineYm)) return $out;
    $y = (int)$a[1]; $m = (int)$a[2];
    for ($i = 0; $i < 120; $i++) { $ym = sprintf('%04d-%02d', $y, $m); if (strcmp($ym, $engineYm) >= 0) break; $out[] = $ym; if (++$m > 12) { $m = 1; $y++; } }
    return $out;
}
function familyAllowanceDecisionTypes(array $cats): array {
    $map = ['titulaire' => 'enseignant_titulaire', 'contractuel' => 'enseignant_contractuel', 'employe' => 'employe'];
    return array_values(array_intersect_key($map, array_flip(array_intersect(array_keys($map), $cats))));
}
/** خطّة القرار (عرض فقط، لا كتابة): صفّ لكل (موظف، نوع) يشمله القرار — key «id:kind»؛ skip ≠ null = لن يُطبَّق مع السبب. */
function familyAllowanceDecisionPlan(PDO $db, string $fromYm, ?int $childRate, ?int $spouseRate, array $cats, string $scopeSql = '', array $scopeParams = []): array {
    ensureFamilyAllowanceDateColumns();
    if (!preg_match('/^(\d{4})-(\d{2})$/', $fromYm, $fm) || (int)$fm[2] < 1 || (int)$fm[2] > 12) return [];
    $fy = (int)$fm[1]; $fmo = (int)$fm[2]; $key = $fy * 12 + $fmo;
    $types = familyAllowanceDecisionTypes($cats); if (!$types || ($childRate === null && $spouseRate === null)) return [];
    $st = $db->prepare("SELECT e.*, s.name_ar AS school_ar, s.name_fr AS school_fr FROM employees e LEFT JOIN schools s ON s.id = e.school_id WHERE e.is_deleted = 0 AND e.employee_type IN (" . implode(',', array_fill(0, count($types), '?')) . ")" . $scopeSql
        . " ORDER BY e.school_id, FIELD(e.employee_type,'enseignant_titulaire','employe','enseignant_contractuel'), COALESCE(NULLIF(e.last_name_ar,''),e.last_name_fr), COALESCE(NULLIF(e.first_name_ar,''),e.first_name_fr)");
    $st->execute(array_merge($types, $scopeParams));
    $plan = [];
    // 15/12/2026: مَن له تعويض مخزَّن بأشهر القانون (للتحقّق أدناه) + أوّل يوم بشهر القانون (للتارك)
    $stored = []; try { $sq = $db->prepare("SELECT DISTINCT employee_id FROM monthly_salaries WHERE (year * 12 + month) >= ? AND family_allowance_lbp > 0"); $sq->execute([$key]); $stored = array_flip(array_map('intval', $sq->fetchAll(PDO::FETCH_COLUMN))); } catch (Throwable $t) {}
    $day1 = sprintf('%04d-%02d-01', $fy, $fmo);
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $e) {
        $id = (int)$e['id']; $contr = ($e['employee_type'] === 'enseignant_contractuel'); $forced = !empty($e['family_allowance_force']);
        $chg = familyAllowanceChanges($id);
        foreach (['children' => $childRate, 'spouse' => $spouseRate] as $kind => $rate) {
            if ($rate === null) continue;
            $cur = (int)familyAllowanceKindAmount($e, $fmo, $fy, $kind);
            $toK = familyAllowanceDateKey($e["family_allowance_{$kind}_to"] ?? '');
            $has = $cur > 0 && !($toK !== null && $toK < $key) && (!$contr || $forced);
            $n = (int)($e['number_of_children'] ?? 0); $married = (strpos((string)($e['social_status'] ?? ''), 'marie') === 0);
            // ⚖️ (2026-12-15 «اذا انا حاطط قانون لازم القانون يطبق… الزوجة لا تعمل تلقائيا لازم يطلعلها»): القانون يقرّر المبلغ وملفّ الموظف يقرّر الاستحقاق —
            //    متزوّج وزوجه لا يعمل / عنده أولاد ⇒ يشمله القانون ولو مبلغ ملفّه 0 (كان يُتخطّى بصمت). المتزوّج الذي زوجه يعمل أو خانته غير مأكّدة يظهر بلائحة «لا يشملهم» مع السبب.
            // 👶 15/12/2026: الأولاد بتواريخ ولادتهم (العمر والورقة) لا بالرقم المكتوب؛ بلا تاريخ ولادة = لا يُحسب
            $kc = ($kind === 'children') ? familyAllowanceKidsCount($id, $fmo, $fy) : null; $nDecl = $n; if ($kc) $n = $kc['n'];
            $elig = ($kind === 'children') ? ($nDecl > 0 || $kc['dated'] > 0) : ($married && empty($e['spouse_works']));
            $cand = $has || $elig || ($kind === 'spouse' && $married);
            if (!$cand) continue;
            $lda = (string)($e['left_date_all'] ?? '');
            if (!$has && $lda >= '1900-01-01' && $lda < $day1) continue;   // ترك قبل شهر القانون ولا يقبض تعويضاً: ليس معنيّاً
            $skip = null; $notes = [];
            $new = ($kind === 'children') ? familyAllowanceChildrenTotal(max(0, (int)$rate), $n, 0) : max(0, (int)$rate);
            if ($kind === 'children' && $kc['dated'] <= 0 && (int)$rate > 0) { $skip = 'nodob'; $new = $has ? $cur : 0; }          // لا تاريخ ولادة لأيّ ولد ⇒ لائحة «ناقص تاريخ ولادة» (مَن يقبض اليوم يبقى على مبلغه)
            elseif ($kind === 'children' && $n <= 0 && !$has && (int)$rate > 0) { $skip = 'n0'; $new = 0; }                         // أولاده مؤرَّخون لكن لا أحد منهم يستحقّ (العمر/الورقة)
            elseif ($new === ($has ? $cur : 0) && !($contr && !$forced && $new > 0)) $skip = 'same';
            // 🚫 (2026-12-12 «في بعض موظفين ما بيطلعلون تعويض عائلي»): مَن أُطفئ احتسابه بملفّه أو زوجه يعمل (تعويض الزوجة) لا يشمله القرار — يظهر بلائحة «لا يشمله» مع السبب
            if ((int)($e["count_{$kind}_allowance"] ?? 1) !== 1) { $skip = 'off'; $new = $has ? $cur : 0; }
            elseif ($kind === 'spouse' && !empty($e['spouse_works'])) { $skip = 'spw'; $new = $has ? $cur : 0; }
            // 🔒 (2026-12-15 «اذا مش ماكد ما منحط»): خانة «الزوج يعمل؟» لم يؤكّدها أحد ⇒ لا تعويض زوجة بالقانون حتى تتأكّد (مَن يقبض اليوم يبقى على مبلغه)
            elseif ($kind === 'spouse' && empty($e['spouse_works_confirmed'])) { $skip = 'nc'; $new = $has ? $cur : 0; }
            // مدّة مكتوبة بملفّه لا تغطّي شهر القانون ⇒ المحرّك لن يدفع: يظهر مع السبب بدل وعدٍ لا يتحقّق
            elseif (!$has && !familyAllowanceMonthInWindow($e, $fmo, $fy, $kind)) { $skip = 'win'; $new = 0; }
            // تعويض مخزَّن (منقول) بلا مبلغ بملفّه: القانون لا يكتب فوقه — يُكتب مبلغه بملفّه أوّلاً (وإلا ضاع المخزَّن عند الحذف)
            elseif (!$has && isset($stored[$id]) && !familyAllowanceHasAny($e)) { $skip = 'imp'; $new = 0; }
            foreach (array_keys($chg[$kind]) as $ck) if ($ck > $key) { $notes[] = 'later'; break; }
            $plan[$id . ':' . $kind] = ['id' => $id, 'kind' => $kind, 'name' => function_exists('empFullNameAr') ? empFullNameAr($e) : trim(($e['first_name_ar'] ?? '') . ' ' . ($e['last_name_ar'] ?? '')),
                'name_fr' => function_exists('empFullNameFr') ? empFullNameFr($e) : '', 'type' => (string)$e['employee_type'], 'school_id' => (int)$e['school_id'], 'school' => (string)($e['school_ar'] ?: $e['school_fr']),
                'n' => $n, 'old' => $has ? $cur : 0, 'new' => $new, 'skip' => $skip, 'notes' => $notes, 'force' => ($contr && !$forced),
                'pc' => ($kind === 'children' ? max(0, (int)$rate) : null), 'kc' => $kc ? ['decl' => $nDecl, 'no_dob' => max($kc['no_dob'], $nDecl - $kc['dated'], 0), 'need' => $kc['need'], 'over' => $kc['over']] : null];
        }
    }
    return $plan;
}
/** سنوات الموظف الدراسية المخزَّنة من شهر القرار وطالع (لإعادة الحساب) */
function familyAllowanceDecisionYears(PDO $db, int $empId, int $key): array {
    $st = $db->prepare("SELECT DISTINCT school_year FROM monthly_salaries WHERE employee_id = ? AND (year * 12 + month) >= ? ORDER BY school_year"); $st->execute([$empId, $key]);
    return array_values(array_filter(array_map('strval', $st->fetchAll(PDO::FETCH_COLUMN)), fn($sy) => (bool)preg_match('/^\d{4}-\d{4}$/', $sy)));
}
/** اعتماد القرار: يكتب سطر التغيير عند كل (موظف، نوع) مختار من الخطّة، يعيد حساب سنواته من شهر القرار (المدفوع والسنة المقفلة لا يُمسّان)، ويسجّل القرار. */
function familyAllowanceDecisionApply(PDO $db, array $plan, ?array $onlyKeys, string $fromYm, ?int $childRate, ?int $spouseRate, array $cats, string $scopeLabel, string $who, ?string $applyYm = null, ?string $issuedYm = null, ?string $lawDate = null, bool $recordEmpty = false): array {
    if (!function_exists('recalcEmployeeYear')) require_once __DIR__ . '/payroll_calculator.php';   // 12/12: صفحة بلا الحاسبة كانت تكتب القرار ولا تعيد الحساب (بصمت)
    ensureFamilyAllowanceDateColumns();
    $out = ['applied' => 0, 'emps' => 0, 'recalc' => 0, 'locked' => 0, 'id' => 0];
    if (!preg_match('/^(\d{4})-(\d{2})$/', $fromYm, $fm)) return $out;
    $key = (int)$fm[1] * 12 + (int)$fm[2]; $applied = []; $byEmp = [];
    foreach ($plan as $k => $p) { if ($p['skip'] !== null) continue; if ($onlyKeys !== null && !in_array((string)$k, $onlyKeys, true)) continue; $byEmp[(int)$p['id']][] = $p; }
    foreach ($byEmp as $id => $list) {
        $rows = familyAllowanceChangesRows($id); $school = (int)$list[0]['school_id']; $force = false;
        foreach ($list as $p) {
            $prev = null; $prevPc = null;
            foreach ($rows as $i => $r) if ($r['kind'] === $p['kind'] && $r['from'] === $fromYm) { $prev = (int)$r['amt']; $prevPc = $r['pc'] ?? null; unset($rows[$i]); }
            $rows[] = ['kind' => $p['kind'], 'from' => $fromYm, 'amt' => (string)$p['new'], 'pc' => $p['pc'] ?? null];   // 👶 الأولاد: للولد الواحد ⇒ المبلغ يتبع عمر كل ولد شهراً بشهر
            $applied[] = ['id' => $id, 'kind' => $p['kind'], 'new' => (int)$p['new'], 'old' => (int)$p['old'], 'prev' => $prev, 'prev_pc' => $prevPc, 'force' => !empty($p['force'])];
            if (!empty($p['force'])) $force = true;
            $out['applied']++;
        }
        saveFamilyAllowanceChanges($db, $id, array_values($rows));
        if ($force) $db->prepare("UPDATE employees SET family_allowance_force = 1 WHERE id = ?")->execute([$id]);
        try { logAudit('family_allowance_decision', 'employees', $id, null, ['from' => $fromYm, 'rows' => array_map(fn($p) => [$p['kind'], $p['old'], $p['new']], $list), 'by' => $who]); } catch (Throwable $t) {}
        $out['emps']++;
        foreach (familyAllowanceDecisionYears($db, $id, $key) as $sy) {
            if (isSchoolYearLocked($school, $sy)) { $out['locked']++; continue; }
            try { if (recalcEmployeeYear($id, $sy) > 0) $out['recalc']++; } catch (Throwable $t) {}
        }
    }
    // 15/12/2026: صفحة القوانين تسجّل القانون ولو لم يكن ملفّ أحدٍ جاهزاً اليوم ($recordEmpty) — يطبَّق لكل واحد لحاله أوّل ما يكتمل ملفّه (familyAllowanceLawFollow)
    if ($applied || $recordEmpty) {
        $dFull = fn($v) => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$v) ? (string)$v : (preg_match('/^\d{4}-\d{2}$/', (string)$v) ? $v . '-01' : null);   // 📅 15/12/2026: تاريخ باليوم أو شهر (القديم)
        $db->prepare("INSERT INTO family_allowance_decisions (from_month, child_lbp, spouse_lbp, cats, scope_label, applied_json, n_emps, created_by, apply_from, issued_on, law_date) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)")
           ->execute([$fromYm . '-01', $childRate, $spouseRate, implode(',', $cats), mb_substr($scopeLabel, 0, 250), json_encode($applied), $out['emps'], $who,
                      (preg_match('/^\d{4}-\d{2}$/', (string)$applyYm) ? $applyYm : $fromYm) . '-01', $dFull($issuedYm), $dFull($lawDate)]);
        $out['id'] = (int)$db->lastInsertId();
    }
    return $out;
}
/** تراجع عن قرار: يرجّع عند كل موظف ما كان قبله (سطر القرار يُحذف أو يرجع لمبلغه السابق) — سطر عدّله المستخدم بعد القرار يبقى كما هو. */
function familyAllowanceDecisionUndo(PDO $db, int $decId, string $who): array {
    if (!function_exists('recalcEmployeeYear')) require_once __DIR__ . '/payroll_calculator.php';   // 12/12: صفحة بلا الحاسبة كانت تكتب القرار ولا تعيد الحساب (بصمت)
    ensureFamilyAllowanceDateColumns();
    $out = ['reverted' => 0, 'kept' => 0, 'emps' => 0, 'recalc' => 0, 'locked' => 0];
    $st = $db->prepare("SELECT * FROM family_allowance_decisions WHERE id = ? AND undone_at IS NULL"); $st->execute([$decId]); $d = $st->fetch(PDO::FETCH_ASSOC);
    if (!$d) return $out;
    $fromYm = substr((string)$d['from_month'], 0, 7); $key = (int)substr($fromYm, 0, 4) * 12 + (int)substr($fromYm, 5, 2);
    $byEmp = []; foreach ((array)json_decode((string)$d['applied_json'], true) as $a) if (is_array($a) && !empty($a['id'])) $byEmp[(int)$a['id']][] = $a;
    foreach ($byEmp as $id => $list) {
        $rows = familyAllowanceChangesRows($id); $touched = false; $unforce = false;
        foreach ($list as $a) {
            $hit = false; $aFrom = (isset($a['from']) && preg_match('/^\d{4}-\d{2}$/', (string)$a['from'])) ? (string)$a['from'] : $fromYm;   // سطر كتبته متابعة القانون لاحقاً (familyAllowanceLawFollow) له شهره
            foreach ($rows as $i => $r) if ($r['kind'] === $a['kind'] && $r['from'] === $aFrom && (int)$r['amt'] === (int)$a['new']) {
                if ($a['prev'] !== null) { $rows[$i]['amt'] = (string)(int)$a['prev']; $rows[$i]['pc'] = $a['prev_pc'] ?? null; } else unset($rows[$i]);
                $hit = true; $touched = true; $out['reverted']++;
            }
            if (!$hit) $out['kept']++;
            if (!empty($a['force'])) $unforce = true;
        }
        if ($touched) saveFamilyAllowanceChanges($db, $id, array_map(fn($r) => ['kind' => $r['kind'], 'from' => $r['from'], 'amt' => (string)$r['amt'], 'pc' => $r['pc'] ?? null], array_values($rows)));
        if ($unforce) $db->prepare("UPDATE employees SET family_allowance_force = 0 WHERE id = ?")->execute([$id]);
        if (!$touched && !$unforce) continue;
        $out['emps']++;
        try { logAudit('family_allowance_decision_undo', 'employees', $id, null, ['decision' => $decId, 'by' => $who]); } catch (Throwable $t) {}
        $school = (int)$db->query("SELECT school_id FROM employees WHERE id = " . (int)$id)->fetchColumn();
        $GLOBALS['msa_fam_refresh'][(int)$id] = $key;   // ↩️ 15/12/2026: مَن لم يبقَ بملفّه مبلغ ولا سطر تُعاد أشهره من شهر القانون (كانت تبقى على مبلغ القانون المحذوف)
        foreach (familyAllowanceDecisionYears($db, $id, $key) as $sy) {
            if (isSchoolYearLocked($school, $sy)) { $out['locked']++; continue; }
            try { if (recalcEmployeeYear($id, $sy) > 0) $out['recalc']++; } catch (Throwable $t) {}
        }
        unset($GLOBALS['msa_fam_refresh'][(int)$id]);
    }
    $db->prepare("UPDATE family_allowance_decisions SET undone_at = NOW(), undone_by = ? WHERE id = ?")->execute([$who, $decId]);
    return $out;
}
/**
 * ⚖️🔁 15/12/2026 («اذا انا حاطط قانون لازم القانون يطبق» + «اذا مش ماكد ما منحط» ⇒ بعد التأكيد يطلع له لحاله):
 * القانون الساري يلحق ملفّ الموظف. بعد أيّ تغيير بملفّه (تأكّدت خانة «الزوج يعمل؟»، تزوّج، زاد/نقص عدد الأولاد) يُكتب له سطر القانون الساري لفئته من **الشهر الحالي**
 * (الأشهر التي مرّت لا تُمسّ)، بنفس مسار الاعتماد (سطر تغيير شهري + إعادة حساب) ويُضاف لسجلّ القرار نفسه ⇒ «حذف» القانون يرجّعه أيضاً.
 * لا تمسّ مبلغاً لم يكتبه القانون نفسه (مبلغ الملفّ أو تعديل المدير بيده = استثناء يبقى)؛ المتعاقد الذي لا يقبض لا يدخل لحاله. بلا قانون ساري = لا شيء. يرجع عدد السطور المكتوبة.
 */
function familyAllowanceLawFollow(PDO $db, int $empId, string $who = ''): int {
    $n = 0;
    try {
        ensureFamilyAllowanceDateColumns();
        $ds = $db->query("SELECT * FROM family_allowance_decisions WHERE undone_at IS NULL ORDER BY COALESCE(apply_from, from_month), id")->fetchAll(PDO::FETCH_ASSOC);
        if (!$ds || $empId <= 0) return 0;
        $st = $db->prepare("SELECT employee_type, school_id FROM employees WHERE id = ? AND is_deleted = 0"); $st->execute([$empId]); $e = $st->fetch(PDO::FETCH_ASSOC);
        $cat = $e ? (['enseignant_titulaire' => 'titulaire', 'enseignant_contractuel' => 'contractuel', 'employe' => 'employe'][(string)$e['employee_type']] ?? '') : '';
        if ($cat === '') return 0;
        if (!function_exists('recalcEmployeeYear')) require_once __DIR__ . '/payroll_calculator.php';
        $now = date('Y-m'); $minKey = null;
        foreach ($ds as $d) {   // بترتيب تاريخ التطبيق: القانون الأحدث يكتب فوق الأقدم لنفس الشهر، والقانون القادم يُكتب من شهره
            if (!in_array($cat, array_filter(explode(',', (string)$d['cats'])), true)) continue;
            $child = $d['child_lbp'] !== null ? (int)$d['child_lbp'] : null;
            $spouse = $d['spouse_lbp'] !== null ? (int)$d['spouse_lbp'] : null;
            if ($child === null && $spouse === null) continue;
            $eng = max(substr((string)$d['from_month'], 0, 7), $now);
            $key = (int)substr($eng, 0, 4) * 12 + (int)substr($eng, 5, 2);
            if (isSchoolYearLocked((int)$e['school_id'], schoolYearOfMonth((int)substr($eng, 0, 4), (int)substr($eng, 5, 2)))) continue;
            $applied = (array)json_decode((string)$d['applied_json'], true); $mine = [];
            foreach ($applied as $a) if (is_array($a) && (int)($a['id'] ?? 0) === $empId) $mine[(string)$a['kind']] = (int)$a['new'];   // آخر مبلغ كتبه له هذا القانون
            $rows = familyAllowanceChangesRows($empId); $wrote = false; $force = false;
            foreach (familyAllowanceDecisionPlan($db, $eng, $child, $spouse, [$cat], ' AND e.id = ' . (int)$empId, []) as $p) {
                if ($p['skip'] !== null || in_array('later', $p['notes'], true)) continue;
                if (!empty($p['force'])) continue;   // متعاقد لا يقبض تعويضاً: لا يدخل لحاله — يُعلَّم باليد بمعاينة القانون
                // مبلغ لم يكتبه هذا القانون: لا يُنقَص أبداً لحاله، ولا يُمسّ إن كتبه المدير بيده بسطر من شهر القانون وطالع (استثناء). مبلغ ملفّه القديم الأقلّ من القانون يرتفع للقانون (كان ناقصه تاريخ/تأكيد فقط).
                if ($p['old'] > 0 && (!isset($mine[$p['kind']]) || $mine[$p['kind']] !== (int)$p['old'])) {
                    $gk = null; foreach ($rows as $r) if ($r['kind'] === $p['kind'] && $r['from'] <= $eng) $gk = max((string)$gk, (string)$r['from']);
                    if ($p['new'] < $p['old'] || ($gk !== null && $gk !== '' && $gk >= substr((string)$d['from_month'], 0, 7))) continue;
                }
                $prev = null; $prevPc = null;
                foreach ($rows as $i => $r) if ($r['kind'] === $p['kind'] && $r['from'] === $eng) { $prev = (int)$r['amt']; $prevPc = $r['pc'] ?? null; unset($rows[$i]); }
                $rows[] = ['kind' => $p['kind'], 'from' => $eng, 'amt' => (string)$p['new'], 'pc' => $p['pc'] ?? null];
                $applied[] = ['id' => $empId, 'kind' => $p['kind'], 'new' => (int)$p['new'], 'old' => (int)$p['old'], 'prev' => $prev, 'prev_pc' => $prevPc, 'force' => !empty($p['force']), 'from' => $eng];
                if (!empty($p['force'])) $force = true;
                $wrote = true; $n++;
            }
            if (!$wrote) continue;
            saveFamilyAllowanceChanges($db, $empId, array_values($rows));
            if ($force) $db->prepare("UPDATE employees SET family_allowance_force = 1 WHERE id = ?")->execute([$empId]);
            $ids = []; foreach ($applied as $a) if (is_array($a) && !empty($a['id'])) $ids[(int)$a['id']] = 1;
            $db->prepare("UPDATE family_allowance_decisions SET applied_json = ?, n_emps = ? WHERE id = ?")->execute([json_encode($applied), count($ids), (int)$d['id']]);
            try { logAudit('family_allowance_law_follow', 'employees', $empId, null, ['decision' => (int)$d['id'], 'from' => $eng, 'by' => $who]); } catch (Throwable $t) {}
            $minKey = $minKey === null ? $key : min($minKey, $key);
        }
        if ($minKey !== null) foreach (familyAllowanceDecisionYears($db, $empId, $minKey) as $sy) {
            if (isSchoolYearLocked((int)$e['school_id'], $sy)) continue;
            try { recalcEmployeeYear($empId, $sy); } catch (Throwable $t) {}
        }
    } catch (Throwable $t) { /* المتابعة لا تكسر حفظ الملفّ */ }
    return $n;
}
function familyAllowanceDecisionsList(PDO $db, int $limit = 30): array {
    ensureFamilyAllowanceDateColumns();
    try { return $db->query("SELECT id, from_month, apply_from, issued_on, law_date, child_lbp, spouse_lbp, cats, scope_label, n_emps, created_by, created_at, undone_at, undone_by FROM family_allowance_decisions ORDER BY id DESC LIMIT " . (int)$limit)->fetchAll(PDO::FETCH_ASSOC); } catch (Throwable $t) { return []; }
}

/** شرط SQL «له إعداد راتب» (المصدر الواحد): ملاك أو أساس محدّد أو قانون العمل */
function salaryConfigSql(string $prefix = 'e.'): string {
    ensureSalaryLaborLawColumn();
    return "({$prefix}employee_type = 'enseignant_titulaire' OR {$prefix}base_salary_usd > 0 OR {$prefix}contract_salary_lbp > 0 OR {$prefix}salary_labor_law = 1)";
}

function yearEmploymentFilter($schoolYear, $prefix = '') {
    if ($schoolYear === 'all' || !preg_match('/^(\d{4})-(\d{4})$/', (string)$schoolYear, $m)) {
        return ['', []];
    }
    // «موجود فعلاً بهذه السنة» = عنده راتب **فعلي (غير صفري)** بتلك السنة الدراسية،
    // **ولم يترك قبل بدايتها**. التارك يبقى ظاهراً في كل سنة عمل فيها حتى تاريخ تركه
    // (مثال: ترك 30-9-2026 → يظهر في 2025-2026 كاملة لأنه عمل فيها، ويختفي من 2026-2027
    // التي تبدأ 1-10-2026). ولرؤية كل السابقين يُستعمل «كل السنين» (بلا فلترة).
    // شرط القيمة>0 يستبعد الصفوف الصفرية (الأشباح).
    $yearStart = $m[1] . '-10-01'; // بداية السنة الدراسية (تشرين الأول)
    $yearEnd   = $m[2] . '-09-30'; // نهايتها (أيلول)
    $leftDate = leftDateSql($prefix); // 🚪 «الترك من الكل» وحده يُخرج الاسم (2026-09-18)
    // 🆕 (2026-09-23) «الأساتذة الجداد اللي بعتوا عاللينك وكبست موافق وما كمّلت الملف لازم يبيّنوا بالتقرير حتى بعرف مين ناقص»:
    //    مَن دخل المدرسة **ضمن هذه السنة الدراسية** (hire_date بين تشرين الأول وأيلول) هو من موظفيها ولو لم يُحسب له راتب بعد —
    //    فيظهر بكل اللوائح/التقارير/الكشوف مع شارة «ملف ناقص» (employeeFileGaps) بدل أن يختفي حتى يُكمَل ملفه.
    $sql = " AND ({$prefix}id IN (SELECT employee_id FROM monthly_salaries"
         . " WHERE school_year = ? AND (base_plus_echelon_lbp > 0 OR net_salary_lbp > 0 OR total_due_lbp > 0))"
         . " OR ({$prefix}hire_date BETWEEN ? AND ?))"
         . " AND {$leftDate} >= ?";
    return [$sql, [$schoolYear, $yearStart, $yearEnd, $yearStart]];
}

/**
 * 🆕 «ملف ناقص» (2026-09-23): موظفو السنة الدراسية الذين **لا راتب فعلياً لهم** بها (دخلوا عبر رابط الأستاذ الجديد
 * وكُبس «موافق» ولم يُكمَل إعدادهم المالي بعد). المصدر الواحد لكل الشارات والصفوف الملحقة بالتقارير.
 * يرجع مصفوفة id ⇒ true. مقيَّدة بنطاق المدرسة/المدارس المختارة عند الطلب ($schoolSql بـ alias e).
 */
function noSalaryYearEmployeeIds($db, $schoolYear, $schoolSql = '', $extraSql = '') {
    static $cache = [];
    if ($schoolYear === 'all' || !preg_match('/^\d{4}-\d{4}$/', (string)$schoolYear)) return [];
    $key = $schoolYear . '|' . $schoolSql . '|' . $extraSql;
    if (isset($cache[$key])) return $cache[$key];
    [$yf, $yp] = yearEmploymentFilter($schoolYear, 'e.');
    $out = [];
    try {
        $st = $db->prepare("SELECT e.id FROM employees e WHERE e.is_deleted = 0" . $yf . $schoolSql . $extraSql
            . " AND e.id NOT IN (SELECT employee_id FROM monthly_salaries WHERE school_year = ? AND (base_plus_echelon_lbp > 0 OR net_salary_lbp > 0 OR total_due_lbp > 0))");
        $st->execute(array_merge($yp, [$schoolYear]));
        foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $id) $out[(int)$id] = true;
    } catch (Exception $e) { /* لا نُعطّل التقرير */ }
    return $cache[$key] = $out;
}

/**
 * 🆕 نواقص ملف الموظف (2026-09-23): تُرجع لائحة بالمعلومات الأساسية الناقصة **فقط لمن لا راتب له بالسنة** (الملف غير مكتمل)،
 * وإلا مصفوفة فارغة — فلا تظهر شارات على الملفات المكتملة. أوّل بند دائماً «الراتب/الإعداد المالي».
 */
function employeeFileGaps($e, $db, $schoolYear) {
    $noSal = noSalaryYearEmployeeIds($db, $schoolYear);
    if (!isset($noSal[(int)($e['id'] ?? 0)])) return [];
    $gaps = ['الراتب غير محسوب (الإعداد المالي)'];
    if (empty($e['birth_date']) || $e['birth_date'] === '0000-00-00') $gaps[] = 'تاريخ الولادة';
    if (trim((string)($e['father_name_ar'] ?? '')) === '' && trim((string)($e['father_name_fr'] ?? '')) === '') $gaps[] = 'اسم الأب';   // 👨 (2026-10-27) نماذج الضمان تطلبه
    if (((int)($e['cnss_subject'] ?? 1)) === 1 && !hasNssfNumber($e['nssf_number'] ?? '')) $gaps[] = 'رقم الضمان';
    if (((int)($e['tax_subject'] ?? 1)) === 1 && trim((string)($e['finance_ministry_number'] ?? '')) === '') $gaps[] = 'رقم المالية';
    if (($e['employee_type'] ?? '') !== 'employe' && trim((string)($e['diploma'] ?? '')) === '') $gaps[] = 'الشهادة';
    if (trim((string)($e['social_status'] ?? '')) === '') $gaps[] = 'الوضع العائلي';
    if (trim((string)($e['phone1'] ?? '')) === '' && trim((string)($e['phone2'] ?? '')) === '') $gaps[] = 'الهاتف';
    return $gaps;
}

/** 🆕 شارة «ملف ناقص / Dossier incomplet» بجانب الاسم (بكل اللوائح والكشوف) — فارغة إن كان الملف مكتملاً. */
function incompleteFileBadge($e, $db, $schoolYear, $withLink = true) {
    $gaps = employeeFileGaps($e, $db, $schoolYear);
    if (!$gaps) return '';
    $title = 'ناقص: ' . implode(' · ', $gaps);
    $html = '<span class="badge badge-warning incomplete-badge" title="' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '" style="white-space:nowrap">⚠️ Dossier incomplet / ملف ناقص</span>';
    if ($withLink && function_exists('canEdit') && canEdit()) { // كبسة على الشارة = فتح الملف لإكماله
        $html = '<a href="' . BASE_URL . 'pages/employees.php?action=edit&id=' . (int)$e['id'] . '" style="text-decoration:none" title="' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '">' . $html . '</a>';
    }
    return $html;
}

/**
 * 🆕 (2026-09-23 «حدّ اسمهم بتحطّ مش كامل الملف، وجديد إذا جديد») شارات الاسم الموحّدة بكل التقارير واللوائح:
 * «🆕 Nouveau / جديد» لمن دخل المدرسة ضمن السنة الدراسية المعروضة (hire_date بين 1/10 و30/9) + «⚠️ ملف ناقص» لمن لا راتب له بها.
 * يقبل صفّ موظف (id) أو صفّ راتب شهري (employee_id) — يكمّل بيانات الموظف من كاش عند الحاجة.
 */
function employeeRowCached($db, int $id): ?array {
    static $c = [];
    static $bulk = false;
    if (!$bulk && !array_key_exists($id, $c) && msaLookupOn()) { // 🚀 تحميل جماعي مرّة واحدة بالطلب (GET) — كان سؤالاً لكل صفّ بالجدول (399 بالرواتب الشهرية)
        $bulk = true;
        try { foreach ($db->query("SELECT * FROM employees")->fetchAll(PDO::FETCH_ASSOC) as $br) { $bid = (int)$br['id']; if (!array_key_exists($bid, $c)) $c[$bid] = $br; } } catch (Throwable $e) {}
    }
    if (!array_key_exists($id, $c)) { try { $c[$id] = $db->query("SELECT * FROM employees WHERE id = " . $id)->fetch(PDO::FETCH_ASSOC) ?: null; } catch (Exception $e) { $c[$id] = null; } }
    return $c[$id];
}
function isNewHireInYear($e, $schoolYear): bool {
    if (!preg_match('/^(\d{4})-(\d{4})$/', (string)$schoolYear, $m)) return false;
    $h = (string)($e['hire_date'] ?? '');
    return $h !== '' && $h !== '0000-00-00' && $h >= $m[1] . '-10-01' && $h <= $m[2] . '-09-30';
}
function empBadges($r, $db, $schoolYear, $withLink = true): string {
    $id = (int)($r['id'] ?? ($r['employee_id'] ?? 0));
    if (!$id) return '';
    $e = (isset($r['hire_date']) && isset($r['employee_type']) && isset($r['id'])) ? $r : employeeRowCached($db, $id);
    if (!$e) return '';
    $h = '';
    if (isNewHireInYear($e, $schoolYear)) $h .= ' <span class="badge badge-info new-badge" title="دخل المدرسة ' . htmlspecialchars(formatDate($e['hire_date']), ENT_QUOTES, 'UTF-8') . '" style="white-space:nowrap">🆕 Nouveau / جديد</span>';
    $inc = incompleteFileBadge($e, $db, $schoolYear, $withLink);
    if ($inc !== '') $h .= ' ' . $inc;
    return $h;
}
function empBadgesText($r, $db, $schoolYear): string {
    $id = (int)($r['id'] ?? ($r['employee_id'] ?? 0));
    if (!$id) return '';
    $e = (isset($r['hire_date']) && isset($r['employee_type']) && isset($r['id'])) ? $r : employeeRowCached($db, $id);
    if (!$e) return '';
    $t = '';
    if (isNewHireInYear($e, $schoolYear)) $t .= ' (جديد)';
    if (employeeFileGaps($e, $db, $schoolYear)) $t .= ' (ملف ناقص)';
    return $t;
}

/** 🆕 نصّ النواقص للتصدير (Excel/Word) والطباعة: «ملف ناقص: الراتب · رقم الضمان» أو فارغ. */
function incompleteFileText($e, $db, $schoolYear) {
    $gaps = employeeFileGaps($e, $db, $schoolYear);
    return $gaps ? ('ملف ناقص: ' . implode(' · ', $gaps)) : '';
}

/**
 * 🆕 تقرير «الأساتذة الجدد / Nouveaux enseignants» (2026-09-23 — «بدي تقرير اسمه الأساتذة الجداد وفيه ملاحظة مين مكمّل ملفه المالي
 * ومين لا، وأكيد يكون فيه كامل المعلومات عن ملفه»):
 * كل من دخل المدرسة ضمن السنة الدراسية (hire_date بين 1/10 و30/9) بنطاق المدارس/الفئة المختارة، ولكل واحد:
 *   via_link/submitted_at = وصل عبر رابط الأستاذ الجديد (info_submissions is_new_teacher) أم أُدخل يدوياً،
 *   fin_ok = له راتب محسوب فعلاً بالسنة (الملف المالي مكتمل) — وإلا fin_note بالنواقص (employeeFileGaps)،
 *   last_salary = آخر شهر محسوب بالسنة (أساس/إضافي/نقل للمكتمل).
 * المصدر الواحد للشاشة والتصدير.
 */
function newTeachersReportRows($db, $schoolYear, $schoolSql = '', $extraSql = '') {
    if (!preg_match('/^(\d{4})-(\d{4})$/', (string)$schoolYear, $m)) return [];
    $from = $m[1] . '-10-01'; $to = $m[2] . '-09-30';
    $st = $db->prepare("SELECT e.* FROM employees e WHERE e.is_deleted = 0 AND e.hire_date BETWEEN ? AND ?" . $schoolSql . $extraSql . "
        ORDER BY e.school_id, FIELD(e.employee_type,'enseignant_titulaire','enseignant_contractuel','employe'), e.hire_date,
                 COALESCE(NULLIF(e.first_name_ar,''),e.first_name_fr), COALESCE(NULLIF(e.last_name_ar,''),e.last_name_fr)");
    $st->execute([$from, $to]);
    $rows = $st->fetchAll(PDO::FETCH_ASSOC);
    if (!$rows) return [];
    $ids = array_map(fn($r) => (int)$r['id'], $rows); $in = implode(',', $ids);
    $noSal = noSalaryYearEmployeeIds($db, $schoolYear, $schoolSql, $extraSql);
    $sub = [];
    try { foreach ($db->query("SELECT employee_id, MAX(submitted_at) s FROM info_submissions WHERE is_new_teacher = 1 AND employee_id IN ($in) GROUP BY employee_id") as $x) $sub[(int)$x['employee_id']] = $x['s']; } catch (Exception $e) {}
    $base = [];
    try {
        foreach ($db->query("SELECT ms.* FROM monthly_salaries ms
            JOIN (SELECT employee_id, MAX(year*12+month) ym FROM monthly_salaries WHERE school_year = " . $db->quote($schoolYear) . " AND employee_id IN ($in) AND (base_plus_echelon_lbp > 0 OR net_salary_lbp > 0 OR total_due_lbp > 0) GROUP BY employee_id) lt
              ON lt.employee_id = ms.employee_id AND ms.year*12+ms.month = lt.ym") as $b) $base[(int)$b['employee_id']] = $b;
    } catch (Exception $e) {}
    foreach ($rows as &$r) {
        $id = (int)$r['id'];
        $r['via_link'] = isset($sub[$id]); $r['submitted_at'] = $sub[$id] ?? null;
        $r['fin_ok'] = !isset($noSal[$id]);
        $r['gaps'] = $r['fin_ok'] ? [] : employeeFileGaps($r, $db, $schoolYear);
        $r['fin_note'] = $r['fin_ok'] ? '✅ الملف المالي مكتمل — الراتب محسوب / Dossier financier complet'
                                      : '❌ الملف المالي غير مكتمل — لا راتب محسوب / Dossier financier incomplet' . (count($r['gaps']) > 1 ? ' — ناقص أيضاً: ' . implode(' · ', array_slice($r['gaps'], 1)) : '');
        $r['last_salary'] = $base[$id] ?? null;
    }
    unset($r);
    return $rows;
}

/**
 * 🆕 أعمدة تقرير الأساتذة الجدد — «كامل المعلومات عن ملفه» (نصّ خالص للشاشة والتصدير معاً).
 * كل عمود: [المفتاح => [العنوان عربي / فرنسي, دالة النصّ, عرض التصدير]].
 */
function newTeachersReportCols(): array {
    $t = fn($v) => trim((string)$v);
    $d = fn($v) => ($v && $v !== '0000-00-00') ? formatDate($v) : '';
    $lbp = fn($v) => ((float)$v) != 0 ? number_format((float)$v) : '';
    return [
        'code'     => ['الرقم / Code', fn($r) => $t($r['employee_code'] ?? ''), 9],
        'name_fr'  => ['الاسم / Nom', fn($r) => $t(($r['first_name_fr'] ?? '') . ' ' . ($r['last_name_fr'] ?? '')), 22],
        'name_ar'  => ['الاسم بالعربي / Nom (ar)', fn($r) => $t(($r['first_name_ar'] ?? '') . ' ' . ($r['last_name_ar'] ?? '')), 20],
        // 🛡️ (2026-10-27 «أوّل شي بالتقرير: إذا عندهم رقم ضمان، وإذا يخضع للضمان أو لا») — العمودان مباشرة بعد الاسم
        'cnss_subj'=> ['يخضع للضمان / Soumis à la CNSS', fn($r) => ((int)($r['cnss_subject'] ?? 1)) === 1 ? 'نعم / Oui' : 'لا / Non', 12],
        'nssf'     => ['عنده رقم ضمان؟ / N° CNSS', fn($r) => hasNssfNumber($r['nssf_number'] ?? '') ? '✅ عنده رقم: ' . cnssWithBirthYear($r['nssf_number'], $r['birth_date'] ?? '', '') : (((int)($r['cnss_subject'] ?? 1)) === 1 ? '❌ ما عنده رقم' : '❌ ما عنده رقم (لا يخضع)'), 20],
        'type'     => ['الفئة / Catégorie', fn($r) => employeeTypeLabel($r['employee_type']) . (($r['employee_type'] ?? '') === 'employe' && $t($r['job_title'] ?? '') !== '' ? ' — ' . jobTitleLabel($r['job_title'], 'ar') : ''), 16],
        'hire'     => ['دخول المدرسة / Embauche', fn($r) => $d(shownHireDate($r)), 12], // 👁️ المعروض
        'titul'    => ['دخول الملاك / Titularisation', fn($r) => $d(shownTitularizationDate($r)), 12],
        'source'   => ['المصدر / Source', fn($r) => !empty($r['via_link']) ? ('عبر الرابط / Via le lien' . (!empty($r['submitted_at']) ? ' ' . $d(substr($r['submitted_at'], 0, 10)) : '')) : 'إدخال يدوي / Saisie manuelle', 16],
        'mother'   => ['اسم الأم / Mère', fn($r) => $t(($r['mother_first_name'] ?? '') . ' ' . ($r['mother_last_name'] ?? '')), 14],
        'birth'    => ['الولادة / Naissance', fn($r) => $t($d($r['birth_date'] ?? '') . ' ' . ($r['birth_place'] ?? '')), 16],
        'nat'      => ['الجنسية / Nationalité', fn($r) => $t(natLabel($r['nationality'] ?? '', $r['gender'] ?? '')), 10],
        'social'   => ['الوضع العائلي / Famille', fn($r) => $t($r['social_status'] ?? '') !== '' ? socialStatusLabel($r['social_status'], 'ar') . ' — الأولاد: ' . (int)($r['number_of_children'] ?? 0) : '', 18],
        'address'  => ['السكن / Adresse', fn($r) => $t(implode(' ', array_filter([$r['gouvernorat'] ?? '', $r['district'] ?? '', $r['ville'] ?? '', $r['quartier'] ?? '', $r['rue'] ?? '', $r['immeuble'] ?? '', $r['etage'] ?? '']))), 24],
        'phone'    => ['الهاتف / Tél.', fn($r) => implode(' / ', array_filter([$t($r['phone1'] ?? ''), $t($r['phone2'] ?? '')])), 16],
        'email'    => ['Email', fn($r) => $t($r['email'] ?? ''), 20],
        'diploma'  => ['الشهادة / Diplôme', fn($r) => $t($r['diploma'] ?? '') !== '' ? strip_tags((string)diplomaLabel($r['diploma'], 'ar')) : '', 18],
        'subjects' => ['المواد / Matières', fn($r) => $t($r['subjects_taught'] ?? ''), 18],
        'classes'  => ['الصفوف / Classes', fn($r) => $t($r['classes_taught'] ?? '') !== '' ? $t(strip_tags((string)classLevelNames($r['classes_taught']))) : '', 18],
        'niveau'   => ['المرحلة / Niveau', fn($r) => $t($r['niveau_scolaire'] ?? ''), 12],
        'hours'    => ['ساعات/أيام بالأسبوع / Heures-jours', fn($r) => $t(nfc((float)($r['hours_per_week'] ?? 0), 1, true) . ' س / ' . (int)($r['days_per_week'] ?? 0) . ' ي'), 12],
        'grade'    => ['الدرجة / Échelon', fn($r) => $t(gradeDisplay($r)), 8],
        'mof'      => ['رقم المالية / N° MOF', fn($r) => ((int)($r['tax_subject'] ?? 1)) === 1 ? ($t($r['finance_ministry_number'] ?? '') !== '' ? $t($r['finance_ministry_number']) : '⚠️ ناقص') : 'لا يخضع', 14],
        'caisse'   => ['رقم الصندوق / N° Caisse', fn($r) => empEocSubjectNow($r) ? ($t($r['caisse_number'] ?? '') !== '' ? $t($r['caisse_number']) : '⚠️ ناقص') : ($t($r['caisse_number'] ?? '') !== '' ? $t($r['caisse_number']) : 'لا يخضع'), 12],
        'setup'    => ['الإعداد المالي بالملف / Paramétrage', function ($r) use ($t, $lbp) {
            $mode = $t($r['salary_input_mode'] ?? '');
            if (($r['employee_type'] ?? '') === 'enseignant_titulaire') return 'ملاك — السلسلة حسب الدرجة';
            // المبلغ الفعلي أولاً (وضع الإدخال وحده لا يكفي: «دولار» بصفر = لا أساس)
            if ((float)($r['base_salary_usd'] ?? 0) > 0) return 'أساس بالدولار: ' . nfc((float)$r['base_salary_usd'], 2) . ' $';
            if ((float)($r['contract_salary_lbp'] ?? 0) > 0) return 'أساس بالليرة: ' . $lbp($r['contract_salary_lbp']) . ' ل.ل';
            if ((float)($r['base_salary_lbp_percent'] ?? 0) > 0) return 'نسبة من السلسلة: ' . nfc((float)$r['base_salary_lbp_percent'], 2, true) . '٪';
            if (!empty($r['fin_ok'])) return 'راتب مخزّن بالأشهر (منقول — بلا أساس بالملف)'; // منقول بالمليم: الأساس بالأشهر لا بالإعداد
            return '⚠️ لا أساس بالملف';
        }, 20],
        'base'     => ['أساس آخر شهر محسوب / Base', fn($r) => !empty($r['last_salary']) ? $lbp($r['last_salary']['base_plus_echelon_lbp'] ?? 0) : '', 14],
        'extra'    => ['الأجر الإضافي / Supplément', fn($r) => !empty($r['last_salary']) ? $lbp(extraWageLbp($r['last_salary'])) : '', 14],
        'transport'=> ['تعويض النقل / Transport', fn($r) => !empty($r['last_salary']) ? $lbp($r['last_salary']['transport_lbp'] ?? 0) : '', 12],
        'net'      => ['الصافي آخر شهر / Net', fn($r) => !empty($r['last_salary']) ? $lbp($r['last_salary']['net_salary_lbp'] ?? 0) : '', 14],
        'note'     => ['ملاحظة — الملف المالي / Note — dossier financier', fn($r) => $r['fin_note'] ?? '', 60],
    ];
}

/**
 * 🩹 شفاء مرّة واحدة (2026-09-23): الأساتذة الجدد الذين وُوفق عليهم من الرابط بعد فتح 2026-2027 دُفعوا إلى 2027-2028 (القاعدة القديمة
 * «الجديد لا يدخل على السنة الجارية» والفورم لم يعرض إلا السنة التالية) — شربل عرب #1000021، بيرلا ضومط #1000022، عبد القادر الحجار #1000023.
 * الشرط: أُنشئ من الرابط بين فتح السنة و2026-09-24، سنة الفورم = سنة البرنامج+1، hire_date = 1/10 من تلك السنة، لا شهر مدفوع.
 * الأثر: hire_date ← 1/10 سنة البرنامج، بنوده ← سنة البرنامج، أشهره غير المدفوعة بالسنة التالية تُحذف، ويُحسب على سنة البرنامج. يُسجَّل بالمخالفات والتدقيق.
 */
function healLinkEntryYear20260923(): void {
    $flag = 'heal_link_entry_year_20260923';
    try {
        if (strpos((string)getSetting($flag, ''), 'done') === 0) return;
        $db = getDB();
        if ($db->inTransaction()) return;
        require_once __DIR__ . '/payroll_calculator.php';
        $cur = currentSchoolYear(); if (!preg_match('/^(\d{4})-\d{4}$/', $cur, $m)) return;
        $next = ((int)$m[1] + 1) . '-' . ((int)$m[1] + 2);
        $st = $db->prepare("SELECT e.id, e.school_id, e.first_name_ar, e.last_name_ar, e.first_name_fr, e.last_name_fr, s.applied_at
                            FROM employees e JOIN info_submissions s ON s.employee_id = e.id AND s.is_new_teacher = 1 AND s.status = 'applied'
                            WHERE e.is_deleted = 0 AND e.hire_date = ? AND s.applied_at >= '2026-09-12' AND s.applied_at < '2026-09-24'
                              AND JSON_UNQUOTE(JSON_EXTRACT(s.data, '$.entry_school_year')) = ?
                              AND NOT EXISTS (SELECT 1 FROM monthly_salaries ms WHERE ms.employee_id = e.id AND COALESCE(ms.is_paid,0) = 1)");
        $st->execute([substr($next, 0, 4) . '-10-01', $next]);
        $rows = $st->fetchAll(PDO::FETCH_ASSOC);
        $n = 0; $names = [];
        foreach ($rows as $e) {
            $id = (int)$e['id'];
            if (isSchoolYearLocked((int)$e['school_id'], $cur)) continue;
            $db->prepare("UPDATE employees SET hire_date = ?, payment_months_per_year = 12 WHERE id = ?")->execute([substr($cur, 0, 4) . '-10-01', $id]);
            $db->prepare("UPDATE employee_bonuses SET school_year = ? WHERE employee_id = ? AND school_year = ?")->execute([$cur, $id, $next]);
            $db->prepare("DELETE FROM monthly_salaries WHERE employee_id = ? AND school_year = ? AND COALESCE(is_paid,0) = 0")->execute([$id, $next]);
            $months = 0; try { $months = (int)recalcEmployeeYear($id, $cur); } catch (Throwable $t) {}
            $nm = trim($e['first_name_ar'] . ' ' . $e['last_name_ar']) ?: trim($e['first_name_fr'] . ' ' . $e['last_name_fr']);
            $names[] = $nm; $n++;
            try { complianceLogAuto($db, 'ghost_add', $id, $cur, $nm, 'وُوفق عليه من الرابط بعد فتح ' . $cur . ' فدُفع خطأً إلى ' . $next . ' (الفورم لم يعرض السنة الحالية)', 'دخوله 1/10 من ' . $cur . ' وبنوده وحسابه عليها', 'صُحِّح تلقائياً — حُسب ' . $months . ' شهراً على ' . $cur . ' (شفاء 2026-09-23)'); } catch (Throwable $t) {}
            try { logAudit('heal_link_entry_year', 'employees', $id, ['hire_date' => substr($next, 0, 4) . '-10-01'], ['hire_date' => substr($cur, 0, 4) . '-10-01', 'sy' => $cur, 'months' => $months]); } catch (Throwable $t) {}
        }
        setSetting($flag, 'done ' . date('Y-m-d H:i') . " ($n: " . implode('، ', $names) . ')');
    } catch (Throwable $e) { try { setSetting($flag, 'err: ' . mb_substr($e->getMessage(), 0, 150)); } catch (Throwable $t) {} }
}

/**
 * 🩹 شفاء مرّة واحدة (2026-09-23 «ليش حطّيتهن بالكوفان؟ هودي بالمدرسة»): بيرلا ضومط #1000022 وعبد القادر الحجار #1000023 دخلا من رابط
 * «دير سيدة البشارة – جون» (9) بينما هما أستاذان بـ«مدرسة سيدة البشارة» (5) ⇒ نقل ملفيهما وأشهرهما وطلبيهما إلى المدرسة 5 (إن كانا بـ9 ولا شهر مدفوع).
 * + (قراره «أكيد بالمدرسة حطّهن») ايليو زعرور #1000014 وأحمد بصبوص #1000015 من رابط الدير نفسه (تموز) ⇒ إلى المدرسة 5 أيضاً.
 */
function healJounSchoolMove20260923(): void {
    $flag = 'heal_joun_school_move_20260923b'; // b = «أكيد بالمدرسة حطّهن»: ايليو زعرور وأحمد بصبوص أيضاً
    try {
        if (strpos((string)getSetting($flag, ''), 'done') === 0) return;
        $db = getDB();
        if ($db->inTransaction()) return;
        $ok5 = (int)$db->query("SELECT COUNT(*) FROM schools WHERE id = 5 AND is_deleted = 0 AND name_ar LIKE 'مدرسة سيدة البشارة%'")->fetchColumn();
        if (!$ok5) { setSetting($flag, 'done ' . date('Y-m-d H:i') . ' (المدرسة 5 ليست مدرسة سيدة البشارة — لا شيء)'); return; }
        $n = 0; $names = [];
        foreach ([1000022, 1000023, 1000014, 1000015] as $id) {
            $e = $db->query("SELECT id, school_id, first_name_ar, last_name_ar FROM employees WHERE id = $id AND is_deleted = 0")->fetch(PDO::FETCH_ASSOC);
            if (!$e || (int)$e['school_id'] !== 9) continue;
            if ((int)$db->query("SELECT COUNT(*) FROM monthly_salaries WHERE employee_id = $id AND COALESCE(is_paid,0) = 1")->fetchColumn() > 0) continue;
            $db->exec("UPDATE employees SET school_id = 5 WHERE id = $id");
            $db->exec("UPDATE monthly_salaries SET school_id = 5 WHERE employee_id = $id");
            try { $db->exec("UPDATE info_submissions SET school_id = 5 WHERE employee_id = $id"); } catch (Throwable $t) {}
            $nm = trim($e['first_name_ar'] . ' ' . $e['last_name_ar']); $names[] = $nm; $n++;
            try { logAudit('heal_school_move', 'employees', $id, ['school_id' => 9], ['school_id' => 5, 'why' => 'دخل من رابط الدير وهو أستاذ بالمدرسة (قراره 2026-09-23)']); } catch (Throwable $t) {}
            try { complianceLogAuto($db, 'ghost_add', $id, currentSchoolYear(), $nm, 'أُنشئ ملفه بدير سيدة البشارة – جون (رابط الدير) وهو أستاذ بمدرسة سيدة البشارة', 'نقل الملف والأشهر إلى مدرسة سيدة البشارة', 'صُحِّح تلقائياً — نُقل إلى مدرسة سيدة البشارة (شفاء 2026-09-23)'); } catch (Throwable $t) {}
        }
        setSetting($flag, 'done ' . date('Y-m-d H:i') . " ($n: " . implode('، ', $names) . ')');
    } catch (Throwable $e) { try { setSetting($flag, 'err: ' . mb_substr($e->getMessage(), 0, 150)); } catch (Throwable $t) {} }
}

/**
 * 🩹 شفاء مرّة واحدة (2026-09-23 أحمد بصبوص #1000015 بجون: «حطّيت أساس 400 $ وحفظت ثم صفّرته وحطّيت 400 $ إضافياً — البطاقة بقيت على الأساس القديم»):
 * الداخلون بسنة البرنامج الحالية (لا أشهر منقولة لهم) بلا أساس بالملف لكن أشهر السنة الحالية بأساس > 0 ⇒ يُعاد حسابهم (الأساس 0 + علاواتهم).
 */
function healNewHireZeroBase20260923(): void {
    $flag = 'heal_newhire_zero_base_20260923';
    try {
        if (strpos((string)getSetting($flag, ''), 'done') === 0) return;
        $db = getDB();
        if ($db->inTransaction()) return;
        require_once __DIR__ . '/payroll_calculator.php';
        ensureSalaryLaborLawColumn();
        $sy = currentSchoolYear(); if (!preg_match('/^(\d{4})-\d{4}$/', $sy, $m)) return;
        $st = $db->prepare("SELECT e.id, e.school_id, e.first_name_ar, e.last_name_ar FROM employees e
                            WHERE e.is_deleted = 0 AND e.employee_type <> 'enseignant_titulaire' AND e.hire_date >= ?
                              AND COALESCE(e.base_salary_usd,0) = 0 AND COALESCE(e.contract_salary_lbp,0) = 0 AND COALESCE(e.salary_labor_law,0) = 0
                              AND EXISTS (SELECT 1 FROM monthly_salaries ms WHERE ms.employee_id = e.id AND ms.school_year = ? AND ms.base_plus_echelon_lbp > 0 AND COALESCE(ms.is_paid,0) = 0)");
        $st->execute([$m[1] . '-10-01', $sy]);
        $n = 0; $names = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $e) {
            if (isSchoolYearLocked((int)$e['school_id'], $sy)) continue;
            $months = 0; try { $months = (int)recalcEmployeeYear((int)$e['id'], $sy); } catch (Throwable $t) {}
            $nm = trim($e['first_name_ar'] . ' ' . $e['last_name_ar']); $names[] = $nm; $n++;
            try { logAudit('heal_newhire_zero_base', 'employees', (int)$e['id'], null, ['sy' => $sy, 'months' => $months]); } catch (Throwable $t) {}
            try { complianceLogAuto($db, 'ghost_add', (int)$e['id'], $sy, $nm, 'صُفِّر أساسه من ملفه لكن أشهره بقيت على الأساس القديم (صمام المنقولين)', 'إعادة حساب السنة بأساس 0 + علاواته', 'صُحِّح تلقائياً — حُسب ' . $months . ' شهراً (شفاء 2026-09-23)'); } catch (Throwable $t) {}
        }
        setSetting($flag, 'done ' . date('Y-m-d H:i') . " ($n: " . implode('، ', $names) . ')');
    } catch (Throwable $e) { try { setSetting($flag, 'err: ' . mb_substr($e->getMessage(), 0, 150)); } catch (Throwable $t) {} }
}

/**
 * 🆕 صفوف الملفات الناقصة (2026-09-23) للإلحاق بالتقارير/اللوحة: موظفو السنة بلا راتب محسوب، مرتّبون كالكشوف
 * (المدرسة ← الفئة ← الاسم). $schoolSql/$extraSql بـ alias e (مثل $schoolSqlEmp و$empTypeSql).
 */
function incompleteEmployeesRows($db, $schoolYear, $schoolSql = '', $extraSql = '') {
    $ids = noSalaryYearEmployeeIds($db, $schoolYear, $schoolSql, $extraSql);
    if (!$ids) return [];
    $in = implode(',', array_map('intval', array_keys($ids)));
    try {
        return $db->query("SELECT e.* FROM employees e WHERE e.id IN ($in)
            ORDER BY e.school_id, FIELD(e.employee_type,'enseignant_titulaire','enseignant_contractuel','employe'),
                     COALESCE(NULLIF(e.first_name_ar,''),e.first_name_fr), COALESCE(NULLIF(e.last_name_ar,''),e.last_name_fr)")->fetchAll(PDO::FETCH_ASSOC);
    } catch (Exception $e) { return []; }
}

/**
 * 🚪🔴 (2026-12-06 — الماس فرح/الفرزل: تركت 30/11/2026 وبقيت رواتب كانون الأول ⇒ أيلول مخزّنة؛ بكلماته «هيدا خطأ أساسي بالبرنامج»، وللمرّة
 * الثالثة بعد 3/10 و27/11: «من تاريخ الترك ببطّل في راتب»): **المصدر الواحد** — أيّ شهر **غير مدفوع** يبدأ بعد تاريخ الترك (من الكل) يُشال
 * لحاله: عند حفظ تاريخ الترك (pruneSalariesAfterDeparture) ومن الكاشف الدائم (healLeaverPhantomRows) لكل المدارس.
 * لا يُمسّ: الشهر المدفوع (يبقى بالفحص الرسمي «تارك عنده رواتب بعد تركه» ليقرّر هو)، شهر تعويض نهاية الخدمة، وسنة مقفلة لمدرسته.
 * نسخة عن كل صفّ قبل شيله بـ_ms_bk_afterleft_auto + سجلّ. $empId = 0 ⇒ الجميع. يُرجع عدد الصفوف المشالة.
 */
function pruneRowsAfterLeaveDate(PDO $db, int $empId = 0): int {
    $n = 0;
    try {
        $ld = leftDateSql('e.');
        $rows = $db->query("SELECT ms.id, ms.employee_id, ms.school_id, ms.school_year, DATE($ld) ld FROM monthly_salaries ms JOIN employees e ON e.id = ms.employee_id
            WHERE e.is_deleted = 0 AND $ld < '9999-12-31' AND COALESCE(ms.is_paid, 0) = 0 AND COALESCE(ms.is_indemnity_month, 0) = 0
              AND STR_TO_DATE(CONCAT(ms.year,'-',ms.month,'-01'),'%Y-%m-%d') > $ld" . ($empId > 0 ? " AND e.id = " . (int)$empId : ''))->fetchAll(PDO::FETCH_ASSOC);
        if (!$rows) return 0;
        $ids = []; $byEmp = []; $lock = [];
        foreach ($rows as $r) {
            $k = (int)$r['school_id'] . '|' . $r['school_year'];
            if (!isset($lock[$k])) $lock[$k] = function_exists('isSchoolYearLocked') && isSchoolYearLocked((int)$r['school_id'], (string)$r['school_year']);
            if ($lock[$k]) continue;
            $ids[] = (int)$r['id']; $byEmp[(int)$r['employee_id']] = ['left' => $r['ld'], 'n' => ($byEmp[(int)$r['employee_id']]['n'] ?? 0) + 1];
        }
        if (!$ids) return 0;
        $db->exec("CREATE TABLE IF NOT EXISTS _ms_bk_afterleft_auto LIKE monthly_salaries");
        $in = implode(',', $ids);
        $db->exec("INSERT IGNORE INTO _ms_bk_afterleft_auto SELECT * FROM monthly_salaries WHERE id IN ($in)");
        if ((int)$db->query("SELECT COUNT(*) FROM _ms_bk_afterleft_auto WHERE id IN ($in)")->fetchColumn() !== count($ids)) return 0;   // بلا نسخة كاملة لا شيل
        $n = (int)$db->exec("DELETE FROM monthly_salaries WHERE id IN ($in) AND COALESCE(is_paid, 0) = 0");
        foreach ($byEmp as $eid => $x) { try { logAudit('prune_after_leave_date', 'monthly_salaries', $eid, null, ['left' => $x['left'], 'deleted' => $x['n'], 'backup' => '_ms_bk_afterleft_auto']); } catch (Throwable $e) {} }
        if ($n > 0 && function_exists('msaLookupFlush')) msaLookupFlush();
    } catch (Throwable $e) { /* لا نكسر الحفظ/الصفحة */ }
    return $n;
}

// 🩹 شفاء ذاتي: احذف أيّ راتب شهري يقع في سنة دراسية **بعد** سنة ترك الأستاذ.
// يُستدعى تلقائياً بعد حفظ/تعديل تاريخ الترك (ملف الأستاذ + رابط تحديث المعلومات).
// السبب: عند فتح سنة جديدة قبل تسجيل تاريخ الترك كانت تُولَّد «رواتب وهمية» للتاركين تبقى في البيانات.
// هذه الدالة تضمن أن رواتب أيّ تارك تتوقّف عند سنة تركه — فلا يظهر في السنة الحالية ولا تتلوّث التقارير.
// تحافظ على أشهر سنة الترك نفسها (مثلاً ترك 30/6 ورواتب الصيف حتى 30/9 من نفس السنة الدراسية).
function pruneSalariesAfterDeparture($db, $empId) {
    $empId = (int)$empId;
    $row = $db->query("SELECT " . leftDateSql() . " ld FROM employees WHERE id = $empId")->fetch(); // 🚪 الترك من الكل فقط
    if (!$row || empty($row['ld']) || $row['ld'] === '9999-12-31') return 0; // ليس تاركاً → لا شيء
    $y = (int)substr($row['ld'], 0, 4); $m = (int)substr($row['ld'], 5, 2);
    $depRank = ($m >= 10) ? $y : $y - 1; // رتبة السنة الدراسية للترك (تبدأ في تشرين الأول)
    // رتبة صفّ (year,month) = (month>=10 ? year : year-1). نحذف كل صفّ رتبته > رتبة الترك.
    // 🔴 (2026-09-19) الأشهر المدفوعة لا تُمحى أبداً بلا قرار (كرستيان عون: 33 شهراً مدفوعاً محاها تاريخ وهمي) + كل محي يُسجَّل
    $del = $db->prepare("DELETE FROM monthly_salaries WHERE employee_id = ? AND COALESCE(is_paid, 0) = 0 AND ((month >= 10 AND year > ?) OR (month < 10 AND year - 1 > ?))");
    $del->execute([$empId, $depRank, $depRank]);
    if ($del->rowCount() > 0) { try { logAudit('prune_after_departure', 'monthly_salaries', $empId, null, ['left' => $row['ld'], 'deleted' => $del->rowCount()]); } catch (Throwable $e) {} }
    // 🚪 (2026-09-17) علاوات/نِسَب السنين اللاحقة لسنة الترك تُطفأ فوراً معه (كانت تنتظر شفاء healLeaverPhantomRows مرّة بالجلسة،
    //    فبقي بند 60٪ لتاركتين فعّالاً بسنة 2026-2027 وظهر برأس الأجر الإضافي بعدما غيّر المستخدم المدرسة إلى 55٪).
    try {
        $db->prepare("UPDATE employee_bonuses SET is_active = 0 WHERE employee_id = ? AND is_active = 1 AND school_year IS NOT NULL
                      AND CAST(SUBSTRING(school_year, 1, 4) AS UNSIGNED) > ?")->execute([$empId, $depRank]);
    } catch (Exception $e) { /* لا نُعطّل الحفظ */ }
    // 🚪🔴 (2026-12-06) الأشهر غير المدفوعة التي تلي تاريخ الترك **ضمن نفس السنة** تُشال أيضاً لحالها (أُلغي قرار 29/8 «للمراجعة فقط»
    //    بكلماته 3/10 و27/11 و6/12: «من تاريخ الترك ببطّل في راتب») — المدفوع وحده يبقى للمراجعة بالفحص الرسمي.
    return $del->rowCount() + pruneRowsAfterLeaveDate($db, $empId);
}

/**
 * 🩹 شفاء ذاتي مستمرّ (2026-08-06 — شكوى «التاركون رجعوا طلعوا بالسنة الجديدة»):
 * تنظيف «الرواتب الوهمية» لكل التاركين دفعة واحدة، بكل المدارس:
 *   (1) أي صفّ راتب **غير مدفوع** (is_paid=0) في سنة دراسية تبدأ بعد تاريخ الترك يُحذف.
 *       الصفوف المدفوعة لا تُمَسّ أبداً (لو وُجدت فهي بحاجة قرار المستخدم — تظهر بصفحة فحص الصحة).
 *   (2) أحداث الدرجات الآلية «(فتح السنة)» المؤرّخة بعد سنة الترك (ذيل السجلّ فقط، لا اليدوية).
 *   (3) العلاوات المنسوخة آلياً لسنين بعد الترك.
 * السبب: قبل حماية المحرّك (calculateAndSave) كانت أي إعادة حساب أو فتح سنة تولّد رواتب
 * لتاركين. يعمل مرّة لكل جلسة (خفيف)، وزرّ «نسخ الملف لسنة» يرجّع الراجع فاعلاً فلا يتأثّر.
 * قاعدة التارك §١٠: يبقى بسنة عمله (حتى 30-9) ويُشال ممّا بعدها فقط.
 */
function healLeaverPhantomRows() {
    // (2026-09-17) كان مرّة بالجلسة فقط — والمستخدم لا يسجّل خروجاً فبقيت علاوات تاركتين فعّالة أسابيع؛ صار كل 3 ساعات على الأكثر (خفيف)
    $lastRun = (string)getSetting('heal_leaver_phantoms_at', '');
    if (!empty($_SESSION['heal_leaver_phantoms_done']) && $lastRun !== '' && (time() - (int)$lastRun) < 3 * 3600) return;
    $_SESSION['heal_leaver_phantoms_done'] = 1;
    // ⚡ (2026-12-07) الختم لا يُعاد كتابته إن كان عمره أقلّ من دقيقة (الكاشف نفسه يشتغل كما هو) — كل فتحة بجلسة جديدة كانت تكتب سطراً بالإعدادات
    if ($lastRun === '' || (time() - (int)$lastRun) >= 60) { try { setSetting('heal_leaver_phantoms_at', (string)time()); } catch (Exception $e) {} }
    try {
        $db = getDB();
        $ldExpr = leftDateSql('e.'); // 🚪 الترك من الكل فقط (2026-09-18)
        $depRank = "(CASE WHEN MONTH($ldExpr) >= 10 THEN YEAR($ldExpr) ELSE YEAR($ldExpr) - 1 END)";
        $d1 = (int)$db->exec("DELETE ms FROM monthly_salaries ms JOIN employees e ON e.id = ms.employee_id
            WHERE e.is_deleted = 0 AND $ldExpr < '9999-12-31' AND COALESCE(ms.is_paid, 0) = 0
              AND (CASE WHEN ms.month >= 10 THEN ms.year ELSE ms.year - 1 END) > $depRank");
        $d2 = (int)$db->exec("DELETE gh FROM employee_grade_history gh JOIN employees e ON e.id = gh.employee_id
            WHERE e.is_deleted = 0 AND $ldExpr < '9999-12-31' AND gh.notes LIKE '%(فتح السنة)%'
              AND (CASE WHEN MONTH(gh.change_date) >= 10 THEN YEAR(gh.change_date) ELSE YEAR(gh.change_date) - 1 END) > $depRank");
        $d3 = (int)$db->exec("DELETE b FROM employee_bonuses b JOIN employees e ON e.id = b.employee_id
            WHERE e.is_deleted = 0 AND $ldExpr < '9999-12-31'
              AND CAST(SUBSTRING(b.school_year, 1, 4) AS UNSIGNED) > $depRank");
        if ($d1 || $d2 || $d3) {
            logAudit('heal_leaver_phantoms', 'monthly_salaries', 0, null,
                     ['salaries' => $d1, 'grade_events' => $d2, 'bonuses' => $d3]);
        }
        pruneRowsAfterLeaveDate($db);   // 🚪🔴 (2026-12-06) الكاشف الدائم لكل المدارس: شهر غير مدفوع بعد تاريخ الترك يُشال
    } catch (Exception $e) { /* لا نُعطّل الصفحة */ }
}

/**
 * 🩹 شفاءات ذاتية مستمرّة (2026-09-17 — «انت بدك تشوف وتشيّك، أنا تعبت من التشييك»): بعد فحص دمب الأونلاين
 * (data_audit على smp_online) طلعت ثلاث حالات بنيوية تُصلَّح ذاتياً كلّما ظهرت (مرّة بالجلسة، خفيفة):
 *   (١) healGhostAdditionsFromPrevYear — إضافي/مكافأة مخزّنان بأشهر سنة (17 متعاقداً بالنياح/الانتقال 2026-2027) بلا أي سطر
 *       علاوة لتلك السنة (سنتهم فُتحت بعد شفاء 2627 الذي يعمل مرّة واحدة): تُنسَخ أسطر السنة السابقة الفعّالة حين يساوي
 *       مبلغها الشهري المخزّنَ بالضبط (دليل أن النقل مقصود) — الملف = الكشف بلا تغيير أي رقم. لا إعادة حساب.
 *   (٢) healNullExchangeRates — صفوف رواتب بسعر صرف فارغ/صفر (بول نصراللّه/دنيز نصّار 2026-2027 — مرآة الدولار 0):
 *       يُعبَّأ بسعر الشهر (getExchangeRate، بآخر سعر عند غيابه) وتُعاد مرايا الدولار ROUND(x/rate,2) كالمحرّك.
 *   (٣) healNetMathRows — شهر غير مدفوع لا تركب أرقامه (كريستوف شلهوب تموز 2027: إضافي 0 وحسومات 4,130,000 وصافي 0 —
 *       شهر قديم): يُعاد حسابه بالمسار الآمن الوحيد recalcEmployeeYear (يحمي المنقولين والتاركين) — بحدّ 15 موظفاً بالتحميل.
 */
/** بوّابة الشفاءات المستمرّة: مرّة بالعملية + مرّة كل 3 ساعات على مستوى القاعدة (settings) — لا تثقل الصفحات ولا أدوات الفحص */
/**
 * 🔢 نسبة/رقم للعرض بلا أصفار زائدة (2026-09-19): 60 ⇒ «60»، 12.50 ⇒ «12.5». 🔴 لا تستعمل rtrim(rtrim($v,'0'),'.') مباشرة:
 * على «60» (بلا كسور) كانت تعطي «6» — ظهرت «إضافي 6 ٪» بدل 60 ٪ برسائل الترسيم.
 */
function pctFmt($v): string {
    $f = (float)$v;
    if (floor($f) == $f) return (string)(int)$f;
    return rtrim(rtrim(number_format($f, 4, '.', ''), '0'), '.');
}

/* =====================================================================
 * 🔎 الفحص الشامل الدوري «شهر مخزّن ≠ المحرّك الحيّ» (2026-09-21 «ما عندك طريقة تكتشف الأخطاء دفعة واحدة بدل ما كل يوم
 *    نكتشف خطأ جديد… ما إلنا حق نلخبط برواتب الناس»): كل شهر مخزّن (السنة الجارية والسابقة) يُعاد حسابه بالمحرّك الحيّ
 *    بلا حفظ ويُقارَن بالمخزّن رقماً رقماً (الأساس/الدرجة/الإضافي/المكافأة/الضمان/الصندوق/الضريبة/الصافي/العائلي/النقل/المستحق).
 *    أي فرق = بند «month_stale» بتقرير المخالفات بانتظار قراره (لا تصحيح تلقائي — الكشوف القديمة المدقَّقة قد تكون مقصودة).
 *    يمشي على دفعات صغيرة مع كل فتح صفحة (~120 صفاً ≈ ثانية) فلا يبطّئ الموقع، ويعيد الجولة كل 3 ساعات.
 *    الاستثناءات: المنقول بأساس مخزّن (المحرّك ممنوع عليه)، السنة المقفولة، سنوات المرسَّم قبل ترسيمه (cadre_from_sy)،
 *    سنة بعد الترك (قاعدة left_rows)، وفرق سعر صرف أقلّ من ليرة (صفوف مشتقّة من كشف قديم).
 * =================================================================== */
function ensureMonthStaleTable(): void {
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        getDB()->exec("CREATE TABLE IF NOT EXISTS month_stale_findings (
            employee_id INT NOT NULL, school_year VARCHAR(9) NOT NULL, months SMALLINT NOT NULL DEFAULT 0,
            fields VARCHAR(255) NULL, sample TEXT NULL, found_at DATETIME NULL, PRIMARY KEY (employee_id, school_year)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    } catch (Throwable $e) {}
}
function monthStaleFields(): array {
    return ['base_salary_lbp' => 'الأساس', 'echelon_value_lbp' => 'الدرجة', 'extra_lbp' => 'الإضافي', 'prime_fixe_lbp' => 'الأجر الإضافي', 'aide_complementaire_lbp' => 'المكافأة',
            'cnss_amount_lbp' => 'الضمان', 'caisse_amount_lbp' => 'الصندوق', 'eoc_grade_lbp' => 'صندوق الدرجة', 'income_tax_lbp' => 'الضريبة', 'total_retenues_lbp' => 'المحسومات',
            'net_salary_lbp' => 'الصافي', 'family_allowance_lbp' => 'التعويض العائلي', 'transport_lbp' => 'النقل', 'total_due_lbp' => 'المستحق', 'exchange_rate' => 'سعر الصرف'];
}
/** مقارنة أشهر موظف بسنة: null = لا ينطبق أو مطابق؛ وإلا [months, fields(اسم⇒عدد), sample] — بلا أي حفظ */
function monthStaleCompare(array $e, string $sy, ?PDO $db = null): ?array {
    $db = $db ?: getDB();
    require_once __DIR__ . '/payroll_calculator.php';
    if (!preg_match('/^(\d{4})-\d{4}$/', $sy, $m)) return null;
    if (!salaryEngineAllowed($e, $db)) return null;
    if (isSchoolYearLocked((int)($e['school_id'] ?? 0), $sy)) return null;
    $cfs = (string)($e['cadre_from_sy'] ?? '');
    if (preg_match('/^(\d{4})-\d{4}$/', $cfs, $cm) && (int)$m[1] < (int)$cm[1]) return null; // سنة كان فيها متعاقداً
    if (empYearBeforeContract($e, $sy)) return null; // 🔁 سنة كان فيها ملاكاً قبل أن يصير متعاقداً
    $ld = function_exists('leftDateOf') ? leftDateOf($e) : null;
    if ($ld !== null) { $depRank = ((int)substr($ld, 5, 2) >= 10) ? (int)substr($ld, 0, 4) : (int)substr($ld, 0, 4) - 1; if ((int)$m[1] > $depRank) return null; }
    $q = $db->prepare("SELECT * FROM monthly_salaries WHERE employee_id = ? AND school_year = ? AND (base_plus_echelon_lbp > 0 OR net_salary_lbp > 0 OR total_due_lbp > 0) ORDER BY year, month");
    $q->execute([(int)$e['id'], $sy]);
    $rows = $q->fetchAll(PDO::FETCH_ASSOC);
    if (!$rows) return null;
    $fields = monthStaleFields(); $bad = []; $months = 0; $sample = null;
    foreach ($rows as $r) {
        try { $c = (new PayrollCalculator((int)$e['id'], (int)$r['month'], (int)$r['year']))->calculate(); }
        catch (Throwable $ex) { continue; }
        $d = [];
        foreach ($fields as $f => $lbl) {
            $a = (float)($r[$f] ?? 0); $b = (float)($c[$f] ?? 0);
            if (abs($a - $b) > 1) $d[$f] = [$a, $b];
        }
        if (!$d) continue;
        $months++;
        foreach ($d as $f => $v) { $bad[$f] = ($bad[$f] ?? 0) + 1; }
        if ($sample === null) {
            // أوّل حقل جوهري (لا المجاميع المشتقّة) كمثال
            foreach (['base_salary_lbp','echelon_value_lbp','extra_lbp','prime_fixe_lbp','aide_complementaire_lbp','cnss_amount_lbp','caisse_amount_lbp','income_tax_lbp','family_allowance_lbp','transport_lbp','net_salary_lbp','total_due_lbp','exchange_rate'] as $f) {
                if (isset($d[$f])) { $sample = ['m' => (int)$r['month'], 'y' => (int)$r['year'], 'f' => $f, 'stored' => $d[$f][0], 'live' => $d[$f][1]]; break; }
            }
        }
    }
    if (!$months) return null;
    return ['months' => $months, 'rows' => count($rows), 'fields' => $bad, 'sample' => $sample];
}
/** ⚖️📅 (2026-09-21 «طبّق القانون على كل البرنامج ابتداءً من 1-10-2026»): القانون وفحوص المخالفات تُطبَّق من هذه السنة الدراسية فصاعداً؛
 *  ما قبلها تاريخ مدفوع يُترك كما هو (لا بنود ولا فحص شامل). الإعداد law_enforce_from_sy (يغيّره من صفحة تقرير المخالفات)، الافتراضي بقراره 2026-2027. */
function lawEnforceFromSy(): string {
    $v = trim((string)getSetting('law_enforce_from_sy', ''));
    return preg_match('/^\d{4}-\d{4}$/', $v) ? $v : '2026-2027';
}
/** السنوات المفحوصة: السابقة + الجارية — ابتداءً من سنة تطبيق القانون */
function monthStaleYears(): array {
    $cur = currentSchoolYear();
    if (!preg_match('/^(\d{4})-(\d{4})$/', $cur, $m)) return [$cur];
    $from = lawEnforceFromSy();
    return array_values(array_filter([($m[1] - 1) . '-' . ($m[2] - 1), $cur], fn($y) => $y >= $from)) ?: [$cur];
}
/**
 * 📅🎓 شفاء ذاتي **يومي** (2026-10-02 — «البرنامج بدو يكون كامل متكامل ما في ولا خطأ»، كُشف بالفحص الرسمي أونلاين: 220 أستاذ ملاك
 * «الدرجة الحالية ≠ آخر درجة بسجلّ درجاته»): صفوف الدرجات المؤرّخة مسبقاً (تدرّج 1/10 واستثنائية 1/1 من «فتح السنة») تبدأ بتاريخها،
 * والرواتب تُحسب منها صحيحة — لكن خانة «الدرجة الحالية» بملف الأستاذ (employees.current_grade) لم يكن شيء يحدّثها حين يحلّ التاريخ،
 * فبقيت على درجة السنة الماضية (تظهر بلائحة الموظفين والبطاقات، وأي إعادة بناء للدرجات كانت ستخسّره نصف درجة).
 * الآن، مرّة كل يوم: لكل أستاذ ملاك فاعل، إن كانت آخر درجة سارية اليوم بسجلّه **أعلى** من الدرجة الحالية بملفه ⇒ تُرفَع إليها.
 *  - لا يلمس سجلّ الدرجات ولا أي راتب (الرواتب أصلاً على درجة السجلّ)؛ لا يُنزّل درجة أبداً (درجة بالملف أعلى من السجلّ = قرار المستخدم).
 *  - التعريفان المستعملان بالبرنامج لـ«آخر درجة سارية» (الفحص الرسمي + المحرّك) يجب أن يتّفقا للأستاذ وإلا يُترك للمراجعة.
 *  - القيم القديمة تُحفظ بجدول _bk_current_grade_sync (للرجوع) + سطر بسجلّ التدقيق.
 */
function healCurrentGradeAsOfToday(): void {
    static $ran = false;
    if ($ran) return;
    $ran = true;
    try {
        $today = date('Y-m-d');
        if ((string)getSetting('grade_asof_synced_on', '') === $today) return;
        $db = getDB();
        $rows = $db->query("SELECT e.id, e.current_grade cg,
                (SELECT h.grade_after FROM employee_grade_history h WHERE h.employee_id = e.id AND (h.counted = 1 OR h.reason = 'titularization') AND h.change_date <= CURDATE() ORDER BY h.change_date DESC, h.id DESC LIMIT 1) g1,
                (SELECT h.grade_after FROM employee_grade_history h WHERE h.employee_id = e.id AND h.grade_after >= 1 AND h.change_date <= CURDATE() ORDER BY h.change_date DESC, h.id DESC LIMIT 1) g2
            FROM employees e WHERE e.is_deleted = 0 AND e.employee_type = 'enseignant_titulaire' AND e.status = 'actif'
            HAVING g1 IS NOT NULL AND g2 IS NOT NULL AND ABS(g1 - g2) < 0.01 AND g1 - cg > 0.01")->fetchAll(PDO::FETCH_ASSOC);
        if ($rows) {
            $db->exec("CREATE TABLE IF NOT EXISTS _bk_current_grade_sync (id INT AUTO_INCREMENT PRIMARY KEY, employee_id INT NOT NULL, old_grade DECIMAL(5,1) NULL, new_grade DECIMAL(5,1) NULL, synced_at DATETIME NOT NULL, KEY (employee_id)) DEFAULT CHARSET=utf8mb4");
            $bk = $db->prepare("INSERT INTO _bk_current_grade_sync (employee_id, old_grade, new_grade, synced_at) VALUES (?, ?, ?, NOW())");
            $up = $db->prepare("UPDATE employees SET current_grade = ? WHERE id = ? AND ABS(current_grade - ?) < 0.01");
            $n = 0;
            foreach ($rows as $r) {
                $bk->execute([(int)$r['id'], (float)$r['cg'], (float)$r['g1']]);
                $up->execute([(float)$r['g1'], (int)$r['id'], (float)$r['cg']]);
                $n += $up->rowCount();
            }
            if ($n && function_exists('logAudit')) logAudit('grade_asof_sync', 'employees', 0, null, ['count' => $n, 'date' => $today]);
            setSetting('grade_asof_sync_last', $today . ': ' . $n);
        }
        setSetting('grade_asof_synced_on', $today);
    } catch (Throwable $e) { /* لا تكسر الصفحة — يُعاد بالفتحة التالية */ }
}

/** هل للفحص الشامل الدوري دفعة مستحقّة الآن؟ (نفس بوّابة monthStaleScanStep — تُستعمل بالتذييل ليقرّر تشغيل النبض الخلفي) */
function monthStaleScanDue(int $hours = 3): bool {
    try {
        $st = json_decode((string)getSetting('month_stale_scan', ''), true) ?: [];
        $now = time();
        if (empty($st['sy']) && !empty($st['done_at']) && ($now - (int)$st['done_at']) < $hours * 3600) return false; // الجولة الأخيرة حديثة
        return true;
    } catch (Throwable $e) { return false; }
}
/** دفعة من الفحص الشامل: ~$budget صفّ راتب ثم تتوقّف؛ جولة كاملة كل $hours ساعات.
 *  🚀 (2026-10-02 «كل البرنامج متل البرق»): كانت تُنادى من الترويسة **داخل كل صفحة** (إعادة احتساب ~120 صفّاً قبل عرض الصفحة،
 *  وجولة كاملة = ~550 فتحة صفحة) — صارت تشتغل بنبض خلفي بعد ظهور الصفحة (ajax_tick.php من footer.php) فلا ينتظرها المستخدم. */
function monthStaleScanStep(int $budget = 120, int $hours = 3): void {
    static $ran = false;
    if ($ran) return;
    $ran = true;
    try {
        $st = json_decode((string)getSetting('month_stale_scan', ''), true) ?: [];
        $now = time();
        if (empty($st['sy']) && !empty($st['done_at']) && ($now - (int)$st['done_at']) < $hours * 3600) return; // الجولة الأخيرة حديثة
        if (!empty($st['running_at']) && ($now - (int)$st['running_at']) < 120) return; // دفعة أخرى تعمل الآن
        monthStaleScanBatch($budget);
    } catch (Throwable $e) { try { setSetting('month_stale_scan_err', mb_substr($e->getMessage(), 0, 200)); } catch (Throwable $e2) {} }
}
/** دفعة واحدة: تكمل من حيث توقّفت (الحالة بـsettings.month_stale_scan) — تُستعمل من الترويسة ومن الجولة الكاملة */
function monthStaleScanBatch(int $budget): void {
    ensureMonthStaleTable();
    $db = getDB();
    $years = monthStaleYears(); $now = time();
    $st = json_decode((string)getSetting('month_stale_scan', ''), true) ?: [];
    if (empty($st['sy']) || !in_array($st['sy'], $years, true)) $st = ['sy' => $years[0], 'after_id' => 0, 'started_at' => $now, 'done_at' => $st['done_at'] ?? null];
    $st['running_at'] = $now; setSetting('month_stale_scan', json_encode($st));
    $sy = (string)$st['sy']; $after = (int)($st['after_id'] ?? 0); $used = 0; $exhausted = true;
    $emps = $db->prepare("SELECT * FROM employees WHERE is_deleted = 0 AND id > ? ORDER BY id"); $emps->execute([$after]);
    $up = $db->prepare("INSERT INTO month_stale_findings (employee_id, school_year, months, fields, sample, found_at) VALUES (?,?,?,?,?,NOW())
                        ON DUPLICATE KEY UPDATE months = VALUES(months), fields = VALUES(fields), sample = VALUES(sample), found_at = NOW()");
    $del = $db->prepare("DELETE FROM month_stale_findings WHERE employee_id = ? AND school_year = ?");
    $cntQ = $db->prepare("SELECT COUNT(*) FROM monthly_salaries WHERE employee_id = ? AND school_year = ?");
    while ($e = $emps->fetch(PDO::FETCH_ASSOC)) {
        $cntQ->execute([(int)$e['id'], $sy]); $cnt = (int)$cntQ->fetchColumn();
        $res = $cnt ? monthStaleCompare($e, $sy, $db) : null;
        if ($res) $up->execute([(int)$e['id'], $sy, (int)$res['months'], json_encode($res['fields']), json_encode($res['sample'])]);
        else $del->execute([(int)$e['id'], $sy]);
        $after = (int)$e['id']; $used += max(1, $cnt);
        if ($used >= $budget) { $exhausted = ($emps->fetch(PDO::FETCH_ASSOC) === false); break; }
    }
    if ($exhausted) {
        $i = array_search($sy, $years, true);
        if ($i !== false && isset($years[$i + 1])) { $st['sy'] = $years[$i + 1]; $st['after_id'] = 0; }
        else $st = ['sy' => '', 'after_id' => 0, 'done_at' => $now, 'started_at' => $st['started_at'] ?? $now, 'last_pass_secs' => $now - (int)($st['started_at'] ?? $now)];
    } else { $st['after_id'] = $after; }
    unset($st['running_at']);
    setSetting('month_stale_scan', json_encode($st));
}
/** جولة كاملة فوراً (أدوات/فحص) — تتجاهل البوّابة الزمنية */
function monthStaleRunFull(): array {
    setSetting('month_stale_scan', json_encode(['sy' => '', 'after_id' => 0, 'done_at' => 0]));
    $guard = 0;
    do { monthStaleScanBatch(1000000); $st = json_decode((string)getSetting('month_stale_scan', ''), true) ?: []; } while (!empty($st['sy']) && $guard++ < 20);
    return $st;
}
function healGateOpen(string $key, int $hours = 3): bool {
    static $ran = [];
    if (!empty($ran[$key]) || !empty($_SESSION[$key . '_done'])) return false;
    $ran[$key] = 1; $_SESSION[$key . '_done'] = 1;
    try {
        $last = (int)getSetting($key . '_at', '0');
        if ($last > 0 && (time() - $last) < $hours * 3600) return false;
        setSetting($key . '_at', (string)time());
    } catch (Throwable $e) { return false; }
    return true;
}
function healGhostAdditionsFromPrevYear(): int {
    if (!healGateOpen('heal_ghost_add')) return 0;
    $n = 0;
    try {
        $db = getDB();
        $ghosts = $db->query("SELECT ms.employee_id, ms.school_year, COUNT(*) months, SUM(ms.prime_fixe_lbp) pf, SUM(ms.aide_complementaire_lbp) ai
            FROM monthly_salaries ms JOIN employees e ON e.id = ms.employee_id
            WHERE e.is_deleted = 0 AND (ms.prime_fixe_lbp > 0 OR ms.aide_complementaire_lbp > 0)
              AND NOT EXISTS (SELECT 1 FROM employee_bonuses b WHERE b.employee_id = ms.employee_id
                              AND b.bonus_type IN ('prime_fixe','aide_complementaire') AND (b.school_year IS NULL OR b.school_year = ms.school_year))
            GROUP BY ms.employee_id, ms.school_year")->fetchAll(PDO::FETCH_ASSOC);
        if (!$ghosts) return 0;
        $prevSel = $db->prepare("SELECT * FROM employee_bonuses WHERE employee_id = ? AND school_year = ? AND is_active = 1
                                 AND bonus_type IN ('prime_fixe','aide_complementaire') AND value_type = 'amount' AND currency = 'LBP'");
        $ins = $db->prepare("INSERT INTO employee_bonuses (employee_id,bonus_type,period_number,school_year,amount,value_type,currency,start_month,end_month,is_active) VALUES (?,?,?,?,?,'amount','LBP',?,?,1)");
        $mSel = $db->prepare("SELECT month, prime_fixe_lbp, aide_complementaire_lbp FROM monthly_salaries WHERE employee_id = ? AND school_year = ?");
        $inWin = function ($b, int $mo): bool { // هل الشهر داخل نافذة السطر (10←9 = كل السنة؛ 10←6 = تشرين..حزيران)
            if ($b['start_month'] === null || $b['end_month'] === null) return true;
            $s = (int)$b['start_month']; $e = (int)$b['end_month'];
            return $s <= $e ? ($mo >= $s && $mo <= $e) : ($mo >= $s || $mo <= $e);
        };
        require_once __DIR__ . '/payroll_calculator.php';
        foreach ($ghosts as $g) {
            if (!preg_match('/^(\d{4})-(\d{4})$/', (string)$g['school_year'], $m)) continue;
            $prevSY = ($m[1] - 1) . '-' . ($m[2] - 1);
            $prevSel->execute([(int)$g['employee_id'], $prevSY]);
            $rows = $prevSel->fetchAll(PDO::FETCH_ASSOC);
            if (!$rows) continue;
            // الدليل: بكل شهر داخل النافذة، المخزّن = مجموع أسطر السنة السابقة الفعّالة لنفس النوع (بالضبط).
            // الأشهر خارج النافذة (تموز لسطر تشرين←حزيران) قد تحمل الرقم القديم من فتح السنة — تُصفَّر بإعادة الحساب الآمنة بعد النسخ.
            $mSel->execute([(int)$g['employee_id'], $g['school_year']]);
            $ok = true; $needRecalc = false;
            foreach ($mSel->fetchAll(PDO::FETCH_ASSOC) as $mr) {
                $mo = (int)$mr['month']; $exp = ['prime_fixe' => 0, 'aide_complementaire' => 0]; $any = false;
                foreach ($rows as $b) if ($inWin($b, $mo)) { $exp[$b['bonus_type']] += (int)round((float)$b['amount']); $any = true; }
                $stP = (int)$mr['prime_fixe_lbp']; $stA = (int)$mr['aide_complementaire_lbp'];
                if ($any) { if ($stP !== $exp['prime_fixe'] || $stA !== $exp['aide_complementaire']) { $ok = false; break; } }
                elseif ($stP + $stA > 0) $needRecalc = true; // خارج النافذة ويحمل رقماً ⇒ يُصفَّر بعد النسخ
            }
            if (!$ok) continue;
            foreach ($rows as $b) $ins->execute([(int)$g['employee_id'], $b['bonus_type'], (int)$b['period_number'], $g['school_year'], $b['amount'], $b['start_month'], $b['end_month']]);
            if ($needRecalc) { try { recalcEmployeeYear((int)$g['employee_id'], (string)$g['school_year']); } catch (Throwable $e2) {} }
            $n++;
        }
        if ($n) logAudit('heal_ghost_additions', 'employee_bonuses', 0, null, ['employees' => $n]);
    } catch (Throwable $e) { /* لا نُعطّل الصفحة */ }
    return $n;
}
function healNullExchangeRates(): int {
    if (!healGateOpen('heal_null_rate')) return 0;
    $n = 0;
    try {
        $db = getDB();
        $ym = $db->query("SELECT DISTINCT year, month FROM monthly_salaries WHERE COALESCE(exchange_rate, 0) <= 0")->fetchAll(PDO::FETCH_ASSOC);
        $up = $db->prepare("UPDATE monthly_salaries SET exchange_rate = ?, net_salary_usd = ROUND(net_salary_lbp / ?, 2), total_due_usd = ROUND(total_due_lbp / ?, 2)
                            WHERE year = ? AND month = ? AND COALESCE(exchange_rate, 0) <= 0");
        foreach ($ym as $r) {
            $rate = (float)getExchangeRate((int)$r['month'], (int)$r['year']);
            if ($rate <= 0) continue;
            $up->execute([$rate, $rate, $rate, (int)$r['year'], (int)$r['month']]);
            $n += $up->rowCount();
        }
        if ($n) logAudit('heal_null_exchange_rate', 'monthly_salaries', 0, null, ['rows' => $n]);
    } catch (Throwable $e) { /* لا نُعطّل الصفحة */ }
    return $n;
}
/** 💱 (2026-09-21 «عم شوف سعر دولار 89,501 أو 89,509 ليش نحنا حاطينو 89,500؟»): صفوف منقولة من البرنامج القديم/الكشوف حُفظ سعرها
 *  مشتقّاً (الصافي ÷ دولار قديم = 89,498.94 / 89,509.14…) لا سعر الشهر المضبوط بالإعدادات. أي سعر **بكسور** يبعد أقلّ من 100 ليرة عن
 *  سعر الشهر الرسمي يُعاد إليه مع مرايا الدولار (ROUND ÷ السعر) — الأسعار الصحيحة التي يضبطها المستخدم لا تُمسّ. مستمرّ كل 3 ساعات. */
function healDerivedExchangeRates(bool $force = false): int {
    if (!$force && !healGateOpen('heal_derived_rate')) return 0;
    $n = 0;
    try {
        $db = getDB();
        $ym = $db->query("SELECT DISTINCT year, month FROM monthly_salaries WHERE exchange_rate > 0 AND exchange_rate <> ROUND(exchange_rate)")->fetchAll(PDO::FETCH_ASSOC);
        $up = $db->prepare("UPDATE monthly_salaries SET exchange_rate = ?, net_salary_usd = ROUND(net_salary_lbp / ?, 2), total_due_usd = ROUND(total_due_lbp / ?, 2)
                            WHERE year = ? AND month = ? AND exchange_rate > 0 AND exchange_rate <> ROUND(exchange_rate) AND ABS(exchange_rate - ?) < 100");
        foreach ($ym as $r) {
            $rate = (float)getExchangeRate((int)$r['month'], (int)$r['year']);
            if ($rate <= 0) continue;
            $up->execute([$rate, $rate, $rate, (int)$r['year'], (int)$r['month'], $rate]);
            $n += $up->rowCount();
        }
        if ($n) logAudit('heal_derived_exchange_rate', 'monthly_salaries', 0, null, ['rows' => $n]);
    } catch (Throwable $e) { /* لا نُعطّل الصفحة */ }
    return $n;
}
/**
 * 🏛️½ (2026-11-16 «بدّي شوف إذا منحطّ كمان ياخد نصف الأجر الإضافي أوّل شهر دخول الملاك، وإذا ما بدّي حطّها يكون عندي خيار شيلها» ·
 *  «بصفحة المدرسة وكمان بالأستاذ… وإذا شلتها لشي أستاذ بتتشال بس لإلو» · «حطّلي خيار التاريخ وهوّي أكيد دايماً ببداية السنة الدراسية اللي بتكون ت1»).
 *  بشهر دخول الملاك (أو تشرين الأوّل من السنة المختارة يدوياً بالملف) يُحسم لصندوق التعويضات نصف (الأساس + الدرجة) كما كان؛ ومع هذا الخيار يُضاف نصف الأجر الإضافي.
 *  • المدرسة: schools.eoc_half_extra_from = السنة الدراسية التي يبدأ منها («2026-2027» = من تشرين الأوّل 2026)؛ فارغ = مطفأ (نصف الأساسي فقط، كما كان).
 *  • الأستاذ: employees.eoc_half_extra = NULL يتبع مدرسته · 1 مضوّى له · 0 مطفأ له وحده.
 *  لا شيء يتغيّر بأي رقم ما دام الخيار مطفأً. المصدر الواحد = eocHalfExtraOn.
 */
function ensureEocHalfExtraColumns20261116(): void {
    static $done = false; if ($done) return; $done = true;
    try {
        $db = getDB();
        foreach ([['schools', 'eoc_half_extra_from', 'VARCHAR(9) NULL DEFAULT NULL'], ['employees', 'eoc_half_extra', 'TINYINT(1) NULL DEFAULT NULL']] as [$t, $c, $def]) {
            if (!(int)$db->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '$t' AND COLUMN_NAME = '$c'")->fetchColumn()) $db->exec("ALTER TABLE `$t` ADD COLUMN `$c` $def");
        }
    } catch (Throwable $e) { /* لا تكسر الصفحة */ }
}
/* 🗓️ (2026-11-20 «كسارة - مكسيموس عبرا - العلاج الفيزيائي ضمان فصلي، الباقيين ضمان شهري») المؤسّسة التي تصرّح عن الضمان فصلياً:
 *    schools.cnss_quarterly = 1 (يتركّب ذاتياً خارج أي معاملة؛ عند التركيب تُعلَّم المؤسّسات الثلاث مرّة واحدة — وبعدها تتغيّر من صفحة المدرسة). */
function ensureCnssQuarterlyColumn20261120(): void {
    static $done = false; if ($done) return; $done = true;
    try {
        $db = getDB();
        if (!(int)$db->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'schools' AND COLUMN_NAME = 'cnss_quarterly'")->fetchColumn()) {
            $db->exec("ALTER TABLE `schools` ADD COLUMN `cnss_quarterly` TINYINT(1) NOT NULL DEFAULT 0");
            $db->exec("UPDATE schools SET cnss_quarterly = 1 WHERE id IN (11, 13, 18)");   // كسارة · مكسيموس عبرا · العلاج الفيزيائي
        }
    } catch (Throwable $e) { /* لا تكسر الصفحة */ }
}
/** أرقام المؤسّسات التي ضمانها فصلي. */
function cnssQuarterlySchoolIds(bool $reset = false): array {
    static $ids = null; if ($reset) { $ids = null; return []; }
    if ($ids === null) { ensureCnssQuarterlyColumn20261120(); try { $ids = array_map('intval', getDB()->query("SELECT id FROM schools WHERE cnss_quarterly = 1 AND is_deleted = 0")->fetchAll(PDO::FETCH_COLUMN)); } catch (Throwable $e) { $ids = []; } }
    return $ids;
}
/** السنة التي يبدأ منها خيار المدرسة ('' = مطفأ). $reset = true يمسح الكاش بعد حفظ صفحة المدرسة. */
function eocHalfExtraSchoolFrom(int $schoolId, bool $reset = false): string {
    static $map = null;
    if ($reset) { $map = null; return ''; }
    if ($map === null) {
        $map = [];
        try { foreach (getDB()->query("SELECT id, eoc_half_extra_from f FROM schools")->fetchAll(PDO::FETCH_ASSOC) as $r) $map[(int)$r['id']] = preg_match('/^\d{4}-\d{4}$/', (string)$r['f']) ? (string)$r['f'] : ''; } catch (Throwable $e) { $map = []; }
    }
    return $map[$schoolId] ?? '';
}
/** هل يُحسم نصف الأجر الإضافي مع نصف الأساسي لهذا الأستاذ بشهر الراتب هذا؟ (اختيار الأستاذ يغلب، وإلّا خيار مدرسته من سنته فطلوع) */
function eocHalfExtraOn(array $emp, int $month, int $year): bool {
    $o = $emp['eoc_half_extra'] ?? null;
    if ($o !== null && $o !== '') return (int)$o === 1;
    $from = eocHalfExtraSchoolFrom((int)($emp['school_id'] ?? 0));
    if ($from === '') return false;
    $syStart = $month >= 10 ? $year : $year - 1;   // بداية السنة الدراسية لشهر الراتب
    return $syStart >= (int)substr($from, 0, 4);
}
/** السنة الدراسية التي يقع فيها حسم «نصف الراتب» لأستاذ ملاك: سنة شهر دخوله الملاك، و/أو تشرين الأوّل من السنة المختارة يدوياً بملفه. */
function eocHalfEventYears(array $emp): array {
    $o = [];
    $td = (string)($emp['titularization_date'] ?? '');
    if ($td !== '' && $td !== '0000-00-00' && substr($td, 0, 4) > '1900') { $sy = schoolYearOfDate($td); if ($sy) $o[$sy] = true; }
    $my = (int)($emp['eoc_half_salary_year'] ?? 0);
    if ($my >= 2000) $o[$my . '-' . ($my + 1)] = true;
    return array_keys($o);
}
/**
 * بعد تغيير خيار المدرسة (من $old إلى $new، '' = مطفأ): إعادة حساب سنة «نصف الراتب» لكل أستاذ ملاك بالمدرسة يتبع خيارها (لا اختيار خاصّ بملفه)
 * وسنته تقع من أبكر السنتين فطلوع. الأشهر المدفوعة بسنين سابقة تبقى محميّة كعادة recalcEmployeeYear (تُعلَن بـmsa_recalc_skipped). يرجع ['n' => عدد الأساتذة, 'skipped' => أسماء مَن بقيت أشهرهم المدفوعة].
 */
function eocHalfExtraRecalcSchool(PDO $db, int $sid, string $old, string $new): array {
    $res = ['n' => 0, 'skipped' => []];
    if ($old === $new) return $res;
    require_once __DIR__ . '/payroll_calculator.php';
    $starts = array_map(fn($s) => (int)substr($s, 0, 4), array_filter([$old, $new], fn($s) => $s !== ''));
    if (!$starts) return $res;
    $minStart = min($starts);
    $st = $db->prepare("SELECT * FROM employees WHERE school_id = ? AND is_deleted = 0 AND employee_type = 'enseignant_titulaire' AND eoc_half_extra IS NULL");
    $st->execute([$sid]);
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $e) {
        $hit = false;
        foreach (eocHalfEventYears($e) as $sy) {
            if ((int)substr($sy, 0, 4) < $minStart) continue;
            try { recalcEmployeeYear((int)$e['id'], $sy); $hit = true; } catch (Throwable $t) {}
            if (!empty($GLOBALS['msa_recalc_skipped'][(int)$e['id']][$sy])) $res['skipped'][] = trim((string)($e['first_name_ar'] ?? '') . ' ' . (string)($e['last_name_ar'] ?? '')) . ' (' . $sy . ')';
        }
        if ($hit) $res['n']++;
    }
    return $res;
}
/**
 * 🌍⚖️ (2026-11-16 «محل ما منختار الجنسية زيد الفليبينية والأثيوبية والبنغلادش وكمان اقدر أنا اكتب الجنسية · بس نحط غير لبناني ما نحسم 8,5 ·
 *  بملفّو بمحلّ الضمان: نهاية الخدمة والمرض والأمومة والتعويضات العائلية مضوّيين أو مطفيّين حسب القانون وأنا إذا بدّي بختار ·
 *  إذا كان ذكر نحطّ الجنسيّة بصيغة المذكّر · منطبّق القانون بكل الأشهر والسنين»).
 *  القانون (المادة 9 من قانون الضمان، الأجراء الأجانب): «لا يخضع أرباب العمل للموجبات المتعلّقة بفرع نهاية الخدمة إلّا إذا كان يحقّ
 *  للأجراء الاستفادة من تقديمات هذا النوع» ⇒ غير اللبناني: نهاية الخدمة مطفأة، والمرض والأمومة والتعويضات العائلية تبقى؛
 *  اللاجئ الفلسطيني معفى من شرط المعاملة بالمثل ⇒ نهاية الخدمة تبقى عنده. المصدر الواحد للجنسيّة وللفروع = هذه الدوال.
 */
function natOptions(): array {
    return [
        'lebanese'    => ['m' => 'لبناني',    'f' => 'لبنانية',    'fm' => 'Libanais',     'ff' => 'Libanaise',      'syn' => ['lebanese', 'libanais', 'libanaise', 'lebanaise', 'liban', 'lebanon', 'لبنان']],
        'syrian'      => ['m' => 'سوري',      'f' => 'سورية',      'fm' => 'Syrien',       'ff' => 'Syrienne',       'syn' => ['syrian', 'syrien', 'syrienne', 'syrie', 'syria', 'سوريا']],
        'palestinian' => ['m' => 'فلسطيني',   'f' => 'فلسطينية',   'fm' => 'Palestinien',  'ff' => 'Palestinienne',  'syn' => ['palestinian', 'palestinien', 'palestinienne', 'palestine', 'فلسطين']],
        'egyptian'    => ['m' => 'مصري',      'f' => 'مصرية',      'fm' => 'Égyptien',     'ff' => 'Égyptienne',     'syn' => ['egyptian', 'egyptien', 'egyptienne', 'egypte', 'egypt', 'مصر']],
        'filipino'    => ['m' => 'فيليبيني',  'f' => 'فيليبينية',  'fm' => 'Philippin',    'ff' => 'Philippine',     'syn' => ['filipino', 'filipina', 'philippines', 'فلبيني', 'فلبينية', 'فليبيني', 'فليبينية', 'الفيليبين', 'الفلبين']],
        'ethiopian'   => ['m' => 'أثيوبي',    'f' => 'أثيوبية',    'fm' => 'Éthiopien',    'ff' => 'Éthiopienne',    'syn' => ['ethiopian', 'ethiopien', 'ethiopienne', 'ethiopie', 'ethiopia', 'اثيوبيا', 'حبشي', 'حبشية']],
        'bangladeshi' => ['m' => 'بنغلادشي',  'f' => 'بنغلادشية',  'fm' => 'Bangladais',   'ff' => 'Bangladaise',    'syn' => ['bangladeshi', 'bangladesh', 'بنغلادش', 'بنغلاديش', 'بنغلاديشي', 'بنغلاديشية', 'بنقلادش', 'بنقلادشي', 'بنقلادشية', 'بنغالي', 'بنغالية']],
    ];
}
/** تسوية نصّ الجنسيّة للمطابقة: أحرف صغيرة، بلا تشكيل ولا نبرات، أ/إ/آ = ا، ة = ه، ى = ي، بلا «ال» التعريف وبلا فراغات. */
function natNorm($s): string {
    $s = mb_strtolower(trim((string)$s), 'UTF-8');
    $s = preg_replace('/[\x{064B}-\x{0652}\x{0640}]/u', '', $s);
    $s = str_replace(['أ', 'إ', 'آ', 'ة', 'ى', 'é', 'è', 'ê'], ['ا', 'ا', 'ا', 'ه', 'ي', 'e', 'e', 'e'], $s);
    $s = preg_replace('/\s+/u', '', $s);
    return (string)preg_replace('/^ال/u', '', $s);
}
/** مفتاح الجنسيّة من أيّ كتابة مخزّنة («Syrie»، «اثيوبية»، «libanaise»…): مفتاح من natOptions، أو 'other' (أخرى بلا تحديد)، أو 'custom' (جنسيّة مكتوبة باليد). الفارغ = لبناني. */
function natKey($raw): string {
    static $map = null;
    if ($map === null) {
        $map = [];
        foreach (natOptions() as $k => $o) foreach (array_merge([$k, $o['m'], $o['f'], $o['fm'], $o['ff']], $o['syn']) as $w) $map[natNorm($w)] = $k;
    }
    $raw = trim((string)$raw);
    if ($raw === '') return 'lebanese';
    foreach (array_merge([$raw], preg_split('~\s*[/|،,]\s*~u', $raw) ?: []) as $part) { $n = natNorm($part); if ($n !== '' && isset($map[$n])) return $map[$n]; }
    if (in_array(natNorm($raw), ['other', 'autre', 'اخري', 'غير', 'غيرها'], true)) return 'other';
    return 'custom';
}
/** ما يُخزَّن بعمود الجنسيّة: المفتاح المعروف، وإلا النصّ كما كتبه. */
function natStore($raw): string { $k = natKey($raw); return $k === 'custom' ? trim((string)$raw) : $k; }
/** تسمية الجنسيّة حسب الجنس («إذا كان ذكر نحطّ الجنسيّة بصيغة المذكّر»): ذكر = لبناني، أنثى/آنسة = لبنانية، غير محدَّد = $unknown ('m' أو 'f'). المكتوبة باليد تبقى كما هي. */
function natLabel($raw, $gender = '', bool $fr = false, string $unknown = 'm'): string {
    $k = natKey($raw); $o = natOptions()[$k] ?? null;
    if (!$o) return $k === 'other' ? ($fr ? 'Autre' : 'أخرى') : trim((string)$raw);
    $sx = function_exists('genderSexOf') ? genderSexOf($gender) : ''; if ($sx === '') $sx = $unknown;
    return $fr ? $o[$sx === 'f' ? 'ff' : 'fm'] : $o[$sx === 'f' ? 'f' : 'm'];
}
/** الجنسيّة بالمستندات والنماذج (عربي): اللبناني «لبنانية» كما كانت بكل النماذج (صفة «الجنسيّة»)، والجنسيّة المعروفة بتسميتها العربية حسب الجنس بدل المفتاح الخام (syrian/filipino…)، والمكتوبة باليد كما هي. */
function natDocAr(array $emp): string {
    $raw = trim((string)($emp['nationality'] ?? '')); if ($raw === '') return '';
    $k = natKey($raw);
    if ($k === 'lebanese') return 'لبنانية';
    return isset(natOptions()[$k]) ? natLabel($raw, $emp['gender'] ?? '', false, 'f') : $raw;
}
/** الجنسيّة بالمستندات اللاتينية: فرنسي بصيغة «nationalité» المؤنّثة (libanaise، syrienne…)، إنكليزي Lebanese/Syrian…؛ المكتوبة باليد كما هي. */
function natDocLat(array $emp, bool $fr): string {
    $raw = trim((string)($emp['nationality'] ?? '')); if ($raw === '') return '';
    $k = natKey($raw); $o = natOptions()[$k] ?? null;
    if (!$o) return $raw;
    return $fr ? mb_strtolower($o['ff'], 'UTF-8') : ucfirst($k);
}
/** ⚖️ فروع الضمان حسب القانون لهذا الملف: المرض والأمومة للكل · التعويضات العائلية للموظف (قانون العمل) · نهاية الخدمة للموظف اللبناني أو الفلسطيني (المادة 9). */
function cnssBranchLaw(array $emp): array {
    $isEmp = ($emp['employee_type'] ?? '') === 'employe';
    $k = natKey($emp['nationality'] ?? '');
    return ['maladie' => 1, 'family' => $isEmp ? 1 : 0, 'eos' => ($isEmp && in_array($k, ['lebanese', 'palestinian'], true)) ? 1 : 0];
}
/** الفرع مضوّى؟ اختياره بالملف (cnss_br_* = 0/1) يغلب؛ الفارغ (NULL) = تلقائياً حسب القانون. بلوغ الـ64 يبقى شرطاً مستقلاً فوقه (employeExemptEos64). */
function cnssBranchOn(array $emp, string $br): bool {
    $c = 'cnss_br_' . $br;
    if (array_key_exists($c, $emp) && $emp[$c] !== null && $emp[$c] !== '') return (int)$emp[$c] === 1;
    return (bool)(cnssBranchLaw($emp)[$br] ?? 1);
}
/** تركيب ذاتي: أعمدة اختيار الفروع بملف الموظف (NULL = حسب القانون). */
function ensureCnssBranchColumns20261116(): void {
    static $done = false; if ($done) return; $done = true;
    try {
        $db = getDB();
        foreach (['cnss_br_maladie', 'cnss_br_family', 'cnss_br_eos'] as $c) {
            if (!msaHasCol($db, 'employees', $c)) {
                $db->exec("ALTER TABLE employees ADD COLUMN `$c` TINYINT(1) NULL DEFAULT NULL");
            }
        }
    } catch (Throwable $e) { /* لا تكسر الصفحة */ }
}
/**
 * ⚖️ تطبيق فروع الملف على الأشهر المخزّنة «بكل الأشهر والسنين» (قراره 2026-11-16 «هيدا برنامج وقانون») — حصّتا المدرسة فقط
 * (تعويضات عائلية 6٪ ونهاية خدمة 8,5٪): لا تدخلان بالراتب ولا بالصافي، فالتعديل جراحي على العمودين وحدهما والمدفوع يبقى مدفوعاً.
 * فرع مطفأ ⇒ صفر بكل الأشهر. فرع رجع مضوّى بهذا الحفظ ($rebuild*) وحصّته صفر بشهر عليه ضمان ⇒ تُبنى من الأجر الخاضع المخزّن (كـbackfillEmployerCharges)، وبعد الـ64 تبقى صفراً.
 * نسخة للصفوف المتأثّرة بـ _ms_bk_cnssbr1116 قبل أيّ تعديل. يرجّع عدد الصفوف المعدَّلة.
 */
function cnssBranchesApplyStored(PDO $db, int $empId, bool $rebuildFam = false, bool $rebuildEos = false): int {
    $n = 0;
    try {
        $st = $db->prepare("SELECT * FROM employees WHERE id = ?"); $st->execute([$empId]);
        $emp = $st->fetch(PDO::FETCH_ASSOC);
        if (!$emp || ($emp['employee_type'] ?? '') !== 'employe') return 0;
        $famOn = cnssBranchOn($emp, 'family'); $eosOn = cnssBranchOn($emp, 'eos');
        $rs = $db->prepare("SELECT id, month, year, cnss_amount_lbp, school_family_comp_6_lbp f6, school_end_of_service_8_5_lbp e85 FROM monthly_salaries WHERE employee_id = ?");
        $rs->execute([$empId]);
        $todo = [];
        foreach ($rs->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $m = (int)$r['month']; $y = (int)$r['year']; $f6 = (int)round((float)$r['f6']); $e85 = (int)round((float)$r['e85']);
            $cr = getRateAsOf('cnss_employee_rate', $m, $y, 3) / 100;
            $subj = ($cr > 0 && (float)$r['cnss_amount_lbp'] > 0) ? ((float)$r['cnss_amount_lbp'] / $cr) : 0;
            $nf = $f6; $ne = $e85;
            if (!$famOn) $nf = 0;
            elseif ($rebuildFam && $f6 === 0 && $subj > 0) $nf = (int)floor(clampCnssBase($subj, 'allocations_familiales', $m, $y) * (getRateAsOf('family_compensation_rate', $m, $y, 6) / 100));
            if (!$eosOn) $ne = 0;
            elseif ($rebuildEos && $e85 === 0 && $subj > 0 && !employeExemptEos64($emp, $m, $y)) $ne = (int)floor(clampCnssBase($subj, 'fin_de_service', $m, $y) * (getRateAsOf('end_of_service_rate', $m, $y, 8.5) / 100));
            if ($nf !== $f6 || $ne !== $e85) $todo[] = [(int)$r['id'], $nf, $ne];
        }
        if (!$todo) return 0;
        $db->exec("CREATE TABLE IF NOT EXISTS _ms_bk_cnssbr1116 LIKE monthly_salaries");
        $db->exec("INSERT IGNORE INTO _ms_bk_cnssbr1116 SELECT * FROM monthly_salaries WHERE id IN (" . implode(',', array_column($todo, 0)) . ")");
        $up = $db->prepare("UPDATE monthly_salaries SET school_family_comp_6_lbp = ?, school_end_of_service_8_5_lbp = ? WHERE id = ?");
        foreach ($todo as [$id, $nf, $ne]) { $up->execute([$nf, $ne, $id]); $n++; }
        if (function_exists('logAudit')) { try { logAudit('update', 'monthly_salaries', $empId, 'فروع الضمان', 'تطبيق فروع الملف على ' . $n . ' شهراً (عائلي ' . ($famOn ? 'مضوّى' : 'مطفأ') . ' · نهاية خدمة ' . ($eosOn ? 'مضوّاة' : 'مطفأة') . ')'); } catch (Throwable $e) {} }
    } catch (Throwable $e) { /* لا تكسر الحفظ */ }
    return $n;
}
/** 🩹 مرّة واحدة: كل موظف (قانون العمل) غير لبناني فرعه مطفأ بالقانون وله حصّة مخزّنة ⇒ تُصفَّر بكل السنين (فلاغ heal_cnss_branches_20261116). */
function healCnssBranches_20261116(): void {
    static $done = false; if ($done) return; $done = true;
    try {
        if (strpos((string)getSetting('heal_cnss_branches_20261116', ''), 'done') === 0) return;
        ensureCnssBranchColumns20261116();
        $db = getDB();
        $ids = $db->query("SELECT DISTINCT e.id FROM employees e JOIN monthly_salaries ms ON ms.employee_id = e.id
            WHERE e.is_deleted = 0 AND e.employee_type = 'employe' AND ms.school_end_of_service_8_5_lbp > 0
              AND LOWER(TRIM(COALESCE(e.nationality, ''))) NOT IN ('', 'lebanese')")->fetchAll(PDO::FETCH_COLUMN);
        $rows = 0; $who = [];
        foreach ($ids as $id) {
            $st = $db->prepare("SELECT * FROM employees WHERE id = ?"); $st->execute([(int)$id]); $emp = $st->fetch(PDO::FETCH_ASSOC);
            if (!$emp || cnssBranchOn($emp, 'eos')) continue;
            $k = cnssBranchesApplyStored($db, (int)$id);
            if ($k) { $rows += $k; $who[] = (int)$id; }
        }
        setSetting('heal_cnss_branches_20261116', 'done: rows=' . $rows . ' emps=' . implode(',', $who) . ' @' . date('Y-m-d H:i'));
    } catch (Throwable $ex) {
        try { setSetting('heal_cnss_branches_20261116', 'err: ' . mb_substr($ex->getMessage(), 0, 200)); } catch (Throwable $e2) {}
    }
}
/**
 * ⚖️🩹 (2026-09-26 «الموظف الخاضع لقانون العمل وصار عمره 64 وبعده يشتغل ما بيخضع لتعويض نهاية الخدمة»):
 * أشهر مخزّنة لموظف (employe) بلغ 64 بنهاية الشهر ولا تزال تحمل حصّة نهاية الخدمة ٨.٥٪ ⇒ إعادة حساب سنته
 * بالمسار الآمن recalcEmployeeYear (المدفوع بسنة سابقة محميّ ويبقى ظاهراً بالفحص الشامل month_stale). كل 3 ساعات.
 */
/** ⚖️ المصدر الواحد: موظف قانون العمل (employe) بلغ 64 بنهاية الشهر ⇒ معفى من فرع نهاية الخدمة ٨.٥٪ تلقائياً (بلا مفتاح) */
function employeExemptEos64(array $emp, int $month, int $year): bool {
    if (($emp['employee_type'] ?? '') !== 'employe') return false;
    // ⚖️ (2026-12-06، قراره «صح»): كالصندوق — شهر بلوغ الـ64 نفسه يبقى خاضعاً لـ٨,٥٪، والإعفاء من الشهر التالي
    $age = ageOnDate($emp['birth_date'] ?? '', date('Y-m-d', strtotime(sprintf('%04d-%02d-01', $year, $month) . ' -1 day')));
    return $age !== null && $age >= 64;
}
/**
 * ⚖️ (2026-11-26، المدير: «بس يصير 64 ببطّل في حسم صندوق تعويضات حتى لو بقي الأستاذ بالمدرسة… ما في داعي تسألني» + «في أستاذ بلغ 64 وبعدك عم تدفّعني عنّو»):
 * أستاذ الملاك ببلوغه 64 (بنهاية شهر الراتب) ⇒ صندوق التعويضات ٦٪ عنه وعن المدرسة (+ حسم الدرجة) يتوقّف **تلقائياً بالقانون** من ذلك الشهر —
 * بلا قرار «يبقى» ولا مفتاح keep_working_past_64 (كما الموظف مع نهاية الخدمة ٨,٥٪). الضمان وضريبة الدخل يبقيان. المصدر الواحد للمحرّك وللشفاء.
 */
/** تاريخ بلوغ الـ64 (Y-m-d) أو '' إن لا تاريخ ولادة صالح. المصدر الواحد لكل شاشة تعرض هذا التاريخ. */
function emp64Date(array $emp): string { $b = (string)($emp['birth_date'] ?? ''); return ($b !== '' && $b > '1900-01-01') ? date('Y-m-d', strtotime($b . ' +64 years')) : ''; }
/** بلغ الـ64 بتاريخ معيّن (افتراضياً اليوم)؟ المصدر الواحد للشاشات والإفادات (العرض) — الحساب يمرّ من titulaireExemptEoc64 / employeExemptEos64. */
function empPast64(array $emp, ?string $date = null): bool { $d = emp64Date($emp); return $d !== '' && $d <= ($date ?: date('Y-m-d')); }
/** 🔒 المصدر الواحد لعرض «خاضع لصندوق التعويضات؟» اليوم: مفتاح الملفّ + سنّ الـ64 (ملاك بلغ 64 = لا). كل شاشة/إفادة/بطاقة تسأل هنا لا العمود eoc_subject مباشرة. */
function empEocSubjectNow(array $emp): bool { return (int)($emp['eoc_subject'] ?? 0) === 1 && !titulaireExemptEoc64($emp, (int)date('n'), (int)date('Y')); }
// ⚖️ (2026-12-06، قراره: «الصندوق بيوقفو بنهاية الشهر») شهر بلوغ الـ64 نفسه يبقى خاضعاً للصندوق كاملاً؛ التوقّف من الشهر التالي ⇒ العمر يُقاس بآخر يوم من الشهر **السابق**.
function titulaireExemptEoc64(array $emp, int $month, int $year): bool {
    if (($emp['employee_type'] ?? '') !== 'enseignant_titulaire') return false;
    $age = ageOnDate($emp['birth_date'] ?? '', date('Y-m-d', strtotime(sprintf('%04d-%02d-01', $year, $month) . ' -1 day')));
    return $age !== null && $age >= 64;
}
/** 🩹 (2026-12-06) مرّة واحدة: أشهر بلوغ الـ64 المخزّنة بلا صندوق ترجع خاضعة (القاعدة أعلاه).
 *  سنة مدفوعة سابقة (لا يعيدها المحرّك): أعمدة الصندوق/الضريبة/الصافي تُنسخ من الشهر السابق بشرط أنّ الراتب والضمان مطابقان له؛ السنة الحالية وما بعدها: إعادة حساب السنة بالمحرّك.
 *  نسخة قبل الكتابة بـ_bk_ms_64month_1206. */
function heal64BirthMonthFund20261206(): void {
    if (function_exists('isViewer') && isViewer()) return;
    $key = 'heal_64_birth_month_fund_20261206';
    try {
        if (getSetting($key, '') !== '') return;
        $db = getDB(); $cur = currentSchoolYear(); $done = []; $skip = [];
        $rows = $db->query("SELECT ms.*, e.employee_type et FROM employees e JOIN monthly_salaries ms ON ms.employee_id = e.id
            WHERE e.is_deleted = 0 AND e.birth_date > '1900-01-01' AND COALESCE(ms.is_indemnity_month,0) = 0 AND COALESCE(e.eoc_subject,0) = 1
              AND ms.year = YEAR(e.birth_date) + 64 AND ms.month = MONTH(e.birth_date) AND ms.caisse_amount_lbp = 0 AND ms.base_plus_echelon_lbp > 0")->fetchAll(PDO::FETCH_ASSOC);
        $db->exec("CREATE TABLE IF NOT EXISTS _bk_ms_64month_1206 LIKE monthly_salaries");
        foreach ($rows as $r) {
            $id = (int)$r['id']; $eid = (int)$r['employee_id'];
            $p = $db->query("SELECT * FROM monthly_salaries WHERE employee_id = $eid AND (year * 12 + month) = " . ((int)$r['year'] * 12 + (int)$r['month'] - 1) . " AND COALESCE(is_indemnity_month,0) = 0")->fetch(PDO::FETCH_ASSOC);
            if (!$p || (float)$p['caisse_amount_lbp'] <= 0) { $skip[] = "#$eid: السابق بلا صندوق"; continue; }
            $db->exec("REPLACE INTO _bk_ms_64month_1206 SELECT * FROM monthly_salaries WHERE id = $id");
            if ((string)$r['school_year'] >= $cur) {   // سنة حيّة: المحرّك (القاعدة الجديدة) يعيدها
                if ((int)$r['is_paid']) { $skip[] = "#$eid: مدفوع بالسنة الحالية"; continue; }
                recalcEmployeeYear($eid, (string)$r['school_year']); $done[] = "#$eid " . $r['month'] . '/' . $r['year'] . ' recalc'; continue;
            }
            $same = true; foreach (['base_plus_echelon_lbp', 'extra_lbp', 'prime_fixe_lbp', 'aide_complementaire_lbp', 'cnss_amount_lbp', 'family_allowance_lbp', 'eoc_grade_lbp'] as $c) if (abs((float)$r[$c] - (float)$p[$c]) > 0.5) $same = false;
            if (!$same) { $skip[] = "#$eid: الراتب يختلف عن الشهر السابق"; continue; }
            $due = (float)$p['net_salary_lbp'] + (float)$r['family_allowance_lbp'] + (float)$r['transport_lbp']; $rate = (float)$r['exchange_rate'];
            $db->prepare("UPDATE monthly_salaries SET caisse_amount_lbp = ?, school_eoc_6_lbp = ?, taxable_base_lbp = ?, income_tax_lbp = ?, total_retenues_lbp = ?, net_salary_lbp = ?, net_salary_usd = ?, total_due_lbp = ?, total_due_usd = ? WHERE id = ?")
               ->execute([$p['caisse_amount_lbp'], $p['school_eoc_6_lbp'], $p['taxable_base_lbp'], $p['income_tax_lbp'], $p['total_retenues_lbp'], $p['net_salary_lbp'], $p['net_salary_usd'], $due, $rate > 0 ? round($due / $rate, 2) : $r['total_due_usd'], $id]);
            $done[] = "#$eid " . $r['month'] . '/' . $r['year'];
        }
        // 👷 الموظف (قانون العمل): حصّة المدرسة لنهاية الخدمة ٨,٥٪ بشهر البلوغ ترجع (عمود على المدرسة فقط — لا يمسّ صافي الموظف ولا مستحقّه)
        $er = $db->query("SELECT ms.id, ms.employee_id, ms.year, ms.month, ms.school_year, ms.is_paid, ms.base_plus_echelon_lbp b, ms.extra_lbp x, ms.prime_fixe_lbp pf, ms.aide_complementaire_lbp ai, ms.cnss_amount_lbp cn
            FROM employees e JOIN monthly_salaries ms ON ms.employee_id = e.id
            WHERE e.is_deleted = 0 AND e.employee_type = 'employe' AND e.birth_date > '1900-01-01' AND COALESCE(ms.is_indemnity_month,0) = 0
              AND ms.year = YEAR(e.birth_date) + 64 AND ms.month = MONTH(e.birth_date) AND ms.school_end_of_service_8_5_lbp = 0 AND ms.base_plus_echelon_lbp > 0")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($er as $r) {
            $id = (int)$r['id']; $eid = (int)$r['employee_id'];
            $p = $db->query("SELECT * FROM monthly_salaries WHERE employee_id = $eid AND (year * 12 + month) = " . ((int)$r['year'] * 12 + (int)$r['month'] - 1) . " AND COALESCE(is_indemnity_month,0) = 0")->fetch(PDO::FETCH_ASSOC);
            if (!$p || (float)$p['school_end_of_service_8_5_lbp'] <= 0) continue;   // السابق بلا ٨,٥٪ ⇒ ليس من هذه الحالة (غير خاضع أصلاً)
            $db->exec("REPLACE INTO _bk_ms_64month_1206 SELECT * FROM monthly_salaries WHERE id = $id");
            if ((string)$r['school_year'] >= $cur && !(int)$r['is_paid']) { recalcEmployeeYear($eid, (string)$r['school_year']); $done[] = "#$eid " . $r['month'] . '/' . $r['year'] . ' eos recalc'; continue; }
            if (abs((float)$r['b'] - (float)$p['base_plus_echelon_lbp']) > 0.5 || abs((float)$r['x'] - (float)$p['extra_lbp']) > 0.5 || abs((float)$r['pf'] - (float)$p['prime_fixe_lbp']) > 0.5 || abs((float)$r['ai'] - (float)$p['aide_complementaire_lbp']) > 0.5 || abs((float)$r['cn'] - (float)$p['cnss_amount_lbp']) > 0.5) { $skip[] = "#$eid eos: الراتب يختلف عن الشهر السابق"; continue; }
            $db->prepare("UPDATE monthly_salaries SET school_end_of_service_8_5_lbp = ? WHERE id = ?")->execute([$p['school_end_of_service_8_5_lbp'], $id]);
            $done[] = "#$eid " . $r['month'] . '/' . $r['year'] . ' eos';
        }
        if (function_exists('logAudit')) logAudit('heal_64_birth_month_fund', 'monthly_salaries', 0, null, ['done' => $done, 'skip' => $skip]);
        if ($skip) setSetting($key . '_skip', mb_substr(implode(' | ', $skip), 0, 240));
        setSetting($key, 'done: ' . implode(', ', $done) . ' @' . date('Y-m-d H:i'));
    } catch (Throwable $e) { try { setSetting($key . '_err', mb_substr($e->getMessage(), 0, 200)); } catch (Throwable $e2) {} }
}
/** 🧾 (2026-12-06، مقارنة ر5 مع برنامجه القديم + «برنامجك لازم يكون مشيَّك وما في ولا نقطة غلط»):
 *  شهر مخزَّن لخاضعٍ لضريبة الدخل، راتبه > 0، ضريبته 0 و«الخاضع» مخزَّن 0 (صفوف منقولة/محسوبة قبل ضبط الملفّ) ⇒ ر5/ر10 كانا يضعان راتبه بخانة
 *  «مبالغ معفاة أخرى» بدل «الخاضع» ثمّ «التنزيل العائلي». الكاشف يكتب الخاضع بقاعدة المحرّك نفسها (الأساس [+الدرجة] [+الإضافي] [+المساعدة] − الصندوق − حسم الدرجة).
 *  لا يمسّ راتباً ولا ضريبة ولا صافياً. سنة 2026 وما بعدها (التصاريح غير المقفلة). نسخة القيمة القديمة بـ_bk_ms_taxbase_1206. كل 3 ساعات + عند الطلب. */
function taxableBaseStoredMissingSql(): string {
    return "FROM monthly_salaries ms JOIN employees e ON e.id = ms.employee_id
        WHERE e.is_deleted = 0 AND e.tax_subject = 1 AND ms.year >= 2026 AND COALESCE(ms.is_indemnity_month,0) = 0 AND ms.taxable_base_lbp = 0 AND ms.income_tax_lbp = 0
          AND (ms.base_plus_echelon_lbp + ms.extra_lbp + ms.prime_fixe_lbp + ms.aide_complementaire_lbp) > 0";
}
function healTaxableBaseStored(bool $force = false): int {
    if (!$force && !healGateOpen('heal_taxable_base_stored')) return 0;
    $n = 0;
    try {
        $db = getDB();
        $rows = $db->query("SELECT ms.id, ms.employee_id, ms.year, ms.month, ms.base_salary_lbp b, ms.echelon_value_lbp ech, ms.extra_lbp x, ms.prime_fixe_lbp pf, ms.aide_complementaire_lbp ai, ms.caisse_amount_lbp c, ms.eoc_grade_lbp g " . taxableBaseStoredMissingSql())->fetchAll(PDO::FETCH_ASSOC);
        if (!$rows) return 0;
        $db->exec("CREATE TABLE IF NOT EXISTS _bk_ms_taxbase_1206 (id BIGINT PRIMARY KEY, employee_id INT, year INT, month INT, old_taxable DECIMAL(18,2), new_taxable DECIMAL(18,2), at DATETIME)");
        $emps = []; $up = $db->prepare("UPDATE monthly_salaries SET taxable_base_lbp = ? WHERE id = ? AND taxable_base_lbp = 0 AND income_tax_lbp = 0");
        $bk = $db->prepare("REPLACE INTO _bk_ms_taxbase_1206 (id, employee_id, year, month, old_taxable, new_taxable, at) VALUES (?, ?, ?, ?, 0, ?, NOW())");
        foreach ($rows as $r) {
            $eid = (int)$r['employee_id'];
            if (!isset($emps[$eid])) $emps[$eid] = $db->query("SELECT * FROM employees WHERE id = $eid")->fetch(PDO::FETCH_ASSOC);
            $e = $emps[$eid];
            if (!$e || !monthSubjectTo($e, 'finance', (int)$r['year'], (int)$r['month'])) continue;   // ترك المالية ⇒ الخاضع 0 صحيح
            $tb = (float)$r['b'] + ((int)($e['tax_includes_echelon'] ?? 1) ? (float)$r['ech'] : 0) + ((int)($e['tax_includes_extra'] ?? 1) ? (float)$r['x'] + (float)$r['pf'] : 0) + ((int)($e['tax_includes_prime_aide'] ?? 1) ? (float)$r['ai'] : 0);
            $tb = floor(max(0, $tb - (float)$r['c'] - (float)$r['g']));
            if ($tb <= 0) continue;
            if (function_exists('expectedMonthlyTax') && (float)expectedMonthlyTax($e, $tb, (int)$r['month'], (int)$r['year'], $db) > 0.5) continue;   // لو كان عليه ضريبة فالأمر ليس «خانة» — يبقى لفحص tax_stale ولا يُخفى
            $bk->execute([(int)$r['id'], $eid, (int)$r['year'], (int)$r['month'], $tb]); $up->execute([$tb, (int)$r['id']]); $n += $up->rowCount();
        }
        if ($n) logAudit('heal_taxable_base_stored', 'monthly_salaries', 0, null, ['rows' => $n]);
    } catch (Throwable $e) { /* لا نُعطّل الصفحة */ }
    return $n;
}
/** مرّة واحدة بعد النشر: تشغيل الكاشف فوراً (بلا انتظار البوّابة) وتسجيل النتيجة لتُقرأ من الأونلاين. */
function healTaxableBaseStored20261206(): void {
    if (function_exists('isViewer') && isViewer()) return;
    $key = 'heal_taxable_base_stored_20261206';
    try {
        if (getSetting($key, '') !== '') return;
        $db = getDB(); $n = healTaxableBaseStored(true);
        $left = (int)$db->query("SELECT COUNT(*) " . taxableBaseStoredMissingSql())->fetchColumn();
        setSetting($key, "done: rows=$n left=$left @" . date('Y-m-d H:i'));
    } catch (Throwable $e) { try { setSetting($key . '_err', mb_substr($e->getMessage(), 0, 200)); } catch (Throwable $e2) {} }
}
/** 🩹 يعيد حساب سنوات أساتذة الملاك الذين لهم شهر مخزّن بعد الـ64 وما زال يحمل صندوق التعويضات. 🔒 المدفوع بسنة سابقة محميّ (صُرِّح عنه للصندوق) ويبقى. كل 3 ساعات. */
function healTitulaire64Eoc(bool $force = false): int {
    if (!$force && !healGateOpen('heal_titulaire64_eoc')) return 0;
    $n = 0;
    try {
        $db = getDB();
        $rows = $db->query("SELECT DISTINCT ms.employee_id, ms.school_year FROM monthly_salaries ms JOIN employees e ON e.id = ms.employee_id
            WHERE e.is_deleted = 0 AND e.employee_type = 'enseignant_titulaire' AND e.birth_date IS NOT NULL AND e.birth_date > '1900-01-01'
              AND (ms.caisse_amount_lbp > 0 OR ms.school_eoc_6_lbp > 0 OR ms.eoc_grade_lbp > 0)
              AND TIMESTAMPDIFF(YEAR, e.birth_date, DATE_SUB(CONCAT(ms.year, '-', LPAD(ms.month, 2, '0'), '-01'), INTERVAL 1 DAY)) >= 64
              AND ms.school_year >= " . $db->quote(currentSchoolYear()) . "")->fetchAll(PDO::FETCH_ASSOC);   // 🔒 السنة الحالية وما بعدها فقط: السنوات السابقة (مدفوعة أو لا) صُرِّح عنها ولا تُمسّ
        foreach ($rows as $r) { if (recalcEmployeeYear((int)$r['employee_id'], (string)$r['school_year']) > 0) $n++; }
        if ($n) logAudit('heal_titulaire64_eoc', 'monthly_salaries', 0, null, ['employee_years' => $n]);
    } catch (Throwable $e) { /* لا نُعطّل الصفحة */ }
    return $n;
}
function healEmploye64EndOfService(bool $force = false): int {
    if (!$force && !healGateOpen('heal_employe64_eos')) return 0;
    $n = 0;
    try {
        $db = getDB();
        $rows = $db->query("SELECT DISTINCT ms.employee_id, ms.school_year FROM monthly_salaries ms JOIN employees e ON e.id = ms.employee_id
            WHERE e.is_deleted = 0 AND e.employee_type = 'employe' AND e.birth_date IS NOT NULL AND e.birth_date > '1900-01-01'
              AND ms.school_end_of_service_8_5_lbp > 0
              AND TIMESTAMPDIFF(YEAR, e.birth_date, DATE_SUB(CONCAT(ms.year, '-', LPAD(ms.month, 2, '0'), '-01'), INTERVAL 1 DAY)) >= 64
              AND NOT (ms.is_paid = 1 AND ms.school_year < " . $db->quote(currentSchoolYear()) . ")")->fetchAll(PDO::FETCH_ASSOC); // 🔒 المدفوع بسنة سابقة محميّ (يبقى للفحص الشامل)
        foreach ($rows as $r) { if (recalcEmployeeYear((int)$r['employee_id'], (string)$r['school_year']) > 0) $n++; }
        // المنقول بلا محرّك (أساسه صفر بالملف): recalc لا يمسّ حصصه ⇒ تصفير مباشر لعمود ٨.٥٪ وحده (لا يدخل بصافي الموظف ولا مستحقّه)
        $up = $db->prepare("UPDATE monthly_salaries ms JOIN employees e ON e.id = ms.employee_id SET ms.school_end_of_service_8_5_lbp = 0
            WHERE e.is_deleted = 0 AND e.employee_type = 'employe' AND e.birth_date IS NOT NULL AND e.birth_date > '1900-01-01'
              AND ms.school_end_of_service_8_5_lbp > 0
              AND TIMESTAMPDIFF(YEAR, e.birth_date, DATE_SUB(CONCAT(ms.year, '-', LPAD(ms.month, 2, '0'), '-01'), INTERVAL 1 DAY)) >= 64
              AND NOT (ms.is_paid = 1 AND ms.school_year < ?)");
        $up->execute([currentSchoolYear()]); $z = $up->rowCount();
        if ($n || $z) logAudit('heal_employe64_eos', 'monthly_salaries', 0, null, ['employee_years' => $n, 'rows_zeroed' => $z]);
        $n += $z;
    } catch (Throwable $e) { /* لا نُعطّل الصفحة */ }
    return $n;
}
/**
 * 🩹⚖️ (2026-09-26 ريتا طنوس «6٪ بصندوق التعويضات على الأساس بس» — «بس يدخل ملاك لازم يطبّق عليه متل كل الداخلين تلقائياً»):
 * ملاك خاضع للصندوق له أجر إضافي مخزّن بسنة حالية/مفتوحة ومفتاح «الصندوق يشمل الأجر الإضافي» مطفأ، بينما ملاك مدرسته
 * المتقاضون إضافياً (بند فعّال) أكثريتهم «يشمل» ⇒ تُضوّى الخانة ويُعاد حساب تلك السنوات (المدفوع بسنة سابقة لا يُمسّ). كل 3 ساعات.
 */
function healCadreEocIncludesExtra(bool $force = false): int {
    if (!$force && !healGateOpen('heal_cadre_eoc_extra')) return 0;
    $n = 0;
    try {
        $db = getDB(); $cur = currentSchoolYear();
        $rows = $db->query("SELECT DISTINCT e.id, e.school_id, ms.school_year FROM employees e JOIN monthly_salaries ms ON ms.employee_id = e.id
            WHERE e.is_deleted = 0 AND e.status = 'actif' AND e.employee_type = 'enseignant_titulaire' AND COALESCE(e.eoc_subject, 1) = 1 AND COALESCE(e.eoc_includes_extra, 0) = 0
              AND ms.school_year >= " . $db->quote($cur) . " AND ms.prime_fixe_lbp > 0 AND ms.caisse_amount_lbp > 0
              AND " . leftDateSql('e.') . " = '9999-12-31'
            ORDER BY e.school_id, e.id, ms.school_year")->fetchAll(PDO::FETCH_ASSOC);
        $norm = [];
        foreach ($rows as $r) {
            $sid = (int)$r['school_id'];
            if (!isset($norm[$sid])) {
                $st = $db->query("SELECT SUM(e.eoc_includes_extra = 1) yes, COUNT(*) n FROM employees e WHERE e.school_id = $sid AND e.is_deleted = 0 AND e.status = 'actif' AND e.employee_type = 'enseignant_titulaire' AND e.id <> " . (int)$r['id'] . "
                    AND EXISTS (SELECT 1 FROM employee_bonuses b WHERE b.employee_id = e.id AND b.bonus_type = 'prime_fixe' AND b.is_active = 1 AND b.school_year >= " . $db->quote($cur) . ")")->fetch(PDO::FETCH_ASSOC);
                $norm[$sid] = ((int)$st['n'] > 0 && (int)$st['yes'] * 2 > (int)$st['n']); // الأكثرية «يشمل»
            }
            if (!$norm[$sid]) continue;
            if (isSchoolYearLocked($sid, (string)$r['school_year'])) continue;
            $db->exec("UPDATE employees SET eoc_includes_extra = 1 WHERE id = " . (int)$r['id']);
            $m = (int)recalcEmployeeYear((int)$r['id'], (string)$r['school_year']);
            logAudit('heal_cadre_eoc_includes_extra', 'employees', (int)$r['id'], null, ['sy' => $r['school_year'], 'months' => $m]);
            $n++;
        }
    } catch (Throwable $e) { /* لا نُعطّل الصفحة */ }
    return $n;
}
function healNetMathRows(): int {
    healNetExact_20261115(); // 🔴 أوّلاً: الصافي المخزّن بالليرة (قراره 2026-11-15) — وإلا عُدّت الصفوف المنزَّلة للألف «لا تركب»
    if (!healGateOpen('heal_net_math')) return 0;
    $n = 0;
    try {
        $db = getDB();
        require_once __DIR__ . '/payroll_calculator.php';
        $bad = $db->query("SELECT DISTINCT ms.employee_id, ms.school_year FROM monthly_salaries ms JOIN employees e ON e.id = ms.employee_id
            WHERE e.is_deleted = 0 AND COALESCE(ms.is_paid, 0) = 0 AND ms.school_year >= '2025-2026'
              AND (((ms.base_plus_echelon_lbp + ms.extra_lbp + ms.prime_fixe_lbp + ms.aide_complementaire_lbp) - ms.total_retenues_lbp - ms.net_salary_lbp) NOT BETWEEN -1 AND 1 /* الصافي بالليرة كما هو (2026-11-15) */
                   OR ABS(ms.net_salary_lbp + ms.transport_lbp + COALESCE(ms.family_allowance_lbp, 0) - ms.total_due_lbp) > 1)
            LIMIT 15")->fetchAll(PDO::FETCH_ASSOC);
        if (!$bad) return 0;
        @set_time_limit(300);
        foreach ($bad as $r) { try { if (recalcEmployeeYear((int)$r['employee_id'], $r['school_year']) > 0) $n++; } catch (Throwable $e2) {} }
        if ($n) logAudit('heal_net_math_recalc', 'monthly_salaries', 0, null, ['employees' => $n]);
    } catch (Throwable $e) { /* لا نُعطّل الصفحة */ }
    return $n;
}

/**
 * 🩹 شفاء ذاتي مرّة واحدة (2026-08-06 — حالة مارسيلا داود «الإضافي بالملف صح وبالكشف مش
 * هوي ذاتو»): إعادة الحساب بعد حفظ الملف كانت تصيب السنة التقويمية فقط بينما العلاوات
 * تُحفَظ على السنة المعروضة — فأي تعديل والمستخدم على السنة الجديدة المفتوحة ترك أشهرها
 * المخزّنة على القديم واختلفت الكشوف عن الملف. الكود صُلِّح (recalcEmployeeYear)؛ وهذا
 * الشفاء يصلّح البيانات العالقة الموجودة:
 *   (أ) كل السنين المفتوحة اللاحقة للسنة الجارية: يعاد حسابها بالمحرّك الموحّد
 *       (المعدّون حساب كامل، والمنقولون تركيب علاوات آمن، والتاركون يحميهم حارس المحرّك).
 *   (ب) جراحياً: أي (موظف معدّ، سنة) مخزّنه لا يطابق علاوات ملفه — للحالات القابلة
 *       للمطابقة الدقيقة (مبلغ ل.ل لكل السنة) — يعاد حسابه أيضاً.
 * علامة settings تمنع التكرار؛ والعملية idempotent فلو انقطعت منتصفها تكمل بالفتحة التالية.
 */
function healStaleYearMirror20260806() {
    $flag = 'stale_year_recalc_2026_08_06';
    if (getSetting($flag, '') !== '') return;
    try {
        $db = getDB();
        require_once __DIR__ . '/payroll_calculator.php';
        if (function_exists('set_time_limit')) @set_time_limit(300);
        $cur = currentSchoolYear();
        // (أ) السنين المفتوحة المستقبلية
        $q = $db->prepare("SELECT DISTINCT ms.employee_id, ms.school_year FROM monthly_salaries ms
                           JOIN employees e ON e.id = ms.employee_id
                           WHERE e.is_deleted = 0 AND ms.school_year > ?");
        $q->execute([$cur]);
        $nA = 0;
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $r) {
            try { recalcEmployeeYear((int)$r['employee_id'], $r['school_year']); $nA++; } catch (Exception $e2) {}
        }
        // (ب) جراحي: المعدّون الذين مخزّن سنةٍ ما عندهم لا يطابق علاوات ملفهم (المقارنة الدقيقة فقط)
        $mm = $db->query("SELECT ms.employee_id, ms.school_year FROM monthly_salaries ms
            JOIN employees e ON e.id = ms.employee_id
            WHERE e.is_deleted = 0 AND COALESCE(ms.is_indemnity_month, 0) = 0
              AND " . salaryConfigSql('e.') . "
              AND NOT EXISTS (SELECT 1 FROM employee_bonuses b2 WHERE b2.employee_id = e.id AND b2.school_year = ms.school_year AND b2.is_active = 1
                  AND b2.bonus_type IN ('prime_fixe','aide_complementaire')
                  AND (b2.value_type <> 'amount' OR b2.currency <> 'LBP' OR b2.start_month IS NOT NULL OR b2.end_month IS NOT NULL))
            GROUP BY ms.employee_id, ms.school_year
            HAVING SUM((ms.extra_lbp + ms.prime_fixe_lbp + ms.aide_complementaire_lbp) <>
                (SELECT COALESCE(SUM(b.amount),0) FROM employee_bonuses b WHERE b.employee_id = ms.employee_id AND b.school_year = ms.school_year AND b.is_active = 1
                   AND b.bonus_type IN ('prime_fixe','aide_complementaire') AND b.value_type = 'amount' AND b.currency = 'LBP'
                   AND b.start_month IS NULL AND b.end_month IS NULL)) > 0")->fetchAll(PDO::FETCH_ASSOC);
        $nB = 0;
        foreach ($mm as $r) {
            try { recalcEmployeeYear((int)$r['employee_id'], $r['school_year']); $nB++; } catch (Exception $e2) {}
        }
        setSetting($flag, date('Y-m-d H:i:s'));
        if ($nA || $nB) {
            logAudit('heal_stale_year_mirror', 'monthly_salaries', 0, null,
                     ['future_year_recalcs' => $nA, 'mismatch_recalcs' => $nB]);
        }
    } catch (Exception $e) { /* لا نُعطّل الصفحة — يُعاد بالفتحة التالية لأن العلامة لم تُكتب */ }
}

// 🩹 شفاء ذاتي (مرّة واحدة، 2026-07-29): السنة 2026-2027 فُتحت قبل آلية «نسخ العلاوات مع
// فتح السنة»، فطلعت رواتبها بلا الأجر الإضافي/المكافأة رغم وجودها في 2025-2026 (شكوى p1).
// عند أول فتح صفحة: ينسخ prime_fixe + aide_complementaire من السنة السابقة لكل موظف عنده
// رواتب 2026-2027 وما عنده هذه العلاوات فيها، ثم يعيد حساب أشهر سنته. علامة settings تمنع
// التكرار للأبد (فلا يُعيد إحياء علاوة حذفها المستخدم لاحقاً). لا يلمس النقل (موجود ولا يُدوبل).
/**
 * 🩹 شفاء ذاتي مرّة واحدة (2026-07-30): تصحيح «رقم المدرسة لدى صندوق التعويضات».
 * السبب: تعبئة ذاتية سابقة في official_forms.php كانت تطابق بالاسم `LIKE '%مكسيموس%'`
 * فكتبت رقم مدرسة القديس مكسيموس (75210) على «مركز البطريرك مكسيموس الخامس حكيم» أيضاً
 * (٣ مؤسسات) — فكان البيان الفصلي يُطبَع برقم مؤسسة أخرى. نُفرغ الرقم عن كل مؤسسة
 * ليست المدرسة نفسها، فيُدخله المستخدم يدوياً لكل مدرسة من صفحة المدارس.
 * آمن: لا يمسّ إلا القيمة 75210 المكتوبة آلياً، ولا يُلغي أي رقم أدخله المستخدم لمدرسة أخرى.
 */
function healCaisseNumbers() {
    $flag = 'caisse_number_like_fix_2026_07_30';
    if (getSetting($flag, '') !== '') return;
    try {
        $db = getDB();
        // المدرسة المقصودة فعلاً بالرقم: اسمها يبدأ بـ«مدرسة» (لا «مركز»/«دير»/«دار»)
        $db->exec("UPDATE schools SET caisse_number = NULL
                    WHERE caisse_number = '75210'
                      AND name_ar NOT LIKE 'مدرسة%'");
        setSetting($flag, date('Y-m-d H:i:s'));
    } catch (Exception $e) { /* لا نُعطّل الصفحة */ }
}

/**
 * 🩹 شفاء ذاتي مرّة واحدة (2026-07-31): حذف نهائي لمدرستَي «ثانوية السيدة - مغدوشة»
 * و«ليسيه سان نيقولا» بكل بياناتهما (موظفون/رواتب/علاوات/تاريخ درجات/طلبات فورم)
 * بطلب صريح من المستخدم — لم تعودا موجودتين في البرنامج.
 * المطابقة بالاسم لا بالرقم (تحسّباً لاختلاف الأرقام بين المحلي والأونلاين).
 * قبل الحذف تُحفظ نسخة استرجاع INSERTs في backups/ (كما تفعل صفحة purge_schools).
 */
function healPurgeClosedSchools20260731() {
    $flag = 'purged_maghdouche_nicolas_2026_07_31';
    if (getSetting($flag, '') !== '') return;
    try {
        $db = getDB();
        $ids = $db->query("SELECT id FROM schools
                            WHERE name_ar LIKE '%مغدوشة%' OR name_fr LIKE '%Maghdouch%'
                               OR name_ar LIKE '%نيقولا%' OR name_fr LIKE '%Nicolas%'")
                  ->fetchAll(PDO::FETCH_COLUMN);
        $ids = array_map('intval', $ids);
        if (!$ids) { setSetting($flag, date('Y-m-d H:i') . ' (غير موجودتين)'); return; }
        @set_time_limit(600);
        $in = implode(',', $ids);
        $empIds = $db->query("SELECT id FROM employees WHERE school_id IN ($in)")->fetchAll(PDO::FETCH_COLUMN);
        $empIn = $empIds ? implode(',', array_map('intval', $empIds)) : '0';

        // (1) نسخة استرجاع لكل الصفوف قبل الحذف
        $dumpRows = function ($table, $rows) use ($db) {
            if (!$rows) return "-- $table: 0\n";
            $cols = '`' . implode('`,`', array_keys($rows[0])) . '`';
            $sql = "-- $table (" . count($rows) . ")\n";
            foreach ($rows as $r) {
                $vals = array_map(fn($v) => $v === null ? 'NULL' : $db->quote((string)$v), array_values($r));
                $sql .= "INSERT INTO `$table` ($cols) VALUES (" . implode(',', $vals) . ");\n";
            }
            return $sql . "\n";
        };
        $dump = "-- نسخة استرجاع (حذف مغدوشة + سان نيقولا) — " . date('Y-m-d H:i:s') . "\n-- المدارس: $in\nSET FOREIGN_KEY_CHECKS=0;\n\n";
        $dump .= $dumpRows('schools', $db->query("SELECT * FROM schools WHERE id IN ($in)")->fetchAll(PDO::FETCH_ASSOC));
        $dump .= $dumpRows('employees', $db->query("SELECT * FROM employees WHERE school_id IN ($in)")->fetchAll(PDO::FETCH_ASSOC));
        $dump .= $dumpRows('monthly_salaries', $db->query("SELECT * FROM monthly_salaries WHERE school_id IN ($in) OR employee_id IN ($empIn)")->fetchAll(PDO::FETCH_ASSOC));
        $dump .= $dumpRows('employee_bonuses', $db->query("SELECT * FROM employee_bonuses WHERE employee_id IN ($empIn)")->fetchAll(PDO::FETCH_ASSOC));
        $dump .= $dumpRows('employee_grade_history', $db->query("SELECT * FROM employee_grade_history WHERE employee_id IN ($empIn)")->fetchAll(PDO::FETCH_ASSOC));
        try { $dump .= $dumpRows('info_submissions', $db->query("SELECT * FROM info_submissions WHERE school_id IN ($in) OR employee_id IN ($empIn)")->fetchAll(PDO::FETCH_ASSOC)); } catch (Exception $e) {}
        $dump .= "\nSET FOREIGN_KEY_CHECKS=1;\n";
        $dir = __DIR__ . '/../backups';
        if (!is_dir($dir)) @mkdir($dir, 0775, true);
        @file_put_contents($dir . '/purge_auto_' . date('Ymd_His') . '.sql', $dump);

        // (2) الحذف بترتيب آمن ضمن معاملة واحدة (نفس ترتيب purge_schools.php)
        $db->beginTransaction();
        $db->exec("DELETE FROM employee_bonuses WHERE employee_id IN ($empIn)");
        $db->exec("DELETE FROM employee_grade_history WHERE employee_id IN ($empIn)");
        $db->exec("DELETE FROM monthly_salaries WHERE school_id IN ($in) OR employee_id IN ($empIn)");
        try { $db->exec("DELETE FROM info_submissions WHERE school_id IN ($in) OR employee_id IN ($empIn)"); } catch (Exception $e) {}
        $db->exec("DELETE FROM employees WHERE school_id IN ($in)");
        $db->exec("UPDATE users SET school_id = NULL WHERE school_id IN ($in)");
        $db->exec("DELETE FROM schools WHERE id IN ($in)");
        $db->commit();
        if (function_exists('logAudit')) logAudit('purge', 'schools', 0, null, "auto-heal ids=$in");
        setSetting($flag, date('Y-m-d H:i') . " (ids={$in} — " . count($empIds) . " موظف)");
    } catch (Throwable $e) {
        try { if (isset($db) && $db->inTransaction()) $db->rollBack(); } catch (Throwable $e2) {}
        /* لا نكسر الصفحة — يُعاد عند الفتح التالي */
    }
}

function healYearAdditions2627() {
    $flag = 'yr_additions_backfilled_2026-2027';
    if (getSetting($flag, '') !== '') return;
    try {
        $db = getDB();
        $newSY = '2026-2027'; $prevSY = '2025-2026'; $y1 = 2026; $y2 = 2027;
        $emps = $db->prepare("SELECT DISTINCT e.* FROM monthly_salaries ms JOIN employees e ON e.id=ms.employee_id
                              WHERE ms.school_year = ? AND e.is_deleted = 0");
        $emps->execute([$newSY]);
        $emps = $emps->fetchAll(PDO::FETCH_ASSOC);
        if (!$emps) { setSetting($flag, date('Y-m-d H:i') . ' (لا رواتب)'); return; }
        @set_time_limit(600);
        require_once __DIR__ . '/payroll_calculator.php';
        $n = 0;
        foreach ($emps as $emp) {
            $id = (int)$emp['id'];
            $has = $db->prepare("SELECT 1 FROM employee_bonuses WHERE employee_id=? AND school_year=? AND is_active=1
                                 AND bonus_type IN ('prime_fixe','aide_complementaire') LIMIT 1");
            $has->execute([$id, $newSY]);
            if ($has->fetchColumn()) continue; // عنده — خياره محفوظ
            $sel = $db->prepare("SELECT * FROM employee_bonuses WHERE employee_id=? AND school_year=? AND is_active=1
                                 AND bonus_type IN ('prime_fixe','aide_complementaire')");
            $sel->execute([$id, $prevSY]);
            $rows = $sel->fetchAll(PDO::FETCH_ASSOC);
            if (!$rows) continue; // ما كان عنده السنة الماضية
            foreach ($rows as $b) {
                $db->prepare("INSERT INTO employee_bonuses (employee_id,bonus_type,period_number,school_year,amount,value_type,currency,start_month,end_month,is_active)
                              VALUES (?,?,?,?,?,?,?,?,?,1)")
                   ->execute([$id, $b['bonus_type'], $b['period_number'], $newSY, $b['amount'], $b['value_type'], $b['currency'], $b['start_month'], $b['end_month']]);
            }
            $months = paidMonthsFor($emp, $y1, $y2); // 📆 (2026-09-28) الفترة المدفوعة من ملفه (من شهر ← إلى شهر)
            foreach ($months as [$m, $y]) {
                try { (new PayrollCalculator($id, $m, $y))->calculateAndSave(); } catch (Exception $e) {}
            }
            $n++;
        }
        setSetting($flag, date('Y-m-d H:i') . " ($n موظف)");
    } catch (Throwable $e) { /* لا تكسر الصفحة — يُعاد عند الفتح التالي */ }
}

/**
 * 🛡️ صمام تكرار البنود عند نسخ سنة → سنة (2026-09-04، حادثة أنطوني جبور: نسبة 55 % مرّتين بـ2026-2027 = 110 %).
 * نسخ فتح السنة و«نسخ الملف لسنة» كانا يفحصان «نفس النوع + نفس رقم الفترة» فقط؛ بند النسبة القديم فترته 1
 * والمصدر فترته 2 فاعتُبرا مختلفَين ونُسخ ثانيةً. القاعدة: البند مكرَّر إذا وُجد بالسنة الهدف بند فاعل بنفس النوع و:
 *   (أ) نفس رقم الفترة، أو (ب) نسبة مئوية — نسبة واحدة فاعلة لكل نوع بالسنة، أو
 *   (ج) نفس القيمة ونوع القيمة والنافذة الشهرية.
 */
function bonusDuplicateExists(PDO $db, int $empId, string $targetSY, array $b): bool {
    // 🚌 (2026-11-14 النقل المضاعف — ألين منصور 18,000,000 بدل 9,000,000) النقل عائلة واحدة: سطر نقل فاعل بالسنة الهدف (ثابت أو يومي)
    //    = لا يُنسخ فوقه سطر نقل آخر من أي نوع (فتح السنة كان يفحص «نفس النوع» فقط فنسخ الثابت فوق اليومي).
    if (in_array((string)($b['bonus_type'] ?? ''), ['transport_complement', 'transport_daily'], true)) {
        $tr = $db->prepare("SELECT 1 FROM employee_bonuses WHERE employee_id = ? AND school_year = ? AND is_active = 1 AND amount > 0
                            AND bonus_type IN ('transport_complement','transport_daily') LIMIT 1");
        $tr->execute([$empId, $targetSY]);
        if ($tr->fetchColumn()) return true;
    }
    $st = $db->prepare("SELECT 1 FROM employee_bonuses WHERE employee_id = ? AND school_year = ? AND bonus_type = ? AND is_active = 1
        AND (period_number = ?
             OR (value_type = 'percent' AND ? = 'percent')
             OR (value_type = ? AND amount = ? AND COALESCE(start_month,0) = ? AND COALESCE(end_month,0) = ?))
        LIMIT 1");
    $vt = (string)($b['value_type'] ?? 'amount');
    $st->execute([$empId, $targetSY, (string)$b['bonus_type'], (int)($b['period_number'] ?? 1), $vt, $vt,
                  (float)$b['amount'], (int)($b['start_month'] ?? 0), (int)($b['end_month'] ?? 0)]);
    return (bool)$st->fetchColumn();
}

/**
 * 🔎 فحص برنامجي: بنود نسبة مئوية فاعلة مكرّرة (نفس الموظف/السنة/النوع/النسبة/النافذة) — تُجمع بالمحرّك فتضاعف
 * الإضافي (حادثة أنطوني 110 %). يُستعمل بالشفاء وبفحص الصحة/الفحص الرسمي.
 */
function findDuplicatePercentBonusGroups(PDO $db): array {
    return $db->query("SELECT b.employee_id, b.school_year, b.bonus_type, b.amount, COALESCE(b.start_month,0) sm, COALESCE(b.end_month,0) em,
                              MIN(b.id) keep_id, GROUP_CONCAT(b.id ORDER BY b.id) ids, COUNT(*) n,
                              (SELECT CONCAT(first_name_ar,' ',last_name_ar) FROM employees e WHERE e.id = b.employee_id) emp_name
                       FROM employee_bonuses b
                       WHERE b.is_active = 1 AND b.value_type = 'percent' AND b.school_year IS NOT NULL
                       GROUP BY b.employee_id, b.school_year, b.bonus_type, b.amount, COALESCE(b.start_month,0), COALESCE(b.end_month,0)
                       HAVING n > 1")->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * 🩹 شفاء ذاتي مرّة واحدة (2026-09-04 «ما بدي أخطاء أبداً» — الفحص الرسمي على دمب الأونلاين):
 *  (أ) بنود علاوة فاعلة بمبلغ صفر (جوزيف ابي عيد ×2) — بلا أثر وتضلّل الفحص → تُطفأ.
 *  (ب) الأشهر التي لا تطابق بنود الملف (مارسيلا داود: البند 54,060,000 والأشهر 54,000,000) **لا تُصحَّح هنا** —
 *      تظهر بتقرير المخالفات (includes/compliance.php، قاعدة add_stale) بانتظار موافقته «موافق — صحّح».
 * لا يحذف صفوفاً ولا يلمس التارِكين (قراره أولاً — قاعدة أندره مراد).
 */
function healFutureYearConsistency20260904() {
    $flag = 'heal_future_consistency_20260904';
    if (getSetting($flag, '') !== '') return;
    if (function_exists('isViewer') && isViewer()) return;
    try {
        $db = getDB();
        @set_time_limit(600);
        $zero = (int)$db->exec("UPDATE employee_bonuses SET is_active = 0 WHERE is_active = 1 AND value_type = 'amount' AND amount <= 0");
        // (ب) الأشهر التي لا تطابق بنودها (مارسيلا داود) لا تُصحَّح تلقائياً — تظهر بتقرير المخالفات «add_stale» بانتظار موافقته
        if (function_exists('logAudit') && $zero) logAudit('heal_future_consistency', 'employee_bonuses', 0, null, ['zero_bonus_off' => $zero]);
        setSetting($flag, "done: zeroOff=$zero @" . date('Y-m-d H:i'));
    } catch (Throwable $e) { /* لا تكسر الصفحة — يُعاد عند الفتح التالي */ }
}

/**
 * 🩹 شفاء ذاتي (2026-09-04، أنطوني جبور 55 % ×2 = 110 % بـ2026-2027): بنود النسبة الفاعلة المكرّرة تُطفأ ما عدا
 * الأقدم، ويُعاد حساب أشهر تلك السنة المخزّنة. يعمل عند كل فتح صفحة (رخيص: استعلام واحد) فلا يبقى مكرَّر أبداً —
 * والسجل بالإعداد heal_dup_percent_20260904 آخر مرّة أطفأ شيئاً.
 */
function healDuplicatePercent20260904() {
    if (function_exists('isViewer') && isViewer()) return;
    try {
        $db = getDB();
        $groups = findDuplicatePercentBonusGroups($db);
        if (!$groups) { if (getSetting('heal_dup_percent_20260904', '') === '') setSetting('heal_dup_percent_20260904', 'done: off=0 @' . date('Y-m-d H:i')); return; }
        @set_time_limit(600);
        require_once __DIR__ . '/payroll_calculator.php';
        $off = 0; $recalc = 0; $names = [];
        foreach ($groups as $g) {
            $ids = array_map('intval', explode(',', (string)$g['ids']));
            $extra = array_values(array_filter($ids, fn($i) => $i !== (int)$g['keep_id']));
            if (!$extra) continue;
            $in = implode(',', $extra);
            $off += (int)$db->exec("UPDATE employee_bonuses SET is_active = 0 WHERE id IN ($in)");
            $eid = (int)$g['employee_id']; $sy = (string)$g['school_year'];
            $ms = $db->prepare("SELECT month, year FROM monthly_salaries WHERE employee_id = ? AND school_year = ? ORDER BY year, month");
            $ms->execute([$eid, $sy]);
            foreach ($ms->fetchAll(PDO::FETCH_ASSOC) as $r) {
                try { (new PayrollCalculator($eid, (int)$r['month'], (int)$r['year']))->calculateAndSave(); $recalc++; } catch (Exception $e) {}
            }
            $names[] = (string)$g['emp_name'] . "#$eid $sy (أطفئت $in)";
            // ⚖️ يظهر بتقرير المخالفات «صُحِّح تلقائياً» (طلبه: دايماً في تقرير)
            try {
                require_once __DIR__ . '/compliance.php';
                complianceLogAuto($db, 'dup_percent', $eid, $sy, (string)$g['emp_name'],
                    'بند نسبة ' . pctFmt($g['amount']) . ' % مكرّر فاعل (' . $g['ids'] . ') فكانت النسبة تُجمع مرّتين',
                    'إطفاء المكرّر والإبقاء على الأقدم وإعادة حساب السنة', 'أُطفئ ' . count($extra) . ' وأُعيد حساب ' . $recalc . ' شهراً');
            } catch (Throwable $e) {}
        }
        if (function_exists('logAudit') && $off) logAudit('heal_dup_percent', 'employee_bonuses', 0, null, ['off' => $off, 'recalc' => $recalc, 'who' => $names]);
        setSetting('heal_dup_percent_20260904', 'done: off=' . $off . ' recalc=' . $recalc . ' @' . date('Y-m-d H:i') . ($names ? ' | ' . implode('؛ ', $names) : ''));
    } catch (Throwable $e) { /* لا تكسر الصفحة — يُعاد عند الفتح التالي */ }
}

/**
 * 🩹 شفاء ذاتي مرّة واحدة (2026-07-31، طلب المستخدم p1 — مارغريتا بونصار):
 * درجات كانون الاستثنائية كانت تُدمج دغري بأساس الراتب بالكشوف لمن درجته كسرية (X.5)
 * بسبب early-return قديم بالمحرّك (نصف الدرجة = تدرّج 0) — أُزيل من payroll_calculator.
 * هنا نصلّح الصفوف المخزّنة: أساس الشهر = مجموع الشهر السابق، وقيمة الدرجة = الفرق.
 * المجموع (أساس + درجة) لا يتغيّر إطلاقاً — توزيع عرض فقط، فلا يتأثّر صافٍ/ضمان/ضريبة.
 * idempotent: بعد الإصلاح قيمة الدرجة ≠ 0 فلا يطابق الشرط ثانيةً.
 */
function healEchelonSplit20260731() {
    $flag = 'echelon_split_fix_2026_07_31';
    if (getSetting($flag, '') !== '') return;
    try {
        $db = getDB();
        @set_time_limit(300);
        $n = $db->exec("UPDATE monthly_salaries ms
                        JOIN monthly_salaries p ON p.employee_id = ms.employee_id
                             AND p.school_year = ms.school_year
                             AND (p.year*12 + p.month) = (ms.year*12 + ms.month) - 1
                        JOIN employees e ON e.id = ms.employee_id
                             AND e.employee_type = 'enseignant_titulaire'
                        SET ms.base_salary_lbp   = p.base_plus_echelon_lbp,
                            ms.echelon_value_lbp = ms.base_plus_echelon_lbp - p.base_plus_echelon_lbp
                        WHERE ms.grade_at_month <> FLOOR(ms.grade_at_month)
                          AND ms.echelon_value_lbp = 0
                          AND FLOOR(ms.grade_at_month) > FLOOR(p.grade_at_month)
                          AND p.base_plus_echelon_lbp > 0
                          AND p.base_plus_echelon_lbp < ms.base_plus_echelon_lbp");
        setSetting($flag, date('Y-m-d H:i') . " ($n صفّ)");
    } catch (Throwable $e) { /* لا نكسر الصفحة — يُعاد عند الفتح التالي */ }
}

/**
 * 🩹 شفاء ذاتي مرّة واحدة (2026-08-04 — سؤال المستخدم «فوت على كل أستاذ متعاقد وحطلو الإضافي؟»):
 * المنقولون من البرنامج القديم صافيهم صحيح لكن «الأجر الإضافي» غير مفروز بأعمدتهم
 * (مثلاً أساس 1م وصافٍ 42.55م). الفجوة = (الصافي+المحسومات) − (الأساس+الإضافات) هي
 * أجره الإضافي الحقيقي شهراً بشهر — نسجّلها تلقائياً علاوةَ «أجر إضافي» بملفه (سطر لكل
 * فترة متساوية القيمة) ثم يركّبها overlayStoredYearBonuses على الأعمدة **بلا تغيير
 * الصافي** (امتصاص الفجوة). من له علاوة إضافي/مكافأة مسجّلة أصلاً لا يُمسّ (كديانا
 * شرو المدخلة يدوياً). idempotent: بعد التسجيل ما عاد في مرشّحون.
 */
function healHiddenImportedExtras20260804() {
    $flag = 'hidden_extrawage_fix_2026_08_04';
    if (getSetting($flag, '') !== '') return;
    if (isViewer()) return; // حسابات «قراءة فقط» لا تكتب شيئاً
    try {
        $db = getDB();
        @set_time_limit(300);
        require_once __DIR__ . '/payroll_calculator.php';
        // كل (موظف منقول بلا أساس بالإعداد، سنة) عنده فجوة موجبة وليس له أي علاوة إضافي/مكافأة
        $cand = $db->query("SELECT ms.employee_id, ms.school_year FROM monthly_salaries ms
            JOIN employees e ON e.id = ms.employee_id
            WHERE e.is_deleted = 0 AND e.employee_type <> 'enseignant_titulaire'
              AND COALESCE(e.base_salary_usd, 0) = 0 AND COALESCE(e.contract_salary_lbp, 0) = 0
              AND COALESCE(ms.is_indemnity_month, 0) = 0
              AND NOT EXISTS (SELECT 1 FROM employee_bonuses b WHERE b.employee_id = ms.employee_id
                              AND (b.school_year = ms.school_year OR b.school_year IS NULL)
                              AND b.bonus_type IN ('prime_fixe','aide_complementaire'))
            GROUP BY ms.employee_id, ms.school_year
            HAVING MAX((ms.net_salary_lbp + ms.total_retenues_lbp) - (ms.base_plus_echelon_lbp + ms.extra_lbp + ms.prime_fixe_lbp + ms.aide_complementaire_lbp)) > 0")->fetchAll();
        $ins = $db->prepare("INSERT INTO employee_bonuses (employee_id, bonus_type, period_number, school_year, amount, value_type, currency, start_month, end_month, is_active)
                             VALUES (?, 'prime_fixe', ?, ?, ?, 'amount', 'LBP', ?, ?, 1)");
        $gq = $db->prepare("SELECT month, (net_salary_lbp + total_retenues_lbp) - (base_plus_echelon_lbp + extra_lbp + prime_fixe_lbp + aide_complementaire_lbp) AS gap
                            FROM monthly_salaries WHERE employee_id = ? AND school_year = ? AND COALESCE(is_indemnity_month, 0) = 0");
        $nEmp = 0; $nRows = 0;
        foreach ($cand as $c) {
            $eid = (int)$c['employee_id']; $sy = $c['school_year'];
            $gq->execute([$eid, $sy]);
            $gapByM = [];
            foreach ($gq->fetchAll() as $g) $gapByM[(int)$g['month']] = (int)$g['gap'];
            // فترات متتالية بترتيب السنة الدراسية (10→9) متساوية الفجوة → سطر علاوة لكل فترة
            $runs = []; $cur = null;
            foreach ([10,11,12,1,2,3,4,5,6,7,8,9] as $m) {
                $g = $gapByM[$m] ?? 0;
                if ($g > 0 && $cur !== null && $g === $cur['gap']) { $cur['to'] = $m; continue; }
                if ($cur !== null) $runs[] = $cur;
                $cur = ($g > 0) ? ['from' => $m, 'to' => $m, 'gap' => $g] : null;
            }
            if ($cur !== null) $runs[] = $cur;
            if (!$runs) continue;
            // كل أشهره الموجودة بنفس الفجوة → سطر واحد «لكل السنة» (يغطي أي شهر يُستحدث لاحقاً)
            $allSame = (count($runs) === 1 && count(array_filter($gapByM, fn($x) => $x > 0)) === count($gapByM));
            $pn = 0;
            foreach ($runs as $r) {
                $pn++;
                $ins->execute([$eid, $pn, $sy, $r['gap'], $allSame ? null : $r['from'], $allSame ? null : $r['to']]);
                $nRows++;
            }
            overlayStoredYearBonuses($eid, $sy); // يملأ الأعمدة — الصافي لا يتغيّر (امتصاص الفجوة)
            $nEmp++;
        }
        setSetting($flag, date('Y-m-d H:i') . " ($nEmp موظفاً / $nRows سطراً)");
    } catch (Throwable $e) { /* لا نكسر الصفحة — يُعاد عند الفتح التالي */ }
}

/**
 * 🩹 شفاء ذاتي مرّة واحدة (2026-08-04ب — p1 ديانا شرو بالتقارير): من كان له علاوة
 * إضافي/مكافأة مسجّلة **قبل نزول التصليح** (أدخلها المستخدم يدوياً والمحرّك حينها كان
 * يتجاهل المنقولين — فتخطّاه الشفاء الشامل احتراماً لإدخاله اليدوي) بقيت أعمدته فارغة
 * بالتقارير إلى أن تُفتح بطاقته السنوية. نمرّر «تركيب العلاوات» مرّة على كل منقول له
 * أي علاوة مسجّلة فتكتمل أعمدته فوراً بكل التقارير. idempotent (المطابق لا يتغيّر).
 */
function healOverlayImportedBonuses20260804b() {
    $flag = 'hidden_extrawage_fix_2026_08_04b';
    if (getSetting($flag, '') !== '') return;
    if (isViewer()) return; // حسابات «قراءة فقط» لا تكتب شيئاً
    try {
        $db = getDB();
        @set_time_limit(300);
        require_once __DIR__ . '/payroll_calculator.php';
        $cand = $db->query("SELECT DISTINCT ms.employee_id, ms.school_year FROM monthly_salaries ms
            JOIN employees e ON e.id = ms.employee_id
            WHERE e.is_deleted = 0 AND e.employee_type <> 'enseignant_titulaire'
              AND COALESCE(e.base_salary_usd, 0) = 0 AND COALESCE(e.contract_salary_lbp, 0) = 0
              AND EXISTS (SELECT 1 FROM employee_bonuses b WHERE b.employee_id = ms.employee_id
                          AND (b.school_year = ms.school_year OR b.school_year IS NULL))")->fetchAll();
        $n = 0;
        foreach ($cand as $c) { $n += overlayStoredYearBonuses((int)$c['employee_id'], $c['school_year']); }
        setSetting($flag, date('Y-m-d H:i') . " (" . count($cand) . " موظف×سنة / $n شهراً معدَّلاً)");
    } catch (Throwable $e) { /* لا نكسر الصفحة — يُعاد عند الفتح التالي */ }
}

/**
 * 🩹 شفاء ذاتي مرّة واحدة (2026-08-04ج — الفحص الشامل): 1,580 صفّاً منقولاً «صافي الدولار»
 * فيه صفر لم يُملأ عند النقل (بينما مستحق الدولار مملوء) فتعرض الشاشة المزدوجة $0.00 تحت
 * الصافي ويختلف مجموع البطاقة عن أشهرها. نملأه بقاعدة المحرّك نفسها (الصافي ÷ سعر الشهر).
 * 🔴 لا يُمسّ أي صف فيه دولار مخزّن غير صفري — رواتب «فريش دولار» المنقولة حقيقية وليست مرآة.
 */
function healNetUsdMirror20260804c() {
    $flag = 'net_usd_mirror_fix_2026_08_04c';
    if (getSetting($flag, '') !== '') return;
    if (isViewer()) return; // حسابات «قراءة فقط» لا تكتب شيئاً
    try {
        $db = getDB();
        @set_time_limit(300);
        $n = $db->exec("UPDATE monthly_salaries SET net_salary_usd = ROUND(net_salary_lbp / exchange_rate, 2)
                        WHERE net_salary_usd = 0 AND net_salary_lbp > 0 AND exchange_rate > 0");
        setSetting($flag, date('Y-m-d H:i') . " ($n صفّاً)");
    } catch (Throwable $e) { /* لا نكسر الصفحة — يُعاد عند الفتح التالي */ }
}

/**
 * 🩹 تركيب ذاتي (2026-08-06): عمود «تطبيق التنزيل العائلي» بملف الموظف —
 * خيار بيد المستخدم لكل موظف: يُطبَّق التنزيل العائلي على ضريبته أو لا (الافتراضي: يُطبَّق،
 * كما كان البرنامج دائماً). يُركَّب ذاتياً بلا أي خطوة يدوية (منهج DB self-install).
 */
/**
 * 🏛️ تركيب ذاتي (2026-08-21 «وين معلومات الزوج/الزوجة» بنموذج ر3): أعمدة معلومات
 * الزوج/الزوجة بملف الموظف — تُعبَّأ من شاشة نموذج ر3 وتُحفَظ بالملف فتُستعمل بكل طبعة.
 */
function ensureSpouseColumns20260821() {
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        $db = getDB();
        $cols = [
            'spouse_full_name' => 'VARCHAR(120) NULL', 'spouse_maiden_name' => 'VARCHAR(120) NULL',
            'spouse_father_name' => 'VARCHAR(120) NULL', 'spouse_mother_name' => 'VARCHAR(120) NULL',
            'spouse_nationality' => 'VARCHAR(60) NULL', 'spouse_birth_place' => 'VARCHAR(120) NULL',
            'spouse_birth_date' => 'DATE NULL', 'spouse_id_card' => 'VARCHAR(60) NULL',
            'spouse_mof_number' => 'VARCHAR(30) NULL', 'spouse_employer_name' => 'VARCHAR(160) NULL',
            'spouse_employer_mof' => 'VARCHAR(30) NULL', 'spouse_employer_public' => 'TINYINT(1) NOT NULL DEFAULT 0',
        ];
        foreach ($cols as $c => $def) {
            if (!msaHasCol($db, 'employees', $c)) {
                $db->exec("ALTER TABLE employees ADD COLUMN `$c` $def");
            }
        }
    } catch (Throwable $e) { /* لا تكسر الصفحة */ }
}

/**
 * 🧑 خانة الجنس بملف الموظف («المعلومات بدها تتعبى من ملف الموظف تلقائياً» — 2026-08-22):
 * عمود gender (m/f) يتركّب ذاتياً، ويُعبَّأ **مرة واحدة تلقائياً من الاسم الأول** للأسماء
 * اللبنانية المعروفة (لوائح ذكور/إناث عربي وفرنسي + «الاخت/السيدة» أنثى و«الاب/الخوري» ذكر).
 * لا يمسّ إلا الفارغ (NULL) — ما حُدِّد يدوياً بملف الموظف أو من شاشة نموذج يبقى.
 */
/** 👩 «بعد بدك تضيف الآنسة على الجنس» (2026-09-15): القيمة الثالثة بخانة الجنس = 'd' (Mademoiselle / الآنسة).
 *  صيغتها مؤنّثة بكل النصوص، والفرق باللقب فقط؛ ونماذج الدولة (× ذكر/أنثى) تعاملها أنثى — هذه الدالة المصدر الواحد. */
function genderSexOf($g): string {
    $g = (string)$g;
    if ($g === 'd') return 'f';
    return in_array($g, ['m', 'f'], true) ? $g : '';
}
/** القيم المقبولة بخانة الجنس (ملف الموظف + شاشات الإفادات). */
function genderValues(): array { return ['m', 'f', 'd']; }

/** 🧠 «وقت بمون بصفحة إفادة الأستاذ … تكون الملاحظات اللي أنا مختارها لإلو بعدها، ما ضلّ أكتبها دائماً» (2026-09-24):
 *  خيارات شريط الإفادة تُحفَظ ذاتياً — العامة لكل موظف (scope=employee)، والموقّع (الصفة/الاسم/المسؤول) لكل مدرسة
 *  ولكل مجموعة (school_certs للإفادات، school_letters لكتب الإنهاء/الإنذار/الاستقالة). جدول ذاتي التركيب، بلا migrate. */
function ensureAttestationPrefsTable20260924(): void {
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        getDB()->exec("CREATE TABLE IF NOT EXISTS attestation_prefs (
            scope VARCHAR(20) NOT NULL, scope_id INT NOT NULL, opts TEXT NOT NULL, updated_at DATETIME NOT NULL,
            PRIMARY KEY (scope, scope_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    } catch (Throwable $e) {}
}
function attestationPrefsGet(string $scope, int $id): array {
    ensureAttestationPrefsTable20260924();
    try {
        $q = getDB()->prepare("SELECT opts FROM attestation_prefs WHERE scope = ? AND scope_id = ?");
        $q->execute([$scope, $id]);
        $o = json_decode((string)$q->fetchColumn(), true);
        return is_array($o) ? $o : [];
    } catch (Throwable $e) { return []; }
}
function attestationPrefsSave(string $scope, int $id, array $opts): void {
    ensureAttestationPrefsTable20260924();
    try {
        $merged = array_merge(attestationPrefsGet($scope, $id), $opts); // المفاتيح غير المرسَلة (أنواع أخرى) تبقى كما هي
        getDB()->prepare("INSERT INTO attestation_prefs (scope, scope_id, opts, updated_at) VALUES (?, ?, ?, NOW())
                          ON DUPLICATE KEY UPDATE opts = VALUES(opts), updated_at = NOW()")
               ->execute([$scope, $id, json_encode($merged, JSON_UNESCAPED_UNICODE)]);
    } catch (Throwable $e) {}
}
function attestationPrefsClear(int $employeeId, int $schoolId): void {
    ensureAttestationPrefsTable20260924();
    try { getDB()->prepare("DELETE FROM attestation_prefs WHERE (scope = 'employee' AND scope_id = ?) OR (scope IN ('school_certs','school_letters') AND scope_id = ?)")->execute([$employeeId, $schoolId]); } catch (Throwable $e) {}
}

function ensureGenderColumn20260822() {
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        $db = getDB();
        if (!msaHasCol($db, 'employees', 'gender')) {
            $db->exec("ALTER TABLE employees ADD COLUMN gender VARCHAR(1) NULL");
        }
        // ⚡ (2026-11-30) التحديثات الستّ أدناه لا تمسّ إلّا مَن جنسه فارغ؛ إن لم تتغيّر مجموعتهم (أرقامهم + أسماؤهم) منذ آخر مرّة فلا جديد يُعبَّأ ⇒ نتخطّاها
        $gSig = ''; $gF = '';
        try {
            $db->exec("SET SESSION group_concat_max_len = 1000000");
            $gSig = (string)$db->query("SELECT CONCAT(COUNT(*), ':', COALESCE(MD5(GROUP_CONCAT(CONCAT(id, '|', COALESCE(first_name_ar, ''), '|', COALESCE(first_name_fr, '')) ORDER BY id SEPARATOR ';')), '')) FROM employees WHERE gender IS NULL")->fetchColumn();
            $gF = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'msa_cache_' . substr(md5(__DIR__), 0, 10) . DIRECTORY_SEPARATOR . 'gender_sig';
            if ($gSig !== '' && PHP_SAPI !== 'cli' && (string)@file_get_contents($gF) === $gSig) return;
        } catch (Throwable $e) { $gSig = ''; }
        // ١) ألقاب دينية/اجتماعية ببداية الاسم — الأوثق
        $db->exec("UPDATE employees SET gender='f' WHERE gender IS NULL AND (
            first_name_ar LIKE 'الاخت%' OR first_name_ar LIKE 'الأخت%' OR first_name_ar LIKE 'لاخت%'
            OR first_name_ar LIKE 'السيدة%' OR first_name_ar LIKE 'الانسة%' OR first_name_ar LIKE 'الآنسة%'
            OR first_name_fr LIKE 'Soeur%' OR first_name_fr LIKE 'Sœur%' OR first_name_fr LIKE 'Sr %')");
        $db->exec("UPDATE employees SET gender='m' WHERE gender IS NULL AND (
            first_name_ar LIKE 'الاب %' OR first_name_ar LIKE 'الأب %' OR first_name_ar LIKE 'الخوري%'
            OR first_name_ar LIKE 'الاباتي%' OR first_name_ar LIKE 'الأباتي%'
            OR first_name_fr LIKE 'Père %' OR first_name_fr LIKE 'Pere %' OR first_name_fr LIKE 'Abbé%')");
        // ٢) لوائح الأسماء المعروفة (مطابقة تامة لأول كلمة من الاسم — لا تخمين لواحق)
        $femAr = ['تريز','تراز','تيريز','ماري','مريم','ريتا','ليلى','ماجدة','كارلا','انطوانيت','أنطوانيت','ريما','زاهية','ميراي','ميشلين','كوليت','ندى','عائدة','جانيت','دنيا','اسما','أسماء','اسماء','ايفا','إيفا','جورجات','دوللي','زينه','زينة','غاده','غادة','كارولين','لارا','لوسي','لينا','مادونا','مارينا','ماغي','جسي','اجني','أجني','منى','اوديل','أوديل','اغابي','أغابي','اوغستان','هالة','هاله','رنا','رانيا','ريم','سمر','سهى','سوزان','سيلفا','عبير','فاديا','فيفيان','كلوديا','جيزيل','جاكلين','دارين','ديانا','رلى','روز','روزيت','سابين','سالي','ساندرا','سماح','سميرة','سونيا','غريس','مايا','ميرنا','نانسي','ناتالي','نجوى','نجلا','نجاة','نادين','ناديا','نيكول','هدى','هيام','هيلدا','وفاء','يارا','يولا','ايمان','إيمان','برناديت','بولين','تانيا','جومانا','دلال','رندة','رنده','زينب','سلمى','سلوى','غنى','فاطمة','لور','ليال','ليان','ليندا','مارلين','مي','نهى','هبة','هبه','هناء','هند','وردة','الهام','إلهام','انجيل','أنجيل','ايفلين','إيفلين','امل','أمل','امال','آمال','كريستين','خريستين','كريستال','جويس','ميري','شادية','جوزفين','دوريس','بولا','باميلا','ساره','سارة','سينتيا','ميرا','ميليسا','نايلة','نايله','نورما','باتريسيا','برلا','بيرلا','جنفياف','جوان','جويل','نوره','نورا','رولا','سيلفانا','كاتيا','اميرة','أميرة','ماجي','جيسيكا','إلسي','السي','السى','تيا','اسمهان','أسمهان','إسمهان','ميليا','ميلا','إيلا','ايلا','لوريت','لوريتا','أرليت','ارليت','إيفون','ايفون','منال','ميرفت','جيهان','فيروز','غلاديس','فلورا','مارغو','مارغريت','مرغريت','أنجيلا','انجيلا','أنطوانات','رينه','رينيه','دانيلا','دانييلا','كارين','كارلين','سيلين','سليمة','هلا','رئيسة','بديعة','جميلة','لطيفة','نظيرة','وجيهة','فكتوريا','فيكتوريا','جورجينا','مارلا','ميليسيا','تريزيا','روزا','لورا','نورة','فيرونيك','فلورانس','روزي','تيريزا','مارتا','مرتا','جانين','فيرا','كارمن','كلارا','لوريس','ليليان','ماريان','ميشلين','نعمت','هيفا','رئيفة','رفقا','رندلى','ريتا ماريا','سناء','سوسن','عايدة','غيتا','فاتن','لودي','ليلي','مادلين','مانيا','ميساء','ميلاني','نجود','نهاد','نوال','هنادي','وداد','ياسمين','يمنى'];
        $malAr = ['اميل','إميل','روكز','زياد','كميل','جوزيف','جرجس','انطوان','أنطوان','مارون','سمير','ساسين','غابي','كابي','رجا','علاء','مرسال','ايلي','إيلي','الياس','إلياس','بولس','خليل','جورج','جان','جو','جوني','حبيب','حنا','خضر','داني','دانيال','ربيع','رمزي','روبير','روجيه','روي','ريمون','سامي','سايد','سعيد','سليم','شادي','شربل','صبحي','طانيوس','طوني','عادل','عبدو','فادي','فارس','فيليب','كرم','كريم','مارك','ماهر','مجد','محمد','مروان','ميشال','ناجي','نبيل','نجيب','نديم','نزيه','نقولا','هاني','وليد','يوسف','يعقوب','ابراهيم','إبراهيم','اسعد','أسعد','اكرم','أكرم','امين','أمين','انيس','أنيس','ايمن','أيمن','باسم','بشارة','بيار','جهاد','حسان','حسن','حسين','رامي','رشيد','ريشار','زاهي','عصام','عماد','غسان','فؤاد','فوزي','قيصر','كمال','مالك','منير','موسى','ميلاد','نعيم','وديع','بطرس','سركيس','جبران','راجي','سهيل','طلال','عفيف','فريد','لويس','منصور','نمر','وهيب','يوحنا','جيلبير','ادمون','أدمون','ادوار','أنطونيوس','انطونيوس','جواد','رودريك','شوقي','قزحيا','ضاهر','ديب','نخله','نخلة','واكيم','سمعان','عقل','عساف','فرنسوا','نبيه','منيف','رفيق','توفيق','بديع','حليم','سليمان','مصطفى','علي','عمر','احمد','أحمد','محمود','حسام','هيثم','وائل','جميل','جوزف','دومينيك','رياض','سيمون','عبدالله','غطاس','فايز','فضل','كلوفيس','مخايل','مطانيوس','منذر','نسيب','نصري','نوفل','يوحنا'];
        $femFr = ['Marie','Rita','Nada','Mireille','Micheline','Colette','Janette','Jeanette','Georgette','Dolly','Carla','Antoinette','Rima','Nicole','Josiane','Denise','Therese','Thérèse','Christiane','Christine','Yvonne','Laure','Nathalie','Nancy','Maya','Rana','Rania','Lina','Lara','Sandra','Sonia','Suzanne','Viviane','Jacqueline','Gisele','Gisèle','Claudia','Caroline','Madona','Madonna','Maguy','Mona','Leila','Layla','Magida','Aida','Hoda','Rola','Rima','Mirna','Nawal','Najat','Nadine','Nadia','Hilda','Wafaa','Yara','Yola','Pauline','Bernadette','Tania','Joumana','Dalal','Salma','Salwa','Linda','Marlene','May','Mayssa','Noura','Roula','Katia','Amira','Silvana','Jessica','Veronique','Florence','Carmen','Clara','Liliane','Madeleine','Yasmine','Nawal','Nohad','Sana','Sawsan','Vera','Janine','Marta','Pamela','Paula','Cynthia','Mira','Melissa','Nayla','Norma','Patricia','Perla','Genevieve','Joelle'];
        $malFr = ['Georges','George','Joseph','Antoine','Elie','Elias','Charbel','Tony','Toni','Michel','Marcel','Camille','Pierre','Paul','Boulos','Maroun','Samir','Selim','Salim','Fadi','Fady','Fares','Philippe','Walid','Youssef','Jean','John','Johnny','Habib','Hanna','Dany','Daniel','Rabih','Ramzi','Robert','Roger','Roy','Raymond','Sami','Said','Chadi','Sobhi','Tanios','Adel','Abdo','Karim','Marc','Maher','Marwan','Naji','Nabil','Najib','Nadim','Nazih','Nicolas','Hani','Jacques','Ibrahim','Assaad','Akram','Amine','Anis','Ayman','Bassem','Bechara','Jihad','Hassan','Hussein','Rami','Rachid','Richard','Zahi','Issam','Imad','Ghassan','Fouad','Fawzi','Kamal','Malek','Mounir','Moussa','Milad','Naim','Wadih','Boutros','Sarkis','Gebran','Raji','Souheil','Talal','Afif','Farid','Louis','Mansour','Nemer','Wahib','Emile','Gaby','Gabi','Ziad','Gilbert','Edmond','Edouard','Antonios','Rodrigue'];
        $inList = function (array $names) use ($db) { return implode(',', array_map([$db, 'quote'], $names)); };
        $db->exec("UPDATE employees SET gender='f' WHERE gender IS NULL AND SUBSTRING_INDEX(TRIM(first_name_ar),' ',1) IN (" . $inList($femAr) . ")");
        $db->exec("UPDATE employees SET gender='m' WHERE gender IS NULL AND SUBSTRING_INDEX(TRIM(first_name_ar),' ',1) IN (" . $inList($malAr) . ")");
        $db->exec("UPDATE employees SET gender='f' WHERE gender IS NULL AND SUBSTRING_INDEX(TRIM(first_name_fr),' ',1) IN (" . $inList($femFr) . ")");
        $db->exec("UPDATE employees SET gender='m' WHERE gender IS NULL AND SUBSTRING_INDEX(TRIM(first_name_fr),' ',1) IN (" . $inList($malFr) . ")");
        if ($gSig !== '' && $gF !== '' && PHP_SAPI !== 'cli') { try { @file_put_contents($gF, (string)$db->query("SELECT CONCAT(COUNT(*), ':', COALESCE(MD5(GROUP_CONCAT(CONCAT(id, '|', COALESCE(first_name_ar, ''), '|', COALESCE(first_name_fr, '')) ORDER BY id SEPARATOR ';')), '')) FROM employees WHERE gender IS NULL")->fetchColumn(), LOCK_EX); } catch (Throwable $e) {} }
    } catch (Throwable $e) { /* لا تكسر الصفحة */ }
}

/**
 * 🏛️ ملف تعريف المؤسسة لنماذج وزارة المالية (ر5/ر6/ر10 طبق الأصل — 2026-08-23):
 * عمود schools.mof_profile (JSON) يتركّب ذاتياً ويُزرَع تلقائياً لمدرسة القديس مكسيموس
 * من قيم ملفات المستخدم نفسها (عنوان المركز + الشخص المكلف بتبليغ البريد + الممثل والموقّع).
 * باقي المدارس تعبّئه مرة واحدة من صندوق «معلومات المؤسسة» على شاشة النموذج.
 */
function ensureMofProfile20260823() {
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        $db = getDB();
        if (!msaHasCol($db, 'schools', 'mof_profile')) {
            $db->exec("ALTER TABLE schools ADD COLUMN mof_profile TEXT NULL");
        }
        // زرع سان مكسيم (رقمها المالي 2459823) بقيم ملفات المستخدم — مرة واحدة على الفارغ فقط
        $seed = [
            'gov' => 'جبل لبنان', 'caza' => 'المتن', 'town' => 'المنصورية', 'quarter' => '',
            'street' => 'البلاطة', 'cadastral' => 'المنصورية حي البلاطة', 'lot' => '', 'building' => 'المدرسة',
            'floor' => '', 'fax' => '04/531450', 'pob' => '', 'region' => '1825/1', 'email' => 'cm5h@hotmail.com',
            'trade_name' => 'مدرسة', 'rep_name' => 'كميل سعيد مرعي', 'rep_title' => 'مسؤول',
            'contact_name' => 'كميل سعيد مرعي', 'contact_reg' => '271629', 'contact_phone' => '03-888849', 'contact_fax' => '04-531450',
            'preparer_name' => 'كميل سعيد مرعي', 'preparer_reg' => '271629', 'preparer_phone' => '03-888849', 'preparer_fax' => '04-531450',
            'signer_name' => 'كميل مرعي', 'signer_title' => 'مسؤول',
        ];
        $db->prepare("UPDATE schools SET mof_profile=? WHERE (mof_profile IS NULL OR mof_profile='') AND REPLACE(COALESCE(finance_number,''),' ','')='2459823'")
           ->execute([json_encode($seed, JSON_UNESCAPED_UNICODE)]);
    } catch (Throwable $e) { /* لا تكسر الصفحة */ }
}

/**
 * 🏛️ محرّك تصحيح أسماء المناطق حسب قوائم أكواد الوزارة (2026-08-23 «لازم انت تصححهن
 * متل ما كتبتهن الدولة» — البرنامج لكل المؤسسات فالتصحيح تلقائي عام لا يدوي):
 * مطابقة بتطبيع عربي (ة/ه، أإآ/ا، ى/ي، «ال»، المسافات) على mof_r567_geo.json.
 * 🔴 البلدة هي المرجع: إذا الوزارة حاطّتها بقضاء غير المخزَّن يتصحّح القضاء (والمحافظة) منها.
 * يُصلَح فقط ما له حل وحيد أكيد — الملتبس (أكثر من مرشّح أو ولا واحد) يبقى لقرار المستخدم.
 */
function r567GeoNorm($s) {
    $s = str_replace(['أ', 'إ', 'آ', 'ى', 'ة', 'ـ', ' ', '-'], ['ا', 'ا', 'ا', 'ي', 'ه', '', '', ''], trim((string)$s));
    return preg_replace('/^ال/u', '', $s);
}
/** يعيد [محافظة، قضاء، بلدة] بتهجئة الوزارة إن وُجد حل وحيد، وإلا null */
function r567GeoResolve($gv, $cz, $tw, array $geo) {
    $gv = trim((string)$gv); $cz = trim((string)$cz); $tw = trim((string)$tw);
    if ($tw === '') return null;
    static $idx = null;
    if ($idx === null || ($idx['sig'] ?? '') !== count($geo['towns'] ?? [])) {
        $idx = ['sig' => count($geo['towns'] ?? []), 'gov' => [], 'caza' => [], 'town' => [], 'cazaById' => []];
        foreach (($geo['govs'] ?? []) as $n => $id) $idx['gov'][r567GeoNorm($n)][] = ['name' => $n, 'id' => $id];
        foreach (($geo['cazas'] ?? []) as $c) { $idx['caza'][r567GeoNorm($c['name'])][] = $c; $idx['cazaById'][$c['id']] = $c; }
        foreach (($geo['towns'] ?? []) as $t) $idx['town'][r567GeoNorm($t['name'])][] = $t;
    }
    $govId = null;
    foreach ($idx['gov'][r567GeoNorm($gv)] ?? [] as $g) { $govId = $g['id']; break; }
    $cazaId = null;
    foreach ($idx['caza'][r567GeoNorm($cz)] ?? [] as $c) {
        if ($govId === null || $c['gov'] === $govId) { $cazaId = $c['id']; break; }
    }
    $cands = $idx['town'][r567GeoNorm($tw)] ?? [];
    if (!$cands) return null;
    // ١) ضمن القضاء المخزَّن → تصحيح تهجئة فقط
    $inCaza = $cazaId !== null ? array_values(array_filter($cands, fn($t) => $t['caza'] === $cazaId)) : [];
    // ٢) وإلا ضمن المحافظة (البلدة مرجع القضاء) ٣) وإلا الكل
    $inGov = $govId !== null ? array_values(array_filter($cands, fn($t) => ($idx['cazaById'][$t['caza']]['gov'] ?? -1) === $govId)) : [];
    $pick = count($inCaza) === 1 ? $inCaza[0] : (count($inGov) === 1 ? $inGov[0] : (count($cands) === 1 ? $cands[0] : null));
    if (!$pick) return null;
    $pc = $idx['cazaById'][$pick['caza']] ?? null;
    if (!$pc) return null;
    $pgName = array_search($pc['gov'], $geo['govs'] ?? [], true);
    if ($pgName === false) return null;
    $out = [$pgName, $pc['name'], $pick['name']];
    return ($out[0] === $gv && $out[1] === $cz && $out[2] === $tw) ? null : $out;
}
/** يمسح الموظفين ويصحّح ما له حل وحيد — يعيد لائحة التصحيحات المطبَّقة */
function r567GeoAutoFix($db, $whereSql = '1=1') {
    $geo = json_decode((string)@file_get_contents(__DIR__ . '/../assets/templates/mof_r567_geo.json'), true) ?: [];
    if (!$geo) return [];
    $applied = [];
    try {
        $rows = $db->query("SELECT id, first_name_ar, first_name_fr, last_name_ar, last_name_fr, gouvernorat, district, ville
            FROM employees WHERE is_deleted=0 AND COALESCE(ville,'') <> '' AND ($whereSql)")->fetchAll();
        $upd = $db->prepare("UPDATE employees SET gouvernorat=?, district=?, ville=? WHERE id=?");
        foreach ($rows as $r) {
            $fix = r567GeoResolve($r['gouvernorat'], $r['district'], $r['ville'], $geo);
            if (!$fix) continue;
            $upd->execute([$fix[0], $fix[1], $fix[2], (int)$r['id']]);
            $applied[] = [
                'name' => trim((($r['first_name_ar'] ?? '') ?: ($r['first_name_fr'] ?? '')) . ' ' . (($r['last_name_ar'] ?? '') ?: ($r['last_name_fr'] ?? ''))),
                'from' => trim($r['gouvernorat'] . ' / ' . $r['district'] . ' / ' . $r['ville']),
                'to'   => implode(' / ', $fix),
            ];
        }
    } catch (Throwable $e) { /* لا تكسر الصفحة */ }
    return $applied;
}
/** شفاء لمرة واحدة: تصحيح أسماء المناطق لكل المدارس حسب قوائم الوزارة */
function healR567GeoFix20260823() {
    try {
        if (getSetting('heal_r567_geo_20260823', '') !== '') return;
        $n = count(r567GeoAutoFix(getDB()));
        setSetting('heal_r567_geo_20260823', 'done:' . $n);
    } catch (Throwable $e) { /* لا تكسر الصفحة */ }
}
/** شفاء لمرة واحدة: بلدة الين منصور 191 «Beyrouth» غلط — سجلّها الأصلي (نسخة حزيران) ديك المحدي/المتن،
 *  وخانة حيّها بملفها «ديك المحدي» تؤكّده (تصحيح 2026-08-24) */
/** ✍️ (2026-08-25) قانون أشهر تعويض النقل («من تشرين الأول لحزيران ضمناً يعني تسعة أشهر»):
 *  للأساتذة (ملاك ومتعاقدون) النقل يُدفع فقط ضمن نافذة الأشهر 10→6 (قابلة للتعديل من
 *  الإعدادات: transport_start_month/transport_end_month). الموظف الإداري يداوم الصيف
 *  فنقله كل السنة. القانون مؤرَّخ يسري من 2026-2027 — سنة 2025-2026 المدفوعة والمطابقة
 *  لسجلات المستخدم لا تُمسّ حتى عند إعادة الحساب. مصدر واحد للمنطق (المحرّك + الشفاء). */
function transportMonthActive(int $month, string $employeeType, string $schoolYear): bool {
    if ($employeeType === 'employe') return true;
    if (strcmp($schoolYear, (string)getSetting('transport_window_from_sy', '2026-2027')) < 0) return true;
    $start = max(1, min(12, (int)getSetting('transport_start_month', 10)));
    $end   = max(1, min(12, (int)getSetting('transport_end_month', 6)));
    return $start <= $end ? ($month >= $start && $month <= $end)
                          : ($month >= $start || $month <= $end);
}

/** شفاء ذاتي (2026-08-25): تصفير النقل بالصفوف المولّدة مسبقاً خارج نافذة أشهر النقل
 *  (أساتذة، من 2026-2027 وطالع فقط) مع إنقاص المستحق ومرآة دولاره — 2025-2026 لا تُمسّ. */
function healTransportWindow20260825() {
    try {
        if (getSetting('heal_transport_window_20260825', '') !== '') return;
        $db = getDB();
        $rows = $db->query("SELECT ms.id, ms.month, ms.school_year, ms.transport_lbp, e.employee_type
                            FROM monthly_salaries ms JOIN employees e ON e.id=ms.employee_id
                            WHERE ms.school_year >= '2026-2027' AND ms.transport_lbp > 0
                              AND e.employee_type IN ('enseignant_titulaire','enseignant_contractuel')")->fetchAll();
        $up = $db->prepare("UPDATE monthly_salaries SET transport_lbp=0, transport_complement_lbp=0,
                              total_due_lbp = total_due_lbp - :tr,
                              total_due_usd = CASE WHEN exchange_rate > 0 THEN ROUND(total_due_lbp / exchange_rate, 2) ELSE total_due_usd END
                            WHERE id = :id");
        $n = 0;
        foreach ($rows as $r) {
            if (transportMonthActive((int)$r['month'], (string)$r['employee_type'], (string)$r['school_year'])) continue;
            $up->execute(['tr' => (int)$r['transport_lbp'], 'id' => (int)$r['id']]);
            $n++;
        }
        setSetting('heal_transport_window_20260825', 'done:' . $n);
    } catch (Throwable $e) { /* لا تكسر الصفحة */ }
}

/** 🚌🔎 (2026-11-14 «في شي غلط بتعويض النقل» — ألين منصور 18,000,000 بدل 9,000,000) من عنده بنفس السنة سطر نقل «ثابت»
 *  (transport_complement) **و**سطر نقل «يومي» (transport_daily) فاعلان معاً ⇒ المحرّك يجمعهما فيتضاعف النقل.
 *  السبب: نقل 2025-2026 استُورد من برنامجه القديم رقماً شهرياً ثابتاً، وفتح السنة نسخه على سنة فيها أصلاً سطر اليومي.
 *  مصدر واحد للفحص (الشفاء + فحص الانحدار). */
function findDoubleTransportLines(PDO $db, string $fromSy = '2026-2027'): array {
    $st = $db->prepare("SELECT b.employee_id, b.school_year, e.employee_type, e.school_id,
                               TRIM(CONCAT_WS(' ', e.first_name_ar, e.father_name_ar, e.last_name_ar)) emp_name,
                               GROUP_CONCAT(CASE WHEN b.bonus_type = 'transport_complement' THEN b.id END ORDER BY b.id) fixed_ids,
                               GROUP_CONCAT(CASE WHEN b.bonus_type = 'transport_daily' THEN b.id END ORDER BY b.id) daily_ids
                        FROM employee_bonuses b JOIN employees e ON e.id = b.employee_id AND e.is_deleted = 0
                        WHERE b.is_active = 1 AND b.amount > 0 AND b.school_year >= ? AND b.bonus_type IN ('transport_complement','transport_daily')
                        GROUP BY b.employee_id, b.school_year
                        HAVING fixed_ids IS NOT NULL AND daily_ids IS NOT NULL
                        ORDER BY e.school_id, b.employee_id, b.school_year");
    $st->execute([$fromSy]);
    return $st->fetchAll(PDO::FETCH_ASSOC);
}

/** 🩹 شفاء ذاتي مرّة واحدة (2026-11-14، قاعدته: «القانون واضح: 450,000 باليوم ومنضربو بعدد أيام حضور الأستاذ»):
 *  لمن عنده السطران معاً (2026-2027 وطالع — 2025-2026 المدفوعة لا تُمسّ): يُطفأ السطر «الثابت» ويبقى «اليومي» (اليومي × أيام الحضور)،
 *  ثم تُعاد أشهر السنة. الموظف الإداري نقله كل السنة ⇒ سطره اليومي يُفتح على السنة كلّها (كان الثابت هو الذي يغطّي صيفه).
 *  نسخة احتياطية للسطور والأشهر بجدولَي _bk_bonuses_trdouble_1114 / _bk_ms_trdouble_1114 قبل أي تعديل.
 *  🔒 من له شهر مدفوع بتلك السنة لا يُمسّ (يُذكر بالنتيجة) — «الشهر المدفوع ما بيتغيّر بلا سؤال». */
function healTransportDouble20261114() {
    if (function_exists('isViewer') && isViewer()) return;
    try {
        if (getSetting('heal_transport_double_20261114', '') !== '') return;
        $db = getDB();
        $groups = findDoubleTransportLines($db);
        if (!$groups) { setSetting('heal_transport_double_20261114', 'done: 0 @' . date('Y-m-d H:i')); return; }
        @set_time_limit(600);
        require_once __DIR__ . '/payroll_calculator.php';
        // النسخة الاحتياطية (CREATE خارج أي معاملة)
        $db->exec("CREATE TABLE IF NOT EXISTS _bk_bonuses_trdouble_1114 LIKE employee_bonuses");
        $db->exec("CREATE TABLE IF NOT EXISTS _bk_ms_trdouble_1114 LIKE monthly_salaries");
        $bkB = $db->prepare("INSERT IGNORE INTO _bk_bonuses_trdouble_1114 SELECT * FROM employee_bonuses WHERE employee_id = ? AND school_year = ? AND bonus_type IN ('transport_complement','transport_daily')");
        $bkM = $db->prepare("INSERT IGNORE INTO _bk_ms_trdouble_1114 SELECT * FROM monthly_salaries WHERE employee_id = ? AND school_year = ?");
        $paid = $db->prepare("SELECT COUNT(*) FROM monthly_salaries WHERE employee_id = ? AND school_year = ? AND COALESCE(is_paid,0) = 1");
        $offFixed = $db->prepare("UPDATE employee_bonuses SET is_active = 0 WHERE employee_id = ? AND school_year = ? AND bonus_type = 'transport_complement' AND is_active = 1");
        $allYear = $db->prepare("UPDATE employee_bonuses SET start_month = NULL, end_month = NULL WHERE employee_id = ? AND school_year = ? AND bonus_type = 'transport_daily' AND is_active = 1");
        $fixed = 0; $months = 0; $who = []; $skippedPaid = [];
        foreach ($groups as $g) {
            $eid = (int)$g['employee_id']; $sy = (string)$g['school_year'];
            $paid->execute([$eid, $sy]);
            if ((int)$paid->fetchColumn() > 0) { $skippedPaid[] = "#$eid $sy"; continue; }
            $bkB->execute([$eid, $sy]); $bkM->execute([$eid, $sy]);
            $offFixed->execute([$eid, $sy]);
            if ((string)$g['employee_type'] === 'employe') $allYear->execute([$eid, $sy]);
            $months += (int)recalcEmployeeYear($eid, $sy);
            $fixed++; $who[] = (string)$g['emp_name'] . " #$eid $sy";
            try {
                require_once __DIR__ . '/compliance.php';
                complianceLogAuto($db, 'double_transport', $eid, $sy, (string)$g['emp_name'],
                    'سطرا نقل فاعلان معاً (ثابت ' . $g['fixed_ids'] . ' + يومي ' . $g['daily_ids'] . ') فكان النقل يُحسب مرّتين',
                    'إطفاء السطر الثابت والإبقاء على اليومي (القانون: اليومي × أيام الحضور) وإعادة حساب السنة', 'أُعيد حساب أشهر ' . $sy);
            } catch (Throwable $e) {}
        }
        if (function_exists('logAudit') && $fixed) logAudit('heal_transport_double', 'employee_bonuses', 0, null, ['fixed' => $fixed, 'months' => $months, 'who' => $who, 'skipped_paid' => $skippedPaid]);
        setSetting('heal_transport_double_20261114', 'done: ' . $fixed . ' months=' . $months . ($skippedPaid ? ' skipped_paid=' . implode(',', $skippedPaid) : '') . ' @' . date('Y-m-d H:i'));
    } catch (Throwable $e) { /* لا تكسر الصفحة — يُعاد عند الفتح التالي */ }
}

/** 🩹 شفاء ذاتي مرّة واحدة (2026-11-14 قراره «صحّح»): النقل المضاعف بسنة 2025-2026 المدفوعة (رامونا الأسمر، أنطوان دايخ: 9 أشهر
 *  بـ18,000,000). سنة 2025-2026 كلّها نقلها «ثابت» كما استُورد من برنامجه ⇒ يُطفأ السطر اليومي الزايد ويبقى الثابت، ثم **جراحياً**:
 *  الشهر الذي نقله المخزّن أكبر ممّا يعطيه الملف يُنزَّل إلى رقم الملف، والمستحق ومرآة دولاره بالفرق نفسه — لا إعادة حساب
 *  (الأساس/المحسومات/الصافي وعلامة «مدفوع» لا تُمسّ). نسخة احتياطية بجدولَي _bk_bonuses_trdouble_1114 / _bk_ms_trdouble_1114. */
function healTransportDoublePaid20261114() {
    if (function_exists('isViewer') && isViewer()) return;
    try {
        if (getSetting('heal_transport_double_paid_20261114', '') !== '') return;
        $db = getDB();
        $groups = array_values(array_filter(findDoubleTransportLines($db, '2025-2026'), fn($g) => (string)$g['school_year'] === '2025-2026'));
        if (!$groups) { setSetting('heal_transport_double_paid_20261114', 'done: 0 @' . date('Y-m-d H:i')); return; }
        @set_time_limit(600);
        require_once __DIR__ . '/payroll_calculator.php';
        $db->exec("CREATE TABLE IF NOT EXISTS _bk_bonuses_trdouble_1114 LIKE employee_bonuses");
        $db->exec("CREATE TABLE IF NOT EXISTS _bk_ms_trdouble_1114 LIKE monthly_salaries");
        $bkB = $db->prepare("INSERT IGNORE INTO _bk_bonuses_trdouble_1114 SELECT * FROM employee_bonuses WHERE employee_id = ? AND school_year = ? AND bonus_type IN ('transport_complement','transport_daily')");
        $bkM = $db->prepare("INSERT IGNORE INTO _bk_ms_trdouble_1114 SELECT * FROM monthly_salaries WHERE employee_id = ? AND school_year = ?");
        $offDaily = $db->prepare("UPDATE employee_bonuses SET is_active = 0 WHERE employee_id = ? AND school_year = ? AND bonus_type = 'transport_daily' AND is_active = 1");
        $rowsSt = $db->prepare("SELECT id, month, year, transport_lbp, base_plus_echelon_lbp FROM monthly_salaries WHERE employee_id = ? AND school_year = ? AND COALESCE(is_indemnity_month,0) = 0");
        $up = $db->prepare("UPDATE monthly_salaries SET transport_lbp = :t, transport_complement_lbp = :t2, total_due_lbp = total_due_lbp - :d,
                              total_due_usd = CASE WHEN exchange_rate > 0 THEN ROUND(total_due_lbp / exchange_rate, 2) ELSE total_due_usd END WHERE id = :id");
        $people = 0; $months = 0; $who = [];
        foreach ($groups as $g) {
            $eid = (int)$g['employee_id']; $sy = (string)$g['school_year'];
            $bkB->execute([$eid, $sy]); $bkM->execute([$eid, $sy]);
            $offDaily->execute([$eid, $sy]);
            $rowsSt->execute([$eid, $sy]); $n = 0;
            foreach ($rowsSt->fetchAll(PDO::FETCH_ASSOC) as $r) {
                try { [, , $tc] = (new PayrollCalculator($eid, (int)$r['month'], (int)$r['year']))->bonusComponents((float)$r['base_plus_echelon_lbp']); } catch (Throwable $e) { continue; }
                $tc = (int)round((float)$tc); $old = (int)round((float)$r['transport_lbp']);
                if ($old <= $tc) continue;                                   // تنزيل الزايد فقط — لا زيادة ولا لمس للمطابق
                $up->execute(['t' => $tc, 't2' => $tc, 'd' => $old - $tc, 'id' => (int)$r['id']]); $n++;
            }
            $people++; $months += $n; $who[] = (string)$g['emp_name'] . " #$eid $sy ($n شهراً)";
            try {
                require_once __DIR__ . '/compliance.php';
                complianceLogAuto($db, 'double_transport', $eid, $sy, (string)$g['emp_name'],
                    'سطرا نقل فاعلان معاً بسنة مدفوعة (ثابت ' . $g['fixed_ids'] . ' + يومي ' . $g['daily_ids'] . ') فكان النقل يُحسب مرّتين',
                    'إطفاء السطر اليومي الزايد وتنزيل النقل والمستحق بالفرق (بقراره «صحّح»)', 'صُحِّح ' . $n . ' شهراً');
            } catch (Throwable $e) {}
        }
        if (function_exists('logAudit')) logAudit('heal_transport_double_paid', 'monthly_salaries', 0, null, ['people' => $people, 'months' => $months, 'who' => $who]);
        setSetting('heal_transport_double_paid_20261114', 'done: ' . $people . ' months=' . $months . ' @' . date('Y-m-d H:i'));
    } catch (Throwable $e) { /* لا تكسر الصفحة — يُعاد عند الفتح التالي */ }
}

/** 🚌📒 (2026-12-06) قراره مدرسةً مدرسة بعد مقارنة البرنامجين: «ابتداءً من 1-1-2026 ولغاية 30-9-2026 برنامجي القديم هو الصحّ…
 *  صحّح الجديد متل القديم بتعويض النقل بس، أوعى الغلط». سنة 2025-2026 استُورد نقلها رقماً شهرياً ثابتاً لكل الأشهر، وبرنامجه
 *  يدفع النقل للأساتذة 9 أشهر (أو 10) ⇒ الجديد كان كاتباً نقل تموز/آب/أيلول 2026 زيادة.
 *  الخطّة لكل مدرسة = [رقم الملفّ => [الشهر => النقل المخزَّن قبل التصحيح]] (القديم = صفر بهذه الأشهر)، مأخوذة من مقارنة 6/12 اسماً اسماً.
 *  - النقل فقط: transport_lbp / transport_complement_lbp / المستحقّ ومرآة دولاره، + نافذة أشهر سطر النقل (كي يبقى المحرّك = المخزَّن).
 *  - حرّاس: المخزَّن اليوم = رقم الخطّة بالضبط · بعد التعديل المحرّك = المخزَّن لكل أشهر السنة · أيّ خلاف ⇒ تراجع كامل للمدرسة ويُسجَّل السبب.
 *  - نسخ: _bk_ms_trold_1206 و_bk_bonuses_trold_1206 + سجلّ التدقيق. مرّة واحدة لكل مدرسة (heal_transport_as_old_20261206_s<id>). */
function transportAsOldPlan20261206(): array {
    return [
        2 => [   // المنصورية — القدّيس مكسيموس: 24 شخصاً، 60 شهراً، 520,650,000
            17 => [7 => 9000000, 8 => 9000000, 9 => 9000000],   // ريما كرم الكركي
            18 => [7 => 9000000, 8 => 9000000, 9 => 9000000],   // زاهية اميل الحاج
            20 => [7 => 9000000, 8 => 9000000, 9 => 9000000],   // ليلى جرجس قمير
            27 => [7 => 9000000],   // ندى ميلاد بو خليل
            33 => [7 => 9000000, 8 => 9000000, 9 => 9000000],   // انطوان ديب الحاج
            191 => [7 => 9000000],   // الين شربل منصور
            595 => [7 => 9000000, 8 => 9000000, 9 => 9000000],   // غيتا جريس العلم
            672 => [7 => 9000000, 8 => 9000000, 9 => 9000000],   // دنيا شاهين فلفلي
            1083 => [7 => 9000000, 8 => 9000000, 9 => 9000000],   // رامونا ريمون الاسمر
            1132 => [7 => 9000000, 8 => 9000000, 9 => 9000000],   // كريستل ميشال الشختورة
            1301 => [7 => 9000000, 8 => 9000000, 9 => 9000000],   // رمون وديع روكس داموري
            1369 => [7 => 9000000, 8 => 9000000, 9 => 9000000],   // برلا انطوان نمور
            1587 => [7 => 9000000, 8 => 9000000, 9 => 9000000],   // مارغريتا مارون بونصار
            1673 => [7 => 9000000, 8 => 9000000, 9 => 9000000],   // اندره يوسف مراد
            1676 => [7 => 9000000, 8 => 9000000, 9 => 9000000],   // شربل انطوان راجحه
            1677 => [7 => 9000000, 8 => 9000000, 9 => 9000000],   // مارسيلا جورج داود
            1687 => [7 => 9000000],   // اسكندر منير عبود
            1752 => [7 => 5400000, 8 => 5400000, 9 => 5400000],   // جمّا ريمون عبّود
            1754 => [7 => 9000000, 8 => 9000000, 9 => 9000000],   // مايا عبدالله ابي حبيب
            1764 => [7 => 9000000, 8 => 9000000, 9 => 9000000],   // فادي ريمون المدور
            1767 => [7 => 450000],   // ريتا انطوان بجاني
            1805 => [7 => 9000000],   // طانوس جرجس القزي
            1844 => [8 => 9000000, 9 => 9000000],   // ميشلين جورج يونس
            1855 => [8 => 9000000, 9 => 9000000],   // برنار رزق الله زغيب
        ],
        4 => [   // عبرا: 169 شخصاً، 503 أشهر، 4,435,200,000
            1020 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            1021 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            1022 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            1023 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            1025 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            1029 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            104 => [7 => 5400000, 8 => 5400000, 9 => 5400000],
            1049 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            1054 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            1061 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            111 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            1111 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            1115 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            1120 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            1122 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            113 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            1131 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            1136 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            114 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            1163 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            1177 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            118 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            119 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            120 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            1206 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            121 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            1210 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            122 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            1237 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            125 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            126 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            127 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            1282 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            1305 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            1308 => [7 => 5400000, 8 => 5400000, 9 => 5400000],
            131 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            1310 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            1312 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            1315 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            132 => [7 => 7200000, 8 => 7200000, 9 => 7200000],
            1336 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            1364 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            1396 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            1397 => [7 => 5400000, 8 => 5400000, 9 => 5400000],
            1407 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            1408 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            1423 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            144 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            147 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            148 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            150 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            151 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            152 => [7 => 5400000, 8 => 5400000, 9 => 5400000],
            153 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            155 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            1557 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            1562 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            1564 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            1565 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            1566 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            1567 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            1569 => [7 => 7200000, 8 => 7200000, 9 => 7200000],
            1570 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            1571 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            1573 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            1577 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            1579 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            158 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            159 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            1591 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            1595 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            1596 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            1641 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            1643 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            1644 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            1646 => [7 => 5400000, 8 => 5400000, 9 => 5400000],
            1647 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            1650 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            1651 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            1652 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            1656 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            1670 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            1711 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            1714 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            1717 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            1721 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            1722 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            1724 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            1725 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            1726 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            1727 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            1728 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            1729 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            1730 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            175 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            176 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            177 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            1781 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            1782 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            1783 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            1785 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            1786 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            1788 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            1789 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            1791 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            180 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            1803 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            181 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            1816 => [7 => 9000000],
            1822 => [7 => 9000000],
            183 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            1853 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            188 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            215 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            216 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            227 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            229 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            232 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            236 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            372 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            390 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            392 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            393 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            394 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            397 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            398 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            399 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            400 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            403 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            404 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            405 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            408 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            409 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            427 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            432 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            520 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            577 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            579 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            581 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            585 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            586 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            587 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            589 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            658 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            675 => [7 => 5400000, 8 => 5400000, 9 => 5400000],
            694 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            697 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            767 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            768 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            780 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            791 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            804 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            817 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            840 => [7 => 7200000, 8 => 7200000, 9 => 7200000],
            846 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            862 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            863 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            869 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            884 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            921 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            931 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            934 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            935 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            936 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            939 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            942 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            950 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            958 => [7 => 5400000, 8 => 5400000, 9 => 5400000],
            995 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
        ],
        5 => [   // جون: 28 شخصاً، 72 شهراً، 640,800,000
            1401 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            1527 => [7 => 7200000],
            1528 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            1554 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            1607 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            1733 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            1738 => [7 => 3600000],
            1769 => [7 => 9000000],
            1771 => [7 => 9000000],
            1772 => [7 => 9000000],
            1773 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            1801 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            238 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            242 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            245 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            248 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            250 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            251 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            252 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            259 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            533 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            648 => [7 => 9000000],
            806 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            807 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            873 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            876 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            906 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            998 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
        ],
        3 => [   // الحدث: 39 شخصاً، 117 شهراً، 1,009,800,000
            1138 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            1224 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            1358 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            1387 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            1438 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            1496 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            1546 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            1609 => [7 => 7200000, 8 => 7200000, 9 => 7200000],
            1615 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            1699 => [7 => 7200000, 8 => 7200000, 9 => 7200000],
            1700 => [7 => 7200000, 8 => 7200000, 9 => 7200000],
            1701 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            1702 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            1703 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            1704 => [7 => 7200000, 8 => 7200000, 9 => 7200000],
            1774 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            1775 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            1776 => [7 => 7200000, 8 => 7200000, 9 => 7200000],
            1778 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            1802 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            1825 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            1826 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            1836 => [7 => 7200000, 8 => 7200000, 9 => 7200000],
            1840 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            1841 => [7 => 7200000, 8 => 7200000, 9 => 7200000],
            425 => [7 => 7200000, 8 => 7200000, 9 => 7200000],
            47 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            51 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            53 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            54 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            55 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            56 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            57 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            61 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            62 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            65 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            68 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            69 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            968 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
        ],
        6 => [   // الفرزل: 28 شخصاً، 82 شهراً، 675,000,000
            1056 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            1159 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            1625 => [7 => 3600000, 8 => 3600000, 9 => 3600000],
            1626 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            1628 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            1629 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            1740 => [7 => 5400000, 8 => 5400000, 9 => 5400000],
            1742 => [7 => 7200000, 8 => 7200000, 9 => 7200000],
            1799 => [7 => 7200000, 8 => 7200000, 9 => 7200000],
            1852 => [7 => 5400000],
            281 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            282 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            284 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            286 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            287 => [7 => 7200000, 8 => 7200000, 9 => 7200000],
            288 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            290 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            291 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            292 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            294 => [7 => 7200000, 8 => 7200000, 9 => 7200000],
            295 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            298 => [7 => 7200000, 8 => 7200000, 9 => 7200000],
            312 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            568 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            653 => [7 => 7200000, 8 => 7200000, 9 => 7200000],
            706 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            784 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            981 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
        ],
        7 => [   // أبلح: 20 شخصاً، 58 شهراً، 495,000,000
            1474 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            1831 => [7 => 9000000],
            316 => [7 => 7200000, 8 => 7200000, 9 => 7200000],
            318 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            319 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            321 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            324 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            326 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            327 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            331 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            333 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            334 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            335 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            336 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            348 => [7 => 7200000, 8 => 7200000, 9 => 7200000],
            374 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            375 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            618 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
            852 => [7 => 3600000, 8 => 3600000, 9 => 3600000],
            923 => [7 => 9000000, 8 => 9000000, 9 => 9000000],
        ],
    ];
}
function healTransportAsOld20261206(): void {
    if (function_exists('isViewer') && isViewer()) return;
    foreach (transportAsOldPlan20261206() as $sid => $plan) {
        $key = 'heal_transport_as_old_20261206_s' . (int)$sid;
        try {
            if (getSetting($key, '') !== '') continue;
            $db = getDB(); $SY = '2025-2026'; @set_time_limit(600);
            require_once __DIR__ . '/payroll_calculator.php';
            $rowQ = $db->prepare("SELECT * FROM monthly_salaries WHERE employee_id = ? AND school_year = ? AND COALESCE(is_indemnity_month,0) = 0 ORDER BY year, month");
            // 1) الحرّاس قبل أيّ كتابة: الملفّ بالمدرسة، والمخزَّن اليوم = رقم الخطّة
            $todo = []; $fail = [];
            foreach ($plan as $eid => $months) {
                $e = $db->query("SELECT school_id, is_deleted FROM employees WHERE id = " . (int)$eid)->fetch(PDO::FETCH_ASSOC);
                if (!$e || (int)$e['school_id'] !== (int)$sid || (int)$e['is_deleted']) { $fail[] = "#$eid ليس بالمدرسة"; continue; }
                $rowQ->execute([(int)$eid, $SY]); $rows = [];
                foreach ($rowQ->fetchAll(PDO::FETCH_ASSOC) as $r) if ((int)$r['year'] === 2026 && (int)$r['month'] <= 9) $rows[(int)$r['month']] = $r;
                $chg = [];
                foreach ($months as $m => $amt) {
                    if (!isset($rows[$m]) || (int)round((float)$rows[$m]['transport_lbp']) !== (int)$amt) { $fail[] = "#$eid شهر $m: المخزَّن ≠ الخطّة"; continue 2; }
                    $chg[$m] = $rows[$m];
                }
                $first = min(array_keys($chg));
                for ($m = $first; $m <= 9; $m++) if (!isset($chg[$m]) && isset($rows[$m]) && (float)$rows[$m]['transport_lbp'] > 0) { $fail[] = "#$eid شهر $m: نقل بعد شهر مصفَّر"; continue 2; }
                $todo[] = ['eid' => (int)$eid, 'end' => $first - 1, 'chg' => $chg];
            }
            if ($fail) { setSetting($key . '_err', mb_substr(date('Y-m-d H:i') . ' — ' . implode(' · ', $fail), 0, 900)); continue; }   // لا تنفيذ جزئي أبداً
            // 2) نسخ + تسخين المحرّك قبل المعاملة (DDL يقطع المعاملة)
            $db->exec("CREATE TABLE IF NOT EXISTS _bk_ms_trold_1206 LIKE monthly_salaries"); $db->exec("CREATE TABLE IF NOT EXISTS _bk_bonuses_trold_1206 LIKE employee_bonuses");
            try { new PayrollCalculator((int)$todo[0]['eid'], 1, 2026); } catch (Throwable $e) {}
            $bkM = $db->prepare("INSERT IGNORE INTO _bk_ms_trold_1206 SELECT * FROM monthly_salaries WHERE employee_id = ? AND school_year = ?");
            $bkB = $db->prepare("INSERT IGNORE INTO _bk_bonuses_trold_1206 SELECT * FROM employee_bonuses WHERE employee_id = ? AND school_year = ? AND bonus_type IN ('transport_complement','transport_daily')");
            foreach ($todo as $t) { $bkM->execute([$t['eid'], $SY]); $bkB->execute([$t['eid'], $SY]); }
            $lines = $db->prepare("SELECT id, start_month, end_month FROM employee_bonuses WHERE employee_id = ? AND school_year = ? AND is_active = 1 AND bonus_type IN ('transport_complement','transport_daily')");
            $upL = $db->prepare("UPDATE employee_bonuses SET start_month = ?, end_month = ? WHERE id = ?");
            $upM = $db->prepare("UPDATE monthly_salaries SET transport_lbp = 0, transport_complement_lbp = 0, total_due_lbp = total_due_lbp - :d,
                                   total_due_usd = CASE WHEN exchange_rate > 0 THEN ROUND(total_due_lbp / exchange_rate, 2) ELSE total_due_usd END WHERE id = :id AND ROUND(transport_lbp) = :d2");
            $inWin = fn($m, $s, $e) => $s <= $e ? ($m >= $s && $m <= $e) : ($m >= $s || $m <= $e);
            // 3) التنفيذ بمعاملة واحدة للمدرسة — أيّ خلاف ⇒ تراجع كامل
            $db->beginTransaction(); $err = []; $nM = 0; $total = 0;
            try {
                foreach ($todo as $t) {
                    $eid = $t['eid']; $end = $t['end'];
                    $lines->execute([$eid, $SY]); $ls = $lines->fetchAll(PDO::FETCH_ASSOC);
                    if (!$ls) { $err[] = "#$eid بلا سطر نقل فاعل"; continue; }
                    foreach ($ls as $l) {
                        $s = $l['start_month'] === null ? 10 : (int)$l['start_month']; $e0 = $l['end_month'] === null ? 9 : (int)$l['end_month'];
                        if ($l['start_month'] !== null && !$inWin($end, $s, $e0)) continue;
                        $upL->execute([$s, $end, (int)$l['id']]);
                    }
                    foreach ($t['chg'] as $m => $r) { $d = (int)round((float)$r['transport_lbp']); $upM->execute(['d' => $d, 'id' => (int)$r['id'], 'd2' => $d]); if ($upM->rowCount() !== 1) $err[] = "#$eid شهر $m لم يُحدَّث"; else { $nM++; $total += $d; } }
                    $rowQ->execute([$eid, $SY]);
                    foreach ($rowQ->fetchAll(PDO::FETCH_ASSOC) as $r) {
                        [, , $tc] = (new PayrollCalculator($eid, (int)$r['month'], (int)$r['year']))->bonusComponents((float)$r['base_plus_echelon_lbp']);
                        if ((int)round((float)$tc) !== (int)round((float)$r['transport_lbp'])) $err[] = "#$eid {$r['month']}/{$r['year']} المحرّك ≠ المخزَّن";
                        if (abs($r['total_due_lbp'] - ($r['net_salary_lbp'] + $r['family_allowance_lbp'] + $r['transport_lbp'])) > 1) $err[] = "#$eid {$r['month']}/{$r['year']} المستحقّ ≠ الصافي + العائلي + النقل";
                    }
                }
                if ($err) { $db->rollBack(); setSetting($key . '_err', mb_substr(date('Y-m-d H:i') . ' — تراجع: ' . implode(' · ', $err), 0, 900)); continue; }
                $db->commit();
            } catch (Throwable $e) { if ($db->inTransaction()) $db->rollBack(); setSetting($key . '_err', mb_substr(date('Y-m-d H:i') . ' — ' . $e->getMessage(), 0, 900)); continue; }
            if (function_exists('logAudit')) logAudit('transport_as_old_20261206', 'monthly_salaries', 0, null, ['school' => (int)$sid, 'people' => count($todo), 'months' => $nM, 'total' => $total, 'why' => 'قراره 6/12/2026: من 1/1 لغاية 30/9/2026 نقل برنامجه القديم هو الصحّ']);
            setSetting($key, 'done: ' . count($todo) . ' people months=' . $nM . ' total=' . $total . ' @' . date('Y-m-d H:i'));
        } catch (Throwable $e) { /* لا تكسر الصفحة — يُعاد عند الفتح التالي */ }
    }
}

/** 📒 (2026-12-06) قراره مدرسةً مدرسة: «من 1-1-2026 لغاية 30-9-2026 القديم صحّ والجديد بدّو تصحيح» — الأساس والإضافي.
 *  $P = ['rows' => [ملفّ => [شهر => op]], 'lines' => [تعديلات سطور الإضافي], 'add' => [سطور جديدة]]
 *  op: ['copy', شهر المصدر, x] الشهر غير موجود/صفر بالجديد ⇒ نسخة طبق الأصل عن شهر المصدر ·
 *      ['base', الأساس, [أساس، مجموع، صافٍ] قبل, x] الأساس ناقص ⇒ المحرّك (computeFrom) بأساس القديم ·
 *      ['extra', الإضافي, [أساس، مجموع، صافٍ] قبل, x] الإضافي مختلف ⇒ المحرّك بإضافي القديم ·
 *      ['set', الأساس, الإضافي, [أساس، مجموع، صافٍ] قبل, x] الاثنان كما بالقديم؛ للملاك: الأساس يجب أن يساوي رقم القانون (محرّك اليوم) وتُكتب درجته.
 *  x = أرقام القديم الثمانية للشهر: أساس، مجموع الراتب، ضمان، ضريبة، صافٍ، صندوق، عائلي، نقل — الشرط: الجديد بعد العملية = x **بالليرة**.
 *  سطور الإضافي تُصحَّح معها (المصدر الواحد) كي لا يرجّع فتحُ البطاقة السنوية (overlayStoredYearBonuses) الأرقام؛ ويُفحَص ذلك فعلاً بعد الكتابة،
 *  وأيّ خلاف ⇒ إرجاع كامل من النسخ. يُرجع ['ok', 'err', 'months', 'people']. $dry = تنفيذ ثمّ تراجع. */
function salaryAsOldApply20261206(PDO $db, int $sid, array $P, bool $dry): array {
    $SY = '2025-2026'; $err = []; $nM = 0; $plan = $P['rows'];
    require_once __DIR__ . '/payroll_calculator.php';
    $get = $db->prepare("SELECT * FROM monthly_salaries WHERE employee_id = ? AND year = 2026 AND month = ? AND COALESCE(is_indemnity_month,0) = 0");
    $num = ['base_salary_lbp','echelon_value_lbp','base_plus_echelon_lbp','extra_lbp','prime_fixe_lbp','aide_complementaire_lbp','transport_complement_lbp','echelon_to_caisse_lbp','caisse_amount_lbp','eoc_grade_lbp','cnss_amount_lbp',
            'taxable_base_lbp','income_tax_lbp','total_retenues_lbp','net_salary_lbp','family_allowance_lbp','transport_lbp','total_due_lbp','net_salary_usd','total_due_usd','school_cnss_8_lbp','school_eoc_6_lbp','school_family_comp_6_lbp','school_end_of_service_8_5_lbp'];
    $sal = fn(array $r) => (int)round($r['base_plus_echelon_lbp'] + $r['extra_lbp'] + $r['prime_fixe_lbp'] + $r['aide_complementaire_lbp']);
    $eight = fn(array $r) => [(int)round($r['base_plus_echelon_lbp']), $sal($r), (int)round($r['cnss_amount_lbp']), (int)round($r['income_tax_lbp']), (int)round($r['net_salary_lbp']), (int)round($r['caisse_amount_lbp']), (int)round($r['family_allowance_lbp']), (int)round($r['transport_lbp'])];
    $lineNow = function (int $id) use ($db) { $l = $db->query("SELECT employee_id, bonus_type, school_year, amount, value_type, start_month, end_month, is_active FROM employee_bonuses WHERE id = $id")->fetch(PDO::FETCH_NUM); return $l ? [(int)$l[0], $l[1], $l[2], (float)$l[3], $l[4], $l[5] === null ? null : (int)$l[5], $l[6] === null ? null : (int)$l[6], (int)$l[7]] : null; };
    $verify = function () use ($plan, $get, $eight, &$err) {
        foreach ($plan as $eid => $ops) foreach ($ops as $m => $o) {
            $get->execute([(int)$eid, (int)$m]); $a = $get->fetch(PDO::FETCH_ASSOC); $x = array_map('intval', end($o));
            if (!$a) { $err[] = "#$eid شهر $m: لا صفّ"; continue; }
            if ($eight($a) !== $x) $err[] = "#$eid شهر $m: الجديد " . implode('/', $eight($a)) . " ≠ القديم " . implode('/', $x);
            if (abs($a['total_due_lbp'] - ($a['net_salary_lbp'] + $a['family_allowance_lbp'] + $a['transport_lbp'])) > 1) $err[] = "#$eid شهر $m: المستحقّ لا يركب";
        }
    };
    // 1) حرّاس قبل أيّ كتابة
    foreach ($plan as $eid => $ops) {
        $e = $db->query("SELECT school_id, is_deleted FROM employees WHERE id = " . (int)$eid)->fetch(PDO::FETCH_ASSOC);
        if (!$e || (int)$e['school_id'] !== $sid || (int)$e['is_deleted']) { $err[] = "#$eid ليس بالمدرسة"; continue; }
        foreach ($ops as $m => $o) {
            $get->execute([(int)$eid, (int)$m]); $r = $get->fetch(PDO::FETCH_ASSOC);
            if ($o[0] === 'copy') { if ($r && ($sal($r) + (float)$r['net_salary_lbp']) > 0) $err[] = "#$eid شهر $m: له راتب مخزَّن — لا نسخ فوقه"; }
            elseif (!$r || [(int)round($r['base_plus_echelon_lbp']), $sal($r), (int)round($r['net_salary_lbp'])] !== array_map('intval', $o[0] === 'set' ? $o[3] : $o[2])) $err[] = "#$eid شهر $m: المخزَّن ≠ الخطّة";
        }
    }
    foreach ($P['lines'] as $L) { $was = $L['was']; $was[3] = (float)$was[3]; if ($lineNow((int)$L['id']) !== $was) $err[] = "سطر الإضافي #{$L['id']} تغيّر عن الخطّة"; }
    foreach ($P['add'] as $A) { if (!isset($plan[$A[0]])) $err[] = "سطر جديد لملفّ خارج الخطّة #{$A[0]}"; }
    if ($err) return ['ok' => false, 'err' => $err, 'months' => 0, 'people' => 0];
    // 2) نسخ + كل حسابات المحرّك قبل المعاملة (المحرّك يركّب أعمدة = DDL يقطع المعاملة)
    $ids = implode(',', array_map('intval', array_keys($plan)));
    $db->exec("CREATE TABLE IF NOT EXISTS _bk_ms_salold_1206 LIKE monthly_salaries");
    $db->exec("CREATE TABLE IF NOT EXISTS _bk_bonuses_salold_1206 LIKE employee_bonuses");
    $db->exec("DELETE FROM _bk_ms_salold_1206 WHERE employee_id IN ($ids)"); $db->exec("DELETE FROM _bk_bonuses_salold_1206 WHERE employee_id IN ($ids)");
    $db->exec("INSERT INTO _bk_ms_salold_1206 SELECT * FROM monthly_salaries WHERE employee_id IN ($ids) AND school_year = '$SY'");
    $db->exec("INSERT INTO _bk_bonuses_salold_1206 SELECT * FROM employee_bonuses WHERE employee_id IN ($ids)");
    $restore = function () use ($db, $ids, $SY) {
        $db->beginTransaction();
        $db->exec("DELETE FROM monthly_salaries WHERE employee_id IN ($ids) AND school_year = '$SY'"); $db->exec("INSERT INTO monthly_salaries SELECT * FROM _bk_ms_salold_1206 WHERE employee_id IN ($ids)");
        $db->exec("DELETE FROM employee_bonuses WHERE employee_id IN ($ids)"); $db->exec("INSERT INTO employee_bonuses SELECT * FROM _bk_bonuses_salold_1206 WHERE employee_id IN ($ids)");
        $db->commit();
    };
    $calc = [];
    foreach ($plan as $eid => $ops) foreach ($ops as $m => $o) if ($o[0] !== 'copy') {
        $get->execute([(int)$eid, (int)$m]); $r = $get->fetch(PDO::FETCH_ASSOC);
        $pc = new PayrollCalculator((int)$eid, (int)$m, 2026); $ech = (float)$r['echelon_value_lbp']; $grade = $r['grade_at_month'];
        $base = ($o[0] === 'base' || $o[0] === 'set') ? (float)$o[1] - $ech : (float)$r['base_salary_lbp'];
        $prime = $o[0] === 'extra' ? (float)$o[1] - (float)$r['extra_lbp'] - (float)$r['aide_complementaire_lbp'] : ($o[0] === 'set' ? (float)$o[2] - (float)$r['extra_lbp'] - (float)$r['aide_complementaire_lbp'] : (float)$r['prime_fixe_lbp']);
        if ($o[0] === 'set' && (int)round($base + $ech) !== (int)round((float)$r['base_plus_echelon_lbp']) && (string)$db->query("SELECT employee_type FROM employees WHERE id = " . (int)$eid)->fetchColumn() === 'enseignant_titulaire') {
            // ⚖️ ملاك: الأساس الجديد يجب أن يكون رقم القانون نفسه (السلسلة اليوم) — وتُكتب درجته مع الصفّ
            $law = $pc->calculate();
            if ((int)round((float)$law['base_plus_echelon_lbp']) !== (int)round((float)$o[1])) { $err[] = "#$eid شهر $m: أساس القديم " . (int)$o[1] . " ≠ القانون " . (int)round((float)$law['base_plus_echelon_lbp']); continue; }
            $base = (float)$law['base_salary_lbp']; $ech = (float)$law['echelon_value_lbp']; $grade = $law['grade_at_month'];
            // 📐 عُرف البرنامج لشهر نزول الدرجات (2026-07-31): أوّل شهر مصحَّح بعد شهر مخزَّن بدرجة أدنى، ودرجته كسرية ⇒ الفرق بعمود «قيمة الدرجة»
            //    (الأساس = مجموع الشهر السابق)، ثم ينضمّ للأساس بالأشهر التالية. المجموع نفسه.
            if (!isset($ops[(int)$m - 1]) && (float)$grade != floor((float)$grade)) {
                $pm = (int)$m === 1 ? [12, 2025] : [(int)$m - 1, 2026];
                $pr = $db->query("SELECT grade_at_month g, base_plus_echelon_lbp b FROM monthly_salaries WHERE employee_id = " . (int)$eid . " AND month = {$pm[0]} AND year = {$pm[1]} AND COALESCE(is_indemnity_month,0) = 0")->fetch(PDO::FETCH_ASSOC);
                if ($pr && floor((float)$grade) > floor((float)$pr['g']) && (float)$pr['b'] > 0 && (float)$pr['b'] < $base + $ech) { $ech = $base + $ech - (float)$pr['b']; $base = (float)$pr['b']; }
            }
        }
        $calc[(int)$eid][(int)$m] = $pc->computeFrom($base, $ech, $grade, $prime, (float)$r['aide_complementaire_lbp'], (float)$r['transport_complement_lbp']);
        $calc[(int)$eid][(int)$m]['grade_at_month'] = $grade;
    }
    if ($err) return ['ok' => false, 'err' => $err, 'months' => 0, 'people' => 0];
    $db->beginTransaction();
    try {
        foreach ($P['lines'] as $L) { $set = []; $val = []; foreach ($L['set'] as $k => $v) { $set[] = "`$k` = ?"; $val[] = $v; } $val[] = (int)$L['id']; $db->prepare("UPDATE employee_bonuses SET " . implode(', ', $set) . " WHERE id = ?")->execute($val); }
        foreach ($P['add'] as $A) $db->prepare("INSERT INTO employee_bonuses (employee_id, bonus_type, period_number, school_year, amount, value_type, currency, start_month, end_month, is_active) VALUES (?, ?, ?, ?, ?, ?, 'LBP', ?, ?, 1)")->execute($A);
        foreach ($plan as $eid => $ops) {
            $eid = (int)$eid; ksort($ops);
            foreach ($ops as $m => $o) {
                $m = (int)$m; $get->execute([$eid, $m]); $t = $get->fetch(PDO::FETCH_ASSOC);
                if ($o[0] !== 'copy') {
                    $d = $calc[$eid][$m]; $set = []; $val = [];
                    foreach ($num as $k) if (array_key_exists($k, $d) && $d[$k] !== null) { $set[] = "$k = ?"; $val[] = $d[$k]; }
                    if (($d['grade_at_month'] ?? null) !== null) { $set[] = "grade_at_month = ?"; $val[] = $d['grade_at_month']; }
                    $val[] = (int)$t['id'];
                    $db->prepare("UPDATE monthly_salaries SET " . implode(', ', $set) . ", calculated_at = NOW() WHERE id = ?")->execute($val);
                } else {
                    $get->execute([$eid, (int)$o[1]]); $s = $get->fetch(PDO::FETCH_ASSOC);
                    if (!$s) { $err[] = "#$eid شهر $m: شهر المصدر {$o[1]} غير موجود"; continue; }
                    $tr = (float)$o[2][7];
                    $s['transport_lbp'] = $tr; $s['transport_complement_lbp'] = $tr;
                    $s['total_due_lbp'] = (float)$s['net_salary_lbp'] + (float)$s['family_allowance_lbp'] + $tr;
                    if ((float)$s['exchange_rate'] > 0) $s['total_due_usd'] = round($s['total_due_lbp'] / (float)$s['exchange_rate'], 2);
                    $s['month'] = $m; $s['calculated_at'] = date('Y-m-d H:i:s'); unset($s['id'], $s['created_at']);
                    if ($t) { $set = []; $val = []; foreach ($s as $k => $v) { $set[] = "`$k` = ?"; $val[] = $v; } $val[] = (int)$t['id']; $db->prepare("UPDATE monthly_salaries SET " . implode(', ', $set) . " WHERE id = ?")->execute($val); }
                    else { $db->prepare("INSERT INTO monthly_salaries (`" . implode('`,`', array_keys($s)) . "`) VALUES (" . implode(',', array_fill(0, count($s), '?')) . ")")->execute(array_values($s)); }
                }
                $nM++;
            }
        }
        $verify();
        if (!$db->inTransaction()) { $restore(); return ['ok' => false, 'err' => array_merge(['🧨 المعاملة انقطعت — أُرجع كل شيء من النسخ'], $err), 'months' => 0, 'people' => 0]; }
        if ($err) { $db->rollBack(); return ['ok' => false, 'err' => $err, 'months' => 0, 'people' => 0]; }
        $db->commit();
    } catch (Throwable $e) { if ($db->inTransaction()) $db->rollBack(); else $restore(); return ['ok' => false, 'err' => ['EXC ' . $e->getMessage() . ' @' . $e->getLine()], 'months' => 0, 'people' => 0]; }
    // 3) 🔒 الثبات: فتحُ البطاقة السنوية يركّب سطور الإضافي على المخزَّن — يجب ألّا يغيّر شيئاً
    try { foreach ($plan as $eid => $ops) overlayStoredYearBonuses((int)$eid, $SY); } catch (Throwable $e) { $err[] = 'overlay: ' . $e->getMessage(); }
    $verify();
    if ($err || $dry) { $restore(); if ($err) array_unshift($err, 'بعد تركيب السطور — أُرجع كل شيء من النسخ'); }
    return ['ok' => !$err, 'err' => $err, 'months' => $nM, 'people' => count($plan)];
}

/** 📒 خطّة «راتب الجديد = راتب القديم» لكل مدرسة قرّرها (أرقام برنامجه القديم كما هي يوم 6/12/2026). */
function salaryAsOldPlan20261206(): array {
    return [
        4 => [   // عبرا: 10 أسماء، 40 شهراً — 7 متعاقدين + موظفة ناقصهم تموز/آب/أيلول، ايف عيد الأساس 36م من 1/1، ميرلا الخوري الإضافي 71م، تغريد غدار أيلول 55م
            'rows' => [
                1815 => [   // ايف فرادي عيد
                    1 => ['base', 36000000, [0, 36000000, 34920000], [36000000, 72000000, 2160000, 780000, 69060000, 0, 0, 9000000]],
                    2 => ['base', 36000000, [0, 36000000, 34920000], [36000000, 72000000, 2160000, 780000, 69060000, 0, 0, 9000000]],
                    3 => ['base', 36000000, [0, 36000000, 34920000], [36000000, 72000000, 2160000, 780000, 69060000, 0, 0, 9000000]],
                    4 => ['base', 36000000, [0, 36000000, 34920000], [36000000, 72000000, 2160000, 780000, 69060000, 0, 0, 9000000]],
                    5 => ['base', 36000000, [0, 36000000, 34920000], [36000000, 72000000, 2160000, 780000, 69060000, 0, 0, 9000000]],
                    6 => ['base', 36000000, [0, 36000000, 34920000], [36000000, 72000000, 2160000, 780000, 69060000, 0, 0, 9000000]],
                    7 => ['copy', 6, [36000000, 72000000, 2160000, 780000, 69060000, 0, 0, 0]],
                    8 => ['copy', 6, [36000000, 72000000, 2160000, 780000, 69060000, 0, 0, 0]],
                    9 => ['copy', 6, [36000000, 72000000, 2160000, 780000, 69060000, 0, 0, 0]],
                ],
                1816 => [   // جوانا ايلي حرب
                    7 => ['copy', 6, [1400000, 65400000, 1962000, 558000, 62880000, 0, 0, 0]],
                    8 => ['copy', 6, [1400000, 65400000, 1962000, 558000, 62880000, 0, 0, 0]],
                    9 => ['copy', 6, [1400000, 65400000, 1962000, 558000, 62880000, 0, 0, 0]],
                ],
                1817 => [   // دورلين جورج روفايل
                    7 => ['copy', 6, [1525000, 36525000, 1095750, 0, 35429250, 0, 0, 0]],
                    8 => ['copy', 6, [1525000, 36525000, 1095750, 0, 35429250, 0, 0, 0]],
                    9 => ['copy', 6, [1525000, 36525000, 1095750, 0, 35429250, 0, 0, 0]],
                ],
                1819 => [   // ماري الياس بركات
                    7 => ['copy', 6, [800000, 42800000, 1284000, 106000, 41410000, 0, 0, 0]],
                    8 => ['copy', 6, [800000, 42800000, 1284000, 106000, 41410000, 0, 0, 0]],
                    9 => ['copy', 6, [800000, 42800000, 1284000, 106000, 41410000, 0, 0, 0]],
                ],
                1820 => [   // مايكل جورج متى
                    7 => ['copy', 6, [500000, 35500000, 1065000, 0, 34435000, 0, 0, 0]],
                    8 => ['copy', 6, [500000, 35500000, 1065000, 0, 34435000, 0, 0, 0]],
                    9 => ['copy', 6, [500000, 35500000, 1065000, 0, 34435000, 0, 0, 0]],
                ],
                1821 => [   // باتريسيا نقولا متى
                    7 => ['copy', 6, [1325000, 36325000, 1089750, 0, 35235250, 0, 0, 0]],
                    8 => ['copy', 6, [1325000, 36325000, 1089750, 0, 35235250, 0, 0, 0]],
                    9 => ['copy', 6, [1325000, 36325000, 1089750, 0, 35235250, 0, 0, 0]],
                ],
                1822 => [   // ربيكا جان الغزال
                    7 => ['copy', 6, [1525000, 36525000, 1095750, 0, 35429250, 0, 0, 0]],
                    8 => ['copy', 6, [1525000, 36525000, 1095750, 0, 35429250, 0, 0, 0]],
                    9 => ['copy', 6, [1525000, 36525000, 1095750, 0, 35429250, 0, 0, 0]],
                ],
                1853 => [   // تينا شربل ايوب
                    7 => ['copy', 6, [28000000, 28000000, 840000, 0, 27160000, 0, 0, 0]],
                    8 => ['copy', 6, [28000000, 28000000, 840000, 0, 27160000, 0, 0, 0]],
                    9 => ['copy', 6, [28000000, 28000000, 840000, 0, 27160000, 0, 0, 0]],
                ],
                1788 => [   // ميرلا جرجس الخوري
                    1 => ['extra', 71000000, [2815000, 111815000, 99647406], [2815000, 73815000, 2214450, 675444, 66496206, 4428900, 0, 9000000]],
                    2 => ['extra', 71000000, [2815000, 111815000, 99647406], [2815000, 73815000, 2214450, 675444, 66496206, 4428900, 0, 9000000]],
                    3 => ['extra', 71000000, [2815000, 111815000, 99647406], [2815000, 73815000, 2214450, 675444, 66496206, 4428900, 0, 9000000]],
                    4 => ['extra', 71000000, [2815000, 111815000, 99647406], [2815000, 73815000, 2214450, 675444, 66496206, 4428900, 0, 9000000]],
                    5 => ['extra', 71000000, [2815000, 111815000, 99647406], [2815000, 73815000, 2214450, 675444, 66496206, 4428900, 0, 9000000]],
                    6 => ['extra', 71000000, [2815000, 111815000, 99647406], [2815000, 73815000, 2214450, 675444, 66496206, 4428900, 0, 9000000]],
                    7 => ['extra', 71000000, [2815000, 111815000, 99647406], [2815000, 73815000, 2214450, 675444, 66496206, 4428900, 0, 0]],
                    8 => ['extra', 71000000, [2815000, 111815000, 99647406], [2815000, 73815000, 2214450, 675444, 66496206, 4428900, 0, 0]],
                    9 => ['extra', 71000000, [2815000, 111815000, 99647406], [2815000, 73815000, 2214450, 675444, 66496206, 4428900, 0, 0]],
                ],
                1397 => [   // تغريد محمد غدار
                    9 => ['extra', 55000000, [1180000, 46180000, 44621000], [1180000, 56180000, 1685400, 373600, 54121000, 0, 0, 0]],
                ],
            ],
            'lines' => [
                ['id' => 964, 'was' => [1815, 'prime_fixe', '2025-2026', 36000000, 'amount', 10, 6, 1], 'set' => ['end_month' => 9]],
                ['id' => 965, 'was' => [1816, 'prime_fixe', '2025-2026', 64000000, 'amount', 10, 6, 1], 'set' => ['end_month' => 9]],
                ['id' => 966, 'was' => [1817, 'prime_fixe', '2025-2026', 35000000, 'amount', 10, 6, 1], 'set' => ['end_month' => 9]],
                ['id' => 968, 'was' => [1819, 'prime_fixe', '2025-2026', 42000000, 'amount', 10, 6, 1], 'set' => ['end_month' => 9]],
                ['id' => 969, 'was' => [1820, 'prime_fixe', '2025-2026', 35000000, 'amount', 10, 6, 1], 'set' => ['end_month' => 9]],
                ['id' => 970, 'was' => [1821, 'prime_fixe', '2025-2026', 35000000, 'amount', 10, 6, 1], 'set' => ['end_month' => 9]],
                ['id' => 971, 'was' => [1822, 'prime_fixe', '2025-2026', 35000000, 'amount', 10, 6, 1], 'set' => ['end_month' => 9]],
                ['id' => 2268, 'was' => [1788, 'prime_fixe', '2025-2026', 65, 'percent', 10, 9, 1], 'set' => ['end_month' => 12]],
                ['id' => 899, 'was' => [1397, 'prime_fixe', '2025-2026', 55000000, 'amount', 8, 8, 1], 'set' => ['end_month' => 9]],
                ['id' => 900, 'was' => [1397, 'prime_fixe', '2025-2026', 45000000, 'amount', 9, 9, 1], 'set' => ['is_active' => 0]],
            ],
            'add' => [[1788, 'prime_fixe', 2, '2025-2026', 71000000, 'amount', 1, 9]],
        ],
        5 => [   // جون: 8 أسماء
            'rows' => [
                1769 => [   // تريزيا انطوان مارون
                    8 => ['copy', 7, [1325000, 36325000, 1089750, 0, 35235250, 0, 0, 0]],
                    9 => ['copy', 7, [1325000, 36325000, 1089750, 0, 35235250, 0, 0, 0]],
                ],
                1771 => [   // سمر رفيق عيد
                    8 => ['copy', 7, [2000000, 35000000, 1050000, 0, 33950000, 0, 0, 0]],
                    9 => ['copy', 7, [2000000, 35000000, 1050000, 0, 33950000, 0, 0, 0]],
                ],
                1772 => [   // ماريا ميشال اسكندر
                    8 => ['copy', 7, [2000000, 35000000, 1050000, 0, 33950000, 0, 0, 0]],
                    9 => ['copy', 7, [2000000, 35000000, 1050000, 0, 33950000, 0, 0, 0]],
                ],
                1527 => [   // احمد ربيع السيد
                    8 => ['copy', 7, [2550000, 36550000, 1096500, 0, 35453500, 0, 0, 0]],
                    9 => ['copy', 7, [2550000, 36550000, 1096500, 0, 35453500, 0, 0, 0]],
                ],
                1848 => [   // اليو حبيب زعرور
                    7 => ['extra', 42000000, [2000000, 2000000, 1940000], [2000000, 44000000, 1320000, 130000, 42550000, 0, 0, 0]],
                    8 => ['copy', 7, [2000000, 44000000, 1320000, 130000, 42550000, 0, 0, 0]],
                    9 => ['copy', 7, [2000000, 44000000, 1320000, 130000, 42550000, 0, 0, 0]],
                ],
                1738 => [   // زهير خالد يونس
                    8 => ['copy', 7, [1000000, 32000000, 960000, 0, 31040000, 0, 0, 0]],
                    9 => ['copy', 7, [1000000, 32000000, 960000, 0, 31040000, 0, 0, 0]],
                ],
                648 => [   // ميرنا سمير البستاني
                    8 => ['copy', 7, [31000000, 31000000, 930000, 0, 30070000, 0, 0, 0]],
                    9 => ['copy', 7, [31000000, 31000000, 930000, 0, 30070000, 0, 0, 0]],
                ],
                238 => [   // ابتسام نجيب ابو ضاهر
                    1 => ['extra', 72000000, [2720000, 75720000, 68158128], [2720000, 74720000, 2241600, 709472, 67285728, 4483200, 0, 9000000]],
                    2 => ['extra', 72000000, [2720000, 75720000, 68158128], [2720000, 74720000, 2241600, 709472, 67285728, 4483200, 0, 9000000]],
                    3 => ['extra', 72000000, [2720000, 75720000, 68158128], [2720000, 74720000, 2241600, 709472, 67285728, 4483200, 0, 9000000]],
                    4 => ['extra', 72000000, [2720000, 75720000, 68158128], [2720000, 74720000, 2241600, 709472, 67285728, 4483200, 0, 9000000]],
                    5 => ['extra', 72000000, [2720000, 75720000, 68158128], [2720000, 74720000, 2241600, 709472, 67285728, 4483200, 0, 9000000]],
                    6 => ['extra', 72000000, [2720000, 75720000, 68158128], [2720000, 74720000, 2241600, 709472, 67285728, 4483200, 0, 9000000]],
                    7 => ['extra', 72000000, [2720000, 75720000, 68158128], [2720000, 74720000, 2241600, 709472, 67285728, 4483200, 0, 0]],
                    8 => ['extra', 72000000, [2720000, 75720000, 68158128], [2720000, 74720000, 2241600, 709472, 67285728, 4483200, 0, 0]],
                    9 => ['extra', 72000000, [2720000, 75720000, 68158128], [2720000, 74720000, 2241600, 709472, 67285728, 4483200, 0, 0]],
                ],
            ],
            'lines' => [
                ['id' => 1451, 'was' => [1848, 'prime_fixe', '2025-2026', 42000000, 'amount', 10, 6, 1], 'set' => ['end_month' => 12]],
                ['id' => 1446, 'was' => [238, 'prime_fixe', '2025-2026', 45, 'percent', null, null, 1], 'set' => ['start_month' => 10, 'end_month' => 12]],
            ],
            'add' => [[1848, 'prime_fixe', 51, '2025-2026', 42000000, 'amount', 1, 9], [238, 'prime_fixe', 51, '2025-2026', 72000000, 'amount', 1, 9]],
        ],
        3 => [   // الحدث: 1 أسماء
            'rows' => [
                1849 => [   // كريستوف طوني شلهوب
                    7 => ['copy', 6, [1000000, 89000000, 2670000, 1460000, 84870000, 0, 0, 0]],
                    8 => ['copy', 6, [1000000, 89000000, 2670000, 1460000, 84870000, 0, 0, 0]],
                    9 => ['copy', 6, [1000000, 89000000, 2670000, 1460000, 84870000, 0, 0, 0]],
                ],
            ],
            'lines' => [
                ['id' => 983, 'was' => [1849, 'prime_fixe', '2025-2026', 88000000, 'amount', 10, 6, 1], 'set' => ['end_month' => 12]],
            ],
            'add' => [[1849, 'prime_fixe', 51, '2025-2026', 88000000, 'amount', 1, 9]],
        ],
        6 => [   // الفرزل: 1 أسماء
            'rows' => [
                568 => [   // دولي ناصيف شحاده
                    1 => ['set', 2625000, 93000000, [1755000, 95755000, 85636662], [2625000, 95625000, 2868750, 1495500, 85523250, 5737500, 0, 9000000]],
                    2 => ['set', 2625000, 93000000, [1755000, 95755000, 85636662], [2625000, 95625000, 2868750, 1495500, 85523250, 5737500, 0, 9000000]],
                    3 => ['set', 2625000, 93000000, [1755000, 95755000, 85636662], [2625000, 95625000, 2868750, 1495500, 85523250, 5737500, 0, 9000000]],
                    4 => ['set', 2625000, 93000000, [1755000, 95755000, 85636662], [2625000, 95625000, 2868750, 1495500, 85523250, 5737500, 0, 9000000]],
                    5 => ['set', 2625000, 93000000, [1755000, 95755000, 85636662], [2625000, 95625000, 2868750, 1495500, 85523250, 5737500, 0, 9000000]],
                    6 => ['set', 2625000, 93000000, [1755000, 95755000, 85636662], [2625000, 95625000, 2868750, 1495500, 85523250, 5737500, 0, 9000000]],
                    7 => ['set', 2625000, 93000000, [1755000, 95755000, 85636662], [2625000, 95625000, 2868750, 1495500, 85523250, 5737500, 0, 0]],
                    8 => ['set', 2625000, 93000000, [1755000, 95755000, 85636662], [2625000, 95625000, 2868750, 1495500, 85523250, 5737500, 0, 0]],
                    9 => ['set', 2625000, 93000000, [1755000, 95755000, 85636662], [2625000, 95625000, 2868750, 1495500, 85523250, 5737500, 0, 0]],
                ],
            ],
            'lines' => [
                ['id' => 770, 'was' => [568, 'prime_fixe', '2025-2026', 90, 'percent', null, null, 1], 'set' => ['start_month' => 10, 'end_month' => 12]],
            ],
            'add' => [[568, 'prime_fixe', 51, '2025-2026', 93000000, 'amount', 1, 9]],
        ],
        7 => [   // أبلح: 7 أسماء
            'rows' => [
                923 => [   // جويل ريمون قيقانو
                    1 => ['set', 2155000, 68000000, [1635000, 70635000, 63699912], [2155000, 70155000, 2104650, 568914, 63272136, 4209300, 0, 9000000]],
                    2 => ['set', 2155000, 68000000, [1635000, 70635000, 63699912], [2155000, 70155000, 2104650, 568914, 63272136, 4209300, 0, 9000000]],
                    3 => ['set', 2155000, 68000000, [1635000, 70635000, 63699912], [2155000, 70155000, 2104650, 568914, 63272136, 4209300, 0, 9000000]],
                    4 => ['set', 2155000, 68000000, [1635000, 70635000, 63699912], [2155000, 70155000, 2104650, 568914, 63272136, 4209300, 0, 9000000]],
                    5 => ['set', 2155000, 68000000, [1635000, 70635000, 63699912], [2155000, 70155000, 2104650, 568914, 63272136, 4209300, 0, 9000000]],
                    6 => ['set', 2155000, 68000000, [1635000, 70635000, 63699912], [2155000, 70155000, 2104650, 568914, 63272136, 4209300, 0, 9000000]],
                    7 => ['set', 2155000, 68000000, [1635000, 70635000, 63699912], [2155000, 70155000, 2104650, 568914, 63272136, 4209300, 0, 0]],
                    8 => ['set', 2155000, 68000000, [1635000, 70635000, 63699912], [2155000, 70155000, 2104650, 568914, 63272136, 4209300, 0, 0]],
                    9 => ['set', 2155000, 68000000, [1635000, 70635000, 63699912], [2155000, 70155000, 2104650, 568914, 63272136, 4209300, 0, 0]],
                ],
                321 => [   // رلى موريس حاتم
                    1 => ['set', 3215000, 101000000, [3805000, 103805000, 92659482], [3215000, 104215000, 3126450, 1818484, 93017166, 6252900, 0, 9000000]],
                    2 => ['set', 3215000, 101000000, [3805000, 103805000, 92659482], [3215000, 104215000, 3126450, 1818484, 93017166, 6252900, 0, 9000000]],
                    3 => ['set', 3215000, 101000000, [3805000, 103805000, 92659482], [3215000, 104215000, 3126450, 1818484, 93017166, 6252900, 0, 9000000]],
                    4 => ['set', 3215000, 101000000, [3805000, 103805000, 92659482], [3215000, 104215000, 3126450, 1818484, 93017166, 6252900, 0, 9000000]],
                    5 => ['set', 3215000, 101000000, [3805000, 103805000, 92659482], [3215000, 104215000, 3126450, 1818484, 93017166, 6252900, 0, 9000000]],
                    6 => ['set', 3215000, 101000000, [3805000, 103805000, 92659482], [3215000, 104215000, 3126450, 1818484, 93017166, 6252900, 0, 9000000]],
                    7 => ['set', 3215000, 101000000, [3805000, 103805000, 92659482], [3215000, 104215000, 3126450, 1818484, 93017166, 6252900, 0, 0]],
                    8 => ['set', 3215000, 101000000, [3805000, 103805000, 92659482], [3215000, 104215000, 3126450, 1818484, 93017166, 6252900, 0, 0]],
                    9 => ['set', 3215000, 101000000, [3805000, 103805000, 92659482], [3215000, 104215000, 3126450, 1818484, 93017166, 6252900, 0, 0]],
                ],
                1474 => [   // رونزا ميشال فرج
                    1 => ['set', 1875000, 59000000, [1325000, 62325000, 56137240], [1875000, 60875000, 1826250, 389650, 54766600, 3652500, 0, 9000000]],
                    2 => ['set', 1875000, 59000000, [1325000, 62325000, 56294040], [1875000, 60875000, 1826250, 394450, 55001800, 3652500, 0, 9000000]],
                    3 => ['set', 1875000, 59000000, [1325000, 62325000, 56294040], [1875000, 60875000, 1826250, 394450, 55001800, 3652500, 0, 9000000]],
                    4 => ['set', 1875000, 59000000, [1325000, 62325000, 56294040], [1875000, 60875000, 1826250, 394450, 55001800, 3652500, 0, 9000000]],
                    5 => ['set', 1875000, 59000000, [1325000, 62325000, 56294040], [1875000, 60875000, 1826250, 394450, 55001800, 3652500, 0, 9000000]],
                    6 => ['set', 1875000, 59000000, [1325000, 62325000, 56294040], [1875000, 60875000, 1826250, 394450, 55001800, 3652500, 0, 9000000]],
                    7 => ['set', 1875000, 59000000, [1325000, 62325000, 56294040], [1875000, 60875000, 1826250, 394450, 55001800, 3652500, 0, 0]],
                    8 => ['set', 1875000, 59000000, [1325000, 62325000, 56294040], [1875000, 60875000, 1826250, 394450, 55001800, 3652500, 0, 0]],
                    9 => ['set', 1875000, 59000000, [1325000, 62325000, 56294040], [1875000, 60875000, 1826250, 394450, 55001800, 3652500, 0, 0]],
                ],
                327 => [   // سيدي عسّاف نصراللّه
                    1 => ['set', 3100000, 98000000, [2815000, 100815000, 90051006], [3100000, 101100000, 3033000, 1701360, 90299640, 6066000, 0, 9000000]],
                    2 => ['set', 3100000, 98000000, [2815000, 100815000, 90051006], [3100000, 101100000, 3033000, 1701360, 90299640, 6066000, 0, 9000000]],
                    3 => ['set', 3100000, 98000000, [2815000, 100815000, 90051006], [3100000, 101100000, 3033000, 1701360, 90299640, 6066000, 0, 9000000]],
                    4 => ['set', 3100000, 98000000, [2815000, 100815000, 90051006], [3100000, 101100000, 3033000, 1701360, 90299640, 6066000, 0, 9000000]],
                    5 => ['set', 3100000, 98000000, [2815000, 100815000, 90051006], [3100000, 101100000, 3033000, 1701360, 90299640, 6066000, 0, 9000000]],
                    6 => ['set', 3100000, 98000000, [2815000, 100815000, 90051006], [3100000, 101100000, 3033000, 1701360, 90299640, 6066000, 0, 9000000]],
                    7 => ['set', 3100000, 98000000, [2815000, 100815000, 90051006], [3100000, 101100000, 3033000, 1701360, 90299640, 6066000, 0, 0]],
                    8 => ['set', 3100000, 98000000, [2815000, 100815000, 90051006], [3100000, 101100000, 3033000, 1701360, 90299640, 6066000, 0, 0]],
                    9 => ['set', 3100000, 98000000, [2815000, 100815000, 90051006], [3100000, 101100000, 3033000, 1701360, 90299640, 6066000, 0, 0]],
                ],
                333 => [   // لينا عبداللّه الدرزي
                    1 => ['set', 3330000, 105000000, [2385000, 108385000, 96655074], [3330000, 108330000, 3249900, 1973208, 96607092, 6499800, 0, 9000000]],
                    2 => ['set', 3330000, 105000000, [2385000, 108385000, 96655074], [3330000, 108330000, 3249900, 1973208, 96607092, 6499800, 0, 9000000]],
                    3 => ['set', 3330000, 105000000, [2385000, 108385000, 96655074], [3330000, 108330000, 3249900, 1973208, 96607092, 6499800, 0, 9000000]],
                    4 => ['set', 3330000, 105000000, [2385000, 108385000, 96655074], [3330000, 108330000, 3249900, 1973208, 96607092, 6499800, 0, 9000000]],
                    5 => ['set', 3330000, 105000000, [2385000, 108385000, 96655074], [3330000, 108330000, 3249900, 1973208, 96607092, 6499800, 0, 9000000]],
                    6 => ['set', 3330000, 105000000, [2385000, 108385000, 96655074], [3330000, 108330000, 3249900, 1973208, 96607092, 6499800, 0, 9000000]],
                    7 => ['set', 3330000, 105000000, [2385000, 108385000, 96655074], [3330000, 108330000, 3249900, 1973208, 96607092, 6499800, 0, 0]],
                    8 => ['set', 3330000, 105000000, [2385000, 108385000, 96655074], [3330000, 108330000, 3249900, 1973208, 96607092, 6499800, 0, 0]],
                    9 => ['set', 3330000, 105000000, [2385000, 108385000, 96655074], [3330000, 108330000, 3249900, 1973208, 96607092, 6499800, 0, 0]],
                ],
                1831 => [   // روزالي جان زيتو
                    7 => ['copy', 6, [2000000, 58000000, 1740000, 410000, 55850000, 0, 0, 0]],
                    8 => ['copy', 6, [2000000, 58000000, 1740000, 410000, 55850000, 0, 0, 0]],
                    9 => ['copy', 6, [2000000, 58000000, 1740000, 410000, 55850000, 0, 0, 0]],
                ],
                348 => [   // سعدى فارس سيده
                    1 => ['set', 2200000, 69000000, [0, 69000000, 66270000], [2200000, 71200000, 2136000, 748000, 68316000, 0, 0, 7200000]],
                    2 => ['set', 2200000, 69000000, [0, 69000000, 66270000], [2200000, 71200000, 2136000, 748000, 68316000, 0, 0, 7200000]],
                    3 => ['set', 2200000, 69000000, [0, 69000000, 66270000], [2200000, 71200000, 2136000, 748000, 68316000, 0, 0, 7200000]],
                    4 => ['set', 2200000, 69000000, [0, 69000000, 66270000], [2200000, 71200000, 2136000, 748000, 68316000, 0, 0, 7200000]],
                    5 => ['set', 2200000, 69000000, [0, 69000000, 66270000], [2200000, 71200000, 2136000, 748000, 68316000, 0, 0, 7200000]],
                    6 => ['set', 2200000, 69000000, [0, 69000000, 66270000], [2200000, 71200000, 2136000, 748000, 68316000, 0, 0, 7200000]],
                    7 => ['set', 2200000, 69000000, [0, 69000000, 66270000], [2200000, 71200000, 2136000, 748000, 68316000, 0, 0, 0]],
                    8 => ['set', 2200000, 69000000, [0, 69000000, 66270000], [2200000, 71200000, 2136000, 748000, 68316000, 0, 0, 0]],
                    9 => ['set', 2200000, 69000000, [0, 69000000, 66270000], [2200000, 71200000, 2136000, 748000, 68316000, 0, 0, 0]],
                ],
            ],
            'lines' => [
                ['id' => 812, 'was' => [923, 'prime_fixe', '2025-2026', 71, 'percent', null, null, 1], 'set' => ['start_month' => 10, 'end_month' => 12]],
                ['id' => 788, 'was' => [321, 'prime_fixe', '2025-2026', 44.5, 'percent', null, null, 1], 'set' => ['start_month' => 10, 'end_month' => 12]],
                ['id' => 778, 'was' => [1474, 'prime_fixe', '2025-2026', 78, 'percent', null, null, 1], 'set' => ['start_month' => 10, 'end_month' => 12]],
                ['id' => 796, 'was' => [327, 'prime_fixe', '2025-2026', 58.5, 'percent', null, null, 1], 'set' => ['start_month' => 10, 'end_month' => 12]],
                ['id' => 800, 'was' => [333, 'prime_fixe', '2025-2026', 75, 'percent', null, null, 1], 'set' => ['start_month' => 10, 'end_month' => 12]],
                ['id' => 976, 'was' => [1831, 'prime_fixe', '2025-2026', 56000000, 'amount', 10, 6, 1], 'set' => ['end_month' => 12]],
            ],
            'add' => [[923, 'prime_fixe', 51, '2025-2026', 68000000, 'amount', 1, 9], [321, 'prime_fixe', 51, '2025-2026', 101000000, 'amount', 1, 9], [1474, 'prime_fixe', 51, '2025-2026', 59000000, 'amount', 1, 9], [327, 'prime_fixe', 51, '2025-2026', 98000000, 'amount', 1, 9], [333, 'prime_fixe', 51, '2025-2026', 105000000, 'amount', 1, 9], [1831, 'prime_fixe', 51, '2025-2026', 56000000, 'amount', 1, 9]],
        ],
    ];
}
/** 📒 مرّة واحدة لكل مدرسة، **بعد** شفاء النقل لنفس المدرسة (الأرقام الثمانية تتضمّن النقل). فشل ⇒ لا يتغيّر شيء ويُكتب السبب بـ<المفتاح>_err. */
// 🚌 (2026-12-06، قراره: «لا، بالجديد منحطّ 9000000») ماريا الحسيني #1000051 (الحدث): نقل تشرين الأول 2026 شهر كامل 9,000,000 بدل يوم واحد 450,000.
//    من المصدر: بند النقل اليومي 450,000 يبدأ من تشرين الأول، وبند «22,500 لتشرين الأول» يتوقّف ⇒ المحرّك نفسه يعطي 9,000,000. نسخة قبل الكتابة، مرّة واحدة.
function healTransportOct1000051_20261206(): void {
    if (function_exists('isViewer') && isViewer()) return;
    $key = 'heal_transport_oct_1000051_20261206';
    try {
        if (getSetting($key, '') !== '') return;
        $db = getDB(); $eid = 1000051;
        $r = $db->query("SELECT * FROM monthly_salaries WHERE employee_id = $eid AND month = 10 AND year = 2026 AND COALESCE(is_indemnity_month,0) = 0")->fetch(PDO::FETCH_ASSOC);
        if (!$r) { setSetting($key, 'skip: no row @' . date('Y-m-d H:i')); return; }
        if ((float)$r['transport_lbp'] == 9000000.0) { setSetting($key, 'done: already @' . date('Y-m-d H:i')); return; }
        if ((int)$r['is_paid'] || (float)$r['transport_lbp'] != 450000.0) { setSetting($key . '_err', 'guard: paid=' . (int)$r['is_paid'] . ' tr=' . $r['transport_lbp']); return; }
        require_once __DIR__ . '/payroll_calculator.php';
        new PayrollCalculator($eid, 10, 2026);   // أيّ DDL للمحرّك قبل الـtransaction
        $db->exec("CREATE TABLE IF NOT EXISTS _bk_ms_troct_1206 LIKE monthly_salaries"); $db->exec("CREATE TABLE IF NOT EXISTS _bk_bonuses_troct_1206 LIKE employee_bonuses");
        $db->exec("DELETE FROM _bk_ms_troct_1206 WHERE employee_id = $eid"); $db->exec("DELETE FROM _bk_bonuses_troct_1206 WHERE employee_id = $eid");
        $db->exec("INSERT INTO _bk_ms_troct_1206 SELECT * FROM monthly_salaries WHERE id = " . (int)$r['id']);
        $db->exec("INSERT INTO _bk_bonuses_troct_1206 SELECT * FROM employee_bonuses WHERE employee_id = $eid");
        if ((int)$db->query("SELECT COUNT(*) FROM _bk_ms_troct_1206 WHERE employee_id = $eid")->fetchColumn() !== 1) { setSetting($key . '_err', 'backup failed'); return; }
        // بلا transaction: المحرّك قد يعمل DDL (commit ضمني) ⇒ الأمان = النسخة أعلاه + إرجاع كامل عند أيّ خلل
        try {
            $db->exec("UPDATE employee_bonuses SET is_active = 0 WHERE employee_id = $eid AND school_year = '2026-2027' AND bonus_type = 'transport_daily' AND is_active = 1 AND start_month = 10 AND end_month = 10 AND amount < 450000");
            $db->exec("UPDATE employee_bonuses SET start_month = 10 WHERE employee_id = $eid AND school_year = '2026-2027' AND bonus_type = 'transport_daily' AND is_active = 1 AND start_month = 11 AND end_month = 9 AND amount = 450000");
            $c = (new PayrollCalculator($eid, 10, 2026))->calculate();
            if (!is_array($c) || (float)($c['transport_lbp'] ?? 0) != 9000000.0 || (float)($c['net_salary_lbp'] ?? 0) != (float)$r['net_salary_lbp']) throw new RuntimeException('engine tr=' . ($c['transport_lbp'] ?? '?') . ' net=' . ($c['net_salary_lbp'] ?? '?'));
            $due = (float)$r['net_salary_lbp'] + 9000000; $rate = (float)$r['exchange_rate'];
            $db->prepare("UPDATE monthly_salaries SET transport_lbp = 9000000, transport_complement_lbp = 9000000, total_due_lbp = ?, total_due_usd = ? WHERE id = ?")
               ->execute([$due, $rate > 0 ? round($due / $rate, 2) : $r['total_due_usd'], (int)$r['id']]);
        } catch (Throwable $e) {
            $db->exec("REPLACE INTO monthly_salaries SELECT * FROM _bk_ms_troct_1206 WHERE employee_id = $eid"); $db->exec("REPLACE INTO employee_bonuses SELECT * FROM _bk_bonuses_troct_1206 WHERE employee_id = $eid");
            setSetting($key . '_err', mb_substr($e->getMessage(), 0, 200)); return;
        }
        if (function_exists('logAudit')) logAudit('heal_transport_oct_1000051', 'monthly_salaries', (int)$r['id'], '450000', '9000000');
        setSetting($key, 'done: 450000→9000000 @' . date('Y-m-d H:i'));
    } catch (Throwable $e) { try { setSetting($key . '_err', mb_substr($e->getMessage(), 0, 200)); } catch (Throwable $e2) {} }
}

function healSalaryAsOld20261206(): void {
    if (function_exists('isViewer') && isViewer()) return;
    foreach (salaryAsOldPlan20261206() as $sid => $P) {
        $key = 'heal_salary_as_old_20261206_s' . (int)$sid;
        try {
            if (getSetting($key, '') !== '') continue;
            if (array_key_exists((int)$sid, transportAsOldPlan20261206()) && strpos((string)getSetting('heal_transport_as_old_20261206_s' . (int)$sid, ''), 'done') !== 0) continue;
            @set_time_limit(600);
            $r = salaryAsOldApply20261206(getDB(), (int)$sid, $P, false);
            if (!$r['ok']) { setSetting($key . '_err', mb_substr(date('Y-m-d H:i') . ' — ' . implode(' · ', $r['err']), 0, 900)); if (strpos((string)($r['err'][0] ?? ''), 'أُرجع') !== false) setSetting($key, 'failed-restored @' . date('Y-m-d H:i')); continue; }
            if (function_exists('logAudit')) logAudit('salary_as_old_20261206', 'monthly_salaries', 0, null, ['school' => (int)$sid, 'people' => $r['people'], 'months' => $r['months'], 'why' => 'قراره 6/12/2026: من 1/1 لغاية 30/9/2026 القديم صحّ']);
            setSetting($key, 'done: ' . $r['people'] . ' people months=' . $r['months'] . ' @' . date('Y-m-d H:i'));
        } catch (Throwable $e) { /* لا تكسر الصفحة */ }
    }
}

/** 🚌🛡️ (2026-11-14) النقل عائلة واحدة عند الحفظ: بعد أي شاشة تكتب سطور نقل لموظف وسنة — إن صار عنده نوعان فاعلان معاً
 *  (ثابت بالشهر + يومي، أو ثابت + خانة اليومي بالملف) يبقى النوع المفضَّل $prefer ويُطفأ الآخر، فلا يتضاعف النقل أبداً.
 *  القانون: اليومي × أيام الحضور ⇒ ملف الأستاذ يفضّل اليومي؛ الشاشات الجماعية تفضّل النوع الذي طُبِّق للتوّ. يُرجع true إن أطفأ شيئاً. */
function transportFamilyEnforce(PDO $db, int $empId, string $sy, string $prefer = 'transport_daily'): bool {
    try {
        $q = $db->prepare("SELECT SUM(bonus_type = 'transport_complement') f, SUM(bonus_type = 'transport_daily') d FROM employee_bonuses
                           WHERE employee_id = ? AND school_year = ? AND is_active = 1 AND amount > 0 AND bonus_type IN ('transport_complement','transport_daily')");
        $q->execute([$empId, $sy]); [$f, $d] = $q->fetch(PDO::FETCH_NUM);
        $col = (float)$db->query("SELECT COALESCE(transport_daily_amount, 0) FROM employees WHERE id = " . (int)$empId)->fetchColumn();
        $hasDaily = (int)$d > 0 || $col > 0;
        if ((int)$f === 0 || !$hasDaily) return false;
        if ($prefer === 'transport_complement') {
            $db->prepare("UPDATE employee_bonuses SET is_active = 0 WHERE employee_id = ? AND school_year = ? AND bonus_type = 'transport_daily' AND is_active = 1")->execute([$empId, $sy]);
            $db->prepare("UPDATE employees SET transport_daily_amount = 0 WHERE id = ?")->execute([$empId]);
        } else {
            $db->prepare("UPDATE employee_bonuses SET is_active = 0 WHERE employee_id = ? AND school_year = ? AND bonus_type = 'transport_complement' AND is_active = 1")->execute([$empId, $sy]);
        }
        return true;
    } catch (Throwable $e) { return false; }
}

/** ⚖️🚌 قيمة تعويض النقل اليومي بالقانون (ليرة) — إعداد transport_law_daily_lbp (افتراضي 450,000). */
function transportLawDailyLbp(): float {
    $v = (float)getSetting('transport_law_daily_lbp', 450000);
    return $v > 0 ? $v : 450000.0;
}

/** ⛽📅 (2026-11-14 «لازم لكل شهر أقدر حطّ قدّيش صار النقل اليومي — صار عم يتغيّر حسب سعر تنكة البنزين الشهري» + «وإذا بدّي حطّ رقم لكل الأشهر كمان»)
 *  قيمة النقل اليومي بالقانون **لكل شهر**، مصدر واحد لكل المدارس: جدول rate_history بمفتاح transport_daily_lbp (سطر لكل شهر كُتبت له قيمة،
 *  effective_from = أوّل الشهر). الشهر بلا قيمة يأخذ آخر قيمة قبله؛ بلا أي قيمة ⇒ القيمة الأساسية transportLawDailyLbp() (450,000).
 *  $reset = true يمسح ذاكرة الطلب (بعد الحفظ). */
function transportDailyLawForMonth(int $month, int $year, bool $reset = false, int $schoolId = 0): float {
    // 🏫 (2026-11-14 «ليش ما حطّيتن متل ما اتّفقنا بصفحة المدرسة») القيمة لكل مدرسة: مفتاح transport_daily_lbp:S<رقم المدرسة> (من صفحة المدرسة)
    //    يغلب القيمة العامة transport_daily_lbp (صفحة النظام = كل المدارس). الشهر الفارغ عند المدرسة يرث شهرها السابق، وبلا أي قيمة لها ⇒ العامة.
    if ($reset) { transportRateRows(true); if ($month <= 0) return 0.0; }
    $rows = transportRateRows();
    $ym = $year * 100 + $month;
    // ⚖️ 14/12/2026 «رقم القانون اللي بيطلع بيضل متل القانون وانا اذا بدي زيدلها بزيد بملف الاستاذ باليد»: بين رقم المدرسة والقانون العامّ
    //    **الأحدث تاريخاً** يسري (قانون جديد يمشي على كل المدارس؛ رقم مدرسة كُتب بعده يبقى لها). تساوي التاريخ ⇒ رقم المدرسة.
    $sc = $schoolId > 0 ? transportRateLast('transport_daily_lbp:S' . $schoolId, $ym) : null; $gl = transportRateLast('transport_daily_lbp', $ym);
    if ($sc && (!$gl || $sc[0] >= $gl[0])) return (float)$sc[1];
    return $gl ? (float)$gl[1] : transportLawDailyLbp();
}
/** آخر سطر مكتوب لمفتاح نقل حتى شهر [YYYYMM, قيمة] (قيمة صفر/لا سطر ⇒ null). */
function transportRateLast(string $key, int $ym): ?array {
    $o = null; foreach ((transportRateRows()[$key] ?? []) as $k => $v) { if ($k <= $ym) $o = [(int)$k, (float)$v]; else break; }
    return ($o && $o[1] > 0) ? $o : null;
}
/** كل سطور النقل اليومي المكتوبة (العامّ · :S<مدرسة> · :C<فئة>) — ذاكرة طلب واحدة يقرأها المصدران transportDailyLawForMonth و transportDailyLawForCat. */
function transportRateRows(bool $reset = false): array {
    static $rows = null;
    if ($reset) $rows = null;
    if ($rows === null) {
        $rows = [];
        try { foreach (getDB()->query("SELECT param_key k, DATE_FORMAT(effective_from, '%Y%m') ym, value FROM rate_history WHERE param_key LIKE 'transport\\_daily\\_lbp%' ORDER BY effective_from, id")->fetchAll(PDO::FETCH_ASSOC) as $r) $rows[(string)$r['k']][(int)$r['ym']] = (float)$r['value']; }
        catch (Throwable $e) { $rows = []; }
    }
    return $rows;
}
/** فئة القانون لنوع الموظف (نفس مفاتيح lawsHubCats): ملاك / متعاقد / موظف. */
function transportCatOfType(string $type): string {
    return ['enseignant_titulaire' => 'titulaire', 'enseignant_contractuel' => 'contractuel', 'employe' => 'employe'][$type] ?? '';
}
/** 🚌👥 14/12/2026 «لا مش دايما نفس الرقم… بدو يكون في خيار لكل فئة»: قيمة النقل اليومي بالقانون لفئة بشهر.
 *  مفتاح الفئة transport_daily_lbp:C<فئة> (قانون جاء لهذه الفئة). بين رقم المدرسة وقانون الفئة والقانون العامّ: **الأحدث تاريخاً** يسري
 *  (تساوي التاريخ ⇒ المدرسة ثمّ الفئة ثمّ العامّ) · بلا قانون للفئة ⇒ نفس transportDailyLawForMonth بالحرف. الزيادة لشخص = بملفّه (سطر خاصّ يبقى كما كُتب). */
function transportDailyLawForCat(int $month, int $year, int $schoolId = 0, string $cat = ''): float {
    $g = transportDailyLawForMonth($month, $year, false, $schoolId);
    if ($cat === '') return $g;
    $ym = $year * 100 + $month;
    $c = transportRateLast('transport_daily_lbp:C' . $cat, $ym); if (!$c) return $g;
    $sc = $schoolId > 0 ? transportRateLast('transport_daily_lbp:S' . $schoolId, $ym) : null; $gl = transportRateLast('transport_daily_lbp', $ym);
    $top = max($sc[0] ?? 0, $gl[0] ?? 0);                    // تاريخ ما أعطى $g (المدرسة أو العامّ)
    return ($top > $c[0] || ($sc && $sc[0] === $c[0])) ? $g : (float)$c[1];
}
/** 💾 حفظ قيم النقل اليومي لفئة لأشهر سنة ثمّ إعادة نقل الأشهر التي تغيّرت قيمتها لهذه الفئة (غير المدفوع فقط — نفس transportResyncMonths). */
function transportCatRatesSave(PDO $db, string $sy, array $vals, string $cat): array {
    $yms = schoolYearYms($sy); if (!$yms || !in_array($cat, ['titulaire', 'contractuel', 'employe'], true)) return ['changed' => [], 'res' => ['changed' => 0, 'paid' => 0, 'locked' => 0, 'people' => 0]];
    $key = 'transport_daily_lbp:C' . $cat;
    $before = []; foreach ($yms as $ym) $before[$ym] = transportDailyLawForCat($ym % 100, intdiv($ym, 100), 0, $cat);
    $from = sprintf('%04d-10-01', intdiv($yms[0], 100)); $to = sprintf('%04d-09-30', intdiv($yms[11], 100));
    $old = $db->prepare("SELECT effective_from, value FROM rate_history WHERE param_key = ? AND effective_from BETWEEN ? AND ? ORDER BY effective_from"); $old->execute([$key, $from, $to]);
    $oldRows = $old->fetchAll(PDO::FETCH_ASSOC);
    $db->prepare("DELETE FROM rate_history WHERE param_key = ? AND effective_from BETWEEN ? AND ?")->execute([$key, $from, $to]);
    $ins = $db->prepare("INSERT INTO rate_history (param_key, value, effective_from, effective_to, notes) VALUES (?, ?, ?, NULL, ?)");
    foreach ($yms as $ym) if (isset($vals[$ym]) && (float)$vals[$ym] > 0) $ins->execute([$key, round((float)$vals[$ym]), sprintf('%04d-%02d-01', intdiv($ym, 100), $ym % 100), 'النقل اليومي — ' . $sy . ' — فئة ' . $cat]);
    transportDailyLawForMonth(0, 0, true); transportLawValues(true);
    $changed = []; foreach ($yms as $ym) if (abs(transportDailyLawForCat($ym % 100, intdiv($ym, 100), 0, $cat) - $before[$ym]) > 0.001) $changed[] = $ym;
    $res = transportResyncMonths($db, $changed, 0);
    if (function_exists('logAudit')) logAudit('transport_daily_rates_cat', 'rate_history', 0, $oldRows, ['sy' => $sy, 'cat' => $cat, 'values' => $vals, 'months_changed' => $changed, 'resync' => $res]);
    return ['changed' => $changed, 'res' => $res];
}
/** كل القيم التي أخذها القانون (الأساسية + ما كُتب بالجدول العامّ وجداول المدارس) — سطر نقل يومي بالليرة مبلغه واحدة منها = «يتبع القانون». */
function transportLawValues(bool $reset = false): array {
    static $vals = null;
    if ($reset) $vals = null;
    if ($vals === null) {
        $vals = [(string)round(transportLawDailyLbp()) => true];
        try { foreach (getDB()->query("SELECT DISTINCT value FROM rate_history WHERE param_key LIKE 'transport\\_daily\\_lbp%'")->fetchAll(PDO::FETCH_COLUMN) as $v) $vals[(string)round((float)$v)] = true; }
        catch (Throwable $e) {}
    }
    return $vals;
}
/** القيمة اليومية الفعلية لسطر نقل بالليرة بشهر معيّن: السطر الذي يتبع القانون (مبلغه من قيم القانون) يأخذ قيمة الشهر من جدول مدرسته
 *  (وإلا العامّ)؛ السطر الخاصّ (مبلغ آخر كتبه لأستاذ بعينه = استثناء بملفه) يبقى كما كُتب. */
function transportDailyEffective(float $lineAmount, int $month, int $year, int $schoolId = 0, string $cat = ''): float {
    if ($lineAmount <= 0) return $lineAmount;
    return isset(transportLawValues()[(string)round($lineAmount)]) ? transportDailyLawForCat($month, $year, $schoolId, $cat) : $lineAmount;
}
/** 💾 حفظ قيم النقل اليومي لأشهر سنة (العامّة $schoolId = 0، أو لمدرسة) ثمّ إعادة نقل الأشهر التي تغيّرت قيمتها (غير المدفوع فقط).
 *  $vals = [YYYYMM => قيمة] (الشهر الغائب = فارغ يرث). يُرجع ['changed' => [أشهر], 'res' => نتيجة transportResyncMonths]. */
function transportRatesSave(PDO $db, string $sy, array $vals, int $schoolId = 0): array {
    $yms = schoolYearYms($sy); if (!$yms) return ['changed' => [], 'res' => ['changed' => 0, 'paid' => 0, 'locked' => 0, 'people' => 0]];
    $key = 'transport_daily_lbp' . ($schoolId > 0 ? ':S' . $schoolId : '');
    $before = []; foreach ($yms as $ym) $before[$ym] = transportDailyLawForMonth($ym % 100, intdiv($ym, 100), false, $schoolId);
    $from = sprintf('%04d-10-01', intdiv($yms[0], 100)); $to = sprintf('%04d-09-30', intdiv($yms[11], 100));
    $old = $db->prepare("SELECT effective_from, value FROM rate_history WHERE param_key = ? AND effective_from BETWEEN ? AND ? ORDER BY effective_from"); $old->execute([$key, $from, $to]);
    $oldRows = $old->fetchAll(PDO::FETCH_ASSOC);
    $db->prepare("DELETE FROM rate_history WHERE param_key = ? AND effective_from BETWEEN ? AND ?")->execute([$key, $from, $to]);
    $ins = $db->prepare("INSERT INTO rate_history (param_key, value, effective_from, effective_to, notes) VALUES (?, ?, ?, NULL, ?)");
    foreach ($yms as $ym) if (isset($vals[$ym]) && (float)$vals[$ym] > 0) $ins->execute([$key, round((float)$vals[$ym]), sprintf('%04d-%02d-01', intdiv($ym, 100), $ym % 100), 'النقل اليومي — ' . $sy . ($schoolId > 0 ? ' — مدرسة ' . $schoolId : ' — كل المدارس')]);
    transportDailyLawForMonth(0, 0, true); transportLawValues(true);
    $changed = []; foreach ($yms as $ym) if (abs(transportDailyLawForMonth($ym % 100, intdiv($ym, 100), false, $schoolId) - $before[$ym]) > 0.001) $changed[] = $ym;
    $res = transportResyncMonths($db, $changed, $schoolId);
    if (function_exists('logAudit')) logAudit('transport_daily_rates', 'rate_history', $schoolId, $oldRows, ['sy' => $sy, 'school' => $schoolId, 'values' => $vals, 'months_changed' => $changed, 'resync' => $res]);
    return ['changed' => $changed, 'res' => $res];
}
/** 🚌🔁 بعد تغيير قيمة النقل اليومي لشهر/أشهر: يُعاد نقل الأشهر **غير المدفوعة** فقط، جراحياً — النقل والمستحق ومرآة دولاره بالفرق،
 *  بلا إعادة حساب (الأساس/المحسومات/الصافي لا تُمسّ؛ النقل خارج الصافي). الشهر المدفوع والسنة المقفولة لا يُمسّان ويُعدّان.
 *  $yms = [YYYYMM…] الأشهر المعنيّة. يُرجع ['changed','paid','locked','people']. */
function transportResyncMonths(PDO $db, array $yms, int $schoolId = 0): array {
    $out = ['changed' => 0, 'paid' => 0, 'locked' => 0, 'people' => 0];
    $yms = array_values(array_unique(array_map('intval', $yms)));
    if (!$yms) return $out;
    @set_time_limit(900); @ignore_user_abort(true);   // 🧷 لو سكّر الصفحة بالنصّ: الشغل يكمل لآخره (لا نصف أشهر معدَّلة ونصف لا)
    require_once __DIR__ . '/payroll_calculator.php';
    transportDailyLawForMonth(0, 0, true); transportLawValues(true);
    $in = implode(',', $yms);
    $rows = $db->query("SELECT ms.id, ms.employee_id, ms.month, ms.year, ms.school_year, ms.transport_lbp, ms.base_plus_echelon_lbp, COALESCE(ms.is_paid,0) paid, e.school_id
                        FROM monthly_salaries ms JOIN employees e ON e.id = ms.employee_id AND e.is_deleted = 0
                        WHERE (ms.year * 100 + ms.month) IN ($in) AND COALESCE(ms.is_indemnity_month,0) = 0 AND ms.transport_lbp > 0" . ($schoolId > 0 ? ' AND e.school_id = ' . (int)$schoolId : '') . "
                          AND (COALESCE(e.transport_daily_amount,0) > 0 OR EXISTS (SELECT 1 FROM employee_bonuses b WHERE b.employee_id = ms.employee_id AND b.school_year = ms.school_year
                               AND b.is_active = 1 AND b.amount > 0 AND b.bonus_type = 'transport_daily'))")->fetchAll(PDO::FETCH_ASSOC);
    $up = $db->prepare("UPDATE monthly_salaries SET transport_lbp = :t, transport_complement_lbp = :t2, total_due_lbp = total_due_lbp + :d,
                          total_due_usd = CASE WHEN exchange_rate > 0 THEN ROUND(total_due_lbp / exchange_rate, 2) ELSE total_due_usd END WHERE id = :id");
    // (1) الحساب أوّلاً بلا أي كتابة (المحرّك هو المصدر الواحد) · (2) ثمّ كل التعديلات بمعاملة واحدة: كلّها أو لا شيء
    $ppl = []; $todo = [];
    foreach ($rows as $r) {
        try { [, , $tc] = (new PayrollCalculator((int)$r['employee_id'], (int)$r['month'], (int)$r['year']))->bonusComponents((float)$r['base_plus_echelon_lbp']); } catch (Throwable $e) { continue; }
        $tc = (int)round((float)$tc); $old = (int)round((float)$r['transport_lbp']);
        if ($tc === $old) continue;
        if ((int)$r['paid'] === 1) { $out['paid']++; continue; }
        if (function_exists('isSchoolYearLocked') && isSchoolYearLocked((int)$r['school_id'], (string)$r['school_year'])) { $out['locked']++; continue; }
        $todo[] = ['t' => $tc, 't2' => $tc, 'd' => $tc - $old, 'id' => (int)$r['id']]; $ppl[(int)$r['employee_id']] = 1;
    }
    if ($todo) {
        $own = !$db->inTransaction(); if ($own) $db->beginTransaction();
        try { foreach ($todo as $t) $up->execute($t); if ($own) $db->commit(); }
        catch (Throwable $e) { if ($own && $db->inTransaction()) $db->rollBack(); throw $e; }
    }
    $out['changed'] = count($todo); $out['people'] = count($ppl);
    return $out;
}

/** 🩹 شفاء ذاتي مرّة واحدة (2026-11-14 «طبّق البرنامج بالقانون على كل المدارس» — القانون: 450,000 باليوم × أيام حضور الأستاذ):
 *  كل نقل مكتوب «ثابت بالشهر» بسنة 2026-2027 (كما استُورد من برنامجه القديم) يتحوّل إلى سطر «يومي» 450,000 وأيام الحضور بملفه
 *  (9,000,000 = 5 أيام · 7,200,000 = 4 · 5,400,000 = 3 · 3,600,000 = 2 — على 4 أسابيع). **المبلغ لا يتغيّر ولا ليرة**:
 *  بعد التحويل يُحسب نقل كل شهر مخزّن بالمحرّك ويُقارَن بالمخزّن — أي فرق ⇒ يُلغى تحويل ذلك الشخص (معاملة) ويبقى كما كان.
 *  لا إعادة حساب ولا لمس لأي راتب مخزّن. من مبلغه لا يركب على 450,000 × أيام، أو عنده أكثر من سطر/دولار ⇒ يبقى كما هو ويُذكر.
 *  نسخة احتياطية: _bk_bonuses_trlaw_1114 (السطور) و_bk_emp_trlaw_1114 (أيام النقل بالملف). */
function healTransportDailyLaw20261114() {
    if (function_exists('isViewer') && isViewer()) return;
    try {
        if (getSetting('heal_transport_daily_law_20261114', '') !== '') return;
        $db = getDB(); $sy = '2026-2027'; $daily = transportLawDailyLbp();
        @set_time_limit(900);
        require_once __DIR__ . '/payroll_calculator.php';
        $rows = $db->prepare("SELECT b.id, b.employee_id, b.amount, b.currency, b.value_type, e.days_per_week, e.transport_days_per_week, e.transport_weeks, e.transport_daily_amount,
                                     (SELECT COUNT(*) FROM employee_bonuses x WHERE x.employee_id = b.employee_id AND x.school_year = b.school_year AND x.is_active = 1 AND x.amount > 0 AND x.bonus_type = 'transport_complement') n_fixed,
                                     (SELECT COUNT(*) FROM employee_bonuses x WHERE x.employee_id = b.employee_id AND x.school_year = b.school_year AND x.is_active = 1 AND x.amount > 0 AND x.bonus_type = 'transport_daily') n_daily
                              FROM employee_bonuses b JOIN employees e ON e.id = b.employee_id AND e.is_deleted = 0
                              WHERE b.school_year = ? AND b.is_active = 1 AND b.amount > 0 AND b.bonus_type = 'transport_complement' ORDER BY b.employee_id, b.id");
        $rows->execute([$sy]); $rows = $rows->fetchAll(PDO::FETCH_ASSOC);
        if (!$rows) { setSetting('heal_transport_daily_law_20261114', 'done: 0 @' . date('Y-m-d H:i')); return; }
        $db->exec("CREATE TABLE IF NOT EXISTS _bk_bonuses_trlaw_1114 LIKE employee_bonuses");
        $db->exec("CREATE TABLE IF NOT EXISTS _bk_emp_trlaw_1114 (id INT PRIMARY KEY, transport_days_per_week DECIMAL(6,2) NULL, saved_at DATETIME NULL)");
        $bkB = $db->prepare("INSERT IGNORE INTO _bk_bonuses_trlaw_1114 SELECT * FROM employee_bonuses WHERE id = ?");
        $bkE = $db->prepare("INSERT IGNORE INTO _bk_emp_trlaw_1114 (id, transport_days_per_week, saved_at) SELECT id, transport_days_per_week, NOW() FROM employees WHERE id = ?");
        $setDays = $db->prepare("UPDATE employees SET transport_days_per_week = ? WHERE id = ?");
        $toDaily = $db->prepare("UPDATE employee_bonuses SET bonus_type = 'transport_daily', amount = ? WHERE id = ? AND bonus_type = 'transport_complement'");
        $msSt = $db->prepare("SELECT month, year, transport_lbp, base_plus_echelon_lbp FROM monthly_salaries WHERE employee_id = ? AND school_year = ? AND COALESCE(is_indemnity_month,0) = 0");
        $backDays = $db->prepare("UPDATE employees SET transport_days_per_week = ? WHERE id = ?");
        $backLine = $db->prepare("UPDATE employee_bonuses SET bonus_type = 'transport_complement', amount = ? WHERE id = ?");
        // 🧨 أوّل تشغيل للمحرّك قد يركّب أعمدة (DDL = commit ضمني) ⇒ يُسخَّن قبل أي معاملة، والتراجع اليدوي جاهز إن انقطعت المعاملة
        try { (new PayrollCalculator((int)$rows[0]['employee_id'], 10, 2026))->bonusComponents(0); } catch (Throwable $e) {}
        $done = 0; $kept = [];
        foreach ($rows as $r) {
            $eid = (int)$r['employee_id']; $amt = (float)$r['amount'];
            $weeks = (float)$r['transport_weeks'] > 0 ? (float)$r['transport_weeks'] : 4.0;
            $k = $amt / ($daily * $weeks);
            if ((int)$r['n_fixed'] !== 1 || (int)$r['n_daily'] !== 0 || (float)$r['transport_daily_amount'] > 0 || (string)$r['currency'] !== 'LBP' || (string)$r['value_type'] !== 'amount'
                || abs($k - round($k)) > 0.0001 || $k < 1 || $k > 7) { $kept[] = "#$eid:" . (int)$amt; continue; }
            $k = (int)round($k);
            $eff = (float)$r['transport_days_per_week'] > 0 ? (float)$r['transport_days_per_week'] : (float)$r['days_per_week'];
            $bkB->execute([(int)$r['id']]); $bkE->execute([$eid]);
            $db->beginTransaction();
            try {
                if (abs($eff - $k) > 0.0001) $setDays->execute([$k, $eid]);
                $toDaily->execute([$daily, (int)$r['id']]);
                $msSt->execute([$eid, $sy]); $same = true;
                foreach ($msSt->fetchAll(PDO::FETCH_ASSOC) as $m) {
                    [, , $tc] = (new PayrollCalculator($eid, (int)$m['month'], (int)$m['year']))->bonusComponents((float)$m['base_plus_echelon_lbp']);
                    if ((int)round((float)$tc) !== (int)round((float)$m['transport_lbp'])) { $same = false; break; }
                }
                if ($same) { if ($db->inTransaction()) $db->commit(); $done++; }
                else {
                    if ($db->inTransaction()) $db->rollBack();
                    else { $backLine->execute([$amt, (int)$r['id']]); $backDays->execute([$r['transport_days_per_week'], $eid]); }
                    $kept[] = "#$eid:" . (int)$amt . '≠';
                }
            } catch (Throwable $e) {
                if ($db->inTransaction()) $db->rollBack();
                else { try { $backLine->execute([$amt, (int)$r['id']]); $backDays->execute([$r['transport_days_per_week'], $eid]); } catch (Throwable $e2) {} }
                $kept[] = "#$eid:!";
            }
        }
        if (function_exists('logAudit')) logAudit('heal_transport_daily_law', 'employee_bonuses', 0, null, ['sy' => $sy, 'daily' => $daily, 'converted' => $done, 'kept' => $kept]);
        setSetting('heal_transport_daily_law_20261114', 'done: ' . $done . ' kept=' . count($kept) . ' @' . date('Y-m-d H:i') . ($kept ? ' | ' . implode(' ', array_slice($kept, 0, 60)) : ''));
    } catch (Throwable $e) { /* لا تكسر الصفحة — يُعاد عند الفتح التالي */ }
}

/** 🩹 شفاء ذاتي مرّة واحدة (2026-11-14 «إذا عندها 4 أيام يعني إنت لازم تطبّق القانون صحّ»): تحويل الثابت إلى يومي حفظ المبلغ كما هو
 *  بوضع «أيام النقل» بالملف لمن مبلغه لا يطابق أيام دوامه (ريتا طنوس: 4 أيام بالملف ونقلها 9,000,000 = 5 أيام). القانون: 450,000 × أيام
 *  الدوام المكتوبة بالملف ⇒ تُرجَع «أيام النقل» إلى ما كانت (فتتبع أيام الدوام) وتُعاد أشهر 2026-2027. من له شهر مدفوع بالسنة لا يُمسّ ويُذكر.
 *  ينتظر انتهاء شفاء التحويل. نسخة احتياطية للأشهر بـ_bk_ms_trdays_1114. */
function healTransportDaysFollowFile20261114() {
    if (function_exists('isViewer') && isViewer()) return;
    try {
        if (getSetting('heal_transport_days_file_20261114', '') !== '') return;
        if (strpos((string)getSetting('heal_transport_daily_law_20261114', ''), 'done') !== 0) return;   // بعد التحويل فقط
        $db = getDB(); $sy = '2026-2027';
        try { $rows = $db->query("SELECT k.id, k.transport_days_per_week old_days, e.transport_days_per_week cur_days, e.days_per_week,
                                         TRIM(CONCAT_WS(' ', e.first_name_ar, e.father_name_ar, e.last_name_ar)) emp_name
                                  FROM _bk_emp_trlaw_1114 k JOIN employees e ON e.id = k.id AND e.is_deleted = 0
                                  WHERE NOT (k.transport_days_per_week <=> e.transport_days_per_week)")->fetchAll(PDO::FETCH_ASSOC); }
        catch (Throwable $e) { $rows = []; }                                                              // لا جدول = لم يتحوّل أحد
        if (!$rows) { setSetting('heal_transport_days_file_20261114', 'done: 0 @' . date('Y-m-d H:i')); return; }
        @set_time_limit(600);
        require_once __DIR__ . '/payroll_calculator.php';
        $db->exec("CREATE TABLE IF NOT EXISTS _bk_ms_trdays_1114 LIKE monthly_salaries");
        $bkM = $db->prepare("INSERT IGNORE INTO _bk_ms_trdays_1114 SELECT * FROM monthly_salaries WHERE employee_id = ? AND school_year = ?");
        $paid = $db->prepare("SELECT COUNT(*) FROM monthly_salaries WHERE employee_id = ? AND school_year = ? AND COALESCE(is_paid,0) = 1");
        $set = $db->prepare("UPDATE employees SET transport_days_per_week = ? WHERE id = ?");
        $n = 0; $who = []; $skippedPaid = [];
        foreach ($rows as $r) {
            $eid = (int)$r['id'];
            $paid->execute([$eid, $sy]);
            if ((int)$paid->fetchColumn() > 0) { $skippedPaid[] = "#$eid"; continue; }
            $bkM->execute([$eid, $sy]);
            $set->execute([$r['old_days'], $eid]);
            recalcEmployeeYear($eid, $sy);
            $n++; $who[] = (string)$r['emp_name'] . " #$eid (" . (float)$r['cur_days'] . ' ⇒ ' . ((float)$r['old_days'] > 0 ? (float)$r['old_days'] : (float)$r['days_per_week']) . ' أيام)';
            try {
                require_once __DIR__ . '/compliance.php';
                complianceLogAuto($db, 'transport_days_law', $eid, $sy, (string)$r['emp_name'],
                    'تعويض النقل لا يطابق أيام الدوام بالملف (' . (float)$r['days_per_week'] . ' أيام)', 'النقل = 450,000 × أيام الدوام بالملف (القانون) وإعادة حساب السنة', 'أُعيد حساب أشهر ' . $sy);
            } catch (Throwable $e) {}
        }
        if (function_exists('logAudit')) logAudit('heal_transport_days_file', 'employees', 0, null, ['n' => $n, 'who' => $who, 'skipped_paid' => $skippedPaid]);
        setSetting('heal_transport_days_file_20261114', 'done: ' . $n . ($skippedPaid ? ' skipped_paid=' . implode(',', $skippedPaid) : '') . ' @' . date('Y-m-d H:i'));
    } catch (Throwable $e) { /* لا تكسر الصفحة — يُعاد عند الفتح التالي */ }
}

/** 🩹 شفاء ذاتي مرّة واحدة (2026-11-14، تكملة «طبّق البرنامج بالقانون على كل المدارس» + جدول النقل الشهري): من نقله بسنة 2026-2027 **رقم
 *  مخزّن منقول** من السنة الماضية بلا أي سطر نقل بملفه (46 شخصاً أغلبهم موظفون — فتح السنة نسخ أشهرهم شهراً مقابل شهر) لا يطاله
 *  جدول «النقل اليومي لكل شهر». يُكتب له سطر يومي 450,000 وأيام النقل = مبلغه ÷ 450,000 ÷ الأسابيع — **والمبلغ لا يتغيّر ولا ليرة**:
 *  يُحسب نقل كل أشهره المخزّنة بالمحرّك ويُقارَن بالمخزّن؛ أي فرق ⇒ يُلغى تحويله ويبقى كما كان ويُذكر. لا إعادة حساب ولا لمس لأي راتب.
 *  نسخة احتياطية: _bk_emp_trcarried_1114 (أيام النقل قبل) — السطور المضافة تُعرف من الجدول نفسه. */
function healTransportCarriedToDaily20261114() {
    if (function_exists('isViewer') && isViewer()) return;
    try {
        if (getSetting('heal_transport_carried_20261114', '') !== '') return;
        if (strpos((string)getSetting('heal_transport_daily_law_20261114', ''), 'done') !== 0) return;   // بعد تحويل الثابت
        $db = getDB(); $sy = '2026-2027'; $daily = transportLawDailyLbp();
        @set_time_limit(900); @ignore_user_abort(true);
        require_once __DIR__ . '/payroll_calculator.php';
        $rows = $db->prepare("SELECT ms.employee_id, e.days_per_week, e.transport_days_per_week, e.transport_weeks,
                                     COUNT(DISTINCT CASE WHEN ms.transport_lbp > 0 THEN ROUND(ms.transport_lbp) END) n_amounts, MAX(ms.transport_lbp) amt
                              FROM monthly_salaries ms JOIN employees e ON e.id = ms.employee_id AND e.is_deleted = 0
                              WHERE ms.school_year = ? AND COALESCE(ms.is_indemnity_month,0) = 0 AND COALESCE(e.transport_daily_amount,0) = 0
                                AND NOT EXISTS (SELECT 1 FROM employee_bonuses b WHERE b.employee_id = ms.employee_id AND b.school_year = ms.school_year
                                                AND b.is_active = 1 AND b.amount > 0 AND b.bonus_type IN ('transport_daily','transport_complement'))
                              GROUP BY ms.employee_id HAVING amt > 0");
        $rows->execute([$sy]); $rows = $rows->fetchAll(PDO::FETCH_ASSOC);
        if (!$rows) { setSetting('heal_transport_carried_20261114', 'done: 0 @' . date('Y-m-d H:i')); return; }
        $db->exec("CREATE TABLE IF NOT EXISTS _bk_emp_trcarried_1114 (id INT PRIMARY KEY, transport_days_per_week DECIMAL(6,2) NULL, bonus_id INT NULL, saved_at DATETIME NULL)");
        $bkE = $db->prepare("INSERT IGNORE INTO _bk_emp_trcarried_1114 (id, transport_days_per_week, saved_at) SELECT id, transport_days_per_week, NOW() FROM employees WHERE id = ?");
        $bkL = $db->prepare("UPDATE _bk_emp_trcarried_1114 SET bonus_id = ? WHERE id = ?");
        $setDays = $db->prepare("UPDATE employees SET transport_days_per_week = ? WHERE id = ?");
        $ins = $db->prepare("INSERT INTO employee_bonuses (employee_id, bonus_type, period_number, school_year, amount, value_type, currency, start_month, end_month, is_active) VALUES (?, 'transport_daily', 1, ?, ?, 'amount', 'LBP', NULL, NULL, 1)");
        $delLine = $db->prepare("DELETE FROM employee_bonuses WHERE id = ?");
        $msSt = $db->prepare("SELECT month, year, transport_lbp, base_plus_echelon_lbp FROM monthly_salaries WHERE employee_id = ? AND school_year = ? AND COALESCE(is_indemnity_month,0) = 0");
        try { (new PayrollCalculator((int)$rows[0]['employee_id'], 10, 2026))->bonusComponents(0); } catch (Throwable $e) {}   // 🧨 تسخين المحرّك (DDL) قبل أي كتابة
        $done = 0; $kept = [];
        foreach ($rows as $r) {
            $eid = (int)$r['employee_id']; $amt = (float)$r['amt'];
            $weeks = (float)$r['transport_weeks'] > 0 ? (float)$r['transport_weeks'] : 4.0;
            $k = $amt / ($daily * $weeks);
            if ((int)$r['n_amounts'] !== 1 || abs($k - round($k)) > 0.0001 || $k < 1 || $k > 7) { $kept[] = "#$eid:" . (int)$amt; continue; }
            $k = (int)round($k);
            $eff = (float)$r['transport_days_per_week'] > 0 ? (float)$r['transport_days_per_week'] : (float)$r['days_per_week'];
            $bkE->execute([$eid]);
            $ins->execute([$eid, $sy, $daily]); $lineId = (int)$db->lastInsertId(); $bkL->execute([$lineId, $eid]);
            if (abs($eff - $k) > 0.0001) $setDays->execute([$k, $eid]);
            $same = true;
            try {
                $msSt->execute([$eid, $sy]);
                foreach ($msSt->fetchAll(PDO::FETCH_ASSOC) as $m) {
                    [, , $tc] = (new PayrollCalculator($eid, (int)$m['month'], (int)$m['year']))->bonusComponents((float)$m['base_plus_echelon_lbp']);
                    if ((int)round((float)$tc) !== (int)round((float)$m['transport_lbp'])) { $same = false; break; }
                }
            } catch (Throwable $e) { $same = false; }
            if ($same) { $done++; continue; }
            $delLine->execute([$lineId]); $setDays->execute([$r['transport_days_per_week'], $eid]); $bkL->execute([null, $eid]);   // تراجع: يبقى كما كان
            $kept[] = "#$eid:" . (int)$amt . '≠';
        }
        if (function_exists('logAudit')) logAudit('heal_transport_carried', 'employee_bonuses', 0, null, ['sy' => $sy, 'converted' => $done, 'kept' => $kept]);
        setSetting('heal_transport_carried_20261114', 'done: ' . $done . ' kept=' . count($kept) . ' @' . date('Y-m-d H:i') . ($kept ? ' | ' . implode(' ', array_slice($kept, 0, 60)) : ''));
    } catch (Throwable $e) { /* لا تكسر الصفحة — يُعاد عند الفتح التالي */ }
}

/* =====================================================================================================================
 * 📅➕ (2026-11-14 «وعملي كمان نفس الشي للإضافي… نسبة أو مقطوعة والعملتين وكمان على مين بيطبّق ملاك أو متعاقد أو موظف»)
 * قاعدة الأجر الإضافي للمدرسة: لكل مدرسة + سنة + فئة ⇒ قيمة لكل شهر (نسبة ٪ من الأساس، أو مبلغ مقطوع بالليرة أو بالدولار).
 * الجدول school_bonus_rules يحفظ القاعدة؛ التطبيق = سطور «الأجر الإضافي» بملف كل أستاذ **يتبع القاعدة** (نفس آلية السطور والمحرّك،
 * لا مسار حسابي جديد). مَن بملفه قيمة خاصّة (سطوره غير ما تعطيه القاعدة) لا يُمسّ إلا إذا طلب «حتى الخاصّين»، ومَن بلا إضافي لا يأخذه
 * إلا إذا طلب «ومَن ليس عنده». الشهر المدفوع يبقى كما هو بالحرف (يُعاد كما كان بعد إعادة الحساب).
 * ===================================================================================================================== */
function schoolRuleEnsureTable(PDO $db): void {
    static $done = false; if ($done) return; $done = true;
    if (msaHasTable($db, 'school_bonus_rules')) return;   // ⚡ (2026-11-30) CREATE … IF NOT EXISTS يكلّف ~45ms حتى والجدول موجود
    try { $db->exec("CREATE TABLE IF NOT EXISTS school_bonus_rules (
        id INT AUTO_INCREMENT PRIMARY KEY, school_id INT NOT NULL, school_year VARCHAR(9) NOT NULL, employee_type VARCHAR(40) NOT NULL,
        bonus_type VARCHAR(40) NOT NULL DEFAULT 'prime_fixe', ym INT NOT NULL, value_type VARCHAR(10) NOT NULL DEFAULT 'percent',
        amount DECIMAL(18,4) NOT NULL DEFAULT 0, currency VARCHAR(3) NOT NULL DEFAULT 'LBP', updated_at DATETIME NULL,
        UNIQUE KEY uq_rule (school_id, school_year, employee_type, bonus_type, ym)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"); } catch (Throwable $e) {}
}
/** أشهر السنة الدراسية بالترتيب ⇒ [YYYYMM…] (ت1 ← أيلول) */
function schoolYearYms(string $sy): array {
    if (!preg_match('/^(\d{4})-(\d{4})$/', $sy, $m)) return [];
    $o = []; foreach ([10, 11, 12, 1, 2, 3, 4, 5, 6, 7, 8, 9] as $mm) $o[] = ($mm >= 10 ? (int)$m[1] : (int)$m[2]) * 100 + $mm;
    return $o;
}
/** ⚡ (2026-11-14 «ما لازم يكون في بطء، بدّي كل شي سريع بلمح البصر») تحميل جماعي لصفحة المدارس: القواعد المحفوظة + أعضاء كل فئة + سطور الإضافي
 *  لكل المدارس بثلاثة استعلامات بدل استعلام لكل موظف/فئة/مدرسة. للعرض فقط (GET) — schoolRuleApply يمسحه قبل أي كتابة. */
function schoolRulePreload(PDO $db, string $sy, string $bt = 'prime_fixe'): void {
    schoolRuleEnsureTable($db);
    $c = ['sy' => $sy, 'bt' => $bt, 'rules' => [], 'members' => [], 'lines' => []];
    $q = $db->prepare("SELECT school_id, employee_type, ym, value_type vt, amount, currency cur FROM school_bonus_rules WHERE school_year = ? AND bonus_type = ?"); $q->execute([$sy, $bt]);
    foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $r) { $k = (int)$r['school_id'] . '|' . $r['employee_type']; if (!isset($c['rules'][$k])) $c['rules'][$k] = []; if ((float)$r['amount'] > 0) $c['rules'][$k][(int)$r['ym']] = ['vt' => (string)$r['vt'], 'amount' => (float)$r['amount'], 'cur' => (string)$r['cur']]; }
    [$yf, $yp] = yearEmploymentFilter($sy);
    $q = $db->prepare("SELECT id, school_id, employee_type FROM employees WHERE is_deleted = 0" . $yf); $q->execute($yp);
    foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $r) $c['members'][(int)$r['school_id'] . '|' . $r['employee_type']][] = (int)$r['id'];
    $q = $db->prepare("SELECT employee_id, value_type vt, amount, currency cur, start_month `from`, end_month `to` FROM employee_bonuses WHERE school_year = ? AND bonus_type = ? AND is_active = 1 AND amount > 0"); $q->execute([$sy, $bt]);
    foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $r) { $e = (int)$r['employee_id']; unset($r['employee_id']); $c['lines'][$e][] = $r; }
    $GLOBALS['__school_rule_preload'] = $c;
}
function schoolRulePre(string $sy, string $bt): ?array { $c = $GLOBALS['__school_rule_preload'] ?? null; return ($c && $c['sy'] === $sy && $c['bt'] === $bt) ? $c : null; }
/** القاعدة المحفوظة ⇒ [ym => ['vt','amount','cur']] (فقط الأشهر التي لها قيمة > 0) · null = لا قاعدة محفوظة بعد */
function schoolRuleGet(PDO $db, int $sid, string $sy, string $type, string $bt = 'prime_fixe'): ?array {
    if ($pc = schoolRulePre($sy, $bt)) return $pc['rules'][$sid . '|' . $type] ?? null;
    schoolRuleEnsureTable($db);
    $q = $db->prepare("SELECT ym, value_type vt, amount, currency cur FROM school_bonus_rules WHERE school_id = ? AND school_year = ? AND employee_type = ? AND bonus_type = ?");
    $q->execute([$sid, $sy, $type, $bt]); $rows = $q->fetchAll(PDO::FETCH_ASSOC);
    if (!$rows) return null;
    $o = []; foreach ($rows as $r) if ((float)$r['amount'] > 0) $o[(int)$r['ym']] = ['vt' => (string)$r['vt'], 'amount' => (float)$r['amount'], 'cur' => (string)$r['cur']];
    return $o;
}
/** القاعدة ⇒ سطور ملف (فترات متتالية بنفس القيمة): [['vt','amount','cur','from','to']] — كل السنة بقيمة واحدة = سطر واحد 10 ← 9 */
function schoolRuleLines(array $rule, string $sy): array {
    $lines = []; $cur = null;
    foreach (schoolYearYms($sy) as $ym) {
        $v = $rule[$ym] ?? null; $mm = $ym % 100;
        $key = $v ? ($v['vt'] . '|' . round((float)$v['amount'], 4) . '|' . ($v['vt'] === 'percent' ? 'LBP' : $v['cur'])) : null;
        if ($key !== null && $cur !== null && $cur['key'] === $key) { $cur['to'] = $mm; continue; }
        if ($cur !== null) $lines[] = $cur;
        $cur = $key === null ? null : ['key' => $key, 'vt' => $v['vt'], 'amount' => round((float)$v['amount'], 4), 'cur' => ($v['vt'] === 'percent' ? 'LBP' : $v['cur']), 'from' => $mm, 'to' => $mm];
    }
    if ($cur !== null) $lines[] = $cur;
    return array_map(function ($l) { unset($l['key']); return $l; }, $lines);
}
/** توقيع سطور (للمقارنة): سطر «كل السنة» (بلا نافذة أو 10←9) = نفسه */
function schoolRuleSig(array $lines): string {
    $s = [];
    foreach ($lines as $l) {
        $f = $l['from'] ?? null; $t = $l['to'] ?? null;
        if ($f === null || $t === null || ((int)$f === 10 && (int)$t === 9)) { $f = 10; $t = 9; }
        $s[] = $l['vt'] . '|' . rtrim(rtrim(number_format((float)$l['amount'], 4, '.', ''), '0'), '.') . '|' . ($l['vt'] === 'percent' ? 'LBP' : $l['cur']) . '|' . (int)$f . '-' . (int)$t;
    }
    sort($s); return implode(';', $s);
}
/** سطور الأجر الإضافي الفاعلة بملف موظف لسنة ⇒ بنفس شكل schoolRuleLines */
function schoolRuleEmpLines(PDO $db, int $empId, string $sy, string $bt = 'prime_fixe'): array {
    if ($pc = schoolRulePre($sy, $bt)) return $pc['lines'][$empId] ?? [];
    $q = $db->prepare("SELECT value_type vt, amount, currency cur, start_month `from`, end_month `to` FROM employee_bonuses WHERE employee_id = ? AND school_year = ? AND bonus_type = ? AND is_active = 1 AND amount > 0");
    $q->execute([$empId, $sy, $bt]); return $q->fetchAll(PDO::FETCH_ASSOC);
}
/** القيمة السائدة اليوم عند فئة (سطر واحد «كل السنة») — نقطة البداية حين لا قاعدة محفوظة: ['vt','amount','cur','n'] أو null */
function schoolRuleDominant(PDO $db, int $sid, string $sy, string $type, string $bt = 'prime_fixe'): ?array {
    if ($pc = schoolRulePre($sy, $bt)) {   // ⚡ نفس القاعدة من الذاكرة: سطر واحد «كل السنة» لكل عضو ⇒ الأكثر عدداً ثمّ الأكبر مبلغاً
        $g = [];
        foreach (($pc['members'][$sid . '|' . $type] ?? []) as $id) {
            $ls = $pc['lines'][$id] ?? []; if (count($ls) !== 1) continue; $l = $ls[0];
            if (!($l['from'] === null || ((int)$l['from'] === 10 && (int)$l['to'] === 9))) continue;
            $k = $l['vt'] . '|' . $l['amount'] . '|' . $l['cur']; if (!isset($g[$k])) $g[$k] = ['vt' => (string)$l['vt'], 'amount' => (float)$l['amount'], 'cur' => (string)$l['cur'], 'n' => 0]; $g[$k]['n']++;
        }
        if (!$g) return null;
        usort($g, fn($a, $b) => [$b['n'], $b['amount']] <=> [$a['n'], $a['amount']]); return $g[0];
    }
    [$yf, $yp] = yearEmploymentFilter($sy, 'e.');
    $q = $db->prepare("SELECT b.value_type vt, b.amount, b.currency cur, COUNT(DISTINCT b.employee_id) n
                       FROM employee_bonuses b JOIN employees e ON e.id = b.employee_id AND e.is_deleted = 0 AND e.school_id = ? AND e.employee_type = ?" . $yf . "
                       WHERE b.school_year = ? AND b.bonus_type = ? AND b.is_active = 1 AND b.amount > 0 AND (b.start_month IS NULL OR (b.start_month = 10 AND b.end_month = 9))
                         AND (SELECT COUNT(*) FROM employee_bonuses x WHERE x.employee_id = b.employee_id AND x.school_year = b.school_year AND x.bonus_type = b.bonus_type AND x.is_active = 1 AND x.amount > 0) = 1
                       GROUP BY b.value_type, b.amount, b.currency ORDER BY n DESC, b.amount DESC LIMIT 1");
    $q->execute(array_merge([$sid, $type], $yp, [$sy, $bt]));
    $r = $q->fetch(PDO::FETCH_ASSOC);
    return $r ? ['vt' => (string)$r['vt'], 'amount' => (float)$r['amount'], 'cur' => (string)$r['cur'], 'n' => (int)$r['n']] : null;
}
/** القاعدة المعروضة: المحفوظة، وإلا السائدة على كل الأشهر (غير محفوظة بعد) ⇒ ['rule' => [ym=>…], 'saved' => bool] */
function schoolRuleCurrent(PDO $db, int $sid, string $sy, string $type, string $bt = 'prime_fixe'): array {
    $r = schoolRuleGet($db, $sid, $sy, $type, $bt);
    if ($r !== null) return ['rule' => $r, 'saved' => true];
    $d = schoolRuleDominant($db, $sid, $sy, $type, $bt); $rule = [];
    if ($d) foreach (schoolYearYms($sy) as $ym) $rule[$ym] = ['vt' => $d['vt'], 'amount' => $d['amount'], 'cur' => $d['cur']];
    return ['rule' => $rule, 'saved' => false];
}
/** أعضاء الفئة بالسنة مقسومون: يتبع القاعدة / قيمة خاصّة بملفه / بلا إضافي ⇒ ['follow' => [id…], 'custom' => [id…], 'none' => [id…]] */
function schoolRuleMembers(PDO $db, int $sid, string $sy, string $type, array $rule, string $bt = 'prime_fixe'): array {
    if ($pc = schoolRulePre($sy, $bt)) $ids_ = $pc['members'][$sid . '|' . $type] ?? [];
    else { [$yf, $yp] = yearEmploymentFilter($sy);
           $q = $db->prepare("SELECT id FROM employees WHERE is_deleted = 0 AND school_id = ? AND employee_type = ?" . $yf);
           $q->execute(array_merge([$sid, $type], $yp)); $ids_ = $q->fetchAll(PDO::FETCH_COLUMN); }
    $sig = schoolRuleSig(schoolRuleLines($rule, $sy)); $o = ['follow' => [], 'custom' => [], 'none' => []];
    foreach ($ids_ as $id) {
        $el = schoolRuleEmpLines($db, (int)$id, $sy, $bt);
        if (!$el) $o['none'][] = (int)$id; elseif ($sig !== '' && schoolRuleSig($el) === $sig) $o['follow'][] = (int)$id; else $o['custom'][] = (int)$id;
    }
    return $o;
}
/**
 * حفظ القاعدة الجديدة وتطبيقها. $new = [ym => ['vt','amount','cur']] · $withCustom/$withNone = «حتى الخاصّين» / «ومَن ليس عنده إضافي».
 * الأعضاء يُحدَّدون على القاعدة **السابقة** (المحفوظة أو السائدة). لكل عضو مطبَّق: سطور الإضافي بسنته تُبدَّل بسطور القاعدة ثم تُعاد سنته؛
 * أشهره المدفوعة تُرجَع كما كانت بالحرف. بلا تغيير بالقاعدة ولا بالنطاق ⇒ لا يُمسّ أحد. يُرجع ['applied','recalc','paid_kept','custom','none','changed'].
 */
function schoolRuleApply(PDO $db, int $sid, string $sy, string $type, array $new, bool $withCustom = false, bool $withNone = false, string $bt = 'prime_fixe'): array {
    unset($GLOBALS['__school_rule_preload']);   // ⚡ الكتابة تقرأ القاعدة مباشرةً لا من ذاكرة العرض
    schoolRuleEnsureTable($db);
    require_once __DIR__ . '/payroll_calculator.php';
    @set_time_limit(900); @ignore_user_abort(true);
    $prev = schoolRuleCurrent($db, $sid, $sy, $type, $bt);
    $mem = schoolRuleMembers($db, $sid, $sy, $type, $prev['rule'], $bt);
    foreach ($new as $ym => $v) if ((float)($v['amount'] ?? 0) <= 0) unset($new[$ym]);
    $newLines = schoolRuleLines($new, $sy); $newSig = schoolRuleSig($newLines);
    $changed = $newSig !== schoolRuleSig(schoolRuleLines($prev['rule'], $sy));
    $targets = $mem['follow'];
    if ($withCustom) $targets = array_merge($targets, $mem['custom']);
    if ($withNone) $targets = array_merge($targets, $mem['none']);
    $out = ['applied' => 0, 'recalc' => 0, 'paid_kept' => 0, 'custom' => count($mem['custom']), 'none' => count($mem['none']), 'changed' => $changed];
    $off = $db->prepare("UPDATE employee_bonuses SET is_active = 0 WHERE employee_id = ? AND school_year = ? AND bonus_type = ? AND is_active = 1");
    $ins = $db->prepare("INSERT INTO employee_bonuses (employee_id, bonus_type, period_number, school_year, amount, value_type, currency, start_month, end_month, is_active) VALUES (?,?,?,?,?,?,?,?,?,1)");
    $paidSel = $db->prepare("SELECT * FROM monthly_salaries WHERE employee_id = ? AND school_year = ? AND COALESCE(is_paid,0) = 1");
    foreach (array_unique($targets) as $id) {
        if (schoolRuleSig(schoolRuleEmpLines($db, (int)$id, $sy, $bt)) === $newSig) continue;   // ملفه أصلاً على القاعدة الجديدة
        $paidSel->execute([$id, $sy]); $paidRows = $paidSel->fetchAll(PDO::FETCH_ASSOC);
        $off->execute([$id, $sy, $bt]); $pn = 0;
        foreach ($newLines as $l) { $pn++; $ins->execute([$id, $bt, $pn, $sy, $l['amount'], $l['vt'], $l['cur'], $l['from'], $l['to']]); }
        if (recalcEmployeeYear((int)$id, $sy) > 0) $out['recalc']++;
        foreach ($paidRows as $pr) {                                                        // 🔒 الشهر المدفوع يبقى كما هو بالحرف
            $pid = (int)$pr['id']; unset($pr['id']);
            $set = implode(', ', array_map(fn($c) => "`$c` = :$c", array_keys($pr)));
            $db->prepare("UPDATE monthly_salaries SET $set WHERE id = :__id")->execute($pr + ['__id' => $pid]); $out['paid_kept']++;
        }
        $out['applied']++;
    }
    // 🧷 القاعدة تُحفَظ **بعد** تطبيقها على الجميع: لو انقطع الشغل بالنصّ تبقى القاعدة القديمة هي المرجع، وإعادة الحفظ تكمل الباقين
    //    (سطر لكل شهر من السنة — صفر = لا إضافي بذلك الشهر)
    $db->prepare("DELETE FROM school_bonus_rules WHERE school_id = ? AND school_year = ? AND employee_type = ? AND bonus_type = ?")->execute([$sid, $sy, $type, $bt]);
    $insR = $db->prepare("INSERT INTO school_bonus_rules (school_id, school_year, employee_type, bonus_type, ym, value_type, amount, currency, updated_at) VALUES (?,?,?,?,?,?,?,?,NOW())");
    foreach (schoolYearYms($sy) as $ym) { $v = $new[$ym] ?? null; $insR->execute([$sid, $sy, $type, $bt, $ym, $v ? $v['vt'] : 'percent', $v ? round((float)$v['amount'], 4) : 0, $v ? ($v['vt'] === 'percent' ? 'LBP' : $v['cur']) : 'LBP']); }
    if (function_exists('logAudit')) logAudit('school_bonus_rule', 'school_bonus_rules', $sid, ['rule' => $prev['rule'], 'saved' => $prev['saved']], ['sy' => $sy, 'type' => $type, 'bt' => $bt, 'rule' => $new, 'with_custom' => $withCustom, 'with_none' => $withNone, 'result' => $out]);
    return $out;
}
/** وصف قصير للقاعدة للعرض: «55 %» أو «55 % ← 60 % (من شباط)» */
function schoolRuleLabel(array $rule, string $sy, string $lang = 'fr'): string {
    $lines = schoolRuleLines($rule, $sy); if (!$lines) return '';
    $fmt = fn($l) => $l['vt'] === 'percent' ? (nfc((float)$l['amount'], 2, true) . ' %') : (number_format((float)$l['amount'], ((float)$l['amount'] == floor((float)$l['amount'])) ? 0 : 2) . ($l['cur'] === 'USD' ? ' $' : ' L.L'));
    if (count($lines) === 1 && (int)$lines[0]['from'] === 10 && (int)$lines[0]['to'] === 9) return $fmt($lines[0]);
    $p = []; foreach ($lines as $l) $p[] = $fmt($l) . ' (' . monthName((int)$l['from'], $lang, true) . ((int)$l['from'] !== (int)$l['to'] ? '–' . monthName((int)$l['to'], $lang, true) : '') . ')';
    return implode(' · ', $p);
}

function healAlineVille20260824() {
    try {
        if (getSetting('heal_aline_ville_20260824', '') !== '') return;
        $db = getDB();
        $n = $db->prepare("UPDATE employees SET gouvernorat='جبل لبنان', district='المتن', ville='ديك المحدي'
            WHERE id=191 AND last_name_ar='منصور' AND ville='Beyrouth'");
        $n->execute();
        setSetting('heal_aline_ville_20260824', 'done:' . $n->rowCount());
    } catch (Throwable $e) { /* لا تكسر الصفحة */ }
}

/**
 * 🩹 شفاء ذاتي مرّة واحدة (2026-08-26): استيراد أرقام صندوق التعويضات لأساتذة مدرسة
 * القديس مكسيموس من بيانه الرسمي «ارقام صندوق التعويضات مدرسة القديس مكسيموس.xlsx»
 * (بيان منظَّم وصُدّق بتاريخ 2025-02-10 — 18 أستاذاً ملاكاً). المطابقة بالاسم الثلاثي
 * داخل المدرسة لا بأرقام السجلات (تحسّباً لاختلافها بين المحلي والأونلاين)، والرقم
 * يُكتب فقط فوق خانة فاضية — أي رقم أدخله المستخدم يدوياً لا يُمسّ. ذو الملفين
 * (ملاك + متعاقد بنفس الاسم) يأخذ الرقم على الملفين لأنه رقم الشخص لدى الصندوق.
 */
function healCaisseImport20260826() {
    try {
        if (getSetting('heal_caisse_import_20260826', '') !== '') return;
        $db = getDB();
        $sid = $db->query("SELECT id FROM schools WHERE name_ar LIKE 'مدرسة%مكسيموس%' AND is_deleted=0 LIMIT 1")->fetchColumn();
        if (!$sid) return; // بلا علامة: يعاود المحاولة حين توجد المدرسة
        $list = [ // [الرقم المالي بالصندوق، الاسم، اسم الأب، الشهرة]
            ['102829', 'الين',     'شربل',   'منصور'],
            ['3938',   'اندره',    'يوسف',   'مراد'],
            ['102831', 'انطوان',   'ديب',    'الحاج'],
            ['127093', 'برلا',     'انطوان', 'نمور'],
            ['84261',  'دنيا',     'جرجس',   'القزي'],
            ['107605', 'دنيا',     'شاهين',  'فلفلي'],
            ['125907', 'رامونا',   'ريمون',  'الاسمر'],
            ['67994',  'ريتا',     'خليل',   'بو خليل'],
            ['73720',  'ريما',     'كرم',    'الكركي'],
            ['64538',  'زاهية',    'اميل',   'الحاج'],
            ['100675', 'شربل',    'انطوان', 'راجحه'],
            ['129320', 'شربل',    'نبيل',   'مرعي'],
            ['104637', 'غيتا',     'جريس',   'العلم'],
            ['107589', 'فادي',     'ريمون',  'المدور'],
            ['116303', 'كريستل',  'ميشال',  'الشختورة'],
            ['133698', 'مارسيلا', 'جورج',   'داود'],
            ['130696', 'مارغريتا', 'مارون',  'بونصار'],
            ['60727',  'نتالي',    'شربل',   'قنصل'],
        ];
        $find = $db->prepare("SELECT id, caisse_number FROM employees
            WHERE school_id=? AND is_deleted=0
              AND TRIM(first_name_ar)=? AND TRIM(father_name_ar)=? AND TRIM(last_name_ar)=?");
        $upd = $db->prepare("UPDATE employees SET caisse_number=? WHERE id=?");
        $set = 0; $kept = 0; $miss = [];
        foreach ($list as [$no, $fn, $fa, $ln]) {
            $find->execute([(int)$sid, $fn, $fa, $ln]);
            $rows = $find->fetchAll(PDO::FETCH_ASSOC);
            if (!$rows) { $miss[] = "$fn $fa $ln"; continue; }
            foreach ($rows as $r) {
                if (trim((string)$r['caisse_number']) !== '') { $kept++; continue; }
                $upd->execute([$no, (int)$r['id']]);
                $set++;
            }
        }
        setSetting('heal_caisse_import_20260826',
            'done: set=' . $set . ' kept=' . $kept . ($miss ? ' miss=' . implode('؛', $miss) : ''));
    } catch (Throwable $e) { /* لا تكسر الصفحة */ }
}

/** تطبيع اسم للمطابقة على بيانات صندوق التعويضات: همزات/تاء مربوطة/ألف مقصورة موحّدة،
 *  بلا مسافات ولا تشكيل، جوزيف=جوزف، والحرف المكرر يُطوى (عطاالله=عطالله، ميريللا=ميريلا). */
function caisseNameNorm($s) {
    $s = trim(preg_replace('/\s+/u', ' ', (string)$s));
    $s = strtr($s, ['أ'=>'ا','إ'=>'ا','آ'=>'ا','ة'=>'ه','ى'=>'ي','ّ'=>'','ً'=>'','ٌ'=>'','ٍ'=>'','َ'=>'','ُ'=>'','ِ'=>'','ْ'=>'']);
    $s = str_replace(' ', '', $s);
    $s = str_replace('جوزيف', 'جوزف', $s);
    return preg_replace('/(.)\1+/u', '$1', $s);
}

/**
 * 🏦 محرّك استيراد أرقام صندوق التعويضات لمدرسة من بيانها الرسمي (عام لأي مدرسة):
 * $list = [[الرقم، «الاسم والشهرة» كما بالبيان، اسم الأب]]. المطابقة بالاسم داخل المدرسة:
 * مفتاح الاسم مطبَّع (مع/بدون «ال» بأول الشهرة + ابو=بو)، والأب مطبَّع؛ ملفات الأب
 * المجهول (./ز/فاضي) تُضم فقط إذا الاسم وحيد بالبيان (لا التباس بين شخصين متشابهين)،
 * وإن اختلف الأب إملائياً يُقبل المرشح الوحيد فقط عند وحدانية الاسم بالبيان والقاعدة.
 * الرقم يُكتب فقط فوق خانة فاضية. يعيد ['set','kept','miss'].
 */
function caisseImportForSchool($db, int $sid, array $list): array {
    $keys = function($first, $last) {
        $l1 = trim((string)$last);
        $l2 = preg_replace('/^ال/u', '', $l1);
        $out = [];
        foreach ([$l1, $l2] as $l) {
            $k = preg_replace('/ابو/u', 'بو', caisseNameNorm($first . ' ' . $l));
            $out[$k] = 1;
        }
        return array_keys($out);
    };
    $isPh = fn($f) => in_array(trim((string)$f), ['', '.', 'ز', '-'], true);
    $emps = $db->query("SELECT id, first_name_ar, father_name_ar, last_name_ar, caisse_number
        FROM employees WHERE school_id=" . (int)$sid . " AND is_deleted=0")->fetchAll(PDO::FETCH_ASSOC);
    $pdfNameCount = [];
    foreach ($list as [$no, $name, $father]) {
        $p = preg_split('/\s+/u', trim($name), 2);
        foreach ($keys($p[0], $p[1] ?? '') as $k) $pdfNameCount[$k] = ($pdfNameCount[$k] ?? 0) + 1;
    }
    $fills = []; $miss = [];
    foreach ($list as [$no, $name, $father]) {
        $p = preg_split('/\s+/u', trim($name), 2);
        $nameKeys = $keys($p[0], $p[1] ?? '');
        $fk = caisseNameNorm($father);
        $exact = []; $ph = []; $others = [];
        foreach ($emps as $e) {
            if (!array_intersect($nameKeys, $keys($e['first_name_ar'], $e['last_name_ar']))) continue;
            if (caisseNameNorm($e['father_name_ar']) === $fk) $exact[] = $e;
            elseif ($isPh($e['father_name_ar'])) $ph[] = $e;
            else $others[] = $e;
        }
        $unique = true;
        foreach ($nameKeys as $k) if (($pdfNameCount[$k] ?? 0) > 1) $unique = false;
        $take = $exact;
        if (!$take && $unique && count($others) === 1 && !$ph) $take = $others; // خطأ إملائي بالأب (رز/رزق)
        // احتياط الأب↔الشهرة المعكوسين (تيا «ديب» بنت نخلة مسجّلة تيا نخلة بنت ديب):
        // نجرب الاسم الأول + أب البيان كشهرة، وشهرة البيان أباً — فقط عند وحدانية الاسم
        if (!$take && !$ph && !$others && $unique && isset($p[1])) {
            $swapKeys = $keys($p[0], $father);
            $lk = caisseNameNorm($p[1]);
            foreach ($emps as $e) {
                if (!array_intersect($swapKeys, $keys($e['first_name_ar'], $e['last_name_ar']))) continue;
                if (caisseNameNorm($e['father_name_ar']) === $lk) $take[] = $e;
            }
            if (count($take) > 1) $take = []; // التباس ⇒ لا نكتب
        }
        if ($ph && $unique) { if ($take || !$others) foreach ($ph as $e) $take[] = $e; }
        if (!$take) { $miss[] = "$name ($father)"; continue; }
        foreach ($take as $e) {
            if (isset($fills[$e['id']]) && $fills[$e['id']] !== $no) { unset($fills[$e['id']]); continue; } // تضارب ⇒ لا نكتب
            $fills[$e['id']] = $no;
        }
    }
    $upd = $db->prepare("UPDATE employees SET caisse_number=? WHERE id=?");
    $set = 0; $kept = 0;
    $cur = []; foreach ($emps as $e) $cur[$e['id']] = trim((string)$e['caisse_number']);
    foreach ($fills as $eid => $no) {
        if (($cur[$eid] ?? '') !== '') { $kept++; continue; }
        $upd->execute([$no, (int)$eid]);
        $set++;
    }
    return ['set' => $set, 'kept' => $kept, 'miss' => $miss];
}

/**
 * 🩹 شفاء ذاتي مرّة واحدة (2026-08-26): استيراد أرقام صندوق التعويضات لأساتذة «مدرسة
 * راهبات المخلصيات - ثانوية السيدة» (عبرا) من بيانها الرسمي PDF (بيان عام عن السنة
 * المدرسية 2025-2026 — 129 أستاذاً ملاكاً). «بس خود منه ارقام الصندوق للاساتذة» —
 * لا يُؤخذ من الملف إلا رقم الصندوق. المطابقة بمحرّك caisseImportForSchool أعلاه؛
 * جيسيكا الياس جبور (136125) وحدها بلا ملف بالقاعدة — رقمها ينتظر قرار المستخدم.
 */
function healCaisseImportAbra20260826() {
    try {
        if (getSetting('heal_caisse_import_abra_20260826', '') !== '') return;
        $db = getDB();
        $sid = $db->query("SELECT id FROM schools WHERE name_ar LIKE 'مدرسة%ثانوية السيدة%' AND is_deleted=0 LIMIT 1")->fetchColumn();
        if (!$sid) return; // بلا علامة: يعاود المحاولة حين توجد المدرسة
        $list = [ // [رقم الصندوق، «الاسم والشهرة» كما بالبيان، اسم الأب]
            ['123865','السي منصور','متى'],['71827','السي موسى','سعيد'],['65971','الياس عطاالله','كميل'],
            ['113379','اماني متى','سعيد'],['127020','اميره القنواتي','سعدالدين'],['103110','اميلي صهيوني','سليم'],
            ['119604','انجي ابو ضاهر','نمر'],['130582','انجيلا فرنسيس','موسى'],['106246','اندي يونان','ايلي'],
            ['84239','اولمان ابو عزيز','طانيوس'],['130583','ايفا قسطنطين','جوزيف'],['136123','ايلان قزحيا','امين'],
            ['136124','ايلي ابراهيم','الياس'],['121666','ايلي غطاس','هاني'],['106245','ايليز الخوري','لبيب'],
            ['133684','ايليو نوفل','ايلي'],['130584','ايمي طنوس','رزق الله'],['29094','باسمة خليل','خليل'],
            ['111440','برلا ديب','حنا'],['69234','برنادات الاسمر','نمر'],['60155','برناديت ديب','فؤاد'],
            ['121667','برناديت مارتينوس','حبيب'],['111707','بسكال بو حرب','ميلو'],['106242','بولا دندن','ايلي'],
            ['113380','تامارا الطيار','ميشال'],['116137','تريزيا متري','ريمون'],['133685','جان حليحل','مارون'],
            ['29098','جنات رزق الله','مارون'],['136126','جنيفر الناشف','جوزيف'],['72748','جورج العموري','ميشال'],
            ['114565','جورج محفوظ','جميل'],['30689','جورجينا نقولا','حنا'],['80674','جوزف السروع','جرجي'],
            ['102402','جوزف حليحل','ميشال'],['72747','جوسلين عون','كريم'],['70189','جومانة البركة','سميح'],
            ['29097','جومانه طنوس','عبدالله'],['121669','جويل حليحل','الياس'],['62296','جيزيل القطار','يوسف'],
            ['136125','جيسيكا جبور','الياس'],['133688','جيمي الصغبيني','ابراهيم'],['133689','حنان حليحل','شربل'],
            ['130585','دارين الناشف','حنا'],['89008','دنيز انطون','حنا'],['29102','دنيز نقولا','طانيوس'],
            ['72749','ديانا نجم','انطوان'],['127890','راف الشباب','عصام'],['51588','راكيل يوسف','الياس'],
            ['119606','رانيه الحايك','جوزيف'],['116139','ربى الحايك','جوزيف'],['84238','رشا طنوس','كميل'],
            ['133690','روان خطار','الياس'],['19829','روبيكا الحايك','فادي'],['111438','روز مشنتف','ايلي'],
            ['90369','روزي صافي','ابراهيم'],['119444','ريتا ابو نادر','اسعد'],['108553','ريتا الحايك','ميشال'],
            ['130586','ريتا الحداد','شربل'],['39868','ريتا بركات','موريس'],['130587','ريتا حليحل','مارون'],
            ['101141','ريتا حليحل','يوسف'],['40683','ريتا فارس','الياس'],['136127','ريم ابو جريش','جورج'],
            ['119607','ريم عون','جرجي'],['103109','ريما الحاج','جرجس'],['82716','ريما نخله','نقولا'],
            ['65974','زياد ديب','عاطف'],['89025','سابين كساب','بيار'],['136128','سارة شربل','فؤاد'],
            ['133691','ساره السيقلي','بشارة'],['130588','ساره سباهيه','مارون'],['127021','ساره قسطنطين','زياد'],
            ['111020','سامر ابو نادر','مارون'],['121671','سلمى الزين','نزيه'],['107657','سهى جرجس','حبيب'],
            ['103111','سيده متى','ادمون'],['125905','شربل انطون','ابراهيم'],['2906','شنتال منصور','اميل'],
            ['90371','شيرين العاقوري','انطوان'],['106247','شيرين داغر','الياس'],['75592','صولنج الياس','جرجس'],
            ['106248','عايده انطون','جرجس'],['128915','غاييل غريب','فياض'],['116141','غريس بركات','اسعد'],
            ['121672','غريس عربيد المشنتف','جورج'],['113385','غوا الخوري','جورج'],['72610','فاتنة منصور','جورج'],
            ['101245','فادي المعماري','نقولا'],['51169','كريتا اسطفان','كميل'],['136129','كريس يونان','جورج'],
            ['51148','كريستيان طايع','حنا'],['116142','كريستين نحاس','هنري'],['130590','كريستينا حليحل','مارون'],
            ['29127','لبنى الحريري','محمد'],['127022','لبيب مشنتف','سمير'],['105546','لوري الناشف','حنا'],
            ['127023','لويزا المشنتف','عربيد'],['30704','ليلى السيقلي','نخلي'],['133692','ماريا حليحل','الياس'],
            ['133693','ماريا حليحل','سمير'],['130591','ماريان السيقلي','نقولا'],['113981','ماريانا نجم','نجم'],
            ['101142','مالده ايوب','نبيه'],['84748','مايا ابراهيم','حنا'],['47577','مرتا الخوري','فارس'],
            ['119612','مريام قسطنطين','ناصر'],['121673','مريانا المصري','عمر'],['106249','مريانا نصر','يوسف'],
            ['29134','مريانا نقولا','سامي'],['127024','مريم شهدان','حنا'],['89023','منال العاقوري','عماد'],
            ['72847','منى طنوس','ميشال'],['19838','مهى وازن','حسن'],['82717','ميرال فرنسيس','انطون'],
            ['65976','ميراي صوما','انطوان'],['90361','ميرنا ايوب','جورج'],['39341','ميرنا عبود','جورج'],
            ['75591','ميريلا صهيوني','عادل'],['71787','نادين فياض','كميل'],['121674','نبيه ياغي','نجيب'],
            ['84237','نسرين الياس','الياس'],['72751','نسرين طنوس','الياس'],['123868','نور طنوس','الياس'],
            ['136130','نيكولا صليبا','مروان'],['30712','هاني الديك','حبيب'],['58968','هبة الشاميه','مصطفى'],
            ['107658','هبة حنون','طانوس'],['136131','هلا عون','جرجي'],['107962','يولا ابراهيم','حنا'],
        ];
        $r = caisseImportForSchool($db, (int)$sid, $list);
        setSetting('heal_caisse_import_abra_20260826',
            'done: set=' . $r['set'] . ' kept=' . $r['kept'] . ($r['miss'] ? ' miss=' . implode('؛', $r['miss']) : ''));
    } catch (Throwable $e) { /* لا تكسر الصفحة */ }
}

/**
 * 🩹 شفاء ذاتي مرّة واحدة (2026-08-26 «شوف ابلح فرزل حدث جون»): استيراد أرقام صندوق
 * التعويضات لأربع مدارس من بياناتها الرسمية على الدسك توب — ابلح.xlsx (سيدة النياح،
 * 17)، فرزل.xlsx (سيدة الانتقال، 14)، حدث.xlsx (سيدة النجاة، 24)، جون.pdf (سيدة
 * البشارة، 19). لا يُؤخذ من الملفات إلا رقم الصندوق، والمطابقة بمحرّك
 * caisseImportForSchool (اسم المدرسة من ترويسة كل بيان لا من اسم الملف).
 */
function healCaisseImport4Schools20260826() {
    try {
        if (getSetting('heal_caisse_import_4schools_20260826', '') !== '') return;
        $db = getDB();
        $batches = [
            // سيدة النياح — ابلح (بيان بصيغة اسم/أب/شهرة بخانة واحدة)
            ['%سيدة النياح%', [
                ['36967','جوسلين عازار','يوسف'],['116145','جويل قيقانو','ريمون'],['13244','حنان الخوري','جورج'],
                ['13246','رلى حاتم','موريس'],['133697','رونزا فرج','ميشال'],['90365','سعيدي نصّار','ميشال'],
                ['13248','سمر ملحم','منجد'],['36969','سولا الشكر','يوسف'],['36968','سيدي نصراللّه','عسّاف'],
                ['107718','عبير اسطنبولي','سامي'],['23431','كارين ابوزيدان','صموئيل'],['53198','ليليان ربابي','غرامي'],
                ['30615','لينا الدرزي','عبداللّه'],['90366','مارغريتا بصيبص','ايلي'],['60429','مارلين ابوزغيب','شفيق'],
                ['13279','مارلين فزع','عبود'],['109580','نظلة بوزيدان','روكس'],
            ]],
            // سيدة الانتقال — الفرزل
            ['%سيدة الانتقال%', [
                ['14861','ايلين الياس','الياس'],['14864','تراز العجيل','سمير'],['107606','جلنار سيدي','فوزي'],
                ['133695','جيهان ناصر','احمد'],['106095','دولي شحاده','ناصيف'],['125364','رانيا زياده','الياس'],
                ['89019','رانيا سيدناوي','جورج'],['116160','فاديا مهنا','طانوس'],['83249','كارول جرجس','خليل'],
                ['116161','كريستيا نبهان','طوني'],['14882','منى زعرور','دياب'],['73660','مي خاطر','فهد'],
                ['133696','ميليسا مهنا','ميشال'],['14887','وفاء مهنا','توفيق'],
            ]],
            // سيدة النجاة — الحدث
            ['%سيدة النجاة%', [
                ['128953','اليانا العرجا','ريمون'],['89519','اليانا برباري','جاك'],['132229','انطوني جبور','جوزاف'],
                ['109077','تقلا حداد','سركيس'],['136120','جنى الخوري الفغالي','حنا'],['136121','جوانا الهبر','جهاد'],
                ['130695','جونا زوبا','فادي'],['133787','جويل الفغالي','ادكار'],['119455','خليل حسونه','جميل'],
                ['27947','دوللي كرم','اوجين'],['125906','رانيه سماك','يوسف'],['74561','رجا الحويك','جرجس'],
                ['74562','زينة قرعة','عزيز'],['35621','غاده بو نافع','الياس'],['119718','فاليسا خاطر','جورج'],
                ['64510','كارولين صادر','مخايل'],['136122','كريستينا جرجي','الياس'],['6116','لينا القارح','جاك'],
                ['55274','مادونا عازار','جوزيف'],['6121','مارينا غنيمة','ايوب'],['74563','مرسال منصور','مطانيوس'],
                ['28942','مريم ريشا','رشيد'],['111442','ميراي فاخوري','توفيق'],['125904','ميلي طنوس','انطوان'],
            ]],
            // سيدة البشارة — جون (اسم المدرسة يبدأ بـ«مدرسة» حصراً — لا دَيرا البشارة)
            ['مدرسة%سيدة البشارة%', [
                ['50809','ابتسام ابو ضاهر','نجيب'],['105954','اسمهان عيد','سيمون'],['119619','ايلي بولس','منوال'],
                ['133694','تيا ديب','نخلة'],['127025','جورجيت حبيب','انطوان'],['47802','رجاء عبد اللطيف','يوسف'],
                ['116157','روز اسكندر','جوزيف'],['37486','سمر الكبش','قاسم'],['60617','شيرا العاقوري','انطوان'],
                ['71814','عماد ديب','يوسف'],['90364','غادة باصيلا','الياس'],['136132','كارمن اسماعيل','سليم'],
                ['71812','كارول ناصيف','يوسف'],['89042','لارا نخلة','نخلة'],['834','ليلى سعد','احمد'],
                ['126068','مارون عساف','الياس'],['106181','ماريا اسعد','اديب'],['116158','ناتالي غسطين','طانوس'],
                ['50812','نهاية شمس الدين','سعيد'],
            ]],
        ];
        $log = [];
        foreach ($batches as [$like, $list]) {
            $sq = $db->prepare("SELECT id, name_ar FROM schools WHERE name_ar LIKE ? AND is_deleted=0 LIMIT 1");
            $sq->execute([$like]);
            $s = $sq->fetch(PDO::FETCH_ASSOC);
            if (!$s) { $log[] = "$like: المدرسة غير موجودة"; continue; }
            $r = caisseImportForSchool($db, (int)$s['id'], $list);
            $log[] = trim((string)$s['name_ar']) . ': set=' . $r['set'] . ' kept=' . $r['kept']
                   . ($r['miss'] ? ' miss=' . implode('؛', $r['miss']) : '');
        }
        setSetting('heal_caisse_import_4schools_20260826', 'done | ' . implode(' || ', $log));
    } catch (Throwable $e) { /* لا تكسر الصفحة */ }
}

/** 📅 (2026-12-25) شفاء ذاتي مرّة واحدة: أستاذ النجاة الذي غُيّر أساسه إلى 1,600,000 «من ت1 2026» (جوابه) — يُسجَّل تاريخ البداية وأساسه السابق 1,000,000 (من كشفه). */
function healNajatBaseStep20261225() {
    try {
        if (getSetting('heal_najat_base_step_20261225', '') !== '') return;
        ensureBaseStepsColumn();
        $db = getDB();
        $r = $db->query("SELECT ms.employee_id id FROM _ms_bk_najat_unpaid_1225 ms GROUP BY ms.employee_id")->fetchAll(PDO::FETCH_COLUMN);
        $n = 0;
        foreach ($r as $id) {
            $e = $db->query("SELECT * FROM employees WHERE id = " . (int)$id . " AND is_deleted = 0")->fetch(PDO::FETCH_ASSOC);
            if (!$e || empBaseSteps($e) || (int)round((float)$e['contract_salary_lbp']) !== 1600000 || ($e['salary_input_mode'] ?? '') !== 'direct_lbp') continue;
            $db->prepare("UPDATE employees SET base_steps = ? WHERE id = ?")->execute([json_encode([['from' => '2026-10', 'mode' => 'direct_lbp', 'lbp' => 1000000, 'usd' => 0, 'labor' => 0]]), (int)$id]);
            $n++;
        }
        setSetting('heal_najat_base_step_20261225', 'done: ' . $n);
    } catch (Throwable $e) { /* الجدول غير موجود بعد ⇒ يعاد لاحقاً */ }
}

/**
 * 🔒 (2026-12-25 «ت1 2026») سيدة النجاة 2025-2026: مَن بقيت أشهره بالكشف «غير مدفوعة» تُعاد لقيم الكشف وتُقفَل مدفوعة مثل زملائه.
 * السبب: أستاذ متعاقد أساسه بالملف 1,600,000 (يسري من ت1 2026) وأشهر 2025-2026 عنده وحده is_paid=0 ⇒ إعادة الحساب الشاملة (21/12)
 * طبّقت الأساس الجديد على سنة مضت (كشف ت1 2025 زاد 558,000). «ما مرّ يبقى»: السنة الماضية = الكشف القديم بالمليم ولا يُعاد حسابها.
 * شفاء ذاتي مرّة واحدة بكل نسخة؛ نسخة الصفوف قبل التعديل بـ _ms_bk_najat_unpaid_1225.
 */
function healNajatSheetUnpaid20261225() {
    try {
        if (getSetting('heal_najat_sheet_unpaid_20261225', '') !== '') return;
        $db = getDB();
        $sid = (int)$db->query("SELECT id FROM schools WHERE name_ar LIKE 'مدرسة سيدة النجاة%' AND is_deleted=0 LIMIT 1")->fetchColumn();
        if (!$sid) return;
        $db->exec("CREATE TABLE IF NOT EXISTS _ms_bk_najat_unpaid_1225 LIKE monthly_salaries");
        $byName = [];
        foreach ($db->query("SELECT id, first_name_ar, last_name_ar FROM employees WHERE school_id = $sid AND is_deleted = 0")->fetchAll(PDO::FETCH_ASSOC) as $e)
            $byName[caisseNameNorm($e['first_name_ar'] . ' ' . $e['last_name_ar'])][] = (int)$e['id'];
        $upd = $db->prepare("UPDATE monthly_salaries SET base_salary_lbp=?, echelon_value_lbp=0, base_plus_echelon_lbp=?, prime_fixe_lbp=?,
                cnss_amount_lbp=?, taxable_base_lbp=?, income_tax_lbp=?, total_retenues_lbp=?, net_salary_lbp=?, total_due_lbp=?+transport_lbp,
                school_cnss_8_lbp=?, school_family_comp_6_lbp=?, school_end_of_service_8_5_lbp=?,
                net_salary_usd = IF(exchange_rate>0, ROUND(?/exchange_rate,2), net_salary_usd),
                total_due_usd  = IF(exchange_rate>0, ROUND((?+transport_lbp)/exchange_rate,2), total_due_usd),
                is_paid=1
            WHERE employee_id=? AND (year*100+month) BETWEEN ? AND ? AND is_paid=0");
        $rows = 0; $who = [];
        foreach (najatSheet20260827Spec() as [$fn,$ln,$type,$base,$prime,$tb,$tax,$cnss,$ret,$net,$tr,$due,$m1,$m2,$afd]) {
            $ids = $byName[caisseNameNorm($fn . ' ' . $ln)] ?? [];
            if (count($ids) !== 1) continue;   // اسم غير موجود أو مكرّر ⇒ لا لمس
            $id = $ids[0];
            $n = (int)$db->query("SELECT COUNT(*) FROM monthly_salaries WHERE employee_id=$id AND (year*100+month) BETWEEN $m1 AND $m2 AND is_paid=0")->fetchColumn();
            if (!$n) continue;
            $db->exec("INSERT IGNORE INTO _ms_bk_najat_unpaid_1225 SELECT * FROM monthly_salaries WHERE employee_id=$id AND (year*100+month) BETWEEN $m1 AND $m2 AND is_paid=0");
            $isEmp = ($type === 'employe');
            $upd->execute([$base,$base,$prime,$cnss,$tb,$tax,$ret,$net,$net,
                (int)round($tb*0.08), $isEmp ? (int)round($tb*0.06) : 0, $isEmp ? (int)round($tb*0.085) : 0, $net,$net,$id,$m1,$m2]);
            $rows += $upd->rowCount(); $who[] = $id;
        }
        setSetting('heal_najat_sheet_unpaid_20261225', 'done: rows=' . $rows . ' emp=' . implode(',', $who));
        if ($rows && function_exists('logAudit')) { try { logAudit('heal_najat_sheet_unpaid', 'monthly_salaries', 0, null, ['rows' => $rows, 'emp' => $who, 'backup' => '_ms_bk_najat_unpaid_1225']); } catch (Throwable $e) {} }
    } catch (Throwable $e) { /* لا تكسر الصفحة */ }
}

/**
 * جدول كشفَي سيدة النجاة 2025-2026 (p1/p2) — المصدر الواحد لقيم الأشهر:
 * [الاسم، الشهرة، الفئة بالكشف، أساسي، سلفة، خاضع، ضريبة، ضمان، محسومات، صافي، نقل، مستحق، من، إلى، تنزيل عائلي؟]
 */
function najatSheet20260827Spec() {
    $C = 'enseignant_contractuel'; $E = 'employe';
    return [
        ['باميلا','نضّور',$C, 2000000,42000000,44000000, 130000,1320000,1450000,42550000,9000000,51550000,202510,202609,1],
        ['ديانا','شرو',$C, 1000000,43000000,44000000, 130000,1320000,1450000,42550000,9000000,51550000,202510,202609,1],
        ['رودي','مشعلاني',$C, 1000000,43000000,44000000, 130000,1320000,1450000,42550000,7200000,49750000,202510,202609,1],
        ['ريتا','طنوس',$C, 2000000,69000000,71000000, 740000,2130000,2870000,68130000,7200000,75330000,202510,202609,1],
        ['ريمي','باسط',$C, 2000000,42000000,44000000, 130000,1320000,1450000,42550000,9000000,51550000,202510,202609,1],
        ['شربل','الحاج عساف',$C, 2000000,78000000,80000000,1100000,2400000,3500000,76500000,9000000,85500000,202510,202609,1],
        ['شنتال','سعادة',$C, 2000000,66000000,68000000, 620000,2040000,2660000,65340000,7200000,72540000,202510,202609,1],
        ['علاء','شمعون',$C, 1000000,70000000,71000000, 740000,2130000,2870000,68130000,9000000,77130000,202510,202609,1],
        ['كارين','السكاف',$C, 2000000,51000000,53000000, 310000,1590000,1900000,51100000,9000000,60100000,202510,202609,1],
        ['كريستوف','شلهوب',$C, 1000000,88000000,89000000,1460000,2670000,4130000,84870000,5400000,90270000,202510,202606,1],
        ['كلود','كامل',$C, 2000000,69000000,71000000, 740000,2130000,2870000,68130000,9000000,77130000,202510,202609,1],
        ['كميل','مرعي',$C, 2000000,69000000,71000000,2240000,2130000,4370000,66630000,9000000,75630000,202510,202609,0],
        ['هيلاني','يعقوب',$C, 2000000,74000000,76000000, 940000,2280000,3220000,72780000,9000000,81780000,202510,202609,1],
        ['الياس','ابويونس',$E,30160000,0,30160000, 0, 904800, 904800,29255200,9000000,38255200,202510,202609,1],
        ['حنان','تحومي',$E,28000000,0,28000000, 0, 840000, 840000,27160000,9000000,36160000,202510,202605,1], // 2026-10-03 «شيل حنان تحومي كمان»: تركت 30/4/2026 ⇒ لا راتب بعد أيار
        ['رفيقة','حدشيتي',$E,28000000,0,28000000, 0, 840000, 840000,27160000,9000000,36160000,202510,202609,1],
        ['شيرين','بعقليني',$E,30000000,0,30000000, 0, 900000, 900000,29100000,9000000,38100000,202510,202609,1],
        ['كرستيان','عون',$E,28000000,0,28000000, 0, 840000, 840000,27160000,9000000,36160000,202510,202609,1],
        ['ليزا','فرنجية',$E,28000000,0,28000000, 0, 840000, 840000,27160000,9000000,36160000,202510,202609,1],
    ];
}

/**
 * 🏫 شفاء ذاتي مرّة واحدة (2026-08-27): رواتب وتعويض نقل «الخاضعين» بمدرسة سيدة النجاة
 * لسنة 2025-2026 طبق كشفَي البرنامج القديم اللذين أرسلهما المستخدم (p1: 13 أستاذاً متعاقداً
 * + p2: 6 موظفين — شهر تشرين الأول معمَّم على كل أشهر السنة):
 *  - كل شهر مخزَّن للأسماء الـ19 يُضبط على أرقام الكشف بالمليم (أساسي/سلفة غلاء = prime/
 *    خاضع/ضريبة/ضمان 3٪/محسومات/صافي/نقل/مستحق + حصص المدرسة 8٪ و6٪ و8.5٪ للموظفين
 *    + مرايا الدولار بسعر صرف الصف نفسه).
 *  - علاء شمعون وكلود كامل وكميل مرعي كانوا مصنَّفين «ملاك» هنا والكشف يصنّفهم متعاقدين
 *    (صندوق تعويضات = 0) ⇒ تُحوَّل فئتهم لمتعاقد، وكميل بلا تنزيل عائلي (ضريبته 2,240,000).
 *  - حنان تحومي: أشهر أيار-أيلول كانت «نقل بلا راتب» — بقرار المستخدم كُمِّلت كل السنة (2026-08-27)، ثم بقراره 2026-10-03
 *    «شيل حنان تحومي كمان» (تركت 30/4/2026 — لا راتب بعد تاريخ الترك) صار كشفها حتى أيار 2026 وحُذفت حزيران-أيلول.
 *  - كريستوف شلهوب: 9 أشهر عمل (سلفته م10-6) + صف تموز «نقل فقط» غير مدفوع = يُحذف.
 *  - جيسيكا كنعان دخلت 1/11/2025 (تبقى بقرار المستخدم) وصف تشرين «نقل بلا راتب» يُحذف.
 *  - «طابق نفس الأسماء»: غير الخاضعين (ضمان وضريبة صفر بكل السنة) الذين ليسوا على الكشفين
 *    تُحذف أشهر 2025-2026 عندهم بقرار المستخدم الصريح («الغير خاضعين شيلهن») — الحذف
 *    محميّ بشرط «مجموع الضمان والضريبة = 0» فلا يصيب خاضعاً بالغلط.
 *  - كل صف يُعدَّل أو يُحذف يُنسخ أولاً إلى جدول الاسترجاع _ms_bk_najat20260827.
 * المطابقة بالاسم (الأول + الشهرة، مطبَّعة caisseNameNorm) داخل المدرسة لا بالـid
 * (الأرقام تختلف محلي/أونلاين)، وعند التعدد يُفضَّل صاحب صفوف السنة.
 */
function healNajatSheet20260827() {
    try {
        if (getSetting('heal_najat_sheet_20260827', '') !== '') return;
        $db = getDB();
        $sid = $db->query("SELECT id FROM schools WHERE name_ar LIKE 'مدرسة سيدة النجاة%' AND is_deleted=0 LIMIT 1")->fetchColumn();
        if (!$sid) return; // بلا فلاغ — يعاد عند توفر المدرسة
        $sid = (int)$sid;
        $db->exec("CREATE TABLE IF NOT EXISTS _ms_bk_najat20260827 LIKE monthly_salaries");

        $emps = $db->query("SELECT e.id, e.employee_type, e.first_name_ar, e.last_name_ar,
                (SELECT COUNT(*) FROM monthly_salaries ms WHERE ms.employee_id = e.id
                   AND (ms.year*100+ms.month) BETWEEN 202510 AND 202609) AS yr_rows
            FROM employees e WHERE e.school_id = $sid AND e.is_deleted = 0")->fetchAll(PDO::FETCH_ASSOC);
        $byName = [];
        foreach ($emps as $e) $byName[caisseNameNorm($e['first_name_ar'] . ' ' . $e['last_name_ar'])][] = $e;
        $resolve = function ($fn, $ln) use ($byName) {
            $c = $byName[caisseNameNorm($fn . ' ' . $ln)] ?? [];
            if (!$c) return null;
            usort($c, fn($a, $b) => (int)$b['yr_rows'] <=> (int)$a['yr_rows']);
            return $c[0];
        };

        $SHEET = najatSheet20260827Spec();
        $upd = $db->prepare("UPDATE monthly_salaries SET
                base_salary_lbp=?, echelon_value_lbp=0, base_plus_echelon_lbp=?,
                extra_lbp=0, prime_fixe_lbp=?, aide_complementaire_lbp=0, transport_complement_lbp=?,
                echelon_to_caisse_lbp=0, caisse_amount_lbp=0, eoc_grade_lbp=0,
                cnss_amount_lbp=?, taxable_base_lbp=?, income_tax_lbp=?, total_retenues_lbp=?,
                net_salary_lbp=?, family_allowance_lbp=0, transport_lbp=?, total_due_lbp=?,
                school_cnss_8_lbp=?, school_eoc_6_lbp=0, school_family_comp_6_lbp=?, school_end_of_service_8_5_lbp=?,
                net_salary_usd = IF(exchange_rate>0, ROUND(?/exchange_rate,2), net_salary_usd),
                total_due_usd  = IF(exchange_rate>0, ROUND(?/exchange_rate,2), total_due_usd)
            WHERE employee_id=? AND (year*100+month) BETWEEN ? AND ?");
        $fixed = 0; $miss = [];
        foreach ($SHEET as [$fn,$ln,$type,$base,$prime,$tb,$tax,$cnss,$ret,$net,$tr,$due,$m1,$m2,$afd]) {
            $e = $resolve($fn, $ln);
            if (!$e || (int)$e['yr_rows'] === 0) { $miss[] = "$fn $ln"; continue; }
            $id = (int)$e['id'];
            $db->exec("INSERT IGNORE INTO _ms_bk_najat20260827 SELECT * FROM monthly_salaries
                       WHERE employee_id=$id AND (year*100+month) BETWEEN 202510 AND 202609");
            $isEmp = ($type === $E);
            $upd->execute([$base,$base,$prime,$tr,$cnss,$tb,$tax,$ret,$net,$tr,$due,
                (int)round($tb*0.08), $isEmp ? (int)round($tb*0.06) : 0, $isEmp ? (int)round($tb*0.085) : 0,
                $net,$due,$id,$m1,$m2]);
            // الفئة حسب الكشف (علاء/كلود/كميل كانوا «ملاك» هنا والكشف متعاقدون) + تنزيل كميل
            $db->exec("UPDATE employees SET employee_type='" . $type . "', apply_family_deduction=" . (int)$afd . " WHERE id=$id");
            // سلفة الغلاء بسجل العلاوات = رقم الكشف (لعرض الملف وأي «تركيب علاوات» لاحق)
            if (!$isEmp) {
                $db->prepare("UPDATE employee_bonuses SET amount=?, value_type='amount', currency='LBP'
                    WHERE employee_id=? AND bonus_type='prime_fixe' AND school_year='2025-2026'")->execute([$prime, $id]);
            }
            $db->prepare("UPDATE employee_bonuses SET amount=?, value_type='amount', currency='LBP'
                WHERE employee_id=? AND bonus_type='transport_complement' AND school_year='2025-2026'")->execute([$tr, $id]);
            $fixed++;
        }
        // صفَّا «نقل بلا راتب» غير مدفوعين: تموز كريستوف + تشرين جيسيكا كنعان (دخلت 1/11/2025)
        foreach ([['كريستوف','شلهوب',202607], ['جيسيكا','كنعان',202510]] as [$fn,$ln,$ym]) {
            $e = $resolve($fn, $ln);
            if (!$e) continue;
            $id = (int)$e['id']; $y = intdiv($ym,100); $m = $ym % 100;
            $db->exec("INSERT IGNORE INTO _ms_bk_najat20260827 SELECT * FROM monthly_salaries
                       WHERE employee_id=$id AND year=$y AND month=$m AND net_salary_lbp=0 AND is_paid=0");
            $db->exec("DELETE FROM monthly_salaries WHERE employee_id=$id AND year=$y AND month=$m AND net_salary_lbp=0 AND is_paid=0");
        }
        // «طابق نفس الأسماء» — غير الخاضعين الزائدين عن الكشفين (بأمره الصريح 2026-08-27)
        $REMOVE = [['الين','قاصوف'],['تاتيانا','فياض'],['جسي','سركيس'],['جورج','عون'],['سلوى','ابي صابر'],
                   ['مريم','ريشا'],['انطوان','بوسمعان'],['جوزيف','ابي عيد'],['روجيه','نادر'],['زياد','ايوب']];
        $removedRows = 0; $skipRem = [];
        // فهرس ثانٍ يشمل الملفات المحذوفة ناعماً (مريم ريشا/جوزيف ابي عيد حُذفا 2026-08-06
        // وصفوف رواتبهما 2025-2026 بقيت يتيمة — تُشال معهم لتطابق المجاميع الكشفين)
        $byNameAll = [];
        foreach ($db->query("SELECT e.id, e.employee_type, e.first_name_ar, e.last_name_ar,
                (SELECT COUNT(*) FROM monthly_salaries ms WHERE ms.employee_id = e.id
                   AND (ms.year*100+ms.month) BETWEEN 202510 AND 202609) AS yr_rows
            FROM employees e WHERE e.school_id = $sid")->fetchAll(PDO::FETCH_ASSOC) as $e) {
            $byNameAll[caisseNameNorm($e['first_name_ar'] . ' ' . $e['last_name_ar'])][] = $e;
        }
        foreach ($REMOVE as [$fn,$ln]) {
            foreach ($byNameAll[caisseNameNorm($fn . ' ' . $ln)] ?? [] as $e) {
                if (!in_array($e['employee_type'], ['enseignant_contractuel','employe'], true)) continue; // الملاك محميّون
                if ((int)$e['yr_rows'] === 0) continue;
                $id = (int)$e['id'];
                $subj = $db->query("SELECT COALESCE(SUM(cnss_amount_lbp),0)+COALESCE(SUM(income_tax_lbp),0)
                    FROM monthly_salaries WHERE employee_id=$id AND (year*100+month) BETWEEN 202510 AND 202609")->fetchColumn();
                if ((float)$subj != 0.0) { $skipRem[] = "$fn $ln#$id"; continue; } // خاضع ⇒ ليس هدف المحي
                $db->exec("INSERT IGNORE INTO _ms_bk_najat20260827 SELECT * FROM monthly_salaries
                           WHERE employee_id=$id AND (year*100+month) BETWEEN 202510 AND 202609");
                $removedRows += (int)$db->exec("DELETE FROM monthly_salaries
                           WHERE employee_id=$id AND (year*100+month) BETWEEN 202510 AND 202609");
            }
        }
        setSetting('heal_najat_sheet_20260827', 'done: fixed=' . $fixed . ' removedRows=' . $removedRows
            . ($miss ? ' miss=' . implode('؛', $miss) : '')
            . ($skipRem ? ' skipRem=' . implode('؛', $skipRem) : ''));
    } catch (Throwable $e) { /* لا تكسر الصفحة */ }
}

/**
 * 🔘 شفاء ذاتي مرّة واحدة (2026-08-27): «طفي» — بأمر المستخدم بعد مطابقة كشفَي النجاة:
 * مفتاح «تنزيل الأولاد بالضريبة» (grant_children_addition) يُطفأ عند ديانا شرو وكارين
 * السكاف (متعاقدتا سيدة النجاة) — كان مضوّى من قراءة إخراجات القيد بآب، وكشف 2025-2026
 * المدفوع يعطيهما تنزيل العازب فقط، فبقراره يبقى مطفأً للسنين الآتية أيضاً حتى يضويه هو.
 * (أولادهما المؤرَّخون بemployee_children باقون — التضوية لاحقاً تعيد كل شيء.)
 */
function healNajatGcaOff20260827() {
    try {
        if (getSetting('heal_najat_gca_off_20260827', '') !== '') return;
        $db = getDB();
        $sid = $db->query("SELECT id FROM schools WHERE name_ar LIKE 'مدرسة سيدة النجاة%' AND is_deleted=0 LIMIT 1")->fetchColumn();
        if (!$sid) return;
        $sid = (int)$sid;
        $done = [];
        foreach ([['ديانا', 'شرو'], ['كارين', 'السكاف']] as [$fn, $ln]) {
            $st = $db->prepare("SELECT e.id,
                    (SELECT COUNT(*) FROM monthly_salaries ms WHERE ms.employee_id = e.id
                       AND (ms.year*100+ms.month) BETWEEN 202510 AND 202609) yr
                FROM employees e
                WHERE e.school_id = $sid AND e.is_deleted = 0 AND e.employee_type = 'enseignant_contractuel'
                  AND e.first_name_ar LIKE ? AND e.last_name_ar LIKE ?
                ORDER BY yr DESC LIMIT 1");
            $st->execute([$fn . '%', '%' . $ln . '%']);
            $id = (int)$st->fetchColumn();
            if (!$id) continue;
            $db->exec("UPDATE employees SET grant_children_addition = 0 WHERE id = $id");
            // أي سنين لاحقة مخزّنة تُعاد على المفتاح الجديد (2025-2026 المطابقة للكشف لا تتأثر
            // — أساسهما صفر بالإعداد فمسار إعادة الحساب يركّب العلاوات فقط ولا يمسّ الضريبة المخزّنة)
            try { recalcEmployeeYear($id, null); } catch (Throwable $ex) {}
            $done[] = "$fn $ln=$id";
        }
        setSetting('heal_najat_gca_off_20260827', 'done: ' . implode('؛', $done));
    } catch (Throwable $e) { /* لا تكسر الصفحة */ }
}

/**
 * 🏫 شفاء تكميلي (2026-08-27 مساءً — «شوف بل p1 في عنا باميلا نضور وينها عندك»):
 * الشفاء الأول يعدّل الأشهر الموجودة فقط — وطلع أونلاين موظفون من كشفَي النجاة **بلا أي
 * شهر مخزَّن أصلاً** (باميلا نضّور: ملفها موجود لكن استيراد حزيران ما وصلها أونلاين).
 * هذا الشفاء يخلق الأشهر الناقصة لأي اسم من الكشفين بقيم الكشف نفسها (مدفوعة كسنته
 * المدفوعة)، بسعر صرف صف زميل بنفس الشهر، ويضمن فئته وعلاواته (سلفة/نقل) وعلم تنزيله.
 * آمن للإعادة: لا يلمس شهراً موجوداً.
 */
function healNajatSheetFill20260827() {
    try {
        if (getSetting('heal_najat_sheet_fill_20260827', '') !== '') return;
        $db = getDB();
        $sid = $db->query("SELECT id FROM schools WHERE name_ar LIKE 'مدرسة سيدة النجاة%' AND is_deleted=0 LIMIT 1")->fetchColumn();
        if (!$sid) return;
        $sid = (int)$sid;
        $emps = $db->query("SELECT e.id, e.employee_type, e.first_name_ar, e.last_name_ar,
                (SELECT COUNT(*) FROM monthly_salaries ms WHERE ms.employee_id = e.id
                   AND (ms.year*100+ms.month) BETWEEN 202510 AND 202609) AS yr_rows
            FROM employees e WHERE e.school_id = $sid AND e.is_deleted = 0")->fetchAll(PDO::FETCH_ASSOC);
        $byName = [];
        foreach ($emps as $e) $byName[caisseNameNorm($e['first_name_ar'] . ' ' . $e['last_name_ar'])][] = $e;
        $resolve = function ($fn, $ln) use ($byName) {
            $c = $byName[caisseNameNorm($fn . ' ' . $ln)] ?? [];
            if (!$c) return null;
            usort($c, fn($a, $b) => (int)$b['yr_rows'] <=> (int)$a['yr_rows']);
            return $c[0];
        };
        $ins = $db->prepare("INSERT INTO monthly_salaries (
                employee_id, school_id, month, year, school_year, grade_at_month,
                base_salary_lbp, echelon_value_lbp, base_plus_echelon_lbp,
                extra_lbp, prime_fixe_lbp, aide_complementaire_lbp, transport_complement_lbp,
                echelon_to_caisse_lbp, caisse_amount_lbp, eoc_grade_lbp, cnss_amount_lbp,
                taxable_base_lbp, income_tax_lbp, total_retenues_lbp,
                net_salary_lbp, family_allowance_lbp, transport_lbp, total_due_lbp,
                exchange_rate, net_salary_usd, total_due_usd,
                school_cnss_8_lbp, school_eoc_6_lbp, school_family_comp_6_lbp, school_end_of_service_8_5_lbp,
                is_calculated, is_paid, calculated_at
            ) VALUES (?,?,?,?, '2025-2026', 1, ?,0,?, 0,?,0,?, 0,0,0,?, ?,?,?, ?,0,?,?, ?,?,?, ?,0,?,?, 1,1,NOW())");
        $added = 0; $log = [];
        $allMonths = [[10,2025],[11,2025],[12,2025],[1,2026],[2,2026],[3,2026],[4,2026],[5,2026],[6,2026],[7,2026],[8,2026],[9,2026]];
        foreach (najatSheet20260827Spec() as [$fn,$ln,$type,$base,$prime,$tb,$tax,$cnss,$ret,$net,$tr,$due,$m1,$m2,$afd]) {
            $e = $resolve($fn, $ln);
            if (!$e) { $log[] = "غايب: $fn $ln"; continue; }
            $id = (int)$e['id'];
            $have = array_map('intval', $db->query("SELECT year*100+month FROM monthly_salaries
                WHERE employee_id=$id AND (year*100+month) BETWEEN $m1 AND $m2")->fetchAll(PDO::FETCH_COLUMN));
            $isEmp = ($type === 'employe');
            $addedThis = 0;
            foreach ($allMonths as [$m, $y]) {
                $ym = $y * 100 + $m;
                if ($ym < $m1 || $ym > $m2 || in_array($ym, $have, true)) continue;
                $rate = (float)$db->query("SELECT ms.exchange_rate FROM monthly_salaries ms
                    JOIN employees e2 ON e2.id = ms.employee_id
                    WHERE e2.school_id=$sid AND ms.year=$y AND ms.month=$m AND ms.exchange_rate>0 LIMIT 1")->fetchColumn();
                if ($rate <= 0) $rate = (float)getSetting('default_exchange_rate', 89500);
                $ins->execute([$id,$sid,$m,$y, $base,$base, $prime,$tr, $cnss, $tb,$tax,$ret, $net,$tr,$due,
                    $rate, round($net/$rate,2), round($due/$rate,2),
                    (int)round($tb*0.08), $isEmp ? (int)round($tb*0.06) : 0, $isEmp ? (int)round($tb*0.085) : 0]);
                $added++; $addedThis++;
            }
            if ($addedThis) {
                $log[] = "$fn $ln+$addedThis";
                // ملفه وعلاواته (كان قد فاته الشفاء الأول لغياب صفوفه)
                // 📅 (2026-11-02) مَن ترسّم بـ1/10/2026 فصاعداً (باميلا نضّور) لا يُرجَع متعاقداً — الكشف يصف فئته بتشرين 2025 لا اليوم
                $db->exec("UPDATE employees SET employee_type='" . $type . "', apply_family_deduction=" . (int)$afd . " WHERE id=$id AND NOT (employee_type='enseignant_titulaire' AND COALESCE(titularization_date,'1900-01-01') >= '2026-10-01')");
                foreach ([['prime_fixe', $prime, !$isEmp], ['transport_complement', $tr, true]] as [$bt, $amt, $want]) {
                    if (!$want || $amt <= 0) continue;
                    $c = (int)$db->query("SELECT COUNT(*) FROM employee_bonuses WHERE employee_id=$id
                        AND bonus_type='$bt' AND school_year='2025-2026'")->fetchColumn();
                    if ($c) {
                        $db->prepare("UPDATE employee_bonuses SET amount=?, value_type='amount', currency='LBP'
                            WHERE employee_id=? AND bonus_type=? AND school_year='2025-2026'")->execute([$amt, $id, $bt]);
                    } else {
                        $db->prepare("INSERT INTO employee_bonuses (employee_id, bonus_type, period_number, school_year,
                            amount, value_type, currency, start_month, end_month, is_active)
                            VALUES (?,?,1,'2025-2026',?,'amount','LBP',NULL,NULL,1)")->execute([$id, $bt, $amt]);
                    }
                }
            }
        }
        setSetting('heal_najat_sheet_fill_20260827', 'done: added=' . $added . ($log ? ' | ' . implode('؛', $log) : ''));
    } catch (Throwable $e) { /* لا تكسر الصفحة */ }
}

/**
 * 🏫 (نسخة ثانية مشخِّصة — 2026-08-27 مساءً): الشفاء التكميلي الأول اشتغل محلياً لكن
 * باميلا نضّور بقيت بلا أشهر أونلاين والخطأ ينبلع بالـcatch الصامت. هذه النسخة:
 * تعيد نفس منطق خلق الأشهر الناقصة + تلتقط أي خطأ (لكل شخص ولكل شهر) وتسجّله
 * نصاً في فلاغ الإعدادات ليُقرأ من بطاقة «حالة الشفاءات» بصفحة فحص الصحة،
 * + مطابقة احتياطية بالاسم الفرنسي إن غاب العربي.
 */
function healNajatSheetFill2_20260827() {
    try {
        if (getSetting('heal_najat_sheet_fill2_20260827', '') !== '') return;
        $db = getDB();
        $sid = $db->query("SELECT id FROM schools WHERE name_ar LIKE 'مدرسة سيدة النجاة%' AND is_deleted=0 LIMIT 1")->fetchColumn();
        if (!$sid) return;
        $sid = (int)$sid;
        $err = []; $added = 0; $log = [];
        $emps = $db->query("SELECT e.id, e.first_name_ar, e.last_name_ar, e.first_name_fr, e.last_name_fr,
                (SELECT COUNT(*) FROM monthly_salaries ms WHERE ms.employee_id = e.id
                   AND (ms.year*100+ms.month) BETWEEN 202510 AND 202609) AS yr_rows
            FROM employees e WHERE e.school_id = $sid AND e.is_deleted = 0")->fetchAll(PDO::FETCH_ASSOC);
        $byName = [];
        foreach ($emps as $e) $byName[caisseNameNorm($e['first_name_ar'] . ' ' . $e['last_name_ar'])][] = $e;
        $FR = ['باميلا نضّور' => ['pam', 'addour']]; // احتياط فرنسي لمن قد يختلف رسم اسمه العربي
        $allMonths = [[10,2025],[11,2025],[12,2025],[1,2026],[2,2026],[3,2026],[4,2026],[5,2026],[6,2026],[7,2026],[8,2026],[9,2026]];
        $ins = $db->prepare("INSERT INTO monthly_salaries (
                employee_id, school_id, month, year, school_year, grade_at_month,
                base_salary_lbp, echelon_value_lbp, base_plus_echelon_lbp,
                extra_lbp, prime_fixe_lbp, aide_complementaire_lbp, transport_complement_lbp,
                echelon_to_caisse_lbp, caisse_amount_lbp, eoc_grade_lbp, cnss_amount_lbp,
                taxable_base_lbp, income_tax_lbp, total_retenues_lbp,
                net_salary_lbp, family_allowance_lbp, transport_lbp, total_due_lbp,
                exchange_rate, net_salary_usd, total_due_usd,
                school_cnss_8_lbp, school_eoc_6_lbp, school_family_comp_6_lbp, school_end_of_service_8_5_lbp,
                is_calculated, is_paid, calculated_at
            ) VALUES (?,?,?,?, '2025-2026', 1, ?,0,?, 0,?,0,?, 0,0,0,?, ?,?,?, ?,0,?,?, ?,?,?, ?,0,?,?, 1,1,NOW())");
        foreach (najatSheet20260827Spec() as [$fn,$ln,$type,$base,$prime,$tb,$tax,$cnss,$ret,$net,$tr,$due,$m1,$m2,$afd]) {
            try {
                $c = $byName[caisseNameNorm($fn . ' ' . $ln)] ?? [];
                usort($c, fn($a, $b) => (int)$b['yr_rows'] <=> (int)$a['yr_rows']);
                $e = $c[0] ?? null;
                if (!$e && isset($FR[$fn . ' ' . $ln])) {
                    [$f1, $l1] = $FR[$fn . ' ' . $ln];
                    foreach ($emps as $cand) {
                        if (stripos((string)$cand['first_name_fr'], $f1) === 0 && stripos((string)$cand['last_name_fr'], $l1) !== false) { $e = $cand; break; }
                    }
                }
                if (!$e) { $err[] = "غايب: $fn $ln"; continue; }
                $id = (int)$e['id'];
                $have = array_map('intval', $db->query("SELECT year*100+month FROM monthly_salaries
                    WHERE employee_id=$id AND (year*100+month) BETWEEN $m1 AND $m2")->fetchAll(PDO::FETCH_COLUMN));
                $isEmp = ($type === 'employe');
                $addedThis = 0;
                foreach ($allMonths as [$m, $y]) {
                    $ym = $y * 100 + $m;
                    if ($ym < $m1 || $ym > $m2 || in_array($ym, $have, true)) continue;
                    try {
                        $rate = (float)$db->query("SELECT ms.exchange_rate FROM monthly_salaries ms
                            JOIN employees e2 ON e2.id = ms.employee_id
                            WHERE e2.school_id=$sid AND ms.year=$y AND ms.month=$m AND ms.exchange_rate>0 LIMIT 1")->fetchColumn();
                        if ($rate <= 0) $rate = (float)getSetting('default_exchange_rate', 89500);
                        $ins->execute([$id,$sid,$m,$y, $base,$base, $prime,$tr, $cnss, $tb,$tax,$ret, $net,$tr,$due,
                            $rate, round($net/$rate,2), round($due/$rate,2),
                            (int)round($tb*0.08), $isEmp ? (int)round($tb*0.06) : 0, $isEmp ? (int)round($tb*0.085) : 0]);
                        $added++; $addedThis++;
                    } catch (Throwable $exM) { $err[] = "$fn $ln $ym: " . mb_substr($exM->getMessage(), 0, 160); }
                }
                if ($addedThis) {
                    $log[] = "$fn $ln#$id+$addedThis";
                    $db->exec("UPDATE employees SET employee_type='" . $type . "', apply_family_deduction=" . (int)$afd . " WHERE id=$id");
                    foreach ([['prime_fixe', $prime, !$isEmp], ['transport_complement', $tr, true]] as [$bt, $amt, $want]) {
                        if (!$want || $amt <= 0) continue;
                        $cB = (int)$db->query("SELECT COUNT(*) FROM employee_bonuses WHERE employee_id=$id
                            AND bonus_type='$bt' AND school_year='2025-2026'")->fetchColumn();
                        if ($cB) {
                            $db->prepare("UPDATE employee_bonuses SET amount=?, value_type='amount', currency='LBP'
                                WHERE employee_id=? AND bonus_type=? AND school_year='2025-2026'")->execute([$amt, $id, $bt]);
                        } else {
                            $db->prepare("INSERT INTO employee_bonuses (employee_id, bonus_type, period_number, school_year,
                                amount, value_type, currency, start_month, end_month, is_active)
                                VALUES (?,?,1,'2025-2026',?,'amount','LBP',NULL,NULL,1)")->execute([$id, $bt, $amt]);
                        }
                    }
                }
            } catch (Throwable $exP) { $err[] = "$fn $ln: " . mb_substr($exP->getMessage(), 0, 200); }
        }
        setSetting('heal_najat_sheet_fill2_20260827', 'done: added=' . $added
            . ($log ? ' | ' . implode('؛', $log) : '')
            . ($err ? ' | أخطاء: ' . implode(' ؛؛ ', $err) : ''));
    } catch (Throwable $e) {
        try { setSetting('heal_najat_sheet_fill2_err', mb_substr($e->getMessage(), 0, 400)); } catch (Throwable $e2) {}
    }
}

/**
 * 🧹 شفاء ذاتي مرّة واحدة (2026-08-27 مساءً): باميلا نضّور (النجاة) كانت مختفية من كل
 * الكشوف أونلاين رغم زرع أشهرها — السبب: ملفها الأونلاين فيه تواريخ ترك 2024-01-12
 * بالحقول الثلاثة، وهي **قبل تاريخ دخولها 2024-10-01** (خردة إدخال) وتناقض كشف
 * المستخدم الذي يثبت أنها تعمل كل 2025-2026. يمسح تواريخ الترك الأقدم من الدخول
 * (لأي موظف بهذه الحالة المستحيلة بالنجاة) فيعود الظهور بالكشوف.
 */
function healNajatPamelaLeft20260827() {
    try {
        if (getSetting('heal_najat_pamela_left_20260827', '') !== '') return;
        $db = getDB();
        $sid = $db->query("SELECT id FROM schools WHERE name_ar LIKE 'مدرسة سيدة النجاة%' AND is_deleted=0 LIMIT 1")->fetchColumn();
        if (!$sid) return;
        $sid = (int)$sid;
        // ترك أقدم من الدخول = حالة مستحيلة (خردة) — تُمسح الثلاثة معاً لمن كلُّ تواريخ تركه المسجّلة قبل دخوله
        $ids = $db->query("SELECT id FROM employees WHERE school_id=$sid AND is_deleted=0 AND hire_date IS NOT NULL
            AND COALESCE(left_date_cnss, left_date_finance, left_date_eoc) IS NOT NULL
            AND COALESCE(left_date_cnss, '9999-12-31') < hire_date
            AND COALESCE(left_date_finance, '9999-12-31') < hire_date
            AND COALESCE(left_date_eoc, '9999-12-31') < hire_date")->fetchAll(PDO::FETCH_COLUMN);
        foreach ($ids as $id) {
            $db->exec("UPDATE employees SET left_date_all=NULL, left_date_cnss=NULL, left_date_finance=NULL, left_date_eoc=NULL WHERE id=" . (int)$id);
        }
        setSetting('heal_najat_pamela_left_20260827', 'done: cleared=' . count($ids) . ($ids ? ' (ids ' . implode('،', $ids) . ')' : ''));
    } catch (Throwable $e) { /* لا تكسر الصفحة */ }
}

/**
 * 🏫 شفاء ذاتي مرّة واحدة (2026-08-27 مساءً): تدقيق ملاك ثانوية السيدة-عبرا على كشفَي
 * البرنامج القديم (تشرين الأول 2025-2026، 131 ملاكاً خاضعاً — p1..p9) كشف 102/131 مطابقين
 * بالمليم، وبقرار المستخدم الصريح تُصلَّح حالتان فقط + تحويل فئة لاثنتين (الباقي بلا مسّ):
 *  - ريتا مارون حليحل: سلفة غلائها عندنا 138م = سلفة ريتا «يوسف» حليحل (تشابه أسماء
 *    بالاستيراد) — الصحيح من كشفه: سلفة 80م وصافي 73,710,954 (سطر 59).
 *  - ماريا الياس حليحل: سلفتها عندنا صفر (صافي 1,205,750!) — الصحيح: سلفة 53م وصافي
 *    49,160,000 (سطر 99). وهي وماريا سمير شخصان حقيقيان (كلتاهما على كشفه).
 *  - فيوليت جميل الحمصي وتريز جوزيف حبقوق: قال «هودي اساتذة تعاقد» ⇒ فئتهما تتحول
 *    enseignant_contractuel («حوّلهن متعاقدات هلق») — أرقامهما المخزّنة لا تُمسّ
 *    حتى يرسل كشف متعاقدي عبرا.
 * المطابقة بالاسم الثلاثي المطبَّع (ريتا/ماريا لكل منهما شبيهة اسم بالمدرسة!) والصفوف
 * المعدَّلة تُنسخ أولاً إلى جدول الاسترجاع _ms_bk_abra20260827.
 */
function healAbraFixes20260827() {
    try {
        if (getSetting('heal_abra_fixes_20260827', '') !== '') return;
        $db = getDB();
        $sid = $db->query("SELECT id FROM schools WHERE name_ar LIKE 'مدرسة ثانوية السيدة%' AND is_deleted=0 LIMIT 1")->fetchColumn();
        if (!$sid) return;
        $sid = (int)$sid;
        $db->exec("CREATE TABLE IF NOT EXISTS _ms_bk_abra20260827 LIKE monthly_salaries");
        $trio = [];
        foreach ($db->query("SELECT id, employee_type, first_name_ar, COALESCE(father_name_ar,'') fa, last_name_ar
                FROM employees WHERE school_id=$sid AND is_deleted=0")->fetchAll(PDO::FETCH_ASSOC) as $e) {
            $trio[caisseNameNorm($e['first_name_ar'] . ' ' . $e['fa'] . ' ' . $e['last_name_ar'])][] = $e;
        }
        $one = function ($name) use ($trio) {
            $c = $trio[caisseNameNorm($name)] ?? [];
            return count($c) === 1 ? $c[0] : null; // الاسم الثلاثي يجب أن يكون وحيداً
        };
        // [الاسم الثلاثي => قيم كشفه: base, ech, prime, e2c/eocg, caisse, cnss, tb, tax, ret, net, tr, due, cn8, eoc6]
        $FIX = [
            'ريتا مارون حليحل'  => [2085000, 0,     80000000, 0,     4925100, 2462550, 77159900, 986396, 8374046, 73710954, 9000000, 82710954, 6566800, 4925100],
            'ماريا الياس حليحل' => [1325000, 50000, 53000000, 50000, 3262500, 1631250, 51062500, 271250, 5215000, 49160000, 9000000, 58160000, 4350000, 3262500],
        ];
        $done = [];
        $upd = $db->prepare("UPDATE monthly_salaries SET
                base_salary_lbp=?, echelon_value_lbp=?, base_plus_echelon_lbp=?,
                prime_fixe_lbp=?, transport_complement_lbp=?, echelon_to_caisse_lbp=?, eoc_grade_lbp=?,
                caisse_amount_lbp=?, cnss_amount_lbp=?, taxable_base_lbp=?, income_tax_lbp=?,
                total_retenues_lbp=?, net_salary_lbp=?, transport_lbp=?, total_due_lbp=?,
                school_cnss_8_lbp=?, school_eoc_6_lbp=?,
                net_salary_usd = IF(exchange_rate>0, ROUND(?/exchange_rate,2), net_salary_usd),
                total_due_usd  = IF(exchange_rate>0, ROUND(?/exchange_rate,2), total_due_usd)
            WHERE employee_id=? AND (year*100+month) BETWEEN 202510 AND 202609");
        foreach ($FIX as $name => [$base,$ech,$prime,$ded,$caisse,$cnss,$tb,$tax,$ret,$net,$tr,$due,$cn8,$eoc6]) {
            $e = $one($name);
            if (!$e) { $done[] = "غايب/ملتبس: $name"; continue; }
            $id = (int)$e['id'];
            $db->exec("INSERT IGNORE INTO _ms_bk_abra20260827 SELECT * FROM monthly_salaries
                       WHERE employee_id=$id AND (year*100+month) BETWEEN 202510 AND 202609");
            $upd->execute([$base,$ech,$base+$ech, $prime,$tr,$ded,$ded, $caisse,$cnss,$tb,$tax, $ret,$net,$tr,$due, $cn8,$eoc6, $net,$due, $id]);
            // سلفة الغلاء بسجل العلاوات = رقم الكشف
            $c = (int)$db->query("SELECT COUNT(*) FROM employee_bonuses WHERE employee_id=$id
                AND bonus_type='prime_fixe' AND school_year='2025-2026'")->fetchColumn();
            if ($c) {
                $db->prepare("UPDATE employee_bonuses SET amount=?, value_type='amount', currency='LBP'
                    WHERE employee_id=? AND bonus_type='prime_fixe' AND school_year='2025-2026'")->execute([$prime, $id]);
            } else {
                $db->prepare("INSERT INTO employee_bonuses (employee_id, bonus_type, period_number, school_year,
                    amount, value_type, currency, start_month, end_month, is_active)
                    VALUES (?,'prime_fixe',1,'2025-2026',?,'amount','LBP',NULL,NULL,1)")->execute([$id, $prime]);
            }
            $done[] = "$name=$id";
        }
        // فيوليت وتريز: «هودي اساتذة تعاقد» — تحويل الفئة فقط، الأرقام كما هي
        foreach (['فيوليت جميل الحمصي', 'تريز جوزيف حبقوق'] as $name) {
            $e = $one($name);
            if (!$e) { $done[] = "غايب/ملتبس: $name"; continue; }
            $db->exec("UPDATE employees SET employee_type='enseignant_contractuel' WHERE id=" . (int)$e['id']);
            $done[] = $name . '⇒متعاقد';
        }
        setSetting('heal_abra_fixes_20260827', 'done: ' . implode('؛', $done));
    } catch (Throwable $e) { /* لا تكسر الصفحة */ }
}

/**
 * 🏫 شفاء ذاتي مرّة واحدة (2026-08-27 مساءً): متعاقدو وموظفو عبرا الخاضعون على كشفه
 * (a1..a4 — تشرين الأول 2025-2026: 24 متعاقداً + 28 موظفاً): كل الـ52 طلعوا مطابقين
 * بالصافي والنقل بالمليم. بقراره الصريح («صحح» + «شيل غير الخاضعين متل النجاة»):
 *  - فيوليت الحمصي وتريز حبقوق: تصحيح تقسيم الأساسي/السلفة فقط على كشفه (تريز
 *    2,600,000+100م · فيوليت 2,225,000+78م) — المجموع والصافي لا يتغيّران، والتعديل
 *    يصيب فقط الأشهر التي مجموعها = مجموع الكشف (صمّام أمان لاختلاف تقسيم بعض الأشهر).
 *  - حذف أشهر 2025-2026 لغير الخاضعين الـ11 الزائدين عن الكشف (ضمان+ضريبة=0 بكل
 *    السنة — شرط حماية لا يمسّ خاضعاً) مع نسخ للصفوف في _ms_bk_abra20260827.
 *  - تينا شربل ايوب (خاضعة، دخلت 1/11/2025) تبقى — ويُحذف صف تشرين الوهمي
 *    عندها (نقل بلا راتب، غير مدفوع) كنمط جيسيكا كنعان بالنجاة.
 */
function healAbraCw20260827() {
    try {
        if (getSetting('heal_abra_cw_20260827', '') !== '') return;
        $db = getDB();
        $sid = $db->query("SELECT id FROM schools WHERE name_ar LIKE 'مدرسة ثانوية السيدة%' AND is_deleted=0 LIMIT 1")->fetchColumn();
        if (!$sid) return;
        $sid = (int)$sid;
        $db->exec("CREATE TABLE IF NOT EXISTS _ms_bk_abra20260827 LIKE monthly_salaries");
        $byName = [];
        foreach ($db->query("SELECT e.id, e.employee_type, e.first_name_ar, e.last_name_ar,
                (SELECT COUNT(*) FROM monthly_salaries ms WHERE ms.employee_id = e.id
                   AND (ms.year*100+ms.month) BETWEEN 202510 AND 202609) AS yr_rows
            FROM employees e WHERE e.school_id = $sid")->fetchAll(PDO::FETCH_ASSOC) as $e) {
            $byName[caisseNameNorm($e['first_name_ar'] . ' ' . $e['last_name_ar'])][] = $e;
        }
        $done = [];
        // (١) تقسيم فيوليت وتريز على الكشف — الأشهر التي مجموعها مطابق فقط
        $SPLIT = [
            'فيوليت الحمصي' => [2225000, 78000000],
            'تريز حبقوق'    => [2600000, 100000000],
        ];
        foreach ($SPLIT as $name => [$base, $prime]) {
            $cands = array_values(array_filter($byName[caisseNameNorm($name)] ?? [], fn($x) => (int)$x['yr_rows'] > 0));
            if (count($cands) !== 1) { $done[] = "تقسيم $name: غايب/ملتبس"; continue; }
            $id = (int)$cands[0]['id'];
            $db->exec("INSERT IGNORE INTO _ms_bk_abra20260827 SELECT * FROM monthly_salaries
                       WHERE employee_id=$id AND (year*100+month) BETWEEN 202510 AND 202609");
            $st = $db->prepare("UPDATE monthly_salaries SET base_salary_lbp=?, echelon_value_lbp=0,
                    base_plus_echelon_lbp=?, prime_fixe_lbp=?, echelon_to_caisse_lbp=0, eoc_grade_lbp=0
                WHERE employee_id=? AND (year*100+month) BETWEEN 202510 AND 202609
                  AND (base_plus_echelon_lbp + prime_fixe_lbp) = ?");
            $st->execute([$base, $base, $prime, $id, $base + $prime]);
            $db->prepare("UPDATE employee_bonuses SET amount=?, value_type='amount', currency='LBP'
                WHERE employee_id=? AND bonus_type='prime_fixe' AND school_year='2025-2026'")->execute([$prime, $id]);
            $done[] = "تقسيم $name=$id (أشهر " . $st->rowCount() . ")";
        }
        // (٢) غير الخاضعين الزائدون عن كشفه — بأمره «شيل غير الخاضعين متل النجاة»
        $REMOVE = [['بلال','اسعد'],['مرسال','سلوم'],['جورج','خلف'],['وليد','حليحل'],['جان','الياس داود'],
                   ['جوزيف','الاسمر'],['منى','حليحل'],['جوزيف','بولس'],['سهام','حليحل'],['جومانا','متى'],['ويلده','عيد']];
        $removed = 0; $skip = [];
        foreach ($REMOVE as [$fn, $ln]) {
            foreach ($byName[caisseNameNorm($fn . ' ' . $ln)] ?? [] as $e) {
                if (!in_array($e['employee_type'], ['enseignant_contractuel','employe'], true)) continue; // الملاك محميّون
                if ((int)$e['yr_rows'] === 0) continue;
                $id = (int)$e['id'];
                $subj = $db->query("SELECT COALESCE(SUM(cnss_amount_lbp),0)+COALESCE(SUM(income_tax_lbp),0)
                    FROM monthly_salaries WHERE employee_id=$id AND (year*100+month) BETWEEN 202510 AND 202609")->fetchColumn();
                if ((float)$subj != 0.0) { $skip[] = "$fn $ln#$id"; continue; } // خاضع ⇒ لا يُمسّ
                $db->exec("INSERT IGNORE INTO _ms_bk_abra20260827 SELECT * FROM monthly_salaries
                           WHERE employee_id=$id AND (year*100+month) BETWEEN 202510 AND 202609");
                $removed += (int)$db->exec("DELETE FROM monthly_salaries
                           WHERE employee_id=$id AND (year*100+month) BETWEEN 202510 AND 202609");
            }
        }
        // (٣) صف تشرين الوهمي عند تينا ايوب (نقل بلا راتب، غير مدفوع) — تبقى هي من 1/11
        foreach ($byName[caisseNameNorm('تينا ايوب')] ?? [] as $e) {
            $id = (int)$e['id'];
            $db->exec("INSERT IGNORE INTO _ms_bk_abra20260827 SELECT * FROM monthly_salaries
                       WHERE employee_id=$id AND year=2025 AND month=10 AND net_salary_lbp=0 AND is_paid=0");
            $db->exec("DELETE FROM monthly_salaries WHERE employee_id=$id AND year=2025 AND month=10 AND net_salary_lbp=0 AND is_paid=0");
        }
        setSetting('heal_abra_cw_20260827', 'done: ' . implode('؛', $done) . ' | removedRows=' . $removed
            . ($skip ? ' skip=' . implode('؛', $skip) : ''));
    } catch (Throwable $e) { /* لا تكسر الصفحة */ }
}

/**
 * 🧹 (نسخة ثانية — 2026-08-27 مساءً): بلال علي اسعد وجوزيف بولس بولس (عبرا) صفوفهما
 * **أونلاين** «خاضعة» بداتا قديمة منحرفة عن المحلي (ضمان وضريبة وأرقام مختلفة) فحماهما
 * صمّام subject=0 في الشفاء الأول — لكنهما ليسا على كشف الخاضعين الرسمي (24 متعاقداً
 * الذي طابقناه بالمليم) والمستخدم أمر صراحة بشيل أسمائهما («شيل غير الخاضعين متل
 * النجاة») ⇒ حذف صفوف 2025-2026 لهذين الاسمين تحديداً بلا صمّام الخضوع، مع النسخ
 * إلى _ms_bk_abra20260827 — النطاق متعاقد/موظف حصراً (الملاك محميّون).
 */
function healAbraCw2_20260827() {
    try {
        if (getSetting('heal_abra_cw2_20260827', '') !== '') return;
        $db = getDB();
        $sid = $db->query("SELECT id FROM schools WHERE name_ar LIKE 'مدرسة ثانوية السيدة%' AND is_deleted=0 LIMIT 1")->fetchColumn();
        if (!$sid) return;
        $sid = (int)$sid;
        $db->exec("CREATE TABLE IF NOT EXISTS _ms_bk_abra20260827 LIKE monthly_salaries");
        $removed = 0; $who = [];
        foreach ([['بلال', 'اسعد'], ['جوزيف', 'بولس']] as [$fn, $ln]) {
            $st = $db->prepare("SELECT e.id FROM employees e
                WHERE e.school_id = $sid AND e.employee_type IN ('enseignant_contractuel','employe')
                  AND e.first_name_ar LIKE ? AND e.last_name_ar LIKE ?");
            $st->execute([$fn . '%', $ln . '%']);
            foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $id) {
                $id = (int)$id;
                if ($id === 1847) continue;   // 🛡️ (2026-11-02 قراره «تركهن، بعدين بحطّ الصفوف») جوزيف بولس: صفوفه لا تُمحى أبداً من هذا الشفاء
                $db->exec("INSERT IGNORE INTO _ms_bk_abra20260827 SELECT * FROM monthly_salaries
                           WHERE employee_id=$id AND (year*100+month) BETWEEN 202510 AND 202609");
                $n = (int)$db->exec("DELETE FROM monthly_salaries
                           WHERE employee_id=$id AND (year*100+month) BETWEEN 202510 AND 202609");
                if ($n) { $removed += $n; $who[] = "$fn $ln#$id-$n"; }
            }
        }
        setSetting('heal_abra_cw2_20260827', 'done: removedRows=' . $removed . ($who ? ' (' . implode('؛', $who) . ')' : ''));
    } catch (Throwable $e) { /* لا تكسر الصفحة */ }
}

/**
 * 🏫 شفاء ذاتي مرّة واحدة (2026-08-27 مساءً): متعاقدو وموظفو سيدة البشارة (الشوف/جون)
 * الخاضعون على كشفه («p1 شوف وصحح» — تشرين الأول 2025-2026: 7 متعاقدين + 4 موظفين):
 * الـ11 كلهم مطابقون بالمليم (بمن فيهم زهير يونس) — التصحيح الوحيد بنمط النجاة وعبرا
 * الذي قرّره: حذف أشهر 2025-2026 لغير الخاضعين الزائدين عن الكشف (ضمان+ضريبة=0 بكل
 * السنة): تغريد غدار + ادي فرنسيس + جوسلين مرعي + عماد ديب (ملف محذوف ناعماً 2026-08-06
 * وصفوفه بقيت يتيمة — الفهرس يشمل المحذوفين، درس مريم ريشا). النسخ إلى
 * _ms_bk_bechara20260827، والملاك محميّون، والخاضع لا يُمسّ.
 */
function healBecharaCw20260827() {
    try {
        if (getSetting('heal_bechara_cw_20260827', '') !== '') return;
        $db = getDB();
        $sid = $db->query("SELECT id FROM schools WHERE name_ar LIKE 'مدرسة سيدة البشارة%' AND is_deleted=0 LIMIT 1")->fetchColumn();
        if (!$sid) return;
        $sid = (int)$sid;
        $db->exec("CREATE TABLE IF NOT EXISTS _ms_bk_bechara20260827 LIKE monthly_salaries");
        $byName = [];
        foreach ($db->query("SELECT e.id, e.employee_type, e.first_name_ar, e.last_name_ar,
                (SELECT COUNT(*) FROM monthly_salaries ms WHERE ms.employee_id = e.id
                   AND (ms.year*100+ms.month) BETWEEN 202510 AND 202609) AS yr_rows
            FROM employees e WHERE e.school_id = $sid")->fetchAll(PDO::FETCH_ASSOC) as $e) {
            $byName[caisseNameNorm($e['first_name_ar'] . ' ' . $e['last_name_ar'])][] = $e;
        }
        $REMOVE = [['تغريد','غدار'], ['ادي','فرنسيس'], ['جوسلين','مرعي'], ['عماد','ديب']];
        $removed = 0; $skip = [];
        foreach ($REMOVE as [$fn, $ln]) {
            foreach ($byName[caisseNameNorm($fn . ' ' . $ln)] ?? [] as $e) {
                if (!in_array($e['employee_type'], ['enseignant_contractuel','employe'], true)) continue;
                if ((int)$e['yr_rows'] === 0) continue;
                $id = (int)$e['id'];
                $subj = $db->query("SELECT COALESCE(SUM(cnss_amount_lbp),0)+COALESCE(SUM(income_tax_lbp),0)
                    FROM monthly_salaries WHERE employee_id=$id AND (year*100+month) BETWEEN 202510 AND 202609")->fetchColumn();
                if ((float)$subj != 0.0) { $skip[] = "$fn $ln#$id"; continue; }
                $db->exec("INSERT IGNORE INTO _ms_bk_bechara20260827 SELECT * FROM monthly_salaries
                           WHERE employee_id=$id AND (year*100+month) BETWEEN 202510 AND 202609");
                $removed += (int)$db->exec("DELETE FROM monthly_salaries
                           WHERE employee_id=$id AND (year*100+month) BETWEEN 202510 AND 202609");
            }
        }
        setSetting('heal_bechara_cw_20260827', 'done: removedRows=' . $removed
            . ($skip ? ' skip=' . implode('؛', $skip) : ''));
    } catch (Throwable $e) { /* لا تكسر الصفحة */ }
}

/**
 * 🏫 شفاء ذاتي مرّة واحدة (2026-08-27 مساءً): متعاقدو وموظفو سيدة الانتقال (زحلة)
 * الخاضعون على كشفه («المتعاقد والموظف صحح» — تشرين الأول 2025-2026: 13 متعاقداً
 * + 4 موظفين، مجموع 762,850,410):
 *  - خمسة من متعاقدي الكشف كانوا عندنا «ملاك» خطأً: الماس جوزف فرح + سمير ملحم
 *    اعزان (بالكشف: اعران) + فاهمة جان سابا + لور جوزف مهنا + نوها فارس سيده ⇒
 *    تُحوَّل فئتهم متعاقداً وتُضبط كل أشهرهم بقيم الكشف المطلقة (سمير: ضريبته على
 *    تنزيله العائلي بالكشف 41,250,000 فصافيه 47,375,000 لا 47,300,000؛ والباقون
 *    كان فرقهم تقسيم الأساسي/السلفة فقط).
 *  - الباقون (8 متعاقدين + 4 موظفين، ومنهم دنيا جوزف فرح) مطابقون بالمليم — لا مسّ.
 *  - كلاريتا مساعد وبول نصرالله غير خاضعين (ضمان+ضريبة=0) وليسا على الكشف ⇒ تُحذف
 *    أشهرهما بنمط النجاة/عبرا/البشارة المقرَّر، مع النسخ إلى _ms_bk_entikal20260827.
 */
function healEntikalCw20260827() {
    try {
        if (getSetting('heal_entikal_cw_20260827', '') !== '') return;
        $db = getDB();
        $sid = $db->query("SELECT id FROM schools WHERE name_ar LIKE 'مدرسة سيدة الانتقال%' AND is_deleted=0 LIMIT 1")->fetchColumn();
        if (!$sid) return;
        $sid = (int)$sid;
        $db->exec("CREATE TABLE IF NOT EXISTS _ms_bk_entikal20260827 LIKE monthly_salaries");
        $byName = [];
        foreach ($db->query("SELECT e.id, e.employee_type, e.first_name_ar, e.last_name_ar,
                (SELECT COUNT(*) FROM monthly_salaries ms WHERE ms.employee_id = e.id
                   AND (ms.year*100+ms.month) BETWEEN 202510 AND 202609) AS yr_rows
            FROM employees e WHERE e.school_id = $sid AND e.is_deleted = 0")->fetchAll(PDO::FETCH_ASSOC) as $e) {
            $byName[caisseNameNorm($e['first_name_ar'] . ' ' . $e['last_name_ar'])][] = $e;
        }
        $resolve = function (array $namePairs) use ($byName) {
            foreach ($namePairs as [$fn, $ln]) {
                $c = $byName[caisseNameNorm($fn . ' ' . $ln)] ?? [];
                usort($c, fn($a, $b) => (int)$b['yr_rows'] <=> (int)$a['yr_rows']);
                if ($c && (int)$c[0]['yr_rows'] > 0) return $c[0];
            }
            return null;
        };
        // [أسماء المطابقة (مع بدائل الرسم)، أساسي، سلفة، خاضع، ضريبة، ضمان، محسومات، صافي، نقل، مستحق]
        $FIX = [
            [[['الماس','فرح'],['الياس','فرح']],  2600000, 62000000, 64600000, 542000, 1938000, 2480000, 62120000, 0,       62120000],
            [[['سمير','اعزان'],['سمير','اعران']], 2000000, 47000000, 49000000, 155000, 1470000, 1625000, 47375000, 9000000, 56375000],
            [[['فاهمة','سابا']],                 1550000, 36000000, 37550000, 1000,   1126500, 1127500, 36422500, 9000000, 45422500],
            [[['لور','مهنا']],                   1875000, 44000000, 45875000, 167500, 1376250, 1543750, 44331250, 9000000, 53331250],
            [[['نوها','سيده'],['توها','سيده']],  1450000, 34000000, 35450000, 0,      1063500, 1063500, 34386500, 7200000, 41586500],
        ];
        $upd = $db->prepare("UPDATE monthly_salaries SET
                base_salary_lbp=?, echelon_value_lbp=0, base_plus_echelon_lbp=?,
                extra_lbp=0, prime_fixe_lbp=?, aide_complementaire_lbp=0, transport_complement_lbp=?,
                echelon_to_caisse_lbp=0, caisse_amount_lbp=0, eoc_grade_lbp=0,
                cnss_amount_lbp=?, taxable_base_lbp=?, income_tax_lbp=?, total_retenues_lbp=?,
                net_salary_lbp=?, family_allowance_lbp=0, transport_lbp=?, total_due_lbp=?,
                school_cnss_8_lbp=?, school_eoc_6_lbp=0, school_family_comp_6_lbp=0, school_end_of_service_8_5_lbp=0,
                net_salary_usd = IF(exchange_rate>0, ROUND(?/exchange_rate,2), net_salary_usd),
                total_due_usd  = IF(exchange_rate>0, ROUND(?/exchange_rate,2), total_due_usd)
            WHERE employee_id=? AND (year*100+month) BETWEEN 202510 AND 202609");
        $done = [];
        foreach ($FIX as [$pairs, $base, $prime, $tb, $tax, $cnss, $ret, $net, $tr, $due]) {
            $e = $resolve($pairs);
            if (!$e) { $done[] = 'غايب: ' . $pairs[0][0] . ' ' . $pairs[0][1]; continue; }
            $id = (int)$e['id'];
            $db->exec("INSERT IGNORE INTO _ms_bk_entikal20260827 SELECT * FROM monthly_salaries
                       WHERE employee_id=$id AND (year*100+month) BETWEEN 202510 AND 202609");
            $upd->execute([$base, $base, $prime, $tr, $cnss, $tb, $tax, $ret, $net, $tr, $due,
                (int)round($tb * 0.08), $net, $due, $id]);
            $db->exec("UPDATE employees SET employee_type='enseignant_contractuel', apply_family_deduction=1 WHERE id=$id");
            // سلفة الغلاء والنقل بسجل العلاوات = أرقام الكشف
            foreach ([['prime_fixe', $prime], ['transport_complement', $tr]] as [$bt, $amt]) {
                if ($amt <= 0) {
                    $db->prepare("DELETE FROM employee_bonuses WHERE employee_id=? AND bonus_type=? AND school_year='2025-2026'")->execute([$id, $bt]);
                    continue;
                }
                $c = (int)$db->query("SELECT COUNT(*) FROM employee_bonuses WHERE employee_id=$id
                    AND bonus_type='$bt' AND school_year='2025-2026'")->fetchColumn();
                if ($c) {
                    $db->prepare("UPDATE employee_bonuses SET amount=?, value_type='amount', currency='LBP'
                        WHERE employee_id=? AND bonus_type=? AND school_year='2025-2026'")->execute([$amt, $id, $bt]);
                } else {
                    $db->prepare("INSERT INTO employee_bonuses (employee_id, bonus_type, period_number, school_year,
                        amount, value_type, currency, start_month, end_month, is_active)
                        VALUES (?,?,1,'2025-2026',?,'amount','LBP',NULL,NULL,1)")->execute([$id, $bt, $amt]);
                }
            }
            $done[] = $pairs[0][0] . ' ' . $pairs[0][1] . '=' . $id;
        }
        // غير الخاضعين الزائدون عن الكشف — بالنمط المقرَّر
        $removed = 0; $skip = [];
        foreach ([['كلاريتا','مساعد'], ['بول','نصرالله'], ['بول','نصراللّه']] as [$fn, $ln]) {
            foreach ($byName[caisseNameNorm($fn . ' ' . $ln)] ?? [] as $e) {
                if (!in_array($e['employee_type'], ['enseignant_contractuel','employe'], true)) continue;
                if ((int)$e['yr_rows'] === 0) continue;
                $id = (int)$e['id'];
                $subj = $db->query("SELECT COALESCE(SUM(cnss_amount_lbp),0)+COALESCE(SUM(income_tax_lbp),0)
                    FROM monthly_salaries WHERE employee_id=$id AND (year*100+month) BETWEEN 202510 AND 202609")->fetchColumn();
                if ((float)$subj != 0.0) { $skip[] = "$fn $ln#$id"; continue; }
                $db->exec("INSERT IGNORE INTO _ms_bk_entikal20260827 SELECT * FROM monthly_salaries
                           WHERE employee_id=$id AND (year*100+month) BETWEEN 202510 AND 202609");
                $removed += (int)$db->exec("DELETE FROM monthly_salaries
                           WHERE employee_id=$id AND (year*100+month) BETWEEN 202510 AND 202609");
            }
        }
        setSetting('heal_entikal_cw_20260827', 'done: ' . implode('؛', $done) . ' | removedRows=' . $removed
            . ($skip ? ' skip=' . implode('؛', $skip) : ''));
    } catch (Throwable $e) { /* لا تكسر الصفحة */ }
}

/**
 * 🏫 شفاء ذاتي مرّة واحدة (2026-08-27 مساءً): متعاقدو وموظفو سيدة النياح (زحلة)
 * الخاضعون على كشفه («تصحيح المتعاقد والموظف» — تشرين الأول 2025-2026: 4 متعاقدين
 * + موظفة، مجموع 293,326,600):
 *  - بياره روكس بوزيدان (بالكشف: بيساره بوريدان) كانت «ملاك» خطأً وأرقامها الإجمالية
 *    مطابقة أصلاً ⇒ تحويل الفئة متعاقدةً + ضبط تقسيم الأساسي/السلفة على الكشف
 *    (1,820,000 + 57,000,000) وتصفير أعمدة الدرجة.
 *  - ران رزق + روزالي زيتو + سعدى سيده + فادي حاتم مطابقون بالمليم — لا مسّ.
 *  - الزائدون الخمسة غير الخاضعين (ضمان+ضريبة=0): سعادة الاترم + فيفيان بطرس +
 *    اسبر منصور + ندى باصيل + زويا سمعان ⇒ تُحذف أشهرهم بالنمط المقرَّر، مع النسخ
 *    إلى _ms_bk_niyah20260827. (فيفيان شهرتها «.» فتُطابَق بالاسم والأب.)
 */
function healNiyahCw20260827() {
    try {
        if (getSetting('heal_niyah_cw_20260827', '') !== '') return;
        $db = getDB();
        $sid = $db->query("SELECT id FROM schools WHERE name_ar LIKE 'مدرسة سيدة النياح%' AND is_deleted=0 LIMIT 1")->fetchColumn();
        if (!$sid) return;
        $sid = (int)$sid;
        $db->exec("CREATE TABLE IF NOT EXISTS _ms_bk_niyah20260827 LIKE monthly_salaries");
        $byFL = []; $byFF = [];
        foreach ($db->query("SELECT e.id, e.employee_type, e.first_name_ar, COALESCE(e.father_name_ar,'') fa, e.last_name_ar,
                (SELECT COUNT(*) FROM monthly_salaries ms WHERE ms.employee_id = e.id
                   AND (ms.year*100+ms.month) BETWEEN 202510 AND 202609) AS yr_rows
            FROM employees e WHERE e.school_id = $sid AND e.is_deleted = 0")->fetchAll(PDO::FETCH_ASSOC) as $e) {
            $byFL[caisseNameNorm($e['first_name_ar'] . ' ' . $e['last_name_ar'])][] = $e;
            $byFF[caisseNameNorm($e['first_name_ar'] . ' ' . $e['fa'])][] = $e;
        }
        $pick = function (array $c) { usort($c, fn($a, $b) => (int)$b['yr_rows'] <=> (int)$a['yr_rows']); return $c[0] ?? null; };
        // (١) بياره ⇒ متعاقدة بقيم كشفه المطلقة
        $b = null;
        foreach ([['بياره','بوزيدان'], ['بيساره','بوريدان'], ['بيساره','بوزيدان'], ['بياره','بوريدان']] as [$fn, $ln]) {
            $c = array_filter($byFL[caisseNameNorm($fn . ' ' . $ln)] ?? [], fn($x) => (int)$x['yr_rows'] > 0);
            if ($c) { $b = $pick(array_values($c)); break; }
        }
        $done = [];
        if ($b) {
            $id = (int)$b['id'];
            $db->exec("INSERT IGNORE INTO _ms_bk_niyah20260827 SELECT * FROM monthly_salaries
                       WHERE employee_id=$id AND (year*100+month) BETWEEN 202510 AND 202609");
            $db->prepare("UPDATE monthly_salaries SET
                    base_salary_lbp=1820000, echelon_value_lbp=0, base_plus_echelon_lbp=1820000,
                    extra_lbp=0, prime_fixe_lbp=57000000, aide_complementaire_lbp=0, transport_complement_lbp=7200000,
                    echelon_to_caisse_lbp=0, caisse_amount_lbp=0, eoc_grade_lbp=0,
                    cnss_amount_lbp=1764600, taxable_base_lbp=58820000, income_tax_lbp=426400, total_retenues_lbp=2191000,
                    net_salary_lbp=56629000, family_allowance_lbp=0, transport_lbp=7200000, total_due_lbp=63829000,
                    school_cnss_8_lbp=4705600, school_eoc_6_lbp=0, school_family_comp_6_lbp=0, school_end_of_service_8_5_lbp=0,
                    net_salary_usd = IF(exchange_rate>0, ROUND(56629000/exchange_rate,2), net_salary_usd),
                    total_due_usd  = IF(exchange_rate>0, ROUND(63829000/exchange_rate,2), total_due_usd)
                WHERE employee_id=? AND (year*100+month) BETWEEN 202510 AND 202609")->execute([$id]);
            $db->exec("UPDATE employees SET employee_type='enseignant_contractuel', apply_family_deduction=1 WHERE id=$id");
            foreach ([['prime_fixe', 57000000], ['transport_complement', 7200000]] as [$bt, $amt]) {
                $c = (int)$db->query("SELECT COUNT(*) FROM employee_bonuses WHERE employee_id=$id
                    AND bonus_type='$bt' AND school_year='2025-2026'")->fetchColumn();
                if ($c) {
                    $db->prepare("UPDATE employee_bonuses SET amount=?, value_type='amount', currency='LBP'
                        WHERE employee_id=? AND bonus_type=? AND school_year='2025-2026'")->execute([$amt, $id, $bt]);
                } else {
                    $db->prepare("INSERT INTO employee_bonuses (employee_id, bonus_type, period_number, school_year,
                        amount, value_type, currency, start_month, end_month, is_active)
                        VALUES (?,?,1,'2025-2026',?,'amount','LBP',NULL,NULL,1)")->execute([$id, $bt, $amt]);
                }
            }
            $done[] = 'بياره=' . $id;
        } else { $done[] = 'غايبة: بياره بوزيدان'; }
        // (٢) الزائدون غير الخاضعون — بالنمط المقرَّر (فيفيان بالاسم+الأب لأن شهرتها «.»)
        $removed = 0; $skip = [];
        foreach ([['fl','سعادة','الاترم'], ['ff','فيفيان','بطرس'], ['fl','اسبر','منصور'], ['fl','ندى','باصيل'], ['fl','زويا','سمعان']] as [$mode, $fn, $ln]) {
            $pool = $mode === 'ff' ? ($byFF[caisseNameNorm($fn . ' ' . $ln)] ?? []) : ($byFL[caisseNameNorm($fn . ' ' . $ln)] ?? []);
            foreach ($pool as $e) {
                if (!in_array($e['employee_type'], ['enseignant_contractuel','employe'], true)) continue;
                if ((int)$e['yr_rows'] === 0) continue;
                $id = (int)$e['id'];
                $subj = $db->query("SELECT COALESCE(SUM(cnss_amount_lbp),0)+COALESCE(SUM(income_tax_lbp),0)
                    FROM monthly_salaries WHERE employee_id=$id AND (year*100+month) BETWEEN 202510 AND 202609")->fetchColumn();
                if ((float)$subj != 0.0) { $skip[] = "$fn $ln#$id"; continue; }
                $db->exec("INSERT IGNORE INTO _ms_bk_niyah20260827 SELECT * FROM monthly_salaries
                           WHERE employee_id=$id AND (year*100+month) BETWEEN 202510 AND 202609");
                $removed += (int)$db->exec("DELETE FROM monthly_salaries
                           WHERE employee_id=$id AND (year*100+month) BETWEEN 202510 AND 202609");
            }
        }
        setSetting('heal_niyah_cw_20260827', 'done: ' . implode('؛', $done) . ' | removedRows=' . $removed
            . ($skip ? ' skip=' . implode('؛', $skip) : ''));
    } catch (Throwable $e) { /* لا تكسر الصفحة */ }
}

/**
 * 🏫 شفاء ذاتي مرّة واحدة (2026-08-27 مساءً): موظفو دار السعادة-كسارة (زحلة) الخاضعون
 * على كشفه («شوف وصحح» — تشرين الأول 2025-2026: 8 موظفين، مجموع 301,319,000):
 * الثمانية كلهم مطابقون بالمليم (بمن فيهم Mado Tesema بالاسم اللاتيني) — التصحيح
 * الوحيد بالنمط المقرَّر: حذف أشهر 2025-2026 للزائدين غير الخاضعين الـ12 (ضمان+ضريبة=0
 * بكل السنة)، ومنهم ملفا جان عاد (1657/1794) والياس سمعان المحذوف ناعماً بصفوف يتيمة
 * (الفهرس يشمل المحذوفين). صمّام «الخاضع لا يُمسّ» يحمي الياس منير سمعان (على الكشف)
 * من تشابه الاسم. النسخ إلى _ms_bk_ksara20260827.
 */
function healKsaraCw20260827() {
    try {
        if (getSetting('heal_ksara_cw_20260827', '') !== '') return;
        $db = getDB();
        $sid = $db->query("SELECT id FROM schools WHERE name_ar LIKE 'دار السعادة للراهبات%' AND is_deleted=0 LIMIT 1")->fetchColumn();
        if (!$sid) return;
        $sid = (int)$sid;
        $db->exec("CREATE TABLE IF NOT EXISTS _ms_bk_ksara20260827 LIKE monthly_salaries");
        $byName = [];
        foreach ($db->query("SELECT e.id, e.employee_type, e.first_name_ar, e.last_name_ar,
                (SELECT COUNT(*) FROM monthly_salaries ms WHERE ms.employee_id = e.id
                   AND (ms.year*100+ms.month) BETWEEN 202510 AND 202609) AS yr_rows
            FROM employees e WHERE e.school_id = $sid")->fetchAll(PDO::FETCH_ASSOC) as $e) {
            $byName[caisseNameNorm($e['first_name_ar'] . ' ' . $e['last_name_ar'])][] = $e;
        }
        $REMOVE = [['انطوانيت','الاثرم'], ['جان','عاد'], ['نورما','الحاج'], ['دنيز','قبلان'], ['هدية','المضاوي'],
                   ['لينا','برهوم'], ['الياس','سمعان'], ['مارغريتا','مومجيان'], ['جاكلين','حوشان'], ['عماد','الياس']];
        $removed = 0; $skip = [];
        foreach ($REMOVE as [$fn, $ln]) {
            foreach ($byName[caisseNameNorm($fn . ' ' . $ln)] ?? [] as $e) {
                if (!in_array($e['employee_type'], ['enseignant_contractuel','employe'], true)) continue;
                if ((int)$e['yr_rows'] === 0) continue;
                $id = (int)$e['id'];
                $subj = $db->query("SELECT COALESCE(SUM(cnss_amount_lbp),0)+COALESCE(SUM(income_tax_lbp),0)
                    FROM monthly_salaries WHERE employee_id=$id AND (year*100+month) BETWEEN 202510 AND 202609")->fetchColumn();
                if ((float)$subj != 0.0) { $skip[] = "$fn $ln#$id"; continue; } // خاضع ⇒ لا يُمسّ
                $db->exec("INSERT IGNORE INTO _ms_bk_ksara20260827 SELECT * FROM monthly_salaries
                           WHERE employee_id=$id AND (year*100+month) BETWEEN 202510 AND 202609");
                $removed += (int)$db->exec("DELETE FROM monthly_salaries
                           WHERE employee_id=$id AND (year*100+month) BETWEEN 202510 AND 202609");
            }
        }
        setSetting('heal_ksara_cw_20260827', 'done: removedRows=' . $removed
            . ($skip ? ' skip=' . implode('؛', $skip) : ''));
    } catch (Throwable $e) { /* لا تكسر الصفحة */ }
}

/**
 * 🧹 (نسخة ثانية — 2026-08-27 ليلاً): كلاريتا مساعد (الانتقال-زحلة) صفوفها **أونلاين**
 * «خاضعة» بداتا قديمة منحرفة (ضمان 510,000) فحماها صمّام subject=0 في شفاء الانتقال —
 * لكنها ليست على كشف الخاضعين الرسمي والمستخدم أمر بالنمط ⇒ حذف صفوف 2025-2026
 * باسمها بلا صمّام (نمط بلال/جوزيف بولس بعبرا)، مع النسخ إلى _ms_bk_entikal20260827.
 */
function healEntikalCw2_20260827() {
    try {
        if (getSetting('heal_entikal_cw2_20260827', '') !== '') return;
        $db = getDB();
        $sid = $db->query("SELECT id FROM schools WHERE name_ar LIKE 'مدرسة سيدة الانتقال%' AND is_deleted=0 LIMIT 1")->fetchColumn();
        if (!$sid) return;
        $sid = (int)$sid;
        $db->exec("CREATE TABLE IF NOT EXISTS _ms_bk_entikal20260827 LIKE monthly_salaries");
        $removed = 0; $who = [];
        $st = $db->prepare("SELECT e.id FROM employees e
            WHERE e.school_id = $sid AND e.employee_type IN ('enseignant_contractuel','employe')
              AND e.first_name_ar LIKE 'كلاريتا%' AND e.last_name_ar LIKE 'مساعد%'");
        $st->execute();
        foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $id) {
            $id = (int)$id;
            $db->exec("INSERT IGNORE INTO _ms_bk_entikal20260827 SELECT * FROM monthly_salaries
                       WHERE employee_id=$id AND (year*100+month) BETWEEN 202510 AND 202609");
            $n = (int)$db->exec("DELETE FROM monthly_salaries
                       WHERE employee_id=$id AND (year*100+month) BETWEEN 202510 AND 202609");
            if ($n) { $removed += $n; $who[] = "كلاريتا#$id-$n"; }
        }
        setSetting('heal_entikal_cw2_20260827', 'done: removedRows=' . $removed . ($who ? ' (' . implode('؛', $who) . ')' : ''));
    } catch (Throwable $e) { /* لا تكسر الصفحة */ }
}

/**
 * 🏛️ تسوية الضمان السنوية طبق الأصل («تسوية الضمان 2025 القديس مكسيموس.xlsx» — 2026-08-26):
 * بيانات الجدول الملحق «الرواتب والاجور» + التصريح الاسمي (أ) الشهري، لسنة ميلادية
 * ولمجموعة مدارس تُختار بحرّية (خاصة ذوات رقم الضمان المشترك — تسوية واحدة للمؤسسة).
 * 🔴 مصدر واحد: الأجور تُشتقّ من الاشتراكات الشهرية المخزّنة (monthly_salaries) بالنسب
 * المؤرّخة — أساس المرض = (حصة المضمون + حصة المدرسة) ÷ النسبة الإجمالية (نمط 190A)،
 * أساس نهاية الخدمة = حصة 8.5٪ ÷ نسبتها (إداريون)، أساس العائلي = حصة 6٪ ÷ نسبتها.
 * ذو الملفين (نفس رقم الضمان/الاسم عبر المدارس المختارة) = شخص واحد بمجموع أجوره.
 */
function cnssTaswiyaData($db, int $fy, array $schoolIds): array {
    $schoolIds = array_values(array_filter(array_map('intval', $schoolIds)));
    if (!$schoolIds) return ['persons' => [], 'monthly' => [], 'totals' => []];
    $in = implode(',', $schoolIds);
    $q = $db->query("SELECT ms.employee_id eid, ms.month m,
            ms.cnss_amount_lbp cn, ms.school_cnss_8_lbp c8,
            ms.school_family_comp_6_lbp f6, ms.school_end_of_service_8_5_lbp e85,
            e.first_name_ar, e.father_name_ar, e.last_name_ar, e.nssf_number, e.birth_date,
            e.hire_date, " . leftDateSqlFor('cnss', 'e.') . " left_cnss, e.employee_type
        FROM monthly_salaries ms JOIN employees e ON e.id = ms.employee_id
        WHERE e.is_deleted = 0 AND ms.year = " . (int)$fy . " AND ms.school_id IN ($in)
          AND (ms.cnss_amount_lbp + ms.school_cnss_8_lbp + ms.school_family_comp_6_lbp + ms.school_end_of_service_8_5_lbp) > 0
          AND (ms.base_plus_echelon_lbp > 0 OR ms.net_salary_lbp > 0 OR ms.total_due_lbp > 0)");
    $persons = []; $monthly = []; $malTrav = 0;   // ⚖️ أساس المرض لموظفي قانون العمل (للتسوية حين تختلف نسبة القانونين)
    for ($m = 1; $m <= 12; $m++) $monthly[$m] = ['fin' => 0, 'fam' => 0, 'mal' => 0];
    foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $m = (int)$r['m'];
        $rgT = cnssRegimeOfType($r['employee_type'] ?? '');   // ⚖️ 15/12/2026: كل شخص على نسبة وسقف قانونه (نفس الرقم ما دام القانونان متل بعض)
        $malFrac = cnssTotalFracReg($rgT, $m, $fy);
        $bmal = $malFrac > 0 ? (int)round(((float)$r['cn'] + (float)$r['c8']) / $malFrac) : 0;
        $ff = rateFrac('family_compensation_rate', $m, $fy, 6);
        $bfam = $ff > 0 ? (int)round((float)$r['f6'] / $ff) : 0;
        $ef = rateFrac('end_of_service_rate', $m, $fy, 8.5);
        $bfin = $ef > 0 ? (int)round((float)$r['e85'] / $ef) : 0;
        // 🔴 «مجموع الاجور السنوية لكل فرع ضمن الحد الاقصى المعتمد — وبيتغير خلال السنة»
        // (تنبيه المستخدم 2026-08-26): كل شهر يُسقَف بسقف فرعه الساري بتاريخه (جدول حدود
        // الضمان المؤرّخ) حتى لو كان المخزّن قد حُسب قبل إدخال السقف — فالمجموع السنوي
        // = مجموع الأشهر المسقوفة شهراً بشهر لا سقفاً واحداً ×12.
        $bmal = (int)clampCnssBase($bmal, 'maladie_maternite', $m, $fy, $rgT);
        $bfam = (int)clampCnssBase($bfam, 'allocations_familiales', $m, $fy);
        $bfin = (int)clampCnssBase($bfin, 'fin_de_service', $m, $fy);
        $nssfDigits = preg_replace('/[^0-9]/', '', arabicDigitsFr($r['nssf_number'] ?? ''));
        if ($nssfDigits !== '' && !preg_match('/[1-9]/', $nssfDigits)) $nssfDigits = ''; // «0» الخردة ليست رقم ضمان
        $key = strlen($nssfDigits) >= 3 ? 'n' . $nssfDigits
             : 'x' . caisseNameNorm($r['first_name_ar'] . ' ' . $r['father_name_ar'] . ' ' . $r['last_name_ar']);
        if (!isset($persons[$key])) {
            $persons[$key] = ['nssf' => cnssWithBirthYear($nssfDigits, $r['birth_date'] ?? '', ''), 'name' => trim($r['first_name_ar'] . ' ' . $r['father_name_ar'] . ' ' . $r['last_name_ar']),
                'birth' => ($r['birth_date'] ? (int)substr($r['birth_date'], 0, 4) : ''),
                'worker' => 0, 'hire' => shownHireDate($r) ?: null, 'left' => null, 'monthsSet' => [], // 👁️ تاريخ الدخول المعروض
                'N' => 0, 'O' => 0, 'Q' => 0];
        }
        $p = &$persons[$key];
        if ($r['employee_type'] === 'employe') $p['worker'] = 1;
        if (shownHireDate($r) && (!$p['hire'] || shownHireDate($r) < $p['hire'])) $p['hire'] = shownHireDate($r);
        // 🚪 تاريخ ترك الضمان الفعلي = الأبكر بين «ترك الضمان» و«الترك من الكل» (2026-09-18)
        if (($l = $r['left_cnss'] ?? null) && $l !== '9999-12-31' && substr($l, 0, 4) === (string)$fy && (!$p['left'] || $l > $p['left'])) $p['left'] = $l;
        if ($bmal + $bfam + $bfin > 0) $p['monthsSet'][$m] = 1;
        $p['N'] += $bmal; $p['O'] += $bfin; $p['Q'] += $bfam; if ($rgT === 'travail') $malTrav += $bmal;
        $monthly[$m]['mal'] += $bmal; $monthly[$m]['fam'] += $bfam; $monthly[$m]['fin'] += $bfin;
        unset($p);
    }
    // إتمام حقول كل شخص: تاريخ الترك (المسجَّل، وإلا آخر يوم بآخر شهر معمول إن لم يكمل السنة) + P = O×8.5٪
    foreach ($persons as &$p) {
        $months = array_keys($p['monthsSet']);
        sort($months);
        $p['months'] = count($months);
        $lastM = $months ? max($months) : 0;
        if (!$p['left'] && $lastM > 0 && $lastM < 12) {
            $p['left'] = sprintf('%04d-%02d-%02d', $fy, $lastM, (int)date('t', mktime(0, 0, 0, $lastM, 1, $fy)));
        }
        [$p['hy'], $p['hm'], $p['hd']] = $p['hire'] ? array_map('intval', explode('-', substr($p['hire'], 0, 10))) : ['', '', ''];
        [$p['ly'], $p['lm'], $p['ld']] = $p['left'] ? array_map('intval', explode('-', substr($p['left'], 0, 10))) : ['', '', ''];
        $p['P'] = (int)round($p['O'] * rateFrac('end_of_service_rate', 12, $fy, 8.5)); // النسبة مؤرّخة (نموذجه: P = O×8.5٪)
        $p['R'] = $p['N'];
        unset($p['monthsSet'], $p['hire'], $p['left']);
    }
    unset($p);
    // الترتيب برقم المضمون تصاعدياً (نمط ملفه)، ومن بلا رقم آخر اللائحة بالاسم
    uasort($persons, function ($a, $b) {
        if ($a['nssf'] !== '' && $b['nssf'] !== '') return (float)$a['nssf'] <=> (float)$b['nssf'];
        if ($a['nssf'] !== '') return -1;
        if ($b['nssf'] !== '') return 1;
        return strcmp($a['name'], $b['name']);
    });
    $persons = array_values($persons);
    $tot = ['count' => count($persons), 'workers' => 0, 'N' => 0, 'O' => 0, 'P' => 0, 'Q' => 0, 'R' => 0,
            'aFin' => 0, 'aFam' => 0, 'aMal' => 0];
    foreach ($persons as $p) {
        $tot['workers'] += ($p['worker'] && $p['O'] > 0) ? 1 : 0; // ⚖️ (2026-09-26) يُعدّ خاضعاً لنهاية الخدمة من له أجور تحت الفرع فقط — موظف بلغ 64 وأُعفي كامل السنة لا يُعدّ
        foreach (['N', 'O', 'P', 'Q', 'R'] as $k) $tot[$k] += $p[$k];
    }
    foreach ($monthly as $mm) { $tot['aFin'] += $mm['fin']; $tot['aFam'] += $mm['fam']; $tot['aMal'] += $mm['mal']; }
    $tot['malTrav'] = $malTrav;
    return ['persons' => $persons, 'monthly' => $monthly, 'totals' => $tot];
}

/**
 * 🩹 شفاء ذاتي مرّة واحدة (2026-08-26): السقفان التاريخيان لفرع التعويضات العائلية
 * من تسوية الضمان الرسمية 2025 لمكسيموس نفسها (حنا 6 أشهر × 12م = 72م، ودايخ
 * 6×12م + 6×18م = 180م): 12م حتى 2025-06-30 ثم 18م حتى ما قبل سقف المستخدم
 * الحالي (28م من 2026-05-01). لا يُزرَع إلا إذا ما في أي سقف عائلي يغطي 2025
 * (فلا يدهس إدخالاً يدوياً)، والفرعان بلا سقف (نهاية الخدمة/الصندوق) لا يُمسّان.
 */
function healCnssFamilyCeilings20260826() {
    try {
        if (getSetting('heal_cnss_family_ceilings_20260826', '') !== '') return;
        $db = getDB();
        $n = (int)$db->query("SELECT COUNT(*) FROM cnss_brackets WHERE branch='allocations_familiales'
            AND effective_from <= '2025-12-31' AND (effective_to IS NULL OR effective_to >= '2025-01-01')")->fetchColumn();
        if ($n === 0) {
            msaLookupFlush(); $ins = $db->prepare("INSERT INTO cnss_brackets (branch, max_salary_lbp, effective_from, effective_to, notes)
                VALUES ('allocations_familiales', ?, ?, ?, ?)");
            $ins->execute([12000000, '2025-01-01', '2025-06-30', 'السقف التاريخي — من تسوية الضمان الرسمية 2025 (زُرع تلقائياً 2026-08-26)']);
            $ins->execute([18000000, '2025-07-01', '2026-04-30', 'السقف التاريخي — من تسوية الضمان الرسمية 2025 (زُرع تلقائياً 2026-08-26)']);
            setSetting('heal_cnss_family_ceilings_20260826', 'done: seeded 12m+18m');
        } else {
            setSetting('heal_cnss_family_ceilings_20260826', 'skip: يوجد سقف عائلي يغطي 2025 (' . $n . ')');
        }
    } catch (Throwable $e) { /* لا تكسر الصفحة */ }
}

/** مجموعات المدارس حسب رقم الضمان الموحّد (لخيارات «مع بعضها») — [key => [ids...]] */
function cnssSchoolGroups($db): array {
    $groups = [];
    foreach ($db->query("SELECT id, name_ar, nssf_employer_number FROM schools WHERE is_deleted=0 AND is_active=1 ORDER BY id")->fetchAll(PDO::FETCH_ASSOC) as $s) {
        $k = cnssEmployerNumberKey($s['nssf_employer_number'] ?? '');
        $groups[$k !== '' ? $k : ('id' . $s['id'])][] = $s;
    }
    return $groups;
}

/** 🔢 «كل الارقام اكتبو بالفرنسي» (2026-08-26): تحويل الأرقام العربية/الفارسية إلى فرنسية */
/** 🔤 (2026-10-21 «الأسماء بالأحرف الأبجدية») مفتاح الترتيب الأبجدي العربي لأي ORDER BY على اسم: قاعدة MariaDB/MySQL تفرز أ/إ/آ قبل كل «ا»
 *  فتطلع «أولمان» قبل «اماني»؛ هنا تُوحَّد الهمزات (أ إ آ ⇒ ا) و ى ⇒ ي و ة ⇒ ه للترتيب فقط (العرض لا يتغيّر). كل ORDER BY على الأسماء بالبرنامج يستعمل نفس التغليف. */
function arSortKeySql(string $expr): string { return "REPLACE(REPLACE(REPLACE(REPLACE(REPLACE($expr,'أ','ا'),'إ','ا'),'آ','ا'),'ى','ي'),'ة','ه')"; }

function arabicDigitsFr($v) {
    return strtr((string)$v, ['٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4','٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9',
                              '۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9']);
}

/** 🔢 تطبيع خانة رقم رسمي (صندوق/ضمان/مالية): أرقام فرنسية حتماً، وإن حُشر كلام معها
 *  (متل «الرقم المالي: ١٢٥٩٠٤» بملف ميلي طنوس أونلاين) يُمسح الكلام وتبقى الأرقام وفواصلها. */
function officialNumberFr($v) {
    $v = trim(arabicDigitsFr($v));
    if ($v === '') return $v;
    if (preg_match('/[ء-ي]/u', $v)) $v = trim((string)preg_replace('/[^0-9\/\-]+/u', '', $v), '/- ');
    return trim($v);
}

/**
 * 🩹 شفاء ذاتي مرّة واحدة (2026-08-26 «شوف كل الارقام اكتبو بالفرنسي» — p1 ميلي طنوس):
 * تنقية كل خانات الأرقام الرسمية المخزّنة (موظفون: صندوق/ضمان/مالية + مدارس: صندوق/
 * مالية/ضمان) بofficialNumberFr، والهواتف تُحوَّل أرقامها فقط (تبقى صيغتها 03/888849).
 * يعمل أونلاين بعد النشر حيث الداتا الملوّثة (محلياً نظيفة). الحفظ الجديد يتطبّع
 * تلقائياً من صفحتي الموظف والمدارس فلا تعود الحالة.
 */
function healFrenchDigits20260826() {
    try {
        if (getSetting('heal_french_digits_20260826', '') !== '') return;
        $db = getDB();
        $n = 0;
        $targets = [
            ['employees', 'id', ['caisse_number' => 'num', 'nssf_number' => 'num', 'finance_ministry_number' => 'num', 'phone1' => 'tel', 'phone2' => 'tel']],
            ['schools',   'id', ['caisse_number' => 'num', 'finance_number' => 'num', 'nssf_employer_number' => 'num', 'phone' => 'tel']],
        ];
        foreach ($targets as [$table, $pk, $cols]) {
            $rows = $db->query("SELECT `$pk`, `" . implode('`,`', array_keys($cols)) . "` FROM `$table`")->fetchAll(PDO::FETCH_ASSOC);
            foreach ($rows as $r) {
                foreach ($cols as $c => $kind) {
                    $old = (string)($r[$c] ?? '');
                    if ($old === '') continue;
                    $new = ($kind === 'num') ? officialNumberFr($old) : trim(arabicDigitsFr($old));
                    if ($new !== $old) {
                        $db->prepare("UPDATE `$table` SET `$c`=? WHERE `$pk`=?")->execute([$new, $r[$pk]]);
                        $n++;
                    }
                }
            }
        }
        setSetting('heal_french_digits_20260826', 'done: fixed=' . $n);
    } catch (Throwable $e) { /* لا تكسر الصفحة */ }
}

/** 🟰 التراكمي الضريبي لموظف من أول السنة الميلادية حتى شهر معيّن («انتبه ر5 كمان بدها
 *  تكون مجموع ر10 على أربع فصول» 2026-08-24): يعيد ['tb','fd','net'] — التنزيل العائلي
 *  التراكمي بسقف الخاضع التراكمي (fda بتاريخ 1/1 لكل السنة). قيمة الفصل = تراكمي آخر
 *  شهره − تراكمي ما قبله، فتجمع الفصول الأربعة إلى الحساب السنوي الإفرادي بالمليم حتماً
 *  وكل فصل يبقى محسوباً بمعلومات وقته فقط (لا يحتاج مستقبل السنة). */
function mofCumTax($db, array $e, int $y, int $mTo): array {
    $z = ['tb' => 0, 'fd' => 0, 'net' => 0];
    if ($mTo < 1) return $z;
    if (msaLookupOn()) { // 🚀 تحميل جماعي لخاضع السنة مرّة واحدة بالطلب (GET) — كان سؤالاً لكل موظف ولكل فصل
        $mcM = &msaLookupMemo(); $mcK = 'mofcum|' . $y;
        if (!isset($mcM[$mcK])) {
            $mcM[$mcK] = [];
            $qa = $db->prepare("SELECT employee_id, month, SUM(taxable_base_lbp) tb FROM monthly_salaries
                WHERE year=? AND (base_plus_echelon_lbp > 0 OR net_salary_lbp > 0 OR total_due_lbp > 0) GROUP BY employee_id, month");
            $qa->execute([$y]);
            foreach ($qa->fetchAll(PDO::FETCH_ASSOC) as $ra) $mcM[$mcK][(int)$ra['employee_id']][(int)$ra['month']] = (float)$ra['tb'];
        }
        $r = ['tb' => 0, 'mcnt' => 0];
        foreach (($mcM[$mcK][(int)$e['id']] ?? []) as $mm => $tbm) { if ($mm <= $mTo) { $r['tb'] += $tbm; $r['mcnt']++; } }
    } else {
    $q = $db->prepare("SELECT SUM(taxable_base_lbp) tb, COUNT(DISTINCT month) mcnt FROM monthly_salaries
        WHERE employee_id=? AND year=? AND month<=?
          AND (base_plus_echelon_lbp > 0 OR net_salary_lbp > 0 OR total_due_lbp > 0)");
    $q->execute([(int)$e['id'], $y, $mTo]);
    $r = $q->fetch() ?: [];
    }
    if (!(int)($r['mcnt'] ?? 0)) return $z;
    $fda = familyDeductionAnnual($e['social_status'] ?? '', $e['spouse_works'] ?? 0,
        $e['apply_family_deduction'] ?? ($e['afd'] ?? 1), $y . '-01-01',
        $e['grant_spouse_addition'] ?? ($e['gsa'] ?? 0), $e['grant_children_addition'] ?? ($e['gca'] ?? 0), (int)$e['id']);
    $tb = (int)$r['tb'];
    $fd = (int)min($fda / 12 * min(12, (int)$r['mcnt']), (float)$tb);
    return ['tb' => $tb, 'fd' => $fd, 'net' => max(0, $tb - $fd)];
}

/* Fonctions de calcul des formulaires MoF (deplacees depuis official_export.php 2026-08-24):
 * ici pour que le verificateur du fichier ministere (r567_check.php) utilise la meme source unique. */
/** فلترا الفئة/الضريبة من الرابط (نفس فلتري official_forms) */
function mofEmpFilterSql($db) {
    $x = in_array($_GET['tax_sub'] ?? '', ['1', '0'], true) ? $_GET['tax_sub'] : '';
    return empTypeSqlFrom($db, empTypeSelection()) // ☑️ خانات التشييك (2026-09-25)
         . ($x !== '' ? " AND e.tax_subject = " . (int)$x : '');
}

/** مجاميع فصل ميلادي واحد — المنطق المعتمد نفسه من نموذج ر10 (2026-08-06) */
function mofQuarterAgg($db, $rq, $rqy, $empFilter) {
    $rqMonthsMap = [1 => [1, 2, 3], 2 => [4, 5, 6], 3 => [7, 8, 9], 4 => [10, 11, 12]];
    $rqM = $rqMonthsMap[$rq];
    $rqIn = implode(',', $rqM);
    $rqSy = ($rq === 4) ? ($rqy . '-' . ($rqy + 1)) : (($rqy - 1) . '-' . $rqy);
    [$yf, $yp] = yearEmploymentFilter($rqSy, 'e.');
    $q = $db->prepare("SELECT
            SUM(ms.base_plus_echelon_lbp+ms.extra_lbp+ms.prime_fixe_lbp+ms.aide_complementaire_lbp) gross,
            SUM(ms.transport_lbp) transport,
            SUM(ms.caisse_amount_lbp) caisse, SUM(ms.eoc_grade_lbp) eoc,
            SUM(ms.taxable_base_lbp) taxable, SUM(ms.income_tax_lbp) tax
        FROM employees e JOIN monthly_salaries ms ON ms.employee_id=e.id
        WHERE e.is_deleted=0 AND e.tax_subject=1" . $yf . $empFilter . " AND ms.year=? AND ms.month IN ($rqIn)
          AND (ms.base_plus_echelon_lbp > 0 OR ms.net_salary_lbp > 0 OR ms.total_due_lbp > 0) AND " . schoolScopeWhere('e.school_id'));
    $q->execute(array_merge($yp, [$rqy]));
    $g = $q->fetch() ?: [];
    // ١٧٠ التنزيل العائلي للفترة (المصدر الوحيد familyDeductionAnnual — تجزئة بمدة العمل)
    $qDed = $db->prepare("SELECT e.id, e.social_status, e.spouse_works, COALESCE(e.apply_family_deduction,1) afd, COALESCE(e.grant_spouse_addition,0) gsa, COALESCE(e.grant_children_addition,0) gca, COUNT(DISTINCT ms.month) mcnt, SUM(ms.taxable_base_lbp) tb
        FROM employees e JOIN monthly_salaries ms ON ms.employee_id=e.id
        WHERE e.is_deleted=0 AND e.tax_subject=1" . $yf . $empFilter . " AND ms.year=? AND ms.month IN ($rqIn)
          AND (ms.base_plus_echelon_lbp > 0 OR ms.net_salary_lbp > 0 OR ms.total_due_lbp > 0) AND " . schoolScopeWhere('e.school_id') . "
        GROUP BY e.id, e.social_status, e.spouse_works, afd");
    $qDed->execute(array_merge($yp, [$rqy]));
    $dedAsOf = sprintf('%04d-%02d-01', $rqy, $rqM[0]);
    $exempt = 0; $ids = [];
    foreach ($qDed->fetchAll() as $de) {
        $ids[] = (int)$de['id'];
        $fda = familyDeductionAnnual($de['social_status'], $de['spouse_works'], $de['afd'], $dedAsOf, $de['gsa'] ?? 0, $de['gca'] ?? 0, (int)$de['id']);
        $exempt += (int)min($fda / 12 * (int)$de['mcnt'], (float)$de['tb']);
    }
    $gross = (int)($g['gross'] ?? 0); $trans = (int)($g['transport'] ?? 0);
    $other = (int)($g['caisse'] ?? 0) + (int)($g['eoc'] ?? 0);
    $net   = $gross - $other; // = (gross+trans) − trans − other = مجموع الأساس الخاضع المخزَّن
    return [
        'ids' => $ids, 'gross' => $gross, 'trans' => $trans, 'other' => $other,
        'net' => $net, 'exempt' => $exempt, 'taxable' => max(0, $net - $exempt), 'tax' => (int)($g['tax'] ?? 0),
    ];
}

/** ⚖️ (2026-12-07 «بيهمني شو بيقبض بالسنة وشو متوجب… حسب القانون ور6 ور5 ور10 يكون مطابقين بكل البنود»):
 *  ضريبة السنة على الورق (ر6/ر5 ومنها ر10 الفصل الرابع) = الضريبة السنوية القانونية على صافي السنة الخاضع (الشطور مجزّأة بأشهر العمل)،
 *  لا مجموع المقتطع شهراً بشهر. من سنة 2026 فقط (السنوات السابقة مقدَّمة كما هي). الرواتب المخزّنة لا تُمسّ. */
/** 📮 (2026-12-07 «المعلومات بدك تجيبهن من ملف الموظف والايميل حط… الطابق حط 1» — اختار الطريقة 1): ر6 (الإفرادية وشيت الجميع) —
 *  الطابق/الإيميل من ملفّ الموظف، والفارغ منهما يُكتب بالورقة فقط (1 / إيميل المحاسبة). ملفّ الموظف لا يُمسّ. */
/** 📥 (2026-12-07 «هودي بدي افتحلك ملف كل مدرسة بالمالية موجودين… ما تنسى تحطهن بملفهن كمان»): أرقام مالية 32 موظّفاً مقروءة حرفياً من
 *  «الموظفين المسجلين» بمنصّة وزارة المالية بحضوره (مؤسّسة مؤسّسة، مطابقة بالاسم الثلاثي) — تُكتب بملفّ الموظف مرّة واحدة وفقط إن كان رقمه فارغاً.
 *  + 5 خانات أجنبية صارت عربية بموافقته («الدولة ما بتقبل الا بالعربي») + نانسي عبرا «متل المالية» (الأب سعيد، الشهرة الياس). */
function msaFinNumbers20261207($db): void {
    try {
        if (getSetting('fin_numbers_20261207', '') !== '') return;
        $nums = [1000050 => '4021812', 1000019 => '4099008', 1000024 => '4100324',
            1000049 => '3900219', 424 => '3946377', 1000020 => '3640876', 1617 => '1693631', 1857 => '2314244', 1827 => '3748785', 1825 => '1319813', 1000051 => '2971776',
            1000032 => '330443', 1824 => '1749333', 1853 => '4105309', 1000016 => '4178231', 1847 => '2928586', 1000041 => '4178235', 1000034 => '4178248', 1000018 => '4178263', 1000017 => '4178243', 1845 => '4078505', 1000026 => '4178257',
            1000015 => '3941232', 1000022 => '3300083', 1000023 => '4178311',
            1740 => '210962', 1799 => '4105307',
            1698 => '3924593', 1808 => '4048386', 1850 => '4105304', 1806 => '4093155', 1696 => '3924594'];
        $n = 0;
        $st = $db->prepare("UPDATE employees SET finance_ministry_number = ? WHERE id = ? AND (finance_ministry_number IS NULL OR finance_ministry_number NOT REGEXP '[0-9]')");
        foreach ($nums as $id => $num) { $st->execute([$num, $id]); $n += $st->rowCount(); }
        $txt = [[191, 'immeuble', 'B1', 'ب 1'], [1754, 'ville', 'New rawda', 'الروضة الجديدة'], [1717, 'quartier', 'Central', 'الوسط'], [852, 'immeuble', 'Rizk', 'رزق'],
                [1299, 'first_name_ar', 'Mado', 'مادو'], [1299, 'father_name_ar', 'Tesema', 'تيسيما'], [1299, 'last_name_ar', 'Siyum', 'سيوم'],
                [1000026, 'father_name_ar', 'الياس', 'سعيد'], [1000026, 'last_name_ar', 'سعيد', 'الياس'], [1000026, 'last_name_fr', 'said', 'Elias']];
        foreach ($txt as [$id, $col, $old, $new]) { $u = $db->prepare("UPDATE employees SET `$col` = ? WHERE id = ? AND `$col` = ?"); $u->execute([$new, $id, $old]); $n += $u->rowCount(); }
        setSetting('fin_numbers_20261207', 'done ' . date('Y-m-d H:i') . ' rows=' . $n);
    } catch (Throwable $e) {}
}
/** 📅 (2026-12-07 «انا فاتح هلق سنة 2026-2027 بين عندي ر5 ور6 سنة 2025» ⇒ «السنة المختارة من فوق بتحكم كل صفحة»):
 *  السنة الميلادية الافتراضية للتصاريح السنوية (ر5/ر6/ملفّ الوزارة/تسوية الضمان) = أوّل سنة من سنة الرواتب المختارة (2026-2027 ⇒ 2026).
 *  خانة السنة بالصفحة تبقى للتغيير اليدوي. */
function mofDefaultFy(): int {
    $sy = (string)activeSchoolYear(); if (!preg_match('/^\d{4}-\d{4}$/', $sy)) $sy = (string)currentSchoolYear();
    $y = (int)substr($sy, 0, 4);
    return ($y >= 2000 && $y <= 2100) ? $y : (int)date('Y') - 1;
}
/** 💳 (2026-12-07 «ب ر5 في محل اسمو الدفعات الدورية خلال السنة هودي لازم تحطون ولازم يكون مجموعهن نفس الضريبة السنوية واخر شي بيطلع 0»):
 *  الدفعات الدورية الأربع بـر5 = ضريبة ر10 لكل فصل (1-3 كما قُدِّمت إن سُجّلت، 4 = الباقي من الضريبة السنوية) + تاريخ تقديم كل فصل من «التصريح والوصل».
 *  مجموعها = الضريبة السنوية حتماً ⇒ الرصيد صفر. نطاق المدارس = نطاق الصفحة. */
function mofR5Periodic($db, int $fy, $empFilter, int $annualTax): array {
    $out = []; $sum = 0;
    try { require_once __DIR__ . '/filings.php';
        $ids = activeSchoolIds(); if (empty($ids)) $ids = allActiveSchoolIdsCached();
        $ids = array_values(array_unique(array_map('intval', (array)$ids))); sort($ids);
        $own = filingsYear($db, 'tax', 'S' . implode('-', $ids), $fy);
        for ($q = 1; $q <= 4; $q++) {
            $v = ($q < 4) ? (int)(mofQuarterEmpData($db, $q, $fy, $empFilter)['sum']['tax'] ?? 0) : $annualTax - $sum;
            $sum += $v;
            $d = (string)($own['Q' . $q]['submitted'] ?? '');
            if ($d === '' && count($ids) > 1) foreach ($ids as $sid) { $d = (string)(filingsYear($db, 'tax', 'S' . $sid, $fy)['Q' . $q]['submitted'] ?? ''); if ($d !== '') break; }
            $out[$q] = ['v' => $v, 'd' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) ? $d : ''];
        }
    } catch (Throwable $e) { $out = [1 => ['v' => $annualTax, 'd' => ''], 2 => ['v' => 0, 'd' => ''], 3 => ['v' => 0, 'd' => ''], 4 => ['v' => 0, 'd' => '']]; }
    return $out;
}
/** 🇱🇧 (2026-12-07 «الدولة ما بتقبل الا بالعربي» + «ارقام او كلمات مافي مشكل»): نصّ فيه عربي وأجنبي معاً ⇒ العربي فقط؛ الأجنبي الصرف يبقى (يُصحَّح بملفّ الموظف). بالورقة فقط. */
function mofArOnly($v): string {
    $v = trim((string)$v);
    if ($v === '' || !preg_match('/[A-Za-z]/', $v) || !preg_match('/\p{Arabic}/u', $v)) return $v;
    $v = preg_replace('/[A-Za-zÀ-ÿ][A-Za-zÀ-ÿ.\-]*/u', ' ', $v);
    $v = trim(preg_replace('/\s+/u', ' ', $v));
    $v = preg_replace('/^[\s\/|()\-–—,،]+|[\s\/|()\-–—,،]+$/u', '', $v);
    return trim($v);
}
/** 🏘️ (2026-12-07 «بعد في احياء فاضية حط العام»): الحيّ الفارغ بـر6 = «العام». بالورقة فقط. */
function mofR6Quarter($emp): string {
    $q = mofArOnly($emp['quartier'] ?? '');
    return trim((string)$q) !== '' ? (string)$q : 'العام';
}
function mofR6Floor($emp): string {
    $v = trim((string)($emp['etage'] ?? '')); if ($v === '') return '1';
    if (!preg_match('/[A-Za-z]/', $v)) return $v;
    $k = strtolower(preg_replace('/[^A-Za-z0-9\-]/', '', $v));
    $map = ['gf' => 'الأرضي', 'rdc' => 'الأرضي', 'ground' => 'الأرضي', 'groundfloor' => 'الأرضي', 'floor' => '1', 'first' => '1', '1st' => '1', '1e' => '1', '1er' => '1',
            'second' => '2', '2nd' => '2', '2e' => '2', 'third' => '3', '3rd' => '3', '3e' => '3', 'fourth' => '4', '4th' => '4', '4e' => '4', 'fifth' => '5', '5th' => '5', '5e' => '5'];
    if (isset($map[$k])) return $map[$k];
    if (preg_match('/^(-?\d+)(st|nd|rd|th|e|er|eme)?$/', $k, $m)) return $m[1];
    return mofArOnly($v);
}
/** ☎️ (2026-12-07 «ما تترك بخانات ر6 رقم هاتف مش موجود لازم يكون بالعامودين فيك تحطو نفسو بالعامودين»): الهاتف الناقص = الآخر؛ الاثنان فارغان = هاتف المدرسة. بالورقة فقط. */
function mofR6Phones($emp, $sch = []): array {
    $a = trim((string)($emp['phone1'] ?? '')); $b = trim((string)($emp['phone2'] ?? ''));
    if ($a === '' && $b === '') $a = $b = trim((string)($sch['phone'] ?? ''));
    return [$a !== '' ? $a : $b, $b !== '' ? $b : $a];
}
function mofR6Email($emp): string { $v = trim((string)($emp['email'] ?? '')); return $v !== '' ? $v : 'srscamille@hotmail.com'; }
function mofAnnualLegalTax($db, int $net350, int $mcnt, int $fy, int $withheld): int {
    if ($fy < 2026) return $withheld;
    $m = min(12, $mcnt); if ($m < 1 || $net350 <= 0) return 0;
    return (int)round(lawIncomeTaxAnnual($db, $net350 * 12 / $m, $fy . '-12-01') * $m / 12);
}
/** 🟰 المصدر السنوي الموحّد («الأرقام بر5 لازم يكونو مطابقين لر6» + «في فرق بين ر5 لحالها
 *  وR567؟» 2026-08-24): صف لكل موظف بمجاميعه المخزّنة للسنة الميلادية + تنزيله العائلي
 *  السنوي + المشتقات الجاهزة، ومجاميعها sum. نموذج ر5 المستقل وورقتا R5/R6 بملف R567
 *  كلهم يقرأون من هنا حصراً — فأي رقم بر5 = مجموع عموده بصفوف ر6 بالمليم أينما فُتح. */
function mofYearEmpData($db, $fy, $empFilter) {
    $ids = [];
    for ($q = 1; $q <= 4; $q++) $ids = array_merge($ids, mofQuarterAgg($db, $q, $fy, $empFilter)['ids']);
    $ids = array_values(array_unique($ids));
    $marLbl = function ($ss2) {
        if (strpos((string)$ss2, 'marie') === 0) return 'متزوج';
        if (strpos((string)$ss2, 'veuf') === 0) return 'أرمل';
        if (strpos((string)$ss2, 'divorce') === 0) return 'مطلق';
        return 'أعزب';
    };
    $rows = [];
    $S = ['paid' => 0, 'trans' => 0, 'fam' => 0, 'other' => 0, 'tb' => 0, 'fd' => 0, 'net' => 0, 'tax' => 0];
    if ($ids) {
        $in = implode(',', array_map('intval', $ids));
        // 🔴 ماكرو الوزارة يقف عند أول صف رقم ماليته فارغ (Exit For) — ناقصو الرقم آخر اللائحة
        $le = $db->query("SELECT * FROM employees WHERE id IN ($in)
            ORDER BY (COALESCE(finance_ministry_number,'') REGEXP '[0-9]') DESC,
                COALESCE(NULLIF(first_name_ar,''),first_name_fr), COALESCE(NULLIF(last_name_ar,''),last_name_fr)")->fetchAll();
        $agQ = $db->prepare("SELECT SUM(base_plus_echelon_lbp) base,
                SUM(extra_lbp+prime_fixe_lbp) extraw, SUM(aide_complementaire_lbp) aide,
                SUM(family_allowance_lbp) family, SUM(transport_lbp) trans,
                SUM(caisse_amount_lbp+eoc_grade_lbp) other,
                SUM(taxable_base_lbp) tb, SUM(income_tax_lbp) tax,
                COUNT(DISTINCT month) mcnt, MIN(month) m1, MAX(month) m2
            FROM monthly_salaries WHERE employee_id=? AND year=?
              AND (base_plus_echelon_lbp > 0 OR net_salary_lbp > 0 OR total_due_lbp > 0)");
        foreach ($le as $emp2) {
            $agQ->execute([(int)$emp2['id'], $fy]);
            $a2 = $agQ->fetch() ?: [];
            if (!(int)($a2['mcnt'] ?? 0)) continue;
            // 📅🧾 (12/12/2026 «الفرق او المفعول الرجعي بيضل انا خياري») بخياره فقط (&retro=1 ⇒ $GLOBALS['msa_mof_retro']): فرق المفعول الرجعي لسنة استحقاقه ينضاف لمجاميع الموظف
            //    قبل التنزيل والضريبة السنوية ⇒ ر5 = مجموع صفوف ر6 يبقى صحيحاً. بلا الخيار لا يتغيّر حرف.
            if (!empty($GLOBALS['msa_mof_retro'])) {
                require_once __DIR__ . '/laws_hub.php'; require_once __DIR__ . '/law_retro.php';
                $rx2 = lawRetroYearAdd($db, (int)$fy)[(int)$emp2['id']] ?? null;
                if ($rx2) { $a2['base'] += $rx2['base']; $a2['extraw'] += $rx2['extraw']; $a2['family'] += $rx2['fam']; $a2['trans'] += $rx2['trans']; $a2['other'] += $rx2['other']; $a2['tb'] += $rx2['tb']; $a2['tax'] += $rx2['tax']; }
            }
            $isMar2 = strpos((string)($emp2['social_status'] ?? ''), 'marie') === 0;
            $fda2 = familyDeductionAnnual($emp2['social_status'] ?? '', $emp2['spouse_works'] ?? 0,
                $emp2['apply_family_deduction'] ?? 1, $fy . '-01-01',
                $emp2['grant_spouse_addition'] ?? 0, $emp2['grant_children_addition'] ?? 0, (int)$emp2['id']);
            $fd2 = (int)min($fda2 / 12 * min(12, (int)$a2['mcnt']), (float)$a2['tb']);
            // عدد الأولاد دون 18 بأول السنة (المؤرَّخون أولاً وإلا العدد الثابت)
            $kq2 = $db->prepare("SELECT COUNT(*) FROM employee_children WHERE employee_id=? AND DATE_ADD(birth_date, INTERVAL 18 YEAR) > ?");
            $kq2->execute([(int)$emp2['id'], $fy . '-01-01']);
            $hasKids = (int)$db->query("SELECT COUNT(*) FROM employee_children WHERE employee_id=" . (int)$emp2['id'])->fetchColumn();
            $nKids = $hasKids ? (int)$kq2->fetchColumn() : (int)($emp2['number_of_children'] ?? 0);
            $fdX2 = familyDeductionStrictLoad($db, (int)$emp2['id'])[(int)$emp2['id']] ?? null;   // 📅👶 10/12/2026: من «من شهر» وطالع = نفس عدد الحساب
            if ($fdX2 && $fy . '-01-01' >= $fdX2['from']) $nKids = min(5, familyDeductionChildrenStrict($fdX2, $fy . '-01-01'));
            $auto2 = $fdX2 && $fy . '-01-01' >= $fdX2['from'] && !empty($fdX2['spc']);   // 🤝 11/12/2026
            $benef2 = $nKids + (($isMar2 && !(int)($emp2['spouse_works'] ?? 0) && ((int)($emp2['grant_spouse_addition'] ?? 0) === 1 || $auto2)) ? 1 : 0);
            $base2 = (int)$a2['base']; $exw2 = (int)$a2['extraw']; $aide2 = (int)$a2['aide'];
            $fam2 = (int)$a2['family']; $tr2 = (int)$a2['trans'];
            $tb2 = (int)$a2['tb']; $taxW2 = (int)$a2['tax'];
            $tax2 = mofAnnualLegalTax($db, max(0, $tb2 - $fd2), (int)$a2['mcnt'], (int)$fy, $taxW2);   // ⚖️ السنوية القانونية (المقتطع الشهري = taxw)
            $tot3 = $base2 + $exw2 + $aide2;
            $d2 = [
                'base' => $base2, 'extraw' => $exw2, 'aide' => $aide2, 'fam' => $fam2, 'trans' => $tr2,
                'tb' => $tb2, 'tax' => $tax2, 'taxw' => $taxW2,
                'tot1' => $tot3 + $fam2 + $tr2, 'tot2' => $fam2 + $tr2, 'tot3' => $tot3,
                // «تنزيلات أخرى» = الفرق الحقيقي عن الأساس الخاضع المخزَّن (الصندوق+الدرجة
                // + أي جزء غير خاضع بخيارات الموظف) — هكذا كل صف «يركب»: tot3−other = tb
                'other' => max(0, $tot3 - $tb2),
                'net350' => max(0, $tb2 - $fd2),
            ];
            $S['paid'] += $d2['tot1']; $S['trans'] += $tr2; $S['fam'] += $fam2; $S['other'] += $d2['other'];
            $S['tb'] += $tb2; $S['fd'] += $fd2; $S['net'] += $d2['net350']; $S['tax'] += $tax2;
            $rows[] = ['e' => $emp2, 'a' => $a2, 'fd' => $fd2, 'kids' => $nKids, 'benef' => $benef2,
                'mar' => $marLbl($emp2['social_status'] ?? ''), 'd' => $d2];
        }
    }
    return ['rows' => $rows, 'sum' => $S];
}

/** 🟰 الفصل إفرادياً بالطريقة التراكمية («انتبه ر5 كمان بدها تكون مجموع ر10 على أربع
 *  فصول» 2026-08-24): مبالغ الفصل = مجاميع أشهره موظفاً موظفاً، والتنزيل العائلي/الخاضع
 *  = تراكمي السنة حتى آخر الفصل − تراكمي ما قبله (mofCumTax) — فمجموع الفصول الأربعة
 *  يساوي السنوي الإفرادي (mofYearEmpData = ر5 = صفوف ر6) بالمليم حتماً. */
/** 🟰📥 (2026-12-07 «اذا تركنا الموضوع متل ما هو والفرق بنحطو ر10 4» + «ر5 بدها كل بنودها تكون مجموع ر10 1 و2 و3 و4 وكمان مبالغ ر6 لكل موظف»):
 *  ر10 كما يُقدَّم للدولة. الفصل المسجَّل «مقدَّماً» بقسم «التصريح والوصل» (filing|tax|S<id>|سنة|Q) يطلع بأرقامه المقدَّمة حرفياً،
 *  والفصل الرابع = حساب البرنامج لفصله + فرق كل فصل سابق مقدَّم (المحسوب − المقدَّم) خانةً خانة ⇒ مجموع الفصول الأربعة = ر5 = مجموع ر6 بالليرة.
 *  رواتب السنة لا تُمسّ (تسوية بالتصريح فقط). مدرسة مدرسة (كل رقم مالية بتصريحه)؛ مع فلتر فئة/ضريبة يبقى حساب البرنامج الخام. */
function mofQuarterEmpData($db, $rq, $rqy, $empFilter) {
    $rq = (int)$rq; $rqy = (int)$rqy;
    $raw = mofQuarterEmpDataRaw($db, $rq, $rqy, $empFilter);
    try {
        if ($empFilter !== '' && count(mofQuarterAgg($db, $rq, $rqy, $empFilter)['ids']) !== count(mofQuarterAgg($db, $rq, $rqy, '')['ids'])) return $raw;
        require_once __DIR__ . '/filings.php';
        $ids = activeSchoolIds(); if (empty($ids)) $ids = allActiveSchoolIdsCached();
        $ids = array_values(array_unique(array_map('intval', (array)$ids))); sort($ids);
        static $memo = []; $mk = implode('-', $ids) . '|' . $rqy . '|' . $rq . '|' . md5((string)$empFilter);
        if (isset($memo[$mk])) return $memo[$mk];
        $map = ['paid' => 'paid_tot', 'trans' => 'trans', 'fam' => 'fam', 'other' => 'other', 'tb' => 'tb', 'fd' => 'fd', 'net' => 'net', 'tax' => 'declared', 'cnt' => 'cnt'];
        $filed = function (int $sid, int $q) use ($db, $rqy, $map) {
            $d = filingsYear($db, 'tax', 'S' . $sid, $rqy)['Q' . $q] ?? []; $l = (array)($d['lines'] ?? []);
            if (!isset($l['paid_tot'], $l['tb'], $l['net'], $l['declared'])) return null;
            $o = []; foreach ($map as $k => $c) $o[$k] = (int)($l[$c] ?? 0); return $o;
        };
        $legal = ($rq === 4 && $rqy >= 2026 && $empFilter === '');   // ⚖️ ف4 يحمل فرق السنوية القانونية عن مجموع ضريبة الأشهر
        $any = $legal; if (!$any) foreach ($ids as $sid) for ($q = 1; $q <= ($rq === 4 ? 3 : $rq); $q++) if (($rq === 4 || $q === $rq) && $filed($sid, $q)) { $any = true; break 2; }
        if (!$any) return $memo[$mk] = $raw;
        $one = function (int $sid, int $q) use ($db, $rqy, $empFilter) {
            $old = $GLOBALS['msa_school_override'] ?? null; $GLOBALS['msa_school_override'] = [$sid];
            try { return mofQuarterEmpDataRaw($db, $q, $rqy, $empFilter)['sum']; } finally { if ($old === null) unset($GLOBALS['msa_school_override']); else $GLOBALS['msa_school_override'] = $old; }
        };
        $S = array_fill_keys(array_keys($map), 0);
        foreach ($ids as $sid) {
            if ($rq < 4) { $f = $filed($sid, $rq); $x = $f ?: $one($sid, $rq); }
            else { $x = $one($sid, 4);
                for ($q = 1; $q <= 3; $q++) { $f = $filed($sid, $q); if (!$f) continue; $c = $one($sid, $q); foreach ($map as $k => $_) if ($k !== 'cnt') $x[$k] += $c[$k] - $f[$k]; }
                if ($legal) { $mw = (int)$x['tax'] - 0; $sumQ = 0; for ($q = 1; $q <= 4; $q++) $sumQ += (int)$one($sid, $q)['tax'];
                    $old = $GLOBALS['msa_school_override'] ?? null; $GLOBALS['msa_school_override'] = [$sid];
                    try { $yt = (int)mofYearEmpData($db, $rqy, '')['sum']['tax']; } finally { if ($old === null) unset($GLOBALS['msa_school_override']); else $GLOBALS['msa_school_override'] = $old; }
                    $x['tax'] += $yt - $sumQ; } }
            foreach ($S as $k => $_) $S[$k] += (int)($x[$k] ?? 0);
        }
        return $memo[$mk] = ['sum' => $S, 'raw' => $raw['sum'], 'settled' => true];
    } catch (Throwable $e) { return $raw; }
}
/** حساب البرنامج الخام للفصل (بلا «المقدَّم فعلاً») — المصدر الذي كان اسمه mofQuarterEmpData */
function mofQuarterEmpDataRaw($db, $rq, $rqy, $empFilter) {
    $S = ['paid' => 0, 'trans' => 0, 'fam' => 0, 'other' => 0, 'tb' => 0, 'fd' => 0, 'net' => 0, 'tax' => 0, 'cnt' => 0];
    $ids = mofQuarterAgg($db, $rq, $rqy, $empFilter)['ids'];
    if (!$ids) return ['sum' => $S];
    $in = implode(',', array_map('intval', $ids));
    $m1 = ($rq - 1) * 3 + 1; $m3 = $rq * 3;
    $agg = $db->prepare("SELECT SUM(base_plus_echelon_lbp+extra_lbp+prime_fixe_lbp+aide_complementaire_lbp) tot3,
            SUM(family_allowance_lbp) fam, SUM(transport_lbp) trans,
            SUM(taxable_base_lbp) tb, SUM(income_tax_lbp) tax, COUNT(DISTINCT month) mcnt
        FROM monthly_salaries WHERE employee_id=? AND year=? AND month BETWEEN ? AND ?
          AND (base_plus_echelon_lbp > 0 OR net_salary_lbp > 0 OR total_due_lbp > 0)");
    foreach ($db->query("SELECT * FROM employees WHERE id IN ($in)")->fetchAll() as $e9) {
        $agg->execute([(int)$e9['id'], $rqy, $m1, $m3]);
        $q9 = $agg->fetch() ?: [];
        if (!(int)($q9['mcnt'] ?? 0)) continue;
        $C9 = mofCumTax($db, $e9, $rqy, $m3);
        $P9 = mofCumTax($db, $e9, $rqy, $m1 - 1);
        $tot39 = (int)$q9['tot3']; $tb9 = (int)$q9['tb'];
        $S['paid'] += $tot39 + (int)$q9['fam'] + (int)$q9['trans'];
        $S['trans'] += (int)$q9['trans']; $S['fam'] += (int)$q9['fam'];
        $S['other'] += max(0, $tot39 - $tb9);
        $S['tb'] += $tb9;
        $S['fd'] += $C9['fd'] - $P9['fd'];
        $S['net'] += $C9['net'] - $P9['net'];
        $S['tax'] += (int)$q9['tax'];
        $S['cnt']++;
    }
    return ['sum' => $S];
}

/** يعيد ملف تعريف المؤسسة للمالية بكل المفاتيح (الفارغ = '') */
function mofProfile($school): array {
    $defaults = ['gov'=>'','caza'=>'','town'=>'','quarter'=>'','street'=>'','cadastral'=>'','lot'=>'','building'=>'',
        'floor'=>'','fax'=>'','pob'=>'','region'=>'','email'=>'','trade_name'=>'','rep_name'=>'','rep_title'=>'',
        'contact_name'=>'','contact_reg'=>'','contact_phone'=>'','contact_fax'=>'',
        'preparer_name'=>'','preparer_reg'=>'','preparer_phone'=>'','preparer_fax'=>'','signer_name'=>'','signer_title'=>''];
    $p = [];
    if (is_array($school) && !empty($school['mof_profile'])) {
        $p = json_decode((string)$school['mof_profile'], true) ?: [];
    }
    $out = array_merge($defaults, array_intersect_key($p, $defaults));
    // فراغات ذكية من ملف المدرسة نفسه
    if ($out['email'] === '' && !empty($school['email'])) $out['email'] = (string)$school['email'];
    return $out;
}

function ensureEmployeeFlagColumns() {
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        $db = getDB();
        if (!msaHasCol($db, 'employees', 'apply_family_deduction')) {
            $db->exec("ALTER TABLE employees ADD COLUMN apply_family_deduction TINYINT(1) NOT NULL DEFAULT 1");
        }
        // خيارا التعويض العائلي (2026-08-06): احتساب تعويض الزوج/الزوجة والأولاد أو لا
        if (!msaHasCol($db, 'employees', 'count_spouse_allowance')) {
            $db->exec("ALTER TABLE employees ADD COLUMN count_spouse_allowance TINYINT(1) NOT NULL DEFAULT 1");
        }
        if (!msaHasCol($db, 'employees', 'count_children_allowance')) {
            $db->exec("ALTER TABLE employees ADD COLUMN count_children_allowance TINYINT(1) NOT NULL DEFAULT 1");
        }
        // خيار «زيادة الزوج بالتنزيل العائلي: تُعطى/لا تُعطى» (2026-08-06 بطلب المستخدم —
        // قانوناً الزيادة عن «الزوجة التي لا تعمل»، والمرأة لا تأخذها عن زوج قادر على العمل)
        // 🔴 «طفي زيادة الزوج» (2026-08-23): الافتراضي مطفأ — تُضوّى بقرار المستخدم لكل موظف
        if (!msaHasCol($db, 'employees', 'grant_spouse_addition')) {
            $db->exec("ALTER TABLE employees ADD COLUMN grant_spouse_addition TINYINT(1) NOT NULL DEFAULT 0");
        }
        // خيار «تنزيل الأولاد بالضريبة: يُعطى/لا» («لو عندها اولاد او الزوج لا يعمل اذا انا
        // مطفي التنزيل عليهن ما لازم يحسب — بس تنزيل الاستاذ لوحدو» — 2026-08-23)
        // 🔴 «هيدا الزر يكون مطفي تلقائيا حتى انا اذا بدي ضوي»: الافتراضي مطفأ — يُضوّى يدوياً لكل موظف
        if (!msaHasCol($db, 'employees', 'grant_children_addition')) {
            $db->exec("ALTER TABLE employees ADD COLUMN grant_children_addition TINYINT(1) NOT NULL DEFAULT 0");
        }
        // 🧾 (2026-10-12) خيار «حسم نصف الراتب لصندوق التعويضات بشهر ت1 من سنة يحدّدها المستخدم» — NULL = مطفأ (الافتراضي للجميع)
        if (!msaHasCol($db, 'employees', 'eoc_half_salary_year')) {
            $db->exec("ALTER TABLE employees ADD COLUMN eoc_half_salary_year SMALLINT NULL DEFAULT NULL");
        }
        // 📧 (2026-10-12) خيار المدرسة: الإرسال من إيميل البرنامج (program، الافتراضي) أو من إيميل المدرسة (school — SMTP بإعدادات البريد)
        if (!msaHasCol($db, 'schools', 'email_sender_mode')) {
            $db->exec("ALTER TABLE schools ADD COLUMN email_sender_mode VARCHAR(10) NOT NULL DEFAULT 'program'");
        }
    } catch (Exception $e) { /* لا نكسر الصفحة — يُعاد بالفتحة التالية */ }
}

/**
 * 🩹 شفاء ذاتي مرّة واحدة (2026-08-06 — «بدي البرنامج يشتغل كل شي صح وحسب القوانين
 * اللبنانية»): تطبيق قاعدة تجزئة التنزيل والشطور بمدة العمل (دليل وزارة المالية ص55)
 * على المخزّن — يُعاد حساب غير ذوي الـ12 شهراً الخاضعين للضريبة (المعدّين) للسنة
 * الحالية والسنين المفتوحة اللاحقة، فتتصحّح ضريبتهم على المعادلة القانونية (×12/÷12).
 * ذوو الـ12 شهراً لا يتغيّرون (المعادلتان متطابقتان لهم). idempotent.
 */
/**
 * 🩹 شفاء ذاتي مرّة واحدة (2026-08-23 — «ضريبة مايا ابي حبيب 0 وهيدا غلط»): مايا أبي حبيب
 * (1754) قرّر المستخدم أن تنزيلها العائلي شخصي فقط («بس تنزيل الاستاذ لوحدو») — تُطفأ
 * زيادة الزوج وتنزيل الأولاد بملفها ويُعاد احتساب أشهرها المخزّنة من السنة الدراسية
 * 2025-2026 وما بعدها (فتظهر ضريبتها الفعلية بدل الصفر القديم المحسوب بالتنزيل الكامل).
 * يعمل محلياً وأونلاين معاً (النشر يوصله والهيدر يشغّله مرة واحدة). idempotent.
 */
function healMayaTaxFlags20260823() {
    $flag = 'maya_taxflags_2026_08_23';
    if (getSetting($flag, '') !== '') return;
    try {
        $db = getDB();
        ensureEmployeeFlagColumns();
        if (function_exists('set_time_limit')) @set_time_limit(300);
        $ok = $db->query("SELECT id FROM employees WHERE id = 1754 AND last_name_ar LIKE '%حبيب%'")->fetch();
        if ($ok) {
            $db->exec("UPDATE employees SET grant_spouse_addition = 0, grant_children_addition = 0 WHERE id = 1754");
            require_once __DIR__ . '/payroll_calculator.php';
            foreach ($db->query("SELECT DISTINCT school_year FROM monthly_salaries WHERE employee_id = 1754 AND school_year >= '2025-2026' ORDER BY school_year")->fetchAll(PDO::FETCH_COLUMN) as $sy) {
                try { recalcEmployeeYear(1754, $sy); } catch (Throwable $e) {}
            }
        }
        setSetting($flag, date('Y-m-d H:i'));
    } catch (Throwable $e) { /* لا تكسر الصفحة — يُعاد بالفتحة التالية */ }
}

/**
 * 🩹 شفاء ذاتي مرّة واحدة (2026-08-23 — «صحح الحالات وضوي المفاتيح»): تصحيح الوضع
 * العائلي لموظفي سيدة النجاة من إخراجات القيد العائلية المقروءة (كانوا كلهم «عازب»
 * بالبرنامج خطأً) + تضوية مفتاح «تنزيل الأولاد» لمن لديهم أولاد دون 18 حصراً (معيار
 * المستخدم) + زيادة الزوج مطفأة (نمط مايا) + عدد الأولاد = الأولاد دون 18 (المستفاد
 * عنهم ضريبياً) ثم إعادة احتساب سنواتهم من 2025-2026. idempotent — يعمل محلياً وأونلاين.
 */
function healNajatCivilStatus20260823() {
    $flag = 'najat_civil_status_2026_08_23';
    if (getSetting($flag, '') !== '') return;
    try {
        $db = getDB();
        ensureEmployeeFlagColumns();
        if (function_exists('set_time_limit')) @set_time_limit(600);
        // [id, جزء من الشهرة للتثبّت, الوضع, عدد الأولاد (<18), gsa, gca]
        $fix = [
            [1546, 'زوبا',    'marie_3_enfants',   3, 0, 1], // جونا: توأم 2013 + 2019
            [1826, 'شرو',     'marie_2_enfants',   2, 0, 1], // ديانا: 2020 + 2021
            [68,   'منصور',   'marie_2_enfants',   2, 0, 1], // مرسال: 2009 + 2011 (والكبيران فوق 18)
            [51,   'كرم',     'marie_1_enfant',    1, 0, 1], // دوللي: 2014
            [1224, 'خاطر',    'marie_1_enfant',    1, 0, 1], // فاليسا: ~2024
            [1840, 'السكاف',  'marie_1_enfant',    1, 0, 1], // كارين: 2025
            [425,  'فاخوري',  'marie_1_enfant',    1, 0, 1], // ميراي: 11/2024
            [968,  'برباري',  'veuf_2_enfants',    2, 0, 1], // إليانا: أرملة + ~2009 و~2012
            [1066, 'قاصوف',   'marie_sans_enfants', 0, 0, 0], // الين: أولادها فوق 18
            [61,   'القارح',  'marie_sans_enfants', 0, 0, 0], // لينا: فوق 18
            [65,   'غنيمه',   'marie_sans_enfants', 0, 0, 0], // مارينا: الأصغر بلغ 18 بآب 2026
            [1138, 'يعقوب',   'marie_sans_enfants', 0, 0, 0], // هيلاني: فوق 18
            [62,   'عازار',   'marie_sans_enfants', 0, 0, 0], // مادونا: أولاد غير مؤكّدين — نسخة أوضح
            [53,   'قرعه',    'veuf_sans_enfants',  0, 0, 0], // زينة: أرملة، أولادها فوق 18
        ];
        require_once __DIR__ . '/payroll_calculator.php';
        $st = $db->prepare("UPDATE employees SET social_status=?, number_of_children=?, grant_spouse_addition=?, grant_children_addition=? WHERE id=? AND last_name_ar LIKE ?");
        foreach ($fix as [$id, $nm, $ss, $ch, $gsa, $gca]) {
            $st->execute([$ss, $ch, $gsa, $gca, $id, '%' . $nm . '%']);
            if ($st->rowCount() >= 0) {
                foreach ($db->query("SELECT DISTINCT school_year FROM monthly_salaries WHERE employee_id = " . (int)$id . " AND school_year >= '2025-2026' ORDER BY school_year")->fetchAll(PDO::FETCH_COLUMN) as $sy) {
                    try { recalcEmployeeYear((int)$id, $sy); } catch (Throwable $e) {}
                }
            }
        }
        setSetting($flag, date('Y-m-d H:i'));
    } catch (Throwable $e) { /* لا تكسر الصفحة — يُعاد بالفتحة التالية */ }
}

/**
 * 💡 اقتراحات ضريبية من إخراجات القيد («لازم يضوي بالبرنامج وانا بساعتها بطبق او لاء»
 * — 2026-08-23): جدول ذاتي التركيب يحمل ما قُرئ من إخراجات القيد العائلية كاقتراحات؛
 * إشارة حمراء تضوي بالقائمة عند وجود معلَّق، والمستخدم يقرّر «طبّق» أو «تجاهل» من صفحة
 * «اقتراحات من إخراج القيد». القراءات الجديدة تُزرَع هنا (source_key يمنع التكرار).
 */
function ensureTaxSuggestions20260823() {
    static $done = false;
    if ($done) return;
    $done = true;
    // 🚀 (2026-10-02 «سرعة صاروخ»): التركيب والزرع مرّة واحدة — كانا يُعادان عند فتح **كل** صفحة (CREATE + 16 INSERT IGNORE)
    if (getSetting('tax_suggestions_seeded_20260823', '') !== '') return;
    try {
        $db = getDB();
        $db->exec("CREATE TABLE IF NOT EXISTS tax_suggestions (
            id INT AUTO_INCREMENT PRIMARY KEY,
            source_key VARCHAR(80) UNIQUE,
            employee_id INT NULL,
            school_id INT NULL,
            emp_name VARCHAR(160) NULL,
            title VARCHAR(255) NOT NULL,
            details TEXT NULL,
            proposed TEXT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'pending',
            created_at DATETIME NULL,
            decided_at DATETIME NULL
        ) DEFAULT CHARSET=utf8mb4");
        // زرع قراءات سيدة النجاة (22 إخراجاً — 2026-08-23): المطبَّق موثَّق والمعلَّق بانتظار قراره
        $ins = $db->prepare("INSERT IGNORE INTO tax_suggestions (source_key, employee_id, school_id, emp_name, title, details, proposed, status, created_at, decided_at) VALUES (?,?,?,?,?,?,?,?,NOW(),?)");
        $J = fn($a) => json_encode($a, JSON_UNESCAPED_UNICODE);
        $rows = [
            ['najat_1546', 1546, 3, 'جونا زوبا', 'متزوجة من روجيه نادر + 3 أولاد دون 18', 'إخراج القيد: توأم ماريا وإلاريا (2013 — 13 سنة) + شريل (2019 — 7 سنوات). كانت «عزباء» بالبرنامج.', $J(['social_status'=>'marie_3_enfants','number_of_children'=>3,'grant_children_addition'=>1,'grant_spouse_addition'=>0]), 'applied', date('Y-m-d H:i:s')],
            ['najat_1826', 1826, 3, 'ديانا شرو', 'متزوجة من ميشال عبود (2017) + ولدان دون 18', 'إخراج القيد: جويا (2020 — 6 سنوات) + شربل (2021 — 4 سنوات).', $J(['social_status'=>'marie_2_enfants','number_of_children'=>2,'grant_children_addition'=>1,'grant_spouse_addition'=>0]), 'applied', date('Y-m-d H:i:s')],
            ['najat_68', 68, 3, 'مرسال منصور', 'متزوجة من ميلاد السروجي + ولدان دون 18 (من أصل 4)', 'إخراج القيد: رومي (2003) وروبين (2004) فوق 18 + ريبيكا (2009 — 17 سنة) وريا (2011 — 15 سنة).', $J(['social_status'=>'marie_2_enfants','number_of_children'=>2,'grant_children_addition'=>1,'grant_spouse_addition'=>0]), 'applied', date('Y-m-d H:i:s')],
            ['najat_968', 968, 3, 'إليانا برباري', 'أرملة (الزوج توفي 2015) + ولدان دون 18', 'قيد سوري: ولدان مواليد ~2009 (17 سنة) و~2012 (14 سنة) — الأعمار تقريبية.', $J(['social_status'=>'veuf_2_enfants','number_of_children'=>2,'grant_children_addition'=>1,'grant_spouse_addition'=>0]), 'applied', date('Y-m-d H:i:s')],
            ['najat_51', 51, 3, 'دوللي كرم', 'متزوجة + بنت دون 18', 'إخراج القيد: ألكسيا مارتينا (2014 — 12 سنة).', $J(['social_status'=>'marie_1_enfant','number_of_children'=>1,'grant_children_addition'=>1,'grant_spouse_addition'=>0]), 'applied', date('Y-m-d H:i:s')],
            ['najat_1224', 1224, 3, 'فاليسا خاطر', 'متزوجة من فريدي أبي أنطون + ولد رضيع', 'إخراج القيد: ولد مواليد ~2024.', $J(['social_status'=>'marie_1_enfant','number_of_children'=>1,'grant_children_addition'=>1,'grant_spouse_addition'=>0]), 'applied', date('Y-m-d H:i:s')],
            ['najat_1840', 1840, 3, 'كارين السكاف', 'متزوجة من ماريو الجد (2024) + طفل رضيع', 'إخراج القيد: مايكل (10/9/2025).', $J(['social_status'=>'marie_1_enfant','number_of_children'=>1,'grant_children_addition'=>1,'grant_spouse_addition'=>0]), 'applied', date('Y-m-d H:i:s')],
            ['najat_425', 425, 3, 'ميراي فاخوري', 'متزوجة من ردي غصين (2025) + بنت رضيعة', 'إخراج القيد: جايمي (28/11/2024).', $J(['social_status'=>'marie_1_enfant','number_of_children'=>1,'grant_children_addition'=>1,'grant_spouse_addition'=>0]), 'applied', date('Y-m-d H:i:s')],
            ['najat_1066', 1066, 3, 'الين قاصوف', 'متزوجة من جان القارح — كل الأولاد فوق 18', 'إخراج القيد: ديزيري (1995) وديانا (1997) تزوّجتا + جاك (2003 — 23 سنة).', $J(['social_status'=>'marie_sans_enfants','number_of_children'=>0,'grant_children_addition'=>0,'grant_spouse_addition'=>0]), 'applied', date('Y-m-d H:i:s')],
            ['najat_61', 61, 3, 'لينا القارح', 'متزوجة من بيار القارح — كل الأولاد فوق 18', 'إخراج القيد: جيمي (1999) + جان (2002).', $J(['social_status'=>'marie_sans_enfants','number_of_children'=>0,'grant_children_addition'=>0,'grant_spouse_addition'=>0]), 'applied', date('Y-m-d H:i:s')],
            ['najat_65', 65, 3, 'مارينا غنيمه', 'متزوجة من طنوس العشي — الأصغر بلغ 18 في 1/8/2026', 'إخراج القيد: بندليون (2004) + أيوب (2007) + لبيب (1/8/2008).', $J(['social_status'=>'marie_sans_enfants','number_of_children'=>0,'grant_children_addition'=>0,'grant_spouse_addition'=>0]), 'applied', date('Y-m-d H:i:s')],
            ['najat_1138', 1138, 3, 'هيلاني يعقوب', 'متزوجة — ولداها فوق 18 (الصورة ضعيفة)', 'إخراج القيد: ولدان ~1992 و~1995. يُستحسن نسخة أوضح للأرشيف.', $J(['social_status'=>'marie_sans_enfants','number_of_children'=>0,'grant_children_addition'=>0,'grant_spouse_addition'=>0]), 'applied', date('Y-m-d H:i:s')],
            ['najat_53', 53, 3, 'زينة قرعه', 'أرملة (الزوج توفي 2023) — ولداها فوق 18', 'إخراج القيد: نقولا (2003) + شربل (2005).', $J(['social_status'=>'veuf_sans_enfants','number_of_children'=>0,'grant_children_addition'=>0,'grant_spouse_addition'=>0]), 'applied', date('Y-m-d H:i:s')],
            ['najat_62', 62, 3, 'مادونا عازار', '⚠️ متزوجة من ناجي عبدالله + ولدان بأعمار غير مؤكّدة (~16-21)', 'الخط غير واضح بإخراجها — طُبّق مؤقتاً «متزوجة بلا أولاد قاصرين». إن ثبت ولد دون 18 بنسخة أوضح: طبّق الاقتراح ليُضاف ولد واحد.', $J(['social_status'=>'marie_1_enfant','number_of_children'=>1,'grant_children_addition'=>1,'grant_spouse_addition'=>0]), 'pending', null],
            ['najat_1387', 1387, 3, 'كميل مرعي', '⚠️ الملف المرفوع بخانة إخراج القيد ليس إخراج قيد', 'الملف سكرين شوت واتساب — يُطلب رفع إخراج القيد العائلي الصحيح عبر رابط التحديث.', null, 'pending', null],
            ['maxim_38', 38, 2, 'دنيا القزي', '⚠️ الملف المرفوع بخانة إخراج القيد جواز سفر', 'دنيا القزي (القديس مكسيموس) رفعت جواز سفر بدل إخراج القيد — يُطلب رفع الصحيح.', null, 'pending', null],
        ];
        foreach ($rows as $r) $ins->execute($r);
        setSetting('tax_suggestions_seeded_20260823', date('Y-m-d H:i'));
    } catch (Throwable $e) { /* لا تكسر الصفحة */ }
}

/** عدد الاقتراحات المعلّقة (لإضاءة الإشارة بالقائمة) —
 *  📅 «بدي اساتذة نفس السنة» (p1 — 2026-08-25): بنفس نطاق صفحة الاقتراحات
 *  (المدرسة المختارة + موظفو السنة المعروضة فقط) حتى يطابق الرقمُ المعروضَ فيها */
function taxSuggestionsPendingCount(): int {
    try {
        ensureTaxSuggestions20260823();
        [$yf, $yp] = yearEmploymentFilter(activeSchoolYear(), 'e.');
        $q = getDB()->prepare("SELECT COUNT(*) FROM tax_suggestions ts
            JOIN employees e ON e.id = ts.employee_id AND e.is_deleted = 0
            WHERE ts.status = 'pending' AND " . schoolScopeWhere('ts.school_id') . $yf);
        $q->execute($yp);
        return (int)$q->fetchColumn();
    } catch (Throwable $e) { return 0; }
}

/**
 * 🩹 شفاء ذاتي مرّة واحدة (2026-08-23 — «طفي زيادة الزوج» + «الا قراري انا وانت اكيد
 * بتكون باعتلي رسالة»): زيادة الزوج/الزوجة تُطفأ تلقائياً لكل الموظفين (كمفتاح الأولاد)
 * — تُضوّى بقرار المستخدم فقط. المتأثرون (متزوج + الزوج لا يعمل + كانت الزيادة مضوّاة):
 * يُعاد احتساب سنواتهم من السنة الجارية + **رسالة لكل واحد بصفحة الاقتراحات** (تضوي
 * بالقائمة) فيها زر «طبّق» يعيد له الزيادة إن قرّر المستخدم. idempotent — محلياً وأونلاين.
 */
function healSpouseAdditionOff20260823() {
    $flag = 'spouse_addition_off_2026_08_23';
    if (getSetting($flag, '') !== '') return;
    try {
        $db = getDB();
        ensureEmployeeFlagColumns();
        ensureTaxSuggestions20260823();
        if (function_exists('set_time_limit')) @set_time_limit(600);
        // المتأثرون قبل الإطفاء (كانوا يأخذون الزيادة فعلاً)
        $aff = $db->query("SELECT id, school_id, COALESCE(NULLIF(TRIM(CONCAT(first_name_ar,' ',last_name_ar)),''), TRIM(CONCAT(first_name_fr,' ',last_name_fr))) nm
            FROM employees WHERE is_deleted=0 AND social_status LIKE 'marie%' AND COALESCE(spouse_works,0)=0
              AND COALESCE(apply_family_deduction,1)=1 AND COALESCE(grant_spouse_addition,1)=1 AND tax_subject=1")->fetchAll(PDO::FETCH_ASSOC);
        // الإطفاء للجميع + الافتراضي مطفأ
        $db->exec("UPDATE employees SET grant_spouse_addition = 0");
        try { $db->exec("ALTER TABLE employees MODIFY COLUMN grant_spouse_addition TINYINT(1) NOT NULL DEFAULT 0"); } catch (Throwable $e) {}
        // إعادة احتساب المتأثرين من السنة الجارية + رسالة قرار لكل واحد
        require_once __DIR__ . '/payroll_calculator.php';
        $cur = currentSchoolYear();
        $ins = $db->prepare("INSERT IGNORE INTO tax_suggestions (source_key, employee_id, school_id, emp_name, title, details, proposed, status, created_at) VALUES (?,?,?,?,?,?,?, 'pending', NOW())");
        foreach ($aff as $a) {
            foreach ($db->query("SELECT DISTINCT school_year FROM monthly_salaries WHERE employee_id = " . (int)$a['id'] . " AND school_year >= " . $db->quote($cur) . " ORDER BY school_year")->fetchAll(PDO::FETCH_COLUMN) as $sy) {
                try { recalcEmployeeYear((int)$a['id'], $sy); } catch (Throwable $e) {}
            }
            $ins->execute(['gsa_off_' . (int)$a['id'], (int)$a['id'], (int)$a['school_id'], $a['nm'],
                'انطفت عنه زيادة الزوج/الزوجة تلقائياً — قرارك إذا بتتضوّى',
                'متزوج والزوج/الزوجة لا يعمل وكان يأخذ زيادة الزوج (225 مليوناً سنوياً) قبل قاعدة «الإطفاء التلقائي». إن أردت إعادتها له اكبس «نعم»، وإذا ما بدك التنزيل «كلا».',
                json_encode(['grant_spouse_addition' => 1], JSON_UNESCAPED_UNICODE)]);
        }
        setSetting($flag, date('Y-m-d H:i') . ' (' . count($aff) . ' متأثراً)');
    } catch (Throwable $e) { /* لا تكسر الصفحة — يُعاد بالفتحة التالية */ }
}

/**
 * 👶📅 أولاد الموظفين بتواريخ ولادتهم («يشيل التنزيل من تاريخ بلوغ 18» — 2026-08-23):
 * جدول ذاتي التركيب + عمود «تاريخ بدء عمل الزوج» + زرع أولاد سيدة النجاة من إخراجات
 * القيد المقروءة (بتواريخهم الفعلية) فيتوقف تنزيل كل ولد تلقائياً من شهر بلوغه الـ18.
 */
function ensureEmployeeChildren20260823() {
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        $db = getDB();
        $db->exec("CREATE TABLE IF NOT EXISTS employee_children (
            id INT AUTO_INCREMENT PRIMARY KEY,
            employee_id INT NOT NULL,
            child_name VARCHAR(120) NULL,
            birth_date DATE NOT NULL,
            source VARCHAR(40) NULL,
            UNIQUE KEY uq_child (employee_id, child_name, birth_date)
        ) DEFAULT CHARSET=utf8mb4");
        if (!msaHasCol($db, 'employees', 'spouse_work_start_date')) {
            $db->exec("ALTER TABLE employees ADD COLUMN spouse_work_start_date DATE NULL");
        }
        // 📅👶 (10/12/2026) التنزيل العائلي «من شهر» + جنس الولد + إثبات السنة (إفادة جامعة / إخراج قيد) — راجع familyDeductionChildrenStrict
        if (!msaHasCol($db, 'employees', 'family_deduction_from')) $db->exec("ALTER TABLE employees ADD COLUMN family_deduction_from DATE NULL");
        if (!msaHasCol($db, 'employee_children', 'sexe')) $db->exec("ALTER TABLE employee_children ADD COLUMN sexe CHAR(1) NULL");
        // 🤝 (11/12/2026) «هيك منكون عرفنا اذا ازواجهن تعمل او لا»: 1 = أحدهم كبس نعم/كلا على «الزوج/الزوجة يعمل» (الخانة الفاضية ليست جواباً)
        if (!msaHasCol($db, 'employees', 'spouse_works_confirmed')) $db->exec("ALTER TABLE employees ADD COLUMN spouse_works_confirmed TINYINT(1) NOT NULL DEFAULT 0");
        $db->exec("CREATE TABLE IF NOT EXISTS employee_child_proofs (
            id INT AUTO_INCREMENT PRIMARY KEY,
            child_id INT NOT NULL,
            school_year VARCHAR(9) NOT NULL,
            kind VARCHAR(10) NOT NULL,
            file VARCHAR(255) NULL,
            created_at DATETIME NULL,
            UNIQUE KEY uq_proof (child_id, school_year)
        ) DEFAULT CHARSET=utf8mb4");
        if (getSetting('children_seed_najat_2026_08_23', '') !== '') return;
        // زرع أولاد سيدة النجاة من إخراجات القيد المقروءة (التقريبي معلَّم بمصدره)
        $rows = [
            [1546, 'ماريا نادر', '2013-07-08'], [1546, 'إلاريا نادر', '2013-07-08'], [1546, 'شريل نادر', '2019-04-02'],
            [1826, 'جويا عبود', '2020-02-12'], [1826, 'شربل عبود', '2021-12-17'],
            [68, 'رومي السروجي', '2003-04-17'], [68, 'روبين السروجي', '2004-06-25'], [68, 'ريبيكا السروجي', '2009-05-13'], [68, 'ريا السروجي', '2011-08-18'],
            [51, 'ألكسيا مارتينا', '2014-04-04'],
            [1224, 'ولد أبي أنطون (تقريبي)', '2024-08-02'],
            [1840, 'مايكل الجد', '2025-09-10'],
            [425, 'جايمي غصين', '2024-11-28'],
            [968, 'بيتر (تقريبي)', '2009-09-04'], [968, 'بيير (تقريبي)', '2012-08-31'],
            [1066, 'ديزيري القارح', '1995-10-11'], [1066, 'ديانا القارح', '1997-08-14'], [1066, 'جاك القارح', '2003-08-29'],
            [61, 'جيمي القارح', '1999-11-10'], [61, 'جان القارح', '2002-06-18'],
            [65, 'بندليون العشي', '2004-04-20'], [65, 'أيوب العشي', '2007-02-19'], [65, 'لبيب العشي', '2008-08-01'],
            [53, 'نقولا صليبا', '2003-03-11'], [53, 'شربل صليبا', '2005-07-25'],
        ];
        msaLookupFlush(); $ins = $db->prepare("INSERT IGNORE INTO employee_children (employee_id, child_name, birth_date, source) VALUES (?,?,?, 'family_doc')");
        foreach ($rows as $r) {
            // لا تزرع إلا إذا الموظف موجود (قاعدة أونلاين/محلي متطابقة الأرقام)
            $ok = $db->query("SELECT id FROM employees WHERE id = " . (int)$r[0])->fetch();
            if ($ok) $ins->execute($r);
        }
        setSetting('children_seed_najat_2026_08_23', date('Y-m-d H:i'));
    } catch (Throwable $e) { /* لا تكسر الصفحة */ }
}

/**
 * 🩹 شفاء ذاتي مرّة واحدة (2026-08-23): بعد زرع أولاد سيدة النجاة بتواريخهم، يُعاد
 * احتساب أشهر أصحابهم المخزّنة من السنة الجارية فتسري أتمتة «سقوط تنزيل الولد من شهر
 * بلوغه الـ18» على السنوات المولّدة مسبقاً أيضاً (2026-2027+). idempotent — محلياً وأونلاين.
 */
function healChildrenAutomation20260823() {
    $flag = 'children_automation_2026_08_23';
    if (getSetting($flag, '') !== '') return;
    try {
        $db = getDB();
        ensureEmployeeChildren20260823();
        if (function_exists('set_time_limit')) @set_time_limit(600);
        require_once __DIR__ . '/payroll_calculator.php';
        $cur = currentSchoolYear();
        foreach ($db->query("SELECT DISTINCT employee_id FROM employee_children")->fetchAll(PDO::FETCH_COLUMN) as $eid) {
            foreach ($db->query("SELECT DISTINCT school_year FROM monthly_salaries WHERE employee_id = " . (int)$eid . " AND school_year >= " . $db->quote($cur) . " ORDER BY school_year")->fetchAll(PDO::FETCH_COLUMN) as $sy) {
                try { recalcEmployeeYear((int)$eid, $sy); } catch (Throwable $e) {}
            }
        }
        setSetting($flag, date('Y-m-d H:i'));
    } catch (Throwable $e) { /* لا تكسر الصفحة */ }
}

function healLawfulTaxProration20260806() {
    $flag = 'lawful_tax_proration_2026_08_06';
    if (getSetting($flag, '') !== '') return;
    try {
        $db = getDB();
        require_once __DIR__ . '/payroll_calculator.php';
        if (function_exists('set_time_limit')) @set_time_limit(600);
        $q = $db->prepare("SELECT DISTINCT ms.employee_id, ms.school_year FROM monthly_salaries ms
            JOIN employees e ON e.id = ms.employee_id
            WHERE e.is_deleted = 0 AND e.payment_months_per_year <> 12 AND e.tax_subject = 1
              AND " . salaryConfigSql('e.') . "
              AND ms.school_year >= ?");
        $q->execute([currentSchoolYear()]);
        $n = 0;
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $r) {
            try { recalcEmployeeYear((int)$r['employee_id'], $r['school_year']); $n++; } catch (Exception $e2) {}
        }
        setSetting($flag, date('Y-m-d H:i:s') . " ($n)");
        if ($n) logAudit('heal_lawful_tax_proration', 'monthly_salaries', 0, null, ['recalcs' => $n]);
    } catch (Exception $e) { /* يُعاد بالفتحة التالية */ }
}

/**
 * 🩹 شفاء ذاتي مرّة واحدة (2026-08-06 بأمر المستخدم الصريح «الملف اللي ما في اسم الأب شيلو»):
 * الموظف ذو الملفين بنفس المؤسسة وكلاهما قابض بالسنة الحالية — يُشال الملف الذي **ليس فيه
 * اسم أب حقيقي** (فارغ أو نقاط أو حرف واحد = placeholder المنقول) ويبقى الملف الكامل.
 * حذف ناعم (is_deleted=1) قابل للاسترجاع + سجلّ تدقيق. المطابقة بالاسم لا بالرقم (يعمل
 * أونلاين مهما اختلفت الأرقام). أمان: إن كان كلا الملفين بلا أب حقيقي (جان عاد) أو كلاهما
 * بأب حقيقي (شخصان مثل ريتا/ماريا حليحل) → لا يُمَسّ شيء، القرار يدوي.
 */
function healRemoveNoFatherDuplicates20260806() {
    $flag = 'remove_nofather_dups_2026_08_06';
    if (getSetting($flag, '') !== '') return;
    try {
        $db = getDB();
        $q = $db->prepare("SELECT e.id, e.school_id, CONCAT(e.first_name_ar,' ',e.last_name_ar) nm, e.father_name_ar
            FROM employees e WHERE e.is_deleted = 0
              AND EXISTS (SELECT 1 FROM monthly_salaries ms WHERE ms.employee_id = e.id AND ms.school_year = ? AND ms.net_salary_lbp > 0)");
        $q->execute([currentSchoolYear()]);
        $groups = [];
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $r) $groups[$r['school_id'] . '|' . $r['nm']][] = $r;
        $realFather = function ($f) { return mb_strlen(str_replace('.', '', trim((string)$f))) >= 2; };
        $removed = [];
        foreach ($groups as $g) {
            if (count($g) < 2) continue;
            $with = array_filter($g, function ($r) use ($realFather) { return $realFather($r['father_name_ar']); });
            $without = array_filter($g, function ($r) use ($realFather) { return !$realFather($r['father_name_ar']); });
            if (!$with || !$without) continue; // كلاهما بلا أب أو كلاهما بأب → قرار يدوي
            foreach ($without as $r) {
                $db->prepare("UPDATE employees SET is_deleted = 1 WHERE id = ?")->execute([(int)$r['id']]);
                $removed[] = $r['nm'] . ' (#' . $r['id'] . ')';
            }
        }
        setSetting($flag, date('Y-m-d H:i:s'));
        if ($removed) logAudit('heal_remove_nofather_dups', 'employees', 0, null, ['removed' => $removed]);
    } catch (Exception $e) { /* لا نعطّل الصفحة — يُعاد بالفتحة التالية */ }
}

/**
 * 👨‍👩‍👧 الوضع العائلي بخانات واضحة (طلبه 2026-09-10 «متزوج أم أعزب؟ نعم/كلا — الزوجة تعمل؟ نعم/كلا — عدد الأولاد»):
 * المخزّن يبقى مفتاح القانون social_status (celibataire / marie_N_enfants / veuf_N_enfants) لأن جدول
 * التنزيل العائلي وكل الكشوف تقرأه — الفورم يعرضه نوعاً + عدد أولاد ويعيد تركيبه عند الحفظ.
 *   - splitSocialStatus('marie_2_enfants') = ['marie', 2] · 'celibataire' = ['celibataire', 0]
 *   - composeSocialStatus('marie', 7) = 'marie_5_enfants' (سقف القانون 5) · ('celibataire', 3) = 'celibataire'
 *     (العازب لا فئة أولاد له بالقانون — العدد يُحفظ بـnumber_of_children فقط، فلا يتغيّر تنزيل أحد).
 */
function splitSocialStatus($status): array {
    $s = (string)$status;
    if (preg_match('/^(marie|veuf|divorce)(?:_(sans_enfants|(\d+)_enfants?))?$/', $s, $m)) {
        return [$m[1], isset($m[3]) && $m[3] !== '' ? (int)$m[3] : 0];
    }
    return ['celibataire', 0];
}
function composeSocialStatus($kind, $children): string {
    $kind = (string)$kind;
    if (!in_array($kind, ['marie', 'veuf', 'divorce'], true)) {
        // قيمة كاملة قديمة (marie_2_enfants…) تمرّ كما هي؛ وإلا عازب
        return preg_match('/^(marie|veuf|divorce)_/', $kind) ? $kind : 'celibataire';
    }
    $n = max(0, min(5, (int)$children));
    return $kind . ($n === 0 ? '_sans_enfants' : ($n === 1 ? '_1_enfant' : '_' . $n . '_enfants'));
}

/**
 * 🔴 المصدر الوحيد للتنزيل العائلي السنوي الساري لموظف (2026-08-06، حالة زاهية الحاج):
 * يعتمده المحرّك وكل الكشوف وتصاريح ر5/ر10 — فلا يختلف رقم عن رقم.
 *   - زرّ «تطبيق التنزيل العائلي» بملفه مطفأ ⇒ 0.
 *   - «الزوج/الزوجة يعمل» ✓ **أو** زرّ «زيادة الزوج: لا تُعطى» بملفه ⇒ تُحذف **زيادة
 *     الزوج** (فرق «متأهل بلا أولاد» عن «عازب»، حالياً 225 مليون) — فيبقى التنزيل
 *     الشخصي + حصص الأولاد فقط. (قانوناً المادة 31: الزيادة عن «الزوجة التي لا تعمل»؛
 *     المرأة لا تأخذها عن زوج قادر على العمل — القرار النهائي بيد المستخدم عبر الزرّ.)
 * $asOf: تاريخ السريان (أحدث قيم effective_from ≤ التاريخ).
 */
/**
 * 🚀 (2026-10-02 «بدي سرعة البرنامج صاروخ»): ذاكرة قراءة للطلب الواحد — جداول القانون (التنزيل العائلي، الشطور، أسعار الصرف)
 * وأولاد الموظف كانت تُسأل قاعدة البيانات عنها آلاف المرّات بالصفحة الواحدة (الرواتب الشهرية: +30 ألف سؤال، أغلبها مكرّر حرفياً).
 * تعمل فقط بطلبات العرض (GET) بالمتصفّح — أي حفظ (POST) والفحص الشامل (CLI) يقرآن طازجاً دائماً؛ و msaLookupFlush() تفرّغها
 * عند أي كتابة على هذه الجداول داخل الطلب نفسه.
 */
function &msaLookupMemo(): array { static $m = []; return $m; }
/**
 * 🚪🩹 (2026-10-03 بكلماته «شيلهم كلهن» ثم «من 2026-2027 بس» — بعدما رأى اللائحة بالأسماء): شفاء مرّة واحدة يشيل أشهر سنة
 * 2026-2027 **فقط** للأربعين المنقولين إليها براتب محسوب من ملفهم مع أنّه لم يُدفَع لهم شيء بسنة 2025-2026 (فتح السنة القديم).
 * اللائحة مقفلة بالأرقام التي عُرضت عليه — لا يلمس أحداً غيرهم. ملفّاتهم ودرجاتهم وكل السنين السابقة تبقى كما هي.
 * صمّامات لكل موظف (يُتخطّى إن اختلّ أحدها): لا راتب فعلي له بـ2025-2026 · لا شهر مدفوع له بـ2026-2027 · سنة مدرسته غير مقفلة.
 * نسخة كاملة عن الأشهر قبل الحذف بجدول _ms_bk_carried20261003 (للاسترجاع: INSERT … SELECT منه) + سجلّ audit لكل موظف.
 */
function healCarriedNoPay20261003(): void {
    if (getSetting('heal_carried_nopay_20261003', '') !== '') return;
    $ids = [1797, 1534, 1657, 1794, 1759, 1659, 1760, 1341, 1749, 889, 1460, 1536, 1793, 1807, 1763, 1796, 1658, 1757, 1758,
            1109, 1784, 1712, 948, 538, 1576, 1762, 949, 300, 1735, 1074, 265, 717, 1540, 1622, 1745, 1623, 1621, 1804, 1412, 1637];
    $sy = '2026-2027'; $prev = '2025-2026'; $done = []; $skipped = [];
    try {
        $db = getDB();
        $db->exec("CREATE TABLE IF NOT EXISTS _ms_bk_carried20261003 LIKE monthly_salaries");
        $nz = "(base_plus_echelon_lbp > 0 OR net_salary_lbp > 0 OR total_due_lbp > 0)";
        foreach ($ids as $id) {
            $paidPrev = (int)$db->query("SELECT COUNT(*) FROM monthly_salaries WHERE employee_id = $id AND school_year = " . $db->quote($prev) . " AND $nz")->fetchColumn();
            $paidNow = (int)$db->query("SELECT COUNT(*) FROM monthly_salaries WHERE employee_id = $id AND school_year = " . $db->quote($sy) . " AND is_paid = 1")->fetchColumn();
            $locked = false;
            foreach ($db->query("SELECT DISTINCT school_id FROM monthly_salaries WHERE employee_id = $id AND school_year = " . $db->quote($sy))->fetchAll(PDO::FETCH_COLUMN) as $sid) if (function_exists('isSchoolYearLocked') && isSchoolYearLocked((int)$sid, $sy)) $locked = true;
            if ($paidPrev > 0 || $paidNow > 0 || $locked) { $skipped[$id] = $paidPrev > 0 ? 'paid_prev' : ($paidNow > 0 ? 'paid_now' : 'locked'); continue; }
            $db->beginTransaction();
            try {
                $db->exec("INSERT IGNORE INTO _ms_bk_carried20261003 SELECT * FROM monthly_salaries WHERE employee_id = $id AND school_year = " . $db->quote($sy));
                $n = $db->exec("DELETE FROM monthly_salaries WHERE employee_id = $id AND school_year = " . $db->quote($sy));
                $db->commit();
            } catch (Throwable $e) { $db->rollBack(); $skipped[$id] = 'error'; continue; }
            if ($n > 0) { $done[$id] = (int)$n; logAudit('heal_carried_nopay_delete', 'monthly_salaries', $id, null, ['sy' => $sy, 'deleted' => (int)$n, 'backup' => '_ms_bk_carried20261003']); }
        }
        setSetting('heal_carried_nopay_20261003', json_encode(['at' => date('Y-m-d H:i:s'), 'employees' => count($done), 'rows' => array_sum($done), 'skipped' => $skipped]));
        if (function_exists('msaLookupFlush')) msaLookupFlush();
    } catch (Throwable $e) { /* يُعاد عند الفتحة التالية */ }
}

/**
 * 🚪🩹 (2026-10-03 بكلماته بعد عرض اللائحة بالأسماء وملفّ الإكسل: «وكل شي بعد تاريخ الترك ما لازم يكون في الو راتب»): شفاء مرّة
 * واحدة يشيل الأشهر المخزّنة **بعد تاريخ الترك** (نفس تعريف الفحص الرسمي: شهر يبدأ بعد الترك بأكثر من شهر) للعشرين الذين
 * عُرضوا عليه — مدفوعة كانت أو لا. اللائحة مقفلة بالأرقام **وبتاريخ الترك الذي رآه**: إن تغيّر تاريخ ترك أحدهم يُتخطّى.
 * حنان تحومي (1827) كانت مستثناة هنا (سنتها مكمَّلة بقراره السابق) ثم قال «شيل حنان تحومي كمان» ⇒ healHananAfterLeave20261003 أدناه.
 * ما قبل الترك وملفّاتهم لا يُمسّ. سنة مقفلة لمدرسته ⇒ يُتخطّى. نسخة كاملة قبل الحذف بـ_ms_bk_afterleft20261003 + audit.
 */
function healRowsAfterLeave20261003(): void {
    if (getSetting('heal_rows_after_leave_20261003', '') !== '') return;
    $list = [1806 => '2026-03-31', 1349 => '2024-04-30', 1297 => '2024-04-30', 13 => '2020-06-30', 1367 => '2019-06-30', 31 => '2024-12-31', 1286 => '2020-06-30',
             105 => '2020-06-30', 1024 => '2024-12-31', 1755 => '2025-06-30', 1731 => '2024-12-31', 1655 => '2025-01-31', 946 => '2023-12-31', 1522 => '2026-01-31',
             1660 => '2024-06-30', 48 => '2021-01-31', 50 => '2019-07-31', 76 => '2024-02-29', 325 => '2026-03-31'];
    $done = []; $skipped = [];
    try {
        $db = getDB();
        $db->exec("CREATE TABLE IF NOT EXISTS _ms_bk_afterleft20261003 LIKE monthly_salaries");
        foreach ($list as $id => $ld) {
            $cur = substr((string)$db->query("SELECT left_date_all FROM employees WHERE id = $id AND is_deleted = 0")->fetchColumn(), 0, 10);
            if ($cur !== $ld) { $skipped[$id] = 'left_date_changed'; continue; }
            $cond = "employee_id = $id AND STR_TO_DATE(CONCAT(year,'-',month,'-01'),'%Y-%m-%d') > DATE_ADD(" . $db->quote($ld) . ", INTERVAL 1 MONTH)";
            $locked = false;
            foreach ($db->query("SELECT DISTINCT school_id, school_year FROM monthly_salaries WHERE $cond")->fetchAll(PDO::FETCH_ASSOC) as $lk) if (function_exists('isSchoolYearLocked') && isSchoolYearLocked((int)$lk['school_id'], (string)$lk['school_year'])) $locked = true;
            if ($locked) { $skipped[$id] = 'locked'; continue; }
            $db->beginTransaction();
            try {
                $db->exec("INSERT IGNORE INTO _ms_bk_afterleft20261003 SELECT * FROM monthly_salaries WHERE $cond");
                $n = $db->exec("DELETE FROM monthly_salaries WHERE $cond");
                $db->commit();
            } catch (Throwable $e) { $db->rollBack(); $skipped[$id] = 'error'; continue; }
            if ($n > 0) { $done[$id] = (int)$n; logAudit('heal_rows_after_leave_delete', 'monthly_salaries', $id, null, ['left' => $ld, 'deleted' => (int)$n, 'backup' => '_ms_bk_afterleft20261003']); }
        }
        setSetting('heal_rows_after_leave_20261003', json_encode(['at' => date('Y-m-d H:i:s'), 'employees' => count($done), 'rows' => array_sum($done), 'skipped' => $skipped]));
        if (function_exists('msaLookupFlush')) msaLookupFlush();
    } catch (Throwable $e) { /* يُعاد عند الفتحة التالية */ }
}

/**
 * 🚪🩹 (2026-10-03 بكلماته «شيل حنان تحومي كمان» — بعدما أخبرتُه أنّ سنتها مكمَّلة بقراره السابق): شفاء مرّة واحدة يشيل أشهرها
 * المخزّنة بعد تاريخ تركها 30/4/2026 (حزيران ← أيلول 2026؛ أيار يبقى — نفس تعريف «بعد الترك» بالفحص الرسمي). إن تغيّر تاريخ
 * تركها أو قُفلت السنة يُتخطّى. نسخة قبل الحذف بـ_ms_bk_afterleft20261003 + audit.
 */
function healHananAfterLeave20261003(): void {
    if (getSetting('heal_hanan_after_leave_20261003', '') !== '') return;
    $id = 1827; $ld = '2026-04-30'; $res = 'skipped';
    try {
        $db = getDB();
        $e = $db->query("SELECT first_name_ar, last_name_ar, left_date_all FROM employees WHERE id = $id AND is_deleted = 0")->fetch(PDO::FETCH_ASSOC);
        if ($e && trim((string)$e['first_name_ar']) === 'حنان' && trim((string)$e['last_name_ar']) === 'تحومي' && substr((string)$e['left_date_all'], 0, 10) === $ld) {
            $cond = "employee_id = $id AND STR_TO_DATE(CONCAT(year,'-',month,'-01'),'%Y-%m-%d') > DATE_ADD(" . $db->quote($ld) . ", INTERVAL 1 MONTH)";
            $locked = false;
            foreach ($db->query("SELECT DISTINCT school_id, school_year FROM monthly_salaries WHERE $cond")->fetchAll(PDO::FETCH_ASSOC) as $lk) if (function_exists('isSchoolYearLocked') && isSchoolYearLocked((int)$lk['school_id'], (string)$lk['school_year'])) $locked = true;
            if (!$locked) {
                $db->exec("CREATE TABLE IF NOT EXISTS _ms_bk_afterleft20261003 LIKE monthly_salaries");
                $db->beginTransaction();
                try {
                    $db->exec("INSERT IGNORE INTO _ms_bk_afterleft20261003 SELECT * FROM monthly_salaries WHERE $cond");
                    $nDel = (int)$db->exec("DELETE FROM monthly_salaries WHERE $cond");
                    $db->commit();
                    $res = 'deleted=' . $nDel;
                    if ($nDel > 0) logAudit('heal_rows_after_leave_delete', 'monthly_salaries', $id, null, ['left' => $ld, 'deleted' => $nDel, 'backup' => '_ms_bk_afterleft20261003']);
                } catch (Throwable $ex) { $db->rollBack(); $res = 'error'; }
            } else $res = 'locked';
        }
        setSetting('heal_hanan_after_leave_20261003', date('Y-m-d H:i:s') . ' ' . $res);
        if (function_exists('msaLookupFlush')) msaLookupFlush();
    } catch (Throwable $e) { /* يُعاد عند الفتحة التالية */ }
}

/**
 * 🚀 (2026-10-03 «بدي البرنامج كلو سريع»): هل العمود موجود بالجدول؟ دوال التركيب الذاتي (ensure*) كانت تسأل
 * «SHOW COLUMNS … LIKE» لكل عمود على حدة عند **كل** فتحة لكل صفحة (~30 سؤالاً — 0.35ث على الكمبيوتر). الآن سؤال واحد
 * بالطلب يحمّل أعمدة كل الجداول؛ والعمود غير الموجود بالخريطة يُتحقَّق منه مباشرة (قد يكون أُضيف للتوّ بنفس الطلب)
 * فيبقى التركيب الذاتي للأعمدة الجديدة يعمل كما هو.
 */
/**
 * ⚡ (2026-11-30 «بدّي سرعة البرق») خريطة «جدول ⇒ أعمدته» محفوظة بملفّ 10 دقائق بدل سؤال information_schema بكل صفحة (~20ms).
 * الخريطة تجيب «موجود» فقط: ما ليس فيها يُسأل عنه مباشرة كما كان (فالتركيب الذاتي لعمود/جدول جديد يعمل فوراً)، والأعمدة لا تُحذف.
 */
function &msaSchemaMap(PDO $db): array {
    static $map = null;
    if ($map !== null) return $map;
    $map = []; $f = '';
    try {
        $dir = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'msa_cache_' . substr(md5(__DIR__), 0, 10);
        if (!is_dir($dir)) @mkdir($dir, 0700, true);
        $f = $dir . DIRECTORY_SEPARATOR . 'schema_map.ser';
        if (PHP_SAPI !== 'cli' && is_file($f) && filemtime($f) > time() - 600) { $m = @unserialize((string)@file_get_contents($f), ['allowed_classes' => false]); if (is_array($m) && $m) { $map = $m; return $map; } }
    } catch (Throwable $e) {}
    try { foreach ($db->query("SELECT TABLE_NAME t, COLUMN_NAME c FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()")->fetchAll(PDO::FETCH_ASSOC) as $r) $map[strtolower((string)$r['t'])][strtolower((string)$r['c'])] = true; } catch (Throwable $e) {}
    if ($f !== '' && $map && PHP_SAPI !== 'cli') { $tmp = $f . '.' . getmypid(); if (@file_put_contents($tmp, serialize($map)) !== false) @rename($tmp, $f); }
    return $map;
}
/** ⚡ الجدول موجود؟ (من الخريطة؛ «لا» = غير مؤكَّد ⇒ المنادي ينفّذ CREATE TABLE IF NOT EXISTS كما كان) */
function msaHasTable(PDO $db, string $table): bool { $m = &msaSchemaMap($db); return isset($m[strtolower($table)]); }
function msaHasCol(PDO $db, string $table, string $col): bool {
    $map = &msaSchemaMap($db);
    $t = strtolower($table); $c = strtolower($col);
    if (isset($map[$t][$c])) return true;
    try { $ok = (bool)$db->query("SHOW COLUMNS FROM `" . str_replace('`', '', $table) . "` LIKE " . $db->quote($col))->fetch(); } catch (Throwable $e) { $ok = false; }
    if ($ok) $map[$t][$c] = true;
    return $ok;
}
function msaLookupOn(): bool {
    static $on = null;
    if ($on === null) $on = PHP_SAPI !== 'cli' && (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET');
    return $on && empty($GLOBALS['msa_lookup_off']);
}
function msaLookupFlush(): void { $m = &msaLookupMemo(); $m = []; }
/**
 * ⚡ (2026-11-30 «بدّي سرعة البرق») هويّة إقلاع قاعدة البيانات: بعد أي إعادة تشغيل للقاعدة يصير UPDATE_TIME فارغاً لكل الجداول
 * حتى أوّل كتابة — كانت البصمة تفرغ فيتعطّل الكاش كلّه وتُحسب الصفحات الثقيلة من أوّل بكل فتحة (5 ثوانٍ). «لا تعديل منذ الإقلاع»
 * حالة ثابتة صالحة للكاش بشرط أن تتغيّر مع كل إقلاع (كي لا يُصاب كاش إقلاع سابق): وقت الإقلاع (الآن − Uptime) محفوظاً بملفّ
 * محلّي بهامش 5 ثوانٍ (الفرق يرتجف ثانية بين طلب وآخر). أيّ خطأ ⇒ 'x' ⇒ بلا كاش كما كان.
 */
function msaDbBootMark(PDO $db): string {
    static $m = null; if ($m !== null) return $m;
    try {
        $boot = (int)$db->query("SELECT UNIX_TIMESTAMP() - (SELECT VARIABLE_VALUE FROM information_schema.GLOBAL_STATUS WHERE VARIABLE_NAME = 'UPTIME')")->fetchColumn();
        if ($boot <= 0) return $m = 'x';
        $dir = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'msa_cache_' . substr(md5(__DIR__), 0, 10);
        if (!is_dir($dir)) @mkdir($dir, 0700, true);
        $f = $dir . DIRECTORY_SEPARATOR . 'db_boot_mark'; $old = (int)@file_get_contents($f);
        if (abs($old - $boot) > 5) { if (@file_put_contents($f, (string)$boot, LOCK_EX) === false) return $m = 'x'; $old = $boot; }
        return $m = 'boot' . $old;
    } catch (Throwable $e) { return $m = 'x'; }
}
/**
 * 🚀⚡ («كل البرنامج متل البرق — ما بدي استثناء» 2026-10-02): كاش ملفّي ببصمة الداتا للحسابات الثقيلة التي لا تتغيّر نتيجتها
 * ما دامت الداتا لم تتغيّر (اقتراحات الملاك، فحص الصحّة…). البصمة = آخر تعديل على جداول البرنامج + أعداد + الإعدادات الفعلية
 * + اليوم؛ أي حفظ/تعديل يغيّرها فيُعاد الحساب، وإلا يُعاد حكماً بعد $ttl. GET بالمتصفّح فقط — POST والـCLI يحسبان طازجاً.
 */
function msaDataFingerprint(bool $refresh = false): string {
    static $fp = null;
    if ($fp !== null && !$refresh) return $fp;
    try {
        $db = getDB();
        try { $db->exec("SET SESSION information_schema_stats_expiry = 0"); } catch (Throwable $e) {}
        $t = $db->query("SELECT CONCAT(COALESCE(MAX(UPDATE_TIME), 'x'), '|', COUNT(UPDATE_TIME), '|', SUM(TABLE_ROWS IS NOT NULL))
            FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name NOT LIKE '\\_%'
              AND table_name NOT IN ('settings', 'audit_log', 'users', 'attestation_prefs', 'official_form_edits', 'info_submissions', 'month_stale_findings')")->fetchColumn();
        $cnt = $db->query("SELECT CONCAT((SELECT COUNT(*) FROM employees), '|', (SELECT COUNT(*) FROM monthly_salaries), '|', (SELECT COUNT(*) FROM employee_bonuses), '|', (SELECT COUNT(*) FROM employee_grade_history))")->fetchColumn();
        $db->exec("SET SESSION group_concat_max_len = 1000000");
        $st = $db->query("SELECT MD5(GROUP_CONCAT(CONCAT(`key`, '=', COALESCE(`value`, '')) ORDER BY `key` SEPARATOR '\n')) FROM settings
            WHERE `key` NOT LIKE 'compliance\\_pending\\_%' AND `key` NOT LIKE 'heal\\_%' AND `key` NOT LIKE '%\\_at' AND `key` NOT LIKE 'month\\_stale\\_scan%'")->fetchColumn();
        if ($t && strpos((string)$t, 'x|') === 0) $t = msaDbBootMark($db) . substr((string)$t, 1);   // ⚡ (2026-11-30) بعد إعادة تشغيل القاعدة: لا جدول كُتب بعد ⇒ بصمة «منذ الإقلاع» بدل تعطيل الكاش
        if (!$t || strpos((string)$t, 'x|') === 0) return $fp = '';
        return $fp = md5($t . '#' . $cnt . '#' . $st . '#' . msaStaleFindingsSig($db) . '#' . date('Y-m-d'));
    } catch (Throwable $e) { return $fp = ''; }
}
/**
 * عمر الكاش ببصمة الداتا: طويل (6 ساعات) **فقط** حين يثبت أنّ السيرفر يسجّل «آخر تعديل» الجداول فعلاً — نقارن آخر سطر بسجلّ
 * التدقيق (audit_log.created_at) مع UPDATE_TIME لجدوله: إن تطابقا (±دقيقتين) فالبصمة تلتقط أي تعديل فوراً ولا حاجة لإعادة
 * الحساب كل ربع ساعة؛ وإلا يبقى العمر القصير (حماية: أقصى تأخّر 15 دقيقة). البصمة تتغيّر بتغيّر اليوم بكل الأحوال.
 */
function msaFpTtl(int $short = 900, int $long = 21600): int {
    static $ok = null;
    if ($ok === null) {
        $ok = false;
        try {
            $db = getDB();
            try { $db->exec("SET SESSION information_schema_stats_expiry = 0"); } catch (Throwable $e) {}
            $r = $db->query("SELECT (SELECT MAX(created_at) FROM audit_log) a, (SELECT UPDATE_TIME FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'audit_log') u")->fetch(PDO::FETCH_ASSOC);
            if ($r && $r['a'] && $r['u']) $ok = abs(strtotime((string)$r['a']) - strtotime((string)$r['u'])) <= 120;
        } catch (Throwable $e) { $ok = false; }
    }
    return $ok ? max($short, $long) : $short;
}
/** بصمة **محتوى** نتائج الفحص الدوري (لا وقت كتابتها): النبض الخلفي يعيد كتابة نفس النتائج ويحدّث حالته مع كل دفعة —
 *  لو دخل وقتُها بالبصمة لَما أصاب الكاش أبداً أثناء الجولة. تتغيّر فقط حين تتغيّر نتيجة فعلاً. */
function msaStaleFindingsSig(PDO $db): string {
    try { return (string)$db->query("SELECT CONCAT(COUNT(*), ':', COALESCE(MD5(GROUP_CONCAT(CONCAT(employee_id, '|', school_year, '|', months, '|', COALESCE(fields, '')) ORDER BY employee_id, school_year SEPARATOR ';')), '')) FROM month_stale_findings")->fetchColumn(); }
    catch (Throwable $e) { return 'none'; }
}
function msaFpCacheFile(string $name): string {
    $dir = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'msa_cache_' . substr(md5(__DIR__), 0, 10);
    if (!is_dir($dir)) @mkdir($dir, 0700, true);
    $ids = function_exists('activeSchoolIds') ? implode(',', array_map('intval', activeSchoolIds() ?: [])) : '';
    return $dir . DIRECTORY_SEPARATOR . 'fp_' . md5($name . '|' . ($_SESSION['user_id'] ?? '0') . '|' . $ids . '|' . activeSchoolYear() . '|' . ($_SESSION['lang'] ?? '')) . '.ser';
}
/** يرجع القيمة المحفوظة إن كانت بصمتها = بصمة الداتا الحالية وعمرها < $ttl، وإلا null */
function msaFpCacheGet(string $name, int $ttl = 900) {
    if (!msaLookupOn()) return null;
    $fp = msaDataFingerprint();
    if ($fp === '') return null;
    $file = msaFpCacheFile($name);
    if (!is_file($file) || (time() - (int)@filemtime($file)) >= msaFpTtl($ttl)) return null;
    $c = @unserialize((string)@file_get_contents($file), ['allowed_classes' => false]);
    return (is_array($c) && ($c['fp'] ?? '') === $fp && array_key_exists('v', $c)) ? $c['v'] : null;
}
function msaFpCachePut(string $name, $value): void {
    if (!msaLookupOn()) return;
    $fp = msaDataFingerprint(true); // بعد الحساب: لو كتب الحساب شيئاً تتغيّر البصمة فتطابق الفتحة التالية
    if ($fp === '') return;
    $file = msaFpCacheFile($name); $tmp = $file . '.' . getmypid() . '.tmp';
    if (@file_put_contents($tmp, serialize(['fp' => $fp, 'v' => $value])) !== false) @rename($tmp, $file);
}

/** يُسقط التحميل الجماعي لسجلّ الدرجات (344/اليدوية) عند أي كتابة على employee_grade_history داخل الطلب نفسه */
function msaGhBulkDrop(): void { $m = &msaLookupMemo(); unset($m['gh_bulk']); }
/** التنزيل العائلي السنوي لفئة بتاريخ (جدول القانون) — بذاكرة الطلب */
function familyDeductionRow(PDO $db, string $status, string $asOf): float {
    if (!empty($GLOBALS['msa_tax_asof_force'])) $asOf = (string)$GLOBALS['msa_tax_asof_force'];   // ⏪ معاينة المفعول الرجعي لقانون ضريبة: جدول القانون كما بتاريخ دخوله الحساب
    $on = msaLookupOn(); $k = 'fd|' . $status . '|' . $asOf;
    if ($on) { $m = &msaLookupMemo(); if (isset($m[$k])) return $m[$k]; }
    $q = $db->prepare("SELECT annual_deduction FROM family_tax_deductions
                           WHERE social_status = ? AND effective_from <= ? ORDER BY effective_from DESC LIMIT 1");
    $q->execute([$status, $asOf]);
    $v = (float)($q->fetchColumn() ?: 0);
    if ($on) $m[$k] = $v;
    return $v;
}

/**
 * 📅👶 (10/12/2026 — «بدي يكون في تاريخ من اي تاريخ بلش طبقو» + «اذا ما عنا [تاريخ ولادة] ما منزلو» + المادة 31):
 * داتا القواعد المشدَّدة لموظف (أو للكلّ إذا $eid = 0): ['from' => تاريخ البدء بملفه، 'kids' => [[id, birth_date, sexe], …], 'proofs' => ['childId|سنة دراسية' => نوع]].
 * يُرجع فقط من عنده «من شهر» (الباقون على الحساب القديم).
 */
function familyDeductionStrictLoad(PDO $db, int $eid): array {
    $out = [];
    try {
        ensureEmployeeChildren20260823();
        $w = $eid > 0 ? ' AND id = ' . $eid : '';
        foreach ($db->query("SELECT id, family_deduction_from, COALESCE(spouse_works_confirmed,0) spc FROM employees WHERE family_deduction_from IS NOT NULL AND family_deduction_from >= '1900-01-01'" . $w)->fetchAll(PDO::FETCH_ASSOC) as $r)
            $out[(int)$r['id']] = ['from' => (string)$r['family_deduction_from'], 'kids' => [], 'proofs' => [], 'spc' => (int)$r['spc']];
        if (!$out) return $out;
        $in = implode(',', array_keys($out)); $byChild = [];
        foreach ($db->query("SELECT id, employee_id, birth_date, sexe FROM employee_children WHERE employee_id IN ($in) ORDER BY birth_date, id")->fetchAll(PDO::FETCH_ASSOC) as $k) {
            $out[(int)$k['employee_id']]['kids'][] = [(int)$k['id'], (string)$k['birth_date'], strtoupper((string)($k['sexe'] ?? ''))]; $byChild[(int)$k['id']] = (int)$k['employee_id'];
        }
        if ($byChild) foreach ($db->query("SELECT child_id, school_year, kind FROM employee_child_proofs WHERE child_id IN (" . implode(',', array_keys($byChild)) . ")")->fetchAll(PDO::FETCH_ASSOC) as $pr)
            $out[$byChild[(int)$pr['child_id']]]['proofs'][(int)$pr['child_id'] . '|' . $pr['school_year']] = (string)$pr['kind'];
    } catch (Throwable $e) {}
    return $out;
}
/** حالة ولد بتاريخ: [يحقّ له التنزيل؟، السبب] — المصدر الواحد للحساب وللتنبيهات. */
function familyDeductionChildState(array $kid, array $proofs, string $asOf): array {
    [$cid, $dob, $sx] = $kid;
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dob) || $dob < '1900-01-01') return [false, 'no_dob'];
    if ($dob > $asOf) return [false, 'not_born'];
    if (date('Y-m-d', strtotime($dob . ' +18 years')) > $asOf) return [true, 'minor'];
    $sy = schoolYearOfMonth((int)substr($asOf, 0, 4), (int)substr($asOf, 5, 2)); $pr = $proofs[$cid . '|' . $sy] ?? '';
    if ($sx === 'M') {
        if (date('Y-m-d', strtotime($dob . ' +25 years')) <= $asOf) return [false, 'over25'];
        return $pr === 'univ' ? [true, 'univ'] : [false, 'need_univ'];
    }
    if ($sx === 'F') return $pr === 'extrait' ? [true, 'fille'] : [false, 'need_extrait'];
    return [false, 'need_sexe'];
}
/** عدد الأولاد الذين يحقّ لهم التنزيل بتاريخ (قبل حدّ الخمسة). */
function familyDeductionChildrenStrict(array $x, string $asOf): int {
    $n = 0; foreach ($x['kids'] as $kid) if (familyDeductionChildState($kid, $x['proofs'], $asOf)[0]) $n++;
    return $n;
}

function familyDeductionAnnual($socialStatus, $spouseWorks, $applyFlag, $asOf, $grantSpouseAdd = 0, $grantChildrenAdd = 0, $employeeId = 0, $manualOnly = false) {
    if ((int)($applyFlag ?? 1) !== 1) return 0;
    try {
        $db = getDB();
        $socialStatus = (string)$socialStatus;
        // 📅 التأريخ التلقائي («اذا الاولاد تحت 18 واذا اكتر خلص — يشيل التنزيل من تاريخ بلوغ
        // 18، والزوج اذا اصبح يعمل من تاريخ بدء العمل» — 2026-08-23): عند تمرير رقم الموظف:
        //   ١) أولاده المؤرَّخون (employee_children): يُحتسب فقط من لم يبلغ 18 في أول الشهر
        //      المطلوب ($asOf) — فيسقط تنزيل كل ولد تلقائياً من شهر بلوغه الـ18.
        //   ٢) «تاريخ بدء عمل الزوج» (spouse_work_start_date): من ذاك التاريخ تُسقَط زيادة
        //      الزوج تلقائياً. من لا أولاد مؤرَّخين له يبقى على فئة وضعه العائلي كما هي.
        if ((int)$employeeId > 0) {
            $eid = (int)$employeeId;
            $fdKids = []; $fdSws = null; $fdX = null;
            $fdOn = msaLookupOn(); $fdK = 'kids|' . $eid; $fdM = &msaLookupMemo();
            // 🚀 تحميل جماعي مرّة واحدة بالطلب (GET): أولاد كل الموظفين + تواريخ بدء عمل الأزواج بسؤالين بدل سؤالين **لكل موظف**
            if ($fdOn && !isset($fdM['kids_all'])) {
                try {
                    ensureEmployeeChildren20260823();
                    $kAll = []; foreach ($db->query("SELECT employee_id, birth_date FROM employee_children ORDER BY id")->fetchAll(PDO::FETCH_ASSOC) as $kr) $kAll[(int)$kr['employee_id']][] = $kr['birth_date'];
                    $sAll = []; foreach ($db->query("SELECT id, spouse_work_start_date FROM employees WHERE spouse_work_start_date IS NOT NULL")->fetchAll(PDO::FETCH_ASSOC) as $sr) $sAll[(int)$sr['id']] = $sr['spouse_work_start_date'];
                    $xAll = familyDeductionStrictLoad($db, 0);
                    $fdM['kids_all'] = [$kAll, $sAll, $xAll];
                } catch (Throwable $e) { $fdM['kids_all'] = false; }
            }
            if ($fdOn && is_array($fdM['kids_all'] ?? null)) {
                $fdKids = $fdM['kids_all'][0][$eid] ?? [];
                $sw = $fdM['kids_all'][1][$eid] ?? null;
                $fdSws = ($sw && (string)$sw >= '1900-01-01') ? $sw : null;
                $fdX = $fdM['kids_all'][2][$eid] ?? null;
            }
            elseif ($fdOn && isset($fdM[$fdK])) { [$fdKids, $fdSws, $fdX] = $fdM[$fdK]; }
            else try {
                ensureEmployeeChildren20260823();
                $kq = $db->prepare("SELECT birth_date FROM employee_children WHERE employee_id = ?");
                $kq->execute([$eid]);
                $fdKids = $kq->fetchAll(PDO::FETCH_COLUMN);
                $sq = $db->prepare("SELECT spouse_work_start_date FROM employees WHERE id = ?");
                $sq->execute([$eid]);
                $sw = $sq->fetchColumn();
                // تاريخ وهمي (0000-00-00 / 0001-01-01 — جورج العموري 119 بالأونلاين 2026-09-10) = لا تاريخ، وإلا يُسقط زيادة الزوج بالغلط
                $fdSws = ($sw && (string)$sw >= '1900-01-01') ? $sw : null;
                $fdX = familyDeductionStrictLoad($db, $eid)[$eid] ?? null;
                if ($fdOn) $fdM[$fdK] = [$fdKids, $fdSws, $fdX];
            } catch (Throwable $e) {}
            // 📅👶 (10/12/2026) من «من شهر» بملفه وطالع: القواعد المشدَّدة (لا تاريخ ولادة = لا تنزيل · صبي 18–25 بإفادة جامعة للسنة · بنت 18+ بإخراج قيد للسنة).
            //    قبل هذا التاريخ (أو بلا تاريخ): الحساب القديم تحته كما هو بالحرف.
            if (is_array($fdX ?? null) && !empty($fdX['from']) && (string)$asOf >= (string)$fdX['from'] && preg_match('/^(marie|veuf|divorce)/', $socialStatus, $mPre)) {
                $n = min(5, familyDeductionChildrenStrict($fdX, (string)$asOf));
                $socialStatus = $mPre[1] . ($n === 0 ? '_sans_enfants' : ($n === 1 ? '_1_enfant' : '_' . $n . '_enfants'));
                // 🤝 (11/12/2026 «ابتداء من … كل الو حق بطبق عليه»): من «من شهر» وطالع التنزيل تلقائي (بلا زرَّي نعم/كلا) —
                //    للأرمل/المطلّق دائماً، وللمتزوّج **فقط إذا وضع عمل الزوج مأكَّد** (غير المأكَّد يبقى على الزرّين كما هو).
                if (!$manualOnly && ($mPre[1] !== 'marie' || !empty($fdX['spc']))) { $grantSpouseAdd = 1; $grantChildrenAdd = 1; }
            }
            elseif ($fdKids && preg_match('/^(marie|veuf|divorce)/', $socialStatus, $mPre)) {
                $n = 0;
                foreach ($fdKids as $dob) {
                    if (date('Y-m-d', strtotime($dob . ' +18 years')) > $asOf) $n++;
                }
                $n = min(5, $n);
                $socialStatus = $mPre[1] . ($n === 0 ? '_sans_enfants' : ($n === 1 ? '_1_enfant' : '_' . $n . '_enfants'));
            }
            if ($fdSws !== null && $asOf >= $fdSws) $spouseWorks = 1;
        }
        // 🖤 الأرمل/المطلق (2026-08-23 — أرملتا سيدة النجاة): جدول القانون فيه فئات المتزوج فقط،
        // فالأرمل يُحسب على فئة المتزوج المقابلة **بلا زيادة الزوج دائماً** (لا زوج): الشخصي
        // + حصة الأولاد (تتبع مفتاح «تنزيل الأولاد» كالمعتاد). veuf/divorce بلا أولاد = الشخصي.
        $spouseActuallyWorks = !empty($spouseWorks); // زوج موجود ويعمل (لا أرمل/مطلق)
        if (strpos($socialStatus, 'veuf') === 0 || strpos($socialStatus, 'divorce') === 0) {
            $mapped = preg_replace('/^(veuf|divorce)/', 'marie', $socialStatus);
            $socialStatus = (strpos($mapped, 'marie_') === 0) ? $mapped : 'marie_sans_enfants';
            $spouseWorks = 1; // يُسقط زيادة الزوج حكماً
            $spouseActuallyWorks = false; // لا زوج ⇒ حصة الأولاد كاملة، لا تُقسَم
        }
        $asOf = (string)$asOf;
        $ded = familyDeductionRow($db, (string)$socialStatus, $asOf);
        // 🔴 «تنزيل الأولاد: لا يُعطى» (2026-08-23): تُحذف حصة الأولاد كاملة (فرق وضعه عن
        // «متزوج بلا أولاد») حتى لو وضعه العائلي فيه أولاد — يبقى الشخصي (+ زيادة الزوج إن حقّت)
        if ((int)($grantChildrenAdd ?? 1) !== 1 && strpos((string)$socialStatus, 'marie') === 0) {
            $married0k = familyDeductionRow($db, 'marie_sans_enfants', $asOf);
            $ded = min($ded, $married0k > 0 ? $married0k : $ded);
        }
        if ((!empty($spouseWorks) || (int)($grantSpouseAdd ?? 1) !== 1) && strpos((string)$socialStatus, 'marie') === 0) {
            $married0 = familyDeductionRow($db, 'marie_sans_enfants', $asOf);
            $single = familyDeductionRow($db, 'celibataire', $asOf);
            $ded = max($single, $ded - max(0, $married0 - $single));
            // ⚖️ القانون (تنبيهه 2026-09-10 «إذا الزوجة تعمل تنزيل الأولاد بينقسم على اثنين بين الزوج والزوجة»):
            // الزوجان العاملان يتقاسمان حصة الأولاد مناصفة — نصفها هنا (الأرمل/المطلق لا زوج فحصته كاملة).
            // متزوج + ولدان + الزوجة تعمل = 450م + 90م÷2 = 495,000,000 (= كشف جوزيف حليحل القديم 41,250,000 شهرياً).
            if ($spouseActuallyWorks && $ded > $single) $ded = $single + ($ded - $single) / 2;
        }
        return (int)round($ded);
    } catch (Exception $e) { return 0; }
}

/**
 * 👨‍👩‍👧 تفصيل التنزيل العائلي السنوي (طلبه 2026-09-10 «فصلهن: للزوج قديش، الزوجة قديش، الأولاد قديش، وتحتهن المجموع»):
 * الشخصي = المعادلة بلا الزرّين · زيادة الزوج/الزوجة = (مع زرّ الزوج، بلا الأولاد) − الشخصي · الأولاد = المجموع − ما قبله
 * (تشمل تنصيف الحصة عند الزوج العامل). المجموع = familyDeductionAnnual بإعدادات ملفه كما هي — فالتفصيل يركب دائماً.
 */
function familyDeductionBreakdown(array $emp, string $asOf): array {
    $id = (int)($emp['id'] ?? 0);
    $ss = $emp['social_status'] ?? ''; $sw = $emp['spouse_works'] ?? 0; $afd = $emp['apply_family_deduction'] ?? 1;
    $gsa = (int)($emp['grant_spouse_addition'] ?? 0); $gca = (int)($emp['grant_children_addition'] ?? 0);
    if (familyDeductionAutoOn($id, (string)$ss, $asOf)) { $gsa = 1; $gca = 1; }   // 🤝 11/12/2026: الحقّ التلقائي من «من شهر»
    $total    = (int)familyDeductionAnnual($ss, $sw, $afd, $asOf, $gsa, $gca, $id);
    $personal = (int)familyDeductionAnnual($ss, $sw, $afd, $asOf, 0, 0, $id, true);
    $withSp   = (int)familyDeductionAnnual($ss, $sw, $afd, $asOf, $gsa, 0, $id, true);
    $spouse   = max(0, $withSp - $personal);
    $children = max(0, $total - $withSp);
    return ['personal' => $personal, 'spouse' => $spouse, 'children' => $children, 'total' => $total];
}

/** 🤝 (11/12/2026) هل التنزيل تلقائي لهذا الموظف بهذا التاريخ؟ = له «من شهر» وصل + (أرمل/مطلّق، أو متزوّج ووضع عمل زوجه مأكَّد). نفس شرط familyDeductionAnnual. */
function familyDeductionAutoOn(int $eid, string $socialStatus, string $asOf): bool {
    if ($eid <= 0 || !preg_match('/^(marie|veuf|divorce)/', $socialStatus, $m)) return false;
    try { $x = familyDeductionStrictLoad(getDB(), $eid)[$eid] ?? null; } catch (Throwable $e) { return false; }
    return $x && $asOf >= $x['from'] && ($m[1] !== 'marie' || !empty($x['spc']));
}

/**
 * 💰👶 (11/12/2026 «بدي ينحط قديش قيمة التنزيل العائلي للولد السنوي وللزوجة… واذا المراة تعمل الولد ينحط نصف التنزيل»):
 * القيم السنوية من جدول القانون نفسه (family_tax_deductions) بتاريخ — للعرض فقط، الحساب يبقى familyDeductionAnnual.
 * personal = الأعزب · spouse = متزوج بلا أولاد − الأعزب · child = متزوج وله ولد − متزوج بلا أولاد · child_half = نصفها (الزوج/الزوجة يعمل).
 */
function familyDeductionUnits(string $asOf): array {
    try {
        $db = getDB();
        $c = familyDeductionRow($db, 'celibataire', $asOf); $m0 = familyDeductionRow($db, 'marie_sans_enfants', $asOf); $m1 = familyDeductionRow($db, 'marie_1_enfant', $asOf);
        $child = (int)max(0, $m1 - $m0);
        return ['personal' => (int)$c, 'spouse' => (int)max(0, $m0 - $c), 'child' => $child, 'child_half' => (int)round($child / 2)];
    } catch (Throwable $e) { return ['personal' => 0, 'spouse' => 0, 'child' => 0, 'child_half' => 0]; }
}

/**
 * 🔴 المصدر الوحيد لشطور ضريبة الدخل (2026-09-10 «ما بدي ضل أعمل أنا تست»): الضريبة السنوية على الوعاء
 * **بعد** التنزيل العائلي، بأحدث مجموعة شطور سارية بتاريخ $asOf (لا خلط مجموعتين). يستعملها المحرّك
 * (calculateIncomeTax) وقاعدة «الضريبة المخزّنة ≠ القانون» (expectedMonthlyTax) وannualLawTaxAsOf — فلا يختلف رقم عن رقم.
 */
function lawIncomeTaxAnnual($db, $annualAfterDeduction, $asOf) {
    $rem = (float)$annualAfterDeduction;
    if ($rem <= 0) return 0.0;
    if (!empty($GLOBALS['msa_tax_asof_force'])) $asOf = (string)$GLOBALS['msa_tax_asof_force'];   // ⏪ معاينة المفعول الرجعي لقانون ضريبة (lawRetroForceCalc) — لا تُحفَظ
    $tbOn = msaLookupOn(); $tbK = 'tb|' . (string)$asOf; $tbM = &msaLookupMemo();
    if ($tbOn && isset($tbM[$tbK])) $tbRows = $tbM[$tbK];
    else {
        $st = $db->prepare("SELECT * FROM tax_brackets WHERE effective_from = (SELECT MAX(effective_from) FROM tax_brackets WHERE effective_from <= ?) ORDER BY bracket_number ASC");
        $st->execute([(string)$asOf]);
        $tbRows = $st->fetchAll();
        if ($tbOn) $tbM[$tbK] = $tbRows;
    }
    $tax = 0.0;
    foreach ($tbRows as $b) {
        $size = $b['annual_to'] ? ($b['annual_to'] - $b['annual_from']) : PHP_INT_MAX;
        $in = min($rem, $size);
        if ($in <= 0) break;
        $tax += $in * ((float)$b['rate_percent'] / 100);
        $rem -= $in;
        if ($rem <= 0) break;
    }
    return $tax;
}

/**
 * ضريبة الشهر المتوقَّعة بالقانون الحيّ من الوعاء الشهري المخزّن (taxable_base_lbp، قبل التنزيل) — نفس مسار
 * المحرّك حرفياً: ×12 − التنزيل العائلي الساري (familyDeductionAnnual بإعدادات ملفه الحالية) → الشطور → ÷12 → round.
 * تُستعمل بقاعدة tax_stale (تقرير المخالفات + فحص الصحة): أي شهر مخزّن قبل تغيير القانون/ملفه يظهر لحاله.
 */
function expectedMonthlyTax(array $emp, $taxableBaseMonthly, int $m, int $y, $db = null): int {
    if (!(int)($emp['tax_subject'] ?? 1)) return 0;
    $base = (float)$taxableBaseMonthly;
    if ($base <= 0) return 0;
    $db = $db ?: getDB();
    $asOf = sprintf('%04d-%02d-01', $y, $m);
    $fd = (float)familyDeductionAnnual($emp['social_status'] ?? '', $emp['spouse_works'] ?? 0, $emp['apply_family_deduction'] ?? 1, $asOf,
        $emp['grant_spouse_addition'] ?? 0, $emp['grant_children_addition'] ?? 0, (int)($emp['id'] ?? 0));
    $annual = lawIncomeTaxAnnual($db, max(0, $base * 12 - $fd), $asOf);
    return (int)round($annual / 12);
}

/** ضريبة الدخل السنوية بشطور البرنامج المؤرّخة على فئة وضع عائلي خام (تُستعمل للتحقّق من المحسومات المنقولة). */
function annualLawTaxAsOf($db, $annualTaxable, $socialStatus, $m, $y) {
    if ($annualTaxable <= 0) return 0;
    $asOf = sprintf('%04d-%02d-01', $y, $m);
    return lawIncomeTaxAnnual($db, max(0, $annualTaxable - familyDeductionRow($db, (string)$socialStatus, $asOf)), $asOf);
}

/**
 * 🩹 شفاء ذاتي مرّة واحدة (2026-08-04د — الفحص الشامل خطوة خطوة): المحسومات المنقولة
 * المخزّنة كمجموع بلا تفصيل — الفرق الموجب (المجموع − المكوّنات) هو **ضريبة الدخل** التي
 * حسمها البرنامج القديم. الإثبات (لا تخمين):
 *   • 2025-2026: 373/384 صفاً طابقوا شطور القانون ±2% على ×12 شهراً (طريقة القديم).
 *   • 2023-2024: نفس الراتب ⇒ نفس الفرق، والفرق تصاعدي مع الراتب (هامشياً 7% ثم 11%)
 *     ومتغيّر مع الوضع العائلي = سلوك ضريبة بشطور 2023 القديمة (غير مزروعة بالبرنامج).
 *   • لا يوجد نوع حسم آخر ممكن للمتعاقد/الموظف: الضمان بعموده والصندوق للملاك فقط.
 * ننسب الفرق لعمود الضريبة ونملأ «الأساس الخاضع» بالإجمالي، فتكتمل الأعمدة بكل البطاقات
 * والتقارير («الأرقام تركب») ويدخل المحسوم فعلاً بتقارير الضريبة. المجموع والصافي لا يتغيّران.
 */
function healImportedTaxColumn20260804d() {
    $flag = 'imported_tax_column_fix_2026_08_04d3'; // d3: يشمل 2023-2024 وطانيوس (إثبات بنيوي) + الأساس الخاضع
    if (getSetting($flag, '') !== '') return;
    if (isViewer()) return; // حسابات «قراءة فقط» لا تكتب شيئاً
    try {
        $db = getDB();
        @set_time_limit(300);
        // المرشّحون: فرق محسومات موجب غير منسوب، أو ضريبة منسوبة سابقاً بلا أساس خاضع
        $rows = $db->query("SELECT ms.id, ms.total_retenues_lbp, ms.caisse_amount_lbp, ms.cnss_amount_lbp,
                ms.income_tax_lbp, ms.taxable_base_lbp, COALESCE(ms.eoc_grade_lbp, 0) eoc, ms.base_plus_echelon_lbp,
                ms.extra_lbp, ms.prime_fixe_lbp, ms.aide_complementaire_lbp
            FROM monthly_salaries ms JOIN employees e ON e.id = ms.employee_id
            WHERE e.is_deleted = 0 AND e.employee_type <> 'enseignant_titulaire'
              AND COALESCE(e.base_salary_usd, 0) = 0 AND COALESCE(e.contract_salary_lbp, 0) = 0
              AND (ms.total_retenues_lbp - (ms.caisse_amount_lbp + ms.cnss_amount_lbp + ms.income_tax_lbp + COALESCE(ms.eoc_grade_lbp, 0)) > 1
                   OR (ms.income_tax_lbp > 0 AND ms.taxable_base_lbp < ms.income_tax_lbp))")->fetchAll();
        $upd = $db->prepare("UPDATE monthly_salaries SET income_tax_lbp = income_tax_lbp + ?, taxable_base_lbp = ? WHERE id = ?");
        $n = 0;
        foreach ($rows as $r) {
            $resid = (int)$r['total_retenues_lbp'] - ((int)$r['caisse_amount_lbp'] + (int)$r['cnss_amount_lbp'] + (int)$r['income_tax_lbp'] + (int)$r['eoc']);
            if ($resid < 0) continue; // مجموع أصغر من مكوّناته = حالة مختلفة، لا تُمسّ
            $brut = (int)$r['base_plus_echelon_lbp'] + (int)$r['extra_lbp'] + (int)$r['prime_fixe_lbp'] + (int)$r['aide_complementaire_lbp'];
            $upd->execute([($resid > 1 ? $resid : 0), max($brut, (int)$r['taxable_base_lbp']), $r['id']]);
            $n++;
        }
        setSetting($flag, date('Y-m-d H:i') . " ($n صفّاً)");
    } catch (Throwable $e) { /* لا نكسر الصفحة — يُعاد عند الفتح التالي */ }
}

/**
 * 🩹 شفاء ذاتي مرّة واحدة (2026-08-04هـ — الفحص الشامل): 6 موظفين منقولين كان عمود
 * «صافي الدولار» عندهم يحمل **راتبهم الفريش دولار الحقيقي** من البرنامج القديم
 * (مثلاً 962$ مقابل صافي ليرة 1م) بينما العمود بالبرنامج مرآةُ عرضٍ فقط (الصافي ÷ السعر)
 * — فكانت البطاقة تعرض مجموعاً بالدولار يخالف أشهرها. المعالجة بلا فقدان أي معلومة:
 * (١) يُحفَظ الرقم الحقيقي في «ملاحظات» ملف الموظف موثَّقاً بسنته،
 * (٢) ثم يُوحَّد العمود على المرآة كسائر البرنامج فتتماسك البطاقات والتقارير.
 */
function healFreshUsdColumn20260804e() {
    $flag = 'fresh_usd_column_fix_2026_08_04e';
    if (getSetting($flag, '') !== '') return;
    if (isViewer()) return; // حسابات «قراءة فقط» لا تكتب شيئاً
    try {
        $db = getDB();
        @set_time_limit(300);
        $rows = $db->query("SELECT ms.employee_id, ms.school_year, ms.net_salary_usd, COUNT(*) n
            FROM monthly_salaries ms JOIN employees e ON e.id = ms.employee_id
            WHERE e.is_deleted = 0 AND ms.exchange_rate > 0 AND ms.net_salary_lbp > 0 AND ms.net_salary_usd <> 0
              AND ABS(ms.net_salary_usd - ms.net_salary_lbp / ms.exchange_rate) > 0.06
            GROUP BY ms.employee_id, ms.school_year, ms.net_salary_usd")->fetchAll();
        $byEmp = [];
        foreach ($rows as $r) $byEmp[(int)$r['employee_id']][] = $r['school_year'] . ': ' . rtrim(rtrim(number_format((float)$r['net_salary_usd'], 2, '.', ''), '0'), '.') . '$';
        $marker = 'نُقل من عمود صافي الدولار';
        foreach ($byEmp as $eid => $vals) {
            $chk = $db->prepare("SELECT COALESCE(notes, '') FROM employees WHERE id = ?");
            $chk->execute([$eid]);
            $notes = (string)$chk->fetchColumn();
            if (strpos($notes, $marker) === false) {
                $add = "📌 راتب فريش دولار من البرنامج القديم (" . implode(' · ', array_unique($vals)) . ") — $marker "
                     . "بعد توحيده على مرآة الليرة (2026-08-04)؛ الرقم الحقيقي محفوظ هنا.";
                $db->prepare("UPDATE employees SET notes = TRIM(CONCAT(COALESCE(notes, ''), '\n', ?)) WHERE id = ?")->execute([$add, $eid]);
            }
        }
        $n = $db->exec("UPDATE monthly_salaries ms JOIN employees e ON e.id = ms.employee_id
            SET ms.net_salary_usd = ROUND(ms.net_salary_lbp / ms.exchange_rate, 2)
            WHERE e.is_deleted = 0 AND ms.exchange_rate > 0 AND ms.net_salary_lbp > 0
              AND ABS(ms.net_salary_usd - ms.net_salary_lbp / ms.exchange_rate) > 0.06");
        setSetting($flag, date('Y-m-d H:i') . ' (' . count($byEmp) . " موظف / $n صفّاً)");
    } catch (Throwable $e) { /* لا نكسر الصفحة — يُعاد عند الفتح التالي */ }
}

// جملة SQL لتقييد التقرير بالمدارس المختارة (آمنة لأنها أرقام)
function reportSchoolSql($column = 'ms.school_id') {
    $ids = selectedReportSchoolIds();
    if (empty($ids)) $ids = allActiveSchoolIdsCached(); // «كل المدارس» = الفاعلة فقط
    if (empty($ids)) return ' ';
    $in = implode(',', array_map('intval', $ids));
    return " AND {$column} IN ({$in}) ";
}

// هل التقرير يشمل أكثر من مدرسة؟ (لإظهار عمود المدرسة)
function reportIsMultiSchool() {
    $ids = selectedReportSchoolIds();
    if (empty($ids)) {
        // "الكل": متعدد إذا في أكثر من مدرسة **فاعلة** فعلاً
        return count(allSchools()) > 1;
    }
    return count($ids) > 1;
}

/**
 * 🏫 (2026-09-29 «شيّكت ثانوية السيدة وطلعت الترويسة باسم مكسيموس»): مدرسة ترويسة التقرير = المدرسة
 * المشيّكة بمنتقي التقرير نفسه (selectedReportSchoolIds) لا مدرسة المبدّل الأعلى (currentSchool).
 * مدرسة واحدة مشيّكة (أو «الكل» والفاعلة واحدة) ⇒ صفّها من schools؛ عدّة مدارس ⇒ null (بانر المدارس).
 * المصدر الواحد لكل ما يمرّ بمنتقي التقارير: الورقة (docSheetStart) والتصدير (reports_export) وكشف الضمان.
 */
function reportHeaderSchool(): ?array {
    static $cache = [];
    $ids = selectedReportSchoolIds();
    if (empty($ids)) $ids = allActiveSchoolIdsCached(); // «الكل» = الفاعلة فقط
    $ids = array_values(array_unique(array_filter(array_map('intval', (array)$ids), fn($x) => $x > 0)));
    if (count($ids) !== 1) return null;
    $sid = $ids[0];
    if (!array_key_exists($sid, $cache)) {
        $st = getDB()->prepare("SELECT * FROM schools WHERE id = ? AND is_deleted = 0");
        $st->execute([$sid]);
        $cache[$sid] = $st->fetch() ?: null;
    }
    return $cache[$sid];
}

// اسم مدرسة معيّنة بالـ id
function schoolNameById($id, $lang = null) {
    $lang = $lang ?: ($_SESSION['lang'] ?? 'fr');
    static $map = null;
    if ($map === null) {
        $map = [];
        foreach (getDB()->query("SELECT id, name_ar, name_fr FROM schools")->fetchAll() as $s) {
            $map[$s['id']] = $s;
        }
    }
    if (!isset($map[$id])) return '';
    return $lang === 'ar' ? $map[$id]['name_ar'] : $map[$id]['name_fr'];
}

/**
 * رابط شعار المدرسة للترويسة:
 * 1) إن كان `schools.logo_path` مضبوطاً والملف موجود → يُستعمل (شعار خاص).
 * 2) وإلا: مدارس/مراكز «مكسيموس» تأخذ شعارها الخاص `assets/logos/maximos.*`
 *    (شعار م.س.أ الموحّد على إفادات مكسيموس غلط — طلب المستخدم 2026-08-03).
 * 3) وإلا الشعار الموحّد `assets/logos/unified.(png|jpg|jpeg|svg)` إن وُجد.
 * 4) وإلا فراغ (تظهر الترويسة بالاسم فقط).
 */
function schoolLogoUrl($school) {
    $base = dirname(__DIR__);
    $lp = is_array($school) ? trim((string)($school['logo_path'] ?? '')) : '';
    if ($lp !== '' && is_file($base . '/' . ltrim($lp, '/'))) return BASE_URL . ltrim($lp, '/');
    $nameAr = is_array($school) ? (string)($school['name_ar'] ?? '') : '';
    $nameFr = is_array($school) ? (string)($school['name_fr'] ?? '') : '';
    if (mb_strpos($nameAr, 'مكسيموس') !== false || stripos($nameFr, 'maxim') !== false) {
        foreach (['png', 'jpg', 'jpeg', 'svg'] as $e) {
            if (is_file($base . "/assets/logos/maximos.$e")) return BASE_URL . "assets/logos/maximos.$e";
        }
    }
    foreach (['png', 'jpg', 'jpeg', 'svg'] as $e) {
        if (is_file($base . "/assets/logos/unified.$e")) return BASE_URL . "assets/logos/unified.$e";
    }
    return '';
}

/**
 * ترويسة المدرسة الرسمية الكاملة كصورة A4 (شعار + اسم + تذييل) إن وُجدت:
 * `assets/letterheads/{schoolId}_{ar|fr}.(jpg|jpeg|png)`. تُستعمل كخلفية للإفادة فتطلع طبق الأصل.
 */
function schoolLetterheadUrl($school, $lang = 'ar') {
    $base = dirname(__DIR__);
    $id = is_array($school) ? (int)($school['id'] ?? 0) : 0;
    if (!$id) return '';
    $lang = ($lang === 'fr' || $lang === 'en') ? 'fr' : 'ar';
    foreach (['jpg', 'jpeg', 'png'] as $e) {
        if (is_file($base . "/assets/letterheads/{$id}_{$lang}.$e")) return BASE_URL . "assets/letterheads/{$id}_{$lang}.$e";
    }
    return '';
}

// =====================================================
// Security
// =====================================================
function e($str) {
    return htmlspecialchars((string)$str, ENT_QUOTES, 'UTF-8');
}

/**
 * توكن رابط فورم تحديث معلومات الأستاذ (يمنع تخمين الروابط). ثابت لكل أستاذ.
 */
/**
 * 🔴 سرّ روابط الأساتذة (2026-07-30): كان السرّ نصّاً ثابتاً داخل الكود، ومستودع الكود
 * **عام** على GitHub — فأي شخص يستطيع حساب رابط كل أستاذ (١٦٨١ موظفاً) وفتح بياناته
 * الشخصية (الاسم، الولادة، اسم الأم، العنوان الكامل، الهواتف، رقم الضمان والرقم المالي).
 * الآن السرّ **عشوائي لكل تنصيب**، يُولَّد ذاتياً ويُخزَّن في قاعدة البيانات (خارج الكود)
 * فلا يُحسَب من الكود المنشور.
 * ⚠️ الروابط المُرسَلة سابقاً تتوقّف — يُرسَل رابط جديد من صفحة «تحديث معلومات الأساتذة».
 */
function infoFormSecret() {
    static $sec = null;
    if ($sec !== null) return $sec;
    $sec = (string)getSetting('info_form_secret', '');
    if ($sec === '' || strlen($sec) < 32) {
        try { $sec = bin2hex(random_bytes(32)); }
        catch (Exception $e) { $sec = hash('sha256', uniqid('', true) . microtime(true)); }
        setSetting('info_form_secret', $sec);
    }
    return $sec;
}

function infoFormToken($empId) {
    return substr(hash_hmac('sha256', (string)((int)$empId) . '|info', infoFormSecret()), 0, 24);
}

/**
 * توكن رابط المدرسة (رابط واحد للمجموعة): الأستاذ يفتحه ويختار اسمه.
 */
function schoolFormToken($schoolId) {
    return substr(hash_hmac('sha256', (string)((int)$schoolId) . '|school', infoFormSecret()), 0, 24);
}

/**
 * توكن الرابط الموحّد لكل المدارس: الأستاذ يختار مدرسته ثم اسمه.
 */
function allFormToken() {
    return substr(hash_hmac('sha256', 'ALL|school', infoFormSecret()), 0, 24);
}

/**
 * المسؤولون الموقّعون للمدرسة (اسم + اسم أجنبي + صفة + هاتف) — يختار المستخدم منهم عند الطباعة/الإرسال.
 * مخزّنون كـ JSON في جدول الإعدادات بمفتاح `school_signatories_<id>` (بلا تعديل بنية قاعدة البيانات).
 * يُرجِع دائماً عنصراً واحداً على الأقل: إن لم تُعرّف لائحة، يقع على مدير المدرسة (director_name) وهاتفها.
 */
function schoolSignatories($school) {
    $sid = (int)($school['id'] ?? 0);
    $tr = function ($ar) { return ($ar !== '' && function_exists('arNameToFr')) ? arNameToFr($ar) : $ar; };
    $out = [];
    if ($sid) {
        $raw = getSetting('school_signatories_' . $sid, '');
        if ($raw !== '') {
            $arr = json_decode($raw, true);
            if (is_array($arr)) {
                foreach ($arr as $s) {
                    $nm = trim((string)($s['name'] ?? ''));
                    if ($nm === '') continue;
                    $nmFr = trim((string)($s['name_fr'] ?? ''));
                    $out[] = [
                        'name'     => $nm,
                        'name_fr'  => $nmFr !== '' ? $nmFr : $tr($nm),
                        'title'    => trim((string)($s['title'] ?? '')),
                        'title_fr' => trim((string)($s['title_fr'] ?? '')),
                        'phone'    => trim((string)($s['phone'] ?? '')),
                    ];
                }
            }
        }
    }
    if (!$out) { // الافتراضي: مدير المدرسة
        $dn = trim((string)($school['director_name'] ?? ''));
        $dnFr = trim((string)($school['director_name_fr'] ?? ''));
        $out[] = [
            'name'     => $dn,
            'name_fr'  => $dnFr !== '' ? $dnFr : $tr($dn),
            'title'    => 'المدير',
            'title_fr' => 'Directeur',
            'phone'    => trim((string)($school['phone'] ?? '')),
        ];
    }
    return $out;
}

/**
 * رقم هاتف لبناني → صيغة wa.me الدولية (961...) لإرسال واتساب.
 */
/**
 * 📞 (2026-11-05 «بأرقام هاتف الأساتذة كلهن مش حاطين - بين الكود والرقم») الشكل الموحَّد للهاتف اللبناني: «03-888849»
 * (رمزان، شرطة، ستّة أرقام). يقبل أي فواصل (/ - فراغ) و+961/961/00961 والأرقام العربية، والقديم 7 أرقام (3xxxxxx ⇒ 03-xxxxxx).
 * ما لا يطابق 8 أرقام لبنانية يُعاد كما هو (مقصوصاً) — لا يُخترَع رقم.
 */
function normalizeLbPhone($phone): string {
    $s = trim((string)$phone);
    if ($s === '') return '';
    $s = function_exists('arabicDigitsFr') ? arabicDigitsFr($s) : $s;
    $d = preg_replace('/\D+/', '', $s);
    if (preg_match('/^(00961|961)(\d{7,8})$/', $d, $m)) { $d = $m[2]; if (strlen($d) === 7) $d = '0' . $d; }
    if (strlen($d) === 7 && $d[0] === '3') $d = '0' . $d;
    if (strlen($d) === 8) return substr($d, 0, 2) . '-' . substr($d, 2);   // 03/01…09 و70/71/76/78/79/81
    return $s;
}
function waPhone($phone) {
    $d = preg_replace('/\D+/', '', (string)$phone);
    if ($d === '') return '';
    if (strpos($d, '961') === 0) return $d;
    $d = ltrim($d, '0');
    return '961' . $d;
}

function csrfToken() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verifyCsrf($token) {
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

/** حقل مخفي للتوكن — يوضع داخل النماذج. */
function csrfField() {
    return '<input type="hidden" name="csrf" value="' . csrfToken() . '">';
}

/**
 * يتحقّق من توكن CSRF عند أي طلب POST؛ يوقف التنفيذ برسالة إن كان غير صحيح.
 * يُستدعى في بداية كل صفحة فيها معالج POST (بعد requireLogin).
 */
function requireCsrf() {
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && !verifyCsrf($_POST['csrf'] ?? '')) {
        http_response_code(400);
        die('<div style="font-family:sans-serif;padding:40px;text-align:center;color:#b91c1c">'
          . '⚠️ Jeton de sécurité invalide / رمز الأمان غير صحيح — أعد تحميل الصفحة وحاول مجدداً.<br><br>'
          . '<a href="javascript:history.back()">Retour / رجوع</a></div>');
    }
}

/**
 * 🔒 رجوع آمن بعد المبدّلات (العملة/السنة/المدرسة/اللغة): يقبل الـReferer فقط إن كان
 * من نفس الموقع — كان أي رابط خارجي يستدعي مبدّلاً فيُرجَع المستخدم إلى الموقع الخارجي.
 */
function safeBackUrl($fallback = null) {
    $fallback = $fallback ?: (BASE_URL . 'index.php');
    $ref = $_SERVER['HTTP_REFERER'] ?? '';
    if ($ref === '') return $fallback;
    $rHost = parse_url($ref, PHP_URL_HOST);
    $myHost = preg_replace('/:\d+$/', '', (string)($_SERVER['HTTP_HOST'] ?? ''));
    if (!$rHost || !$myHost || strcasecmp((string)$rHost, $myHost) !== 0) return $fallback;
    return $ref;
}

/**
 * 🔒 حماية موحّدة لأي عملية تعديل تُنفَّذ عبر رابط (GET) — تُستدعى في بداية كل فرع
 * يعدّل/يحذف/يعيد الحساب بلا فورم POST (احتساب، ترقية، حذف بندٍ، حذف سعر صرف…).
 * تمنع أمرين معاً:
 *   1) صلاحية: حساب «قراءة فقط» (viewer) لا يعدّل شيئاً — قفل الـviewer المركزي كان يرى
 *      الـGET قراءةً فيمرّ، فكان بإمكان حساب مدرسة إعادة حساب كل رواتب مدرسته من الكشف السنوي.
 *   2) CSRF: الطلب يجب أن يكون من داخل البرنامج نفسه (same-origin) — فلا ينفّذ رابطٌ
 *      أو صورةٌ في بريد/موقع خارجي عمليةً بحساب المدير وهو فاتح البرنامج.
 * تُطبَّق على كل البرنامج (feedback-apply-fixes-program-wide).
 */
function requireWriteAction($redirect = null) {
    $back = $redirect ?: (BASE_URL . 'index.php');
    if (!canEdit()) {
        $_SESSION['flash_error'] = 'قراءة فقط: التعديل غير مسموح. / Lecture seule : modification interdite.';
        header('Location: ' . $back);
        exit;
    }
    // مصدر الطلب: نقبل same-origin (المتصفحات الحديثة ترسل Sec-Fetch-Site)، أو Referer من نفس الموقع.
    $sfs = $_SERVER['HTTP_SEC_FETCH_SITE'] ?? '';
    if ($sfs !== '' && !in_array($sfs, ['same-origin', 'same-site', 'none'], true)) {
        $_SESSION['flash_error'] = 'طلب غير صالح (مصدر خارجي) / Requête externe refusée.';
        header('Location: ' . $back);
        exit;
    }
    if ($sfs === '') { // متصفح قديم: تحقّق من الـReferer
        $ref = $_SERVER['HTTP_REFERER'] ?? '';
        if ($ref !== '') {
            $rHost = parse_url($ref, PHP_URL_HOST);
            $myHost = $_SERVER['HTTP_HOST'] ?? '';
            if ($rHost && $myHost && strcasecmp((string)$rHost, preg_replace('/:\d+$/', '', $myHost)) !== 0) {
                $_SESSION['flash_error'] = 'طلب غير صالح (مصدر خارجي) / Requête externe refusée.';
                header('Location: ' . $back);
                exit;
            }
        }
    }
}

// =====================================================
// Barre d'export / شريط الطباعة والتصدير
// =====================================================
/**
 * يطبع شريط أزرار: طباعة / PDF / Excel / Word / WhatsApp / Email.
 * $title: اسم الملف/العنوان. $opts: ['phone'=>..., 'email'=>..., 'wa'=>true, 'email_btn'=>true]
 * يعمل عبر assets/js/export.js على المنطقة #ppExportArea أو #pageContent.
 */
/** نصّ آمن ليوضع بين فاصلتين عُليَين داخل JavaScript مكتوب بخاصيّة HTML (onclick="f('…')") — يرمّز ' و " و \ والأسطر و < > & */
function jsAttr($s): string {
    $j = json_encode((string)$s, JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP);
    return $j === false ? '' : substr($j, 1, -1);
}
function exportToolbar($title = 'document', $opts = []) {
    // 🩹 (2026-10-03 «الكبسات ما عم يشتغلو» — تقرير صندوق التعويضات): العنوان يدخل نصّاً داخل JavaScript بالكبسة (onclick)، والفاصلة العليا
    // بعنوان مثل «Caisse d'indemnités» كانت تقطع النصّ فتتعطّل كبسات إكسل/وورد/واتساب/إيميل. jsAttr = ترميز آمن لنصّ JS داخل خاصيّة HTML.
    $t  = jsAttr($title);
    $ph = isset($opts['phone']) ? jsAttr(preg_replace('/[^0-9]/', '', (string)$opts['phone'])) : '';
    $em = isset($opts['email']) ? jsAttr($opts['email']) : '';
    $showWa    = $opts['wa']        ?? true;
    $showEmail = $opts['email_btn'] ?? true;
    // مستخدم «قراءة فقط» (حساب مدرسة): يُسمح له بالتصدير كـ PDF و WhatsApp فقط — لا طباعة مباشرة/Excel/Word/Email
    $viewerOnly = isViewer();
    // 🏛️📤 (2026-11-23 «خلّي خيار الإرسال: الواتساب والإيميل والوورد والإكسل بالطباعة» — لابتوب الرئاسة العامة) الرئاسة: كل خيارات الإخراج
    //    (طباعة · PDF · Excel · Word · WhatsApp من واتسابها · Email من البرنامج مسجَّلاً بسجلّ الإيميلات) — وتبقى بلا «تعديل / كتابة». حسابات المدارس كما هي.
    $hqFull = $viewerOnly && viewerIsHq();
    if ($viewerOnly && !$hqFull) { $showEmail = false; }
    // النماذج الحكومية الثابتة: نخفي Excel/Word العامّين (يطلعان متل بلوك/صورة) — محلّهما
    // التعبئة من القالب الرسمي (أزرار خاصة بالصفحة) + PDF رسمي. $opts['no_office']=true.
    $noOffice = $opts['no_office'] ?? false;
    // وضع التوليد على الخادم: ملفات Excel/Word حقيقية منسّقة (أنظف من تصدير المتصفّح).
    // $opts['server'] = رابط أساس (مثل reports_export.php?report=...) فتُضاف &format=xlsx|docx.
    $server = $opts['server'] ?? '';
    $sv = $server ? htmlspecialchars($server, ENT_QUOTES) : '';
    $sep = (strpos($server, '?') !== false) ? '&' : '?';
    // «PDF رسمي» موحّد: طباعة الصفحة الحالية طبق الأصل عبر Chrome (يحافظ على شكل النماذج الرسمية).
    $reqUri = $_SERVER['REQUEST_URI'] ?? '';
    $relTarget = ltrim(preg_replace('#^' . preg_quote(rtrim(BASE_URL, '/'), '#') . '#', '', $reqUri), '/');
    $pdfName = preg_replace('/[^A-Za-z0-9_]+/', '_', $title) ?: 'document';
    // «بس اضغط زر طبع PDF ما بيطبع — ظبطها تطبع» (2026-08-21): view=1 → الـPDF يفتح بتبويب
    // جديد وشاشة الطباعة تطلع لحالها (كان ينزّل الملف بصمت عالـDownloads فيبدو أن ما صار شي)
    $officialPdf = ($relTarget && strpos($relTarget, 'print_pdf.php') === false)
        ? BASE_URL . 'pages/print_pdf.php?target=' . rawurlencode($relTarget) . '&name=' . rawurlencode($pdfName) . '&view=1'
        : '';
    ob_start(); ?>
    <div class="export-toolbar no-print no-export" style="display:flex;gap:6px;flex-wrap:wrap;margin-bottom:14px;align-items:center">
        <?php /* 🧹 (2026-10-17 «رتّب الكبسات بكل البرنامج… بعد في عجقة») الشريط بمجموعات بسطر واحد: [طباعة · PDF · تعديل] | [Excel · Word] | [واتساب · إيميل] | [اللغة] | «المزيد ▾» (الورقة/الأجزاء/قُدِّم للدولة) */ ?>
        <span class="xt-g xt-g1">
        <?php /* 🖨️ (2026-10-31 «لازم يكون في كبسة اطبع بدون ما نزّلها على الكمبيوتر») كبسة الطباعة ظاهرة لحساب المدرسة أيضاً: تفتح الـPDF الرسمي بشاشة الطباعة مباشرة (html_export inline — عرض فقط، بلا تنزيل) */ ?>
        <button type="button" class="btn btn-sm btn-primary" onclick="ppPrint(this)" title="ورقة جاهزة للطباعة من محرّك الطباعة الرسمي — تفتح شاشة الطباعة مباشرة بلا تنزيل"><i class="fas fa-print"></i> Imprimer / طباعة</button>
        <?php // 💾 (2026-09-13 «كبسة احفظها على الكمبيوتر عم تطلع متل طباعة على الورق») زرّ PDF = تنزيل ملف حقيقي فوراً بالمتصفّح
              // (pdf-save.js لأي صفحة)؛ «PDF رسمي» عبر Chrome يبقى حيث الأداة متوفّرة (الكمبيوتر) لأن الأونلاين بلا node يرجع لحوار الطباعة
              $hasPup = is_file(__DIR__ . '/../tools/page_to_pdf.js') && is_dir(__DIR__ . '/../tools/node_modules/puppeteer-core') && (@is_file('C:/Program Files/nodejs/node.exe') || stripos(PHP_OS, 'WIN') === 0); ?>
        <button type="button" class="btn btn-sm btn-danger" onclick="msaSavePdfStart(this)" title="ينزّل ملف PDF عالكمبيوتر فوراً (بلا شاشة طباعة)"><i class="fas fa-file-pdf"></i> PDF — احفظ عالكمبيوتر</button>
        <?php /* 🖨️ (2026-10-11) زرّ «PDF رسمي» عبر Chrome أُزيل: كبسة PDF صارت من محرّك الطباعة الرسمي على الخادم بكل مكان (لا كبسات مكرّرة) */ ?>
        <?php // ✏️ (2026-10-08 «دايماً عمول هيك بكل الإفادات»): كبسة «تعديل / كتابة» بكل مستند — تخلّي الإفادة/النموذج قابلاً للكتابة قبل الطباعة
              //    (ppEditToggle بـexport.js؛ تُخفى تلقائياً حيث لا مستند بالصفحة). بلا حفظ بالقاعدة. ?>
        <?php /* 🏛️👁️ (2026-11-23 «بس لازم تشوف… غير قابلة للتعديل») الرئاسة العامة: بلا كبسة «تعديل / كتابة» — تشوف وتطبع فقط */ if (!viewerIsHq() && !viewerStrictSchool()): ?><button type="button" class="btn btn-sm btn-gold" id="msaEditBtn" onclick="ppEditToggle(this)" title="عدّل أي سطر أو خانة بالمستند قبل الطباعة (للطباعة فقط)" style="display:none"><i class="fas fa-pen"></i> <span>Modifier / تعديل / كتابة</span></button><?php endif; ?>
        </span>
        <span class="xt-g xt-g2">
        <?php if (!$viewerOnly || $hqFull): ?>
            <?php if ($server): ?>
            <a class="btn btn-sm btn-success" href="<?= $sv . $sep ?>format=xlsx"><i class="fas fa-file-excel"></i> Excel</a>
            <a class="btn btn-sm btn-info" href="<?= $sv . $sep ?>format=docx"><i class="fas fa-file-word"></i> Word</a>
            <?php else: /* 🖨️ 2026-10-03 «كل خيارات الطبع بأي صفحة»: النماذج الرسمية أيضاً — الإكسل العامّ يُزال بالمتصفّح حيث للصفحة إكسل رسمي (data-generic-xls) */ ?>
            <button type="button" class="btn btn-sm btn-success"<?= $noOffice ? ' data-generic-xls="1"' : '' ?> onclick="ppExcel('<?= $t ?>')"><i class="fas fa-file-excel"></i> Excel</button>
            <button type="button" class="btn btn-sm btn-info" onclick="ppWord('<?= $t ?>')"><i class="fas fa-file-word"></i> Word</button>
            <?php endif; ?>
        <?php endif; ?>
        </span>
        <span class="xt-g xt-g3">
        <?php if ($showWa): ?>
            <?php if ($viewerOnly): ?>
            <button type="button" class="btn btn-sm" style="background:#25D366;color:#fff" onclick="ppWhatsAppPdf('<?= $t ?>','<?= $ph ?>','<?= jsAttr($officialPdf) ?>')" title="يجهّز ملف الـPDF ويبعته دغري عالواتساب"><i class="fab fa-whatsapp"></i> WhatsApp PDF</button>
            <?php else: ?>
            <button type="button" class="btn btn-sm" style="background:#25D366;color:#fff" onclick="ppWhatsApp('<?= $t ?>','<?= $ph ?>')"><i class="fab fa-whatsapp"></i> WhatsApp</button>
            <?php endif; ?>
        <?php endif; ?>
        <?php if ($showEmail): ?>
        <button type="button" class="btn btn-sm btn-light" onclick="ppEmail('<?= $t ?>','<?= $em ?>')"><i class="fas fa-envelope"></i> Email</button>
        <?php endif; ?>
        </span>
        <span class="xt-g xt-g4">
        <?php // 🌐 (2026-10-10 مساءً) لغة التقرير: عربي / فرنسي / الاثنان + جهة الأعمدة للإكسل (doclang.js) — ليس بالبطاقة السنوية
              if ((($GLOBALS['currentPage'] ?? '') !== 'annual')): /* تُخفى بالـJS حيث لا مستند بالصفحة */ ?>
        <?php if (!empty($opts['doc_langs'])): /* 🌐 (2026-10-24 p1 «بحطّ اللغة فرنسي بتضلّها الكتابة بالعربي») مستند بلغته الخاصّة (إفادة/بطاقة): كبسات لغته هنا محلّ حبوب قاموس التقارير — اللغة = كل النصّ */ ?>
        <span class="rl-chips doc-langs" title="لغة المستند / Langue du document">
            <?php foreach ($opts['doc_langs'] as $dl): ?><a class="rl-chip<?= !empty($dl['on']) ? ' on' : '' ?>" href="<?= htmlspecialchars((string)$dl['href'], ENT_QUOTES) ?>" data-doclang="<?= htmlspecialchars((string)($dl['key'] ?? ''), ENT_QUOTES) ?>"><?= htmlspecialchars((string)$dl['label'], ENT_QUOTES) ?></a><?php endforeach; ?>
        </span>
        <?php else: ?>
        <span class="rl-chips" title="لغة التقرير والإكسل / Langue du rapport et de l’Excel">
            <button type="button" class="rl-chip" data-rl="ar">عربي</button><button type="button" class="rl-chip" data-rl="fr">Français</button><button type="button" class="rl-chip" data-rl="both">عربي + Français</button>
        </span>
        <?php endif; ?>
        <?php endif; ?>
        </span>
        <details class="xt-more no-print"><summary class="btn btn-sm btn-light" title="خيارات إضافية: اتجاه الورقة، أجزاء الجدول، تسجيل التقديم للدولة"><i class="fas fa-ellipsis"></i> Plus / المزيد</summary>
            <div class="xt-menu">
        <?php // 💱 (2026-10-17) سطر «سعر الصرف المعتمد» بعناوين المستندات: إظهار/إخفاء بكل البرنامج (جلسة، يرجع للصفحة نفسها) ?>
        <a class="btn btn-sm btn-light" id="msaRateLineBtn" href="<?= BASE_URL ?>switch_rateline.php?show=<?= rateLineHidden() ? '1' : '0' ?>" title="سطر سعر الدولار تحت عنوان كل تقرير وإفادة وبطاقة: إظهار أو إخفاء بكل البرنامج"><i class="fas fa-money-bill-transfer"></i> <?= rateLineHidden() ? 'Afficher le taux de change / أظهر سعر الصرف بالعنوان' : 'Masquer le taux de change / شيل سعر الصرف من العنوان' ?></a>
        <?php // ➕ (2026-10-17 «خيار للمجاميع: كلها أو كل سطر كمان») عمود مجموع السطر + سطر مجموع كل فئة — بكل جداول التقارير (totals.js) ?>
        <a class="btn btn-sm btn-light" id="msaRowSumBtn" href="<?= BASE_URL ?>switch_totals.php?rowsum=<?= totalsRowSum() ? '0' : '1' ?>" title="خانة بآخر كل سطر فيها مجموع أرقام السطر (الليرة والدولار كلٌّ على حدة)"><i class="fas fa-<?= totalsRowSum() ? 'square-check' : 'square' ?>"></i> Total par ligne / مجموع كل سطر</a>
        <a class="btn btn-sm btn-light" id="msaColSumBtn" href="<?= BASE_URL ?>switch_totals.php?cols=<?= totalsCols() ? '0' : '1' ?>" title="مجموع كل عمود أرقام بسطور المجاميع (الفئة والعامّ)، ويُضاف سطر مجموع عامّ حيث لا يوجد"><i class="fas fa-<?= totalsCols() ? 'square-check' : 'square' ?>"></i> Totaux par colonne / مجموع كل عمود</a>
        <a class="btn btn-sm btn-light" id="msaGrpSumBtn" href="<?= BASE_URL ?>switch_totals.php?group=<?= totalsGroup() ? '0' : '1' ?>" title="سطر مجموع تحت كل فئة (الملاك/المتعاقدين/الموظفين) قبل المجموع العام"><i class="fas fa-<?= totalsGroup() ? 'square-check' : 'square' ?>"></i> Sous-total par catégorie / مجموع كل فئة</a>
        <?php if (!empty($GLOBALS['msa_m13_opt'])): // 🎁 (2026-10-18) تقارير المصاريف السنوية فقط: شهر التعويض (13) مشمول أو لا — بلا ضرائب ولا ضمان ولا صندوق ?>
        <a class="btn btn-sm <?= m13InReports() ? 'btn-success' : 'btn-light' ?>" id="msaM13Btn" href="<?= BASE_URL ?>switch_m13.php?on=<?= m13InReports() ? '0' : '1' ?>" title="شهر التعويض (13) كما على البطاقة السنوية: يُضاف إلى الرواتب والصافي والمتوجّب كمبلغ بلا محسومات — لا يدخل أبداً بتقارير الضمان والمالية وصندوق التعويضات"><i class="fas fa-<?= m13InReports() ? 'square-check' : 'square' ?>"></i> 13e mois (indemnité) / شهر التعويض (13): <?= m13InReports() ? 'مشمول' : 'غير مشمول' ?></a>
        <?php endif; ?>
        <?php if ((($GLOBALS['currentPage'] ?? '') !== 'annual')): ?>
            <span class="rl-sides"><button type="button" class="rl-side" data-rs="rtl" title="الأعمدة من اليمين / Colonnes depuis la droite">⇤ من اليمين</button><button type="button" class="rl-side" data-rs="ltr" title="Colonnes depuis la gauche / الأعمدة من الشمال">De gauche ⇥</button></span>
        <?php endif; ?>
        <?php // 🔄 (2026-09-14 «وقت عم اطبع بتضل لاندسكيب ما بيغير على بورتريه بالبرنت»): اتجاه الورقة كان مثبّتاً بالـCSS فحوار
              // المتصفّح يرفض تغييره — زرّ واحد بكل البرنامج يقلب أفقي ⇄ عمودي للطباعة ولـPDF معاً (msaToggleOrient بـexport.js) ?>
        <button type="button" class="btn btn-sm btn-light" id="msaOrientBtn" onclick="msaToggleOrient()" title="اتجاه الورقة بالطباعة وPDF — اكبس للتبديل"><i class="fas fa-rotate"></i> <span>Orientation / الورقة</span></button>
        <?php // 📄 (2026-10-11) الجدول العريض بالـPDF: أجزاء بخط 12 (الافتراضي) ⇄ ورقة وحدة بخط أصغر — يظهر فقط حين يكون الجدول 10 أعمدة وأكثر (export.js msaFitInit) ?>
        <button type="button" class="btn btn-sm btn-light" id="msaFitBtn" onclick="msaFitToggle(this)" title="الجدول العريض: أجزاء بخط 12 مع تكرار الاسم بكل جزء، أو كل الأعمدة بورقة وحدة بخط أصغر" style="display:none"><i class="fas fa-table-columns"></i> <span>Parties / أجزاء ⇄</span></button>
        <?php // ⚖️📤 (2026-10-10 «بس اطبع تقرير بدي ابعتو للدولة لازم يكون في محل حطّ انبعت وما بقى يتغيّر شي»): زرّ «انبعت للدولة» بكل مستند رسمي —
              //    يقفل نسخة طبق الأصل (legal.js + pages/legal_mark.php)؛ إذا سبق إرساله يُخفى الزرّ ويظهر شريط الحالة (مطابق / تغيّر ⇒ صحّحه أو خلّيه)
              $legalCtx = (!$viewerOnly && function_exists('legalFilingContext')) ? legalFilingContext() : null;
              if ($legalCtx && !empty($legalCtx['auth'])) { $GLOBALS['msaLegalCtx'] = $legalCtx + ['title' => (string)$title]; } ?>
        <?php if ($legalCtx && !empty($legalCtx['auth'])): ?>
        <button type="button" class="btn btn-sm btn-dark" id="legalSendBtn" title="تسجيل أنّك قدّمت هالتقرير للدولة (البرنامج ما بيبعت شي بنفسه) — بينحفظ طبق الأصل وما بيتغيّر"<?= $legalCtx['filing'] ? ' style="display:none"' : '' ?>><i class="fas fa-paper-plane"></i> Remis à l’État / سجّل: قُدِّم للدولة</button>
        <?php endif; ?>
            </div>
        </details>
        <script>if(!window.__xtMoreInit){window.__xtMoreInit=1;document.addEventListener("click",function(e){document.querySelectorAll("details.xt-more[open]").forEach(function(d){if(!d.contains(e.target))d.removeAttribute("open");});});}</script>
    </div>
    <?php return ob_get_clean();
}

// =====================================================
// Formatting
// =====================================================
/**
 * 🔢 رقم للعرض بلا «.00» وبلا نقطة (2026-11-09 «ببرنامج الرواتب ما تحطّلي الرقم في نقطة ومن بعدو صفورا… خاصّة أرقام الموازنة»
 *    ثمّ «إذا في كسور منحطّ فاصلة»): الآلاف بفاصلة، الرقم الصحيح بلا كسر، والكسر الحقيقي بفاصلة لا نقطة (12,5 · 1,250,50).
 *    $trimAll = true ⇒ تُشال أصفار آخر الكسر كلّها (نِسَب/ساعات/درجات: 12,5)؛ false ⇒ الكسر بخاناته كاملة إن وُجد (مبالغ: 12,50).
 *    للعرض فقط — لا تُستعمل لقيمة تُحسَب أو تُخزَّن أو لخانة type=number. القراءة العكسية = numLoose().
 */
function nfc($v, int $dec = 2, bool $trimAll = false): string {
    $s = number_format((float)$v, max(0, $dec), '.', ',');
    $p = strpos($s, '.'); if ($p === false) return $s;
    $int = substr($s, 0, $p); $frac = substr($s, $p + 1);
    if ($trimAll || trim($frac, '0') === '') $frac = rtrim($frac, '0');
    if ($frac === '') return ($int === '-0') ? '0' : $int;
    return $int . ',' . $frac;
}
/**
 * 🔢 قراءة رقم مكتوب بفواصل: «1,250» = 1250 (آلاف) · «12,5» / «1,250,50» = كسر بفاصلة (خانة أو خانتان بعد آخر فاصلة) · «12.5» كسر بنقطة.
 *    مجموعة الآلاف دائماً 3 أرقام، فخانة/خانتان بعد آخر فاصلة لا تكونان إلا كسراً.
 */
function numLoose($v): float {
    $s = str_replace([' ', "\u{00A0}", '٬', "\u{202A}", "\u{202C}"], '', trim((string)$v));
    if ($s === '') return 0.0;
    if (strpos($s, '.') === false && preg_match('/^(-?[\d,]*\d),(\d{1,2})$/', $s, $m)) return (float)(str_replace(',', '', $m[1]) . '.' . $m[2]);
    return (float)str_replace(',', '', $s);
}

/**
 * 🩹 مرّة واحدة (2026-11-09): رقم مدرسة أبلح عند صندوق التعويضات = 3751 (كما يكتبه موقع الصندوق بحسابها «راهبات المخلصيات - سيدة النياح»)؛
 *    خانته كانت فارغة بالبرنامج، وكبسة «رحّل من برنامج الرواتب» تعرف المدرسة بهذا الرقم. يُكتب فقط إن كانت الخانة فارغة ولا مدرسة أخرى تحمله.
 */
function healAblahCaisseNo20261109(): void {
    if (getSetting('heal_ablah_caisse_no_20261109', '') !== '') return;
    try {
        $db = getDB(); $done = 'skip';
        $taken = (int)$db->query("SELECT COUNT(*) FROM schools WHERE TRIM(COALESCE(caisse_number, '')) = '3751'")->fetchColumn();
        if (!$taken) { $n = $db->exec("UPDATE schools SET caisse_number = '3751' WHERE id = 7 AND is_deleted = 0 AND TRIM(COALESCE(caisse_number, '')) = '' AND name_ar LIKE '%النياح%'"); if ($n) $done = 'set'; }
        setSetting('heal_ablah_caisse_no_20261109', date('Y-m-d H:i:s') . ' ' . $done);
    } catch (Throwable $e) { /* يُعاد بالفتحة التالية */ }
}

/** 🔢 نصّ محفوظ قديم (سجلّ/قرار) فيه كسر بنقطة «23.5» ⇒ يُعرض بفاصلة «23,5» — التواريخ والأرقام المنقّطة (30.9.2026، v2.0.0) لا تُمسّ. للعرض فقط. */
function nfcText($s): string { return (string)preg_replace('/(?<![\d.,])(\d+)\.(\d{1,2})(?![\d.])/u', '$1,$2', (string)$s); }

function formatLBP($amount, $withCurrency = true) {
    $formatted = number_format((float)$amount, 0, '.', ',');
    return $withCurrency ? $formatted . ' L.L' : $formatted;
}

// تحويل رقم صحيح إلى كلمات عربية (للإفادات الرسمية: «فقط ... ليرة لبنانية لا غير»)
/* 💬 تفقيط بالإنكليزي (بطلب المستخدم 2026-08-20 — إفادة السفارة): 1500 → One Thousand Five Hundred */
function numToEnglishWords($num): string {
    $num = (int)round((float)$num);
    if ($num == 0) return 'Zero';
    if ($num < 0) return 'Minus ' . numToEnglishWords(-$num);
    $ones = ['', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine', 'Ten',
             'Eleven', 'Twelve', 'Thirteen', 'Fourteen', 'Fifteen', 'Sixteen', 'Seventeen', 'Eighteen', 'Nineteen'];
    $tens = ['', '', 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety'];
    $below1000 = function (int $x) use ($ones, $tens): string {
        $out = [];
        if ($x >= 100) { $out[] = $ones[intdiv($x, 100)] . ' Hundred'; $x %= 100; }
        if ($x >= 20) {
            $t = $tens[intdiv($x, 10)];
            $out[] = ($x % 10) ? $t . '-' . $ones[$x % 10] : $t;
        } elseif ($x > 0) {
            $out[] = $ones[$x];
        }
        return implode(' ', $out);
    };
    $parts = [];
    foreach ([[1000000000, 'Billion'], [1000000, 'Million'], [1000, 'Thousand'], [1, '']] as [$div, $label]) {
        if ($num >= $div) {
            $q = intdiv($num, $div); $num %= $div;
            $parts[] = trim($below1000($q) . ($label !== '' ? ' ' . $label : ''));
        }
    }
    return implode(' ', $parts);
}

/* 💬 تفقيط بالفرنسي (بطلب المستخدم 2026-08-20 — إفادة السفارة الفرنسية):
 * 1500 → mille cinq cents — بقواعد الفرنسية (et un / soixante-dix / quatre-vingts / cents) */
function numToFrenchWords($num): string {
    $num = (int)round((float)$num);
    if ($num == 0) return 'zéro';
    if ($num < 0) return 'moins ' . numToFrenchWords(-$num);
    $ones = ['', 'un', 'deux', 'trois', 'quatre', 'cinq', 'six', 'sept', 'huit', 'neuf', 'dix', 'onze', 'douze',
             'treize', 'quatorze', 'quinze', 'seize', 'dix-sept', 'dix-huit', 'dix-neuf'];
    $below100 = function (int $x) use ($ones): string {
        if ($x < 20) return $ones[$x];
        $names = [2 => 'vingt', 3 => 'trente', 4 => 'quarante', 5 => 'cinquante', 6 => 'soixante'];
        $t = intdiv($x, 10); $u = $x % 10;
        if ($t <= 6) return $u == 1 ? $names[$t] . ' et un' : $names[$t] . ($u ? '-' . $ones[$u] : '');
        if ($t == 7) return $x == 71 ? 'soixante et onze' : 'soixante-' . $ones[$x - 60];
        if ($x == 80) return 'quatre-vingts';
        return 'quatre-vingt-' . $ones[$x - 80];
    };
    $below1000 = function (int $x) use ($below100): string {
        if ($x < 100) return $below100($x);
        $h = intdiv($x, 100); $r = $x % 100;
        $cent = ($h == 1) ? 'cent' : $below100($h) . ' cent' . ($r == 0 ? 's' : '');
        return $cent . ($r ? ' ' . $below100($r) : '');
    };
    $parts = [];
    foreach ([[1000000000, 'milliard', true], [1000000, 'million', true], [1000, 'mille', false]] as [$div, $label, $plural]) {
        if ($num >= $div) {
            $q = intdiv($num, $div); $num %= $div;
            if ($label === 'mille') $parts[] = ($q == 1) ? 'mille' : $below1000($q) . ' mille';
            else $parts[] = $below1000($q) . ' ' . $label . (($plural && $q > 1) ? 's' : '');
        }
    }
    if ($num > 0) $parts[] = $below1000($num);
    return implode(' ', $parts);
}

function numToArabicWords($num) {
    $num = (int)round((float)$num);
    if ($num === 0) return 'صفر';
    $ones = ['','واحد','اثنان','ثلاثة','أربعة','خمسة','ستة','سبعة','ثمانية','تسعة','عشرة','أحد عشر','اثنا عشر','ثلاثة عشر','أربعة عشر','خمسة عشر','ستة عشر','سبعة عشر','ثمانية عشر','تسعة عشر'];
    $tens = ['','','عشرون','ثلاثون','أربعون','خمسون','ستون','سبعون','ثمانون','تسعون'];
    $hund = ['','مئة','مئتان','ثلاثمئة','أربعمئة','خمسمئة','ستمئة','سبعمئة','ثمانمئة','تسعمئة'];
    $b3 = function($n) use ($ones,$tens,$hund) {
        $r = []; $h = intdiv($n,100); $rem = $n%100;
        if ($h) $r[] = $hund[$h];
        if ($rem) {
            if ($rem < 20) $r[] = $ones[$rem];
            else { $t = intdiv($rem,10); $o = $rem%10; if ($o) $r[] = $ones[$o]; $r[] = $tens[$t]; }
        }
        return implode(' و', $r);
    };
    $parts = [];
    foreach ([1000000000=>['مليار','ملياران','مليارات'],1000000=>['مليون','مليونان','ملايين'],1000=>['ألف','ألفان','آلاف']] as $val=>$nm) {
        if ($num >= $val) {
            $cnt = intdiv($num,$val); $num %= $val;
            if ($cnt==1) $parts[]=$nm[0];
            elseif ($cnt==2) $parts[]=$nm[1];
            elseif ($cnt>=3 && $cnt<=10) $parts[]=$b3($cnt).' '.$nm[2];
            else $parts[]=$b3($cnt).' '.$nm[0];
        }
    }
    if ($num>0) $parts[]=$b3($num);
    return implode(' و', $parts);
}

/* ✍️ (2026-08-25) قاعدة «بدون الفراطات — داون للرقم»: كل مبلغ دولار يُعرض صحيحاً
   بالتدوير لتحت (20.5 ⇒ 20). التخزين/الضرائب/ملفات الوزارة (بالليرة) لا تُمسّ. */
function formatUSD($amount, $withCurrency = true) {
    $formatted = number_format(floor((float)$amount), 0, '.', ',');
    return $withCurrency ? '$' . $formatted : $formatted;
}

// =====================================================
// عرض العملة (ليرة/دولار/الاثنين) — زرّ خيار موحّد لكل التقارير والملفات والإفادات
// =====================================================
/**
 * وضع عرض العملة المختار من المستخدم عبر مبدّل الترويسة:
 *   'both' (افتراضي) = ليرة والدولار تحتها | 'lbp' = ليرة فقط | 'usd' = دولار فقط.
 */
function displayCurrency(): string {
    $c = $_SESSION['display_currency'] ?? 'both';
    return in_array($c, ['both', 'lbp', 'usd'], true) ? $c : 'both';
}

/** تحويل مبلغ مخزّن بالليرة إلى دولار حسب سعر صرف معطى (سعر شهر الراتب).
 *  ✍️ (2026-08-25) «بدون الفراطات»: التحويل ينزل لدولار صحيح (تدوير لتحت دائماً)
 *  — فتصير المجاميع جمعَ الأرقام المدوّرة نفسها (قاعدة «الأرقام تركب»). */
function lbpToUsd($lbp, $rate): float {
    $rate = (float)$rate;
    return $rate > 0 ? floor((float)$lbp / $rate) : 0.0;
}

/** التحويل المعاكس: مبلغ بالدولار → ليرة لبنانية بسعر صرف معطى.
 *  ✍️ (2026-08-28) بطلب المستخدم «بتحول من الدولار لللبناني ويطلع فراطات تعمل داون»:
 *  الناتج ليرة صحيحة بالتدوير لتحت دائماً — المصدر الواحد لكل تحويل دولار←ليرة
 *  (المحرّك: اتفاق direct_usd، العلاوات بالدولار، النقل اليومي بالدولار، والإفادات والمعاينات). */
function usdToLbp($usd, $rate): float {
    return floor((float)$usd * (float)$rate);
}

/** 🧮 (2026-08-28، شرحها المستخدم بمثال تيا نخلة — «قاعدة النسبة المئوية للأجر الإضافي»):
 *  الإضافي بالنسبة = (أساس الراتب بعد التدرّج ÷ السعر الرسمي القديم 1500) × النسبة٪
 *    ← داون للدولار (526.5 ⇒ 526) ← × سعر السوق (سعر شهر الراتب) ← داون للمليون ليرة
 *    (47,077,000 ⇒ 47,000,000 — «فراطات الليرة» = ما دون المليون هنا).
 *  متحقَّقة على كل ملاك البشارة بنسبة 45٪ (كارمن 40م، جورجيت 61م، روز 68م... نهاية 112م).
 *  بس يتغيّر الأساس (درجة جديدة) يتغيّر الإضافي تلقائياً — «إذا نحنا مطبّقين النسبة المئوية».
 *  السعر الرسمي قابل للتعديل بالإعدادات (official_usd_rate_lbp، الافتراضي 1500). */
/** السعر الرسمي القديم لقاعدة نسبة الإضافي — خيار بالإعدادات (طلبه «بدي 1500 يكون عندي خيار عدلها») */
function officialUsdRate(): float {
    $v = (float)getSetting('official_usd_rate_lbp', 1500);
    return $v > 0 ? $v : 1500.0;
}
/** نص السعر الرسمي للعرض (1500 أو ما عدّله المستخدم) */
function officialUsdRateLbl(): string {
    return rtrim(rtrim(number_format(officialUsdRate(), 2, '.', ''), '0'), '.');
}

/**
 * 🧮 النسبة المئوية للأجر الإضافي المعطاة للأستاذ بسنة دراسية (طلبه 2026-09-03 «حط النسبة المئوية المعطاة للأستاذ بالبطاقة»):
 * مجموع بنود prime_fixe الفاعلة من نوع percent المنطبقة على كل شهر من أشهر السنة (10←9، نفس منطق getBonusForMonth).
 * يرجع نصاً مثل «45» أو «45 / 50» (إذا اختلفت بين الأشهر) أو '' إن لا نسبة.
 */
/** 🧮 نسبة الإضافي المنطبقة على كل شهر من أشهر السنة: [month => pct] (0 إن لا نسبة) — نفس منطق getBonusForMonth. */
function employeeExtraPercentByMonth($db, $employeeId, $schoolYear) {
    $out = array_fill_keys([10, 11, 12, 1, 2, 3, 4, 5, 6, 7, 8, 9], 0.0);
    if (!preg_match('/^(\d{4})-(\d{4})$/', (string)$schoolYear)) return $out;
    try {
        $st = $db->prepare("SELECT amount, start_month, end_month FROM employee_bonuses
            WHERE employee_id = ? AND bonus_type = 'prime_fixe' AND is_active = 1 AND value_type = 'percent'
              AND (school_year IS NULL OR school_year = ?)");
        $st->execute([(int)$employeeId, $schoolYear]);
        $rows = $st->fetchAll(PDO::FETCH_ASSOC);
    } catch (Exception $e) { return $out; }
    foreach ($out as $month => $_) {
        $pct = 0.0;
        foreach ($rows as $r) {
            $s = $r['start_month']; $e = $r['end_month'];
            if ($s !== null && $e !== null) {
                $s = (int)$s; $e = (int)$e;
                if ($s <= $e) { if ($month < $s || $month > $e) continue; }
                else { if ($month < $s && $month > $e) continue; }
            }
            $pct += (float)$r['amount'];
        }
        $out[$month] = $pct;
    }
    return $out;
}
/** 🧮 الدولار «بالقانون» للإضافي بالنسبة: floor(floor(الأساس÷1500) × النسبة٪) — الرقم الذي يُضرب بسعر الشهر (طلبه 2026-09-03: البطاقة تُظهر 844 $ لا 837 $). */
function extraPercentLawUsd($pct, $basePlusEchelonLbp) {
    if ($pct <= 0 || $basePlusEchelonLbp <= 0) return 0;
    return (int)floor(floor($basePlusEchelonLbp / officialUsdRate()) * $pct / 100);
}
/**
 * 🧮 عمود «دولار القانون للإضافي» بالرواتب المخزّنة (طلبه 2026-09-03 «صحّح النسبة بكل التقارير والإفادات»):
 * prime_fixe_usd_law = floor(floor(الأساس÷1500) × النسبة٪) — يكتبه المحرّك مع كل حساب، وتقرؤه كل التقارير/القسائم/الإفادات
 * عبر extraWageUsd()/extraWageMoney()/extraWageUsdSql() بدل قسمة الليرة المدوّرة على السعر (844 $ لا 837 $).
 * يتركّب ذاتياً. 0 = لا نسبة → الدولار كالمعتاد (الليرة ÷ سعر الشهر، داون).
 */
/**
 * ⚡ (2026-11-30 «بدّي سرعة البرق») فهرس واحد يغطّي الأسئلة التي كانت تقرأ جدول الرواتب كلّه (64 ألف سطر عريض) بكل فتحة:
 * «موجود بالسنة» (yearEmploymentFilter)، آخر شهر مدفوع لكل مدرسة (صفحة المدارس)، متابعة الضمان، المكرَّرون.
 * قراءة فقط — لا يغيّر أيّ نتيجة. يتركّب ذاتياً مرّة (محلّياً وأونلاين)؛ علامة «تمّ» بملفّ محلّي كي لا يُسأل بكل صفحة.
 */
function ensureMsaCoverIndex20261130(): void {
    static $done = false; if ($done) return; $done = true;
    try {
        $dir = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'msa_cache_' . substr(md5(__DIR__), 0, 10);
        if (!is_dir($dir)) @mkdir($dir, 0700, true);
        $flag = $dir . DIRECTORY_SEPARATOR . 'idx_msa_cover.ok';
        if (PHP_SAPI !== 'cli' && is_file($flag) && filemtime($flag) > time() - 3600) return;
        $db = getDB();
        if ($db->inTransaction()) return;
        if (!$db->query("SHOW INDEX FROM monthly_salaries WHERE Key_name = 'idx_msa_cover'")->fetch())
            $db->exec("ALTER TABLE monthly_salaries ADD INDEX idx_msa_cover (employee_id, school_year, is_calculated, year, month, school_id, net_salary_lbp, cnss_amount_lbp, base_plus_echelon_lbp, total_due_lbp)");
        if (PHP_SAPI !== 'cli') @touch($flag);
    } catch (Throwable $e) { /* لا تكسر الصفحة — الفهرس تسريع فقط */ }
}
function ensurePrimeUsdLawColumn() {
    static $done = false; if ($done) return; $done = true;
    try {
        $db = getDB();
        if (!msaHasCol($db, 'monthly_salaries', 'prime_fixe_usd_law'))
            $db->exec("ALTER TABLE monthly_salaries ADD COLUMN prime_fixe_usd_law INT NOT NULL DEFAULT 0");
        // 🔴 النسخ الاحتياطية/المرايا المصنوعة سابقاً بـ CREATE TABLE ... LIKE monthly_salaries (‏_ms_bk_*…) لا تحمل العمود
        // فتكسر أي شفاء يعمل INSERT ... SELECT * منها/إليها (عدد الأعمدة لا يتطابق) — نضيفه لكلّ جدول بشكل الرواتب (مرّة واحدة)
        if (getSetting('prime_usd_law_bk_synced', '') === '') {
            foreach ($db->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN) as $t) {
                if ($t === 'monthly_salaries') continue;
                try {
                    $cols = $db->query("SHOW COLUMNS FROM `$t`")->fetchAll(PDO::FETCH_COLUMN);
                    if (in_array('prime_fixe_lbp', $cols, true) && in_array('net_salary_usd', $cols, true) && in_array('total_due_usd', $cols, true) && !in_array('prime_fixe_usd_law', $cols, true))
                        $db->exec("ALTER TABLE `$t` ADD COLUMN prime_fixe_usd_law INT NOT NULL DEFAULT 0");
                } catch (Exception $e2) {}
            }
            setSetting('prime_usd_law_bk_synced', date('Y-m-d H:i'));
        }
    } catch (Exception $e) { /* صلاحيات → الصفحات محصّنة بـ ?? */ }
}
/** دولار الأجر الإضافي لصف راتب: دولار القانون (إن وُجد) + دولار الساعات الإضافية القديمة، وإلا الليرة ÷ السعر (داون). */
function extraWageUsd(array $r): float {
    $rate = rowRate($r);
    $law = (int)($r['prime_fixe_usd_law'] ?? 0);
    if ($law > 0) return $law + lbpToUsd((int)($r['extra_lbp'] ?? 0), $rate);
    return lbpToUsd((int)($r['extra_lbp'] ?? 0) + (int)($r['prime_fixe_lbp'] ?? 0), $rate);
}
/** خلية الأجر الإضافي بوضع العملة الموحّد (المصدر الواحد لكل التقارير — بدل money(extraWageLbp) ). */
function extraWageMoney(array $r, array $opts = []): string {
    $lbp = (int)($r['extra_lbp'] ?? 0) + (int)($r['prime_fixe_lbp'] ?? 0);
    $mode = $opts['mode'] ?? displayCurrency(); $withCur = $opts['withCur'] ?? true;
    if ($mode === 'lbp') return formatLBP($lbp, $withCur);
    $usd = extraWageUsd($r);
    if ($mode === 'usd') return formatUSD($usd, $withCur);
    return formatLBP($lbp, $withCur) . '<span class="money-usd">' . formatUSD($usd, true) . '</span>';
}
/** تعبير SQL لدولار الأجر الإضافي (للمجاميع SUM(...)) — نفس قاعدة extraWageUsd. $p = بادئة الجدول ('ms.' أو ''). */
function extraWageUsdSql(string $p = 'ms.'): string {
    return "(CASE WHEN {$p}prime_fixe_usd_law > 0 THEN {$p}prime_fixe_usd_law + FLOOR({$p}extra_lbp/NULLIF({$p}exchange_rate,0)) ELSE FLOOR(({$p}extra_lbp+{$p}prime_fixe_lbp)/NULLIF({$p}exchange_rate,0)) END)";
}
/**
 * شفاء تعبئة العمود للرواتب المخزّنة سابقاً لأصحاب النسبة (كل السنوات) — دفعات 25 أستاذاً، فلاغ heal_prime_usd_law_20260903.
 */
function healPrimeUsdLaw20260903() {
    try {
        if (strpos((string)getSetting('heal_prime_usd_law_20260903', ''), 'done') === 0) return;
        $db = getDB(); ensurePrimeUsdLawColumn();
        $last = (int)getSetting('heal_prime_usd_law_progress', 0);
        $emps = $db->query("SELECT DISTINCT b.employee_id FROM employee_bonuses b WHERE b.bonus_type='prime_fixe' AND b.is_active=1 AND b.value_type='percent' AND b.employee_id > $last ORDER BY b.employee_id LIMIT 25")->fetchAll(PDO::FETCH_COLUMN);
        if (!$emps) { setSetting('heal_prime_usd_law_20260903', 'done@' . date('Y-m-d H:i')); return; }
        $upd = $db->prepare("UPDATE monthly_salaries SET prime_fixe_usd_law = ? WHERE id = ? AND prime_fixe_usd_law <> ?");
        foreach ($emps as $eid) {
            $eid = (int)$eid;
            $rows = $db->query("SELECT id, school_year, month, base_plus_echelon_lbp, prime_fixe_usd_law FROM monthly_salaries WHERE employee_id = $eid")->fetchAll(PDO::FETCH_ASSOC);
            $pm = [];
            foreach ($rows as $r) {
                $sy = (string)$r['school_year'];
                if (!isset($pm[$sy])) $pm[$sy] = employeeExtraPercentByMonth($db, $eid, $sy);
                $law = extraPercentLawUsd((float)($pm[$sy][(int)$r['month']] ?? 0), (float)$r['base_plus_echelon_lbp']);
                $upd->execute([$law, (int)$r['id'], $law]);
            }
            setSetting('heal_prime_usd_law_progress', (string)$eid);
        }
    } catch (Throwable $e) {
        try { setSetting('heal_prime_usd_law_err', mb_substr($e->getMessage(), 0, 200)); } catch (Throwable $e2) {}
    }
}
function employeeExtraPercentForYear($db, $employeeId, $schoolYear) {
    if (!preg_match('/^(\d{4})-(\d{4})$/', (string)$schoolYear, $m)) return '';
    try {
        $st = $db->prepare("SELECT amount, start_month, end_month FROM employee_bonuses
            WHERE employee_id = ? AND bonus_type = 'prime_fixe' AND is_active = 1 AND value_type = 'percent'
              AND (school_year IS NULL OR school_year = ?)");
        $st->execute([(int)$employeeId, $schoolYear]);
        $rows = $st->fetchAll(PDO::FETCH_ASSOC);
    } catch (Exception $e) { return ''; }
    if (!$rows) return '';
    $seen = [];
    foreach ([10, 11, 12, 1, 2, 3, 4, 5, 6, 7, 8, 9] as $month) {
        $pct = 0.0;
        foreach ($rows as $r) {
            $s = $r['start_month']; $e = $r['end_month'];
            if ($s !== null && $e !== null) {
                $s = (int)$s; $e = (int)$e;
                if ($s <= $e) { if ($month < $s || $month > $e) continue; }
                else { if ($month < $s && $month > $e) continue; }
            }
            $pct += (float)$r['amount'];
        }
        if ($pct > 0) {
            $k = rtrim(rtrim(number_format($pct, 2, '.', ''), '0'), '.');
            if (!in_array($k, $seen, true)) $seen[] = $k;
        }
    }
    return implode(' / ', $seen);
}

function bonusPercentLbp($pct, $basePlusEchelonLbp, $marketRate): float {
    $official = officialUsdRate();
    $usd = floor(((float)$basePlusEchelonLbp / $official) * ((float)$pct / 100)); // داون للدولار
    $lbp = usdToLbp($usd, (float)$marketRate);                                    // داون لليرة
    return floor($lbp / 1000000) * 1000000;                                       // داون للمليون
}

/**
 * سعر صرف صف راتب: يفضّل اللقطة المخزّنة `exchange_rate` (الأدقّ لأنها سعر شهر الراتب)،
 * وإلا يجلب سعر شهر/سنة الصف، وإلا السعر الحالي.
 */
/**
 * 🛡️ حارس خطأ العملة (2026-07-30): مبلغٌ بالدولار كبيرٌ جداً يعني أنّ المستخدم كتب
 * مبلغ **الليرة** والعملة تركها دولاراً. حصل فعلاً: علاوة 54,000,000 «دولار» ولّدت
 * راتباً 3,624 مليار ليرة (كان على موظف تجربة محذوف، لكنّها قنبلة لو تكرّرت على موظف حقيقي).
 * يرجّع العملة المصحّحة، ويضبط $warn إن صحّحها.
 * الحدّ: 200,000 دولار شهرياً — أعلى بكثير من أي راتب واقعي، فلا يعترض الاستعمال الطبيعي.
 */
function sanitizeAmountCurrency(float $amount, string $currency, ?string &$warn = null): string {
    $warn = null;
    if ($currency === 'USD' && $amount > 200000) {
        $warn = 'المبلغ ' . number_format($amount) . ' كبير جداً كدولار — فُهم أنه بالليرة اللبنانية وصُحّحت العملة تلقائياً.';
        return 'LBP';
    }
    return $currency;
}

function rowRate(array $row): float {
    if (!empty($row['exchange_rate']) && (float)$row['exchange_rate'] > 0) return (float)$row['exchange_rate'];
    return (float)getExchangeRate($row['month'] ?? null, $row['year'] ?? null);
}

/**
 * 🔵 قيمة بالدولار لعمود دولار مخزَّن (2026-07-30): 1,251 صفّاً قديماً (2023-2025) مخزَّن
 * فيه سعر الصرف = 0 فصارت أعمدة الدولار المخزَّنة (net_salary_usd/total_due_usd) صفراً،
 * فتُطبَع «$0.00» بلائحة الرواتب والقسيمة مع أنّ مبلغ الليرة صحيح.
 * الحل عرضاً (بلا لمس البيانات): إن كان الدولار المخزَّن صفراً نحسبه من الليرة ÷ سعر الشهر.
 *   $usdKey مثل 'net_salary_usd' و $lbpKey مثل 'net_salary_lbp'
 */
function rowUsd(array $row, string $usdKey, string $lbpKey): float {
    // ✍️ (2026-08-25) «بدون الفراطات»: المرآة المخزّنة بسنتاتها تبقى كما هي بالقاعدة،
    // لكن ما يُعرض/يُدفع دولار صحيح بالتدوير لتحت (580.39 ⇒ 580)
    $u = (float)($row[$usdKey] ?? 0);
    if ($u > 0) return floor($u);
    $rate = rowRate($row);
    return $rate > 0 ? floor(((float)($row[$lbpKey] ?? 0)) / $rate) : 0.0;
}

/**
 * عرض مبلغ (مخزّن بالليرة) حسب وضع العملة المختار — الدالة الموحّدة لكل المستندات.
 *   $lbp  : المبلغ بالليرة (مصدر التخزين).
 *   $rate : سعر صرف شهر الراتب (مرّر $row['exchange_rate'] أو rowRate($row)). null → السعر الحالي.
 *   $opts : mode (تجاوز الوضع)، withCur (وحدة العملة، افتراضي true)،
 *           stacked (بوضع both: الدولار بسطر تحت — للجداول؛ false = بينهما شرطة، للنصوص).
 * يرجّع HTML جاهز. (للنصوص/الإكسل استعمل moneyText.)
 */
function money($lbp, $rate = null, array $opts = []): string {
    $mode    = $opts['mode']    ?? displayCurrency();
    $withCur = $opts['withCur'] ?? true;
    $stacked = $opts['stacked'] ?? true;
    if ($rate === null) $rate = getExchangeRate($opts['month'] ?? null, $opts['year'] ?? null);
    $lbpStr = formatLBP($lbp, $withCur);
    if ($mode === 'lbp') return $lbpStr;
    if ($mode === 'usd') return formatUSD(lbpToUsd($lbp, $rate), $withCur);
    // both: ليرة + دولار (الدولار يحمل علامة $ دائماً للوضوح حتى لو الليرة بلا وحدة)
    $usdStr = formatUSD(lbpToUsd($lbp, $rate), true);
    if ($stacked) {
        return $lbpStr . '<span class="money-usd">' . $usdStr . '</span>';
    }
    return $lbpStr . ' <span class="money-usd-inline">(' . $usdStr . ')</span>';
}

/**
 * عرض بند بالعملتين انطلاقاً من مجموعَي الليرة والدولار المتراكمَين مسبقاً (لصفوف المجاميع/الفوتر
 * حيث كل صف قد يكون بسعر صرف مختلف فيُجمع الدولار صفّاً صفّاً). $withCur: وحدة العملة.
 */
function dualFromUsd($lbp, $usd, bool $withCur = true): string {
    $m = displayCurrency();
    if ($m === 'lbp') return formatLBP($lbp, $withCur);
    if ($m === 'usd') return formatUSD($usd, $withCur);
    return formatLBP($lbp, $withCur) . '<span class="money-usd">' . formatUSD($usd, true) . '</span>';
}

// =====================================================
// تركيب «الراتب المركّب»: أي مكوّنات تُضاف للأساس (أساس+درجة) — زرّ خيار موحّد بالترويسة
// =====================================================
/** المكوّنات المختارة لإضافتها للأساس: مجموعة فرعية من ['extra','aide','transport']. */
function salaryComp(): array {
    $c = $_SESSION['salary_comp'] ?? ['extra', 'aide']; // الافتراضي: الأساسي + الإضافي + المكافأة/المساعدة
    $c = array_values(array_intersect((array)$c, ['extra', 'aide', 'transport', 'transport_blank']));
    // 🚌 عمود النقل بثلاث حالات (طلبه 2026-09-17): 'transport' = موجود بالمبلغ · 'transport_blank' = موجود بلا مبلغ · لا شيء = غير موجود.
    //    الحالتان متنافيتان — «بالمبلغ» تغلب.
    if (in_array('transport', $c, true)) $c = array_values(array_diff($c, ['transport_blank']));
    return $c;
}
function salaryCompHas(string $k): bool { return in_array($k, salaryComp(), true); }

/** 🚌 حالة عمود «تعويض النقل» بالتقارير (خيار ثلاثي بشريط «الراتب المركّب يشمل» — طلبه 2026-09-17):
 *  'amount' = العمود موجود وفيه مبلغ التعويض (ويُجمع بالمستحق) · 'blank' = العمود موجود بس بلا مبلغ (خانات فارغة،
 *  ولا يُجمع بالمستحق — الأرقام تركب) · 'none' = العمود غير موجود.
 *  🔴 كل منطق الجمع يبقى على salaryCompHas('transport') (= 'amount' فقط)؛ الرأس/الخانات على transportColShown(). */
function transportColMode(): string {
    if (salaryCompHas('transport')) return 'amount';
    if (salaryCompHas('transport_blank')) return 'blank';
    return 'none';
}
/** هل عمود النقل ظاهر (بالمبلغ أو فارغاً)؟ — للرؤوس وcolspan. */
function transportColShown(): bool { return transportColMode() !== 'none'; }
/** خلية عمود النقل لصف جسم/مجموع: '' إن كان العمود غير موجود، خلية فارغة بوضع «بلا مبلغ»، وإلا الخلية بمحتواها $html.
 *  المصدر الواحد لكل `if (salaryCompHas('transport')): <td>…</td>` بالتقارير. */
function transportTd(string $html, string $attrs = ' class="num"'): string {
    $m = transportColMode();
    if ($m === 'none') return '';
    return '<td' . $attrs . '>' . ($m === 'blank' ? '&nbsp;' : $html) . '</td>';
}

/** 💰 حالة عمود «المستحق / مجموع المدفوعات» (المجموع بعد النقل) — خيار ثلاثي متل عمود النقل (طلبه 2026-09-19 «بدي بعمود
 *  المستحق كمان يكون عندي خيار متل ما عملتلي عمود النقل: حطّ المبلغ أو ما حطّو بس العمود يضلّ موجود أو ما حطّو كلّو — أوعى تخربطلي
 *  بطاقة الراتب»): 'amount' = موجود بالمبلغ (الافتراضي) · 'blank' = موجود بلا مبلغ · 'none' = غير موجود. عرض فقط — لا يمسّ أي حساب. */
function dueColMode(): string {
    $m = (string)($_SESSION['due_col_mode'] ?? 'amount');
    return in_array($m, ['amount', 'blank', 'none'], true) ? $m : 'amount';
}
function dueColShown(): bool { return dueColMode() !== 'none'; }
function dueColsCount(): int { return dueColShown() ? 1 : 0; }
/** خلية عمود المستحق لصف جسم/مجموع: '' إن كان غير موجود، فارغة بوضع «بلا مبلغ»، وإلا $html. المصدر الواحد لكل خلايا المستحق. */
function dueTd(string $html, string $attrs = ' class="num"'): string {
    $m = dueColMode();
    if ($m === 'none') return '';
    // 💰 «العمود طلع ضيق — وسّعه حتى إذا كتبت المبلغ يساع» (2026-09-19): بوضع «بلا مبلغ» الخلية تحفظ عرضاً يكفي لكتابة المبلغ بالقلم
    return '<td' . $attrs . ($m === 'blank' ? ' style="min-width:110px"' : '') . '>' . ($m === 'blank' ? '&nbsp;' : $html) . '</td>';
}

/** 👨‍👩‍👧➕ عمود «الصافي + التعويض العائلي» بجانب عمود التعويض العائلي — خيار ثلاثي متل النقل والمستحق (طلبه 2026-09-20 «فينا نزيد
 *  عامود بجانب التعويض العائلي عنوانو الصافي + تعويض العائلي وكمان يكون عندي خيار أقدر أتحكّم فيه متل عامود النقل وعامود المستحق»):
 *  'amount' = موجود بالمبلغ (الافتراضي) · 'blank' = موجود بلا مبلغ · 'none' = غير موجود. عرض فقط = الصافي + العائلي المخزّنان — لا حساب يتغيّر. */
function netFamColMode(): string {
    $m = (string)($_SESSION['netfam_col_mode'] ?? 'amount');
    return in_array($m, ['amount', 'blank', 'none'], true) ? $m : 'amount';
}
function netFamColShown(): bool { return netFamColMode() !== 'none'; }
function netFamColsCount(): int { return netFamColShown() ? 1 : 0; }
/** الصافي + التعويض العائلي لصفّ راتب مخزّن (المصدر الواحد) */
function netFamLbp(array $r): int { return (int)($r['net_salary_lbp'] ?? 0) + (int)($r['family_allowance_lbp'] ?? 0); }

/** 🎓 أعمدة «قيمة الدرجة» و«الراتب بعد التدرّج» ببطاقة **المتعاقد** — (2026-09-27 «المتعاقد عندو درجة وراتب بعد التدرّج؟» ⇒ لا: الدرجة
 *  والتدرّج من سلسلة الرتب للملاك فقط، والمتعاقد راتبه عقده — «موافق بس بشرط إذا بدي ياها يكون عندي خيار حطّها»):
 *  'hide' = مخفية (الافتراضي) · 'show' = ظاهرة. عرض فقط بالبطاقة السنوية وإكسلها — لا يمسّ أي حساب ولا الملاك ولا الموظف. */
function contractGradeColsMode(): string {
    $m = (string)($_SESSION['contract_grade_mode'] ?? 'hide');
    return $m === 'show' ? 'show' : 'hide';
}
function contractGradeColsShown(): bool { return contractGradeColsMode() === 'show'; }
/** هل تُخفى أعمدة الدرجة/التدرّج لهذا الشخص بالبطاقة؟ الموظف دائماً؛ المتعاقد إلا إذا اختار المستخدم إظهارها؛ الملاك أبداً. */
function slipHidesGradeCols(array $emp): bool {
    $t = (string)($emp['employee_type'] ?? '');
    if ($t === 'employe') return true;
    if ($t === 'enseignant_contractuel') return !contractGradeColsShown();
    return false;
}

/* 🏥👨‍👩‍👧 (2026-09-25 «التعويضات العائلية للموظفين الخاضعين لقانون العمل لازم تنحطّ بتصاريح الضمان الشهرية والفصلية —
 *  وتعويضات الأساتذة الخاضعين لقانون المعلمين بتبيّن بكل التقارير ما عدا تصاريح وتقارير الضمان»):
 *  بكل مستند/تصريح للضمان، «التعويضات العائلية المدفوعة» (التي تُحسم من المتوجّب للصندوق) = تعويضات الموظفين
 *  (employee_type = employe، قانون العمل — مصدرها الضمان) فقط؛ تعويض أستاذ الملاك (من المدرسة) لا يدخل الضمان أبداً.
 *  🔴 المصدر الواحد: أي كشف ضمان جديد يستعمل هاتين الدالتين. باقي التقارير تعرض تعويض الجميع كما هي. */
/** شرط SQL (يبدأ بـ AND) يحصر التعويض العائلي المدفوع بموظفي قانون العمل */
function cnssFamilyPaidTypeSql(string $alias = 'e.'): string { return " AND {$alias}employee_type = 'employe'"; }
/** تعبير SQL لمبلغ التعويض المدفوع الداخل بالضمان لصفّ راتب (0 للأساتذة) */
function cnssFamilyPaidExpr(string $msAlias = 'ms.', string $eAlias = 'e.'): string {
    return "CASE WHEN {$eAlias}employee_type = 'employe' THEN {$msAlias}family_allowance_lbp ELSE 0 END";
}
/** التعويض المدفوع الداخل بالضمان لصفّ (يحتاج employee_type بالصفّ) */
function cnssFamilyPaidLbp(array $r): int {
    return (($r['employee_type'] ?? '') === 'employe') ? (int)($r['family_allowance_lbp'] ?? 0) : 0;
}
/** خلية عمود «الصافي + العائلي» لصف جسم/مجموع: '' إن كان غير موجود، فارغة (بعرض للكتابة) بوضع «بلا مبلغ»، وإلا $html. */
function netFamTd(string $html, string $attrs = ' class="num"'): string {
    $m = netFamColMode();
    if ($m === 'none') return '';
    return '<td' . $attrs . ($m === 'blank' ? ' style="min-width:110px"' : '') . '>' . ($m === 'blank' ? '&nbsp;' : $html) . '</td>';
}

/** عدد أعمدة المكوّنات الظاهرة (إضافي/مكافأة/نقل) — لضبط colspan الجداول ديناميكياً حسب «الراتب يشمل».
 *  عمود النقل يُعدّ إن كان ظاهراً بأي حالة (بالمبلغ أو فارغاً). */
function compColsCount(bool $withTransport = true): int {
    $n = (salaryCompHas('extra') ? 1 : 0) + (salaryCompHas('aide') ? 1 : 0);
    if ($withTransport) $n += transportColShown() ? 1 : 0;
    return $n;
}

/** الراتب المركّب بالليرة = أساس+درجة + المكوّنات المختارة (إضافي/مكافأة-مساعدة).
 *  🔴 قاعدة المستخدم (2026-08-06): تعويض النقل **لا يدخل بالمركّب أبداً** — النقل عمود
 *  مستقل يوضع قبل «الإجمالي المتوجب» فيُجمع فيه (خيار transport بالشريط يتحكّم بعموده فقط). */
// 💵 «p1: أساس الراتب والراتب بعد التدرّج على أساس دولار 1500 — انتبه» (2026-09-14): دولار الأساس/الدرجة/الراتب بعد التدرّج
//    بكل الكشوف والتقارير = ÷ السعر الرسمي القديم (officialUsdRate، 1500) داون — لا بسعر الشهر. الصافي/المحسومات/النقل تبقى بسعر الشهر.
//    المصدر الواحد: lawUsd (PHP) + lawUsdSql (SQL) + moneyLaw (خلية ليرة+دولار) + composedSalaryUsd (المركّب = مجموع دولارات مكوّناته الظاهرة).
// 🏷️ «ليش ما بتخلّي سعر صرف الدولار يبيّن كمان بالعناوين» (2026-09-14): سطر صغير تحت رأس العمود بسعر الدولار المعتمد فيه —
//    'law' = السعر الرسمي (1 $ = 1,500) لأعمدة الأساس/الدرجة/بعد التدرّج/المركّب، 'mkt' = سعر الشهر (1 $ = 89,500) لأعمدة الصافي/المستحق.
//    يظهر فقط حين تُعرض الدولارات (وضع العملة ≠ ليرة فقط). المصدر الواحد لكل الكشوف.
// 🏷️ «اتفقنا بكل عناوين التقارير والإفادات والبرنامج: بس نحطّ الراتب بالدولار لازم يكون بالعنوان سعر الدولار اللي حاسبها» (2026-09-19):
//    سطر واحد تحت عنوان كل مستند فيه دولار = سعر الصرف المعتمد بالحساب (سعر الشهر؛ للمستندات السنوية: سعر كل شهر + آخر سعر)
//    + السعر الرسمي 1,500 لأعمدة الأساس/الدرجة حين تكون موجودة ($law). لا يظهر بوضع «ليرة فقط». المصدر الواحد لكل البرنامج.
/** 💱 (2026-10-17 «عم تحطّ براس كل تقرير سعر الصرف المعتمد — لازم يكون عندي خيار إنّو شيلها كمان، وين ما كان») خيار بالجلسة (switch_rateline.php) */
function rateLineHidden(): bool { return !empty($_SESSION['hide_rate_line']); }
/** ➕ (2026-10-17) خيارا المجاميع بكل التقارير: عمود مجموع السطر / سطر مجموع كل فئة (switch_totals.php + totals.js) */
function totalsRowSum(): bool { return !empty($_SESSION['totals_rowsum']); }
function totalsGroup(): bool { return !isset($_SESSION['totals_group']) || !empty($_SESSION['totals_group']); }
function totalsCols(): bool { return !isset($_SESSION['totals_cols']) || !empty($_SESSION['totals_cols']); }   // 🧮 مجاميع كل الأعمدة (افتراضياً ظاهرة)   // افتراضياً ظاهر (مجاميع الفئات كانت موجودة بالتقارير)
/** 🎁 (2026-10-18 قراره: «شهر التعويض ما بيدخل بتصاريح الضمان والمالية وصندوق التعويضات أبداً؛ بيضلّ بالبطاقة؛ وبتقارير المصاريف بيظهر كمجموع بلا ضرائب مع خيار»)
 *  خيار بالجلسة (switch_m13.php، أو m13=0|1 بالرابط) يسري على تقارير المصاريف السنوية فقط: المجاميع السنوية، كلفة المؤسسة، التقرير العام. الافتراضي: مشمول. */
function m13InReports(): bool { if (isset($_GET['m13'])) return $_GET['m13'] === '1'; return !isset($_SESSION['m13_reports']) || !empty($_SESSION['m13_reports']); }
function rateTitleText($month = null, $year = null, bool $annual = false, ?float $rate = null, bool $law = true): string {
    if (rateLineHidden()) return '';   // 💱 المستخدم اختار إخفاء السطر بكل المستندات (تقارير/إفادات/بطاقات/PDF/إكسل)
    // 🏷️ (2026-09-23 «طلّعت البطاقة السنوية ما ظهر بالعناوين قدّيش قيمة الدولار») السطر يظهر بكل أوضاع العملة — حتى بوضع «ليرة فقط»
    //    (كان يُخفى فيه) لأنه معلومة عن السعر المعتمد لا مبلغاً بالدولار.
    $r = $rate !== null ? (float)$rate : (float)getExchangeRate($month, $year);
    if ($r <= 0) return '';
    $txt = $annual
        ? 'سعر الصرف المعتمد: سعر كل شهر — آخر سعر 1 $ = ' . number_format($r, 0, '.', ',') . ' ل.ل.'
        : 'سعر الصرف المعتمد: 1 $ = ' . number_format($r, 0, '.', ',') . ' ل.ل.';
    if ($law) $txt .= ' · الراتب بعد التدرّج لأصحاب النسبة بالسعر الرسمي 1 $ = ' . number_format(officialUsdRate(), 0, '.', ',') . ' ل.ل.'; // 📄 كما بالبطاقة (2026-09-21)
    return $txt;
}
function rateSubtitle($month = null, $year = null, bool $annual = false, ?float $rate = null, bool $law = true): string {
    $t = rateTitleText($month, $year, $annual, $rate, $law);
    return $t === '' ? '' : '<div class="doc-subtitle rate-subtitle" dir="rtl" style="font-weight:700;color:#1e40af">' . e($t) . '</div>';
}
function rateHead(string $which, $month = null, $year = null): string {
    if (displayCurrency() === 'lbp') return '';
    $rate = $which === 'law' ? officialUsdRate() : (float)getExchangeRate($month, $year);
    if ($rate <= 0) return '';
    return '<br><small class="rate-head" dir="ltr">1 $ = ' . number_format($rate, 0, '.', ',') . '</small>';
}
/* 📊 نِسَب الاشتراكات تحت عناوين الأعمدة — المصدر الواحد (2026-09-27 «دايماً أي عنوان مكتوب وعنده محسومات لازم نكتب تحته قيمة هالمحسومات
 *  بالبطاقة السنوية وبكل التقارير: الضمان على الأجير 3٪، على المدرسة 7٪ مرض وأمومة، نهاية الخدمة 8.5٪، تعويضات عائلية 6٪، صندوق التعويضات 6٪»):
 *  النسبة لا تُكتب رقماً ثابتاً بالكود بل تُقرأ من جدول «النِّسَب حسب التاريخ» (rate_history) بتاريخ شهر التقرير أو آخر شهر بالسنة الدراسية —
 *  نفس المفاتيح التي يحسب بها المحرّك، فالعنوان والحساب لا يفترقان. الضريبة (شطور) ودرجة/نصف راتب (ليست نسبة) بلا نسبة بقراره. */
/** 🔒 (2026-11-26 المصدر الواحد) خريطة السلسلة درجة ⇒ راتب للإصدار الساري بتاريخ (الافتراضي اليوم). */
function scaleSalaryMap($asOfDate = null): array { $m = []; foreach (getDB()->query("SELECT grade, new_salary_2017 FROM salary_scale_2017 WHERE version_id = " . (int)scaleVersionIdAsOf($asOfDate) . " ORDER BY grade") as $r) $m[(int)$r['grade']] = (float)$r['new_salary_2017']; return $m; }
function contribRateDefaults(): array {
    return ['cnss_employee_rate' => 3, 'cnss_employer_rate' => 8, 'end_of_service_rate' => 8.5, 'family_compensation_rate' => 6, 'eoc_employee_rate' => 6, 'eoc_employer_rate' => 6];
}
/** شهر قراءة النِّسَب لسنة دراسية: آخر شهر منها (أيلول y2) أو الشهر الحالي إن كانت جارية (ولا يسبق تشرين الأول y1) */
function syRateMonth(?string $sy): array {
    if (!$sy || !preg_match('/^\d{4}-\d{4}$/', $sy)) return [(int)date('n'), (int)date('Y')];
    [$y1, $y2] = schoolYearToYears($sy);
    $end = $y2 * 12 + 9; $now = (int)date('Y') * 12 + (int)date('n'); $start = $y1 * 12 + 10;
    $k = max($start, min($end, $now));
    return [(($k - 1) % 12) + 1, intdiv($k - 1, 12)];
}
/** نسبة الاشتراك نصّاً («3»، «8.5») بتاريخ الشهر أو السنة الدراسية — '' إن لا مفتاح */
function contribPct(string $key, $month = null, $year = null, ?string $sy = null): string {
    $def = contribRateDefaults();
    if (!isset($def[$key])) return '';
    if ($sy !== null && $sy !== '' && ($month === null || $year === null)) [$month, $year] = syRateMonth($sy);
    $v = (float)getRateAsOf($key, $month ? (int)$month : null, $year ? (int)$year : null, $def[$key]);
    if ($v <= 0) return '';
    $fmt = fn($x) => rtrim(rtrim(number_format($x, 2, '.', ''), '0'), '.');
    if (in_array($key, cnssRegKeys(), true)) { $v2 = (float)getRateAsOfReg($key, 'enseignants', $month ? (int)$month : null, $year ? (int)$year : null, $def[$key]); if ($v2 > 0 && abs($v2 - $v) > 1e-9) return $fmt($v) . ' / ' . $fmt($v2); }   // ⚖️ قانون العمل / قانون المعلمين
    return $fmt($v);
}
/** السطر الثاني تحت عنوان العمود: <br><small class="rate-head">3 %</small> — بالتقارير؛ $tag='span' للبطاقة السنوية (بنفس خطّها) */
function contribHead(string $key, $month = null, $year = null, ?string $sy = null, string $tag = 'small'): string {
    $p = contribPct($key, $month, $year, $sy);
    if ($p === '') return '';
    return $tag === 'span'
        ? '<br><span class="contrib-head" dir="ltr">' . $p . ' %</span>'
        : '<br><small class="rate-head contrib-head" dir="ltr">' . $p . ' %</small>';
}
/** عنوان نصّي (إكسل/PDF حيث الرأس نصّ واحد): «الضمان 3 %» */
function contribLbl(string $label, string $key, $month = null, $year = null, ?string $sy = null): string {
    $p = contribPct($key, $month, $year, $sy);
    return $p === '' ? $label : $label . ' ' . $p . ' %';
}
/* 🏫 نوع المؤسّسة بنصّ الإفادات — «إذا اسمها مدرسة كذا منحطّ مدرسة، وإذا ثانوية كذا منحطّ ثانوية؛ كلمة وحدة، ما منرجع منحطّ مدرسة»
 *  (2026-09-27): الكلمة تُستنتَج من اسم المؤسّسة نفسه (عربي للنصّ العربي، فرنسي للفرنسي/الإنكليزي) وتُطبَّق على المخرجات النهائية
 *  لكل الإفادات (attestationSchoolNounFilter): الاسم كما كُتب بصفحة المدارس (اكتبه «ثانوية السيدة…» فتصير الكلمة ثانوية)، «رئيسة مدرسة» ⇒ «رئيسة ثانوية»،
 *  «المدرسة» ⇒ «الثانوية»، وبالفرنسي «de l'école» ⇒ «du collège»… لا يُمسّ شيء إن كان الاسم يبدأ بـ«مدرسة» أو بلا كلمة معروفة. */
/** «بدي متل ما مكتوب الاسم بنظام المدارس يطلع الاسم بالإفادات والتقارير» (2026-09-27): الاسم كما كُتب بصفحة المدارس — لا تحوير */
function schoolNameArDisplay(string $nameAr): string { return trim($nameAr); }
function schoolNounAr(string $nameAr): string {
    $n = schoolNameArDisplay($nameAr);
    return preg_match('~^(مدرسة|ثانوية|دار|دير|مركز|مستوصف|كلية|معهد|روضة|حضانة|جامعة|شركة|جمعية|مؤسسة)\b~u', $n, $m) ? $m[1] : '';
}
/** الكلمة الفرنسية من الاسم الفرنسي: ['n' => "le collège", 'de' => "du collège", 'a' => "au collège", 'en' => 'college'] — '' إن لا كلمة معروفة */
function schoolNounFr(string $nameFr): array {
    $w = mb_strtolower(preg_replace('~^\s*(\S+).*$~us', '$1', trim($nameFr)), 'UTF-8');
    $w = strtr($w, ['é' => 'e', 'è' => 'e', 'ê' => 'e']);
    $map = [
        'college'  => ['n' => 'le collège',  'de' => 'du collège',       'a' => 'au collège',       'en' => 'college',     'key' => 'collège'],
        'lycee'    => ['n' => 'le lycée',    'de' => 'du lycée',         'a' => 'au lycée',         'en' => 'high school', 'key' => 'lycée'],
        'ecole'    => ['n' => "l'école",     'de' => "de l'école",       'a' => "à l'école",        'en' => 'school',      'key' => 'école'],
        'centre'   => ['n' => 'le centre',   'de' => 'du centre',        'a' => 'au centre',        'en' => 'center',      'key' => 'centre'],
        'couvent'  => ['n' => 'le couvent',  'de' => 'du couvent',       'a' => 'au couvent',       'en' => 'convent',     'key' => 'couvent'],
        'covent'   => ['n' => 'le couvent',  'de' => 'du couvent',       'a' => 'au couvent',       'en' => 'convent',     'key' => 'couvent'],
        'clinique' => ['n' => 'la clinique', 'de' => 'de la clinique',   'a' => 'à la clinique',    'en' => 'clinic',      'key' => 'clinique'],
        'institut' => ['n' => "l'institut",  'de' => "de l'institut",    'a' => "à l'institut",     'en' => 'institute',   'key' => 'institut'],
    ];
    return $map[$w] ?? [];
}
/** يطبَّق على HTML الإفادة النهائي (كل اللغات) — الكلمة تتبع اسم المؤسّسة، وبلا تكرار الكلمة داخل الاسم */
function attestationSchoolNounFilter(string $html, string $nameAr, string $nameFr): string {
    // عربي: الاسم كما كُتب بصفحة المدارس (لا تحوير) — والكلمة العامّة بالنصّ تتبع أوّل كلمة منه
    $nounAr = schoolNounAr($nameAr);
    if ($nounAr !== '' && $nounAr !== 'مدرسة') {
        // «رئيسة مدرسة / إدارة مدرسة / مدير مدرسة / في مدرسة / لدى مدرسة / بأنّ مدرسة» قبل الاسم ⇒ كلمة المؤسّسة
        $html = preg_replace('~مدرسة(\s*:?\s*<strong>)~u', $nounAr . '$1', $html);
        $html = preg_replace('~(رئيسة|إدارة|مدير|مديرة)\s+مدرسة\b~u', '$1 ' . $nounAr, $html);
        $html = str_replace('المدرسة', 'ال' . $nounAr, $html);
    }
    // فرنسي/إنكليزي: الكلمة من الاسم الفرنسي
    $fr = schoolNounFr($nameFr);
    if ($fr && $fr['key'] !== 'école') {
        // الفاصلة العليا قد تكون مستقيمة أو مقوّسة أو مهرَّبة بالـHTML (e() تعطي &#039;)
        $apos = ["'", "\u{2019}", '&#039;', '&apos;', '&#8217;', '&rsquo;'];
        $Nn = mb_convert_case(mb_substr($fr['n'], 0, 1), MB_CASE_UPPER) . mb_substr($fr['n'], 1);
        foreach ($apos as $a) {
            $html = str_replace(["de l{$a}école", "à l{$a}école", "l{$a}école", "L{$a}école", "de l{$a}\u{00E9}cole"], [$fr['de'], $fr['a'], $fr['n'], $Nn, $fr['de']], $html);
        }
        $en = $fr['en']; $En = ucwords($en);
        $html = str_replace(['the school', 'The school', 'School Administration', 'School Director', 'the School'], ['the ' . $en, 'The ' . $en, $En . ' Administration', $En . ' Director', 'the ' . $En], $html);
    }
    // لا تكرار كلمة المؤسّسة داخل الاسم بعد كلمة النصّ: «ثانوية : <strong>ثانوية السيدة» ⇒ «ثانوية : <strong>السيدة»
    $html = preg_replace('~(مدرسة|مؤسسة|دير|مركز|دار|مستوصف|ثانوية|كلية|معهد)(\s*:?\s*)<strong>\1\s+~u', '$1$2<strong>', $html);
    // التكرار يُحذف فقط حين تكون الكلمة نفسها (collège ← Collège، school ← Ecole…) — لا حذف كلمة مختلفة
    foreach ([['coll[èe]ge', 'Coll[èe]ge'], ['lyc[ée]e', 'Lyc[ée]e'], ['centre', 'Centre'], ['couvent', 'Cou?vent'], ['clinique', 'Clinique'], ['institut', 'Institut'],
              ['college', 'Coll[èe]ge'], ['high school', 'Lyc[ée]e'], ['school', '[EeÉé]cole'], ['center', 'Centre'], ['convent', 'Cou?vent'], ['clinic', 'Clinique'], ['institute', 'Institut']] as [$w, $n]) {
        $html = preg_replace('~(' . $w . ')(\s*:?\s*)<strong>(?:' . $n . ')\s+~ui', '$1$2<strong>', $html);
    }
    return $html;
}
function lawUsd($lbp): float { return floor((float)$lbp / officialUsdRate()); }
function lawUsdSql(string $expr): string { return 'FLOOR((' . $expr . ')/' . officialUsdRate() . ')'; }
/* 📄 (2026-09-21 p1 «كل التقارير لازم تكون مطابقة لبطاقة الراتب السنوية»): قاعدة البطاقة لدولار أعمدة الراتب — المصدر الواحد لكل الكشوف:
 *   الأساس والدرجة بالليرة فقط (بلا دولار)، و«الراتب بعد التدرّج» بدولار القانون ÷1500 لأصحاب نسبة الإضافي بالسنة فقط، وإلا بالليرة فقط.
 *   (كانت الكشوف تقسم الأساس ÷1500 للجميع فطلع أساس ايف عيد 36,908,010 = 24,605$ بينما البطاقة تعرضه بالليرة وحدها.) */
function pctLawHolderIds(string $sy): array {
    static $c = [];
    if (isset($c[$sy])) return $c[$sy];
    try {
        $st = getDB()->prepare("SELECT DISTINCT employee_id FROM employee_bonuses WHERE bonus_type = 'prime_fixe' AND is_active = 1 AND value_type = 'percent' AND (school_year IS NULL OR school_year = ?)");
        $st->execute([$sy]); $c[$sy] = array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
    } catch (Throwable $e) { $c[$sy] = []; }
    return $c[$sy];
}
/** شرط SQL «صاحب نسبة بالسنة» (للمجاميع المحسوبة بالاستعلام) */
function pctLawHolderInSql(string $sy, string $col = 'ms.employee_id'): string {
    $ids = pctLawHolderIds($sy);
    return $ids ? "$col IN (" . implode(',', $ids) . ")" : '0=1';
}
function rowSchoolYear(array $row): string {
    if (!empty($row['school_year']) && preg_match('/^\d{4}-\d{4}$/', (string)$row['school_year'])) return (string)$row['school_year'];
    if (!empty($row['year']) && !empty($row['month'])) return schoolYearOfMonth((int)$row['year'], (int)$row['month']);
    $sy = activeSchoolYear();
    return $sy === 'all' ? currentSchoolYear() : $sy;
}
function isPctLawRow(array $row): bool {
    $eid = (int)($row['employee_id'] ?? $row['id'] ?? 0);
    return $eid > 0 && in_array($eid, pctLawHolderIds(rowSchoolYear($row)), true);
}
/** دولار القانون لعمود ('base'|'ech'|'bpe') كما بالبطاقة: bpe لصاحب النسبة فقط، وإلا 0 (= لا يُعرض) */
function lawUsdRow(array $row, string $col, $lbp = null): float {
    if (($col === 'base' || $col === 'bpe') && !isPctLawRow($row) && directUsdBaseForRow($row) !== null) { // 💵 راتب بالدولار (2026-09-28)
        $v = $lbp ?? (float)($col === 'base' ? ($row['base_salary_lbp'] ?? 0) : ($row['base_plus_echelon_lbp'] ?? 0));
        return (float)lbpToUsd($v, rowRate($row));
    }
    if ($col !== 'bpe' || !isPctLawRow($row)) return 0.0;
    return lawUsd($lbp ?? (float)($row['base_plus_echelon_lbp'] ?? 0));
}
/**
 * 💵 (2026-09-28 أحمد السيد: «حطّيت الراتب بالدولار ليش هوي حاطو باللبناني») الراتب المتّفق عليه بالدولار (salary_input_mode=direct_usd
 * والدولار ساري لهذا الشهر usd_base_from_sy) ⇒ خلية الأساس/بعد التدرّج تُظهر الدولار المتّفق عليه مع الليرة (كباقي الأعمدة بسعر الشهر).
 * ليس دولار القانون ÷1500 (ذاك لأصحاب النسبة فقط). يرجع الدولار الأساس للصفّ أو null. المصدر الواحد للبطاقة وكل التقارير.
 */
function directUsdBaseForRow(array $row): ?float {
    static $emps = [];
    $eid = (int)($row['employee_id'] ?? $row['id'] ?? 0);
    if ($eid <= 0) return null;
    static $bulk = false;
    if (!$bulk && !array_key_exists($eid, $emps) && msaLookupOn()) { // 🚀 تحميل جماعي مرّة واحدة بالطلب (GET) بدل سؤال لكل موظف
        $bulk = true;
        try { foreach (getDB()->query("SELECT id, salary_input_mode, base_salary_usd, usd_base_from_sy FROM employees")->fetchAll(PDO::FETCH_ASSOC) as $br) { $bid = (int)$br['id']; unset($br['id']); if (!array_key_exists($bid, $emps)) $emps[$bid] = $br; } } catch (Throwable $e) {}
    }
    if (!array_key_exists($eid, $emps)) {
        try { $emps[$eid] = getDB()->query("SELECT salary_input_mode, base_salary_usd, usd_base_from_sy FROM employees WHERE id = " . $eid)->fetch(PDO::FETCH_ASSOC) ?: null; }
        catch (Throwable $e) { $emps[$eid] = null; }
    }
    $e = $emps[$eid];
    if (!$e || (float)($e['base_salary_usd'] ?? 0) <= 0) return null;
    $m = (int)($row['month'] ?? 0); $y = (int)($row['year'] ?? 0);
    if ($m < 1 || $y < 2000) return ($e['salary_input_mode'] ?? '') === 'direct_usd' ? (float)$e['base_salary_usd'] : null;
    return usdBaseAppliesForMonth($e, $m, $y) ? (float)$e['base_salary_usd'] : null;
}
/** خلية الأساس/الدرجة/بعد التدرّج كما بالبطاقة (الصفّ والعمود يحدّدان إن كان يُعرض دولار القانون) */
function moneyLaw($lbp, array $opts = [], ?array $row = null, string $col = 'base'): string {
    if ($col === 'bpe' && $row && isPctLawRow($row)) return money($lbp, officialUsdRate(), $opts);
    if (($col === 'base' || $col === 'bpe') && $row && directUsdBaseForRow($row) !== null) return money($lbp, rowRate($row), $opts); // 💵 راتب بالدولار: ليرة + دولار الشهر
    return '<span class="law-lbp">' . formatLBP($lbp, false) . '</span>'; // ليرة بلا وحدة كالبطاقة (حتى بوضع الدولار — خلية num-lbp بالبطاقة)
}
/** خلية مجموع بقاعدة البطاقة: دولار فقط إن وُجد (مجموع أصحاب النسبة)، وإلا ليرة فقط */
function dualLaw($lbp, $usd, bool $withCur = false): string {
    return (float)$usd > 0 ? dualFromUsd($lbp, $usd, $withCur) : '<span class="law-lbp">' . formatLBP($lbp, false) . '</span>';
}
/** دولار «الراتب المركّب» = بسعر الشهر (🔴 تصحيحه 2026-09-14: «1500 بس على أساس الراتب والراتب بعد التدرّج — من بعد الإضافي وكل شي
 *  بسعر صرف اليوم 89,500») — المركّب والأجر الإجمالي والصافي والمحسومات كلها بسعر الشهر؛ دولار القانون للأساس/الدرجة/بعد التدرّج فقط. */
function composedSalaryUsd(array $row): float { return lbpToUsd(composedSalaryLbp($row), rowRate($row)); }

function composedSalaryLbp(array $row): int {
    $s = (int)($row['base_plus_echelon_lbp'] ?? 0);
    if (salaryCompHas('extra'))     $s += (int)($row['extra_lbp'] ?? 0) + (int)($row['prime_fixe_lbp'] ?? 0);
    if (salaryCompHas('aide'))      $s += (int)($row['aide_complementaire_lbp'] ?? 0);
    return $s;
}

/**
 * شريط خانات اختيار ظاهر (متل شريط الإفادة) — يُعرَض فوق التقارير والملفات ليتحكّم المستخدم
 * بمكوّنات «الراتب المركّب» مباشرةً (يتغيّر فوراً عند الكبس). لا يظهر بالطباعة/التصدير.
 */
/**
 * ☑️ (2026-09-28 p1 «ما بدي أسانسور — بدي ياهن يبيّنوا حدّ بعض، رتّبهن منيح»): خيارات أعمدة الراتب (النقل/المستحق/الصافي+العائلي/
 * أعمدة الدرجة للمتعاقد) كانت قوائم منسدلة ⇒ صارت خانات ظاهرة حدّ بعض (radio بشكل تشاك مارك مربّع) — المصدر الواحد لشريط
 * «الراتب المركّب يشمل» ولقائمة «الراتب يشمل» بالهيدر. $submitOnChange: الشريط يرسل فوراً، والقائمة تنتظر «تطبيق».
 */
function salaryCompModeOptions(string $lang): array {
    $tri = [
        'none'   => $lang==='ar' ? 'غير موجود' : 'Absente',
        'blank'  => $lang==='ar' ? 'موجود بلا مبلغ' : 'Présente sans montant',
        'amount' => $lang==='ar' ? 'موجود مع المبلغ' : 'Présente avec montant',
    ];
    return [
        'transport_mode'      => ['none' => $tri['none'], 'blank' => $tri['blank'], 'amount' => ($lang==='ar' ? 'موجود مع المبلغ (يُجمع بالمستحق)' : 'Présente avec montant (dans le dû)')],
        'due_mode'            => $tri,
        'netfam_mode'         => $tri,
        'contract_grade_mode' => ['hide' => ($lang==='ar' ? 'مخفية (المتعاقد بلا درجة)' : 'Masquées (pas d’échelon)'), 'show' => ($lang==='ar' ? 'ظاهرة' : 'Affichées')],
    ];
}
function salaryCompModeTiles(string $name, string $current, bool $submitOnChange): string {
    $lang = $_SESSION['lang'] ?? 'fr';
    $opts = salaryCompModeOptions($lang)[$name] ?? [];
    $h = '<div class="school-checks att-lang-checks scb-tiles" data-scb="' . e($name) . '">';
    foreach ($opts as $v => $lbl) {
        $h .= '<label class="chk"><input type="radio" name="' . e($name) . '" value="' . e($v) . '"' . ($current === $v ? ' checked' : '')
            . ($submitOnChange ? ' onchange="this.form.submit()"' : '') . ' autocomplete="off"> <span>' . e($lbl) . '</span></label>';
    }
    return $h . '</div>';
}

function salaryCompToolbar(): string {
    $sel  = salaryComp();
    $lang = $_SESSION['lang'] ?? 'fr';
    ob_start(); ?>
    <?php /* ☑️📐 (2026-09-27 «رتّب كل البرنامج»): صفوف مرتّبة (.att-opts) — كل خيار بسطره: تسمية ثابتة ثم خاناته؛ نفس الخانات والسلوك (يرسل فور التغيير) */ ?>
    <form method="get" action="<?= BASE_URL ?>switch_salarycomp.php" class="salcomp-bar att-opts no-print no-export">
        <div class="att-row wide"><strong class="att-k scb-label"><i class="fas fa-layer-group"></i> <?= $lang==='ar' ? 'الراتب المركّب يشمل:' : 'Le salaire composé inclut :' ?></strong>
        <label class="scb-opt"><input type="checkbox" name="comp[]" value="extra" <?= in_array('extra',$sel,true)?'checked':'' ?> onchange="this.form.submit()"> + <?= $lang==='ar'?'الأجر الإضافي':'Supplément' ?></label>
        <label class="scb-opt"><input type="checkbox" name="comp[]" value="aide" <?= in_array('aide',$sel,true)?'checked':'' ?> onchange="this.form.submit()"> + <?= $lang==='ar'?'المكافأة والمساعدة':'Prime & aide' ?></label>
        <span class="scb-hint att-hint"><?= $lang==='ar'?'(الأساس + الدرجة دائماً — النقل لا يدخل بالمركّب)':'(Base + échelon toujours — transport hors salaire composé)' ?></span>
        </div>
        <?php $tm = transportColMode(); ?>
        <div class="att-row"><strong class="att-k"><i class="fas fa-bus"></i> <?= $lang==='ar'?'عمود تعويض النقل:':'Colonne transport :' ?></strong>
            <?= salaryCompModeTiles('transport_mode', $tm, true) ?>
        </div>
        <?php $dm = dueColMode(); // 💰 عمود المستحق بثلاث حالات (2026-09-19) ?>
        <div class="att-row"><strong class="att-k"><i class="fas fa-sack-dollar"></i> <?= $lang==='ar'?'عمود المستحق (المجموع):':'Colonne total dû :' ?></strong>
            <?= salaryCompModeTiles('due_mode', $dm, true) ?>
        </div>
        <?php $nfm = netFamColMode(); // 👨‍👩‍👧➕ عمود «الصافي + التعويض العائلي» بثلاث حالات (2026-09-20) ?>
        <div class="att-row"><strong class="att-k"><i class="fas fa-people-roof"></i> <?= $lang==='ar'?'عمود الصافي + التعويض العائلي:':'Colonne net + alloc. fam. :' ?></strong>
            <?= salaryCompModeTiles('netfam_mode', $nfm, true) ?>
        </div>
        <?php $cgm = contractGradeColsMode(); // 🎓 أعمدة الدرجة/التدرّج للمتعاقد (2026-09-27) — نفس الخيار الموجود بقائمة الهيدر ?>
        <div class="att-row"><strong class="att-k"><i class="fas fa-graduation-cap"></i> <?= $lang==='ar'?'أعمدة الدرجة والتدرّج للمتعاقد:':'Colonnes échelon (contractuel) :' ?></strong>
            <?= salaryCompModeTiles('contract_grade_mode', $cgm, true) ?>
        </div>
    </form>
    <?php return ob_get_clean();
}

/** تسمية مختصرة لِما يشمله الراتب المركّب (للعناوين) — النقل ليس منه (عموده مستقل). */
function salaryCompLabel(): string {
    $names = ['extra' => 'الإضافي', 'aide' => 'المكافأة'];
    $sel = array_values(array_intersect(salaryComp(), ['extra', 'aide']));
    if (!$sel) return 'الأساسي فقط';
    return 'الأساسي + ' . implode(' + ', array_map(fn($k) => $names[$k], $sel));
}

/**
 * نسخة نصّية بحتة (بلا HTML) لعرض المبلغ حسب الوضع — للإفادات النصّية وتصدير Excel/Word.
 */
function moneyText($lbp, $rate = null, array $opts = []): string {
    $mode    = $opts['mode']    ?? displayCurrency();
    $withCur = $opts['withCur'] ?? true;
    if ($rate === null) $rate = getExchangeRate($opts['month'] ?? null, $opts['year'] ?? null);
    $lbpStr = formatLBP($lbp, $withCur);
    if ($mode === 'lbp') return $lbpStr;
    $usdStr = formatUSD(lbpToUsd($lbp, $rate), $withCur);
    if ($mode === 'usd') return $usdStr;
    return $lbpStr . ' (' . $usdStr . ')';
}

function formatDate($date, $format = 'd/m/Y') {
    if (!$date || $date === '0000-00-00') return '—';
    $ts = is_numeric($date) ? $date : strtotime($date);
    return $ts ? date($format, $ts) : '—';
}

function formatMonthYear($month, $year, $lang = 'fr') {
    $months_fr = [1=>'Janv.', 'Févr.', 'Mars', 'Avril', 'Mai', 'Juin', 'Juil.', 'Août', 'Sept.', 'Oct.', 'Nov.', 'Déc.'];
    $months_ar = [1=>'كانون الثاني', 'شباط', 'آذار', 'نيسان', 'أيار', 'حزيران', 'تموز', 'آب', 'أيلول', 'تشرين 1', 'تشرين 2', 'كانون الأول'];
    $months = $lang === 'ar' ? $months_ar : $months_fr;
    return ($months[$month] ?? '') . ' ' . $year;
}

function monthName($month, $lang = 'fr', $short = false) {
    $fr_long = [1=>'Janvier','Février','Mars','Avril','Mai','Juin','Juillet','Août','Septembre','Octobre','Novembre','Décembre'];
    $fr_short = [1=>'Janv.','Févr.','Mars','Avril','Mai','Juin','Juil.','Août','Sept.','Oct.','Nov.','Déc.'];
    $ar = [1=>'كانون الثاني','شباط','آذار','نيسان','أيار','حزيران','تموز','آب','أيلول','تشرين الأول','تشرين الثاني','كانون الأول'];
    if ($lang === 'ar') return $ar[$month] ?? '';
    return $short ? ($fr_short[$month] ?? '') : ($fr_long[$month] ?? '');
}

// =====================================================
// Labels
// =====================================================
function employeeTypeLabel($type, $lang = 'fr') {
    $labels = [
        'enseignant_titulaire' => ['fr' => 'Enseignant titulaire', 'ar' => 'أستاذ في الملاك'],
        'enseignant_contractuel' => ['fr' => 'Enseignant contractuel', 'ar' => 'أستاذ متعاقد'],
        'employe' => ['fr' => 'Employé administratif', 'ar' => 'موظف إداري']
    ];
    return $labels[$type][$lang] ?? $type;
}

/**
 * وظائف الموظف الإداري (employee_type = 'employe') الذي يخضع لقانون العمل.
 * كود ثابت ⇐ عنوان ثنائي اللغة. الموظف الإداري ليس أستاذاً: لا صفوف ولا مواد ولا مراحل،
 * بل يُحدَّد نوع وظيفته (سكرتير/محاسبة/تنظيفات/سائق/...). القيمة المخزّنة إمّا كود من هنا أو نص حر.
 */
function jobTitleOptions() {
    return [
        'directeur'          => ['fr' => 'Directeur',           'ar' => 'مدير'],
        'directrice'         => ['fr' => 'Directrice',          'ar' => 'مديرة'],
        'responsable'        => ['fr' => 'Responsable',         'ar' => 'مسؤول / مسؤولة'],
        'secretaire'         => ['fr' => 'Secrétaire',          'ar' => 'سكرتير / سكرتيرة'],
        'comptable'          => ['fr' => 'Comptable',           'ar' => 'محاسب / محاسبة'],
        'surveillant'        => ['fr' => 'Surveillant',         'ar' => 'مراقب / ناظر'],
        'assistante_sociale' => ['fr' => 'Assistante sociale',  'ar' => 'مساعِدة اجتماعية'],
        'infirmiere'         => ['fr' => 'Infirmière',          'ar' => 'ممرّضة'],
        'chauffeur'          => ['fr' => 'Chauffeur',           'ar' => 'سائق'],
        'nettoyage'          => ['fr' => "Agent d'entretien",   'ar' => 'عامل / عاملة تنظيفات'],
        'maintenance'        => ['fr' => 'Maintenance',         'ar' => 'صيانة'],
        'concierge'          => ['fr' => 'Concierge / Gardien', 'ar' => 'ناطور'],
        'cuisine'            => ['fr' => 'Cuisine',             'ar' => 'مطبخ'],
        'bibliothecaire'     => ['fr' => 'Bibliothécaire',      'ar' => 'أمين مكتبة'],
    ];
}

/**
 * عنوان الوظيفة للعرض. إن كانت القيمة كوداً معروفاً تُترجَم ثنائياً، وإلا تُعرَض كما هي (نص حر).
 */
function jobTitleLabel($value, $lang = 'fr') {
    $value = trim((string)$value);
    if ($value === '') return '';
    $opts = jobTitleOptions();
    if (isset($opts[$value])) return $opts[$value][$lang] ?? $opts[$value]['fr'];
    return $value; // نص حر أدخله المستخدم
}

/**
 * عرض درجة الموظف بشكل «حسب الأصول»: الأستاذ يظهر رقم درجته (بلا الصفر العشري الزائد،
 * والنص .5 يبقى ظاهراً)، أمّا الموظف الإداري (employe) فيظهر «—» لأنه يخضع لقانون العمل
 * بلا سلسلة رتب ولا درجة. مرّر صفّ الموظف كاملاً، أو النوع مع الدرجة صراحةً.
 */
function gradeDisplay($empOrType, $grade = null) {
    if (is_array($empOrType)) {
        $type = $empOrType['employee_type'] ?? '';
        if ($grade === null) {
            $grade = $empOrType['current_grade'] ?? ($empOrType['grade_at_month'] ?? null);
        }
    } else {
        $type = (string)$empOrType;
    }
    if ($type === 'employe') return '—'; // موظف إداري: لا درجة (قانون العمل)
    return nfc((float)$grade, 1, true);   // 🔢 (2026-11-09) بلا نقطة: 38,5
}

/**
 * عنوان فئة الموظف لعناوين أقسام الكشوف (2026-06-16): الملاك / المتعاقدين / الموظفين.
 * يُستعمل لتقسيم كل التقارير: أساتذة الملاك معاً ثم المتعاقدون ثم الموظفون (كل فئة أبجدياً).
 */
function empCategoryTitle($type) {
    return ['enseignant_titulaire'=>'الملاك','enseignant_contractuel'=>'المتعاقدين','employe'=>'الموظفين'][$type] ?? $type;
}

/* ☑️ (2026-09-25 «بدي بس حط تشاك مارك لأي فئة من الموظفين تبيّن أسماء هيدي الفئة بس، وإذا مش حاطط تشاك مارك ما يبيّنوا»):
 *  منتقي الفئة الموحّد بكل التقارير والنماذج الرسمية والتصدير = ثلاث خانات تشييك (الملاك / المتعاقدين / الموظفين)
 *  بدل القائمة المنسدلة. المشيّكة فقط تبيّن؛ ولا واحدة مشيّكة ⇒ لا أحد (AND 1=0 + «بلا فئة مشيّكة» بالعنوان).
 *  أوّل فتحة بلا أي اختيار = الثلاث مشيّكة (كل الفئات) كي تبقى كل الروابط والتصدير كما هي.
 *  الرابط: emp_type[]=… + emp_type_set=1 (علامة أنّ الفورم أُرسل)؛ القيمة المفردة القديمة emp_type=x ما زالت مفهومة.
 *  🔴 المصدر الواحد: أي صفحة فيها فلتر فئة تستعمل هذه الدوال (empTypeSelection/empTypeSqlFrom/empTypeTitleFrom/empTypeQueryFrom/empTypeCheckboxes). */
function empTypesAll(): array { return ['enseignant_titulaire', 'enseignant_contractuel', 'employe']; }
/** حالة المنتقي من الرابط: ['sel'=>الفئات المشيّكة بترتيبها الثابت, 'all'=>الثلاث, 'none'=>أُرسل بلا ولا واحدة] */
function empTypeSelection(?array $src = null, string $param = 'emp_type'): array {
    $src = $src ?? $_GET;
    $raw = $src[$param] ?? null;
    $list = is_array($raw) ? $raw : (($raw !== null && $raw !== '') ? [$raw] : []);
    $sel = array_values(array_intersect(empTypesAll(), array_map('strval', $list)));
    $set = !empty($src[$param . '_set']) || $sel;
    if (!$set) $sel = empTypesAll(); // أوّل فتحة = الكل
    return ['sel' => $sel, 'all' => count($sel) === count(empTypesAll()), 'none' => (bool)$set && !$sel];
}
/** شرط SQL (يبدأ بـ AND) — $alias مثل 'e.' أو '' */
function empTypeSqlFrom(PDO $db, array $st, string $alias = 'e.'): string {
    if ($st['none']) return ' AND 1=0';
    if ($st['all']) return '';
    return ' AND ' . empTypeAtSql($alias) . ' IN (' . implode(',', array_map(fn($t) => $db->quote($t), $st['sel'])) . ')';   // 🔁 بصفة سنة الصفحة إن أعلنتها
}
/** نصّ الفئات المشيّكة للعنوان المطبوع (فارغ = الكل) */
function empTypeTitleFrom(array $st): string {
    if ($st['none']) return 'بلا فئة مشيّكة';
    if ($st['all']) return '';
    return implode(' + ', array_map('empCategoryTitle', $st['sel']));
}
/** لاحقة الرابط (تبدأ بـ&) لنقل الاختيار للتصدير والروابط الفرعية */
function empTypeQueryFrom(array $st, string $param = 'emp_type'): string {
    if ($st['all'] && !$st['none']) return '';
    $q = '&' . $param . '_set=1';
    foreach ($st['sel'] as $t) $q .= '&' . $param . '[]=' . urlencode($t);
    return $q;
}
/** حقول مخفيّة تنقل الاختيار داخل فورم آخر بالصفحة نفسها */
function empTypeHiddenFrom(array $st, string $param = 'emp_type'): string {
    if ($st['all'] && !$st['none']) return '';
    $h = '<input type="hidden" name="' . $param . '_set" value="1">';
    foreach ($st['sel'] as $t) $h .= '<input type="hidden" name="' . $param . '[]" value="' . e($t) . '">';
    return $h;
}
/** المنتقي نفسه (form-group) — خانات تشييك؛ $submitOnChange = إرسال الفورم فور التشييك */
function empTypeCheckboxes(array $st, bool $submitOnChange = false, string $param = 'emp_type'): string {
    $lbl = ['enseignant_titulaire' => 'Titulaires / الملاك', 'enseignant_contractuel' => 'Contractuels / المتعاقدين', 'employe' => 'Employés / الموظفين'];
    $oc = $submitOnChange ? ' onchange="(window.msaSubmitSoon||function(f){f.submit()})(this.form)"' : ''; // ⏳ إرسال مؤجَّل يجمع الكبسات (msaSubmitSoon، app.js)
    $h = '<div class="form-group mb-0 emp-type-picker"><label class="form-label"><i class="fas fa-users"></i> Catégorie / <bdi>الفئة</bdi> <small class="text-muted"><bdi>(المشيّكة فقط تبيّن)</bdi></small></label>'
       . '<input type="hidden" name="' . $param . '_set" value="1"><div class="school-checks emp-type-checks">'
       . '<span hidden data-msa-sync-name="' . $param . '[]" data-msa-sync-values="' . e(implode(',', $st['sel'])) . '"></span>'; // 🔁 القيم التي حُسبت عليها الصفحة (msaSyncForms)
    foreach ($lbl as $k => $l) {
        $h .= '<label class="chk"><input type="checkbox" autocomplete="off" name="' . $param . '[]" value="' . $k . '"' . (in_array($k, $st['sel'], true) ? ' checked' : '') . $oc . '> ' . $l . '</label>';
    }
    return $h . '</div></div>';
}

/**
 * يُصدِر صفّ عنوان فئة (الملاك/المتعاقدين/الموظفين) عند تغيّر الفئة داخل حلقة عرض
 * موظفين مرتّبة حسب الفئة. مرّر $curCat بالمرجع (ابدأها = null)، و$colspan = عدد أعمدة الجدول.
 */
function categoryHeaderRow(&$curCat, $type, $colspan) {
    if ($type === $curCat) return '';
    $curCat = $type;
    return '<tr class="cat-row"><td colspan="' . (int)$colspan . '" style="text-align:right;font-weight:700;background:#dbeafe;font-size:1.05em">'
         . e(empCategoryTitle($type)) . '</td></tr>';
}

function socialStatusLabel($status, $lang = 'fr') {
    $labels = [
        'celibataire' => ['fr' => 'Célibataire', 'ar' => 'أعزب'],
        'marie_sans_enfants' => ['fr' => 'Marié sans enfants', 'ar' => 'متزوج بدون أولاد'],
        'marie_1_enfant' => ['fr' => 'Marié 1 enfant', 'ar' => 'متزوج وله ولد'],
        'marie_2_enfants' => ['fr' => 'Marié 2 enfants', 'ar' => 'متزوج وله ولدين'],
        'marie_3_enfants' => ['fr' => 'Marié 3 enfants', 'ar' => 'متزوج وله 3 أولاد'],
        'marie_4_enfants' => ['fr' => 'Marié 4 enfants', 'ar' => 'متزوج وله 4 أولاد'],
        'marie_5_enfants' => ['fr' => 'Marié 5 enfants', 'ar' => 'متزوج وله 5 أولاد'],
        'veuf_sans_enfants' => ['fr' => 'Veuf(ve) sans enfants', 'ar' => 'أرمل بلا أولاد'],
        'veuf_1_enfant' => ['fr' => 'Veuf(ve) 1 enfant', 'ar' => 'أرمل وله ولد'],
        'veuf_2_enfants' => ['fr' => 'Veuf(ve) 2 enfants', 'ar' => 'أرمل وله ولدان'],
        'veuf_3_enfants' => ['fr' => 'Veuf(ve) 3 enfants', 'ar' => 'أرمل وله 3 أولاد']
    ];
    return $labels[$status][$lang] ?? $status;
}

/** 🔒 (2026-11-26 المصدر الواحد) قوانين الدرجات الاستثنائية الفعّالة (بترتيب التاريخ إن طُلب) — كل قراءة للجدول خارج صفحة إدخاله تمرّ من هنا. */
function exceptionalLaws(bool $byDate = true): array { return getDB()->query("SELECT * FROM exceptional_grades_laws WHERE is_active = 1" . ($byDate ? " ORDER BY law_date" : ""))->fetchAll(); }
/** قانون استثنائي واحد برقمه (الفعّال فقط افتراضياً) أو false */
function exceptionalLaw($lawNumber, bool $activeOnly = true) { $st = getDB()->prepare("SELECT * FROM exceptional_grades_laws WHERE law_number = ?" . ($activeOnly ? " AND is_active = 1" : "")); $st->execute([$lawNumber]); return $st->fetch(); }
/** 🔒 صفّ السلسلة لدرجة (الدرجة الكاملة) بالإصدار الساري بتاريخ، أو false */
function scaleRow($grade, $asOfDate = null) { $st = getDB()->prepare("SELECT * FROM salary_scale_2017 WHERE version_id = ? AND grade = ?"); $st->execute([scaleVersionIdAsOf($asOfDate), (int)floor((float)$grade)]); return $st->fetch(); }
/** 🔒 (2026-11-26 المصدر الواحد) جدول الشهادات (درجة البداية القانونية، الدرجة الفورية، الأسماء): كل قراءة تمرّ من هنا. قراءة طازجة (لا ذاكرة) كي يظهر تعديل الجدول فوراً. */
function diplomaRows(bool $byGrade = false): array { return getDB()->query("SELECT * FROM diploma_starting_grades" . ($byGrade ? " ORDER BY starting_grade" : ""))->fetchAll(PDO::FETCH_ASSOC); }
/** صفّ شهادة واحدة أو null */
function diplomaRow($code): ?array { $st = getDB()->prepare("SELECT * FROM diploma_starting_grades WHERE diploma_code = ?"); $st->execute([(string)$code]); $r = $st->fetch(PDO::FETCH_ASSOC); return $r ?: null; }
/** درجة البداية القانونية للشهادة، أو false إن لم توجد (كما fetchColumn) */
function diplomaStartGrade($code) { $r = diplomaRow($code); return $r ? $r['starting_grade'] : false; }
function diplomaLabel($code, $lang = 'fr') {
    static $diplomas = null;
    if ($diplomas === null) {
        $stmt = getDB()->query("SELECT diploma_code, diploma_name_ar, diploma_name_fr FROM diploma_starting_grades");
        $diplomas = [];
        while ($row = $stmt->fetch()) {
            $diplomas[$row['diploma_code']] = $row;
        }
    }
    if (!isset($diplomas[$code])) return $code;
    return $lang === 'ar' ? $diplomas[$code]['diploma_name_ar'] : $diplomas[$code]['diploma_name_fr'];
}

/**
 * رقم الضمان مع سنة الولادة تلقائياً (سنة الولادة على الشمال): «1967-788049».
 * تُستعمل في كل مستندات المدرسة (الكشوف/الإفادات/التقارير) لتوحيد العرض.
 * النماذج الرسمية الحكومية تبقى تعرض الرقم الأصلي وحده.
 */
/* 🛡️ (2026-10-27 «كيف بعرف إذا عنده رقم ضمان أو ما عنده») رقم ضمان حقيقي = 4 أرقام فأكثر —
 * الملفات القديمة فيها «0» (152 ملفاً) و«1» وفراغات كأنها أرقام؛ كل مكان يقرّر «عنده رقم» يمرّ من هنا (التقرير، النواقص، تحويل نموذج الضمان). */
function hasNssfNumber($nssf): bool {
    return strlen(preg_replace('/\D/', '', (string)$nssf)) >= 4;
}
function cnssWithBirthYear($nssf, $birthDate, $fallback = '—') {
    $nssf = trim((string)$nssf);
    $by = $birthDate ? date('Y', strtotime($birthDate)) : '';
    if ($nssf === '' && $by === '') return $fallback;
    if ($nssf === '') return $by;
    return $by !== '' ? $by . '-' . $nssf : $nssf;
}

function employeeStatusLabel($status, $lang = 'fr') {
    $labels = [
        'actif' => ['fr' => 'Actif', 'ar' => 'نشط', 'badge' => 'success'],
        'suspendu' => ['fr' => 'Suspendu', 'ar' => 'متوقف', 'badge' => 'warning'],
        'retraite' => ['fr' => 'Retraité', 'ar' => 'متقاعد', 'badge' => 'secondary'],
        'demissionne' => ['fr' => 'Démissionné', 'ar' => 'مستقيل', 'badge' => 'danger']
    ];
    if (!isset($labels[$status])) return ['label' => $status, 'badge' => 'secondary'];
    return ['label' => $labels[$status][$lang], 'badge' => $labels[$status]['badge']];
}

// =====================================================
// Exchange Rate
// =====================================================
function getExchangeRate($month = null, $year = null) {
    if ($month === null) $month = (int)date('n');
    if ($year === null) $year = (int)date('Y');
    $xrOn = msaLookupOn(); $xrK = 'xr|' . (int)$year . '|' . (int)$month; $xrM = &msaLookupMemo();
    if ($xrOn && isset($xrM[$xrK])) return $xrM[$xrK]; // 🚀 ذاكرة الطلب (كان يُسأل آلاف المرّات بالصفحة)
    
    $stmt = getDB()->prepare("SELECT rate FROM exchange_rates WHERE year = ? AND month = ?");
    $stmt->execute([$year, $month]);
    $rate = $stmt->fetchColumn();
    
    if (!$rate) {
        $stmt = getDB()->prepare("SELECT rate FROM exchange_rates ORDER BY year DESC, month DESC LIMIT 1");
        $stmt->execute();
        $rate = $stmt->fetchColumn();
    }
    
    $rate = $rate ? (float)$rate : (float)getSetting('current_exchange_rate', 89500);
    if ($xrOn) $xrM[$xrK] = $rate;
    return $rate;
}

// =====================================================
// CNSS Brackets — حدود الأجر الخاضع للضمان لكل فرع
// =====================================================
/** كل فروع الضمان مع تسمياتها (عربي/فرنسي). */
function cnssBranches() {
    return [
        'maladie_maternite'      => ['ar' => 'ضمان المرض والأمومة', 'fr' => 'Maladie & Maternité'],
        'allocations_familiales' => ['ar' => 'التعويضات العائلية',   'fr' => 'Allocations familiales'],
        'fin_de_service'         => ['ar' => 'تعويض نهاية الخدمة',   'fr' => 'Indemnité fin de service'],
        'eoc'                    => ['ar' => 'صندوق التعاضد (EOC)',  'fr' => 'Caisse EOC'],
    ];
}

function cnssBranchLabel($branch, $lang = 'fr') {
    $b = cnssBranches();
    return $b[$branch][$lang] ?? $branch;
}

/**
 * يعيد صف الحدود (min/max) الساري لفرع معيّن بتاريخ شهر/سنة، أو null إن لا يوجد.
 * يختار أحدث صف effective_from ≤ التاريخ وضمن نطاق effective_to (أو مفتوح).
 */
/** 🚀 ذاكرة الطلب (GET فقط — msaLookupOn): حدود الضمان المؤرّخة */
function getCnssBracket($branch, $month = null, $year = null, string $reg = '') {
    $reg = cnssRegNorm($reg);   // ⚖️ 15/12/2026: بلا قانون = قانون العمل (كل القراءات القديمة كما هي)
    // ⏪ معاينة المفعول الرجعي لقانون سقف (lawRetroForceCalc): سقف مفروض مؤقّتاً — لا يُحفَظ ولا يدخل الذاكرة المؤقّتة
    if (isset($GLOBALS['msa_cnss_bracket_force'][$branch]) && (empty($GLOBALS['msa_cnss_bracket_force'][$branch]['regime']) || $GLOBALS['msa_cnss_bracket_force'][$branch]['regime'] === $reg)) return $GLOBALS['msa_cnss_bracket_force'][$branch];
    if (!msaLookupOn()) return getCnssBracket__raw($branch, $month, $year, $reg);
    $m = &msaLookupMemo(); $k = 'cb|' . $branch . '|' . ($month === null ? date('n') : (int)$month) . '|' . ($year === null ? date('Y') : (int)$year) . '|' . $reg;
    if (!array_key_exists($k, $m)) $m[$k] = getCnssBracket__raw($branch, $month, $year, $reg);
    return $m[$k];
}
function getCnssBracket__raw($branch, $month = null, $year = null) {
    $reg = cnssRegNorm((string)(func_num_args() > 3 ? func_get_arg(3) : ''));
    if ($month === null) $month = (int)date('n');
    if ($year === null)  $year  = (int)date('Y');
    $asOf = sprintf('%04d-%02d-01', $year, $month);
    if (cnssRegReady()) {
        // ⚖️ سطر مشترك (regime NULL) أو سطر هذا القانون: الأحدث تاريخاً يسري، وبنفس التاريخ سطر القانون يغلب. بلا سطور خاصّة = الاستعلام القديم بالحرف.
        $stmt = getDB()->prepare(
            "SELECT * FROM cnss_brackets
             WHERE branch = ? AND effective_from <= ?
               AND (effective_to IS NULL OR effective_to >= ?) AND (regime IS NULL OR regime = ?)
             ORDER BY effective_from DESC, (regime IS NOT NULL) DESC, id DESC LIMIT 1"
        );
        $stmt->execute([$branch, $asOf, $asOf, $reg]);
        $row = $stmt->fetch();
        return $row ?: null;
    }
    $stmt = getDB()->prepare(
        "SELECT * FROM cnss_brackets
         WHERE branch = ? AND effective_from <= ?
           AND (effective_to IS NULL OR effective_to >= ?)
         ORDER BY effective_from DESC, id DESC LIMIT 1"
    );
    $stmt->execute([$branch, $asOf, $asOf]);
    $row = $stmt->fetch();
    return $row ?: null;
}
/**
 * ⚖️ 15/12/2026 («اذا كمان الضمان حطيتو مستقل يعني سطر تاني ويكون في منقول متل بعضهن» + «وعندي خيار غيرو اذا بدي» ⇒ «صح»):
 * الضمان بسطرين — قانون العمل (الموظفون: 3 فروع) وقانون المعلمين (ملاك + متعاقد: المرض والأمومة فقط).
 * المشترك بينهما فرع المرض والأمومة: نسبة الموظف، نسبة المدرسة، والسقف. السطر القديم (بلا قانون) مشترك للاثنين؛ سطر جديد لقانون = له وحده.
 * القاعدة المتّفق عليها للنقل نفسها: الأحدث تاريخاً يسري، وبنفس التاريخ سطر القانون يغلب. بلا سطور خاصّة ⇒ كل رقم كما كان بالمليم.
 * التخزين: rate_history.param_key = «المفتاح@القانون» · cnss_brackets.regime. القراءة بلا قانون = قانون العمل.
 */
function cnssRegimes(): array { return ['travail', 'enseignants']; }
function cnssRegNorm(string $reg): string { return $reg === 'enseignants' ? 'enseignants' : 'travail'; }
/** قانون الموظف من فئته: موظف = قانون العمل · ملاك/متعاقد = قانون المعلمين */
function cnssRegimeOfType(?string $type): string { return ((string)$type === 'employe') ? 'travail' : 'enseignants'; }
/** النِّسَب التي لها سطر لكل قانون (فرع المرض والأمومة) */
function cnssRegKeys(): array { return ['cnss_employee_rate', 'cnss_employer_rate']; }
/** عمود القانون بجدول السقوف موجود؟ (تركيب ذاتي مرّة؛ إن تعذّر ⇒ القراءة القديمة كما هي) */
function cnssRegReady(): bool {
    static $ok = null; if ($ok !== null) return $ok;
    try { $db = getDB();
          if (msaHasCol($db, 'cnss_brackets', 'regime')) return $ok = true;
          if ($db->inTransaction()) return false;   // 🔴 لا DDL داخل معاملة (commit ضمني): القراءة القديمة الآن، والتركيب بأوّل نداء خارج معاملة
          $db->exec("ALTER TABLE cnss_brackets ADD COLUMN regime VARCHAR(12) NULL COMMENT 'NULL = للقانونين · travail · enseignants'");
          $ok = msaHasCol($db, 'cnss_brackets', 'regime'); } catch (Throwable $e) { $ok = false; }
    return $ok;
}
/** النسبة السارية لقانون (نِسَب المرض والأمومة فقط؛ غيرها = getRateAsOf) */
function getRateAsOfReg($key, string $reg, $month = null, $year = null, $default = null) {
    if (!in_array($key, cnssRegKeys(), true)) return getRateAsOf($key, $month, $year, $default);
    $reg = cnssRegNorm($reg);
    if (isset($GLOBALS['msa_rate_force'][$key . '@' . $reg])) return (float)$GLOBALS['msa_rate_force'][$key . '@' . $reg];
    if (isset($GLOBALS['msa_rate_force'][$key])) return (float)$GLOBALS['msa_rate_force'][$key];
    if (!msaLookupOn()) return getRateAsOfReg__raw($key, $reg, $month, $year, $default);
    $m = &msaLookupMemo(); $k = 'rr|' . $key . '|' . $reg . '|' . ($month === null ? date('n') : (int)$month) . '|' . ($year === null ? date('Y') : (int)$year) . '|' . var_export($default, true);
    if (!array_key_exists($k, $m)) $m[$k] = getRateAsOfReg__raw($key, $reg, $month, $year, $default);
    return $m[$k];
}
function getRateAsOfReg__raw($key, string $reg, $month = null, $year = null, $default = null) {
    if ($month === null) $month = (int)date('n');
    if ($year === null)  $year  = (int)date('Y');
    $asOf = sprintf('%04d-%02d-01', $year, $month);
    $stmt = getDB()->prepare(
        "SELECT value FROM rate_history
         WHERE param_key IN (?, ?) AND effective_from <= ?
           AND (effective_to IS NULL OR effective_to >= ?)
         ORDER BY effective_from DESC, (param_key = ?) DESC, id DESC LIMIT 1"
    );
    $stmt->execute([$key, $key . '@' . $reg, $asOf, $asOf, $key . '@' . $reg]);
    $v = $stmt->fetchColumn();
    if ($v !== false && $v !== null) return (float)$v;
    $fallback = getSetting($key, '');
    if ($fallback !== '') return (float)$fallback;
    return (float)$default;
}
function rateFracReg($key, string $reg, $month = null, $year = null, $default = 0) { return ((float)getRateAsOfReg($key, $reg, $month, $year, $default)) / 100.0; }
function cnssTotalFracReg(string $reg, $month = null, $year = null) { return rateFracReg('cnss_employee_rate', $reg, $month, $year, 3) + rateFracReg('cnss_employer_rate', $reg, $month, $year, 8); }
/** هل نسبة المرض والأمومة تختلف بين القانونين بهذا الشهر؟ (لا ⇒ كل ورقة رسمية تُحسب كما كانت بالحرف) */
function cnssRegSplit($month = null, $year = null): bool {
    foreach (cnssRegKeys() as $k) if (abs((float)getRateAsOfReg($k, 'travail', $month, $year, 0) - (float)getRateAsOfReg($k, 'enseignants', $month, $year, 0)) > 1e-9) return true;
    return false;
}
/**
 * 🏛️ الأجر المصرَّح = الاشتراك ÷ النسبة (أوراق الضمان). $kind: 'emp' = ÷ نسبة الموظف · 'tot' = ÷ (الموظف + المدرسة).
 * النسبة واحدة للقانونين (الحال العادي) ⇒ نفس الحساب القديم بالحرف على المجموع. مختلفة ⇒ كل قانون على نسبته: $travPart = حصّة موظفي قانون العمل من $total.
 */
function cnssWageFromContrib($total, $travPart, string $kind, $month = null, $year = null): int {
    $total = (float)$total; $travPart = (float)$travPart;
    $f = fn(string $reg) => $kind === 'tot' ? cnssTotalFracReg($reg, $month, $year) : rateFracReg('cnss_employee_rate', $reg, $month, $year, 3);
    if (!cnssRegSplit($month, $year)) { $fr = $f('travail'); return ($total && $fr > 0) ? (int)round($total / $fr) : 0; }
    $ft = $f('travail'); $fe = $f('enseignants'); $ens = $total - $travPart;
    return (($travPart && $ft > 0) ? (int)round($travPart / $ft) : 0) + (($ens && $fe > 0) ? (int)round($ens / $fe) : 0);
}
/** عمود SQL: حصّة موظفي قانون العمل من مجموع (لـcnssWageFromContrib) */
function cnssTravSumSqlMs(string $expr): string { return "COALESCE(SUM(CASE WHEN (SELECT " . empTypeAtSql('e9.') . " FROM employees e9 WHERE e9.id = ms.employee_id) = 'employe' THEN $expr ELSE 0 END),0)"; }   // لاستعلام بلا JOIN على الموظفين
function cnssTravSumSql(string $expr, string $alias = 'e.'): string { return "COALESCE(SUM(CASE WHEN " . empTypeAtSql($alias) . " = 'employe' THEN $expr ELSE 0 END),0)"; }

/**
 * يطبّق الحد الأقصى (السقف) لفرع على أجر خاضع. إن لم يوجد سقف يرجع القيمة كما هي.
 * لا يوجد حد أدنى (لا أحد يُدفع أقل من الحد الأدنى للأجور أصلاً).
 */
function clampCnssBase($base, $branch, $month = null, $year = null, string $reg = '') {
    $b = getCnssBracket($branch, $month, $year, $reg);
    if (!$b) return $base;
    if ($b['max_salary_lbp'] !== null && $base > (float)$b['max_salary_lbp']) {
        $base = (float)$b['max_salary_lbp'];
    }
    // الحد الأدنى المؤرّخ («والحدود الادنى» 2026-08-26): أجر خاضع فعلي أدنى من الحدّ ⇒ يُرفع
    // إليه (الاشتراك يُحسب على الحد الأدنى). لا يسري على غير الخاضع أصلاً (base=0).
    if (($b['min_salary_lbp'] ?? null) !== null && $base > 0 && $base < (float)$b['min_salary_lbp']) {
        $base = (float)$b['min_salary_lbp'];
    }
    return $base;
}

// =====================================================
// Rate History — النِّسَب والقيم المؤرّخة (من تاريخ إلى تاريخ)
// =====================================================
/** المعاملات (النِّسَب والقيم) القابلة للتأريخ مع تسمياتها. */
function ratedParams() {
    return [
        'minimum_wage_lbp'         => ['ar' => 'الحد الأدنى للأجور (ل.ل)',          'fr' => 'Salaire minimum (L.L)',        'unit' => 'lbp'],
        'cnss_employee_rate'       => ['ar' => 'الضمان — حصة الموظف %',             'fr' => 'CNSS — part employé %',         'unit' => 'pct'],
        'cnss_employer_rate'       => ['ar' => 'الضمان — حصة المدرسة %',            'fr' => 'CNSS — part école %',           'unit' => 'pct'],
        'eoc_employee_rate'        => ['ar' => 'صندوق التعاضد — حصة الأستاذ %',     'fr' => 'EOC — part enseignant %',       'unit' => 'pct'],
        'eoc_employer_rate'        => ['ar' => 'صندوق التعاضد — حصة المدرسة %',     'fr' => 'EOC — part école %',            'unit' => 'pct'],
        'family_compensation_rate' => ['ar' => 'التعويضات العائلية — المدرسة %',    'fr' => 'Alloc. familiales — école %',   'unit' => 'pct'],
        'end_of_service_rate'      => ['ar' => 'تعويض نهاية الخدمة — المدرسة %',    'fr' => 'Fin de service — école %',      'unit' => 'pct'],
    ];
}

function ratedParamLabel($key, $lang = 'fr') {
    $p = ratedParams();
    return $p[$key][$lang] ?? $key;
}

/**
 * يعيد قيمة معامل سارية بتاريخ شهر/سنة من rate_history.
 * إن لم يوجد صف مؤرّخ → يرجع إلى قيمة settings (getSetting) ثم $default.
 */
/** 🚀 ذاكرة الطلب (GET فقط — msaLookupOn): النِّسَب المؤرّخة كانت تُسأل آلاف المرّات بالصفحة */
function getRateAsOf($key, $month = null, $year = null, $default = null) {
    // ⏪ معاينة المفعول الرجعي لقانون نسبة (lawRetroRateCalc): نسبة مفروضة مؤقّتاً — لا تُحفَظ ولا تدخل الذاكرة المؤقّتة
    if (isset($GLOBALS['msa_rate_force'][$key])) return (float)$GLOBALS['msa_rate_force'][$key];
    if (!msaLookupOn()) return getRateAsOf__raw($key, $month, $year, $default);
    $m = &msaLookupMemo(); $k = 'ra|' . $key . '|' . ($month === null ? date('n') : (int)$month) . '|' . ($year === null ? date('Y') : (int)$year) . '|' . var_export($default, true);
    if (!array_key_exists($k, $m)) $m[$k] = getRateAsOf__raw($key, $month, $year, $default);
    return $m[$k];
}
function getRateAsOf__raw($key, $month = null, $year = null, $default = null) {
    if (in_array($key, ['cnss_employee_rate', 'cnss_employer_rate'], true)) return getRateAsOfReg__raw($key, 'travail', $month, $year, $default);   // ⚖️ 15/12/2026: نسبة المرض والأمومة بلا قانون = سطر قانون العمل (بلا سطور خاصّة = كما كانت)
    if ($month === null) $month = (int)date('n');
    if ($year === null)  $year  = (int)date('Y');
    $asOf = sprintf('%04d-%02d-01', $year, $month);
    $stmt = getDB()->prepare(
        "SELECT value FROM rate_history
         WHERE param_key = ? AND effective_from <= ?
           AND (effective_to IS NULL OR effective_to >= ?)
         ORDER BY effective_from DESC, id DESC LIMIT 1"
    );
    $stmt->execute([$key, $asOf, $asOf]);
    $v = $stmt->fetchColumn();
    if ($v !== false && $v !== null) return (float)$v;
    $fallback = getSetting($key, '');
    if ($fallback !== '') return (float)$fallback;
    return (float)$default;
}

/**
 * 🔵 النسبة السارية ككسر (0.03 لا 3) — للنماذج الرسمية التي تستنتج الأجر من الاشتراك
 * (الأجر = الاشتراك ÷ النسبة). كانت النِّسَب مكتوبة أرقاماً بالكود (0.03/0.085/0.06/0.11)
 * فلو عدّل المستخدم نسبةً من «النِّسَب حسب التاريخ» يبقى عمود الاشتراك صحيحاً (من العمود
 * المخزَّن) ويصير عمود الأجر خاطئاً — فيناقض النموذج نفسه أمام الضمان.
 */
function rateFrac($key, $month = null, $year = null, $default = 0) {
    $v = getRateAsOf($key, $month, $year, $default);
    return ((float)$v) / 100.0;
}

/** نسبة الضمان الإجمالية (المضمون + صاحب العمل) ككسر — لعمود «مجموع الأجور» بنموذج 190A. */
function cnssTotalFrac($month = null, $year = null) {
    return rateFrac('cnss_employee_rate', $month, $year, 3) + rateFrac('cnss_employer_rate', $month, $year, 8);
}

/**
 * يحدّث جدول settings بالقيمة السارية اليوم لكل معامل مؤرّخ،
 * حتى تبقى الشاشات التي تستعمل getSetting (لوحة القيادة...) متطابقة مع الحالي.
 */
function syncCurrentRatesToSettings() {
    foreach (array_keys(ratedParams()) as $key) {
        $stmt = getDB()->prepare(
            "SELECT value FROM rate_history
             WHERE param_key IN (?, ?) AND effective_from <= CURDATE()
               AND (effective_to IS NULL OR effective_to >= CURDATE())
             ORDER BY effective_from DESC, (param_key = ?) DESC, id DESC LIMIT 1"
        );
        $stmt->execute([$key, $key . '@travail', $key . '@travail']);   // ⚖️ 15/12/2026: الحالي = سطر قانون العمل (كما getRateAsOf)
        $v = $stmt->fetchColumn();
        if ($v !== false && $v !== null) {
            // أرقام الليرة بلا كسور؛ النِّسَب نحافظ على شكلها
            $out = (floor((float)$v) == (float)$v) ? (string)(int)$v : rtrim(rtrim((string)$v, '0'), '.');
            setSetting($key, $out);
        }
    }
}

// =====================================================
// Audit
// =====================================================
function logAudit($action, $tableName, $recordId, $oldValue = null, $newValue = null) {
    if (!isLoggedIn()) return;
    try {
        $stmt = getDB()->prepare("INSERT INTO audit_log (user_id, username, action, table_name, record_id, old_value, new_value, ip_address) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([
            $_SESSION['user_id'],
            $_SESSION['username'] ?? '',
            $action,
            $tableName,
            $recordId,
            is_array($oldValue) ? json_encode($oldValue, JSON_UNESCAPED_UNICODE) : $oldValue,
            is_array($newValue) ? json_encode($newValue, JSON_UNESCAPED_UNICODE) : $newValue,
            $_SERVER['REMOTE_ADDR'] ?? ''
        ]);
    } catch (Exception $e) {
        // silent fail
    }
}

// =====================================================
// JSON Response
// =====================================================
function jsonResponse($data, $statusCode = 200) {
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

// =====================================================
// School Year
// =====================================================
// السنة الدراسية بحسب التقويم وحده: تبدأ في تشرين الأول (10) وتنتهي في أيلول (9).
function calendarSchoolYear() {
    $month = (int)date('n');
    $year = (int)date('Y');
    if ($month >= 10) {
        return $year . '-' . ($year + 1);
    }
    return ($year - 1) . '-' . $year;
}

/**
 * 📅 السنة الحالية للبرنامج (2026-09-11 «السنة الجديدة بس نفتحها لازم تلقائياً تطبّق على كل التقارير والإفادات وكل شي»):
 * بمجرّد فتح السنة الجديدة (صفحة فتح سنة) تُسجَّل بالإعداد program_school_year فيصير البرنامج كله عليها
 * (منتقي السنة الافتراضي، التقارير، الإفادات، القسائم، لوحة القيادة…) بلا انتظار 1 تشرين. لا تسمح بالرجوع
 * لسنة أقدم من التقويم (الإعداد يُعتمَد فقط إن كان ≥ سنة التقويم). حذف/تفريغ السنة يُرجِع الافتراضي.
 */
function currentSchoolYear() {
    $cal = calendarSchoolYear();
    $forced = (string)getSetting('program_school_year', '');
    if (preg_match('/^\d{4}-\d{4}$/', $forced) && strcmp($forced, $cal) >= 0) return $forced;
    return $cal;
}

// تحليل تاريخ مُدخَل يدوياً بأيّ صيغة شائعة → 'Y-m-d' أو null.
// يقبل: 15/08/1980 · 15-08-1980 · 15.8.1980 (يوم/شهر/سنة) و 1980-08-15 (ISO من input القديم).
// بديل موثوق عن strtotime (الذي يفسّر «15/08/1980» بالصيغة الأمريكية فيفشل).
function parseFlexibleDate($s) {
    $s = trim((string)$s);
    if ($s === '') return null;
    // 🔴 (2026-08-28 — «ما عم يحفظ تغيير تاريخ المهلة»): الكتابة بالأرقام العربية (٣٠/٠٨/٢٠٢٦)
    // أو بمسافات حول الفواصل كانت ترجع null فيُتجاهل التاريخ بصمت مع رسالة نجاح كاذبة.
    // التطبيع أولاً: أرقام فرنسية + إزالة المسافات — يعمّ كل مستعملي الدالة.
    if (function_exists('arabicDigitsFr')) $s = arabicDigitsFr($s);
    $s = preg_replace('/\s+/u', '', $s);
    if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})$/', $s, $m))            { $y = $m[1]; $mo = $m[2]; $d = $m[3]; }
    elseif (preg_match('#^(\d{1,2})[/.\-](\d{1,2})[/.\-](\d{4})$#', $s, $m)) { $d = $m[1]; $mo = $m[2]; $y = $m[3]; }
    else return null;
    if (!checkdate((int)$mo, (int)$d, (int)$y)) return null;
    return sprintf('%04d-%02d-%02d', $y, $mo, $d);
}

// تنسيق 'Y-m-d' → 'd/m/Y' لعرضه في حقل نصّي (أو '' إن فارغ/وهمي).
function displayDMY($ymd) {
    if (empty($ymd) || $ymd === '0000-00-00' || $ymd === '1900-01-01') return '';
    $ts = strtotime((string)$ymd);
    return $ts ? date('d/m/Y', $ts) : '';
}

// السنة الدراسية التي يقع فيها تاريخ معيّن (تشرين الأول→أيلول). تُرجع مثل "2026-2027" أو null.
function schoolYearOfDate($date) {
    $ts = strtotime((string)$date);
    if (!$ts) return null;
    $m = (int)date('n', $ts); $y = (int)date('Y', $ts);
    return ($m >= 10) ? ($y . '-' . ($y + 1)) : (($y - 1) . '-' . $y);
}

/**
 * العمر (سنوات كاملة) في تاريخ معيّن (أو اليوم افتراضياً)، أو null إذا كان تاريخ الولادة
 * ناقصاً/وهمياً (0000-00-00 / 1900-01-01). يُستعمل لتنبيه بلوغ سنّ الـ64.
 */
function ageOnDate($birthDate, $onDate = null) {
    $bs = substr((string)$birthDate, 0, 10);
    if ($bs === '' || in_array($bs, ['0000-00-00', '1900-01-01'], true)) return null;
    $b = date_create($bs);
    $o = $onDate ? date_create(substr((string)$onDate, 0, 10)) : date_create('today');
    if (!$b || !$o) return null;
    return (int)date_diff($b, $o)->y;
}

/**
 * 🔴 السنة الدراسية **للكتابة** (حفظ علاوة/مكافأة/نقل): وضع «كل السنين» ليس سنةً
 * يمكن الحفظ فيها — كان يُخزَّن school_year='all' فلا يراه محرّك الرواتب أبداً
 * (يطابق '2025-2026' أو NULL) ولا يظهر بالمحرّر لاحقاً، فيظنّ المستخدم أنّ المبلغ
 * محفوظ ولا شيء يتغيّر. نُرجع السنة الحالية عندها.
 */
function writeSchoolYear() {
    $sy = activeSchoolYear();
    return ($sy === 'all') ? currentSchoolYear() : $sy;
}

// السنة الدراسية الفعّالة المختارة من الأعلى (من الجلسة)، أو الحالية افتراضياً
function activeSchoolYear() {
    $sy = $_SESSION['active_school_year'] ?? '';
    if ($sy === 'all') return 'all';
    return preg_match('/^\d{4}-\d{4}$/', $sy) ? $sy : currentSchoolYear();
}

function schoolYearToYears($schoolYear) {
    // "2025-2026" => [2025, 2026]
    return array_map('intval', explode('-', $schoolYear));
}

/**
 * معرّف إصدار السلسلة الساري بتاريخ معيّن (الافتراضي: اليوم).
 * يدعم سلاسل جديدة «من تاريخ إلى تاريخ»؛ الافتراضي الإصدار 1 (سلسلة 2017).
 */
/** 🚀 ذاكرة الطلب (GET فقط — msaLookupOn): إصدار السلسلة الساري بتاريخ */
function scaleVersionIdAsOf($asOfDate = null) {
    // ⏪ (12/12/2026) معاينة «صار» بصفحة المفعول الرجعي فقط: إصدار مفروض مؤقّتاً (lawRetroScaleCalc يرفعه وينزله) — لا يُحفَظ به شيء
    if (!empty($GLOBALS['msa_scale_force_vid'])) return (int)$GLOBALS['msa_scale_force_vid'];
    if (!msaLookupOn()) return scaleVersionIdAsOf__raw($asOfDate);
    $m = &msaLookupMemo(); $k = 'sv|' . ($asOfDate === null ? date('Y-m-d') : (string)$asOfDate);
    if (!array_key_exists($k, $m)) $m[$k] = scaleVersionIdAsOf__raw($asOfDate);
    return $m[$k];
}
/** ⏪ السلسلة مثل باقي القوانين: تاريخ تطبيق + تاريخ صدور + خيار «الإضافات المشتقّة من الراتب» (تنصيب ذاتي). */
/** ⏪ (13/12/2026 «نسب الضمان متل ما اتفقنا… بس يطلع قانون منحط تاريخ وتاريخ تطبيقو») عمودا تاريخ التطبيق والصدور لسطور النِّسَب المؤرَّخة. */
function rateHistoryLawEnsure(): void {
    static $done = false; if ($done) return; $done = true;
    try {
        $db = getDB(); $c = $db->query("SHOW COLUMNS FROM rate_history")->fetchAll(PDO::FETCH_COLUMN);
        if (!in_array('apply_from', $c, true)) $db->exec("ALTER TABLE rate_history ADD COLUMN apply_from DATE NULL, ADD COLUMN issued_on DATE NULL");
    } catch (Throwable $e) {}
}
/** ⏪ (13/12/2026 «اتفقنا كيف منطبق القوانين الصبح» — القاعدة نفسها لكل قانون) عمودا تاريخ التطبيق والصدور لسطور حدود الضمان. */
function cnssBracketLawEnsure(): void {
    static $done = false; if ($done) return; $done = true;
    try {
        $db = getDB(); $c = $db->query("SHOW COLUMNS FROM cnss_brackets")->fetchAll(PDO::FETCH_COLUMN);
        if (!in_array('apply_from', $c, true)) $db->exec("ALTER TABLE cnss_brackets ADD COLUMN apply_from DATE NULL, ADD COLUMN issued_on DATE NULL");
    } catch (Throwable $e) {}
}
/** حدود الضمان التي لها مفعول رجعي (تاريخ تطبيق قبل شهر دخولها الحساب) — قراءة جدول الحدود تبقى هنا (مصدر واحد). */
function cnssBracketRetroRows(): array {
    cnssBracketLawEnsure();
    try { return getDB()->query("SELECT * FROM cnss_brackets WHERE apply_from IS NOT NULL AND apply_from < effective_from ORDER BY id DESC")->fetchAll(PDO::FETCH_ASSOC); } catch (Throwable $e) { return []; }
}
/** ⏪ (13/12/2026 — قاعدة القوانين نفسها) عمودا تاريخ التطبيق والصدور لشطور الضريبة والتنزيل العائلي. */
function taxBracketLawEnsure(): void {
    static $done = false; if ($done) return; $done = true;
    try {
        $db = getDB();
        foreach (['tax_brackets', 'family_tax_deductions'] as $t) {
            $c = $db->query("SHOW COLUMNS FROM $t")->fetchAll(PDO::FETCH_COLUMN);
            if (!in_array('apply_from', $c, true)) $db->exec("ALTER TABLE $t ADD COLUMN apply_from DATE NULL, ADD COLUMN issued_on DATE NULL");
        }
    } catch (Throwable $e) {}
}
/** قوانين الضريبة (شطور و/أو تنزيل عائلي) التي لها مفعول رجعي: [تاريخ دخول الحساب => ['apply','issued','br' => فيه شطور, 'fd' => فيه تنزيل]] — قراءة الجدولين تبقى هنا. */
function taxLawRetroSets(): array {
    taxBracketLawEnsure(); $out = [];
    try {
        $db = getDB();
        foreach (['br' => 'tax_brackets', 'fd' => 'family_tax_deductions'] as $k => $t)
            foreach ($db->query("SELECT effective_from, MIN(apply_from) ap, MAX(issued_on) iss FROM $t WHERE apply_from IS NOT NULL AND apply_from < effective_from GROUP BY effective_from")->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $o = $out[$r['effective_from']] ?? ['apply' => $r['ap'], 'issued' => $r['iss'], 'br' => false, 'fd' => false];
                $o['apply'] = min($o['apply'], $r['ap']); $o['issued'] = $o['issued'] ?: $r['iss']; $o[$k] = true; $out[$r['effective_from']] = $o;
            }
    } catch (Throwable $e) {}
    krsort($out); return $out;
}
function scaleVersionLawEnsure(): void {
    static $done = false; if ($done) return; $done = true;
    try {
        $db = getDB(); $c = $db->query("SHOW COLUMNS FROM salary_scale_versions")->fetchAll(PDO::FETCH_COLUMN);
        if (!in_array('apply_from', $c, true)) $db->exec("ALTER TABLE salary_scale_versions ADD COLUMN apply_from DATE NULL, ADD COLUMN issued_on DATE NULL, ADD COLUMN retro_derived TINYINT NOT NULL DEFAULT 1");
    } catch (Throwable $e) {}
}
/**
 * ⏪ «القانون بيقول من تاريخ اللي بحطو ببلش التطبيق… واللي قبلو بيضل متل ما هو»: سلسلة بتاريخ ماضٍ تدخل المحرّك من شهر كتابتها،
 * وتاريخها الأصلي يُحفَظ «تاريخ تطبيق» ⇒ الأشهر بينهما تبقى كما قُبضت وفرقها بصفحة المفعول الرجعي. يُرجع [تاريخ المحرّك, تاريخ التطبيق|null].
 */
/** 📅 (14/12/2026 «إلى» تتعبّى لحالها — «الاصول»): نهاية قانون = اليوم قبل بداية القانون التالي لنفس البند؛ بلا تالٍ = null (لحدّ قانون جديد).
 *  نهاية مكتوبة قديماً تبقى إن كانت أبكر. عرض فقط — نفس ما يفعله المحرّك أصلاً (الأحدث «من» ≤ الشهر هو الساري). */
function lawAutoTo(?string $storedTo, ?string $nextFrom): ?string {
    $auto = $nextFrom ? date('Y-m-d', strtotime($nextFrom . ' -1 day')) : null;
    if ($storedTo && $auto) return min($storedTo, $auto);
    return $storedTo ?: $auto;
}
/** لكل «من» بمجموعة بند واحد: «من» القانون التالي (أصغر تاريخ أكبر منه) أو null */
function lawNextFromMap(array $froms): array {
    $u = array_values(array_unique(array_filter(array_map('strval', $froms)))); sort($u); $m = [];
    foreach ($u as $i => $d) $m[$d] = $u[$i + 1] ?? null;
    return $m;
}
/** خانة «إلى» بالجدول: التاريخ المحسوب أو شارة «لحدّ قانون جديد» */
function lawAutoToCell(?string $storedTo, ?string $nextFrom): string {
    $t = lawAutoTo($storedTo, $nextFrom);
    return $t ? formatDate($t) : '<span class="badge badge-success">Jusqu\'à nouvelle loi / لحدّ قانون جديد</span>';
}
/** سطر الشرح مكان خانة «إلى» بالنموذج */
function lawAutoToNote(): string {
    return '<div class="form-group law-auto-to"><label class="form-label">Au / إلى</label><div class="form-control" style="background:#f1f5f9;color:#475569;height:auto">Automatique : jusqu\'à la prochaine loi / بتتعبّى لحالها: لحدّ قانون جديد</div></div>';
}

function scaleVersionLawDates(string $from, ?string $today = null): array {
    $ym = substr($from, 0, 7); $eng = lawEngineFromYm($ym, $today);
    return $eng !== $ym ? [$eng . '-01', substr($from, 0, 7) . '-01'] : [$from, null];
}
function scaleVersionIdAsOf__raw($asOfDate = null) {
    if ($asOfDate === null) $asOfDate = date('Y-m-d');
    $stmt = getDB()->prepare(
        "SELECT id FROM salary_scale_versions
         WHERE effective_from <= ? AND (effective_to IS NULL OR effective_to >= ?) AND is_active = 1
         ORDER BY effective_from DESC, id DESC LIMIT 1"
    );
    $stmt->execute([$asOfDate, $asOfDate]);
    $id = $stmt->fetchColumn();
    return $id ? (int)$id : 1;
}

/**
 * راتب السلسلة (new_salary_2017) لدرجة قد تكون كسرية — يُحسب على **الدرجة الكاملة** (floor)
 * بلا استيفاء: نصف الدرجة (.5) تعني نزول الدرجة الكاملة التالية السنة القادمة، لا نصف راتب.
 * يختار إصدار السلسلة الساري بتاريخ $asOfDate (الافتراضي اليوم) لدعم سلسلة جديدة.
 * نفس منطق PayrollCalculator::getScaleColumn ليتطابق العرض مع الحساب.
 */
function scaleSalaryLBP($grade, $asOfDate = null) {
    static $cache = [];
    $grade = (float)$grade;
    if ($grade < 1) $grade = 1;
    if ($grade > 52) $grade = 52;
    $vid = scaleVersionIdAsOf($asOfDate);
    $key = $vid . ':' . $grade;
    if (isset($cache[$key])) return $cache[$key];

    $low = (int)floor($grade);   // الدرجة الكاملة (floor) — لا استيفاء لنصف الدرجة

    $stmt = getDB()->prepare("SELECT new_salary_2017 AS v FROM salary_scale_2017 WHERE version_id = ? AND grade = ?");
    $stmt->execute([$vid, $low]);
    $res = (float)($stmt->fetchColumn() ?: 0);
    return $cache[$key] = $res;
}

/**
 * يبني جدول تطوّر الراتب والتدرّج (متل «مثل 2») من سجلّ الدرجات.
 * صفّ لكل حدث درجة + صفّ لكل 1/10 خالٍ من حدث (سنة ساكنة) لإظهار الاستمرار.
 * يعيد صفوفاً: date, type, grade_before, grade_after, base, ordinary, exceptional, after
 */
function buildSalaryEvolution($employeeId, $currentGrade) {
    $stmt = getDB()->prepare("SELECT * FROM employee_grade_history WHERE employee_id = ? ORDER BY change_date ASC, id ASC");
    $stmt->execute([$employeeId]);
    $events = $stmt->fetchAll();
    if (!$events) return [];

    $eventDates = array_map(fn($e) => $e['change_date'], $events);
    $firstYear  = (int)substr($events[0]['change_date'], 0, 4);
    $curYear    = (int)date('Y');

    $items = [];
    foreach ($events as $e) $items[] = ['date' => $e['change_date'], 'ev' => $e];
    for ($y = $firstYear; $y <= $curYear; $y++) {
        $d = sprintf('%04d-10-01', $y);
        if (!in_array($d, $eventDates, true)) $items[] = ['date' => $d, 'ev' => null];
    }
    usort($items, function ($a, $b) {
        if ($a['date'] === $b['date']) return ($a['ev'] === null ? 1 : 0) - ($b['ev'] === null ? 1 : 0);
        return strcmp($a['date'], $b['date']);
    });

    $rows = [];
    $running = null;
    foreach ($items as $it) {
        if ($it['ev']) {
            $e = $it['ev'];
            $gb = (float)$e['grade_before'];
            $ga = (float)$e['grade_after'];
            $running = $ga;
            $isEntry = ($e['reason'] === 'titularization' || $gb < 1);
            $isExc   = (strpos($e['reason'], 'exceptional') === 0) || !empty($e['law_reference']);
            $baseG   = $isEntry ? $ga : $gb;             // الأساس قبل الحدث
            $base    = scaleSalaryLBP($baseG, $e['change_date']);
            $after   = scaleSalaryLBP($ga, $e['change_date']);
            $added   = max(0, $after - ($isEntry ? $after : scaleSalaryLBP($gb, $e['change_date'])));
            $rows[] = [
                'date' => $e['change_date'],
                'type' => $isEntry ? 'entry' : ($isExc ? 'exceptional' : ($e['reason'] === 'manual' ? 'manual' : 'ordinary')),
                'grade_before' => $gb, 'grade_after' => $ga,
                'base' => $base,
                'ordinary'    => (!$isEntry && !$isExc) ? $added : 0,
                'exceptional' => ($isExc) ? $added : 0,
                'after' => $after,
                'law' => $e['law_reference'],
            ];
        } else {
            if ($running === null) continue; // قبل أول حدث
            $s = scaleSalaryLBP($running, $it['date']);
            $rows[] = [
                'date' => $it['date'], 'type' => 'stable',
                'grade_before' => $running, 'grade_after' => $running,
                'base' => $s, 'ordinary' => 0, 'exceptional' => 0, 'after' => $s, 'law' => null,
            ];
        }
    }
    return $rows;
}

/**
 * شفاء ذاتي: وصف قانون 2017 في `exceptional_grades_laws` حُفِظ سابقاً برموز معطوبة (؟؟؟) بسبب
 * ترميز قديم عند التنصيب. يُصحَّح النصّ العربي/الفرنسي مرّة واحدة (الشرط LIKE '%?%' يجعله idempotent
 * فلا يُكتب بعد الإصلاح). آمن — بيانات مرجعية فقط (لا يمسّ درجات أو رواتب).
 */
function healLaw2017Description() {
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        $ar = 'سلسلة 2017: 6 درجات لمن دخل الملاك قبل 1/1/2010 (كل الشهادات) أو قسم ثاني (2010→30/9/2017)؛ درجتان لإجازة جامعية/جاردينير ب.ت/ت.س (2010→30/9/2017).';
        $fr = 'Loi 2017: 6 échelons (titularisé avant 2010, ou Qsm2 2010-2017) / 2 échelons (Licence/Jardinière 2010-2017).';
        msaLookupFlush(); $st = getDB()->prepare("UPDATE exceptional_grades_laws SET description_ar=?, description_fr=?
                                WHERE law_number='2017' AND description_ar LIKE '%?%'");
        $st->execute([$ar, $fr]);
    } catch (Throwable $e) { /* تجاهل آمن */ }
}

/**
 * لوحة درجات الأستاذ (مشتركة بين صفحة الدرجات grades.php وملف الأستاذ employees.php):
 * تعرض كل الدرجات بترتيب زمني مع شاك-مارك «محسوبة؟» لكل درجة (عدا دخول الملاك المقفل).
 * شيل الصح = الدرجة تبقى ظاهرة لكن لا تُحتسب (delta محفوظ، قابلة للإرجاع). تُحفظ بإرسال
 * النموذج إلى grades.php (المعالج الموحّد grade_save)، ويعود إلى الصفحة حسب $returnTo.
 * @param array  $emp      صفّ الموظف (يحتاج id, employee_type).
 * @param string $returnTo 'grades' (افتراضي) أو 'employee' (يرجع لملف الأستاذ).
 */
function renderGradeChecklist($emp, $returnTo = 'grades') {
    if (($emp['employee_type'] ?? '') !== 'enseignant_titulaire') return;
    $db = getDB();
    // شفاء ذاتي مرّة واحدة: قسّم أي درجة استثنائية ملمومة لهذا الأستاذ إلى وحدات مفردة (آمن، بلا تغيير المجموع/الراتب).
    splitExceptionalUnitsForEmployee((int)$emp['id']);
    // شفاء ذاتي: وصف قانون 2017 كان محفوظاً برموز معطوبة (ترميز قديم) → يُصحَّح مرّة (idempotent).
    healLaw2017Description();
    $st = $db->prepare("SELECT * FROM employee_grade_history WHERE employee_id = ? ORDER BY change_date ASC, id ASC");
    $st->execute([(int)$emp['id']]);
    $history = $st->fetchAll(PDO::FETCH_ASSOC);
    $fmtG = fn($v) => nfc((float)$v, 1, true);   // 🔢 عرض بلا نقطة (2026-11-09)؛ خانة type=number تحت تبقى بنقطة ($fmtGIn)
    $fmtGIn = fn($v) => rtrim(rtrim(number_format((float)$v, 1, '.', ''), '0'), '.');

    // 🪄 عرض «درجة كل سنتين» (طلبه 2026-08-29 — «بيكون أفضل بس انتبه ما تخرب الاحتساب»):
    // التخزين والحساب يبقيان بالأنصاف (0.5 كل سنة) **بلا أي تغيير**؛ هنا **عرضاً فقط** نلمّ كل نصفَي
    // تدرّج عادي متتاليين (نفس حالة الاحتساب) بسطر واحد «درجة عادية كاملة» بتاريخ اكتمالها (النصف الثاني).
    // الصح/الحذف على السطر الملموم يطالان النصفين معاً؛ النصف الأخير المفرد يبقى ظاهراً «نص درجة».
    $isPlainHalf = function ($h) {
        return $h['reason'] === 'biennial_promotion'
            && abs((float)($h['delta'] ?? ((float)$h['grade_after'] - (float)$h['grade_before'])) - 0.5) < 0.001
            && strpos((string)$h['notes'], 'تقديم') === false;
    };
    // 🔴 (طلبه 2026-09-10 «ترتيب الدرجات يكون أوضح» — جوزف السرّوع): يُلمّ النصفان **فقط إذا كانا متتاليَين**
    // بلا أي درجة أخرى بينهما؛ أي درجة استثنائية/يدوية بينهما تقطع اللمّ فيبقى كل نصف بسطره وتاريخه.
    // هكذا كل سطر: الدرجة بعده = الدرجة قبله + مقداره (كان اللمّ عبر الاستثنائية يخفي نصفاً فتقفز الدرجة 19 → 20.5).
    $pairOf = [];        // فهرس النصف الثاني → صفّ النصف الأول
    $skip = [];          // فهارس الأنصاف الأولى المخفية
    $pending = null;     // فهرس نصف أول بانتظار نصفه الثاني (المباشر)
    foreach ($history as $i => $h) {
        if (!$isPlainHalf($h)) { $pending = null; continue; }
        if ($pending !== null && (int)$history[$pending]['counted'] === (int)$h['counted']) {
            $pairOf[$i] = $history[$pending]; $skip[$pending] = true; $pending = null;
        } else {
            $pending = $i;
        }
    }
    $display = [];
    foreach ($history as $i => $h) {
        if (isset($skip[$i])) continue;
        $display[] = ['h' => $h, 'pair' => $pairOf[$i] ?? null, 'merged' => isset($pairOf[$i])];
    }

    // نوع كل درجة بتسمية واضحة (الاستثنائية مخزّنة بـreason='' فنستدلّ عليها من law_reference/الملاحظة).
    $labelFor = function ($h) {
        $r = $h['reason'];
        if ($r === 'titularization')     return ['دخول الملاك', 'gold', true];
        if ($r === 'biennial_promotion') return [strpos((string)$h['notes'], 'تقديم') !== false ? 'تقديم التدرّج (نص درجة — قانون 223)' : 'درجة عادية (تشرين)', 'success', false];
        if ($r === 'manual')             return ['درجة يدوية (بقرارك)', 'secondary', false];
        // ما تبقّى = درجة استثنائية: إمّا قانون مسمّى (244/102/223/2017) أو نظام الأساتذة الجدد (4+4+2).
        $lbl = !empty($h['law_reference'])
            ? 'درجة استثنائية — قانون ' . $h['law_reference']
            : 'درجة استثنائية (4+4+2)';   // بلا قانون مسمّى = نظام المستجدّ (يشمل دفعات فتح السنة)
        return [$lbl, 'info', false];
    };

    // خريطة كل قانون (رقم → الاسم + تاريخ الصدور) لعرضه في عمود «ملاحظة» بجانب كل درجة استثنائية.
    $lawNames = [];
    foreach ($db->query("SELECT law_number, law_date, description_ar, description_fr FROM exceptional_grades_laws") as $L) {
        $lawNames[(string)$L['law_number']] = [
            'name' => $L['description_ar'] ?: $L['description_fr'],
            'date' => $L['law_date'],
        ];
    }
    // نصّ «سلسلة الرتب والرواتب (قانون 46/2017)» + تاريخ صدوره — لدرجات الدخول والتدرّج العادي.
    $scaleLaw = (isset($lawNames['2017']['date']) && $lawNames['2017']['date'])
        ? 'قانون 46/2017 صادر ' . formatDate($lawNames['2017']['date'])
        : 'قانون 46/2017';

    // قوانين استثنائية فيها **وحدات لم تُعطَ بعد** لهذا الأستاذ — كل وحدة (+1 أو ½) تُمنَح فردياً بتاريخها.
    $laws = $db->query("SELECT * FROM exceptional_grades_laws WHERE is_active = 1 ORDER BY law_date")->fetchAll(PDO::FETCH_ASSOC);
    $grantable = [];
    foreach ($laws as $law) {
        $units = exceptionalGrantUnits($emp, $law);   // المتبقّي = مجموع القانون − المُعطى، وحداتٍ مفردة
        if (empty($units)) continue;                  // مُعطى كاملاً أو لا ينطبق
        $grantable[] = ['law' => $law, 'units' => $units];
    }

    $excludedCount = 0;
    foreach ($history as $hh) { if ($hh['reason'] !== 'titularization' && (int)$hh['counted'] === 0) $excludedCount++; }

    if (empty($history) && empty($grantable)) {
        echo '<div class="empty-state"><i class="fas fa-history"></i><h4>لا يوجد سجلّ درجات بعد</h4>'
           . '<p class="text-muted">اضبط دخول الملاك والشهادة واضغط «إعادة بناء الدرجات حسب القانون» في صفحة الدرجات.</p></div>';
        return;
    }
    ?>
    <p class="text-muted" style="font-size:13px;margin:0 0 10px;line-height:1.9">
        🔒 <strong>كل اللائحة مقفولة للحماية.</strong> اكبس <strong>«تعديل»</strong> قدّام الدرجة التي تريد تغييرها —
        هي وحدها تنفتح (الصح «محسوبة؟» + التاريخ + المقدار)، وأوّل ما تغيّر شيئاً يظهر زرّ
        <strong>«حفظ» أخضر بنفس السطر</strong> — كبسة وحدة والحفظ فوري. و<strong>«حذف»</strong> يشيل الدرجة نهائياً (بتأكيد).
        ✅ = درجة محسوبة؛ شِيل الصح = تبقى ظاهرة بلا حساب. (درجة دخول الملاك ثابتة دائماً.)
        <?php if ($excludedCount): ?><br><span style="color:#c0392b;font-weight:700">حالياً <?= $excludedCount ?> درجة مستثناة (غير محسوبة).</span><?php endif; ?>
    </p>
    <form method="POST" id="gradeChecklistForm" action="<?= BASE_URL ?>pages/grades.php?employee_id=<?= (int)$emp['id'] ?>">
        <?= csrfField() ?>
        <input type="hidden" name="grade_save" value="1">
        <input type="hidden" name="return_to" value="<?= e($returnTo) ?>">
        <input type="hidden" name="return_url" value="<?= e($_SERVER['REQUEST_URI'] ?? '') ?>">
        <?php if (!empty($history)): ?>
        <table class="table" id="gradeRowsTable">
            <thead><tr>
                <th style="text-align:center;width:40px">#</th>
                <th style="text-align:center;width:70px">محسوبة؟</th>
                <th style="width:150px">التاريخ</th><th>نوع الدرجة</th><th style="text-align:center;width:90px">مقدارها</th>
                <th style="text-align:center;width:90px">الدرجة بعدها</th><th>الأساس القانوني</th>
                <th style="text-align:center;width:230px" class="no-print">إجراءات</th>
            </tr></thead>
            <tbody>
            <?php $seq = 0; foreach ($display as $drow): $seq++;
                $h = $drow['h']; $pairRow = $drow['pair'];
                [$rlabel, $rcolor, $isTitul] = $labelFor($h);
                $counted = $isTitul || (int)$h['counted'] === 1;
                $amount  = ($h['delta'] !== null) ? (float)$h['delta'] : ((float)$h['grade_after'] - (float)$h['grade_before']);
                if ($pairRow) { $rlabel = 'درجة عادية كاملة (كل سنتين)'; $amount = 1.0; }
                elseif ($isTitul === false && $h['reason'] === 'biennial_promotion' && abs($amount - 0.5) < 0.001 && strpos((string)$h['notes'], 'تقديم') === false) { $rlabel = 'نص درجة عادية (تكتمل تشرين ' . ((int)substr($h['change_date'], 0, 4) + 1) . ')'; }
            ?>
                <tr class="<?= $isTitul ? '' : 'gr-locked' ?>" style="<?= !$counted ? 'opacity:.55;background:#fbfbfb' : '' ?>">
                    <td style="text-align:center"><span class="text-muted" style="font-weight:700"><?= $seq ?></span></td>
                    <td style="text-align:center">
                        <?php if ($isTitul): ?>
                            <i class="fas fa-lock text-muted" title="درجة دخول الملاك — ثابتة دائماً"></i>
                        <?php else: ?>
                            <input type="checkbox" name="keep[]" value="<?= (int)$h['id'] ?>" <?= $counted ? 'checked' : '' ?> tabindex="-1" style="width:20px;height:20px;cursor:pointer"<?= $pairRow ? ' data-pair="' . (int)$pairRow['id'] . '"' : '' ?>>
                            <?php if ($pairRow): /* النصف الأول (مخفي) يتبع صح السطر الملموم */ ?>
                            <input type="checkbox" name="keep[]" value="<?= (int)$pairRow['id'] ?>" <?= $counted ? 'checked' : '' ?> class="gr-pair-mirror" style="display:none">
                            <?php endif; ?>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php if ($isTitul): ?>
                            <strong><?= formatDate($h['change_date']) ?></strong>
                        <?php else: ?>
                            <input type="date" name="gdate[<?= (int)$h['id'] ?>]" value="<?= e($h['change_date']) ?>" readonly
                                   class="form-control gr-field" style="max-width:145px;padding:4px 6px">
                        <?php endif; ?>
                    </td>
                    <td><span class="badge badge-<?= $rcolor ?>"><?= e($rlabel) ?></span></td>
                    <td style="text-align:center">
                        <?php if ($isTitul || $pairRow): ?>
                            <span class="badge badge-success" <?= $pairRow ? 'title="نصّان: تشرين ' . (int)substr($pairRow['change_date'], 0, 4) . ' + تشرين ' . (int)substr($h['change_date'], 0, 4) . '"' : '' ?>>+<?= $fmtG($amount) ?></span>
                        <?php else: ?>
                            <input type="number" name="gamt[<?= (int)$h['id'] ?>]" value="<?= $fmtGIn($amount) ?>" step="0.5" min="-52" max="52" readonly
                                   class="form-control gr-field" style="max-width:75px;padding:4px 6px;text-align:center;margin:0 auto">
                        <?php endif; ?>
                    </td>
                    <td style="text-align:center"><?= $counted ? '<strong>' . $fmtG($h['grade_after']) . '</strong>' : '<span class="text-muted" title="غير محسوبة">—</span>' ?>
                        <?php if ($counted && !$isTitul && $h['change_date'] > date('Y-m-d')): /* ⏳ تاريخ مستقبلي: لا تدخل الدرجة الحالية ولا الراتب قبل شهرها (جوزف السرّوع 2026-09-10 «عاطيتو 11 درجة بس ما حسبهن») */ ?>
                            <br><small style="color:#b45309;font-weight:700" title="تاريخها لم يحلّ بعد — تُحسب بالراتب ابتداءً من شهرها؛ عدّل التاريخ لتاريخ أقدم إذا بدك تدخل من الآن">⏳ من راتب <?= date('m/Y', strtotime($h['change_date'])) ?></small>
                        <?php endif; ?></td>
                    <td><small><?php
                        // عمود الملاحظة: الأساس القانوني لكل درجة (لكل الحالات) —
                        //  • قانون استثنائي مسمّى (244/102/223/2017=قانون 46): «قانون X — الاسم».
                        //  • درجة استثنائية بلا قانون مسمّى = نظام الأساتذة الجدد 4+4+2 (يشمل دفعات فتح السنة).
                        //  • دخول الملاك: درجة الدخول حسب الشهادة.  • التدرّج العادي: التدرّج الدوري.
                        // نصّ مختصر يرتّب الجدول + التفصيل الكامل يظهر عند مرور الماوس (title)
                        $ref = (string)$h['law_reference'];
                        $rsn = $h['reason'];
                        if ($ref !== '' && isset($lawNames[$ref])) {
                            $li = $lawNames[$ref];
                            $issued = !empty($li['date']) ? ' (صدر بتاريخ ' . formatDate($li['date']) . ')' : '';
                            $noteShort = 'قانون ' . $ref;
                            $noteTxt = 'قانون ' . $ref . $issued . ' — ' . $li['name'];
                        } elseif ($rsn === 'titularization') {
                            $noteShort = 'درجة الدخول حسب الشهادة';
                            $noteTxt = 'درجة الدخول حسب الشهادة — سلسلة الرتب والرواتب (' . $scaleLaw . ') عند دخول الملاك';
                        } elseif ($rsn === 'biennial_promotion' && $pairRow) {
                            $noteShort = 'التدرّج الدوري (تشرين ' . (int)substr($pairRow['change_date'], 0, 4) . ' + تشرين ' . (int)substr($h['change_date'], 0, 4) . ') — ' . $scaleLaw;
                            $noteTxt = 'درجة عادية كاملة كل سنتين (نصفان: ' . formatDate($pairRow['change_date']) . ' و' . formatDate($h['change_date']) . ') — سلسلة الرتب والرواتب (' . $scaleLaw . ')';
                        } elseif ($rsn === 'biennial_promotion') {
                            $noteShort = 'التدرّج الدوري — ' . $scaleLaw;
                            $noteTxt = 'التدرّج الدوري نصف درجة كل سنة — سلسلة الرتب والرواتب (' . $scaleLaw . ')';
                        } elseif ($rsn === 'manual') {
                            $noteShort = $h['notes'] !== '' ? $h['notes'] : 'تعديل يدوي';
                            $noteTxt = $noteShort;
                        } else {
                            // نظام الأساتذة الجدد 4+4+2 = بديل قوانين الدرجات الاستثنائية للمستجدّين (بعد 2/4/2012).
                            $subs = [];
                            foreach (['244','102','223'] as $ln) {
                                if (!isset($lawNames[$ln])) continue;
                                $dt = !empty($lawNames[$ln]['date']) ? ' صادر ' . formatDate($lawNames[$ln]['date']) : '';
                                $subs[] = 'قانون ' . $ln . $dt;
                            }
                            $noteShort = 'نظام الأساتذة الجدد (4+4+2)';
                            $noteTxt = 'درجات الأساتذة الجدد (نظام 4+4+2) — بموجب '
                                     . ($subs ? implode(' · ', $subs) : 'قوانين الدرجات الاستثنائية')
                                     . ' لمن دخل الملاك بعد 2012';
                        }
                        echo '<span title="' . e($noteTxt) . '" style="cursor:help;border-bottom:1px dotted #cbd5e1">' . e($noteShort) . '</span>';
                    ?></small></td>
                    <td style="text-align:center" class="no-print">
                        <?php if ($isTitul): ?>
                            <small class="text-muted">🔒 ثابتة</small>
                        <?php else: ?>
                            <button type="button" class="btn btn-sm btn-warning gr-edit" title="فتح تاريخ ومقدار هذه الدرجة للتعديل">
                                <i class="fas fa-pen"></i> تعديل
                            </button>
                            <button type="submit" class="btn btn-sm btn-success gr-save" disabled
                                    title="اكبس «تعديل» أولاً — ثم «حفظ» يحفظ تغييراتك فوراً ويعيد حساب الراتب">
                                <i class="fas fa-save"></i> حفظ
                            </button>
                            <button type="submit" name="row_delete" value="<?= $pairRow ? (int)$pairRow['id'] . ',' . (int)$h['id'] : (int)$h['id'] ?>" class="btn btn-sm btn-danger"
                                    data-confirm="⚠️ حذف هذه الدرجة نهائياً؟ ستُعاد سلسلة الدرجات وحساب الراتب بدونها.">
                                <i class="fas fa-trash-alt"></i> حذف
                            </button>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>

        <?php
        // 📜 «القوانين لازم يكونوا مكتوبين كمان وتاريخهن حتى نضلّ متذكّرين شو هني» (طلبه 2026-09-10):
        // جدول تذكير ثابت بكل القوانين الاستثنائية (الرقم + تاريخ الصدور + الدرجات + الوصف) مع حالة كل قانون عند هذا الأستاذ.
        $isNewSys = isNewSystemTeacher($emp);
        $grantedByLaw = [];
        foreach ($history as $hh) {
            if ($hh['reason'] === 'titularization' || $hh['reason'] === 'biennial_promotion' || $hh['reason'] === 'manual') continue;
            $k = ($hh['law_reference'] !== null && $hh['law_reference'] !== '') ? (string)$hh['law_reference'] : '4+4+2';
            if ((int)$hh['counted'] === 1) $grantedByLaw[$k] = ($grantedByLaw[$k] ?? 0) + (float)($hh['delta'] ?? ((float)$hh['grade_after'] - (float)$hh['grade_before']));
        }
        $remainingByLaw = [];
        foreach ($grantable as $gb) { $remainingByLaw[(string)$gb['law']['law_number']] = array_sum(array_column($gb['units'], 'delta')); }
        $lawRef = [];
        if ($isNewSys) {
            $lawRef[] = ['num' => 'نظام الأساتذة الجدد (4+4+2)', 'date' => '', 'n' => 10, 'desc' => 'من دخل الملاك بعد 2/4/2012: 4 درجات بكانون الذي يلي الدخول ثم 4 ثم 2، ويُقدَّم تدرّجه سنة — بديل القوانين 244 و102 و223',
                         'status' => isset($grantedByLaw['4+4+2']) ? ('مُعطى: ' . $fmtG($grantedByLaw['4+4+2']) . ' درجة (أعلاه)') : 'لم يُعطَ بعد', 'cls' => isset($grantedByLaw['4+4+2']) ? 'success' : 'warning'];
        }
        foreach ($laws as $L) {
            $ln = (string)$L['law_number'];
            $given = $grantedByLaw[$ln] ?? 0;
            $nFor = lawGradesForEmployee($L, $emp);
            if ($given > 0) { $status = 'مُعطى: ' . $fmtG($given) . ' درجة (أعلاه)'; $cls = 'success'; }
            elseif ($isNewSys && in_array($ln, ['244', '102', '223'], true)) { $status = 'لا ينطبق عليه — بديله نظام 4+4+2'; $cls = 'secondary'; }
            elseif ($nFor <= 0) { $status = 'لا ينطبق عليه'; $cls = 'secondary'; }
            elseif (isset($remainingByLaw[$ln])) { $status = 'بعدها ما أُعطيت (' . $fmtG($remainingByLaw[$ln]) . ' درجة) — تعطيها من اللائحة أدناه'; $cls = 'warning'; }
            else { $status = 'مُعطى'; $cls = 'success'; }
            $lawRef[] = ['num' => 'قانون ' . $ln, 'date' => $L['law_date'], 'n' => $nFor > 0 ? $nFor : (float)$L['grades_count'], 'desc' => $L['description_ar'] ?: $L['description_fr'], 'status' => $status, 'cls' => $cls];
        }
        ?>
        <h4 style="color:var(--primary);margin:18px 0 6px"><i class="fas fa-book"></i> القوانين الاستثنائية — للتذكير (كل قانون برقمه وتاريخه وحالته عند هذا الأستاذ)</h4>
        <table class="table" id="gradeLawsRefTable" style="font-size:12.5px">
            <thead><tr><th style="width:190px">القانون</th><th style="width:110px">تاريخ صدوره</th><th style="text-align:center;width:80px">درجاته</th><th>الوصف</th><th style="width:260px">حالته عند هذا الأستاذ</th></tr></thead>
            <tbody>
            <?php foreach ($lawRef as $lr): ?>
                <tr>
                    <td><strong><?= e($lr['num']) ?></strong></td>
                    <td><?= $lr['date'] ? formatDate($lr['date']) : '<span class="text-muted">—</span>' ?></td>
                    <td style="text-align:center"><span class="badge badge-gold">+<?= $fmtG($lr['n']) ?></span></td>
                    <td><small><?= e($lr['desc']) ?></small></td>
                    <td><span class="badge badge-<?= $lr['cls'] ?>"><?= e($lr['status']) ?></span></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php if (!empty($grantable)): ?>
        <h4 style="color:var(--primary);margin:18px 0 6px"><i class="fas fa-plus-circle"></i> درجات استثنائية بعدها ما أُعطيت (متاحة لهذا الأستاذ)</h4>
        <p class="text-muted" style="font-size:12px;margin:0 0 8px"><strong>كل درجة لحالها.</strong> الشك-مارك فاضي = ما انعطت بعد. كبس الصح واختر تاريخ الإعطاء لكل درجة بدّك ياها فتُضاف وتُحسب.</p>
        <table class="table" id="gradeUnitsTable">
            <thead><tr>
                <th style="text-align:center">إعطاء؟</th><th>القانون / الدرجة</th><th style="text-align:center">مقدارها</th>
                <th>تاريخ الإعطاء</th><th>الوصف</th>
                <th style="text-align:center;width:160px" class="no-print">إجراءات</th>
            </tr></thead>
            <tbody>
            <?php foreach ($grantable as $gb): $law = $gb['law']; $units = $gb['units']; $nU = count($units);
                foreach ($units as $i => $u): $key = $law['law_number'] . '__' . $i; ?>
                <tr class="gr-locked">
                    <td style="text-align:center"><input type="checkbox" name="gunit[]" value="<?= e($key) ?>" tabindex="-1" style="width:20px;height:20px;cursor:pointer"></td>
                    <td><strong>قانون <?= e($law['law_number']) ?></strong> <small class="text-muted">— درجة <?= $i + 1 ?>/<?= $nU ?></small></td>
                    <td style="text-align:center"><span class="badge badge-gold">+<?= $fmtG($u['delta']) ?></span></td>
                    <td><input type="date" name="gudate[<?= e($key) ?>]" value="<?= e($u['date']) ?>" readonly class="form-control gr-field" style="max-width:145px;padding:4px 6px"></td>
                    <td><small><?= e($law['description_ar'] ?: $law['description_fr']) ?></small></td>
                    <td style="text-align:center" class="no-print">
                        <button type="button" class="btn btn-sm btn-warning gr-edit" title="فتح هذه الدرجة (الصح والتاريخ) للإعطاء">
                            <i class="fas fa-pen"></i> تعديل
                        </button>
                        <button type="submit" class="btn btn-sm btn-success gr-save" disabled
                                title="اكبس «تعديل» أولاً — ثم «حفظ» يعطي الدرجة فوراً ويعيد حساب الراتب">
                            <i class="fas fa-save"></i> حفظ
                        </button>
                    </td>
                </tr>
            <?php endforeach; endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>

        <style>
        /* 🔒 كل الصفوف مقفولة افتراضياً: الصحّات لا تُكبس والحقول لا تُكتب حتى «تعديل» على الصفّ نفسه */
        #gradeChecklistForm tr.gr-locked input[type=checkbox]{pointer-events:none;opacity:.45;cursor:default}
        /* الأزرار الثلاثة (تعديل/حفظ/حذف) ظاهرة دائماً قدّام كل درجة (طلبه 2026-09-10) — «حفظ» باهت حتى تُفتح الدرجة بـ«تعديل» */
        #gradeChecklistForm .gr-save[disabled],#gradeChecklistForm .gr-edit[disabled]{opacity:.4;cursor:not-allowed}
        /* زرّ الحفظ الفوري يلفت النظر لمّا يظهر قدّام الشي المتغيّر */
        .gr-pulse{animation:grPulse .9s ease infinite alternate}
        @keyframes grPulse{from{box-shadow:0 0 0 0 rgba(22,163,74,.55)}to{box-shadow:0 0 0 7px rgba(22,163,74,0)}}
        </style>
        <script>
        // 🔒 كل اللائحة مقفولة افتراضياً — «تعديل» يفتح صفّه فقط (الصح + التاريخ + المقدار)،
        // وأوّل ما يتغيّر شيء ينبض زرّ «حفظ» الأخضر بنفس السطر. الحفظ فوري ويحفظ كامل
        // الحالة المعروضة (فلا يضيع تغيير صفّ آخر فتحتَه قبل الكبسة) ثم يُعاد حساب الراتب.
        (function () {
            var f = document.getElementById('gradeChecklistForm');
            if (!f || f.dataset.grInit) return;
            f.dataset.grInit = '1';
            f.addEventListener('click', function (e) {
                var btn = e.target.closest('.gr-edit');
                if (!btn) return;
                e.preventDefault();
                var tr = btn.closest('tr');
                tr.classList.remove('gr-locked');                     // فكّ قفل هذا الصفّ فقط
                tr.querySelectorAll('.gr-field').forEach(function (x) { x.readOnly = false; x.style.background = '#fef9c3'; });
                tr.querySelectorAll('input[type=checkbox]').forEach(function (c) { c.removeAttribute('tabindex'); });
                var sv = tr.querySelector('.gr-save');
                if (sv) sv.disabled = false;                          // «حفظ» يصير فعّالاً (كان باهتاً)
                btn.disabled = true;                                  // «تعديل» يبقى ظاهراً لكن مستهلَكاً لهذا الصفّ
            });
            function reveal(el) {
                var tr = el.closest ? el.closest('tr') : null;
                if (!tr || tr.classList.contains('gr-locked')) return; // الصفوف المقفولة لا تتغيّر أصلاً
                var sv = tr.querySelector('.gr-save');
                if (!sv) return;
                sv.disabled = false;
                sv.classList.add('gr-pulse');
            }
            f.addEventListener('change', function (e) {
                // السطر الملموم (درجة كل سنتين): صحّه يتبعه النصف الأول المخفي
                if (e.target.matches && e.target.matches('input[type=checkbox][data-pair]')) {
                    var m = e.target.closest('td').querySelector('.gr-pair-mirror');
                    if (m) m.checked = e.target.checked;
                }
                reveal(e.target);
            });
            f.addEventListener('input',  function (e) { reveal(e.target); });
        })();
        </script>

        <button type="submit" class="btn btn-primary" data-confirm="حفظ كل التغييرات (المحسوبة؟ + التواريخ + المقادير + الدرجات المُعطاة الجديدة) وإعادة حساب الراتب؟">
            <i class="fas fa-save"></i> حفظ الكل دفعة واحدة
        </button>
        <small class="text-muted d-block mt-1">نفس مفعول زرّ «حفظ» الأخضر الذي يظهر قدّام أي تغيير — الاثنان يحفظان كل ما هو معروض فوراً.</small>
    </form>

    <!-- ➕ إضافة درجة يدوية (خارج القانون، بقرار المستخدم) — نموذج مستقلّ -->
    <form method="POST" class="lockedit" action="<?= BASE_URL ?>pages/grades.php?employee_id=<?= (int)$emp['id'] ?>"
          style="margin-top:16px;padding:14px;border:1px dashed #cbd5e1;border-radius:10px;background:#f8fafc">
        <?= csrfField() ?>
        <input type="hidden" name="manual_add" value="1">
        <input type="hidden" name="return_to" value="<?= e($returnTo) ?>">
        <input type="hidden" name="return_url" value="<?= e($_SERVER['REQUEST_URI'] ?? '') ?>">
        <h4 style="margin:0 0 4px;color:var(--primary)"><i class="fas fa-plus-circle"></i> أضف درجة يدوية (بقرارك، خارج القانون)</h4>
        <p class="text-muted" style="font-size:12px;margin:0 0 10px">
            درجة تحطّها انت بمقدار وتاريخ من اختيارك (تشرين 1/10 أو كانون 1/1 أو أي تاريخ). <strong style="color:#b45309">انتبه: تاريخ بعد اليوم = تُحسب بالراتب من شهرها فقط (تظهر ⏳)</strong>؛ إذا بدّك تدخل من الآن اختر تاريخاً أقدم. بمجرّد الحفظ
            <strong>تُضاف فوراً لأساس الراتب ويتدرّج الراتب من بعدها تلقائياً</strong>، وتقدر تشيلها لاحقاً بالشك-مارك.
        </p>
        <div style="display:flex;gap:10px;flex-wrap:wrap;align-items:flex-end">
            <div class="form-group mb-0">
                <label class="form-label" style="font-size:12px">مقدار الدرجة</label>
                <input type="number" name="manual_amount" value="1" step="0.5" min="0.5" max="52" class="form-control" style="max-width:110px" required>
            </div>
            <div class="form-group mb-0">
                <label class="form-label" style="font-size:12px">التاريخ</label>
                <input type="date" name="manual_date" value="<?= ((int)date('n') >= 10 ? date('Y') : date('Y') - 1) ?>-10-01" class="form-control" style="max-width:170px" required>
            </div>
            <div class="form-group mb-0" style="flex:1;min-width:160px">
                <label class="form-label" style="font-size:12px">ملاحظة (اختياري)</label>
                <input type="text" name="manual_note" class="form-control" placeholder="سبب الدرجة (اختياري)">
            </div>
            <button type="submit" class="btn btn-gold" data-confirm="إضافة درجة يدوية بهذا المقدار والتاريخ، وإعادة حساب الراتب؟">
                <i class="fas fa-plus"></i> أضف الدرجة
            </button>
        </div>
    </form>
    <?php
}

/**
 * رابط «الرجوع لنفس الصفحة اللي كنت فيها» بوضع عرض المستند (doc-view).
 * يلتقط مرجع الدخول أول ما يُفتح التقرير/النموذج ويحفظه بالجلسة، فيبقى زرّ الرجوع
 * يعيد المستخدم لصفحته الأصلية حتى لو غيّر الفلاتر (شهر/سنة/مدارس) داخل التقرير.
 * تغيير الفلاتر لا يغيّر «هوية المستند» (الصفحة + report/form) فلا يُلتقط كمرجع.
 */
function docBackUrl(string $fallback = ''): string {
    $fallback = $fallback !== '' ? $fallback : BASE_URL . 'pages/reports.php';
    $ref  = $_SERVER['HTTP_REFERER'] ?? '';
    $host = $_SERVER['HTTP_HOST'] ?? '';
    $self = basename((string)parse_url($_SERVER['PHP_SELF'] ?? '', PHP_URL_PATH));
    $docId = (string)($_GET['report'] ?? ($_GET['form'] ?? ''));
    if ($ref !== '' && $host !== '' && strpos($ref, '//' . $host . '/') !== false) {
        $sameDoc = $self !== '' && strpos($ref, $self) !== false
                 && ($docId === '' || strpos($ref, $docId) !== false);
        if (!$sameDoc) $_SESSION['doc_back'] = $ref;
    }
    return $_SESSION['doc_back'] ?? $fallback;
}

/**
 * 🧮 شفاء ذاتي مرّة واحدة (2026-08-28): تيا نخلة (البشارة) — أجرها الإضافي كان رقماً جامداً
 * غلطاً (48,060,000 = 540$×سعر قديم 89,000) والصحيح «نسبة مئوية 45٪» بقاعدة المستخدم
 * (÷1500 ← نسبة ← داون دولار ← سعر السوق ← داون للمليون) متل كل رفقاتها بالبشارة،
 * فتتحرّك مع درجتها تلقائياً (تشرين 47م → كانون 54م). يعمل بالاسم لا بالرقم (داتا الأونلاين).
 */
function healTiaPercentPrime20260828() {
    try {
        if (getSetting('heal_tia_percent_20260828', '') !== '') return;
        $db = getDB();
        $sid = $db->query("SELECT id FROM schools WHERE name_ar LIKE 'مدرسة سيدة البشارة%' AND is_deleted=0 LIMIT 1")->fetchColumn();
        if (!$sid) return;
        $emp = $db->prepare("SELECT id FROM employees WHERE school_id=? AND is_deleted=0
            AND first_name_ar='تيا' AND last_name_ar='نخلة' AND employee_type='enseignant_titulaire' LIMIT 1");
        $emp->execute([(int)$sid]);
        $eid = (int)$emp->fetchColumn();
        if (!$eid) { setSetting('heal_tia_percent_20260828', 'skip: not found'); return; }
        $b = $db->prepare("SELECT id, value_type, amount FROM employee_bonuses
            WHERE employee_id=? AND bonus_type='prime_fixe' AND school_year='2025-2026' AND is_active=1 LIMIT 1");
        $b->execute([$eid]);
        $row = $b->fetch();
        $log = 'emp=' . $eid;
        if ($row && !($row['value_type'] === 'percent' && (float)$row['amount'] === 45.0)) {
            setSetting('bk_tia_prime_20260828', json_encode(['bonus_id' => $row['id'], 'old_type' => $row['value_type'], 'old_amount' => $row['amount']]));
            $db->prepare("UPDATE employee_bonuses SET value_type='percent', amount=45, currency='LBP' WHERE id=?")->execute([$row['id']]);
            require_once __DIR__ . '/payroll_calculator.php';
            $n = recalcEmployeeYear($eid, '2025-2026');
            $log .= ' updated bonus=' . $row['id'] . ' recalc=' . $n;
        } else {
            $log .= $row ? ' already percent' : ' no prime row';
        }
        setSetting('heal_tia_percent_20260828', 'done: ' . $log);
    } catch (Throwable $e) {
        try { setSetting('heal_tia_percent_20260828', 'err: ' . mb_substr($e->getMessage(), 0, 180)); } catch (Throwable $e2) {}
    }
}

/**
 * 🧮 نسخة مشخِّصة (2026-08-28 ب): أونلاين طلع إضافي تيا 0 بعد الشفاء الأول — هذه النسخة
 * تقرأ حالتها الفعلية (بند العلاوة + سعر الصرف + ناتج القاعدة + شهر تشرين المخزّن)،
 * وإن كان المخزّن لا يطابق القاعدة تعيد الحساب (احتمال opcache قديم لحظة الشفاء الأول)
 * وتسجّل كل شيء نصاً بالفلاغ ليُقرأ من بطاقة «حالة الشفاءات» بصفحة فحص الصحة.
 */
function healTiaPercent2_20260828() {
    try {
        if (getSetting('heal_tia_percent2_20260828', '') !== '') return;
        $db = getDB();
        $sid = $db->query("SELECT id FROM schools WHERE name_ar LIKE 'مدرسة سيدة البشارة%' AND is_deleted=0 LIMIT 1")->fetchColumn();
        if (!$sid) { setSetting('heal_tia_percent2_20260828', 'skip: no school'); return; }
        $emp = $db->prepare("SELECT id FROM employees WHERE school_id=? AND is_deleted=0
            AND first_name_ar='تيا' AND last_name_ar='نخلة' AND employee_type='enseignant_titulaire' LIMIT 1");
        $emp->execute([(int)$sid]);
        $eid = (int)$emp->fetchColumn();
        if (!$eid) { setSetting('heal_tia_percent2_20260828', 'skip: no emp'); return; }
        $b = $db->prepare("SELECT id, value_type, amount, currency, school_year, is_active FROM employee_bonuses
            WHERE employee_id=? AND bonus_type='prime_fixe' ORDER BY is_active DESC, id DESC LIMIT 1");
        $b->execute([$eid]);
        $row = $b->fetch(PDO::FETCH_ASSOC) ?: [];
        $rate = getExchangeRate(10, 2025);
        $test = function_exists('bonusPercentLbp') ? bonusPercentLbp(45, 1755000, $rate) : -1;
        $m10 = (int)$db->query("SELECT prime_fixe_lbp FROM monthly_salaries WHERE employee_id=$eid AND month=10 AND year=2025 LIMIT 1")->fetchColumn();
        $log = 'emp=' . $eid . ' bonus=' . json_encode($row) . ' rate10/2025=' . $rate . ' ruleTest=' . $test . ' storedOct=' . $m10;
        if (($row['value_type'] ?? '') === 'percent' && (float)($row['amount'] ?? 0) === 45.0 && $test > 0 && $m10 !== (int)$test) {
            require_once __DIR__ . '/payroll_calculator.php';
            $n = recalcEmployeeYear($eid, '2025-2026');
            $m10b = (int)$db->query("SELECT prime_fixe_lbp FROM monthly_salaries WHERE employee_id=$eid AND month=10 AND year=2025 LIMIT 1")->fetchColumn();
            $log .= ' | re-recalc=' . $n . ' afterOct=' . $m10b;
        }
        setSetting('heal_tia_percent2_20260828', $log);
    } catch (Throwable $e) {
        try { setSetting('heal_tia_percent2_20260828', 'err: ' . mb_substr($e->getMessage(), 0, 200)); } catch (Throwable $e2) {}
    }
}

/**
 * 🧮 النسخة الثالثة الحاسمة (2026-08-28 ج): التشخيص الأونلاين بيّن أن تيا نخلة بلا بند
 * prime_fixe إطلاقاً أونلاين (bonus=[] وأشهرها المخزّنة بإضافي 0) — النسختان السابقتان
 * تعدّلان بنداً موجوداً فقط. هذه تخلق البند إن غاب (نسبة 45٪ بقاعدة ÷1500، 2025-2026)
 * أو توحّده إن وُجد، ثم تعيد حساب سنتها، وتسجّل قبل/بعد بالفلاغ.
 */
function healTiaPercent3_20260828() {
    try {
        if (getSetting('heal_tia_percent3_20260828', '') !== '') return;
        $db = getDB();
        $sid = $db->query("SELECT id FROM schools WHERE name_ar LIKE 'مدرسة سيدة البشارة%' AND is_deleted=0 LIMIT 1")->fetchColumn();
        if (!$sid) { setSetting('heal_tia_percent3_20260828', 'skip: no school'); return; }
        $emp = $db->prepare("SELECT id FROM employees WHERE school_id=? AND is_deleted=0
            AND first_name_ar='تيا' AND last_name_ar='نخلة' AND employee_type='enseignant_titulaire' LIMIT 1");
        $emp->execute([(int)$sid]);
        $eid = (int)$emp->fetchColumn();
        if (!$eid) { setSetting('heal_tia_percent3_20260828', 'skip: no emp'); return; }
        $before = (int)$db->query("SELECT prime_fixe_lbp FROM monthly_salaries WHERE employee_id=$eid AND month=10 AND year=2025 LIMIT 1")->fetchColumn();
        $b = $db->prepare("SELECT id FROM employee_bonuses WHERE employee_id=? AND bonus_type='prime_fixe' AND school_year='2025-2026' AND is_active=1 LIMIT 1");
        $b->execute([$eid]);
        $bid = (int)$b->fetchColumn();
        if ($bid) {
            $db->prepare("UPDATE employee_bonuses SET value_type='percent', amount=45, currency='LBP' WHERE id=?")->execute([$bid]);
            $act = 'updated ' . $bid;
        } else {
            $db->prepare("INSERT INTO employee_bonuses (employee_id, bonus_type, period_number, school_year,
                amount, value_type, currency, start_month, end_month, is_active)
                VALUES (?, 'prime_fixe', 1, '2025-2026', 45, 'percent', 'LBP', NULL, NULL, 1)")->execute([$eid]);
            $act = 'inserted ' . $db->lastInsertId();
        }
        require_once __DIR__ . '/payroll_calculator.php';
        $n = recalcEmployeeYear($eid, '2025-2026');
        $oct = (int)$db->query("SELECT prime_fixe_lbp FROM monthly_salaries WHERE employee_id=$eid AND month=10 AND year=2025 LIMIT 1")->fetchColumn();
        $jan = (int)$db->query("SELECT prime_fixe_lbp FROM monthly_salaries WHERE employee_id=$eid AND month=1 AND year=2026 LIMIT 1")->fetchColumn();
        setSetting('heal_tia_percent3_20260828', "done: emp=$eid $act recalc=$n beforeOct=$before oct=$oct jan=$jan");
    } catch (Throwable $e) {
        try { setSetting('heal_tia_percent3_20260828', 'err: ' . mb_substr($e->getMessage(), 0, 200)); } catch (Throwable $e2) {}
    }
}

/**
 * 🧮⚖️ «طبق القانون على كل البرنامج وعلى الجميع» (أمره 2026-08-28):
 * كل بند «أجر إضافي» مبلغاً ثابتاً (سنة كاملة، فعّال) يُحوَّل لنسبة مئوية بقاعدة ÷1500 —
 * **النسبة تُستنتَج بحيث تُطلِّع رقمه المخزّن نفسه بالضبط** (لا تغيير باليوم الحاضر؛
 * ومن الآن يتحرّك مع الأساس/الدرجة كقانون تيا). الغامض بين نسبتين يُرجَّح لنسبة مدرسته
 * الغالبة (عبرا 65٪، النجاة 55٪، البشارة 45٪...). من لا نسبة نظيفة له (اتفاق خاص) يُترَك
 * مبلغاً ويُدرَج بتقرير الاستثناءات بالفلاغ. المؤرّخة بفترات والبلا أساس تُترَك.
 * دفعات (batch) لئلا يطول الطلب أونلاين + نسخ احتياطية (بونص + أشهر المعنيين).
 */
function percentLawMatchSet(float $stored, float $bpe, float $rate): array {
    $set = [];
    if ($stored <= 0 || $bpe <= 0 || $rate <= 0) return $set;
    for ($p = 10; $p <= 1200; $p += 5) { // 1.0٪ .. 120.0٪ خطوة 0.5
        $pct = $p / 10.0; // float دائماً (كان 450/10 يطلع int فتفشل المطابقة الصارمة مع 45.0)
        if (bonusPercentLbp($pct, $bpe, $rate) == $stored) $set[] = (float)$pct;
    }
    return $set;
}
/**
 * 🧮 «طبّق النسبة المئوية اللي بتطلع صح» (أمره 2026-09-03 بعد جدول الاستثناءات الـ34 أونلاين):
 * لكل أستاذ ملاك ما زال «مبلغاً ثابتاً» بمدرسة لها نسبة موحّدة، نختار النسبة التي تُخرج رقمه صحيحاً:
 *   ① إذا نسبة مدرسته تعطي رقمه بفرق < 5 ملايين (فراطات قديمة، والقاعدة داون) → نسبة المدرسة (70,060,000 ← 65٪ = 68,000,000)
 *   ② وإلا (اتفاق خاص: الياس عطاالله 129,610,000...) → أقرب نسبة (خطوة 0.5٪) تُخرج رقمه الحالي — فلا يتغيّر راتبه فعلياً
 * المدارس بلا نسبة (كوليج مكسيموس) والمتعاقدون والمؤرّخة بفترات لا تُمسّ («إذا حاطين هني المبلغ بيبقى»)،
 * والمحميّتان ريتا مارون وماريا الياس حليحل (سلفة موثّقة) لا تُمسّان.
 * $dry = true يرجع الخطّة فقط بلا أي كتابة (تُستعمل للمعاينة وبفحص regression).
 */
function choosePercentLawOwn($db, $sy = '2025-2026', $dry = true) {
    $plan = []; $skips = []; $schools = [];
    $cand = $db->query("
        SELECT b.id bid, b.employee_id, b.amount, e.school_id,
               CONCAT(e.first_name_ar,' ',COALESCE(e.father_name_ar,''),' ',e.last_name_ar) nm,
               (SELECT ms.base_plus_echelon_lbp FROM monthly_salaries ms WHERE ms.employee_id=b.employee_id AND ms.school_year='$sy' ORDER BY ms.year, ms.month LIMIT 1) bpe,
               (SELECT ms.exchange_rate FROM monthly_salaries ms WHERE ms.employee_id=b.employee_id AND ms.school_year='$sy' ORDER BY ms.year, ms.month LIMIT 1) rate
        FROM employee_bonuses b JOIN employees e ON e.id=b.employee_id AND e.is_deleted=0 AND e.status='actif'
        WHERE b.bonus_type='prime_fixe' AND b.is_active=1 AND b.value_type='amount' AND b.currency='LBP'
          AND e.employee_type='enseignant_titulaire'
          -- 🎓 (2026-09-13) المرسَّم بالملاك من سنة لاحقة (cadre_from_sy): سنوات تعاقده لا تُمسّ — مبلغه الثابت بسنة التعاقد يبقى (مريانا سالم موسى 59م بـ2025-2026، ملاك من 2026-2027)
          AND (e.cadre_from_sy IS NULL OR e.cadre_from_sy = '' OR e.cadre_from_sy <= '$sy')
          AND b.start_month IS NULL AND b.end_month IS NULL
          AND (b.school_year IS NULL OR b.school_year='$sy')
          AND NOT (e.first_name_ar LIKE 'ريتا%' AND e.father_name_ar LIKE 'مارون%' AND e.last_name_ar LIKE '%حليحل%')
          AND NOT (e.first_name_ar LIKE 'ماريا%' AND e.father_name_ar LIKE 'الياس%' AND e.last_name_ar LIKE '%حليحل%')
        ORDER BY e.school_id, b.employee_id")->fetchAll(PDO::FETCH_ASSOC);
    // النسبة الغالبة لكل مدرسة من بنود النسبة الحالية لملاكها (≥5 أساتذة)
    $freq = [];
    foreach ($db->query("SELECT e.school_id, b.amount pct, COUNT(DISTINCT b.employee_id) n
        FROM employee_bonuses b JOIN employees e ON e.id=b.employee_id AND e.is_deleted=0 AND e.status='actif'
        WHERE b.bonus_type='prime_fixe' AND b.is_active=1 AND b.value_type='percent'
          AND e.employee_type='enseignant_titulaire' AND (b.school_year IS NULL OR b.school_year='$sy')
          AND (e.cadre_from_sy IS NULL OR e.cadre_from_sy = '' OR e.cadre_from_sy <= '$sy')
        GROUP BY e.school_id, b.amount") as $pr) {
        $freq[$pr['school_id']][(string)(float)$pr['pct']] = ($freq[$pr['school_id']][(string)(float)$pr['pct']] ?? 0) + (int)$pr['n'];
    }
    foreach ($freq as $sidK => $m) { arsort($m); $top = array_key_first($m); if ((int)$m[$top] >= 5) $schools[$sidK] = ['dom' => (float)$top, 'n' => (int)$m[$top]]; }
    foreach ($cand as $c) {
        $sid = (int)$c['school_id']; $amount = (float)$c['amount']; $bpe = (float)$c['bpe']; $rate = (float)$c['rate'];
        if (!isset($schools[$sid])) { $skips[] = $c['nm'] . ' (مدرسة بلا نسبة)'; continue; }
        if ($bpe <= 0 || $rate <= 0 || $amount <= 0) { $skips[] = $c['nm'] . ' (بلا أساس/سعر)'; continue; }
        $dom = $schools[$sid]['dom'];
        $lawDom = bonusPercentLbp($dom, $bpe, $rate);
        if (abs($lawDom - $amount) < 5000000) { $pct = $dom; $law = $lawDom; $why = 'نسبة المدرسة (فرق فراطات)'; }
        else {
            $best = null; $bestD = null;
            for ($p = 10; $p <= 2000; $p += 5) { // 1٪..200٪ خطوة 0.5
                $pp = $p / 10.0; $v = bonusPercentLbp($pp, $bpe, $rate); $d = abs($v - $amount);
                // الأقرب لرقمه؛ عند التساوي: النسبة الصحيحة (بلا نصف) ثم الأقرب لنسبة المدرسة
                if ($best === null || $d < $bestD || ($d == $bestD && (fmod($pp, 1.0) == 0 && fmod($best, 1.0) != 0))) { $best = $pp; $bestD = $d; }
            }
            $pct = $best; $law = bonusPercentLbp($best, $bpe, $rate); $why = 'نسبته الخاصة (اتفاق خاص)';
        }
        $plan[] = ['bid' => (int)$c['bid'], 'eid' => (int)$c['employee_id'], 'nm' => $c['nm'], 'sid' => $sid, 'amount' => (int)$amount, 'pct' => $pct, 'law' => (int)$law, 'why' => $why];
    }
    return ['plan' => $plan, 'skips' => $skips, 'schools' => $schools];
}

/**
 * 📜 تصحيح جدول السلسلة 2017 (الجدول رقم 17 بالجريدة الرسمية العدد 37 — 21/8/2017، صفحة 3019) — اكتشفه المستخدم 2026-09-03
 * (مريم ريشا/النجاة، تشرين 2026: «حاطتلها قيمة الدرجة 145,000 وما في قيمة درجة هالقد بالقانون»):
 * الجدول المخزّن كان فيه ثلاث غلطات بـ5,000 ل.ل: الدرجة 47 = 4,470,000 (الصح 4,475,000)، 49 = 4,770,000 (4,775,000)، 50 = 4,920,000 (4,925,000)،
 * وقيم الدرجات 47-51 كلها 150,000 بالقانون (كانت 145/155/145/150/155). يصحّح الجدول ويعيد حساب سنتَي 2025-2026 و2026-2027 لمن درجته ≥ 46.5
 * (السنوات القديمة المنقولة لا تُمسّ). مرّة واحدة (فلاغ heal_scale47_20260903).
 */
/** 🔴 (2026-11-15) قراره «نعم»: ألغى قرار 2026-09-04 («الصافي داون للألف») — الصافي بالليرة كما هو = الإجمالي − مجموع المحسومات،
 *  بكل البرنامج وكل السنين بلا استثناء (كبرنامجه القديم: 51,934,772 لا 51,934,000). الشفاء: كل صفّ صافيه منزَّل (الفرق 1..999)
 *  يرجع صافيه = الإجمالي − المحسومات، والمستحق = الصافي + العائلي + النقل، ومرآتا الدولار. المحسومات والبنود الأخرى لا تُمسّ.
 *  نسخة للصفوف المتأثّرة بـ _ms_bk_netexact1115 قبل التعديل. مرّة واحدة (فلاغ heal_net_exact_20261115).
 *  (الشفاء القديم healNetFloor1000_20260904 أُزيل — كان ينزّل للألف.) */
function healNetExact_20261115() {
    static $done = false; if ($done) return; $done = true;
    try {
        if (strpos((string)getSetting('heal_net_exact_20261115', ''), 'done') === 0) return;
        $db = getDB();
        $where = "((base_plus_echelon_lbp + extra_lbp + prime_fixe_lbp + aide_complementaire_lbp) - total_retenues_lbp - net_salary_lbp) BETWEEN 1 AND 999";
        $n = (int)$db->query("SELECT COUNT(*) FROM monthly_salaries WHERE $where")->fetchColumn();
        if ($n > 0) {
            $db->exec("CREATE TABLE IF NOT EXISTS _ms_bk_netexact1115 LIKE monthly_salaries");
            if (!(int)$db->query("SELECT COUNT(*) FROM _ms_bk_netexact1115")->fetchColumn()) {
                $db->exec("INSERT INTO _ms_bk_netexact1115 SELECT * FROM monthly_salaries WHERE $where");
            }
            // MySQL يقيّم التعيينات بالترتيب ⇒ المستحق والدولار يُبنيان على الصافي الجديد
            $db->exec("UPDATE monthly_salaries SET
                    net_salary_lbp = (base_plus_echelon_lbp + extra_lbp + prime_fixe_lbp + aide_complementaire_lbp) - total_retenues_lbp,
                    total_due_lbp  = net_salary_lbp + COALESCE(family_allowance_lbp, 0) + COALESCE(transport_lbp, 0),
                    net_salary_usd = IF(exchange_rate > 0, ROUND(net_salary_lbp / exchange_rate, 2), net_salary_usd),
                    total_due_usd  = IF(exchange_rate > 0, ROUND(total_due_lbp / exchange_rate, 2), total_due_usd)
                WHERE $where");
        }
        setSetting('heal_net_exact_20261115', 'done: rows=' . $n . ' @' . date('Y-m-d H:i'));
    } catch (Throwable $ex) {
        try { setSetting('heal_net_exact_20261115', 'err: ' . mb_substr($ex->getMessage(), 0, 200)); } catch (Throwable $e2) {}
    }
}
function healScale47_20260903() {
    try {
        if (strpos((string)getSetting('heal_scale47_20260903', ''), 'done') === 0) return;
        $db = getDB();
        require_once __DIR__ . '/payroll_calculator.php';
        $fix = [47 => [4475000, 150000], 48 => [4625000, 150000], 49 => [4775000, 150000], 50 => [4925000, 150000], 51 => [5075000, 150000], 52 => [5245000, 170000]];
        $changed = [];
        foreach ($fix as $g => [$sal, $val]) {
            $cur = $db->query("SELECT new_salary_2017, new_grade_value FROM salary_scale_2017 WHERE grade = $g AND version_id = 1")->fetch(PDO::FETCH_ASSOC);
            if (!$cur) continue;
            if ((int)$cur['new_salary_2017'] !== $sal || (int)$cur['new_grade_value'] !== $val) {
                $db->prepare("UPDATE salary_scale_2017 SET new_salary_2017 = ?, new_grade_value = ? WHERE grade = ? AND version_id = 1")->execute([$sal, $val, $g]);
                $changed[] = "$g:{$cur['new_salary_2017']}→$sal/{$cur['new_grade_value']}→$val";
            }
        }
        // إعادة حساب من تطاله الدرجات المصحَّحة بالسنتين الجارية والجاية
        $emps = $db->query("SELECT DISTINCT e.id FROM employees e WHERE e.is_deleted = 0 AND e.employee_type = 'enseignant_titulaire'
            AND (e.current_grade >= 46.5 OR EXISTS (SELECT 1 FROM monthly_salaries ms WHERE ms.employee_id = e.id AND ms.grade_at_month >= 47 AND ms.school_year IN ('2025-2026','2026-2027')))")->fetchAll(PDO::FETCH_COLUMN);
        $n = 0;
        foreach ($emps as $eid) {
            $eid = (int)$eid;
            foreach (['2025-2026', '2026-2027'] as $sy) {
                if ((int)$db->query("SELECT COUNT(*) FROM monthly_salaries WHERE employee_id = $eid AND school_year = '$sy'")->fetchColumn()) { recalcEmployeeYear($eid, $sy); $n++; }
            }
        }
        setSetting('heal_scale47_20260903', 'done: fixed=' . count($changed) . ' [' . implode('؛ ', $changed) . '] recalc=' . $n . ' emps=' . count($emps));
    } catch (Throwable $e) {
        try { setSetting('heal_scale47_20260903', 'err: ' . mb_substr($e->getMessage(), 0, 200)); } catch (Throwable $e2) {}
    }
}
/**
 * ⚖️ قانون تقاسم تنزيل الأولاد (2026-09-10): من أشهره مخزّنة قبل نشر القانون وهو «متزوج + أولاد + الزوج يعمل +
 * تنزيل الأولاد نعم» كانت ضريبته محسوبة بحصة الأولاد كاملة (جوزيف حليحل أونلاين: 2,978,081 بدل 3,240,581 = كشفه
 * القديم) — إعادة حساب سنواته المخزّنة 2025-2026/2026-2027 مرّة واحدة بالمعادلة الجديدة.
 */
function healChildrenSplit20260910() {
    try {
        if (strpos((string)getSetting('heal_children_split_20260910', ''), 'done') === 0) return;
        $db = getDB();
        require_once __DIR__ . '/payroll_calculator.php';
        $emps = $db->query("SELECT e.id, CONCAT(COALESCE(NULLIF(e.first_name_ar,''),e.first_name_fr),' ',COALESCE(NULLIF(e.last_name_ar,''),e.last_name_fr)) nm
            FROM employees e WHERE e.is_deleted = 0 AND COALESCE(e.tax_subject,1) = 1 AND COALESCE(e.apply_family_deduction,1) = 1
              AND e.social_status LIKE 'marie%' AND e.social_status NOT LIKE '%sans_enfants' AND COALESCE(e.grant_children_addition,0) = 1
              AND (COALESCE(e.spouse_works,0) = 1 OR (e.spouse_work_start_date IS NOT NULL AND e.spouse_work_start_date >= '1900-01-01' AND e.spouse_work_start_date <= CURDATE()))")->fetchAll(PDO::FETCH_ASSOC);
        $n = 0; $names = [];
        foreach ($emps as $e) {
            $eid = (int)$e['id']; $did = false;
            foreach (['2025-2026', '2026-2027'] as $sy) {
                if ((int)$db->query("SELECT COUNT(*) FROM monthly_salaries WHERE employee_id = $eid AND school_year = '$sy'")->fetchColumn()) { recalcEmployeeYear($eid, $sy); $n++; $did = true; }
            }
            if ($did) $names[] = $e['nm'] . ' #' . $eid;
        }
        setSetting('heal_children_split_20260910', 'done: emps=' . count($names) . ' years=' . $n . ' [' . implode('؛ ', array_slice($names, 0, 40)) . '] @' . date('Y-m-d H:i'));
        if ($names) logAudit('heal_children_split_20260910', 'monthly_salaries', 0, null, ['emps' => $names, 'years' => $n]);
    } catch (Throwable $e) {
        try { setSetting('heal_children_split_20260910', 'err: ' . mb_substr($e->getMessage(), 0, 200)); } catch (Throwable $e2) {}
    }
}
/**
 * 👨‍👩‍👧 شفاء مرّة واحدة (2026-09-20): من له مبلغ تعويض عائلي بملفه بلا «من شهر» (أُدخل قبل التأريخ — طانيوس طنوس أونلاين)
 * يأخذ البداية الافتراضية = أوّل شهر غير مدفوع (لا يُعدَّل شهر مدفوع، وتعويضه المنقول القديم من البرنامج السابق —
 * 2024-2025 عند طانيوس — يبقى تاريخاً كما هو) ثم تُعاد حساب سنواته المعروضة/الجارية/اللاحقة فيظهر التعويض
 * بالبطاقة السنوية وكل الكشوف (مسار المنقولين صار يركّب التعويض). المستخدم يرى التاريخ بملفه ويغيّره متى شاء.
 */
function healFamilyAllowanceFrom20260920() {
    try {
        if (strpos((string)getSetting('heal_family_allowance_from_20260920', ''), 'done') === 0) return;
        ensureFamilyAllowanceDateColumns();
        $db = getDB();
        require_once __DIR__ . '/payroll_calculator.php';
        $emps = $db->query("SELECT e.id, CONCAT(COALESCE(NULLIF(e.first_name_ar,''),e.first_name_fr),' ',COALESCE(NULLIF(e.last_name_ar,''),e.last_name_fr)) nm
            FROM employees e WHERE e.is_deleted = 0 AND e.family_allowance_spouse_from IS NULL AND e.family_allowance_children_from IS NULL
              AND (COALESCE(e.family_allowance_spouse_lbp,0) > 0 OR COALESCE(e.family_allowance_children_lbp,0) > 0)")->fetchAll(PDO::FETCH_ASSOC);
        $names = [];
        foreach ($emps as $e) {
            $eid = (int)$e['id'];
            $from = defaultFamilyAllowanceFrom($eid, $db);
            $db->prepare("UPDATE employees SET family_allowance_from = ?, family_allowance_spouse_from = ?, family_allowance_children_from = ? WHERE id = ?")->execute([$from, $from, $from, $eid]);
            $n = 0;
            try { $n = (int)recalcEmployeeYear($eid); } catch (Throwable $ex) {}
            $names[] = $e['nm'] . ' #' . $eid . ' من ' . substr($from, 0, 7) . ' (' . $n . ' شهراً)';
        }
        setSetting('heal_family_allowance_from_20260920', 'done: emps=' . count($names) . ' [' . implode('؛ ', array_slice($names, 0, 40)) . '] @' . date('Y-m-d H:i'));
        if ($names) logAudit('heal_family_allowance_from_20260920', 'employees', 0, null, ['emps' => $names]);
    } catch (Throwable $e) {
        try { setSetting('heal_family_allowance_from_20260920', 'err: ' . mb_substr($e->getMessage(), 0, 200)); } catch (Throwable $e2) {}
    }
}
/**
 * 📅 شفاء مرّة واحدة (2026-09-20): منقولون بلا إعداد ملفهم «12 شهراً» وسنتهم الجارية/اللاحقة مخزّنة بأقلّ من أشهرها (انفتحت بـ10)
 * ⇒ recalcEmployeeYear (يستكمل الأشهر الناقصة بعد آخر شهر ثم يركّب ما بالملف). طانيوس طنّوس/عبرا: آب وأيلول 2027.
 */
function healCarriedMissingMonths20260920() {
    try {
        if (strpos((string)getSetting('heal_carried_missing_months_20260920', ''), 'done') === 0) return;
        $db = getDB();
        require_once __DIR__ . '/payroll_calculator.php';
        $cur = currentSchoolYear();
        $emps = $db->query("SELECT e.*, ms.school_year sy, COUNT(*) n FROM employees e JOIN monthly_salaries ms ON ms.employee_id = e.id AND COALESCE(ms.is_indemnity_month,0) = 0
            WHERE e.is_deleted = 0 AND COALESCE(e.payment_months_per_year,10) <> 10 AND ms.school_year >= " . $db->quote($cur) . "
            GROUP BY e.id, ms.school_year HAVING n < 12")->fetchAll(PDO::FETCH_ASSOC);
        $names = [];
        foreach ($emps as $e) {
            if (salaryEngineAllowed($e, $db)) continue; // المُعَدّ يحسبه المحرّك أصلاً
            $k = 0;
            try { $k = (int)fillCarriedMissingMonths((int)$e['id'], (string)$e['sy']); if ($k) recalcEmployeeYear((int)$e['id'], (string)$e['sy']); } catch (Throwable $ex) {}
            if ($k) $names[] = trim(($e['first_name_ar'] ?: $e['first_name_fr']) . ' ' . ($e['last_name_ar'] ?: $e['last_name_fr'])) . ' #' . $e['id'] . ' ' . $e['sy'] . ' (+' . $k . ')';
        }
        setSetting('heal_carried_missing_months_20260920', 'done: emps=' . count($names) . ' [' . implode('؛ ', array_slice($names, 0, 40)) . '] @' . date('Y-m-d H:i'));
        if ($names) logAudit('heal_carried_missing_months_20260920', 'monthly_salaries', 0, null, ['emps' => $names]);
    } catch (Throwable $e) {
        try { setSetting('heal_carried_missing_months_20260920', 'err: ' . mb_substr($e->getMessage(), 0, 200)); } catch (Throwable $e2) {}
    }
}
/**
 * 📆 (2026-09-20 «السنة الدراسية من ت1 لغاية أيلول لازم تطبّق تلقائياً على الجميع أساتذة مع موظفين — إذا بدّي أعطي حدا لتاريخ
 * محدّد بفوت على ملفه وبغيّر»): الخطوة ١ مرّة واحدة: كل موظف/أستاذ فاعل على 12 شهراً. الخطوة ٢ بدفعات (25 لكل فتحة صفحة):
 * من له بالسنة الجارية أو اللاحقة أقلّ من 12 شهراً مخزّناً تُستكمَل أشهره بالمسار الآمن recalcEmployeeYear (المُعَدّ بالمحرّك،
 * المنقول نسخةً عن آخر شهر) — السنين السابقة لا تُمسّ، والمقفولة محمية أصلاً.
 */
/**
 * 📅👶 شفاء تدريجي مرّة واحدة (10/12/2026 — «اشتغل واللي عندو ولاد حطلو من 1/1/2027»):
 *  ١) كل من وضعه العائلي فيه أولاد أو له أولاد مؤرَّخون وبلا «من شهر» ⇒ family_deduction_from = 2027-01-01.
 *  ٢) دفعات 25: إعادة احتساب سنته الجارية وما بعدها (الأشهر المدفوعة والسنين المقفلة لا تُمسّ) فتسري القواعد من كانون الثاني 2027.
 */
function healFamilyDeductionFrom20261210() {
    try {
        $st = (string)getSetting('heal_fdfrom_20261210', '');
        if (strpos($st, 'done') === 0) return;
        $db = getDB(); ensureEmployeeChildren20260823();
        require_once __DIR__ . '/payroll_calculator.php';
        if ($st === '') {
            msaLookupFlush();
            $n = (int)$db->exec("UPDATE employees SET family_deduction_from = '2027-01-01' WHERE is_deleted = 0 AND family_deduction_from IS NULL
                AND (social_status REGEXP '_[0-9]+_enfant' OR id IN (SELECT employee_id FROM employee_children))");
            $st = "working: set=$n last=0";
            setSetting('heal_fdfrom_20261210', $st);
            logAudit('heal_fdfrom_set', 'employees', 0, null, ['set' => $n]);
        }
        preg_match('/last=(\d+)/', $st, $m1); $last = (int)($m1[1] ?? 0);
        preg_match('/set=(\d+)/', $st, $m3); $set = (int)($m3[1] ?? 0);
        $cur = currentSchoolYear();
        $rows = $db->query("SELECT DISTINCT e.id, e.school_id FROM employees e JOIN monthly_salaries ms ON ms.employee_id = e.id
            WHERE e.is_deleted = 0 AND e.id > $last AND e.family_deduction_from = '2027-01-01' AND ms.school_year = " . $db->quote($cur) . " ORDER BY e.id LIMIT 25")->fetchAll(PDO::FETCH_ASSOC);
        if (!$rows) { setSetting('heal_fdfrom_20261210', "done: set=$set @" . date('Y-m-d H:i')); return; }
        @set_time_limit(300);
        $lastId = $last;
        foreach ($rows as $r) {
            $lastId = max($lastId, (int)$r['id']);
            // السنة الجارية فقط (السنين المحضَّرة مسبقاً تُحسب عند فتحها — لا نحرّكها هنا)
            if (isSchoolYearLocked((int)$r['school_id'], (string)$cur)) continue;
            try { recalcEmployeeYear((int)$r['id'], (string)$cur); } catch (Throwable $ex) {}
        }
        setSetting('heal_fdfrom_20261210', "working: set=$set last=$lastId");
    } catch (Throwable $e) {
        try { setSetting('heal_fdfrom_20261210', 'err: ' . mb_substr($e->getMessage(), 0, 200)); } catch (Throwable $e2) {}
    }
}

/**
 * 📅🤝 (11/12/2026 «خلي التطبيق ابتداء من 1-10-2027… هيك منكون عرفنا اذا ازواجهن تعمل او لا» ⇒ «نعم»): مرّة واحدة —
 * ١) «من شهر» 01/2027 (شفاء 10/12) يصير 10/2027 · ٢) كل متزوّج/أرمل/مطلّق بلا «من شهر» يأخذ 10/2027 ·
 * ٣) من زوجه «يعمل = نعم» أو له تاريخ بدء عمل = مأكَّد · ٤) إعادة احتساب السنة الجارية لمن كان يتأثّر (زرّ نعم مضوّى).
 */
function healFamilyDeductionFrom20261211() {
    try {
        $st = (string)getSetting('heal_fdfrom_20261211', '');
        if (strpos($st, 'done') === 0) return;
        if (strpos((string)getSetting('heal_fdfrom_20261210', ''), 'done') !== 0) return;   // بعد شفاء الأمس
        $db = getDB(); ensureEmployeeChildren20260823(); ensureEmployeeFlagColumns();
        require_once __DIR__ . '/payroll_calculator.php';
        msaLookupFlush();
        $moved = (int)$db->exec("UPDATE employees SET family_deduction_from = '2027-10-01' WHERE family_deduction_from = '2027-01-01'");
        $added = (int)$db->exec("UPDATE employees SET family_deduction_from = '2027-10-01' WHERE is_deleted = 0 AND family_deduction_from IS NULL
            AND (social_status LIKE 'marie%' OR social_status LIKE 'veuf%' OR social_status LIKE 'divorce%')");
        $conf = (int)$db->exec("UPDATE employees SET spouse_works_confirmed = 1 WHERE COALESCE(spouse_works_confirmed,0) = 0 AND social_status LIKE 'marie%'
            AND (COALESCE(spouse_works,0) = 1 OR (spouse_work_start_date IS NOT NULL AND spouse_work_start_date >= '1900-01-01'))");
        logAudit('heal_fdfrom_oct2027', 'employees', 0, null, ['moved' => $moved, 'added' => $added, 'confirmed' => $conf]);
        @set_time_limit(300); $cur = currentSchoolYear(); $re = 0;
        foreach ($db->query("SELECT DISTINCT e.id, e.school_id FROM employees e JOIN monthly_salaries ms ON ms.employee_id = e.id
            WHERE e.is_deleted = 0 AND e.family_deduction_from = '2027-10-01' AND (COALESCE(e.grant_children_addition,0) = 1 OR COALESCE(e.grant_spouse_addition,0) = 1)
              AND ms.school_year = " . $db->quote($cur))->fetchAll(PDO::FETCH_ASSOC) as $r) {
            if (isSchoolYearLocked((int)$r['school_id'], (string)$cur)) continue;
            try { recalcEmployeeYear((int)$r['id'], (string)$cur); $re++; } catch (Throwable $ex) {}
        }
        setSetting('heal_fdfrom_20261211', "done: moved=$moved added=$added confirmed=$conf recalc=$re @" . date('Y-m-d H:i'));
    } catch (Throwable $e) {
        try { setSetting('heal_fdfrom_20261211', 'err: ' . mb_substr($e->getMessage(), 0, 200)); } catch (Throwable $e2) {}
    }
}

function healPaymentMonths12_20260920() {
    try {
        $st = (string)getSetting('heal_pm12_20260920', '');
        if (strpos($st, 'done') === 0) return;
        $db = getDB();
        require_once __DIR__ . '/payroll_calculator.php';
        if ($st === '') {
            $n = (int)$db->exec("UPDATE employees SET payment_months_per_year = 12 WHERE is_deleted = 0 AND COALESCE(payment_months_per_year, 10) <> 12");
            $st = "working: set12=$n last=0 filled=0";
            setSetting('heal_pm12_20260920', $st);
            logAudit('heal_pm12_set', 'employees', 0, null, ['set12' => $n]);
        }
        preg_match('/last=(\d+)/', $st, $m1); $last = (int)($m1[1] ?? 0);
        preg_match('/filled=(\d+)/', $st, $m2); $filled = (int)($m2[1] ?? 0);
        preg_match('/set12=(\d+)/', $st, $m3); $set12 = (int)($m3[1] ?? 0);
        $cur = currentSchoolYear();
        $rows = $db->query("SELECT e.id, e.school_id, ms.school_year sy, COUNT(*) n FROM employees e
            JOIN monthly_salaries ms ON ms.employee_id = e.id AND COALESCE(ms.is_indemnity_month,0) = 0
            WHERE e.is_deleted = 0 AND e.id > $last AND ms.school_year >= " . $db->quote($cur) . " AND COALESCE(e.payment_months_per_year,12) = 12
            GROUP BY e.id, ms.school_year HAVING n < 12 ORDER BY e.id LIMIT 25")->fetchAll(PDO::FETCH_ASSOC);
        if (!$rows) { setSetting('heal_pm12_20260920', "done: set12=$set12 filled=$filled @" . date('Y-m-d H:i')); return; }
        @set_time_limit(300);
        $lastId = $last;
        foreach ($rows as $r) {
            $lastId = max($lastId, (int)$r['id']);
            if (isSchoolYearLocked((int)$r['school_id'], (string)$r['sy'])) continue;
            try { if ((int)recalcEmployeeYear((int)$r['id'], (string)$r['sy']) > 0) $filled++; } catch (Throwable $ex) {}
        }
        setSetting('heal_pm12_20260920', "working: set12=$set12 last=$lastId filled=$filled");
    } catch (Throwable $e) {
        try { setSetting('heal_pm12_20260920', 'err: ' . mb_substr($e->getMessage(), 0, 200)); } catch (Throwable $e2) {}
    }
}
/**
 * 💵 (2026-09-20 «في ملف إكسل اسمو متعاقد عبرا 2026-2027 في رواتب متعاقدين بالدولار — حطلي ياهن بملفاتهن بأساس الراتب»):
 * 16 متعاقداً بعبرا (المدرسة 4) — أساس الراتب بالدولار كما بالإكسل (salary_input_mode=direct_usd + base_salary_usd).
 * رواتبهم كانت مركّبة: أساس صغير بالليرة + «أجر إضافي» بالدولار يوصل للمجموع ⇒ حتى لا يتضاعف الراتب: سطور الإضافي/المكافأة
 * لسنة 2026-2027 تُطفأ (النقل يبقى)، والسطور بلا سنة تُحصر بـ2025-2026 (تاريخهم لا يُمسّ). ثم تُعاد حساب 2026-2027 فقط
 * (واللاحقة إن وُجدت) بالمحرّك. نسخة احتياطية _bk_abra_cw_usd_20260920 (ملفات + سطور + أشهر) — مرّة واحدة، بالأسماء والأرقام.
 */
function healAbraContractUsd20260920() {
    try {
        if (strpos((string)getSetting('heal_abra_cw_usd_20260920', ''), 'done') === 0) return;
        $db = getDB();
        require_once __DIR__ . '/payroll_calculator.php';
        $map = [1815 => [400, 'عيد'], 1821 => [400, 'متى'], 1397 => [498, 'غدار'], 1816 => [702, 'حرب'], 1847 => [750, 'بولس'], 1106 => [667, 'دمج'],
                1817 => [400, 'روفايل'], 1822 => [400, 'غزال'], 175 => [812, 'منصور'], 141 => [857, 'الحمصي'], 1819 => [462, 'بركات'],
                1820 => [400, 'متى'], 1560 => [698, 'انطون'], 1000016 => [600, 'جبور'], 1000017 => [600, 'عون'], 1000018 => [600, 'ايوب']];
        $db->exec("CREATE TABLE IF NOT EXISTS _bk_abra_cw_usd_20260920_emp LIKE employees");
        $db->exec("CREATE TABLE IF NOT EXISTS _bk_abra_cw_usd_20260920_bon LIKE employee_bonuses");
        $db->exec("CREATE TABLE IF NOT EXISTS _bk_abra_cw_usd_20260920_ms LIKE monthly_salaries");
        $norm = function ($s) { $s = preg_replace('/[\x{064B}-\x{0652}\x{0640}]/u', '', (string)$s); return str_replace(['أ','إ','آ','ة','ى','ئ'], ['ا','ا','ا','ه','ي','ي'], $s); };
        $done = []; $skip = [];
        foreach ($map as $eid => [$usd, $last]) {
            $e = $db->query("SELECT * FROM employees WHERE id = $eid AND is_deleted = 0")->fetch(PDO::FETCH_ASSOC);
            if (!$e || (int)$e['school_id'] !== 4 || $e['employee_type'] !== 'enseignant_contractuel'
                || mb_strpos($norm($e['last_name_ar']), $norm($last)) === false) { $skip[] = "#$eid"; continue; }
            $db->exec("INSERT IGNORE INTO _bk_abra_cw_usd_20260920_emp SELECT * FROM employees WHERE id = $eid");
            $db->exec("INSERT IGNORE INTO _bk_abra_cw_usd_20260920_bon SELECT * FROM employee_bonuses WHERE employee_id = $eid");
            $db->exec("INSERT IGNORE INTO _bk_abra_cw_usd_20260920_ms SELECT * FROM monthly_salaries WHERE employee_id = $eid AND school_year >= '2026-2027'");
            $db->prepare("UPDATE employees SET salary_input_mode = 'direct_usd', base_salary_usd = ? WHERE id = ?")->execute([$usd, $eid]);
            // الإضافي/المكافأة: سطور بلا سنة تُحصر بالسنة الماضية، وسطور 2026-2027 تُطفأ — النقل كما هو
            $db->exec("UPDATE employee_bonuses SET school_year = '2025-2026' WHERE employee_id = $eid AND school_year IS NULL AND bonus_type IN ('prime_fixe','aide_complementaire')");
            $db->exec("UPDATE employee_bonuses SET is_active = 0 WHERE employee_id = $eid AND school_year >= '2026-2027' AND bonus_type IN ('prime_fixe','aide_complementaire') AND is_active = 1");
            $n = 0;
            foreach ($db->query("SELECT DISTINCT school_year FROM monthly_salaries WHERE employee_id = $eid AND school_year >= '2026-2027'")->fetchAll(PDO::FETCH_COLUMN) as $sy) {
                try { $n += (int)recalcEmployeeYear($eid, (string)$sy); } catch (Throwable $ex) {}
            }
            if ($n === 0) { try { $n = (int)recalcEmployeeYear($eid, '2026-2027'); } catch (Throwable $ex) {} }
            $net = $db->query("SELECT ROUND(net_salary_lbp/NULLIF(exchange_rate,0)) FROM monthly_salaries WHERE employee_id = $eid AND school_year = '2026-2027' AND month = 10")->fetchColumn();
            $done[] = trim($e['first_name_ar'] . ' ' . $e['last_name_ar']) . " #$eid {$usd}$ ⇒ صافي ت1 " . (int)$net . '$ (' . $n . ' شهراً)';
        }
        setSetting('heal_abra_cw_usd_20260920', 'done: ' . count($done) . ' [' . implode('؛ ', $done) . ']' . ($skip ? ' skip=' . implode(',', $skip) : '') . ' @' . date('Y-m-d H:i'));
        logAudit('heal_abra_cw_usd_20260920', 'employees', 0, null, ['done' => $done, 'skip' => $skip]);
    } catch (Throwable $e) {
        try { setSetting('heal_abra_cw_usd_20260920', 'err: ' . mb_substr($e->getMessage(), 0, 200)); } catch (Throwable $e2) {}
    }
}
/**
 * 💵 (2026-09-20 «شوف رجاع رواتب متعاقد عبرا — عدّلت بالراتب، رجاع عدّل عندك»): الإكسل نفسه صار فيه 7 أسماء بمبالغ مدوَّرة
 * (500/700/670/815/860/460/700 بدل 498/702/667/812/857/462/698) — تحديث أساس الدولار وإعادة حساب 2026-2027 فقط. مرّة واحدة.
 */
function healAbraContractUsd2_20260920() {
    try {
        if (strpos((string)getSetting('heal_abra_cw_usd2_20260920', ''), 'done') === 0) return;
        $db = getDB();
        require_once __DIR__ . '/payroll_calculator.php';
        $map = [1397 => [500, 'غدار'], 1816 => [700, 'حرب'], 1106 => [670, 'دمج'], 175 => [815, 'منصور'], 141 => [860, 'الحمصي'], 1819 => [460, 'بركات'], 1560 => [700, 'انطون']];
        $norm = function ($s) { $s = preg_replace('/[\x{064B}-\x{0652}\x{0640}]/u', '', (string)$s); return str_replace(['أ','إ','آ','ة','ى','ئ'], ['ا','ا','ا','ه','ي','ي'], $s); };
        $done = []; $skip = [];
        foreach ($map as $eid => [$usd, $last]) {
            $e = $db->query("SELECT * FROM employees WHERE id = $eid AND is_deleted = 0")->fetch(PDO::FETCH_ASSOC);
            if (!$e || (int)$e['school_id'] !== 4 || $e['employee_type'] !== 'enseignant_contractuel' || mb_strpos($norm($e['last_name_ar']), $norm($last)) === false) { $skip[] = "#$eid"; continue; }
            $old = (float)$e['base_salary_usd'];
            $db->prepare("UPDATE employees SET salary_input_mode = 'direct_usd', base_salary_usd = ? WHERE id = ?")->execute([$usd, $eid]);
            $n = 0;
            foreach ($db->query("SELECT DISTINCT school_year FROM monthly_salaries WHERE employee_id = $eid AND school_year >= '2026-2027'")->fetchAll(PDO::FETCH_COLUMN) as $sy) {
                try { $n += (int)recalcEmployeeYear($eid, (string)$sy); } catch (Throwable $ex) {}
            }
            $done[] = trim($e['first_name_ar'] . ' ' . $e['last_name_ar']) . " #$eid {$old}$ ⇒ {$usd}$ ($n شهراً)";
        }
        setSetting('heal_abra_cw_usd2_20260920', 'done: ' . count($done) . ' [' . implode('؛ ', $done) . ']' . ($skip ? ' skip=' . implode(',', $skip) : '') . ' @' . date('Y-m-d H:i'));
        logAudit('heal_abra_cw_usd2_20260920', 'employees', 0, null, ['done' => $done, 'skip' => $skip]);
    } catch (Throwable $e) {
        try { setSetting('heal_abra_cw_usd2_20260920', 'err: ' . mb_substr($e->getMessage(), 0, 200)); } catch (Throwable $e2) {}
    }
}
/**
 * 💵 (2026-09-21 «شوف على الدسك توب متعاقد عبرا — هودي الرواتب بدي ياهن رواتب صافية بعد المحسومات، يعني انت لازم تشوف قديش قيمة
 * أساس الراتب وتحطو تيطلع معك بعد المحسومات»): إكسل الدسك توب «متعاقد عبرا.xlsx» (16 اسماً: 400/400/498/702/750/667/400/400/812/857/
 * 462/400/698/600×3) = **الصافي المطلوب بالدولار بعد الضمان والضريبة** لا الأساس. الأساس بالدولار (بالسنت) = أصغر أساس يعطي بمحرّك
 * الحساب نفسه (ضمان 3٪ بحدوده + ضريبة الدخل بالتنزيل العائلي + الصافي داون للألف + الدولار داون) صافياً = المبلغ بكل أشهر 2026-2027.
 * غير الخاضع (بلا ضمان ولا ضريبة) يبقى أساسه = صافيه. البحث ثنائي على تشرين الأول ثم تحقّق على كل الأشهر. مرّة واحدة، بنسخة احتياطية.
 */
function healAbraContractNet20260921() {
    try {
        if (strpos((string)getSetting('heal_abra_cw_net_20260921', ''), 'done') === 0) return;
        $db = getDB();
        require_once __DIR__ . '/payroll_calculator.php';
        $map = [1815 => [400, 'عيد'], 1821 => [400, 'متى'], 1397 => [498, 'غدار'], 1816 => [702, 'حرب'], 1847 => [750, 'بولس'], 1106 => [667, 'دمج'],
                1817 => [400, 'روفايل'], 1822 => [400, 'غزال'], 175 => [812, 'منصور'], 141 => [857, 'الحمصي'], 1819 => [462, 'بركات'],
                1820 => [400, 'متى'], 1560 => [698, 'انطون'], 1000016 => [600, 'جبور'], 1000017 => [600, 'عون'], 1000018 => [600, 'ايوب']];
        ensureUsdBaseFromSyColumn(); // قبل النسخة الاحتياطية كي تحمل العمود الجديد
        $db->exec("CREATE TABLE IF NOT EXISTS _bk_abra_cw_net_20260921_emp LIKE employees");
        $db->exec("CREATE TABLE IF NOT EXISTS _bk_abra_cw_net_20260921_ms LIKE monthly_salaries");
        // الأعمدة المشتركة فقط (لو أُنشئت النسخة قبل عمود جديد)
        $bkCols = implode(',', array_map(fn($c) => "`$c`", array_intersect($db->query("SHOW COLUMNS FROM _bk_abra_cw_net_20260921_emp")->fetchAll(PDO::FETCH_COLUMN), $db->query("SHOW COLUMNS FROM employees")->fetchAll(PDO::FETCH_COLUMN))));
        $norm = function ($s) { $s = preg_replace('/[\x{064B}-\x{0652}\x{0640}]/u', '', (string)$s); return str_replace(['أ','إ','آ','ة','ى','ئ'], ['ا','ا','ا','ه','ي','ي'], $s); };
        ensureUsdBaseFromSyColumn();
        // 📅 أساس الدولار يسري من 2026-2027 فقط — سنة 2025-2026 (كشفهم القديم المدقَّق) تبقى على راتبهم بالليرة إن أُعيد حسابها
        $setBase = $db->prepare("UPDATE employees SET salary_input_mode = 'direct_usd', base_salary_usd = ?, usd_base_from_sy = '2026-2027' WHERE id = ?");
        // الصافي بالدولار (داون) لشهر معيّن بأساس معيّن — بالمحرّك نفسه بلا حفظ
        $netUsd = function (int $eid, int $m, int $y, float $usd) use ($setBase): int {
            $setBase->execute([$usd, $eid]);
            $r = (new PayrollCalculator($eid, $m, $y))->calculate();
            return (int)lbpToUsd((int)$r['net_salary_lbp'], (float)$r['exchange_rate']);
        };
        $done = []; $skip = [];
        foreach ($map as $eid => [$target, $last]) {
            $e = $db->query("SELECT * FROM employees WHERE id = $eid AND is_deleted = 0")->fetch(PDO::FETCH_ASSOC);
            if (!$e || (int)$e['school_id'] !== 4 || $e['employee_type'] !== 'enseignant_contractuel' || mb_strpos($norm($e['last_name_ar']), $norm($last)) === false) { $skip[] = "#$eid"; continue; }
            $db->exec("INSERT IGNORE INTO _bk_abra_cw_net_20260921_emp ($bkCols) SELECT $bkCols FROM employees WHERE id = $eid");
            $db->exec("INSERT IGNORE INTO _bk_abra_cw_net_20260921_ms SELECT * FROM monthly_salaries WHERE employee_id = $eid AND school_year >= '2026-2027'");
            $old = (float)$e['base_salary_usd'];
            // أشهر 2026-2027 المخزّنة (وإلا 12 شهراً ت1 ← أيلول)
            $months = [];
            foreach ($db->query("SELECT month, year FROM monthly_salaries WHERE employee_id = $eid AND school_year = '2026-2027' ORDER BY year, month")->fetchAll(PDO::FETCH_ASSOC) as $r) $months[] = [(int)$r['month'], (int)$r['year']];
            if (!$months) { foreach ([10, 11, 12] as $m) $months[] = [$m, 2026]; foreach (range(1, 9) as $m) $months[] = [$m, 2027]; }
            [$m0, $y0] = $months[0];
            // بحث ثنائي على السنت: أصغر أساس يعطي صافي الشهر الأول ≥ الهدف (الصافي لا يتناقص مع الأساس)
            $lo = $target * 100; $hi = (int)ceil($target * 1.3) * 100; $tries = 0;
            while ($netUsd($eid, $m0, $y0, $hi / 100) < $target && $tries++ < 5) $hi = (int)($hi * 1.5);
            if ($netUsd($eid, $m0, $y0, $lo / 100) >= $target) $hi = $lo;
            while ($lo < $hi) { $mid = intdiv($lo + $hi, 2); if ($netUsd($eid, $m0, $y0, $mid / 100) >= $target) $hi = $mid; else $lo = $mid + 1; }
            // تحقّق على كل الأشهر: أي شهر أقلّ من الهدف ⇒ سنت زيادة (محدود)
            $usd = $hi / 100; $guard = 0;
            do {
                $minNet = PHP_INT_MAX;
                foreach ($months as [$m, $y]) $minNet = min($minNet, $netUsd($eid, $m, $y, $usd));
                if ($minNet >= $target) break;
                $usd = round($usd + 0.01, 2);
            } while ($guard++ < 200);
            $setBase->execute([$usd, $eid]);
            $n = 0;
            foreach ($db->query("SELECT DISTINCT school_year FROM monthly_salaries WHERE employee_id = $eid AND school_year >= '2026-2027'")->fetchAll(PDO::FETCH_COLUMN) as $sy) {
                try { $n += (int)recalcEmployeeYear($eid, (string)$sy); } catch (Throwable $ex) {}
            }
            if ($n === 0) { try { $n = (int)recalcEmployeeYear($eid, '2026-2027'); } catch (Throwable $ex) {} }
            $net = $db->query("SELECT FLOOR(net_salary_lbp/NULLIF(exchange_rate,0)) FROM monthly_salaries WHERE employee_id = $eid AND school_year = '2026-2027' AND month = $m0")->fetchColumn();
            $done[] = trim($e['first_name_ar'] . ' ' . $e['last_name_ar']) . " #$eid صافي {$target}$ ⇐ أساس {$old}$ → {$usd}$ (صافي " . (int)$net . "\$، $n شهراً)";
        }
        setSetting('heal_abra_cw_net_20260921', 'done: ' . count($done) . ' [' . implode('؛ ', $done) . ']' . ($skip ? ' skip=' . implode(',', $skip) : '') . ' @' . date('Y-m-d H:i'));
        logAudit('heal_abra_cw_net_20260921', 'employees', 0, null, ['done' => $done, 'skip' => $skip]);
    } catch (Throwable $e) {
        try { setSetting('heal_abra_cw_net_20260921', 'err: ' . mb_substr($e->getMessage(), 0, 200)); } catch (Throwable $e2) {}
    }
}
function healPercentLawOwn20260903() {
    try {
        if (strpos((string)getSetting('heal_percent_law_own_20260903', ''), 'done') === 0) return;
        $db = getDB();
        require_once __DIR__ . '/payroll_calculator.php';
        $db->exec("CREATE TABLE IF NOT EXISTS _bk_bonuses_pctown0903 LIKE employee_bonuses");
        if (!(int)$db->query("SELECT COUNT(*) FROM _bk_bonuses_pctown0903")->fetchColumn()) {
            $db->exec("INSERT INTO _bk_bonuses_pctown0903 SELECT * FROM employee_bonuses");
        }
        $db->exec("CREATE TABLE IF NOT EXISTS _ms_bk_pctown0903 LIKE monthly_salaries");
        $res = choosePercentLawOwn($db, '2025-2026', true);
        $batch = 10; $didN = 0; $log = [];
        $prev = (string)getSetting('heal_percent_law_own_log', '');
        foreach ($res['plan'] as $p) {
            if ($didN >= $batch) { setSetting('heal_percent_law_own_progress', 'working... batch=' . $didN); setSetting('heal_percent_law_own_log', $prev . implode('؛ ', $log) . '؛ '); return; }
            $eid = $p['eid'];
            if (!(int)$db->query("SELECT COUNT(*) FROM _ms_bk_pctown0903 WHERE employee_id=$eid")->fetchColumn()) {
                $db->exec("INSERT INTO _ms_bk_pctown0903 SELECT * FROM monthly_salaries WHERE employee_id=$eid AND school_year IN ('2025-2026','2026-2027')");
            }
            $db->prepare("UPDATE employee_bonuses SET value_type='percent', amount=?, currency='LBP' WHERE id=?")->execute([$p['pct'], $p['bid']]);
            $db->prepare("UPDATE employee_bonuses SET value_type='percent', amount=?, currency='LBP'
                WHERE employee_id=? AND bonus_type='prime_fixe' AND is_active=1 AND value_type='amount'
                  AND start_month IS NULL AND end_month IS NULL AND school_year='2026-2027'")->execute([$p['pct'], $eid]);
            recalcEmployeeYear($eid, '2025-2026');
            if ((int)$db->query("SELECT COUNT(*) FROM monthly_salaries WHERE employee_id=$eid AND school_year='2026-2027'")->fetchColumn()) recalcEmployeeYear($eid, '2026-2027');
            $log[] = $p['nm'] . ' ' . number_format($p['amount']) . '→' . rtrim(rtrim(number_format($p['pct'], 1, '.', ''), '0'), '.') . '٪=' . number_format($p['law']);
            $didN++;
        }
        setSetting('heal_percent_law_own_log', $prev . implode('؛ ', $log));
        setSetting('heal_percent_law_own_20260903', 'done: converted=' . (substr_count($prev . implode('؛ ', $log), '→')) . ' skipped=' . count($res['skips']) . ($res['skips'] ? ' | ' . implode('؛ ', array_slice($res['skips'], 0, 40)) : ''));
        setSetting('heal_percent_law_own_progress', 'done');
    } catch (Throwable $e) {
        try { setSetting('heal_percent_law_own_progress', 'err: ' . mb_substr($e->getMessage(), 0, 200)); } catch (Throwable $e2) {}
    }
}

/**
 * ⚖️ «أكيد كلهم 65» (أمره 2026-09-10): كل ملاك مدرسة عبرا (السيدة للراهبات المخلصيات) على نسبة 65٪ للأجر الإضافي.
 * التسعة الباقون (نِسَب خاصة 34.5/41.5/80/80.5/91/91/99 + مبلغا ريتا مارون وماريا الياس حليحل) يتحوّلون لبند نسبة 65٪
 * بقاعدة ÷1500 ويُعاد حساب 2025-2026 و2026-2027. نسخ احتياطية: _bk_bonuses_abra65_0910 (كل البنود مرّة) + _ms_bk_abra65_0910 (أشهر المعنيين).
 * مرّة واحدة (فلاغ heal_abra_pct65v2_20260910 done: …) — بلا زرّ، يشتغل بأول فتح صفحة أونلاين.
 */
function healAbraPct65_20260910() {
    try {
        if (strpos((string)getSetting('heal_abra_pct65v2_20260910', ''), 'done') === 0) return;
        $db = getDB();
        require_once __DIR__ . '/payroll_calculator.php';
        $sid = (int)$db->query("SELECT id FROM schools WHERE name_ar LIKE '%ثانوية السيدة%' ORDER BY id LIMIT 1")->fetchColumn();
        if ($sid <= 0) { setSetting('heal_abra_pct65v2_20260910', 'done: no school'); return; }
        $db->exec("CREATE TABLE IF NOT EXISTS _bk_bonuses_abra65_0910 LIKE employee_bonuses");
        if (!(int)$db->query("SELECT COUNT(*) FROM _bk_bonuses_abra65_0910")->fetchColumn()) {
            $db->exec("INSERT INTO _bk_bonuses_abra65_0910 SELECT * FROM employee_bonuses");
        }
        $db->exec("CREATE TABLE IF NOT EXISTS _ms_bk_abra65_0910 LIKE monthly_salaries");
        $targets = $db->query("SELECT b.id bid, b.employee_id eid, b.value_type, b.amount,
                                      CONCAT(e.first_name_ar,' ',COALESCE(e.father_name_ar,''),' ',e.last_name_ar) nm
            FROM employee_bonuses b JOIN employees e ON e.id=b.employee_id AND e.is_deleted=0
            WHERE e.school_id=$sid AND e.employee_type='enseignant_titulaire'
              AND b.bonus_type='prime_fixe' AND b.is_active=1 AND b.start_month IS NULL AND b.end_month IS NULL
              AND (b.school_year IS NULL OR b.school_year IN ('2025-2026','2026-2027'))
              AND NOT (b.value_type='percent' AND ROUND(b.amount,2)=65.00)
              -- v2 (أمره 2026-09-10 «دايما طبّق القانون بكل البرنامج»): ريتا مارون وماريا الياس حليحل تُحوَّلان أيضاً (مبلغاهما = 65٪)
              -- وتُعاد أشهرهما بالقانون (كانت مجمّدة على الكشف القديم رغم درجات 4+4+2 بكانون 2026) — لا محميّين بعد اليوم.
            ORDER BY b.employee_id, b.id")->fetchAll(PDO::FETCH_ASSOC);
        $log = []; $done = [];
        $prev = (string)getSetting('heal_abra_pct65v2_log', '');
        $n = 0;
        foreach ($targets as $t) {
            $eid = (int)$t['eid'];
            if ($n >= 6 && !isset($done[$eid])) { setSetting('heal_abra_pct65v2_log', $prev . implode('؛ ', $log) . '؛ '); setSetting('heal_abra_pct65v2_progress', 'working... ' . count($done)); return; }
            if (!(int)$db->query("SELECT COUNT(*) FROM _ms_bk_abra65_0910 WHERE employee_id=$eid")->fetchColumn()) {
                $db->exec("INSERT INTO _ms_bk_abra65_0910 SELECT * FROM monthly_salaries WHERE employee_id=$eid AND school_year IN ('2025-2026','2026-2027')");
            }
            $db->prepare("UPDATE employee_bonuses SET value_type='percent', amount=65, currency='LBP' WHERE id=?")->execute([(int)$t['bid']]);
            if (!isset($done[$eid])) {
                recalcEmployeeYear($eid, '2025-2026');
                if ((int)$db->query("SELECT COUNT(*) FROM monthly_salaries WHERE employee_id=$eid AND school_year='2026-2027'")->fetchColumn()) recalcEmployeeYear($eid, '2026-2027');
                $after = (int)$db->query("SELECT prime_fixe_lbp FROM monthly_salaries WHERE employee_id=$eid AND year=2025 AND month=10")->fetchColumn();
                $log[] = $t['nm'] . ' ' . ($t['value_type'] === 'percent' ? rtrim(rtrim(number_format((float)$t['amount'], 2, '.', ''), '0'), '.') . '٪' : number_format((float)$t['amount'])) . '→65٪=' . number_format($after);
                $done[$eid] = true; $n++;
            }
        }
        setSetting('heal_abra_pct65v2_log', $prev . implode('؛ ', $log));
        $all = (string)getSetting('heal_abra_pct65v2_log', '');
        setSetting('heal_abra_pct65v2_20260910', 'done: converted=' . substr_count($all, '→65٪') . ' | ' . mb_substr($all, 0, 1500));
        setSetting('heal_abra_pct65v2_progress', 'done');
    } catch (Throwable $e) {
        try { setSetting('heal_abra_pct65v2_progress', 'err: ' . mb_substr($e->getMessage(), 0, 200)); } catch (Throwable $e2) {}
    }
}

function healPercentLawAll20260828() {
    try {
        if (strpos((string)getSetting('heal_percent_law_20260828', ''), 'done') === 0) return;
        $db = getDB();
        require_once __DIR__ . '/payroll_calculator.php';
        // نسخ احتياطية (مرّة واحدة)
        $db->exec("CREATE TABLE IF NOT EXISTS _bk_bonuses_pctlaw0828 LIKE employee_bonuses");
        if (!(int)$db->query("SELECT COUNT(*) FROM _bk_bonuses_pctlaw0828")->fetchColumn()) {
            $db->exec("INSERT INTO _bk_bonuses_pctlaw0828 SELECT * FROM employee_bonuses");
        }
        $db->exec("CREATE TABLE IF NOT EXISTS _ms_bk_pctlaw0828 LIKE monthly_salaries");
        // ⚠️ تنبيه المستخدم الصريح: «في مدارس مش عاطيين نسبة مئوية — إذا حاطين هني المبلغ بيبقى».
        // لذلك: التحويل **لأساتذة الملاك فقط** وفي المدارس ذات النسبة الموحّدة الواضحة فقط
        // (نسبة غالبة تشمل ≥50٪ من بنود ملاك المدرسة وعددها ≥5)، ولمن رقمه المخزّن يطابق
        // نسبة مدرسته بالضبط. المتعاقدون والمدارس بلا نمط نسبة (مبالغ متفرقة) تبقى مبالغ ثابتة.
        $cand = $db->query("
            SELECT b.id bid, b.employee_id, b.amount, e.school_id,
                   CONCAT(e.first_name_ar,' ',e.last_name_ar) nm,
                   (SELECT ms.base_plus_echelon_lbp FROM monthly_salaries ms WHERE ms.employee_id=b.employee_id AND ms.school_year='2025-2026' ORDER BY ms.year, ms.month LIMIT 1) bpe,
                   (SELECT ms.exchange_rate FROM monthly_salaries ms WHERE ms.employee_id=b.employee_id AND ms.school_year='2025-2026' ORDER BY ms.year, ms.month LIMIT 1) rate
            FROM employee_bonuses b JOIN employees e ON e.id=b.employee_id AND e.is_deleted=0
            WHERE b.bonus_type='prime_fixe' AND b.is_active=1 AND b.value_type='amount'
              AND e.employee_type='enseignant_titulaire'
              AND b.start_month IS NULL AND b.end_month IS NULL
              AND (b.school_year IS NULL OR b.school_year='2025-2026')
              -- 🛡️ محميّان: ريتا مارون وماريا الياس حليحل (عبرا) — مبلغاهما «سلفة» موثّقة
              -- على كشفه بالمليم بقراره الصريح (طابقا نسبة 65٪ صدفةً فتحوّلا غلطاً ورُجِعا)
              AND NOT (e.first_name_ar LIKE 'ريتا%' AND e.father_name_ar LIKE 'مارون%' AND e.last_name_ar LIKE '%حليحل%')
              AND NOT (e.first_name_ar LIKE 'ماريا%' AND e.father_name_ar LIKE 'الياس%' AND e.last_name_ar LIKE '%حليحل%')")->fetchAll(PDO::FETCH_ASSOC);
        // النسبة الغالبة لكل مدرسة (تمريرة أولى — تُحسب مجموعات التطابق كاملة)
        // 🔴 مهم: المحوَّلون نسبةً سابقاً يُحسبون بالغالبة أيضاً — وإلا كل دفعة تُنقص العدّ
        // فيضيع النمط قبل اكتمال المدرسة (كان يترك روز وايلي بلا تحويل بلا سبب).
        $freq = []; $cnt = []; $sets = [];
        foreach ($db->query("SELECT e.school_id, b.amount pct, COUNT(*) n
            FROM employee_bonuses b JOIN employees e ON e.id=b.employee_id AND e.is_deleted=0
            WHERE b.bonus_type='prime_fixe' AND b.is_active=1 AND b.value_type='percent'
              AND e.employee_type='enseignant_titulaire'
              AND (b.school_year IS NULL OR b.school_year='2025-2026')
            GROUP BY e.school_id, b.amount") as $pr) {
            $freq[$pr['school_id']][(string)(float)$pr['pct']] = ($freq[$pr['school_id']][(string)(float)$pr['pct']] ?? 0) + (int)$pr['n'];
            $cnt[$pr['school_id']] = ($cnt[$pr['school_id']] ?? 0) + (int)$pr['n'];
        }
        foreach ($cand as $c) {
            $rate = (float)$c['rate'] > 0 ? (float)$c['rate'] : 89500.0;
            $s = percentLawMatchSet((float)$c['amount'], (float)$c['bpe'], $rate);
            $sets[$c['bid']] = $s;
            $cnt[$c['school_id']] = ($cnt[$c['school_id']] ?? 0) + 1;
            foreach ($s as $p) $freq[$c['school_id']][(string)$p] = ($freq[$c['school_id']][(string)$p] ?? 0) + 1;
        }
        $domin = []; // مدرسة => نسبتها الموحّدة (أو غير موجودة = مدرسة مبالغ ثابتة)
        foreach ($freq as $sidK => $m) {
            arsort($m);
            $top = (float)array_key_first($m); $topN = (int)$m[array_key_first($m)];
            if ($topN >= 5 && $topN * 2 >= (int)$cnt[$sidK]) $domin[$sidK] = $top;
        }
        // التحويل بدفعات
        $batch = 12; $didN = 0; $skips = [];
        foreach ($cand as $c) {
            if (!isset($domin[$c['school_id']])) continue; // مدرسة بلا نسبة — المبلغ يبقى (بأمره)
            $best = $domin[$c['school_id']];
            if (!in_array((float)$best, array_map('floatval', $sets[$c['bid']]), true)) {
                $skips[] = $c['school_id'] . ':' . $c['nm'] . '=' . number_format((float)$c['amount']);
                continue; // رقمه لا يطابق نسبة مدرسته — اتفاق خاص، يبقى مبلغاً وبتقرير الاستثناءات
            }
            if ($didN >= $batch) { setSetting('heal_percent_law_progress', 'working... last batch=' . $didN); return; }
            $eid = (int)$c['employee_id'];
            // نسخة أشهر المعنيّ قبل التعديل (إن لم تُنسخ)
            if (!(int)$db->query("SELECT COUNT(*) FROM _ms_bk_pctlaw0828 WHERE employee_id=$eid")->fetchColumn()) {
                $db->exec("INSERT INTO _ms_bk_pctlaw0828 SELECT * FROM monthly_salaries WHERE employee_id=$eid AND school_year IN ('2025-2026','2026-2027')");
            }
            $db->prepare("UPDATE employee_bonuses SET value_type='percent', amount=?, currency='LBP' WHERE id=?")->execute([$best, $c['bid']]);
            // بند 2026-2027 المنسوخ (مبلغ) → نفس نسبته
            $db->prepare("UPDATE employee_bonuses SET value_type='percent', amount=?, currency='LBP'
                WHERE employee_id=? AND bonus_type='prime_fixe' AND is_active=1 AND value_type='amount'
                  AND start_month IS NULL AND end_month IS NULL AND school_year='2026-2027'")->execute([$best, $eid]);
            recalcEmployeeYear($eid, '2025-2026');
            if ((int)$db->query("SELECT COUNT(*) FROM monthly_salaries WHERE employee_id=$eid AND school_year='2026-2027'")->fetchColumn()) {
                recalcEmployeeYear($eid, '2026-2027');
            }
            $didN++;
        }
        if ($didN >= $batch) { setSetting('heal_percent_law_progress', 'working... last batch=' . $didN); return; }
        // خلصت: كل الباقي استثناءات
        setSetting('heal_percent_law_20260828', 'done: exceptions=' . count($skips) . ($skips ? ' | ' . implode('؛ ', array_slice($skips, 0, 60)) : ''));
        setSetting('heal_percent_law_progress', 'done');
    } catch (Throwable $e) {
        try { setSetting('heal_percent_law_progress', 'err: ' . mb_substr($e->getMessage(), 0, 200)); } catch (Throwable $e2) {}
    }
}

/**
 * 🔄 مزامنة بنود «الأجر الإضافي» من الكمبيوتر للأونلاين (2026-08-28، امتداد «طبق القانون
 * على الجميع»): تبيّن أن ملاك البشارة (وربما غيرهم) أونلاين **بلا بنود إضافي إطلاقاً**
 * وأشهرهم بإضافي 0 (متل قصة تيا) بينما الكمبيوتر هو المصدر الصحيح المطابق لكشوفه.
 * يقرأ لقطة tools/data/prime_snapshot_20260828.json (كل بنود الإضافي الفعّالة محلياً بعد
 * تطبيق القانون) ويطابق بالاسم (مدرسة+اسم+أب+شهرة)، يخلق/يوحّد البند ويعيد حساب سنته.
 * دفعات + يتخطّى من بنده مطابقاً وإضافيه المخزّن ليس صفراً (فلا يلمس السليم) + يتخطّى
 * المحميّين (ريتا مارون/ماريا الياس) والغامض اسمياً (يسجَّل).
 */
function healPrimeSnapshotSync20260828() {
    try {
        $file = dirname(__DIR__) . '/tools/data/prime_snapshot_20260828.json';
        if (!is_file($file)) { setSetting('heal_prime_snapshot_20260828', 'skip: no snapshot file'); return; }
        // نسخة اللقطة جزء من فلاغ الإتمام — لقطة جديدة (مثلاً بعد إضافة اسم الأم للتمييز) تعيد التشغيل
        $ver = substr(md5_file($file), 0, 8);
        if (strpos((string)getSetting('heal_prime_snapshot_20260828', ''), 'done@' . $ver) === 0) return;
        $snap = json_decode((string)file_get_contents($file), true);
        if (!is_array($snap) || !$snap) { setSetting('heal_prime_snapshot_20260828', 'skip: empty snapshot'); return; }
        $db = getDB();
        require_once __DIR__ . '/payroll_calculator.php';
        // تجميع اللقطة موظفاً-موظفاً (المقارنة كمجموعة بنود كاملة — بند-ببند كان يتأرجح عند تعدّد البنود)
        $byEmp = [];
        foreach ($snap as $r) $byEmp[$r['school'] . '|' . $r['f'] . '|' . $r['fa'] . '|' . ($r['mo'] ?? '') . '|' . $r['l']][] = $r;
        $batch = 10; $didN = 0; $amb = []; $miss = [];
        $key = function ($vt, $a, $c, $sy, $sm, $em) {
            return $vt . '|' . number_format((float)$a, 2, '.', '') . '|' . $c . '|' . ($sy ?? '~') . '|' . ($sm ?? '~') . '|' . ($em ?? '~');
        };
        foreach ($byEmp as $ek => $rows) {
            [$school, $f, $fa, $mo, $l] = explode('|', $ek);
            // المحميّان (سلفتاهما موثّقتان بالمليم)
            if (($f === 'ريتا' && strpos($fa, 'مارون') === 0 && strpos($l, 'حليحل') !== false)
             || ($f === 'ماريا' && strpos($fa, 'الياس') === 0 && strpos($l, 'حليحل') !== false)) continue;
            $sid = (int)$db->query("SELECT id FROM schools WHERE name_ar = " . $db->quote($school) . " AND is_deleted=0 LIMIT 1")->fetchColumn();
            if (!$sid) { $miss[] = 'مدرسة:' . $school; continue; }
            // سلّم التمييز (تنبيه المستخدم: «في اسم وعيلة نفس الشي بس بيختلف اسم الأب أو الأم»):
            // ١) اسم+شهرة+أب ٢) اسم+شهرة+أم ٣) اسم+شهرة+أب+أم ٤) اسم+شهرة فقط — أول درجة تعطي شخصاً واحداً بالضبط
            $ladder = [
                ["AND COALESCE(father_name_ar,'')=?", [$fa]],
                ["AND COALESCE(mother_first_name,'')=?", [$mo]],
                ["AND COALESCE(father_name_ar,'')=? AND COALESCE(mother_first_name,'')=?", [$fa, $mo]],
                ["", []],
            ];
            $ids = [];
            foreach ($ladder as [$cond, $extra]) {
                $st = $db->prepare("SELECT id FROM employees WHERE school_id=? AND is_deleted=0 AND first_name_ar=? AND last_name_ar=? $cond");
                $st->execute(array_merge([$sid, $f, $l], $extra));
                $got = $st->fetchAll(PDO::FETCH_COLUMN);
                if (count($got) === 1) { $ids = $got; break; }
                if (!$ids) $ids = $got; // للتقرير: آخر عدّ غير الصفري
            }
            if (count($ids) !== 1) { $amb[] = $f . ' ' . $l . '×' . count($ids); continue; }
            $eid = (int)$ids[0];
            // مجموعة بنوده الحالية مقابل مجموعة اللقطة
            $curRows = $db->query("SELECT value_type, amount, currency, school_year, start_month, end_month
                FROM employee_bonuses WHERE employee_id=$eid AND bonus_type='prime_fixe' AND is_active=1")->fetchAll(PDO::FETCH_ASSOC);
            $cur = []; $want = [];
            foreach ($curRows as $c1) $cur[] = $key($c1['value_type'], $c1['amount'], $c1['currency'], $c1['school_year'], $c1['start_month'], $c1['end_month']);
            foreach ($rows as $r1) $want[] = $key($r1['vt'], $r1['a'], $r1['c'], $r1['sy'], $r1['sm'], $r1['em']);
            sort($cur); sort($want);
            // إضافي أول أشهر 2025-2026 (يكشف «بند موجود لكن الأشهر بلا إضافي» — قصة تيا)
            $octPrime = (int)$db->query("SELECT prime_fixe_lbp FROM monthly_salaries WHERE employee_id=$eid AND school_year='2025-2026' ORDER BY year, month LIMIT 1")->fetchColumn();
            $n25 = (int)$db->query("SELECT COUNT(*) FROM monthly_salaries WHERE employee_id=$eid AND school_year='2025-2026'")->fetchColumn();
            $hasFullYear2526 = false;
            foreach ($rows as $r1) if ($r1['sm'] === null && ($r1['sy'] === null || $r1['sy'] === '2025-2026')) $hasFullYear2526 = true;
            if ($cur === $want && ($octPrime > 0 || !$hasFullYear2526 || $n25 === 0)) continue; // سليم — لا لمس
            if ($didN >= $batch) { setSetting('heal_prime_snapshot_progress', 'working... batch=' . $didN); return; }
            // إعادة بناء بنوده من اللقطة (المصدر الصحيح) ثم إعادة حساب سنته
            $db->exec("UPDATE employee_bonuses SET is_active=0 WHERE employee_id=$eid AND bonus_type='prime_fixe' AND is_active=1");
            $ins = $db->prepare("INSERT INTO employee_bonuses (employee_id, bonus_type, period_number, school_year, amount, value_type, currency, start_month, end_month, is_active)
                VALUES (?, 'prime_fixe', ?, ?, ?, ?, ?, ?, ?, 1)");
            $pn = 0;
            foreach ($rows as $r1) $ins->execute([$eid, ++$pn, $r1['sy'], $r1['a'], $r1['vt'], $r1['c'], $r1['sm'], $r1['em']]);
            if ($n25 > 0) recalcEmployeeYear($eid, '2025-2026');
            $didN++;
        }
        if ($didN >= $batch) { setSetting('heal_prime_snapshot_progress', 'working... batch=' . $didN); return; }
        setSetting('heal_prime_snapshot_20260828', 'done@' . $ver . ': غامض=' . count($amb) . ($amb ? ' [' . implode('؛', array_slice($amb, 0, 20)) . ']' : '')
            . ' مفقود=' . count($miss) . ($miss ? ' [' . implode('؛', array_slice(array_unique($miss), 0, 10)) . ']' : ''));
        setSetting('heal_prime_snapshot_progress', 'done');
    } catch (Throwable $e) {
        try { setSetting('heal_prime_snapshot_progress', 'err: ' . mb_substr($e->getMessage(), 0, 200)); } catch (Throwable $e2) {}
    }
}

/**
 * 🎓 شيرا انطوان العاقوري (البشارة) — «عندها إجازة تعليمية» (المستخدم 2026-08-29).
 * خانة شهادتها كانت فاضية فعاملها البرنامج كدرجة دخول 1 → درجة 18 (أساس 1,695,000) بدل
 * القانون، والإضافي انحطّ رقماً جامداً (68,850,000) يعوّض النقص فيطلع المجموع صحيحاً والتقسيم غلط.
 * الشفاء (بالاسم، مرّة واحدة): الشهادة = إجازة تعليمية (درجة دخول 15) → إعادة بناء الدرجات حسب
 * القانون (15 + 5.5 عادية + 10.5 استثنائية = 31 → 2,625,000) → الإضافي نسبة 45٪ متل رفقاتها
 * بقاعدة ÷1500 (= 70,000,000) → إعادة حساب 2025-2026 وما بعدها. نسخة قبل التعديل بالإعداد bk_chira_20260829.
 */
function healChiraTaalimiya20260829() {
    try {
        if (strpos((string)getSetting('heal_chira_taalimiya_20260829', ''), 'done') === 0) return;
        $db = getDB();
        $sid = $db->query("SELECT id FROM schools WHERE name_ar LIKE 'مدرسة سيدة البشارة%' AND is_deleted=0 LIMIT 1")->fetchColumn();
        if (!$sid) { setSetting('heal_chira_taalimiya_20260829', 'done: skip no school'); return; }
        $st = $db->prepare("SELECT * FROM employees WHERE school_id=? AND is_deleted=0 AND employee_type='enseignant_titulaire'
            AND first_name_ar='شيرا' AND last_name_ar LIKE '%عاقوري%' AND father_name_ar LIKE 'انطوان%' LIMIT 1");
        $st->execute([(int)$sid]);
        $emp = $st->fetch(PDO::FETCH_ASSOC);
        if (!$emp) { setSetting('heal_chira_taalimiya_20260829', 'done: skip not found'); return; }
        $eid = (int)$emp['id'];
        require_once __DIR__ . '/payroll_calculator.php';
        // نسخة قبل التعديل (الشهادة/الدرجات/سجلّ الدرجات/بند الإضافي/أشهر 2025-2026)
        $bk = [
            'emp' => ['diploma' => $emp['diploma'], 'starting_grade' => $emp['starting_grade'], 'current_grade' => $emp['current_grade']],
            'grades' => $db->query("SELECT * FROM employee_grade_history WHERE employee_id=$eid ORDER BY id")->fetchAll(PDO::FETCH_ASSOC),
            'bonuses' => $db->query("SELECT * FROM employee_bonuses WHERE employee_id=$eid")->fetchAll(PDO::FETCH_ASSOC),
            'months' => $db->query("SELECT year, month, grade_at_month, base_salary_lbp, echelon_value_lbp, base_plus_echelon_lbp, prime_fixe_lbp, net_salary_lbp, total_due_lbp
                FROM monthly_salaries WHERE employee_id=$eid AND (year*100+month) >= 202510 ORDER BY year, month")->fetchAll(PDO::FETCH_ASSOC),
        ];
        setSetting('bk_chira_20260829', json_encode($bk, JSON_UNESCAPED_UNICODE));
        $before = $db->query("SELECT base_plus_echelon_lbp b, prime_fixe_lbp p FROM monthly_salaries WHERE employee_id=$eid AND year=2025 AND month=11 LIMIT 1")->fetch(PDO::FETCH_ASSOC) ?: ['b' => 0, 'p' => 0];
        // ① الشهادة = إجازة تعليمية (درجة الدخول من جدول الشهادات)
        $sg = $db->query("SELECT starting_grade FROM diploma_starting_grades WHERE diploma_code='ijaza_taalimiya'")->fetchColumn();
        $sg = ($sg === false) ? 15 : (float)$sg;
        $db->prepare("UPDATE employees SET diploma='ijaza_taalimiya', starting_grade=? WHERE id=?")->execute([$sg, $eid]);
        // ② إعادة بناء الدرجات حسب القانون (المصدر الواحد)
        $r = buildLegalGradeHistory($eid);
        // ③ الإضافي = نسبة 45٪ متل رفقاتها (بند 2025-2026 الفعّال، وإلا يُخلَق)
        $b = $db->prepare("SELECT id FROM employee_bonuses WHERE employee_id=? AND bonus_type='prime_fixe' AND is_active=1
            AND (school_year IS NULL OR school_year='2025-2026') ORDER BY id LIMIT 1");
        $b->execute([$eid]);
        $bid = (int)$b->fetchColumn();
        if ($bid > 0) {
            $db->prepare("UPDATE employee_bonuses SET value_type='percent', amount=45, currency='LBP', start_month=NULL, end_month=NULL WHERE id=?")->execute([$bid]);
            $db->prepare("UPDATE employee_bonuses SET is_active=0 WHERE employee_id=? AND bonus_type='prime_fixe' AND is_active=1 AND id<>? AND (school_year IS NULL OR school_year='2025-2026')")->execute([$eid, $bid]);
        } else {
            $db->prepare("INSERT INTO employee_bonuses (employee_id, bonus_type, period_number, school_year, amount, value_type, currency, start_month, end_month, is_active)
                VALUES (?, 'prime_fixe', 1, '2025-2026', 45, 'percent', 'LBP', NULL, NULL, 1)")->execute([$eid]);
        }
        // ④ إعادة حساب 2025-2026 وأي سنة لاحقة مخزّنة
        $years = $db->query("SELECT DISTINCT school_year FROM monthly_salaries WHERE employee_id=$eid AND (year*100+month) >= 202510 ORDER BY school_year")->fetchAll(PDO::FETCH_COLUMN);
        if (!in_array('2025-2026', $years, true)) $years[] = '2025-2026';
        $n = 0;
        foreach ($years as $sy) $n += (int)recalcEmployeeYear($eid, $sy);
        $after = $db->query("SELECT base_plus_echelon_lbp b, prime_fixe_lbp p, net_salary_lbp n FROM monthly_salaries WHERE employee_id=$eid AND year=2025 AND month=11 LIMIT 1")->fetch(PDO::FETCH_ASSOC) ?: ['b' => 0, 'p' => 0, 'n' => 0];
        setSetting('heal_chira_taalimiya_20260829', 'done: emp=' . $eid . ' grade ' . $emp['current_grade'] . '→' . $r['final_grade']
            . ' | Nov base ' . $before['b'] . '→' . $after['b'] . ' prime ' . $before['p'] . '→' . $after['p'] . ' net=' . $after['n'] . ' recalc=' . $n);
    } catch (Throwable $e) {
        try { setSetting('heal_chira_taalimiya_20260829', 'err: ' . mb_substr($e->getMessage(), 0, 200)); } catch (Throwable $e2) {}
    }
}

/**
 * 🎓 ماريا اديب اسعد (البشارة) — «حطّيتلها تاريخ دخول الملاك = تاريخ دخول المدرسة» + «طبّق 45٪ على راتبها
 * بعد التدرّج مرّة وحدة لنفس الفترة» (المستخدم 2026-08-29). أونلاين صار ملاكها 1/10/2009 → درجة 39 (3,445,000)
 * بالقانون، لكن إضافيها انحسب مرّتين (بند نسبة 45٪ + البند القديم الجامد 89,610,000 فعّالان معاً = 181,610,000).
 * الشفاء (بالاسم، مرّة واحدة):
 * ① الملاك = دخول المدرسة (يعمّم قراره على النسختين) → إعادة بناء الدرجات حسب القانون
 * ② الإضافي بند واحد = نسبة 45٪ لكل السنة (يُطفأ أي مبلغ ثابت لكل السنة) → إعادة حساب 2025-2026
 * ③ عام: أي موظف عنده «أجر إضافي» نسبةً لكل السنة + مبلغاً ثابتاً لكل السنة معاً (ازدواج) → يُطفأ المبلغ
 *    ويُعاد حسابه، وتُسجَّل الأسماء بالفلاغ. نسخة قبل التعديل: bk_maria_20260829.
 */
function healMariaMalak20260829() {
    try {
        if (strpos((string)getSetting('heal_maria_malak_20260829', ''), 'done') === 0) return;
        $db = getDB();
        require_once __DIR__ . '/payroll_calculator.php';
        $log = [];
        $fullYearSql = "(start_month IS NULL OR (start_month=10 AND end_month=9))";
        $sid = $db->query("SELECT id FROM schools WHERE name_ar LIKE 'مدرسة سيدة البشارة%' AND is_deleted=0 LIMIT 1")->fetchColumn();
        $emp = null;
        if ($sid) {
            $st = $db->prepare("SELECT * FROM employees WHERE school_id=? AND is_deleted=0 AND employee_type='enseignant_titulaire'
                AND first_name_ar='ماريا' AND last_name_ar LIKE 'اسعد%' AND father_name_ar LIKE 'اديب%' LIMIT 1");
            $st->execute([(int)$sid]);
            $emp = $st->fetch(PDO::FETCH_ASSOC) ?: null;
        }
        if ($emp) {
            $eid = (int)$emp['id'];
            setSetting('bk_maria_20260829', json_encode([
                'emp' => ['titularization_date' => $emp['titularization_date'], 'current_grade' => $emp['current_grade'], 'diploma' => $emp['diploma']],
                'grades' => $db->query("SELECT * FROM employee_grade_history WHERE employee_id=$eid ORDER BY id")->fetchAll(PDO::FETCH_ASSOC),
                'bonuses' => $db->query("SELECT * FROM employee_bonuses WHERE employee_id=$eid")->fetchAll(PDO::FETCH_ASSOC),
                'months' => $db->query("SELECT year, month, grade_at_month, base_plus_echelon_lbp, prime_fixe_lbp, net_salary_lbp, total_due_lbp FROM monthly_salaries WHERE employee_id=$eid AND (year*100+month)>=202510 ORDER BY year, month")->fetchAll(PDO::FETCH_ASSOC),
            ], JSON_UNESCAPED_UNICODE));
            $before = $db->query("SELECT base_plus_echelon_lbp b, prime_fixe_lbp p FROM monthly_salaries WHERE employee_id=$eid AND year=2025 AND month=11 LIMIT 1")->fetch(PDO::FETCH_ASSOC) ?: ['b'=>0,'p'=>0];
            // ① الملاك = دخول المدرسة (قراره)
            if (!empty($emp['hire_date']) && $emp['titularization_date'] !== $emp['hire_date']) {
                $db->prepare("UPDATE employees SET titularization_date=? WHERE id=?")->execute([$emp['hire_date'], $eid]);
            }
            if (empty($emp['diploma'])) $db->prepare("UPDATE employees SET diploma='ijaza_taalimiya', starting_grade=15 WHERE id=?")->execute([$eid]);
            $r = buildLegalGradeHistory($eid);
            // ② بند واحد: نسبة 45٪ لكل السنة
            $pct = $db->query("SELECT id FROM employee_bonuses WHERE employee_id=$eid AND bonus_type='prime_fixe' AND is_active=1 AND value_type='percent'
                AND (school_year IS NULL OR school_year='2025-2026') AND $fullYearSql ORDER BY id LIMIT 1")->fetchColumn();
            if ($pct) {
                $db->exec("UPDATE employee_bonuses SET amount=45, currency='LBP' WHERE id=" . (int)$pct);
            } else {
                $db->prepare("INSERT INTO employee_bonuses (employee_id, bonus_type, period_number, school_year, amount, value_type, currency, start_month, end_month, is_active)
                    VALUES (?, 'prime_fixe', 1, '2025-2026', 45, 'percent', 'LBP', NULL, NULL, 1)")->execute([$eid]);
                $pct = (int)$db->lastInsertId();
            }
            $off = $db->exec("UPDATE employee_bonuses SET is_active=0 WHERE employee_id=$eid AND bonus_type='prime_fixe' AND is_active=1 AND id<>" . (int)$pct
                . " AND (school_year IS NULL OR school_year='2025-2026') AND $fullYearSql");
            $n = (int)recalcEmployeeYear($eid, '2025-2026');
            $after = $db->query("SELECT base_plus_echelon_lbp b, prime_fixe_lbp p, net_salary_lbp n FROM monthly_salaries WHERE employee_id=$eid AND year=2025 AND month=11 LIMIT 1")->fetch(PDO::FETCH_ASSOC) ?: ['b'=>0,'p'=>0,'n'=>0];
            $log[] = 'ماريا emp=' . $eid . ' grade ' . $emp['current_grade'] . '→' . $r['final_grade'] . ' | Nov base ' . $before['b'] . '→' . $after['b']
                . ' prime ' . $before['p'] . '→' . $after['p'] . ' net=' . $after['n'] . ' off=' . (int)$off . ' recalc=' . $n;
        } else {
            $log[] = 'ماريا: not found';
        }
        // ③ عام: ازدواج نسبة + مبلغ لكل السنة عند غيرها
        $dups = $db->query("SELECT b.employee_id, CONCAT(e.first_name_ar,' ',e.last_name_ar) nm FROM employee_bonuses b JOIN employees e ON e.id=b.employee_id
            WHERE b.bonus_type='prime_fixe' AND b.is_active=1 AND (b.school_year IS NULL OR b.school_year='2025-2026') AND $fullYearSql AND e.is_deleted=0
            GROUP BY b.employee_id HAVING SUM(b.value_type='percent')>=1 AND SUM(b.value_type='amount')>=1")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($dups as $d) {
            $eid2 = (int)$d['employee_id'];
            $db->exec("UPDATE employee_bonuses SET is_active=0 WHERE employee_id=$eid2 AND bonus_type='prime_fixe' AND is_active=1 AND value_type='amount'
                AND (school_year IS NULL OR school_year='2025-2026') AND $fullYearSql");
            recalcEmployeeYear($eid2, '2025-2026');
            $log[] = 'ازدواج مُطفأ: ' . $d['nm'] . ' (' . $eid2 . ')';
        }
        setSetting('heal_maria_malak_20260829', 'done: ' . implode(' | ', $log));
    } catch (Throwable $e) {
        try { setSetting('heal_maria_malak_20260829', 'err: ' . mb_substr($e->getMessage(), 0, 200)); } catch (Throwable $e2) {}
    }
}

/**
 * 👻 كلاديس الصباغ (البشارة، موظفة) — «وين محطّطلها أجر إضافي مش مبيّن بملفها» (2026-08-29):
 * أونلاين أشهرها المخزّنة فيها إضافي 751,000,000 بلا أي سطر بملفها: سطرٌ أُدخل ثم حُذف محواً،
 * و«تركيب العلاوات» للمنقولين لا يلمس الأشهر إن لم يجد أي سطر (حماية المنقول) فبقي الرقم عالقاً.
 * الحل الجذري بالكود: الحذف صار إطفاءً (is_active=0) فيُصفَّر تلقائياً. وهذا الشفاء (بالاسم، مرّة):
 * يزرع لها سطراً مطفأً لكل سنة فيها إضافي عالق بلا أسطر ثم يعيد الحساب → يصير الإضافي 0 والصافي يتصحّح.
 * ويسجّل بالفلاغ أسماء أي «أشباح» مماثلة عند غيرها (بلا لمس) للمراجعة.
 */
function healGladisGhostPrime20260829() {
    try {
        if (strpos((string)getSetting('heal_gladis_ghost_20260829', ''), 'done') === 0) return;
        $db = getDB();
        require_once __DIR__ . '/payroll_calculator.php';
        $log = [];
        $ghostSql = "SELECT ms.employee_id, ms.school_year, MAX(ms.prime_fixe_lbp) p, MAX(ms.aide_complementaire_lbp) a
            FROM monthly_salaries ms JOIN employees e ON e.id = ms.employee_id
            WHERE e.is_deleted = 0 AND e.employee_type <> 'enseignant_titulaire'
              AND COALESCE(e.base_salary_usd,0) = 0 AND COALESCE(e.contract_salary_lbp,0) = 0
              AND ms.school_year >= '2025-2026' AND (ms.prime_fixe_lbp > 0 OR ms.aide_complementaire_lbp > 0)
              AND NOT EXISTS (SELECT 1 FROM employee_bonuses b WHERE b.employee_id = ms.employee_id
                    AND b.bonus_type IN ('prime_fixe','aide_complementaire') AND (b.school_year IS NULL OR b.school_year = ms.school_year))
            GROUP BY ms.employee_id, ms.school_year";
        $ghosts = $db->query($ghostSql)->fetchAll(PDO::FETCH_ASSOC);
        $sid = $db->query("SELECT id FROM schools WHERE name_ar LIKE 'مدرسة سيدة البشارة%' AND is_deleted=0 LIMIT 1")->fetchColumn();
        $gid = 0;
        if ($sid) {
            $st = $db->prepare("SELECT id FROM employees WHERE school_id=? AND is_deleted=0 AND first_name_ar LIKE 'كلاديس%' AND last_name_ar LIKE '%الصباغ%' LIMIT 1");
            $st->execute([(int)$sid]); $gid = (int)$st->fetchColumn();
        }
        $fixed = 0; $others = [];
        foreach ($ghosts as $g) {
            $eid = (int)$g['employee_id'];
            if ($eid === $gid && $gid > 0) {
                $before = $db->query("SELECT prime_fixe_lbp, net_salary_lbp FROM monthly_salaries WHERE employee_id=$eid AND school_year=" . $db->quote($g['school_year']) . " ORDER BY year, month LIMIT 1 OFFSET 1")->fetch(PDO::FETCH_ASSOC);
                $db->prepare("INSERT INTO employee_bonuses (employee_id, bonus_type, period_number, school_year, amount, value_type, currency, start_month, end_month, is_active)
                    VALUES (?, 'prime_fixe', 99, ?, 0, 'amount', 'LBP', NULL, NULL, 0)")->execute([$eid, $g['school_year']]);
                $n = recalcEmployeeYear($eid, $g['school_year']);
                $after = $db->query("SELECT prime_fixe_lbp, net_salary_lbp FROM monthly_salaries WHERE employee_id=$eid AND school_year=" . $db->quote($g['school_year']) . " ORDER BY year, month LIMIT 1 OFFSET 1")->fetch(PDO::FETCH_ASSOC);
                $log[] = 'كلاديس ' . $g['school_year'] . ': prime ' . ($before['prime_fixe_lbp'] ?? '?') . '→' . ($after['prime_fixe_lbp'] ?? '?') . ' net ' . ($before['net_salary_lbp'] ?? '?') . '→' . ($after['net_salary_lbp'] ?? '?') . ' (' . $n . ')';
                $fixed++;
            } else {
                $nm = $db->query("SELECT CONCAT(first_name_ar,' ',last_name_ar) FROM employees WHERE id=$eid")->fetchColumn();
                $others[] = $nm . ' [' . $g['school_year'] . ': ' . (int)$g['p'] . '/' . (int)$g['a'] . ']';
            }
        }
        if (!$fixed) $log[] = 'كلاديس: لا إضافي عالق';
        setSetting('heal_gladis_ghost_20260829', 'done: ' . implode(' | ', $log) . ($others ? ' | أشباح أخرى (بلا لمس): ' . implode('؛ ', array_slice($others, 0, 15)) : ' | لا أشباح أخرى'));
    } catch (Throwable $e) {
        try { setSetting('heal_gladis_ghost_20260829', 'err: ' . mb_substr($e->getMessage(), 0, 200)); } catch (Throwable $e2) {}
    }
}

/**
 * 🚑 استرجاع الرواتب المصفَّرة أونلاين (2026-08-29 — «شيك على كل البرنامج، ما بدي أغلاط»):
 * بتاريخ 2026-08-20 شفاء تكميل العلاوات استدعى المحرّك الكامل مباشرةً لموظفين ومتعاقدين «منقولين
 * بلا إعداد» (أساسهم بالإعداد صفر) فصفّر أساسهم وصافيهم بأشهر 2025-2026 أونلاين (عبرا 43، الانتقال 11،
 * النياح 7، البشارة 8، النجاة 7…) بينما النسخة المحلية (المدقَّقة على كشوفه بالمليم) سليمة.
 * هذا الشفاء يسترجع من لقطة tools/data/rows_snapshot_20260829.json (الصفوف المحلية السليمة) فقط
 * الصفوف التي أساسها صفر هنا وأساسها > 0 باللقطة (نفس الموظف/السنة/الشهر) — كل الأعمدة المالية —
 * ثم يعيد «تركيب العلاوات» بأسطر الموظف الحالية. ويعيد أسطر الإضافي الناقصة لخمسة متعاقدين بالبشارة
 * ويحوّل إضافي غادة باصيلا وابتسام أبو ضاهر إلى نسبة 45٪ (= كشفه بالمليم). نسخة قبل التعديل:
 * _ms_bk_restore20260829. يعمل بالمعرّف + تحقّق الاسم (الاسم والشهرة نفسهما).
 */
function healRestoreZeroedRows20260829() {
    try {
        if (strpos((string)getSetting('heal_restore_zeroed_20260829', ''), 'done') === 0) return;
        $db = getDB();
        require_once __DIR__ . '/payroll_calculator.php';
        $file = dirname(__DIR__) . '/tools/data/rows_snapshot_20260829.json';
        if (!is_file($file)) { setSetting('heal_restore_zeroed_20260829', 'err: no snapshot'); return; }
        $snap = json_decode((string)file_get_contents($file), true);
        if (!$snap || empty($snap['rows'])) { setSetting('heal_restore_zeroed_20260829', 'err: bad snapshot'); return; }
        $db->exec("CREATE TABLE IF NOT EXISTS _ms_bk_restore20260829 LIKE monthly_salaries");
        $cols = ['base_salary_lbp','echelon_value_lbp','base_plus_echelon_lbp','extra_lbp','prime_fixe_lbp','aide_complementaire_lbp','transport_complement_lbp','echelon_to_caisse_lbp','caisse_amount_lbp','eoc_grade_lbp','cnss_amount_lbp','taxable_base_lbp','income_tax_lbp','total_retenues_lbp','net_salary_lbp','family_allowance_lbp','transport_lbp','total_due_lbp','exchange_rate','net_salary_usd','total_due_usd','school_cnss_8_lbp','school_eoc_6_lbp','school_family_comp_6_lbp','school_end_of_service_8_5_lbp','grade_at_month'];
        $empQ = $db->prepare("SELECT id, first_name_ar, last_name_ar, employee_type, base_salary_usd, contract_salary_lbp, is_deleted FROM employees WHERE id=?");
        $rowQ = $db->prepare("SELECT id, base_plus_echelon_lbp, extra_lbp, prime_fixe_lbp, aide_complementaire_lbp, total_retenues_lbp, net_salary_lbp, transport_lbp, family_allowance_lbp, total_due_lbp FROM monthly_salaries WHERE employee_id=? AND year=? AND month=? LIMIT 1");
        // الصف «غير المتّسق» = صافيه ≠ (الإجمالي − المحسومات) أو مستحقّه ≠ (الصافي + النقل + العائلية) — يُستبدل بالصف المدقَّق
        $inconsistent = function (array $c): bool {
            $gross = (int)$c['base_plus_echelon_lbp'] + (int)$c['extra_lbp'] + (int)$c['prime_fixe_lbp'] + (int)$c['aide_complementaire_lbp'];
            return abs($gross - (int)$c['total_retenues_lbp'] - (int)$c['net_salary_lbp']) > 1
                || abs((int)$c['net_salary_lbp'] + (int)$c['transport_lbp'] + (int)($c['family_allowance_lbp'] ?? 0) - (int)$c['total_due_lbp']) > 1;
        };
        $upd = $db->prepare("UPDATE monthly_salaries SET " . implode(', ', array_map(fn($c) => "$c=?", $cols)) . ", is_calculated=1 WHERE id=?");
        $touched = []; $restored = 0; $skipName = []; $configured = []; $recalcCfg = 0; $prunedCfg = 0;
        $empCache = [];
        foreach ($snap['rows'] as $r) {
            $eid = (int)$r['employee_id'];
            if (!isset($empCache[$eid])) { $empQ->execute([$eid]); $empCache[$eid] = $empQ->fetch(PDO::FETCH_ASSOC) ?: false; }
            $e = $empCache[$eid];
            if (!$e || (int)$e['is_deleted'] === 1) continue;
            if ($e['employee_type'] === 'enseignant_titulaire' || (float)$e['base_salary_usd'] > 0 || (float)$e['contract_salary_lbp'] > 0 || isLaborLawSalary($e)) { $configured[$eid] = 1; continue; } // له إعداد → المحرّك سيّده (أدناه)
            if (trim((string)$e['first_name_ar']) !== trim((string)$r['f']) || trim((string)$e['last_name_ar']) !== trim((string)$r['l'])) { $skipName[$eid] = $r['f'] . ' ' . $r['l']; continue; }
            $rowQ->execute([$eid, (int)$r['year'], (int)$r['month']]);
            $cur = $rowQ->fetch(PDO::FETCH_ASSOC);
            if (!$cur || (int)$r['base_plus_echelon_lbp'] <= 0) continue;
            if ((int)$cur['base_plus_echelon_lbp'] > 0 && !$inconsistent($cur)) continue; // فقط المصفَّر أو غير المتّسق هنا، والسليم باللقطة
            $db->exec("INSERT IGNORE INTO _ms_bk_restore20260829 SELECT * FROM monthly_salaries WHERE id=" . (int)$cur['id']);
            $vals = []; foreach ($cols as $c) $vals[] = $r[$c];
            $vals[] = (int)$cur['id'];
            $upd->execute($vals);
            $restored++; $touched[$eid] = 1;
        }
        // أعِد تركيب العلاوات الحالية (أسطر الملف أونلاين) على الصفوف المسترجَعة
        foreach (array_keys($touched) as $eid) { try { recalcEmployeeYear($eid, '2025-2026'); } catch (Throwable $e) {} }
        // من له إعداد راتب هنا (عقد/دولار أدخله المستخدم): صفوفه المصفَّرة/غير المتّسقة تُعاد من المحرّك نفسه،
        // وصفوف الأشهر خارج أشهر دفعه (عقد 10 أشهر → لا آب/أيلول) تُزال (بنسخة) — كانت بقايا تصفير 20-08.
        foreach (array_keys($configured) as $eid) {
            $pm = (int)$db->query("SELECT payment_months_per_year FROM employees WHERE id=$eid")->fetchColumn();
            $bad = $db->query("SELECT id, month FROM monthly_salaries WHERE employee_id=$eid AND school_year='2025-2026' AND (base_plus_echelon_lbp=0
                OR ABS((base_plus_echelon_lbp+extra_lbp+prime_fixe_lbp+aide_complementaire_lbp)-total_retenues_lbp-net_salary_lbp)>1
                OR ABS(net_salary_lbp+transport_lbp+COALESCE(family_allowance_lbp,0)-total_due_lbp)>1)")->fetchAll(PDO::FETCH_ASSOC);
            if (!$bad) continue;
            if ($pm === 10) {
                foreach ($bad as $b) if (in_array((int)$b['month'], [8, 9], true)) {
                    $db->exec("INSERT IGNORE INTO _ms_bk_restore20260829 SELECT * FROM monthly_salaries WHERE id=" . (int)$b['id']);
                    $prunedCfg += (int)$db->exec("DELETE FROM monthly_salaries WHERE id=" . (int)$b['id']);
                }
            }
            try { recalcEmployeeYear($eid, '2025-2026'); $recalcCfg++; } catch (Throwable $e) {}
        }
        // تغريد غدار (البشارة، متعاقدة غير خاضعة بكشفه — قرار 2026-08-27): لا صفوف لها بالنسخة المدقَّقة → تُزال صفوفها هنا (بنسخة)
        $tg = 0;
        $sidB = $db->query("SELECT id FROM schools WHERE name_ar LIKE 'مدرسة سيدة البشارة%' AND is_deleted=0 LIMIT 1")->fetchColumn();
        if ($sidB) {
            $st = $db->prepare("SELECT id FROM employees WHERE school_id=? AND is_deleted=0 AND first_name_ar='تغريد' AND last_name_ar LIKE 'غدار%' AND employee_type='enseignant_contractuel' LIMIT 1");
            $st->execute([(int)$sidB]); $tid = (int)$st->fetchColumn();
            if ($tid) {
                $db->exec("INSERT IGNORE INTO _ms_bk_restore20260829 SELECT * FROM monthly_salaries WHERE employee_id=$tid AND school_year='2025-2026'");
                $tg = $db->exec("DELETE FROM monthly_salaries WHERE employee_id=$tid AND school_year='2025-2026'");
            }
        }
        // أسطر الإضافي الناقصة (البشارة) — إن غاب سطر إضافي فعّال بنفس السنة
        $insB = 0;
        foreach ($snap['bonuses'] ?? [] as $b) {
            $eid = (int)$b['employee_id'];
            $empQ->execute([$eid]); $e = $empQ->fetch(PDO::FETCH_ASSOC);
            if (!$e || (int)$e['is_deleted'] === 1) continue;
            if (trim((string)$e['first_name_ar']) !== trim((string)$b['f']) || trim((string)$e['last_name_ar']) !== trim((string)$b['l'])) continue;
            $has = $db->prepare("SELECT 1 FROM employee_bonuses WHERE employee_id=? AND bonus_type='prime_fixe' AND is_active=1 AND (school_year IS NULL OR school_year='2025-2026') LIMIT 1");
            $has->execute([$eid]);
            if ($has->fetchColumn()) continue;
            $db->prepare("INSERT INTO employee_bonuses (employee_id, bonus_type, period_number, school_year, amount, value_type, currency, start_month, end_month, is_active) VALUES (?, 'prime_fixe', 1, '2025-2026', ?, ?, ?, ?, ?, 1)")
               ->execute([$eid, $b['amount'], $b['value_type'], $b['currency'], $b['start_month'], $b['end_month']]);
            $insB++; try { recalcEmployeeYear($eid, '2025-2026'); } catch (Throwable $e2) {}
        }
        // غادة باصيلا وابتسام أبو ضاهر (ملاك البشارة): إضافيهما = نسبة المدرسة 45٪ (= كشفه بالمليم على درجتيهما الحاليتين)
        $pct = 0;
        $sid = $db->query("SELECT id FROM schools WHERE name_ar LIKE 'مدرسة سيدة البشارة%' AND is_deleted=0 LIMIT 1")->fetchColumn();
        if ($sid) {
            foreach ([['غادة', 'باصيلا']] as [$fn, $ln]) {
                // عند تكرار الاسم: الملف الذي له رواتب هذه السنة هو الفعلي
                $st = $db->prepare("SELECT e.id FROM employees e WHERE e.school_id=? AND e.is_deleted=0 AND e.employee_type='enseignant_titulaire' AND e.first_name_ar=? AND e.last_name_ar LIKE ?
                    ORDER BY (SELECT COUNT(*) FROM monthly_salaries m WHERE m.employee_id=e.id AND m.school_year='2025-2026') DESC, e.id LIMIT 1");
                $st->execute([(int)$sid, $fn, '%' . $ln . '%']);
                $eid = (int)$st->fetchColumn();
                if (!$eid) continue;
                $has = $db->prepare("SELECT id, value_type, amount FROM employee_bonuses WHERE employee_id=? AND bonus_type='prime_fixe' AND is_active=1 AND (school_year IS NULL OR school_year='2025-2026') AND (start_month IS NULL OR (start_month=10 AND end_month=9)) ORDER BY id");
                $has->execute([$eid]);
                $rows = $has->fetchAll(PDO::FETCH_ASSOC);
                $ok = false;
                foreach ($rows as $rw) if ($rw['value_type'] === 'percent' && (float)$rw['amount'] == 45.0) $ok = true;
                if ($ok) continue;
                foreach ($rows as $rw) $db->exec("UPDATE employee_bonuses SET is_active=0 WHERE id=" . (int)$rw['id']);
                $db->prepare("INSERT INTO employee_bonuses (employee_id, bonus_type, period_number, school_year, amount, value_type, currency, start_month, end_month, is_active) VALUES (?, 'prime_fixe', 1, '2025-2026', 45, 'percent', 'LBP', NULL, NULL, 1)")->execute([$eid]);
                try { recalcEmployeeYear($eid, '2025-2026'); } catch (Throwable $e2) {}
                $pct++;
            }
        }
        setSetting('heal_restore_zeroed_20260829', 'done: restoredRows=' . $restored . ' employees=' . count($touched) . ' cfgRecalc=' . $recalcCfg . ' cfgPruned=' . $prunedCfg . ' bonusRows=' . $insB . ' pct45=' . $pct . ' taghridRows=' . $tg
            . ($skipName ? ' | اسم مختلف (لم يُلمس): ' . implode('؛', array_slice(array_values($skipName), 0, 10)) : ''));
    } catch (Throwable $e) {
        try { setSetting('heal_restore_zeroed_20260829', 'err: ' . mb_substr($e->getMessage(), 0, 200)); } catch (Throwable $e2) {}
    }
}

/**
 * 🧹 (2026-08-29 — الفحص الرسمي) رواتب بعد الترك ضمن السنة + صفوف يتيمة لموظفين محذوفين:
 * يحذف رواتب الموظفين المحذوفين (is_deleted=1) بنسخة _ms_bk_orphans20260829. (أشهر ما بعد الترك ضمن
 * السنة تبقى للمراجعة — قد تكون بقرار المستخدم متل حنان تحومي.)
 */
function healPostDepartureOrphans20260829() {
    try {
        if (strpos((string)getSetting('heal_postleave_orphans_20260829', ''), 'done') === 0) return;
        $db = getDB();
        $n1 = 0; $who = [];
        // (أشهر ما بعد الترك ضمن السنة لا تُحذف — قد تكون بقراره؛ تبقى للمراجعة بالفحص الرسمي)
        $db->exec("CREATE TABLE IF NOT EXISTS _ms_bk_orphans20260829 LIKE monthly_salaries");
        $db->exec("INSERT IGNORE INTO _ms_bk_orphans20260829 SELECT ms.* FROM monthly_salaries ms JOIN employees e ON e.id=ms.employee_id WHERE e.is_deleted=1");
        $n2 = (int)$db->exec("DELETE ms FROM monthly_salaries ms JOIN employees e ON e.id=ms.employee_id WHERE e.is_deleted=1");
        setSetting('heal_postleave_orphans_20260829', 'done: postLeaveRows=' . $n1 . ' [' . implode('؛', array_slice($who, 0, 25)) . '] orphanRows=' . $n2);
    } catch (Throwable $e) {
        try { setSetting('heal_postleave_orphans_20260829', 'err: ' . mb_substr($e->getMessage(), 0, 200)); } catch (Throwable $e2) {}
    }
}

/**
 * 🎓 شهادات الملاك الفاضية من برنامجه القديم (2026-08-29 — الفحص الرسمي: 22 أستاذاً بلا شهادة فدرجتهم
 * تُحسب من 1). برنامجه القديم (EcoleNew.EmployeeDiplome) يسجّل شهادتهم: «امتياز فني» = جارديني ت.س (11)،
 * «قسم ثاني» = قسم ثاني (1)، «تربية حضانية» = جارديني ب.ت (6). طُبِّق هنا **فقط** على من يعطي القانون
 * بشهادته درجةً مطابقة لكشفه القديم بالمليم (6 أساتذة) — ونسبة مدرستهم تعيد إضافيهم بالضبط كما بكشفه —
 * وعلى من لا رواتب له هذه السنة (9، ضبط الملف فقط). الباقون (7) يبقون لقراره (القانون ≠ كشفه).
 * التحقّق بالاسم + الشهرة. نسخة الحالة السابقة بالإعداد bk_diploma_20260829.
 */
function healDiplomaFromOldProgram20260829() {
    try {
        if (strpos((string)getSetting('heal_diploma_oldprog_20260829', ''), 'done') === 0) return;
        $db = getDB();
        require_once __DIR__ . '/payroll_calculator.php';
        // [id, الاسم, الشهرة, الشهادة, نسبة الإضافي (٪) أو null = لا تغيير بالإضافي]
        $plan = [
            [155,  'نادين',   'فيّاض',   'jardinier_ts', 65],   // عبرا: القانون 39.5→39 = كشفه 3,445,000 · 65٪ = 133م = كشفه
            [400,  'ميرنا',   'ايوب',    'jardinier_ts', 65],   // عبرا: 37.5→37 = 3,215,000 · 65٪ = 124م
            [585,  'ايليز',   'الخوري',  'jardinier_ts', 65],   // عبرا: 31 = 2,625,000 · 65٪ = 101م
            [697,  'هبه',     'الشامية', 'jardinier_ts', 65],   // عبرا: 30 = 2,545,000 · 65٪ = 98م
            [942,  'غريس',    'بركات',   'jardinier_ts', 65],   // عبرا: 29 = 2,465,000 · 65٪ = 95م
            [1056, 'مي',      'خاطر',    'jardinier_ts', 60],   // الانتقال: 26.5→26 = 2,225,000 · 60٪ = 79م
            // بلا رواتب هذه السنة — ضبط الشهادة فقط (من برنامجه القديم)
            [249,  'غادة',    'باصيلا',  'jardinier_ts', null], [356, 'مايا', 'مهنّا', 'jardinier_ts', null], [532, 'جوزيانا', 'حرفوش', 'jardinier_ts', null],
            [705,  'ليال',    'السيقلي', 'jardinier_ts', null], [803, 'نسرين', 'حرفوش', 'jardinier_ts', null], [1024, 'حنان', 'القلعاني', 'jardinier_ts', null],
            [1048, 'سندريلا', 'سعيد',    'jardinier_ts', null], [1406, 'نور', 'بو نادر', 'jardinier_ts', null], [1415, 'منال', 'براك', 'jardinier_ts', null],
        ];
        $sg = []; foreach ($db->query("SELECT diploma_code, starting_grade FROM diploma_starting_grades") as $r) $sg[$r['diploma_code']] = (float)$r['starting_grade'];
        $bk = []; $log = []; $done = 0;
        foreach ($plan as [$id, $fn, $ln, $dip, $pct]) {
            $e = $db->query("SELECT id, first_name_ar, last_name_ar, diploma, starting_grade, current_grade, employee_type, is_deleted FROM employees WHERE id=" . (int)$id)->fetch(PDO::FETCH_ASSOC);
            if (!$e || (int)$e['is_deleted'] === 1 || $e['employee_type'] !== 'enseignant_titulaire') { $log[] = "$fn $ln: skip"; continue; }
            if (trim($e['first_name_ar']) !== $fn || mb_strpos($e['last_name_ar'], $ln) === false) { $log[] = "$fn $ln: اسم مختلف"; continue; }
            if (!empty($e['diploma'])) { $log[] = "$fn $ln: عنده شهادة (" . $e['diploma'] . ") — لم يُلمس"; continue; }
            $bk[$id] = ['diploma' => $e['diploma'], 'starting_grade' => $e['starting_grade'], 'current_grade' => $e['current_grade'],
                        'bonuses' => $db->query("SELECT * FROM employee_bonuses WHERE employee_id=$id AND is_active=1")->fetchAll(PDO::FETCH_ASSOC)];
            $db->prepare("UPDATE employees SET diploma=?, starting_grade=? WHERE id=?")->execute([$dip, $sg[$dip] ?? 1, $id]);
            $r = buildLegalGradeHistory($id);
            $hasRows = (int)$db->query("SELECT COUNT(*) FROM monthly_salaries WHERE employee_id=$id AND school_year='2025-2026'")->fetchColumn();
            if ($pct !== null && $hasRows) {
                $fy = "(start_month IS NULL OR (start_month=10 AND end_month=9))";
                $db->exec("UPDATE employee_bonuses SET is_active=0 WHERE employee_id=$id AND bonus_type='prime_fixe' AND is_active=1 AND (school_year IS NULL OR school_year='2025-2026') AND $fy");
                $db->prepare("INSERT INTO employee_bonuses (employee_id, bonus_type, period_number, school_year, amount, value_type, currency, start_month, end_month, is_active) VALUES (?, 'prime_fixe', 1, '2025-2026', ?, 'percent', 'LBP', NULL, NULL, 1)")->execute([$id, $pct]);
            }
            if ($hasRows) { foreach ($db->query("SELECT DISTINCT school_year FROM monthly_salaries WHERE employee_id=$id AND school_year>='2025-2026'")->fetchAll(PDO::FETCH_COLUMN) as $sy) recalcEmployeeYear($id, $sy); }
            $nov = $db->query("SELECT base_plus_echelon_lbp, prime_fixe_lbp, net_salary_lbp FROM monthly_salaries WHERE employee_id=$id AND year=2025 AND month=11")->fetch(PDO::FETCH_ASSOC);
            $log[] = "$fn $ln: " . $e['current_grade'] . '→' . $r['final_grade'] . ($nov ? ' base=' . $nov['base_plus_echelon_lbp'] . ' prime=' . $nov['prime_fixe_lbp'] . ' net=' . $nov['net_salary_lbp'] : ' (بلا رواتب)');
            $done++;
        }
        setSetting('bk_diploma_20260829', json_encode($bk, JSON_UNESCAPED_UNICODE));
        setSetting('heal_diploma_oldprog_20260829', 'done: ' . $done . ' | ' . implode(' ؛ ', $log));
    } catch (Throwable $e) {
        try { setSetting('heal_diploma_oldprog_20260829', 'err: ' . mb_substr($e->getMessage(), 0, 200)); } catch (Throwable $e2) {}
    }
}

/**
 * 🧹 النياح — النسخة الثالثة (2026-08-29، «بسنة 2025-2026 في أساتذة مكرّرة»): اسبر شبل منصور (مكرّر — هو
 * متعاقد بالانتقال 1740 وله ملف ثانٍ بالنياح بـ10 أشهر رواتب)، ندى الياس باصيل، زويا عبدالله سمعان —
 * الثلاثة «زائدون غير خاضعين» بكشف النياح (قرار 2026-08-27) لكن الشفاء الأول تخطّاهم أونلاين لأن ملفاتهم
 * بدت «خاضعة» بداتا منحرفة. هنا (بالاسم + الأب، مدرسة النياح): تُزال رواتبهم 2025-2026 (نسخة
 * _ms_bk_niyah3_20260829) وتُطفأ بنودهم كي لا تعود.
 */
function healNiyahCw3_20260829() {
    try {
        if (strpos((string)getSetting('heal_niyah_cw3_20260829', ''), 'done') === 0) return;
        $db = getDB();
        $sid = $db->query("SELECT id FROM schools WHERE name_ar LIKE 'مدرسة سيدة النياح%' AND is_deleted=0 LIMIT 1")->fetchColumn();
        if (!$sid) { setSetting('heal_niyah_cw3_20260829', 'done: skip no school'); return; }
        $db->exec("CREATE TABLE IF NOT EXISTS _ms_bk_niyah3_20260829 LIKE monthly_salaries");
        $log = []; $removed = 0;
        foreach ([['اسبر', 'شبل', 'منصور'], ['ندى', 'الياس', 'باصيل'], ['زويا', 'عبدالله', 'سمعان']] as [$fn, $fa, $ln]) {
            $st = $db->prepare("SELECT id FROM employees WHERE school_id=? AND is_deleted=0 AND first_name_ar=? AND father_name_ar LIKE ? AND last_name_ar LIKE ?");
            $st->execute([(int)$sid, $fn, $fa . '%', '%' . $ln . '%']);
            foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $eid) {
                $eid = (int)$eid;
                $db->exec("INSERT IGNORE INTO _ms_bk_niyah3_20260829 SELECT * FROM monthly_salaries WHERE employee_id=$eid AND school_year='2025-2026'");
                $n = (int)$db->exec("DELETE FROM monthly_salaries WHERE employee_id=$eid AND school_year='2025-2026'");
                $db->exec("UPDATE employee_bonuses SET is_active=0 WHERE employee_id=$eid AND (school_year IS NULL OR school_year='2025-2026')");
                $removed += $n; $log[] = "$fn $ln#$eid-$n";
            }
        }
        setSetting('heal_niyah_cw3_20260829', 'done: removedRows=' . $removed . ' (' . implode('؛', $log) . ')');
    } catch (Throwable $e) {
        try { setSetting('heal_niyah_cw3_20260829', 'err: ' . mb_substr($e->getMessage(), 0, 200)); } catch (Throwable $e2) {}
    }
}

/**
 * 🧹 تنظيف المكرّرين — «التصحيح بسنة 2025-2026: المكرر بهيدي السنة بنفس المدرسة ينشال» (أمره 2026-09-02).
 * موظفان فاعلان بنفس الاسم والأب والشهرة بنفس المدرسة = شخص واحد بملفين؛ يبقى ملف واحد:
 *  - يبقى الملف الذي عليه رواتب 2025-2026 (وإلا الأكثر رواتب مخزّنة، وإلا الأكمل بيانات، وإلا الأقدم id).
 *  - رواتب الملف الزائد (كل السنوات) تُنقَل للملف الباقي (دمج التاريخ تحت ملف واحد)؛ الشهر الموجود
 *    أصلاً عند الباقي يُحذف من الزائد بعد نسخه (كان مكرّراً بالملفين — جورج محفوظ 4 أشهر).
 *  - بنود الزائد تُطفأ (is_active=0 — الحذف=إطفاء) وملفه حذف ناعم (is_deleted=1) قابل للاسترجاع.
 *  - مستثنيان بقراره السابق (2026-07-30 «تركهما»): جوزيف ابي عيد + جان عاد — لا يُلمسان.
 *  - صمام أمان: إذا ملفّان بنفس المجموعة كلاهما عليه رواتب 2025-2026 → تُتخطّى المجموعة وتُسجَّل للمراجعة.
 * نسخ أمان: _emp_bk_dedup20260902 + _ms_bk_dedup20260902 + _bon_bk_dedup20260902 (+ دمب أونلاين بDownloads).
 * $dryRun=true: يرجع ما سيحدث بلا أي كتابة (لأداة tools/dedup_dryrun.php ولفحص regression).
 */
function dedupSameSchool2526($db, $dryRun = false) {
    $sy = '2025-2026';
    $out = ['groups' => 0, 'removed' => 0, 'moved' => 0, 'dropped' => 0, 'bonOff' => 0, 'skipped' => [], 'log' => []];
    $pairs = $db->query("SELECT e1.id a, e2.id b FROM employees e1 JOIN employees e2 ON e2.id>e1.id AND e2.school_id=e1.school_id
          AND e2.first_name_ar=e1.first_name_ar AND e2.last_name_ar=e1.last_name_ar AND COALESCE(e2.father_name_ar,'')=COALESCE(e1.father_name_ar,'')
        WHERE e1.is_deleted=0 AND e2.is_deleted=0 AND e1.status='actif' AND e2.status='actif'")->fetchAll(PDO::FETCH_ASSOC);
    if (!$pairs) return $out;
    if (!$dryRun) {
        $db->exec("CREATE TABLE IF NOT EXISTS _emp_bk_dedup20260902 LIKE employees");
        $db->exec("CREATE TABLE IF NOT EXISTS _ms_bk_dedup20260902 LIKE monthly_salaries");
        $db->exec("CREATE TABLE IF NOT EXISTS _bon_bk_dedup20260902 LIKE employee_bonuses");
    }
    // مجموعات (union-find): المكرّر قد يكون ثلاثياً (عماد القائد ×3)
    $par = [];
    $root = function ($x) use (&$par) { while (isset($par[$x]) && $par[$x] !== $x) $x = $par[$x]; return $x; };
    foreach ($pairs as $p) {
        $a = (int)$p['a']; $b = (int)$p['b'];
        $par += [$a => $a, $b => $b];
        $ra = $root($a); $rb = $root($b);
        if ($ra !== $rb) $par[$rb] = $ra;
    }
    $groups = [];
    foreach (array_keys($par) as $id) $groups[$root($id)][] = $id;
    $stInfo = $db->prepare("SELECT e.id, e.first_name_ar fn, COALESCE(e.father_name_ar,'') fa, e.last_name_ar ln,
          (SELECT COUNT(*) FROM monthly_salaries ms WHERE ms.employee_id=e.id AND ms.school_year=?) r2526,
          (SELECT COUNT(*) FROM monthly_salaries ms WHERE ms.employee_id=e.id) rall,
          ((e.mother_first_name IS NOT NULL AND e.mother_first_name NOT IN ('','.')) + (e.birth_date IS NOT NULL)
           + (COALESCE(e.nssf_number,'') <> '') + (COALESCE(e.finance_ministry_number,'') <> '')
           + (COALESCE(e.phone1,'') <> '') + (COALESCE(e.diploma,'') <> '') + (e.hire_date IS NOT NULL)) filled
        FROM employees e WHERE e.id=?");
    foreach ($groups as $ids) {
        $mem = [];
        foreach ($ids as $id) { $stInfo->execute([$sy, $id]); if ($r = $stInfo->fetch(PDO::FETCH_ASSOC)) $mem[] = $r; }
        if (count($mem) < 2) continue;
        $nm = $mem[0]['fn'] . ' ' . $mem[0]['ln'];
        // مستثنيان بقراره السابق
        $isKept = function ($m) {
            return ($m['fn'] === 'جوزيف' && mb_strpos($m['ln'], 'ابي عيد') !== false)
                || ($m['fn'] === 'جان' && mb_strpos($m['ln'], 'عاد') !== false);
        };
        if (array_filter($mem, $isKept)) { $out['skipped'][] = "مستثنى بقراره: $nm"; continue; }
        // صمام: ملفّان كلاهما برواتب 2025-2026 = قرار يدوي
        $with2526 = array_values(array_filter($mem, fn($m) => (int)$m['r2526'] > 0));
        if (count($with2526) >= 2) { $out['skipped'][] = "ملفان برواتب $sy: $nm (" . implode('/', array_column($mem, 'id')) . ')'; continue; }
        usort($mem, function ($x, $y) {
            return [(int)$y['r2526'] > 0, (int)$y['rall'], (int)$y['filled'], -(int)$y['id']]
               <=> [(int)$x['r2526'] > 0, (int)$x['rall'], (int)$x['filled'], -(int)$x['id']];
        });
        $sv = (int)$mem[0]['id'];
        $out['groups']++;
        $have = [];
        foreach ($db->query("SELECT year, month FROM monthly_salaries WHERE employee_id=$sv")->fetchAll(PDO::FETCH_ASSOC) as $k) $have[$k['year'] . '|' . $k['month']] = 1;
        foreach (array_slice($mem, 1) as $loser) {
            $lid = (int)$loser['id'];
            $mv = []; $dp = [];
            foreach ($db->query("SELECT id, year, month FROM monthly_salaries WHERE employee_id=$lid")->fetchAll(PDO::FETCH_ASSOC) as $k) {
                $key = $k['year'] . '|' . $k['month'];
                if (isset($have[$key])) $dp[] = (int)$k['id']; else { $mv[] = (int)$k['id']; $have[$key] = 1; }
            }
            if (!$dryRun) {
                $db->exec("INSERT IGNORE INTO _emp_bk_dedup20260902 SELECT * FROM employees WHERE id=$lid");
                if ($mv || $dp) $db->exec("INSERT IGNORE INTO _ms_bk_dedup20260902 SELECT * FROM monthly_salaries WHERE employee_id=$lid");
                if ($mv) $db->exec("UPDATE monthly_salaries SET employee_id=$sv WHERE id IN (" . implode(',', $mv) . ")");
                if ($dp) $db->exec("DELETE FROM monthly_salaries WHERE id IN (" . implode(',', $dp) . ")");
                $db->exec("INSERT IGNORE INTO _bon_bk_dedup20260902 SELECT * FROM employee_bonuses WHERE employee_id=$lid");
                $out['bonOff'] += (int)$db->exec("UPDATE employee_bonuses SET is_active=0 WHERE employee_id=$lid AND is_active=1");
                $db->exec("UPDATE employees SET is_deleted=1 WHERE id=$lid");
            } else {
                $out['bonOff'] += (int)$db->query("SELECT COUNT(*) FROM employee_bonuses WHERE employee_id=$lid AND is_active=1")->fetchColumn();
            }
            $out['removed']++; $out['moved'] += count($mv); $out['dropped'] += count($dp);
            $out['log'][] = "$nm#{$lid}→{$sv}" . ($mv ? ' نقل' . count($mv) : '') . ($dp ? ' حذف' . count($dp) : '');
        }
    }
    return $out;
}

function healDedup2526_20260902() {
    try {
        if (strpos((string)getSetting('heal_dedup_2526_20260902', ''), 'done') === 0) return;
        $r = dedupSameSchool2526(getDB(), false);
        setSetting('heal_dedup_2526_20260902', mb_substr('done: groups=' . $r['groups'] . ' removed=' . $r['removed']
            . ' movedRows=' . $r['moved'] . ' droppedRows=' . $r['dropped'] . ' bonusOff=' . $r['bonOff']
            . ($r['skipped'] ? ' | تخطّى: ' . implode('؛ ', $r['skipped']) : '')
            . ' | ' . implode('؛ ', $r['log']), 0, 8000));
    } catch (Throwable $e) {
        try { setSetting('heal_dedup_2526_20260902', 'err: ' . mb_substr($e->getMessage(), 0, 200)); } catch (Throwable $e2) {}
    }
}

/**
 * 🧩 تكملة دمج المكرّرين (2026-09-02): الملف المُزال كان أحياناً حامل أرقام وبيانات هوية ناقصة عند
 * الملف الباقي (رقم الصندوق/الضمان/المالية، اسم الأم، المواليد، السجل، الهاتف، الأسماء بالفرنسي،
 * مسارات المستندات...) — هنا تُستكمَل خانات الباقي **الفاضية فقط** من نسخة المُزال بـ_emp_bk_dedup20260902.
 * لا يُلمس أي حقل يغذّي محرّك الحساب (الشهادة/التواريخ/الفئة/الاتفاقات تبقى كما هي عند الباقي).
 */
function healDedupFill20260902() {
    try {
        if (strpos((string)getSetting('heal_dedup_fill_20260902', ''), 'done') === 0) return;
        $db = getDB();
        if (!$db->query("SHOW TABLES LIKE '_emp_bk_dedup20260902'")->fetchColumn()) { setSetting('heal_dedup_fill_20260902', 'done: skip no backup'); return; }
        $fields = ['first_name_fr', 'father_name_fr', 'last_name_fr', 'mother_first_name', 'mother_last_name',
            'nationality', 'birth_date', 'birth_place', 'civil_registry_number', 'civil_registry_place', 'social_status',
            'gouvernorat', 'district', 'ville', 'quartier', 'rue', 'immeuble', 'etage', 'phone1', 'phone2', 'email',
            'nssf_number', 'finance_ministry_number', 'caisse_number',
            'photo_path', 'id_document_path', 'family_doc_path', 'diploma_doc_path'];
        $isEmpty = function ($v) { $v = trim((string)$v); return $v === '' || $v === '.' || $v === '0'; };
        $stSv = $db->prepare("SELECT * FROM employees WHERE school_id=? AND is_deleted=0 AND first_name_ar=? AND last_name_ar=? AND COALESCE(father_name_ar,'')=? AND id<>? LIMIT 1");
        $filled = 0; $log = [];
        foreach ($db->query("SELECT * FROM _emp_bk_dedup20260902")->fetchAll(PDO::FETCH_ASSOC) as $b) {
            $stSv->execute([(int)$b['school_id'], $b['first_name_ar'], $b['last_name_ar'], (string)($b['father_name_ar'] ?? ''), (int)$b['id']]);
            $sv = $stSv->fetch(PDO::FETCH_ASSOC);
            if (!$sv) continue;
            $set = []; $vals = [];
            foreach ($fields as $f) {
                if (!array_key_exists($f, $b) || !array_key_exists($f, $sv)) continue;
                if (!$isEmpty($b[$f]) && $isEmpty($sv[$f])) { $set[] = "`$f`=?"; $vals[] = $b[$f]; }
            }
            if ($set) {
                $vals[] = (int)$sv['id'];
                $db->prepare("UPDATE employees SET " . implode(',', $set) . " WHERE id=?")->execute($vals);
                $filled += count($set);
                $log[] = $b['first_name_ar'] . ' ' . $b['last_name_ar'] . '#' . $sv['id'] . '+' . count($set);
            }
        }
        setSetting('heal_dedup_fill_20260902', mb_substr('done: filledFields=' . $filled . ' | ' . implode('؛ ', $log), 0, 8000));
    } catch (Throwable $e) {
        try { setSetting('heal_dedup_fill_20260902', 'err: ' . mb_substr($e->getMessage(), 0, 200)); } catch (Throwable $e2) {}
    }
}

/**
 * 🆕 (2026-09-09 «ريتا بو عاصي بمدرسة القديس مكسيموس أستاذ جديد ما عم ببين رواتب بالبطاقة»)
 * المتعاقد/الموظف الجديد الذي أُدخل بملفه **بلا أساس** (لا دولار ولا عقد بالليرة) ومعه بند علاوة فعّال
 * أو نقل يومي — كان صمام «الأساس صفر = منقول» يمنع حسابه كلياً، ولا صفوف مخزّنة تُركَّب عليها علاواته،
 * فتطلع بطاقته فاضية. المصدر الواحد صار salaryEngineAllowed() (payroll_calculator.php): بلا أساس منقول
 * مخزّن = المحرّك يحسبه من ملفه (أساس 0 + الإضافي + النقل + محسوماتها).
 * هذا الشفاء يلتقط من أُدخل قبل الإصلاح: الفاعلون الداخلون من 2026-2027 فصاعداً (hire_date ≥ 2026-10-01 —
 * سنوات 2025-2026 وما قبلها مقفولة بالمليم على كشوفه ولا تُمسّ تلقائياً؛ أصحابها بتقرير المخالفات «فاعل بلا رواتب» بقراره)
 * بلا أي صف راتب، ولهم ما يُدفَع — يُحسبون بمسار recalcEmployeeYear الآمن. يعمل عند كل فتح (استعلام واحد رخيص)،
 * ويتخطّى من جُرِّب خلال آخر ساعة (لئلا يُعاد على من تعذّر حسابه بكل صفحة). السجلّ بالإعداد heal_new_hires_norows_20260909.
 */
function healNewHiresNoRows20260909() {
    try {
        $db = getDB();
        $rows = $db->query("SELECT e.id, CONCAT(COALESCE(NULLIF(e.first_name_ar,''),e.first_name_fr),' ',COALESCE(NULLIF(e.last_name_ar,''),e.last_name_fr)) nm
            FROM employees e LEFT JOIN monthly_salaries m ON m.employee_id = e.id
            WHERE m.employee_id IS NULL /* ⚡ (2026-11-30) «بلا أي صفّ راتب» بربط مباشر بدل NOT EXISTS (كانت تمسح كل جدول الرواتب بكل صفحة) */
              AND e.is_deleted = 0 AND e.status = 'actif' AND e.employee_type <> 'enseignant_titulaire'
              AND COALESCE(e.base_salary_usd, 0) <= 0 AND COALESCE(e.contract_salary_lbp, 0) <= 0
              AND e.hire_date IS NOT NULL AND e.hire_date >= '2026-10-01'
              AND (EXISTS (SELECT 1 FROM employee_bonuses b WHERE b.employee_id = e.id AND b.is_active = 1 AND b.amount > 0)
                   OR COALESCE(e.transport_daily_amount, 0) > 0)
            ORDER BY e.id LIMIT 10")->fetchAll(PDO::FETCH_ASSOC);
        if (!$rows) return;
        $tried = json_decode((string)getSetting('heal_new_hires_norows_tried', ''), true) ?: [];
        $now = time(); $todo = [];
        foreach ($rows as $r) if (($tried[(string)$r['id']] ?? 0) < $now - 3600) $todo[] = $r;
        if (!$todo) return;
        require_once __DIR__ . '/payroll_calculator.php';
        $log = [];
        foreach ($todo as $r) {
            $tried[(string)$r['id']] = $now;
            $n = 0;
            try { $n = (int)recalcEmployeeYear((int)$r['id']); } catch (Throwable $e) {}
            $log[] = $r['nm'] . '#' . $r['id'] . '=' . $n;
        }
        setSetting('heal_new_hires_norows_tried', json_encode(array_slice($tried, -50, null, true)));
        setSetting('heal_new_hires_norows_20260909', mb_substr(date('Y-m-d H:i') . ' ' . implode('؛ ', $log) . ' | ' . (string)getSetting('heal_new_hires_norows_20260909', ''), 0, 4000));
    } catch (Throwable $e) {
        try { setSetting('heal_new_hires_norows_20260909', 'err: ' . mb_substr($e->getMessage(), 0, 200)); } catch (Throwable $e2) {}
    }
}

/**
 * 📅 تجهيز 2026-2027 تلقائياً (أمره 2026-09-12 «عمول انت كل شي أحلى ما أنا أغلط») — شفاء ذاتي بدفعات مؤقّتة
 * (≈6 ثوانٍ بكل نبضة من footer.php عبر pages/heal_tick.php حتى يكتمل) بثلاث مراحل:
 *   ① grades   : كل ملاك فاعل له رواتب 2026-2027 ← applyLegalGradesForNewYear (درجته كما رتّبها + تدرّج القانون لهذه السنة؛
 *                يصحّح صفوف الفتح القديمة «نصف درجة بلا استثنائي» للـ23) ثم إعادة حساب سنته إن تغيّر شيء.
 *   ② transport: بنود «نقل بنسبة ٪» بـ2026-2027 (26 بعبرا) = تقرير المخالفات «موافق على الكل» (complianceApply + قرار مسجَّل).
 *   ③ abra85   : كل ملاك عبرا (ثانوية السيدة) له رواتب 2026-2027 ← أجر إضافي 85٪ كل السنة (يستبدل 65٪) + إعادة الحساب — كما البطاقة الكحلية.
 * الحالة بالفلاغ heal_openyear2627_20260912 (JSON: stage/cursor/عدّادات) ثم 'done …'. نسخة بنود قبل التعديل: _bk_bonuses_oy0912.
 * idempotent: إعادة تشغيله لا تكرّر شيئاً (الدرجات ذاتية المطابقة، البنود المطفأة لا تعود، 85٪ الموجودة تُتخطّى). يحترم قفل السنة.
 */
function openYearHealState20260912(): ?array {
    $v = (string)getSetting('heal_openyear2627_20260912', '');
    if (strpos($v, 'done') === 0 || strpos($v, 'err') === 0) return null;
    $s = $v !== '' ? json_decode($v, true) : null;
    return is_array($s) ? $s : ['stage' => 'grades', 'cursor' => 0, 'grades' => 0, 'transport' => 0, 'abra' => 0, 'seen' => 0];
}
function healOpenYear2627_20260912(float $budget = 6.0): ?array {
    $s = null;
    try {
        $s = openYearHealState20260912();
        if ($s === null) return null;
        $db = getDB();
        require_once __DIR__ . '/payroll_calculator.php';
        require_once __DIR__ . '/compliance.php';
        $sy = '2026-2027'; $t0 = microtime(true);
        $save = function () use (&$s) { setSetting('heal_openyear2627_20260912', json_encode($s, JSON_UNESCAPED_UNICODE)); };
        $db->exec("CREATE TABLE IF NOT EXISTS _bk_bonuses_oy0912 LIKE employee_bonuses");
        if (!(int)$db->query("SELECT COUNT(*) FROM _bk_bonuses_oy0912")->fetchColumn()) $db->exec("INSERT INTO _bk_bonuses_oy0912 SELECT * FROM employee_bonuses");

        if ($s['stage'] === 'grades') {
            $q = $db->prepare("SELECT e.id, e.school_id FROM employees e WHERE e.is_deleted = 0 AND e.status = 'actif' AND e.employee_type = 'enseignant_titulaire' AND e.id > ?
                AND EXISTS (SELECT 1 FROM monthly_salaries m WHERE m.employee_id = e.id AND m.school_year = ?)
                AND " . leftDateSql('e.') . " >= '2026-10-01'
                ORDER BY e.id LIMIT 40");
            while (microtime(true) - $t0 < $budget) {
                $q->execute([(int)$s['cursor'], $sy]);
                $rows = $q->fetchAll(PDO::FETCH_ASSOC);
                if (!$rows) { $s['stage'] = 'transport'; $s['cursor'] = 0; break; }
                foreach ($rows as $r) {
                    $id = (int)$r['id']; $s['seen']++; $s['cursor'] = $id;
                    if (!isSchoolYearLocked((int)$r['school_id'], $sy) && applyLegalGradesForNewYear($db, $id, 2026, 2027) > 0) { recalcEmployeeYear($id, $sy); $s['grades']++; }
                    if (microtime(true) - $t0 >= $budget) break;
                }
            }
            $save(); return $s;
        }
        if ($s['stage'] === 'transport') {
            $items = complianceItems($db, $sy);
            $ins = $db->prepare("INSERT INTO compliance_decisions (item_key, rule_key, employee_id, school_id, school_year, emp_name, violation, fix, decision, result, decided_by, decided_at, created_at)
                VALUES (?,?,?,?,?,?,?,?,?,?,?,NOW(),NOW()) ON DUPLICATE KEY UPDATE decision = VALUES(decision), result = VALUES(result), decided_by = VALUES(decided_by), decided_at = NOW()");
            $left = 0;
            foreach ($items as $it) {
                if ($it['rule'] !== 'transport_pct' || empty($it['auto'])) continue;
                if (isSchoolYearLocked((int)$it['school_id'], $sy)) continue;
                if (microtime(true) - $t0 >= $budget) { $left++; continue; }
                try { $res = complianceApply($db, $it); } catch (Throwable $e) { $res = 'خطأ: ' . $e->getMessage(); }
                $ins->execute([$it['key'], $it['rule'], $it['emp_id'] ?: null, $it['school_id'] ?: null, $sy, $it['emp_name'], $it['violation'], $it['fix'], 'approved', $res, 'auto-2026-09-12']);
                $s['transport']++;
            }
            if ($left === 0) { $s['stage'] = 'abra85'; $s['cursor'] = 0; }
            $save(); return $s;
        }
        if ($s['stage'] === 'abra85') {
            $sid = (int)$db->query("SELECT id FROM schools WHERE name_ar LIKE '%ثانوية السيدة%' AND is_deleted = 0 ORDER BY id LIMIT 1")->fetchColumn();
            if ($sid <= 0 || isSchoolYearLocked($sid, $sy)) { $s['stage'] = 'finish'; $save(); return $s; }
            $q = $db->prepare("SELECT e.id FROM employees e WHERE e.school_id = ? AND e.is_deleted = 0 AND e.employee_type = 'enseignant_titulaire' AND e.id > ?
                AND EXISTS (SELECT 1 FROM monthly_salaries m WHERE m.employee_id = e.id AND m.school_year = ?) ORDER BY e.id LIMIT 40");
            $cur = $db->prepare("SELECT value_type, amount, start_month, end_month FROM employee_bonuses WHERE employee_id = ? AND bonus_type = 'prime_fixe' AND school_year = ? AND is_active = 1");
            $off = $db->prepare("UPDATE employee_bonuses SET is_active = 0 WHERE employee_id = ? AND bonus_type = 'prime_fixe' AND school_year = ?");
            $add = $db->prepare("INSERT INTO employee_bonuses (employee_id, bonus_type, period_number, school_year, amount, value_type, currency, start_month, end_month, is_active) VALUES (?, 'prime_fixe', 1, ?, 85, 'percent', 'LBP', 10, 9, 1)");
            while (microtime(true) - $t0 < $budget) {
                $q->execute([$sid, (int)$s['cursor'], $sy]);
                $ids = $q->fetchAll(PDO::FETCH_COLUMN);
                if (!$ids) { $s['stage'] = 'finish'; $s['cursor'] = 0; break; }
                foreach ($ids as $id) {
                    $id = (int)$id; $s['cursor'] = $id;
                    $cur->execute([$id, $sy]); $rows = $cur->fetchAll(PDO::FETCH_ASSOC);
                    $ok85 = count($rows) === 1 && $rows[0]['value_type'] === 'percent' && abs((float)$rows[0]['amount'] - 85) < 0.001
                          && (($rows[0]['start_month'] === null && $rows[0]['end_month'] === null) || ((int)$rows[0]['start_month'] === 10 && (int)$rows[0]['end_month'] === 9));
                    if (!$ok85) { $off->execute([$id, $sy]); $add->execute([$id, $sy]); recalcEmployeeYear($id, $sy); $s['abra']++; }
                    if (microtime(true) - $t0 >= $budget) break;
                }
            }
            $save(); return $s;
        }
        // finish
        try { complianceBuild($db); } catch (Throwable $e) {}
        setSetting('heal_openyear2627_20260912', 'done ' . date('Y-m-d H:i') . ': grades=' . (int)$s['grades'] . '/' . (int)$s['seen'] . ' transport=' . (int)$s['transport'] . ' abra85=' . (int)$s['abra']);
        return null;
    } catch (Throwable $e) {
        try { setSetting('heal_openyear2627_20260912', 'err: ' . mb_substr($e->getMessage(), 0, 300) . ' | ' . json_encode($s)); } catch (Throwable $e2) {}
        return null;
    }
}

/**
 * 📅 تجهيز 2026-2027 — الجزء الثاني (بعد مقارنة كشف ملاك عبرا تشرين 2026 بالأونلاين، 2026-09-12 «لازم يطلعوا هني ذاتهن تبع السنة»
 * + «النص درجة إذا أنا معدّلها بسنة القبل تركها معدّلة»). ثلاث مراحل بدفعات، نفس آلية heal_tick:
 *   ① lawshift        : نصف «تقديم التدرّج» صار عند mAY+1 (المحرّك). لأساتذة نظام 4+4+2 **الذين لم يعدّل المستخدم درجاتهم**
 *                        (بلا صفوف manual وبلا صفوف مطفأة counted=0) وكانت درجتهم المخزّنة = القانون القديم (الفرق عن القانون
 *                        الجديد +0.5 بالضبط) ⇒ إعادة بناء الدرجات بالقانون + صفوف فتح 2026-2027 + إعادة حساب 2025-2026 و2026-2027.
 *                        مَن عدّله المستخدم يبقى كما عدّله (تيا نخلة: 19→20 بتشرين 2025 بيدها = القانون الجديد نفسه).
 *   ② grades2         : كل ملاك له رواتب 2026-2027 ← applyLegalGradesForNewYear (ذاتي التصحيح: اندي يونان 19→20 بدل 19.5) + recalc إن تغيّر.
 *   ③ transport_restore: مَن عنده بند «نقل بنسبة» مطفأ بـ2026-2027 (غلطة البطاقة الكحلية 2026-09-11 عطّلت بند المبلغ) وبلا أي بند
 *                        نقل فعّال ⇒ يُنسخ بند النقل الفعّال من 2025-2026 (المبلغ نفسه 9م/5.4م/7.2م) + recalc.
 * الفلاغ heal_openyear2627b_20260912. يحترم قفل السنة.
 */
function openYearHealState2b_20260912(): ?array {
    $v = (string)getSetting('heal_openyear2627b_20260912', '');
    if (strpos($v, 'done') === 0 || strpos($v, 'err') === 0) return null;
    $s = $v !== '' ? json_decode($v, true) : null;
    return is_array($s) ? $s : ['stage' => 'lawshift', 'cursor' => 0, 'lawshift' => 0, 'grades' => 0, 'transport' => 0, 'seen' => 0];
}
function healOpenYear2627b_20260912(float $budget = 6.0): ?array {
    $s = null;
    try {
        $s = openYearHealState2b_20260912();
        if ($s === null) return null;
        $db = getDB();
        require_once __DIR__ . '/payroll_calculator.php';
        $sy = '2026-2027'; $prevSy = '2025-2026'; $t0 = microtime(true);
        $save = function () use (&$s) { setSetting('heal_openyear2627b_20260912', json_encode($s, JSON_UNESCAPED_UNICODE)); };
        $db->exec("CREATE TABLE IF NOT EXISTS _bk_grades_oy0912b LIKE employee_grade_history");
        if (!(int)$db->query("SELECT COUNT(*) FROM _bk_grades_oy0912b")->fetchColumn()) $db->exec("INSERT INTO _bk_grades_oy0912b SELECT * FROM employee_grade_history");
        $activeSql = "e.is_deleted = 0 AND e.status = 'actif' AND e.employee_type = 'enseignant_titulaire' AND e.id > ?
                AND " . leftDateSql('e.') . " >= '2025-10-01'";

        if ($s['stage'] === 'lawshift') {
            $q = $db->prepare("SELECT e.* FROM employees e WHERE $activeSql AND EXISTS (SELECT 1 FROM monthly_salaries m WHERE m.employee_id = e.id AND m.school_year IN (?, ?)) ORDER BY e.id LIMIT 25");
            $edited = $db->prepare("SELECT SUM(reason = 'manual') m, SUM(counted = 0 AND reason <> 'titularization') z FROM employee_grade_history WHERE employee_id = ?");
            while (microtime(true) - $t0 < $budget) {
                $q->execute([(int)$s['cursor'], $prevSy, $sy]);
                $rows = $q->fetchAll(PDO::FETCH_ASSOC);
                if (!$rows) { $s['stage'] = 'grades2'; $s['cursor'] = 0; break; }
                foreach ($rows as $e) {
                    $id = (int)$e['id']; $s['seen']++; $s['cursor'] = $id;
                    if (microtime(true) - $t0 >= $budget) break;
                    if (!isNewSystemTeacher($e)) continue;
                    if (isSchoolYearLocked((int)$e['school_id'], $prevSy) || isSchoolYearLocked((int)$e['school_id'], $sy)) continue;
                    $edited->execute([$id]); $ed = $edited->fetch(PDO::FETCH_ASSOC);
                    if ((int)($ed['m'] ?? 0) > 0 || (int)($ed['z'] ?? 0) > 0 || gradesUserAdjusted($id)) continue; // عدّله المستخدم — يبقى كما هو
                    try { $law = buildLegalGradeHistory($id, null, true); } catch (Throwable $ex) { continue; }
                    $gap = round((float)$law['final_grade'] - (float)$e['current_grade'], 1);
                    if (abs($gap - 0.5) > 0.01) continue; // ليس فرق نصف التقديم بالضبط — لا نلمسه
                    try { buildLegalGradeHistory($id); } catch (Throwable $ex) { continue; }
                    applyLegalGradesForNewYear($db, $id, 2026, 2027);
                    foreach ([$prevSy, $sy] as $ry) if ((int)$db->query("SELECT COUNT(*) FROM monthly_salaries WHERE employee_id = $id AND school_year = '$ry'")->fetchColumn()) recalcEmployeeYear($id, $ry);
                    $s['lawshift']++;
                }
            }
            $save(); return $s;
        }
        if ($s['stage'] === 'grades2') {
            $q = $db->prepare("SELECT e.id, e.school_id FROM employees e WHERE $activeSql AND EXISTS (SELECT 1 FROM monthly_salaries m WHERE m.employee_id = e.id AND m.school_year = ?) ORDER BY e.id LIMIT 40");
            while (microtime(true) - $t0 < $budget) {
                $q->execute([(int)$s['cursor'], $sy]);
                $rows = $q->fetchAll(PDO::FETCH_ASSOC);
                if (!$rows) { $s['stage'] = 'transport_restore'; $s['cursor'] = 0; break; }
                foreach ($rows as $r) {
                    $id = (int)$r['id']; $s['cursor'] = $id;
                    if (!isSchoolYearLocked((int)$r['school_id'], $sy) && applyLegalGradesForNewYear($db, $id, 2026, 2027) > 0) { recalcEmployeeYear($id, $sy); $s['grades']++; }
                    if (microtime(true) - $t0 >= $budget) break;
                }
            }
            $save(); return $s;
        }
        if ($s['stage'] === 'transport_restore') {
            $q = $db->prepare("SELECT DISTINCT e.id, e.school_id FROM employees e JOIN employee_bonuses b ON b.employee_id = e.id AND b.school_year = ? AND b.bonus_type = 'transport_complement' AND b.value_type = 'percent' AND b.is_active = 0
                WHERE e.is_deleted = 0 AND e.id > ?
                  AND NOT EXISTS (SELECT 1 FROM employee_bonuses a WHERE a.employee_id = e.id AND a.school_year = ? AND a.bonus_type IN ('transport_complement','transport_daily') AND a.is_active = 1)
                ORDER BY e.id LIMIT 40");
            $src = $db->prepare("SELECT * FROM employee_bonuses WHERE employee_id = ? AND school_year = ? AND bonus_type IN ('transport_complement','transport_daily') AND is_active = 1 AND value_type <> 'percent' AND amount > 0");
            $ins = $db->prepare("INSERT INTO employee_bonuses (employee_id, bonus_type, period_number, school_year, amount, value_type, currency, start_month, end_month, is_active) VALUES (?,?,?,?,?,?,?,?,?,1)");
            while (microtime(true) - $t0 < $budget) {
                $q->execute([$sy, (int)$s['cursor'], $sy]);
                $rows = $q->fetchAll(PDO::FETCH_ASSOC);
                if (!$rows) { $s['stage'] = 'finish'; $s['cursor'] = 0; break; }
                foreach ($rows as $r) {
                    $id = (int)$r['id']; $s['cursor'] = $id;
                    if (isSchoolYearLocked((int)$r['school_id'], $sy)) continue;
                    $src->execute([$id, $prevSy]); $n = 0;
                    foreach ($src->fetchAll(PDO::FETCH_ASSOC) as $b) { $ins->execute([$id, $b['bonus_type'], $b['period_number'], $sy, $b['amount'], $b['value_type'], $b['currency'], $b['start_month'], $b['end_month']]); $n++; }
                    if ($n) { recalcEmployeeYear($id, $sy); $s['transport']++; }
                    if (microtime(true) - $t0 >= $budget) break;
                }
            }
            $save(); return $s;
        }
        setSetting('heal_openyear2627b_20260912', 'done ' . date('Y-m-d H:i') . ': lawshift=' . (int)$s['lawshift'] . '/' . (int)$s['seen'] . ' grades=' . (int)$s['grades'] . ' transport=' . (int)$s['transport']);
        return null;
    } catch (Throwable $e) {
        try { setSetting('heal_openyear2627b_20260912', 'err: ' . mb_substr($e->getMessage(), 0, 300) . ' | ' . json_encode($s)); } catch (Throwable $e2) {}
        return null;
    }
}
/** أي تجهيز 2026-2027 غير مكتمل (الجزء الأوّل أو الثاني)؟ — لنبض footer */
function openYearHealPending20260912(): bool { return openYearHealState20260912() !== null || openYearHealState2b_20260912() !== null; }

/**
 * 🧑‍🏫 سامر مارون ابونادر (840، عبرا، ملاك درجة 30) — «مش موجود عندك بالبرنامج 2026-2027 ما عم شوفو» (2026-09-12):
 * تواريخ تركه الثلاثة = 1984-08-01 (تاريخ ولادته، قبل دخوله 2014) فحُجب من كل الكشوف ولم يُحسب له أي راتب. الشفاء (مرّة واحدة، بالاسم):
 * يمسح تواريخ الترك المستحيلة (= الولادة أو قبل دخول المدرسة)، يضيف بند الأجر الإضافي 85٪ (قاعدة ملاك عبرا) وبند النقل 7,200,000
 * (كشفه) لسنة 2026-2027 إن لم يكونا، ويحسب سنته 2026-2027. الملفان المكرّران الفارغان (1102 «سامر . ابونادر»، 1234 «سامر مارون بونادر»)
 * لا يُمسّان هنا — الحذف بقراره («أي محي يسألني قبل»).
 */
function healSamerAbounader20260912() {
    try {
        if (strpos((string)getSetting('heal_samer_abounader_20260912', ''), 'done') === 0) return;
        $db = getDB();
        require_once __DIR__ . '/payroll_calculator.php';
        $sid = (int)$db->query("SELECT id FROM schools WHERE name_ar LIKE '%ثانوية السيدة%' AND is_deleted = 0 ORDER BY id LIMIT 1")->fetchColumn();
        $e = $sid ? $db->query("SELECT * FROM employees WHERE school_id = $sid AND is_deleted = 0 AND employee_type = 'enseignant_titulaire' AND first_name_ar = 'سامر' AND father_name_ar LIKE 'مارون%' AND last_name_ar LIKE '%ابونادر%' ORDER BY id LIMIT 1")->fetch(PDO::FETCH_ASSOC) : null;
        if (!$e) { setSetting('heal_samer_abounader_20260912', 'done: not found'); return; }
        $id = (int)$e['id']; $log = [];
        if (isSchoolYearLocked($sid, '2026-2027')) { setSetting('heal_samer_abounader_20260912', 'done: locked'); return; }
        setSetting('bk_samer_20260912', json_encode(['emp' => $e, 'bonuses' => $db->query("SELECT * FROM employee_bonuses WHERE employee_id = $id")->fetchAll(PDO::FETCH_ASSOC)], JSON_UNESCAPED_UNICODE));
        // ① تواريخ الترك المستحيلة (= الولادة أو قبل دخول المدرسة) تُمسح
        $bd = (string)$e['birth_date']; $hd = (string)$e['hire_date']; $set = [];
        foreach (['left_date_all', 'left_date_cnss', 'left_date_finance', 'left_date_eoc'] as $c) {
            $v = (string)($e[$c] ?? '');
            if ($v !== '' && $v !== '0000-00-00' && ($v === $bd || ($hd && $v < $hd))) $set[] = "$c = NULL";
        }
        if ($set) { $db->exec("UPDATE employees SET " . implode(', ', $set) . " WHERE id = $id"); $log[] = 'مسح ' . count($set) . ' تواريخ ترك'; }
        // ①ب صندوق التعويضات على الأساس + الإضافي (قاعدة ملاك عبرا بكشفه: 6٪ × (الأساس + الإضافي) — كان المفتاح مطفأً فطلع 152,700 بدل 7,892,700)
        if ((int)($e['eoc_includes_extra'] ?? 0) !== 1) { $db->exec("UPDATE employees SET eoc_includes_extra = 1 WHERE id = $id"); $log[] = 'الصندوق يشمل الإضافي'; }
        // ② بنود 2026-2027: إضافي 85٪ + نقل 7,200,000 (إن لم يكن له بند فعّال من النوع)
        $has = fn($t) => (int)$db->query("SELECT COUNT(*) FROM employee_bonuses WHERE employee_id = $id AND school_year = '2026-2027' AND bonus_type = '$t' AND is_active = 1")->fetchColumn() > 0;
        $ins = $db->prepare("INSERT INTO employee_bonuses (employee_id, bonus_type, period_number, school_year, amount, value_type, currency, start_month, end_month, is_active) VALUES (?,?,1,'2026-2027',?,?,'LBP',?,?,1)");
        if (!$has('prime_fixe')) { $ins->execute([$id, 'prime_fixe', 85, 'percent', 10, 9]); $log[] = 'إضافي 85٪'; }
        if (!$has('transport_complement') && !$has('transport_daily')) { $ins->execute([$id, 'transport_complement', 7200000, 'amount', null, null]); $log[] = 'نقل 7,200,000'; }
        // ③ حساب 2026-2027
        $n = (int)recalcEmployeeYear($id, '2026-2027');
        $oct = $db->query("SELECT base_plus_echelon_lbp b, prime_fixe_lbp p, net_salary_lbp n, transport_lbp t FROM monthly_salaries WHERE employee_id = $id AND year = 2026 AND month = 10")->fetch(PDO::FETCH_ASSOC);
        setSetting('heal_samer_abounader_20260912', 'done ' . date('Y-m-d H:i') . ': emp=' . $id . ' | ' . implode('، ', $log) . ' | recalc=' . $n . ' | تشرين 2026: ' . json_encode($oct));
    } catch (Throwable $e) {
        try { setSetting('heal_samer_abounader_20260912', 'err: ' . mb_substr($e->getMessage(), 0, 200)); } catch (Throwable $e2) {}
    }
}

/**
 * 🧑‍🏫 سامر ابونادر — الجزء الثاني (2026-09-12 «بس بعد ما وصل سامر أونلاين» + «بدو يكون موجود بكل البرنامج» + قراره «1» = محي المكرّرَين):
 * الشفاء الأوّل أعطاه 2026-2027 فقط، فبقي غائباً عن 2025-2026 (كان الناقص بكشف عبرا 2025-2026: صافي 89,738,658) وعن كل
 * السنين منذ دخوله 2014-10-01 — بينما رفاقه بالملاك (التوأم 934: نفس الدخول/الترسيم/الدرجة) عندهم كل سنة من الدخول.
 *  ① بنود 2025-2026 كرفاقه بملاك عبرا: إضافي 65٪ (تشرين→أيلول) + نقل 7,200,000 (كشفه) — إن لم يكن له بند من النوع.
 *  ② كل سنة دراسية من سنة دخوله حتى 2025-2026 بلا أيّ صفّ ⇒ تُحسب بالمحرّك (السنين القديمة أساس فقط كرفاقه) وتُوسم مدفوعة كصفوف رفاقه.
 *  ③ تدرّج تشرين 2026 (+0.5) الذي فاته لأنّ تجهيز 2026-2027 جرى قبل ظهوره ⇒ applyLegalGradesForNewYear (المصدر الواحد) + إعادة حساب 2026-2027.
 *  ④ المكرّران الفارغان (متعاقدان بلا أيّ راتب غير صفر، من استيراد 2026-06-09) ⇒ حذف ناعم بالنمط المقرَّر (نسخة احتياطية + إطفاء البنود
 *     + حذف صفوفهما الصفرية + is_deleted) — بقراره الصريح 2026-09-12 («أي محي يسألني قبل»).
 * يحترم قفل السنة لكل خطوة. مرّة واحدة بفلاغ heal_samer_allyears_20260912. متحقَّق على النسخة طبق الأصل: تشرين 2025 = 89,738,000 = كشفه.
 */
function healSamerAllYears20260912() {
    try {
        if (strpos((string)getSetting('heal_samer_allyears_20260912', ''), 'done') === 0) return;
        $db = getDB();
        if ($db->inTransaction()) return; // فيه CREATE TABLE (نسخة احتياطية) — لا داخل معاملة
        require_once __DIR__ . '/payroll_calculator.php';
        $sid = (int)$db->query("SELECT id FROM schools WHERE name_ar LIKE '%ثانوية السيدة%' AND is_deleted = 0 ORDER BY id LIMIT 1")->fetchColumn();
        $e = $sid ? $db->query("SELECT * FROM employees WHERE school_id = $sid AND is_deleted = 0 AND employee_type = 'enseignant_titulaire' AND first_name_ar = 'سامر' AND father_name_ar LIKE 'مارون%' AND last_name_ar LIKE '%ابونادر%' ORDER BY id LIMIT 1")->fetch(PDO::FETCH_ASSOC) : null;
        if (!$e) { setSetting('heal_samer_allyears_20260912', 'done: not found'); return; }
        $id = (int)$e['id']; $log = [];
        $lockedSy = fn($sy) => isSchoolYearLocked($sid, $sy);
        // ① بنود 2025-2026 كرفاقه
        if (!$lockedSy('2025-2026')) {
            $has = fn($sy, $t) => (int)$db->query("SELECT COUNT(*) FROM employee_bonuses WHERE employee_id = $id AND school_year = '$sy' AND bonus_type = '$t' AND is_active = 1")->fetchColumn() > 0;
            $ins = $db->prepare("INSERT INTO employee_bonuses (employee_id, bonus_type, period_number, school_year, amount, value_type, currency, start_month, end_month, is_active) VALUES (?,?,1,?,?,?,'LBP',?,?,1)");
            if (!$has('2025-2026', 'prime_fixe')) { $ins->execute([$id, 'prime_fixe', '2025-2026', 65, 'percent', 10, 9]); $log[] = 'إضافي 65٪ 2025-2026'; }
            if (!$has('2025-2026', 'transport_complement') && !$has('2025-2026', 'transport_daily')) { $ins->execute([$id, 'transport_complement', '2025-2026', 7200000, 'amount', null, null]); $log[] = 'نقل 7,200,000 2025-2026'; }
        } else $log[] = '2025-2026 مقفولة';
        // ② كل سنة من دخوله حتى 2025-2026 بلا صفوف ⇒ حساب + وسم مدفوع كرفاقه
        // البداية = سنة الترسيم (قبلها لا درجة له بالسجلّ فيرجع المحرّك لدرجته الحالية 30 بسنة 2014 — غلط)، وإلا سنة الدخول
        $startSy = !empty($e['titularization_date']) ? schoolYearOfDate($e['titularization_date']) : (!empty($e['hire_date']) ? schoolYearOfDate($e['hire_date']) : null);
        $y = $startSy ? (int)substr($startSy, 0, 4) : 2025; $built = [];
        $cnt = $db->prepare("SELECT COUNT(*) FROM monthly_salaries WHERE employee_id = ? AND school_year = ?");
        for (; $y <= 2025; $y++) {
            $sy = $y . '-' . ($y + 1);
            if ($lockedSy($sy)) { $log[] = "$sy مقفولة"; continue; }
            $cnt->execute([$id, $sy]);
            if ((int)$cnt->fetchColumn() > 0) continue;
            $n = (int)recalcEmployeeYear($id, $sy);
            if ($n > 0) { $db->exec("UPDATE monthly_salaries SET is_paid = 1 WHERE employee_id = $id AND school_year = '$sy'"); $built[] = "$sy:$n"; }
        }
        if ($built) $log[] = 'سنين مبنيّة ' . implode(' ', $built);
        // ③ تدرّج تشرين 2026 الذي فاته + إعادة حساب 2026-2027
        if (!$lockedSy('2026-2027')) {
            $g = (int)applyLegalGradesForNewYear($db, $id, 2026, 2027);
            if ($g > 0) { $log[] = 'درجة 2026-2027 +' . $g . ' | recalc 2026-2027=' . (int)recalcEmployeeYear($id, '2026-2027'); }
        }
        // ④ المكرّران الفارغان — بقراره
        $dups = $db->query("SELECT e2.id, e2.first_name_ar, e2.father_name_ar, e2.last_name_ar,
                (SELECT COALESCE(MAX(ABS(net_salary_lbp)), 0) FROM monthly_salaries WHERE employee_id = e2.id) mx,
                (SELECT COUNT(*) FROM employee_bonuses WHERE employee_id = e2.id AND is_active = 1 AND amount > 0) nb
            FROM employees e2 WHERE e2.school_id = $sid AND e2.is_deleted = 0 AND e2.id <> $id AND e2.employee_type = 'enseignant_contractuel'
              AND e2.first_name_ar = 'سامر' AND e2.last_name_ar LIKE '%نادر%'")->fetchAll(PDO::FETCH_ASSOC);
        $removed = [];
        foreach ($dups as $d) {
            if ((float)$d['mx'] > 0 || (int)$d['nb'] > 0) { $log[] = 'مكرّر برواتب/بنود لم يُمَسّ #' . $d['id']; continue; }
            $lid = (int)$d['id'];
            $db->exec("CREATE TABLE IF NOT EXISTS _emp_bk_samerdup0912 LIKE employees");
            $db->exec("CREATE TABLE IF NOT EXISTS _ms_bk_samerdup0912 LIKE monthly_salaries");
            $db->exec("INSERT IGNORE INTO _emp_bk_samerdup0912 SELECT * FROM employees WHERE id = $lid");
            $db->exec("INSERT IGNORE INTO _ms_bk_samerdup0912 SELECT * FROM monthly_salaries WHERE employee_id = $lid");
            $db->exec("DELETE FROM monthly_salaries WHERE employee_id = $lid");
            $db->exec("UPDATE employee_bonuses SET is_active = 0 WHERE employee_id = $lid");
            $db->exec("UPDATE employees SET is_deleted = 1 WHERE id = $lid");
            $removed[] = $lid . ' ' . trim($d['first_name_ar'] . ' ' . $d['father_name_ar'] . ' ' . $d['last_name_ar']);
        }
        if ($removed) $log[] = 'مكرّران محذوفان (ناعم، نسخة _emp_bk_samerdup0912): ' . implode('؛ ', $removed);
        $oct25 = $db->query("SELECT base_plus_echelon_lbp b, prime_fixe_lbp p, net_salary_lbp n, transport_lbp t FROM monthly_salaries WHERE employee_id = $id AND year = 2025 AND month = 10")->fetch(PDO::FETCH_ASSOC);
        $oct26 = $db->query("SELECT net_salary_lbp n, grade_at_month g FROM monthly_salaries WHERE employee_id = $id AND year = 2026 AND month = 10")->fetch(PDO::FETCH_ASSOC);
        $years = (int)$db->query("SELECT COUNT(DISTINCT school_year) FROM monthly_salaries WHERE employee_id = $id")->fetchColumn();
        setSetting('heal_samer_allyears_20260912', mb_substr('done ' . date('Y-m-d H:i') . ': emp=' . $id . ' | ' . implode('، ', $log) . ' | سنين=' . $years . ' | تشرين 2025: ' . json_encode($oct25) . ' | تشرين 2026: ' . json_encode($oct26), 0, 4000));
    } catch (Throwable $e) {
        try { setSetting('heal_samer_allyears_20260912', 'err: ' . mb_substr($e->getMessage(), 0, 200)); } catch (Throwable $e2) {}
    }
}

/* =============================================================================
 * 🏆 «لازم أي درجة أو نص درجة أنا بزيدها تثبت ما تتغيّر أبداً بكل البرنامج إلا إذا أنا بدي غيّر» (أمره 2026-09-12)
 *  - عمود employee_grade_history.user_edited (ذاتي التركيب من الهيدر): يُوسم 1 عند أي لمسة من المستخدم بلوحة الدرجات
 *    (درجة يدوية، تعديل مقدار/تاريخ/شك-مارك درجة، منح وحدات استثنائية بيده).
 *  - المصدر الواحد gradesUserAdjusted($empId): عنده صفّ manual أو user_edited=1 ⇒ **لا إعادة بناء آلية لدرجاته** من أي مسار
 *    (تغيير الشهادة/التواريخ بملفه، تقرير المخالفات «الدرجة ≠ القانون» لا يعرضه أصلاً، الشفاءات) — فقط زرّ «ابنِ حسب القانون» الصريح
 *    (force=true). التدرّج السنوي عند فتح السنة يكمّل فوق درجته كما هي (applyLegalGradesForNewYear لا يلمس صفوفه الموسومة).
 * =========================================================================== */
function ensureGradeUserEditedColumn(): void {
    static $done = false; if ($done) return;
    if (getDB()->inTransaction()) return; // DDL داخل معاملة = COMMIT ضمني
    $done = true;
    try { $db = getDB(); if (!msaHasCol($db, 'employee_grade_history', 'user_edited')) $db->exec("ALTER TABLE employee_grade_history ADD COLUMN user_edited TINYINT(1) NOT NULL DEFAULT 0"); } catch (Throwable $e) {}
}
/**
 * 🗓️👁️ تاريخ الدخول المعروض (صوري) — 2026-09-26 «حدّ تاريخ الدخول تحطّلي تاريخ أقدر أنا أكتبه، صوري ما بدّي ياه يأثّر ولا محل،
 * بس إذا حطّيته بدّي بالبطاقة والتقارير يبيّن هو، ومعه بعد سنتين تاريخ الملاك الصوري»:
 * عمود employees.display_hire_date (يتركّب ذاتياً). للعرض فقط: كل مكان **يعرض** تاريخ الدخول/الملاك يمرّ بـshownHireDate/shownTitularizationDate؛
 * الحساب (الرواتب/الدرجات/الترسيم/الأقدمية/الضمان) يبقى على hire_date/titularization_date الحقيقيين.
 */
function ensureDisplayHireDateColumn(): void {
    static $done = false; if ($done) return;
    if (getDB()->inTransaction()) return;
    $done = true;
    try { $db = getDB(); if (!msaHasCol($db, 'employees', 'display_hire_date')) $db->exec("ALTER TABLE employees ADD COLUMN display_hire_date DATE NULL DEFAULT NULL AFTER hire_date"); } catch (Throwable $e) {}
}
/**
 * 👩 اسم الأم بالفرنسي + تاريخ ولادتها (2026-11-05 «اسم الأم وشهرتها يكون بالعربي والفرنسي وتاريخ ولادتها»):
 * mother_first_name/mother_last_name يبقيان العربي (كل النماذج الرسمية تقرأهما)، ويُضاف mother_first_name_fr /
 * mother_last_name_fr / mother_birth_date — تتركّب ذاتياً بالمكانين (الكمبيوتر والأونلاين) عند أوّل فتح.
 */
function ensureMotherColumns20261105(): void {
    static $done = false; if ($done) return;
    if (getDB()->inTransaction()) return; // DDL داخل معاملة = COMMIT ضمني
    $done = true;
    try {
        $db = getDB();
        foreach (['mother_first_name_fr' => "VARCHAR(100) NULL DEFAULT NULL COMMENT 'اسم الأم بالفرنسي' AFTER mother_last_name",
                  'mother_last_name_fr' => "VARCHAR(100) NULL DEFAULT NULL COMMENT 'شهرة الأم بالفرنسي' AFTER mother_first_name_fr",
                  'mother_birth_date' => "DATE NULL DEFAULT NULL COMMENT 'تاريخ ولادة الأم' AFTER mother_last_name_fr"] as $c => $def) {
            if (!msaHasCol($db, 'employees', $c)) $db->exec("ALTER TABLE employees ADD COLUMN `$c` $def");
        }
    } catch (Throwable $e) {}
}
/** اسم الأم كاملاً بلغة الورقة: الفرنسي إن وُجد وطُلب، وإلا العربي (بلا فراغات زائدة) */
function motherFullName($emp, string $lang = 'ar'): string {
    $e = (array)$emp;
    $ar = trim(((string)($e['mother_first_name'] ?? '')) . ' ' . ((string)($e['mother_last_name'] ?? '')));
    $fr = trim(((string)($e['mother_first_name_fr'] ?? '')) . ' ' . ((string)($e['mother_last_name_fr'] ?? '')));
    return ($lang !== 'ar' && $fr !== '') ? $fr : ($ar !== '' ? $ar : $fr);
}
/** خريطة id ⇒ التاريخ الصوري (للصفوف التي لا تحمل العمود، كالتقارير ذات الأعمدة المحدّدة) */
function displayHireDateMap(): array {
    static $m = null;
    if ($m === null) { $m = []; try { foreach (getDB()->query("SELECT id, display_hire_date FROM employees WHERE display_hire_date IS NOT NULL AND display_hire_date >= '1900-01-01'") as $r) $m[(int)$r['id']] = (string)$r['display_hire_date']; } catch (Throwable $e) {} }
    return $m;
}
function displayHireDateOf($e): string {
    $e = (array)$e;
    if (array_key_exists('display_hire_date', $e)) { $d = (string)($e['display_hire_date'] ?? ''); return ($d !== '' && $d >= '1900-01-01') ? substr($d, 0, 10) : ''; }
    $id = (int)($e['id'] ?? $e['employee_id'] ?? 0);
    return $id > 0 ? (displayHireDateMap()[$id] ?? '') : '';
}
/** تاريخ الدخول كما يُعرض: الصوري إن وُجد وإلا الحقيقي ('' إن لا شيء) */
function shownHireDate($e): string {
    $d = displayHireDateOf($e); if ($d !== '') return $d;
    $h = (string)(((array)$e)['hire_date'] ?? ''); return ($h !== '' && $h !== '0000-00-00' && $h >= '1900-01-01') ? substr($h, 0, 10) : '';
}
/** تاريخ الملاك كما يُعرض: مع الصوري = الصوري + سنتان (للأساتذة)، وإلا الحقيقي */
function shownTitularizationDate($e): string {
    $a = (array)$e;
    // 🪪 (2026-11-18 بطاقة ماريا الحسيني — محاسبة على قانون العمل طُبع لها «تاريخ الملاك 01/10/2028») الموظف غير المعلّم الذي ليس بالصندوق
    //    (أو على قانون العمل) لا ملاك له: التاريخ المخزَّن عنده محسوب آلياً (الدخول + سنتان) عند الحفظ ولا يُعرَض بأي ورقة.
    if (($a['employee_type'] ?? '') === 'employe' && ((int)($a['salary_labor_law'] ?? 0) === 1 || (array_key_exists('eoc_subject', $a) && (int)$a['eoc_subject'] === 0))) return '';
    $d = displayHireDateOf($a);
    if ($d !== '') return (($a['employee_type'] ?? '') === 'employe') ? '' : date('Y-m-d', strtotime($d . ' +2 years'));
    $t = (string)($a['titularization_date'] ?? ''); return ($t !== '' && $t !== '0000-00-00' && $t >= '1900-01-01') ? substr($t, 0, 10) : '';
}
function gradesUserAdjusted(int $empId): bool {
    try {
        $st = getDB()->prepare("SELECT COUNT(*) FROM employee_grade_history WHERE employee_id = ? AND (reason = 'manual' OR COALESCE(user_edited, 0) = 1)");
        $st->execute([$empId]);
        return (int)$st->fetchColumn() > 0;
    } catch (Throwable $e) {
        $st = getDB()->prepare("SELECT COUNT(*) FROM employee_grade_history WHERE employee_id = ? AND reason = 'manual'"); $st->execute([$empId]);
        return (int)$st->fetchColumn() > 0;
    }
}
/** وسم صفوف درجات كـ«معدَّلة بيد المستخدم» (تُستدعى من لوحة الدرجات عند كل لمسة). */
function markGradeRowsUserEdited(array $rowIds): void {
    $rowIds = array_values(array_filter(array_map('intval', $rowIds)));
    if (!$rowIds) return;
    try { getDB()->exec("UPDATE employee_grade_history SET user_edited = 1 WHERE id IN (" . implode(',', $rowIds) . ")"); } catch (Throwable $e) {}
}

/* =============================================================================
 * 🔒 قفل السنة الدراسية لكل مدرسة بكلمة سرّ (أمره 2026-09-12 «بدي لوك لكل مدرسة عن السنة الدراسية وحط أنا باسوورد
 *    حتى ما نخلص حسابات المدرسة بتضلّ متل ما هي ما بتتغيّر إلا إذا أنا عملت أن-لوك وغيّرت»)
 *  - جدول school_year_locks (يتركّب ذاتياً) + كلمة سرّ واحدة للقفل (إعداد year_lock_password_hash) يضعها المدير العام.
 *  - المصدر الواحد للفحص: isSchoolYearLocked($schoolId, $sy) — يستعمله محرّك الرواتب (لا حفظ لشهر بسنة مقفولة)،
 *    وفتح السنة، والمكافآت الجماعية، وملف الأستاذ (بنوده)، وتقرير المخالفات، وكشف الرواتب الشهري (التعديل اليدوي)، والتفريغ.
 *  - القفل/الفتح من صفحة «فتح سنة دراسية» (بطاقة الأقفال) بكلمة السرّ.
 * =========================================================================== */
function ensureYearLockTable(): void {
    static $done = false; if ($done) return;
    // 🔴 DDL داخل معاملة مفتوحة = COMMIT ضمني بMySQL (كسر ترجيع تجربة ديانا بregression) — يُركَّب من الهيدر خارج أي معاملة
    if (getDB()->inTransaction()) return;
    $done = true;
    try {
        getDB()->exec("CREATE TABLE IF NOT EXISTS school_year_locks (
            id INT AUTO_INCREMENT PRIMARY KEY, school_id INT NOT NULL, school_year VARCHAR(9) NOT NULL,
            locked_by VARCHAR(100) NULL, locked_at DATETIME NULL, UNIQUE KEY uq_sy (school_id, school_year)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    } catch (Throwable $e) {}
}
/** كل الأقفال [school_id => [sy => locked_at]] — تُقرأ مرّة بالطلب. */
function yearLocksMap(bool $refresh = false): array {
    static $map = null;
    if ($map !== null && !$refresh) return $map;
    ensureYearLockTable(); $map = [];
    try { foreach (getDB()->query("SELECT school_id, school_year, locked_at, locked_by FROM school_year_locks") as $r) $map[(int)$r['school_id']][(string)$r['school_year']] = $r; } catch (Throwable $e) {}
    return $map;
}
function isSchoolYearLocked(int $schoolId, ?string $sy): bool {
    if ($schoolId <= 0 || !$sy || !preg_match('/^\d{4}-\d{4}$/', $sy)) return false;
    return isset(yearLocksMap()[$schoolId][$sy]);
}
/** السنة الدراسية لشهر معيّن (تشرين→أيلول). */
function schoolYearOfMonth(int $year, int $month): string { return $month >= 10 ? $year . '-' . ($year + 1) : ($year - 1) . '-' . $year; }
function yearLockPasswordSet(): bool { return (string)getSetting('year_lock_password_hash', '') !== ''; }
function yearLockPasswordOk(string $pw): bool { $h = (string)getSetting('year_lock_password_hash', ''); return $h !== '' && $pw !== '' && password_verify($pw, $h); }
function lockSchoolYear(int $schoolId, string $sy, string $who): void {
    ensureYearLockTable();
    getDB()->prepare("INSERT INTO school_year_locks (school_id, school_year, locked_by, locked_at) VALUES (?,?,?,NOW()) ON DUPLICATE KEY UPDATE locked_by = VALUES(locked_by), locked_at = NOW()")->execute([$schoolId, $sy, $who]);
    yearLocksMap(true);
    try { logAudit('year_lock', 'school_year_locks', $schoolId, null, ['sy' => $sy, 'by' => $who]); } catch (Throwable $e) {}
}
function unlockSchoolYear(int $schoolId, string $sy, string $who): void {
    ensureYearLockTable();
    getDB()->prepare("DELETE FROM school_year_locks WHERE school_id = ? AND school_year = ?")->execute([$schoolId, $sy]);
    yearLocksMap(true);
    try { logAudit('year_unlock', 'school_year_locks', $schoolId, null, ['sy' => $sy, 'by' => $who]); } catch (Throwable $e) {}
}
/** رسالة موحّدة للرفض. */
function yearLockedMsg(int $schoolId, string $sy): string {
    return '🔒 سنة ' . $sy . ' مقفولة لمدرسة «' . schoolNameById($schoolId, 'ar') . '» — الحسابات ما بتتغيّر. لتعديلها افتح القفل بكلمة السرّ من صفحة «فتح سنة دراسية».';
}
// ⚖️ v2026: الرزنامة القانونية + قفل «انبعت للدولة» — يُحمَّل مع functions.php ليعمل hook المحرّك قبل الهيدر
require_once __DIR__ . '/legal.php';

/** 🖼️ v2026 «اسم الأستاذ وحدو صورة منيحة» (2026-10-10): صورة الموظف الحقيقية (photo_path — الملفات أونلاين فقط) كدائرة؛
 *  بلا صورة أو تعذّر تحميلها (المحلي) ⇒ حرفان بلون. تُستعمل بلائحة الموظفين والكشف الشهري والدرج. */
function empAvatar(array $e, string $color = 'ic2', int $size = 0): string {
    $ini = mb_strtoupper(mb_substr(trim((string)($e['first_name_fr'] ?? '')), 0, 1) . mb_substr(trim((string)($e['last_name_fr'] ?? '')), 0, 1));
    $p = trim((string)($e['photo_path'] ?? ''));
    $img = ($p !== '' && preg_match('/\.(jpe?g|png|gif|webp)$/i', $p)) ? '<img src="' . e(BASE_URL . 'pages/photo_thumb.php?p=' . rawurlencode(ltrim($p, '/'))) . '" alt="" loading="lazy" onerror="this.remove()">' /* ⚡ مصغّر 96px مخزّن بدل الأصل (حتى 1MB) */ : '';
    $st = 'background:var(--' . preg_replace('/[^a-z0-9]/', '', $color) . ')' . ($size ? ';width:' . $size . 'px;height:' . $size . 'px;font-size:' . (int)round($size * 0.36) . 'px' : '');
    return '<span class="mp-av" style="' . $st . '">' . $img . e($ini) . '</span>';
}

/**
 * 🩺 شفاء مرّة واحدة (2026-10-13 «عندي لائحة بأرقام الضمان لأساتذة الراهبات… حطّ للي ما عندو رقم وصحّح الغلط»):
 * يقرأ tools/data/nssf_updates_20261013.json (62 بنداً: 45 تعبئة + 17 تصحيحاً، مطابقة بالاسم الثلاثي وسنة الميلاد مع لائحة
 * «ارقام الضمان للاساتذة الراهبات.xlsx» لرقم ربّ العمل 25-82-043) ويعدّل خانة nssf_number فقط، بشرط أن تكون القيمة الحالية
 * هي المتوقَّعة (القديمة) — وإلا يتخطّى البند ويسجّله. نسخة احتياطية بجدول _bk_nssf_20261013 (id, old, new) + audit.
 */
function healNssfFromSistersList20261013() { msaApplyNssfUpdatesFile('nssf_updates_20261013.json', 'heal_nssf_sisters_20261013', '_bk_nssf_20261013'); }
/** 🩺 (2026-10-13) دار السعادة كسارة (ربّ عمل 52-82-286): لائحة «دار السعادة كسارة.xlsx» ⇒ تعبئة رقمين (تراز روكز، ايمان جانبين) */
function healNssfSaadeh20261013() { msaApplyNssfUpdatesFile('nssf_updates_saadeh_20261013.json', 'heal_nssf_saadeh_20261013', '_bk_nssf_saadeh_20261013'); }
/** 🩺 (2026-10-13) القديس مكسيموس (ربّ عمل 22-82-745): لائحة «القديس مكسيموس.xlsx» ورقة 3 ⇒ تعبئة مارسيلا داود + طانيوس القزي + اندريه مراد (مركز 15) وتصحيح كريستل الشختوره 157981⇒1579181 */
function healNssfMaximos20261013() { msaApplyNssfUpdatesFile('nssf_updates_maximos_20261013.json', 'heal_nssf_maximos_20261013', '_bk_nssf_maximos_20261013'); }
/** المنفّذ المشترك: ملف JSON بـtools/data (id, old, new) ⇒ تعديل nssf_number فقط بشرط مطابقة القديم + نسخة + audit + فلاغ */
function msaApplyNssfUpdatesFile(string $fileName, string $flagKey, string $bkTable) {
    try {
        if (strpos((string)getSetting($flagKey, ''), 'done') === 0) return;
        $db = getDB();
        if ($db->inTransaction()) return;
        $file = dirname(__DIR__) . '/tools/data/' . $fileName;
        if (!is_file($file)) return;
        $rows = json_decode((string)file_get_contents($file), true);
        if (!is_array($rows) || !$rows) { setSetting($flagKey, 'done: empty file'); return; }
        $db->exec("CREATE TABLE IF NOT EXISTS `$bkTable` (employee_id INT PRIMARY KEY, old_value VARCHAR(50) NULL, new_value VARCHAR(50) NULL, applied_at DATETIME NULL)");
        $sel = $db->prepare("SELECT nssf_number FROM employees WHERE id = ? AND is_deleted = 0");
        $upd = $db->prepare("UPDATE employees SET nssf_number = ? WHERE id = ?");
        $bk  = $db->prepare("INSERT IGNORE INTO `$bkTable` (employee_id, old_value, new_value, applied_at) VALUES (?, ?, ?, NOW())");
        $ok = 0; $skip = []; $norm = fn($v) => ltrim(preg_replace('/\D/', '', (string)$v), '0');
        foreach ($rows as $r) {
            $id = (int)($r['id'] ?? 0); $new = trim((string)($r['new'] ?? '')); $old = trim((string)($r['old'] ?? ''));
            if ($id <= 0 || !preg_match('/^\d{5,9}$/', $new)) { $skip[] = "$id:bad"; continue; }
            $sel->execute([$id]); $cur = $sel->fetchColumn();
            if ($cur === false) { $skip[] = "$id:missing"; continue; }
            $cur = trim((string)$cur);
            if ($norm($cur) === $norm($new)) { $ok++; continue; }                       // صحيح أصلاً (أو طُبّق سابقاً)
            if ($norm($cur) !== $norm($old)) { $skip[] = "$id:changed[$cur]"; continue; } // تغيّر بيد المستخدم منذ المقارنة — لا نلمسه
            $bk->execute([$id, $cur, $new]);
            $upd->execute([$new, $id]);
            try { logAudit('nssf_from_list:' . $flagKey, 'employees', $id, $cur, $new); } catch (Throwable $t) {}
            $ok++;
        }
        setSetting($flagKey, mb_substr('done ' . date('Y-m-d H:i') . ": applied/ok=$ok skipped=" . count($skip) . ($skip ? ' [' . implode(',', $skip) . ']' : ''), 0, 4000));
    } catch (Throwable $e) {
        try { setSetting($flagKey, 'err: ' . mb_substr($e->getMessage(), 0, 300)); } catch (Throwable $e2) {}
    }
}

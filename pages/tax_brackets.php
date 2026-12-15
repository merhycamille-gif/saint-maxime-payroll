<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/payroll_calculator.php';
require_once __DIR__ . '/../includes/tax_law_reader.php';
requireLogin();
// 🔒 قوانين وطنية مشتركة بين كل المدارس (نِسَب/حدود الضمان/السلسلة/الشطور):
// التعديل للمدير فقط — كان أي مستخدم مُصرَّح له بالتعديل يقدر يغيّرها على كل المدارس.
if (!isAdmin() && ($_SERVER["REQUEST_METHOD"] === "POST" || preg_grep("/^(delete|delete_set|delete_ded|delete_version|toggle)$/", array_keys($_GET)))) {
    $_SESSION["flash_error"] = "صلاحية المدير مطلوبة لتعديل القوانين / Accès administrateur requis";
    header("Location: " . BASE_URL . "index.php"); exit;
}
requireCsrf();

$currentPage = 'tax_brackets';
$pageTitle = 'Tranches d\'impôt / الشطور الضريبية';
$db = getDB();
$lang = $_SESSION['lang'] ?? 'fr';
// 👁️ 14/12/2026: «معاينة» من لائحة القوانين تفتح قانوناً واحداً (?vue=tax الشطور | ?vue=deduction التنزيل العائلي) — عرض فقط، لا يغيّر حفظاً ولا حساباً
$tbVue = (string)($_POST['vue'] ?? ($_GET['vue'] ?? '')); if (!in_array($tbVue, ['tax', 'deduction'], true)) $tbVue = '';
$tbQ = $tbVue !== '' ? '?vue=' . $tbVue : ''; $tbA = $tbVue !== '' ? '&vue=' . $tbVue : '';

// رقم خالٍ من الفواصل/المسافات → null (للحد الأعلى غير المحدود)
function tbNum($v) {
    $v = trim(str_replace([',', ' '], '', (string)$v));
    return ($v === '') ? null : (int)$v;
}
// اسم الشطر حسب ترتيبه (الأخير = ما زاد)
function bracketName($i, $isLast) {
    if ($isLast) return 'ما زاد';
    $ord = ['الأول','الثاني','الثالث','الرابع','الخامس','السادس','السابع','الثامن','التاسع','العاشر','الحادي عشر','الثاني عشر'];
    return 'الشطر ' . ($ord[$i] ?? ('رقم ' . ($i + 1)));
}

// إعادة الحساب التلقائي يستعمل recalcSalariesInRange المشتركة (محميّة: لا تمسّ المنقولين بلا إعداد)
function tbRecalcRange($db, $fromDate, $toDate = null) {
    return recalcSalariesInRange($db, $fromDate, $toDate);
}

// ===== 📎⚖️ ورقة وزارة المالية: القراءة/الكتابة بجدول الشطور هنا (قفل المصدر الواحد) =====
/** مجموعة الشطور السارية بتاريخ (للمقارنة) — سنوياً. */
function taxLawCurrentSet(PDO $db, string $asOf): array {
    $q = $db->prepare("SELECT effective_from FROM tax_brackets WHERE effective_from <= ? ORDER BY effective_from DESC LIMIT 1");
    $q->execute([$asOf]); $from = $q->fetchColumn();
    if (!$from) return ['from' => null, 'tiers' => []];
    $q = $db->prepare("SELECT annual_from, annual_to, rate_percent FROM tax_brackets WHERE effective_from = ? ORDER BY bracket_number");
    $q->execute([$from]);
    return ['from' => $from, 'tiers' => array_map(fn($r) => ['de' => (int)$r['annual_from'], 'a' => $r['annual_to'] === null ? 0 : (int)$r['annual_to'], 'taux' => (float)$r['rate_percent']], $q->fetchAll(PDO::FETCH_ASSOC))];
}

/**
 * الاعتماد: يكتب الشطور (+ التنزيل العائلي إن ورد) بتاريخ السريان ويعيد حساب ما بعده. يُرجع [true, عدد الرواتب المعاد حسابها] أو [false, رسالة].
 * لا يكتب فوق مجموعة موجودة بنفس التاريخ.
 */
function taxLawApply(PDO $db, int $docId, array $d): array {
    $err = taxLawValidate($d); if ($err) return [false, implode(' · ', $err)];
    // ⏪ (13/12/2026 — قاعدة القوانين: «واللي قبلو بيضل متل ما هو») تاريخ الورقة بشهر مرّ ⇒ تدخل الحساب من شهر الاعتماد، وتاريخها = «تاريخ تطبيق»؛ فرق الأشهر التي مرّت بصفحة المفعول الرجعي
    taxBracketLawEnsure();
    [$from, $applyFrom] = scaleVersionLawDates($d['date_effet']);
    $q = $db->prepare("SELECT COUNT(*) FROM tax_brackets WHERE effective_from = ?"); $q->execute([$from]);
    if ((int)$q->fetchColumn() > 0) return [false, "توجد مجموعة شطور بتاريخ $from — عدّلها من الجدول تحت أو احذفها أوّلاً"];
    $withDed = $d['abattement_personnel'] > 0;
    if ($withDed) { $q = $db->prepare("SELECT COUNT(*) FROM family_tax_deductions WHERE effective_from = ?"); $q->execute([$from]);
        if ((int)$q->fetchColumn() > 0) return [false, "يوجد تنزيل عائلي بتاريخ $from — عدّله من الجدول تحت أو احذفه أوّلاً"]; }
    $tiers = taxLawAnnualTiers($d); $cnt = count($tiers); $ord = ['الأول', 'الثاني', 'الثالث', 'الرابع', 'الخامس', 'السادس', 'السابع', 'الثامن', 'التاسع', 'العاشر', 'الحادي عشر', 'الثاني عشر'];
    $dedIds = [];
    try {
        $db->beginTransaction();
        msaLookupFlush();
        $ins = $db->prepare("INSERT INTO tax_brackets (bracket_number, bracket_name, rate_percent, annual_from, annual_to, monthly_from, monthly_to, effective_from, effective_to, apply_from) VALUES (?,?,?,?,?,?,?,?,NULL,?)");
        foreach ($tiers as $i => $t) {
            $last = ($i === $cnt - 1);
            $ins->execute([$i + 1, $last ? 'ما زاد' : 'الشطر ' . ($ord[$i] ?? ('رقم ' . ($i + 1))), $t['taux'], $t['de'], $last ? null : $t['a'],
                (int)round($t['de'] / 12), $last ? null : (int)round($t['a'] / 12), $from, $applyFrom]);
        }
        if ($withDed) {
            $p = $d['abattement_personnel']; $c = $d['abattement_conjoint']; $k = $d['abattement_enfant'];
            $rows = ['celibataire' => $p, 'marie_sans_enfants' => $p + $c, 'marie_1_enfant' => $p + $c + $k, 'marie_2_enfants' => $p + $c + 2 * $k,
                'marie_3_enfants' => $p + $c + 3 * $k, 'marie_4_enfants' => $p + $c + 4 * $k, 'marie_5_enfants' => $p + $c + 5 * $k];
            $insD = $db->prepare("INSERT INTO family_tax_deductions (social_status, social_status_ar, social_status_fr, annual_deduction, effective_from, apply_from) VALUES (?,?,?,?,?,?)");
            foreach ($rows as $st => $amt) { $insD->execute([$st, socialStatusLabel($st, 'ar'), socialStatusLabel($st, 'fr'), $amt, $from, $applyFrom]); $dedIds[] = (int)$db->lastInsertId(); }
        }
        $db->prepare("UPDATE tax_law_docs SET status = 'applique', lecture = ?, applied = ?, effective_from = ?, applied_at = NOW() WHERE id = ?")
           ->execute([json_encode($d, JSON_UNESCAPED_UNICODE), json_encode(['from' => $from, 'tiers' => $cnt, 'ded_ids' => $dedIds], JSON_UNESCAPED_UNICODE), $from, $docId]);
        $db->commit();
    } catch (Throwable $ex) { if ($db->inTransaction()) $db->rollBack(); return [false, 'تعذّر الحفظ: ' . mb_substr($ex->getMessage(), 0, 160)]; }
    msaLookupFlush();
    $n = (int)recalcSalariesInRange($db, $from, null);
    try { logAudit('tax_law_apply', 'tax_law_docs', $docId, null, ['from' => $from, 'tiers' => $cnt, 'deductions' => $withDed ? 1 : 0, 'recalc' => $n]); } catch (Throwable $e) {}
    return [true, $n];
}

/** التراجع عن ورقة معتمَدة: يشيل ما كتبته فقط ويعيد الحساب. */
function taxLawCancel(PDO $db, array $doc): array {
    $a = json_decode((string)($doc['applied'] ?? ''), true);
    if (($doc['status'] ?? '') !== 'applique' || !is_array($a) || empty($a['from'])) {
        $db->prepare("UPDATE tax_law_docs SET status = 'annule' WHERE id = ?")->execute([(int)$doc['id']]);
        return [true, 0];
    }
    try {
        $db->beginTransaction(); msaLookupFlush();
        $db->prepare("DELETE FROM tax_brackets WHERE effective_from = ?")->execute([$a['from']]);
        $ids = array_filter(array_map('intval', (array)($a['ded_ids'] ?? [])));
        if ($ids) $db->exec("DELETE FROM family_tax_deductions WHERE id IN (" . implode(',', $ids) . ")");
        $db->prepare("UPDATE tax_law_docs SET status = 'annule' WHERE id = ?")->execute([(int)$doc['id']]);
        $db->commit();
    } catch (Throwable $ex) { if ($db->inTransaction()) $db->rollBack(); return [false, 'تعذّر التراجع: ' . mb_substr($ex->getMessage(), 0, 160)]; }
    msaLookupFlush();
    $n = (int)recalcSalariesInRange($db, $a['from'], null);
    try { logAudit('tax_law_cancel', 'tax_law_docs', (int)$doc['id'], null, ['from' => $a['from'], 'recalc' => $n]); } catch (Throwable $e) {}
    return [true, $n];
}

// ===== 📎⚖️ ورقة وزارة المالية (11/12/2026): رفع ⇒ قراءة ⇒ مراجعة ⇒ «اعتماد» (عندها فقط تُكتب) ⇒ «تراجع» =====
taxLawEnsure(); taxBracketLawEnsure();
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($_POST['action'] ?? '', ['loi_upload', 'loi_apply', 'loi_cancel', 'loi_reread'], true)) {
    $la = $_POST['action']; $back = BASE_URL . 'pages/tax_brackets.php';
    $getDoc = function (int $id) use ($db) { $q = $db->prepare("SELECT * FROM tax_law_docs WHERE id = ?"); $q->execute([$id]); return $q->fetch(PDO::FETCH_ASSOC) ?: null; };
    if ($la === 'loi_upload') {
        $f = $_FILES['loi'] ?? null; $ext = $f ? strtolower(pathinfo((string)$f['name'], PATHINFO_EXTENSION)) : '';
        if ($f && (int)($f['error'] ?? 4) === 0 && (int)$f['size'] > 0 && in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'pdf'], true)) {
            $dir = __DIR__ . '/../uploads/tax_laws'; if (!is_dir($dir)) @mkdir($dir, 0777, true);
            $name = 'loi_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
            if (@move_uploaded_file($f['tmp_name'], $dir . '/' . $name)) {
                @set_time_limit(300);
                [$ok, $r] = taxLawRead($dir . '/' . $name);
                $db->prepare("INSERT INTO tax_law_docs (file, orig_name, status, lecture, created_by, created_at) VALUES (?,?,?,?,?,NOW())")
                   ->execute(['uploads/tax_laws/' . $name, mb_substr((string)$f['name'], 0, 250), $ok ? 'lu' : 'illisible', $ok ? json_encode(taxLawNormalize($r), JSON_UNESCAPED_UNICODE) : json_encode(['erreur' => $r], JSON_UNESCAPED_UNICODE), (string)($_SESSION['username'] ?? '')]);
                $back .= '?loi=' . (int)$db->lastInsertId();
                if ($ok) $_SESSION['flash_success'] = 'انقرت الورقة — راجع الأرقام حدّ الورقة ثمّ اكبس «اعتماد». لم يُكتب شيء بعد / Lu : vérifiez puis validez. Rien n’est encore appliqué.';
                else $_SESSION['flash_error'] = $r . ' — الورقة محفوظة، لم يُكتب شيء.';
            } else $_SESSION['flash_error'] = 'تعذّر حفظ الملفّ / Échec de l’envoi.';
        } else $_SESSION['flash_error'] = 'اختر صورة أو PDF للورقة / Choisissez une image ou un PDF.';
    } elseif (($doc = $getDoc((int)($_POST['doc_id'] ?? 0)))) {
        $back .= '?loi=' . (int)$doc['id'];
        if ($la === 'loi_reread' && in_array($doc['status'], ['lu', 'illisible'], true)) {
            @set_time_limit(300);
            [$ok, $r] = taxLawRead(__DIR__ . '/../' . $doc['file']);
            $db->prepare("UPDATE tax_law_docs SET status = ?, lecture = ? WHERE id = ?")->execute([$ok ? 'lu' : 'illisible', $ok ? json_encode(taxLawNormalize($r), JSON_UNESCAPED_UNICODE) : json_encode(['erreur' => $r], JSON_UNESCAPED_UNICODE), (int)$doc['id']]);
            if ($ok) $_SESSION['flash_success'] = 'انقرت الورقة من جديد — لم يُكتب شيء بعد.'; else $_SESSION['flash_error'] = $r;
        } elseif ($la === 'loi_apply' && in_array($doc['status'], ['lu', 'illisible'], true)) {
            $tr = []; foreach ((array)($_POST['t_de'] ?? []) as $i => $v) $tr[] = ['de' => $v, 'a' => $_POST['t_a'][$i] ?? '', 'taux' => $_POST['t_taux'][$i] ?? ''];
            $d = taxLawNormalize(['date_effet' => $_POST['date_effet'] ?? '', 'periode' => $_POST['periode'] ?? 'annuel', 'tranches' => $tr,
                'abattement_personnel' => $_POST['ab_p'] ?? 0, 'abattement_conjoint' => $_POST['ab_c'] ?? 0, 'abattement_enfant' => $_POST['ab_e'] ?? 0,
                'max_enfants' => $_POST['max_enfants'] ?? 0, 'reference' => $_POST['reference'] ?? '', 'remarques' => $_POST['remarques'] ?? '']);
            $db->prepare("UPDATE tax_law_docs SET lecture = ?, status = 'lu' WHERE id = ?")->execute([json_encode($d, JSON_UNESCAPED_UNICODE), (int)$doc['id']]);   // تصحيحاته تنحفظ حتى لو رُفض الاعتماد
            $err = taxLawValidate($d);
            if ($err) $_SESSION['flash_error'] = 'لم يُعتمد شيء: ' . implode(' · ', $err);
            elseif (($_POST['vu'] ?? '') !== '1') $_SESSION['flash_error'] = 'لم يُعتمد شيء: ضع علامة «قارنتُ الأرقام مع الورقة» أوّلاً.';
            // (11/12/2026 «ليش هوي ما بيغير دغري» ⇒ «اوك») إعادة الحساب من تاريخ السريان واجبة قانوناً ⇒ بلا علامة ثانية؛ العدد يُعرض قبل وبعد.
            else {
                [$ok, $r] = taxLawApply($db, (int)$doc['id'], $d); if (session_status() !== PHP_SESSION_ACTIVE) @session_start();   // إعادة الاحتساب الطويلة تقفل الجلسة ⇒ نفتحها لتظهر رسالة النتيجة
                if ($ok) $_SESSION['flash_success'] = 'اعتُمدت الورقة: الشطور' . ($d['abattement_personnel'] > 0 ? ' والتنزيل العائلي' : '') . ' تسري من ' . $d['date_effet'] . (substr($d['date_effet'], 0, 7) < date('Y-m') ? ' (تاريخ تطبيق): الأشهر اللي مرقت ما تغيّرت وفرقها بصفحة المفعول الرجعي، ودخلت الحساب من هالشهر' : '') . ' — أُعيد حساب ضريبة ' . number_format((int)$r) . ' راتباً. ما قبل هذا التاريخ لم يتغيّر / Appliqué.';
                else $_SESSION['flash_error'] = 'لم يُعتمد شيء: ' . $r;
            }
        } elseif ($la === 'loi_cancel') {
            [$ok, $r] = taxLawCancel($db, $doc); if (session_status() !== PHP_SESSION_ACTIVE) @session_start();   // إعادة الاحتساب الطويلة تقفل الجلسة ⇒ نفتحها لتظهر رسالة النتيجة
            if ($ok) $_SESSION['flash_success'] = $doc['status'] === 'applique' ? ('تمّ التراجع: شيلت شطور هذه الورقة وأُعيد حساب ' . number_format((int)$r) . ' راتباً على الشطور السابقة / Annulé.') : 'أُلغيت الورقة — لم يكن قد كُتب منها شيء / Écartée.';
            else $_SESSION['flash_error'] = $r;
        }
    }
    header('Location: ' . $back); exit;
}

$statuses = ['celibataire','marie_sans_enfants','marie_1_enfant','marie_2_enfants','marie_3_enfants','marie_4_enfants','marie_5_enfants'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    try {
        // ===== حفظ مجموعة شطور كاملة لتاريخ سريان واحد (إدخال شهري، يُخزَّن شهري + سنوي) =====
        if ($action === 'save_set') {
            $from = $_POST['effective_from'] ?: null;
            $origFrom = $_POST['orig_from'] ?: null; // عند التعديل: التاريخ الأصلي للمجموعة
            // 📅 (14/12/2026) «إلى» لا تُكتب باليد: جديدة ⇒ بلا نهاية (تنتهي لحالها عند القانون التالي)؛ تعديل ⇒ نهايتها المحفوظة قديماً تبقى
            $to = null; if ($origFrom) { $qTo = $db->prepare("SELECT effective_to FROM tax_brackets WHERE effective_from = ? LIMIT 1"); $qTo->execute([$origFrom]); $to = $qTo->fetchColumn() ?: null; if ($to && $from && $to < $from) $to = null; }
            if (!$from) throw new Exception('تاريخ السريان (من) مطلوب');

            // (array) يمنع TypeError إن أُرسِل الحقل قيمةً مفردة بدل مصفوفة
            $rates = (array)($_POST['rate'] ?? []);
            $froms = (array)($_POST['monthly_from'] ?? []);
            $tos   = (array)($_POST['monthly_to'] ?? []);
            $tiers = [];
            for ($i = 0; $i < count($rates); $i++) {
                $r = trim((string)($rates[$i] ?? ''));
                if ($r === '') continue;
                $mf = tbNum($froms[$i] ?? '0') ?? 0;
                $mt = tbNum($tos[$i] ?? '');     // null = غير محدود (الشطر الأخير)
                $tiers[] = ['rate' => (float)$r, 'from' => $mf, 'to' => $mt];
            }
            if (empty($tiers)) throw new Exception('أدخل شطراً واحداً على الأقل بنسبة صحيحة');
            // ⏪ مجموعة **جديدة** بتاريخ بشهر مرّ ⇒ تدخل الحساب من شهر كتابتها وتاريخها = «تاريخ تطبيق» (تعديل مجموعة موجودة كما كان)
            $applyFrom = null; if (!$origFrom) { [$from, $applyFrom] = scaleVersionLawDates($from); if ($applyFrom && $to && $to < $from) throw new Exception('تاريخ النهاية قبل اليوم — مجموعة لفترة مرّت كلّها لا تُضاف هنا'); }
            else { $qa = $db->prepare("SELECT MIN(apply_from) FROM tax_brackets WHERE effective_from = ?"); $qa->execute([$origFrom]); $applyFrom = $qa->fetchColumn() ?: null; if ($applyFrom && $applyFrom >= $from) $applyFrom = null; }

            $db->beginTransaction();
            $delDate = $origFrom ?: $from;
            msaLookupFlush(); $db->prepare("DELETE FROM tax_brackets WHERE effective_from = ?")->execute([$delDate]);

            $ins = $db->prepare("INSERT INTO tax_brackets
                (bracket_number, bracket_name, rate_percent, annual_from, annual_to, monthly_from, monthly_to, effective_from, effective_to, apply_from)
                VALUES (?,?,?,?,?,?,?,?,?,?)");
            $cnt = count($tiers);
            foreach ($tiers as $idx => $t) {
                $isLast = ($idx === $cnt - 1);
                $aFrom = $t['from'] * 12;
                $aTo   = $t['to'] !== null ? $t['to'] * 12 : null;
                $ins->execute([$idx + 1, bracketName($idx, $isLast), $t['rate'],
                               $aFrom, $aTo, $t['from'], $t['to'], $from, $to, $applyFrom]);
            }
            $db->commit();
            // إعادة حساب تلقائية للأشهر المتأثّرة (من تاريخ السريان إلى نهايته أو حتى الآن)
            $nRec = tbRecalcRange($db, $from, $to);
            $_SESSION['flash_success'] = "تم حفظ مجموعة الشطور ($cnt شطر) السارية من {$from}، وأُعيد حساب ضريبة $nRec راتب تلقائياً / Enregistré + $nRec recalculés" . ($applyFrom ? ' — ⏪ التطبيق من ' . substr($applyFrom, 5, 2) . '/' . substr($applyFrom, 0, 4) . ': الأشهر اللي مرقت ما تغيّرت، فرقها بصفحة المفعول الرجعي' : '');
        }

        // ===== حفظ تنزيل عائلي =====
        elseif ($action === 'save_deduction') {
            $st = $_POST['social_status'] ?? '';
            if (!in_array($st, $statuses, true)) throw new Exception('وضع عائلي غير صالح');
            $amt = tbNum($_POST['annual_deduction'] ?? '');
            $from = $_POST['effective_from'] ?: null;
            if ($amt === null) throw new Exception('قيمة التنزيل مطلوبة');
            if (!$from) throw new Exception('تاريخ السريان مطلوب');
            $id = (int)($_POST['ded_id'] ?? 0);
            if ($id > 0) {
                msaLookupFlush(); $db->prepare("UPDATE family_tax_deductions SET social_status=?, social_status_ar=?, social_status_fr=?, annual_deduction=?, effective_from=? WHERE id=?")
                   ->execute([$st, socialStatusLabel($st,'ar'), socialStatusLabel($st,'fr'), $amt, $from, $id]);
            } else {
                [$from, $applyFromD] = scaleVersionLawDates($from);   // ⏪ تنزيل جديد بتاريخ بشهر مرّ ⇒ من شهر الكتابة + تاريخ تطبيق
                msaLookupFlush(); $db->prepare("INSERT INTO family_tax_deductions (social_status, social_status_ar, social_status_fr, annual_deduction, effective_from, apply_from) VALUES (?,?,?,?,?,?)")
                   ->execute([$st, socialStatusLabel($st,'ar'), socialStatusLabel($st,'fr'), $amt, $from, $applyFromD]);
            }
            // إعادة حساب تلقائية من تاريخ سريان التنزيل وطالع
            $nRec = tbRecalcRange($db, $from, null);
            $_SESSION['flash_success'] = "تم حفظ التنزيل العائلي، وأُعيد حساب ضريبة $nRec راتب تلقائياً / Enregistré + $nRec recalculés" . (!empty($applyFromD) ? ' — ⏪ التطبيق من ' . substr($applyFromD, 5, 2) . '/' . substr($applyFromD, 0, 4) . ': الأشهر اللي مرقت ما تغيّرت، فرقها بصفحة المفعول الرجعي' : '');
        }
    } catch (Exception $e) {
        if ($db->inTransaction()) $db->rollBack();
        $_SESSION['flash_error'] = $e->getMessage();
    }
    header('Location: ' . BASE_URL . 'pages/tax_brackets.php' . $tbQ);
    exit;
}

if (isset($_GET['delete_set'])) {
    requireWriteAction(); // 🔒 قراءة-فقط ممنوع + مصدر داخلي فقط
    $d = $_GET['delete_set'];
    $et = $db->prepare("SELECT effective_to FROM tax_brackets WHERE effective_from = ? LIMIT 1");
    $et->execute([$d]); $etVal = $et->fetchColumn() ?: null;
    msaLookupFlush(); $db->prepare("DELETE FROM tax_brackets WHERE effective_from = ?")->execute([$d]);
    $nRec = tbRecalcRange($db, $d, $etVal); // إعادة حساب المدى المتأثّر بالشطور المتبقّية
    $_SESSION['flash_success'] = "تم حذف مجموعة الشطور، وأُعيد حساب $nRec راتب تلقائياً / Supprimé";
    header('Location: ' . BASE_URL . 'pages/tax_brackets.php' . $tbQ);
    exit;
}
if (isset($_GET['delete_ded'])) {
    requireWriteAction(); // 🔒 قراءة-فقط ممنوع + مصدر داخلي فقط
    $df = $db->prepare("SELECT effective_from FROM family_tax_deductions WHERE id = ?");
    $df->execute([(int)$_GET['delete_ded']]); $dfVal = $df->fetchColumn();
    msaLookupFlush(); $db->prepare("DELETE FROM family_tax_deductions WHERE id = ?")->execute([(int)$_GET['delete_ded']]);
    $nRec = $dfVal ? tbRecalcRange($db, $dfVal, null) : 0;
    $_SESSION['flash_success'] = "تم حذف التنزيل، وأُعيد حساب $nRec راتب تلقائياً / Supprimé";
    header('Location: ' . BASE_URL . 'pages/tax_brackets.php' . $tbQ);
    exit;
}

// المجموعة قيد التعديل
$editSet = null; $editSetFrom = $_GET['edit_set'] ?? '';
if ($editSetFrom !== '') {
    $stmt = $db->prepare("SELECT * FROM tax_brackets WHERE effective_from = ? ORDER BY bracket_number");
    $stmt->execute([$editSetFrom]);
    $editSet = $stmt->fetchAll() ?: null;
}
$editEffTo = $editSet ? ($editSet[0]['effective_to'] ?? '') : '';

$editDed = null;
if (isset($_GET['edit_ded'])) {
    $stmt = $db->prepare("SELECT * FROM family_tax_deductions WHERE id = ?");
    $stmt->execute([(int)$_GET['edit_ded']]);
    $editDed = $stmt->fetch() ?: null;
}

$allRows = $db->query("SELECT * FROM tax_brackets ORDER BY effective_from DESC, bracket_number ASC")->fetchAll();
$sets = [];
foreach ($allRows as $r) $sets[$r['effective_from']][] = $r;

$dedRows = $db->query("SELECT * FROM family_tax_deductions ORDER BY effective_from DESC, FIELD(social_status,'celibataire','marie_sans_enfants','marie_1_enfant','marie_2_enfants','marie_3_enfants','marie_4_enfants','marie_5_enfants')")->fetchAll();
$dedByDate = [];
foreach ($dedRows as $r) $dedByDate[$r['effective_from']][] = $r;

include __DIR__ . '/../includes/header.php';

// صفوف النموذج: قيم شهرية (من السنوي/12 لضمان التطابق) أو صف فارغ
$formTiers = [];
if ($editSet) {
    foreach ($editSet as $r) {
        $formTiers[] = [
            'from' => (int)round($r['annual_from'] / 12),
            'to'   => $r['annual_to'] !== null ? (int)round($r['annual_to'] / 12) : '',
            'rate' => $r['rate_percent'],
        ];
    }
} else {
    $formTiers[] = ['from'=>0,'to'=>'','rate'=>''];
}
?>

<?php /* 👁️ 14/12/2026 «حط معاينة… جديد او تعديل او حزف وبعدين حفظ» + «كبسة كنسل»: نفس شكل صفحة النقل — الخانات مسكّرة حتى «جديد»/«تعديل» */ ?>
<?php /* ⚖️ 15/12/2026: الساري اليوم بسطرين — قانون العمل / قانون المعلمين (عرض فقط) */ require_once __DIR__ . '/../includes/laws_hub.php'; if (($tbVue) !== '') echo lawsHubRegimeBox($db, $lang, $tbVue); ?>
<div class="no-print" id="loiBar" style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:10px">
    <a class="btn btn-primary btn-sm" href="<?= BASE_URL ?>pages/state_laws.php"><i class="fas fa-scale-balanced"></i> <?= $lang === 'ar' ? 'كل القوانين' : 'Toutes les lois' ?></a>
    <?php if ($tbVue !== 'deduction'): ?><a class="btn btn-success btn-sm" id="loiNewBtn" href="<?= e(BASE_URL . 'pages/tax_brackets.php?new=set' . $tbA) ?>#loiFormSet"><i class="fas fa-plus"></i> <?= $lang === 'ar' ? 'جديد — شطور' : 'Nouveau — tranches' ?></a><?php endif; ?>
    <?php if ($tbVue !== 'tax'): ?><a class="btn btn-success btn-sm" id="loiNewDedBtn" href="<?= e(BASE_URL . 'pages/tax_brackets.php?new=ded' . $tbA) ?>#loiFormDed"><i class="fas fa-plus"></i> <?= $lang === 'ar' ? 'جديد — تنزيل عائلي' : 'Nouveau — abattement familial' ?></a><?php endif; ?>
</div>
<?php if ($tbVue !== 'deduction'): /* ===== قسم الشطور (ورقة المالية + الخانات + المجموعات) ===== */ ?>
<?php /* ===== 📎⚖️ ورقة وزارة المالية ===== */
$loiDocs = $db->query("SELECT * FROM tax_law_docs ORDER BY id DESC LIMIT 30")->fetchAll(PDO::FETCH_ASSOC);
$loiCur = null; foreach ($loiDocs as $ld) if ((int)$ld['id'] === (int)($_GET['loi'] ?? 0)) $loiCur = $ld;
$loiSt = ['lu' => ['للمراجعة — لم تُعتمد', '#b45309'], 'illisible' => ['لم تُقرأ — إدخال يدوي', '#b91c1c'], 'applique' => ['معتمَدة ✓', '#166534'], 'annule' => ['ملغاة', '#64748b']];
$loiN = fn($v) => $v ? number_format((int)$v) : '';
?>
<div class="card" id="loiCard" style="border:2px solid #1F4E5F">
    <div class="card-header"><h3>
        <span dir="ltr"><i class="fas fa-paperclip"></i> Page du ministère des Finances — lire et appliquer</span>
        <div style="font-size:0.85em;font-weight:600;opacity:0.9">ورقة وزارة المالية — ارفعها، البرنامج يقرأ الشطور والتنزيل العائلي وتاريخهما، وأنت تراجع وتكبس «اعتماد»</div>
    </h3></div>
    <div class="card-body">
        <?php if (isAdmin()): ?>
        <form method="POST" enctype="multipart/form-data" style="display:flex;gap:8px;align-items:center;flex-wrap:wrap" onsubmit="this.querySelector('button').disabled=true;this.querySelector('button').textContent='عم يقرأ الورقة… / Lecture…'">
            <?= csrfField() ?><input type="hidden" name="action" value="loi_upload">
            <input type="file" name="loi" accept="image/*,.pdf" required class="form-control" style="max-width:360px">
            <button class="btn btn-primary"><i class="fas fa-upload"></i> ارفع واقرأ / Lire</button>
            <small class="text-muted">صورة أو PDF. <b>الرفع لا يغيّر أيّ رقم</b> — لا شيء يُطبَّق قبل كبسة «اعتماد».<?= taxLawReady() ? '' : ' <span style="color:#b91c1c;font-weight:700">خدمة القراءة غير مفعَّلة: الورقة تُحفظ والأرقام تُدخَل يدوياً.</span>' ?></small>
        </form>
        <?php endif; ?>

        <?php if ($loiCur):
            $ld = json_decode((string)$loiCur['lecture'], true) ?: []; $lErr = (string)($ld['erreur'] ?? '');
            $d = taxLawNormalize($ld); $isImg = !preg_match('/\.pdf$/i', $loiCur['file']); $open = in_array($loiCur['status'], ['lu', 'illisible'], true);
            $vErr = $open && $d['tranches'] ? taxLawValidate($d) : [];
            $annual = taxLawAnnualTiers($d); $asOf = $d['date_effet'] ?: date('Y-m-d');
            $curSet = taxLawCurrentSet($db, $loiCur['status'] === 'applique' ? date('Y-m-d', strtotime($asOf . ' -1 day')) : $asOf);
            $imp = ($open && $d['date_effet'] && !$vErr) ? taxLawImpact($db, $d['date_effet']) : null;
            $rowsN = max(count($d['tranches']) + ($open ? 2 : 0), $open ? 8 : 0);
            $curU = familyDeductionUnits($asOf); ?>
        <hr>
        <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;margin-bottom:8px">
            <b>الورقة: <?= e($loiCur['orig_name'] ?: basename($loiCur['file'])) ?></b>
            <span style="font-weight:800;color:<?= $loiSt[$loiCur['status']][1] ?? '#64748b' ?>"><?= e($loiSt[$loiCur['status']][0] ?? $loiCur['status']) ?></span>
        </div>
        <?php if ($lErr !== ''): ?><div class="alert alert-error" style="margin-bottom:8px"><?= e($lErr) ?> — فيك تدخّل الأرقام بإيدك هون حدّ الورقة.</div><?php endif; ?>
        <div style="display:grid;grid-template-columns:minmax(300px,1fr) minmax(420px,1.2fr);gap:14px;align-items:start">
            <div style="border:1px solid #e2e8f0;border-radius:10px;padding:6px;background:#f8fafc;position:sticky;top:70px">
                <?php if ($isImg): ?><a href="<?= e(BASE_URL . $loiCur['file']) ?>" target="_blank"><img src="<?= e(BASE_URL . $loiCur['file']) ?>" alt="" style="width:100%;border-radius:6px"></a>
                <?php else: ?><iframe src="<?= e(BASE_URL . $loiCur['file']) ?>" style="width:100%;height:560px;border:0;border-radius:6px"></iframe><div><a href="<?= e(BASE_URL . $loiCur['file']) ?>" target="_blank">فتح الورقة / Ouvrir</a></div><?php endif; ?>
            </div>
            <form method="POST" id="loiForm">
                <?= csrfField() ?><input type="hidden" name="doc_id" value="<?= (int)$loiCur['id'] ?>">
                <?php if ($d['reference'] !== ''): ?><div style="margin-bottom:6px"><small class="text-muted">المرجع:</small> <b><?= e($d['reference']) ?></b></div><?php endif; ?>
                <input type="hidden" name="reference" value="<?= e($d['reference']) ?>"><input type="hidden" name="remarques" value="<?= e($d['remarques']) ?>"><input type="hidden" name="max_enfants" value="<?= (int)$d['max_enfants'] ?>">
                <?php if ($d['remarques'] !== ''): ?><div class="alert alert-info" style="margin-bottom:8px;background:#fffbeb;border-color:#f59e0b;color:#92400e"><b>انتبه (من القراءة):</b> <?= e($d['remarques']) ?></div><?php endif; ?>
                <div class="form-row cols-2">
                    <div class="form-group"><label class="form-label">تاريخ السريان (من) <span style="color:#b91c1c">*</span></label>
                        <input type="date" name="date_effet" class="form-control" value="<?= e($d['date_effet']) ?>" <?= $open ? 'required' : 'disabled' ?>>
                        <?php if ($open && $d['date_effet'] === ''): ?><small style="color:#b91c1c;font-weight:700">الورقة ما ذكرت تاريخ سريان — اكتبه أنت.</small><?php endif; ?></div>
                    <div class="form-group"><label class="form-label">الأرقام بالورقة</label>
                        <select name="periode" class="form-select" <?= $open ? '' : 'disabled' ?>><option value="annuel"<?= $d['periode'] === 'annuel' ? ' selected' : '' ?>>سنوية / Annuelles</option><option value="mensuel"<?= $d['periode'] === 'mensuel' ? ' selected' : '' ?>>شهرية / Mensuelles</option></select></div>
                </div>
                <style>#loiTiers tr.loi-dif td{background:#fef9c3 !important}</style>
                <table class="table" style="font-size:13px" id="loiTiers">
                    <thead><tr><th>#</th><th>من</th><th>إلى <small>(فارغ = ما زاد)</small></th><th>النسبة ٪</th><th>الساري اليوم<?= $curSet['from'] ? ' <small>(من ' . e($curSet['from']) . ')</small>' : '' ?></th></tr></thead>
                    <tbody>
                    <?php for ($i = 0; $i < $rowsN; $i++): $t = $d['tranches'][$i] ?? null; $c = $curSet['tiers'][$i] ?? null; $a = $annual[$i] ?? null;
                        $diff = $a && (!$c || $c['de'] !== $a['de'] || $c['a'] !== $a['a'] || abs($c['taux'] - $a['taux']) > 0.0001); ?>
                    <tr<?= $diff ? ' class="loi-dif"' : '' ?>>
                        <td><?= $i + 1 ?></td>
                        <td><input type="text" inputmode="numeric" name="t_de[]" class="form-control" style="padding:3px 6px;text-align:left" dir="ltr" value="<?= $t ? number_format($t['de']) : '' ?>" <?= $open ? '' : 'disabled' ?>></td>
                        <td><input type="text" inputmode="numeric" name="t_a[]" class="form-control" style="padding:3px 6px;text-align:left" dir="ltr" value="<?= $t && $t['a'] ? number_format($t['a']) : '' ?>" <?= $open ? '' : 'disabled' ?>></td>
                        <td><input type="text" inputmode="decimal" name="t_taux[]" class="form-control" style="padding:3px 6px;max-width:80px;text-align:left" dir="ltr" value="<?= $t ? rtrim(rtrim(number_format($t['taux'], 2, '.', ''), '0'), '.') : '' ?>" <?= $open ? '' : 'disabled' ?>></td>
                        <td style="white-space:nowrap;color:#475569" dir="ltr"><?= $c ? (number_format($c['de']) . ' → ' . ($c['a'] ? number_format($c['a']) : '∞') . ' · ' . rtrim(rtrim(number_format($c['taux'], 2, '.', ''), '0'), '.') . '%') : '—' ?></td>
                    </tr>
                    <?php endfor; ?>
                    </tbody>
                </table>
                <small class="text-muted d-block" style="margin-bottom:8px">الأصفر = مختلف عن الساري اليوم (المقارنة بالقيم السنوية). إذا الورقة كاتبة «من 720,000,001» بينكتب هون 720,000,000: الشطر يبدأ حيث انتهى السابق، بلا ليرة ضايعة.</small>
                <div class="form-row cols-3">
                    <?php foreach ([['ab_p', 'التنزيل الشخصي / سنة', $d['abattement_personnel'], $curU['personal']], ['ab_c', 'الزوج/الزوجة / سنة', $d['abattement_conjoint'], $curU['spouse']], ['ab_e', 'الولد الواحد / سنة', $d['abattement_enfant'], $curU['child']]] as [$nm, $lb, $v, $cv]): ?>
                    <div class="form-group"><label class="form-label"><?= $lb ?></label>
                        <input type="text" inputmode="numeric" name="<?= $nm ?>" class="form-control" dir="ltr" style="text-align:left<?= $v && $v !== $cv ? ';background:#fef9c3' : '' ?>" value="<?= $loiN($v) ?>" <?= $open ? '' : 'disabled' ?>>
                        <small class="text-muted">الساري: <?= number_format($cv) ?></small></div>
                    <?php endforeach; ?>
                </div>
                <small class="text-muted d-block" style="margin-bottom:10px">الثلاث فارغة = الورقة ما فيها تنزيل عائلي ⇒ التنزيل الحالي يبقى كما هو.</small>

                <?php if ($open && isAdmin()): ?>
                    <?php if ($vErr): ?><div class="alert alert-error" id="loiErr"><b>لا يمكن الاعتماد قبل تصحيح:</b> <?= e(implode(' · ', $vErr)) ?></div><?php endif; ?>
                    <?php if ($imp): ?><div id="loiImpact" style="border:2px solid <?= $imp['n'] ? '#f59e0b' : '#16a34a' ?>;border-radius:10px;padding:10px;margin-bottom:10px;background:<?= $imp['n'] ? '#fffbeb' : '#f0fdf4' ?>">
                        <?php if ($imp['n']): ?><b style="color:#92400e">للعلم — الرواتب:</b> من <?= e(formatDate($d['date_effet'])) ?> وطالع في <b><?= number_format($imp['n']) ?></b> راتباً مخزَّناً (<?= number_format($imp['emps']) ?> موظفاً، من <?= e($imp['first']) ?> إلى <?= e($imp['last']) ?><?= $imp['paid'] ? '، منها <b>' . number_format($imp['paid']) . ' مدفوعة</b>' : '' ?>). عند الاعتماد يُعاد حسابها لحالها على الشطور الجديدة (القانون يسري من تاريخه). ما قبل هذا التاريخ لا يُمسّ.
                        <?php else: ?><b style="color:#166534">لا راتب مخزَّن من <?= e(formatDate($d['date_effet'])) ?> وطالع</b> ⇒ الاعتماد لا يغيّر أيّ راتب موجود؛ الشطور الجديدة تُستعمل عند تحضير رواتب ذلك التاريخ.<?php endif; ?>
                    </div><?php endif; ?>
                    <label style="display:block;margin-bottom:10px;font-weight:800"><input type="checkbox" name="vu" value="1"> قارنتُ الأرقام مع الورقة رقماً رقماً</label>
                    <div style="display:flex;gap:8px;flex-wrap:wrap">
                        <button class="btn btn-success" name="action" value="loi_apply"><i class="fas fa-check"></i> اعتماد / Valider et appliquer</button>
                        <?php if (taxLawReady()): ?><button class="btn btn-primary" name="action" value="loi_reread" formnovalidate>اقرأ الورقة من جديد</button><?php endif; ?>
                        <button class="btn btn-secondary" name="action" value="loi_cancel" formnovalidate onclick="return confirm('تُلغى هذه الورقة (لم يُكتب منها شيء) — أكيد؟')">إلغاء الورقة</button>
                    </div>
                    <small class="text-muted d-block" style="margin-top:6px">كبسة «اعتماد» تحفظ تصحيحاتك أوّلاً ثمّ تفحص الأرقام؛ إن وُجد خطأ لا يُكتب شيء.</small>
                <?php elseif ($loiCur['status'] === 'applique' && isAdmin()): ?>
                    <div class="alert alert-info">معتمَدة في <?= e(formatDate(substr((string)$loiCur['applied_at'], 0, 10))) ?> — تسري من <b><?= e(formatDate((string)$loiCur['effective_from'])) ?></b>.</div>
                    <button class="btn btn-danger" name="action" value="loi_cancel" formnovalidate onclick="return confirm('تراجع: تُشال شطور وتنزيل هذه الورقة ويُعاد حساب الرواتب من تاريخها على الشطور السابقة — أكيد؟')"><i class="fas fa-rotate-left"></i> تراجع عن هذه الورقة</button>
                <?php endif; ?>
            </form>
        </div>
        <?php endif; ?>

        <?php if ($loiDocs): ?>
        <details style="margin-top:12px"<?= $loiCur ? '' : ' open' ?>><summary style="cursor:pointer;font-weight:700;color:#1F4E5F">الأوراق المرفوعة (<?= count($loiDocs) ?>) ▾</summary>
        <table class="table" style="font-size:12.5px;margin-top:6px"><thead><tr><th>الورقة</th><th>رُفعت</th><th>تسري من</th><th>الحالة</th><th></th></tr></thead><tbody>
        <?php foreach ($loiDocs as $ldc): ?><tr>
            <td><a href="<?= e(BASE_URL . $ldc['file']) ?>" target="_blank"><?= e($ldc['orig_name'] ?: basename($ldc['file'])) ?></a></td>
            <td><?= e(formatDate(substr((string)$ldc['created_at'], 0, 10))) ?></td>
            <td><?= $ldc['effective_from'] ? e(formatDate($ldc['effective_from'])) : '—' ?></td>
            <td style="font-weight:700;color:<?= $loiSt[$ldc['status']][1] ?? '#64748b' ?>"><?= e($loiSt[$ldc['status']][0] ?? $ldc['status']) ?></td>
            <td><a class="btn btn-primary" style="padding:2px 10px" href="<?= e(BASE_URL . 'pages/tax_brackets.php?loi=' . (int)$ldc['id']) ?>#loiCard">عرض</a></td>
        </tr><?php endforeach; ?>
        </tbody></table></details>
        <?php endif; ?>
    </div>
</div>

<div class="alert alert-info">
    <i class="fas fa-info-circle"></i>
    <?= $lang === 'ar'
        ? 'أدخل شطور <strong>ضريبة الرواتب والأجور (الباب الثاني)</strong> كما وردت في القانون، بالقيم <strong>الشهرية</strong>، مع تاريخ سريان كل قانون. كل ما تصدر الدولة قانوناً جديداً (مثل القانون 324/2024)، أضف مجموعة شطور جديدة بتاريخها — والبرنامج يحسب ضريبة كل شهر تلقائياً حسب الشطور السارية في تاريخه. اترك «لغاية» فارغاً في الشطر الأخير (ما زاد = غير محدود). يُحوّل البرنامج الشهري إلى سنوي (×12) لاحتساب الضريبة.'
        : 'Saisissez les tranches de l\'impôt sur les salaires (Titre 2) en valeurs <strong>mensuelles</strong>, avec la date d\'effet de chaque loi. Le calcul utilise les tranches en vigueur selon le mois. Laissez le plafond vide pour la dernière tranche.' ?>
</div>

<!-- ===== نموذج إضافة/تعديل مجموعة شطور ===== -->
<div class="card" id="loiFormSet"<?= ($editSet || ($_GET['new'] ?? '') === 'set') ? '' : ' hidden' ?>>
    <div class="card-header"><h3>
        <span dir="ltr"><i class="fas fa-layer-group"></i> <?= $editSet ? ('Modifier le jeu de tranches dès ' . e($editSetFrom)) : 'Nouveau jeu de tranches' ?></span>
        <div style="font-size:0.85em;font-weight:600;opacity:0.9"><?= $editSet ? ('تعديل مجموعة الشطور السارية من ' . e($editSetFrom)) : 'إضافة مجموعة شطور جديدة' ?></div>
    </h3></div>
    <div class="card-body">
        <form method="POST"<?= $editSet ? ' class="lockedit"' : '' ?>>
            <?= csrfField() ?>
            <input type="hidden" name="action" value="save_set">
            <input type="hidden" name="orig_from" value="<?= e($editSetFrom) ?>"><input type="hidden" name="vue" value="<?= e($tbVue) ?>">
            <div class="form-row cols-2">
                <div class="form-group">
                    <label class="form-label">Du / تاريخ السريان (من) <span style="color:#b91c1c">*</span></label>
                    <input type="date" name="effective_from" class="form-control" value="<?= e($editSetFrom ?: date('Y-m-d')) ?>" required>
                </div>
                <?= lawAutoToNote() ?>
            </div>
            <?php if (!$editSetFrom): ?><div id="txLaw" style="margin:0 0 12px;padding:10px 14px;border-radius:12px;background:#fef9c3;border:1px solid #fde047;font-weight:600">
                <?= ($lang ?? 'fr') === 'ar' ? '«تاريخ السريان» = تاريخ التطبيق. إذا كان بشهر مرق: الأشهر اللي مرقت بتضلّ متل ما هي، والشطور الجديدة بتدخل الحساب من هالشهر، وفرق الأشهر اللي مرقت بيطلع بصفحة «المفعول الرجعي».'
                    : '« Du » = date d’application. Si elle est dans un mois passé : les mois passés restent tels quels, le nouveau barème entre dans le calcul à partir de ce mois, et la différence des mois passés apparaît dans la page « Rétroactif ».' ?></div><?php endif; ?>

            <table class="table" id="tiersTable">
                <thead><tr>
                    <th style="width:120px">Tranche / الشطر</th>
                    <th>De (mensuel) / من (شهري ل.ل)</th>
                    <th>À (mensuel) / لغاية (شهري ل.ل)</th>
                    <th style="width:110px">Taux % / النسبة %</th>
                    <th style="width:50px"></th>
                </tr></thead>
                <tbody id="tiersBody">
                    <?php foreach ($formTiers as $i => $t): $isLast = ($i === count($formTiers)-1); ?>
                    <tr>
                        <td class="tier-num"><?= e(bracketName($i, $isLast && count($formTiers)>1)) ?></td>
                        <td><input type="number" name="monthly_from[]" class="form-control" min="0" step="1" value="<?= e($t['from']) ?>"></td>
                        <td><input type="number" name="monthly_to[]" class="form-control" min="0" step="1" value="<?= e($t['to']) ?>" placeholder="illimité / فارغ=غير محدود"></td>
                        <td><input type="number" name="rate[]" class="form-control" min="0" step="0.01" value="<?= e($t['rate']) ?>"></td>
                        <td><button type="button" class="btn btn-sm btn-danger" onclick="removeTier(this)"><i class="fas fa-times"></i></button></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <button type="button" class="btn btn-light btn-sm" onclick="addTier()"><i class="fas fa-plus"></i> Ajouter / إضافة شطر</button>

            <div style="margin-top:14px">
                <button type="submit" class="btn btn-success"><i class="fas fa-floppy-disk"></i> Enregistrer / حفظ</button>
                <a href="<?= e(BASE_URL . 'pages/tax_brackets.php' . $tbQ) ?>" class="btn btn-secondary loi-annuler"><i class="fas fa-xmark"></i> Annuler / إلغاء</a>
            </div>
        </form>
    </div>
</div>

<!-- ===== عرض مجموعات الشطور (متل القانون: اسم الشطر + شهري + سنوي + نسبة) ===== -->
<?php if (empty($sets)): ?>
    <div class="alert alert-warning">Aucune tranche. / لا توجد شطور مُدخلة بعد.</div>
<?php else: foreach ($sets as $date => $rows): ?>
<div class="card">
    <div class="card-header" style="display:flex;justify-content:space-between;align-items:center">
        <?php $txNx = $txNx ?? lawNextFromMap(array_keys($sets)); $to = lawAutoTo($rows[0]['effective_to'] ?? null, $txNx[(string)$date] ?? null); /* 📅 14/12/2026: «إلى» محسوبة من القانون التالي */ ?>
        <h3>
            <span dir="ltr"><i class="fas fa-percent"></i> Impôt sur salaires — dès <?= formatDate($date) ?><?= $to ? (' — au ' . formatDate($to)) : ' <span class="badge badge-success">En vigueur</span>' ?></span>
            <div style="font-size:0.85em;font-weight:600;opacity:0.9">ضريبة الرواتب والأجور (الباب الثاني) — سارية من <?= formatDate($date) ?><?= $to ? (' — إلى ' . formatDate($to)) : ' <span class="badge badge-success">سارية</span>' ?></div>
        </h3>
        <div style="white-space:nowrap">
            <?php $txR = taxLawRetroSets()[$date] ?? null; if ($txR): ?><a class="rh-retro btn btn-sm btn-light" href="<?= e(BASE_URL . 'pages/law_retro.php?law=tx:' . $date) ?>" style="font-weight:700">⏪ <?= $lang === 'ar' ? 'التطبيق من ' : 'Application dès ' ?><span dir="ltr"><?= e(substr($txR['apply'], 5, 2) . '/' . substr($txR['apply'], 0, 4)) ?></span> — <?= $lang === 'ar' ? 'المفعول الرجعي' : 'Rétroactif' ?></a><?php endif; ?>
            <a href="?edit_set=<?= e($date) ?><?= e($tbA) ?>#loiFormSet" class="btn btn-sm btn-primary"><i class="fas fa-pen"></i> <?= $lang === 'ar' ? 'تعديل' : 'Modifier' ?></a>
            <a href="?delete_set=<?= e($date) ?><?= e($tbA) ?>" class="btn btn-sm btn-danger" data-confirm="Supprimer ? / حذف كل شطور هذه المجموعة؟"><i class="fas fa-trash"></i> <?= $lang === 'ar' ? 'حذف' : 'Supprimer' ?></a>
        </div>
    </div>
    <div class="card-body">
        <table class="table">
            <thead><tr>
                <th>Tranche / الشطر</th>
                <th>Mensuel de / شهري من</th><th>Mensuel à / شهري لغاية</th>
                <th>Annuel de / سنوي من</th><th>Annuel à / سنوي لغاية</th>
                <th>Taux / النسبة</th>
            </tr></thead>
            <tbody>
                <?php foreach ($rows as $r): ?>
                <tr>
                    <td><strong><?= e($r['bracket_name'] ?: ('الشطر '.$r['bracket_number'])) ?></strong></td>
                    <td><?= formatLBP($r['monthly_from']) ?></td>
                    <td><?= $r['monthly_to'] !== null ? formatLBP($r['monthly_to']) : '<span class="badge badge-info">illimité / غير محدود</span>' ?></td>
                    <td><?= formatLBP($r['annual_from']) ?></td>
                    <td><?= $r['annual_to'] !== null ? formatLBP($r['annual_to']) : '<span class="badge badge-info">illimité / غير محدود</span>' ?></td>
                    <td><strong><?= nfc((float)$r['rate_percent'], 2, true) ?>%</strong></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endforeach; endif; ?>

<?php endif; /* نهاية قسم الشطور */ ?>
<?php if ($tbVue !== 'tax'): /* ===== قسم التنزيل العائلي ===== */ ?>
<!-- ===== التنزيلات العائلية ===== -->
<div class="card">
    <div class="card-header"><h3>
        <span dir="ltr"><i class="fas fa-users"></i> <?= $editDed ? 'Modifier une déduction familiale' : 'Déductions familiales annuelles' ?></span>
        <div style="font-size:0.85em;font-weight:600;opacity:0.9"><?= $editDed ? 'تعديل تنزيل عائلي' : 'التنزيلات العائلية السنوية' ?></div>
    </h3></div>
    <div class="card-body">
        <div class="alert alert-info" style="margin-bottom:14px">
            <i class="fas fa-info-circle"></i>
            <?= $lang==='ar'
                ? 'التنزيل العائلي السنوي يُطرح من الأساس الخاضع قبل تطبيق الشطور، حسب الوضع العائلي وتاريخ سريان القانون.'
                : 'Déduction annuelle soustraite avant les tranches, selon la situation et la date.' ?>
        </div>
        <div id="loiFormDed"<?= ($editDed || ($_GET['new'] ?? '') === 'ded') ? '' : ' hidden' ?>>
        <form method="POST"<?= $editDed ? ' class="lockedit"' : '' ?>>
            <?= csrfField() ?>
            <input type="hidden" name="action" value="save_deduction">
            <input type="hidden" name="ded_id" value="<?= $editDed ? (int)$editDed['id'] : 0 ?>"><input type="hidden" name="vue" value="<?= e($tbVue) ?>">
            <div class="form-row cols-3">
                <div class="form-group">
                    <label class="form-label">Situation / الوضع العائلي</label>
                    <select name="social_status" class="form-select" required>
                        <?php foreach ($statuses as $s): ?>
                            <option value="<?= $s ?>" <?= ($editDed && $editDed['social_status']===$s)?'selected':'' ?>><?= e(socialStatusLabel($s,$lang)) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label">Déduction annuelle / التنزيل السنوي (ل.ل)</label>
                    <input type="number" name="annual_deduction" class="form-control" min="0" value="<?= e($editDed['annual_deduction'] ?? '') ?>" required>
                </div>
                <div class="form-group">
                    <label class="form-label">Du / من تاريخ</label>
                    <input type="date" name="effective_from" class="form-control" value="<?= e($editDed['effective_from'] ?? date('Y-m-d')) ?>" required>
                </div>
            </div>
            <button type="submit" class="btn btn-success"><i class="fas fa-floppy-disk"></i> Enregistrer / حفظ</button>
            <a href="<?= e(BASE_URL . 'pages/tax_brackets.php' . $tbQ) ?>" class="btn btn-secondary loi-annuler"><i class="fas fa-xmark"></i> Annuler / إلغاء</a>
        </form>
        </div>

        <?php foreach ($dedByDate as $date => $rows): ?>
        <h4 style="margin-top:20px">
            <span dir="ltr">Dès <?= formatDate($date) ?></span>
            <div style="font-size:0.85em;font-weight:600;opacity:0.9">سارية من <?= formatDate($date) ?></div>
            <?php $txR = taxLawRetroSets()[$date] ?? null; if ($txR): ?><a class="rh-retro btn btn-sm btn-light" href="<?= e(BASE_URL . 'pages/law_retro.php?law=tx:' . $date) ?>" style="font-weight:700">⏪ <?= $lang === 'ar' ? 'التطبيق من ' : 'Application dès ' ?><span dir="ltr"><?= e(substr($txR['apply'], 5, 2) . '/' . substr($txR['apply'], 0, 4)) ?></span> — <?= $lang === 'ar' ? 'المفعول الرجعي' : 'Rétroactif' ?></a><?php endif; ?>
        </h4>
        <table class="table">
            <thead><tr><th>Situation / الوضع العائلي</th><th>Déduction / التنزيل السنوي</th><th style="width:220px"></th></tr></thead>
            <tbody>
                <?php foreach ($rows as $r): ?>
                <tr>
                    <td><?= e(socialStatusLabel($r['social_status'],$lang)) ?></td>
                    <td><strong><?= formatLBP($r['annual_deduction']) ?></strong></td>
                    <td style="white-space:nowrap">
                        <a href="?edit_ded=<?= $r['id'] ?><?= e($tbA) ?>#loiFormDed" class="btn btn-sm btn-primary"><i class="fas fa-pen"></i> <?= $lang === 'ar' ? 'تعديل' : 'Modifier' ?></a>
                        <a href="?delete_ded=<?= $r['id'] ?><?= e($tbA) ?>" class="btn btn-sm btn-danger" data-confirm="Supprimer ? / حذف؟"><i class="fas fa-trash"></i> <?= $lang === 'ar' ? 'حذف' : 'Supprimer' ?></a>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php endforeach; ?>
    </div>
</div>
<?php endif; /* نهاية قسم التنزيل العائلي */ ?>

<script>
var ORD = ['الأول','الثاني','الثالث','الرابع','الخامس','السادس','السابع','الثامن','التاسع','العاشر','الحادي عشر','الثاني عشر'];
function renumberTiers() {
    var rows = document.querySelectorAll('#tiersBody tr');
    rows.forEach(function (tr, i) {
        var c = tr.querySelector('.tier-num');
        if (c) c.textContent = (i === rows.length - 1 && rows.length > 1) ? 'ما زاد' : ('الشطر ' + (ORD[i] || (i+1)));
    });
}
function addTier() {
    var body = document.getElementById('tiersBody');
    var tr = document.createElement('tr');
    tr.innerHTML = '<td class="tier-num"></td>'
        + '<td><input type="number" name="monthly_from[]" class="form-control" min="0" step="1" value="0"></td>'
        + '<td><input type="number" name="monthly_to[]" class="form-control" min="0" step="1" placeholder="غير محدود"></td>'
        + '<td><input type="number" name="rate[]" class="form-control" min="0" step="0.01"></td>'
        + '<td><button type="button" class="btn btn-sm btn-danger" onclick="removeTier(this)"><i class="fas fa-times"></i></button></td>';
    body.appendChild(tr);
    renumberTiers();
}
function removeTier(btn) {
    var tr = btn.closest('tr');
    if (document.querySelectorAll('#tiersBody tr').length > 1) tr.remove();
    else tr.querySelectorAll('input').forEach(function (i) { i.value = ''; });
    renumberTiers();
}
renumberTiers();
</script>

<?php if ($editSet || $editDed): /* ✏️ 14/12/2026: كبسة «تعديل» بالسطر هي الإذن ⇒ الخانات تنفتح للكتابة دغري (نفس آلية القفل form-lock، بلا كبسة ثانية) */ ?>
<script>window.addEventListener('load', function () { var b = document.querySelector('<?= $editSet ? '#loiFormSet' : '#loiFormDed' ?> .lockedit-bar .btn-warning'); if (b) b.click(); });</script>
<?php endif; ?>
<?php include __DIR__ . '/../includes/footer.php'; ?>

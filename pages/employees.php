<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/payroll_calculator.php';
require_once __DIR__ . '/../includes/translit_ar_fr.php';
require_once __DIR__ . '/../includes/hours_reduction.php'; // 🕐 تناقص ساعات التدريس (مرسوم 2601/2018) — عرض فقط
require_once __DIR__ . '/../includes/cadre_due.php'; // 🎓 صمام cadre_from_sy لمن صار ملاكاً بيده (2026-09-13)
requireLogin();

// AJAX: ترجمة اسم عربي → فرنسي للتعبئة الفورية في النموذج (GET، بلا CSRF)
if (($_GET['action'] ?? '') === 'translit') {
    header('Content-Type: application/json; charset=utf-8');
    $t = (($_GET['type'] ?? 'last') === 'first') ? 'first' : 'last';
    echo json_encode(['fr' => arNameToFr($_GET['text'] ?? '', $t)], JSON_UNESCAPED_UNICODE);
    exit;
}
requireCsrf();
ensureGenderColumn20260822(); // 🧑 خانة الجنس بملف الموظف — تركيب ذاتي + تعبئة تلقائية من الاسم (2026-08-22)
ensureFamilyAllowanceDateColumns(); // 👨‍👩‍👧 مدّة التعويض العائلي «من شهر ← إلى شهر» — تركيب ذاتي (2026-09-20)

// 👨‍👩‍👧 applyFamilyAllowanceDates صارت مشتركة بـincludes/functions.php (2026-09-24) — تستعملها أيضاً صفحة «التعويض العائلي» الجماعية family_allowances.php

/**
 * رفع ملفات الأستاذ: صورة، إخراج قيد/تذكرة، إخراج قيد عائلي.
 * تُحفظ في uploads/employees ويُخزَّن المسار. تُبقي القديم إن لم يُرفع جديد.
 */
/**
 * قسم «المستندات والصور» (الصورة + إخراج قيد فردي + إخراج قيد عائلي + الشهادة) —
 * يُعرض في التبويب الشخصي (personnel). الرفع فوري عبر AJAX لحظة الاختيار.
 */
function renderEmployeeScans($employee, $id) {
    $renderFile = function ($path, $field) {
        if (empty($path)) return '<div class="doc-saved" style="margin-top:6px;color:#999;font-size:12px"><i class="fas fa-circle-xmark"></i> لا يوجد ملف بعد</div>';
        $url = BASE_URL . e($path);
        $isImg = preg_match('/\.(jpg|jpeg|png|gif|webp)$/i', $path);
        $out = '<div class="doc-saved" style="margin-top:8px;display:flex;flex-direction:column;gap:6px">';
        $out .= '<span style="color:#15803d;font-weight:700;font-size:12px"><i class="fas fa-circle-check"></i> ملف محفوظ / Fichier enregistré</span>';
        if ($isImg) {
            $out .= '<a href="' . $url . '" target="_blank" title="Ouvrir / فتح كامل"><img src="' . $url . '" style="max-height:90px;border-radius:6px;border:1px solid #ccc;cursor:pointer"></a>';
        }
        $out .= '<div style="display:flex;gap:6px;flex-wrap:wrap">'
             . '<a href="' . $url . '" target="_blank" class="btn btn-sm btn-info"><i class="fas fa-eye"></i> فتح / Voir</a>'
             . '<button type="button" onclick="ppPrintFile(\'' . $url . '\',' . ($isImg ? 'true' : 'false') . ')" class="btn btn-sm btn-light"><i class="fas fa-print"></i> Imprimer / طباعة</button>'
             . '<button type="button" onclick="ppDeleteDoc(\'' . e($field) . '\', this)" class="btn btn-sm btn-danger"><i class="fas fa-trash"></i> حذف / Supprimer</button>'
             . '</div></div>';
        return $out;
    };
    ob_start();
    ?>
                <h4 style="color:var(--primary);margin-top:20px;">
                    <span dir="ltr">Documents & Scans</span>
                    <div style="font-size:0.85em;font-weight:600;opacity:0.9">المستندات والصور</div>
                </h4>
                <p style="color:var(--gray-500);font-size:13px;">صور أو PDF. إذا في ملف محفوظ بيظهر رابطه؛ اترك الحقل فاضي حتى ما يتغيّر.</p>
                <?php if ($id <= 0): ?>
                    <div class="alert alert-warning" style="font-size:13px"><i class="fas fa-info-circle"></i> احفظ الموظف أولاً (زر «حفظ» بالأسفل)، وبعدها بترجع وبترفع الصور والوثائق وبتنزل فوراً.</div>
                <?php else: ?>
                <p style="color:var(--gray-500);font-size:12.5px"><i class="fas fa-bolt"></i> الملف <strong>بينزل فوراً</strong> لحظة ما تختاره (ما بدّك تضغط حفظ).</p>
                <div class="form-row cols-4">
                    <div class="form-group">
                        <label class="form-label">Photo / صورة شخصية</label>
                        <input type="file" name="photo" data-doc="photo" class="form-control" accept="image/*">
                        <div class="upload-status"></div>
                        <?= $renderFile($employee['photo_path'] ?? '', 'photo') ?>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Extrait d'état civil / إخراج قيد (تذكرة)</label>
                        <input type="file" name="id_document" data-doc="id_document" class="form-control" accept="image/*,application/pdf">
                        <div class="upload-status"></div>
                        <?= $renderFile($employee['id_document_path'] ?? '', 'id_document') ?>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Extrait d'état civil familial / إخراج قيد عائلي</label>
                        <input type="file" name="family_doc" data-doc="family_doc" class="form-control" accept="image/*,application/pdf">
                        <div class="upload-status"></div>
                        <?= $renderFile($employee['family_doc_path'] ?? '', 'family_doc') ?>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Diplôme / الشهادة</label>
                        <input type="file" name="diploma_doc" data-doc="diploma_doc" class="form-control" accept="image/*,application/pdf">
                        <div class="upload-status"></div>
                        <?= $renderFile($employee['diploma_doc_path'] ?? '', 'diploma_doc') ?>
                    </div>
                </div>
                <script>
                (function(){
                    var EMP_ID = <?= (int)$id ?>, CSRF = '<?= csrfToken() ?>';
                    var UP = '<?= BASE_URL ?>pages/employees.php?action=upload_file';
                    document.querySelectorAll('input[type=file][data-doc]').forEach(function(inp){
                        inp.addEventListener('change', function(){
                            if (!inp.files.length) return;
                            var box = inp.parentNode.querySelector('.upload-status');
                            var fd = new FormData();
                            fd.append('csrf', CSRF); fd.append('employee_id', EMP_ID);
                            fd.append('field', inp.getAttribute('data-doc')); fd.append('file', inp.files[0]);
                            box.innerHTML = '<span style="color:#1e40af">⏳ جاري الرفع...</span>';
                            fetch(UP, {method:'POST', body:fd}).then(function(r){return r.json();}).then(function(d){
                                if (d.ok) {
                                    box.innerHTML = '<span style="color:#15803d;font-weight:700"><i class="fas fa-circle-check"></i> تم رفع الملف بنجاح</span> '
                                        + (d.isImg ? '<a href="'+d.url+'" target="_blank"><img src="'+d.url+'" style="max-height:55px;border:1px solid #ccc;border-radius:4px;vertical-align:middle"></a> ' : '')
                                        + '<a href="'+d.url+'" target="_blank" class="btn btn-sm btn-info"><i class="fas fa-eye"></i> فتح</a> '
                                        + '<button type="button" onclick="ppPrintFile(\''+d.url+'\','+(d.isImg?'true':'false')+')" class="btn btn-sm btn-light"><i class="fas fa-print"></i> طباعة</button> '
                                        + '<button type="button" onclick="ppDeleteDoc(\''+inp.getAttribute('data-doc')+'\', this)" class="btn btn-sm btn-danger"><i class="fas fa-trash"></i> حذف</button>';
                                } else {
                                    box.innerHTML = '<span style="color:#b91c1c"><i class="fas fa-triangle-exclamation"></i> '+(d.msg||'فشل الرفع')+'</span>';
                                }
                            }).catch(function(){ box.innerHTML = '<span style="color:#b91c1c">⚠ خطأ بالاتصال</span>'; });
                        });
                    });
                })();
                // حذف مستند (عام، يُستدعى من أزرار «حذف») — يمسح الملف من السيرفر ويفرّغ الحقل فوراً
                window.ppDeleteDoc = function(field, btn){
                    if(!confirm('متأكّد بدّك تحذف هالمستند نهائياً؟ / Supprimer définitivement ce document ?')) return;
                    var old = btn.innerHTML; btn.disabled = true; btn.innerHTML = '⏳';
                    var fd = new FormData();
                    fd.append('csrf','<?= csrfToken() ?>'); fd.append('employee_id','<?= (int)$id ?>'); fd.append('field', field);
                    fetch('<?= BASE_URL ?>pages/employees.php?action=delete_file', {method:'POST', body:fd})
                        .then(function(r){return r.json();}).then(function(d){
                            if(d.ok){
                                var grp = btn.closest('.form-group');
                                if(grp){
                                    var st = grp.querySelector('.upload-status'); if(st) st.innerHTML = '';
                                    var saved = grp.querySelector('.doc-saved');
                                    if(saved) saved.outerHTML = '<div class="doc-saved" style="margin-top:6px;color:#999;font-size:12px"><i class="fas fa-circle-xmark"></i> لا يوجد ملف بعد</div>';
                                    var fi = grp.querySelector('input[type=file]'); if(fi) fi.value = '';
                                } else { btn.parentNode.innerHTML = '<span style="color:#999">تم الحذف</span>'; }
                            } else { alert(d.msg || 'فشل الحذف'); btn.disabled = false; btn.innerHTML = old; }
                        }).catch(function(){ alert('خطأ بالاتصال'); btn.disabled = false; btn.innerHTML = old; });
                };
                </script>
                <?php endif; ?>
    <?php
    return ob_get_clean();
}

function handleEmployeeUploads($db, $id) {
    $map = ['photo' => 'photo_path', 'id_document' => 'id_document_path', 'family_doc' => 'family_doc_path', 'diploma_doc' => 'diploma_doc_path'];
    $allowed = ['jpg','jpeg','png','gif','webp','pdf'];
    $dir = __DIR__ . '/../uploads/employees';
    if (!is_dir($dir)) @mkdir($dir, 0777, true);
    $count = 0; $errors = 0;
    foreach ($map as $field => $col) {
        if (empty($_FILES[$field]) || ($_FILES[$field]['error'] ?? 4) === 4) continue; // 4 = لم يُرفع شيء
        $f = $_FILES[$field];
        if (($f['error'] ?? 0) !== 0 || $f['size'] <= 0) { $errors++; continue; } // خطأ بالرفع (مثلاً أكبر من حد السيرفر)
        $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, $allowed, true)) { $errors++; continue; }
        $name = 'emp' . (int)$id . '_' . $field . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
        if (@move_uploaded_file($f['tmp_name'], $dir . '/' . $name)) {
            $db->prepare("UPDATE employees SET $col = ? WHERE id = ?")->execute(['uploads/employees/' . $name, $id]);
            $count++;
        } else { $errors++; }
    }
    // رسالة تأكيد واضحة
    $prev = $_SESSION['flash']['msg'] ?? '';
    if ($count > 0) {
        $_SESSION['flash'] = ['type' => 'success', 'msg' => trim($prev) . " — ✓ تم رفع $count ملف بنجاح"];
    } elseif ($errors > 0) {
        $_SESSION['flash'] = ['type' => 'danger', 'msg' => "⚠ فشل رفع الملف (تأكّد من النوع: صورة أو PDF). " . trim($prev)];
    }
}

$currentPage = 'employees';
$action = $_GET['action'] ?? 'list';
$id = (int)($_GET['id'] ?? 0);

$db = getDB();
hoursReductionEnsureColumns($db); // 🕐 عمود «ساعات التناقص» يتركّب ذاتياً قبل أي حفظ
ensureLeftDateAllColumn();         // 🚪 عمود «ترك من الكل» يتركّب ذاتياً قبل أي حفظ (2026-09-18)
ensureSalaryLaborLawColumn();      // ⚖️ عمود «راتب الموظف حسب قانون العمل» يتركّب ذاتياً قبل أي حفظ (2026-09-18)
$message = '';
$messageType = 'success';

// تركيب ذاتي لعمود وظيفة الموظف الإداري (job_title) إن كان ناقصاً — يُغني عن أي خطوة يدوية أونلاين (migration 018).
try {
    if (!msaHasCol($db, 'employees', 'job_title')) {
        $db->exec("ALTER TABLE employees ADD COLUMN job_title VARCHAR(80) NULL");
    }
} catch (Exception $e) { /* صلاحيات → الإزالة عند الحفظ تمنع الكسر */ }

// رفع ملف فوري (AJAX) — لحظة اختيار الملف بلا ما يحفظ كل النموذج
if ($action === 'upload_file' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json; charset=utf-8');
    $eid = (int)($_POST['employee_id'] ?? 0);
    $field = $_POST['field'] ?? '';
    $cols = ['photo'=>'photo_path','id_document'=>'id_document_path','family_doc'=>'family_doc_path','diploma_doc'=>'diploma_doc_path'];
    if (!$eid || !isset($cols[$field])) { echo json_encode(['ok'=>false,'msg'=>'طلب غير صحيح']); exit; }
    $chk = $db->prepare("SELECT id FROM employees WHERE id = ? AND is_deleted = 0" . schoolScopeSql());
    $chk->execute([$eid]);
    if (!$chk->fetchColumn()) { echo json_encode(['ok'=>false,'msg'=>'الموظف غير موجود بهذه المدرسة']); exit; }
    if (empty($_FILES['file']) || ($_FILES['file']['error'] ?? 4) !== 0 || $_FILES['file']['size'] <= 0) {
        echo json_encode(['ok'=>false,'msg'=>'لم يصل الملف (قد يكون كبيراً جداً)']); exit;
    }
    $f = $_FILES['file']; $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, ['jpg','jpeg','png','gif','webp','pdf'], true)) { echo json_encode(['ok'=>false,'msg'=>'النوع غير مسموح (صورة أو PDF)']); exit; }
    $dir = __DIR__ . '/../uploads/employees'; if (!is_dir($dir)) @mkdir($dir, 0777, true);
    $name = 'emp' . $eid . '_' . $field . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
    if (@move_uploaded_file($f['tmp_name'], $dir . '/' . $name)) {
        $path = 'uploads/employees/' . $name;
        $db->prepare("UPDATE employees SET {$cols[$field]} = ? WHERE id = ?")->execute([$path, $eid]);
        echo json_encode(['ok'=>true,'url'=>BASE_URL.$path,'isImg'=>(bool)preg_match('/\.(jpg|jpeg|png|gif|webp)$/i',$path),'msg'=>'تم الرفع']);
    } else { echo json_encode(['ok'=>false,'msg'=>'فشل حفظ الملف']); }
    exit;
}

// حذف مستند (AJAX) — يفرّغ عمود المسار ويحذف الملف الفعلي من القرص
if ($action === 'delete_file' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json; charset=utf-8');
    $eid = (int)($_POST['employee_id'] ?? 0);
    $field = $_POST['field'] ?? '';
    $cols = ['photo'=>'photo_path','id_document'=>'id_document_path','family_doc'=>'family_doc_path','diploma_doc'=>'diploma_doc_path'];
    if (!hash_equals(csrfToken(), (string)($_POST['csrf'] ?? ''))) { echo json_encode(['ok'=>false,'msg'=>'جلسة غير صالحة، أعد تحميل الصفحة']); exit; }
    if (!$eid || !isset($cols[$field])) { echo json_encode(['ok'=>false,'msg'=>'طلب غير صحيح']); exit; }
    $col = $cols[$field];
    // القراءة مقيّدة بالمدرسة الحالية (يمنع حذف مستند موظف من مدرسة أخرى)
    $chk = $db->prepare("SELECT `$col` FROM employees WHERE id = ? AND is_deleted = 0" . schoolScopeSql());
    $chk->execute([$eid]);
    $cur = $chk->fetch(PDO::FETCH_COLUMN);
    if ($cur === false) { echo json_encode(['ok'=>false,'msg'=>'الموظف غير موجود بهذه المدرسة']); exit; }
    // احذف الملف الفعلي فقط إن كان ملفاً خاصاً بالموظف (uploads/employees/) — ملفات الطلبات
    // (uploads/submissions/) قد يشير إليها سجلّ الطلب، فنكتفي بتفريغ العمود دون مسّ الملف.
    if (!empty($cur) && strpos($cur, 'uploads/employees/') === 0 && strpos($cur, '..') === false) {
        $abs = __DIR__ . '/../' . $cur;
        if (is_file($abs)) @unlink($abs);
    }
    $db->prepare("UPDATE employees SET `$col` = NULL WHERE id = ?")->execute([$eid]);
    logAudit('delete_doc', 'employees', $eid, ['field' => $col, 'path' => $cur], null);
    echo json_encode(['ok'=>true,'msg'=>'تم الحذف']);
    exit;
}

// الإضافة/التعديل/الحذف تتطلّب مدرسة محددة (ليس وضع "كل المدارس").
// 🔵 تعديل/حذف موظف معيّن من وضع «كل المدارس»: نبدّل الجلسة لمدرسته تلقائياً ونكمل
// (بدل تحويل المستخدم للائحة المدارس ليختار بنفسه).
if (in_array($action, ['edit', 'delete', 'copy_year', 'apply_paid', 'dismiss_paid'], true)) {
    autoSwitchToEmployeeSchool((int)($_GET['id'] ?? $_POST['id'] ?? 0));
}
if (in_array($action, ['new', 'edit', 'delete', 'copy_year', 'apply_paid', 'dismiss_paid'])) {
    requireSchoolSelected();
}

// ===== محرّر المكافآت والمساعدات والنقل (inline) — سطر لكل مرحلة، بالليرة أو الدولار أو نسبة٪ =====
// (2026-09-11 «الصفحة مش واضحة كيفية استعمالها») قسم مستقل لكل نوع بتبويب «المكافآت»: النوع ثابت
// بالقسم (حقل مخفي بالسطر) بدل منتقي نوع بكل سطر؛ الأشهر بترتيب السنة الدراسية (تشرين ← أيلول).
function renderBonusRow($r = null, $type = 'aide_complementaire') {
    $t = $r['bonus_type'] ?? $type;
    if (!in_array($t, ['prime_fixe', 'aide_complementaire', 'transport_complement'], true)) $t = $type;
    $cur = $r['currency'] ?? 'LBP';
    $vt = $r['value_type'] ?? 'amount';
    $val = $r ? rtrim(rtrim(number_format((float)$r['amount'], 2, '.', ''), '0'), '.') : '';
    $from = $r ? (int)$r['start_month'] : 0;
    $to = $r ? (int)$r['end_month'] : 0;
    $order = [10, 11, 12, 1, 2, 3, 4, 5, 6, 7, 8, 9];
    $mSel = function ($name, $sel) use ($order) {
        $h = '<select name="bonus_rows[' . $name . '][]" class="form-select"><option value="">Toute l\'année / كل السنة</option>';
        foreach ($order as $mm) $h .= '<option value="' . $mm . '"' . ($sel === $mm ? ' selected' : '') . '>' . monthName($mm) . '</option>';
        return $h . '</select>';
    };
    ob_start(); ?>
    <tr class="bnRow">
        <td><input type="hidden" name="bonus_rows[type][]" value="<?= $t ?>"><input type="number" step="0.01" min="0" name="bonus_rows[value][]" value="<?= $val ?>" class="form-control bnVal" style="min-width:110px" placeholder="0"></td>
        <td><select name="bonus_rows[currency][]" class="form-select bnCur"><option value="LBP" <?= $cur === 'LBP' ? 'selected' : '' ?>>ل.ل</option><option value="USD" <?= $cur === 'USD' ? 'selected' : '' ?>>$</option></select></td>
        <td><?php if ($t === 'transport_complement'): ?><input type="hidden" name="bonus_rows[vtype][]" value="amount"><span style="color:var(--gray-500)">مبلغ (النقل لا يكون نسبة)</span><?php else: ?><select name="bonus_rows[vtype][]" class="form-select bnVt"><option value="amount" <?= $vt === 'amount' ? 'selected' : '' ?>>Montant / مبلغ</option><option value="percent" <?= $vt === 'percent' ? 'selected' : '' ?>>% de la base / نسبة من الأساس</option></select><?php endif; ?></td>
        <td><?= $mSel('from', $from) ?></td>
        <td><?= $mSel('to', $to) ?></td>
        <td class="bnPrev" style="white-space:nowrap;color:var(--primary);font-weight:600">—</td>
        <td><button type="button" class="btn btn-sm btn-danger" title="حذف السطر / Supprimer" onclick="this.closest('tr').remove()">✕</button></td>
    </tr>
    <?php return ob_get_clean();
}

/**
 * 🔔 (2026-10-11 مارسيلا داود) بعد حفظ الملف: الأشهر المدفوعة لسنة **سابقة** التي حماها المحرّك (لم يُعد حسابها) تُسجَّل بالجلسة
 * فيُظهر الملف تنبيهاً أصفر دائماً مع كبسة «طبّق على الأشهر المدفوعة» (تأكيد ثم تطبيق صريح) — لا اختلاف صامت بين الملف والكشوف.
 */
function msaNotePaidSkipped(int $employeeId): void {
    $sk = $GLOBALS['msa_recalc_skipped'][$employeeId] ?? [];
    if (!$sk) return;
    if (($GLOBALS['msa_paid_decision'] ?? '') === 'no') { // قرّر صراحةً إبقاء الأشهر المدفوعة على القديم
        $_SESSION['flash_info'] = 'حُفظ الملف. الأشهر المدفوعة لسنة ' . implode('، ', array_keys($sk)) . ' بقيت على أرقامها القديمة بقرارك.';
        return;
    }
    foreach ($sk as $sy => $months) {
        if (!$months) continue;
        $_SESSION['msa_paid_pending'][$employeeId][(string)$sy] = array_values(array_unique($months));
    }
    $sys = implode('، ', array_keys($sk));
    $_SESSION['flash_info'] = '⚠️ تنبيه: الأشهر المدفوعة لسنة ' . $sys . ' ما تغيّرت بتعديلك (محمية). شوف التنبيه الأصفر بأعلى الملف لتطبيق التعديل عليها.';
}
function saveEmployeeBonuses($db, $employeeId) {
    if (empty($_POST['bonus_editor'])) return; // المحرّر المباشر لم يكن ظاهراً
    $sy = writeSchoolYear(); // المكافآت مربوطة بالسنة المختارة («كل السنين» → السنة الحالية، لا 'all')
    // 🔒 قفل السنة (2026-09-12): بنود سنة مقفولة لمدرسة الموظف لا تُمَسّ
    $lkSid = (int)$db->query("SELECT school_id FROM employees WHERE id = " . (int)$employeeId)->fetchColumn();
    if (isSchoolYearLocked($lkSid, $sy)) { $_SESSION['flash_error'] = yearLockedMsg($lkSid, $sy) . ' (بنود المكافآت لم تُحفَظ)'; return; }
    $db->prepare("UPDATE employee_bonuses SET is_active = 0 WHERE employee_id = ? AND school_year = ?")->execute([$employeeId, $sy]);
    // تنظيف: لا نُبقي إلا آخر 10 أسطر مطفأة للسنة (تكفي لتصفير الأشهر المخزّنة ولا تتكدّس)
    $db->prepare("DELETE FROM employee_bonuses WHERE employee_id = ? AND school_year = ? AND is_active = 0 AND id NOT IN (
        SELECT id FROM (SELECT id FROM employee_bonuses WHERE employee_id = ? AND school_year = ? AND is_active = 0 ORDER BY id DESC LIMIT 10) t)")->execute([$employeeId, $sy, $employeeId, $sy]);
    $rows = $_POST['bonus_rows'] ?? [];
    $types = $rows['type'] ?? [];
    $allowed = ['prime_fixe', 'aide_complementaire', 'transport_complement'];
    $counters = [];
    $n = is_array($types) ? count($types) : 0;
    for ($i = 0; $i < $n; $i++) {
        $bt = $types[$i] ?? '';
        if (!in_array($bt, $allowed, true)) continue;
        $val = (float)str_replace(',', '', $rows['value'][$i] ?? '');
        if ($val <= 0) continue;
        $vt = (($rows['vtype'][$i] ?? 'amount') === 'percent') ? 'percent' : 'amount';
        if ($bt === 'transport_complement') $vt = 'amount'; // 🚌 النقل مبلغ دائماً
        // (2026-08-29) نسبة ٪ + مبلغ ثابت معاً لنفس الشخص مسموحان بقراره («قدّام كل أستاذ خيار لكل شي») — المحرّك يجمعهما.
        $cur = (($rows['currency'][$i] ?? 'USD') === 'LBP') ? 'LBP' : 'USD';
        // 🛡️ حارس خطأ العملة: مبلغ ضخم بالدولار = مبلغ ليرة كُتب والعملة بقيت دولاراً
        $cur = sanitizeAmountCurrency($val, $cur, $curWarn);
        if ($curWarn) $_SESSION['flash_info'] = $curWarn;
        $from = (isset($rows['from'][$i]) && $rows['from'][$i] !== '') ? (int)$rows['from'][$i] : null;
        $to = (isset($rows['to'][$i]) && $rows['to'][$i] !== '') ? (int)$rows['to'][$i] : null;
        $counters[$bt] = ($counters[$bt] ?? 0) + 1;
        $db->prepare("INSERT INTO employee_bonuses (employee_id, bonus_type, period_number, school_year, amount, value_type, currency, start_month, end_month) VALUES (?,?,?,?,?,?,?,?,?)")
           ->execute([$employeeId, $bt, $counters[$bt], $sy, $val, $vt, $cur, $from, $to]);
    }

    // النقل اليومي المؤرّخ بالفترات (من شهر إلى شهر) → employee_bonuses نوع transport_daily.
    // كل سطر: قيمة يومية + عملة + من شهر→إلى شهر (الشهري = اليومي × أيام الحضور × الأسابيع، يحسبه المحرّك).
    $tlines = is_array($_POST['tlines'] ?? null) ? $_POST['tlines'] : [];
    $tpn = 0;
    foreach ($tlines as $ln) {
        $val = (float)str_replace(',', '', $ln['value'] ?? '');
        if ($val <= 0) continue;
        $cur = (($ln['currency'] ?? 'LBP') === 'USD') ? 'USD' : 'LBP';
        $from = (isset($ln['from']) && $ln['from'] !== '') ? max(1, min(12, (int)$ln['from'])) : null;
        $to   = (isset($ln['to'])   && $ln['to']   !== '') ? max(1, min(12, (int)$ln['to']))   : null;
        $tpn++;
        $db->prepare("INSERT INTO employee_bonuses (employee_id, bonus_type, period_number, school_year, amount, value_type, currency, start_month, end_month, is_active) VALUES (?, 'transport_daily', ?, ?, ?, 'amount', ?, ?, ?, 1)")
           ->execute([$employeeId, $tpn, $sy, $val, $cur, $from, $to]);
    }
    // عند استعمال الفترات: صفّر العمود الثابت لتفادي ازدواج حساب النقل
    if ($tpn > 0) {
        $db->prepare("UPDATE employees SET transport_daily_amount = 0 WHERE id = ?")->execute([$employeeId]);
    }
    // 🚌🛡️ (2026-11-14 النقل المضاعف) النقل واحد: يومي × أيام الحضور (القانون) — إن كُتب معه نقل ثابت بالشهر لنفس السنة يُطفأ الثابت ويُنبَّه
    if (transportFamilyEnforce($db, (int)$employeeId, (string)$sy, 'transport_daily'))
        $_SESSION['flash_info'] = trim(($_SESSION['flash_info'] ?? '') . ' 🚌 النقل يُحسب مرّة واحدة: اليومي × أيام الحضور — سطر «النقل الثابت بالشهر» لم يُحتسَب معه (لا يُجمعان). / Transport : une seule fois (journalier × jours).');
}

// =====================================================
// Handle Save
// =====================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($action, ['new', 'edit'])) {
    // 🔒❓ (2026-10-11 قراره «إذا عم غيّر بشي محل وكان محمي لازم يلقي: هيدا محمي بدّك تغيّر نعم أم لا، وساعتها أنا بقرّر وبحفظ»):
    //    الصفحة تسأل قبل الحفظ (مودال بالجافاسكربت) حين تكون السنة المعروضة سابقة وفيها أشهر مدفوعة. «نعم» = تطبيق التعديل على
    //    الأشهر المدفوعة أيضاً (فعل صريح موقَّع بالتدقيق) · «لا» = الملف يُحفَظ والأشهر المدفوعة تبقى كما هي بقراره (بلا تنبيه ملحّ).
    $paidDecision = in_array($_POST['paid_decision'] ?? '', ['yes', 'no'], true) ? $_POST['paid_decision'] : '';
    if ($paidDecision === 'yes') {
        $GLOBALS['msa_recalc_paid_ok'] = true;
        try { logAudit('recalc_paid_decision_yes', 'employees', (int)($_GET['id'] ?? $_POST['id'] ?? 0), null, ['sy' => (string)writeSchoolYear(), 'by' => $_SESSION['username'] ?? '']); } catch (Throwable $ex) {}
    }
    $GLOBALS['msa_paid_decision'] = $paidDecision;
    // 🛡️ صمام أمان ضد مسح البيانات (حادثة أندره مراد 2026-08-01): إذا وصل الحفظ
    // **بلا اسم** لموظف له اسم محفوظ، فهذا حفظ ناقص (فورم مقفول أُرسل والحقول
    // المعطَّلة لا تُرسَل) — نرفضه كلياً بدل أن يمسح ملف الموظف.
    if ($action === 'edit' && $id > 0
        && trim($_POST['first_name_ar'] ?? '') === '' && trim($_POST['first_name_fr'] ?? '') === '') {
        $exNm = $db->prepare("SELECT first_name_ar, first_name_fr FROM employees WHERE id = ?");
        $exNm->execute([$id]);
        $exN = $exNm->fetch();
        if ($exN && (trim($exN['first_name_ar']) !== '' || trim($exN['first_name_fr']) !== '')) {
            $_SESSION['flash_error'] = '⚠️ لم يُحفَظ شيء: وصل طلب الحفظ فارغاً (يبدو أن الصفحة كانت مقفولة). اضغط «تعديل» أولاً ثم عدّل واحفظ. / Rien n\'a été enregistré — formulaire verrouillé.';
            header('Location: ' . BASE_URL . 'pages/employees.php?action=edit&id=' . $id);
            exit;
        }
    }
    // 🧑‍🏫 نوع الوظيفة على مستويين (2026-09-18 «أستاذ أو موظف؛ الأستاذ ملاك أو متعاقد؛ الموظف بنوع وظيفته»):
    // الشاشة ترسل emp_kind (+ teacher_kind) وتزامن employee_type المخفي — الخادم يشتقّه بنفسه أيضاً (لا اعتماد على JS)
    $empType = (string)($_POST['employee_type'] ?? 'enseignant_titulaire');
    $kindP = (string)($_POST['emp_kind'] ?? '');
    if ($kindP === 'employe') $empType = 'employe';
    elseif ($kindP === 'enseignant') { $tkP = (string)($_POST['teacher_kind'] ?? ''); if (in_array($tkP, ['enseignant_titulaire', 'enseignant_contractuel'], true)) $empType = $tkP; }
    if (!in_array($empType, ['enseignant_titulaire', 'enseignant_contractuel', 'employe'], true)) $empType = 'enseignant_titulaire';
    // ⚖️ طريقة الراتب: الملاك على السلسلة دائماً (القانون) · المتعاقد يحدّده المستخدم (ليرة/دولار) ·
    //    الموظف الإداري: «قانون العمل» (الحد الأدنى الساري تلقائياً، salary_labor_law=1) أو مبلغ يحدّده المستخدم
    $modeP = (string)($_POST['salary_input_mode'] ?? 'percent_of_lbp');
    $payFromP = (int)($_POST['pay_from_month'] ?? 10); if ($payFromP < 1 || $payFromP > 12) $payFromP = 10;
    $payToP   = (int)($_POST['pay_to_month'] ?? 9);    if ($payToP < 1 || $payToP > 12) $payToP = 9;
    if (schoolYearMonthIndex($payToP) < schoolYearMonthIndex($payFromP)) $payToP = $payFromP; // «إلى» قبل «من» = شهر واحد
    $laborLawP = ($empType === 'employe' && $modeP === 'labor_law') ? 1 : 0;
    if ($modeP === 'labor_law') $modeP = 'direct_lbp';
    if ($empType === 'enseignant_titulaire') $modeP = 'percent_of_lbp';
    if (!in_array($modeP, ['percent_of_lbp', 'direct_lbp', 'direct_usd'], true)) $modeP = 'percent_of_lbp';
    $data = [
        'employee_type' => $empType,
        'first_name_ar' => trim($_POST['first_name_ar'] ?? ''),
        'first_name_fr' => trim($_POST['first_name_fr'] ?? ''),
        'father_name_ar' => trim($_POST['father_name_ar'] ?? ''),
        'father_name_fr' => trim($_POST['father_name_fr'] ?? ''),
        'last_name_ar' => trim($_POST['last_name_ar'] ?? ''),
        'last_name_fr' => trim($_POST['last_name_fr'] ?? ''),
        'mother_first_name' => trim($_POST['mother_first_name'] ?? ''),
        'mother_last_name' => trim($_POST['mother_last_name'] ?? ''),
        // 👩 (2026-11-05) اسم الأم بالفرنسي + تاريخ ولادتها (الأعمدة تتركّب ذاتياً: ensureMotherColumns20261105)
        'mother_first_name_fr' => trim($_POST['mother_first_name_fr'] ?? ''),
        'mother_last_name_fr' => trim($_POST['mother_last_name_fr'] ?? ''),
        'mother_birth_date' => (preg_match('/^\d{4}-\d{2}-\d{2}$/', $_POST['mother_birth_date'] ?? '') ? $_POST['mother_birth_date'] : null),
        // 🌍 (2026-11-16) المفتاح المعروف، أو «غيرها» + ما كتبه بيده (الفارغ = other)
        'nationality' => (($_POST['nationality'] ?? 'lebanese') === 'other') ? (trim((string)($_POST['nationality_custom'] ?? '')) !== '' ? natStore($_POST['nationality_custom']) : 'other') : natStore($_POST['nationality'] ?? 'lebanese'),
        'gender' => in_array($_POST['gender'] ?? '', genderValues(), true) ? $_POST['gender'] : null,
        'birth_date' => $_POST['birth_date'] ?: null,
        'birth_place' => trim($_POST['birth_place'] ?? ''),
        'civil_registry_number' => trim($_POST['civil_registry_number'] ?? ''),
        'civil_registry_place' => trim($_POST['civil_registry_place'] ?? ''),
        // 👨‍👩‍👧 الوضع العائلي بخانات واضحة (2026-09-10): النوع (أعزب/متزوج/أرمل) + عدد الأولاد ⇒ مفتاح القانون
        'social_status' => composeSocialStatus($_POST['marital_kind'] ?? ($_POST['social_status'] ?? 'celibataire'), (int)($_POST['number_of_children'] ?? 0)),
        'spouse_work_start_date' => (preg_match('/^\d{4}-\d{2}-\d{2}$/', $_POST['spouse_work_start_date'] ?? '') ? $_POST['spouse_work_start_date'] : null),
        'spouse_works' => ((string)($_POST['spouse_works'] ?? '0') === '1') ? 1 : 0,
        'number_of_children' => max(0, (int)($_POST['number_of_children'] ?? 0)),
        'gouvernorat' => trim($_POST['gouvernorat'] ?? ''),
        'district' => trim($_POST['district'] ?? ''),
        'ville' => trim($_POST['ville'] ?? ''),
        'quartier' => trim($_POST['quartier'] ?? ''),
        'rue' => trim($_POST['rue'] ?? ''),
        'immeuble' => trim($_POST['immeuble'] ?? ''),
        'etage' => trim($_POST['etage'] ?? ''),
        'phone1' => normalizeLbPhone($_POST['phone1'] ?? ''), // «كل الارقام اكتبو بالفرنسي» + 📞 (2026-11-05) الشكل الموحَّد 03-888849
        'phone2' => normalizeLbPhone($_POST['phone2'] ?? ''),
        'email' => trim($_POST['email'] ?? ''),
        'diploma' => trim($_POST['diploma'] ?? ''),
        'specialization' => trim($_POST['specialization'] ?? ''),
        // 🪪 (2026-11-18) خانات التعليم (الموادّ/المرحلة/الصفوف) للأستاذ فقط — تُفرَّغ للموظف غير المعلّم (كما تُفرَّغ الوظيفة للأستاذ)
        'subjects_taught' => ($empType === 'employe') ? '' : trim($_POST['subjects_taught'] ?? ''),
        'niveau_scolaire' => ($empType === 'employe') ? '' : (is_array($_POST['niveau_scolaire'] ?? null) ? implode(',', $_POST['niveau_scolaire']) : ''),
        'classes_taught' => ($empType === 'employe') ? '' : (is_array($_POST['classes_taught'] ?? null) ? implode(',', array_map('intval', $_POST['classes_taught'])) : ''),
        // وظيفة الموظف الإداري: قيمة القائمة، أو النص الحر عند اختيار «أخرى». تُحفظ فقط للموظف الإداري، وتُفرَّغ للأستاذ.
        'job_title' => ($empType === 'employe')
            ? (($_POST['job_title'] ?? '') === '__other__' ? trim($_POST['job_title_other'] ?? '') : trim($_POST['job_title'] ?? ''))
            : null,
        'hire_date' => $_POST['hire_date'] ?: null,
        'display_hire_date' => ($_POST['display_hire_date'] ?? '') ?: null, // 🗓️👁️ صوري للعرض فقط (2026-09-26)
        // دخول الملاك = دخول المدرسة + سنتين تلقائياً إن تُرك فاضياً (القاعدة)؛ يمكن إدخاله يدوياً للتجاوز.
        //   🪪 (2026-11-18) الموظف غير المعلّم لا ملاك له: لا يُحسب له تاريخ آلياً (المكتوب بيده فقط يُحفظ).
        'titularization_date' => (($_POST['titularization_date'] ?? '') ?: (($empType !== 'employe' && !empty($_POST['hire_date'])) ? date('Y-m-d', strtotime($_POST['hire_date'] . ' +2 years')) : null)),
        'tenure_confirmation_date' => ($_POST['tenure_confirmation_date'] ?? '') ?: null,
        'starting_grade' => (float)($_POST['starting_grade'] ?? 1),
        'current_grade' => (float)($_POST['current_grade'] ?? 1),
        'days_per_week' => (int)($_POST['days_per_week'] ?? 5),
        'hours_per_week' => (float)($_POST['hours_per_week'] ?? 18),
        'hours_reduction' => ($empType === 'enseignant_titulaire') ? max(0, (float)($_POST['hours_reduction'] ?? 0)) : 0, // 🕐 ساعات التناقص (للملاك فقط)
        'status' => $_POST['status'] ?? 'actif',
        // «كل الارقام اكتبو بالفرنسي»: الأرقام الرسمية تُطبَّع عند الحفظ (عربي→فرنسي + مسح الكلام المحشور)
        'nssf_number' => officialNumberFr($_POST['nssf_number'] ?? ''),
        'finance_ministry_number' => officialNumberFr($_POST['finance_ministry_number'] ?? ''),
        'caisse_number' => officialNumberFr($_POST['caisse_number'] ?? ''),
        'left_date_all' => ($_POST['left_date_all'] ?? '') ?: null, // 🚪 ترك من الكل (نهائي) — 2026-09-18
        'left_date_cnss' => ($_POST['left_date_cnss'] ?? '') ?: null,
        'left_date_finance' => ($_POST['left_date_finance'] ?? '') ?: null,
        'left_date_eoc' => ($_POST['left_date_eoc'] ?? '') ?: null,
        'salary_input_mode' => $modeP,
        'salary_labor_law' => $laborLawP, // ⚖️ موظف على قانون العمل (2026-09-18)
        'base_salary_usd' => (float)str_replace(',', '', $_POST['base_salary_usd'] ?? 0),
        'usd_base_from_sy' => (preg_match('/^\d{4}-\d{4}$/', (string)($_POST['usd_base_from_sy'] ?? '')) ? (string)$_POST['usd_base_from_sy'] : null), // 💵📅 أساس الدولار يسري من سنة (2026-09-21)
        'base_salary_lbp_percent' => (float)($_POST['base_salary_lbp_percent'] ?? 0),
        'contract_salary_lbp' => (int)str_replace(',', '', $_POST['contract_salary_lbp'] ?? 0),
        // 📆 (2026-09-28 «لازم أنا حدّد الفترة اللي بدّي ياها»): من شهر ← إلى شهر بترتيب السنة الدراسية؛ العدد يُشتقّ منهما
        'pay_from_month' => $payFromP,
        'pay_to_month'   => $payToP,
        'payment_months_per_year' => count(paidMonthsFor(['pay_from_month' => $payFromP, 'pay_to_month' => $payToP], 2000, 2001)),
        'has_13th_month' => isset($_POST['has_13th_month']) ? 1 : 0,
        'm13_include_extra' => isset($_POST['m13_include_extra']) ? 1 : 0,
        'm13_include_aide' => isset($_POST['m13_include_aide']) ? 1 : 0,
        // 🧾 (2026-10-12) نصف الراتب لصندوق التعويضات بت1 من سنة يحدّدها — اختياري: الخانة مطفأة أو السنة فارغة ⇒ NULL
        'eoc_half_salary_year' => (isset($_POST['eoc_half_salary_on']) && preg_match('/^\d{4}$/', (string)($_POST['eoc_half_salary_year'] ?? ''))) ? (int)$_POST['eoc_half_salary_year'] : null,
        // 🏛️💼 (2026-11-08) بيانات الأستاذ عند صندوق التعويضات بصيغة منصّته (فارغ = يُستنتَج)
        'eoc_certificate_id' => (int)($_POST['eoc_certificate_id'] ?? 0) ?: null,
        'eoc_category_id' => (int)($_POST['eoc_category_id'] ?? 0) ?: null,
        'eoc_phase_id' => (int)($_POST['eoc_phase_id'] ?? 0) ?: null,
        'eoc_trainee' => isset($_POST['eoc_trainee']) ? 1 : 0,
        'eoc_contribution' => isset($_POST['eoc_contribution']) ? 1 : 0,
        // 🏛️½ (2026-11-16) نصف الأجر الإضافي بأوّل شهر الملاك: '' يتبع المدرسة · 1 مضوّى له · 0 مطفأ له وحده (النموذج بلا الخانة ⇒ يبقى ما كان، يُحسم أدناه)
        'eoc_half_extra' => (isset($_POST['eoc_half_extra']) && in_array((string)$_POST['eoc_half_extra'], ['0', '1'], true)) ? (int)$_POST['eoc_half_extra'] : null,
        'tax_subject' => isset($_POST['tax_subject']) ? 1 : 0,
        'apply_family_deduction' => isset($_POST['apply_family_deduction']) ? 1 : 0,
        // قائمتا نعم/كلا بالحالة العائلية (2026-09-10 جورج العموري «ما حسبلهن التنزيل») — القيمة لا isset
        'grant_spouse_addition' => ((string)($_POST['grant_spouse_addition'] ?? '0') === '1') ? 1 : 0,
        'grant_children_addition' => ((string)($_POST['grant_children_addition'] ?? '0') === '1') ? 1 : 0,
        'tax_includes_echelon' => isset($_POST['tax_includes_echelon']) ? 1 : 0,
        'tax_includes_extra' => isset($_POST['tax_includes_extra']) ? 1 : 0,
        'tax_includes_prime_aide' => isset($_POST['tax_includes_prime_aide']) ? 1 : 0,
        'cnss_subject' => isset($_POST['cnss_subject']) ? 1 : 0,
        'cnss_includes_echelon' => isset($_POST['cnss_includes_echelon']) ? 1 : 0,
        'cnss_includes_extra' => isset($_POST['cnss_includes_extra']) ? 1 : 0,
        'cnss_includes_prime_aide' => isset($_POST['cnss_includes_prime_aide']) ? 1 : 0,
        'cnss_br_maladie' => null, 'cnss_br_family' => null, 'cnss_br_eos' => null, // 🌍⚖️ تُحسم أدناه بعد اكتمال $data (القانون يحتاج الجنسيّة والفئة)
        'eoc_subject' => isset($_POST['eoc_subject']) ? 1 : 0,
        'eoc_includes_echelon' => isset($_POST['eoc_includes_echelon']) ? 1 : 0,
        'eoc_includes_extra' => isset($_POST['eoc_includes_extra']) ? 1 : 0,
        'eoc_includes_prime_aide' => isset($_POST['eoc_includes_prime_aide']) ? 1 : 0,
        'family_allowance_spouse_lbp' => (int)str_replace(',', '', $_POST['family_allowance_spouse_lbp'] ?? 0),
        // 🧒× (10/12/2026) مبلغ الولد الواحد × عدد الأولاد = تعويض الأولاد (الخادم هو المرجع؛ بلا مبلغ للولد يبقى المجموع المكتوب كما هو)
        'family_allowance_per_child_lbp' => (($pc0 = max(0, (int)str_replace(',', '', $_POST['family_allowance_per_child_lbp'] ?? 0))) > 0 ? $pc0 : null),
        'family_allowance_children_lbp' => $pc0 > 0 ? familyAllowanceChildrenTotal($pc0, (int)($_POST['number_of_children'] ?? 0), 0) : (int)str_replace(',', '', $_POST['family_allowance_children_lbp'] ?? 0),
        // 👨‍👩‍👧 مدّة التعويض العائلي «من شهر ← إلى شهر» (2026-09-20) — input type=month يرسل YYYY-MM ⇒ أوّل الشهر
        // 👫 مدّتان مستقلّتان: الزوجة / الأولاد (2026-09-20 مساءً)
        'family_allowance_spouse_from'   => (preg_match('/^(\d{4})-(\d{2})$/', (string)($_POST['family_allowance_spouse_from'] ?? ''), $mF1) ? $mF1[1] . '-' . $mF1[2] . '-01' : null),
        'family_allowance_spouse_to'     => (preg_match('/^(\d{4})-(\d{2})$/', (string)($_POST['family_allowance_spouse_to'] ?? ''), $mF2) ? $mF2[1] . '-' . $mF2[2] . '-01' : null),
        'family_allowance_children_from' => (preg_match('/^(\d{4})-(\d{2})$/', (string)($_POST['family_allowance_children_from'] ?? ''), $mF3) ? $mF3[1] . '-' . $mF3[2] . '-01' : null),
        'family_allowance_children_to'   => (preg_match('/^(\d{4})-(\d{2})$/', (string)($_POST['family_allowance_children_to'] ?? ''), $mF4) ? $mF4[1] . '-' . $mF4[2] . '-01' : null),
        'count_spouse_allowance' => isset($_POST['count_spouse_allowance']) ? 1 : 0,
        'count_children_allowance' => isset($_POST['count_children_allowance']) ? 1 : 0,
        // تعويض النقل اليومي: الشهري = اليومي × أيام الأسبوع × عدد الأسابيع
        'transport_daily_amount' => (float)str_replace(',', '', $_POST['transport_daily_amount'] ?? 0),
        'transport_daily_currency' => (($_POST['transport_daily_currency'] ?? 'LBP') === 'USD') ? 'USD' : 'LBP',
        'transport_days_per_week' => (int)($_POST['transport_days_per_week'] ?? 0),
        'transport_weeks' => (float)($_POST['transport_weeks'] ?? 4),
        'notes' => trim($_POST['notes'] ?? ''),
        'school_id' => currentSchoolId(), // ربط الموظف بالمدرسة الحالية
    ];

    // ترجمة تلقائية للأسماء إلى الفرنسي إذا كان حقل الفرنسي فارغاً (المستخدم يصحّح يدوياً عند اللزوم)
    if ($data['first_name_fr'] === '' && $data['first_name_ar'] !== '') $data['first_name_fr'] = arNameToFr($data['first_name_ar'], 'first');
    if ($data['last_name_fr'] === '' && $data['last_name_ar'] !== '')   $data['last_name_fr']  = arNameToFr($data['last_name_ar'], 'last');
    if ($data['father_name_fr'] === '' && $data['father_name_ar'] !== '') $data['father_name_fr'] = arNameToFr($data['father_name_ar'], 'first');

    // الشهادة القديمة (لكشف تغييرها عند التعديل وإعادة ضبط التدرّج)
    $oldDiploma = null; $oldDates = null; $oldPayPeriod = null;
    if ($action === 'edit' && $id) {
        $stOld = $db->prepare("SELECT diploma, hire_date, titularization_date, tenure_confirmation_date, employee_type, base_salary_usd, contract_salary_lbp FROM employees WHERE id = ? AND school_id = ?");
        $stOld->execute([$id, currentSchoolId()]);
        $oldRow = $stOld->fetch(PDO::FETCH_ASSOC) ?: [];
        // 🧾 سنة نصف الراتب القديمة (لإعادة حساب السنة الدراسية المعنيّة إذا تغيّرت — 2026-10-12)
        try { $oldRow['eoc_half_salary_year'] = msaHasCol($db, 'employees', 'eoc_half_salary_year') ? $db->query("SELECT eoc_half_salary_year FROM employees WHERE id = " . (int)$id)->fetchColumn() : null; } catch (Throwable $t) { $oldRow['eoc_half_salary_year'] = null; }
        $oldDiploma = $oldRow['diploma'] ?? null;
        // 📅 (2026-12-25) صفّ الأساس قبل الحفظ — لتأريخ أيّ تغيير بالأساس («ابتداءً من شهر»)
        try { ensureBaseStepsColumn(); $baseOldRow = $db->query("SELECT * FROM employees WHERE id = " . (int)$id)->fetch(PDO::FETCH_ASSOC) ?: null; } catch (Throwable $t) { $baseOldRow = null; }
        $oldDates = $oldRow;
        // 🧷 (2026-11-12 كارلا صوما) تغيّر تاريخ الدخول وتاريخ الملاك وصل كما كان وهو ما زال على القاعدة (= الدخول القديم + سنتين) ⇒ يلحق الدخول الجديد. المعدَّل يدوياً لا يُمسّ.
        $oh = (string)($oldRow['hire_date'] ?? ''); $ot = (string)($oldRow['titularization_date'] ?? ''); $nh = (string)($data['hire_date'] ?? '');
        if ($oh !== '' && $nh !== '' && $nh !== $oh && $ot !== '' && (string)($data['titularization_date'] ?? '') === $ot && $ot === date('Y-m-d', strtotime($oh . ' +2 years')))
            $data['titularization_date'] = date('Y-m-d', strtotime($nh . ' +2 years'));
        // 📆 الفترة المدفوعة قبل الحفظ (لمعرفة إن تغيّرت — 2026-09-30)
        try { ensurePayPeriodColumns(); $oldPayPeriod = $db->query("SELECT pay_from_month, pay_to_month FROM employees WHERE id = " . (int)$id)->fetch(PDO::FETCH_ASSOC) ?: null; } catch (Throwable $t) { $oldPayPeriod = null; }
    }

    // عمود classes_taught قد لا يكون موجوداً في قاعدة لم تُطبَّق عليها migration 015 بعد (مثلاً الأونلاين قبل التحديث)
    // → أزِله من الحفظ لتفادي كسر حفظ الموظف. (محلياً موجود فيُحفَظ عادي.)
    try {
        if (!msaHasCol($db, 'employees', 'classes_taught')) unset($data['classes_taught']);
    } catch (Exception $e) { unset($data['classes_taught']); }
    // 🧾 عمود eoc_half_salary_year يتركّب ذاتياً (ensureEmployeeFlagColumns) — حارس إضافي كي لا يكسر الحفظ
    try {
        if (!msaHasCol($db, 'employees', 'eoc_half_salary_year')) unset($data['eoc_half_salary_year']);
    } catch (Exception $e) { unset($data['eoc_half_salary_year']); }
    // 🏛️💼 أعمدة الصندوق تتركّب ذاتياً (eocEnsureColumns) — حارس إضافي
    try {
        require_once __DIR__ . '/../includes/eoc_portal.php'; eocEnsureColumns($db);
        foreach (['eoc_certificate_id', 'eoc_category_id', 'eoc_phase_id', 'eoc_trainee', 'eoc_contribution'] as $ec) if (!msaHasCol($db, 'employees', $ec)) unset($data[$ec]);
    } catch (Throwable $e) { unset($data['eoc_certificate_id'], $data['eoc_category_id'], $data['eoc_phase_id'], $data['eoc_trainee'], $data['eoc_contribution']); }
    // عمود job_title قد لا يكون موجوداً قبل migration 018 أونلاين → أزِله من الحفظ لتفادي الكسر
    try {
        if (!msaHasCol($db, 'employees', 'job_title')) unset($data['job_title']);
        if (!msaHasCol($db, 'employees', 'salary_labor_law')) unset($data['salary_labor_law']);
        if (!msaHasCol($db, 'employees', 'usd_base_from_sy')) unset($data['usd_base_from_sy']);
    } catch (Exception $e) { unset($data['job_title'], $data['salary_labor_law'], $data['usd_base_from_sy']); }
    // أعمدة الخيارات (التنزيل العائلي + احتساب تعويض الزوجة/الأولاد): ركّبها ذاتياً،
    // وإن تعذّر أزِلها من الحفظ لتفادي الكسر
    ensureEmployeeChildren20260823();
    foreach (['apply_family_deduction', 'count_spouse_allowance', 'count_children_allowance', 'grant_spouse_addition', 'grant_children_addition', 'spouse_work_start_date'] as $flagCol) {
        try {
            ensureEmployeeFlagColumns();
            if (!msaHasCol($db, 'employees', $flagCol)) unset($data[$flagCol]);
        } catch (Exception $e) { unset($data[$flagCol]); }
    }

    // 🌍⚖️ (2026-11-16) فروع الضمان: اختياره يُخزَّن فقط إذا خالف القانون (NULL = تلقائياً حسب القانون فيتبع الجنسيّة والفئة لاحقاً)
    ensureCnssBranchColumns20261116();
    $brOldRow = null;
    if ($action === 'edit' && $id) { try { $brSt = $db->prepare("SELECT * FROM employees WHERE id = ?"); $brSt->execute([(int)$id]); $brOldRow = $brSt->fetch(PDO::FETCH_ASSOC) ?: null; } catch (Throwable $e) {} }
    $brLawNew = cnssBranchLaw($data);
    foreach (['maladie', 'family', 'eos'] as $brK) {
        if (!isset($_POST['cnss_br_present'])) { $data['cnss_br_' . $brK] = $brOldRow['cnss_br_' . $brK] ?? null; continue; } // نموذج بلا خانات الفروع ⇒ يبقى ما كان
        $brPosted = isset($_POST['cnss_br_' . $brK]) ? 1 : 0;
        if ($brK !== 'maladie' && $data['employee_type'] !== 'employe') $brPosted = 0; // العائلي ونهاية الخدمة للموظف (قانون العمل) فقط
        $data['cnss_br_' . $brK] = ($brPosted === (int)$brLawNew[$brK]) ? null : $brPosted;
    }
    // 🏛️½ عمود اختيار الأستاذ يتركّب ذاتياً؛ نموذج بلا الخانة (hidden eoc_half_extra_present غائب) ⇒ يبقى ما كان
    ensureEocHalfExtraColumns20261116();
    if (!isset($_POST['eoc_half_extra_present'])) $data['eoc_half_extra'] = ($brOldRow && array_key_exists('eoc_half_extra', $brOldRow) && $brOldRow['eoc_half_extra'] !== null) ? (int)$brOldRow['eoc_half_extra'] : null;
    try { if (!(int)$db->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'employees' AND COLUMN_NAME = 'eoc_half_extra'")->fetchColumn()) unset($data['eoc_half_extra']); } catch (Throwable $e) { unset($data['eoc_half_extra']); }
    $brColsOk = true;
    try { foreach (['cnss_br_maladie', 'cnss_br_family', 'cnss_br_eos'] as $brC) if (!(int)$db->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'employees' AND COLUMN_NAME = '$brC'")->fetchColumn()) $brColsOk = false; } catch (Throwable $e) { $brColsOk = false; }
    if (!$brColsOk) unset($data['cnss_br_maladie'], $data['cnss_br_family'], $data['cnss_br_eos']);
    $brWas = ($brOldRow && ($brOldRow['employee_type'] ?? '') === 'employe') ? ['family' => cnssBranchOn($brOldRow, 'family'), 'eos' => cnssBranchOn($brOldRow, 'eos')] : null;
    try {
        if ($action === 'new') {
            $cols = array_keys($data);
            $placeholders = array_map(fn($c) => ":$c", $cols);
            $sql = "INSERT INTO employees (" . implode(',', $cols) . ") VALUES (" . implode(',', $placeholders) . ")";
            $stmt = $db->prepare($sql);
            $stmt->execute($data);
            $id = $db->lastInsertId();
            
            // Auto-generate employee_code
            $code = 'EMP' . str_pad($id, 4, '0', STR_PAD_LEFT);
            $db->prepare("UPDATE employees SET employee_code = ? WHERE id = ?")->execute([$code, $id]);
            
            // أستاذ ملاك + تاريخ دخول الملاك → ابنِ سجلّ الدرجات كاملاً حسب القانون تلقائياً
            // (دخول + درجة فورية إلا التعليمية + تدرّج عادي + استثنائية 244/102/223/2017 أو 4+4+2، وقانون 344 يدوي).
            if ($data['employee_type'] === 'enseignant_titulaire' && $data['titularization_date']) {
                // درجة الدخول = أرضية الشهادة (القانون)، إلا إذا أدخل المستخدم أعلى (خبرة سابقة)
                $dipStart = diplomaStartGrade($data['diploma']);
                $startG = ($dipStart !== false) ? max((float)$data['starting_grade'], (float)$dipStart) : (float)$data['starting_grade'];
                $db->prepare("UPDATE employees SET starting_grade = ? WHERE id = ?")->execute([$startG, $id]);
                try { buildLegalGradeHistory($id); } catch (Exception $ex) { /* بيانات ناقصة → تُترك للإدخال اليدوي */ }
            }
            
            logAudit('create', 'employees', $id, null, $data);
            $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Employé créé avec succès / تم إنشاء الموظف بنجاح'];
            // 🎓 (2026-09-23 «دايماً بس نحطّ ملاك بيطبّق عليه كل شي») الجديد المُنشأ ملاكاً: محسومات الملاك + السلسلة + نسبة/نقل مدرسته + حساب السنة
            if ($data['employee_type'] === 'enseignant_titulaire' && function_exists('cadreManualConversionComplete')) {
                try { $cmNew = cadreManualConversionComplete($db, (int)$id, (string)($_SESSION['username'] ?? ''), 'new'); if ($cmNew) $_SESSION['flash']['msg'] .= ' — 🎓 ' . $cmNew; } catch (Throwable $t) {}
            }
            saveEmployeeBonuses($db, $id); // حفظ الأجر الإضافي/المكافآت من المحرّر المباشر
            applyFamilyAllowanceDates($db, $id, $data); // 👨‍👩‍👧 مدّة التعويض العائلي (بداية افتراضية إن غابت)
            if (isset($_POST['fa_chg_set'])) saveFamilyAllowanceChanges($db, (int)$id, is_array($_POST['fa_chg'] ?? null) ? array_values($_POST['fa_chg']) : [], isset($_POST['number_of_children']) ? (int)$_POST['number_of_children'] : null); // 📅💱 التغييرات الشهرية (2026-09-24)
            // ⚖️🔁 15/12/2026 «اذا مش ماكد ما منحط» ⇒ التأكيد بالملفّ: علامة «مأكَّد» تثبّت خانة «الزوج/الزوجة يعمل؟»، ثمّ القانون العائلي الساري يلحق الملفّ لحاله (familyAllowanceLawFollow)
            if ((string)($_POST['spouse_works_ok'] ?? '') === '1') { $db->prepare("UPDATE employees SET spouse_works_confirmed = 1 WHERE id = ?")->execute([(int)$id]); if (function_exists('msaLookupFlush')) msaLookupFlush(); }
            familyAllowanceLawFollow($db, (int)$id, (string)($_SESSION['username'] ?? ''));
            recalcEmployeeYear($id); // إعادة حساب راتب السنة الحالية تلقائياً حسب القانون والمعطيات
            // 🌍⚖️ (2026-11-16 «منطبّق القانون بكل الأشهر والسنين») فروع الضمان (عائلي/نهاية خدمة — حصّة المدرسة فقط) على كل الأشهر المخزّنة؛ الفرع الذي رجع مضوّى بهذا الحفظ تُبنى حصّته
            try {
                $brNowEmp = array_merge($brOldRow ?: [], $data);
                $brN = cnssBranchesApplyStored($db, (int)$id, $brWas !== null && !$brWas['family'] && cnssBranchOn($brNowEmp, 'family'), $brWas !== null && !$brWas['eos'] && cnssBranchOn($brNowEmp, 'eos'));
                if ($brN && !empty($_SESSION['flash']['msg'])) $_SESSION['flash']['msg'] .= ' — ⚖️ فروع الضمان طُبّقت على ' . $brN . ' شهراً بكل السنين';
            } catch (Throwable $t) {}
            pruneSalariesAfterDeparture($db, $id); // 🩹 احذف أي راتب بعد تاريخ الترك (شفاء ذاتي)
            msaNotePaidSkipped((int)$id); // 🔔 أشهر مدفوعة بسنة سابقة لم تُمسّ ⇒ تنبيه + كبسة تطبيق صريح بالملف
            handleEmployeeUploads($db, $id); // رفع الصورة والوثائق (يحدّث الرسالة بعدد الملفات)
            $tabQ = ($t = preg_replace('/[^a-z]/', '', $_POST['active_tab'] ?? '')) ? '&tab=' . $t : '';
            header('Location: ' . BASE_URL . 'pages/employees.php?action=edit&id=' . $id . $tabQ);
            exit;
        } else {
            $set = implode(',', array_map(fn($c) => "$c = :$c", array_keys($data)));
            $data['id'] = $id;
            // اسم براميتر مستقل للشرط (PDO native لا يقبل تكرار :school_id مرّتين)
            $data['where_school_id'] = currentSchoolId();
            // school_id في WHERE يمنع تعديل موظف من مدرسة أخرى
            $db->prepare("UPDATE employees SET $set WHERE id = :id AND school_id = :where_school_id")->execute($data);
            logAudit('update', 'employees', $id, null, $data);
            // 📅🔴 (2026-12-25 «لازم يكون دايما بداية للتاريخ») تغيّر أساس المتعاقد/الموظف ⇒ يُسجَّل «ابتداءً من شهر»؛ الأشهر قبله تبقى على الأساس السابق مهما أُعيد الحساب.
            //    الخانة إلزامية بالصفحة؛ إن وصل الحفظ بلا شهر (مسار آخر) ⇒ الشهر الحالي، فلا يرجع التغيير أبداً على ما مضى.
            try {
                if (!empty($baseOldRow)) {
                    $bsDel = array_filter((array)($_POST['base_step_del'] ?? []), fn($v) => is_string($v) && preg_match('/^\d{4}-\d{2}$/', $v));
                    if ($bsDel) {
                        $bsKeep = array_values(array_filter(empBaseSteps($baseOldRow), fn($s) => !in_array($s['from'], $bsDel, true)));
                        $baseOldRow['base_steps'] = $bsKeep ? json_encode($bsKeep, JSON_UNESCAPED_UNICODE) : null;
                        $db->prepare("UPDATE employees SET base_steps = ? WHERE id = ?")->execute([$baseOldRow['base_steps'], $id]);
                        logAudit('base_change_from_delete', 'employees', $id, null, ['from' => array_values($bsDel)]);
                    }
                    if (empBaseChangeNeedsDate($baseOldRow, $data)) {
                        $bsFrom = (string)($_POST['base_from_ym'] ?? '');
                        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $bsFrom)) $bsFrom = date('Y-m');
                        empBaseRecordChange($db, (int)$id, $baseOldRow, $bsFrom);
                    }
                }
            } catch (Throwable $t) {}
            // 🧹 (2026-09-23 أحمد بصبوص) صفّر الأساس بيده (كان > 0 وصار 0) ⇒ علم base_cleared_by_user فلا يُعامَل كمنقول ويُحسب بأساس 0؛ أساس > 0 يمسحه
            try {
                ensureBaseClearedColumn();
                $oldBase = (float)($oldDates['base_salary_usd'] ?? 0) + (float)($oldDates['contract_salary_lbp'] ?? 0);
                $newBase = (float)($data['base_salary_usd'] ?? 0) + (float)($data['contract_salary_lbp'] ?? 0);
                if ($data['employee_type'] !== 'enseignant_titulaire' && empty($data['salary_labor_law'])) {
                    if ($oldBase > 0 && $newBase <= 0) { $db->prepare("UPDATE employees SET base_cleared_by_user = 1 WHERE id = ?")->execute([$id]); logAudit('base_cleared_by_user', 'employees', $id, ['base' => $oldBase], ['base' => 0]); }
                    elseif ($newBase > 0) { $db->prepare("UPDATE employees SET base_cleared_by_user = 0 WHERE id = ?")->execute([$id]); }
                }
            } catch (Throwable $t) {}

            // أستاذ ملاك: إذا تغيّرت الشهادة أو تاريخ دخول الملاك/الترسيم → أعِد بناء الدرجات حسب القانون تلقائياً
            // 🔴 (2026-08-29، قصة شيرا العاقوري) كان الشرط `$oldDiploma !== null` يُسقِط حالة «الشهادة كانت فاضية
            // ثم عُبّيت» فلا تُعاد الدرجات ولا الراتب رغم رسالة الحفظ — الفراغ يُعامَل كقيمة تتغيّر.
            $diplomaChanged = ((string)$oldDiploma !== (string)$data['diploma']);
            // 🎓 (2026-09-13) صار ملاكاً بيد المستخدم (كان متعاقداً/موظفاً) وبلا أي سجلّ درجات ⇒ تُبنى درجاته بالقانون كالجديد
            $becameCadre = ($oldDates && ($oldDates['employee_type'] ?? '') !== 'enseignant_titulaire' && $data['employee_type'] === 'enseignant_titulaire'
                            && (int)$db->query("SELECT COUNT(*) FROM employee_grade_history WHERE employee_id = " . (int)$id)->fetchColumn() === 0);
            // 🔁 (2026-11-27) كان ملاكاً وصار متعاقداً/موظفاً بيد المستخدم ⇒ «متعاقد من هذه السنة»: سنواته السابقة تبقى ملاكاً كما دُفعت (كشوف + صندوق + لا إعادة حساب)
            try {
                if (function_exists('cadreDueEnsureColumns')) cadreDueEnsureColumns($db);
                if ($oldDates && ($oldDates['employee_type'] ?? '') === 'enseignant_titulaire' && $data['employee_type'] !== 'enseignant_titulaire') {
                    $db->prepare("UPDATE employees SET contract_from_sy = COALESCE(contract_from_sy, ?) WHERE id = ?")->execute([currentSchoolYear(), $id]);
                } elseif ($data['employee_type'] === 'enseignant_titulaire') {
                    $db->prepare("UPDATE employees SET contract_from_sy = NULL WHERE id = ? AND contract_from_sy IS NOT NULL")->execute([$id]);
                }
            } catch (Throwable $t) {}
            if ($becameCadre) $diplomaChanged = true; // نفس مسار «تغيّرت الشهادة»: درجة الدخول من الشهادة + بناء + إعادة حساب
            // 🛡️ (2026-09-13، حادثة جنى لبوس) صار ملاكاً بيده وله رواتب سنين سابقة كمتعاقد ⇒ صمام cadre_from_sy قبل أي إعادة حساب
            //    حتى لا تُستبدَل سنواته السابقة بالسلسلة (يُحسب كملاك من سنة ملاكه فقط)
            if ($becameCadre && $data['titularization_date']) {
                try {
                    if (function_exists('cadreDueEnsureColumns')) cadreDueEnsureColumns($db);
                    $cfsNew = schoolYearOfDate($data['titularization_date']);
                    $hasPrevRows = $db->prepare("SELECT 1 FROM monthly_salaries WHERE employee_id = ? AND school_year < ? AND (net_salary_lbp > 0 OR base_plus_echelon_lbp > 0) LIMIT 1");
                    $hasPrevRows->execute([$id, $cfsNew]);
                    if ($cfsNew && $hasPrevRows->fetchColumn()) $db->prepare("UPDATE employees SET cadre_from_sy = ? WHERE id = ?")->execute([$cfsNew, $id]);
                    // 🏦 محسومات الملاك كرفاقه بالمدرسة فوراً (صندوق التعويضات ٦٪ + نصف راتب الترسيم + الضمان/الضريبة، 12 شهراً) —
                    //    «ما عملتهن حسم لصندوق التعويضات… هودي أرزاق الناس» (2026-09-13): مفاتيح المتعاقد لا تبقى على الملاك
                    if (function_exists('cadreDueTemplate')) {
                        $tplC = cadreDueTemplate($db, currentSchoolId());
                        $setC = implode(', ', array_map(fn($f) => "`$f` = ?", array_keys($tplC)));
                        $db->prepare("UPDATE employees SET $setC WHERE id = ?")->execute(array_merge(array_map('intval', array_values($tplC)), [$id]));
                    }
                } catch (Throwable $t) {}
            }
            // 🧷 (2026-11-12 كارلا صوما #1783) صمام «يُحسب كملاك من سنة ملاكه» (cadre_from_sy) يلحق تاريخ دخول الملاك إن صُحِّح لاحقاً:
            //    كان يبقى على سنة التاريخ القديم (2027-2028) فتبقى سنة ملاكه الفعلية (2026-2027) بلا حسم صندوق ٦٪ وبضمان المتعاقد.
            $cfsMoved = false;
            if ($data['employee_type'] === 'enseignant_titulaire' && $data['titularization_date']) {
                try {
                    if (function_exists('cadreDueEnsureColumns')) cadreDueEnsureColumns($db);
                    $cfsOld = (string)$db->query("SELECT COALESCE(cadre_from_sy,'') FROM employees WHERE id = " . (int)$id)->fetchColumn();
                    $cfsWant = (string)schoolYearOfDate($data['titularization_date']);
                    if ($cfsOld !== '' && $cfsWant !== '' && $cfsOld !== $cfsWant) { $db->prepare("UPDATE employees SET cadre_from_sy = ? WHERE id = ?")->execute([$cfsWant, $id]); $cfsMoved = true; }
                } catch (Throwable $t) {}
            }
            $datesChanged = $cfsMoved || ($oldDates && (
                ($oldDates['titularization_date'] ?? null) != $data['titularization_date'] ||
                ($oldDates['hire_date'] ?? null) != $data['hire_date'] ||
                ($oldDates['tenure_confirmation_date'] ?? null) != $data['tenure_confirmation_date']
            ));
            if (($diplomaChanged || $datesChanged) && $data['employee_type'] === 'enseignant_titulaire' && $data['titularization_date'] && gradesUserAdjusted((int)$id)) {
                // 🏆 (2026-09-12) درجاته معدَّلة بيد المستخدم — لا إعادة بناء آلية؛ يُعاد حساب رواتبه فقط (recalcEmployeeYear أدناه)
                $_SESSION['flash'] = ['type' => 'warning', 'msg' => 'حُفظ التعديل — درجاته المعدَّلة بيدك بقيت كما هي (لم يُعَد بناؤها بالقانون). إذا بدّك إعادة البناء استعمل زرّ «ابنِ حسب القانون» بلوحة الدرجات.'];
            } elseif (($diplomaChanged || $datesChanged) && $data['employee_type'] === 'enseignant_titulaire' && $data['titularization_date']) {
                // إن تغيّرت الشهادة، اضبط درجة الدخول من الشهادة الجديدة (أرضية)
                if ($diplomaChanged) {
                    $dipStart = diplomaStartGrade($data['diploma']);
                    if ($dipStart !== false) $db->prepare("UPDATE employees SET starting_grade = ? WHERE id = ?")->execute([(float)$dipStart, $id]);
                }
                // المحرّك يبني: دخول + فورية + تدرّج + استثنائية تلقائية (244/102/223/2017 أو 4+4+2). قانون 344 يدوي محفوظ.
                try { buildLegalGradeHistory($id); } catch (Exception $ex) {}
                foreach (array_filter([activeSchoolYear() === 'all' ? currentSchoolYear() : activeSchoolYear()]) as $sy) { // 📅 (2026-09-23 قراره «بس تغيّر شغلة لازم تتغيّر بس بالسنة اللي بتغيّر فيها») السنة المعروضة فقط
                    recalcEmployeeYear($id, $sy);
                }
                $_SESSION['flash'] = ['type' => 'warning', 'msg' => 'تم تحديث الشهادة/تاريخ دخول الملاك: أُعيد بناء الدرجات والراتب حسب القانون تلقائياً (الاستثنائية آلية عدا 344 اليدوي). راجِع صفحة الدرجات للتصليح الفردي إذا لزم. / Recalculé selon la loi.'];
            } else {
                $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Modifications enregistrées / تم حفظ التعديلات'];
            }
            saveEmployeeBonuses($db, $id); // حفظ الأجر الإضافي/المكافآت من المحرّر المباشر
            // 🎓🛡️ (2026-09-23 تريزيا مارون) حفظ ثانٍ من نموذج قديم أعاد بند الإضافي الثابت 35,000,000 من أيام تعاقدها بدل نسبة الملاك 50 %
            //    التي طبّقها البرنامج قبل ثوانٍ (saveEmployeeBonuses يعيد كتابة البنود كما بالنموذج). قراره: «دايماً بس نحطّ ملاك بيطبّق عليه كل شي»
            //    ⇒ ملاك صار ملاكاً بسنة البرنامج ومدرسته بنسبة: إن كان إضافيه الفعّال مبلغاً لا نسبة تُعاد نسبة المدرسة والنقل كملاك (idempotent)
            if ($data['employee_type'] === 'enseignant_titulaire' && function_exists('cadreDueApplyPercent')) {
                try {
                    $cgSy = currentSchoolYear();
                    $cgTit = (string)($data['titularization_date'] ?? '');
                    if ($cgTit !== '' && strcmp(schoolYearOfDate($cgTit), $cgSy) >= 0) {
                        $cgSyApply = schoolYearOfDate($cgTit);
                        $cgHasPct = (int)$db->query("SELECT COUNT(*) FROM employee_bonuses WHERE employee_id = " . (int)$id . " AND school_year = " . $db->quote($cgSyApply) . " AND bonus_type = 'prime_fixe' AND value_type = 'percent' AND is_active = 1")->fetchColumn();
                        if (!$cgHasPct && schoolCadrePercent($db, currentSchoolId(), $cgSyApply)) {
                            $cgP = cadreDueApplyPercent($db, (int)$id, currentSchoolId(), $cgSyApply);
                            $cgT = cadreDueApplyTransport($db, (int)$id, currentSchoolId(), $cgSyApply);
                            if ($cgP !== null || $cgT !== null) {
                                $_SESSION['flash'] = ['type' => 'success', 'msg' => '🎓 ملاك المدرسة: أُعيدت له نسبة الإضافي ' . ($cgP !== null ? pctFmt($cgP) . ' %' : '') . ($cgT ? ' + ' . $cgT : '') . ' بدل البند الثابت — ' . ($_SESSION['flash']['msg'] ?? '')];
                                logAudit('cadre_pct_guard', 'employees', (int)$id, null, ['sy' => $cgSyApply, 'pct' => $cgP, 'transport' => $cgT]);
                            }
                        }
                    }
                } catch (Throwable $t) {}
            }
            applyFamilyAllowanceDates($db, $id, $data); // 👨‍👩‍👧 مدّة التعويض العائلي (بداية افتراضية إن غابت)
            if (isset($_POST['fa_chg_set'])) saveFamilyAllowanceChanges($db, (int)$id, is_array($_POST['fa_chg'] ?? null) ? array_values($_POST['fa_chg']) : [], isset($_POST['number_of_children']) ? (int)$_POST['number_of_children'] : null); // 📅💱 التغييرات الشهرية (2026-09-24)
            // ⚖️🔁 15/12/2026 «اذا مش ماكد ما منحط» ⇒ التأكيد بالملفّ: علامة «مأكَّد» تثبّت خانة «الزوج/الزوجة يعمل؟»، ثمّ القانون العائلي الساري يلحق الملفّ لحاله (familyAllowanceLawFollow)
            if ((string)($_POST['spouse_works_ok'] ?? '') === '1') { $db->prepare("UPDATE employees SET spouse_works_confirmed = 1 WHERE id = ?")->execute([(int)$id]); if (function_exists('msaLookupFlush')) msaLookupFlush(); }
            familyAllowanceLawFollow($db, (int)$id, (string)($_SESSION['username'] ?? ''));
            recalcEmployeeYear($id); // إعادة حساب راتب السنة الحالية تلقائياً حسب القانون والمعطيات
            // 🌍⚖️ (2026-11-16 «منطبّق القانون بكل الأشهر والسنين») فروع الضمان (عائلي/نهاية خدمة — حصّة المدرسة فقط) على كل الأشهر المخزّنة؛ الفرع الذي رجع مضوّى بهذا الحفظ تُبنى حصّته
            try {
                $brNowEmp = array_merge($brOldRow ?: [], $data);
                $brN = cnssBranchesApplyStored($db, (int)$id, $brWas !== null && !$brWas['family'] && cnssBranchOn($brNowEmp, 'family'), $brWas !== null && !$brWas['eos'] && cnssBranchOn($brNowEmp, 'eos'));
                if ($brN && !empty($_SESSION['flash']['msg'])) $_SESSION['flash']['msg'] .= ' — ⚖️ فروع الضمان طُبّقت على ' . $brN . ' شهراً بكل السنين';
            } catch (Throwable $t) {}
            pruneSalariesAfterDeparture($db, $id); // 🩹 احذف أي راتب بعد تاريخ الترك (شفاء ذاتي)
            // 🧾 (2026-10-12) تغيّرت سنة «نصف الراتب لصندوق التعويضات» ⇒ تشرين الأول المعنيّ وحده يتبع (السنة الدراسية القديمة والجديدة)؛
            //    الأشهر المدفوعة تبقى محمية بنفس آلية recalcEmployeeYear (سؤال نعم/لا + التنبيه الأصفر)
            // 🏛️½ (2026-11-16) تغيّر اختيار «نصف الأجر الإضافي بأوّل شهر الملاك» لهذا الأستاذ ⇒ سنة دخوله الملاك (وسنة النصف اليدوية) تُعاد له وحده
            if (array_key_exists('eoc_half_extra', $data) && $brOldRow && (string)($brOldRow['eoc_half_extra'] ?? '') !== (string)($data['eoc_half_extra'] ?? '')) {
                $heShown = activeSchoolYear() === 'all' ? currentSchoolYear() : activeSchoolYear();
                foreach (eocHalfEventYears(array_merge($brOldRow, $data)) as $heSy) { if ($heSy === $heShown) continue; try { recalcEmployeeYear($id, $heSy); } catch (Throwable $t) {} }
            }
            if (array_key_exists('eoc_half_salary_year', $data) && (int)($oldDates['eoc_half_salary_year'] ?? 0) !== (int)($data['eoc_half_salary_year'] ?? 0)) {
                $ehsDone = [activeSchoolYear() === 'all' ? currentSchoolYear() : activeSchoolYear()];
                foreach ([(int)($oldDates['eoc_half_salary_year'] ?? 0), (int)($data['eoc_half_salary_year'] ?? 0)] as $ehsYy) {
                    if ($ehsYy < 2000) continue;
                    $ehsSy = schoolYearOfMonth($ehsYy, 10);
                    if (in_array($ehsSy, $ehsDone, true)) continue;
                    $ehsDone[] = $ehsSy;
                    try { recalcEmployeeYear($id, $ehsSy); } catch (Throwable $t) {}
                }
            }
            msaNotePaidSkipped((int)$id); // 🔔 أشهر مدفوعة بسنة سابقة لم تُمسّ ⇒ تنبيه + كبسة تطبيق صريح بالملف
            // 📆🧹 (2026-09-30 مايكل متى «حطّيت 9 أشهر والبطاقة طلعت 12» ثم «كل اللي بدّي ياه: بس غيّر، بنفس السنة يتغيّر»):
            //    غيّر الفترة المدفوعة ⇒ السنة **المعروضة وحدها** تتبع الملف فوراً (recalcEmployeeYear أعلاه حسب أشهر الفترة وشال ما صار
            //    خارجها)؛ وإن كانت المعروضة سنة سابقة فهذا فعل صريح منه عليها ⇒ أشهرها غير المدفوعة خارج الفترة تُشال أيضاً. لا سنة أخرى تُمسّ.
            if ($oldPayPeriod && ((int)$oldPayPeriod['pay_from_month'] !== (int)$payFromP || (int)$oldPayPeriod['pay_to_month'] !== (int)$payToP)) {
                try { prunePaidPeriodRows((int)$id, (string)writeSchoolYear(), true); } catch (Throwable $t) {}
            }
            $ppGone = array_values(array_unique($GLOBALS['msa_pay_period_pruned'][(int)$id] ?? []));
            if ($ppGone && !empty($_SESSION['flash']['msg'])) {
                $_SESSION['flash']['msg'] .= ' — 📆 الفترة المدفوعة ' . paidPeriodLabel(['pay_from_month' => $payFromP, 'pay_to_month' => $payToP]) . ': شيلت من الرواتب الأشهر غير المدفوعة خارجها (' . implode('، ', $ppGone) . ')';
            }
            // 🎓✍️ (2026-09-23 تريزيا مارون) حُوِّل بيده من متعاقد/موظف إلى ملاك ⇒ قانون الملاك كاملاً فوراً (نسبة/نقل/محسومات/السلسلة/صمام
            //    السنين السابقة/قرار الترسيم) — نفس ما يعمله زرّ «موافق» بصفحة الترسيم، بلا انتظار الشفاء الدوري
            $becameCadreAny = ($oldDates && ($oldDates['employee_type'] ?? '') !== 'enseignant_titulaire' && $data['employee_type'] === 'enseignant_titulaire');
            if ($becameCadreAny && function_exists('cadreManualConversionComplete')) {
                try {
                    $cmRes = cadreManualConversionComplete($db, (int)$id, (string)($_SESSION['username'] ?? ''));
                    if ($cmRes) $_SESSION['flash'] = ['type' => 'success', 'msg' => '🎓 ' . $cmRes . ' — ' . ($_SESSION['flash']['msg'] ?? '')];
                } catch (Throwable $t) { $_SESSION['flash'] = ['type' => 'warning', 'msg' => '⚠️ حُفظ الملف لكن تعذّر استكمال قانون الملاك: ' . $t->getMessage()]; }
            }
            handleEmployeeUploads($db, $id); // رفع/تحديث الصورة والوثائق
            $tabQ = ($t = preg_replace('/[^a-z]/', '', $_POST['active_tab'] ?? '')) ? '&tab=' . $t : '';
            header('Location: ' . BASE_URL . 'pages/employees.php?action=edit&id=' . $id . $tabQ);
            exit;
        }
    } catch (Exception $e) {
        $message = 'Erreur: ' . $e->getMessage();
        $messageType = 'danger';
    }
}

// =====================================================
// Handle Delete
// =====================================================
// 🔔 (2026-10-11) تطبيق الملف على الأشهر المدفوعة لسنة سابقة — بتأكيد صريح: معاينة (ما المخزّن ← ما سيصير) ثم كبسة التطبيق
if ($action === 'dismiss_paid' && $id > 0) {
    $sy = (string)($_GET['sy'] ?? '');
    if ($sy !== '') unset($_SESSION['msa_paid_pending'][$id][$sy]); else unset($_SESSION['msa_paid_pending'][$id]);
    if (empty($_SESSION['msa_paid_pending'][$id])) unset($_SESSION['msa_paid_pending'][$id]);
    header('Location: ' . BASE_URL . 'pages/employees.php?action=edit&id=' . $id); exit;
}
if ($action === 'apply_paid' && $id > 0) {
    $sy = preg_match('/^\d{4}-\d{4}$/', (string)($_GET['sy'] ?? '')) ? (string)$_GET['sy'] : '';
    $empP = $db->prepare("SELECT * FROM employees WHERE id = ? AND school_id = ?"); $empP->execute([$id, currentSchoolId()]); $empP = $empP->fetch();
    if (!$empP || $sy === '') { $_SESSION['flash_error'] = 'الموظف أو السنة غير محدّدين'; header('Location: ' . BASE_URL . 'pages/employees.php'); exit; }
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST['confirm_apply'])) {
        $nP = applyPaidMonthsExplicit((int)$id, $sy);
        unset($_SESSION['msa_paid_pending'][$id][$sy]);
        if (empty($_SESSION['msa_paid_pending'][$id])) unset($_SESSION['msa_paid_pending'][$id]);
        $_SESSION['flash_success'] = '✅ طُبِّق الملف على سنة ' . $sy . ': أُعيد حساب ' . $nP . ' شهراً (بقيت مدفوعة) — الكشوف والتقارير صارت مطابقة للملف.';
        header('Location: ' . BASE_URL . 'pages/employees.php?action=edit&id=' . $id); exit;
    }
    $rowsP = paidMonthsDryRun((int)$id, $sy);
    $pageTitle = 'تطبيق الملف على الأشهر المدفوعة / Appliquer aux mois payés';
    $hideExportToolbar = true;
    include __DIR__ . '/../includes/header.php';
    $fmt = fn($v) => number_format((int)$v);
    $chg = array_filter($rowsP, fn($r) => $r['changed']);
    ?>
    <div class="card" style="max-width:980px">
        <div class="card-header"><h3><i class="fas fa-lock-open"></i> تطبيق الملف على الأشهر المدفوعة — <?= e(empFullNameAr($empP)) ?> — سنة <?= e($sy) ?></h3></div>
        <div class="card-body">
            <div class="alert alert-warning" style="line-height:1.9">
                هذه الأشهر <strong>مدفوعة</strong> بسنة سابقة، فالبرنامج لا يغيّرها تلقائياً عند تعديل الملف (حماية للرواتب المدفوعة).
                تحت: ما هو مخزّن بكل شهر وما سيصير لو طُبِّق الملف عليه. <strong><?= count($chg) ?></strong> من <?= count($rowsP) ?> أشهر ستتغيّر.
                الأشهر تبقى مدفوعة، والتعديل يُسجَّل بسجلّ التدقيق باسمك.
            </div>
            <table class="table doc-table" style="font-size:12pt">
                <thead><tr><th>الشهر</th><th>الأجر الإضافي المخزّن</th><th>الأجر الإضافي بعد التطبيق</th><th>مكافأة ومساعدة</th><th>النقل</th><th>الصافي المخزّن</th><th>الصافي بعد التطبيق</th><th>الحالة</th></tr></thead>
                <tbody>
                <?php foreach ($rowsP as $r): ?>
                    <tr<?= $r['changed'] ? ' style="background:#fef9c3"' : '' ?>>
                        <td><?= e(monthName($r['month']) . ' ' . $r['year']) ?></td>
                        <td class="num"><?= $fmt($r['old']['prime']) ?></td>
                        <td class="num"><strong><?= $r['new'] ? $fmt($r['new']['prime']) : '—' ?></strong></td>
                        <td class="num"><?= $fmt($r['old']['aide']) ?> → <?= $r['new'] ? $fmt($r['new']['aide']) : '—' ?></td>
                        <td class="num"><?= $fmt($r['old']['transport']) ?> → <?= $r['new'] ? $fmt($r['new']['transport']) : '—' ?></td>
                        <td class="num"><?= $fmt($r['old']['net']) ?></td>
                        <td class="num"><strong><?= $r['new'] ? $fmt($r['new']['net']) : '—' ?></strong></td>
                        <td><?= $r['error'] !== '' ? '⚠️ ' . e($r['error']) : ($r['changed'] ? '🔁 يتغيّر' : '✓ مطابق') ?></td>
                    </tr>
                <?php endforeach; if (!$rowsP): ?><tr><td colspan="8">لا أشهر مدفوعة لهذه السنة.</td></tr><?php endif; ?>
                </tbody>
            </table>
            <form method="post" style="display:flex;gap:10px;flex-wrap:wrap;align-items:center;margin-top:14px">
                <?= csrfField() ?>
                <input type="hidden" name="confirm_apply" value="1">
                <button class="btn btn-warning" type="submit"<?= $rowsP ? '' : ' disabled' ?>><i class="fas fa-check"></i> نعم، طبّق الملف على هذه الأشهر المدفوعة (<?= count($rowsP) ?>)</button>
                <a class="btn btn-light" href="<?= BASE_URL ?>pages/employees.php?action=edit&id=<?= (int)$id ?>"><i class="fas fa-arrow-left"></i> رجوع بلا تغيير</a>
            </form>
        </div>
    </div>
    <?php include __DIR__ . '/../includes/footer.php'; exit;
}
if ($action === 'delete' && $id > 0) {
    requireWriteAction();
    require_once __DIR__ . '/../includes/emp_delete.php';
    // 🛡️ قاعدة المستخدم (2026-08-01 بعد حادثة أندره مراد): «بس بدي امحي أي شغلة لازم
    // تسألني قبل ما امحي» — الحذف لا يتمّ إلا بعد صفحة تأكيد حقيقية (لا رسالة متصفح فقط)
    // 🗑️📅 (2026-11-09 «حذفت معلمة من سنة 2026-2027، رجعت شفتها بسنة 2025-2026 كمان حذفها وهيدا خطأ — لازم بس احذف شي ينحذف
    //    محلّ ما هو موجود» ثمّ «بدي قبل كل شي أساس البرنامج ما يكون غلط»): الحذف يتبع السنة المعروضة — له سنين قبلها ⇒ يُشال منها
    //    وما بعدها فقط ويبقى بما قبلها (includes/emp_delete.php)؛ حذف الملف كلّه يبقى خياراً صريحاً يعدّد السنين. التنفيذ POST + رمز أمان.
    $dq = $db->prepare("SELECT first_name_ar, father_name_ar, last_name_ar, first_name_fr, last_name_fr FROM employees WHERE id = ? AND school_id = ? AND is_deleted = 0");
    $dq->execute([$id, currentSchoolId()]);
    $dEmp = $dq->fetch();
    if (!$dEmp) {
        $_SESSION['flash_error'] = 'Employé introuvable / الموظف غير موجود في هذه المدرسة';
        header('Location: ' . BASE_URL . 'pages/employees.php'); exit;
    }
    $dName = trim($dEmp['first_name_ar'] . ' ' . $dEmp['last_name_ar']) ?: trim($dEmp['first_name_fr'] . ' ' . $dEmp['last_name_fr']);
    $dSy = activeSchoolYear();
    $dSc = empDeleteScope($db, $id, $dSy);
    $dSelf = BASE_URL . 'pages/employees.php?action=delete&id=' . $id;
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || empty($_POST['confirmed'])) {
        $currentPage = 'employees';
        $pageTitle = 'Confirmer la suppression / تأكيد الحذف';
        $hideExportToolbar = true;
        include __DIR__ . '/../includes/header.php';
        $dYears = []; foreach ($dSc['years'] as $y => $d) $dYears[] = '<span dir="ltr" style="unicode-bidi:isolate;font-weight:700">' . e($y) . '</span> (' . (int)$d['n'] . ' شهراً' . ($d['paid'] ? '، ' . (int)$d['paid'] . ' مدفوعاً' : '') . ')';
        $dAllList = implode('، ', array_map(fn($y) => '<span dir="ltr" style="unicode-bidi:isolate">' . e($y) . '</span>', array_keys($dSc['years'])));
        $dSyH = '<span dir="ltr" style="unicode-bidi:isolate">' . e($dSy) . '</span>';
        $dLeftH = $dSc['left_date'] ? '<span dir="ltr" style="unicode-bidi:isolate">' . e(date('d/m/Y', strtotime($dSc['left_date']))) . '</span>' : '';
        $dLastBefore = $dSc['before'] ? '<span dir="ltr" style="unicode-bidi:isolate">' . e(end($dSc['before'])) . '</span>' : '';
        $dAllForm = function (string $label, string $cls = 'btn btn-danger btn-lg') use ($dSelf) {
            return '<form method="post" action="' . e($dSelf) . '" style="margin:0">' . csrfField() . '<input type="hidden" name="confirmed" value="1"><input type="hidden" name="scope" value="all">'
                 . '<button type="submit" class="' . $cls . '"><i class="fas fa-trash"></i> ' . $label . '</button></form>';
        };
        ?>
        <div class="card" style="max-width:720px;margin:40px auto;border:2px solid #dc2626">
            <div class="card-body" style="text-align:center;padding:30px">
                <div style="font-size:44px;margin-bottom:10px">⚠️</div>
                <h3 style="margin:0 0 8px">هل تريد فعلاً حذف الموظف؟</h3>
                <p style="font-size:18px;font-weight:800;color:#b91c1c;margin:6px 0 4px"><?= e($dName ?: '—') ?></p>
                <p style="color:#334155;margin:8px 0 16px;line-height:1.9"><?= $dYears ? 'موجود بالسنين: ' . implode(' · ', $dYears) : 'لا رواتب محسوبة له بأي سنة.' ?></p>
                <?php if ($dSc['can_year']): /* له سنين قبل السنة المعروضة ⇒ يُشال منها وما بعدها فقط */ ?>
                    <div style="background:#fef2f2;border:1px solid #fecaca;border-radius:12px;padding:16px;margin-bottom:14px;line-height:1.9">
                        <div style="font-weight:800;margin-bottom:6px">أنت على سنة <?= $dSyH ?> — الحذف يشيله منها وما بعدها فقط</div>
                        <div style="color:#334155;margin-bottom:12px">يبقى كما هو بسنة <?= $dLastBefore ?> وما قبلها. يُسجَّل تاركاً بتاريخ <?= $dLeftH ?> وتُشال أشهره غير المدفوعة من <?= $dSyH ?>.</div>
                        <form method="post" action="<?= e($dSelf) ?>" style="margin:0"><?= csrfField() ?><input type="hidden" name="confirmed" value="1"><input type="hidden" name="scope" value="year"><input type="hidden" name="sy" value="<?= e($dSy) ?>">
                            <button type="submit" class="btn btn-danger btn-lg"><i class="fas fa-trash"></i> نعم، شيله من سنة <?= $dSyH ?> وما بعدها فقط / Retirer à partir de <?= e($dSy) ?></button></form>
                    </div>
                    <a href="?action=edit&id=<?= $id ?>" class="btn btn-light btn-lg"><i class="fas fa-arrow-left"></i> لا، رجوع / Non</a>
                    <details style="margin-top:18px;text-align:center"><summary style="cursor:pointer;color:#64748b">ملف مكرّر أو مُدخَل بالغلط؟ حذف الملف كلّه من كل السنين…</summary>
                        <p style="color:#b91c1c;margin:10px 0;line-height:1.9">يختفي من <strong>كل</strong> السنين: <?= $dAllList ?> — ويمكن استرجاعه لاحقاً عند الحاجة.</p>
                        <?= $dAllForm('احذف الملف كلّه من كل السنين / Supprimer le dossier entier', 'btn btn-danger') ?>
                    </details>
                <?php else: ?>
                    <div style="background:#fef2f2;border:1px solid #fecaca;border-radius:12px;padding:16px;margin-bottom:14px;line-height:1.9">
                        <?php if ($dSc['is_year'] && $dSc['before'] && $dSc['paid_from'] > 0): ?>
                            <div style="font-weight:800;margin-bottom:6px">له <?= (int)$dSc['paid_from'] ?> شهراً مدفوعاً بسنة <?= $dSyH ?> أو بعدها — الأشهر المدفوعة محميّة فلا يُشال من هذه السنة وحدها</div>
                            <div style="color:#334155">لشيله من <?= $dSyH ?> فقط: سجّل تاريخ تركه بملفه. الخيار تحت يحذف الملف كلّه.</div>
                        <?php elseif ($dSc['is_year']): ?>
                            <div style="font-weight:800">لا سنين له قبل <?= $dSyH ?> — الحذف يشيل الملف كلّه</div>
                        <?php else: ?>
                            <div style="font-weight:800">أنت على «كل السنين» — الحذف يشيل الملف كلّه</div>
                            <div style="color:#334155">لشيله من سنة واحدة وما بعدها فقط: اختر تلك السنة من فوق ثمّ احذف.</div>
                        <?php endif; ?>
                        <p style="color:#b91c1c;margin:10px 0 0"><?= $dAllList !== '' ? 'يختفي من كل السنين: ' . $dAllList . ' — ' : '' ?>لا يعود يظهر في البرنامج، ويمكن استرجاعه لاحقاً عند الحاجة.</p>
                    </div>
                    <div class="d-flex gap-2" style="justify-content:center;flex-wrap:wrap">
                        <a href="?action=edit&id=<?= $id ?>" class="btn btn-light btn-lg"><i class="fas fa-arrow-left"></i> لا، رجوع / Non</a>
                        <?= $dAllForm('نعم، احذف الملف كلّه / Oui, supprimer') ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
        <?php
        include __DIR__ . '/../includes/footer.php';
        exit;
    }
    if (!verifyCsrf((string)($_POST['csrf'] ?? ''))) {
        $_SESSION['flash_error'] = 'رمز الأمان غير صحيح — أعد المحاولة / Jeton invalide';
        header('Location: ' . $dSelf); exit;
    }
    $dScope = (string)($_POST['scope'] ?? '');
    if ($dScope === 'year') {
        // السنة المؤكَّدة بصفحة التأكيد يجب أن تبقى هي المعروضة (تبويب آخر قد يكون غيّرها) — وإلا تُعرض الصفحة من جديد
        $res = ((string)($_POST['sy'] ?? '') === $dSy) ? empRemoveFromYear($db, $id, $dSy) : ['ok' => false, 'msg' => 'تغيّرت السنة المعروضة — راجع التأكيد من جديد.'];
        if (!$res['ok']) { $_SESSION['flash_error'] = $res['msg']; header('Location: ' . $dSelf); exit; }
        $_SESSION['flash'] = ['type' => 'warning', 'msg' => 'تمّ: «' . $dName . '» انشال من سنة ' . $dSy . ' وما بعدها فقط (' . (int)$res['deleted'] . ' شهراً غير مدفوع) — باقٍ كما هو بسنة ' . end($dSc['before']) . ' وما قبلها. / Retiré à partir de ' . $dSy];
        header('Location: ' . BASE_URL . 'pages/employees.php'); exit;
    }
    if ($dScope !== 'all') { header('Location: ' . $dSelf); exit; }
    $db->prepare("UPDATE employees SET is_deleted = 1 WHERE id = ? AND school_id = ?")
       ->execute([$id, currentSchoolId()]);
    logAudit('delete', 'employees', $id, null, ['scope' => 'all', 'viewing' => $dSy, 'years' => array_keys($dSc['years'])]);
    $_SESSION['flash'] = ['type' => 'warning', 'msg' => 'Employé supprimé / تم حذف ملف «' . $dName . '» من كل السنين'];
    header('Location: ' . BASE_URL . 'pages/employees.php');
    exit;
}

// =====================================================
// 📅 نسخ ملف الموظف لسنة دراسية («كوبي») — عودة أستاذ ترك من سنين بلا إعادة إدخال:
// ينسخ راتبه وعلاواته من آخر سنة اشتغل فيها إلى السنة المختارة فيرجع يظهر فيها.
// الدرجات لا تُمَسّ أبداً (قاعدة: لا إعادة بناء درجات تلقائية) — المستخدم يعدّلها من صفحة الدرجات إذا لزم.
// =====================================================
if ($action === 'copy_year' && $id > 0) {
    requireWriteAction();
    $cq = $db->prepare("SELECT * FROM employees WHERE id = ? AND school_id = ? AND is_deleted = 0");
    $cq->execute([$id, currentSchoolId()]);
    $cEmp = $cq->fetch(PDO::FETCH_ASSOC);
    if (!$cEmp) {
        $_SESSION['flash_error'] = 'Employé introuvable / الموظف غير موجود في هذه المدرسة';
        header('Location: ' . BASE_URL . 'pages/employees.php');
        exit;
    }
    $cName = trim($cEmp['first_name_ar'] . ' ' . $cEmp['last_name_ar']) ?: trim($cEmp['first_name_fr'] . ' ' . $cEmp['last_name_fr']);
    // السنين اللي عنده فيها رواتب فعلية (غير صفرية) — الأحدث أولاً؛ الأحدث = مصدر النسخ
    $hy = $db->prepare("SELECT DISTINCT school_year FROM monthly_salaries
                        WHERE employee_id = ? AND school_year IS NOT NULL
                          AND (base_plus_echelon_lbp > 0 OR net_salary_lbp > 0 OR total_due_lbp > 0)
                        ORDER BY school_year DESC");
    $hy->execute([$id]);
    $haveYears = $hy->fetchAll(PDO::FETCH_COLUMN);
    $srcSY = $haveYears[0] ?? null;
    $hasConfig = ($cEmp['employee_type'] === 'enseignant_titulaire')
              || (float)$cEmp['base_salary_usd'] > 0
              || (float)($cEmp['contract_salary_lbp'] ?? 0) > 0;

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $target = trim($_POST['target_year'] ?? '');
        if (!preg_match('/^(\d{4})-(\d{4})$/', $target, $tm) || (int)$tm[2] !== (int)$tm[1] + 1) {
            $_SESSION['flash_error'] = 'اختر سنة دراسية صحيحة';
        } elseif (in_array($target, $haveYears, true)) {
            $_SESSION['flash_error'] = "ملف $cName موجود أصلاً بسنة $target (إله رواتب فيها) — ما في شي لينتسخ.";
        } elseif (!$srcSY && !$hasConfig) {
            $_SESSION['flash_error'] = 'لا يوجد أي سنة رواتب سابقة بملفه ولا إعداد راتب — جهّز راتبه من تبويب «مالي» أولاً.';
        } else {
            [$ty1, $ty2] = [(int)$tm[1], (int)$tm[2]];
            $targetStart = $tm[1] . '-10-01';
            // (١) تواريخ التّرك القديمة تخفيه عن السنة الهدف → رجّعه «فاعلاً» واحفظ القديم بالملاحظات
            // 🚪 (2026-09-18) «الترك من الكل» هو الذي يخفيه؛ عند الرجوع تُمسح التواريخ الأربعة وتُحفظ بالملاحظات
            $leftMin = leftDateOf($cEmp) ?: '9999-12-31';
            $reactivated = false;
            if ($leftMin !== '9999-12-31' && $leftMin < $targetStart) {
                $oldLefts = 'الكل: ' . ($cEmp['left_date_all'] ?: '—') . ' · ضمان: ' . ($cEmp['left_date_cnss'] ?: '—') . ' · مالية: ' . ($cEmp['left_date_finance'] ?: '—') . ' · صندوق: ' . ($cEmp['left_date_eoc'] ?: '—');
                $noteLine = "↩️ عاد للعمل بسنة $target (نُسخ ملفه بتاريخ " . date('Y-m-d') . ") — تواريخ التّرك السابقة: $oldLefts";
                $db->prepare("UPDATE employees SET left_date_all = NULL, left_date_cnss = NULL, left_date_finance = NULL, left_date_eoc = NULL,
                              status = 'actif', notes = TRIM(CONCAT(COALESCE(notes,''), '\n', ?)) WHERE id = ?")
                   ->execute([$noteLine, $id]);
                $reactivated = true;
            }
            // (٢) علاواته (أجر إضافي/مكافأة/نقل) من سنة المصدر → السنة الهدف (idempotent — لا يكرّر الموجود)
            $bonusCopied = 0;
            if ($srcSY) {
                $bsel = $db->prepare("SELECT * FROM employee_bonuses WHERE employee_id = ? AND school_year = ? AND is_active = 1");
                $bsel->execute([$id, $srcSY]);
                $bchk = $db->prepare("SELECT 1 FROM employee_bonuses WHERE employee_id = ? AND school_year = ? AND bonus_type = ? AND period_number = ? LIMIT 1");
                $bins = $db->prepare("INSERT INTO employee_bonuses (employee_id,bonus_type,period_number,school_year,amount,value_type,currency,start_month,end_month,is_active)
                                      VALUES (?,?,?,?,?,?,?,?,?,1)");
                foreach ($bsel->fetchAll(PDO::FETCH_ASSOC) as $b) {
                    $bchk->execute([$id, $target, $b['bonus_type'], $b['period_number']]);
                    if ($bchk->fetchColumn()) continue;
                    if (bonusDuplicateExists($db, (int)$id, $target, $b)) continue; // 🛡️ (2026-09-04) لا نسبة مكرّرة بالسنة الهدف
                    if ((float)$b['amount'] <= 0) continue; // بند بصفر بلا معنى — لا يُنسخ
                    $bins->execute([$id, $b['bonus_type'], $b['period_number'], $target, $b['amount'], $b['value_type'] ?? 'amount', $b['currency'], $b['start_month'], $b['end_month']]);
                    $bonusCopied++;
                }
            }
            // (٣) رواتب السنة الهدف
            $rowsCopied = 0;
            $months = paidMonthsFor($cEmp, $ty1, $ty2); // 📆 (2026-09-28) الفترة المدفوعة من ملفه (من شهر ← إلى شهر)
            if (!$hasConfig && $srcSY) {
                // المنقول بلا إعداد: انسخ صفوفه المخزّنة شهراً بشهر من سنة المصدر (نفس مسار فتح السنة)
                $pbm = $db->prepare("SELECT * FROM monthly_salaries WHERE employee_id = ? AND school_year = ? AND month = ?
                                     AND COALESCE(is_indemnity_month,0) = 0 AND net_salary_lbp > 0 LIMIT 1");
                $fb = $db->prepare("SELECT * FROM monthly_salaries WHERE employee_id = ? AND school_year = ? AND net_salary_lbp > 0
                                    AND COALESCE(is_indemnity_month,0) = 0 ORDER BY year DESC, month DESC LIMIT 1");
                $fb->execute([$id, $srcSY]);
                $fallback = $fb->fetch(PDO::FETCH_ASSOC);
                foreach ($months as [$m, $y]) {
                    $pbm->execute([$id, $srcSY, $m]);
                    $src = $pbm->fetch(PDO::FETCH_ASSOC) ?: $fallback;
                    if (!$src) continue;
                    unset($src['id'], $src['created_at'], $src['updated_at']);
                    $src['month'] = $m; $src['year'] = $y; $src['school_year'] = $target;
                    $src['is_paid'] = 0; $src['paid_date'] = null;
                    $cols = array_keys($src);
                    $colList = '`' . implode('`,`', $cols) . '`';
                    $ph = implode(',', array_fill(0, count($cols), '?'));
                    $updc = [];
                    foreach ($cols as $c) $updc[] = "`$c`=VALUES(`$c`)";
                    try {
                        $db->prepare("INSERT INTO monthly_salaries ($colList) VALUES ($ph) ON DUPLICATE KEY UPDATE " . implode(',', $updc))
                           ->execute(array_values($src));
                        $rowsCopied++;
                    } catch (Exception $e) {}
                }
            }
            // المُعَدّ (ملاك/أساس>0): يُحسب بالقانون الساري لكل أشهر السنة الهدف بدرجته الحالية —
            // وللمنقول بالصفوف: يركّب علاواته المسجّلة على الأشهر المنسوخة (overlayStoredYearBonuses)
            $calcN = recalcEmployeeYear($id, $target);
            logAudit('copy_year', 'employees', $id, null, ['from' => $srcSY, 'to' => $target, 'rows' => $rowsCopied, 'calc' => $calcN, 'bonuses' => $bonusCopied, 'reactivated' => $reactivated]);
            $_SESSION['active_school_year'] = $target; // بدّل السنة المعروضة ليشوف النتيجة فوراً
            $doneN = $hasConfig ? $calcN : $rowsCopied;
            $_SESSION['flash'] = ['type' => 'success', 'msg' =>
                "✅ انتسخ ملف «{$cName}» لسنة $target" . ($srcSY ? " (من آخر سنة عمل فيها: $srcSY)" : '') .
                " — $doneN شهر راتب" . ($bonusCopied ? " + $bonusCopied علاوة" : '') .
                ($reactivated ? '، ورجع «فاعلاً» (تواريخ التّرك القديمة انحفظت بالملاحظات)' : '') .
                '. الدرجات ما تغيّرت — إذا بدّك تعدّلها من صفحة الدرجات. / Dossier copié vers ' . $target];
            header('Location: ' . BASE_URL . 'pages/employees.php?action=edit&id=' . $id);
            exit;
        }
        header('Location: ' . BASE_URL . 'pages/employees.php?action=copy_year&id=' . $id);
        exit;
    }

    // صفحة الاختيار والتأكيد (GET)
    $currentPage = 'employees';
    $pageTitle = 'Copier le dossier vers une année / نسخ الملف لسنة';
    $hideExportToolbar = true;
    $cyC = (int)date('Y'); $cmC = (int)date('n'); $startC = ($cmC >= 10) ? $cyC : $cyC - 1;
    include __DIR__ . '/../includes/header.php';
    ?>
    <div class="card" style="max-width:680px;margin:40px auto;border:2px solid var(--primary)">
        <div class="card-header"><h3>
            <span dir="ltr"><i class="fas fa-copy"></i> Copier le dossier vers une année</span>
            <div style="font-size:0.85em;font-weight:600;opacity:0.9">نسخ ملف الموظف لسنة دراسية</div>
        </h3></div>
        <div class="card-body">
            <p style="font-size:17px;font-weight:800;margin:0 0 10px"><?= e($cName) ?></p>
            <div class="alert alert-info" style="font-size:13px">
                <i class="fas fa-info-circle"></i>
                بينسخ <strong>ملفه كامل</strong> (رواتب كل أشهر السنة + الأجر الإضافي والمكافأة والنقل)
                <?= $srcSY ? 'من آخر سنة اشتغل فيها (<strong>' . e($srcSY) . '</strong>)' : 'حسب إعداد راتبه الحالي' ?>
                للسنة اللي بتختارها، وبيرجع يظهر فيها — بلا ما تعيد إدخال أي معلومة.
                <br>• إذا كان مسجَّل تارك: بيرجع «فاعلاً» وتواريخ التّرك القديمة بتنحفظ بالملاحظات.
                <br>• <strong>الدرجات ما بتتغيّر</strong> — بتضل متل ما هي، وبتعدّلها من صفحة الدرجات إذا لزم.
            </div>
            <?php if ($haveYears): ?>
                <p style="color:var(--gray-500);font-size:12.5px;margin:6px 0">السنين الموجودة أصلاً بملفه: <?= e(implode('، ', $haveYears)) ?></p>
            <?php endif; ?>
            <form method="POST">
                <?= csrfField() ?>
                <div class="form-row cols-2" style="align-items:end">
                    <div class="form-group mb-0">
                        <label class="form-label">Copier vers l'année / انسخ لسنة <span class="req">*</span></label>
                        <select name="target_year" class="form-select" required>
                            <?php for ($yy = $startC + 1; $yy >= 2006; $yy--): $sy = $yy . '-' . ($yy + 1); $exists = in_array($sy, $haveYears, true); ?>
                                <option value="<?= $sy ?>" <?= $exists ? 'disabled' : '' ?>><?= $sy ?><?= $exists ? ' — موجودة أصلاً ✓' : '' ?></option>
                            <?php endfor; ?>
                        </select>
                    </div>
                    <div class="form-group mb-0 d-flex gap-2">
                        <a href="?action=edit&id=<?= $id ?>" class="btn btn-light"><i class="fas fa-arrow-left"></i> رجوع / Retour</a>
                        <button type="submit" class="btn btn-primary" onclick="return confirm('نسخ ملف «<?= e($cName) ?>» للسنة المختارة؟')">
                            <i class="fas fa-copy"></i> انسخ الملف / Copier
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>
    <?php
    include __DIR__ . '/../includes/footer.php';
    exit;
}

// =====================================================
// Read flash
// =====================================================
if (!empty($_SESSION['flash'])) {
    $message = $_SESSION['flash']['msg'];
    $messageType = $_SESSION['flash']['type'];
    unset($_SESSION['flash']);
}

// =====================================================
// View routing
// =====================================================
if ($action === 'card' && $id > 0) { // 🗂️ v2026 بطاقة الدرج (جزء HTML بلا هيدر): الكبس على سطر اللائحة يفتح درجاً بـ4 أرقام + روابط بدل مغادرة الصفحة
    $st = $db->prepare("SELECT * FROM employees WHERE id = ? AND is_deleted = 0" . schoolScopeSql()); $st->execute([$id]); $c = $st->fetch();
    if (!$c) { http_response_code(404); echo '<div class="alert alert-warning">—</div>'; exit; }
    $ls = $db->prepare("SELECT * FROM monthly_salaries WHERE employee_id = ? AND is_calculated = 1 AND (year < ? OR (year = ? AND month <= ?)) ORDER BY year DESC, month DESC LIMIT 1"); $ls->execute([$id, (int)date('Y'), (int)date('Y'), (int)date('n')]); $ls = $ls->fetch(); // آخر شهر محسوب حتى اليوم (السنة تُحسب دفعة واحدة مسبقاً)
    if (!$ls) { $ls = $db->prepare("SELECT * FROM monthly_salaries WHERE employee_id = ? AND is_calculated = 1 ORDER BY year, month LIMIT 1"); $ls->execute([$id]); $ls = $ls->fetch(); }
    $stI = employeeStatusLabel($c['status']); $B = BASE_URL;
    $kv = fn($l, $v) => '<div class="dr-kv"><span>' . $l . '</span><b>' . $v . '</b></div>';
    echo '<div class="dr-card">';
    echo '<div class="dr-top">' . empAvatar($c, 'ic2', 56) . '<div><b>' . e(empFullNameFr($c)) . '</b><div class="mp-sub">' . e(empFullNameAr($c)) . '</div><small>' . e($c['employee_code']) . ' · ' . e(schoolNameById($c['school_id'])) . '</small></div></div>';
    if ($ls) echo '<div class="dr-nums"><div><small>' . e(monthName((int)$ls['month'])) . ' ' . (int)$ls['year'] . ' · Base + échelon</small><b>' . money((int)$ls['base_plus_echelon_lbp'], rowRate($ls)) . '</b></div><div><small>Net / الصافي</small><b>' . money((int)$ls['net_salary_lbp'], rowRate($ls)) . '</b></div><div><small>CNSS / الضمان</small><b>' . money((int)$ls['cnss_amount_lbp'], rowRate($ls)) . '</b></div><div><small>Total dû / المتوجب</small><b>' . money((int)$ls['total_due_lbp'], rowRate($ls)) . '</b></div></div>';
    else echo '<div class="mp-ok" style="margin:10px 0">Aucun salaire calculé / ما في راتب محسوب بعد</div>';
    echo '<div class="dr-kvs">' . $kv('Type / النوع', e(employeeTypeLabel($c['employee_type']))) . $kv('Échelon / الدرجة', e(gradeDisplay($c))) . $kv('Embauche / الدخول', e(formatDate(shownHireDate($c)))) . $kv('Statut / الحالة', '<span class="badge badge-' . $stI['badge'] . '">' . e($stI['label']) . '</span>')
        . $kv('Tél. / الهاتف', e(trim((string)$c['phone1'] . ' ' . (string)$c['phone2']) ?: '—')) . $kv('N° CNSS / الضمان', e(trim((string)$c['nssf_number']) ?: '—')) . $kv('N° Finances / المالية', e(trim((string)$c['finance_ministry_number']) ?: '—')) . '</div>';
    echo '<div class="dr-links">';
    if (canEdit()) echo '<a class="btn btn-sm btn-light" href="' . $B . 'pages/employees.php?action=edit&id=' . $id . '"><i class="fas fa-pen"></i> Modifier / تعديل الملف</a>';
    if (viewerCanSeePage('monthly_payroll.php')) echo '<a class="btn btn-sm btn-light" href="' . $B . 'pages/monthly_payroll.php?employee_id=' . $id . '"><i class="fas fa-money-check"></i> Bulletin / القسيمة</a>';
    if (viewerCanSeePage('annual_slip.php')) echo '<a class="btn btn-sm btn-light" href="' . $B . 'pages/annual_slip.php?employee_id=' . $id . '"><i class="fas fa-calendar"></i> Fiche annuelle / البطاقة السنوية</a>';
    if (viewerCanSeePage('attestations.php')) echo '<a class="btn btn-sm btn-light" href="' . $B . 'pages/attestations.php?dossier=1&employee_id=' . $id . '"><i class="fas fa-folder-open"></i> Dossier / الملف والإفادات</a>';
    echo '<a class="btn btn-sm btn-light" href="' . $B . 'pages/employee_full_history.php?employee_id=' . $id . '"><i class="fas fa-clock-rotate-left"></i> Historique / التاريخ</a></div></div>';
    exit;
}

if ($action === 'list') {
    $pageTitle = 'Employés & Enseignants / الموظفون والأساتذة';
    include __DIR__ . '/../includes/header.php';
    
    // ☑️ (2026-09-25) خانات تشييك: المشيّكة فقط تبيّن، ولا واحدة ⇒ لا أحد (المصدر الواحد empTypeSelection)
    $typeState = empTypeSelection($_GET, 'type');
    $typeFilter = (!$typeState['all'] && count($typeState['sel']) === 1) ? $typeState['sel'][0] : '';
    $statusFilter = $_GET['status'] ?? 'actif';
    $search = $_GET['q'] ?? '';
    
    $sql = "SELECT * FROM employees WHERE is_deleted = 0" . schoolScopeSql();
    $params = [];
    $sql .= empTypeSqlFrom($db, $typeState, ''); // ☑️ الفئات المشيّكة
    if ($statusFilter) { $sql .= " AND status = ?"; $params[] = $statusFilter; }
    if ($search) {
        // 📞 (2026-09-21) البحث يشمل رقم الهاتف (بالأرقام فقط: 08-506827 = 08506827 = 506827)
        $sDigits = preg_replace('/\D/', '', $search); $sDlike = $sDigits !== '' ? "%$sDigits%" : "\0";
        $sql .= " AND (first_name_fr LIKE ? OR last_name_fr LIKE ? OR first_name_ar LIKE ? OR last_name_ar LIKE ? OR employee_code LIKE ?
                       OR REPLACE(REPLACE(REPLACE(COALESCE(phone1,''),'-',''),' ',''),'/','') LIKE ? OR REPLACE(REPLACE(REPLACE(COALESCE(phone2,''),'-',''),' ',''),'/','') LIKE ?)";
        $like = "%$search%";
        array_push($params, $like, $like, $like, $like, $like, $sDlike, $sDlike);
    }
    // فلترة حسب السنة الدراسية المختارة من الأعلى:
    //  «كل السنين» = الكل؛ سنة محددة = مَن إلهم رواتب فعلية بتلك السنة، **بالإضافة إلى الأساتذة الجدد
    //  بلا أي راتب فعلي بعد** (المُنشَؤون حديثاً) ليظهروا باللائحة فيتمكّن المستخدم من إيجادهم وإعداد رواتبهم.
    $activeSY = activeSchoolYear();
    if ($activeSY !== 'all') {
        // يظهر في سنة محدّدة: (أ) مَن له راتب فعلي بتلك السنة، أو (ب) أستاذ **معيَّن حديثاً**
        // (سنة التعيين ضمن السنة المختارة أو بعدها) بلا راتب فعلي بعد — ليُعِدّ المستخدم راتبه.
        // شرط سنة التعيين يمنع ظهور **الأساتذة القدامى** الذين تركوا من زمان ورواتبهم صفر
        // (بلا تاريخ ترك مسجَّل) كأنهم «جدد» في كل سنة. القديم بلا راتب لا يظهر إلا في «كل السنين».
        $syStart = substr($activeSY, 0, 4) . '-01-01';
        // 🔴 قاعدة التارك (لا تُغيَّر): مَن عمل ولو شهراً واحداً في السنة يبقى اسمه فيها —
        // يُخفى فقط من السنين التي تبدأ **بعد** تاريخ تركه (نفس مبدأ yearEmploymentFilter).
        // (مثال: ترك 30-9-2026 → يظهر في 2025-2026 كاملة ويختفي من 2026-2027 التي تبدأ 1-10-2026.)
        $sql .= " AND (
                id IN (SELECT employee_id FROM monthly_salaries WHERE school_year = ? AND (base_plus_echelon_lbp > 0 OR net_salary_lbp > 0 OR total_due_lbp > 0))
                OR (id NOT IN (SELECT employee_id FROM monthly_salaries WHERE base_plus_echelon_lbp > 0 OR net_salary_lbp > 0 OR total_due_lbp > 0) AND hire_date >= ?)
            )
            AND " . leftDateSql() . " >= ?"; // 🚪 الترك من الكل وحده يخفي الاسم (2026-09-18)
        $params[] = $activeSY;
        $params[] = $syStart;
        $params[] = substr($activeSY, 0, 4) . '-10-01'; // بداية السنة الدراسية (تشرين الأول)
    }
    $sql .= " ORDER BY FIELD(employee_type,'enseignant_titulaire','enseignant_contractuel','employe'), REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(COALESCE(NULLIF(first_name_ar,''),first_name_fr),'أ','ا'),'إ','ا'),'آ','ا'),'ى','ي'),'ة','ه'), REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(COALESCE(NULLIF(last_name_ar,''),last_name_fr),'أ','ا'),'إ','ا'),'آ','ا'),'ى','ي'),'ة','ه'), id";

    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    $employees = $stmt->fetchAll();
    ?>
    
    <?php if ($message): ?>
        <div class="alert alert-<?= $messageType ?>"><?= e($message) ?></div>
    <?php endif; ?>
    
    <div class="card">
        <div class="card-header">
            <?php $syLbl = (activeSchoolYear() === 'all') ? (($_SESSION['lang'] ?? 'fr') === 'ar' ? 'كل السنين' : 'Toutes années') : activeSchoolYear(); ?>
            <h3>
                <span dir="ltr"><i class="fas fa-users"></i> Liste des employés (<?= count($employees) ?>) — <?= e(currentSchoolName()) ?> — <span style="color:var(--primary)"><i class="fas fa-calendar-alt"></i> <?= e($syLbl) ?></span></span>
                <div style="font-size:0.85em;font-weight:600;opacity:0.9">لائحة الموظفين والأساتذة</div>
            </h3>
            <div class="d-flex gap-2 no-print">
                <?php /* 🧹 زرّ «طباعة» أُزيل — مكرّر مع شريط التصدير فوق (قاعدة المستخدم: لا أزرار مكرّرة) */ ?>
                <?php if (!isAllSchools()): ?>
                <a href="?action=new" class="btn btn-primary"><i class="fas fa-plus"></i> Nouveau / جديد</a>
                <?php endif; ?>
            </div>
        </div>
        <div class="card-body">
            <form method="GET" class="form-row cols-4 mb-4 emp-filter-row">
                <div class="form-group mb-0 emp-search-big"><?php /* 🔍📐 (2026-11-05 «محل ما فتّش عن اسم الأستاذ خلّيها هيدي الخانة تكون واضحة أكتر حتى شوفها دغري») خانة كبيرة بإطار أزرق على عرض الصفّ */ ?>
                    <label class="form-label"><i class="fas fa-magnifying-glass"></i> Rechercher un enseignant / employé · فتّش عن أستاذ أو موظف</label><?php /* ☑️📐 (2026-09-27) تسمية كباقي الخانات — الصفّ مرصوف */ ?>
                    <div id="empSearchBox" style="position:relative">
                        <input type="text" name="q" id="empSearchInput" class="form-control" placeholder="🔍 Nom ou téléphone / اكتب أوّل حرف من الاسم أو رقم الهاتف..." value="<?= e($search) ?>" autocomplete="off">
                        <div id="empSearchPanel" style="display:none;position:absolute;top:calc(100% + 4px);left:0;right:0;background:#fff;border:1px solid var(--gray-200,#e2e8f0);border-radius:10px;box-shadow:0 10px 30px rgba(15,23,42,.12);max-height:380px;overflow:auto;z-index:60;text-align:right"></div>
                    </div>
                    <script>
                    // 🔍📞 (2026-09-21 «بس حط أوّل حرف تبيّن أسماء اللي بأوّل هيدا الحرف وأنا بختار أو بكمّل كتابة الاسم أو تفتيش برقم التلفون»)
                    (function () {
                        var inp = document.getElementById('empSearchInput'), panel = document.getElementById('empSearchPanel'), box = document.getElementById('empSearchBox');
                        if (!inp) return;
                        var timer = null, items = [], sel = -1;
                        function esc(s) { return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); }
                        function close() { panel.style.display = 'none'; sel = -1; }
                        function paint() { panel.querySelectorAll('.gs-item').forEach(function (a, i) { a.style.background = i === sel ? 'var(--gray-100,#f1f5f9)' : ''; }); }
                        function render(emps) {
                            items = emps; sel = -1;
                            var h = '';
                            if (emps.length) {
                                h += '<div class="gs-sec"><i class="fas fa-users"></i> Enseignants & employés / الأساتذة والموظفون — اختر أو كمّل الكتابة</div>';
                                emps.forEach(function (r, i) {
                                    h += '<a class="gs-item" data-i="' + i + '" href="<?= BASE_URL ?>pages/employees.php?action=edit&id=' + r.id + '">'
                                       + '<i class="fas fa-user"></i><span>' + esc(r.ar || r.fr) + (r.fr && r.ar ? ' / ' + esc(r.fr) : '')
                                       + '<small>' + esc((r.code ? r.code + ' — ' : '') + (r.phone ? '📞 ' + r.phone + ' — ' : '') + (r.school || '')) + '</small></span></a>';
                                });
                            } else h = '<div class="gs-empty">Aucun résultat / لا نتائج</div>';
                            panel.innerHTML = h; panel.style.display = 'block';
                        }
                        inp.addEventListener('input', function () {
                            var q = inp.value.trim(); clearTimeout(timer);
                            if (q.length < 1) { close(); return; }
                            timer = setTimeout(function () {
                                fetch('<?= BASE_URL ?>ajax_search.php?q=' + encodeURIComponent(q), { credentials: 'same-origin' })
                                    .then(function (r) { return r.json(); }).then(render).catch(function () { render([]); });
                            }, 120);
                        });
                        inp.addEventListener('focus', function () { if (inp.value.trim().length >= 1) inp.dispatchEvent(new Event('input')); });
                        inp.addEventListener('keydown', function (e) {
                            if (panel.style.display === 'none') return;
                            if (e.key === 'ArrowDown') { e.preventDefault(); sel = Math.min(items.length - 1, sel + 1); paint(); }
                            else if (e.key === 'ArrowUp') { e.preventDefault(); sel = Math.max(-1, sel - 1); paint(); }
                            else if (e.key === 'Enter' && sel >= 0 && items[sel]) { e.preventDefault(); window.location = '<?= BASE_URL ?>pages/employees.php?action=edit&id=' + items[sel].id; }
                            else if (e.key === 'Escape') close();
                        });
                        document.addEventListener('click', function (e) { if (!box.contains(e.target)) close(); });
                    })();
                    </script>
                </div>
                <?= empTypeCheckboxes($typeState, false, 'type') /* ☑️ (2026-09-25) خانات تشييك: المشيّكة فقط تبيّن */ ?>
                <div class="form-group mb-0">
                    <label class="form-label"><i class="fas fa-toggle-on"></i> Statut / الحالة</label>
                    <select name="status" class="form-select">
                        <option value="">Tous statuts / كل الحالات</option>
                        <option value="actif" <?= $statusFilter === 'actif' ? 'selected' : '' ?>>Actif / نشط</option>
                        <option value="suspendu" <?= $statusFilter === 'suspendu' ? 'selected' : '' ?>>Suspendu / متوقف</option>
                        <option value="retraite" <?= $statusFilter === 'retraite' ? 'selected' : '' ?>>Retraité / متقاعد</option>
                        <option value="demissionne" <?= $statusFilter === 'demissionne' ? 'selected' : '' ?>>Démissionné / مستقيل</option>
                    </select>
                </div>
                <div class="form-group mb-0">
                    <button type="submit" class="btn btn-light w-100"><i class="fas fa-filter"></i> Filtrer / تصفية</button>
                </div>
            </form>
            
            <?php if (empty($employees)): ?>
                <div class="empty-state">
                    <i class="fas fa-users"></i>
                    <h4>
                        <span dir="ltr">Aucun employé trouvé</span>
                        <div style="font-size:0.85em;font-weight:600;opacity:0.9">لا يوجد موظفون</div>
                    </h4>
                    <p>Commencez par ajouter votre premier employé / ابدأ بإضافة أول موظف</p>
                    <a href="?action=new" class="btn btn-primary mt-3">
                        <i class="fas fa-plus"></i> Nouveau / جديد
                    </a>
                </div>
            <?php else: ?>
                <?php /* 🌍 (2026-10-10 «اعمول حسب معرفتك» — نفس ترتيب الرواتب الشهرية): تصفية فورية فوق الجدول + سطر الموظف: دائرة بحرفين، الاسم كبير،
                         وتحته الرمز·المدرسة·الهاتف بسطر واحد + قائمة ⋮ بدل 3 كبسات (تعديل/الراتب/الملف الكامل/التاريخ/حذف). الاستعلام والفلاتر لم تتغيّر. */ ?>
                <div class="mp-tool no-print" style="margin-top:4px">
                    <label class="mp-ck-all no-print" title="Tout sélectionner / اختيار الكل"><input type="checkbox" id="mpCkAll"></label>
                    <input type="search" id="empQuick" class="form-control" placeholder="⚡ Filtrer la liste / صفّي اللائحة فوراً: اسم، رمز، مدرسة، هاتف، درجة…" autocomplete="off">
                    <span class="mp-count" id="empQuickCount"></span>
                </div>
                <div class="table-wrapper">
                    <table class="table mp-table">
                        <thead>
                            <tr>
                                <th>Employé / الموظف<small class="mp-th-sub">Code · École · Tél. / الرمز · المدرسة · الهاتف</small></th>
                                <th>Type / النوع<small class="mp-th-sub">Fonction / الوظيفة</small></th>
                                <th>Échelon / الدرجة</th>
                                <th>Embauche / الدخول</th>
                                <th>Statut / الحالة</th>
                                <th class="no-print"></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php $avC = ['ic2','ic4','ic5','ic6','ic1','ic3']; $incSy = activeSchoolYear() === 'all' ? currentSchoolYear() : activeSchoolYear();
                            foreach ($employees as $i => $emp):
                                $statusInfo = employeeStatusLabel($emp['status']);
                                $nFr = trim($emp['first_name_fr'] . ' ' . $emp['last_name_fr']); $nAr = trim((string)$emp['first_name_ar'] . ' ' . (string)$emp['last_name_ar']);
                                $ini = mb_strtoupper(mb_substr(trim((string)$emp['first_name_fr']), 0, 1) . mb_substr(trim((string)$emp['last_name_fr']), 0, 1));
                                $schN = schoolNameById($emp['school_id']);
                                $incB = empBadges($emp, $db, $incSy);
                                $q = mb_strtolower($nFr . ' ' . $nAr . ' ' . $emp['employee_code'] . ' ' . $schN . ' ' . $emp['phone1'] . ' ' . $emp['phone2'] . ' ' . employeeTypeLabel($emp['employee_type']) . ' ' . gradeDisplay($emp) . ' ' . $statusInfo['label'] . ' ' . strip_tags($incB));
                            ?>
                                <tr class="mp-row" data-q="<?= e($q) ?>" data-url="?action=edit&id=<?= (int)$emp['id'] ?>" data-id="<?= (int)$emp['id'] ?>" data-name="<?= e($nFr) ?>" data-sub="<?= e($emp['employee_code'] . ' · ' . $schN) ?>">
                                    <td>
                                        <div class="mp-emp"><label class="mp-ck-w no-print" title="Sélectionner / اختيار"><input type="checkbox" class="mp-ck" value="<?= (int)$emp['id'] ?>"></label><?= empAvatar($emp, $avC[$i % 6]) ?>
                                            <span><b><?= e($nFr) ?></b><?php if ($nAr !== ''): ?> <span class="mp-sub" style="display:inline"><?= e($nAr) ?></span><?php endif; ?><?= $incB ?>
                                                <small><strong><?= e($emp['employee_code']) ?></strong><?= isAllSchools() ? ' · ' . e($schN) : '' ?><?= trim((string)$emp['phone1']) !== '' ? ' · 📞 ' . e($emp['phone1']) : '' ?></small></span></div>
                                    </td>
                                    <td>
                                        <span class="badge badge-<?= $emp['employee_type'] === 'enseignant_titulaire' ? 'gold' : ($emp['employee_type'] === 'enseignant_contractuel' ? 'info' : 'secondary') ?>"><?= e(employeeTypeLabel($emp['employee_type'])) ?></span>
                                        <?php if ($emp['employee_type'] === 'employe' && trim((string)($emp['job_title'] ?? '')) !== ''): ?><small class="mp-sub"><?= e(jobTitleLabel($emp['job_title'], 'ar')) ?></small><?php endif; ?>
                                    </td>
                                    <td><strong><?= e(gradeDisplay($emp)) ?></strong></td>
                                    <td><?= formatDate(shownHireDate($emp)) ?></td>
                                    <td><span class="badge badge-<?= $statusInfo['badge'] ?>"><?= e($statusInfo['label']) ?></span></td>
                                    <td class="no-print mp-act">
                                        <div class="mp-menu">
                                            <button type="button" class="btn btn-sm btn-light mp-dots" title="Actions / إجراءات" aria-label="Actions">⋮</button>
                                            <div class="mp-menu-list">
                                                <a href="?action=edit&id=<?= (int)$emp['id'] ?>"><i class="fas fa-pen"></i> Modifier le dossier / تعديل الملف</a>
                                                <?php if (viewerCanSeePage('monthly_payroll.php')): ?><a href="<?= BASE_URL ?>pages/monthly_payroll.php?employee_id=<?= (int)$emp['id'] ?>"><i class="fas fa-money-check"></i> Bulletin de paie / قسيمة الراتب</a><?php endif; ?>
                                                <?php if (viewerCanSeePage('attestations.php')): ?><a href="<?= BASE_URL ?>pages/attestations.php?dossier=1&employee_id=<?= (int)$emp['id'] ?>"><i class="fas fa-folder-open"></i> Dossier complet / الملف الكامل والإفادات</a>
                                                <a href="<?= BASE_URL ?>pages/employee_fiche.php?employee_id=<?= (int)$emp['id'] ?>"><i class="fas fa-id-card"></i> Fiche A4 / بطاقة الأستاذ A4</a><?php endif; ?>
                                                <a href="<?= BASE_URL ?>pages/employee_full_history.php?employee_id=<?= (int)$emp['id'] ?>"><i class="fas fa-clock-rotate-left"></i> Historique / التاريخ الكامل</a>
                                                <?php if (!isAllSchools()): ?><a href="?action=delete&id=<?= (int)$emp['id'] ?>" style="color:#b91c1c"><i class="fas fa-trash"></i> Supprimer / حذف (مع تأكيد)</a><?php endif; ?>
                                            </div>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <script>
                (function () {
                    var rows = Array.prototype.slice.call(document.querySelectorAll('tr.mp-row')), inp = document.getElementById('empQuick'), cnt = document.getElementById('empQuickCount');
                    function filter() { var q = (inp.value || '').trim().toLowerCase(), n = 0; rows.forEach(function (tr) { var ok = !q || (window.msaNz || (window.msaNz = function (s) { s = String(s || '').toLowerCase(); try { s = s.normalize('NFD').replace(/[\u0300-\u036f]/g, ''); } catch (e) {} return s; }))(tr.getAttribute('data-q')).indexOf((window.msaNz || (window.msaNz = function (s) { s = String(s || '').toLowerCase(); try { s = s.normalize('NFD').replace(/[\u0300-\u036f]/g, ''); } catch (e) {} return s; }))(q)) !== -1; tr.style.display = ok ? '' : 'none'; if (ok) n++; }); cnt.textContent = q ? (n + ' / ' + rows.length) : rows.length + ' employés / موظفاً'; }
                    function filterE() { filter(); var n = rows.filter(function (tr) { return tr.style.display !== 'none'; }).length; if (window.msaFilterEmpty) msaFilterEmpty(inp, n); }
                    inp.addEventListener('input', filterE); filterE();
                    document.addEventListener('DOMContentLoaded', function () { if (window.msaBulk) msaBulk({ actions: [
                        { label: 'Bulletins du mois / قسائم المختارين (<?= e(monthName((int)date('n'))) ?>)', icon: 'fa-print', cls: 'btn-primary', href: function (ids) { return '<?= BASE_URL ?>pages/monthly_payroll.php?action=print_all&month=<?= (int)date('n') ?>&year=<?= (int)date('Y') ?>&ids=' + ids; } }<?php if (!isAllSchools() && canEdit() && viewerCanSeePage('monthly_payroll.php')): ?>,
                        { label: 'Calculer le mois / احتساب المختارين', icon: 'fa-calculator', cls: 'btn-gold', confirm: 'احتساب رواتب {n} موظف لشهر <?= e(monthName((int)date('n'), 'ar')) ?>؟', href: function (ids) { return '<?= BASE_URL ?>pages/monthly_payroll.php?action=calc_all&month=<?= (int)date('n') ?>&year=<?= (int)date('Y') ?>&ids=' + ids; } }<?php endif; ?>
                    ] }); });
                    document.addEventListener('click', function (e) {
                        var d = e.target.closest('.mp-dots');
                        document.querySelectorAll('.mp-menu.open').forEach(function (m) { if (!d || m !== d.parentElement) m.classList.remove('open'); });
                        if (d) { e.preventDefault(); e.stopPropagation(); d.parentElement.classList.toggle('open'); }
                    });
                    rows.forEach(function (tr) { tr.addEventListener('click', function (e) { if (e.target.closest('a, button, input, label, .mp-menu')) return;
                        if (window.msaDrawer) msaDrawer.open({ name: tr.getAttribute('data-name'), sub: tr.getAttribute('data-sub'), href: tr.getAttribute('data-url'), url: '?action=card&id=' + tr.getAttribute('data-id') });
                        else window.location = tr.getAttribute('data-url'); }); });
                })();
                </script>
            <?php endif; ?>
        </div>
    </div>
    
    <?php
    include __DIR__ . '/../includes/footer.php';
    exit;
}

// =====================================================
// New / Edit Form
// =====================================================
$employee = [
    'id' => 0, 'employee_code' => '', 'employee_type' => 'enseignant_titulaire',
    'first_name_ar' => '', 'first_name_fr' => '', 'father_name_ar' => '', 'father_name_fr' => '',
    'last_name_ar' => '', 'last_name_fr' => '', 'mother_first_name' => '', 'mother_last_name' => '',
    'mother_first_name_fr' => '', 'mother_last_name_fr' => '', 'mother_birth_date' => '',
    'nationality' => 'lebanese', 'gender' => '', 'birth_date' => '', 'birth_place' => '',
    'civil_registry_number' => '', 'civil_registry_place' => '',
    'social_status' => 'celibataire', 'spouse_works' => 0, 'number_of_children' => 0,
    'gouvernorat' => '', 'district' => '', 'ville' => '', 'quartier' => '', 'rue' => '',
    'immeuble' => '', 'etage' => '', 'phone1' => '', 'phone2' => '', 'email' => '',
    'diploma' => 'ijaza_jamiya', 'specialization' => '', 'subjects_taught' => '', 'niveau_scolaire' => '', 'classes_taught' => '', 'job_title' => '',
    'hire_date' => '', 'display_hire_date' => '', 'titularization_date' => '', 'tenure_confirmation_date' => '', 'starting_grade' => 1, 'current_grade' => 1,
    'days_per_week' => 5, 'hours_per_week' => 18, 'status' => 'actif',
    'nssf_number' => '', 'finance_ministry_number' => '', 'caisse_number' => '', 'eoc_certificate_id' => null, 'eoc_category_id' => null, 'eoc_phase_id' => null, 'eoc_trainee' => 0, 'eoc_contribution' => 0,
    'salary_input_mode' => 'percent_of_lbp', 'salary_labor_law' => 0, 'base_salary_usd' => 0, 'base_salary_lbp_percent' => 100, 'contract_salary_lbp' => 0,
    'payment_months_per_year' => 12, 'pay_from_month' => 10, 'pay_to_month' => 9, 'has_13th_month' => 0, 'm13_include_extra' => 1, 'm13_include_aide' => 1, // 📆 12 = ت1 ← أيلول للجميع (2026-09-20) · 🎁 (2026-10-19) خيارا شهر التعويض مشغَّلان افتراضياً
    'tax_subject' => 1, 'apply_family_deduction' => 1, 'tax_includes_echelon' => 1, 'tax_includes_extra' => 1, 'tax_includes_prime_aide' => 1,
    'cnss_subject' => 1, 'cnss_includes_echelon' => 1, 'cnss_includes_extra' => 1, 'cnss_includes_prime_aide' => 1,
    'eoc_subject' => 1, 'eoc_includes_echelon' => 1, 'eoc_includes_extra' => 0, 'eoc_includes_prime_aide' => 0, 'eoc_half_salary_year' => null,
    'family_allowance_spouse_lbp' => 0, 'family_allowance_children_lbp' => 0, 'family_allowance_per_child_lbp' => null, 'family_allowance_spouse_from' => '', 'family_allowance_spouse_to' => '', 'family_allowance_children_from' => '', 'family_allowance_children_to' => '',
    'count_spouse_allowance' => 1, 'count_children_allowance' => 1, 'grant_spouse_addition' => 0, 'grant_children_addition' => 0,
    'transport_daily_amount' => 0, 'transport_daily_currency' => 'LBP', 'transport_days_per_week' => 0, 'transport_weeks' => 4,
    'notes' => ''
];

if ($action === 'edit' && $id > 0) {
    $stmt = $db->prepare("SELECT * FROM employees WHERE id = ? AND school_id = ?");
    $stmt->execute([$id, currentSchoolId()]);
    $found = $stmt->fetch();
    if ($found) {
        $employee = $found;
    } else {
        // موظف غير موجود في هذه المدرسة
        $_SESSION['flash_error'] = 'Employé introuvable dans cette école / الموظف غير موجود في هذه المدرسة';
        header('Location: ' . BASE_URL . 'pages/employees.php');
        exit;
    }
}

$pageTitle = $action === 'new' ? 'Nouvel employé / موظف جديد' : 'Modifier / تعديل: ' . trim($employee['first_name_fr'] . ' ' . $employee['last_name_fr']);

// Get diplomas
$diplomas = diplomaRows();
$exceptionalLaws = exceptionalLaws();

// Get applied exceptional laws for this employee
$appliedLaws = [];
if ($id > 0) {
    $stmt = $db->prepare("SELECT law_reference FROM employee_grade_history WHERE employee_id = ? AND law_reference IS NOT NULL");
    $stmt->execute([$id]);
    $appliedLaws = $stmt->fetchAll(PDO::FETCH_COLUMN);
}

// Get bonuses
$bonuses = ['prime_fixe' => [], 'aide_complementaire' => [], 'transport_complement' => [], 'transport_daily' => []];
if ($id > 0) {
    // (2026-08-29) الحذف صار «إطفاء» (is_active=0) لا محواً — حتى يصفّر البرنامج الرقم من الأشهر المخزّنة
    // (قصة كلاديس الصباغ: إضافي 751م بقي عالقاً بعد حذف سطره). المحرّر يعرض الفعّال فقط.
    $stmt = $db->prepare("SELECT * FROM employee_bonuses WHERE employee_id = ? AND is_active = 1 AND (school_year = ? OR school_year IS NULL)");
    $stmt->execute([$id, activeSchoolYear()]);
    while ($row = $stmt->fetch()) {
        $bonuses[$row['bonus_type']][] = $row;
    }
}

// 🧹 «ها العجقة كلها لشو» (المستخدم 2026-08-01): صفحة تعديل الملف بلا شريط تصدير عام
// (طباعة/Excel/واتساب لفورم تعديل بلا معنى) — الطباعة من الكشف السنوي/القسيمة
$hideExportToolbar = true;

include __DIR__ . '/../includes/header.php';
?>

<?php if ($message): ?>
    <div class="alert alert-<?= $messageType ?>"><?= e($message) ?></div>
<?php endif; ?>
<?php // 🔔 (2026-10-11 مارسيلا داود) أشهر مدفوعة بسنة سابقة حماها المحرّك عند آخر حفظ ⇒ تنبيه دائم مع كبسة التطبيق الصريح
foreach (($id > 0 ? ($_SESSION['msa_paid_pending'][$id] ?? []) : []) as $ppSy => $ppMonths): if (!$ppMonths) continue; ?>
    <div class="alert alert-warning no-print" id="paidPending-<?= e($ppSy) ?>" style="border-right:4px solid #d97706;line-height:1.9">
        <i class="fas fa-lock"></i> <strong>تعديلك ما انطبق على الأشهر المدفوعة لسنة <?= e($ppSy) ?></strong> (<?= count($ppMonths) ?> أشهر): هذه الأشهر مدفوعة بسنة سابقة فالبرنامج يحميها ولا يغيّرها تلقائياً —
        لذلك الكشوف والتقارير لهذه السنة لا تزال على الأرقام القديمة. إذا كان التعديل صحيحاً لهذه السنة أيضاً، اكبس للتطبيق بعد معاينة الأرقام:
        <div style="margin-top:6px;display:flex;gap:8px;flex-wrap:wrap">
            <a class="btn btn-sm btn-warning" href="<?= BASE_URL ?>pages/employees.php?action=apply_paid&id=<?= (int)$id ?>&sy=<?= e($ppSy) ?>"><i class="fas fa-lock-open"></i> معاينة وتطبيق على الأشهر المدفوعة <?= e($ppSy) ?></a>
            <a class="btn btn-sm btn-light" href="<?= BASE_URL ?>pages/employees.php?action=dismiss_paid&id=<?= (int)$id ?>&sy=<?= e($ppSy) ?>">خلّيها على القديم (إخفاء التنبيه)</a>
        </div>
    </div>
<?php endforeach; ?>

<?php
// 🕐 مساج تناقص ساعات التدريس (مرسوم 2601/2018) — يظهر للأستاذ الملاك الذي له تناقص بالسنة المعروضة.
// عرض ومعلومات فقط: لا يغيّر أي راتب ولا خانة «ساعات بالأسبوع».
$hrMsg = null; $hrSy = null; $hrNeeds = false;
if ($id > 0 && ($employee['employee_type'] ?? '') === 'enseignant_titulaire') {
    $hrSy = activeSchoolYear(); if ($hrSy === 'all') $hrSy = currentSchoolYear();
    $hrSchoolName = '';
    try { $hrSchoolName = (string)$db->query("SELECT name_ar FROM schools WHERE id = " . (int)$employee['school_id'])->fetchColumn(); } catch (Exception $e) {}
    $hrMsg = hoursReductionFor($employee, $hrSy, $hrSchoolName);
    hoursReductionEnsureColumns($db);
    $hrNeeds = hoursReductionNeedsDecision($employee, $hrMsg, $hrSy);
}
if ($hrMsg && $hrMsg['reduction'] > 0): ?>
    <div class="alert alert-warning" id="hoursReductionMsg" style="border-right:4px solid #d97706">
        <i class="fas fa-clock"></i>
        <strong>Réduction d'horaire / تناقص ساعات التدريس — سنة <span dir="ltr"><?= e($hrSy) ?></span>:</strong>
        هذا الأستاذ خلال <strong>سنة الخدمة <?= (int)$hrMsg['serviceYear'] ?></strong> بالملاك،
        ويحقّ له تناقص <strong>−<?= (int)$hrMsg['reduction'] ?> ساعات</strong> —
        ساعاته الأسبوعية القانونية <strong><?= (int)$hrMsg['lawHours'] ?></strong> بدل <?= (int)$hrMsg['baseHours'] ?>
        (<?= e($hrMsg['stageLabel']) ?> — الجدول <?= (int)$hrMsg['table'] ?> من المرسوم 2601/2018<?= $hrMsg['assumed'] ? ' — المرحلة افتراضية: حدّد «المرحلة» أو «الصفوف» بملفه للتدقيق' : '' ?>).
        <a href="<?= BASE_URL ?>pages/hours_reduction.php" class="no-print">كل المستحقّين بكل مدرسة ←</a>
        <?php $fmtH = fn($v) => nfc((float)$v, 1, true); if ($hrNeeds): ?>
            <div class="no-print" style="margin-top:8px;padding-top:8px;border-top:1px dashed #d97706">
                <strong><i class="fas fa-bell"></i> قرار مطلوب:</strong> صار عنده تناقص جديد ببداية سنة <span dir="ltr"><?= e($hrSy) ?></span> —
                المسجّل بملفه الآن <strong><?= $fmtH($employee['hours_per_week']) ?></strong> ساعة ملاك / تناقص <strong><?= $fmtH($employee['hours_reduction'] ?? 0) ?></strong>.
                بإذنك يسجّل البرنامج: <strong><?= (int)$hrMsg['lawHours'] ?></strong> ساعة ملاك و<strong>−<?= (int)$hrMsg['reduction'] ?></strong> تناقص (لا يتغيّر أي راتب).
                <div style="margin-top:6px"><?= hoursReductionDecisionButtons($employee, $hrMsg, 'employees.php?action=edit&id=' . (int)$id . '#hoursReductionMsg') ?></div>
            </div>
        <?php elseif (($employee['hours_reduction_later_sy'] ?? '') === $hrSy && abs((float)($employee['hours_reduction'] ?? 0) - $hrMsg['reduction']) > 0.01): ?>
            <div style="margin-top:6px"><span class="badge" style="background:#6b7280;color:#fff">مؤجَّل لسنة <span dir="ltr"><?= e($hrSy) ?></span></span> <small>المسجّل بملفه <?= $fmtH($employee['hours_per_week']) ?> ساعة / تناقص <?= $fmtH($employee['hours_reduction'] ?? 0) ?> — يعود المساج السنة الجاية أو عند تغيّر التناقص.</small></div>
        <?php else: ?>
            <div style="margin-top:6px"><span class="badge badge-success">✓ مسجّل بملفه</span> <small><?= $fmtH($employee['hours_per_week']) ?> ساعة ملاك / تناقص <?= $fmtH($employee['hours_reduction'] ?? 0) ?><?= !empty($employee['hours_reduction_sy']) ? ' (سنة ' . e($employee['hours_reduction_sy']) . ')' : '' ?></small></div>
        <?php endif; ?>
    </div>
<?php endif; ?>

<?php
// 🌍 (2026-10-23 «بدي ملف الأستاذ مرتّب ترتيب عالمي… مش معجق») رأس الملف: صورة/حرفان + الاسم FR وتحته AR + حبوب الحالة
// + زرّ «تعديل» واحد + قائمة «⋮ إجراءات» تجمع الكبسات الستّ + شريط 6 حقائق — كلّه قراءة من الملف نفسه (لا حساب موازٍ).
if ($id > 0):
    $hxTypeFr = ['enseignant_titulaire' => 'Titulaire', 'enseignant_contractuel' => 'Contractuel', 'employe' => 'Employé'][$employee['employee_type']] ?? $employee['employee_type'];
    $hxTypeAr = ['enseignant_titulaire' => 'ملاك', 'enseignant_contractuel' => 'متعاقد', 'employe' => 'موظف'][$employee['employee_type']] ?? '';
    $hxIsTeacher = $employee['employee_type'] !== 'employe';
    $hxStatus = ['actif' => ['Actif', 'نشط', 'ok'], 'suspendu' => ['Suspendu', 'متوقّف', 'warn'], 'retraite' => ['Retraité', 'متقاعد', 'off'], 'demissionne' => ['Démissionné', 'مستقيل', 'off']][$employee['status']] ?? [$employee['status'], '', 'off'];
    $hxSchool = schoolNameById((int)$employee['school_id']);
    // 🏫 (2026-11-05 «لفتح ملف الأستاذ يبقى المدرسة اللي هو فيها مبيّنة بالملف المفتوح») اسم المدرسة FR · AR بارز بالرأس وبالشريط الثابت مع التبويبات
    $hxSchoolFr = schoolNameById((int)$employee['school_id'], 'fr'); $hxSchoolAr = schoolNameById((int)$employee['school_id'], 'ar');
    $hxSchoolBoth = trim($hxSchoolFr) . (($hxSchoolAr !== '' && $hxSchoolAr !== $hxSchoolFr) ? ' · ' . $hxSchoolAr : '');
    $hxNameFr = trim(($employee['first_name_fr'] ?? '') . ' ' . ($employee['last_name_fr'] ?? '')); $hxNameAr = function_exists('empFullNameAr') ? empFullNameAr($employee) : trim(($employee['first_name_ar'] ?? '') . ' ' . ($employee['last_name_ar'] ?? ''));
    $hxIni = mb_strtoupper(mb_substr((string)($employee['first_name_fr'] ?: $employee['first_name_ar']), 0, 1) . mb_substr((string)($employee['last_name_fr'] ?: $employee['last_name_ar']), 0, 1));
    $hxGrade = (float)($employee['current_grade'] ?? 0);
    $hxBase = null; $hxBaseNote = '';
    if ($employee['employee_type'] === 'enseignant_titulaire' && $hxGrade >= 1) { $hxBase = formatLBP(scaleSalaryLBP($hxGrade)); $hxBaseNote = 'درجة ' . nfc($hxGrade, 1, true) . (fmod($hxGrade, 1) ? ' (نصف الدرجة = الدرجة الكاملة بالراتب)' : ''); }
    elseif ((float)($employee['base_salary_usd'] ?? 0) > 0) { $hxBase = '$' . number_format((float)$employee['base_salary_usd']); $hxBaseNote = 'راتب متّفق بالدولار'; }
    elseif ((float)($employee['contract_salary_lbp'] ?? 0) > 0) { $hxBase = formatLBP((float)$employee['contract_salary_lbp']); $hxBaseNote = 'راتب متّفق'; }
    $hxAge = ''; $hx64 = '';
    if (!empty($employee['birth_date']) && $employee['birth_date'] !== '0000-00-00') { try { $bd = new DateTime($employee['birth_date']); $hxAge = (string)$bd->diff(new DateTime())->y; $hx64 = date('d/m/Y', strtotime(emp64Date((array)$employee))); } catch (Throwable $e) {} }
    $hxLast = ''; try { $hxNowYm = (int)date('Y') * 100 + (int)date('n'); $hxQ = $db->prepare("SELECT month, year FROM monthly_salaries WHERE employee_id = ? AND (net_salary_lbp > 0 OR base_plus_echelon_lbp > 0) AND (year * 100 + month) <= ? ORDER BY year DESC, month DESC LIMIT 1"); $hxQ->execute([(int)$id, $hxNowYm]); if ($hxR = $hxQ->fetch(PDO::FETCH_ASSOC)) $hxLast = monthName((int)$hxR['month'], 'ar') . ' ' . (int)$hxR['year']; } catch (Throwable $e) {}
    $hxHours = nfc((float)($employee['hours_per_week'] ?? 0), 1, true);
    $hxLaw = ($hrMsg && !empty($hrMsg['reduction']) && $hrMsg['reduction'] > 0) ? (int)$hrMsg['lawHours'] : 0;
    $hxDel = '⚠️ تأكيد الحذف — هل تريد فعلاً حذف الموظف: «' . ($hxNameAr ?: $hxNameFr) . '» ؟ الصفحة التالية تبيّن بأي سنين هو موجود وماذا سيُشال بالضبط قبل أي حذف.';
    $fmtD = function ($d) { return ($d && $d !== '0000-00-00') ? date('d/m/Y', strtotime($d)) : '—'; };
?>
<div class="emp-hero no-print">
    <div class="eh-av"><?= e($hxIni ?: '•') ?></div>
    <div class="eh-id">
        <div class="eh-name"><span class="eh-fr" dir="ltr"><?= e($hxNameFr ?: $hxNameAr) ?></span><span class="eh-ar"><?= e($hxNameAr) ?></span></div>
        <div class="eh-school" title="École / المدرسة"><i class="fas fa-school"></i> <span dir="ltr"><?= e($hxSchoolFr) ?></span><?php if ($hxSchoolAr !== '' && $hxSchoolAr !== $hxSchoolFr): ?><span class="eh-school-ar"><?= e($hxSchoolAr) ?></span><?php endif; ?></div>
        <div class="eh-chips">
            <span class="eh-chip acc"><?= $hxIsTeacher ? 'Enseignant · أستاذ' : 'Employé · موظف' ?></span>
            <?php if ($hxIsTeacher): ?><span class="eh-chip acc"><?= e($hxTypeFr) ?> · <?= e($hxTypeAr) ?></span><?php endif; ?>
            <span class="eh-chip <?= e($hxStatus[2]) ?>"><?= e($hxStatus[0]) ?> · <?= e($hxStatus[1]) ?></span>
            <span class="eh-chip" dir="ltr">Code <?= e($employee['employee_code']) ?></span>
        </div>
    </div>
    <div class="eh-acts">
        <a href="<?= BASE_URL ?>pages/employees.php" class="btn btn-light btn-sm eh-back"><i class="fas fa-arrow-right"></i> Liste / <bdi>اللائحة</bdi></a>
        <button type="button" data-lockedit-for="empForm" class="btn btn-primary eh-edit"><i class="fas fa-pen"></i> Modifier / تعديل</button>
        <div class="eh-menu" id="ehMenu">
            <button type="button" class="btn btn-light eh-more" onclick="document.getElementById('ehMenu').classList.toggle('open')"><i class="fas fa-ellipsis-v"></i> Actions / إجراءات</button>
            <div class="eh-dd">
                <a href="<?= BASE_URL ?>pages/monthly_payroll.php?employee_id=<?= $id ?>"><i class="fas fa-money-check"></i><span>Calculer paie<small>حساب الراتب</small></span></a>
                <a href="<?= BASE_URL ?>pages/annual_slip.php?employee_id=<?= $id ?>"><i class="fas fa-file-invoice"></i><span>Bulletin annuel<small>الكشف السنوي</small></span></a>
                <a href="<?= BASE_URL ?>pages/attestations.php?employee_id=<?= $id ?>&dossier=1" class="btn-dossier"><i class="fas fa-folder-open"></i><span>Dossier complet & attestations<small>الملف الكامل والإفادات</small></span></a>
                <a href="<?= BASE_URL ?>pages/employee_fiche.php?employee_id=<?= $id ?>"><i class="fas fa-id-card"></i><span>Fiche A4<small>بطاقة الأستاذ A4</small></span></a>
                <a href="<?= BASE_URL ?>pages/grades.php?employee_id=<?= $id ?>"><i class="fas fa-layer-group"></i><span>Échelons & Promotions<small>الدرجات والترقيات</small></span></a>
                <?php /* 🏛️📄 (2026-11-05 «ضمن كبسة إجراءات يكون كمان في ر3، استخدام أو ترك ضمان، إفادات الأستاذ… أحلى ما أرجع روح وفتّش بالمحل الآخر»)
                         النماذج الرسمية والإفادات الأكثر استعمالاً لهذا الأستاذ مباشرة — الروابط نفسها التي بملف الإفادات (attestations.php?type=…) */
                      $ehAtt = function_exists('attestationTypes') ? attestationTypes() : [];
                      $ehLink = function (string $k, string $icon) use ($id, $ehAtt): string {
                          if (!isset($ehAtt[$k])) return '';
                          return '<a href="' . BASE_URL . 'pages/attestations.php?employee_id=' . (int)$id . '&type=' . $k . '"><i class="fas ' . $icon . '"></i><span>' . e($ehAtt[$k]['fr']) . '<small>' . e($ehAtt[$k]['ar']) . '</small></span></a>';
                      }; ?>
                <div class="eh-sec"><i class="fas fa-landmark"></i> Formulaires officiels · نماذج رسمية</div>
                <?= $ehLink('mof_r3', 'fa-file-signature') ?>
                <?= $ehLink('cnss_hire', 'fa-user-plus') ?>
                <?= $ehLink('cnss_leave', 'fa-user-minus') ?>
                <?= $ehLink('cnss_travail', 'fa-briefcase') ?>
                <a href="<?= BASE_URL ?>pages/official_forms.php?form=tax_r6&employee_id=<?= $id ?>"><i class="fas fa-file-lines"></i><span>Formulaire R6 — état annuel individuel<small>نموذج ر6 — كشف سنوي إفرادي</small></span></a>
                <div class="eh-sec"><i class="fas fa-file-pen"></i> Attestations · إفادات الأستاذ</div>
                <?= $ehLink('salaire', 'fa-money-bill-wave') ?>
                <?= $ehLink('tadris', 'fa-chalkboard-user') ?>
                <?= $ehLink('cnss', 'fa-shield-halved') ?>
                <?= $ehLink('embassy', 'fa-passport') ?>
                <?= $ehLink('afade_madrasiya', 'fa-school') ?>
                <a href="<?= BASE_URL ?>pages/attestations.php?employee_id=<?= $id ?>&dossier=1#attGroups" class="eh-all"><i class="fas fa-list"></i><span>Toutes les attestations &amp; formulaires…<small>كل الإفادات والنماذج مرتّبة…</small></span></a>
                <div class="eh-sec"><i class="fas fa-gears"></i> Dossier · الملف</div>
                <a href="?action=copy_year&id=<?= $id ?>"><i class="fas fa-copy"></i><span>Copier vers une année<small>نسخ الملف لسنة</small></span></a>
                <a href="?action=delete&id=<?= $id ?>" class="eh-danger" data-confirm="<?= e($hxDel) ?>"><i class="fas fa-trash"></i><span>Supprimer<small>حذف (بتأكيد — حسب السنة)</small></span></a>
            </div>
        </div>
    </div>
</div>
<div class="emp-facts no-print">
    <div class="ef"><div class="ef-l"><span dir="ltr">Date d'entrée</span>تاريخ الدخول</div><div class="ef-v"><?= $fmtD($employee['hire_date'] ?? '') ?></div></div>
    <?php if ($employee['employee_type'] === 'enseignant_titulaire'): ?>
    <div class="ef"><div class="ef-l"><span dir="ltr">Titularisation</span>دخول الملاك</div><div class="ef-v"><?= $fmtD($employee['titularization_date'] ?? '') ?></div></div>
    <div class="ef"><div class="ef-l"><span dir="ltr">Échelon actuel</span>الدرجة الحالية</div><div class="ef-v"><?= $hxGrade >= 1 ? e(nfc($hxGrade, 1, true)) : '—' ?></div></div>
    <?php else: ?>
    <div class="ef"><div class="ef-l"><span dir="ltr">Fonction</span>الوظيفة</div><div class="ef-v"><?= e($employee['job_title'] ?: ($hxIsTeacher ? 'Enseignant' : '—')) ?></div></div>
    <div class="ef"><div class="ef-l"><span dir="ltr">Jours / semaine</span>أيام الأسبوع</div><div class="ef-v"><?= e((string)(int)($employee['days_per_week'] ?? 0) ?: '—') ?></div></div>
    <?php endif; ?>
    <div class="ef"><div class="ef-l"><span dir="ltr">Salaire de base</span>أساس الراتب</div><div class="ef-v"><?= $hxBase !== null ? e($hxBase) : '—' ?><?= $hxBaseNote ? '<small>' . e($hxBaseNote) . '</small>' : '' ?></div></div>
    <div class="ef"><div class="ef-l"><span dir="ltr">Heures / semaine</span>ساعات الأسبوع</div><div class="ef-v"><?= e($hxHours ?: '—') ?><?= $hxLaw ? '<span class="ef-warn">قانون: ' . $hxLaw . '</span>' : '' ?></div></div>
    <div class="ef"><div class="ef-l"><span dir="ltr">Âge · 64 ans</span>العمر · بلوغ الـ64</div><div class="ef-v"><?= $hxAge !== '' ? e($hxAge) . ' · ' . e($hx64) : '—' ?></div></div>
    <div class="ef"><div class="ef-l"><span dir="ltr">Dernier salaire calculé</span>آخر راتب محسوب</div><div class="ef-v"><?= $hxLast ? e($hxLast) : '—' ?></div></div>
</div>
<?php else: ?>
<div class="d-flex justify-between align-center mb-3" style="flex-wrap:wrap;gap:8px">
    <a href="<?= BASE_URL ?>pages/employees.php" class="btn btn-light"><i class="fas fa-arrow-left"></i> Retour à la liste / العودة إلى اللائحة</a>
</div>
<?php endif; ?>

<?php // 🔒❓ السنة المعروضة سابقة وفيها أشهر مدفوعة لهذا الموظف ⇒ الصفحة تسأل قبل الحفظ (نعم/لا) — app.js لا يعرف، الجافاسكربت أدناه
$ppSyForm = (string)writeSchoolYear(); $ppPaidN = 0;
if ($id > 0 && function_exists('protectPaidMonths') && protectPaidMonths($ppSyForm)) {
    try { $ppQ = $db->prepare("SELECT COUNT(*) FROM monthly_salaries WHERE employee_id = ? AND school_year = ? AND COALESCE(is_paid,0) = 1"); $ppQ->execute([$id, $ppSyForm]); $ppPaidN = (int)$ppQ->fetchColumn(); } catch (Throwable $e) { $ppPaidN = 0; }
} ?>
<form method="POST" enctype="multipart/form-data" id="empForm" data-unsaved="1"<?= $id > 0 ? ' class="lockedit"' : '' ?><?= $ppPaidN > 0 ? ' data-paid-protected="1" data-paid-sy="' . e($ppSyForm) . '" data-paid-n="' . $ppPaidN . '"' : '' ?>>
<input type="hidden" name="paid_decision" id="paidDecision" value="">
    <input type="hidden" name="active_tab" id="activeTabField" value="<?= e(preg_replace('/[^a-z]/', '', $_GET['tab'] ?? '')) ?>">
    <?php
    // 💾 (2026-08-01) كان هنا صفّ أزرار تعديل/حفظ/حذف مكرّر بكل تبويب — 🌍 (2026-10-23 «عالمي… مش معجق») حلّ محلّه:
    // زرّ «تعديل» واحد + «حذف» بقائمة الإجراءات بالرأس (emp-hero) + شريط حفظ ثابت أسفل الشاشة بوضع التعديل (emp-savebar).
    ?>
    <!-- Tabs -->
    <?php /* 🌍 (2026-10-23 «ملف الأستاذ مرتّب ترتيب عالمي») التبويبات بسطرين: الفرنسي فوق والعربي تحت، بعرض متساوٍ، تلتصق أثناء التمرير */ ?>
    <div class="tabs emp-tabs">
        <?php if ($id > 0): /* 🏫 (2026-11-05) المدرسة تبقى ظاهرة بالشريط الثابت أثناء التمرير */ ?><div class="et-school" title="École / المدرسة"><i class="fas fa-school"></i> <span dir="ltr"><?= e($hxSchoolFr) ?></span><?php if ($hxSchoolAr !== '' && $hxSchoolAr !== $hxSchoolFr): ?><small><?= e($hxSchoolAr) ?></small><?php endif; ?></div><?php endif; ?>
        <button type="button" class="tab active" data-tab="personal"><span class="t-fr">👤 Personnel</span><span class="t-ar">شخصي</span></button>
        <button type="button" class="tab" data-tab="address"><span class="t-fr">🏠 Adresse</span><span class="t-ar">العنوان</span></button>
        <button type="button" class="tab" data-tab="employment"><span class="t-fr">🎓 Emploi</span><span class="t-ar">التوظيف</span></button>
        <button type="button" class="tab" data-tab="finance"><span class="t-fr">💰 Financier</span><span class="t-ar">مالي</span></button>
        <button type="button" class="tab" data-tab="bonuses"><span class="t-fr">🎁 Primes, aides & transport</span><span class="t-ar">المكافآت والمساعدات والنقل</span></button>
        <button type="button" class="tab" data-tab="deductions"><span class="t-fr">🧾 Retenues</span><span class="t-ar">المحسومات</span></button>
        <?php if ($id > 0 && $employee['employee_type'] === 'enseignant_titulaire'): ?>
        <button type="button" class="tab" data-tab="grades"><span class="t-fr">🏆 Échelons</span><span class="t-ar">الدرجات</span></button>
        <?php endif; ?>
    </div>
    
    <!-- ========== Personal Tab ========== -->
    <div class="tab-content active" data-tab-content="personal">
        <div class="card">
            <div class="card-header">
                <h3>
                    <span dir="ltr"><i class="fas fa-id-card"></i> Type & Identité</span>
                    <div style="font-size:0.85em;font-weight:600;opacity:0.9">النوع والهوية</div>
                </h3>
            </div>
            <div class="card-body">
                <div class="form-row cols-3">
                    <?php /* 🧑‍🏫 (2026-09-18) نوع الوظيفة على مستويين: أستاذ ← ملاك (سلسلة الرتب والرواتب) / متعاقد (راتب يحدّده المستخدم) ·
                            موظف ← نوع الوظيفة إلزامي + راتبه حسب قانون العمل (قابل للتغيير). employee_type المخفي يُزامَن ويشتقّه الخادم أيضاً */
                          $isEmpK = ($employee['employee_type'] === 'employe'); ?>
                    <div class="form-group">
                        <label class="form-label">النوع: أستاذ أو موظف / Type <span class="req">*</span></label>
                        <select name="emp_kind" id="empKind" class="form-select" required>
                            <option value="enseignant" <?= !$isEmpK ? 'selected' : '' ?>>👨‍🏫 أستاذ / Enseignant</option>
                            <option value="employe" <?= $isEmpK ? 'selected' : '' ?>>🏢 موظف / Employé</option>
                        </select>
                        <div id="teacherKindWrap" style="margin-top:8px;display:<?= $isEmpK ? 'none' : 'block' ?>">
                            <label class="form-label">الأستاذ: ملاك أو متعاقد / Titulaire ou contractuel <span class="req">*</span></label>
                            <select name="teacher_kind" id="teacherKind" class="form-select">
                                <option value="enseignant_titulaire" <?= $employee['employee_type'] === 'enseignant_titulaire' ? 'selected' : '' ?>>🎓 في الملاك — سلسلة الرتب والرواتب / Titulaire (échelle légale)</option>
                                <option value="enseignant_contractuel" <?= $employee['employee_type'] === 'enseignant_contractuel' ? 'selected' : '' ?>>📝 متعاقد — راتب تحدّده أنت / Contractuel (salaire convenu)</option>
                            </select>
                        </div>
                        <input type="hidden" name="employee_type" id="employeeTypeHidden" value="<?= e($employee['employee_type']) ?>">
                        <small style="color:var(--gray-500);font-size:11.5px;display:block;margin-top:4px;line-height:1.5">
                            ℹ️ <strong>الأستاذ</strong>: يخضع للضمان لفرع <strong>المرض والأمومة</strong> فقط، ونهاية خدمته من <strong>صندوق التعويضات</strong>. الملاك راتبه من <strong>سلسلة الرتب والرواتب</strong>، والمتعاقد راتبه تحدّده أنت.
                            <br><strong>الموظف</strong>: يخضع لكل فروع الضمان (مرض + <strong>نهاية الخدمة</strong> + تعويضات عائلية)، ونوع وظيفته إلزامي، وراتبه حسب <strong>قانون العمل</strong> (وتقدر تغيّره).
                        </small>
                        <script>
                        (function(){
                            var k = document.getElementById('empKind'), t = document.getElementById('teacherKind'), h = document.getElementById('employeeTypeHidden'), w = document.getElementById('teacherKindWrap');
                            function sync(){
                                var isE = k.value === 'employe';
                                w.style.display = isE ? 'none' : 'block';
                                var v = isE ? 'employe' : t.value;
                                if (h.value !== v) { h.value = v; h.dispatchEvent(new Event('change')); }
                            }
                            k.addEventListener('change', sync); t.addEventListener('change', sync);
                            sync();
                        })();
                        </script>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Code / الرمز <small>(auto)</small></label>
                        <input type="text" class="form-control" value="<?= e($employee['employee_code']) ?>" disabled>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Statut / الحالة</label>
                        <select name="status" class="form-select">
                            <option value="actif" <?= $employee['status'] === 'actif' ? 'selected' : '' ?>>Actif / نشط</option>
                            <option value="suspendu" <?= $employee['status'] === 'suspendu' ? 'selected' : '' ?>>Suspendu / متوقف</option>
                            <option value="retraite" <?= $employee['status'] === 'retraite' ? 'selected' : '' ?>>Retraité / متقاعد</option>
                            <option value="demissionne" <?= $employee['status'] === 'demissionne' ? 'selected' : '' ?>>Démissionné / مستقيل</option>
                        </select>
                    </div>
                </div>
                
                <h4 style="color:var(--primary);margin-top:20px;">
                    <span dir="ltr">Informations personnelles</span>
                    <div style="font-size:0.85em;font-weight:600;opacity:0.9">المعلومات الشخصية</div>
                </h4>
                
                <?php /* 🌍 (2026-10-23) الاسم الأوّل / اسم الأب / الشهرة: الفرنسي والعربي لنفس الاسم جنب بعض بخانة واحدة (كانا مكسورين على سطرين) */ ?>
                <div class="form-row cols-3 name-pairs">
                    <div class="form-group name-pair">
                        <label class="form-label">Prénom · الاسم الأوّل <span class="req">*</span></label>
                        <div class="pair"><input type="text" name="first_name_fr" class="form-control" value="<?= e($employee['first_name_fr']) ?>" placeholder="FR" dir="ltr"><input type="text" name="first_name_ar" class="form-control" value="<?= e($employee['first_name_ar']) ?>" dir="rtl" placeholder="عربي" required></div>
                    </div>
                    <div class="form-group name-pair">
                        <label class="form-label">Nom du père · اسم الأب</label>
                        <div class="pair"><input type="text" name="father_name_fr" class="form-control" value="<?= e($employee['father_name_fr']) ?>" placeholder="FR" dir="ltr"><input type="text" name="father_name_ar" class="form-control" value="<?= e($employee['father_name_ar']) ?>" dir="rtl" placeholder="عربي"></div>
                    </div>
                    <div class="form-group name-pair">
                        <label class="form-label">Nom de famille · الشهرة <span class="req">*</span></label>
                        <div class="pair"><input type="text" name="last_name_fr" class="form-control" value="<?= e($employee['last_name_fr']) ?>" placeholder="FR" dir="ltr"><input type="text" name="last_name_ar" class="form-control" value="<?= e($employee['last_name_ar']) ?>" dir="rtl" placeholder="عربي" required></div>
                    </div>
                </div>

                <?php /* 👩 (2026-11-05 «اسم الأم وشهرتها يكون بالعربي والفرنسي وتاريخ ولادتها») زوج FR|AR كالاسم + تاريخ ولادة الأم */ ?>
                <div class="form-row cols-3 name-pairs mother-pairs">
                    <div class="form-group name-pair">
                        <label class="form-label">Prénom de la mère · اسم الأم</label>
                        <div class="pair"><input type="text" name="mother_first_name_fr" class="form-control" value="<?= e($employee['mother_first_name_fr'] ?? '') ?>" placeholder="FR" dir="ltr"><input type="text" name="mother_first_name" class="form-control" value="<?= e($employee['mother_first_name']) ?>" dir="rtl" placeholder="عربي"></div>
                    </div>
                    <div class="form-group name-pair">
                        <label class="form-label">Nom de famille de la mère · شهرة الأم</label>
                        <div class="pair"><input type="text" name="mother_last_name_fr" class="form-control" value="<?= e($employee['mother_last_name_fr'] ?? '') ?>" placeholder="FR" dir="ltr"><input type="text" name="mother_last_name" class="form-control" value="<?= e($employee['mother_last_name']) ?>" dir="rtl" placeholder="عربي"></div>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Date de naissance de la mère · تاريخ ولادة الأم</label>
                        <input type="date" name="mother_birth_date" class="form-control" value="<?= e((string)($employee['mother_birth_date'] ?? '')) ?>">
                    </div>
                </div>
                
                <div class="form-row cols-4">
                    <div class="form-group">
                        <label class="form-label">Sexe / الجنس</label>
                        <select name="gender" class="form-select">
                            <option value="">— حدّد / Choisir —</option>
                            <option value="m" <?= ($employee['gender'] ?? '') === 'm' ? 'selected' : '' ?>>Homme / ذكر</option>
                            <option value="f" <?= ($employee['gender'] ?? '') === 'f' ? 'selected' : '' ?>>Femme / أنثى (السيّدة)</option>
                            <option value="d" <?= ($employee['gender'] ?? '') === 'd' ? 'selected' : '' ?>>Mlle / الآنسة</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Nationalité / الجنسية</label>
                        <?php // 🌍 (2026-11-16) لائحة الجنسيّات من مصدر واحد (natOptions) + «غيرها — اكتب الجنسيّة»؛ التسمية بصيغة المذكّر للذكر والمؤنّث للأنثى (تتبدّل مع خانة الجنس)
                            $natK = natKey($employee['nationality'] ?? ''); $natFem = genderSexOf($employee['gender'] ?? '') === 'f';
                            $natCustom = $natK === 'custom' ? trim((string)$employee['nationality']) : ''; ?>
                        <select name="nationality" id="natSel" class="form-select">
                            <?php foreach (natOptions() as $nk => $no): ?>
                            <option value="<?= $nk ?>" data-m="<?= e($no['fm'] . ' / ' . $no['m']) ?>" data-f="<?= e($no['ff'] . ' / ' . $no['f']) ?>" data-eos="<?= in_array($nk, ['lebanese', 'palestinian'], true) ? 1 : 0 ?>" <?= $natK === $nk ? 'selected' : '' ?>><?= e($natFem ? $no['ff'] . ' / ' . $no['f'] : $no['fm'] . ' / ' . $no['m']) ?></option>
                            <?php endforeach; ?>
                            <option value="other" data-eos="0" <?= in_array($natK, ['other', 'custom'], true) ? 'selected' : '' ?>>Autre (écrire) / غيرها — اكتب الجنسيّة</option>
                        </select>
                        <input type="text" name="nationality_custom" id="natCustom" class="form-control" style="margin-top:6px;<?= in_array($natK, ['other', 'custom'], true) ? '' : 'display:none' ?>" placeholder="اكتب الجنسيّة / Écrire la nationalité" value="<?= e($natCustom) ?>">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Date de naissance / تاريخ الولادة</label>
                        <input type="date" name="birth_date" class="form-control" value="<?= e($employee['birth_date']) ?>">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Lieu de naissance / مكان الولادة</label>
                        <input type="text" name="birth_place" class="form-control" value="<?= e($employee['birth_place']) ?>">
                    </div>
                    <div class="form-group">
                        <label class="form-label">N° registre civil / رقم السجل المدني</label>
                        <input type="text" name="civil_registry_number" class="form-control" value="<?= e($employee['civil_registry_number']) ?>">
                    </div>
                </div>
                
                <h4 style="color:var(--primary);margin-top:20px;">
                    <span dir="ltr">Situation familiale</span>
                    <div style="font-size:0.85em;font-weight:600;opacity:0.9">الحالة العائلية</div>
                </h4>
                
                <?php
                // 👨‍👩‍👧 خانات واضحة (2026-09-10): النوع + الزوج يعمل نعم/كلا + عدد الأولاد. المخزّن يبقى مفتاح القانون
                // social_status ويُعاد تركيبه عند الحفظ (composeSocialStatus). عدد الأولاد المعروض = العدد بالملف،
                // وإن كان فارغاً يُؤخذ من فئة الوضع (marie_2_enfants ⇒ 2) حتى لا يُحفَظ صفر بالغلط.
                [$fsKind, $fsKids] = splitSocialStatus($employee['social_status'] ?? 'celibataire');
                $fsChildren = (int)($employee['number_of_children'] ?? 0);
                if ($fsChildren === 0 && $fsKids > 0) $fsChildren = $fsKids;
                ?>
                <div class="form-row cols-3">
                    <div class="form-group">
                        <label class="form-label">Marié(e) ? / متزوج؟</label>
                        <select name="marital_kind" id="maritalKind" class="form-select">
                            <option value="celibataire" <?= $fsKind === 'celibataire' ? 'selected' : '' ?>>Non — célibataire / كلا — أعزب</option>
                            <option value="marie" <?= $fsKind === 'marie' ? 'selected' : '' ?>>Oui — marié(e) / نعم — متزوج</option>
                            <option value="veuf" <?= $fsKind === 'veuf' ? 'selected' : '' ?>>Veuf(ve) / أرمل(ة)</option>
                            <?php if ($fsKind === 'divorce'): ?><option value="divorce" selected>Divorcé(e) / مطلّق(ة)</option><?php endif; ?>
                        </select>
                    </div>
                    <div class="form-group" id="spouseWorksGroup">
                        <label class="form-label">Conjoint travaille ? / الزوج/الزوجة يعمل؟</label>
                        <select name="spouse_works" class="form-select">
                            <option value="0" <?= empty($employee['spouse_works']) ? 'selected' : '' ?>>Non / كلا</option>
                            <option value="1" <?= !empty($employee['spouse_works']) ? 'selected' : '' ?>>Oui / نعم</option>
                        </select>
                        <label class="form-label" style="margin-top:6px" title="إذا بدأ العمل بتاريخ معيّن حدّده — زيادة الزوج تنشال تلقائياً من ذاك التاريخ:">Travaille depuis le · يعمل منذ تاريخ <small>(اختياري)</small></label>
                        <?php $swsd = (string)($employee['spouse_work_start_date'] ?? ''); if ($swsd < '1900-01-01') $swsd = ''; /* 0000-00-00 / 0001-01-01 = لا تاريخ */ ?>
                        <input type="date" name="spouse_work_start_date" class="form-control" value="<?= e($swsd) ?>">
                        <?php /* 🔒 15/12/2026 «اذا مش ماكد ما منحط»: تعويض الزوجة بالقانون لا يطلع إلا بعد تأكيد هذه الخانة */ if (!empty($employee['spouse_works_confirmed'])): ?>
                        <small id="spouseWorksOk" style="display:block;margin-top:6px;color:#15803d;font-weight:700"><i class="fas fa-circle-check"></i> Confirmé / مأكَّد</small>
                        <?php else: ?>
                        <label id="spouseWorksOk" style="display:flex;align-items:center;gap:6px;margin-top:6px;font-weight:700;color:#b45309"><input type="checkbox" name="spouse_works_ok" value="1"> Je confirme la réponse ci-dessus / مأكَّد: الجواب فوق صحيح <small style="font-weight:400">(بلا تأكيد ما بيطلع تعويض الزوجة بالقانون)</small></label>
                        <?php endif; ?>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Nombre d'enfants / عدد الأولاد</label>
                        <input type="number" name="number_of_children" class="form-control" value="<?= $fsChildren ?>" min="0" max="20">
                        <small style="display:block;color:var(--gray-500);margin-top:4px">تنزيل الأولاد بالضريبة يُحسب حتى 5 أولاد للمتزوج/الأرمل فقط (والقاصرون دون 18 بالتأريخ)</small>
                    </div>
                </div>
                <?php /* 👨‍👩‍👧 زيادة الزوج وتنزيل الأولاد بالضريبة — هنا تحت الحالة العائلية مباشرة (كانا مخبّأين بتبويب المحسومات فبقي
                         تنزيل جورج العموري كالعازب رغم «الزوجة لا تعمل + ولدان» — 2026-09-10). المعادلة familyDeductionAnnual تقرأهما. */ ?>
                <div class="form-row cols-3" id="famDedGroup">
                    <div class="form-group" id="grantSpouseGroup">
                        <label class="form-label">Majoration conjoint (impôt) / زيادة الزوج/الزوجة بالتنزيل العائلي؟</label>
                        <select name="grant_spouse_addition" class="form-select">
                            <option value="0" <?= empty($employee['grant_spouse_addition']) ? 'selected' : '' ?>>Non / كلا</option>
                            <option value="1" <?= !empty($employee['grant_spouse_addition']) ? 'selected' : '' ?>>Oui / نعم</option>
                        </select>
                        <small style="display:block;color:var(--gray-500);margin-top:4px">قانوناً للزوج/الزوجة الذي لا يعمل (المادة 31) — و«يعمل: نعم» يُسقطها حكماً</small>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Abattement enfants (impôt) / تنزيل الأولاد بالضريبة؟</label>
                        <select name="grant_children_addition" class="form-select">
                            <option value="0" <?= empty($employee['grant_children_addition']) ? 'selected' : '' ?>>Non / كلا</option>
                            <option value="1" <?= !empty($employee['grant_children_addition']) ? 'selected' : '' ?>>Oui / نعم</option>
                        </select>
                        <small style="display:block;color:var(--gray-500);margin-top:4px">كلا = الزوج الآخر يأخذ تنزيل الأولاد (المعتاد عند الأستاذة المتزوجة) · نعم و«الزوج يعمل: نعم» = <strong>نصف</strong> حصة الأولاد (تُقسم بين الزوجين قانوناً)</small>
                    </div>
                </div>
                <script>
                (function(){
                    var k = document.getElementById('maritalKind'), g = document.getElementById('spouseWorksGroup'),
                        fd = document.getElementById('famDedGroup'), gs = document.getElementById('grantSpouseGroup');
                    if (!k || !g) return;
                    function sync(){
                        var m = k.value === 'marie';
                        g.style.display = m ? '' : 'none';
                        if (fd) fd.style.display = (k.value === 'celibataire') ? 'none' : '';
                        if (gs) gs.style.display = m ? '' : 'none';
                    }
                    k.addEventListener('change', sync); sync();
                })();
                </script>

                <?php /* قسم المستندات والصور — منقول إلى التبويب الشخصي (personnel) */ echo renderEmployeeScans($employee, $id); ?>
            </div>
        </div>
    </div>

    <!-- ========== Address Tab ========== -->
    <div class="tab-content" data-tab-content="address">
        <div class="card">
            <div class="card-header">
                <h3>
                    <span dir="ltr"><i class="fas fa-home"></i> Adresse & Contact</span>
                    <div style="font-size:0.85em;font-weight:600;opacity:0.9">العنوان والتواصل</div>
                </h3>
            </div>
            <div class="card-body">
                <div class="form-row cols-4">
                    <div class="form-group">
                        <label class="form-label">Gouvernorat / المحافظة</label>
                        <input type="text" name="gouvernorat" class="form-control" value="<?= e($employee['gouvernorat']) ?>">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Caza / القضاء</label>
                        <input type="text" name="district" class="form-control" value="<?= e($employee['district']) ?>">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Ville / المدينة</label>
                        <input type="text" name="ville" class="form-control" value="<?= e($employee['ville']) ?>">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Quartier / الحي</label>
                        <input type="text" name="quartier" class="form-control" value="<?= e($employee['quartier']) ?>">
                    </div>
                </div>
                
                <div class="form-row cols-3">
                    <div class="form-group">
                        <label class="form-label">Rue / الشارع</label>
                        <input type="text" name="rue" class="form-control" value="<?= e($employee['rue']) ?>">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Immeuble / المبنى</label>
                        <input type="text" name="immeuble" class="form-control" value="<?= e($employee['immeuble']) ?>">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Étage / الطابق</label>
                        <input type="text" name="etage" class="form-control" value="<?= e($employee['etage']) ?>">
                    </div>
                </div>
                
                <div class="form-row cols-3">
                    <div class="form-group">
                        <label class="form-label">Téléphone 1 / الهاتف 1</label>
                        <input type="text" name="phone1" class="form-control" value="<?= e($employee['phone1']) ?>" placeholder="+961 ...">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Téléphone 2 / الهاتف 2</label>
                        <input type="text" name="phone2" class="form-control" value="<?= e($employee['phone2']) ?>">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Email</label>
                        <input type="email" name="email" class="form-control" value="<?= e($employee['email']) ?>">
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- ========== Employment Tab ========== -->
    <div class="tab-content" data-tab-content="employment">
        <div class="card">
            <div class="card-header">
                <h3>
                    <span dir="ltr"><i class="fas fa-graduation-cap"></i> Qualifications & Emploi</span>
                    <div style="font-size:0.85em;font-weight:600;opacity:0.9">المؤهلات والتوظيف</div>
                </h3>
            </div>
            <div class="card-body">
                <?php
                  // وظيفة الموظف الإداري: كود معروف من القائمة أو نص حرّ سابق.
                  $jobOpts   = jobTitleOptions();
                  $jobVal    = trim((string)($employee['job_title'] ?? ''));
                  $jobIsCode = ($jobVal !== '' && isset($jobOpts[$jobVal]));
                  $jobIsOther= ($jobVal !== '' && !$jobIsCode);
                ?>
                <!-- ===== الموظف الإداري فقط: نوع الوظيفة (لا صفوف ولا مواد) ===== -->
                <div class="form-row emp-admin-only" style="display:none">
                    <div class="form-group" style="grid-column:1/-1">
                        <label class="form-label">نوع الوظيفة / Fonction <span class="req">*</span></label>
                        <select name="job_title" id="jobTitleSelect" class="form-select"
                                onchange="document.getElementById('jobTitleOther').style.display = (this.value==='__other__')?'block':'none'">
                            <option value="">— اختر / Choisir —</option>
                            <?php foreach ($jobOpts as $code => $lbl): ?>
                                <option value="<?= e($code) ?>" <?= $jobVal === $code ? 'selected' : '' ?>><?= e($lbl['ar'] . ' / ' . $lbl['fr']) ?></option>
                            <?php endforeach; ?>
                            <option value="__other__" <?= $jobIsOther ? 'selected' : '' ?>>أخرى (حدّد) / Autre…</option>
                        </select>
                        <input type="text" name="job_title_other" id="jobTitleOther" class="form-control"
                               style="margin-top:8px;display:<?= $jobIsOther ? 'block' : 'none' ?>"
                               placeholder="حدّد الوظيفة / Préciser la fonction" value="<?= $jobIsOther ? e($jobVal) : '' ?>">
                        <small class="text-muted d-block" style="margin-top:4px">
                            الموظف الإداري يخضع لقانون العمل ولكل فروع الضمان — لا صفوف ولا مواد ولا سلسلة رتب.
                        </small>
                    </div>
                </div>

                <div class="form-row cols-3 emp-teacher-only">
                    <div class="form-group">
                        <label class="form-label">Diplôme / الشهادة</label>
                        <select name="diploma" class="form-select">
                            <?php foreach ($diplomas as $d): ?>
                                <option value="<?= e($d['diploma_code']) ?>" data-grade="<?= $d['starting_grade'] ?>" data-immediate="<?= (int)$d['gets_immediate_grade'] ?>" <?= $employee['diploma'] === $d['diploma_code'] ? 'selected' : '' ?>>
                                    <?= e($d['diploma_name_fr']) ?> / <?= e($d['diploma_name_ar']) ?> (G<?= nfc($d['starting_grade'], 1, true) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Spécialisation / الاختصاص</label>
                        <input type="text" name="specialization" class="form-control" value="<?= e($employee['specialization']) ?>">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Matières enseignées / المواد التي يعلّمها</label>
                        <input type="text" name="subjects_taught" class="form-control" value="<?= e($employee['subjects_taught']) ?>" placeholder="Maths, Sciences...">
                    </div>
                </div>
                
                <div class="form-row cols-3">
                    <div class="form-group emp-teacher-only">
                        <label class="form-label">المرحلة التي يعلّم فيها / Niveau scolaire</label>
                        <div class="d-flex gap-3 mt-2" style="flex-wrap:wrap">
                            <?php $niveau = explode(',', $employee['niveau_scolaire']); ?>
                            <label><input type="checkbox" name="niveau_scolaire[]" value="maternelle" <?= in_array('maternelle', $niveau) ? 'checked' : '' ?>> حضانة / Maternelle</label>
                            <label><input type="checkbox" name="niveau_scolaire[]" value="primaire" <?= in_array('primaire', $niveau) ? 'checked' : '' ?>> ابتدائي / Primaire</label>
                            <label><input type="checkbox" name="niveau_scolaire[]" value="intermediaire" <?= in_array('intermediaire', $niveau) ? 'checked' : '' ?>> متوسط / Intermédiaire</label>
                            <label><input type="checkbox" name="niveau_scolaire[]" value="secondaire" <?= in_array('secondaire', $niveau) ? 'checked' : '' ?>> ثانوي / Secondaire</label>
                        </div>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Jours/semaine / أيام بالأسبوع <small>(أيام الحضور — منها يُحسب النقل)</small></label>
                        <input type="number" id="daysPerWeek" name="days_per_week" class="form-control" value="<?= (int)$employee['days_per_week'] ?>" min="1" max="7">
                        <small id="dpwTransport" class="text-muted" style="display:block;margin-top:3px"></small>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Heures/semaine / ساعات بالأسبوع<?= ($employee['employee_type'] ?? '') === 'enseignant_titulaire' ? ' <small>(ساعات الملاك)</small>' : '' ?></label>
                        <input type="number" name="hours_per_week" class="form-control" value="<?= (float)$employee['hours_per_week'] ?>" step="0.5" min="0">
                        <?php if (!empty($hrMsg)): // 🕐 قانون التناقص (مرسوم 2601/2018) — الخانة لا تُكتب إلا بإذنه (زرّ «موافق» بالمساج أعلاه) ?>
                            <small style="display:block;margin-top:3px;color:<?= $hrMsg['reduction'] > 0 ? '#b45309' : 'var(--muted,#6b7280)' ?>">
                                <i class="fas fa-clock"></i> قانون التناقص:
                                <?php if ($hrMsg['reduction'] > 0): ?>
                                    ساعاته القانونية <strong><?= (int)$hrMsg['lawHours'] ?></strong> بدل <?= (int)$hrMsg['baseHours'] ?> (تناقص −<?= (int)$hrMsg['reduction'] ?>، سنة الخدمة <?= (int)$hrMsg['serviceYear'] ?>)<?= $hrNeeds ? ' <span class="badge badge-warning">⏳ قرار مطلوب أعلاه</span>' : '' ?>
                                <?php else: ?>
                                    لا تناقص بسنة <span dir="ltr"><?= e($hrSy) ?></span> (سنة الخدمة <?= (int)$hrMsg['serviceYear'] ?>) — يبدأ من سنة <?= e($hrMsg['startSy']) ?>
                                <?php endif; ?>
                            </small>
                        <?php endif; ?>
                    </div>
                    <?php if (($employee['employee_type'] ?? '') === 'enseignant_titulaire'): // للداخلين بالملاك فقط
                        // 🕐 ساعات التناقص المسجّلة (تُكتب بزرّ «موافق» أو يدوياً) + ساعات حضور التناقص = التناقص × 1.5 (تلقائياً) — للملاك فقط
                        $hrRedStored = (float)($employee['hours_reduction'] ?? 0); $hrFactor = hoursReductionPresenceFactor(); ?>
                    <div class="form-group" id="hoursReductionFields" data-factor="<?= e($hrFactor) ?>">
                        <label class="form-label">Heures de réduction / ساعات التناقص <small>(مرسوم 2601/2018)</small></label>
                        <input type="number" name="hours_reduction" id="hoursReductionInput" class="form-control" value="<?= rtrim(rtrim(number_format((float)$hrRedStored, 1, '.', ''), '0'), '.') ?>" step="0.5" min="0">
                        <small style="display:block;margin-top:3px;color:#b45309">
                            <i class="fas fa-user-clock"></i> Présence de réduction / ساعات حضور التناقص: <strong id="hoursReductionPresence"><?= hoursFmt(hoursReductionPresence($hrRedStored)) ?></strong>
                            <span class="text-muted">(كل ساعة تناقص = <?= hoursFmt($hrFactor) ?> ساعة حضور — تلقائياً)</span>
                        </small>
                        <script>(function(){var i=document.getElementById('hoursReductionInput'),o=document.getElementById('hoursReductionPresence'),f=parseFloat(document.getElementById('hoursReductionFields').dataset.factor)||1.5;
                            function u(){var v=parseFloat(i.value)||0,p=Math.round(v*f*10)/10;o.textContent=String(p);}i.addEventListener('input',u);})();</script>
                    </div>
                    <?php endif; ?>
                </div>

                <div class="form-row emp-teacher-only">
                    <div class="form-group" style="grid-column:1/-1">
                        <label class="form-label">الصفوف التي يعلّم فيها / Classes enseignées</label>
                        <?php
                          try { $classLevels = $db->query("SELECT id, name, name_fr FROM class_levels WHERE is_active = 1 ORDER BY sort_order, id")->fetchAll(); }
                          catch (Exception $e) { $classLevels = []; } // الجدول قد لا يكون موجوداً بعد (قبل تطبيق migration)
                          $selClasses = array_filter(array_map('intval', explode(',', (string)($employee['classes_taught'] ?? ''))));
                        ?>
                        <?php if (!$classLevels): ?>
                          <small class="text-muted">لا صفوف بعد — <a href="<?= BASE_URL ?>pages/classes.php">أضف لائحة الصفوف من هنا</a> ثم اختر للأستاذ.</small>
                        <?php else: ?>
                          <div class="d-flex gap-3 mt-2" style="flex-wrap:wrap;gap:14px">
                            <?php foreach ($classLevels as $cl): ?>
                              <label style="white-space:nowrap;font-weight:400"><input type="checkbox" name="classes_taught[]" value="<?= (int)$cl['id'] ?>" <?= in_array((int)$cl['id'], $selClasses, true) ? 'checked' : '' ?> style="margin-left:4px"> <?= e(trim((string)$cl['name_fr']) !== '' ? $cl['name_fr'].' / '.$cl['name'] : $cl['name']) ?></label>
                            <?php endforeach; ?>
                          </div>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="form-row cols-4">
                    <div class="form-group">
                        <label class="form-label">Date d'embauche / تاريخ الدخول <span class="req">*</span> <small>(دخول المدرسة)</small></label>
                        <input type="date" id="hireDate" name="hire_date" class="form-control" value="<?= e($employee['hire_date']) ?>" required>
                    </div>
                    <div class="form-group" title="للعرض فقط بالبطاقة والتقارير والإفادات — لا يؤثّر بأي حساب أو درجة أو ترسيم؛ ومعه يُعرض تاريخ ملاك صوري = هذا التاريخ + سنتان">
                        <label class="form-label">Date d'entrée affichée / تاريخ الدخول المعروض <small>(صوري — للعرض فقط)</small></label>
                        <input type="date" name="display_hire_date" class="form-control" value="<?= e($employee['display_hire_date'] ?? '') ?>" style="border-color:#d97706">
                        <small style="color:#92400e">إن وُضع: يظهر بدل تاريخ الدخول بالبطاقة والتقارير، وتاريخ الملاك المعروض = هذا التاريخ + سنتان. الحساب على التاريخ الحقيقي دائماً.</small>
                    </div>
                    <div class="form-group emp-teacher-only">
                        <label class="form-label">Titularisation / دخول الملاك <small>(تلقائي = دخول المدرسة + سنتين، يمكن تعديله)</small></label>
                        <input type="date" id="malakDate" name="titularization_date" class="form-control" value="<?= e($employee['titularization_date']) ?>">
                        <small id="malakHint" class="text-muted" style="display:block;margin-top:3px"></small>
                    </div>
                    <script>
                    (function(){
                        var hd=document.getElementById('hireDate'), md=document.getElementById('malakDate'), hint=document.getElementById('malakHint');
                        function plus2(d){ if(!d) return ''; var p=d.split('-'); if(p.length!==3) return ''; return (parseInt(p[0],10)+2)+'-'+p[1]+'-'+p[2]; }
                        // عند تغيير دخول المدرسة: عبّي دخول الملاك = +سنتين (إن كان فاضي أو مطابقاً للقاعدة)
                        function sync(force){ if(!hd) return; var want=plus2(hd.value);
                            if(force || !md.value){ md.value=want; }
                            hint.textContent = want ? ('القاعدة: دخول المدرسة + سنتين = '+want+(md.value!==want?' (عدّلته يدوياً)':'')) : '';
                        }
                        // 🧷 (2026-11-12 كارلا صوما) تاريخ الملاك الذي ما زال على القاعدة (= الدخول القديم + سنتين) يلحق تاريخ الدخول الجديد؛ المعدَّل يدوياً لا يُمسّ
                        var prevHire = hd ? hd.value : '';
                        if(hd){ hd.addEventListener('change', function(){ var wasAuto = !md.value || md.value === plus2(prevHire); prevHire = hd.value; sync(wasAuto); }); }
                        sync(false);
                    })();
                    </script>
                    <div class="form-group emp-teacher-only">
                        <label class="form-label">Confirmation / تاريخ التثبيت <small>(اختياري — تلقائي = دخول المدرسة + سنتين؛ منه تبدأ الدرجات الاستثنائية بكانون)</small></label>
                        <input type="date" name="tenure_confirmation_date" class="form-control" value="<?= e($employee['tenure_confirmation_date']) ?>">
                    </div>
                    <div class="form-group emp-teacher-only">
                        <label class="form-label">Échelon initial / درجة الدخول</label>
                        <input type="number" name="starting_grade" class="form-control" value="<?= (float)$employee['starting_grade'] ?>" min="1" max="52" step="0.5">
                        <small class="grade-salary" data-grade-for="starting_grade" style="font-weight:600;color:var(--primary)"></small>
                    </div>
                    <div class="form-group emp-teacher-only">
                        <label class="form-label">Échelon actuel / الدرجة الحالية <span class="req">*</span> <small>(½ permis)</small></label>
                        <input type="number" name="current_grade" class="form-control" value="<?= (float)$employee['current_grade'] ?>" min="1" max="52" step="0.5" required>
                        <small class="grade-salary" data-grade-for="current_grade" style="font-weight:700;color:var(--gold-dark,#9a7b0a)"></small>
                        <small class="text-muted d-block">⬅ اختر الدرجة المطابقة لراتب الأستاذ الحالي حسب القانون (تشمل التدرّج والدرجات الاستثنائية).</small>
                    </div>
                </div>

                <h4 style="color:var(--primary);margin-top:16px;">
                    <span dir="ltr">Dates de départ</span>
                    <div style="font-size:0.85em;font-weight:600;opacity:0.9">تواريخ الترك <small style="font-weight:normal;color:var(--gray-500)">(اتركها فاضية إذا الموظف ما زال على رأس عمله)</small></div>
                </h4>
                <?php /* 🚪 (2026-09-18) أربعة تواريخ: «ترك من الكل» وحده يُخرج الاسم والرواتب من السنين اللاحقة؛
                        ترك الضمان/المالية/الصندوق يوقف جهته فقط (الاشتراك + لوائحها) من الشهر التالي، والراتب والاسم يكمّلان. */ ?>
                <div class="form-row cols-4">
                    <div class="form-group" style="background:#fef2f2;border:1px solid #fecaca;border-radius:8px;padding:8px 10px">
                        <label class="form-label" style="color:#b91c1c;font-weight:700">ترك من الكل (نهائي) / Départ définitif</label>
                        <input type="date" name="left_date_all" class="form-control" value="<?= e($employee['left_date_all'] ?? '') ?>">
                        <small style="color:#991b1b">وحده يشيل الاسم والرواتب من السنين اللي بعده</small>
                    </div>
                    <div class="form-group">
                        <label class="form-label">ترك الضمان / Départ CNSS</label>
                        <input type="date" name="left_date_cnss" class="form-control" value="<?= e($employee['left_date_cnss'] ?? '') ?>">
                        <small style="color:var(--gray-500)">يوقف الضمان فقط من الشهر التالي</small>
                    </div>
                    <div class="form-group">
                        <label class="form-label">ترك المالية / Départ Finances</label>
                        <input type="date" name="left_date_finance" class="form-control" value="<?= e($employee['left_date_finance'] ?? '') ?>">
                        <small style="color:var(--gray-500)">يوقف الضريبة فقط من الشهر التالي</small>
                    </div>
                    <div class="form-group">
                        <label class="form-label">ترك صندوق التعويضات / Départ EOC <small>(ملاك)</small></label>
                        <input type="date" name="left_date_eoc" class="form-control" value="<?= e($employee['left_date_eoc'] ?? '') ?>">
                        <small style="color:var(--gray-500)">يوقف الصندوق فقط من الشهر التالي</small>
                    </div>
                </div>
                
                <h4 style="color:var(--primary);margin-top:20px;">
                    <span dir="ltr">Numéros officiels</span>
                    <div style="font-size:0.85em;font-weight:600;opacity:0.9">الأرقام الرسمية</div>
                </h4>
                
                <div class="form-row cols-3">
                    <div class="form-group">
                        <label class="form-label">N° NSSF/CNSS / رقم الضمان</label>
                        <input type="text" name="nssf_number" class="form-control" value="<?= e($employee['nssf_number']) ?>">
                    </div>
                    <div class="form-group">
                        <label class="form-label">N° Ministère des Finances / رقم وزارة المالية</label>
                        <input type="text" name="finance_ministry_number" class="form-control" value="<?= e($employee['finance_ministry_number']) ?>">
                    </div>
                    <div class="form-group">
                        <label class="form-label">N° Caisse d'indemnités / رقم صندوق التعويضات</label>
                        <input type="text" name="caisse_number" class="form-control" value="<?= e($employee['caisse_number']) ?>">
                    </div>
                </div>

                <?php if ($id > 0 && $employee['employee_type'] === 'enseignant_titulaire'): ?>
                <h4 style="color:var(--primary);margin-top:20px;">
                    <span dir="ltr">Grades exceptionnels</span>
                    <div style="font-size:0.85em;font-weight:600;opacity:0.9">الدرجات الاستثنائية</div>
                </h4>
                <div class="alert alert-info" style="font-size:13px">
                    <i class="fas fa-arrow-up"></i> إدارة الدرجات الاستثنائية (كل درجة لحالها بتاريخها) صارت في تبويب
                    <strong>«🏆 الدرجات»</strong> فوق — كل الدرجات مفصّلة مع شك-مارك وتاريخ قابل للتعديل، والدرجات المتاحة للإعطاء.
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
    
    <!-- ========== Finance Tab ========== -->
    <div class="tab-content" data-tab-content="finance">
        <?php
        // 💰 «خلّينا نشوف بالملف المالي قدّيش مجموع التنزيلات العائلية الشهرية وقيمة صندوق التعويضات وقيمة الضمان»
        // (طلبه 2026-09-10): قراءة فقط — التنزيل من المصدر الواحد familyDeductionAnnual (السنوي ÷ 12)،
        // والصندوق/الضمان من آخر شهر راتب مخزّن بالسنة المختارة (أرقام المحرّك نفسها التي بالقسيمة).
        $finSum = null;
        if (!empty($id)) {
            try {
                $fsSy = activeSchoolYear(); if ($fsSy === 'all') $fsSy = currentSchoolYear();
                // 📅 (2026-10-23 «بحسب راتب أيلول 2027» شهر مستقبلي) ⇒ آخر شهر محسوب لغاية الشهر الحالي؛ وإن لم يوجد فأقرب شهر مخزّن بالسنة
                $fsNowYm = (int)date('Y') * 100 + (int)date('n');
                $fsQ = $db->prepare("SELECT month, year, school_year, caisse_amount_lbp, cnss_amount_lbp, income_tax_lbp
                                     FROM monthly_salaries WHERE employee_id = ? AND school_year = ?
                                       AND (net_salary_lbp > 0 OR base_plus_echelon_lbp > 0)
                                     ORDER BY (year * 100 + month <= ?) DESC, (year * 100 + month <= ?) * (year * 100 + month) DESC, year ASC, month ASC LIMIT 1");
                $fsQ->execute([(int)$id, $fsSy, $fsNowYm, $fsNowYm]);
                $fsRow = $fsQ->fetch(PDO::FETCH_ASSOC);
                if (!$fsRow) {
                    $fsQ2 = $db->prepare("SELECT month, year, school_year, caisse_amount_lbp, cnss_amount_lbp, income_tax_lbp
                                          FROM monthly_salaries WHERE employee_id = ? AND (net_salary_lbp > 0 OR base_plus_echelon_lbp > 0)
                                          ORDER BY year DESC, month DESC LIMIT 1");
                    $fsQ2->execute([(int)$id]);
                    $fsRow = $fsQ2->fetch(PDO::FETCH_ASSOC);
                }
                $fsAsOf = $fsRow ? sprintf('%04d-%02d-01', (int)$fsRow['year'], (int)$fsRow['month']) : date('Y-m-01');
                $fsAnnual = (int)familyDeductionAnnual($employee['social_status'] ?? '', $employee['spouse_works'] ?? 0,
                    $employee['apply_family_deduction'] ?? 1, $fsAsOf, $employee['grant_spouse_addition'] ?? 0,
                    $employee['grant_children_addition'] ?? 0, (int)$id);
                $fsOpts = $fsRow ? ['month' => (int)$fsRow['month'], 'year' => (int)$fsRow['year']] : [];
                $finSum = [
                    'annual'  => $fsAnnual,
                    'monthly' => (int)floor($fsAnnual / 12),
                    'caisse'  => $fsRow ? (float)$fsRow['caisse_amount_lbp'] : null,
                    'cnss'    => $fsRow ? (float)$fsRow['cnss_amount_lbp'] : null,
                    'tax'     => $fsRow ? (float)$fsRow['income_tax_lbp'] : null,
                    'label'   => $fsRow ? (monthName((int)$fsRow['month'], 'ar') . ' ' . (int)$fsRow['year']) : '',
                    'opts'    => $fsOpts,
                ];
            } catch (Throwable $e) { $finSum = null; }
        }
        if ($finSum): $fsV = function ($v) use ($finSum) { return $v === null ? '—' : money($v, null, $finSum['opts']); }; ?>
        <div class="card" id="finSummaryCard">
            <div class="card-header">
                <h3>
                    <span dir="ltr"><i class="fas fa-calculator"></i> Retenues et abattement en vigueur</span>
                    <div style="font-size:0.85em;font-weight:600;opacity:0.9">المحسومات والتنزيل العائلي الساري<?= $finSum['label'] !== '' ? ' — بحسب راتب ' . e($finSum['label']) : '' ?></div>
                </h3>
            </div>
            <div class="card-body">
                <div class="form-row cols-4" style="grid-template-columns:2fr 1fr 1fr 1fr">
                    <div class="form-group" style="margin:0">
                        <label class="form-label">Abattement familial / mois / التنزيل العائلي الشهري</label>
                        <?php /* 👨‍👩‍👧 «فصلهن: الزوج قديش، الزوجة قديش، الأولاد قديش، وتحتهن المجموع» (2026-09-10) — المصدر الواحد familyDeductionBreakdown */
                        $fdB = familyDeductionBreakdown($employee + ['id' => (int)$id], $fsAsOf); [$fsK] = splitSocialStatus($employee['social_status'] ?? '');
                        $fdRows = [['الموظف الشخصي / Personnel', $fdB['personal']]];
                        if ($fsK === 'marie') $fdRows[] = ['زيادة الزوج/الزوجة / Conjoint', $fdB['spouse']];
                        /* 💰👶 (11/12/2026) قيمة الولد الواحد بالسنة × العدد — النصف إذا الزوج/الزوجة يعمل (المصدر familyDeductionUnits) */
                        $fdU1 = familyDeductionUnits($fsAsOf); $fdSws1 = (string)($employee['spouse_work_start_date'] ?? ''); $fdHalf1 = $fsK === 'marie' && (!empty($employee['spouse_works']) || ($fdSws1 >= '1900-01-01' && $fsAsOf >= $fdSws1));
                        $fdPer1 = $fdHalf1 ? $fdU1['child_half'] : $fdU1['child']; $fdCnt1 = ($fdB['children'] > 0 && $fdPer1 > 0) ? intdiv($fdB['children'], $fdPer1) : 0;
                        if ($fsK !== 'celibataire') $fdRows[] = ['الأولاد / Enfants' . ($fdCnt1 > 0 && $fdCnt1 * $fdPer1 === $fdB['children'] ? '<div id="famDedPerChild" style="font-size:11.5px;color:#14532d">الولد الواحد بالسنة: <b>' . number_format($fdPer1) . '</b> × ' . $fdCnt1 . ($fdHalf1 ? ' <span style="color:#b45309;font-weight:700">(النصف — الزوج/الزوجة يعمل)</span>' : '') . '</div>' : ($fdB['children'] > 0 && $fdHalf1 ? ' (نصف الحصة — الزوج يعمل)' : '')), $fdB['children']]; ?>
                        <table class="table" style="margin:0;font-size:12.5px" id="famDedBreakdown">
                            <thead><tr><th></th><th style="text-align:left">سنوياً</th><th style="text-align:left">شهرياً</th></tr></thead>
                            <tbody>
                            <?php foreach ($fdRows as [$lbl, $v]): ?>
                            <tr><td><?= $lbl ?></td><td style="text-align:left;white-space:nowrap"><?= number_format($v) ?></td><td style="text-align:left;white-space:nowrap"><?= number_format(intdiv($v, 12)) ?></td></tr>
                            <?php endforeach; ?>
                            <tr style="font-weight:700;background:#f1f5f9"><td>المجموع / Total</td><td style="text-align:left;white-space:nowrap"><?= number_format($fdB['total']) ?></td><td style="text-align:left;white-space:nowrap"><?= $fsV($finSum['monthly']) ?></td></tr>
                            </tbody>
                        </table>
                        <?php if ($fsK !== 'celibataire'): ?><small class="text-muted d-block" style="margin-top:4px">زيادة الزوج: <b><?= !empty($employee['grant_spouse_addition']) && empty($employee['spouse_works']) && $fsK === 'marie' ? 'نعم' : 'لا' ?></b> · تنزيل الأولاد: <b><?= !empty($employee['grant_children_addition']) ? 'نعم' : 'لا' ?></b> (بالحالة العائلية)</small><?php endif; ?>
                    </div>
                    <div class="form-group" style="margin:0">
                        <label class="form-label">Impôt sur le revenu / ضريبة الدخل الشهرية</label>
                        <div class="form-control" style="background:#fef2f2;font-weight:700"><?= $fsV($finSum['tax']) ?></div>
                    </div>
                    <div class="form-group" style="margin:0">
                        <label class="form-label">Caisse EOC 6 % / صندوق التعويضات</label>
                        <div class="form-control" style="background:#fffbeb;font-weight:700"><?= $fsV($finSum['caisse']) ?></div>
                    </div>
                    <div class="form-group" style="margin:0">
                        <label class="form-label">CNSS 3 % / الضمان الاجتماعي</label>
                        <div class="form-control" style="background:#eff6ff;font-weight:700"><?= $fsV($finSum['cnss']) ?></div>
                    </div>
                </div>
                <?php if ($finSum['caisse'] === null): ?>
                <small class="text-muted d-block" style="margin-top:8px">ما في شهر راتب مخزّن بعد لهذا الملف — الصندوق والضمان يظهران بعد أول احتساب.</small>
                <?php endif; ?>
            </div>
        </div>
        <?php endif; ?>
        <div class="card">
            <div class="card-header">
                <h3>
                    <span dir="ltr"><i class="fas fa-money-bill-wave"></i> Salaire de base</span>
                    <div style="font-size:0.85em;font-weight:600;opacity:0.9">الراتب الأساسي</div>
                </h3>
            </div>
            <div class="card-body">
                <div class="form-row cols-3">
                    <?php // ⚖️ (2026-09-18) الموظف الإداري: خيار «قانون العمل» = الحد الأدنى الساري تلقائياً (salary_labor_law) — والمستخدم يغيّره لمبلغ محدّد إن شاء
                          $modeShown = isLaborLawSalary($employee) ? 'labor_law' : $employee['salary_input_mode'];
                          $minWageNow = laborLawMinWage((int)date('n'), (int)date('Y')); ?>
                    <div class="form-group">
                        <label class="form-label">طريقة احتساب الراتب / Mode de salaire</label>
                        <select name="salary_input_mode" id="salaryModeSelect" class="form-select">
                            <option value="percent_of_lbp" data-for="enseignant_titulaire" <?= $modeShown === 'percent_of_lbp' ? 'selected' : '' ?>>📊 السلسلة حسب القانون (ملاك) / Échelle légale</option>
                            <option value="labor_law" data-for="employe" <?= $modeShown === 'labor_law' ? 'selected' : '' ?>>⚖️ قانون العمل — الحد الأدنى للأجور الساري تلقائياً / Loi du travail (SMIG)</option>
                            <option value="direct_lbp" data-for="enseignant_contractuel employe" <?= $modeShown === 'direct_lbp' ? 'selected' : '' ?>>💷 Salaire convenu en LBP / راتب تحدّده أنت بالليرة</option>
                            <option value="direct_usd" data-for="enseignant_contractuel employe" <?= $modeShown === 'direct_usd' ? 'selected' : '' ?>>💵 Salaire convenu en USD / راتب تحدّده أنت بالدولار</option>
                        </select>
                        <small class="text-muted d-block" id="salModeHint"></small>
                    </div>
                    <div class="form-group salmode-field" data-mode="labor_law">
                        <label class="form-label">الحد الأدنى للأجور الساري اليوم / SMIG en vigueur</label>
                        <input type="text" class="form-control" value="<?= e(formatLBP($minWageNow)) ?>" readonly style="background:#f1f5f9;font-weight:700">
                        <small class="text-muted d-block">يُطبَّق تلقائياً بقيمته السارية بتاريخ كل شهر (من «النِّسَب حسب التاريخ»). بدّك راتباً مختلفاً؟ اختر «راتب تحدّده أنت».</small>
                    </div>
                    <div class="form-group salmode-field" data-mode="direct_lbp">
                        <label class="form-label">الراتب المتفق عليه (ل.ل) / Salaire convenu LBP</label>
                        <input type="number" name="contract_salary_lbp" class="form-control" value="<?= (int)($employee['contract_salary_lbp'] ?? 0) ?>" step="1000" min="0">
                        <small class="text-muted d-block">يُعتمد هذا المبلغ كأساس للراتب مباشرةً للأستاذ المتعاقد.</small>
                    </div>
                    <div class="form-group salmode-field" data-mode="direct_usd">
                        <label class="form-label">Salaire en USD ($) / الراتب بالدولار</label>
                        <input type="number" name="base_salary_usd" class="form-control" value="<?= e(rtrim(rtrim(number_format((float)($employee['base_salary_usd'] ?? 0), 2, '.', ''), '0'), '.')) ?>" step="0.01" min="0">
                        <?php // 💵📅 (2026-09-21) أساس الدولار «يسري من السنة الدراسية» — قبلها يُعتمد الراتب المتفق عليه بالليرة (كشوف عبرا القديمة)
                        $usdFromSy = (string)($employee['usd_base_from_sy'] ?? '');
                        $usdSyOpts = [currentSchoolYear()];
                        if (preg_match('/^(\d{4})-(\d{4})$/', $usdSyOpts[0], $usdM)) { $usdSyOpts[] = ($usdM[1] - 1) . '-' . ($usdM[2] - 1); $usdSyOpts[] = ($usdM[1] + 1) . '-' . ($usdM[2] + 1); }
                        try { foreach ($db->query("SELECT DISTINCT school_year FROM monthly_salaries WHERE employee_id = " . (int)($employee['id'] ?? 0) . " AND school_year REGEXP '^[0-9]{4}-[0-9]{4}$'")->fetchAll(PDO::FETCH_COLUMN) as $usdSy) $usdSyOpts[] = (string)$usdSy; } catch (Exception $e) {}
                        if ($usdFromSy !== '') $usdSyOpts[] = $usdFromSy;
                        $usdSyOpts = array_unique($usdSyOpts); rsort($usdSyOpts); ?>
                        <label class="form-label mt-2">S'applique à partir de l'année scolaire / يسري من السنة الدراسية</label>
                        <select name="usd_base_from_sy" class="form-control">
                            <option value="">— كل السنوات / Toutes les années —</option>
                            <?php foreach ($usdSyOpts as $usdSy): ?><option value="<?= e($usdSy) ?>" <?= $usdSy === $usdFromSy ? 'selected' : '' ?>><?= e($usdSy) ?></option><?php endforeach; ?>
                        </select>
                        <small class="text-muted d-block">الأشهر قبل هذه السنة تبقى على «الراتب المتفق عليه (ل.ل)» — فلا تتغيّر الكشوف القديمة عند إعادة الحساب.</small>
                    </div>
                    <div class="form-group salmode-field" data-mode="percent_of_lbp">
                        <label class="form-label">أساس الراتب حسب السلسلة (ل.ل) / Échelle</label>
                        <input type="text" id="scaleSalaryDisplay" class="form-control" value="" readonly style="background:#f1f5f9;font-weight:700">
                        <small class="text-muted d-block">يُحتسب تلقائياً حسب درجة الأستاذ والقانون. النسبة:
                            <input type="number" name="base_salary_lbp_percent" value="<?= e((float)$employee['base_salary_lbp_percent'] > 0 ? $employee['base_salary_lbp_percent'] : 100) ?>" step="0.01" min="0" max="200" style="width:70px;display:inline-block" class="form-control form-control-sm"> %
                        </small>
                    </div>
                </div>
                <?php // 📅🔴 (2026-12-25 «لازم يكون دايما بداية للتاريخ») تغيير أساس متعاقد/موظف = «ابتداءً من شهر» إلزامي؛ الأشهر قبله تبقى على الأساس السابق
                $bsSteps = function_exists('empBaseSteps') ? empBaseSteps($employee) : [];
                $bsSig = function_exists('empBaseSig') ? empBaseSig($employee) : 'lbp:0';
                $bsOn = ($id > 0 && ($employee['employee_type'] ?? '') !== 'enseignant_titulaire' && $bsSig !== 'lbp:0' && $bsSig !== 'usd:0');
                if ($bsOn || $bsSteps): ?>
                <div id="baseFromBox" data-on="<?= $bsOn ? 1 : 0 ?>" style="margin-top:12px;padding:12px 14px;border:1px solid #cbd5e1;border-radius:10px;background:#f8fafc">
                    <div class="form-row cols-3" style="align-items:end">
                        <div class="form-group" style="margin:0">
                            <label class="form-label"><span class="rl-fr">Nouveau salaire à partir du mois</span><span class="rl-sep"> / </span><span class="rl-ar">الراتب الجديد ابتداءً من شهر</span></label>
                            <input type="month" name="base_from_ym" id="baseFromYm" class="form-control" value="">
                        </div>
                        <div class="form-group" style="margin:0;grid-column:span 2">
                            <small class="text-muted d-block" id="baseFromHint">إلزامي عند تغيير الراتب: الأشهر قبل هذا الشهر تبقى على المبلغ القديم ولا تتغيّر بإعادة الحساب. / Obligatoire si le salaire change : les mois précédents gardent l'ancien montant.</small>
                        </div>
                    </div>
                    <?php if ($bsSteps): ?>
                    <table class="table" style="margin:10px 0 0;max-width:640px" id="baseStepsTbl">
                        <thead><tr><th>الفترة / Période</th><th>الراتب الأساسي / Salaire de base</th><th>مسح / Supprimer</th></tr></thead>
                        <tbody>
                        <?php foreach ($bsSteps as $bsS): [$bsY, $bsM] = explode('-', $bsS['from']); ?>
                            <tr><td><span class="rl-fr">avant <?= e($bsM . '/' . $bsY) ?></span><span class="rl-sep"> / </span><span class="rl-ar">قبل <?= e($bsM . '/' . $bsY) ?></span></td><td style="font-weight:700"><?= e(empBaseStepLabel($bsS)) ?></td>
                                <td><label style="margin:0"><input type="checkbox" name="base_step_del[]" value="<?= e($bsS['from']) ?>"> مسح</label></td></tr>
                        <?php endforeach; $bsL = end($bsSteps); [$bsY, $bsM] = explode('-', $bsL['from']); ?>
                            <tr><td><span class="rl-fr">à partir de <?= e($bsM . '/' . $bsY) ?></span><span class="rl-sep"> / </span><span class="rl-ar">ابتداءً من <?= e($bsM . '/' . $bsY) ?></span></td><td style="font-weight:700"><?= e(empBaseStepLabel(['mode' => $employee['salary_input_mode'], 'lbp' => $employee['contract_salary_lbp'], 'usd' => $employee['base_salary_usd'], 'labor' => isLaborLawSalary($employee) ? 1 : 0])) ?></td><td>—</td></tr>
                        </tbody>
                    </table>
                    <?php endif; ?>
                </div>
                <script>
                (function(){
                    var box = document.getElementById('baseFromBox'); if (!box || box.getAttribute('data-on') !== '1') return;
                    var f = document.getElementById('empForm'), ym = document.getElementById('baseFromYm'); if (!f || !ym) return;
                    function sig(){
                        var m = (f.querySelector('[name="salary_input_mode"]') || {}).value || '';
                        if (m === 'labor_law') return 'labor';
                        if (m === 'direct_usd') return 'usd:' + (Math.round(parseFloat((f.querySelector('[name="base_salary_usd"]') || {}).value || 0) * 100) / 100);
                        return 'lbp:' + Math.round(parseFloat((f.querySelector('[name="contract_salary_lbp"]') || {}).value || 0));
                    }
                    var orig = sig();
                    function changed(){ var ty = (f.querySelector('[name="employee_type"]') || {}).value; return ty !== 'enseignant_titulaire' && sig() !== orig; }
                    function paint(){ var need = changed() && !ym.value; box.style.borderColor = need ? '#dc2626' : '#cbd5e1'; box.style.background = need ? '#fef2f2' : '#f8fafc'; }
                    ['input', 'change'].forEach(function(ev){ f.addEventListener(ev, paint); });
                    f.addEventListener('submit', function(e){
                        if (changed() && !ym.value) {
                            e.preventDefault(); e.stopImmediatePropagation(); paint();
                            var tab = box.closest('[data-tab-content]'); if (tab && !tab.classList.contains('active')) { var tb = document.querySelector('.tab[data-tab="' + tab.getAttribute('data-tab-content') + '"]'); if (tb) tb.click(); }
                            box.scrollIntoView({ block: 'center' }); try { ym.focus(); } catch (x) {}
                            alert('غيّرت الراتب الأساسي: اختر «ابتداءً من شهر» قبل الحفظ.\nVous avez changé le salaire de base : choisissez le mois de début avant d\'enregistrer.');
                        }
                    }, true);
                })();
                </script>
                <?php endif; ?>
                <script>
                (function(){
                    var modeSel = document.getElementById('salaryModeSelect');
                    var typeSel = document.querySelector('[name="employee_type"]');
                    // ⚖️🧑‍🏫 (2026-09-18) خيارات طريقة الراتب حسب النوع: ملاك = السلسلة فقط (مقفولة) · متعاقد = ليرة/دولار · موظف = قانون العمل/ليرة/دولار
                    function syncSalOptions(){
                        var ty = typeSel ? typeSel.value : 'enseignant_titulaire', first = null, ok = false;
                        Array.prototype.forEach.call(modeSel.options, function(o){
                            var allow = (o.getAttribute('data-for') || '').split(' ').indexOf(ty) !== -1;
                            o.hidden = !allow; o.disabled = !allow;
                            if (allow && first === null) first = o.value;
                            if (allow && o.value === modeSel.value) ok = true;
                        });
                        if (!ok && first !== null) modeSel.value = first;
                        var hint = document.getElementById('salModeHint');
                        if (ty === 'enseignant_titulaire') { modeSel.style.display = 'none'; if (hint) hint.textContent = 'الأستاذ في الملاك يخضع لسلسلة الرتب والرواتب حسب القانون — لا خيار آخر.'; }
                        else { modeSel.style.display = ''; if (hint) hint.textContent = (ty === 'employe') ? 'الموظف يخضع لقانون العمل (الحد الأدنى الساري) — وتقدر تحدّد له راتباً مختلفاً.' : 'المتعاقد راتبه تحدّده أنت بالليرة أو بالدولار.'; }
                    }
                    function syncSalMode(){
                        syncSalOptions();
                        var m = modeSel.value;
                        document.querySelectorAll('.salmode-field').forEach(function(el){
                            el.style.display = (el.getAttribute('data-mode') === m) ? '' : 'none';
                        });
                    }
                    modeSel.addEventListener('change', syncSalMode);
                    // الموظف الإداري: أخفِ حقول الأستاذ (شهادة/مواد/مرحلة/صفوف/درجة) وأظهِر نوع الوظيفة، والعكس للأستاذ.
                    function syncEmpType(){
                        var isAdmin = typeSel && typeSel.value === 'employe';
                        document.querySelectorAll('.emp-admin-only').forEach(function(el){ el.style.display = isAdmin ? '' : 'none'; });
                        document.querySelectorAll('.emp-teacher-only').forEach(function(el){ el.style.display = isAdmin ? 'none' : ''; });
                        // حقول إلزامية داخل قسم الأستاذ: انزع required عند إخفائها (وإلا يفشل الحفظ بصمت للموظف الإداري)،
                        // وأعِد نوع الوظيفة إلزامياً للموظف فقط.
                        var curGrade = document.querySelector('[name="current_grade"]');
                        if (curGrade) curGrade.required = !isAdmin;
                        var jobSel = document.getElementById('jobTitleSelect');
                        if (jobSel) jobSel.required = isAdmin;
                    }
                    // عند اختيار نوع الأستاذ: ملاك ⇐ السلسلة حسب القانون · متعاقد ⇐ ليرة متفق عليها
                    if (typeSel) typeSel.addEventListener('change', function(){
                        if (typeSel.value === 'enseignant_titulaire') modeSel.value = 'percent_of_lbp';
                        else if (typeSel.value === 'employe') modeSel.value = 'labor_law'; // ⚖️ الموظف: قانون العمل افتراضياً
                        else if (modeSel.value === 'percent_of_lbp' || modeSel.value === 'labor_law') modeSel.value = 'direct_lbp';
                        syncSalMode();
                        syncEmpType();
                    });
                    syncSalMode();
                    syncEmpType();
                })();
                </script>
                
                <div class="form-row cols-3">
                    <div class="form-group">
                        <label class="form-label">Période payée / الفترة المدفوعة بالسنة الدراسية</label>
                        <?php // 📆 (2026-09-28 p1 «أنت بس محدّدلي هيدي الفترة غلط — لازم أنا حدّد الفترة اللي بدّي ياها»): من شهر ← إلى شهر يختارهما هو
                              //    (بترتيب السنة الدراسية ت1 ← أيلول)؛ الافتراضي ت1 ← أيلول (12 شهراً). العدد يُشتقّ تلقائياً.
                              $pmFrom = (int)($employee['pay_from_month'] ?? 10) ?: 10; $pmTo = (int)($employee['pay_to_month'] ?? 9) ?: 9;
                              $pmOpts = function (int $sel) { $h = ''; foreach ([10,11,12,1,2,3,4,5,6,7,8,9] as $m) $h .= '<option value="' . $m . '"' . ($m === $sel ? ' selected' : '') . '>' . e(monthName($m, 'fr', true) . ' / ' . monthName($m, 'ar')) . '</option>'; return $h; }; ?>
                        <div class="pay-period" style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">
                            <span style="color:var(--gray-600);font-size:12.5px;white-space:nowrap">De / من شهر</span>
                            <select name="pay_from_month" id="payFromMonth" class="form-select" style="width:auto;min-width:170px" onchange="window.msaPayPeriod&&msaPayPeriod()"><?= $pmOpts($pmFrom) ?></select>
                            <span style="color:var(--gray-600);font-size:12.5px;white-space:nowrap">À / إلى شهر</span>
                            <select name="pay_to_month" id="payToMonth" class="form-select" style="width:auto;min-width:170px" onchange="window.msaPayPeriod&&msaPayPeriod()"><?= $pmOpts($pmTo) ?></select>
                            <strong id="payPeriodCount" style="color:#1F4E5F;white-space:nowrap"></strong>
                        </div>
                        <small style="display:block;color:var(--gray-500);margin-top:4px">الافتراضي ت1 ← أيلول (12 شهراً) · أنت تحدّد أوّل شهر وآخر شهر يُدفع له بالسنة الدراسية — الرواتب تُحسب لهذه الفترة فقط</small>
                        <script>
                        window.msaPayPeriod = function () {
                            var f = document.getElementById('payFromMonth'), t = document.getElementById('payToMonth'), c = document.getElementById('payPeriodCount');
                            if (!f || !t || !c) return;
                            var idx = function (m) { return (parseInt(m, 10) + 2) % 12; };
                            if (idx(t.value) < idx(f.value)) t.value = f.value; // «إلى» قبل «من» ⇒ شهر واحد
                            var n = idx(t.value) - idx(f.value) + 1;
                            c.textContent = n + ' mois / ' + n + ' ' + (n >= 3 && n <= 10 ? 'أشهر' : 'شهراً');
                        };
                        msaPayPeriod();
                        </script>
                    </div>
                    <div class="form-group">
                        <label class="form-label">13ème mois / شهر التعويض</label>
                        <label class="switch">
                            <?php // 🎁 (2026-10-19 «إذا حطيت شهر التعويض لازم كمان تحطهن تلقائياً، وإذا ما بدي أعطيه عليهن شيلهن»): تشغيل شهر 13 يشعل الخيارين تلقائياً؛ يبقى بإمكانه إطفاء أيٍّ منهما ?>
                            <input type="checkbox" id="has13" name="has_13th_month" value="1" <?= $employee['has_13th_month'] ? 'checked' : '' ?> onchange="document.getElementById('m13opts').style.display=this.checked?'block':'none';if(this.checked){document.getElementById('m13ex').checked=true;document.getElementById('m13ai').checked=true;}">
                            <span class="slider"></span>
                        </label>
                        <div id="m13opts" style="display:<?= $employee['has_13th_month'] ? 'block' : 'none' ?>;margin-top:8px;padding:8px 10px;background:#f8fafc;border:1px solid var(--gray-200);border-radius:6px">
                            <div style="font-size:12px;color:var(--gray-600);margin-bottom:4px">شهر التعويض = الراتب الأساسي + الأجر الإضافي والمكافأة والمساعدة تلقائياً — <strong>دائماً بلا أي محسومات ولا نقل ولا تعويض عائلي</strong>. شِل العلامة عمّا لا تريد إعطاءه معه:</div>
                            <label style="display:block;font-size:13px;margin-bottom:3px"><input type="checkbox" id="m13ex" name="m13_include_extra" value="1" <?= !empty($employee['m13_include_extra']) ? 'checked' : '' ?>> + الأجر الإضافي / Supplément de salaire</label>
                            <label style="display:block;font-size:13px"><input type="checkbox" id="m13ai" name="m13_include_aide" value="1" <?= !empty($employee['m13_include_aide']) ? 'checked' : '' ?>> + المكافأة والمساعدة / Prime &amp; aide</label>
                        </div>
                    </div>
                </div>
                
                <h4 style="color:var(--primary);margin-top:20px;">
                    <span dir="ltr">Allocations familiales (exonérées de toutes retenues)</span>
                    <div style="font-size:0.85em;font-weight:600;opacity:0.9">التعويضات العائلية (معفاة من كل المحسومات)</div>
                </h4>
                <p style="color:var(--gray-500);font-size:13px;">معفاة من كل المحسومات والضرائب</p>
                <?php /* 👨‍👩‍👧 (2026-09-20) القانون بلسان المستخدم: التعويض العائلي ≠ التنزيل العائلي بالضريبة؛ لا يُقسَّم بين الزوجين؛
                         الملاك من المدرسة (إن أُعطي) · المتعاقد لا يستحقّ (قانون المعلمين) · موظف قانون العمل من الضمان */ ?>
                <details class="emp-help emp-help-box" style="font-size:12.5px;color:var(--gray-600);line-height:1.7">
                    <summary><strong>ⓘ Allocations familiales ≠ abattement familial · التعويض العائلي ≠ التنزيل العائلي</strong></summary>
                    <div dir="ltr" style="text-align:left"><strong>Allocations familiales ≠ abattement familial (impôt)</strong> — jamais partagées entre les époux.</div>
                    <div dir="rtl" style="text-align:right"><strong>التعويض العائلي غير التنزيل العائلي بالضريبة</strong> — لا يُقسَّم بين الزوجين أبداً. المصدر حسب الفئة:
                    <strong>ملاك</strong> من المدرسة · <strong>متعاقد</strong> لا يستحقّ (قانون المعلمين — لا يُحسب له) · <strong>موظف</strong> خاضع لقانون العمل من الضمان.
                    يُحسب لكل شهر ضمن المدّة «من شهر ← إلى شهر» تلقائياً؛ لإيقافه حطّ «إلى شهر» (لا تصفّر المبلغ).</div>
                </details>

                <div class="form-row cols-2">
                    <div class="form-group">
                        <label class="form-label">Allocation épouse (L.L) / تعويض الزوجة</label>
                        <input type="number" name="family_allowance_spouse_lbp" class="form-control" value="<?= (int)$employee['family_allowance_spouse_lbp'] ?>" min="0">
                        <label class="d-flex justify-between align-center" style="margin-top:6px">
                            <span><strong>احتساب تعويض الزوج/الزوجة</strong> / Compter
                                <small style="display:block;color:var(--gray-500)">مطفأ = لا يُدفع تعويض الزوجة (والزوج/الزوجة العامل لا تعويض له تلقائياً)</small></span>
                            <label class="switch"><input type="checkbox" name="count_spouse_allowance" value="1" <?= !isset($employee['count_spouse_allowance']) || $employee['count_spouse_allowance'] ? 'checked' : '' ?>><span class="slider"></span></label>
                        </label>
                        <?php /* 👫 مدّة تعويض الزوجة لحالها (2026-09-20 «تاريخ الزوجة لحال وتاريخ الأولاد لحال») */ ?>
                        <div class="form-row cols-2" style="margin-top:8px">
                            <div class="form-group mb-0"><label class="form-label">Du mois / من شهر</label>
                                <input type="month" name="family_allowance_spouse_from" class="form-control" value="<?= e(substr((string)($employee['family_allowance_spouse_from'] ?? ''), 0, 7)) ?>"></div>
                            <div class="form-group mb-0"><label class="form-label">Au mois / إلى شهر</label>
                                <input type="month" name="family_allowance_spouse_to" class="form-control" value="<?= e(substr((string)($employee['family_allowance_spouse_to'] ?? ''), 0, 7)) ?>"></div>
                        </div>
                        <small style="display:block;color:var(--gray-500);margin-top:4px">مدّة تعويض الزوجة لحالها · فارغ مع مبلغ = من أوّل شهر غير مدفوع · «إلى» فارغ = مستمرّ</small>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Allocation enfants (L.L) / تعويض الأولاد</label>
                        <?php $pcV = (int)($employee['family_allowance_per_child_lbp'] ?? 0); /* 🧒× 10/12/2026 */ ?>
                        <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;margin-bottom:6px">
                            <span style="white-space:nowrap;font-weight:700">Par enfant / للولد الواحد</span>
                            <input type="number" name="family_allowance_per_child_lbp" id="famPerChild" class="form-control" value="<?= $pcV ?: '' ?>" min="0" style="max-width:170px">
                            <span style="white-space:nowrap;font-weight:700">× <span id="famNbKids"><?= (int)($employee['number_of_children'] ?? 0) ?></span> <small>ولد</small> =</span>
                        </div>
                        <input type="number" name="family_allowance_children_lbp" id="famChildrenTot" class="form-control" value="<?= (int)$employee['family_allowance_children_lbp'] ?>" min="0"<?= $pcV ? ' readonly style="background:#f1f5f9"' : '' ?>>
                        <small style="display:block;color:var(--gray-500);margin-top:3px">اكتب مبلغ الولد الواحد والبرنامج بيضربه بعدد الأولاد (خانة «عدد الأولاد» بالوضع العائلي). فارغ = المجموع بيبقى متل ما هو مكتوب.</small>
                        <script>
                        (function(){ var pc=document.getElementById('famPerChild'), tot=document.getElementById('famChildrenTot'), nbS=document.getElementById('famNbKids'), nb=document.querySelector('input[name=number_of_children]');
                            if(!pc||!tot) return;
                            function upd(){ var n=nb?(parseInt(nb.value,10)||0):(parseInt(nbS.textContent,10)||0), v=parseInt(pc.value,10)||0; nbS.textContent=n;
                                if(v>0){ tot.value=v*n; tot.readOnly=true; tot.style.background='#f1f5f9'; } else { tot.readOnly=false; tot.style.background=''; }
                                tot.dispatchEvent(new Event('input',{bubbles:true})); }
                            pc.addEventListener('input',upd); if(nb) nb.addEventListener('input',upd);
                        })();
                        </script>
                        <label class="d-flex justify-between align-center" style="margin-top:6px">
                            <span><strong>احتساب تعويض الأولاد</strong> / Compter
                                <small style="display:block;color:var(--gray-500)">أدخِل المبلغ الكامل — <strong>لا يُقسَّم</strong> بين الزوجين (الذي يُقسَّم هو تنزيل الأولاد بالضريبة)</small></span>
                            <label class="switch"><input type="checkbox" name="count_children_allowance" value="1" <?= !isset($employee['count_children_allowance']) || $employee['count_children_allowance'] ? 'checked' : '' ?>><span class="slider"></span></label>
                        </label>
                        <?php /* 👫 مدّة تعويض الأولاد لحالها (2026-09-20 «لازم نحطّ تاريخ من ← إلى وبيضلّ ياخد» ثم «تاريخ الزوجة لحال وتاريخ الأولاد لحال») */ ?>
                        <div class="form-row cols-2" style="margin-top:8px">
                            <div class="form-group mb-0"><label class="form-label">Du mois / من شهر</label>
                                <input type="month" name="family_allowance_children_from" class="form-control" value="<?= e(substr((string)($employee['family_allowance_children_from'] ?? ''), 0, 7)) ?>"></div>
                            <div class="form-group mb-0"><label class="form-label">Au mois / إلى شهر</label>
                                <input type="month" name="family_allowance_children_to" class="form-control" value="<?= e(substr((string)($employee['family_allowance_children_to'] ?? ''), 0, 7)) ?>"></div>
                        </div>
                        <small style="display:block;color:var(--gray-500);margin-top:4px">مدّة تعويض الأولاد لحالها · فارغ مع مبلغ = من أوّل شهر غير مدفوع (لا يُعدَّل شهر مدفوع) · «إلى» فارغ = مستمرّ</small>
                    </div>
                </div>
                <?php // 🧮 «لازم يكون بملف الموظف بجانب التعويضات العائلية تعطيني المجموع كمان» (2026-09-20): المجموع الشهري = زوجة + أولاد
                      //    (المصدر الواحد familyAllowanceForMonth لهذا الشهر: الفئة + المدّتان + الزرّان + الزوج العامل) + مجموع مباشر بالـJS وأنت تكتب
                      $famTotNow = isset($employee['id']) ? familyAllowanceForMonth($employee, (int)date('n'), (int)date('Y')) : 0;
                      $famTotLbl = 'الساري هذا الشهر';
                      // المدّة لم تبدأ بعد (طانيوس: من تشرين الأول والشهر أيلول) ⇒ اعرض الساري من أوّل شهر بالمدّة بدل «0» المحيّر
                      $famK0 = isset($employee['id']) ? familyAllowanceFromKeyMin($employee) : null;
                      if ($famTotNow === 0 && $famK0 !== null && $famK0 > (int)date('Y') * 12 + (int)date('n')) {
                          $famTotNow = familyAllowanceForMonth($employee, (($famK0 - 1) % 12) + 1, intdiv($famK0 - 1, 12));
                          $famTotLbl = 'الساري من ' . sprintf('%04d-%02d', intdiv($famK0 - 1, 12), (($famK0 - 1) % 12) + 1);
                      }
                      $famTotRaw = (int)($employee['family_allowance_spouse_lbp'] ?? 0) + (int)($employee['family_allowance_children_lbp'] ?? 0); ?>
                <div id="famAllowTotal" style="margin-top:10px;padding:10px 12px;background:#eff6ff;border:1px solid #bfdbfe;border-radius:6px;display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap">
                    <span><strong>Total allocations familiales / مجموع التعويضات العائلية</strong>
                        <small style="display:block;color:var(--gray-600)">زوجة + أولاد شهرياً — <?= e($famTotLbl) ?> بحسب المدّتين والزرّين: <strong id="famTotNow"><?= number_format($famTotNow) ?></strong> ل.ل</small></span>
                    <span style="font-size:18px;font-weight:700;color:var(--primary);white-space:nowrap"><span id="famTotSum"><?= number_format($famTotRaw) ?></span> ل.ل</span>
                </div>
                <script>
                (function(){
                    var sp=document.querySelector('input[name=family_allowance_spouse_lbp]'), ch=document.querySelector('input[name=family_allowance_children_lbp]'), out=document.getElementById('famTotSum');
                    if(!sp||!ch||!out) return;
                    function upd(){ var v=(parseInt(sp.value,10)||0)+(parseInt(ch.value,10)||0); out.textContent=v.toLocaleString('en-US'); }
                    sp.addEventListener('input',upd); ch.addEventListener('input',upd);
                })();
                </script>

                <?php /* 📅💱 (2026-09-24 «أوقات خلال السنة بتتغيّر قيمة التعويض من شهر لشهر — بختار أي شهر وبحطّ القيمة، وإذا ما غيّرتها بتضلّ هي ذاتها»)
                         تغييرات شهرية: كل سطر = النوع + من شهر + المبلغ الجديد؛ يسري من شهره حتى التغيير التالي (0 = يوقف). المصدر الواحد familyAllowanceKindAmount */
                      $faChgRows = ($id > 0) ? familyAllowanceChangesRows((int)$id) : []; ?>
                <div id="faChgBox" style="margin-top:14px;padding:10px 12px;background:#fffbeb;border:1px solid #fde68a;border-radius:6px">
                    <input type="hidden" name="fa_chg_set" value="1">
                    <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap">
                        <strong><i class="fas fa-calendar-days"></i> Nouvelles lois — montant dès le mois / القوانين الجديدة — المبلغ من شهر</strong>
                        <button type="button" class="btn btn-sm btn-light" onclick="faChgAdd()"><i class="fas fa-plus"></i> Nouvelle loi / قانون جديد</button>
                    </div>
                    <small style="display:block;color:var(--gray-600);margin:4px 0 8px">المبلغ فوق هو البداية. من الشهر الذي تختاره يسري المبلغ الجديد ويبقى هو نفسه بكل الأشهر بعده حتى تغيّره بشهر آخر · 0 = يوقف من ذلك الشهر · «إلى شهر» فوق ينهي المبلغ القديم فقط: قانون جديد بعده يبدأ من شهره · الأولاد: اكتب مبلغ <b>الولد الواحد</b> والبرنامج يضربه بعدد الأولاد.</small>
                    <table class="table" style="margin:0;font-size:13px" id="faChgTable">
                        <thead><tr><th>Type / النوع</th><th>Dès le mois / من شهر</th><th>Par enfant / للولد الواحد</th><th>Montant total (L.L) / المجموع</th><th style="width:60px"></th></tr></thead>
                        <tbody>
                        <?php /* 👁 18/12/2026 («وديما اللي قبلو كمان يضل مبين»): سطر البداية (مبلغ الملفّ) ظاهر دائماً فوق التغييرات */
                              $faB = $id > 0 ? ($employee ?? []) : []; $faBf = fn($d) => (preg_match('/^(\d{4})-(\d{2})/', (string)$d, $mm) && $d >= '1900-01-01') ? $mm[2] . '/' . $mm[1] : '—';
                              foreach (['children' => 'الأولاد / Enfants', 'spouse' => 'الزوجة / Épouse'] as $bk => $bl): $bAmt = (int)($faB["family_allowance_{$bk}_lbp"] ?? 0); if ($bAmt <= 0) continue; $bPc = $bk === 'children' ? (int)($faB['family_allowance_per_child_lbp'] ?? 0) : 0; ?>
                            <tr class="fa-chg-base" style="background:#f8fafc;color:#475569"><td><?= $bl ?> <small>— البداية</small></td><td><?= e($faBf($faB["family_allowance_{$bk}_from"] ?? '')) ?></td><td><?= $bPc > 0 ? number_format($bPc) : '' ?></td><td><b><?= number_format($bAmt) ?></b></td><td></td></tr>
                        <?php endforeach; ?>
                        <?php foreach ($faChgRows as $i => $cr): ?>
                            <tr>
                                <td><select name="fa_chg[<?= $i ?>][kind]" class="form-select form-select-sm"><option value="children" <?= $cr['kind'] === 'children' ? 'selected' : '' ?>>الأولاد / Enfants</option><option value="spouse" <?= $cr['kind'] === 'spouse' ? 'selected' : '' ?>>الزوجة / Épouse</option></select></td>
                                <td><input type="month" name="fa_chg[<?= $i ?>][from]" class="form-control" value="<?= e($cr['from']) ?>" required></td>
                                <td><input type="number" name="fa_chg[<?= $i ?>][unit]" class="form-control fa-chg-unit" value="<?= ($cr['unit'] ?? null) !== null ? (int)$cr['unit'] : '' ?>" min="0" placeholder="للولد الواحد"></td>
                                <td><input type="number" name="fa_chg[<?= $i ?>][amt]" class="form-control fa-chg-amt" value="<?= (int)$cr['amt'] ?>" min="0"></td>
                                <td><button type="button" class="btn btn-sm btn-danger" onclick="this.closest('tr').remove()" title="حذف"><i class="fas fa-trash"></i></button></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                    <?php if (!$faChgRows): ?><div id="faChgEmpty" style="color:var(--gray-500);font-size:12.5px;padding:6px 0">لا قوانين جديدة — المبلغ نفسه كل الأشهر ضمن المدّة.</div><?php endif; ?>
                </div>
                <script>
                function faChgAdd(){
                    var tb=document.querySelector('#faChgTable tbody'), n=Date.now(), tr=document.createElement('tr'), em=document.getElementById('faChgEmpty'); if(em) em.remove();
                    tr.innerHTML='<td><select name="fa_chg['+n+'][kind]" class="form-select form-select-sm"><option value="children">الأولاد / Enfants</option><option value="spouse">الزوجة / Épouse</option></select></td>'
                      +'<td><input type="month" name="fa_chg['+n+'][from]" class="form-control" required></td>'
                      +'<td><input type="number" name="fa_chg['+n+'][unit]" class="form-control fa-chg-unit" min="0" placeholder="للولد الواحد"></td>'
                      +'<td><input type="number" name="fa_chg['+n+'][amt]" class="form-control fa-chg-amt" min="0" placeholder="المجموع"></td>'
                      +'<td><button type="button" class="btn btn-sm btn-danger" onclick="this.closest(\'tr\').remove()"><i class="fas fa-trash"></i></button></td>';
                    tb.appendChild(tr); tr.querySelector('input[type=month]').focus(); faChgMaj(tr);
                }
                /* 🧒 18/12/2026: الأولاد ⇒ «للولد الواحد» × عدد الأولاد بالملفّ = المجموع (للعرض هنا، والسيرفر يحسبه عند الحفظ) · الزوجة ⇒ المجموع فقط */
                function faChgMaj(tr){ var k=tr.querySelector('select'), u=tr.querySelector('.fa-chg-unit'), a=tr.querySelector('.fa-chg-amt'); if(!k||!u||!a) return;
                    var enf=k.value==='children', nb=parseInt((document.querySelector('[name=number_of_children]')||{}).value,10)||0; u.style.visibility=enf?'':'hidden'; if(!enf) u.value='';
                    if(enf && u.value!=='' && nb>0 && tr.dataset.touche==='1') a.value=(parseInt(u.value,10)||0)*nb; }
                document.getElementById('faChgTable').addEventListener('input',function(ev){ var tr=ev.target.closest('tr'); if(!tr) return; if(ev.target.classList.contains('fa-chg-unit')) tr.dataset.touche='1'; if(ev.target.classList.contains('fa-chg-amt')){ var u=tr.querySelector('.fa-chg-unit'); if(u) u.value=''; } faChgMaj(tr); });
                document.getElementById('faChgTable').addEventListener('change',function(ev){ var tr=ev.target.closest('tr'); if(tr && ev.target.tagName==='SELECT') faChgMaj(tr); });
                [].forEach.call(document.querySelectorAll('#faChgTable tbody tr'),faChgMaj);
                </script>

                <?php /* «الحفظ دغري بس قدّام يلي غيّرتو»: زرّ حفظ بنفس التبويب — يحفظ ملف الأستاذ كاملاً */ ?>
                <div style="margin-top:18px"><button type="submit" class="btn btn-success btn-sm"><i class="fas fa-save"></i> Enregistrer / <bdi>حفظ</bdi></button></div>
            </div>
        </div>
    </div>
    
    <!-- ========== Bonuses Tab — المكان الواحد للمكافآت والمساعدات والنقل ========== -->
    <?php
    // (2026-09-11) «صفحة المكافآت والمساعدات بدها ترتيب لأن مش واضح كيفية استعمالها»:
    // كانت البنود موزّعة على ثلاثة أماكن (محرّر بالتبويب المالي + جدول قراءة هنا + صفحة bonuses.php مستقلة).
    // صار هذا التبويب هو المكان الواحد: قسم لكل نوع (الأجر الإضافي · مكافأة ومساعدة · النقل شهري/يومي)
    // مع شرح كيف بتشتغل ومعاينة حيّة للشهري (قانون النسبة ÷1500 × سعر الشهر). bonuses.php تحوّل إلى هنا.
    $pvBase = 0.0; $pvRate = 0.0;
    if ($id > 0) {
        try {
            $pvSy = activeSchoolYear(); if ($pvSy === 'all') $pvSy = currentSchoolYear();
            $pvNowYm = (int)date('Y') * 100 + (int)date('n');   // 📅 (2026-10-23) الأساس من آخر شهر محسوب لغاية اليوم (لا شهر مستقبلي)
            $pvQ = $db->prepare("SELECT base_plus_echelon_lbp FROM monthly_salaries WHERE employee_id = ? AND school_year = ? AND base_plus_echelon_lbp > 0 ORDER BY (year * 100 + month <= ?) DESC, (year * 100 + month <= ?) * (year * 100 + month) DESC, year ASC, month ASC LIMIT 1");
            $pvQ->execute([(int)$id, $pvSy, $pvNowYm, $pvNowYm]);
            $pvBase = (float)$pvQ->fetchColumn();
            $pvRate = (float)getExchangeRate();
        } catch (Throwable $e) { $pvBase = 0.0; $pvRate = 0.0; }
    }
    $bonusSection = function ($type, $titleFr, $titleAr, $hint) use ($bonuses) {
        $rows = $bonuses[$type] ?? []; ?>
        <div class="bnSection" style="margin-top:16px;padding:14px 16px;border:1px solid var(--gray-200);border-radius:10px;background:#fff">
            <h4 style="color:var(--primary);margin:0 0 2px">
                <span dir="ltr"><?= $titleFr ?></span>
                <div style="font-size:0.85em;font-weight:600;opacity:0.9"><?= $titleAr ?></div>
            </h4>
            <p style="color:var(--gray-500);font-size:13px;margin:0 0 8px"><?= $hint ?></p>
            <div class="table-wrapper">
                <table class="table" style="min-width:760px">
                    <thead><tr>
                        <th>Valeur / القيمة</th><th>Devise / العملة</th><th>Montant ou % / مبلغ أو نسبة</th><th>Du mois / من شهر</th><th>Au mois / إلى شهر</th><th>Mensuel ≈ / الشهري ≈</th><th></th>
                    </tr></thead>
                    <tbody id="bnBody_<?= $type ?>">
                        <?php foreach ($rows as $r) echo renderBonusRow($r, $type);
                        if (!$rows): ?><tr class="bnEmpty"><td colspan="7" style="color:var(--gray-400)">Aucune ligne / لا يوجد — اضغط «إضافة سطر»</td></tr><?php endif; ?>
                    </tbody>
                </table>
            </div>
            <button type="button" class="btn btn-light btn-sm" onclick="addBnRow('<?= $type ?>')"><i class="fas fa-plus"></i> Ajouter une ligne / إضافة سطر</button>
            <template id="bnTpl_<?= $type ?>"><?= renderBonusRow(null, $type) ?></template>
        </div>
    <?php }; ?>
    <div class="tab-content" data-tab-content="bonuses">
        <div class="card">
            <div class="card-header">
                <h3>
                    <span dir="ltr"><i class="fas fa-gift"></i> Primes, aides & transport</span>
                    <div style="font-size:0.85em;font-weight:600;opacity:0.9">المكافآت والمساعدات والنقل</div>
                </h3>
                <?php if ($id > 0 && canEdit()): ?>
                    <a href="<?= BASE_URL ?>pages/bulk_allowances.php?sch=<?= (int)($employee['school_id'] ?? 0) ?>#baOnePct" class="btn btn-light btn-sm" title="لكل فئة رقمها دفعة وحدة: الملاك نسبتهم، المتعاقدون نسبتهم أو مبلغهم، الموظفون رقمهم">
                        <i class="fas fa-users"></i> Pour toute l'école / لكل المدرسة دفعة وحدة (لكل فئة رقمها)
                    </a>
                <?php endif; ?>
            </div>
            <div class="card-body">
                <?php if ($id == 0): ?>
                    <div class="alert alert-info">
                        <i class="fas fa-info-circle"></i> Enregistrez d'abord l'employé, puis ajoutez les primes / احفظ الأستاذ أولاً، ثم أضِف المكافآت والنقل من هذا التبويب.
                    </div>
                <?php else: ?>
                <?php /* 🌍 (2026-10-23) الشرح مطويّ «ⓘ» حتى لا يقطع البنود — يُفتح عند الحاجة */ ?>
                <details class="emp-help emp-help-box" style="font-size:13px;line-height:1.7">
                    <summary><strong style="color:var(--primary)">ⓘ Comment ça marche / كيف بتشتغل هالصفحة</strong></summary>
                    <ul style="margin:6px 0 0;padding-inline-start:20px">
                        <li>البنود هنا تخصّ <strong>السنة الدراسية المختارة بالأعلى (<?= e(activeSchoolYear() === 'all' ? currentSchoolYear() : activeSchoolYear()) ?>)</strong> وتدخل بالراتب الشهري تلقائياً.</li>
                        <li>ثلاثة أنواع، لكلٍّ قسمه: <strong>➕ الأجر الإضافي</strong> · <strong>💰 مكافأة ومساعدة</strong> · <strong>🚌 تعويض النقل</strong> (شهري مقطوع <em>أو</em> يومي).</li>
                        <li>كل سطر = قيمة (ل.ل أو $ أو نسبة٪ من الأساس) + <strong>من شهر إلى شهر</strong>. «كل السنة» = يُدفع كل الأشهر. إذا تغيّرت القيمة خلال السنة أضِف سطراً لكل فترة. <strong>مبلغ بالدولار + مبلغ بالليرة معاً</strong> = سطران بنفس الفترة (يُجمعان).</li>
                        <li>النسبة٪ تُحسب حسب القانون: الأساس ÷ <?= e(officialUsdRateLbl()) ?> × النسبة ← دولار ← × سعر صرف الشهر ← داون للمليون. المعاينة بعمود «الشهري ≈».</li>
                        <li>بعد <strong>«حفظ»</strong> يعيد البرنامج حساب رواتب السنة تلقائياً. حذف سطر (✕) ثم حفظ = يُصفَّر من الأشهر.</li>
                    </ul>
                </details>
                <input type="hidden" name="bonus_editor" value="1">

                <?php
                $bonusSection('prime_fixe', '➕ Supplément de salaire', 'الأجر الإضافي',
                    'الإضافي الشهري فوق الأساس (مبلغ مقطوع، أو نسبة٪ من الأساس تتحرّك مع الدرجة). <b>جزء بالدولار وجزء بالليرة؟</b> سطران بنفس الفترة (سطر $ + سطر ل.ل) والبرنامج بيجمعهم. يدخل بحساب الضمان والصندوق والضريبة كالراتب.');
                $bonusSection('aide_complementaire', '💰 Prime & aide', 'مكافأة ومساعدة',
                    'مكافأة أو مساعدة شهرية (مبلغ أو نسبة٪). تُعامَل بحسب إعدادات المحسومات (يمكن استثناؤها من الصندوق بتبويب «محسومات»).');
                ?>

                <div class="bnSection" style="margin-top:16px;padding:14px 16px;border:1px solid var(--gray-200);border-radius:10px;background:#fff">
                    <h4 style="color:var(--primary);margin:0 0 2px">
                        <span dir="ltr">🚌 Transport</span>
                        <div style="font-size:0.85em;font-weight:600;opacity:0.9">تعويض النقل</div>
                    </h4>
                    <p style="color:var(--gray-500);font-size:13px;margin:0 0 8px">طريقتان — استعمل <strong>واحدة</strong> منهما: (أ) مبلغ شهري مقطوع، أو (ب) قيمة يومية يحسبها البرنامج بعدد أيام الحضور.</p>
                    <h5 style="color:var(--gray-700);margin:10px 0 4px;font-size:14px">
                        <span dir="ltr">A) Transport mensuel (forfait)</span>
                        <div style="font-size:0.9em;font-weight:600;opacity:0.9">أ) نقل شهري مقطوع</div>
                    </h5>
                    <div class="table-wrapper">
                        <table class="table" style="min-width:760px">
                            <thead><tr>
                                <th>Valeur / القيمة</th><th>Devise / العملة</th><th>Montant ou % / مبلغ أو نسبة</th><th>Du mois / من شهر</th><th>Au mois / إلى شهر</th><th>Mensuel ≈ / الشهري ≈</th><th></th>
                            </tr></thead>
                            <tbody id="bnBody_transport_complement">
                                <?php foreach (($bonuses['transport_complement'] ?? []) as $r) echo renderBonusRow($r, 'transport_complement');
                                if (empty($bonuses['transport_complement'])): ?><tr class="bnEmpty"><td colspan="7" style="color:var(--gray-400)">Aucune ligne / لا يوجد — اضغط «إضافة سطر»</td></tr><?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                    <button type="button" class="btn btn-light btn-sm" onclick="addBnRow('transport_complement')"><i class="fas fa-plus"></i> Ajouter une ligne / إضافة سطر</button>
                    <template id="bnTpl_transport_complement"><?= renderBonusRow(null, 'transport_complement') ?></template>

                <?php
                // بذور محرّر فترات النقل اليومي: الفترات الموجودة، وإلا القيمة القديمة (العمود) كفترة كاملة السنة.
                $tdSeed = [];
                foreach (($bonuses['transport_daily'] ?? []) as $r) {
                    $tdSeed[] = [
                        'value'    => rtrim(rtrim(number_format((float)$r['amount'], 2, '.', ''), '0'), '.'),
                        'currency' => (($r['currency'] ?? 'LBP') === 'USD') ? 'USD' : 'LBP',
                        'from'     => (int)($r['start_month'] ?: 10),
                        'to'       => (int)($r['end_month'] ?: 9),
                    ];
                }
                if (!$tdSeed && (float)($employee['transport_daily_amount'] ?? 0) > 0) {
                    $tdSeed[] = [
                        'value'    => rtrim(rtrim(number_format((float)$employee['transport_daily_amount'], 2, '.', ''), '0'), '.'),
                        'currency' => (($employee['transport_daily_currency'] ?? 'LBP') === 'USD') ? 'USD' : 'LBP',
                        'from'     => 10, 'to' => 9,
                    ];
                }
                ?>
                <h5 style="color:var(--gray-700);margin:18px 0 4px;font-size:14px">
                    <span dir="ltr">B) Transport journalier</span>
                    <div style="font-size:0.9em;font-weight:600;opacity:0.9">ب) نقل يومي — البرنامج يحسب الشهري = اليومي × الأيام × الأسابيع</div>
                </h5>
                <p style="color:var(--gray-500);font-size:13px;margin:0 0 8px">
                    اكتب <strong>قيمة اليوم الواحد</strong>. أضِف سطراً لكل فترة إذا تغيّرت القيمة خلال السنة. (اتركه فاضياً إذا النقل شهري مقطوع.)
                </p>
                <div class="form-row cols-2">
                    <div class="form-group">
                        <label class="form-label">أيام بالأسبوع / Jours/sem.</label>
                        <input type="number" id="trDays" name="transport_days_per_week" class="form-control" value="<?= (int)($employee['transport_days_per_week'] ?? 0) ?>" min="0" max="7">
                        <small class="text-muted">إذا 0 يُعتمد «أيام الحضور» من تبويب التوظيف</small>
                    </div>
                    <div class="form-group">
                        <label class="form-label">عدد الأسابيع / Semaines</label>
                        <input type="number" id="trWeeks" name="transport_weeks" class="form-control" value="<?= rtrim(rtrim(number_format((float)($employee['transport_weeks'] ?? 4),1,'.',''),'0'),'.') ?>" step="0.5" min="0">
                    </div>
                </div>
                <div class="table-wrapper">
                    <table class="table" style="min-width:560px">
                        <thead><tr>
                            <th>Valeur journalière / القيمة اليومية</th><th>Devise / العملة</th><th>De (mois) / من شهر</th><th>À (mois) / إلى شهر</th><th>Mensuel ≈ / الشهري ≈</th><th></th>
                        </tr></thead>
                        <tbody id="tLinesBody"></tbody>
                    </table>
                </div>
                <button type="button" class="btn btn-light btn-sm" onclick="addTLine()"><i class="fas fa-plus"></i> أضِف فترة نقل / Ajouter</button>
                <p style="font-size:12px;color:var(--gray-500);margin-top:6px">كل فترة تُحسب بشهورها فقط؛ الأيام والأسابيع مشتركة للكل.</p>
                <script>
                (function(){
                    var MONTHS=['','Janvier','Février','Mars','Avril','Mai','Juin','Juillet','Août','Septembre','Octobre','Novembre','Décembre'];
                    var ORDER=[10,11,12,1,2,3,4,5,6,7,8,9]; var ti=0;
                    var SEED=<?= json_encode($tdSeed) ?>;
                    function mOpts(sel){var o='';ORDER.forEach(function(m){o+='<option value="'+m+'"'+(m==sel?' selected':'')+'>'+MONTHS[m]+'</option>';});return o;}
                    function fmt(n){ return n.toLocaleString('en-US',{maximumFractionDigits:2}); }
                    function sharedDW(){
                        var trDays=parseFloat((document.getElementById('trDays')||{}).value)||0;
                        var attDays=parseFloat((document.getElementById('daysPerWeek')||{}).value)||0;
                        var days=trDays>0?trDays:attDays;
                        var w=parseFloat((document.getElementById('trWeeks')||{}).value)||0; if(w<=0) w=4;
                        return {days:days,w:w};
                    }
                    function calcRow(tr){
                        var val=parseFloat(tr.querySelector('.tdVal').value)||0;
                        var cur=tr.querySelector('.tdCur').value;
                        var dw=sharedDW(); var m=val*dw.days*dw.w;
                        tr.querySelector('.tdMonthly').textContent = val>0 ? (fmt(m)+' '+(cur==='USD'?'$':'ل.ل')) : '—';
                    }
                    function calcAll(){
                        document.querySelectorAll('#tLinesBody tr').forEach(calcRow);
                        var first=document.querySelector('#tLinesBody tr'); var dt=document.getElementById('dpwTransport');
                        if(dt){ if(first){ var v=parseFloat(first.querySelector('.tdVal').value)||0; var dw=sharedDW();
                            dt.textContent = v>0 ? ('تعويض النقل الشهري ≈ '+fmt(v*dw.days*dw.w)+' ('+dw.days+' يوم × '+dw.w+' أسبوع)') : ''; } else dt.textContent=''; }
                    }
                    window.addTLine=function(val,cur,from,to){
                        from=from||10;to=to||9;cur=cur||'LBP';val=(val===undefined||val===null?'':val);
                        var i=ti++; var tr=document.createElement('tr');
                        tr.innerHTML='<td><input type="number" step="0.01" min="0" name="tlines['+i+'][value]" class="form-control tdVal" value="'+val+'" style="min-width:100px"></td>'
                          +'<td><select name="tlines['+i+'][currency]" class="form-select tdCur"><option value="LBP"'+(cur=='LBP'?' selected':'')+'>ل.ل</option><option value="USD"'+(cur=='USD'?' selected':'')+'>$</option></select></td>'
                          +'<td><select name="tlines['+i+'][from]" class="form-select">'+mOpts(from)+'</select></td>'
                          +'<td><select name="tlines['+i+'][to]" class="form-select">'+mOpts(to)+'</select></td>'
                          +'<td class="tdMonthly" style="white-space:nowrap;color:var(--primary)">—</td>'
                          +'<td><button type="button" class="btn btn-sm btn-danger" onclick="this.closest(\'tr\').remove();">✕</button></td>';
                        document.getElementById('tLinesBody').appendChild(tr);
                        tr.querySelector('.tdVal').addEventListener('input',calcAll);
                        tr.querySelector('.tdCur').addEventListener('change',calcAll);
                        calcRow(tr);
                    };
                    if(SEED.length){ SEED.forEach(function(s){ addTLine(s.value,s.currency,s.from,s.to); }); } else { addTLine(); }
                    ['trDays','trWeeks','daysPerWeek'].forEach(function(id){var el=document.getElementById(id); if(el){el.addEventListener('input',calcAll); el.addEventListener('change',calcAll);}});
                    calcAll();
                })();
                </script>
                </div>

                <div style="margin-top:18px">
                    <button type="submit" class="btn btn-success"><i class="fas fa-save"></i> حفظ المكافآت والنقل / Enregistrer</button>
                </div>

                <script>
                (function(){
                    var BASE=<?= json_encode((float)$pvBase) ?>, RATE=<?= json_encode((float)$pvRate) ?>, OFFICIAL=<?= json_encode((float)officialUsdRate()) ?>;
                    function fmt(n){ return Math.round(n).toLocaleString('en-US'); }
                    function preview(tr){
                        var out=tr.querySelector('.bnPrev'); if(!out) return;
                        var v=parseFloat(tr.querySelector('.bnVal').value)||0;
                        var curEl=tr.querySelector('.bnCur'); var cur=curEl.value;
                        var vtEl=tr.querySelector('.bnVt'); var vt=vtEl?vtEl.value:'amount';
                        // النسبة٪ بلا عملة (تُحسب بالليرة حسب القانون) — نخفيها بصرياً فقط، تبقى مرسَلة لتبقى المصفوفات متراصفة
                        curEl.style.visibility = (vt==='percent') ? 'hidden' : 'visible';
                        if(v<=0){ out.textContent='—'; return; }
                        if(vt==='percent'){
                            if(!(BASE>0) || !(RATE>0)){ out.textContent=v+'٪ من الأساس (يُحسب عند الحفظ)'; return; }
                            var usd=Math.floor((BASE/OFFICIAL)*(v/100)); var lbp=Math.floor(usd*RATE); lbp=Math.floor(lbp/1000000)*1000000;
                            out.innerHTML='≈ '+fmt(lbp)+' ل.ل <small dir="ltr" style="color:var(--gray-500);font-weight:400;unicode-bidi:isolate;display:inline-block">('+fmt(BASE)+' ÷ '+fmt(OFFICIAL)+' × '+v+'% = $'+fmt(usd)+' × '+fmt(RATE)+')</small>';
                        } else if(cur==='USD'){
                            out.innerHTML = (RATE>0) ? ('≈ '+fmt(Math.floor(v*RATE))+' ل.ل <small dir="ltr" style="color:var(--gray-500);font-weight:400;unicode-bidi:isolate;display:inline-block">($'+fmt(v)+' × '+fmt(RATE)+')</small>') : ('$'+fmt(v));
                        } else { out.textContent=fmt(v)+' ل.ل'; }
                    }
                    function previewAll(){ document.querySelectorAll('.bnRow').forEach(preview); }
                    window.addBnRow=function(type){
                        var body=document.getElementById('bnBody_'+type), tpl=document.getElementById('bnTpl_'+type); if(!body||!tpl) return;
                        var em=body.querySelector('.bnEmpty'); if(em) em.remove();
                        body.insertAdjacentHTML('beforeend', tpl.innerHTML);
                        var tr=body.lastElementChild; preview(tr);
                        var inp=tr.querySelector('.bnVal'); if(inp) inp.focus();
                    };
                    var pane=document.querySelector('.tab-content[data-tab-content="bonuses"]');
                    if(pane){ pane.addEventListener('input', function(e){ var tr=e.target.closest('.bnRow'); if(tr) preview(tr); });
                              pane.addEventListener('change', function(e){ var tr=e.target.closest('.bnRow'); if(tr) preview(tr); }); }
                    previewAll();
                })();
                </script>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- ========== Deductions Tab ========== -->
    <div class="tab-content" data-tab-content="deductions">
        <div class="card">
            <div class="card-header">
                <h3>
                    <span dir="ltr"><i class="fas fa-percent"></i> Configuration des bases de retenues</span>
                    <div style="font-size:0.85em;font-weight:600;opacity:0.9">إعداد أسس المحسومات</div>
                </h3>
            </div>
            <div class="card-body">
                <div class="alert alert-info">
                    <i class="fas fa-info-circle"></i>
                    Choisissez les composants soumis à chaque type de retenue. Les allocations familiales sont toujours exonérées.
                </div>
                
                <div class="form-row cols-3 ded-3row">
                    <!-- Tax -->
                    <div class="card" style="margin:0;">
                        <div class="card-header" style="background:#fef2f2;">
                            <h3 style="color:var(--danger)">
                                <span dir="ltr"><i class="fas gov-ic gov-mof"></i> Impôt sur le revenu</span>
                                <div style="font-size:0.85em;font-weight:600;opacity:0.9">ضريبة الدخل</div>
                            </h3>
                        </div>
                        <div class="card-body">
                            <label class="d-flex justify-between align-center mb-3">
                                <span><strong>خاضع للضريبة</strong> / Soumis à l'impôt</span>
                                <label class="switch"><input type="checkbox" name="tax_subject" value="1" <?= $employee['tax_subject'] ? 'checked' : '' ?>><span class="slider"></span></label>
                            </label>
                            <label class="d-flex justify-between align-center mb-3">
                                <span><strong>تطبيق التنزيل العائلي</strong> / Abattement familial
                                    <small style="display:block;color:var(--gray-500)">مطفأ = الضريبة تُحسب بلا تنزيل عائلي لهذا الموظف</small></span>
                                <label class="switch"><input type="checkbox" name="apply_family_deduction" value="1" <?= !isset($employee['apply_family_deduction']) || $employee['apply_family_deduction'] ? 'checked' : '' ?>><span class="slider"></span></label>
                            </label>
                            <?php /* زيادة الزوج/تنزيل الأولاد انتقلا إلى «الحالة العائلية» بالتبويب الشخصي (2026-09-10) — مجموعة وحدة بلا تكرار */ ?>
                            <p style="font-size:12px;color:var(--gray-500)">Inclure dans la base:</p>
                            <label><input type="checkbox" name="tax_includes_echelon" value="1" <?= $employee['tax_includes_echelon'] ? 'checked' : '' ?>> الدرجة والتدرّج / Échelon</label><br>
                            <label><input type="checkbox" name="tax_includes_extra" value="1" <?= $employee['tax_includes_extra'] ? 'checked' : '' ?>> الأجر الإضافي / Supplément</label><br>
                            <label><input type="checkbox" name="tax_includes_prime_aide" value="1" <?= $employee['tax_includes_prime_aide'] ? 'checked' : '' ?>> مكافأة ومساعدة / Prime &amp; aide</label>
                        </div>
                    </div>
                    
                    <!-- CNSS -->
                    <div class="card" style="margin:0;">
                        <div class="card-header" style="background:#eff6ff;">
                            <h3 style="color:var(--info)">
                                <span dir="ltr"><i class="fas gov-ic gov-cnss"></i> CNSS (3%)</span>
                                <div style="font-size:0.85em;font-weight:600;opacity:0.9">الضمان الاجتماعي (٣٪)</div>
                            </h3>
                        </div>
                        <div class="card-body">
                            <label class="d-flex justify-between align-center mb-3">
                                <span><strong>خاضع للضمان</strong> / Inscrit à la CNSS</span>
                                <label class="switch"><input type="checkbox" name="cnss_subject" value="1" <?= $employee['cnss_subject'] ? 'checked' : '' ?>><span class="slider"></span></label>
                            </label>
                            <?php // 🌍⚖️ (2026-11-16) فروع الضمان الثلاثة: مضوّى/مطفأ تلقائياً حسب القانون (الجنسيّة والفئة) وله أن يغيّر بيده — اختياره يُحفظ ويغلب (cnss_br_* ؛ NULL = حسب القانون)
                                $brLaw = cnssBranchLaw($employee); $brIsEmp = ($employee['employee_type'] ?? '') === 'employe';
                                $brRows = ['maladie' => ['المرض والأمومة', 'Maladie-maternité', '3٪ + 8٪'], 'family' => ['التعويضات العائلية', 'Allocations familiales', '6٪'], 'eos' => ['تعويض نهاية الخدمة', 'Fin de service', '8,5٪']]; ?>
                            <div id="cnssBranches" style="margin:0 0 12px;padding:8px 10px 26px;border:1px dashed #93c5fd;border-radius:10px;background:#f8fbff">
                                <input type="hidden" name="cnss_br_present" value="1">
                                <div style="font-size:12px;color:var(--gray-500)">فروع الضمان — تلقائياً حسب القانون، وبتقدر تغيّر</div>
                                <div dir="ltr" style="font-size:11px;color:var(--gray-500);margin-bottom:6px;text-align:end">Branches CNSS — selon la loi, modifiables</div>
                                <div id="cnssBrNote" style="font-size:12px;color:#1d4ed8;margin-bottom:8px"></div>
                                <?php foreach ($brRows as $bk => [$bAr, $bFr, $bPct]): $bOn = cnssBranchOn($employee, $bk); $bDis = ($bk !== 'maladie' && !$brIsEmp); ?>
                                <label class="d-flex justify-between align-center cnss-br-row" style="margin-bottom:6px;<?= $bDis ? 'opacity:.45;pointer-events:none' : '' ?>">
                                    <span><strong><?= $bAr ?></strong> <span style="color:var(--gray-500)"><?= $bPct ?></span> / <?= $bFr ?></span>
                                    <label class="switch"><input type="checkbox" name="cnss_br_<?= $bk ?>" value="1" data-branch="<?= $bk ?>" <?= ($bOn && !$bDis) ? 'checked' : '' ?>><span class="slider"></span></label>
                                </label>
                                <?php endforeach; ?>
                            </div>
                            <?php $natSynJs = []; foreach (natOptions() as $nk => $no) foreach (array_merge([$nk, $no['m'], $no['f'], $no['fm'], $no['ff']], $no['syn']) as $nw) $natSynJs[natNorm($nw)] = $nk; ?>
                            <script>
                            (function(){
                                var sel = document.getElementById('natSel'), cus = document.getElementById('natCustom'), gen = document.querySelector('[name="gender"]'),
                                    typ = document.getElementById('employeeTypeHidden'), box = document.getElementById('cnssBranches');
                                if (!sel || !cus || !box) return;
                                var SYN = <?= json_encode($natSynJs, JSON_UNESCAPED_UNICODE) ?>;
                                function norm(s){ s = String(s || '').toLowerCase().trim().replace(/[ً-ْـ]/g, '').replace(/[أإآ]/g, 'ا').replace(/ة/g, 'ه').replace(/ى/g, 'ي').replace(/[éèê]/g, 'e').replace(/\s+/g, ''); return s.replace(/^ال/, ''); }
                                function natKey(){ if (sel.value !== 'other') return sel.value; return SYN[norm(cus.value)] || 'other'; }
                                function law(){ var isEmp = !!typ && typ.value === 'employe', k = natKey(); return { maladie: 1, family: isEmp ? 1 : 0, eos: (isEmp && (k === 'lebanese' || k === 'palestinian')) ? 1 : 0, isEmp: isEmp }; }
                                function boxes(){ return box.querySelectorAll('input[data-branch]'); }
                                function note(){
                                    var L = law(), t = '', man = false;
                                    if (!L.isEmp) t = 'التعويضات العائلية ونهاية الخدمة للموظف (قانون العمل) فقط.';
                                    else if (!L.eos) t = 'غير لبناني: نهاية الخدمة مطفأة حسب القانون (المادة 9 من قانون الضمان).';
                                    boxes().forEach(function(c){ var b = c.getAttribute('data-branch'); if ((b === 'maladie' || L.isEmp) && c.checked !== !!L[b]) man = true; });
                                    if (man) t += (t ? ' ' : '') + '✋ اختيارك بإيدك غير القانون — بيبقى متل ما حطّيتو.';
                                    document.getElementById('cnssBrNote').textContent = t;
                                }
                                function applyLaw(){ var L = law(); boxes().forEach(function(c){ var b = c.getAttribute('data-branch'), na = (b !== 'maladie' && !L.isEmp), row = c.closest('.cnss-br-row'); if (row) { row.style.opacity = na ? '.45' : ''; row.style.pointerEvents = na ? 'none' : ''; } c.checked = !na && !!L[b]; }); note(); }
                                function relabel(){ var f = !!gen && (gen.value === 'f' || gen.value === 'd'); Array.prototype.forEach.call(sel.options, function(o){ var l = o.getAttribute(f ? 'data-f' : 'data-m'); if (l) o.textContent = l; }); }
                                sel.addEventListener('change', function(){ cus.style.display = sel.value === 'other' ? '' : 'none'; applyLaw(); });
                                cus.addEventListener('input', applyLaw);
                                if (gen) gen.addEventListener('change', relabel);
                                if (typ) typ.addEventListener('change', applyLaw);
                                box.addEventListener('change', function(ev){ if (ev.target && ev.target.getAttribute && ev.target.getAttribute('data-branch')) note(); });
                                relabel(); note();
                            })();
                            </script>
                            <p style="font-size:12px;color:var(--gray-500)">Inclure dans la base:</p>
                            <label><input type="checkbox" name="cnss_includes_echelon" value="1" <?= $employee['cnss_includes_echelon'] ? 'checked' : '' ?>> الدرجة والتدرّج / Échelon</label><br>
                            <label><input type="checkbox" name="cnss_includes_extra" value="1" <?= $employee['cnss_includes_extra'] ? 'checked' : '' ?>> الأجر الإضافي / Supplément</label><br>
                            <label><input type="checkbox" name="cnss_includes_prime_aide" value="1" <?= $employee['cnss_includes_prime_aide'] ? 'checked' : '' ?>> مكافأة ومساعدة / Prime &amp; aide</label>
                        </div>
                    </div>
                    
                    <!-- EOC -->
                    <div class="card" style="margin:0;">
                        <div class="card-header" style="background:#fffbeb;">
                            <h3 style="color:var(--warning)">
                                <span dir="ltr"><i class="fas gov-ic gov-eoc"></i> Caisse EOC (6%)</span>
                                <div style="font-size:0.85em;font-weight:600;opacity:0.9">صندوق التعويضات (٦٪)</div>
                            </h3>
                        </div>
                        <div class="card-body">
                            <label class="d-flex justify-between align-center mb-3">
                                <span><strong>خاضع لصندوق التعويضات</strong> / Soumis à la Caisse</span>
                                <label class="switch"><input type="checkbox" name="eoc_subject" value="1" <?= $employee['eoc_subject'] ? 'checked' : '' ?>><span class="slider"></span></label>
                            </label>
                            <p style="font-size:12px;color:var(--gray-500)">* Enseignant titulaire uniquement</p>
                            <label><input type="checkbox" name="eoc_includes_echelon" value="1" <?= $employee['eoc_includes_echelon'] ? 'checked' : '' ?>> الدرجة والتدرّج / Échelon</label><br>
                            <label><input type="checkbox" name="eoc_includes_extra" value="1" <?= $employee['eoc_includes_extra'] ? 'checked' : '' ?>> الأجر الإضافي / Supplément</label><br>
                            <label><input type="checkbox" name="eoc_includes_prime_aide" value="1" <?= $employee['eoc_includes_prime_aide'] ? 'checked' : '' ?>> مكافأة ومساعدة / Prime &amp; aide</label>
                            <?php // 🏛️💼 (2026-11-08 «لازم نوجدهن بالبرنامج»): خانات بيانات الصندوق بصيغة منصّته — فارغة = تُستنتَج من الشهادة والمرحلة التي يعلّم فيها
                                require_once __DIR__ . '/../includes/eoc_portal.php'; eocEnsureColumns($db);
                                $eocSug = ['cert' => eocCertFromDiploma($employee['diploma'] ?? null), 'cat' => eocCatFromEmp($employee), 'phase' => eocPhaseFromNiveau($employee['niveau_scolaire'] ?? null)];
                                $eocSel = function (string $name, array $opts, $cur, int $sug, string $empty) { $h = '<select name="' . $name . '" class="form-select"><option value="">' . e($empty . ($sug && isset($opts[$sug]) ? ' — تلقائياً: ' . $opts[$sug] : '')) . '</option>'; foreach ($opts as $v => $l) $h .= '<option value="' . $v . '"' . ((int)$cur === (int)$v && (int)$cur ? ' selected' : '') . '>' . e($l) . '</option>'; return $h . '</select>'; }; ?>
                            <div class="emp-teacher-only" style="margin-top:12px;padding-top:10px;border-top:1px dashed #fcd34d">
                                <strong style="display:block;margin-bottom:6px">بيانات الأستاذ عند الصندوق / Données pour la Caisse <small style="font-weight:400;color:var(--gray-600)">(كما بقوائم منصّة caisseindemnite.com — تُستعمل بالبيان العام والمالي)</small></strong>
                                <div class="form-row cols-3">
                                    <div class="form-group" style="margin:0"><label class="form-label">الشهادة عند الصندوق / Certificat (Caisse)</label><?= $eocSel('eoc_certificate_id', eocCertOptions(), $employee['eoc_certificate_id'] ?? 0, $eocSug['cert'], 'من الشهادة') ?></div>
                                    <div class="form-group" style="margin:0"><label class="form-label">الفئة / Catégorie</label><?= $eocSel('eoc_category_id', eocCatOptions(), $employee['eoc_category_id'] ?? 0, $eocSug['cat'], 'من المرحلة') ?></div>
                                    <div class="form-group" style="margin:0"><label class="form-label">المرحلة / Phase</label><?= $eocSel('eoc_phase_id', eocPhaseOptions(), $employee['eoc_phase_id'] ?? 0, $eocSug['phase'], 'من المرحلة') ?></div>
                                </div>
                                <div style="margin-top:8px"><label><input type="checkbox" name="eoc_trainee" value="1" <?= !empty($employee['eoc_trainee']) ? 'checked' : '' ?>> متمرن / Stagiaire <small style="color:var(--gray-600)">(لا مساهمة للمدرسة بالبيان المالي)</small></label>
                                    <label style="margin-inline-start:16px"><input type="checkbox" name="eoc_contribution" value="1" <?= !empty($employee['eoc_contribution']) ? 'checked' : '' ?>> مساهمة / Contribution <small style="color:var(--gray-600)">(لا محسوم على الأستاذ)</small></label></div>
                            </div>
                            <?php // 🏛️½ (2026-11-16) نصف الأجر الإضافي بأوّل شهر الملاك — لهذا الأستاذ وحده: يتبع مدرسته، أو مضوّى، أو مطفأ
                                ensureEocHalfExtraColumns20261116();
                                $heEmp = $employee['eoc_half_extra'] ?? null; $heEmp = ($heEmp === null || $heEmp === '') ? '' : (string)(int)$heEmp;
                                $heSch = eocHalfExtraSchoolFrom((int)($employee['school_id'] ?? 0)); ?>
                            <div class="emp-teacher-only" style="margin-top:12px;padding-top:10px;border-top:1px dashed #fcd34d">
                                <input type="hidden" name="eoc_half_extra_present" value="1">
                                <label class="form-label" style="margin-bottom:4px;display:block;white-space:normal"><strong>نصف الأجر الإضافي مع نصف الأساسي بأوّل شهر الملاك</strong><br><small dir="ltr">½ du supplément à l'entrée au cadre</small></label>
                                <select name="eoc_half_extra" class="form-select" style="max-width:420px">
                                    <option value="" <?= $heEmp === '' ? 'selected' : '' ?>>يتبع المدرسة — <?= $heSch !== '' ? 'مضوّى من ' . e($heSch) : 'مطفأ' ?> / Selon l'école</option>
                                    <option value="1" <?= $heEmp === '1' ? 'selected' : '' ?>>مضوّى لهذا الأستاذ / Oui pour cet enseignant</option>
                                    <option value="0" <?= $heEmp === '0' ? 'selected' : '' ?>>مطفأ لهذا الأستاذ / Non pour cet enseignant</option>
                                </select>
                                <p style="font-size:12px;color:var(--gray-600);margin:6px 0 0">إذا غيّرتو هون بيتغيّر لهالأستاذ بس؛ باقي الأساتذة بيبقوا على خيار المدرسة (صفحة المدرسة).</p>
                            </div>
                            <?php // 🧾 (2026-10-12) اختياري: نصف الراتب (أساس + درجة، بلا إضافي) لصندوق التعويضات بشهر تشرين الأول من سنة يحدّدها المستخدم
                                $ehsY = (int)($employee['eoc_half_salary_year'] ?? 0);
                                $ehsCur = (int)substr((string)(activeSchoolYear() === 'all' ? currentSchoolYear() : activeSchoolYear()), 0, 4);
                                $ehsYears = range(max($ehsCur + 2, $ehsY ?: 0), min($ehsCur - 15, $ehsY ?: $ehsCur), -1); ?>
                            <div class="emp-teacher-only" style="margin-top:12px;padding-top:10px;border-top:1px dashed #fcd34d">
                                <label class="d-flex justify-between align-center" style="gap:10px">
                                    <span><strong>حسم نصف الراتب لصندوق التعويضات بشهر تشرين الأول</strong> / Retenue d'un demi-salaire pour la Caisse (octobre)</span>
                                    <label class="switch"><input type="checkbox" name="eoc_half_salary_on" id="eocHalfOn" value="1" <?= $ehsY ? 'checked' : '' ?>><span class="slider"></span></label>
                                </label>
                                <div id="eocHalfYearWrap" style="margin-top:8px;<?= $ehsY ? '' : 'display:none' ?>">
                                    <label class="form-label" style="margin-bottom:4px">السنة / Année <small>(يُحسم بتشرين الأول من هذه السنة فقط)</small></label>
                                    <select name="eoc_half_salary_year" class="form-select" style="max-width:160px">
                                        <?php foreach ($ehsYears as $yy): ?><option value="<?= $yy ?>" <?= ($ehsY ? $yy === $ehsY : $yy === $ehsCur) ? 'selected' : '' ?>><?= $yy ?></option><?php endforeach; ?>
                                    </select>
                                </div>
                                <p style="font-size:12px;color:var(--gray-600);margin:6px 0 0">اختياري ومطفأ افتراضياً. عند تفعيله: نصف (الأساس + الدرجة) بلا الأجر الإضافي يُحسم مرّة واحدة بتشرين الأول من السنة المختارة ويُقيَّد لصندوق التعويضات (خانة «صندوق الدرجة») ويُنزَّل من وعاء الضريبة — تماماً كحسم الترسيم بالقانون. لا يُحسم مرّتين إذا صادف شهر ترسيم.</p>
                                <script>(function(){var c=document.getElementById('eocHalfOn'),w=document.getElementById('eocHalfYearWrap');if(c&&w){c.addEventListener('change',function(){w.style.display=c.checked?'':'none';});}})();</script>
                            </div>
                        </div>
                    </div>
                </div>

                <?php
                    $empAge = ageOnDate($employee['birth_date'] ?? '');
                    $emp64Date = emp64Date((array)$employee);
                ?>
                <div class="card" style="margin-top:16px;border:1px solid #fed7aa;">
                    <div class="card-header" style="background:#fff7ed;">
                        <h3 style="color:#b45309;">
                            <span dir="ltr"><i class="fas fa-hourglass-half"></i> Âge de la retraite (64 ans)
                                <?php if ($empAge !== null): ?><span class="badge" style="background:<?= empPast64((array)$employee) ? '#b45309' : '#64748b' ?>;color:#fff">العمر: <?= (int)$empAge ?> سنة</span><?php endif; ?>
                                <?php if ($emp64Date): ?><span class="badge" style="background:#b45309;color:#fff">تاريخ بلوغ 64: <?= e(displayDMY($emp64Date)) ?></span><?php endif; ?>
                            </span>
                            <div style="font-size:0.85em;font-weight:600;opacity:0.9">بلوغ سنّ الـ64</div>
                        </h3>
                    </div>
                    <div class="card-body">
                        <?php /* ⚖️ 26/11/2026: تلقائياً بالقانون — لا مفتاح. */ $a64d = emp64Date((array)$employee); $a64ok = empPast64((array)$employee, date('Y-m-t')); ?>
                        <p style="margin:0 0 6px"><strong><?= $a64ok ? 'بلغ الـ64 بتاريخ ' . e(displayDMY($a64d)) . ' — محسومات التقاعد موقوفة تلقائياً من ذلك الشهر' : ($a64d !== '' ? 'يبلغ الـ64 بتاريخ ' . e(displayDMY($a64d)) : 'تاريخ الولادة غير مسجّل') ?></strong></p>
                        <p style="font-size:12px;color:var(--gray-600);margin:0">
                            تلقائياً بالقانون — لا مفتاح ولا قرار: من <strong>شهر بلوغ 64</strong> تتوقّف للأستاذ <strong>الملاك</strong> محسومات صندوق التعويضات ٦٪ <strong>عنه وعن المدرسة</strong>، وللموظف نهاية الخدمة ٨,٥٪ (المدرسة). الضمان وضريبة الدخل يبقيان. الأشهر السابقة تبقى كما هي. إن ترك العمل يُسجَّل تاريخ الترك.
                        </p>
                    </div>
                </div>

                <div class="form-group mt-4">
                    <label class="form-label">Notes / ملاحظات</label>
                    <textarea name="notes" class="form-control" rows="3"><?= e($employee['notes']) ?></textarea>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Save buttons — 🌍 (2026-10-23) شريط ثابت أسفل الشاشة يظهر بوضع التعديل فقط؛ لا «إلغاء» بوضع العرض -->
    <div class="card emp-savebar">
        <div class="card-body d-flex justify-between">
            <a href="<?= BASE_URL ?>pages/employees.php<?= $id > 0 ? '?action=edit&id=' . (int)$id : '' ?>" class="btn btn-light emp-cancel">
                <i class="fas fa-times"></i> Annuler / إلغاء
            </a>
            <button type="submit" id="empSaveBtn" class="btn btn-primary btn-lg">
                <i class="fas fa-save"></i> Enregistrer / حفظ
            </button>
        </div>
    </div>
</form>

<?php if ($id > 0 && $employee['employee_type'] === 'enseignant_titulaire'): ?>
<!-- لائحة الدرجات: تظهر فقط تحت تبويب «🏆 الدرجات» (مخفية افتراضياً؛ يتحكّم بها gradesTabToggle أدناه) -->
<div class="card" id="gradesPanel" style="margin-top:18px;display:none">
    <div class="card-header" style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px">
        <h3>
            <span dir="ltr"><i class="fas fa-layer-group"></i> Échelons de l'enseignant — modifier / enregistrer / supprimer chaque échelon</span>
            <div style="font-size:0.85em;font-weight:600;opacity:0.9">درجات الأستاذ — قدّام كل درجة: تعديل / حفظ / حذف</div>
        </h3>
        <a href="<?= BASE_URL ?>pages/grades.php?employee_id=<?= $id ?>" class="btn btn-sm btn-light no-print">
            <i class="fas fa-up-right-from-square"></i> Page complète des échelons / صفحة الدرجات الكاملة (قوانين/تدرّج)
        </a>
    </div>
    <div class="card-body">
        <?php renderGradeChecklist($employee, 'employee'); ?>
    </div>
</div>
<script>
// إظهار لائحة الدرجات فقط عند فتح تبويب «الدرجات» (البانل خارج النموذج، فنتحكّم به يدوياً).
(function () {
    var gp = document.getElementById('gradesPanel');
    var tabsWrap = document.querySelector('.tabs');
    if (!gp || !tabsWrap) return;
    function sync(name) { gp.style.display = (name === 'grades') ? '' : 'none'; }
    tabsWrap.addEventListener('click', function (e) {
        var b = e.target.closest('.tab');
        if (b && b.getAttribute('data-tab')) sync(b.getAttribute('data-tab'));
    });
    var t = new URLSearchParams(location.search).get('tab');   // بعد الحفظ يرجع لنفس التبويب
    sync(t || 'personal');
})();
</script>
<?php endif; ?>

<?php
// ملاحظة: قفل ملف الأستاذ صار عبر السكربت المشترك assets/js/form-lock.js
// (class="lockedit" على الفورم + زر «تعديل» في الشريط العلوي عبر data-lockedit-for).
?>
<script>
/* 🌍 (2026-10-23 ترتيب ملف الأستاذ) ① النصّ الشارح الطويل تحت الحقل يصير «ⓘ توضيح» مطويّاً حتى لا يقطع الحقول ولا يغيّر ارتفاع السطر
   ② التسمية سطر واحد (CSS) ⇒ نصّها الكامل بالتلميح ③ وضع التعديل ينعكس على الفورم (is-editing) ليظهر شريط الحفظ وكبسة الإلغاء */
(function () {
    var form = document.getElementById('empForm'); if (!form) return;
    form.querySelectorAll('.form-group > small, .form-group > div > small').forEach(function (sm) {
        if (sm.closest('details') || sm.querySelector('input, select, button, a.btn')) return;
        if ((sm.textContent || '').trim().length < 110) return;
        var d = document.createElement('details'); d.className = 'emp-help';
        var s = document.createElement('summary'); s.textContent = 'ⓘ توضيح / Explication';
        sm.parentNode.insertBefore(d, sm); d.appendChild(s); d.appendChild(sm);
    });
    form.querySelectorAll('label.form-label').forEach(function (l) { if (!l.title) l.title = (l.textContent || '').replace(/\s+/g, ' ').trim(); });
    // form-lock.js يعلن الحالة على الفورم: data-lock-state = locked | open
    function sync() { var st = form.getAttribute('data-lock-state'); var editing = st ? (st === 'open') : !form.classList.contains('lockedit'); form.classList.toggle('is-editing', !!editing); var h = document.querySelector('.emp-hero'); if (h) h.classList.toggle('is-editing', !!editing); }
    sync(); new MutationObserver(sync).observe(form, { attributes: true, attributeFilter: ['data-lock-state'] }); setTimeout(sync, 300);
    document.addEventListener('click', function (ev) { var m = document.getElementById('ehMenu'); if (m && !m.contains(ev.target)) m.classList.remove('open'); });
    // 📌 ارتفاع شريط التبويبات ⇒ عناوين البطاقات تلتصق تحته
    function tabsH() { var t = document.querySelector('.tabs.emp-tabs'); document.documentElement.style.setProperty('--emp-tabs-h', (t ? Math.ceil(t.getBoundingClientRect().height) : 0) + 'px'); }
    tabsH(); window.addEventListener('resize', tabsH); setTimeout(tabsH, 500);
    // 📐 الحقل بعرض محتواه (قدّ الكلمة + هامش) — يكبر أثناء الكتابة
    var skip = { date: 1, month: 1, file: 1, checkbox: 1, radio: 1, range: 1, color: 1, hidden: 1 };
    function fit(el) { if (skip[el.type]) return; var v = String(el.value || el.placeholder || ''); var n = Math.max(9, Math.min(60, v.length + 4)); el.style.width = n + 'ch';   /* +4: الخطّ العريض أوسع من ch فلا تُقصّ آخر حرف */ el.classList.add('emp-fit'); }
    var FIT_SEL = '.form-group > input.form-control, .name-pair .pair > input.form-control';
    function fitAll() { form.querySelectorAll(FIT_SEL).forEach(fit); }
    fitAll(); form.addEventListener('input', function (ev) { if (ev.target.matches(FIT_SEL)) fit(ev.target); });
    form.addEventListener('change', function (ev) { if (ev.target.matches(FIT_SEL)) fit(ev.target); });
})();
</script>

<?php
// خريطة السلسلة (درجة → راتب) للإصدار الساري — لعرض الراتب فوراً عند اختيار الدرجة
$scaleMap = scaleSalaryMap();
?>
<script>
var SALARY_SCALE = <?= json_encode($scaleMap) ?>;
function scaleSalaryJS(grade) {
    grade = parseFloat(grade); if (isNaN(grade) || grade < 1) return null;
    var lo = Math.floor(grade), hi = Math.ceil(grade), frac = grade - lo;
    // 🔴 (2026-10-23) قاعدة نصف الدرجة (قراره 2026-06-21): الراتب على الدرجة الكاملة (floor) بلا استيفاء — كان العرض يستوفي (36.5 ⇒ 3,157,500) بينما المحرّك 3,100,000
    var vLo = SALARY_SCALE[lo];
    if (vLo == null) return null;
    return Math.round(vLo);
}
function fmtLBP(n) { return n == null ? '—' : n.toLocaleString('en-US') + ' L.L'; }
function refreshGradeSalaries() {
    document.querySelectorAll('.grade-salary').forEach(function (el) {
        var inp = document.querySelector('input[name="' + el.getAttribute('data-grade-for') + '"]');
        if (!inp) return;
        var s = scaleSalaryJS(inp.value);
        el.textContent = s == null ? '' : ('= ' + fmtLBP(s) + ' / شهرياً');
    });
    // عرض أساس الراتب حسب السلسلة (للملاك) انطلاقاً من الدرجة الحالية × النسبة
    var disp = document.getElementById('scaleSalaryDisplay');
    if (disp) {
        var cur = document.querySelector('input[name="current_grade"]');
        var pctEl = document.querySelector('input[name="base_salary_lbp_percent"]');
        var s = cur ? scaleSalaryJS(cur.value) : null;
        var pct = pctEl && parseFloat(pctEl.value) > 0 ? parseFloat(pctEl.value) / 100 : 1;
        disp.value = s == null ? '—' : fmtLBP(Math.round(s * pct));
    }
}
(function () {
    var dip = document.querySelector('select[name="diploma"]');
    var startEl = document.querySelector('input[name="starting_grade"]');
    var curEl = document.querySelector('input[name="current_grade"]');
    if (startEl) startEl.addEventListener('input', refreshGradeSalaries);
    if (curEl) curEl.addEventListener('input', refreshGradeSalaries);
    var pctEl = document.querySelector('input[name="base_salary_lbp_percent"]');
    if (pctEl) pctEl.addEventListener('input', refreshGradeSalaries);
    if (dip && startEl) {
        dip.addEventListener('change', function () {
            var opt = dip.options[dip.selectedIndex];
            var g = parseFloat(opt.getAttribute('data-grade'));
            var immediate = opt.getAttribute('data-immediate') === '1';
            if (!isNaN(g)) {
                startEl.value = g;
                if (curEl && (curEl.value === '' || parseFloat(curEl.value) <= g)) {
                    curEl.value = immediate ? (g + 1) : g;
                }
            }
            refreshGradeSalaries();
        });
    }
    refreshGradeSalaries();
})();

// =====================================================
// إصلاح «الزرّ الميّت»: إذا حقل إلزامي (required) فاضٍ داخل تبويب مخفي،
// المتصفح يفشل بصمت ولا يحفظ. هون منفتح تبويب الحقل الناقص تلقائياً
// ونبيّن الرسالة، حتى ما يضل زرّ الحفظ كأنو لا يعمل شيئاً.
// =====================================================
(function () {
    var form = document.querySelector('form[enctype="multipart/form-data"]');
    if (!form) return;
    var handled = false;
    function activateTab(name) {
        var tabsWrap = document.querySelector('.tabs');
        if (tabsWrap) {
            tabsWrap.querySelectorAll('.tab').forEach(function (t) {
                t.classList.toggle('active', t.getAttribute('data-tab') === name);
            });
        }
        document.querySelectorAll('.tab-content').forEach(function (c) {
            c.classList.toggle('active', c.getAttribute('data-tab-content') === name);
        });
    }
    // حدث invalid لا ينتشر (does not bubble) لذلك نلتقطه في طور الالتقاط (capture).
    // نتعامل مع أول حقل غير صالح فقط (المتصفح يركّز عليه)، ونعيد التصفير بعد الدورة الحالية.
    form.addEventListener('invalid', function (e) {
        if (handled) return;
        handled = true;
        setTimeout(function () { handled = false; }, 0);
        var pane = e.target.closest('.tab-content[data-tab-content]');
        if (pane) activateTab(pane.getAttribute('data-tab-content'));
    }, true);
})();
</script>

<script>
/* ترجمة تلقائية للأسماء العربية إلى الفرنسي أثناء الكتابة (يملأ حقل الفرنسي إن كان فارغاً) */
(function () {
    var pairs = [
        { ar: 'first_name_ar',  fr: 'first_name_fr',  type: 'first' },
        { ar: 'last_name_ar',   fr: 'last_name_fr',   type: 'last'  },
        { ar: 'father_name_ar', fr: 'father_name_fr', type: 'first' }
    ];
    var base = '<?= BASE_URL ?>pages/employees.php';
    pairs.forEach(function (p) {
        var arEl = document.querySelector('[name="' + p.ar + '"]');
        var frEl = document.querySelector('[name="' + p.fr + '"]');
        if (!arEl || !frEl) return;
        var fill = function (force) {
            var ar = arEl.value.trim();
            if (!ar) return;
            // لا نكتب فوق فرنسي موجود إلا إذا طُلب ذلك صراحةً
            if (frEl.value.trim() !== '' && !force) return;
            fetch(base + '?action=translit&type=' + p.type + '&text=' + encodeURIComponent(ar))
                .then(function (r) { return r.json(); })
                .then(function (d) { if (d && d.fr && (frEl.value.trim() === '' || force)) frEl.value = d.fr; })
                .catch(function () {});
        };
        arEl.addEventListener('blur', function () { fill(false); });
        // زر صغير لإعادة الترجمة فوق الفرنسي الموجود
        frEl.addEventListener('dblclick', function () { fill(true); });
    });
})();
</script>

<script>
// 🔒❓ (2026-10-11) سنة معروضة محمية: عند الحفظ، إذا تغيّر أي حقل يمسّ الراتب يسأل البرنامج «هيدا محمي — بدّك تطبّق التعديل على الأشهر المدفوعة؟ نعم / لا»
(function () {
    var f = document.getElementById('empForm'); if (!f || !f.getAttribute('data-paid-protected')) return;
    var skip = /name|phone|email|address|ville|quartier|rue|immeuble|etage|notes|photo|birth|sex|father|mother|maiden|nationality|iban|bank|register|cin|passport|whatsapp|tel|civil|place|active_tab|csrf|paid_decision|_fr$|_ar$/i;
    function snap() { var o = {}; Array.prototype.forEach.call(f.querySelectorAll('input,select,textarea'), function (el, i) { if (!el.name || skip.test(el.name) || el.type === 'file' || el.type === 'button' || el.type === 'submit') return; var v = (el.type === 'checkbox' || el.type === 'radio') ? (el.checked ? '1' : '0') : el.value; o[el.name + '#' + i] = v; }); return JSON.stringify(o); }
    var initial = snap(); var asked = false;
    f.addEventListener('submit', function (e) {
        var dec = document.getElementById('paidDecision');
        if (asked || dec.value) return;
        if (snap() === initial) return; // ما تغيّر شي يمسّ الراتب
        e.preventDefault(); e.stopImmediatePropagation();
        var sy = f.getAttribute('data-paid-sy'), n = f.getAttribute('data-paid-n');
        var w = document.createElement('div'); w.className = 'no-print';
        w.style.cssText = 'position:fixed;inset:0;z-index:2147483000;background:rgba(15,23,42,.5);display:flex;align-items:center;justify-content:center;padding:16px';
        w.innerHTML = '<div dir="rtl" style="background:#fff;border-radius:14px;box-shadow:0 20px 60px rgba(0,0,0,.3);width:min(600px,100%);padding:20px 22px;line-height:1.9">'
            + '<div style="font-size:18px;font-weight:800;color:#b45309;margin-bottom:8px"><i class="fas fa-lock"></i> هذه السنة محمية — ' + sy + '</div>'
            + '<div style="font-size:15px;color:#1f2937">سنة <b>' + sy + '</b> فيها <b>' + n + '</b> أشهر <b>مدفوعة</b>. تعديلك يمسّ الراتب. بدّك تطبّقه على هذه الأشهر المدفوعة كمان؟</div>'
            + '<div style="font-size:13px;color:#64748b;margin-top:4px">نعم = الكشوف والتقارير لهذه السنة تصير على الأرقام الجديدة (يُسجَّل باسمك). لا = الملف يُحفَظ والأشهر المدفوعة تبقى كما هي.</div>'
            + '<div style="display:flex;gap:10px;flex-wrap:wrap;margin-top:14px">'
            + '<button type="button" class="btn btn-warning" data-d="yes"><i class="fas fa-check"></i> نعم — طبّق على الأشهر المدفوعة واحفظ</button>'
            + '<button type="button" class="btn btn-primary" data-d="no"><i class="fas fa-save"></i> لا — احفظ الملف فقط</button>'
            + '<button type="button" class="btn btn-light" data-d="cancel">إلغاء</button></div></div>';
        document.body.appendChild(w);
        w.addEventListener('click', function (ev) { var b = ev.target.closest('button[data-d]'); if (!b) return; var d = b.getAttribute('data-d'); w.remove();
            if (d === 'cancel') return; dec.value = d; asked = true; if (f.requestSubmit) f.requestSubmit(); else f.submit(); });
    }, true);
})();
</script>
<?php include __DIR__ . '/../includes/footer.php'; ?>

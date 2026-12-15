<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/payroll_calculator.php';
requireLogin();
// 🔒 قوانين وطنية مشتركة بين كل المدارس (نِسَب/حدود الضمان/السلسلة/الشطور):
// التعديل للمدير فقط — كان أي مستخدم مُصرَّح له بالتعديل يقدر يغيّرها على كل المدارس.
if (!isAdmin() && ($_SERVER["REQUEST_METHOD"] === "POST" || preg_grep("/^(delete|delete_set|delete_ded|delete_version|toggle)$/", array_keys($_GET)))) {
    $_SESSION["flash_error"] = "صلاحية المدير مطلوبة لتعديل القوانين / Accès administrateur requis";
    header("Location: " . BASE_URL . "index.php"); exit;
}
requireCsrf();

$currentPage = 'salary_scales';
$pageTitle = 'Versions de la grille / إصدارات السلسلة';
$db = getDB();
$lang = $_SESSION['lang'] ?? 'fr';
scaleVersionLawEnsure();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'create_version') {
            $nameAr = trim($_POST['name_ar'] ?? '');
            $nameFr = trim($_POST['name_fr'] ?? '');
            $from = $_POST['effective_from'] ?: null;
            $to   = $_POST['effective_to'] ?: null;
            $copyFrom = (int)($_POST['copy_from'] ?? 0);
            $notes = trim($_POST['notes'] ?? '');
            if (!$nameAr || !$nameFr) throw new Exception('الاسم مطلوب');
            if (!$from) throw new Exception('تاريخ البداية مطلوب');

            // ⏪ تاريخ ماضٍ ⇒ يدخل الراتب من هذا الشهر، والأشهر الماضية تبقى كما قُبضت (فرقها بصفحة المفعول الرجعي)
            [$from, $applyFrom] = scaleVersionLawDates((string)$from);
            $issued = preg_match('/^\d{4}-\d{2}$/', (string)($_POST['issued'] ?? '')) ? $_POST['issued'] . '-01' : null;
            $newId = 0;
            $nRec = recalcScaleChange($db, $from, $to, function () use ($db, &$newId, $nameAr, $nameFr, $from, $to, $notes, $applyFrom, $issued, $copyFrom) {   // 🛡️ يُعاد حساب ما تغيّره السلسلة فقط
            $db->beginTransaction();
            msaLookupFlush(); $db->prepare("INSERT INTO salary_scale_versions (name_ar, name_fr, effective_from, effective_to, notes, apply_from, issued_on, retro_derived) VALUES (?,?,?,?,?,?,?,?)")
               ->execute([$nameAr, $nameFr, $from, $to, $notes, $applyFrom, $issued, isset($_POST['retro_derived']) ? 1 : 0]);
            $newId = (int)$db->lastInsertId();
            // نسخ صفوف السلسلة من إصدار مصدر (لتعديلها بعدها)
            if ($copyFrom > 0) {
                $db->prepare("INSERT INTO salary_scale_2017 (grade, version_id, base_salary_2008, glaa_maaisha_2012, old_grade_value, new_salary_2017, new_grade_value)
                              SELECT grade, ?, base_salary_2008, glaa_maaisha_2012, old_grade_value, new_salary_2017, new_grade_value
                              FROM salary_scale_2017 WHERE version_id = ?")
                   ->execute([$newId, $copyFrom]);
            }
            // إقفال الإصدار السابق المفتوح تلقائياً في اليوم السابق لبداية الجديد (اختياري وآمن)
            $prevDay = date('Y-m-d', strtotime($from . ' -1 day'));
            msaLookupFlush(); $db->prepare("UPDATE salary_scale_versions SET effective_to = ? WHERE id <> ? AND effective_to IS NULL AND effective_from < ?")
               ->execute([$prevDay, $newId, $from]);
            $db->commit();
            });
            $_SESSION['flash_success'] = "تم إنشاء الإصدار، وأُعيد حساب $nRec راتب تلقائياً / Version créée"
                . ($applyFrom ? ' — ⏪ الأشهر من ' . substr($applyFrom, 5, 2) . '/' . substr($applyFrom, 0, 4) . ' لقبل هالشهر بقيت متل ما هي؛ فرقها بصفحة «المفعول الرجعي» / mois passés inchangés : différence dans « Rétroactif »' : '');
            header('Location: ' . BASE_URL . 'pages/salary_scales.php?edit=' . $newId);
            exit;
        }

        if ($action === 'save_meta') {
            $id = (int)$_POST['id'];
            // ⏪ غيّر التاريخ إلى شهر ماضٍ ⇒ نفس القاعدة: يدخل الراتب من هذا الشهر والتاريخ يُحفَظ «تاريخ تطبيق»؛ لم يتغيّر التاريخ ⇒ لا شيء يتغيّر
            $oldV = $db->prepare("SELECT effective_from, apply_from FROM salary_scale_versions WHERE id = ?"); $oldV->execute([$id]); $oldV = $oldV->fetch(PDO::FETCH_ASSOC) ?: [];
            $applyFrom = $oldV['apply_from'] ?? null;
            if (!empty($_POST['effective_from']) && substr((string)$_POST['effective_from'], 0, 10) !== substr((string)($oldV['effective_from'] ?? ''), 0, 10))
                [$_POST['effective_from'], $applyFrom] = scaleVersionLawDates((string)$_POST['effective_from']);
            $rcFrom = min(array_filter([(string)($_POST['effective_from'] ?? ''), (string)($oldV['effective_from'] ?? '')])) ?: null;   // أقدم التاريخين: ما خرج من المدى يُعاد حسابه أيضاً
            $nRec = recalcScaleChange($db, $rcFrom, null, function () use ($db, $id, $applyFrom) {   // 🛡️ يُعاد حساب ما تغيّره السلسلة فقط
            msaLookupFlush(); $db->prepare("UPDATE salary_scale_versions SET name_ar=?, name_fr=?, effective_from=?, effective_to=?, notes=?, is_active=?, apply_from=? WHERE id=?")
               ->execute([
                   trim($_POST['name_ar']), trim($_POST['name_fr']),
                   $_POST['effective_from'] ?: null, $_POST['effective_to'] ?: null,
                   trim($_POST['notes'] ?? ''), isset($_POST['is_active']) ? 1 : 0, $applyFrom, $id
               ]);
            });
            $_SESSION['flash_success'] = "تم الحفظ، وأُعيد حساب $nRec راتب تلقائياً / Enregistré";
            header('Location: ' . BASE_URL . 'pages/salary_scales.php?edit=' . $id);
            exit;
        }

        if ($action === 'save_rows') {
            $vid = (int)$_POST['version_id'];
            $salaries = (array)($_POST['new_salary_2017'] ?? []);
            $gradeVals = $_POST['new_grade_value'] ?? [];
            $vr = $db->prepare("SELECT effective_from, effective_to FROM salary_scale_versions WHERE id = ?");
            $vr->execute([$vid]); $vrr = $vr->fetch();
            $nRec = recalcScaleChange($db, $vrr ? $vrr['effective_from'] : null, $vrr ? $vrr['effective_to'] : null, function () use ($db, $vid, $salaries, $gradeVals) {   // 🛡️ يُعاد حساب ما تغيّره الشبكة فقط
            $db->beginTransaction();
            $up = $db->prepare("UPDATE salary_scale_2017 SET new_salary_2017=?, new_grade_value=? WHERE version_id=? AND grade=?");
            foreach ($salaries as $grade => $sal) {
                $g = (int)$grade;
                $s = (int)str_replace([',', ' '], '', (string)$sal);
                $gv = (int)str_replace([',', ' '], '', (string)($gradeVals[$grade] ?? 0));
                $up->execute([$s, $gv, $vid, $g]);
            }
            $db->commit();
            });
            $_SESSION['flash_success'] = "تم حفظ قيم السلسلة، وأُعيد حساب $nRec راتب تلقائياً / Grille enregistrée";
            header('Location: ' . BASE_URL . 'pages/salary_scales.php?edit=' . $vid);
            exit;
        }
    } catch (Exception $e) {
        if ($db->inTransaction()) $db->rollBack();
        $_SESSION['flash_error'] = $e->getMessage();
        header('Location: ' . BASE_URL . 'pages/salary_scales.php');
        exit;
    }
}

if (isset($_GET['delete_version'])) {
    requireWriteAction(); // 🔒 قراءة-فقط ممنوع + مصدر داخلي فقط
    $id = (int)$_GET['delete_version'];
    if ($id === 1) {
        $_SESSION['flash_error'] = 'لا يمكن حذف الإصدار الأساسي (سلسلة 2017)';
    } else {
        $vr = $db->prepare("SELECT effective_from, effective_to FROM salary_scale_versions WHERE id = ?");
        $vr->execute([$id]); $vrr = $vr->fetch();
        $nRec = recalcScaleChange($db, $vrr ? $vrr['effective_from'] : null, null, function () use ($db, $id, $vrr) {   // 🛡️ يُعاد حساب ما كانت تغيّره هذه السلسلة فقط
        $db->prepare("DELETE FROM salary_scale_2017 WHERE version_id = ?")->execute([$id]);
        msaLookupFlush(); $db->prepare("DELETE FROM salary_scale_versions WHERE id = ?")->execute([$id]);
        // السلسلة التي أقفلها هذا الإصدار يوم إنشائه ترجع مفتوحة (وإلا تبقى أشهر بلا سلسلة سارية)
        if ($vrr) $db->prepare("UPDATE salary_scale_versions SET effective_to = NULL WHERE effective_to = ? AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM salary_scale_versions WHERE effective_from >= ?) x)")->execute([date('Y-m-d', strtotime($vrr['effective_from'] . ' -1 day')), $vrr['effective_from']]);
        });
        $_SESSION['flash_success'] = "تم حذف الإصدار، وأُعيد حساب $nRec راتب تلقائياً / Version supprimée";
    }
    header('Location: ' . BASE_URL . 'pages/salary_scales.php');
    exit;
}

$versions = $db->query("SELECT v.*, (SELECT COUNT(*) FROM salary_scale_2017 s WHERE s.version_id = v.id) AS rows_cnt
                        FROM salary_scale_versions v ORDER BY v.effective_from DESC, v.id DESC")->fetchAll();

$editVid = isset($_GET['edit']) ? (int)$_GET['edit'] : 0;
$editVersion = null; $scaleRows = [];
if ($editVid > 0) {
    $stmt = $db->prepare("SELECT * FROM salary_scale_versions WHERE id = ?");
    $stmt->execute([$editVid]);
    $editVersion = $stmt->fetch() ?: null;
    if ($editVersion) {
        $stmt = $db->prepare("SELECT * FROM salary_scale_2017 WHERE version_id = ? ORDER BY grade");
        $stmt->execute([$editVid]);
        $scaleRows = $stmt->fetchAll();
    }
}

include __DIR__ . '/../includes/header.php';
?>

<div class="alert alert-info">
    <i class="fas fa-info-circle"></i>
    <?= $lang === 'ar'
        ? 'إذا صدرت سلسلة رواتب جديدة، أنشئ إصداراً جديداً بتاريخ بدايته، وانسخ القيم من الإصدار الحالي ثم عدّلها. البرنامج يحسب راتب كل شهر حسب الإصدار الساري بذلك التاريخ. الإصدار الحالي يبقى للرواتب القديمة.'
        : 'Si une nouvelle grille est publiée, créez une nouvelle version avec sa date, copiez les valeurs de la version actuelle puis modifiez-les. Le calcul de chaque mois utilise la version en vigueur à cette date.' ?>
</div>

<?php /* 👁️ 14/12/2026 «حط معاينة… جديد او تعديل او حزف وبعدين حفظ» + «كبسة كنسل»: نفس شكل صفحة النقل — الخانات مسكّرة حتى «جديد»/«تعديل» */ ?>
<span data-rl-default="both" hidden></span><?= lawsPageTitle((string)$pageTitle) ?><?php /* ⚖️ 15/12/2026: الساري اليوم بسطرين — قانون العمل / قانون المعلمين (عرض فقط) */ require_once __DIR__ . '/../includes/laws_hub.php'; if (('scale') !== '') echo lawsHubRegimeBox($db, $lang, 'scale'); ?>
<div class="no-print" id="loiBar" style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:10px">
    <a class="btn btn-primary btn-sm" href="<?= BASE_URL ?>pages/state_laws.php"><i class="fas fa-scale-balanced"></i> <?= biFA('Toutes les lois', 'كل القوانين') ?></a>
    <a class="btn btn-success btn-sm" id="loiNewBtn" href="<?= BASE_URL ?>pages/salary_scales.php?new=1#loiForm"><i class="fas fa-plus"></i> <?= biFA('Nouveau', 'جديد') ?></a>
</div>
<div class="card">
    <div class="card-header"><h3><i class="fas fa-layer-group"></i> <span dir="ltr">Versions</span><div style="font-size:0.85em;font-weight:600;opacity:0.9">الإصدارات</div></h3></div>
    <div class="card-body">
        <table class="table">
            <thead><tr><th>#</th><th>Nom / الاسم</th><th>Du / من</th><th>Au / إلى</th><th>Grades / الدرجات</th><th>Actif / مفعّل</th><th>Action / إجراء</th></tr></thead>
            <tbody>
            <?php foreach ($versions as $v): ?>
                <tr>
                    <td><?= $v['id'] ?></td>
                    <td><strong><?= e($lang==='ar'?$v['name_ar']:$v['name_fr']) ?></strong><?php if($v['notes']):?><br><small class="text-muted"><?= e($v['notes']) ?></small><?php endif;?></td>
                    <td><?= formatDate($v['effective_from']) ?><?php if (!empty($v['apply_from'])): ?><br><small style="color:#b45309;font-weight:700">⏪ <?= $lang==='ar'?'التطبيق من ':'application dès ' ?><span dir="ltr"><?= e(substr((string)$v['apply_from'], 5, 2) . '/' . substr((string)$v['apply_from'], 0, 4)) ?></span> — <a href="<?= BASE_URL ?>pages/law_retro.php?law=sc:<?= (int)$v['id'] ?>"><?= $lang==='ar'?'المفعول الرجعي':'Rétroactif' ?></a></small><?php endif; ?></td>
                    <td><?= $v['effective_to'] ? formatDate($v['effective_to']) : '<span class="badge badge-success">En cours / حتى الآن</span>' ?></td>
                    <td><?= $v['rows_cnt'] ?></td>
                    <td><?= $v['is_active'] ? '✅' : '—' ?></td>
                    <td style="white-space:nowrap">
                        <a href="?edit=<?= $v['id'] ?>#editzone" class="btn btn-sm btn-primary"><i class="fas fa-pen"></i> <?= biFA('Modifier', 'تعديل') ?></a>
                        <?php if ((int)$v['id'] !== 1): ?>
                            <a href="?delete_version=<?= $v['id'] ?>" class="btn btn-sm btn-danger" data-confirm="Supprimer cette version ? / حذف الإصدار؟"><i class="fas fa-trash"></i> <?= biFA('Supprimer', 'حذف') ?></a>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="card" id="loiForm"<?= !empty($_GET['new']) ? '' : ' hidden' ?>>
    <div class="card-header"><h3><i class="fas fa-plus"></i> <span dir="ltr">Nouvelle version</span><div style="font-size:0.85em;font-weight:600;opacity:0.9">إصدار جديد</div></h3></div>
    <div class="card-body">
        <form method="POST">
            <input type="hidden" name="action" value="create_version">
            <div class="form-row cols-2">
                <div class="form-group"><label class="form-label">Nom (AR) / الاسم بالعربي</label>
                    <input type="text" name="name_ar" class="form-control" placeholder="سلسلة 2027" required></div>
                <div class="form-group"><label class="form-label">Nom (FR) / الاسم بالفرنسي</label>
                    <input type="text" name="name_fr" class="form-control" placeholder="Grille 2027" required></div>
            </div>
            <div class="form-row cols-3">
                <div class="form-group"><label class="form-label">Du / من تاريخ</label>
                    <input type="date" name="effective_from" class="form-control" value="<?= date('Y-m-d') ?>" required></div>
                <div class="form-group"><label class="form-label">Au / إلى <small>(vide / فارغ)</small></label>
                    <input type="date" name="effective_to" class="form-control"></div>
                <div class="form-group"><label class="form-label">Copier depuis / نسخ القيم من</label>
                    <select name="copy_from" class="form-select">
                        <?php foreach ($versions as $v): ?>
                            <option value="<?= $v['id'] ?>" <?= ((int)$v['id']===1)?'selected':'' ?>><?= e($lang==='ar'?$v['name_ar']:$v['name_fr']) ?></option>
                        <?php endforeach; ?>
                    </select></div>
            </div>
            <div class="form-group"><label class="form-label">Note / ملاحظة</label>
                <input type="text" name="notes" class="form-control" placeholder="<?= $lang==='ar'?'مثال: مرسوم جديد رقم ...':'ex: nouveau décret ...' ?>"></div>
            <div class="form-row cols-2">
                <div class="form-group"><label class="form-label">Date de parution / تاريخ الصدور</label>
                    <input type="month" name="issued" class="form-control" value="<?= date('Y-m') ?>"></div>
                <div class="form-group"><label class="form-label" style="display:flex;gap:8px;align-items:center;margin-top:26px"><input type="checkbox" name="retro_derived" value="1" checked>
                    <span><?= $lang==='ar'?'بالمفعول الرجعي: احسب كمان فرق الإضافات المحسوبة بنسبة من الراتب':'Rétroactif : compter aussi la différence des suppléments calculés en % du salaire' ?></span></label></div>
            </div>
            <p style="background:#fffbeb;border:1px solid #fde68a;border-radius:8px;padding:8px 12px;font-weight:600"><?= $lang==='ar'
                ? '⏪ إذا «من تاريخ» قبل هالشهر: الأشهر اللي مرقت بتبقى متل ما انقبضت، والسلسلة الجديدة بتدخل الراتب من هالشهر. فرق الأشهر الماضية (مع الضمان والصندوق والضريبة) بيطلع لحالو بصفحة «المفعول الرجعي».'
                : '⏪ Si « Du » est avant ce mois : les mois passés restent comme payés et la nouvelle grille entre dans le salaire dès ce mois. La différence des mois passés (avec CNSS, Caisse et impôt) apparaît dans « Rétroactif ».' ?></p>
            <button type="submit" class="btn btn-success"><i class="fas fa-floppy-disk"></i> Enregistrer (créer & copier) / حفظ (إنشاء ونسخ)</button>
            <a href="<?= BASE_URL ?>pages/salary_scales.php" class="btn btn-secondary loi-annuler"><i class="fas fa-xmark"></i> Annuler / إلغاء</a>
            <p class="text-muted" style="margin-top:8px"><small><?= $lang==='ar'?'سيتم نسخ كل الدرجات من الإصدار المختار لتعدّلها، وإقفال الإصدار السابق تلقائياً قبل بداية الجديد.':'Tous les grades seront copiés pour modification; l\'ancienne version sera clôturée automatiquement.' ?></small></p>
        </form>
    </div>
</div>

<?php if ($editVersion): ?>
<div class="card" id="editzone">
    <div class="card-header"><h3><i class="fas fa-edit"></i>
        <span dir="ltr"><?= e($editVersion['name_fr']) ?> — Détails & valeurs</span>
        <div style="font-size:0.85em;font-weight:600;opacity:0.9"><?= e($editVersion['name_ar']) ?> — تفاصيل وقيم</div></h3></div>
    <div class="card-body">
        <form method="POST" class="lockedit" style="margin-bottom:20px">
            <input type="hidden" name="action" value="save_meta">
            <input type="hidden" name="id" value="<?= (int)$editVersion['id'] ?>">
            <div class="form-row cols-4">
                <div class="form-group"><label class="form-label">Nom (AR) / الاسم بالعربي</label><input type="text" name="name_ar" class="form-control" value="<?= e($editVersion['name_ar']) ?>" required></div>
                <div class="form-group"><label class="form-label">Nom (FR) / الاسم بالفرنسي</label><input type="text" name="name_fr" class="form-control" value="<?= e($editVersion['name_fr']) ?>" required></div>
                <div class="form-group"><label class="form-label">Du / من</label><input type="date" name="effective_from" class="form-control" value="<?= e($editVersion['effective_from']) ?>" required></div>
                <div class="form-group"><label class="form-label">Au / إلى</label><input type="date" name="effective_to" class="form-control" value="<?= e($editVersion['effective_to'] ?? '') ?>"></div>
            </div>
            <div class="form-row cols-2">
                <div class="form-group" style="flex:2"><label class="form-label">Note / ملاحظة</label><input type="text" name="notes" class="form-control" value="<?= e($editVersion['notes'] ?? '') ?>"></div>
                <div class="form-group"><label class="form-label">&nbsp;</label>
                    <label style="display:block"><input type="checkbox" name="is_active" <?= $editVersion['is_active']?'checked':'' ?>> Actif / مفعّل</label>
                </div>
            </div>
            <button type="submit" class="btn btn-success btn-sm"><i class="fas fa-floppy-disk"></i> Enregistrer détails / حفظ التفاصيل</button>
            <a href="<?= BASE_URL ?>pages/salary_scales.php" class="btn btn-secondary btn-sm loi-annuler"><i class="fas fa-xmark"></i> Annuler / إلغاء</a>
        </form>

        <form method="POST" class="lockedit">
            <input type="hidden" name="action" value="save_rows">
            <input type="hidden" name="version_id" value="<?= (int)$editVersion['id'] ?>">
            <div style="max-height:520px;overflow:auto">
            <table class="table">
                <thead><tr><th>Grade / الدرجة</th><th>Salaire / الراتب</th><th>Valeur grade / قيمة الدرجة</th></tr></thead>
                <tbody>
                <?php foreach ($scaleRows as $r): ?>
                    <tr>
                        <td><strong><?= (int)$r['grade'] ?></strong></td>
                        <td><input type="number" name="new_salary_2017[<?= (int)$r['grade'] ?>]" class="form-control form-control-sm" value="<?= (int)$r['new_salary_2017'] ?>"></td>
                        <td><input type="number" name="new_grade_value[<?= (int)$r['grade'] ?>]" class="form-control form-control-sm" value="<?= (int)$r['new_grade_value'] ?>"></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            </div>
            <button type="submit" class="btn btn-success" style="margin-top:12px"><i class="fas fa-floppy-disk"></i> Enregistrer la grille / حفظ قيم السلسلة</button>
            <a href="<?= BASE_URL ?>pages/salary_scales.php" class="btn btn-secondary loi-annuler" style="margin-top:12px"><i class="fas fa-xmark"></i> Annuler / إلغاء</a>
        </form>
    </div>
</div>
<?php endif; ?>

<?php include __DIR__ . '/../includes/footer.php'; ?>

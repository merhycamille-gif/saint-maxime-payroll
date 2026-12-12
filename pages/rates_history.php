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

$currentPage = 'rates_history';
$pageTitle = 'Taux datés / النِّسَب حسب التاريخ';
$db = getDB();
rateHistoryLawEnsure();   // تركيب ذاتي (خارج أي transaction)
$lang = $_SESSION['lang'] ?? 'fr';

function rhNum($v) {
    $v = trim(str_replace([',', ' '], '', (string)$v));
    return ($v === '') ? null : (float)$v;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'save') {
            $keys = array_keys(ratedParams());
            $key = $_POST['param_key'] ?? '';
            if (!in_array($key, $keys, true)) throw new Exception('قيمة غير صالحة');
            $value = rhNum($_POST['value'] ?? '');
            if ($value === null) throw new Exception('القيمة مطلوبة');
            $from = $_POST['effective_from'] ?: null;
            $to   = $_POST['effective_to'] ?: null;
            $notes = trim($_POST['notes'] ?? '');
            if (!$from) throw new Exception('تاريخ البداية مطلوب');

            $id = (int)($_POST['id'] ?? 0);
            if ($id > 0) {
                msaLookupFlush(); $db->prepare("UPDATE rate_history SET param_key=?, value=?, effective_from=?, effective_to=?, notes=? WHERE id=?")
                   ->execute([$key, $value, $from, $to, $notes, $id]);
            } else {
                // ⏪ (13/12/2026 «نسب الضمان متل ما اتفقنا… بس يطلع قانون منحط تاريخ وتاريخ تطبيقو» + «واللي قبلو بيضل متل ما هو»): قيمة جديدة بتاريخ ماضٍ
                //    تدخل الحساب من شهر كتابتها، وتاريخها يُحفَظ «تاريخ تطبيق» ⇒ الأشهر التي مرّت لا يُعاد حسابها وفرقها بصفحة المفعول الرجعي.
                [$engFrom, $applyFrom] = scaleVersionLawDates($from);
                $issued = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_POST['issued_on'] ?? '')) ? $_POST['issued_on'] : null;
                if ($applyFrom && $to && $to < $engFrom) throw new Exception('تاريخ النهاية قبل اليوم — قيمة لفترة مرّت كلّها لا تُضاف هنا / Période entièrement passée');
                msaLookupFlush(); $db->prepare("INSERT INTO rate_history (param_key, value, effective_from, effective_to, notes, apply_from, issued_on) VALUES (?,?,?,?,?,?,?)")
                   ->execute([$key, $value, $engFrom, $to, $notes, $applyFrom, $issued]);
                $newId = (int)$db->lastInsertId(); $retroNote = $applyFrom ? ' — ⏪ التطبيق من ' . substr($applyFrom, 5, 2) . '/' . substr($applyFrom, 0, 4) . ': الأشهر اللي مرقت ما تغيّرت، فرقها بصفحة المفعول الرجعي' : '';
                $from = $engFrom;
            }
            syncCurrentRatesToSettings(); // حدّث القيم الحالية المعروضة باللوحة
            $nRec = recalcSalariesInRange($db, $from, $to); // إعادة حساب تلقائية للمدى المتأثّر
            $_SESSION['flash_success'] = "تم الحفظ، وأُعيد حساب $nRec راتب تلقائياً / Enregistré + $nRec recalculés" . ($retroNote ?? '');
        }
    } catch (Exception $e) {
        $_SESSION['flash_error'] = $e->getMessage();
    }
    header('Location: ' . BASE_URL . 'pages/rates_history.php');
    exit;
}

if (isset($_GET['delete'])) {
    requireWriteAction(); // 🔒 قراءة-فقط ممنوع + مصدر داخلي فقط
    $r = $db->prepare("SELECT effective_from, effective_to FROM rate_history WHERE id = ?");
    $r->execute([(int)$_GET['delete']]); $rr = $r->fetch();
    msaLookupFlush(); $db->prepare("DELETE FROM rate_history WHERE id = ?")->execute([(int)$_GET['delete']]);
    syncCurrentRatesToSettings();
    $nRec = $rr ? recalcSalariesInRange($db, $rr['effective_from'], $rr['effective_to']) : 0;
    $_SESSION['flash_success'] = "تم الحذف، وأُعيد حساب $nRec راتب تلقائياً / Supprimé";
    header('Location: ' . BASE_URL . 'pages/rates_history.php');
    exit;
}

$editRow = null;
if (isset($_GET['edit'])) {
    $stmt = $db->prepare("SELECT * FROM rate_history WHERE id = ?");
    $stmt->execute([(int)$_GET['edit']]);
    $editRow = $stmt->fetch() ?: null;
}

$rows = $db->query("SELECT * FROM rate_history ORDER BY param_key, effective_from DESC, id DESC")->fetchAll();
$byKey = [];
foreach ($rows as $r) $byKey[$r['param_key']][] = $r;

// عرض القيمة بشكل لطيف (ليرة بلا كسور، نسبة مختصرة)
function fmtRate($key, $val) {
    $p = ratedParams();
    if (($p[$key]['unit'] ?? '') === 'lbp') return formatLBP($val);
    $v = nfc((float)$val, 4, true);
    return $v . ' %';
}

include __DIR__ . '/../includes/header.php';
?>

<div class="alert alert-info">
    <i class="fas fa-info-circle"></i>
    <?= $lang === 'ar'
        ? 'هنا تُدخل النِّسَب والقيم (الضمان، الصندوق، نهاية الخدمة، الحد الأدنى للأجور) مع فترة كل قيمة (من تاريخ إلى تاريخ). البرنامج يستعمل القيمة السارية حسب شهر الراتب. أضف صفّاً جديداً لكل تغيير رسمي بدل تعديل القديم، حتى تبقى الرواتب القديمة صحيحة.'
        : 'Définissez les taux et valeurs (CNSS, EOC, fin de service, salaire minimum) avec une période (du / au). Le calcul utilise la valeur en vigueur selon le mois. Ajoutez une nouvelle ligne à chaque changement officiel au lieu de modifier l\'ancienne.' ?>
</div>

<div class="card">
    <div class="card-header"><h3>
        <span dir="ltr"><i class="fas fa-plus"></i> <?= $editRow ? 'Modifier une valeur' : 'Ajouter une valeur' ?></span>
        <div style="font-size:0.85em;font-weight:600;opacity:0.9"><?= $editRow ? 'تعديل قيمة' : 'إضافة قيمة' ?></div>
    </h3></div>
    <div class="card-body">
        <form method="POST"<?= $editRow ? ' class="lockedit"' : '' ?>>
            <input type="hidden" name="action" value="save">
            <input type="hidden" name="id" value="<?= $editRow ? (int)$editRow['id'] : 0 ?>">
            <div class="form-row cols-4">
                <div class="form-group">
                    <label class="form-label">Valeur / القيمة</label>
                    <select name="param_key" class="form-select" required>
                        <?php foreach (ratedParams() as $key => $info): ?>
                            <option value="<?= $key ?>" <?= ($editRow && $editRow['param_key'] === $key) ? 'selected' : '' ?>>
                                <?= e($info['ar']) ?> — <?= e($info['fr']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label">Montant / المقدار</label>
                    <input type="number" name="value" class="form-control" step="0.0001" value="<?= e($editRow['value'] ?? '') ?>" required>
                </div>
                <div class="form-group">
                    <label class="form-label">Du / من تاريخ</label>
                    <input type="date" name="effective_from" class="form-control" value="<?= e($editRow['effective_from'] ?? date('Y-m-d')) ?>" required>
                </div>
                <div class="form-group">
                    <label class="form-label">Au / إلى <small>(vide=en cours / فارغ)</small></label>
                    <input type="date" name="effective_to" class="form-control" value="<?= e($editRow['effective_to'] ?? '') ?>">
                </div>
            </div>
            <?php if (!$editRow): ?>
            <div class="form-row cols-4" id="rhLaw">
                <div class="form-group">
                    <label class="form-label">Date de parution / تاريخ الصدور <small>(اختياري)</small></label>
                    <input type="date" name="issued_on" class="form-control" value="">
                </div>
                <div class="form-group" style="grid-column:span 3;align-self:end">
                    <div style="padding:10px 14px;border-radius:12px;background:#fef9c3;border:1px solid #fde047;font-weight:600">
                        <?= $lang === 'ar' ? '«من تاريخ» = تاريخ التطبيق. إذا كان بشهر مرق: الأشهر اللي مرقت بتضلّ متل ما هي، والقيمة الجديدة بتدخل الحساب من هالشهر، وفرق الأشهر اللي مرقت بيطلع بصفحة «المفعول الرجعي».'
                            : '« Du » = date d’application. Si elle est dans un mois passé : les mois passés restent tels quels, la nouvelle valeur entre dans le calcul à partir de ce mois, et la différence des mois passés apparaît dans la page « Rétroactif ».' ?>
                    </div>
                </div>
            </div>
            <?php endif; ?>
            <div class="form-row cols-2">
                <div class="form-group" style="flex:2">
                    <label class="form-label">Note / ملاحظة</label>
                    <input type="text" name="notes" class="form-control" value="<?= e($editRow['notes'] ?? '') ?>" placeholder="<?= $lang==='ar'?'مثال: مرسوم رقم ... بتاريخ ...':'ex: décret n° ...' ?>">
                </div>
                <div class="form-group">
                    <label class="form-label">&nbsp;</label>
                    <button type="submit" class="btn btn-primary w-100"><i class="fas fa-save"></i> Enregistrer / حفظ</button>
                </div>
            </div>
            <?php if ($editRow): ?>
                <a href="<?= BASE_URL ?>pages/rates_history.php" class="btn btn-light btn-sm"><i class="fas fa-times"></i> Annuler / إلغاء</a>
            <?php endif; ?>
        </form>
    </div>
</div>

<?php foreach (ratedParams() as $key => $info): ?>
<div class="card">
    <div class="card-header"><h3>
        <span dir="ltr"><i class="fas fa-percent"></i> <?= e($info['fr']) ?></span>
        <div style="font-size:0.85em;font-weight:600;opacity:0.9"><?= e($info['ar']) ?></div>
    </h3></div>
    <div class="card-body">
        <table class="table">
            <thead><tr><th>Du / من</th><th>Au / إلى</th><th>Valeur / القيمة</th><th>Note / ملاحظة</th><th>Action / إجراء</th></tr></thead>
            <tbody>
                <?php if (empty($byKey[$key])): ?>
                    <tr><td colspan="5" class="text-muted">—</td></tr>
                <?php else: foreach ($byKey[$key] as $r): ?>
                    <tr>
                        <td><?= formatDate($r['effective_from']) ?></td>
                        <td><?= $r['effective_to'] ? formatDate($r['effective_to']) : '<span class="badge badge-success">En cours / حتى الآن</span>' ?></td>
                        <td><strong><?= fmtRate($key, $r['value']) ?></strong></td>
                        <td><small><?= e($r['notes']) ?></small>
                            <?php if (!empty($r['apply_from']) && $r['apply_from'] < $r['effective_from']): ?><br><a class="rh-retro" href="<?= e(BASE_URL . 'pages/law_retro.php?law=rt:' . (int)$r['id']) ?>" style="font-weight:700">⏪ <?= $lang === 'ar' ? 'التطبيق من ' : 'Application dès ' ?><span dir="ltr"><?= e(substr($r['apply_from'], 5, 2) . '/' . substr($r['apply_from'], 0, 4)) ?></span> — <?= $lang === 'ar' ? 'المفعول الرجعي' : 'Rétroactif' ?></a><?php endif; ?></td>
                        <td style="white-space:nowrap">
                            <a href="?edit=<?= $r['id'] ?>" class="btn btn-sm btn-light"><i class="fas fa-edit"></i></a>
                            <a href="?delete=<?= $r['id'] ?>" class="btn btn-sm btn-danger" data-confirm="Supprimer ? / حذف؟"><i class="fas fa-trash"></i></a>
                        </td>
                    </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endforeach; ?>

<?php include __DIR__ . '/../includes/footer.php'; ?>

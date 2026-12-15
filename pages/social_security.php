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

$currentPage = 'social_security';
$pageTitle = 'Plafonds CNSS / حدود الضمان (القصوى والدنيا)';
$db = getDB();
// تركيب ذاتي (2026-08-26 «والحدود القصوى والحدود الادنى»): عمود الحد الأدنى المؤرّخ لكل فرع
try { $db->query("SELECT min_salary_lbp FROM cnss_brackets LIMIT 1"); }
catch (Exception $e) { try { $db->exec("ALTER TABLE cnss_brackets ADD COLUMN min_salary_lbp BIGINT NULL COMMENT 'الحد الأدنى للأجر الخاضع (فارغ = بلا حد أدنى)' AFTER max_salary_lbp"); } catch (Exception $e2) {} }
cnssBracketLawEnsure();   // تركيب ذاتي (خارج أي transaction)
$lang = $_SESSION['lang'] ?? 'fr';
// 👁️ 14/12/2026: «معاينة» من لائحة القوانين تفتح قانوناً واحداً (?vue=cnss|eoc): حدوده فقط — عرض فقط، لا يغيّر حفظاً ولا حساباً
$ssVues = ['cnss' => ['maladie_maternite', 'allocations_familiales', 'fin_de_service'], 'eoc' => ['eoc']];
$ssVue = (string)($_POST['vue'] ?? ($_GET['vue'] ?? '')); if (!isset($ssVues[$ssVue])) $ssVue = '';
$ssQ = $ssVue !== '' ? '?vue=' . $ssVue : '';
$ssBranches = $ssVue !== '' ? array_intersect_key(cnssBranches(), array_flip($ssVues[$ssVue])) : cnssBranches();
$message = ''; $messageType = 'success';

// رقم خالٍ من الفواصل أو سلسلة فارغة → null
function ssNum($v) {
    $v = trim(str_replace([',', ' '], '', (string)$v));
    return ($v === '') ? null : (int)$v;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'save') {
            $branches = array_keys(cnssBranches());
            $branch = $_POST['branch'] ?? '';
            if (!in_array($branch, $branches, true)) throw new Exception('فرع غير صالح');

            $max = ssNum($_POST['max_salary_lbp'] ?? '');           // فارغ = بلا سقف
            $min = ssNum($_POST['min_salary_lbp'] ?? '');           // فارغ = بلا حد أدنى
            if ($max !== null && $min !== null && $min > $max) throw new Exception('الحد الأدنى أكبر من الأقصى');
            $from = $_POST['effective_from'] ?: null;
            // 📅 (14/12/2026) «إلى» لا تُكتب باليد: جديد ⇒ بلا نهاية (ينتهي لحاله عند القانون التالي)؛ تعديل ⇒ نهايته المحفوظة قديماً تبقى
            $to = null; if ((int)($_POST['id'] ?? 0) > 0) { $qTo = $db->prepare("SELECT effective_to FROM cnss_brackets WHERE id = ?"); $qTo->execute([(int)$_POST['id']]); $to = $qTo->fetchColumn() ?: null; if ($to && $from && $to < $from) $to = null; }
            $notes = trim($_POST['notes'] ?? '');
            if (!$from) throw new Exception('تاريخ البداية مطلوب');

            $id = (int)($_POST['id'] ?? 0);
            if ($id > 0) {
                msaLookupFlush(); $db->prepare("UPDATE cnss_brackets SET branch=?, max_salary_lbp=?, min_salary_lbp=?, effective_from=?, effective_to=?, notes=? WHERE id=?")
                   ->execute([$branch, $max, $min, $from, $to, $notes, $id]);
            } else {
                // ⏪ (13/12/2026 «اتفقنا كيف منطبق القوانين الصبح»): حدّ جديد بتاريخ بشهر مرّ ⇒ يدخل الحساب من شهر كتابته، وتاريخه يُحفَظ «تاريخ تطبيق»؛
                //    الأشهر التي مرّت لا يُعاد حسابها وفرقها بصفحة المفعول الرجعي.
                [$engFrom, $applyFrom] = scaleVersionLawDates($from);
                $issued = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_POST['issued_on'] ?? '')) ? $_POST['issued_on'] : null;
                if ($applyFrom && $to && $to < $engFrom) throw new Exception('تاريخ النهاية قبل اليوم — حدّ لفترة مرّت كلّها لا يُضاف هنا / Période entièrement passée');
                msaLookupFlush(); $db->prepare("INSERT INTO cnss_brackets (branch, max_salary_lbp, min_salary_lbp, effective_from, effective_to, notes, apply_from, issued_on) VALUES (?,?,?,?,?,?,?,?)")
                   ->execute([$branch, $max, $min, $engFrom, $to, $notes, $applyFrom, $issued]);
                $retroNote = $applyFrom ? ' — ⏪ التطبيق من ' . substr($applyFrom, 5, 2) . '/' . substr($applyFrom, 0, 4) . ': الأشهر اللي مرقت ما تغيّرت، فرقها بصفحة المفعول الرجعي' : '';
                $from = $engFrom;
            }
            $nRec = recalcSalariesInRange($db, $from, $to); // إعادة حساب تلقائية للمدى المتأثّر
            $_SESSION['flash_success'] = "تم الحفظ، وأُعيد حساب $nRec راتب تلقائياً / Enregistré + $nRec recalculés" . ($retroNote ?? '');
        }
    } catch (Exception $e) {
        $_SESSION['flash_error'] = $e->getMessage();
    }
    header('Location: ' . BASE_URL . 'pages/social_security.php' . $ssQ);
    exit;
}

if (isset($_GET['delete'])) {
    requireWriteAction(); // 🔒 قراءة-فقط ممنوع + مصدر داخلي فقط
    $r = $db->prepare("SELECT effective_from, effective_to FROM cnss_brackets WHERE id = ?");
    $r->execute([(int)$_GET['delete']]); $rr = $r->fetch();
    msaLookupFlush(); $db->prepare("DELETE FROM cnss_brackets WHERE id = ?")->execute([(int)$_GET['delete']]);
    $nRec = $rr ? recalcSalariesInRange($db, $rr['effective_from'], $rr['effective_to']) : 0;
    $_SESSION['flash_success'] = "تم الحذف، وأُعيد حساب $nRec راتب تلقائياً / Supprimé";
    header('Location: ' . BASE_URL . 'pages/social_security.php' . $ssQ);
    exit;
}

// صف قيد التعديل (إن وُجد)
$editRow = null;
if (isset($_GET['edit'])) {
    $stmt = $db->prepare("SELECT * FROM cnss_brackets WHERE id = ?");
    $stmt->execute([(int)$_GET['edit']]);
    $editRow = $stmt->fetch() ?: null;
}

$rows = $db->query("SELECT * FROM cnss_brackets ORDER BY FIELD(branch,'maladie_maternite','allocations_familiales','fin_de_service','eoc'), effective_from DESC, id DESC")->fetchAll();

// تجميع حسب الفرع للعرض
$byBranch = [];
foreach ($rows as $r) $byBranch[$r['branch']][] = $r;

include __DIR__ . '/../includes/header.php';
?>

<div class="alert alert-info">
    <i class="fas fa-info-circle"></i>
    <?= $lang === 'ar'
        ? 'هنا تُدخل الحد الأقصى (السقف) والحد الأدنى للأجر الخاضع لاشتراك كل فرع، مع فترة كل قيمة (من تاريخ إلى تاريخ) — كل مذكرة أو قانون جديد يصدر عن الدولة يُضاف صفاً مؤرّخاً جديداً بلا مسّ القديم. البرنامج يطبّق الحدود الساري مفعولها حسب شهر الراتب تلقائياً (وتسوية الضمان السنوية تسقف كل شهر بسقفه). اترك الخانة فارغة إذا لا حدّ للفرع.'
        : 'Définissez le plafond et le minimum du salaire soumis à chaque branche, avec une période (du / au) — chaque circulaire de l\'État s\'ajoute comme nouvelle ligne datée. Le calcul applique les limites en vigueur selon le mois. Laissez vide s\'il n\'y a pas de limite.' ?>
</div>

<?php /* 👁️ 14/12/2026 «حط معاينة وبتفتح الصفحة وبقلبها يكون في اذا جديد او تعديل او حزف وبعدين حفظ» + «كبسة كنسل»: نفس شكل صفحة النقل — الخانات مسكّرة حتى «جديد»/«تعديل» */ ?>
<?php /* ⚖️ 15/12/2026: الساري اليوم بسطرين — قانون العمل / قانون المعلمين (عرض فقط) */ require_once __DIR__ . '/../includes/laws_hub.php'; if (($ssVue) !== '') echo lawsHubRegimeBox($db, $lang, $ssVue); ?>
<div class="no-print" id="loiBar" style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:10px">
    <a class="btn btn-primary btn-sm" href="<?= BASE_URL ?>pages/state_laws.php"><i class="fas fa-scale-balanced"></i> <?= $lang === 'ar' ? 'كل القوانين' : 'Toutes les lois' ?></a>
    <a class="btn btn-success btn-sm" id="loiNewBtn" href="<?= e(BASE_URL . 'pages/social_security.php?new=1' . ($ssVue !== '' ? '&vue=' . $ssVue : '')) ?>#loiForm"><i class="fas fa-plus"></i> <?= $lang === 'ar' ? 'جديد' : 'Nouveau' ?></a>
    <?php if ($ssVue !== ''): ?><a class="btn btn-primary btn-sm" href="<?= e(BASE_URL . 'pages/rates_history.php?vue=' . $ssVue) ?>"><i class="fas fa-percent"></i> <?= $lang === 'ar' ? 'النِّسَب' : 'Taux' ?></a><?php endif; ?>
</div>
<div class="card" id="loiForm"<?= ($editRow || !empty($_GET['new'])) ? '' : ' hidden' ?>>
    <div class="card-header"><h3>
        <span dir="ltr"><i class="fas fa-<?= $editRow ? 'pen' : 'plus' ?>"></i> <?= $editRow ? 'Modifier une limite' : 'Nouvelle limite' ?></span>
        <div style="font-size:0.85em;font-weight:600;opacity:0.9"><?= $editRow ? 'تعديل حدّ' : 'جديد — حدّ' ?></div>
    </h3></div>
    <div class="card-body">
        <form method="POST"<?= $editRow ? ' class="lockedit"' : '' ?>>
            <input type="hidden" name="action" value="save">
            <input type="hidden" name="id" value="<?= $editRow ? (int)$editRow['id'] : 0 ?>"><input type="hidden" name="vue" value="<?= e($ssVue) ?>">
            <div class="form-row cols-3">
                <div class="form-group">
                    <label class="form-label">Branche / الفرع</label>
                    <select name="branch" class="form-select" required>
                        <?php foreach (($editRow && !isset($ssBranches[$editRow['branch']]) ? cnssBranches() : $ssBranches) as $key => $names): ?>
                            <option value="<?= $key ?>" <?= ($editRow && $editRow['branch'] === $key) ? 'selected' : '' ?>>
                                <?= e($names['ar']) ?> — <?= e($names['fr']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label">Du / من تاريخ</label>
                    <input type="date" name="effective_from" class="form-control" value="<?= e($editRow['effective_from'] ?? date('Y-m-d')) ?>" required>
                </div>
                <?= lawAutoToNote() ?>
            </div>
            <div class="form-row cols-3">
                <div class="form-group">
                    <label class="form-label">Plafond (L.L) / الحد الأقصى <small>(vide = sans plafond / فارغ = بلا سقف)</small></label>
                    <input type="number" name="max_salary_lbp" class="form-control" min="0" value="<?= e($editRow['max_salary_lbp'] ?? '') ?>">
                </div>
                <div class="form-group">
                    <label class="form-label">Minimum (L.L) / الحد الأدنى <small>(vide = sans minimum / فارغ = بلا حد أدنى)</small></label>
                    <input type="number" name="min_salary_lbp" class="form-control" min="0" value="<?= e($editRow['min_salary_lbp'] ?? '') ?>">
                </div>
                <div class="form-group">
                    <label class="form-label">&nbsp;</label>
                    <div style="display:flex;gap:8px"><button type="submit" class="btn btn-success" style="flex:1"><i class="fas fa-floppy-disk"></i> Enregistrer / حفظ</button>
                    <a href="<?= e(BASE_URL . 'pages/social_security.php' . $ssQ) ?>" class="btn btn-secondary loi-annuler"><i class="fas fa-xmark"></i> Annuler / إلغاء</a></div>
                </div>
            </div>
            <?php if (!$editRow): ?>
            <div class="form-row cols-3" id="ssLaw">
                <div class="form-group">
                    <label class="form-label">Date de parution / تاريخ الصدور <small>(اختياري)</small></label>
                    <input type="date" name="issued_on" class="form-control" value="">
                </div>
                <div class="form-group" style="grid-column:span 2;align-self:end">
                    <div style="padding:10px 14px;border-radius:12px;background:#fef9c3;border:1px solid #fde047;font-weight:600">
                        <?= $lang === 'ar' ? '«من تاريخ» = تاريخ التطبيق. إذا كان بشهر مرق: الأشهر اللي مرقت بتضلّ متل ما هي، والحدّ الجديد بيدخل الحساب من هالشهر، وفرق الأشهر اللي مرقت بيطلع بصفحة «المفعول الرجعي».'
                            : '« Du » = date d’application. Si elle est dans un mois passé : les mois passés restent tels quels, la nouvelle limite entre dans le calcul à partir de ce mois, et la différence des mois passés apparaît dans la page « Rétroactif ».' ?>
                    </div>
                </div>
            </div>
            <?php endif; ?>
            <div class="form-group">
                <label class="form-label">Note / ملاحظة</label>
                <input type="text" name="notes" class="form-control" value="<?= e($editRow['notes'] ?? '') ?>" placeholder="ex: circulaire CNSS n° ... / مثال: تعميم الضمان رقم ... بتاريخ ...">
            </div>
        </form>
    </div>
</div>

<?php foreach ($ssBranches as $key => $names): ?>
<div class="card">
    <div class="card-header"><h3>
        <span dir="ltr"><i class="fas fa-shield-alt"></i> <?= e($names['fr']) ?></span>
        <div style="font-size:0.85em;font-weight:600;opacity:0.9"><?= e($names['ar']) ?></div>
    </h3></div>
    <div class="card-body">
        <table class="table">
            <thead><tr>
                <th>Du / من</th><th>Au / إلى</th>
                <th>Plafond / الحد الأقصى</th>
                <th>Minimum / الحد الأدنى</th>
                <th>Note / ملاحظة</th><th>Action / إجراء</th>
            </tr></thead>
            <tbody>
                <?php if (empty($byBranch[$key])): ?>
                    <tr><td colspan="6" class="text-muted">Aucun / لا يوجد</td></tr>
                <?php else: $nx = lawNextFromMap(array_column($byBranch[$key], 'effective_from')); foreach ($byBranch[$key] as $r): ?>
                    <tr>
                        <td><?= formatDate($r['effective_from']) ?></td>
                        <td class="law-to"><?= lawAutoToCell($r['effective_to'], $nx[(string)$r['effective_from']] ?? null) ?></td>
                        <td><?= $r['max_salary_lbp'] !== null ? '<strong>'.formatLBP($r['max_salary_lbp']).'</strong>' : '<span class="text-muted">sans plafond / بلا سقف</span>' ?></td>
                        <td><?= ($r['min_salary_lbp'] ?? null) !== null ? '<strong>'.formatLBP($r['min_salary_lbp']).'</strong>' : '<span class="text-muted">—</span>' ?></td>
                        <td><small><?= e($r['notes']) ?></small>
                            <?php if (!empty($r['apply_from']) && $r['apply_from'] < $r['effective_from']): ?><br><a class="rh-retro" href="<?= e(BASE_URL . 'pages/law_retro.php?law=cb:' . (int)$r['id']) ?>" style="font-weight:700">⏪ <?= $lang === 'ar' ? 'التطبيق من ' : 'Application dès ' ?><span dir="ltr"><?= e(substr($r['apply_from'], 5, 2) . '/' . substr($r['apply_from'], 0, 4)) ?></span> — <?= $lang === 'ar' ? 'المفعول الرجعي' : 'Rétroactif' ?></a><?php endif; ?></td>
                        <td style="white-space:nowrap">
                            <a href="?edit=<?= $r['id'] ?><?= $ssVue !== '' ? '&vue=' . $ssVue : '' ?>#loiForm" class="btn btn-sm btn-primary"><i class="fas fa-pen"></i> <?= $lang === 'ar' ? 'تعديل' : 'Modifier' ?></a>
                            <a href="?delete=<?= $r['id'] ?><?= $ssVue !== '' ? '&vue=' . $ssVue : '' ?>" class="btn btn-sm btn-danger" data-confirm="Supprimer ? / حذف؟"><i class="fas fa-trash"></i> <?= $lang === 'ar' ? 'حذف' : 'Supprimer' ?></a>
                        </td>
                    </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endforeach; ?>

<?php if ($editRow): /* ✏️ 14/12/2026: كبسة «تعديل» بالسطر هي الإذن ⇒ الخانات تنفتح للكتابة دغري (نفس آلية القفل form-lock، بلا كبسة ثانية) */ ?>
<script>window.addEventListener('load', function () { var b = document.querySelector('#loiForm .lockedit-bar .btn-warning'); if (b) b.click(); });</script>
<?php endif; ?>
<?php include __DIR__ . '/../includes/footer.php'; ?>

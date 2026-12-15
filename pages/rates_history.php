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
// 👁️ 14/12/2026: «معاينة» من لائحة القوانين تفتح قانوناً واحداً (?vue=cnss|eoc|minwage): نِسَبه فقط — عرض فقط، لا يغيّر حفظاً ولا حساباً
$rhVues = ['cnss' => ['cnss_employee_rate', 'cnss_employer_rate', 'family_compensation_rate', 'end_of_service_rate'], 'eoc' => ['eoc_employee_rate', 'eoc_employer_rate'], 'minwage' => ['minimum_wage_lbp']];
$rhVue = (string)($_POST['vue'] ?? ($_GET['vue'] ?? '')); if (!isset($rhVues[$rhVue])) $rhVue = '';
$rhQ = $rhVue !== '' ? '?vue=' . $rhVue : '';
$rhParams = $rhVue !== '' ? array_intersect_key(ratedParams(), array_flip($rhVues[$rhVue])) : ratedParams();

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
            // ⚖️ 15/12/2026 (المرحلة 3): نسبتا المرض والأمومة لكل قانون سطره — قانون العمل / قانون المعلمين. سطر جديد = لقانون واحد؛ السطر القديم (بلا قانون) للاثنين.
            $reg = (string)($_POST['reg'] ?? ''); if (!in_array($reg, cnssRegimes(), true) || !in_array($key, cnssRegKeys(), true)) $reg = '';
            if (in_array($key, cnssRegKeys(), true) && $reg === '' && (int)($_POST['id'] ?? 0) <= 0) throw new Exception('اختَر لأيّ قانون: قانون العمل أو قانون المعلمين / Choisissez la loi : Code du travail ou Loi des enseignants');
            $keyDb = $reg !== '' ? $key . '@' . $reg : $key;
            $value = rhNum($_POST['value'] ?? '');
            if ($value === null) throw new Exception('القيمة مطلوبة');
            $from = $_POST['effective_from'] ?: null;
            // 📅 (14/12/2026) «إلى» لا تُكتب باليد: جديد ⇒ بلا نهاية (ينتهي لحاله عند القانون التالي)؛ تعديل ⇒ نهايته المحفوظة قديماً تبقى
            $to = null; if ((int)($_POST['id'] ?? 0) > 0) { $qTo = $db->prepare("SELECT effective_to FROM rate_history WHERE id = ?"); $qTo->execute([(int)$_POST['id']]); $to = $qTo->fetchColumn() ?: null; if ($to && $from && $to < $from) $to = null; }
            $notes = trim($_POST['notes'] ?? '');
            if (!$from) throw new Exception('تاريخ البداية مطلوب');

            $id = (int)($_POST['id'] ?? 0);
            if ($id > 0) {
                msaLookupFlush(); $db->prepare("UPDATE rate_history SET param_key=?, value=?, effective_from=?, effective_to=?, notes=? WHERE id=?")
                   ->execute([$keyDb, $value, $from, $to, $notes, $id]);
            } else {
                // ⏪ (13/12/2026 «نسب الضمان متل ما اتفقنا… بس يطلع قانون منحط تاريخ وتاريخ تطبيقو» + «واللي قبلو بيضل متل ما هو»): قيمة جديدة بتاريخ ماضٍ
                //    تدخل الحساب من شهر كتابتها، وتاريخها يُحفَظ «تاريخ تطبيق» ⇒ الأشهر التي مرّت لا يُعاد حسابها وفرقها بصفحة المفعول الرجعي.
                [$engFrom, $applyFrom] = scaleVersionLawDates($from);
                $issued = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_POST['issued_on'] ?? '')) ? $_POST['issued_on'] : null;
                if ($applyFrom && $to && $to < $engFrom) throw new Exception('تاريخ النهاية قبل اليوم — قيمة لفترة مرّت كلّها لا تُضاف هنا / Période entièrement passée');
                msaLookupFlush(); $db->prepare("INSERT INTO rate_history (param_key, value, effective_from, effective_to, notes, apply_from, issued_on) VALUES (?,?,?,?,?,?,?)")
                   ->execute([$keyDb, $value, $engFrom, $to, $notes, $applyFrom, $issued]);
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
    header('Location: ' . BASE_URL . 'pages/rates_history.php' . $rhQ);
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
    header('Location: ' . BASE_URL . 'pages/rates_history.php' . $rhQ);
    exit;
}

$editRow = null;
if (isset($_GET['edit'])) {
    $stmt = $db->prepare("SELECT * FROM rate_history WHERE id = ?");
    $stmt->execute([(int)$_GET['edit']]);
    $editRow = $stmt->fetch() ?: null;
}
// ⚖️ «انقل»: نفس أرقام سطر قانون تنفتح للقانون الآخر — لا يُحفَظ شيء قبل كبسة الحفظ
$rhCopy = null;
if (!$editRow && isset($_GET['copy'])) {
    $stmt = $db->prepare("SELECT * FROM rate_history WHERE id = ?"); $stmt->execute([(int)$_GET['copy']]); $rhCopy = $stmt->fetch() ?: null;
    if ($rhCopy && strpos((string)$rhCopy['param_key'], '@') === false) $rhCopy = null;
}
$rhSplitKey = function ($k) { $p = explode('@', (string)$k, 2); return [$p[0], (isset($p[1]) && in_array($p[1], cnssRegimes(), true)) ? $p[1] : '']; };
$rhFormReg = '';
if ($editRow) { [$editRow['param_key'], $rhFormReg] = $rhSplitKey($editRow['param_key']); }
elseif ($rhCopy) { [$rhCopy['param_key'], $rhFormReg] = $rhSplitKey($rhCopy['param_key']); $rhFormReg = $rhFormReg === 'travail' ? 'enseignants' : 'travail'; }
$rhPre = $editRow ?: $rhCopy;   // ما تتعبّى به الخانات
$rhRegLbl = ['travail' => ['Code du travail (employés)', 'قانون العمل (الموظفون)'], 'enseignants' => ['Loi des enseignants (titulaires + contractuels)', 'قانون المعلمين (ملاك + متعاقد)']];

$rows = $db->query("SELECT * FROM rate_history ORDER BY param_key, effective_from DESC, id DESC")->fetchAll();
$byKey = [];
foreach ($rows as $r) { [$bk, $rg] = $rhSplitKey($r['param_key']); $r['reg'] = $rg; $byKey[$bk][] = $r; }
// سطور نسبة لقانون: المشتركة (بلا قانون) + سطور هذا القانون ('' = الكلّ)، الأحدث أوّلاً
$rhRowsFor = function (string $key, string $reg) use ($byKey) {
    $l = array_values(array_filter($byKey[$key] ?? [], fn($r) => $reg === '' || $r['reg'] === '' || $r['reg'] === $reg));
    usort($l, fn($a, $b) => [$b['effective_from'], $b['reg'] !== '', $b['id']] <=> [$a['effective_from'], $a['reg'] !== '', $a['id']]);
    return $l;
};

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

<?php /* 👁️ 14/12/2026 «حط معاينة وبتفتح الصفحة وبقلبها يكون في اذا جديد او تعديل او حزف وبعدين حفظ» + «كبسة كنسل»: نفس شكل صفحة النقل — الخانات مسكّرة حتى «جديد»/«تعديل» */ ?>
<span data-rl-default="both" hidden></span><?= lawsPageTitle((string)$pageTitle) ?><style>/* 🔠 15/12/2026 «دايما العناوين اي حالة لازم تكون مبينة اكتر شي وواضحة»: عنوان المربّع = شريط بلون القانون، أبيض، عريض وكبير */ .loi-box > .card-header { background: var(--lc) !important; padding: 12px 16px; } .loi-box > .card-header h3 { margin: 0; } .loi-box .loi-box-t { color: #fff !important; font-size: 19px; font-weight: 800 !important; line-height: 1.35; } .loi-box .loi-box-t i { color: #fff !important; background: transparent !important; } .loi-box .loi-box-t span { color: #fff !important; font-size: 19px !important; font-weight: 800 !important; letter-spacing: 0 !important; }</style><?php /* ⚖️ 15/12/2026: الساري اليوم بسطرين — قانون العمل / قانون المعلمين (عرض فقط) */ require_once __DIR__ . '/../includes/laws_hub.php'; if (($rhVue) !== '') echo lawsHubRegimeBox($db, $lang, $rhVue); ?>
<div class="no-print" id="loiBar" style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:10px">
    <a class="btn btn-primary btn-sm" href="<?= BASE_URL ?>pages/state_laws.php"><i class="fas fa-scale-balanced"></i> <?= biFA('Toutes les lois', 'كل القوانين') ?></a>
    <a class="btn btn-success btn-sm" id="loiNewBtn" href="<?= e(BASE_URL . 'pages/rates_history.php?new=1' . ($rhVue !== '' ? '&vue=' . $rhVue : '')) ?>#loiForm"><i class="fas fa-plus"></i> <?= biFA('Nouveau', 'جديد') ?></a>
    <?php if ($rhVue === 'cnss' || $rhVue === 'eoc'): ?><a class="btn btn-primary btn-sm" href="<?= e(BASE_URL . 'pages/social_security.php?vue=' . $rhVue) ?>"><i class="fas fa-sliders"></i> <?= biFA('Plafonds et minimums', 'الحدود (السقف والحدّ الأدنى)') ?></a><?php endif; ?>
</div>
<div class="card" id="loiForm"<?= ($editRow || $rhCopy || !empty($_GET['new'])) ? '' : ' hidden' ?>>
    <div class="card-header"><h3>
        <span dir="ltr"><i class="fas fa-<?= $editRow ? 'pen' : 'plus' ?>"></i> <?= $editRow ? 'Modifier une valeur' : 'Nouvelle valeur' ?></span>
        <div style="font-size:0.85em;font-weight:600;opacity:0.9"><?= $editRow ? 'تعديل قيمة' : 'جديد — قيمة' ?></div>
    </h3></div>
    <div class="card-body">
        <form method="POST"<?= $editRow ? ' class="lockedit"' : '' ?>>
            <input type="hidden" name="action" value="save">
            <input type="hidden" name="id" value="<?= $editRow ? (int)$editRow['id'] : 0 ?>"><input type="hidden" name="vue" value="<?= e($rhVue) ?>">
            <div class="form-row cols-4">
                <div class="form-group">
                    <label class="form-label">Valeur / القيمة</label>
                    <select name="param_key" class="form-select" required>
                        <?php foreach (($editRow && !isset($rhParams[$editRow['param_key']]) ? ratedParams() : $rhParams) as $key => $info): ?>
                            <option value="<?= $key ?>" <?= ($rhPre && $rhPre['param_key'] === $key) ? 'selected' : '' ?>>
                                <?= e($info['ar']) ?> — <?= e($info['fr']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label">Montant / المقدار</label>
                    <input type="number" name="value" class="form-control" step="0.0001" value="<?= e($rhPre['value'] ?? '') ?>" required>
                </div>
                <div class="form-group">
                    <label class="form-label">Du / من تاريخ</label>
                    <input type="date" name="effective_from" class="form-control" value="<?= e(($rhCopy ? (($rhCopy['apply_from'] ?? '') ?: $rhCopy['effective_from']) : null) ?? $editRow['effective_from'] ?? date('Y-m-d')) ?>" required>
                </div>
                <?= lawAutoToNote() ?>
            </div>
            <?php /* ⚖️ 15/12/2026: لأيّ قانون (نسبتا المرض والأمومة فقط) — تظهر وتُطلَب لحالها حسب القيمة المختارة */ ?>
            <div class="form-group" id="rhRegPick" data-keys="<?= e(implode(',', cnssRegKeys())) ?>" style="padding:10px 14px;border:1px solid #cbd5e1;border-radius:12px;background:#f8fafc" hidden>
                <label class="form-label"><?= biFA('Quelle loi', 'لأيّ قانون') ?></label>
                <div style="display:flex;gap:18px;flex-wrap:wrap">
                    <?php foreach ($rhRegLbl as $rk => $rl): ?><label style="font-weight:700"><input type="radio" name="reg" value="<?= $rk ?>" <?= $rhFormReg === $rk ? 'checked' : '' ?>> <?= e($rl[$lang === 'ar' ? 1 : 0]) ?></label><?php endforeach; ?>
                    <?php if ($editRow && $rhFormReg === ''): ?><label style="font-weight:700"><input type="radio" name="reg" value="" checked> <?= biFA('Les deux lois (ancienne ligne commune)', 'للقانونين (سطر قديم مشترك)') ?></label><?php endif; ?>
                </div>
                <?php if ($rhCopy): ?><div style="margin-top:6px;color:#0369a1;font-weight:600"><i class="fas fa-copy"></i> <?= $lang === 'ar' ? 'منقول: نفس الأرقام للقانون التاني — ما بينحفظ شي قبل كبسة «حفظ».' : 'Copié : mêmes chiffres pour l’autre loi — rien n’est enregistré avant « Enregistrer ».' ?></div><?php endif; ?>
            </div>
            <script>(function () { var b = document.getElementById('rhRegPick'), s = document.querySelector('#loiForm select[name=param_key]'); if (!b || !s) return; var ks = b.getAttribute('data-keys').split(',');
                function up() { var on = ks.indexOf(s.value) >= 0; b.hidden = !on; b.querySelectorAll('input[name=reg]').forEach(function (r) { r.disabled = !on; r.required = on; }); } s.addEventListener('change', up); up(); })();</script>
            <?php if (!$editRow): ?>
            <div class="form-row cols-4" id="rhLaw">
                <div class="form-group">
                    <label class="form-label">Date de parution / تاريخ الصدور <small>(اختياري)</small></label>
                    <input type="date" name="issued_on" class="form-control" value="<?= e($rhCopy['issued_on'] ?? '') ?>">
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
                    <input type="text" name="notes" class="form-control" value="<?= e($rhPre['notes'] ?? '') ?>" placeholder="<?= $lang==='ar'?'مثال: مرسوم رقم ... بتاريخ ...':'ex: décret n° ...' ?>">
                </div>
                <div class="form-group">
                    <label class="form-label">&nbsp;</label>
                    <div style="display:flex;gap:8px"><button type="submit" class="btn btn-success" style="flex:1"><i class="fas fa-floppy-disk"></i> Enregistrer / حفظ</button>
                    <a href="<?= e(BASE_URL . 'pages/rates_history.php' . $rhQ) ?>" class="btn btn-secondary loi-annuler"><i class="fas fa-xmark"></i> Annuler / إلغاء</a></div>
                </div>
            </div>
        </form>
    </div>
</div>

<?php /* ⚖️ 15/12/2026 (المرحلة 3): الضمان بسطرين — قانون العمل (3 فروع) ثمّ قانون المعلمين (المرض والأمومة فقط). باقي الصفحات كما هي. */
$rhGroups = $rhVue === 'cnss' ? [['travail', $rhParams], ['enseignants', array_intersect_key($rhParams, array_flip(cnssRegKeys()))]] : [['', $rhParams]];
foreach ($rhGroups as [$rhReg, $rhGp]): ?>
<?php if ($rhReg !== ''): ?><h3 class="rh-reg-title" id="rhReg-<?= $rhReg ?>" style="margin:18px 0 8px;padding:12px 16px;border-radius:10px;background:#0f172a;color:#fff!important;font-size:20px!important;font-weight:800!important"><i class="fas fa-scale-balanced"></i> <?= e($rhRegLbl[$rhReg][0]) ?> — <?= e($rhRegLbl[$rhReg][1]) ?><?php if ($rhReg === 'enseignants'): ?> <small style="font-weight:400;opacity:.9">— <?= $lang === 'ar' ? 'فرع واحد: المرض والأمومة' : 'une seule branche : maladie-maternité' ?></small><?php endif; ?></h3><?php endif; ?>
<?php foreach ($rhGp as $key => $info): $rhList = $rhRowsFor($key, $rhReg); ?>
<?php /* 🎨 15/12/2026 «كل حالة بمربع لحالها ومفرق عن غيرها»: لون لكل فرع */ $rhC = ['cnss_employee_rate' => '#15803d', 'cnss_employer_rate' => '#0e7490', 'family_compensation_rate' => '#0d9488', 'end_of_service_rate' => '#7c3aed', 'eoc_employee_rate' => '#2563eb', 'eoc_employer_rate' => '#4338ca', 'minimum_wage_lbp' => '#475569'][$key] ?? '#475569'; ?>
<div class="card loi-box" data-rh-reg="<?= e($rhReg) ?>" data-rh-key="<?= e($key) ?>" style="--lc:<?= $rhC ?>;border:2px solid <?= $rhC ?>;border-inline-start-width:10px;margin-bottom:14px">
    <div class="card-header"><h3>
        <?php /* 🌐 15/12/2026 «ليش كاتب بس بالفرنسي»: العنوان بلغة الواجهة */ ?><span class="loi-box-t" style="color:<?= $rhC ?>"><i class="fas fa-percent"></i> <span dir="ltr"><?= e($info['fr']) ?></span></span>
        <div class="loi-box-t" style="color:<?= $rhC ?>;font-weight:700"><?= e($info['ar']) ?></div>
    </h3></div>
    <div class="card-body">
        <table class="table">
            <thead><tr><th>Du / من</th><th>Au / إلى</th><th>Valeur / القيمة</th><th>Note / ملاحظة</th><th>Action / إجراء</th></tr></thead>
            <tbody>
                <?php if (empty($rhList)): ?>
                    <tr><td colspan="5" class="text-muted">—</td></tr>
                <?php else: $nx = lawNextFromMap(array_column($rhList, 'effective_from')); foreach ($rhList as $r): ?>
                    <tr>
                        <td><?= formatDate($r['effective_from']) ?><?php if (in_array($key, cnssRegKeys(), true)): ?><br><small class="rh-reg-badge" style="color:#64748b"><?= e($r['reg'] === '' ? ($lang === 'ar' ? 'للقانونين' : 'les deux lois') : $rhRegLbl[$r['reg']][$lang === 'ar' ? 1 : 0]) ?></small><?php endif; ?></td>
                        <td class="law-to"><?= lawAutoToCell($r['effective_to'], $nx[(string)$r['effective_from']] ?? null) ?></td>
                        <td><strong><?= fmtRate($key, $r['value']) ?></strong></td>
                        <td><small><?= e($r['notes']) ?></small>
                            <?php if (!empty($r['apply_from']) && $r['apply_from'] < $r['effective_from']): ?><br><a class="rh-retro" href="<?= e(BASE_URL . 'pages/law_retro.php?law=rt:' . (int)$r['id']) ?>" style="font-weight:700">⏪ <?= $lang === 'ar' ? 'التطبيق من ' : 'Application dès ' ?><span dir="ltr"><?= e(substr($r['apply_from'], 5, 2) . '/' . substr($r['apply_from'], 0, 4)) ?></span> — <?= biFA('Rétroactif', 'المفعول الرجعي') ?></a><?php endif; ?></td>
                        <td style="white-space:nowrap">
                            <?php if ($r['reg'] !== ''): ?><a href="?copy=<?= $r['id'] ?><?= $rhVue !== '' ? '&vue=' . $rhVue : '' ?>#loiForm" class="btn btn-sm btn-info rh-copier" title="<?= $lang === 'ar' ? 'بتنفتح نفس الأرقام للقانون التاني — ما بينحفظ شي قبل كبسة «حفظ»' : 'Ouvre les mêmes chiffres pour l’autre loi — rien n’est enregistré avant « Enregistrer »' ?>"><i class="fas fa-copy"></i> <?= $r['reg'] === 'travail' ? ($lang === 'ar' ? 'انقل لقانون المعلمين' : 'Copier → enseignants') : ($lang === 'ar' ? 'انقل لقانون العمل' : 'Copier → Code du travail') ?></a><?php endif; ?>
                            <a href="?edit=<?= $r['id'] ?><?= $rhVue !== '' ? '&vue=' . $rhVue : '' ?>#loiForm" class="btn btn-sm btn-primary"><i class="fas fa-pen"></i> <?= biFA('Modifier', 'تعديل') ?></a>
                            <a href="?delete=<?= $r['id'] ?><?= $rhVue !== '' ? '&vue=' . $rhVue : '' ?>" class="btn btn-sm btn-danger" data-confirm="Supprimer ? / حذف؟"><i class="fas fa-trash"></i> <?= biFA('Supprimer', 'حذف') ?></a>
                        </td>
                    </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endforeach; endforeach; ?>

<?php if ($editRow): /* ✏️ 14/12/2026: كبسة «تعديل» بالسطر هي الإذن ⇒ الخانات تنفتح للكتابة دغري (نفس آلية القفل form-lock، بلا كبسة ثانية) */ ?>
<script>window.addEventListener('load', function () { var b = document.querySelector('#loiForm .lockedit-bar .btn-warning'); if (b) b.click(); });</script>
<?php endif; ?>
<?php include __DIR__ . '/../includes/footer.php'; ?>

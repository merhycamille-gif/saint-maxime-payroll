<?php
/**
 * ⏪ صفحة «المفعول الرجعي» (12/12/2026): بطاقة شهر بشهر لكل موظف — كان / صار / الفرق — للقوانين التي تاريخ تطبيقها قبل شهر كتابتها.
 * قراءة فقط للرواتب (includes/law_retro.php)؛ الكتابة الوحيدة = علامة «دُفع الفرق» لكل شهر (law_retro_paid).
 */
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/laws_hub.php';
require_once __DIR__ . '/../includes/law_retro.php';
requireLogin();
requireCsrf();
$currentPage = 'state_laws';
$pageTitle = 'Rétroactif / المفعول الرجعي';
$db = getDB();
$lang = $_SESSION['lang'] ?? 'fr';
lawRetroEnsure();
$rtSelf = BASE_URL . 'pages/law_retro.php';
$rtIds = array_map('intval', activeSchoolIds() ?: allActiveSchoolIdsCached());
$rtLaws = lawRetroLaws($db);
$rtLaw = (string)($_GET['law'] ?? $_POST['law'] ?? ''); if (!isset($rtLaws[$rtLaw])) $rtLaw = $rtLaws ? (string)array_key_first($rtLaws) : '';
$rtEmp = (int)($_GET['emp'] ?? $_POST['emp'] ?? 0);
$rtCan = canEdit();
$rtEtat = in_array((string)($_GET['etat'] ?? ''), ['cnss', 'eoc', 'tax'], true) ? (string)$_GET['etat'] : '';
$rtYm = preg_match('/^\d{4}-\d{2}$/', (string)($_GET['ym'] ?? '')) ? (string)$_GET['ym'] : '';
$rtPar = ($rtEtat !== '' && (string)($_GET['par'] ?? '') === 'emp');   // 📋 14/12/2026 «لائحة مستقلة»: نفس الكشف، سطر لكل موظف

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'retro_pay') {
    $back = $rtSelf . '?law=' . urlencode($rtLaw) . ($rtEmp ? '&emp=' . $rtEmp : '');
    if (!$rtCan || $rtLaw === '') { $_SESSION['flash_error'] = 'Modification non autorisée / لا صلاحية للتعديل.'; header('Location: ' . $back); exit; }
    $ym = (string)($_POST['ym'] ?? ''); $kind = (string)($_POST['kind'] ?? ''); $paid = ((string)($_POST['paid'] ?? '1') === '1');
    $sel = array_filter(lawRetroRows($db, $rtIds, $rtLaw, $rtEmp ?: null), fn($r) => ($ym === '' || $r['ym'] === $ym) && ($kind === '' || $r['kind'] === $kind));
    $n = lawRetroMark($db, $sel, $paid, (string)($_SESSION['username'] ?? ''));
    $_SESSION['flash_success'] = $paid ? "✅ $n ligne(s) marquée(s) payée(s) — les salaires ne sont pas modifiés / تعلّم $n سطر «مدفوع» — الرواتب لم تُمسّ." : "↩️ $n ligne(s) remise(s) à payer / رجع $n سطر «غير مدفوع».";
    header('Location: ' . $back); exit;
}

/* 📤 14/12/2026 «ليش دايما بتسالني عن الطبع»: ورقة المفعول الرجعي متل كل ورقة بالبرنامج — شريط الصفحة نفسه (طباعة · PDF · واتساب · إيميل)؛
   على بطاقة موظف: اسم الملف باسمه ورقمه/إيميله جاهزان بالكبسة (يبقى له أن يغيّر لمن يرسل). لا إرسال تلقائي. */
$exportTitle = $rtPar ? 'Liste_differences_' . ['cnss' => 'CNSS', 'eoc' => 'Caisse', 'tax' => 'Impot'][$rtEtat] : 'Retroactif';
if ($rtEmp && $rtIds) {
    $rtE = $db->prepare("SELECT first_name_fr, last_name_fr, phone1, email FROM employees WHERE id = ? AND is_deleted = 0 AND school_id IN (" . implode(',', $rtIds) . ")"); $rtE->execute([$rtEmp]);
    if ($rtE = $rtE->fetch(PDO::FETCH_ASSOC)) { $exportTitle = 'Retroactif_' . trim($rtE['first_name_fr'] . '_' . $rtE['last_name_fr'], '_'); $exportOpts = ['phone' => (string)($rtE['phone1'] ?? ''), 'email' => (string)($rtE['email'] ?? '')]; }
}
include __DIR__ . '/../includes/header.php';
$rtAr = ($lang === 'ar'); $T = fn($fr, $a) => $rtAr ? $a : $fr;
$my = fn(string $ym) => substr($ym, 5, 2) . '/' . substr($ym, 0, 4);
$isSc = false;
$kindLbl = ['salary' => $T('Salaire', 'الراتب'), 'children' => $T('Allocation enfants', 'تعويض الأولاد'), 'spouse' => $T('Allocation épouse', 'تعويض الزوجة'), 'transport' => $T('Transport', 'النقل'), 'salary_m13' => $T('Différence d’indemnité de fin de service (13e mois)', 'فرق تعويض نهاية الخدمة (الشهر 13)')];
$typeLbl = ['enseignant_titulaire' => $T('Titulaire', 'ملاك'), 'enseignant_contractuel' => $T('Contractuel', 'متعاقد'), 'employe' => $T('Employé', 'موظف')];
$lawTitle = function (array $l) use ($T, $lang): string {
    if (in_array($l['type'], ['rate', 'ceil', 'tax'], true)) return $lang === 'ar' ? $l['name_ar'] : $l['name_fr'];
    if ($l['type'] === 'scale') return $T('Grille des salaires : ', 'سلسلة الرواتب: ') . ($lang === 'ar' ? ($l['name_ar'] ?: $l['name_fr']) : ($l['name_fr'] ?: $l['name_ar']));
    if ($l['type'] === 'transport') return $T('Transport journalier : ', 'النقل اليومي: ') . formatLBP($l['amount']);
    $v = []; if ($l['child'] !== null) $v[] = formatLBP($l['child']) . ' ' . $T('par enfant', 'للولد'); if ($l['spouse'] !== null) $v[] = formatLBP($l['spouse']) . ' ' . $T('épouse', 'للزوجة');
    return $T('Allocations familiales : ', 'التعويض العائلي: ') . implode(' · ', $v) . ' — ' . lawsHubCatsLabel($l['cats'], $lang);
};
$cur = $rtLaw !== '' ? $rtLaws[$rtLaw] : null;
$rows = $cur ? lawRetroRows($db, $rtIds, $rtLaw, $rtEmp ?: null) : [];
$isSc = lawRetroIsSalary($cur);   // سلسلة أو نسبة: فرق بأجزاء الراتب + كشوفات الدولة
$sumD = function (array $rs, string $k): int { $t = 0; foreach ($rs as $r) $t += (int)($r['d'][$k] ?? 0); return $t; };
?>
<span data-rl-default="both" hidden></span><?= lawsPageTitle((string)$pageTitle) ?><style>
.rt-card .card-body { padding: 14px 16px; }
.rt-law { display: flex; gap: 8px; flex-wrap: wrap; margin-bottom: 12px; }
.rt-info { background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 10px; padding: 10px 14px; margin-bottom: 12px; line-height: 1.9; }
.rt-info b { color: var(--primary); }
table.rt-table { width: 100%; border-collapse: collapse; }
table.rt-table th, table.rt-table td { padding: 7px 10px; border: 1px solid #e2e8f0; font-size: 14px; }
table.rt-table th { background: #f1f5f9; text-align: start; white-space: nowrap; }
table.rt-table td.n, table.rt-table th.n { text-align: end; direction: ltr; white-space: nowrap; }
table.rt-table td.d { font-weight: 700; color: #166534; }
table.rt-table td.d.neg { color: #b91c1c; }
table.rt-table tfoot td { font-weight: 700; background: #f8fafc; }
.rt-ok { color: #166534; font-weight: 700; }
.rt-no { color: #b45309; font-weight: 700; }
.rt-acts { display: flex; gap: 8px; flex-wrap: wrap; align-items: center; margin: 10px 0; }
.rt-acts form { margin: 0; display: flex; gap: 6px; align-items: center; }
.rt-acts select { height: 34px; border: 1px solid #cbd5e1; border-radius: 8px; padding: 0 8px; }
</style>
<div class="card rt-card" id="rtCard">
    <div class="card-header"><h3><i class="fas fa-clock-rotate-left"></i> <?= biFA('Rétroactif — différence mois par mois', 'المفعول الرجعي — الفرق شهر بشهر') ?></h3></div>
    <div class="card-body">
    <?php if (!$rtLaws): ?>
        <p style="font-weight:700"><?= $T('Aucune loi rétroactive pour le moment.', 'ما في قانون بمفعول رجعي هلّق.') ?></p>
        <p class="text-muted"><?= $T('Une loi devient rétroactive quand sa date d’application est avant le mois où elle est saisie. Elle apparaît alors ici toute seule.', 'القانون بيصير رجعي بس يكون تاريخ تطبيقو قبل الشهر اللي انكتب فيه. ساعتها بيطلع هون لحالو.') ?></p>
        <a class="btn btn-primary btn-sm no-print" href="<?= BASE_URL ?>pages/state_laws.php"><i class="fas fa-scale-balanced"></i> <?= biFA('Toutes les lois', 'كل القوانين') ?></a>
    <?php else: ?>
        <?php if (count($rtLaws) > 1): ?><div class="rt-law no-print">
            <?php foreach ($rtLaws as $k => $l): ?><a class="btn btn-sm <?= $k === $rtLaw ? 'btn-primary' : 'btn-secondary' ?>" href="<?= e($rtSelf . '?law=' . urlencode($k)) ?>"><?= e($lawTitle($l)) ?> (<?= e($my($l['apply'])) ?>)</a><?php endforeach; ?>
        </div><?php endif; ?>
        <div class="rt-info">
            <b><?= e($lawTitle($cur)) ?></b><br>
            <?= $T('Date d’application : ', 'تاريخ التطبيق: ') ?><b dir="ltr"><?= e($my($cur['apply'])) ?></b>
            <?php if ($cur['issued'] !== ''): ?> · <?= $T('Parution : ', 'الصدور: ') ?><b dir="ltr"><?= e($my($cur['issued'])) ?></b><?php endif; ?>
            · <?= $T('Dans le salaire à partir de : ', 'دخل الراتب من: ') ?><b dir="ltr"><?= e($my($cur['engine'])) ?></b><br>
            <?= $T('Mois de différence : ', 'أشهر الفرق: ') ?><b dir="ltr"><?= e(implode(' · ', array_map($my, $cur['months']))) ?></b><br>
            <?= $isSc
                ? $T('Ces mois restent comme ils ont été payés. Pour chaque mois : la différence du salaire, ce qui en est retenu (CNSS, Caisse, impôt — aux taux et plafonds de ce mois-là) et le net à payer. Le tout se paie à part, quand l’école le veut.',
                     'هالأشهر بتبقى متل ما انقبضت. لكل شهر: فرق الراتب، واللي بينحسم منّو (ضمان، صندوق، ضريبة — بنسب وسقوف هيداك الشهر)، والصافي اللي بيندفع للموظف. وبيندفع لحالو، وقت ما المدرسة بدّها.')
                : $T('Ces mois restent comme ils ont été payés. La différence ci-dessous se paie à part, quand l’école le veut. Elle est nette : les allocations familiales et le transport sont hors CNSS, Caisse et impôt.',
                     'هالأشهر بتبقى متل ما انقبضت. الفرق تحت بيندفع لحالو، وقت ما المدرسة بدّها. والفرق كلّو صافي: التعويض العائلي والنقل خارج الضمان والصندوق والضريبة.') ?>
        </div>

        <?php if ($isSc && $rtEtat !== '' && !$rtEmp): /* ===== 🧾 كشف اسمي تكميلي لجهة ===== */
            $etL = ['cnss' => [$T('Sécurité sociale (CNSS)', 'الضمان الاجتماعي'), $T('N° CNSS', 'رقم الضمان'), $T('Part de l’employé', 'عن الموظف'), $T('Part de l’école', 'على المدرسة')],
                    'eoc'  => [$T('Caisse des indemnités', 'صندوق التعويضات'), $T('N° Caisse', 'رقم الصندوق'), $T('Part de l’enseignant', 'عن الأستاذ'), $T('Part de l’école', 'على المدرسة')],
                    'tax'  => [$T('Impôt sur le revenu (Finances)', 'ضريبة الدخل (المالية)'), $T('N° Finances', 'الرقم المالي'), $T('Impôt', 'الضريبة'), '']][$rtEtat];
            $rtFx = $rtEtat === 'eoc' ? lawRetroFundExtraMonths($cur) : [];   // 🏛️ أشهر «للصندوق فقط» (دخلتها السلسلة بنصّ الفصل)
            $rtMs = array_merge($cur['months'], $rtFx);
            if ($rtFx) { $rows = array_merge($rows, lawRetroRows($db, $rtIds, $rtLaw, null, true)); usort($rows, fn($x, $y) => [$x['school_id'], $x['name'], $x['ym']] <=> [$y['school_id'], $y['name'], $y['ym']]); }
            $et = lawRetroEtat($rows, $rtEtat, $rtYm); $hasSch = $rtEtat !== 'tax'; $bs = []; foreach ($et as $x) $bs[$x['school_id']][] = $x; ?>
            <h4 style="margin:0 0 4px" id="rtEtatTitle"><?= $rtPar ? $T('Liste des différences (une ligne par personne) — ', 'لائحة الفروقات (سطر لكل واحد) — ') : $T('État nominatif complémentaire — ', 'كشف اسمي تكميلي — ') ?><?= e($etL[0]) ?> — <span dir="ltr"><?= e($rtYm !== '' ? $my($rtYm) : implode(' · ', array_map($my, $rtMs))) ?></span></h4>
            <p class="text-muted" style="margin:0 0 10px"><?= $T('Différence due à : ', 'الفرق بسبب: ') ?><?= e($lawTitle($cur)) ?></p>
            <form method="GET" class="rt-acts no-print no-quicksave"><input type="hidden" name="law" value="<?= e($rtLaw) ?>"><input type="hidden" name="etat" value="<?= e($rtEtat) ?>"><?php if ($rtPar): ?><input type="hidden" name="par" value="emp"><?php endif; ?>
                <select name="ym"><option value=""><?= $T('Tous les mois', 'كل الأشهر') ?></option><?php foreach ($rtMs as $m): ?><option value="<?= e($m) ?>"<?= $m === $rtYm ? ' selected' : '' ?>><?= e($my($m)) ?></option><?php endforeach; ?></select> <button type="submit" class="btn btn-success btn-sm" id="rtEtatGo"><i class="fas fa-eye"></i> <?= biFA('Afficher', 'عرض') ?></button>
                <a class="btn btn-primary btn-sm" id="rtParTog" href="<?= e($rtSelf . '?law=' . urlencode($rtLaw) . '&etat=' . $rtEtat . ($rtPar ? '' : '&par=emp') . ($rtYm !== '' ? '&ym=' . $rtYm : '')) ?>"><i class="fas fa-<?= $rtPar ? 'calendar-days' : 'list-ol' ?>"></i> <?= $rtPar ? $T('Mois par mois', 'شهر بشهر') : $T('Une ligne par personne', 'سطر لكل واحد') ?></a>
                <a class="btn btn-primary btn-sm" href="<?= e($rtSelf . '?law=' . urlencode($rtLaw)) ?>"><i class="fas fa-users"></i> <?= biFA('Tous les employés', 'كل الموظفين') ?></a></form>
            <?php if (!$rtPar && $rtEtat === 'cnss' && $et): /* 🧾 ورقة التصريح الشهري نفسها (190A) بأرقام الفرق — ورقة لكل شهر + خيار أشهر مع بعض */
                $u190 = BASE_URL . 'pages/official_export.php?form=cnss_contrib_monthly&retro=' . urlencode($rtLaw); ?>
            <div class="rt-info no-print" id="rt190"><b><?= biFA('Déclaration complémentaire CNSS (formulaire 190A, rempli avec la différence) — une feuille par mois :', 'تصريح الضمان التكميلي (نفس ورقة التصريح الشهري 190A، معبّاية بالفرق) — ورقة لكل شهر:') ?></b><br>
                <?php foreach ($cur['months'] as $m): $um = $u190 . '&month=' . (int)substr($m, 5, 2) . '&year=' . (int)substr($m, 0, 4); ?>
                <span class="rt-m" style="display:inline-flex;gap:6px;align-items:center;margin:6px 0 0 14px"><span dir="ltr" style="font-weight:700"><?= e($my($m)) ?></span>
                    <a class="btn btn-primary btn-sm" target="_blank" href="<?= e($um . '&format=pdf') ?>"><i class="fas fa-print"></i> <?= biFA('Imprimer', 'طباعة') ?></a>
                    <a class="btn btn-success btn-sm" href="<?= e($um . '&format=xlsx') ?>"><i class="fas fa-file-excel"></i> Excel</a></span>
                <?php endforeach; ?>
                <?php if (count($cur['months']) > 1): ?>
                <div class="rt-combo" data-base="<?= e($u190) ?>" data-fmt="&format=pdf" style="margin-top:10px;display:flex;gap:10px;align-items:center;flex-wrap:wrap"><b><?= biFA('Ou plusieurs mois sur une seule feuille :', 'أو أشهر مع بعض بورقة وحدة:') ?></b>
                    <?php foreach ($cur['months'] as $m): ?><label style="display:inline-flex;gap:4px;align-items:center"><input type="checkbox" class="rt-cm" value="<?= e($m) ?>"> <span dir="ltr"><?= e($my($m)) ?></span></label><?php endforeach; ?>
                    <a class="btn btn-primary btn-sm rt-combo-go" target="_blank" href="#"><i class="fas fa-layer-group"></i> <?= biFA('Une feuille pour les mois cochés', 'ورقة وحدة للأشهر المشيَّكة') ?></a></div>
                <?php endif; ?>
                <small class="text-muted"><?= $T('La déclaration d’origine du mois n’est pas modifiée. La feuille suit les écoles choisies en haut (un numéro CNSS).', 'التصريح الأصلي للشهر ما بيتغيّر. الورقة بتتبع المدارس المختارة من فوق (رقم ضمان واحد).') ?></small></div>
            <?php endif; ?>
            <?php if (!$rtPar && $rtEtat === 'tax' && $et): /* 🧾 ورقة ر10 نفسها بضريبة الفرق — ورقة لكل شهر + خيار أشهر مع بعض */
                $uR = BASE_URL . 'pages/official_export.php?form=mof_r10&retro=' . urlencode($rtLaw); ?>
            <div class="rt-info no-print" id="rtR10"><b><?= biFA('R10 complémentaire (même formulaire R10, rempli avec l’impôt sur la différence) — une feuille par mois :', 'ر10 التكميلية (نفس ورقة ر10، معبّاية بضريبة الفرق) — ورقة لكل شهر:') ?></b><br>
                <?php foreach ($cur['months'] as $m): ?>
                <span class="rt-m" style="display:inline-flex;gap:6px;align-items:center;margin:6px 0 0 14px"><span dir="ltr" style="font-weight:700"><?= e($my($m)) ?></span>
                    <a class="btn btn-primary btn-sm" target="_blank" href="<?= e($uR . '&rm=' . $m) ?>"><i class="fas fa-print"></i> <?= biFA('Imprimer', 'طباعة') ?></a>
                    <a class="btn btn-success btn-sm" href="<?= e($uR . '&rm=' . $m . '&format=xlsx') ?>"><i class="fas fa-file-excel"></i> Excel</a></span>
                <?php endforeach; ?>
                <?php if (count($cur['months']) > 1): ?>
                <div class="rt-combo" data-base="<?= e($uR) ?>" data-fmt="" style="margin-top:10px;display:flex;gap:10px;align-items:center;flex-wrap:wrap"><b><?= biFA('Ou plusieurs mois sur une seule feuille :', 'أو أشهر مع بعض بورقة وحدة:') ?></b>
                    <?php foreach ($cur['months'] as $m): ?><label style="display:inline-flex;gap:4px;align-items:center"><input type="checkbox" class="rt-cm" value="<?= e($m) ?>"> <span dir="ltr"><?= e($my($m)) ?></span></label><?php endforeach; ?>
                    <a class="btn btn-primary btn-sm rt-combo-go" target="_blank" href="#"><i class="fas fa-layer-group"></i> <?= biFA('Une feuille pour les mois cochés', 'ورقة وحدة للأشهر المشيَّكة') ?></a></div>
                <?php endif; ?>
                <small class="text-muted"><?= $T('Le R10 d’origine du trimestre n’est pas modifié. La feuille suit l’école choisie en haut.', 'ر10 الأصلية للفصل ما بتتغيّر. الورقة بتتبع المدرسة المختارة من فوق.') ?></small></div>
            <?php endif; ?>
            <?php if (!$rtPar && $rtEtat === 'eoc' && $et): /* 🏛️🧾 ورقة البيان المالي الفصلي نفسها بأرقام الفرق — ورقة لكل شهر + خيار أشهر الفصل مع بعض */
                $rtQ = []; foreach ($rtMs as $m) { $qy = (int)substr($m, 0, 4); $qm = (int)substr($m, 5, 2); $rtQ[$qm >= 10 ? ($qy + 1) . '01' : $qy . '0' . (intdiv($qm - 1, 3) + 2)][] = $m; } ?>
            <div class="rt-info no-print" id="rtEocSheet"><b><?= biFA('État financier complémentaire de la Caisse (même feuille trimestrielle, remplie avec la différence) — une feuille par mois :', 'بيان الصندوق المالي التكميلي (نفس ورقة البيان المالي الفصلي، معبّاية بالفرق) — ورقة لكل شهر:') ?></b>
                <?php foreach ($rtQ as $qc => $qms): $uE = BASE_URL . 'pages/eoc_portal.php?tab=financial&period=' . $qc . '&export=sheet&retro=' . urlencode($rtLaw); ?>
                <div style="margin-top:8px"><span style="font-weight:700;color:var(--primary)"><?= $T('Trimestre ', 'الفصل ') ?><span dir="ltr"><?= e($qc) ?></span></span><br>
                    <?php foreach ($qms as $m): ?>
                    <span class="rt-m" style="display:inline-flex;gap:6px;align-items:center;margin:6px 0 0 14px"><span dir="ltr" style="font-weight:700"><?= e($my($m)) ?></span>
                        <a class="btn btn-primary btn-sm" target="_blank" href="<?= e($uE . '&rm=' . $m) ?>"><i class="fas fa-print"></i> <?= biFA('Imprimer', 'طباعة') ?></a>
                        <a class="btn btn-success btn-sm" href="<?= e($uE . '&rm=' . $m . '&fmt=pdf') ?>"><i class="fas fa-file-pdf"></i> PDF</a></span>
                    <?php endforeach; ?>
                    <?php if (count($qms) > 1): ?>
                    <div class="rt-combo" data-base="<?= e($uE) ?>" data-fmt="" style="margin-top:8px;display:flex;gap:10px;align-items:center;flex-wrap:wrap"><b><?= biFA('Ou plusieurs mois sur une seule feuille :', 'أو أشهر مع بعض بورقة وحدة:') ?></b>
                        <?php foreach ($qms as $m): ?><label style="display:inline-flex;gap:4px;align-items:center"><input type="checkbox" class="rt-cm" value="<?= e($m) ?>"> <span dir="ltr"><?= e($my($m)) ?></span></label><?php endforeach; ?>
                        <a class="btn btn-primary btn-sm rt-combo-go" target="_blank" href="#"><i class="fas fa-layer-group"></i> <?= biFA('Une feuille pour les mois cochés', 'ورقة وحدة للأشهر المشيَّكة') ?></a></div>
                    <?php endif; ?></div>
                <?php endforeach; ?>
                <?php if ($rtFx): ?><div style="margin-top:8px;color:#b45309;font-weight:600"><?= $T('Mois ', 'شهر ') ?><span dir="ltr"><?= e(implode(' · ', array_map($my, $rtFx))) ?></span><?= $T(' : l’augmentation est déjà dans le salaire, mais l’état trimestriel d’origine est calculé sur le salaire du premier mois du trimestre — sa différence est donc due à la Caisse ici.', ': الزيادة داخلة بالراتب أصلاً، بس البيان الفصلي الأصلي محسوب على راتب أوّل شهر بالفصل — ففرقو بينصرَّح للصندوق هون.') ?></div><?php endif; ?>
                <small class="text-muted"><?= $T('L’état d’origine du trimestre n’est pas modifié. La feuille suit l’école choisie en haut.', 'البيان الأصلي للفصل ما بيتغيّر. الورقة بتتبع المدرسة المختارة من فوق.') ?></small></div>
            <?php endif; ?>
            <?php if (!$et): ?><p style="font-weight:700"><?= $T('Rien à déclarer pour cet organisme.', 'ما في شي ينصرَّح لهالجهة.') ?></p><?php elseif ($rtPar): /* ===== 📋 لائحة مستقلة: سطر لكل موظف ===== */
                $pe = lawRetroEtatParEmp($et); $bp = []; foreach ($pe as $x) $bp[$x['school_id']][] = $x; ?>
            <?php if ($rtEtat === 'eoc'): ?><div class="rt-info" id="rtListeInfo"><?= $T('Liste gardée dans le programme : rien n’est envoyé au site de la Caisse. Mêmes chiffres que l’état complémentaire mois par mois.', 'لائحة بتضلّ بالبرنامج: ما في شي بيتبعت على موقع الصندوق. نفس أرقام الكشف التكميلي شهر بشهر.') ?></div><?php endif; ?>
            <table class="rt-table" id="rtListe">
                <thead><tr><th class="n">#</th><th><?= biFA('Nom', 'الاسم') ?></th><th><?= e($etL[1]) ?></th><th><?= biFA('Mois', 'الأشهر') ?></th><th class="n"><?= biFA('Différence de salaire', 'فرق الراتب') ?></th><th class="n"><?= e($etL[2]) ?></th><?php if ($hasSch): ?><th class="n"><?= e($etL[3]) ?></th><th class="n"><?= biFA('Total', 'المجموع') ?></th><?php endif; ?></tr></thead>
                <tbody>
                <?php $g = [0, 0, 0, 0]; foreach ($bp as $sid => $xs): $t = [0, 0, 0, 0]; $i = 0; ?>
                    <tr><td colspan="<?= $hasSch ? 8 : 6 ?>" style="background:#eef2ff;font-weight:700"><?= e($xs[0]['school']) ?></td></tr>
                    <?php foreach ($xs as $x): $i++; $t[0] += $x['gross']; $t[1] += $x['emp']; $t[2] += $x['sch']; $t[3] += $x['total']; ?>
                    <tr><td class="n"><?= $i ?></td><td><?= e($rtAr ? $x['name'] : $x['name_fr']) ?></td><td dir="ltr"><?= $x['num'] !== '' ? e($x['num']) : '<span class="rt-no">—</span>' ?></td><td dir="ltr"><?= e(implode(' · ', array_map($my, $x['months']))) ?></td><td class="n"><?= formatLBP($x['gross']) ?></td><td class="n"><?= formatLBP($x['emp']) ?></td><?php if ($hasSch): ?><td class="n"><?= formatLBP($x['sch']) ?></td><td class="n d"><?= formatLBP($x['total']) ?></td><?php endif; ?></tr>
                    <?php endforeach; foreach ($t as $k => $v) $g[$k] += $v; ?>
                    <tr style="font-weight:700;background:#f8fafc"><td colspan="4"><?= $T('Total — ', 'مجموع — ') ?><?= e($xs[0]['school']) ?> (<?= count($xs) ?>)</td><td class="n"><?= formatLBP($t[0]) ?></td><td class="n"><?= formatLBP($t[1]) ?></td><?php if ($hasSch): ?><td class="n"><?= formatLBP($t[2]) ?></td><td class="n"><?= formatLBP($t[3]) ?></td><?php endif; ?></tr>
                <?php endforeach; ?>
                </tbody>
                <tfoot><tr><td colspan="4"><?= $T('Total général', 'المجموع العام') ?> (<?= count($pe) ?>)</td><td class="n"><?= formatLBP($g[0]) ?></td><td class="n"><?= formatLBP($g[1]) ?></td><?php if ($hasSch): ?><td class="n"><?= formatLBP($g[2]) ?></td><td class="n"><?= formatLBP($g[3]) ?></td><?php endif; ?></tr></tfoot>
            </table>
            <?php else: ?>
            <table class="rt-table">
                <thead><tr><th class="n">#</th><th><?= biFA('Nom', 'الاسم') ?></th><th><?= e($etL[1]) ?></th><th><?= biFA('Mois', 'الشهر') ?></th><th class="n"><?= biFA('Différence de salaire', 'فرق الراتب') ?></th><th class="n"><?= e($etL[2]) ?></th><?php if ($hasSch): ?><th class="n"><?= e($etL[3]) ?></th><th class="n"><?= biFA('Total', 'المجموع') ?></th><?php endif; ?></tr></thead>
                <tbody>
                <?php $g = [0, 0, 0, 0]; foreach ($bs as $sid => $xs): $t = [0, 0, 0, 0]; $i = 0; ?>
                    <tr><td colspan="<?= $hasSch ? 8 : 6 ?>" style="background:#eef2ff;font-weight:700"><?= e($xs[0]['school']) ?></td></tr>
                    <?php foreach ($xs as $x): $i++; $t[0] += $x['gross']; $t[1] += $x['emp']; $t[2] += $x['sch']; $t[3] += $x['total']; ?>
                    <tr><td class="n"><?= $i ?></td><td><?= e($rtAr ? $x['name'] : $x['name_fr']) ?></td><td dir="ltr"><?= $x['num'] !== '' ? e($x['num']) : '<span class="rt-no">—</span>' ?></td><td dir="ltr"><?= e($my($x['ym'])) ?></td><td class="n"><?= formatLBP($x['gross']) ?></td><td class="n"><?= formatLBP($x['emp']) ?></td><?php if ($hasSch): ?><td class="n"><?= formatLBP($x['sch']) ?></td><td class="n d"><?= formatLBP($x['total']) ?></td><?php endif; ?></tr>
                    <?php endforeach; foreach ($t as $k => $v) $g[$k] += $v; ?>
                    <tr style="font-weight:700;background:#f8fafc"><td colspan="4"><?= $T('Total — ', 'مجموع — ') ?><?= e($xs[0]['school']) ?></td><td class="n"><?= formatLBP($t[0]) ?></td><td class="n"><?= formatLBP($t[1]) ?></td><?php if ($hasSch): ?><td class="n"><?= formatLBP($t[2]) ?></td><td class="n"><?= formatLBP($t[3]) ?></td><?php endif; ?></tr>
                <?php endforeach; ?>
                </tbody>
                <tfoot><tr><td colspan="4"><?= $T('Total général', 'المجموع العام') ?> (<?= count($et) ?>)</td><td class="n"><?= formatLBP($g[0]) ?></td><td class="n"><?= formatLBP($g[1]) ?></td><?php if ($hasSch): ?><td class="n"><?= formatLBP($g[2]) ?></td><td class="n"><?= formatLBP($g[3]) ?></td><?php endif; ?></tr></tfoot>
            </table>
            <?php endif; ?>
        <?php elseif ($rtEmp && $rows): $r0 = $rows[0]; /* ===== بطاقة موظف ===== */ ?>
            <h4 style="margin:0 0 8px"><?= $T('Fiche rétroactif — ', 'بطاقة مفعول رجعي — ') ?><?= e($rtAr ? $r0['name'] : $r0['name_fr']) ?> <small class="text-muted">(<?= e($typeLbl[$r0['type']] ?? $r0['type']) ?> — <?= e($r0['school']) ?>)</small></h4>
            <table class="rt-table">
                <thead><tr><th><?= biFA('Mois', 'الشهر') ?></th><th><?= biFA('Pour', 'عن') ?></th><th class="n"><?= biFA('Était', 'كان') ?></th><th class="n"><?= biFA('Devient', 'صار') ?></th><?php if ($isSc): ?><th class="n"><?= biFA('Différence brute', 'فرق الراتب') ?></th><th class="n"><?= biFA('CNSS', 'الضمان') ?></th><th class="n"><?= biFA('Caisse', 'الصندوق') ?></th><th class="n"><?= biFA('Impôt', 'الضريبة') ?></th><?php endif; ?><th class="n"><?= $isSc ? $T('Net à payer', 'الصافي اللي بيندفع') : $T('Différence à payer', 'الفرق اللي بدّو يندفع') ?></th><th><?= biFA('Payé ?', 'مدفوع؟') ?></th></tr></thead>
                <tbody>
                <?php $tw = $tb = $td = $tp = 0; foreach ($rows as $r): $tw += $r['was']; $tb += $r['became']; $td += $r['diff']; if ($r['paid']) $tp += $r['diff']; ?>
                    <tr><td dir="ltr"><?= e($my($r['ym'])) ?></td><td><?= e($kindLbl[$r['kind']] ?? $r['kind']) ?></td><td class="n"><?= formatLBP($r['was']) ?></td><td class="n"><?= formatLBP($r['became']) ?></td>
                        <?php if ($isSc): ?><td class="n"><?= formatLBP($r['d']['gross']) ?></td><td class="n"><?= formatLBP($r['d']['cnss']) ?></td><td class="n"><?= formatLBP($r['d']['eoc']) ?></td><td class="n"><?= formatLBP($r['d']['tax']) ?></td><?php endif; ?>
                        <td class="n d<?= $r['diff'] < 0 ? ' neg' : '' ?>"><?= formatLBP($r['diff']) ?></td>
                        <td><?php if ($r['paid']): ?><span class="rt-ok">✓ <?= $T('payé le ', 'مدفوع ') ?><span dir="ltr"><?= e(substr((string)$r['paid_at'], 0, 10)) ?></span></span><?php else: ?><span class="rt-no"><?= biFA('à payer', 'بعد ما اندفع') ?></span><?php endif; ?>
                            <?php if ($rtCan): ?><form method="POST" class="no-quicksave no-print" style="display:inline;margin:0 6px"><?= csrfField() ?><input type="hidden" name="action" value="retro_pay"><input type="hidden" name="law" value="<?= e($rtLaw) ?>"><input type="hidden" name="emp" value="<?= $rtEmp ?>"><input type="hidden" name="ym" value="<?= e($r['ym']) ?>"><input type="hidden" name="kind" value="<?= e($r['kind']) ?>"><input type="hidden" name="paid" value="<?= $r['paid'] ? '0' : '1' ?>">
                                <button type="submit" class="btn btn-sm <?= $r['paid'] ? 'btn-secondary' : 'btn-success' ?>"><?= $r['paid'] ? $T('Annuler', 'تراجع') : $T('Marquer payé', 'علّمو مدفوع') ?></button></form><?php endif; ?></td></tr>
                <?php endforeach; ?>
                </tbody>
                <tfoot><tr><td colspan="2"><?= $T('Total', 'المجموع') ?></td><td class="n"><?= formatLBP($tw) ?></td><td class="n"><?= formatLBP($tb) ?></td><?php if ($isSc): foreach (['gross', 'cnss', 'eoc', 'tax'] as $k): ?><td class="n"><?= formatLBP($sumD($rows, $k)) ?></td><?php endforeach; endif; ?><td class="n"><?= formatLBP($td) ?></td><td><?= $T('Payé : ', 'المدفوع: ') ?><span dir="ltr"><?= formatLBP($tp) ?></span> · <?= $T('Reste : ', 'الباقي: ') ?><span dir="ltr"><?= formatLBP($td - $tp) ?></span></td></tr></tfoot>
            </table>
            <?php if ($isSc && $r0['type'] === 'enseignant_titulaire' && !empty($r0['left'])): /* 🧾 14/12/2026 «اذا ملاك صندوق التعويضات اذا متعاقد المدرسة» */ ?>
            <div class="rt-info" id="rtLeftCadre"><b><?= $T('Titulaire parti le ', 'ملاك ترك بتاريخ ') ?><span dir="ltr"><?= e(date('d/m/Y', strtotime($r0['left']))) ?></span></b> — <?= $T('la différence de son indemnité de fin de service est à la charge de la Caisse des indemnités (déclarée par l’état complémentaire de la Caisse). L’école ne lui paie que la différence de salaire ci-dessus.', 'فرق تعويض نهاية خدمته على صندوق التعويضات (بينبلَّغ بالبيان التكميلي للصندوق). المدرسة بتدفعلو فرق الراتب اللي فوق بس.') ?></div>
            <?php endif; ?>
            <?php if (array_filter($rows, fn($x) => $x['kind'] === 'salary_m13')): ?>
            <div class="rt-info" id="rtM13"><b><?= biFA('Différence d’indemnité de fin de service (13e mois)', 'فرق تعويض نهاية الخدمة (الشهر 13)') ?></b> — <?= $T('le 13e mois de cette année a été payé sur l’ancien salaire ; cette ligne est sa différence, sans retenues, à la charge de l’école.', 'الشهر 13 تبع هالسنة اندفع على الراتب القديم؛ هالسطر هو فرقو، بلا محسومات، وعلى المدرسة.') ?></div>
            <?php endif; ?>
            <div class="rt-acts no-print"><a class="btn btn-primary btn-sm" href="<?= e($rtSelf . '?law=' . urlencode($rtLaw)) ?>"><i class="fas fa-users"></i> <?= biFA('Tous les employés', 'كل الموظفين') ?></a></div>
        <?php elseif (!$rows): ?>
            <p style="font-weight:700"><?= $T('Aucune différence pour les écoles affichées.', 'ما في فرق للمدارس المعروضة.') ?></p>
        <?php else: /* ===== لائحة الموظفين ===== */
            $by = []; foreach ($rows as $r) { $b = &$by[$r['emp_id']]; if (!$b) $b = ['r' => $r, 'months' => [], 'diff' => 0, 'paid' => 0, 'gross' => 0, 'ret' => 0]; $b['months'][$r['ym']] = 1; $b['gross'] += (int)($r['d']['gross'] ?? 0); $b['ret'] += (int)($r['d']['cnss'] ?? 0) + (int)($r['d']['eoc'] ?? 0) + (int)($r['d']['tax'] ?? 0); $b['diff'] += $r['diff']; if ($r['paid']) $b['paid'] += $r['diff']; unset($b); }
            $gd = array_sum(array_column($by, 'diff')); $gp = array_sum(array_column($by, 'paid')); ?>
            <?php if ($rtCan): ?><div class="rt-acts no-print">
                <form method="POST" class="no-quicksave" onsubmit="return confirm('<?= $T('Marquer ce mois payé pour tous les employés affichés ?', 'تعلّم هالشهر مدفوع لكل الموظفين المعروضين؟') ?>')"><?= csrfField() ?><input type="hidden" name="action" value="retro_pay"><input type="hidden" name="law" value="<?= e($rtLaw) ?>"><input type="hidden" name="paid" value="1">
                    <select name="ym"><?php foreach ($cur['months'] as $m): ?><option value="<?= e($m) ?>"><?= e($my($m)) ?></option><?php endforeach; ?><option value=""><?= $T('Tous les mois', 'كل الأشهر') ?></option></select>
                    <button type="submit" class="btn btn-success btn-sm"><i class="fas fa-check"></i> <?= biFA('Payé pour tous', 'دفعناه للكل') ?></button></form>
            </div><?php endif; ?>
            <?php if ($gd < 0): /* نسبة زادت على الموظف ⇒ الصافي بالناقص */ ?><div id="rtNeg" style="margin:0 0 10px;padding:10px 14px;border-radius:12px;background:#fef2f2;border:1px solid #fca5a5;font-weight:700;color:#991b1b"><?= $T('Montant négatif = dû par l’employé (retenue supplémentaire sur lui), et non payé à lui.', 'الرقم بالناقص = على الموظف (حسم زيادة عليه)، مش دفعة إلو.') ?></div><?php endif; ?>
            <table class="rt-table">
                <thead><tr><th><?= biFA('Nom', 'الاسم') ?></th><th><?= biFA('École', 'المدرسة') ?></th><th><?= biFA('Catégorie', 'الفئة') ?></th><th class="n"><?= biFA('Mois', 'عدد الأشهر') ?></th><?php if ($isSc): ?><th class="n"><?= biFA('Différence brute', 'فرق الراتب') ?></th><th class="n"><?= biFA('Retenues', 'المحسومات') ?></th><?php endif; ?><th class="n"><?= $isSc ? $T('Net à payer', 'الصافي اللي بيندفع') : $T('Différence', 'الفرق') ?></th><th class="n"><?= biFA('Payé', 'المدفوع') ?></th><th class="n"><?= biFA('Reste', 'الباقي') ?></th><th class="no-print"></th></tr></thead>
                <tbody>
                <?php foreach ($by as $eid => $b): $r = $b['r']; ?>
                    <tr><td><?= e($rtAr ? $r['name'] : $r['name_fr']) ?></td><td><?= e($r['school']) ?></td><td><?= e($typeLbl[$r['type']] ?? $r['type']) ?></td><td class="n"><?= count($b['months']) ?></td><?php if ($isSc): ?><td class="n"><?= formatLBP($b['gross']) ?></td><td class="n"><?= formatLBP($b['ret']) ?></td><?php endif; ?>
                        <td class="n d<?= $b['diff'] < 0 ? ' neg' : '' ?>"><?= formatLBP($b['diff']) ?></td><td class="n"><?= formatLBP($b['paid']) ?></td><td class="n"><?= formatLBP($b['diff'] - $b['paid']) ?></td>
                        <td class="no-print"><a class="btn btn-primary btn-sm" href="<?= e($rtSelf . '?law=' . urlencode($rtLaw) . '&emp=' . (int)$eid) ?>"><i class="fas fa-id-card"></i> <?= biFA('Fiche', 'البطاقة') ?></a></td></tr>
                <?php endforeach; ?>
                </tbody>
                <tfoot><tr><td colspan="3"><?= $T('Total', 'المجموع') ?> (<?= count($by) ?>)</td><td></td><?php if ($isSc): ?><td class="n"><?= formatLBP(array_sum(array_column($by, 'gross'))) ?></td><td class="n"><?= formatLBP(array_sum(array_column($by, 'ret'))) ?></td><?php endif; ?><td class="n"><?= formatLBP($gd) ?></td><td class="n"><?= formatLBP($gp) ?></td><td class="n"><?= formatLBP($gd - $gp) ?></td><td class="no-print"></td></tr></tfoot>
            </table>
            <?php if ($isSc): $bm = []; foreach ($rows as $r) { if ($r['kind'] === 'salary_m13') continue; $bm[$r['ym']][] = $r; } ksort($bm);   /* 🎁 فرق الشهر 13 بلا محسومات ⇒ لا يدخل جدول «للدولة» */ ?>
            <div class="rt-acts no-print" id="rtEtatBtns"><b><?= biFA('États nominatifs complémentaires :', 'الكشوفات الاسمية التكميلية:') ?></b>
                <?php foreach (['cnss' => $T('CNSS', 'الضمان'), 'eoc' => $T('Caisse des indemnités', 'صندوق التعويضات'), 'tax' => $T('Impôt sur le revenu', 'ضريبة الدخل')] as $k => $l): ?><a class="btn btn-primary btn-sm" href="<?= e($rtSelf . '?law=' . urlencode($rtLaw) . '&etat=' . $k) ?>"><i class="fas fa-file-lines"></i> <?= e($l) ?></a><?php endforeach; ?>
                <a class="btn btn-success btn-sm" id="rtListeBtn" href="<?= e($rtSelf . '?law=' . urlencode($rtLaw) . '&etat=eoc&par=emp') ?>"><i class="fas fa-list-ol"></i> <?= biFA('Liste Caisse — une ligne par enseignant', 'لائحة الصندوق — سطر لكل أستاذ') ?></a></div>
            <h4 style="margin:18px 0 8px" id="rtEtat"><?= biFA('À déclarer et payer à l’État sur la différence (déclaration complémentaire) — mois par mois', 'اللي بينصرَّح وبيندفع للدولة عن الفرق (تصريح تكميلي) — شهر بشهر') ?></h4>
            <table class="rt-table">
                <thead><tr><th><?= biFA('Mois', 'الشهر') ?></th><th class="n"><?= biFA('Différence brute', 'فرق الرواتب') ?></th><th class="n"><?= biFA('CNSS — employé', 'الضمان — عن الموظف') ?></th><th class="n"><?= biFA('CNSS — école', 'الضمان — على المدرسة') ?></th><th class="n"><?= biFA('Caisse — enseignant', 'الصندوق — عن الأستاذ') ?></th><th class="n"><?= biFA('Caisse — école', 'الصندوق — على المدرسة') ?></th><th class="n"><?= biFA('Impôt sur le revenu', 'ضريبة الدخل') ?></th></tr></thead>
                <tbody>
                <?php $tt = array_fill(0, 6, 0); foreach ($bm as $ym => $rs): $v = [$sumD($rs, 'gross'), $sumD($rs, 'cnss'), $sumD($rs, 's_cnss') + $sumD($rs, 's_fam') + $sumD($rs, 's_eos'), $sumD($rs, 'eoc'), $sumD($rs, 's_eoc'), $sumD($rs, 'tax')]; foreach ($v as $i => $x) $tt[$i] += $x; ?>
                    <tr><td dir="ltr"><?= e($my($ym)) ?></td><?php foreach ($v as $x): ?><td class="n"><?= formatLBP($x) ?></td><?php endforeach; ?></tr>
                <?php endforeach; ?>
                </tbody>
                <tfoot><tr><td><?= $T('Total', 'المجموع') ?></td><?php foreach ($tt as $x): ?><td class="n"><?= formatLBP($x) ?></td><?php endforeach; ?></tr></tfoot>
            </table>
            <?php endif; ?>
        <?php endif; ?>
    <?php endif; ?>
    </div>
</div>
<script>
/* 🗓️ «أشهر مع بعض بورقة وحدة»: الرابط = رابط الورقة + &rm=الأشهر المشيَّكة (+ month/year لورقة الضمان)؛ بلا تشييك ⇒ تنبيه ولا يفتح شيئاً */
document.querySelectorAll('.rt-combo').forEach(function (box) {
    var go = box.querySelector('.rt-combo-go');
    go.addEventListener('click', function (ev) {
        var ms = Array.prototype.map.call(box.querySelectorAll('.rt-cm:checked'), function (c) { return c.value; });
        if (!ms.length) { ev.preventDefault(); alert(<?= json_encode($T('Cochez au moins un mois.', 'شيّك شهر واحد عالأقلّ.'), JSON_UNESCAPED_UNICODE) ?>); return; }
        var u = box.getAttribute('data-base') + '&rm=' + ms.join(',');
        if (u.indexOf('form=cnss_contrib_monthly') > -1) u += '&month=' + parseInt(ms[0].slice(5), 10) + '&year=' + ms[0].slice(0, 4);
        go.setAttribute('href', u + box.getAttribute('data-fmt'));
    });
});
</script>
<?php include __DIR__ . '/../includes/footer.php'; ?>

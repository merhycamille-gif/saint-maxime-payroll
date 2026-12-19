<?php
/**
 * 🏛️ (2026-12-19) إحصاءات الأمانة العامة للمدارس الكاثوليكية (SGEC-L) — قسم «CORPS ENSEIGNANT ET ADMINISTRATIF».
 * المدير: «اكيد». الخانات بالحرف من ورقتهم «Liste des informations»؛ موظّفو السنة المعروضة والمدرسة المختارة (قاعدة كل التقارير).
 * للعرض فقط. ما لم يُحدَّد يظهر بسطر «À préciser» مع كبسة لصفحة التعبئة. PDF / Excel / Word = شريط التصدير العامّ.
 */
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/sgec_staff.php';
requireLogin();

$currentPage = 'sgec_stats';
$pageTitle = 'Statistiques du Secrétariat général (SGEC-L) / إحصاءات الأمانة العامة';
$db = getDB();
$D = sgecStaffData($db); $sy = $D['sy'];
$AP = SGEC_ST_AP;

$ens = []; $adm = []; $emp = []; $flou = [];
foreach ($D['actifs'] as $r) { $c = sgecStaffCorps($r); if ($c === 'ens') $ens[] = $r; elseif ($c === 'adm') $adm[] = $r; elseif ($c === 'emp') $emp[] = $r; else $flou[] = $r; }
$pEns = []; $pAdm = []; $pEmp = []; $pFlou = [];
foreach ($D['partis'] as $r) { $c = sgecStaffCorps($r); if ($c === 'ens') $pEns[] = $r; elseif ($c === 'adm') $pAdm[] = $r; elseif ($c === 'emp') $pEmp[] = $r; else $pFlou[] = $r; }

/** يعدّ لائحة حسب دالّة: خانات ثابتة + سطر «À préciser» لما لا خانة له. الدالّة قد ترجّع عدّة خانات (الوظائف). */
$compter = function (array $liste, array $cases, callable $val) use ($AP): array {
    $g = array_fill_keys($cases, 0); $vide = 0;
    foreach ($liste as $r) { $v = $val($r); $ok = false; foreach ((array)$v as $x) if (isset($g[$x])) { $g[$x]++; $ok = true; } if (!$ok) $vide++; }
    $o = []; foreach ($g as $k => $n) $o[] = [$k, $n]; if ($vide) $o[] = [$AP, $vide];
    return $o;
};
$genre = fn($r) => ['m' => 'Hommes', 'f' => 'Femmes'][strtolower(trim((string)$r['gender']))] ?? '';
$enf = function ($r) { $n = (int)$r['_enfants']; return $n === 0 ? 'Sans enfants' : ($n === 1 ? '1 enfant' : ($n <= 3 ? '2 - 3 enfants' : ($n <= 5 ? '4 - 5 enfants' : '6+ enfants'))); };
$etat = fn($r) => trim((string)$r['sg_etat']) !== '' ? $r['sg_etat'] : sgecStaffEtatSugg($r);
$dip = fn($r) => trim((string)$r['sg_diplome']) !== '' ? $r['sg_diplome'] : sgecStaffDiplomeSugg($r['diploma'] ?? '');

$S = [];   // [عنوان فرنسي، عنوان عربي، أسطر، عدد]
$nE = count($ens);
$S[] = ['Nombre total du corps enseignant', 'مجموع الجسم التعليمي (مدير، مسؤولو حلقات، منسّقون، نظّار، أساتذة — رهبان وعلمانيون)', [['Nombre total du corps enseignant', $nE]], $nE];
$S[] = ['Genre', 'الجنس', $compter($ens, ['Hommes', 'Femmes'], $genre), $nE];
$S[] = ['Religieux / Laics', 'رهبان / علمانيون', $compter($ens, SGEC_ST['religieux'], fn($r) => (string)$r['sg_religieux']), $nE];
$S[] = ['Rites', 'المذاهب', $compter($ens, SGEC_ST['rite'], fn($r) => (string)$r['sg_rite']), $nE];
$S[] = ['Contrat', 'نوع العقد', $compter($ens, ['Cadrés', 'Contracuels', 'Bénévoles'], 'sgecStaffContrat'), $nE];
$S[] = ["Nombre d'enfants", 'عدد الأولاد', $compter($ens, ['Sans enfants', '1 enfant', '2 - 3 enfants', '4 - 5 enfants', '6+ enfants'], $enf), $nE];
$S[] = ['Etat Civil', 'الوضع العائلي', $compter($ens, SGEC_ST['etat'], $etat), $nE];
$S[] = ['Education', 'الشهادة', $compter($ens, SGEC_ST['diplome'], $dip), $nE];
$S[] = ['Fonction(s)', 'الوظيفة (الشخص قد يُذكر أكثر من مرّة)', $compter($ens, SGEC_ST['fonction'], 'sgecStaffFonctions'), $nE];
$nP = count($pEns);
$S[] = ['Nombre Corps Enseignant - Quitté', 'الجسم التعليمي — التاركون خلال السنة', [['Nombre Corps Enseignant - Quitté', $nP]], $nP];
$S[] = ['Quitté — Contrat', 'التاركون — نوع العقد', $compter($pEns, ['Cadrés', 'Contracuels', 'Bénévoles'], 'sgecStaffContrat'), $nP];
$S[] = ['Quitté — Cause', 'التاركون — السبب', $compter($pEns, SGEC_ST['cause_ens'], fn($r) => (string)$r['sg_cause']), $nP];
$rowsA = [['Nbre Corps administratif (Sec., Récep., Compt., AS, Psy., Inf., Info., Doc.,…)', count($adm)], ["Nbre d'Employés/ées (Employés d'entretien, Chauffeurs, Jardiniers, …)", count($emp)]];
if ($flou) $rowsA[] = [$AP . ' (employés sans fonction au dossier)', count($flou)];
$S[] = ['Corps administratif et employés', 'الجسم الإداري والمستخدَمون', $rowsA, count($adm) + count($emp) + count($flou)];
$rowsQ = [['Corps administratif', count($pAdm)], ['Employés/ées', count($pEmp)]]; if ($pFlou) $rowsQ[] = [$AP . ' (employés sans fonction au dossier)', count($pFlou)];
$nQ = count($pAdm) + count($pEmp) + count($pFlou);
$S[] = ['Corps Administratif _ Quittés', 'الجسم الإداري — التاركون خلال السنة', $rowsQ, $nQ];
$S[] = ['Cause - Corps Administratif_Quittés', 'الجسم الإداري — سبب الترك', $compter(array_merge($pAdm, $pEmp, $pFlou), SGEC_ST['cause_adm'], fn($r) => (string)$r['sg_cause']), $nQ];

$manque = 0; foreach ($S as $x) foreach ($x[2] as $l) if (strpos((string)$l[0], $AP) === 0) $manque += (int)$l[1];
$ecoles = (function () { $ids = activeSchoolIds(); if (empty($ids)) return 'Toutes les écoles / كل المدارس'; return implode(' + ', array_map('schoolNameById', $ids)); })();
$arL = fn(string $k): string => SGEC_ST_AR[$k] ?? '';

include __DIR__ . '/../includes/header.php';
?>
<div class="card" style="margin-bottom:14px">
  <div class="card-header"><h3><i class="fas fa-landmark"></i> <span dir="ltr">Statistiques du Secrétariat général (SGEC-L) — Corps enseignant et administratif</span>
    <div style="font-size:0.85em;font-weight:600;opacity:0.9">إحصاءات الأمانة العامة للمدارس الكاثوليكية — الجسم التعليمي والإداري</div></h3></div>
  <div class="card-body">
    <strong><?= e($ecoles) ?></strong> — <span dir="ltr"><?= e($sy) ?></span>
    <?php if ($manque): ?>
      <div class="alert alert-warning no-print" style="margin:10px 0 0"><i class="fas fa-triangle-exclamation"></i>
        <span dir="ltr">Des informations manquent (lignes « À préciser »).</span> / في معلومات ناقصة (أسطر «À préciser»).
        <a class="btn btn-sm btn-primary" href="<?= BASE_URL ?>pages/sgec_infos.php"><i class="fas fa-pen-to-square"></i> Compléter / عبّئ الناقص</a></div>
    <?php endif; ?>
  </div>
</div>
<?php foreach ($S as $x): ?>
<div class="card" style="margin-bottom:14px">
  <div class="card-header"><h3><span dir="ltr"><?= e($x[0]) ?></span><div style="font-size:0.85em;font-weight:600;opacity:0.9"><?= e($x[1]) ?></div></h3></div>
  <div class="card-body"><div class="table-wrapper"><table class="table">
    <thead><tr><th><span dir="ltr">Rubrique</span> / الخانة</th><th style="text-align:center;width:160px"><span dir="ltr">Nombre</span> / العدد</th></tr></thead>
    <tbody><?php foreach ($x[2] as $l): $ap = strpos((string)$l[0], $AP) === 0; ?>
      <tr<?= $ap ? ' style="background:#fef9c3;font-weight:700"' : '' ?>><td><span dir="ltr"><?= e($l[0]) ?></span><?= $arL((string)$l[0]) !== '' ? ' / ' . e($arL((string)$l[0])) : '' ?></td><td style="text-align:center"><strong><?= (int)$l[1] ?></strong></td></tr>
    <?php endforeach; ?></tbody>
  </table></div></div>
</div>
<?php endforeach; ?>
<?php include __DIR__ . '/../includes/footer.php'; ?>

<?php
/**
 * 🏛️ (2026-12-19) معلومات الأمانة العامة (SGEC-L) — ما تطلبه ورقة الأمانة عن الأساتذة والموظّفين وليس بملفّاتهم:
 * راهب/علماني، المذهب (كاثوليكي / مسيحي غير كاثوليكي / غير مسيحي)، متطوّع، الوظيفة عند الأمانة، الشهادة بخاناتهم، الوضع العائلي، وسبب الترك للتاركين.
 * يُكتب هنا مرّة واحدة (جدول sgec_staff) وصفحة «إحصاءات الأمانة العامة» تعدّه. الصفحة تفتح عرضاً؛ الكتابة بكبسة «تعديل» ثمّ «حفظ» / «إلغاء» / «مسح».
 * لا تمسّ ملفّ الموظّف ولا أيّ راتب.
 */
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/sgec_staff.php';
requireLogin();
requireCsrf();

$currentPage = 'sgec_infos';
$pageTitle = 'Infos Secrétariat général (SGEC-L) / معلومات الأمانة العامة';
$db = getDB();
sgecStaffEnsure($db);
$self = BASE_URL . 'pages/sgec_infos.php';
$K = ['religieux' => 'religieux', 'rite' => 'rite', 'diplome' => 'diplome', 'etat' => 'etat'];   // خانة ⇒ لائحتها

if ($_SERVER['REQUEST_METHOD'] === 'POST' && canEdit()) {
    $d = json_decode((string)($_POST['donnees'] ?? ''), true); $n = 0;
    if (is_array($d)) {
        $scope = []; foreach ($db->query("SELECT e.id FROM employees e WHERE e.is_deleted = 0" . schoolScopeSql('e.school_id')) as $x) $scope[(int)$x['id']] = 1;   // فقط موظّفو المدارس المختارة
        $causes = array_values(array_unique(array_merge(SGEC_ST['cause_ens'], SGEC_ST['cause_adm'])));
        $db->beginTransaction();
        try {
            $get = $db->prepare("SELECT * FROM sgec_staff WHERE employee_id = ?");
            foreach ($d as $id => $v) { $id = (int)$id; if (!isset($scope[$id]) || !is_array($v)) continue;
                $get->execute([$id]); $cur = $get->fetch(PDO::FETCH_ASSOC) ?: ['religieux' => null, 'rite' => null, 'benevole' => null, 'fonctions' => null, 'diplome' => null, 'etat' => null, 'cause' => null];
                $new = array_intersect_key($cur, ['religieux' => 1, 'rite' => 1, 'benevole' => 1, 'fonctions' => 1, 'diplome' => 1, 'etat' => 1, 'cause' => 1]);
                foreach ($K as $k => $liste) if (array_key_exists($k, $v)) { $x = trim((string)$v[$k]); if ($x === '' || in_array($x, SGEC_ST[$liste], true)) $new[$k] = $x === '' ? null : $x; }
                if (array_key_exists('cause', $v)) { $x = trim((string)$v['cause']); if ($x === '' || in_array($x, $causes, true)) $new['cause'] = $x === '' ? null : $x; }
                if (array_key_exists('benevole', $v)) $new['benevole'] = ((string)$v['benevole'] === '1') ? 1 : null;
                if (array_key_exists('fonctions', $v)) { $f = array_values(array_intersect(SGEC_ST['fonction'], array_map('trim', explode('|', (string)$v['fonctions'])))); $new['fonctions'] = $f ? implode('|', $f) : null; }
                $vide = true; foreach ($new as $x) if ($x !== null) $vide = false;
                if ($vide) { $db->prepare("DELETE FROM sgec_staff WHERE employee_id = ?")->execute([$id]); }
                else { $db->prepare("INSERT INTO sgec_staff (employee_id, religieux, rite, benevole, fonctions, diplome, etat, cause, updated_at) VALUES (?,?,?,?,?,?,?,?,NOW())
                                     ON DUPLICATE KEY UPDATE religieux = VALUES(religieux), rite = VALUES(rite), benevole = VALUES(benevole), fonctions = VALUES(fonctions), diplome = VALUES(diplome), etat = VALUES(etat), cause = VALUES(cause), updated_at = NOW()")
                          ->execute([$id, $new['religieux'], $new['rite'], $new['benevole'], $new['fonctions'], $new['diplome'], $new['etat'], $new['cause']]); }
                $n++; }
            $db->commit();
            $_SESSION['flash_success'] = "Enregistré : $n personne(s) / تمّ الحفظ: $n شخص";
        } catch (Throwable $t) { if ($db->inTransaction()) $db->rollBack(); $_SESSION['flash_error'] = 'Erreur / خطأ : ' . $t->getMessage(); }
    }
    header('Location: ' . $self); exit;
}

$edit = isset($_GET['edit']) && canEdit();
$D = sgecStaffData($db); $sy = $D['sy'];
$rows = array_merge($D['actifs'], $D['partis']);
$manque = ['religieux' => 0, 'rite' => 0, 'diplome' => 0, 'etat' => 0, 'cause' => 0];
foreach ($rows as $r) { if (!$r['sg_religieux']) $manque['religieux']++; if (!$r['sg_rite']) $manque['rite']++;
    if (!$r['sg_diplome'] && sgecStaffDiplomeSugg($r['diploma'] ?? '') === '' && sgecStaffCorps($r) === 'ens') $manque['diplome']++;
    if (!$r['sg_etat'] && sgecStaffEtatSugg($r) === '') $manque['etat']++; if ($r['_left'] && !$r['sg_cause']) $manque['cause']++; }
$sel = function (string $k, array $liste, ?string $val, ?string $orig, int $id) { $o = '<select class="sg-sel" data-id="' . $id . '" data-k="' . $k . '" data-o="' . e((string)$orig) . '"><option value="">—</option>';
    foreach ($liste as $x) $o .= '<option value="' . e($x) . '"' . ($x === $val ? ' selected' : '') . '>' . e($x) . ' / ' . e(SGEC_ST_AR[$x] ?? '') . '</option>'; return $o . '</select>'; };
$vue = function (?string $v, string $sugg = '') { $x = $v ?: $sugg; return $x !== '' ? '<span dir="ltr">' . e($x) . '</span><br><small>' . e(SGEC_ST_AR[$x] ?? '') . '</small>' : '<span style="color:#94a3b8">—</span>'; };
$ecoles = (function () { $ids = activeSchoolIds(); if (empty($ids)) return 'Toutes les écoles / كل المدارس'; return implode(' + ', array_map('schoolNameById', $ids)); })();

include __DIR__ . '/../includes/header.php';
?>
<style>
.sg-sel{padding:6px 8px;border:1px solid #cbd5e1;border-radius:7px;font-size:13px;max-width:230px;width:100%}
.sg-fx label{display:block;white-space:nowrap;font-size:13px;margin:0}
.sg-bar{position:sticky;top:0;z-index:20;background:#fff;padding:8px 0;display:flex;flex-wrap:wrap;gap:8px;align-items:center}
</style>
<div class="card" style="margin-bottom:14px">
  <div class="card-header"><h3><i class="fas fa-landmark"></i> <span dir="ltr">Informations du Secrétariat général (SGEC-L) — Personnel</span>
    <div style="font-size:0.85em;font-weight:600;opacity:0.9">معلومات الأمانة العامة للمدارس الكاثوليكية — الأساتذة والموظّفون</div></h3></div>
  <div class="card-body">
    <strong><?= e($ecoles) ?></strong> — <span dir="ltr"><?= e($sy) ?></span> — <?= count($D['actifs']) ?> <span dir="ltr">en poste</span> / على رأس عملهم · <?= count($D['partis']) ?> <span dir="ltr">partis dans l'année</span> / تركوا خلال السنة
    <div class="alert alert-warning no-print" style="margin:10px 0 0"><i class="fas fa-triangle-exclamation"></i> <span dir="ltr">À compléter</span> / ناقص :
      <strong>Religieux-Laïc / راهب-علماني : <?= $manque['religieux'] ?></strong> · <strong>Rite / المذهب : <?= $manque['rite'] ?></strong> · <strong>Diplôme / الشهادة : <?= $manque['diplome'] ?></strong> ·
      <strong>État civil / الوضع العائلي : <?= $manque['etat'] ?></strong> · <strong>Cause du départ / سبب الترك : <?= $manque['cause'] ?></strong></div>
  </div>
</div>
<form method="post" action="<?= e($self) ?>" id="sgForm" onsubmit="return sgEnvoyer()"><?= csrfField() ?><input type="hidden" name="donnees" id="sgDonnees">
<div class="sg-bar no-print">
  <?php if (!$edit): ?>
    <?php if (canEdit()): ?><a class="btn btn-primary" href="<?= e($self) ?>?edit=1"><i class="fas fa-pen-to-square"></i> Modifier / تعديل</a><?php endif; ?>
    <a class="btn btn-info" href="<?= BASE_URL ?>pages/sgec_stats.php"><i class="fas fa-chart-column"></i> Statistiques / الإحصاءات</a>
  <?php else: ?>
    <button type="submit" class="btn btn-success"><i class="fas fa-check"></i> Enregistrer / حفظ</button>
    <a class="btn btn-secondary" href="<?= e($self) ?>"><i class="fas fa-xmark"></i> Annuler / إلغاء</a>
    <button type="button" class="btn btn-info" onclick="sgRemplir('religieux','Laics/Laiques')"><i class="fas fa-user"></i> Vides ⇒ Laïcs / الفاضي ⇒ علماني</button>
  <?php endif; ?>
  <input type="search" placeholder="Rechercher… / ابحث" oninput="sgFiltre(this.value)" autocomplete="off" style="padding:8px 11px;border:1px solid #cbd5e1;border-radius:7px;max-width:260px">
</div>
<div class="card land-report"><div class="card-body"><div class="table-wrapper"><table class="table" id="sgTable">
  <thead><tr><th>#</th><th>Nom / الاسم</th><th>Catégorie / الفئة</th><th>Religieux-Laïc / راهب-علماني</th><th>Rite / المذهب</th><th>Bénévole / متطوّع</th><th>Fonction(s) / الوظيفة</th><th>Diplôme / الشهادة</th><th>État civil / الوضع العائلي</th><th>Cause du départ / سبب الترك</th><?php if ($edit): ?><th class="no-print"></th><?php endif; ?></tr></thead>
  <tbody>
  <?php $i = 0; foreach ($rows as $r): $i++; $id = (int)$r['id']; $left = $r['_left']; $corps = sgecStaffCorps($r);
      $fo = sgecStaffFonctions($r); $fsaved = (string)$r['sg_fonctions']; $dsg = sgecStaffDiplomeSugg($r['diploma'] ?? ''); $esg = sgecStaffEtatSugg($r);
      $causes = $corps === 'ens' ? SGEC_ST['cause_ens'] : SGEC_ST['cause_adm']; ?>
    <tr data-q="<?= e(mb_strtolower(empFullNameAr($r) . ' ' . empFullNameFr($r) . ' ' . $r['employee_code'])) ?>"<?= $left ? ' style="background:#f1f5f9"' : '' ?>>
      <td><?= $i ?></td>
      <td><?= empNamePair($r) ?><?php if ($left): ?><br><small style="color:#b91c1c;font-weight:700"><span dir="ltr">Parti le <?= e(date('d/m/Y', strtotime($left))) ?></span> / ترك</small><?php endif; ?></td>
      <td><span dir="ltr"><?= e(employeeTypeLabel($r['employee_type'], 'fr')) ?></span><br><small><?= e(employeeTypeLabel($r['employee_type'], 'ar')) ?><?= $r['employee_type'] === 'employe' && $r['job_title'] ? ' — ' . e(jobTitleLabel($r['job_title'], 'ar')) : '' ?></small></td>
      <?php if ($edit): ?>
        <td><?= $sel('religieux', SGEC_ST['religieux'], $r['sg_religieux'], $r['sg_religieux'], $id) ?></td>
        <td><?= $sel('rite', SGEC_ST['rite'], $r['sg_rite'], $r['sg_rite'], $id) ?></td>
        <td style="text-align:center"><input type="checkbox" class="sg-chk" data-id="<?= $id ?>" data-k="benevole" data-o="<?= (int)$r['sg_benevole'] === 1 ? '1' : '' ?>" <?= (int)$r['sg_benevole'] === 1 ? 'checked' : '' ?> autocomplete="off"></td>
        <td class="sg-fx" data-id="<?= $id ?>" data-o="<?= e($fsaved) ?>"><?php foreach (SGEC_ST['fonction'] as $f): ?><label><input type="checkbox" value="<?= e($f) ?>" <?= in_array($f, $fo, true) ? 'checked' : '' ?> autocomplete="off"> <?= e($f) ?> / <?= e(SGEC_ST_AR[$f]) ?></label><?php endforeach; ?></td>
        <td><?= $sel('diplome', SGEC_ST['diplome'], $r['sg_diplome'] ?: $dsg, $r['sg_diplome'], $id) ?></td>
        <td><?= $sel('etat', SGEC_ST['etat'], $r['sg_etat'] ?: $esg, $r['sg_etat'], $id) ?></td>
        <td><?= $left ? $sel('cause', $causes, $r['sg_cause'], $r['sg_cause'], $id) : '' ?></td>
        <td class="no-print"><button type="button" class="btn btn-sm btn-danger" onclick="sgEffacer(this)" title="Effacer la ligne / مسح السطر"><i class="fas fa-trash"></i> Effacer / مسح</button></td>
      <?php else: ?>
        <td><?= $vue($r['sg_religieux']) ?></td><td><?= $vue($r['sg_rite']) ?></td>
        <td style="text-align:center"><?= (int)$r['sg_benevole'] === 1 ? '<strong>Oui / نعم</strong>' : '<span style="color:#94a3b8">—</span>' ?></td>
        <td><?php if ($fo): foreach ($fo as $f): ?><span dir="ltr"><?= e($f) ?></span> <small>/ <?= e(SGEC_ST_AR[$f]) ?></small><br><?php endforeach; else: ?><span style="color:#94a3b8">—</span><?php endif; ?></td>
        <td><?= $vue($r['sg_diplome'], $dsg) ?></td><td><?= $vue($r['sg_etat'], $esg) ?></td>
        <td><?= $left ? $vue($r['sg_cause']) : '' ?></td>
      <?php endif; ?>
    </tr>
  <?php endforeach; ?>
  <?php if (!$rows): ?><tr><td colspan="11" style="text-align:center;color:#64748b"><span dir="ltr">Aucun employé pour cette année</span> / لا موظّفين بهذه السنة</td></tr><?php endif; ?>
  </tbody>
</table></div></div></div>
</form>
<script>
function sgFiltre(q) { q = (q || '').toLowerCase().trim(); document.querySelectorAll('#sgTable tbody tr[data-q]').forEach(function (tr) { tr.style.display = (!q || tr.dataset.q.indexOf(q) >= 0) ? '' : 'none'; }); }
function sgRemplir(k, v) { document.querySelectorAll('#sgTable select[data-k="' + k + '"]').forEach(function (s) { if (!s.value) s.value = v; }); }
function sgFx(td) { return Array.prototype.slice.call(td.querySelectorAll('input:checked')).map(function (c) { return c.value; }).join('|'); }
function sgEffacer(b) { var tr = b.closest('tr'); tr.querySelectorAll('select').forEach(function (s) { s.value = ''; }); tr.querySelectorAll('input[type=checkbox]').forEach(function (c) { c.checked = false; }); tr.dataset.efface = '1'; }
/* يُرسَل فقط ما تغيّر (JSON واحد) */
function sgEnvoyer() { var d = {};
    document.querySelectorAll('#sgTable select.sg-sel').forEach(function (s) { if (s.value !== s.dataset.o) (d[s.dataset.id] = d[s.dataset.id] || {})[s.dataset.k] = s.value; });
    document.querySelectorAll('#sgTable input.sg-chk').forEach(function (c) { var v = c.checked ? '1' : ''; if (v !== c.dataset.o) (d[c.dataset.id] = d[c.dataset.id] || {})[c.dataset.k] = v; });
    document.querySelectorAll('#sgTable td.sg-fx').forEach(function (td) { var v = sgFx(td), tr = td.closest('tr'); if (td.dataset.touche === '1' || tr.dataset.efface === '1') { if (v !== td.dataset.o) (d[td.dataset.id] = d[td.dataset.id] || {}).fonctions = v; } });
    document.getElementById('sgDonnees').value = JSON.stringify(d); return true; }
document.querySelectorAll('#sgTable td.sg-fx input').forEach(function (c) { c.addEventListener('change', function () { c.closest('td').dataset.touche = '1'; }); });
/* Enter = الخانة التالية ولا يحفظ */
document.getElementById('sgForm').addEventListener('keydown', function (e) { if (e.key === 'Enter' && e.target.tagName !== 'BUTTON') { e.preventDefault(); var a = Array.prototype.slice.call(this.querySelectorAll('select, input')), i = a.indexOf(e.target); if (i >= 0 && a[i + 1]) a[i + 1].focus(); } });
</script>
<?php include __DIR__ . '/../includes/footer.php'; ?>

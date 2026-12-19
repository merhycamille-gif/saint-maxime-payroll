<?php
/**
 * 🏛️ (2026-12-19) الأمانة العامة للمدارس الكاثوليكية (SGEC-L) — قسم «CORPS ENSEIGNANT ET ADMINISTRATIF» من ورقتهم «Liste des informations».
 * المدير: «اكيد» (أن يطلع قسم الموظّفين من البرنامج كإحصاءات التلاميذ ببرنامج الأقساط).
 * المصدر الواحد لخانات الورقة وقواعد العدّ؛ تستعمله صفحة التعبئة (pages/sgec_infos.php) وصفحة الإحصاءات (pages/sgec_stats.php).
 * ما ليس بملفّ الموظّف (راهب/علماني، المذهب، متطوّع، الوظيفة عند الأمانة، سبب الترك…) يُكتب مرّة بجدول sgec_staff؛ ما لم يُحدَّد يظهر «À préciser» ولا يُخترَع.
 * قراءة فقط لملفّات الموظّفين والرواتب: لا يمسّ راتباً ولا ملفّاً.
 */
const SGEC_ST = [
    'religieux' => ['Religieux/ses', 'Laics/Laiques'],
    'rite'      => ['Chrétiens Catholiques', 'Chrétiens Non Catholiques', 'Non Chrétiens'],
    'etat'      => ['Célibataires', 'Marriés', 'Divorcés', 'Separés', 'Veuf/ve'],
    'diplome'   => ['Doctorat', 'Master / Ingénieur', 'CAPES', "Licence d'enseignement", 'Licence Universitaire', 'LT', 'TS', 'BT', 'BAC 2', 'BAC 1', 'Autre'],
    'fonction'  => ['Directeurs/ices', 'Responsables de cycle', 'Coordinateurs/trices', 'Surveillants/es', 'Enseignants/es'],
    'cause_ens' => ['Retraite (64 ans)', 'Femme Mariée', 'Licencement R. Economique', 'Licencement R. Non Economique', 'Licencement R. Disciplinaire', 'Fin de contrat', 'Demission (25 ans)', 'Demission R. Santé',
                    'Demission R. Economique', 'Demission R. Personelle', 'Voyage', 'Autre'],
    'cause_adm' => ['Retraite (64 ans)', 'Santé', 'Personelle', 'Article 50', 'Voyage', 'Démission R. Economique', 'Licencement R. Economique', 'Autre'],
];
const SGEC_ST_AR = [
    'Religieux/ses' => 'رهبان / راهبات', 'Laics/Laiques' => 'علمانيون',
    'Chrétiens Catholiques' => 'مسيحيون كاثوليك', 'Chrétiens Non Catholiques' => 'مسيحيون غير كاثوليك', 'Non Chrétiens' => 'غير مسيحيين',
    'Célibataires' => 'عازبون', 'Marriés' => 'متزوّجون', 'Divorcés' => 'مطلَّقون', 'Separés' => 'منفصلون', 'Veuf/ve' => 'أرامل',
    'Doctorat' => 'دكتوراه', 'Master / Ingénieur' => 'ماستر / مهندس', 'CAPES' => 'كابس', "Licence d'enseignement" => 'إجازة تعليمية', 'Licence Universitaire' => 'إجازة جامعية', 'LT' => 'LT', 'TS' => 'TS', 'BT' => 'BT',
    'BAC 2' => 'بكالوريا قسم ثانٍ', 'BAC 1' => 'بكالوريا قسم أوّل', 'Autre' => 'غيره',
    'Directeurs/ices' => 'مدراء', 'Responsables de cycle' => 'مسؤولو حلقات', 'Coordinateurs/trices' => 'منسّقون', 'Surveillants/es' => 'نظّار', 'Enseignants/es' => 'أساتذة',
    'Retraite (64 ans)' => 'تقاعد (64 سنة)', 'Femme Mariée' => 'زواج', 'Licencement R. Economique' => 'صرف لسبب اقتصادي', 'Licencement R. Non Economique' => 'صرف لسبب غير اقتصادي', 'Licencement R. Disciplinaire' => 'صرف تأديبي',
    'Fin de contrat' => 'انتهاء العقد', 'Demission (25 ans)' => 'استقالة (25 سنة)', 'Demission R. Santé' => 'استقالة لسبب صحّي', 'Demission R. Economique' => 'استقالة لسبب اقتصادي', 'Demission R. Personelle' => 'استقالة لسبب شخصي',
    'Voyage' => 'سفر', 'Santé' => 'سبب صحّي', 'Personelle' => 'سبب شخصي', 'Article 50' => 'المادّة 50', 'Démission R. Economique' => 'استقالة لسبب اقتصادي',
    'Hommes' => 'رجال', 'Femmes' => 'نساء', 'Cadrés' => 'ملاك', 'Contracuels' => 'متعاقدون', 'Bénévoles' => 'متطوّعون',
    'Sans enfants' => 'بلا أولاد', '1 enfant' => 'ولد واحد', '2 - 3 enfants' => '2 - 3 أولاد', '4 - 5 enfants' => '4 - 5 أولاد', '6+ enfants' => '6 أولاد وأكثر',
    'Corps administratif' => 'الجسم الإداري', 'Employés/ées' => 'المستخدَمون',
];
/** خانة «À préciser» */
const SGEC_ST_AP = 'À préciser dans « Infos Secrétariat général »';
/** وظائف المستخدَمين (صيانة، سائقون…) — الباقي من «الموظّفين الإداريين» = جسم إداري. */
const SGEC_ST_OUVRIERS = ['chauffeur', 'nettoyage', 'maintenance', 'concierge', 'cuisine'];

/** الجدول يتركّب لحاله (خارج أيّ transaction). */
function sgecStaffEnsure(PDO $db): void {
    static $ok = false; if ($ok) return; $ok = true;
    if (msaHasTable($db, 'sgec_staff')) return;
    if ($db->inTransaction()) return;
    $db->exec("CREATE TABLE IF NOT EXISTS sgec_staff (
        employee_id INT NOT NULL PRIMARY KEY, religieux VARCHAR(30) NULL, rite VARCHAR(40) NULL, benevole TINYINT(1) NULL, fonctions VARCHAR(160) NULL,
        diplome VARCHAR(40) NULL, etat VARCHAR(20) NULL, cause VARCHAR(60) NULL, updated_at DATETIME NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}
/** السنة الدراسية المعروضة (محدّدة دائماً). */
function sgecStaffYear(): string { $sy = (string)activeSchoolYear(); return preg_match('/^\d{4}-\d{4}$/', $sy) ? $sy : currentSchoolYear(); }

/** شهادة الملفّ ⇒ خانة الأمانة، فقط حين لا تحتمل إلا خانة واحدة. '' = يلزم تحديده. */
function sgecStaffDiplomeSugg(?string $code): string {
    return ['capes' => 'CAPES', 'ijaza_taalimiya' => "Licence d'enseignement", 'ijaza_jamiya' => 'Licence Universitaire', 'jardinier_ts' => 'TS', 'jardinier_bt' => 'BT', 'qsm2_thanawiya' => 'BAC 2'][(string)$code] ?? '';
}
/** الوضع العائلي بالملفّ ⇒ خانة الأمانة (متزوّج / أرمل مؤكَّدان؛ «أعزب» هو القيمة الافتراضية للملفّ فلا يُعتمَد إلا إن لم يكن له أولاد مسجَّلون). */
function sgecStaffEtatSugg(array $r): string {
    $s = (string)($r['social_status'] ?? '');
    if (strpos($s, 'marie') === 0) return 'Marriés'; if (strpos($s, 'veuf') === 0) return 'Veuf/ve';
    return ($s === 'celibataire' && (int)$r['_enfants'] === 0) ? 'Célibataires' : '';
}
/** وظائف الأمانة لموظّف: المختارة، وإلا من الملفّ (أستاذ ⇒ Enseignants؛ عنوان الوظيفة مدير/مسؤول/ناظر). */
function sgecStaffFonctions(array $r): array {
    $f = array_values(array_intersect(SGEC_ST['fonction'], array_map('trim', explode('|', (string)($r['sg_fonctions'] ?? '')))));
    if ($f) return $f;
    $j = (string)($r['job_title'] ?? '');
    if ($r['employee_type'] !== 'employe') return ['Enseignants/es'];
    return ['directeur' => ['Directeurs/ices'], 'directrice' => ['Directeurs/ices'], 'responsable' => ['Responsables de cycle'], 'surveillant' => ['Surveillants/es']][$j] ?? [];
}
/** الجسم: 'ens' (جسم تعليمي: مدير، مسؤولو حلقات، منسّقون، نظّار، أساتذة) · 'adm' (إداري) · 'emp' (مستخدَم) · '' (موظّف بلا عنوان وظيفة ⇒ يلزم تحديده). */
function sgecStaffCorps(array $r): string {
    if (sgecStaffFonctions($r)) return 'ens';
    $j = (string)($r['job_title'] ?? ''); if ($j === '') return '';
    return in_array($j, SGEC_ST_OUVRIERS, true) ? 'emp' : 'adm';
}
/** نوع العقد عند الأمانة: Bénévoles إن عُلِّم، وإلا ملاك = Cadrés والباقي Contracuels. */
function sgecStaffContrat(array $r): string {
    if ((int)($r['sg_benevole'] ?? 0) === 1) return 'Bénévoles';
    return $r['employee_type'] === 'enseignant_titulaire' ? 'Cadrés' : 'Contracuels';
}

/**
 * موظّفو السنة المعروضة ضمن المدرسة/المدارس المختارة (نفس قاعدة كل التقارير: yearEmploymentFilter) + التاركون خلالها («ترك من الكل» بين 1/10 و30/9).
 * يرجّع ['sy' => السنة، 'actifs' => [...], 'partis' => [...]]؛ كل صفّ = ملفّ الموظّف + sg_* + _enfants + _left.
 */
function sgecStaffData(PDO $db): array {
    sgecStaffEnsure($db);
    $sy = sgecStaffYear(); msaTypeYear($sy);
    [$a, $b] = explode('-', $sy); $d1 = $a . '-10-01'; $d2 = $b . '-09-30';
    $has = msaHasTable($db, 'sgec_staff');
    $sel = "SELECT e.*, " . ($has ? "g.religieux AS sg_religieux, g.rite AS sg_rite, g.benevole AS sg_benevole, g.fonctions AS sg_fonctions, g.diplome AS sg_diplome, g.etat AS sg_etat, g.cause AS sg_cause"
                                  : "NULL AS sg_religieux, NULL AS sg_rite, NULL AS sg_benevole, NULL AS sg_fonctions, NULL AS sg_diplome, NULL AS sg_etat, NULL AS sg_cause")
         . ", COALESCE(NULLIF(sc.name_ar,''), sc.name_fr) AS school_name FROM employees e LEFT JOIN schools sc ON sc.id = e.school_id" . ($has ? " LEFT JOIN sgec_staff g ON g.employee_id = e.id" : "")
         . " WHERE e.is_deleted = 0" . schoolScopeSql('e.school_id');
    $ord = " ORDER BY e.school_id, FIELD(e.employee_type,'enseignant_titulaire','enseignant_contractuel','employe'), COALESCE(NULLIF(e.last_name_fr,''), e.last_name_ar), COALESCE(NULLIF(e.first_name_fr,''), e.first_name_ar)";
    [$yf, $yp] = yearEmploymentFilter($sy, 'e.');
    $st = $db->prepare($sel . $yf . $ord); $st->execute($yp); $all = $st->fetchAll(PDO::FETCH_ASSOC);
    $st = $db->prepare($sel . " AND e.left_date_all BETWEEN ? AND ?" . $ord); $st->execute([$d1, $d2]); $partis = $st->fetchAll(PDO::FETCH_ASSOC);
    // الأولاد: المسجَّلون بجدول الأولاد إن وُجدوا، وإلا عدد الملفّ
    $kids = [];
    if (msaHasTable($db, 'employee_children')) foreach ($db->query("SELECT employee_id, COUNT(*) n FROM employee_children GROUP BY employee_id") as $k) $kids[(int)$k['employee_id']] = (int)$k['n'];
    $fix = function (array $r) use ($kids) { $r['_enfants'] = max((int)($kids[(int)$r['id']] ?? 0), (int)$r['number_of_children']); $r['_left'] = leftDateOf($r); return $r; };
    $pid = []; foreach ($partis as $i => $r) { $partis[$i] = $fix($r); $pid[(int)$r['id']] = 1; }
    $actifs = []; foreach ($all as $r) { if (isset($pid[(int)$r['id']])) continue; $actifs[] = $fix($r); }   // مَن ترك خلال السنة يُعدّ مع التاركين لا مع الحاليين
    return ['sy' => $sy, 'actifs' => $actifs, 'partis' => $partis];
}

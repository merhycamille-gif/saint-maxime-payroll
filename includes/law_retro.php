<?php
/**
 * ⏪ المفعول الرجعي (12/12/2026 — بكلماته: «بفضل ينعمل صفحة مستقلة للمفعول الرجعي مع احتسابها شهر بشهر يعني بطاقة رواتب بس عنوانها
 * مفعول رجعي بينحط فيها قديش كان وقديش صار وقديش الفرق اللي بدو يندفع» + «حسب كل فئة ولمين جاي القانون» + «انت بدك تطلعو كل شهر
 * بشهرو والمدرسة ساعة اللي بدها تدفعو» + «اللي قبلو بيضل متل ما هو»).
 *
 * قراءة فقط للرواتب: لا يكتب بـmonthly_salaries ولا يعيد حساباً. القانون الرجعي = قرار/تغيير له apply_from < from_month
 * (lawEngineFromYm كتب سطره للمحرّك من شهر الكتابة) ⇒ أشهر الفرق = lawRetroMonths(apply_from, from_month).
 *   التعويض العائلي: لكل (موظف، نوع) طبّقه القرار — كان = مبلغ ذلك النوع بذلك الشهر من المصدر الواحد (familyAllowanceKindAmount بشروط
 *     familyAllowanceForMonth)، صار = مبلغ القرار؛ الشهر الناقص (قبض أقلّ من تعويضه الكامل) بنسبة ما قبض؛ بلا راتب مخزَّن بذلك الشهر = لا فرق
 *     (ترك / لم يدخل بعد).
 *   النقل: كان = النقل المخزَّن بذلك الشهر، الفرق = وحدات النقل اليومي التابعة للقانون (أيام × أسابيع) × (القيمة الجديدة − قيمة الشهر).
 * التعويض العائلي والنقل خارج قواعد الضمان والصندوق والضريبة بالمحرّك (totalDue = الصافي + العائلي + النقل) ⇒ الفرق كلّه صافٍ، بلا محسومات.
 * الدفع: جدول law_retro_paid (سطر لكل شهر/موظف/نوع دُفع فرقه) — لا يمسّ الرواتب.
 */

function lawRetroEnsure(): void {
    static $done = false; if ($done) return; $done = true;
    try {
        if (function_exists('ensureFamilyAllowanceDateColumns')) ensureFamilyAllowanceDateColumns();
        if (function_exists('lawsHubEnsure')) lawsHubEnsure();
        getDB()->exec("CREATE TABLE IF NOT EXISTS law_retro_paid (
            law_key VARCHAR(20) NOT NULL,
            employee_id INT NOT NULL,
            ym CHAR(7) NOT NULL,
            kind VARCHAR(12) NOT NULL,
            amount_lbp BIGINT NOT NULL DEFAULT 0,
            paid_at DATETIME NULL,
            paid_by VARCHAR(100) NULL,
            PRIMARY KEY (law_key, employee_id, ym, kind)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    } catch (Throwable $e) {}
}

/** القوانين السارية التي لها مفعول رجعي (غير متراجَع عنها): [key, type, apply, engine, months[], …]. */
function lawRetroLaws(PDO $db): array {
    lawRetroEnsure(); $out = [];
    try {
        foreach ($db->query("SELECT * FROM family_allowance_decisions WHERE undone_at IS NULL AND apply_from IS NOT NULL AND apply_from < from_month ORDER BY id DESC")->fetchAll(PDO::FETCH_ASSOC) as $d) {
            $ap = substr((string)$d['apply_from'], 0, 7); $en = substr((string)$d['from_month'], 0, 7);
            $out['fa:' . (int)$d['id']] = ['key' => 'fa:' . (int)$d['id'], 'type' => 'family', 'apply' => $ap, 'engine' => $en, 'issued' => $d['issued_on'] ? substr((string)$d['issued_on'], 0, 7) : '',
                'months' => lawRetroMonths($ap, $en), 'child' => $d['child_lbp'] !== null ? (int)$d['child_lbp'] : null, 'spouse' => $d['spouse_lbp'] !== null ? (int)$d['spouse_lbp'] : null,
                'cats' => array_values(array_filter(explode(',', (string)$d['cats']))), 'applied' => json_decode((string)$d['applied_json'], true) ?: []];
        }
    } catch (Throwable $e) {}
    try {
        foreach ($db->query("SELECT * FROM law_changes WHERE kind = 'transport' AND undone_at IS NULL AND apply_from IS NOT NULL AND apply_from < from_month ORDER BY id DESC")->fetchAll(PDO::FETCH_ASSOC) as $c) {
            $ap = substr((string)$c['apply_from'], 0, 7); $en = substr((string)$c['from_month'], 0, 7); $nj = json_decode((string)$c['new_json'], true) ?: [];
            $out['tr:' . (int)$c['id']] = ['key' => 'tr:' . (int)$c['id'], 'type' => 'transport', 'apply' => $ap, 'engine' => $en, 'issued' => $c['issued_on'] ? substr((string)$c['issued_on'], 0, 7) : '',
                'months' => lawRetroMonths($ap, $en), 'amount' => (float)($nj['amount'] ?? 0)];
        }
    } catch (Throwable $e) {}
    return $out;
}

/** وحدات النقل اليومي **التابعة للقانون** لموظف بشهر (أيام × أسابيع لكل سطر ليرة مبلغه من قيم القانون) — نفس شروط bonusComponents، قراءة فقط. */
function lawRetroTransportUnits(array $emp, array $bonusRows, int $m, int $y): float {
    if (!transportMonthActive($m, (string)($emp['employee_type'] ?? ''), schoolYearOfMonth($y, $m))) return 0.0;
    $days = (float)($emp['transport_days_per_week'] ?? 0); if ($days <= 0) $days = (float)($emp['days_per_week'] ?? 0);
    $weeks = (float)($emp['transport_weeks'] ?? 0); if ($weeks <= 0) $weeks = 4;
    $law = transportLawValues(); $u = 0.0;
    $d = (float)($emp['transport_daily_amount'] ?? 0);
    if ($d > 0 && ($emp['transport_daily_currency'] ?? 'LBP') !== 'USD' && isset($law[(string)round($d)])) $u += $days * $weeks;
    $sy = schoolYearOfMonth($y, $m);
    foreach ($bonusRows as $b) {
        if ($b['school_year'] !== null && (string)$b['school_year'] !== $sy) continue;
        $s = $b['start_month']; $e = $b['end_month'];
        if ($s !== null && $e !== null) { if ($s <= $e) { if ($m < $s || $m > $e) continue; } else { if ($m < $s && $m > $e) continue; } }
        if ($b['currency'] !== 'USD' && isset($law[(string)round((float)$b['amount'])])) $u += $days * $weeks;
    }
    return $u;
}

/**
 * سطور الفرق: سطر لكل (قانون، موظف، شهر، نوع) — [law, emp_id, name, name_fr, school, school_id, type, ym, kind, was, became, diff, paid, paid_at].
 * $schoolIds = المدارس المعروضة؛ $lawKey / $empId للتصفية.
 */
function lawRetroRows(PDO $db, array $schoolIds, ?string $lawKey = null, ?int $empId = null): array {
    $laws = lawRetroLaws($db); if ($lawKey !== null) $laws = array_intersect_key($laws, [$lawKey => 1]);
    $schoolIds = array_values(array_filter(array_map('intval', $schoolIds))); if (!$laws || !$schoolIds) return [];
    $inS = implode(',', $schoolIds); $rows = [];
    $paid = [];
    try { foreach ($db->query("SELECT * FROM law_retro_paid")->fetchAll(PDO::FETCH_ASSOC) as $p) $paid[$p['law_key'] . '|' . $p['employee_id'] . '|' . $p['ym'] . '|' . $p['kind']] = $p; } catch (Throwable $e) {}
    $nameOf = function (array $e): array {
        $ar = function_exists('empFullNameAr') ? empFullNameAr($e) : trim(($e['first_name_ar'] ?? '') . ' ' . ($e['last_name_ar'] ?? ''));
        $fr = function_exists('empFullNameFr') ? empFullNameFr($e) : trim(($e['first_name_fr'] ?? '') . ' ' . ($e['last_name_fr'] ?? ''));
        return [$ar !== '' ? $ar : $fr, $fr !== '' ? $fr : $ar];
    };
    $push = function (array $law, array $e, string $ym, string $kind, int $was, int $diff) use (&$rows, $paid, $nameOf) {
        if ($diff === 0) return;
        [$ar, $fr] = $nameOf($e); $k = $law['key'] . '|' . (int)$e['id'] . '|' . $ym . '|' . $kind;
        $rows[] = ['law' => $law['key'], 'emp_id' => (int)$e['id'], 'name' => $ar, 'name_fr' => $fr, 'school_id' => (int)$e['school_id'], 'school' => (string)(($e['school_ar'] ?? '') ?: ($e['school_fr'] ?? '')),
            'type' => (string)$e['employee_type'], 'ym' => $ym, 'kind' => $kind, 'was' => $was, 'became' => $was + $diff, 'diff' => $diff,
            'paid' => isset($paid[$k]), 'paid_at' => $paid[$k]['paid_at'] ?? null];
    };
    foreach ($laws as $law) {
        if (!$law['months']) continue;
        $lo = (int)str_replace('-', '', $law['months'][0]); $hi = (int)str_replace('-', '', end($law['months']));
        if ($law['type'] === 'family') {
            $ids = array_values(array_unique(array_map(fn($a) => (int)$a['id'], $law['applied']))); if ($empId) $ids = array_values(array_intersect($ids, [$empId]));
            if (!$ids) continue;
            $inE = implode(',', $ids);
            $emps = []; foreach ($db->query("SELECT e.*, s.name_ar AS school_ar, s.name_fr AS school_fr FROM employees e LEFT JOIN schools s ON s.id = e.school_id WHERE e.id IN ($inE) AND e.school_id IN ($inS) AND e.is_deleted = 0")->fetchAll(PDO::FETCH_ASSOC) as $e) $emps[(int)$e['id']] = $e;
            $st = []; foreach ($db->query("SELECT employee_id, year, month, family_allowance_lbp FROM monthly_salaries WHERE employee_id IN ($inE) AND (year * 100 + month) BETWEEN $lo AND $hi AND COALESCE(is_indemnity_month, 0) = 0")->fetchAll(PDO::FETCH_ASSOC) as $r) $st[(int)$r['employee_id']][sprintf('%04d-%02d', $r['year'], $r['month'])] = (int)$r['family_allowance_lbp'];
            foreach ($law['applied'] as $a) {
                $e = $emps[(int)$a['id']] ?? null; if (!$e) continue; $kind = (string)$a['kind'];
                foreach ($law['months'] as $ym) {
                    if (!isset($st[(int)$e['id']][$ym])) continue;                      // لا راتب مخزَّن بهذا الشهر (ترك / لم يدخل) ⇒ لا فرق
                    $y = (int)substr($ym, 0, 4); $m = (int)substr($ym, 5, 2);
                    $inEff = familyAllowanceEligible($e) && familyAllowanceMonthInWindow($e, $m, $y, $kind) && (int)($e["count_{$kind}_allowance"] ?? 1) === 1 && !($kind === 'spouse' && !empty($e['spouse_works']));
                    if (!$inEff && empty($a['force'])) continue;                        // لم يكن له هذا التعويض بذلك الشهر ⇒ القانون لا يعطيه رجعياً
                    $oldKind = $inEff ? (int)familyAllowanceKindAmount($e, $m, $y, $kind) : 0;
                    $oldTotal = familyAllowanceForMonth($e, $m, $y); $stored = $st[(int)$e['id']][$ym];
                    $f = ($oldTotal > 0 && $stored < $oldTotal) ? max(0, $stored) / $oldTotal : 1.0;   // شهر ناقص ⇒ بنسبة ما قبض
                    $push($law, $e, $ym, $kind, (int)floor($oldKind * $f), (int)floor(((int)$a['new'] - $oldKind) * $f));
                }
            }
        } else {
            $new = (float)$law['amount']; if ($new <= 0) continue;
            $sql = "SELECT ms.employee_id, ms.year, ms.month, ms.transport_lbp FROM monthly_salaries ms JOIN employees e ON e.id = ms.employee_id AND e.is_deleted = 0 WHERE e.school_id IN ($inS) AND ms.transport_lbp > 0 AND (ms.year * 100 + ms.month) BETWEEN $lo AND $hi AND COALESCE(ms.is_indemnity_month, 0) = 0" . ($empId ? ' AND ms.employee_id = ' . (int)$empId : '');
            $st = []; foreach ($db->query($sql)->fetchAll(PDO::FETCH_ASSOC) as $r) $st[(int)$r['employee_id']][sprintf('%04d-%02d', $r['year'], $r['month'])] = (int)$r['transport_lbp'];
            if (!$st) continue;
            $inE = implode(',', array_keys($st));
            $emps = []; foreach ($db->query("SELECT e.*, s.name_ar AS school_ar, s.name_fr AS school_fr FROM employees e LEFT JOIN schools s ON s.id = e.school_id WHERE e.id IN ($inE)")->fetchAll(PDO::FETCH_ASSOC) as $e) $emps[(int)$e['id']] = $e;
            $bon = []; foreach ($db->query("SELECT employee_id, amount, currency, start_month, end_month, school_year FROM employee_bonuses WHERE bonus_type = 'transport_daily' AND is_active = 1 AND employee_id IN ($inE)")->fetchAll(PDO::FETCH_ASSOC) as $b) $bon[(int)$b['employee_id']][] = $b;
            foreach ($st as $eid => $months) {
                $e = $emps[$eid] ?? null; if (!$e) continue;
                foreach ($months as $ym => $stored) {
                    if (!in_array($ym, $law['months'], true)) continue;
                    $y = (int)substr($ym, 0, 4); $m = (int)substr($ym, 5, 2);
                    $g = transportDailyLawForMonth($m, $y, false, 0); $s = transportDailyLawForMonth($m, $y, false, (int)$e['school_id']);
                    if ($g <= 0 || abs($s - $g) > 0.001) continue;                      // مدرسة لها قيمة نقل خاصّة بها ⇒ القانون العامّ لا يغيّرها
                    $u = lawRetroTransportUnits($e, $bon[$eid] ?? [], $m, $y); if ($u <= 0) continue;
                    if ($u * $g > $stored + 1) $u = $stored / $g;                        // لا يتجاوز ما خُزِّن فعلاً بذلك الشهر
                    $push($law, $e, $ym, 'transport', $stored, (int)round($u * ($new - $g)));
                }
            }
        }
    }
    usort($rows, fn($a, $b) => [$a['school_id'], $a['name'], $a['ym'], $a['kind']] <=> [$b['school_id'], $b['name'], $b['ym'], $b['kind']]);
    return $rows;
}

/** تعليم سطور «مدفوع» أو رفع العلامة — لا يمسّ الرواتب. يُرجع عدد السطور. */
function lawRetroMark(PDO $db, array $rows, bool $paid, string $who): int {
    lawRetroEnsure(); $n = 0;
    $ins = $db->prepare("INSERT INTO law_retro_paid (law_key, employee_id, ym, kind, amount_lbp, paid_at, paid_by) VALUES (?, ?, ?, ?, ?, NOW(), ?) ON DUPLICATE KEY UPDATE amount_lbp = VALUES(amount_lbp)");
    $del = $db->prepare("DELETE FROM law_retro_paid WHERE law_key = ? AND employee_id = ? AND ym = ? AND kind = ?");
    foreach ($rows as $r) {
        if ($paid && !$r['paid']) { $ins->execute([$r['law'], $r['emp_id'], $r['ym'], $r['kind'], $r['diff'], $who]); $n++; }
        elseif (!$paid && $r['paid']) { $del->execute([$r['law'], $r['emp_id'], $r['ym'], $r['kind']]); $n++; }
    }
    if ($n) { try { logAudit($paid ? 'law_retro_paid' : 'law_retro_unpaid', 'law_retro_paid', 0, null, ['n' => $n, 'by' => $who]); } catch (Throwable $e) {} }
    return $n;
}

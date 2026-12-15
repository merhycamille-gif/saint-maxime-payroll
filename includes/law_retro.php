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
        if (function_exists('scaleVersionLawEnsure')) scaleVersionLawEnsure();
        if (function_exists('rateHistoryLawEnsure')) rateHistoryLawEnsure();
        if (function_exists('cnssBracketLawEnsure')) cnssBracketLawEnsure();
        if (function_exists('taxBracketLawEnsure')) taxBracketLawEnsure();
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
                'months' => lawRetroMonths($ap, $en), 'amount' => (float)($nj['amount'] ?? 0), 'cats' => array_values((array)($nj['cats'] ?? []))];
        }
    } catch (Throwable $e) {}
    try {   // 📈 سلسلة رواتب بتاريخ تطبيق قبل شهر دخولها الراتب (scaleVersionLawDates)
        foreach ($db->query("SELECT * FROM salary_scale_versions WHERE is_active = 1 AND apply_from IS NOT NULL AND apply_from < effective_from ORDER BY id DESC")->fetchAll(PDO::FETCH_ASSOC) as $v) {
            $ap = substr((string)$v['apply_from'], 0, 7); $en = substr((string)$v['effective_from'], 0, 7);
            $out['sc:' . (int)$v['id']] = ['key' => 'sc:' . (int)$v['id'], 'type' => 'scale', 'apply' => $ap, 'engine' => $en, 'issued' => $v['issued_on'] ? substr((string)$v['issued_on'], 0, 7) : '',
                'months' => lawRetroMonths($ap, $en), 'vid' => (int)$v['id'], 'name_ar' => (string)$v['name_ar'], 'name_fr' => (string)$v['name_fr'], 'derived' => (int)($v['retro_derived'] ?? 1) === 1];
        }
    } catch (Throwable $e) {}
    try {   // ٪ نسبة مؤرَّخة (ضمان/صندوق/نهاية خدمة/حدّ أدنى) بتاريخ تطبيق قبل شهر دخولها الحساب (صفحة «النِّسَب حسب التاريخ»)
        foreach ($db->query("SELECT * FROM rate_history WHERE apply_from IS NOT NULL AND apply_from < effective_from ORDER BY id DESC")->fetchAll(PDO::FETCH_ASSOC) as $v) {
            $ap = substr((string)$v['apply_from'], 0, 7); $en = substr((string)$v['effective_from'], 0, 7); $val = rtrim(rtrim(number_format((float)$v['value'], 4, ',', ' '), '0'), ',');
            $out['rt:' . (int)$v['id']] = ['key' => 'rt:' . (int)$v['id'], 'type' => 'rate', 'apply' => $ap, 'engine' => $en, 'issued' => $v['issued_on'] ? substr((string)$v['issued_on'], 0, 7) : '',
                'months' => lawRetroMonths($ap, $en), 'pkey' => (string)$v['param_key'], 'value' => (float)$v['value'], 'force' => ['msa_rate_force' => [(string)$v['param_key'] => (float)$v['value']]],
                'name_ar' => ratedParamLabel($v['param_key'], 'ar') . ' ⇐ ' . $val, 'name_fr' => ratedParamLabel($v['param_key'], 'fr') . ' ⇒ ' . $val];
            if (strpos((string)$v['param_key'], '@') !== false) { [$bk, $rg] = explode('@', (string)$v['param_key'], 2);   // ⚖️ سطر قانون واحد (عمل / معلمين)
                $out['rt:' . (int)$v['id']]['name_ar'] = ratedParamLabel($bk, 'ar') . ' — ' . ($rg === 'enseignants' ? 'قانون المعلمين' : 'قانون العمل') . ' ⇐ ' . $val;
                $out['rt:' . (int)$v['id']]['name_fr'] = ratedParamLabel($bk, 'fr') . ' — ' . ($rg === 'enseignants' ? 'Loi des enseignants' : 'Code du travail') . ' ⇒ ' . $val; }
        }
    } catch (Throwable $e) {}
    try {   // 🧱 حدّ ضمان (سقف/حدّ أدنى لفرع) بتاريخ تطبيق قبل شهر دخوله الحساب (صفحة «حدود الضمان»)
        $brs = cnssBranches();
        foreach (cnssBracketRetroRows() as $v) {
            $ap = substr((string)$v['apply_from'], 0, 7); $en = substr((string)$v['effective_from'], 0, 7);
            $val = $v['max_salary_lbp'] !== null ? formatLBP($v['max_salary_lbp']) : '—'; if ($v['min_salary_lbp'] !== null) $val .= ' / ' . formatLBP($v['min_salary_lbp']);
            $out['cb:' . (int)$v['id']] = ['key' => 'cb:' . (int)$v['id'], 'type' => 'ceil', 'apply' => $ap, 'engine' => $en, 'issued' => $v['issued_on'] ? substr((string)$v['issued_on'], 0, 7) : '',
                'months' => lawRetroMonths($ap, $en), 'force' => ['msa_cnss_bracket_force' => [(string)$v['branch'] => $v]],
                'name_ar' => 'حدّ الضمان — ' . ($brs[$v['branch']]['ar'] ?? $v['branch']) . (empty($v['regime']) ? '' : ' — ' . ($v['regime'] === 'enseignants' ? 'قانون المعلمين' : 'قانون العمل')) . ' ⇐ ' . $val, 'name_fr' => 'Plafond CNSS — ' . ($brs[$v['branch']]['fr'] ?? $v['branch']) . (empty($v['regime']) ? '' : ' — ' . ($v['regime'] === 'enseignants' ? 'Loi des enseignants' : 'Code du travail')) . ' ⇒ ' . $val];
        }
    } catch (Throwable $e) {}
    try {   // 🧾 قانون ضريبة (شطور و/أو تنزيل عائلي) بتاريخ تطبيق قبل شهر دخوله الحساب — المعاينة = جدول القانون كما بتاريخ دخوله
        foreach (taxLawRetroSets() as $eff => $v) {
            $ap = substr((string)$v['apply'], 0, 7); $en = substr((string)$eff, 0, 7);
            $wa = implode(' + ', array_filter([$v['br'] ? 'شطور ضريبة الدخل' : '', $v['fd'] ? 'التنزيل العائلي' : ''])); $wf = implode(' + ', array_filter([$v['br'] ? 'Barème de l’impôt' : '', $v['fd'] ? 'Abattement familial' : '']));
            $out['tx:' . $eff] = ['key' => 'tx:' . $eff, 'type' => 'tax', 'apply' => $ap, 'engine' => $en, 'issued' => $v['issued'] ? substr((string)$v['issued'], 0, 7) : '',
                'months' => lawRetroMonths($ap, $en), 'force' => ['msa_tax_asof_force' => (string)$eff], 'name_ar' => $wa, 'name_fr' => $wf];
        }
    } catch (Throwable $e) {}
    return $out;
}
/** قانون يمسّ حساب الراتب نفسه (سلسلة أو نسبة أو حدّ ضمان أو ضريبة) ⇒ فرقه بأجزاء الراتب وله كشوفات/أوراق تكميلية للدولة. */
function lawRetroIsSalary(?array $law): bool { return $law && in_array($law['type'] ?? '', ['scale', 'rate', 'ceil', 'tax'], true); }

/** أجزاء الراتب التي يُحسب فرقها بقانون يمسّ الراتب نفسه: [مفتاح العرض => أعمدة الراتب]. */
function lawRetroSalaryParts(): array {
    return ['base' => ['base_plus_echelon_lbp'], 'gross' => ['base_plus_echelon_lbp', 'extra_lbp', 'prime_fixe_lbp', 'aide_complementaire_lbp'], 'extra' => ['extra_lbp', 'prime_fixe_lbp'], 'aide' => ['aide_complementaire_lbp'],
            'cnss' => ['cnss_amount_lbp'], 'eoc' => ['caisse_amount_lbp', 'eoc_grade_lbp'], 'eoc_m' => ['caisse_amount_lbp'], 'eoc_g' => ['eoc_grade_lbp'], 'tax' => ['income_tax_lbp'], 'tax_base' => ['taxable_base_lbp'], 'net' => ['net_salary_lbp'],
            's_cnss' => ['school_cnss_8_lbp'], 's_fam' => ['school_family_comp_6_lbp'], 's_eos' => ['school_end_of_service_8_5_lbp'], 's_eoc' => ['school_eoc_6_lbp']];
}

/**
 * 📈 فرق شهر واحد لموظف لو كانت السلسلة $vid سارية بذلك الشهر — **معاينة فقط، لا حفظ**: المحرّك نفسه مرّتين (calculate) بالسلسلة السارية
 * ثمّ بالسلسلة الجديدة مفروضةً، والفرق = الثاني − الأوّل لكل جزء (كل شهر بنِسَبه وسقوفه وشطوره). $derived = false ⇒ الإضافات المحسوبة
 * بنسبة من الراتب تبقى على الراتب القديم. يُرجع null إن لا فرق.
 */
function lawRetroScaleCalc(int $empId, int $m, int $y, int $vid, bool $derived = true, ?int $oldVid = null): ?array {
    if (!class_exists('PayrollCalculator')) require_once __DIR__ . '/payroll_calculator.php';
    $had = $GLOBALS['msa_scale_force_vid'] ?? null; unset($GLOBALS['msa_scale_force_vid']);
    try {
        if ($oldVid) $GLOBALS['msa_scale_force_vid'] = $oldVid;   // «كان» بسلسلة مفروضة (شهر دخلته السلسلة الجديدة أصلاً — أشهر الصندوق فقط)
        $old = (new PayrollCalculator($empId, $m, $y))->calculate();
        $GLOBALS['msa_scale_force_vid'] = $vid;
        $c = new PayrollCalculator($empId, $m, $y); $new = $c->calculate();
        if (!$derived && (float)$new['base_plus_echelon_lbp'] !== (float)$old['base_plus_echelon_lbp']) {
            [$pf, $ac, $tc] = $c->bonusComponents((float)$old['base_plus_echelon_lbp']);
            $new = $c->computeFrom((float)$new['base_salary_lbp'], (float)$new['echelon_value_lbp'], $new['grade_at_month'], (float)$pf, (float)$ac, (float)$tc);
        }
    } catch (Throwable $e) { return null; }
    finally { if ($had === null) unset($GLOBALS['msa_scale_force_vid']); else $GLOBALS['msa_scale_force_vid'] = $had; }
    $d = []; $any = false;
    foreach (lawRetroSalaryParts() as $k => $cols) { $v = 0; foreach ($cols as $col) $v += (int)round((float)($new[$col] ?? 0)) - (int)round((float)($old[$col] ?? 0)); $d[$k] = $v; if ($v !== 0) $any = true; }
    return $any ? $d + ['old_base' => (int)round((float)$old['base_plus_echelon_lbp'])] : null;
}

/** ٪ فرق شهر واحد لموظف لو كانت النسبة الجديدة سارية بذلك الشهر — **معاينة فقط، لا حفظ**: المحرّك نفسه مرّتين، الثانية والنسبة مفروضة. null إن لا فرق. */
function lawRetroRateCalc(int $empId, int $m, int $y, string $pkey, float $value): ?array { return lawRetroForceCalc($empId, $m, $y, ['msa_rate_force' => [$pkey => $value]]); }
/** المعاينة العامّة: $force = [اسم المتغيّر العامّ => قيمته المفروضة] (نسبة: msa_rate_force · حدّ ضمان: msa_cnss_bracket_force). */
function lawRetroForceCalc(int $empId, int $m, int $y, array $force): ?array {
    if (!class_exists('PayrollCalculator')) require_once __DIR__ . '/payroll_calculator.php';
    $had = []; foreach ($force as $g => $_) { $had[$g] = $GLOBALS[$g] ?? null; unset($GLOBALS[$g]); }
    try {
        $old = (new PayrollCalculator($empId, $m, $y))->calculate();
        foreach ($force as $g => $val) $GLOBALS[$g] = $val;
        $new = (new PayrollCalculator($empId, $m, $y))->calculate();
    } catch (Throwable $e) { return null; }
    finally { foreach ($had as $g => $val) { if ($val === null) unset($GLOBALS[$g]); else $GLOBALS[$g] = $val; } }
    $d = []; $any = false;
    foreach (lawRetroSalaryParts() as $k => $cols) { $v = 0; foreach ($cols as $col) $v += (int)round((float)($new[$col] ?? 0)) - (int)round((float)($old[$col] ?? 0)); $d[$k] = $v; if ($v !== 0) $any = true; }
    return $any ? $d + ['old_base' => (int)round((float)$old['base_plus_echelon_lbp'])] : null;
}

/**
 * 🏛️ أشهر «للصندوق فقط» (12/12/2026 — سألته عن ك1 فقال «كل شهر بشهر»): البيان المالي الفصلي للصندوق = راتب **أوّل شهر الفصل** × 3؛ سلسلة دخلت الراتب
 * بنصّ فصل ⇒ أشهر ذلك الفصل من شهر دخولها لآخره محسومها الفعلي على الراتب الجديد والبيان الأصلي على القديم ⇒ فرقها يلزم الصندوق أيضاً
 * (لا يلزم الموظف ولا الضمان ولا المالية: الراتب نفسه صحيح). فصول الصندوق: ت1–ك1 · ك2–آذار · نيسان–حزيران · تموز–أيلول.
 */
function lawRetroFundExtraMonths(array $law): array {
    if (($law['type'] ?? '') !== 'scale' || !preg_match('/^(\d{4})-(\d{2})$/', (string)$law['engine'], $x)) return [];
    $y = (int)$x[1]; $m = (int)$x[2]; $q0 = intdiv($m - 1, 3) * 3 + 1; $out = [];
    if ($m === $q0) return [];
    for ($k = $m; $k <= $q0 + 2; $k++) $out[] = sprintf('%04d-%02d', $y, $k);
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
function lawRetroRows(PDO $db, array $schoolIds, ?string $lawKey = null, ?int $empId = null, bool $fundExtra = false): array {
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
    $push = function (array $law, array $e, string $ym, string $kind, int $was, int $diff, ?array $det = null) use (&$rows, $paid, $nameOf) {
        if ($diff === 0 && !$det) return;
        [$ar, $fr] = $nameOf($e); $k = $law['key'] . '|' . (int)$e['id'] . '|' . $ym . '|' . $kind;
        $rows[] = ['law' => $law['key'], 'emp_id' => (int)$e['id'], 'name' => $ar, 'name_fr' => $fr, 'school_id' => (int)$e['school_id'], 'school' => (string)(($e['school_ar'] ?? '') ?: ($e['school_fr'] ?? '')),
            'type' => (string)$e['employee_type'], 'left' => substr((string)($e['left_date_all'] ?? ''), 0, 10), 'ym' => $ym, 'kind' => $kind, 'was' => $was, 'became' => $was + $diff, 'diff' => $diff,
            'paid' => isset($paid[$k]), 'paid_at' => $paid[$k]['paid_at'] ?? null, 'd' => $det,
            'nssf' => trim((string)($e['nssf_number'] ?? '')), 'mof' => trim((string)($e['finance_ministry_number'] ?? '')), 'caisse' => trim((string)($e['caisse_number'] ?? '')),
            'eoc_name' => trim(trim((string)($e['first_name_ar'] ?? '')) . ' ' . trim((string)($e['last_name_ar'] ?? ''))) ?: trim(trim((string)($e['first_name_fr'] ?? '')) . ' ' . trim((string)($e['last_name_fr'] ?? '')))];
        if ($det) $rows[count($rows) - 1]['became'] = $was + (int)$det['base'];
    };
    foreach ($laws as $law) {
        // $fundExtra: أشهر «للصندوق فقط» (lawRetroFundExtraMonths) بدل الأشهر الرجعية — لقانون السلسلة وحده، و«كان» بالسلسلة السابقة مفروضةً
        if ($fundExtra && $law['type'] !== 'scale') continue;
        $law['months'] = $fundExtra ? lawRetroFundExtraMonths($law) : $law['months'];
        if (!$law['months']) continue;
        $oldVid = $fundExtra ? (int)scaleVersionIdAsOf($law['apply'] . '-01') : null;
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
        } elseif (lawRetroIsSalary($law)) {
            // نفس مَن يعيد المحرّك حسابهم عند تغيير السلسلة (صفحة السلسلة): ملاك أو له أساس بملفّه — المنقول بلا إعداد لا يُمسّ
            $sql = "SELECT ms.employee_id, ms.year, ms.month, ms.base_plus_echelon_lbp FROM monthly_salaries ms JOIN employees e ON e.id = ms.employee_id AND e.is_deleted = 0
                    WHERE e.school_id IN ($inS) AND (ms.year * 100 + ms.month) BETWEEN $lo AND $hi AND COALESCE(ms.is_indemnity_month, 0) = 0
                      AND (e.employee_type = 'enseignant_titulaire' OR COALESCE(e.base_salary_usd,0) > 0 OR COALESCE(e.contract_salary_lbp,0) > 0)" . ($empId ? ' AND ms.employee_id = ' . (int)$empId : '');
            $st = []; foreach ($db->query($sql)->fetchAll(PDO::FETCH_ASSOC) as $r) $st[(int)$r['employee_id']][sprintf('%04d-%02d', $r['year'], $r['month'])] = (int)$r['base_plus_echelon_lbp'];
            if (!$st) continue;
            $inE = implode(',', array_keys($st));
            $emps = []; foreach ($db->query("SELECT e.*, s.name_ar AS school_ar, s.name_fr AS school_fr FROM employees e LEFT JOIN schools s ON s.id = e.school_id WHERE e.id IN ($inE)")->fetchAll(PDO::FETCH_ASSOC) as $e) $emps[(int)$e['id']] = $e;
            /* 🎁 14/12/2026 «راتب شهر عن كل سنة… شهر 13 اللي هوي تعويض عم نعطي ياه كل سنة» ⇒ فرق تعويض نهاية الخدمة للمتعاقد = فرق الشهر 13.
               الشهر 13 بالبطاقة السنوية = آخر شهر مخزَّن بالسنة الدراسية (الأساس + الإضافي/المساعدة حسب خيارَي ملفّه، بلا محسومات) ⇒ إذا آخر شهر
               وقع ضمن الأشهر الرجعية فالشهر 13 قُبض على القديم: سطر «salary_m13» بفرقه، بلا محسومات. سنة فيها سطر تعويض مخزَّن لا تُحسب (رقمها ليس من هذه القاعدة). */
            $m13Last = [];
            if (!$fundExtra) { try { foreach ($db->query("SELECT employee_id, school_year, MAX(CASE WHEN COALESCE(is_indemnity_month,0) = 0 THEN year * 100 + month END) AS mx, MAX(COALESCE(is_indemnity_month,0)) AS ind FROM monthly_salaries WHERE employee_id IN ($inE) GROUP BY employee_id, school_year")->fetchAll(PDO::FETCH_ASSOC) as $r13) { if ((int)$r13['ind'] === 0 && (int)$r13['mx'] > 0) $m13Last[(int)$r13['employee_id']][sprintf('%04d-%02d', intdiv((int)$r13['mx'], 100), (int)$r13['mx'] % 100)] = 1; } } catch (Throwable $e13) {} }
            foreach ($st as $eid => $months) {
                $e = $emps[$eid] ?? null; if (!$e) continue;
                foreach ($months as $ym => $stored) {
                    if (!in_array($ym, $law['months'], true)) continue;
                    $d = !empty($law['force']) ? lawRetroForceCalc($eid, (int)substr($ym, 5, 2), (int)substr($ym, 0, 4), $law['force'])
                        : lawRetroScaleCalc($eid, (int)substr($ym, 5, 2), (int)substr($ym, 0, 4), (int)$law['vid'], (bool)$law['derived'], $oldVid); if (!$d) continue;
                    $ob = (int)$d['old_base']; unset($d['old_base']);
                    if ($fundExtra) { $nb = $ob + (int)$d['base']; if ($nb > 0 && $stored > 0 && $stored < $nb) { $f = $stored / $nb; foreach ($d as $k => $v) $d[$k] = (int)floor($v * $f); $ob = (int)floor($ob * $f); } $push($law, $e, $ym, 'salary', $ob, (int)$d['net'], $d); continue; }
                    if ($ob > 0 && $stored > 0 && $stored < $ob) { $f = $stored / $ob; foreach ($d as $k => $v) $d[$k] = (int)floor($v * $f); }   // شهر ناقص ⇒ بنسبة ما قبض
                    $push($law, $e, $ym, 'salary', $stored, (int)$d['net'], $d);
                    if ((int)($e['has_13th_month'] ?? 0) === 1 && isset($m13Last[$eid][$ym])) {
                        $ix = !empty($e['m13_include_extra']); $ia = !empty($e['m13_include_aide']);
                        $d13 = (int)$d['base'] + ($ix ? (int)($d['extra'] ?? 0) : 0) + ($ia ? (int)($d['aide'] ?? 0) : 0);
                        if ($d13 !== 0) {
                            $rf = $db->query("SELECT base_plus_echelon_lbp, extra_lbp, prime_fixe_lbp, aide_complementaire_lbp FROM monthly_salaries WHERE employee_id = " . (int)$eid . " AND year = " . (int)substr($ym, 0, 4) . " AND month = " . (int)substr($ym, 5, 2) . " AND COALESCE(is_indemnity_month,0) = 0 LIMIT 1")->fetch(PDO::FETCH_ASSOC) ?: [];
                            $was13 = (int)($rf['base_plus_echelon_lbp'] ?? 0) + ($ix ? (int)($rf['extra_lbp'] ?? 0) + (int)($rf['prime_fixe_lbp'] ?? 0) : 0) + ($ia ? (int)($rf['aide_complementaire_lbp'] ?? 0) : 0);
                            $z = array_fill_keys(array_keys($d), 0);
                            $push($law, $e, $ym, 'salary_m13', $was13, $d13, array_merge($z, ['base' => $d13, 'gross' => $d13, 'net' => $d13]));
                        }
                    }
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
                    $tc = transportCatOfType((string)$e['employee_type']);
                    if (!empty($law['cats']) && !in_array($tc, (array)$law['cats'], true)) continue;   // 👥 قانون جاء لفئة: فرقه لأصحابها فقط
                    /* ⚖️ 14/12/2026 «رقم القانون بيضل متل القانون»: القانون يمشي على كل المدارس — «كان» = القيمة السارية لهذا الموظف بذلك الشهر (مدرسته/فئته/العامّ).
                       رقم مدرسة كُتب **بعد** تاريخ تطبيق القانون يبقى لها (الأحدث يسري) ⇒ لا فرق. */
                    $g = transportDailyLawForCat($m, $y, (int)$e['school_id'], $tc); if ($g <= 0 || abs($new - $g) < 0.001) continue;
                    $so = transportRateLast('transport_daily_lbp:S' . (int)$e['school_id'], $y * 100 + $m); if ($so && $so[0] > (int)str_replace('-', '', (string)$law['apply'])) continue;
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

/**
 * 🧾 الكشف الاسمي التكميلي لجهة (cnss | eoc | tax) من سطور قانون يمسّ الراتب: سطر لكل (موظف، شهر) له مبلغ لهذه الجهة —
 * [emp_id, name, name_fr, school_id, school, num, ym, gross, emp (ما يُحسم منه), sch (ما على المدرسة), total]. نفس أرقام البطاقة (مصدر واحد: lawRetroRows).
 */
function lawRetroEtat(array $rows, string $body, ?string $ym = null): array {
    $map = ['cnss' => [['cnss'], ['s_cnss', 's_fam', 's_eos'], 'nssf'], 'eoc' => [['eoc'], ['s_eoc'], 'caisse'], 'tax' => [['tax'], [], 'mof']];
    if (!isset($map[$body])) return [];
    [$ek, $sk, $nk] = $map[$body]; $out = [];
    foreach ($rows as $r) {
        if (empty($r['d']) || ($ym !== null && $ym !== '' && $r['ym'] !== $ym)) continue;
        $emp = 0; foreach ($ek as $k) $emp += (int)($r['d'][$k] ?? 0); $sch = 0; foreach ($sk as $k) $sch += (int)($r['d'][$k] ?? 0);
        if ($emp === 0 && $sch === 0) continue;
        $out[] = ['emp_id' => $r['emp_id'], 'name' => $r['name'], 'name_fr' => $r['name_fr'], 'school_id' => $r['school_id'], 'school' => $r['school'], 'num' => (string)$r[$nk],
                  'ym' => $r['ym'], 'gross' => (int)$r['d']['gross'], 'emp' => $emp, 'sch' => $sch, 'total' => $emp + $sch];
    }
    return $out;
}

/**
 * 📋 14/12/2026 «عمول لائحة مستقلة وبعدين اذا بدنا منحطها» (موقع الصندوق): نفس الكشف الاسمي (lawRetroEtat) مجموعاً **سطراً لكل موظف** —
 * [emp_id, name, name_fr, school_id, school, num, months['YYYY-MM',…], gross, emp, sch, total]. لا حساب جديد: مجموع سطور الكشف نفسها ⇒ المجاميع متطابقة.
 */
function lawRetroEtatParEmp(array $et): array {
    $by = [];
    foreach ($et as $x) {
        $id = (int)$x['emp_id'];
        if (!isset($by[$id])) $by[$id] = ['emp_id' => $id, 'name' => $x['name'], 'name_fr' => $x['name_fr'], 'school_id' => $x['school_id'], 'school' => $x['school'], 'num' => $x['num'], 'months' => [], 'gross' => 0, 'emp' => 0, 'sch' => 0, 'total' => 0];
        $by[$id]['months'][$x['ym']] = 1; foreach (['gross', 'emp', 'sch', 'total'] as $k) $by[$id][$k] += (int)$x[$k];
    }
    foreach ($by as &$b) { ksort($b['months']); $b['months'] = array_keys($b['months']); } unset($b);
    return array_values($by);
}

/**
 * 🧾 أرقام ورقة تصريح الضمان الشهري (CNSS 190A) **التكميلية** لشهر — بقوله 12/12: «ورقة جديدة لنفس الشهر»: نفس الورقة معبّأة بفرق الشهر.
 * من نفس سطور البطاقة (lawRetroRows): الفرع 1 مرض وأمومة = عن الموظف + على المدرسة · الفرع 2 نهاية الخدمة · الفرع 3 التعويضات العائلية.
 * يُرجع ['n1','c1','n2','c2','n3','c3'] (عدد الأجراء والاشتراك لكل فرع). الأجور المصرَّحة تُشتقّ بالنموذج كما بالتصريح الأصلي (الاشتراك ÷ النسبة).
 */
function lawRetroCnss190(array $rows, $ym): array {   // $ym: شهر أو لائحة أشهر (خيار «أشهر مع بعض بورقة واحدة»)
    $yms = (array)$ym;
    $o = ['n1' => 0, 'c1' => 0, 'n2' => 0, 'c2' => 0, 'n3' => 0, 'c3' => 0]; $e = [1 => [], 2 => [], 3 => []];
    foreach ($rows as $r) {
        if (empty($r['d']) || !in_array($r['ym'], $yms, true)) continue;
        $v = [1 => (int)($r['d']['cnss'] ?? 0) + (int)($r['d']['s_cnss'] ?? 0), 2 => (int)($r['d']['s_eos'] ?? 0), 3 => (int)($r['d']['s_fam'] ?? 0)];
        foreach ($v as $k => $x) if ($x !== 0) { $o['c' . $k] += $x; $e[$k][$r['emp_id']] = 1; }
        if (($r['type'] ?? '') === 'employe') $o['c1t'] = ($o['c1t'] ?? 0) + $v[1];   // ⚖️ حصّة قانون العمل من فرع المرض (cnssWageFromContrib)
    }
    foreach ($e as $k => $ids) $o['n' . $k] = count($ids);
    return $o;
}

/**
 * 🏛️🧾 سطور ورقة «البيان المالي الفصلي» لصندوق التعويضات **التكميلية** لفصل (بقوله 12/12 «عمول للتنين» ثمّ «صح»: نفس ورقة البيان المالي لنفس الفصل،
 * معبّأة بالفرق فقط). $yms = أشهر الفصل ['YYYY-MM', …]. سطر لكل أستاذ له فرق للصندوق بهذه الأشهر: الراتب السابق = قبل القانون، الحالي = بعده،
 * الأجر الإضافي = فرقه الشهري، المحسوم الشهري = فرقه بأوّل شهر، المحسوم الفصلي (عنه وعلى المدرسة) = مجموع فرق أشهر الفصل، «درجة» = فرق حسم الدرجة.
 * نفس أرقام البطاقة والكشف الاسمي (lawRetroRows) بحقول ورقة الصندوق (eocSheetHtml 'financial').
 */
function lawRetroEocSheetRows(array $rows, array $yms): array {
    $by = [];
    foreach ($rows as $r) {
        if (empty($r['d']) || !in_array($r['ym'], $yms, true)) continue;
        $d = $r['d']; $m = (int)($d['eoc_m'] ?? 0); $g = (int)($d['eoc_g'] ?? 0); $s = (int)($d['s_eoc'] ?? 0);
        if ($m === 0 && $g === 0 && $s === 0) continue;
        $id = (int)$r['emp_id'];
        if (!isset($by[$id])) $by[$id] = ['key' => (string)$id, 'src' => 'auto', 'emp_id' => $id, 'auto' => [], 'ov' => [], 'missing' => [], 'first_ym' => $r['ym'],
            'teacher_no' => (string)$r['caisse'], 'teacher_name' => (string)($r['eoc_name'] ?? $r['name']), 'father_name' => '',
            'previous_salary' => (int)$r['was'], 'current_salary' => (int)$r['became'], 'add_salary' => max(0, (int)$d['gross'] - (int)$d['base']),
            'teacher_m_disc' => $m, 'teacher_q_disc' => 0, 'school_q_disc' => 0, 'discount_half_salary' => 0, 'training_degree' => 0, 'extra_amount' => 0,
            'is_trainee' => 0, 'is_contribution' => 0, 'months' => []];
        elseif (strcmp($r['ym'], $by[$id]['first_ym']) < 0) { $by[$id]['first_ym'] = $r['ym']; $by[$id]['previous_salary'] = (int)$r['was']; $by[$id]['current_salary'] = (int)$r['became']; $by[$id]['add_salary'] = max(0, (int)$d['gross'] - (int)$d['base']); $by[$id]['teacher_m_disc'] = $m; }
        $by[$id]['teacher_q_disc'] += $m; $by[$id]['school_q_disc'] += $s; $by[$id]['training_degree'] += $g; $by[$id]['extra_amount'] += $g; $by[$id]['months'][$r['ym']] = 1;
    }
    foreach ($by as &$b) { ksort($b['months']); $b['remarks'] = 'فرق ' . implode(' + ', array_map(fn($ym) => substr($ym, 5, 2) . '/' . substr($ym, 0, 4), array_keys($b['months']))); unset($b['months'], $b['first_ym']); } unset($b);
    return array_values($by);
}

/**
 * 🧾 أرقام ورقة ر10 (بيان دوري بتأدية الضريبة) **التكميلية** لشهر أو أشهر مختارة — بقوله 12/12: «اتفقنا نعمل شهري وبعدين منختار الأشهر».
 * نفس مفاتيح مجاميع ر10 الأصلية (mofQuarterEmpDataRaw): paid = فرق الرواتب · other = ما لا يخضع منه (حسم الصندوق) · tb = فرق الخاضع ·
 * fd = 0 (التنزيل العائلي أُخذ كاملاً بالتصريح الأصلي) · net = tb · tax = فرق الضريبة · cnt = عدد من لهم فرق. من نفس سطور البطاقة (lawRetroRows).
 */
function lawRetroR10(array $rows, array $yms): array {
    $S = ['paid' => 0, 'trans' => 0, 'fam' => 0, 'other' => 0, 'tb' => 0, 'fd' => 0, 'net' => 0, 'tax' => 0, 'cnt' => 0]; $ids = [];
    foreach ($rows as $r) {
        if (empty($r['d']) || !in_array($r['ym'], $yms, true)) continue;
        $g = (int)($r['d']['gross'] ?? 0); $tb = (int)($r['d']['tax_base'] ?? 0); $tx = (int)($r['d']['tax'] ?? 0);
        if ($tb === 0 && $tx === 0) continue;   // غير خاضع للضريبة بذلك الشهر ⇒ لا يدخل تصريح المالية
        $S['paid'] += $g; $S['other'] += max(0, $g - $tb); $S['tb'] += $tb; $S['net'] += $tb; $S['tax'] += $tx; $ids[$r['emp_id']] = 1;
    }
    $S['cnt'] = count($ids);
    return $S;
}

/**
 * 📅🧾 فرق المفعول الرجعي لكل موظف عن سنة ميلادية — للتصريح السنوي (ر5/ر6/ملف R567) **بخياره فقط**
 * (12/12/2026: «الفرق او المفعول الرجعي بيضل انا خياري» ⇒ كبسة على الورقة السنوية: مشيَّكة = الفرق ينضاف، بلا تشييك = الورقة كما هي).
 * الفرق يُحسب على سنة استحقاقه («بيندفع عن 2026»). من نفس سطور صفحة المفعول الرجعي (lawRetroRows) — لا يكتب شيئاً.
 * يعيد [emp_id => ['base','extraw','fam','trans','other','tb','tax']] بنفس أعمدة المصدر السنوي (mofYearEmpData).
 */
function lawRetroYearAdd(PDO $db, int $fy, ?int $empId = null): array {
    static $memo = []; $ids = activeSchoolIds() ?: allActiveSchoolIdsCached();
    $mk = $fy . '|' . (int)$empId . '|' . implode('-', (array)$ids);
    if (isset($memo[$mk])) return $memo[$mk];
    $out = [];
    foreach (lawRetroRows($db, (array)$ids, null, $empId) as $r) {
        if ((int)substr($r['ym'], 0, 4) !== $fy) continue;
        $o = $out[$r['emp_id']] ?? ['base' => 0, 'extraw' => 0, 'fam' => 0, 'trans' => 0, 'other' => 0, 'tb' => 0, 'tax' => 0];
        if ($r['kind'] === 'salary_m13') continue;   // 🎁 فرق الشهر 13 (تعويض، بلا محسومات) لا يُضاف للتصريح السنوي
        if ($r['kind'] === 'salary') {
            $d = $r['d'] ?? []; if (!$d) continue;
            $o['base'] += (int)$d['base']; $o['extraw'] += (int)$d['gross'] - (int)$d['base']; $o['other'] += (int)$d['eoc']; $o['tb'] += (int)($d['tax_base'] ?? 0); $o['tax'] += (int)$d['tax'];
        } elseif ($r['kind'] === 'transport') $o['trans'] += (int)$r['diff'];
        else $o['fam'] += (int)$r['diff'];
        $out[$r['emp_id']] = $o;
    }
    return $memo[$mk] = $out;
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

<?php
/**
 * ⚖️ تقرير المخالفات والتصحيحات / Rapport de conformité (طلبه 2026-09-04 بعد حادثة أنطوني جبور 110 %):
 * «لازم تعطيني تقرير مساج يطلع عندي بس افتح البرنامج بيقول هيدا الأستاذ مخالف القانون وشو نوع المخالفة
 *  والتصحيح وإذا أنا بوافق أو لا — دايماً يكون في تقرير بهيدا الشي».
 *
 * المبدأ: البرنامج يفحص نفسه عند كل فتح للوحة القيادة (وبصفحة التقرير الدائمة) ويعرض لكل أستاذ:
 *   نوع المخالفة + شرحها بالأرقام + التصحيح المقترح + زرّان: «موافق — صحّح» (ينفّذ التصحيح فوراً)
 *   أو «لا — اتركه» (يُسجَّل قراره ولا يعود يزعجه بهذه المخالفة نفسها؛ يقدر يعيد فتحها من الصفحة).
 * لا يُنفَّذ أي تصحيح بلا موافقته. ما يصحّحه البرنامج ذاتياً (المكرّر الحرفي) يُسجَّل بالتقرير «صُحِّح تلقائياً».
 * القرارات محفوظة بجدول compliance_decisions (يتركّب ذاتياً).
 */

function complianceEnsureTable(PDO $db): void {
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        if (!(function_exists("msaHasTable") && msaHasTable($db, "compliance_decisions")))   /* ⚡ (2026-11-30) لا DDL والجدول موجود (~60ms بكل صفحة) */
        $db->exec("CREATE TABLE IF NOT EXISTS compliance_decisions (
            id INT AUTO_INCREMENT PRIMARY KEY,
            item_key VARCHAR(190) NOT NULL UNIQUE,
            rule_key VARCHAR(40) NOT NULL,
            employee_id INT NULL,
            school_id INT NULL,
            school_year VARCHAR(9) NULL,
            emp_name VARCHAR(160) NULL,
            violation TEXT NULL,
            fix TEXT NULL,
            decision VARCHAR(12) NOT NULL DEFAULT 'pending',
            result TEXT NULL,
            decided_by VARCHAR(80) NULL,
            decided_at DATETIME NULL,
            created_at DATETIME NULL
        ) DEFAULT CHARSET=utf8mb4");
        // بذر: التصحيح التلقائي الذي جرى قبل وجود التقرير (أنطوني جبور 110 % — الشفاء healDuplicatePercent20260904 أطفأ المكرّر):
        // يُستدلّ عليه من القاعدة نفسها = بند نسبة مطفأ له توأم فاعل بنفس الموظف/السنة/النوع/النسبة/النافذة وأقدم منه
        if ((int)$db->query("SELECT COUNT(*) FROM compliance_decisions WHERE rule_key = 'dup_percent' AND decision = 'auto'")->fetchColumn() === 0) {
            $seed = $db->query("SELECT b.employee_id, b.school_year, b.amount, GROUP_CONCAT(b.id ORDER BY b.id) off_ids, MIN(a.id) kept,
                                       (SELECT CONCAT_WS(' ', first_name_ar, NULLIF(father_name_ar,''), last_name_ar) FROM employees e WHERE e.id = b.employee_id) nm
                                FROM employee_bonuses b JOIN employee_bonuses a ON a.employee_id = b.employee_id AND a.school_year = b.school_year AND a.bonus_type = b.bonus_type
                                     AND a.value_type = 'percent' AND a.amount = b.amount AND a.is_active = 1 AND a.id < b.id
                                     AND COALESCE(a.start_month,0) = COALESCE(b.start_month,0) AND COALESCE(a.end_month,0) = COALESCE(b.end_month,0)
                                WHERE b.is_active = 0 AND b.value_type = 'percent' AND b.school_year IS NOT NULL
                                GROUP BY b.employee_id, b.school_year, b.amount")->fetchAll(PDO::FETCH_ASSOC);
            foreach ($seed as $s) {
                $pct = pctFmt($s['amount']);
                complianceLogAuto($db, 'dup_percent', (int)$s['employee_id'], (string)$s['school_year'], (string)$s['nm'],
                    'بند نسبة ' . $pct . ' % مكرّر فاعل بنفس السنة (#' . $s['off_ids'] . ' مع #' . $s['kept'] . ') فكانت النسبة تُجمع مرّتين (' . $pct . ' % + ' . $pct . ' % = ' . (2 * (float)$s['amount']) . ' %)',
                    'إطفاء المكرّر والإبقاء على الأقدم وإعادة حساب السنة', 'أُطفئ #' . $s['off_ids'] . ' وأُعيد حساب سنة ' . $s['school_year'] . ' (شفاء ذاتي 2026-09-04)');
            }
        }
    } catch (Throwable $e) { /* لا تكسر الصفحة */ }
}

/** تعريف القواعد: مفتاح → [عنوان فرنسي، عنوان عربي، لون] */
function complianceRules(): array {
    return [
        'grade_law'      => ['Échelon ≠ loi',              'الدرجة لا تطابق القانون',                           '#173f6f'],
        'base_scale'     => ['Base ≠ grille',              'أساس الراتب لا يطابق السلسلة عند درجته',             '#173f6f'],
        'pct_law'        => ['Supplément ≠ loi du %',      'الإضافي لا يطابق قانون النسبة (÷1500 × سعر الشهر)', '#173f6f'],
        'dup_percent'    => ['% en double',                'بند نسبة مكرّر (النسبة تتضاعف)',                     '#173f6f'],
        'multi_percent'  => ['Plusieurs %',                'أكثر من نسبة فاعلة بنفس السنة (تُجمع معاً)',          '#0e7490'],
        'add_stale'      => ['Supplément périmé',          'الإضافي بالأشهر لا يطابق بنود ملفه',                  '#0e7490'],
        'ghost_add'      => ['Supplément fantôme',         'إضافي/مكافأة بالأشهر بلا أي بند بملفه',              '#0e7490'],
        'missing_add'    => ['Supplément non appliqué',    'بند إضافي بملفه لكن أشهره بصفر',                     '#0e7490'],
        'pct_nontit'     => ['% hors titulaire',           'نسبة مئوية عند متعاقد أو موظف (للملاك فقط)',          '#0e7490'],
        'bonus_nosy'     => ['Prime sans année',           'بند علاوة بلا سنة دراسية (ينطبق على كل السنين)',      '#0e7490'],
        'net_math'       => ['Net incohérent',             'صافي أو مستحق لا يساوي مكوّناته',                    '#173f6f'],
        'month_stale'    => ['Mois ≠ moteur',              'شهر مخزّن لا يطابق إعادة حسابه بالمحرّك الحيّ اليوم (ملفه أو بنوده أو القانون تغيّر بعد الاحتساب، أو أرقام منقولة من كشف قديم) — الفحص الشامل الدوري', '#173f6f'],
        'tax_stale'      => ['Impôt ≠ loi',                'ضريبة الدخل المخزّنة لا تطابق القانون الحيّ (ملفه أو القانون تغيّر بعد الاحتساب)', '#173f6f'],
        'row_rate0'      => ['Taux = 0',                   'صف راتب بسعر صرف صفر أو فارغ',                        '#0e7490'],
        'left_rows'      => ['Salaires après départ',      'تارك عنده رواتب بعد تركه',                            '#7c3aed'],
        'active_nomonths'=> ['Actif sans salaires',        'موظف فاعل بلا رواتب بسنة مفتوحة',                     '#64748b'],
        'carried_stale'  => ['Reporté avec un ancien salaire', 'منقول للسنة الجديدة براتب مع أنّه لم يُدفَع له شيء بالسنة السابقة (راتب قديم أو من إعداد ملفه)', '#173f6f'],
        'carried_zero'   => ['Reporté à zéro',              'منقول للسنة الجديدة بصفوف صفرية ولم يُدفَع له شيء بالسنة السابقة (ملف قديم بلا رواتب)', '#64748b'],
        'family_ded_off' => ['Abattement familial non accordé', 'متزوج/أرمل بأولاد أو زوج لا يعمل — وتنزيلهم العائلي بالضريبة مطفأ بملفه', '#0e7490'],
        'family_allow_stale' => ['Alloc. familiales ≠ dossier', 'التعويض العائلي المخزّن بالأشهر لا يطابق ملفه (المبلغ / المدّة من←إلى / الفئة: المتعاقد لا يستحقّ)', '#0e7490'],
        'transport_pct'  => ['Transport en %',             'بند تعويض نقل كنسبة ٪ من الأساس (النقل مبلغ لا نسبة) — يضاعف المستحق', '#173f6f'],
        'left_impossible'=> ['Date de départ impossible',  'تاريخ ترك مستحيل (= تاريخ الولادة أو قبل دخول المدرسة) — الموظف يختفي من كل الكشوف ولا يُحسب راتبه', '#173f6f'],
        'eoc_base_only'  => ['Caisse sur la base seule',   'ملاك يتقاضى أجراً إضافياً وصندوق التعويضات يُحسم من الأساس وحده (مفتاح «يشمل الأجر الإضافي» مطفأ بملفه)', '#0e7490'],
        'no_diploma'     => ['Sans diplôme',               'أستاذ ملاك بلا شهادة بملفه (يُفترض قسم ثاني)',        '#64748b'],
        'dupes'          => ['Doublon',                    'موظفان فاعلان بنفس الاسم بنفس المدرسة',               '#64748b'],
        'rate_missing'   => ['Taux manquant',              'شهر بلا سعر صرف مسجّل',                               '#64748b'],
        'cadre_due'      => ['Titularisation d\'office (2 ans)', 'متعاقد أكمل سنتين بالمدرسة — يصير بالملاك حكماً (قراره بلوحة القيادة/فتح السنة)', '#6d28d9'],
    ];
}

function complianceScopeKey(): string {
    $ids = function_exists('activeSchoolIds') ? activeSchoolIds() : [];
    return $ids ? implode(',', array_map('intval', $ids)) : 'all';
}

function complianceYear(): string {
    $sy = activeSchoolYear();
    if ($sy === 'all' || !preg_match('/^\d{4}-\d{4}$/', (string)$sy)) $sy = currentSchoolYear();
    return $sy;
}

function complianceEmpName(array $e): string {
    $n = empFullNameAr($e);
    return $n !== '' ? $n : ('#' . (int)($e['id'] ?? 0));
}

function complianceMonthLabel(int $m, int $y): string {
    static $ar = [1=>'كانون الثاني',2=>'شباط',3=>'آذار',4=>'نيسان',5=>'أيار',6=>'حزيران',7=>'تموز',8=>'آب',9=>'أيلول',10=>'تشرين الأول',11=>'تشرين الثاني',12=>'كانون الأول'];
    return ($ar[$m] ?? $m) . ' ' . $y;
}

function complianceFmt($v): string { return number_format((float)$v, 0, '.', ','); }

/**
 * النسبة المئوية الفاعلة لشهر معيّن من بنود الموظف (مع النوافذ الشهرية) — نفس منطق المحرّك.
 */
function compliancePercentForMonth(array $rows, int $month): float {
    $pct = 0.0;
    foreach ($rows as $r) {
        $s = $r['start_month']; $e = $r['end_month'];
        if ($s !== null && $e !== null) {
            $s = (int)$s; $e = (int)$e;
            if ($s <= $e) { if ($month < $s || $month > $e) continue; }
            else { if ($month < $s && $month > $e) continue; }
        }
        $pct += (float)$r['amount'];
    }
    return $pct;
}

/**
 * يبني كل بنود التقرير للنطاق الحالي (المدارس المختارة) والسنة المعروضة.
 * كل بند: key, rule, emp_id, emp_name, school_id, school_name, sy, violation, fix, auto (تصحيح آلي متاح؟), link, data
 */
function complianceItems(PDO $db, string $sy): array {
    if (function_exists('healNetExact_20261115')) healNetExact_20261115();
    require_once __DIR__ . '/payroll_calculator.php'; // salaryEngineAllowed (tax_stale/active_nomonths) — لازم بالـCLI أيضاً
    $items = [];
    $sc = schoolScopeSql('e.school_id');
    $schools = [];
    foreach ($db->query("SELECT id, name_ar, name_fr FROM schools")->fetchAll(PDO::FETCH_ASSOC) as $s) $schools[(int)$s['id']] = $s['name_ar'] ?: $s['name_fr'];
    [$yf, $yp] = yearEmploymentFilter($sy, 'e.');
    $nm = "CONCAT_WS(' ', COALESCE(NULLIF(e.first_name_ar,''),e.first_name_fr), NULLIF(e.father_name_ar,''), COALESCE(NULLIF(e.last_name_ar,''),e.last_name_fr))";
    $add = function (string $rule, array $e, string $violation, string $fix, bool $auto, array $data = [], string $keySuffix = '') use (&$items, $schools, $sy) {
        $eid = (int)($e['id'] ?? 0);
        $items[] = [
            'key' => $rule . '|' . $eid . '|' . $sy . ($keySuffix !== '' ? '|' . $keySuffix : ''),
            'rule' => $rule, 'emp_id' => $eid, 'emp_name' => $eid ? complianceEmpName($e) : '—',
            'school_id' => (int)($e['school_id'] ?? 0), 'school_name' => $schools[(int)($e['school_id'] ?? 0)] ?? '',
            'sy' => $sy, 'violation' => $violation, 'fix' => $fix, 'auto' => $auto,
            'link' => $eid ? (BASE_URL . 'pages/employees.php?action=edit&id=' . $eid) : '',
            'data' => $data,
        ];
    };
    $q = function (string $sql, array $p = []) use ($db) { $st = $db->prepare($sql); $st->execute($p); return $st->fetchAll(PDO::FETCH_ASSOC); };
    [$y1, $y2] = schoolYearToYears($sy);
    $prevSy = ($y1 - 1) . '-' . $y1;

    // ── 1) الدرجة ≠ القانون (الملاك) ──
    try {
        $ids = activeSchoolIds();
        foreach (lawConsistencyCheck($ids ?: null, $sy) as $r) {
            if ($r['ok']) continue;
            if (gradesUserAdjusted((int)$r['id'])) continue; // 🏆 درجات عدّلها المستخدم بيده = قراره، ليست مخالفة (2026-09-12)
            $e = ['id' => $r['id'], 'first_name_ar' => $r['name_ar'], 'last_name_ar' => '', 'first_name_fr' => $r['name_fr'], 'last_name_fr' => '', 'school_id' => $r['school_id']];
            if ($r['err'] !== null) {
                $add('grade_law', $e, 'تعذّر حساب درجته من القانون: ' . $r['err'], 'أكمل بملفه الشهادة وتاريخ الدخول وتاريخ الملاك ثم أعد الفحص', false);
            } else {
                $add('grade_law', $e,
                    'الدرجة بملفه ' . nfc($r['stored'], 1, true) . ' والقانون (شهادته + تاريخ دخوله + ملاكه + تدرّج كل سنتين + استثنائية) يعطي ' . nfc($r['law'], 1, true) . ' — فرق ' . nfc($r['gap'], 1, true),
                    'ضبط درجته على القانون (' . nfc($r['law'], 1, true) . ') وإعادة بناء سلسلة درجاته وإعادة حساب رواتب سنة ' . $sy,
                    true, ['law' => $r['law'], 'stored' => $r['stored']]);
            }
        }
    } catch (Throwable $ex) {}

    // ── 2) أساس الراتب ≠ السلسلة عند الدرجة (الملاك، الدرجة الكاملة) ──
    foreach ($q("SELECT e.*, ms.month, ms.year, ms.base_plus_echelon_lbp bpe, ms.grade_at_month g, sc.new_salary_2017 scale_base
        FROM monthly_salaries ms JOIN employees e ON e.id = ms.employee_id
        JOIN salary_scale_2017 sc ON sc.version_id = " . (int)scaleVersionIdAsOf() . " AND sc.grade = FLOOR(ms.grade_at_month)
        WHERE e.is_deleted = 0 AND e.employee_type = 'enseignant_titulaire' AND ms.school_year = ? AND ms.grade_at_month IS NOT NULL
          AND ms.base_plus_echelon_lbp <> sc.new_salary_2017" . $sc . "
          AND NOT (e.last_name_ar LIKE '%حليحل%' AND e.first_name_ar IN ('ريتا','ماريا') AND e.father_name_ar IN ('مارون','الياس')) /* استثناء موثّق: كشفه بالمليم (سلفة) 2026-08-27 */
        GROUP BY ms.employee_id ORDER BY ms.year, ms.month", [$sy]) as $r) {
        $add('base_scale', $r,
            'بشهر ' . complianceMonthLabel((int)$r['month'], (int)$r['year']) . ' أساسه بعد التدرّج ' . complianceFmt($r['bpe']) . ' ل.ل والسلسلة عند الدرجة ' . nfc((float)$r['g'], 1, true) . ' تعطي ' . complianceFmt($r['scale_base']),
            'إعادة حساب رواتب سنة ' . $sy . ' من السلسلة القانونية', true);
    }

    // ── 3) قانون النسبة: الإضافي المخزّن ≠ floor(floor(bpe÷1500)×%) × سعر الشهر (داون للمليون) ──
    $pctEmps = $q("SELECT e.*, b.employee_id bid FROM employees e JOIN (SELECT DISTINCT employee_id FROM employee_bonuses WHERE is_active = 1 AND bonus_type = 'prime_fixe' AND value_type = 'percent' AND (school_year IS NULL OR school_year = ?)) b ON b.employee_id = e.id
        WHERE e.is_deleted = 0" . $sc . $yf, array_merge([$sy], $yp));
    $official = officialUsdRate();
    foreach ($pctEmps as $e) {
        $eid = (int)$e['id'];
        $brows = $q("SELECT * FROM employee_bonuses WHERE employee_id = ? AND is_active = 1 AND bonus_type = 'prime_fixe' AND (school_year IS NULL OR school_year = ?)", [$eid, $sy]);
        $pctRows = array_values(array_filter($brows, fn($b) => $b['value_type'] === 'percent'));
        $amtRows = array_values(array_filter($brows, fn($b) => $b['value_type'] !== 'percent'));
        if (array_filter($amtRows, fn($b) => ($b['currency'] ?? 'LBP') === 'USD')) continue; // مبالغ بالدولار — خارج هذا الفحص
        $months = $q("SELECT month, year, base_plus_echelon_lbp bpe, exchange_rate rate, prime_fixe_lbp prime FROM monthly_salaries WHERE employee_id = ? AND school_year = ? AND is_calculated = 1 AND COALESCE(is_indemnity_month,0) = 0 ORDER BY year, month", [$eid, $sy]);
        foreach ($months as $m) {
            $mo = (int)$m['month'];
            $pct = compliancePercentForMonth($pctRows, $mo);
            $rate = (float)$m['rate'];
            if ($rate <= 0) continue;
            $exp = $pct > 0 ? bonusPercentLbp($pct, (float)$m['bpe'], $rate) : 0.0;
            foreach ($amtRows as $b) {
                $s = $b['start_month']; $en = $b['end_month'];
                if ($s !== null && $en !== null) { $s = (int)$s; $en = (int)$en; if ($s <= $en) { if ($mo < $s || $mo > $en) continue; } else { if ($mo < $s && $mo > $en) continue; } }
                $exp += (float)$b['amount'];
            }
            if (abs($exp - (float)$m['prime']) > 1) {
                $add('pct_law', $e,
                    'بشهر ' . complianceMonthLabel($mo, (int)$m['year']) . ' الإضافي المخزّن ' . complianceFmt($m['prime']) . ' ل.ل — والقانون (نسبة ' . nfc($pct, 2, true) . ' % من ' . complianceFmt($m['bpe']) . ' ÷ ' . complianceFmt($official) . ' × سعر الشهر ' . complianceFmt($rate) . ') يعطي ' . complianceFmt($exp),
                    'إعادة حساب رواتب سنة ' . $sy . ' بقانون النسبة', true);
                break;
            }
        }
    }

    // ── 4) أكثر من نسبة فاعلة بنفس السنة بلا نافذة (تُجمع) ──
    foreach ($q("SELECT e.*, GROUP_CONCAT(b.id ORDER BY b.id) ids, GROUP_CONCAT(b.amount ORDER BY b.id) amts FROM employee_bonuses b JOIN employees e ON e.id = b.employee_id
        WHERE e.is_deleted = 0 AND b.is_active = 1 AND b.value_type = 'percent' AND b.bonus_type = 'prime_fixe' AND b.start_month IS NULL AND b.school_year = ?" . $sc . "
        GROUP BY b.employee_id HAVING COUNT(*) > 1", [$sy]) as $r) {
        $ids = explode(',', $r['ids']); $amts = explode(',', $r['amts']);
        $lbl = implode(' % + ', array_map(fn($a) => rtrim(rtrim($a, '0'), '.'), $amts)) . ' %';
        $add('multi_percent', $r, 'عنده بنود نسبة فاعلة معاً بسنة ' . $sy . ': ' . $lbl . ' — المحرّك يجمعها فتصير ' . nfc(array_sum(array_map('floatval', $amts)), 2, true) . ' %',
            'الإبقاء على الأحدث (' . rtrim(rtrim(end($amts), '0'), '.') . ' %) وإطفاء الأقدم وإعادة حساب سنة ' . $sy, true, ['keep' => (int)end($ids), 'off' => array_map('intval', array_slice($ids, 0, -1))]);
    }

    // ── 5) الإضافي بالأشهر ≠ مجموع بنوده الثابتة بالليرة (لمن لا نسبة ولا دولار ولا نافذة) ──
    foreach ($q("SELECT e.*, ms.month, ms.year, ms.prime_fixe_lbp stored, t.s expected FROM employees e
        JOIN monthly_salaries ms ON ms.employee_id = e.id AND ms.school_year = ? AND ms.is_calculated = 1 AND COALESCE(ms.is_indemnity_month,0) = 0
        JOIN (SELECT employee_id, SUM(amount) s FROM employee_bonuses WHERE is_active = 1 AND bonus_type = 'prime_fixe' AND school_year = ? AND value_type = 'amount' AND currency = 'LBP' AND start_month IS NULL GROUP BY employee_id) t ON t.employee_id = e.id
        WHERE e.is_deleted = 0" . $sc . "
          AND NOT EXISTS (SELECT 1 FROM employee_bonuses b WHERE b.employee_id = e.id AND b.is_active = 1 AND b.bonus_type = 'prime_fixe' AND (b.school_year IS NULL OR b.school_year = ?) AND (b.value_type = 'percent' OR b.currency = 'USD' OR b.start_month IS NOT NULL))
          AND ms.prime_fixe_lbp <> t.s" . $yf . "
        GROUP BY e.id ORDER BY ms.year, ms.month", array_merge([$sy, $sy, $sy], $yp)) as $r) {
        $add('add_stale', $r, 'بشهر ' . complianceMonthLabel((int)$r['month'], (int)$r['year']) . ' الإضافي المخزّن ' . complianceFmt($r['stored']) . ' ل.ل وبند ملفه ' . complianceFmt($r['expected']) . ' ل.ل',
            'إعادة حساب رواتب سنة ' . $sy . ' من بنود ملفه', true);
    }

    // ── 6) إضافي/مكافأة بالأشهر بلا أي بند بملفه ──
    foreach ($q("SELECT e.*, SUM(ms.prime_fixe_lbp + ms.aide_complementaire_lbp) tot, COUNT(*) n FROM monthly_salaries ms JOIN employees e ON e.id = ms.employee_id
        WHERE e.is_deleted = 0 AND ms.school_year = ? AND (ms.prime_fixe_lbp > 0 OR ms.aide_complementaire_lbp > 0)" . $sc . "
          AND NOT EXISTS (SELECT 1 FROM employee_bonuses b WHERE b.employee_id = ms.employee_id AND b.bonus_type IN ('prime_fixe','aide_complementaire') AND (b.school_year IS NULL OR b.school_year = ms.school_year))
        GROUP BY ms.employee_id", [$sy]) as $r) {
        $add('ghost_add', $r, 'أشهره (' . (int)$r['n'] . ') فيها إضافي/مكافأة مجموعها ' . complianceFmt($r['tot']) . ' ل.ل بلا أي بند بملفه (رقم عالق)',
            'إعادة حساب سنة ' . $sy . ' من ملفه (يصير الإضافي صفراً) — أو أدخل له بند الإضافي بملفه ثم ارفض هذا التصحيح', true);
    }

    // ── 7) بند إضافي فاعل لكن أشهره بصفر ──
    foreach ($q("SELECT e.* FROM employees e
        WHERE e.is_deleted = 0" . $sc . $yf . " AND EXISTS (SELECT 1 FROM employee_bonuses b WHERE b.employee_id = e.id AND b.is_active = 1 AND b.amount > 0 AND b.bonus_type IN ('prime_fixe','aide_complementaire') AND b.school_year = ? AND b.start_month IS NULL)
          AND EXISTS (SELECT 1 FROM monthly_salaries ms WHERE ms.employee_id = e.id AND ms.school_year = ?)
          AND NOT EXISTS (SELECT 1 FROM monthly_salaries ms WHERE ms.employee_id = e.id AND ms.school_year = ? AND (ms.prime_fixe_lbp > 0 OR ms.aide_complementaire_lbp > 0))", array_merge($yp, [$sy, $sy, $sy])) as $r) {
        $add('missing_add', $r, 'بملفه بند إضافي/مكافأة فاعل لسنة ' . $sy . ' لكن كل أشهره المخزّنة بصفر (لم يُطبَّق)', 'إعادة حساب سنة ' . $sy . ' من ملفه', true);
    }

    // ── 8) نسبة عند غير الملاك ──
    foreach ($q("SELECT e.*, GROUP_CONCAT(b.id) ids, GROUP_CONCAT(b.amount) amts FROM employee_bonuses b JOIN employees e ON e.id = b.employee_id
        WHERE e.is_deleted = 0 AND e.employee_type <> 'enseignant_titulaire' AND (e.contract_from_sy IS NULL OR e.contract_from_sy <= ?) AND b.is_active = 1 AND b.value_type = 'percent' AND (b.school_year IS NULL OR b.school_year = ?)" . $sc . " GROUP BY e.id", [$sy, $sy]) as $r) {
        $add('pct_nontit', $r, 'عنده بند نسبة (' . str_replace(',', ' % / ', rtrim($r['amts'], '0')) . ' %) وهو ' . ($r['employee_type'] === 'employe' ? 'موظف إداري' : 'متعاقد') . ' — قانون النسبة للملاك فقط',
            'إطفاء بند النسبة وإعادة حساب سنة ' . $sy . ' (وإدخال مبلغه الثابت بملفه إن لزم)', true, ['off' => array_map('intval', explode(',', $r['ids']))]);
    }

    // ── 9) بند بلا سنة دراسية ──
    foreach ($q("SELECT e.*, GROUP_CONCAT(b.id) ids, COUNT(*) n FROM employee_bonuses b JOIN employees e ON e.id = b.employee_id
        WHERE e.is_deleted = 0 AND b.is_active = 1 AND b.school_year IS NULL" . $sc . " GROUP BY e.id") as $r) {
        $add('bonus_nosy', $r, 'عنده ' . (int)$r['n'] . ' بند علاوة بلا سنة دراسية — ينطبق على كل السنين (خطر تكرار)', 'تثبيت هذه البنود على سنة ' . $sy, true, ['ids' => array_map('intval', explode(',', $r['ids']))]);
    }

    // ── 10) تارك عنده رواتب بعد تركه (بنفس السنة — كل شهر يبدأ بعد تاريخ الترك؛ 27/11/2026 أُلغي شهر السماح) ──
    $ldAll = leftDateSql('e.'); // 🚪 الترك من الكل فقط (2026-09-18)
    foreach ($q("SELECT e.*, $ldAll ld,
            COUNT(*) n, SUM(ms.net_salary_lbp) net, MIN(ms.year*100+ms.month) m1, MAX(ms.year*100+ms.month) m2
        FROM employees e JOIN monthly_salaries ms ON ms.employee_id = e.id AND ms.school_year = ?
        WHERE e.is_deleted = 0" . $sc . " AND $ldAll < '9999-12-31'
          AND STR_TO_DATE(CONCAT(ms.year,'-',ms.month,'-01'),'%Y-%m-%d') > $ldAll   /* ⚖️ 27/11/2026 (المدير، للمرّة الثانية: «من تاريخ الترك ببطّل في راتب»): أيّ شهر يبدأ بعد تاريخ الترك — كان يُسمَح بشهر إضافي (+1) فبقي لكل تارك شهر بعد تركه */
        GROUP BY e.id", [$sy]) as $r) {
        $m1 = (int)$r['m1']; $m2 = (int)$r['m2'];
        $add('left_rows', $r, 'ترك بتاريخ ' . formatDate($r['ld']) . ' وعنده ' . (int)$r['n'] . ' أشهر مخزّنة بعد تركه (' . complianceMonthLabel($m1 % 100, intdiv($m1, 100)) . ' → ' . complianceMonthLabel($m2 % 100, intdiv($m2, 100)) . ') مجموع صافيها ' . complianceFmt($r['net']) . ' ل.ل',
            'حذف هذه الأشهر الـ' . (int)$r['n'] . ' (قاعدة التارك: يبقى حتى شهر تركه) — أو أبقِها إن كان استمراره بقرارك', true, ['ld' => $r['ld']]);
    }

    // ── 11) صافي/مستحق لا يساوي مكوّناته ──
    foreach ($q("SELECT e.*, ms.month, ms.year, ms.base_plus_echelon_lbp bpe, ms.extra_lbp ex, ms.prime_fixe_lbp pf, ms.aide_complementaire_lbp ac, ms.total_retenues_lbp ret, ms.net_salary_lbp net, ms.transport_lbp tr, COALESCE(ms.family_allowance_lbp,0) fam, ms.total_due_lbp due,
            (SELECT COUNT(*) FROM monthly_salaries p WHERE p.employee_id = e.id AND p.school_year = ? AND p.month = ms.month) prev_has
        FROM monthly_salaries ms JOIN employees e ON e.id = ms.employee_id
        WHERE e.is_deleted = 0 AND ms.school_year = ?" . $sc . " AND (
              ((ms.base_plus_echelon_lbp + ms.extra_lbp + ms.prime_fixe_lbp + ms.aide_complementaire_lbp) - ms.total_retenues_lbp - ms.net_salary_lbp) NOT BETWEEN -1 AND 1 /* الصافي بالليرة كما هو (قراره 2026-11-15) */
           OR ABS(ms.net_salary_lbp + ms.transport_lbp + COALESCE(ms.family_allowance_lbp,0) - ms.total_due_lbp) > 1)
        ORDER BY e.id, ms.year, ms.month", [$prevSy, $sy]) as $r) {
        $mo = (int)$r['month']; $yr = (int)$r['year'];
        $gross = (float)$r['bpe'] + (float)$r['ex'] + (float)$r['pf'] + (float)$r['ac'];
        $del = ((int)$r['prev_has'] === 0 && $sy >= '2026-2027');
        $add('net_math', $r,
            'بشهر ' . complianceMonthLabel($mo, $yr) . ': الإجمالي ' . complianceFmt($gross) . ' − المحسومات ' . complianceFmt($r['ret']) . ' ≠ الصافي ' . complianceFmt($r['net']) . ' (المستحق ' . complianceFmt($r['due']) . ')',
            $del ? 'حذف صف ' . complianceMonthLabel($mo, $yr) . ' (لا يوجد له هذا الشهر بسنة ' . $prevSy . ' — عقده لا يشمله)' : 'إعادة حساب شهر ' . complianceMonthLabel($mo, $yr) . ' من ملفه',
            true, ['month' => $mo, 'year' => $yr, 'delete' => $del], $yr . '-' . $mo);
    }

    // ── 11ب) الضريبة المخزّنة ≠ القانون الحيّ (2026-09-10 «ما بدي ضل أعمل أنا تست» — جوزيف حليحل بقيت ضريبته
    //  بالمعادلة القديمة بعد نشر قانون التقاسم): لكل موظف مسموح للمحرّك، كل شهر حقيقي مخزّن تُعاد ضريبته من وعائه
    //  المخزّن بالقانون الحيّ وإعدادات ملفه الحالية (expectedMonthlyTax = مسار المحرّك نفسه) — فرق > 1 ⇒ بند واحد له.
    //  المنقولون بأساس مخزّن مستثنون (recalcEmployeeYear لا يلمس محسوماتهم المخزّنة).
    $txEmps = $q("SELECT DISTINCT e.* FROM employees e JOIN monthly_salaries ms ON ms.employee_id = e.id AND ms.school_year = ?
        WHERE e.is_deleted = 0 AND COALESCE(e.tax_subject,1) = 1" . $sc . "
          AND (ms.base_plus_echelon_lbp > 0 OR ms.net_salary_lbp > 0 OR ms.total_due_lbp > 0) ORDER BY e.school_id, e.id", [$sy]);
    $txRows = $db->prepare("SELECT month, year, taxable_base_lbp, income_tax_lbp FROM monthly_salaries WHERE employee_id = ? AND school_year = ?
        AND (base_plus_echelon_lbp > 0 OR net_salary_lbp > 0 OR total_due_lbp > 0) ORDER BY year, month");
    foreach ($txEmps as $r) {
        if (!salaryEngineAllowed($r, $db)) continue;
        $txRows->execute([(int)$r['id'], $sy]);
        $bad = []; $stored = null; $law = null;
        foreach ($txRows->fetchAll(PDO::FETCH_ASSOC) as $mrow) {
            $exp = expectedMonthlyTax($r, (float)$mrow['taxable_base_lbp'], (int)$mrow['month'], (int)$mrow['year'], $db);
            if (abs((int)$mrow['income_tax_lbp'] - $exp) > 1) {
                $bad[] = complianceMonthLabel((int)$mrow['month'], (int)$mrow['year']);
                if ($stored === null) { $stored = (int)$mrow['income_tax_lbp']; $law = $exp; }
            }
        }
        if (!$bad) continue;
        $add('tax_stale', $r,
            'ضريبة ' . count($bad) . ' شهراً مخزّنة بغير القانون الحيّ (' . implode('، ', array_slice($bad, 0, 4)) . (count($bad) > 4 ? '…' : '') . '): مثلاً ' . complianceFmt($stored) . ' والقانون بإعدادات ملفه الحالية ' . complianceFmt($law) . ' (فرق ' . complianceFmt($law - $stored) . ' شهرياً) — ملفه أو القانون تغيّر بعد الاحتساب',
            'إعادة حساب سنة ' . $sy . ' بالقانون الحيّ', true, ['months' => count($bad), 'stored' => $stored, 'law' => $law]);
    }

    // ── 11ج) 🔎 الفحص الشامل الدوري (2026-09-21 «ما عندك طريقة تكتشف الأخطاء دفعة واحدة؟»): كل شهر مخزّن ≠ إعادة حسابه بالمحرّك الحيّ
    //  (monthStaleScanStep بالترويسة على دفعات — النتائج بجدول month_stale_findings). بند واحد للموظف بالسنة بانتظار قراره؛ لا تصحيح جماعي.
    try {
        ensureMonthStaleTable();
        $msLbl = monthStaleFields();
        $msSt = json_decode((string)getSetting('month_stale_scan', ''), true) ?: [];
        $msWhen = !empty($msSt['done_at']) ? date('Y-m-d H:i', (int)$msSt['done_at']) : 'لم تكتمل جولة بعد';
        foreach ($q("SELECT e.*, f.months ms_months, f.fields ms_fields, f.sample ms_sample, f.found_at ms_found
            FROM month_stale_findings f JOIN employees e ON e.id = f.employee_id
            WHERE f.school_year = ? AND e.is_deleted = 0" . $sc . " ORDER BY e.school_id, e.id", [$sy]) as $r) {
            $flds = json_decode((string)$r['ms_fields'], true) ?: []; $smp = json_decode((string)$r['ms_sample'], true) ?: [];
            $core = array_values(array_filter(array_keys($flds), fn($f) => !in_array($f, ['total_retenues_lbp', 'net_salary_lbp', 'total_due_lbp'], true)));
            $names = array_map(fn($f) => $msLbl[$f] ?? $f, $core ?: array_keys($flds));
            $ex = $smp ? (' — مثلاً ' . ($msLbl[$smp['f']] ?? $smp['f']) . ' ' . complianceMonthLabel((int)$smp['m'], (int)$smp['y']) . ': مخزّن ' . complianceFmt($smp['stored']) . ' / المحرّك اليوم ' . complianceFmt($smp['live'])) : '';
            $add('month_stale', $r,
                (int)$r['ms_months'] . ' شهراً مخزّناً لا يطابق المحرّك الحيّ (' . implode('، ', array_slice($names, 0, 5)) . (count($names) > 5 ? '…' : '') . ')' . $ex . ' — آخر جولة فحص: ' . $msWhen,
                'إعادة حساب سنة ' . $sy . ' بالمحرّك الحيّ (إذا كانت الأرقام القديمة مقصودة اضغط «لا — اتركه»)', true,
                ['months' => (int)$r['ms_months'], 'fields' => $flds, 'sample' => $smp]);
        }
    } catch (Throwable $ex) {}

    // ── 12) صف بسعر صرف صفر (لغير التاركين) ──
    foreach ($q("SELECT e.*, ms.month, ms.year FROM monthly_salaries ms JOIN employees e ON e.id = ms.employee_id
        WHERE e.is_deleted = 0 AND ms.school_year = ? AND COALESCE(ms.exchange_rate,0) <= 0" . $sc . "
          AND $ldAll = '9999-12-31'
        GROUP BY e.id ORDER BY ms.year, ms.month", [$sy]) as $r) {
        $add('row_rate0', $r, 'صف ' . complianceMonthLabel((int)$r['month'], (int)$r['year']) . ' مخزّن بسعر صرف صفر أو فارغ (الدولار فيه غلط)', 'إعادة حساب سنة ' . $sy . ' بأسعار الصرف المسجّلة', true);
    }

    // ── 13) موظف فاعل بلا رواتب بسنة مفتوحة لمدرسته ──
    foreach ($q("SELECT e.* FROM employees e
        WHERE e.is_deleted = 0 AND e.status = 'actif'" . $sc . $yf . "
          AND $ldAll = '9999-12-31'
          AND NOT EXISTS (SELECT 1 FROM monthly_salaries ms WHERE ms.employee_id = e.id AND ms.school_year = ?)
          AND EXISTS (SELECT 1 FROM monthly_salaries m2 JOIN employees e2 ON e2.id = m2.employee_id WHERE e2.school_id = e.school_id AND m2.school_year = ?)
        ORDER BY e.school_id, e.id", array_merge($yp, [$sy, $sy])) as $r) {
        $hasCfg = salaryEngineAllowed($r, $db) && (($r['employee_type'] === 'enseignant_titulaire') || (float)$r['base_salary_usd'] > 0 || (float)$r['contract_salary_lbp'] > 0 || isLaborLawSalary($r) || salaryYearPayable((int)$r['id'], $sy, $db));
        $add('active_nomonths', $r, 'فاعل بملفه ولا راتب مخزّناً له بسنة ' . $sy . ' مع أنّ مدرسته سنتها مفتوحة',
            $hasCfg ? 'احتساب رواتب سنة ' . $sy . ' من ملفه' : 'أدخل إعداد راتبه (الأساس/العقد أو علاوة/نقل) بملفه أو تاريخ تركه — لا يُحتسب بلا إعداد', $hasCfg);
    }

    // ── 13أ) منقول للسنة الجديدة بلا راتب بالسنة السابقة (2026-09-14 «يكونوا أساتذة نفس السنة مش أساتذة كل البرنامج») ──
    //  فتح السنة كان ينسخ كل «فاعل» بلا تاريخ ترك: 229 موظفاً بـ2026-2027 لم يُدفَع لهم شيء بـ2025-2026 (41 منهم براتب قديم نُقل كما هو).
    //  القاعدة (للسنة الحالية/المفتوحة فقط، ومدرسته لها رواتب فعلية بالسنة السابقة): له صفوف بالسنة، لا راتب فعلي بالسنة السابقة،
    //  دخوله قبل بدايتها (ليس جديداً). التصحيح بقراره: حذف صفوفه بهذه السنة (ملفه يبقى). الصفري بالجملة، وذو الراتب واحداً واحداً.
    if (strcmp($sy, currentSchoolYear()) >= 0) {
        $nzC = '(m.base_plus_echelon_lbp > 0 OR m.net_salary_lbp > 0 OR m.total_due_lbp > 0)';
        foreach ($q("SELECT e.*, (SELECT COUNT(*) FROM monthly_salaries m WHERE m.employee_id = e.id AND m.school_year = ?) n_rows,
                (SELECT MAX(m.net_salary_lbp) FROM monthly_salaries m WHERE m.employee_id = e.id AND m.school_year = ?) net_max,
                (SELECT MAX(m.school_year) FROM monthly_salaries m WHERE m.employee_id = e.id AND m.school_year < ? AND $nzC) last_paid
            FROM employees e
            WHERE e.is_deleted = 0" . $sc . "
              AND EXISTS (SELECT 1 FROM monthly_salaries m WHERE m.employee_id = e.id AND m.school_year = ?)
              AND NOT EXISTS (SELECT 1 FROM monthly_salaries m WHERE m.employee_id = e.id AND m.school_year = ? AND $nzC)
              AND (e.hire_date IS NULL OR e.hire_date < ?)
              AND EXISTS (SELECT 1 FROM monthly_salaries m JOIN employees e2 ON e2.id = m.employee_id WHERE e2.school_id = e.school_id AND m.school_year = ? AND $nzC)
            ORDER BY e.school_id, (net_max > 0) DESC, e.id", [$sy, $sy, $prevSy, $sy, $prevSy, ($y1 - 1) . '-10-01', $prevSy]) as $r) {
            $stale = (float)$r['net_max'] > 0;
            $why = 'لم يُدفَع له شيء بسنة ' . $prevSy . ' (' . ($r['last_paid'] ? 'آخر راتب فعلي ' . $r['last_paid'] : 'لا راتب بأي سنة') . ') ومع ذلك نُقل لـ' . $sy
                 . ' بـ' . (int)$r['n_rows'] . ' أشهر ' . ($stale ? 'صافيها حتى ' . complianceFmt($r['net_max']) . ' ل.ل شهرياً' : 'صفرية');
            $add($stale ? 'carried_stale' : 'carried_zero', $r, $why,
                'حذف أشهره الـ' . (int)$r['n_rows'] . ' بسنة ' . $sy . ' (ملفه يبقى؛ إن عاد يُدخَل من الإكسل أو فتح السنة)', true, ['n' => (int)$r['n_rows'], 'net_max' => (float)$r['net_max']]);
        }
    }

    // ── 13ب) متزوج/أرمل وتنزيله العائلي مطفأ (2026-09-10 جورج العموري «الزوجة لا تعمل وعندو ولدين ما حسبلهن التنزيل») ──
    //  الزرّان «زيادة الزوج»/«تنزيل الأولاد» مطفآن افتراضياً (قرار 2026-08-23 لأن الزوج الآخر يأخذهما عادةً عند الأستاذة
    //  المتزوجة) — هنا يظهر كل من ينطبق عليه القانون وزرّه مطفأ، بالفرق السنوي، والقرار بيده: تصحيح (تضوية + إعادة حساب السنة) أو ترك.
    $fdAsOf = preg_match('/^(\d{4})-/', $sy, $mSy) ? ($mSy[1] . '-10-01') : date('Y-m-01');
    foreach ($q("SELECT e.* FROM employees e WHERE e.is_deleted = 0 AND e.status = 'actif' AND COALESCE(e.tax_subject,1) = 1 AND COALESCE(e.apply_family_deduction,1) = 1
          AND (e.social_status LIKE 'marie%' OR e.social_status LIKE 'veuf%' OR e.social_status LIKE 'divorce%')
          AND ((e.social_status LIKE 'marie%' AND COALESCE(e.spouse_works,0) = 0 AND COALESCE(e.grant_spouse_addition,0) = 0)
            OR (e.social_status NOT LIKE '%sans_enfants' AND COALESCE(e.grant_children_addition,0) = 0))" . $sc . $yf . " ORDER BY e.school_id, e.id", $yp) as $r) {
        $isMar = strpos((string)$r['social_status'], 'marie') === 0;
        $spouseOff = $isMar && (int)($r['spouse_works'] ?? 0) === 0 && (int)($r['grant_spouse_addition'] ?? 0) === 0;
        $kidsOff = strpos((string)$r['social_status'], 'sans_enfants') === false && (int)($r['grant_children_addition'] ?? 0) === 0;
        $now = (int)familyDeductionAnnual($r['social_status'], $r['spouse_works'] ?? 0, 1, $fdAsOf, $r['grant_spouse_addition'] ?? 0, $r['grant_children_addition'] ?? 0, (int)$r['id']);
        $full = (int)familyDeductionAnnual($r['social_status'], $r['spouse_works'] ?? 0, 1, $fdAsOf, $spouseOff ? 1 : ($r['grant_spouse_addition'] ?? 0), $kidsOff ? 1 : ($r['grant_children_addition'] ?? 0), (int)$r['id']);
        if ($full <= $now) continue; // لا فرق فعلياً (أولاد فوق 18 مثلاً)
        $what = [];
        if ($spouseOff) $what[] = 'زيادة الزوج/الزوجة (لا يعمل)';
        if ($kidsOff) $what[] = 'تنزيل الأولاد';
        $add('family_ded_off', $r,
            socialStatusLabel($r['social_status'], 'ar') . ' — ' . implode(' + ', $what) . ' مطفأ بملفه: التنزيل السنوي ' . complianceFmt($now) . ' بدل ' . complianceFmt($full) . ' — ينقصه ' . complianceFmt($full - $now) . ' سنوياً (' . complianceFmt(intdiv($full - $now, 12)) . ' شهرياً) من التنزيل، فضريبته أعلى',
            'ضوّي ' . implode(' و', $what) . ' بالحالة العائلية بملفه وأعد حساب سنة ' . $sy . ' — أو اتركه إن كان الزوج الآخر يأخذ التنزيل',
            true, ['spouse' => $spouseOff ? 1 : 0, 'kids' => $kidsOff ? 1 : 0, 'now' => $now, 'full' => $full]);
    }

    // ── 13ج) التعويض العائلي المخزّن ≠ ملفه (2026-09-20 طانيوس طنوس/عبرا «حطّيت تعويضاً عائلياً وما بيّن ببطاقته السنوية») ──
    //  المصدر الواحد familyAllowanceForMonth (المبلغ + الزرّان + المدّة من←إلى + الفئة: المتعاقد لا يستحقّ). المنقول بلا مبلغ بملفه
    //  لا نحكم على مخزّنه القديم؛ وبمبلغ يُحكَم على أشهره من «من شهر» فصاعداً. التصحيح = إعادة حساب السنة (المسار الآمن نفسه).
    try {
        ensureFamilyAllowanceDateColumns();
        $faRows = $db->prepare("SELECT month, year, family_allowance_lbp FROM monthly_salaries WHERE employee_id = ? AND school_year = ? AND COALESCE(is_indemnity_month,0) = 0 ORDER BY year, month");
        foreach ($q("SELECT DISTINCT e.* FROM employees e JOIN monthly_salaries ms ON ms.employee_id = e.id AND ms.school_year = ?
            WHERE e.is_deleted = 0" . $sc . $yf . "
              AND (COALESCE(e.family_allowance_spouse_lbp,0) > 0 OR COALESCE(e.family_allowance_children_lbp,0) > 0 OR ms.family_allowance_lbp > 0
                   OR e.id IN (SELECT employee_id FROM family_allowance_changes))
            ORDER BY e.school_id, e.id", array_merge([$sy], $yp)) as $r) {
            $engine = salaryEngineAllowed($r, $db);
            $hasAmt = familyAllowanceHasAny($r); // 📅💱 مبلغ بملفه أو تغيير شهري (2026-09-24)
            $eligible = familyAllowanceEligible($r);
            if (!$engine && !$hasAmt && $eligible) continue; // منقول بلا مبلغ بملفه: مخزّنه القديم ليس خطأ
            $fromKey = familyAllowanceFromKeyMin($r); // 👫 أبكر «من شهر» بين المدّتين
            $faRows->execute([(int)$r['id'], $sy]);
            $bad = []; $stored = null; $law = null;
            foreach ($faRows->fetchAll(PDO::FETCH_ASSOC) as $mrow) {
                $mk = (int)$mrow['year'] * 12 + (int)$mrow['month'];
                if (!$engine && $eligible && $fromKey !== null && $mk < $fromKey) continue; // ما قبل «من شهر» منقول كما هو
                $exp = familyAllowanceForMonth($r, (int)$mrow['month'], (int)$mrow['year']);
                if ((int)$mrow['family_allowance_lbp'] !== $exp) {
                    $bad[] = complianceMonthLabel((int)$mrow['month'], (int)$mrow['year']);
                    if ($stored === null) { $stored = (int)$mrow['family_allowance_lbp']; $law = $exp; }
                }
            }
            if (!$bad) continue;
            $why = !$eligible ? 'أستاذ متعاقد (قانون المعلمين) لا يستحقّ تعويضاً عائلياً ومخزّن له ' . complianceFmt($stored)
                 : 'التعويض العائلي بـ' . count($bad) . ' شهراً (' . implode('، ', array_slice($bad, 0, 4)) . (count($bad) > 4 ? '…' : '') . ') مخزّن ' . complianceFmt($stored) . ' وملفه يعطي ' . complianceFmt($law)
                   . ' (الزوجة' . ($r['family_allowance_spouse_from'] ? ' من ' . substr((string)$r['family_allowance_spouse_from'], 0, 7) : '') . ($r['family_allowance_spouse_to'] ? ' إلى ' . substr((string)$r['family_allowance_spouse_to'], 0, 7) : '')
                   . ' · الأولاد' . ($r['family_allowance_children_from'] ? ' من ' . substr((string)$r['family_allowance_children_from'], 0, 7) : '') . ($r['family_allowance_children_to'] ? ' إلى ' . substr((string)$r['family_allowance_children_to'], 0, 7) : '') . ')';
            $add('family_allow_stale', $r, $why, 'إعادة حساب سنة ' . $sy . ' فيتطابق كل شهر مع ملفه', true,
                 ['months' => count($bad), 'stored' => $stored, 'law' => $law]);
        }
    } catch (Throwable $e) {}

    // ── 13د) نقل كنسبة ٪ (2026-09-11 عبرا 2026-2027: 23 ملاكاً عندهم «نقل شهري 85٪» بالغلط مع «أجر إضافي 85٪» ⇒ النقل 168م والمستحق مضاعف) ──
    //  تعويض النقل مبلغ دائماً؛ أي بند transport_complement بنسبة = خطأ إدخال، التصحيح = إطفاؤه وإعادة حساب السنة (يجوز «موافق على الكل»).
    foreach ($q("SELECT e.*, b.id bid, b.amount pct, b.start_month bfrom, b.end_month bto FROM employee_bonuses b JOIN employees e ON e.id = b.employee_id AND e.is_deleted = 0
        WHERE b.is_active = 1 AND b.bonus_type = 'transport_complement' AND b.value_type = 'percent' AND b.school_year = ?" . $sc . " ORDER BY e.school_id, e.id", [$sy]) as $r) {
        $add('transport_pct', $r,
            'بند تعويض نقل شهري بنسبة ' . nfc((float)$r['pct'], 2, true) . '٪ من الأساس' . ($r['bfrom'] ? ' (' . monthName((int)$r['bfrom'], 'ar') . ' ← ' . monthName((int)$r['bto'], 'ar') . ')' : '') . ' — النقل مبلغ لا نسبة، وهذا يضيف مبلغاً يساوي الأجر الإضافي كنقل',
            'إطفاء هذا البند وإعادة حساب سنة ' . $sy . ' (الأجر الإضافي بنسبته يبقى)', true, ['bid' => (int)$r['bid']], (string)$r['bid']);
    }

    // ── 13هـ) تاريخ ترك مستحيل (2026-09-12 سامر ابونادر/عبرا: تواريخ تركه الثلاثة = تاريخ ولادته 1984 فاختفى من كل الكشوف ولم يُحسب —
    //  «انتبه بدك تحطّو بكل البرنامج») ── أي تاريخ ترك = تاريخ الولادة أو قبل دخول المدرسة = خطأ إدخال/استيراد؛ التصحيح = مسح ذاك التاريخ
    //  وإعادة حساب السنة (يجوز «موافق على الكل»). كل المدارس، الفاعلون غير المحذوفين.
    // 🚪 (2026-09-18) الأعمدة الأربعة: الكل + الضمان + المالية + الصندوق
    $impossibleSql = implode(' OR ', array_map(fn($c) => "(e.$c IS NOT NULL AND e.$c <> '0000-00-00' AND ((e.birth_date IS NOT NULL AND e.$c = e.birth_date) OR (e.hire_date IS NOT NULL AND e.hire_date <> '0000-00-00' AND e.$c < e.hire_date)))", array_keys(leftDateColumns())));
    foreach ($q("SELECT e.* FROM employees e WHERE e.is_deleted = 0 AND e.status = 'actif'" . $sc . " AND ($impossibleSql) ORDER BY e.school_id, e.id") as $r) {
        $bad = [];
        foreach (leftDateColumns() as $c => $lbl) {
            $v = (string)$r[$c];
            if ($v !== '' && $v !== '0000-00-00' && (($r['birth_date'] && $v === (string)$r['birth_date']) || ($r['hire_date'] && $r['hire_date'] !== '0000-00-00' && $v < (string)$r['hire_date']))) $bad[$c] = $lbl . ' ' . $v;
        }
        if (!$bad) continue;
        // = تاريخ الولادة ⇒ خطأ استيراد أكيد (تصحيح آلي)؛ قبل الدخول فقط ⇒ قد يكون تارك حقيقي بتاريخ دخول غلط ⇒ للمراجعة بلا تصحيح آلي
        $allBirth = $r['birth_date'] && count(array_filter(array_keys($bad), fn($c) => (string)$r[$c] === (string)$r['birth_date'])) === count($bad);
        $add('left_impossible', $r,
            'تاريخ ترك مستحيل: ' . implode('، ', $bad) . ' (ولادته ' . ($r['birth_date'] ?: '—') . '، دخوله ' . ($r['hire_date'] ?: '—') . ') — البرنامج يعتبره تاركاً قبل دخوله فيخفيه من الكشوف',
            $allBirth ? 'مسح تاريخ/تواريخ الترك (= تاريخ ولادته: خطأ استيراد) وإعادة حساب سنة ' . $sy
                      : 'راجع ملفه: إن كان تاركاً فعلاً صحّح تاريخ الدخول أو الترك، وإن كان فاعلاً امسح تاريخ الترك — لا تصحيح آلي',
            $allBirth, ['cols' => array_keys($bad)]);
    }

    // ── 13ج) صندوق التعويضات على الأساس فقط (2026-09-11 مقارنة كشف عبرا: ماريا الياس حليحل — وقبلها إلسي موسى/الياس عطاالله/جومانة طنّوس
    //  صُحّحوا يدوياً) ── ملاك خاضع للصندوق يتقاضى أجراً إضافياً بأشهر السنة ومفتاح «الصندوق يشمل الأجر الإضافي» مطفأ بملفه
    //  (الافتراضي عند إنشاء الملف = مطفأ!) ⇒ يُحسم 6٪ من الأساس وحده وصافيه أعلى من كشوفه. القرار شخصاً بشخص (زرّ تصحيح = تضوية + إعادة حساب).
    foreach ($q("SELECT e.*, m.month, m.year, m.base_plus_echelon_lbp bpe, m.prime_fixe_lbp prime, m.caisse_amount_lbp caisse
        FROM employees e JOIN monthly_salaries m ON m.employee_id = e.id AND m.school_year = ? AND m.prime_fixe_lbp > 0 AND m.caisse_amount_lbp > 0
          AND m.id = (SELECT m2.id FROM monthly_salaries m2 WHERE m2.employee_id = e.id AND m2.school_year = ? AND m2.prime_fixe_lbp > 0 AND m2.caisse_amount_lbp > 0 ORDER BY m2.year DESC, m2.month DESC LIMIT 1)
        WHERE e.is_deleted = 0 AND e.status = 'actif' AND e.employee_type = 'enseignant_titulaire' AND COALESCE(e.eoc_subject,1) = 1 AND COALESCE(e.eoc_includes_extra,0) = 0" . $sc . $yf . "
        ORDER BY e.school_id, e.id", array_merge([$sy, $sy], $yp)) as $r) {
        $now = (int)$r['caisse']; $full = (int)round(((float)$r['bpe'] + (float)$r['prime']) * rateFrac('eoc_employee_rate', (int)$r['month'], (int)$r['year'], 6));
        if ($full <= $now) continue; // الصندوق المخزّن يشمل الإضافي فعلاً (قيم مثبّتة يدوياً) — لا فرق
        $add('eoc_base_only', $r,
            'الصندوق 6٪ بشهر ' . complianceMonthLabel((int)$r['month'], (int)$r['year']) . ' = ' . complianceFmt($now) . ' (على الأساس ' . complianceFmt($r['bpe']) . ' وحده) بينما مع الأجر الإضافي ' . complianceFmt($r['prime']) . ' يكون ' . complianceFmt($full) . ' — صافيه أعلى بنحو ' . complianceFmt($full - $now) . ' شهرياً',
            'ضوّي «الصندوق يشمل الأجر الإضافي» بملفه (تبويب محسومات) وأعد حساب سنة ' . $sy . ' — أو اتركه إن كان مقصوداً لهذه المدرسة',
            true, ['now' => $now, 'full' => $full]);
    }

    // ── 14) ملاك بلا شهادة ──
    foreach ($q("SELECT e.* FROM employees e WHERE e.is_deleted = 0 AND e.employee_type = 'enseignant_titulaire' AND (e.diploma IS NULL OR e.diploma = '')" . $sc . $yf . " ORDER BY e.school_id, e.id", $yp) as $r) {
        $add('no_diploma', $r, 'أستاذ ملاك بلا شهادة بملفه — البرنامج يفترض «قسم ثاني» (درجة دخول 1) فقد تكون درجته وراتبه أقل من حقّه', 'أدخل شهادته بملفه (تُحسب درجته وراتبه تلقائياً)', false);
    }

    // ── 15) مكرّرون ──
    foreach ($q("SELECT e1.*, e2.id id2 FROM employees e1 JOIN employees e2 ON e2.id > e1.id AND e2.school_id = e1.school_id
          AND e2.first_name_ar = e1.first_name_ar AND e2.last_name_ar = e1.last_name_ar AND COALESCE(e2.father_name_ar,'') = COALESCE(e1.father_name_ar,'')
        WHERE e1.is_deleted = 0 AND e2.is_deleted = 0 AND e1.status = 'actif' AND e2.status = 'actif'" . str_replace('e.school_id', 'e1.school_id', $sc)) as $r) {
        $add('dupes', $r, 'موظفان فاعلان بنفس الاسم والشهرة والأب بنفس المدرسة (#' . (int)$r['id'] . ' و#' . (int)$r['id2'] . ')', 'راجع الملفّين وادمجهما أو احذف الزائد من صفحة الموظفين (أو أبقِهما إن كانا شخصين)', false, ['id2' => (int)$r['id2']]);
    }

    // ── 16) شهر بلا سعر صرف (حتى الشهر الحالي فقط) ──
    $nowYM = (int)date('Y') * 100 + (int)date('n');
    foreach ($q("SELECT m.year, m.month FROM (SELECT DISTINCT year, month FROM monthly_salaries WHERE school_year = ?) m
        LEFT JOIN exchange_rates r ON r.year = m.year AND r.month = m.month WHERE r.rate IS NULL ORDER BY m.year, m.month", [$sy]) as $r) {
        if ((int)$r['year'] * 100 + (int)$r['month'] > $nowYM) continue;
        $items[] = ['key' => 'rate_missing|0|' . $sy . '|' . $r['year'] . '-' . $r['month'], 'rule' => 'rate_missing', 'emp_id' => 0, 'emp_name' => '—',
            'school_id' => 0, 'school_name' => '', 'sy' => $sy,
            'violation' => 'شهر ' . complianceMonthLabel((int)$r['month'], (int)$r['year']) . ' بلا سعر صرف مسجّل — الرواتب تستعمل آخر سعر معروف',
            'fix' => 'سجّل سعر الشهر بصفحة أسعار الصرف', 'auto' => false, 'link' => BASE_URL . 'pages/exchange_rates.php', 'data' => []];
    }

    return $items;
}

/** القرارات المسجّلة: key → صف */
function complianceDecisions(PDO $db): array {
    complianceEnsureTable($db);
    $out = [];
    try { $selC_ = function_exists('activeSchoolIds') ? activeSchoolIds() : [];   // 🏫 (2026-11-14) السجلّ يتبع المدارس المختارة من الأعلى (سطر بلا مدرسة يبقى)
        foreach ($db->query("SELECT * FROM compliance_decisions" . ($selC_ ? ' WHERE (school_id IN (' . implode(',', array_map('intval', $selC_)) . ') OR school_id IS NULL OR school_id = 0)' : ''))->fetchAll(PDO::FETCH_ASSOC) as $r) $out[$r['item_key']] = $r; } catch (Throwable $e) {}
    return $out;
}

/**
 * تقسيم البنود: pending (بانتظار قراره) / rejected (تركها بقراره) — والمصحَّح تلقائياً من الجدول.
 */
function complianceSplit(array $items, array $decisions): array {
    $pending = []; $rejected = [];
    foreach ($items as $it) {
        $d = $decisions[$it['key']] ?? null;
        if ($d && $d['decision'] === 'rejected') { $it['decision'] = $d; $rejected[] = $it; }
        else $pending[] = $it; // approved لكنها ما زالت موجودة = التصحيح لم يُزلها → تعود للانتظار
    }
    $auto = array_values(array_filter($decisions, fn($d) => $d['decision'] === 'auto'));
    $applied = array_values(array_filter($decisions, fn($d) => $d['decision'] === 'approved'));
    usort($auto, fn($a, $b) => strcmp((string)$b['decided_at'], (string)$a['decided_at']));
    usort($applied, fn($a, $b) => strcmp((string)$b['decided_at'], (string)$a['decided_at']));
    return [$pending, $rejected, $auto, $applied];
}

/** عدد المعلّق المخزّن للشارة بالقائمة (يُحدَّث عند كل بناء للتقرير) */
function compliancePendingCount(): int {
    return (int)getSetting('compliance_pending_' . complianceScopeKey(), 0);
}

function complianceBuild(PDO $db): array {
    $sy = complianceYear();
    // ⚖️📅 (2026-09-21) بقراره: القانون يُطبَّق من سنة lawEnforceFromSy فصاعداً — سنة أقدم = تاريخ مدفوع بلا بنود
    $lawFrom = lawEnforceFromSy(); $beforeLaw = $sy < $lawFrom;
    $items = $beforeLaw ? [] : complianceItems($db, $sy);
    $dec = complianceDecisions($db);
    [$pending, $rejected, $auto, $applied] = complianceSplit($items, $dec);
    try { setSetting('compliance_pending_' . complianceScopeKey(), (string)count($pending)); } catch (Throwable $e) {}
    return ['sy' => $sy, 'items' => $items, 'pending' => $pending, 'rejected' => $rejected, 'auto' => $auto, 'applied' => $applied, 'law_from' => $lawFrom, 'before_law' => $beforeLaw];
}

/**
 * ⚡ (2026-10-02 «في بطء كتير بالبرنامج، الانتقال من صفحة لصفحة عم ياخد وقت»): لوحة القيادة كانت تعيد بناء التقرير كلّه
 * (إعادة احتساب كل رواتب السنة ≈ 10–15 ثانية) عند **كل** فتحة. الآن تأخذ آخر تقرير مبنيّ ما دامت الداتا لم تتغيّر:
 * البصمة = آخر تعديل على جداول البرنامج (information_schema) + الإعدادات الفعلية + اليوم؛ أي حفظ/تعديل/قرار يغيّرها
 * فيُعاد البناء فوراً، وإلا يُعاد حكماً كل 15 دقيقة. صفحة التقرير نفسها (pages/compliance.php) تبني طازجاً دائماً.
 */
function complianceFingerprint(PDO $db): string {
    try {
        try { $db->exec("SET SESSION information_schema_stats_expiry = 0"); } catch (Throwable $e) {} // MySQL 8: بلا كاش إحصاءات (MariaDB لا يعرفه)
        $t = $db->query("SELECT CONCAT(COALESCE(MAX(UPDATE_TIME), 'x'), '|', COUNT(UPDATE_TIME), '|', SUM(TABLE_ROWS IS NOT NULL))
            FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name NOT LIKE '\\_%'
              AND table_name NOT IN ('settings', 'audit_log', 'users', 'attestation_prefs', 'official_form_edits', 'info_submissions', 'month_stale_findings')")->fetchColumn();
        $cnt = $db->query("SELECT CONCAT((SELECT COUNT(*) FROM employees), '|', (SELECT COUNT(*) FROM monthly_salaries), '|', (SELECT COUNT(*) FROM compliance_decisions))")->fetchColumn();
        $db->exec("SET SESSION group_concat_max_len = 1000000");
        $st = $db->query("SELECT MD5(GROUP_CONCAT(CONCAT(`key`, '=', COALESCE(`value`, '')) ORDER BY `key` SEPARATOR '\n')) FROM settings
            WHERE `key` NOT LIKE 'compliance\\_pending\\_%' AND `key` NOT LIKE 'heal\\_%' AND `key` NOT LIKE '%\\_at' AND `key` NOT LIKE 'month\\_stale\\_scan%'")->fetchColumn();
        if ($t && strpos((string)$t, 'x|') === 0 && function_exists('msaDbBootMark')) $t = msaDbBootMark($db) . substr((string)$t, 1);
        if (!$t || strpos((string)$t, 'x|') === 0) return ''; // لا تاريخ تعديل متاح ⇒ لا كاش (بناء طازج)
        return md5($t . '#' . $cnt . '#' . $st . '#' . (function_exists('msaStaleFindingsSig') ? msaStaleFindingsSig($db) : '') . '#' . date('Y-m-d'));
    } catch (Throwable $e) { return ''; }
}
function complianceCacheFile(): string {
    $dir = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'msa_cache_' . substr(md5(__DIR__), 0, 10);
    if (!is_dir($dir)) @mkdir($dir, 0700, true);
    $who = (string)($_SESSION['user_id'] ?? '0');
    return $dir . DIRECTORY_SEPARATOR . 'compliance_' . md5($who . '|' . complianceScopeKey() . '|' . complianceYear() . '|' . lawEnforceFromSy() . '|v20261114') . '.ser';   // v20261114: سجلّ القرارات صار يتبع المدارس المختارة
}
function complianceBuildCached(PDO $db, int $ttl = 900): array {
    if (function_exists('msaFpTtl')) $ttl = msaFpTtl($ttl); // عمر طويل فقط حين يثبت أنّ البصمة تلتقط كل تعديل
    $fp = complianceFingerprint($db);
    $file = $fp !== '' ? complianceCacheFile() : '';
    if ($file !== '' && is_file($file) && (time() - (int)@filemtime($file)) < $ttl) {
        $c = @unserialize((string)@file_get_contents($file), ['allowed_classes' => false]);
        if (is_array($c) && ($c['fp'] ?? '') === $fp && isset($c['rep']['pending'])) return $c['rep'];
    }
    return complianceBuildStore($db);
}
/** يبني التقرير طازجاً ويحفظه للفتحات التالية (لوحة القيادة وصفحة التقرير تعرضانه فوراً) — يُستعمل بعد كل قرار/تصحيح */
function complianceBuildStore(PDO $db): array {
    $rep = complianceBuild($db);
    // البناء نفسه قد يكتب (عدّاد الشارة بالإعدادات مستثنى من البصمة) — البصمة تُؤخذ بعده لتطابق الفتحة التالية
    $fp2 = complianceFingerprint($db);
    if ($fp2 !== '') { $file = complianceCacheFile(); $tmp = $file . '.' . getmypid() . '.tmp'; if (@file_put_contents($tmp, serialize(['fp' => $fp2, 'rep' => $rep])) !== false) @rename($tmp, $file); }
    return $rep;
}

/**
 * 🚀 («بدي سرعة البرنامج صاروخ ما فيي انطر»): لوحة القيادة لا تبني التقرير أبداً أثناء فتحها — تعرض آخر تقرير محفوظ فوراً،
 * وإن لم يكن مطابقاً للداتا الحالية (fresh=false) تطلب الصفحة تحديثه بالخلفية (ajax_compliance.php) وتبدّل الخانة حين يجهز.
 * بالـCLI (الفحص الشامل) يُبنى مباشرة كما كان.
 */
function complianceDashState(PDO $db, int $ttl = 900): array {
    if (function_exists('msaFpTtl')) $ttl = msaFpTtl($ttl); // عمر طويل فقط حين يثبت أنّ البصمة تلتقط كل تعديل
    if (PHP_SAPI === 'cli') return ['rep' => complianceBuild($db), 'fresh' => true];
    $fp = complianceFingerprint($db);
    if ($fp === '') return ['rep' => null, 'fresh' => false];
    $file = complianceCacheFile();
    $c = is_file($file) ? @unserialize((string)@file_get_contents($file), ['allowed_classes' => false]) : null;
    if (!is_array($c) || !isset($c['rep']['pending'])) return ['rep' => null, 'fresh' => false];
    return ['rep' => $c['rep'], 'fresh' => (($c['fp'] ?? '') === $fp && (time() - (int)@filemtime($file)) < $ttl)];
}

/** تسجيل تصحيح تلقائي بالتقرير (يستدعيه الشفاء الذاتي) */
function complianceLogAuto(PDO $db, string $rule, int $empId, string $sy, string $empName, string $violation, string $fix, string $result): void {
    complianceEnsureTable($db);
    try {
        $db->prepare("INSERT INTO compliance_decisions (item_key, rule_key, employee_id, school_id, school_year, emp_name, violation, fix, decision, result, decided_by, decided_at, created_at)
                      VALUES (?,?,?,?,?,?,?,?,'auto',?,?,NOW(),NOW()) ON DUPLICATE KEY UPDATE result = VALUES(result), decided_at = NOW()")
           ->execute([$rule . '|' . $empId . '|' . $sy . '|auto' . date('YmdHis'), $rule, $empId, (int)$db->query("SELECT school_id FROM employees WHERE id = $empId")->fetchColumn(), $sy, $empName, $violation, $fix, $result, 'البرنامج']);
    } catch (Throwable $e) {}
}

/** تنفيذ التصحيح المقترح لبند — يرجّع نصّ النتيجة */
function complianceApply(PDO $db, array $it): string {
    require_once __DIR__ . '/payroll_calculator.php';
    $eid = (int)$it['emp_id']; $sy = (string)$it['sy']; $d = $it['data'] ?? [];
    $recalcYear = function () use ($eid, $sy) { return (int)recalcEmployeeYear($eid, $sy); };
    switch ($it['rule']) {
        case 'grade_law':
            $old = (float)$db->query("SELECT current_grade FROM employees WHERE id = $eid")->fetchColumn();
            $db->prepare("UPDATE employees SET current_grade = ? WHERE id = ?")->execute([(float)$d['law'], $eid]);
            try { buildLegalGradeHistory($eid); } catch (Throwable $e) {}
            $n = $recalcYear();
            logAudit('compliance_grade_law', 'employees', $eid, ['current_grade' => $old], ['current_grade' => (float)$d['law'], 'sy' => $sy]);
            return 'الدرجة ' . nfc($old, 1, true) . ' → ' . nfc((float)$d['law'], 1, true) . ' وأُعيد حساب ' . $n . ' شهراً';
        case 'month_stale':
            $n = $recalcYear();
            try { ensureMonthStaleTable(); $db->prepare("DELETE FROM month_stale_findings WHERE employee_id = ? AND school_year = ?")->execute([$eid, $sy]); } catch (Throwable $e) {}
            return 'أُعيد حساب ' . $n . ' شهراً بسنة ' . $sy . ' بالمحرّك الحيّ';
        case 'base_scale': case 'pct_law': case 'add_stale': case 'ghost_add': case 'missing_add': case 'row_rate0': case 'active_nomonths': case 'tax_stale': case 'family_allow_stale':
            $n = $recalcYear();
            return 'أُعيد حساب ' . $n . ' شهراً بسنة ' . $sy;
        case 'multi_percent': case 'pct_nontit':
            $off = array_map('intval', (array)($d['off'] ?? []));
            if ($off) $db->exec("UPDATE employee_bonuses SET is_active = 0 WHERE id IN (" . implode(',', $off) . ")");
            $n = $recalcYear();
            logAudit('compliance_bonus_off', 'employee_bonuses', $eid, null, ['off' => $off, 'sy' => $sy]);
            return 'أُطفئت ' . count($off) . ' بند وأُعيد حساب ' . $n . ' شهراً';
        case 'family_ded_off':
            $set = [];
            if (!empty($d['spouse'])) $set[] = 'grant_spouse_addition = 1';
            if (!empty($d['kids'])) $set[] = 'grant_children_addition = 1';
            if (!$set) return 'لا شيء لتضويته';
            $db->exec("UPDATE employees SET " . implode(', ', $set) . " WHERE id = $eid");
            $n = $recalcYear();
            logAudit('compliance_family_ded_on', 'employees', $eid, ['now' => $d['now'] ?? null], ['set' => $set, 'full' => $d['full'] ?? null, 'sy' => $sy]);
            return 'ضُوّي ' . (!empty($d['spouse']) ? 'زيادة الزوج' : '') . (!empty($d['spouse']) && !empty($d['kids']) ? ' و' : '') . (!empty($d['kids']) ? 'تنزيل الأولاد' : '') . ' (التنزيل ' . complianceFmt($d['now'] ?? 0) . ' → ' . complianceFmt($d['full'] ?? 0) . ') وأُعيد حساب ' . $n . ' شهراً';
        case 'left_impossible':
            $cols = array_values(array_intersect((array)($d['cols'] ?? []), array_keys(leftDateColumns())));
            if (!$cols) return 'لا تاريخ';
            $db->exec("UPDATE employees SET " . implode(', ', array_map(fn($c) => "$c = NULL", $cols)) . " WHERE id = $eid");
            $n = $recalcYear();
            logAudit('compliance_left_impossible', 'employees', $eid, null, ['cleared' => $cols, 'sy' => $sy]);
            return 'مُسح ' . count($cols) . ' تاريخ ترك مستحيل وأُعيد حساب ' . $n . ' شهراً';
        case 'transport_pct':
            $bid = (int)($d['bid'] ?? 0);
            if ($bid <= 0) return 'لا بند';
            $db->exec("UPDATE employee_bonuses SET is_active = 0 WHERE id = $bid AND employee_id = $eid AND bonus_type = 'transport_complement' AND value_type = 'percent'");
            $n = $recalcYear();
            logAudit('compliance_transport_pct_off', 'employee_bonuses', $eid, null, ['bid' => $bid, 'sy' => $sy]);
            return 'أُطفئ بند النقل بالنسبة وأُعيد حساب ' . $n . ' شهراً';
        case 'eoc_base_only':
            $db->exec("UPDATE employees SET eoc_includes_extra = 1 WHERE id = $eid");
            $n = $recalcYear();
            logAudit('compliance_eoc_includes_extra_on', 'employees', $eid, ['now' => $d['now'] ?? null], ['full' => $d['full'] ?? null, 'sy' => $sy]);
            return 'ضُوّي «الصندوق يشمل الأجر الإضافي» وأُعيد حساب ' . $n . ' شهراً';
        case 'bonus_nosy':
            $ids = array_map('intval', (array)($d['ids'] ?? []));
            if ($ids) $db->prepare("UPDATE employee_bonuses SET school_year = ? WHERE id IN (" . implode(',', $ids) . ")")->execute([$sy]);
            $n = $recalcYear();
            return 'ثُبّت ' . count($ids) . ' بند على ' . $sy . ' وأُعيد حساب ' . $n . ' شهراً';
        case 'carried_stale': case 'carried_zero':
            $st = $db->prepare("DELETE FROM monthly_salaries WHERE employee_id = ? AND school_year = ?");
            $st->execute([$eid, $sy]);
            logAudit('compliance_carried_delete', 'monthly_salaries', $eid, null, ['sy' => $sy, 'deleted' => $st->rowCount(), 'rule' => $it['rule']]);
            return 'حُذف ' . $st->rowCount() . ' شهراً بسنة ' . $sy . ' (لم يكن من أساتذة السنة)';
        case 'left_rows':
            $ld = (string)($d['ld'] ?? '');
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $ld)) return 'تاريخ ترك غير صالح';
            $st = $db->prepare("DELETE FROM monthly_salaries WHERE employee_id = ? AND school_year = ? AND STR_TO_DATE(CONCAT(year,'-',month,'-01'),'%Y-%m-%d') > ?");   // ⚖️ 27/11/2026: بلا شهر السماح
            $st->execute([$eid, $sy, $ld]);
            logAudit('compliance_left_rows_delete', 'monthly_salaries', $eid, null, ['sy' => $sy, 'deleted' => $st->rowCount(), 'left' => $ld]);
            return 'حُذف ' . $st->rowCount() . ' شهراً بعد تركه (' . formatDate($ld) . ')';
        case 'net_math':
            $mo = (int)($d['month'] ?? 0); $yr = (int)($d['year'] ?? 0);
            if (!empty($d['delete'])) {
                $st = $db->prepare("DELETE FROM monthly_salaries WHERE employee_id = ? AND school_year = ? AND month = ? AND year = ?");
                $st->execute([$eid, $sy, $mo, $yr]);
                logAudit('compliance_row_delete', 'monthly_salaries', $eid, null, ['sy' => $sy, 'month' => $mo, 'year' => $yr]);
                return 'حُذف صف ' . complianceMonthLabel($mo, $yr);
            }
            try { (new PayrollCalculator($eid, $mo, $yr))->calculateAndSave(); } catch (Throwable $e) { return 'تعذّر الحساب: ' . $e->getMessage(); }
            return 'أُعيد حساب ' . complianceMonthLabel($mo, $yr);
    }
    return 'لا تصحيح آلياً لهذه المخالفة — راجع ملفه';
}

/** معالج القرارات (موافق/لا/إعادة فتح) — يُستدعى من لوحة القيادة وصفحة التقرير */
function handleCompliancePost(PDO $db, string $redirectTo): void {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !in_array($_POST['action'] ?? '', ['comp_approve', 'comp_reject', 'comp_reopen', 'comp_approve_rule', 'comp_law_from'], true)) return;
    requireCsrf();
    if (!canEdit()) { $_SESSION['flash_error'] = 'غير مسموح — حساب قراءة فقط.'; header('Location: ' . $redirectTo); exit; }
    complianceEnsureTable($db);
    $act = $_POST['action'];
    if ($act === 'comp_law_from') { // ⚖️📅 بداية تطبيق القانون (2026-09-21)
        $v = trim((string)($_POST['law_from'] ?? ''));
        if (preg_match('/^\d{4}-\d{4}$/', $v)) { $old = lawEnforceFromSy(); setSetting('law_enforce_from_sy', $v); logAudit('law_enforce_from_sy', 'settings', 0, ['from' => $old], ['from' => $v]); $_SESSION['flash_success'] = 'القانون يُطبَّق على كل البرنامج ابتداءً من سنة ' . $v . ' (1 تشرين الأول ' . substr($v, 0, 4) . ')'; }
        else $_SESSION['flash_error'] = 'سنة غير صالحة';
        header('Location: ' . $redirectTo); exit;
    }
    $who = (string)($_SESSION['username'] ?? '');
    if ($act === 'comp_reopen') {
        $db->prepare("DELETE FROM compliance_decisions WHERE item_key = ? AND decision = 'rejected'")->execute([(string)($_POST['key'] ?? '')]);
        $_SESSION['flash_success'] = 'أُعيد فتح المخالفة — ستظهر بانتظار قرارك.';
        header('Location: ' . $redirectTo); exit;
    }
    $sy = complianceYear();
    $items = complianceItems($db, $sy);
    $byKey = []; foreach ($items as $it) $byKey[$it['key']] = $it;
    $keys = [];
    if ($act === 'comp_approve_rule') {
        $rule = (string)($_POST['rule'] ?? '');
        // family_ded_off: قرار شخص بشخص (الأستاذة المتزوجة عادةً زوجها يأخذ التنزيل) — لا تضوية جماعية
        foreach ($items as $it) if ($it['rule'] === $rule && $it['auto'] && $rule !== 'left_rows' && $rule !== 'net_math' && $rule !== 'family_ded_off' && $rule !== 'eoc_base_only' && $rule !== 'carried_stale' && $rule !== 'month_stale') $keys[] = $it['key'];
        $act = 'comp_approve';
    } else {
        $keys = [(string)($_POST['key'] ?? '')];
    }
    $done = 0; $msgs = [];
    $ins = $db->prepare("INSERT INTO compliance_decisions (item_key, rule_key, employee_id, school_id, school_year, emp_name, violation, fix, decision, result, decided_by, decided_at, created_at)
                         VALUES (?,?,?,?,?,?,?,?,?,?,?,NOW(),NOW()) ON DUPLICATE KEY UPDATE decision = VALUES(decision), result = VALUES(result), decided_by = VALUES(decided_by), decided_at = NOW(), violation = VALUES(violation), fix = VALUES(fix)");
    $lockedSkipped = 0;
    foreach ($keys as $k) {
        $it = $byKey[$k] ?? null;
        if (!$it) continue;
        // 🔒 قفل السنة (2026-09-12): بند لمدرسة مقفولة على هذه السنة لا يُصحَّح ولا يُقرَّر
        if ($it['school_id'] && isSchoolYearLocked((int)$it['school_id'], $sy)) { $lockedSkipped++; continue; }
        if ($act === 'comp_approve') {
            if (!$it['auto']) continue;
            try { $res = complianceApply($db, $it); } catch (Throwable $e) { $res = 'خطأ: ' . $e->getMessage(); }
            $ins->execute([$k, $it['rule'], $it['emp_id'] ?: null, $it['school_id'] ?: null, $sy, $it['emp_name'], $it['violation'], $it['fix'], 'approved', $res, $who]);
            $msgs[] = $it['emp_name'] . ': ' . $res;
        } else {
            $ins->execute([$k, $it['rule'], $it['emp_id'] ?: null, $it['school_id'] ?: null, $sy, $it['emp_name'], $it['violation'], $it['fix'], 'rejected', null, $who]);
            $msgs[] = $it['emp_name'] . ': تُرك كما هو بقرارك';
        }
        $done++;
    }
    // تحديث عداد الشارة + حفظ التقرير الجديد (الصفحة التالية تعرضه فوراً بلا إعادة بناء)
    try { complianceBuildStore($db); } catch (Throwable $e) {}
    if ($done) $_SESSION['flash_success'] = ($act === 'comp_approve' ? '✅ صُحِّح ' : '⏸️ تُرك ') . $done . ' — ' . implode(' · ', array_slice($msgs, 0, 8)) . (count($msgs) > 8 ? '…' : '');
    else $_SESSION['flash_error'] = 'لم يُنفَّذ شيء — المخالفة لم تعد موجودة أو لا تصحيح آلياً لها.';
    if ($lockedSkipped) $_SESSION['flash_error'] = '🔒 ' . $lockedSkipped . ' بند تُرك كما هو لأن سنته مقفولة لمدرسته (افتح القفل من «فتح سنة دراسية» إذا بدّك تصحّحه).' . (!empty($_SESSION['flash_error']) && $done ? '' : '');
    header('Location: ' . $redirectTo); exit;
}

/** أزرار القرار لبند */
function complianceButtons(array $it, string $formAction = ''): string {
    if (!canEdit()) return '<span class="text-muted">قراءة فقط</span>';
    $act = $formAction !== '' ? ' action="' . e($formAction) . '"' : '';
    $h = '';
    if ($it['auto']) {
        $h .= '<form method="post"' . $act . ' style="display:inline" onsubmit="return confirm(\'' . e(nfcText($it['fix'])) . ' — لـ' . e($it['emp_name']) . '؟\')">' . csrfField()
            . '<input type="hidden" name="action" value="comp_approve"><input type="hidden" name="key" value="' . e($it['key']) . '">'
            . '<button class="btn btn-sm btn-success"><i class="fas fa-check"></i> موافق — صحّح</button></form> ';
    } elseif ($it['link'] !== '') {
        $h .= '<a class="btn btn-sm btn-primary" href="' . e($it['link']) . '"><i class="fas fa-pen"></i> افتح الملف</a> ';
    }
    $h .= '<form method="post"' . $act . ' style="display:inline">' . csrfField()
        . '<input type="hidden" name="action" value="comp_reject"><input type="hidden" name="key" value="' . e($it['key']) . '">'
        . '<button class="btn btn-sm btn-light" title="يُسجَّل قرارك ولا تعود هذه المخالفة تظهر (تقدر تعيد فتحها من صفحة التقرير)"><i class="fas fa-xmark"></i> لا — اتركه</button></form>';
    return $h;
}

/** جدول بنود مجمّعة حسب القاعدة */
function renderComplianceTable(array $items, string $formAction = '', bool $collapsed = false, int $limitPerRule = 0): void {
    $rules = complianceRules();
    $byRule = [];
    foreach ($items as $it) $byRule[$it['rule']][] = $it;
    foreach ($rules as $rk => $meta) {
        if (empty($byRule[$rk])) continue;
        $rows = $byRule[$rk];
        $n = count($rows);
        $canBulk = canEdit() && $rk !== 'left_rows' && $rk !== 'net_math' && $rk !== 'family_ded_off' && $rk !== 'eoc_base_only' && $rk !== 'carried_stale' && $rk !== 'month_stale' && count(array_filter($rows, fn($r) => $r['auto'])) > 1;
        $tag = $collapsed ? 'details' : 'div';
        echo '<' . $tag . ' class="comp-rule" style="margin-bottom:10px;border:1px solid var(--gray-200);border-radius:8px;padding:6px 10px"' . ($collapsed && $n <= 3 ? ' open' : '') . '>';
        echo ($collapsed ? '<summary style="cursor:pointer;padding:4px 0">' : '<div style="padding:4px 0">')
           . '<strong style="color:' . $meta[2] . '"><i class="fas fa-triangle-exclamation"></i> ' . e($meta[1]) . '</strong> <span dir="ltr" style="opacity:.75">/ ' . e($meta[0]) . '</span> — <span class="badge" style="background:' . $meta[2] . ';color:#fff">' . $n . '</span>'
           . ($collapsed ? '</summary>' : '</div>');
        if ($canBulk) {
            echo '<form method="post"' . ($formAction !== '' ? ' action="' . e($formAction) . '"' : '') . ' style="margin:2px 0 6px" onsubmit="return confirm(\'تصحيح كل بنود «' . e($meta[1]) . '» (' . $n . ')؟\')">' . csrfField()
               . '<input type="hidden" name="action" value="comp_approve_rule"><input type="hidden" name="rule" value="' . e($rk) . '">'
               . '<button class="btn btn-sm btn-success"><i class="fas fa-check-double"></i> موافق على الكل بهذه المخالفة (' . $n . ')</button></form>';
        }
        echo '<div class="table-wrapper"><table class="table" style="margin:0"><thead><tr><th style="width:16%">الأستاذ / المدرسة</th><th>المخالفة</th><th style="width:28%">التصحيح المقترح</th><th style="width:16%">قرارك</th></tr></thead><tbody>';
        $shown = 0;
        foreach ($rows as $it) {
            if ($limitPerRule && $shown >= $limitPerRule) { echo '<tr><td colspan="4" class="text-muted">… و' . ($n - $shown) . ' غيره — بصفحة التقرير الكاملة</td></tr>'; break; }
            $shown++;
            echo '<tr><td>' . ($it['link'] !== '' && $it['emp_id'] ? '<a href="' . e($it['link']) . '"><strong>' . e($it['emp_name']) . '</strong></a>' : '<strong>' . e($it['emp_name']) . '</strong>')
               . ($it['school_name'] !== '' ? '<br><small class="text-muted">' . e($it['school_name']) . '</small>' : '') . '</td>'
               . '<td>' . e(nfcText($it['violation'])) . '</td><td>' . e(nfcText($it['fix'])) . '</td><td style="white-space:nowrap">' . complianceButtons($it, $formAction) . '</td></tr>';
        }
        echo '</tbody></table></div></' . $tag . '>';
    }
}

/** مساج لوحة القيادة: «قرارات مطلوبة» */
function renderCompliancePending(array $rep, bool $compact = true): void {
    $pending = $rep['pending'];
    $sy = $rep['sy'];
    $autoN = count($rep['auto']);
    if (!$pending && !$autoN) return;
    // 🚪 (2026-09-28 «كل أستاذ تارك ما لازم يرجع يبين بعدين»): المنقول بأشهر صفرية بلا أي راتب سابق (carried_zero) ليس من أساتذة
    //    السنة — أسماؤهم لا تُعرض بالجدول مع المخالفات، بل تُطوى بسطر واحد مجمَّع (يُفتح عند الحاجة للحذف بالجملة).
    $ghosts = array_values(array_filter($pending, fn($it) => ($it['rule'] ?? '') === 'carried_zero'));
    $pending = array_values(array_filter($pending, fn($it) => ($it['rule'] ?? '') !== 'carried_zero'));
    $n = count($pending);
    ?>
    <?php /* 🎨 2026-10-19 «غيرهن»: الإطار والشارة كانا أحمر ⇒ كحلي */ ?>
    <div class="card no-print" id="compPending" style="border:2px solid <?= $n ? '#173f6f' : '#16a34a' ?>;margin-bottom:16px">
        <div class="card-header" style="background:<?= $n ? '#eef4fb' : '#f0fdf4' ?>"><h3 style="color:<?= $n ? '#173f6f' : '#166534' ?>"><i class="fas fa-scale-balanced"></i>
            Rapport de conformité / تقرير المخالفات والتصحيحات — سنة <?= e($sy) ?><?= $n ? ' — <span style="background:#173f6f;color:#fff;border-radius:999px;padding:1px 10px">' . $n . ' قرار مطلوب</span>' : ' — لا مخالفات' ?></h3></div>
        <div class="card-body">
            <p style="color:var(--gray-600);margin-top:0">البرنامج فحص كل الأساتذة والموظفين بالنطاق المختار على القانون وعلى بنود ملفاتهم. لكل مخالفة: نوعها بالأرقام، والتصحيح المقترح، وقرارك:
                <strong style="color:#166534">موافق — صحّح</strong> ينفّذ التصحيح فوراً، و<strong>لا — اتركه</strong> يسجّل قرارك ولا يعود يظهر. لا يُصحَّح شيء بلا موافقتك.
                <a href="<?= BASE_URL ?>pages/compliance.php"><i class="fas fa-file-lines"></i> التقرير الكامل (المعلّق + ما تركته + ما صُحِّح)</a></p>
            <?php if ($pending): renderComplianceTable($pending, BASE_URL . 'index.php', $compact, $compact ? 5 : 0); endif; ?>
            <?php if ($ghosts): ?>
            <details class="comp-ghosts" style="margin-top:8px"><summary style="cursor:pointer;color:#6b7280;font-weight:700"><i class="fas fa-ghost"></i>
                <?= count($ghosts) ?> ملفاً قديماً نُقل لسنة <?= e($sy) ?> بأشهر صفرية بلا أي راتب سابق — ليسوا من أساتذة السنة ولا يظهرون بأي مكان بالبرنامج (افتح للحذف بالجملة)
                <span dir="ltr" style="font-weight:400;color:#9ca3af">/ anciens dossiers reportés à zéro — masqués partout</span></summary>
                <?php if ($compact): ?>
                <p style="margin:6px 0 0;color:#6b7280">الأسماء لا تُعرض على لوحة القيادة — <a href="<?= BASE_URL ?>pages/compliance.php#compPending">افتح التقرير الكامل</a> لحذف أشهرهم الصفرية بالجملة.</p>
                <?php else: renderComplianceTable($ghosts, BASE_URL . 'index.php', false, 0); endif; ?>
            </details>
            <?php endif; ?>
            <?php if ($autoN): ?>
            <details style="margin-top:8px"><summary style="cursor:pointer;color:#166534;font-weight:700"><i class="fas fa-wand-magic-sparkles"></i> صُحِّح تلقائياً (مكرّر حرفي لا يحتاج قراراً) — <?= $autoN ?></summary>
                <ul style="margin:6px 0 0;padding-inline-start:18px">
                <?php foreach (array_slice($rep['auto'], 0, 10) as $a): ?>
                    <li><strong><?= e($a['emp_name']) ?></strong> (<?= e($a['school_year']) ?>): <?= e(nfcText($a['violation'])) ?> → <?= e(nfcText($a['result'])) ?> <small class="text-muted"><?= e($a['decided_at']) ?></small></li>
                <?php endforeach; ?>
                </ul></details>
            <?php endif; ?>
        </div>
    </div>
    <?php
}

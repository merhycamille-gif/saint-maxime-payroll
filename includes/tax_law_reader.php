<?php
/**
 * 📎⚖️ ورقة وزارة المالية (11/12/2026 — «لازم بصفحة إعدادات ضريبة الدخل أقدر أرفع الصفحة أتاتشمانت والبرنامج يكتب ويطبّق
 * اللي فيها حسب تواريخها» ثمّ «يلا بس اوعى الرواتب»):
 *   ١) الرفع يحفظ الورقة ويقرأها (شطور + تنزيل عائلي + تاريخ السريان) — **لا يُكتب شيء بالشطور**.
 *   ٢) المدير يرى ما قُرئ بجانب الورقة، يصحّح إن لزم، ثمّ «اعتماد» ⇒ عندها فقط تُكتب بتاريخها ويُعاد حساب ما بعده
 *      (نفس مسار الإدخال اليدوي recalcSalariesInRange).
 *   ٣) «تراجع» يشيل ما كتبته الورقة ويعيد الحساب كما كان.
 * القراءة عبر خدمة الكتابة نفسها التي يستعملها البلاتفورم (المفتاح settings.ia_cle؛ بلا مفتاح/رصيد = إدخال يدوي كالسابق).
 */

function taxLawEnsure(): void {
    static $done = false; if ($done) return; $done = true;
    try {
        getDB()->exec("CREATE TABLE IF NOT EXISTS tax_law_docs (
            id INT AUTO_INCREMENT PRIMARY KEY,
            file VARCHAR(255) NOT NULL,
            orig_name VARCHAR(255) NULL,
            status VARCHAR(12) NOT NULL DEFAULT 'lu',
            lecture MEDIUMTEXT NULL,
            applied MEDIUMTEXT NULL,
            effective_from DATE NULL,
            created_by VARCHAR(100) NULL,
            created_at DATETIME NULL,
            applied_at DATETIME NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    } catch (Throwable $e) {}
}

function taxLawKey(): string { return trim((string)getSetting('ia_cle', '')); }
function taxLawReady(): bool { return taxLawKey() !== '' && function_exists('curl_init'); }

/** نداء خدمة القراءة — يُرجع [true, الردّ] أو [false, رسالة واضحة]. */
function taxLawCall(array $body, int $timeout = 170): array {
    $send = function (array $c, array $h) use ($timeout) {
        $ch = curl_init('https://api.anthropic.com/v1/messages');
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 15, CURLOPT_TIMEOUT => $timeout,
            CURLOPT_HTTPHEADER => $h, CURLOPT_POSTFIELDS => json_encode($c, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
        $rep = curl_exec($ch); $http = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); $er = curl_error($ch); curl_close($ch);
        return [$http, json_decode((string)$rep, true), $er];
    };
    $H = ['Content-Type: application/json', 'x-api-key: ' . taxLawKey(), 'anthropic-version: 2026-10-21'];
    $msg = ''; $http = 0; $j = null; $er = '';
    for ($try = 1; $try <= 2; $try++) {
        [$http, $j, $er] = $send($body + ['fallbacks' => 'default'], array_merge($H, ['anthropic-beta: server-side-fallback-2026-07-01']));
        $msg = is_array($j) ? (string)($j['error']['message'] ?? '') : '';
        if ($http === 400 && preg_match('/fallback|anthropic-beta/i', $msg)) { [$http, $j, $er] = $send($body, $H); $msg = is_array($j) ? (string)($j['error']['message'] ?? '') : ''; }
        if (!($http === 0 || $http === 429 || $http >= 500)) break;
        if ($try < 2) sleep(2);
    }
    if ($http >= 200 && $http < 300 && is_array($j)) return [true, $j];
    if ($http === 0) return [false, 'تعذّر الاتّصال بخدمة القراءة — أعد المحاولة بعد قليل / Connexion impossible.'];
    if ($http === 401 || $http === 403) return [false, 'مفتاح خدمة القراءة مرفوض / Clé refusée.'];
    if (stripos($msg, 'credit') !== false || stripos($msg, 'billing') !== false) return [false, 'رصيد حساب القراءة انتهى — يلزم شحنه، أو أدخل الأرقام يدوياً تحت / Solde épuisé.'];
    if ($http === 429 || $http >= 500) return [false, 'خدمة القراءة مشغولة — أعد المحاولة بعد دقيقة / Service occupé.'];
    return [false, mb_substr($msg !== '' ? $msg : ($er ?: 'HTTP ' . $http), 0, 220)];
}

/**
 * يقرأ الورقة (صورة أو PDF) ويُرجع [true, مصفوفة القراءة] أو [false, رسالة].
 * القراءة: est_bareme, date_effet (YYYY-MM-DD أو ''), periode (annuel|mensuel), tranches [{de, a (0 = بلا سقف), taux}],
 *          abattement_personnel / _conjoint / _enfant (0 = غير مذكور), max_enfants, reference, remarques.
 */
function taxLawRead(string $path): array {
    if (!taxLawReady()) return [false, 'خدمة القراءة غير مفعَّلة — أدخل الأرقام يدوياً تحت / Lecture non activée.'];
    $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
    $mime = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'pdf' => 'application/pdf'][$ext] ?? '';
    $raw = @file_get_contents($path);
    if ($mime === '' || $raw === false || $raw === '') return [false, 'ملفّ غير صالح / Fichier invalide.'];
    if (strlen($raw) > 20 * 1024 * 1024) return [false, 'الملفّ أكبر من 20 ميغا / Fichier trop volumineux.'];
    $doc = $mime === 'application/pdf'
        ? ['type' => 'document', 'source' => ['type' => 'base64', 'media_type' => $mime, 'data' => base64_encode($raw)]]
        : ['type' => 'image', 'source' => ['type' => 'base64', 'media_type' => $mime, 'data' => base64_encode($raw)]];
    $sys = <<<'TXT'
You transcribe an official page of the Lebanese Ministry of Finance into a payroll program used by private schools. The page gives the income-tax scale on salaries and wages (ضريبة الرواتب والأجور — الباب الثاني) and often the family deductions (التنزيل العائلي). A school director will compare your transcription with the page, side by side, and then apply it to the salaries of hundreds of employees, so a single wrong digit becomes a wrong tax for every one of them. Accuracy matters far more than completeness.

Transcribe only what is printed on the page. Never complete a table from memory, from earlier laws, or by arithmetic: if a figure is missing, illegible or cut off, leave it out and say so in "remarques". Copy every amount digit by digit, in Lebanese pounds, exactly as the page states it; Arabic-Indic digits (٠١٢٣٤٥٦٧٨٩) are written as 0-9 and thousands separators are dropped.

What to return:
- est_bareme: true only if the page really contains a salary-tax bracket table (rates with income bands). A page about something else (another tax, a circular without a table, an unrelated document) gets false and empty tranches.
- date_effet: the date from which the page says the scale applies, as YYYY-MM-DD. If the page gives only a month or a year, use the first day of that period. If the page states no effective date, return an empty string; do not use the date of signature or publication in its place, mention those in "remarques" instead.
- periode: "annuel" if the bands are annual amounts, "mensuel" if they are monthly. If the page shows both, transcribe the annual ones.
- tranches: the brackets in ascending order. "de" is the lower bound of the band and "a" the upper bound, both as printed; for the last, open-ended bracket ("ما زاد", "وما فوق") set "a" to 0. "taux" is the rate in percent (2, 4, 7, 11, 15, 20, 25 ... or decimals if printed).
- abattement_personnel, abattement_conjoint, abattement_enfant: the annual family deductions for the taxpayer, for the non-working spouse, and for each child, when the page states them; 0 when it does not. If the page gives them per month, multiply nothing: return 0 and describe what is printed in "remarques".
- max_enfants: the maximum number of children counted, when stated; otherwise 0.
- reference: the law, decree or decision number and date printed on the page, in Arabic as printed (empty if none).
- remarques: in Arabic, short and factual: anything the director must check by eye (an unclear digit, two possible dates, a condition attached to the scale). Empty when there is nothing to flag.
TXT;
    $num = ['type' => 'integer'];
    $schema = ['type' => 'object', 'additionalProperties' => false,
        'required' => ['est_bareme', 'date_effet', 'periode', 'tranches', 'abattement_personnel', 'abattement_conjoint', 'abattement_enfant', 'max_enfants', 'reference', 'remarques'],
        'properties' => [
            'est_bareme' => ['type' => 'boolean'],
            'date_effet' => ['type' => 'string'],
            'periode' => ['type' => 'string', 'enum' => ['annuel', 'mensuel']],
            'tranches' => ['type' => 'array', 'items' => ['type' => 'object', 'additionalProperties' => false, 'required' => ['de', 'a', 'taux'],
                'properties' => ['de' => $num, 'a' => $num, 'taux' => ['type' => 'number']]]],
            'abattement_personnel' => $num, 'abattement_conjoint' => $num, 'abattement_enfant' => $num, 'max_enfants' => $num,
            'reference' => ['type' => 'string'], 'remarques' => ['type' => 'string'],
        ]];
    [$ok, $r] = taxLawCall(['model' => 'claude-opus-5-5', 'max_tokens' => 16000, 'system' => $sys,
        'output_config' => ['effort' => 'high', 'format' => ['type' => 'json_schema', 'schema' => $schema]],
        'messages' => [['role' => 'user', 'content' => [$doc, ['type' => 'text', 'text' => 'Transcribe this page.']]]]]);
    if (!$ok) return [false, $r];
    $fail = 'تعذّرت قراءة الورقة — جرّب صورة أوضح أو أدخل الأرقام يدوياً تحت / Lecture impossible.';
    if (in_array($r['stop_reason'] ?? '', ['refusal', 'max_tokens'], true)) return [false, $fail];
    $j = null; foreach ((array)($r['content'] ?? []) as $b) if (($b['type'] ?? '') === 'text') { $j = json_decode((string)$b['text'], true); break; }
    if (!is_array($j)) return [false, $fail];
    if (empty($j['est_bareme']) || empty($j['tranches'])) return [false, 'هذه الورقة لا تحتوي جدول شطور ضريبة الرواتب — لم يُقرأ منها شيء / Aucun barème trouvé sur cette page.'];
    return [true, $j];
}

/** تنظيف ما يأتي من القراءة أو من نموذج المراجعة إلى شكل واحد. */
function taxLawNormalize(array $d): array {
    $int = fn($v) => (int)preg_replace('/[^\d]/', '', (string)$v);
    $tiers = [];
    foreach ((array)($d['tranches'] ?? []) as $t) {
        $rate = (float)str_replace(',', '.', (string)($t['taux'] ?? ''));
        if ($rate <= 0 && $int($t['de'] ?? 0) === 0 && $int($t['a'] ?? 0) === 0) continue;
        $tiers[] = ['de' => $int($t['de'] ?? 0), 'a' => $int($t['a'] ?? 0), 'taux' => $rate];
    }
    // الورقة تكتب أحياناً «من 720,000,001»: الحساب متّصل، فيُخزَّن «من» مساوياً لـ«إلى» السابق (كما هي الشطور المخزَّنة) — لا ليرة تضيع بين شطرين
    foreach ($tiers as $i => $t) if ($i > 0 && $tiers[$i - 1]['a'] > 0 && $t['de'] === $tiers[$i - 1]['a'] + 1) $tiers[$i]['de'] = $tiers[$i - 1]['a'];
    return [
        'date_effet' => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($d['date_effet'] ?? '')) ? (string)$d['date_effet'] : '',
        'periode' => (($d['periode'] ?? '') === 'mensuel') ? 'mensuel' : 'annuel',
        'tranches' => $tiers,
        'abattement_personnel' => $int($d['abattement_personnel'] ?? 0),
        'abattement_conjoint' => $int($d['abattement_conjoint'] ?? 0),
        'abattement_enfant' => $int($d['abattement_enfant'] ?? 0),
        'max_enfants' => $int($d['max_enfants'] ?? 0),
        'reference' => trim((string)($d['reference'] ?? '')),
        'remarques' => trim((string)($d['remarques'] ?? '')),
    ];
}

/** فحوص صارمة قبل أيّ كتابة — تُرجع لائحة أخطاء (فارغة = سليم). */
function taxLawValidate(array $d): array {
    $e = [];
    $dt = $d['date_effet'] ?? '';
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $dt, $m) || !checkdate((int)$m[2], (int)$m[3], (int)$m[1]) || (int)$m[1] < 2000 || (int)$m[1] > 2100) $e[] = 'تاريخ السريان ناقص أو غير صحيح';
    $t = $d['tranches'] ?? []; $n = count($t);
    if ($n < 2) $e[] = 'يلزم شطران على الأقل';
    foreach ($t as $i => $x) {
        $k = $i + 1;
        if ($x['taux'] <= 0 || $x['taux'] > 100) $e[] = "الشطر $k: النسبة غير صحيحة";
        if ($i === 0 && $x['de'] !== 0) $e[] = 'الشطر الأوّل يجب أن يبدأ من 0';
        if ($i < $n - 1) {
            if ($x['a'] <= $x['de']) $e[] = "الشطر $k: «إلى» يجب أن يكون أكبر من «من»";
            $nx = $t[$i + 1]['de'];
            if ($nx !== $x['a'] && $nx !== $x['a'] + 1) $e[] = 'الشطر ' . ($k + 1) . ": يجب أن يبدأ حيث انتهى الشطر $k";
            if ($t[$i + 1]['taux'] <= $x['taux']) $e[] = 'الشطر ' . ($k + 1) . ': النسبة يجب أن تكون أعلى من الشطر السابق';
        } elseif ($x['a'] !== 0) $e[] = 'الشطر الأخير يجب أن يكون بلا سقف (خانة «إلى» فارغة)';
    }
    $p = $d['abattement_personnel']; $c = $d['abattement_conjoint']; $k = $d['abattement_enfant'];
    if (($p || $c || $k) && !($p > 0 && $c > 0 && $k > 0)) $e[] = 'التنزيل العائلي: إمّا القيم الثلاث (الشخصي، الزوج/الزوجة، الولد) أو تُترك الثلاث فارغة';
    return $e;
}

/** مجموعة الشطور السارية بتاريخ (للمقارنة) — سنوياً. */
function taxLawCurrentSet(PDO $db, string $asOf): array {
    $q = $db->prepare("SELECT effective_from FROM tax_brackets WHERE effective_from <= ? ORDER BY effective_from DESC LIMIT 1");
    $q->execute([$asOf]); $from = $q->fetchColumn();
    if (!$from) return ['from' => null, 'tiers' => []];
    $q = $db->prepare("SELECT annual_from, annual_to, rate_percent FROM tax_brackets WHERE effective_from = ? ORDER BY bracket_number");
    $q->execute([$from]);
    return ['from' => $from, 'tiers' => array_map(fn($r) => ['de' => (int)$r['annual_from'], 'a' => $r['annual_to'] === null ? 0 : (int)$r['annual_to'], 'taux' => (float)$r['rate_percent']], $q->fetchAll(PDO::FETCH_ASSOC))];
}

/** الشطور بالقيم السنوية (الورقة الشهرية ×12). */
function taxLawAnnualTiers(array $d): array {
    $f = $d['periode'] === 'mensuel' ? 12 : 1;
    return array_map(fn($t) => ['de' => $t['de'] * $f, 'a' => $t['a'] * $f, 'taux' => $t['taux']], $d['tranches']);
}

/** كم راتباً مخزَّناً يقع من تاريخ السريان وطالع (= ما سيُعاد حساب ضريبته) + أوّل وآخر شهر. */
function taxLawImpact(PDO $db, string $from): array {
    $key = (int)substr($from, 0, 4) * 12 + (int)substr($from, 5, 2) - 1;
    $r = $db->query("SELECT COUNT(*) n, COUNT(DISTINCT employee_id) emps, MIN(year * 12 + month - 1) k1, MAX(year * 12 + month - 1) k2, SUM(COALESCE(is_paid,0) = 1) paid
        FROM monthly_salaries WHERE year * 12 + month - 1 >= $key")->fetch(PDO::FETCH_ASSOC) ?: [];
    $ym = fn($k) => $k === null ? '' : sprintf('%02d/%04d', ((int)$k % 12) + 1, intdiv((int)$k, 12));
    return ['n' => (int)($r['n'] ?? 0), 'emps' => (int)($r['emps'] ?? 0), 'paid' => (int)($r['paid'] ?? 0), 'first' => $ym($r['k1'] ?? null), 'last' => $ym($r['k2'] ?? null)];
}

/**
 * الاعتماد: يكتب الشطور (+ التنزيل العائلي إن ورد) بتاريخ السريان ويعيد حساب ما بعده. يُرجع [true, عدد الرواتب المعاد حسابها] أو [false, رسالة].
 * لا يكتب فوق مجموعة موجودة بنفس التاريخ.
 */
function taxLawApply(PDO $db, int $docId, array $d): array {
    $err = taxLawValidate($d); if ($err) return [false, implode(' · ', $err)];
    $from = $d['date_effet'];
    $q = $db->prepare("SELECT COUNT(*) FROM tax_brackets WHERE effective_from = ?"); $q->execute([$from]);
    if ((int)$q->fetchColumn() > 0) return [false, "توجد مجموعة شطور بتاريخ $from — عدّلها من الجدول تحت أو احذفها أوّلاً"];
    $withDed = $d['abattement_personnel'] > 0;
    if ($withDed) { $q = $db->prepare("SELECT COUNT(*) FROM family_tax_deductions WHERE effective_from = ?"); $q->execute([$from]);
        if ((int)$q->fetchColumn() > 0) return [false, "يوجد تنزيل عائلي بتاريخ $from — عدّله من الجدول تحت أو احذفه أوّلاً"]; }
    $tiers = taxLawAnnualTiers($d); $cnt = count($tiers); $ord = ['الأول', 'الثاني', 'الثالث', 'الرابع', 'الخامس', 'السادس', 'السابع', 'الثامن', 'التاسع', 'العاشر', 'الحادي عشر', 'الثاني عشر'];
    $dedIds = [];
    try {
        $db->beginTransaction();
        msaLookupFlush();
        $ins = $db->prepare("INSERT INTO tax_brackets (bracket_number, bracket_name, rate_percent, annual_from, annual_to, monthly_from, monthly_to, effective_from, effective_to) VALUES (?,?,?,?,?,?,?,?,NULL)");
        foreach ($tiers as $i => $t) {
            $last = ($i === $cnt - 1);
            $ins->execute([$i + 1, $last ? 'ما زاد' : 'الشطر ' . ($ord[$i] ?? ('رقم ' . ($i + 1))), $t['taux'], $t['de'], $last ? null : $t['a'],
                (int)round($t['de'] / 12), $last ? null : (int)round($t['a'] / 12), $from]);
        }
        if ($withDed) {
            $p = $d['abattement_personnel']; $c = $d['abattement_conjoint']; $k = $d['abattement_enfant'];
            $rows = ['celibataire' => $p, 'marie_sans_enfants' => $p + $c, 'marie_1_enfant' => $p + $c + $k, 'marie_2_enfants' => $p + $c + 2 * $k,
                'marie_3_enfants' => $p + $c + 3 * $k, 'marie_4_enfants' => $p + $c + 4 * $k, 'marie_5_enfants' => $p + $c + 5 * $k];
            $insD = $db->prepare("INSERT INTO family_tax_deductions (social_status, social_status_ar, social_status_fr, annual_deduction, effective_from) VALUES (?,?,?,?,?)");
            foreach ($rows as $st => $amt) { $insD->execute([$st, socialStatusLabel($st, 'ar'), socialStatusLabel($st, 'fr'), $amt, $from]); $dedIds[] = (int)$db->lastInsertId(); }
        }
        $db->prepare("UPDATE tax_law_docs SET status = 'applique', lecture = ?, applied = ?, effective_from = ?, applied_at = NOW() WHERE id = ?")
           ->execute([json_encode($d, JSON_UNESCAPED_UNICODE), json_encode(['from' => $from, 'tiers' => $cnt, 'ded_ids' => $dedIds], JSON_UNESCAPED_UNICODE), $from, $docId]);
        $db->commit();
    } catch (Throwable $ex) { if ($db->inTransaction()) $db->rollBack(); return [false, 'تعذّر الحفظ: ' . mb_substr($ex->getMessage(), 0, 160)]; }
    msaLookupFlush();
    $n = (int)recalcSalariesInRange($db, $from, null);
    try { logAudit('tax_law_apply', 'tax_law_docs', $docId, null, ['from' => $from, 'tiers' => $cnt, 'deductions' => $withDed ? 1 : 0, 'recalc' => $n]); } catch (Throwable $e) {}
    return [true, $n];
}

/** التراجع عن ورقة معتمَدة: يشيل ما كتبته فقط ويعيد الحساب. */
function taxLawCancel(PDO $db, array $doc): array {
    $a = json_decode((string)($doc['applied'] ?? ''), true);
    if (($doc['status'] ?? '') !== 'applique' || !is_array($a) || empty($a['from'])) {
        $db->prepare("UPDATE tax_law_docs SET status = 'annule' WHERE id = ?")->execute([(int)$doc['id']]);
        return [true, 0];
    }
    try {
        $db->beginTransaction(); msaLookupFlush();
        $db->prepare("DELETE FROM tax_brackets WHERE effective_from = ?")->execute([$a['from']]);
        $ids = array_filter(array_map('intval', (array)($a['ded_ids'] ?? [])));
        if ($ids) $db->exec("DELETE FROM family_tax_deductions WHERE id IN (" . implode(',', $ids) . ")");
        $db->prepare("UPDATE tax_law_docs SET status = 'annule' WHERE id = ?")->execute([(int)$doc['id']]);
        $db->commit();
    } catch (Throwable $ex) { if ($db->inTransaction()) $db->rollBack(); return [false, 'تعذّر التراجع: ' . mb_substr($ex->getMessage(), 0, 160)]; }
    msaLookupFlush();
    $n = (int)recalcSalariesInRange($db, $a['from'], null);
    try { logAudit('tax_law_cancel', 'tax_law_docs', (int)$doc['id'], null, ['from' => $a['from'], 'recalc' => $n]); } catch (Throwable $e) {}
    return [true, $n];
}

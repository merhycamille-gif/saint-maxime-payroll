<?php
/**
 * ⚖️🤖 التوزين التلقائي لموازنة وزارة التربية + التثبيت (2026-12-01)
 *   طلبه: «ليش ما توزن لحالها» ⇒ «بدّي إذا تغيّر شي بالراتب أو القسط أو عدد الأولاد أو أيّ شي توزن حالها ضمن القانون»
 *         + «وقت بطبعها تشوفها مش معناتا انبعتت للوزارة» ⇒ التثبيت بكبسة فقط، لا بالطباعة.
 *         + «إذا ما طلع عندك ميزان واحتجت إلى مصروف راتب: بتحطّ راهبة أو بتزيد راتب الراهبات ضمن المنطق» + «بهمّ تكون ضمن القانون».
 *   القانون 515: أ+ب ≥ 65٪ · ج ≤ 35٪ (ج ≤ (أ+ب)×35/65) · نهاية خدمة المتعاقدين ≥ أجور شهرهم · الإيرادات بعد المنح = النفقات.
 *   الواقع لا يُمسّ: الرواتب (من برنامج الرواتب)، الأقساط، عدد الأولاد، المنح، باقي بنود د وبنود ج المكتوبة (غير المساعدات و«مختلفة»).
 *   يُضبَط بالترتيب: ① بند ج (المساعدات مدوَّرة 50م + الكسر على «مختلفة») حتى سقفه ② نهاية الخدمة بين حدّها الأدنى القانوني وسقفها (رقمها يوم التشغيل / آخر رقم كتبه)
 *                    ③ رواتب الراهبات (الإداريون خارج الرواتب المكتوبون بالموازنة — لا يُخترَع اسم): تزيد فقط حين لا يركب الميزان بدونها وتنزل أوّلاً حين ينقص الإيراد، كل راهبة ≤ 175 مليوناً بالشهر.
 *   القاعدتان (طريقته المعتمدة 17/11): ccap = ج على السقف والفرق على نهاية الخدمة · aid = نهاية الخدمة ثابتة والفرق على بند ج.
 *   التوزين لا يعمل إلّا إذا data.auto.on (لا يمسّ موازنات السنين السابقة) ولا على موازنة مثبّتة (data.frozen).
 */
function meheAutoModes(): array {
    return ['ccap' => 'بند ج على سقف 35٪ والفرق على نهاية الخدمة (ثمّ رواتب الراهبات إذا لزم)', 'aid' => 'نهاية الخدمة ثابتة والفرق على بند ج (ثمّ رواتب الراهبات إذا لزم)'];
}
function meheAutoMode(array $d): string { $m = (string)($d['auto']['mode'] ?? 'ccap'); if ($m === 'nun') $m = 'aid'; return isset(meheAutoModes()[$m]) ? $m : 'ccap'; }
/** سقف راتب الراهبة بالشهر بالموازنة («ضمن المنطق»: أعلى رقم اعتمده هو، مكسيموس 17/11). */
function meheNunMax(): float { return 175000000.0; }
/** الحدّ الأدنى القانوني لنهاية خدمة المتعاقدين = أجور شهرهم (نفس حسبة أدوات 17/11). */
function meheConMin(array $p): float {
    $c = 0.0; foreach ((array)($p['con'] ?? []) as $r) $c += (float)($r['base'] ?? 0) + (float)($r['extra_ll'] ?? 0) + (float)($r['bonus'] ?? 0) + (float)($r['tasks_ll'] ?? 0);
    return $c;
}
/** قانونية الآن: موزونة + ج ضمن 35٪ + نهاية خدمة المتعاقدين لا تقلّ عن أجور شهرهم. */
function meheAutoLegal(array $d, array $p, array $s): bool {
    return abs($s['diffL']) < 1 && abs($s['diffU']) < 1 && $s['okRatio'] && (float)($d['expenses']['eos_contr']['ll'] ?? 0) >= meheConMin($p) - 0.5;
}
/** بصمة الأرقام «الواقع» — لمعرفة ما الذي تغيّر منذ آخر توزين (الرواتب بلا رواتب الراهبات). */
function meheAutoSig(array $d, array $s): array {
    $dAll = 0.0; foreach ($s['D'] as $r) $dAll += (float)$r[1];
    $nun = 0.0; foreach (meheAutoNuns($d) as $i) $nun += meheNunPay($d, $i) * 12;
    return ['ab' => round($s['abL'] - $nun), 'rev' => round($s['revAfterLL']), 'st' => (int)$s['students'], 'do' => round($dAll - (float)($d['expenses']['eos_contr']['ll'] ?? 0))];
}
/** ⚖️ (2026-12-02 «ما بدها أرقام باليد الخاضعين لقانون العمل… منحطّون واضحين بالبرنامج») — المصدر الواحد لخانتَي «الهيكل الإداري»:
 *  عدد الإداريين / المستخدمين الخاضعين لقانون العمل = موظفو الرواتب غير الأساتذة حسب «نوع الوظيفة» بملفّهم (لا رقم يُكتب باليد).
 *  إداري: مدير/مسؤول/سكرتير/محاسب/ناظر/مساعِدة اجتماعية/ممرّضة/أمين مكتبة · مستخدم: تنظيفات/ناطور/سائق/مطبخ/صيانة.
 *  بلا نوع وظيفة = تنظيفات (قراره). وظيفة بنصّ حرّ: مستخدم إن دلّ اسمها على عمل يدوي، وإلّا إداري. الراهبات خارج الخانتين (meheStaffMgmt). */
function meheLawClass(string $job, string $label = ''): string {
    $j = trim($job);
    if ($j === '') return 'worker';
    if (in_array($j, ['chauffeur', 'nettoyage', 'maintenance', 'concierge', 'cuisine'], true)) return 'worker';
    if (in_array($j, ['directeur', 'directrice', 'responsable', 'secretaire', 'comptable', 'surveillant', 'assistante_sociale', 'infirmiere', 'bibliothecaire'], true)) return 'admin';
    return preg_match('/تنظيف|نظاف|ناطور|حارس|سائق|شوفير|طبّاخ|طباخ|مطبخ|عامل|صيانة|بستان|حاجب|nettoy|entretien|chauff|concierge|gardien|cuisin|jardin|ouvri/iu', $j . ' ' . $label) ? 'worker' : 'admin';
}
/** يرجّع ['admin' => عدد, 'worker' => عدد, 'admin_by' => [الوظيفة => عدد], 'worker_by' => […]] من صفوف الإداريين بالموازنة ($p['adm']). */
function meheLawCounts(array $d, array $p): array {
    $o = ['admin' => 0, 'worker' => 0, 'admin_by' => [], 'worker_by' => []];
    foreach ((array)($p['adm'] ?? []) as $a) {
        $label = trim((string)($a['admin_mode'] ?? ''));
        if (!empty($a['manual'])) {                                                              // خارج الرواتب: الراهبة لا تُعدّ هنا؛ غيرها حسب دورها المكتوب
            if (preg_match('/^\s*(الأخت|الاخت|الأم|الام|الأمّ)\s/u', (string)($a['name'] ?? '') . ' ')) continue;
            $cls = meheLawClass($label !== '' ? $label : 'إداري', $label);
        } else {
            $job = array_key_exists('job', $a) ? (string)$a['job'] : $label;                    // صفوف موازنة مثبَّتة قديمة بلا «job»: من نصّ الدور
            $cls = meheLawClass($job, $label);
            if (trim($job) === '') $label = 'تنظيفات (بلا نوع وظيفة بالملفّ)';
        }
        $o[$cls]++; $o[$cls . '_by'][$label] = ($o[$cls . '_by'][$label] ?? 0) + 1;
    }
    return $o;
}
/** 👩‍🏫 (2026-12-02 «الراهبات ما بيخضعو لا لقانون العمل ولا لأيّ قانون، بس بينعدّو ضمن عدد القائمين بالإدارة التعليمية») — المصدر الواحد:
 *  عدد القائمين بالإدارة التعليمية = عدد الراهبات بجدول الإداريين (لا رقم يُكتب باليد). يُستعمل بالصفحة والطباعة والإكسل وتعبئة المنصّة والإجمالي. */
function meheStaffMgmt(array $d): int { return count(meheAutoNuns($d)); }
/** فهارس الراهبات بين الإداريين خارج الرواتب (الاسم يبدأ بـ«الأخت/الأم»). */
function meheAutoNuns(array $d): array {
    $o = []; foreach ((array)($d['manual_admins'] ?? []) as $i => $m) if (preg_match('/^\s*(الأخت|الاخت|الأم|الام|الأمّ)\s/u', (string)($m['name'] ?? '') . ' ')) $o[] = $i;
    return $o;
}
function meheNunPay(array $d, $i): float { return (float)($d['manual_admins'][$i]['base'] ?? 0) + (float)($d['manual_admins'][$i]['extra_ll'] ?? 0); }
/** يضبط مجموع رواتب الراهبات الشهري إلى $target: الزيادة على صاحبة أقلّ راتب مدفوع أوّلاً (حتى السقف) ثمّ الباقيات ثمّ مَن بلا راتب بترتيب اللائحة؛ النقص من صاحبة أقلّ راتب أوّلاً. */
function meheNunSet(array &$d, float $target): void {
    $ix = meheAutoNuns($d); $max = meheNunMax(); $cur = 0.0; foreach ($ix as $i) $cur += meheNunPay($d, $i);
    $delta = round($target - $cur); if (abs($delta) < 1) return;
    $paid = array_values(array_filter($ix, fn($i) => meheNunPay($d, $i) > 0.5)); $unpaid = array_values(array_filter($ix, fn($i) => meheNunPay($d, $i) <= 0.5));
    usort($paid, fn($a, $b) => meheNunPay($d, $a) <=> meheNunPay($d, $b) ?: $a <=> $b);
    foreach (($delta > 0 ? array_merge($paid, $unpaid) : $paid) as $i) {
        if (abs($delta) < 1) break;
        $pay = meheNunPay($d, $i); $x = $delta > 0 ? min($delta, max(0.0, $max - $pay)) : -min(-$delta, $pay);
        if (abs($x) < 1) continue;
        $ex = (float)($d['manual_admins'][$i]['extra_ll'] ?? 0) + $x;
        if ($ex < 0) { $d['manual_admins'][$i]['base'] = max(0.0, (float)($d['manual_admins'][$i]['base'] ?? 0) + $ex); $ex = 0.0; }
        $d['manual_admins'][$i]['extra_ll'] = $ex; $delta -= $x;
    }
}
/**
 * خطّة التوزين (بلا حفظ). يرجع ok (الموازنة قانونية بعد الخطّة)، changed، data/p/s الجديدة، changes [[label, old, new]]، notes، why (سبب التعذّر).
 */
function meheAutoPlan(PDO $db, array $ids, string $sy, array $d, array $p, array $s): array {
    $res = ['ok' => false, 'changed' => false, 'data' => $d, 'p' => $p, 's' => $s, 'changes' => [], 'notes' => [], 'why' => ''];
    if (meheAutoLegal($d, $p, $s)) { $res['ok'] = true; return $res; }
    if (abs($s['diffU']) >= 1 || $s['abU'] > 0.5 || $s['cSumU'] > 0.5 || abs($s['revAfterUSD']) > 0.5) { $res['why'] = 'الموازنة فيها مبالغ بالدولار — التوزين التلقائي يعمل على الليرة فقط'; return $res; }
    $mode = meheAutoMode($d); $items = meheExpenseItems(); $n = $d; $pn = $p; $sn = $s; $notes = []; $f = fn($v) => number_format((float)$v);
    $eos0 = (float)($d['expenses']['eos_contr']['ll'] ?? 0); $R = (float)$s['revAfterLL'];
    $dAll = 0.0; foreach ($s['D'] as $r) $dAll += (float)$r[1]; $dOther = $dAll - $eos0;
    $nuns = meheAutoNuns($d); $nCur = 0.0; foreach ($nuns as $i) $nCur += meheNunPay($d, $i); $nMax = count($nuns) * meheNunMax(); $m = 12.0;
    $ab0 = (float)$s['abL'] - $m * $nCur;                 // أ+ب بلا رواتب الراهبات (تقدير خطّي؛ الحسبة النهائية من الملخّص الفعلي)
    $con = meheConMin($p); $S = $R - $ab0 - $dOther;      // ما يتوزّع على: رواتب الراهبات + نهاية الخدمة + بند ج
    $eosCap = max($con, (float)($d['auto']['eos_cap'] ?? $eos0), $mode === 'aid' ? $eos0 : 0.0);
    [$eosLo, $eosHi] = $mode === 'ccap' ? [$con, $eosCap] : [max($con, $eos0), max($con, $eos0)];
    if ($S < $con - 0.5) {
        $short = $con - $S; $pay = (int)$s['payers'];
        $res['why'] = 'الإيرادات لا تكفي الرواتب والحدّ الأدنى القانوني لنهاية الخدمة (حتى بلا رواتب راهبات وبلا مصاريف تشغيلية): ينقص ' . $f($short) . ' ل.ل' . ($pay > 0 ? ' — يعني القسط الوسطي لازم يزيد ' . $f(ceil($short / $pay / 1000) * 1000) . ' ل.ل على كل تلميذ دافع (' . $pay . ')، أو تنزل الرواتب' : '');
        return $res;
    }
    // ③ رواتب الراهبات: تتغيّر فقط إذا لا يركب الميزان بدونها
    //    N = مجموعها الشهري. مع ج على سقفه: m·N·(1+35/65) = S − نهاية الخدمة − أ+ب(بلا راهبات)×35/65
    $capOf = fn(float $nn) => floor(($ab0 + $m * $nn) * 35 / 65); $kN = $m * (1 + 35 / 65); $b0 = $ab0 * 35 / 65;
    $lo = ($S - $eosHi - $b0) / $kN;                      // أدنى مجموع يبقي نهاية الخدمة ≤ سقفها (وج على السقف)
    $hi = ($S - $eosLo - $b0) / $kN;                      // أعلى مجموع يبقي نهاية الخدمة ≥ حدّها الأدنى (وج على السقف)
    $N = $nCur;
    if ($N > $hi) $N = floor($hi / 1000) * 1000;          // نقص ⇒ رواتب الراهبات تنزل قبل أن ينزل بند ج عن سقفه
    if ($N < $lo) $N = ceil($lo / 1000) * 1000;           // فائض لا يسعه ج ولا نهاية الخدمة ⇒ رواتب راهبات (الأخير يغلب: ج لا يتخطّى سقفه)
    $N = min($nMax, max(0.0, $N));
    if ($N > $nCur + 0.5) $notes[] = 'الفائض أكبر من سقف بند ج ونهاية الخدمة ⇒ زادت رواتب الراهبات (قاعدتك: الراتب للراهبة حين لا يركب الميزان بدونه)';
    if ($N < $nCur - 0.5) $notes[] = 'المصروف زاد أو الإيراد نقص ⇒ نزلت رواتب الراهبات أوّلاً';
    if ($N >= $nMax - 0.5 && $S - $m * $N > $capOf($N) + $eosHi + 0.5) $notes[] = $nuns ? 'الراهبات وصلن إلى السقف (' . $f(meheNunMax()) . ' بالشهر) ⇒ الباقي ذهب إلى نهاية الخدمة فوق رقمها المعتاد' : 'لا راهبات بلائحة هذه الموازنة ⇒ الفائض ذهب إلى نهاية الخدمة فوق رقمها المعتاد';
    if (abs($N - $nCur) >= 1) { meheNunSet($n, $N); $pn = mehePayroll($db, $ids, $sy, $n); $sn = meheSummary($n, $pn); $con = meheConMin($pn); if ($mode === 'ccap') $eosLo = $con; }
    $AB = (float)$sn['abL']; $cap = floor($AB * 35 / 65); $T = $R - $AB - $dOther;   // الفعلي: ما يبقى لبند ج + نهاية الخدمة
    if ($T < $con - 0.5) { $res['why'] = 'الإيرادات لا تكفي الرواتب والحدّ الأدنى القانوني لنهاية الخدمة: ينقص ' . $f($con - $T) . ' ل.ل'; return $res; }
    if ($mode === 'ccap') { $C = min($cap, $T - $con); $eos = $T - $C; if ($C < $cap - 0.5) $notes[] = 'نهاية الخدمة عند حدّها الأدنى القانوني، فبند ج تحت السقف'; }
    else {
        $eos = max($con, $eos0); if ($eos > $eos0 + 0.5) $notes[] = 'نهاية الخدمة رُفعت إلى حدّها الأدنى القانوني (أجور شهر المتعاقدين)';
        $C = $T - $eos;
        if ($C > $cap) { $C = $cap; $eos = $T - $C; }
        if ($C < 0) { $eos = max($con, $T); $C = $T - $eos; $notes[] = 'المصاريف التشغيلية صفر ⇒ النقص أُخذ من نهاية الخدمة'; }
    }
    $C = round($C); $eos = round($eos);
    // ① توزيع ج: الفرق على «مساعدات التلامذة» مدوَّرة لـ50 مليوناً والكسر على «مصاريف تشغيلية مختلفة»؛ باقي بنود ج كما كُتبت. لا يكفي ⇒ كل البنود بنسبها.
    $cKeys = []; foreach ($items as $k => $it) if ($it[1] === 'ج') $cKeys[] = $k;
    $fixed = 0.0; foreach ($cKeys as $k) if ($k !== 'aid' && $k !== 'misc') $fixed += (float)($n['expenses'][$k]['ll'] ?? 0);
    $rest = $C - $fixed; $U = 50000000;
    if ($rest >= 0) { $aid = floor($rest / $U) * $U; $n['expenses']['aid'] = ['ll' => $aid, 'usd' => 0]; $n['expenses']['misc'] = ['ll' => $rest - $aid, 'usd' => 0]; }
    else {
        $cur = []; foreach ($cKeys as $k) if ($k !== 'misc' && (float)($n['expenses'][$k]['ll'] ?? 0) > 0) $cur[$k] = (float)$n['expenses'][$k]['ll'];
        $sumCur = array_sum($cur); $sum = 0.0;
        if ($sumCur > 0) foreach ($cur as $k => $v) { $x = floor($v * $C / $sumCur / $U) * $U; $n['expenses'][$k] = ['ll' => $x, 'usd' => 0]; $sum += $x; }
        $n['expenses']['misc'] = ['ll' => $C - $sum, 'usd' => 0];
        $notes[] = 'المساعدات لا تكفي لسدّ الفرق ⇒ بنود ج كلّها نزلت بنسبها';
    }
    $n['expenses']['eos_contr'] = ['ll' => $eos, 'usd' => (float)($d['expenses']['eos_contr']['usd'] ?? 0)];
    $sn = meheSummary($n, $pn);
    if (!meheAutoLegal($n, $pn, $sn)) { $res['why'] = 'تعذّر التوزين ضمن القانون (فرق ' . $f($sn['diffL']) . ' ل.ل، ج ' . $sn['pctC'] . '٪) — لم يتغيّر شيء'; return $res; }
    $ch = [];
    foreach ($nuns as $i) { $o = meheNunPay($d, $i); $v = meheNunPay($n, $i); if (abs($o - $v) >= 1) $ch[] = ['راتب ' . (string)$d['manual_admins'][$i]['name'] . ' (بالشهر)', $o, $v]; }
    foreach (array_merge($cKeys, ['eos_contr']) as $k) { $o = (float)($d['expenses'][$k]['ll'] ?? 0); $v = (float)($n['expenses'][$k]['ll'] ?? 0); if (abs($o - $v) >= 1) $ch[] = [$items[$k][0], $o, $v]; }
    return ['ok' => true, 'changed' => (bool)$ch, 'data' => $n, 'p' => $pn, 's' => $sn, 'changes' => $ch, 'notes' => $notes, 'why' => ''];
}
/** نصّ «شو اللي تغيّر» بين بصمتين. */
function meheAutoCause(?array $old, array $new): string {
    if (!$old) return '';
    $t = []; $f = fn($v) => ($v > 0 ? '+' : '−') . number_format(abs($v));
    if (abs($new['ab'] - (float)($old['ab'] ?? 0)) >= 1) $t[] = 'الرواتب وتوابعها ' . $f($new['ab'] - (float)$old['ab']);
    if ((int)$new['st'] !== (int)($old['st'] ?? 0)) $t[] = 'عدد الأولاد ' . $f($new['st'] - (int)$old['st']);
    if (abs($new['rev'] - (float)($old['rev'] ?? 0)) >= 1) $t[] = 'الإيرادات ' . $f($new['rev'] - (float)$old['rev']);
    if (abs($new['do'] - (float)($old['do'] ?? 0)) >= 1) $t[] = 'بنود د الأخرى ' . $f($new['do'] - (float)$old['do']);
    return implode(' · ', $t);
}
/**
 * يوزّن ويحفظ إن لزم. $save = false (حساب قراءة فقط) ⇒ يوزّن بالذاكرة فقط للعرض. يعدّل $data و $p بالمرجع.
 * يرجع null (لا شيء: غير مفعَّل / مثبّتة / قانونية) أو ['ok' => bool, 'why', 'changes', 'cause', 'notes'].
 */
function meheAutoRun(PDO $db, array $ids, string $sy, array &$data, array &$p, bool $save = true): ?array {
    if (empty($data['auto']['on']) || !empty($data['frozen'])) return null;
    $s = meheSummary($data, $p);
    if (meheAutoLegal($data, $p, $s)) return null;
    // رقم نهاية الخدمة كتبه المدير بيده بعد آخر توزين ⇒ هو سقفها الجديد
    $eosNow = (float)($data['expenses']['eos_contr']['ll'] ?? 0);
    if (isset($data['auto']['eos_set']) && abs($eosNow - (float)$data['auto']['eos_set']) >= 1) $data['auto']['eos_cap'] = $eosNow;
    $plan = meheAutoPlan($db, $ids, $sy, $data, $p, $s);
    if (!$plan['ok']) return ['ok' => false, 'why' => $plan['why'], 'changes' => [], 'cause' => '', 'notes' => []];
    if (!$plan['changed']) return null;
    $sig = meheAutoSig($plan['data'], $plan['s']); $cause = meheAutoCause(is_array($data['auto']['sig'] ?? null) ? $data['auto']['sig'] : null, $sig);
    $entry = ['at' => date('Y-m-d H:i'), 'cause' => $cause, 'changes' => $plan['changes'], 'notes' => $plan['notes'], 'pct' => $plan['s']['pctAB']];
    $au = $data['auto']; $data = $plan['data']; $p = $plan['p']; $data['auto'] = $au;
    $log = is_array($au['log'] ?? null) ? $au['log'] : []; array_unshift($log, $entry);
    $data['auto']['log'] = array_slice($log, 0, 12); $data['auto']['sig'] = $sig; $data['auto']['eos_set'] = (float)$data['expenses']['eos_contr']['ll'];
    if (!isset($data['auto']['eos_cap'])) $data['auto']['eos_cap'] = $eosNow;
    if ($save) meheSave($db, $ids, $sy, $data);
    return ['ok' => true, 'why' => '', 'changes' => $plan['changes'], 'cause' => $cause, 'notes' => $plan['notes']];
}
/** 📌 تثبيت: الموازنة كما هي الآن (مع جداول الرواتب) لا تتغيّر بعدها. يرجع رسالة خطأ أو ''. */
function meheFreeze(PDO $db, array $ids, string $sy, array &$data, string $by): string {
    if (!empty($data['frozen'])) return 'الموازنة مثبّتة أصلاً';
    $p = mehePayroll($db, $ids, $sy, $data); $s = meheSummary($data, $p);
    if (!meheAutoLegal($data, $p, $s)) return 'الموازنة مش موزونة ضمن القانون — ما فيها تتثبّت هيك';
    $data['frozen'] = ['at' => date('Y-m-d H:i'), 'by' => $by, 'ab' => round($s['abL']), 'rev' => round($s['revAfterLL']), 'p' => $p];
    meheSave($db, $ids, $sy, $data);
    return '';
}
function meheUnfreeze(PDO $db, array $ids, string $sy, array &$data): void { unset($data['frozen']); meheSave($db, $ids, $sy, $data); }
/** الرواتب الحيّة لموازنة مثبّتة (للمقارنة بما أُرسل). */
function mehePayrollLive(PDO $db, array $ids, string $sy, array $data): array { unset($data['frozen']); return mehePayroll($db, $ids, $sy, $data); }

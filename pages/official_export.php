<?php
/**
 * تصدير النماذج الحكومية الرسمية بتعبئة قالب المستخدم الأصلي (Excel) تلقائياً → PDF/Excel طبق الأصل.
 * نقطة مستقلّة بلا header (حتى لا تُرسَل الترويسة قبل بثّ الملف).
 *   ?form=cnss_contrib_monthly&month=&year=&format=pdf|xlsx
 */
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/report_helpers.php';
require_once __DIR__ . '/../includes/report_export.php';
requireLogin();

$db = getDB();
$form = $_GET['form'] ?? '';
$format = ($_GET['format'] ?? 'pdf') === 'xlsx' ? 'xlsx' : 'pdf';
msaTypeYear((string)($_GET['school_year'] ?? activeSchoolYear()));   // 🔁 الفئة بصفة السنة المعروضة
$month = (int)($_GET['month'] ?? date('n'));
$year = (int)($_GET['year'] ?? date('Y'));
/* =====================================================================
 * 🏛️ تسوية الضمان السنوية طبق الأصل (2026-08-26): قالب المستخدم الرسمي نفسه
 * «تسوية الضمان 2025 القديس مكسيموس.xlsx» بأوراقه الأربع (فقرة 50 + التسوية +
 * الرواتب والاجور + التصريح الاسمي) يُعبَّأ من monthly_salaries لسنة ميلادية
 * ولمدارس تُختار بحرّية (كل مدرسة لحالها أو ذوات رقم الضمان المشترك مع بعض).
 * 🔴 عدد الأسطر طبق الأصل: كتل 19 سطراً يليها «المجموع» — حتى 38 شخصاً القالب
 * كما هو حرفياً (الكتلة الثالثة صفرية مثل ملفه)؛ أكثر من ذلك تُستنسَخ كتل
 * إضافية بنفس التنسيق قبل الكتلة الصفرية ويصير المجموع العام قيماً محسوبة.
 * صيَغ القالب نفسها تبقى حيّة (A العدّاد، P=O×8.5٪، المجاميع، والتصريح (ب)
 * يقرأ من O68/Q68/R68) — لا نكتب فوق أي خلية صيغة إلا المجموع العام عند التوسّع.
 * =================================================================== */
if ($form === 'cnss_taswiya') {
    $fy = (int)($_GET['fy'] ?? mofDefaultFy());
    $selIds = array_values(array_filter(array_map('intval', explode(',', (string)($_GET['schools'] ?? '')))));
    if (!$selIds && currentSchool()) $selIds = [(int)currentSchool()['id']];
    if (!$selIds) { http_response_code(400); exit('اختر مدرسة واحدة على الأقل'); }
    $data = cnssTaswiyaData($db, $fy, $selIds);
    $persons = $data['persons'];
    require_once __DIR__ . '/../includes/filings.php';
    $data['monthly'] = filingsTaswiya($db, $fy, $selIds, $data['monthly'])['monthly'];   // 🏛️ 17/12/2026: (أ) = المصرَّح عنه فعلاً (الفصل بشهره الأخير)

    // ترويسة المؤسسة: مدرسة واحدة = اسمها؛ مجموعة رقم مشترك = اسم صاحب العمل الرسمي (cnssEmployerSchool)
    $selSchools = $db->query("SELECT * FROM schools WHERE id IN (" . implode(',', $selIds) . ")")->fetchAll(PDO::FETCH_ASSOC);
    $keys = array_unique(array_map(fn($s) => cnssEmployerNumberKey($s['nssf_employer_number'] ?? ''), $selSchools));
    $empSchool = cnssEmployerSchool($selSchools[0] ?? null);
    $empName = (count($selSchools) === 1) ? (string)($selSchools[0]['name_ar'] ?? '')
             : ((count($keys) === 1) ? (string)($empSchool['name_ar'] ?? '') : (string)($selSchools[0]['name_ar'] ?? ''));
    $numParts = preg_split('/[^0-9]+/', arabicDigitsFr($selSchools[0]['nssf_employer_number'] ?? ''), -1, PREG_SPLIT_NO_EMPTY);
    $np1 = $numParts[0] ?? ''; $np2 = $numParts[1] ?? ''; $np3 = $numParts[2] ?? '';

    // كتل الجدول الملحق: القالب فيه كتلتا بيانات (8-26 و28-46) + كتلة صفرية (48-66)
    $need = count($persons);
    $extraBlocks = max(0, (int)ceil(max(0, $need - 38) / 19)); // كل كتلة إضافية 19 سطراً
    $delta = $extraBlocks * 20;

    $tmpTs = tempnam(sys_get_temp_dir(), 'tsw') . '.xlsx';
    if (!@copy(__DIR__ . '/../assets/templates/cnss_taswiya.xlsx', $tmpTs)) { http_response_code(500); exit('template?'); }
    $zipTs = new ZipArchive();
    if ($zipTs->open($tmpTs) !== true) { http_response_code(500); exit('zip?'); }

    // خرائط أوراق القالب بالاسم (التصريح الاسمي باسمه الأصلي بمسافة أخيرة)
    $wbxTs = (string)$zipTs->getFromName('xl/workbook.xml');
    $relsTs = (string)$zipTs->getFromName('xl/_rels/workbook.xml.rels');
    $rid2fileTs = [];
    if (preg_match_all('#Id="(rId\d+)"[^>]*Target="(worksheets/sheet\d+\.xml)"#', $relsTs, $mmTs, PREG_SET_ORDER)) {
        foreach ($mmTs as $mTs) $rid2fileTs[$mTs[1]] = 'xl/' . $mTs[2];
    }
    $name2fileTs = [];
    if (preg_match_all('#<sheet name="([^"]+)"[^>]*r:id="(rId\d+)"#', $wbxTs, $mmTs, PREG_SET_ORDER)) {
        foreach ($mmTs as $mTs) { if (isset($rid2fileTs[$mTs[2]])) $name2fileTs[$mTs[1]] = $rid2fileTs[$mTs[2]]; }
    }
    $sh3path = $name2fileTs['الرواتب والاجور'] ?? 'xl/worksheets/sheet3.xml';
    $x3 = (string)$zipTs->getFromName($sh3path);

    // === التوسّع: استنساخ كتلة البيانات الثانية (28-47) كتلاً حرفية قبل الكتلة الصفرية ===
    if ($extraBlocks > 0) {
        $grab = function ($rn) use ($x3) {
            return preg_match('#<row r="' . $rn . '"[^>]*(?:/>|>.*?</row>)#s', $x3, $g) ? $g[0] : '';
        };
        $stripF = fn($s) => preg_replace(['#<f\b[^>]*>.*?</f>#s', '#<f\b[^>]*/>#'], '', $s);
        $renum = function ($s, $lo, $hi, $d) {
            return preg_replace_callback('/(r="[A-Z]{0,3}|\$?[A-Z]{1,2}\$?)(\d+)/',
                function ($mm2) use ($lo, $hi, $d) {
                    $n = (int)$mm2[2];
                    return $mm2[1] . (($n >= $lo && $n <= $hi) ? ($n + $d) : $n);
                }, $s);
        };
        // 🎨 «ليش عم يطلع هيك التابلو» (p1 2026-08-26): النسخ الحرفي لصفوف الكتلة الثانية كان
        // يرث رقعها التنسيقية (صفوف s=253/255 وبولد شاذ بصف 7878093) فتطلع الكتل الإضافية
        // مرقّعة. الحل: صف نموذجي واحد موحّد (الصف 30 — الستايل الأكثر شيوعاً s=4) مفرّغ من
        // القيم والصيَغ، يتكرر لكل صفوف البيانات المستنسخة؛ وسطر «المجموع» من صف 47 كما هو.
        $rowTpl = preg_replace(['#<v>[^<]*</v>#', '#<is>.*?</is>#s'], '', $stripF($grab(30)));
        $subTpl = $stripF($grab(47)); // يبقي «المجموع» بخانة الاسم وقيمه تُكتب فوقها
        $clones = '';
        for ($i = 0; $i < $extraBlocks; $i++) {
            for ($r = 0; $r < 19; $r++) {
                $clones .= $renum($rowTpl, 30, 30, (48 + 20 * $i + $r) - 30);
            }
            $clones .= $renum($subTpl, 47, 47, 20 + 20 * $i);
        }
        // إزاحة الكتلة الصفرية والمجموع العام (48..70 → +delta) مع إزاحة مراجع صيَغها الداخلية
        if (!preg_match('#<row r="48".*</sheetData>#s', $x3, $tailM)) { http_response_code(500); exit('tail?'); }
        $tail = str_replace('</sheetData>', '', $tailM[0]);
        $tailShifted = $renum($tail, 48, 70, $delta);
        $x3 = str_replace($tailM[0], $clones . $tailShifted . '</sheetData>', $x3);
        // مدى الورقة
        $x3 = preg_replace('/<dimension ref="A1:T\d+"/', '<dimension ref="A1:T' . (70 + $delta) . '"', $x3, 1);
        // 🔴 مراجع الصيَغ المشتركة («انت شوف وصلح» 2026-08-26 — Excel كان يعتبر ملف التوسّع
        // معطوباً ويطلب «إصلاحاً» يخرّب التنسيق): مجموعة العدّاد A (si=1) رئيسها بالكتل غير
        // المزاحة (ref="A17:A62") وأعضاؤها المزاحون صاروا بصفوف 368+ خارج المدى المعلن.
        // نعيد كتابة مدى كل مجموعة مشتركة ليطابق أعضاءها الفعليين (أدنى صف : أعلى صف).
        $siRows = [];
        if (preg_match_all('#<c r="[A-Z]+(\d+)"[^>]*><f t="shared"[^>]* si="(\d+)"#', $x3, $siM, PREG_SET_ORDER)) {
            foreach ($siM as $sm3) $siRows[$sm3[2]][] = (int)$sm3[1];
        }
        $x3 = preg_replace_callback('#(<f t="shared" ref=")([A-Z]+)(\d+):([A-Z]+)(\d+)(" si=")(\d+)(")#',
            function ($rf) use ($siRows) {
                $rows = $siRows[$rf[7]] ?? [];
                if (!$rows) return $rf[0];
                return $rf[1] . $rf[2] . min($rows) . ':' . $rf[4] . max($rows) . $rf[6] . $rf[7] . $rf[8];
            }, $x3);
    }
    // صيَغ تُجرَّد من القالب دائماً (D4 المكسورة بالتصريح، والمجموع العام عند التوسّع) —
    // يُحذف calcChain مع أثريه بأنواع المحتوى والعلاقات (العلاقة اليتيمة وحدها كانت تكفي
    // لتحذير «إصلاح» يخرّب التنسيق) ليعيد Excel بناءه بصمت عند الفتح
    $zipTs->deleteName('xl/calcChain.xml');
    $ct = (string)$zipTs->getFromName('[Content_Types].xml');
    $zipTs->addFromString('[Content_Types].xml', str_replace('<Override PartName="/xl/calcChain.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.calcChain+xml"/>', '', $ct));
    $relsWb = (string)$zipTs->getFromName('xl/_rels/workbook.xml.rels');
    $relsWb2 = preg_replace('#<Relationship[^>]*Target="calcChain\.xml"[^>]*/>#', '', $relsWb);
    if ($relsWb2 !== null && $relsWb2 !== $relsWb) $zipTs->addFromString('xl/_rels/workbook.xml.rels', $relsWb2);

    // === خانات الجدول الملحق ===
    // صفوف البيانات المتاحة بالترتيب: 8-26، 28-46، ثم صفوف الكتل المستنسخة
    $dataRows = [];
    for ($r = 8; $r <= 26; $r++) $dataRows[] = $r;
    for ($r = 28; $r <= 46; $r++) $dataRows[] = $r;
    for ($i = 0; $i < $extraBlocks; $i++) for ($r = 0; $r < 19; $r++) $dataRows[] = 48 + 20 * $i + $r;
    $cloneSubtotals = [];
    for ($i = 0; $i < $extraBlocks; $i++) $cloneSubtotals[] = 67 + 20 * $i;
    $grandRow = 68 + $delta;

    $c3 = ['B3' => $fy, 'M2' => $np1, 'P2' => $np3, 'F2' => $empName];
    $force3 = [];
    $blockAgg = []; // مجاميع كل كتلة مستنسخة
    foreach ($dataRows as $idx => $rn) {
        $p = $persons[$idx] ?? null;
        $inClone = $rn >= 48;
        if ($p) {
            $c3['B' . $rn] = $p['nssf'];
            $c3['C' . $rn] = (string)$p['birth'];
            $c3['D' . $rn] = $p['worker'] ? 1 : '';
            $c3['E' . $rn] = $p['name'];
            $c3['F' . $rn] = $p['hd']; $c3['G' . $rn] = $p['hm']; $c3['H' . $rn] = $p['hy'];
            $c3['I' . $rn] = $p['ld']; $c3['J' . $rn] = $p['lm']; $c3['K' . $rn] = $p['ly'];
            $c3['M' . $rn] = $p['months'];
            $c3['N' . $rn] = $p['N']; $c3['O' . $rn] = $p['O'];
            $c3['Q' . $rn] = $p['Q']; $c3['R' . $rn] = $p['R'];
            // A وP يُكتبان دائماً: بكتل القالب الأولى هما قيم ملصوقة لا صيَغ (P8..P46/A8)،
            // والكاتب يتخطى خلايا الصيَغ تلقائياً حيث بقيت صيَغاً — فلا ضرر من الكتابة
            $c3['A' . $rn] = ($p['R'] > 0 ? 1 : 0);
            $c3['P' . $rn] = $p['P'];
            if ($inClone) $c3['L' . $rn] = 0;
        } else {
            // صف فارغ: نمط أصفار ملفه (صيَغ القالب الباقية تحسب 0)
            foreach (['B', 'C', 'D', 'E', 'F', 'G', 'H', 'I', 'J', 'K'] as $cl) $c3[$cl . $rn] = '';
            $c3['M' . $rn] = '';
            foreach (['A', 'N', 'O', 'P', 'Q', 'R'] as $cl) $c3[$cl . $rn] = 0;
            if ($inClone) $c3['L' . $rn] = 0;
        }
        if ($inClone && $p) {
            $bi = intdiv($rn - 48, 20);
            $ag = &$blockAgg[$bi];
            if (!$ag) $ag = ['A' => 0, 'D' => 0, 'F' => 0, 'G' => 0, 'H' => 0, 'I' => 0, 'J' => 0, 'K' => 0, 'M' => 0, 'N' => 0, 'O' => 0, 'P' => 0, 'Q' => 0, 'R' => 0];
            $ag['A'] += ($p['R'] > 0 ? 1 : 0); $ag['D'] += (($p['worker'] && $p['O'] > 0) ? 1 : 0); // ⚖️ الخاضعون لنهاية الخدمة فقط (2026-09-26)
            $ag['F'] += (int)$p['hd']; $ag['G'] += (int)$p['hm']; $ag['H'] += (int)$p['hy'];
            $ag['I'] += (int)$p['ld']; $ag['J'] += (int)$p['lm']; $ag['K'] += (int)$p['ly'];
            $ag['M'] += $p['months'];
            $ag['N'] += $p['N']; $ag['O'] += $p['O']; $ag['P'] += $p['P']; $ag['Q'] += $p['Q']; $ag['R'] += $p['R'];
            unset($ag);
        }
    }
    // مجاميع الكتل المستنسخة (حرفية — القالب الأصلي مجاميعه صيَغ تحسب نفسها).
    // 🎨 «انت شوف وصلح»: سطر مجموع ملفه (صف 47) لا يجمع خانات التواريخ (H..M غائبة عنده)
    // — كتابتها كانت تطلع ##### وضجيج تواريخ؛ نكتب خاناته نفسها فقط: العدد/العمال/يوم/شهر/المبالغ
    foreach ($cloneSubtotals as $bi => $rn) {
        $ag = $blockAgg[$bi] ?? array_fill_keys(['A', 'D', 'F', 'G', 'N', 'O', 'P', 'Q', 'R'], 0);
        foreach (['A', 'D', 'F', 'G', 'N', 'O', 'P', 'Q', 'R'] as $cl) $c3[$cl . $rn] = (int)($ag[$cl] ?? 0);
    }
    // المجموع العام: مع التوسّع صيغته (A67+A47+A27) لا تعرف الكتل الجديدة ⇒ قيم محسوبة
    if ($extraBlocks > 0) {
        $t = $data['totals'];
        foreach (['A' . $grandRow => $t['count'], 'D' . $grandRow => $t['workers'],
                  'N' . $grandRow => $t['N'], 'O' . $grandRow => $t['O'], 'P' . $grandRow => $t['P'],
                  'Q' . $grandRow => $t['Q'], 'R' . $grandRow => $t['R']] as $ref => $v) {
            $c3[$ref] = $v; $force3[] = $ref;
        }
    }
    $x3f = phpFillSheetXmlCells($x3, $c3);
    if ($x3f === null) { $zipTs->close(); @unlink($tmpTs); http_response_code(500); exit('sheet3?'); }
    // 🖨️ فواصل صفحات إجبارية بعد كل سطر «مجموع» («انت شوف وصلح»): كل كتلة 19 سطراً بصفحتها
    // مهما كانت الطابعة — بدل الاعتماد على القسمة الطبيعية للورق (مقياس ملفه 83% كما هو)
    $brkRows = array_merge([27, 47], $cloneSubtotals, [67 + $delta]);
    $brkXml = '<rowBreaks count="' . count($brkRows) . '" manualBreakCount="' . count($brkRows) . '">';
    foreach ($brkRows as $brk) $brkXml .= '<brk id="' . $brk . '" max="16383" man="1"/>';
    $brkXml .= '</rowBreaks>';
    if (strpos($x3f, '<rowBreaks') === false) {
        // موضعها بعد headerFooter إن وُجد وإلا بعد pageSetup (ترتيب مخطط XML للورقة)
        if (preg_match('#<headerFooter[^>]*(?:/>|>.*?</headerFooter>)#s', $x3f, $hfM)) {
            $x3f = str_replace($hfM[0], $hfM[0] . $brkXml, $x3f);
        } elseif (preg_match('#<pageSetup[^>]*/>#', $x3f, $psM)) {
            $x3f = str_replace($psM[0], $psM[0] . $brkXml, $x3f);
        }
    }
    // كتابة قسرية فوق خلية صيغة (تجريدها وكتابة القيمة) — <f/> الذاتية الإغلاق تُجرَّب أولاً
    // حتى لا يبتلعها فرع <f>...</f> كوسمٍ مفتوح فيأكل الخلايا اللاحقة (علّة المجموع العام)
    $tsForce = function ($xml, array $refVals, array $styleOverride = []) {
        foreach ($refVals as $ref => $v) {
            $xml = preg_replace_callback('#<c r="' . $ref . '"([^>]*)>(?:<f\b[^>]*/>|<f\b[^>]*>.*?</f>)?(?:<v>[^<]*</v>)?</c>#s',
                function ($mF) use ($v, $ref, $styleOverride) {
                    $attrs = preg_replace('/\s+t="[^"]*"/', '', $mF[1]);
                    if (isset($styleOverride[$ref])) {
                        $attrs = preg_replace('/\s+s="\d+"/', '', $attrs) . ' s="' . $styleOverride[$ref] . '"';
                    }
                    if ($v === '' || $v === null) return '<c r="' . $ref . '"' . $attrs . '/>';
                    if (is_int($v) || is_float($v) || (is_string($v) && preg_match('/^-?\d+(\.\d+)?$/', $v))) {
                        return '<c r="' . $ref . '"' . $attrs . '><v>' . $v . '</v></c>';
                    }
                    $tTs = htmlspecialchars((string)$v, ENT_XML1 | ENT_QUOTES, 'UTF-8');
                    return '<c r="' . $ref . '"' . $attrs . ' t="inlineStr"><is><t xml:space="preserve">' . $tTs . '</t></is></c>';
                }, $xml, 1);
        }
        return $xml;
    };
    if ($force3) {
        // 🎨 «انت شوف وصلح»: أرقام المجموع العام المدموج أعرض من أعمدة ملفه (12,4 مليار
        // بعمود O كانت تطلع ############) — ستايل مستنسخ بـ«تصغير ليلائم» لخانات مبالغه فقط
        $shrinkSid = null;
        if (preg_match('#<c r="N' . $grandRow . '" s="(\d+)"#', $x3f, $gsM)) {
            $styTs = (string)$zipTs->getFromName('xl/styles.xml');
            if (preg_match('#<cellXfs count="(\d+)">(.*)</cellXfs>#s', $styTs, $cxM)
                && preg_match_all('#<xf\b[^>]*(?:/>|>.*?</xf>)#s', $cxM[2], $xfM)
                && isset($xfM[0][(int)$gsM[1]])) {
                $baseXf = $xfM[0][(int)$gsM[1]];
                if (strpos($baseXf, '<alignment') !== false) {
                    $newXf = preg_replace('/<alignment\b(?![^>]*shrinkToFit)/', '<alignment shrinkToFit="1" ', $baseXf, 1);
                } elseif (substr($baseXf, -2) === '/>') {
                    $newXf = substr($baseXf, 0, -2) . ' applyAlignment="1"><alignment shrinkToFit="1"/></xf>';
                } else {
                    $newXf = preg_replace('#</xf>$#', '<alignment shrinkToFit="1"/></xf>', $baseXf, 1);
                }
                $shrinkSid = (int)$cxM[1];
                $styTs2 = str_replace('<cellXfs count="' . $cxM[1] . '">', '<cellXfs count="' . ($shrinkSid + 1) . '">', $styTs);
                $styTs2 = preg_replace('#</cellXfs>#', $newXf . '</cellXfs>', $styTs2, 1);
                $zipTs->addFromString('xl/styles.xml', $styTs2);
            }
        }
        $ovr = [];
        if ($shrinkSid !== null) foreach (['N', 'O', 'P', 'Q', 'R'] as $gc) $ovr[$gc . $grandRow] = $shrinkSid;
        $x3f = $tsForce($x3f, array_intersect_key($c3, array_flip($force3)), $ovr);
        // بقايا معادلته الخاصة D69 (=D68-3) كانت تطبع رقماً شارداً تحت المجموع — تُفرَّغ
        $x3f = $tsForce($x3f, ['D' . (69 + $delta) => '']);
    }
    $zipTs->addFromString($sh3path, $x3f);

    // === التصريح الاسمي (أ): الشهور الاثنا عشر + الفروقات — والباقي صيَغ تقرأ من الملحق ===
    $sh4path = $name2fileTs['التصريح الاسمي '] ?? ($name2fileTs['التصريح الاسمي'] ?? 'xl/worksheets/sheet4.xml');
    $c4 = ['F2' => $np2, 'D24' => 0, 'E24' => 0, 'F24' => 0];
    for ($m = 1; $m <= 12; $m++) {
        $rn = 11 + $m;
        $c4['D' . $rn] = empty($data['monthly'][$m]['vide']) ? (int)$data['monthly'][$m]['fin'] : '';
        $c4['E' . $rn] = empty($data['monthly'][$m]['vide']) ? (int)$data['monthly'][$m]['fam'] : '';
        $c4['F' . $rn] = empty($data['monthly'][$m]['vide']) ? (int)$data['monthly'][$m]['mal'] : '';
    }
    $x4 = phpFillSheetXmlCells((string)$zipTs->getFromName($sh4path), $c4);
    if ($x4 !== null) {
        // «انت شوف وصلح»: خانة «جانب صاحب العمل» بقالبه مرجعها مكسور (تطبع #REF!) — اسم المؤسسة محلها
        $x4 = $tsForce($x4, ['D4' => $empName]);
        // مع التوسّع: صيَغ (ب) تشير إلى O68/Q68/R68 القديمة (صارت صف بيانات) ⇒ قيم محسوبة
        if ($extraBlocks > 0) {
            $t4 = $data['totals'];
            $x4 = $tsForce($x4, ['D29' => $t4['O'], 'E29' => $t4['Q'], 'F29' => $t4['R']]);
        }
        $zipTs->addFromString($sh4path, $x4);
    }

    // === فقرة 50 + التسوية: السنة واسم المؤسسة (باقي الجدولين كما بملفه الرسمي) ===
    $sh1path = $name2fileTs['فقرة 50'] ?? 'xl/worksheets/sheet1.xml';
    $x1 = phpFillSheetXmlCells((string)$zipTs->getFromName($sh1path), ['AF2' => $fy, 'E9' => $empName]);
    if ($x1 !== null) $zipTs->addFromString($sh1path, $x1);
    $sh2path = $name2fileTs['التسوية'] ?? 'xl/worksheets/sheet2.xml';
    $x2 = phpFillSheetXmlCells((string)$zipTs->getFromName($sh2path), ['AE2' => $fy]);
    if ($x2 !== null) $zipTs->addFromString($sh2path, $x2);

    // فرض إعادة حساب الصيَغ عند الفتح (المجاميع وP=O×8.5٪ والتصريح (ب))
    if (strpos($wbxTs, '<calcPr') !== false) {
        $wb2Ts = preg_replace('/<calcPr\b(?![^>]*fullCalcOnLoad)/', '<calcPr fullCalcOnLoad="1" ', $wbxTs, 1);
    } elseif (strpos($wbxTs, '</sheets>') !== false) {
        $wb2Ts = str_replace('</sheets>', '</sheets><calcPr fullCalcOnLoad="1"/>', $wbxTs);
    } else { $wb2Ts = $wbxTs; }
    // 🖨️ منطقة طباعة لورقة الرواتب A..R («انت شوف وصلح»): عمودا ملاحظات الطرفيان كانا
    // يفيضان على صفحات شبه فارغة لحالهما (مقياس ملفه 83% لا يتسعهما) — بلا مسّ الشكل
    if (strpos($wb2Ts, "localSheetId=\"2\">'") !== false || strpos($wb2Ts, '<definedNames>') !== false) {
        $paTs = '<definedName name="_xlnm.Print_Area" localSheetId="2">\'الرواتب والاجور\'!$A$1:$R$' . (70 + $delta) . '</definedName>';
        if (strpos($wb2Ts, '_xlnm.Print_Area" localSheetId="2"') === false && strpos($wb2Ts, '<definedNames>') !== false) {
            $wb2Ts = str_replace('<definedNames>', '<definedNames>' . $paTs, $wb2Ts);
        }
    }
    if ($wb2Ts !== $wbxTs) $zipTs->addFromString('xl/workbook.xml', $wb2Ts);
    $zipTs->close();

    $fnTs = 'تسوية الضمان ' . $fy . ' ' . ($empName !== '' ? $empName : 'مدارس مختارة') . '.xlsx';
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . rawurlencode($fnTs) . '"; filename*=UTF-8\'\'' . rawurlencode($fnTs));
    header('Content-Length: ' . filesize($tmpTs));
    readfile($tmpTs);
    @unlink($tmpTs);
    exit;
}

$school = currentSchool();
if (!$school) $school = institutionSchoolPick() ?: institutionGroupSchool(strpos($form, 'cnss_') === 0 && empty($_GET['emp']));   // 🩹 (2026-10-17 «إعلام استخدام/ترك أجير وإفادة عمل للضمان كلّن غلط») نماذج الأجير الواحد (&emp=) لا تُحصَر بمجموعة رقم الضمان الافتراضية (كانت ترجع 404 لموظف مدرسة برقم آخر) — مدرسته هي صاحب العمل // 🏛️ (2026-10-16) الضمان: صاحب عمل واحد لكل تصريح (&cnss_emp=) // 🏫 (2026-09-25) مدرسة بالرابط أو مجموعة المدارس المختارة معاً
// 🔒 نموذج الضمان 190A يُصدَر لمؤسسة واحدة برقم صاحب عمل واحد — في وضع «كل المدارس»
// كان يُبَثّ ملفٌ بترويسة فارغة يجمع أرقام كل المدارس. اطلب اختيار مدرسة.
if (!$school) {
    $_SESSION['flash_error'] = 'هذا النموذج يُصدَر لمدرسة واحدة — اختر المدرسة من الأعلى أولاً. / Choisissez une seule école.';
    header('Location: ' . BASE_URL . 'pages/tax_declarations.php');
    exit;
}
// 🏛️ كل نماذج هذا الملف تابعة للضمان: اسم صاحب العمل حسب رقمه لدى الصندوق
// (25-82-043 ⇒ «الراهبات المخلصيات لسيدة البشارة» — cnssEmployerSchool)
$school = cnssEmployerSchool($school);

if ($form === 'cnss_contrib_monthly') {
    $periodSY = ($month >= 10) ? ($year . '-' . ($year + 1)) : (($year - 1) . '-' . $year);
    [$yf, $yp] = yearEmploymentFilter($periodSY, 'e.');
    $params = array_merge($yp, [$year, $month]);
    $q1 = $db->prepare("SELECT COUNT(DISTINCT CASE WHEN (ms.cnss_amount_lbp+ms.school_cnss_8_lbp)>0 THEN ms.employee_id END) n,
            COALESCE(SUM(ms.cnss_amount_lbp + ms.school_cnss_8_lbp),0) c, " . cnssTravSumSql('ms.cnss_amount_lbp + ms.school_cnss_8_lbp') . " ct
        FROM monthly_salaries ms JOIN employees e ON e.id=ms.employee_id
        WHERE e.cnss_subject=1 AND e.is_deleted=0" . $yf . " AND ms.year=? AND ms.month=? AND " . schoolScopeWhere('ms.school_id'));
    $q1->execute($params); $a = $q1->fetch();
    $q2 = $db->prepare("SELECT COUNT(DISTINCT CASE WHEN ms.school_end_of_service_8_5_lbp>0 THEN ms.employee_id END) n,
            COALESCE(SUM(ms.school_end_of_service_8_5_lbp),0) c
        FROM monthly_salaries ms JOIN employees e ON e.id=ms.employee_id
        WHERE " . empTypeAtSql('e.') . "='employe' AND e.is_deleted=0" . $yf . " AND ms.year=? AND ms.month=? AND " . schoolScopeWhere('ms.school_id'));
    $q2->execute($params); $t = $q2->fetch();
    $q2b = $db->prepare("SELECT COUNT(DISTINCT CASE WHEN ms.school_family_comp_6_lbp>0 THEN ms.employee_id END) n,
            COALESCE(SUM(ms.school_family_comp_6_lbp),0) c
        FROM monthly_salaries ms JOIN employees e ON e.id=ms.employee_id
        WHERE " . empTypeAtSql('e.') . "='employe' AND e.is_deleted=0" . $yf . " AND ms.year=? AND ms.month=? AND " . schoolScopeWhere('ms.school_id'));
    $q2b->execute($params); $fam = $q2b->fetch();
    // 👨‍👩‍👧 التعويضات العائلية المدفوعة = موظفو قانون العمل فقط (المصدر الواحد cnssFamilyPaidTypeSql — 2026-09-25)
    $q3 = $db->prepare("SELECT COALESCE(SUM(ms.family_allowance_lbp),0) f FROM monthly_salaries ms JOIN employees e ON e.id=ms.employee_id
        WHERE e.is_deleted=0" . cnssFamilyPaidTypeSql('e.') . $yf . " AND ms.year=? AND ms.month=? AND " . schoolScopeWhere('ms.school_id'));
    $q3->execute($params); $fpaid = (int)$q3->fetchColumn();

    $c1 = (int)$a['c']; $n1 = (int)$a['n']; $w1 = cnssWageFromContrib($c1, (int)($a['ct'] ?? 0), 'tot', $month, $year);   /* ⚖️ 15/12/2026: كل قانون على نسبته */
    $c2 = (int)$t['c']; $n2 = (int)$t['n']; $w2 = $c2 ? (int)round($c2 / rateFrac('end_of_service_rate', $month, $year, 8.5)) : 0;
    $c3 = (int)$fam['c']; $n3 = (int)$fam['n']; $w3 = $c3 ? (int)round($c3 / rateFrac('family_compensation_rate', $month, $year, 6)) : 0;
    // ⏪🧾 (12/12/2026 «ورقة جديدة لنفس الشهر») التصريح التكميلي: نفس الورقة ونفس النطاق، والأرقام = فرق هذا الشهر بسبب القانون (&retro=sc:<id>) —
    //    من نفس سطور صفحة المفعول الرجعي؛ التصريح الأصلي للشهر (بلا &retro) لا يتغيّر. قانون غير موجود/بلا فرق لهذا الشهر ⇒ ورقة بأصفار، لا أرقام الشهر الأصلية.
    $retro190 = (string)($_GET['retro'] ?? '');
    if ($retro190 !== '') {
        require_once __DIR__ . '/../includes/laws_hub.php'; require_once __DIR__ . '/../includes/law_retro.php';
        $rLaws = lawRetroLaws($db); $rYm = sprintf('%04d-%02d', $year, $month);
        $rOk = isset($rLaws[$retro190]) && lawRetroIsSalary($rLaws[$retro190]); $rWg = $rOk && in_array($rLaws[$retro190]['type'], ['scale', 'ceil'], true);   // قانون نسبة: الأجور لم تتغيّر ⇒ خانة الأجور فارغة، الاشتراك فقط
        // 🗓️ (12/12 «كل شهر بشهر وبعدين إذا بدنا أي شهر مع غيرو يكون في خيار») &rm=2026-10,2026-11 ⇒ أشهر مختارة بورقة واحدة؛ بلا &rm = شهر الورقة وحده
        $rMs = array_values(array_filter(array_map('trim', explode(',', (string)($_GET['rm'] ?? ''))), fn($x) => $rOk && in_array($x, $rLaws[$retro190]['months'], true)));
        if (!$rMs && $rOk && in_array($rYm, $rLaws[$retro190]['months'], true)) $rMs = [$rYm];
        sort($rMs);
        $rRows = $rMs ? lawRetroRows($db, activeSchoolIds() ?: allActiveSchoolIdsCached(), $retro190) : [];
        $r190 = lawRetroCnss190($rRows, $rMs);
        $c1 = $r190['c1']; $n1 = $r190['n1']; $c2 = $r190['c2']; $n2 = $r190['n2']; $c3 = $r190['c3']; $n3 = $r190['n3']; $w1 = $w2 = $w3 = 0;
        foreach ($rMs as $rM) {   // الأجور المصرَّحة = الاشتراك ÷ نسبة **ذلك الشهر**، شهراً شهراً
            $rm1 = lawRetroCnss190($rRows, $rM); $rmM = (int)substr($rM, 5, 2); $rmY = (int)substr($rM, 0, 4);
            if (!$rWg) continue;
            if ($rm1['c1']) $w1 += cnssWageFromContrib($rm1['c1'], (int)($rm1['c1t'] ?? 0), 'tot', $rmM, $rmY);
            if ($rm1['c2']) $w2 += (int)round($rm1['c2'] / rateFrac('end_of_service_rate', $rmM, $rmY, 8.5));
            if ($rm1['c3']) $w3 += (int)round($rm1['c3'] / rateFrac('family_compensation_rate', $rmM, $rmY, 6));
        }
        if ($rMs) { $month = (int)substr($rMs[0], 5, 2); $year = (int)substr($rMs[0], 0, 4); }
        $retroMonthLbl = count($rMs) > 1 ? implode(' + ', array_map(fn($x) => monthName((int)substr($x, 5, 2), 'ar') . (substr($x, 0, 4) !== substr($rMs[0], 0, 4) ? ' ' . substr($x, 0, 4) : ''), $rMs)) : '';
        $fpaid = 0;   // التعويضات العائلية المدفوعة لا تتغيّر بقانون السلسلة
    }

    $cells190 = [
        'D8'  => $school['name_ar'] ?? '',
        'G14' => $school['nssf_employer_number'] ?? '',
        'AC1' => !empty($retroMonthLbl) ? $retroMonthLbl : monthName($month, 'ar'), 'AI1' => $year,
        'C21' => $n1, 'D21' => formatLBP($w1, false), 'P21' => formatLBP($c1, false),
        'C29' => $n2, 'D29' => formatLBP($w2, false), 'P29' => formatLBP($c2, false),
        'C37' => $n3, 'D37' => formatLBP($w3, false), 'P37' => formatLBP($c3, false),
        // خانتا المجموع والباقي صيغتان بالإكسل — بالنسخة المصوّرة نحسبهما هنا
        'P43' => formatLBP($c1 + $c2 + $c3, false),
        'P45' => formatLBP($fpaid, false),
        'P47' => formatLBP(($c1 + $c2 + $c3) - $fpaid, false),
    ];
    $ok = false;
    if (($_GET['mode'] ?? '') !== 'image') {
        $ok = officialTemplateExport(__DIR__ . '/../assets/templates/cnss_monthly.xlsx', [
            'D8'  => $school['name_ar'] ?? '',
            'G14' => $school['nssf_employer_number'] ?? '',
            'AC1' => !empty($retroMonthLbl) ? $retroMonthLbl : monthName($month, 'ar'), 'AI1' => $year,
            'C21' => $n1, 'D21' => $w1, 'P21' => $c1,
            'C29' => $n2, 'D29' => $w2, 'P29' => $c2,
            'C37' => $n3, 'D37' => $w3, 'P37' => $c3,
            'P45' => $fpaid,
        ], $format, 'CNSS_190A_' . $month . '_' . $year . ($retro190 !== '' ? '_complementaire' : ''), !empty($_GET['inline']) ? 'inline' : 'attachment');
    }
    // officialTemplateExport يبثّ ويخرج؛ لو رجع false (تحويل PDF غير متاح — أونلاين بلا
    // LibreOffice) → «هيدي PDF مش مظبوطة» (p1 ‏2026-08-21): نفس آلية النماذج الثلاثة —
    // صورة القالب الرسمي الفاضي + القيم مركّبة فوقها بإحداثيات معايَرة (cnss_monthly.pos.json)
    // فيطلع زرّ الطباعة/PDF طبق الأصل الرسمي بلا أي أداة على الخادم. النموذج أفقي (A4 landscape).
    if (!$ok) {
        $posFile190 = __DIR__ . '/../assets/templates/cnss_monthly.pos.json';
        $bgFile190  = __DIR__ . '/../assets/templates/cnss_monthly.png';
        if ($format === 'pdf' && is_file($posFile190) && is_file($bgFile190)) {
            $pos = json_decode((string)file_get_contents($posFile190), true) ?: [];
            $fsBase = (float)($pos['fs'] ?? 10.7);
            $E = function ($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); };
            $F = '';
            foreach ($cells190 as $ref => $val) {
                $val = trim((string)$val);
                if ($val === '' || $val === '0' || !isset($pos['cells'][$ref])) continue;
                $p = $pos['cells'][$ref];
                $len = function_exists('mb_strlen') ? mb_strlen($val, 'UTF-8') : strlen($val);
                $fs = $fsBase * ($len > 30 ? 0.8 : 1);
                $style = 'top:' . $p['yt'] . '%;font-size:' . round($fs, 1) . 'pt';
                if (($p['align'] ?? '') === 'center') {
                    $style .= ';left:' . $p['xc'] . '%;transform:translateX(-50%)';
                } else {
                    $style .= ';right:' . round(100 - $p['xr'], 2) . '%';
                }
                $F .= '<div class="f" style="' . $style . '">' . $E($val) . '</div>';
            }
            header('Content-Type: text/html; charset=UTF-8');
            header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
            header('Pragma: no-cache');
            echo '<!DOCTYPE html><html dir="rtl" lang="ar"><head><meta charset="utf-8"><meta http-equiv="Cache-Control" content="no-store"><title>CNSS 190A</title>'
               . '<style>@page{size:A4 landscape;margin:0}*{margin:0;padding:0;box-sizing:border-box;-webkit-print-color-adjust:exact!important;print-color-adjust:exact!important}'
               . 'body{font-family:"Segoe UI",Tahoma,Arial,sans-serif;background:#e9edf2}'
               . '.sheet{width:297mm;margin:0 auto;direction:ltr}'
               . '.page{position:relative;width:297mm;height:210mm;background:#fff;overflow:hidden;transform-origin:top left}'
               . '.pbg{position:absolute;inset:0;width:100%;height:100%;display:block;z-index:0}'
               . '.f{position:absolute;z-index:1;color:#000;font-weight:bold;line-height:1.15;white-space:nowrap}'
               . '.bar{text-align:center;margin:10px 0}'
               /* «بدي ياها تكون قد A4» (2026-08-21): هامش صفحة 0 وبلا أي تصغير — النموذج بحجمه الكامل */
               . '@media print{.bar{display:none}body{background:#fff;margin:0}.sheet{width:297mm;height:210mm;overflow:hidden;margin:0}.page{transform:none}}'
               . '</style></head><body>'
               . '<div class="bar"><button onclick="window.print()" style="padding:11px 26px;font-size:16px;font-weight:bold;background:#dc2626;color:#fff;border:0;border-radius:6px;cursor:pointer;border-bottom:3px solid rgba(0,0,0,.32);background-image:linear-gradient(180deg,rgba(255,255,255,.24),rgba(0,0,0,.10));box-shadow:inset 0 1px 0 rgba(255,255,255,.4),0 3px 6px rgba(15,23,42,.28)">🖨️ اطبع / احفظ PDF</button>'
               . '<div style="color:#475569;font-size:13px;margin-top:6px">اكبس الزرّ ثمّ اختر طابعتك أو «حفظ كـ PDF» — النموذج طبق الأصل الرسمي (اتجاه الورقة: أفقي/Paysage)</div></div>'
               . '<div class="sheet"><div class="page"><img class="pbg" src="' . BASE_URL . 'assets/templates/cnss_monthly.png" alt=""> ' . $F . '</div></div>'
               . '</body></html>';
            exit;
        }
        $_SESSION['flash_info'] = ($format === 'pdf')
            ? 'تحويل PDF الرسمي متاح على كمبيوتر المدرسة فقط. هون فيك: تنزّل «Excel رسمي» (معبّى بنفس الأرقام) أو تكبس Ctrl+P وتختار «حفظ كـ PDF» لطباعة النموذج المعروض. / Le PDF officiel n\'est disponible que sur l\'ordinateur de l\'école — téléchargez l\'Excel officiel ou imprimez avec Ctrl+P.'
            : 'تعذّر توليد الملف على هذا الخادم — جرّب من كمبيوتر المدرسة. / Génération impossible sur ce serveur.';
        header('Location: ' . BASE_URL . 'pages/official_forms.php?form=' . urlencode($form) . '&month=' . $month . '&year=' . $year);
        exit;
    }
}

if ($form === 'mof_r13') {
    // 🏛️📨 (2026-11-05 «شوف على الدسك توب ر3-1… الاسم الكامل كميل سعيد مرعي والصفة مسؤول وكمان مقدّم الكتاب»): كتاب طلب تسجيل مستخدمين/أجراء (ر1-3)
    //    المرافق لدفعة ر3 — طبق الأصل (mof_r13.png + mof_r13.pos.json مقيسة آلياً من خطوط التعبئة). المؤسسة: المدرسة الفعّالة (أو sch= للمدير)،
    //    n = عدد طلبات ر3 المرفقة، التاريخ = date=Y-m-d أو d/mo/yr (الإفادات الجماعية) وإلا اليوم. قسم «خاص بالإدارة» يبقى فارغاً.
    $schR = currentSchool();
    $sidR = (int)($_GET['sch'] ?? 0);
    if ($sidR > 0 && isSuperAdmin()) { $qR = $db->prepare("SELECT * FROM schools WHERE id = ? AND is_deleted = 0"); $qR->execute([$sidR]); $schR = $qR->fetch(PDO::FETCH_ASSOC) ?: $schR; }
    if (!$schR) { http_response_code(400); die('اختر مدرسة واحدة / Choisissez une école'); }
    $nR = max(1, min(9999, (int)($_GET['n'] ?? 1)));
    $tsR = time();
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_GET['date'] ?? ''))) $tsR = strtotime((string)$_GET['date']) ?: time();
    elseif (isset($_GET['d'], $_GET['mo'], $_GET['yr']) && checkdate((int)$_GET['mo'], (int)$_GET['d'], (int)$_GET['yr'])) $tsR = mktime(12, 0, 0, (int)$_GET['mo'], (int)$_GET['d'], (int)$_GET['yr']);
    $nameR = trim((string)($schR['name_ar'] ?? '')) ?: trim((string)($schR['name_fr'] ?? ''));
    $addrR = trim((string)($schR['address'] ?? '')) ?: trim((string)($schR['address_fr'] ?? ''));
    $addrPartsR = array_values(array_filter(array_map('trim', preg_split('/\s*(?:-|–|,|،)\s*/u', $addrR, 2))));
    $contactName = (string)getSetting('mof_r13_contact_name', 'كميل سعيد مرعي'); $contactTitle = (string)getSetting('mof_r13_contact_title', 'مسؤول');
    // 🏛️ عنوان المؤسسة وبياناتها من «معلومات المؤسسة للنماذج الرسمية» (mofProfile — نفس مصدر ر10/ر5)؛ الفارغ منها يُكمَل من ملف المدرسة (العنوان مقسوماً: بلدة ثمّ شارع)
    $profR = mofProfile($schR); $pv = fn($k) => trim((string)($profR[$k] ?? ''));
    $valsR = [
        'name' => $nameR, 'trade' => $pv('trade_name') ?: $nameR,
        'cnss' => trim((string)($schR['nssf_employer_number'] ?? '')),
        'gouv' => $pv('gov'), 'qada' => $pv('caza'), 'zone' => $pv('town') ?: ($addrPartsR[0] ?? ''), 'hay' => $pv('quarter'),
        'street' => $pv('street') ?: ($addrPartsR[1] ?? ''), 'realestate' => $pv('cadastral'), 'parcel' => $pv('lot'),
        'building' => $pv('building'), 'floor' => $pv('floor'), 'pobox' => $pv('pob'), 'region' => $pv('region'), 'fax' => $pv('fax'),
        'phone1' => trim((string)($schR['phone'] ?? '')), 'email' => $pv('email') ?: trim((string)($schR['email'] ?? '')),
        'contact_name' => $contactName, 'contact_title' => $contactTitle, 'contact_phone' => $pv('contact_phone') ?: trim((string)($schR['phone'] ?? '')), 'contact_fax' => $pv('contact_fax') ?: $pv('fax'),
        'count' => (string)$nR,
        'sub_name' => $contactName, 'sub_title' => $contactTitle,
        'day' => date('j', $tsR), 'month' => date('n', $tsR), 'year' => date('Y', $tsR),
    ];
    // الرقم المالي رقماً رقماً بالمربّعات الأحد عشر (من اليسار إلى اليمين، محاذاة لليمين)
    $digR = preg_replace('/\D+/', '', (string)($schR['finance_number'] ?? ''));
    if ($digR !== '' && strlen($digR) <= 11) { $startR = 11 - strlen($digR); for ($iR = 0; $iR < strlen($digR); $iR++) $valsR['mof' . ($startR + $iR)] = $digR[$iR]; }
    mofOverlayServe('mof_r13', 'كتاب طلب تسجيل مستخدمين/أجراء — ر1-3 — ' . $nameR, $valsR);
}

if ($form === 'mof_r3') {
    // 🏛️ نموذج وزارة المالية ر3 — «طلب تسجيل مستخدم/أجير جديد» طبق الأصل («شوف ر3 على
    // الدسك توب وبدي متلها طبق الأصل» — 2026-08-21): صورة النموذج الرسمي (mof_r3.png —
    // منذ 2026-08-22 الصورة عالية الدقة 300dpi من ملفه r3_exel.xlsx «ر3 اكسل بدي ياها طبق
    // الاصل»، نفس هندسة القديمة بالمليم فالإحداثيات لم تتغيّر) + معلومات الموظف مركّبة
    // فوقها بإحداثيات مقيسة من الـPDF
    // نفسه (تسميات fitz + مسح مربعات PIL). A4 عمودي بالحجم الكامل (قاعدة «قد A4»).
    $empId = (int)($_GET['emp'] ?? 0);
    $st = $db->prepare("SELECT * FROM employees WHERE id=? AND is_deleted=0 AND " . schoolScopeWhere('school_id'));
    $st->execute([$empId]);
    $emp = $st->fetch();
    if (!$emp) { http_response_code(404); die('الموظف غير موجود أو خارج صلاحيتك'); }
    // للمالية: مدرسة الموظف نفسها برقمها المالي (لا تخضع لقاعدة «صاحب العمل بالضمان»)
    $ss = $db->prepare("SELECT * FROM schools WHERE id=?");
    $ss->execute([(int)$emp['school_id']]);
    $esch = $ss->fetch() ?: [];

    // الجنس: من الرابط إن حُدِّد وإلا من خانة gender بملفه — وإن كان مجهولاً فلا علامة ×
    // إطلاقاً (تعليم «ذكر» افتراضياً كان يغلّط بنماذج الإناث — «إلسي/تيا/اسمهان» 2026-08-22)
    $sexQ = (string)($_GET['sex'] ?? ($emp['gender'] ?? ''));
    $sex  = genderSexOf($sexQ); // الآنسة (d) ⇒ أنثى بنماذج الدولة
    $wage = in_array(($_GET['wage'] ?? 'm'), ['m', 'd', 'h'], true) ? ($_GET['wage'] ?? 'm') : 'm';
    $social = (string)($emp['social_status'] ?? 'celibataire');
    $isMar = (strpos($social, 'marie') === 0);
    $marKey = $isMar ? 'married' : ((strpos($social, 'veu') === 0) ? 'widow' : ((strpos($social, 'divor') === 0) ? 'divorced' : 'single'));
    $mofNum = preg_replace('/\D/', '', (string)($emp['finance_ministry_number'] ?? ''));
    $dsplit = function ($date) { $t = $date ? strtotime($date) : 0; return $t ? [date('j', $t), date('n', $t), date('Y', $t)] : ['', '', '']; };
    [$bD, $bM, $bY] = $dsplit($emp['birth_date'] ?? '');
    [$hD, $hM, $hY] = $dsplit($emp['hire_date'] ?? '');
    $famBenef = (int)($emp['number_of_children'] ?? 0) + (($isMar && !(int)($emp['spouse_works'] ?? 0)) ? 1 : 0);
    $motherAr = trim(($emp['mother_first_name'] ?? '') . ' ' . ($emp['mother_last_name'] ?? ''));
    $regNo3 = trim((string)($emp['civil_registry_number'] ?? ''));
    $regPl3 = trim((string)($emp['civil_registry_place'] ?? ''));

    // الحقول: [النص، x%، y%، محاذاة r=مرساة يمين / c=توسيط، حجم الخط pt]
    $R3 = [];
    // 🔠 «قلنا بدنا حجم الخط 12» (2026-08-22): التعبئة 12pt (والحقول الطويلة 10pt كي لا
    // تفيض عن سطورها) — الإحداثيات معايَرة على الأحجام القديمة فيُعوَّض فرق صعود الخط
    // (0.907×Δpt×0.1188٪) حتى يبقى كل نص قاعداً على سطره بعد التكبير.
    $fsMap = ['9.5' => 12.0, '10' => 12.0, '11' => 12.0, '8.5' => 10.0, '7' => 8.0];
    $put = function ($t, $x, $y, $a = 'r', $fs = 9.5) use (&$R3, $fsMap) {
        $t = trim((string)$t);
        if ($t === '' || $t === '0/0/0') return;
        $fs2 = $fsMap[rtrim(rtrim(number_format($fs, 1, '.', ''), '0'), '.')] ?? $fs;
        $R3[] = [$t, $x, round($y - 0.907 * ($fs2 - $fs) * 0.1188, 2), $a, $fs2];
    };
    $digits = function ($num, $centers, $y) use (&$R3) { // رقم بخانات: يتعبّأ من يمين الصف (آخر الخانات)
        $num = preg_replace('/\D/', '', (string)$num);
        $off = max(0, count($centers) - strlen($num));
        $y2 = round($y - 0.907 * 2.0 * 0.1188, 2); // 10 → 12pt
        for ($i = 0; $i < strlen($num) && ($off + $i) < count($centers); $i++) $R3[] = [$num[$i], $centers[$off + $i], $y2, 'c', 12];
    };
    $X = function ($x, $y) use (&$R3) { $R3[] = ['×', $x, round($y - 0.907 * 1.0 * 0.1188, 2), 'c', 12]; };

    // 🗺️ الإحداثيات مقيسة على mof_r3.png نفسها: مواقع السطور والخانات مكشوفة آلياً من
    // الصورة (كشف صفوف/أعمدة السواد) ثم تثبيت بصري مكبّراً حقلاً حقلاً — «مش جايين
    // المعلومات بمحلهون على السطر» (2026-08-22): النص يقعد على سطره تماماً (top = سطر −
    // صعود الخط) والأرقام بوسط خاناتها الحقيقية (٩-١٠ خانات بخطوة ~2.08٪ لا 8×2.5).
    // المؤسسة
    $put($esch['name_ar'] ?? '', 76.5, 9.05, 'r', 8.5);
    $digits($esch['finance_number'] ?? '', [56.06, 58.16, 60.24, 62.32, 64.39, 66.46, 68.54, 70.61, 72.71], 12.48); // 9 خانات فعلية — «74.91» كانت حافة اللابل لا خانة (p1 13:15)
    // هل لديه رقم مالي شخصي؟ + الرقم
    if ($mofNum !== '') { $X(47.85, 15.98); $digits($mofNum, [2.24, 4.33, 6.42, 8.48, 10.56, 12.64, 14.72, 16.81, 18.88], 16.13); }
    else { $X(37.25, 15.98); }
    // تعريف المستخدم
    $put($emp['first_name_ar'] ?? '', 84.5, 18.97);
    $put($emp['last_name_ar'] ?? '', 38.5, 19.15);
    $put($emp['father_name_ar'] ?? '', 84.5, 21.23);
    $put($motherAr, 25.2, 21.6);
    if ($sex !== '') $X($sex === 'f' ? 74.5 : 83.2, 23.68); // مجهول → المربعان فارغان
    $natR3 = natDocAr($emp); // 🌍 (2026-11-16)
    $put($natR3, 40.5, 23.8);
    $put($emp['birth_place'] ?? '', 79.5, 26.6);
    $put($bD, 34.3, 26.25, 'c'); $put($bM, 27.3, 26.25, 'c'); $put($bY, 18.8, 26.25, 'c');
    $put($regNo3, 84.0, 28.63);
    $put($regPl3, 56.5, 28.82);
    $X(['single' => 78.4, 'married' => 70.2, 'widow' => 65.0, 'divorced' => 54.75][$marKey], 31.58);
    $put((string)(int)($emp['number_of_children'] ?? 0), 21.5, 31.2);
    $put($hD, 76.0, 34.2, 'c'); $put($hM, 66.0, 34.2, 'c'); $put($hY, 57.5, 34.2, 'c');
    $put(cnssWithBirthYear($emp['nssf_number'] ?? '', $emp['birth_date'] ?? '', ''), 17.7, 33.3); // مزاح قليلاً عن كلمة «الإجتماعي»
    $X(['m' => 22.5, 'd' => 15.2, 'h' => 8.1][$wage], 35.83);
    // الزوج/الزوجة: كل معلوماته من ملف الموظف (تُعبَّأ بشاشة نموذج ر3 — «وين معلومات
    // الزوج/الزوجة» + «ناقصة كتير معلومات» 2026-08-21) + المستفيدون من التنزيل + هل يعمل
    $spNat = in_array(mb_strtolower(trim((string)($emp['spouse_nationality'] ?? ''))), ['lebanese', 'lebanaise', 'libanaise', 'لبنانية', 'لبناني'], true) ? 'لبنانية' : (string)($emp['spouse_nationality'] ?? '');
    [$sD, $sM, $sY] = $dsplit($emp['spouse_birth_date'] ?? '');
    $put($emp['spouse_full_name'] ?? '', 72.5, 40.6);
    $put($emp['spouse_maiden_name'] ?? '', 38.5, 41.0);
    $put($emp['spouse_father_name'] ?? '', 84.0, 43.45);
    $put($emp['spouse_mother_name'] ?? '', 31.8, 43.75);
    $put($spNat, 86.0, 46.3);
    $put($emp['spouse_birth_place'] ?? '', 40.0, 46.65);
    $put($sD, 77.5, 48.95, 'c'); $put($sM, 70.5, 48.95, 'c'); $put($sY, 64.0, 48.95, 'c');
    $put($emp['spouse_id_card'] ?? '', 40.0, 49.25);
    if ($famBenef > 0) $put((string)$famBenef, 57.0, 52.3, 'c');
    if ($isMar) $X((int)($emp['spouse_works'] ?? 0) ? 67.75 : 59.9, 54.28);
    $digits($emp['spouse_mof_number'] ?? '', [61.06, 63.16, 65.24, 67.31, 69.39, 71.46, 73.54, 75.61, 77.69], 57.62);
    if (!empty($emp['spouse_employer_public'])) {
        $put($emp['spouse_employer_name'] ?? '', 66.0, 66.0, 'r', 8.5); // ب — الإدارات العامة: إسم الإدارة
    } else {
        $put($emp['spouse_employer_name'] ?? '', 59.0, 62.5, 'r', 8.5); // أ — القطاع الخاص
        $digits($emp['spouse_employer_mof'] ?? '', [3.03, 5.12, 7.2, 9.27, 11.34, 13.42, 15.5, 17.58, 19.67], 61.5);
    }
    // عنوان السكن
    $put($emp['gouvernorat'] ?? '', 87.5, 68.97);
    $put($emp['district'] ?? '', 69.5, 68.97);
    $put($emp['ville'] ?? '', 46.0, 68.97);
    $put($emp['quartier'] ?? '', 24.2, 68.97); // مزاح عن كلمة «الحي»
    $put($emp['rue'] ?? '', 87.5, 70.31);
    $put($emp['immeuble'] ?? '', 88.0, 71.9);
    $put($emp['etage'] ?? '', 59.0, 71.9);
    $put($emp['phone1'] ?? '', 39.0, 72.45); // سطره أوطى من صف المبنى + مزاح عن كلمة «هاتف»
    $put($emp['phone2'] ?? '', 14.5, 72.36);
    $put($emp['email'] ?? '', 66.0, 75.1, 'r', 8.5);
    // الإفادة (يوقّعها صاحب العمل)
    $put($esch['name_ar'] ?? '', 76.0, 84.05, 'r', 7);
    // 📅 (2026-11-05) تاريخ الطباعة المختار: date=Y-m-d من شاشة ر3 الفردية، أو d/mo/yr من الإفادات الجماعية (كنماذج الضمان)، وإلا اليوم
    $prTs = time();
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_GET['date'] ?? ''))) $prTs = strtotime((string)$_GET['date']) ?: time();
    elseif (isset($_GET['d'], $_GET['mo'], $_GET['yr']) && checkdate((int)$_GET['mo'], (int)$_GET['d'], (int)$_GET['yr'])) $prTs = mktime(12, 0, 0, (int)$_GET['mo'], (int)$_GET['d'], (int)$_GET['yr']);
    $put(date('j', $prTs), 64.5, 91.0, 'c'); $put(date('n', $prTs), 59.0, 91.0, 'c'); $put(date('Y', $prTs), 52.0, 91.0, 'c');
    // 🔴 قسم «خاص بالإدارة» يبقى فاضياً («لازم يبقى فاضي ما يتعبى هيدا الدولة بتعبي» —
    // p1 ‏2026-08-23، يلغي طلب 2026-08-21): لا رقم مالي بخاناته ولا تاريخ تسجيل — الوزارة تعبّيه.

    // 📊 «بدي ياها اكسل كمان» (2026-08-22): نفس النموذج طبق الأصل ملف إكسل — القالب
    // assets/templates/mof_r3_excel.xlsx هو ملف المستخدم r3_exel.xlsx نفسه (صورة النموذج
    // الرسمي قد A4 بورقة إكسل، هوامش صفر + fitToPage) والقيم تُركَّب فوق الصورة كنصوص
    // Text Box بنفس إحداثيات النسخة المطبوعة تماماً (٪ من عرض/طول A4 → EMU).
    if (($_GET['format'] ?? '') === 'xlsx') {
        $tplR3 = __DIR__ . '/../assets/templates/mof_r3_excel.xlsx';
        $tmpR3 = tempnam(sys_get_temp_dir(), 'r3x');
        $okR3 = false;
        if (is_file($tplR3) && @copy($tplR3, $tmpR3) && class_exists('ZipArchive')) {
            $z = new ZipArchive();
            if ($z->open($tmpR3) === true) {
                $dr = $z->getFromName('xl/drawings/drawing1.xml');
                if ($dr !== false) {
                    $Wx = 7562850; $Hx = 10696575; // أبعاد صورة النموذج بالقالب = A4 كاملة (EMU)
                    $shapes = ''; $sid = 100;
                    foreach ($R3 as $f) {
                        [$t, $x, $y, $a, $fs] = $f;
                        $cy = (int)round($fs * 1.6 * 12700);
                        // 🔴 الاتجاه صريح دائماً («R3 ايلي بولس» 2026-08-22): rtl="1" للعربي فقط،
                        // وrtl="0" + lang لاتينية لغيره — بلا تصريح، الإكسل يخمّن من lang=ar
                        // فيقلب الهاتف والإيميل والأرقام حرفاً حرفاً.
                        $isAr = (bool)preg_match('/\p{Arabic}/u', (string)$t);
                        if ($a === 'c') { $cx = 720000; $algn = 'ctr'; $rtl = ' rtl="0"'; }
                        else { $cx = 3000000; $algn = 'r'; $rtl = $isAr ? ' rtl="1"' : ' rtl="0"'; }
                        $rlang = $isAr ? 'ar-LB' : 'en-US';
                        $px = (int)round($Wx * $x / 100 - ($a === 'c' ? $cx / 2 : $cx));
                        if ($px < 0) { $cx += $px; $px = 0; }
                        $py = (int)round($Hx * $y / 100);
                        $txt = htmlspecialchars((string)$t, ENT_XML1 | ENT_QUOTES, 'UTF-8');
                        $sid++;
                        // 🔴 «الارقام والكلمات مش بمحلها» على شاشة الإكسل (2026-08-22): المراسي
                        // المطلقة تكبَّر بنسبة مختلفة عن الصورة مع تكبير شاشة ويندوز (DPI) فتفلّ
                        // النصوص عن السطور. الحل: الصورة والنصوص كلاهما مربوطان بشبكة الخلايا
                        // (twoCellAnchor على شبكة 47 عموداً ×17px و70 صفاً ×16px = A4) — أي تكبير
                        // يطبَّق على الشبكة يطالهما سوية فلا ينفكّان أبداً (شاشة/طباعة/PDF).
                        $pxx = $px / 9525.0; $pyy = $py / 9525.0;          // EMU → بكسل 96dpi
                        $cxx = $cx / 9525.0; $cyy = $cy / 9525.0;
                        $anch = function ($xp, $yp) {                       // بكسل → (عمود/صف + إزاحة)
                            $c = min(46, (int)floor($xp / 17)); $r = min(69, (int)floor($yp / 16));
                            return [$c, (int)round(($xp - $c * 17) * 9525), $r, (int)round(($yp - $r * 16) * 9525)];
                        };
                        [$c1, $o1, $r1, $q1] = $anch($pxx, $pyy);
                        [$c2, $o2, $r2, $q2] = $anch($pxx + $cxx, $pyy + $cyy);
                        $shapes .= '<xdr:twoCellAnchor editAs="twoCell"><xdr:from><xdr:col>' . $c1 . '</xdr:col><xdr:colOff>' . $o1 . '</xdr:colOff><xdr:row>' . $r1 . '</xdr:row><xdr:rowOff>' . $q1 . '</xdr:rowOff></xdr:from>'
                            . '<xdr:to><xdr:col>' . $c2 . '</xdr:col><xdr:colOff>' . $o2 . '</xdr:colOff><xdr:row>' . $r2 . '</xdr:row><xdr:rowOff>' . $q2 . '</xdr:rowOff></xdr:to>'
                            . '<xdr:sp macro="" textlink=""><xdr:nvSpPr><xdr:cNvPr id="' . $sid . '" name="fld' . $sid . '"/><xdr:cNvSpPr txBox="1"/></xdr:nvSpPr>'
                            . '<xdr:spPr><a:xfrm><a:off x="' . $px . '" y="' . $py . '"/><a:ext cx="' . $cx . '" cy="' . $cy . '"/></a:xfrm>'
                            . '<a:prstGeom prst="rect"><a:avLst/></a:prstGeom><a:noFill/><a:ln><a:noFill/></a:ln></xdr:spPr>'
                            . '<xdr:txBody><a:bodyPr wrap="none" lIns="0" tIns="0" rIns="0" bIns="0" anchor="t"/><a:lstStyle/>'
                            . '<a:p><a:pPr algn="' . $algn . '"' . $rtl . '/><a:r><a:rPr lang="' . $rlang . '" sz="' . (int)round($fs * 100) . '" b="1">'
                            . '<a:latin typeface="Arial"/><a:cs typeface="Arial"/></a:rPr><a:t>' . $txt . '</a:t></a:r></a:p>'
                            . '</xdr:txBody></xdr:sp><xdr:clientData/></xdr:twoCellAnchor>';
                    }
                    $z->addFromString('xl/drawings/drawing1.xml', str_replace('</xdr:wsDr>', $shapes . '</xdr:wsDr>', $dr));
                    $okR3 = true;
                }
                $z->close();
            }
        }
        if (!$okR3) { @unlink($tmpR3); http_response_code(500); die('تعذّر توليد ملف الإكسل — القالب mof_r3_excel.xlsx غير متوفر'); }
        $fnR3 = 'R3_' . preg_replace('/[^\p{L}\p{N}_-]+/u', '_', empFullNameAr($emp)) . '.xlsx';
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . rawurlencode($fnR3) . '"; filename*=UTF-8\'\'' . rawurlencode($fnR3));
        header('Content-Length: ' . filesize($tmpR3));
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        readfile($tmpR3);
        @unlink($tmpR3);
        exit;
    }

    $E = function ($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); };
    $F = '';
    foreach ($R3 as $f) {
        $style = 'top:' . $f[2] . '%;font-size:' . $f[4] . 'pt';
        if ($f[3] === 'c') $style .= ';left:' . $f[1] . '%;transform:translateX(-50%)';
        else $style .= ';right:' . round(100 - $f[1], 2) . '%';
        $F .= '<div class="f" style="' . $style . '">' . $E($f[0]) . '</div>';
    }
    header('Content-Type: text/html; charset=UTF-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    echo '<!DOCTYPE html><html dir="rtl" lang="ar"><head><meta charset="utf-8"><meta http-equiv="Cache-Control" content="no-store"><title>نموذج ر3 — طلب تسجيل مستخدم/أجير جديد</title>'
       . '<style>@page{size:A4;margin:0}*{margin:0;padding:0;box-sizing:border-box;-webkit-print-color-adjust:exact!important;print-color-adjust:exact!important}'
       . 'body{font-family:"Segoe UI",Tahoma,Arial,sans-serif;background:#e9edf2}'
       . '.sheet{width:210mm;margin:0 auto;direction:ltr}'
       . '.page{position:relative;width:210mm;height:297mm;background:#fff;overflow:hidden}'
       . '.pbg{position:absolute;inset:0;width:100%;height:100%;display:block;z-index:0}'
       . '.f{position:absolute;z-index:1;color:#000;font-weight:bold;line-height:1.15;white-space:nowrap}'
       . '.bar{text-align:center;margin:10px 0}'
       . '@media print{.bar{display:none}body{background:#fff;margin:0}.sheet{width:210mm;height:297mm;overflow:hidden;margin:0}}'
       . '</style></head><body>'
       . '<div class="bar"><button onclick="window.print()" style="padding:11px 26px;font-size:16px;font-weight:bold;background:#dc2626;color:#fff;border:0;border-radius:6px;cursor:pointer;border-bottom:3px solid rgba(0,0,0,.32);background-image:linear-gradient(180deg,rgba(255,255,255,.24),rgba(0,0,0,.10));box-shadow:inset 0 1px 0 rgba(255,255,255,.4),0 3px 6px rgba(15,23,42,.28)">🖨️ اطبع / احفظ PDF</button>'
       . '<div style="color:#475569;font-size:13px;margin-top:6px">اكبس الزرّ ثمّ اختر طابعتك أو «حفظ كـ PDF» — نموذج ر3 طبق الأصل الرسمي (Margins = None)</div></div>'
       . '<div class="sheet"><div class="page"><img class="pbg" src="' . BASE_URL . 'assets/templates/mof_r3.png" alt=""> ' . $F . '</div></div>'
       . '</body></html>';
    exit;
}

/* ============================================================================
 * 🏛️ نماذج وزارة المالية ر5/ر6/ر10 طبق الأصل («بعتلك اكسل بدي ياهون طبق الاصل
 * r3,r6,r5,r10» — 2026-08-23): القوالب هي ملفات المستخدم نفسها (مفرَّغة من بيانات
 * العيّنة) assets/templates/mof_r5|r6|r10.xlsx + صورة 300dpi للطباعة + إحداثيات كل
 * خانة معايَرة آلياً بماركرات من PDF إكسل نفسه (mof_rX.pos.json — 187 خانة).
 *   - زر الطباعة: صورة القالب + القيم فوقها بمواقعها الحقيقية (يعمل محلياً وأونلاين).
 *   - زر «Excel رسمي»: تعبئة خانات القالب نفسه (تنسيقه ونمط أرقامه كما هو).
 * الأرقام من monthly_salaries حصراً (قاعدة «مصدر واحد») بمنطق ر10 الفصلي المعتمد:
 * السنة الميلادية = ٤ فصول تُجمع، فالسنوي «يركب» على مجموع الفصول بالمليم.
 * ========================================================================== */

/** صفحة العرض/الطباعة طبق الأصل: صورة القالب + القيم بإحداثياتها المعايَرة */
function mofOverlayServe($tplKey, $titleAr, array $vals, array $widths = []) {
    $posFile = __DIR__ . '/../assets/templates/' . $tplKey . '.pos.json';
    $pos = is_file($posFile) ? (json_decode((string)file_get_contents($posFile), true) ?: []) : [];
    $cells = $pos['cells'] ?? [];
    $E = function ($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); };
    $F = '';
    foreach ($vals as $ref => $v) {
        $v = trim((string)$v);
        if ($v === '' || !isset($cells[$ref])) continue;
        $p = $cells[$ref];
        $fs = (float)$p['fs'];
        // تصغير تلقائي للنص الطويل (متل shrinkToFit): الحدّ = المساحة المقيسة حتى أقرب
        // تسمية مطبوعة (w بpos.json — «القيم فوق التسميات» p1 ‏2026-08-23) أو حدّ صريح
        $maxw = $widths[$ref] ?? ($p['w'] ?? null);
        if ($maxw !== null) {
            $len = function_exists('mb_strlen') ? mb_strlen($v, 'UTF-8') : strlen($v);
            $estPct = $len * $fs * 0.52 / 5.9532; // عرض تقريبي ٪ من عرض A4
            if ($estPct > $maxw) $fs = max(6.0, round($fs * $maxw / $estPct, 1));
        }
        $style = 'top:' . $p['y'] . '%;font-size:' . $fs . 'pt';
        if ($p['a'] === 'c') $style .= ';left:' . $p['x'] . '%;transform:translateX(-50%)';
        elseif ($p['a'] === 'l') $style .= ';left:' . $p['x'] . '%';
        else $style .= ';right:' . round(100 - (float)$p['x'], 3) . '%';
        $F .= '<div class="f" style="' . $style . '">' . $E($v) . '</div>';
    }
    header('Content-Type: text/html; charset=UTF-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    echo '<!DOCTYPE html><html dir="rtl" lang="ar"><head><meta charset="utf-8"><meta http-equiv="Cache-Control" content="no-store"><title>' . $E($titleAr) . '</title>'
       . '<style>@page{size:A4;margin:0}*{margin:0;padding:0;box-sizing:border-box;-webkit-print-color-adjust:exact!important;print-color-adjust:exact!important}'
       . 'body{font-family:Calibri,"Segoe UI",Tahoma,Arial,sans-serif;background:#e9edf2}'
       . '.sheet{width:210mm;margin:0 auto;direction:ltr}'
       . '.page{position:relative;width:210mm;height:297mm;background:#fff;overflow:hidden}'
       . '.pbg{position:absolute;inset:0;width:100%;height:100%;display:block;z-index:0}'
       . '.f{position:absolute;z-index:1;color:#000;line-height:1.18;white-space:nowrap}'
       . '.bar{text-align:center;margin:10px 0}'
       . '@media print{.bar{display:none}body{background:#fff;margin:0}.sheet{width:210mm;height:297mm;overflow:hidden;margin:0}}'
       . '</style></head><body>'
       . '<div class="bar"><button onclick="window.print()" style="padding:11px 26px;font-size:16px;font-weight:bold;background:#dc2626;color:#fff;border:0;border-radius:6px;cursor:pointer;border-bottom:3px solid rgba(0,0,0,.32);background-image:linear-gradient(180deg,rgba(255,255,255,.24),rgba(0,0,0,.10));box-shadow:inset 0 1px 0 rgba(255,255,255,.4),0 3px 6px rgba(15,23,42,.28)">🖨️ اطبع / احفظ PDF</button>'
       . '<div style="color:#475569;font-size:13px;margin-top:6px">اكبس الزرّ ثمّ اختر طابعتك أو «حفظ كـ PDF» — ' . $E($titleAr) . ' طبق الأصل الرسمي (Margins = None)</div></div>'
       . '<div class="sheet"><div class="page"><img class="pbg" src="' . BASE_URL . 'assets/templates/' . $tplKey . '.png" alt=""> ' . $F . '</div></div>'
       . '</body></html>';
    exit;
}

/** بثّ قالب إكسل معبّأً (طبق الأصل) — تعبئة PHP خالصة (تعديل الخانات فقط): القالب يبقى
 *  بايت-بايت كملف المستخدم (مسار python/openpyxl يعيد كتابة الملف فيرمي أجزاءً منه).
 *  $checkbox: رقم مربع «الوضع العائلي» (1=أعزب 2=متزوج 3=أرمل 4=مطلق) يُعلَّم بالقالب
 *  (ctrlPropN + شكل VML المقابل s102(4+N)) — القالب محفوظ كله بلا علامات. */
function mofXlsxServe($tplKey, array $cells, $fname, $checkbox = 0) {
    $tpl = __DIR__ . '/../assets/templates/' . $tplKey . '.xlsx';
    $tmp = tempnam(sys_get_temp_dir(), 'mof');
    if (!is_file($tpl) || !phpFillXlsxTemplate($tpl, $cells, $tmp)) {
        @unlink($tmp);
        http_response_code(500);
        die('تعذّر توليد ملف الإكسل — القالب ' . htmlspecialchars($tplKey, ENT_QUOTES, 'UTF-8') . '.xlsx غير متوفر');
    }
    if ($checkbox >= 1 && $checkbox <= 4 && class_exists('ZipArchive')) {
        $z = new ZipArchive();
        if ($z->open($tmp) === true) {
            $cpName = 'xl/ctrlProps/ctrlProp' . (int)$checkbox . '.xml';
            $cp = $z->getFromName($cpName);
            if ($cp !== false && strpos($cp, 'checked=') === false) {
                $z->addFromString($cpName, str_replace('objectType="CheckBox"', 'objectType="CheckBox" checked="Checked"', $cp));
            }
            $vml = $z->getFromName('xl/drawings/vmlDrawing1.vml');
            $shapeId = '_x0000_s' . (1024 + (int)$checkbox);
            if ($vml !== false && preg_match('/<v:shape id="' . $shapeId . '".*?<\/v:shape>/s', $vml, $mSh)
                && strpos($mSh[0], '<x:Checked>') === false) {
                $sh2 = preg_replace('/(<x:ClientData[^>]*>)/', '$1<x:Checked>1</x:Checked>', $mSh[0], 1);
                $z->addFromString('xl/drawings/vmlDrawing1.vml', str_replace($mSh[0], $sh2, $vml));
            }
            $z->close();
        }
    }
    $fn = $fname . '.xlsx';
    while (ob_get_level()) ob_end_clean();
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . rawurlencode($fn) . '"; filename*=UTF-8\'\'' . rawurlencode($fn));
    header('Content-Length: ' . filesize($tmp));
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    readfile($tmp);
    @unlink($tmp);
    exit;
}

if ($form === 'mof_r567') {
    if (($_GET['retro'] ?? '') === '1') $GLOBALS['msa_mof_retro'] = 1;   // 📅🧾 خياره: ضمّ فرق المفعول الرجعي للتصريح السنوي
    /* 📤 ملف الوزارة السنوي R567 («منبعت للدولة نهاية كل سنة ملف فيه ر5 ور6 ور7» —
     * 2026-08-23): قالب الوزارة الرسمي بالماكرو (ملف المستخدم R567.xlsm نفسه مفرَّغاً،
     * assets/templates/mof_r567.xlsm) يُعبَّأ بثلاث أوراقه — R5 إجمالي السنة، R6 صف لكل
     * موظف، R7 التاركون — ثم يفتح المستخدم الملف ويكبس زرّ الوزارة فيولّد R567.xml
     * المشفَّر للرفع على بوابة المالية. 🔴 الأسماء الجغرافية والوضع العائلي بمفردات
     * قوائم الوزارة حرفياً (الماكرو يحوّلها أكواداً بصيَغ INDEX/MATCH داخل القالب).
     * &check=1 يعرض تقرير تدقيق الأسماء على قوائم الأكواد قبل التوليد. */
    ensureMofProfile20260823();
    ensureEmployeeChildren20260823();
    $fy = (int)($_GET['fy'] ?? 0);
    if ($fy < 2000 || $fy > 2100) $fy = mofDefaultFy();   // 📅 السنة المختارة من فوق
    $empFilter = mofEmpFilterSql($db);
    $serial567 = function ($dateStr) { return (int)round((strtotime($dateStr) - strtotime('1899-12-30')) / 86400); };
    $s0 = currentSchool() ?: institutionSchoolPick() ?: institutionGroupSchool(); // 🏫 مدرسة واحدة أو مجموعة (2026-09-25)
    $ss = $db->prepare("SELECT * FROM schools WHERE id=?");
    $ss->execute([(int)($s0['id'] ?? 0)]);
    $sch = (!empty($s0['_group_ids'])) ? $s0 : ($ss->fetch() ?: $s0);
    $prof = mofProfile($sch);
    $finNum = preg_replace('/\D/', '', (string)($sch['finance_number'] ?? ''));

    // ١+٢) المصدر السنوي الموحّد: صفوف الموظفين ومجاميعها — نفس أرقام نموذج ر5 المستقل حرفياً
    $yd567 = mofYearEmpData($db, $fy, $empFilter);
    $empRows = $yd567['rows'];
    $S5 = $yd567['sum'];

    // ٣) التاركون خلال السنة (ر7)
    $lv = $db->prepare("SELECT * FROM employees WHERE is_deleted=0 AND " . schoolScopeWhere('school_id') . "
        AND " . leftDateSqlFor('finance') . " BETWEEN ? AND ?
        ORDER BY (COALESCE(finance_ministry_number,'') REGEXP '[0-9]') DESC,
            COALESCE(NULLIF(first_name_ar,''),first_name_fr)");
    $lv->execute([$fy . '-01-01', $fy . '-12-31']);
    $leavers = $lv->fetchAll();

    // ٤) تدقيق الأسماء على قوائم أكواد الوزارة (&check=1)
    $geo = json_decode((string)@file_get_contents(__DIR__ . '/../assets/templates/mof_r567_geo.json'), true) ?: [];
    $govNames = array_keys($geo['govs'] ?? []);
    $cazaNames = array_column($geo['cazas'] ?? [], 'name');
    $townNames = array_column($geo['towns'] ?? [], 'name');
    if (($_GET['check'] ?? '') === '1') {
        // ✍️ تصحيح مباشر من شاشة الفحص نفسها («بدون ما ارجع فوت على ملف الأستاذ» 2026-08-24):
        // قوائم اختيار من لوائح الوزارة حصراً + تدقيق هرمي (القضاء ضمن محافظته والبلدة ضمن قضائها)
        if (($_POST['geo_save'] ?? '') === '1') {
            requireCsrf();
            $gMsg = ''; $gErr = '';
            if (!isAdmin()) { $gErr = 'صلاحية المدير مطلوبة للتصحيح'; }
            else {
                $eid4 = (int)($_POST['emp'] ?? 0);
                $gvP = trim((string)($_POST['gov'] ?? '')); $czP = trim((string)($_POST['caza'] ?? '')); $twP = trim((string)($_POST['town'] ?? ''));
                $finP = preg_replace('/[^0-9]/', '', (string)($_POST['fin'] ?? ''));
                $st4 = $db->prepare("SELECT * FROM employees WHERE id=? AND is_deleted=0 AND " . schoolScopeWhere('school_id'));
                $st4->execute([$eid4]);
                if (!($tgt4 = $st4->fetch())) $gErr = 'الموظف غير موجود ضمن نطاق المدرسة الحالي';
                else {
                    $sets4 = []; $vals4 = [];
                    if ($gvP !== '' || $czP !== '' || $twP !== '') {
                        $govId4 = $geo['govs'][$gvP] ?? null; $cazaId4 = null; $okTown4 = false;
                        if ($govId4 !== null) foreach (($geo['cazas'] ?? []) as $c4) if ($c4['name'] === $czP && $c4['gov'] === $govId4) { $cazaId4 = $c4['id']; break; }
                        if ($cazaId4 !== null) foreach (($geo['towns'] ?? []) as $t4) if ($t4['name'] === $twP && $t4['caza'] === $cazaId4) { $okTown4 = true; break; }
                        if ($okTown4) { $sets4[] = 'gouvernorat=?'; $vals4[] = $gvP; $sets4[] = 'district=?'; $vals4[] = $czP; $sets4[] = 'ville=?'; $vals4[] = $twP; }
                        else $gErr = 'العنوان غير مطابق لتسلسل قوائم الوزارة (محافظة ← قضاء ← بلدة) — ما انحفظ شي';
                    }
                    if ($gErr === '' && $finP !== '') { $sets4[] = 'finance_ministry_number=?'; $vals4[] = $finP; }
                    if ($gErr === '' && $sets4) {
                        $vals4[] = $eid4;
                        $db->prepare('UPDATE employees SET ' . implode(',', $sets4) . ' WHERE id=?')->execute($vals4);
                        $gMsg = empFullNameAr($tgt4);
                    } elseif ($gErr === '') $gErr = 'ما في شي مختار للحفظ';
                }
            }
            // PRG: إعادة توجيه حتى لا يتكرّر الحفظ عند تحديث الصفحة
            $qs4 = $_GET; unset($qs4['gsaved'], $qs4['gerr']);
            if ($gMsg !== '') $qs4['gsaved'] = $gMsg; elseif ($gErr !== '') $qs4['gerr'] = $gErr;
            header('Location: ' . basename(strtok($_SERVER['REQUEST_URI'], '?')) . '?' . http_build_query($qs4));
            exit;
        }
        // ✅ التصحيح التلقائي أولاً («صححهن متل ما كتبتهن الدولة»): كل بلدة لها حل وحيد
        // بقوائم الوزارة تتصحّح فوراً بملف الموظف — والملتبس فقط يُعرض تحت لقراره
        $autoFixed = r567GeoAutoFix($db, schoolScopeWhere('school_id'));
        if ($autoFixed) {
            // أعد بناء الصفوف بعد التصحيح حتى لا تُعرض القيم القديمة كمشاكل
            foreach ($empRows as &$rr2) {
                $q2r = $db->prepare("SELECT gouvernorat, district, ville FROM employees WHERE id=?");
                $q2r->execute([(int)$rr2['e']['id']]);
                if ($f2r = $q2r->fetch()) { $rr2['e']['gouvernorat'] = $f2r['gouvernorat']; $rr2['e']['district'] = $f2r['district']; $rr2['e']['ville'] = $f2r['ville']; }
            }
            unset($rr2);
        }
        // 🔴 صيَغ الوزارة تطابق التسلسل لا الاسم وحده: القضاء ضمن محافظته والبلدة ضمن قضائها
        // (MATCH(بلدة & كود القضاء) — بلدة صحيحة بقضاء غلط = كود 0)
        $cazaByGov = []; $cazaId2Name = [];
        foreach (($geo['cazas'] ?? []) as $cz) { $cazaByGov[$cz['name']][] = $cz; $cazaId2Name[$cz['id']] = $cz['name']; }
        $townByName = [];
        foreach (($geo['towns'] ?? []) as $tw) $townByName[$tw['name']][] = $tw;
        $nearest = function ($val, $list) {
            $best = ''; $bestP = 0;
            foreach ($list as $cand) { similar_text($val, $cand, $pct); if ($pct > $bestP) { $bestP = $pct; $best = $cand; } }
            return $bestP >= 55 ? ' ← الأقرب بقائمة الوزارة: «' . $best . '»' : '';
        };
        $probs = [];
        $fixRows = []; $fixSeen = []; // صفوف التصحيح المباشر: موظف واحد بصفّ واحد مهما تعدّدت خاناته
        foreach ($empRows as $r2) {
            $e2 = $r2['e'];
            $nm2 = empFullNameAr($e2);
            $pc0 = count($probs);
            // 🔴 رقم المالية إلزامي: ماكرو الوزارة يقف عند أول صف بلا رقم فيسقط هو ومن بعده
            if (preg_replace('/\D/', '', (string)($e2['finance_ministry_number'] ?? '')) === '') {
                $probs[] = [$nm2, 'رقم المالية (إلزامي — بدونه يسقط من ملف الوزارة)', '(فارغ)'];
            }
            $gv = trim((string)($e2['gouvernorat'] ?? ''));
            $cz = trim((string)($e2['district'] ?? ''));
            $tw = trim((string)($e2['ville'] ?? ''));
            $govId = null; $cazaId = null;
            if ($gv === '') $probs[] = [$nm2, 'المحافظة', '(فارغة)'];
            elseif (!isset($geo['govs'][$gv])) $probs[] = [$nm2, 'المحافظة', $gv . $nearest($gv, $govNames)];
            else $govId = $geo['govs'][$gv];
            if ($cz === '') $probs[] = [$nm2, 'القضاء', '(فارغ)'];
            elseif (!isset($cazaByGov[$cz])) $probs[] = [$nm2, 'القضاء', $cz . $nearest($cz, $cazaNames)];
            else {
                $hit = null;
                foreach ($cazaByGov[$cz] as $c3) if ($govId === null || $c3['gov'] === $govId) { $hit = $c3; break; }
                if ($hit) $cazaId = $hit['id'];
                else $probs[] = [$nm2, 'القضاء', $cz . ' — مش بمحافظة «' . $gv . '» بقوائم الوزارة'];
            }
            if ($tw === '') $probs[] = [$nm2, 'البلدة', '(فارغة)'];
            elseif (!isset($townByName[$tw])) $probs[] = [$nm2, 'البلدة', $tw . $nearest($tw, $townNames)];
            elseif ($cazaId !== null) {
                $ok3 = false;
                foreach ($townByName[$tw] as $t3) if ($t3['caza'] === $cazaId) { $ok3 = true; break; }
                if (!$ok3) {
                    $where3 = implode('/', array_unique(array_map(fn($t3) => $cazaId2Name[$t3['caza']] ?? '؟', $townByName[$tw])));
                    $probs[] = [$nm2, 'البلدة', $tw . ' — بقوائم الوزارة هالبلدة بقضاء «' . $where3 . '» لا «' . $cz . '»: صحّح القضاء أو البلدة'];
                }
            }
            if (count($probs) > $pc0) {
                $newProbs = array_slice($probs, $pc0);
                $fixSeen[(int)$e2['id']] = 1;
                $fixRows[] = ['e' => $e2, 'name' => $nm2, 'issues' => $newProbs,
                    'geo' => (bool)array_filter($newProbs, fn($p3) => strpos($p3[1], 'رقم المالية') !== 0),
                    'fin' => (bool)array_filter($newProbs, fn($p3) => strpos($p3[1], 'رقم المالية') === 0)];
            }
        }
        foreach ($leavers as $le2) {
            if (preg_replace('/\D/', '', (string)($le2['finance_ministry_number'] ?? '')) === '') {
                $nm3 = empFullNameAr($le2);
                $probs[] = [$nm3, 'رقم المالية — تارك (ر7)', '(فارغ)'];
                if (!isset($fixSeen[(int)$le2['id']])) {
                    $fixSeen[(int)$le2['id']] = 1;
                    $fixRows[] = ['e' => $le2, 'name' => $nm3, 'geo' => false, 'fin' => true,
                        'issues' => [[$nm3, 'رقم المالية — تارك (ر7)', '(فارغ)']]];
                }
            }
        }
        header('Content-Type: text/html; charset=UTF-8');
        echo '<!DOCTYPE html><html dir="rtl" lang="ar"><head><meta charset="utf-8"><title>تدقيق أسماء R567</title>'
           . '<style>body{font-family:"Segoe UI",Tahoma,sans-serif;background:#f1f5f9;padding:24px}table{border-collapse:collapse;background:#fff;width:100%;max-width:1100px;margin:0 auto}td,th{border:1px solid #cbd5e1;padding:6px 12px;text-align:right}th{background:#1F4E5F;color:#fff}h2{text-align:center}'
           . '.gfix{display:flex;flex-wrap:wrap;gap:5px;align-items:center}.gfix select,.gfix input{padding:5px 8px;border:1px solid #94a3b8;border-radius:6px;font-family:inherit;font-size:14px;max-width:170px}'
           . '.gfix button{background:#166534;color:#fff;border:0;border-radius:6px;padding:6px 14px;font-family:inherit;font-size:14px;font-weight:700;cursor:pointer}.gfix button:hover{background:#14532d}'
           . '.flash-ok{max-width:1100px;margin:0 auto 14px;background:#dcfce7;color:#166534;border:1px solid #86efac;border-radius:8px;padding:10px 16px;font-weight:700;text-align:center}'
           . '.flash-err{max-width:1100px;margin:0 auto 14px;background:#fee2e2;color:#b91c1c;border:1px solid #fca5a5;border-radius:8px;padding:10px 16px;font-weight:700;text-align:center}</style></head><body>'
           . '<h2>تدقيق الأسماء الجغرافية على قوائم أكواد الوزارة — ' . $fy . '</h2>';
        if (($_GET['gsaved'] ?? '') !== '') echo '<div class="flash-ok">✅ انحفظ تصحيح «' . e($_GET['gsaved']) . '» بملف الموظف — والخطأ راح من اللائحة تحت.</div>';
        if (($_GET['gerr'] ?? '') !== '') echo '<div class="flash-err">⚠️ ' . e($_GET['gerr']) . '</div>';
        if ($autoFixed) {
            echo '<p style="text-align:center;color:#166534;font-weight:700">✅ صحّحت تلقائياً ' . count($autoFixed) . ' عنواناً حسب تهجئة قوائم الوزارة:</p>'
               . '<table style="margin-bottom:18px"><tr><th>الموظف</th><th>قبل</th><th>صار (تهجئة الوزارة)</th></tr>';
            foreach ($autoFixed as $af) echo '<tr><td>' . e($af['name']) . '</td><td>' . e($af['from']) . '</td><td><strong>' . e($af['to']) . '</strong></td></tr>';
            echo '</table>';
        }
        if (!$probs) {
            echo '<p style="text-align:center;font-size:18px;color:#166534;font-weight:700">✅ كل أسماء المحافظات والأقضية والبلدات (' . count($empRows) . ' موظفاً) مطابقة لقوائم الوزارة — الأكواد رح تطلع صح.</p>';
        } elseif (isAdmin()) {
            // ✍️ التصحيح المباشر: صف واحد لكل موظف — القوائم من لوائح الوزارة نفسها فما بينحفظ إلا الصح
            echo '<p style="text-align:center;color:#b91c1c;font-weight:700">⚠️ ' . count($probs) . ' خانة غير مطابقة — الكود سيطلع 0 بالملف. صحّحها مباشرة من هون (بتنحفظ فوراً بملف الموظف، بلا ما تفوت عليه):</p>'
               . '<table><tr><th>الموظف</th><th>المشكلة</th><th>التصحيح المباشر</th></tr>';
            foreach ($fixRows as $fr) {
                $e4 = $fr['e'];
                $issues = implode('<br>', array_map(fn($p3) => '<strong>' . e($p3[1]) . '</strong>: ' . e($p3[2]), $fr['issues']));
                $frm = '<form method="post" class="gfix">' . csrfField()
                     . '<input type="hidden" name="geo_save" value="1"><input type="hidden" name="emp" value="' . (int)$e4['id'] . '">';
                if ($fr['geo']) {
                    $frm .= '<select name="gov" class="g-gov" data-v="' . e(trim((string)($e4['gouvernorat'] ?? ''))) . '"></select>'
                          . '<select name="caza" class="g-caza" data-v="' . e(trim((string)($e4['district'] ?? ''))) . '"></select>'
                          . '<select name="town" class="g-town" data-v="' . e(trim((string)($e4['ville'] ?? ''))) . '"></select>';
                }
                if ($fr['fin']) $frm .= '<input name="fin" inputmode="numeric" placeholder="رقم المالية" style="width:120px">';
                $frm .= '<button type="submit">💾 حفظ / Enregistrer</button></form>';
                echo '<tr><td style="white-space:nowrap">' . e($fr['name']) . '</td><td>' . $issues . '</td><td>' . $frm . '</td></tr>';
            }
            echo '</table>';
        } else {
            echo '<p style="text-align:center;color:#b91c1c;font-weight:700">⚠️ ' . count($probs) . ' خانة غير مطابقة — الكود سيطلع 0 بالملف. صحّحها بملف الموظف (عنوان السكن) بنفس تهجئة قوائم الوزارة:</p><table><tr><th>الموظف</th><th>الخانة</th><th>القيمة الحالية</th></tr>';
            foreach ($probs as $p2) echo '<tr><td>' . e($p2[0]) . '</td><td>' . e($p2[1]) . '</td><td><strong>' . e($p2[2]) . '</strong></td></tr>';
            echo '</table>';
        }
        // القوائم المتسلسلة: اختيار المحافظة يحصر الأقضية بأقضيتها، والقضاء يحصر البلدات ببلداته
        if ($probs && isAdmin()) {
            echo '<script>const GEO=' . json_encode(['govs' => $geo['govs'] ?? [], 'cazas' => array_values($geo['cazas'] ?? []), 'towns' => array_values($geo['towns'] ?? [])], JSON_UNESCAPED_UNICODE) . ';'
               . <<<'JS'
document.querySelectorAll('form.gfix').forEach(function(f){
  var sg=f.querySelector('.g-gov'), sc=f.querySelector('.g-caza'), st=f.querySelector('.g-town');
  if(sg){
    function opt(sel, items, cur, ph){
      sel.innerHTML='';
      var o0=document.createElement('option'); o0.value=''; o0.textContent=ph; sel.appendChild(o0);
      items.forEach(function(n){ var o=document.createElement('option'); o.value=n; o.textContent=n; if(n===cur) o.selected=true; sel.appendChild(o); });
    }
    function govId(){ return GEO.govs[sg.value]; }
    function cazaId(){ var g=govId(); var c=GEO.cazas.find(function(x){return x.name===sc.value && x.gov===g;}); return c?c.id:null; }
    function fillCaza(cur){ var g=govId(); opt(sc, GEO.cazas.filter(function(x){return x.gov===g;}).map(function(x){return x.name;}), cur, '— القضاء —'); }
    function fillTown(cur){ var c=cazaId(); var ts=GEO.towns.filter(function(x){return x.caza===c;}).map(function(x){return x.name;}); ts.sort(function(a,b){return a.localeCompare(b,'ar');}); opt(st, ts, cur, '— البلدة —'); }
    opt(sg, Object.keys(GEO.govs), sg.dataset.v, '— المحافظة —');
    fillCaza(sc.dataset.v); fillTown(st.dataset.v);
    sg.addEventListener('change', function(){ fillCaza(''); fillTown(''); });
    sc.addEventListener('change', function(){ fillTown(''); });
  }
  f.addEventListener('submit', function(ev){
    if(sg && (sg.value==='' || sc.value==='' || st.value==='')){ ev.preventDefault(); alert('اختر المحافظة والقضاء والبلدة الثلاثة قبل الحفظ'); }
  });
});
JS
               . '</script>';
        }
        echo '</body></html>';
        exit;
    }

    // ٥) بناء خانات الأوراق الثلاث
    $r6c = [
        'C6' => trim(($sch['name_ar'] ?? '') . ($prof['town'] !== '' ? ' - ' . $prof['town'] : '')),
        'F6' => $fy, 'C7' => $prof['trade_name'], 'C8' => $finNum,
        'F8' => count($empRows), 'F12' => count($empRows),
    ];
    $rowN = 16;
    // 🔴 «الأرقام بر5 لازم تطابق ر6» (2026-08-24): كل قيم الصف جاهزة من mofYearEmpData
    // (المصدر الموحّد) — ومجاميعها $S5 هي نفسها التي تُكتب بورقة ر5
    foreach ($empRows as $i => $r2) {
        $e2 = $r2['e']; $a2 = $r2['a']; $d2 = $r2['d'];
        $base2 = $d2['base']; $exw2 = $d2['extraw']; $aide2 = $d2['aide'];
        $fam2 = $d2['fam']; $tr2 = $d2['trans'];
        $tb2 = $d2['tb']; $tax2 = $d2['tax'];
        $isMar2 = ($r2['mar'] === 'متزوج');
        $famSp = $isMar2 ? $fam2 : 0; $famCh = $isMar2 ? 0 : $fam2;
        $tot1 = $d2['tot1']; $tot2 = $d2['tot2']; $tot3 = $d2['tot3'];
        $oth2 = $d2['other'];
        $net350 = $d2['net350'];
        $from2 = sprintf('%04d-%02d-01', $fy, (int)$a2['m1']);
        $to2 = date('d/m/Y', strtotime(date('Y-m-t', strtotime(sprintf('%04d-%02d-01', $fy, (int)$a2['m2'])))));
        $R = $rowN + $i;
        $r6c += [
            'A' . $R => $i + 1,
            'B' . $R => trim((string)($e2['first_name_ar'] ?: $e2['first_name_fr'])),
            'C' . $R => trim((string)($e2['father_name_ar'] ?? '')),
            'D' . $R => trim((string)($e2['last_name_ar'] ?: $e2['last_name_fr'])),
            'E' . $R => preg_replace('/\D/', '', (string)($e2['finance_ministry_number'] ?? '')),
            'F' . $R => cnssOccupationAr($e2), 'G' . $R => 'شهري', 'I' . $R => $r2['mar'],
            'K' . $R => $r2['kids'], 'L' . $R => $r2['benef'],
            'M' . $R => $serial567($from2), 'O' . $R => $to2, 'Q' . $R => min(365, (int)$a2['mcnt'] * 30),
            'R' . $R => mofArOnly($e2['gouvernorat'] ?? ''), 'T' . $R => mofArOnly($e2['district'] ?? ''),
            'V' . $R => mofArOnly($e2['ville'] ?? ''), 'X' . $R => mofR6Quarter($e2),
            'Y' . $R => mofArOnly($e2['rue'] ?? ''), 'Z' . $R => mofArOnly($e2['immeuble'] ?? ''),
            'AA' . $R => mofR6Floor($e2), 'AB' . $R => mofR6Phones($e2, $sch)[0],
            'AC' . $R => mofR6Phones($e2, $sch)[1], 'AG' . $R => mofR6Email($e2),
            'AH' . $R => $base2, 'AI' . $R => 0, 'AJ' . $R => $base2,
            'AN' . $R => $exw2 ?: '', 'AO' . $R => $exw2 ?: '',
            'AP' . $R => $famSp, 'AQ' . $R => $famSp, 'AR' . $R => 0,
            'AS' . $R => $famCh, 'AT' . $R => $famCh, 'AU' . $R => 0,
            'AV' . $R => $tr2, 'AW' . $R => $tr2, 'AX' . $R => 0,
            'CB' . $R => $aide2 ?: '', 'CC' . $R => 0, 'CD' . $R => $aide2 ?: '',
            'CE' . $R => $tot1, 'CF' . $R => $tot2, 'CG' . $R => $tot3,
            'CH' . $R => $r2['fd'] ?: '', 'CI' . $R => $oth2 ?: '', 'CJ' . $R => $net350, 'CK' . $R => $tax2,
        ];
    }
    // 🧮 (2026-12-07 «مش لازم ر6 للجميع يكون في مجموع كل عامود حتى نقارن… منشيل المجموع قبل الارسال»):
    // &compare=1 = نسخة للمقارنة فقط — نفس الملف بالحرف + سطر «المجموع» تحت آخر موظف لكل عمود مبالغ (AH..CK).
    // ملف الوزارة نفسه (بلا compare) يبقى نظيفاً بلا مجموع ⇒ لا خطر نسيان شيل السطر قبل الإرسال.
    $cmp567 = (($_GET['compare'] ?? '') === '1');
    if ($cmp567 && !empty($empRows)) {
        $Rt = $rowN + count($empRows) + 1; $tot567 = [];
        foreach ($r6c as $ref567 => $v567) {
            if (!preg_match('/^([A-Z]{2})(\d+)$/', (string)$ref567, $m567) || (int)$m567[2] < $rowN) continue;
            if (strcmp($m567[1], 'AH') < 0 || strcmp($m567[1], 'CK') > 0 || !is_numeric($v567)) continue;
            $tot567[$m567[1]] = ($tot567[$m567[1]] ?? 0) + (float)$v567;
        }
        $r6c['B' . $Rt] = 'المجموع (للمقارنة فقط — لا يُرسل)';
        foreach ($tot567 as $c567 => $v567) $r6c[$c567 . $Rt] = (int)round($v567);
    }
    // ورقة ر5: كل سطر = مجموع عموده بورقة ر6 (120=ΣCE، 130=ΣAV، 150=ΣCI+العائلي،
    // 160=Σالأساس الخاضع، 170=ΣCH، 180=ΣCJ، 190=ΣCK) — السلسلة الحسابية تامة بالمليم
    // 🎯 المراسي = صناديق الإدخال الحقيقية بالقالب (p1 ‏2026-08-24: «####» بالتسجيل ورقم
    // عمودي بالفاكس — كنا نكتب بخلايا ضيقة/تسميات مدموجة): بلوك المركز الرئيسي أعمدة C..G
    // وبلوك محل الإقامة المختار للتبليغ أعمدة L..Q (I..K تسميات مدموجة ممنوع الكتابة فيها)
    $lotP567 = array_pad(explode('/', (string)$prof['lot'], 2), 2, '');
    $lotA567 = trim($lotP567[0]); $lotB567 = trim($lotP567[1]);
    $r5c = [
        'C5' => $sch['name_ar'] ?? '', 'C7' => $finNum, 'C8' => $prof['trade_name'],
        'K6' => $serial567($fy . '-01-01'), 'P6' => '31/12/' . $fy,
        'K7' => $serial567($fy . '-01-01'), 'P7' => '31/12/' . $fy,
        'C11' => $prof['gov'], 'L11' => $prof['gov'], 'C12' => $prof['caza'], 'L12' => $prof['caza'],
        'C13' => $prof['town'], 'L13' => $prof['town'], 'G13' => $prof['quarter'], 'Q13' => $prof['quarter'],
        'C14' => $prof['street'], 'L14' => $prof['street'], 'G14' => $prof['cadastral'], 'Q14' => $prof['cadastral'],
        'C15' => $lotA567, 'E15' => $lotB567, 'L15' => $lotA567, 'N15' => $lotB567,
        'Q15' => $prof['building'], 'C16' => $prof['floor'], 'L16' => $prof['floor'],
        'G16' => $sch['phone'] ?? '', 'Q16' => $sch['phone'] ?? '',
        'C17' => $prof['fax'], 'L17' => $prof['fax'],
        'C18' => $prof['pob'], 'L18' => $prof['pob'], 'G18' => $prof['region'], 'Q18' => $prof['region'],
        'C19' => $prof['email'], 'L19' => $prof['email'],
        'C22' => $prof['contact_name'], 'K22' => $prof['preparer_name'],
        'C23' => $prof['contact_reg'], 'L23' => $prof['preparer_reg'],
        'C24' => $prof['contact_phone'], 'G24' => $prof['contact_fax'],
        'J24' => $prof['preparer_phone'], 'O24' => $prof['preparer_fax'],
        'F28' => count($empRows),
        'L31' => $S5['paid'], 'L33' => $S5['paid'], 'L34' => $S5['trans'] ?: '',
        'L36' => ($S5['other'] + $S5['fam']) ?: '',
        'L37' => $S5['tb'], 'L38' => $S5['fd'] ?: '', 'L39' => $S5['net'], 'L40' => $S5['tax'],
        'K48' => $S5['net'], 'K49' => $S5['tax'], 'K50' => $S5['tax'], 'K51' => 0, 'K54' => 0,
        'B54' => $S5['tax'], 'B60' => $prof['signer_name'], 'L60' => $prof['signer_title'] ?: 'المدير',
        'C61' => $serial567(date('Y-m-d')),
    ];
    // 💳 الدفعات الدورية خلال السنة بورقة ر5 (القيمة B49..B52 · التاريخ C49..C52) — مجموعها B54 = K50 = الضريبة السنوية ⇒ الرصيد صفر
    foreach (mofR5Periodic($db, (int)$fy, $empFilter, (int)$S5['tax']) as $pq => $pp) { $r5c['B' . (48 + $pq)] = $pp['v']; if ($pp['d'] !== '') $r5c['C' . (48 + $pq)] = date('d/m/Y', strtotime($pp['d'])); }
    $r7c = [
        'B6' => $sch['name_ar'] ?? '', 'E6' => $fy, 'B7' => $prof['trade_name'], 'B8' => $finNum,
        'E8' => trim((string)($sch['nssf_employer_number'] ?? '')),
    ];
    foreach ($leavers as $j => $le2) {
        $R = 13 + $j;
        $left2 = leftDateOfFor($le2, 'finance') ?: ($fy . '-12-31'); // 🚪 ترك المالية (أو من الكل)
        $nm3 = preg_replace('/\s+/', ' ', trim(($le2['first_name_ar'] ?? '') . ' ' . ($le2['father_name_ar'] ?? '') . ' ' . ($le2['last_name_ar'] ?? '')));
        if ($nm3 === '') $nm3 = empFullNameFr($le2);
        $r7c += [
            'A' . $R => $nm3,
            'B' . $R => preg_replace('/\D/', '', (string)($le2['finance_ministry_number'] ?? '')),
            'C' . $R => cnssWithBirthYear($le2['nssf_number'] ?? '', $le2['birth_date'] ?? '', ''),
            'D' . $R => ($le2['hire_date'] ?? '') ? $serial567($le2['hire_date']) : '',
            'E' . $R => date('d/m/Y', strtotime($left2)),
        ];
    }

    // ٦) التوليد والبثّ (.xlsm — الماكرو محفوظ)
    $tpl567 = __DIR__ . '/../assets/templates/mof_r567.xlsm';
    $tmp567 = tempnam(sys_get_temp_dir(), 'r567');
    if (!is_file($tpl567) || !phpFillXlsxTemplateSheets($tpl567, ['R5' => $r5c, 'R6' => $r6c, 'R7' => $r7c], $tmp567)) {
        @unlink($tmp567);
        http_response_code(500);
        die('تعذّر توليد ملف الوزارة — القالب mof_r567.xlsm غير متوفر');
    }
    $fn567 = 'R567_' . $fy . ($cmp567 ? '_POUR_COMPARAISON_NE_PAS_ENVOYER' : '') . '.xlsm';
    while (ob_get_level()) ob_end_clean();
    header('Content-Type: application/vnd.ms-excel.sheet.macroEnabled.12');
    header('Content-Disposition: attachment; filename="' . rawurlencode($fn567) . '"; filename*=UTF-8\'\'' . rawurlencode($fn567));
    header('Content-Length: ' . filesize($tmp567));
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    readfile($tmp567);
    @unlink($tmp567);
    exit;
}

if (in_array($form, ['mof_r5', 'mof_r10', 'mof_r6'], true)) {
    ensureMofProfile20260823();
    $fmt2 = function ($v) { if ($v === '' || $v === null) return ''; return (float)$v == 0.0 ? '0' : number_format((float)$v, 2, '.', ','); };
    $fmt0 = function ($v) { if ($v === '' || $v === null) return ''; return (float)$v == 0.0 ? '0' : number_format((float)$v, 0, '.', ','); };
    $serial = function ($dateStr) { return (int)round((strtotime($dateStr) - strtotime('1899-12-30')) / 86400); };
    $empFilter = mofEmpFilterSql($db);
    $fy = (int)($_GET['fy'] ?? 0);
    if ($fy < 2000 || $fy > 2100) $fy = mofDefaultFy();   // 📅 السنة المختارة من فوق
    $isXlsx = (($_GET['format'] ?? '') === 'xlsx');
    // 📅🧾 (12/12/2026 «بيضل انا خياري») ر5/ر6 السنويان: &retro=1 = ضمّ فرق المفعول الرجعي لسنة استحقاقه؛ بلا الخيار الورقة كما هي. (ر10 له &retro=sc:… الخاصّ به)
    $mofRetroOn = $form !== 'mof_r10' && (($_GET['retro'] ?? '') === '1');
    if ($mofRetroOn) $GLOBALS['msa_mof_retro'] = 1;
    $mofRetroLbl = $mofRetroOn ? ' — مع فرق المفعول الرجعي' : '';

    if ($form === 'mof_r6') {
        // ===== ر6: كشف سنوي إفرادي لموظف واحد عن سنة ميلادية =====
        $empId = (int)($_GET['emp'] ?? 0);
        $st = $db->prepare("SELECT * FROM employees WHERE id=? AND is_deleted=0 AND " . schoolScopeWhere('school_id'));
        $st->execute([$empId]);
        $emp = $st->fetch();
        if (!$emp) { http_response_code(404); die('الموظف غير موجود أو خارج صلاحيتك'); }
        $ss = $db->prepare("SELECT * FROM schools WHERE id=?");
        $ss->execute([(int)$emp['school_id']]);
        $esch = $ss->fetch() ?: [];
        $prof = mofProfile($esch);
        // مجاميع الموظف للسنة الميلادية (نفس أعمدة المحرّك — مصدر واحد)
        $ag = $db->prepare("SELECT SUM(base_plus_echelon_lbp) base,
                SUM(extra_lbp+prime_fixe_lbp) extraw, SUM(aide_complementaire_lbp) aide,
                SUM(family_allowance_lbp) family, SUM(transport_lbp) transport,
                SUM(caisse_amount_lbp+eoc_grade_lbp) other,
                SUM(taxable_base_lbp) taxable, SUM(income_tax_lbp) tax,
                COUNT(DISTINCT month) mcnt, MIN(month) m1, MAX(month) m2
            FROM monthly_salaries WHERE employee_id=? AND year=?
              AND (base_plus_echelon_lbp > 0 OR net_salary_lbp > 0 OR total_due_lbp > 0)");
        $ag->execute([$empId, $fy]);
        $a = $ag->fetch() ?: [];
        if ($mofRetroOn && (int)($a['mcnt'] ?? 0)) {   // نفس المصدر (lawRetroYearAdd) كصفّه بر5/ملف الوزارة
            require_once __DIR__ . '/../includes/laws_hub.php'; require_once __DIR__ . '/../includes/law_retro.php';
            $old6 = $GLOBALS['msa_school_override'] ?? null; $GLOBALS['msa_school_override'] = [(int)$emp['school_id']];
            try { $rx6 = lawRetroYearAdd($db, (int)$fy, $empId)[$empId] ?? null; } finally { if ($old6 === null) unset($GLOBALS['msa_school_override']); else $GLOBALS['msa_school_override'] = $old6; }
            if ($rx6) { $a['base'] += $rx6['base']; $a['extraw'] += $rx6['extraw']; $a['family'] += $rx6['fam']; $a['transport'] += $rx6['trans']; $a['other'] += $rx6['other']; $a['taxable'] += $rx6['tb']; $a['tax'] += $rx6['tax']; }
        }
        $base = (int)($a['base'] ?? 0); $extraW = (int)($a['extraw'] ?? 0); $aide = (int)($a['aide'] ?? 0);
        $family = (int)($a['family'] ?? 0); $trans = (int)($a['transport'] ?? 0); $other = (int)($a['other'] ?? 0);
        $tbSum = (int)($a['taxable'] ?? 0); $tax = (int)($a['tax'] ?? 0); $mcnt = (int)($a['mcnt'] ?? 0);
        $isMar = strpos((string)($emp['social_status'] ?? ''), 'marie') === 0;
        // ٣٣٠ التنزيل العائلي: المصدر الوحيد + تجزئة بأشهر العمل، محدود بأساسه الخاضع
        $fda = familyDeductionAnnual($emp['social_status'] ?? '', $emp['spouse_works'] ?? 0,
            $emp['apply_family_deduction'] ?? 1, $fy . '-01-01', $emp['grant_spouse_addition'] ?? 0, $emp['grant_children_addition'] ?? 0, (int)$emp['id']);
        $fd = $mcnt ? (int)min($fda / 12 * min(12, $mcnt), (float)$tbSum) : 0;
        $tot1 = $base + $extraW + $aide + $family + $trans;  // إجمالي (١)
        $tot2 = $family + $trans;                            // غير خاضع (٢)
        $tot3 = $base + $extraW + $aide;                     // خاضع (٣)
        $net350 = max(0, $tbSum - $fd);
        $tax = mofAnnualLegalTax($db, (int)$net350, $mcnt, (int)$fy, $tax);   // ⚖️ (2026-12-07) السنوية القانونية = نفس صفّ ر6 الجماعي ور5
        // عدّاد «المدخل x من y»: موظفو المؤسسة بنفس السنة (اتحاد الفصول الأربعة)
        $allIds = [];
        for ($q = 1; $q <= 4; $q++) { $qa = mofQuarterAgg($db, $q, $fy, ''); $allIds = array_merge($allIds, $qa['ids']); }
        $allIds = array_values(array_unique($allIds));
        $cnt = count($allIds);
        $seq = '';
        if ($allIds) {
            $in = implode(',', array_map('intval', $allIds));
            $ord = $db->query("SELECT id FROM employees WHERE id IN ($in)
                ORDER BY REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(COALESCE(NULLIF(first_name_ar,''),first_name_fr),'أ','ا'),'إ','ا'),'آ','ا'),'ى','ي'),'ة','ه'), REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(COALESCE(NULLIF(last_name_ar,''),last_name_fr),'أ','ا'),'إ','ا'),'آ','ا'),'ى','ي'),'ة','ه'), id")->fetchAll(PDO::FETCH_COLUMN);
            $ix = array_search($empId, array_map('intval', $ord), true);
            if ($ix !== false) $seq = $ix + 1;
        }
        // الوضع العائلي: مربعات القالب نفسها (أعزب/متزوج/أرمل/مطلق) لا نصاً
        $marMap = ['celibataire' => 1, 'marie' => 2, 'veuf' => 3, 'divorce' => 4];
        $marBox = 1;
        foreach ($marMap as $k => $vv) { if (strpos((string)($emp['social_status'] ?? ''), $k) === 0) { $marBox = $vv; break; } }
        $mofNum = trim((string)($emp['finance_ministry_number'] ?? ''));
        $from = $mcnt ? sprintf('%04d-%02d-01', $fy, (int)$a['m1']) : '';
        $to   = $mcnt ? date('Y-m-t', strtotime(sprintf('%04d-%02d-01', $fy, (int)$a['m2']))) : '';
        $benef = (int)($emp['number_of_children'] ?? 0) + (($isMar && !(int)($emp['spouse_works'] ?? 0)) ? 1 : 0);
        $common = [
            'D5' => $esch['name_ar'] ?? '', 'C6' => $prof['trade_name'], 'D7' => preg_replace('/\D/', '', (string)($esch['finance_number'] ?? '')),
            'K5' => $fy, 'K6' => $cnt ?: '', 'K8' => $seq, 'L8' => $cnt ? ($cnt . '/') : '',
            'D9' => trim((string)($emp['first_name_ar'] ?: $emp['first_name_fr'])),
            'G9' => trim((string)($emp['father_name_ar'] ?? '')),
            'J9' => trim((string)($emp['last_name_ar'] ?: $emp['last_name_fr'])),
            'D10' => $mofNum, 'G10' => cnssOccupationAr($emp),
            'I10' => ' X شهري', 'J10' => 'يومي', 'K10' => 'بالساعة',
            'H11' => (string)(int)($emp['number_of_children'] ?? 0), 'K12' => (string)$benef,
            'D17' => mofArOnly($emp['gouvernorat'] ?? ''), 'G17' => mofArOnly($emp['district'] ?? ''), 'J17' => mofArOnly($emp['ville'] ?? ''),
            'D18' => mofR6Quarter($emp), 'G18' => mofArOnly($emp['rue'] ?? ''),
            'D19' => mofArOnly($emp['immeuble'] ?? ''), 'G19' => mofR6Floor($emp),
            'I19' => mofR6Phones($emp, $esch)[0], 'K19' => mofR6Phones($emp, $esch)[1], 'D21' => mofR6Email($emp),
        ];
        $money = [
            'F24' => $base, 'J24' => $base,
            'F26' => $extraW ?: '', 'J26' => $extraW ?: '',
            'F27' => $isMar ? $family : 0, 'H27' => $isMar ? $family : 0,
            'F28' => $isMar ? 0 : $family, 'H28' => $isMar ? 0 : $family,
            'F29' => $trans, 'H29' => $trans,
            'F41' => $aide ?: '', 'J41' => $aide ?: '',
            'F42' => $tot1, 'H42' => $tot2, 'J42' => $tot3,
            'F44' => $fd ?: '', 'F45' => $other ?: '',
            'I48' => $net350, 'I49' => $tax,
        ];
        $nm = empFullNameAr($emp);
        if ($isXlsx) {
            $cells = $common;
            $cells['C13'] = $from ? $serial($from) : '';
            $cells['E13'] = $to ? $serial($to) : '';
            foreach ($money as $k => $v) $cells[$k] = ($v === '' ? '' : (int)$v);
            $cells = array_filter($cells, function ($v) { return $v !== '' && $v !== null; });
            mofXlsxServe('mof_r6', $cells, 'R6_' . preg_replace('/[^\p{L}\p{N}_-]+/u', '_', $nm) . '_' . $fy . ($mofRetroOn ? '_AVEC_RETROACTIF' : ''), $marBox);
        }
        $vals = $common;
        $vals[['CB_single', 'CB_married', 'CB_widow', 'CB_divorced'][$marBox - 1]] = '×';
        $vals['C13'] = $from ? date('d/m/Y', strtotime($from)) : '';
        $vals['E13'] = $to ? date('d/m/Y', strtotime($to)) : '';
        foreach ($money as $k => $v) $vals[$k] = ($v === '' ? '' : $fmt2($v));
        mofOverlayServe('mof_r6', 'نموذج ر6 — كشف سنوي إفرادي ' . $fy . $mofRetroLbl, $vals, ['D5' => 24, 'G10' => 7]);
    }

    // ===== ر5 (سنوي) / ر10 (فصلي) — مستوى المؤسسة =====
    // مدرسة المالية = المدرسة المختارة نفسها برقمها المالي (لا قاعدة «صاحب العمل بالضمان»)
    $s0 = currentSchool() ?: institutionSchoolPick() ?: institutionGroupSchool(); // 🏫 مدرسة واحدة أو مجموعة (2026-09-25)
    $ss = $db->prepare("SELECT * FROM schools WHERE id=?");
    $ss->execute([(int)($s0['id'] ?? 0)]);
    $sch = (!empty($s0['_group_ids'])) ? $s0 : ($ss->fetch() ?: $s0);
    $prof = mofProfile($sch);
    $finNum = preg_replace('/\D/', '', (string)($sch['finance_number'] ?? ''));

    if ($form === 'mof_r5') {
        // 🟰 نفس مصدر ملف R567 حرفياً («شوف في فرق بين ر5 لحالها وR567؟» 2026-08-24 ⇒ توحيد):
        // السنة إفرادياً موظفاً موظفاً — كل سطر هنا = سطره بورقة R5 داخل R567 = مجموع
        // عموده بصفوف R6 بالمليم. (كان فصلياً «مجموع فصول ر10» — ر10 الفصلي تصريح
        // مرحلي يبقى فصلياً، والتصريح السنوي تصفية إفرادية توحّدت مصدراً)
        $yd5 = mofYearEmpData($db, $fy, $empFilter);
        $S5a = $yd5['sum'];
        $cnt = count($yd5['rows']);
        $common = [
            'D6' => $sch['name_ar'] ?? '', 'C7' => $finNum, 'C10' => $prof['trade_name'],
            'J6' => '31/12/' . $fy, 'J8' => '31/12/' . $fy,
            'C12' => $prof['gov'], 'H12' => $prof['gov'], 'C13' => $prof['caza'], 'H13' => $prof['caza'],
            'C14' => $prof['town'], 'H14' => $prof['town'], 'F14' => $prof['quarter'], 'J14' => $prof['quarter'],
            'C15' => $prof['street'], 'H15' => $prof['street'], 'F15' => $prof['cadastral'], 'J15' => $prof['cadastral'],
            'C16' => $prof['lot'], 'H16' => $prof['lot'], 'F16' => $prof['building'], 'J16' => $prof['building'],
            'C17' => $prof['floor'], 'H17' => $prof['floor'], 'F17' => $sch['phone'] ?? '', 'J17' => $sch['phone'] ?? '',
            'C18' => $prof['fax'], 'H18' => $prof['fax'],
            'D19' => $prof['pob'], 'I19' => $prof['pob'], 'F19' => $prof['region'], 'K19' => $prof['region'],
            'E20' => $prof['email'], 'K20' => $prof['email'],
            'C22' => $prof['contact_name'], 'H22' => $prof['preparer_name'],
            'C23' => $prof['contact_reg'], 'H23' => $prof['preparer_reg'],
            'C24' => $prof['contact_phone'], 'E24' => $prof['contact_fax'],
            'H24' => $prof['preparer_phone'], 'J24' => $prof['preparer_fax'],
            'F27' => $cnt ?: '',
            'C53' => $prof['signer_name'], 'C54' => date('j'), 'D54' => date('n'), 'E54' => date('Y'),
            'I54' => $prof['signer_title'],
        ];
        $money = [
            'I29' => $S5a['paid'] - $S5a['fam'] - $S5a['trans'],
            'I30' => ($S5a['fam'] + $S5a['trans']) ?: '',
            'I31' => $S5a['paid'],
            'I32' => $S5a['trans'] ?: '', 'I34' => ($S5a['other'] + $S5a['fam']) ?: '', 'I35' => $S5a['tb'],
            'I36' => $S5a['fd'] ?: '', 'I37' => $S5a['net'], 'I38' => $S5a['tax'],
            'J43' => $S5a['net'], 'J44' => $S5a['tax'], 'J45' => $S5a['tax'], 'J46' => 0,
            'J49' => 0, 'C49' => $S5a['tax'],
        ];
        // 💳 الدفعات الدورية خلال السنة (القيمة C44..C47 · التاريخ E44..E47) — مجموعها 400 = 261 = الضريبة السنوية ⇒ الرصيد 262/290 = صفر
        $per5 = mofR5Periodic($db, (int)$fy, $empFilter, (int)$S5a['tax']); $perDates5 = [];
        foreach ($per5 as $pq => $pp) { $money['C' . (43 + $pq)] = $pp['v']; if ($pp['d'] !== '') $perDates5['E' . (43 + $pq)] = $pp['d']; }
        if ($isXlsx) {
            $cells = array_filter($common, function ($v) { return $v !== '' && $v !== null; });
            $cells['H6'] = $serial($fy . '-01-01'); $cells['H8'] = $serial($fy . '-01-01');
            foreach ($money as $k => $v) { if ($v !== '') $cells[$k] = (int)$v; }
            foreach ($perDates5 as $k => $v) $cells[$k] = date('d/m/Y', strtotime($v));
            mofXlsxServe('mof_r5', $cells, 'R5_' . preg_replace('/[^\p{L}\p{N}_-]+/u', '_', (string)($sch['name_ar'] ?? 'school')) . '_' . $fy . ($mofRetroOn ? '_AVEC_RETROACTIF' : ''));
        }
        $vals = $common;
        $vals['H6'] = '01/01/' . $fy; $vals['H8'] = '01/01/' . $fy;
        foreach ($money as $k => $v) $vals[$k] = ($v === '' ? '' : $fmt2($v));
        foreach ($perDates5 as $k => $v) $vals[$k] = date('d/m/Y', strtotime($v));
        mofOverlayServe('mof_r5', 'نموذج ر5 — تصريح سنوي عن ضريبة الرواتب ' . $fy . $mofRetroLbl, $vals,
            ['D6' => 19, 'C22' => 12, 'H22' => 12, 'C53' => 12, 'E20' => 13, 'K20' => 10, 'C24' => 9, 'E24' => 9, 'H24' => 9, 'J24' => 8]);
    }

    if ($form === 'mof_r10') {
        $rqNow = intdiv((int)date('n') - 1, 3) + 1;
        $rq = (int)($_GET['rq'] ?? 0);
        $rqy = (int)($_GET['rqy'] ?? 0);
        if ($rq < 1 || $rq > 4) {
            $rq = $rqNow - 1; $rqyDef = (int)date('Y');
            if ($rq < 1) { $rq = 4; $rqyDef--; }
        } else { $rqyDef = (int)date('Y'); }
        if ($rqy < 2000 || $rqy > 2100) $rqy = $rqyDef;
        $rqMonthsMap = [1 => [1, 2, 3], 2 => [4, 5, 6], 3 => [7, 8, 9], 4 => [10, 11, 12]];
        $rqEndDay = [1 => 31, 2 => 30, 3 => 30, 4 => 31];
        $rqM = $rqMonthsMap[$rq];
        // 🟰 «انتبه ر5 كمان بدها تكون مجموع ر10 على أربع فصول» (2026-08-24): الفصل إفرادياً
        // بالطريقة التراكمية — مجموع الفصول الأربعة = ر5 السنوي = مجموع صفوف ر6 بالمليم
        // 🔍 (2026-12-07 «بدك تطلع ر10 الفصل 4 متل ما هي بالرواتب وبعدين ر10 فصل 4 التسوية حتى نعرف الفرق»): raw=1 = متل ما هي بالرواتب (للمقارنة فقط)
        $r10Raw = (($_GET['raw'] ?? '') === '1');
        $qd = mofQuarterEmpData($db, $rq, $rqy, $empFilter);
        if ($r10Raw) $qd = mofQuarterEmpDataRaw($db, $rq, $rqy, $empFilter);
        $Sq = $qd['sum'];
        // ⏪🧾 (12/12/2026 «اتفقنا نعمل شهري وبعدين منختار الأشهر») ر10 التكميلية: نفس الورقة والأرقام = ضريبة فرق الشهر/الأشهر المختارة (&retro=sc:<id>&rm=2026-10[,2026-11])
        //    من نفس سطور صفحة المفعول الرجعي، والفترة على الورقة = من أوّل أوّل شهر مختار لآخر آخر شهر. ر10 الأصلية للفصل (بلا &retro) لا تتغيّر.
        //    قانون غير موجود / لا شهر صالح ⇒ ورقة بأصفار، لا أرقام الفصل الأصلية.
        $retroR10 = (string)($_GET['retro'] ?? ''); $retroR10Lbl = '';
        if ($retroR10 !== '') {
            require_once __DIR__ . '/../includes/laws_hub.php'; require_once __DIR__ . '/../includes/law_retro.php';
            $rLaws = lawRetroLaws($db); $rOk = isset($rLaws[$retroR10]) && lawRetroIsSalary($rLaws[$retroR10]);
            $rMs = array_values(array_filter(array_map('trim', explode(',', (string)($_GET['rm'] ?? ''))), fn($x) => $rOk && in_array($x, $rLaws[$retroR10]['months'], true)));
            sort($rMs);
            $Sq = lawRetroR10($rMs ? lawRetroRows($db, activeSchoolIds() ?: allActiveSchoolIdsCached(), $retroR10) : [], $rMs);
            if ($rMs) {
                $rqy = (int)substr($rMs[0], 0, 4); $rmA = (int)substr($rMs[0], 5, 2); $rmZ = (int)substr(end($rMs), 5, 2); $rq = intdiv($rmA - 1, 3) + 1;
                $rqM = [$rmA, $rmA, $rmZ]; $rqEndDay[$rq] = (int)date('t', strtotime(end($rMs) . '-01'));
                $retroR10Lbl = ' — تكميلي (فرق ' . implode(' + ', array_map(fn($x) => substr($x, 5, 2) . '/' . substr($x, 0, 4), $rMs)) . ')';
            }
        }
        $cnt = (int)$Sq['cnt'];
        $cnt = (int)$Sq['cnt'];
        $common = [
            'D5' => $sch['name_ar'] ?? '', 'C6' => $finNum, 'D9' => $prof['trade_name'],
            'E10' => $prof['rep_name'], 'H10' => $prof['rep_title'], 'N10' => $prof['rep_phone'] ?? '',
            'H5' => 1, 'I5' => 1, 'J5' => $rqy, 'L5' => 31, 'M5' => 12, 'N5' => $rqy,
            'H7' => 1, 'I7' => $rqM[0], 'J7' => $rqy, 'L7' => $rqEndDay[$rq], 'M7' => $rqM[2], 'N7' => $rqy,
            'D13' => $prof['gov'], 'F13' => $prof['caza'], 'J13' => $prof['town'], 'N13' => $prof['quarter'],
            'D14' => $prof['street'], 'F14' => $prof['cadastral'], 'J14' => $prof['lot'], 'N14' => $prof['building'],
            'D15' => $prof['floor'], 'F15' => $sch['phone'] ?? '', 'I15' => '', 'N15' => $prof['fax'],
            'D16' => $prof['pob'], 'F16' => $prof['region'], 'K16' => $prof['email'],
            'E18' => $prof['contact_name'], 'J18' => $prof['preparer_name'],
            'E19' => $prof['contact_reg'], 'M19' => $prof['preparer_reg'],
            'C20' => $prof['contact_phone'], 'F20' => $prof['contact_fax'],
            'I20' => $prof['preparer_phone'], 'M20' => $prof['preparer_fax'],
            'G23' => 0, 'G24' => $cnt ?: '', 'O23' => 0,
            'C52' => $prof['signer_name'], 'I52' => $prof['signer_title'],
            'C55' => date('j'), 'D55' => date('n'), 'E55' => date('Y'),
        ];
        $money = [
            'J27' => $Sq['paid'] - $Sq['fam'] - $Sq['trans'],
            'J28' => ($Sq['fam'] + $Sq['trans']) ?: '',
            'J29' => $Sq['paid'],
            'J30' => $Sq['trans'] ?: '', 'J32' => ($Sq['other'] + $Sq['fam']) ?: '', 'J33' => $Sq['tb'],
            'J34' => $Sq['fd'] ?: '', 'J35' => $Sq['net'], 'J36' => $Sq['tax'],
            'K43' => $Sq['net'], 'K44' => $Sq['tax'], 'K47' => $Sq['tax'],
        ];
        if ($isXlsx) {
            $cells = array_filter($common, function ($v) { return $v !== '' && $v !== null; });
            foreach ($money as $k => $v) { if ($v !== '') $cells[$k] = (int)$v; }
            mofXlsxServe('mof_r10', $cells, 'R10_' . preg_replace('/[^\p{L}\p{N}_-]+/u', '_', (string)($sch['name_ar'] ?? 'school')) . '_T' . $rq . '_' . $rqy . ($r10Raw ? '_AVANT_REGULARISATION' : '') . ($retroR10 !== '' ? '_COMPLEMENTAIRE' : ''));
        }
        $vals = $common;
        foreach ($money as $k => $v) $vals[$k] = ($v === '' ? '' : $fmt0($v));
        mofOverlayServe('mof_r10', 'نموذج ر10 — بيان دوري بتأدية الضريبة — الفصل ' . $rq . ' / ' . $rqy . ($r10Raw ? ' — متل ما هي بالرواتب (للمقارنة فقط، ليست للتقديم)' : '') . $retroR10Lbl, $vals,
            ['D5' => 14, 'E10' => 12, 'E18' => 10, 'J18' => 10, 'C52' => 10, 'K16' => 13, 'N15' => 8]);
    }
}

if ($form === 'cnss_work_attestation') {
    // افادة عمل للضمان (مديرية ضمان المرض والأمومة) — تعبئة قالب المستخدم الرسمي تلقائياً.
    // ?form=cnss_work_attestation&emp=ID&d=&mo=&yr=&format=pdf|xlsx
    $empId = (int)($_GET['emp'] ?? 0);
    $d  = (int)($_GET['d']  ?? date('j'));
    $mo = (int)($_GET['mo'] ?? date('n'));
    $yr = (int)($_GET['yr'] ?? date('Y'));

    // جلب الموظف ضمن نطاق المدرسة المسموح بها (أمان: لا يُفتح موظف خارج صلاحية المستخدم)
    $st = $db->prepare("SELECT * FROM employees WHERE id=? AND is_deleted=0 AND " . schoolScopeWhere('school_id'));
    $st->execute([$empId]);
    $emp = $st->fetch();
    if (!$emp) { http_response_code(404); die('الموظف غير موجود أو خارج صلاحيتك'); }

    // مدرسة الموظف هي صاحب العمل (نأخذ رقم المؤسسة منها لا من المدرسة المختارة)
    $ss = $db->prepare("SELECT * FROM schools WHERE id=?");
    $ss->execute([(int)$emp['school_id']]);
    $esch = cnssEmployerSchool($ss->fetch() ?: []);

    // رقم المؤسسة في الضمان «25 - 82 - 043» → 3 خانات R4/P4/N4 (يمين → يسار)
    $parts = preg_split('/[\s\-]+/', trim((string)($esch['nssf_employer_number'] ?? '')), -1, PREG_SPLIT_NO_EMPTY);
    $p1 = $parts[0] ?? ''; $p2 = $parts[1] ?? ''; $p3 = $parts[2] ?? '';

    // الاسم الثلاثي بالعربي (الاسم + اسم الأب + الشهرة)، fallback للفرنسي
    $name = trim(($emp['first_name_ar'] ?? '') . ' ' . ($emp['father_name_ar'] ?? '') . ' ' . ($emp['last_name_ar'] ?? ''));
    $name = preg_replace('/\s+/', ' ', $name);
    if ($name === '') $name = empFullNameFr($emp);

    $cells = [
        'B4' => $esch['name_ar'] ?? '',
        'R4' => $p1, 'P4' => $p2, 'N4' => $p3,
        'D6' => $name,
        'O6' => $emp['nssf_number'] ?? '',
        'R6' => $emp['birth_date'] ? substr($emp['birth_date'], 0, 4) : '',
        'N31' => $d, 'O31' => $mo, 'P31' => $yr,
    ];
    // الأشهر السبعة: تنتهي بآخر شهر كامل قبل التاريخ (mo-1) وترجع لورا؛ الصفّ 1 = الأقدم.
    $end = $mo - 1;
    for ($i = 0; $i < 7; $i++) {
        $idx  = $end - (6 - $i);
        $norm = (($idx - 1) % 12 + 12) % 12 + 1;
        $cells['B' . (10 + $i)] = monthName($norm, 'ar');
        $cells['E' . (10 + $i)] = 'دوام كامل';
    }
    // 🏛️ (2026-10-18 «إفادة عمل الضمان في نموذج رسمي — حاطط غير شي») detail=1 = النسخة المفصّلة (مرض): قسم
    //    «وان هذا الاجير قد تقاضى خلال الثلاثة اشهر الاخيرة مبلغا قدره … مفصلا كما يلي: شهر … الاجر المدفوع … ل.ل»
    //    يُعبَّأ من آخر ثلاثة أشهر محسوبة قبل تاريخ الإفادة بالأجر الخاضع للضمان (cnssSubjectWageLbp — كالنسخة HTML القديمة).
    //    الخلايا: N18 المجموع، F19..F21 الشهر، M19..M21 الأجر (الصفّ الرابع يبقى فارغاً كالنموذج).
    $detail = !empty($_GET['detail']); $last3 = [];
    if ($detail) {
        $q3 = $db->prepare("SELECT * FROM monthly_salaries WHERE employee_id = ? AND is_calculated = 1 AND (year * 100 + month) < ? ORDER BY year DESC, month DESC LIMIT 3");
        $q3->execute([$empId, $yr * 100 + $mo]);
        $last3 = array_reverse($q3->fetchAll());   // الأقدم → الأحدث
        $sum3 = 0;
        foreach ($last3 as $i => $p) {
            $w = (int)cnssSubjectWageLbp($p, $emp); $sum3 += $w;
            $cells['F' . (19 + $i)] = monthName((int)$p['month'], 'ar') . ' ' . $p['year'];
            $cells['M' . (19 + $i)] = formatLBP($w, false);
        }
        if ($last3) $cells['N18'] = formatLBP($sum3, false);
    }

    // ✅ الأساس: نعبّئ قالب الإكسل الرسمي نفسه ونبثّه (PDF افتراضياً | Excel عند الطلب). هذه أدقّ محاذاة
    //    على الإطلاق لأنّها القالب الأصلي بالضبط، والـPDF ينزّل محفوظاً على الكمبيوتر جاهزاً للطباعة.
    //    يعمل حيث تتوفّر أدوات القالب (كمبيوتر المستخدم: Python+openpyxl + LibreOffice)؛ وإن تعذّرت (أونلاين
    //    بلا هذه الأدوات) يرجع false فنسقط تلقائياً للعرض المصوّر أدناه الذي يعمل في كل مكان.
    $tplName = 'Ifadat_Damane_' . ($detail ? 'Marad_' : '') . $empId . '_' . $d . '-' . $mo . '-' . $yr;
    // mode=image يفرض النسخة المصوّرة (للفحص/المقارنة)؛ غير ذلك نجرّب قالب الإكسل أولاً.
    if (($_GET['mode'] ?? '') !== 'image'
        && officialTemplateExport(__DIR__ . '/../assets/templates/cnss_work_attestation.xlsx', $cells, $format, $tplName)) {
        exit; // بُثَّ الملف (pdf أو xlsx) وخرج
    }
    // ✅ العرض الرسمي الموحّد (أونلاين = محلي تماماً): صورة النموذج الرسمي خلفية + الحقول مركّبة فوقها بمكانها،
    // تُطبَع من المتصفّح → PDF. لا يعتمد على أي أداة خارجية، فيطلع نفس الشكل بالضبط في كل مكان.
    $bg = BASE_URL . 'assets/templates/cnss_work_attestation.png';
    $E  = function ($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); };
    $fld = function ($align, $left, $top, $width, $text, $fs = 12) use ($E) {
        return '<div class="f ' . $align . '" style="left:' . $left . '%;top:' . $top . '%;width:' . $width . '%;font-size:' . $fs . 'pt">' . $E($text) . '</div>';
    };
    $rowY = [43.9, 46.2, 48.6, 50.9, 53.2, 55.5, 57.8];
    // اسم المؤسسة: سطر واحد بلا التفاف، محاذاة يمين تنتهي عند x62% ويمتدّ يساراً، والخطّ يصغر تلقائياً
    // للأسماء الطويلة (shrink-to-fit) تماماً كالنسخة الرسمية.
    $schName = (string)($esch['name_ar'] ?? '');
    $nlen = function_exists('mb_strlen') ? mb_strlen($schName, 'UTF-8') : strlen($schName);
    $sfs  = $nlen <= 26 ? 12.5 : ($nlen <= 40 ? 11 : ($nlen <= 54 ? 9.5 : 8.5));
    $stop = 22.9;
    $F  = '<div style="position:absolute;right:22%;top:' . $stop . '%;white-space:nowrap;text-align:right;font-weight:bold;color:#000;font-size:' . $sfs . 'pt;line-height:1">' . $E($schName) . '</div>';
    $F .= $fld('c', 5, 24.4, 10, $p1) . $fld('c', 17, 24.4, 10, $p2) . $fld('c', 32, 24.4, 10, $p3); // رقم المؤسسة
    $F .= $fld('r', 34, 33.9, 26, $name);                              // اسم الأجير
    // «رقم ضمان الموظف مرتب بنص المربعات» (p1 بطلبه 2026-08-20): الإحداثيات مقيسة من صورة
    // القالب نفسها (المربع الصغير 6.3–12.8% والعريض 12.8–32.9%، الوسط العمودي 33.2%)
    $F .= $fld('c', 6.3, 32.4, 6.5, $cells['R6']) . $fld('c', 12.8, 32.4, 20, $emp['nssf_number'] ?? ''); // سنة الولادة + رقم الضمان
    for ($i = 0; $i < 7; $i++) {                                        // جدول الأشهر
        $F .= $fld('c', 77, $rowY[$i], 13, $cells['B' . (10 + $i)]);
        $F .= $fld('c', 62, $rowY[$i], 15, $cells['E' . (10 + $i)]);
    }
    $F .= $fld('c', 27, 92.8, 6, $d) . $fld('c', 19, 92.8, 6, $mo) . $fld('c', 9, 92.8, 9, $yr); // التاريخ
    if ($detail && $last3) {   // 🏛️ قسم الأجور الثلاثة الأخيرة (إحداثيات مقيسة على صورة القالب: سطر «قدره» 63.6٪ ثم أسطر 66.0/68.3/70.6٪)
        $F .= $fld('r', 12, 62.8, 38.5, $cells['N18'] ?? '');
        $wY = [65.2, 67.5, 69.8];
        for ($i = 0; $i < count($last3) && $i < 3; $i++) {
            $F .= $fld('c', 60, $wY[$i], 16, $cells['F' . (19 + $i)] ?? '') . $fld('r', 13.5, $wY[$i], 35, $cells['M' . (19 + $i)] ?? '');
        }
    }
    // كشف Chrome/Edge (منصّب على كمبيوتر المستخدم؛ غالباً غير متوفّر على الاستضافة أونلاين) — لتوليد PDF بكبسة.
    $chromeBin = null;
    foreach ([
        'C:/Program Files/Google/Chrome/Application/chrome.exe',
        'C:/Program Files (x86)/Google/Chrome/Application/chrome.exe',
        'C:/Program Files/Microsoft/Edge/Application/msedge.exe',
        'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe',
    ] as $c) { if (@is_file($c)) { $chromeBin = $c; break; } }
    $saveUrl = '?form=cnss_work_attestation&emp=' . $empId . '&d=' . $d . '&mo=' . $mo . '&yr=' . $yr . '&save=pdf';

    // بنّاء صفحة الإفادة الكاملة (HTML). $imgSrc: رابط الصورة (http للعرض | data:base64 عند التحويل لـPDF).
    // 🔴 الطباعة على طابعة حقيقية ضمن هامش 8mm (لا «حافة لحافة»، لأنّ الطابعات ترفض الطباعة بلا هامش فترجع
    //     الورقة فارغة). نُبقي أبعاد النموذج الداخلية 210×297mm (فتبقى الحقول بمكانها) ونُصغّره بـscale ليدخل A4.
    //     والصورة عنصر <img> (لا خلفية CSS) لتُطبَع دائماً حتى لو كان «Background graphics» مقفلاً.
    $buildHtml = function ($imgSrc, $bar) use ($F, $saveUrl, $E) {
        $barHtml = '';
        if ($bar === 'download') {
            $barHtml = '<div class="bar">'
                . '<a href="' . $E($saveUrl) . '" style="display:inline-block;padding:11px 26px;font-size:16px;font-weight:bold;background:#16a34a;color:#fff;border-radius:6px;text-decoration:none;margin-left:10px">💾 احفظ PDF على الكمبيوتر</a>'
                . '<button onclick="window.print()" style="padding:11px 26px;font-size:16px;font-weight:bold;background:#dc2626;color:#fff;border:0;border-radius:6px;cursor:pointer;border-bottom:3px solid rgba(0,0,0,.32);background-image:linear-gradient(180deg,rgba(255,255,255,.24),rgba(0,0,0,.10));box-shadow:inset 0 1px 0 rgba(255,255,255,.4),0 3px 6px rgba(15,23,42,.28)">🖨️ اطبع</button>'
                . '<div style="color:#475569;font-size:13px;margin-top:6px">«احفظ PDF» بينزّل نسخة عالكمبيوتر مباشرةً — و«اطبع» بيفتح الطابعة</div></div>';
        } elseif ($bar === 'print') {
            $barHtml = '<div class="bar">'
                . '<button onclick="window.print()" style="padding:11px 26px;font-size:16px;font-weight:bold;background:#dc2626;color:#fff;border:0;border-radius:6px;cursor:pointer;border-bottom:3px solid rgba(0,0,0,.32);background-image:linear-gradient(180deg,rgba(255,255,255,.24),rgba(0,0,0,.10));box-shadow:inset 0 1px 0 rgba(255,255,255,.4),0 3px 6px rgba(15,23,42,.28)">🖨️ اطبع / احفظ PDF</button>'
                . '<div style="color:#475569;font-size:13px;margin-top:6px">اكبس الزرّ ثمّ اختر طابعتك أو «حفظ كـ PDF»</div></div>';
        }
        return '<!DOCTYPE html><html dir="rtl" lang="ar"><head><meta charset="utf-8"><meta http-equiv="Cache-Control" content="no-store"><title>إفادة عمل للضمان</title>'
           . '<style>@page{size:A4;margin:8mm}*{margin:0;padding:0;box-sizing:border-box;-webkit-print-color-adjust:exact!important;print-color-adjust:exact!important}'
           . 'body{font-family:"Segoe UI",Tahoma,Arial,sans-serif;background:#e9edf2}'
           . '.sheet{width:210mm;margin:0 auto;direction:ltr}' /* direction:ltr حتى لا تفيض الصفحة يساراً بالـRTL وتنقصّ حافتها بالطباعة */
           . '.page{position:relative;width:210mm;height:297mm;background:#fff;overflow:hidden;transform-origin:top left}'
           . '.pbg{position:absolute;inset:0;width:100%;height:100%;display:block;z-index:0}'
           . '.f{position:absolute;z-index:1;font-size:12pt;color:#000;font-weight:bold;line-height:1}.c{text-align:center}.r{text-align:right}'
           . '.bar{text-align:center;margin:10px 0}'
           . '@media print{.bar{display:none}body{background:#fff;margin:0}.sheet{width:194mm;height:276mm;overflow:hidden;margin:0}.page{transform:scale(0.923)}}'
           . '</style></head><body>'
           . $barHtml
           . '<div class="sheet"><div class="page"><img class="pbg" src="' . $imgSrc . '" alt=""> ' . $F . '</div></div>'
           . '</body></html>';
    };

    // 💾 تنزيل PDF بكبسة (محلياً): نحوّل نفس الإفادة إلى ملف PDF عبر Chrome/Edge ونبثّه للتنزيل مباشرةً.
    if (($_GET['save'] ?? '') === 'pdf' && $chromeBin && function_exists('shell_exec')) {
        $imgData = @file_get_contents(__DIR__ . '/../assets/templates/cnss_work_attestation.png');
        if ($imgData !== false) {
            $html = $buildHtml('data:image/png;base64,' . base64_encode($imgData), 'none'); // صورة مضمّنة، بلا أزرار
            $tmp  = sys_get_temp_dir();
            $uid  = 'att_' . $empId . '_' . bin2hex(random_bytes(4));
            $htmlFile = $tmp . DIRECTORY_SEPARATOR . $uid . '.html';
            $pdfFile  = $tmp . DIRECTORY_SEPARATOR . $uid . '.pdf';
            $profile  = $tmp . DIRECTORY_SEPARATOR . 'cnss_pdf_chrome_profile'; // بروفايل ثابت (لا يتراكم)
            file_put_contents($htmlFile, $html);
            @shell_exec(escapeshellarg($chromeBin) . ' --headless=new --disable-gpu --no-pdf-header-footer'
                . ' --user-data-dir=' . escapeshellarg(str_replace('\\', '/', $profile))
                . ' --print-to-pdf=' . escapeshellarg(str_replace('\\', '/', $pdfFile))
                . ' ' . escapeshellarg('file:///' . str_replace('\\', '/', $htmlFile)) . ' 2>&1');
            @unlink($htmlFile);
            if (is_file($pdfFile) && filesize($pdfFile) > 800) {
                $data = file_get_contents($pdfFile); @unlink($pdfFile);
                while (ob_get_level()) ob_end_clean();
                $fname = 'Ifadat_Damane_' . $empId . '_' . $d . '-' . $mo . '-' . $yr . '.pdf';
                header('Content-Type: application/pdf');
                header('Content-Disposition: attachment; filename="' . $fname . '"');
                header('Content-Length: ' . strlen($data));
                echo $data; exit;
            }
            @unlink($pdfFile);
        }
        // فشل التوليد (لا Chrome/تعذّر) → نكمّل للعرض العادي مع زرّ الطباعة.
    }

    // العرض في المتصفّح: أزرار «احفظ PDF» (متوفّر عند وجود Chrome) + «اطبع»، وإلّا زرّ طباعة فقط (أونلاين).
    header('Content-Type: text/html; charset=UTF-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0'); // منع الكاش نهائياً — دائماً نسخة طازجة
    header('Pragma: no-cache');
    echo $buildHtml($bg, $chromeBin ? 'download' : 'print');
    exit;
}

/* ============================================================================
 * نماذج الضمان الرسمية الثلاثة (قوالب المستخدم الأصلية من الدسك توب — 2026-08-18):
 *   cnss_hire_new — تصريح باستخدام أجير غير مضمون سابقاً (CNSS-2AA)
 *   cnss_hire_reg — إعلام عن استخدام أجير مضمون سابقاً (عنده رقم ضمان)
 *   cnss_leave    — إعلام عن ترك أجير عمله في المؤسسة
 * تُعبَّأ خانةً خانة في قالب الإكسل الرسمي نفسه → PDF/Excel طبق الأصل (محلياً)،
 * وإن تعذّر تحويل PDF (أونلاين بلا LibreOffiche) نقع على النسخة المبنية بالبرنامج.
 * ========================================================================== */
if (in_array($form, ['cnss_hire_new', 'cnss_hire_reg', 'cnss_leave'], true)) {
    $empId = (int)($_GET['emp'] ?? 0);
    $d  = (int)($_GET['d']  ?? date('j'));
    $mo = (int)($_GET['mo'] ?? date('n'));
    $yr = (int)($_GET['yr'] ?? date('Y'));
    // جلب الموظف ضمن نطاق المدرسة المسموح بها (أمان)
    $st = $db->prepare("SELECT * FROM employees WHERE id=? AND is_deleted=0 AND " . schoolScopeWhere('school_id'));
    $st->execute([$empId]);
    $emp = $st->fetch();
    if (!$emp) { http_response_code(404); die('الموظف غير موجود أو خارج صلاحيتك'); }
    // الجنس: من الرابط أو من ملفه — مجهول = '' فلا يُعلَّم X على أي جنس (خانتا 1/2 تبقيان)
    $sexQ = (string)($_GET['sex'] ?? ($emp['gender'] ?? ''));
    $sex = genderSexOf($sexQ); // الآنسة (d) ⇒ أنثى بنماذج الدولة

    // مدرسة الموظف هي صاحب العمل (اسمها ورقمها في الضمان وهاتفها وعنوانها)
    // — والاسم باسم صاحب الرقم لدى الصندوق (cnssEmployerSchool)
    $ss = $db->prepare("SELECT * FROM schools WHERE id=?");
    $ss->execute([(int)$emp['school_id']]);
    $esch = cnssEmployerSchool($ss->fetch() ?: []);

    // رقم المؤسسة في الضمان «25 - 82 - 043» → 3 خانات يمين→يسار كما في النموذج الورقي
    $parts = preg_split('/[\s\-]+/', trim((string)($esch['nssf_employer_number'] ?? '')), -1, PREG_SPLIT_NO_EMPTY);
    $p1 = $parts[0] ?? ''; $p2 = $parts[1] ?? ''; $p3 = $parts[2] ?? '';
    // الهاتف «07 975440» → مقدّمة + رقم بخانتين منفصلتين كما في القالب
    $phSplit = function ($phone) {
        $ph = preg_replace('/[^0-9]/', '', (string)$phone);
        if (strlen($ph) >= 7 && $ph[0] === '0') return [substr($ph, 0, 2), substr($ph, 2)];
        if (strlen($ph) === 8) return [substr($ph, 0, 2), substr($ph, 2)];   // 📱 (2026-10-27 p1 «81716200 بلا مقدّمة») خلوي 8 أرقام بلا صفر ⇒ 81 / 716200
        return ['', $ph];
    };
    [$sPhPre, $sPhNum] = $phSplit($esch['phone'] ?? '');

    // الاسم والأهل والولادة والسجل
    // 🔤 (2026-10-27 «اللي كاتب الأسماء أو العناوين بالأجنبي لازم يتحوّلوا للعربي») النموذج عربي: أي قيمة لاتينية بالملف تُعرَّب تلقائياً للطباعة
    //    (القاموس + قواعد النطق — translit_fr_ar.php)، والعربي يمرّ كما هو. اسم الأب: العربي وإلا الفرنسي معرَّباً.
    require_once __DIR__ . '/../includes/translit_fr_ar.php';
    foreach (['first_name_ar', 'last_name_ar', 'father_name_ar', 'mother_first_name', 'mother_last_name', 'birth_place', 'civil_registry_place', 'gouvernorat', 'district', 'ville', 'quartier', 'rue', 'immeuble', 'nationality'] as $arF) {
        if (isset($emp[$arF]) && hasLatin((string)$emp[$arF])) $emp[$arF] = frToAr((string)$emp[$arF]);
    }
    if (trim((string)($emp['first_name_ar'] ?? '')) === '' && trim((string)($emp['first_name_fr'] ?? '')) !== '') $emp['first_name_ar'] = frToAr((string)$emp['first_name_fr']);
    if (trim((string)($emp['last_name_ar'] ?? '')) === '' && trim((string)($emp['last_name_fr'] ?? '')) !== '') $emp['last_name_ar'] = frToAr((string)$emp['last_name_fr']);
    if (trim((string)($emp['father_name_ar'] ?? '')) === '' && trim((string)($emp['father_name_fr'] ?? '')) !== '') $emp['father_name_ar'] = frToAr((string)$emp['father_name_fr']);
    $name = preg_replace('/\s+/', ' ', trim(($emp['first_name_ar'] ?? '') . ' ' . ($emp['father_name_ar'] ?? '') . ' ' . ($emp['last_name_ar'] ?? '')));
    if ($name === '') $name = empFullNameFr($emp);
    $first  = trim((string)($emp['first_name_ar'] ?? '')) ?: trim((string)($emp['first_name_fr'] ?? ''));
    $last   = trim((string)($emp['last_name_ar'] ?? ''))  ?: trim((string)($emp['last_name_fr'] ?? ''));
    $father = trim((string)($emp['father_name_ar'] ?? ''));
    $mother = trim(((string)($emp['mother_first_name'] ?? '')) . ' ' . ((string)($emp['mother_last_name'] ?? '')));
    $bTs = $emp['birth_date'] ? strtotime($emp['birth_date']) : 0;
    $bD = $bTs ? (int)date('j', $bTs) : ''; $bM = $bTs ? (int)date('n', $bTs) : '';
    $bY = $bTs ? date('Y', $bTs) : ''; $bYY = $bY !== '' ? substr($bY, 2) : '';
    $hTs = $emp['hire_date'] ? strtotime($emp['hire_date']) : 0;
    $hD = $hTs ? (int)date('j', $hTs) : ''; $hM = $hTs ? (int)date('n', $hTs) : ''; $hY = $hTs ? date('Y', $hTs) : '';
    $natRaw = trim((string)($emp['nationality'] ?? ''));
    $nat = $natRaw === '' ? 'لبنانية' : natDocAr($emp); // 🌍 (2026-11-16)
    $married = strpos((string)($emp['social_status'] ?? ''), 'marie') === 0;
    $registry = trim((string)($emp['civil_registry_number'] ?? ''));
    $regPlace = trim((string)($emp['civil_registry_place'] ?? ''));
    // «عمل الأجير»: الأستاذ = «أستاذ» فقط، والموظف الإداري حسب وظيفته (بطلبه 2026-08-19)
    $fnAr = cnssOccupationAr($emp);
    // 🏠 (2026-11-06 «الشارع ما عم ينطبع») المدينة/الحي/الشارع تُطبَع كما كُتبت بالملف — كلّ خانة بمكانها بالنموذج الرسمي
    //    حتى لو تشابهت (قرية صغيرة: الشارع = الحي = المدينة). قاعدة «بلا تكرار» (10-27) كانت تفرّغ الحي والشارع عند 330 موظفاً ⇒ أُلغيت.
    $nrmA = function ($s) { return preg_replace('/\s+/u', ' ', trim((string)$s)); };
    $aVille = $nrmA($emp['ville'] ?? ''); $aQuart = $nrmA($emp['quartier'] ?? ''); $aRue = $nrmA($emp['rue'] ?? '');
    // ساعات العمل في الشهر (قابلة للتعديل من الشاشة؛ الافتراضي = ساعات الأسبوع × 4 — 2026-10-27، وساعات الملف لا تُمسّ)
    $hrs = trim((string)($_GET['hrs'] ?? ''));
    if ($hrs === '' && (float)($emp['hours_per_week'] ?? 0) > 0) $hrs = (string)round((float)$emp['hours_per_week'] * 4);
    // ☑️ دوام العمل: من الشاشة (dawam=full|part)، وإلا تلقائياً من الساعات (أقل من 72 = جزئي، 72 وما فوق = كامل)
    $dawam = cnssDawamOf($hrs, (string)($_GET['dawam'] ?? ''));
    $dawamFull = $dawam === 'full';

    // 🔴 مصدر واحد: الراتب الخاضع للضمان من رواتب **السنة الدراسية المعروضة** (نفس اختيار الإفادات)
    // 🗓️ (2026-09-15) الشهر = آخر شهر لا يتجاوز تاريخ التصريح (وإلا أوّل شهر مستقبلي) — لا آخر شهر بالسنة (صيفي بلا نقل)
    $decYm = $yr * 100 + $mo;
    $salPickSql = "ORDER BY (prime_fixe_lbp > 0 OR extra_lbp > 0) DESC,
                 (net_salary_lbp > 0 OR base_plus_echelon_lbp > 0) DESC,
                 (year*100+month <= $decYm) DESC,
                 CASE WHEN year*100+month <= $decYm THEN -(year*100+month) ELSE (year*100+month) END ASC LIMIT 1";
    $sal = null;
    $attSy = activeSchoolYear();
    if ($attSy !== 'all') {
        $q = $db->prepare("SELECT * FROM monthly_salaries WHERE employee_id = ? AND school_year = ? " . $salPickSql);
        $q->execute([$empId, $attSy]);
        $sal = $q->fetch();
    }
    if (!$sal) {
        $q = $db->prepare("SELECT * FROM monthly_salaries WHERE employee_id = ? " . $salPickSql);
        $q->execute([$empId]);
        $sal = $q->fetch();
    }
    // 💰 (2026-10-27 p1 «الراتب الحالي فاضي») الجديد بلا شهر محسوب ⇒ الراتب من ملفه بالمحرّك نفسه (بلا حفظ) — الضمان لا يقبل تصريحاً بلا راتب
    if (!$sal || ((int)($sal['base_plus_echelon_lbp'] ?? 0) <= 0 && (int)($sal['net_salary_lbp'] ?? 0) <= 0)) {
        try { require_once __DIR__ . '/../includes/payroll_calculator.php'; $calcRow = (new PayrollCalculator($empId, $mo, $yr))->calculate(); if ((int)($calcRow['base_plus_echelon_lbp'] ?? 0) > 0) $sal = $calcRow; } catch (Throwable $e) { /* بلا إعداد مالي بالملف ⇒ يبقى فاضياً */ }
    }
    // 🔴 «تصريح باستخدام أجير ما عم بيغيّر — صحّح» (2026-09-15): الراتب بالتصريح يتبع خيارات الشاشة نفسها كباقي
    //     الإفادات (الإضافي/المكافأة/النقل + ليرة/دولار/الاثنين). أوّل فتح (بلا opts_set) = زرّا ملف الموظف
    //     «الضمان يشمل الإضافي/المكافأة» (cnss_includes_*) وبلا نقل — ثم مربّعات الشاشة تُحترَم كما هي.
    $decOpts  = !empty($_GET['opts_set']);
    $incExtra = $decOpts ? !empty($_GET['inc_extra']) : !empty($emp['cnss_includes_extra']);
    $incAide  = $decOpts ? !empty($_GET['inc_aide'])  : !empty($emp['cnss_includes_prime_aide']);
    $incTrans = $decOpts ? !empty($_GET['inc_trans']) : false;
    $decCur   = (string)($_GET['cur'] ?? 'lbp'); if (!in_array($decCur, ['lbp', 'usd', 'both'], true)) $decCur = 'lbp';
    $wage = $sal ? ((int)($sal['base_plus_echelon_lbp'] ?? 0) + ($incExtra ? extraWageLbp($sal) : 0) + ($incAide ? aideCompLbp($sal) : 0) + ($incTrans ? (int)($sal['transport_lbp'] ?? 0) : 0)) : 0;
    $wageUsd = ($sal && $wage > 0) ? lbpToUsd($wage, rowRate($sal)) : 0;
    if ($decCur === 'usd') {
        $wageNum = $wage > 0 ? ('$' . number_format((int)$wageUsd)) : '';
        $wageWords = $wage > 0 ? (numToArabicWords((int)$wageUsd) . ' دولار أميركي') : '';
    } else {
        $wageNum = $wage > 0 ? (number_format($wage) . ($decCur === 'both' ? ' ل.ل ($' . number_format((int)$wageUsd) . ')' : '')) : '';
        $wageWords = $wage > 0 ? (numToArabicWords($wage) . ' ليرة لبنانية') : '';
    }

    // اسم المسؤول الموقّع (المدير/الرئيسة — أول مسؤولي المدرسة)
    $sigs = schoolSignatories($esch);
    $sigName = trim((string)($sigs[0]['name'] ?? ''));

    if ($form === 'cnss_hire_new') {
        // تصريح باستخدام أجير — غير مضمون سابقاً (CNSS-2AA)
        $cells = [
            'K5' => $p1, 'J5' => $p2, 'I5' => $p3,
            'B7' => $esch['name_ar'] ?? '',
            'K8' => $sPhNum, 'L8' => $sPhPre,
            'G9' => dedupeAddress($esch['address'] ?? ''), // «صحح العنوان» 2026-08-20: بلا مقاطع مكررة
            'C13' => $sex === 'm' ? 'X' : '1', 'E13' => $sex === 'f' ? 'X' : '2',
            'C14' => $first, 'K14' => $last,
            'C15' => $father, 'J15' => $mother,
            'D16' => $bTs ? formatDate($emp['birth_date']) : '',   // 📅 (2026-10-27 «اكتب تاريخ الولادة بدون محل الولادة») الخانة ضيّقة: التاريخ وحده بخطّ كامل
            'I16' => $regPlace !== '' ? $regPlace : trim((string)($emp['district'] ?? '')), 'L16' => $registry,   // 🏛️ (2026-10-27 «القضاء جنب تاريخ الولادة ما عم يتعبّى») مكان القيد وإلا قضاء السكن من الملف
            'D17' => !$married ? 'X' : '1', 'F17' => $married ? 'X' : '2',
            'E18' => $regPlace !== '' ? $regPlace : trim((string)($emp['ville'] ?? '')),
            'F19' => $emp['gouvernorat'] ?? '', 'J19' => $emp['district'] ?? '',
            'D20' => $aVille, 'I20' => $aQuart, 'K20' => $aRue,
            'C21' => trim(($emp['immeuble'] ?? '') . (trim((string)($emp['etage'] ?? '')) !== '' ? ' طابق ' . $emp['etage'] : '')),
            'D22' => $hD, 'E22' => $hM, 'F22' => $hY, 'L22' => $hrs,
            // دوام العمل: كامل (D23) / جزئي (F23) — المختار X والآخر برقمه المطبوع (خانتا التعبئة مفرّغتان من صورة الخلفية)
            'D23' => $dawamFull ? 'X' : '1', 'F23' => $dawamFull ? '2' : 'X',
            'D24' => $fnAr, 'J24' => $wageNum, 'L24' => ($decCur === 'lbp' ? 'ل.ل' : ' '), // بالدولار/الاثنين العملة داخل الرقم — تُمحى تسمية «ل.ل» (بالإكسل؛ صورة النموذج الرسمي تبقى)
            'E25' => $wageWords,
            'D26' => 'X',
            // سطر التوقيع: الاسم ملحق بخانة النص الطويلة (تفيض بحرية — H33 الضيقة تقصّه)،
            // والتاريخ كاملاً بالخانة العريضة K33 (M33/N33 أضيق من 4 أرقام فتظهر #)
            'A33' => 'اوافق على صحة المعلومات المدرجة أعلاه: اسم الأجير:  ' . trim($first . ' ' . $last),
            'K33' => $d . ' / ' . $mo . ' / ' . $yr,
            'L36' => $sigName,
        ];
        [$empPhPre, $empPhNum] = $phSplit($emp['phone1'] ?? '');
        $cells['I21'] = $empPhNum; $cells['K21'] = $empPhPre;
        $tplFile = 'cnss_hire_new.xlsx'; $tplName = 'Tasrih_Istikhdam_Ajir_' . $empId;
        $fallbackForm = 'cnss_employ2';
    } elseif ($form === 'cnss_hire_reg') {
        // إعلام عن استخدام أجير — مضمون سابقاً (عنده رقم ضمان)
        $cells = [
            'C6' => $esch['name_ar'] ?? '',
            'K7' => $p3, 'M7' => $p2, 'N7' => $p1,
            'K8' => $sPhNum, 'M8' => $sPhPre,
            'A9' => 'وعنوانها الكامل:  ' . dedupeAddress($esch['address'] ?? ''), // «صحح العنوان» 2026-08-20
            'K11' => $emp['nssf_number'] ?? '', 'N11' => $bYY,
            'C12' => $sex === 'm' ? 'X' : '1', 'E12' => $sex === 'f' ? 'X' : '2',
            'B13' => $first, 'E13' => $last, 'K13' => $emp['nssf_number'] ?? '', 'N13' => $bYY,
            'B14' => $father, 'H14' => $mother,
            'C15' => $bD, 'D15' => $bM, 'E15' => $bY, 'H15' => $registry, 'L15' => $nat,
            'C16' => !$married ? 'X' : '1', 'E16' => $married ? 'X' : '2',
            'B17' => $hD, 'C17' => $hM, 'D17' => $hY, 'J17' => $hrs,
            // بدوام كامل (B18) / دوام جزئي (E18) — المختار X والآخر برقمه المطبوع
            'B18' => $dawamFull ? 'X' : '1', 'E18' => $dawamFull ? '2' : 'X',
            // «بدو يكون رقم المبلغ قبل التفقيط» (p1 بطلبه 2026-08-20): علامة RTL بأول الخانة
            // حتى ما يقلب العرضُ الرقمَ لآخر السطر — الرقم يظهر أولاً بعد «ان الراتب الحالي» ثم التفقيط
            'C19' => $fnAr, 'G19' => trim("\u{200F}" . $wageNum . '  ' . $wageWords),
            'C20' => 'X',
            'B27' => $first, 'C27' => $last,
            'L27' => $sigName,
        ];
        $tplFile = 'cnss_hire_reg.xlsx'; $tplName = 'Ilam_Istikhdam_Ajir_' . $empId;
        $fallbackForm = 'cnss_employ';
    } else {
        // إعلام عن ترك أجير عمله في المؤسسة
        // 🔴 تاريخ الترك يُقرأ من ملف الموظف (تاريخ ترك الضمان) حصراً — لا من الشاشة
        // (بطلب المستخدم 2026-08-18)؛ إن لم يكن محطوطاً بالملف تبقى الخانات فارغة (لا تاريخ اليوم).
        $ldCnss = leftDateOfFor($emp, 'cnss'); // 🚪 ترك الضمان، أو الترك من الكل إن كان أبكر (2026-09-18)
        $ldTs = $ldCnss ? strtotime($ldCnss) : 0;
        $reason = (int)($_GET['reason'] ?? 1); if ($reason < 1 || $reason > 7) $reason = 1;
        $reasonCells = [1 => 'C20', 2 => 'E20', 3 => 'G20', 4 => 'I20', 5 => 'K20', 6 => 'M20', 7 => 'O20'];
        $cells = [
            'E8' => $esch['name_ar'] ?? '',
            'P9' => $p1, 'O9' => $p2, 'N9' => $p3,
            'L10' => $sPhNum, 'N10' => $sPhPre,
            'C11' => dedupeAddress($esch['address'] ?? ''), // «صحح العنوان» 2026-08-20
            'N13' => $emp['nssf_number'] ?? '', 'P13' => $bYY,
            'C14' => $sex === 'm' ? 'X' : '1', 'F14' => $sex === 'f' ? 'X' : '2',
            'B15' => $first, 'I15' => $last,
            'B16' => $father, 'K16' => $mother,
            'D17' => $emp['birth_place'] ?? '', 'F17' => $bTs ? formatDate($emp['birth_date']) : '',
            'K17' => $registry, 'O17' => $nat,
            'D18' => !$married ? 'X' : '1', 'F18' => $married ? 'X' : '2',
            'C19' => $ldTs ? (int)date('j', $ldTs) : '', 'E19' => $ldTs ? (int)date('n', $ldTs) : '', 'F19' => $ldTs ? date('Y', $ldTs) : '',
            // السبب المختار X، والباقي بأرقامه المطبوعة (تُعاد كتابتها لأن خانات التعبئة
            // مفرّغة من صورة الخلفية — وكتابتها بالإكسل فوق نفس الرقم بلا أثر)
            $reasonCells[1] => '1', $reasonCells[2] => '2', $reasonCells[3] => '3',
            $reasonCells[4] => '4', $reasonCells[5] => '5', $reasonCells[6] => '6', $reasonCells[7] => '7',
            $reasonCells[$reason] => 'X',
            'D21' => $fnAr,
            'F22' => $wageNum, 'I22' => $wageWords, 'H22' => ($decCur === 'lbp' ? 'ل.ل' : ' '),
            'A23' => trim((string)($esch['ville'] ?? '') ?: 'صيدا') . ' في ' . $d . '/' . $mo . '/' . $yr
                   . str_repeat(' ', 20) . 'خاتم المؤسسة       اسم المسؤول عن المؤسسة وتوقيعه',
            'K25' => $first, 'L25' => $last,
        ];
        $tplFile = 'cnss_leave.xlsx'; $tplName = 'Ilam_Tark_Ajir_' . $empId;
        $fallbackForm = 'cnss_terminate';
    }

    // mode=image يفرض النسخة المصوّرة (للفحص والمقارنة)؛ غير ذلك نجرّب قالب الإكسل أولاً (محلياً).
    if (($_GET['mode'] ?? '') !== 'image'
        && officialTemplateExport(__DIR__ . '/../assets/templates/' . $tplFile, $cells, $format, $tplName . '_' . $d . '-' . $mo . '-' . $yr)) {
        exit; // بُثَّ الملف (pdf أو xlsx) وخرج
    }
    // 🖼️ تعذّر توليد الـPDF (أونلاين بلا LibreOffice) → «الإكسل صح بس PDF غلط» (2026-08-19):
    // نفس شكل القالب الرسمي بالضبط: صورة القالب الفاضي خلفيةً + القيم نفسها ($cells) مركّبة
    // فوقها بإحداثيات معايَرة تلقائياً (assets/templates/<form>.pos.json من tools/calibrate)
    // — فيطلع زرّ الطباعة/PDF طبق الأصل متل الإكسل بلا أي أداة على الخادم.
    $posFile = __DIR__ . '/../assets/templates/' . $form . '.pos.json';
    $bgFile  = __DIR__ . '/../assets/templates/' . $form . '.png';
    if (is_file($posFile) && is_file($bgFile)) {
        $pos = json_decode((string)file_get_contents($posFile), true) ?: [];
        $fsBase = (float)($pos['fs'] ?? 11);
        $E = function ($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); };
        // 📏 (2026-10-27 p1 «تاريخ الولادة لاصق بالقضاء / الحي فوق الشارع») تصغير تلقائي كـshrinkToFit: المساحة المتاحة للخانة اليمينية = حتى أقرب خانة على يسارها
        //    بالسطر نفسه (ناقص 6٪ لتسميتها المطبوعة) أو حتى حافة الورقة؛ عرض النصّ مقيس بخطّ الورق (MsaPdf::textMm × 1.1 أمان) — لا يكبّر أبداً
        require_once __DIR__ . '/../includes/pdf_engine.php';
        //    الخانة المجاورة القريبة (< 10٪ — كمقدّمة الهاتف بجانب رقمه) بلا تسمية بينهما؛ الأبعد تسبقها تسمية مطبوعة (≈ 9٪ = 19mm مثل «الشارع»/«القضاء»)
        $availPct = function (string $ref) use ($pos): float {
            $p = $pos['cells'][$ref]; $left = 2.0;
            foreach ($pos['cells'] as $k => $q) {
                if ($k === $ref || abs((float)$q['yt'] - (float)$p['yt']) > 0.3) continue;
                $qx = (float)($q['xr'] ?? 0); if ($qx >= (float)$p['xr'] - 0.5) continue;
                $gap = (float)$p['xr'] - $qx; $left = max($left, $qx + ($gap < 10 ? 0.5 : 9.0));
            }
            return max(4.0, (float)$p['xr'] - $left);
        };
        $F = '';
        foreach ($cells as $ref => $val) {
            $val = trim((string)$val);
            if ($val === '' || !isset($pos['cells'][$ref])) continue;
            $p = $pos['cells'][$ref];
            $len = function_exists('mb_strlen') ? mb_strlen($val, 'UTF-8') : strlen($val);
            // القيم الطويلة (الراتب حروفاً/سطر التوقيع) تصغر تدريجياً حتى لا تفيض عن الورقة
            $fs = $fsBase * ($len > 70 ? 0.62 : ($len > 50 ? 0.75 : 1));
            $html = $E($val); $lh = '';
            if (($p['align'] ?? '') !== 'center' && $len > 1) {
                $needPct = MsaPdf::textMm($val, true, $fs) * 1.1 / 210 * 100; $avail = $availPct($ref);
                if ($needPct > $avail) {
                    $words = preg_split('/\s+/u', $val);
                    if (count($words) >= 2 && $needPct / $avail < 2.4 && $fs * $avail / $needPct < $fs * 0.8) {
                        // سطران متوازنان بدل تصغير مفرط («مركز شرطة البلدية» بخانة الحي): الكلمة الأطول تحدّ الخطّ؛ السطران يسعان بين الصفوف (≈ 7mm)
                        $best = null;
                        for ($i = 1; $i < count($words); $i++) {
                            $l1 = implode(' ', array_slice($words, 0, $i)); $l2 = implode(' ', array_slice($words, $i));
                            $w1 = MsaPdf::textMm($l1, true, $fs) * 1.1 / 210 * 100; $w2 = MsaPdf::textMm($l2, true, $fs) * 1.1 / 210 * 100;
                            $mx = max($w1, $w2); if ($best === null || $mx < $best[0]) $best = [$mx, $l1, $l2];
                        }
                        $fs2 = min($fs * 0.85, $fs * $avail / max($best[0], 0.1));
                        if ($fs2 >= 7.0) { $fs = $fs2; $html = $E($best[1]) . '<br>' . $E($best[2]); $lh = ';line-height:1.0;transform:translateY(-32%)'; }   // السطران متوسّطان على سطر الخانة (لا ينزلان على الصفّ التالي)
                        else $fs = max(6.5, $fs * $avail / $needPct);
                    } else $fs = max(6.5, $fs * $avail / $needPct);
                }
            }
            $style = 'top:' . $p['yt'] . '%;font-size:' . round($fs, 1) . 'pt' . $lh;
            if (($p['align'] ?? '') === 'center') {
                $style .= ';left:' . $p['xc'] . '%;transform:translateX(-50%)';
            } else { // محاذاة يمين (النص العربي/العام) — المرساة عند يمين الخانة كما في القالب
                $style .= ';right:' . round(100 - $p['xr'], 2) . '%';
            }
            $F .= '<div class="f" style="' . $style . '">' . $html . '</div>';
        }
        $titleAr = ['cnss_hire_new' => 'تصريح باستخدام أجير', 'cnss_hire_reg' => 'إعلام عن استخدام أجير', 'cnss_leave' => 'إعلام عن ترك أجير'][$form];
        $pageDoc = '<!DOCTYPE html><html dir="rtl" lang="ar"><head><meta charset="utf-8"><meta http-equiv="Cache-Control" content="no-store"><title>' . $E($titleAr) . '</title>'
           . '<style>@page{size:A4;margin:8mm}*{margin:0;padding:0;box-sizing:border-box;-webkit-print-color-adjust:exact!important;print-color-adjust:exact!important}'
           . 'body{font-family:"Segoe UI",Tahoma,Arial,sans-serif;background:#e9edf2}'
           . '.sheet{width:210mm;margin:0 auto;direction:ltr}' /* direction:ltr حتى لا تفيض الصفحة يساراً بالـRTL وتنقصّ حافتها بالطباعة */
           . '.page{position:relative;width:210mm;height:297mm;background:#fff;overflow:hidden;transform-origin:top left}'
           . '.pbg{position:absolute;inset:0;width:100%;height:100%;display:block;z-index:0}'
           . '.f{position:absolute;z-index:1;color:#000;font-weight:bold;line-height:1.15;white-space:nowrap}'
           . '.bar{text-align:center;margin:10px 0}'
           . '@media print{.bar{display:none}body{background:#fff;margin:0}.sheet{width:194mm;height:276mm;overflow:hidden;margin:0}.page{transform:scale(0.923)}}'
           . '</style></head><body>'
           . '<div class="bar"><button onclick="window.print()" style="padding:11px 26px;font-size:16px;font-weight:bold;background:#dc2626;color:#fff;border:0;border-radius:6px;cursor:pointer;border-bottom:3px solid rgba(0,0,0,.32);background-image:linear-gradient(180deg,rgba(255,255,255,.24),rgba(0,0,0,.10));box-shadow:inset 0 1px 0 rgba(255,255,255,.4),0 3px 6px rgba(15,23,42,.28)">🖨️ اطبع / احفظ PDF</button>'
           . '<div style="color:#475569;font-size:13px;margin-top:6px">اكبس الزرّ ثمّ اختر طابعتك أو «حفظ كـ PDF» — النموذج طبق الأصل الرسمي</div></div>'
           . '<div class="sheet"><div class="page"><img class="pbg" src="' . BASE_URL . 'assets/templates/' . $form . '.png" alt=""> ' . $F . '</div></div>'
           . '</body></html>';
        // 📲 (2026-10-27) raw_pdf=1 (واتساب/إيميل أونلاين بلا LibreOffice): الصفحة نفسها ⇒ PDF طبق الأصل عبر محرّك المدرسة (Chromium) بدل صفحة الطباعة
        if (!empty($_GET['raw_pdf'])) {
            require_once __DIR__ . '/../includes/pdf_chromium.php';
            if (MsaChromePdf::available()) {
                try {
                    $pdfRaw = MsaChromePdf::overlayPageToPdf($pageDoc);
                    while (ob_get_level()) ob_end_clean();
                    header('Content-Type: application/pdf');
                    header('Content-Disposition: inline; filename="' . $tplName . '_' . $d . '-' . $mo . '-' . $yr . '.pdf"');
                    header('Content-Length: ' . strlen($pdfRaw)); header('Cache-Control: no-store');
                    echo $pdfRaw; exit;
                } catch (Throwable $e) { /* المحرّك متعطّل ⇒ صفحة الطباعة كما قبل */ }
            }
        }
        header('Content-Type: text/html; charset=UTF-8');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');
        echo $pageDoc;
        exit;
    }
    // احتياط أخير (ملفات الصورة/الإحداثيات غير موجودة) → النسخة المبنية بالبرنامج بنفس المعلومات
    $_SESSION['flash_info'] = 'النموذج الرسمي طبق الأصل (PDF) يتولّد على كمبيوتر المدرسة. هون فتحنالك النسخة المبنية بالبرنامج بنفس المعلومات — اطبعها من زرّ الطباعة، أو نزّل Excel الرسمي. / Le PDF officiel n\'est disponible que sur l\'ordinateur de l\'école — version imprimable affichée.';
    header('Location: ' . BASE_URL . 'pages/official_forms.php?form=' . $fallbackForm . '&employee_id=' . $empId . '&raw=1');   // raw=1: لا يعود للنموذج الرسمي (2026-10-17)
    exit;
}

http_response_code(400);
die('نموذج غير مدعوم للتصدير الرسمي بعد: ' . htmlspecialchars($form));

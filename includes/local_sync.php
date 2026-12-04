<?php
/**
 * 🔁 مزامنة بيانات الأونلاين → نسخة الكمبيوتر تلقائياً («انا بدي كل شي تلقائي» 2026-09-07)
 *
 * الأونلاين (msapayroll.com) هو المرجع دائماً. نسخة الكمبيوتر (XAMPP) صورة عنه كوداً (النشر) وبياناتاً (هذه المزامنة).
 * تعمل فقط على الكمبيوتر: المضيف localhost + ثوابت ONLINE_SYNC_* بـconfig/database.php المحلي (غير منشور) + mysql.exe بـXAMPP.
 * الآلية: عند فتح أي صفحة محلياً (مدير) وقد مضت ONLINE_SYNC_HOURS على آخر مزامنة، تُطلق الصفحة طلباً خلفياً
 * إلى sync_local.php يقوم بـ: دخول أونلاين → تحميل النسخة الكاملة (backup.php?action=sql) → تحقّق اكتمالها →
 * تركيبها بقاعدة مؤقتة والتحقّق من الجداول والأرقام → تبديل ذرّي بـRENAME TABLE (الحالية → smp_pc_prev، والأولى
 * تُحفظ نهائياً بـ smp_pc_archive_first). أي فشل قبل التبديل = الكمبيوتر لا يُمسّ.
 * الحالة تُحفظ بملف tmp/local_sync_state.json (لا بجدول settings لأنّه يُستبدل بالمزامنة).
 */

function localSyncMysqlExe(): string {
    $cands = [dirname(PHP_BINARY, 2) . DIRECTORY_SEPARATOR . 'mysql' . DIRECTORY_SEPARATOR . 'bin' . DIRECTORY_SEPARATOR . 'mysql.exe', 'C:\\xampp\\mysql\\bin\\mysql.exe'];
    foreach ($cands as $c) if (is_file($c)) return $c;
    return '';
}
/** هل المزامنة ممكنة هنا؟ (كمبيوتر محلي فقط، لا أونلاين ولا CLI) */
function localSyncEnabled(): bool {
    if (php_sapi_name() === 'cli') return false;
    if (!msaIsMirrorHost()) return false;   // 🖥️ (2026-10-21) الكمبيوتر أو سيرفر المدرسة (ONLINE_SYNC_LOCAL_HOSTS)
    if (!defined('ONLINE_SYNC_URL') || !defined('ONLINE_SYNC_USER') || !defined('ONLINE_SYNC_PASS')) return false;
    return localSyncMysqlExe() !== '' && function_exists('curl_init');
}
function localSyncStateFile(): string { return dirname(__DIR__) . '/tmp/local_sync_state.json'; }
function localSyncState(): array {
    $f = localSyncStateFile();
    if (!is_file($f)) return [];
    return json_decode((string)file_get_contents($f), true) ?: [];
}
function localSyncSaveState(array $st): void {
    $f = localSyncStateFile();
    if (!is_dir(dirname($f))) @mkdir(dirname($f), 0777, true);
    @file_put_contents($f, json_encode($st, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), LOCK_EX);
}
function localSyncHours(): float { return defined('ONLINE_SYNC_HOURS') ? max(0.25, (float)ONLINE_SYNC_HOURS) : 4.0; }
/** هل حان وقت مزامنة جديدة؟ (مضت المدة + لا قفل فاعل) */
function localSyncDue(): bool {
    $st = localSyncState();
    $lock = (int)($st['lock'] ?? 0);
    if ($lock && time() - $lock < 1800) return false;               // مزامنة جارية (القفل يبلى بعد 30 دقيقة)
    $last = (int)($st['last_full_ok'] ?? $st['last_ok'] ?? 0);   // ⚡ (2026-10-21) الدوري = آخر نسخة كاملة (السحب الجزئي لا يؤجّله)
    $lastTry = (int)($st['last_try'] ?? 0);
    if (time() - $lastTry < 900) return false;                       // لا نعيد المحاولة أكثر من مرّة كل 15 دقيقة
    return time() - $last >= localSyncHours() * 3600;
}
/** 🔁 (2026-10-18 «بدي تلقائياً إذا غيّرت شي أونلاين يتغيّر كمان على الكمبيوتر») فحص خفيف كل 5 دقائق: هل تغيّرت بصمة الأونلاين؟ */
function localSyncCheckDue(): bool {
    $st = localSyncState();
    if (!empty($st['lock']) && time() - (int)$st['lock'] < 1800) return false;
    return time() - (int)($st['last_check'] ?? 0) >= 300;
}
/** الدخول أونلاين + قراءة البصمة (sync_version.php). يعيد البصمة أو '' عند أي عطل. $cj = ملف كوكي موجود (اختياري) */
function localSyncOnlineVersion(?string $cj = null): string {
    $site = rtrim((string)ONLINE_SYNC_URL, '/');
    $own = $cj === null; if ($own) $cj = tempnam(sys_get_temp_dir(), 'syncv');
    $ch = function (string $url, array $opt = []) use ($cj) {
        $c = curl_init($url);
        curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $cj, CURLOPT_COOKIEFILE => $cj, CURLOPT_FOLLOWLOCATION => false,
                               CURLOPT_TIMEOUT => 25, CURLOPT_SSL_VERIFYPEER => true, CURLOPT_USERAGENT => 'MSA-Payroll-LocalSync'] + $opt);
        $out = curl_exec($c); $code = (int)curl_getinfo($c, CURLINFO_HTTP_CODE); curl_close($c);
        return [$out, $code];
    };
    try {
        [$html, $code] = $ch($site . '/login.php');
        if ($html === false || $code !== 200) return '';
        preg_match('/name="csrf" value="([^"]+)"/', (string)$html, $m);
        [, $code] = $ch($site . '/login.php', [CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query(['username' => ONLINE_SYNC_USER, 'password' => ONLINE_SYNC_PASS, 'csrf' => $m[1] ?? ''])]);
        if ($code !== 302) return '';
        [$js, $code] = $ch($site . '/sync_version.php');
        if ($code !== 200) return '';
        $j = json_decode((string)$js, true);
        return is_array($j) && !empty($j['ok']) ? (string)$j['fp'] : '';
    } finally { if ($own) @unlink($cj); }
}
/** هل تغيّر الأونلاين عن آخر مزامنة؟ (يسجّل وقت الفحص والبصمة المقروءة) */
function localSyncOnlineChanged(): bool {
    $st = localSyncState(); $st['last_check'] = time(); localSyncSaveState($st);
    $fp = localSyncOnlineVersion();
    if ($fp === '') return false;                              // لا اتصال/لا نقطة ⇒ نبقى على المزامنة الدورية
    $st = localSyncState(); $st['online_fp_seen'] = $fp; localSyncSaveState($st);
    return $fp !== (string)($st['online_fp'] ?? '');
}
function localSyncLog(string $msg): void {
    $f = dirname(__DIR__) . '/tmp/local_sync.log';
    if (!is_dir(dirname($f))) @mkdir(dirname($f), 0777, true);
    @file_put_contents($f, '[' . date('Y-m-d H:i:s') . '] ' . $msg . "\n", FILE_APPEND);
}
/** وصف قصير لآخر مزامنة (للوحة القيادة المحلية) */
function localSyncStatusText(): string {
    $st = localSyncState();
    if (!empty($st['lock']) && time() - (int)$st['lock'] < 1800) return 'جارية الآن…';
    if (!empty($st['last_ok'])) return 'آخر مزامنة ' . date('d/m/Y H:i', (int)$st['last_ok']) . (!empty($st['last_msg']) ? ' — ' . $st['last_msg'] : '');
    return !empty($st['last_msg']) ? 'لم تتمّ بعد — ' . $st['last_msg'] : 'لم تتمّ بعد';
}

/**
 * تنفيذ المزامنة كاملة. يعيد ['ok'=>bool,'msg'=>..].
 */
function localSyncRun(): array {
    $st = localSyncState();
    if (!empty($st['lock']) && time() - (int)$st['lock'] < 1800) return ['ok' => false, 'msg' => 'مزامنة جارية'];
    $st['lock'] = time(); $st['last_try'] = time(); localSyncSaveState($st);
    $done = function (bool $ok, string $msg) use (&$st): array {
        $st = localSyncState(); unset($st['lock']);
        $st['last_msg'] = $msg; if ($ok) { $st['last_ok'] = time(); $st['last_full_ok'] = time(); }
        localSyncSaveState($st); localSyncLog(($ok ? '✅ ' : '❌ ') . $msg);
        return ['ok' => $ok, 'msg' => $msg];
    };
    @set_time_limit(0); @ignore_user_abort(true);
    $mysql = localSyncMysqlExe();
    $site = rtrim((string)ONLINE_SYNC_URL, '/');
    $dl = dirname(__DIR__) . '/tmp';
    if (!is_dir($dl)) @mkdir($dl, 0777, true);
    $dump = $dl . '/online_dump_' . date('Ymd_Hi') . '.sql';
    $cj = tempnam(sys_get_temp_dir(), 'sync');
    localSyncLog('بدء المزامنة من ' . $site);

    // 1) الدخول أونلاين + التحميل
    $ch = function (string $url, array $opt = []) use ($cj) {
        $c = curl_init($url);
        curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $cj, CURLOPT_COOKIEFILE => $cj, CURLOPT_FOLLOWLOCATION => false,
                               CURLOPT_TIMEOUT => 60, CURLOPT_SSL_VERIFYPEER => true, CURLOPT_USERAGENT => 'MSA-Payroll-LocalSync'] + $opt);
        $out = curl_exec($c); $code = (int)curl_getinfo($c, CURLINFO_HTTP_CODE); $err = curl_error($c); curl_close($c);
        return [$out, $code, $err];
    };
    [$html, $code, $err] = $ch($site . '/login.php');
    if ($html === false || $code !== 200) { @unlink($cj); return $done(false, 'لا اتصال بالأونلاين (' . ($err ?: $code) . ')'); }
    preg_match('/name="csrf" value="([^"]+)"/', (string)$html, $m);
    [, $code] = $ch($site . '/login.php', [CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query(['username' => ONLINE_SYNC_USER, 'password' => ONLINE_SYNC_PASS, 'csrf' => $m[1] ?? ''])]);
    if ($code !== 302) { @unlink($cj); return $done(false, 'فشل الدخول أونلاين (رمز ' . $code . ')'); }
    // 🔁 بصمة الأونلاين لحظة التحميل — تُحفظ بعد نجاح التبديل فيعرف الكمبيوتر لاحقاً إن تغيّر شيء
    [$fpJs, $fpCode] = $ch($site . '/sync_version.php');
    $fpNow = ''; if ($fpCode === 200) { $fpJ = json_decode((string)$fpJs, true); if (is_array($fpJ) && !empty($fpJ['ok'])) $fpNow = (string)$fpJ['fp']; }
    $fh = fopen($dump, 'wb');
    $c = curl_init($site . '/pages/backup.php?action=sql');
    curl_setopt_array($c, [CURLOPT_FILE => $fh, CURLOPT_COOKIEFILE => $cj, CURLOPT_TIMEOUT => 900, CURLOPT_USERAGENT => 'MSA-Payroll-LocalSync']);
    $okDl = curl_exec($c); $code = (int)curl_getinfo($c, CURLINFO_HTTP_CODE); $err = curl_error($c); curl_close($c); fclose($fh); @unlink($cj);
    if (!$okDl || $code !== 200) { @unlink($dump); return $done(false, 'فشل تحميل النسخة (' . ($err ?: $code) . ')'); }

    // 2) اكتمال الملف
    $size = (int)@filesize($dump);
    if ($size < 5000000) { @unlink($dump); return $done(false, 'الملف صغير جداً (' . round($size / 1048576, 1) . ' MB) — ليس نسخة كاملة'); }
    $tail = ''; $fh = fopen($dump, 'rb'); fseek($fh, max(0, $size - 4096)); $tail = (string)fread($fh, 4096); fclose($fh);
    if (!preg_match('/SET FOREIGN_KEY_CHECKS=1;\s*$/', $tail)) { @unlink($dump); return $done(false, 'الملف مقصوص — لم يُلمس شيء'); }
    $ntab = 0; $hasEmp = false; $hasSal = false;
    $fh = fopen($dump, 'rb');
    while (($line = fgets($fh)) !== false) {
        if (strncmp($line, 'CREATE TABLE ', 13) === 0) { $ntab++; if (strpos($line, '`employees`') !== false) $hasEmp = true; if (strpos($line, '`monthly_salaries`') !== false) $hasSal = true; }
    }
    fclose($fh);
    if (!$hasEmp || !$hasSal) { @unlink($dump); return $done(false, 'الملف بلا جدول الموظفين/الرواتب'); }
    localSyncLog('الملف كامل: ' . round($size / 1048576, 1) . ' MB، ' . $ntab . ' جدولاً');

    // 3) التركيب بقاعدة مؤقتة + التحقّق
    $tmpdb = 'smp_sync_tmp'; $prevdb = 'smp_pc_prev'; $firstdb = 'smp_pc_archive_first'; $dbname = DB_NAME;
    try {
        $pdo = new PDO('mysql:host=' . DB_HOST . ';charset=utf8mb4', DB_USER, DB_PASS, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $pdo->exec("DROP DATABASE IF EXISTS `$tmpdb`"); $pdo->exec("CREATE DATABASE `$tmpdb` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        $args = [$mysql, '-h', DB_HOST, '-u', DB_USER]; if (DB_PASS !== '') $args[] = '-p' . DB_PASS;
        // ⚡ (2026-10-21 سيرفر المدرسة: كل commit ≈ 90 ms على قرصه فكان التركيب 5 دقائق) كل الملف بمعاملة واحدة (DDL يثبّت ضمنياً) + COMMIT بآخره
        $args[] = '--init-command=SET autocommit=0, unique_checks=0, foreign_key_checks=0';
        $args[] = '--default-character-set=utf8mb4'; $args[] = $tmpdb;
        @file_put_contents($dump, "\nCOMMIT;\n", FILE_APPEND);
        $proc = proc_open($args, [0 => ['file', $dump, 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, null, ['bypass_shell' => true]);
        if (!is_resource($proc)) return $done(false, 'تعذّر تشغيل mysql.exe');
        $out = stream_get_contents($pipes[1]); $errOut = stream_get_contents($pipes[2]); fclose($pipes[1]); fclose($pipes[2]);
        $rc = proc_close($proc);
        if ($rc !== 0) { $pdo->exec("DROP DATABASE IF EXISTS `$tmpdb`"); return $done(false, 'فشل تركيب الملف بالقاعدة المؤقتة: ' . trim(mb_substr($errOut ?: $out, 0, 300)) . ' — الكمبيوتر لم يُمسّ'); }
        $got = (int)$pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='$tmpdb'")->fetchColumn();
        if ($got !== $ntab) { $pdo->exec("DROP DATABASE IF EXISTS `$tmpdb`"); return $done(false, "عدد الجداول المركّبة $got ≠ $ntab — الكمبيوتر لم يُمسّ"); }
        $nemp = (int)$pdo->query("SELECT COUNT(*) FROM `$tmpdb`.employees")->fetchColumn();
        $nsal = (int)$pdo->query("SELECT COUNT(*) FROM `$tmpdb`.monthly_salaries")->fetchColumn();
        if ($nemp < 500 || $nsal < 10000) { $pdo->exec("DROP DATABASE IF EXISTS `$tmpdb`"); return $done(false, "أرقام غير منطقية (موظفون $nemp، رواتب $nsal) — الكمبيوتر لم يُمسّ"); }

        // 4) التبديل الذرّي — 🔴 بيان RENAME TABLE **واحد** يحرّك القديم → prev والجديد → القاعدة معاً (حادثة
        //    2026-09-10 09:00: كان بيانين، وبين الأول والثاني فتحت صفحة أخرى فخلق شفاء ذاتي جدولَي employee_children
        //    وtax_suggestions بالقاعدة الفارغة، ففشل الثاني «already exists» وبقيت القاعدة بجدولين). البيان الواحد
        //    ذرّي: إمّا ينجح كله أو لا يتحرّك شيء.
        $hasFirst = (bool)$pdo->query("SHOW DATABASES LIKE '$firstdb'")->fetchColumn();
        $pdo->exec("CREATE DATABASE IF NOT EXISTS `$dbname` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        $cur = $pdo->query("SELECT table_name FROM information_schema.tables WHERE table_schema='$dbname' AND table_type='BASE TABLE'")->fetchAll(PDO::FETCH_COLUMN);
        $new = $pdo->query("SELECT table_name FROM information_schema.tables WHERE table_schema='$tmpdb' AND table_type='BASE TABLE'")->fetchAll(PDO::FETCH_COLUMN);
        if (!$hasFirst) { $target = $firstdb; $pdo->exec("CREATE DATABASE `$firstdb` CHARACTER SET utf8mb4"); localSyncLog("أول مزامنة: القاعدة القديمة بكل جداولها تُحفظ نهائياً بـ $firstdb"); }
        elseif (count($cur) < (int)ceil(count($new) / 2)) {
            // القاعدة الحالية ناقصة (مزامنة سابقة انقطعت بعد نقل القديم إلى prev): لا نمحو prev — ما بقي يُحفظ بقاعدة إنقاذ مؤرّخة
            $target = 'smp_pc_rescue_' . date('Ymd_His'); $pdo->exec("CREATE DATABASE `$target` CHARACTER SET utf8mb4");
            localSyncLog('القاعدة الحالية ناقصة (' . count($cur) . ' جداول) — smp_pc_prev محفوظة كما هي، والبقايا إلى ' . $target);
        }
        else { $target = $prevdb; $pdo->exec("DROP DATABASE IF EXISTS `$prevdb`"); $pdo->exec("CREATE DATABASE `$prevdb` CHARACTER SET utf8mb4"); }
        $pdo->exec("SET FOREIGN_KEY_CHECKS=0");
        $pairs = [];
        foreach ($cur as $t) $pairs[] = "`$dbname`.`$t` TO `$target`.`$t`";
        foreach ($new as $t) $pairs[] = "`$tmpdb`.`$t` TO `$dbname`.`$t`";
        $pdo->exec('RENAME TABLE ' . implode(',', $pairs));
        $pdo->exec("DROP DATABASE IF EXISTS `$tmpdb`");
        // 🧷 (2026-11-04) ما كُتب على الكمبيوتر بين الرفع والسحب يرجع من القاعدة السابقة (لا يضيع) ويُرفع بالدورة التالية
        if ($target === $prevdb && !(defined('ONLINE_SYNC_NO_PUSH') && ONLINE_SYNC_NO_PUSH)) { /* (2026-12-04) نسخة حفظ ONLINE_SYNC_NO_PUSH: لا يُعاد شيء محلي — طبق الأصل عن الأونلاين */ try { $resc = localSyncRescueLocalChanges($pdo, $prevdb, $dbname); if ($resc) localSyncLog("🧷 أُعيد $resc صفّاً كُتبت على الكمبيوتر أثناء السحب"); } catch (Throwable $e) { localSyncLog('تعذّر إرجاع تعديلات الكمبيوتر: ' . $e->getMessage()); } }
        $final = (int)$pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='$dbname'")->fetchColumn();
    } catch (Throwable $e) {
        return $done(false, 'خطأ بقاعدة البيانات: ' . mb_substr($e->getMessage(), 0, 200));
    }
    // الاحتفاظ بآخر 3 ملفات تحميل فقط
    $files = glob($dl . '/online_dump_*.sql') ?: []; rsort($files);
    foreach (array_slice($files, 3) as $f) @unlink($f);
    // 🗄️ (2026-10-10 «اعمول حسب معرفتك») نسخة ثانية مضغوطة خارج البرنامج: C:\Users\<user>\payroll_backups\db (+ OneDrive إن كان شغّالاً) — آخر 14 نسخة
    try {
        $src = $dump;
        if (is_file($src)) {
            $dests = [];
            $home = getenv('USERPROFILE') ?: (getenv('HOMEDRIVE') . getenv('HOMEPATH'));
            if ($home) $dests[] = $home . DIRECTORY_SEPARATOR . 'payroll_backups' . DIRECTORY_SEPARATOR . 'db';
            if ($home && is_dir($home . DIRECTORY_SEPARATOR . 'OneDrive')) $dests[] = $home . DIRECTORY_SEPARATOR . 'OneDrive' . DIRECTORY_SEPARATOR . 'MSA_Payroll_Backups';
            foreach ($dests as $dir) {
                if (!is_dir($dir) && !@mkdir($dir, 0777, true)) continue;
                $gz = $dir . DIRECTORY_SEPARATOR . 'payroll_online_' . date('Ymd_Hi') . '.sql.gz';
                $in = @fopen($src, 'rb'); $out = @gzopen($gz, 'wb6');
                if ($in && $out) { while (!feof($in)) gzwrite($out, (string)fread($in, 1048576)); }
                if ($in) fclose($in); if ($out) gzclose($out);
                $old = glob($dir . DIRECTORY_SEPARATOR . 'payroll_online_*.sql.gz') ?: []; rsort($old);
                foreach (array_slice($old, 14) as $f) @unlink($f);
                localSyncLog('نسخة احتياطية مضغوطة: ' . $gz);
            }
        }
    } catch (Throwable $e) { localSyncLog('تعذّرت النسخة الثانية: ' . $e->getMessage()); }
    if ($fpNow !== '') { $stF = localSyncState(); $stF['online_fp'] = $fpNow; $stF['last_check'] = time(); localSyncSaveState($stF); }
    // 🔁 بعد السحب: الأساس الجديد للدمج الثلاثي + ترقيم ذاتي بعيد (لا تصادم مفاتيح بين الكمبيوتر والأونلاين)
    try { localSyncBaseRebuild(); } catch (Throwable $e) { localSyncLog('تعذّر بناء أساس الدمج: ' . $e->getMessage()); }
    return $done(true, "طبق الأصل عن الأونلاين: $final جدولاً، $nemp موظفاً، $nsal صفّ رواتب");
}

/* =====================================================================================================================
 * 🔁 المزامنة باتّجاهين (2026-10-18 «لنفترض ما في إنترنت واضطريت اشتغل على الكمبيوتر — بس ترجع الإنترنت لازم الأونلاين يصير متل الكمبيوتر…
 *    وين ما بغيّر يبقى كل شي نفس الشي بالمكانين، وكل شي تلقائي»):
 *    الأساس = بصمات صفوف آخر نسخة مسحوبة (_sync_base). كل 5 دقائق (محلياً): ما تغيّر على الكمبيوتر عن الأساس يُرفع للأونلاين (sync_api)
 *    — إلا ما تغيّر بالمكانين معاً فيبقى الأونلاين ويُسجَّل تعارضاً (_sync_conflicts) ويظهر بلوحة القيادة — ثم تُسحب النسخة الكاملة فيتطابقان.
 *    بلا إنترنت: التعديلات تبقى محفوظة على الكمبيوتر وتُرفع أوّل ما يرجع (لا سحب قبل نجاح الرفع ⇒ لا ضياع).
 * =================================================================================================================== */
function localSyncPdo(): PDO {
    return new PDO('mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4', DB_USER, DB_PASS, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
}
/** الأساس: بصمات كل صفوف الجداول الحقيقية الآن (تُبنى بعد كل سحب) + جدول التعارضات + ترقيم ذاتي بعيد */
function localSyncBaseRebuild(): void {
    require_once __DIR__ . '/sync_common.php';
    $pdo = localSyncPdo(); $s = DB_NAME;
    $pdo->exec("CREATE TABLE IF NOT EXISTS `$s`.`_sync_base` (tbl VARCHAR(64) NOT NULL, pk VARCHAR(191) NOT NULL, h CHAR(32) NOT NULL, PRIMARY KEY (tbl, pk)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TABLE IF NOT EXISTS `$s`.`_sync_conflicts` (id INT AUTO_INCREMENT PRIMARY KEY, tbl VARCHAR(64) NOT NULL, pk VARCHAR(191) NOT NULL, kind VARCHAR(16) NOT NULL, label VARCHAR(255) NULL, row_json MEDIUMTEXT NULL, created_at DATETIME NOT NULL, seen TINYINT NOT NULL DEFAULT 0) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("TRUNCATE TABLE `$s`.`_sync_base`");
    foreach (syncRealTables($pdo, $s) as $t) {
        $m = syncTableMeta($pdo, $s, $t); if (!$m['pk']) continue;
        $pdo->exec("INSERT INTO `$s`.`_sync_base` (tbl, pk, h) SELECT " . $pdo->quote($t) . ", " . syncPkSql($m) . ", " . syncHashSql($m) . " FROM `$s`.`$t`");
        if ($m['auto'] !== '') { // ترقيم ذاتي بعيد عن الأونلاين (+1,000,000) كي لا يتصادم ملف جديد على الكمبيوتر مع ملف جديد أونلاين
            $mx = (int)$pdo->query("SELECT COALESCE(MAX(`{$m['auto']}`), 0) FROM `$s`.`$t`")->fetchColumn();
            try { $pdo->exec("ALTER TABLE `$s`.`$t` AUTO_INCREMENT = " . ($mx + 1000000)); } catch (Throwable $e) {}
        }
    }
    $st = localSyncState(); $st['base_built'] = time(); localSyncSaveState($st);
}
/** ما تغيّر على الكمبيوتر عن الأساس: [table => ['ins'=>[pk], 'upd'=>[pk], 'del'=>[pk], 'base'=>[pk=>h]]] — null إن لا أساس (أوّل مرّة ⇒ يُبنى) */
function localSyncLocalDiff(): ?array {
    require_once __DIR__ . '/sync_common.php';
    $pdo = localSyncPdo(); $s = DB_NAME;
    $has = (bool)$pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = " . $pdo->quote($s) . " AND table_name = '_sync_base'")->fetchColumn();
    if (!$has) { localSyncBaseRebuild(); return null; }
    $diff = [];
    foreach (syncRealTables($pdo, $s) as $t) {
        $m = syncTableMeta($pdo, $s, $t); if (!$m['pk']) continue;
        $cur = syncRowHashes($pdo, $s, $t, $m);
        $st = $pdo->prepare("SELECT pk, h FROM `$s`.`_sync_base` WHERE tbl = ?"); $st->execute([$t]);
        $base = []; foreach ($st->fetchAll() as $r) $base[$r['pk']] = $r['h'];
        $ins = []; $upd = []; $del = [];
        foreach ($cur as $pk => $h) { if ($t === 'settings' && syncSettingsKeyIgnored((string)$pk)) continue; if (!isset($base[$pk])) $ins[] = (string)$pk; elseif ($base[$pk] !== $h) $upd[] = (string)$pk; }
        foreach ($base as $pk => $h) { if ($t === 'settings' && syncSettingsKeyIgnored((string)$pk)) continue; if (!isset($cur[$pk])) $del[] = (string)$pk; }
        if ($ins || $upd || $del) $diff[$t] = ['ins' => $ins, 'upd' => $upd, 'del' => $del, 'base' => array_intersect_key($base, array_flip(array_merge($upd, $del)))];
    }
    return $diff;
}
/** دخول أونلاين بملف كوكي؛ يعيد دالّة طلب أو null */
function localSyncHttp(string $cj): ?callable {
    $site = rtrim((string)ONLINE_SYNC_URL, '/');
    $ch = function (string $url, array $opt = []) use ($cj) {
        $c = curl_init($url);
        curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $cj, CURLOPT_COOKIEFILE => $cj, CURLOPT_FOLLOWLOCATION => false,
                               CURLOPT_TIMEOUT => 120, CURLOPT_SSL_VERIFYPEER => true, CURLOPT_USERAGENT => 'MSA-Payroll-LocalSync'] + $opt);
        $out = curl_exec($c); $code = (int)curl_getinfo($c, CURLINFO_HTTP_CODE); curl_close($c);
        return [$out, $code];
    };
    [$html, $code] = $ch($site . '/login.php');
    if ($html === false || $code !== 200) return null;
    preg_match('/name="csrf" value="([^"]+)"/', (string)$html, $m);
    [, $code] = $ch($site . '/login.php', [CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query(['username' => ONLINE_SYNC_USER, 'password' => ONLINE_SYNC_PASS, 'csrf' => $m[1] ?? ''])]);
    return $code === 302 ? $ch : null;
}
/** رفع تعديلات الكمبيوتر إلى الأونلاين (دمج ثلاثي). يعيد ['ok','pushed','conflicts','msg'] */
function localSyncPush(array $diff): array {
    require_once __DIR__ . '/sync_common.php';
    $site = rtrim((string)ONLINE_SYNC_URL, '/'); $cj = tempnam(sys_get_temp_dir(), 'syncp');
    $ch = localSyncHttp($cj);
    if (!$ch) { @unlink($cj); return ['ok' => false, 'pushed' => 0, 'conflicts' => 0, 'msg' => 'لا اتصال بالأونلاين — التعديلات محفوظة للرفع لاحقاً']; }
    $pdo = localSyncPdo(); $s = DB_NAME; $pushed = 0; $conf = 0; $msgs = [];
    try {
        [$tj, $code] = $ch($site . '/sync_api.php?action=tables'); $tables = json_decode((string)$tj, true);
        if ($code !== 200 || !is_array($tables) || empty($tables['ok'])) { @unlink($cj); return ['ok' => false, 'pushed' => 0, 'conflicts' => 0, 'msg' => 'واجهة المزامنة أونلاين غير متاحة (رمز ' . $code . ')']; }
        foreach ($diff as $t => $d) {
            if (empty($tables['tables'][$t])) { $msgs[] = "$t: غير موجود أونلاين"; continue; }
            $m = syncTableMeta($pdo, $s, $t);
            $pks = array_merge($d['ins'], $d['upd'], $d['del']);
            [$hj, $code] = $ch($site . '/sync_api.php?action=hashes&table=' . rawurlencode($t), [CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query(['pks' => $pks])]);
            $hr = json_decode((string)$hj, true);
            if ($code !== 200 || !is_array($hr) || empty($hr['ok'])) { $msgs[] = "$t: تعذّرت قراءة بصمات الأونلاين"; continue; }
            $online = (array)($hr['hashes'] ?? []);
            $conflict = function (string $pk, string $kind) use ($pdo, $s, $t, $m, &$conf) {
                $label = $t . ' #' . str_replace(chr(31), '/', $pk);
                if ($t === 'employees') { $r = syncRowsByPk($pdo, $s, $t, $m, [$pk]); $r = reset($r); if ($r) $label = trim(($r['first_name_ar'] ?? '') . ' ' . ($r['last_name_ar'] ?? '')) ?: $label; }
                $rows = syncRowsByPk($pdo, $s, $t, $m, [$pk]);
                $pdo->prepare("INSERT INTO `$s`.`_sync_conflicts` (tbl, pk, kind, label, row_json, created_at) VALUES (?,?,?,?,?,NOW())")->execute([$t, $pk, $kind, $label, json_encode(reset($rows) ?: null, JSON_UNESCAPED_UNICODE), ]);
                $conf++;
            };
            // 🧷 (2026-11-10) الخطّة بدالّة نقيّة: الأونلاين كما كان ⇒ نرفع · مطابق لما عندنا أصلاً ⇒ لا رفع ولا تعارض (يُحدَّث الأساس فقط) · تغيّر هناك ⇒ تعارض
            $cur = syncRowHashes($pdo, $s, $t, $m, $pks);
            $pp = localSyncPushPlan($d, $online, $cur);
            $upPks = $pp['up']; $delPks = $pp['del'];
            foreach ($pp['conf'] as [$cpk, $ckind]) $conflict($cpk, $ckind);
            $rows = $upPks ? syncRowsByPk($pdo, $s, $t, $m, $upPks) : [];
            $ups = array_values($rows); $dels = array_map(fn($pk) => explode(chr(31), $pk), $delPks);
            $chunksU = array_chunk($ups, 400); $chunksD = array_chunk($dels, 400);
            $nb = max(count($chunksU), count($chunksD));
            for ($i = 0; $i < $nb; $i++) {
                $body = json_encode(['table' => $t, 'upserts' => $chunksU[$i] ?? [], 'deletes' => $chunksD[$i] ?? []], JSON_UNESCAPED_UNICODE);
                [$aj, $code] = $ch($site . '/sync_api.php?action=apply', [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_HTTPHEADER => ['Content-Type: application/json']]);
                $ar = json_decode((string)$aj, true);
                if ($code !== 200 || !is_array($ar) || empty($ar['ok'])) { $msgs[] = "$t: فشل الرفع (" . (is_array($ar) ? ($ar['msg'] ?? $code) : $code) . ')'; @unlink($cj); return ['ok' => false, 'pushed' => $pushed, 'conflicts' => $conf, 'msg' => implode(' · ', $msgs)]; }
                $pushed += (int)($ar['ins'] ?? 0) + (int)($ar['del'] ?? 0);
            }
            // 🧷 (2026-11-10 تعارضات وهمية: 6 أسعار صرف رُفعت 19:49 ثمّ عُدّت «جديدة» كل دورة وظهرت «تعارضاً» لأنّ الأساس لم يتحدّث إلا بالسحب الكامل)
            //    بعد نجاح الرفع يصير الأساس = ما رُفع (وما كان مطابقاً، وما حُذف) فلا يُعاد رفعه ولا يُعدّ تعارضاً بالدورة التالية
            localSyncBaseRefreshRows($pdo, $s, $t, $m, array_merge($upPks, $delPks, $pp['same']));
            $msgs[] = "$t: " . count($upPks) . '↑ ' . count($delPks) . '🗑' . ($pp['same'] ? ' ' . count($pp['same']) . '=' : '');
        }
    } catch (Throwable $e) { @unlink($cj); return ['ok' => false, 'pushed' => $pushed, 'conflicts' => $conf, 'msg' => 'خطأ بالرفع: ' . mb_substr($e->getMessage(), 0, 200)]; }
    @unlink($cj);
    localSyncLog("رُفعت تعديلات الكمبيوتر: $pushed صفّاً، تعارضات $conf — " . implode(' · ', $msgs));
    return ['ok' => true, 'pushed' => $pushed, 'conflicts' => $conf, 'msg' => "رُفع $pushed صفّاً" . ($conf ? "، تعارضات $conf (بقي الأونلاين)" : '')];
}
/** 🧷 (2026-11-10) خطّة رفع جدول واحد — دالّة نقيّة للفحص. $d = ['ins','upd','del','base'] من localSyncLocalDiff · $online بصمات الأونلاين للمفاتيح المعنيّة · $cur بصمات الكمبيوتر الحالية.
 *  up = يُرفع · del = يُحذف أونلاين · same = مطابق للأونلاين أصلاً أو محذوف هناك أصلاً (يُحدَّث الأساس فقط، لا رفع ولا تعارض) · conf = [[pk, kind]] تغيّر بالمكانين (الأونلاين يبقى) */
function localSyncPushPlan(array $d, array $online, array $cur): array {
    $up = []; $del = []; $same = []; $conf = [];
    foreach ((array)($d['upd'] ?? []) as $pk) {
        $o = $online[$pk] ?? null;
        if ($o === ($d['base'][$pk] ?? '')) $up[] = (string)$pk;                          // الأونلاين كما كان ⇒ نرفع
        elseif ($o !== null && $o === ($cur[$pk] ?? null)) $same[] = (string)$pk;         // الأونلاين صار مثل عندنا (رُفع سابقاً) ⇒ أساس فقط
        else $conf[] = [(string)$pk, 'upd'];
    }
    foreach ((array)($d['ins'] ?? []) as $pk) {
        if (!isset($online[$pk])) $up[] = (string)$pk;
        elseif ($online[$pk] === ($cur[$pk] ?? null)) $same[] = (string)$pk;             // موجود أونلاين بنفس البصمة (رُفع بدورة سابقة) ⇒ ليس تعارضاً
        else $conf[] = [(string)$pk, 'ins'];
    }
    foreach ((array)($d['del'] ?? []) as $pk) {
        if (!isset($online[$pk])) { $same[] = (string)$pk; continue; }                    // محذوف أونلاين أصلاً ⇒ يُشال من الأساس فقط
        if ($online[$pk] === ($d['base'][$pk] ?? '')) $del[] = (string)$pk; else $conf[] = [(string)$pk, 'del'];
    }
    return ['up' => $up, 'del' => $del, 'same' => $same, 'conf' => $conf];
}
/** 🧷 (2026-11-10) تحديث أساس الدمج لمفاتيح محدّدة بعد رفعها: بصمتها الحالية على الكمبيوتر (والمحذوف محلياً يُشال من الأساس) */
function localSyncBaseRefreshRows(PDO $pdo, string $s, string $t, array $m, array $pks): void {
    $pks = array_values(array_unique(array_map('strval', $pks))); if (!$pks || empty($m['pk'])) return;
    $has = (bool)$pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = " . $pdo->quote($s) . " AND table_name = '_sync_base'")->fetchColumn();
    if (!$has) return;
    foreach (array_chunk($pks, 300) as $chunk) {
        $ph = implode(',', array_fill(0, count($chunk), '?'));
        $pdo->prepare("DELETE FROM `$s`.`_sync_base` WHERE tbl = ? AND pk IN ($ph)")->execute(array_merge([$t], $chunk));
        $pdo->prepare("INSERT INTO `$s`.`_sync_base` (tbl, pk, h) SELECT " . $pdo->quote($t) . ", " . syncPkSql($m) . ", " . syncHashSql($m) . " FROM `$s`.`$t` WHERE " . syncPkSql($m) . " IN ($ph)")->execute($chunk);
    }
}
/** الدورة الكاملة: رفع ما تغيّر على الكمبيوتر (إن وُجد) ثم سحب إن لزم (دوري/تغيّر الأونلاين/بعد الرفع). لا سحب قبل نجاح الرفع. */
/** ⏸️ إيقاف مؤقّت للرفع: فحص الانحدار (tools/regression_check.php) يعدّل القاعدة المحلية مؤقّتاً — ممنوع رفع تلك التغييرات للأونلاين؛ الملف يبلى بعد ساعتين */
function localSyncPaused(): bool { $f = dirname(__DIR__) . '/tmp/local_sync_pause'; return is_file($f) && time() - (int)@filemtime($f) < 7200; }
function localSyncCycle(bool $force = false): array {
    $st = localSyncState();
    if (!empty($st['lock']) && time() - (int)$st['lock'] < 1800) return ['ok' => false, 'msg' => 'مزامنة جارية'];
    // 🔒 (2026-10-21 سيرفر المدرسة: ثلاث دورات تداخلت لأنّ الفحص/البصمات أبطأ من 5 دقائق) قفل للدورة كلّها، لا للسحب فقط — 30 دقيقة كحدّ
    if (!empty($st['cycle_lock']) && time() - (int)$st['cycle_lock'] < 1800) return ['ok' => false, 'msg' => 'مزامنة جارية'];
    if (localSyncPaused()) return ['ok' => true, 'msg' => 'paused (regression)'];
    $st['last_check'] = time(); $st['cycle_lock'] = time(); localSyncSaveState($st);
    try { return localSyncCycleInner($force); }
    finally { $st = localSyncState(); unset($st['cycle_lock']); localSyncSaveState($st); }
}
function localSyncCycleInner(bool $force): array {
    $st = localSyncState();
    try { $diff = localSyncLocalDiff(); } catch (Throwable $e) { localSyncLog('تعذّر فحص تعديلات الكمبيوتر: ' . $e->getMessage()); $diff = []; }
    $hasLocal = is_array($diff) && count($diff) > 0;
    if (!$hasLocal && !empty($st['pending_push'])) { $st = localSyncState(); $st['pending_push'] = 0; localSyncSaveState($st); }   // لا تعديلات معلّقة بعد الآن
    // 🚫 (2026-12-04) «نسختان فقط تتبادلان: الأونلاين + سيرفر المدرسة»: نسخة بـONLINE_SYNC_NO_PUSH (كمبيوتر المدير) تأخذ ولا تعطي —
    //    ما كُتب عليها لا يُرفع أبداً؛ تُعاد طبق الأصل عن الأونلاين بسحب كامل (فلا تضارب ممكناً منها).
    if ($hasLocal && defined('ONLINE_SYNC_NO_PUSH') && ONLINE_SYNC_NO_PUSH) {
        $st = localSyncState(); $st['pending_push'] = 0; $st['last_push_msg'] = 'no push (backup copy)'; localSyncSaveState($st);
        localSyncLog('🚫 نسخة حفظ: ' . count($diff) . ' جدولاً فيه تعديل محلي — لا يُرفع، تُعاد النسخة طبق الأصل عن الأونلاين');
        return localSyncRun();
    }
    if ($hasLocal) {
        $p = localSyncPush($diff);
        $st = localSyncState(); $st['pending_push'] = $p['ok'] ? 0 : 1; $st['last_push_msg'] = $p['msg']; if ($p['ok']) $st['last_push_ok'] = time(); localSyncSaveState($st);
        if (!$p['ok']) { localSyncLog('⏳ ' . $p['msg']); return ['ok' => false, 'msg' => $p['msg']]; }
    }
    if ($force || localSyncDue()) {   // دوري/يدوي ⇒ النسخة الكاملة (شبكة أمان + نسخة مضغوطة)
        $r = localSyncRun();
        if ($hasLocal && !empty($r['ok'])) $r['msg'] = ($p['msg'] ?? '') . ' ⇒ ' . $r['msg'];
        return $r;
    }
    if ($hasLocal || localSyncOnlineChanged()) {   // ⚡ (2026-10-21) تغيّر ⇒ سحب جزئي (الصفوف المختلفة فقط)، وإن تعذّر ⇒ الكامل
        $r = localSyncPullIncremental();
        if (!empty($r['fallback'])) { localSyncLog('⤵ سحب كامل بدل الجزئي: ' . $r['msg']); $r = localSyncRun(); }
        if ($hasLocal && !empty($r['ok'])) $r['msg'] = ($p['msg'] ?? '') . ' ⇒ ' . $r['msg'];
        return $r;
    }
    return ['ok' => true, 'msg' => 'no change'];
}

/* ⚡ (2026-10-21 «2» — سيرفر المدرسة: قرصه بطيء فالسحب الكامل 47MB يأخذ 5 دقائق ويبطّئ الصفحات) السحب الجزئي:
 *    بصمات كل صفّ أونلاين (sync_api hashes) مقابل بصماتنا ⇒ نجلب الصفوف المختلفة/الناقصة فقط (sync_api rows) ونطبّقها بنسخة احتياطية
 *    (syncApplyChanges) ونحذف ما حُذف أونلاين، ونحدّث الأساس للجداول المتأثّرة. أي اختلاف ببنية الجداول أو حذف جماعي أو واجهة
 *    rows غير منشورة أونلاين ⇒ fallback = السحب الكامل كما كان. السحب الكامل الدوري (ONLINE_SYNC_HOURS) يبقى شبكة أمان + نسخة مضغوطة. */
/** خطّة جدول واحد (دالّة نقيّة للفحص): ['up' => مفاتيح تُجلب من الأونلاين (ناقصة/مختلفة), 'del' => مفاتيح تُحذف محلياً (غير موجودة أونلاين)]
 *  🧷 (2026-11-04 «أوقات بيوصل أوقات ما بيوصل» — إيميل خرج 14:41:12 بين رفع 14:41:07 وسحب 14:41:24 فحُذف صفّه من سجلّ الإيميلات):
 *     مع $base (بصمات الأساس) ما كُتب على الكمبيوتر بعد الرفع وقبل السحب ليس «محذوفاً أونلاين»: صفّ جديد ليس بالأساس يبقى ويُرفع بالدورة التالية،
 *     وصفّ عُدّل محلياً (بصمته ≠ الأساس) والأونلاين كما الأساس يبقى المحلي. ما تغيّر بالمكانين = تعارض كما كان (الأونلاين يبقى). */
function localSyncPlan(array $local, array $online, string $table = '', ?array $base = null): array {
    $up = []; $del = [];
    foreach ($online as $pk => $h) {
        if ($table === 'settings' && syncSettingsKeyIgnored((string)$pk)) continue;
        if (!isset($local[$pk]) || $local[$pk] !== $h) {
            if ($base !== null && isset($local[$pk], $base[$pk]) && $local[$pk] !== $base[$pk] && $h === $base[$pk]) continue;   // عُدّل محلياً بعد الرفع والأونلاين كما كان ⇒ المحلي يبقى
            $up[] = (string)$pk;
        }
    }
    foreach ($local as $pk => $h) {
        if ($table === 'settings' && syncSettingsKeyIgnored((string)$pk)) continue;
        if (!isset($online[$pk])) {
            if ($base !== null && !isset($base[$pk])) continue;   // جديد محلياً وليس بالأساس ⇒ لم يُحذف أونلاين، كُتب بعد الرفع ⇒ يبقى ويُرفع
            $del[] = (string)$pk;
        }
    }
    return ['up' => $up, 'del' => $del];
}
/** 🧷 بعد السحب الكامل (القاعدة القديمة صارت prev): إرجاع ما كُتب على الكمبيوتر بين الرفع والسحب — الجديد ليس بأساس prev ولا بالقاعدة الجديدة،
 *  والمعدَّل بصمته ≠ أساسه والقاعدة الجديدة (الأونلاين) كما الأساس. ما تغيّر بالمكانين يبقى الأونلاين. بنية مختلفة ⇒ الجدول لا يُلمس. يعيد عدد الصفوف المُعادة. */
function localSyncRescueLocalChanges(PDO $pdo, string $prev, string $new): int {
    require_once __DIR__ . '/sync_common.php';
    $hasBase = (bool)$pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = " . $pdo->quote($prev) . " AND table_name = '_sync_base'")->fetchColumn();
    if (!$hasBase) return 0;
    $n = 0; $newTabs = syncRealTables($pdo, $new);
    foreach (syncRealTables($pdo, $prev) as $t) {
        if (!in_array($t, $newTabs, true)) continue;
        try {
            $mp = syncTableMeta($pdo, $prev, $t); $mn = syncTableMeta($pdo, $new, $t);
            if (!$mp['pk'] || $mp['cols'] !== $mn['cols'] || $mp['pk'] !== $mn['pk']) continue;
            $st = $pdo->prepare("SELECT pk, h FROM `$prev`.`_sync_base` WHERE tbl = ?"); $st->execute([$t]);
            $base = []; foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) $base[$r['pk']] = $r['h'];
            $cand = [];
            foreach (syncRowHashes($pdo, $prev, $t, $mp) as $pk => $h) { if ($t === 'settings' && syncSettingsKeyIgnored((string)$pk)) continue; if (!isset($base[$pk]) || $base[$pk] !== $h) $cand[(string)$pk] = $h; }
            if (!$cand) continue;
            $newH = syncRowHashes($pdo, $new, $t, $mn, array_keys($cand));
            $take = [];
            foreach ($cand as $pk => $h) {
                if (!isset($base[$pk])) { if (!isset($newH[$pk])) $take[] = $pk; }        // جديد محلياً وليس أونلاين ⇒ يرجع
                elseif (($newH[$pk] ?? null) === $base[$pk]) $take[] = $pk;            // معدَّل محلياً والأونلاين كما الأساس ⇒ المحلي يبقى
            }
            if (!$take) continue;
            $r = syncApplyChanges($pdo, $new, $t, $mn, array_values(syncRowsByPk($pdo, $prev, $t, $mp, $take)), []);
            if (!empty($r['ok'])) { $n += (int)$r['ins']; localSyncLog("🧷 $t: " . (int)$r['ins'] . " صفّاً كُتبت على الكمبيوتر أثناء السحب أُعيدت (تُرفع بالدورة التالية)"); }
            else localSyncLog("تعذّر إرجاع تعديلات $t: " . (string)($r['msg'] ?? ''));
        } catch (Throwable $e) { localSyncLog("تعذّر إرجاع تعديلات $t: " . $e->getMessage()); }
    }
    return $n;
}
function localSyncPullIncremental(): array {
    require_once __DIR__ . '/sync_common.php';
    $fb = fn(string $why) => ['ok' => false, 'fallback' => true, 'msg' => $why];
    $site = rtrim((string)ONLINE_SYNC_URL, '/'); $cj = tempnam(sys_get_temp_dir(), 'synci');
    $ch = localSyncHttp($cj);
    if (!$ch) { @unlink($cj); return ['ok' => false, 'msg' => 'لا اتصال بالأونلاين']; }
    $st = localSyncState(); $st['lock'] = time(); $st['last_try'] = time(); localSyncSaveState($st);
    $end = function (array $r) use ($cj): array { @unlink($cj); $st = localSyncState(); unset($st['lock']); if (!empty($r['ok'])) $st['last_ok'] = time(); $st['last_msg'] = (string)$r['msg']; localSyncSaveState($st); return $r; };
    @set_time_limit(0); @ignore_user_abort(true);
    try {
        $pdo = localSyncPdo(); $s = DB_NAME;
        [$tj, $code] = $ch($site . '/sync_api.php?action=tables'); $T = json_decode((string)$tj, true);
        if ($code !== 200 || !is_array($T) || empty($T['ok']) || empty($T['tables'])) return $end($fb('واجهة المزامنة غير متاحة (' . $code . ')'));
        $fp = (string)($T['fp'] ?? '');
        $localTabs = syncRealTables($pdo, $s);
        foreach ($T['tables'] as $t => $info) {
            if (!in_array($t, $localTabs, true)) return $end($fb("جدول جديد أونلاين: $t"));
            $m = syncTableMeta($pdo, $s, $t);
            if ($m['cols'] !== array_values((array)$info['cols']) || $m['pk'] !== array_values((array)$info['pk'])) return $end($fb("بنية مختلفة: $t"));
        }
        foreach ($localTabs as $t) if (!isset($T['tables'][$t])) return $end($fb("جدول غير موجود أونلاين: $t"));
        $nUp = 0; $nDel = 0; $parts = [];
        $hasBase = (bool)$pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = " . $pdo->quote($s) . " AND table_name = '_sync_base'")->fetchColumn();
        $baseSt = $hasBase ? $pdo->prepare("SELECT pk, h FROM `$s`.`_sync_base` WHERE tbl = ?") : null;
        foreach ($T['tables'] as $t => $info) {
            $m = syncTableMeta($pdo, $s, $t); if (!$m['pk']) continue;
            [$hj, $code] = $ch($site . '/sync_api.php?action=hashes&table=' . rawurlencode($t)); $hr = json_decode((string)$hj, true);
            if ($code !== 200 || !is_array($hr) || empty($hr['ok'])) return $end(['ok' => false, 'msg' => "$t: تعذّرت قراءة بصمات الأونلاين ($code)"]);
            $base = null;   // 🧷 (2026-11-04) الأساس: ما كُتب على الكمبيوتر بعد الرفع وقبل هذا السحب لا يُحذف ولا يُدهَس
            if ($baseSt) { $baseSt->execute([$t]); $base = []; foreach ($baseSt->fetchAll(PDO::FETCH_ASSOC) as $br) $base[$br['pk']] = $br['h']; }
            $plan = localSyncPlan(syncRowHashes($pdo, $s, $t, $m), (array)($hr['hashes'] ?? []), $t, $base);
            if (!$plan['up'] && !$plan['del']) continue;
            $nLoc = (int)$pdo->query("SELECT COUNT(*) FROM `$s`.`$t`")->fetchColumn();
            if ($plan['del'] && $nLoc > 0 && count($plan['del']) > max(50, (int)($nLoc * 0.2))) return $end($fb("$t: حذف جماعي (" . count($plan['del']) . " من $nLoc)"));
            $rows = [];
            foreach (array_chunk($plan['up'], 300) as $chunk) {
                [$rj, $code] = $ch($site . '/sync_api.php?action=rows&table=' . rawurlencode($t), [CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query(['pks' => $chunk])]);
                $rr = json_decode((string)$rj, true);
                if (is_array($rr) && ($rr['msg'] ?? '') === 'bad action') return $end($fb('واجهة rows غير منشورة أونلاين بعد'));   // الأونلاين القديم يردّ 200 + bad action
                if ($code !== 200 || !is_array($rr) || empty($rr['ok'])) return $end(['ok' => false, 'msg' => "$t: تعذّر جلب الصفوف ($code)"]);
                foreach ((array)$rr['rows'] as $pk => $row) $rows[(string)$pk] = $row;
            }
            if (count($rows) !== count($plan['up'])) return $end($fb("$t: صفوف ناقصة من الأونلاين (" . count($rows) . '/' . count($plan['up']) . ')'));
            $cu = array_chunk(array_values($rows), 500); $cd = array_chunk(array_map(fn($pk) => explode(chr(31), $pk), $plan['del']), 500);
            for ($i = 0, $nb = max(count($cu), count($cd)); $i < $nb; $i++) {
                $ar = syncApplyChanges($pdo, $s, $t, $m, $cu[$i] ?? [], $cd[$i] ?? []);
                if (empty($ar['ok'])) return $end(['ok' => false, 'msg' => "$t: فشل التطبيق — " . ($ar['msg'] ?? '')]);
            }
            localSyncBaseRefreshTable($pdo, $s, $t, $m);
            $nUp += count($plan['up']); $nDel += count($plan['del']); $parts[] = "$t: " . count($plan['up']) . '↓ ' . count($plan['del']) . '🗑';
        }
        localSyncBkPrune($pdo, $s);
        if ($fp !== '') { $st = localSyncState(); $st['online_fp'] = $fp; $st['last_check'] = time(); localSyncSaveState($st); }
        $msg = ($nUp + $nDel) ? "سحب جزئي: $nUp صفّاً جُدّد و$nDel حُذف — " . implode(' · ', $parts) : 'سحب جزئي: لا فرق';
        localSyncLog('⚡ ' . $msg);
        return $end(['ok' => true, 'msg' => $msg, 'up' => $nUp, 'del' => $nDel]);
    } catch (Throwable $e) { return $end(['ok' => false, 'msg' => 'خطأ بالسحب الجزئي: ' . mb_substr($e->getMessage(), 0, 200)]); }
}
/** تحديث أساس الدمج لجدول واحد (بعد سحب جزئي) — إن كان الأساس موجوداً؛ وإلا يُبنى كاملاً بالدورة التالية */
function localSyncBaseRefreshTable(PDO $pdo, string $s, string $t, array $m): void {
    $has = (bool)$pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = " . $pdo->quote($s) . " AND table_name = '_sync_base'")->fetchColumn();
    if (!$has) return;
    $pdo->prepare("DELETE FROM `$s`.`_sync_base` WHERE tbl = ?")->execute([$t]);
    $pdo->exec("INSERT INTO `$s`.`_sync_base` (tbl, pk, h) SELECT " . $pdo->quote($t) . ", " . syncPkSql($m) . ", " . syncHashSql($m) . " FROM `$s`.`$t`");
}
/** النسخ الاحتياطية المحلية للصفوف (_sync_bk_…) أقدم من 7 أيام تُحذف حتى لا تتراكم */
function localSyncBkPrune(PDO $pdo, string $s): void {
    try {
        foreach ($pdo->query("SELECT table_name FROM information_schema.tables WHERE table_schema = " . $pdo->quote($s) . " AND table_name LIKE '\\_sync\\_bk\\_%'")->fetchAll(PDO::FETCH_COLUMN) as $bk) {
            if (preg_match('/_(\d{8})_\d{6}$/', (string)$bk, $mm) && (int)$mm[1] < (int)date('Ymd', time() - 7 * 86400)) $pdo->exec("DROP TABLE IF EXISTS `$s`.`$bk`");
        }
    } catch (Throwable $e) {}
}
/** عدد التعارضات غير المقروءة + أحدثها (للوحة القيادة) */
function localSyncConflicts(int $limit = 10): array {
    try { $pdo = localSyncPdo(); $s = DB_NAME;
        $has = (bool)$pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = " . $pdo->quote($s) . " AND table_name = '_sync_conflicts'")->fetchColumn();
        if (!$has) return ['n' => 0, 'rows' => []];
        $n = (int)$pdo->query("SELECT COUNT(*) FROM `$s`.`_sync_conflicts` WHERE seen = 0")->fetchColumn();
        $rows = $n ? $pdo->query("SELECT id, tbl, pk, kind, label, created_at FROM `$s`.`_sync_conflicts` WHERE seen = 0 ORDER BY id DESC LIMIT $limit")->fetchAll() : [];
        return ['n' => $n, 'rows' => $rows];
    } catch (Throwable $e) { return ['n' => 0, 'rows' => []]; }
}

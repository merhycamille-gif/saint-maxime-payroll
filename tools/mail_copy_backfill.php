<?php
/**
 * 🗂️ (2026-12-01 «إذا عملتها هلّق بقدر شوف اللي انبعت؟») استرجاع نسخ الرسائل الأقدم من بدء حفظ النسخ:
 * لكل رسالة بالسجلّ بلا نسخة ومعها ملفّ ⇒ msaMailCopyRebuild (الملفّ المشارَك على الموقع uploads/share، وإلا مرفقات خدمة الإرسال ما دامت تحفظها).
 * يُشغَّل على الموقع (حيث الملفّات المشارَكة):  php tools/mail_copy_backfill.php [--dry]
 * آمن للإعادة: ما له نسخة يُتخطّى. الرسائل بلا ملفّ (دخول/كلمات سرّ) لا تُسترجَع.
 */
if (php_sapi_name() !== 'cli') { http_response_code(403); die('CLI only'); }
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/mailer.php';
$dry = in_array('--dry', $argv, true);
ensureMailLogTable(); $db = getDB();
$rows = $db->query("SELECT * FROM mail_log WHERE copy_n IS NULL AND status <> 'failed' ORDER BY created_at")->fetchAll(PDO::FETCH_ASSOC);
$ok = 0; $no = 0; $skip = 0;
foreach ($rows as $r) {
    if ((string)$r['share_token'] === '' && trim((string)$r['file_name']) === '') { $skip++; continue; }
    if ($dry) { echo "would try  {$r['created_at']}  {$r['file_name']}\n"; continue; }
    $done = msaMailCopyRebuild($r);
    $m = $done ? msaMailCopyMeta((string)$r['id']) : null;
    echo ($done ? 'OK  ' : 'NO  ') . $r['created_at'] . '  ' . ($m ? count($m['files']) . ' file(s), body ' . strlen((string)$m['body']) . 'b' : '-') . '  ' . mb_substr((string)$r['file_name'], 0, 60) . "\n";
    $done ? $ok++ : $no++;
}
echo "\n" . count($rows) . " without copy: recovered $ok, not recoverable $no, skipped (no file) $skip\n";

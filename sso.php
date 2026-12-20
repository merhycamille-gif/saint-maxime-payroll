<?php
/**
 * 🏛️🔑 (2026-12-20 «الدخول الواحد») الدخول من بلاتفورم المدرسة (csmm.edu.lb/my) بلا كلمة سرّ ثانية.
 *  البلاتفورم يوقّع رمزاً (HMAC-SHA256) بمفتاح محفوظ على السيرفر خارج مجلّدات الويب (/var/www/csm/sso/sso.json):
 *  الرمز يحمل اسم البرنامج + اسم الحساب + الوقت + رقماً لمرّة واحدة؛ صالح 60 ثانية ويُستعمل مرّة واحدة فقط.
 *  أيّ رمز ناقص/قديم/مستعمل/مزوّر، أو مفتاح غير موجود (نسخة المدرسة) ⇒ صفحة الدخول العادية. لا يغيّر شيئاً بالدخول العادي.
 */
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';

function sso_jeton_lire(string $j, string $app): ?string {
    $f = '/var/www/csm/sso/sso.json'; if (!is_readable($f)) return null;
    $c = json_decode((string)file_get_contents($f), true); $k = (string)($c['cle'] ?? ''); if (strlen($k) < 32) return null;
    $x = explode('.', $j); if (count($x) !== 2) return null;
    if (!hash_equals(hash_hmac('sha256', $x[0], $k), $x[1])) return null;
    $d = json_decode((string)base64_decode(strtr($x[0], '-_', '+/')), true); if (!is_array($d)) return null;
    if (($d['a'] ?? '') !== $app || abs(time() - (int)($d['t'] ?? 0)) > 60) return null;
    $n = (string)($d['n'] ?? ''); if (!preg_match('/^[a-f0-9]{32}$/', $n)) return null;
    $dir = dirname($f) . '/n'; foreach (glob($dir . '/*') ?: [] as $o) if (@filemtime($o) < time() - 600) @unlink($o);
    $h = @fopen($dir . '/' . $n, 'x'); if (!$h) return null; fclose($h);   // مرّة واحدة: الملفّ موجود ⇒ الرمز مستعمل
    $u = (string)($d['u'] ?? ''); return $u !== '' ? $u : null;
}

header('Referrer-Policy: no-referrer'); header('Cache-Control: no-store');
$nom = sso_jeton_lire((string)($_GET['j'] ?? ''), 'paie');
$user = null;
if ($nom !== null) { $st = getDB()->prepare("SELECT * FROM users WHERE username = ? AND is_active = 1"); $st->execute([$nom]); $user = $st->fetch() ?: null; }
// البلاتفورم لمدرسة مكسيموس وحدها («حسابات المدارس التانيين ما بدي ياهون جوات البلاتفورم»): حساب كل المدارس لا يدخل من هنا أبداً
if (!$user || $user['role'] === 'superadmin' || empty($user['school_id'])) { header('Location: ' . BASE_URL . 'login.php'); exit; }

// نفس خطوات login.php عند نجاح الدخول
$_SESSION = [];
session_regenerate_id(true);
$_SESSION['user_id'] = $user['id'];
$_SESSION['username'] = $user['username'];
$_SESSION['full_name'] = $user['full_name'];
$_SESSION['role'] = $user['role'];
$_SESSION['school_id'] = $user['school_id'];
$_SESSION['active_school_id'] = ($user['role'] === 'superadmin') ? 0 : (int)$user['school_id'];
$_SESSION['lang'] = 'fr';
getDB()->prepare("UPDATE users SET last_login = NOW() WHERE id = ?")->execute([$user['id']]);
header('Location: ' . BASE_URL . 'index.php');
exit;

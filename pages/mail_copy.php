<?php
/**
 * 🗂️ (2026-12-01 «كيف بشوف الرسالة اللي انبعتت بوقتها، لأنّي بكون غيّرت بالبرنامج، إذا بدّي ارجع شوفها هونيك بالبرنامج»)
 * نسخة الرسالة كما أُرسلت بالحرف: النصّ + كل ملفّ خرج معها — محفوظة لحظة الإرسال (includes/mailer.php: msaMailCopyStore)، فتغيير الداتا بعدها لا يمسّها.
 *   ?id=<رقم السجلّ>            ⇒ صفحة العرض (المعلومات + النصّ + الملفّات + معاينة الـPDF)
 *   ?id=…&f=<n>[&dl=1]          ⇒ الملفّ نفسه (عرض بالمتصفّح، أو تنزيل)
 *   ?id=…&pack=1                ⇒ JSON: النسخة كاملة — تسحبها نسخة الكمبيوتر من الموقع (الموقع يبني القديمة من الملفّ المشارَك/خدمة الإرسال)
 *   ?put=1 (POST JSON)          ⇒ نسخة الكمبيوتر تدفع نسخة رسالة أُرسلت منها — على الموقع فقط
 * للمدير فقط (كما سجلّ الإيميلات)، وضمن المدارس المختارة من الأعلى.
 */
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/mailer.php';
requireLogin();
$isApi = isset($_GET['pack']) || isset($_GET['put']);
if (!isAdmin()) {
    if ($isApi) { http_response_code(401); header('Content-Type: application/json; charset=utf-8'); echo json_encode(['ok' => false, 'err' => 'login']); exit; }
    $_SESSION['flash_error'] = 'صلاحية المدير فقط'; header('Location: ' . BASE_URL . 'index.php'); exit;
}
ensureMailLogTable();
$db = getDB();

/* ── نسخة الكمبيوتر تدفع نسخة إلى الموقع ── */
if (isset($_GET['put'])) {
    header('Content-Type: application/json; charset=utf-8');
    session_write_close();
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); echo json_encode(['ok' => false, 'err' => 'POST only']); exit; }
    if (!msaIsOnlineHost()) { echo json_encode(['ok' => false, 'err' => 'هذه النسخة ليست الموقع'], JSON_UNESCAPED_UNICODE); exit; }
    $raw = (string)file_get_contents('php://input');
    if (strlen($raw) > 60 * 1024 * 1024) { echo json_encode(['ok' => false, 'err' => 'النسخة أكبر من 60MB'], JSON_UNESCAPED_UNICODE); exit; }
    $pack = json_decode($raw, true);
    echo json_encode(['ok' => is_array($pack) && msaMailCopyUnpack($pack)]);
    exit;
}

$id = msaMailCopyId((string)($_GET['id'] ?? ''));
$row = null;
if ($id !== '') { $st = $db->prepare("SELECT * FROM mail_log WHERE id = ?"); $st->execute([$id]); $row = $st->fetch(PDO::FETCH_ASSOC) ?: null; }

/* ── الموقع يسلّم النسخة كاملة لنسخة الكمبيوتر ── */
if (isset($_GET['pack'])) {
    header('Content-Type: application/json; charset=utf-8');
    session_write_close();
    @set_time_limit(180);
    $pack = ($row && (msaMailCopyMeta($id) || msaMailCopyRebuild($row))) ? msaMailCopyPack($id) : null;
    echo json_encode($pack ? ['ok' => true, 'pack' => $pack] : ['ok' => false], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

// 🏫 السجلّ يتبع المدارس المختارة من الأعلى — والنسخة مثله
$sel = array_map('intval', (array)activeSchoolIds());
if ($row && $row['school_id'] !== null && $sel && !in_array((int)$row['school_id'], $sel, true)) $row = null;
if (!$row) { $_SESSION['flash_error'] = 'الرسالة غير موجودة بالسجلّ / Message introuvable'; header('Location: ' . BASE_URL . 'pages/mail_log.php'); exit; }

$meta = msaMailCopyMeta($id);
if (!$meta) {   // ليست هنا ⇒ نسأل الموقع/خدمة الإرسال (قد يطول) — الجلسة تُفلَت أثناءها كي لا يعلّق تنقّل المستخدم، ثم تُعاد للهيدر
    session_write_close(); @set_time_limit(180);
    $meta = msaMailCopyGet($row);
    if (!isset($_GET['f']) && session_status() !== PHP_SESSION_ACTIVE) @session_start();
}
if (isset($_GET['f'])) session_write_close();

/* ── الملفّ نفسه ── */
if (isset($_GET['f'])) {
    $x = $meta ? msaMailCopyFile($id, (int)$_GET['f']) : null;
    if (!$x) { http_response_code(404); header('Content-Type: text/plain; charset=utf-8'); echo 'الملفّ غير موجود / Fichier introuvable'; exit; }
    [$path, $name, $mime, $size] = $x;
    $inline = empty($_GET['dl']) && in_array($mime, ['application/pdf', 'image/png', 'image/jpeg'], true);
    header('Content-Type: ' . ($inline ? $mime : 'application/octet-stream'));
    header('Content-Length: ' . $size);
    header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . preg_replace('/[^A-Za-z0-9_.\-]+/', '_', $name) . '"; filename*=UTF-8\'\'' . rawurlencode($name));
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, max-age=0');
    while (ob_get_level()) @ob_end_clean();
    readfile($path);
    exit;
}

$currentPage = 'mail_log';
$pageTitle = 'نسخة الرسالة المرسَلة / Copie du message envoyé';
[$stLbl, $stBg, $stFg] = msaMailStatusLabel((string)$row['status']);
$isWa = (string)$row['via'] === 'whatsapp';
$self = BASE_URL . 'pages/mail_copy.php?id=' . rawurlencode($id);
$firstPdf = null;
foreach (($meta['files'] ?? []) as $i => $f) if ((string)($f['mime'] ?? '') === 'application/pdf') { $firstPdf = $i; break; }
include __DIR__ . '/../includes/header.php';
?>
<div class="card">
    <div class="card-header"><h3>
        <span dir="ltr"><i class="fas fa-envelope-open-text"></i> Copie du message envoyé</span>
        <div style="font-size:0.85em;font-weight:600;opacity:0.9">نسخة الرسالة كما أُرسلت</div>
    </h3></div>
    <div class="card-body">
        <div style="margin-bottom:12px"><a class="btn btn-primary" href="<?= BASE_URL ?>pages/mail_log.php"><i class="fas fa-arrow-right"></i> Retour au suivi / رجوع إلى السجلّ</a></div>
        <div class="table-wrapper">
            <table class="table" style="font-size:15px">
                <tbody>
                    <tr><th style="width:230px">Date d'envoi / تاريخ الإرسال</th><td dir="ltr" style="text-align:start"><?= e(date('d/m/Y H:i', strtotime((string)$row['created_at']))) ?></td></tr>
                    <tr><th><?= $isWa ? 'WhatsApp à / واتساب إلى' : 'À / إلى' ?></th><td dir="ltr" style="text-align:start"><?= e($row['to_addr']) ?></td></tr>
                    <tr><th><?= $isWa ? 'Document / المستند' : 'Objet / الموضوع' ?></th><td><?= e($row['subject']) ?></td></tr>
                    <tr><th>Envoyé par / أرسله</th><td><?= e((string)$row['sent_by'] !== '' ? $row['sent_by'] : '—') ?></td></tr>
                    <tr><th>Statut / الحالة</th><td><span class="badge" style="background:<?= $stBg ?>;color:<?= $stFg ?>;padding:5px 10px;font-size:13px;font-weight:700"><?= e($stLbl) ?></span></td></tr>
                </tbody>
            </table>
        </div>

        <?php if (!$meta): ?>
            <div class="alert alert-info" style="line-height:1.9;margin-top:14px">
                لا نسخة محفوظة عن هذه الرسالة. حفظ النسخ بدأ في 01/12/2026: الرسائل الأقدم تُسترجَع فقط إن بقي ملفّها على الموقع أو عند خدمة الإرسال،
                والرسائل التي فيها كلمة سرّ لا تُحفَظ نسختها أبداً.<br>
                <span dir="ltr">Aucune copie conservée (les copies sont gardées depuis le 01/12/2026 ; les messages contenant un mot de passe ne sont jamais copiés).</span>
            </div>
        <?php else: ?>
            <?php if (trim((string)$meta['body']) !== ''): ?>
                <h4 style="margin:18px 0 8px"><span dir="ltr">Texte du message</span> / نصّ الرسالة</h4>
                <?php if (!empty($meta['is_html'])): ?>
                    <iframe sandbox="" srcdoc="<?= e((string)$meta['body']) ?>" style="width:100%;height:340px;border:1px solid var(--gray-300);border-radius:10px;background:#fff"></iframe>
                <?php else: ?>
                    <div dir="auto" style="white-space:pre-wrap;line-height:1.9;border:1px solid var(--gray-300);border-radius:10px;padding:14px 16px;background:#fff;overflow-wrap:anywhere"><?= e((string)$meta['body']) ?></div>
                <?php endif; ?>
            <?php endif; ?>

            <h4 style="margin:18px 0 8px"><span dir="ltr">Fichiers envoyés</span> / الملفّات المرسَلة (<?= count($meta['files']) ?>)</h4>
            <?php if (!$meta['files']): ?>
                <div style="color:var(--gray-500)">رسالة بلا ملفّ مرفق / Message sans pièce jointe</div>
            <?php else: ?>
                <div class="table-wrapper">
                    <table class="table" style="font-size:14.5px">
                        <tbody>
                        <?php foreach ($meta['files'] as $i => $f): ?>
                            <tr>
                                <td dir="ltr" style="text-align:start"><i class="fas fa-file-pdf" style="color:#173f6f"></i> <?= e((string)$f['name']) ?> <span style="color:var(--gray-500);font-size:12.5px">(<?= e(msaHumanSize((int)$f['size'])) ?>)</span></td>
                                <td style="white-space:nowrap;width:1%">
                                    <a class="btn btn-sm btn-primary" target="_blank" rel="noopener" href="<?= e($self . '&f=' . (int)$i) ?>"><i class="fas fa-eye"></i> Ouvrir / فتح</a>
                                    <a class="btn btn-sm btn-info" href="<?= e($self . '&f=' . (int)$i . '&dl=1') ?>"><i class="fas fa-download"></i> Télécharger / تنزيل</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>

            <?php if ($firstPdf !== null): ?>
                <iframe src="<?= e($self . '&f=' . (int)$firstPdf) ?>#view=FitH" title="PDF" style="width:100%;height:88vh;margin-top:14px;border:1px solid var(--gray-300);border-radius:10px;background:#fff"></iframe>
            <?php endif; ?>
            <div style="color:var(--gray-500);font-size:12.5px;margin-top:10px">هذه النسخة محفوظة منذ لحظة الإرسال ولا تتغيّر بتغيير الداتا بالبرنامج. / <span dir="ltr">Copie figée à l'envoi : elle ne change pas quand les données changent.</span></div>
        <?php endif; ?>
    </div>
</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>

<?php
/**
 * 🎨 09/12/2026 — الصفحة الأولى بمربّعات ملوّنة كبرنامج العلامات (المدير اختار «3»: مربّعات + قائمة جانبية).
 * عرض فقط: الأبواب وروابطها تأتي من القائمة نفسها (includes/header.php ⇒ $GLOBALS['msaPortes']) — لا رابط جديد ولا صلاحية جديدة.
 * msaPortesRender(null) = مربّع لكل باب · msaPortesRender($i) = مربّع لكل صفحة داخل الباب $i.
 */
function msaPortesLiens(string $html): array {
    $o = [];
    if (preg_match_all('~<a\s[^>]*href="([^"]+)"[^>]*>(.*?)</a>~su', $html, $M, PREG_SET_ORDER)) foreach ($M as $m) {
        $ic = preg_match('~<i class="([^"]+)"~', $m[2], $x) ? $x[1] : 'fas fa-file-lines';
        $fr = preg_match('~class="nl-fr"[^>]*>(.*?)</span>~su', $m[2], $x) ? trim(strip_tags($x[1])) : trim(strip_tags($m[2]));
        $ar = preg_match('~class="nl-ar"[^>]*>(.*?)</span>~su', $m[2], $x) ? trim(strip_tags($x[1])) : '';
        if ($fr === '' && $ar === '') continue;
        $o[$m[1]] = [$m[1], $ic, $fr, $ar];   // نفس الرابط مرّة واحدة
    }
    return array_values($o);
}
function msaPortesRender(?int $porte, array $nb = []): void {   // $nb = ['Personnel' => [31, 'employés', 'موظفاً', false], …] عدد بأسفل مربّع الباب (الرابع: true = نقطة تنبيه)
    $P = $GLOBALS['msaPortes'] ?? []; if (!$P) return;
    if ($porte !== null && isset($P[$porte])) { $g = $P[$porte]; $c = ($porte + 1) % 8;
        echo '<div class="pt-tete pt-c' . $c . ' no-print"><a class="pt-ret" href="' . BASE_URL . 'index.php"><i class="fas fa-chevron-left"></i><span class="nl2"><span class="nl-fr">Retour</span><span class="nl-ar">رجوع</span></span></a>'
           . '<i class="pt-ti fas ' . e($g['icon']) . '"></i><span class="nl2"><span class="nl-fr">' . e($g['fr']) . '</span><span class="nl-ar">' . e($g['ar']) . '</span></span></div>';
        /* 🧭 14/12/2026: باب فيه عناوين (الدولة: الضمان / الصندوق / المالية… · الإفادات) ⇒ كل عنوان فوق مربّعاته */
        $secs = preg_split('~<div class="mt-att-hd[^"]*">(.*?)</div>~su', $g['links'], -1, PREG_SPLIT_DELIM_CAPTURE);
        for ($si = 0, $sn = count($secs); $si < $sn; $si += 2) {
            $ls = msaPortesLiens($secs[$si]); if (!$ls) continue;
            if ($si > 0) { $hd = $secs[$si - 1]; $hf = preg_match('~<span[^>]*>(.*?)</span>~su', $hd, $x) ? trim(strip_tags($x[1])) : ''; $ha = preg_match('~<small>(.*?)</small>~su', $hd, $x) ? trim(strip_tags($x[1])) : '';
                echo '<div class="pt-sec pt-c' . $c . ' no-print"><b dir="ltr">' . e(html_entity_decode($hf, ENT_QUOTES, 'UTF-8')) . '</b><small>' . e(html_entity_decode($ha, ENT_QUOTES, 'UTF-8')) . '</small></div>'; }
            echo '<div class="pt-g pt-pages no-print">';
            foreach ($ls as $l) echo '<a class="pt-t pt-c' . $c . '" href="' . $l[0] . '"><span class="pt-tx"><b dir="ltr">' . $l[2] . '</b><small>' . $l[3] . '</small></span><i class="pt-i ' . e($l[1]) . '"></i></a>';
            echo '</div>';
        }
        return; }
    echo '<div class="pt-g no-print">';
    foreach ($P as $i => $g) { $c = $nb[$g['fr']] ?? null;
        echo '<a class="pt-t pt-c' . (($i + 1) % 8) . ($c ? ' pt-avec' : '') . '" href="' . (count($one = msaPortesLiens($g['links'])) === 1 ? $one[0][0] : BASE_URL . 'index.php?porte=' . $i) . '"><span class="pt-tx"><b dir="ltr">' . e($g['fr']) . '</b><small>' . e($g['ar']) . '</small></span><i class="pt-i fas ' . e($g['icon']) . '"></i>'
           . ($c ? '<span class="pt-ft">' . (!empty($c[3]) && $c[0] > 0 ? '<i class="pt-pt"></i>' : '') . '<strong>' . (int)$c[0] . '</strong><span class="pt-ftx"><span dir="ltr">' . e($c[1]) . '</span><small>' . e($c[2]) . '</small></span><em>›</em></span>' : '') . '</a>'; }
    echo '</div>';
}

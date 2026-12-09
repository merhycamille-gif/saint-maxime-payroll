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
function msaPortesRender(?int $porte): void {
    $P = $GLOBALS['msaPortes'] ?? []; if (!$P) return;
    if ($porte !== null && isset($P[$porte])) { $g = $P[$porte]; $c = ($porte + 1) % 8;
        echo '<div class="pt-tete pt-c' . $c . ' no-print"><a class="pt-ret" href="' . BASE_URL . 'index.php"><i class="fas fa-chevron-left"></i><span class="nl2"><span class="nl-fr">Retour</span><span class="nl-ar">رجوع</span></span></a>'
           . '<i class="pt-ti fas ' . e($g['icon']) . '"></i><span class="nl2"><span class="nl-fr">' . e($g['fr']) . '</span><span class="nl-ar">' . e($g['ar']) . '</span></span></div>';
        echo '<div class="pt-g pt-pages no-print">';
        foreach (msaPortesLiens($g['links']) as $l) echo '<a class="pt-t pt-c' . $c . '" href="' . $l[0] . '"><span class="pt-tx"><b dir="ltr">' . $l[2] . '</b><small>' . $l[3] . '</small></span><i class="pt-i ' . e($l[1]) . '"></i></a>';
        echo '</div>'; return; }
    echo '<div class="pt-g no-print">';
    foreach ($P as $i => $g) echo '<a class="pt-t pt-c' . (($i + 1) % 8) . '" href="' . BASE_URL . 'index.php?porte=' . $i . '"><span class="pt-tx"><b dir="ltr">' . e($g['fr']) . '</b><small>' . e($g['ar']) . '</small></span><i class="pt-i fas ' . e($g['icon']) . '"></i></a>';
    echo '</div>';
}

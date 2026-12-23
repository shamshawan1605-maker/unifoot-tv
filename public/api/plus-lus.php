<?php
// Les articles les plus lus des 7 derniers jours (public). Lit les compteurs de vue.php, garde le résultat 15 minutes.
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: public, max-age=600');
$dir = __DIR__ . '/data/vues';
$cache = __DIR__ . '/data/plus-lus.json';
if (is_file($cache) && filemtime($cache) > time() - 900) { readfile($cache); exit; }
$debut = date('Y-m-d', time() - 6 * 86400);
$l = [];
foreach (glob("$dir/*.json") ?: [] as $f) {
    if (filemtime($f) < time() - 8 * 86400) continue;
    $d = json_decode((string) @file_get_contents($f), true);
    $n = 0;
    foreach (($d['jours'] ?? []) as $j => $v) if ((string) $j >= $debut) $n += (int) $v;
    if ($n > 0) $l[basename($f, '.json')] = $n;
}
arsort($l);
// L'ordre suffit : le nombre de vues reste privé
$sortie = json_encode(['ok' => true, 'slugs' => array_slice(array_keys($l), 0, 12)]);
@file_put_contents($cache, $sortie, LOCK_EX);
echo $sortie;

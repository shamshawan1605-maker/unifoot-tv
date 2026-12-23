<?php
// Les articles les plus lus des 7 derniers jours (public), avec titre et photo, prêts à afficher.
// Vues : data/vues/*.json (remplis par vue.php). Titres et photos : /actualites/index.json (construit avec le site).
// Le résultat est gardé 15 minutes. Le nombre de vues reste privé : seul l'ordre est renvoyé.
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: public, max-age=600');
$cache = __DIR__ . '/data/plus-lus.json';
$index = dirname(__DIR__) . '/actualites/index.json';
$age = (int) @filemtime($cache);
if ($age > time() - 900 && $age > (int) @filemtime($index)) { readfile($cache); exit; }

$fiches = [];
foreach (json_decode((string) @file_get_contents($index), true) ?: [] as $a) $fiches[(string) $a['s']] = $a;
$debut = date('Y-m-d', time() - 6 * 86400);
$vues = [];
foreach (glob(__DIR__ . '/data/vues/*.json') ?: [] as $f) {
    $s = basename($f, '.json');
    if (!isset($fiches[$s]) || filemtime($f) < time() - 8 * 86400) continue;
    $n = 0;
    foreach ((json_decode((string) @file_get_contents($f), true)['jours'] ?? []) as $j => $v) if ((string) $j >= $debut) $n += (int) $v;
    if ($n > 0) $vues[$s] = $n;
}
arsort($vues);
$top = array_slice(array_keys($vues), 0, 12);
$classes = count($top);
// Pas assez de lectures cette semaine : on complète avec les articles les plus récents
foreach (array_keys($fiches) as $s) { if (count($top) >= 12) break; if (!in_array($s, $top, true)) $top[] = $s; }
$sortie = json_encode(['ok' => true, 'classes' => $classes, 'liste' => array_map(fn($s) => $fiches[$s], $top)], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
if ($top) @file_put_contents($cache, $sortie, LOCK_EX);
echo $sortie;

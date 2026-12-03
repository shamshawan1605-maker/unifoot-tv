<?php
// Récap du matin envoyé à la rédaction (une fois par jour, à partir de 8 h) : demandes, réponses reçues, articles à relire.
// Déclenché par la première visite du site après 8 h (vue.php, form.php) : pas besoin de tâche planifiée.
function recapDuMatin(): void {
    $data = __DIR__ . '/data';
    if ((int) date('G') < 8) return;
    $etat = "$data/recap.json";
    $jour = date('Y-m-d');
    $e = is_file($etat) ? (json_decode((string) file_get_contents($etat), true) ?: []) : [];
    if (($e['jour'] ?? '') === $jour) return;
    $h = @fopen("$data/recap.lock", 'c'); if (!$h || !flock($h, LOCK_EX | LOCK_NB)) return;
    file_put_contents($etat, json_encode(['jour' => $jour, 'envoye' => date('c')]));
    $lire = fn($f) => is_file($f) ? (json_decode((string) file_get_contents($f), true) ?: []) : [];
    $depuis = $e['envoye'] ?? date('c', time() - 86400);
    $TYPES = ['sujet' => 'sujet', 'temoignage' => 'témoignage', 'topbut' => 'top but', 'photo' => 'photo', 'invite' => 'invité', 'contributeur' => 'contributeur', 'chroniqueur' => 'chroniqueur'];
    $nouv = []; $aTraiter = 0;
    foreach (glob("$data/candidatures/*.json") ?: [] as $f) {
        $x = $lire($f);
        if (($x['statut'] ?? '') === 'nouvelle') $aTraiter++;
        if (($x['date'] ?? '') > $depuis) $nouv[] = '- ' . ($x['nom'] ?? '?') . ' (' . ($TYPES[$x['type'] ?? 'contributeur'] ?? ($x['type'] ?? '')) . ')';
    }
    $arts = [];
    foreach (glob("$data/soumissions/*.json") ?: [] as $f) { $x = $lire($f); if (in_array($x['statut'] ?? '', ['envoye', 'en_relecture'], true)) $arts[] = '- ' . ($x['titre'] ?? 'Sans titre'); }
    // Mails non lus (hors alertes du site)
    $nonlus = null; $c = $lire("$data/mail.json");
    if ($c && function_exists('imap_open') && ($m = @imap_open('{' . $c['hote'] . '}INBOX', (string) $c['user'], (string) $c['pass'], OP_READONLY, 1))) {
        $nonlus = 0;
        foreach (imap_search($m, 'UNSEEN') ?: [] as $n) { $o = (imap_fetch_overview($m, (string) $n) ?: [null])[0]; if ($o && !str_contains(strtolower((string) ($o->from ?? '')), 'site@unifoottv.fr')) $nonlus++; }
        imap_close($m); imap_errors(); imap_alerts();
    }
    if (!$nouv && !$arts && !$nonlus && !$aTraiter) { flock($h, LOCK_UN); return; }
    $t = "Salut Shamsh,\n\nVoici ce qui t'attend aujourd'hui dans l'espace admin :\n\n";
    $t .= '📥 ' . count($nouv) . " nouvelle(s) demande(s) depuis hier" . ($nouv ? " :\n" . implode("\n", array_slice($nouv, 0, 15)) : '') . "\n";
    $t .= "🔔 $aTraiter demande(s) à traiter au total\n\n";
    if ($nonlus !== null) $t .= "💬 $nonlus mail(s) non lu(s) (réponses de candidats, partenaires…)\n\n";
    $t .= '📝 ' . count($arts) . " article(s) de contributeurs à relire" . ($arts ? " :\n" . implode("\n", array_slice($arts, 0, 15)) : '') . "\n\n";
    $t .= "👉 https://unifoottv.fr/espace/?admin\n\nBonne journée !";
    @mail('shamshawan1605@gmail.com', '=?UTF-8?B?' . base64_encode('☀️ UNIFOOT TV : ton récap du ' . date('d/m')) . '?=', $t,
        implode("\r\n", ['From: UNIFOOT TV <site@unifoottv.fr>', 'MIME-Version: 1.0', 'Content-Type: text/plain; charset=UTF-8', 'Content-Transfer-Encoding: 8bit']), '-fsite@unifoottv.fr');
    flock($h, LOCK_UN);
}

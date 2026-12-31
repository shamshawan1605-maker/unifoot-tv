<?php
// Espace contributeur : connexion par lien e-mail (sans mot de passe), statistiques et part des revenus.
//
// Données (dossier data/, inaccessible depuis le web) :
//   contributeurs.json  {"email": {"nom": "Léa Martin", "part": 0.3, "depuis": "2026-12-01"}}
//   rpm.json            {"2026-12": 2.40}   revenu pub réel (€) pour 1 000 vues, par mois, relevé dans AdSense
//   paiements.json      {"email": [{"date": "2027-01-21", "montant": 12.5, "note": "décembre 2026"}]}
//   vues/<slug>.json    écrit par vue.php
// Articles : /espace/articles.json (généré à la construction du site : slug, titre, date, auteur)
//
// Lecteur :  POST action=lien (email) · GET action=entrer&t=… · GET action=moi · POST action=sortir
// Articles écrits dans l'espace : soumissions/<id>.json (+ dossier soumissions/<id>/ pour les photos)
//   statut : brouillon → envoye → en_relecture → a_corriger | publie | refuse
// Contributeur : GET mes_articles · POST enregistrer · POST photo · POST photo_suppr · POST envoyer · POST supprimer · GET photo_voir
// Profil & accord : POST accepter_accord · POST profil · POST profil_photo · public GET auteur&slug · GET auteur_photo&slug
// Admin (?k=CLE) : candidatures · candidature&id&decision=accepter|refuser[&nom] · action=liste · contributeur&email&nom&part · rpm&mois&rpm · paiement&email&montant&note
//                  · moi&as=EMAIL (voir l'espace d'un contributeur) · soumissions · statut&id&statut&retour&lien
declare(strict_types=1);

const CLE_SHA256 = '6771ba6946327b9fc9fe04498d7a5ac0e0265123a1d3fceb6c4042d95ff4a8f7';
const EXPEDITEUR = 'site@unifoottv.fr';
const SITE = 'https://unifoottv.fr';
const DUREE_LIEN = 1800;          // 30 minutes
const DUREE_SESSION = 2592000;    // 30 jours
const DESTINATAIRE = 'contact@unifoottv.fr';
const STATUTS = ['brouillon', 'envoye', 'en_relecture', 'a_corriger', 'valide', 'publie', 'refuse', 'retire'];
const MAX_PHOTOS = 5;
const PHOTO_MAX_OCTETS = 12 * 1024 * 1024;
const ACCORD_VERSION = '2';
const DUREE_LIEN_BIENVENUE = 604800; // 7 jours
// Comptes qui ont aussi le mode admin quand ils sont connectés par lien e-mail (sans clé)
const ADMINS = ['shamshawan1605@gmail.com'];

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');

$data = __DIR__ . '/data';
foreach (['', '/jetons', '/sessions', '/soumissions', '/profils', '/candidatures'] as $s) if (!is_dir("$data$s")) @mkdir("$data$s", 0750, true);

function sortie(array $r, int $code = 200): void { http_response_code($code); echo json_encode($r, JSON_UNESCAPED_UNICODE); exit; }
function lire(string $f, array $defaut = []): array { return is_file($f) ? (json_decode((string) file_get_contents($f), true) ?: $defaut) : $defaut; }
function ecrire(string $f, array $d): void { file_put_contents($f, json_encode($d, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), LOCK_EX); }
function slugNom(string $s): string {
    $s = mb_strtolower(trim($s));
    $s = strtr($s, ['à' => 'a', 'â' => 'a', 'ä' => 'a', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'î' => 'i', 'ï' => 'i', 'ô' => 'o', 'ö' => 'o', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ç' => 'c']);
    return trim((string) preg_replace('/[^a-z0-9]+/', '-', $s), '-');
}
function articles(): array {
    foreach ([($_SERVER['DOCUMENT_ROOT'] ?? '') . '/espace/articles.json', __DIR__ . '/../espace/articles.json'] as $f) if (is_file($f)) return lire($f);
    return [];
}


const SIGNATURE_MAIL = "\n\nShamsh Awan\nUNIFOOTTV\nhttps://unifoottv.fr";
function envoyerMail(string $a, string $sujet, string $corps): void {
    @mail($a, '=?UTF-8?B?' . base64_encode($sujet) . '?=', $corps,
        implode("\r\n", ['From: UNIFOOT TV <' . EXPEDITEUR . '>', 'Reply-To: ' . DESTINATAIRE, 'MIME-Version: 1.0', 'Content-Type: text/plain; charset=UTF-8', 'Content-Transfer-Encoding: 8bit']), '-f' . EXPEDITEUR);
}
function idValide(string $id): bool { return (bool) preg_match('/^[a-z0-9]{16}$/', $id); }
function soumission(string $id): array { global $data; return idValide($id) ? lire("$data/soumissions/$id.json") : []; }
function sauverSoumission(array &$s): void { global $data; $s['maj'] = date('c'); ecrire("$data/soumissions/{$s['id']}.json", $s); }
/** Toutes les soumissions (d'un contributeur si $email), les plus récentes d'abord */
function soumissions(?string $email = null): array {
    global $data;
    $l = [];
    foreach (glob("$data/soumissions/*.json") ?: [] as $f) { $x = lire($f); if ($x && ($email === null || $x['email'] === $email)) $l[] = $x; }
    usort($l, fn($a, $b) => strcmp((string) $b['maj'], (string) $a['maj']));
    return $l;
}
function texteChamp(string $k, int $max): string { return mb_substr(trim(str_replace("\r", '', (string) ($_POST[$k] ?? ''))), 0, $max); }
function nbMots(string $t): int { return count(preg_split('/\s+/u', trim($t), -1, PREG_SPLIT_NO_EMPTY) ?: []); }

/** Palier atteint selon le nombre d'articles publiés */
function palier(int $n): array {
    if ($n >= 15) return ['nom' => 'Correspondant confirmé', 'niveau' => 3, 'prochain' => null, 'manque' => 0];
    if ($n >= 5) return ['nom' => 'Correspondant', 'niveau' => 2, 'prochain' => 'Correspondant confirmé', 'manque' => 15 - $n];
    if ($n >= 1) return ['nom' => 'Contributeur', 'niveau' => 1, 'prochain' => 'Correspondant', 'manque' => 5 - $n];
    return ['nom' => 'Nouveau', 'niveau' => 0, 'prochain' => 'Contributeur', 'manque' => 1];
}
function lienConnexion(string $email, int $duree): string {
    global $data;
    $jeton = bin2hex(random_bytes(24));
    ecrire("$data/jetons/" . hash('sha256', $jeton) . '.json', ['email' => $email, 'exp' => time() + $duree]);
    return SITE . '/espace/?t=' . $jeton;
}
function profilPublic(string $email, array $c): array {
    global $data;
    $n = 0; $slug = slugNom($c['nom']);
    foreach (articles() as $a) if (slugNom((string) ($a['auteur'] ?? '')) === $slug) $n++;
    $p = $c['profil'] ?? [];
    return ['nom' => $c['nom'], 'slug' => $slug, 'bio' => $p['bio'] ?? '', 'region' => $p['region'] ?? '', 'liens' => $p['liens'] ?? [],
        'photo' => is_file("$data/profils/" . hash('sha256', $email) . '.jpg'), 'depuis' => $c['depuis'] ?? '', 'articles' => $n, 'palier' => palier($n), 'certifie' => identite($email, $c)['statut'] === 'verifiee'];
}

/** Classement des contributeurs par vues sur un mois (AAAA-MM) */
function classement(string $mois, array $contributeurs): array {
    global $data;
    $arts = articles(); $l = [];
    foreach ($contributeurs as $e => $c) {
        if (in_array($e, ADMINS, true)) continue; // le compte de la rédaction n'entre pas dans le classement
        $slug = slugNom($c['nom']); $v = 0; $n = 0; $tot = 0; $pub = 0; $pubMois = 0;
        foreach ($arts as $a) {
            if (slugNom((string) ($a['auteur'] ?? '')) !== $slug) continue;
            $pub++; if (str_starts_with((string) ($a['date'] ?? ''), $mois)) $pubMois++;
            $j = lire("$data/vues/" . basename((string) $a['slug']) . '.json', ['jours' => []]);
            $nm = 0;
            foreach (($j['jours'] ?? []) as $jour => $x) { $tot += (int) $x; if (str_starts_with((string) $jour, $mois)) $nm += (int) $x; }
            $v += $nm; if ($nm > 0) $n++;
        }
        $l[] = ['email' => $e, 'nom' => $c['nom'], 'slug' => $slug, 'region' => $c['profil']['region'] ?? '', 'vues' => $v, 'articles' => $n,
            'publies' => $pub, 'publies_mois' => $pubMois, 'vues_total' => $tot, 'verifie' => identite($e, $c)['statut'] === 'verifiee', 'photo' => is_file("$data/profils/" . hash('sha256', $e) . '.jpg')];
    }
    $l = array_values(array_filter($l, fn($x) => $x['verifie'] || $x['vues'] > 0)); // le classement : les contributeurs vérifiés (et ceux qui ont déjà des lecteurs)
    usort($l, fn($a, $b) => $b['vues'] <=> $a['vues'] ?: $b['publies_mois'] <=> $a['publies_mois'] ?: $b['vues_total'] <=> $a['vues_total'] ?: strcmp($a['nom'], $b['nom']));
    foreach ($l as $i => &$x) $x['rang'] = $i + 1;
    return $l;
}

/** Lance tout de suite la mise en ligne (workflow GitHub « Articles des contributeurs ») au lieu d'attendre le prochain passage automatique */
function declencherPublication(): bool {
    global $data;
    $g = lire("$data/github.json");
    if (empty($g['token']) || !function_exists('curl_init')) return false;
    $ch = curl_init('https://api.github.com/repos/shamshawan1605-maker/unifoot-tv/actions/workflows/publier.yml/dispatches');
    curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => '{"ref":"main"}', CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10,
        CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $g['token'], 'Accept: application/vnd.github+json', 'User-Agent: unifoottv', 'Content-Type: application/json']]);
    curl_exec($ch); $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    return $code === 204;
}

/** Statistiques d'un contributeur : vues par article, revenus estimés mois par mois, sa part */
/** Vérification d'identité : selfie avec un code écrit à la main, contrôlé par la rédaction avant le 1er article publié */
function codeIdentite(string $email): string { return 'UFTV-' . strtoupper(substr(hash('sha256', $email . '|identite'), 0, 4)); }
function identite(string $email, array $c): array {
    global $data;
    $i = $c['identite'] ?? [];
    $selfie = is_file("$data/identite/" . hash('sha256', $email) . '.jpg');
    $st = $i['statut'] ?? ($selfie ? 'a_verifier' : 'aucune');
    // Selfie déjà supprimé (vérifié puis photo de profil changée) : rien à comparer, il doit en refaire un
    if ($st === 'a_verifier' && !$selfie) { $st = 'aucune'; $i['note'] = $i['note'] ?? 'Photo de profil changée après vérification : nouveau selfie demandé'; }
    return ['statut' => $st, 'code' => codeIdentite($email), 'selfie' => $selfie, 'date' => $i['date'] ?? null, 'verifie_le' => $i['verifie_le'] ?? null, 'methode' => $i['methode'] ?? null, 'note' => $i['note'] ?? ''];
}
function stats(string $email, array $c): array {
    global $data;
    $rpm = lire("$data/rpm.json");
    $moi = slugNom($c['nom']);
    $part = (float) ($c['part'] ?? 0.3);
    $moisCourant = date('Y-m');
    $liste = [];
    $tot = ['vues' => 0, 'vues_mois' => 0, 'revenus' => 0.0, 'part' => 0.0, 'vues_en_attente' => 0];
    foreach (articles() as $a) {
        if (slugNom((string) ($a['auteur'] ?? '')) !== $moi) continue;
        $v = lire("$data/vues/" . basename((string) $a['slug']) . '.json', ['total' => 0, 'jours' => []]);
        $parMois = [];
        foreach (($v['jours'] ?? []) as $jour => $n) { $m = substr((string) $jour, 0, 7); $parMois[$m] = ($parMois[$m] ?? 0) + (int) $n; }
        $revenus = 0.0; $attente = 0;
        foreach ($parMois as $m => $n) {
            if (isset($rpm[$m])) $revenus += $n * (float) $rpm[$m] / 1000; else $attente += $n;
        }
        $ligne = ['slug' => $a['slug'], 'titre' => $a['titre'], 'date' => $a['date'], 'vues' => (int) ($v['total'] ?? 0),
            'vues_mois' => (int) ($parMois[$moisCourant] ?? 0), 'revenus' => round($revenus, 2), 'part' => round($revenus * $part, 2), 'vues_en_attente' => $attente];
        $liste[] = $ligne;
        foreach (['vues', 'vues_mois', 'vues_en_attente'] as $k) $tot[$k] += $ligne[$k];
        $tot['revenus'] += $revenus; $tot['part'] += $revenus * $part;
    }
    usort($liste, fn($x, $y) => strcmp((string) $y['date'], (string) $x['date']));
    $paiements = lire("$data/paiements.json")[$email] ?? [];
    $verse = array_sum(array_map(fn($p) => (float) $p['montant'], $paiements));
    $tot['revenus'] = round($tot['revenus'], 2); $tot['part'] = round($tot['part'], 2);
    return ['nom' => $c['nom'], 'part_pourcent' => (int) round($part * 100), 'articles' => $liste, 'totaux' => $tot,
        'verse' => round($verse, 2), 'solde' => round(max(0, $tot['part'] - $verse), 2), 'paiements' => $paiements, 'seuil' => 50,
        'rpm_dernier' => $rpm ? ['mois' => array_key_last($rpm), 'rpm' => end($rpm)] : null,
        'accord' => (($c['accord']['version'] ?? '') === ACCORD_VERSION) ? $c['accord']['date'] : null, 'profil' => profilPublic($email, $c), 'identite' => identite($email, $c),
        'classement' => (function () use ($email) { global $contributeurs; $l = classement(date('Y-m'), $contributeurs); foreach ($l as $x) if ($x['email'] === $email) return ['rang' => $x['rang'], 'vues' => $x['vues'], 'total' => count($l), 'devant' => $x['rang'] > 1 ? $l[$x['rang'] - 2]['vues'] - $x['vues'] : null]; return null; })()];
}

$action = (string) ($_REQUEST['action'] ?? '');
$contributeurs = lire("$data/contributeurs.json");

/**
 * Relances automatiques (au plus une passe toutes les 6 h, de 9 h à 20 h, déclenchée par n'importe quel appel à l'API) :
 *  - compte incomplet (accord, photo de profil, bio, selfie avec code) : J+2, J+7, J+14 après l'acceptation
 *  - article « à corriger » pas retouché depuis 3 jours : 2 relances, 4 jours d'écart
 *  - brouillon commencé (50 mots ou plus) pas touché depuis 5 jours : 1 relance
 * Journal : data/relances.json {"email|type|id": ["date", …]}
 */
function relancesAuto(array &$contributeurs): void {
    global $data;
    $h = (int) (new DateTime('now', new DateTimeZone('Europe/Paris')))->format('G');
    if ($h < 9 || $h >= 20) return;
    $marque = "$data/relances_passe.txt";
    if (is_file($marque) && filemtime($marque) > time() - 21600) return;
    @touch($marque);
    $log = lire("$data/relances.json");
    $jours = fn(string $d) => $d === '' ? 0 : (time() - (int) strtotime($d)) / 86400;
    $dernier = fn(array $d) => $d ? $jours((string) $d[array_key_last($d)]) : 999;
    $envoyer = function (string $e, string $cle, string $sujet, string $corps) use (&$log) {
        envoyerMail($e, $sujet, $corps . "\n\nTon espace : " . SITE . "/espace/ (tape ton e-mail, tu reçois un lien de connexion)" . SIGNATURE_MAIL);
        $log[$cle][] = date('c');
    };
    $soums = soumissions(); $archives = false;
    foreach ($contributeurs as $e => $c) {
        if (in_array($e, ADMINS, true) || !filter_var($e, FILTER_VALIDATE_EMAIL)) continue;
        $nom = (string) ($c['nom'] ?? '');
        // Selfie d'identité : supprimé dès que l'identité est vérifiée (on ne garde que la date de vérification)
        if (($c['identite']['statut'] ?? '') === 'verifiee') { @unlink("$data/identite/" . hash('sha256', $e) . '.jpg'); }
        if (!empty($c['archive'])) continue; // compte en pause : plus de relance
        // 1. Compte incomplet
        $manque = [];
        if (($c['accord']['version'] ?? '') !== ACCORD_VERSION) $manque[] = "accepter l'accord de contribution (2 minutes)";
        if (!is_file("$data/profils/" . hash('sha256', $e) . '.jpg')) $manque[] = "ajouter ta photo de profil (une vraie photo de toi, elle s'affiche sous chacun de tes articles)";
        if (mb_strlen(trim((string) ($c['profil']['bio'] ?? ''))) < 20) $manque[] = "écrire une courte bio (qui tu es, ce que tu suis)";
        $id = identite($e, $c);
        if ($id['statut'] === 'aucune') $manque[] = "faire ta vérification d'identité : un selfie en tenant une feuille avec ton code {$id['code']} écrit à la main";
        $k = "$e|profil"; $deja = $log[$k] ?? []; $n = count($deja);
        $age = $jours((string) ($c['depuis'] ?? ''));
        if ($manque && $n < 3 && $age >= [2, 7, 14][$n] && $dernier($deja) >= 4) {
            $liste = implode("\n", array_map(fn($m, $i) => ($i + 1) . ". $m", $manque, array_keys($manque)));
            $envoyer($e, $k, $n === 2 ? 'UNIFOOT TV : dernier rappel pour ton compte contributeur' : 'UNIFOOT TV : il te reste ' . count($manque) . ' étape' . (count($manque) > 1 ? 's' : '') . ' pour écrire',
                "Salut $nom,\n\nTon compte contributeur UNIFOOT TV est presque prêt. Pour pouvoir envoyer ton premier article, il te reste à :\n\n$liste\n\nTout se fait dans ton espace, onglet « Mon profil ». Seuls les contributeurs certifiés peuvent être publiés sur le site.");
        }
        // Archivage : 30 jours après l'acceptation, 3 relances sans réponse, aucun selfie ni article → compte mis en pause (réactivé dès qu'il se reconnecte)
        $aDesArticles = (bool) array_filter($soums, fn($x) => $x['email'] === $e);
        if ($manque && $id['statut'] === 'aucune' && !$aDesArticles && $n >= 3 && $age >= 30 && $dernier($deja) >= 7) {
            $contributeurs[$e]['archive'] = date('c'); $archives = true;
            envoyerMail($e, 'UNIFOOT TV : ton compte contributeur est en pause', "Salut $nom,\n\nOn n'a pas eu de nouvelles depuis ton inscription, alors on met ton compte contributeur en pause. Aucun souci : il suffit de te reconnecter pour le réactiver, tout est gardé.\n\nSi tu as envie d'écrire sur le foot amateur de ta région, on sera ravis de te lire." . "\n\nTon espace : " . SITE . "/espace/" . SIGNATURE_MAIL);
            continue;
        }
        // 2 et 3. Articles en attente chez le contributeur
        foreach ($soums as $x) {
            if ($x['email'] !== $e) continue;
            $titre = (string) ($x['titre'] ?? '') ?: 'sans titre';
            if ($x['statut'] === 'a_corriger') {
                $k = "$e|corriger|{$x['id']}"; $deja = $log[$k] ?? [];
                if (count($deja) < 2 && $jours((string) ($x['maj'] ?? '')) >= 3 && $dernier($deja) >= 4)
                    $envoyer($e, $k, 'UNIFOOT TV : ton article attend tes retouches', "Salut $nom,\n\nTon article « $titre » est presque prêt à être publié, il attend juste tes retouches :\n\n" . trim((string) ($x['retour'] ?? '')) . "\n\nPour corriger : ton espace, onglet « Mes articles », bouton « Corriger », puis renvoie-le. On le relit dans la foulée.");
            } elseif ($x['statut'] === 'brouillon' && nbMots((string) ($x['texte'] ?? '')) >= 50) {
                $k = "$e|brouillon|{$x['id']}";
                if (empty($log[$k]) && $jours((string) ($x['maj'] ?? '')) >= 5)
                    $envoyer($e, $k, 'UNIFOOT TV : ton article est commencé', "Salut $nom,\n\nTon article « $titre » est enregistré dans ton espace mais pas encore envoyé. Termine-le et clique « Envoyer à la rédaction » : on le relit sous 48 h.\n\nRappel : au moins une vraie photo en version propre (sans signature ni logo, le nom du photographe s'affiche sous la photo).");
            }
        }
    }
    ecrire("$data/relances.json", $log);
    if ($archives) ecrire("$data/contributeurs.json", $contributeurs);
}
relancesAuto($contributeurs);
/** Relances déjà envoyées à un contributeur (pour l'espace admin) */
function relancesDe(string $e): array {
    global $data; static $log = null; $log ??= lire("$data/relances.json");
    $r = [];
    foreach ($log as $k => $dates) if (str_starts_with($k, "$e|")) foreach ($dates as $d) $r[] = ['type' => explode('|', $k)[1], 'date' => $d];
    usort($r, fn($a, $b) => strcmp($b['date'], $a['date']));
    return $r;
}

// ===== Administration (clé) =====
// ===== Session en cours =====
$sid = (string) ($_COOKIE['uftv_espace'] ?? '');
$sf = "$data/sessions/" . hash('sha256', $sid) . '.json';
$session = $sid !== '' ? lire($sf) : [];
$connecte = $session && ($session['exp'] ?? 0) > time() && isset($contributeurs[$session['email']]);
// Présence : dernière activité de chaque contributeur connecté (pour « connectés en ce moment » côté rédaction)
if ($connecte && !empty($contributeurs[$session['email']]['archive'])) { unset($contributeurs[$session['email']]['archive']); ecrire("$data/contributeurs.json", $contributeurs); }
if ($connecte && !in_array($session['email'], ADMINS, true)) {
    $pf = "$data/presence.json"; $pr = lire($pf);
    if (time() - (int) ($pr[$session['email']] ?? 0) > 60) { $pr[$session['email']] = time(); ecrire($pf, $pr); }
}
/** Messagerie privée rédaction <-> contributeur : data/discussions/<sha256(email)>.json */
function discussion(string $e): array { global $data; return lire("$data/discussions/" . hash('sha256', $e) . '.json', ['email' => $e, 'messages' => []]); }
function sauverDiscussion(array $d): void { global $data; if (!is_dir("$data/discussions")) @mkdir("$data/discussions", 0750, true); ecrire("$data/discussions/" . hash('sha256', $d['email']) . '.json', $d); }
function nonLus(array $d, string $pour): int { $lu = (string) ($d[$pour === 'redac' ? 'lu_redac' : 'lu_contrib'] ?? ''); $de = $pour === 'redac' ? 'contrib' : 'redac'; return count(array_filter($d['messages'] ?? [], fn($m) => $m['de'] === $de && $m['date'] > $lu)); }
function texteMessage(): string { return trim(str_replace(["\r\n", "\r"], "\n", mb_substr((string) ($_POST['texte'] ?? ''), 0, 4000))); }
if ($action === 'ping') sortie(['ok' => $connecte], $connecte ? 200 : 401);

$cle = (string) ($_GET['k'] ?? ($_POST['k'] ?? ''));
$admin = $cle !== '' && hash_equals(CLE_SHA256, hash('sha256', $cle));
if ($cle !== '' && !$admin) sortie(['ok' => false], 403);
// Admin connecté par son lien e-mail : mode admin sans clé, seulement pour les actions d'admin
$actionsAdmin = ['liste', 'photo_voir', 'contributeur', 'rpm', 'paiement', 'soumissions', 'statut', 'candidatures', 'candidature', 'candidature_fichier', 'repondre', 'importer', 'brouillon', 'mail_etat', 'mail_config', 'messages', 'message', 'message_pj', 'messages_de', 'fils', 'message_repondre', 'message_ecrire', 'message_classer', 'soum_modifier', 'soum_avis', 'soum_photo', 'soum_photo_suppr', 'soum_photos_retirees', 'soum_photo_remettre', 'identite_voir', 'identite_decision', 'soum_supprimer', 'jeton_depot', 'github_config', 'publier_maintenant', 'candidature_suppr', 'discussions', 'discussion_voir', 'discussion_ecrire', 'ia_config', 'ia_reponse'];
if (!$admin && $connecte && in_array($session['email'], ADMINS, true) && (in_array($action, $actionsAdmin, true) || ($action === 'moi' && isset($_GET['as'])))) $admin = true;
// Boîte mail contact@ (lecture, réponses, classement) : voir messages.inc.php
if ($admin) require __DIR__ . '/messages.inc.php';
if ($admin && $action === 'moi') {
    $e = strtolower(trim((string) ($_GET['as'] ?? '')));
    if (!isset($contributeurs[$e])) sortie(['ok' => false, 'message' => 'contributeur inconnu'], 404);
    sortie(['ok' => true, 'admin' => true, 'email' => $e] + stats($e, $contributeurs[$e]) + ['soumissions' => soumissions($e)]);
}
if ($admin && $action === 'soumissions') { foreach (soumissions() as $sx) if (($sx['statut'] ?? '') === 'valide') confirmerPublication($sx); }
if ($admin && $action === 'soumissions') sortie(['ok' => true, 'soumissions' => soumissions(), 'noms' => array_map(fn($c) => $c['nom'], $contributeurs), 'github' => !empty(lire("$data/github.json")['token'])]);
// Clé GitHub (saisie une fois par l'admin) : permet de mettre en ligne tout de suite après « Valider »
if ($admin && $action === 'github_config' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $tok = trim((string) ($_POST['token'] ?? ''));
    if (!preg_match('/^(github_pat_|ghp_)[A-Za-z0-9_]{20,}$/', $tok)) sortie(['ok' => false, 'message' => 'Ce n’est pas une clé GitHub valide (elle commence par github_pat_).'], 422);
    ecrire("$data/github.json", ['token' => $tok, 'date' => date('c')]);
    if (!declencherPublication()) { ecrire("$data/github.json", []); sortie(['ok' => false, 'message' => 'GitHub refuse cette clé. Vérifie qu’elle donne bien l’accès « Actions : lecture et écriture » au dépôt unifoot-tv.'], 422); }
    sortie(['ok' => true]);
}
if ($admin && $action === 'publier_maintenant') sortie(['ok' => declencherPublication(), 'message' => 'Impossible de lancer la mise en ligne (clé GitHub manquante ou refusée).']);
if ($admin && $action === 'statut') {
    $x = soumission((string) ($_REQUEST['id'] ?? ''));
    $st = (string) ($_REQUEST['statut'] ?? '');
    if (!$x || !in_array($st, STATUTS, true)) sortie(['ok' => false, 'message' => 'id ou statut'], 422);
    if ($st === 'valide' && !($x['photos'] ?? [])) sortie(['ok' => false, 'message' => !empty($x['demande_illustration']) ? 'Le contributeur demande une illustration : ajoute-la (image IA marquée « Illustration générée par IA ») avant de publier, ou demande à Claude de la faire.' : 'Pas de photo : ajoute une photo avant de publier, ou renvoie l\'article « à corriger » pour en demander une.'], 422);
    if ($st === 'valide' && isset($contributeurs[$x['email']]) && identite($x['email'], $contributeurs[$x['email']])['statut'] !== 'verifiee') sortie(['ok' => false, 'message' => 'Identité du contributeur pas encore vérifiée : vérifie-la d\'abord dans l\'onglet « Contributeurs » (selfie avec code, ou appel vidéo).'], 422);
    $x['statut'] = $st;
    if ($st === 'valide') { $x['slug'] = $x['slug'] ?? (date('Y-m-d') . '-' . substr(slugNom((string) $x['titre']), 0, 70)); $x['valide_le'] = date('c'); }
    $x['retour'] = texteChamp('retour', 3000) ?: (string) ($_GET['retour'] ?? ($x['retour'] ?? ''));
    if (!empty($_REQUEST['lien'])) $x['lien'] = (string) $_REQUEST['lien'];
    $x['historique'][] = ['date' => date('c'), 'statut' => $st];
    sauverSoumission($x);
    if (in_array($st, ['valide', 'retire'], true)) declencherPublication();
    $nom = $contributeurs[$x['email']]['nom'] ?? '';
    $msgs = [
        'en_relecture' => "Ton article « {$x['titre']} » est en cours de relecture. On revient vers toi très vite.",
        'a_corriger' => "Ton article « {$x['titre']} » nous plaît, mais il a besoin de quelques retouches avant d'être publié :\n\n" . ($x['retour'] ?? '') . "\n\nPour corriger : ton espace, onglet « Mes articles », bouton « Corriger », puis renvoie-le.",
        'publie' => "Ton article « {$x['titre']} » est en ligne !" . (($x['lien'] ?? '') ? "\n\n{$x['lien']}" : '') . "\n\nPartage-le à ton club et à tes proches : chaque lecture compte dans ta cagnotte.",
        'refuse' => ($x['retour'] ?? '') !== '' ? "On ne va pas publier ton article « {$x['titre']} ».\n\n" . $x['retour'] : "On ne va pas publier ton article « {$x['titre']} ». Propose-nous un autre sujet, on sera ravis de le lire.",
    ];
    // Plusieurs articles du même contributeur traités d'un coup : un seul mail par décision et par demi-heure
    $dm = lire("$data/derniers_mails.json"); $cleDm = $x['email'] . '|' . $st;
    $dejaPrevenu = in_array($st, ['refuse', 'a_corriger', 'en_relecture'], true) && (time() - (int) ($dm[$cleDm] ?? 0)) < 1800;
    if (isset($msgs[$st]) && !$dejaPrevenu) { $dm[$cleDm] = time(); ecrire("$data/derniers_mails.json", $dm); }
    if (isset($msgs[$st]) && $dejaPrevenu) $msgs = [];
    $sujets = ['en_relecture' => 'UNIFOOT TV : ton article est en relecture', 'a_corriger' => 'UNIFOOT TV : quelques retouches sur ton article', 'publie' => 'UNIFOOT TV : ton article est en ligne !', 'refuse' => 'UNIFOOT TV : à propos de ton article'];
    if (isset($msgs[$st])) envoyerMail($x['email'], $sujets[$st] ?? 'UNIFOOT TV : ton article', "Salut $nom,\n\n{$msgs[$st]}\n\nTon espace : " . SITE . "/espace/" . SIGNATURE_MAIL);
    sortie(['ok' => true, 'soumission' => $x]);
}
// L'admin corrige le titre, le chapô ou le texte avant de valider
if ($admin && $action === 'soum_modifier') {
    $x = soumission((string) ($_POST['id'] ?? ''));
    if (!$x) sortie(['ok' => false, 'message' => 'article introuvable'], 404);
    foreach (['titre' => 120, 'chapo' => 400, 'texte' => 30000] as $k => $max) if (isset($_POST[$k])) $x[$k] = texteChamp($k, $max);
    $x['historique'][] = ['date' => date('c'), 'statut' => 'modifie_par_la_redaction'];
    sauverSoumission($x); sortie(['ok' => true, 'soumission' => $x]);
}
// Avis de relecture (préparé par Claude) et retour pré-rempli pour le contributeur
if ($admin && $action === 'soum_avis') {
    $x = soumission((string) ($_POST['id'] ?? ''));
    if (!$x) sortie(['ok' => false, 'message' => 'article introuvable'], 404);
    if (isset($_POST['avis'])) $x['avis'] = mb_substr(trim((string) $_POST['avis']), 0, 800);
    if (isset($_POST['retour_prepare'])) $x['retour_prepare'] = mb_substr(trim(str_replace("\r", '', (string) $_POST['retour_prepare'])), 0, 3000);
    if (isset($_POST['decision_proposee'])) $x['decision_proposee'] = (string) $_POST['decision_proposee'];
    ecrire("$data/soumissions/{$x['id']}.json", $x); sortie(['ok' => true]);
}
// Photo ajoutée par la rédaction (quand le contributeur n'en a pas envoyé)
if ($admin && $action === 'soum_photo') {
    $x = soumission((string) ($_POST['id'] ?? ''));
    if (!$x) sortie(['ok' => false, 'message' => 'article introuvable'], 404);
    $f = $_FILES['photo'] ?? null;
    if (!$f || ($f['error'] ?? 1) !== UPLOAD_ERR_OK || $f['size'] > PHOTO_MAX_OCTETS) sortie(['ok' => false, 'message' => 'Photo trop lourde (12 Mo maximum) ou envoi raté'], 422);
    $mime = function_exists('mime_content_type') ? (string) @mime_content_type($f['tmp_name']) : '';
    $exts = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    if (!isset($exts[$mime])) sortie(['ok' => false, 'message' => 'Format non reconnu (JPG, PNG ou WEBP)'], 415);
    $dir = "$data/soumissions/{$x['id']}"; if (!is_dir($dir)) @mkdir($dir, 0750, true);
    $nom = substr(bin2hex(random_bytes(6)), 0, 12) . '.' . $exts[$mime];
    if (!move_uploaded_file($f['tmp_name'], "$dir/$nom")) sortie(['ok' => false, 'message' => 'Enregistrement impossible'], 500);
    // Photo recadrée par la rédaction : elle remplace l'originale à la même place, avec le même crédit
    $rempl = (string) ($_POST['remplace'] ?? ''); $idx = $rempl !== '' ? array_search($rempl, array_column($x['photos'] ?? [], 'f'), true) : false;
    if ($idx !== false) { $old = $x['photos'][$idx]; $x['photos'][$idx] = ['f' => $nom, 'credit' => $old['credit'] ?? '', 'recadree' => true]; $x['photos_retirees'][] = $old; }
    else array_unshift($x['photos'], ['f' => $nom, 'credit' => mb_substr(trim((string) ($_POST['credit'] ?? '')), 0, 120) ?: 'UNIFOOT TV', 'redaction' => true]);
    ecrire("$data/soumissions/{$x['id']}.json", $x); sortie(['ok' => true, 'soumission' => $x]);
}
if ($admin && $action === 'soum_photo_suppr') {
    $x = soumission((string) ($_POST['id'] ?? ''));
    if (!$x) sortie(['ok' => false, 'message' => 'article introuvable'], 404);
    $f = basename((string) ($_POST['f'] ?? ''));
    // La photo retirée reste sur le serveur, avec son crédit, pour pouvoir être remise
    foreach ($x['photos'] ?? [] as $p) if ($p['f'] === $f) $x['photos_retirees'][] = $p;
    $x['photos'] = array_values(array_filter($x['photos'] ?? [], fn($p) => $p['f'] !== $f));
    ecrire("$data/soumissions/{$x['id']}.json", $x); sortie(['ok' => true, 'soumission' => $x]);
}
// Photos envoyées par les contributeurs puis retirées par la rédaction : elles sont encore sur le serveur
if ($admin && $action === 'soum_photos_retirees') {
    $res = [];
    foreach (glob("$data/soumissions/*.json") ?: [] as $fj) {
        $x = lire($fj); $id = (string) ($x['id'] ?? ''); if (!idValide($id)) continue;
        $la = array_column($x['photos'] ?? [], 'f'); $credits = array_column($x['photos_retirees'] ?? [], 'credit', 'f');
        foreach (glob("$data/soumissions/$id/*") ?: [] as $p) {
            $f = basename($p); if (in_array($f, $la, true)) continue;
            $res[$id][] = ['f' => $f, 'octets' => (int) filesize($p), 'date' => date('c', (int) filemtime($p)), 'credit' => $credits[$f] ?? ''];
        }
    }
    sortie(['ok' => true, 'photos' => $res]);
}
// Remettre la photo du contributeur en premier, à la place de celle(s) ajoutée(s) par la rédaction
if ($admin && $action === 'soum_photo_remettre' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $x = soumission((string) ($_POST['id'] ?? ''));
    if (!$x) sortie(['ok' => false, 'message' => 'article introuvable'], 404);
    $f = basename((string) ($_POST['f'] ?? ''));
    if ($f === '' || !is_file("$data/soumissions/{$x['id']}/$f")) sortie(['ok' => false, 'message' => 'photo introuvable'], 404);
    $credits = array_column($x['photos_retirees'] ?? [], 'credit', 'f');
    $credit = mb_substr(trim((string) ($_POST['credit'] ?? '')), 0, 120) ?: ($credits[$f] ?? '');
    foreach ($x['photos'] ?? [] as $p) if (!empty($p['redaction']) && $p['f'] !== $f) $x['photos_retirees'][] = $p;
    $x['photos'] = array_values(array_filter($x['photos'] ?? [], fn($p) => $p['f'] !== $f && empty($p['redaction'])));
    array_unshift($x['photos'], ['f' => $f, 'credit' => $credit]);
    $x['photos_retirees'] = array_values(array_filter($x['photos_retirees'] ?? [], fn($p) => $p['f'] !== $f));
    $x['historique'][] = ['date' => date('c'), 'statut' => 'photo_du_contributeur_remise'];
    ecrire("$data/soumissions/{$x['id']}.json", $x); sortie(['ok' => true, 'soumission' => $x]);
}
// Suppression définitive d'un article non publié (test, refusé, brouillon abandonné)
if ($admin && $action === 'soum_supprimer' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $x = soumission((string) ($_POST['id'] ?? ''));
    if (!$x) sortie(['ok' => false, 'message' => 'article introuvable'], 404);
    if (in_array($x['statut'], ['valide', 'publie'], true)) sortie(['ok' => false, 'message' => 'Article en ligne : utilise « Retirer du site » d\'abord'], 409);
    foreach (glob("$data/soumissions/{$x['id']}/*") ?: [] as $f) @unlink($f);
    @rmdir("$data/soumissions/{$x['id']}");
    @unlink("$data/soumissions/{$x['id']}.json");
    sortie(['ok' => true]);
}
// Jeton de dépôt d'images (2 h) : permet d'envoyer les images des actus (faites sur Grok) directement sur le serveur
if ($admin && $action === 'jeton_depot') {
    $j = bin2hex(random_bytes(16));
    $l = array_filter(lire("$data/depot_jetons.json"), fn($exp) => $exp > time());
    $l[hash('sha256', $j)] = time() + 7200;
    ecrire("$data/depot_jetons.json", $l);
    sortie(['ok' => true, 'jeton' => $j]);
}
// Vérification d'identité des contributeurs (admin)
if ($admin && $action === 'identite_voir') {
    $e = strtolower(trim((string) ($_GET['email'] ?? '')));
    $f = "$data/identite/" . hash('sha256', $e) . '.jpg';
    if (!isset($contributeurs[$e]) || !is_file($f)) sortie(['ok' => false], 404);
    header('Content-Type: image/jpeg'); header('Cache-Control: private, no-store'); readfile($f); exit;
}
if ($admin && $action === 'identite_decision' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $e = strtolower(trim((string) ($_POST['email'] ?? '')));
    if (!isset($contributeurs[$e])) sortie(['ok' => false, 'message' => 'contributeur introuvable'], 404);
    $d = (string) ($_POST['decision'] ?? '');
    $i = $contributeurs[$e]['identite'] ?? [];
    if ($d === 'verifiee' || $d === 'appel') { $i['statut'] = 'verifiee'; $i['verifie_le'] = date('c'); $i['methode'] = $d === 'appel' ? 'appel vidéo' : 'selfie avec code'; $i['note'] = ''; @unlink("$data/identite/" . hash('sha256', $e) . '.jpg'); }
    elseif ($d === 'refusee') {
        $i['statut'] = 'aucune'; $i['note'] = mb_substr(trim((string) ($_POST['note'] ?? '')), 0, 300) ?: 'Selfie refusé';
        @unlink("$data/identite/" . hash('sha256', $e) . '.jpg');
        envoyerMail($e, 'UNIFOOT TV : ta vérification d\'identité', "Salut {$contributeurs[$e]['nom']},\n\nOn n'a pas pu valider ta vérification d'identité : {$i['note']}.\n\nRefais-la dans ton espace (onglet « Mon profil ») : une photo de toi, visage bien visible, qui tient une feuille avec ton code écrit à la main.\n\nTon espace : " . SITE . "/espace/" . SIGNATURE_MAIL);
    } else sortie(['ok' => false, 'message' => 'décision inconnue'], 422);
    $contributeurs[$e]['identite'] = $i;
    ecrire("$data/contributeurs.json", $contributeurs);
    sortie(['ok' => true, 'identite' => identite($e, $contributeurs[$e])]);
}
if ($admin && $action === 'candidatures') {
    $l = [];
    foreach (glob("$data/candidatures/*.json") ?: [] as $f) $l[] = lire($f);
    $l = array_values(array_filter($l, fn($c) => ($c['type'] ?? 'contributeur') !== 'photo' || !empty($c['photo'])));
    usort($l, fn($a, $b) => strcmp((string) $b['date'], (string) $a['date']));
    sortie(['ok' => true, 'candidatures' => $l]);
}
// Fichier joint à une demande (vocal ou photo), écouté / affiché dans l'espace admin
// Supprimer une demande (doublon, spam…) avec son vocal et sa photo
if ($admin && $action === 'candidature_suppr' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $id = (string) ($_POST['id'] ?? '');
    if (!preg_match('/^\d{8}-\d{6}-[a-f0-9]{6}$/', $id)) sortie(['ok' => false, 'message' => 'demande introuvable'], 404);
    $x = lire("$data/candidatures/$id.json");
    if (!empty($x['vocal'])) @unlink("$data/candidatures/" . basename((string) $x['vocal']));
    if (!empty($x['photo'])) @unlink("$data/photos/" . basename((string) $x['photo']));
    @unlink("$data/candidatures/$id.json");
    sortie(['ok' => true]);
}
if ($admin && $action === 'candidature_fichier') {
    $id = (string) ($_GET['id'] ?? '');
    if (!preg_match('/^\d{8}-\d{6}-[a-f0-9]{6}$/', $id)) sortie(['ok' => false], 404);
    $x = lire("$data/candidatures/$id.json");
    $quoi = (string) ($_GET['quoi'] ?? 'vocal');
    if ($quoi === 'photo' && !empty($x['photo'])) { $f = "$data/photos/" . basename((string) $x['photo']); $type = function_exists('mime_content_type') ? (string) @mime_content_type($f) : 'image/jpeg'; }
    elseif ($quoi === 'vocal' && !empty($x['vocal'])) { $f = "$data/candidatures/" . basename((string) $x['vocal']); $type = (string) ($x['vocal_type'] ?? 'audio/webm'); }
    else sortie(['ok' => false], 404);
    if (!is_file($f)) sortie(['ok' => false], 404);
    header('Content-Type: ' . $type); header('Content-Length: ' . filesize($f)); header('Cache-Control: private, max-age=3600');
    readfile($f); exit;
}
// Réponse directe à une demande, envoyée par e-mail (réponse du destinataire sur contact@)
if ($admin && $action === 'repondre') {
    $id = (string) ($_POST['id'] ?? '');
    if (!preg_match('/^\d{8}-\d{6}-[a-f0-9]{6}$/', $id)) sortie(['ok' => false, 'message' => 'demande introuvable'], 404);
    $f = "$data/candidatures/$id.json"; $x = lire($f);
    if (!$x) sortie(['ok' => false, 'message' => 'demande introuvable'], 404);
    $e = filter_var($x['email'] ?? '', FILTER_VALIDATE_EMAIL);
    if (!$e) sortie(['ok' => false, 'message' => 'Pas d\'e-mail dans cette demande (seulement un téléphone)'], 422);
    $texte = trim(str_replace(["\r\n", "\r"], "\n", mb_substr((string) ($_POST['texte'] ?? ''), 0, 5000)));
    if (mb_strlen($texte) < 5) sortie(['ok' => false, 'message' => 'Message vide'], 422);
    $sujet = trim((string) ($_POST['sujet'] ?? '')) ?: 'Ta demande à UNIFOOT TV';
    envoyerMail($e, mb_substr($sujet, 0, 150), $texte . "\n\nShamsh Awan\nUNIFOOTTV\n" . SITE);
    $x['reponses'][] = ['date' => date('c'), 'texte' => $texte];
    $x['brouillon'] = $texte;
    ecrire($f, $x);
    sortie(['ok' => true, 'candidature' => $x]);
}
// Reprise d'une ancienne demande reçue par e-mail (avant l'enregistrement sur le site), avec son vocal
if ($admin && $action === 'importer') {
    $src = preg_replace('/[^0-9]/', '', (string) ($_POST['source'] ?? ''));
    if ($src === '') sortie(['ok' => false, 'message' => 'source'], 422);
    $champsOk = ['type', 'nom', 'email', 'telephone', 'ville', 'region', 'club', 'role', 'profil', 'sujet', 'message', 'lien', 'disponibilite', 'participation', 'propose', 'invite_contact', 'concerne', 'accord_paris'];
    $c = [];
    foreach ($champsOk as $k) if (isset($_POST[$k]) && trim((string) $_POST[$k]) !== '') $c[$k] = mb_substr(trim((string) $_POST[$k]), 0, 5000);
    $cible = null;
    foreach (glob("$data/candidatures/*.json") ?: [] as $f) {
        $x = lire($f);
        if (($x['source'] ?? '') === $src) { $cible = $f; break; }
        if (($c['type'] ?? '') === 'contributeur' && !empty($c['email']) && strtolower($x['email'] ?? '') === strtolower($c['email'])) { $cible = $f; break; }
    }
    if ($cible) { $x = lire($cible); $id = $x['id']; }
    else {
        $t = strtotime((string) ($_POST['date'] ?? '')) ?: time();
        $id = date('Ymd-His', $t) . '-' . bin2hex(random_bytes(3));
        $x = ['id' => $id, 'date' => date('c', $t), 'statut' => 'nouvelle'] + $c;
        $cible = "$data/candidatures/$id.json";
    }
    $x['source'] = $src;
    $v = $_FILES['vocal'] ?? null;
    if (is_array($v) && ($v['error'] ?? 1) === UPLOAD_ERR_OK && $v['size'] < 15 * 1024 * 1024 && empty($x['vocal'])) {
        $ext = preg_match('/\.(webm|ogg|m4a|mp4)$/i', (string) $v['name'], $m) ? strtolower($m[1]) : 'webm';
        if (@move_uploaded_file($v['tmp_name'], "$data/candidatures/$id.$ext")) { $x['vocal'] = "$id.$ext"; $x['vocal_type'] = ($ext === 'm4a' || $ext === 'mp4') ? 'audio/mp4' : ($ext === 'ogg' ? 'audio/ogg' : 'audio/webm'); }
    }
    ecrire($cible, $x);
    sortie(['ok' => true, 'id' => $id, 'vocal' => !empty($x['vocal'])]);
}
// Brouillon de réponse préparé pour une demande (pré-rempli dans « Répondre », envoyé seulement par l'admin)
// Messagerie (rédaction) : liste des conversations, lecture, envoi
if ($admin && $action === 'discussions') {
    $l = [];
    foreach ($contributeurs as $e => $c) {
        if (in_array($e, ADMINS, true)) continue;
        $d = discussion($e); $m = $d['messages'] ?? []; $der = $m ? $m[count($m) - 1] : null;
        $l[] = ['email' => $e, 'nom' => $c['nom'] ?? $e, 'slug' => slugNom((string) ($c['nom'] ?? '')), 'photo' => is_file("$data/profils/" . hash('sha256', $e) . '.jpg'),
            'verifie' => identite($e, $c)['statut'] === 'verifiee', 'region' => $c['profil']['region'] ?? '', 'dernier' => $der, 'non_lus' => nonLus($d, 'redac'), 'nb' => count($m), 'archive' => !empty($c['archive'])];
    }
    usort($l, fn($a, $b) => strcmp((string) ($b['dernier']['date'] ?? ''), (string) ($a['dernier']['date'] ?? '')) ?: strcmp($a['nom'], $b['nom']));
    sortie(['ok' => true, 'discussions' => $l, 'non_lus' => array_sum(array_column($l, 'non_lus'))]);
}
if ($admin && $action === 'discussion_voir') {
    $e = strtolower(trim((string) ($_GET['email'] ?? '')));
    if (!isset($contributeurs[$e])) sortie(['ok' => false, 'message' => 'contributeur inconnu'], 404);
    $d = discussion($e); $d['lu_redac'] = date('c'); sauverDiscussion($d);
    sortie(['ok' => true, 'nom' => $contributeurs[$e]['nom'] ?? $e, 'messages' => $d['messages'], 'lu_contrib' => $d['lu_contrib'] ?? null]);
}
if ($admin && $action === 'discussion_ecrire' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $e = strtolower(trim((string) ($_POST['email'] ?? '')));
    if (!isset($contributeurs[$e])) sortie(['ok' => false, 'message' => 'contributeur inconnu'], 404);
    $t = texteMessage(); if (mb_strlen($t) < 2) sortie(['ok' => false, 'message' => 'Message vide'], 422);
    $d = discussion($e); $d['messages'][] = ['de' => 'redac', 'texte' => $t, 'date' => date('c')]; $d['lu_redac'] = date('c'); sauverDiscussion($d);
    $nom = explode(' ', trim((string) ($contributeurs[$e]['nom'] ?? '')))[0];
    envoyerMail($e, 'UNIFOOT TV : nouveau message de la rédaction', "Salut $nom,\n\n$t\n\n---\nPour répondre, va dans ton espace, onglet « 💬 Messages » : " . SITE . "/espace/#messages" . SIGNATURE_MAIL);
    sortie(['ok' => true, 'messages' => $d['messages']]);
}
// Réponse proposée par l'IA (Claude) pour une demande : lue par l'admin, jamais envoyée toute seule
const IA_MODELE = 'claude-sonnet-5-5';
function iaAppel(string $cle, string $systeme, string $message, int $max = 900): array {
    $ch = curl_init('https://api.anthropic.com/v1/messages');
    curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 60,
        CURLOPT_HTTPHEADER => ['content-type: application/json', 'anthropic-version: 2023-06-01', 'x-api-key: ' . $cle],
        CURLOPT_POSTFIELDS => json_encode(['model' => IA_MODELE, 'max_tokens' => $max, 'system' => $systeme, 'messages' => [['role' => 'user', 'content' => $message]]], JSON_UNESCAPED_UNICODE)]);
    $brut = curl_exec($ch); $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    $j = json_decode((string) $brut, true) ?: [];
    $txt = '';
    foreach ($j['content'] ?? [] as $b) if (($b['type'] ?? '') === 'text') $txt .= $b['text'];
    return ['code' => $code, 'texte' => trim($txt), 'erreur' => $j['error']['message'] ?? ''];
}
if ($admin && $action === 'ia_config' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $cle = trim((string) ($_POST['cle'] ?? ''));
    if (!preg_match('/^sk-ant-[A-Za-z0-9_\-]{20,}$/', $cle)) sortie(['ok' => false, 'message' => 'Ce n’est pas une clé API Anthropic (elle commence par sk-ant-).'], 422);
    $t = iaAppel($cle, 'Réponds juste OK.', 'Test', 5);
    if ($t['code'] !== 200) sortie(['ok' => false, 'message' => 'Anthropic refuse cette clé' . ($t['erreur'] ? ' : ' . $t['erreur'] : '.')], 422);
    ecrire("$data/ia.json", ['cle' => $cle, 'date' => date('c')]);
    sortie(['ok' => true]);
}
if ($admin && $action === 'ia_reponse' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $cle = (string) (lire("$data/ia.json")['cle'] ?? '');
    if ($cle === '') sortie(['ok' => false, 'cle' => false, 'message' => 'Clé API Anthropic manquante'], 428);
    $id = (string) ($_POST['id'] ?? '');
    if (!preg_match('/^\d{8}-\d{6}-[a-f0-9]{6}$/', $id)) sortie(['ok' => false, 'message' => 'demande introuvable'], 404);
    $x = lire("$data/candidatures/$id.json");
    if (!$x) sortie(['ok' => false, 'message' => 'demande introuvable'], 404);
    $types = ['sujet' => 'propose un sujet pour l’émission', 'temoignage' => 'veut témoigner dans l’émission', 'topbut' => 'envoie un top but (vidéo)', 'photo' => 'envoie une photo', 'invite' => 'propose un invité pour l’émission', 'contributeur' => 'veut écrire des articles pour le site (contributeur)', 'chroniqueur' => 'veut rejoindre l’équipe de l’émission (chroniqueur)'];
    $champs = ['nom' => 'Nom', 'ville' => 'Ville', 'region' => 'Région', 'club' => 'Club', 'role' => 'Rôle', 'profil' => 'Profil', 'sujet' => 'Sujet', 'message' => 'Message', 'lien' => 'Lien envoyé', 'disponibilite' => 'Disponibilités', 'participation' => 'Participation', 'propose' => 'Propose', 'invite_contact' => 'Contact de l’invité', 'concerne' => 'Concerne', 'accord_paris' => 'Accord pour venir tourner à Paris', 'date' => 'Reçue le'];
    $d = 'Type de demande : la personne ' . ($types[$x['type'] ?? 'contributeur'] ?? ($x['type'] ?? '')) . "\n";
    foreach ($champs as $k => $l) if (!empty($x[$k]) && is_scalar($x[$k])) $d .= "$l : " . mb_substr((string) $x[$k], 0, 2000) . "\n";
    if (!empty($x['vocal'])) $d .= "Elle a aussi laissé un message vocal (pas encore transcrit).\n";
    if (!empty($x['photo'])) $d .= "Elle a joint une photo.\n";
    if (!empty($x['avis'])) $d .= "Note interne de Shamsh (ne pas citer) : " . $x['avis'] . "\n";
    foreach ($x['reponses'] ?? [] as $r) $d .= "\nRéponse déjà envoyée par Shamsh le " . substr((string) $r['date'], 0, 10) . " :\n" . mb_substr((string) $r['texte'], 0, 1500) . "\n";
    $fil = trim(mb_substr((string) ($_POST['fil'] ?? ''), 0, 12000));
    if ($fil !== '') $d .= "\nÉchanges par mail avec cette personne (du plus ancien au plus récent) :\n$fil\n";
    $sys = "Tu écris, à la place de Shamsh Awan, fondateur d’UNIFOOT TV (le média du football amateur, émission Kick in the Foot Amateur sur YouTube, site unifoottv.fr), la réponse par mail à une personne qui a fait une demande sur la page Participer du site.\n"
        . "Ce qu’il faut savoir : les émissions se tournent à Paris ; les frais de déplacement des invités et intervenants sont à leur charge ; pour un sujet ou un témoignage, on peut aussi intervenir à distance (téléphone ou visio). Les contributeurs écrivent des articles depuis leur espace sur unifoottv.fr, l’identité de chacun est vérifiée (selfie avec un code), ils touchent 30 % des revenus pub de leurs articles (peu pour l’instant, on le fait surtout par passion), et chaque article validé est publié sur le site puis partagé sur nos réseaux. La programmation des invités est gérée avec Alexis (programmation@unifoottv.fr).\n"
        . "Règles : écris en français, tutoiement, ton direct, chaleureux et pro, phrases courtes. Commence par « Salut Prénom, » (prénom seul). Réponds précisément à ce que la personne demande ou propose, et donne la prochaine étape concrète (ce qu’elle doit envoyer, quand, comment). S’il y a déjà des échanges, réponds à son dernier message, sans répéter ce qui a déjà été dit. N’invente aucune date, aucun prix ni aucune promesse : si une info manque, pose-lui la question. N’utilise jamais le tiret long (—). Pas de signature (elle est ajoutée automatiquement). Pas d’objet. Réponds uniquement avec le texte du mail.";
    $r = iaAppel($cle, $sys, $d);
    if ($r['code'] === 401) sortie(['ok' => false, 'cle' => false, 'message' => 'La clé API Anthropic ne marche plus : remets-en une.'], 428);
    if ($r['code'] !== 200 || $r['texte'] === '') sortie(['ok' => false, 'message' => 'L’IA n’a pas pu répondre' . ($r['erreur'] ? ' : ' . $r['erreur'] : '. Réessaie dans un instant.')], 502);
    $texte = str_replace(['—', '–'], [',', '-'], $r['texte']);
    sortie(['ok' => true, 'texte' => $texte]);
}
if ($admin && $action === 'brouillon') {
    $id = (string) ($_POST['id'] ?? '');
    if (!preg_match('/^\d{8}-\d{6}-[a-f0-9]{6}$/', $id)) sortie(['ok' => false, 'message' => 'demande introuvable'], 404);
    $f = "$data/candidatures/$id.json"; $x = lire($f);
    if (!$x) sortie(['ok' => false, 'message' => 'demande introuvable'], 404);
    $x['brouillon'] = trim(str_replace(["\r\n", "\r"], "\n", mb_substr((string) ($_POST['texte'] ?? ''), 0, 5000)));
    if (isset($_POST['avis'])) $x['avis'] = mb_substr(trim((string) $_POST['avis']), 0, 600);
    ecrire($f, $x);
    sortie(['ok' => true]);
}
// Demande hors contributeur marquée comme traitée (sans réponse)
if ($admin && $action === 'candidature' && ($_REQUEST['decision'] ?? '') === 'rouvrir') {
    $id = basename((string) ($_REQUEST['id'] ?? '')); $f = "$data/candidatures/$id.json"; $x = lire($f);
    if (!$x) sortie(['ok' => false, 'message' => 'demande introuvable'], 404);
    $x['statut'] = 'nouvelle'; ecrire($f, $x); sortie(['ok' => true, 'candidature' => $x]);
}
// Réponse par mail lue, pas besoin d'y répondre : on ne la signale plus comme « nouvelle réponse »
if ($admin && $action === 'candidature' && ($_REQUEST['decision'] ?? '') === 'vu') {
    $id = basename((string) ($_REQUEST['id'] ?? '')); $f = "$data/candidatures/$id.json"; $x = lire($f);
    if (!$x) sortie(['ok' => false, 'message' => 'demande introuvable'], 404);
    $x['vu_le'] = date('c'); ecrire($f, $x); sortie(['ok' => true, 'candidature' => $x]);
}
if ($admin && $action === 'candidature' && ($_REQUEST['decision'] ?? '') === 'traiter') {
    $id = basename((string) ($_REQUEST['id'] ?? '')); $f = "$data/candidatures/$id.json"; $x = lire($f);
    if (!$x) sortie(['ok' => false, 'message' => 'demande introuvable'], 404);
    $x['statut'] = 'traitee'; ecrire($f, $x); sortie(['ok' => true, 'candidature' => $x]);
}
if ($admin && $action === 'candidature') {
    $id = basename((string) ($_REQUEST['id'] ?? ''));
    $f = "$data/candidatures/$id.json";
    $x = lire($f);
    if (!$x) sortie(['ok' => false, 'message' => 'candidature introuvable'], 404);
    $dec = (string) ($_REQUEST['decision'] ?? '');
    if ($dec === 'accepter') {
        $e = strtolower(trim((string) ($x['email'] ?? '')));
        if (!filter_var($e, FILTER_VALIDATE_EMAIL)) sortie(['ok' => false, 'message' => 'Pas d\'e-mail valide dans la candidature : ajoute-le à la main'], 422);
        $nom = trim((string) ($_REQUEST['nom'] ?? ($x['nom'] ?? '')));
        if ($nom === '') sortie(['ok' => false, 'message' => 'nom manquant'], 422);
        $contributeurs[$e] = ($contributeurs[$e] ?? []) + ['nom' => $nom, 'part' => 0.3, 'depuis' => date('Y-m-d'), 'profil' => ['region' => (string) ($x['region'] ?? '')]];
        ecrire("$data/contributeurs.json", $contributeurs);
        $lien = lienConnexion($e, DUREE_LIEN_BIENVENUE);
        envoyerMail($e, 'Bienvenue chez les contributeurs UNIFOOT TV !', "Salut $nom,

Bonne nouvelle : ta candidature est acceptée, tu fais maintenant partie des contributeurs d'UNIFOOT TV !

Voici ton lien pour entrer dans ton espace (valable 7 jours) :
$lien

Ensuite, tu te connectes sur " . SITE . "/espace/ avec ton e-mail : tu reçois un lien de connexion (ou tu crées un mot de passe dans « Mon profil »).

Tes premières étapes :
1. Lis et accepte l'accord de contribution (2 minutes).
2. Complète ton profil : ta vraie photo (elle s'affiche dans un petit rond sous chacun de tes articles), ta bio et ta région.
3. Fais ta vérification d'identité, dans le même onglet : un selfie en tenant une feuille avec ton code écrit à la main. Il reste privé et il est supprimé dès que ton identité est vérifiée.
4. Lis les 8 règles pour être publié (en haut de l'onglet « Écrire »), puis lance ton premier article. Il s'enregistre tout seul.

Pour les photos au téléphone : toujours à l'horizontale, 3 à 5 photos (une action, un moment fort, l'ambiance, le club), jamais d'enfant reconnaissable sans l'accord des parents, et toujours le nom du photographe.

On relit chaque article et on te répond sous 48 h. Bienvenue dans l'équipe !" . SIGNATURE_MAIL);
        $x['statut'] = 'acceptee';
    } elseif ($dec === 'refuser') {
        $x['statut'] = 'refusee';
        $e = filter_var($x['email'] ?? '', FILTER_VALIDATE_EMAIL);
        if ($e && ($_REQUEST['prevenir'] ?? '1') === '1') envoyerMail($e, 'Ta candidature UNIFOOT TV', "Salut " . ($x['nom'] ?? '') . ",

Merci pour ta candidature comme contributeur UNIFOOT TV. On ne peut pas la retenir pour le moment, souvent parce que ta région est déjà couverte.

On garde ton contact et on revient vers toi dès qu'une place se libère." . SIGNATURE_MAIL);
    } else sortie(['ok' => false, 'message' => 'décision'], 422);
    $x['decision_date'] = date('c');
    ecrire($f, $x);
    sortie(['ok' => true, 'candidature' => $x]);
}
if ($admin && in_array($action, ['photo_voir', 'auteur', 'auteur_photo', 'classement'], true)) { /* traité plus bas */ }
elseif ($admin) {
    if ($action === 'contributeur') {
        $e = strtolower(trim((string) ($_GET['email'] ?? '')));
        if (!filter_var($e, FILTER_VALIDATE_EMAIL)) sortie(['ok' => false, 'message' => 'email'], 422);
        if (($_GET['supprimer'] ?? '') === '1') unset($contributeurs[$e]);
        else $contributeurs[$e] = ['nom' => trim((string) ($_GET['nom'] ?? ($contributeurs[$e]['nom'] ?? ''))), 'part' => (float) ($_GET['part'] ?? ($contributeurs[$e]['part'] ?? 0.3)), 'depuis' => $contributeurs[$e]['depuis'] ?? date('Y-m-d')];
        ecrire("$data/contributeurs.json", $contributeurs);
    } elseif ($action === 'rpm') {
        $r = lire("$data/rpm.json");
        $m = (string) ($_GET['mois'] ?? '');
        if (!preg_match('/^\d{4}-\d{2}$/', $m)) sortie(['ok' => false, 'message' => 'mois'], 422);
        $r[$m] = round((float) ($_GET['rpm'] ?? 0), 3);
        ksort($r);
        ecrire("$data/rpm.json", $r);
    } elseif ($action === 'paiement') {
        $e = strtolower(trim((string) ($_GET['email'] ?? '')));
        if (!isset($contributeurs[$e])) sortie(['ok' => false, 'message' => 'contributeur inconnu'], 404);
        $p = lire("$data/paiements.json");
        $p[$e][] = ['date' => date('Y-m-d'), 'montant' => round((float) ($_GET['montant'] ?? 0), 2), 'note' => (string) ($_GET['note'] ?? '')];
        ecrire("$data/paiements.json", $p);
    }
    $vue = [];
    foreach ($contributeurs as $e => $c) if (($c['identite']['statut'] ?? '') === 'verifiee') @unlink("$data/identite/" . hash('sha256', $e) . '.jpg');
    foreach ($contributeurs as $e => $c) $vue[$e] = stats($e, $c) + ['a_relire' => count(array_filter(soumissions($e), fn($x) => $x['statut'] === 'envoye')), 'relances' => relancesDe($e), 'vu' => (int) (lire("$data/presence.json")[$e] ?? 0), 'archive' => $c['archive'] ?? null];
    sortie(['ok' => true, 'rpm' => lire("$data/rpm.json"), 'contributeurs' => $vue, 'admins' => ADMINS]);
}

// ===== Classement du mois (public : noms, région et vues ; l'e-mail n'est jamais renvoyé) =====
// ===== Images des actus déposées avec un jeton (puis récupérées par la mise en ligne automatique) =====
if ($action === 'depot_image' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    header('Access-Control-Allow-Origin: *');
    $l = lire("$data/depot_jetons.json");
    if (($l[hash('sha256', (string) ($_POST['t'] ?? ''))] ?? 0) < time()) sortie(['ok' => false], 403);
    $nom = preg_replace('/[^a-z0-9-]/', '', strtolower((string) ($_POST['nom'] ?? '')));
    $f = $_FILES['image'] ?? null;
    if ($nom === '' || !$f || ($f['error'] ?? 1) !== UPLOAD_ERR_OK || $f['size'] > PHOTO_MAX_OCTETS) sortie(['ok' => false], 422);
    $img = @imagecreatefromstring((string) file_get_contents($f['tmp_name']));
    if (!$img) sortie(['ok' => false], 415);
    if (!is_dir("$data/depot")) @mkdir("$data/depot", 0750, true);
    imagejpeg($img, "$data/depot/$nom.jpg", 92);
    sortie(['ok' => true, 'nom' => $nom]);
}
if ($action === 'depot_voir') {
    $nom = preg_replace('/[^a-z0-9-]/', '', strtolower((string) ($_GET['nom'] ?? '')));
    $c = "$data/depot/$nom.jpg";
    if ($nom === '' || !is_file($c)) sortie(['ok' => false], 404);
    header('Content-Type: image/jpeg'); header('Content-Length: ' . filesize($c)); readfile($c); exit;
}
// ===== Mise en ligne automatique des articles validés (appelé par GitHub, toutes les 15 min) =====
// Le contenu d'un article validé est destiné à être public : pas de secret ici, et jamais d'e-mail renvoyé.
if ($action === 'a_publier') {
    $l = [];
    foreach (soumissions() as $x) {
        if (($x['statut'] ?? '') !== 'valide') continue;
        $l[] = ['id' => $x['id'], 'slug' => $x['slug'] ?? (date('Y-m-d') . '-' . substr(slugNom((string) $x['titre']), 0, 70)), 'titre' => $x['titre'], 'chapo' => $x['chapo'] ?? '', 'texte' => $x['texte'],
            'auteur' => $contributeurs[$x['email']]['nom'] ?? 'Rédaction', 'region' => $x['region'] ?? '', 'club' => $x['club'] ?? '', 'propre_club' => !empty($x['propre_club']),
            'photos' => array_map(fn($p) => ['f' => $p['f'], 'credit' => $p['credit'] ?? ''], $x['photos'] ?? []), 'valide_le' => $x['valide_le'] ?? $x['maj']];
    }
    $ret = [];
    foreach (soumissions() as $x) if (($x['statut'] ?? '') === 'retire' && !empty($x['slug']) && empty($x['retire_fait'])) $ret[] = ['id' => $x['id'], 'slug' => $x['slug']];
    sortie(['ok' => true, 'articles' => $l, 'retirer' => $ret]);
}
if ($action === 'publies_infos') { // articles déjà en ligne : chapô complet et photos (infos publiques), pour remettre à jour le site
    $l = [];
    foreach (soumissions() as $x) if (($x['statut'] ?? '') === 'publie' && !empty($x['slug']))
        $l[] = ['id' => $x['id'], 'slug' => $x['slug'], 'chapo' => $x['chapo'] ?? '', 'photos' => array_map(fn($p) => ['f' => $p['f'], 'credit' => $p['credit'] ?? ''], $x['photos'] ?? [])];
    sortie(['ok' => true, 'articles' => $l]);
}
if ($action === 'photo_pub') {
    $x = soumission((string) ($_GET['id'] ?? ''));
    $f = basename((string) ($_GET['f'] ?? ''));
    if (!$x || !in_array($x['statut'] ?? '', ['valide', 'publie'], true) || !in_array($f, array_column($x['photos'] ?? [], 'f'), true)) sortie(['ok' => false], 404);
    $c = "$data/soumissions/{$x['id']}/$f";
    if (!is_file($c)) sortie(['ok' => false], 404);
    header('Content-Type: ' . (function_exists('mime_content_type') ? (string) @mime_content_type($c) : 'image/jpeg')); header('Content-Length: ' . filesize($c));
    readfile($c); exit;
}
// Article retiré du site : le workflow confirme une fois la page supprimée
if ($action === 'confirmer_retrait') {
    $x = soumission((string) ($_REQUEST['id'] ?? ''));
    if (!$x || ($x['statut'] ?? '') !== 'retire' || empty($x['slug'])) sortie(['ok' => false], 404);
    if (is_file(($_SERVER['DOCUMENT_ROOT'] ?? '') . '/actualites/' . $x['slug'] . '/index.html')) sortie(['ok' => false, 'message' => 'page encore en ligne'], 409);
    $x['retire_fait'] = date('c'); sauverSoumission($x); sortie(['ok' => true]);
}
// Une fois la page en ligne : statut « publié » et mail au contributeur (une seule fois)
/** Article validé dont la page est en ligne : passe en « publié » et prévient le contributeur. */
function confirmerPublication(array $x): bool {
    global $contributeurs;
    if (($x['statut'] ?? '') !== 'valide' || empty($x['slug'])) return false;
    $page = ($_SERVER['DOCUMENT_ROOT'] ?? '') . '/actualites/' . $x['slug'] . '/index.html';
    clearstatcache(true, $page);
    if (!is_file($page)) return false;
    $x['statut'] = 'publie'; $x['lien'] = SITE . '/actualites/' . $x['slug'] . '/';
    $x['historique'][] = ['date' => date('c'), 'statut' => 'publie'];
    sauverSoumission($x);
    $nom = $contributeurs[$x['email']]['nom'] ?? '';
    envoyerMail($x['email'], 'UNIFOOT TV : ton article est en ligne !', "Salut $nom,\n\nTon article « {$x['titre']} » est en ligne !\n\n{$x['lien']}\n\nPartage-le à ton club et à tes proches : chaque lecture compte dans ta cagnotte.\n\nTon espace : " . SITE . "/espace/" . SIGNATURE_MAIL);
    return true;
}
if ($action === 'confirmer') {
    $x = soumission((string) ($_REQUEST['id'] ?? ''));
    if (!$x || ($x['statut'] ?? '') !== 'valide' || empty($x['slug'])) sortie(['ok' => false], 404);
    if (!confirmerPublication($x)) sortie(['ok' => false, 'message' => 'page pas encore en ligne'], 409);
    sortie(['ok' => true]);
}
if ($action === 'classement') {
    $mois = preg_match('/^\d{4}-\d{2}$/', (string) ($_GET['mois'] ?? '')) ? (string) $_GET['mois'] : date('Y-m');
    $prec = date('Y-m', strtotime("$mois-01 -1 month"));
    $pub = fn($l) => array_map(fn($x) => array_diff_key($x, ['email' => 1]), array_slice(array_values(array_filter($l, fn($x) => $x['vues'] > 0 || $x['verifie'])), 0, 50));
    header('Cache-Control: public, max-age=120');
    sortie(['ok' => true, 'mois' => $mois, 'top' => $pub(classement($mois, $contributeurs)), 'mois_precedent' => $prec, 'gagnant_precedent' => $pub(array_values(array_filter(classement($prec, $contributeurs), fn($x) => $x['vues'] > 0)))[0] ?? null]);
}

// ===== Page auteur (public) =====
if ($action === 'auteur' || $action === 'auteur_photo') {
    $slug = slugNom((string) ($_GET['slug'] ?? ''));
    foreach ($contributeurs as $e => $c) {
        if (slugNom($c['nom']) !== $slug) continue;
        if ($action === 'auteur') { header('Cache-Control: public, max-age=300'); sortie(['ok' => true] + profilPublic($e, $c)); }
        $f = "$data/profils/" . hash('sha256', $e) . '.jpg';
        if (!is_file($f)) sortie(['ok' => false], 404);
        header('Content-Type: image/jpeg'); header('Cache-Control: public, max-age=3600'); readfile($f); exit;
    }
    sortie(['ok' => false], 404);
}

// ===== Demande de lien de connexion =====
if ($action === 'lien' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $e = strtolower(trim((string) ($_POST['email'] ?? '')));
    // Limite : 5 demandes par heure et par adresse IP
    $rl = "$data/rate-espace-" . hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '') . date('Y-m-d-H'));
    $n = is_file($rl) ? (int) file_get_contents($rl) : 0;
    if ($n >= 5) sortie(['ok' => false, 'message' => 'Trop de demandes, réessaie dans une heure'], 429);
    @file_put_contents($rl, (string) ($n + 1));
    foreach (glob("$data/rate-espace-*") ?: [] as $f) if (filemtime($f) < time() - 7200) @unlink($f);
    // Même réponse que l'adresse soit connue ou non (on ne dévoile pas qui est contributeur)
    if (filter_var($e, FILTER_VALIDATE_EMAIL) && isset($contributeurs[$e])) {
        $jeton = bin2hex(random_bytes(24));
        ecrire("$data/jetons/" . hash('sha256', $jeton) . '.json', ['email' => $e, 'exp' => time() + DUREE_LIEN]);
        $lien = SITE . '/espace/?t=' . $jeton;
        $corps = "Salut {$contributeurs[$e]['nom']},\n\nVoici ton lien pour entrer dans ton espace contributeur UNIFOOT TV (valable 30 minutes) :\n\n$lien\n\nSi tu n'as rien demandé, ignore ce message.\n\nL'équipe UNIFOOT TV";
        @mail($e, '=?UTF-8?B?' . base64_encode('Ton lien de connexion UNIFOOT TV') . '?=', $corps,
            implode("\r\n", ['From: UNIFOOT TV <' . EXPEDITEUR . '>', 'MIME-Version: 1.0', 'Content-Type: text/plain; charset=UTF-8', 'Content-Transfer-Encoding: 8bit']), '-f' . EXPEDITEUR);
    }
    foreach (glob("$data/jetons/*.json") ?: [] as $f) if (filemtime($f) < time() - DUREE_LIEN) @unlink($f);
    sortie(['ok' => true]);
}

function ouvrirSession(string $email): void {
    global $data;
    $sid = bin2hex(random_bytes(32));
    ecrire("$data/sessions/" . hash('sha256', $sid) . '.json', ['email' => $email, 'exp' => time() + DUREE_SESSION]);
    setcookie('uftv_espace', $sid, ['expires' => time() + DUREE_SESSION, 'path' => '/api/', 'secure' => true, 'httponly' => true, 'samesite' => 'Strict']);
    foreach (glob("$data/sessions/*.json") ?: [] as $s) if (filemtime($s) < time() - DUREE_SESSION) @unlink($s);
}

// ===== Connexion par e-mail + mot de passe (pour les comptes qui en ont défini un) =====
if ($action === 'connexion' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $e = strtolower(trim((string) ($_POST['email'] ?? '')));
    // Limite : 8 essais par heure par adresse IP et 8 par compte
    $cles = ["$data/rate-mdp-" . hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '') . date('Y-m-d-H')), "$data/rate-mdp-" . hash('sha256', $e . date('Y-m-d-H'))];
    foreach ($cles as $rl) if ((is_file($rl) ? (int) file_get_contents($rl) : 0) >= 8) sortie(['ok' => false, 'message' => 'Trop d\'essais, réessaie dans une heure ou demande un lien par e-mail'], 429);
    $c = $contributeurs[$e] ?? null;
    if (!$c || empty($c['mdp']) || !password_verify((string) ($_POST['mdp'] ?? ''), $c['mdp'])) {
        foreach ($cles as $rl) @file_put_contents($rl, (string) ((is_file($rl) ? (int) file_get_contents($rl) : 0) + 1));
        foreach (glob("$data/rate-mdp-*") ?: [] as $f) if (filemtime($f) < time() - 7200) @unlink($f);
        sortie(['ok' => false, 'message' => 'E-mail ou mot de passe incorrect'], 401);
    }
    ouvrirSession($e);
    sortie(['ok' => true]);
}

// ===== Lien cliqué : ouverture de la session =====
if ($action === 'entrer') {
    $f = "$data/jetons/" . hash('sha256', (string) ($_GET['t'] ?? '')) . '.json';
    $j = lire($f);
    @unlink($f);
    if (!$j || ($j['exp'] ?? 0) < time() || !isset($contributeurs[$j['email']])) sortie(['ok' => false, 'message' => 'Lien expiré ou déjà utilisé'], 401);
    ouvrirSession($j['email']);
    sortie(['ok' => true]);
}


if ($action === 'sortir') {
    if ($sid !== '') @unlink($sf);
    setcookie('uftv_espace', '', ['expires' => 1, 'path' => '/api/', 'secure' => true, 'httponly' => true, 'samesite' => 'Strict']);
    sortie(['ok' => true]);
}
// Messagerie (contributeur) : sa conversation avec la rédaction
if ($action === 'msg_fil' || $action === 'msg_envoyer') {
    if (!$connecte) sortie(['ok' => false], 401);
    $e = $session['email']; $d = discussion($e);
    if ($action === 'msg_envoyer') {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') sortie(['ok' => false], 405);
        $t = texteMessage(); if (mb_strlen($t) < 2) sortie(['ok' => false, 'message' => 'Ton message est vide'], 422);
        $d['messages'][] = ['de' => 'contrib', 'texte' => $t, 'date' => date('c')];
        $nom = $contributeurs[$e]['nom'] ?? $e;
        $dm = lire("$data/derniers_mails.json"); $cleM = "$e|message";
        if (time() - (int) ($dm[$cleM] ?? 0) > 900) { $dm[$cleM] = time(); ecrire("$data/derniers_mails.json", $dm);
            envoyerMail(DESTINATAIRE, "💬 Message de $nom (contributeur)", "$nom t'a écrit depuis son espace :\n\n$t\n\nRéponds-lui dans la rédaction, onglet « 💬 Messages » : " . SITE . "/espace/?admin#messages"); }
    }
    $d['lu_contrib'] = date('c'); sauverDiscussion($d);
    sortie(['ok' => true, 'messages' => $d['messages'], 'lu_redac' => $d['lu_redac'] ?? null]);
}
if ($action === 'moi') {
    if (!$connecte) sortie(['ok' => false], 401);
    sortie(['ok' => true, 'est_admin' => in_array($session['email'], ADMINS, true), 'msg_non_lus' => nonLus(discussion($session['email']), 'contrib'), 'a_mdp' => !empty($contributeurs[$session['email']]['mdp'])] + stats($session['email'], $contributeurs[$session['email']]) + ['soumissions' => soumissions($session['email'])]);
}

// ===== Accord et profil (contributeur connecté) =====
if ($action === 'mdp') {
    if (!$connecte) sortie(['ok' => false], 401);
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') sortie(['ok' => false], 405);
    $m = (string) ($_POST['mdp'] ?? '');
    if (mb_strlen($m) < 10) sortie(['ok' => false, 'message' => 'Au moins 10 caractères'], 422);
    $contributeurs[$session['email']]['mdp'] = password_hash($m, PASSWORD_DEFAULT);
    ecrire("$data/contributeurs.json", $contributeurs);
    sortie(['ok' => true]);
}
if (in_array($action, ['accepter_accord', 'profil', 'profil_photo', 'identite_selfie'], true)) {
    if (!$connecte) sortie(['ok' => false], 401);
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') sortie(['ok' => false], 405);
    $e = $session['email'];
    if ($action === 'accepter_accord') {
        $contributeurs[$e]['accord'] = ['version' => ACCORD_VERSION, 'date' => date('c'), 'ip' => hash('sha256', $_SERVER['REMOTE_ADDR'] ?? '')];
    } elseif ($action === 'profil') {
        $liens = [];
        foreach (['instagram', 'x', 'linkedin', 'site'] as $k) {
            $v = trim((string) ($_POST[$k] ?? ''));
            if ($v !== '' && !preg_match('#^https?://#', $v)) $v = 'https://' . ltrim($v, '@/');
            if ($v !== '' && filter_var($v, FILTER_VALIDATE_URL)) $liens[$k] = mb_substr($v, 0, 200);
        }
        $contributeurs[$e]['profil'] = ['bio' => texteChamp('bio', 400), 'region' => texteChamp('region', 80), 'liens' => $liens];
    } elseif ($action === 'identite_selfie') {
        $f = $_FILES['photo'] ?? null;
        if (!$f || ($f['error'] ?? 1) !== UPLOAD_ERR_OK || $f['size'] > PHOTO_MAX_OCTETS) sortie(['ok' => false, 'message' => 'Photo trop lourde ou envoi raté'], 422);
        $img = @imagecreatefromstring((string) file_get_contents($f['tmp_name']));
        if (!$img) sortie(['ok' => false, 'message' => 'Format non reconnu (JPG ou PNG)'], 415);
        $w = imagesx($img); $h = imagesy($img); $r = min(1, 1400 / max($w, $h));
        $out = imagecreatetruecolor((int) ($w * $r), (int) ($h * $r));
        imagecopyresampled($out, $img, 0, 0, 0, 0, (int) ($w * $r), (int) ($h * $r), $w, $h);
        if (!is_dir("$data/identite")) @mkdir("$data/identite", 0750, true);
        imagejpeg($out, "$data/identite/" . hash('sha256', $e) . '.jpg', 85);
        $contributeurs[$e]['identite'] = ['statut' => 'a_verifier', 'date' => date('c')];
    } else {
        $f = $_FILES['photo'] ?? null;
        if (!$f || ($f['error'] ?? 1) !== UPLOAD_ERR_OK || $f['size'] > PHOTO_MAX_OCTETS) sortie(['ok' => false, 'message' => 'Photo trop lourde ou envoi raté'], 422);
        $img = @imagecreatefromstring((string) file_get_contents($f['tmp_name']));
        if (!$img) sortie(['ok' => false, 'message' => 'Format non reconnu (JPG ou PNG)'], 415);
        $w = imagesx($img); $h = imagesy($img); $c = min($w, $h);
        $out = imagecreatetruecolor(400, 400);
        imagecopyresampled($out, $img, 0, 0, (int) (($w - $c) / 2), (int) (($h - $c) / 2), 400, 400, $c, $c);
        imagejpeg($out, "$data/profils/" . hash('sha256', $e) . '.jpg', 85);
        // Nouvelle tête après vérification : la rédaction recontrôle que c'est bien la même personne
        // Le selfie a été supprimé à la vérification : on lui en redemande un pour comparer avec la nouvelle photo
        if (($contributeurs[$e]['identite']['statut'] ?? '') === 'verifiee') {
            $contributeurs[$e]['identite'] = ['statut' => 'aucune', 'date' => date('c'), 'note' => 'Photo de profil changée après vérification : nouveau selfie demandé'];
            $id = identite($e, $contributeurs[$e]);
            envoyerMail($e, 'UNIFOOT TV : nouveau selfie à faire', "Salut {$contributeurs[$e]['nom']},\n\nTu as changé ta photo de profil. Pour garder ton badge vérifié, refais ta vérification d'identité dans ton espace (onglet « Mon profil ») : une photo de toi, visage bien visible, qui tient une feuille avec ton code {$id['code']} écrit à la main.\n\nC'est rapide, et ton selfie est supprimé dès qu'il est validé.\n\nTon espace : " . SITE . "/espace/" . SIGNATURE_MAIL);
        }
    }
    ecrire("$data/contributeurs.json", $contributeurs);
    sortie(['ok' => true] + stats($e, $contributeurs[$e]));
}

// ===== Photo d'une soumission (contributeur propriétaire ou admin) =====
if ($action === 'photo_voir') {
    $x = soumission((string) ($_GET['id'] ?? ''));
    $f = basename((string) ($_GET['f'] ?? ''));
    if (!$x || !($admin || ($connecte && $x['email'] === $session['email']))) sortie(['ok' => false], 403);
    $chemin = "$data/soumissions/{$x['id']}/$f";
    if (!is_file($chemin)) sortie(['ok' => false], 404);
    $types = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'heic' => 'image/heic'];
    header('Content-Type: ' . ($types[pathinfo($f, PATHINFO_EXTENSION)] ?? 'application/octet-stream'));
    header('Cache-Control: private, max-age=86400');
    readfile($chemin);
    exit;
}

// ===== Écrire un article (contributeur connecté) =====
if (in_array($action, ['mes_articles', 'enregistrer', 'photo', 'photo_suppr', 'envoyer', 'supprimer'], true)) {
    if (!$connecte) sortie(['ok' => false], 401);
    $email = $session['email'];
    if ($action === 'mes_articles') sortie(['ok' => true, 'soumissions' => soumissions($email)]);
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') sortie(['ok' => false], 405);

    $id = (string) ($_POST['id'] ?? '');
    $x = $id !== '' ? soumission($id) : [];
    if ($id !== '' && (!$x || $x['email'] !== $email)) sortie(['ok' => false, 'message' => 'Article introuvable'], 404);
    $modifiable = !$x || in_array($x['statut'], ['brouillon', 'a_corriger'], true);

    if ($action === 'enregistrer') {
        if (!$modifiable) sortie(['ok' => false, 'message' => 'Cet article est déjà envoyé, il ne peut plus être modifié'], 409);
        if (!$x) {
            if (count(array_filter(soumissions($email), fn($s) => $s['statut'] === 'brouillon')) >= 10) sortie(['ok' => false, 'message' => 'Tu as déjà 10 brouillons : envoie ou supprime-en un'], 429);
            $x = ['id' => substr(bin2hex(random_bytes(8)), 0, 16), 'email' => $email, 'statut' => 'brouillon', 'cree' => date('c'), 'photos' => [], 'historique' => [['date' => date('c'), 'statut' => 'brouillon']]];
        }
        foreach (['titre' => 160, 'chapo' => 400, 'texte' => 20000, 'region' => 80, 'club' => 120, 'source' => 300] as $k => $max) $x[$k] = texteChamp($k, $max);
        $x['type'] = ($_POST['type'] ?? '') === 'photos' ? 'photos' : 'article';
        $x['propre_club'] = ($_POST['propre_club'] ?? '') === '1';
        $x['accord_photo'] = ($_POST['accord_photo'] ?? '') === '1';
        $x['demande_illustration'] = false; // plus d'illustration IA pour les contributeurs : une vraie photo est obligatoire
        if (isset($_POST['credits']) && is_array($c = json_decode((string) $_POST['credits'], true)))
            foreach ($x['photos'] as $i => $p) if (isset($c[$p['f']])) $x['photos'][$i]['credit'] = mb_substr(trim((string) $c[$p['f']]), 0, 120);
        sauverSoumission($x);
        sortie(['ok' => true, 'soumission' => $x]);
    }
    if (!$x) sortie(['ok' => false, 'message' => 'Enregistre d\'abord ton brouillon'], 422);

    if ($action === 'photo') {
        if (!$modifiable) sortie(['ok' => false, 'message' => 'Article déjà envoyé'], 409);
        if (count($x['photos']) >= MAX_PHOTOS) sortie(['ok' => false, 'message' => 'Maximum ' . MAX_PHOTOS . ' photos'], 422);
        $f = $_FILES['photo'] ?? null;
        if (!$f || ($f['error'] ?? 1) !== UPLOAD_ERR_OK || $f['size'] > PHOTO_MAX_OCTETS) sortie(['ok' => false, 'message' => 'Photo trop lourde (12 Mo maximum) ou envoi raté'], 422);
        $mime = function_exists('mime_content_type') ? (string) @mime_content_type($f['tmp_name']) : '';
        $exts = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/heic' => 'heic', 'image/heif' => 'heic'];
        if (!isset($exts[$mime])) sortie(['ok' => false, 'message' => 'Format non reconnu (JPG, PNG, WEBP ou HEIC)'], 415);
        $dir = "$data/soumissions/{$x['id']}";
        if (!is_dir($dir)) @mkdir($dir, 0750, true);
        $nom = substr(bin2hex(random_bytes(6)), 0, 12) . '.' . $exts[$mime];
        if (!move_uploaded_file($f['tmp_name'], "$dir/$nom")) sortie(['ok' => false, 'message' => 'Enregistrement impossible'], 500);
        $x['photos'][] = ['f' => $nom, 'credit' => mb_substr(trim((string) ($_POST['credit'] ?? '')), 0, 120)];
        sauverSoumission($x);
        sortie(['ok' => true, 'soumission' => $x]);
    }
    if ($action === 'photo_suppr') {
        if (!$modifiable) sortie(['ok' => false, 'message' => 'Article déjà envoyé'], 409);
        $f = basename((string) ($_POST['f'] ?? ''));
        $x['photos'] = array_values(array_filter($x['photos'], fn($p) => $p['f'] !== $f));
        @unlink("$data/soumissions/{$x['id']}/$f");
        sauverSoumission($x);
        sortie(['ok' => true, 'soumission' => $x]);
    }
    if ($action === 'supprimer') {
        if ($x['statut'] !== 'brouillon') sortie(['ok' => false, 'message' => 'Seul un brouillon peut être supprimé'], 409);
        foreach (glob("$data/soumissions/{$x['id']}/*") ?: [] as $f) @unlink($f);
        @rmdir("$data/soumissions/{$x['id']}");
        @unlink("$data/soumissions/{$x['id']}.json");
        sortie(['ok' => true]);
    }
    if ($action === 'envoyer') {
        if (!$modifiable) sortie(['ok' => false, 'message' => 'Déjà envoyé'], 409);
        $manque = [];
        if (mb_strlen($x['titre'] ?? '') < 10) $manque[] = 'un titre';
        $photosSeules = ($x['type'] ?? 'article') === 'photos';
        if ($photosSeules) {
            if (!$x['photos']) $manque[] = 'au moins une photo';
            if (nbMots($x['texte'] ?? '') < 20) $manque[] = 'quelques infos sur le match (au moins 20 mots : qui, score, moment fort)';
        } else {
            if (nbMots($x['texte'] ?? '') < 150) $manque[] = 'un texte d\'au moins 150 mots';
            if (!$x['photos']) $manque[] = 'au moins une vraie photo en version propre (du match, du club, du stade ou des personnes dont tu parles, avec l\'accord du photographe, sans signature ni logo dessus)';
        }
        if (trim($x['source'] ?? '') === '') $manque[] = 'ta source (club, district, témoin…)';
        foreach ($x['photos'] as $p) if (trim($p['credit'] ?? '') === '') { $manque[] = 'le nom du photographe pour chaque photo'; break; }
        if ($x['photos'] && empty($x['accord_photo'])) $manque[] = 'cocher l\'accord pour les photos';
        // Profil complet obligatoire : photo (petit rond sous chaque article) et courte bio
        if (!is_file("$data/profils/" . hash('sha256', $email) . '.jpg')) $manque[] = 'ta photo de profil (onglet « Mon profil »), elle s\'affiche avec ta signature sous chaque article';
        if (mb_strlen(trim((string) ($contributeurs[$email]['profil']['bio'] ?? ''))) < 20) $manque[] = 'une courte bio dans « Mon profil » (qui tu es, ce que tu suis)';
        // Seuls les contributeurs certifiés (identité vérifiée par la rédaction) peuvent envoyer un article
        $stId = identite($email, $contributeurs[$email])['statut'];
        if ($stId === 'aucune') $manque[] = 'ta vérification d\'identité (onglet « Mon profil » : un selfie avec ton code). Seuls les contributeurs certifiés peuvent envoyer un article';
        elseif ($stId !== 'verifiee') sortie(['ok' => false, 'message' => 'Ton selfie est bien reçu : la rédaction le vérifie (en général sous 24 h). Dès que ton compte est certifié, tu pourras envoyer ton article. Il reste enregistré en attendant.'], 422);
        if (($_POST['engagement'] ?? '') !== '1') $manque[] = 'cocher la case « Je certifie être l\'auteur… »';
        if ($manque) sortie(['ok' => false, 'message' => 'Il manque : ' . implode(', ', $manque) . '.'], 422);
        // Engagement du contributeur et données d'identification de l'envoi (conservées 1 an, obligation légale de l'hébergeur de contenus)
        $x['engagements'][] = ['date' => date('c'), 'ip' => (string) ($_SERVER['REMOTE_ADDR'] ?? ''), 'navigateur' => mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 200), 'texte_mots' => nbMots($x['texte'] ?? ''), 'empreinte' => hash('sha256', ($x['titre'] ?? '') . "\n" . ($x['chapo'] ?? '') . "\n" . ($x['texte'] ?? ''))];
        $deja = $x['statut'] === 'a_corriger';
        $x['statut'] = 'envoye';
        $x['envoye'] = date('c');
        // L'ancien retour (« il manque une photo »…) est traité : on le garde dans l'historique, pas dans la fiche
        $x['historique'][] = ['date' => date('c'), 'statut' => 'envoye'] + (!empty($x['retour']) ? ['retour_traite' => $x['retour']] : []);
        $x['retour'] = '';
        sauverSoumission($x);
        $nom = $contributeurs[$email]['nom'] ?? $email;
        envoyerMail(DESTINATAIRE, ($deja ? 'Article corrigé' : ($photosSeules ? 'Nouvelles photos' : 'Nouvel article')) . " de $nom : {$x['titre']}",
            "$nom vient d'envoyer " . ($deja ? 'la version corrigée de ' : '') . "son article depuis son espace.\n\nTitre : {$x['titre']}\nRégion : {$x['region']}\nClub : {$x['club']}\nMots : " . nbMots($x['texte']) . "\nPhotos : " . count($x['photos']) . "\n\nÀ relire dans l'espace (mode admin).");
        $dm = lire("$data/derniers_mails.json"); $cle = $email . '|recu';
        if (time() - (int) ($dm[$cle] ?? 0) > 1800) {
            $dm[$cle] = time(); ecrire("$data/derniers_mails.json", $dm);
            envoyerMail($email, 'UNIFOOT TV : ton article est bien reçu', "Salut $nom,\n\nOn a bien reçu " . ($deja ? 'la version corrigée de ' : '') . "ton article « {$x['titre']} ». La rédaction le relit et te répond sous 48 h.\n\nTu peux suivre où il en est dans ton espace, onglet « Mes articles » : " . SITE . "/espace/" . SIGNATURE_MAIL);
        }
        sortie(['ok' => true, 'soumission' => $x]);
    }
}
sortie(['ok' => false, 'message' => 'Action inconnue'], 400);

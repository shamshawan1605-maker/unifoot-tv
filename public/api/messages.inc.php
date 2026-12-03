<?php
// Boîte de réception contact@ lue depuis l'espace admin (IMAP), pour tout gérer au même endroit.
// Inclus par espace.php, seulement pour l'admin. Réglage : data/mail.json {hote, user, pass}
// (le mot de passe est saisi par l'admin dans l'espace, jamais écrit dans le dépôt).
//
// GET  mail_etat · POST mail_config (pass[, user])
// GET  messages (dossier, page) · GET message (uid, dossier) · GET message_pj (uid, part, dossier)
// GET  messages_de (email) : échanges avec une personne (reçus + envoyés)
// POST message_repondre (uid, texte[, dossier]) · POST message_ecrire (a, sujet, texte)
// POST message_classer (uid, quoi=lu|nonlu|archiver|spam|corbeille|inbox[, dossier])
declare(strict_types=1);

const MAIL_USER_DEFAUT = 'contact@unifoottv.fr';
const MAIL_HOTES = ['localhost:993/imap/ssl/novalidate-cert', 'unifoottv.fr:993/imap/ssl/novalidate-cert', 'mail.unifoottv.fr:993/imap/ssl/novalidate-cert', 'localhost:143/imap/notls'];
const DOSSIERS = ['INBOX' => 'Boîte de réception', 'INBOX.Sent' => 'Envoyés', 'INBOX.Archive' => 'Archives', 'INBOX.spam' => 'Indésirables', 'INBOX.Trash' => 'Corbeille'];
const SIGNATURE = "\n\nShamsh Awan\nUNIFOOTTV\n" . SITE;

function mailCfg(): array { global $data; return lire("$data/mail.json"); }
function dossierOk(string $d): string { return array_key_exists($d, DOSSIERS) ? $d : 'INBOX'; }
/** @return resource|IMAP\Connection|null */
function mailOuvrir(string $dossier = 'INBOX', ?array $c = null) {
    if (!function_exists('imap_open')) return null;
    $c = $c ?? mailCfg();
    if (empty($c['hote']) || empty($c['pass'])) return null;
    $m = @imap_open('{' . $c['hote'] . '}' . $dossier, (string) $c['user'], (string) $c['pass'], 0, 1);
    imap_errors(); imap_alerts();
    return $m ?: null;
}
function entete(?string $s): string {
    if ($s === null || $s === '') return '';
    $s = function_exists('iconv_mime_decode') ? (string) @iconv_mime_decode($s, ICONV_MIME_DECODE_CONTINUE_ON_ERROR, 'UTF-8') : (string) mb_decode_mimeheader($s);
    return trim(html_entity_decode($s, ENT_QUOTES, 'UTF-8'));
}
function adresse($objets): array {
    $o = is_array($objets) ? ($objets[0] ?? null) : null;
    if (!$o) return ['nom' => '', 'email' => ''];
    $e = strtolower(($o->mailbox ?? '') . '@' . ($o->host ?? ''));
    return ['nom' => entete($o->personal ?? '') ?: $e, 'email' => $e];
}
function enUtf8(string $t, string $charset): string {
    $charset = strtoupper($charset ?: 'UTF-8');
    if ($charset !== 'UTF-8' && $charset !== 'DEFAULT') { $x = @mb_convert_encoding($t, 'UTF-8', $charset); if ($x !== false) $t = $x; }
    elseif (!mb_check_encoding($t, 'UTF-8')) $t = mb_convert_encoding($t, 'UTF-8', 'ISO-8859-1');
    return $t;
}
function decoderPart(string $brut, int $enc): string {
    if ($enc === 3) return (string) base64_decode($brut);
    if ($enc === 4) return quoted_printable_decode($brut);
    return $brut;
}
function paramPart(object $p, string $nom): string {
    foreach (['parameters', 'dparameters'] as $k) {
        if (empty($p->{'if' . $k})) continue;
        foreach ($p->$k as $x) if (strtolower((string) $x->attribute) === $nom || strtolower((string) $x->attribute) === "$nom*") return entete(preg_replace("/^utf-8''/i", '', rawurldecode((string) $x->value)));
    }
    return '';
}
/** Parcourt la structure MIME : texte brut, HTML et pièces jointes */
function parcourir($m, int $uid, object $p, string $no, array &$r): void {
    $type = [0 => 'text', 1 => 'multipart', 2 => 'message', 3 => 'application', 4 => 'audio', 5 => 'image', 6 => 'video'][$p->type] ?? 'other';
    $sous = strtolower((string) ($p->subtype ?? ''));
    $nom = paramPart($p, 'filename') ?: paramPart($p, 'name');
    if ($type === 'multipart') { foreach ($p->parts as $i => $sp) parcourir($m, $uid, $sp, ($no === '' ? '' : "$no.") . ($i + 1), $r); return; }
    $sec = $no === '' ? '1' : $no;
    $piece = $nom !== '' || (isset($p->disposition) && strtolower((string) $p->disposition) === 'attachment') || in_array($type, ['application', 'audio', 'image', 'video'], true);
    if ($piece) { $r['pj'][] = ['part' => $sec, 'nom' => $nom ?: "piece-$sec", 'type' => "$type/$sous", 'taille' => (int) ($p->bytes ?? 0)]; return; }
    if ($type === 'text') {
        $t = enUtf8(decoderPart((string) imap_fetchbody($m, $uid, $sec, FT_UID | FT_PEEK), (int) $p->encoding), paramPart($p, 'charset'));
        if ($sous === 'html') $r['html'] .= $t; else $r['texte'] .= $t;
    }
}
function htmlEnTexte(string $h): string {
    $h = preg_replace('#<(script|style|head)[^>]*>.*?</\1>#si', '', $h);
    $h = preg_replace('#<br\s*/?>#i', "\n", $h);
    $h = preg_replace('#</(p|div|tr|li|h\d|blockquote)>#i', "\n", $h);
    $t = html_entity_decode(strip_tags($h), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    return trim(preg_replace("/\n{3,}/", "\n\n", preg_replace('/[ \t]+/', ' ', $t)));
}
/** Sépare le nouveau message de l'historique cité (« Le … a écrit : », lignes « > ») */
function couperCitation(string $t): array {
    $t = str_replace(["\r\n", "\r"], "\n", $t);
    $motifs = ['/\n[^\n]{0,8}Le [^\n]{5,160}a écrit ?:/u', '/\nOn [^\n]{5,160}wrote:/u', '/\n-{2,} ?(Original Message|Message d\'origine|Mensaje original)/iu', '/\nDe ?: [^\n]+\n(Envoyé|Sent|Date) ?:/u', '/\n>/'];
    $pos = mb_strlen($t);
    foreach ($motifs as $mo) if (preg_match($mo, "\n" . $t, $x, PREG_OFFSET_CAPTURE)) $pos = min($pos, mb_strlen(substr("\n" . $t, 0, $x[0][1])) - 1);
    return [trim(mb_substr($t, 0, max(0, $pos))), trim(mb_substr($t, max(0, $pos)))];
}
/** Qui est l'expéditeur pour nous : candidat / contributeur (avec lien vers sa fiche) */
function qui(string $email): array {
    global $data, $contributeurs;
    static $index = null;
    if ($index === null) {
        $index = [];
        foreach (glob("$data/candidatures/*.json") ?: [] as $f) { $x = lire($f); $e = strtolower(trim((string) ($x['email'] ?? ''))); if ($e) $index[$e][] = ['id' => $x['id'], 'type' => $x['type'] ?? 'contributeur', 'nom' => $x['nom'] ?? '', 'statut' => $x['statut'] ?? '']; }
    }
    return ['contributeur' => isset($contributeurs[$email]) ? $contributeurs[$email]['nom'] : null, 'demandes' => $index[$email] ?? []];
}
function categorie(string $email, string $sujet, array $q): string {
    if ($email === EXPEDITEUR) return 'site';
    if ($q['contributeur'] || $q['demandes']) return 'equipe';
    if (preg_match('/(no-?reply|newsletter|marketing|notification|mailer|news@|info@|bounce|serveur-mail|espacebusiness)/i', $email) || preg_match('/(offre|promo|-\d+ ?%|black friday|webinar|masterclass|newsletter)/iu', $sujet)) return 'pub';
    return 'autre';
}
function listeMessages($m, int $page, int $parPage = 40): array {
    $uids = imap_sort($m, SORTARRIVAL, true, SE_UID) ?: [];
    $total = count($uids);
    $sel = array_slice($uids, ($page - 1) * $parPage, $parPage);
    $l = [];
    if ($sel) foreach (imap_fetch_overview($m, implode(',', $sel), FT_UID) ?: [] as $o) {
        $h = @imap_rfc822_parse_headers((string) imap_fetchheader($m, (int) $o->uid, FT_UID));
        $de = adresse($h->from ?? null); $a = adresse($h->to ?? null);
        $sujet = entete($o->subject ?? '');
        $q = qui($de['email']);
        $l[] = ['uid' => (int) $o->uid, 'de' => $de, 'a' => $a, 'sujet' => $sujet, 'date' => date('c', (int) ($o->udate ?? time())),
            'lu' => !empty($o->seen), 'repondu' => !empty($o->answered), 'suivi' => !empty($o->flagged), 'cat' => categorie($de['email'], $sujet, $q), 'qui' => $q];
    }
    usort($l, fn($x, $y) => strcmp($y['date'], $x['date']));
    return ['total' => $total, 'messages' => $l];
}
function envoyerReponse(string $a, string $sujet, string $texte, string $inReplyTo = '', string $refs = ''): bool {
    $hs = ['From: UNIFOOT TV <' . DESTINATAIRE . '>', 'Reply-To: ' . DESTINATAIRE, 'MIME-Version: 1.0', 'Content-Type: text/plain; charset=UTF-8', 'Content-Transfer-Encoding: 8bit'];
    if ($inReplyTo !== '') { $hs[] = 'In-Reply-To: ' . $inReplyTo; $hs[] = 'References: ' . trim("$refs $inReplyTo"); }
    $ok = @mail($a, '=?UTF-8?B?' . base64_encode($sujet) . '?=', $texte, implode("\r\n", $hs), '-f' . DESTINATAIRE);
    // copie dans « Envoyés » pour la retrouver aussi dans le webmail et sur iPhone / Mac
    if ($ok && ($s = mailOuvrir('INBOX.Sent'))) {
        $brut = implode("\r\n", array_merge(['To: ' . $a, 'Subject: =?UTF-8?B?' . base64_encode($sujet) . '?=', 'Date: ' . date('r')], $hs)) . "\r\n\r\n" . str_replace("\n", "\r\n", $texte);
        @imap_append($s, '{' . mailCfg()['hote'] . '}INBOX.Sent', $brut, '\\Seen'); imap_close($s);
    }
    return $ok;
}
/** Garde la trace d'un échange dans la fiche de la demande (même personne) */
function noterDansFiche(string $email, string $texte): void {
    global $data;
    foreach (glob("$data/candidatures/*.json") ?: [] as $f) {
        $x = lire($f);
        if (strtolower(trim((string) ($x['email'] ?? ''))) !== $email) continue;
        $x['reponses'][] = ['date' => date('c'), 'texte' => $texte, 'via' => 'messages'];
        ecrire($f, $x);
    }
}

// ----- Actions -----
set_exception_handler(function (Throwable $t) { sortie(['ok' => false, 'message' => 'Erreur boîte mail : ' . $t->getMessage() . ' (ligne ' . $t->getLine() . ')'], 500); });
register_shutdown_function(function () { $e = error_get_last(); if ($e && in_array($e['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true) && !headers_sent()) { http_response_code(500); echo json_encode(['ok' => false, 'message' => 'Erreur boîte mail : ' . $e['message'] . ' (ligne ' . $e['line'] . ')'], JSON_UNESCAPED_UNICODE); } });
if ($action === 'mail_etat') {
    $c = mailCfg(); $ok = false; $nonlus = 0;
    if ($c && ($m = mailOuvrir())) { $ok = true; $nonlus = count(imap_search($m, 'UNSEEN') ?: []); imap_close($m); }
    sortie(['ok' => true, 'imap' => function_exists('imap_open'), 'configure' => (bool) $c, 'connecte' => $ok, 'nonlus' => $nonlus, 'user' => $c['user'] ?? MAIL_USER_DEFAUT, 'dossiers' => DOSSIERS]);
}
if ($action === 'mail_config' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!function_exists('imap_open')) sortie(['ok' => false, 'message' => 'Le module IMAP de PHP n\'est pas activé sur l\'hébergement.'], 500);
    $user = strtolower(trim((string) ($_POST['user'] ?? ''))) ?: MAIL_USER_DEFAUT;
    $pass = (string) ($_POST['pass'] ?? '');
    if ($pass === '') sortie(['ok' => false, 'message' => 'Mot de passe vide'], 422);
    foreach (MAIL_HOTES as $h) {
        $c = ['hote' => $h, 'user' => $user, 'pass' => $pass];
        if ($m = mailOuvrir('INBOX', $c)) { imap_close($m); ecrire("$data/mail.json", $c); @chmod("$data/mail.json", 0600); sortie(['ok' => true, 'hote' => $h]); }
    }
    sortie(['ok' => false, 'message' => 'Connexion refusée : vérifie le mot de passe de la boîte ' . $user], 422);
}
if (in_array($action, ['messages', 'message', 'message_pj', 'messages_de', 'fils', 'message_repondre', 'message_ecrire', 'message_classer'], true)) {
    $dossier = dossierOk((string) ($_REQUEST['dossier'] ?? 'INBOX'));
    $m = mailOuvrir($dossier);
    if (!$m) sortie(['ok' => false, 'config' => true, 'message' => 'Boîte mail non connectée'], 409);

    if ($action === 'fils') {
        // Pour chaque expéditeur : ses derniers mails reçus (pour savoir qui nous a répondu)
        $uids = imap_sort($m, SORTARRIVAL, true, SE_UID) ?: [];
        $sel = array_slice($uids, 0, 800);
        $f = [];
        if ($sel) foreach (imap_fetch_overview($m, implode(',', $sel), FT_UID) ?: [] as $o) {
            if (!preg_match('/[\w.+\'-]+@[\w-]+(\.[\w-]+)+/', (string) ($o->from ?? ''), $x)) continue;
            $e = strtolower($x[0]);
            if ($e === EXPEDITEUR || $e === DESTINATAIRE) continue;
            $d = date('c', (int) ($o->udate ?? 0));
            $g = $f[$e] ?? ['nb' => 0, 'nonlus' => 0, 'dernier' => '', 'uid' => 0, 'sujet' => ''];
            $g['nb']++; if (empty($o->seen)) $g['nonlus']++;
            if ($d > $g['dernier']) { $g['dernier'] = $d; $g['uid'] = (int) $o->uid; $g['sujet'] = entete($o->subject ?? ''); }
            $f[$e] = $g;
        }
        imap_close($m);
        sortie(['ok' => true, 'fils' => $f]);
    }
    if ($action === 'messages') {
        $r = listeMessages($m, max(1, (int) ($_GET['page'] ?? 1)));
        imap_close($m);
        sortie(['ok' => true, 'dossier' => $dossier] + $r);
    }
    $uid = (int) ($_REQUEST['uid'] ?? 0);
    if ($action === 'message') {
        $s = @imap_fetchstructure($m, $uid, FT_UID);
        if (!$s) sortie(['ok' => false, 'message' => 'Message introuvable'], 404);
        $h = @imap_rfc822_parse_headers((string) imap_fetchheader($m, $uid, FT_UID));
        $r = ['texte' => '', 'html' => '', 'pj' => []];
        parcourir($m, $uid, $s, '', $r);
        $corps = trim($r['texte']) !== '' ? $r['texte'] : htmlEnTexte($r['html']);
        [$nouveau, $cite] = couperCitation($corps);
        imap_setflag_full($m, (string) $uid, '\\Seen', ST_UID);
        $de = adresse($h->reply_to ?? ($h->from ?? null)); $exp = adresse($h->from ?? null);
        imap_close($m);
        sortie(['ok' => true, 'uid' => $uid, 'de' => $exp, 'repondre_a' => $de['email'] ?: $exp['email'], 'a' => adresse($h->to ?? null), 'sujet' => entete($h->subject ?? ''),
            'date' => date('c', strtotime((string) ($h->date ?? 'now')) ?: time()), 'texte' => mb_substr($nouveau ?: $corps, 0, 20000), 'cite' => mb_substr($cite, 0, 8000), 'pj' => $r['pj'], 'qui' => qui($exp['email'])]);
    }
    if ($action === 'message_pj') {
        $s = @imap_fetchstructure($m, $uid, FT_UID);
        $r = ['texte' => '', 'html' => '', 'pj' => []];
        if ($s) parcourir($m, $uid, $s, '', $r);
        $part = (string) ($_GET['part'] ?? '');
        foreach ($r['pj'] as $p) if ($p['part'] === $part) {
            $sp = $s; foreach (explode('.', $part) as $i) $sp = ($sp->parts[(int) $i - 1] ?? $sp);
            $bin = decoderPart((string) imap_fetchbody($m, $uid, $part, FT_UID | FT_PEEK), (int) ($sp->encoding ?? 0));
            imap_close($m);
            $inline = preg_match('#^(image|audio|video)/|^application/pdf#', $p['type']);
            header('Content-Type: ' . ($p['type'] === 'application/octet-stream' && preg_match('/\.pdf$/i', $p['nom']) ? 'application/pdf' : $p['type']));
            header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . "; filename*=UTF-8''" . rawurlencode($p['nom']));
            header('Content-Length: ' . strlen($bin)); header('X-Content-Type-Options: nosniff');
            header("Content-Security-Policy: default-src 'none'; img-src 'self'; media-src 'self'; style-src 'unsafe-inline'");
            echo $bin; exit;
        }
        sortie(['ok' => false, 'message' => 'Pièce jointe introuvable'], 404);
    }
    if ($action === 'messages_de') {
        $e = strtolower(trim((string) ($_GET['email'] ?? '')));
        if (!filter_var($e, FILTER_VALIDATE_EMAIL)) sortie(['ok' => false], 422);
        $l = [];
        foreach (['INBOX' => 'FROM', 'INBOX.Sent' => 'TO', 'INBOX.Archive' => 'FROM'] as $d => $crit) {
            if ($d !== $dossier) { imap_reopen($m, '{' . mailCfg()['hote'] . '}' . $d); }
            $dossier = $d;
            $uids = imap_search($m, $crit . ' "' . $e . '"', SE_UID) ?: [];
            foreach (array_slice(array_reverse($uids), 0, 15) as $u) {
                $o = (imap_fetch_overview($m, (string) $u, FT_UID) ?: [null])[0];
                if (!$o) continue;
                $s = @imap_fetchstructure($m, $u, FT_UID); $r = ['texte' => '', 'html' => '', 'pj' => []];
                if ($s) parcourir($m, $u, $s, '', $r);
                [$nv] = couperCitation(trim($r['texte']) !== '' ? $r['texte'] : htmlEnTexte($r['html']));
                $l[] = ['dossier' => $d, 'uid' => $u, 'sens' => $crit === 'TO' ? 'envoye' : 'recu', 'sujet' => entete($o->subject ?? ''), 'date' => date('c', (int) ($o->udate ?? 0)), 'texte' => mb_substr($nv, 0, 3000), 'pj' => $r['pj'], 'lu' => !empty($o->seen)];
            }
        }
        imap_close($m);
        usort($l, fn($x, $y) => strcmp($x['date'], $y['date']));
        sortie(['ok' => true, 'messages' => $l]);
    }
    if ($action === 'message_repondre') {
        $h = @imap_rfc822_parse_headers((string) imap_fetchheader($m, $uid, FT_UID));
        if (!$h) sortie(['ok' => false, 'message' => 'Message introuvable'], 404);
        $a = adresse($h->reply_to ?? ($h->from ?? null))['email'] ?: adresse($h->from ?? null)['email'];
        if (!filter_var($a, FILTER_VALIDATE_EMAIL)) sortie(['ok' => false, 'message' => 'Adresse de réponse introuvable'], 422);
        $texte = trim(str_replace(["\r\n", "\r"], "\n", mb_substr((string) ($_POST['texte'] ?? ''), 0, 8000)));
        if (mb_strlen($texte) < 2) sortie(['ok' => false, 'message' => 'Message vide'], 422);
        $sujet = entete($h->subject ?? '');
        if (!preg_match('/^(re|tr|fwd?) ?:/i', $sujet)) $sujet = 'Re: ' . ($sujet ?: 'ton message');
        $ok = envoyerReponse($a, mb_substr($sujet, 0, 180), $texte . SIGNATURE, (string) ($h->message_id ?? ''), (string) ($h->references ?? ''));
        if (!$ok) sortie(['ok' => false, 'message' => 'Envoi impossible'], 500);
        imap_setflag_full($m, (string) $uid, '\\Answered \\Seen', ST_UID);
        imap_close($m);
        noterDansFiche($a, $texte);
        sortie(['ok' => true, 'a' => $a]);
    }
    if ($action === 'message_ecrire') {
        $a = strtolower(trim((string) ($_POST['a'] ?? '')));
        $texte = trim(str_replace(["\r\n", "\r"], "\n", mb_substr((string) ($_POST['texte'] ?? ''), 0, 8000)));
        $sujet = mb_substr(trim((string) ($_POST['sujet'] ?? '')), 0, 180) ?: 'UNIFOOT TV';
        if (!filter_var($a, FILTER_VALIDATE_EMAIL) || mb_strlen($texte) < 2) sortie(['ok' => false, 'message' => 'Adresse ou message manquant'], 422);
        imap_close($m);
        if (!envoyerReponse($a, $sujet, $texte . SIGNATURE)) sortie(['ok' => false, 'message' => 'Envoi impossible'], 500);
        noterDansFiche($a, $texte);
        sortie(['ok' => true, 'a' => $a]);
    }
    if ($action === 'message_classer') {
        $quoi = (string) ($_POST['quoi'] ?? '');
        $vers = ['archiver' => 'INBOX.Archive', 'spam' => 'INBOX.spam', 'corbeille' => 'INBOX.Trash', 'inbox' => 'INBOX'][$quoi] ?? null;
        if ($quoi === 'lu') imap_setflag_full($m, (string) $uid, '\\Seen', ST_UID);
        elseif ($quoi === 'nonlu') imap_clearflag_full($m, (string) $uid, '\\Seen', ST_UID);
        elseif ($quoi === 'suivi') imap_setflag_full($m, (string) $uid, '\\Flagged', ST_UID);
        elseif ($quoi === 'nonsuivi') imap_clearflag_full($m, (string) $uid, '\\Flagged', ST_UID);
        elseif ($vers && $vers !== $dossier) { imap_mail_move($m, (string) $uid, $vers, CP_UID); imap_expunge($m); }
        else sortie(['ok' => false, 'message' => 'action'], 422);
        imap_close($m);
        sortie(['ok' => true]);
    }
}

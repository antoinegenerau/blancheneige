<?php
// Partage des cocktails d'absinthes.co : outils communs. Les envois sont rangés AU-DESSUS du dossier du site.
declare(strict_types=1);
const BOITE = 'contact@absinthes.co';
const EXPEDITEUR = 'contact@blancheneige.co';
define('DOSSIER', getenv('PARTAGE_DOSSIER') ?: dirname(__DIR__, 2) . '/absinthes-partage');
define('VALIDES', getenv('PARTAGE_VALIDES') ?: __DIR__ . '/valides');
date_default_timezone_set('Europe/Paris');

function dossier(string $d, int $droits): bool { return is_dir($d) || @mkdir($d, $droits, true) || is_dir($d); }
function cle(): string {
    $f = DOSSIER . '/cle';
    if (!is_file($f)) { $h = @fopen($f, 'x'); if ($h) { fwrite($h, bin2hex(random_bytes(32))); fclose($h); } }
    $c = (string) @file_get_contents($f);
    if (strlen($c) !== 64) { http_response_code(500); exit; }
    return $c;
}
function signe(string $id): string { return hash_hmac('sha256', "valider $id", cle()); }
function lire(string $id): ?array { $j = json_decode((string) @file_get_contents(DOSSIER . "/$id.json"), true); return is_array($j) ? $j : null; }
function ecrire(string $id, array $d): bool {
    $f = DOSSIER . "/$id.json";
    return @file_put_contents("$f.tmp", json_encode($d, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)) !== false && @rename("$f.tmp", $f);
}
// Un seul traitement à la fois : codes, limites et validations ne se croisent pas.
function verrou() { $h = @fopen(DOSSIER . '/verrou', 'c'); return $h && flock($h, LOCK_EX) ? $h : null; }
function courrier(string $vers, string $objet, string $texte, string $repondre, ?string $jpeg = null, string $nom = ''): bool {
    $b = 'p' . bin2hex(random_bytes(12));
    $t = "Content-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($texte));
    $corps = "--$b\r\n$t";
    if ($jpeg !== null) $corps .= "--$b\r\nContent-Type: image/jpeg; name=\"$nom\"\r\nContent-Disposition: attachment; filename=\"$nom\"\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($jpeg));
    return @mail($vers, '=?UTF-8?B?' . base64_encode($objet) . '?=', "$corps--$b--\r\n",
        ['From' => '"Absinthes & Co" <' . EXPEDITEUR . '>', 'Reply-To' => $repondre, 'MIME-Version' => '1.0', 'Content-Type' => "multipart/mixed; boundary=\"$b\""], '-f' . EXPEDITEUR);
}
// Mêmes règles que dans la page : un message d'erreur, ou null si le texte passe.
function refus_texte(string $t): ?string {
    if (mb_strlen($t, 'UTF-8') < 150) return 'court';
    $bas = mb_strtolower($t, 'UTF-8');
    if (preg_match('~https?:|www\.|\b[a-z0-9-]+\.(com|fr|net|org|co|shop)\b~u', $bas)) return 'lien';
    if (preg_match('~\S+@\S+\.\S+|(?:\+33|\b0)[ .-]?[1-9](?:[ .-]?\d{2}){4}~u', $bas)) return 'coordonnees';
    if (preg_match('~\b(ivre|ivresse|saoul|saoule|saouler|soûl|soûle|soûler|bourrée? la gueule|beuverie|cul[ -]sec|gueule de bois|prendre une cuite|une bonne cuite)\b~u', $bas)) return 'exces';
    if (preg_match('~\b(guérit|guérir|soigne|soigner|remède|médicament|bon pour la santé|bienfaits)\b~u', $bas)) return 'sante';
    if (preg_match('~\b(au volant|conduire|reprendre la route|enceinte)\b~u', $bas)) return 'risque';
    preg_match_all('~\p{L}{2,}~u', $bas, $m);
    if (count(array_unique($m[0])) < 15 || preg_match('~(.)\1{5}~u', $bas)) return 'vide';
    return null;
}

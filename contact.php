<?php
// Page de contact de blancheneige.co : envoie le message a la boite de la marque et en garde une copie un an.
// Les copies sont au-dessus du dossier du site : aucune adresse web n'y mene, et le depot GitHub ne les contient pas.
declare(strict_types=1);
const VERS = 'antoine@blancheneige.co';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');
function fin(int $code, string $etat): void { http_response_code($code); echo json_encode(['etat' => $etat]); exit; }

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { header('Allow: POST'); fin(405, 'methode'); }
$origine = $_SERVER['HTTP_ORIGIN'] ?? '';
if ($origine !== '' && parse_url($origine, PHP_URL_HOST) !== preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST'] ?? '')) fin(403, 'origine');
$champ = fn(string $n): string => is_string($_POST[$n] ?? null) && preg_match('//u', $_POST[$n]) ? trim($_POST[$n]) : '';

// Robots : champ invisible rempli, ou formulaire envoye trop vite. On repond « ok » sans rien envoyer.
if ($champ('site') !== '' || (int) $champ('duree') < 3) fin(200, 'ok');

$mail = $champ('email');
if (strlen($mail) > 190 || !filter_var($mail, FILTER_VALIDATE_EMAIL) || !preg_match('/^[a-z0-9]/i', $mail)) fin(422, 'adresse');
$nom = trim((string) preg_replace('/[\p{C}\s]+/u', ' ', $champ('nom'))); // une seule ligne, sans caractere de commande
$texte = str_replace("\r\n", "\n", $champ('message'));
if ($nom === '' || $texte === '' || strlen($nom) > 400 || strlen($texte) > 20000) fin(422, 'vide');
$profils = ['particulier' => 'Particulier', 'pro' => 'Caviste, bar ou restaurant', 'presse' => 'Presse', 'autre' => 'Autre'];
$profil = $profils[$champ('profil')] ?? 'Autre';
$langue = in_array($champ('langue'), ['en', 'de', 'es'], true) ? $champ('langue') : 'fr';

$dossier = dirname(__DIR__) . '/blancheneige-contact';
umask(0077);
if (!is_dir($dossier) && !@mkdir($dossier, 0700) && !is_dir($dossier)) fin(500, 'erreur');

// Au plus 5 messages par heure et par connexion, 100 par jour en tout. L'adresse IP n'est pas gardee, seulement une empreinte effacee apres un jour.
$cle = $dossier . '/cle';
if (!is_file($cle)) @file_put_contents($cle, bin2hex(random_bytes(32)), LOCK_EX);
$qui = hash_hmac('sha256', $_SERVER['REMOTE_ADDR'] ?? '', (string) @file_get_contents($cle));
$h = @fopen($dossier . '/envois', 'c+');
if (!$h || !flock($h, LOCK_EX)) fin(500, 'erreur');
$t = time(); $lignes = []; $moi = 0;
foreach (explode("\n", (string) stream_get_contents($h)) as $l) {
    [$quand, $e] = array_pad(explode(' ', $l), 2, '');
    if ((int) $quand > $t - 86400) { $lignes[] = $l; if ($e === $qui && (int) $quand > $t - 3600) $moi++; }
}
if ($moi >= 5 || count($lignes) >= 100) fin(429, 'attente');
$lignes[] = "$t $qui";
ftruncate($h, 0); rewind($h); fwrite($h, implode("\n", $lignes)); fflush($h);

// Copie : un message par ligne (JSON). Les messages de plus d'un an sont effaces a l'envoi suivant.
$c = $dossier . '/messages.jsonl';
$garde = array_filter(is_file($c) ? (file($c, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: []) : [],
    fn(string $l): bool => (int) (json_decode($l, true)['t'] ?? 0) > $t - 365 * 86400);
$garde[] = json_encode(['t' => $t, 'date' => date('Y-m-d H:i'), 'nom' => $nom, 'email' => $mail, 'profil' => $profil, 'langue' => $langue, 'message' => $texte], JSON_UNESCAPED_UNICODE);
$copie = @file_put_contents("$c.tmp", implode("\n", $garde) . "\n") !== false && @rename("$c.tmp", $c);
flock($h, LOCK_UN); fclose($h);

$code = fn(string $x): string => '=?UTF-8?B?' . base64_encode($x) . '?=';
$envoi = @mail(VERS, $code('Blanche Neige : message de ' . mb_strimwidth($nom, 0, 60, '…', 'UTF-8')),
    quoted_printable_encode(str_replace("\n", "\r\n", "Message reçu sur blancheneige.co\n\nNom : $nom\nE-mail : $mail\nProfil : $profil\nLangue : " . ['fr' => 'français', 'en' => 'anglais', 'de' => 'allemand', 'es' => 'espagnol'][$langue] . "\n\n$texte\n")),
    ['From' => 'Blanche Neige <contact@blancheneige.co>', 'Reply-To' => $mail, 'MIME-Version' => '1.0', 'Content-Type' => 'text/plain; charset=UTF-8', 'Content-Transfer-Encoding' => 'quoted-printable'],
    '-f' . VERS);
$envoi || $copie ? fin(200, 'ok') : fin(500, 'erreur');

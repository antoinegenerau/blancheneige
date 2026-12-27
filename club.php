<?php
// Inscription au club Blanche Neige.
// Les adresses sont gardees au-dessus du dossier du site : aucune adresse web n'y mene, et le depot GitHub ne les contient pas.
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');
function fin(int $code, string $etat): void { http_response_code($code); echo json_encode(['etat' => $etat]); exit; }

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { header('Allow: POST'); fin(405, 'methode'); }
$origine = $_SERVER['HTTP_ORIGIN'] ?? '';
if ($origine !== '' && parse_url($origine, PHP_URL_HOST) !== preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST'] ?? '')) fin(403, 'origine');
$champ = fn(string $n): string => is_string($_POST[$n] ?? null) ? trim($_POST[$n]) : '';

// Robots : champ invisible rempli, ou formulaire envoye trop vite. On repond « ok » sans rien garder.
if ($champ('site') !== '' || (int) $champ('duree') < 2) fin(200, 'ok');

$mail = strtolower($champ('email'));
if (strlen($mail) > 190 || !filter_var($mail, FILTER_VALIDATE_EMAIL) || !preg_match('/^[a-z0-9]/', $mail)) fin(422, 'adresse');
$langue = in_array($champ('langue'), ['en', 'de', 'es'], true) ? $champ('langue') : 'fr';

$dossier = dirname(__DIR__) . '/blancheneige-club';
umask(0077);
if (!is_dir($dossier) && !@mkdir($dossier, 0700) && !is_dir($dossier)) fin(500, 'erreur');

// Au plus 5 envois par heure et par connexion, 300 par jour en tout. L'adresse IP n'est pas gardee, seulement une empreinte effacee apres un jour.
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
if ($moi >= 5 || count($lignes) >= 300) fin(429, 'attente');
$lignes[] = "$t $qui";
ftruncate($h, 0); rewind($h); fwrite($h, implode("\n", $lignes)); fflush($h); flock($h, LOCK_UN); fclose($h);

// Une ligne par inscrit : adresse, date, langue. Une adresse deja inscrite n'est pas ajoutee deux fois, et la reponse ne le dit pas.
$f = @fopen($dossier . '/inscrits.csv', 'c+');
if (!$f || !flock($f, LOCK_EX)) fin(500, 'erreur');
$deja = false;
while (($r = fgetcsv($f, null, ';', '"', '')) !== false) if (($r[0] ?? '') === $mail) { $deja = true; break; }
if (!$deja) {
    fseek($f, 0, SEEK_END);
    if (ftell($f) === 0) fputcsv($f, ['email', 'date', 'langue'], ';', '"', '');
    if (fputcsv($f, [$mail, date('Y-m-d H:i'), $langue], ';', '"', '') === false) fin(500, 'erreur');
}
fflush($f); flock($f, LOCK_UN); fclose($f);

if (!$deja) @mail('antoine@blancheneige.co', 'Club Blanche Neige : nouvelle inscription',
    "Nouvelle inscription au club Blanche Neige.\n\nAdresse : $mail\nLangue : $langue\nDate : " . date('d/m/Y H:i') . "\n",
    ['From' => 'Blanche Neige <club@blancheneige.co>', 'Content-Type' => 'text/plain; charset=UTF-8'], '-fantoine@blancheneige.co');
fin(200, 'ok');

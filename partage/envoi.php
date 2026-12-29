<?php
// Reçoit les photos et recettes envoyées depuis les fiches cocktails d'absinthes.co.
// Rien n'est publié ici : l'envoi est rangé AU-DESSUS du dossier du site et signalé par e-mail, photo jointe.
declare(strict_types=1);
require __DIR__ . '/commun.php';
const SITES = ['https://absinthes.co', 'https://www.absinthes.co', 'https://blancheneige.co']; // le dernier : finir.html
const MAX_PHOTO = 6 * 1024 * 1024;
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');
header('Vary: Origin');
function fin(int $code, string $etat): never { http_response_code($code); echo json_encode(['etat' => $etat]); exit; }

$origine = $_SERVER['HTTP_ORIGIN'] ?? '';
if (!in_array($origine, SITES, true)) fin(403, 'origine');
header('Access-Control-Allow-Origin: ' . $origine);
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { header('Allow: POST'); fin(405, 'methode'); }
// Envoi plus gros que la limite du serveur : PHP vide alors tous les champs.
if (!$_POST) fin(413, 'photo');

$champ = fn(string $n): string => is_string($_POST[$n] ?? null) && preg_match('//u', $_POST[$n]) ? trim($_POST[$n]) : '';
$ligne = fn(string $n, int $max): string => mb_substr(trim((string) preg_replace('/[\p{C}\s]+/u', ' ', $champ($n))), 0, $max, 'UTF-8');
// Robots : champ invisible rempli, ou envoi trop rapide. On répond « ok » sans rien garder.
if ($champ('site') !== '' || (int) $champ('duree') < 3) fin(200, 'ok');

$mail = $champ('email');
if (strlen($mail) > 190 || !filter_var($mail, FILTER_VALIDATE_EMAIL) || !preg_match('/^[a-z0-9]/i', $mail)) fin(422, 'adresse');
$prenom = $ligne('prenom', 60); $ville = $ligne('ville', 80); $lien = $ligne('lien', 200); $cocktail = $ligne('cocktail', 80);
$texte = mb_substr(str_replace("\r\n", "\n", $champ('touche')), 0, 600, 'UTF-8');
if ($prenom === '' || !preg_match('/^[a-z0-9-]{2,80}$/', $cocktail)) fin(422, 'vide');
if ($champ('majeur') !== '1' || $champ('accord') !== '1') fin(422, 'accord');

// Photo : vérifiée puis redessinée, ce qui retire la position GPS et tout contenu caché.
$jpeg = null; $f = $_FILES['photo'] ?? null;
if (is_array($f) && $f['error'] !== UPLOAD_ERR_NO_FILE) {
    if ($f['error'] !== UPLOAD_ERR_OK || $f['size'] > MAX_PHOTO || !is_uploaded_file($f['tmp_name'])) fin(413, 'photo');
    $i = @getimagesize($f['tmp_name']);
    if (!$i || !in_array($i[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true) || $i[0] * $i[1] > 25000000) fin(422, 'photo');
    $im = @imagecreatefromstring((string) file_get_contents($f['tmp_name']));
    if (!$im) fin(422, 'photo');
    $r = min(1, 2000 / max($i[0], $i[1])); $l = max(1, (int) ($i[0] * $r)); $h = max(1, (int) ($i[1] * $r));
    $net = imagecreatetruecolor($l, $h); imagefill($net, 0, 0, 0xFFFFFF);
    imagecopyresampled($net, $im, 0, 0, 0, 0, $l, $h, $i[0], $i[1]);
    ob_start(); imagejpeg($net, null, 86); $jpeg = ob_get_clean();
}
// Minimum demandé pour la remise de 7 % : une photo et 150 caractères.
if ($jpeg === null) fin(422, 'photo');
if ($x = refus_texte($texte)) fin(422, $x);

umask(0077);
if (!dossier(DOSSIER, 0700)) fin(500, 'erreur');
$qui = hash_hmac('sha256', $_SERVER['REMOTE_ADDR'] ?? '', cle());
$v = verrou();
if (!$v) fin(500, 'erreur');
// Au plus 5 envois par heure et par connexion, 60 par jour en tout. L'adresse IP n'est pas gardée, seulement une empreinte effacée après un jour.
$t = time(); $lignes = []; $moi = 0;
foreach (explode("\n", (string) @file_get_contents(DOSSIER . '/envois')) as $x) {
    [$quand, $e] = array_pad(explode(' ', $x), 2, '');
    if ((int) $quand > $t - 86400) { $lignes[] = $x; if ($e === $qui && (int) $quand > $t - 3600) $moi++; }
}
if ($moi >= 5 || count($lignes) >= 60) fin(429, 'attente');
$lignes[] = "$t $qui";
@file_put_contents(DOSSIER . '/envois', implode("\n", $lignes));
// Les envois de plus d'un an sont effacés.
foreach (glob(DOSSIER . '/20*.{json,jpg}', GLOB_BRACE) ?: [] as $vieux) if (filemtime($vieux) < $t - 365 * 86400) @unlink($vieux);

// Ce que le filtre de la page a vu sur la photo : une aide pour la relecture, jamais une preuve.
$vu = ['ok' => 'verre reconnu, aucune personne vue', 'personne' => 'une personne ou une main est peut-être visible', 'verre' => 'le verre n\'a pas été reconnu', 'non' => 'photo non vérifiée, le filtre n\'a pas pu se charger'][$champ('filtre')] ?? 'photo non vérifiée';
$id = date('Ymd-His') . '-' . bin2hex(random_bytes(4));
$d = ['id' => $id, 'etat' => 'attente', 'cocktail' => $cocktail, 'prenom' => $prenom, 'ville' => $ville, 'email' => $mail, 'lien' => $lien, 'texte' => $texte, 'filtre' => $vu, 'accord' => date('c')];
if (@file_put_contents(DOSSIER . "/$id.jpg", $jpeg) === false || !ecrire($id, $d)) fin(500, 'erreur');
flock($v, LOCK_UN);

$page = 'https://blancheneige.co/partage/valider.php?id=' . $id . '&s=' . signe($id);
courrier(BOITE, "Verre partagé : $cocktail, $prenom",
    "$prenom" . ($ville !== '' ? " ($ville)" : '') . " a partagé son verre : $cocktail\n\nRelire et valider en un geste :\n$page\n\nContrôle automatique : $vu.\n\n$texte\n\nLien donné : " . ($lien ?: 'aucun') . "\n", BOITE, $jpeg, "$cocktail-$id.jpg");
fin(200, 'ok');

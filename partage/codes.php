<?php
// Ajoute des codes de remise à la réserve. Le secret n'est pas ici, seulement son empreinte.
declare(strict_types=1);
require __DIR__ . '/commun.php';
umask(0077);
$s = is_string($_POST['secret'] ?? null) ? $_POST['secret'] : '';
if (!hash_equals('7ba27f4ec6fe6681de9682cc80abd25e0377f168395fcefccae1b0d7989b06ca', hash('sha256', $s)) || !dossier(DOSSIER, 0700)) { http_response_code(404); exit; }
$v = verrou(); if (!$v) { http_response_code(500); exit; }
cle();
preg_match_all('/^[A-Z0-9-]{6,30} \d{4}-\d{2}-\d{2}$/m', is_string($_POST['codes'] ?? null) ? $_POST['codes'] : '', $m);
if ($m[0]) file_put_contents(DOSSIER . '/codes', implode("\n", $m[0]) . "\n", FILE_APPEND);
echo count(file(DOSSIER . '/codes', FILE_SKIP_EMPTY_LINES) ?: []);

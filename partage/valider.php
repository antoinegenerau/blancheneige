<?php
// Page de relecture, ouverte par le lien signé reçu par e-mail. Rien ne change sans appuyer sur un bouton.
declare(strict_types=1);
require __DIR__ . '/commun.php';
umask(0077);
header('Cache-Control: no-store'); header('X-Robots-Tag: noindex'); header('Referrer-Policy: no-referrer');
$id = is_string($_GET['id'] ?? null) ? $_GET['id'] : ''; $s = is_string($_GET['s'] ?? null) ? $_GET['s'] : '';
if (!preg_match('/^\d{8}-\d{6}-[0-9a-f]{8}$/', $id) || !dossier(DOSSIER, 0700) || !hash_equals(signe($id), $s)) { http_response_code(404); exit('Lien inconnu.'); }
if (isset($_GET['photo'])) { header('Content-Type: image/jpeg'); @readfile(DOSSIER . "/$id.jpg"); exit; }
$h = fn(string $x): string => htmlspecialchars($x, ENT_QUOTES, 'UTF-8');
$d = lire($id); $note = '';

if ($d && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $v = verrou(); $d = lire($id);
    if (!$v || !$d) { http_response_code(500); exit('Réessaie dans un instant.'); }
    $act = $_POST['act'] ?? '';
    if ($act === 'refuser' && $d['etat'] === 'attente') {
        @unlink(DOSSIER . "/$id.jpg"); @unlink(DOSSIER . "/$id.json"); $d = null; $note = 'Refusé et effacé. Rien n\'a été envoyé au visiteur.';
    } elseif ($act === 'valider' && $d['etat'] === 'attente') {
        $t = is_string($_POST['texte'] ?? null) ? mb_substr(trim(str_replace("\r\n", "\n", $_POST['texte'])), 0, 800, 'UTF-8') : '';
        if ($t !== '') $d['texte'] = $t;
        // Copie publique : jamais l'e-mail.
        if (!dossier(VALIDES, 0755)) { http_response_code(500); exit('Dossier impossible à créer.'); }
        @chmod(VALIDES, 0755);
        $pub = array_intersect_key($d, array_flip(['id', 'cocktail', 'prenom', 'ville', 'lien', 'texte'])) + ['valide' => date('c')];
        $ok = @copy(DOSSIER . "/$id.jpg", VALIDES . "/$id.jpg");
        $liste = json_decode((string) @file_get_contents(VALIDES . '/liste.json'), true) ?: [];
        $liste[] = $pub;
        $ok = $ok && @file_put_contents(VALIDES . '/liste.json', json_encode($liste, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)) !== false;
        @chmod(VALIDES . "/$id.jpg", 0644); @chmod(VALIDES . '/liste.json', 0644);
        if (!$ok) { http_response_code(500); exit('La copie a échoué, rien n\'a été envoyé. Réessaie.'); }
        // Un seul code par personne.
        $qui = hash_hmac('sha256', mb_strtolower($d['email']), cle());
        $deja = file(DOSSIER . '/deja', FILE_IGNORE_NEW_LINES) ?: [];
        $codes = file(DOSSIER . '/codes', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
        $code = null;
        if (!in_array($qui, $deja, true) && $codes) {
            [$code, $fin] = explode(' ', array_shift($codes)) + [1 => ''];
            file_put_contents(DOSSIER . '/codes', $codes ? implode("\n", $codes) . "\n" : '');
            file_put_contents(DOSSIER . '/deja', "$qui\n", FILE_APPEND);
        }
        $mot = "Bonjour {$d['prenom']},\n\nMerci d'avoir partagé votre verre. Il rejoint bientôt la fiche du cocktail sur absinthes.co :\nhttps://absinthes.co/pages/{$d['cocktail']}\n\n";
        if ($code) $mot .= "Voici votre code de 7 % : $code\nIl est valable une seule fois, jusqu'au " . date('d/m/Y', (int) strtotime($fin)) . ", et ne se cumule pas avec une autre remise.\n\n";
        elseif (in_array($qui, $deja, true)) $mot .= "Vous avez déjà reçu votre code de 7 % pour un partage précédent, il n'y en a qu'un par personne.\n\n";
        $envoye = ($code || in_array($qui, $deja, true)) && courrier($d['email'], 'Votre verre est validé', $mot . "Pour modifier ou retirer votre partage, répondez à ce message.\n\nAbsinthes & Co\n\nL'abus d'alcool est dangereux pour la santé, à consommer avec modération.\n", BOITE);
        $d['etat'] = 'valide'; $d['code'] = $code; ecrire($id, $d);
        $note = 'Validé. ' . ($envoye ? ($code ? "Le code $code est parti par e-mail." : 'Cette personne avait déjà son code, elle a reçu un simple merci.') : ($code ? "L'e-mail n'est pas parti : envoie toi-même le code $code à {$d['email']}." : 'Il n\'y a plus de code disponible, aucun e-mail n\'est parti. Demande à Claude d\'en ajouter.')) . (count($codes) < 15 ? ' Il reste ' . count($codes) . ' codes.' : '');
    }
}
?><!doctype html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width"><title>Relire un partage</title><style>
body{margin:0;background:#E9ECD9;color:#212A17;font:17px/1.5 system-ui,sans-serif}main{max-width:560px;margin:auto;padding:20px 18px 48px}h1{font:400 30px/1.15 Georgia,serif;margin:0 0 4px}img{display:block;width:100%;margin:18px 0}textarea{width:100%;box-sizing:border-box;font:inherit;padding:12px;border:1px solid #4A5D3B;background:#fff;color:inherit}button{width:100%;min-height:54px;font:600 17px system-ui;border:0;margin-top:12px;cursor:pointer;background:#4A5D3B;color:#fff}.non{background:none;border:1px solid #212A17;color:#212A17}.f{background:#fff;padding:12px 14px}a{color:inherit;overflow-wrap:anywhere}
</style></head><body><main>
<?php if ($note !== ''): ?><p class="f" role="status"><strong><?= $h($note) ?></strong></p><?php endif; ?>
<?php if (!$d): if ($note === ''): ?><p>Ce partage n'existe plus.</p><?php endif; else: ?>
<h1><?= $h($d['prenom'] . ($d['ville'] !== '' ? ', ' . $d['ville'] : '')) ?></h1><div>Cocktail : <?= $h($d['cocktail']) ?></div>
<img src="?id=<?= $id ?>&amp;s=<?= $h($s) ?>&amp;photo=1" alt="Photo envoyée">
<p class="f">Contrôle automatique : <?= $h($d['filtre']) ?>.</p>
<?php if ($d['lien'] !== ''): ?><p>Lien donné : <?= $h($d['lien']) ?></p><?php endif; ?>
<?php if ($d['etat'] === 'attente'): ?>
<form method="post"><label for="t">Texte (tu peux corriger une faute)</label><textarea id="t" name="texte" rows="8"><?= $h($d['texte']) ?></textarea>
<button name="act" value="valider">Valider et envoyer le code de 7 %</button></form>
<form method="post"><button class="non" name="act" value="refuser">Refuser et effacer</button></form>
<p><a href="mailto:<?= $h(rawurlencode($d['email'])) ?>?subject=<?= rawurlencode('Votre verre partagé') ?>">Écrire à cette personne</a></p>
<?php else: ?><p><?= nl2br($h($d['texte'])) ?></p><p>Déjà validé.</p><?php endif; endif; ?>
</main></body></html>

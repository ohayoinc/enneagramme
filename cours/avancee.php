<?php
declare(strict_types=1);
const COURS = true;
require __DIR__ . '/inc/lib.php';
demarrer();
exiger_post();

// Enregistre l'avancée, la fin d'un cours ou les notes. Le lecteur appelle cette page sans la recharger (js=1).
$js = champ('js') === '1';
$client = client_connecte();
if (!$client) { if ($js) { http_response_code(401); exit; } aller('/cours/connexion.php'); }
$qui = (int) $client['id'];
$id = champ('cours');
if (!in_array($id, cours_du_client($qui), true)) { http_response_code(403); exit; }

requete('INSERT OR IGNORE INTO avancees (client, cours) VALUES (?, ?)', [$qui, $id]);
switch (champ('action')) {
    case 'vu':
        $avant = (int) requete('SELECT tranches FROM avancees WHERE client = ? AND cours = ?', [$qui, $id])->fetchColumn();
        $ajout = (int) champ('tranches') & ((1 << TRANCHES) - 1);
        // Terminé au moment où la vidéo passe 90 % : un « à revoir » choisi ensuite par l'apprenant est respecté.
        $fini = tranches_vues($avant) < VU_EN_ENTIER && tranches_vues($avant | $ajout) >= VU_EN_ENTIER ? 1 : 0;
        requete('UPDATE avancees SET tranches = tranches | ?, position = ?, termine = MAX(termine, CAST(? AS INTEGER)), vu = ? WHERE client = ? AND cours = ?',
            [$ajout, max(0, min(86400, (int) champ('position'))), $fini, time(), $qui, $id]);
        break;
    case 'termine':
        requete('UPDATE avancees SET termine = ?, vu = ? WHERE client = ? AND cours = ?', [champ('valeur') === '1' ? 1 : 0, time(), $qui, $id]);
        break;
    case 'note':
        requete('REPLACE INTO notes (client, cours, texte) VALUES (?, ?, ?)', [$qui, $id, mb_substr(champ('texte'), 0, 10000)]);
        break;
    default: http_response_code(400); exit;
}
if (!$js) { aller('/cours/lecture.php?cours=' . rawurlencode($id) . (champ('action') === 'note' ? '#notes' : '')); }
$a = avancees($qui)[$id];
header('Content-Type: application/json');
echo json_encode(['pourcent' => pourcent($a), 'termine' => (bool) $a['termine']]);

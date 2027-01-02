<?php
declare(strict_types=1);
const COURS = true;
require __DIR__ . '/inc/lib.php';
demarrer();

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    exiger_post();
    $id = champ('produit');
    $avant = panier();
    if (champ('action') === 'retirer') { garder_panier(array_values(array_diff($avant, [$id]))); aller('/cours/panier.php'); }
    if (prix($id) === 0) { introuvable(); }
    $client = client_connecte();
    $apres = panier_utile([...$avant, $id], $client ? cours_du_client((int) $client['id'], true) : []);
    garder_panier($apres);
    // Dit pourquoi un article n'a pas été ajouté, ou pourquoi d'autres ont disparu.
    $info = !in_array($id, $apres, true) ? 'deja' : (array_diff($avant, $apres) ? 'compris' : '');
    aller('/cours/panier.php' . ($info ? "?info=$info" : ''));
}

$articles = panier();
$messages = [
    'deja' => 'Ce cours est déjà dans votre espace ou compris dans votre panier.',
    'compris' => 'Les cours compris dans ce nouvel article ont été retirés, pour ne pas les payer deux fois.',
    'conditions' => 'Cochez la case pour continuer vers le paiement.',
    'lieu' => 'Choisissez où vous habitez, pour calculer les taxes.',
    'paiement' => "Le paiement n'a pas pu s'ouvrir. Réessayez dans un instant, ou écrivez à benjamin@enneagramme.co.",
];
$info = $_GET['info'] ?? '';
$message = is_string($info) ? ($messages[$info] ?? '') : '';

page('Votre panier', function () use ($articles, $message) { ?>
<div class="wrap panier">
  <h1 class="title-xl">Votre <em>panier</em></h1>
  <?php if ($message): ?><p class="alerte" role="status"><?= e($message) ?></p><?php endif ?>
  <?php if (!$articles): ?>
  <p class="lede">Il est vide pour l'instant.</p><p class="buy"><a class="pill pill--ink" href="/cours/">Voir les cours</a></p>
  <?php else: ?>
  <div class="caisse">
    <ul><?php foreach ($articles as $id): $p = produit($id); ?>
      <li><div><h2><?= e($p['titre']) ?></h2><p><?= e($p['resume'] ?? '') ?></p><?php if (($p['cours'] ?? null) !== 'tous'): ?><p class="duree"><?= e(ucfirst(duree_totale(cours_du_produit($id)))) ?></p><?php else: ?><p class="note"><?= e(note_bibliotheque($id)) ?></p><?php endif ?></div><?= prix_html($id) ?>
        <form action="/cours/panier.php" method="post"><input type="hidden" name="action" value="retirer"><input type="hidden" name="produit" value="<?= e($id) ?>">
          <button class="out" aria-label="Retirer : <?= e($p['titre']) ?>">Retirer</button></form></li>
    <?php endforeach ?></ul>
    <form class="total" id="payer" action="/cours/acheter.php" method="post">
      <p class="somme"><span>Total avant taxes</span><b><?= e(prix_affiche(array_sum(array_map('prix', $articles)))) ?></b></p>
      <?php $net = array_sum(array_map('prix', $articles)); if (!config('stripe_taxes')): ?>
      <label class="lieu" for="lieu">Où habitez-vous ?</label>
      <select id="lieu" name="lieu" required><option value="">Choisir</option>
        <?php foreach (catalogue()['taxes'] as $code => $l): $t = taxes($articles, $code); ?><option value="<?= e($code) ?>" data-taxes="<?= e(prix_affiche($t)) ?>" data-total="<?= e(prix_affiche($net + $t)) ?>" data-noms="<?= e(implode(' et ', array_column($l['taux'], 0))) ?>"><?= e($l['nom']) ?></option>
        <?php endforeach ?></select>
      <div id="avec-taxes" aria-live="polite" hidden><p class="somme petite"><span id="noms"></span><b id="taxes"></b></p><p class="somme"><span>Total à payer</span><b id="total"></b></p></div>
      <?php else: ?><input type="hidden" name="lieu" value="XX"><?php endif ?>
      <p class="cap">En dollars canadiens.</p>
      <label class="accord"><input type="checkbox" name="conditions" value="1" required>
        <span>J'accepte les <a href="/cgv.html" target="_blank" rel="noopener">conditions de vente</a>. Je demande l'accès immédiat aux vidéos et je renonce à mon droit de rétractation dès que j'y ai accès.</span></label>
      <button class="pill pill--ink">Payer</button>
      <a class="out" href="/cours/">Continuer à choisir</a>
    </form>
  </div>
  <?php if (!config('stripe_taxes')): ?><script>
  (function () {
    var s = document.getElementById('lieu'), voir = function (id, t) { document.getElementById(id).textContent = t; };
    function maj() {
      var o = s.options[s.selectedIndex].dataset;
      document.getElementById('avec-taxes').hidden = !s.value;
      if (s.value) { voir('noms', o.noms || 'Taxes'); voir('taxes', o.taxes); voir('total', o.total); }
    }
    s.addEventListener('change', maj); maj();
  })();
  </script><?php endif ?>
  <?php endif ?>
</div>
<?php });

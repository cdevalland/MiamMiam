<?php
/*
 * Statistiques de la cave : ce qu'elle contient et ce qu'elle vaut, ce qui presse, les entrées et sorties, les vendeurs.
 * Les vins et leurs mouvements sont envoyés une fois en JSON ; les bulles et les graphiques agissent
 * dans le navigateur (assets/js/cave-stats.js).
 */
require __DIR__ . '/inc/init.php';
require __DIR__ . '/inc/recettes.php';
require __DIR__ . '/inc/courses.php';

$moi = exiger_connexion();
if (!schema_a_jour()) {
    page_erreur('Les statistiques de la cave arrivent bientôt : la base de données attend une mise à jour (page Installation, par l\'administrateur).', 'Cave');
}
$monFoyer = foyer_de($moi['id']);
$donnees = [
    'annee'      => (int) date('Y'),
    'couleurs'   => array_map(fn($c) => ['nom' => $c['nom'], 'p' => $c['pastille']], MM_COULEURS_VIN),
    'contacts'   => array_column(cave_contacts($monFoyer), 'nom', 'id') ?: new stdClass(),
    'vins'       => array_map(fn($v) => [
        'id' => $v['id'], 'nom' => implode(', ', array_filter([$v['domaine'], $v['cuvee']])), 'app' => $v['appellation'], 'm' => $v['millesime'], 'c' => $v['couleur'],
        'region' => $v['region'] ?: $v['pays'], 'stock' => $v['stock'], 'estime' => $v['prix_estime'], 'a' => $v['boire_a'],
    ], cave_vins($monFoyer, $moi['id'])),
    'mouvements' => cave_mouvements($monFoyer),
];

debut_page(['titre' => 'Cave', 'onglet' => 'Statistiques de la cave — MiamMiam', 'retour' => './', 'classe' => 'page-cave']);
?>
<main class="page page--recettes">
  <h1 class="visuellement-cache">Statistiques de la cave</h1>
  <div class="recherche-barre"><?= onglets_cave('cave-stats.php') ?></div>
<?php if (!$donnees['vins']): ?>
  <div class="vide">
    <img src="assets/icones/couleur/raisin.svg" alt="" width="64" height="64">
    <p class="vide__titre">Pas encore de statistiques</p>
    <p class="petit">Elles apparaîtront dès le premier vin ajouté dans la cave.</p>
  </div>
<?php else: ?>
  <div class="bulles plan-filtres" id="filtres"></div>
  <div class="ch-tuiles" id="tuiles" aria-live="polite"></div>
  <div class="ch-cartes">
    <section class="carte-blanche carte-blanche--gauche carte-vin"><h2>Dans la cave</h2><div class="onglets ch-choix" id="par"></div><div id="repartition"></div></section>
    <section class="carte-blanche carte-blanche--gauche carte-vin"><h2>À boire avant la fin de…</h2><div class="ch-colonnes" id="boire"></div><p id="boire-phrase"></p></section>
    <section class="carte-blanche carte-blanche--gauche carte-vin ch-large">
      <div class="carte-vin__tete"><h2>Entrées et sorties</h2><div class="onglets ch-choix" id="periode"></div></div>
      <p id="mouvements-phrase"></p>
      <div class="ch-legende"><span><i class="ch-entree"></i>Entrées</span><span><i class="ch-sortie"></i>Sorties</span></div>
      <div class="ch-colonnes" id="mouvements"></div>
    </section>
    <section class="carte-blanche carte-blanche--gauche carte-vin ch-large" id="carte-vendeurs">
      <div class="carte-vin__tete"><h2>Mes vendeurs</h2><div class="onglets ch-choix" id="mesure"></div></div>
      <div id="vendeurs"></div>
    </section>
  </div>

<!-- Pop-up : les vins derrière un chiffre -->
<div class="voile" id="liste" hidden>
  <div class="fenetre fenetre--petite" role="dialog" aria-modal="true" aria-labelledby="liste-titre">
    <div class="fenetre__tete"><h2 id="liste-titre"></h2><button type="button" class="fermer" data-fermer aria-label="Fermer">×</button></div>
    <div class="fenetre__corps fenetre__corps--options"><div id="liste-vins"></div></div>
  </div>
</div>
<?php endif; ?>
</main>

<?php if ($donnees['vins']): ?>
<script id="donnees-stats" type="application/json"><?= json_encode($donnees, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
<?php endif; ?>
<?php fin_page(['js' => $donnees['vins'] ? ['js/cave-commun.js', 'js/cave-stats.js'] : []]); ?>

<?php
/*
 * Carte de la cave : d'où viennent les vins du foyer. Toucher une pastille montre ses vins, et chaque vin mène à son vendeur.
 * Le lieu de chaque vin est trouvé par inc/cave-carte.php ; la carte est dessinée par assets/js/cave-carte.js.
 */
require __DIR__ . '/inc/init.php';
require __DIR__ . '/inc/recettes.php';
require __DIR__ . '/inc/courses.php';
require __DIR__ . '/inc/cave-carte.php';

$moi = exiger_connexion();
if (!schema_a_jour()) {
    page_erreur('La carte de la cave arrive bientôt : la base de données attend une mise à jour (page Installation, par l\'administrateur).', 'Cave');
}
$monFoyer = foyer_de($moi['id']);
$vins = cave_vins($monFoyer, $moi['id']);
$contacts = vignerons_situer(cave_contacts($monFoyer));
$achats = contact_achats($monFoyer);
$lieux = vins_lieux($vins, $achats, $contacts);
$chez = [];
foreach ($achats as $a) {
    $chez[$a['vin_id']][$a['contact_id']] = $a['contact_id'];
}
$st = bdd()->prepare('SELECT m.vin_id, SUM(m.nombre) FROM ' . table('vins_mouvements') . ' m JOIN ' . table('vins') . ' v ON v.id = m.vin_id WHERE v.foyer_id = ? AND m.sens = \'entree\' GROUP BY m.vin_id');
$st->execute([$monFoyer]);
$achetes = $st->fetchAll(PDO::FETCH_KEY_PAIR);

$donnees = [
    'couleurs' => array_map(fn($c) => ['nom' => $c['nom'], 'p' => $c['pastille']], MM_COULEURS_VIN),
    'contacts' => array_column(array_map(fn($c) => ['id' => $c['id'], 'nom' => $c['nom'], 'icone' => (MM_TYPES_CONTACT[$c['type']] ?? MM_CONTACT_SANS_TYPE)['icone']], $contacts), null, 'id') ?: new stdClass(),
    'vins'     => array_map(fn($v) => [
        'id' => $v['id'], 'nom' => implode(', ', array_filter([$v['domaine'], $v['cuvee']])), 'app' => $v['appellation'], 'region' => $v['region'], 'pays' => $v['pays'],
        'm' => $v['millesime'], 'c' => $v['couleur'], 'stock' => $v['stock'], 'achete' => (int) ($achetes[$v['id']] ?? 0),
        'chez' => array_values($chez[$v['id']] ?? []), 'lieu' => $lieux[$v['id']] ?? null,
    ], $vins),
];

debut_page(['titre' => 'Cave', 'onglet' => 'Carte de la cave — MiamMiam', 'retour' => './', 'classe' => 'page-cave']);
?>
<main class="page page--recettes">
  <h1 class="visuellement-cache">Carte des vins</h1>
  <div class="recherche-barre">
    <?= onglets_cave('cave-carte.php') ?>
    <label class="recherche">
      <img src="assets/icones/couleur/loupe.svg" alt="" width="24" height="24">
      <span class="visuellement-cache">Rechercher un vin sur la carte</span>
      <input type="search" id="recherche" placeholder="Vin, région, ou vendeur" autocomplete="off" enterkeyhint="search">
    </label>
  </div>
  <div class="bulles plan-filtres" id="filtres"></div>

  <div class="carte-duo">
    <div class="monde" id="monde">
      <svg id="fond" aria-hidden="true"></svg>
      <div id="detail" class="monde__detail" aria-hidden="true"></div>
      <svg id="carte" role="group" aria-label="Carte des vins"><g id="noms" aria-hidden="true"></g><g id="pastilles"></g></svg>
      <div class="onglets monde__vues"><button type="button" data-vue="france">France</button><button type="button" data-vue="europe">Europe</button></div>
      <div class="monde__zoom"><button type="button" class="fermer" id="plus" aria-label="Agrandir">+</button><button type="button" class="fermer" id="moins" aria-label="Réduire">−</button></div>
      <p class="monde__credits"><span class="monde__vignes">Vignes</span> © <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OpenStreetMap</a>, <a href="https://openmaptiles.org/" target="_blank" rel="noopener">OpenMapTiles</a><span class="cache-tel">, <a href="https://openfreemap.org/" target="_blank" rel="noopener">OpenFreeMap</a></span></p>
    </div>
    <div class="monde__cote" id="cote" aria-live="polite"></div>
  </div>
  <p class="petit monde__sources">De loin : Natural Earth, Etalab et GeoNames. De près : OpenStreetMap, par OpenFreeMap. Adresses des vignerons : IGN, Base Adresse Nationale. Relief : <a href="https://github.com/tilezen/joerd/blob/master/docs/attribution.md" target="_blank" rel="noopener">Terrain Tiles</a>, avec les données EU-DEM produites grâce à Copernicus et financées par l'Union européenne.</p>
</main>

<!-- Pop-up D'où vient ce vin ? -->
<div class="voile" id="lieu" hidden>
  <form class="fenetre fenetre--petite" role="dialog" aria-modal="true" aria-labelledby="lieu-titre" id="form-lieu">
    <div class="fenetre__tete"><h2 id="lieu-titre">D'où vient ce vin ?</h2><button type="button" class="fermer" data-fermer aria-label="Fermer">×</button></div>
    <div class="fenetre__corps fenetre__corps--options">
      <p class="fenetre__rappel"><strong id="lieu-vin"></strong><br><span id="lieu-detail"></span></p>
      <label class="champ"><span>Village, appellation ou région</span><input type="text" id="lieu-texte" autocomplete="off" placeholder="Commence à écrire…"></label>
      <div class="monde__propos" id="lieu-propos" aria-live="polite"></div>
      <button type="button" class="lien-bouton" id="lieu-auto">Laisser MiamMiam le placer tout seul</button>
      <p class="encadre encadre--erreur" role="alert" id="lieu-erreur" hidden></p>
    </div>
  </form>
</div>

<script id="donnees-carte" type="application/json"><?= json_encode($donnees, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
<?php fin_page(['js' => ['js/cave-commun.js', 'js/cave-fond.js', 'js/cave-carte.js']]); ?>

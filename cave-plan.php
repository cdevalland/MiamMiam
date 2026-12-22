<?php
/*
 * Plan de la cave du foyer : chaque bouteille à sa place (cave-plan.php).
 * À l'ouverture : ?vin=12 montre les bouteilles d'un vin, ?place=A5-6 une place, ?ranger=12 commence à ranger un vin.
 * Tout est dessiné par assets/js/cave-plan.js.
 */
require __DIR__ . '/inc/init.php';
require __DIR__ . '/inc/recettes.php';
require __DIR__ . '/inc/courses.php';

$moi = exiger_connexion();
if (!schema_a_jour()) {
    page_erreur('Le plan de la cave arrive bientôt : la base de données attend une mise à jour (page Installation, par l\'administrateur).', 'Cave');
}
$donnees = ['plan' => plan_etat($moi), 'couleurs' => MM_COULEURS_VIN, 'raisons' => MM_RAISONS, 'depart' => MM_CASIERS_DEPART,
    'max' => ['cote' => MM_MAX_COTE, 'casiers' => MM_MAX_CASIERS]];

debut_page(['titre' => 'Cave', 'onglet' => 'Plan de la cave — MiamMiam', 'retour' => './', 'classe' => 'page-cave page-plan']);
?>
<main class="page page--recettes">
  <h1 class="visuellement-cache">Plan de la cave</h1>
  <div class="recherche-barre">
    <nav class="onglets" aria-label="Cave"><a href="cave.php">Vins</a><a href="cave-plan.php" aria-current="page">Plan</a></nav>
    <label class="recherche">
      <img src="assets/icones/couleur/loupe.svg" alt="" width="24" height="24">
      <span class="visuellement-cache">Rechercher un vin ou une place</span>
      <input type="search" id="recherche" placeholder="Domaine, plat, ou place : A5-6" autocomplete="off" enterkeyhint="search">
    </label>
  </div>
  <div class="bulles plan-filtres" id="filtres"></div>

  <section class="a-ranger" id="a-ranger" hidden>
    <h2 id="a-ranger-titre"></h2>
    <div class="a-ranger__liste" id="a-ranger-liste"></div>
  </section>

  <div class="vide" id="vide" hidden>
    <img src="assets/icones/3d/cave.webp" alt="" width="64" height="64">
    <p class="vide__titre">Dessine ta cave</p>
    <p class="petit">Indique tes casiers, avec leurs colonnes et leurs rangées. Tu pourras ensuite y ranger tes bouteilles et les retrouver.</p>
    <button type="button" class="pilule" id="dessiner">Dessiner ma cave</button>
  </div>

  <div id="plan-zone" hidden>
    <div class="plan-barre">
      <div class="bulles" id="lieux"></div>
      <button type="button" class="mini plan-zoom" id="zoom"></button>
      <button type="button" class="mini" id="regler">Régler</button>
      <span class="petit" id="resume" aria-live="polite"></span>
    </div>
    <div class="plan-cadre" id="cadre"><div class="plan" id="plan"></div></div>
  </div>
  <div class="plan-panneau" id="panneau" role="region" aria-label="Bouteille ou place choisie" hidden></div>
</main>

<!-- Pop-up Sortir la bouteille -->
<div class="voile" id="sortie" hidden>
  <form class="fenetre fenetre--petite" role="dialog" aria-modal="true" aria-labelledby="sortie-titre" id="form-sortie">
    <div class="fenetre__tete"><h2 id="sortie-titre"></h2><button type="button" class="fermer" data-fermer aria-label="Fermer">×</button></div>
    <div class="fenetre__corps fenetre__corps--options">
      <p class="fenetre__rappel" id="sortie-vin"></p>
      <div class="bulles" id="raisons"></div>
      <p class="encadre encadre--erreur" role="alert" data-erreur hidden></p>
    </div>
    <div class="fenetre__pied"><button type="submit" class="gros-bouton gros-bouton--large">Sortir et libérer la place</button></div>
  </form>
</div>

<!-- Pop-up Emplacement -->
<div class="voile" id="lieu" hidden>
  <form class="fenetre fenetre--petite" role="dialog" aria-modal="true" aria-labelledby="lieu-titre" id="form-lieu">
    <div class="fenetre__tete"><h2 id="lieu-titre"></h2><button type="button" class="fermer" data-fermer aria-label="Fermer">×</button></div>
    <div class="fenetre__corps fenetre__corps--options">
      <label class="champ"><span>Nom</span><input type="text" name="nom" maxlength="60" autocomplete="off" placeholder="Cave, armoire du salon…"></label>
      <p class="petit">Un emplacement réunit des casiers posés côte à côte. Les colonnes se comptent à la suite, de gauche à droite. Les rangées se comptent depuis le haut de chaque casier.</p>
      <div class="casiers-regles" id="casiers"></div>
      <button type="button" class="mini" id="casier-plus">+ Casier à côté</button>
      <p class="plan-total" id="lieu-total" aria-live="polite"></p>
      <details class="plan-supprimer" id="lieu-supprimer">
        <summary class="lien-bouton lien-bouton--rouge">Supprimer cet emplacement</summary>
        <p class="petit">Ses bouteilles restent dans la cave, mais redeviennent « à ranger ».</p>
        <button type="button" class="mini mini--danger" id="lieu-oter"><img src="assets/icones/couleur/poubelle.svg" alt="" width="20" height="20"> Oui, supprimer</button>
      </details>
      <p class="encadre encadre--erreur" role="alert" data-erreur hidden></p>
    </div>
    <div class="fenetre__pied"><button type="submit" class="gros-bouton gros-bouton--large">Enregistrer</button></div>
  </form>
</div>

<script id="donnees-plan" type="application/json"><?= json_encode($donnees, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
<?php fin_page(['js' => ['js/cave-commun.js', 'js/cave-plan.js']]); ?>

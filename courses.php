<?php
/*
 * Page Courses : les listes du foyer.
 * L'état est écrit une fois dans la page ; ensuite assets/js/courses.js envoie les changements
 * et reçoit ceux des autres (api.php?action=courses). La page marche aussi sans réseau.
 */
require __DIR__ . '/inc/init.php';
require __DIR__ . '/inc/recettes.php';
require __DIR__ . '/inc/courses.php';

$moi = exiger_connexion();
if (!schema_a_jour()) {
    page_erreur('Les listes de courses seront disponibles dès que la base de MiamMiam aura été mise à jour (page Installation).', 'Courses');
}

debut_page(['titre' => 'Courses', 'retour' => './']);
?>
<main class="page courses">
  <nav class="bulles" id="listes" aria-label="Mes listes"></nav>

  <div class="courses__saisie">
    <form class="recherche courses__champ" id="ajout">
      <label class="visuellement-cache" for="article">Ajouter un article</label>
      <input type="text" id="article" placeholder="2 litres de lait" autocomplete="off" enterkeyhint="done" maxlength="250">
      <button type="submit" class="mini mini--rouge">Ajouter</button>
    </form>
    <div class="bulles courses__suggestions" id="suggestions" role="group" aria-label="Produits habituels" hidden></div>
    <button type="button" class="pilule" id="depuis-recette"><img src="assets/icones/3d/recettes.webp" alt="" width="28" height="28"> Depuis une recette</button>
    <button type="button" class="pilule" id="habituels"><img src="assets/icones/couleur/liste-panier.svg" alt="" width="28" height="28"> Produits habituels</button>
    <button type="button" class="pilule courses__menu" id="ouvrir-menu" aria-label="Options de la liste">···</button>
  </div>

  <div class="courses__etat">
    <h1 id="reste"></h1>
    <span class="petit" id="partage"></span>
    <span class="courses__attente" id="attente" role="status" hidden></span>
  </div>

  <div id="contenu"></div>
</main>

<script id="donnees-courses" type="application/json"><?= json_encode(
    ['moi' => $moi['id'], 'prenom' => $moi['prenom'], 'unites' => unites(), 'etat' => courses_etat($moi)],
    JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
) ?></script>
<?php fin_page(['js' => ['js/courses-commun.js', 'js/courses.js']]); ?>

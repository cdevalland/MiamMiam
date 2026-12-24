<?php
/*
 * Page Garde-manger : ce qu'il y a à la maison, par rayon, et ce qu'il faut racheter.
 * L'état est écrit une fois dans la page ; ensuite assets/js/garde-manger.js envoie les changements
 * (api.php?action=garde-manger) et redessine avec la réponse.
 */
require __DIR__ . '/inc/init.php';
require __DIR__ . '/inc/recettes.php';
require __DIR__ . '/inc/courses.php';

$moi = exiger_connexion();
if (!schema_a_jour()) {
    page_erreur('Le garde-manger arrive bientôt : la base de données attend une mise à jour (page Installation, par l\'administrateur).', 'Garde-manger');
}

debut_page(['titre' => 'Garde-manger', 'retour' => './', 'classe' => 'page-garde-manger']);
?>
<main class="page courses">
  <h1 class="visuellement-cache">Le garde-manger du foyer</h1>
  <div class="courses__saisie">
    <form class="recherche courses__champ" id="saisie">
      <label class="visuellement-cache" for="champ">Chercher ou ajouter un produit</label>
      <input type="text" id="champ" placeholder="Chercher ou ajouter" autocomplete="off" enterkeyhint="done" maxlength="120">
      <button type="submit" class="mini mini--rouge" id="ajouter" hidden>Ajouter</button>
    </form>
    <button type="button" class="pilule" id="habituels"><img src="assets/icones/couleur/liste-panier.svg" alt="" width="28" height="28"> Produits habituels</button>
  </div>
  <div class="vide" id="vide" hidden>
    <img src="assets/icones/3d/garde-manger.webp" alt="" width="64" height="64">
    <p class="vide__titre" id="vide-titre"></p>
    <p class="petit" id="vide-texte"></p>
    <button type="button" class="pilule" id="vide-bouton"></button>
  </div>
  <div class="gm" id="contenu"></div>
</main>

<script id="donnees-garde" type="application/json"><?= json_encode(garde_etat($moi), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
<?php fin_page(['js' => ['js/courses-commun.js', 'js/garde-manger.js']]); ?>

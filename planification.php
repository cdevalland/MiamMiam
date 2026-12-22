<?php
/*
 * Page Planification : les repas prévus par le foyer.
 * L'état est écrit une fois dans la page ; ensuite assets/js/planning.js envoie les changements
 * et reçoit ceux des autres (api.php?action=planning).
 * planification.php?planifier=12 : on arrive avec la recette 12 « en main », à poser dans une case.
 */
require __DIR__ . '/inc/init.php';
require __DIR__ . '/inc/recettes.php';
require __DIR__ . '/inc/courses.php';

$moi = exiger_connexion();
if (!schema_a_jour()) {
    page_erreur('La planification des repas sera disponible dès que la base de MiamMiam aura été mise à jour (page Installation).', 'Planification');
}

// « Planification » ne tient pas en haut d'un téléphone
debut_page(['titre' => 'Planning', 'onglet' => 'Planification — MiamMiam', 'retour' => './', 'classe' => 'page-planning']);
?>
<main class="page planning">
  <div class="planning__tete">
    <div class="planning__periode">
      <button type="button" class="pas" id="avant">‹</button>
      <div>
        <h1 id="periode" aria-live="polite"></h1>
        <span class="petit" id="partage"></span>
      </div>
      <button type="button" class="pas" id="apres">›</button>
    </div>
    <div class="planning__vues">
      <button type="button" class="mini" id="aujourdhui" hidden>Aujourd'hui</button>
      <button type="button" class="bulle" id="vue-sem">Semaine</button>
      <button type="button" class="bulle" id="vue-mois">Mois</button>
    </div>
  </div>
  <span class="courses__attente planning__attente" id="attente" role="status" hidden></span>

  <div class="planning__pose" id="pose" role="status" hidden></div>

  <div class="planning__actions" id="actions">
    <button type="button" class="pilule planning__verte" id="faire-courses"><img src="assets/icones/3d/courses.webp" alt="" width="28" height="28"> Faire les courses</button>
    <button type="button" class="pilule" id="idees"><img src="assets/icones/couleur/etoile.svg" alt="" width="28" height="28"> Trouver une idée</button>
    <button type="button" class="pilule courses__menu" id="ouvrir-menu" aria-label="Options de la semaine">···</button>
  </div>

  <div id="contenu"></div>
</main>

<script id="donnees-planning" type="application/json"><?= json_encode(
    ['moi' => $moi['id'], 'etat' => planning_etat($moi)] + planning_recettes($moi),
    JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
) ?></script>
<?php fin_page(['js' => ['js/courses-commun.js', 'js/planning.js']]); ?>

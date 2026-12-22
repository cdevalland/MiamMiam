<?php
/*
 * Page Cave : les vins du foyer, avec recherche, pop-up Filtrer et options d'affichage.
 * Tous les vins sont envoyés une fois en JSON ; la recherche et le filtre se font ensuite
 * dans le navigateur (assets/js/cave.js), sans recharger la page.
 */
require __DIR__ . '/inc/init.php';
require __DIR__ . '/inc/recettes.php';
require __DIR__ . '/inc/courses.php';
require __DIR__ . '/inc/oauth.php';

$moi = exiger_connexion();
if (!schema_a_jour()) {
    page_erreur('La cave arrive bientôt : la base de données attend une mise à jour (page Installation, par l\'administrateur).', 'Cave');
}
dossier_photos();

$donnees = [
    'an'        => (int) date('Y'),
    'couleurs'  => MM_COULEURS_VIN,
    'affichage' => $moi['reglages']['cave_affichage'] ?? null,
    'vins'      => array_map(fn($v) => [
        'id' => $v['id'], 'titre' => vin_titre($v), 'cuvee' => $v['domaine'] !== '' ? $v['cuvee'] : '',
        'app' => $v['appellation'], 'region' => $v['region'], 'pays' => $v['pays'], 'c' => $v['couleur'], 'm' => $v['millesime'],
        'cep' => $v['cepages'], 'ar' => $v['aromes'], 'pl' => $v['plats'], 'de' => $v['boire_de'], 'a' => $v['boire_a'],
        'stock' => $v['stock'], 'note' => $v['note'], 'fav' => (bool) $v['favori'], 'cl' => $v['contenance'],
        'photo' => $v['photo'] ? photo_url($v['photo'], true) : null,
    ], cave_vins(foyer_de($moi['id']), $moi['id'])),
];

debut_page(['titre' => 'Cave', 'retour' => './', 'classe' => 'page-cave']);
?>
<main class="page page--recettes">
  <h1 class="visuellement-cache">La cave du foyer</h1>
  <?php if (isset($_GET['supprime'])): ?><?= encadre('Fiche supprimée.') ?><?php endif; ?>

  <div class="recherche-barre">
    <nav class="onglets" aria-label="Cave"><a href="cave.php" aria-current="page">Vins</a><a href="cave-plan.php">Plan</a></nav>
    <label class="recherche">
      <img src="assets/icones/couleur/loupe.svg" alt="" width="24" height="24">
      <span class="visuellement-cache">Rechercher un vin</span>
      <input type="search" id="recherche" placeholder="Domaine, appellation, cépage, plat…" autocomplete="off" enterkeyhint="search">
    </label>
    <button type="button" class="pilule pilule--filtre" id="ouvrir-filtre">
      <img src="assets/icones/couleur/reglages-affichage.svg" alt="" width="24" height="24">Filtrer<span class="badge" id="badge-filtre" hidden></span>
    </button>
    <button type="button" class="pilule" id="ouvrir-options" aria-label="Options d'affichage">
      <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="#5a463b" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><rect x="3" y="3" width="7" height="7" rx="2"/><rect x="14" y="3" width="7" height="7" rx="2"/><rect x="3" y="14" width="7" height="7" rx="2"/><rect x="14" y="14" width="7" height="7" rx="2"/></svg>
      <span class="cache-tel">Affichage</span>
    </button>
  </div>

  <div class="puces" id="puces" aria-live="polite"></div>

  <div class="vide" id="vide" hidden>
    <img src="assets/icones/3d/cave.webp" alt="" width="64" height="64">
    <p class="vide__titre" id="vide-titre"></p>
    <p class="petit" id="vide-texte"></p>
    <button type="button" class="pilule" id="vide-bouton"></button>
  </div>

  <div class="grille-recettes grille-vins" id="grille"></div>

  <button type="button" class="bouton-flottant" id="ouvrir-plus" aria-label="Ajouter un vin" title="Ajouter un vin">
    <svg width="30" height="30" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="3.2" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
  </button>
</main>

<!-- Pop-up Filtrer -->
<div class="voile" id="filtre" hidden>
  <div class="fenetre" role="dialog" aria-modal="true" aria-labelledby="filtre-titre">
    <div class="fenetre__tete">
      <img src="assets/icones/couleur/reglages-affichage.svg" alt="" width="30" height="30">
      <h2 id="filtre-titre">Filtrer la cave</h2>
      <button type="button" class="fermer" data-fermer aria-label="Fermer">×</button>
    </div>
    <div class="fenetre__corps" id="filtre-groupes"></div>
    <div class="fenetre__pied fenetre__pied--ligne">
      <button type="button" class="mini" id="reinit">Réinitialiser</button>
      <button type="button" class="gros-bouton" data-fermer id="appliquer"></button>
    </div>
  </div>
</div>

<!-- Pop-up Options d'affichage -->
<div class="voile" id="options" hidden>
  <div class="fenetre fenetre--petite" role="dialog" aria-modal="true" aria-labelledby="options-titre">
    <div class="fenetre__tete">
      <h2 id="options-titre">Options d'affichage</h2>
      <button type="button" class="fermer" data-fermer aria-label="Fermer">×</button>
    </div>
    <div class="fenetre__corps fenetre__corps--options">
      <div><p class="options__titre">Disposition</p><div class="bulles bulles--egales" id="opt-disp"></div></div>
      <div><p class="options__titre">Trier par</p><div class="bulles" id="opt-tri"></div></div>
    </div>
  </div>
</div>

<!-- Pop-up Ajouter un vin -->
<div class="voile" id="plus" hidden>
  <div class="fenetre fenetre--petite" role="dialog" aria-modal="true" aria-labelledby="plus-titre">
    <div class="fenetre__tete">
      <h2 id="plus-titre">Ajouter un vin</h2>
      <button type="button" class="fermer" data-fermer aria-label="Fermer">×</button>
    </div>
    <div class="fenetre__corps fenetre__corps--options">
      <details class="choix-ajout">
        <summary><strong><img src="assets/icones/couleur/appareil-photo.svg" alt="" width="30" height="30"> Avec une photo</strong>
          <span>Photographie l'étiquette ou la facture dans Claude ou Mistral : la fiche se remplit toute seule.</span></summary>
        <ol>
          <?php if (!services_relies($moi['id'])): ?><li>La première fois, <a class="lien" href="reglages.php#ia">relie Claude ou Mistral à MiamMiam</a>.</li><?php endif; ?>
          <li>Ouvre Claude ou Mistral, et envoie la photo de l'étiquette ou de la facture.</li>
          <li>Écris par exemple : « Ajoute 6 bouteilles à ma cave MiamMiam, 12 € chez le caviste ».</li>
          <li>Relis le résumé et donne ton accord.</li>
          <li>Touche le lien « Ajouter la photo » pour la garder dans la fiche.</li>
        </ol>
      </details>
      <a class="choix-ajout" href="vin-modifier.php">
        <strong><img src="assets/icones/couleur/crayon.svg" alt="" width="30" height="30"> À la main</strong>
        <span>La couleur et le domaine (ou la cuvée) suffisent. Le reste peut attendre.</span>
      </a>
    </div>
  </div>
</div>

<script id="donnees-cave" type="application/json"><?= json_encode($donnees, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
<?php fin_page(['js' => ['js/cave-commun.js', 'js/cave.js']]); ?>

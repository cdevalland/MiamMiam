<?php
/*
 * Page Recettes : recherche, pop-up Filtrer, options d'affichage, tuiles.
 * Les recettes visibles sont envoyées une fois en JSON ; la recherche et le filtre
 * se font ensuite dans le navigateur (assets/js/recettes.js), sans recharger la page.
 */
require __DIR__ . '/inc/init.php';
require __DIR__ . '/inc/recettes.php';

$moi = exiger_connexion();
dossier_photos(); // crée le dossier et tient ses règles d'accès à jour
$recettes = recettes_liste($moi);
$groupes = groupes_libelles();

// Groupe « Auteur » : moi d'abord, puis les membres dont je vois des recettes
$auteurs = [['id' => $moi['id'], 'nom' => $moi['prenom'], 'moi' => true]];
$vus = [$moi['id'] => true];
foreach ($recettes as $x) {
    if (!isset($vus[$x['utilisateur_id']])) {
        $vus[$x['utilisateur_id']] = true;
        $auteurs[] = ['id' => $x['utilisateur_id'], 'nom' => $x['auteur'], 'moi' => false];
    }
}
usort($auteurs, fn($a, $b) => $b['moi'] <=> $a['moi'] ?: strcoll(sans_accents($a['nom']), sans_accents($b['nom'])));

$donnees = [
    'moi'      => $moi['id'],
    'recettes' => array_map(fn($x) => [
        'id' => $x['id'], 'titre' => $x['titre'], 'desc' => (string) $x['description'], 'a' => $x['utilisateur_id'],
        'auteur' => $x['auteur'], 'photo' => $x['photo'] ? photo_url($x['photo'], true) : null, 'note' => $x['note'],
        'libs' => $x['libelles'], 'ingr' => $x['ingr'], 'cree' => $x['cree_le'], 'privee' => (bool) $x['privee'],
    ], $recettes),
    'auteurs'  => $auteurs,
    'groupes'  => array_map(fn($g) => [
        'id' => $g['id'], 'code' => $g['code'], 'nom' => $g['nom'], 'icone' => 'assets/icones/couleur/' . $g['icone'] . '.svg',
        'fond' => $g['fond'], 'bord' => $g['bord'], 'allume' => (bool) $g['allume'], 'limite' => (int) $g['limite'],
        'libelles' => array_map(fn($l) => ['id' => $l['id'], 'nom' => $l['nom'],
            'icone' => $g['code'] === 'type' ? icone_plat($l) : null, 'fond' => $g['code'] === 'type' ? fond_plat($l) : null], $g['libelles']),
    ], $groupes),
    'reglages' => [
        'filtre'    => $moi['reglages']['filtre'] ?? null,
        'affichage' => $moi['reglages']['affichage'] ?? null,
    ],
    'defaut_icone' => icone_plat(null),
];

debut_page(['titre' => 'Recettes', 'retour' => './', 'classe' => 'page-recettes']);
?>
<main class="page page--recettes">
  <?php if (isset($_GET['supprimee'])): ?><?= encadre('Recette supprimée.') ?><?php endif; ?>

  <div class="recherche-barre">
    <label class="recherche">
      <img src="assets/icones/couleur/loupe.svg" alt="" width="24" height="24">
      <span class="visuellement-cache">Rechercher une recette</span>
      <input type="search" id="recherche" placeholder="Rechercher un titre, un ingrédient…" autocomplete="off" enterkeyhint="search">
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

  <div class="barre-selection" id="barre-selection" hidden>
    <strong id="txt-selection"></strong>
    <button type="button" class="mini" data-bientot="Bientôt : impression et export PDF de plusieurs recettes.">Imprimer / PDF</button>
    <button type="button" class="mini" data-bientot="Bientôt : ajouter un libellé à plusieurs recettes d'un coup.">Ajouter un libellé</button>
    <button type="button" class="mini mini--noir" id="fin-selection">Terminer</button>
  </div>

  <div class="vide" id="vide" hidden>
    <img src="assets/icones/couleur/loupe.svg" alt="" width="64" height="64">
    <p class="vide__titre" id="vide-titre">Aucune recette ne correspond</p>
    <p class="petit" id="vide-texte">Allume d'autres bulles dans le filtre, ou efface la recherche.</p>
    <button type="button" class="pilule" id="vide-bouton">Ouvrir le filtre</button>
  </div>

  <div class="grille-recettes" id="grille"></div>

  <a class="bouton-flottant" href="recette-modifier.php" aria-label="Nouvelle recette" title="Nouvelle recette">
    <svg width="30" height="30" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="3.2" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
  </a>
</main>

<!-- Pop-up Filtrer -->
<div class="voile" id="filtre" hidden>
  <div class="fenetre" role="dialog" aria-modal="true" aria-labelledby="filtre-titre">
    <div class="fenetre__tete">
      <img src="assets/icones/couleur/reglages-affichage.svg" alt="" width="30" height="30">
      <h2 id="filtre-titre">Filtrer les recettes</h2>
      <button type="button" class="fermer" data-fermer aria-label="Fermer sans appliquer">×</button>
    </div>
    <div class="fenetre__corps">
      <p class="petit">Tape une bulle pour l'allumer ou l'éteindre. Dans un groupe, les bulles allumées
        s'additionnent (ou). D'un groupe à l'autre, elles se combinent (et). Un groupe tout allumé
        ou tout éteint ne filtre pas.</p>
      <div id="filtre-groupes"></div>
      <section class="filtre-ingr">
        <div class="filtre-ingr__tete">
          <img src="assets/icones/couleur/carotte.svg" alt="" width="28" height="28">
          <strong>Ingrédients</strong>
          <span class="petit">tape un ingrédient, puis touche la bulle pour passer de « avec » à « sans »</span>
        </div>
        <form class="filtre-ingr__saisie" id="form-ingr">
          <label class="recherche recherche--petite">
            <span class="visuellement-cache">Ingrédient</span>
            <input type="text" id="saisie-ingr" placeholder="courgette, noix…" autocomplete="off" list="liste-ingr" enterkeyhint="done">
          </label>
          <datalist id="liste-ingr"></datalist>
          <button type="submit" class="mini mini--noir">Ajouter</button>
        </form>
        <div class="bulles" id="filtre-ingr"></div>
      </section>
    </div>
    <div class="fenetre__pied">
      <div class="fenetre__liens">
        <button type="button" class="lien-bouton lien-bouton--rouge" id="reinit">Réinitialiser</button>
        <button type="button" class="lien-bouton" id="enregistrer-defaut">Enregistrer comme filtre par défaut</button>
      </div>
      <button type="button" class="gros-bouton gros-bouton--large" id="appliquer">Voir les recettes</button>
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
      <div>
        <p class="options__titre">Disposition</p>
        <div class="bulles bulles--egales" id="opt-disp"></div>
      </div>
      <div id="opt-voir"></div>
      <div>
        <p class="options__titre">Trier par</p>
        <div class="bulles" id="opt-tri"></div>
      </div>
      <button type="button" class="gros-bouton gros-bouton--noir" id="debut-selection">✓ Sélectionner plusieurs recettes</button>
    </div>
  </div>
</div>

<script id="donnees-recettes" type="application/json"><?= json_encode($donnees, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
<?php fin_page(['js' => ['js/recettes.js']]); ?>

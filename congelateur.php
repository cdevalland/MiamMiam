<?php
/*
 * Page Congélateur : ce que le foyer a congelé, par date (onglet Liste) ou par tiroir (onglet Tiroirs).
 * L'état est écrit une fois dans la page ; ensuite assets/js/congelateur.js envoie les changements
 * (api.php?action=congelateur) et redessine avec la réponse.
 */
require __DIR__ . '/inc/init.php';
require __DIR__ . '/inc/recettes.php';
require __DIR__ . '/inc/courses.php';

$moi = exiger_connexion();
if (!schema_a_jour()) {
    page_erreur('Le congélateur arrive bientôt : la base de données attend une mise à jour (page Installation, par l\'administrateur).', 'Congélateur');
}
dossier_photos();

$donnees = ['etat' => congelateur_etat($moi), 'types' => MM_TYPES_CONGELES, 'unites' => MM_UNITES_CONGELES, 'presse' => MM_RESERVES_PRESSE,
    'max' => ['appareils' => MM_MAX_APPAREILS, 'tiroirs' => MM_MAX_TIROIRS, 'duree' => MM_MAX_DUREE, 'quantite' => MM_MAX_QUANTITE]];

debut_page(['titre' => 'Congélateur', 'retour' => './', 'classe' => 'page-congelateur']);
?>
<main class="page page--recettes">
  <h1 class="visuellement-cache">Le congélateur du foyer</h1>

  <div class="recherche-barre">
    <div class="onglets" role="group" aria-label="Affichage">
      <button type="button" id="vue-liste">Liste</button>
      <button type="button" id="vue-tiroirs">Tiroirs</button>
    </div>
    <label class="recherche">
      <img src="assets/icones/couleur/loupe.svg" alt="" width="24" height="24">
      <span class="visuellement-cache">Chercher dans le congélateur</span>
      <input type="search" id="recherche" placeholder="Bolognaise, soupe, A2…" autocomplete="off" enterkeyhint="search">
    </label>
    <button type="button" class="pilule" id="ouvrir-durees" aria-label="Durées de conservation" title="Durées de conservation">
      <img src="assets/icones/couleur/minuteur.svg" alt="" width="24" height="24"><span class="cache-tel">Durées</span>
    </button>
  </div>
  <div class="bulles congelo__types" id="types" role="group" aria-label="Filtrer par type"></div>

  <div class="vide" id="vide" hidden>
    <img src="assets/icones/3d/congelateur.webp" alt="" width="64" height="64">
    <p class="vide__titre" id="vide-titre"></p>
    <p class="petit" id="vide-texte"></p>
    <button type="button" class="pilule" id="vide-bouton"></button>
  </div>
  <div class="congelo" id="contenu"></div>

  <button type="button" class="bouton-flottant" id="ajouter" aria-label="Ranger quelque chose au congélateur" title="Ranger au congélateur">
    <svg width="30" height="30" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="3.2" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
  </button>
</main>

<!-- Pop-up Un produit : en sortir, le modifier -->
<div class="voile voile--bas" id="fiche" hidden>
  <div class="fenetre fenetre--petite" role="dialog" aria-modal="true" aria-labelledby="fiche-titre">
    <div class="fenetre__tete"><img id="fiche-icone" src="data:," alt="" width="36" height="36"><h2 id="fiche-titre"></h2><button type="button" class="fermer" data-fermer aria-label="Fermer">×</button></div>
    <div class="courses-fen fenetre__corps" id="fiche-corps"></div>
  </div>
</div>

<!-- Pop-up Ranger ou modifier un produit -->
<div class="voile voile--bas" id="produit" hidden>
  <form class="fenetre" role="dialog" aria-modal="true" aria-labelledby="produit-titre" id="form-produit" novalidate>
    <div class="fenetre__tete"><h2 id="produit-titre"></h2><button type="button" class="fermer" data-fermer aria-label="Fermer">×</button></div>
    <div class="courses-fen fenetre__corps">
      <div>
        <label class="champ"><span>Qu'est-ce que c'est ?</span>
          <input type="text" id="p-nom" maxlength="120" autocomplete="off" placeholder="Lasagnes, soupe de potiron…"></label>
        <div id="p-idees" class="congelo__idees" hidden><p class="petit">Déjà congelés</p><div class="bulles" id="p-idees-liste"></div></div>
      </div>
      <div><p class="options__titre">Type</p><div class="bulles" id="p-types"></div></div>
      <div>
        <p class="options__titre">Combien ?</p>
        <div class="congelo__pas">
          <button type="button" class="pas" id="p-moins" aria-label="Moins">−</button>
          <label><span class="visuellement-cache">Quantité</span><input type="text" inputmode="numeric" id="p-quantite" maxlength="5" autocomplete="off"></label>
          <button type="button" class="pas" id="p-plus" aria-label="Plus">+</button>
        </div>
        <div class="bulles" id="p-unites"></div>
      </div>
      <div><p class="options__titre">Où ?</p><div class="bulles" id="p-places"></div></div>
      <div>
        <div class="congelo__dates">
          <label class="champ"><span>Congelé le</span><input type="date" id="p-le"></label>
          <label class="champ"><span>À manger avant le</span><input type="date" id="p-avant"></label>
        </div>
        <p class="petit congelo__aide" id="p-aide" aria-live="polite"></p>
      </div>
      <label class="champ"><span>Note <small>(facultatif)</small></span>
        <input type="text" id="p-note" maxlength="500" autocomplete="off" placeholder="Sans sel, pour les enfants…"></label>
      <div>
        <p class="options__titre">Photo <small class="petit">(facultatif)</small></p>
        <div class="photos">
          <div class="photo" id="p-photo" hidden><img alt="Photo choisie" id="p-photo-vue" src="data:,"><button type="button" class="mini mini--danger" id="p-photo-oter">Enlever</button></div>
          <label class="photo photo--ajouter" id="p-photo-prendre" hidden>
            <img src="assets/icones/couleur/appareil-photo.svg" alt="" width="40" height="40"><span>Prendre une photo</span>
            <input type="file" accept="image/*" capture="environment"></label>
          <label class="photo photo--ajouter" id="p-photo-choisir">
            <img src="assets/icones/couleur/galerie.svg" alt="" width="40" height="40"><span>Ajouter une photo</span>
            <input type="file" accept="image/*"></label>
        </div>
      </div>
    </div>
    <div class="fenetre__pied"><p class="encadre encadre--erreur" role="alert" data-erreur hidden></p><button type="submit" class="gros-bouton gros-bouton--large" id="p-ok"></button></div>
  </form>
</div>

<!-- Pop-up Régler un congélateur -->
<div class="voile voile--bas" id="appareil" hidden>
  <form class="fenetre fenetre--petite" role="dialog" aria-modal="true" aria-labelledby="appareil-titre" id="form-appareil" novalidate>
    <div class="fenetre__tete"><h2 id="appareil-titre"></h2><button type="button" class="fermer" data-fermer aria-label="Fermer">×</button></div>
    <div class="courses-fen fenetre__corps">
      <label class="champ"><span>Son nom</span><input type="text" id="a-nom" maxlength="60" autocomplete="off" placeholder="Cuisine, garage…"></label>
      <div>
        <p class="options__titre">Nombre de tiroirs</p>
        <div class="congelo__pas">
          <button type="button" class="pas" id="a-moins" aria-label="Un tiroir de moins">−</button>
          <strong id="a-nombre" aria-live="polite"></strong>
          <button type="button" class="pas" id="a-plus" aria-label="Un tiroir de plus">+</button>
        </div>
        <p class="petit congelo__aide" id="a-occupe" hidden>Le dernier tiroir n'est pas vide : déplace d'abord ce qu'il contient.</p>
      </div>
      <div><p class="options__titre">Nom des tiroirs <small class="petit">(facultatif, du haut vers le bas)</small></p><div class="congelo__noms" id="a-tiroirs"></div></div>
      <details class="plan-supprimer" id="a-supprimer">
        <summary class="lien-bouton lien-bouton--rouge">Supprimer ce congélateur</summary>
        <p class="petit">Il est vide : rien ne sera perdu.</p>
        <button type="button" class="mini mini--danger" id="a-oter"><img src="assets/icones/couleur/poubelle.svg" alt="" width="20" height="20"> Oui, supprimer</button>
      </details>
    </div>
    <div class="fenetre__pied"><p class="encadre encadre--erreur" role="alert" data-erreur hidden></p><button type="submit" class="gros-bouton gros-bouton--large">Enregistrer</button></div>
  </form>
</div>

<!-- Pop-up Durées de conservation -->
<div class="voile voile--bas" id="durees" hidden>
  <form class="fenetre fenetre--petite" role="dialog" aria-modal="true" aria-labelledby="durees-titre" id="form-durees">
    <div class="fenetre__tete"><h2 id="durees-titre">Durées de conservation</h2><button type="button" class="fermer" data-fermer aria-label="Fermer">×</button></div>
    <div class="courses-fen fenetre__corps">
      <p class="petit">Elles servent à proposer la date « à manger avant » quand tu ranges quelque chose. Les dates déjà notées ne changent pas.</p>
      <div id="durees-liste"></div>
    </div>
    <div class="fenetre__pied">
      <p class="encadre encadre--erreur" role="alert" data-erreur hidden></p>
      <div class="fenetre__liens"><button type="button" class="lien-bouton" id="durees-origine">Remettre d'origine</button></div>
      <button type="submit" class="gros-bouton gros-bouton--large">Enregistrer</button>
    </div>
  </form>
</div>

<script id="donnees-congelateur" type="application/json"><?= json_encode($donnees, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
<?php fin_page(['js' => ['js/recette-formulaire.js', 'js/cave-commun.js', 'js/congelateur.js']]); // recette-formulaire.js : pour réduire la photo ?>

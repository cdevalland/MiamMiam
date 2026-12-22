<?php
/*
 * Morceaux communs aux formulaires qui reçoivent des photos (recette et vin).
 * Le comportement est dans assets/js/recette-formulaire.js.
 */

declare(strict_types=1);

/** Fin du bloc « Photos » : tuiles pour ajouter, prendre ou coller une photo, puis messages. Ferme <div id="photos">. */
function tuiles_ajout_photos(int $max): void
{
    ?>
          <label class="photo photo--ajouter">
            <img src="assets/icones/couleur/galerie.svg" alt="" width="40" height="40" id="ajouter-icone" hidden><img src="assets/icones/couleur/appareil-photo.svg" alt="" width="40" height="40" id="ajouter-icone-pc">
            <span id="ajouter-titre">Ajouter des photos</span>
            <input type="file" name="photos[]" accept="image/*" multiple id="champ-photos" data-max="<?= $max ?>">
          </label>
          <label class="photo photo--ajouter" id="prendre-photo" hidden>
            <img src="assets/icones/couleur/appareil-photo.svg" alt="" width="40" height="40">
            <span>Prendre une photo</span>
            <input type="file" accept="image/*" capture="environment" id="champ-appareil">
          </label>
          <div class="photo photo--ajouter photo--coller" id="coller-photo" hidden>
            <img src="assets/icones/couleur/presse-papiers.svg" alt="" width="40" height="40">
            <span class="photo__coller-titre">Coller une photo</span>
            <div class="photo__collage" id="zone-collage" contenteditable="true" role="textbox" aria-label="Coller une photo ici" autocapitalize="off" autocorrect="off" spellcheck="false" enterkeyhint="done"></div>
          </div>
        </div>
        <p class="petit" id="photos-info" role="status" hidden></p>
        <p class="encadre encadre--erreur" id="photos-alerte" role="alert" hidden></p>
<?php
}

/** Pop-up « Rogner la photo », à poser après le formulaire. */
function fenetre_rogner(): void
{
    ?>
<!-- Pop-up Rogner une photo -->
<div class="voile" id="rogner" hidden>
  <div class="fenetre rogner" role="dialog" aria-modal="true" aria-labelledby="rogner-titre">
    <div class="fenetre__tete">
      <img src="assets/icones/couleur/appareil-photo.svg" alt="" width="30" height="30">
      <h2 id="rogner-titre">Rogner la photo</h2>
      <button type="button" class="fermer" data-rogner-fermer aria-label="Fermer sans rogner">×</button>
    </div>
    <div class="rogner__scene" id="rogner-scene">
      <div class="rogner__cadre-image">
        <canvas id="rogner-vue"></canvas>
        <div class="rogner__zone" id="rogner-zone">
          <span class="rogner__poignee" data-coin="nw"></span><span class="rogner__poignee" data-coin="ne"></span>
          <span class="rogner__poignee" data-coin="sw"></span><span class="rogner__poignee" data-coin="se"></span>
        </div>
      </div>
    </div>
    <div class="fenetre__pied">
      <p class="petit rogner__aide">Fais glisser le cadre ou ses coins.</p>
      <div class="bulles bulles--egales" id="rogner-formats">
        <button type="button" class="bulle bulle--on" data-format="0">Libre</button>
        <button type="button" class="bulle" data-format="1.3333" title="Format des tuiles">4:3</button>
        <button type="button" class="bulle" data-format="1">Carré</button>
        <button type="button" class="bulle" data-tourner>↻ Tourner</button>
      </div>
      <div class="fenetre__liens">
        <button type="button" class="lien-bouton" data-rogner-fermer>Annuler</button>
        <button type="button" class="lien-bouton" id="rogner-tout">Toute la photo</button>
      </div>
      <button type="button" class="gros-bouton gros-bouton--large" id="rogner-ok">Rogner</button>
    </div>
  </div>
</div>
<?php
}

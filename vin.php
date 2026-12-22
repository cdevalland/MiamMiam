<?php
/*
 * Fiche d'un vin de la cave du foyer (vin.php?id=12).
 * Le stock, l'historique, les notes et le goût sont dessinés par assets/js/vin.js.
 */
require __DIR__ . '/inc/init.php';
require __DIR__ . '/inc/recettes.php';
require __DIR__ . '/inc/courses.php';

$moi = exiger_connexion();
if (!schema_a_jour()) {
    page_erreur('La base de données attend une mise à jour (page Installation, par l\'administrateur).', 'Vin');
}
$id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
$v = vin_charger($id, $moi);
if (!$v) {
    http_response_code(404);
    page_erreur('Ce vin n\'existe pas, ou il n\'est pas dans la cave de ton foyer.', 'Vin');
}
if (est_post() && csrf_ok() && ($_POST['action'] ?? '') === 'supprimer') {
    vin_supprimer($id);
    aller('cave.php?supprime');
}

$couleur = MM_COULEURS_VIN[$v['couleur']];
$titre = vin_titre($v);
$photos = vin_photos($id);
$autres = vin_avis_autres($v, $moi['id']);
$textes = [];
foreach (['region' => $v['region'], 'appellation' => $v['appellation']] as $genre => $nom) {
    if ($nom !== '') {
        $textes[$genre] = ['nom' => $nom] + cave_texte($v['foyer_id'], $genre, $nom);
    }
}
$plats = virgules_liste($v['plats']);
$aromes = virgules_liste($v['aromes']);
$annee = $v['millesime'] ? (string) $v['millesime'] : 'sans millésime';
$sousTitre = implode(' · ', array_filter([$v['appellation'], $annee]));
$cl = str_replace('.', ',', (string) $v['contenance']) . ' cl';
$libelles = array_filter([
    implode(', ', array_filter([$v['region'], $v['pays']])), $v['cepages'], $cl,
    $v['degre'] !== null ? str_replace('.', ',', (string) $v['degre']) . ' % vol.' : '',
]);
$axes = array_filter(MM_GOUTS, fn($k) => $k !== 'tanins' || $v['couleur'] === 'rouge', ARRAY_FILTER_USE_KEY);

$ia = explode(',', $v['propose_ia']);
$parIA = fn(string $champ, string $quoi) => in_array($champ, $ia, true) ? '<p class="petit">' . $quoi . ' par l\'IA. <a class="lien" href="vin-modifier.php?id=' . $id . '#details">Corriger</a></p>' : '';

debut_page(['titre' => 'Vin', 'onglet' => $titre . ' ' . ($v['millesime'] ?? ''), 'retour' => 'cave.php']);
?>
<main class="page fiche">
  <?php if (isset($_GET['enregistre'])): ?><?= encadre('Vin enregistré.') ?><?php endif; ?>
  <?php if (isset($_GET['photo'])): ?><?= encadre('La photo est dans la fiche.') ?><?php endif; ?>
  <?php if (!empty($_GET['photos'])): ?><?= encadre((string) $_GET['photos'], 'erreur') ?><?php endif; ?>

  <div class="fiche__barre fiche__barre--vin">
    <button type="button" class="pilule" id="favori" aria-pressed="false">
      <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="#c22b45" stroke-width="2.2" stroke-linejoin="round" aria-hidden="true"><path d="M12 20.5C5 15.5 2.500 12 2.500 8.500A5 5 0 0 1 12 6.500 5 5 0 0 1 21.500 8.500C21.500 12 19 15.500 12 20.500z"/></svg>
      <span id="favori-txt">Favori</span></button>
    <a class="pilule" href="vin-modifier.php?id=<?= $id ?>"><img src="assets/icones/couleur/crayon.svg" alt="" width="24" height="24"> Modifier</a>
    <a class="pilule" href="vin-modifier.php?copie=<?= $id ?>">+ Autre millésime</a>
    <details class="fiche__menu">
      <summary class="pilule" aria-label="Plus d'actions">···</summary>
      <div class="fiche__menu-dedans">
        <form method="post">
          <?= champ_csrf() ?>
          <input type="hidden" name="action" value="supprimer">
          <input type="hidden" name="id" value="<?= $id ?>">
          <p class="petit">Supprimer définitivement cette fiche, son historique, ses photos et les notes de tout le foyer ? Un vin fini n'a pas besoin d'être supprimé : il se cache tout seul.</p>
          <button type="submit" class="mini mini--danger"><img src="assets/icones/couleur/poubelle.svg" alt="" width="20" height="20"> Oui, supprimer</button>
        </form>
      </div>
    </details>
  </div>

  <section class="vin__tete">
    <div>
      <div class="vin__image" style="background: <?= e($couleur['fond']) ?>">
        <?php if ($photos): ?>
          <img class="photo-pleine" src="<?= e(photo_url($photos[0]['fichier'])) ?>" alt="Photo de <?= e($titre) ?>">
        <?php else: ?>
          <?= bouteille_svg($v) ?>
          <a class="mini vin__photo" href="vin-modifier.php?id=<?= $id ?>#photos" aria-label="Ajouter la photo de l'étiquette" title="Ajouter une photo"><img src="assets/icones/couleur/appareil-photo.svg" alt="" width="24" height="24"></a>
        <?php endif; ?>
      </div>
      <?php if (count($photos) > 1): ?>
        <div class="vin__autres">
          <?php foreach (array_slice($photos, 1) as $p): ?><img src="<?= e(photo_url($p['fichier'])) ?>" alt="Autre photo" loading="lazy"><?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
    <div class="vin__infos">
      <div>
        <h1><?= e($titre) ?></h1>
        <?php if ($v['domaine'] !== '' && $v['cuvee'] !== ''): ?><p class="vin__cuvee"><?= e($v['cuvee']) ?></p><?php endif; ?>
        <p class="vin__app"><?= e($sousTitre) ?></p>
      </div>
      <div class="bulles">
        <span class="lib lib--grand" style="background: <?= e($couleur['fond']) ?>"><?= e($couleur['nom']) ?></span>
        <?php foreach ($libelles as $l): ?><span class="lib lib--grand"><?= e($l) ?></span><?php endforeach; ?>
      </div>
      <?= $parIA('cepages', 'Cépages proposés') ?>
      <p class="vin__stock"><img src="assets/icones/couleur/foyer.svg" alt="" width="34" height="34"> <strong id="stock" aria-live="polite"></strong> <span class="petit">dans la cave du foyer</span></p>
      <div class="vin__actions">
        <button type="button" class="gros-bouton" id="ouvrir-sortie">Sortir une bouteille</button>
        <button type="button" class="gros-bouton gros-bouton--vert" id="ouvrir-achat">Ajouter des bouteilles</button>
      </div>
    </div>
  </section>

  <section class="carte-blanche carte-blanche--gauche carte-vin" id="ou" hidden>
    <div class="carte-vin__tete"><img src="assets/icones/couleur/loupe.svg" alt="" width="30" height="30"><h2>Où est-il ?</h2><a class="mini" id="ou-plan" href="cave-plan.php?vin=<?= $id ?>">Voir sur le plan</a></div>
    <div class="bulles" id="ou-places"></div>
    <p class="vin__a-ranger" id="ou-ranger"><span></span> <a class="mini mini--noir" href="cave-plan.php?ranger=<?= $id ?>">Ranger</a></p>
  </section>

  <section class="carte-blanche carte-blanche--gauche carte-vin">
    <div class="carte-vin__tete"><img src="assets/icones/couleur/minuteur.svg" alt="" width="30" height="30"><h2>Quand le boire ?</h2><span class="lib lib--grand" id="etat" hidden></span></div>
    <?php if ($v['boire_de'] || $v['boire_a']): ?>
      <div class="garde" id="garde" aria-hidden="true"><i class="garde__zone"></i><b class="garde__an"></b><span class="garde__txt"><?= date('Y') ?></span></div>
      <p><?php if ($v['boire_de'] && $v['boire_a']): ?>À boire de <strong><?= $v['boire_de'] ?></strong> à <strong><?= $v['boire_a'] ?></strong>
        <?php elseif ($v['boire_de']): ?>À boire à partir de <strong><?= $v['boire_de'] ?></strong>
        <?php else: ?>À boire avant fin <strong><?= $v['boire_a'] ?></strong><?php endif; ?></p>
      <?= $parIA('garde', 'Années proposées') ?>
    <?php else: ?>
      <p class="petit">Pas encore précisé. <a class="lien" href="vin-modifier.php?id=<?= $id ?>#garde">Indiquer les années</a></p>
    <?php endif; ?>
  </section>

  <div class="deux-colonnes deux-colonnes--egales">
    <div class="colonne">
      <section class="carte-blanche carte-blanche--gauche carte-vin">
        <div class="carte-vin__tete"><img src="assets/icones/couleur/etoile.svg" alt="" width="30" height="30"><h2>Notes et avis</h2></div>
        <div class="ma-note"><span class="ma-note__titre">Ma note</span><span class="etoiles-boutons" data-etoiles></span></div>
        <form id="form-avis">
          <label class="champ"><span>Mon commentaire</span>
            <textarea class="court" rows="2" maxlength="2000" id="commentaire" placeholder="Ce que j'en ai pensé…"><?= e($v['commentaire']) ?></textarea></label>
          <button type="submit" class="mini mini--noir" id="avis-enregistrer" hidden>Enregistrer mon commentaire</button>
        </form>
        <?php foreach ($autres as $a): ?>
          <p class="vin__avis"><strong><?= e($a['prenom']) ?></strong><?php if ($a['note']): ?> <span class="etoiles" aria-label="<?= (int) $a['note'] ?> sur 5"><?= str_repeat('★', (int) $a['note']) ?></span><?php endif; ?>
            <?php if ($a['commentaire'] !== ''): ?><br><?= nl2br(e($a['commentaire'])) ?><?php endif; ?></p>
        <?php endforeach; ?>
      </section>

      <section class="carte-blanche carte-blanche--gauche carte-vin">
        <div class="carte-vin__tete"><img src="assets/icones/couleur/etiquette.svg" alt="" width="30" height="30"><h2>Goût</h2>
          <button type="button" class="mini" id="gout-bouton" aria-pressed="false"></button></div>
        <div id="gout"></div>
        <?php if ($aromes): ?>
          <div class="bulles" aria-label="Arômes"><?php foreach ($aromes as $a): ?><span class="lib lib--grand lib--arome"><?= e($a) ?></span><?php endforeach; ?></div>
          <?= $parIA('aromes', 'Arômes proposés') ?>
        <?php endif; ?>
        <p class="petit" id="gout-source"></p>
      </section>

      <section class="carte-blanche carte-blanche--gauche carte-vin">
        <div class="carte-vin__tete"><img src="assets/icones/couleur/assiette.svg" alt="" width="30" height="30"><h2>Avec quoi le servir</h2></div>
        <?php if ($plats): ?>
          <div class="bulles"><?php foreach ($plats as $p): ?><a class="bulle-fixe" href="recettes.php?q=<?= e(rawurlencode($p)) ?>"><?= e($p) ?></a><?php endforeach; ?></div>
          <p class="petit">Touche un plat pour le chercher dans nos recettes.</p>
          <?= $parIA('plats', 'Plats proposés') ?>
        <?php else: ?>
          <p class="petit">Pas encore précisé. <a class="lien" href="vin-modifier.php?id=<?= $id ?>#accords">Ajouter des plats</a></p>
        <?php endif; ?>
      </section>
    </div>

    <div class="colonne">
      <section class="carte-blanche carte-blanche--gauche carte-vin">
        <div class="carte-vin__tete"><img src="assets/icones/couleur/feuille.svg" alt="" width="30" height="30"><h2>La région</h2></div>
        <?php foreach ($textes as $genre => $t): ?>
          <div class="descriptif" data-genre="<?= $genre ?>" data-nom="<?= e($t['nom']) ?>">
            <h3><?= e($t['nom']) ?></h3>
            <p class="descriptif__texte"><?= e($t['texte']) ?></p>
            <p class="petit"><span class="descriptif__source"><?= e($t['source']) ?></span>
              <button type="button" class="lien-bouton"><?= $t['texte'] === '' ? 'Écrire un descriptif' : 'Corriger' ?></button></p>
          </div>
        <?php endforeach; ?>
        <p class="petit"><?= $textes ? 'Ces textes sont communs à tous les vins de la même région ou de la même appellation.'
          : 'Région et appellation non précisées. <a class="lien" href="vin-modifier.php?id=' . $id . '">Les ajouter</a>' ?></p>
      </section>

      <section class="carte-blanche carte-blanche--gauche carte-vin">
        <div class="carte-vin__tete"><img src="assets/icones/couleur/saison.svg" alt="" width="30" height="30"><h2>Prix et mouvements</h2></div>
        <div class="vin__prix">
          <div><span class="petit">Prix d'achat moyen</span><strong id="prix-moyen"></strong></div>
          <div><span class="petit">Prix estimé</span><strong><?= $v['prix_estime'] !== null ? '≈ ' . e(euros($v['prix_estime'])) : '—' ?></strong></div>
        </div>
        <?php if ($v['prix_estime'] !== null): $lien = preg_match('#^https?://#i', $v['estime_source']); ?>
          <p class="petit">Prix estimé par bouteille<?= $v['estime_le'] ? ', noté le ' . e(date('d/m/Y', strtotime($v['estime_le']))) : '' ?><?php if ($lien): ?>, <a class="lien" href="<?= e($v['estime_source']) ?>" target="_blank" rel="noopener noreferrer">voir la source</a><?php elseif ($v['estime_source'] !== ''): ?>, source : <?= e($v['estime_source']) ?><?php endif; ?>.</p>
        <?php endif; ?>
        <div id="mouvements"></div>
      </section>
    </div>
  </div>
</main>

<!-- Pop-up Sortir une bouteille -->
<div class="voile" id="sortie" hidden>
  <form class="fenetre fenetre--petite" role="dialog" aria-modal="true" aria-labelledby="sortie-titre" id="form-sortie">
    <div class="fenetre__tete"><h2 id="sortie-titre">Sortir une bouteille</h2><button type="button" class="fermer" data-fermer aria-label="Fermer">×</button></div>
    <div class="fenetre__corps fenetre__corps--options">
      <p class="fenetre__rappel"><strong><?= e($titre) ?></strong> · <?= e($sousTitre) ?></p>
      <div class="combien"><span>Combien ?</span><button type="button" class="fermer" data-pas="-1" aria-label="Une de moins">−</button><output data-nombre></output><button type="button" class="fermer" data-pas="1" aria-label="Une de plus">+</button></div>
      <div class="quelles" id="quelles" hidden><strong>Laquelle prends-tu ?</strong><div class="bulles"></div></div>
      <div class="bulles" id="raisons"></div>
      <div class="avis-sortie" id="avis-sortie"><strong>Alors, il était comment ?</strong><span class="etoiles-boutons" id="etoiles-sortie"></span><span class="petit">Facultatif, tu pourras noter plus tard.</span></div>
      <label class="champ"><span>Date</span><input type="date" name="jour" max="<?= date('Y-m-d') ?>"></label>
      <p class="encadre encadre--erreur" role="alert" data-erreur hidden></p>
    </div>
    <div class="fenetre__pied"><button type="submit" class="gros-bouton gros-bouton--large"></button></div>
  </form>
</div>

<!-- Pop-up Ajouter des bouteilles -->
<div class="voile" id="achat" hidden>
  <form class="fenetre fenetre--petite" role="dialog" aria-modal="true" aria-labelledby="achat-titre" id="form-achat">
    <div class="fenetre__tete"><h2 id="achat-titre">Ajouter des bouteilles</h2><button type="button" class="fermer" data-fermer aria-label="Fermer">×</button></div>
    <div class="fenetre__corps fenetre__corps--options">
      <p class="fenetre__rappel"><strong><?= e($titre) ?></strong> · <?= e($sousTitre) ?></p>
      <div class="combien"><span>Combien ?</span><button type="button" class="fermer" data-pas="-1" aria-label="Une de moins">−</button><output data-nombre></output><button type="button" class="fermer" data-pas="1" aria-label="Une de plus">+</button></div>
      <label class="champ"><span>Prix d'une bouteille (€)</span><input type="text" inputmode="decimal" name="prix" autocomplete="off" placeholder="Exemple : 12,50"></label>
      <label class="champ"><span>Acheté chez</span><input type="text" name="vendeur" maxlength="120" list="vendeurs" autocomplete="off" placeholder="Vigneron, caviste, magasin…"></label>
      <datalist id="vendeurs"><?php foreach (cave_vendeurs($v['foyer_id']) as $x): ?><option value="<?= e($x) ?>"><?php endforeach; ?></datalist>
      <label class="champ"><span>Date d'achat</span><input type="date" name="jour" max="<?= date('Y-m-d') ?>"></label>
      <p class="petit">Un cadeau ? Laisse le prix vide.</p>
      <p class="encadre encadre--erreur" role="alert" data-erreur hidden></p>
    </div>
    <div class="fenetre__pied"><button type="submit" class="gros-bouton gros-bouton--large">Ajouter à la cave</button></div>
  </form>
</div>

<script id="donnees-vin" type="application/json"><?= json_encode(vin_etat($v) + [
    'plan' => (bool) cave_lieux($v['foyer_id']), 'an' => (int) date('Y'), 'jour' => date('Y-m-d'), 'mil' => $v['millesime'], 'de' => $v['boire_de'], 'a' => $v['boire_a'],
    'axes' => $axes, 'gout' => array_intersect_key($v, $axes), 'gout_source' => $v['gout_source'], 'prenom' => $moi['prenom'], 'raisons' => MM_RAISONS,
], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
<?php fin_page(['js' => ['js/cave-commun.js', 'js/vin.js', 'js/visionneuse.js']]); ?>

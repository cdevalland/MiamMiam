<?php
/*
 * Fiche d'une recette (recette.php?id=12).
 */
require __DIR__ . '/inc/init.php';
require __DIR__ . '/inc/recettes.php';
require __DIR__ . '/inc/courses.php';

$moi = exiger_connexion();
$id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
$r = $id ? recette_charger($id, $moi) : null;
if (!$r) {
    http_response_code(404);
    page_erreur('Cette recette n\'existe pas, ou elle n\'est pas partagée avec toi.', 'Recette');
}
$modifiable = peut_modifier($r, $moi);
$aMoi = $r['utilisateur_id'] === $moi['id'];

if (est_post() && csrf_ok()) {
    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'supprimer' && $modifiable) {
        recette_supprimer($id);
        aller('recettes.php?supprimee');
    }
    if ($action === 'copier' && !$aMoi && !$r['par_planning']) {
        $nouvelle = recette_copier($r, $moi);
        aller('recette.php?id=' . $nouvelle . '&copiee');
    }
}
$notes = notes_resume($id, $moi['id']);
$cuisinee = cuisinee_resume($id, $moi['id']);

$ingredients = ingredients_analyser($r['ingredients']);
$etapes = etapes_analyser($r['etapes']);
$type = recette_type($r);
$total = (int) $r['prep_min'] + (int) $r['cuisson_min'] + (int) $r['repos_min'];

$liees = [];
if ($r['liees_ids']) {
    foreach ($r['liees_ids'] as $lid) {
        if ($x = recette_charger($lid, $moi)) {
            $liees[] = $x;
        }
    }
}

/** Texte avec liens cliquables et retours à la ligne. */
function texte_riche(string $t): string
{
    $h = e($t);
    $h = preg_replace('#\bhttps?://[^\s<]+#i', '<a class="lien" href="$0" target="_blank" rel="noopener">$0</a>', $h);
    return nl2br($h);
}

$infos = [];
if ($r['portions']) {
    $infos[] = ['Pour', nombre_txt($r['portions']) . ' ' . ($r['portions_unite'] ?: '')];
}
foreach (['prep_min' => 'Préparation', 'cuisson_min' => 'Cuisson', 'repos_min' => 'Repos'] as $k => $nom) {
    if ($r[$k]) {
        $infos[] = [$nom, duree_txt($r[$k])];
    }
}
if ($total && count($infos) > 2) {
    $infos[] = ['Total', duree_txt($total)];
}

// Depuis le planning : quantités pour le nombre de personnes prévu, et retour au planning
$pour = (float) ($_GET['pour'] ?? 0);
$parPersonne = preg_match('/^(pers|part|portion|convive|assiette|$)/i', trim((string) $r['portions_unite']));
$pour = $r['portions'] && $parPersonne && $pour >= 1 && $pour <= 99 ? $pour : null;
$depuisPlanning = ($_GET['depuis'] ?? '') === 'planning';

// Qui lit cette recette, quand elle n'est pas partagée avec toute la famille
$luParFoyer = $r['au_planning'] && count(foyer_membres(foyer_de($moi['id']))) > 1 ? ' Ton foyer la lit tant qu\'elle est au planning.' : '';
$droitsPrivee = 'C\'est ta recette. Elle est privée : ' . ($luParFoyer ? 'la famille ne la voit pas.' . $luParFoyer : 'personne d\'autre ne la voit.');

debut_page(['titre' => 'Recette', 'onglet' => $r['titre'], 'retour' => $depuisPlanning ? 'planification.php' : 'recettes.php']);
?>
<main class="page fiche">
  <?php if (isset($_GET['enregistree'])): ?><?= encadre('Recette enregistrée.') ?><?php endif; ?>
  <?php if (isset($_GET['copiee'])): ?><?= encadre('Copiée dans tes recettes : tu peux maintenant l\'adapter à ta façon.') ?><?php endif; ?>
  <?php if (isset($_GET['page'])): ?><?= encadre('La photo de la page est dans la recette.') ?><?php endif; ?>
  <?php if (!empty($_GET['photos'])): ?><?= encadre((string) $_GET['photos'], 'erreur') ?><?php endif; ?>

  <div class="fiche__barre">
    <span class="fiche__droits" id="droits"><?php
      if ($aMoi) {
          echo e($r['privee'] ? $droitsPrivee
              : ($moi['partage'] ? 'C\'est ta recette, partagée avec la famille.' : 'C\'est ta recette. Tu ne partages pas tes recettes (voir tes réglages).' . $luParFoyer));
      } elseif ($r['par_planning']) {
          echo 'Recette de ' . e($r['auteur']) . ', gardée pour ton foyer : tu peux la lire tant qu\'elle est au planning.';
      } else {
          echo 'Recette de ' . e($r['auteur']) . ' : tu peux la lire, la noter et la copier' . ($modifiable ? '. En tant qu\'administrateur, tu peux aussi la modifier.' : '.');
      }
    ?></span>
    <?php if ($aMoi): ?>
      <a class="pilule pilule--rouge" href="recette-modifier.php?id=<?= $id ?>"><img src="assets/icones/couleur/crayon.svg" alt="" width="22" height="22"> Modifier</a>
    <?php elseif (!$r['par_planning']): ?>
      <form method="post">
        <?= champ_csrf() ?>
        <input type="hidden" name="action" value="copier">
        <input type="hidden" name="id" value="<?= $id ?>">
        <button type="submit" class="pilule pilule--rouge"><img src="assets/icones/couleur/presse-papiers.svg" alt="" width="22" height="22"> Copier dans mes recettes</button>
      </form>
    <?php endif; ?>
    <?php if (schema_a_jour()): ?>
      <a class="pilule" href="planification.php?planifier=<?= $id ?>"><img src="assets/icones/3d/planification.webp" alt="" width="24" height="24"> Planifier</a>
    <?php endif; ?>
    <button type="button" class="pilule" id="imprimer"><img src="assets/icones/couleur/imprimante.svg" alt="" width="22" height="22"> <span class="cache-tel">Imprimer / PDF</span></button>
    <details class="fiche__menu">
      <summary class="pilule" aria-label="Plus d'actions">···</summary>
      <div class="fiche__menu-dedans" role="menu">
        <?php if ($aMoi): ?>
          <button type="button" class="menu-ligne" role="menuitem" id="basculer-privee" data-privee="<?= $r['privee'] ? 1 : 0 ?>">
            <?= $r['privee'] ? 'Partager à nouveau cette recette' : 'Rendre cette recette privée' ?></button>
        <?php elseif ($modifiable): ?>
          <a class="menu-ligne" role="menuitem" href="recette-modifier.php?id=<?= $id ?>">Modifier (administrateur)</a>
        <?php endif; ?>
        <button type="button" class="menu-ligne" role="menuitem" data-bientot="Bientôt : export JSON et texte.">Exporter (JSON, texte)</button>
        <?php if ($modifiable): ?>
          <details class="menu-suppr">
            <summary class="menu-ligne menu-ligne--danger">Supprimer la recette<?= $aMoi ? '' : ' (administrateur)' ?></summary>
            <form method="post">
              <?= champ_csrf() ?>
              <input type="hidden" name="action" value="supprimer">
              <input type="hidden" name="id" value="<?= $id ?>">
              <p class="petit">Supprimer définitivement cette recette et ses photos ?</p>
              <button type="submit" class="mini mini--danger"><img src="assets/icones/couleur/poubelle.svg" alt="" width="20" height="20"> Oui, supprimer</button>
            </form>
          </details>
        <?php endif; ?>
      </div>
    </details>
  </div>

  <div class="fiche__photos<?= count($r['photos']) > 1 ? ' fiche__photos--plusieurs' : '' ?>">
    <?php if ($r['photos']): ?>
      <?php foreach ($r['photos'] as $i => $ph): ?>
        <img src="<?= e(photo_url($ph['fichier'])) ?>" alt="<?= $i ? '' : e($r['titre']) ?>" width="<?= (int) $ph['largeur'] ?>" height="<?= (int) $ph['hauteur'] ?>"<?= $i ? ' loading="lazy"' : '' ?>>
      <?php endforeach; ?>
    <?php else: ?>
      <div class="fiche__sans-photo" style="background: <?= e(fond_plat($type)) ?>">
        <img src="<?= e(icone_plat($type)) ?>" alt="" width="160" height="160">
      </div>
    <?php endif; ?>
    <span class="fiche__privee" id="etiquette-privee"<?= $r['privee'] ? '' : ' hidden' ?>>Recette privée</span>
    <?php if (!$r['photos']): ?><span class="fiche__sans-photo-txt">Pas encore de photo : icône du type de plat</span><?php endif; ?>
  </div>

  <div class="fiche__tete">
    <h1><?= e($r['titre']) ?></h1>
    <span class="fiche__auteur"><img src="assets/icones/couleur/personne.svg" alt="" width="18" height="18">
      <?= e($r['auteur']) ?><?= $aMoi ? ' (moi)' : '' ?><?= $r['copie_de_txt'] ? ' · ' . e($r['copie_de_txt']) : '' ?></span>
    <?php if ($r['description']): ?><p class="fiche__desc"><?= e($r['description']) ?></p><?php endif; ?>
    <?php if ($r['libelles']): ?>
      <div class="bulles">
        <?php foreach ($r['libelles'] as $l): ?>
          <a class="bulle-fixe" href="recettes.php?libelle=<?= (int) $l['id'] ?>" title="Toutes les recettes « <?= e($l['nom']) ?> »" style="background: <?= e($l['fond']) ?>; border-color: <?= e($l['bord']) ?>"><?= e($l['nom']) ?></a>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>

  <?php if ($infos): ?>
    <div class="fiche__infos">
      <?php foreach ($infos as [$k, $val]): ?>
        <div class="info"<?= $k === 'Pour' ? ' id="info-pour"' : '' ?>><span><?= e($k) ?></span><strong><?= e($val) ?></strong></div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>

  <div class="ma-note">
    <span class="ma-note__titre">Ma note</span>
    <span class="etoiles-boutons" id="etoiles" data-note="<?= (int) $notes['moi'] ?>">
      <?php for ($k = 1; $k <= 5; $k++): ?>
        <button type="button" data-n="<?= $k ?>" aria-label="Donner <?= $k ?> étoile<?= $k > 1 ? 's' : '' ?>" aria-pressed="<?= $k <= (int) $notes['moi'] ? 'true' : 'false' ?>"><?= $k <= (int) $notes['moi'] ? '★' : '☆' ?></button>
      <?php endfor; ?>
    </span>
    <span class="petit"><?= $notes['nb']
      ? 'Les autres membres : ' . e(str_replace('.', ',', (string) round($notes['moyenne'], 1))) . '★ (' . $notes['nb'] . ' avis)'
      : 'Pas encore notée par les autres membres' ?></span>
  </div>

  <?php if ($etapes): ?>
    <button type="button" class="bouton-cuisine" id="ouvrir-cuisine">
      <img src="assets/icones/3d/cuisinier.webp" alt="" width="32" height="32"> Mode cuisine</button>
  <?php endif; ?>

  <div class="deux-colonnes">
    <section class="carte-blanche carte-blanche--gauche" id="ingredients">
      <div class="carte__tete">
        <h2>Ingrédients</h2>
        <?php if ($r['portions']): ?>
          <div class="portions">
            <button type="button" id="moins" aria-label="Une part de moins">−</button>
            <span id="portions-txt" aria-live="polite"><?= e(nombre_txt($r['portions']) . ' ' . ($r['portions_unite'] ?: '')) ?></span>
            <button type="button" id="plus" aria-label="Une part de plus">+</button>
          </div>
        <?php endif; ?>
      </div>
      <p class="petit ajuste" id="ajuste" hidden></p>
      <?php if (!$ingredients): ?><p class="petit">Pas encore d'ingrédients.</p><?php endif; ?>
      <?php $partie = false; foreach ($ingredients as $ing): ?>
        <?php if ($ing['partie'] !== $partie): $partie = $ing['partie']; if ($partie !== null): ?>
          <h3 class="sous-partie"><?= e($partie) ?></h3>
        <?php endif; endif; ?>
        <?php
          $debut = $ing['quantite'] !== null && str_ends_with($ing['texte'], $ing['nom'])
              ? mb_substr($ing['texte'], 0, mb_strlen($ing['texte']) - mb_strlen($ing['nom'])) : '';
          $fin = $debut === '' ? $ing['texte'] : $ing['nom'];
          // « 250 g de farine » : seul « 250 g » en gras
          if ($debut !== '' && preg_match('/^(.*?)\s*(de\s+|d\'\s*|d’\s*)$/u', $debut, $m)) {
              $debut = $m[1];
              $fin = $m[2] . $fin;
          }
          $qte = $debut !== '' ? trim(nombre_txt($ing['quantite']) . ($ing['quantite2'] !== null ? '-' . nombre_txt($ing['quantite2']) : '') . ' ' . ($ing['unite'] ?? '')) : '';
        ?>
        <button type="button" class="ingredient" aria-pressed="false"><span class="case" aria-hidden="true">✓</span>
          <span><?php if ($debut !== ''): ?><strong class="qte" data-q="<?= e((string) $ing['quantite']) ?>" data-q2="<?= e((string) $ing['quantite2']) ?>" data-u="<?= e((string) $ing['unite']) ?>" data-texte="<?= e(rtrim($debut)) ?>"><?= e(rtrim($debut)) ?></strong> <?php endif; ?><?= e($fin) ?></span></button>
      <?php endforeach; ?>
      <?php if ($ingredients && schema_a_jour()): ?>
        <button type="button" class="bouton-courses" id="vers-courses"><img src="assets/icones/couleur/liste-panier.svg" alt="" width="28" height="28"> Ajouter aux courses</button>
      <?php endif; ?>
    </section>

    <section class="carte-blanche carte-blanche--gauche" id="etapes">
      <h2>Étapes</h2>
      <?php if (!$etapes): ?><p class="petit">Pas encore d'étapes.</p>
      <?php else: ?><p class="petit">Touche le numéro d'une étape pour la marquer comme faite.</p><?php endif; ?>
      <?php foreach ($etapes as $p): ?>
        <?php if ($p['nom'] !== null): ?><h3 class="sous-partie"><?= e($p['nom']) ?></h3><?php endif; ?>
        <?php foreach ($p['etapes'] as $et): ?>
          <div class="etape" data-num="<?= $et['num'] ?>" data-partie="<?= e((string) $p['nom']) ?>" data-minutes="<?= (int) $et['minutes'] ?>">
            <button type="button" class="etape__num" aria-pressed="false" aria-label="Étape <?= $et['num'] ?>, à faire"><?= $et['num'] ?></button>
            <div class="etape__corps">
              <span class="etape__txt"><?= e($et['texte']) ?></span>
              <?php if ($et['minutes']): ?>
                <button type="button" class="mini mini--jaune minuteur-lancer" data-minutes="<?= (int) $et['minutes'] ?>">
                  <img src="assets/icones/couleur/minuteur.svg" alt="" width="18" height="18"> Minuteur <?= e(duree_txt($et['minutes'])) ?></button>
              <?php endif; ?>
            </div>
          </div>
        <?php endforeach; ?>
      <?php endforeach; ?>
    </section>
  </div>

  <?php if ($r['notes']): ?>
    <section class="carte-blanche carte-blanche--gauche">
      <h2>Notes et astuces</h2>
      <p><?= texte_riche($r['notes']) ?></p>
    </section>
  <?php endif; ?>

  <?php if ($liees): ?>
    <section class="fiche__liees">
      <h2>Recettes liées</h2>
      <div class="mini-tuiles">
        <?php foreach ($liees as $x): $tx = recette_type($x); $ph = $x['photos'][0] ?? null; ?>
          <a class="mini-tuile" href="recette.php?id=<?= $x['id'] ?>">
            <span class="mini-tuile__img" style="background: <?= e(fond_plat($tx)) ?>">
              <img src="<?= e($ph ? photo_url($ph['fichier'], true) : icone_plat($tx)) ?>" alt=""<?= $ph ? ' class="photo-pleine"' : '' ?>>
            </span>
            <span><strong><?= e($x['titre']) ?></strong><br><span class="petit">de <?= e($x['auteur']) ?></span></span>
          </a>
        <?php endforeach; ?>
      </div>
    </section>
  <?php endif; ?>

  <?php $source = array_values(array_filter($r['libelles'], fn($l) => $l['code'] === 'source'))[0]['nom'] ?? null; ?>
  <section class="carte-blanche carte-blanche--gauche fiche__fin">
    <div class="fiche__fin-texte">
      <?php if ($source || $r['source_url']): ?>
        <span><strong>Source :</strong> <?= e($source ?? '') ?>
          <?php if ($r['source_url']): ?> · <a class="lien" href="<?= e($r['source_url']) ?>" target="_blank" rel="noopener">voir la recette d'origine</a><?php endif; ?></span>
      <?php endif; ?>
      <span id="cuisinee-txt"><?= $cuisinee['nb']
        ? 'Cuisinée par toi ' . $cuisinee['nb'] . ' fois, dernière fois le ' . e($cuisinee['derniere']) . '.'
        : 'Tu ne l\'as pas encore faite.' ?></span>
    </div>
    <button type="button" class="bouton-vert" id="faite">Je l'ai faite aujourd'hui</button>
  </section>
</main>
<div class="minuteurs" id="minuteurs" aria-live="polite"></div>

<script id="donnees-recette" type="application/json"><?= json_encode([
    'id' => $id, 'titre' => $r['titre'], 'portions' => $r['portions'], 'unite' => (string) $r['portions_unite'],
    'pour' => $pour, 'droitsPrivee' => $droitsPrivee,
], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
<?php fin_page(['js' => ['js/courses-commun.js', 'js/recette.js', 'js/visionneuse.js']]); ?>

<?php
/*
 * Page Recettes : toutes les recettes visibles, en tuiles.
 * (Version simple ; la recherche, le filtre et les options d'affichage arrivent ensuite.)
 */
require __DIR__ . '/inc/init.php';
require __DIR__ . '/inc/recettes.php';

$moi = exiger_connexion();
$recettes = recettes_liste($moi);

// Type de plat de chaque recette, pour l'icône quand il n'y a pas de photo
$types = [];
foreach (groupes_libelles() as $g) {
    if ($g['code'] === 'type') {
        foreach ($g['libelles'] as $l) {
            $types[$l['id']] = $l;
        }
    }
}

debut_page(['titre' => 'Recettes', 'retour' => './']);
?>
<main class="page">
  <?php if (isset($_GET['supprimee'])): ?><?= encadre('Recette supprimée.') ?><?php endif; ?>
  <p class="resultats"><strong><?= count($recettes) ?> recette<?= count($recettes) > 1 ? 's' : '' ?></strong></p>

  <?php if (!$recettes): ?>
    <div class="carte-blanche">
      <img class="carte-blanche__icone" src="assets/icones/3d/recettes.webp" alt="" width="64" height="64">
      <p><strong>Pas encore de recette.</strong></p>
      <p><a class="gros-bouton" href="recette-modifier.php">Ajouter la première</a></p>
    </div>
  <?php endif; ?>

  <div class="grille-recettes">
    <?php foreach ($recettes as $x):
      $type = null;
      foreach ($x['libelles'] as $lid) { if (isset($types[$lid])) { $type = $types[$lid]; break; } } ?>
      <a class="tuile-recette" href="recette.php?id=<?= $x['id'] ?>">
        <span class="tuile-recette__img" style="background: <?= e(fond_plat($type)) ?>">
          <?php if ($x['photo']): ?>
            <img class="photo-pleine" src="<?= e(photo_url($x['photo'], true)) ?>" alt="" loading="lazy">
          <?php else: ?>
            <img src="<?= e(icone_plat($type)) ?>" alt="" width="96" height="96" loading="lazy">
          <?php endif; ?>
        </span>
        <span class="tuile-recette__texte">
          <strong><?= e($x['titre']) ?></strong>
          <?php if ($x['utilisateur_id'] !== $moi['id']): ?><span class="petit">de <?= e($x['auteur']) ?></span><?php endif; ?>
          <?php if ($x['description']): ?><span class="tuile-recette__desc"><?= e($x['description']) ?></span><?php endif; ?>
        </span>
      </a>
    <?php endforeach; ?>
  </div>

  <a class="bouton-flottant" href="recette-modifier.php" aria-label="Nouvelle recette" title="Nouvelle recette">
    <svg width="30" height="30" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="3.2" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
  </a>
</main>
<?php fin_page(); ?>

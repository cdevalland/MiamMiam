<?php
require __DIR__ . '/inc/init.php';
require __DIR__ . '/inc/sauvegarde.php';

$utilisateur = utilisateur_connecte();
$rappel = $utilisateur && $utilisateur['role'] === 'admin' && sauvegarde_a_faire($derniere = derniere_sauvegarde());

// Les gros boutons de l'accueil. « bientôt » : la page n'existe pas encore.
$tuiles = [
    ['id' => 'recettes',      'titre' => 'Recettes',                 'icone' => 'recettes',      'detail' => 'Toutes les recettes de la famille', 'bientot' => false],
    ['id' => 'courses',       'titre' => 'Courses',                  'icone' => 'courses',       'detail' => 'Les listes de la maison',           'bientot' => false],
    ['id' => 'cave',          'titre' => 'Cave',                     'icone' => 'cave',          'detail' => 'Les bouteilles de vin',             'bientot' => false],
    ['id' => 'congelateur',   'titre' => 'Congélateur',              'icone' => 'congelateur',   'detail' => 'Ce qu\'il y a au frais',            'bientot' => false],
    ['id' => 'garde-manger',  'titre' => 'Garde-manger',             'icone' => 'garde-manger',  'detail' => 'Les réserves du placard',           'bientot' => false],
    ['id' => 'planification', 'titre' => 'Planification des repas', 'icone' => 'planification', 'detail' => 'Les menus de la semaine',           'bientot' => false],
];
?>
<?php debut_page(); ?>
<?php if ($rappel): ?>
<p class="bandeau">Attention, pense à faire une sauvegarde de MiamMiam : <?= $derniere ? 'la dernière date du ' . e(date('d/m/Y', strtotime($derniere['le']))) : 'il n\'y en a encore aucune' ?>.
  <a href="sauvegarde.php">Faire une sauvegarde</a></p>
<?php endif; ?>

<main class="accueil">
  <h1 class="visuellement-cache">Accueil</h1>
  <nav class="tuiles" aria-label="Rubriques">
    <?php foreach ($tuiles as $t): ?>
      <?php if (!$t['bientot']): ?>
      <a class="tuile tuile--<?= e($t['id']) ?>" href="<?= e($t['id']) ?>.php">
      <?php else: ?>
      <button type="button" class="tuile tuile--<?= e($t['id']) ?>" data-bientot="<?= e($t['titre'] . ' : bientôt disponible.') ?>">
      <?php endif; ?>
        <?php if ($t['bientot']): ?><span class="tuile__badge">Bientôt</span><?php endif; ?>
        <img class="tuile__icone" src="assets/icones/3d/<?= e($t['icone']) ?>.webp" alt="" width="256" height="256">
        <span class="tuile__titre"><?= e($t['titre']) ?></span>
        <span class="tuile__detail"><?= e($t['detail']) ?></span>
      <?= $t['bientot'] ? '</button>' : '</a>' ?>
    <?php endforeach; ?>
  </nav>
</main>

<?php fin_page(); ?>

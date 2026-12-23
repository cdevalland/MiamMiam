<?php
/*
 * Fiche d'un contact de la cave (contact.php?id=12) : coordonnées, notes, achats, bouteilles encore en cave.
 * Les pop-up (modifier, réunir, racheter) sont dans assets/js/contacts.js.
 */
require __DIR__ . '/inc/init.php';
require __DIR__ . '/inc/recettes.php';
require __DIR__ . '/inc/courses.php';

$moi = exiger_connexion();
if (!schema_a_jour()) {
    page_erreur('La base de données attend une mise à jour (page Installation, par l\'administrateur).', 'Contact');
}
$monFoyer = foyer_de($moi['id']);
$c = contact_charger((int) ($_GET['id'] ?? 0), $monFoyer);
if (!$c) {
    http_response_code(404);
    page_erreur('Ce contact n\'existe pas, ou il n\'est pas dans la cave de ton foyer.', 'Contact');
}

$type = MM_TYPES_CONTACT[$c['type']] ?? MM_CONTACT_SANS_TYPE;
$achats = contact_achats($monFoyer, $c['id']);
$bilan = achats_bilan($achats);
$jours = $enCave = $dernierPrix = [];
foreach ($achats as $a) {
    $jours[$a['jour']][] = $a;
    if ($a['stock'] > 0) {
        $enCave[$a['vin_id']] = $a;
    }
    $dernierPrix[$a['vin_id']] ??= $a['prix']; // les achats vont du plus récent au plus ancien
}
$mois = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
$enLettres = fn(string $j) => ((int) substr($j, 8) === 1 ? '1er' : (int) substr($j, 8)) . ' ' . $mois[(int) substr($j, 5, 2) - 1] . ' ' . substr($j, 0, 4);
$nomVin = fn(array $a) => implode(', ', array_filter([$a['domaine'], $a['cuvee']]));
$detailVin = fn(array $a) => implode(', ', array_filter([$a['appellation'], $a['millesime'] ?: 'sans millésime', $a['contenance'] == 75 ? '' : str_replace('.', ',', (string) $a['contenance']) . ' cl']));
$ligneVin = fn(array $a, string $detail) => '<a class="achat__vin" href="vin.php?id=' . $a['vin_id'] . '"><span class="pastille-vin" style="background: ' . MM_COULEURS_VIN[$a['couleur']]['pastille'] . '"></span>'
    . '<span><strong>' . e($nomVin($a)) . '</strong><span class="petit">' . e($detail) . '</span></span></a>';
$carte = implode(', ', array_filter([$c['adresse'], str_contains(sans_accents($c['adresse']), sans_accents($c['ville'])) ? '' : $c['ville']]));

// Coordonnée => icône et lien
$infos = array_filter([
    'personne' => [$c['personne'], 'personne', null],
    'tel'      => [$c['tel'], 'telephone', 'tel:' . preg_replace('/(?!^\+)\D/', '', str_replace('(0)', '', $c['tel']))],
    'mail'     => [$c['mail'], 'enveloppe', 'mailto:' . $c['mail']],
    'site'     => [preg_replace('#^https?://(www\.)?|/$#i', '', $c['site']), 'web', site_url($c['site'])],
    'adresse'  => [$carte, 'epingle', 'https://www.google.com/maps/dir/?api=1&destination=' . rawurlencode(($c['adresse'] === '' ? '' : $c['nom'] . ', ') . $carte)],
], fn($x) => $x[0] !== '');
$dehors = ' target="_blank" rel="noopener noreferrer"';

$ajoute = max(0, (int) ($_GET['achat'] ?? 0));
$donnees = [
    'types' => MM_TYPES_CONTACT, 'sansType' => MM_CONTACT_SANS_TYPE, 'jour' => date('Y-m-d'),
    'contacts' => array_map(fn($x) => ['id' => $x['id'], 'nom' => $x['nom'], 'nb' => $x['nb']], cave_contacts($monFoyer)),
    'contact' => array_intersect_key($c, MM_CHAMPS_CONTACT + ['id' => 1, 'nom' => 1, 'type' => 1, 'notes' => 1]),
];

debut_page(['titre' => 'Contact', 'onglet' => $c['nom'] . ' — MiamMiam', 'retour' => 'contacts.php', 'classe' => 'page-cave']);
?>
<main class="page fiche">
  <?php if (isset($_GET['enregistre'])): ?><?= encadre('Contact enregistré.') ?><?php endif; ?>
  <?php if (isset($_GET['reuni'])): ?><?= encadre('Les deux contacts sont réunis.') ?><?php endif; ?>
  <?php if ($ajoute): ?><p class="encadre encadre--ok" role="status"><?= $ajoute > 1 ? "$ajoute bouteilles ajoutées" : 'Une bouteille ajoutée' ?> à la cave.<?php if (cave_lieux($monFoyer) && ($vinAjoute = (int) ($_GET['vin'] ?? 0))): ?> <a class="lien" href="cave-plan.php?ranger=<?= $vinAjoute ?>">Ranger</a><?php endif; ?></p><?php endif; ?>

  <div class="contact__tete">
    <span class="contact__icone contact__icone--grande" style="background: <?= $type['fond'] ?>"><img src="assets/icones/couleur/<?= $type['icone'] ?>.svg" alt="" width="52" height="52"></span>
    <div><h1><?= e($c['nom']) ?></h1><p><?= e(implode(' · ', array_filter([$type['nom'], $c['ville']]))) ?></p></div>
  </div>
  <div class="contact__actions">
    <?php foreach (['tel' => 'Appeler', 'mail' => 'Écrire', 'adresse' => 'Itinéraire'] as $k => $nom): if (isset($infos[$k])): ?>
      <a class="pilule" href="<?= e($infos[$k][2]) ?>"<?= $k === 'adresse' ? $dehors : '' ?>><img src="assets/icones/couleur/<?= $infos[$k][1] ?>.svg" alt="" width="26" height="26"> <?= $nom ?></a>
    <?php endif; endforeach; ?>
    <button type="button" class="pilule" id="modifier"><img src="assets/icones/couleur/crayon.svg" alt="" width="26" height="26"> Modifier</button>
  </div>

  <div class="deux-colonnes deux-colonnes--egales">
    <div class="colonne">
      <section class="carte-blanche carte-blanche--gauche carte-vin">
        <h2>Mes achats</h2>
        <?php if ($achats): ?>
          <div class="chiffres">
            <div><strong><?= $bilan['nb'] ?></strong><span class="petit">bouteille<?= $bilan['nb'] > 1 ? 's' : '' ?></span></div>
            <div><strong><?= $bilan['total'] === null ? '—' : e(euros($bilan['total'])) ?></strong><span class="petit">dépensés</span></div>
            <div><strong><?= $bilan['moyen'] === null ? '—' : e(euros($bilan['moyen'])) ?></strong><span class="petit">en moyenne</span></div>
          </div>
          <?php foreach ($jours as $jour => $liste): $duJour = achats_bilan($liste)['total']; ?>
            <div>
              <div class="achats__jour"><h3><?= $enLettres($jour) ?></h3><?php if ($duJour !== null): ?><span class="petit"><?= e(euros($duJour)) ?></span><?php endif; ?></div>
              <?php foreach ($liste as $a): ?>
                <div class="achat">
                  <?= $ligneVin($a, $detailVin($a) . ' · ' . ($a['prix'] === null ? $a['nombre'] . ' bouteille' . ($a['nombre'] > 1 ? 's' : '') : $a['nombre'] . "\u{a0}×\u{a0}" . euros($a['prix']))) ?>
                  <button type="button" class="mini" data-racheter="<?= e(json_encode(['id' => $a['vin_id'], 'nom' => $nomVin($a), 'detail' => $detailVin($a), 'nombre' => $a['nombre'],
                      'prix' => $dernierPrix[$a['vin_id']] === null ? '' : str_replace(',00', '', number_format($dernierPrix[$a['vin_id']], 2, ',', '')), 'mil' => (bool) $a['millesime']], JSON_UNESCAPED_UNICODE)) ?>" aria-label="Racheter <?= e($nomVin($a)) ?>">Racheter</button>
                </div>
              <?php endforeach; ?>
            </div>
          <?php endforeach; ?>
        <?php else: ?>
          <p>Aucun achat pour l'instant. Ils s'ajoutent quand tu écris « <?= e($c['nom']) ?> » dans « Acheté chez ».</p>
        <?php endif; ?>
      </section>
    </div>

    <div class="colonne">
      <section class="carte-blanche carte-blanche--gauche carte-vin">
        <h2>Coordonnées</h2>
        <?php foreach ($infos as $k => [$texte, $icone, $lien]): ?>
          <p class="contact__info"><img src="assets/icones/couleur/<?= $icone ?>.svg" alt="" width="26" height="26">
            <?php if ($lien): ?><a class="lien" href="<?= e($lien) ?>"<?= in_array($k, ['site', 'adresse'], true) ? $dehors : '' ?>><?= e($texte) ?></a><?php else: ?><span><?= e($texte) ?></span><?php endif; ?></p>
        <?php endforeach; ?>
        <?php if (!$infos): ?>
          <p>Pas encore de téléphone, de mail ou d'adresse.</p>
          <button type="button" class="mini" id="completer">Les ajouter</button>
        <?php endif; ?>
      </section>

      <?php if ($c['notes'] !== ''): ?>
        <section class="carte-blanche carte-blanche--gauche carte-vin"><h2>Notes</h2><p class="contact__notes"><?= nl2br(e($c['notes'])) ?></p></section>
      <?php endif; ?>

      <?php if ($enCave): ?>
        <section class="carte-blanche carte-blanche--gauche carte-vin">
          <div class="carte-vin__tete"><h2>Encore en cave</h2><strong><?= array_sum(array_column($enCave, 'stock')) ?></strong></div>
          <div>
            <?php foreach ($enCave as $a): ?>
              <div class="achat"><?= $ligneVin($a, $detailVin($a) . ($a['ailleurs'] ? ' · acheté aussi ailleurs' : '')) ?><strong>× <?= $a['stock'] ?></strong></div>
            <?php endforeach; ?>
          </div>
        </section>
      <?php endif; ?>
    </div>
  </div>
</main>
<?= fenetres_contact() ?>

<!-- Pop-up Racheter -->
<div class="voile" id="rachat" hidden>
  <form class="fenetre fenetre--petite" role="dialog" aria-modal="true" aria-labelledby="rachat-titre" id="form-rachat">
    <div class="fenetre__tete"><h2 id="rachat-titre">Racheter</h2><button type="button" class="fermer" data-fermer aria-label="Fermer">×</button></div>
    <div class="fenetre__corps fenetre__corps--options">
      <p class="fenetre__rappel"><strong id="rachat-vin"></strong><br><span id="rachat-detail"></span><br>Chez <?= e($c['nom']) ?></p>
      <div class="combien"><span>Combien ?</span><button type="button" class="fermer" data-pas="-1" aria-label="Une de moins">−</button><output data-nombre></output><button type="button" class="fermer" data-pas="1" aria-label="Une de plus">+</button></div>
      <label class="champ"><span>Prix d'une bouteille (€)</span><input type="text" inputmode="decimal" name="prix" autocomplete="off" placeholder="Exemple : 12,50"></label>
      <p class="petit" id="rachat-prix">C'est le dernier prix payé. Corrige-le s'il a changé.</p>
      <label class="champ"><span>Date d'achat</span><input type="date" name="jour" max="<?= date('Y-m-d') ?>"></label>
      <a class="lien" id="rachat-millesime" href="#">C'est un autre millésime</a>
      <p class="encadre encadre--erreur" role="alert" data-erreur hidden></p>
    </div>
    <div class="fenetre__pied"><button type="submit" class="gros-bouton gros-bouton--large"></button></div>
  </form>
</div>

<script id="donnees-contacts" type="application/json"><?= json_encode($donnees, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
<?php fin_page(['js' => ['js/cave-commun.js', 'js/contacts.js']]); ?>

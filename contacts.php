<?php
/*
 * Contacts de la cave : vignerons, cavistes, magasins… chez qui le foyer achète son vin.
 * Tous les contacts sont envoyés une fois en JSON ; la recherche et les bulles agissent
 * dans le navigateur (assets/js/contacts.js).
 */
require __DIR__ . '/inc/init.php';
require __DIR__ . '/inc/recettes.php';
require __DIR__ . '/inc/courses.php';

$moi = exiger_connexion();
if (!schema_a_jour()) {
    page_erreur('Les contacts de la cave arrivent bientôt : la base de données attend une mise à jour (page Installation, par l\'administrateur).', 'Cave');
}
$monFoyer = foyer_de($moi['id']);
$contacts = cave_contacts($monFoyer);
$vins = []; // mots des vins achetés, pour la recherche
foreach (contact_achats($monFoyer) as $a) {
    $vins[$a['contact_id']][$a['vin_id']] = implode(' ', [$a['domaine'], $a['cuvee'], $a['appellation'], $a['millesime']]);
}
$semblables = contacts_semblables($monFoyer, $contacts);
$donnees = [
    'types'      => MM_TYPES_CONTACT, 'sansType' => MM_CONTACT_SANS_TYPE,
    'contacts'   => array_map(fn($c) => ['id' => $c['id'], 'nom' => $c['nom'], 'type' => $c['type'], 'ville' => $c['ville'], 'nb' => $c['nb'], 'dernier' => $c['dernier'],
        'mots' => implode(' ', [$c['personne'], $c['adresse'], $c['notes'], ...($vins[$c['id']] ?? [])])], $contacts),
    'semblables' => $semblables ? array_column($semblables, 'id') : null,
];

debut_page(['titre' => 'Cave', 'onglet' => 'Contacts de la cave — MiamMiam', 'retour' => './', 'classe' => 'page-cave']);
?>
<main class="page page--recettes">
  <h1 class="visuellement-cache">Contacts de la cave</h1>
  <?php if (isset($_GET['supprime'])): ?><?= encadre('Contact supprimé. Les vins et leurs achats sont gardés.') ?><?php endif; ?>
  <div class="recherche-barre">
    <?= onglets_cave('contacts.php') ?>
    <label class="recherche">
      <img src="assets/icones/couleur/loupe.svg" alt="" width="24" height="24">
      <span class="visuellement-cache">Rechercher un contact</span>
      <input type="search" id="recherche" placeholder="Nom, ville, ou vin acheté" autocomplete="off" enterkeyhint="search">
    </label>
  </div>
  <div class="bulles plan-filtres" id="filtres"></div>

  <div class="contacts__barre"><span class="petit" id="resume" aria-live="polite"></span><button type="button" class="mini" id="nouveau">+ Contact</button></div>
  <div class="contacts" id="liste"></div>
  <div class="vide" id="vide" hidden>
    <img src="assets/icones/couleur/raisin.svg" alt="" width="64" height="64">
    <p class="vide__titre" id="vide-titre"></p>
    <p class="petit" id="vide-texte"></p>
  </div>

  <section class="a-ranger contacts__semblables" id="semblables" hidden>
    <h2>Est-ce le même vendeur ?</h2>
    <p id="semblables-noms"></p>
    <div class="bulles"><button type="button" class="pilule" id="semblables-oui">Les réunir</button><button type="button" class="mini" id="semblables-non">Non, laisser les deux</button></div>
  </section>
</main>
<?= fenetres_contact() ?>

<script id="donnees-contacts" type="application/json"><?= json_encode($donnees, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
<?php fin_page(['js' => ['js/cave-commun.js', 'js/contacts.js']]); ?>

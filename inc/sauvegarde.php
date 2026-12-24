<?php
/*
 * Sauvegarde : un fichier ZIP avec toute la base (miammiam.sql) et les photos.
 *
 * Le ZIP est fabriqué au fil de l'envoi : rien n'est écrit sur le serveur, donc aucune
 * copie de la base ne traîne sur l'hébergement. Son poids est annoncé d'avance :
 * si l'envoi est coupé, le navigateur signale un téléchargement incomplet.
 *
 * Restauration : inc/restauration.php, qui n'accepte que ce format (à changer ensemble).
 */

declare(strict_types=1);

const MM_RAPPEL_SAUVEGARDE = '3 months'; // au-delà, rappel sur l'accueil des administrateurs

/**
 * Tables dont on garde la structure mais pas le contenu : connexions en cours et accès des IA.
 * Une restauration ne doit pas rouvrir l'accès d'un appareil déconnecté depuis.
 */
const MM_TABLES_SANS_CONTENU = ['jetons', 'appareils', 'demandes', 'connexions_claude'];

/** Date de la dernière sauvegarde téléchargée en entier : ['le' => 'AAAA-MM-JJ HH:MM:SS', 'photos' => bool], ou null. */
function derniere_sauvegarde(): ?array
{
    $v = bdd()->query('SELECT valeur FROM ' . table('parametres') . " WHERE cle = 'derniere_sauvegarde'")->fetchColumn();
    return $v === false ? null : json_decode((string) $v, true);
}

function noter_sauvegarde(bool $photos, ?string $le = null): void
{
    bdd()->prepare('REPLACE INTO ' . table('parametres') . " (cle, valeur) VALUES ('derniere_sauvegarde', ?)")
        ->execute([json_encode(['le' => $le ?? maintenant(), 'photos' => $photos])]);
}

/** Vrai s'il n'y a jamais eu de sauvegarde, ou si la dernière date de plus de 3 mois. */
function sauvegarde_a_faire(?array $derniere): bool
{
    return $derniere === null || strtotime($derniere['le']) < strtotime('-' . MM_RAPPEL_SAUVEGARDE);
}

/** Nom de toutes les tables de MiamMiam présentes dans la base. */
function tables_miammiam(): array
{
    return array_values(array_filter(bdd()->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN), fn($t) => str_starts_with($t, table(''))));
}

/** Toute la base en SQL, à importer telle quelle dans phpMyAdmin. */
function sauvegarde_sql(): string
{
    $db = bdd();
    $sansContenu = array_map('table', MM_TABLES_SANS_CONTENU);

    $sql = '-- MiamMiam ' . MM_VERSION . ', sauvegarde du ' . date('d/m/Y à H:i') . "\n"
        . "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS = 0;\nSET SQL_MODE = 'NO_AUTO_VALUE_ON_ZERO';\n";

    // Une seule « photo » de la base, même si quelqu'un enregistre pendant ce temps
    $db->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
    $db->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT');
    foreach (tables_miammiam() as $t) {
        $sql .= "\nDROP TABLE IF EXISTS `$t`;\n" . $db->query("SHOW CREATE TABLE `$t`")->fetch(PDO::FETCH_NUM)[1] . ";\n";
        if (in_array($t, $sansContenu, true)) {
            continue;
        }
        // Par paquets de 100 lignes, pour ne pas dépasser la taille de requête acceptée par MySQL
        foreach (array_chunk($db->query("SELECT * FROM `$t`")->fetchAll(), 100) as $lignes) {
            $valeurs = array_map(fn($l) => '(' . implode(', ', array_map(
                fn($v) => $v === null ? 'NULL' : (is_int($v) ? (string) $v : $db->quote((string) $v)), $l)) . ')', $lignes);
            $sql .= "INSERT INTO `$t` (`" . implode('`, `', array_keys($lignes[0])) . "`) VALUES\n" . implode(",\n", $valeurs) . ";\n";
        }
    }
    $db->exec('COMMIT');
    return $sql . "\nSET FOREIGN_KEY_CHECKS = 1;\n";
}

/** Photos à sauvegarder : nom dans le ZIP => chemin sur le serveur. */
function sauvegarde_photos(): array
{
    $photos = [];
    foreach (glob(__DIR__ . '/../photos/*.webp') ?: [] as $chemin) {
        $photos['photos/' . basename($chemin)] = $chemin;
    }
    return $photos;
}

function sauvegarde_lisez_moi(): string
{
    return "Sauvegarde de MiamMiam, faite le " . date('d/m/Y à H:i') . "\r\n\r\n"
        . "- miammiam.sql : toute la base (recettes, cave, courses, congélateur, garde-manger, planning, membres).\r\n"
        . "- photos/ : les photos des recettes et des vins, si la sauvegarde a été faite avec les photos.\r\n\r\n"
        . "Ce fichier contient les adresses mail des membres : ne le partage pas.\r\n"
        . "Il ne contient pas config.php (mot de passe de la base).\r\n\r\n"
        . "Pour tout remettre en place : dans MiamMiam, Réglages > Sauvegarde > Restaurer.\r\n"
        . "Si le site ne marche plus : partie « Sauvegarde et restauration » du fichier installation.md,\r\n"
        . "https://github.com/cdevalland/MiamMiam/blob/main/installation.md\r\n";
}

/** Envoie la sauvegarde au navigateur, puis note sa date si elle est partie en entier. */
function envoyer_sauvegarde(bool $avecPhotos): never
{
    ini_set('max_execution_time', '0');
    ini_set('zlib.output_compression', '0');

    $textes = ['LISEZ-MOI.txt' => sauvegarde_lisez_moi(), 'miammiam.sql' => sauvegarde_sql()];
    $photos = $avecPhotos ? sauvegarde_photos() : [];

    // Contenus compressés d'avance pour les textes ; les photos WebP le sont déjà.
    $entrees = [];
    foreach ($textes as $nom => $texte) {
        $entrees[$nom] = ['methode' => 8, 'corps' => gzdeflate($texte, 9), 'crc' => crc32($texte), 'taille' => strlen($texte)];
        $entrees[$nom]['poids'] = strlen($entrees[$nom]['corps']);
    }
    foreach ($photos as $nom => $chemin) {
        $poids = filesize($chemin);
        $entrees[$nom] = ['methode' => 0, 'chemin' => $chemin, 'taille' => $poids, 'poids' => $poids];
    }
    // En-têtes du ZIP : 30 octets + nom avant chaque fichier, 46 + nom dans la table finale, 22 à la fin
    $total = 22;
    foreach ($entrees as $nom => $x) {
        $total += 30 + 46 + 2 * strlen($nom) + $x['poids'];
    }
    if (count($entrees) > 65535 || $total > 0xFFFFFFFF) {
        page_erreur('Il y a trop de photos pour un seul fichier (4 Go au plus). Télécharge la base seule, et copie le dossier photos avec FileZilla.');
    }

    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    header('Content-Type: application/zip');
    header('Content-Disposition: attachment; filename="miammiam-' . date('Y-m-d-His') . ($avecPhotos ? '' : '-sans-photos') . '.zip"');
    header('Content-Length: ' . $total);
    header('Cache-Control: no-store');

    $heure = ((int) date('H') << 11) | ((int) date('i') << 5) | intdiv((int) date('s'), 2);
    $jour = (((int) date('Y') - 1980) << 9) | ((int) date('n') << 5) | (int) date('j');
    $table = '';
    $position = 0;
    foreach ($entrees as $nom => $x) {
        $corps = $x['corps'] ?? @file_get_contents($x['chemin']);
        if ($corps === false || strlen($corps) !== $x['poids']) {
            exit; // photo supprimée à l'instant : l'envoi s'arrête, le navigateur signale l'échec
        }
        // version, options (noms en UTF-8), méthode, heure, jour, empreinte, poids, taille, longueur du nom, extra
        $commun = pack('vvvvvVVVvv', 20, 0x0800, $x['methode'], $heure, $jour, $x['crc'] ?? crc32($corps), $x['poids'], $x['taille'], strlen($nom), 0);
        echo "PK\x03\x04", $commun, $nom, $corps;
        flush();
        $table .= "PK\x01\x02" . pack('v', 20) . $commun . pack('vvvVV', 0, 0, 0, 0, $position) . $nom;
        $position += 30 + strlen($nom) + $x['poids'];
    }
    echo $table, "PK\x05\x06", pack('vvvvVVv', 0, 0, count($entrees), count($entrees), strlen($table), $position, 0);
    flush();
    if (!connection_aborted()) {
        noter_sauvegarde($avecPhotos);
    }
    exit;
}

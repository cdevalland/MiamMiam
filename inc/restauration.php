<?php
/*
 * Restauration d'une sauvegarde faite par inc/sauvegarde.php.
 *
 * Le navigateur envoie le ZIP par morceaux (l'hébergement limite le poids d'un envoi),
 * puis la page montre ce qu'il contient. Après l'accord de l'administrateur :
 *  1. les photos absentes du serveur sont remises (aucune photo n'est effacée) ;
 *  2. la base actuelle est copiée dans inc/avant-restauration.sql.gz ;
 *  3. la base est remplacée. Si une requête échoue, la copie est remise aussitôt.
 *
 * Les deux fichiers de travail sont dans inc/, dossier interdit depuis le web.
 */

declare(strict_types=1);

require_once __DIR__ . '/sauvegarde.php';

const MM_ZIP_RECU    = __DIR__ . '/restauration.zip';
const MM_BASE_AVANT  = __DIR__ . '/avant-restauration.sql.gz';

/** Ajoute un morceau du fichier envoyé. $position : nombre d'octets déjà envoyés. */
function restauration_recevoir(string $morceau, int $position): void
{
    clearstatcache();
    if ($position > 0 && (!is_file(MM_ZIP_RECU) || filesize(MM_ZIP_RECU) !== $position)) {
        throw new RuntimeException('L\'envoi a été interrompu. Merci de recommencer.');
    }
    if (file_put_contents(MM_ZIP_RECU, $morceau, $position > 0 ? FILE_APPEND | LOCK_EX : LOCK_EX) !== strlen($morceau)) {
        throw new RuntimeException('Le serveur n\'a plus assez de place pour recevoir ce fichier.');
    }
}

function restauration_oublier(): void
{
    if (is_file(MM_ZIP_RECU)) {
        unlink(MM_ZIP_RECU);
    }
}

function restauration_zip(): ZipArchive
{
    if (!class_exists('ZipArchive')) {
        throw new RuntimeException('Le serveur ne sait pas lire les fichiers ZIP (extension « zip » de PHP).');
    }
    $zip = new ZipArchive();
    if (!is_file(MM_ZIP_RECU) || $zip->open(MM_ZIP_RECU, ZipArchive::RDONLY | ZipArchive::CHECKCONS) !== true) {
        throw new RuntimeException('Ce fichier est abîmé ou incomplet, ou n\'est pas un fichier ZIP.');
    }
    return $zip;
}

/** Le SQL contenu dans le ZIP (son empreinte est vérifiée à la lecture). */
function restauration_sql(ZipArchive $zip): string
{
    $sql = $zip->getFromName('miammiam.sql');
    if ($sql === false || $sql === '') {
        throw new RuntimeException('Ce fichier n\'est pas une sauvegarde de MiamMiam.');
    }
    return $sql;
}

/**
 * Découpe et contrôle une sauvegarde : elle doit être entière, et ne contenir que ce que
 * sauvegarde_sql() écrit, sur les tables de MiamMiam.
 * Renvoie ['requetes', 'le', 'version', 'lignes' => [table sans préfixe => nombre]].
 */
function sauvegarde_analyser(string $sql): array
{
    $refus = new RuntimeException('Ce fichier n\'est pas une sauvegarde de MiamMiam, ou il a été modifié.');
    $p = preg_quote(table(''), '/');
    if (!preg_match('/^-- MiamMiam \S+, sauvegarde du (\d\d\/\d\d\/\d{4} à \d\d:\d\d)\n/', $sql, $m)) {
        throw $refus;
    }
    $le = $m[1];
    // quote() écrit les retours à la ligne « \n » : un vrai « ; » de fin de ligne termine donc toujours une requête
    $requetes = array_values(array_filter(array_map('trim', explode(";\n", substr($sql, strlen($m[0]))))));
    if (end($requetes) !== 'SET FOREIGN_KEY_CHECKS = 1') {
        throw $refus;
    }
    $lignes = [];
    $version = 0;
    foreach ($requetes as $r) {
        if (preg_match("/^(?:DROP TABLE IF EXISTS `{$p}\w+`$|CREATE TABLE `{$p}\w+` \(\n|SET (?:NAMES utf8mb4|FOREIGN_KEY_CHECKS = [01]|SQL_MODE = 'NO_AUTO_VALUE_ON_ZERO')$)/D", $r)) {
            continue;
        }
        if (!preg_match("/^INSERT INTO `{$p}(\w+)` \([`\w, ]+\) VALUES\n\(/", $r, $m)) {
            throw $refus;
        }
        $lignes[$m[1]] = ($lignes[$m[1]] ?? 0) + substr_count($r, "\n(");
        if ($m[1] === 'parametres' && preg_match("/\n\('version_base', '(\d+)'\)/", $r, $v)) {
            $version = (int) $v[1];
        }
    }
    if ($version === 0 || empty($lignes['utilisateurs'])) {
        throw $refus;
    }
    if ($version > version_schema_code()) {
        throw new RuntimeException('Cette sauvegarde vient d\'une version plus récente de MiamMiam. Mets d\'abord le site à jour.');
    }
    return ['requetes' => $requetes, 'le' => $le, 'version' => $version, 'lignes' => $lignes];
}

/** Nom des photos du ZIP. */
function restauration_photos(ZipArchive $zip): array
{
    $noms = [];
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $nom = (string) $zip->getNameIndex($i);
        if (preg_match('/^photos\/[a-f0-9]{24}(-v)?\.webp$/D', $nom)) {
            $noms[] = $nom;
        }
    }
    return $noms;
}

/** Ce que contient le fichier reçu, et la base actuelle, pour les comparer avant de confirmer. */
function restauration_resume(): array
{
    $zip = restauration_zip();
    $a = sauvegarde_analyser(restauration_sql($zip));
    $nb = fn(string $t) => (int) bdd()->query('SELECT COUNT(*) FROM ' . table($t))->fetchColumn();
    $contenu = [];
    foreach (['recettes' => 'Recettes', 'vins' => 'Vins', 'reserves_produits' => 'Produits au congélateur', 'garde_manger' => 'Produits du garde-manger', 'utilisateurs' => 'Membres'] as $t => $nom) {
        $contenu[] = ['nom' => $nom, 'sauvegarde' => $a['lignes'][$t] ?? 0, 'actuel' => $nb($t)];
    }
    $photos = count(array_filter(restauration_photos($zip), fn($n) => !str_ends_with($n, '-v.webp')));
    return ['le' => $a['le'], 'contenu' => $contenu, 'photos' => $photos];
}

/**
 * Remet les photos absentes du serveur, à partir de la n° $depuis, pendant 15 secondes au plus.
 * Renvoie le numéro de la prochaine photo à traiter et leur nombre.
 */
function restauration_remettre_photos(int $depuis): array
{
    $zip = restauration_zip();
    $noms = restauration_photos($zip);
    $dossier = dossier_photos();
    $fin = microtime(true) + 15;
    for ($i = max(0, $depuis); $i < count($noms) && microtime(true) < $fin; $i++) {
        $chemin = $dossier . '/' . basename($noms[$i]);
        if (is_file($chemin) && filesize($chemin) === $zip->statName($noms[$i])['size']) {
            continue;
        }
        $image = $zip->getFromName($noms[$i]);
        if ($image === false) {
            throw new RuntimeException('Une photo de ce fichier est abîmée. La base n\'a pas été modifiée.');
        }
        if (file_put_contents($chemin, $image) !== strlen($image)) {
            throw new RuntimeException('Le serveur n\'a plus assez de place pour les photos. La base n\'a pas été modifiée.');
        }
    }
    return ['suivante' => $i, 'total' => count($noms)];
}

/** Efface les tables de MiamMiam, puis rejoue les requêtes d'une sauvegarde. */
function sauvegarde_rejouer(array $requetes): void
{
    $db = bdd();
    $mode = $db->query('SELECT @@SESSION.sql_mode')->fetchColumn();
    try {
        $db->exec('SET FOREIGN_KEY_CHECKS = 0');
        foreach (tables_miammiam() as $t) {
            $db->exec("DROP TABLE `$t`");
        }
        foreach ($requetes as $r) {
            $db->exec($r);
        }
    } finally {
        $db->exec('SET FOREIGN_KEY_CHECKS = 1');
        $db->exec('SET SQL_MODE = ' . $db->quote((string) $mode));
    }
}

/**
 * Remplace toute la base par une sauvegarde, puis reconnecte l'administrateur sur cet appareil.
 * Tous les autres appareils sont déconnectés. En cas d'échec, la base d'avant est remise.
 * Renvoie faux si l'administrateur n'existe pas (ou n'est plus actif) dans la sauvegarde.
 */
function sauvegarde_restaurer(string $sql, array $moi): bool
{
    $nouvelle = sauvegarde_analyser($sql);
    ignore_user_abort(true); // une fois commencé, on va au bout même si la page est fermée
    ini_set('max_execution_time', '0');

    $avant = sauvegarde_sql();
    $retour = sauvegarde_analyser($avant);
    $rappel = derniere_sauvegarde();
    $gz = gzencode($avant, 9);
    if (file_put_contents(MM_BASE_AVANT . '.tmp', $gz) !== strlen($gz) || !rename(MM_BASE_AVANT . '.tmp', MM_BASE_AVANT)) {
        throw new RuntimeException('Le serveur n\'a pas pu mettre la base actuelle de côté. Rien n\'a été modifié.');
    }
    try {
        sauvegarde_rejouer($nouvelle['requetes']);
        appliquer_schema(); // sauvegarde plus ancienne que le site
    } catch (Throwable $ex) {
        error_log('MiamMiam, restauration : ' . $ex->getMessage());
        try {
            sauvegarde_rejouer($retour['requetes']);
            ouvrir_appareil($moi['id']);
        } catch (Throwable $ex2) {
            error_log('MiamMiam, retour en arrière : ' . $ex2->getMessage());
            throw new RuntimeException('La restauration a échoué, et la base d\'avant n\'a pas pu être remise. Elle est gardée sur le serveur dans inc/avant-restauration.sql.gz : voir installation.md, « Sauvegarde et restauration ».');
        }
        throw new RuntimeException('La restauration a échoué. La base d\'avant a été remise : rien n\'est perdu.');
    }
    // La date de la dernière sauvegarde téléchargée reste celle d'aujourd'hui, pas celle d'alors
    if ($rappel) {
        noter_sauvegarde($rappel['photos'], $rappel['le']);
    }
    $st = bdd()->prepare('SELECT id FROM ' . table('utilisateurs') . ' WHERE email = ? AND actif = 1');
    $st->execute([$moi['email']]);
    $id = $st->fetchColumn();
    if ($id === false) {
        return false;
    }
    ouvrir_appareil((int) $id);
    return true;
}

/** Date de la base mise de côté avant la dernière restauration, ou null. */
function base_avant_le(): ?string
{
    return is_file(MM_BASE_AVANT) ? date('d/m/Y à H:i', filemtime(MM_BASE_AVANT)) : null;
}

/** Traite une action de assets/js/restauration.js et répond en JSON. */
function restauration_action(string $action, array $moi): never
{
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    try {
        $rep = [];
        if ($action === 'envoyer') {
            $f = $_FILES['morceau'] ?? null;
            if (!$f || $f['error'] !== UPLOAD_ERR_OK) {
                throw new RuntimeException('L\'envoi a été interrompu. Merci de recommencer.');
            }
            restauration_recevoir((string) file_get_contents($f['tmp_name']), (int) ($_POST['position'] ?? 0));
        } elseif ($action === 'resume') {
            $rep = restauration_resume();
        } elseif ($action === 'photos') {
            $rep = restauration_remettre_photos((int) ($_POST['depuis'] ?? 0));
        } elseif ($action === 'base') {
            $rep = ['connecte' => sauvegarde_restaurer(restauration_sql(restauration_zip()), $moi)];
            restauration_oublier();
        } elseif ($action === 'annuler') {
            $sql = is_file(MM_BASE_AVANT) ? gzdecode((string) file_get_contents(MM_BASE_AVANT)) : false;
            if ($sql === false) {
                throw new RuntimeException('La base d\'avant n\'est plus sur le serveur.');
            }
            $rep = ['connecte' => sauvegarde_restaurer($sql, $moi)];
        } else {
            throw new RuntimeException('Action inconnue.');
        }
    } catch (Throwable $ex) {
        if ($action === 'resume') {
            restauration_oublier(); // fichier refusé : ne pas le garder
        }
        if (!$ex instanceof RuntimeException || $ex instanceof PDOException) {
            error_log('MiamMiam, restauration : ' . $ex->getMessage());
        }
        http_response_code(400);
        $rep = ['erreur' => $ex instanceof RuntimeException && !$ex instanceof PDOException ? $ex->getMessage() : 'Le serveur a rencontré un problème. Merci de recommencer.'];
    }
    exit(json_encode($rep, JSON_UNESCAPED_UNICODE));
}

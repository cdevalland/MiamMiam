<?php
/*
 * Connexion par lien magique, sans mot de passe.
 *
 * 1. La personne tape son adresse. Le site répond toujours la même chose.
 * 2. Si l'adresse est celle d'un membre actif, un mail part avec :
 *    - un lien valable 15 minutes, utilisable une seule fois ;
 *    - un code à 6 chiffres (pour l'icône installée sur iPhone, qui a ses propres cookies).
 * 3. Le lien ou le code ouvre une connexion « appareil » d'environ 1 an
 *    (cookie miammiam_appareil, dont seule l'empreinte est gardée en base).
 *
 * Limites : 3 demandes par adresse par quart d'heure, 10 par adresse IP par heure,
 * 5 essais de code par mail envoyé.
 */

declare(strict_types=1);

const MM_DUREE_LIEN      = 15 * 60;        // 15 minutes
const MM_DUREE_APPAREIL  = 365 * 86400;    // environ 1 an
const MM_MAX_PAR_MAIL    = 3;              // par quart d'heure
const MM_MAX_PAR_IP      = 10;             // par heure
const MM_MAX_ESSAIS_CODE = 5;

function maintenant(int $decalage = 0): string
{
    return date('Y-m-d H:i:s', time() + $decalage);
}

function empreinte(string $s): string
{
    return hash('sha256', $s);
}

/**
 * Personne connectée sur cet appareil, ou null.
 * Tableau : id, email, prenom, role, partage, reglages (tableau).
 */
function utilisateur_connecte(): ?array
{
    static $deja = false, $u = null;
    if ($deja) {
        return $u;
    }
    $deja = true;

    $jeton = (string) ($_COOKIE['miammiam_appareil'] ?? '');
    if (!preg_match('/^[a-f0-9]{64}$/', $jeton)) {
        return null;
    }
    try {
        $st = bdd()->prepare(
            'SELECT u.id, u.email, u.prenom, u.role, u.partage, u.reglages, a.id AS appareil_id, a.vu_le
               FROM ' . table('appareils') . ' a JOIN ' . table('utilisateurs') . ' u ON u.id = a.utilisateur_id
              WHERE a.jeton_hash = ? AND a.expire_le > NOW() AND u.actif = 1'
        );
        $st->execute([empreinte($jeton)]);
        $ligne = $st->fetch();
    } catch (Throwable $ex) {
        return null; // base pas encore installée
    }
    if (!$ligne) {
        poser_cookie('miammiam_appareil', '', -1);
        return null;
    }

    // Connexion « glissante » : chaque jour d'utilisation repousse l'échéance d'un an.
    if (strtotime((string) $ligne['vu_le']) < time() - 86400) {
        bdd()->prepare('UPDATE ' . table('appareils') . ' SET vu_le = ?, expire_le = ? WHERE id = ?')
            ->execute([maintenant(), maintenant(MM_DUREE_APPAREIL), $ligne['appareil_id']]);
        poser_cookie('miammiam_appareil', $jeton, MM_DUREE_APPAREIL);
    }

    $ligne['id'] = (int) $ligne['id'];
    $ligne['partage'] = (bool) $ligne['partage'];
    $ligne['reglages'] = json_decode((string) $ligne['reglages'], true) ?: [];
    $ligne['nom'] = $ligne['prenom']; // utilisé par l'en-tête
    unset($ligne['vu_le']);
    $u = $ligne;
    return $u;
}

function adresse_ip(): string
{
    return substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
}

/**
 * Traite une demande de lien. Ne dit jamais à l'appelant si l'adresse est connue.
 * Renvoie le mail préparé en mode test (config « mail_test »), sinon null.
 */
function demander_connexion(string $mail): ?array
{
    $mail = mail_propre($mail);
    if ($mail === '') {
        return null;
    }
    $ip = adresse_ip();
    $tD = table('demandes');

    // Ménage : on ne garde pas les demandes et les jetons de plus d'un jour.
    bdd()->exec("DELETE FROM $tD WHERE cree_le < NOW() - INTERVAL 1 DAY");
    bdd()->exec('DELETE FROM ' . table('jetons') . ' WHERE expire_le < NOW() - INTERVAL 1 DAY');

    $parMail = bdd()->prepare("SELECT COUNT(*) FROM $tD WHERE email = ? AND cree_le > NOW() - INTERVAL 15 MINUTE");
    $parMail->execute([$mail]);
    $parIp = bdd()->prepare("SELECT COUNT(*) FROM $tD WHERE ip = ? AND cree_le > NOW() - INTERVAL 1 HOUR");
    $parIp->execute([$ip]);
    $trop = (int) $parMail->fetchColumn() >= MM_MAX_PAR_MAIL || (int) $parIp->fetchColumn() >= MM_MAX_PAR_IP;

    bdd()->prepare("INSERT INTO $tD (ip, email, cree_le) VALUES (?, ?, ?)")->execute([$ip, $mail, maintenant()]);
    if ($trop) {
        return null;
    }

    $st = bdd()->prepare('SELECT id, prenom FROM ' . table('utilisateurs') . ' WHERE email = ? AND actif = 1');
    $st->execute([$mail]);
    $u = $st->fetch();
    if (!$u) {
        return null;
    }

    $lien = bin2hex(random_bytes(32));
    $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    bdd()->prepare('INSERT INTO ' . table('jetons') . ' (utilisateur_id, lien_hash, code_hash, expire_le, cree_le) VALUES (?, ?, ?, ?, ?)')
        ->execute([$u['id'], empreinte($lien), empreinte($u['id'] . ':' . $code), maintenant(MM_DUREE_LIEN), maintenant()]);

    $adresse = url_site() . 'connexion.php?jeton=' . $lien;
    $sujet = 'Ta connexion à MiamMiam : code ' . $code;
    $texte = "Bonjour {$u['prenom']},\n\n"
        . "Pour te connecter à MiamMiam, ouvre ce lien :\n$adresse\n\n"
        . "Ou tape ce code dans MiamMiam : $code\n"
        . "(pratique sur iPhone, si MiamMiam est installé sur l'écran d'accueil).\n\n"
        . "Le lien et le code marchent pendant 15 minutes, une seule fois.\n"
        . "Si tu n'as rien demandé, ignore simplement ce mail.\n\n"
        . "À bientôt dans la cuisine !\nMiamMiam";

    return envoyer_mail($mail, $sujet, $texte);
}

/** Adresse d'où partent les mails : celle de config.php, sinon miammiam@ le domaine du site (sans www). */
function mail_expediteur(): string
{
    global $mm_config;
    return (string) ($mm_config['mail_expediteur']
        ?? 'miammiam@' . preg_replace('/^www\./i', '', (string) parse_url(url_site(), PHP_URL_HOST)));
}

/**
 * Envoie un mail texte depuis l'adresse de mail_expediteur().
 * En mode test (config « mail_test » => true, jamais sur le serveur), le mail n'est pas
 * envoyé mais renvoyé pour être affiché à l'écran.
 */
function envoyer_mail(string $a, string $sujet, string $texte): ?array
{
    global $mm_config;
    if (!empty($mm_config['mail_test'])) {
        return ['a' => $a, 'sujet' => $sujet, 'texte' => $texte];
    }
    $exp = mail_expediteur();
    $entetes = [
        'From'                      => 'MiamMiam <' . $exp . '>',
        'Reply-To'                  => $exp,
        'MIME-Version'              => '1.0',
        'Content-Type'              => 'text/plain; charset=UTF-8',
        'Content-Transfer-Encoding' => '8bit',
        'X-Mailer'                  => 'MiamMiam',
    ];
    $sujet = mb_encode_mimeheader($sujet, 'UTF-8', 'B');
    if (!@mail($a, $sujet, $texte, $entetes, '-f' . $exp)) {
        @mail($a, $sujet, $texte, $entetes);
    }
    return null;
}

/** Ouvre la connexion de cet appareil pour un membre. */
function ouvrir_appareil(int $utilisateurId): void
{
    $jeton = bin2hex(random_bytes(32));
    $desc = substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 190);
    bdd()->prepare('INSERT INTO ' . table('appareils') . ' (utilisateur_id, jeton_hash, description, cree_le, vu_le, expire_le) VALUES (?, ?, ?, ?, ?, ?)')
        ->execute([$utilisateurId, empreinte($jeton), $desc, maintenant(), maintenant(), maintenant(MM_DUREE_APPAREIL)]);
    bdd()->prepare('UPDATE ' . table('utilisateurs') . ' SET derniere_connexion = ? WHERE id = ?')
        ->execute([maintenant(), $utilisateurId]);
    // Ménage des connexions expirées
    bdd()->exec('DELETE FROM ' . table('appareils') . ' WHERE expire_le < NOW()');
    poser_cookie('miammiam_appareil', $jeton, MM_DUREE_APPAREIL);
}

/**
 * Retient la page demandée (ouverte depuis Claude), pour y revenir après la connexion.
 * Seules les pages listées dans apres_connexion sont acceptées.
 */
function retenir_retour(string $page): void
{
    poser_cookie('miammiam_retour', $page, 20 * 60);
}

/** Vrai si la personne se connecte pour revenir ensuite à une page précise. */
function retour_attendu(): bool
{
    return (string) ($_COOKIE['miammiam_retour'] ?? '') !== '';
}

/** Après la connexion : retour à la page demandée, sinon à l'accueil. */
function apres_connexion(): never
{
    $retour = (string) ($_COOKIE['miammiam_retour'] ?? '');
    if ($retour !== '') {
        poser_cookie('miammiam_retour', '', -1);
        if (preg_match('/^(?:autoriser\.php\?[A-Za-z0-9%&=._~+:\/-]{1,3000}|photo-(?:page|vin)\.php\?id=\d{1,10})$/D', $retour)) {
            aller($retour);
        }
    }
    aller('./');
}

/** Marque un jeton comme utilisé, ainsi que les autres jetons en attente du même membre. */
function consommer_jetons(int $utilisateurId): void
{
    bdd()->prepare('UPDATE ' . table('jetons') . ' SET utilise_le = ? WHERE utilisateur_id = ? AND utilise_le IS NULL')
        ->execute([maintenant(), $utilisateurId]);
}

/** Vérifie un lien magique. Renvoie l'id du membre, ou null. */
function verifier_lien(string $lien): ?int
{
    if (!preg_match('/^[a-f0-9]{64}$/', $lien)) {
        return null;
    }
    $st = bdd()->prepare(
        'SELECT j.utilisateur_id FROM ' . table('jetons') . ' j JOIN ' . table('utilisateurs') . ' u ON u.id = j.utilisateur_id
          WHERE j.lien_hash = ? AND j.utilise_le IS NULL AND j.expire_le > NOW() AND u.actif = 1'
    );
    $st->execute([empreinte($lien)]);
    $id = $st->fetchColumn();
    if ($id === false) {
        return null;
    }
    consommer_jetons((int) $id);
    return (int) $id;
}

/** Vérifie un code à 6 chiffres pour une adresse. Renvoie l'id du membre, ou null. */
function verifier_code(string $mail, string $code): ?int
{
    $mail = mail_propre($mail);
    $code = preg_replace('/\D/', '', $code);
    if ($mail === '' || strlen($code) !== 6) {
        return null;
    }
    $st = bdd()->prepare(
        'SELECT j.id, j.utilisateur_id, j.code_hash FROM ' . table('jetons') . ' j JOIN ' . table('utilisateurs') . ' u ON u.id = j.utilisateur_id
          WHERE u.email = ? AND u.actif = 1 AND j.utilise_le IS NULL AND j.expire_le > NOW() AND j.essais < ?
          ORDER BY j.id DESC'
    );
    $st->execute([$mail, MM_MAX_ESSAIS_CODE]);
    $jetons = $st->fetchAll();
    if (!$jetons) {
        return null;
    }
    foreach ($jetons as $j) {
        if (hash_equals($j['code_hash'], empreinte($j['utilisateur_id'] . ':' . $code))) {
            consommer_jetons((int) $j['utilisateur_id']);
            return (int) $j['utilisateur_id'];
        }
    }
    // Mauvais code : un essai de moins sur chaque mail en attente
    bdd()->prepare('UPDATE ' . table('jetons') . ' SET essais = essais + 1 WHERE utilisateur_id = ? AND utilise_le IS NULL')
        ->execute([$jetons[0]['utilisateur_id']]);
    return null;
}

/** Ferme la connexion de cet appareil. */
function fermer_appareil(): void
{
    $jeton = (string) ($_COOKIE['miammiam_appareil'] ?? '');
    if (preg_match('/^[a-f0-9]{64}$/', $jeton)) {
        try {
            bdd()->prepare('DELETE FROM ' . table('appareils') . ' WHERE jeton_hash = ?')->execute([empreinte($jeton)]);
        } catch (Throwable $ex) {
        }
    }
    poser_cookie('miammiam_appareil', '', -1);
}

/** Déconnecte un membre de tous ses appareils. */
function fermer_tous_appareils(int $utilisateurId): void
{
    bdd()->prepare('DELETE FROM ' . table('appareils') . ' WHERE utilisateur_id = ?')->execute([$utilisateurId]);
}

/** Enregistre une partie des réglages personnels (filtre par défaut, affichage…). */
function enregistrer_reglages(int $utilisateurId, array $changements): void
{
    $st = bdd()->prepare('SELECT reglages FROM ' . table('utilisateurs') . ' WHERE id = ?');
    $st->execute([$utilisateurId]);
    $r = json_decode((string) $st->fetchColumn(), true) ?: [];
    $r = array_merge($r, $changements);
    bdd()->prepare('UPDATE ' . table('utilisateurs') . ' SET reglages = ? WHERE id = ?')
        ->execute([json_encode($r, JSON_UNESCAPED_UNICODE), $utilisateurId]);
}

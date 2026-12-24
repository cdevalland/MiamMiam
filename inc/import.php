<?php
/*
 * Import d'une recette depuis un lien.
 *
 * Beaucoup de sites cachent dans leurs pages une fiche au format schema.org/Recipe,
 * pour les moteurs de recherche : on la lit pour pré-remplir le formulaire. Elle est
 * écrite en JSON-LD (le plus courant) ou en microdonnées (attributs itemprop).
 *
 * L'adresse est tapée par un membre, et c'est le serveur qui va la chercher :
 * telecharger() refuse donc les adresses internes, à chaque redirection aussi.
 */

declare(strict_types=1);

const MM_IMPORT_MAX_PAGE  = 5 * 1024 * 1024;
const MM_IMPORT_MAX_PHOTO = 12 * 1024 * 1024;
const MM_IMPORT_DELAI     = 20; // secondes, redirections comprises
const MM_IMPORT_REFUS     = 403; // code de l'erreur quand le site ne veut pas être lu

/* ------------------------------------------------------------------ */
/* Téléchargement                                                      */
/* ------------------------------------------------------------------ */

/**
 * Télécharge une page ou une image publique.
 * Renvoie ['corps' => string, 'type' => string, 'url' => adresse finale,
 * 'temps' => secondes par phase (nom, connexion, attente, reception)] ou lève une RuntimeException lisible.
 */
function telecharger(string $url, int $max, string $accepte = 'text/html,application/xhtml+xml'): array
{
    if (!function_exists('curl_init')) {
        throw new RuntimeException('Le serveur ne sait pas lire d\'autres sites (extension curl).');
    }
    $fin = microtime(true) + MM_IMPORT_DELAI;
    $temps = ['nom' => 0.0, 'connexion' => 0.0, 'attente' => 0.0, 'reception' => 0.0];
    for ($saut = 0; $saut <= 5; $saut++) {
        $debut = microtime(true);
        [$hote, $port, $ip] = adresse_publique($url);
        $temps['nom'] += microtime(true) - $debut;
        $corps = '';
        $tropGros = false;
        $c = curl_init($url);
        curl_setopt_array($c, [
            CURLOPT_PROTOCOLS      => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_RESOLVE        => ["$hote:$port:$ip"], // l'adresse vérifiée, et pas une autre
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_TIMEOUT_MS     => max(1000, (int) (($fin - microtime(true)) * 1000)),
            CURLOPT_ENCODING       => '',
            CURLOPT_USERAGENT      => 'Mozilla/5.0 (compatible; ImportRecette/1.0)',
            CURLOPT_HTTPHEADER     => ["Accept: $accepte,*/*;q=0.5", 'Accept-Language: fr,en;q=0.5'],
            CURLOPT_WRITEFUNCTION  => function ($c, string $bout) use (&$corps, &$tropGros, $max): int {
                if (strlen($corps) + strlen($bout) > $max) {
                    $tropGros = true;
                    return 0;
                }
                $corps .= $bout;
                return strlen($bout);
            },
        ]);
        $ok = curl_exec($c);
        $code = (int) curl_getinfo($c, CURLINFO_RESPONSE_CODE);
        $suite = (string) curl_getinfo($c, CURLINFO_REDIRECT_URL);
        $type = (string) curl_getinfo($c, CURLINFO_CONTENT_TYPE);
        $err = curl_errno($c);
        $connecte = max((float) curl_getinfo($c, CURLINFO_CONNECT_TIME), (float) curl_getinfo($c, CURLINFO_APPCONNECT_TIME));
        $premier = max($connecte, (float) curl_getinfo($c, CURLINFO_STARTTRANSFER_TIME));
        $temps['connexion'] += $connecte;
        $temps['attente'] += $premier - $connecte;
        $temps['reception'] += (float) curl_getinfo($c, CURLINFO_TOTAL_TIME) - $premier;

        if ($tropGros) {
            throw new RuntimeException('Cette page est trop lourde.');
        }
        if (!$ok) {
            throw new RuntimeException($err === CURLE_OPERATION_TIMEDOUT
                ? 'Le site met trop de temps à répondre.' : "Impossible de joindre ce site (erreur $err).");
        }
        if ($code >= 300 && $code < 400 && $suite !== '') {
            $url = $suite;
            continue;
        }
        if (in_array($code, [401, 403, 429, 503], true)) {
            throw new RuntimeException("Ce site refuse la lecture automatique (réponse $code).", MM_IMPORT_REFUS);
        }
        if ($code === 404 || $code === 410) {
            throw new RuntimeException('Cette page n\'existe pas (ou plus).');
        }
        if ($code < 200 || $code >= 300) {
            throw new RuntimeException("Le site a répondu par une erreur ($code).");
        }
        return ['corps' => $corps, 'type' => $type, 'url' => $url, 'temps' => $temps];
    }
    throw new RuntimeException('Ce lien redirige trop de fois.');
}

/** Vérifie qu'une adresse web mène bien à un site public. Renvoie [hôte, port, ip]. */
function adresse_publique(string $url): array
{
    $p = parse_url($url);
    $schema = strtolower((string) ($p['scheme'] ?? ''));
    $hote = strtolower((string) ($p['host'] ?? ''));
    $port = (int) ($p['port'] ?? ($schema === 'https' ? 443 : 80));
    if (!in_array($schema, ['http', 'https'], true) || $hote === '' || isset($p['user']) || !in_array($port, [80, 443], true)) {
        throw new RuntimeException('Ce lien n\'a pas l\'air valable.');
    }
    $ips = filter_var($hote, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) ? [$hote] : (gethostbynamel($hote) ?: []);
    if (!$ips) {
        throw new RuntimeException('Ce site est introuvable. Vérifie le lien.');
    }
    foreach ($ips as $ip) {
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)
            || preg_match('/^100\.(6[4-9]|[7-9]\d|1[01]\d|12[0-7])\./', $ip)) {
            throw new RuntimeException('Ce lien ne mène pas à un site public.');
        }
    }
    return [$hote, $port, $ips[0]];
}

/* ------------------------------------------------------------------ */
/* Lecture de la fiche                                                 */
/* ------------------------------------------------------------------ */

/**
 * Va lire un lien. Renvoie les champs du formulaire :
 * titre, description, source_url, portions, portions_unite, prep_min, cuisson_min, ingredients,
 * etapes, notes, photo (adresse ou ''), site (nom du site), genres (catégories du site).
 */
function recette_importer(string $url): array
{
    $page = telecharger($url, MM_IMPORT_MAX_PAGE);
    $r = recette_depuis_html($page['corps'], $page['url'], $page['type']);
    if (!$r) {
        throw new RuntimeException('Cette page ne contient pas de fiche recette lisible.');
    }
    return $r;
}

/** Même chose à partir du code HTML déjà téléchargé ; null si aucune fiche n'est trouvée. */
function recette_depuis_html(string $html, string $url, string $type = ''): ?array
{
    $x = new DOMXPath(html_charger($html, $type));
    $fiches = [];
    foreach ($x->query('//script[contains(translate(@type, "LDJSON", "ldjson"), "ld+json")]') as $s) {
        $fiches = array_merge($fiches, fiches_chercher(json_souple($s->textContent)));
    }
    if (!$fiches) {
        foreach ($x->query('//*[@itemscope and contains(@itemtype, "schema.org/Recipe")]') as $n) {
            $fiches[] = microdonnees_lire($n, $x);
        }
    }
    // Une page peut en contenir plusieurs (recettes voisines) : on garde la plus fournie.
    $meilleure = null;
    $score = 0;
    foreach ($fiches as $f) {
        $n = count(lignes_ingredients($f)) + count(lignes_etapes($f['recipeInstructions'] ?? null));
        if ($n > $score) {
            [$meilleure, $score] = [$f, $n];
        }
    }
    if (!$meilleure) {
        return null;
    }
    $meta = function (string $nom) use ($x): string {
        $n = $x->query('//meta[@property="' . $nom . '" or @name="' . $nom . '"]/@content')->item(0);
        return $n ? texte_net($n->nodeValue) : '';
    };
    return fiche_convertir($meilleure, $url, $meta);
}

function html_charger(string $html, string $type): DOMDocument
{
    $jeu = preg_match('/charset=["\']?([\w-]+)/i', $type, $m) || preg_match('/<meta[^>]+charset=["\']?([\w-]+)/i', substr($html, 0, 4096), $m)
        ? strtoupper($m[1]) : 'UTF-8';
    if ($jeu !== 'UTF-8') {
        try {
            $html = mb_convert_encoding($html, 'UTF-8', $jeu);
        } catch (ValueError) {
            // Jeu de caractères inconnu : on garde le texte tel quel
        }
    }
    $doc = new DOMDocument();
    $avant = libxml_use_internal_errors(true);
    $doc->loadHTML('<?xml encoding="UTF-8">' . mb_scrub($html, 'UTF-8'), LIBXML_NONET);
    libxml_clear_errors();
    libxml_use_internal_errors($avant);
    return $doc;
}

/** JSON-LD, même un peu abîmé (retours à la ligne dans les textes, commentaires autour). */
function json_souple(string $s): mixed
{
    $s = trim(preg_replace('#^\s*(?:<!--|/\*.*?\*/|//<!\[CDATA\[)|(?:-->|//\]\]>)\s*$#s', '', $s) ?? $s);
    return json_decode($s, true) ?? json_decode((string) preg_replace('/[\x00-\x1f]+/', ' ', $s), true);
}

/** Toutes les fiches de type Recipe, où qu'elles soient dans le JSON-LD. */
function fiches_chercher(mixed $n): array
{
    if (!is_array($n)) {
        return [];
    }
    $r = [];
    foreach ((array) ($n['@type'] ?? []) as $t) {
        if (is_string($t) && preg_match('#(?:^|[/:])Recipe$#', $t)) {
            $r[] = $n;
            break;
        }
    }
    foreach ($n as $v) {
        $r = array_merge($r, fiches_chercher($v));
    }
    return $r;
}

/** Microdonnées (itemprop) rangées comme du JSON-LD. */
function microdonnees_lire(DOMElement $racine, DOMXPath $x): array
{
    $f = [];
    foreach ($x->query('.//*[@itemprop]', $racine) as $n) {
        // Les propriétés d'un autre objet (auteur, avis…) ne sont pas celles de la recette
        $objet = $x->query('ancestor::*[@itemscope][1]', $n)->item(0);
        $etape = $objet && preg_match('#/HowTo(Step|Section)$#', $objet->getAttribute('itemtype'));
        if (!$objet || (!$objet->isSameNode($racine) && !$etape)) {
            continue;
        }
        if ($etape) {
            continue; // le texte de l'étape est lu avec recipeInstructions
        }
        $v = '';
        foreach (['content', 'datetime', 'src', 'href'] as $a) {
            if ($v === '' && $n->hasAttribute($a)) {
                $v = $n->getAttribute($a);
            }
        }
        if ($v === '' && $n->getAttribute('itemprop') === 'image') {
            $v = (string) $x->query('.//img/@src', $n)->item(0)?->nodeValue ?: '-.svg'; // jamais son texte
        }
        foreach (preg_split('/\s+/', trim($n->getAttribute('itemprop'))) as $nom) {
            $nom = $nom === 'ingredients' ? 'recipeIngredient' : $nom;
            if ($nom === 'recipeInstructions') {
                $f[$nom][] = $v !== '' ? $v : $n->ownerDocument->saveHTML($n);
            } else {
                $f[$nom][] = $v !== '' ? $v : $n->textContent;
            }
        }
    }
    foreach ($f as $nom => $vals) {
        if (count($vals) === 1 && !in_array($nom, ['recipeIngredient', 'recipeInstructions'], true)) {
            $f[$nom] = $vals[0];
        }
    }
    return $f;
}

/* ------------------------------------------------------------------ */
/* Conversion vers nos champs                                          */
/* ------------------------------------------------------------------ */

function fiche_convertir(array $f, string $url, callable $meta): array
{
    [$portions, $unite] = portions_lire($f['recipeYield'] ?? $f['yield'] ?? null);
    $prep = duree_iso($f['prepTime'] ?? null);
    $cuisson = duree_iso($f['cookTime'] ?? null);
    $total = duree_iso($f['totalTime'] ?? null);

    $description = texte_net(premier_texte($f['description'] ?? ''));
    $motsCles = texte_net(implode(', ', array_filter((array) ($f['keywords'] ?? []), 'is_string')));
    if ($description !== '' && str_contains($motsCles, $description)) {
        $description = ''; // chez Marmiton, par exemple, ce n'est que la liste des ingrédients
    }
    if (mb_strlen($description) > 300) {
        $description = preg_replace('/\s+\S*$/u', '', mb_substr($description, 0, 299)) . '…';
    }

    $photo = adresse_absolue(premiere_image($f['image'] ?? null) ?: $meta('og:image'), $url);
    $site = $meta('og:site_name');
    $hote = preg_replace('/^www\./', '', strtolower((string) parse_url($url, PHP_URL_HOST)));
    if ($site === '' || str_contains($site, '://') || mb_strlen($site) > 40) {
        $site = ucfirst(explode('.', $hote)[0]);
    }

    return [
        'titre'          => mb_substr(texte_net(premier_texte($f['name'] ?? '')) ?: $meta('og:title'), 0, 190),
        'description'    => $description,
        'source_url'     => mb_strlen($url) <= 500 ? $url : '',
        'portions'       => $portions,
        'portions_unite' => $unite,
        'prep_min'       => $prep,
        'cuisson_min'    => $cuisson,
        'ingredients'    => implode("\n", lignes_ingredients($f)),
        'etapes'         => implode("\n", lignes_etapes($f['recipeInstructions'] ?? null)),
        'notes'          => $total && !$prep && !$cuisson ? 'Temps total : ' . duree_txt($total) . '.' : '',
        'photo'          => $photo,
        'site'           => $site,
        'hote'           => $hote,
        'genres'         => texte_net(implode(', ', array_filter(array_merge(
            (array) ($f['recipeCategory'] ?? []), (array) ($f['recipeCuisine'] ?? [])), 'is_string'))),
    ];
}

/** Enlève les balises et les codes HTML (parfois doublés), et les espaces en trop. */
function texte_net(string $s): string
{
    $s = html_entity_decode(html_entity_decode($s, ENT_QUOTES | ENT_HTML5, 'UTF-8'), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $s = (string) preg_replace('#</?[a-z][^>]*>#i', ' ', $s);
    return trim((string) preg_replace('/[\s\x{00a0}\x{200b}]+/u', ' ', $s));
}

/** Coupe un texte en lignes : retours à la ligne et fins de paragraphe ou de puce. */
function texte_lignes(string $s): array
{
    $s = html_entity_decode($s, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $s = (string) preg_replace('#<br\s*/?>|</(?:p|li|div|h[1-6])>#i', "\n", $s);
    $r = array_map('texte_net', preg_split('/\R/u', $s) ?: []);
    return array_values(array_filter($r, fn($l) => $l !== ''));
}

function premier_texte(mixed $v): string
{
    if (is_array($v)) {
        $v = $v['@value'] ?? reset($v);
    }
    return is_scalar($v) ? (string) $v : '';
}

function lignes_ingredients(array $f): array
{
    $r = [];
    foreach ((array) ($f['recipeIngredient'] ?? $f['ingredients'] ?? []) as $v) {
        foreach (is_scalar($v) ? texte_lignes((string) $v) : [] as $l) {
            // « 2 pincée(s) » → « 2 pincées », « 1 pincée(s) » → « 1 pincée »
            $pluriel = preg_match('/^\d+/', $l, $m) && (int) $m[0] >= 2;
            $l = (string) preg_replace('/(?<=\p{L})\(([sx])\)/u', $pluriel ? '$1' : '', $l);
            // « Pour la pâte : » devient une sous-partie
            $r[] = preg_match('/^(\D{2,80}?)\s*:$/u', $l, $m) ? '[' . $m[1] . ']' : $l;
        }
    }
    return $r;
}

/** Étapes : texte simple, liste de textes, HowToStep, ou HowToSection (sous-parties). */
function lignes_etapes(mixed $v): array
{
    if (is_scalar($v)) {
        return texte_lignes((string) $v);
    }
    if (!is_array($v)) {
        return [];
    }
    if (!array_is_list($v)) {
        $dedans = $v['itemListElement'] ?? $v['steps'] ?? null;
        if ($dedans) {
            $lignes = lignes_etapes($dedans);
            $nom = texte_net(premier_texte($v['name'] ?? ''));
            $section = in_array('HowToSection', (array) ($v['@type'] ?? []), true);
            return $section && $nom !== '' && $lignes ? ["[$nom]", ...$lignes] : $lignes;
        }
        return lignes_etapes(premier_texte($v['text'] ?? '') ?: premier_texte($v['name'] ?? ''));
    }
    $r = [];
    foreach ($v as $e) {
        $r = array_merge($r, lignes_etapes($e));
    }
    return $r;
}

/** « PT1H30M » → 90 (minutes) ; accepte aussi « 25 min ». Null si absent ou nul. */
function duree_iso(mixed $v): ?int
{
    $s = strtoupper(trim(premier_texte($v)));
    if (preg_match('/^P(?:(\d+)D)?(?:T(?:(\d+)H)?(?:(\d+)M?)?(?:[\d.]+S)?)?$/', $s, $m)) {
        $min = (int) ($m[1] ?? 0) * 1440 + (int) ($m[2] ?? 0) * 60 + (int) ($m[3] ?? 0);
    } else {
        $min = duree_lire($s);
    }
    return $min && $min <= 65535 ? $min : null;
}

/** « 4 personnes », 6, ["8", "8 parts"]… → [nombre, unité]. */
function portions_lire(mixed $v): array
{
    if (is_array($v) && !array_is_list($v)) {
        $v = [($v['value'] ?? '') . ' ' . premier_texte($v['unitText'] ?? '')];
    }
    $textes = array_map(fn($t) => texte_net(premier_texte($t)), (array) $v);
    usort($textes, fn($a, $b) => mb_strlen($b) <=> mb_strlen($a)); // le plus précis d'abord
    foreach ($textes as $t) {
        if (preg_match('/(\d+(?:[.,]\d+)?)(?:\s*(?:-|à)\s*\d+)?\s*([^\d(,;.]*)/u', $t, $m)) {
            $n = (float) str_replace(',', '.', $m[1]);
            $u = trim($m[2]);
            if ($n > 0 && $n <= 9999) {
                $personnes = $u === '' || preg_match('/^(?:servings?|people|persons?|personnes?|pers|convives?)$/iu', $u);
                return [$n, $personnes ? 'personnes' : mb_substr($u, 0, 40)];
            }
        }
    }
    return [null, 'personnes'];
}

/** Première image lisible : adresse seule, liste, ou objet ImageObject. */
function premiere_image(mixed $v): string
{
    if (is_string($v)) {
        // Le serveur ne sait pas convertir ces formats
        return preg_match('/\.(?:avif|svg)(?:\?|$)/i', $v) ? '' : trim($v);
    }
    if (!is_array($v)) {
        return '';
    }
    foreach (array_is_list($v) ? $v : [$v['url'] ?? null, $v['contentUrl'] ?? null] as $e) {
        if ($u = premiere_image($e)) {
            return $u;
        }
    }
    return '';
}

function adresse_absolue(string $u, string $base): string
{
    if ($u === '') {
        return '';
    }
    $p = parse_url($base);
    $racine = ($p['scheme'] ?? 'https') . '://' . ($p['host'] ?? '');
    if (str_starts_with($u, '//')) {
        $u = ($p['scheme'] ?? 'https') . ':' . $u;
    } elseif (str_starts_with($u, '/')) {
        $u = $racine . $u;
    } elseif (!preg_match('#^[a-z][a-z0-9+.-]*:#i', $u)) {
        $u = $racine . preg_replace('#[^/]*$#', '', $p['path'] ?? '/') . $u;
    }
    return preg_match('#^https?://#i', $u) && strlen($u) <= 1000 ? $u : '';
}

/* ------------------------------------------------------------------ */
/* Libellés proposés, photo                                            */
/* ------------------------------------------------------------------ */

/**
 * Propose des libellés d'après le site : renvoie [ids déjà existants, [groupe => nom à créer]].
 * Rien n'est créé ici : le membre voit la proposition dans le formulaire et peut la changer.
 */
function import_libelles(array $r, array $groupes): array
{
    $serre = fn(string $s) => preg_replace('/[^a-z0-9]/', '', sans_accents($s));
    $ids = [];
    $nouveaux = [];
    foreach ($groupes as $g) {
        if ($g['code'] === 'source') {
            $noms = [$serre($r['site']), $serre(explode('.', $r['hote'])[0]), $serre($r['hote'])];
            foreach ($g['libelles'] as $l) {
                if (in_array($serre($l['nom']), $noms, true)) {
                    $ids[] = $l['id'];
                    continue 2;
                }
            }
            $nouveaux[$g['id']] = mb_substr($r['site'], 0, 60);
        } elseif ($g['code'] === 'type') {
            $genres = sans_accents($r['genres']);
            foreach ($g['libelles'] as $l) {
                if (preg_match('/\b' . preg_quote(sans_accents($l['nom']), '/') . 's?\b/', $genres)) {
                    $ids[] = $l['id'];
                    break;
                }
            }
        }
    }
    return [$ids, $nouveaux];
}

/** Télécharge la photo du site et la convertit : renvoie [nom, largeur, hauteur], comme photo_convertir(). */
function photo_importer(string $url): array
{
    $image = telecharger($url, MM_IMPORT_MAX_PHOTO, 'image/jpeg,image/png,image/webp');
    $tmp = tempnam(sys_get_temp_dir(), 'mm');
    try {
        file_put_contents($tmp, $image['corps']);
        $info = @getimagesize($tmp);
        if ($info && $info[0] * $info[1] > 40_000_000) {
            throw new RuntimeException('Cette image est trop grande.');
        }
        return photo_convertir($tmp);
    } finally {
        @unlink($tmp);
    }
}

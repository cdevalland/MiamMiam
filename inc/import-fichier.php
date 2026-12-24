<?php
/*
 * Import d'une recette depuis un fichier : page web enregistrée (.html, .mhtml), texte,
 * RTF, Word (.docx), LibreOffice (.odt) ou fiche schema.org (.json). Pour un PDF, c'est le
 * navigateur qui en sort le texte (assets/js/recette-formulaire.js) et l'envoie ici.
 *
 * Une page web contient souvent une fiche toute prête (voir import.php). Sinon, on réduit
 * le fichier à des lignes de texte, et recette_depuis_lignes() cherche les titres
 * « Ingrédients », « Préparation »… pour ranger chaque partie : le membre relit ensuite.
 *
 * Dans ces lignes, un titre commence par MM_TITRE suivi de son niveau (1 à 6), et une puce
 * par « • ».
 */

declare(strict_types=1);

const MM_FICHIER_MAX       = 25 * 1024 * 1024;
const MM_FICHIER_MAX_PHOTO = 6 * 1024 * 1024;
const MM_TITRE             = "\x01";

/**
 * Lit un fichier. Renvoie les mêmes champs que recette_importer(), avec en plus
 * 'fiche' (true si le fichier contenait une fiche toute prête) et 'image' (contenu d'une photo, ou '').
 * $titre : celui qu'annonce le document (PDF), s'il en a un.
 */
function recette_depuis_fichier(string $nom, string $contenu, string $titre = ''): array
{
    $debut = ltrim(substr($contenu, 0, 4096), "\xEF\xBB\xBF \t\r\n");
    $r = null;
    $image = '';
    if (trim($contenu) === '') {
        throw new RuntimeException('Ce fichier est vide.');
    }
    if (str_starts_with($debut, '%PDF')) {
        throw new RuntimeException('Ton navigateur n\'a pas réussi à lire ce PDF.');
    }
    if (str_starts_with($debut, "\xD0\xCF\x11\xE0")) {
        throw new RuntimeException('C\'est un ancien fichier Word (.doc) : ouvre-le, puis enregistre-le au format .docx.');
    }
    if (@getimagesizefromstring($contenu)) {
        throw new RuntimeException('C\'est une photo : pour la faire lire, passe par Claude ou Mistral (Réglages > Connecteur IA).');
    }
    if (str_starts_with($debut, '{\rtf')) {
        $lignes = lignes_texte(rtf_texte($contenu));
    } elseif (str_starts_with($debut, "PK\x03\x04")) {
        [$lignes, $image] = document_lire($contenu);
    } elseif (preg_match('/^(?:[\w-]+:.*\R(?:[ \t].*\R)*)*?(?:MIME-Version|Content-Type):/i', $debut)) {
        [$html, $url, $images] = mhtml_lire($contenu);
        [$r, $lignes, $titre] = page_lire($html, $url);
        $image = mhtml_photo($images, $r['photo'] ?? page_photo($html));
    } elseif (preg_match('/<(?:!doctype\s+html|html|head|body|meta|article|div|p|h[1-6]|ul|script)\b/i', substr($contenu, 0, 20000))) {
        [$r, $lignes, $titre] = page_lire($contenu, '');
    } elseif (in_array($debut[0], ['{', '['], true) && ($fiches = fiches_chercher(json_souple(texte_utf8($contenu))))) {
        $r = fiche_convertir($fiches[0], premier_texte($fiches[0]['url'] ?? ''), fn() => '');
    } else {
        $contenu = texte_utf8($contenu);
        if (preg_match('/[\x00-\x08\x0e-\x1f]/', substr($contenu, 0, 4096))) {
            throw new RuntimeException('MiamMiam ne sait pas lire ce type de fichier.');
        }
        $lignes = lignes_texte($contenu);
    }

    $fiche = $r !== null && empty($r['devine']);
    if (preg_match('/^(?:Microsoft Word|sans titre|untitled|document)\b|\.\w{2,5}$|^https?:/i', $titre)) {
        $titre = '';
    }
    $r ??= recette_depuis_lignes($lignes, titre_page($titre));
    if ($r['titre'] === '') {
        $r['titre'] = mb_substr(trim(str_replace('_', ' ', preg_replace('/\.\w{2,5}$/', '', $nom) ?? '')), 0, 190);
    }
    return ['fiche' => $fiche, 'image' => strlen($image) <= MM_FICHIER_MAX_PHOTO ? $image : ''] + $r;
}

function texte_utf8(string $s): string
{
    foreach (["\xEF\xBB\xBF" => 'UTF-8', "\xFF\xFE" => 'UTF-16LE', "\xFE\xFF" => 'UTF-16BE'] as $marque => $jeu) {
        if (str_starts_with($s, $marque)) {
            return mb_convert_encoding(substr($s, strlen($marque)), 'UTF-8', $jeu);
        }
    }
    return mb_check_encoding($s, 'UTF-8') ? $s : mb_convert_encoding($s, 'UTF-8', 'Windows-1252');
}

/** « e » suivi d'un accent à part (fréquent dans les fichiers venus d'un Mac) → « é ». */
function accents_colles(string $s): string
{
    if (class_exists('Normalizer')) {
        return Normalizer::normalize($s, Normalizer::FORM_C) ?: $s;
    }
    static $t = null;
    if ($t === null) {
        foreach (["\u{301}" => 'eé EÉ', "\u{300}" => 'aà eè uù AÀ EÈ', "\u{302}" => 'aâ eê iî oô uû AÂ EÊ IÎ OÔ', "\u{308}" => 'eë iï uü', "\u{327}" => 'cç CÇ'] as $accent => $paires) {
            foreach (explode(' ', $paires) as $p) {
                $t[$p[0] . $accent] = substr($p, 1);
            }
        }
    }
    return strtr($s, $t);
}

/** Lignes d'un texte brut ; les lignes vides sont gardées, elles séparent les paragraphes. */
function lignes_texte(string $s): array
{
    $s = str_replace(["\f", MM_TITRE], ["\n", ''], $s);
    return array_map(fn($l) => trim((string) preg_replace('/[\s\x{00a0}\x{200b}\x{feff}]+/u', ' ', $l)), preg_split('/\R/u', $s) ?: []);
}

/* ------------------------------------------------------------------ */
/* Pages web enregistrées                                              */
/* ------------------------------------------------------------------ */

/** Renvoie [fiche ou null, lignes de texte, titre de la page]. */
function page_lire(string $html, string $url): array
{
    if (str_starts_with($html, "\xFF\xFE") || str_starts_with($html, "\xFE\xFF")) {
        $html = texte_utf8($html);
    }
    $x = new DOMXPath(html_charger($html, ''));
    $lire = fn(string $q) => trim((string) $x->query($q)->item(0)?->nodeValue);
    $adresses = [$url, $lire('//link[@rel="canonical"]/@href'), $lire('//meta[@property="og:url"]/@content'),
        preg_match('/<!-- saved from url=\(\d+\)(\S+)/', substr($html, 0, 4096), $m) ? $m[1] : ''];
    $url = current(array_filter($adresses, fn($u) => preg_match('#^https?://[^/]+#i', $u))) ?: '';

    $r = recette_depuis_html($html, $url);
    if ($r && $r['ingredients'] !== '' && $r['etapes'] !== '') {
        return [$r, [], ''];
    }
    $titre = texte_net($lire('//meta[@property="og:title"]/@content') ?: $lire('//h1') ?: $lire('//title'));
    $titre = titre_page($titre, texte_net($lire('//meta[@property="og:site_name"]/@content')));
    $lignes = page_lignes($x);
    $lu = recette_depuis_lignes($lignes, $titre, true);
    if ($r) { // la fiche, même incomplète, l'emporte
        $r['ingredients'] = implode("\n", texte_ingredients(explode("\n", $r['ingredients'])));
        $r['etapes'] = implode("\n", texte_etapes(explode("\n", $r['etapes'])));
        $lu = array_merge($lu, array_filter($r, fn($v) => $v !== '' && $v !== null));
    }
    // Le reste (adresse, nom du site, photo) se lit comme pour une fiche
    $f = fiche_convertir([], $url, function (string $nom) use ($x): string {
        return texte_net((string) $x->query('//meta[@property="' . $nom . '" or @name="' . $nom . '"]/@content')->item(0)?->nodeValue);
    });
    foreach (['source_url', 'site', 'hote', 'photo'] as $k) {
        $lu[$k] = $lu[$k] ?: $f[$k];
    }
    return [$lu + ['devine' => true], $lignes, $titre];
}

/** « Recette - Tarte aux pommes | Nom du site » → « Tarte aux pommes ». */
function titre_page(string $titre, string $site = ''): string
{
    $titre = (string) preg_replace(['/^Recette\s*[-–:]\s*/ui', '/\s*\|.*$/u'], '', $titre);
    return $site === '' ? $titre : (string) preg_replace('/\s+[-–]\s+' . preg_quote($site, '/') . '$/ui', '', $titre);
}

function page_photo(string $html): string
{
    $x = new DOMXPath(html_charger($html, ''));
    return trim((string) $x->query('//meta[@property="og:image"]/@content')->item(0)?->nodeValue);
}

/** Le texte visible de la page, ligne par ligne, sans les menus ni les commentaires. */
function page_lignes(DOMXPath $x): array
{
    foreach (iterator_to_array($x->query('//script|//style|//noscript|//template|//svg|//nav|//aside|//form|//footer|//select|//button|//*[@id="comments"]|//*[@hidden]')) as $n) {
        $n->parentNode?->removeChild($n);
    }
    $sortie = '';
    $aller = function (DOMNode $n) use (&$aller, &$sortie): void {
        if ($n instanceof DOMText) {
            $sortie .= preg_replace('/\s+/u', ' ', $n->nodeValue);
            return;
        }
        $nom = strtolower($n->nodeName);
        if ($nom === 'br') {
            $sortie .= "\n";
            return;
        }
        $bloc = in_array($nom, ['p', 'div', 'li', 'ul', 'ol', 'section', 'article', 'header', 'main', 'tr', 'table', 'dt', 'dd', 'blockquote', 'figure', 'figcaption', 'pre'], true);
        $titre = preg_match('/^h([1-6])$/', $nom, $m) ? MM_TITRE . $m[1] : '';
        if ($bloc || $titre) {
            $sortie .= "\n" . ($nom === 'p' ? "\n" : '') . $titre . ($nom === 'li' ? '• ' : '');
        }
        foreach ($n->childNodes as $e) {
            $aller($e);
        }
        if ($bloc || $titre) {
            $sortie .= "\n";
        } elseif (in_array($nom, ['td', 'th'], true)) {
            $sortie .= ' ';
        }
    };
    $corps = $x->query('//body')->item(0);
    if ($corps) {
        $aller($corps);
    }
    $lignes = array_map(fn($l) => trim((string) preg_replace('/[\s\x{00a0}\x{200b}]+/u', ' ', $l)), explode("\n", $sortie));
    // Une puce ou un titre dont le texte est dans un bloc à part se retrouve seul sur sa ligne
    $r = [];
    $attente = '';
    foreach ($lignes as $l) {
        $l = (string) preg_replace('/^(?:• )+(?=' . MM_TITRE . ')/u', '', $l); // titre dans une puce
        if ($l === '•' || preg_match('/^' . MM_TITRE . '\d$/', $l)) {
            $attente = $l;
        } elseif ($l !== '' && $attente !== '') {
            $r[] = str_starts_with($l, MM_TITRE) ? $l : $attente . ($attente === '•' ? ' ' : '') . preg_replace('/^[•\s]+/u', '', $l);
            $attente = '';
        } else {
            $r[] = $l;
        }
    }
    return $r;
}

/** Page enregistrée en un seul fichier (Chrome) : renvoie [html, adresse, images par adresse]. */
function mhtml_lire(string $s): array
{
    [$tete, $corps] = mime_couper($s);
    $url = $tete['snapshot-content-location'] ?? $tete['content-location'] ?? '';
    $html = '';
    $images = [];
    $parties = [$s];
    if (preg_match('/boundary="?([^";]+)"?/i', $tete['content-type'] ?? '', $m)) {
        $parties = array_slice(explode('--' . trim($m[1]), $corps), 1);
    }
    foreach ($parties as $p) {
        [$t, $c] = mime_couper(ltrim($p, "\r\n"));
        $type = strtolower($t['content-type'] ?? '');
        $estHtml = str_starts_with($type, 'text/html') && $html === '';
        if (!$estHtml && !preg_match('#^image/(?:jpeg|png|webp)#', $type)) {
            continue;
        }
        $c = match (strtolower($t['content-transfer-encoding'] ?? '')) {
            'base64'           => (string) base64_decode($c),
            'quoted-printable' => quoted_printable_decode($c),
            default            => $c,
        };
        if ($estHtml) {
            $html = $c;
        } else {
            $images[$t['content-location'] ?? count($images)] = $c;
        }
    }
    if ($html === '') {
        throw new RuntimeException('Cette page enregistrée ne contient pas de texte lisible.');
    }
    return [$html, $url, $images];
}

/** Coupe un message MIME en [en-têtes, corps]. */
function mime_couper(string $s): array
{
    [$haut, $corps] = preg_split('/\r?\n\r?\n/', $s, 2) + ['', ''];
    $tete = [];
    foreach (preg_split('/\r?\n/', (string) preg_replace('/\r?\n[ \t]+/', ' ', $haut)) as $l) {
        if (preg_match('/^([\w-]+):\s*(.*)$/', $l, $m)) {
            $tete[strtolower($m[1])] = trim($m[2]);
        }
    }
    return [$tete, $corps];
}

/** La photo de la recette parmi celles de la page : celle qu'annonce la page, sinon la plus grande. */
function mhtml_photo(array $images, string $cherchee): string
{
    // « tarte-1200x800.jpg » et « tarte.jpg » sont la même photo
    $base = fn(string $u) => strtolower((string) preg_replace('/(?:-\d+x\d+|-scaled)?\.\w+$/', '', basename((string) parse_url($u, PHP_URL_PATH))));
    $memes = $cherchee === '' ? [] : array_filter($images, fn($u) => $base((string) $u) === $base($cherchee), ARRAY_FILTER_USE_KEY);
    return plus_grande_image($memes) ?: plus_grande_image($images);
}

/** La plus grande image d'une liste, si elle est assez grande pour être une photo ; sinon ''. */
function plus_grande_image(array $images): string
{
    $choix = '';
    $max = 300 * 200 - 1;
    foreach ($images as $i) {
        $t = @getimagesizefromstring($i);
        if ($t && in_array($t[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true) && $t[0] * $t[1] > $max && $t[0] * $t[1] <= 40_000_000) {
            [$choix, $max] = [$i, $t[0] * $t[1]];
        }
    }
    return $choix;
}

/* ------------------------------------------------------------------ */
/* Documents                                                           */
/* ------------------------------------------------------------------ */

/** Word (.docx) ou LibreOffice (.odt) : renvoie [lignes, photo]. */
function document_lire(string $contenu): array
{
    if (!class_exists('ZipArchive')) {
        throw new RuntimeException('Le serveur ne sait pas ouvrir ce document (extension zip).');
    }
    $tmp = tempnam(sys_get_temp_dir(), 'mm');
    $zip = new ZipArchive();
    try {
        file_put_contents($tmp, $contenu);
        if ($zip->open($tmp, ZipArchive::RDONLY) !== true) {
            throw new RuntimeException('Ce document est abîmé.');
        }
        // La taille annoncée est vérifiée avant de décompresser
        $lire = function (string $nom, int $max) use ($zip): string {
            $t = $zip->statName($nom);
            return $t && $t['size'] <= $max ? (string) $zip->getFromName($nom, $max) : '';
        };
        $word = $lire('word/document.xml', MM_FICHIER_MAX);
        $odt = $word === '' ? $lire('content.xml', MM_FICHIER_MAX) : '';
        if ($word === '' && $odt === '') {
            throw new RuntimeException('MiamMiam ne sait pas lire ce type de fichier.');
        }
        $images = [];
        for ($i = 0; $i < min($zip->numFiles, 500) && count($images) < 12; $i++) {
            $nom = (string) $zip->getNameIndex($i);
            if (preg_match('#^(?:word/media|Pictures)/.+\.(?:jpe?g|png|webp)$#i', $nom)) {
                $images[] = $lire($nom, MM_FICHIER_MAX_PHOTO);
            }
        }
        $zip->close();
    } finally {
        @unlink($tmp);
    }
    $doc = new DOMDocument();
    if (!@$doc->loadXML($word ?: $odt, LIBXML_NONET | LIBXML_PARSEHUGE)) {
        throw new RuntimeException('Ce document est abîmé.');
    }
    $x = new DOMXPath($doc);
    return [$word !== '' ? docx_lignes($x) : odt_lignes($x), plus_grande_image($images)];
}

function docx_lignes(DOMXPath $x): array
{
    $x->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
    $x->registerNamespace('mc', 'http://schemas.openxmlformats.org/markup-compatibility/2006');
    $r = [];
    foreach ($x->query('//w:p[not(ancestor::mc:Fallback)]') as $p) {
        $t = '';
        foreach ($x->query('.//w:r/w:t|.//w:r/w:tab|.//w:r/w:br', $p) as $n) {
            if ($x->query('ancestor::w:p[1]', $n)->item(0)?->isSameNode($p)) {
                $t .= match ($n->localName) { 'tab' => ' ', 'br' => "\n", default => $n->textContent };
            }
        }
        $style = (string) $x->query('w:pPr/w:pStyle/@w:val', $p)->item(0)?->nodeValue;
        $r[] = paragraphe_lignes($t, preg_match('/^(?:Heading|Titre)\s*([1-6])$/i', $style, $m) ? $m[1] : (preg_match('/^(?:Title|Titre)$/i', $style) ? '1' : ''),
            $x->query('w:pPr/w:numPr', $p)->length > 0);
    }
    return array_merge([], ...$r);
}

function odt_lignes(DOMXPath $x): array
{
    $x->registerNamespace('text', 'urn:oasis:names:tc:opendocument:xmlns:text:1.0');
    $lire = function (DOMNode $n) use (&$lire): string {
        $t = '';
        foreach ($n->childNodes as $e) {
            $t .= $e instanceof DOMText ? $e->nodeValue : match ($e->localName) {
                's', 'tab' => ' ', 'line-break' => "\n", 'note', 'annotation', 'frame' => '', default => $lire($e),
            };
        }
        return $t;
    };
    $r = [];
    foreach ($x->query('//text:p|//text:h') as $p) {
        $niveau = $p->localName === 'h' ? (string) min(6, max(1, (int) $p->getAttribute('text:outline-level'))) : '';
        $r[] = paragraphe_lignes($lire($p), $niveau, $x->query('ancestor::text:list-item', $p)->length > 0);
    }
    return array_merge([], ...$r);
}

/** Lignes d'un paragraphe de document : titre, puce, ou paragraphe suivi d'une ligne vide. */
function paragraphe_lignes(string $t, string $niveau, bool $puce): array
{
    $l = lignes_texte($t);
    if ($l[0] === '') {
        return $l;
    }
    $l[0] = ($niveau !== '' ? MM_TITRE . $niveau : ($puce ? '• ' : '')) . $l[0];
    return $puce ? $l : [...$l, ''];
}

/** Le texte d'un fichier RTF, sans la mise en forme. */
function rtf_texte(string $s): string
{
    $jeu = preg_match('/\\\\ansicpg(\d+)/', substr($s, 0, 4096), $m) && in_array($m[1], ['1250', '1251', '1252', '1254'], true) ? 'Windows-' . $m[1] : 'Windows-1252';
    $caches = ['fonttbl', 'colortbl', 'stylesheet', 'listtable', 'listoverridetable', 'info', 'pict', 'object', 'header', 'headerl', 'headerr', 'headerf',
        'footer', 'footerl', 'footerr', 'footerf', 'footnote', 'fldinst', 'themedata', 'datastore', 'generator', 'nonshppict', 'shpinst'];
    $signes = ['par' => "\n", 'line' => "\n", 'row' => "\n", 'sect' => "\n", 'page' => "\n", 'tab' => ' ', 'cell' => ' ', 'bullet' => '•', 'emdash' => '—',
        'endash' => '–', 'lquote' => '‘', 'rquote' => '’', 'ldblquote' => '“', 'rdblquote' => '”', 'emspace' => ' ', 'enspace' => ' '];
    $texte = '';
    $pile = [];
    $cache = false;  // dans une partie sans texte (polices, images…)
    $remplace = 1;   // nombre de caractères de secours après un \uN
    $sauter = 0;
    $n = strlen($s);
    for ($i = 0; $i < $n; $i++) {
        $c = $s[$i];
        if ($c === '{') {
            $pile[] = [$cache, $remplace];
            $sauter = 0;
        } elseif ($c === '}') {
            [$cache, $remplace] = array_pop($pile) ?? [false, 1];
            $sauter = 0;
        } elseif ($c === '\\' && preg_match('/\G\\\\([a-z]+)(-?\d+)? ?/i', $s, $m, 0, $i)) {
            $i += strlen($m[0]) - 1;
            $mot = $m[1];
            $val = (int) ($m[2] ?? 0);
            if ($mot === 'bin') {
                $i += max(0, $val);
            } elseif (in_array($mot, $caches, true)) {
                $cache = true;
            } elseif ($mot === 'uc') {
                $remplace = max(0, $val);
            } elseif ($mot === 'u') {
                if (!$cache) {
                    $texte .= mb_chr($val < 0 ? $val + 65536 : $val, 'UTF-8') ?: '';
                }
                $sauter = $remplace;
            } elseif (isset($signes[$mot]) && !$cache) {
                $texte .= $signes[$mot];
            }
        } elseif ($c === '\\') {
            $suivant = $s[$i + 1] ?? '';
            $i++;
            $t = $suivant;
            if ($suivant === "'") {
                $t = mb_convert_encoding(chr((int) hexdec(substr($s, $i + 1, 2))), 'UTF-8', $jeu);
                $i += 2;
            } elseif ($suivant === '*') {
                $cache = true;
                continue;
            } elseif ($suivant === '~') {
                $t = ' ';
            } elseif ($suivant === "\n" || $suivant === "\r") {
                $t = "\n";
            } elseif ($suivant === '-' || $suivant === '_') {
                $t = $suivant === '_' ? '-' : '';
            }
            if ($sauter > 0) {
                $sauter--;
            } elseif (!$cache) {
                $texte .= $t;
            }
        } elseif ($c !== "\r" && $c !== "\n") {
            if ($sauter > 0) {
                $sauter--;
            } elseif (!$cache) {
                $texte .= ord($c) < 128 ? $c : mb_convert_encoding($c, 'UTF-8', $jeu);
            }
        }
    }
    return $texte;
}

/* ------------------------------------------------------------------ */
/* Ranger un texte libre                                               */
/* ------------------------------------------------------------------ */

/**
 * Ce qu'annonce une ligne : 'ingredients', 'etapes', 'notes', 'fin' (suite de la page) ou ''.
 * « Préparation : 20 min » est un temps, pas un titre.
 */
function ligne_annonce(string $l): string
{
    $t = trim(sans_accents((string) preg_replace('/^' . MM_TITRE . '\d|^[^\p{L}]+/u', '', $l)));
    $t = trim((string) preg_replace('/\s+/', ' ', $t), " :.-–—*_#");
    if ($t === '' || mb_strlen($t) > 90) {
        return '';
    }
    $de = '(?: (?:de |du |des |de la |pour |a |d\'|l\'|the |for ).*| ?\(.*)?$';
    return match (true) {
        (bool) preg_match('/^(?:(?:les |liste des |la liste des )?ingredients?|il (?:vous |te )?faut|zutaten|ingredienti|ingredientes)' . $de . '/', $t) => 'ingredients',
        !preg_match('/\d+ ?(?:min|h\b|mn)/', $t) && (bool) preg_match('/^(?:(?:la |les )?(?:preparations?|etapes?|realisation|instructions?|methode|progression|deroule|marche a suivre|directions|method|steps|preparation steps|zubereitung|anleitung(?:en)?)'
            . '|(?:les )?etapes de (?:la )?(?:preparation|realisation|recette)|comment (?:faire|preparer|realiser))' . $de . '|^(?:la )?recette$/', $t) => 'etapes',
        (bool) preg_match('/^(?:(?:les |mes |nos |le |petites? )?(?:notes?|astuces?|conseils?|variantes?|remarques?|trucs?(?: et astuces)?|tips)(?: .{0,40})?)$/', $t) => 'notes',
        (bool) preg_match('/^(?:\d+ )?(?:commentaires?|avis|laisser un commentaire|laissez un commentaire|vous aimerez|tu aimeras|a lire aussi|voir aussi|articles? (?:similaires|recents)|recettes? (?:similaires|associees|liees)'
            . '|partager|partagez|imprimer|epingler|newsletter|valeurs? nutritionnelles?|nutrition|mots?[ -]cles?|materiel|ustensiles?|comments?|leave a (?:comment|reply)|related|mentions legales)\b/', $t) => 'fin',
        str_starts_with($t, 'plus de ') || str_starts_with($t, 'les plus ') => 'fin',
        default => '',
    };
}

/** Une ligne qui a l'air d'un ingrédient : une quantité au début, ou une puce courte. */
function ligne_quantite(string $l): bool
{
    $l = ligne_nue($l);
    return mb_strlen($l) <= 120 && !preg_match('/^\d+\s*(?:min|mn|h)(?:\b|\d)/ui', $l) && (bool) preg_match('/^(?:\d+(?![\d ]*[.)°]\s)|[½¼¾⅓⅔⅛]|(?:une?|deux|trois|quatre|quelques|un peu)\s)/ui', $l);
}

/** Enlève la puce, la case à cocher ou le tiret du début. */
function ligne_nue(string $l): string
{
    return trim((string) preg_replace('/^' . MM_TITRE . '\d|^(?:[•●○◦▪■□☐▢✓✔·*‣⁃\s]|[-–—](?=\s))+/u', '', $l));
}

/**
 * Range des lignes de texte dans les champs du formulaire. $web : ces lignes viennent d'une page
 * web, on y laisse de côté les menus et la publicité ; ailleurs, tout ce qui n'est pas rangé va dans les notes.
 */
function recette_depuis_lignes(array $lignes, string $titre = '', bool $web = false): array
{
    $lignes = array_map('accents_colles', array_values($lignes));
    if (!$web) {
        // Une page web imprimée en PDF commence par ses menus : beaucoup de lignes très courtes
        $tete = [];
        foreach ($lignes as $i => $l) {
            if (ligne_annonce($l) === 'ingredients' && array_filter(array_slice($lignes, $i + 1, 6), 'ligne_quantite')) {
                break;
            }
            if ($l !== '') {
                $tete[] = $l;
            }
        }
        $courtes = count(array_filter($tete, fn($l) => mb_strlen($l) < 35 && !ligne_quantite($l)));
        $web = $courtes > 12 && $courtes > count($tete) / 2 && count($tete) < count(array_filter($lignes));
    }
    if ($web) {
        $lignes = array_values(array_filter($lignes, fn($l) => !preg_match('/publicité|newsletter|en cliquant sur|s\'abonner|liste de courses|désactiver la veille|imprimer la recette|noter cette recette|ajouter ma photo|\bvotes?\b|instagram|liens? affiliés?|\bdrive\b/ui', $l)));
    }
    $annonces = array_map('ligne_annonce', $lignes);
    $niveau = fn(string $l) => preg_match('/^' . MM_TITRE . '(\d)/', $l, $m) ? (int) $m[1] : 0;

    // Fin d'une partie : l'annonce suivante, ou un titre d'un rang au moins égal
    $fin = function (int $i) use ($lignes, $annonces, $niveau): int {
        $rang = $niveau($lignes[$i]);
        for ($j = $i + 1; $j < count($lignes); $j++) {
            $n = $niveau($lignes[$j]);
            if (($annonces[$j] !== '' && $annonces[$j] !== $annonces[$i]) || ($n && $rang && $n <= $rang)) {
                return $j;
            }
        }
        return count($lignes);
    };
    $pleines = fn(int $a, int $b) => array_filter(array_slice($lignes, $a, $b - $a), fn($l) => $l !== '');

    // Une page peut dire « Ingrédients » plusieurs fois (sommaire, texte) : on garde la partie la plus fournie
    $debutIng = null;
    $score = 0;
    foreach (array_keys($annonces, 'ingredients', true) as $i) {
        $n = 0;
        foreach ($pleines($i + 1, $fin($i)) as $l) {
            $n += ligne_quantite($l) ? 3 : (str_starts_with($l, '•') && mb_strlen($l) < 80 ? 1 : 0);
        }
        if ($n > $score || $debutIng === null) {
            [$debutIng, $score] = [$i, $n];
        }
    }
    $finIng = $debutIng === null ? 0 : $fin($debutIng);
    // Même chose pour les étapes ; elles viennent d'habitude après les ingrédients
    $debutEt = null;
    $mieux = 0;
    foreach (array_keys($annonces, 'etapes', true) as $i) {
        $n = 0;
        foreach ($pleines($i + 1, $fin($i)) as $l) {
            $n += mb_strlen($l) >= 30 ? 10 : 1;
        }
        $n = min($n, 30) * ($i > (int) $debutIng ? 4 : 1); // au-delà, c'est la première qui compte
        if ($n > $mieux) {
            [$debutEt, $mieux] = [$i, $n];
        }
    }

    if ($debutIng === null || $score === 0) {
        // Pas de titre « Ingrédients » : le premier groupe de lignes qui commencent par une quantité
        $debut = null;
        for ($i = 0, $nb = 0, $trou = 0; $i < count($lignes) && $i !== $debutEt; $i++) {
            if ($lignes[$i] === '') {
                continue;
            }
            if (ligne_quantite($lignes[$i]) && !portions_ligne($lignes[$i]) && !temps_ligne($lignes[$i])) {
                $debut ??= $i;
                $nb++;
                $trou = 0;
                $finIng = $i + 1;
            } elseif ($debut !== null && (mb_strlen($lignes[$i]) > 60 || ++$trou > 2)) {
                if ($nb >= 2) {
                    break;
                }
                [$debut, $nb, $trou] = [null, 0, 0];
            }
        }
        if ($debut !== null && $nb >= 2) {
            // « Sel, poivre » juste après, sans quantité
            while ($finIng < count($lignes) && $annonces[$finIng] === '' && !str_starts_with($lignes[$finIng], MM_TITRE) && mb_strlen($lignes[$finIng]) < 40 && !preg_match('/[.!]$/', $lignes[$finIng])) {
                $finIng++;
            }
            $debutIng = $debut - 1;
        } else {
            $finIng = $debutIng === null ? 0 : $finIng;
        }
    }
    if ($debutIng === null && $debutEt === null) {
        throw new RuntimeException('MiamMiam n\'a pas trouvé de recette dans ce fichier : il cherche des titres comme « Ingrédients » et « Préparation ».');
    }
    // Sans titre « Préparation », les étapes suivent les ingrédients
    $etSuivent = $debutEt === null;
    $debutEt ??= $finIng - 1;
    $finEt = $etSuivent ? $finIng : $fin($debutEt);
    if ($etSuivent) {
        while ($finEt < count($lignes) && !in_array($annonces[$finEt], ['notes', 'fin'], true)) {
            $finEt++;
        }
    }

    $avant = min($debutIng ?? $debutEt, $debutEt);
    $r = ['titre' => '', 'description' => '', 'source_url' => '', 'portions' => null, 'portions_unite' => 'personnes', 'prep_min' => null,
        'cuisson_min' => null, 'notes' => '', 'photo' => '', 'site' => '', 'hote' => '', 'genres' => ''];

    // Titre, temps et portions ; le reste du début devient la description
    $intro = [];
    foreach (array_slice($lignes, 0, max(0, $avant + 1), true) as $i => $l) {
        $nue = ligne_nue($l);
        if ($r['portions'] === null && ($p = portions_ligne($nue))) {
            [$r['portions'], $r['portions_unite']] = $p;
        }
        $temps = temps_ligne($nue);
        foreach ($temps as $k => $min) {
            $r[$k] ??= $min;
        }
        if ($nue === '' || $annonces[$i] !== '' || $temps || (portions_ligne($nue) && mb_strlen($nue) < 40)) {
            continue;
        }
        if ($titre === '' && $r['titre'] === '' && mb_strlen($nue) <= 120) {
            $r['titre'] = trim($nue, ' #*_');
        } elseif ($nue !== $titre) {
            $intro[] = $nue;
        }
    }
    // Les temps sont parfois notés ailleurs (après les ingrédients, dans un encadré…)
    foreach ($lignes as $i => $l) {
        foreach ($i > $avant && mb_strlen($l) < 120 ? temps_ligne(ligne_nue($l)) : [] as $k => $min) {
            $r[$k] ??= $min;
        }
    }
    $r['titre'] = mb_substr($titre ?: $r['titre'], 0, 190);

    $r['ingredients'] = $debutIng === null ? '' : implode("\n", texte_ingredients(array_slice($lignes, $debutIng + 1, $finIng - $debutIng - 1)));
    $r['etapes'] = implode("\n", texte_etapes(array_slice($lignes, $debutEt + 1, max(0, $finEt - $debutEt - 1))));
    if ($r['ingredients'] === '' && $r['etapes'] === '') {
        throw new RuntimeException('MiamMiam n\'a pas trouvé de recette dans ce fichier.');
    }

    $notes = [];
    $i = $finEt;
    if ($i < count($lignes) && $annonces[$i] === 'notes') {
        $notes = array_map('ligne_nue', $pleines($i + 1, $fin($i)));
        $notes = $web ? array_slice($notes, 0, 8) : $notes;
    }
    if (!$web) {
        $texte = implode(' ', $intro);
        if (mb_strlen($texte) <= 300) {
            $r['description'] = $texte;
        } else {
            $notes = [...$intro, ...$notes];
        }
    }
    $r['notes'] = implode("\n", $notes);
    return $r;
}

/** « Pour 4 personnes », « Portions : 6 »… → [nombre, unité], ou null. */
function portions_ligne(string $l): ?array
{
    if (mb_strlen($l) > 150 || !preg_match('/(?:portions?|parts?|servings?|serves|nombre de personnes|personnes)\s*:?\s*(\d+)|(\d+)\s*(?:(?:à|-|ou)\s*\d+\s*)?(personnes?|pers\b|convives|parts?|portions?|servings?|gourmands|biscuits|cookies|crêpes|pots|verres|muffins)/ui', $l, $m)) {
        return null;
    }
    $nb = (float) ($m[1] !== '' ? $m[1] : $m[2]);
    $unite = mb_strtolower($m[3] ?? '');
    return $nb > 0 && $nb <= 999 ? [$nb, preg_match('/^(?:|pers.*|convives|servings?|gourmands)$/u', $unite) ? 'personnes' : $unite] : null;
}

/** « Préparation : 20 min - Cuisson : 1h30 » → ['prep_min' => 20, 'cuisson_min' => 90]. */
function temps_ligne(string $l): array
{
    $r = [];
    $duree = '(\d+\s*(?:h(?:eures?)?|min(?:utes?)?|mn)\b\.?(?:\s*\d+(?:\s*(?:min(?:utes?)?|mn)\b)?)?|\d+h\d+)';
    foreach (['prep_min' => 'pr[ée]paration|prep(?: time)?', 'cuisson_min' => 'cuisson|cook(?:ing)?(?: time)?'] as $k => $mots) {
        if (preg_match('/(?:^|[^\p{L}])(?:' . $mots . ')\s*[:=–-]?\s*(?:environ\s*)?' . $duree . '/ui', $l, $m)
            && ($min = duree_lire((string) preg_replace(['/minutes?\b/ui', '/\.$/'], ['min', ''], trim($m[1]))))) {
            $r[$k] = $min;
        }
    }
    return $r;
}

function texte_ingredients(array $lignes): array
{
    $r = [];
    foreach ($lignes as $l) {
        $titre = str_starts_with($l, MM_TITRE);
        $nue = ligne_nue($l);
        if ($nue === '' || temps_ligne($nue) || preg_match('/^(?:(?:pour\s*)?\d*\s*(?:personnes?|pers\.?|convives|parts|portions)|\d+(?:[.,]\d+)?\s*€)$/ui', $nue)) {
            continue; // portions ou prix
        }
        if ($titre || preg_match('/^\D{2,80}?\s*:$/u', $nue) || preg_match('/^pour (?:la |le |les |l\'|l’)[^\d,]{2,40}$/ui', $nue)) {
            $r[] = '[' . trim($nue, ' :') . ']';
        } elseif ($r && !str_starts_with($l, '•') && preg_match('/(?:,|\(|\s(?:de|d\'|et|ou|à|en))$/ui', end($r))) {
            $r[count($r) - 1] .= ' ' . $nue; // ligne coupée par la mise en page
        } elseif ($r && !ligne_quantite($nue) && preg_match('#^(?:[\d.,/\s]|[½¼¾⅓⅔])+(?:k?g|mg|[cdm]?l|c\.?\s?[àa]\.?\s?[sc]\.?|c[àa][sc]|brins?|gousses?|poignées?|tran\.|tranches?|pincées?|sachets?|bottes?|feuilles?|branches?)?$#ui', end($r))) {
            $r[count($r) - 1] .= ' ' . $nue; // certains sites mettent la quantité sur une ligne à part
        } else {
            $r[] = $nue;
        }
    }
    return sans_parties_vides($r);
}

function texte_etapes(array $lignes): array
{
    $r = [];
    $suite = false; // la ligne d'avant peut-elle continuer sur celle-ci ?
    foreach ($lignes as $l) {
        if ($l === '') {
            $suite = false;
            continue;
        }
        if (str_starts_with($l, MM_TITRE)) {
            $nue = trim(ligne_nue($l), ' :');
            if ($nue !== '' && !preg_match('#^(?:[ée]tape\s*)?\d+(?:\s*/\s*\d+)?$#ui', $nue)) {
                $r[] = "[$nue]";
            }
            $suite = false;
            continue;
        }
        $nue = ligne_nue($l);
        if (preg_match('/^-?$/', $nue) || preg_match('/^(?:temps\s+)?(?:total|(?:de\s+)?(?:pr[ée]paration|cuisson|repos))?\s*:?\s*\d+\s*(?:h|min|mn)[\s\dhmin]*$/ui', $nue)) {
            continue; // un temps, déjà rangé dans les champs prévus
        }
        $sansNum = (string) preg_replace('/^(?:(?:[ée]tape|step)\s*\d+(?:\s*\/\s*\d+)?\s*[:.)–-]*|\d{1,2}\s*[.)°\/–-]+(?!\d))\s*/ui', '', $nue);
        $nouvelle = $nue !== $l || $sansNum !== $nue || preg_match('/^\d{1,2}$/', $nue);
        if ($sansNum === '' || preg_match('/^\d{1,2}$/', $nue)) {
            $suite = false;
            continue; // « Étape 2 » ou « 2 » seul sur sa ligne
        }
        $sansNum = ligne_nue($sansNum);
        if (!$nouvelle && $suite && !preg_match('/[.!?:]$/u', end($r)) && (preg_match('/^[\p{Ll}\d(]/u', $sansNum) || mb_strlen(end($r)) >= 60)) {
            $r[count($r) - 1] .= ' ' . $sansNum;
        } elseif (preg_match('/^(\D{2,60}?)\s*:$/u', $sansNum, $m)) {
            $r[] = '[' . $m[1] . ']';
        } else {
            $r[] = $sansNum;
        }
        $suite = true;
    }
    return sans_parties_vides($r);
}

/** Enlève les sous-parties « [Titre] » qui n'ont aucune ligne. */
function sans_parties_vides(array $r): array
{
    $titre = fn(?string $l) => $l === null || preg_match('/^\[.*\]$/u', $l);
    return array_values(array_filter($r, fn($l, $i) => !$titre($l) || !$titre($r[$i + 1] ?? null), ARRAY_FILTER_USE_BOTH));
}

/** Lit le fichier envoyé par le formulaire, ou le texte que le navigateur a sorti d'un PDF. */
function recette_depuis_envoi(): array
{
    $champ = fn(string $k) => is_string($_POST[$k] ?? null) ? $_POST[$k] : '';
    if ($champ('texte') !== '') {
        return recette_depuis_fichier($champ('nom'), mb_strcut($champ('texte'), 0, 2 * 1024 * 1024), trim($champ('titre_document')));
    }
    $f = $_FILES['fichier'] ?? null;
    $err = is_array($f) && is_int($f['error']) ? $f['error'] : UPLOAD_ERR_NO_FILE;
    if ($err === UPLOAD_ERR_NO_FILE) {
        throw new RuntimeException('Choisis d\'abord un fichier.');
    }
    if (in_array($err, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || ($err === UPLOAD_ERR_OK && $f['size'] > MM_FICHIER_MAX)) {
        throw new RuntimeException('Ce fichier est trop lourd.');
    }
    if ($err !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Le fichier n\'a pas pu être envoyé : merci de recommencer.');
    }
    return recette_depuis_fichier((string) $f['name'], (string) file_get_contents($f['tmp_name']));
}

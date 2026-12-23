<?php
/*
 * Carte de la cave : trouver d'où vient chaque vin, et donner les noms des villes et des villages.
 *
 * inc/donnees/lieux.tsv, un lieu par ligne, du plus peuplé au moins peuplé :
 *   clé (nom sans accents ni espaces), pays (ISO), nom, codes postaux, longitude, latitude, habitants (-1 : ancienne commune).
 * Sources : communes de France, découpage administratif d'Etalab (Licence Ouverte 2.0) ; autres villes, GeoNames (CC BY 4.0).
 * assets/js/cave-fond.js : contours et fleuves, Natural Earth (domaine public).
 * assets/relief.webp : relief vu de loin, calculé à partir de Terrain Tiles (altitudes EU-DEM et autres).
 */

declare(strict_types=1);

const MM_LIEUX_FICHIER = __DIR__ . '/donnees/lieux.tsv';

// Recherche d'une adresse française : service public et gratuit de l'IGN (Base Adresse Nationale)
const MM_ADRESSES_API = 'https://data.geopf.fr/geocodage/search';

// La carte montre cette zone : ouest, sud, est, nord
const MM_CARTE_ZONE = [-11.5, 34.0, 24.0, 57.0];

// Pays de la carte : nom écrit sur la fiche d'un vin => code, longitude, latitude de ses vignes
const MM_PAYS_CARTE = [
    'france' => ['FR', 2.5, 46.6], 'italie' => ['IT', 11.2, 43.8], 'espagne' => ['ES', -3.5, 40.5], 'portugal' => ['PT', -8.0, 40.0], 'allemagne' => ['DE', 8.0, 49.8],
    'suisse' => ['CH', 7.5, 46.5], 'autriche' => ['AT', 16.2, 48.2], 'hongrie' => ['HU', 19.5, 47.0], 'slovenie' => ['SI', 15.0, 46.1], 'croatie' => ['HR', 16.0, 44.5],
    'luxembourg' => ['LU', 6.35, 49.6], 'belgique' => ['BE', 4.8, 50.6], 'royaumeuni' => ['GB', -0.5, 51.0], 'angleterre' => ['GB', -0.5, 51.0], 'republiquetcheque' => ['CZ', 16.6, 48.9], 'tchequie' => ['CZ', 16.6, 48.9],
    'slovaquie' => ['SK', 17.6, 48.4], 'roumanie' => ['RO', 23.5, 45.0], 'bulgarie' => ['BG', 23.6, 42.5], 'grece' => ['GR', 22.3, 38.8], 'macedoinedunord' => ['MK', 21.9, 41.5], 'serbie' => ['RS', 20.8, 44.2],
    'bosnieherzegovine' => ['BA', 17.7, 43.4], 'montenegro' => ['ME', 19.2, 42.4], 'albanie' => ['AL', 20.0, 41.0], 'malte' => ['MT', 14.4, 35.9], 'maroc' => ['MA', -5.5, 34.2], 'algerie' => ['DZ', 2.7, 36.3], 'tunisie' => ['TN', 10.4, 36.7],
];

// Régions, et appellations qui ne portent pas le nom d'une commune : longitude, latitude
const MM_VIGNOBLES = [
    // Régions de France
    'alsace' => [7.32, 48.15], 'beaujolais' => [4.62, 46.10], 'bordeaux' => [-0.45, 44.80], 'bourgogne' => [4.80, 47.00], 'champagne' => [3.96, 49.05], 'corse' => [9.10, 42.10], 'jura' => [5.65, 46.80],
    'languedoc' => [3.20, 43.50], 'languedocroussillon' => [3.00, 43.30], 'loire' => [0.40, 47.30], 'valleedelaloire' => [0.40, 47.30], 'valdeloire' => [0.40, 47.30], 'provence' => [6.10, 43.40], 'roussillon' => [2.75, 42.70],
    'savoie' => [6.02, 45.55], 'bugey' => [5.65, 45.85], 'sudouest' => [0.60, 44.10], 'rhone' => [4.85, 44.40], 'valleedurhone' => [4.85, 44.40], 'lorraine' => [5.90, 48.70], 'auvergne' => [3.20, 45.70],
    'cremantdalsace' => [7.32, 48.15],
    // Beaujolais et Bourgogne
    'beaujolaisvillages' => [4.65, 46.15], 'brouilly' => [4.64, 46.10], 'cotedebrouilly' => [4.67, 46.11], 'morgon' => [4.68, 46.16], 'moulinavent' => [4.72, 46.20], 'regnie' => [4.64, 46.14], 'saintamour' => [4.75, 46.24], 'julienas' => [4.71, 46.24],
    'bourgognealigote' => [4.75, 46.91], 'cremantdebourgogne' => [4.70, 46.80], 'coteauxbourguignons' => [4.70, 46.70], 'macon' => [4.80, 46.35], 'maconvillages' => [4.78, 46.38], 'petitchablis' => [3.80, 47.83], 'marsannay' => [4.99, 47.27],
    'montagny' => [4.66, 46.77], 'pouillyfuisse' => [4.74, 46.29], 'pouillyloche' => [4.77, 46.27], 'pouillyvinzelles' => [4.77, 46.27], 'saintveran' => [4.73, 46.26], 'cotedebeaune' => [4.82, 47.02], 'cotedebeaunevillages' => [4.80, 46.98], 'cotedenuits' => [4.95, 47.18], 'cotedenuitsvillages' => [4.95, 47.12],
    'hautescotesdebeaune' => [4.72, 47.00], 'hautescotesdenuits' => [4.87, 47.17], 'corton' => [4.86, 47.07], 'cortoncharlemagne' => [4.86, 47.07], 'closdevougeot' => [4.96, 47.17], 'echezeaux' => [4.96, 47.16], 'chambertin' => [4.97, 47.22], 'montrachet' => [4.74, 46.94], 'cotechalonnaise' => [4.70, 46.80], 'saintbris' => [3.65, 47.75],
    // Bordeaux
    'blaye' => [-0.62, 45.13], 'blayecotesdebordeaux' => [-0.62, 45.13], 'premierescotesdeblaye' => [-0.62, 45.13], 'cotesdebourg' => [-0.56, 45.04], 'bordeauxsuperieur' => [-0.30, 44.95], 'castilloncotesdebordeaux' => [-0.04, 44.85], 'cadillaccotesdebordeaux' => [-0.32, 44.64],
    'francscotesdebordeaux' => [-0.02, 44.95], 'cotesdebordeaux' => [-0.30, 44.80], 'cremantdebordeaux' => [-0.30, 44.80], 'entredeuxmers' => [-0.20, 44.75], 'canonfronsac' => [-0.28, 44.92], 'graves' => [-0.45, 44.62], 'medoc' => [-0.90, 45.30], 'hautmedoc' => [-0.75, 45.12], 'listracmedoc' => [-0.79, 45.07],
    'margaux' => [-0.67, 45.04], 'moulis' => [-0.77, 45.06], 'moulisenmedoc' => [-0.77, 45.06], 'pessacleognan' => [-0.62, 44.74], 'pomerol' => [-0.20, 44.93], 'saintemilion' => [-0.16, 44.89], 'saintjulien' => [-0.74, 45.16], 'lussacsaintemilion' => [-0.10, 44.95], 'montagnesaintemilion' => [-0.13, 44.93], 'puisseguinsaintemilion' => [-0.07, 44.92],
    // Champagne, Corse, Jura, Savoie
    'coteauxchampenois' => [3.96, 49.05], 'muscatducapcorse' => [9.40, 42.90], 'vindecorse' => [9.10, 42.10], 'iledebeaute' => [9.10, 42.10], 'cotesdujura' => [5.60, 46.75], 'cremantdujura' => [5.60, 46.75], 'macvindujura' => [5.60, 46.75], 'letoile' => [5.53, 46.72], 'vindesavoie' => [6.02, 45.55], 'roussettedesavoie' => [5.85, 45.75],
    // Languedoc et Roussillon
    'cabardes' => [2.35, 43.30], 'clairettedulanguedoc' => [3.40, 43.55], 'corbieres' => [2.70, 43.05], 'corbieresboutenac' => [2.72, 43.13], 'fitou' => [2.90, 42.90], 'laclape' => [3.10, 43.15], 'cremantdelimoux' => [2.22, 43.05], 'blanquettedelimoux' => [2.22, 43.05], 'malepere' => [2.20, 43.15], 'minervois' => [2.60, 43.30], 'minervoislaliviniere' => [2.64, 43.32],
    'muscatdefrontignan' => [3.75, 43.45], 'muscatdelunel' => [4.13, 43.68], 'picsaintloup' => [3.83, 43.78], 'picpouldepinet' => [3.51, 43.41], 'terrassesdularzac' => [3.50, 43.72], 'paysdoc' => [3.20, 43.50], 'coteauxdulanguedoc' => [3.40, 43.60],
    'banyuls' => [3.13, 42.48], 'cotesduroussillon' => [2.75, 42.65], 'cotesduroussillonvillages' => [2.65, 42.77], 'cotescatalanes' => [2.70, 42.72], 'muscatderivesaltes' => [2.87, 42.77],
    // Loire
    'anjou' => [-0.55, 47.40], 'anjouvillages' => [-0.55, 47.35], 'rosedanjou' => [-0.45, 47.30], 'cabernetdanjou' => [-0.45, 47.25], 'bonnezeaux' => [-0.50, 47.24], 'coteauxdulayon' => [-0.55, 47.26], 'coteauxdelaubance' => [-0.50, 47.35], 'quartsdechaume' => [-0.65, 47.28], 'cremantdeloire' => [0.00, 47.27], 'saumurchampigny' => [-0.02, 47.22],
    'muscadet' => [-1.40, 47.15], 'muscadetsevreetmaine' => [-1.40, 47.13], 'pouillyfume' => [2.96, 47.28], 'pouillysurloire' => [2.95, 47.28], 'touraine' => [1.10, 47.30], 'touraineamboise' => [0.98, 47.41], 'jasnieres' => [0.55, 47.75], 'coteauxduloir' => [0.45, 47.72], 'coteauxdugiennois' => [2.88, 47.55], 'fiefsvendeens' => [-1.45, 46.55], 'saintpourcain' => [3.29, 46.31], 'coteroannaise' => [3.95, 46.05], 'cotesduforez' => [4.05, 45.65],
    // Provence
    'coteauxdaixenprovence' => [5.35, 43.58], 'coteauxvaroisenprovence' => [6.05, 43.40], 'coteauxvarois' => [6.05, 43.40], 'cotesdeprovence' => [6.30, 43.42], 'cotesdeprovencesaintevictoire' => [5.70, 43.50], 'palette' => [5.50, 43.50], 'bellet' => [7.21, 43.75], 'lesbauxdeprovence' => [4.80, 43.74], 'mediterranee' => [5.80, 43.60], 'pierrevert' => [5.75, 43.81],
    // Sud-Ouest
    'buzet' => [0.30, 44.26], 'marcillac' => [2.46, 44.47], 'cotesdegascogne' => [0.10, 43.85], 'fronton' => [1.39, 43.84], 'irouleguy' => [-1.30, 43.17], 'pacherencduvicbilh' => [-0.05, 43.52], 'pecharmant' => [0.52, 44.88], 'cotesdebergerac' => [0.48, 44.85], 'cotesdeduras' => [0.18, 44.68], 'cotesdumarmandais' => [0.16, 44.50], 'saintmont' => [-0.15, 43.65], 'montravel' => [0.05, 44.85], 'cotesdutarn' => [1.90, 43.90], 'armagnac' => [0.20, 43.90], 'cognac' => [-0.33, 45.69],
    // Rhône
    'muscatdebeaumesdevenise' => [5.03, 44.12], 'clairettededie' => [5.30, 44.75], 'costieresdenimes' => [4.42, 43.75], 'coterotie' => [4.82, 45.49], 'cotesdurhone' => [4.85, 44.25], 'cotesdurhonevillages' => [4.95, 44.25], 'crozeshermitage' => [4.87, 45.08], 'hermitage' => [4.84, 45.08], 'luberon' => [5.35, 43.80], 'saintjoseph' => [4.79, 45.15], 'ventoux' => [5.20, 44.05], 'grignanlesadhemar' => [4.80, 44.42], 'cotesduvivarais' => [4.45, 44.35], 'chateaugrillet' => [4.75, 45.46], 'duchedusez' => [4.42, 44.01], 'ardeche' => [4.40, 44.60],
    // Italie
    'toscane' => [11.2, 43.4], 'chianti' => [11.25, 43.55], 'chianticlassico' => [11.30, 43.47], 'brunellodimontalcino' => [11.49, 43.06], 'rossodimontalcino' => [11.49, 43.06], 'vinonobiledimontepulciano' => [11.78, 43.09], 'bolgheri' => [10.61, 43.23], 'piemont' => [8.0, 44.8], 'barbaresco' => [8.08, 44.72], 'barolo' => [7.94, 44.61], 'langhe' => [8.0, 44.6], 'barberadasti' => [8.20, 44.85], 'barberadalba' => [8.03, 44.70],
    'venetie' => [11.4, 45.5], 'valpolicella' => [10.88, 45.53], 'amaronedellavalpolicella' => [10.88, 45.53], 'soave' => [11.25, 45.42], 'prosecco' => [12.2, 45.9], 'lombardie' => [9.9, 45.6], 'franciacorta' => [10.0, 45.6], 'sicile' => [14.0, 37.5], 'etna' => [15.0, 37.8], 'pouilles' => [17.2, 40.7], 'primitivodimanduria' => [17.63, 40.40], 'sardaigne' => [9.0, 40.1], 'abruzzes' => [14.0, 42.3], 'montepulcianodabruzzo' => [14.2, 42.3], 'campanie' => [14.8, 41.0], 'trentinhautadige' => [11.3, 46.4], 'ombrie' => [12.5, 42.9], 'frioul' => [13.4, 45.95], 'emilieromagne' => [11.0, 44.6], 'latium' => [12.7, 41.8], 'marches' => [13.2, 43.5],
    // Espagne et Portugal
    'rioja' => [-2.6, 42.45], 'riberadelduero' => [-3.9, 41.65], 'priorat' => [0.80, 41.20], 'catalogne' => [1.5, 41.5], 'penedes' => [1.7, 41.35], 'cava' => [1.8, 41.43], 'rueda' => [-4.95, 41.41], 'riasbaixas' => [-8.75, 42.4], 'galice' => [-8.0, 42.5], 'navarre' => [-1.7, 42.5], 'jerez' => [-6.13, 36.69], 'xeres' => [-6.13, 36.69], 'andalousie' => [-4.8, 37.3], 'toro' => [-5.39, 41.52], 'bierzo' => [-6.6, 42.6], 'jumilla' => [-1.33, 38.47], 'lamancha' => [-3.0, 39.3],
    'douro' => [-7.55, 41.17], 'porto' => [-7.75, 41.16], 'vinhoverde' => [-8.4, 41.6], 'alentejo' => [-7.8, 38.5], 'dao' => [-7.9, 40.55], 'bairrada' => [-8.45, 40.4],
    // Autres voisins
    'moselle' => [6.95, 49.90], 'mosel' => [6.95, 49.90], 'rheingau' => [8.0, 50.02], 'palatinat' => [8.15, 49.35], 'pfalz' => [8.15, 49.35], 'nahe' => [7.75, 49.82], 'baden' => [7.75, 48.1], 'valais' => [7.35, 46.22], 'vaud' => [6.75, 46.48], 'lavaux' => [6.75, 46.48], 'geneve' => [6.1, 46.2], 'wachau' => [15.45, 48.37], 'burgenland' => [16.6, 47.8], 'tokaj' => [21.4, 48.12], 'tokay' => [21.4, 48.12],
];

// Vignobles proposés pendant la saisie, en plus de MM_APPELLATIONS
const MM_VIGNOBLES_NOMS = [
    'Région viticole' => ['Auvergne', 'Bugey', 'Lorraine'],
    'Sud-Ouest' => ['Armagnac', 'Cognac', 'Côtes de Bergerac', 'Côtes de Duras', 'Côtes du Marmandais', 'Côtes du Tarn', 'Montravel', 'Saint-Mont'],
    'Languedoc' => ['Malepère', 'Pays d\'Oc'], 'Roussillon' => ['Côtes catalanes'], 'Provence' => ['Méditerranée', 'Pierrevert'],
    'Vallée du Rhône' => ['Ardèche', 'Duché d\'Uzès', 'Grignan-les-Adhémar'], 'Bourgogne' => ['Côte chalonnaise', 'Côte de Beaune', 'Côte de Nuits', 'Mâcon'],
    'Loire' => ['Coteaux du Giennois', 'Coteaux du Loir', 'Côte roannaise', 'Côtes du Forez', 'Fiefs vendéens', 'Jasnières', 'Saint-Pourçain'],
    'Italie' => ['Abruzzes', 'Barbaresco', 'Barolo', 'Bolgheri', 'Brunello di Montalcino', 'Campanie', 'Chianti', 'Chianti Classico', 'Émilie-Romagne', 'Etna', 'Franciacorta', 'Frioul', 'Langhe', 'Latium', 'Lombardie', 'Marches', 'Ombrie', 'Piémont', 'Pouilles', 'Prosecco', 'Sardaigne', 'Sicile', 'Soave', 'Toscane', 'Trentin-Haut-Adige', 'Valpolicella', 'Vénétie'],
    'Espagne' => ['Andalousie', 'Bierzo', 'Catalogne', 'Galice', 'Jumilla', 'La Mancha', 'Navarre', 'Penedès', 'Priorat', 'Rías Baixas', 'Ribera del Duero', 'Rioja', 'Rueda', 'Toro', 'Xérès'],
    'Portugal' => ['Alentejo', 'Bairrada', 'Dão', 'Douro', 'Porto', 'Vinho verde'], 'Allemagne' => ['Moselle', 'Nahe', 'Palatinat', 'Rheingau'],
    'Suisse' => ['Lavaux', 'Valais', 'Vaud'], 'Autriche' => ['Burgenland', 'Wachau'], 'Hongrie' => ['Tokaj'],
];

/** Nom sans accents, espaces ni tirets, comme les clés de lieux.tsv. */
function lieu_cle(string $nom): string
{
    static $lettres = null;
    $lettres ??= array_combine(
        mb_str_split('àâäáãåçéèêëíìîïñóòôöõúùûüýÿčćšśžźżřěůőűțţșşăęąłđ'),
        str_split('aaaaaaceeeeiiiinooooouuuuyyccsszzzreuouttssaeald'));
    return preg_replace('/[^a-z0-9]+/', '', strtr(mb_strtolower($nom), $lettres + ['œ' => 'oe', 'æ' => 'ae', 'ß' => 'ss'])) ?? '';
}

/** Parcourt lieux.tsv, du plus peuplé au moins peuplé : [clé, pays, nom, codes postaux, lon, lat, habitants]. */
function lieux_lire(): Generator
{
    $f = fopen(MM_LIEUX_FICHIER, 'r');
    while (($l = fgets($f)) !== false) {
        yield explode("\t", rtrim($l, "\n"));
    }
    fclose($f);
}

/** Les villes d'au moins $habitants, pour le premier affichage de la carte : [nom, lon, lat, habitants]. */
function lieux_grands(int $habitants): array
{
    $r = [];
    foreach (lieux_lire() as $l) {
        if ((int) $l[6] < $habitants) {
            break;
        }
        $r[] = [$l[2], (float) $l[4], (float) $l[5], (int) $l[6]];
    }
    return $r;
}

/** Toutes les villes et tous les villages du carré de 2 degrés dont ($lon, $lat) est le coin sud-ouest. */
function lieux_carre(int $lon, int $lat): array
{
    $r = [];
    foreach (lieux_lire() as $l) {
        if ((int) $l[6] < 0) {
            break; // les anciennes communes, à la fin, servent seulement à trouver un lieu
        }
        [$x, $y] = [(float) $l[4], (float) $l[5]];
        if ($x >= $lon && $x < $lon + 2 && $y >= $lat && $y < $lat + 2) {
            $r[] = [$l[2], $x, $y, (int) $l[6]];
        }
    }
    return $r;
}

/** Lieux proposés pendant la saisie : [nom, précision, lon, lat]. Un nom exact passe avant, puis les plus peuplés. */
function lieux_proposer(string $texte, int $max = 8): array
{
    $cle = lieu_cle(preg_replace('/\b\d{5}\b/', '', $texte) ?? '');
    $cp = preg_match('/\b\d{5}\b/', $texte, $m) ? $m[0] : '';
    if (strlen($cle) < 2 && $cp === '') {
        return [];
    }
    $pays = [];
    foreach (MM_PAYS_CARTE as $nom => [$code]) {
        $pays[$code] ??= ucfirst($nom);
    }
    $pays = ['GB' => 'Royaume-Uni', 'CZ' => 'Tchéquie', 'SI' => 'Slovénie', 'GR' => 'Grèce', 'DZ' => 'Algérie', 'MK' => 'Macédoine du Nord', 'BA' => 'Bosnie-Herzégovine', 'ME' => 'Monténégro'] + $pays;
    $noms = [];
    foreach (MM_APPELLATIONS as $region => $liste) {
        foreach ([$region, ...$liste] as $a) {
            $noms[lieu_cle($a)] ??= [$a, $a === $region ? 'Région viticole' : $region];
        }
    }
    foreach (MM_VIGNOBLES_NOMS as $ou => $liste) {
        foreach ($liste as $a) {
            $noms[lieu_cle($a)] ??= [$a, $ou];
        }
    }
    $exacts = $connus = $debuts = [];
    if ($cp === '') {
        foreach (MM_VIGNOBLES as $k => [$lon, $lat]) {
            if (str_starts_with($k, $cle) && isset($noms[$k])) {
                ${$k === $cle ? 'exacts' : 'connus'}[] = [...$noms[$k], $lon, $lat];
            }
        }
    }
    foreach (lieux_lire() as $l) {
        if ($cp !== '' ? !str_contains($l[3], $cp) || !str_starts_with($l[0], $cle) : !str_starts_with($l[0], $cle)) {
            continue;
        }
        $x = [$l[2], $l[1] === 'FR' ? ($l[3] === '' ? 'Ancienne commune' : substr($l[3], 0, 5)) : ($pays[$l[1]] ?? $l[1]), (float) $l[4], (float) $l[5]];
        if ($l[0] === $cle) {
            $exacts[] = $x;
        } elseif (isset($noms[$l[0]]) && !isset(MM_VIGNOBLES[$l[0]])) {
            $connus[] = $x; // la commune d'une appellation, même petite
        } elseif (count($debuts) < $max) {
            $debuts[] = $x;
        }
    }
    return array_slice([...$exacts, ...array_slice($connus, 0, $max - 2), ...$debuts], 0, $max);
}

/** Distance approchée entre deux points, en degrés de latitude (1 = 111 km). */
function lieux_distance(array $a, array $b): float
{
    return hypot(($a[0] - $b[0]) * cos(deg2rad(($a[1] + $b[1]) / 2)), $a[1] - $b[1]);
}

/**
 * Trouve plusieurs lieux en une seule lecture du fichier.
 * $demandes : numéro => ['cles' => [clés], 'pays' => code, 'cp' => code postal ou '', 'pres' => [lon, lat] ou null, 'max' => distance maximale de « pres »].
 * Renvoie numéro => [nom, lon, lat]. Entre deux communes du même nom : le bon code postal, sinon la plus proche de « pres », sinon la plus peuplée.
 */
function lieux_trouver(array $demandes): array
{
    $par = [];
    foreach ($demandes as $n => $d) {
        foreach ($d['cles'] as $c) {
            $par[$c][] = $n;
        }
    }
    unset($par['']);
    if (!$par) {
        return [];
    }
    $r = $score = [];
    foreach (lieux_lire() as $l) {
        foreach ($par[$l[0]] ?? [] as $n) {
            $d = $demandes[$n];
            if ($d['pays'] !== $l[1]) {
                continue;
            }
            $la = [(float) $l[4], (float) $l[5]];
            $loin = $d['pres'] ? lieux_distance($la, $d['pres']) : 0.0;
            $cp = $d['cp'] !== '' && str_contains($l[3], $d['cp']);
            if (!$cp && $loin > $d['max']) {
                continue;
            }
            $s = ($cp ? 0 : 1000) + $loin;
            if (!isset($score[$n]) || $s < $score[$n]) {
                $score[$n] = $s;
                $r[$n] = [$l[2], ...$la];
            }
        }
    }
    return $r;
}

/** Point connu d'une appellation ou d'une région, ou null. « Saint-Émilion grand cru » vaut « Saint-Émilion ». */
function vignoble_point(string $nom): ?array
{
    return MM_VIGNOBLES[lieu_cle($nom)] ?? MM_VIGNOBLES[lieu_cle(appellation_simple($nom))] ?? null;
}

function appellation_simple(string $nom): string
{
    return trim(preg_replace('/\s+(grand|premier|1er)s?\s+crus?.*$|\s+(aoc|aop|igp|doc|docg|do)$/iu', '', $nom) ?? $nom);
}

/**
 * Rue, code postal et ville d'un contact, ou null sans ville. Le code postal peut être écrit avec la ville
 * (« 07460 Beaulieu »), ou tout au bout de l'adresse (« 12 chemin des Vignes, 84190 Gigondas »).
 */
function contact_postal(array $c): ?array
{
    $rue = $c['adresse'];
    $cp = '';
    $ville = $c['ville'];
    if (preg_match('/^(.*?)[\s,;-]*\b(\d{5})\s+([^,;\d]+)/u', $rue, $m)) {
        [$rue, $cp] = [$m[1], $m[2]];
        $ville = $ville === '' ? $m[3] : $ville;
    }
    if (preg_match('/\b\d{4,5}\b/', $ville, $m)) {
        $cp = $m[0];
        $ville = str_replace($m[0], '', $ville);
    }
    $ville = trim(preg_replace('/\bcedex\b.*$/iu', '', $ville) ?? $ville, " ,;()-\t");
    return $ville === '' ? null : ['rue' => trim($rue, " ,;-\t"), 'cp' => $cp, 'ville' => $ville];
}

/**
 * Point d'une adresse française : [lon, lat], false si l'IGN ne la connaît pas, null si le service ne répond pas.
 * Seule l'adresse lui est envoyée : ni le nom du contact, ni les vins.
 */
function adresse_situer(string $texte, string $cp, float $delai): array|false|null
{
    if (!function_exists('curl_init')) {
        return null;
    }
    $c = curl_init(MM_ADRESSES_API . '?' . http_build_query(['q' => mb_substr($texte, 0, 200), 'limit' => 1] + ($cp === '' ? [] : ['postcode' => $cp])));
    curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_TIMEOUT_MS => (int) ($delai * 1000), CURLOPT_USERAGENT => 'MiamMiam']);
    $corps = curl_exec($c);
    $code = (int) curl_getinfo($c, CURLINFO_RESPONSE_CODE);
    if ($code === 400) {
        return false; // adresse que le service ne sait pas lire
    }
    $r = $code === 200 ? json_decode((string) $corps, true) : null;
    if (!is_array($r['features'] ?? null)) {
        return null;
    }
    $p = $r['features'][0]['properties'] ?? [];
    [$lon, $lat] = ($r['features'][0]['geometry']['coordinates'] ?? []) + [null, null];
    // Un score bas est une autre rue, qui ressemble ; une commune entière n'apprend rien de plus que lieux.tsv
    $bon = in_array($p['type'] ?? '', ['housenumber', 'street', 'locality'], true) && ($p['score'] ?? 0) >= 0.6 && is_numeric($lon) && is_numeric($lat);
    return $bon ? [(float) $lon, (float) $lat] : false;
}

/**
 * Cherche le point des adresses de vignerons nouvelles ou changées, et le garde dans la base.
 * Quelques secondes au plus : le reste attend la prochaine visite. Renvoie $contacts, à jour.
 */
function vignerons_situer(array $contacts, float $secondes = 4.0): array
{
    $fin = microtime(true) + $secondes;
    foreach ($contacts as &$c) {
        $p = $c['type'] === 'vigneron' ? contact_postal($c) : null;
        $texte = $p && $p['rue'] !== '' ? trim("{$p['rue']} {$p['cp']} {$p['ville']}") : '';
        if ($texte === $c['situe']) {
            continue;
        }
        [$c['lon'], $c['lat']] = [null, null]; // l'ancienne adresse ne vaut plus
        $point = false;
        if ($texte !== '') {
            $reste = $fin - microtime(true);
            $point = $reste > 0.2 ? adresse_situer($texte, $p['cp'], min(3.0, $reste)) : null;
            if ($point === null) {
                $fin = 0; // le service ne répond pas : on réessaiera plus tard
                continue;
            }
        }
        [$c['lon'], $c['lat']] = $point ?: [null, null];
        $c['situe'] = $texte;
        bdd()->prepare('UPDATE ' . table('vins_contacts') . ' SET situe = ?, lon = ?, lat = ? WHERE id = ?')->execute([$texte, $c['lon'], $c['lat'], $c['id']]);
    }
    return $contacts;
}

/**
 * D'où viennent ces vins (cave_vins()) ? Dans l'ordre : le lieu choisi à la main, l'adresse puis la ville du vigneron,
 * l'appellation, la région, le pays (sauf la France, trop vague).
 * Le vigneron est le contact qui porte le nom du domaine, sinon celui qui a vendu le vin.
 * Renvoie id du vin => ['nom', 'lon', 'lat', 'par' => main|adresse|vigneron|appellation|region|pays] ; 'lon' null : hors de la carte. Un vin sans lieu est absent.
 * $achats : contact_achats() ; $contacts : vignerons_situer(cave_contacts()).
 */
function vins_lieux(array $vins, array $achats, array $contacts): array
{
    $contacts = array_filter(array_column($contacts, null, 'id'), fn($c) => $c['type'] === 'vigneron' && contact_postal($c));
    $vigneron = $parNom = [];
    foreach ($contacts as $c) {
        $parNom[lieu_cle($c['nom'])] = $c;
    }
    foreach ($vins as $v) {
        if ($c = $parNom[lieu_cle($v['domaine'])] ?? null) {
            $vigneron[$v['id']] = $c;
        }
    }
    foreach ($achats as $a) { // du plus récent au plus ancien
        $c = $contacts[$a['contact_id']] ?? null;
        if ($c) {
            $vigneron[$a['vin_id']] ??= $c;
        }
    }
    // Un lieu choisi à la main vaut aussi pour les autres millésimes
    $identite = fn(array $v) => lieu_cle($v['domaine']) . '|' . lieu_cle($v['cuvee']) . '|' . lieu_cle($v['appellation']) . '|' . $v['couleur'];
    $choisis = [];
    foreach ($vins as $v) {
        if ($v['lieu'] !== '') {
            $choisis[$identite($v)] = $v;
        }
    }

    $r = $demandes = [];
    foreach ($vins as $v) {
        $m = $v['lieu'] !== '' ? $v : ($choisis[$identite($v)] ?? null);
        if ($m) {
            $r[$v['id']] = ['nom' => $m['lieu'], 'lon' => (float) $m['lon'], 'lat' => (float) $m['lat'], 'par' => 'main'];
            continue;
        }
        $pays = MM_PAYS_CARTE[lieu_cle($v['pays'] === '' ? 'France' : $v['pays'])] ?? null;
        $region = vignoble_point($v['region']);
        $app = vignoble_point($v['appellation']);
        if ($c = $vigneron[$v['id']] ?? null) {
            $ad = contact_postal($c);
            $demandes['v' . $v['id']] = ['cles' => [lieu_cle($ad['ville'])], 'pays' => $pays[0] ?? '', 'cp' => $ad['cp'], 'pres' => $app ?? $region, 'max' => 99];
        }
        if (!$app && $v['appellation'] !== '' && $pays) {
            $demandes['a' . $v['id']] = ['cles' => array_unique([lieu_cle($v['appellation']), lieu_cle(appellation_simple($v['appellation']))]), 'pays' => $pays[0], 'cp' => '', 'pres' => $region, 'max' => 2];
        }
    }
    $trouves = lieux_trouver($demandes);
    foreach ($vins as $v) {
        $id = $v['id'];
        if (isset($r[$id])) {
            continue;
        }
        $code = lieu_cle($v['pays'] === '' ? 'France' : $v['pays']);
        $pays = MM_PAYS_CARTE[$code] ?? null;
        $ici = fn(string $nom, array $p, string $par) => ['nom' => $nom, 'lon' => $p[0], 'lat' => $p[1], 'par' => $par];
        // L'adresse exacte, si elle est bien du côté de la ville : une rue du même nom existe parfois ailleurs
        $c = $vigneron[$id] ?? null;
        $ville = isset($trouves["v$id"]) ? array_slice($trouves["v$id"], 1) : null;
        $adresse = $c && $code === 'france' && $c['lon'] !== null ? [(float) $c['lon'], (float) $c['lat']] : null;
        if ($adresse && ($ville ? lieux_distance($adresse, $ville) < 0.3 : contact_postal($c)['cp'] !== '')) {
            $r[$id] = $ici($ville ? $trouves["v$id"][0] : contact_postal($c)['ville'], $adresse, 'adresse') + ['chez' => $c['nom']];
            continue;
        }
        $r[$id] = match (true) {
            isset($trouves["v$id"]) => $ici($trouves["v$id"][0], array_slice($trouves["v$id"], 1), 'vigneron'),
            !$pays => ['nom' => $v['region'] ?: ($v['appellation'] ?: $v['pays']), 'lon' => null, 'lat' => null, 'par' => 'pays'],
            ($p = vignoble_point($v['appellation'])) !== null => $ici(appellation_simple($v['appellation']), $p, 'appellation'),
            isset($trouves["a$id"]) => $ici(appellation_simple($v['appellation']), array_slice($trouves["a$id"], 1), 'appellation'),
            ($p = vignoble_point($v['region'])) !== null => $ici($v['region'], $p, 'region'),
            $code !== 'france' => $ici($v['pays'], array_slice($pays, 1), 'pays'),
            default => null,
        };
    }
    return array_filter($r);
}

/** Enregistre le lieu choisi à la main pour un vin ; $lieu vide : MiamMiam le cherche de nouveau tout seul. */
function vin_lieu_enregistrer(array $vin, string $lieu, mixed $lon, mixed $lat): void
{
    $lieu = mb_substr(trim(preg_replace('/\s+/u', ' ', $lieu) ?? ''), 0, 100);
    [$ouest, $sud, $est, $nord] = MM_CARTE_ZONE;
    if ($lieu !== '' && !(is_numeric($lon) && is_numeric($lat) && $lon >= $ouest && $lon <= $est && $lat >= $sud && $lat <= $nord)) {
        throw new RuntimeException('Choisis un lieu dans la liste proposée.');
    }
    // Les autres millésimes du même vin suivent
    bdd()->prepare('UPDATE ' . table('vins') . ' SET lieu = ?, lon = ?, lat = ? WHERE foyer_id = ? AND domaine = ? AND cuvee = ? AND appellation = ? AND couleur = ?')
        ->execute([$lieu, $lieu === '' ? null : $lon, $lieu === '' ? null : $lat, $vin['foyer_id'], $vin['domaine'], $vin['cuvee'], $vin['appellation'], $vin['couleur']]);
}

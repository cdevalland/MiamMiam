<?php
/*
 * Outil du connecteur IA pour les courses : lire ce qui reste à prendre dans une liste du foyer.
 * Lecture seule : rien n'est ajouté, coché ni supprimé depuis l'IA.
 */

declare(strict_types=1);

function outils_courses(): array
{
    return [
        [
            'name'        => 'lire_courses',
            'title'       => 'Lire la liste de courses',
            'description' => 'Donne les articles qui restent à prendre dans une liste de courses du foyer, avec leur quantité totale '
                . 'et les recettes pour lesquelles ils sont prévus. Donne aussi le nom des autres listes. Ne change rien.',
            'inputSchema' => [
                'type'       => 'object',
                'properties' => ['liste' => ['type' => 'string',
                    'description' => 'Nom de la liste, exemple : « Camping ». Sans nom : la liste principale du foyer.']],
            ],
            'annotations' => ['readOnlyHint' => true, 'openWorldHint' => false],
        ],
    ];
}

/** Quantité lisible : « 2,5 l », « 3 boîtes ». Mêmes règles que quantiteTxt() (assets/js/courses-commun.js), sauf « 1,5 » au lieu de « 1 ½ ». */
function course_quantite_txt(float $q, string $u): string
{
    $nb = fn(float $v, int $d = 2) => str_replace('.', ',', (string) round($v, $d));
    if ($u === 'g') {
        return $q >= 1000 ? $nb($q / 1000) . ' kg' : $nb($q, 0) . ' g';
    }
    if ($u === 'ml') {
        return $q >= 1000 ? $nb($q / 1000) . ' l' : ($q < 10 ? $nb($q, 0) . ' ml' : $nb($q / 10, 1) . ' cl');
    }
    if (preg_match('/^(c\. à|verre|tasse|bol|pincée)/u', $u)) { // unités qu'on peut couper ; le reste s'achète entier
        $q = max(0.25, round($q * 4) / 4);
    } else {
        $q = ceil($q - 0.01);
    }
    if ($u === '') {
        return $nb($q);
    }
    return $nb($q) . ' ' . ($q >= 2 && !str_starts_with($u, 'c. à') ? $u . (str_ends_with($u, 'eau') ? 'x' : 's') : $u);
}

/** Total de plusieurs lignes : « 2,5 l », ou « 200 g + 1 boîte » si les unités ne s'additionnent pas. */
function course_total(array $lignes): string
{
    $facteurs = ['kg' => ['g', 1000], 'g' => ['g', 1], 'mg' => ['g', 0.001],
        'l' => ['ml', 1000], 'dl' => ['ml', 100], 'cl' => ['ml', 10], 'ml' => ['ml', 1]];
    $sommes = [];
    foreach ($lignes as $l) {
        if ($l['q'] !== null) {
            [$u, $f] = $facteurs[$l['u']] ?? [$l['u'], 1];
            $sommes[$u] = ($sommes[$u] ?? 0) + $l['q'] * $f;
        }
    }
    return implode(' + ', array_map(fn($u, $q) => course_quantite_txt((float) $q, (string) $u), array_keys($sommes), $sommes));
}

function outil_lire_courses(array $a, array $moi): string
{
    if (!schema_a_jour()) {
        throw new RuntimeException('La base de MiamMiam attend une mise à jour : un administrateur doit ouvrir la page Installation.');
    }
    $etat = courses_etat($moi);
    // Articles à prendre, liste par liste, regroupés comme sur la page Courses
    $articles = [];
    $pris = [];
    foreach ($etat['lignes'] as $l) {
        if ($l['p']) {
            $pris[$l['l']][article_cle($l['n'])] = true;
        } else {
            $articles[$l['l']][article_cle($l['n'])][] = $l;
        }
    }

    $liste = $etat['listes'][0]; // la principale
    $demande = is_string($a['liste'] ?? null) ? nom_serre($a['liste']) : '';
    if ($demande !== '') {
        $trouvees = array_values(array_filter($etat['listes'], fn($l) => nom_serre($l['nom']) === $demande));
        if (!$trouvees) {
            throw new RuntimeException('Cette liste n\'existe pas. Listes du foyer : ' . implode(', ', array_column($etat['listes'], 'nom')) . '.');
        }
        $liste = $trouvees[0];
    }

    $propre = fn(string $s) => trim((string) preg_replace('/\s+/u', ' ', $s));
    $compte = fn(int $n) => $n . ' article' . ($n > 1 ? 's' : '');
    $r = [];
    foreach ($articles[$liste['id']] ?? [] as $lignes) {
        $total = course_total($lignes);
        $recettes = array_unique(array_filter(array_map(fn($l) => $propre((string) $l['r']), $lignes)));
        $r[] = '- ' . $propre($lignes[0]['n']) . ($total === '' ? '' : " : $total")
            . ($recettes ? ' (pour : ' . implode(', ', $recettes) . ')' : '');
    }
    $n = count($r);
    $texte = "Liste « {$liste['nom']} » : " . ($n ? $compte($n) . " à prendre.\n" . implode("\n", $r) : 'rien à prendre.');
    if ($nbPris = count($pris[$liste['id']] ?? [])) {
        $texte .= "\nDéjà cochés, à ne pas racheter : " . $compte($nbPris) . '.';
    }
    $autres = array_map(fn($l) => "{$l['nom']} (" . $compte(count($articles[$l['id']] ?? [])) . ' à prendre)',
        array_filter($etat['listes'], fn($l) => $l['id'] !== $liste['id']));
    return $texte . ($autres ? "\nAutres listes du foyer : " . implode(', ', $autres) . '.' : '') . "\nPage Courses : " . url_site() . 'courses.php';
}

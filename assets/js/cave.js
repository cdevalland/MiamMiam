// MiamMiam — page Cave : recherche, pop-up Filtrer, options d'affichage, tuiles.
//
// Règle du filtre : tout est éteint au départ. Dans un groupe, les bulles allumées
// s'additionnent (OU) ; d'un groupe à l'autre, elles se combinent (ET).

(() => {
  const { el, pluriel, ETATS, etat, bulle, ouvrir } = window.mmCave;
  const D = JSON.parse(document.getElementById('donnees-cave').textContent);
  const $ = (id) => document.getElementById(id);
  const norm = (s) => String(s).toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');
  const parNom = (a, b) => a.localeCompare(b, 'fr', { sensitivity: 'base' });

  const V = D.vins.map((v) => ({ ...v, couleur: D.couleurs[v.c].nom, etat: etat(v.stock, v.de, v.a, D.an),
    cherche: norm([v.titre, v.cuvee, v.app, v.region, v.pays, D.couleurs[v.c].nom, v.m || '', v.cep, v.pl, v.ar].join(' ')) }));

  /* ---------- Filtre ---------- */

  // val : les bulles du groupe auxquelles un vin répond ; ordre : ordre des bulles (sinon alphabétique)
  const icone = (n) => 'assets/icones/couleur/' + n + '.svg';
  const SANS = 'Sans millésime';
  const GROUPES = [
    { cle: 'c', nom: 'Couleur', icone: 'assets/icones/3d/cave.webp', val: (v) => [v.couleur], ordre: Object.values(D.couleurs).map((c) => c.nom) },
    { cle: 'r', nom: 'Région', icone: icone('feuille'), val: (v) => [v.region || 'Non précisée'] },
    { cle: 'app', nom: 'Appellation', icone: icone('etiquette'), val: (v) => [v.app || 'Non précisée'] },
    { cle: 'm', nom: 'Millésime', icone: icone('saison'), val: (v) => [v.m ? String(v.m) : SANS] },
    { cle: 'e', nom: 'Quand le boire', icone: icone('minuteur'), val: (v) => (v.stock > 0 ? [v.etat || 'Non précisé'] : []), ordre: ['À boire vite', 'À boire', 'À garder', 'Non précisé'] },
    { cle: 'n', nom: 'Ma note', icone: icone('etoile'), ordre: ['5 étoiles', '4 et plus', '3 et plus', 'Pas encore noté'],
      val: (v) => (v.note == null ? ['Pas encore noté'] : [v.note >= 5 && '5 étoiles', v.note >= 4 && '4 et plus', v.note >= 3 && '3 et plus'].filter(Boolean)) },
  ];
  const PASTILLES = Object.fromEntries(Object.values(D.couleurs).map((c) => [c.nom, c.pastille]));

  // Recherche et filtre sont gardés le temps de la visite : on les retrouve en revenant d'une fiche
  const vierge = () => ({ q: '', f: {}, favoris: false, epuises: false });
  let F = vierge();
  try { F = { ...F, ...JSON.parse(sessionStorage.getItem('mm-cave') || '{}') }; } catch (e) { /* mémoire du navigateur refusée */ }
  const choisis = (cle) => F.f[cle] || [];
  const basculer = (cle, x) => { const l = choisis(cle); F.f[cle] = l.includes(x) ? l.filter((y) => y !== x) : [...l, x]; rendre(); };

  const passe = (v, sauf, avecEpuises = F.epuises) => {
    if (!avecEpuises && v.stock <= 0) return false;
    if (F.favoris && !v.fav) return false;
    if (!norm(F.q).split(/\s+/).every((mot) => v.cherche.includes(mot))) return false;
    return GROUPES.every((g) => g.cle === sauf || !choisis(g.cle).length || g.val(v).some((x) => choisis(g.cle).includes(x)));
  };

  /* ---------- Tuiles ---------- */

  const TRIS = {
    boire: ['À boire en premier', (a, b) => (a.a || 9999) - (b.a || 9999)],
    nom: ['Domaine', () => 0],
    mil: ['Millésime', (a, b) => (a.m || 9999) - (b.m || 9999)],
    nb: ['Nombre de bouteilles', (a, b) => b.stock - a.stock],
  };
  const aff = { disp: 'tuiles', tri: 'boire', ...(D.affichage || {}) };
  if (!TRIS[aff.tri]) aff.tri = 'boire';

  // Même dessin que bouteille_svg() dans inc/cave.php ; seules des valeurs fixes et l'année y entrent
  const bouteille = (v) => {
    const c = D.couleurs[v.c];
    const n = document.createElement('span');
    n.innerHTML = `<svg class="bouteille" viewBox="0 0 60 180" aria-hidden="true"><path d="M23 6h14v44c0 14 15 18 15 38v92H8V88c0-20 15-24 15-38z" fill="${c.verre}"/><rect x="21" y="4" width="18" height="26" rx="3" fill="${c.capsule}"/><rect x="8" y="100" width="44" height="50" fill="#fffaf2"/><rect x="15" y="109" width="30" height="4" rx="2" fill="${c.capsule}"/><text x="30" y="133" text-anchor="middle" font-size="14" font-weight="700" fill="#2a1d17">${Number(v.m) || ''}</text><path d="M14 90v82" stroke="#fff" stroke-opacity=".28" stroke-width="3" stroke-linecap="round"/></svg>`;
    return n.firstChild;
  };

  const tuile = (v) => el('a', { class: 'tuile-recette tuile-vin' + (v.stock > 0 ? '' : ' tuile-vin--epuise'), href: 'vin.php?id=' + v.id },
    el('span', { class: 'tuile-recette__img', style: 'background:' + D.couleurs[v.c].fond },
      v.photo ? el('img', { class: 'photo-pleine', src: v.photo, alt: '', loading: 'lazy' }) : bouteille(v)),
    el('span', { class: 'tuile-vin__nb', 'aria-label': pluriel(v.stock, 'bouteille') }, '× ' + v.stock),
    el('span', { class: 'tuile-recette__texte' },
      el('strong', {}, v.titre),
      v.cuvee ? el('span', { class: 'tuile-vin__cuvee' }, v.cuvee) : null,
      el('span', { class: 'petit' }, [v.app, v.m || 'sans millésime', v.cl !== 75 ? String(v.cl).replace('.', ',') + ' cl' : ''].filter(Boolean).join(' · ')),
      el('span', { class: 'tuile-recette__libs' },
        el('span', { class: 'lib lib--vin', style: 'background:' + D.couleurs[v.c].fond }, v.couleur),
        v.etat ? el('span', { class: 'lib lib--vin', style: 'background:' + ETATS[v.etat] }, v.etat) : null),
      v.note || v.fav ? el('span', { class: 'etoiles', 'aria-label': [v.note && 'Ma note : ' + v.note + ' sur 5', v.fav && 'favori'].filter(Boolean).join(', ') },
        '★'.repeat(v.note || 0), v.fav ? el('span', { class: 'coeur' }, (v.note ? ' ' : '') + '♥') : null) : null));

  const puce = (nom, oter) => el('span', { class: 'puce puce--vin' }, nom, el('button', { type: 'button', 'aria-label': 'Retirer : ' + nom, onclick: oter }, '×'));
  const toutEffacer = () => { F = vierge(); $('recherche').value = ''; rendre(); };

  const rendre = () => {
    try { sessionStorage.setItem('mm-cave', JSON.stringify(F)); } catch (e) { /* tant pis */ }
    const vus = V.filter((v) => passe(v)).sort((a, b) => TRIS[aff.tri][1](a, b) || parNom(a.titre, b.titre) || (a.m || 9999) - (b.m || 9999));
    $('grille').classList.toggle('grille-recettes--liste', aff.disp === 'liste');
    $('grille').replaceChildren(...vus.map(tuile));

    const puces = [];
    for (const g of GROUPES) for (const x of choisis(g.cle)) puces.push(puce(x, () => basculer(g.cle, x)));
    if (F.favoris) puces.push(puce('Mes favoris', () => { F.favoris = false; rendre(); }));
    if (F.epuises) puces.push(puce('Avec les épuisés', () => { F.epuises = false; rendre(); }));
    $('badge-filtre').hidden = !puces.length;
    $('badge-filtre').textContent = puces.length || '';
    if (puces.length) puces.push(el('button', { type: 'button', class: 'mini', onclick: toutEffacer }, 'Tout effacer'));
    const nb = vus.reduce((t, v) => t + v.stock, 0);
    $('puces').replaceChildren(el('strong', { class: 'puces__nb' }, pluriel(nb, 'bouteille') + ' · ' + pluriel(vus.length, 'vin')), ...puces);

    $('vide').hidden = vus.length > 0;
    if (!vus.length) {
      const caches = V.filter((v) => passe(v, null, true)).length; // seulement des vins épuisés
      const [titre, texte, bouton, faire] = !V.length
        ? ['La cave est vide', 'Ajoute ton premier vin : la couleur et le domaine suffisent.', 'Ajouter un vin', () => ouvrir('plus')]
        : caches
          ? ['Plus de bouteille', pluriel(caches, 'vin') + (caches > 1 ? ' épuisés correspondent' : ' épuisé correspond') + ' à ta demande.', 'Montrer les vins épuisés', () => { F.epuises = true; rendre(); }]
          : ['Aucun vin ne correspond', 'Éteins une bulle du filtre, ou efface la recherche.', 'Tout effacer', toutEffacer];
      $('vide-titre').textContent = titre;
      $('vide-texte').textContent = texte;
      $('vide-bouton').textContent = bouton;
      $('vide-bouton').onclick = faire;
    }
    if (!$('filtre').hidden) rendreFiltre(vus.length);
  };

  /* ---------- Pop-up Filtrer : chaque bulle agit tout de suite sur la liste ---------- */

  const rendreFiltre = (nbVus) => {
    const blocs = GROUPES.map((g) => {
      const nb = {};
      for (const v of V) if (passe(v, g.cle)) for (const x of g.val(v)) nb[x] = (nb[x] || 0) + 1;
      const noms = (g.ordre || [...new Set(V.flatMap(g.val))].sort(parNom)).filter((x) => nb[x] || choisis(g.cle).includes(x));
      if (!noms.length) return null;
      return el('section', { class: 'filtre-groupe' },
        el('div', { class: 'filtre-groupe__tete filtre-groupe__tete--vin' },
          el('img', { src: g.icone, alt: '', width: 28, height: 28 }), el('h3', {}, g.nom),
          choisis(g.cle).length ? el('button', { type: 'button', class: 'mini', 'aria-label': 'Effacer : ' + g.nom, onclick: () => { F.f[g.cle] = []; rendre(); } }, 'Effacer') : null),
        el('div', { class: 'bulles' }, noms.map((x) => bulle(x, choisis(g.cle).includes(x), () => basculer(g.cle, x),
          g.cle === 'c' ? el('span', { class: 'pastille-vin', style: 'background:' + PASTILLES[x] }) : null, el('span', { class: 'bulle__nb' }, '(' + (nb[x] || 0) + ')')))));
    });
    // Garder la bulle touchée au clavier, malgré le nouveau dessin
    const actifs = Array.from($('filtre-groupes').querySelectorAll('button'));
    const rang = actifs.indexOf(document.activeElement);
    const nom = rang >= 0 ? actifs[rang].textContent.replace(/[✓\d()]/g, '') : '';
    $('filtre-groupes').replaceChildren(...blocs.filter(Boolean), el('div', { class: 'bulles filtre-vin__fin' },
      bulle('Seulement mes favoris', F.favoris, () => { F.favoris = !F.favoris; rendre(); }),
      bulle('Montrer aussi les vins épuisés', F.epuises, () => { F.epuises = !F.epuises; rendre(); })));
    if (rang >= 0) {
      const suite = Array.from($('filtre-groupes').querySelectorAll('button'));
      (suite.find((b, k) => Math.abs(k - rang) < 3 && b.textContent.replace(/[✓\d()]/g, '') === nom) || suite[Math.min(rang, suite.length - 1)]).focus({ preventScroll: true });
    }
    $('appliquer').textContent = nbVus ? 'Voir ' + pluriel(nbVus, 'vin') : 'Aucun vin';
    $('appliquer').classList.toggle('gros-bouton--gris', !nbVus);
  };
  $('ouvrir-filtre').addEventListener('click', () => { ouvrir('filtre'); rendre(); });
  $('reinit').addEventListener('click', () => { F = { ...vierge(), q: F.q }; rendre(); });

  /* ---------- Options d'affichage ---------- */

  const rendreOptions = () => {
    const choix = (cle, val, nom) => bulle(nom, aff[cle] === val, () => {
      aff[cle] = val;
      rendreOptions();
      rendre();
      window.mmApi('reglages', { cave_affichage: aff }).catch(() => {});
    });
    $('opt-disp').replaceChildren(choix('disp', 'tuiles', 'Tuiles'), choix('disp', 'liste', 'Liste'));
    $('opt-tri').replaceChildren(...Object.entries(TRIS).map(([k, [nom]]) => choix('tri', k, nom)));
  };
  $('ouvrir-options').addEventListener('click', () => { rendreOptions(); ouvrir('options'); });
  $('ouvrir-plus').addEventListener('click', () => ouvrir('plus'));

  $('recherche').value = F.q;
  $('recherche').addEventListener('input', () => { F.q = $('recherche').value.trim(); rendre(); });
  rendre();
})();

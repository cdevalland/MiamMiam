// MiamMiam — statistiques de la cave. Tout est calculé ici, à partir des vins et de leurs mouvements ;
// toucher une part, une barre ou une colonne montre les vins qu'elle compte.

(() => {
  const { el, pluriel, bulle, ouvrir } = window.mmCave;
  const D = JSON.parse(document.getElementById('donnees-stats').textContent);
  const $ = (id) => document.getElementById(id);
  const MOIS = 'janvier février mars avril mai juin juillet août septembre octobre novembre décembre'.split(' ');
  const MOIS_COURTS = 'janv. févr. mars avr. mai juin juil. août sept. oct. nov. déc.'.split(' ');
  const HAUT = 142; // hauteur de la plus grande colonne, en pixels
  // Cinq teintes que les daltoniens distinguent, puis un gris pour les autres régions
  const TEINTES = ['#257de0', '#f47230', '#00b894', '#f2a600', '#ee7fac'];
  const GRIS = '#b3a49a';

  const svg = (tag, attrs, ...enfants) => {
    const n = document.createElementNS('http://www.w3.org/2000/svg', tag);
    for (const [k, v] of Object.entries(attrs)) if (k.startsWith('on')) n.addEventListener(k.slice(2), v); else n.setAttribute(k, v);
    n.append(...enfants);
    return n;
  };
  const somme = (liste, f) => liste.reduce((t, x) => t + f(x), 0);
  const centimes = new Intl.NumberFormat('fr-FR', { style: 'currency', currency: 'EUR' });
  const entiers = new Intl.NumberFormat('fr-FR', { style: 'currency', currency: 'EUR', maximumFractionDigits: 0 });
  const euros = (n) => (Number.isInteger(n) ? entiers : centimes).format(n);
  const majuscule = (s) => s[0].toUpperCase() + s.slice(1);
  const plusGrand = (liste, f) => Math.max(1, ...liste.map(f));

  const vins = new Map(D.vins.map((v) => [v.id, v]));
  for (const v of D.vins) {
    // Prix payé en moyenne, d'après les achats dont le prix est connu
    const payes = D.mouvements.filter((m) => m.vin === v.id && m.sens === 'entree' && m.prix !== null);
    v.prix = payes.length ? somme(payes, (m) => m.n * m.prix) / somme(payes, (m) => m.n) : null;
  }
  const choix = { couleurs: [], par: 'Couleur', periode: String(D.annee), mesure: 'Bouteilles' };

  // Toutes les années, sans trou, de la première entrée à aujourd'hui
  const premiere = Math.min(D.annee, ...D.mouvements.map((m) => Number(m.jour.slice(0, 4))));
  const annees = Array.from({ length: D.annee - premiere + 1 }, (_, i) => String(premiere + i));

  // Les cinq plus grandes régions de toute la cave : leur teinte ne change pas quand on filtre
  const parRegion = {};
  for (const v of D.vins) if (v.region) parRegion[v.region] = (parRegion[v.region] || 0) + v.stock;
  const regions = Object.entries(parRegion).filter(([, n]) => n > 0).sort((a, b) => b[1] - a[1]).map(([nom]) => nom);
  const grandes = regions.slice(0, 5);

  /* ---------- La liste des vins derrière un chiffre ---------- */

  const ligne = (v, nombre, ...plus) => el('div', { class: 'achat' },
    el('a', { class: 'achat__vin', href: 'vin.php?id=' + v.id }, el('span', { class: 'pastille-vin', style: 'background:' + D.couleurs[v.c].p }),
      el('span', {}, el('strong', {}, v.nom), el('span', { class: 'petit' }, [[v.app, v.m || 'sans millésime'].filter(Boolean).join(', '), ...plus].filter(Boolean).join(' · ')))),
    el('strong', {}, nombre));
  const montrer = (titre, lignes, suite) => () => {
    $('liste-titre').textContent = titre;
    $('liste-vins').replaceChildren(...(lignes.length ? lignes : [el('p', {}, 'Aucune bouteille.')]), ...(suite ? [suite] : []));
    ouvrir('liste');
  };
  const enStock = (liste, plus) => liste.map((v) => ligne(v, '× ' + v.stock, plus && plus(v)));

  /* ---------- Dessins ---------- */

  const choisir = (boite, noms, cle) => boite.replaceChildren(...noms.map((nom) => el('button', { type: 'button', 'aria-pressed': String(choix[cle] === nom), onclick: () => {
    choix[cle] = nom;
    rendre();
    [...boite.children].find((b) => b.textContent === nom).focus();
  } }, nom)));

  // Barres couchées : [{ nom, n, texte, couleur, ouvrir }]
  const barres = (liste) => {
    const max = plusGrand(liste, (x) => x.n);
    return liste.map((x) => el('button', { type: 'button', class: 'ch-barre', 'aria-label': x.nom + ', ' + x.dit, onclick: x.ouvrir },
      el('span', {}, x.nom), el('span', { class: 'ch-barre__piste' }, el('i', { style: 'width:' + (x.n / max) * 100 + '%' })), el('strong', {}, x.texte)));
  };

  const anneau = (parts, total) => {
    const pt = (a, r) => (Math.cos(a) * r).toFixed(2) + ' ' + (Math.sin(a) * r).toFixed(2);
    let angle = -Math.PI / 2;
    return svg('svg', { viewBox: '-100 -100 200 200', 'aria-hidden': 'true' }, ...parts.map((x) => {
      const a = angle;
      angle += (x.n / total) * 2 * Math.PI;
      const grand = angle - a > Math.PI ? 1 : 0;
      const d = x.n === total ? 'M0-98A98 98 0 1 1 0 98A98 98 0 1 1 0-98ZM0-55A55 55 0 1 0 0 55A55 55 0 1 0 0-55Z' // un seul morceau : un cercle entier
        : 'M' + pt(a, 98) + 'A98 98 0 ' + grand + ' 1 ' + pt(angle, 98) + 'L' + pt(angle, 55) + 'A55 55 0 ' + grand + ' 0 ' + pt(a, 55) + 'Z';
      return svg('path', { d, fill: x.couleur, onclick: x.ouvrir });
    }), svg('text', { y: 6, 'text-anchor': 'middle', 'font-size': total > 999 ? 32 : 38, 'font-weight': 700 }, String(total)), svg('text', { y: 27, 'text-anchor': 'middle', 'font-size': 15, class: 'ch-anneau__mot' }, total > 1 ? 'bouteilles' : 'bouteille'));
  };

  const colonne = (valeurs, noms, dit, faire) => el('button', { type: 'button', class: 'ch-colonne', 'aria-label': dit, onclick: faire },
    el('span', { class: 'ch-colonne__zone' }, valeurs.map(([n, max, classe]) => el('span', { class: 'ch-colonne__barre' }, el('span', {}, n ? String(n) : ''), el('i', { class: classe, style: 'height:' + (n / max) * HAUT + 'px' })))),
    noms.length > 1 ? [el('span', { class: 'ch-colonne__nom ch-long' }, noms[0]), el('span', { class: 'ch-colonne__nom ch-court' }, noms[1])] : el('span', { class: 'ch-colonne__nom' }, noms[0]));

  /* ---------- Les cartes ---------- */

  const rendreTuiles = (stock) => {
    const nb = somme(stock, (v) => v.stock);
    const payes = stock.filter((v) => v.prix !== null);
    const nbPayes = somme(payes, (v) => v.stock);
    const valeur = somme(payes, (v) => v.stock * v.prix);
    const estimes = stock.filter((v) => v.estime !== null);
    const nbEstimes = somme(estimes, (v) => v.stock);
    // Les mêmes bouteilles des deux côtés, pour que la comparaison soit juste
    const compares = estimes.filter((v) => v.prix !== null);
    const paye = compares.length === estimes.length && nbEstimes < nb ? ', payées ' + entiers.format(somme(compares, (v) => v.stock * v.prix)) : '';
    const sur = (n) => (n === nb ? 'pour ' + (nb > 1 ? 'ces bouteilles' : 'cette bouteille') : 'pour ' + n + ' sur ' + nb);
    $('tuiles').replaceChildren(...[
      ['En cave', String(nb), nb > 1 ? 'bouteilles' : 'bouteille'],
      ['Prix d\'achat', nbPayes ? entiers.format(valeur) : '—', nbPayes ? sur(nbPayes) : 'pas encore de prix'],
      ['Prix estimé', nbEstimes ? entiers.format(somme(estimes, (v) => v.stock * v.estime)) : '—', nbEstimes ? sur(nbEstimes) + paye : 'pas encore de prix'],
      ['Une bouteille', nbPayes ? centimes.format(valeur / nbPayes) : '—', 'en moyenne, à l\'achat'],
    ].map(([nom, valeurDite, dessous]) => el('div', {}, el('span', { class: 'petit' }, nom), el('strong', {}, valeurDite), el('span', { class: 'petit' }, dessous))));
  };

  const rendreRepartition = (stock) => {
    choisir($('par'), ['Couleur', 'Région', 'Millésime'], 'par');
    const boite = $('repartition');
    const total = somme(stock, (v) => v.stock);
    if (!total) { boite.replaceChildren(el('p', {}, 'Aucune bouteille en cave.')); return; }
    const grouper = (cle) => {
      const g = new Map();
      for (const v of stock) g.set(cle(v), [...(g.get(cle(v)) || []), v]);
      return [...g].map(([k, l]) => ({ k, l, n: somme(l, (v) => v.stock) })).sort((a, b) => b.n - a.n);
    };
    if (choix.par === 'Millésime') {
      const groupes = grouper((v) => v.m || 0).sort((a, b) => (a.k || 9999) - (b.k || 9999));
      boite.replaceChildren(...barres(groupes.map((g) => { const nom = g.k ? String(g.k) : 'Sans millésime'; return { nom, n: g.n, texte: String(g.n), dit: pluriel(g.n, 'bouteille'), ouvrir: montrer(nom, enStock(g.l)) }; })));
      return;
    }
    let parts;
    if (choix.par === 'Couleur') parts = grouper((v) => v.c).map((g) => ({ nom: D.couleurs[g.k].nom, couleur: D.couleurs[g.k].p, l: g.l, n: g.n }));
    else {
      const groupes = grouper((v) => v.region);
      parts = groupes.filter((g) => grandes.includes(g.k)).map((g) => ({ nom: g.k, couleur: TEINTES[grandes.indexOf(g.k)], l: g.l, n: g.n }));
      const reste = groupes.filter((g) => !grandes.includes(g.k));
      if (reste.length) parts.push({ nom: reste.length > 1 ? 'Autres' : reste[0].k || 'Sans région', couleur: GRIS, l: reste.flatMap((g) => g.l), n: somme(reste, (g) => g.n), plus: reste.length > 1 && ((v) => v.region || 'sans région') });
    }
    for (const x of parts) x.ouvrir = montrer(x.nom, enStock(x.l, x.plus));
    boite.replaceChildren(el('div', { class: 'ch-anneau' }, anneau(parts, total), el('div', {}, parts.map((x) => el('button', { type: 'button', class: 'ch-part', 'aria-label': x.nom + ', ' + pluriel(x.n, 'bouteille'), onclick: x.ouvrir },
      el('i', { style: 'background:' + x.couleur }), el('span', {}, x.nom), el('strong', {}, String(x.n)), el('span', { class: 'petit' }, Math.round((x.n / total) * 100) + ' %'))))));
  };

  const rendreBoire = (stock) => {
    const an = D.annee;
    const dates = stock.filter((v) => v.a !== null);
    const cases = [0, 1, 2, 3, 4, 5].map((i) => {
      const l = dates.filter((v) => (i === 0 ? v.a <= an : i === 5 ? v.a >= an + 5 : v.a === an + i)).sort((a, b) => a.a - b.a);
      return { nom: an + i + (i === 5 ? ' et +' : ''), l, n: somme(l, (v) => v.stock) };
    });
    const max = plusGrand(cases, (x) => x.n);
    const quand = (v) => (v.a < an ? 'depuis ' + v.a : v.a > an + 5 ? 'jusqu\'en ' + v.a : '');
    $('boire').replaceChildren(...cases.map((x, i) => colonne([[x.n, max, 'ch-prune']], [x.nom], 'À boire avant la fin de ' + x.nom + ', ' + pluriel(x.n, 'bouteille'), montrer('Avant la fin de ' + x.nom, enStock(x.l, i === 0 || i === 5 ? quand : null)))));
    const sans = stock.filter((v) => v.a === null);
    const nbSans = somme(sans, (v) => v.stock);
    $('boire-phrase').replaceChildren(...[
      cases[0].n ? 'Ça presse pour ' + pluriel(cases[0].n, 'bouteille') + ' : touche ' + an + ' pour voir ' + (cases[0].n > 1 ? 'lesquelles.' : 'laquelle.') : dates.length ? 'Rien ne presse cette année.' : '',
      nbSans > 0 && ' ', nbSans > 0 && el('button', { type: 'button', class: 'lien-bouton', onclick: montrer('Sans année', enStock(sans)) }, pluriel(nbSans, 'bouteille') + ' sans année'),
    ].filter(Boolean));
  };

  const rendreMouvements = (mouvements) => {
    const tout = choix.periode === 'Par année';
    choisir($('periode'), [...annees.slice(-3), 'Par année'], 'periode');
    const cases = (tout ? annees.slice(-10).map((a) => ({ cle: a, noms: [a], long: a })) : MOIS.map((m, i) => ({ cle: choix.periode + '-' + String(i + 1).padStart(2, '0'), noms: [MOIS_COURTS[i], m[0].toUpperCase()], long: m + ' ' + choix.periode }))).map((x) => {
      const l = mouvements.filter((m) => m.jour.startsWith(x.cle));
      const e = l.filter((m) => m.sens === 'entree');
      const s = l.filter((m) => m.sens === 'sortie');
      return { ...x, e, s, ne: somme(e, (m) => m.n), ns: somme(s, (m) => m.n) };
    });
    const max = plusGrand(cases, (x) => Math.max(x.ne, x.ns));
    const jour = (m) => Number(m.jour.slice(8)) + ' ' + MOIS_COURTS[Number(m.jour.slice(5, 7)) - 1];
    const RAISONS = { bue: 'bue', offerte: 'offerte', cassee: 'cassée' };
    $('mouvements').replaceChildren(...cases.map((x) => colonne([[x.ne, max, 'ch-entree'], [x.ns, max, 'ch-sortie']], x.noms, x.long + ', ' + pluriel(x.ne, 'entrée') + ', ' + pluriel(x.ns, 'sortie'),
      montrer(majuscule(x.long), [...x.e.map((m) => ligne(vins.get(m.vin), '+ ' + m.n, jour(m), m.prix !== null && euros(m.prix))), ...x.s.map((m) => ligne(vins.get(m.vin), '− ' + m.n, jour(m), RAISONS[m.raison]))]))));

    const vus = tout ? mouvements : mouvements.filter((m) => m.jour.startsWith(choix.periode));
    const entrees = vus.filter((m) => m.sens === 'entree');
    const payees = entrees.filter((m) => m.prix !== null);
    const ne = somme(entrees, (m) => m.n);
    const np = somme(payees, (m) => m.n);
    const sorties = Object.entries(RAISONS).map(([k, mot]) => [mot, somme(vus.filter((m) => m.sens === 'sortie' && m.raison === k), (m) => m.n)]).filter(([, n]) => n).map(([mot, n]) => pluriel(n, mot));
    const depense = np ? ' pour ' + entiers.format(somme(payees, (m) => m.n * m.prix)) + (np < ne ? ' (prix connu pour ' + np + ')' : '') : '';
    $('mouvements-phrase').textContent = (tout ? 'Depuis le début' : 'En ' + choix.periode) + ' : ' + (ne ? pluriel(ne, 'bouteille') + (np ? ' achetée' : ' entrée') + (ne > 1 ? 's' : '') + depense : 'aucune entrée') + ', et ' + (sorties.length ? sorties.join(', ') : 'aucune sortie') + '.';
  };

  const rendreVendeurs = (mouvements) => {
    const parBouteille = choix.mesure === 'Bouteilles';
    choisir($('mesure'), ['Bouteilles', 'Dépenses'], 'mesure');
    const g = new Map();
    for (const m of mouvements) if (m.contact) g.set(m.contact, [...(g.get(m.contact) || []), m]);
    const liste = [...g].map(([id, l]) => ({ id, l, n: somme(l, (m) => (parBouteille ? m.n : m.n * (m.prix || 0))) })).filter((x) => x.n > 0).sort((a, b) => b.n - a.n);
    $('vendeurs').replaceChildren(...(liste.length ? barres(liste.map((x) => {
      const texte = parBouteille ? String(x.n) : entiers.format(x.n);
      return { nom: D.contacts[x.id], n: x.n, texte, dit: parBouteille ? pluriel(x.n, 'bouteille') : texte,
        ouvrir: montrer(D.contacts[x.id], x.l.map((m) => ligne(vins.get(m.vin), '× ' + m.n, MOIS[Number(m.jour.slice(5, 7)) - 1] + ' ' + m.jour.slice(0, 4), m.prix !== null && euros(m.prix))), el('a', { class: 'pilule ch-contact', href: 'contact.php?id=' + x.id }, 'Voir le contact')) };
    })) : [el('p', {}, parBouteille ? 'Remplis « Acheté chez » en ajoutant des bouteilles pour voir tes vendeurs ici.' : 'Aucun prix d\'achat connu.')]));
  };

  const rendre = () => {
    const ok = (v) => !choix.couleurs.length || choix.couleurs.includes(v.c);
    const stock = D.vins.filter((v) => v.stock > 0 && ok(v));
    const mouvements = D.mouvements.filter((m) => ok(vins.get(m.vin)));
    const avant = [...$('filtres').children].indexOf(document.activeElement);
    $('filtres').replaceChildren(...Object.entries(D.couleurs).filter(([k]) => D.vins.some((v) => v.c === k)).map(([k, c]) => bulle(c.nom, choix.couleurs.includes(k), () => {
      choix.couleurs = choix.couleurs.includes(k) ? choix.couleurs.filter((x) => x !== k) : [...choix.couleurs, k];
      rendre();
    }, el('span', { class: 'pastille-vin', style: 'background:' + c.p }))));
    if (avant >= 0) $('filtres').children[avant].focus();
    rendreTuiles(stock);
    rendreRepartition(stock);
    rendreBoire(stock);
    rendreMouvements(mouvements);
    rendreVendeurs(mouvements.filter((m) => m.sens === 'entree'));
  };
  rendre();
})();

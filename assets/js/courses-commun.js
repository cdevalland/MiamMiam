// MiamMiam — ce que la page Courses et la fiche recette partagent : lecture des articles tapés,
// quantités, rayon deviné, fenêtres, et la fenêtre « ajouter une recette aux courses ».

(() => {
  const el = (tag, attrs, ...enfants) => {
    const n = document.createElement(tag);
    for (const [k, v] of Object.entries(attrs || {})) {
      if (v == null || v === false) continue;
      if (k === 'class') n.className = v;
      else if (k === 'style') n.style.cssText = v;
      else if (k.startsWith('on')) n.addEventListener(k.slice(2), v);
      else n.setAttribute(k, v === true ? '' : v);
    }
    for (const e of enfants.flat()) if (e != null && e !== false) n.append(e.nodeType ? e : document.createTextNode(e));
    return n;
  };
  const icone = (nom, t = 26) => el('img', { src: 'assets/icones/couleur/' + nom + '.svg', alt: '', width: t, height: t });
  // Le dessin d'« Épicerie salée » a changé : nouveau nom de fichier, sinon les navigateurs gardent l'ancien
  const iconeRayon = (r, t) => icone('rayon-' + (r === 'sale' ? 'epicerie' : r), t);
  const uid = () => Array.from(crypto.getRandomValues(new Uint8Array(10)), (x) => x.toString(16).padStart(2, '0')).join('');

  /* ---------- Noms d'articles ---------- */

  const norm = (s) => String(s).toLowerCase().replace(/œ/g, 'oe').replace(/æ/g, 'ae').normalize('NFD').replace(/[\u0300-\u036f]/g, '')
    .replace(/demi[ -]sel/g, 'demisel').replace(/[’']/g, ' ').replace(/\s+/g, ' ').trim();
  // Nom simplifié : « Pommes » et « pomme » sont le même article
  const cle = (s) => norm(s).split(' ').map((m) => (m.length > 3 ? m.replace(/[sx]$/, '') : m)).join(' ').slice(0, 150);
  const contient = (k, mot) => (' ' + k + ' ').includes(' ' + mot + ' ');
  const majuscule = (s) => s.charAt(0).toUpperCase() + s.slice(1);

  // « beurre froid, en dés » → « Beurre froid » ; « pommes (golden) » → « Pommes »
  const nomCourt = (s) => {
    const t = s.replace(/\([^)]*\)/g, ' ').replace(/,.*$/, '').replace(/\s+pour\s+(le|la|les|l['’]).*$/i, '')
      .replace(/^(?:un peu|une pincée|quelques (?:feuilles|brins|gouttes))\s+(?:de\s+|d['’]\s*)/i, '').replace(/^quelques\s+/i, '')
      .replace(/\s+/g, ' ').trim();
    return majuscule(t || s.trim()).slice(0, 250);
  };

  const estMaison = (nom, maison) => { const k = cle(nom); return maison.some((m) => contient(k, cle(m))); };

  // Ce que le garde-manger sait d'un ingrédient (voir garde_etats dans inc/garde-manger.php) :
  // { oui : il y en a, donc pas à racheter ; note : à écrire sous son nom }, ou null s'il n'est pas suivi
  const NOTES_GARDE = { plein: 'il y en a au garde-manger', bas: 'bientôt fini au garde-manger', vide: 'fini au garde-manger' };
  const auGarde = (nom, garde) => { const e = (garde || {})[cle(nomCourt(nom))]; return e ? { oui: e === 'plein', note: NOTES_GARDE[e] } : null; };

  /* ---------- Quantités ---------- */

  // Poids en grammes et volumes en millilitres, pour pouvoir additionner
  const FACTEURS = { kg: ['g', 1000], g: ['g', 1], mg: ['g', 0.001], l: ['ml', 1000], dl: ['ml', 100], cl: ['ml', 10], ml: ['ml', 1] };
  const enBase = (q, u) => { const f = FACTEURS[u]; return f ? { q: q * f[1], u: f[0] } : { q, u: u || '' }; };
  const nb = (v, d = 2) => String(Math.round(v * 10 ** d) / 10 ** d).replace('.', ',');
  const FRACTIONS = /^(c\. à|verre|tasse|bol|pincée)/; // unités qu'on peut couper ; le reste s'achète entier
  const quantiteTxt = (q, u, entier = true) => {
    if (q == null) return '';
    if (u === 'g') return q >= 1000 ? nb(q / 1000) + ' kg' : nb(q, 0) + ' g';
    if (u === 'ml') return q >= 1000 ? nb(q / 1000) + ' l' : q < 10 ? nb(q, 0) + ' ml' : nb(q / 10, 1) + ' cl';
    let t;
    if (entier && !FRACTIONS.test(u)) t = String(q = Math.ceil(q - 0.01));
    else {
      q = Math.max(0.25, Math.round(q * 4) / 4);
      const e = Math.floor(q);
      const f = { 0.25: '¼', 0.5: '½', 0.75: '¾' }[q - e] || '';
      t = f ? (e ? e + ' ' + f : f) : String(e);
    }
    if (!u) return t;
    return t + ' ' + (q >= 2 && !u.startsWith('c. à') ? u + (u.endsWith('eau') ? 'x' : 's') : u);
  };
  // Quantité pour k fois la recette, arrondie à ce qu'on peut peser ou mesurer
  const ajuster = (q, u, k) => {
    if (q == null || k === 1) return q;
    const b = enBase(q * k, u);
    const f = FACTEURS[u] ? FACTEURS[u][1] : 1;
    if (b.u === 'g') b.q = b.q >= 50 ? Math.round(b.q / 5) * 5 : Math.max(1, Math.round(b.q));
    if (b.u === 'ml') b.q = b.q >= 10 ? Math.round(b.q / 10) * 10 : b.q;
    return Math.round(b.q / f * 1000) / 1000;
  };
  // Total de plusieurs lignes : « 2,5 l », ou « 200 g + 1 boîte » si les unités ne s'additionnent pas
  const total = (lignes) => {
    const s = new Map();
    for (const l of lignes) if (l.q != null) { const b = enBase(l.q, l.u); s.set(b.u, (s.get(b.u) || 0) + b.q); }
    return Array.from(s, ([u, q]) => quantiteTxt(q, u)).join(' + ');
  };

  // Lit « 2 litres de lait », « 1/2 baguette », « œufs ». Mêmes règles que ingredients_analyser() (inc/recettes.php).
  const FRAC = { '½': ' 1/2', '¼': ' 1/4', '¾': ' 3/4', '⅓': ' 1/3', '⅔': ' 2/3' };
  const nombre = (s) => {
    s = s.replace(/[½¼¾⅓⅔]/g, (c) => FRAC[c]).replace(',', '.').trim();
    let m = s.match(/^(?:(\d+)\s+)?(\d+)\/(\d+)$/);
    if (m) return Number(m[3]) ? Number(m[1] || 0) + Number(m[2]) / Number(m[3]) : null;
    return /^\d+(\.\d+)?$/.test(s) ? Number(s) : null;
  };
  const lire = (texte, unites) => {
    const t = texte.replace(/^[-•*·]\s*/, '').replace(/\s+/g, ' ').trim();
    const m = t.match(/^(\d+\s+\d+\/\d+|\d+\/\d+|\d+(?:[.,]\d+)?\s*[½¼¾⅓⅔]?|[½¼¾⅓⅔])\s*(?:[x×]\s+)?(.*)$/i);
    let q = m ? nombre(m[1]) : null;
    let u = '';
    let n = m ? m[2] : t;
    if (q === null || q <= 0 || !n) return { n: majuscule(t).slice(0, 250), q: null, u: '' };
    const bas = n.toLowerCase();
    for (const forme in unites) {
      const suite = n.slice(forme.length);
      if (bas.startsWith(forme) && (/^[ .'’]/.test(suite)) && suite.replace(/^[. ]+/, '')) {
        u = unites[forme];
        n = suite.replace(/^[. ]+/, '').replace(/^(?:de\s+|d['’]\s*)/i, '');
        break;
      }
    }
    return { n: majuscule(n).slice(0, 250), q, u };
  };

  /* ---------- Rayons ---------- */

  const RAYONS = {
    legumes: 'Fruits et légumes', viande: 'Boucherie', poisson: 'Poissonnerie', cremerie: 'Crèmerie et œufs', pain: 'Boulangerie',
    conserve: 'Conserves', sale: 'Épicerie salée', sucre: 'Épicerie sucrée', boisson: 'Boissons', surgele: 'Surgelés', maison: 'Maison et hygiène', autre: 'Autres',
  };
  // Mots qui font deviner le rayon. Le premier mot reconnu l'emporte (« glace à la vanille » → glace),
  // puis le plus long (« lait de coco » → avant « lait »). Le foyer peut toujours corriger.
  const MOTS = {
    legumes: 'pomme, pomme de terre, patate, patate douce, banane, orange, clémentine, mandarine, citron, citron vert, pamplemousse, poire, fraise, framboise, myrtille, mûre, cerise, abricot, pêche, nectarine, prune, raisin, melon, pastèque, ananas, mangue, kiwi, avocat, figue, grenade, litchi, rhubarbe, tomate, carotte, oignon, ail, échalote, potimarron, potiron, courge, butternut, courgette, aubergine, poivron, piment, salade, laitue, roquette, mâche, endive, champignon, poireau, navet, panais, betterave, radis, céleri, fenouil, brocoli, chou, chou-fleur, choux de bruxelles, épinard, blette, artichaut, asperge, concombre, haricot vert, petit pois, fève, gingembre, thym, romarin, persil, basilic, menthe, coriandre, ciboulette, aneth, estragon, sauge, laurier, bouquet garni, fruit, légume, herbe, soja frais, châtaigne',
    viande: 'viande, poulet, dinde, canard, pintade, chapon, magret, bœuf, veau, porc, agneau, lapin, steak, bavette, entrecôte, escalope, côtelette, côte, gigot, rôti, filet mignon, haché, lardon, jambon, bacon, saucisse, saucisson, merguez, chipolata, chorizo, boudin, pâté, rillettes, foie, foie gras, charcuterie, poitrine, volaille, jarret, paleron',
    poisson: 'poisson, saumon, cabillaud, colin, lieu, merlu, truite, bar, daurade, dorade, sole, lotte, maquereau, thon frais, crevette, gambas, moule, huître, coquille saint-jacques, saint-jacques, noix de saint-jacques, calamar, poulpe, crabe, langoustine, homard, surimi, fruit de mer, haddock',
    cremerie: 'lait, beurre, œuf, jaune d’œuf, blanc d’œuf, crème, crème fraîche, yaourt, fromage, fromage blanc, petit-suisse, comté, gruyère, emmental, parmesan, mozzarella, chèvre, feta, ricotta, mascarpone, roquefort, camembert, brie, reblochon, raclette, cheddar, beaufort, cantal, morbier, burrata, margarine, pâte brisée, pâte feuilletée, pâte sablée, pâte à pizza, levure fraîche, levure de boulanger, skyr, faisselle',
    pain: 'pain, pain de mie, baguette, brioche, croissant, viennoiserie, tortilla, wrap, pita, bun, ficelle',
    conserve: 'pois chiche, haricot rouge, haricot blanc, concentré de tomate, purée de tomate, coulis de tomate, pulpe de tomate, tomate pelée, tomate concassée, thon, sardine, maïs, conserve, anchois, cassoulet, ravioli en boîte, flageolet, cœur de palmier, macédoine, maquereau en boîte, miette de thon, lentille en boîte',
    sale: 'pâtes, coquillette, fusilli, farfalle, linguine, gnocchi, spaghetti, tagliatelle, macaroni, penne, lasagne, nouille, vermicelle, riz, semoule, couscous, boulgour, quinoa, polenta, lentille, pois cassé, sel, poivre, huile, vinaigre, moutarde, mayonnaise, ketchup, sauce, sauce tomate, sauce soja, tomate séchée, olive, câpre, cornichon, bouillon, fond de veau, cube, soupe, chips, biscuit apéritif, cacahuète, pistache, noix de cajou, noix de muscade, muscade, curry, cumin, paprika, curcuma, safran, piment d’espelette, herbes de provence, épice, clou de girofle, lait de coco, crème de coco, chapelure, crouton, tofu, purée',
    sucre: 'farine, sucre, sucre vanillé, cassonade, maïzena, fécule, levure, levure chimique, bicarbonate, chocolat, cacao, pépite de chocolat, miel, confiture, sirop d’érable, sirop d’agave, pâte à tartiner, nutella, cannelle, vanille, gousse de vanille, extrait de vanille, café, thé, infusion, tisane, biscuit, gâteau, madeleine, boudoir, spéculoos, céréale, muesli, flocon d’avoine, compote, bonbon, amande, poudre d’amande, noix, noisette, noix de coco, noix de pécan, pignon, raisin sec, abricot sec, pruneau, datte, fruit sec, gélatine, agar-agar, lait concentré, crème de marron, praliné, colorant, fleur d’oranger, eau de fleur d’oranger',
    boisson: 'eau, eau gazeuse, jus, vin, vin blanc, vin rouge, bière, cidre, champagne, crémant, rhum, whisky, porto, cognac, limonade, soda, coca, sirop, orangina, lait d’amande, lait d’avoine, lait de soja, schweppes, apéritif, alcool',
    surgele: 'surgelé, glace, sorbet, glaçon, frites, bâtonnet de glace, esquimau',
    maison: 'éponge, savon, gel douche, shampoing, dentifrice, brosse à dents, déodorant, coton, coton-tige, mouchoir, papier toilette, papier cuisson, papier alu, papier aluminium, film alimentaire, essuie-tout, sopalin, serviette, sac poubelle, lessive, adoucissant, liquide vaisselle, produit vaisselle, pastille lave-vaisselle, javel, nettoyant, détergent, pile, ampoule, bougie, allumette, briquet, gaz, recharge de gaz, charbon de bois, crème solaire, anti-moustique, pansement, couche, litière, croquettes, rasoir, mousse à raser, sac congélation, filtre à café, capsule de café',
  };
  const MOTS_SIMPLES = Object.entries(MOTS).flatMap(([r, t]) => t.split(',').map((m) => [cle(m), r]));
  const deviner = (nom) => {
    const k = ' ' + cle(nom) + ' ';
    if (/ surgelee? /.test(k)) return 'surgele';
    if (/ (en|de) (boite|conserve) /.test(k)) return 'conserve';
    let r = 'autre';
    let pos = Infinity;
    let long = 0;
    for (const [m, rayon] of MOTS_SIMPLES) {
      const p = k.indexOf(' ' + m + ' ');
      if (p >= 0 && (p < pos || (p === pos && m.length > long))) { r = rayon; pos = p; long = m.length; }
    }
    return r;
  };

  /* ---------- Fenêtres ---------- */

  let ouverte = null;
  const fermer = () => {
    if (!ouverte) return;
    ouverte.voile.remove();
    document.body.classList.remove('fige');
    const avant = ouverte.avant;
    ouverte = null;
    if (avant && avant.isConnected) avant.focus();
  };
  // Ouvre une fenêtre (ou remplace celle qui est ouverte). « maj » redessine son contenu en gardant la place.
  const fenetre = (titre, corps, pied) => {
    const avant = ouverte ? ouverte.avant : document.activeElement;
    if (ouverte) ouverte.voile.remove();
    const x = el('button', { type: 'button', class: 'fermer', 'aria-label': 'Fermer', onclick: fermer }, '×');
    const zone = el('div', { class: 'fenetre__corps courses-fen' }, corps);
    const bas = el('div', { class: 'courses-fen__pied' }, pied);
    bas.hidden = !pied;
    const voile = el('div', { class: 'voile voile--bas', onclick: (e) => { if (e.target === voile) fermer(); } },
      el('div', { class: 'fenetre', role: 'dialog', 'aria-modal': 'true', 'aria-label': titre },
        el('div', { class: 'fenetre__tete' }, el('h2', {}, titre), x), zone, bas));
    document.body.append(voile);
    document.body.classList.add('fige');
    ouverte = { voile, avant };
    x.focus({ preventScroll: true });
    return { voile, ouverte: () => voile.isConnected,
      maj: (c, p) => garderFocus(voile, () => { zone.replaceChildren(...[c].flat().filter(Boolean)); if (p) bas.replaceChildren(...[p].flat()); }) };
  };
  document.addEventListener('keydown', (e) => {
    if (!ouverte) return;
    if (e.key === 'Escape') { fermer(); return; }
    if (e.key !== 'Tab') return;
    // La touche Tab reste dans la fenêtre
    const f = Array.from(ouverte.voile.querySelectorAll('button:not(:disabled), input, a[href]'));
    const i = f.indexOf(document.activeElement);
    if (e.shiftKey ? i <= 0 : i === f.length - 1) { e.preventDefault(); f[e.shiftKey ? f.length - 1 : 0].focus(); }
  });
  // Redessine une zone sans perdre le bouton sélectionné au clavier (repéré par data-f)
  const garderFocus = (zone, dessiner) => {
    const f = zone.contains(document.activeElement) ? document.activeElement.dataset.f : null;
    dessiner();
    if (f) { const n = Array.from(zone.querySelectorAll('[data-f]')).find((x) => x.dataset.f === f); if (n) n.focus({ preventScroll: true }); }
  };

  const bulleListe = (l, active, onclick) => el('button', { type: 'button', class: 'bulle bulle--liste' + (active ? ' bulle--verte' : ''), 'aria-pressed': String(active), 'data-f': 'liste-' + l.id, onclick },
    icone('liste-' + l.icone), l.nom, l.nb == null ? null : el('span', { class: 'bulle__nb' }, String(l.nb)));

  /* ---------- Ajouter une recette ---------- */

  // o : { recette, listes, liste (choisie au départ), maison, garde, portions (facultatif), autre (facultatif), ajouter(listeId, lignes) }
  const fenetreRecette = (o) => {
    const r = o.recette;
    // Sans nombre de personnes, on choisit combien de fois faire la recette
    const base = r.portions || 1;
    const pas = base >= 1 && Number.isInteger(base) ? 1 : base;
    let n = o.portions || base;
    let liste = o.listes.some((l) => l.id === o.liste) ? o.liste : o.listes[0].id;
    const ingr = r.ingredients.map((i) => {
      const maison = estMaison(i.n, o.maison);
      const garde = auGarde(i.n, o.garde);
      return { ...i, note: maison ? 'toujours à la maison' : garde && garde.note, oui: !maison && !(garde && garde.oui) };
    });
    let envoi = false;
    const arrondir = (q, u) => ajuster(q, u, n / base);
    const txtN = () => nb(n) + ' ' + (r.portions ? r.unite || '' : 'fois');
    const changer = (d) => { const v = Math.round((n + d * pas) * 100) / 100; if (v >= pas * 0.999 && v < 1000) { n = v; f.maj(corps(), pied()); } };
    const corps = () => [
      el('div', { class: 'courses-fen__pour' }, el('strong', {}, r.portions ? 'Pour combien ?' : 'Combien de fois la recette ?'),
        el('span', { class: 'portions' },
          el('button', { type: 'button', 'aria-label': 'Moins', 'data-f': 'moins', onclick: () => changer(-1) }, '−'),
          el('span', { 'aria-live': 'polite' }, txtN()),
          el('button', { type: 'button', 'aria-label': 'Plus', 'data-f': 'plus', onclick: () => changer(1) }, '+'))),
      el('div', {}, el('p', { class: 'petit' }, 'Décoche ce que tu as déjà.'),
        ingr.map((i, k) => {
          const b = i.q == null ? null : enBase(arrondir(i.q, i.u), i.u);
          return el('div', { class: 'course' }, el('button', { type: 'button', class: 'course__prendre' + (i.oui ? '' : ' course--non'), 'aria-pressed': String(i.oui), 'data-f': 'i' + k,
            onclick: () => { i.oui = !i.oui; f.maj(corps(), pied()); } },
            el('span', { class: 'case' + (i.oui ? ' case--on' : ''), 'aria-hidden': 'true' }, i.oui ? '✓' : ''),
            el('span', { class: 'course__nom' }, el('strong', {}, majuscule(i.n)), i.note ? el('small', {}, i.note) : null),
            el('span', { class: 'course__qte' }, b ? quantiteTxt(b.q, b.u, false) : '')));
        })),
      o.listes.length > 1 ? el('div', {}, el('strong', { class: 'courses-fen__titre' }, 'Dans quelle liste ?'),
        el('div', { class: 'bulles' }, o.listes.map((l) => bulleListe(l, l.id === liste, () => { liste = l.id; f.maj(corps(), pied()); })))) : null,
    ];
    const pied = () => {
      const nbOk = ingr.filter((i) => i.oui).length;
      return [
        o.autre ? el('button', { type: 'button', class: 'pilule', onclick: o.autre }, 'Autre recette') : null,
        el('button', { type: 'button', class: 'pilule pilule--rouge', 'data-f': 'ok', disabled: !nbOk || envoi, onclick: () => {
          const lignes = ingr.filter((i) => i.oui).map((i) => ({ quoi: 'ajouter', id: uid(), l: liste, n: nomCourt(i.n), q: i.q == null ? null : arrondir(i.q, i.u), u: i.u, r: r.titre }));
          envoi = true;
          f.maj(corps(), pied());
          Promise.resolve(o.ajouter(liste, lignes)).then(() => { if (f.ouverte()) fermer(); })
            .catch(() => { envoi = false; if (f.ouverte()) f.maj(corps(), pied()); });
        } }, nbOk ? 'Ajouter ' + nbOk + (nbOk > 1 ? ' articles' : ' article') : 'Rien à ajouter'),
      ].filter(Boolean);
    };
    const f = fenetre(r.titre, corps(), pied());
  };

  window.mmCourses = { el, icone, iconeRayon, uid, norm, cle, contient, majuscule, nomCourt, estMaison, auGarde, FACTEURS, enBase, quantiteTxt, ajuster, total, lire, RAYONS, deviner, fenetre, fermer, garderFocus, bulleListe, fenetreRecette };
})();

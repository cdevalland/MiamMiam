// MiamMiam — carte de la cave : pastilles, zoom, et deux fonds de carte.
//
// - De loin : le fond de MiamMiam, léger (cave-fond.js et relief.webp), avec les noms de carte-noms.php.
// - De près : la carte détaillée d'OpenStreetMap (cave-detail.js), chargée seulement quand on s'approche.
//   Sans internet ou si elle est en panne, le fond de MiamMiam reste, avec les villages de carte-noms.php.
//
// La carte a ses propres unités (22 par degré de longitude, projection de Mercator, comme cave-fond.js).
// « vue » = [x, y du centre, largeur du plus petit côté], toujours dans ces unités.

(() => {
  const { el, pluriel, bulle, ouvrir, fermer } = window.mmCave;
  const D = JSON.parse(document.getElementById('donnees-carte').textContent);
  const $ = (id) => document.getElementById(id);
  const V = '?v=' + new URL(document.querySelector('script[src*="cave-carte.js"]').src).searchParams.get('v');
  const norm = (s) => String(s).toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');
  const svg = (tag, attrs, ...enfants) => {
    const n = document.createElementNS('http://www.w3.org/2000/svg', tag);
    for (const [k, v] of Object.entries(attrs)) if (k.startsWith('on')) n.addEventListener(k.slice(2), v); else n.setAttribute(k, v);
    n.append(...enfants);
    return n;
  };

  const mercator = (lat) => Math.log(Math.tan(Math.PI / 4 + (lat * Math.PI) / 360)) * (180 / Math.PI);
  const HAUT = mercator(57);
  const xy = (lon, lat) => [(lon + 11.5) * 22, (HAUT - mercator(lat)) * 22];
  const lonLat = (x, y) => [x / 22 - 11.5, (Math.atan(Math.exp(((HAUT - y / 22) * Math.PI) / 180)) * 360) / Math.PI - 90];
  const VUES = { france: [306, 376, 356], europe: [330, 430, 640] };
  const LOIN = 760; // largeur la plus grande
  const pres = () => (detail === false ? 9 : 0.35); // largeur la plus petite : 30 km, ou 1 km avec la carte détaillée
  const DETAIL = 6; // zoom (celui d'OpenStreetMap) à partir duquel la carte détaillée prend le relais : le 3e cran de molette
  const AVANCE = 0.6; // elle se prépare un peu avant, pour être prête à ce moment-là

  // Noms de régions, vus de loin seulement
  const REGIONS = [['Bordeaux', -0.5, 45.4], ['Loire', 0.4, 47.75], ['Bourgogne', 4.2, 47.65], ['Rhône', 4.3, 44.95], ['Provence', 6.4, 44.3], ['Languedoc', 2.9, 43.55], ['Alsace', 7.1, 48.85], ['Champagne', 4.2, 48.35],
    ['Sud-Ouest', 0.9, 43.75], ['Corse', 9.1, 41.9], ['Beaujolais', 4.0, 46.1], ['Toscane', 12.0, 42.6], ['Piémont', 8.0, 44.8], ['Rioja', -2.5, 42.4], ['Douro', -7.6, 41.2], ['Moselle', 7.0, 49.8], ['Catalogne', 1.4, 41.6], ['Sicile', 14.1, 37.6]]
    .map(([nom, lon, lat]) => [nom, ...xy(lon, lat)]);
  // Largeur de la vue => habitants qu'il faut pour voir le nom d'une ville
  const SEUILS = [[500, 1.5e6], [300, 400000], [200, 150000], [120, 100000], [60, 20000], [40, 5000], [24, 1500], [0, 0]];
  const VILLES = 200; // en dessous de cette largeur, on demande les villes d'au moins 20 000 habitants
  const CARRES = 60; // en dessous de cette largeur, on demande les petites villes et les villages

  const monde = $('monde');
  const carte = $('carte');
  let vue = VUES.france;
  let cave = true; // seulement les vins encore en cave
  let couleurs = [];
  let choisi = null; // clé du lieu ouvert
  let taille = [1, 1];

  /* ---------- Les lieux et leurs vins ---------- */

  const lieuDe = (v) => v.lieu && (v.lieu.lon === null ? 'hors ' + norm(v.lieu.nom)
    : v.lieu.par === 'adresse' ? v.lieu.lon + ' ' + v.lieu.lat : v.lieu.lon.toFixed(2) + ' ' + v.lieu.lat.toFixed(2));
  for (const v of D.vins) {
    v.cle = lieuDe(v);
    v.detail = [v.app, v.m || 'sans millésime'].filter(Boolean).join(', ');
    v.cherche = norm([v.nom, v.app, v.region, v.pays, v.m, D.couleurs[v.c].nom, v.lieu && v.lieu.nom, ...v.chez.map((c) => D.contacts[c].nom)].join(' '));
  }
  let lieux = [];
  let perdus = []; // vins sans lieu
  const trier = () => {
    const mots = norm($('recherche').value).split(/\s+/).filter(Boolean);
    const vus = D.vins.map((v) => ({ v, n: cave ? v.stock : v.achete })).filter(({ v, n }) => n > 0 && (!couleurs.length || couleurs.includes(v.c)) && mots.every((m) => v.cherche.includes(m)));
    const par = new Map();
    perdus = [];
    for (const x of vus) {
      if (!x.v.cle) { perdus.push(x); continue; }
      if (!par.has(x.v.cle)) {
        const { nom, lon, lat } = x.v.lieu;
        const [px, py] = lon === null ? [null, null] : xy(lon, lat);
        par.set(x.v.cle, { cle: x.v.cle, nom, x: px, y: py, vins: [], n: 0 });
      }
      const l = par.get(x.v.cle);
      l.vins.push(x);
      l.n += x.n;
    }
    lieux = [...par.values()].sort((a, b) => b.n - a.n);
    for (const l of lieux) l.vins.sort((a, b) => b.n - a.n);
    if (choisi && !par.has(choisi)) choisi = null;
  };

  /* ---------- Les noms des villes ---------- */

  let villes = []; // [nom, x, y, habitants], des plus peuplées aux moins peuplées
  const vuesVilles = new Set();
  const demandes = new Set();
  const charger = (adresse) => {
    if (demandes.has(adresse)) return;
    demandes.add(adresse);
    fetch(adresse).then((r) => { if (!r.ok) throw new Error(); return r.json(); }).then((liste) => {
      for (const [nom, lon, lat, hab] of liste) {
        const cle = nom + lon + lat;
        if (vuesVilles.has(cle)) continue;
        vuesVilles.add(cle);
        villes.push([nom, ...xy(lon, lat), hab]);
      }
      villes.sort((a, b) => b[3] - a[3]);
      dessinerBientot();
    }).catch(() => { setTimeout(() => demandes.delete(adresse), 5000); }); // sans réseau : on réessaiera au prochain geste
  };
  let attente = 0;
  const chargerCarres = () => {
    clearTimeout(attente);
    if (!net && vue[2] <= VILLES) charger('carte-noms.php' + V + '&villes=1');
    if (detail !== false || vue[2] > CARRES) return;
    attente = setTimeout(() => { // seulement quand la carte s'arrête
      const [x0, y0, l, h] = cadre();
      const [ouest, nord] = lonLat(x0, y0);
      const [est, sud] = lonLat(x0 + l, y0 + h);
      const pair = (n) => Math.floor(n / 2) * 2;
      for (let lon = pair(ouest); lon <= est; lon += 2) for (let lat = pair(sud); lat <= nord; lat += 2) charger('carte-noms.php' + V + '&carre=' + lon + ',' + lat);
    }, 150);
  };

  /* ---------- La carte détaillée ---------- */

  let detail = null; // null : pas demandée ; 'attente' : elle se charge ; false : indisponible ; sinon { placer, enlever }
  let net = false; // vrai quand elle est affichée
  const script = (adresse) => new Promise((ok, non) => { document.head.append(el('script', { src: adresse + V, onload: ok, onerror: non })); });
  let outil = null;
  const chargerOutil = () => { outil = outil || Promise.all([script('assets/maplibre/maplibre-gl.js'), script('assets/js/cave-detail.js')]).catch((e) => { outil = null; throw e; }); return outil; };
  const montrerDetail = (oui) => { net = oui; monde.classList.toggle('monde--net', oui); dessinerBientot(); };
  const sansDetail = () => {
    if (detail && detail.enlever) detail.enlever();
    detail = false;
    montrerDetail(false);
    setTimeout(() => { if (detail === false) { detail = null; dessinerBientot(); } }, 60000); // nouvel essai plus tard
  };
  const lancerDetail = () => {
    detail = 'attente';
    chargerOutil().then(() => window.mmDetail($('detail'), centre(), () => montrerDetail(true), sansDetail)).then((d) => { detail = d; dessinerBientot(); }).catch(sansDetail);
  };
  const centre = () => ({ center: lonLat(vue[0], vue[1]), zoom: zoom() });

  /* ---------- Dessin ---------- */

  const unite = () => vue[2] / Math.min(...taille); // unités de la carte pour un pixel
  const cadre = () => { const u = unite(); return [vue[0] - (taille[0] * u) / 2, vue[1] - (taille[1] * u) / 2, taille[0] * u, taille[1] * u]; };
  const zoom = () => Math.log2((360 * 22) / (512 * unite()));
  const rayon = (n) => 14 + Math.min(7, n / 3);
  const foncee = (hex) => { const [r, v, b] = [1, 3, 5].map((i) => parseInt(hex.slice(i, i + 2), 16)); return r * 0.3 + v * 0.59 + b * 0.11 < 140; };

  // Les pastilles qui se toucheraient n'en font qu'une
  const grouper = () => {
    const u = unite();
    const groupes = [];
    for (const l of lieux) {
      if (l.x === null) continue;
      const g = groupes.find((x) => Math.hypot(x.x - l.x, x.y - l.y) / u < rayon(x.n) + rayon(l.n) + 2);
      if (g) { g.lieux.push(l); g.n += l.n; } else groupes.push({ x: l.x, y: l.y, n: l.n, lieux: [l] });
    }
    return groupes;
  };
  const allerGroupe = (g) => {
    // On s'approche jusqu'à ce que les lieux se séparent
    const loin = Math.max(...g.lieux.map((l) => Math.hypot(l.x - g.x, l.y - g.y)));
    if (vue[2] > pres() * 1.2 && loin > 0) {
      const xs = g.lieux.map((l) => l.x);
      const ys = g.lieux.map((l) => l.y);
      const large = Math.max(Math.max(...xs) - Math.min(...xs), Math.max(...ys) - Math.min(...ys));
      aller((Math.max(...xs) + Math.min(...xs)) / 2, (Math.max(...ys) + Math.min(...ys)) / 2, Math.min(vue[2] * 0.6, large * 1.8));
    } else choisir(g.lieux[(g.lieux.findIndex((l) => l.cle === choisi) + 1) % g.lieux.length].cle);
  };

  const dessiner = () => {
    const [x0, y0, l, h] = cadre();
    const u = unite();
    const boite = [x0, y0, l, h].map((n) => n.toFixed(6)).join(' ');
    carte.setAttribute('viewBox', boite);
    const z = zoom();
    const loin = z < DETAIL;
    const bientot = z >= DETAIL - AVANCE;
    if (z >= DETAIL - 1 && detail === null) { if (bientot) lancerDetail(); else chargerOutil().catch(() => {}); }
    monde.classList.toggle('monde--pres', net && !loin);
    if (!net || z < DETAIL + 2) $('fond').setAttribute('viewBox', boite); // plus près, la carte détaillée le cache
    document.querySelectorAll('[data-vue]').forEach((b) => b.setAttribute('aria-pressed', String(VUES[b.dataset.vue].every((n, i) => n === vue[i]))));

    const groupes = grouper();
    if (bientot && detail && detail.placer) detail.placer(centre(), groupes.map((g) => lonLat(g.x, g.y)));
    const pris = groupes.map((g) => { const r = (rayon(g.n) + 5) * u; return [g.x - r, g.y - r, g.x + r, g.y + r]; });
    const libre = (b) => { if (pris.some((p) => p[0] < b[2] && p[2] > b[0] && p[1] < b[3] && p[3] > b[1])) return false; pris.push(b); return true; };
    const dedans = (x, y) => x > x0 && x < x0 + l && y > y0 && y < y0 + h;

    // Régions, puis villes de la plus grande à la plus petite : un nom qui en toucherait un autre attend le prochain zoom
    const noms = [];
    const muet = net && !loin; // la carte détaillée écrit les noms elle-même
    if (vue[2] > 110 && !muet) {
      for (const [nom, x, y] of REGIONS) {
        const d = nom.length * 3.9 * u;
        if (dedans(x, y) && libre([x - d, y - 13 * u, x + d, y + 4 * u])) noms.push(svg('text', { class: 'monde__region', x, y, 'font-size': 14 * u, 'text-anchor': 'middle' }, nom));
      }
    }
    const seuil = SEUILS.find(([w]) => vue[2] > w)[1];
    for (const [nom, x, y, hab] of muet ? [] : villes) {
      if (hab < seuil || noms.length > 160) break;
      if (!dedans(x, y)) continue;
      const t = (hab >= 100000 ? 15 : hab >= 10000 ? 14 : 13) * u;
      const large = nom.length * t * 0.54;
      const places = [[x + 6 * u, 'start', x - 4 * u, x + 6 * u + large], [x - 6 * u, 'end', x - 6 * u - large, x + 4 * u]];
      const place = places.find(([, , g, d]) => libre([g, y - 9 * u, d, y + 8 * u]));
      if (place) noms.push(svg('circle', { class: 'monde__point', cx: x, cy: y, r: (hab >= 100000 ? 3 : 2.2) * u }), svg('text', { class: 'monde__ville', x: place[0], y: y + 0.34 * t, 'font-size': t, 'text-anchor': place[1], 'stroke-width': 3 * u }, nom));
    }
    $('noms').replaceChildren(...noms);

    const avant = document.activeElement && document.activeElement.dataset ? document.activeElement.dataset.lieu : null;
    $('pastilles').replaceChildren(...groupes.map((g) => {
      const parCouleur = {};
      for (const x of g.lieux.flatMap((k) => k.vins)) parCouleur[x.v.c] = (parCouleur[x.v.c] || 0) + x.n;
      const [c1, c2] = Object.entries(parCouleur).sort((a, b) => b[1] - a[1]).map(([c]) => D.couleurs[c].p);
      const r = rayon(g.n);
      const plusieurs = g.lieux.length > 1;
      const nom = plusieurs ? g.lieux[0].nom + ' et ' + pluriel(g.lieux.length - 1, 'autre') + ' lieu' + (g.lieux.length > 2 ? 'x' : '') : g.lieux[0].nom;
      const agir = () => { if (!glisse) { if (plusieurs) allerGroupe(g); else choisir(g.lieux[0].cle); } };
      return svg('g', {
        class: 'monde__lieu' + (g.lieux.some((k) => k.cle === choisi) ? ' monde__lieu--on' : ''), role: 'button', tabindex: 0, 'data-lieu': g.lieux[0].cle, 'aria-label': nom + ', ' + pluriel(g.n, 'bouteille'),
        transform: 'translate(' + g.x + ' ' + g.y + ') scale(' + u + ')', onclick: agir, onkeydown: (ev) => { if (ev.key === 'Enter' || ev.key === ' ') { ev.preventDefault(); glisse = false; agir(); } },
      },
      svg('circle', { r: 23, fill: 'transparent' }), svg('circle', { class: 'monde__halo', r: r + 4.5 }), ...(plusieurs ? [svg('circle', { class: 'monde__groupe', r: r + 8 })] : []),
      svg('circle', { r, fill: c1, stroke: c2 || c1, 'stroke-width': 4 }), svg('text', { y: 5.5, 'text-anchor': 'middle', 'font-size': g.n > 99 ? 14 : 16, 'font-weight': 700, fill: foncee(c1) ? '#fff' : '#2a1d17' }, String(g.n)));
    }));
    if (avant) { const n = [...$('pastilles').children].find((x) => x.dataset.lieu === avant); if (n) n.focus({ preventScroll: true }); }
    chargerCarres();
  };
  let image = 0;
  const dessinerBientot = () => { if (!image) image = requestAnimationFrame(() => { image = 0; dessiner(); }); };

  /* ---------- Bouger et zoomer ---------- */

  const borner = (n, a, b) => Math.max(a, Math.min(b, n));
  const aller = (x, y, w) => { vue = [borner(x, 0, 780), borner(y, 0, 740), borner(w, pres(), LOIN)]; dessinerBientot(); };
  // Zoome en gardant sous le doigt (ou la souris) le même point de la carte
  const zoomer = (k, px = taille[0] / 2, py = taille[1] / 2) => {
    const w = borner(vue[2] * k, pres(), LOIN);
    const d = (vue[2] - w) / Math.min(...taille);
    aller(vue[0] + (px - taille[0] / 2) * d, vue[1] + (py - taille[1] / 2) * d, w);
  };
  const doigts = new Map();
  let glisse = false; // vrai si la carte a bougé : le clic qui suit n'ouvre rien
  const ici = (ev) => { const r = monde.getBoundingClientRect(); return [ev.clientX - r.left, ev.clientY - r.top]; };
  carte.addEventListener('pointerdown', (ev) => { if (!doigts.size) glisse = false; doigts.set(ev.pointerId, ici(ev)); });
  window.addEventListener('pointermove', (ev) => {
    const avant = doigts.get(ev.pointerId);
    if (!avant) return;
    const p = ici(ev);
    if (doigts.size === 1) {
      if (!glisse && Math.hypot(p[0] - avant[0], p[1] - avant[1]) < 6) return;
      glisse = true;
      const u = unite();
      aller(vue[0] - (p[0] - avant[0]) * u, vue[1] - (p[1] - avant[1]) * u, vue[2]);
    } else {
      glisse = true;
      const autre = [...doigts].find(([id]) => id !== ev.pointerId)[1];
      zoomer(Math.hypot(avant[0] - autre[0], avant[1] - autre[1]) / Math.max(1, Math.hypot(p[0] - autre[0], p[1] - autre[1])), autre[0], autre[1]);
    }
    doigts.set(ev.pointerId, p);
  });
  for (const e of ['pointerup', 'pointercancel']) window.addEventListener(e, (ev) => doigts.delete(ev.pointerId));
  carte.addEventListener('wheel', (ev) => { ev.preventDefault(); zoomer(Math.exp(borner(ev.deltaY * (ev.deltaMode ? 30 : 1), -150, 150) / 400), ...ici(ev)); }, { passive: false });
  carte.addEventListener('dblclick', (ev) => { if (!ev.target.closest('.monde__lieu')) zoomer(0.5, ...ici(ev)); });
  // Les boutons zooment autour du lieu ouvert, s'il est visible
  const bouton = (k) => () => {
    const l = lieux.find((x) => x.cle === choisi && x.x !== null);
    const [x0, y0, large, haut] = cadre();
    if (l && l.x > x0 && l.x < x0 + large && l.y > y0 && l.y < y0 + haut) zoomer(k, (l.x - x0) / unite(), (l.y - y0) / unite()); else zoomer(k);
  };
  $('plus').addEventListener('click', bouton(0.5));
  $('moins').addEventListener('click', bouton(2));
  document.querySelectorAll('[data-vue]').forEach((b) => b.addEventListener('click', () => { vue = VUES[b.dataset.vue]; dessinerBientot(); }));

  /* ---------- À côté de la carte ---------- */

  const PAR = { main: 'Lieu choisi à la main.', adresse: 'Placé à l\'adresse du vigneron.', vigneron: 'Placé dans la ville du vigneron.', appellation: 'Placé au milieu de l\'appellation.', region: 'Placé au milieu de la région.', pays: 'Placé au milieu du pays.' };
  const pastille = (c) => el('span', { class: 'pastille-vin', style: 'background:' + D.couleurs[c].p });
  const fleche = () => el('span', { class: 'monde__fleche', 'aria-hidden': 'true' });

  function choisir(cle) {
    choisi = cle;
    const l = lieux.find((x) => x.cle === cle);
    if (l && l.x !== null) {
      // La pastille doit être visible, et séparée de ses voisines
      const [x0, y0, large, haut] = cadre();
      const pres = Math.min(...lieux.filter((k) => k !== l && k.x !== null).map((k) => Math.hypot(k.x - l.x, k.y - l.y)));
      const seul = grouper().some((g) => g.lieux.length === 1 && g.lieux[0] === l);
      const m = 30 * unite();
      if (!seul) aller(l.x, l.y, Math.min(vue[2], (pres * Math.min(...taille)) / 46));
      else if (l.x < x0 + m || l.x > x0 + large - m || l.y < y0 + m || l.y > y0 + haut - m) aller(l.x, l.y, vue[2]);
    }
    rendre();
  }

  const rendreCote = () => {
    const l = lieux.find((x) => x.cle === choisi);
    if (l) {
      const pars = [...new Set(l.vins.map(({ v }) => v.lieu.par))];
      $('cote').replaceChildren(el('section', { class: 'carte-blanche carte-blanche--gauche carte-vin' },
        el('div', { class: 'carte-vin__tete' }, el('h2', {}, l.nom), el('button', { type: 'button', class: 'fermer', 'aria-label': 'Fermer ' + l.nom, onclick: () => { choisi = null; rendre(); } }, '×')),
        el('p', { class: 'petit' }, l.x === null ? l.vins[0].v.pays + ', hors de la carte.' : pars.map((p) => PAR[p]).join(' ')),
        l.vins.map(({ v, n }) => el('div', { class: 'monde__vin' },
          el('div', { class: 'achat' }, el('a', { class: 'achat__vin', href: 'vin.php?id=' + v.id }, pastille(v.c), el('span', {}, el('strong', {}, v.nom), el('span', { class: 'petit' }, v.detail))), el('strong', {}, '× ' + n)),
          v.chez.map((c) => el('a', { class: 'monde__chez', href: 'contact.php?id=' + c }, el('img', { src: 'assets/icones/couleur/' + D.contacts[c].icone + '.svg', alt: '', width: 26, height: 26 }), el('span', {}, D.contacts[c].nom), fleche())),
          el('button', { type: 'button', class: 'lien-bouton', onclick: () => demander(v) }, 'Changer le lieu')))));
      return;
    }
    const sousTitre = (k) => {
      const { v } = k.vins[0];
      if (v.lieu.par === 'adresse') return v.lieu.chez;
      if (k.x === null) return [v.pays, 'hors de la carte'].filter(Boolean).join(', ');
      const r = v.region && norm(v.region) !== norm(k.nom) ? v.region : '';
      return [r, v.pays && norm(v.pays) !== 'france' && norm(v.pays) !== norm(k.nom) ? v.pays : ''].filter(Boolean).join(', ') || pluriel(k.vins.length, 'vin');
    };
    const vide = !lieux.length && !perdus.length;
    $('cote').replaceChildren(...[
      (lieux.length || vide) && el('section', { class: 'carte-blanche carte-blanche--gauche carte-vin' }, el('h2', {}, 'Mes vins viennent de…'),
        el('div', {}, lieux.map((k) => el('button', { type: 'button', class: 'monde__ligne', onclick: () => choisir(k.cle) }, pastille(k.vins[0].v.c), el('span', {}, el('strong', {}, k.nom), el('span', { class: 'petit' }, sousTitre(k))), el('strong', {}, String(k.n))))),
        vide && el('p', {}, D.vins.length ? 'Aucun vin ne correspond.' : 'Il n\'y a pas encore de vin dans la cave.')),
      perdus.length > 0 && el('section', { class: 'a-ranger' }, el('h2', {}, perdus.length > 1 ? perdus.length + ' vins sans lieu' : '1 vin sans lieu'), el('p', { class: 'petit' }, 'MiamMiam n\'a pas trouvé d\'où ' + (perdus.length > 1 ? 'ils viennent.' : 'il vient.')),
        perdus.map(({ v }) => el('div', { class: 'achat' }, el('a', { class: 'achat__vin', href: 'vin.php?id=' + v.id }, pastille(v.c), el('span', {}, el('strong', {}, v.nom), el('span', { class: 'petit' }, v.detail))), el('button', { type: 'button', class: 'mini', 'aria-label': 'Placer ' + v.nom, onclick: () => demander(v) }, 'Placer')))),
    ].filter(Boolean));
  };
  const rendre = () => {
    trier();
    $('filtres').replaceChildren(bulle('Encore en cave', cave, () => { cave = !cave; rendre(); }),
      ...Object.entries(D.couleurs).filter(([k]) => couleurs.includes(k) || D.vins.some((v) => v.c === k)).map(([k, c]) => bulle(c.nom, couleurs.includes(k), () => { couleurs = couleurs.includes(k) ? couleurs.filter((x) => x !== k) : [...couleurs, k]; rendre(); }, pastille(k))));
    rendreCote();
    dessinerBientot();
  };
  $('recherche').addEventListener('input', () => { choisi = null; rendre(); });

  /* ---------- Choisir le lieu à la main ---------- */

  let vin = null;
  let numero = 0;
  let pause = 0;
  const erreur = (texte) => { $('lieu-erreur').textContent = texte; $('lieu-erreur').hidden = !texte; };
  function demander(v) {
    vin = v;
    $('lieu-vin').textContent = v.nom;
    $('lieu-detail').textContent = v.detail;
    $('lieu-texte').value = '';
    $('lieu-propos').replaceChildren();
    $('lieu-auto').hidden = !v.lieu || v.lieu.par !== 'main';
    erreur('');
    ouvrir('lieu');
    $('lieu-texte').focus();
  }
  const enregistrer = (nom, lon, lat) => window.mmApi('cave-lieu', { id: vin.id, lieu: nom, lon, lat }).then(() => { location.href = 'cave-carte.php?vin=' + vin.id; }, (e) => erreur('Pas enregistré : ' + e.message));
  const proposer = () => {
    const q = $('lieu-texte').value.trim();
    const n = ++numero;
    if (q.length < 2) { $('lieu-propos').replaceChildren(); return; }
    fetch('carte-noms.php' + V + '&q=' + encodeURIComponent(q)).then((r) => r.json()).then((liste) => {
      if (n !== numero) return; // une réponse plus récente arrive
      erreur('');
      $('lieu-propos').replaceChildren(...(liste.length ? liste.map(([nom, ou, lon, lat]) => el('button', { type: 'button', class: 'monde__chez', onclick: () => enregistrer(nom, lon, lat) }, el('span', {}, nom, ' ', el('span', { class: 'petit' }, ou)), fleche())) : [el('p', { class: 'petit' }, 'Aucun lieu trouvé. Essaie une ville proche.')]));
    }).catch(() => { if (n === numero) erreur('La recherche demande une connexion à internet.'); });
  };
  $('lieu-texte').addEventListener('input', () => { clearTimeout(pause); pause = setTimeout(proposer, 200); });
  $('form-lieu').addEventListener('submit', (ev) => { ev.preventDefault(); const b = $('lieu-propos').querySelector('button'); if (b) b.focus(); else proposer(); });
  $('lieu-auto').addEventListener('click', () => enregistrer('', null, null));

  /* ---------- Départ ---------- */

  new ResizeObserver(() => { taille = [monde.clientWidth || 1, monde.clientHeight || 1]; dessinerBientot(); }).observe(monde);
  taille = [monde.clientWidth || 1, monde.clientHeight || 1];
  const F = window.mmFond;
  $('fond').replaceChildren(svg('clipPath', { id: 'cote-terre' }, svg('path', { d: F.terre })), svg('path', { d: F.terre, class: 'monde__terre' }),
    svg('image', { href: 'assets/relief.webp' + V, x: -52, y: -84, width: 900, height: 952, preserveAspectRatio: 'none', 'clip-path': 'url(#cote-terre)' }),
    svg('path', { d: F.terre, class: 'monde__rivage' }), svg('path', { d: F.bords, class: 'monde__bords' }), svg('path', { d: F.fleuves, class: 'monde__fleuves' }), svg('path', { d: F.france, class: 'monde__contour' }));
  charger('carte-noms.php' + V);
  const demande = D.vins.find((v) => v.id === Number(new URLSearchParams(location.search).get('vin')));
  if (location.search) history.replaceState(null, '', 'cave-carte.php');
  if (demande && demande.cle) {
    if (!demande.stock) cave = false;
    trier();
    choisir(demande.cle);
  } else rendre();
})();

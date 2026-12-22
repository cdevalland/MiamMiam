// MiamMiam — page Recettes : recherche, pop-up Filtrer, options d'affichage, tuiles.
//
// Règle du filtre :
//  - dans un groupe, les bulles allumées s'additionnent (OU) ;
//  - d'un groupe à l'autre, elles se combinent (ET) ;
//  - un groupe tout allumé ou tout éteint ne filtre pas.
// Le filtre par défaut et les options d'affichage sont enregistrés pour chaque membre.

(() => {
  const D = JSON.parse(document.getElementById('donnees-recettes').textContent);
  const $ = (id) => document.getElementById(id);
  const norm = (s) => String(s).toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');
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
  const dire = (t) => window.mmMessage && window.mmMessage(t);
  const pluriel = (n, un, plus) => n + ' ' + (n > 1 ? plus : un);

  /* ---------- Les groupes du filtre ---------- */

  const G = [];
  G.push({ cle: 'auteur', nom: 'Auteur', icone: 'assets/icones/couleur/personne.svg', fond: '#fde3dc', bord: '#e8452c', limite: 0,
    libelles: D.auteurs.map((a) => ({ id: a.id, nom: a.moi ? a.nom + ' (moi)' : a.nom, court: a.moi ? 'moi' : a.nom })) });
  const groupeDuLibelle = {};
  for (const g of D.groupes) {
    G.push({ cle: 'g' + g.id, code: g.code, nom: g.nom, icone: g.icone, fond: g.fond, bord: g.bord, limite: g.limite, allume: g.allume,
      libelles: g.libelles.map((l) => ({ id: l.id, nom: l.nom, court: l.nom, icone: l.icone, fondPlat: l.fond })) });
    for (const l of g.libelles) groupeDuLibelle[l.id] = g;
  }
  G.push({ cle: 'note', nom: 'Ma note', icone: 'assets/icones/couleur/etoile.svg', fond: '#dfeefb', bord: '#3b82c4', limite: 0,
    libelles: [{ id: 5, nom: '★★★★★', court: '5★' }, { id: 4, nom: '4★ et plus', court: '4★+' }, { id: 3, nom: '3★ et plus', court: '3★+' }, { id: 0, nom: 'Pas encore notée', court: 'pas notée' }] });
  const GP = Object.fromEntries(G.map((g) => [g.cle, g]));
  const groupeType = G.find((g) => g.code === 'type');
  const groupeSource = G.find((g) => g.code === 'source');
  const libelleParId = {};
  for (const g of G) if (g.cle.startsWith('g')) for (const l of g.libelles) libelleParId[l.id] = l;

  // Chaque recette, préparée pour la recherche
  const R = D.recettes.map((r) => ({ ...r, cherche: norm(r.titre + ' ' + r.desc + ' ' + r.ingr.join(' ')), ingrN: r.ingr.map(norm), libSet: new Set(r.libs) }));

  const colle = (r, g, id) => {
    if (g.cle === 'auteur') return r.a === id;
    if (g.cle === 'note') return id === 0 ? r.note == null : r.note != null && (id === 5 ? r.note === 5 : r.note >= id);
    return r.libSet.has(id);
  };

  /* ---------- Filtres : défaut, lecture, écriture ---------- */

  const tous = (g) => g.libelles.map((l) => l.id);
  const defautUsine = () => {
    const sel = {};
    for (const g of G) sel[g.cle] = g.cle === 'auteur' ? [D.moi] : g.cle === 'note' ? [] : (g.allume ? tous(g) : []);
    return { sel, ingr: [] };
  };
  // Format enregistré : '*' = tout allumé (les libellés créés plus tard le seront aussi)
  const lire = (f) => {
    const base = defautUsine();
    if (!f || typeof f !== 'object' || !f.sel) return base;
    for (const g of G) {
      const v = f.sel[g.cle];
      if (v === '*') base.sel[g.cle] = tous(g);
      else if (Array.isArray(v)) { const ok = new Set(tous(g)); base.sel[g.cle] = v.map(Number).filter((x) => ok.has(x)); }
    }
    base.ingr = Array.isArray(f.ingr) ? f.ingr.filter((i) => i && i.t).map((i) => ({ t: String(i.t), m: i.m === 'sans' ? 'sans' : 'avec' })) : [];
    return base;
  };
  const ecrire = (f) => {
    const sel = {};
    for (const g of G) sel[g.cle] = f.sel[g.cle].length === g.libelles.length && g.libelles.length ? '*' : f.sel[g.cle];
    return { sel, ingr: f.ingr };
  };
  const copie = (f) => JSON.parse(JSON.stringify(f));

  const aff0 = { disp: 'tuiles', tri: 'titre', voir: { lib: true, img: true, src: false, desc: true, note: true } };
  const affSauve = D.reglages.affichage || {};
  const etat = {
    def: lire(D.reglages.filtre),
    app: null, brou: null,
    q: '',
    aff: { ...aff0, ...affSauve, voir: { ...aff0.voir, ...(affSauve.voir || {}) } },
    graine: Math.floor(Math.random() * 1e6),
    sel: false, choisis: new Set(),
    plie: {}, deplie: {},
  };
  etat.app = copie(etat.def);

  const actif = (g, f) => { const n = f.sel[g.cle].length; return n > 0 && n < g.libelles.length; };
  const passe = (r, f, sauf) => {
    if (etat.q && !r.cherche.includes(etat.q)) return false;
    for (const i of f.ingr) {
      const t = norm(i.t);
      const a = r.ingrN.some((x) => x.includes(t));
      if ((i.m === 'avec') !== a) return false;
    }
    for (const g of G) {
      if (g.cle === sauf || !actif(g, f)) continue;
      if (!f.sel[g.cle].some((id) => colle(r, g, id))) return false;
    }
    return true;
  };

  /* ---------- Liste des recettes ---------- */

  const hasard = (id) => ((id * 9301 + etat.graine * 49297) % 233280);
  const trier = (liste) => {
    const parTitre = (x, y) => x.titre.localeCompare(y.titre, 'fr', { sensitivity: 'base' });
    if (etat.aff.tri === 'recent') liste.sort((x, y) => (y.cree > x.cree ? 1 : y.cree < x.cree ? -1 : 0));
    else if (etat.aff.tri === 'note') liste.sort((x, y) => (y.note || 0) - (x.note || 0) || parTitre(x, y));
    else if (etat.aff.tri === 'hasard') liste.sort((x, y) => hasard(x.id) - hasard(y.id));
    else liste.sort(parTitre);
    return liste;
  };

  const typeDe = (r) => groupeType && groupeType.libelles.find((l) => r.libSet.has(l.id));
  const tuile = (r) => {
    const v = etat.aff.voir;
    const type = typeDe(r);
    const choisie = etat.choisis.has(r.id);
    const libs = r.libs.map((id) => libelleParId[id]).filter((l) => l && (!groupeSource || !groupeSource.libelles.includes(l)));
    const source = groupeSource && groupeSource.libelles.find((l) => r.libSet.has(l.id));
    const a = el('a', { class: 'tuile-recette' + (choisie ? ' tuile-recette--choisie' : ''), href: 'recette.php?id=' + r.id,
      'aria-pressed': etat.sel ? String(choisie) : null,
      onclick: (ev) => {
        if (!etat.sel) return;
        ev.preventDefault();
        if (choisie) etat.choisis.delete(r.id); else etat.choisis.add(r.id);
        rendreListe();
      } },
      v.img ? el('span', { class: 'tuile-recette__img', style: 'background:' + ((type && type.fondPlat) || '#fde3dc') },
        r.photo ? el('img', { class: 'photo-pleine', src: r.photo, alt: '', loading: 'lazy' })
          : el('img', { src: (type && type.icone) || D.defaut_icone, alt: '', width: 96, height: 96, loading: 'lazy' })) : null,
      el('span', { class: 'tuile-recette__texte' },
        el('strong', {}, r.titre),
        r.a !== D.moi ? el('span', { class: 'petit' }, 'de ' + r.auteur) : null,
        r.privee ? el('span', { class: 'petit' }, '🔒 Privée') : null,
        v.desc && r.desc ? el('span', { class: 'tuile-recette__desc' }, r.desc) : null,
        v.src && source ? el('span', { class: 'petit' }, 'Source : ' + source.nom) : null,
        v.note ? el('span', { class: 'etoiles', 'aria-label': r.note ? 'Ma note : ' + r.note + ' sur 5' : 'Pas encore notée' },
          r.note ? '★'.repeat(r.note) + '☆'.repeat(5 - r.note) : 'Pas encore notée') : null,
        v.lib && libs.length ? el('span', { class: 'tuile-recette__libs' }, libs.slice(0, 4).map((l) => el('span', { class: 'lib' }, l.nom))) : null),
      etat.sel ? el('span', { class: 'case-ronde', 'aria-hidden': 'true' }, choisie ? '✓' : '') : null);
    return a;
  };

  const resume = (g, s) => {
    const nom = (id) => (g.libelles.find((l) => l.id === id) || {}).court || '';
    if (s.length <= g.libelles.length / 2) return g.nom + ' : ' + s.slice(0, 3).map(nom).join(', ') + (s.length > 3 ? ' +' + (s.length - 3) : '');
    const m = tous(g).filter((id) => !s.includes(id));
    return g.nom + ' : sauf ' + m.slice(0, 3).map(nom).join(', ') + (m.length > 3 ? ' +' + (m.length - 3) : '');
  };

  const puce = (txt, fond, bord, retirer) => el('span', { class: 'puce', style: `background:${fond};border-color:${bord}` },
    txt, el('button', { type: 'button', 'aria-label': 'Retirer ce filtre : ' + txt, onclick: retirer }, '×'));

  const rendreListe = () => {
    const f = etat.app;
    const res = trier(R.filter((r) => passe(r, f)));
    const grille = $('grille');
    grille.className = 'grille-recettes' + (etat.aff.disp === 'liste' ? ' grille-recettes--liste' : '') + (etat.sel ? ' grille-recettes--selection' : '');
    grille.replaceChildren(...res.map(tuile));

    // Puces des filtres actifs
    const puces = [el('strong', { class: 'puces__nb' }, pluriel(res.length, 'recette', 'recettes'))];
    for (const g of G) if (actif(g, f)) puces.push(puce(resume(g, f.sel[g.cle]), g.fond, g.bord, () => { f.sel[g.cle] = tous(g); rendreListe(); }));
    f.ingr.forEach((i, k) => puces.push(puce(i.m + ' ' + i.t, i.m === 'avec' ? '#dff3e8' : '#fde3dc', i.m === 'avec' ? '#3aa66a' : '#c0392b', () => { f.ingr.splice(k, 1); rendreListe(); })));
    const nbActifs = puces.length - 1;
    if (nbActifs > 1) puces.push(el('button', { type: 'button', class: 'lien-bouton lien-bouton--rouge', onclick: () => {
      for (const g of G) f.sel[g.cle] = tous(g);
      f.ingr = [];
      rendreListe();
    } }, 'Tout effacer'));
    $('puces').replaceChildren(...puces);
    $('badge-filtre').hidden = !nbActifs;
    $('badge-filtre').textContent = nbActifs || '';

    // Liste vide
    const vide = res.length === 0;
    $('vide').hidden = !vide;
    if (vide) {
      const aucune = R.length === 0;
      $('vide-titre').textContent = aucune ? 'Pas encore de recette' : 'Aucune recette ne correspond';
      $('vide-texte').textContent = aucune ? 'Touche le bouton + pour ajouter la première.' : 'Allume d\'autres bulles dans le filtre, ou efface la recherche.';
      $('vide-bouton').hidden = aucune;
    }

    // Barre de sélection
    $('barre-selection').hidden = !etat.sel;
    $('txt-selection').textContent = pluriel(etat.choisis.size, 'recette sélectionnée', 'recettes sélectionnées') + ' · touche les tuiles';
  };

  /* ---------- Fenêtres (pop-up) ---------- */

  let ouverte = null;
  let avant = null;
  const ouvrir = (id) => {
    avant = document.activeElement;
    ouverte = $(id);
    ouverte.hidden = false;
    document.body.classList.add('fige');
    (ouverte.querySelector('[data-fermer]') || ouverte).focus();
  };
  const fermer = () => {
    if (!ouverte) return;
    ouverte.hidden = true;
    ouverte = null;
    etat.brou = null;
    document.body.classList.remove('fige');
    if (avant && avant.focus) avant.focus();
  };
  document.querySelectorAll('.voile').forEach((v) => {
    v.addEventListener('click', (ev) => { if (ev.target === v || ev.target.closest('[data-fermer]')) fermer(); });
  });
  document.addEventListener('keydown', (ev) => { if (ev.key === 'Escape' && ouverte) fermer(); });

  /* ---------- Pop-up Filtrer ---------- */

  // Ingrédients connus, du plus fréquent au plus rare (suggestions)
  const freq = {};
  for (const r of R) for (const i of new Set(r.ingr.map((x) => x.toLowerCase()))) freq[i] = (freq[i] || 0) + 1;
  const ingrConnus = Object.keys(freq).sort((a, b) => freq[b] - freq[a] || a.localeCompare(b, 'fr'));
  $('liste-ingr').replaceChildren(...ingrConnus.slice(0, 300).map((i) => el('option', { value: i })));

  const rendreFiltre = () => {
    const b = etat.brou;
    const blocs = G.map((g) => {
      if (!g.libelles.length) return null;
      const s = b.sel[g.cle];
      const plie = !!etat.plie[g.cle];
      const act = actif(g, b);
      const compte = {};
      const base = R.filter((r) => passe(r, b, g.cle));
      for (const l of g.libelles) compte[l.id] = base.filter((r) => colle(r, g, l.id)).length;
      let libelles = g.libelles.slice();
      if (g.limite) libelles.sort((x, y) => compte[y.id] - compte[x.id] || x.nom.localeCompare(y.nom, 'fr'));
      const deplie = !!etat.deplie[g.cle];
      const lim = g.limite && !deplie ? g.limite : libelles.length;
      // une bulle allumée reste visible même au-delà de la limite
      const montres = libelles.filter((l, k) => k < lim || s.includes(l.id));
      const reste = libelles.length - montres.length;
      const bulles = montres.map((l) => {
        const on = s.includes(l.id);
        return el('button', { type: 'button', class: 'bulle' + (on ? ' bulle--on' : ''), 'aria-pressed': String(on),
          style: on ? `background:${g.fond};border-color:${g.bord}` : null,
          onclick: () => { const k = s.indexOf(l.id); if (k >= 0) s.splice(k, 1); else s.push(l.id); rendreFiltre(); } },
          el('span', { class: 'bulle__coche', 'aria-hidden': 'true' }, '✓'), l.nom, el('span', { class: 'bulle__nb' }, '(' + compte[l.id] + ')'));
      });
      if (g.limite && (reste > 0 || deplie)) {
        bulles.push(el('button', { type: 'button', class: 'bulle bulle--plus', onclick: () => { etat.deplie[g.cle] = !deplie; rendreFiltre(); } },
          deplie ? 'Moins' : '+ ' + reste + (reste > 1 ? ' autres' : ' autre')));
      }
      return el('section', { class: 'filtre-groupe' },
        el('div', { class: 'filtre-groupe__tete' },
          el('button', { type: 'button', class: 'filtre-groupe__nom', 'aria-expanded': String(!plie), onclick: () => { etat.plie[g.cle] = !plie; rendreFiltre(); } },
            el('img', { src: g.icone, alt: '', width: 28, height: 28 }),
            el('span', {}, g.nom),
            el('span', { class: 'etat', style: 'background:' + (act ? g.fond : '#f6ece6') },
              act ? s.length + ' sur ' + g.libelles.length : (s.length ? 'tout · ne filtre pas' : 'rien · ne filtre pas')),
            el('svg', {}), // remplacé ci-dessous
          ),
          el('button', { type: 'button', class: 'mini', onclick: () => { b.sel[g.cle] = tous(g); rendreFiltre(); } }, 'Tout'),
          el('button', { type: 'button', class: 'mini', onclick: () => { b.sel[g.cle] = []; rendreFiltre(); } }, 'Rien')),
        plie ? null : el('div', { class: 'bulles' }, bulles));
    }).filter(Boolean);
    // Petite flèche de pliage (SVG écrit à la main, sans contenu venu de l'extérieur)
    blocs.forEach((bloc) => {
      const svg = bloc.querySelector('svg');
      const plie = bloc.querySelector('.filtre-groupe__nom').getAttribute('aria-expanded') === 'false';
      svg.outerHTML = `<svg class="fleche${plie ? ' fleche--pliee' : ''}" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#6b5a50" stroke-width="2.6" stroke-linecap="round" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg>`;
    });
    $('filtre-groupes').replaceChildren(...blocs);

    // Ingrédients avec / sans
    const ingr = b.ingr.map((i, k) => el('span', { class: 'puce puce--ingr', style: i.m === 'avec' ? 'background:#dff3e8;border-color:#3aa66a' : 'background:#fde3dc;border-color:#c0392b' },
      el('button', { type: 'button', class: 'puce__bascule', title: 'Passer de « avec » à « sans »', onclick: () => { i.m = i.m === 'avec' ? 'sans' : 'avec'; rendreFiltre(); } }, i.m + ' ' + i.t),
      el('button', { type: 'button', 'aria-label': 'Retirer cet ingrédient', onclick: () => { b.ingr.splice(k, 1); rendreFiltre(); } }, '×')));
    const deja = new Set(b.ingr.map((i) => norm(i.t)));
    const idees = ingrConnus.filter((t) => !deja.has(norm(t))).slice(0, 4);
    if (idees.length) {
      ingr.push(el('span', { class: 'petit' }, 'Idées :'));
      for (const t of idees) ingr.push(el('button', { type: 'button', class: 'bulle bulle--idee', onclick: () => ajouterIngr(t) }, '+ ' + t));
    }
    $('filtre-ingr').replaceChildren(...ingr);

    const n = R.filter((r) => passe(r, b)).length;
    const bouton = $('appliquer');
    bouton.textContent = n ? 'Voir ' + pluriel(n, 'recette', 'recettes') : 'Aucune recette';
    bouton.classList.toggle('gros-bouton--gris', !n);
  };

  const ajouterIngr = (t) => {
    t = (t || '').trim();
    if (!t || !etat.brou) return;
    if (!etat.brou.ingr.some((i) => norm(i.t) === norm(t))) etat.brou.ingr.push({ t, m: 'avec' });
    $('saisie-ingr').value = '';
    rendreFiltre();
  };
  $('form-ingr').addEventListener('submit', (ev) => { ev.preventDefault(); ajouterIngr($('saisie-ingr').value); });

  const ouvrirFiltre = () => { etat.brou = copie(etat.app); rendreFiltre(); ouvrir('filtre'); };
  $('ouvrir-filtre').addEventListener('click', ouvrirFiltre);
  $('vide-bouton').addEventListener('click', ouvrirFiltre);
  $('appliquer').addEventListener('click', () => { etat.app = copie(etat.brou); fermer(); rendreListe(); });
  $('reinit').addEventListener('click', () => { etat.brou = copie(etat.def); rendreFiltre(); dire('Filtre remis comme ton filtre par défaut.'); });
  $('enregistrer-defaut').addEventListener('click', () => {
    etat.def = copie(etat.brou);
    window.mmApi('reglages', { filtre: ecrire(etat.brou) })
      .then(() => dire('Enregistré : ce filtre s\'appliquera à chaque ouverture.'))
      .catch((e) => dire('Pas enregistré : ' + e.message));
  });

  /* ---------- Pop-up Options d'affichage ---------- */

  let minuteurSauve;
  const sauverAffichage = () => {
    clearTimeout(minuteurSauve);
    minuteurSauve = setTimeout(() => window.mmApi('reglages', { affichage: etat.aff }).catch(() => {}), 600);
  };
  const choix = (cle, val, nom) => {
    const on = etat.aff[cle] === val;
    return el('button', { type: 'button', class: 'bulle' + (on ? ' bulle--on' : ''), 'aria-pressed': String(on),
      style: on ? 'background:#fde3dc;border-color:#e8452c' : null,
      onclick: () => { if (val === 'hasard') etat.graine++; etat.aff[cle] = val; rendreOptions(); rendreListe(); sauverAffichage(); } },
      el('span', { class: 'bulle__coche', 'aria-hidden': 'true' }, '✓'), nom);
  };
  const interrupteur = (cle, nom) => {
    const on = !!etat.aff.voir[cle];
    return el('button', { type: 'button', class: 'ligne-interrupteur', 'aria-pressed': String(on),
      onclick: () => { etat.aff.voir[cle] = !on; rendreOptions(); rendreListe(); sauverAffichage(); } },
      nom, el('span', { class: 'inter' + (on ? ' inter--on' : ''), 'aria-hidden': 'true' }));
  };
  const rendreOptions = () => {
    $('opt-disp').replaceChildren(choix('disp', 'tuiles', 'Tuiles'), choix('disp', 'liste', 'Liste'));
    $('opt-voir').replaceChildren(interrupteur('lib', 'Afficher les libellés'), interrupteur('img', 'Afficher les images'),
      interrupteur('src', 'Afficher la source'), interrupteur('desc', 'Afficher la description'), interrupteur('note', 'Afficher ma note'));
    $('opt-tri').replaceChildren(choix('tri', 'titre', 'Titre A→Z'), choix('tri', 'recent', 'Plus récentes'), choix('tri', 'note', 'Mieux notées'), choix('tri', 'hasard', 'Au hasard'));
  };
  $('ouvrir-options').addEventListener('click', () => { rendreOptions(); ouvrir('options'); });
  $('debut-selection').addEventListener('click', () => { etat.sel = true; etat.choisis.clear(); fermer(); rendreListe(); });
  $('fin-selection').addEventListener('click', () => { etat.sel = false; etat.choisis.clear(); rendreListe(); });

  /* ---------- Recherche ---------- */

  const recherche = $('recherche');
  recherche.addEventListener('input', () => { etat.q = norm(recherche.value.trim()); rendreListe(); });
  // Un tap sur un libellé de la fiche arrive ici avec ?libelle=12 : on ne garde que ce libellé
  const lien = new URLSearchParams(location.search);
  const lid = Number(lien.get('libelle'));
  if (lid) {
    for (const g of G) etat.app.sel[g.cle] = tous(g);
    etat.app.ingr = [];
    const g = G.find((x) => x.libelles.some((l) => l.id === lid) && x.cle.startsWith('g'));
    if (g) etat.app.sel[g.cle] = [lid];
  }
  // La fiche d'un vin arrive avec ?q=canard : on cherche ce plat dans toutes les recettes
  if (lien.get('q')) {
    for (const g of G) etat.app.sel[g.cle] = tous(g);
    etat.app.ingr = [];
    recherche.value = lien.get('q');
    etat.q = norm(recherche.value.trim());
  }

  rendreListe();
})();

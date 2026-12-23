// MiamMiam — page Planification.
//
// Comme pour les courses, « serveur » est le dernier état reçu et « file » contient mes changements
// pas encore envoyés. On affiche toujours : serveur + file. Chaque changement peut être rejoué sans doublon.

(() => {
  const C = window.mmCourses;
  const { el, icone, uid, norm, cle } = C;
  const D = JSON.parse(document.getElementById('donnees-planning').textContent);
  const $ = (id) => document.getElementById(id);
  const MOMENTS = [['matin', 'Petit-déjeuner'], ['midi', 'Midi'], ['gouter', 'Goûter'], ['soir', 'Soir']];
  const momentNom = (m) => MOMENTS.find((x) => x[0] === m)[1];
  const catalogue = new Map(D.recettes.map((r) => [r.id, r]));
  const CLE = 'miammiam-planning-' + D.moi;
  const pluriel = (n, un, plus) => n + ' ' + (n > 1 ? plus : un);
  const dire = (t, annuler) => window.mmMessage(t, annuler ? { nom: 'Annuler', faire: annuler } : null);
  const guillemets = (t) => '«\u00a0' + t + '\u00a0»';

  /* ---------- Dates : des textes « 2026-12-22 », sans heure ni fuseau ---------- */

  const date = (j) => { const [a, m, d] = j.split('-').map(Number); return new Date(a, m - 1, d); };
  const texte = (d) => d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
  const plus = (j, n) => { const d = date(j); d.setDate(d.getDate() + n); return texte(d); };
  const lundi = (j) => plus(j, -((date(j).getDay() + 6) % 7));
  const ecart = (a, b) => Math.round((date(b) - date(a)) / 864e5); // jours de a à b
  const auj = () => texte(new Date());
  const fr = (j, o) => date(j).toLocaleDateString('fr-FR', o);
  const premier = (j) => j.slice(0, 8) + '01';
  const moisPlus = (j, n) => { const d = date(premier(j)); d.setMonth(d.getMonth() + n); return texte(d); };
  const semaineNom = (l) => {
    const d = plus(l, 6);
    const num = (j) => (date(j).getDate() === 1 ? '1er' : date(j).getDate());
    const mois = (j) => fr(j, { month: 'long' });
    return 'Du ' + num(l) + (mois(l) === mois(d) ? '' : ' ' + mois(l)) + ' au ' + num(d) + ' ' + mois(d);
  };
  const caseNom = (j, m) => C.majuscule(fr(j, { weekday: 'long', day: 'numeric' })) + ', ' + momentNom(m).toLowerCase();

  /* ---------- État ---------- */

  let serveur = D.etat;
  let file = [];
  try {
    const s = JSON.parse(localStorage.getItem(CLE) || 'null');
    if (s) {
      // Sans réseau, la page gardée par le téléphone peut être plus ancienne que le dernier état reçu
      if (s.serveur && s.serveur.quand > serveur.quand) serveur = s.serveur;
      file = Array.isArray(s.file) ? s.file : [];
    }
  } catch (e) { /* navigation privée */ }
  const garder = () => { try { localStorage.setItem(CLE, JSON.stringify({ serveur, file })); } catch (e) { /* navigation privée */ } };

  // Vue affichée ; on la retrouve en revenant d'une recette
  let mode = 'sem';
  let sem = lundi(auj());
  let mois = premier(auj());
  let pose = null; // ce qu'on a « en main » : { de: repas, copie } ou { r, t } (un plat)
  try {
    const v = JSON.parse(sessionStorage.getItem(CLE) || 'null');
    if (v && Date.now() - v.quand < 36e5) { mode = v.mode; sem = v.sem; mois = v.mois; }
  } catch (e) { /* navigation privée */ }
  const garderVue = () => { try { sessionStorage.setItem(CLE, JSON.stringify({ mode, sem, mois, quand: Date.now() })); } catch (e) { /* navigation privée */ } };

  const occupant = (etat, j, m) => etat.repas.find((x) => x.j === j && x.m === m);
  // Mêmes effets que planning_changement() dans inc/planning.php
  const appliquer = (etat, c) => {
    const vise = new Set(c.ids || []);
    const plats = () => etat.repas.flatMap((x) => x.plats);
    switch (c.quoi) {
      case 'plat-ajouter': {
        if (plats().some((p) => p.id === c.id)) return;
        let x = occupant(etat, c.j, c.m);
        if (!x) { x = { id: c.rid, j: c.j, m: c.m, p: c.p, n: c.n || '', plats: [] }; etat.repas.push(x); }
        if (x.plats.length < 12) x.plats.push({ id: c.id, r: c.r || null, t: c.t, e: !!c.e });
        return;
      }
      case 'plats-enlever':
        etat.repas.forEach((x) => { x.plats = x.plats.filter((p) => !vise.has(p.id)); });
        etat.repas = etat.repas.filter((x) => x.plats.length);
        return;
      case 'repas': {
        const x = etat.repas.find((y) => y.id === c.id);
        if (x && c.p != null) x.p = c.p;
        if (x && c.n != null) x.n = c.n;
        return;
      }
      case 'deplacer': {
        const x = etat.repas.find((y) => y.id === c.id);
        if (!x) return;
        const autre = occupant(etat, c.j, c.m);
        if (autre && autre !== x) { autre.j = x.j; autre.m = x.m; }
        x.j = c.j;
        x.m = c.m;
        return;
      }
      case 'envoye': plats().forEach((p) => { if (vise.has(p.id)) p.e = c.e; }); return;
      case 'reglages': Object.assign(etat.reglages, c.moments ? { moments: c.moments } : {}, c.pers ? { pers: c.pers } : {}); return;
    }
  };
  let E = null; // état affiché
  const calculer = () => { E = JSON.parse(JSON.stringify(serveur)); file.forEach((c) => appliquer(E, c)); };
  const changer = (...cs) => { if (!cs.length) return; file.push(...cs); calculer(); garder(); rendre(); synchroniser(); };

  // Changements qui posent un plat, ou un repas entier, dans une case
  const poserPlat = (j, m, p, o = {}) => ({ quoi: 'plat-ajouter', id: p.id || uid(), rid: o.rid || uid(), j, m, p: o.p || E.reglages.pers, n: o.n || '', r: p.r || null, t: p.t, e: !!p.e });
  const poserRepas = (x, j, m) => { const rid = uid(); return x.plats.map((p) => poserPlat(j, m, { r: p.r, t: p.t }, { rid, p: x.p, n: x.n })); };
  const remettre = (x, plats = x.plats) => plats.map((p) => poserPlat(x.j, x.m, p, { rid: x.id, p: x.p, n: x.n }));
  const enlever = (plats) => ({ quoi: 'plats-enlever', ids: plats.map((p) => p.id) });

  // Ce qui se voit de l'état, pour savoir s'il a changé
  const empreinte = (etat) => JSON.stringify([etat.foyer, etat.reglages, etat.repas.map((x) => JSON.stringify(x)).sort(), etat.recettes]);

  /* ---------- Échanges avec le serveur ---------- */

  let enCours = false;
  let panne = '';
  const synchroniser = async () => {
    if (enCours) return;
    enCours = true;
    const lot = file.slice(0, 200);
    let encore = false;
    const arret = new AbortController();
    const minuteur = setTimeout(() => arret.abort(), 12000);
    try {
      const rep = await fetch('api.php?action=planning', {
        method: 'POST', credentials: 'same-origin', signal: arret.signal,
        headers: { 'Content-Type': 'application/json', 'X-CSRF': document.querySelector('meta[name=csrf]').content },
        body: JSON.stringify({ version: serveur.version, changements: lot }),
      });
      if (!rep.ok) {
        throw Object.assign(new Error(rep.status === 401 ? 'Tu n\'es plus connecté. Reconnecte-toi pour envoyer tes changements.'
          : rep.status === 400 ? 'La page a expiré. Recharge-la pour envoyer tes changements.'
            : 'MiamMiam ne répond pas bien. Nouvel essai dans un instant.'), { connu: true });
      }
      const etat = await rep.json();
      const neuf = !!etat.repas;
      const etaitEnPanne = panne;
      file.splice(0, lot.length);
      serveur = neuf ? etat : { ...serveur, quand: etat.quand };
      panne = '';
      encore = file.length > 0;
      // On ne redessine que si quelque chose a changé à l'écran : un bouton touché à ce moment-là serait perdu
      const avant = empreinte(E);
      if (neuf || lot.length) { calculer(); garder(); }
      if (empreinte(E) !== avant || etaitEnPanne) rendre();
    } catch (e) {
      panne = e.connu ? e.message : 'Sans réseau';
      rendreEtat();
    } finally { clearTimeout(minuteur); enCours = false; }
    if (encore) synchroniser();
  };
  setInterval(() => { if (document.visibilityState === 'visible') synchroniser(); }, 10000);
  document.addEventListener('visibilitychange', () => { if (document.visibilityState === 'visible') synchroniser(); });
  window.addEventListener('online', synchroniser);

  /* ---------- Plats ---------- */

  const fiche = (p) => (p.r ? E.recettes[p.r] || catalogue.get(p.r) : null);
  const nom = (p) => (fiche(p) ? fiche(p).t : p.t);
  const noms = (x) => x.plats.map(nom).join(' et ');
  const fond = (p) => (fiche(p) ? fiche(p).fond : '#f3f0ee');
  const image = (p, taille) => {
    const f = fiche(p);
    return el('img', { src: f ? f.img : 'assets/icones/couleur/assiette.svg', alt: '', width: taille, height: taille, loading: taille === 72 ? 'lazy' : null, draggable: 'false', class: f && f.photo ? 'photo-pleine' : null });
  };
  const vignette = (p) => el('span', { class: 'planning__vignette', style: 'background:' + fond(p) }, image(p, 40));
  const deLaSemaine = (l) => E.repas.filter((x) => x.j >= l && x.j <= plus(l, 6));

  /* ---------- Affichage ---------- */

  const rendreEtat = () => {
    const a = E.foyer.filter((m) => !m.moi).map((m) => m.prenom);
    $('partage').textContent = a.length ? 'Partagé avec ' + a.join(', ').replace(/, ([^,]*)$/, ' et $1') : 'Planning visible par toi seul';
    $('attente').hidden = !panne;
    $('attente').textContent = panne + (panne === 'Sans réseau' && file.length ? ' · ' + pluriel(file.length, 'changement à envoyer', 'changements à envoyer') : '');
  };

  let glisse = null; // repas qu'on fait glisser à la souris
  let aRendre = false;
  const rendreCase = (j, m) => {
    const x = occupant(E, j, m);
    const agir = () => { if (pose) poser(pose, j, m); else if (x) ouvrirRepas(j, m); else ouvrirAjout(j, m); };
    const contenu = x ? tuile(x, agir)
      : el('button', { type: 'button', class: 'planning__libre', 'data-f': j + m, 'aria-label': caseNom(j, m) + ' : ' + (pose ? 'mettre ici' : 'ajouter un repas'), onclick: agir },
        el('b', { 'aria-hidden': 'true' }, '+'), pose ? 'Ici' : momentNom(m));
    const c = el('div', { class: 'planning__case',
      ondragover: (e) => { if (glisse) { e.preventDefault(); c.classList.add('planning__case--survol'); } },
      ondragleave: () => c.classList.remove('planning__case--survol'),
      ondrop: (e) => { if (!glisse) return; e.preventDefault(); const de = glisse; glisse = null; poser({ de }, j, m); } }, contenu);
    return c;
  };
  // Un « div » et pas un « button » : Firefox ne sait pas faire glisser un bouton
  const tuile = (x, agir) => {
    const envoyes = x.plats.some((p) => p.r) && x.plats.every((p) => !p.r || p.e);
    const t = el('div', { class: 'planning__repas', role: 'button', tabindex: '0', draggable: 'true', 'data-f': x.j + x.m,
      'aria-label': caseNom(x.j, x.m) + ' : ' + noms(x) + (envoyes ? ', ingrédients déjà dans les courses' : ''), onclick: agir,
      onkeydown: (e) => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); agir(); } },
      ondragstart: (e) => { glisse = x.id; e.dataTransfer.effectAllowed = 'move'; e.dataTransfer.setData('text/plain', noms(x)); },
      ondragend: () => { glisse = null; if (aRendre) rendre(); } },
    el('span', { class: 'planning__image' }, x.plats.slice(0, 3).map((p) => el('span', { style: 'background:' + fond(p) }, image(p, 64))),
      envoyes ? el('span', { class: 'planning__envoye', title: 'Ingrédients déjà dans les courses' }, icone('liste-panier', 20), '✓') : null),
    el('span', { class: 'planning__texte' },
      el('small', {}, momentNom(x.m) + ' · ' + x.p + ' pers.'),
      x.plats.map((p) => el('strong', {}, nom(p))),
      x.n ? el('span', { class: 'planning__note' }, x.n) : null));
    return t;
  };

  const rendreSemaine = () => {
    const jours = [0, 1, 2, 3, 4, 5, 6].map((n) => plus(sem, n));
    const aujourdhui = auj();
    // Un moment masqué dans les réglages reste visible s'il contient quelque chose
    const ici = new Set(deLaSemaine(sem).map((x) => x.m));
    const moments = MOMENTS.map((x) => x[0]).filter((m) => E.reglages.moments.includes(m) || ici.has(m));
    return el('div', { class: 'planning__semaine' + (pose ? ' planning__semaine--pose' : ''), style: 'grid-template-rows:auto repeat(' + moments.length + ',auto)' },
      jours.map((j) => el('section', { class: 'planning__jour' + (j === aujourdhui ? ' planning__jour--auj' : j < aujourdhui ? ' planning__jour--passe' : '') },
        el('h2', {}, el('span', {}, fr(j, { weekday: 'short' })), ' ', el('b', {}, String(date(j).getDate())), j === aujourdhui ? el('small', {}, ' aujourd\'hui') : null),
        moments.map((m) => rendreCase(j, m)))));
  };

  const rendreMois = () => {
    const debut = lundi(mois);
    const suivant = moisPlus(mois, 1);
    const jours = [];
    for (let j = debut; j < suivant || jours.length % 7; j = plus(j, 1)) jours.push(j);
    return [
      el('div', { class: 'planning__mois planning__mois-tete', 'aria-hidden': 'true' }, jours.slice(0, 7).map((j) => el('span', {}, fr(j, { weekday: 'short' })))),
      el('div', { class: 'planning__mois' }, jours.map((j) => {
        const plats = MOMENTS.flatMap(([m]) => (occupant(E, j, m) || { plats: [] }).plats);
        return el('button', { type: 'button', 'data-f': j, class: (j < mois || j >= suivant ? 'hors' : '') + (j === auj() ? ' auj' : ''),
          'aria-label': fr(j, { weekday: 'long', day: 'numeric', month: 'long' }) + ' : ' + (plats.map(nom).join(', ') || 'rien de prévu'),
          onclick: () => { mode = 'sem'; sem = lundi(j); rendre(); window.scrollTo(0, 0); } },
        el('strong', {}, String(date(j).getDate())),
        plats.slice(0, 3).map((p) => el('span', { class: 'planning__mini' }, image(p, 24), el('span', {}, nom(p)))),
        plats.length > 3 ? el('small', {}, '+ ' + (plats.length - 3)) : null);
      })),
      el('p', { class: 'petit' }, 'Touche un jour pour ouvrir sa semaine.'),
    ];
  };

  let majFenetre = null; // redessine la fenêtre du repas ouvert
  const rendre = () => {
    if (glisse) { aRendre = true; return; }
    aRendre = false;
    if (pose && pose.de && !E.repas.some((x) => x.id === pose.de)) pose = null; // enlevé par quelqu'un d'autre
    garderVue();
    rendreEtat();
    const enSem = mode === 'sem';
    $('periode').textContent = enSem ? semaineNom(sem) : C.majuscule(fr(mois, { month: 'long', year: 'numeric' }));
    $('avant').setAttribute('aria-label', enSem ? 'Semaine précédente' : 'Mois précédent');
    $('apres').setAttribute('aria-label', enSem ? 'Semaine suivante' : 'Mois suivant');
    // Un an de part et d'autre d'aujourd'hui
    $('avant').disabled = enSem ? sem <= plus(auj(), -364) : mois <= plus(auj(), -364);
    $('apres').disabled = enSem ? sem >= plus(auj(), 357) : mois >= moisPlus(auj(), 11);
    $('aujourdhui').hidden = enSem ? sem === lundi(auj()) : mois === premier(auj());
    [['vue-sem', enSem], ['vue-mois', !enSem]].forEach(([id, on]) => {
      $(id).setAttribute('aria-pressed', String(on));
      $(id).classList.toggle('planning__vue--on', on);
    });
    $('actions').hidden = !enSem || !!pose;
    $('pose').hidden = !pose;
    if (pose) {
      const x = pose.de && E.repas.find((y) => y.id === pose.de);
      $('pose').replaceChildren(
        el('span', {}, el('strong', {}, x ? noms(x) : nom(pose)), el('br'), (x && !pose.copie ? 'Touche sa nouvelle place.' : 'Touche la case où le mettre.') + ' Tu peux changer de semaine.'),
        el('button', { type: 'button', class: 'mini', onclick: () => { pose = null; rendre(); } }, 'Annuler'));
    }
    C.garderFocus($('contenu'), () => $('contenu').replaceChildren(...[enSem ? rendreSemaine() : rendreMois()].flat()));
    if (majFenetre) majFenetre();
  };

  const naviguer = (n) => { if (mode === 'sem') sem = plus(sem, 7 * n); else mois = moisPlus(mois, n); rendre(); };
  $('avant').addEventListener('click', () => naviguer(-1));
  $('apres').addEventListener('click', () => naviguer(1));
  $('aujourdhui').addEventListener('click', () => { sem = lundi(auj()); mois = premier(auj()); rendre(); });
  $('vue-sem').addEventListener('click', () => { mode = 'sem'; rendre(); });
  $('vue-mois').addEventListener('click', () => { if (mode === 'sem') mois = premier(plus(sem, 3)); mode = 'mois'; pose = null; rendre(); });

  /* ---------- Poser, déplacer, copier ---------- */

  const prendre = (p) => { C.fermer(); taire(); pose = p; mode = 'sem'; rendre(); };
  const poser = (p, j, m) => {
    pose = null;
    if (!p.de) {
      const c = poserPlat(j, m, p);
      changer(c);
      dire(nom(p) + ' : ' + caseNom(j, m).toLowerCase() + '.', () => changer(enlever([c])));
      return;
    }
    const x = E.repas.find((y) => y.id === p.de);
    if (!x || (!p.copie && x.j === j && x.m === m)) { rendre(); return; }
    if (p.copie) {
      const cs = poserRepas(x, j, m);
      dire(noms(x) + ' : copié.', () => changer(enlever(cs)));
      changer(...cs);
      return;
    }
    dire(occupant(E, j, m) ? 'Les deux repas sont échangés.' : noms(x) + ' : déplacé.', () => changer({ quoi: 'deplacer', id: x.id, j: x.j, m: x.m }));
    changer({ quoi: 'deplacer', id: x.id, j, m });
  };

  /* ---------- Fenêtres ---------- */

  const taire = () => $('message').classList.remove('visible'); // le message d'avant ne doit pas gêner
  const ouvrir = (titre, corps, pied) => { majFenetre = null; taire(); return C.fenetre(titre, corps, pied); };
  const compteur = (n, mettre, f) => el('span', { class: 'planning__compteur' },
    el('button', { type: 'button', class: 'pas', 'data-f': f + '-', 'aria-label': 'Une personne de moins', disabled: n <= 1, onclick: () => mettre(n - 1) }, '−'),
    el('strong', { 'aria-live': 'polite' }, String(n)),
    el('button', { type: 'button', class: 'pas', 'data-f': f + '+', 'aria-label': 'Une personne de plus', disabled: n >= 99, onclick: () => mettre(n + 1) }, '+'));
  const choixBulle = (texteBulle, on, onclick, ...debut) => el('button', { type: 'button', class: 'bulle bulle--liste' + (on ? ' planning__vue--on' : ''), 'aria-pressed': String(on), 'data-f': texteBulle, onclick }, debut, texteBulle);

  // Case vide, ou « + Ajouter un plat »
  const ouvrirAjout = (j, m) => {
    let type = null;
    const ajouter = (p) => {
      const c = poserPlat(j, m, p);
      C.fermer();
      changer(c);
      dire(nom(p) + ' : ajouté.', () => changer(enlever([c])));
    };
    const champ = el('input', { type: 'text', placeholder: 'Recette, ou repas à écrire', autocomplete: 'off', maxlength: '190', 'aria-label': 'Chercher une recette ou écrire un repas', oninput: () => maj() });
    const zone = el('div', { class: 'planning__zone' });
    const maj = () => C.garderFocus(zone, () => {
      const t = champ.value.trim();
      const mots = norm(t).split(' ').filter(Boolean);
      const trouvees = D.recettes.filter((r) => (t ? mots.every((x) => norm(r.t).includes(x)) : !type || r.type === type));
      // Puis celles qui contiennent l'ingrédient tapé
      if (t) trouvees.push(...D.recettes.filter((r) => !trouvees.includes(r) && mots.every((x) => norm(r.t + ' ' + r.ingr).includes(x))));
      zone.replaceChildren(...[
        t ? el('button', { type: 'button', class: 'courses-menu', onclick: () => ajouter({ t: C.majuscule(t) }) }, icone('assiette', 32), 'Écrire ' + guillemets(t) + ' sans recette') : null,
        t ? null : el('div', {}, el('strong', { class: 'courses-fen__titre' }, 'Sans recette'),
          el('div', { class: 'bulles' }, ['Restes', 'Resto', 'Pique-nique', 'Invités chez nous'].map((x) => el('button', { type: 'button', class: 'bulle', onclick: () => ajouter({ t: x }) }, x)))),
        t || D.types.length < 2 ? null : el('div', { class: 'bulles' }, D.types.map((x) => choixBulle(x.nom, type === x.id, () => { type = type === x.id ? null : x.id; maj(); }, el('img', { src: x.img, alt: '', width: 26, height: 26 })))),
        trouvees.length ? el('div', { class: 'courses__choix' }, trouvees.slice(0, 60).map((r) => el('button', { type: 'button', style: 'background:' + r.fond, onclick: () => ajouter({ r: r.id, t: r.t }) },
          image({ r: r.id }, 72), el('span', {}, r.t), el('small', {}, r.a))))
          : el('p', { class: 'petit' }, t ? 'Aucune recette à ce nom.' : 'Aucune recette pour l\'instant.'),
        trouvees.length > 60 ? el('p', { class: 'petit' }, 'Et ' + (trouvees.length - 60) + ' autres : tape un nom pour les trouver.') : null,
      ].filter(Boolean));
    });
    maj();
    ouvrir(caseNom(j, m), [el('label', { class: 'recherche planning__recherche' }, icone('loupe', 24), champ), zone]);
  };

  // Repas prévu
  const ouvrirRepas = (j, m) => {
    const x = () => occupant(E, j, m);
    const zone = el('div', { class: 'planning__zone' });
    let attente = null;
    const note = el('input', { type: 'text', class: 'planning__champ', maxlength: '200', placeholder: 'Sortir la pâte à midi', value: x().n,
      oninput: () => { clearTimeout(attente); attente = setTimeout(noter, 700); }, onchange: () => noter() });
    const noter = () => { clearTimeout(attente); attente = null; const n = note.value.trim(); if (x() && x().n !== n) changer({ quoi: 'repas', id: x().id, n }); };
    const restent = (plats) => (plats.some((p) => p.e) ? ' Ses ingrédients restent dans la liste de courses.' : '');
    // Rien de neuf : on ne redessine pas, sinon le bouton qu'on est en train de toucher disparaît sous le doigt
    let dessine = '';
    const dessiner = () => C.garderFocus(zone, () => {
      const r = x();
      if (document.activeElement !== note && !attente) note.value = r.n;
      const vu = JSON.stringify([r.id, r.p, r.plats, r.plats.map(fiche), E.foyer]);
      if (vu === dessine) return;
      dessine = vu;
      zone.replaceChildren(...[
        el('div', {}, r.plats.map((p) => el('div', { class: 'course planning__plat' },
          el(p.r ? 'a' : 'div', { class: 'course__prendre', href: p.r ? 'recette.php?id=' + p.r + '&pour=' + r.p + '&depuis=planning' : null, 'data-f': 'v' + p.id }, vignette(p),
            el('span', { class: 'course__nom' }, el('strong', {}, nom(p)), el('small', {}, !p.r ? 'Sans recette' : p.e ? 'Voir la recette · déjà dans les courses' : 'Voir la recette'))),
          el('button', { type: 'button', class: 'course__plus', 'data-f': 'x' + p.id, 'aria-label': 'Enlever ' + nom(p), onclick: () => {
            const retour = remettre(x(), [p]);
            const dernier = x().plats.length === 1;
            changer(enlever([p]));
            if (dernier) C.fermer();
            dire(nom(p) + ' : enlevé.' + restent([p]), () => changer(...retour));
          } }, '×'))),
        el('button', { type: 'button', class: 'bulle bulle--plus', onclick: () => ouvrirAjout(j, m) }, '+ Ajouter un plat')),
        r.plats.some((p) => p.r && fiche(p) && fiche(p).privee) && E.foyer.length > 1
          ? el('p', { class: 'planning__privee' }, icone('cadenas', 26), el('span', {}, 'Recette privée : ton foyer peut la lire tant qu\'elle est au planning.')) : null,
        el('div', { class: 'courses-fen__pour' }, el('strong', {}, 'Pour combien de personnes ?'), compteur(r.p, (p) => changer({ quoi: 'repas', id: x().id, p }), 'p')),
      ].filter(Boolean));
    });
    dessiner();
    const f = ouvrir(caseNom(j, m), [zone, el('label', { class: 'planning__etiquette' }, 'Note', note)], [
      el('button', { type: 'button', class: 'pilule', onclick: () => prendre({ de: x().id }) }, 'Déplacer'),
      el('button', { type: 'button', class: 'pilule', onclick: () => prendre({ de: x().id, copie: true }) }, 'Copier'),
      el('button', { type: 'button', class: 'mini mini--danger planning__enlever', onclick: () => {
        const r = x();
        const retour = remettre(r);
        C.fermer();
        changer(enlever(r.plats));
        dire('Repas enlevé.' + restent(r.plats), () => changer(...retour));
      } }, 'Enlever'),
    ]);
    majFenetre = () => { if (!f.ouverte()) majFenetre = null; else if (x()) dessiner(); else C.fermer(); };
  };

  /* ---------- Trouver une idée ---------- */

  const ouvrirIdees = () => {
    let choix = 'notees';
    let page = 0;
    let ordre = [];
    const t = auj();
    // Dernière fois : faite par quelqu'un du foyer, ou déjà passée au planning
    const derniere = new Map(D.recettes.map((r) => [r.id, r.faite]));
    const proches = new Set();
    E.repas.forEach((x) => x.plats.forEach((p) => {
      if (!p.r) return;
      if (x.j < t && (derniere.get(p.r) || '') < x.j) derniere.set(p.r, x.j);
      if (x.j >= plus(t, -3) && x.j <= plus(t, 7)) proches.add(p.r);
    }));
    const possibles = D.recettes.filter((r) => !['plat-boisson', 'plat-sauce'].includes(r.icone) && !proches.has(r.id));
    const melanger = (l) => l.map((r) => [Math.random(), r]).sort((a, b) => a[0] - b[0]).map((x) => x[1]);
    const trier = () => {
      page = 0;
      ordre = melanger(possibles);
      if (choix === 'notees') ordre = ordre.filter((r) => r.note >= 4).sort((a, b) => b.note - a.note);
      if (choix === 'oubliees') {
        ordre = ordre.filter((r) => !derniere.get(r.id) || ecart(derniere.get(r.id), t) >= 60)
          .sort((a, b) => (derniere.get(a.id) || '9') < (derniere.get(b.id) || '9') ? -1 : 1); // les plus anciennes, puis les jamais faites
      }
    };
    const depuis = (j) => {
      if (!j) return 'pas encore faite';
      const n = Math.max(0, ecart(j, t));
      return n < 1 ? 'faite aujourd\'hui' : n < 14 ? 'faite il y a ' + pluriel(n, 'jour', 'jours') : n < 60 ? 'faite il y a ' + Math.round(n / 7) + ' semaines'
        : n < 720 ? 'faite il y a ' + Math.round(n / 30.4) + ' mois' : 'faite il y a ' + Math.round(n / 365) + ' ans';
    };
    const corps = () => {
      const vues = ordre.length <= 3 ? ordre : [0, 1, 2].map((n) => ordre[(page * 3 + n) % ordre.length]);
      return [
        el('div', { class: 'bulles' }, [['notees', 'Bien notées'], ['oubliees', 'Oubliées depuis longtemps'], ['hasard', 'Au hasard']].map(([id, n]) =>
          choixBulle(n, choix === id, () => { choix = id; trier(); f.maj(corps()); }))),
        vues.length ? el('div', { class: 'planning__idees' }, vues.map((r) => el('button', { type: 'button', style: 'background:' + r.fond, onclick: () => prendre({ r: r.id, t: r.t }) },
          image({ r: r.id }, 70), el('span', {}, el('strong', {}, r.t), el('small', {}, (r.note ? '★'.repeat(r.note) + '☆'.repeat(5 - r.note) + ' · ' : '') + depuis(derniere.get(r.id)))))))
          : el('p', { class: 'petit' }, choix === 'notees' ? 'Pas encore de recette à 4 étoiles ou plus. Donne une note à tes recettes sur leur fiche.' : 'Rien à proposer pour l\'instant.'),
        ordre.length > 3 ? el('button', { type: 'button', class: 'pilule planning__autres', 'data-f': 'autres', onclick: () => { page++; f.maj(corps()); } }, 'D\'autres idées') : null,
      ];
    };
    trier();
    const f = ouvrir('Trouver une idée', corps());
  };

  /* ---------- Faire les courses ---------- */

  const ouvrirCourses = () => {
    const t = auj();
    const ordreM = MOMENTS.map((x) => x[0]);
    // Toutes les recettes de la semaine affichée ; cochées sauf les jours passés et celles déjà envoyées
    const plats = deLaSemaine(sem).sort((a, b) => (a.j === b.j ? ordreM.indexOf(a.m) - ordreM.indexOf(b.m) : a.j < b.j ? -1 : 1))
      .flatMap((x) => x.plats.filter((p) => p.r).map((p) => ({ ...p, nom: nom(p), j: x.j, m: x.m, pers: x.p, oui: x.j >= t && !p.e })));
    if (!plats.length) { ouvrir('Faire les courses', el('p', {}, 'Aucune recette n\'est prévue cette semaine. Ajoute d\'abord des repas au planning.')); return; }
    const jourCourt = (j) => fr(j, { weekday: 'short' }) + ' ' + date(j).getDate();
    const cochable = (f, on, onclick, ...contenu) => el('div', { class: 'course' }, el('button', { type: 'button', class: 'course__prendre' + (on ? '' : ' course--non'), 'aria-pressed': String(on), 'data-f': f, onclick },
      el('span', { class: 'case' + (on ? ' case--on' : ''), 'aria-hidden': 'true' }, on ? '✓' : ''), contenu));
    const pris = () => plats.filter((p) => p.oui);

    const etape1 = () => {
      let charge = false;
      const corps = () => [
        el('div', {}, el('strong', { class: 'courses-fen__titre' }, 'Quels jours ?'), el('div', { class: 'bulles' }, Array.from(new Set(plats.map((p) => p.j))).map((j) => {
          const ici = plats.filter((p) => p.j === j);
          const on = ici.some((p) => p.oui);
          return choixBulle(jourCourt(j), on, () => { ici.forEach((p) => { p.oui = !on; }); maj(); });
        }))),
        el('div', {}, el('strong', {}, 'Recettes'), plats.map((p) => cochable('r' + p.id, p.oui, () => { p.oui = !p.oui; maj(); }, vignette(p),
          el('span', { class: 'course__nom' }, el('strong', {}, p.nom), el('small', {}, jourCourt(p.j) + ', ' + momentNom(p.m).toLowerCase() + ' · ' + p.pers + ' pers.' + (p.e ? ' · déjà dans les courses' : '')))))),
      ];
      const pied = () => el('button', { type: 'button', class: 'pilule pilule--rouge', 'data-f': 'ok', disabled: !pris().length || charge, onclick: () => {
        charge = true;
        maj();
        window.mmApi('planning-courses', { ids: Array.from(new Set(pris().map((p) => p.r))) })
          .then((x) => { if (f.ouverte()) etape2(x); })
          .catch(() => { charge = false; if (f.ouverte()) maj(); dire('Il faut du réseau pour préparer les courses.'); });
      } }, 'Voir les ingrédients');
      const maj = () => f.maj(corps(), pied());
      const f = ouvrir('Faire les courses', corps(), pied());
    };

    const etape2 = (x) => {
      const recettes = new Map(x.recettes.map((r) => [r.id, r]));
      const choisis = pris().filter((p) => recettes.has(p.r));
      const entieres = new Set();
      const groupes = new Map(); // un même ingrédient dans plusieurs recettes = une seule ligne à cocher
      choisis.forEach((p) => {
        const r = recettes.get(p.r);
        // « 6 personnes » se règle sur le repas ; « 1 gâteau » ou « 20 crêpes » se fait en entier
        const parPersonne = r.portions && /^(pers|part|portion|convive|assiette|$)/i.test(r.unite.trim());
        if (!parPersonne) entieres.add(r.titre);
        r.ingredients.forEach((i) => {
          const n = C.nomCourt(i.n);
          const k = cle(n);
          if (!groupes.has(k)) {
            const maison = C.estMaison(i.n, x.maison);
            const garde = C.auGarde(i.n, x.garde);
            const oui = !maison && !(garde && garde.oui);
            groupes.set(k, { k, n, oui, deja: !oui, note: maison ? 'toujours à la maison' : garde && garde.note, lignes: [] });
          }
          groupes.get(k).lignes.push({ n, q: C.ajuster(i.q, i.u, parPersonne ? p.pers / r.portions : 1), u: i.u, r: r.titre });
        });
      });
      const ingr = Array.from(groupes.values()).sort((a, b) => a.deja - b.deja);
      let liste = x.listes[0].id;
      let envoi = false;
      const corps = () => [
        el('div', {}, el('p', { class: 'petit' }, (choisis.length > 1 ? choisis.length + ' recettes regroupées.' : '1 recette.') + ' Décoche ce que tu as déjà.'),
          entieres.size ? el('p', { class: 'petit' }, 'Quantités de la recette entière : ' + Array.from(entieres).join(', ') + '.') : null,
          ingr.map((i) => cochable('i' + i.k, i.oui, () => { i.oui = !i.oui; maj(); },
            el('span', { class: 'course__nom' }, el('strong', {}, i.n), el('small', {}, Array.from(new Set(i.deja ? [i.note] : [...i.lignes.map((l) => l.r), i.note])).filter(Boolean).join(', '))),
            el('span', { class: 'course__qte' }, C.total(i.lignes))))),
        x.listes.length > 1 ? el('div', {}, el('strong', { class: 'courses-fen__titre' }, 'Dans quelle liste ?'),
          el('div', { class: 'bulles' }, x.listes.map((l) => C.bulleListe(l, l.id === liste, () => { liste = l.id; maj(); })))) : null,
      ];
      const pied = () => {
        const nb = ingr.filter((i) => i.oui).length;
        return [el('button', { type: 'button', class: 'pilule', onclick: etape1 }, 'Retour'),
          el('button', { type: 'button', class: 'pilule pilule--rouge', 'data-f': 'ok', disabled: !nb || envoi, onclick: () => {
            const lignes = ingr.filter((i) => i.oui).flatMap((i) => i.lignes).map((l) => ({ quoi: 'ajouter', id: uid(), l: liste, n: l.n, q: l.q, u: l.u, r: l.r }));
            envoi = true;
            maj();
            window.mmApi('courses', { changements: lignes }).then(() => {
              const ids = choisis.map((p) => p.id);
              const nouveaux = choisis.filter((p) => !p.e).map((p) => p.id);
              if (f.ouverte()) C.fermer();
              changer({ quoi: 'envoye', ids, e: true });
              dire(pluriel(nb, 'article', 'articles') + ' dans la liste ' + guillemets(x.listes.find((l) => l.id === liste).nom) + '.', () => {
                window.mmApi('courses', { changements: [{ quoi: 'supprimer', ids: lignes.map((l) => l.id) }] }).then(() => {
                  if (nouveaux.length) changer({ quoi: 'envoye', ids: nouveaux, e: false });
                  dire('Articles retirés des courses.');
                }).catch(() => dire('Pas annulé : vérifie le réseau, ou retire-les dans Courses.'));
              });
            }).catch(() => { envoi = false; if (f.ouverte()) maj(); dire('Ajout impossible. Vérifie le réseau et recommence.'); });
          } }, nb ? 'Ajouter ' + pluriel(nb, 'article', 'articles') : 'Rien à ajouter')];
      };
      const maj = () => f.maj(corps(), pied());
      const f = ouvrir('Ingrédients', corps(), pied());
    };
    etape1();
  };

  /* ---------- Options de la semaine ---------- */

  const ouvrirReglages = () => {
    const corps = () => [
      el('div', {}, el('strong', {}, 'Repas affichés'), MOMENTS.map(([m, n]) => {
        const on = E.reglages.moments.includes(m);
        return el('div', { class: 'course' }, el('button', { type: 'button', class: 'course__prendre planning__reglage', 'aria-pressed': String(on), 'data-f': m, onclick: () => {
          const moments = MOMENTS.map((x) => x[0]).filter((y) => (y === m ? !on : E.reglages.moments.includes(y)));
          if (!moments.length) { dire('Garde au moins un repas.'); return; }
          changer({ quoi: 'reglages', moments });
        } }, n, el('span', { class: 'inter' + (on ? ' inter--on' : ''), 'aria-hidden': 'true' })));
      })),
      el('div', { class: 'courses-fen__pour' }, el('strong', {}, 'D\'habitude, on est'), compteur(E.reglages.pers, (pers) => changer({ quoi: 'reglages', pers }), 'h')),
      E.foyer.length > 1 ? el('p', { class: 'petit' }, 'Ces réglages sont communs au foyer.') : null,
    ];
    const f = ouvrir('Réglages du planning', corps());
    majFenetre = () => { if (f.ouverte()) f.maj(corps()); else majFenetre = null; };
  };

  const ouvrirRecopier = () => {
    const depart = sem;
    ouvrir('Recopier la semaine', [el('p', { class: 'petit' }, 'Vers quelle semaine ? Les repas qui y sont déjà prévus ne bougent pas.'),
      [1, 2, 3, 4].map((n) => {
        const l = plus(depart, 7 * n);
        const nb = deLaSemaine(l).length;
        return el('button', { type: 'button', class: 'courses-menu planning__cible', onclick: () => {
          const cs = deLaSemaine(depart).filter((x) => !occupant(E, plus(x.j, 7 * n), x.m)).flatMap((x) => poserRepas(x, plus(x.j, 7 * n), x.m));
          C.fermer();
          sem = l;
          if (!cs.length) { rendre(); dire('Rien à recopier : tout est déjà pris.'); return; }
          changer(...cs);
          dire('Semaine recopiée.', () => changer(enlever(cs)));
        } }, el('span', {}, semaineNom(l)), el('small', {}, nb ? pluriel(nb, 'repas prévu', 'repas prévus') : 'libre'));
      })].flat());
  };

  const ouvrirMenu = () => {
    const plein = deLaSemaine(sem);
    ouvrir(semaineNom(sem), [
      plein.length ? el('button', { type: 'button', class: 'courses-menu', onclick: ouvrirRecopier }, icone('presse-papiers', 32), 'Recopier cette semaine') : null,
      el('button', { type: 'button', class: 'courses-menu', onclick: ouvrirReglages }, icone('reglages-affichage', 32), 'Réglages du planning'),
      plein.length ? el('button', { type: 'button', class: 'courses-menu courses-menu--danger', onclick: () => {
        const retour = deLaSemaine(sem).flatMap((x) => remettre(x));
        C.fermer();
        changer(enlever(deLaSemaine(sem).flatMap((x) => x.plats)));
        dire('Semaine vidée.', () => changer(...retour));
      } }, icone('poubelle', 32), 'Vider cette semaine') : null,
    ].filter(Boolean));
  };

  $('faire-courses').addEventListener('click', ouvrirCourses);
  $('idees').addEventListener('click', ouvrirIdees);
  $('ouvrir-menu').addEventListener('click', ouvrirMenu);

  /* ---------- Départ ---------- */

  calculer();
  // Bouton « Planifier » d'une recette : on arrive avec la recette en main
  const aPlanifier = Number(new URLSearchParams(location.search).get('planifier'));
  if (aPlanifier) {
    history.replaceState(null, '', 'planification.php'); // recharger la page ne doit pas recommencer
    if (fiche({ r: aPlanifier })) { pose = { r: aPlanifier, t: fiche({ r: aPlanifier }).t }; mode = 'sem'; }
  }
  rendre();
  if (file.length) synchroniser();
})();

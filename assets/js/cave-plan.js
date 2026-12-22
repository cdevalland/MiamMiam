// MiamMiam — plan de la cave : chercher, ranger, déplacer et sortir des bouteilles, régler les emplacements.
//
// Une place s'écrit « A5-6 » : emplacement A, rangée 5, colonne 6 (voir inc/cave-plan.php).

(() => {
  const { el, pluriel, bulle, ouvrir, fermer } = window.mmCave;
  const D = JSON.parse(document.getElementById('donnees-plan').textContent);
  const $ = (id) => document.getElementById(id);
  const dire = (t, action) => window.mmMessage(t, action);
  const norm = (s) => String(s).toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');
  const etroit = window.matchMedia('(max-width: 900px)');

  let P = D.plan;         // emplacements, places et vins, tels que le serveur les connaît
  let lettre = P.lieux.length ? P.lieux[0].l : '';
  let q = '';
  let couleurs = [];
  let vite = false;
  let choisie = null;     // place touchée
  let pose = null;        // { vin, faits: [[places], …] } : on range ; { vin, de } : on déplace
  let suite = false;      // remplir les places suivantes d'un coup
  let neuves = [];        // places qui viennent de changer
  let tout = false;       // sur téléphone : toute la cave d'un coup

  /* ---------- Petits outils ---------- */

  const vin = (id) => P.vins.find((v) => v.id === id);
  const nom = (v) => v.titre + (v.cuvee ? ', ' + v.cuvee : '');
  const detail = (v) => [v.app, v.m || 'sans millésime'].filter(Boolean).join(', ');
  const lieu = () => P.lieux.find((l) => l.l === lettre);
  const colonnes = (casiers) => casiers.reduce((t, k) => t + k[0], 0);
  const nbPlaces = (casiers) => casiers.reduce((t, k) => t + k[0] * k[1], 0);
  const hauteur = (casiers, c) => { for (const [n, h] of casiers) { if (c <= n) return h; c -= n; } return 0; };
  const lire = (p) => { const m = /^([A-Z])(\d+)-(\d+)$/.exec(p); return [m[1], Number(m[2]), Number(m[3])]; };
  const placesDe = (id) => Object.keys(P.places).filter((p) => P.places[p] === id).sort((a, b) => {
    const x = lire(a);
    const y = lire(b);
    return x[0].localeCompare(y[0]) || x[1] - y[1] || x[2] - y[2];
  });
  const reste = (v) => v.stock - placesDe(v.id).length;
  const pastille = (v) => el('span', { class: 'pastille-vin', style: 'background:' + D.couleurs[v.c].pastille });

  const passe = (v, place) => {
    if (couleurs.length && !couleurs.includes(v.c)) return false;
    if (vite && v.quand !== 'À boire vite') return false;
    const t = norm(q).trim();
    if (!t) return true;
    const ici = /^([a-z])\s*-?(\d+)(?:[-,. ]+(\d+)?)?$/.exec(t); // « a5-6 » : une place ; « a5 » : une rangée
    if (ici) {
      const [l, r, c] = lire(place);
      return l.toLowerCase() === ici[1] && r === Number(ici[2]) && (!ici[3] || c === Number(ici[3]));
    }
    const mots = norm([v.titre, v.cuvee, v.app, D.couleurs[v.c].nom, v.m || '', v.mots].join(' '));
    return t.split(/\s+/).every((m) => mots.includes(m));
  };

  /* ---------- Serveur : le plan change tout de suite à l'écran, puis chaque demande part à son tour ---------- */

  let file = Promise.resolve();
  let enAttente = 0;
  const recevoir = (plan) => {
    P = plan;
    if (!lieu()) lettre = P.lieux.length ? P.lieux[0].l : '';
    if (pose && !vin(pose.vin)) pose = null;
  };
  const envoyer = (donnees) => {
    enAttente++;
    const r = file.then(() => window.mmApi('cave-plan', donnees, { keepalive: true })); // va au bout même si on quitte la page
    file = r.then((x) => { if (--enAttente === 0) { recevoir(x.plan); rendre(); } }, () => { enAttente--; });
    return r;
  };
  // Des demandes attendent encore leur tour : le navigateur demande confirmation avant de quitter la page
  window.addEventListener('beforeunload', (ev) => { if (enAttente) { ev.preventDefault(); ev.returnValue = ''; } });
  // Refusé (la place vient d'être prise, plus de réseau…) : on le dit, et on relit le plan
  const rate = (e) => {
    dire('Pas enregistré : ' + e.message);
    pose = null;
    neuves = [];
    envoyer({ quoi: '' }).catch(() => {});
    rendre();
  };

  /* ---------- Ranger, déplacer ---------- */

  const commencer = (id) => {
    pose = { vin: id, faits: [] };
    choisie = null;
    neuves = [];
    q = $('recherche').value = '';
    couleurs = [];
    vite = false;
    rendre();
    $('plan-zone').scrollIntoView({ block: 'start', behavior: 'smooth' });
  };

  // Les places libres à remplir en partant de celle-ci : la suite de la rangée, puis les rangées du dessous
  const libresDepuis = (place, nb) => {
    const [l, r0, c0] = lire(place);
    const { casiers } = lieu();
    const max = Math.max(...casiers.map((k) => k[1]));
    const r = [];
    for (let y = r0, x = c0; y <= max && r.length < nb; x++) {
      if (x > colonnes(casiers)) { x = 0; y++; continue; }
      if (y <= hauteur(casiers, x) && !P.places[l + y + '-' + x]) r.push(l + y + '-' + x);
    }
    return r;
  };

  const poser = (place, id) => {
    const v = vin(id);
    const la = libresDepuis(place, pose && suite ? reste(v) : 1);
    for (const p of la) P.places[p] = id;
    neuves = pose ? [...neuves, ...la] : la;
    choisie = null;
    if (pose) pose.faits.push(la);
    const encore = reste(v);
    if (!encore) {
      pose = null;
      dire(la.length > 1 ? 'Tout est rangé, de ' + la[0] + ' à ' + la[la.length - 1] + '.' : 'Rangée en ' + la[0] + '. Tout est rangé.');
    } else if (!pose) dire('Rangée en ' + la[0] + '. Encore ' + encore + ' à ranger.');
    else if (suite) dire('Plus de place libre après : choisis une autre place pour les ' + encore + ' qui restent.');
    envoyer({ quoi: 'poser', vin: id, places: la }).catch(rate);
    rendre();
  };

  const annuler = () => {
    const la = pose.faits.pop();
    for (const p of la) delete P.places[p];
    neuves = neuves.filter((p) => !la.includes(p));
    envoyer({ quoi: 'retirer', vin: pose.vin, places: la }).catch(rate);
    rendre();
  };

  const deplacer = (vers) => {
    const { de, vin: id } = pose;
    pose = null;
    if (vers !== de) {
      const autre = P.places[vers];
      if (autre) P.places[de] = autre; else delete P.places[de];
      P.places[vers] = id;
      neuves = [vers];
      dire(autre ? 'Les deux bouteilles ont échangé leurs places.' : 'Bouteille déplacée en ' + vers + '.');
      envoyer({ quoi: 'deplacer', vin: id, de, vers }).catch(rate);
    }
    rendre();
  };

  const toucher = (place) => {
    if (tout && etroit.matches) { // trop petit pour viser : on agrandit à cet endroit
      tout = false;
      if (!pose) choisie = place;
      rendre();
      viser(place);
      return;
    }
    if (pose && pose.de) deplacer(place);
    else if (pose) { if (P.places[place]) dire('La place ' + place + ' est déjà prise.'); else poser(place, pose.vin); }
    else { choisie = choisie === place ? null : place; neuves = []; rendre(); }
  };

  /** Amène une place au milieu de l'écran. */
  const viser = (place) => {
    const x = $('p-' + place);
    if (x) x.scrollIntoView({ block: 'center', inline: 'center' });
  };

  /* ---------- Dessin ---------- */

  const rendre = () => {
    const actif = document.activeElement && document.activeElement.id;
    const l = lieu();
    $('vide').hidden = !!l;
    $('plan-zone').hidden = !l;
    rendreFiltres();
    rendreARanger(!!l);
    if (l) rendrePlan(l);
    rendrePanneau(l);
    if (actif && $(actif) && document.activeElement !== $(actif)) $(actif).focus({ preventScroll: true });
  };

  const rendreFiltres = () => {
    const nb = (f) => P.vins.filter(f).reduce((t, v) => t + v.stock, 0);
    const b = Object.entries(D.couleurs).map(([k, c]) => {
      const n = nb((v) => v.c === k);
      if (!n && !couleurs.includes(k)) return null;
      return bulle(c.nom, couleurs.includes(k), () => { couleurs = couleurs.includes(k) ? couleurs.filter((x) => x !== k) : [...couleurs, k]; choisie = null; rendre(); },
        el('span', { class: 'pastille-vin', style: 'background:' + c.pastille }), el('span', { class: 'bulle__nb' }, '(' + n + ')'));
    });
    const n = nb((v) => v.quand === 'À boire vite');
    if (n || vite) b.push(bulle('À boire vite', vite, () => { vite = !vite; choisie = null; rendre(); }, null, el('span', { class: 'bulle__nb' }, '(' + n + ')')));
    b.filter(Boolean).forEach((x, k) => { x.id = 'f-' + k; });
    $('filtres').replaceChildren(...b.filter(Boolean));
  };

  const aRanger = () => P.vins.filter((v) => reste(v) > 0);

  const rendreARanger = (dessine) => {
    const la = aRanger();
    $('a-ranger').hidden = !dessine || !la.length || !!pose;
    $('a-ranger-titre').textContent = 'À ranger : ' + pluriel(la.reduce((t, v) => t + reste(v), 0), 'bouteille');
    $('a-ranger-liste').replaceChildren(...la.map((v) => el('div', { class: 'a-ranger__vin' }, pastille(v),
      el('span', {}, el('strong', {}, nom(v)), el('span', { class: 'petit' }, detail(v) + ' · ' + pluriel(reste(v), 'bouteille'))),
      el('button', { type: 'button', class: 'pilule', 'aria-label': 'Ranger ' + nom(v) + ', ' + detail(v), onclick: () => commencer(v.id) }, 'Ranger'))));
  };

  const rendrePlan = (l) => {
    const cherche = !!(q.trim() || couleurs.length || vite);
    const memeVin = choisie ? P.places[choisie] : null;
    const ici = Object.keys(P.places).filter((p) => lire(p)[0] === l.l);
    const trouvees = ici.filter((p) => passe(vin(P.places[p]), p));

    const place = (p) => {
      const v = vin(P.places[p]);
      let classe = 'place';
      if (v) {
        if (choisie === p || (pose && pose.de === p)) classe += ' place--visee';
        else if ((memeVin && memeVin === v.id) || neuves.includes(p)) classe += ' place--marquee';
        if ((cherche && !passe(v, p)) || (memeVin && memeVin !== v.id)) classe += ' place--pale';
      } else if (pose || choisie === p) classe += ' place--libre';
      const aide = p + ' : ' + (v ? nom(v) + ', ' + detail(v) : 'place libre');
      return el('button', { type: 'button', class: classe, id: 'p-' + p, 'aria-label': aide, title: aide, onclick: () => toucher(p) },
        v ? el('span', { class: 'place__b place__b--' + v.c }, v.m ? String(v.m).slice(-2) : '•') : null);
    };
    const suiteDe = (n, f) => Array.from({ length: n }, (_, k) => f(k + 1));
    let avant = 0;
    const blocs = l.casiers.map(([n, h]) => {
      const debut = avant;
      avant += n;
      return el('div', {},
        el('div', { class: 'plan__cols', 'aria-hidden': 'true' }, suiteDe(n, (c) => el('span', {}, debut + c))),
        el('div', { class: 'casier' }, suiteDe(h, (r) => el('div', { class: 'casier__rang' }, suiteDe(n, (c) => place(l.l + r + '-' + (debut + c)))))));
    });
    const gauche = $('cadre').scrollLeft;
    $('plan').classList.toggle('plan--tout', tout);
    $('plan').style.setProperty('--n', colonnes(l.casiers));
    $('plan').style.setProperty('--k', l.casiers.length);
    $('plan').replaceChildren(el('div', { class: 'plan__rangs', 'aria-hidden': 'true' }, el('span', {}, l.l),
      suiteDe(Math.max(...l.casiers.map((k) => k[1])), (r) => el('span', {}, r))), ...blocs);
    $('cadre').scrollLeft = gauche;

    $('lieux').replaceChildren(...P.lieux.map((x) => {
      const b = bulle(x.nom, x.l === lettre, () => { lettre = x.l; choisie = null; $('cadre').scrollLeft = 0; rendre(); }, el('strong', {}, x.l));
      b.id = 'l-' + x.l;
      return b;
    }), el('button', { type: 'button', class: 'mini', onclick: () => reglerLieu(null) }, '+ Emplacement'));
    $('zoom').textContent = tout ? 'Agrandir' : 'Tout voir';
    const libres = nbPlaces(l.casiers) - ici.length;
    const ailleurs = cherche ? Object.keys(P.places).filter((p) => lire(p)[0] !== l.l && passe(vin(P.places[p]), p)).length : 0;
    $('resume').textContent = cherche
      ? pluriel(trouvees.length, 'bouteille') + (trouvees.length > 1 ? ' trouvées' : ' trouvée') + (ailleurs ? ', et ' + ailleurs + ' dans un autre emplacement' : '')
      : pluriel(ici.length, 'bouteille') + ' · ' + pluriel(libres, 'place') + (libres > 1 ? ' libres' : ' libre');
  };

  const bouton = (texte, faire, classe = 'pilule') => el('button', { type: 'button', class: classe, onclick: faire }, texte);
  const fermerPanneau = () => el('button', { type: 'button', class: 'fermer', 'aria-label': 'Fermer', onclick: () => { choisie = null; rendre(); } }, '×');
  const tete = (coord, titre, texte, fin) => el('div', { class: 'plan-panneau__tete' }, coord ? el('span', { class: 'coord' }, coord) : null,
    el('span', {}, el('strong', {}, titre), texte ? el('span', { class: 'petit' }, texte) : null), fin);

  const rendrePanneau = (l) => {
    const v = pose ? vin(pose.vin) : choisie && vin(P.places[choisie]);
    let contenu = null;
    if (!l) contenu = null;
    else if (pose && pose.de) {
      contenu = [tete(pose.de, 'Où mettre cette bouteille ?', 'Touche une place libre, ou une autre bouteille pour échanger.'),
        el('div', { class: 'bulles' }, bouton('Annuler', () => { pose = null; rendre(); }, 'mini'))];
    } else if (pose) {
      contenu = [tete(null, nom(v) + ' : encore ' + reste(v), suite ? 'Touche la première place : les suivantes se remplissent toutes seules.' : 'Touche une place libre pour chaque bouteille.'),
        el('div', { class: 'bulles' },
          reste(v) > 1 ? bulle('Remplir les places suivantes', suite, () => { suite = !suite; rendre(); }) : null,
          pose.faits.length ? bouton('Annuler le dernier geste', annuler, 'mini') : null,
          bouton(pose.faits.length ? 'Terminé' : 'Plus tard', () => { pose = null; rendre(); }, 'mini'))];
    } else if (v) {
      contenu = [tete(choisie, nom(v), detail(v) + ' · ' + pluriel(placesDe(v.id).length, 'bouteille') + ' sur le plan', fermerPanneau()),
        el('div', { class: 'plan-panneau__actions' },
          bouton('Sortir cette bouteille', () => ouvrirSortie(v), 'gros-bouton'),
          bouton('Déplacer', () => { pose = { vin: v.id, de: choisie }; choisie = null; neuves = []; rendre(); }),
          el('a', { class: 'pilule', href: 'vin.php?id=' + v.id }, 'Voir la fiche'))];
    } else if (choisie) {
      const la = aRanger();
      const place = choisie;
      contenu = [tete(choisie, 'Place libre', la.length ? 'Y ranger une bouteille de :' : 'Toutes les bouteilles sont rangées. Pour en changer une de place, touche-la puis « Déplacer ».', fermerPanneau()),
        la.length ? el('div', { class: 'bulles plan-panneau__choix' }, la.map((x) => el('button', { type: 'button', class: 'bulle', onclick: () => poser(place, x.id) }, pastille(x), nom(x) + ', ' + (x.m || x.app)))) : null];
    }
    $('panneau').hidden = !contenu;
    $('panneau').replaceChildren(...(contenu || []).filter(Boolean));
  };

  /* ---------- Sortir une bouteille ---------- */

  let raison = 'bue';
  let aSortir = null;
  const rendreRaisons = () => $('raisons').replaceChildren(...Object.entries(D.raisons).map(([k, n]) => bulle(n, raison === k, () => { raison = k; rendreRaisons(); })));
  const ouvrirSortie = (v) => {
    raison = 'bue';
    aSortir = { vin: v.id, places: [choisie] };
    $('sortie-titre').textContent = 'Sortir la bouteille ' + choisie;
    $('sortie-vin').replaceChildren(el('strong', {}, nom(v)), ' · ' + detail(v));
    $('form-sortie').querySelector('[data-erreur]').hidden = true;
    rendreRaisons();
    ouvrir('sortie');
  };

  /** Envoie un formulaire de fenêtre ; l'erreur s'affiche dedans. */
  const valider = (form, donnees, fini) => {
    const boutonEnvoi = form.querySelector('[type=submit]');
    const erreur = form.querySelector('[data-erreur]');
    boutonEnvoi.disabled = true; // un double toucher ne compte qu'une fois
    erreur.hidden = true;
    envoyer(donnees).then((r) => { recevoir(r.plan); fermer(); fini(r); rendre(); })
      .catch((e) => { erreur.textContent = e.message; erreur.hidden = false; })
      .finally(() => { boutonEnvoi.disabled = false; });
  };
  $('form-sortie').addEventListener('submit', (ev) => {
    ev.preventDefault();
    const { vin: id, places } = aSortir;
    valider(ev.target, { quoi: 'sortir', vin: id, places, raison }, () => {
      choisie = null;
      dire('C\'est noté. La place ' + places[0] + ' est libre.', raison === 'bue' ? { nom: 'Noter le vin', lien: 'vin.php?id=' + id } : null);
    });
  });

  /* ---------- Régler un emplacement ---------- */

  let R = null; // { l: lettre ou '', avant, casiers: [[colonnes, rangées, casier d'avant ou null], …] }
  const reglerLieu = (l) => {
    R = l ? { l: l.l, avant: l.casiers, casiers: l.casiers.map(([c, r], k) => [c, r, k]) }
      : { l: '', avant: null, casiers: (P.lieux.length ? [[6, 6]] : D.depart).map(([c, r]) => [c, r, null]) };
    $('lieu-titre').textContent = l ? 'Emplacement ' + l.l : 'Nouvel emplacement';
    $('form-lieu').elements.nom.value = l ? l.nom : P.lieux.length ? '' : 'Cave';
    $('form-lieu').querySelector('[data-erreur]').hidden = true;
    $('lieu-supprimer').hidden = !l;
    $('lieu-supprimer').open = false;
    rendreLieu();
    ouvrir('lieu');
  };
  const rendreLieu = () => {
    const actif = document.activeElement && document.activeElement.id;
    $('casiers').replaceChildren(...R.casiers.map((k, i) => el('section', { class: 'casier-regle' },
      el('div', { class: 'casier-regle__tete' }, el('h3', {}, 'Casier ' + (i + 1)),
        R.casiers.length > 1 ? bouton('Retirer', () => { R.casiers.splice(i, 1); rendreLieu(); }, 'mini') : null),
      ['Colonnes', 'Rangées'].map((n, d) => {
        const pas = (x, signe, mot) => el('button', { type: 'button', class: 'fermer', id: 'k-' + i + '-' + d + '-' + mot, 'aria-label': mot + ' de ' + n.toLowerCase() + ', casier ' + (i + 1),
          'aria-disabled': k[d] + x < 1 || k[d] + x > D.max.cote ? 'true' : null, onclick: () => { k[d] = Math.max(1, Math.min(D.max.cote, k[d] + x)); rendreLieu(); } }, signe);
        return el('div', { class: 'combien' }, el('span', {}, n), pas(-1, '−', 'Moins'), el('output', {}, k[d]), pas(1, '+', 'Plus'));
      }))));
    $('casier-plus').hidden = R.casiers.length >= D.max.casiers;
    $('lieu-total').textContent = 'En tout : ' + pluriel(colonnes(R.casiers), 'colonne') + ', ' + pluriel(nbPlaces(R.casiers), 'place');
    if (actif && $(actif)) $(actif).focus();
  };
  $('casier-plus').addEventListener('click', () => { const d = R.casiers[R.casiers.length - 1]; R.casiers.push([d[0], d[1], null]); rendreLieu(); });
  $('form-lieu').addEventListener('submit', (ev) => {
    ev.preventDefault();
    valider(ev.target, { quoi: 'lieu', lieu: R.l, nom: ev.target.elements.nom.value, casiers: R.casiers, avant: R.avant }, (r) => {
      lettre = r.lieu || R.l;
      choisie = null;
      neuves = [];
      dire(r.perdues ? pluriel(r.perdues, 'bouteille') + ' sans place : à retrouver dans « À ranger ».' : 'Emplacement ' + lettre + ' enregistré.');
    });
  });
  $('lieu-oter').addEventListener('click', () => {
    valider($('form-lieu'), { quoi: 'supprimer', lieu: R.l }, () => { choisie = null; dire('Emplacement ' + R.l + ' supprimé.'); });
  });
  $('regler').addEventListener('click', () => reglerLieu(lieu()));
  $('dessiner').addEventListener('click', () => reglerLieu(null));

  /* ---------- Départ ---------- */

  $('zoom').addEventListener('click', () => { tout = !tout; rendre(); });
  $('recherche').addEventListener('input', () => { q = $('recherche').value; choisie = null; rendre(); });
  document.addEventListener('keydown', (ev) => {
    if (ev.key === 'Escape' && !document.body.classList.contains('fige') && (choisie || pose)) { choisie = null; pose = null; rendre(); }
  });
  // De retour sur la page : quelqu'un du foyer a pu ranger entre-temps
  document.addEventListener('visibilitychange', () => { if (!document.hidden && !pose) envoyer({ quoi: '' }).catch(() => {}); });

  const demande = new URLSearchParams(location.search);
  const premier = demande.get('place') || (placesDe(Number(demande.get('vin')))[0] || null);
  if (premier && /^[A-Z]\d+-\d+$/.test(premier) && P.places[premier]) { choisie = premier; lettre = lire(premier)[0]; }
  rendre();
  if (choisie) viser(choisie);
  const v = vin(Number(demande.get('ranger')));
  if (v && lieu() && reste(v) > 0) commencer(v.id);
  // Un rechargement ne recommence pas la demande
  if (location.search) history.replaceState(null, '', 'cave-plan.php');
})();

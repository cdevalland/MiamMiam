// MiamMiam — page Courses.
//
// « serveur » est le dernier état reçu ; « file » contient mes changements pas encore envoyés.
// Ce qu'on affiche est toujours : serveur + file. Sans réseau, la file grossit et reste gardée dans
// le téléphone ; au retour du réseau elle part d'un coup. Chaque changement peut être rejoué sans doublon.

(() => {
  const C = window.mmCourses;
  const { el, icone, cle } = C;
  const D = JSON.parse(document.getElementById('donnees-courses').textContent);
  const $ = (id) => document.getElementById(id);
  const dire = (t, action) => window.mmMessage && window.mmMessage(t, action);
  const pluriel = (n, un, plus) => n + ' ' + (n > 1 ? plus : un);
  const CLE = 'miammiam-courses-' + D.moi;

  let serveur = D.etat;
  let file = [];
  let liste = null; // liste affichée
  try {
    const s = JSON.parse(localStorage.getItem(CLE) || 'null');
    if (s) {
      // Sans réseau, la page gardée par le téléphone peut être plus ancienne que le dernier état reçu
      if (s.serveur && s.serveur.quand > serveur.quand) serveur = s.serveur;
      file = Array.isArray(s.file) ? s.file : [];
      liste = s.liste || null;
    }
  } catch (e) { /* navigation privée */ }
  const garder = () => { try { localStorage.setItem(CLE, JSON.stringify({ serveur, file, liste })); } catch (e) { /* navigation privée */ } };

  /* ---------- Changements ---------- */

  // Un produit ajouté à la main et mis dans le caddie devient un produit habituel (voir courses_retenir)
  const retenir = (E, x) => {
    const h = E.habitues.find((y) => C.norm(y.n) === C.norm(x.n));
    if (x.p && h) Object.assign(h, { q: x.q, u: x.u, f: h.f + 1 });
    else if (x.p) E.habitues.push({ n: x.n, q: x.q, u: x.u, f: 1 });
    else if (h && --h.f < 1) E.habitues.splice(E.habitues.indexOf(h), 1);
  };
  // Voir habitue_renommer
  const renommerHabituel = (E, ancien, nouveau) => {
    const trouver = (n) => E.habitues.find((y) => C.norm(y.n) === C.norm(n));
    const de = trouver(ancien);
    const vers = trouver(nouveau);
    if (!de) return;
    if (vers && vers !== de) { vers.f += de.f; E.habitues.splice(E.habitues.indexOf(de), 1); } else de.n = nouveau;
  };
  // Mêmes effets que courses_changement() dans inc/courses.php
  const appliquer = (E, c) => {
    const vise = new Set(c.ids || []);
    switch (c.quoi) {
      case 'ajouter': {
        if (E.lignes.some((x) => x.id === c.id)) return;
        const l = E.listes.find((x) => x.id === c.l) || E.listes[0];
        E.lignes.push({ id: c.id, l: l.id, n: c.n, q: c.q, u: c.u || '', r: c.r || null, a: c.a || D.prenom, p: !!c.p });
        return;
      }
      case 'prendre': E.lignes.forEach((x) => {
        if (!vise.has(x.id) || x.p === c.p) return;
        x.p = c.p;
        if (!x.r) retenir(E, x);
        if (x.p && E.garde[cle(x.n)]) E.garde[cle(x.n)] = 'plein';
      }); return;
      case 'renommer': E.lignes.forEach((x) => {
        if (!vise.has(x.id)) return;
        if (c.h && !x.r) renommerHabituel(E, x.n, c.n);
        x.n = c.n;
      }); return;
      case 'oublier': E.habitues = E.habitues.filter((h) => !c.noms.includes(h.n)); return;
      case 'quantite': E.lignes.forEach((x) => { if (vise.has(x.id)) x.q = c.q; }); return;
      case 'supprimer': E.lignes = E.lignes.filter((x) => !vise.has(x.id)); return;
      case 'liste-creer': if (!E.listes.some((x) => x.id === c.id)) E.listes.push({ id: c.id, nom: c.nom, icone: c.icone, principale: false }); return;
      case 'liste-supprimer': E.listes = E.listes.filter((x) => x.id !== c.id); E.lignes = E.lignes.filter((x) => x.l !== c.id); return;
      case 'rayon': E.memoire[c.article] = c.rayon; return;
      case 'ordre': E.ordre = c.ordre; return;
      case 'maison': E.maison = E.maison.filter((m) => m.toLowerCase() !== c.nom.toLowerCase()).concat(c.oui ? [c.nom] : []); return;
    }
  };
  let E = null; // état affiché
  const calculer = () => {
    E = JSON.parse(JSON.stringify(serveur));
    // État gardé dans le téléphone avant l'arrivée de ces nouveautés
    E.habitues = E.habitues || [];
    E.garde = E.garde || {};
    Object.keys(C.RAYONS).forEach((r) => { if (!E.ordre.includes(r)) E.ordre.push(r); });
    file.forEach((c) => appliquer(E, c));
    if (!E.listes.some((l) => l.id === liste)) liste = E.listes[0].id;
  };
  const changer = (...cs) => { file.push(...cs); calculer(); garder(); rendre(); synchroniser(); };
  // Remet des lignes supprimées (bouton « Annuler »)
  const remettre = (lignes) => lignes.map((x) => ({ quoi: 'ajouter', id: x.id, l: x.l, n: x.n, q: x.q, u: x.u, r: x.r, a: x.a, p: x.p }));

  /* ---------- Échanges avec le serveur ---------- */

  let enCours = false;
  let panne = ''; // '' : tout va bien
  const appeler = async (action, donnees) => {
    const arret = new AbortController();
    const minuteur = setTimeout(() => arret.abort(), 12000);
    try {
      const rep = await fetch('api.php?action=' + action, {
        method: 'POST', credentials: 'same-origin', signal: arret.signal,
        headers: { 'Content-Type': 'application/json', 'X-CSRF': document.querySelector('meta[name=csrf]').content },
        body: JSON.stringify(donnees),
      });
      if (rep.status === 401) throw Object.assign(new Error('Tu n\'es plus connecté. Reconnecte-toi pour envoyer tes changements.'), { connu: true });
      if (rep.status === 400) throw Object.assign(new Error('La page a expiré. Recharge-la pour envoyer tes changements.'), { connu: true });
      if (!rep.ok) throw Object.assign(new Error('MiamMiam ne répond pas bien. Nouvel essai dans un instant.'), { connu: true });
      return await rep.json();
    } finally { clearTimeout(minuteur); }
  };
  const synchroniser = async () => {
    if (enCours) return;
    enCours = true;
    const lot = file.slice(0, 200);
    const attendus = file.length;
    let encore = false;
    try {
      const rep = await appeler('courses', { version: serveur.version, changements: lot });
      const etaitEnPanne = panne;
      const neuf = !!rep.listes;
      file.splice(0, lot.length);
      serveur = neuf ? rep : { ...serveur, quand: rep.quand };
      panne = '';
      encore = file.length > 0;
      if (neuf || lot.length) { calculer(); garder(); }
      if (neuf || lot.length || etaitEnPanne) rendre();
      if (etaitEnPanne && attendus && !encore) dire('Réseau revenu : ' + pluriel(attendus, 'changement envoyé.', 'changements envoyés.'));
    } catch (e) {
      panne = e.connu ? e.message : 'Sans réseau';
      rendreEtat();
    } finally { enCours = false; }
    if (encore) synchroniser();
  };
  // Les changements des autres arrivent en quelques secondes, tant que la page est visible
  setInterval(() => { if (document.visibilityState === 'visible') synchroniser(); }, 5000);
  document.addEventListener('visibilitychange', () => { if (document.visibilityState === 'visible') synchroniser(); });
  window.addEventListener('online', synchroniser);

  /* ---------- Affichage ---------- */

  // Regroupe les lignes d'une liste par article : [{ cle, n, lignes, rayon }]
  const regrouper = (lignes) => {
    const g = new Map();
    for (const x of lignes) {
      const k = cle(x.n);
      if (!g.has(k)) g.set(k, { cle: k, n: x.n, lignes: [], rayon: E.memoire[k] || C.deviner(x.n) });
      g.get(k).lignes.push(x);
    }
    return Array.from(g.values());
  };
  const deLaListe = (pris) => E.lignes.filter((x) => x.l === liste && x.p === pris);
  const autres = () => E.foyer.filter((m) => !m.moi).map((m) => m.prenom);
  const ids = (g) => g.lignes.map((x) => x.id);

  const ligne = (g, pris) => {
    const seul = autres().length === 0;
    const dou = Array.from(new Set(g.lignes.filter((x) => x.r || !seul).map((x) => x.r || x.a).filter(Boolean))).join(', ');
    return el('div', { class: 'course' + (pris ? ' course--pris' : '') },
      el('button', { type: 'button', class: 'course__prendre', 'data-f': (pris ? 'p-' : 'a-') + g.cle, 'aria-label': (pris ? 'Remettre dans la liste : ' : 'Mettre dans le caddie : ') + g.n,
        onclick: () => changer({ quoi: 'prendre', ids: ids(g), p: !pris }) },
        el('span', { class: 'case' + (pris ? ' case--on' : ''), 'aria-hidden': 'true' }, pris ? '✓' : ''),
        el('span', { class: 'course__nom' }, el('strong', {}, g.n), !pris && dou ? el('small', {}, dou) : null),
        el('span', { class: 'course__qte' }, C.total(g.lignes))),
      pris ? null : el('button', { type: 'button', class: 'course__plus', 'aria-label': 'Modifier ' + g.n, 'data-f': 'm-' + g.cle, onclick: () => ouvrirArticle(g.cle) }, '···'));
  };

  const rendreEtat = () => {
    const nb = regrouper(deLaListe(false)).length;
    $('reste').textContent = pluriel(nb, 'article à prendre', 'articles à prendre');
    const a = autres();
    $('partage').textContent = a.length ? 'Partagée avec ' + a.join(', ').replace(/, ([^,]*)$/, ' et $1') : 'Liste visible par toi seul';
    $('attente').hidden = !panne;
    $('attente').textContent = panne + (panne === 'Sans réseau' && file.length ? ' · ' + pluriel(file.length, 'changement à envoyer', 'changements à envoyer') : '');
  };

  const rendre = () => {
    rendreEtat();
    C.garderFocus($('listes'), () => $('listes').replaceChildren(
      ...E.listes.map((l) => C.bulleListe({ ...l, nb: new Set(E.lignes.filter((x) => x.l === l.id && !x.p).map((x) => cle(x.n))).size }, l.id === liste, () => { liste = l.id; garder(); rendre(); })),
      el('button', { type: 'button', class: 'bulle bulle--plus', 'data-f': 'nouvelle', onclick: ouvrirNouvelle }, '+ Nouvelle liste')));

    const groupes = regrouper(deLaListe(false));
    const pris = regrouper(deLaListe(true));
    const recettes = Array.from(new Set(E.lignes.filter((x) => x.l === liste && x.r).map((x) => x.r)));
    const blocs = [];
    if (!groupes.length) {
      blocs.push(el('div', { class: 'vide courses__vide' }, icone('liste-panier', 84), el('p', { class: 'vide__titre' }, 'Plus rien à acheter'),
        el('p', { class: 'petit' }, 'Tape un article au-dessus, ou ajoute une recette.')));
    }
    blocs.push(el('div', { class: 'rayons' }, E.ordre.map((r) => {
      const ici = groupes.filter((g) => g.rayon === r);
      return ici.length ? el('section', { class: 'rayon' }, el('div', { class: 'rayon__carte' },
        el('h2', {}, C.iconeRayon(r, 38), C.RAYONS[r]), ici.map((g) => ligne(g, false)))) : null;
    })));
    if (recettes.length) {
      blocs.push(el('section', { class: 'courses__recettes' }, el('h2', {}, 'Recettes dans cette liste'), el('div', { class: 'bulles' }, recettes.map((r) =>
        el('span', { class: 'courses__recette' }, el('img', { src: 'assets/icones/3d/recettes.webp', alt: '', width: 32, height: 32 }), r,
          el('button', { type: 'button', 'aria-label': 'Retirer ' + r + ' de la liste', onclick: () => {
            const l = E.lignes.filter((x) => x.l === liste && x.r === r);
            changer({ quoi: 'supprimer', ids: l.map((x) => x.id) });
            dire(r + ' : ingrédients retirés.', { nom: 'Annuler', faire: () => changer(...remettre(l)) });
          } }, '×'))))));
    }
    if (pris.length) {
      blocs.push(el('section', { class: 'rayon__carte courses__caddie' },
        el('div', { class: 'courses__caddie-tete' }, icone('liste-panier', 36), el('h2', {}, 'Dans le caddie (' + pris.length + ')'),
          el('button', { type: 'button', class: 'mini', onclick: () => {
            const l = deLaListe(true);
            changer({ quoi: 'supprimer', ids: l.map((x) => x.id) });
            dire('Caddie vidé.', { nom: 'Annuler', faire: () => changer(...remettre(l)) });
          } }, 'Vider le caddie')),
        pris.map((g) => ligne(g, true))));
    }
    C.garderFocus($('contenu'), () => $('contenu').replaceChildren(...blocs));
    suggerer();
  };

  /* ---------- Ajouter à la main ---------- */

  const ajouterTextes = (textes) => {
    const l = textes.map((t) => t.trim()).filter(Boolean).slice(0, 200).map((t) => ({ quoi: 'ajouter', id: C.uid(), l: liste, ...C.lire(t, D.unites) }));
    if (!l.length) return;
    changer(...l);
    dire(l.length > 1 ? l.length + ' articles ajoutés.' : l[0].n + ' : ajouté.');
  };
  $('ajout').addEventListener('submit', (e) => {
    e.preventDefault();
    const t = $('article').value;
    $('article').value = '';
    ajouterTextes([t]);
    suggerer();
    $('article').focus();
  });
  $('article').addEventListener('input', () => suggerer());
  // Coller plusieurs lignes : un article par ligne
  $('article').addEventListener('paste', (e) => {
    const t = e.clipboardData ? e.clipboardData.getData('text') : '';
    if (/\n/.test(t.trim())) { e.preventDefault(); ajouterTextes(t.split(/\n/)); }
  });

  /* ---------- Produits habituels ---------- */

  // Un par article, les plus achetés d'abord : [{ cle, n, q, u, f, noms, rayon, la (déjà dans la liste) }]
  const habituels = () => {
    const dedans = new Set(deLaListe(false).map((x) => cle(x.n)));
    const g = new Map();
    for (const h of E.habitues) {
      const k = cle(h.n);
      const vu = g.get(k);
      if (vu) { vu.f += h.f; vu.noms.push(h.n); } else g.set(k, { ...h, cle: k, noms: [h.n], rayon: E.memoire[k] || C.deviner(h.n), la: dedans.has(k) });
    }
    return Array.from(g.values()).sort((a, b) => b.f - a.f);
  };
  const enLigne = (h) => ({ quoi: 'ajouter', id: C.uid(), l: liste, n: h.n, q: h.q, u: h.u });
  const avecQuantite = (h) => { const q = C.total([h]); return h.n + (q ? ' · ' + q : ''); };

  // Sous le champ : les produits habituels dont un mot commence comme ce qu'on tape.
  // Une quantité tapée (« 3 lait ») remplace celle de la dernière fois.
  const suggerer = () => {
    const t = $('article').value.trim();
    const lu = t ? C.lire(t, D.unites) : null;
    const debut = lu ? C.norm(lu.n) : '';
    const trouves = debut.length < 2 ? [] : habituels().filter((h) => !h.la && (' ' + C.norm(h.n)).includes(' ' + debut)).slice(0, 6)
      .map((h) => (lu.q == null ? h : { ...h, q: lu.q, u: lu.u || h.u }));
    $('suggestions').hidden = !trouves.length;
    $('suggestions').replaceChildren(...trouves.map((h) => el('button', { type: 'button', class: 'bulle bulle--liste', 'aria-label': 'Ajouter ' + avecQuantite(h), onclick: () => {
      $('article').value = '';
      changer(enLigne(h));
      dire(h.n + ' : ajouté.');
      $('article').focus();
    } }, C.iconeRayon(h.rayon), avecQuantite(h))));
  };

  const ouvrirHabituels = () => {
    const choisis = new Set();
    let retirer = false; // on touche alors un produit pour l'enlever des habituels
    let q = '';
    let f = null;
    const maj = () => C.garderFocus(f.voile, () => f.maj(corps(), pied()));
    const champ = el('input', { type: 'search', placeholder: 'Chercher un produit', 'aria-label': 'Chercher un produit', autocomplete: 'off', 'data-f': 'champ', oninput: () => { q = C.norm(champ.value); resultats.replaceChildren(...produits()); } });
    // Pendant la recherche, seuls les résultats sont redessinés : le champ garde la main (et le clavier du téléphone)
    const recherche = el('div', { class: 'recherche recherche--petite' }, icone('loupe', 24), champ);
    const resultats = el('div', { class: 'courses-fen__resultats' });
    const bulle = (h) => {
      const oui = choisis.has(h.cle);
      if (retirer) {
        return el('span', { class: 'bulle bulle--retirer' }, h.n, el('button', { type: 'button', 'aria-label': 'Retirer ' + h.n + ' des produits habituels',
          onclick: () => { choisis.delete(h.cle); changer({ quoi: 'oublier', noms: h.noms }); maj(); } }, '×'));
      }
      return el('button', { type: 'button', class: 'bulle bulle--liste' + (h.la ? ' bulle--la' : oui ? ' bulle--verte' : ''), disabled: h.la, 'aria-pressed': String(oui), 'data-f': 'h-' + h.cle,
        onclick: () => { if (oui) choisis.delete(h.cle); else choisis.add(h.cle); maj(); } }, (oui && !h.la ? '✓ ' : '') + avecQuantite(h) + (h.la ? ' · déjà dans la liste' : ''));
    };
    const corps = () => {
      const tous = habituels();
      if (tous.length) resultats.replaceChildren(...produits());
      return tous.length ? [recherche, resultats] : [el('p', {}, 'Rien pour l\'instant. Quand tu mets dans le caddie un article ajouté à la main, MiamMiam le retient ici pour la prochaine fois.')];
    };
    const produits = () => {
      const vus = habituels().filter((h) => (' ' + C.norm(h.n)).includes(q && ' ' + q));
      return [
        el('p', { class: 'petit' }, retirer ? 'Touche × pour retirer un produit. Tes listes ne changent pas.' : 'Touche ce qu\'il te faut.'),
        ...E.ordre.map((r) => {
          const ici = vus.filter((h) => h.rayon === r);
          return ici.length ? el('div', {}, el('strong', { class: 'courses-fen__titre courses-fen__rayon' }, C.iconeRayon(r, 28), C.RAYONS[r]), el('div', { class: 'bulles' }, ici.map(bulle))) : null;
        }),
        vus.length ? null : el('p', { class: 'petit' }, 'Aucun produit habituel ne correspond.'),
      ].filter(Boolean);
    };
    const pied = () => {
      const tous = habituels();
      const pris = tous.filter((h) => choisis.has(h.cle) && !h.la);
      if (retirer) return [el('button', { type: 'button', class: 'pilule pilule--rouge', 'data-f': 'fini', onclick: () => { retirer = false; maj(); } }, 'Terminé')];
      return [
        tous.length ? el('button', { type: 'button', class: 'pilule', 'data-f': 'fini', onclick: () => { retirer = true; maj(); } }, 'Faire le tri') : null,
        el('button', { type: 'button', class: 'pilule pilule--rouge', 'data-f': 'ok', disabled: !pris.length, onclick: () => {
          C.fermer();
          changer(...pris.map(enLigne));
          dire(pluriel(pris.length, 'article ajouté.', 'articles ajoutés.'));
        } }, pris.length ? 'Ajouter ' + pluriel(pris.length, 'article', 'articles') : 'Ajouter'),
      ].filter(Boolean);
    };
    f = C.fenetre('Produits habituels', corps(), pied());
  };

  /* ---------- Fenêtre d'un article ---------- */

  const ouvrirArticle = (k) => {
    const trouver = () => regrouper(deLaListe(false)).find((g) => g.cle === k);
    let g = trouver();
    if (!g) return;
    let f = null;
    const faire = (...cs) => { changer(...cs); g = trouver(); if (g) f.maj(corps()); else C.fermer(); };
    // Le nom s'enregistre avec le bouton, la touche Entrée ou en quittant le champ
    const champ = el('input', { type: 'text', maxlength: 250, 'aria-label': 'Nom de l\'article', autocomplete: 'off', enterkeyhint: 'done', 'data-f': 'nom', onchange: () => renommer() });
    champ.value = g.n;
    const formNom = el('form', { class: 'courses-fen__nom', onsubmit: (e) => { e.preventDefault(); renommer(); champ.blur(); } },
      champ, el('button', { type: 'submit', class: 'pilule' }, 'Renommer'));
    const renommer = () => {
      const n = C.majuscule(champ.value.trim());
      champ.value = n || g.n;
      if (!n || n === g.n) return;
      const avant = g;
      const nk = cle(n);
      const autre = nk !== k && regrouper(deLaListe(false)).some((x) => x.cle === nk);
      const h = !E.habitues.some((x) => cle(x.n) === nk && nk !== k); // sinon « Annuler » ne saurait plus les séparer
      const cs = [{ quoi: 'renommer', ids: ids(g), n, h: true }];
      // Le rayon choisi à la main suit le nouveau nom ; un nom inconnu garde son rayon
      if (nk !== k && !E.memoire[nk] && (E.memoire[k] || C.deviner(n) === 'autre') && g.rayon !== C.deviner(n)) cs.push({ quoi: 'rayon', article: nk, rayon: g.rayon });
      changer(...cs);
      k = nk;
      g = trouver();
      if (g) champ.value = g.n; // regroupé : c'est le nom déjà dans la liste qui reste affiché
      // Un peu plus tard, pour ne pas remplacer un bouton pendant qu'on appuie dessus
      setTimeout(() => { if (f.ouverte() && g) f.maj(corps()); }, 300);
      dire(autre ? 'Regroupé avec « ' + g.n + ' », déjà dans la liste.' : avant.n + ' devient ' + n + '.', { nom: 'Annuler', faire: () => {
        if (f.ouverte()) C.fermer();
        changer(...Array.from(new Set(avant.lignes.map((x) => x.n))).map((nom) => ({ quoi: 'renommer', ids: avant.lignes.filter((x) => x.n === nom).map((x) => x.id), n: nom, h })));
      } });
    };
    const corps = () => {
      const maison = C.estMaison(g.n, E.maison);
      return [
        el('div', {}, el('strong', { class: 'courses-fen__titre' }, 'Nom'), formNom),
        el('div', {}, el('strong', { class: 'courses-fen__titre' }, 'Quantités'), g.lignes.map((x) => {
          const b = x.q == null ? { q: 1, u: '' } : C.enBase(x.q, x.u);
          const pas = b.u === 'g' ? 50 : b.u === 'ml' ? (b.q >= 1000 ? 500 : 100) : 1;
          const mettre = (q) => faire({ quoi: 'quantite', ids: [x.id], q: Math.round(q / (C.FACTEURS[x.u] ? C.FACTEURS[x.u][1] : 1) * 1000) / 1000 });
          return el('div', { class: 'course course--quantite' }, el('span', {}, x.r || x.a || 'Ajouté à la main'),
            el('button', { type: 'button', class: 'pas', 'aria-label': 'Moins', 'data-f': 'moins' + x.id, disabled: x.q == null || b.q <= pas, onclick: () => mettre(b.q - pas) }, '−'),
            el('strong', { 'aria-live': 'polite' }, C.quantiteTxt(b.q, b.u, false)),
            el('button', { type: 'button', class: 'pas', 'aria-label': 'Plus', 'data-f': 'plus' + x.id, onclick: () => mettre(b.q + pas) }, '+'));
        })),
        el('div', {}, el('strong', { class: 'courses-fen__titre' }, 'Rayon'), el('p', { class: 'petit' }, 'MiamMiam s\'en souviendra la prochaine fois.'),
          el('div', { class: 'bulles' }, E.ordre.map((r) => el('button', { type: 'button', class: 'bulle bulle--liste' + (g.rayon === r ? ' bulle--verte' : ''), 'aria-pressed': String(g.rayon === r), 'data-f': r,
            onclick: () => faire({ quoi: 'rayon', article: k, rayon: r }) }, C.iconeRayon(r), C.RAYONS[r])))),
        el('div', { class: 'bulles' },
          el('button', { type: 'button', class: 'mini', 'data-f': 'maison', onclick: () => {
            if (maison) faire(...E.maison.filter((m) => C.contient(k, cle(m))).map((m) => ({ quoi: 'maison', nom: m, oui: false })));
            else faire({ quoi: 'maison', nom: g.n.slice(0, 60), oui: true });
            dire(maison ? g.n + ' sera de nouveau coché dans les recettes.' : g.n + ' sera décoché d\'office dans les recettes.');
          } }, maison ? 'Ne plus décocher d\'office' : 'Toujours à la maison'),
          el('button', { type: 'button', class: 'mini mini--danger', onclick: () => {
            const l = g.lignes;
            const nom = g.n;
            C.fermer();
            changer({ quoi: 'supprimer', ids: l.map((x) => x.id) });
            dire(nom + ' : supprimé.', { nom: 'Annuler', faire: () => changer(...remettre(l)) });
          } }, 'Supprimer de la liste')),
      ];
    };
    f = C.fenetre('Modifier l\'article', corps());
  };

  /* ---------- Depuis une recette ---------- */

  const sansReseau = (e) => dire(e.connu ? e.message : 'Il faut du réseau pour choisir une recette.');
  const ouvrirRecettes = async () => {
    let R;
    const f = C.fenetre('Ajouter une recette', el('p', { class: 'petit' }, 'Un instant…'));
    try { R = (await appeler('courses-recettes', {})).recettes; } catch (e) { if (f.ouverte()) C.fermer(); sansReseau(e); return; }
    if (!f.ouverte()) return;
    const grille = el('div', { class: 'courses__choix' });
    const dessiner = (q) => {
      const ok = R.filter((r) => C.norm(r.titre).includes(q));
      grille.replaceChildren(...(ok.length ? ok.map((r) => el('button', { type: 'button', style: 'background:' + r.fond, onclick: () => choisirRecette(r.id) },
        el('img', { src: r.img, alt: '', class: r.photo ? 'photo-pleine' : null, loading: 'lazy' }), el('span', {}, r.titre)))
        : [el('p', { class: 'petit' }, R.length ? 'Aucune recette ne correspond.' : 'Pas encore de recette avec des ingrédients.')]));
    };
    const champ = el('input', { type: 'search', placeholder: 'Chercher une recette', 'aria-label': 'Chercher une recette', autocomplete: 'off', oninput: () => dessiner(C.norm(champ.value)) });
    f.maj([el('div', { class: 'recherche recherche--petite' }, icone('loupe', 24), champ), grille]);
    dessiner('');
  };
  const choisirRecette = async (id) => {
    let r;
    try { r = (await appeler('courses-recette', { id })).recette; } catch (e) { sansReseau(e); return; }
    C.fenetreRecette({ recette: r, listes: E.listes, liste, maison: E.maison, garde: E.garde, autre: ouvrirRecettes, ajouter: (l, lignes) => {
      liste = l;
      changer(...lignes);
      dire(r.titre + ' : ' + pluriel(lignes.length, 'article ajouté.', 'articles ajoutés.'));
    } });
  };

  /* ---------- Options de la liste ---------- */

  const ouvrirMenu = () => {
    const L = E.listes.find((l) => l.id === liste);
    const entree = (ic, nom, faire, danger) => el('button', { type: 'button', class: 'courses-menu' + (danger ? ' courses-menu--danger' : ''), onclick: faire }, icone(ic, 32), nom);
    C.fenetre('Liste « ' + L.nom + ' »', [
      entree('rayon-legumes', 'Ordre des rayons', ouvrirOrdre),
      entree('rayon-epicerie', 'Produits toujours à la maison', ouvrirMaison),
      el('a', { class: 'courses-menu', href: 'reglages.php#foyer' }, icone('foyer', 32), 'Mon foyer'),
      entree('imprimante', 'Imprimer la liste', () => { C.fermer(); setTimeout(() => window.print(), 50); }),
      entree('poubelle', 'Vider toute la liste', () => {
        const l = E.lignes.filter((x) => x.l === liste);
        C.fermer();
        if (!l.length) return;
        changer({ quoi: 'supprimer', ids: l.map((x) => x.id) });
        dire('Liste vidée.', { nom: 'Annuler', faire: () => changer(...remettre(l)) });
      }, true),
      L.principale ? null : entree('poubelle', 'Supprimer cette liste', () => {
        const l = E.lignes.filter((x) => x.l === L.id);
        C.fermer();
        changer({ quoi: 'liste-supprimer', id: L.id });
        dire('Liste « ' + L.nom + ' » supprimée.', { nom: 'Annuler', faire: () => { changer({ quoi: 'liste-creer', id: L.id, nom: L.nom, icone: L.icone }, ...remettre(l)); liste = L.id; garder(); rendre(); } });
      }, true),
    ]);
  };

  const ouvrirOrdre = () => {
    const bouger = (k, d) => { const o = E.ordre.slice(); [o[k], o[k + d]] = [o[k + d], o[k]]; changer({ quoi: 'ordre', ordre: o }); f.maj(corps()); };
    const corps = () => [el('p', { class: 'petit' }, 'Mets-les dans l\'ordre où tu traverses ton magasin.'), el('div', {}, E.ordre.map((r, k) => el('div', { class: 'course course--ordre' },
      C.iconeRayon(r, 34), el('strong', {}, C.RAYONS[r]),
      el('button', { type: 'button', class: 'pas', 'aria-label': 'Monter ' + C.RAYONS[r], 'data-f': 'h' + r, disabled: k === 0, onclick: () => bouger(k, -1) }, '↑'),
      el('button', { type: 'button', class: 'pas', 'aria-label': 'Descendre ' + C.RAYONS[r], 'data-f': 'b' + r, disabled: k === E.ordre.length - 1, onclick: () => bouger(k, 1) }, '↓'))))];
    const f = C.fenetre('Ordre des rayons', corps());
  };

  const ouvrirMaison = () => {
    const champ = el('input', { type: 'text', placeholder: 'Farine', 'aria-label': 'Produit à ajouter', maxlength: 60, 'data-f': 'champ' });
    const corps = () => [
      el('p', { class: 'petit' }, 'Ces produits sont décochés d\'office quand tu ajoutes une recette. La liste est commune au foyer.'),
      el('div', { class: 'bulles' }, E.maison.map((m) => el('span', { class: 'bulle bulle--verte bulle--retirer' }, m,
        el('button', { type: 'button', 'aria-label': 'Retirer ' + m, onclick: () => { changer({ quoi: 'maison', nom: m, oui: false }); f.maj(corps()); } }, '×')))),
      el('form', { class: 'champ courses-fen__champ', onsubmit: (e) => {
        e.preventDefault();
        const n = C.majuscule(champ.value.trim());
        if (n) { champ.value = ''; changer({ quoi: 'maison', nom: n, oui: true }); f.maj(corps()); }
      } }, champ, el('button', { type: 'submit', class: 'pilule pilule--rouge' }, 'Ajouter')),
    ];
    const f = C.fenetre('Toujours à la maison', corps());
  };

  const ouvrirNouvelle = () => {
    let ic = 'panier';
    const champ = el('input', { type: 'text', placeholder: 'Anniversaire de Léa', maxlength: 60, 'data-f': 'champ' });
    const corps = () => el('form', { class: 'courses-fen__form', onsubmit: (e) => {
      e.preventDefault();
      const nom = champ.value.trim();
      if (!nom) { champ.focus(); return; }
      const id = C.uid();
      C.fermer();
      changer({ quoi: 'liste-creer', id, nom, icone: ic });
      if (E.listes.some((l) => l.id === id)) { liste = id; garder(); rendre(); }
    } },
      el('label', { class: 'champ' }, el('span', {}, 'Nom de la liste'), champ),
      el('div', {}, el('strong', { class: 'courses-fen__titre' }, 'Icône'), el('div', { class: 'bulles' }, [['panier', 'Caddie'], ['tente', 'Tente'], ['sapin', 'Sapin'], ['gateau', 'Gâteau']].map(([i, nom]) =>
        el('button', { type: 'button', class: 'bulle bulle--icone' + (i === ic ? ' bulle--verte' : ''), 'aria-label': nom, 'aria-pressed': String(i === ic), 'data-f': i, onclick: () => { ic = i; f.maj(corps()); } }, icone('liste-' + i, 40))))),
      el('button', { type: 'submit', class: 'pilule pilule--rouge' }, 'Créer la liste'));
    const f = C.fenetre('Nouvelle liste', corps());
    champ.focus();
  };

  $('depuis-recette').addEventListener('click', ouvrirRecettes);
  $('habituels').addEventListener('click', ouvrirHabituels);
  $('ouvrir-menu').addEventListener('click', ouvrirMenu);

  calculer();
  garder();
  rendre();
  synchroniser();
})();

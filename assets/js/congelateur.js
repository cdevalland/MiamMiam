// MiamMiam — le congélateur du foyer : chercher, ranger, sortir, régler les tiroirs et les durées.
//
// Le serveur garde tout : chaque action part à api.php?action=congelateur, qui renvoie l'état complet à redessiner.
// Une place s'écrit « A2 » : congélateur A, tiroir 2 (voir inc/reserves.php).

(() => {
  const { el, pluriel, fermer } = window.mmCave;
  const D = JSON.parse(document.getElementById('donnees-congelateur').textContent);
  const $ = (id) => document.getElementById(id);
  const dire = (t, action) => window.mmMessage(t, action);

  // Le message du bas cacherait le bouton de la fenêtre
  const ouvrir = (id) => { const m = $('message'); if (m) m.classList.remove('visible'); window.mmCave.ouvrir(id); };

  let E = D.etat;
  let vue = 'liste';
  let q = '';
  let types = [];         // types allumés dans le filtre ; aucun = tous
  let enCours = false;    // une demande est partie : on n'en envoie pas une deuxième
  let numero = 0;         // de la dernière demande partie : une réponse plus ancienne ne compte pas

  /* ---------- Petits outils ---------- */

  const norm = (s) => String(s).toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/œ/g, 'oe');
  const iso = (d) => d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
  const lireJour = (s) => { const [a, m, j] = s.split('-').map(Number); return new Date(a, m - 1, j); };
  const jourOk = (s) => /^\d{4}-\d\d-\d\d$/.test(s);
  const aujourdhui = () => iso(new Date());
  // 31 janvier + 1 mois : 28 (ou 29) février
  const plusMois = (s, n) => {
    const d = lireJour(s);
    const fin = new Date(d.getFullYear(), d.getMonth() + n + 1, 0);
    return iso(new Date(fin.getFullYear(), fin.getMonth(), Math.min(d.getDate(), fin.getDate())));
  };
  const joursAvant = (s) => Math.round((lireJour(s) - lireJour(aujourdhui())) / 864e5);
  // L'année n'est écrite que si elle peut prêter à confusion (à plus de 10 mois)
  const dateFr = (s) => {
    const d = lireJour(s);
    const mois = d.toLocaleDateString('fr-FR', Math.abs(joursAvant(s)) < 300 ? { month: 'long' } : { month: 'long', year: 'numeric' });
    return (d.getDate() === 1 ? '1er' : d.getDate()) + ' ' + mois;
  };
  const dansFr = (n) => {
    if (n < 0) return 'date passée';
    if (n === 0) return 'aujourd\'hui';
    return 'dans ' + (n < 60 ? pluriel(n, 'jour') : Math.round(n / 30.4) + ' mois');
  };
  const quantite = (n, u) => n + '\u00a0' + (n > 1 ? u : D.unites[u] || u);
  const pasDe = (u) => (u === 'g' ? 100 : 1);
  const icone = (t) => 'assets/icones/' + D.types[t].icone;
  const place = (p) => p.l + p.k;
  const appareil = (l) => E.lieux.find((a) => a.l === l);
  const nomTiroir = (l, k) => ((appareil(l) || { tiroirs: [] }).tiroirs[k - 1]) || '';
  const produit = (id) => E.produits.find((p) => p.id === id);
  const bulle = (on, faire, ...contenu) => el('button', { type: 'button', class: 'bulle' + (on ? ' bulle--on bulle--froid' : ''), 'aria-pressed': String(on), onclick: faire }, ...contenu);
  const image = (src, taille, classe) => el('img', { src, alt: '', width: taille, height: taille, class: classe });
  const etiquette = (texte) => el('span', { class: 'congelo__place' }, texte);

  /* ---------- Serveur ---------- */

  // fd : un formulaire avec photo ; sinon les données partent en JSON
  const demander = async (donnees, fd) => {
    const n = ++numero;
    const options = fd ? { body: fd, headers: { 'X-CSRF': document.querySelector('meta[name=csrf]').content } } : undefined;
    const r = await window.mmApi('congelateur', donnees, options);
    if (n === numero) { E = r.etat; rendre(); }
    return r;
  };
  const message = (ex) => (ex instanceof TypeError || ex instanceof SyntaxError ? 'Pas de réponse du site. Vérifie la connexion, puis recommence.' : ex.message);
  // Une action à la fois ; « ou » : fenêtre où montrer l'erreur
  const agir = async (donnees, ensuite, ou, fd) => {
    if (enCours) return;
    enCours = true;
    const zone = ou && ou.querySelector('[data-erreur]');
    if (zone) zone.hidden = true;
    try {
      const r = await demander(donnees, fd);
      ensuite(r);
    } catch (ex) {
      if (zone) { zone.textContent = message(ex); zone.hidden = false; } else dire(message(ex));
    } finally {
      enCours = false;
    }
  };
  const annuler = (id, nombre) => ({ nom: 'Annuler', faire: () => agir({ quoi: 'remettre', id, nombre }, () => dire('C\'est remis à sa place')) });

  // Quelqu'un du foyer a pu changer quelque chose pendant que la page était cachée
  document.addEventListener('visibilitychange', () => {
    if (!document.hidden && !enCours && !document.querySelector('.voile:not([hidden])')) demander({}).catch(() => {});
  });

  /* ---------- Page ---------- */

  const visibles = () => {
    const mots = norm(q).trim().split(/\s+/).filter(Boolean);
    return E.produits.filter((p) => {
      if (types.length && !types.includes(p.t)) return false;
      const texte = norm([p.n, D.types[p.t].nom, nomTiroir(p.l, p.k), p.note].join(' '));
      return mots.every((m) => (/^[a-z]\d{1,2}$/.test(m) ? norm(place(p)) === m || texte.includes(m) : texte.includes(m)));
    });
  };

  const carte = (p) => {
    const n = joursAvant(p.av);
    return el('div', { class: 'congelo__carte' + (n <= D.presse ? ' congelo__carte--presse' : '') },
      el('button', { type: 'button', class: 'congelo__voir', onclick: () => ouvrirFiche(p.id) },
        p.vignette ? image(p.vignette, 52, 'congelo__photo') : image(icone(p.t), 44),
        el('span', { class: 'congelo__texte' },
          el('strong', {}, p.n),
          el('span', { class: 'congelo__details' }, etiquette(place(p)), el('b', {}, quantite(p.q, p.u)),
            el('span', {}, n < 0 ? 'date passée : ' + dateFr(p.av) : 'avant le ' + dateFr(p.av))))),
      el('button', { type: 'button', class: 'pilule', 'aria-label': 'Sortir : ' + p.n, onclick: () => (p.q === 1 ? sortir(p, 1) : ouvrirFiche(p.id)) }, 'Sortir'));
  };

  const groupe = (titre, produits) => (produits.length ? el('section', {},
    el('h2', {}, titre, el('small', {}, pluriel(produits.length, 'produit'))),
    el('div', { class: 'congelo__grille' }, produits.map(carte))) : null);

  const dessinAppareil = (a, vus) => el('section', { class: 'congelo__appareil' },
    el('div', { class: 'congelo__appareil-tete' }, el('span', { class: 'congelo__lettre' }, a.l), el('h2', {}, a.nom),
      el('button', { type: 'button', class: 'mini', 'aria-label': 'Régler le congélateur ' + a.l, onclick: () => ouvrirAppareil(a) }, image('assets/icones/couleur/crayon.svg', 20), 'Régler')),
    a.tiroirs.map((nom, i) => el('div', { class: 'congelo__tiroir' },
      el('div', { class: 'congelo__numero' }, etiquette(a.l + (i + 1)), el('i', { 'aria-hidden': 'true' })),
      el('div', {}, nom ? el('p', { class: 'congelo__tiroir-nom' }, nom) : null,
        el('div', { class: 'bulles' },
          vus.filter((p) => p.l === a.l && p.k === i + 1).map((p) => el('button', { type: 'button', class: 'bulle congelo__bulle' + (joursAvant(p.av) <= D.presse ? ' congelo__bulle--presse' : ''), onclick: () => ouvrirFiche(p.id) },
            image(icone(p.t), 26), el('span', {}, p.n + ' · ', el('span', { class: 'congelo__insecable' }, quantite(p.q, p.u))))),
          el('button', { type: 'button', class: 'bulle bulle--plus', 'aria-label': 'Ranger quelque chose en ' + a.l + (i + 1), onclick: () => ouvrirProduit(null, a.l, i + 1) }, '+'))))));

  const montrerVide = (titre, texte, bouton, faire) => {
    $('vide').hidden = !titre;
    if (!titre) return;
    $('vide-titre').textContent = titre;
    $('vide-texte').textContent = texte;
    $('vide-bouton').textContent = bouton;
    $('vide-bouton').onclick = faire;
  };

  function rendre() {
    types = types.filter((t) => E.produits.some((p) => p.t === t));
    $('vue-liste').setAttribute('aria-pressed', String(vue === 'liste'));
    $('vue-tiroirs').setAttribute('aria-pressed', String(vue === 'tiroirs'));
    const presents = Object.keys(D.types).filter((t) => E.produits.some((p) => p.t === t));
    $('types').hidden = presents.length < 2;
    $('types').replaceChildren(...presents.map((t) => bulle(types.includes(t), () => { types = types.includes(t) ? types.filter((x) => x !== t) : [...types, t]; rendre(); },
      image(icone(t), 26), D.types[t].nom, el('span', { class: 'bulle__nb' }, E.produits.filter((p) => p.t === t).length))));
    $('ajouter').hidden = !E.lieux.length;

    const vus = visibles();
    if (!E.lieux.length) {
      montrerVide('Quel congélateur as-tu ?', 'Donne-lui un nom et compte ses tiroirs. Tu pourras ensuite noter ce que tu y ranges.', 'Régler mon congélateur', () => ouvrirAppareil(null));
    } else if (!E.produits.length && vue === 'liste') {
      montrerVide('Le congélateur est vide', 'Note ce que tu congèles : MiamMiam te dira quoi manger en premier.', 'Ranger quelque chose', () => ouvrirProduit(null));
    } else if (!vus.length && E.produits.length) {
      montrerVide('Rien trouvé', 'Essaie un autre mot ou un autre type.', 'Tout afficher', () => { q = ''; $('recherche').value = ''; types = []; rendre(); });
    } else montrerVide('');

    const presse = vus.filter((p) => joursAvant(p.av) <= D.presse);
    const suite = vus.filter((p) => joursAvant(p.av) > D.presse);
    $('contenu').replaceChildren(...(vue === 'liste'
      ? [groupe('À manger en premier', presse), groupe(presse.length ? 'Rien ne presse' : 'Au congélateur', suite)]
      : [...E.lieux.map((a) => dessinAppareil(a, vus)),
        E.lieux.length && E.lieux.length < D.max.appareils ? el('button', { type: 'button', class: 'pilule congelo__plus', onclick: () => ouvrirAppareil(null) }, '+ Ajouter un congélateur') : null]).filter(Boolean));
  }

  $('recherche').addEventListener('input', () => { q = $('recherche').value; rendre(); });
  $('vue-liste').addEventListener('click', () => { vue = 'liste'; rendre(); });
  $('vue-tiroirs').addEventListener('click', () => { vue = 'tiroirs'; rendre(); });
  $('ajouter').addEventListener('click', () => ouvrirProduit(null));

  /* ---------- Un produit : en sortir, le modifier ---------- */

  const sortir = (p, nombre) => agir({ quoi: 'sortir', id: p.id, nombre }, () => {
    fermer();
    dire(quantite(nombre, p.u) + ' de moins : ' + p.n + (produit(p.id) ? '' : ', il n\'y en a plus'), annuler(p.id, nombre));
  });

  function ouvrirFiche(id) {
    const p = produit(id);
    if (!p) return;
    const pas = pasDe(p.u);
    let n = Math.min(pas, p.q);
    $('fiche-titre').textContent = p.n;
    $('fiche-icone').src = icone(p.t);
    const nombre = el('strong', { 'aria-live': 'polite' });
    const moins = el('button', { type: 'button', class: 'pas', 'aria-label': 'Moins', onclick: () => regler(n - pas) }, '−');
    const plus = el('button', { type: 'button', class: 'pas', 'aria-label': 'Plus', onclick: () => regler(n + pas) }, '+');
    const ok = el('button', { type: 'button', class: 'gros-bouton gros-bouton--large', onclick: () => sortir(p, n) });
    const regler = (x) => {
      n = Math.max(Math.min(pas, p.q), Math.min(p.q, x));
      nombre.textContent = quantite(n, p.u);
      moins.disabled = n <= Math.min(pas, p.q);
      plus.disabled = n >= p.q;
      ok.textContent = n >= p.q ? 'Tout sortir' : 'Sortir ' + quantite(n, p.u);
    };
    regler(n);
    const a = appareil(p.l);
    const tiroir = nomTiroir(p.l, p.k);
    $('fiche-corps').replaceChildren(
      el('div', { class: 'congelo__sortie' }, el('p', { class: 'options__titre' }, 'Combien en sors-tu ?'),
        el('div', { class: 'congelo__pas' }, moins, nombre, plus, p.q > pas ? el('button', { type: 'button', class: 'mini', onclick: () => regler(p.q) }, 'Tout') : null), ok),
      el('div', { class: 'congelo__infos' },
        el('p', {}, etiquette(place(p)), ' Congélateur ' + p.l + ' (' + a.nom + '), tiroir ' + p.k + (tiroir ? ' : ' + tiroir : '')),
        el('p', {}, 'Il en reste ', el('strong', {}, quantite(p.q, p.u))),
        el('p', {}, 'Congelé le ' + dateFr(p.le)),
        el('p', {}, 'À manger avant le ', el('strong', {}, dateFr(p.av)), ' (' + dansFr(joursAvant(p.av)) + ')'),
        p.note ? el('p', {}, 'Note : ' + p.note) : null),
      ...(p.photo ? [el('img', { src: p.photo, alt: 'Photo : ' + p.n, class: 'congelo__grande' })] : []),
      el('div', { class: 'bulles' },
        el('button', { type: 'button', class: 'mini', onclick: () => { fermer(); ouvrirProduit(p); } }, image('assets/icones/couleur/crayon.svg', 20), 'Modifier'),
        el('button', { type: 'button', class: 'mini mini--danger', onclick: () => agir({ quoi: 'supprimer', id: p.id }, (r) => { fermer(); dire('Supprimé : ' + p.n, annuler(p.id, r.sorti)); }) },
          image('assets/icones/couleur/poubelle.svg', 20), 'Supprimer')));
    ouvrir('fiche');
  }

  /* ---------- Ranger ou modifier ---------- */

  let F = null; // ce que contient le formulaire ; F.libre : la date « avant » a été choisie à la main
  let derniere = null; // dernier tiroir choisi : proposé pour le produit suivant

  // « Prendre une photo » n'a de sens que sur un téléphone ou une tablette
  const tactile = matchMedia('(pointer: coarse)').matches && !matchMedia('(any-pointer: fine)').matches;

  const placeOk = (l, k) => { const a = appareil(l); return a && k >= 1 && k <= a.tiroirs.length; };
  const proposer = () => { if (!F.libre && jourOk(F.le)) F.av = plusMois(F.le, E.durees[F.t]); };
  const changerType = (t, unite) => {
    F.t = t;
    changerUnite(unite || D.types[t].unite);
    proposer();
  };
  const changerUnite = (u) => {
    if ((u === 'g') !== (F.u === 'g')) F.q = u === 'g' ? '500' : '1';
    F.u = u;
  };

  function ouvrirProduit(p, l, k) {
    if (!E.lieux.length) { ouvrirAppareil(null); return; }
    if (!l) [l, k] = derniere && placeOk(...derniere) ? derniere : [E.lieux[0].l, 1];
    F = p ? { ...p, q: String(p.q), avant: p, libre: true, fichier: null, sansPhoto: false }
      : { id: 0, n: '', t: 'plat', q: '1', u: D.types.plat.unite, l, k, le: aujourdhui(), av: '', note: '', photo: null, avant: null, libre: false, fichier: null, sansPhoto: false };
    proposer();
    $('produit-titre').textContent = p ? 'Modifier' : 'Ranger au congélateur';
    $('p-nom').value = F.n;
    $('p-note').value = F.note;
    $('form-produit').querySelector('[data-erreur]').hidden = true;
    rendreForm();
    ouvrir('produit');
    $('produit').querySelector('.fenetre__corps').scrollTop = 0;
    if (!p && !tactile) $('p-nom').focus();
  }

  const redessiner = (faire) => () => { faire(); rendreForm(); };

  function rendreForm() {
    const cherche = norm(F.n).trim();
    const idees = F.id ? [] : E.habitues.filter((h) => D.types[h.t] && norm(h.n) !== cherche && norm(h.n).includes(cherche)).slice(0, 6);
    $('p-idees').hidden = !idees.length;
    $('p-idees-liste').replaceChildren(...idees.map((h) => el('button', { type: 'button', class: 'bulle bulle--idee', onclick: redessiner(() => { F.n = h.n; $('p-nom').value = h.n; changerType(h.t, D.unites[h.u] ? h.u : null); }) },
      image(icone(h.t), 22), h.n)));
    $('p-types').replaceChildren(...Object.keys(D.types).map((t) => bulle(F.t === t, redessiner(() => changerType(t)), image(icone(t), 26), D.types[t].nom)));
    $('p-unites').replaceChildren(...Object.keys(D.unites).map((u) => bulle(F.u === u, redessiner(() => changerUnite(u)), u === 'g' ? 'grammes' : u)));
    $('p-places').replaceChildren(...E.lieux.flatMap((a) => a.tiroirs.map((nom, i) => bulle(F.l === a.l && F.k === i + 1, redessiner(() => { F.l = a.l; F.k = i + 1; }), el('strong', {}, a.l + (i + 1)), nom || null))));
    if ($('p-quantite').value !== F.q) $('p-quantite').value = F.q;
    if ($('p-le').value !== F.le) $('p-le').value = F.le;
    if ($('p-avant').value !== F.av) $('p-avant').value = F.av;
    const mois = E.durees[F.t];
    $('p-aide').textContent = F.libre ? 'Durée habituelle pour ce type : ' + mois + ' mois.' : 'Date proposée pour ce type : ' + mois + ' mois. Tu peux la changer.';
    const photo = F.apercu || (F.sansPhoto ? null : F.photo);
    $('p-photo').hidden = !photo;
    if (photo && $('p-photo-vue').getAttribute('src') !== photo) $('p-photo-vue').src = photo;
    $('p-photo-prendre').hidden = !!photo || !tactile;
    $('p-photo-choisir').hidden = !!photo;
    $('p-ok').textContent = F.id ? 'Enregistrer' : 'Ranger en ' + F.l + F.k;
  }

  $('p-nom').addEventListener('input', () => { F.n = $('p-nom').value; rendreForm(); });
  $('p-note').addEventListener('input', () => { F.note = $('p-note').value; });
  $('p-quantite').addEventListener('input', () => { F.q = $('p-quantite').value.replace(/\D/g, ''); rendreForm(); });
  $('p-moins').addEventListener('click', redessiner(() => { F.q = String(Math.max(pasDe(F.u), (Number(F.q) || 0) - pasDe(F.u))); }));
  $('p-plus').addEventListener('click', redessiner(() => { F.q = String(Math.min(D.max.quantite, (Number(F.q) || 0) + pasDe(F.u))); }));
  // « change » : pendant qu'on tape une date au clavier, le champ passe par des années comme 0002
  $('p-le').addEventListener('change', redessiner(() => { F.le = $('p-le').value; proposer(); }));
  $('p-avant').addEventListener('change', redessiner(() => { F.av = $('p-avant').value; F.libre = F.av !== ''; proposer(); }));

  document.querySelectorAll('#p-photo-prendre input, #p-photo-choisir input').forEach((champ) => champ.addEventListener('change', async () => {
    const choisie = champ.files[0];
    champ.value = '';
    if (!choisie) return;
    const f = F;
    let fichier = choisie;
    try { fichier = await window.mmReduirePhoto(choisie); } catch (ex) { /* format inconnu du navigateur : envoyée telle quelle */ }
    if (F !== f) return; // le formulaire a changé pendant ce temps
    oublierApercu();
    F.fichier = fichier;
    F.apercu = URL.createObjectURL(fichier);
    rendreForm();
  }));
  const oublierApercu = () => { if (F.apercu) URL.revokeObjectURL(F.apercu); F.apercu = F.fichier = null; };
  $('p-photo-oter').addEventListener('click', redessiner(() => { oublierApercu(); F.sansPhoto = true; }));

  $('form-produit').addEventListener('submit', (ev) => {
    ev.preventDefault();
    const f = F;
    const d = { quoi: 'enregistrer', id: f.id, nom: f.n, type: f.t, lieu: f.l, tiroir: f.k, le: $('p-le').value, avant: $('p-avant').value, note: f.note };
    // Quantité pas touchée : on ne l'envoie pas, quelqu'un a pu se servir entre-temps
    if (!f.avant || Number(f.q) !== f.avant.q || f.u !== f.avant.u) { d.quantite = f.q; d.unite = f.u; }
    if (f.sansPhoto && !f.fichier) d.sans_photo = 1;
    let fd;
    if (f.fichier) {
      fd = new FormData();
      for (const [cle, val] of Object.entries(d)) fd.append(cle, val);
      fd.append('photo', f.fichier, f.fichier.name || 'photo.jpg');
    }
    $('p-ok').disabled = true;
    agir(d, () => {
      if (!f.id) derniere = [f.l, f.k];
      fermer();
      dire(f.id ? 'C\'est enregistré' : f.n.trim() + ' : rangé en ' + f.l + f.k);
    }, $('form-produit'), fd).finally(() => { $('p-ok').disabled = false; });
  });

  /* ---------- Régler un congélateur ---------- */

  let A = null; // { l: lettre ou '', tiroirs: [noms] }

  function ouvrirAppareil(a) {
    A = { l: a ? a.l : '', tiroirs: a ? [...a.tiroirs] : ['', '', '', ''] };
    $('appareil-titre').textContent = a ? 'Congélateur ' + a.l : 'Nouveau congélateur';
    $('a-nom').value = a ? a.nom : (E.lieux.length ? '' : 'Cuisine');
    $('a-supprimer').hidden = !a || E.produits.some((p) => p.l === a.l);
    $('a-supprimer').open = false;
    $('form-appareil').querySelector('[data-erreur]').hidden = true;
    rendreAppareil();
    ouvrir('appareil');
  }
  function rendreAppareil() {
    const n = A.tiroirs.length;
    const occupe = E.produits.some((p) => p.l === A.l && p.k >= n);
    $('a-nombre').textContent = n;
    $('a-moins').disabled = n <= 1 || occupe;
    $('a-plus').disabled = n >= D.max.tiroirs;
    $('a-occupe').hidden = !occupe;
    $('a-tiroirs').replaceChildren(...A.tiroirs.map((nom, i) => el('label', {}, A.l ? etiquette(A.l + (i + 1)) : etiquette(String(i + 1)),
      el('input', { type: 'text', value: nom, maxlength: 40, autocomplete: 'off', placeholder: 'Plats, soupes…', 'aria-label': 'Nom du tiroir ' + (i + 1), oninput: (ev) => { A.tiroirs[i] = ev.target.value; } }))));
  }
  $('a-moins').addEventListener('click', () => { A.tiroirs.pop(); rendreAppareil(); });
  $('a-plus').addEventListener('click', () => { A.tiroirs.push(''); rendreAppareil(); });
  $('form-appareil').addEventListener('submit', (ev) => {
    ev.preventDefault();
    agir({ quoi: 'appareil', lieu: A.l, nom: $('a-nom').value, tiroirs: A.tiroirs }, () => { fermer(); dire('Congélateur enregistré'); }, $('form-appareil'));
  });
  $('a-oter').addEventListener('click', () => agir({ quoi: 'appareil-supprimer', lieu: A.l }, () => { fermer(); dire('Congélateur supprimé'); }, $('form-appareil')));

  /* ---------- Durées de conservation ---------- */

  let durees = null;

  const rendreDurees = () => $('durees-liste').replaceChildren(...Object.entries(D.types).map(([code, t]) => {
    const nombre = el('strong', { 'aria-live': 'polite' });
    const bouton = (signe, sens, mot) => el('button', { type: 'button', class: 'pas', 'aria-label': t.nom + ' : un mois ' + mot, onclick: () => { durees[code] += sens; regler(); } }, signe);
    const moins = bouton('−', -1, 'de moins');
    const plus = bouton('+', 1, 'de plus');
    const regler = () => { nombre.textContent = durees[code] + ' mois'; moins.disabled = durees[code] <= 1; plus.disabled = durees[code] >= D.max.duree; };
    regler();
    return el('div', { class: 'congelo__duree' }, image(icone(code), 32), el('span', {}, t.nom), moins, nombre, plus);
  }));
  $('ouvrir-durees').addEventListener('click', () => {
    durees = { ...E.durees };
    $('form-durees').querySelector('[data-erreur]').hidden = true;
    rendreDurees();
    ouvrir('durees');
  });
  $('durees-origine').addEventListener('click', () => { for (const code in D.types) durees[code] = D.types[code].mois; rendreDurees(); });
  $('form-durees').addEventListener('submit', (ev) => {
    ev.preventDefault();
    agir({ quoi: 'durees', durees }, () => { fermer(); dire('Durées enregistrées'); }, $('form-durees'));
  });

  rendre();
})();

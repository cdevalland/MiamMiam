// MiamMiam — le garde-manger du foyer : trois états par produit, une date facultative, et le lien avec les courses.
//
// Le serveur garde tout : chaque action part à api.php?action=garde-manger, qui renvoie l'état complet à redessiner.
// Un achat coché dans les courses remet le produit à « il y en a » (voir garde_achat dans inc/garde-manger.php).

(() => {
  const C = window.mmCourses;
  const { el, cle } = C;
  const $ = (id) => document.getElementById(id);
  const dire = (t, action) => window.mmMessage(t, action);
  const pluriel = (n, un, plus) => n + ' ' + (n > 1 ? plus : un);

  const ETATS = { plein: 'Il y en a', bas: 'Bientôt fini', vide: 'Fini' };
  const SUIVANT = { plein: 'bas', bas: 'vide', vide: 'plein' };
  const PRESSE = 14; // jours restants : la date est mise en évidence
  // Ce qui se garde au placard d'abord
  const FRAIS = ['legumes', 'pain', 'cremerie', 'viande', 'poisson', 'surgele'];
  const ORDRE = ['conserve', 'sale', 'sucre', 'boisson', 'maison', 'autre', ...FRAIS];

  let E = JSON.parse($('donnees-garde').textContent);
  let enCours = false;

  /* ---------- Petits outils ---------- */

  const jour = (s) => { const [a, m, j] = s.split('-').map(Number); return new Date(a, m - 1, j); };
  const reste = (s) => { const d = new Date(); return Math.round((jour(s) - new Date(d.getFullYear(), d.getMonth(), d.getDate())) / 864e5); };
  // L'année n'est écrite que si elle peut prêter à confusion (à plus de 10 mois)
  const dateFr = (s) => {
    const d = jour(s);
    return (d.getDate() === 1 ? '1er' : d.getDate()) + ' ' + d.toLocaleDateString('fr-FR', Math.abs(reste(s)) < 300 ? { month: 'long' } : { month: 'long', year: 'numeric' });
  };
  const rayon = (n) => E.memoire[cle(n)] || C.deviner(n);
  const produit = (id) => E.produits.find((p) => p.id === id);
  const trouver = (n) => E.produits.find((p) => cle(p.n) === cle(n));
  const auxCourses = (p) => E.courses.some((c) => cle(c.n) === cle(p.n));

  // Un bocal plein, presque vide ou vide : l'état se voit sans lire
  const NIVEAU = {
    plein: '<path d="M4 9.5h12v9A2.5 2.5 0 0 1 13.5 21h-7A2.5 2.5 0 0 1 4 18.5z" fill="#3aa66a"/>',
    bas: '<path d="M4 16.5h12v2A2.5 2.5 0 0 1 13.5 21h-7A2.5 2.5 0 0 1 4 18.5z" fill="#e0a008"/>',
    vide: '',
  };
  const bocal = (e) => {
    const s = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
    s.setAttribute('viewBox', '0 0 20 24');
    s.setAttribute('class', 'gm__bocal');
    s.setAttribute('aria-hidden', 'true');
    s.innerHTML = '<rect x="2.5" y="6" width="15" height="16.5" rx="4" fill="#fff"/>' + NIVEAU[e]
      + '<rect x="2.5" y="6" width="15" height="16.5" rx="4" fill="none" stroke="#2a1d17" stroke-width="1.8"/><rect x="4" y="1.5" width="12" height="4" rx="1.5" fill="#e8452c"/>';
    return s;
  };
  // Le message du bas cacherait les boutons de la fenêtre
  const fenetre = (...a) => { $('message').classList.remove('visible'); return C.fenetre(...a); };

  /* ---------- Serveur ---------- */

  // Une action à la fois. Renvoie true si elle a réussi ; sinon l'erreur est affichée.
  const agir = async (donnees) => {
    if (enCours) return false;
    enCours = true;
    try {
      E = (await window.mmApi('garde-manger', donnees)).etat;
      return true;
    } catch (ex) {
      dire(ex instanceof TypeError || ex instanceof SyntaxError ? 'Pas de réponse du site. Vérifie la connexion, puis recommence.' : ex.message);
      return false;
    } finally {
      enCours = false;
      rendre();
    }
  };
  // Quelqu'un du foyer a pu changer quelque chose, ou faire les courses, pendant que la page était cachée
  document.addEventListener('visibilitychange', async () => {
    if (document.hidden || enCours || document.querySelector('.voile')) return;
    try {
      const r = await window.mmApi('garde-manger', {});
      if (!enCours && !document.querySelector('.voile')) { E = r.etat; rendre(); }
    } catch (e) { /* on garde ce qui est affiché */ }
  });

  const acheter = async (produits) => {
    if (await agir({ quoi: 'acheter', ids: produits.map((p) => p.id) })) {
      dire(produits.length > 1 ? produits.length + ' produits ajoutés aux courses' : produits[0].n + ' est dans les courses');
    }
  };
  const mettre = async (p, e) => {
    if (!await agir({ quoi: 'etat', id: p.id, etat: e })) return;
    const t = p.n + ' : ' + ETATS[e].toLowerCase();
    if (e === 'plein') dire(t, { nom: 'Annuler', faire: () => agir({ quoi: 'etat', id: p.id, etat: p.e, av: p.av }) });
    else if (auxCourses(p)) dire(t + ', déjà dans les courses');
    else dire(t, { nom: 'Ajouter aux courses', faire: () => acheter([p]) });
  };

  /* ---------- Page ---------- */

  const ligne = (p) => {
    const n = p.av ? reste(p.av) : null;
    return el('div', { class: 'gm__ligne' + (p.e === 'vide' ? ' gm__ligne--vide' : '') },
      el('button', { type: 'button', class: 'gm__nom', 'data-f': 'n' + p.id, 'aria-label': 'Modifier ' + p.n, onclick: () => ouvrirProduit(p.id) },
        el('strong', {}, p.n),
        p.av ? el('small', { class: n <= PRESSE ? 'gm__presse' : null }, n < 0 ? 'date passée : ' + dateFr(p.av) : 'à manger avant le ' + dateFr(p.av)) : null),
      el('button', { type: 'button', class: 'gm__etat gm__etat--' + p.e, 'data-f': 'e' + p.id, 'aria-label': p.n + ' : ' + ETATS[p.e] + '. Passer à « ' + ETATS[SUIVANT[p.e]] + ' »',
        onclick: () => mettre(p, SUIVANT[p.e]) }, bocal(p.e), ETATS[p.e]));
  };

  const cadreRacheter = () => {
    const l = E.produits.filter((p) => p.e !== 'plein').sort((a, b) => (b.e === 'vide') - (a.e === 'vide') || a.n.localeCompare(b.n, 'fr'));
    if (!l.length) return null;
    const manque = l.filter((p) => !auxCourses(p));
    return el('section', { class: 'gm__racheter' },
      el('div', { class: 'gm__racheter-tete' }, el('h2', {}, 'À racheter'),
        manque.length > 1 ? el('button', { type: 'button', class: 'pilule pilule--rouge', 'data-f': 'tout', onclick: () => acheter(manque) }, 'Tout ajouter aux courses') : null),
      el('div', { class: 'bulles' }, l.map((p) => {
        const la = auxCourses(p);
        return el('button', { type: 'button', class: 'bulle' + (la ? ' bulle--on' : ''), 'aria-pressed': String(la), 'aria-label': p.n + (la ? ' : retirer des courses' : ' : ajouter aux courses'), 'data-f': 'r' + p.id,
          onclick: async () => {
            if (!la) acheter([p]);
            else if (await agir({ quoi: 'ne-pas-acheter', id: p.id })) dire(p.n + ' est retiré des courses');
          } }, bocal(p.e), p.n, la ? ' ✓' : ' +');
      })),
      el('p', { class: 'petit' }, manque.length ? 'Touche un produit pour l\'ajouter aux courses. ✓ : il y est déjà.' : 'Tout est dans les courses. ', manque.length ? null : el('a', { class: 'lien', href: 'courses.php' }, 'Voir les courses')));
  };

  const cadrePresse = () => {
    const l = E.produits.filter((p) => p.av && reste(p.av) <= PRESSE).sort((a, b) => a.av.localeCompare(b.av));
    return l.length ? el('p', { class: 'encadre encadre--test gm__bientot' }, el('strong', {}, 'À manger bientôt : '),
      l.map((p) => p.n + ' (' + (reste(p.av) < 0 ? 'date passée' : 'avant le ' + dateFr(p.av)) + ')').join(', ')) : null;
  };

  function rendre() {
    const q = $('champ').value.trim();
    const vus = E.produits.filter((p) => cle(p.n).includes(cle(q)));
    $('ajouter').hidden = !q || Boolean(trouver(q));
    $('vide').hidden = vus.length > 0;
    if (!vus.length) {
      const nom = '« ' + C.majuscule(q) + ' »';
      $('vide-titre').textContent = q ? nom + ' n\'est pas dans le garde-manger' : 'Le garde-manger est vide';
      $('vide-texte').textContent = q ? 'Ajoute-le pour le suivre.' : E.habitues.length ? 'Commence par cocher ce que tu as déjà parmi tes produits habituels.' : 'Tape le nom d\'un produit au-dessus pour commencer.';
      $('vide-bouton').textContent = q ? 'Ajouter ' + nom : 'Choisir mes produits';
      $('vide-bouton').hidden = !q && !E.habitues.length;
      $('vide-bouton').onclick = q ? ajouter : ouvrirHabituels;
    }
    // La ligne touchée reste sous le doigt, même si le cadre du haut grandit
    const f = document.activeElement && document.activeElement.dataset.f;
    const haut = () => { const x = f && Array.from($('contenu').querySelectorAll('[data-f]')).find((y) => y.dataset.f === f); return x ? x.getBoundingClientRect().top : null; };
    const avant = haut();
    C.garderFocus($('contenu'), () => $('contenu').replaceChildren(...[
      q ? null : cadreRacheter(),
      q ? null : cadrePresse(),
      el('div', { class: 'rayons' }, ORDRE.map((r) => {
        const l = vus.filter((p) => rayon(p.n) === r).sort((a, b) => a.n.localeCompare(b.n, 'fr'));
        return l.length ? el('section', { class: 'rayon' }, el('div', { class: 'rayon__carte' }, el('h2', {}, C.iconeRayon(r, 30), C.RAYONS[r]), l.map(ligne))) : null;
      })),
    ].filter(Boolean)));
    const apres = haut();
    if (avant !== null && apres !== null && Math.abs(apres - avant) > 1) window.scrollBy(0, apres - avant);
  }

  async function ajouter() {
    const n = $('champ').value.trim();
    if (!n || trouver(n)) return;
    if (!await agir({ quoi: 'ajouter', noms: [n] })) return;
    if ($('champ').value.trim() === n) $('champ').value = '';
    rendre();
    const p = trouver(n);
    if (p) dire(p.n + ' est dans le garde-manger', { nom: 'Mettre une date', faire: () => ouvrirProduit(p.id) });
  }
  $('saisie').addEventListener('submit', (e) => { e.preventDefault(); ajouter(); });
  $('champ').addEventListener('input', rendre);

  /* ---------- Un produit ---------- */

  function ouvrirProduit(id) {
    let p = produit(id);
    if (!p) return;
    let choixRayon = false;
    const faire = async (donnees) => {
      const ok = await agir(donnees);
      p = produit(id);
      if (p && f.ouverte()) f.maj(corps());
      return ok;
    };
    // Le nom s'enregistre en quittant le champ, ou avec la touche Entrée
    const renommer = async (champ) => {
      const n = champ.value.trim();
      if (!n || n === p.n) { champ.value = p.n; return; }
      const r = rayon(p.n);
      // Le rayon choisi à la main suit le nouveau nom ; un nom inconnu garde son rayon
      const garder = !E.memoire[cle(n)] && C.deviner(n) !== r && (E.memoire[cle(p.n)] || C.deviner(n) === 'autre');
      const ancien = p.n;
      if (await faire({ quoi: 'renommer', id, nom: n, rayon: garder ? r : '' })) dire(ancien + ' devient ' + p.n);
      const titre = f.voile.querySelector('.fenetre__tete h2');
      if (p) titre.textContent = p.n;
    };
    // Sans redessiner la fenêtre, pour ne pas couper la saisie au clavier ; une année à moitié tapée (« 0202 ») attend la suite
    const changerDate = async (champ) => {
      const av = champ.value;
      if (av === p.av || !champ.validity.valid || (av && av < '2000')) return;
      await agir({ quoi: 'date', id, av });
      p = produit(id) || p;
      champ.closest('.gm__date').querySelector('.lien-bouton').hidden = !p.av;
    };
    const corps = () => [
      el('div', { class: 'gm__choix' }, Object.keys(ETATS).map((e) => el('button', { type: 'button', class: p.e === e ? 'gm__etat--' + e : null, 'aria-pressed': String(p.e === e), 'data-f': 's' + e,
        onclick: () => { C.fermer(); if (p.e !== e) mettre(p, e); } }, bocal(e), ETATS[e]))),
      p.e === 'vide' ? null : el('div', { class: 'gm__date' },
        el('label', { class: 'champ' }, el('span', {}, 'À manger avant (facultatif)'),
          el('input', { type: 'date', value: p.av, 'data-f': 'date', onchange: (ev) => changerDate(ev.target) })),
        el('button', { type: 'button', class: 'lien-bouton', 'data-f': 'sans-date', hidden: !p.av, onclick: () => faire({ quoi: 'date', id, av: '' }) }, 'Enlever la date')),
      el('label', { class: 'champ' }, el('span', {}, 'Nom'),
        el('input', { type: 'text', maxlength: 120, value: p.n, autocomplete: 'off', enterkeyhint: 'done', 'data-f': 'nom', onchange: (ev) => renommer(ev.target) })),
      choixRayon
        ? el('div', {}, el('strong', { class: 'courses-fen__titre' }, 'Rayon'), el('p', { class: 'petit' }, 'Il change aussi dans les courses.'),
          el('div', { class: 'bulles' }, ORDRE.map((r) => el('button', { type: 'button', class: 'bulle bulle--liste' + (rayon(p.n) === r ? ' bulle--verte' : ''), 'aria-pressed': String(rayon(p.n) === r), 'data-f': r,
            onclick: () => { choixRayon = false; faire({ quoi: 'rayon', id, rayon: r }); } }, C.iconeRayon(r), C.RAYONS[r]))))
        : el('button', { type: 'button', class: 'courses-menu', 'data-f': 'rayon', onclick: () => { choixRayon = true; f.maj(corps()); } }, C.iconeRayon(rayon(p.n), 30), 'Rayon : ' + C.RAYONS[rayon(p.n)]),
      el('button', { type: 'button', class: 'courses-menu courses-menu--danger', 'data-f': 'retirer', onclick: async () => {
        const p0 = p;
        C.fermer();
        if (await agir({ quoi: 'retirer', id })) dire(p0.n + ' n\'est plus suivi', { nom: 'Annuler', faire: () => agir({ quoi: 'ajouter', noms: [p0.n], etat: p0.e, av: p0.av }) });
      } }, C.icone('poubelle', 30), 'Ne plus suivre ce produit'),
    ].filter(Boolean);
    const f = fenetre(p.n, corps());
  }

  /* ---------- Produits habituels des courses ---------- */

  function ouvrirHabituels() {
    let frais = false;
    const choisis = new Set();
    // Un par article : « Pommes » et « pomme » sont le même
    const tous = Array.from(new Map(E.habitues.slice().reverse().map((n) => [cle(n), n.slice(0, 120)])).values()).reverse();
    const secs = tous.filter((n) => !FRAIS.includes(rayon(n)));
    const corps = () => (tous.length ? [
      el('p', { class: 'petit' }, 'Ce sont les produits que tu achètes souvent. Touche ceux que tu as à la maison.'),
      ...ORDRE.map((r) => {
        const l = (frais ? tous : secs).filter((n) => rayon(n) === r);
        return l.length ? el('div', {}, el('strong', { class: 'courses-fen__titre courses-fen__rayon' }, C.iconeRayon(r, 28), C.RAYONS[r]), el('div', { class: 'bulles' }, l.map((n) => {
          const la = Boolean(trouver(n));
          const oui = choisis.has(n);
          return el('button', { type: 'button', class: 'bulle' + (la ? ' bulle--la' : oui ? ' bulle--verte' : ''), disabled: la, 'aria-pressed': String(la || oui), 'data-f': 'h-' + n,
            onclick: () => { if (oui) choisis.delete(n); else choisis.add(n); f.maj(corps(), pied()); } }, (la || oui ? '✓ ' : '+ ') + n);
        }))) : null;
      }),
      frais || secs.length === tous.length ? null : el('button', { type: 'button', class: 'lien-bouton gm__frais', 'data-f': 'frais', onclick: () => { frais = true; f.maj(corps()); } }, 'Voir aussi les produits frais et surgelés'),
    ].filter(Boolean) : [el('p', {}, 'Rien pour l\'instant. Quand tu mets dans le caddie un article ajouté à la main dans les courses, MiamMiam le retient ici.')]);
    const pied = () => el('button', { type: 'button', class: 'pilule pilule--rouge', disabled: !choisis.size, 'data-f': 'ok', onclick: async () => {
      C.fermer();
      if (await agir({ quoi: 'ajouter', noms: Array.from(choisis) })) dire(pluriel(choisis.size, 'produit ajouté', 'produits ajoutés'));
    } }, choisis.size ? 'Ajouter ' + pluriel(choisis.size, 'produit', 'produits') : 'Ajouter');
    const f = fenetre('Produits habituels', corps(), tous.length ? pied() : null);
  }
  $('habituels').addEventListener('click', ouvrirHabituels);

  rendre();
})();

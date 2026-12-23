// MiamMiam — fiche d'un vin : note, favori, goût, descriptifs, entrées et sorties.

(() => {
  const { el, pluriel, ETATS, etat, bulle, ouvrir, fermer } = window.mmCave;
  const D = JSON.parse(document.getElementById('donnees-vin').textContent);
  const $ = (id) => document.getElementById(id);
  const dire = (t, action) => window.mmMessage(t, action);
  const euros = (n) => n.toFixed(2).replace('.', ',').replace(',00', '') + ' €';
  const date = (j) => j.split('-').reverse().join('/');
  // Envoie une action, puis redessine la fiche avec la réponse du serveur
  const agir = (action, donnees) => window.mmApi(action, { id: D.id, ...donnees }).then((r) => { Object.assign(D, r.vin); rendre(); });
  const essayer = (action, donnees) => agir(action, donnees).catch((e) => dire('Pas enregistré : ' + e.message));

  /* ---------- Étoiles ---------- */

  const etoiles = (zone, note, noter) => {
    const vues = zone.contains(document.activeElement) ? Array.from(zone.children).indexOf(document.activeElement) : -1;
    zone.replaceChildren(...[1, 2, 3, 4, 5].map((k) => el('button', { type: 'button', 'aria-label': 'Donner ' + pluriel(k, 'étoile'), 'aria-pressed': String(k <= note),
      onclick: () => noter(k === note ? 0 : k) }, k <= note ? '★' : '☆')));
    if (vues >= 0) zone.children[vues].focus();
  };

  /* ---------- Ce qui change après une action ---------- */

  const rendre = () => {
    $('stock').textContent = D.stock > 0 ? pluriel(D.stock, 'bouteille') : 'Épuisé';
    $('ouvrir-sortie').hidden = D.stock <= 0;
    const e = etat(D.stock, D.de, D.a, D.an);
    $('etat').hidden = !e;
    $('etat').textContent = e || '';
    $('etat').style.background = ETATS[e] || '';

    $('favori').setAttribute('aria-pressed', String(D.favori));
    $('favori').querySelector('svg').setAttribute('fill', D.favori ? '#c22b45' : 'none');
    $('favori-txt').textContent = D.favori ? 'Dans mes favoris' : 'Favori';
    etoiles(document.querySelector('[data-etoiles]'), D.note || 0, (n) => essayer('cave-avis', { note: n }));

    // Où est-il ? Seulement si le foyer a dessiné sa cave
    const aRanger = D.stock - D.places.length;
    $('ou').hidden = !D.plan || D.stock <= 0;
    $('ou-plan').hidden = !D.places.length;
    $('ou-places').hidden = !D.places.length;
    $('ou-places').replaceChildren(...D.places.map((p) => el('a', { class: 'coord', href: 'cave-plan.php?place=' + p, 'aria-label': 'Voir ' + p + ' sur le plan' }, p)));
    $('ou-ranger').hidden = aRanger <= 0;
    $('ou-ranger').firstElementChild.textContent = pluriel(aRanger, 'bouteille') + ' à ranger.';

    const achats = D.mouvements.filter((m) => m.sens === 'entree' && m.prix != null);
    const nb = achats.reduce((t, m) => t + m.nombre, 0);
    $('prix-moyen').textContent = nb ? euros(achats.reduce((t, m) => t + m.nombre * m.prix, 0) / nb) : '—';
    $('mouvements').replaceChildren(...(D.mouvements.length ? D.mouvements.map(ligne) : [el('p', { class: 'petit' }, 'Aucune bouteille entrée pour l\'instant.')]));
  };

  let aEffacer = null; // la ligne dont on demande s'il faut l'effacer
  const ligne = (m) => {
    const entree = m.sens === 'entree';
    const vendeur = m.contact ? el('a', { class: 'lien', href: 'contact.php?id=' + m.contact }, m.vendeur) : m.vendeur;
    const detail = (entree ? [vendeur || (m.prix == null ? 'Entrée' : 'Achat'), m.prix != null && euros(m.prix) + (m.nombre > 1 ? ' pièce' : '')] : [m.raison]).filter(Boolean);
    const signe = el('strong', { class: entree ? 'mouvement__plus' : 'mouvement__moins' }, (entree ? '+' : '−') + m.nombre);
    const image = (nom) => el('img', { src: 'assets/icones/couleur/' + nom + '.svg', alt: '', width: 22, height: 22 });
    // La question remplace la ligne : effacer un achat retire ses bouteilles de la cave
    if (aEffacer === m.id) {
      const garder = el('button', { type: 'button', class: 'mini', onclick: () => { aEffacer = null; rendre(); } }, 'Non');
      return el('div', { class: 'mouvement' }, signe, el('span', { class: 'mouvement__texte' }, 'Effacer ?'),
        el('button', { type: 'button', class: 'mini mini--danger', onclick: () => { aEffacer = null; agir('cave-annuler', { mouvement: m.id }).then(() => dire('Ligne effacée.'), (e) => { rendre(); dire(e.message); }); } }, 'Oui, effacer'), garder);
    }
    const quoi = (entree ? 'l\'achat' : 'la sortie') + ' du ' + date(m.jour);
    return el('div', { class: 'mouvement' }, signe,
      el('span', { class: 'mouvement__texte' }, el('span', {}, detail.flatMap((x, i) => (i ? [' · ', x] : [x]))), el('span', { class: 'petit' }, date(m.jour) + (m.par ? ' · ' + m.par : ''))),
      entree && el('button', { type: 'button', class: 'mouvement__bouton', title: 'Modifier', 'aria-label': 'Modifier ' + quoi, onclick: () => ouvrirAchat(m) }, image('crayon')),
      el('button', { type: 'button', class: 'mouvement__bouton', title: 'Effacer', 'aria-label': 'Effacer ' + quoi, onclick: () => { aEffacer = m.id; rendre(); $('mouvements').querySelector('.mini--danger').focus(); } }, image('poubelle')));
  };

  /* ---------- Quand le boire : barre du temps ---------- */

  const garde = $('garde');
  if (garde) {
    const de = D.de || Math.min(D.mil || D.a, D.a);
    const a = D.a || Math.max(D.de + 10, D.an + 2);
    const debut = Math.min(D.mil || de - 1, de - 1, D.an - 1);
    const fin = Math.max(a, D.an) + 2;
    const pc = (x) => Math.round((x - debut) / (fin - debut) * 100) + '%';
    const zone = garde.querySelector('.garde__zone');
    zone.style.left = pc(de);
    zone.style.right = 'calc(100% - ' + pc(a) + ')';
    garde.querySelector('.garde__an').style.left = pc(D.an);
    garde.querySelector('.garde__txt').style.left = pc(D.an);
  }

  /* ---------- Note, favori, commentaire ---------- */

  $('favori').addEventListener('click', () => essayer('cave-avis', { favori: !D.favori }));
  const commentaire = $('commentaire');
  let ecrit = commentaire.value;
  const change = () => commentaire.value.trim() !== ecrit.trim();
  commentaire.addEventListener('input', () => { $('avis-enregistrer').hidden = !change(); });
  $('form-avis').addEventListener('submit', (ev) => {
    ev.preventDefault();
    const texte = commentaire.value;
    agir('cave-avis', { commentaire: texte }).then(() => {
      ecrit = texte;
      $('avis-enregistrer').hidden = !change();
      dire('Commentaire enregistré.');
    }).catch((e) => dire('Pas enregistré : ' + e.message));
  });
  window.addEventListener('beforeunload', (ev) => { if (change()) { ev.preventDefault(); ev.returnValue = ''; } });

  /* ---------- Goût ---------- */

  let regle = null; // curseurs déplacés pendant la correction, ou null en lecture
  const rendreGout = () => {
    const axes = Object.entries(D.axes);
    const connus = axes.filter(([k]) => D.gout[k] != null);
    $('gout').replaceChildren(...(regle ? axes : connus).map(([k, [nom, gauche, droite]]) => {
      const val = regle && regle[k] != null ? regle[k] : D.gout[k];
      const titres = el('span', { class: 'gout__cotes' }, el('span', {}, gauche), el('span', {}, droite));
      if (!regle) {
        return el('div', { class: 'gout', role: 'img', 'aria-label': nom + ' : ' + val + ' sur 100, de ' + gauche + ' à ' + droite },
          titres, el('div', { class: 'gout__barre' }, el('i', { style: 'left:calc(' + val / 100 + ' * (100% - 44px))' })));
      }
      const c = el('input', { type: 'range', min: 0, max: 100, step: 5, 'aria-label': nom + ', de ' + gauche + ' à ' + droite, oninput: () => { regle[k] = Number(c.value); } });
      c.value = val == null ? 50 : val;
      return el('label', { class: 'gout' }, titres, c);
    }));
    $('gout-bouton').textContent = regle ? 'Terminé' : connus.length ? 'Corriger' : 'Régler';
    $('gout-bouton').setAttribute('aria-pressed', String(!!regle));
    $('gout-source').textContent = regle ? 'Déplace les curseurs, puis touche « Terminé ». Un curseur que tu ne touches pas ne change pas.'
      : connus.length ? D.gout_source : 'Pas encore décrit. Touche « Régler » après l\'avoir goûté.';
  };
  $('gout-bouton').addEventListener('click', () => {
    if (!regle) { regle = {}; rendreGout(); return; }
    const change = regle;
    if (!Object.keys(change).length) { regle = null; rendreGout(); return; }
    $('gout-bouton').disabled = true;
    window.mmApi('cave-gout', { id: D.id, gout: change }).then(() => {
      Object.assign(D.gout, change);
      D.gout_source = 'Réglé par ' + D.prenom + '.';
      regle = null;
      rendreGout();
    }).catch((e) => dire('Pas enregistré : ' + e.message)).finally(() => { $('gout-bouton').disabled = false; });
  });

  /* ---------- Descriptifs de la région et de l'appellation ---------- */

  document.querySelectorAll('.descriptif').forEach((bloc) => {
    const texte = bloc.querySelector('.descriptif__texte');
    const source = bloc.querySelector('.descriptif__source');
    const bouton = bloc.querySelector('.lien-bouton');
    bouton.addEventListener('click', () => {
      const zone = el('textarea', { rows: 5, maxlength: 3000, 'aria-label': 'Descriptif : ' + bloc.dataset.nom });
      zone.value = texte.textContent;
      const fin = () => { form.remove(); texte.hidden = false; bouton.parentNode.hidden = false; };
      const form = el('form', { class: 'champ', onsubmit: (ev) => {
        ev.preventDefault();
        window.mmApi('cave-texte', { genre: bloc.dataset.genre, nom: bloc.dataset.nom, texte: zone.value }).then((r) => {
          texte.textContent = r.texte;
          source.textContent = r.source;
          bouton.textContent = r.texte ? 'Corriger' : 'Écrire un descriptif';
          fin();
        }).catch((e) => dire('Pas enregistré : ' + e.message));
      } }, zone, el('span', { class: 'bulles' }, el('button', { type: 'submit', class: 'mini mini--noir' }, 'Enregistrer'), el('button', { type: 'button', class: 'mini', onclick: fin }, 'Annuler')));
      texte.hidden = true;
      bouton.parentNode.hidden = true;
      bloc.append(form);
      zone.focus();
    });
  });

  /* ---------- Fenêtres Sortir et Ajouter ---------- */

  let n = 1;
  let corrige = null; // l'achat qu'on modifie, ou null pour un nouvel achat
  let raison = 'bue';
  let noteSortie = null; // null : pas touchée
  let prises = []; // places des bouteilles qu'on sort
  const compter = (form, max, min = 1) => {
    n = Math.max(min, Math.min(max, n));
    form.querySelector('[data-nombre]').textContent = n;
    form.querySelector('[data-pas="-1"]').disabled = n <= min;
    form.querySelector('[data-pas="1"]').disabled = n >= max;
  };
  // Les bouteilles pas rangées n'ont pas de place à libérer : on ne demande laquelle que si le vin est sur le plan
  const rendreQuelles = () => {
    const aRanger = D.stock - D.places.length;
    prises = prises.slice(-n);
    for (const p of D.places) if (prises.length < n - aRanger && !prises.includes(p)) prises.push(p);
    $('quelles').hidden = !D.places.length;
    $('quelles').lastElementChild.replaceChildren(...D.places.map((p) => el('button', { type: 'button', class: 'coord', 'aria-pressed': String(prises.includes(p)),
      onclick: () => { prises = prises.includes(p) ? prises.filter((x) => x !== p) : [...prises, p]; rendreSortie(); } }, p)),
    ...(aRanger > 0 ? [el('span', { class: 'petit' }, 'Sans place choisie, on prend une bouteille pas encore rangée.')] : []));
  };
  const rendreSortie = () => {
    compter($('form-sortie'), D.stock);
    rendreQuelles();
    $('raisons').replaceChildren(...Object.entries(D.raisons).map(([k, nom]) => bulle(nom, raison === k, () => { raison = k; rendreSortie(); })));
    $('avis-sortie').hidden = raison !== 'bue';
    etoiles($('etoiles-sortie'), noteSortie == null ? D.note || 0 : noteSortie, (k) => { noteSortie = k; rendreSortie(); });
    $('form-sortie').querySelector('[type=submit]').textContent = 'Sortir ' + pluriel(n, 'bouteille');
  };
  // On ne peut pas retirer d'un achat des bouteilles déjà sorties
  const rendreAchat = () => compter($('form-achat'), 999, corrige ? Math.max(1, corrige.nombre - D.stock) : 1);

  const preparer = (form, dessin) => {
    form.querySelectorAll('[data-pas]').forEach((b) => b.addEventListener('click', () => { n += Number(b.dataset.pas); dessin(); }));
  };
  preparer($('form-sortie'), rendreSortie);
  preparer($('form-achat'), rendreAchat);
  const ouvrirForm = (id, form, dessin) => {
    form.reset();
    form.elements.jour.value = D.jour;
    form.querySelector('[data-erreur]').hidden = true;
    dessin();
    ouvrir(id);
  };
  $('ouvrir-sortie').addEventListener('click', () => { n = 1; raison = 'bue'; noteSortie = null; prises = []; ouvrirForm('sortie', $('form-sortie'), rendreSortie); });
  const ouvrirAchat = (m) => {
    corrige = m;
    n = m ? m.nombre : 6;
    $('achat-titre').textContent = m ? 'Modifier cet achat' : 'Ajouter des bouteilles';
    $('form-achat').querySelector('[type=submit]').textContent = m ? 'Enregistrer' : 'Ajouter à la cave';
    ouvrirForm('achat', $('form-achat'), rendreAchat);
    if (!m) return;
    const champs = $('form-achat').elements;
    champs.prix.value = m.prix == null ? '' : m.prix.toFixed(2).replace('.', ',');
    champs.vendeur.value = m.vendeur;
    champs.jour.value = m.jour;
  };
  $('ouvrir-achat').addEventListener('click', () => ouvrirAchat(null));

  const envoyer = (form, donnees, message, action, api = 'cave-mouvement') => {
    const bouton = form.querySelector('[type=submit]');
    const erreur = form.querySelector('[data-erreur]');
    bouton.disabled = true; // un double toucher ne compte qu'une fois
    erreur.hidden = true;
    agir(api, { ...donnees, nombre: n, jour: form.elements.jour.value })
      .then(() => { fermer(); dire(message(), action && action()); })
      .catch((e) => { erreur.textContent = e.message; erreur.hidden = false; })
      .finally(() => { bouton.disabled = false; });
  };
  $('form-sortie').addEventListener('submit', (ev) => {
    ev.preventDefault();
    envoyer(ev.target, { sens: 'sortie', raison, places: prises, ...(raison === 'bue' && noteSortie != null ? { note: noteSortie } : {}) },
      () => (D.stock > 0 ? 'C\'est noté. Il en reste ' + D.stock + '.' : 'C\'était la dernière ! La fiche est gardée.'));
  });
  $('form-achat').addEventListener('submit', (ev) => {
    ev.preventDefault();
    const nb = n;
    const achat = { prix: ev.target.elements.prix.value, vendeur: ev.target.elements.vendeur.value };
    if (corrige) {
      envoyer(ev.target, { ...achat, mouvement: corrige.id }, () => 'Achat corrigé.', null, 'cave-achat');
      return;
    }
    envoyer(ev.target, { sens: 'entree', ...achat },
      () => pluriel(nb, 'bouteille') + (nb > 1 ? ' ajoutées.' : ' ajoutée.'),
      () => (D.plan ? { nom: 'Ranger', lien: 'cave-plan.php?ranger=' + D.id } : null));
  });

  rendre();
  rendreGout();
})();

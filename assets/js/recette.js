// MiamMiam — fiche d'une recette : quantités ajustables, lignes à barrer, étapes à cocher,
// minuteurs, ma note, « je l'ai faite », recette privée, mode cuisine.

(() => {
  const D = JSON.parse(document.getElementById('donnees-recette').textContent);
  const $ = (id) => document.getElementById(id);
  const dire = (t, action) => window.mmMessage && window.mmMessage(t, action);
  const el = (tag, attrs, ...enfants) => {
    const n = document.createElement(tag);
    for (const [k, v] of Object.entries(attrs || {})) {
      if (v == null || v === false) continue;
      if (k === 'class') n.className = v;
      else if (k.startsWith('on')) n.addEventListener(k.slice(2), v);
      else n.setAttribute(k, v === true ? '' : v);
    }
    for (const e of enfants.flat()) if (e != null && e !== false) n.append(e.nodeType ? e : document.createTextNode(e));
    return n;
  };

  /* ---------- Quantités : − 6 personnes + ---------- */

  const base = D.portions ? Number(D.portions) : null;
  let n = base;
  const nombre = (v) => {
    if (v >= 50) v = Math.round(v / 5) * 5;
    else if (v >= 10) v = Math.round(v);
    else v = Math.max(0.25, Math.round(v * 4) / 4);
    const e = Math.floor(v);
    const f = { 0.25: '¼', 0.5: '½', 0.75: '¾' }[Math.round((v - e) * 100) / 100] || '';
    return f ? (e ? e + ' ' + f : f) : String(e);
  };
  const texteBase = (v) => String(Math.round(v * 100) / 100).replace('.', ',');
  const portionsTxt = (k) => texteBase(k) + (D.unite ? ' ' + D.unite : '');
  const majQuantites = () => {
    $('portions-txt').textContent = portionsTxt(n);
    const pour = document.querySelector('#info-pour strong');
    if (pour) pour.textContent = portionsTxt(n);
    const ajuste = n !== base;
    $('ajuste').hidden = !ajuste;
    $('ajuste').textContent = ajuste ? 'Quantités recalculées (recette prévue pour ' + portionsTxt(base) + ').' : '';
    document.querySelectorAll('.qte').forEach((q) => {
      if (!ajuste) { q.textContent = q.dataset.texte; return; }
      const k = n / base;
      const q1 = Number(q.dataset.q);
      const q2 = q.dataset.q2 !== '' ? Number(q.dataset.q2) : null;
      q.textContent = nombre(q1 * k) + (q2 != null ? '-' + nombre(q2 * k) : '') + (q.dataset.u ? ' ' + q.dataset.u : '');
    });
  };
  if (base && D.pour && D.pour !== base) { n = D.pour; majQuantites(); } // nombre de personnes prévu au planning
  if (base && $('moins')) {
    const pas = base >= 1 && Number.isInteger(base) ? 1 : base;
    $('moins').addEventListener('click', () => { if (n - pas >= pas * 0.999) { n = Math.round((n - pas) * 100) / 100; majQuantites(); } });
    $('plus').addEventListener('click', () => { if (n < 999) { n = Math.round((n + pas) * 100) / 100; majQuantites(); } });
  }

  /* ---------- Ajouter aux courses ---------- */

  const versCourses = $('vers-courses');
  if (versCourses) {
    versCourses.addEventListener('click', () => {
      window.mmApi('courses-recette', { id: D.id }).then((x) => window.mmCourses.fenetreRecette({
        recette: x.recette, listes: x.listes, liste: x.listes[0].id, maison: x.maison, portions: n,
        ajouter: (l, lignes) => window.mmApi('courses', { changements: lignes }).then(
          () => dire(lignes.length + (lignes.length > 1 ? ' articles ajoutés.' : ' article ajouté.'), { nom: 'Voir les courses', lien: 'courses.php' }),
          (e) => { dire('Ajout impossible. Vérifie le réseau et recommence.'); throw e; }),
      })).catch(() => dire('Il faut du réseau pour ajouter une recette aux courses.'));
    });
  }

  /* ---------- Lignes à barrer, étapes à cocher ---------- */

  document.querySelectorAll('.ingredient').forEach((b) => b.addEventListener('click', () => {
    const fait = b.getAttribute('aria-pressed') !== 'true';
    b.setAttribute('aria-pressed', String(fait));
    b.classList.toggle('fait', fait);
  }));
  const etapes = Array.from(document.querySelectorAll('.etape'));
  const marquer = (etape, fait) => {
    etape.classList.toggle('fait', fait);
    const b = etape.querySelector('.etape__num');
    b.setAttribute('aria-pressed', String(fait));
    b.setAttribute('aria-label', 'Étape ' + etape.dataset.num + (fait ? ', faite' : ', à faire'));
  };
  etapes.forEach((et) => et.querySelector('.etape__num').addEventListener('click', () => marquer(et, !et.classList.contains('fait'))));

  /* ---------- Minuteurs (gardés si on recharge la page) ---------- */

  const CLE = 'miammiam-minuteurs';
  let minuteurs = [];
  try { minuteurs = JSON.parse(localStorage.getItem(CLE) || '[]').filter((m) => m.fin > Date.now() - 3600e3); } catch (e) { minuteurs = []; }
  const sauver = () => { try { localStorage.setItem(CLE, JSON.stringify(minuteurs)); } catch (e) { /* navigation privée */ } };
  // Sonnerie : un vrai fichier son (élément <audio>), car sur iPhone le son « Web Audio »
  // est coupé quand le bouton silencieux est activé. Elle se prépare au toucher de
  // « Minuteur » (les téléphones l'exigent) et sonne jusqu'à ce qu'on touche l'écran (1 min au plus).
  const bipWav = () => {
    const taux = 22050;
    const motif = [[0, 0.22], [0.32, 0.54], [0.64, 0.86]]; // trois bips, puis un silence
    const duree = 1.6;
    const n = Math.round(taux * duree);
    const buf = new ArrayBuffer(44 + n * 2);
    const v = new DataView(buf);
    const ecrire = (o, t) => { for (let k = 0; k < t.length; k++) v.setUint8(o + k, t.charCodeAt(k)); };
    ecrire(0, 'RIFF'); v.setUint32(4, 36 + n * 2, true); ecrire(8, 'WAVE'); ecrire(12, 'fmt ');
    v.setUint32(16, 16, true); v.setUint16(20, 1, true); v.setUint16(22, 1, true); v.setUint32(24, taux, true);
    v.setUint32(28, taux * 2, true); v.setUint16(32, 2, true); v.setUint16(34, 16, true); ecrire(36, 'data'); v.setUint32(40, n * 2, true);
    for (let k = 0; k < n; k++) {
      const t = k / taux;
      const b = motif.find(([a, z]) => t >= a && t < z);
      let x = 0;
      if (b) {
        const env = Math.min(1, (t - b[0]) / 0.01, (b[1] - t) / 0.02);
        x = Math.sin(2 * Math.PI * 1046 * t) * 0.6 + Math.sin(2 * Math.PI * 2093 * t) * 0.2;
        x *= env;
      }
      v.setInt16(44 + k * 2, Math.max(-1, Math.min(1, x)) * 30000, true);
    }
    return URL.createObjectURL(new Blob([buf], { type: 'audio/wav' }));
  };
  let sonnerie = null;
  let finSonnerie = null;
  const preparerSon = () => {
    try { if (navigator.audioSession) navigator.audioSession.type = 'playback'; } catch (e) { /* rien */ }
    try {
      if (!sonnerie) { sonnerie = new Audio(bipWav()); sonnerie.loop = true; sonnerie.preload = 'auto'; }
      if (!sonnerie.paused) return;
      sonnerie.muted = true;
      const p = sonnerie.play();
      if (p) p.then(() => { if (sonnerie.muted) { sonnerie.pause(); sonnerie.muted = false; } }).catch(() => { sonnerie.muted = false; });
    } catch (e) { sonnerie = null; }
  };
  const bipSecours = () => {
    try {
      const a = new (window.AudioContext || window.webkitAudioContext)();
      [0, 0.35, 0.7].forEach((t) => {
        const o = a.createOscillator();
        const g = a.createGain();
        o.frequency.value = 1046;
        g.gain.setValueAtTime(0.5, a.currentTime + t);
        g.gain.exponentialRampToValueAtTime(0.001, a.currentTime + t + 0.3);
        o.connect(g).connect(a.destination);
        o.start(a.currentTime + t);
        o.stop(a.currentTime + t + 0.3);
      });
    } catch (e) { /* pas de son */ }
  };
  const arreterSon = () => {
    clearTimeout(finSonnerie);
    if (sonnerie && !sonnerie.paused) { sonnerie.pause(); sonnerie.currentTime = 0; }
    if (navigator.vibrate) navigator.vibrate(0);
  };
  const sonner = () => {
    if (sonnerie) {
      sonnerie.muted = false;
      sonnerie.currentTime = 0;
      const p = sonnerie.play();
      if (p) p.catch(bipSecours);
      clearTimeout(finSonnerie);
      finSonnerie = setTimeout(arreterSon, 60000);
    } else {
      bipSecours();
    }
    if (navigator.vibrate) navigator.vibrate([400, 200, 400, 200, 400, 200, 400]);
  };
  // Toucher l'écran coupe la sonnerie (le minuteur reste affiché « Terminé »)
  document.addEventListener('pointerdown', () => { if (sonnerie && !sonnerie.paused && !sonnerie.muted) arreterSon(); }, true);

  // Écran gardé allumé tant qu'un minuteur tourne : téléphone en veille = page endormie = pas de sonnerie
  let verrouMinuteur = null;
  const enCours = () => minuteurs.some((m) => m.fin > Date.now());
  const verrouiller = async () => {
    if (!enCours() || verrouMinuteur || !('wakeLock' in navigator) || document.visibilityState !== 'visible') return;
    try {
      verrouMinuteur = await navigator.wakeLock.request('screen');
      verrouMinuteur.addEventListener('release', () => { verrouMinuteur = null; });
    } catch (e) { verrouMinuteur = null; }
  };
  const deverrouiller = () => { if (verrouMinuteur && !enCours()) { verrouMinuteur.release().catch(() => {}); verrouMinuteur = null; } };
  document.addEventListener('visibilitychange', () => { if (document.visibilityState === 'visible') { verrouiller(); rendreMinuteurs(); } });

  const decompte = (m, maintenant) => {
    const reste = Math.max(0, m.fin - maintenant);
    if (!reste) return 'Terminé !';
    const s = Math.ceil(reste / 1000);
    const h = Math.floor(s / 3600);
    const mm = Math.floor((s % 3600) / 60);
    return (h ? h + ':' + String(mm).padStart(2, '0') : mm) + ':' + String(s % 60).padStart(2, '0');
  };
  let majCuisine = () => {};
  const rendreMinuteurs = () => {
    const maintenant = Date.now();
    $('minuteurs').classList.toggle('minuteurs--haut', document.body.classList.contains('en-cuisine'));
    $('minuteurs').replaceChildren(...minuteurs.map((m) => {
      const fini = m.fin <= maintenant;
      if (fini && !m.sonne) { m.sonne = true; sauver(); sonner(); dire('Minuteur terminé : ' + m.label); }
      return el('div', { class: 'minuteur' + (fini ? ' minuteur--fini' : ''), role: 'timer' },
        el('img', { src: 'assets/icones/couleur/minuteur.svg', alt: '', width: 26, height: 26 }),
        el('span', { class: 'minuteur__label' }, m.label),
        el('strong', {}, decompte(m, maintenant)),
        el('button', { type: 'button', class: 'minuteur__plus', onclick: () => { arreterSon(); m.fin = Math.max(m.fin, Date.now()) + 60000; m.sonne = false; sauver(); rendreMinuteurs(); verrouiller(); } }, '+1 min'),
        el('button', { type: 'button', class: 'minuteur__stop', 'aria-label': 'Arrêter ce minuteur', onclick: () => { arreterSon(); minuteurs = minuteurs.filter((x) => x !== m); sauver(); rendreMinuteurs(); } }, '×'));
    }));
    majCuisine(maintenant);
    deverrouiller();
  };
  const lancer = (minutes, label) => {
    minuteurs.push({ id: Date.now(), label, fin: Date.now() + minutes * 60000, sonne: false });
    sauver();
    rendreMinuteurs();
    dire('Minuteur lancé : ' + minutes + ' min.');
    preparerSon(); // il faut un geste de l'utilisateur pour avoir le droit de sonner plus tard
    verrouiller();
  };
  const labelEtape = (etape) => {
    const t = etape.querySelector('.etape__txt').textContent;
    return D.titre + ' · étape ' + etape.dataset.num + (t.length < 40 ? ' : ' + t : '');
  };
  document.querySelectorAll('.minuteur-lancer').forEach((b) => b.addEventListener('click', () => lancer(Number(b.dataset.minutes), labelEtape(b.closest('.etape')))));
  setInterval(() => { if (minuteurs.length) rendreMinuteurs(); }, 1000);
  rendreMinuteurs();

  /* ---------- Ma note ---------- */

  const etoiles = $('etoiles');
  const dessinerNote = (note) => {
    etoiles.dataset.note = note;
    etoiles.querySelectorAll('button').forEach((b) => {
      const on = Number(b.dataset.n) <= note;
      b.textContent = on ? '★' : '☆';
      b.setAttribute('aria-pressed', String(on));
    });
  };
  etoiles.querySelectorAll('button').forEach((b) => b.addEventListener('click', () => {
    const avant = Number(etoiles.dataset.note);
    const note = Number(b.dataset.n) === avant ? 0 : Number(b.dataset.n); // re-toucher la même étoile efface la note
    dessinerNote(note);
    window.mmApi('note', { id: D.id, note })
      .then(() => dire(note ? 'Ta note : ' + note + ' sur 5.' : 'Note effacée.'))
      .catch((e) => { dessinerNote(avant); dire('Pas enregistré : ' + e.message); });
  }));

  /* ---------- Je l'ai faite aujourd'hui ---------- */

  $('faite').addEventListener('click', () => {
    window.mmApi('faite', { id: D.id }).then((r) => {
      $('cuisinee-txt').textContent = 'Cuisinée par toi ' + r.nb + ' fois, dernière fois le ' + r.derniere + '.';
      dire(r.deja ? 'C\'était déjà noté pour aujourd\'hui.' : 'Bravo ! C\'est noté pour aujourd\'hui.');
    }).catch((e) => dire('Pas enregistré : ' + e.message));
  });

  /* ---------- Menu « … », recette privée, impression ---------- */

  const menu = document.querySelector('.fiche__menu');
  document.addEventListener('click', (ev) => { if (menu && menu.open && !menu.contains(ev.target)) menu.open = false; });
  const privee = $('basculer-privee');
  if (privee) {
    privee.addEventListener('click', () => {
      const p = privee.dataset.privee !== '1';
      window.mmApi('privee', { id: D.id, privee: p }).then(() => {
        privee.dataset.privee = p ? '1' : '0';
        privee.textContent = p ? 'Partager à nouveau cette recette' : 'Rendre cette recette privée';
        $('etiquette-privee').hidden = !p;
        $('droits').textContent = p ? D.droitsPrivee : 'C\'est ta recette, partagée avec la famille.';
        menu.open = false;
        dire(p ? 'Recette privée.' : 'La famille voit de nouveau cette recette.');
      }).catch((e) => dire(e.message));
    });
  }
  $('imprimer').addEventListener('click', () => window.print());

  /* ---------- Mode cuisine ---------- */

  let verrou = null;
  const garderAllume = async () => {
    try { if ('wakeLock' in navigator) verrou = await navigator.wakeLock.request('screen'); } catch (e) { verrou = null; }
  };
  let i = 0;
  let fenetre = null;
  const fermerCuisine = () => {
    if (!fenetre) return;
    fenetre.remove();
    fenetre = null;
    document.body.classList.remove('en-cuisine', 'fige');
    if (verrou) { verrou.release().catch(() => {}); verrou = null; }
    rendreMinuteurs();
    $('ouvrir-cuisine').focus();
  };
  const rendreCuisine = () => {
    const et = etapes[i];
    const dernier = i === etapes.length - 1;
    const minutes = Number(et.dataset.minutes);
    const ingr = Array.from(document.querySelectorAll('#ingredients .sous-partie, #ingredients .ingredient')).map((x) =>
      x.classList.contains('sous-partie') ? el('p', { class: 'cuisine__partie' }, x.textContent) : el('div', { class: 'cuisine__ingr' }, x.textContent.replace('✓', '').trim()));
    const corps = el('div', { class: 'cuisine__corps' },
      el('span', { class: 'cuisine__position' }, 'Étape ' + (i + 1) + ' sur ' + etapes.length + (et.dataset.partie ? ' · ' + et.dataset.partie : '')),
      el('p', { class: 'cuisine__texte' }, et.querySelector('.etape__txt').textContent),
      minutes ? el('button', { type: 'button', class: 'cuisine__minuteur', onclick: () => {
        if (!minuteurs.some((m) => m.label === labelEtape(et) && m.fin > Date.now())) lancer(minutes, labelEtape(et));
      } },
      el('img', { src: 'assets/icones/couleur/minuteur.svg', alt: '', width: 40, height: 40 }),
      el('span', { class: 'cuisine__minuteur-txt' }, 'Lancer le minuteur ' + (minutes < 60 ? minutes + ' min' : Math.floor(minutes / 60) + ' h ' + String(minutes % 60).padStart(2, '0')))) : null,
      el('details', { class: 'cuisine__ingredients' }, el('summary', {}, 'Voir les ingrédients' + (n ? ' (' + portionsTxt(n) + ')' : '')), ingr));
    const pied = el('div', { class: 'cuisine__pied' },
      el('button', { type: 'button', class: 'cuisine__prec', disabled: i === 0, onclick: () => { i = Math.max(0, i - 1); rendreCuisine(); } }, '← Précédente'),
      el('button', { type: 'button', class: 'cuisine__suiv', onclick: () => {
        marquer(et, true);
        if (dernier) { fermerCuisine(); dire('Bon appétit !'); } else { i++; rendreCuisine(); }
      } }, dernier ? 'Terminer' : 'Suivante →'));
    fenetre.querySelector('.cuisine__zone').replaceChildren(corps, pied);
    majCuisine(Date.now());
  };
  // Une fois lancé, le bouton devient une grosse pendule avec le temps qui reste
  majCuisine = (maintenant) => {
    const b = fenetre && fenetre.querySelector('.cuisine__minuteur');
    if (!b) return;
    if (!b.dataset.depart) b.dataset.depart = b.querySelector('.cuisine__minuteur-txt').textContent;
    const m = minuteurs.find((x) => x.label === labelEtape(etapes[i]));
    b.classList.toggle('cuisine__minuteur--en-cours', !!m && m.fin > maintenant);
    b.classList.toggle('cuisine__minuteur--fini', !!m && m.fin <= maintenant);
    b.querySelector('.cuisine__minuteur-txt').textContent = m ? decompte(m, maintenant) : b.dataset.depart;
    b.setAttribute('aria-label', m ? 'Minuteur : ' + decompte(m, maintenant) : b.dataset.depart);
  };
  const ouvrir = $('ouvrir-cuisine');
  if (ouvrir && etapes.length) {
    ouvrir.addEventListener('click', () => {
      const k = etapes.findIndex((x) => !x.classList.contains('fait'));
      i = k < 0 ? 0 : k;
      fenetre = el('div', { class: 'cuisine', role: 'dialog', 'aria-modal': 'true', 'aria-label': 'Mode cuisine' },
        el('div', { class: 'cuisine__tete' },
          el('img', { src: 'assets/icones/3d/cuisinier.webp', alt: '', width: 36, height: 36 }),
          el('strong', {}, D.titre),
          el('span', { class: 'cuisine__allume' }, 'wakeLock' in navigator ? 'Écran gardé allumé' : 'Pense à garder l\'écran allumé'),
          el('button', { type: 'button', class: 'fermer', 'aria-label': 'Quitter le mode cuisine', onclick: fermerCuisine }, '×')),
        el('div', { class: 'cuisine__zone' }));
      document.body.append(fenetre);
      document.body.classList.add('en-cuisine', 'fige');
      rendreCuisine();
      rendreMinuteurs();
      garderAllume();
      fenetre.querySelector('.cuisine__suiv').focus();
    });
    document.addEventListener('visibilitychange', () => { if (fenetre && document.visibilityState === 'visible') garderAllume(); });
    document.addEventListener('keydown', (ev) => {
      if (!fenetre) return;
      if (ev.key === 'Escape') fermerCuisine();
      if (ev.key === 'ArrowRight') fenetre.querySelector('.cuisine__suiv').click();
      if (ev.key === 'ArrowLeft' && i > 0) { i--; rendreCuisine(); }
    });
  }

  /* ---------- Photos en plein écran ---------- */

  const photos = Array.from(document.querySelectorAll('.fiche__photos > img'));
  if (photos.length) {
    let vis = null;
    const compteur = () => {
      const d = vis.querySelector('.visionneuse__defile');
      const k = Math.round(d.scrollLeft / Math.max(1, d.clientWidth));
      if (photos.length > 1) vis.querySelector('.visionneuse__nb').textContent = (k + 1) + ' / ' + photos.length;
      return k;
    };
    const aller = (k) => {
      const d = vis.querySelector('.visionneuse__defile');
      d.scrollTo({ left: Math.max(0, Math.min(photos.length - 1, k)) * d.clientWidth, behavior: 'smooth' });
    };
    const fermerVis = (depuisHistorique) => {
      if (!vis) return;
      vis.remove();
      vis = null;
      document.body.classList.remove('fige');
      if (!depuisHistorique && history.state && history.state.visionneuse) history.back();
    };
    const ouvrirVis = (k) => {
      vis = el('div', { class: 'visionneuse', role: 'dialog', 'aria-modal': 'true', 'aria-label': 'Photos de la recette' },
        el('div', { class: 'visionneuse__defile', onscroll: () => compteur() },
          photos.map((p) => el('div', { class: 'visionneuse__page', onclick: (ev) => { if (ev.target === ev.currentTarget) fermerVis(); } },
            el('img', { src: p.src, alt: p.alt || '' })))),
        el('span', { class: 'visionneuse__nb' }),
        el('button', { type: 'button', class: 'fermer visionneuse__fermer', 'aria-label': 'Fermer', onclick: () => fermerVis() }, '×'),
        photos.length > 1 ? el('button', { type: 'button', class: 'visionneuse__fleche visionneuse__fleche--g', 'aria-label': 'Photo précédente', onclick: () => aller(compteur() - 1) }, '‹') : null,
        photos.length > 1 ? el('button', { type: 'button', class: 'visionneuse__fleche visionneuse__fleche--d', 'aria-label': 'Photo suivante', onclick: () => aller(compteur() + 1) }, '›') : null);
      document.body.append(vis);
      document.body.classList.add('fige');
      const d = vis.querySelector('.visionneuse__defile');
      d.scrollLeft = k * d.clientWidth;
      compteur();
      vis.querySelector('.visionneuse__fermer').focus();
      // Le bouton « retour » du téléphone ferme les photos au lieu de quitter la recette
      history.pushState({ visionneuse: true }, '');
    };
    photos.forEach((p, k) => {
      p.classList.add('zoomable');
      p.setAttribute('tabindex', '0');
      p.setAttribute('role', 'button');
      p.setAttribute('aria-label', 'Voir la photo en grand');
      p.addEventListener('click', () => ouvrirVis(k));
      p.addEventListener('keydown', (ev) => { if (ev.key === 'Enter' || ev.key === ' ') { ev.preventDefault(); ouvrirVis(k); } });
    });
    window.addEventListener('popstate', () => fermerVis(true));
    document.addEventListener('keydown', (ev) => {
      if (!vis) return;
      if (ev.key === 'Escape') fermerVis();
      if (ev.key === 'ArrowRight') aller(compteur() + 1);
      if (ev.key === 'ArrowLeft') aller(compteur() - 1);
    });
  }
})();

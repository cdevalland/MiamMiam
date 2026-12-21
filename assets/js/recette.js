// MiamMiam — fiche d'une recette : quantités ajustables, lignes à barrer, étapes à cocher,
// minuteurs, ma note, « je l'ai faite », recette privée, mode cuisine.

(() => {
  const D = JSON.parse(document.getElementById('donnees-recette').textContent);
  const $ = (id) => document.getElementById(id);
  const dire = (t) => window.mmMessage && window.mmMessage(t);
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
  if (base && $('moins')) {
    const pas = base >= 1 && Number.isInteger(base) ? 1 : base;
    $('moins').addEventListener('click', () => { if (n - pas >= pas * 0.999) { n = Math.round((n - pas) * 100) / 100; majQuantites(); } });
    $('plus').addEventListener('click', () => { if (n < 999) { n = Math.round((n + pas) * 100) / 100; majQuantites(); } });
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
  let audio;
  const sonner = () => {
    try {
      audio = audio || new (window.AudioContext || window.webkitAudioContext)();
      [0, 0.35, 0.7].forEach((t) => {
        const o = audio.createOscillator();
        const g = audio.createGain();
        o.frequency.value = 880;
        g.gain.setValueAtTime(0.25, audio.currentTime + t);
        g.gain.exponentialRampToValueAtTime(0.001, audio.currentTime + t + 0.3);
        o.connect(g).connect(audio.destination);
        o.start(audio.currentTime + t);
        o.stop(audio.currentTime + t + 0.3);
      });
    } catch (e) { /* pas de son */ }
    if (navigator.vibrate) navigator.vibrate([300, 150, 300, 150, 300]);
  };
  const rendreMinuteurs = () => {
    const maintenant = Date.now();
    $('minuteurs').classList.toggle('minuteurs--haut', document.body.classList.contains('en-cuisine'));
    $('minuteurs').replaceChildren(...minuteurs.map((m) => {
      const reste = Math.max(0, m.fin - maintenant);
      const fini = reste === 0;
      if (fini && !m.sonne) { m.sonne = true; sauver(); sonner(); dire('Minuteur terminé : ' + m.label); }
      const s = Math.ceil(reste / 1000);
      const h = Math.floor(s / 3600);
      const mm = Math.floor((s % 3600) / 60);
      const ss = s % 60;
      const txt = fini ? 'Terminé !' : (h ? h + ':' + String(mm).padStart(2, '0') : mm) + ':' + String(ss).padStart(2, '0');
      return el('div', { class: 'minuteur' + (fini ? ' minuteur--fini' : ''), role: 'timer' },
        el('img', { src: 'assets/icones/couleur/minuteur.svg', alt: '', width: 20, height: 20 }),
        el('span', { class: 'minuteur__label' }, m.label),
        el('strong', {}, txt),
        el('button', { type: 'button', class: 'minuteur__plus', onclick: () => { m.fin = Math.max(m.fin, Date.now()) + 60000; m.sonne = false; sauver(); rendreMinuteurs(); } }, '+1 min'),
        el('button', { type: 'button', class: 'minuteur__stop', 'aria-label': 'Arrêter ce minuteur', onclick: () => { minuteurs = minuteurs.filter((x) => x !== m); sauver(); rendreMinuteurs(); } }, '×'));
    }));
  };
  const lancer = (minutes, label) => {
    minuteurs.push({ id: Date.now(), label, fin: Date.now() + minutes * 60000, sonne: false });
    sauver();
    rendreMinuteurs();
    dire('Minuteur lancé : ' + minutes + ' min.');
    // Débloque le son sur iPhone (il faut un geste de l'utilisateur)
    try { audio = audio || new (window.AudioContext || window.webkitAudioContext)(); audio.resume(); } catch (e) { /* rien */ }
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
        $('droits').textContent = p ? 'C\'est ta recette. Elle est privée : personne d\'autre ne la voit.' : 'C\'est ta recette, partagée avec la famille.';
        menu.open = false;
        dire(p ? 'Recette privée : toi seul la vois.' : 'La famille voit de nouveau cette recette.');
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
      minutes ? el('button', { type: 'button', class: 'cuisine__minuteur', onclick: () => lancer(minutes, labelEtape(et)) }, 'Lancer le minuteur ' + (minutes < 60 ? minutes + ' min' : Math.floor(minutes / 60) + ' h ' + String(minutes % 60).padStart(2, '0'))) : null,
      el('details', { class: 'cuisine__ingredients' }, el('summary', {}, 'Voir les ingrédients' + (n ? ' (' + portionsTxt(n) + ')' : '')), ingr));
    const pied = el('div', { class: 'cuisine__pied' },
      el('button', { type: 'button', class: 'cuisine__prec', disabled: i === 0, onclick: () => { i = Math.max(0, i - 1); rendreCuisine(); } }, '← Précédente'),
      el('button', { type: 'button', class: 'cuisine__suiv', onclick: () => {
        marquer(et, true);
        if (dernier) { fermerCuisine(); dire('Bon appétit !'); } else { i++; rendreCuisine(); }
      } }, dernier ? 'Terminer' : 'Suivante →'));
    fenetre.querySelector('.cuisine__zone').replaceChildren(corps, pied);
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
})();

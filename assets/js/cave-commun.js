// MiamMiam — ce que la liste de la cave et la fiche d'un vin partagent : « quand le boire », fenêtres, petits outils.

(() => {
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
  const pluriel = (n, mot) => n + ' ' + mot + (n > 1 ? 's' : '');

  // État d'un vin, d'après son stock et les années où le boire. null : années inconnues.
  const ETATS = { 'À boire vite': '#ffdf9e', 'À boire': '#dff3e8', 'À garder': '#dfeefb', 'Épuisé': '#f1ebe7' };
  const etat = (stock, de, a, an) => {
    if (stock <= 0) return 'Épuisé';
    if (de != null && an < de) return 'À garder';
    if (a != null && an >= a - 1) return 'À boire vite';
    return de != null || a != null ? 'À boire' : null;
  };

  // Une bulle à allumer ou éteindre
  const bulle = (nom, on, faire, avant, apres) => el('button', { type: 'button', class: 'bulle' + (on ? ' bulle--on bulle--vin' : ''), 'aria-pressed': String(on), onclick: faire },
    el('span', { class: 'bulle__coche', 'aria-hidden': 'true' }, '✓'), avant, nom, apres);

  // Fenêtres (pop-up) : une seule ouverte à la fois, Échap ou un clic à côté la ferme
  let ouverte = null;
  let avant = null;
  const fermer = () => {
    if (!ouverte) return;
    ouverte.hidden = true;
    ouverte = null;
    document.body.classList.remove('fige');
    if (avant && avant.isConnected) avant.focus();
  };
  const ouvrir = (id) => {
    avant = document.activeElement;
    ouverte = document.getElementById(id);
    ouverte.hidden = false;
    document.body.classList.add('fige');
    ouverte.querySelector('[data-fermer]').focus();
  };
  document.querySelectorAll('.voile').forEach((v) => {
    v.addEventListener('click', (ev) => { if (ev.target === v || ev.target.closest('[data-fermer]')) fermer(); });
  });
  document.addEventListener('keydown', (ev) => { if (ev.key === 'Escape') fermer(); });

  window.mmCave = { el, pluriel, ETATS, etat, bulle, ouvrir, fermer };
})();

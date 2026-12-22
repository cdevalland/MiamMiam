// MiamMiam — photos d'une fiche (recette ou vin) en plein écran, d'un toucher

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

  const photos = Array.from(document.querySelectorAll('.fiche__photos > img, .vin__image > img.photo-pleine, .vin__autres > img'));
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
      vis = el('div', { class: 'visionneuse', role: 'dialog', 'aria-modal': 'true', 'aria-label': 'Photos' },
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

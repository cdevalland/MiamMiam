// MiamMiam — petits comportements communs à toutes les pages

(() => {
  // Message « bientôt » pour les boutons pas encore branchés
  const zone = document.getElementById('message');
  let minuteur;
  // action (facultatif) : { nom, faire } ou { nom, lien }, par exemple « Annuler »
  const afficher = (texte, action) => {
    if (!zone) return;
    zone.textContent = texte;
    if (action) {
      const b = document.createElement(action.lien ? 'a' : 'button');
      b.textContent = action.nom;
      if (action.lien) b.href = action.lien;
      else { b.type = 'button'; b.addEventListener('click', () => { zone.classList.remove('visible'); action.faire(); }); }
      zone.append(b);
    }
    zone.classList.add('visible');
    clearTimeout(minuteur);
    minuteur = setTimeout(() => zone.classList.remove('visible'), action ? 6000 : 2600);
  };
  window.mmMessage = afficher;

  // Appel des petites actions du serveur (api.php), avec le jeton anti-falsification
  window.mmApi = (action, donnees, options) => fetch('api.php?action=' + encodeURIComponent(action), {
    method: 'POST',
    headers: { 'Content-Type': 'application/json', 'X-CSRF': (document.querySelector('meta[name=csrf]') || {}).content || '' },
    body: JSON.stringify(donnees || {}),
    credentials: 'same-origin',
    ...options,
  }).then((r) => r.json().then((j) => { if (!r.ok) throw new Error(j.erreur || 'Erreur'); return j; }));

  document.addEventListener('click', (ev) => {
    const b = ev.target.closest('[data-bientot]');
    if (b) afficher(b.dataset.bientot);
    const c = ev.target.closest('[data-copier]');
    if (c) {
      const copie = navigator.clipboard ? navigator.clipboard.writeText(c.dataset.copier) : Promise.reject();
      copie.then(() => afficher(c.dataset.copie || 'Adresse copiée'), () => afficher('Copie impossible : sélectionne le texte à la main'));
    }
  });

  // PWA : le service worker permet d'installer MiamMiam sur l'écran d'accueil
  if ('serviceWorker' in navigator) {
    window.addEventListener('load', () => {
      navigator.serviceWorker.register('sw.js').catch(() => {});
    });
  }
})();

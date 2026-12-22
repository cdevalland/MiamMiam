// MiamMiam — photo de la page d'où vient la recette (photo-page.php)
// La photo choisie est réduite dans le navigateur, puis envoyée aussitôt.

(() => {
  const form = document.getElementById('form-page');
  const galerie = document.getElementById('page-galerie');
  const appareil = document.getElementById('page-appareil');
  const etat = document.getElementById('page-etat');
  if (!form || !galerie) return;
  const texte = etat.textContent;

  // « Prendre une photo » n'a de sens que sur un téléphone ou une tablette
  const tactile = window.matchMedia && matchMedia('(pointer: coarse)').matches && !matchMedia('(any-pointer: fine)').matches;
  document.getElementById('page-prendre').hidden = !tactile;

  const envoyer = async (fichiers) => {
    if (!fichiers.length) return;
    etat.textContent = 'Envoi de la photo…';
    form.querySelectorAll('.page-choix').forEach((b) => { b.style.pointerEvents = 'none'; b.style.opacity = '.5'; });
    try {
      const dt = new DataTransfer();
      for (const f of fichiers) {
        let r = f;
        try { r = await window.mmReduirePhoto(f); } catch (e) { /* format inconnu du navigateur : envoyée telle quelle */ }
        dt.items.add(r);
      }
      galerie.files = dt.files;
    } catch (e) {
      // Ancien navigateur : la photo part sans être réduite, avec le champ où elle a été choisie
      if (!galerie.files.length) appareil.name = 'photos[]';
    }
    form.submit();
  };
  galerie.addEventListener('change', () => envoyer(Array.from(galerie.files)));
  appareil.addEventListener('change', () => envoyer(Array.from(appareil.files)));

  // Retour en arrière après l'envoi : les boutons doivent remarcher
  window.addEventListener('pageshow', () => {
    etat.textContent = texte;
    form.querySelectorAll('.page-choix').forEach((b) => { b.style.pointerEvents = ''; b.style.opacity = ''; });
  });
})();

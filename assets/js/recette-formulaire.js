// MiamMiam — formulaire d'une recette
// - réduit les photos dans le navigateur avant l'envoi (plus rapide, et le serveur
//   OVH refuse les fichiers trop lourds), et en montre un aperçu ;
// - filtre la liste des recettes liées.

(() => {
  const champ = document.getElementById('champ-photos');
  const zone = document.getElementById('photos');
  const info = document.getElementById('photos-info');
  const MAX = 2000; // côté le plus long, en pixels

  const reduire = async (fichier) => {
    if (!/^image\/(jpeg|png|webp|heic|heif)$/i.test(fichier.type) && !/\.(jpe?g|png|webp|hei[cf])$/i.test(fichier.name)) return fichier;
    const img = await createImageBitmap(fichier, { imageOrientation: 'from-image' });
    const k = Math.min(1, MAX / Math.max(img.width, img.height));
    const c = document.createElement('canvas');
    c.width = Math.round(img.width * k);
    c.height = Math.round(img.height * k);
    c.getContext('2d').drawImage(img, 0, 0, c.width, c.height);
    img.close && img.close();
    const blob = await new Promise((ok) => c.toBlob(ok, 'image/jpeg', 0.88));
    if (!blob || blob.size >= fichier.size) return fichier;
    return new File([blob], fichier.name.replace(/\.[^.]+$/, '') + '.jpg', { type: 'image/jpeg' });
  };

  if (champ && zone && window.DataTransfer && window.createImageBitmap) {
    champ.addEventListener('change', async () => {
      zone.querySelectorAll('.photo--nouvelle').forEach((n) => n.remove());
      const fichiers = Array.from(champ.files || []);
      if (!fichiers.length) { info.hidden = true; return; }
      info.hidden = false;
      info.textContent = 'Préparation des photos…';
      const dt = new DataTransfer();
      for (const [i, f] of fichiers.entries()) {
        let r = f;
        try { r = await reduire(f); } catch (e) { r = f; }
        dt.items.add(r);
        const bloc = document.createElement('div');
        bloc.className = 'photo photo--nouvelle';
        const im = document.createElement('img');
        im.alt = '';
        im.src = URL.createObjectURL(r);
        const lab = document.createElement('label');
        lab.className = 'photo__choix';
        const radio = document.createElement('input');
        radio.type = 'radio';
        radio.name = 'photo_principale';
        radio.value = 'n' + i;
        lab.append(radio, ' Principale');
        bloc.append(im, lab);
        zone.insertBefore(bloc, champ.closest('.photo--ajouter'));
      }
      try { champ.files = dt.files; } catch (e) { /* ancien navigateur : on envoie les originaux */ }
      const n = fichiers.length;
      info.textContent = n + (n > 1 ? ' nouvelles photos seront ajoutées' : ' nouvelle photo sera ajoutée') + ' en enregistrant.';
    });
  }

  // Recettes liées : petite recherche
  const cherche = document.getElementById('cherche-liees');
  if (cherche) {
    const norm = (s) => s.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');
    cherche.addEventListener('input', () => {
      const q = norm(cherche.value.trim());
      document.querySelectorAll('#liste-liees .liee').forEach((l) => {
        l.hidden = q !== '' && !l.dataset.titre.includes(q) && !l.querySelector('input').checked;
      });
    });
    cherche.addEventListener('keydown', (ev) => { if (ev.key === 'Enter') ev.preventDefault(); });
  }

  // Import depuis un lien : la lecture du site peut prendre quelques secondes
  const formImport = document.getElementById('form-import');
  if (formImport) {
    formImport.addEventListener('submit', () => {
      const b = formImport.querySelector('button[type="submit"]');
      b.disabled = true;
      b.textContent = 'Lecture…';
    });
    window.addEventListener('pageshow', () => {
      const b = formImport.querySelector('button[type="submit"]');
      b.disabled = false;
      b.textContent = 'Importer';
    });
  }

  // Éviter de perdre un formulaire rempli en quittant la page par erreur
  const form = document.getElementById('form-recette');
  if (form) {
    let modifie = false;
    form.addEventListener('input', () => { modifie = true; });
    form.addEventListener('submit', () => { modifie = false; });
    window.addEventListener('beforeunload', (ev) => { if (modifie) { ev.preventDefault(); ev.returnValue = ''; } });
  }
})();

// MiamMiam — formulaire d'une recette (les photos et l'alerte de sortie servent aussi au formulaire d'un vin)
// - photos : choisies, collées depuis le presse-papier ou rognées, elles sont réduites
//   dans le navigateur avant l'envoi (plus rapide, et le serveur OVH refuse les fichiers
//   trop lourds), avec un aperçu ;
// - filtre la liste des recettes liées.

(() => {
  const champ = document.getElementById('champ-photos');
  const zone = document.getElementById('photos');
  const info = document.getElementById('photos-info');
  const alerte = document.getElementById('photos-alerte');
  const boutonColler = document.getElementById('coller-photo');
  const MAX = 2000; // côté le plus long, en pixels
  const MAX_PHOTOS = Number(champ && champ.dataset.max) || 10;
  // Téléphone ou tablette : écran tactile sans souris ni pavé tactile
  const tactile = !!(window.matchMedia && matchMedia('(pointer: coarse)').matches && !matchMedia('(any-pointer: fine)').matches);

  const estImage = (f) => /^image\//i.test(f.type) || /\.(jpe?g|png|webp|gif|hei[cf])$/i.test(f.name || '');
  const versFichier = (canvas, nom) => new Promise((ok) => canvas.toBlob(ok, 'image/jpeg', 0.88))
    .then((b) => b && new File([b], nom.replace(/\.[^.]+$/, '') + '.jpg', { type: 'image/jpeg' }));
  // Dessine une image (ou une partie : sx, sy, sw, sh) dans un canvas de 2000 px au plus
  const dessiner = (src, sx = 0, sy = 0, sw = src.width, sh = src.height) => {
    const k = Math.min(1, MAX / Math.max(sw, sh));
    const c = document.createElement('canvas');
    c.width = Math.max(1, Math.round(sw * k));
    c.height = Math.max(1, Math.round(sh * k));
    c.getContext('2d').drawImage(src, sx, sy, sw, sh, 0, 0, c.width, c.height);
    return c;
  };
  const reduire = async (fichier) => {
    if (!/^image\/(jpeg|png|webp|heic|heif)$/i.test(fichier.type) && !/\.(jpe?g|png|webp|hei[cf])$/i.test(fichier.name)) return fichier;
    const img = await createImageBitmap(fichier, { imageOrientation: 'from-image' });
    const c = dessiner(img);
    img.close && img.close();
    const r = await versFichier(c, fichier.name || 'photo');
    return !r || (r.size >= fichier.size && fichier.type === 'image/jpeg') ? fichier : r;
  };

  window.mmReduirePhoto = reduire; // aussi utilisé par photo-page.js

  const alerter = (texte) => { if (alerte) { alerte.textContent = texte; alerte.hidden = !texte; } };

  if (champ && zone && window.DataTransfer && window.createImageBitmap) {
    // Les nouvelles photos sont gardées ici, puis remises dans le champ fichier à chaque changement
    const nouvelles = []; // { fichier, url, remplace: tuile d'une photo existante rognée }
    let principale = null; // la nouvelle photo choisie comme principale, s'il y en a une
    const ajout = champ.closest('.photo--ajouter');
    // Sur téléphone : deux tuiles, « Prendre une photo » (appareil) et « Ajouter une photo » (galerie)
    const appareil = document.getElementById('champ-appareil');
    if (tactile && appareil) {
      document.getElementById('ajouter-titre').textContent = 'Ajouter une photo';
      document.getElementById('ajouter-icone').hidden = false;
      document.getElementById('ajouter-icone-pc').hidden = true;
      appareil.addEventListener('change', () => {
        const pris = Array.from(appareil.files || []);
        appareil.value = '';
        if (pris.length) ajouter(pris, 'appareil');
      });
    }

    const anciennesGardees = () => Array.from(zone.querySelectorAll('.photo:not(.photo--nouvelle):not(.photo--ajouter)'))
      .filter((t) => !t.hidden && !(t.querySelector('[name="photo_suppr[]"]') || {}).checked
        && (!t.querySelector('[name="photo_site_garder"]') || t.querySelector('[name="photo_site_garder"]').checked)).length;

    const bouton = (texte, classe, action) => {
      const b = document.createElement('button');
      b.type = 'button';
      b.className = 'photo__bouton' + (classe ? ' ' + classe : '');
      b.textContent = texte;
      b.addEventListener('click', action);
      return b;
    };

    const afficher = () => {
      zone.querySelectorAll('.photo--nouvelle').forEach((n) => n.remove());
      nouvelles.forEach((n, i) => {
        const bloc = document.createElement('div');
        bloc.className = 'photo photo--nouvelle';
        const im = document.createElement('img');
        im.alt = '';
        im.src = n.url;
        const lab = document.createElement('label');
        lab.className = 'photo__choix';
        const radio = document.createElement('input');
        radio.type = 'radio';
        radio.name = 'photo_principale';
        radio.value = 'n' + i;
        radio.checked = principale === n;
        lab.append(radio, ' Principale');
        const actions = document.createElement('div');
        actions.className = 'photo__actions';
        actions.append(
          bouton('✂️ Rogner', '', () => rogner(n.fichier, n.fichier.name, (f) => remplacer(n, f))),
          bouton('Retirer', 'photo__bouton--retirer', () => retirer(n)));
        bloc.append(im, lab, actions);
        if (n.remplace) {
          const note = document.createElement('span');
          note.className = 'photo__note';
          note.textContent = 'Remplace la photo d\'origine';
          const origine = document.createElement('input');
          origine.type = 'hidden';
          origine.name = 'photo_remplace[' + i + ']';
          origine.value = n.remplace.querySelector('[name="photo_suppr[]"]').value;
          bloc.append(note, origine);
        }
        zone.insertBefore(bloc, ajout);
      });
      const dt = new DataTransfer();
      nouvelles.forEach((n) => dt.items.add(n.fichier));
      try { champ.files = dt.files; } catch (e) { /* ancien navigateur */ }
      const nb = nouvelles.length;
      info.hidden = !nb;
      info.textContent = nb + (nb > 1 ? ' nouvelles photos seront ajoutées' : ' nouvelle photo sera ajoutée') + ' en enregistrant.';
      const plein = anciennesGardees() + nb >= MAX_PHOTOS;
      ajout.hidden = plein;
      if (appareil) appareil.closest('.photo').hidden = plein || !tactile;
      if (boutonColler) boutonColler.hidden = plein || !boutonColler.dataset.possible;
      champ.dispatchEvent(new Event('input', { bubbles: true })); // formulaire modifié
    };

    const ajouter = async (fichiers, origine) => {
      alerter('');
      const images = fichiers.filter(estImage);
      if (!images.length) return false;
      info.hidden = false;
      info.textContent = 'Préparation des photos…';
      let refusees = 0;
      for (const f of images) {
        if (anciennesGardees() + nouvelles.length >= MAX_PHOTOS) { refusees++; continue; }
        let r = f;
        try { r = await reduire(f); } catch (e) { r = f; }
        nouvelles.push({ fichier: r, url: URL.createObjectURL(r), origine });
      }
      afficher();
      if (refusees) alerter('Pas plus de ' + MAX_PHOTOS + ' photos : ' + refusees + (refusees > 1 ? ' photos n\'ont pas été ajoutées.' : ' photo n\'a pas été ajoutée.'));
      return true;
    };

    // Photo trouvée dans un fichier importé (page web enregistrée, document) : ajoutée comme les autres
    const duFichier = document.getElementById('photo-du-fichier');
    if (duFichier) {
      fetch(duFichier.value).then((r) => r.blob())
        .then((b) => ajouter([new File([b], 'photo.' + b.type.split('/')[1], { type: b.type })], 'fichier'))
        .catch(() => { /* tant pis pour la photo */ });
    }

    const retirer = (n) => {
      const i = nouvelles.indexOf(n);
      if (i < 0) return;
      nouvelles.splice(i, 1);
      URL.revokeObjectURL(n.url);
      if (principale === n) {
        principale = null;
        const r = n.remplace && n.remplace.querySelector('[name="photo_principale"]');
        if (r) r.checked = true;
      }
      if (n.remplace) { // on rend la photo d'origine
        n.remplace.hidden = false;
        n.remplace.querySelector('[name="photo_suppr[]"]').checked = false;
      }
      afficher();
    };

    const remplacer = (n, fichier) => {
      URL.revokeObjectURL(n.url);
      n.fichier = fichier;
      n.url = URL.createObjectURL(fichier);
      afficher();
    };

    zone.addEventListener('change', (ev) => {
      if (ev.target.name !== 'photo_principale') return;
      const m = /^n(\d+)$/.exec(ev.target.value);
      principale = m ? nouvelles[+m[1]] : null;
    });

    champ.addEventListener('change', () => {
      const choisis = Array.from(champ.files || []);
      if (choisis.length) ajouter(choisis, 'fichier');
      else afficher();
    });

    // Rogner une photo déjà enregistrée : la version rognée la remplace en enregistrant
    zone.querySelectorAll('.photo img[data-grande]').forEach((im) => {
      const tuile = im.closest('.photo');
      const actions = document.createElement('div');
      actions.className = 'photo__actions';
      actions.append(bouton('✂️ Rogner', '', async () => {
        alerter('');
        let blob;
        try {
          const rep = await fetch(im.dataset.grande, { credentials: 'same-origin' });
          if (!rep.ok) throw new Error();
          blob = await rep.blob();
        } catch (e) {
          alerter('La photo n\'a pas pu être chargée pour la rogner.');
          return;
        }
        rogner(blob, 'photo.jpg', (f) => {
          if (anciennesGardees() + nouvelles.length > MAX_PHOTOS) return;
          const n = { fichier: f, url: URL.createObjectURL(f), remplace: tuile };
          nouvelles.push(n);
          const radio = tuile.querySelector('[name="photo_principale"]');
          if (radio && radio.checked) principale = n;
          tuile.querySelector('[name="photo_suppr[]"]').checked = true;
          tuile.hidden = true;
          afficher();
        });
      }));
      tuile.insertBefore(actions, tuile.querySelector('.photo__choix--suppr'));
    });

    // Coller une photo : bouton (lit le presse-papier) ou Ctrl+V / « Coller » sur la page
    // Coller une photo (ordinateur seulement : sur téléphone, Android refuse de coller une
    // image dans une page web, la tuile y est donc cachée et « Ajouter des photos » suffit).
    // La tuile contient une zone éditable pour Ctrl+V ; un clic lit aussi le presse-papier.
    const PAS_DE_PHOTO = 'Le presse-papier ne contient pas de photo. Copie d\'abord une image (clic droit sur l\'image, puis « Copier l\'image »), et recommence.';
    const collage = document.getElementById('zone-collage');
    const vider = () => { if (collage) collage.replaceChildren(); };
    const fichierDepuisImage = async (img) => {
      try {
        const rep = await fetch(img.src);
        const b = await rep.blob();
        return /^image\//.test(b.type) ? new File([b], 'photo-collee.' + (b.type.split('/')[1] || 'png'), { type: b.type }) : null;
      } catch (e) { return null; }
    };
    if (boutonColler && collage && !tactile) {
      boutonColler.dataset.possible = '1';
      boutonColler.hidden = false;
      const titre = boutonColler.querySelector('.photo__coller-titre');
      collage.addEventListener('focus', () => {
        boutonColler.classList.add('photo--coller-ici');
        titre.textContent = 'Colle ici (Ctrl+V)';
      });
      collage.addEventListener('blur', () => {
        boutonColler.classList.remove('photo--coller-ici');
        titre.textContent = 'Coller une photo';
        vider();
      });
      // Rien d'autre qu'une image n'est gardé : texte tapé effacé, image insérée par le clavier reprise
      collage.addEventListener('input', async () => {
        const imgs = Array.from(collage.querySelectorAll('img'));
        vider();
        if (!imgs.length) return;
        const fichiers = (await Promise.all(imgs.map(fichierDepuisImage))).filter(Boolean);
        if (fichiers.length) { ajouter(fichiers, 'collee'); collage.blur(); } else alerter(PAS_DE_PHOTO);
      });
      collage.addEventListener('keydown', (ev) => {
        if (ev.key === 'Escape' || ev.key === 'Enter') { ev.preventDefault(); collage.blur(); }
      });
      collage.addEventListener('drop', (ev) => {
        const fichiers = Array.from((ev.dataTransfer && ev.dataTransfer.files) || []).filter(estImage);
        ev.preventDefault();
        if (fichiers.length) ajouter(fichiers, 'collee');
      });
      // Toucher la tuile : on essaie aussi de lire le presse-papier directement
      if (navigator.clipboard && navigator.clipboard.read) {
        collage.addEventListener('click', async () => {
          alerter('');
          let elements;
          try {
            elements = await navigator.clipboard.read();
          } catch (e) {
            alerter(e && e.name === 'DataError' ? PAS_DE_PHOTO : 'Le navigateur n\'a pas laissé lire le presse-papier : fais Ctrl+V.');
            return;
          }
          const fichiers = [];
          for (const el of elements) {
            const type = el.types.find((t) => /^image\//i.test(t));
            if (!type) continue;
            try {
              const b = await el.getType(type);
              fichiers.push(new File([b], 'photo-collee.' + (type.split('/')[1] || 'png'), { type }));
            } catch (e) { /* on passe */ }
          }
          if (fichiers.length) { ajouter(fichiers, 'collee'); collage.blur(); } else alerter(PAS_DE_PHOTO);
        });
      }
    }
    document.addEventListener('paste', (ev) => {
      const cible = ev.target;
      const dansLaZone = collage && collage.contains(cible);
      const dansUnChamp = !dansLaZone && cible.closest && cible.closest('input[type="text"], input[type="url"], input[type="search"], input[type="number"], input:not([type]), textarea, [contenteditable]');
      const fichiers = Array.from((ev.clipboardData && ev.clipboardData.files) || []).filter(estImage);
      if (fichiers.length) {
        ev.preventDefault();
        ajouter(fichiers, 'collee');
        if (dansLaZone) collage.blur();
        zone.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
      } else if (dansLaZone) {
        // Une image collée en HTML (<img src=…>) : on la laisse entrer, « input » la reprendra
        const html = ev.clipboardData ? ev.clipboardData.getData('text/html') : '';
        if (/<img\s/i.test(html)) return;
        ev.preventDefault();
        alerter(PAS_DE_PHOTO);
      } else if (!dansUnChamp && !tactile) {
        alerter(PAS_DE_PHOTO);
      }
    });
    afficher();
    info.hidden = true;
  }

  // Fenêtre « Rogner la photo » : rogner(fichier, nom, quandFini(fichierRogne))
  const voile = document.getElementById('rogner');
  const vue = document.getElementById('rogner-vue');
  const cadre = document.getElementById('rogner-zone');
  let rogner = () => {};
  if (voile && vue && cadre) {
    let source = null; // canvas de l'image entière (déjà tournée)
    let r = { x: 0, y: 0, w: 0, h: 0 }; // zone gardée, en pixels de la source
    let format = 0; // largeur / hauteur imposée, 0 = libre
    let nom = 'photo.jpg';
    let fini = null;
    const MIN = 40;

    const echelle = () => vue.clientWidth / source.width;
    const placer = () => {
      const k = echelle();
      Object.assign(cadre.style, { left: r.x * k + 'px', top: r.y * k + 'px', width: r.w * k + 'px', height: r.h * k + 'px' });
    };
    const toute = () => {
      const W = source.width, H = source.height;
      if (!format) r = { x: 0, y: 0, w: W, h: H };
      else {
        let w = W, h = w / format;
        if (h > H) { h = H; w = h * format; }
        r = { x: (W - w) / 2, y: (H - h) / 2, w, h };
      }
      placer();
    };
    const montrer = (canvas) => {
      source = canvas;
      vue.width = canvas.width;
      vue.height = canvas.height;
      vue.getContext('2d').drawImage(canvas, 0, 0);
      requestAnimationFrame(toute);
    };
    const fermer = () => { voile.hidden = true; document.body.style.overflow = ''; fini = null; };

    rogner = async (fichier, n, quandFini) => {
      let img;
      try {
        img = await createImageBitmap(fichier, { imageOrientation: 'from-image' });
      } catch (e) {
        alerter('Cette photo ne peut pas être rognée dans ce navigateur.');
        return;
      }
      nom = n || 'photo.jpg';
      fini = quandFini;
      const c = dessiner(img);
      img.close && img.close();
      voile.hidden = false;
      document.body.style.overflow = 'hidden';
      montrer(c);
    };

    // Glisser le cadre ou un coin
    let geste = null;
    cadre.addEventListener('pointerdown', (ev) => {
      ev.preventDefault();
      cadre.setPointerCapture(ev.pointerId);
      geste = { coin: ev.target.dataset.coin || '', x: ev.clientX, y: ev.clientY, depart: { ...r } };
    });
    cadre.addEventListener('pointermove', (ev) => {
      if (!geste) return;
      const k = echelle();
      const dx = (ev.clientX - geste.x) / k, dy = (ev.clientY - geste.y) / k;
      const d = geste.depart, W = source.width, H = source.height;
      if (!geste.coin) {
        r = { ...d, x: Math.min(Math.max(0, d.x + dx), W - d.w), y: Math.min(Math.max(0, d.y + dy), H - d.h) };
      } else {
        const gauche = geste.coin.includes('w'), haut = geste.coin.includes('n');
        // coin opposé fixe
        const fx = gauche ? d.x + d.w : d.x, fy = haut ? d.y + d.h : d.y;
        let w = gauche ? d.w - dx : d.w + dx;
        let h = haut ? d.h - dy : d.h + dy;
        const wMax = gauche ? fx : W - fx, hMax = haut ? fy : H - fy;
        w = Math.min(Math.max(MIN, w), wMax);
        h = Math.min(Math.max(MIN, h), hMax);
        if (format) {
          if (w / h > format) w = h * format; else h = w / format;
          if (w > wMax) { w = wMax; h = w / format; }
          if (h > hMax) { h = hMax; w = h * format; }
        }
        r = { x: gauche ? fx - w : fx, y: haut ? fy - h : fy, w, h };
      }
      placer();
    });
    const lacher = () => { geste = null; };
    cadre.addEventListener('pointerup', lacher);
    cadre.addEventListener('pointercancel', lacher);
    window.addEventListener('resize', () => { if (!voile.hidden && source) placer(); });

    document.getElementById('rogner-formats').addEventListener('click', (ev) => {
      const b = ev.target.closest('button');
      if (!b || !source) return;
      if (b.hasAttribute('data-tourner')) {
        const c = document.createElement('canvas');
        c.width = source.height;
        c.height = source.width;
        const g = c.getContext('2d');
        g.translate(c.width, 0);
        g.rotate(Math.PI / 2);
        g.drawImage(source, 0, 0);
        montrer(c);
        return;
      }
      format = parseFloat(b.dataset.format) || 0;
      voile.querySelectorAll('[data-format]').forEach((x) => x.classList.toggle('bulle--on', x === b));
      toute();
    });
    document.getElementById('rogner-tout').addEventListener('click', () => { if (source) toute(); });
    voile.querySelectorAll('[data-rogner-fermer]').forEach((b) => b.addEventListener('click', fermer));
    voile.addEventListener('keydown', (ev) => { if (ev.key === 'Escape') fermer(); });
    document.getElementById('rogner-ok').addEventListener('click', async () => {
      if (!source || !fini) return;
      const c = dessiner(source, Math.round(r.x), Math.round(r.y), Math.round(r.w), Math.round(r.h));
      const f = await versFichier(c, nom);
      const suite = fini;
      fermer();
      if (f) suite(f);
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

  // « Importer depuis : un lien, un fichier » : chaque bouton ouvre ou referme son cadre, un seul à la fois
  const choixImport = document.getElementById('choix-import');
  if (choixImport) {
    const boutons = Array.from(choixImport.querySelectorAll('[data-import]'));
    const ouvrir = (id) => boutons.forEach((b) => {
      const ouvert = b.dataset.import === id;
      b.setAttribute('aria-expanded', String(ouvert));
      document.getElementById(b.dataset.import).hidden = !ouvert;
    });
    boutons.forEach((b) => b.addEventListener('click', () => ouvrir(b.getAttribute('aria-expanded') === 'true' ? '' : b.dataset.import)));
    // Dans l'aide du cadre « Un lien » : passer à l'autre cadre
    document.querySelectorAll('.form-import__aide [data-import]').forEach((b) => b.addEventListener('click', () => {
      ouvrir(b.dataset.import);
      choixImport.scrollIntoView({ block: 'center' });
      document.getElementById('champ-fichier').focus({ preventScroll: true });
    }));
  }

  // Import depuis un lien. Un seul bouton : « Coller et importer » lit le presse-papier ;
  // il devient « Importer » dès qu'on tape une adresse à la main. Coller soi-même une
  // adresse dans le champ lance aussi l'import.
  const formImport = document.getElementById('form-import');
  if (formImport) {
    const lien = formImport.querySelector('[name="lien"]');
    const bouton = formImport.querySelector('button[type="submit"]');
    const alerte = document.getElementById('import-alerte');
    const peutLire = !!(navigator.clipboard && navigator.clipboard.readText);
    let coller = peutLire;

    const afficher = () => { bouton.disabled = false; bouton.textContent = coller ? '📋 Coller et importer' : 'Importer'; };
    const alerter = (texte) => { alerte.textContent = texte; alerte.hidden = !texte; };
    // L'adresse web contenue dans un texte (« Regarde : https://… »), ou '' s'il n'y en a pas
    const trouverLien = (texte) => {
      const t = texte.trim();
      const m = t.match(/https?:\/\/[^\s<>"]+/i);
      if (m) return m[0].replace(/[.,;:!?)\]»]+$/, '');
      return /^(?:[a-z0-9-]+\.)+[a-z]{2,}(?:\/\S*)?$/i.test(t) ? t : '';
    };
    const importer = (texte) => {
      const adresse = trouverLien(texte);
      lien.value = adresse || texte.trim().slice(0, 300);
      if (adresse) {
        alerter('');
        formImport.requestSubmit();
      } else {
        alerter(texte.trim() ? 'Ce que tu as copié n\'est pas un lien. Copie l\'adresse de la recette, puis recommence.'
          : 'Le presse-papier ne contient pas de texte. Copie l\'adresse de la recette, puis recommence.');
      }
    };

    bouton.addEventListener('click', async (ev) => {
      // La touche Entrée dans le champ déclenche aussi ce clic : on importe alors ce qui est écrit
      if (!coller || (ev.detail === 0 && document.activeElement === lien && lien.value.trim())) return;
      ev.preventDefault();
      let texte;
      try {
        texte = await navigator.clipboard.readText();
      } catch (e) {
        alerter('Le navigateur n\'a pas laissé lire le presse-papier. Colle l\'adresse toi-même dans le champ : l\'import démarrera tout seul.');
        lien.focus();
        return;
      }
      importer(texte);
    });
    lien.addEventListener('paste', (ev) => {
      const texte = ev.clipboardData ? ev.clipboardData.getData('text') : '';
      if (!trouverLien(texte)) return; // un bout d'adresse, par exemple : on laisse faire
      ev.preventDefault();
      importer(texte);
    });
    lien.addEventListener('input', () => {
      coller = peutLire && !lien.value.trim();
      alerter('');
      afficher();
    });
    formImport.addEventListener('submit', () => {
      bouton.disabled = true;
      bouton.textContent = 'Lecture…';
    });
    window.addEventListener('pageshow', afficher);
    afficher();
  }

  // Import depuis un fichier : il part dès qu'il est choisi. Le serveur ne sait pas lire les
  // PDF : c'est le navigateur qui en sort le texte, avec PDF.js (chargé seulement dans ce cas).
  const formFichier = document.getElementById('form-fichier');
  if (formFichier) {
    const champFichier = document.getElementById('champ-fichier');
    const texteBouton = document.getElementById('fichier-texte');
    const alerteFichier = document.getElementById('fichier-alerte');
    const scripts = new URL('.', document.currentScript.src);
    const dire = (texte) => { alerteFichier.textContent = texte; alerteFichier.hidden = !texte; };
    const pret = () => {
      texteBouton.textContent = 'Choisir un fichier';
      champFichier.disabled = false;
      champFichier.value = '';
      formFichier.querySelectorAll('[data-pdf]').forEach((n) => n.remove());
    };

    // Les morceaux de texte d'une page, remis en lignes d'après leur position
    const lignesPdf = (morceaux) => {
      let t = '';
      let y = null;
      let haut = 0;
      let fin = 0;
      for (const m of morceaux) {
        if (!m.str.trim()) {
          if (m.str && !/\s$/.test(t)) t += ' ';
          continue;
        }
        const h = m.height || haut || 10;
        const ecart = y === null ? 0 : Math.abs(m.transform[5] - y);
        if (ecart > h * 0.6) t = t.replace(/[ \n]+$/, '') + (ecart > Math.max(h, haut) * 1.9 ? '\n\n' : '\n');
        else if (y !== null && m.transform[4] - fin > h * 0.2 && !/\s$/.test(t)) t += ' ';
        t += m.str;
        y = m.transform[5];
        haut = h;
        fin = m.transform[4] + m.width;
      }
      return t;
    };
    const lirePdf = async (fichier) => {
      const pdfjs = await import(new URL('../pdfjs/pdf.min.js', scripts).href);
      pdfjs.GlobalWorkerOptions.workerSrc = new URL('../pdfjs/pdf.worker.min.js', scripts).href;
      const tache = pdfjs.getDocument({ data: await fichier.arrayBuffer(), isEvalSupported: false });
      try {
        const doc = await tache.promise;
        const infos = await doc.getMetadata().catch(() => null);
        let texte = '';
        for (let n = 1; n <= Math.min(doc.numPages, 30); n++) {
          const page = await doc.getPage(n);
          texte += lignesPdf((await page.getTextContent()).items) + '\n';
        }
        return { texte: texte.normalize('NFC'), titre: (infos && infos.info && infos.info.Title) || '' };
      } finally {
        tache.destroy();
      }
    };

    champFichier.addEventListener('change', async () => {
      const f = champFichier.files[0];
      if (!f) return;
      dire('');
      texteBouton.textContent = 'Lecture…';
      try {
        if ((await f.slice(0, 1024).text()).includes('%PDF-')) {
          const { texte, titre } = await lirePdf(f);
          if (texte.replace(/\s/g, '').length < 40) {
            pret();
            dire('Ce PDF ne contient que des images. Pour le faire lire, passe par Claude ou Mistral (Réglages > Connecteur IA).');
            return;
          }
          Object.entries({ texte, nom: f.name, titre_document: titre }).forEach(([nom, valeur]) => {
            const n = document.createElement('textarea'); // garde les retours à la ligne
            n.hidden = true;
            n.name = nom;
            n.value = valeur;
            n.dataset.pdf = '1';
            formFichier.append(n);
          });
          champFichier.disabled = true; // le PDF lui-même n'est pas envoyé
        } else if (f.size > Number(champFichier.dataset.max)) {
          pret();
          dire('Ce fichier est trop lourd (25 Mo au plus).');
          return;
        }
      } catch (e) {
        pret();
        dire(e && e.name === 'PasswordException' ? 'Ce PDF est protégé par un mot de passe.' : 'Ce fichier n\'a pas pu être lu.');
        return;
      }
      formFichier.requestSubmit();
    });
    window.addEventListener('pageshow', pret);
  }

  // Éviter de perdre un formulaire rempli en quittant la page par erreur
  const form = document.querySelector('.form-recette');
  if (form) {
    let modifie = false;
    form.addEventListener('input', () => { modifie = true; });
    form.addEventListener('submit', () => { modifie = false; });
    window.addEventListener('beforeunload', (ev) => { if (modifie) { ev.preventDefault(); ev.returnValue = ''; } });
  }
})();

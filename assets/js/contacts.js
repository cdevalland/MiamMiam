// MiamMiam — contacts de la cave : la liste (contacts.php) et la fiche (contact.php), avec leurs pop-up communs.

(() => {
  const { el, pluriel, bulle, ouvrir, fermer } = window.mmCave;
  const D = JSON.parse(document.getElementById('donnees-contacts').textContent);
  const $ = (id) => document.getElementById(id);
  const norm = (s) => String(s).toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');
  const icone = (type, taille) => el('img', { src: 'assets/icones/couleur/' + (D.types[type] || D.sansType).icone + '.svg', alt: '', width: taille, height: taille });
  const fiche = (id, suite) => { location.href = 'contact.php?id=' + id + (suite || ''); };

  // Envoie un formulaire : bouton bloqué pendant l'envoi, erreur du serveur affichée dans la fenêtre
  const envoyer = (form, action, donnees, fini) => {
    const bouton = form.querySelector('[type=submit]');
    const erreur = form.querySelector('[data-erreur]');
    bouton.disabled = true;
    erreur.hidden = true;
    window.mmApi(action, donnees).then(fini, (e) => {
      erreur.textContent = e.message;
      erreur.hidden = false;
      erreur.scrollIntoView({ block: 'nearest' });
      bouton.disabled = false;
    });
  };
  const preparer = (form) => {
    form.querySelector('[data-erreur]').hidden = true;
    form.querySelector('[type=submit]').disabled = false;
  };

  /* ---------- Créer ou modifier ---------- */

  const formContact = $('form-contact');
  let contact = null; // celui qu'on modifie, ou un nouveau
  let type = '';
  const rendreTypes = () => $('types').replaceChildren(...Object.entries(D.types).map(([k, t]) => bulle(t.nom, type === k, () => { type = type === k ? '' : k; rendreTypes(); }, icone(k, 22))));
  const modifier = (c) => {
    contact = c;
    type = c.type || '';
    $('contact-titre').textContent = c.id ? 'Modifier le contact' : 'Nouveau contact';
    for (const x of formContact.querySelectorAll('[name]')) x.value = c[x.name] || '';
    $('contact-plus').hidden = !c.id;
    $('reunir-avec').hidden = D.contacts.length < 2;
    rendreTypes();
    preparer(formContact);
    ouvrir('contact');
  };
  formContact.addEventListener('submit', (ev) => {
    ev.preventDefault();
    const champs = Object.fromEntries([...formContact.querySelectorAll('[name]')].map((x) => [x.name, x.value]));
    envoyer(formContact, 'cave-contact', { quoi: 'enregistrer', id: contact.id || 0, type, ...champs }, (r) => fiche(r.id, '&enregistre'));
  });
  $('contact-oter').addEventListener('click', () => envoyer(formContact, 'cave-contact', { quoi: 'supprimer', id: contact.id }, () => { location.href = 'contacts.php?supprime'; }));

  /* ---------- Réunir deux contacts ---------- */

  const formReunir = $('form-reunir');
  let a = null;
  let b = null;
  let garde = null;
  const rendreReunir = () => {
    $('reunir-choix').hidden = !!b;
    $('reunir-noms').hidden = !b;
    formReunir.querySelector('.fenetre__pied').hidden = !b;
    if (!b) {
      $('reunir-question').textContent = 'Avec quel contact réunir « ' + a.nom + ' » ?';
      $('reunir-autres').replaceChildren(...D.contacts.filter((c) => c.id !== a.id).sort((x, y) => x.nom.localeCompare(y.nom, 'fr'))
        .map((c) => el('button', { type: 'button', class: 'bulle', onclick: () => { b = c; rendreReunir(); } }, c.nom)));
      return;
    }
    $('reunir-deux').replaceChildren(...[a, b].map((c) => bulle(c.nom, garde === c.id, () => { garde = c.id; rendreReunir(); })));
    $('reunir-effet').textContent = 'Il restera un seul contact, avec ' + (a.nb + b.nb ? pluriel(a.nb + b.nb, 'bouteille') + (a.nb + b.nb > 1 ? ' achetées.' : ' achetée.') : 'les coordonnées des deux.');
  };
  const reunir = (x, y) => {
    fermer();
    a = D.contacts.find((c) => c.id === x);
    b = y ? D.contacts.find((c) => c.id === y) : null;
    garde = a.id;
    rendreReunir();
    preparer(formReunir);
    ouvrir('reunir');
  };
  formReunir.addEventListener('submit', (ev) => {
    ev.preventDefault();
    if (b) envoyer(formReunir, 'cave-contact', { quoi: 'reunir', id: garde, autre: garde === a.id ? b.id : a.id }, () => fiche(garde, '&reuni'));
  });
  $('reunir-avec').addEventListener('click', () => reunir(contact.id));

  /* ---------- La liste ---------- */

  if ($('liste')) {
    const MOIS = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
    const mois = (j) => MOIS[Number(j.slice(5, 7)) - 1] + ' ' + j.slice(0, 4);
    let types = [];
    for (const c of D.contacts) c.cherche = norm([c.nom, c.ville, (D.types[c.type] || D.sansType).nom, c.mots].join(' '));

    const carte = (c) => el('a', { class: 'contact-carte', href: 'contact.php?id=' + c.id },
      el('span', { class: 'contact__icone', style: 'background:' + (D.types[c.type] || D.sansType).fond }, icone(c.type, 40)),
      el('span', { class: 'contact-carte__nom' }, el('strong', {}, c.nom), el('span', { class: 'petit' }, [(D.types[c.type] || D.sansType).nom, c.ville].filter(Boolean).join(' · '))),
      el('span', { class: 'contact-carte__achats' }, el('strong', {}, c.nb ? pluriel(c.nb, 'bouteille') : 'Pas d\'achat'), c.dernier && el('span', { class: 'petit' }, mois(c.dernier))));

    const rendre = () => {
      const mots = norm($('recherche').value).split(/\s+/).filter(Boolean);
      const vus = D.contacts.filter((c) => (!types.length || types.includes(c.type)) && mots.every((m) => c.cherche.includes(m)));
      const presents = Object.entries(D.types).map(([k, t]) => [k, t.nom, D.contacts.filter((c) => c.type === k).length]).filter(([k, , n]) => n || types.includes(k));
      $('filtres').hidden = presents.length < 2;
      $('filtres').replaceChildren(...presents.map(([k, nom, n]) => bulle(nom, types.includes(k), () => { types = types.includes(k) ? types.filter((x) => x !== k) : [...types, k]; rendre(); },
        icone(k, 22), el('span', { class: 'petit' }, '(' + n + ')'))));
      $('resume').textContent = pluriel(vus.length, 'contact');
      $('liste').replaceChildren(...vus.map(carte));
      $('vide').hidden = vus.length > 0;
      $('vide-titre').textContent = D.contacts.length ? 'Aucun contact ne correspond' : 'Pas encore de contact';
      $('vide-texte').textContent = D.contacts.length ? 'Essaie un autre mot, ou éteins une bulle.' : 'Ils se créent tout seuls quand tu remplis « Acheté chez » en ajoutant des bouteilles.';
    };
    $('recherche').addEventListener('input', rendre);
    $('nouveau').addEventListener('click', () => modifier({}));

    if (D.semblables) {
      const [x, y] = D.semblables.map((id) => D.contacts.find((c) => c.id === id));
      $('semblables').hidden = false;
      $('semblables-noms').textContent = '« ' + x.nom + ' » et « ' + y.nom + ' » se ressemblent.';
      $('semblables-oui').addEventListener('click', () => reunir(x.id, y.id));
      $('semblables-non').addEventListener('click', () => window.mmApi('cave-contact', { quoi: 'differents', id: x.id, autre: y.id })
        .then(() => location.reload(), (e) => window.mmMessage('Pas enregistré : ' + e.message)));
    }
    rendre();
  }

  /* ---------- La fiche ---------- */

  if (D.contact) {
    // L'annonce (« Contact enregistré ») ne doit pas revenir si on recharge la page
    if (/&/.test(location.search)) history.replaceState(null, '', 'contact.php?id=' + D.contact.id);
    $('modifier').addEventListener('click', () => modifier(D.contact));
    if ($('completer')) $('completer').addEventListener('click', () => modifier(D.contact));

    const form = $('form-rachat');
    let vin = null;
    let n = 1;
    const compter = (pas) => {
      n = Math.max(1, Math.min(999, n + pas));
      form.querySelector('[data-nombre]').textContent = n;
      form.querySelector('[data-pas="-1"]').disabled = n <= 1;
      form.querySelector('[type=submit]').textContent = 'Ajouter ' + pluriel(n, 'bouteille');
      lienMillesime();
    };
    const lienMillesime = () => {
      $('rachat-millesime').href = 'vin-modifier.php?' + new URLSearchParams({ copie: vin.id, chez: D.contact.nom, prix: form.elements.prix.value });
    };
    form.querySelectorAll('[data-pas]').forEach((x) => x.addEventListener('click', () => compter(Number(x.dataset.pas))));
    form.elements.prix.addEventListener('input', lienMillesime);
    document.querySelectorAll('[data-racheter]').forEach((x) => x.addEventListener('click', () => {
      vin = JSON.parse(x.dataset.racheter);
      n = vin.nombre;
      $('rachat-vin').textContent = vin.nom;
      $('rachat-detail').textContent = vin.detail;
      form.elements.prix.value = vin.prix;
      form.elements.jour.value = D.jour;
      $('rachat-prix').hidden = !vin.prix;
      $('rachat-millesime').hidden = !vin.mil;
      preparer(form);
      compter(0);
      ouvrir('rachat');
    }));
    form.addEventListener('submit', (ev) => {
      ev.preventDefault();
      envoyer(form, 'cave-mouvement', { id: vin.id, sens: 'entree', nombre: n, prix: form.elements.prix.value, jour: form.elements.jour.value, vendeur: D.contact.nom },
        () => fiche(D.contact.id, '&achat=' + n + '&vin=' + vin.id));
    });
  }
})();

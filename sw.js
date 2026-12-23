// MiamMiam — service worker (PWA)
// Pages : réseau d'abord, copie locale si hors ligne.
// Fichiers fixes (styles, police, icônes) : copie locale d'abord.
// Changer VERSION à chaque modification de ces fichiers.

const VERSION = 'miammiam-0.20.0';
const FICHIERS = [
  './',
  'assets/css/miammiam.css?v=0.20.0',
  'assets/js/miammiam.js?v=0.20.0',
  'assets/fonts/fredoka-latin.woff2',
  'assets/icones/3d/cuisinier.webp',
  'assets/icones/3d/recettes.webp',
  'assets/icones/3d/courses.webp',
  'assets/icones/3d/cave.webp',
  'assets/icones/3d/congelateur.webp',
  'assets/icones/3d/garde-manger.webp',
  'assets/icones/3d/planification.webp',
  'assets/icones/couleur/engrenage.svg',
  'assets/icones/couleur/cle.svg',
  'assets/icones/couleur/personne.svg',
  // Page Courses : elle doit marcher sans réseau, au magasin
  'assets/js/courses-commun.js?v=0.20.0',
  'assets/js/courses.js?v=0.20.0',
  'assets/js/planning.js?v=0.20.0',
  'assets/icones/couleur/assiette.svg',
  'assets/icones/couleur/etoile.svg',
  'assets/icones/couleur/marche-arret.svg',
  'assets/icones/couleur/loupe.svg',
  'assets/icones/couleur/imprimante.svg',
  'assets/icones/couleur/poubelle.svg',
  'assets/icones/couleur/foyer.svg',
  'assets/icones/couleur/rayon-legumes.svg',
  'assets/icones/couleur/rayon-viande.svg',
  'assets/icones/couleur/rayon-poisson.svg',
  'assets/icones/couleur/rayon-cremerie.svg',
  'assets/icones/couleur/rayon-pain.svg',
  'assets/icones/couleur/rayon-conserve.svg',
  'assets/icones/couleur/rayon-epicerie.svg',
  'assets/icones/couleur/rayon-sucre.svg',
  'assets/icones/couleur/rayon-boisson.svg',
  'assets/icones/couleur/rayon-surgele.svg',
  'assets/icones/couleur/rayon-maison.svg',
  'assets/icones/couleur/rayon-autre.svg',
  'assets/icones/couleur/liste-panier.svg',
  'assets/icones/couleur/liste-tente.svg',
  'assets/icones/couleur/liste-sapin.svg',
  'assets/icones/couleur/liste-gateau.svg',
];

self.addEventListener('install', (ev) => {
  ev.waitUntil(caches.open(VERSION).then((c) => c.addAll(FICHIERS)).then(() => self.skipWaiting()));
});

self.addEventListener('activate', (ev) => {
  ev.waitUntil(
    caches.keys()
      .then((cles) => Promise.all(cles.filter((k) => k.startsWith('miammiam-') && k !== VERSION).map((k) => caches.delete(k))))
      .then(() => self.clients.claim())
  );
});

self.addEventListener('fetch', (ev) => {
  const req = ev.request;
  if (req.method !== 'GET' || new URL(req.url).origin !== self.location.origin) return;

  // Autorisation du connecteur IA : toujours le serveur, jamais de copie locale
  if (new URL(req.url).pathname.endsWith('/autoriser.php')) return;

  if (req.mode === 'navigate') {
    const reseau = fetch(req).then((rep) => {
      // On ne garde ni les erreurs ni les renvois vers la page de connexion
      if (rep.ok && !rep.redirected) {
        const copie = rep.clone();
        ev.waitUntil(caches.open(VERSION).then((c) => c.put(req, copie)));
      }
      return rep;
    });
    const secours = () => caches.match(req).then((r) => r || caches.match('./'));
    if (new URL(req.url).pathname.endsWith('/courses.php')) {
      // Au magasin, le réseau peut être très lent : après 3 secondes, on montre la copie locale,
      // que la page met ensuite à jour elle-même.
      const lent = new Promise((ok) => setTimeout(ok, 3000)).then(() => caches.match(req)).then((r) => r || reseau);
      ev.respondWith(Promise.race([reseau, lent]).catch(secours));
    } else {
      ev.respondWith(reseau.catch(secours));
    }
    return;
  }

  if (new URL(req.url).pathname.includes('/assets/')) {
    ev.respondWith(caches.match(req).then((r) => r || fetch(req)));
  }
});

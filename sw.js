// MiamMiam — service worker (PWA)
// Pages : réseau d'abord, copie locale si hors ligne.
// Fichiers fixes (styles, police, icônes) : copie locale d'abord.
// Changer VERSION à chaque modification de ces fichiers.

const VERSION = 'miammiam-0.7.0';
const FICHIERS = [
  './',
  'assets/css/miammiam.css?v=0.7.0',
  'assets/js/miammiam.js?v=0.7.0',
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

  // Autorisation du connecteur Claude : toujours le serveur, jamais de copie locale
  if (new URL(req.url).pathname.endsWith('/autoriser.php')) return;

  if (req.mode === 'navigate') {
    ev.respondWith(
      fetch(req)
        .then((rep) => {
          const copie = rep.clone();
          caches.open(VERSION).then((c) => c.put(req, copie));
          return rep;
        })
        .catch(() => caches.match(req).then((r) => r || caches.match('./')))
    );
    return;
  }

  if (new URL(req.url).pathname.includes('/assets/')) {
    ev.respondWith(caches.match(req).then((r) => r || fetch(req)));
  }
});

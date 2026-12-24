// MiamMiam — la carte détaillée de la cave, vue de près : OpenStreetMap servi par OpenFreeMap, dessiné par MapLibre
// aux couleurs et avec la police de MiamMiam, avec le relief de Terrain Tiles. Aucune de ces adresses ne reçoit les vins.

window.mmDetail = async (boite, depart, pret, panne) => {
  // MapLibre écrit les noms avec les polices de la page : Fredoka doit être là avant
  await Promise.all([document.fonts.load('500 48px Fredoka', 'aé'), document.fonts.load('500 48px Fredoka', 'ő'), document.fonts.load('600 48px Fredoka', 'a')]);

  const police = (graisse) => ['Fredoka ' + graisse, 'Fredoka']; // « Medium » ou « SemiBold » donne la graisse
  const nom = ['coalesce', ['get', 'name:fr'], ['get', 'name:latin'], ['get', 'name']];
  const selon = (...paliers) => ['interpolate', ['exponential', 1.5], ['zoom'], ...paliers];
  const classe = (...c) => ['in', ['get', 'class'], ['literal', c]];
  const osm = (id, type, couche, plus) => ({ id, type, source: 'osm', 'source-layer': couche, ...plus });
  const trait = (id, couche, filtre, couleur, largeur, plus = {}) => osm(id, 'line', couche, {
    filter: filtre, layout: { 'line-cap': plus.pointilles ? 'butt' : 'round', 'line-join': 'round' },
    paint: { 'line-color': couleur, 'line-width': largeur, ...(plus.pointilles ? { 'line-dasharray': plus.pointilles } : {}) }, minzoom: plus.des || 0,
  });
  const ecrit = (id, couche, filtre, taille, couleur, plus = {}) => osm(id, 'symbol', couche, {
    filter: filtre, minzoom: plus.des || 0, maxzoom: plus.jusqu || 24,
    layout: { 'text-field': nom, 'text-font': police(plus.graisse || 'Medium'), 'text-size': taille, 'text-max-width': 8, 'text-padding': 4, 'symbol-sort-key': ['coalesce', ['get', 'rank'], 99], ...plus.pose },
    paint: { 'text-color': couleur, 'text-halo-color': plus.halo || '#fffaf0', 'text-halo-width': 1.6 },
  });
  // Un nom que cacherait une pastille s'écrit à côté
  const eviter = { 'text-variable-anchor': ['center', 'left', 'right', 'top', 'bottom'], 'text-radial-offset': 1.9, 'text-justify': 'auto' };
  const rien = { type: 'FeatureCollection', features: [] };
  const tunnel = ['!=', ['get', 'brunnel'], 'tunnel'];
  const grandes = classe('motorway', 'trunk');
  const moyennes = classe('primary', 'secondary');
  const petites = classe('tertiary', 'minor');

  const carte = new window.maplibregl.Map({
    container: boite,
    interactive: false, // les gestes et le zoom sont ceux de cave-carte.js
    attributionControl: false, // les sources sont écrites sur la carte par cave-carte.php
    fadeDuration: 150,
    pixelRatio: Math.min(window.devicePixelRatio || 1, 2),
    ...depart,
    style: {
      version: 8,
      sources: {
        osm: { type: 'vector', url: 'https://tiles.openfreemap.org/planet' },
        // Images de 256 points demandées comme si elles en faisaient 512 : quatre fois moins de données
        relief: { type: 'raster-dem', tiles: ['https://s3.amazonaws.com/elevation-tiles-prod/terrarium/{z}/{x}/{y}.png'], encoding: 'terrarium', tileSize: 512, maxzoom: 11 },
        pastilles: { type: 'geojson', data: rien },
      },
      layers: [
        // Mêmes couleurs que assets/relief.webp
        { id: 'altitude', type: 'color-relief', source: 'relief', paint: { 'color-relief-color': ['interpolate', ['linear'], ['elevation'], 0, '#e0ecc8', 150, '#e7eecb', 400, '#f3eecd', 800, '#f3e0ba', 1400, '#e8ceac', 2200, '#e9ddd0', 3000, '#fcfaf8'] } },
        osm('foret', 'fill', 'landcover', { filter: classe('wood'), paint: { 'fill-color': '#8fca86', 'fill-opacity': 0.55, 'fill-antialias': false } }),
        osm('ville', 'fill', 'landuse', { filter: classe('residential', 'suburb', 'quarter', 'neighbourhood', 'commercial', 'industrial', 'retail'), paint: { 'fill-color': '#f7c9a6', 'fill-opacity': 0.6, 'fill-antialias': false } }),
        osm('vignes', 'fill', 'landcover', { filter: ['==', ['get', 'subclass'], 'vineyard'], paint: { 'fill-color': '#b565b4', 'fill-opacity': 0.5 } }),
        { id: 'ombres', type: 'hillshade', source: 'relief', paint: { 'hillshade-exaggeration': ['interpolate', ['linear'], ['zoom'], 7, 0.45, 12, 0.3], 'hillshade-shadow-color': '#5c4a58', 'hillshade-highlight-color': '#ffffff', 'hillshade-accent-color': '#5c4a58' } },
        osm('eau', 'fill', 'water', { filter: tunnel, paint: { 'fill-color': '#a9dbf0' } }),
        trait('ruisseaux', 'waterway', ['all', tunnel, ['!', classe('river', 'canal')]], '#8ccbe6', selon(12, 0.6, 16, 3), { des: 12 }),
        trait('rivieres', 'waterway', ['all', tunnel, classe('river', 'canal')], '#8ccbe6', selon(7, 1, 12, 2.5, 16, 7)),
        osm('batiments', 'fill', 'building', { minzoom: 13.5, paint: { 'fill-color': '#e3b08c', 'fill-opacity': 0.8 } }),
        trait('chemins', 'transportation', classe('path', 'track', 'service'), '#c9a57f', selon(13, 0.5, 16, 2), { des: 13, pointilles: [3, 2] }),
        trait('train', 'transportation', classe('rail'), '#9b8f98', selon(9, 0.6, 15, 2), { des: 9, pointilles: [4, 2] }),
        trait('petites-bord', 'transportation', petites, '#d8bea6', selon(11, 1, 14, 5, 17, 16), { des: 12 }),
        trait('moyennes-bord', 'transportation', moyennes, '#dfa24d', selon(8, 1, 12, 4, 17, 20), { des: 8 }),
        trait('grandes-bord', 'transportation', grandes, '#d9643f', selon(6, 0.9, 7, 1.6, 12, 6, 17, 26)),
        trait('petites', 'transportation', petites, '#ffffff', selon(11, 0.5, 14, 3.5, 17, 13), { des: 11 }),
        trait('moyennes', 'transportation', moyennes, '#ffe29a', selon(8, 0.5, 12, 2.6, 17, 17), { des: 9 }),
        trait('grandes', 'transportation', grandes, '#ffb27a', selon(7, 0.6, 12, 4, 17, 22), { des: 8 }),
        trait('pays', 'boundary', ['all', ['==', ['get', 'admin_level'], 2], ['!=', ['get', 'maritime'], 1]], '#d9643f', selon(7, 2, 12, 4), { pointilles: [4, 2] }),
        ecrit('nom-rue', 'transportation_name', classe('primary', 'secondary', 'tertiary', 'minor'), 13, '#6b574b', { des: 14, pose: { 'symbol-placement': 'line', 'text-max-width': 99 } }),
        ecrit('nom-riviere', 'waterway', classe('river', 'canal'), 14, '#2b7ba3', { des: 9, halo: '#e6f5fb', pose: { 'symbol-placement': 'line', 'text-max-width': 99 } }),
        ecrit('nom-lac', 'water_name', true, 14, '#2b7ba3', { des: 8, halo: '#e6f5fb' }),
        ecrit('sommet', 'mountain_peak', classe('peak', 'volcano'), 13, '#7a4a2b', { des: 10, pose: { 'text-field': ['format', '▲ ', { 'font-scale': 0.7 }, nom, {}, ['case', ['has', 'ele'], ['concat', '\n', ['to-string', ['get', 'ele']], ' m'], ''], { 'font-scale': 0.85 }] } }),
        ecrit('hameau', 'place', classe('hamlet', 'suburb', 'quarter', 'neighbourhood', 'isolated_dwelling'), selon(11, 13, 15, 16), '#6b574b', { des: 11.5, pose: eviter }),
        ecrit('village', 'place', classe('village'), selon(8, 13, 14, 19), '#4a372d', { des: 8, pose: eviter }),
        ecrit('bourg', 'place', classe('town'), selon(7, 14, 14, 23), '#3b2a22', { des: 6, pose: eviter }),
        ecrit('grande-ville', 'place', classe('city'), selon(7, 17, 13, 27), '#2a1d17', { graisse: 'SemiBold', jusqu: 14, pose: eviter }),
        // Rien à voir : elles réservent la place des pastilles, que dessine cave-carte.js
        { id: 'pastilles', type: 'symbol', source: 'pastilles', layout: { 'icon-image': 'place', 'icon-allow-overlap': true } },
      ],
    },
  });

  carte.addImage('place', { width: 46, height: 46, data: new Uint8Array(46 * 46 * 4) });

  let vivante = true;
  let dernieres = '';
  let ratees = 0; // d'affilée
  const abandon = () => { if (vivante) panne(); };
  const delai = setTimeout(abandon, 20000);
  carte.once('idle', () => { if (vivante) pret(); });
  carte.on('error', (ev) => {
    // Une image de relief peut manquer. Sans les données d'OpenStreetMap, en revanche, on revient au fond de MiamMiam.
    if (ev.sourceId === 'relief') return;
    ratees++;
    if (!ev.sourceId || !ev.tile || ratees >= 3) abandon();
  });
  carte.on('data', (ev) => { if (ev.sourceId === 'osm' && ev.tile) { ratees = 0; clearTimeout(delai); } });
  carte.on('webglcontextlost', abandon);

  return {
    placer(ou, points) {
      const cle = JSON.stringify(points);
      if (cle !== dernieres && carte.getSource('pastilles')) {
        dernieres = cle;
        carte.getSource('pastilles').setData({ type: 'FeatureCollection', features: points.map((p) => ({ type: 'Feature', properties: {}, geometry: { type: 'Point', coordinates: p } })) });
      }
      carte.jumpTo(ou);
      carte.redraw(); // tout de suite, pour que les pastilles ne glissent pas sur la carte
    },
    enlever() { vivante = false; clearTimeout(delai); carte.remove(); },
  };
};

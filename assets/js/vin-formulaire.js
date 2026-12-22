// MiamMiam — formulaire d'un vin : une appellation connue remplit la région et le pays.
// (Les photos sont gérées par recette-formulaire.js.)

(() => {
  const form = document.getElementById('form-vin');
  const norm = (s) => s.trim().toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');
  const connues = new Map(Object.entries(JSON.parse(document.getElementById('regions-connues').textContent)).map(([a, r]) => [norm(a), r]));
  const { appellation, region, pays } = form.elements;
  let remplie = ''; // région mise par nous : on peut la changer, jamais celle que la personne a tapée

  appellation.addEventListener('input', () => {
    const r = connues.get(norm(appellation.value));
    if (!r || (region.value.trim() && region.value !== remplie)) return;
    [region.value, pays.value] = r;
    remplie = region.value;
  });
})();

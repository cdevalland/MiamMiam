// MiamMiam — restaurer une sauvegarde (sauvegarde.php)
// Le fichier part par morceaux, le serveur dit ce qu'il contient, puis on confirme.

(() => {
  const zone = document.getElementById('restaurer');
  if (!zone) return;
  const MORCEAU = 1.5 * 1024 * 1024;
  const fichier = document.getElementById('restaurer-fichier');
  const etat = document.getElementById('restaurer-etat');
  const resume = document.getElementById('restaurer-resume');
  const boutons = zone.querySelectorAll('button, input');

  const dire = (texte, genre = 'test') => {
    etat.textContent = texte;
    etat.className = 'encadre encadre--' + genre;
    etat.hidden = !texte;
  };
  const occupe = (oui) => {
    boutons.forEach((b) => { b.disabled = oui; });
    window.onbeforeunload = oui ? () => true : null;
  };
  const appel = async (action, champs = {}) => {
    const corps = new FormData();
    corps.append('csrf', document.querySelector('meta[name=csrf]').content);
    corps.append('action', action);
    Object.entries(champs).forEach(([k, v]) => corps.append(k, v));
    const rep = await fetch('sauvegarde.php', { method: 'POST', body: corps, credentials: 'same-origin' });
    let j;
    try { j = await rep.json(); } catch (e) { throw new Error('Le serveur n\'a pas répondu comme prévu. Recharge la page, puis recommence.'); }
    if (!rep.ok) throw new Error(j.erreur);
    return j;
  };
  const essayer = async (faire) => {
    occupe(true);
    try {
      await faire();
    } catch (e) {
      dire(e instanceof TypeError ? 'Le réseau a été coupé. Merci de recommencer.' : e.message, 'erreur');
    }
    occupe(false);
  };
  const fini = ({ connecte }) => {
    window.onbeforeunload = null;
    location.replace(connecte ? 'sauvegarde.php?restauree' : 'connexion.php');
  };

  fichier.addEventListener('change', () => {
    const f = fichier.files[0];
    resume.hidden = true;
    dire('');
    if (!f) return;
    essayer(async () => {
      for (let p = 0; p < f.size || p === 0; p += MORCEAU) {
        dire('Envoi du fichier : ' + Math.floor((p / f.size) * 100 || 0) + ' %');
        await appel('envoyer', { position: p, morceau: f.slice(p, p + MORCEAU) });
      }
      dire('Lecture de la sauvegarde…');
      const r = await appel('resume');
      document.getElementById('restaurer-le').textContent = r.le;
      document.getElementById('restaurer-photos').textContent = r.photos
        ? 'Les photos absentes du serveur seront remises (' + r.photos + ' dans la sauvegarde).'
        : 'Cette sauvegarde ne contient pas de photos : celles du serveur restent en place.';
      document.getElementById('restaurer-contenu').replaceChildren(...r.contenu.map((c) => {
        const tr = document.createElement('tr');
        [c.nom, c.actuel, c.sauvegarde].forEach((t, i) => {
          const cellule = document.createElement(i ? 'td' : 'th');
          if (!i) cellule.scope = 'row';
          cellule.textContent = t;
          tr.append(cellule);
        });
        return tr;
      }));
      dire('');
      resume.hidden = false;
      resume.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }).then(() => { fichier.value = ''; });
  });

  document.getElementById('restaurer-oui').addEventListener('click', () => essayer(async () => {
    for (let n = 0, total = 1; n < total;) {
      dire('Remise en place des photos : ' + n + (n ? ' sur ' + total : '') + '…');
      const r = await appel('photos', { depuis: n });
      total = r.total;
      n = r.suivante;
    }
    dire('Remplacement de la base… Ne ferme pas la page.');
    fini(await appel('base'));
  }));
  document.getElementById('restaurer-non').addEventListener('click', () => { resume.hidden = true; });

  const retour = document.getElementById('restaurer-annuler');
  if (retour) {
    retour.addEventListener('click', () => essayer(async () => {
      dire('Retour à la base d\'avant… Ne ferme pas la page.');
      fini(await appel('annuler'));
    }));
  }
})();

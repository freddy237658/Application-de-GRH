// Formulaire « Demander une démonstration » : envoi à l'API, erreurs affichées sous chaque champ.
const formulaire = document.querySelector<HTMLFormElement>('#demande');
const merci = document.querySelector<HTMLElement>('#demande-envoyee');

if (formulaire && merci) {
  const envoyer = formulaire.querySelector<HTMLButtonElement>('[type=submit]')!;
  const alerte = formulaire.querySelector<HTMLElement>('[data-alerte]')!;
  const champs = [...formulaire.querySelectorAll<HTMLInputElement>('input, select, textarea')];

  const signaler = (champ: HTMLInputElement, message: string) => {
    const zone = document.getElementById(`erreur-${champ.name}`);
    if (!zone) return;
    zone.textContent = message;
    zone.hidden = message === '';
    if (message) champ.setAttribute('aria-invalid', 'true');
    else champ.removeAttribute('aria-invalid');
  };
  const afficherAlerte = (message: string) => {
    alerte.textContent = message;
    alerte.hidden = message === '';
  };

  champs.forEach((c) => c.addEventListener('input', () => signaler(c, '')));

  formulaire.addEventListener('submit', async (evenement) => {
    evenement.preventDefault();
    afficherAlerte('');
    champs.forEach((c) => signaler(c, c.required && !c.value.trim() ? 'Remplissez ce champ.' : ''));
    const invalide = champs.find((c) => c.getAttribute('aria-invalid'));
    if (invalide) return invalide.focus();

    envoyer.disabled = true;
    envoyer.textContent = 'Envoi en cours…';
    try {
      const reponse = await fetch('/api/demande', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
        body: JSON.stringify(Object.fromEntries(new FormData(formulaire))),
      });
      if (reponse.ok) {
        formulaire.reset();
        formulaire.hidden = true;
        merci.hidden = false;
        merci.focus();
      } else if (reponse.status === 422) {
        const { errors = {} } = (await reponse.json()) as { errors?: Record<string, string[]> };
        champs.forEach((c) => signaler(c, errors[c.name]?.[0] ?? ''));
        champs.find((c) => c.getAttribute('aria-invalid'))?.focus();
      } else if (reponse.status === 429) {
        afficherAlerte('Vous avez déjà envoyé plusieurs demandes. Réessayez dans une heure.');
      } else {
        afficherAlerte('La demande n’est pas partie. Réessayez dans quelques minutes.');
      }
    } catch {
      afficherAlerte('Pas de connexion. Vérifiez votre réseau, puis renvoyez la demande.');
    } finally {
      envoyer.disabled = false;
      envoyer.textContent = 'Envoyer la demande';
    }
  });

  merci.querySelector('button')!.addEventListener('click', () => {
    merci.hidden = true;
    formulaire.hidden = false;
    champs[0].focus();
  });
}

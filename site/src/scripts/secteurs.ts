// Accueil : le bouton d'un secteur affiche son illustration.
const boutons = [...document.querySelectorAll<HTMLButtonElement>('[data-secteur]')];
const fiches = [...document.querySelectorAll<HTMLElement>('[data-fiche]')];

boutons.forEach((bouton) =>
  bouton.addEventListener('click', () => {
    boutons.forEach((b) => b.setAttribute('aria-pressed', String(b === bouton)));
    fiches.forEach((f) => (f.hidden = f.dataset.fiche !== bouton.dataset.secteur));
  }),
);

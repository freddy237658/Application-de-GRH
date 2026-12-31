// Une situation à la fois, une étape à la fois. Sans JavaScript, tout reste affiché à la suite.
const onglets = [...document.querySelectorAll<HTMLButtonElement>('[data-onglet]')];
const situations = [...document.querySelectorAll<HTMLElement>('[data-situation]')];
const suivant = document.querySelectorAll<HTMLButtonElement>('[data-suivant]');

let courante = 0;
let etape = 0;

const etapesDe = (s: HTMLElement) => [...s.querySelectorAll<HTMLButtonElement>('[data-etape]')];

function afficher() {
  onglets.forEach((o, i) => o.setAttribute('aria-pressed', String(i === courante)));
  situations.forEach((s, i) => (s.hidden = i !== courante));

  const situation = situations[courante];
  const etapes = etapesDe(situation);
  etapes.forEach((e, i) => {
    if (i === etape) e.setAttribute('aria-current', 'step');
    else e.removeAttribute('aria-current');
  });
  const image = situation.querySelector<HTMLImageElement>('[data-ecran]')!;
  image.src = etapes[etape].dataset.image!;
  image.alt = `Écran de l’application : ${etapes[etape].dataset.titre}`;

  const derniere = etape === etapes.length - 1;
  situation.querySelector('[data-suivant]')!.textContent = !derniere
    ? 'Étape suivante'
    : courante === situations.length - 1
      ? 'Revoir depuis le début'
      : 'Situation suivante';
}

onglets.forEach((o, i) =>
  o.addEventListener('click', () => {
    courante = i;
    etape = 0;
    afficher();
  }),
);
situations.forEach((s) =>
  etapesDe(s).forEach((e, i) =>
    e.addEventListener('click', () => {
      etape = i;
      afficher();
    }),
  ),
);
suivant.forEach((b) =>
  b.addEventListener('click', () => {
    if (etape < etapesDe(situations[courante]).length - 1) {
      etape += 1;
      afficher();
      return;
    }
    courante = (courante + 1) % situations.length;
    etape = 0;
    afficher();
    situations[courante].querySelector<HTMLButtonElement>('[data-suivant]')!.focus({ preventScroll: true });
  }),
);

if (situations.length) {
  document.querySelector('#demonstration')!.classList.add('pas-a-pas');
  afficher();
}

type Etat = 'attente' | 'lecture' | 'photo' | 'fini';

const kiosque = document.querySelector<HTMLElement>('#kiosque');
const bouton = document.querySelector<HTMLButtonElement>('[data-presenter-badge]');

if (kiosque && bouton) {
  const champ = (nom: string) => kiosque.querySelector<HTMLElement>(`[data-${nom}]`)!;
  let minuteries: number[] = [];

  const afficher = (etat: Etat, titre: string, detail: string) => {
    kiosque.dataset.etat = etat;
    champ('titre').textContent = titre;
    champ('detail').textContent = detail;
  };
  const dans = (ms: number, action: () => void) => minuteries.push(window.setTimeout(action, ms));

  bouton.addEventListener('click', () => {
    minuteries.forEach(clearTimeout);
    minuteries = [];
    const heure = new Date().toLocaleTimeString('fr-FR', { hour: '2-digit', minute: '2-digit' });
    champ('heure').textContent = heure;
    bouton.textContent = 'Recommencer';

    afficher('lecture', 'Badge reconnu', 'Un instant…');
    dans(1000, () => {
      champ('compte').textContent = '3';
      afficher('photo', 'Martin Kamga', 'Arrivée. Regardez la caméra.');
    });
    dans(1700, () => (champ('compte').textContent = '2'));
    dans(2400, () => (champ('compte').textContent = '1'));
    dans(3100, () => afficher('fini', `Bonjour Martin, arrivée enregistrée à ${heure}.`, 'Bonne journée.'));
  });
}

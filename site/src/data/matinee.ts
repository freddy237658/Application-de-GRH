/** Exemple fictif de l'accueil : la même matinée sur le cahier et dans l'application. */
export const matinee = [
  { nom: 'Awa Ngo Bassa', heure: '07:52', etat: 'À l’heure', type: 'ok', signature: 'M2 18C10 2 16 30 24 12S40 26 50 10S66 20 78 8' },
  { nom: 'Paul Essomba', heure: '07:58', etat: 'À l’heure', type: 'ok', signature: 'M2 12C14 28 14 2 26 16S44 4 48 20S70 6 80 16' },
  { nom: 'Jean Fotso', heure: '08:03', etat: 'À l’heure', type: 'ok', signature: 'M4 20C8 0 20 0 18 20S34 4 40 16S60 24 76 6' },
  { nom: 'Clarisse Mbarga', heure: '08:14', etat: 'Retard 14 min', type: 'retard', signature: 'M2 16Q14 0 22 16T42 14T60 16T80 8' },
  { nom: 'Brigitte Atangana', heure: '08:31', etat: 'Retard 31 min', type: 'retard', signature: 'M4 8C20 30 22 -4 34 14S52 24 58 8S70 22 80 12' },
  { nom: 'Hervé Tchoupo', heure: '—', etat: 'Non arrivé', type: 'absent', signature: 'M2 14C12 0 20 28 30 12S46 0 54 18S70 10 80 18' },
];

export const moments = [
  { heure: '07:55', titre: 'Les équipes arrivent ensemble', texte: 'Le mode rapide enchaîne les badges sans rien toucher : environ 3 secondes par personne lors de nos essais. Une erreur ? L’employé appuie sur « Pas moi » et les RH sont prévenues.', image: '/images/mode-rapide.webp', alt: 'Écran du kiosque : arrivée de Paul enregistrée, badge suivant attendu' },
  { heure: '08:20', titre: 'La connexion tombe, le pointage continue', texte: 'La tablette garde chaque pointage en mémoire avec son heure exacte, puis l’envoie toute seule quand le réseau revient.', image: '/images/hors-ligne-2.webp', alt: 'Écran du kiosque hors ligne : pointage gardé sur la tablette' },
  { heure: '08:35', titre: 'Les RH voient qui manque', texte: 'Présents, en pause, partis, pas encore arrivés : la liste se met à jour toutes les 30 secondes, sans recharger la page.', image: '/images/presence-en-direct.webp', alt: 'Page Présence en direct de l’administration' },
  { heure: '17:00', titre: 'Chaque journée laisse une trace claire', texte: 'Horaire prévu, pointages, retard, pauses, temps net. Une correction garde toujours son motif et son auteur, et l’original n’est jamais effacé.', image: '/images/fiche.webp', alt: 'Fiche de la journée d’un employé' },
];

export const interets = [
  { titre: 'Des heures sur lesquelles s’appuyer', texte: 'Arrivées, pauses et départs sont enregistrés à la minute. Vous préparez la paie à partir de faits, pas de souvenirs.' },
  { titre: 'Les mêmes règles pour tous', texte: 'Chacun a son horaire et sa tolérance. Un retard se justifie par un motif écrit, que les RH acceptent ou refusent.' },
  { titre: 'Agir le matin même', texte: 'À 8 h 30, vous savez déjà qui remplacer. Pas besoin d’attendre la fin du mois pour découvrir les absences.' },
];

export const questions = [
  { question: 'Peut-on pointer à la place d’un collègue ?', reponse: 'La tablette prend une photo à l’arrivée et au départ. Si le visage ne correspond pas au badge, les RH le voient en ouvrant le pointage.' },
  { question: 'Et si quelqu’un oublie son badge ?', reponse: 'Il saisit son matricule et un code à 4 chiffres. La photo est alors obligatoire et le pointage est signalé aux RH.' },
  { question: 'Quel matériel faut-il ?', reponse: 'Une tablette Android avec caméra, posée à l’entrée, et des badges que vous imprimez depuis l’application. Les employés n’installent rien.' },
  { question: 'Peut-on pointer loin du site ?', reponse: 'Vous tracez une zone autour de chaque tablette. Hors de cette zone, le pointage est signalé ou refusé, selon votre choix.' },
  { question: 'Que deviennent les photos ?', reponse: 'Elles restent privées, chaque consultation est enregistrée et la durée de conservation est réglée à 90 jours par défaut.' },
];

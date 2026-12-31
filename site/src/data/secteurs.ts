export interface Secteur {
  id: string;
  nom: string;
  image: string;
  alt: string;
  /** Texte court de la page d'accueil. */
  resume: string;
  /** Situation décrite sur la page Secteurs. */
  situation: string;
  points: string[];
}

export const secteurs: Secteur[] = [
  {
    id: 'entreprises',
    nom: 'Entreprises',
    image: '/images/entreprise.svg',
    alt: 'Trois employés pointent à l’accueil d’une entreprise',
    resume: 'Bureaux, ateliers, boutiques : une tablette à l’accueil remplace le cahier, et chaque service garde ses propres horaires.',
    situation: 'À l’accueil, une file de cinq personnes et un seul stylo. En fin de mois, quelqu’un recopie tout.',
    points: ['Un horaire par service ou par employé', 'Le mode rapide aux heures d’affluence', 'Retards et départs anticipés relevés automatiquement'],
  },
  {
    id: 'agences',
    nom: 'Réseaux d’agences',
    image: '/images/agences.svg',
    alt: 'Trois agences reliées à un même tableau de bord',
    resume: 'Chaque agence a sa tablette et sa zone. La direction voit toutes les équipes sur un seul écran, sans appeler personne.',
    situation: 'Douala, Yaoundé, Bafoussam : le siège découvre les absences par téléphone, quand il les découvre.',
    points: ['Une tablette par agence, un seul espace d’administration', 'Une zone GPS autour de chaque point', 'L’état de chaque tablette visible à distance'],
  },
  {
    id: 'ecoles',
    nom: 'Écoles',
    image: '/images/ecole.svg',
    alt: 'Des enseignants pointent dans la cour d’une école',
    resume: 'Enseignants, surveillants et personnel pointent selon leur emploi du temps. La direction sait avant la sonnerie quels enseignants manquent.',
    situation: 'Un enseignant absent, c’est une classe entière qui attend. Il faut le savoir avant la sonnerie, pas après.',
    points: ['Des horaires différents pour chaque enseignant', 'La liste des personnes pas encore arrivées, en direct', 'Un motif écrit pour chaque retard'],
  },
  {
    id: 'hotels',
    nom: 'Hôtels et restaurants',
    image: '/images/hotel.svg',
    alt: 'Un cuisinier prend son service de nuit dans un hôtel',
    resume: 'Un service qui commence à 22 h et finit à 6 h reste une seule journée de travail, pauses comprises.',
    situation: 'La cuisine finit après minuit, la réception ne ferme jamais. Un cahier par date s’y perd.',
    points: ['Les services de nuit comptés sur une seule journée', 'Les pauses pointées au début et au retour', 'Un code de secours si le badge est resté au vestiaire'],
  },
  {
    id: 'chantiers',
    nom: 'Chantiers',
    image: '/images/chantier.svg',
    alt: 'Des ouvriers casqués pointent à l’entrée d’un chantier',
    resume: 'Pas de réseau sur place ? La tablette enregistre quand même, et la zone GPS confirme que l’équipe est bien sur le site.',
    situation: 'Le site change, le réseau est faible, et le chef d’équipe note les présences de mémoire le soir.',
    points: ['Le pointage fonctionne sans Internet', 'La zone se redessine quand le chantier se déplace', 'Des badges imprimés en quelques minutes'],
  },
  {
    id: 'cliniques',
    nom: 'Cliniques',
    image: '/images/clinique.svg',
    alt: 'Une médecin et une infirmière pointent dans une clinique',
    resume: 'Relèves de jour et de nuit, gardes, horaires aménagés : chacun a son planning, et la relève est visible en direct.',
    situation: 'Entre deux gardes, il faut être sûr que la relève est là avant de laisser partir l’équipe.',
    points: ['Des horaires de jour, de nuit et aménagés', 'La relève visible en direct', 'Un accès réservé aux administrateurs et aux RH'],
  },
];

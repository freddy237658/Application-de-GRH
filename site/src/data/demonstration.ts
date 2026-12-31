export interface Etape {
  image: string;
  titre: string;
  texte: string;
}

export interface Situation {
  id: string;
  nom: string;
  intro: string;
  etapes: Etape[];
}

const image = (nom: string) => `/images/${nom}.webp`;

export const situations: Situation[] = [
  {
    id: 'avec-badge',
    nom: 'Avec le badge',
    intro: 'L’arrivée normale, du badge à la confirmation.',
    etapes: [
      { image: image('attente'), titre: 'L’employé présente son badge', texte: 'La caméra lit le QR code à une vingtaine de centimètres. Rien à toucher.' },
      { image: image('compte'), titre: 'La tablette prend une photo', texte: 'Un court compte à rebours, le temps de regarder la caméra.' },
      { image: image('arrivee'), titre: 'L’arrivée est enregistrée', texte: 'Un message clair avec le prénom et l’heure.' },
      { image: image('choix'), titre: 'Plus tard : pause ou départ', texte: 'L’application connaît la situation de l’employé et propose les bons boutons.' },
    ],
  },
  {
    id: 'sans-badge',
    nom: 'Sans badge',
    intro: 'Badge oublié à la maison : le code de secours.',
    etapes: [
      { image: image('code-1'), titre: 'L’employé saisit son matricule', texte: 'Il touche « Pas de badge ? » puis entre son matricule.' },
      { image: image('code-2'), titre: 'Il compose son code à 4 chiffres', texte: 'Après plusieurs erreurs, l’accès se bloque un quart d’heure.' },
      { image: image('code-3'), titre: 'Il confirme, avec photo obligatoire', texte: 'Le pointage est signalé aux RH comme « sans badge ».' },
    ],
  },
  {
    id: 'sans-reseau',
    nom: 'Sans réseau',
    intro: 'La connexion est coupée, l’entrée reste ouverte.',
    etapes: [
      { image: image('hors-ligne-1'), titre: 'Le badge est lu sans Internet', texte: 'La tablette reconnaît les employés grâce à sa mémoire.' },
      { image: image('hors-ligne-2'), titre: 'Le pointage est gardé sur place', texte: 'L’heure exacte est conservée avec lui.' },
      { image: image('hors-ligne-3'), titre: 'Tout part au retour du réseau', texte: 'Les RH voient ce qui a été reçu et tranchent les cas douteux.' },
    ],
  },
  {
    id: 'cote-rh',
    nom: 'Côté RH',
    intro: 'Ce que voient les responsables pendant ce temps.',
    etapes: [
      { image: image('tableau-de-bord'), titre: 'Le tableau de bord du jour', texte: 'Présents, retards, anomalies à traiter et état des tablettes.' },
      { image: image('presence-en-direct'), titre: 'La présence en direct', texte: 'Chaque employé, son état et son heure d’arrivée.' },
      { image: image('photo'), titre: 'La photo d’un pointage', texte: 'Privée, et chaque consultation est enregistrée.' },
      { image: image('journee'), titre: 'La fiche d’une journée', texte: 'Pointages, pauses, temps net, motifs et corrections.' },
      { image: image('zone-gps'), titre: 'La zone de chaque tablette', texte: 'Un cercle sur la carte. Hors du cercle, le pointage est signalé ou refusé.' },
    ],
  },
];

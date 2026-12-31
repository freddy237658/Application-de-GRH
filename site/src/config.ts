/**
 * Coordonnées et adresses affichées sur tout le site.
 * Une valeur vide n'est pas affichée : complétez puis redéployez.
 */
export const contact = {
  telephone: '', // ex. '+237 6 00 00 00 00'
  whatsapp: '', // numéro international sans espace ni « + », ex. '237600000000'
  email: '',
  adresse: '', // ex. 'Rue …, Douala'
};

/** Présentation d'INNOVTECH, reprise de son site. Vide : non affichée. */
export const presentationInnovtech =
  'Entreprise technologique, INNOVTECH conçoit des logiciels, des plateformes SaaS, des sites web et des applications mobiles. Elle accompagne les entreprises, les entrepreneurs et les organisations, de l’idée à la mise en production.';

/** Site de la maison mère. */
export const siteInnovtech = 'https://innovtech-website.vercel.app/';

/** Adresse de l'application (lien « Se connecter »). */
export const applicationUrl: string = import.meta.env.PUBLIC_APP_URL || 'https://pointage.lenuxwood.com';

export const coordonnees: { texte: string; href?: string }[] = [
  contact.telephone && { texte: contact.telephone, href: `tel:${contact.telephone.replace(/\s/g, '')}` },
  contact.whatsapp && { texte: 'Écrire sur WhatsApp', href: `https://wa.me/${contact.whatsapp}` },
  contact.email && { texte: contact.email, href: `mailto:${contact.email}` },
  contact.adresse && { texte: contact.adresse },
].filter((c) => c !== '');

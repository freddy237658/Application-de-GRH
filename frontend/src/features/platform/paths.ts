// Adresse de l'espace INNOVTECH (superadministrateur), distincte de /login des organisations.
// Modifiable au build avec VITE_PLATFORM_PATH (par exemple pour ne pas l'afficher en clair).
const base = (import.meta.env.VITE_PLATFORM_PATH as string | undefined)?.replace(/\/+$/, '') || '/innovtech'

export const platformPath = {
  base,
  login: `${base}/connexion`,
  organizations: `${base}/organisations`,
  organization: (id: string) => `${base}/organisations/${id}`,
  account: `${base}/compte`,
}

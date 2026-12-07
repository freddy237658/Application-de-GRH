# Installer l'environnement de développement INNOVPOINTAGE sous Windows

Durée : environ 1 heure, dont une bonne partie de téléchargements.
Résultat : l'administration s'ouvre sur http://localhost:5173 et affiche trois voyants verts (API, PostgreSQL, Redis).

Tout le projet tourne dans des conteneurs Docker : vous n'installez ni PHP, ni PostgreSQL, ni Redis sur Windows.
Le code est rangé dans Linux (WSL 2), ce qui rend Docker et Vite beaucoup plus rapides qu'un dossier Windows.

## Ce qu'il faut

- Windows 10 version 22H2 ou Windows 11, 64 bits.
- 16 Go de RAM conseillés (8 Go minimum), 30 Go d'espace disque libre.
- Virtualisation activée dans le BIOS (elle l'est sur la plupart des PC récents ; l'étape 1 vous le dira sinon).
- Un compte GitHub avec accès au dépôt du projet.

## Étape 1 — Installer WSL 2 et Ubuntu

1. Clic droit sur le menu Démarrer, puis **Terminal (administrateur)** ou **Windows PowerShell (administrateur)**.
2. Tapez :

   ```powershell
   wsl --install -d Ubuntu-24.04
   ```

3. Redémarrez l'ordinateur quand c'est demandé.
4. Au redémarrage, une fenêtre Ubuntu s'ouvre : choisissez un nom d'utilisateur (en minuscules, sans espace) et un mot de passe. Notez-les.
5. Vérifiez dans PowerShell :

   ```powershell
   wsl -l -v
   ```

   La ligne Ubuntu-24.04 doit afficher `VERSION 2`.

## Étape 2 — Installer Docker Desktop

1. Téléchargez Docker Desktop pour Windows sur https://www.docker.com/products/docker-desktop/ et lancez l'installateur.
2. Laissez cochée l'option **Use WSL 2 instead of Hyper-V**.
3. Après l'installation, ouvrez Docker Desktop, puis **Settings > Resources > WSL integration** : activez **Ubuntu-24.04**, puis **Apply & restart**.
4. Vérifiez dans le terminal Ubuntu :

   ```bash
   docker --version
   docker compose version
   docker run --rm hello-world
   ```

   La dernière commande doit afficher « Hello from Docker! ».

## Étape 3 — Installer Visual Studio Code

1. Téléchargez VS Code sur https://code.visualstudio.com/ et installez-le (cochez « Ajouter à PATH »).
2. Dans VS Code, installez les extensions : **WSL** (Microsoft), **PHP Intelephense**, **ESLint**, **Tailwind CSS IntelliSense**, **Docker**.

## Étape 4 — Configurer Git dans Ubuntu

Dans le terminal Ubuntu :

```bash
sudo apt update && sudo apt install -y git
git config --global user.name "Votre Nom"
git config --global user.email "votre-adresse@exemple.com"
git config --global init.defaultBranch main
git config --global core.autocrlf input
```

Connexion à GitHub, la plus simple : installer GitHub CLI et se connecter une fois.

```bash
sudo apt install -y gh
gh auth login
```

Répondez : `GitHub.com`, `HTTPS`, `Yes`, `Login with a web browser`, puis suivez le code affiché.

## Étape 5 — Récupérer le projet

Toujours dans Ubuntu (et surtout pas dans `/mnt/c/...`) :

```bash
mkdir -p ~/projets && cd ~/projets
git clone https://github.com/VOTRE-COMPTE/VOTRE-DEPOT.git innovpointage
cd innovpointage
code .
```

VS Code s'ouvre « connecté à WSL » (indiqué en bas à gauche).

## Étape 6 — Premier démarrage

Dans le terminal de VS Code (menu **Terminal > Nouveau terminal**), lancez le script d'installation :

```bash
./scripts/setup.sh
```

Il fait, dans l'ordre :

1. copie `backend/.env.example` vers `backend/.env` ;
2. construit l'image PHP 8.4 et télécharge PostgreSQL 16, Redis 7, Node 24 et Mailpit (10 à 20 minutes la première fois) ;
3. installe les dépendances PHP (Composer) et génère la clé de l'application ;
4. crée les tables de la base (`php artisan migrate`) ;
5. démarre tous les services.

## Étape 7 — Vérifier

| Adresse | Ce que vous devez voir |
| --- | --- |
| http://localhost:5173 | Administration INNOVPOINTAGE, trois voyants verts |
| http://localhost:5173/kiosk | Écran du kiosque avec l'heure de Douala |
| http://localhost:8000/up | Page « Application up » de Laravel |
| http://localhost:8025 | Mailpit : boîte de réception des e-mails de test |

Lancer les tests :

```bash
./scripts/test.sh
```

## Commandes du quotidien

| Besoin | Commande |
| --- | --- |
| Démarrer | `docker compose up -d` |
| Arrêter | `docker compose down` |
| Voir les journaux | `docker compose logs -f app frontend` |
| Commande Laravel | `docker compose exec app php artisan <commande>` |
| Ajouter un paquet PHP | `docker compose exec app composer require <paquet>` |
| Ajouter un paquet JS | `docker compose exec frontend npm install <paquet>` |
| Repartir d'une base vide | `docker compose exec app php artisan migrate:fresh --seed` |
| Ouvrir PostgreSQL | `docker compose exec postgres psql -U innovpointage` |

## En cas de problème

| Symptôme | Solution |
| --- | --- |
| `wsl --install` : « la virtualisation n'est pas activée » | Activer Intel VT-x ou AMD-V (SVM) dans le BIOS, puis recommencer |
| `docker: command not found` dans Ubuntu | Docker Desktop > Settings > Resources > WSL integration : activer Ubuntu-24.04 |
| Port 5432 ou 8000 déjà utilisé | Un PostgreSQL ou un serveur est déjà installé sur Windows : l'arrêter, ou changer le port à gauche dans `docker-compose.yml` |
| Pages très lentes | Le projet est sous `/mnt/c/...` : le recloner dans `~/projets` (étape 5) |
| Voyant rouge « API injoignable » | `docker compose ps` puis `docker compose logs app` |
| Erreur de permissions sur `storage/` | `docker compose exec app chmod -R ug+rw storage bootstrap/cache` |

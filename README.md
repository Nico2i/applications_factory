# Fabrique d'applications Symfony

Interface web qui crée une application Symfony à partir d'un formulaire : génération du code, dépôt GitLab, bases de données, frontend, bundles du département, SSO LemonLDAP et installation sur les serveurs.

## Ce que fait une génération

1. Crée le squelette Symfony (7.4, 8.2 ou 6.4) et installe les paquets choisis.
2. Installe et configure les bundles du département cochés dans le formulaire.
3. Écrit la configuration : Doctrine (une ou plusieurs connexions), SSO, langue, intégration continue, exemple d'hôte virtuel Apache ou Nginx, README.
4. Compile VueJS avec Vite, si demandé.
5. Vérifie l'application, puis lance ses tests si l'option « Tests PHPUnit » est cochée.
6. Crée le dépôt GitLab et y envoie le code.
7. Copie l'application, dépendances comprises, sur chaque serveur par SSH et écrit son `.env.local`.

En cas d'échec, la génération s'arrête et se reprend à l'étape concernée.
Une fois l'application livrée, la fabrique ne la modifie plus : la suite appartient à ses développeurs.

## Installation avec Docker

La façon la plus simple, y compris sous Windows avec Docker Desktop (Compose 2.24 ou plus) :

```bash
git clone https://github.com/Nico2i/applications_factory.git
cd applications_factory
docker compose up -d --build
```

L'interface est sur <http://localhost:8080>, accessible depuis ce poste uniquement. Le premier démarrage crée le compte `admin`. Son mot de passe s'affiche ainsi :

```powershell
# PowerShell
docker compose logs web | Select-String "Mot de passe"
```

```bash
# Linux, WSL
docker compose logs web | grep "Mot de passe"
```

Pour le changer :

```bash
docker compose exec -u www-data web sh -c 'set -a; . var/secrets.env; php bin/console app:user admin --admin'
```

Pour relier GitLab, créez un fichier `.env.docker` avec les variables décrites [plus bas](#relier-la-fabrique-à-gitlab), puis relancez `docker compose up -d`.

La clé SSH à autoriser sur vos serveurs s'affiche avec `docker compose exec web cat var/ssh/id_ed25519.pub`. Le réglage `SSH_KEY_PATH` n'est pas à modifier.

Depuis le conteneur, votre poste s'appelle `host.docker.internal`, et non `localhost`. Les données sont dans le volume `fabrique_var` : `docker compose down` les garde, `docker compose down -v` les efface définitivement. Pour un autre port, définissez `FABRIQUE_PORT`.

## Installation sans Docker

La fabrique tourne sous Linux (ou WSL sous Windows). Il lui faut :

- PHP 8.2 ou plus, avec `ctype`, `iconv`, `intl`, `mbstring`, `sodium` et `pdo_sqlite` (ou le pilote de votre base) ;
- Composer, Git, Node.js 22, `ssh` et `rsync` ;
- un accès à Packagist, GitHub et npm.

Avec un PHP plus ancien que celui d'un projet, l'étape de vérification est ignorée et le journal le signale.

```bash
git clone https://github.com/Nico2i/applications_factory.git
cd applications_factory
composer install
php bin/console app:generate-key >> .env.local
php bin/console doctrine:migrations:migrate
php bin/console app:user mon.identifiant --admin
```

Conservez `APP_ENCRYPTION_KEY` en lieu sûr : sans elle, les mots de passe enregistrés sont perdus.

Pour l'essayer, dans deux terminaux :

```bash
php -S 127.0.0.1:8000 -t public
php bin/console messenger:consume async
```

La seconde commande exécute les générations. Sans elle, elles restent « En attente ».

### En production

Ajoutez `APP_ENV=prod` et un `APP_SECRET` aléatoire dans `.env.local`, servez `public/` en HTTPS, et confiez le traitement de fond à systemd :

```ini
[Unit]
Description=Traitement de fond de la fabrique
After=network.target

[Service]
User=fabrique
WorkingDirectory=/srv/fabrique
ExecStart=/usr/bin/php bin/console messenger:consume async --time-limit=3600
Restart=always
TimeoutStopSec=900

[Install]
WantedBy=multi-user.target
```

Le serveur web et ce service doivent tous deux pouvoir écrire dans `var/`.
La fabrique détient des accès SSH et des mots de passe de bases : réservez-la au réseau interne.

## Relier la fabrique à GitLab

Dans `.env.local`, ou `.env.docker` avec Docker :

```dotenv
GITLAB_URL=https://gitlab.example.org
GITLAB_TOKEN=glpat-...
COMPOSER_VENDOR=mon-organisation
```

Le jeton a besoin de la portée `api` et du droit de créer des projets dans les groupes visés. Un compte de service dédié est préférable. L'écran **Paramètres** contrôle la connexion.

Le même jeton sert à Composer pour télécharger les bundles hébergés sur ce GitLab par leur adresse `https`.

## Préparer un serveur

- Un compte SSH qui accepte la clé de la fabrique (`SSH_KEY_PATH` dans `.env.local`, ou la clé par défaut du compte).
- PHP en ligne de commande et `rsync` ; `acl` si le serveur web tourne sous un autre compte.
- Un dossier d'applications où ce compte peut écrire.

Le serveur n'a besoin ni de Composer, ni de Node.js, ni d'un accès à GitLab. Déclarez-le dans **Serveurs**, puis utilisez **Tester la connexion**.

La fabrique refuse d'écrire dans un dossier existant qui n'est pas vide.
Elle n'active pas l'hôte virtuel, ce qui demande des droits d'administrateur : un exemple à relire est fourni dans le dossier `deploy/` de chaque projet.

## Bundles du département

L'écran **Bundles** gère le catalogue. Pour chaque bundle : paquet Composer, version, dépôt Git ou registre, classe, configuration YAML, routes et variables d'environnement. Un bundle peut être coché d'avance, ou retiré du formulaire sans affecter les projets existants.

## LemonLDAP

- **En-tête HTTP** : le handler LemonLDAP protège le site et transmet l'identifiant (`Auth-User` par défaut). L'application ne doit jamais être joignable sans passer par lui.
- **OpenID Connect** : l'application s'adresse au portail. Déclarez-y l'adresse de redirection `https://<application>/login_check`. L'identifiant utilisé est l'attribut `sub`.

Dans les deux cas, chaque utilisateur reçoit `ROLE_USER` ; les autres rôles s'attribuent dans `src/Security/SsoUserProvider.php` de l'application générée.

## Secrets

Les mots de passe de bases, le secret OpenID Connect et les variables propres aux serveurs sont chiffrés en base. Ils sont écrits uniquement dans le `.env.local` des serveurs, et masqués dans les journaux.

## Développement

```bash
php vendor/bin/phpunit
```

Une étape de génération est une classe de `src/Generator/Step/` ; les fichiers des applications générées sont dans `templates/generated/`.
